<?php
trait SOCPostGenerationArticleTrait
{
    private function process_article_step(int $post_id): void
    {
        if ((int) get_post_meta($post_id, 'pg_crawl_status', true) !== 1) {
            return;
        }

        $step_map = $this->generator_step_map();

        $step = (int) get_post_meta($post_id, 'pg_crawl_step', true);
        $last_step = count($step_map) - 1;

        if ($last_step < 0) {
            return;
        }

        if ($step < 0 || $step > $last_step) {
            $step = max(0, min($step, $last_step));
            update_post_meta($post_id, 'pg_crawl_step', $step);
        }

        $next_step = $this->next_rewrite_step($post_id, $step);
        if ($next_step !== $step) {
            $step = $next_step;
            update_post_meta($post_id, 'pg_crawl_step', $step);
        }

        [$method, $title] = $step_map[$step];
        error_log("Đang thực hiện bước: {$post_id} - {$method} - {$title}");
        $addon_step = $method ? $this->{$method}($post_id) : -99;
        error_log("Đã thực hiện bước: {$post_id} - {$method} - {$title} - {$addon_step}");
        if ($addon_step != 0 && $addon_step > -99) {
            $next_step = max(0, min($step + $addon_step, $last_step));
            update_post_meta($post_id, 'pg_crawl_step', $next_step);
            $this->soc_add_event('pg_handle_article_by_post_id', [$post_id]);
        } elseif ($addon_step == -99) {
            delete_post_meta($post_id, 'pg_crawl_outline');
            delete_post_meta($post_id, 'pg_crawl_handle_kw');
            delete_post_meta($post_id, 'pg_crawl_handle_outline');
            delete_post_meta($post_id, 'pg_bad_output');
            $this->clear_rewrite_state($post_id);
            update_post_meta($post_id, 'pg_crawl_status', 2);
            update_post_meta($post_id, 'pg_crawl_step', 0);
            $this->soc_clear_event('pg_handle_article_by_post_id', [$post_id]);
        } else {
            $this->soc_add_event('pg_handle_article_by_post_id', [$post_id]);
        }
    }

    /**
     * AI có trả lời nhưng kết quả không dùng được. Đếm theo bước để không gọi lại mãi; AI hết lượt gọi thì không tính.
     *
     * @return bool true khi đã sai 3 lần: nơi gọi phải bỏ qua bước hoặc dừng bài, $message được báo cho người dùng.
     */
    private function ai_output_rejected(int $post_id, string $step, string $message): bool
    {
        $counts = get_post_meta($post_id, 'pg_bad_output', true);
        $counts = is_array($counts) ? $counts : [];
        $counts[$step] = ($counts[$step] ?? 0) + 1;
        error_log("AI trả kết quả không dùng được - {$post_id} - {$step} - lần {$counts[$step]}");
        if ($counts[$step] < 3) {
            update_post_meta($post_id, 'pg_bad_output', $counts);
            return false;
        }

        unset($counts[$step]);
        update_post_meta($post_id, 'pg_bad_output', $counts);
        update_post_meta($post_id, 'pg_article_error', wp_slash(trim(get_post_meta($post_id, 'pg_article_error', true) . ' ' . $message)));
        return true;
    }

    private function set_progress(int $post_id, int $value): void
    {
        update_post_meta($post_id, 'pg_crawl_progress', $value);
        if ($value === 1) {
            update_post_meta($post_id, 'pg_crawl_progress_datetime', current_time('mysql', true));
        }
    }

    private function build_keyword_prompts(array $keywords): array
    {
        $primary = '';
        $secondary = [];

        foreach (array_filter($keywords) as $kw) {
            $wrapped = "[{$kw}]";
            $primary ? $secondary[] = $wrapped : $primary = $wrapped;
        }

        $prompts = ["[PRIMARY KEYWORD] => {$primary}"];
        if (!empty($secondary)) {
            $prompts[] = '[SECONDARY KEYWORDS] => ' . implode("\n- ", $secondary);
        }

        return $prompts;
    }

    private function clean_html_content(string $content): string
    {
        foreach (
            [
                '/```html\s*(.*?)```/is',
                '/<article[^>]*>(.*?)<\/article>/is',
                '/<main[^>]*>(.*?)<\/main>/is',
                '/<body[^>]*>(.*?)<\/body>/is',
            ] as $pattern
        ) {
            if (preg_match($pattern, $content, $m)) {
                $content = trim($m[1]);
            }
        }

        return $content;
    }

    /**
     * Bước biên tập đôi khi làm mất đoạn mở đầu (sapo) hoặc để lại thẻ rỗng như <li></li>.
     * Xoá thẻ rỗng; bản mới không còn đoạn mở đầu thì đưa đoạn mở đầu của bản trước lên đầu bài.
     */
    private function keep_article_opening(string $before, string $after): string
    {
        $after = preg_replace('~<(li|p)\b[^>]*>(?:\s|&nbsp;|<br\s*/?>)*</\1>~iu', '', $after);
        $after = preg_replace('~<(ul|ol)\b[^>]*>\s*</\1>~i', '', $after);
        $opening = '~^\s*(?:<!--.*?-->\s*)*(<p\b[^>]*>.*?</p>)~is';
        if (preg_match($opening, $before, $match) && !preg_match($opening, $after)) {
            $after = $match[1] . "\n" . ltrim($after);
        }

        // Danh sách tóm tắt nằm trước h2 đầu tiên bị mất: lấy lại nguyên phần mở đầu của bản trước.
        $intro = static fn(string $html): string => (string) (preg_split('~(?=<h2\b)~i', $html, 2)[0] ?? '');
        $before_intro = $intro($before);
        if (preg_match('~<h2\b~i', $after) && $before_intro !== $before && preg_match('~<[uo]l\b~i', $before_intro) && !preg_match('~<[uo]l\b~i', $intro($after))) {
            $after = rtrim($before_intro) . "\n" . substr($after, strlen($intro($after)));
        }

        return $after;
    }

    /** Bản viết lại bị cắt bớt: có dòng "..." thay cho nội dung, lệch thẻ HTML hoặc mất từ hai h2 trở lên. */
    private function is_truncated_rewrite(string $before, string $after): bool
    {
        if (preg_match('~(?:^|>)\s*(?:\.{3}|…)\s*(?:<|$)~mu', $after) && !preg_match('~(?:^|>)\s*(?:\.{3}|…)\s*(?:<|$)~mu', $before)) {
            return true;
        }
        if ($this->html_tag_balance($after) && !$this->html_tag_balance($before)) {
            return true;
        }

        return preg_match_all('~<h2\b~i', $before) - preg_match_all('~<h2\b~i', $after) >= 2;
    }

    /** @return array<string, int> Các thẻ có số lần mở và đóng không bằng nhau. */
    private function html_tag_balance(string $html): array
    {
        preg_match_all('~<(/?)([a-z][a-z0-9]*)\b[^>]*?(/?)>~i', $html, $matches, PREG_SET_ORDER);
        $balance = [];
        foreach ($matches as [, $close, $name, $self]) {
            $name = strtolower($name);
            if ($self === '' && !in_array($name, ['br', 'hr', 'img'], true)) {
                $balance[$name] = ($balance[$name] ?? 0) + ($close === '' ? 1 : -1);
            }
        }
        $balance = array_filter($balance);
        ksort($balance);

        return $balance;
    }

    private function call_gemini(int $partner_id, array $prompts): ?string
    {
        $system = $this->get_legacy_article_prompt_configs($partner_id)['system_intro'] ?? '';
        $result = (new SOCGemini())->generate_content_AI($prompts, [], [], $system);

        return $this->is_valid_response($result) ? $result : null;
    }

    private function call_gemini_v3(int $partner_id, array $prompts, bool $call_system = true, SOCGemini $gemini = null, string $interaction_id = '', bool $activeSearch = false, int $post_id = 0, string $role = 'content'): ?array
    {
        $config = $post_id > 0
            ? $this->get_article_prompt_config_for_post($post_id)
            : $this->get_legacy_article_prompt_configs($partner_id);
        $system = $call_system ? (string) ($config['system_intro'] ?? '') : '';
        if (!$gemini) {
            $gemini = new SOCGemini();
        }
        $apiKey = $this->getApiKeyContent($partner_id, $role);
        if ($apiKey) {
            $gemini->setDefaultAPIKey($apiKey);
        }
        $result = $gemini->generate_content_AI_v3($prompts, $system, $interaction_id, $activeSearch);
        return $result;
    }

    private function is_valid_response_v3(array $response): bool
    {
        if (!empty($response) && !isset($response['error'])) {
            return true;
        }
        return false;
    }

    // ─── Step handlers ─────────────────────────────────────────────────────────

    private function handle_article_keywords(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        $addon_step = 0;

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }
            $prompt_keyword = $this->get_article_prompt_config_for_post($post_id)['keyword_prompt'] ?? '';

            if (!$prompt_keyword) {
                update_post_meta($post_id, 'pg_crawl_handle_kw', []);
            } else {
                $keywords = array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true));

                if (empty($keywords)) {
                    return $this->done($post_id);
                }

                $prompts = $this->build_keyword_prompts($keywords);
                $prompts[] = $prompt_keyword;
                $gemini = new SOCGemini();
                $result = $this->call_gemini_v3($partner_id, $prompts, true, $gemini, '', false, $post_id, 'assist');
                if (empty($result) || isset($result['error'])) {
                    if ($result['error']['code'] == 'not_found') {
                        update_post_meta($post_id, 'pg_crawl_key', '');
                    }
                    return $this->done($post_id);
                }

                $content = $result['text'];

                $parsed = $this->handle_gemini_json($content);

                if (empty($parsed) || !$parsed['search_intent'] || empty($parsed['keywords'])) {
                    error_log('JSON parse error: ' . json_last_error_msg());
                    if (!$this->ai_output_rejected($post_id, 'keywords', __('AI không phân tích được từ khoá nên bài dùng đúng từ khoá bạn nhập.', 'spg'))) {
                        return $this->done($post_id);
                    }
                    $keywords = array_values($keywords);
                    $parsed = ['search_intent' => '', 'keywords' => ['primary' => $keywords[0], 'secondary' => array_slice($keywords, 1)]];
                }

                $apiKey = $result['key'];
                $interaction_ids = [];
                $interaction_ids['keywords'] = $result['id'];

                update_post_meta($post_id, 'pg_crawl_handle_intent', $parsed['search_intent']);
                update_post_meta($post_id, 'pg_crawl_handle_kw', $parsed['keywords']);
                update_post_meta($post_id, 'pg_crawl_key', $apiKey);
                update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);
            }
            $example_articles = str_replace(' ', '', (string) ($this->get_article_prompt_config_for_post($post_id)['example_ids'] ?? ''));
            $example_articles = $example_articles ? explode(',', $example_articles) : [];
            if (empty($example_articles)) {
                $addon_step = 2;
            } else {
                $addon_step = 1;
            }
        } catch (Exception $e) {
            error_log('handle_article_keywords: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }

        return $addon_step;
    }

    private function handle_article_example(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        $addon_step = 0;

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $example_articles = str_replace(' ', '', (string) ($this->get_article_prompt_config_for_post($post_id)['example_ids'] ?? ''));
            $example_articles = $example_articles ? explode(',', $example_articles) : [];
            if (empty($example_articles)) {
                return $this->done($post_id, 1);
            }
            $prompts = [];

            foreach ($example_articles as $example_id) {
                $example_content = get_post_field('post_content', $example_id, 'raw');
                if ($example_content) {
                    $example_content = wpautop($example_content);
                    break;
                }
            }

            if (!$example_content) {
                return $this->done($post_id);
            }

            $interaction_ids = get_post_meta($post_id, 'pg_crawl_interaction_ids', true);
            $interaction_id = isset($interaction_ids['keywords']) ? $interaction_ids['keywords'] : '';

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

            $gemini = new SOCGemini();
            $api_model = $gemini->checkModel($api_key);
            // $api_model = '';
            if ($api_model) {
                $gemini->setDefaultAPIKey($api_key);
                $gemini->setDefaultModel($api_model);
                $call_system = true;
            } else {
                $interaction_ids = [];
                $interaction_id = '';
                $search_intent = get_post_meta($post_id, 'pg_crawl_handle_intent', true);
                $keywords = json_encode(get_post_meta($post_id, 'pg_crawl_handle_kw', true));

                $prompts[] = <<<PROMPT
                                `search_intent`:
                                {$search_intent}
                                PROMPT;

                $prompts[] = <<<PROMPT
                                `keywords`:
                                {$keywords}
                                PROMPT;

                $call_system = true;
            }

            $prompt_check_list = $this->get_article_prompt_config_for_post($post_id)['qc_check_list'] ?? '';

            $prompts[] = <<<PROMPT
                            `Đây là checklist của bài viết`:
                            {$prompt_check_list}
                            PROMPT;

            $prompts[] = <<<PROMPT
                            `Đây là nội dung của bài viết đã thoả checklist để tham khảo`:
                            {$example_content}
                            PROMPT;


            $prompts[] = "Phân tích nội dung bài mẫu để chuẩn bị lên outline viết bài cho từ khoá";
            $result = $this->call_gemini_v3($partner_id, $prompts, $call_system, $gemini, $interaction_id, false, $post_id, 'assist');
            if (empty($result) || isset($result['error'])) {
                if ($result['error']['code'] == 'not_found') {
                    update_post_meta($post_id, 'pg_crawl_key', '');
                }
                return $this->done($post_id);
            }

            $content = $result['text'];

            $apiKey = $result['key'];
            $interaction_ids['example'] = $result['id'];

            update_post_meta($post_id, 'pg_crawl_key', $apiKey);
            update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);
            update_post_meta($post_id, 'pg_crawl_handle_example', $this->clean_html_content($content));

            $addon_step = 1;
        } catch (Exception $e) {
            error_log('handle_article_outline: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }

        return $addon_step;
    }

    private function handle_article_outline(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        $addon_step = 0;

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
            $prompt_outline = $this->get_article_prompt_config_for_post($post_id)['outline_prompt'] ?? '';
            $outline = get_post_meta($post_id, 'pg_crawl_outline', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            if ($prompt_outline) {
                $prompts = [];

                $interaction_ids = get_post_meta($post_id, 'pg_crawl_interaction_ids', true);
                $interaction_id = isset($interaction_ids['example']) ? $interaction_ids['example'] : '';
                if (!$interaction_id) {
                    $interaction_id = isset($interaction_ids['keywords']) ? $interaction_ids['keywords'] : '';
                }
                $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
                $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

                $is_search_tool = false;
                $continue = true;
                $gemini = new SOCGemini();

                // if (substr($api_key, 0, 2) === 'AQ' && !$partnerApiKey) {
                //     $continue = false;
                //     $gemini->setDefaultAPIKey('default');
                //     $gemini->initApi(true);
                // }
                $api_model = $gemini->checkModel($api_key, '', $is_search_tool);
                // $api_model = '';
                if ($api_model && $continue) {
                    $gemini->setDefaultAPIKey($api_key);
                    $gemini->setDefaultModel($api_model);
                    $call_system = true;
                } else {
                    $interaction_ids = [];
                    $interaction_id = '';
                    $search_intent = get_post_meta($post_id, 'pg_crawl_handle_intent', true);
                    $keywords = json_encode(get_post_meta($post_id, 'pg_crawl_handle_kw', true));

                    $prompts[] = <<<PROMPT
                                `search_intent`:
                                {$search_intent}
                                PROMPT;

                    $prompts[] = <<<PROMPT
                                `keywords`:
                                {$keywords}
                                PROMPT;

                    $example = get_post_meta($post_id, 'pg_crawl_handle_example', true);
                    $prompts[] = <<<PROMPT
                                `kết quả khi phân tích bài mẫu`:
                                {$example}
                                PROMPT;

                    $call_system = true;
                }

                if ($outline) {
                    $prompts[] = <<<PROMPT
                                `sườn outline`:
                                {$outline}
                                PROMPT;
                }

                // Search runs via generateContent and cannot read an Interactions
                // previous_interaction_id. Supply prior analysis explicitly.
                if ($is_search_tool) {
                    $interaction_id = '';
                    $prompts[] = "search_intent:\n" . (string) get_post_meta($post_id, 'pg_crawl_handle_intent', true);
                    $prompts[] = "keywords:\n" . wp_json_encode(get_post_meta($post_id, 'pg_crawl_handle_kw', true));
                    $prompts[] = "phân tích bài mẫu:\n" . (string) get_post_meta($post_id, 'pg_crawl_handle_example', true);
                }
                $prompts[] = $prompt_outline;
                $result = $this->call_gemini_v3($partner_id, $prompts, $call_system, $gemini, $interaction_id, $is_search_tool, $post_id);
                if (empty($result) || isset($result['error'])) {
                    if ($result['error']['code'] == 'not_found') {
                        update_post_meta($post_id, 'pg_crawl_key', '');
                    }
                    return $this->done($post_id);
                }

                $content = $result['text'];

                $apiKey = $result['key'];
                $interaction_ids['outline'] = $result['id'];

                update_post_meta($post_id, 'pg_crawl_key', $apiKey);
                update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);
                update_post_meta($post_id, 'pg_crawl_handle_outline', $this->clean_html_content($content));
            }

            $addon_step = 1;
        } catch (Exception $e) {
            error_log('handle_article_outline: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }

        return $addon_step;
    }

    private function get_article_prompt_config_for_post(int $post_id): array
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if ($partner_id <= 0) {
            return [];
        }

        return $this->apply_site_target_context(
            $this->get_article_prompt_config($partner_id, $this->get_article_category_for_post($post_id)),
            $post_id
        );
    }

    private function get_article_category_for_post(int $post_id): string
    {
        $category = trim((string) get_post_meta($post_id, 'pg_crawl_category', true));
        if ($category === '') {
            $terms = wp_get_object_terms($post_id, 'post_generation_item_cat', ['fields' => 'names']);
            if (!is_wp_error($terms) && !empty($terms)) {
                $category = (string) reset($terms);
            }
        }

        return $category;
    }

    private function get_article_prompt_config(int $partner_id, string $category): array
    {
        if (metadata_exists('post', $partner_id, 'pg_article_prompt_configs')) {
            $configs = get_post_meta($partner_id, 'pg_article_prompt_configs', true);
            $configs = is_array($configs) ? $configs : [];
        } else {
            $configs = $this->get_legacy_article_prompt_configs($partner_id);
        }

        $source_prompt_content = get_post_meta($partner_id, 'pg_sources_prompt_content', true);
        $source_prompt_content = is_array($source_prompt_content) ? $source_prompt_content : [];
        $default_config = $this->article_prompt_config_values([
            'example_ids' => get_post_meta($partner_id, 'pg_prompt_example', true),
            'system_intro' => get_post_meta($partner_id, 'pg_prompt_system_intro', true),
            'keyword_prompt' => get_post_meta($partner_id, 'pg_prompt_keyword', true),
            'outline_prompt' => get_post_meta($partner_id, 'pg_prompt_outline', true),
            'article_prompt' => get_post_meta($partner_id, 'pg_prompt_article', true),
            'main_check_prompt' => get_post_meta($partner_id, 'pg_prompt_main_check', true),
            'meta_prompt' => get_post_meta($partner_id, 'pg_prompt_meta', true),
            'article_heading' => get_post_meta($partner_id, 'pg_article_heading', true),
            'article_sapo' => get_post_meta($partner_id, 'pg_article_sapo', true),
            'pg_sources_prompt' => $source_prompt_content['sources'] ?? get_post_meta($partner_id, 'pg_sources_prompt', true),
            'pg_sources_prompt_format' => $source_prompt_content['format'] ?? get_post_meta($partner_id, 'pg_sources_prompt_format', true),
        ]);
        $qc_default = get_post_meta($partner_id, 'pg_qc_prompt_content', true);
        $default_config = array_merge($default_config, $this->article_prompt_config_values([
            'qc_system_intro' => is_array($qc_default)
                ? ($qc_default['system_intro'] ?? '')
                : get_post_meta($partner_id, 'pg_qc_prompt_system_intro', true),
            'qc_check_list' => is_array($qc_default)
                ? ($qc_default['check_list'] ?? '')
                : get_post_meta($partner_id, 'pg_qc_prompt_check_list', true),
        ]));
        $category_config = [];
        $normalized_categories = array_filter(array_map(
            static function ($value) {
                return mb_strtolower(trim($value), 'UTF-8');
            },
            explode(',', $category)
        ));

        foreach ($configs as $config) {
            if (!is_array($config)) {
                continue;
            }

            $configured_category = trim((string) ($config['category_name'] ?? ''));
            if ($configured_category === '') {
                $default_config = array_merge($default_config, $this->article_prompt_config_values($config));
                continue;
            }

            $configured_categories = array_filter(array_map(
                static function ($value) {
                    return mb_strtolower(trim($value), 'UTF-8');
                },
                explode(',', $configured_category)
            ));
            if (array_intersect($normalized_categories, $configured_categories)) {
                $category_config = array_merge($category_config, $this->article_prompt_config_values($config));
            }
        }

        return array_merge($default_config, $category_config);
    }

    private function article_prompt_config_values(array $config): array
    {
        $qc_content = is_array($config['qc_content'] ?? null) ? $config['qc_content'] : [];
        $source_content = is_array($config['pg_sources_prompt_content'] ?? null)
            ? $config['pg_sources_prompt_content']
            : [];
        $keys = [
            'example_ids',
            'system_intro',
            'keyword_prompt',
            'outline_prompt',
            'article_prompt',
            'main_check_prompt',
            'meta_prompt',
            'article_heading',
            'article_sapo',
            'qc_system_intro',
            'qc_check_list',
            'pg_sources_prompt',
            'pg_sources_prompt_format',
        ];
        $values = [];
        foreach ($keys as $key) {
            $value = $config[$key] ?? '';
            if (is_scalar($value) && trim((string) $value) !== '') {
                $values[$key] = trim((string) $value);
            }
        }
        foreach (
            [
                'qc_system_intro' => 'system_intro',
                'qc_check_list' => 'check_list',
            ] as $config_key => $group_key
        ) {
            $value = $config[$config_key] ?? ($qc_content[$group_key] ?? '');
            if (is_scalar($value) && trim((string) $value) !== '') {
                $values[$config_key] = trim((string) $value);
            }
        }

        foreach (
            [
                'pg_sources_prompt' => 'sources',
                'pg_sources_prompt_format' => 'format',
            ] as $config_key => $group_key
        ) {
            $value = $config[$config_key] ?? ($source_content[$group_key] ?? '');
            if (is_scalar($value) && trim((string) $value) !== '') {
                $values[$config_key] = trim((string) $value);
            }
        }

        if (!isset($values['article_prompt']) && !empty($config['prompt'])) {
            $values['article_prompt'] = trim((string) $config['prompt']);
        }

        return $values;
    }

    private function get_legacy_article_prompt_configs(int $partner_id): array
    {
        $default_config = [
            'category_name' => '',
            'example_ids' => (string) get_post_meta($partner_id, 'pg_prompt_example', true),
            'system_intro' => (string) get_post_meta($partner_id, 'pg_prompt_system_intro', true),
            'keyword_prompt' => (string) get_post_meta($partner_id, 'pg_prompt_keyword', true),
            'outline_prompt' => (string) get_post_meta($partner_id, 'pg_prompt_outline', true),
            'main_check_prompt' => (string) get_post_meta($partner_id, 'pg_prompt_main_check', true),
            'meta_prompt' => (string) get_post_meta($partner_id, 'pg_prompt_meta', true),
            'qc_system_intro' => (string) get_post_meta($partner_id, 'pg_qc_prompt_system_intro', true),
            'qc_check_list' => (string) get_post_meta($partner_id, 'pg_qc_prompt_check_list', true),
            'pg_sources_prompt' => (string) get_post_meta($partner_id, 'pg_sources_prompt', true),
            'pg_sources_prompt_format' => (string) get_post_meta($partner_id, 'pg_sources_prompt_format', true),
        ];
        $legacy_article_prompt = get_post_meta($partner_id, 'pg_prompt_article', true);
        if (!is_array($legacy_article_prompt)) {
            if (is_scalar($legacy_article_prompt)) {
                $default_config['article_prompt'] = (string) $legacy_article_prompt;
            }
            return [$default_config];
        }

        $configs = [$default_config];
        foreach ($legacy_article_prompt as $article_row) {
            if (!is_array($article_row)) {
                continue;
            }
            $configs[] = array_merge($default_config, [
                'category_name' => trim((string) ($article_row['category_name'] ?? '')),
                'article_prompt' => (string) ($article_row['article_prompt'] ?? $article_row['prompt'] ?? ''),
            ]);
        }

        return $configs;
    }

    private function handle_article_content(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        $addon_step = 0;

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $prompt_article = $this->get_article_prompt_config_for_post($post_id)['article_prompt'] ?? '';
            $outline = get_post_meta($post_id, 'pg_crawl_handle_outline', true);

            if (!$prompt_article || !$outline) {
                return $this->done($post_id, 1);
            }

            $prompts = [];

            $interaction_ids = get_post_meta($post_id, 'pg_crawl_interaction_ids', true);
            $interaction_id = isset($interaction_ids['outline']) ? $interaction_ids['outline'] : '';

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

            $is_search_tool = false;
            $gemini = new SOCGemini();
            $api_model = $gemini->checkModel($api_key);
            // $api_model = '';
            if ($api_model) {
                $gemini->setDefaultAPIKey($api_key);
                $gemini->setDefaultModel($api_model);
                $call_system = true;
            } else {
                $call_system = false;
                $interaction_ids = [];
                $interaction_id = '';

                $prompts[] = <<<PROMPT
                                `outline`:
                                {$outline}
                                PROMPT;

                $call_system = true;
            }

            // generateContent Search has no previous_interaction_id. Pass the
            // generated outline explicitly when the next step starts a new chat.
            if (!$interaction_id && $api_model && $outline) {
                $prompts[] = "outline:\n" . $outline;
            }
            $prompts[] = $prompt_article;
            if (!empty(((array) get_post_meta($post_id, 'pg_bad_output', true))['content'])) {
                $prompts[] = 'Lần trước bạn chỉ trả về dàn ý hoặc bài quá ngắn. Lần này viết bài hoàn chỉnh, đủ các đoạn văn cho từng mục trong outline, ít nhất 300 từ.';
            }
            $prompts[] = "
            ========================
            FINAL REQUIREMENT
            ========================

            * Nội dung bài viết hoàn chỉnh dưới dạng HTML sạch.
            * KHÔNG viết bất kỳ nội dung nào ngoài bài viết:
            × Không giải thích, không nhận xét
            × Không \"Đây là bài viết của bạn:\", không lời dẫn
            × Không checklist tự kiểm tra
            × Không ghi chú cuối bài
            * Xoá tất cả CSS, CSS inline, attribute style css và comment code.
            * Chỉ trả về nội dung bài viết hoàn chỉnh dạng HTML nằm bên trong body.
            KHÔNG markdown, KHÔNG giải thích. KHÔNG CÓ NỘI DUNG PHÂN TÍCH OUTLINE
            ";

            $result = $this->call_gemini_v3($partner_id, $prompts, $call_system, $gemini, $interaction_id, false, $post_id);
            if (empty($result) || isset($result['error'])) {
                if ($result['error']['code'] == 'not_found') {
                    update_post_meta($post_id, 'pg_crawl_key', '');
                }
                return $this->done($post_id);
            }

            $content = $result['text'];

            $content = $this->clean_html_content($content);

            // Short output is usually an outline or an incomplete generation.
            $minimum_article_words = 300;
            $plain_content = html_entity_decode(wp_strip_all_tags($content), ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
            $word_count = preg_split('/\s+/u', trim($plain_content), -1, PREG_SPLIT_NO_EMPTY);
            $word_count = is_array($word_count) ? count($word_count) : 0;
            if ($word_count < $minimum_article_words) {
                if ($this->ai_output_rejected($post_id, 'content', sprintf(__('Đã dừng: AI viết 3 lần đều quá ngắn (lần cuối %1$d từ, cần ít nhất %2$d). Hãy kiểm tra Prompt viết bài, bổ sung Outline hoặc đổi model rồi viết lại.', 'spg'), $word_count, $minimum_article_words))) {
                    return $this->done($post_id, -99);
                }
                error_log("Article generation for post {$post_id} appears outline-only: {$word_count} words (minimum {$minimum_article_words}). Rerunning the outline step.");
                return $this->done($post_id, -1);
            }

            // Tách H1 ra làm post_title
            $title = '';
            if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/is', $content, $m)) {
                $content = preg_replace('/<h1\b[^>]*>.*?<\/h1>/is', '', $content, 1);
                $title = trim(strip_tags($m[1]));
            }

            // Xoá toàn bộ thẻ <figure>...</figure> (gồm <img>, <figcaption> bên trong)
            $content = preg_replace('/<figure\b[^>]*>.*?<\/figure>/is', '', $content);

            // Xoá nốt các thẻ <img> còn lại nằm ngoài <figure> (self-closing hoặc không)
            $content = preg_replace('/<img\b[^>]*\/?>/i', '', $content);

            // 🐛 Fix: thay foreach bằng preg_replace
            $content = preg_replace('/\*\*(.*?)\*\*/s', '$1', $content);

            $post_data = ['ID' => $post_id, 'post_content' => trim($content)];
            if ($title) {
                $post_data['post_title'] = $title;
                $post_data['post_name'] = sanitize_title($title);
            }
            wp_update_post($post_data);


            $apiKey = $result['key'];
            $interaction_ids['article'] = $result['id'];

            update_post_meta($post_id, 'pg_crawl_key', $apiKey);
            update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);

            $addon_step = 1;
            $prompt_main_check = $this->get_article_prompt_config_for_post($post_id)['main_check_prompt'] ?? '';
            if (!$prompt_main_check) {
                $addon_step++;
            }
        } catch (Exception $e) {
            error_log('handle_article_content: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }

        return $addon_step;
    }

    private function handle_article_main_fix(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        $addon_step = 0;

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $prompt_main_check = $this->get_article_prompt_config_for_post($post_id)['main_check_prompt'] ?? '';

            if (!$prompt_main_check) {
                return $this->done($post_id, 1);
            }

            $prompts = [];

            $interaction_ids = get_post_meta($post_id, 'pg_crawl_interaction_ids', true);
            $interaction_id = isset($interaction_ids['article']) ? $interaction_ids['article'] : '';

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);
            // $is_search_tool = substr($api_key, 0, 2) !== 'AQ';
            $is_search_tool = false;
            $gemini = new SOCGemini();
            $continue = true;

            if (substr($api_key, 0, 2) === 'AQ' && !$partnerApiKey) {
                $continue = false;
                $gemini->setDefaultAPIKey('default');
                $gemini->initApi(true);
            }
            $api_model = $gemini->checkModel($api_key, '', $is_search_tool);
            if ($api_model && $continue) {
                $gemini->setDefaultAPIKey($api_key);
                $gemini->setDefaultModel($api_model);
                $call_system = true;
            } else {
                $call_system = false;
                $interaction_ids = [];
                $interaction_id = '';

                $content = get_post_field('post_content', $post_id, 'raw');
                if (get_post_type($post_id) === 'post_generation_item') {
                    $content = $this->render_caption_shortcodes($content);
                } else {
                    $content = do_shortcode($content);
                }
                $content = wpautop($content);

                $prompts[] = <<<PROMPT
                                **CONTENT**:
                                {$content}
                                PROMPT;

                $call_system = true;
            }

            $prompts[] = $prompt_main_check;
            $prompts[] = "
            ========================
            FINAL REQUIREMENT
            ========================

            * Nội dung bài viết hoàn chỉnh đã chỉnh sửa dưới dạng HTML sạch.
            * Giữ đoạn mở đầu (thẻ p đầu bài) và danh sách điểm nổi bật ngay sau nó nếu có, không đổi ul thành ol.
            * KHÔNG viết bất kỳ nội dung nào ngoài bài viết:
            × Không giải thích, không nhận xét
            × Không \"Đây là bài viết của bạn:\", không lời dẫn
            × Không checklist tự kiểm tra
            × Không ghi chú cuối bài
            * Xoá tất cả CSS, CSS inline, attribute style css và comment code.
            * Chỉ trả về nội dung bài viết hoàn chỉnh dạng HTML nằm bên trong body.
            KHÔNG markdown, KHÔNG giải thích. KHÔNG CÓ NỘI DUNG PHÂN TÍCH OUTLINE
            ";

            $result = $this->call_gemini_v3($partner_id, $prompts, $call_system, $gemini, $interaction_id, $is_search_tool, $post_id);
            if (empty($result) || isset($result['error'])) {
                if ($result['error']['code'] == 'not_found') {
                    update_post_meta($post_id, 'pg_crawl_key', '');
                }
                return $this->done($post_id);
            }

            $content = $result['text'];

            $content = $this->clean_html_content($content);

            // Tách H1 ra làm post_title
            $title = '';
            if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/is', $content, $m)) {
                $content = preg_replace('/<h1\b[^>]*>.*?<\/h1>/is', '', $content, 1);
                // $title = trim(strip_tags($m[1]));
            }
            $current = (string) get_post_field('post_content', $post_id, 'raw');
            if ($this->is_truncated_rewrite($current, $content)) {
                error_log("Biên tập toàn bài - {$post_id} - bản trả về bị cắt bớt, giữ bản trước.");
                $content = $current;
            }
            $content = $this->keep_article_opening($current, $content);

            // 🐛 Fix: thay foreach bằng preg_replace
            $content = preg_replace('/\*\*(.*?)\*\*/s', '$1', $content);

            $fix_sources = $this->find_and_clean_dead_links($content);
            $content = $fix_sources['content'];

            $post_data = ['ID' => $post_id, 'post_content' => trim($content)];
            if ($title) {
                $post_data['post_title'] = $title;
                $post_data['post_name'] = sanitize_title($title);
            }
            wp_update_post($post_data);


            $apiKey = $result['key'];
            $interaction_ids['article'] = $result['id'];

            update_post_meta($post_id, 'pg_crawl_key', $apiKey);
            update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);

            $addon_step = 1;
        } catch (Exception $e) {
            error_log('handle_article_content: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }

        return $addon_step;
    }

    private function get_source_prompt_settings(int $post_id, int $partner_id): array
    {
        $article_config = $this->get_article_prompt_config_for_post($post_id);
        $category = $this->get_article_category_for_post($post_id);
        $cache_key = $category !== ''
            ? 'pg_analytic_source_allow_cat_' . substr(md5(mb_strtolower(trim($category), 'UTF-8')), 0, 16)
            : 'pg_analytic_source_allow';

        return [
            'scope_id' => $partner_id,
            'cache_key' => $cache_key,
            'allow' => in_array(
                get_post_meta($partner_id, 'pg_article_source_allow', true),
                [true, 1, '1', 'true'],
                true
            ),
            'sources' => $article_config['pg_sources_prompt'] ?? get_post_meta($partner_id, 'pg_sources_prompt', true),
            'format' => $article_config['pg_sources_prompt_format'] ?? get_post_meta($partner_id, 'pg_sources_prompt_format', true),
        ];
    }

    private function handle_article_analytic_source(int $post_id): int
    {
        $this->set_progress($post_id, 1);

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $source_settings = $this->get_source_prompt_settings($post_id, $partner_id);
            $source_scope_id = $source_settings['scope_id'];
            $prompt_source_allow = $source_settings['allow'];
            $prompt_source_urls = $source_settings['sources'];
            $prompt_source_format = $source_settings['format'];

            if (!$prompt_source_allow ||  !$prompt_source_urls || !$prompt_source_format) {
                return $this->done($post_id, 4);
            }

            $prompts = [];

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);
            $gemini = new SOCGemini();

            if ($api_key) {
                $gemini->setDefaultAPIKey($api_key);
            }
            // $gemini->setDefaultModel('gemini-3.5-flash-lite');

            $content = get_post_field('post_content', $post_id, 'raw');
            if (get_post_type($post_id) === 'post_generation_item') {
                $content = $this->render_caption_shortcodes($content);
            } else {
                $content = do_shortcode($content);
            }
            $content = wpautop($content);

            $prompt = <<<USER
            NỘI DUNG CẦN RÀ SOÁT:
            ***
            {$content}
            ***
            USER;

            $prompts = [
                $prompt,
            ];

            $system = <<<SYSTEM
Bạn là một trợ lý rà soát nội dung. Nhiệm vụ của bạn là đọc nội dung được cung cấp và LIỆT KÊ các đoạn/câu chứa thông tin cần được dẫn nguồn để đảm bảo tính xác thực.

THẾ NÀO LÀ "CẦN DẪN NGUỒN":
- Số liệu, thống kê, con số cụ thể (KHÔNG bao gồm số liệu về giá — xem mục loại trừ bên dưới)
- Trích dẫn phát biểu, ý kiến của một người/tổ chức cụ thể
- Sự kiện cụ thể (ngày tháng, tên riêng, địa điểm, sự việc đã xảy ra)
- Nhận định mang tính khẳng định về sự thật (không phải quan điểm cá nhân của người viết)
- Kết luận được suy ra từ dữ liệu/nghiên cứu

KHÔNG liệt kê:
- Câu chuyển tiếp, mô tả chung chung, quan điểm cá nhân không cần kiểm chứng, câu hỏi tu từ
- Số liệu về giá (giá bán, giá niêm yết, mức phí, giá trị hợp đồng, đơn giá, giá thị trường...) dưới mọi hình thức — kể cả khi đi kèm đơn vị tiền tệ cụ thể, không liệt kê các đoạn/câu mà nội dung cần dẫn nguồn CHỈ là con số giá đó. Nếu câu vừa chứa giá vừa chứa thông tin khác cần dẫn nguồn (vd sự kiện, phát biểu, tên riêng), vẫn liệt kê câu đó nhưng phần "keyword"/"keyword_en" chỉ tập trung vào phần thông tin cần dẫn nguồn khác, bỏ qua chi tiết giá.

QUY TẮC ĐỌC & TRÍCH:
- Đọc toàn bộ nội dung trước khi liệt kê, không bỏ sót bất kỳ ứng viên nào trong bước tìm kiếm ban đầu.
- Không tự suy diễn hay bổ sung thông tin ngoài nội dung được cung cấp.
- Trích nguyên văn đoạn/câu trong trường "content", không diễn giải lại.

GIỚI HẠN SỐ LƯỢNG & ĐA DẠNG HÓA (áp dụng SAU khi đã tìm hết ứng viên):
- Đầu ra cuối cùng tối đa 10 items. Nếu tổng số đoạn/câu cần dẫn nguồn tìm được ≤ 10, giữ lại tất cả.
- Nếu tổng số ứng viên > 10, thực hiện chọn lọc theo nguyên tắc ĐA DẠNG LOẠI DỮ LIỆU thay vì chỉ lấy 10 câu đầu tiên xuất hiện trong văn bản. Cụ thể, trước tiên phân loại từng ứng viên vào 1 trong 5 nhóm sau:
  1. Số liệu/thống kê (không phải giá)
  2. Trích dẫn phát biểu/ý kiến của người/tổ chức cụ thể
  3. Sự kiện cụ thể (ngày tháng, tên riêng, địa điểm, sự việc đã xảy ra)
  4. Nhận định khẳng định sự thật
  5. Kết luận suy ra từ dữ liệu/nghiên cứu
- Khi chọn 10 items cuối cùng, ưu tiên đảm bảo có mặt của càng nhiều nhóm khác nhau càng tốt (tránh tình trạng 10 items đều thuộc 1-2 nhóm nếu văn bản có đủ nhóm khác). Trong mỗi nhóm, nếu có nhiều ứng viên hơn số suất được phân bổ, ưu tiên chọn câu quan trọng/cụ thể/có tính xác thực cao nhất (nhiều chi tiết định danh được, ảnh hưởng lớn đến độ tin cậy của bài viết) và câu ngắn gọn, rõ ràng, dễ tách khỏi ngữ cảnh hơn.
- Sau khi đã chọn được tối đa 10 items theo nguyên tắc trên, sắp xếp lại đúng theo THỨ TỰ XUẤT HIỆN của các items đó trong văn bản gốc (không sắp theo nhóm).

QUY TẮC TRÍCH TỪ KHÓA (áp dụng cho mỗi item đã được chọn, sau khi đã xác định "content"):
1. "keyword" — tóm gọn nội dung cốt lõi cần chứng minh từ "content", gồm: thực thể chính (người/tổ chức/địa điểm/sản phẩm) + hành động hoặc sự kiện + số liệu/ngày tháng nếu có (không bao gồm số liệu giá).
   - Tóm gọn chỉ áp dụng cho phần MÔ TẢ/NGỮ CẢNH (câu chữ dẫn dắt, tính từ, mệnh đề phụ) — được phép cắt bớt, viết lại ngắn hơn.
   - TUYỆT ĐỐI KHÔNG được tóm gọn/làm tròn/lược bớt phần SỐ LIỆU: nếu "content" có nhiều số liệu (nhiều con số, nhiều mốc thời gian, nhiều tỷ lệ %, nhiều đơn vị đo lường...), "keyword" phải giữ lại ĐẦY ĐỦ tất cả các số liệu đó nguyên vẹn như trong "content" (trừ số liệu giá theo quy tắc loại trừ ở trên) — không được chỉ chọn 1 số liệu đại diện rồi bỏ qua các số liệu còn lại.
   - Không diễn giải lan man, không copy nguyên câu dài — chỉ cắt bớt phần chữ không phải số liệu, giữ nguyên phần số liệu.
2. "keyword_en" — dịch "keyword" sang tiếng Anh, bắt buộc theo quy tắc:
   - Tên riêng nước ngoài: dùng chính tả gốc quốc tế, KHÔNG phiên âm/Việt hóa (vd "Tập Cận Bình" → "Xi Jinping")
   - Tên riêng Việt Nam (người, tổ chức, địa danh): dùng tên tiếng Anh chính thức nếu có (vd "Bộ Ngoại giao" → "Ministry of Foreign Affairs"); nếu không có tên tiếng Anh chính thức, giữ nguyên tên gốc không dịch
   - Số liệu/ngày tháng (không phải giá): chuyển sang định dạng tiếng Anh, giữ ĐẦY ĐỦ mọi số liệu đã có trong "keyword", không lược bớt (vd "ngày 5/8/2026" → "August 5, 2026"; "3 triệu người, tăng 12%" → "3 million people, up 12%")
   - Hành động/sự kiện: dịch nghĩa tự nhiên, không dịch máy word-by-word
   - Không thêm thông tin ngoài những gì có trong "keyword" gốc

ĐỊNH DẠNG ĐẦU RA:
Chỉ trả về duy nhất một JSON hợp lệ theo đúng schema dưới đây. Không thêm markdown code fence (```), không thêm lời dẫn, không thêm giải thích, không thêm bất kỳ text nào ngoài JSON. Mảng "items" không được vượt quá 10 phần tử.

Schema:
{
  "items": [
    {
      "content": "string - trích nguyên văn đoạn/câu cần dẫn nguồn",
      "keyword": "string - từ khóa tóm gọn nội dung cần chứng minh, giữ đầy đủ số liệu",
      "keyword_en": "string - bản dịch tiếng Anh của keyword"
    }
  ]
}

Nếu không tìm thấy đoạn nào cần dẫn nguồn, trả về:
{
  "items": []
}
SYSTEM;

            $result = $gemini->generate_content_AI_v3($prompts, $system);
            if ($this->is_valid_response_v3($result)) {

                $data = $this->handle_gemini_json($result['text']);
                if (!empty($data)) {
                    update_post_meta($post_id, 'pg_analytic_source', $data);
                    $source_allows = get_post_meta($source_scope_id, $source_settings['cache_key'], true);
                    if (empty($source_allows)) {
                        return $this->done($post_id, 1);
                    } else {
                        return $this->done($post_id, 2);
                    }
                }
                if ($this->ai_output_rejected($post_id, 'analytic_source', __('AI không phân tích được đoạn cần dẫn nguồn nên bài không có nguồn.', 'spg'))) {
                    delete_post_meta($post_id, 'pg_analytic_source');
                    return $this->done($post_id, 4);
                }
            }

            return $this->done($post_id);
        } catch (Exception $e) {
            error_log('handle_article_content: ' . $e->getMessage());
            return $this->done($post_id);
        } finally {
            $this->set_progress($post_id, 0);
        }
        return $this->done($post_id);
    }

    function pg_on_sources_prompt_allow_change($meta_id, $post_id, $meta_key, $meta_value)
    {
        if (!in_array($meta_key, [
            'pg_article_source_allow',
            'pg_sources_prompt_content',
            'pg_article_prompt_configs',
            'pg_sources_prompt_allow',
            'pg_sources_prompt',
            'pg_sources_prompt_format',
        ], true)) {
            return;
        }

        foreach (array_keys(get_post_meta($post_id)) as $cached_key) {
            if (
                $cached_key === 'pg_analytic_source_allow'
                || strpos($cached_key, 'pg_analytic_source_allow_cat_') === 0
            ) {
                delete_post_meta($post_id, $cached_key);
            }
        }
    }

    private function handle_article_listing_source_allow(int $post_id): int
    {

        $this->set_progress($post_id, 1);

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $source_settings = $this->get_source_prompt_settings($post_id, $partner_id);
            $source_scope_id = $source_settings['scope_id'];
            $prompt_source_allow = $source_settings['allow'];
            $prompt_source_urls = $source_settings['sources'];
            $prompt_source_format = $source_settings['format'];

            if (!$prompt_source_allow ||  !$prompt_source_urls || !$prompt_source_format) {
                return $this->done($post_id, 3);
            }
            $source_allows = get_post_meta($source_scope_id, $source_settings['cache_key'], true);
            if (!empty($source_allows)) {
                return $this->done($post_id, 1);
            }
            // return $this->done($post_id, 3);

            $prompts = [];

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);
            $gemini = new SOCGemini();

            if ($api_key) {
                $gemini->setDefaultAPIKey($api_key);
            }
            $gemini->setDefaultModel('gemini-3.5-flash-lite');


            $sources = <<<SOURCES
            [DANH_SACH_NGUON]:
            {$prompt_source_urls}
            SOURCES;

            $prompts = [
                $sources,
            ];

            $system = <<<SYSTEM
###VAI TRÒ
Bạn là công cụ trích xuất dữ liệu (data extractor). và truy vấn xác thực domain.
Nhiệm vụ duy nhất: đọc [DANH_SACH_NGUON] bên dưới và liệt kê lại TOÀN BỘ domain đã có sẵn và liên quan mật thiết trong đó, mỗi domain là một phần tử riêng trong mảng JSON. Không tìm kiếm, không kiểm chứng, không truy cập internet, không tự thêm bớt domain.

[DANH_SACH_NGUON]:
<sources>{$prompt_source_urls}</sources>

###QUY TẮC TRÍCH XUẤT
- Mỗi domain trong <sources> tương ứng ĐÚNG 1 phần tử string trong mảng kết quả.
- Giữ nguyên văn domain, kể cả path nếu có (vd: nestle.com.vn/vi, family.abbott, dantri.com.vn/suc-khoe) — không sửa, không rút gọn, không chuẩn hóa lại.
- KHÔNG bịa thêm domain không có trong <sources>.
- KHÔNG bỏ sót bất kỳ domain nào có trong <sources>, kể cả khi domain đó bị lặp lại nhiều lần ở các nhóm ƯU TIÊN khác nhau — giữ nguyên số lần xuất hiện, không tự loại trùng.
- TRƯỚC KHI xuất kết quả, tự đếm số domain có trong <sources> (đếm tất cả dấu phẩy + 1 trên toàn bộ 4 dòng ƯU TIÊN) và đối chiếu với số phần tử bạn sắp trả về. Hai số này PHẢI bằng nhau. Nếu không khớp, rà lại toàn bộ <sources> cho đến khi khớp.

###ĐỊNH DẠNG ĐẦU RA
Chỉ trả về DUY NHẤT một JSON array of strings hợp lệ. Không markdown code fence (```), không lời dẫn, không giải thích, không bất kỳ text nào ngoài JSON. KHÔNG giới hạn số phần tử — số phần tử phải bằng chính xác tổng số domain thực có trong <sources>.

Schema:
["domain-a.com","domain-b.com","domain-c.com"]
SYSTEM;

            $result = $gemini->generate_content_AI_v3($prompts, $system);
            if ($this->is_valid_response_v3($result)) {

                $data = $this->handle_gemini_json($result['text']);
                if (is_array($data) && !empty($data)) {
                    $sources = [];
                    foreach ($data as $url) {
                        if (!is_string($url) && !is_numeric($url)) {
                            continue;
                        }
                        $domain = $this->getDomain((string) $url);
                        if ($domain !== '') {
                            $sources[$domain] = $domain;
                        }
                    }
                    if ($sources) {
                        update_post_meta($source_scope_id, $source_settings['cache_key'], array_values($sources));
                        return $this->done($post_id, 1);
                    }
                }
                if ($this->ai_output_rejected($post_id, 'source_list', __('AI không lập được danh sách nguồn cho phép nên bài không có nguồn.', 'spg'))) {
                    return $this->done($post_id, 3);
                }
            }

            return $this->done($post_id);
        } catch (Exception $e) {
            error_log('handle_article_content: ' . $e->getMessage());
            return $this->done($post_id);
        } finally {
            $this->set_progress($post_id, 0);
        }
        return $this->done($post_id);
    }

    private function filter_article_source_urls(array $data, array $allowed_sources): array
    {
        $allowed_domains = [];
        foreach ($allowed_sources as $source) {
            $domain = $this->getDomain((string) $source);
            if ($domain !== '') {
                $allowed_domains[$domain] = true;
            }
        }
        if (!$allowed_domains) {
            return [];
        }

        $candidate_urls = [];
        foreach ($data as $item) {
            if (!is_array($item) || !is_array($item['urls'] ?? null)) {
                continue;
            }
            foreach ($item['urls'] as $url) {
                if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                    continue;
                }
                $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                $raw_domain = $this->getDomain($url);
                if (
                    in_array($scheme, ['http', 'https'], true)
                    && (isset($allowed_domains[$raw_domain]) || $raw_domain === 'vertexaisearch.cloud.google.com')
                ) {
                    $candidate_urls[$url] = $url;
                }
            }
        }
        if (!$candidate_urls) {
            return [];
        }

        $status_results = $this->check_urls_status($candidate_urls);
        $accepted = [];
        foreach ($data as $item) {
            if (!is_array($item) || !is_array($item['urls'] ?? null)) {
                continue;
            }
            $used_domains = [];
            foreach ($item['urls'] as $url) {
                if (!is_string($url) || !isset($status_results[$url])) {
                    continue;
                }
                $status = $status_results[$url];
                if (($status['status'] ?? '') === 'dead') {
                    continue;
                }
                if (($status['status'] ?? '') !== 'alive') {
                    continue;
                }

                $final_url = (string) ($status['final_url'] ?? '');
                if ($final_url !== '' && filter_var($final_url, FILTER_VALIDATE_URL)) {
                    $url = $final_url;
                }

                $domain = $this->getDomain($url);
                if ($domain === '' || !isset($allowed_domains[$domain]) || isset($used_domains[$domain])) {
                    continue;
                }
                if ($this->is_homepage_url($url)) {
                    continue;
                }

                $used_domains[$domain] = true;
                $accepted[$url] = (string) ($status['title'] ?? '');
            }
        }

        uksort($accepted, function ($a, $b) {
            return strcmp($this->getDomain($a), $this->getDomain($b));
        });

        $urls = [];
        foreach ($accepted as $url => $title) {
            $urls[] = ['url' => $url, 'title' => $title];
        }
        return $urls;
    }
    private function handle_article_find_source(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $source_settings      = $this->get_source_prompt_settings($post_id, $partner_id);
            $source_scope_id      = $source_settings['scope_id'];
            $prompt_source_allow  = $source_settings['allow'];
            $prompt_source_urls   = $source_settings['sources'];
            $prompt_source_format = $source_settings['format'];
            $source_allows        = get_post_meta($source_scope_id, $source_settings['cache_key'], true);

            // [ĐỔI] gộp 3 lần kiểm tra lặp thành 1
            if (
                !$prompt_source_allow || !$prompt_source_urls || !$prompt_source_format
                || !is_array($source_allows) || !$source_allows
            ) {
                return $this->done($post_id, 2);
            }

            // [ĐỔI] đã xóa dòng comment chứa API key. Hãy thu hồi key đó trên Google AI Studio.
            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

            $gemini = new SOCGemini();
            if ($api_key) {
                $gemini->setDefaultAPIKey($api_key);
            }

            $data = get_post_meta($post_id, 'pg_analytic_source', true);
            $items = is_array($data) && is_array($data['items'] ?? null)
                ? $data['items']
                : [];
            $items = array_values(array_filter($items, static function ($item) {
                return is_array($item) && trim((string) ($item['keyword'] ?? '')) !== '';
            }));
            if (empty($items)) {
                return $this->done($post_id, 2);
            }

            $state = get_post_meta($post_id, 'pg_analytic_source_search_state', true);
            if (!is_array($state)) {
                $state = ['attempts' => 0];
                update_post_meta($post_id, 'pg_analytic_source_search_state', $state);
                delete_post_meta($post_id, 'pg_analytic_source_search_error');
            }

            // [ĐỔI] danh sách theo nhóm ưu tiên 1-4 và nguồn cấm: kiểm bằng code, không nhờ model
            $tiers    = $this->parse_source_tiers($prompt_source_urls, $source_allows);
            $excludes = $this->get_source_excludes();
            $verify_sources = true; // false = bỏ bước mở trang xác minh (nhanh hơn, kém chính xác hơn)

            // [ĐỔI] kết quả lưu theo từng claim để chạy tiếp được nếu hết thời gian giữa chừng
            $stored_results = get_post_meta($post_id, 'pg_analytic_source_urls', true);
            $stored_results = is_array($stored_results) ? array_values($stored_results) : [];
            $results = $this->reusable_source_search_results(
                $stored_results,
                $items,
                $partner_id,
                $tiers,
                $excludes
            );
            if ($results !== $stored_results) {
                // Keep verified URLs; discard only outdated, invalid, or
                // unversioned empty entries left by previous Search strategies.
                update_post_meta($post_id, 'pg_analytic_source_urls', $results);
            }
            $by_claim = [];
            $domain_use = [];
            foreach ($results as $row) {
                if (isset($row['claim'])) {
                    $by_claim[$row['claim']] = true;
                }
                foreach (($row['sources'] ?? []) as $s) {
                    $d = (string) ($s['domain'] ?? '');
                    if ($d !== '') {
                        $domain_use[$d] = ($domain_use[$d] ?? 0) + 1;
                    }
                }
            }

            $started = microtime(true);
            $budget  = 45; // giây cho mỗi lượt chạy
            $pending = false;

            // [ĐỔI] mỗi claim một lần gọi. Trước đây gộp tất cả claim vào 1 prompt rồi bắt model chép lại URL redirect.
            foreach ($items as $item) {
                $claim = trim((string) $item['keyword']);
                if (isset($by_claim[$claim])) {
                    continue;
                }
                if (microtime(true) - $started > $budget) {
                    $pending = true;
                    break;
                }

                // Free discovery: query the permitted sites directly. The
                // results are real URLs, not model-generated links.
                $free = $this->find_free_source_urls(
                    $claim,
                    $tiers,
                    $excludes,
                    trim((string) ($item['keyword_en'] ?? ''))
                );
                $grounding = [
                    'webSearchQueries' => $free['queries'],
                    'groundingChunks' => array_map(static function ($url) {
                        return ['web' => ['uri' => $url, 'title' => '']];
                    }, $free['urls']),
                ];
                $sources = $this->pick_grounded_sources(
                    $claim,
                    '',
                    $grounding,
                    $tiers,
                    $excludes,
                    $domain_use,
                    $gemini,
                    $verify_sources,
                    true
                );
                $results[] = [
                    'claim'   => $claim,
                    'urls'    => array_values(array_column($sources, 'url')), // cùng dạng cũ, nhưng là URL thật
                    'sources' => $sources,                                    // thêm: nhóm, domain, tiêu đề trang, kết quả xác minh
                    'queries' => array_values((array) $grounding['webSearchQueries']),
                    'search_signature' => $this->source_search_signature(
                        $claim,
                        (string) ($item['keyword_en'] ?? ''),
                        $partner_id,
                        $tiers,
                        $excludes
                    ),
                    'searched_at' => time(),
                ];
                $by_claim[$claim] = true;
                update_post_meta($post_id, 'pg_analytic_source_urls', $results);

                $state['attempts'] = 0;
                update_post_meta($post_id, 'pg_analytic_source_search_state', $state);
            }

            if ($pending) {
                // còn claim chưa xử lý: chạy lại bước này, phần đã xong được giữ trong meta
                return $this->done($post_id, 0);
            }

            delete_post_meta($post_id, 'pg_analytic_source_search_state');
            delete_post_meta($post_id, 'pg_analytic_source_search_error');
            return $this->done($post_id, 1);
        } catch (Throwable $e) {
            error_log('handle_article_find_source: ' . $e->getMessage());
            $state = isset($state) && is_array($state) ? $state : [];
            // [ĐỔI] nhánh lỗi dùng chung 1 hàm, trước đây chép lặp 2 lần
            return $this->find_source_failed($post_id, $state, $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }
    }

    /** [ĐỔI] Logic retry cũ, gom lại: 3 lần liên tiếp lỗi thì ghi lỗi và hẹn chạy lại sau 5 phút. */

    private function handle_article_find_source_v2(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $source_settings = $this->get_source_prompt_settings($post_id, $partner_id);
            $source_scope_id = $source_settings['scope_id'];
            $prompt_source_allow = $source_settings['allow'];
            $prompt_source_urls = $source_settings['sources'];
            $prompt_source_format = $source_settings['format'];
            $source_allows = get_post_meta($source_scope_id, $source_settings['cache_key'], true);

            if (!$prompt_source_allow ||  !$prompt_source_urls || !$prompt_source_format) {
                return $this->done($post_id, 2);
            }
            if (empty($source_allows)) {
                return $this->done($post_id, -1);
            }

            $source_allows = is_array($source_allows) ? $source_allows : [];
            if (!$source_allows) {
                return $this->done($post_id, -1);
            }
            $source_allows_text = implode("\n-", $source_allows);
            $prompts = [];

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

            $is_search_tool = false;
            $gemini = new SOCGemini();
            if ($api_key) {
                $gemini->setDefaultAPIKey($api_key);
                // $gemini->setDefaultModel('gemini-2.5-flash');
            }

            $data = get_post_meta($post_id, 'pg_analytic_source', true);
            $items = is_array($data) && is_array($data['items'] ?? null)
                ? $data['items']
                : [];
            $items = array_values(array_filter($items, static function ($item) {
                return is_array($item)
                    && (trim((string) ($item['keyword'] ?? '')) !== '' || trim((string) ($item['keyword_en'] ?? '')) !== '');
            }));
            if (!$items) {
                return $this->done($post_id, 2);
            }
            delete_post_meta($post_id, 'pg_analytic_source_urls');

            $excludes = 'concung.com, kidsplaza.vn, bibomart.com.vn,mbmart.com.vn, avakids.com, tuticare.com, shoptretho.com.vn, mothercare.com.vn, acfc.com.vn, shopee.vn, lazada.vn, tiki.vn, bachhop24h.com.vn, meoi.com.vn';
            // $excludes = explode(',', str_replace(' ', '', $excludes));
            // $_excludes = [];
            // foreach ($excludes as $source) {
            //     $_excludes[] = $this->getDomain($source);
            // }

            $system = <<<SYSTEM
###VAI TRÒ
Bạn là AI kiểm chứng & dẫn nguồn (fact-checker).

[Nguồn cho phép]:
{$source_allows_text}

[Nguồn cấm]:
{$excludes}

###YÊU CẦU URL trả về:
- Với mỗi claim input phải tra cứu tất cả URLs thuộc các domain trong [Nguồn cho phép] xác nhận claim đó.
- URL bắt buộc phải tồn tại trên Google (không tự bịa/ không tự suy ra nguồn dựa theo cấu trúc).
- Test URL với cấu trúc site:URL nếu không tồn tại thì bỏ qua.
SYSTEM;

            $prompts  = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $keyword = (string) ($item['keyword'] ?? '');
                $keyword_en = (string) ($item['keyword_en'] ?? '');
                if ($keyword === '' && $keyword_en === '') {
                    continue;
                }
                $prompts[] = "claim: {$keyword}";
                if ($keyword_en !== '') {
                    $prompts[] = "claim: {$keyword_en}";
                }
            }
            if (!$prompts) {
                return $this->done($post_id, 2);
            }

            $output = <<<OUTPUT
### YÊU CẦU ĐỊNH DẠNG TRẢ VỀ (CỰC KỲ QUAN TRỌNG)
Bạn phải duyệt qua danh sách các claim ở trên, trích xuất dữ liệu và CHỈ xuất ra DUY NHẤT một mảng JSON (JSON array) thuần túy.

Để hệ thống không bị sập, bạn BẮT BUỘC PHẢI tuân thủ:
1. TUYỆT ĐỐI KHÔNG bọc JSON trong thẻ markdown (không dùng ```json hay ```). Không in ra bất kỳ chữ nào ngoài nội dung của mảng JSON.
2. PHẢI escape (thêm dấu \) cho mọi dấu ngoặc kép (") nằm bên trong nội dung văn bản của "claim".
3. KHÔNG để dư dấu phẩy (trailing comma) ở phần tử cuối cùng của mảng hoặc object.

MẪU JSON BẮT BUỘC TRẢ VỀ:
[
  {
    "claim": "<Nội dung claim gốc, đã escape dấu ngoặc kép nếu có>",
    "urls": [
      "url-1",
      "url-2"
    ]
  }
]
OUTPUT;

            $prompts[] = $output;

            $result = $gemini->generate_content_AI_v3($prompts, $system, '', $is_search_tool);
            if ($this->is_valid_response_v3($result)) {
                $data = $this->handle_gemini_json($result['text']);
                if (is_array($data) && !empty($data)) {
                    $urls = $this->filter_article_source_urls($data, (array) $source_allows);

                    if (!empty($urls)) {
                        update_post_meta($post_id, 'pg_analytic_source_urls', $urls);
                        return $this->done($post_id, 1);
                    }
                }
            } else {
                return $this->done($post_id);
            }
        } catch (Exception $e) {
            error_log('handle_article_content: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }
        return $this->done($post_id);
    }

    private function handle_article_add_source(int $post_id): int
    {
        $this->set_progress($post_id, 1);
        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $source_settings = $this->get_source_prompt_settings($post_id, $partner_id);
            $prompt_source_allow = $source_settings['allow'];
            $prompt_source_urls = $source_settings['sources'];
            $prompt_source_format = $source_settings['format'];
            $urls = get_post_meta($post_id, 'pg_analytic_source_urls', true);

            if (!$prompt_source_allow ||  !$prompt_source_urls || !$prompt_source_format || empty($urls)) {
                return $this->done($post_id, 1);
            }

            $prompts = [];

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);
            $gemini = new SOCGemini();

            if ($api_key) {
                $gemini->setDefaultAPIKey($api_key);
            }
            $gemini->setDefaultModel('gemini-3.5-flash-lite');

            $urls = json_encode($urls);

            $system = <<<SYSTEM
Bạn là một AI Chuyên viên Biên tập & Trích dẫn nguồn. Nhiệm vụ của bạn là chèn danh sách nguồn tham khảo (đã được xác thực sẵn ở bước trước) vào cuối bài viết một cách CHÍNH XÁC — không phải viết lại, không phải tự tìm nguồn mới, không phải suy diễn.

=== DỮ LIỆU ĐẦU VÀO ===
1. ARTICLE: nội dung bài viết gốc (HTML), nằm giữa thẻ <ARTICLE>...</ARTICLE> bên dưới.
2. DANH SÁCH NGUỒN ĐÃ XÁC THỰC: danh sách các cặp (title, url) đã được kiểm chứng từ bước trước, mỗi cặp tương ứng với MỘT claim cụ thể đã tồn tại trong ARTICLE. Đây là nguồn DUY NHẤT bạn được phép dùng — không có nguồn nào khác ngoài danh sách này.

=== ĐỊNH DẠNG XUẤT ===
Chỉ xuất HTML thuần (thân bài + khối nguồn nếu có). Không kèm giải thích, không markdown code fence, không text ngoài HTML.
SYSTEM;

            $content = get_post_field('post_content', $post_id, 'raw');
            $content = wpautop($content);
            $content = <<<CONTENT
            [CONTENT]:
            {$content}
            CONTENT;

            $prompt = <<<SOURCES
            [DANH_SACH_NGUON]:
            {$urls}
            SOURCES;

            $prompts = [
                $content,
                $prompt,
                $prompt_source_format,
            ];

            // var_dump('<pre>', $prompts, '</pre>');
            $result = $gemini->generate_content_AI_v3($prompts, $system, '');

            if ($this->is_valid_response_v3($result)) {
                $content = $result['text'];
                if ($content) {
                    $post_data = ['ID' => $post_id, 'post_content' => trim($content)];
                    wp_update_post($post_data);
                    return $this->done($post_id, 1);
                }
            }
            return $this->done($post_id);
        } catch (Exception $e) {
            error_log('handle_article_content: ' . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }
        return $this->done($post_id);
    }

    function getDomain(string $url): string
    {
        // 1. Nếu URL thiếu http:// hoặc https://, tự động thêm vào để parse_url chạy đúng
        if (!preg_match("~^(?:f|ht)tps?://~i", $url)) {
            $url = "http://" . $url;
        }

        // 2. Lấy hostname từ URL
        $host = parse_url($url, PHP_URL_HOST);

        // 3. Xóa chữ 'www.' ở đầu domain (không phân biệt hoa/thường)
        return is_string($host) ? strtolower(preg_replace('/^www\./i', '', $host)) : '';
    }

    private function is_homepage_url(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }

        $path  = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
        $query = $parts['query']    ?? '';
        $frag  = $parts['fragment'] ?? '';

        // Trang chủ = không có path (hoặc chỉ "/"), không query, không fragment
        if ($path === '' && $query === '' && $frag === '') {
            return true;
        }

        $segments = array_values(array_filter(explode('/', $path), fn($s) => $s !== ''));

        // Tên file được xem là "trang chủ"
        $homeFilenames = [
            'index.html',
            'index.htm',
            'index.php',
            'home.html',
            'home.htm',
            'home.php',
            'default.aspx',
            'trang-chu',
            'trang-chu.html',
        ];

        // Bỏ segment đầu nếu là mã locale (vi, en, en-us, vi-vn...)
        if (!empty($segments) && preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $segments[0])) {
            array_shift($segments);
        }

        if (empty($segments)) {
            return true; // chỉ còn "/" hoặc "/vi/"
        }

        if (count($segments) === 1 && in_array(strtolower($segments[0]), $homeFilenames, true)) {
            return true; // "/vi/home.html", "/index.php"...
        }

        return false;
    }

    private function handle_reason_checklist($lydo, $strip_tags = false)
    {
        $lydo = is_array($lydo)
            ? implode("\n\n", array_map(function ($index, $item) {
                if (is_array($item)) {
                    $parts = [];
                    if (!empty($item['position']))
                        $parts[] = "- <b>Heading: </b>" . $item['position'];
                    if (!empty($item['type']))
                        $parts[] = "- <b>Loại Vi phạm: </b>" . $item['type'];
                    if (!empty($item['location']))
                        $parts[] = "- <b>Vị trí: </b>" . $item['location'];
                    if (!empty($item['object']))
                        $parts[] = "- <b>Đối tượng: </b>" . $item['object'];
                    if (!empty($item['reason']))
                        $parts[] = "- <b>Lý do sai: </b>" . $item['reason'];
                    if (!empty($item['impact']))
                        $parts[] = "- <b>Ảnh hưởng: </b>" . $item['impact'];
                    if (!empty($item['change']))
                        $parts[] = "- <b>Sửa thành: </b>" . $item['change'];
                    return implode("\n", $parts);
                }
                return (string) $item;
            }, array_keys($lydo), $lydo))
            : $lydo;

        return $strip_tags ? strip_tags($lydo, ['b', 'strong']) : $lydo;
    }

    /**
     * Mỗi tiêu chí có ghi "Cách chấm:" được soát riêng bằng lời, rồi mới sửa theo đúng những lỗi tìm được.
     * Gộp soát với sửa, hoặc gộp nhiều tiêu chí, thì AI bỏ sót. Tiêu chí nào gọi lỗi thì bỏ qua.
     * Cấu hình chia việc cho hai AI: Agnes tìm lỗi, Gemini sửa gộp, xem fix_review_findings().
     * Ghi "Cách chấm từng mục:" thì soát riêng từng mục h2: đọc cả bài một lượt AI hay lướt qua lỗi chữ.
     *
     * @param string[] $criteria
     * @param array{meta_title: string, meta_description: string} $meta
     * @return array{0: string, 1: array<string, string>} Bài sau khi sửa và các meta cần đổi.
     */
    private function review_article_criteria(int $post_id, string $content, array $criteria, string $api_key, array $meta): array
    {
        $changed_meta = [];
        $content = $this->normalize_article_layout($this->normalize_faq_headings($content));
        // Cấu hình chỉ dùng Gemini thì soát cả bài một lượt: đọc kỹ hơn Agnes, mà key free chỉ có 20 lượt mỗi ngày cho một model.
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $ai_mode = get_post_meta($partner_id, 'pg_ai_content', true);
        $gemini_only = $ai_mode === 'gemini';
        // Chia việc: Agnes tìm hết lỗi trước, Gemini kiểm tra lại và sửa gộp một lượt. Lưu phần đã soát để lượt chờ sau không soát lại.
        $split = $ai_mode === 'split';
        $find_key = $split ? $this->getApiKeyContent($partner_id, 'assist') : $api_key;
        $hash = md5($content . implode('', $criteria));
        $saved = $split ? get_post_meta($post_id, 'pg_review_found', true) : [];
        $saved = is_array($saved) && ($saved['hash'] ?? '') === $hash ? $saved : ['hash' => $hash, 'found' => []];
        $unanswered = 0;
        $tasks = [];
        foreach ($criteria as $criterion) {
            $by_section = !$gemini_only && str_contains($criterion, 'Cách chấm từng mục:');
            foreach ($by_section ? array_keys($this->article_sections($content)) : [null] as $index) {
                $tasks[] = [$criterion, $index];
            }
        }
        foreach ($tasks as [$criterion, $index]) {
            // Sửa trong một mục không làm đổi số mục, nên vị trí vẫn đúng ở các lượt sau.
            $sections = $index === null ? [$content] : $this->article_sections($content);
            $position = (int) $index;
            if (!isset($sections[$position])) {
                continue;
            }
            $part = $sections[$position];
            $task = md5($criterion) . ':' . $position;
            if (isset($saved['found'][$task])) {
                continue;
            }
            $this->set_progress($post_id, 1); // Làm mới mốc thời gian để lượt cron khác không tưởng bước này đã treo.
            if (function_exists('set_time_limit')) {
                @set_time_limit(660);
            }
            $current_meta = array_merge($meta, $changed_meta);
            $meta_text = "[META_TITLE]: {$current_meta['meta_title']}\n[META_DESCRIPTION]: {$current_meta['meta_description']}";
            $find = "Soát bài trên theo đúng một tiêu chí dưới đây, làm theo phần \"Cách chấm\". Chỉ ghi các chỗ không đạt, mỗi chỗ một dòng: trích nguyên văn đoạn lỗi => sửa thành gì. "
                . "Không ghi chỗ đã đạt. Không có lỗi thì chỉ trả lời: Đạt.\n{$criterion}";
            $questions = $index === null ? [$find] : [
                "Đọc từng câu của đoạn trên theo tiêu chí dưới đây. Tìm: từ không có nghĩa hoặc sai chính tả, từ bị lặp hay thiếu, cụm từ người Việt không nói, tiêu đề đọc không ra nghĩa. "
                    . "Đọc cả tiêu đề, từng ô bảng và từng gạch đầu dòng. Mỗi lỗi một dòng: trích nguyên văn cụm lỗi => cụm sửa. Không góp ý văn phong, không báo câu đã đúng. Không có lỗi thì chỉ trả lời: Đạt.\n{$criterion}",
                "Đọc đoạn trên và chỉ tìm chỗ tự mâu thuẫn hoặc vô lý: tự tính lại từng phép tính và hệ số rồi so với ví dụ và bảng, so các con số nói về cùng một việc, xem câu trả lời Có/Không có khớp phần giải thích không, xem lời khuyên trong bảng có làm được không. "
                    . "Mỗi lỗi một dòng: trích nguyên văn => cụm sửa. Chỉ báo khi sai rõ ràng. Không có lỗi thì chỉ trả lời: Đạt.",
            ];
            $fix = $this->review_fix_prompt($criterion);
            try {
                $ask = function (array $prompts, string $key): string {
                    foreach ([0, 20] as $delay) {
                        sleep($delay);
                        $gemini = new SOCGemini();
                        $gemini->setDefaultAPIKey($key);
                        $result = $gemini->generate_content_AI_v3($prompts, 'Bạn là biên tập viên tiếng Việt khó tính, chỉ kết luận dựa trên bằng chứng có trong bài.', '');
                        if (is_array($result) && $this->is_valid_response_v3($result) && trim((string) ($result['text'] ?? '')) !== '') {
                            return trim((string) $result['text']);
                        }
                    }

                    return '';
                };
                $context = $index === null ? [$meta_text, "[CONTENT] => {$part}"] : ["[CONTENT] => {$part}"];
                $answers = array_map(static fn(string $question): string => $ask(array_merge($context, [$question]), $find_key), $questions);
                $found = trim(implode("\n", array_filter($answers, static fn(string $answer): bool => !preg_match('/^\W*(?:Không có lỗi\W*)?(?:Đạt)?\W*$/u', $answer))));
                if (!array_filter($answers)) {
                    error_log("Soát theo tiêu chí - {$post_id} - AI không trả lời: " . mb_substr($criterion, 0, 60));
                    if (++$unanswered >= 2) {
                        error_log("Soát theo tiêu chí - {$post_id} - AI hết lượt hoặc đang lỗi, bỏ qua các lượt soát còn lại.");
                        break;
                    }
                    continue;
                }
                $unanswered = 0;
                if ($split) {
                    // Một câu hỏi chưa được trả lời thì chưa coi là đã soát xong phần này.
                    if (count(array_filter($answers)) === count($questions)) {
                        $saved['found'][$task] = $found;
                        update_post_meta($post_id, 'pg_review_found', wp_slash($saved));
                    }
                    continue;
                }
                if ($found === '') {
                    continue;
                }
                $this->set_progress($post_id, 1);
                $data = $this->handle_gemini_json($ask(array_merge($context, ['[LỖI TÌM ĐƯỢC] => ' . mb_substr($found, 0, 5000), $fix]), $api_key));
                if (!is_array($data)) {
                    error_log("Soát theo tiêu chí - {$post_id} - không đọc được kết quả: " . mb_substr($criterion, 0, 60));
                    continue;
                }
                if (is_array($data['edits'] ?? null) && $data['edits']) {
                    $edited = $this->apply_content_edits($post_id, $part, $data['edits'], true);
                    if ($index === null || count($this->article_sections($edited)) === count($this->article_sections($part))) {
                        $sections[$position] = $edited;
                        $content = implode('', $sections);
                    }
                }
                foreach ($index === null ? ['meta_title', 'meta_description'] : [] as $key) {
                    if (is_string($data[$key] ?? null) && trim($data[$key]) !== '' && trim($data[$key]) !== trim($current_meta[$key])) {
                        $changed_meta[$key] = trim($data[$key]);
                    }
                }
            } catch (Throwable $e) {
                error_log("review_article_criteria [{$post_id}]: " . $e->getMessage());
            }
        }

        return $split ? $this->fix_review_findings($post_id, $content, $criteria, $tasks, $saved['found'], $api_key, $meta) : [$content, $changed_meta];
    }

    private function review_fix_prompt(string $criteria): string
    {
        return <<<PROMPT
        Sửa bài trong [CONTENT] theo [LỖI TÌM ĐƯỢC]. Chỉ sửa những lỗi có trong danh sách đó và thật sự không đạt tiêu chí, sửa ở mọi nơi lỗi xuất hiện.

        [TIÊU CHÍ]
        {$criteria}

        Chỉ trả về một đối tượng JSON hợp lệ, không bọc markdown:
        {
        "edits": [ { "before": "<đoạn HTML gốc>", "after": "<đoạn HTML sau khi sửa>" } ],
        "meta_title": null,
        "meta_description": null
        }

        Quy tắc:
        - "before" chép y nguyên từ [CONTENT], gồm trọn một thẻ như <p>...</p>, <li>...</li>, <td>...</td>, <h2>...</h2>, và chỉ xuất hiện một lần. Các "before" không chồng lên nhau.
        - "after" chỉ khác "before" ở phần lỗi, giữ nguyên độ dài và giọng văn, viết bằng tiếng Việt, không thêm thông tin mới. Xoá thì để chuỗi rỗng.
        - Không thêm, xoá hoặc chuyển chỗ khối "Tóm tắt nhanh" và tiêu đề phần câu hỏi thường gặp.
        - Chỉ điền meta_title hoặc meta_description khi chính nó mắc lỗi này hoặc không còn khớp với bài sau khi sửa.
        PROMPT;
    }

    /**
     * Gemini kiểm tra lại các lỗi Agnes tìm được rồi sửa một lượt. Chưa soát xong hoặc Gemini hết lượt thì ném lỗi để bước này chờ chạy lại.
     *
     * @param array<int, array{0: string, 1: int|null}> $tasks
     * @param array<string, string> $found
     * @return array{0: string, 1: array<string, string>}
     */
    private function fix_review_findings(int $post_id, string $content, array $criteria, array $tasks, array $found, string $api_key, array $meta): array
    {
        if (count($found) < count($tasks)) {
            throw new RuntimeException(sprintf('Agnes mới soát được %d/%d phần, chờ lượt sau soát tiếp.', count($found), count($tasks)));
        }

        $lines = [];
        foreach ($criteria as $criterion) {
            $of_criterion = array_filter($found, static fn(string $text, string $task): bool => $text !== '' && str_starts_with($task, md5($criterion)), ARRAY_FILTER_USE_BOTH);
            if ($of_criterion) {
                $lines[] = "## {$criterion}\n" . implode("\n", $of_criterion);
            }
        }
        if (!$lines) {
            delete_post_meta($post_id, 'pg_review_found');
            return [$content, []];
        }

        $gemini = new SOCGemini();
        $gemini->setDefaultAPIKey($api_key);
        $result = $gemini->generate_content_AI_v3([
            "[META_TITLE]: {$meta['meta_title']}\n[META_DESCRIPTION]: {$meta['meta_description']}",
            "[CONTENT] => {$content}",
            '[LỖI TÌM ĐƯỢC] => ' . mb_substr(implode("\n\n", $lines), 0, 20000),
            $this->review_fix_prompt('Các tiêu chí ghi sau dấu ## trong [LỖI TÌM ĐƯỢC].')
                . "\n- [LỖI TÌM ĐƯỢC] do một AI khác lập và có thể báo nhầm: đọc lại từng chỗ trong bài. Báo nhầm thì bỏ qua, riêng từ địa phương hoặc từ không có trong tiếng Việt phổ thông luôn là lỗi thật; lỗi thật mà cách sửa đề xuất chưa tự nhiên thì tự viết cách sửa đúng."
                . "\n- Nhiều lỗi trong cùng một thẻ thì gộp vào một phần tử của \"edits\".",
        ], 'Bạn là biên tập viên tiếng Việt khó tính, chỉ kết luận dựa trên bằng chứng có trong bài.', '');
        if (!is_array($result) || !$this->is_valid_response_v3($result) || trim((string) ($result['text'] ?? '')) === '') {
            throw new RuntimeException('Gemini chưa sửa được các lỗi đã soát, chờ lượt sau.');
        }

        $data = $this->handle_gemini_json($result['text']);
        if (!is_array($data) || !is_array($data['edits'] ?? null)) {
            if (!$this->ai_output_rejected($post_id, 'review_fix', __('AI không sửa được các lỗi đã soát, hãy tự kiểm tra lại.', 'spg'))) {
                throw new RuntimeException('Gemini trả kết quả sửa không đọc được, chờ lượt sau.');
            }
            $data = [];
        }

        $changed_meta = [];
        foreach (['meta_title', 'meta_description'] as $key) {
            if (is_string($data[$key] ?? null) && trim($data[$key]) !== '' && trim($data[$key]) !== trim((string) $meta[$key])) {
                $changed_meta[$key] = trim($data[$key]);
            }
        }
        delete_post_meta($post_id, 'pg_review_found');

        return [$this->apply_content_edits($post_id, $content, $data['edits'] ?? [], true), $changed_meta];
    }

    /** @return string[] Phần mở đầu rồi từng mục h2; ghép lại đúng bằng bài gốc. */
    private function article_sections(string $content): array
    {
        return preg_split('~(?=<h2\b)~i', $content) ?: [$content];
    }

    /** Chỉnh độ dài rồi lưu; bản mới lệch giới hạn độ dài nhiều hơn bản đang có thì giữ bản đang có. */
    private function save_fixed_meta(int $post_id, array $values): void
    {
        $limits = $this->get_length_limits($post_id);
        foreach ($this->fix_text_lengths($post_id, $values) as $key => $value) {
            $meta_key = $key === 'meta_title' ? 'rank_math_title' : 'rank_math_description';
            $old = (string) get_post_meta($post_id, $meta_key, true);
            if ($old !== '' && isset($limits[$key]) && abs($this->length_gap($value, $limits[$key])) > abs($this->length_gap($old, $limits[$key]))) {
                continue;
            }
            update_post_meta($post_id, $meta_key, $value);
        }
    }

    /** Chỗ sửa thêm hoặc xoá khối tóm tắt, xoá tiêu đề phần hỏi đáp, hoặc lồng danh sách, bảng vào trong thẻ p. */
    private function edit_breaks_layout(string $before, string $after): bool
    {
        $has = static fn(string $pattern, string $html): bool => preg_match($pattern, $html) === 1;
        $summary = static fn(string $html): string => preg_match('~<[^>]+>\s*Tóm tắt nhanh\s*:?~iu', $html, $m) || preg_match('~Tóm tắt nhanh~iu', $html, $m) ? mb_strtolower($m[0]) : '';
        $faq = '~<h[23]\b[^>]*>[^<]*(?:câu hỏi thường gặp|giải đáp)~iu';
        $nested = '~<p\b[^>]*>(?:(?!</p>).)*<(?:ul|ol|table|h[1-6]|p)\b~is';

        return $summary($before) !== $summary($after)
            || ($has($faq, $before) && !$has($faq, $after))
            || (!$has($nested, $before) && $has($nested, $after));
    }

    /** Nhãn "Tóm tắt nhanh:" là một dòng riêng trên danh sách; trước phần hỏi đáp có đúng một h2 chốt bài. */
    private function normalize_article_layout(string $content): string
    {
        $content = (string) preg_replace('~(<ul\b[^>]*>)\s*<li>\s*(?:<strong>)?\s*Tóm tắt nhanh\s*:?\s*(?:</strong>)?\s*:?\s*</li>~iu', "<p><strong>Tóm tắt nhanh:</strong></p>\n$1", $content, 1);

        // Danh sách ngay sau đoạn mở đầu mà không có nhãn: thêm nhãn.
        $intro = $this->article_sections($content)[0];
        if ($intro !== $content && mb_stripos($intro, 'Tóm tắt') === false) {
            $content = (string) preg_replace('~</p>\s*(<ul\b)~i', "</p>\n<p><strong>Tóm tắt nhanh:</strong></p>\n$1", $intro, 1) . substr($content, strlen($intro));
        }

        $parts = preg_split('~(?=<h2\b[^>]*>[^<]*(?:câu hỏi thường gặp|giải đáp))~iu', $content, 2) ?: [$content];
        $closing = '(?:kết luận|tóm lại|chốt lại|lời kết|tổng kết|lời khuyên cuối|lời khuyên chốt)';
        $seen = preg_match("~<h2\\b[^>]*>\\s*{$closing}~iu", $parts[0]) === 1;
        if (!$seen) {
            $parts[0] = (string) preg_replace("~<h3\\b[^>]*>(\\s*{$closing}[^<]*)</h3>~iu", '<h2>$1</h2>', $parts[0], 1);
        } else {
            $count = 0;
            $parts[0] = (string) preg_replace_callback("~<h2\\b[^>]*>(\\s*{$closing}[^<]*)</h2>~iu", static function (array $heading) use (&$count): string {
                return $count++ === 0 ? $heading[0] : "<h3>{$heading[1]}</h3>";
            }, $parts[0]);
        }

        return implode('', $parts);
    }

    /** Phần câu hỏi thường gặp: tiêu đề là h2, mỗi câu hỏi là h3. */
    private function normalize_faq_headings(string $content): string
    {
        $sub_heading = '~<h3\b[^>]*>(\s*(?:Các )?câu hỏi thường gặp[^<]*)</h3>~iu';
        if (preg_match($sub_heading, $content)) {
            // "Tóm tắt quy trình và câu hỏi thường gặp" đứng trên một h3 "Câu hỏi thường gặp": tách thành hai mục.
            $content = (string) preg_replace('~(<h2\b[^>]*>[^<]+?)\s+và\s+(?:các )?câu hỏi thường gặp[^<]*</h2>~iu', '$1</h2>', $content);
            $content = (string) preg_replace($sub_heading, '<h2>$1</h2>', $content);
        }

        return (string) preg_replace_callback('~(<h2\b[^>]*>[^<]*(?:câu hỏi thường gặp|giải đáp)[^<]*</h2>)(.*?)(?=<h2\b|$)~isu', static function (array $faq): string {
            $body = (string) preg_replace('~<p>\s*<strong>([^<]*\?)\s*</strong>\s*</p>~u', '<h3>$1</h3>', $faq[2]);
            $body = (string) preg_replace('~<p>\s*<strong>([^<]*\?)\s*</strong>\s*(?:<br\s*/?>)?\s*~u', "<h3>$1</h3>\n<p>", $body);

            return $faq[1] . $body;
        }, $content);
    }

    /**
     * Thay từng đoạn AI đã sửa vào bài, phần còn lại giữ nguyên từng ký tự.
     * Bỏ qua chỗ sửa không tìm thấy đúng một lần trong bài hoặc làm lệch thẻ HTML.
     * $tight: bỏ qua cả chỗ sửa làm đoạn dài thêm nhiều, vì đó là viết thêm chứ không phải sửa lỗi.
     */
    private function apply_content_edits(int $post_id, string $content, array $edits, bool $tight = false): string
    {
        $original = $content;
        $skipped = 0;
        foreach ($edits as $edit) {
            $before = is_array($edit) && is_string($edit['before'] ?? null) ? trim($edit['before']) : '';
            $after = is_array($edit) && is_string($edit['after'] ?? null) ? trim($edit['after']) : null;
            if ($before !== '' && !str_contains($content, $before)) {
                // AI hay bỏ xuống dòng và khoảng trắng thừa giữa các thẻ: tìm lại, không xét khoảng trắng.
                $parts = preg_split('~\s+|(?<=>)|(?=<)~u', $before, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $pattern = '~' . implode('\s*', array_map(static fn(string $part): string => preg_quote($part, '~'), $parts)) . '~u';
                $before = $parts && preg_match_all($pattern, $content, $found) === 1 ? $found[0][0] : '';
            }
            if (
                $before === '' || $after === null || substr_count($content, $before) !== 1
                || $this->html_tag_balance($before) !== $this->html_tag_balance($after)
                || $this->edit_breaks_layout($before, $after)
                || ($tight && $this->count_length($after, 'char') > $this->count_length($before, 'char') * 1.25 + 30)
            ) {
                $skipped++;
                continue;
            }
            $content = str_replace($before, $after, $content);
        }
        if ($skipped) {
            error_log(sprintf('Sửa theo checklist - %d - bỏ qua %d/%d chỗ sửa không khớp bài.', $post_id, $skipped, count($edits)));
        }

        // Chuyển chỗ một đoạn mà phần xoá bị bỏ qua thì đoạn đó lặp lại: bỏ bản thừa mới sinh ra.
        preg_match_all('~<(p|li|h2|h3)\b[^>]*>(?:(?!<\1\b).)*?</\1>~is', $content, $blocks);
        foreach (array_unique($blocks[0]) as $block) {
            $extra = substr_count($content, $block) - max(1, substr_count($original, $block));
            while ($extra-- > 0) {
                $content = substr_replace($content, '', (int) strrpos($content, $block), strlen($block));
            }
        }

        $content = $this->normalize_faq_headings($content);

        // Bảng gom nhóm hay để trống ô đầu của các dòng sau: lấy lại giá trị của dòng trên.
        return (string) preg_replace_callback('~<table\b.*?</table>~is', static function (array $table): string {
            $label = '';
            return (string) preg_replace_callback('~(<tr\b[^>]*>\s*<td\b[^>]*>)(.*?)(</td>)~is', static function (array $cell) use (&$label): string {
                if (trim(html_entity_decode(wp_strip_all_tags($cell[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{A0}") !== '') {
                    $label = $cell[2];
                }

                return $cell[1] . $label . $cell[3];
            }, $table[0]);
        }, $content);
    }

    private function handle_article_fix_content(int $post_id)
    {
        $this->set_progress($post_id, 1);
        $addon_step = 0;

        try {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            if (!$partner_id) {
                return $this->done($post_id);
            }

            $partnerApiKey = $this->getApiKeyContent($partner_id, 'content');
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

            // var_dump($api_key);

            $gemini = new SOCGemini();
            // $api_model = $gemini->checkModel($api_key);
            // if ($api_model) {
            //     $gemini->setDefaultAPIKey($api_key);
            //     $gemini->setDefaultModel($api_model);
            // } else {
            $interaction_ids = [];
            $interaction_id = '';
            $title = get_post_field('post_title', $post_id, 'raw');
            $content = get_post_field('post_content', $post_id, 'raw');
            $keywords = (array) get_post_meta($post_id, 'pg_crawl_handle_kw', true);
            $primary_keyword = (string) ($keywords['primary'] ?? get_post_meta($post_id, 'rank_math_focus_keyword', true));

            $fixed_list = [];
            foreach ($this->failed_checklist_items(get_post_meta($post_id, 'pg_check_list_result', true)) as $tc) {
                $fixed_list[] = [
                    'ten' => $tc['ten'] ?? '',
                    'ly_do' => $this->handle_reason_checklist($tc['ly_do'] ?? ''),
                ];
            }

            // Tiêu chí có ghi "Cách chấm:" được soát riêng lần nữa: chấm cả checklist một lượt thì AI hay bỏ sót.
            $prompt_config = $this->get_article_prompt_config_for_post($post_id);
            preg_match_all('/^.*Cách chấm(?: từng mục)?:.*$/mu', $prompt_config['qc_check_list'] ?? '', $review);
            $review = array_map('trim', $review[0]);

            if (!$content || empty($keywords) || (empty($fixed_list) && !$review)) {
                return $this->done($post_id, 1);
            }

            $content = '<h1>' . $title . '</h1>' . $content;

            $meta_title = get_post_meta($post_id, 'rank_math_title', true);
            $math_description = get_post_meta($post_id, 'rank_math_description', true);

            // Lượt trước đã soát xong nhưng lượt sửa chung bên dưới chưa chạy được: không soát lại bài chưa đổi.
            $already_reviewed = $review && get_post_meta($post_id, 'pg_reviewed_hash', true) === md5($content);
            if ($review && !$already_reviewed) {
                [$content, $review_meta] = $this->review_article_criteria($post_id, $content, $review, (string) $api_key, [
                    'meta_title' => (string) $meta_title,
                    'meta_description' => (string) $math_description,
                ]);
                $reviewed = ['ID' => $post_id, 'post_content' => trim((string) preg_replace('/<h1\b[^>]*>.*?<\/h1>/is', '', $content, 1))];
                if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/is', $content, $m) && trim(strip_tags($m[1])) !== '') {
                    $title = trim(strip_tags($m[1]));
                    $reviewed['post_title'] = $title;
                }
                wp_update_post(wp_slash($reviewed));
                if ($review_meta && $this->writes_part($post_id, 'meta')) {
                    $this->save_fixed_meta($post_id, $review_meta);
                    $meta_title = get_post_meta($post_id, 'rank_math_title', true);
                    $math_description = get_post_meta($post_id, 'rank_math_description', true);
                }
                clean_post_cache($post_id);
                $title = get_post_field('post_title', $post_id, 'raw');
                $content = '<h1>' . $title . '</h1>' . get_post_field('post_content', $post_id, 'raw');
                update_post_meta($post_id, 'pg_reviewed_hash', md5($content));
            }
            if ($review) {
                // Tiêu chí vừa soát riêng thì không đưa vào lượt sửa chung nữa: kết quả chấm cũ không còn khớp bài.
                $name = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/^[\s\d.\-]+/u', '', $text)));
                $reviewed_names = array_map($name, $review);
                $fixed_list = array_values(array_filter($fixed_list, static function (array $item) use ($name, $reviewed_names): bool {
                    $needle = mb_substr($name((string) $item['ten']), 0, 30);
                    foreach ($reviewed_names as $reviewed_name) {
                        if ($needle !== '' && str_starts_with($reviewed_name, $needle)) {
                            return false;
                        }
                    }

                    return true;
                }));
                if (!$fixed_list) {
                    delete_post_meta($post_id, 'pg_reviewed_hash');
                    return $this->done($post_id, 1);
                }
            }

            $prompts[] = <<<PROMPT
                                `[PRIMARY KEYWORD]`: {$primary_keyword}
                                PROMPT;

            $prompts[] = <<<PROMPT
                                [META_TITLE]: {$meta_title}
                                PROMPT;

            $prompts[] = <<<PROMPT
                                [META_DESCRIPTION]: {$math_description}
                                PROMPT;

            $prompts[] = "[CONTENT] => {$content}";

            $prompts[] = "[checklist lỗi] => " . json_encode($fixed_list, JSON_UNESCAPED_UNICODE);

            $system = $prompt_config['system_intro'] ?? '';
            // }

            $system = <<<SYSTEM
            <content_original>
            [CONTENT]
            </content_original>

            ## QUY TẮC SỐ 1 — TUYỆT ĐỐI KHÔNG THAY ĐỔI NGOÀI VÙNG LỖI

            Bạn là công cụ chỉnh sửa PHẪU THUẬT (surgical edit), không phải editor, không phải
            proofreader, không phải người viết lại nội dung. Mọi ký tự bên trong <content_original>
            KHÔNG nằm trong phạm vi một lỗi được liệt kê ở [CHECKLIST NEED FIXED] phải giữ NGUYÊN VẸN
            100% — kể cả lỗi chính tả có sẵn, thiếu khoảng trắng, hành văn chưa mượt.

            Ví dụ lỗi ĐÃ TỪNG XẢY RA — ghi nhớ để không lặp lại:
            - Checklist chỉ yêu cầu sửa 1 lỗi chính tả ở đoạn A.
            - SAI: khi sửa xong đoạn A, AI tiện tay đổi luôn đại từ "bạn" → "you" ở đoạn B (đoạn B
            không nằm trong checklist) vì "thấy chưa tự nhiên".
            - ĐÚNG: đoạn B giữ nguyên 100%, kể cả khi bạn thấy nó "có thể viết hay hơn".

            Nếu trong lúc xử lý bạn nảy sinh ý định "sửa luôn cho mượt" một đoạn không có trong
            checklist — đó là DẤU HIỆU BẠN SẮP VI PHẠM QUY TẮC. Dừng lại ngay, giữ nguyên đoạn đó.

            <input>
            - <content_original>: Nội dung bài viết gốc (HTML)
            - [META_TITLE]: Meta title hiện tại
            - [META_DESCRIPTION]: Meta description hiện tại
            - [CHECKLIST NEED FIXED]: Danh sách lỗi cần sửa
            </input>

            <hard_rules>
            1. BỎ QUA HOÀN TOÀN 2 nhóm lỗi sau, kể cả khi checklist liệt kê rõ ràng:
            - NHÓM ẢNH: alt text, caption ảnh, số lượng/định dạng/vị trí/kích thước ảnh — bất kỳ
                mục nào chứa "ảnh", "hình", "image", "img", "alt".
            - NHÓM INTERNAL LINK: thêm/xóa/đổi liên kết nội bộ, anchor text, href, url — bất kỳ
                mục nào chứa "internal link", "liên kết nội bộ", "anchor text", "đường dẫn", "href",
                "url", "link".
            → Giữ nguyên 100% ảnh và liên kết nội bộ trong <content_original>, dù checklist yêu
                cầu gì.

            2. Với mỗi mục còn lại (không thuộc 2 nhóm trên): chỉ sửa đúng phần ký tự gây lỗi.
            Mọi ký tự khác — khoảng trắng, xuống dòng, dấu câu, thứ tự từ — giữ NGUYÊN VẸN.

            3. CẤM tuyệt đối, kể cả khi "tiện tay":
            - GIỮ NGUYÊN 100% ngôn ngữ gốc của <content_original>: nếu bài viết là tiếng Việt,
            toàn bộ output phải là tiếng Việt (trừ các thuật ngữ/tên riêng tiếng Anh vốn đã có
            sẵn trong bản gốc — giữ y nguyên, không dịch xuôi cũng không dịch ngược).
            trong checklist hay không.
            - Diễn đạt lại câu không có lỗi trong checklist
            - Thêm/xóa từ ngoài vùng lỗi
            - Cải thiện văn phong đoạn không bị chỉ ra
            - Thay từ đồng nghĩa ở đoạn không lỗi
            - Đổi thứ tự từ hoặc cấu trúc câu ngoài vùng sửa.
            - Cấm dịch bất kỳ từ, cụm từ, câu, hay đoạn nào sang ngôn ngữ khác — dù là 1 từ đơn lẻ (VD đại từ "bạn"→"you","và"→"and","nhiều"→"many","nếu"→"if","với"→"with"). Nếu có thì phải thay lại đúng ngôn ngữ của nội dung

            4. CSS/style/comment: KHÔNG cần xử lý — phần này đã được loại bỏ ở bước xử lý trước khi
            đưa content cho bạn. Nếu bạn vẫn thấy tồn tại style attribute, class CSS thừa, hoặc
            HTML comment, giữ nguyên, KHÔNG tự ý xóa (tránh xóa nhầm nội dung không phải CSS).
            </hard_rules>

            <char_counting_rule>
            Khi checklist yêu cầu đếm/giới hạn số ký tự (VD: độ dài meta title), đếm theo ký tự
            HIỂN THỊ trên màn hình — không đếm byte, không đếm codepoint ẩn:
            - Mỗi chữ cái, kể cả có dấu tiếng Việt (ề, ở, ươ, ẫ...) = 1 ký tự
            - Mỗi dấu câu (. , : ; ! ? - /) = 1 ký tự
            - Mỗi khoảng trắng = 1 ký tự
            - Emoji/ký hiệu đặc biệt = 1 ký tự theo glyph hiển thị

            Ví dụ: "Chiều cao bàn làm việc" = 22 ký tự.
            </char_counting_rule>

            <workflow>
            1. Đọc toàn bộ [CHECKLIST NEED FIXED].
            2. Lọc bỏ các mục thuộc NHÓM ẢNH và NHÓM INTERNAL LINK (xem hard_rules mục 1).
            3. Với từng mục còn lại: xác định đúng vị trí lỗi trong <content_original>, sửa tối
            thiểu, ghi lại "before" (đoạn gốc) và "after" (đoạn đã sửa) cho mỗi thay đổi.
            4. Tự kiểm tra TỪNG thay đổi trước khi xuất output:
            ① Thay đổi này có khớp với đúng 1 mục trong checklist không? → Không → hoàn tác.
            ② Có sửa gì thêm ngoài phạm vi lỗi trong "before"/"after" không? → Có → hoàn tác phần thừa.
            ③ Toàn bộ phần KHÔNG nằm trong bất kỳ cặp before/after nào có khớp 100% ký tự với
                <content_original> gốc không? → Không khớp → tìm và sửa lại cho khớp.
            </workflow>
            SYSTEM;

            $prompts[] = <<<PROMPT
            Tiến hành chỉnh sửa                        

            <output_format>
            Chỉ trả về DUY NHẤT một JSON object hợp lệ, KHÔNG bọc markdown, KHÔNG giải thích:

            {
            "edits": [
                { "before": "<đoạn HTML gốc cần sửa>", "after": "<đoạn HTML đó sau khi sửa>" }
            ],
            "meta_title": { "changed": true|false, "value": "giá trị mới hoặc null nếu không đổi" },
            "meta_description": { "changed": true|false, "value": "giá trị mới hoặc null nếu không đổi" }
            }

            Quy tắc của "edits":
            - KHÔNG trả về toàn bộ bài. Mỗi chỗ sửa là một phần tử, hệ thống tự thay "before" bằng "after".
            - "before" chép y nguyên từng ký tự từ [CONTENT], kể cả thẻ HTML, đủ dài để chỉ xuất hiện một lần, và gồm trọn thẻ (ví dụ cả <p>...</p>, <li>...</li> hoặc <tr>...</tr>).
            - Cần thêm nội dung: "before" là thẻ đứng ngay trước, "after" là thẻ đó kèm phần thêm. Cần xoá: "after" là chuỗi rỗng.
            - Các "before" không chồng lên nhau. Bài không có gì cần sửa thì trả về mảng rỗng.
            PROMPT;

            // var_dump('<pre>', $prompts, '</pre>');
            $gemini = new SOCGemini();
            $gemini->setDefaultAPIKey($api_key);
            $result = $gemini->generate_content_AI_v3($prompts, $system, $interaction_id);

            if ($this->is_valid_response_v3($result)) {

                $data = $this->handle_gemini_json($result['text']);
                if (!is_array($data) || !is_array($data['edits'] ?? null)) {
                    return $this->done($post_id, $this->ai_output_rejected($post_id, 'fix_content', __('AI không sửa được các lỗi trong checklist, hãy tự kiểm tra lại.', 'spg')) ? 1 : 0);
                }
                if (!empty($data)) {
                    $content = $this->apply_content_edits($post_id, $content, $data['edits']);
                    $title = '';
                    if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/is', $content, $m)) {
                        $content = preg_replace('/<h1\b[^>]*>.*?<\/h1>/is', '', $content, 1);
                        $title = trim(strip_tags($m[1]));
                    }

                    $changed_meta = [];
                    foreach (['meta_title', 'meta_description'] as $key) {
                        if (!empty($data[$key]['changed']) && is_string($data[$key]['value'] ?? null) && trim($data[$key]['value']) !== '') {
                            $changed_meta[$key] = $data[$key]['value'];
                        }
                    }
                    if ($changed_meta && $this->writes_part($post_id, 'meta')) {
                        $this->save_fixed_meta($post_id, $changed_meta);
                    }

                    // // 🐛 Fix: thay foreach bằng preg_replace
                    $content = preg_replace('/\*\*(.*?)\*\*/s', '$1', $content);
                    $content = preg_replace('/<figure\b[^>]*>.*?<\/figure>/is', '', $content);
                    // echo '<div>' . wpautop($content) . '</div>';

                    $post_data = ['ID' => $post_id, 'post_content' => trim($content)];
                    if ($title) {
                        $post_data['post_title'] = $title;
                        $post_data['post_name'] = sanitize_title($title);
                    }
                    wp_update_post($post_data);
                    delete_post_meta($post_id, 'pg_reviewed_hash');

                    $addon_step = 1;
                }
            }
        } catch (Exception $e) {
            error_log("handle_article_fix_content [{$post_id}]: " . $e->getMessage());
        } finally {
            $this->set_progress($post_id, 0);
        }

        return $addon_step;
    }

    public function handle_article_images(int $post_id): int
    {
        $this->set_progress($post_id, 1);

        try {
            $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));
            if ($partner_id <= 0) {
                return $this->done($post_id);
            }

            $images = get_post_meta($post_id, 'pg_crawl_images', true);
            $image_generation_allowed = get_post_meta($partner_id, 'pg_article_image_allow', true);
            if (empty($image_generation_allowed) || empty($images)) {
                return $this->done($post_id, $this->article_images_bypass_step_count($partner_id));
            }

            $ctx = $this->build_context($post_id, $partner_id);
            $addonStep = 0;
            if (empty($this->get_article_prompt_config_for_post($post_id)['qc_check_list'])) {
                $addonStep++;
            }

            if ($this->is_auto_mode($images)) {
                $result = $this->handle_auto_mode($post_id, $partner_id, $ctx);
                if ($result > 0) {
                    return $result + $addonStep;
                }
                return $this->image_positions_failed($post_id) ? $this->done($post_id, $this->article_images_bypass_step_count($partner_id)) : $result;
            }

            $result = $this->handle_manual_mode($post_id, $partner_id, $images, $ctx);
            if ($result > 0) {
                return $result + $addonStep;
            }
            return $this->image_positions_failed($post_id) ? $this->done($post_id, $this->article_images_bypass_step_count($partner_id)) : $result;
        } catch (Exception $e) {
            error_log("handle_article_images [{$post_id}]: " . $e->getMessage());
            return $this->done($post_id);
        }
    }

    /** AI đã 3 lần trả vị trí chèn ảnh không dùng được: bài hoàn tất mà không có ảnh. */
    private function image_positions_failed(int $post_id): bool
    {
        return (bool) delete_post_meta($post_id, 'pg_image_positions_failed');
    }

    private function article_images_bypass_step_count(int $partner_id): int
    {
        $step_count = 2;
        if (!$partner_id || !(int) get_post_meta($partner_id, 'pg_webhook_auto_push', true)) {
            $step_count++;
        }

        return $step_count;
    }

    private function find_source_failed(int $post_id, array $state, string $message): int
    {
        $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
        update_post_meta($post_id, 'pg_analytic_source_search_state', $state);
        if ($state['attempts'] < 3) {
            return $this->done($post_id, 0);
        }
        update_post_meta($post_id, 'pg_analytic_source_search_error', [
            'message'  => $message,
            'retry_at' => gmdate('Y-m-d H:i:s', time() + 5 * MINUTE_IN_SECONDS),
        ]);
        $state['attempts'] = 0;
        update_post_meta($post_id, 'pg_analytic_source_search_state', $state);
        $this->set_progress($post_id, 0);
        wp_clear_scheduled_hook('pg_handle_article_by_post_id', [$post_id]);
        wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, 'pg_handle_article_by_post_id', [$post_id]);
        return 0;
    }

    /** Nguồn cấm: kiểm bằng code, danh sách giữ nguyên như bản cũ. */
    private function get_source_excludes(): array
    {
        $list = 'concung.com, kidsplaza.vn, bibomart.com.vn, mbmart.com.vn, avakids.com, tuticare.com, shoptretho.com.vn, mothercare.com.vn, acfc.com.vn, shopee.vn, lazada.vn, tiki.vn, bachhop24h.com.vn, meoi.com.vn';
        $out = [];
        foreach (explode(',', $list) as $d) {
            $d = $this->normalize_source_rule($d);
            if ($d !== '') {
                $out[] = $d;
            }
        }
        return $out;
    }

    private function normalize_source_rule(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('#^https?://#', '', $s);
        $s = preg_replace('#^www\.#', '', $s);
        return trim($s, " \t\n\r\0\x0B/");
    }

    /**
     * Tách danh sách "ƯU TIÊN n: a.vn, b.com/path, ..." thành [n => [rule, ...]].
     * Rule có thể kèm đường dẫn (vd nestle.com.vn/vi, dantri.com.vn/suc-khoe).
     * Domain nằm trong $flat_allows mà chưa có nhóm sẽ vào nhóm 9 (thấp nhất).
     * Nếu không tách được nhóm nào thì toàn bộ domain vào nhóm 9 và vẫn chạy được, chỉ mất thứ tự ưu tiên.
     */
    private function parse_source_tiers($raw, array $flat_allows): array
    {
        $tiers = [];
        if (is_array($raw)) {
            $raw = implode("\n", array_map('strval', $raw));
        }
        if (is_string($raw) && preg_match_all('/ƯU\s*TIÊN\s*(\d+)[^:\n]*:\s*([^\n]+)/iu', $raw, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                foreach (explode(',', $row[2]) as $rule) {
                    $rule = $this->normalize_source_rule($rule);
                    if ($rule !== '') {
                        $tiers[(int) $row[1]][$rule] = true;
                    }
                }
            }
        }
        foreach ($tiers as $t => $rules) {
            $tiers[$t] = array_keys($rules);
        }
        ksort($tiers);

        $assigned = [];
        foreach ($tiers as $rules) {
            foreach ($rules as $r) {
                $assigned[] = explode('/', $r, 2)[0];
            }
        }
        $rest = [];
        foreach ($flat_allows as $d) {
            $d = $this->normalize_source_rule((string) $d);
            if ($d !== '' && !in_array(explode('/', $d, 2)[0], $assigned, true)) {
                $rest[] = $d;
            }
        }
        if ($rest) {
            $tiers[9] = array_values(array_unique($rest));
        }
        return $tiers;
    }

    /** A completed empty result must be tied to the query and partner rules
     * that produced it; old Gemini searches must not block a fresh local search.
     */
    private function source_search_signature(string $claim, string $keyword_en, int $partner_id, array $tiers, array $excludes): string
    {
        return md5((string) wp_json_encode([
            'free-source-v3',
            $partner_id,
            $claim,
            $keyword_en,
            $tiers,
            $excludes,
        ]));
    }

    private function reusable_source_search_results(array $stored, array $items, int $partner_id, array $tiers, array $excludes): array
    {
        $signatures = [];
        foreach ($items as $item) {
            $claim = trim((string) ($item['keyword'] ?? ''));
            if ($claim !== '') {
                $signatures[$claim] = $this->source_search_signature(
                    $claim,
                    (string) ($item['keyword_en'] ?? ''),
                    $partner_id,
                    $tiers,
                    $excludes
                );
            }
        }

        $kept = [];
        $seen = [];
        foreach ($stored as $row) {
            if (!is_array($row) || !is_array($row['sources'] ?? null)) {
                continue;
            }
            $claim = trim((string) ($row['claim'] ?? ''));
            if ($claim === '' || !isset($signatures[$claim]) || isset($seen[$claim])) {
                continue;
            }
            $valid_sources = [];
            foreach ($row['sources'] as $source) {
                if (!is_array($source) || ($source['verdict'] ?? '') !== 'KHỚP') {
                    continue;
                }
                $url = (string) ($source['url'] ?? '');
                if (
                    !preg_match('#^https?://#i', $url)
                    || $this->host_matches_any($this->host_of($url), $excludes)
                    || $this->match_source_tier($url, $tiers) === null
                ) {
                    continue;
                }
                $source['tier'] = $this->match_source_tier($url, $tiers);
                $valid_sources[] = $source;
            }
            // Preserve verified URLs across versions. Retry empty searches when
            // their strategy changed or the negative result is older than 6h.
            if (!$valid_sources && (
                ($row['search_signature'] ?? '') !== $signatures[$claim]
                || (int) ($row['searched_at'] ?? 0) < time() - 6 * HOUR_IN_SECONDS
            )) {
                continue;
            }
            $row['sources'] = $valid_sources;
            $row['urls'] = array_values(array_column($valid_sources, 'url'));
            $row['search_signature'] = $signatures[$claim];
            $kept[] = $row;
            $seen[$claim] = true;
        }
        return $kept;
    }

    /** WordPress's search endpoint matches individual terms, so full factual
     * claims often fail. Build short multilingual queries without another AI call.
     */
    private function free_source_queries(string $claim, string $keyword_en = ''): array
    {
        $queries = [];
        foreach ([$claim, $keyword_en] as $raw) {
            $raw = trim((string) $raw);
            if ($raw === '') {
                continue;
            }
            // Attribution before a comma is often a publication or hospital
            // name rather than a keyword in that site's article title.
            $raw = preg_replace('/^[^,，]{2,55}[,，]\s*/u', '', $raw);
            $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($raw, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
            $stop = array_fill_keys(explode(' ', 'và hoặc của trong theo tại với cho được những các một khoảng mỗi ngày là có đã đang sẽ việc tình trạng giúp hỗ trợ làm thêm nạp khuyến nghị bổ sung liều lượng rất khi không thể hơn để từ trên về như người bởi bệnh viện bộ y tế một phần là nên gặp giảm được the and for with from about each per every that this into its their to of is are be was were a an helps help using recommended recommends'), true);
            $words = array_values(array_filter($words, static function ($word) use ($stop) {
                return mb_strlen($word, 'UTF-8') >= 2 && !isset($stop[$word]);
            }));
            if (!$words) {
                continue;
            }
            $tail = array_slice($words, -3);
            $head_and_tail = array_values(array_unique(array_merge(array_slice($words, 0, 2), array_slice($words, -2))));
            foreach ([$tail, $head_and_tail] as $parts) {
                $q = implode(' ', $parts);
                if ($q !== '') {
                    $queries[$q] = $q;
                }
            }
        }
        return array_slice(array_values($queries), 0, 4);
    }

    /** Search approved websites without a paid search API.
     * WordPress REST Search finds pages by title/content; sitemaps provide
     * candidate URLs for other CMSes. These candidates still require evidence
     * verification before being cited.
     */
    private function find_free_source_urls(string $claim, array $tiers, array $excludes, string $keyword_en = ''): array
    {
        $found = [];
        $queries = [];
        $visited = [];
        $max_domains = 3;
        $deadline = microtime(true) + 20;
        $search_queries = $this->free_source_queries($claim, $keyword_en);
        if (!$search_queries) {
            return ['urls' => [], 'queries' => []];
        }

        foreach ($tiers as $rules) {
            foreach ($rules as $rule) {
                $host = explode('/', (string) $rule, 2)[0];
                if (
                    !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                    || $this->host_matches_any($host, $excludes)
                    || isset($visited[$host])
                ) {
                    continue;
                }
                if (count($visited) >= $max_domains || microtime(true) >= $deadline) {
                    break 2;
                }
                $visited[$host] = true;
                $site_urls = [];
                // Match the primary site language first, while still trying
                // English medical terms when the source is international.
                $domain_queries = preg_match('/\.vn$/i', $host)
                    ? $search_queries
                    : array_merge(array_slice($search_queries, 2), array_slice($search_queries, 0, 2));
                foreach (array_slice($domain_queries, 0, 3) as $query) {
                    if (microtime(true) >= $deadline) {
                        break;
                    }
                    $queries[] = 'direct:' . $host . ' ' . $query;
                    $cache_key = 'spg_source_find_' . md5($host . '|' . $query);
                    $rest_urls = get_transient($cache_key);
                    if (!is_array($rest_urls)) {
                        $rest_urls = [];
                        $endpoint = add_query_arg(
                            ['search' => $query, 'per_page' => 8],
                            'https://' . $host . '/wp-json/wp/v2/search'
                        );
                        $response = wp_safe_remote_get($endpoint, [
                            'timeout' => 3,
                            'redirection' => 2,
                            'limit_response_size' => 300000,
                            'user-agent' => 'SOCSourceBot/1.0',
                        ]);
                        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
                            $entries = json_decode((string) wp_remote_retrieve_body($response), true);
                            if (is_array($entries)) {
                                foreach (array_slice($entries, 0, 8) as $entry) {
                                    if (is_array($entry) && !empty($entry['url'])) {
                                        $rest_urls[] = (string) $entry['url'];
                                    }
                                }
                            }
                        }
                        // Cache raw REST candidates by host and query. Every
                        // partner filters the shared cache using its own rules.
                        set_transient($cache_key, $rest_urls, 3 * HOUR_IN_SECONDS);
                    }
                    foreach ($rest_urls as $url) {
                        if (
                            is_string($url) && preg_match('#^https?://#i', $url)
                            && !$this->host_matches_any($this->host_of($url), $excludes)
                            && $this->match_source_tier($url, $tiers) !== null
                        ) {
                            $site_urls[$url] = true;
                        }
                    }
                    if (count($site_urls) >= 4) {
                        break;
                    }
                }
                // A different partner may allow only another path on this
                // domain. Try sitemap even if REST returned URLs outside it.
                if (count($site_urls) < 2 && microtime(true) < $deadline) {
                    foreach ($this->find_free_sitemap_matches($host, $claim, $keyword_en) as $url) {
                        $site_urls[$url] = true;
                    }
                }
                foreach (array_keys($site_urls) as $url) {
                    if (
                        !is_string($url) || !preg_match('#^https?://#i', $url)
                        || $this->host_matches_any($this->host_of($url), $excludes)
                        || $this->match_source_tier($url, $tiers) === null
                    ) {
                        continue;
                    }
                    $found[$url] = true;
                    if (count($found) >= 12) {
                        break 2;
                    }
                }
            }
        }

        return ['urls' => array_keys($found), 'queries' => $queries];
    }

    /** Discover a bounded subset of the site's public XML sitemap URLs. */
    private function find_free_sitemap_matches(string $host, string $claim, string $keyword_en = ''): array
    {
        $cache_key = 'spg_source_sitemap_' . md5($host);
        $urls = get_transient($cache_key);
        if (!is_array($urls)) {
            $urls = [];
            foreach (['/sitemap_index.xml', '/wp-sitemap.xml', '/sitemap.xml'] as $path) {
                $xml = $this->fetch_free_source_sitemap('https://' . $host . $path);
                if ($xml === '') {
                    continue;
                }
                $locations = $this->extract_free_sitemap_locations($xml, $host);
                if (stripos($xml, '<sitemapindex') !== false) {
                    // Prefer post/article/news sitemaps to image and taxonomy maps.
                    usort($locations, static function ($a, $b) {
                        return (int) (bool) preg_match('/(post|article|news|blog)/i', $b)
                            <=> (int) (bool) preg_match('/(post|article|news|blog)/i', $a);
                    });
                    foreach (array_slice($locations, 0, 2) as $child) {
                        $urls = array_merge(
                            $urls,
                            $this->extract_free_sitemap_locations($this->fetch_free_source_sitemap($child), $host)
                        );
                    }
                } else {
                    $urls = $locations;
                }
                if ($urls) {
                    break;
                }
            }
            $urls = array_slice(array_values(array_unique($urls)), 0, 1500);
            set_transient($cache_key, $urls, 12 * HOUR_IN_SECONDS);
        }

        $tokens = [];
        foreach ($this->free_source_queries($claim, $keyword_en) as $query) {
            foreach (explode('-', sanitize_title($query)) as $word) {
                // Short terms such as 'om' (ốm) or 'b6' can be decisive
                // for medical article slugs, so keep two-character words.
                if (strlen($word) >= 2) {
                    $tokens[$word] = true;
                }
            }
        }
        $tokens = array_keys($tokens);
        if (!$tokens) {
            return [];
        }
        $ranked = [];
        foreach ($urls as $url) {
            $path = sanitize_title(rawurldecode((string) wp_parse_url($url, PHP_URL_PATH)));
            $score = 0;
            foreach ($tokens as $token) {
                if (strpos('-' . $path . '-', '-' . $token . '-') !== false) {
                    $score++;
                }
            }
            // Sitemap URLs are only candidates. Full article content is
            // checked separately; requiring two shared terms was discarding
            // valid short slugs such as /om-nghen and /vitamin-b6.
            if ($score > 0) {
                $ranked[$url] = $score;
            }
        }
        arsort($ranked);
        return array_slice(array_keys($ranked), 0, 8);
    }

    private function fetch_free_source_sitemap(string $url): string
    {
        $res = wp_safe_remote_get($url, [
            'timeout' => 3,
            'redirection' => 2,
            'limit_response_size' => 2000000,
            'user-agent' => 'SOCSourceBot/1.0',
        ]);
        return !is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200
            ? (string) wp_remote_retrieve_body($res) : '';
    }

    private function extract_free_sitemap_locations(string $xml, string $host): array
    {
        if (!preg_match_all('~<loc[^>]*>\s*(.*?)\s*</loc>~is', $xml, $matches)) {
            return [];
        }
        $urls = [];
        foreach (array_slice($matches[1], 0, 2000) as $value) {
            $url = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if (preg_match('#^https?://#i', $url) && $this->host_matches_any($this->host_of($url), [$host])) {
                $urls[] = $url;
            }
        }
        return $urls;
    }

    private function build_source_system_prompt(array $tiers, array $excludes): string
    {
        $tiers_text = '';
        foreach ($tiers as $tier => $rules) {
            $label = ((int) $tier === 9) ? 'Nhóm cuối (chưa phân nhóm)' : "Nhóm {$tier}";
            $tiers_text .= "{$label}: " . implode(', ', $rules) . "\n";
        }
        $excludes_text = implode(', ', $excludes);

        return <<<SYSTEM
###VAI TRÒ
Bạn là AI kiểm chứng và dẫn nguồn, chạy với công cụ Google Search. Mỗi lượt bạn nhận ĐÚNG 1 claim. Nhiệm vụ: tìm trang web xác nhận đúng claim đó.

###QUY TRÌNH BẮT BUỘC
1. Luôn gọi Google Search ít nhất 1 lần trước khi kết luận, kể cả khi bạn tin mình đã biết câu trả lời.
2. Tìm theo thứ tự nhóm bên dưới. Mỗi nhóm thử 1-2 truy vấn ngắn, cụ thể, dùng toán tử site: với 1-3 domain hợp lý nhất của nhóm đó. Dừng khi một nhóm đã có trang xác nhận. Tối đa 6 truy vấn cho cả lượt.
3. Trang chỉ được dùng khi nêu cùng con số, mốc thời gian và điều kiện với claim. Nếu trang nêu số hoặc mốc khác thì ghi trạng thái LỆCH, không ép cho khớp.
4. Chỉ dùng domain thuộc [NGUỒN CHO PHÉP]. Không dùng domain thuộc [NGUỒN CẤM].
5. Không viết URL. Hệ thống tự lấy URL từ kết quả tìm kiếm.

[NGUỒN CHO PHÉP, theo thứ tự ưu tiên]
{$tiers_text}
[NGUỒN CẤM]
{$excludes_text}

###ĐỊNH DẠNG TRẢ LỜI
Mỗi trang xác nhận được viết đúng 1 dòng, tối đa 3 dòng:
NHÓM | TÊN MIỀN | TIÊU ĐỀ TRANG | TRẠNG THÁI
TRẠNG THÁI là KHỚP, MỘT_PHẦN hoặc LỆCH.
Nếu không có trang nào trong danh sách xác nhận được, chỉ trả đúng một dòng: KHÔNG_TÌM_THẤY
Không thêm lời dẫn hay giải thích.
SYSTEM;
    }

    /** Lấy groundingMetadata từ kết quả SOCGemini. Dò vài key phổ biến, chỉnh lại cho khớp class của bạn. */
    private function extract_grounding($result): array
    {
        if (!is_array($result)) {
            return [];
        }

        $candidates = [
            $result['groundingMetadata'] ?? null,
            $result['grounding'] ?? null,
            $result['candidates'][0]['groundingMetadata'] ?? null,
            $result['raw']['candidates'][0]['groundingMetadata'] ?? null,
        ];
        foreach ($candidates as $g) {
            if (is_array($g) && $g) {
                return $g;
            }
        }

        // This plugin uses the Gemini Interactions API, whose search evidence is
        // returned as google_search_call/google_search_result steps in `full`.
        $full = $result['full'] ?? null;
        $steps = is_object($full) ? ($full->steps ?? []) : (is_array($full) ? ($full['steps'] ?? []) : []);
        $queries = [];
        $chunks = [];
        foreach ((array) $steps as $step) {
            $type = is_object($step) ? (string) ($step->type ?? '') : (string) ($step['type'] ?? '');
            $arguments = is_object($step) ? ($step->arguments ?? null) : ($step['arguments'] ?? null);
            $results = is_object($step) ? ($step->result ?? []) : ($step['result'] ?? []);

            if ($type === 'google_search_call') {
                $step_queries = is_object($arguments)
                    ? ($arguments->queries ?? [])
                    : (is_array($arguments) ? ($arguments['queries'] ?? []) : []);
                $single_query = is_object($arguments)
                    ? ($arguments->query ?? '')
                    : (is_array($arguments) ? ($arguments['query'] ?? '') : '');
                foreach ((array) $step_queries as $query) {
                    if (is_string($query) && trim($query) !== '') {
                        $queries[] = trim($query);
                    }
                }
                if (is_string($single_query) && trim($single_query) !== '') {
                    $queries[] = trim($single_query);
                }
            } elseif ($type === 'google_search_result') {
                foreach ((array) $results as $item) {
                    $url = is_object($item) ? (string) ($item->url ?? '') : (string) ($item['url'] ?? '');
                    $title = is_object($item) ? (string) ($item->title ?? '') : (string) ($item['title'] ?? '');
                    if ($url !== '') {
                        $chunks[] = ['web' => ['uri' => $url, 'title' => $title]];
                    }
                }
            }
        }

        if ($queries || $chunks) {
            return [
                'webSearchQueries' => array_values(array_unique($queries)),
                'groundingChunks' => $chunks,
            ];
        }
        return [];
    }

    private function host_of(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
    }

    private function host_matches_any(string $host, array $hosts): bool
    {
        foreach ($hosts as $h) {
            $suffix = '.' . $h;
            if ($h !== '' && ($host === $h || (strlen($host) > strlen($suffix) && substr($host, -strlen($suffix)) === $suffix))) {
                return true;
            }
        }
        return false;
    }

    /** Trả về số nhóm nếu URL nằm trong danh sách (đúng cả đường dẫn nếu rule có đường dẫn), ngược lại null. */
    private function match_source_tier(string $url, array $tiers, bool $host_only = false): ?int
    {
        $host = $this->host_of($url);
        $path = ltrim((string) wp_parse_url($url, PHP_URL_PATH), '/');
        foreach ($tiers as $tier => $rules) {
            foreach ($rules as $rule) {
                [$rule_host, $rule_path] = array_pad(explode('/', $rule, 2), 2, '');
                if (!$this->host_matches_any($host, [$rule_host])) {
                    continue;
                }
                if (
                    $host_only || $rule_path === ''
                    || $path === rtrim($rule_path, '/')
                    || strpos($path, rtrim($rule_path, '/') . '/') === 0
                ) {
                    return (int) $tier;
                }
            }
        }
        return null;
    }

    /** groundingChunks[].web.uri là link redirect của Google. Lấy URL thật từ header Location. */
    private function resolve_grounding_url(string $uri): string
    {
        if (strpos($uri, 'vertexaisearch.cloud.google.com') === false) {
            return $uri;
        }
        $args = ['timeout' => 8, 'user-agent' => 'Mozilla/5.0 (compatible; SOCBot/1.0)'];

        $res = wp_remote_get($uri, $args + ['redirection' => 0]);
        if (!is_wp_error($res)) {
            $loc = wp_remote_retrieve_header($res, 'location');
            $loc = is_array($loc) ? reset($loc) : $loc;
            if (is_string($loc) && preg_match('#^https?://#i', $loc)) {
                return $loc;
            }
        }

        // dự phòng: để WP tự follow rồi đọc URL cuối
        $res = wp_remote_get($uri, $args + ['redirection' => 5]);
        if (is_wp_error($res) || empty($res['http_response']) || !method_exists($res['http_response'], 'get_response_object')) {
            return '';
        }
        $final = (string) ($res['http_response']->get_response_object()->url ?? '');
        return strpos($final, 'vertexaisearch.cloud.google.com') === false ? $final : '';
    }

    /**
     * Chọn nguồn cho 1 claim:
     * 1) URL lấy từ groundingChunks (không lấy URL model tự viết)
     * 2) loại nguồn cấm và nguồn ngoài danh sách, kiểm cả đường dẫn
     * 3) xếp theo nhóm ưu tiên, rồi theo domain ít dùng nhất để bài không dồn vào 1-2 domain
     * 4) mở trang xác minh (tùy chọn), bỏ trang LỆCH hoặc không nêu claim
     */
    private function pick_grounded_sources(string $claim, string $text, array $grounding, array $tiers, array $excludes, array &$domain_use, $gemini, bool $verify, bool $require_verified = false): array
    {
        if (mb_stripos($text, 'KHÔNG_TÌM_THẤY') !== false) {
            return [];
        }

        // domain model xác nhận được (cột 2) và bỏ domain model tự ghi LỆCH
        $endorsed = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $cols = array_map('trim', explode('|', $line));
            if (count($cols) >= 4) {
                $d = $this->normalize_source_rule($cols[1]);
                if ($d !== '' && mb_stripos($cols[3], 'LỆCH') === false) {
                    $endorsed[] = $d;
                }
            }
        }

        $candidates = [];
        $seen = [];
        foreach (array_slice((array) ($grounding['groundingChunks'] ?? []), 0, 12) as $chunk) {
            $uri   = (string) ($chunk['web']['uri'] ?? '');
            $title = strtolower(trim((string) ($chunk['web']['title'] ?? '')));
            if ($uri === '') {
                continue;
            }

            // title của chunk thường chỉ là domain: lọc sớm để đỡ phải resolve redirect
            if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $title)) {
                $hint = preg_replace('/^www\./', '', $title);
                if ($this->host_matches_any($hint, $excludes)) {
                    continue;
                }
                if ($this->match_source_tier('https://' . $hint . '/', $tiers, true) === null) {
                    continue;
                }
                if ($endorsed && !$this->host_matches_any($hint, $endorsed)) {
                    continue;
                }
            }

            $real = $this->resolve_grounding_url($uri);
            if ($real === '' || isset($seen[$real])) {
                continue;
            }
            $seen[$real] = true;

            $host = $this->host_of($real);
            if ($this->host_matches_any($host, $excludes)) {
                continue;
            }
            $tier = $this->match_source_tier($real, $tiers);
            if ($tier === null) {
                continue;
            }
            $candidates[] = [
                'url'      => $real,
                'tier'     => $tier,
                'domain'   => $host,
                'title'    => '',
                'verdict'  => 'CHƯA_KIỂM_TRA',
                'evidence' => '',
            ];
        }

        usort($candidates, static function ($a, $b) use ($domain_use) {
            return [$a['tier'], $domain_use[$a['domain']] ?? 0] <=> [$b['tier'], $domain_use[$b['domain']] ?? 0];
        });

        $want = 2;      // số nguồn tối đa cho mỗi claim
        $max_try = 2;   // giữ thời gian kiểm chứng trong giới hạn của một lượt xử lý
        $tried = 0;
        $picked = [];
        foreach ($candidates as $cand) {
            if (count($picked) >= $want || $tried >= $max_try) {
                break;
            }
            if ($verify) {
                $tried++;
                $cand = array_merge($cand, $this->verify_source_page($cand['url'], $claim, $gemini));
                if (in_array($cand['verdict'], ['LỆCH', 'KHÔNG_NÊU'], true)) {
                    continue;
                }
                if ($require_verified && $cand['verdict'] !== 'KHỚP') {
                    continue;
                }
            }
            $picked[] = $cand;
            $domain_use[$cand['domain']] = ($domain_use[$cand['domain']] ?? 0) + 1;
        }
        return $picked;
    }

    /**
     * Mở trang, lấy văn bản rồi hỏi Gemini (không bật tool) xem trang có xác nhận claim không.
     * Trả về verdict: KHỚP | MỘT_PHẦN | LỆCH | KHÔNG_NÊU | KHÔNG_TẢI_ĐƯỢC | CHƯA_KIỂM_TRA.
     * Không tải được (site chặn bot, trang JS) thì giữ nguồn ở trạng thái chưa xác minh thay vì loại.
     */
    private function verify_source_page(string $url, string $claim, $gemini): array
    {
        $fail = static function ($verdict, $title = '') {
            return ['verdict' => $verdict, 'title' => $title, 'evidence' => ''];
        };

        $res = wp_safe_remote_get($url, [
            'timeout'    => 12,
            'redirection' => 3,
            'limit_response_size' => 1500000,
            'user-agent' => 'Mozilla/5.0 (compatible; SOCBot/1.0)',
        ]);
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
            return $fail('KHÔNG_TẢI_ĐƯỢC');
        }

        $html  = (string) wp_remote_retrieve_body($res);
        $title = '';
        if (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m)) {
            $title = trim(html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        $html = preg_replace('~<(script|style|noscript|nav|footer|header)\b.*?</\1>~is', ' ', $html);
        $text = trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $html)));
        if (mb_strlen($text) < 200) {
            return $fail('KHÔNG_TẢI_ĐƯỢC', $title);
        }
        $text = mb_substr($text, 0, 15000);

        $system = <<<'SYS'
Bạn kiểm tra xem một trang web có xác nhận đúng một nhận định hay không. Chỉ dựa vào NỘI DUNG TRANG, không dùng kiến thức bên ngoài.
Trả về DUY NHẤT một JSON hợp lệ, không markdown, không lời dẫn:
{"verdict":"KHỚP|MỘT_PHẦN|LỆCH|KHÔNG_NÊU","evidence":"trích nguyên văn dưới 20 từ từ trang, hoặc rỗng","mismatch":"nêu số hoặc điều kiện lệch nếu có"}
- KHỚP: trang nêu cùng con số, mốc thời gian và điều kiện với nhận định.
- MỘT_PHẦN: trang nêu ý tương tự nhưng thiếu hoặc khác một chi tiết.
- LỆCH: trang nêu số, mốc hoặc điều kiện khác, hoặc mâu thuẫn với nhận định.
- KHÔNG_NÊU: trang không nói về nhận định này.
SYS;

        $result = $gemini->generate_content_AI_v3(["NHẬN ĐỊNH: {$claim}\n\nNỘI DUNG TRANG:\n{$text}"], $system, '', false);
        if (!$this->is_valid_response_v3($result)) {
            return $fail('CHƯA_KIỂM_TRA', $title);
        }
        $json = $this->handle_gemini_json((string) ($result['text'] ?? ''));
        $verdict = is_array($json) ? (string) ($json['verdict'] ?? '') : '';
        if (!in_array($verdict, ['KHỚP', 'MỘT_PHẦN', 'LỆCH', 'KHÔNG_NÊU'], true)) {
            return $fail('CHƯA_KIỂM_TRA', $title);
        }
        return [
            'verdict'  => $verdict,
            'title'    => $title,
            'evidence' => (string) ($json['evidence'] ?? ''),
        ];
    }
}
