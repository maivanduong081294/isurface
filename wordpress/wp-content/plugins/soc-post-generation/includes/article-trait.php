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
        if ($method === 'handle_article_auto_push' && $this->writes_part($post_id, 'content')) {
            $this->append_references($post_id); // Sau mọi bước soát và chèn ảnh, để AI không sửa link nguồn.
        }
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
                if (!$this->research_article_facts($post_id, $partner_id)) {
                    return $this->done($post_id);
                }
                $this->set_progress($post_id, 1);
                $prompts = array_filter([$this->facts_prompt($post_id)]);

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
            'pg_sources_exclude' => $source_prompt_content['exclude'] ?? '',
            'pg_sources_hidden' => $source_prompt_content['hidden'] ?? '',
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
            'pg_sources_exclude',
            'pg_sources_hidden',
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
                'pg_sources_exclude' => 'exclude',
                'pg_sources_hidden' => 'hidden',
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

            $prompts = array_filter([$this->facts_prompt($post_id)]);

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
                $post_data['post_name'] = $this->article_slug($post_id, $title);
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

    /** Biên tập bằng danh sách chỗ sửa, phần còn lại của bài giữ nguyên từng ký tự. Trả về null khi AI chưa trả lời được, để bước này chờ chạy lại. */
    private function main_fix_edits(int $post_id, int $partner_id, string $content, string $prompt): ?string
    {
        $result = $this->call_gemini_v3($partner_id, [
            ...array_filter([$this->facts_prompt($post_id)]),
            "[CONTENT] => {$content}",
            $prompt,
            <<<'PROMPT'
            ## CÁCH TRẢ KẾT QUẢ (thay cho mọi yêu cầu trả về toàn bộ bài ở trên)
            Chỉ trả về một đối tượng JSON hợp lệ, không bọc markdown, không giải thích:
            { "edits": [ { "before": "<đoạn HTML gốc>", "after": "<đoạn HTML sau khi sửa>" } ] }
            - Chỉ ghi những chỗ thật sự có lỗi theo các bước trên. Câu đã đúng và đọc được thì giữ nguyên, không diễn đạt lại. Bài không có lỗi thì trả về "edits" rỗng.
            - "before" chép y nguyên từ [CONTENT], gồm trọn một thẻ hoặc vài thẻ đứng liền nhau, và chỉ xuất hiện một lần. Các "before" không chồng lên nhau.
            - Thêm nội dung còn thiếu: lấy thẻ đứng ngay cạnh làm "before", "after" gồm thẻ đó và phần thêm. Xoá thì để "after" là chuỗi rỗng.
            - Chỉ sửa lỗi, không rút gọn và không viết dài thêm: tổng số từ sau khi sửa gần bằng bài gốc, dù bài dài hay ngắn hơn yêu cầu.
            - Không đổi danh sách hoặc bảng thành đoạn văn.
            - Mọi con số trong "after" phải đang có trong bài hoặc trong dữ kiện đã tra nguồn.
            - Cụm từ mới viết ra phải là cách nói thông dụng, đúng tên gọi của bộ phận, dụng cụ, thao tác. Không ghép hai tên gọi với nhau.
            PROMPT,
            ...array_filter([$this->unsourced_numbers_prompt($post_id, $content), $this->named_claims_prompt($post_id, $partner_id, $content), $this->repeated_ideas_prompt($partner_id, $content), $this->repeated_numbers_prompt($content), $this->repeated_advice_prompt($content), $this->weak_claims_prompt($post_id, $content), $this->single_source_prompt($post_id, $content), $this->doubtful_claims_prompt($post_id, $partner_id, $content), $this->critique_prompt($post_id, $partner_id, $content)]),
        ], true, null, '', false, $post_id);
        if (!is_array($result) || !$this->is_valid_response_v3($result) || trim((string) ($result['text'] ?? '')) === '') {
            return null;
        }
        $data = $this->handle_gemini_json($result['text']);
        if (!is_array($data) || !is_array($data['edits'] ?? null)) {
            // Trả sai định dạng nhiều lần thì giữ bài đang có: bước soát sau vẫn kiểm tra lại cả bài.
            return $this->ai_output_rejected($post_id, 'main_fix', __('AI không biên tập được toàn bài, hãy tự kiểm tra lại.', 'spg')) ? $content : null;
        }

        // Danh sách hoặc bảng đổi thành đoạn văn thì khó đọc lướt hơn: bỏ chỗ sửa đó. Xoá hẳn thì được.
        $has_list = static fn(string $html): bool => preg_match('~<(?:li|td)\b~i', $html) === 1;
        $edits = array_filter($this->drop_new_number_edits($post_id, $data['edits'], $content), static fn($edit): bool => !is_array($edit) || !is_string($edit['before'] ?? null) || !is_string($edit['after'] ?? null)
            || trim($edit['after']) === '' || !$has_list($edit['before']) || $has_list($edit['after']));
        $edited = $this->apply_content_edits($post_id, $content, array_values($edits));

        // Tiêu đề h1 lưu riêng ở post_title, không nằm trong nội dung.
        return $this->vietnamese_decimals(trim((string) preg_replace('~<h1\b[^>]*>.*?</h1>\s*~is', '', $edited)));
    }

    /** "Áp dụng cho năm thủ tục sau:" mà danh sách ngay dưới còn bốn mục vì đã xoá bớt: sửa lại số đếm. */
    private function recount_lists(string $html): string
    {
        $words = [2 => 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín', 'mười'];

        return (string) preg_replace_callback('~(?<![\p{L}\p{N}])(' . implode('|', $words) . '|[2-9]|10)((?:\s+\p{L}+){1,4}\s+(?:sau|sau đây|dưới đây)\s*[:.]?\s*</p>\s*<(ul|ol)\b[^>]*>)((?:(?!<[uo]l\b).)*?)(?=</\3>)~isu', static function (array $m) use ($words): string {
            $count = preg_match_all('~<li\b~i', $m[4]);
            $said = is_numeric($m[1]) ? (int) $m[1] : (int) array_search(mb_strtolower($m[1]), $words, true);
            if ($count === $said || $count < 2 || $count > 10) {
                return $m[0];
            }

            return (is_numeric($m[1]) ? (string) $count : $words[$count]) . $m[2] . $m[4];
        }, $html);
    }

    /** "8.5 kg", "1.5–2 HP" viết kiểu Việt Nam thành "8,5 kg", "1,5–2 HP". Chỉ đổi khi có đơn vị đo đứng sau, để không đụng tới số phiên bản như Bluetooth 5.3. */
    private function vietnamese_decimals(string $html): string
    {
        $unit = '(?:HP|ngựa|kg|g|mg|km|m|cm|mm|m²|m2|m³|m3|lít|l|ml|kWh|kW|W|V|A|inch|giờ|phút|giây|tháng|năm|lần|triệu|tỷ|đồng|°C|%)(?![\p{L}\p{N}])';
        $pattern = '~(?<![\d.,\p{L}])(\d{1,3})\.(\d{1,2})(?=(?:\s*(?:[-–—]|đến)\s*\d+(?:[.,]\d+)?)?\s*' . $unit . ')~u';

        return implode('', array_map(
            static fn(string $part): string => str_starts_with($part, '<') ? $part : (string) preg_replace($pattern, '$1,$2', $part),
            preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html]
        ));
    }

    /** Đặt lại tên cho một tiêu đề: bản mới giữ chưa tới nửa số chữ của bản cũ. Sửa chính tả hay đổi con số thì không tính. */
    private function renames_heading(string $before, string $after): bool
    {
        if (trim($after) === '' || !preg_match('~^\s*<h[23]\b[^>]*>(?:(?!</h[23]>).)*</h[23]>\s*$~isu', $before)) {
            return false;
        }
        $words = static fn(string $html): array => array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(wp_strip_all_tags($html)), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $old = $words($before);

        return $old && count(array_intersect($old, $words($after))) < count($old) / 2;
    }

    /** Bỏ các chỗ sửa đưa số liệu không có trong bài vào. */
    private function drop_new_number_edits(int $post_id, array $edits, string $content): array
    {
        $kept = array_filter($edits, fn($edit): bool => !is_array($edit) || !$this->adds_new_number((string) (is_scalar($edit['after'] ?? '') ? $edit['after'] ?? '' : ''), $content . "\n" . $this->facts_text($post_id)));
        if (count($kept) < count($edits)) {
            error_log("Sửa bài - {$post_id} - bỏ " . (count($edits) - count($kept)) . ' chỗ sửa vì thêm số liệu không có trong bài.');
        }

        return array_values($kept);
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

            // Chia việc: chỉ sửa đúng chỗ lỗi, giữ nguyên độ dài. Viết lại cả bài hay sinh lỗi mới ở những câu vốn đã ổn.
            $current = (string) get_post_field('post_content', $post_id, 'raw');
            if (SOCGemini::usesFullFlow($partner_id)) {
                $edited = $this->main_fix_edits($post_id, $partner_id, $current, $prompt_main_check);
                if ($edited === null) {
                    return $this->done($post_id);
                }
                if ($edited !== $current) {
                    wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $edited]));
                }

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
                $post_data['post_name'] = $this->article_slug($post_id, $title);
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

    /** @return array{allow: bool, sources: string, exclude: string, hidden: string} */
    private function get_source_prompt_settings(int $post_id, int $partner_id): array
    {
        $config = $this->get_article_prompt_config_for_post($post_id);

        return [
            'allow' => (bool) (int) get_post_meta($partner_id, 'pg_article_source_allow', true),
            'sources' => (string) ($config['pg_sources_prompt'] ?? ''),
            'exclude' => (string) ($config['pg_sources_exclude'] ?? ''),
            'hidden' => (string) ($config['pg_sources_hidden'] ?? ''),
        ];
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
     * Cấu hình viết bằng Gemini: Agnes hoặc Gemini Lite tìm lỗi, Gemini sửa gộp, xem fix_review_findings().
     * Ghi "Cách chấm từng mục:" thì soát riêng từng mục h2: đọc cả bài một lượt AI hay lướt qua lỗi chữ.
     *
     * @param string[] $criteria
     * @param array{meta_title: string, meta_description: string} $meta
     * @param array<int, array{ten: string, ly_do: string}> $failed Mục checklist khác không đạt, chỉ dùng khi chia việc cho hai AI.
     * @return array{0: string, 1: array<string, string>} Bài sau khi sửa và các meta cần đổi.
     */
    private function review_article_criteria(int $post_id, string $content, array $criteria, string $api_key, array $meta, array $failed = []): array
    {
        $changed_meta = [];
        $content = $this->normalize_article_layout($this->normalize_faq_headings($content));
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        // Chia việc: Agnes hoặc Gemini Lite tìm hết lỗi trước, Gemini kiểm tra lại và sửa gộp một lượt. Lưu phần đã soát để lượt chờ sau không soát lại.
        $split = SOCGemini::usesFullFlow($partner_id);
        $find_key = $split ? $this->getApiKeyContent($partner_id, 'assist') : $api_key;
        $hash = md5($content . implode('', $criteria));
        $saved = $split ? get_post_meta($post_id, 'pg_review_found', true) : [];
        $saved = is_array($saved) && ($saved['hash'] ?? '') === $hash ? $saved : ['hash' => $hash, 'found' => []];
        $unanswered = 0;
        $tasks = [];
        foreach ($criteria as $criterion) {
            $by_section = str_contains($criterion, 'Cách chấm từng mục:');
            foreach ($by_section ? array_keys($this->article_sections($content)) : [null] as $index) {
                $tasks[] = [$criterion, $index];
            }
        }
        $review_system = 'Bạn là biên tập viên tiếng Việt khó tính, chỉ kết luận dựa trên bằng chứng có trong bài.';
        $ready = $split ? $this->ask_review_together($post_id, $partner_id, $content, $tasks, $saved['found'], $meta, $review_system) : [];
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
            $meta_text = $this->review_meta_text($current_meta);
            $questions = $this->review_questions($criterion, $index !== null, $split);
            $fix = $this->review_fix_prompt($criterion);
            try {
                $ask = function (array $prompts, string $key) use ($review_system): string {
                    foreach ([0, 20] as $delay) {
                        sleep($delay);
                        $gemini = new SOCGemini();
                        $gemini->setDefaultAPIKey($key);
                        $result = $gemini->generate_content_AI_v3($prompts, $review_system, '');
                        if (is_array($result) && $this->is_valid_response_v3($result) && trim((string) ($result['text'] ?? '')) !== '') {
                            return trim((string) $result['text']);
                        }
                    }

                    return '';
                };
                $context = $index === null ? [$meta_text, "[CONTENT] => {$part}"] : ["[CONTENT] => {$part}"];
                // Câu nào chưa có trả lời từ lượt hỏi cùng lúc thì hỏi lại riêng.
                $answers = [];
                foreach ($questions as $number => $question) {
                    $answers[] = $ready["{$task}:{$number}"] ?? $ask(array_merge($context, [$question]), $find_key);
                }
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
                        $saved['found'][$task] = $this->real_review_findings($found, $index === null ? $content . "\n" . $meta_text : $part);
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

        return $split ? $this->fix_review_findings($post_id, $content, $criteria, $tasks, $saved['found'], $api_key, $meta, $failed) : [$content, $changed_meta];
    }

    /**
     * Hỏi cùng lúc mọi phần chưa soát, thay vì chờ từng câu một.
     *
     * @param array<int, array{0: string, 1: int|null}> $tasks
     * @param array<string, string> $found Phần đã soát xong ở lượt trước.
     * @return array<string, string> Câu trả lời theo "mã phần:số câu". Câu lỗi thì không có.
     */
    private function ask_review_together(int $post_id, int $partner_id, string $content, array $tasks, array $found, array $meta, string $system): array
    {
        $sections = $this->article_sections($content);
        $jobs = [];
        foreach ($tasks as [$criterion, $index]) {
            $task = md5($criterion) . ':' . (int) $index;
            if (isset($found[$task]) || ($index !== null && !isset($sections[$index]))) {
                continue;
            }
            $context = $index === null ? [$this->review_meta_text($meta), "[CONTENT] => {$content}"] : ["[CONTENT] => {$sections[$index]}"];
            foreach ($this->review_questions($criterion, $index !== null, true) as $number => $question) {
                $jobs["{$task}:{$number}"] = array_merge($context, [$question]);
            }
        }

        try {
            return (new SOCGemini())->askAssistTogether($partner_id, $jobs, $system, function () use ($post_id): void {
                $this->set_progress($post_id, 1);
                if (function_exists('set_time_limit')) {
                    @set_time_limit(660);
                }
            });
        } catch (Throwable $e) {
            error_log("ask_review_together [{$post_id}]: " . $e->getMessage());

            return [];
        }
    }

    private function review_meta_text(array $meta): string
    {
        return "[META_TITLE]: {$meta['meta_title']}\n[META_DESCRIPTION]: {$meta['meta_description']}";
    }

    /** @return string[] Các câu hỏi để soát một phần bài theo một tiêu chí. */
    private function review_questions(string $criterion, bool $by_section, bool $split): array
    {
        $find = "Soát bài trên theo đúng một tiêu chí dưới đây, làm theo phần \"Cách chấm\". Chỉ ghi các chỗ không đạt, mỗi chỗ một dòng: trích nguyên văn đoạn lỗi => sửa thành gì. "
            . "Không ghi chỗ đã đạt. Không có lỗi thì chỉ trả lời: Đạt.\n{$criterion}";
        $questions = !$by_section ? [$find] : [
            "Đọc từng câu của đoạn trên theo tiêu chí dưới đây. Tìm: từ không có nghĩa hoặc sai chính tả, từ bị lặp hay thiếu, cụm từ người Việt không nói, tiêu đề đọc không ra nghĩa. "
                . "Đọc cả tiêu đề, từng ô bảng và từng gạch đầu dòng. Mỗi lỗi một dòng: trích nguyên văn cụm lỗi => cụm sửa. Không góp ý văn phong, không báo câu đã đúng. Không có lỗi thì chỉ trả lời: Đạt.\n{$criterion}",
            "Đọc đoạn trên và chỉ tìm chỗ tự mâu thuẫn hoặc vô lý: tự tính lại từng phép tính và hệ số rồi so với ví dụ và bảng, so các con số nói về cùng một việc, xem câu trả lời Có/Không có khớp phần giải thích không, xem lời khuyên trong bảng có làm được không. "
                . "Mỗi lỗi một dòng: trích nguyên văn => cụm sửa. Chỉ báo khi sai rõ ràng. Không có lỗi thì chỉ trả lời: Đạt.",
        ];
        if ($split && $by_section) {
            // Hỏi chung thì AI lướt qua cụm ghép sai như "dàn khe tản nhiệt"; bắt chép ra từng cụm mới thấy. Báo thừa thì Gemini lọc lại.
            $questions[] = "Soát cách ghép từ trong đoạn trên, làm đủ hai phần.\nPhần 1: chép lại nguyên văn mọi cụm danh từ chỉ bộ phận, vật dụng, chất liệu và mọi cụm chỉ thao tác, mức độ trong đoạn, mỗi cụm một dòng, kèm nhận xét ngắn: người trong nghề có gọi đúng như vậy không, có ghép nhầm hai tên với nhau, thừa chữ hay thiếu chữ không. Phần này không dùng dấu =>.\n"
                . 'Phần 2: chỉ ghi các cụm sai rõ ràng, mỗi cụm một dòng: trích nguyên văn cụm sai => cụm đúng. Cách gọi khác nhưng vẫn đúng thì không ghi. Không có cụm sai thì ghi: Đạt.';
        }

        return $questions;
    }

    /**
     * Giữ những dòng "trích => sửa" mà đoạn trích thật sự có trong bài. AI soát hay kèm lời suy luận,
     * chép lại câu hỏi hoặc trích chữ không có trong bài.
     */
    private function real_review_findings(string $found, string $content): string
    {
        $plain = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', str_replace(['“', '”', '"', '‘', '’', "'", '*', '`'], '', html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')))));
        // Thẻ đóng thành khoảng trắng để chữ của hai ô bảng không dính nhau.
        $article = $plain((string) preg_replace('~</(?:p|li|td|th|h[1-6])>~i', '$0 ', $content));
        $lines = [];
        foreach (preg_split('/\R/u', $found) ?: [] as $line) {
            $parts = preg_split('/\s*(?:=>|=&gt;|→)\s*/u', $line, 2);
            if (count($parts) < 2 || trim($parts[1]) === '' || $plain($parts[0]) === $plain($parts[1])) {
                continue;
            }
            // Đoạn trích có thể đứng sau nhãn, nằm trong ngoặc kép hoặc bị lược giữa câu bằng dấu ba chấm.
            $quotes = [$parts[0], (string) preg_replace('/^[\s\-*•\d.)]+/u', '', $parts[0]), (string) preg_replace('/^[^:]{1,40}:\s*/u', '', $parts[0])];
            if (preg_match_all('/["“]([^"”]{4,})["”]/u', $parts[0], $inner)) {
                array_push($quotes, ...$inner[1]);
            }
            foreach ($quotes as $quote) {
                array_push($quotes, ...array_filter(preg_split('/\s*(?:\.{3}|…)\s*/u', $quote) ?: [], static fn(string $piece): bool => mb_strlen($piece) >= 12));
            }
            foreach ($quotes as $quote) {
                $quote = rtrim($plain($quote), ' .,;:');
                if (mb_strlen($quote) >= 2 && str_contains($article, $quote)) {
                    $lines[] = trim($line);
                    break;
                }
            }
        }

        return implode("\n", array_unique($lines));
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
     * Gemini kiểm tra lại các lỗi Agnes hoặc bản Lite tìm được, tự đọc lại cả bài rồi sửa một lượt. Không có lỗi nào vẫn gọi, vì Agnes hay bỏ sót mâu thuẫn. Chưa soát xong hoặc Gemini hết lượt thì ném lỗi để bước này chờ chạy lại.
     *
     * @param array<int, array{0: string, 1: int|null}> $tasks
     * @param array<string, string> $found
     * @return array{0: string, 1: array<string, string>}
     */
    private function fix_review_findings(int $post_id, string $content, array $criteria, array $tasks, array $found, string $api_key, array $meta, array $failed = []): array
    {
        if (count($found) < count($tasks)) {
            throw new RuntimeException(sprintf('AI mới soát được %d/%d phần, chờ lượt sau soát tiếp.', count($found), count($tasks)));
        }

        $lines = [];
        foreach ($criteria as $criterion) {
            $of_criterion = array_filter($found, static fn(string $text, string $task): bool => $text !== '' && str_starts_with($task, md5($criterion)), ARRAY_FILTER_USE_BOTH);
            if ($of_criterion) {
                $lines[] = "## {$criterion}\n" . implode("\n", $of_criterion);
            }
        }
        foreach ($failed as $item) {
            $lines[] = "## {$item['ten']}\n{$item['ly_do']}";
        }

        [$settle, $weak] = $this->settle_prompt($post_id, (int) get_post_meta($post_id, 'pg_partner', true), $content);
        $gemini = new SOCGemini();
        $gemini->setDefaultAPIKey($api_key);
        $result = $gemini->generate_content_AI_v3([
            ...array_filter([$this->facts_prompt($post_id)]),
            "[META_TITLE]: {$meta['meta_title']}\n[META_DESCRIPTION]: {$meta['meta_description']}",
            "[CONTENT] => {$content}",
            ...array_filter([$this->repeated_ideas_prompt((int) get_post_meta($post_id, 'pg_partner', true), $content), $this->repeated_numbers_prompt($content), $this->repeated_advice_prompt($content), $this->weak_claims_prompt($post_id, $content), $this->single_source_prompt($post_id, $content), $this->doubtful_claims_prompt($post_id, (int) get_post_meta($post_id, 'pg_partner', true), $content), $this->critique_prompt($post_id, (int) get_post_meta($post_id, 'pg_partner', true), $content, false)]),
            '[LỖI TÌM ĐƯỢC] => ' . ($lines ? mb_substr(implode("\n\n", $lines), 0, 20000) : 'Không có.'),
            ...array_filter([$settle, $this->named_claims_prompt($post_id, (int) get_post_meta($post_id, 'pg_partner', true), $content)]),
            $this->review_fix_prompt('Các tiêu chí ghi sau dấu ## trong [LỖI TÌM ĐƯỢC], các số trong [SỐ NHẮC LẠI NHIỀU LẦN], các mục [TỶ LỆ CẦN XÉT LẠI], [MẪU SẢN PHẨM TỪ KHÓA KHÔNG HỎI] và [SỐ CHỈ CÓ Ở MỘT TRANG] (nếu có), [LỜI DẶN LẶP] (nếu có), các số trong [SỐ KHÔNG CÓ HÃNG XÁC NHẬN] (nếu có), các ý sai trong [CÂU NGHI SAI] (nếu có), các đoạn trong [ĐOẠN LẶP Ý] (nếu có), các góp ý đúng trong [PHẢN BIỆN], các đoạn trong [ĐOẠN CẦN XÉT] (nếu có), và các lỗi bạn tự tìm được theo quy tắc cuối cùng.')
                . "\n- [LỖI TÌM ĐƯỢC] do một AI khác lập và có thể báo nhầm: đọc lại từng chỗ trong bài. Báo nhầm thì bỏ qua, riêng từ địa phương hoặc từ không có trong tiếng Việt phổ thông luôn là lỗi thật; lỗi thật mà cách sửa đề xuất chưa tự nhiên thì tự viết cách sửa đúng. Không thay câu cụ thể bằng câu chung chung."
                . "\n- Nhiều lỗi trong cùng một thẻ thì gộp vào một phần tử của \"edits\"."
                . "\n- Trước khi trả lời, tự đọc lại cả bài một lượt và sửa thêm, dù danh sách không ghi: lời khuyên ở hai chỗ trái nhau (chỗ khuyên tránh, chỗ lại gợi ý làm; chỗ bắt buộc, chỗ tùy chọn; hai con số khác nhau cho cùng một việc; bài có quy tắc cộng thêm hoặc giảm bớt theo điều kiện thì áp quy tắc đó vào từng gợi ý có điều kiện ấy ở tóm tắt, bảng, mục chốt, ra số khác là lỗi; tần suất khuyên làm và cảnh báo về chính cách làm hoặc chất dùng đó), bước hướng dẫn thiếu thao tác nối tiếp (đã ngắt điện, khóa nước, tháo linh kiện mà không nhắc bật, mở, lắp lại trước bước cần dùng), câu sai kiến thức rõ ràng, câu vô nghĩa hoặc sai chính tả. Sửa ở câu lệch với phần lớn bài, không sửa câu đã đúng và không đổi văn phong."
                . "\n- Câu có cụm từ khóa chính \"" . $this->focus_keyword($post_id) . "\" mà mắc lỗi khác: sửa đúng lỗi đó, giữ nguyên cụm này trong câu. Không gỡ cụm này ra để câu gọn hơn."
                . "\n- Tiêu đề h2, h3 chỉ sửa chính tả, từ sai hoặc con số lệch, không đặt lại tên khác."
                . "\n- Meta nhắc tới thứ bài không có (công thức, bảng giá, số bước, số tiêu chí) thì viết lại meta đó cho đúng với bài, giữ nguyên từ khóa chính và độ dài.",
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
        delete_post_meta($post_id, 'pg_critique_saved');

        $edits = array_filter($this->drop_new_number_edits($post_id, $data['edits'] ?? [], $content), fn($edit): bool => !is_array($edit) || !$this->renames_heading((string) ($edit['before'] ?? ''), (string) ($edit['after'] ?? '')));

        $content = $this->apply_content_edits($post_id, $content, array_values($this->keep_lists_whole($content, $edits)), true);
        $content = $this->settle_claims($post_id, (int) get_post_meta($post_id, 'pg_partner', true), $content, $api_key, $weak);

        return [$this->rounded_article($post_id, $this->vietnamese_decimals($this->recount_lists($this->drop_wrong_percents($post_id, $this->drop_unanswered($post_id, $content))))), array_map([$this, 'vietnamese_decimals'], $changed_meta)];
    }

    /**
     * "10–15 g (1,5%)": hai con số lấy từ hai câu khác nhau của nguồn rồi ghép lại nên không khớp nhau. Bỏ phần trong ngoặc, giữ lượng.
     * Cùng một lượng nước thì đầu thấp và đầu cao phải ra cùng một tỷ số, nên không cần biết lượng nước là bao nhiêu.
     */
    private function drop_wrong_percents(int $post_id, string $content): string
    {
        $number = '(\d+(?:[.,]\d+)?)';
        $to = '\s*(?:-|–|&#8211;|&ndash;|đến)\s*';
        $value = static fn(string $text): float => (float) (preg_match('/^\d+\.\d{3}$/', $text) ? str_replace('.', '', $text) : str_replace(',', '.', $text));
        $dropped = [];
        $done = preg_replace_callback("~{$number}(?:{$to}{$number})?(\s*(?:kg|gram|gr|g|ml|lít))\s*\((?:khoảng|tương đương|tức|nồng độ|\s)*{$number}\s*%?(?:{$to}{$number})?\s*%\)~iu", static function (array $m) use ($value, &$dropped): string {
            [$low, $high, $from, $until] = [$value($m[1]), ($m[2] ?? '') === '' ? null : $value($m[2]), $value($m[4]), ($m[5] ?? '') === '' ? null : $value($m[5])];
            if ($high === null && $until === null) {
                return $m[0];
            }
            if ($high !== null && $until !== null && $low > 0 && $from > 0 && abs(($high / $until) / ($low / $from) - 1) <= 0.1) {
                return $m[0];
            }
            $dropped[] = $m[0];

            return substr($m[0], 0, (int) strrpos($m[0], '(')) === '' ? $m[0] : rtrim(substr($m[0], 0, (int) strrpos($m[0], '(')));
        }, $content);
        if ($done === null || !$dropped) {
            return $content;
        }
        error_log("Sửa bài - {$post_id} - bỏ phần trăm không khớp với lượng: " . implode(' | ', $dropped));

        return $done;
    }

    /**
     * Bỏ câu bài tự nói mình thiếu thông tin ("Các thông tin hiện có chưa nêu..."): đó là ghi chú của người viết, không phải câu trả lời.
     * Câu hỏi thường gặp mà trả lời như vậy thì bỏ cả câu hỏi, miễn mục đó còn ít nhất hai câu.
     */
    private function drop_unanswered(int $post_id, string $content): string
    {
        $gap = '(?:(?:thông tin|dữ kiện|dữ liệu|nguồn|tài liệu)\s+(?:trong bài|bài này|hiện có|hiện tại|đang có|được cung cấp|đã cung cấp|tham khảo|tra cứu được|thu thập được)|bài viết(?: này)?|bài này)(?:\s(?:này|hiện|cũng|vẫn|đều|còn))*\s(?:chưa|không)\s+(?:(?:nêu|đề cập|cho biết|ghi|xác định)|(?:có|đủ|cung cấp)\s+(?:\p{L}+\s+)?(?:thông tin|quy định|số liệu|dữ kiện|dữ liệu|con số|căn cứ|mốc|mức|nội dung|hướng dẫn))(?![\p{L}])';
        if (!preg_match("~{$gap}~iu", $content)) {
            return $content;
        }
        $dropped = 0;
        $done = preg_replace_callback('~(<h2\b[^>]*>[^<]*(?:câu hỏi thường gặp|giải đáp)[^<]*</h2>)(.*?)(?=<h2\b|$)~isu', static function (array $faq) use ($gap, &$dropped): string {
            $parts = preg_split('~(?=<h3\b)~i', $faq[2]) ?: [$faq[2]];
            $left = count($parts) - 1;
            foreach ($parts as $index => $part) {
                if ($index > 0 && $left > 2 && preg_match("~{$gap}~iu", $part)) {
                    unset($parts[$index]);
                    $left--;
                    $dropped++;
                }
            }

            return $faq[1] . implode('', $parts);
        }, $content);
        // Chỗ khác: chỉ bỏ câu đó, trừ khi nó là cả đoạn đứng ngay dưới tiêu đề.
        $done = preg_replace_callback('~(</h[1-6]>\s*)?<(p|li)\b[^>]*>(?:(?!</?(?:p|li|ul|ol)\b).)*</\2>~isu', static function (array $block) use ($gap, &$dropped): string {
            $cut = (string) preg_replace("~(?<=>|[.!?]\s)[^.!?<>]*{$gap}[^.!?<>]*[.!?]\s*~iu", '', $block[0], -1, $count);
            if (!$count) {
                return $block[0];
            }
            if (trim(wp_strip_all_tags($cut)) === '') {
                if ($block[1] !== '') {
                    return $block[0];
                }
                $cut = '';
            }
            $dropped += $count;

            return $cut;
        }, (string) ($done ?? $content));
        if ($done === null || $done === '') {
            return $content;
        }
        if ($dropped) {
            error_log("Sửa bài - {$post_id} - bỏ {$dropped} chỗ bài tự nói thiếu thông tin.");
        }

        return $done;
    }

    /** Mọi con số trong bài, viết về một kiểu: khoảng "15 đến 20" thành "15-20", số thập phân dùng dấu phẩy. @return string[] */
    private function article_numbers(string $html): array
    {
        $text = html_entity_decode(wp_strip_all_tags((string) preg_replace('~>~', '> ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/\d+(?:[.,]\d+)*(?:\s*(?:[-–—]|đến)\s*\d+(?:[.,]\d+)*)?/u', $text, $found);

        return array_map(static fn(string $number): string => (string) preg_replace(['/\s*(?:[-–—]|đến)\s*/u', '/(?<![\d.,])(\d+)\.(\d{1,2})(?![\d.,])/'], ['-', '$1,$2'], $number), $found[0]);
    }

    /** Lượt sửa lỗi không được đưa số liệu mới vào bài. Số từ 10 trở xuống được đổi, vì sửa "5 tiêu chí" thành "3 tiêu chí" là hợp lệ. */
    private function adds_new_number(string $after, string $content): bool
    {
        $known = $this->article_numbers($content);
        // "150 đến 200 lít" cũng là đã có số 150 và số 200.
        foreach ($known as $number) {
            array_push($known, ...explode('-', $number));
        }
        foreach (array_diff($this->article_numbers($after), $known) as $number) {
            if (str_contains($number, '-') || (float) str_replace(',', '.', (string) preg_replace('/\.(?=\d{3}(?!\d))/', '', $number)) > 10) {
                return true;
            }
        }

        return false;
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
     * Bước sửa không được đổi độ dài bài: chỗ sửa làm cả bài ngắn hoặc dài hơn 10% so với bản gốc thì bỏ qua.
     * $tight: bỏ qua cả chỗ sửa làm đoạn dài thêm nhiều, vì đó là viết thêm chứ không phải sửa lỗi.
     */
    private function apply_content_edits(int $post_id, string $content, array $edits, bool $tight = false): string
    {
        $original = $content;
        $skipped = 0;
        $length = $this->count_length($original, 'char');
        $change = 0;
        // Mỗi bước sửa thêm một ít thì cộng lại vẫn vượt giới hạn của bài: đã chạm mức tối đa thì chỉ nhận chỗ sửa không làm dài thêm.
        $limit = str_contains($original, '<h2') ? ($this->get_length_limits($post_id)['article'] ?? []) : [];
        $most = ($limit['unit'] ?? '') === 'word' ? (int) ($limit['cap'] ?? $limit['max'] ?? 0) : 0;
        // Chừa chỗ cho bước từ khóa chạy sau, nếu không bài vượt mức tối đa hoặc bước đó không còn chỗ để sửa câu.
        $most -= isset($limit['cap']) ? 80 : 0;
        $keyword = $this->keyword_density_goal($post_id) ? $this->focus_keyword($post_id) : '';
        // Mốc của năm nay được từ hai trang xác nhận thì không chỗ sửa nào được làm mất khỏi bài: AI hay xoá vì nhớ theo quy định cũ.
        $sourced = array_values(array_unique([...$this->confirmed_amounts($post_id), ...$this->institute_amounts($post_id)]));
        $rewrites = $sourced ? $this->dated_amounts(implode(' ', array_map(static fn($edit): string => is_array($edit) && is_string($edit['after'] ?? null) ? $edit['after'] : '', $edits))) : [];
        $lost = 0;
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
                || $this->changes_ratio_base($before, $after, $original)
                || ($tight && $this->count_length($after, 'char') > $this->count_length($before, 'char') * 1.25 + 30)
            ) {
                $skipped++;
                continue;
            }
            if ($keyword !== '' && $this->only_drops_keyword($before, $after, $keyword)) {
                $skipped++;
                continue;
            }
            $step = $this->count_length($after, 'char') - $this->count_length($before, 'char');
            if (abs($change + $step) > $length * 0.1 && abs($change + $step) > abs($change)) {
                $skipped++;
                continue;
            }
            $edited = str_replace($before, $after, $content);
            if ($most && $step > 40 && $this->count_length($edited, 'word') > $most) {
                $skipped++;
                continue;
            }
            $gone = array_diff(array_intersect($sourced, $this->dated_amounts($before)), $this->dated_amounts($after), $rewrites);
            if ($gone && array_diff($gone, $this->dated_amounts($edited))) {
                $lost++;
                continue;
            }
            $change += $step;
            $content = $edited;
        }
        if ($lost) {
            error_log("Sửa bài - {$post_id} - giữ lại {$lost} chỗ có mốc đã được nguồn mới xác nhận.");
        }
        if ($skipped) {
            error_log(sprintf('Sửa theo checklist - %d - bỏ qua %d/%d chỗ sửa không khớp bài hoặc đổi độ dài quá nhiều.', $post_id, $skipped, count($edits)));
        }

        // Chuyển chỗ một đoạn mà phần xoá bị bỏ qua thì đoạn đó lặp lại: bỏ bản thừa mới sinh ra.
        preg_match_all('~<(p|li|h2|h3)\b[^>]*>(?:(?!<\1\b).)*?</\1>~is', $content, $blocks);
        foreach (array_unique($blocks[0]) as $block) {
            $extra = substr_count($content, $block) - max(1, substr_count($original, $block));
            while ($extra-- > 0) {
                $content = substr_replace($content, '', (int) strrpos($content, $block), strlen($block));
            }
        }

        // Xoá hết ý lặp của một danh sách hoặc một mục thì bỏ luôn khung rỗng còn lại.
        $content = (string) preg_replace('~<(ul|ol)\b[^>]*>\s*</\1>\s*~i', '', $content);
        $content = (string) preg_replace('~<h3\b[^>]*>(?:(?!</h3>).)*</h3>\s*(?=<h[23]\b|$)~is', '', $content);
        $content = (string) preg_replace('~<h2\b[^>]*>(?:(?!</h2>).)*</h2>\s*(?=<h2\b|$)~is', '', $content);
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

    /** Chỗ sửa chỉ gỡ từ khóa chính ra, ý và số liệu y như cũ. Câu gượng đã có bước từ khóa viết lại; gỡ ở đây thì bước đó phải chèn bù vào câu khác. */
    private function only_drops_keyword(string $before, string $after, string $keyword): bool
    {
        if ($after === '' || $this->keyword_count($after, $keyword) >= $this->keyword_count($before, $keyword)) {
            return false;
        }
        $words = fn(string $html): array => array_count_values(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($this->plain_length_text($html), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        [$old, $new] = [$words((string) str_ireplace($keyword, ' ', $before)), $words((string) str_ireplace($keyword, ' ', $after))];
        $own = $words($keyword);
        $changed = 0;
        foreach ($old + $new as $word => $unused) {
            $changed += isset($own[$word]) ? 0 : abs(($old[$word] ?? 0) - ($new[$word] ?? 0));
        }

        return $changed <= max(3, array_sum($old) * 0.12);
    }

    /** Sửa lỗi theo checklist, xong thì đưa từ khóa chính về mật độ prompt yêu cầu. */
    private function handle_article_fix_content(int $post_id)
    {
        // Lượt trước đã sửa xong nhưng AI chưa trả lời phần từ khóa: không soát lại cả bài.
        $tries = (int) get_post_meta($post_id, 'pg_crawl_handle_density', true);
        if (!$tries) {
            $before = (string) get_post_field('post_content', $post_id, 'raw');
            $fixed = $this->fix_checklist_errors($post_id);
            if (!$fixed) {
                return $fixed;
            }
            $this->restore_lost_answers($post_id, $before);
        }

        $this->set_progress($post_id, 1);
        try {
            $reached = $this->reach_keyword_density($post_id);
        } catch (Throwable $e) {
            error_log("reach_keyword_density [{$post_id}]: " . $e->getMessage());
            $reached = true;
        }
        // Chờ tối đa ba lượt: thiếu từ khóa không đáng để giữ bài lại.
        if (!$reached && $tries < 2) {
            update_post_meta($post_id, 'pg_crawl_handle_density', $tries + 1);
            return $this->done($post_id);
        }
        delete_post_meta($post_id, 'pg_crawl_handle_density');

        return $this->done($post_id, 1);
    }

    /** Lượt sửa hay cắt đúng câu trả lời, chỉ còn câu dẫn: mục hỏi nào vì vậy mà thành né câu hỏi thì lấy lại đoạn trước khi sửa. */
    private function restore_lost_answers(int $post_id, string $before): void
    {
        if (!$this->can_use_decision((int) get_post_meta($post_id, 'pg_partner', true))) {
            return;
        }
        $answers = static function (string $html): array {
            preg_match_all('~<h[23]\b[^>]*>((?:(?!</h[23]>).)*\?)\s*</h[23]>\s*(<p\b[^>]*>(?:(?!</p>).)*</p>)(?=\s*(?:<h[1-6]\b|$))~isu', $html, $found, PREG_SET_ORDER);

            return array_column($found, 2, 1);
        };
        try {
            $content = (string) get_post_field('post_content', $post_id, 'raw');
            $old = $answers($before);
            $pairs = [];
            foreach ($answers($content) as $question => $now) {
                // Chỉ xét câu trả lời bị ngắn đi; viết lại cho đúng hơn thì để yên.
                if (isset($old[$question]) && mb_strlen(wp_strip_all_tags($now)) < mb_strlen(wp_strip_all_tags($old[$question])) * 0.8) {
                    $pairs[] = [$question, $old[$question], $now];
                }
            }
            $questions = [];
            foreach ($pairs as $index => $pair) {
                foreach ([1, 2] as $side) {
                    $questions["q{$index}_{$side}"] = [
                        'type' => 'noul',
                        'instructions' => 'Câu hỏi: "' . wp_strip_all_tags($pair[0]) . "\"\nTrả lời: \"" . wp_strip_all_tags($pair[$side]) . "\"\nĐọc xong người hỏi có biết mình nên làm gì hoặc chọn gì không?",
                        'criteria' => [
                            'true_description' => 'Có: nêu thẳng câu trả lời cho mọi trường hợp được hỏi.',
                            'false_description' => 'Không: chỉ nói chung, bảo là còn tùy mà không nói tùy thế nào, hoặc thiếu trường hợp được hỏi.',
                        ],
                    ];
                }
            }
            $scores = $questions ? (new SOCGemini())->decide('Biên tập viên soát mục hỏi đáp của bài.', $questions) : [];
            $count = 0;
            foreach ($pairs as $index => [, $was, $now]) {
                if ((float) ($scores["q{$index}_1"]['noul'] ?? 0) >= 0.6 && (float) ($scores["q{$index}_2"]['noul'] ?? 1) < 0.4 && substr_count($content, $now) === 1) {
                    $content = str_replace($now, $was, $content);
                    $count++;
                }
            }
            if ($count) {
                wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $content]));
                error_log("Câu trả lời bị cắt - {$post_id} - lấy lại {$count} đoạn.");
            }
        } catch (Throwable $e) {
            error_log("restore_lost_answers [{$post_id}]: " . $e->getMessage());
        }
    }

    private function fix_checklist_errors(int $post_id)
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

            if ($review) {
                // Tiêu chí được soát riêng thì không đưa vào lượt sửa chung nữa: kết quả chấm cũ không còn khớp bài.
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
            }
            // Chia việc: Agnes và bản Lite chấm checklist hay báo nhầm, nên các mục còn lại cũng đi qua lượt Gemini kiểm tra lại, không sửa thẳng.
            $merge_fix = $review && SOCGemini::usesFullFlow($partner_id);

            // Lượt trước đã soát xong nhưng lượt sửa chung bên dưới chưa chạy được: không soát lại bài chưa đổi.
            $already_reviewed = $review && get_post_meta($post_id, 'pg_reviewed_hash', true) === md5($content);
            if ($review && !$already_reviewed) {
                [$content, $review_meta] = $this->review_article_criteria($post_id, $content, $review, (string) $api_key, [
                    'meta_title' => (string) $meta_title,
                    'meta_description' => (string) $math_description,
                ], $merge_fix ? $fixed_list : []);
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
                if (!$fixed_list || $merge_fix) {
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
                        $post_data['post_name'] = $this->article_slug($post_id, $title);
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

    private function normalize_source_rule(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('#^https?://#', '', $s);
        $s = preg_replace('#^www\.#', '', $s);
        return trim($s, " \t\n\r\0\x0B/");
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
    private function match_source_tier(string $url, array $tiers): ?int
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
                    $rule_path === ''
                    || $path === rtrim($rule_path, '/')
                    || strpos($path, rtrim($rule_path, '/') . '/') === 0
                ) {
                    return (int) $tier;
                }
            }
        }
        return null;
    }
}
