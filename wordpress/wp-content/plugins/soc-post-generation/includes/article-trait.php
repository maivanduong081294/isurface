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
        // Sau mọi bước soát và chèn ảnh, để AI không sửa link nguồn. Tắt tự đẩy thì bước đẩy bị bỏ qua: chèn ở bước hoàn tất.
        if (($method === 'handle_article_auto_push' || (!$method && !$this->has_references($post_id))) && $this->writes_part($post_id, 'content')) {
            $this->append_references($post_id);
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
            // Một bước có nhiều lượt gọi AI: tính lại giờ của PHP ở mỗi lượt, nếu không cả bước bị ngắt giữa chừng khi AI chậm.
            if ((int) ini_get('max_execution_time') > 0 && function_exists('set_time_limit')) {
                @set_time_limit(660);
            }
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
                $researched = $this->research_finished($post_id, $partner_id);
                if (!$this->research_article_facts($post_id, $partner_id)) {
                    return $this->done($post_id);
                }
                if (!$researched) {
                    // Tra nguồn và lập dàn ý đều lâu: dàn ý chạy ở request sau để hosting không ngắt giữa chừng.
                    $this->researchedPost = $post_id;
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
                delete_post_meta($post_id, 'pg_article_size'); // Cỡ của dàn ý cũ không áp cho dàn ý mới.
                $prompts[] = $this->outline_length_rules($post_id);
                $prompts = array_values(array_filter($prompts));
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
                $content = $this->clean_html_content($content);
                $content = $this->last_outline_draft((string) $content);
                $full = $this->complete_outline($post_id, $partner_id, $content);
                if ($full !== $content) {
                    // Bước viết bài phải đọc dàn ý đã bổ sung, không đọc bản còn trong hội thoại cũ.
                    $content = $full;
                    $interaction_ids['outline'] = '';
                    update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);
                }
                update_post_meta($post_id, 'pg_crawl_handle_outline', $content);
                $this->save_article_size($post_id, $content);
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
            $length_rules = $this->article_length_rules($post_id, (string) $outline);
            if ($length_rules !== '') {
                $prompts[] = $length_rules;
            }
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

            $result = $this->write_in_halves($post_id, $partner_id, $prompts, $length_rules, (string) $outline)
                ?? $this->call_gemini_v3($partner_id, $prompts, $call_system, $gemini, $interaction_id, false, $post_id);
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
            // Các bước sau còn cắt bớt nên chỉ xét khi vượt mức tối đa quá một phần mười.
            $content = $this->trim_long_article($post_id, (string) $content, 1.1);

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

    /**
     * Cấu hình "Chỉ Agnes": Agnes viết cả bài một lượt thì dừng sớm, hụt 15 đến 30% số từ. Chia dàn ý làm hai nửa, viết nối tiếp rồi ghép.
     * Mỗi phần chỉ viết một lần; phần nào không dùng được thì trả về null để viết một lượt như thường.
     *
     * @return array{text: string, key: string, id: string}|null
     */
    private function write_in_halves(int $post_id, int $partner_id, array $prompts, string $length_rules, string $outline): ?array
    {
        if (get_post_meta($partner_id, 'pg_ai_content', true) !== 'agnes' || $length_rules === '' || $this->is_product_article($post_id)) {
            return null;
        }
        $halves = $this->outline_halves($post_id, $outline);
        if (!$halves) {
            return null;
        }
        $names = static fn(array $part): string => implode('; ', array_map(static fn(array $item): string => "\"{$item['name']}\"", $part));
        $orders = [
            "Bạn viết PHẦN ĐẦU: thẻ h1, sapo, khối tóm tắt nhanh rồi các mục: {$names($halves[0])}.\nLượt sau sẽ viết các mục: {$names($halves[1])}. Không viết các mục đó, không viết kết luận hay câu hỏi thường gặp nếu không được giao. Dừng ngay sau mục cuối của mình.",
            "Bạn viết PHẦN SAU, gồm đúng các mục: {$names($halves[1])}.\nĐã có sẵn trong [PHẦN ĐẦU ĐÃ VIẾT]: h1, sapo, tóm tắt nhanh và các mục: {$names($halves[0])}. Bắt đầu ngay bằng thẻ h2 của mục đầu tiên được giao, không viết h1, sapo, tóm tắt. Đọc phần đầu, giữ cùng cách xưng hô, tên gọi và khuyến nghị. Ý, con số, lời khuyên đã có ở phần đầu thì không nói lại; mục được giao trùng ý thì đi thẳng vào điều mới: điều kiện, ngoại lệ, cách xử lý.",
        ];
        $system = (string) ($this->get_article_prompt_config_for_post($post_id)['system_intro'] ?? '');
        $gemini = new SOCGemini();
        $parts = [];
        foreach ($orders as $index => $order) {
            $texts = array_map(fn(string $text): string => $text === $length_rules ? $this->half_length_rules($halves[$index]) : $text, array_values($prompts));
            // Phần sau đọc phần đầu rồi mới viết, để giọng văn liền mạch và không giải thích lại điều đã nói.
            if ($index > 0) {
                $texts[] = "[PHẦN ĐẦU ĐÃ VIẾT]\n{$parts[0]}\n[HẾT PHẦN ĐẦU]";
            }
            $texts[] = "## PHẦN ĐƯỢC GIAO (ưu tiên hơn mọi yêu cầu viết trọn bài ở trên)\nBài viết làm hai lượt theo cùng outline và dữ kiện, ghép lại thành một bài liền mạch. {$order}\nMỗi mục được giao mở bằng một thẻ h2 mang tên mục. Trong mục câu hỏi thường gặp, mỗi câu hỏi là một thẻ h3, câu trả lời nằm trong thẻ p riêng ngay dưới.\nMọi con số, khuyến nghị theo đúng outline và dữ kiện để hai phần khớp nhau. Không viết \"phần trên\", \"phần sau\", \"như đã nói\".";
            $part = '';
            // Trả về rỗng, không đúng HTML hoặc dừng sớm thì hỏi lại phần đó một lần, lấy bản dài hơn.
            $enough = array_sum(array_column($halves[$index], 'words')) * 0.6;
            for ($try = 0; $try < 2 && (!preg_match('~<h2\b~i', $part) || $this->count_length($part, 'word') < $enough); $try++) {
                $this->set_progress($post_id, 1);
                $again = trim($this->clean_html_content($gemini->askLite($texts, $system)));
                $part = preg_match('~<h2\b~i', $again) && $this->count_length($again, 'word') > $this->count_length($part, 'word') ? $again : $part;
            }
            if (!preg_match('~<h2\b~i', $part)) {
                error_log("Viết hai phần - {$post_id} - phần " . ($index + 1) . ' không dùng được nên viết một lượt.');

                return null;
            }
            // Tên mục được giao phải là h2: viết thành h3 thì mục đó dính vào mục đứng trước.
            $plain = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/^[\d.\s]+/u', '', wp_strip_all_tags($text))));
            $assigned = array_map($plain, array_column($halves[$index], 'name'));
            $parts[] = (string) preg_replace_callback('~<h3\b[^>]*>(.*?)</h3>~is', static fn(array $m): string => in_array($plain($m[1]), $assigned, true) ? "<h2>{$m[1]}</h2>" : $m[0], $part);
        }
        // Phần sau bắt đầu từ h2 đầu tiên; phần đầu viết lấn sang mục được giao cho phần sau thì bỏ mục viết lấn.
        $parts[1] = (string) preg_replace('~^.*?(?=<h2\b)~is', '', $parts[1], 1);
        $heads = static fn(string $html): array => preg_match_all('~<h2\b[^>]*>(.*?)</h2>~is', $html, $found) ? array_map(static fn(string $head): string => mb_strtolower(trim(wp_strip_all_tags($head))), $found[1]) : [];
        $later = $heads($parts[1]);
        $sections = $this->article_sections($parts[0]);
        foreach ($sections as $index => $section) {
            $head = $index > 0 ? ($heads($section)[0] ?? '') : '';
            if ($head !== '' && (in_array($head, $later, true) || (preg_match('/câu hỏi thường gặp|giải đáp/u', $head) && preg_grep('/câu hỏi thường gặp|giải đáp/u', $later)))) {
                unset($sections[$index]);
            }
        }
        $parts[0] = trim(implode('', $sections));
        $counts = array_map(fn(string $html): int => $this->count_length($html, 'word'), $parts);
        $wanted = array_map(static fn(array $part): int => array_sum(array_column($part, 'words')), $halves);
        $good = $heads($parts[0]) && $later && $counts[0] >= $wanted[0] * 0.5 && $counts[1] >= $wanted[1] * 0.5;
        error_log("Viết hai phần - {$post_id} - giao {$wanted[0]} + {$wanted[1]} từ, viết {$counts[0]} + {$counts[1]} từ" . ($good ? '.' : ', không dùng được nên viết một lượt.'));

        return $good ? ['text' => $parts[0] . "\n" . $parts[1], 'key' => '', 'id' => ''] : null;
    }

    /** Phần người đọc luôn cần ở từng kiểu bài. Kiểu bài khác thì không đòi phần nào. */
    private static array $coreParts = [
        'thutuc' => [
            'name' => 'Thủ tục, giấy tờ, đăng ký, nộp hồ sơ với cơ quan hoặc tổ chức.',
            'parts' => [
                'giayto' => 'Hồ sơ gồm những giấy tờ gì, kể cả đơn hoặc tờ khai',
                'noinop' => 'Nộp ở đâu: tên cơ quan tiếp nhận hoặc kênh nộp trực tuyến',
                'cacbuoc' => 'Các bước làm theo thứ tự, từ lúc bắt đầu tới khi nhận kết quả',
                'phi' => 'Phải trả bao nhiêu tiền hoặc được miễn khi nào',
                'thoihan' => 'Bao lâu có kết quả',
            ],
        ],
        'huongdan' => [
            'name' => 'Hướng dẫn tự làm một việc: nấu, trồng, sửa, lắp, vệ sinh, cài đặt, sử dụng.',
            'parts' => [
                'dungcu' => 'Cần chuẩn bị gì trước khi làm',
                'cacbuoc' => 'Các bước làm theo thứ tự',
                'ketqua' => 'Dấu hiệu nào cho biết đã làm đúng hoặc đã xong',
                'loi' => 'Lỗi hay gặp hoặc trường hợp không được, và cách xử lý',
            ],
        ],
        'chonmua' => [
            'name' => 'Chọn mua, chọn loại, chọn cỡ, hỏi giá.',
            'parts' => [
                'tieuchi' => 'Dựa vào những điểm nào để chọn',
                'nhucau' => 'Nhu cầu hoặc trường hợp nào thì chọn loại nào, cỡ nào',
                'tranh' => 'Khi nào không nên chọn, hoặc lỗi cần tránh khi chọn',
            ],
        ],
        'sosanh' => [
            'name' => 'So sánh hai hay nhiều thứ.',
            'parts' => [
                'khac' => 'Các điểm khác nhau chính, đặt cạnh nhau',
                'aihop' => 'Ai hoặc trường hợp nào nên chọn từng thứ',
            ],
        ],
        'giaithich' => [
            'name' => 'Giải thích: là gì, vì sao, dấu hiệu, có sao không.',
            'parts' => [
                'traloi' => 'Câu trả lời thẳng cho điều chủ đề hỏi',
                'visao' => 'Nguyên nhân hoặc cơ chế',
                'lamgi' => 'Người đọc nên làm gì tiếp theo',
            ],
        ],
    ];

    /** Bổ sung vào dàn ý các phần cốt lõi còn thiếu của kiểu bài đó. Không chấm được hoặc AI trả lời hỏng thì giữ nguyên dàn ý. */
    private function complete_outline(int $post_id, int $partner_id, string $outline): string
    {
        $plan = $this->outline_word_plan($outline);
        if (count($plan) < 3 || $this->is_product_article($post_id) || !$this->can_use_decision($partner_id)) {
            return $outline;
        }
        try {
            $topic = $this->research_topic($post_id);
            $gemini = new SOCGemini();
            $kinds = array_map(static fn(array $kind): string => $kind['name'], self::$coreParts) + ['khac' => 'Kiểu khác: tin tức, giới thiệu, danh sách, ý kiến, hoặc không rõ.'];
            $kind = $gemini->decide("Chủ đề bài viết: {$topic}", ['kieu' => ['type' => 'choice', 'instructions' => 'Người tìm chủ đề này cần kiểu bài nào nhất?', 'criteria' => $kinds]])['kieu']['probabilities'] ?? [];
            arsort($kind);
            $type = (string) array_key_first($kind);
            if (!isset(self::$coreParts[$type]) || (float) $kind[$type] < 0.6) {
                return $outline;
            }
            $parts = self::$coreParts[$type]['parts'];
            // Chỉ chấm phần các mục: phần thông tin chung ở đầu có nhắc tới cũng chưa chắc bài sẽ viết.
            $questions = [];
            foreach ($parts as $id => $part) {
                $questions[$id] = [
                    'type' => 'noul',
                    'instructions' => "Các mục của dàn ý có giao viết phần này không: \"{$part}\"?",
                    'criteria' => [
                        'true_description' => 'Có: một mục có ý cụ thể cho đúng phần này, người viết theo sẽ viết ra được.',
                        'false_description' => 'Không: không mục nào nói tới, chỉ nhắc lướt trong ý khác, hoặc chỉ nói một trường hợp phụ.',
                    ],
                ];
            }
            $scores = $gemini->decide("Chủ đề bài viết: {$topic}\nDàn ý:\n" . $this->outline_body($outline, $plan), $questions);
            $missing = array_filter($parts, static fn(string $id): bool => isset($scores[$id]['noul']) && (float) $scores[$id]['noul'] < 0.4, ARRAY_FILTER_USE_KEY);
            if (!$missing) {
                return $outline;
            }
            $list = implode("\n", array_map(static fn(string $id, string $part): string => "- {$id}: {$part}", array_keys($missing), $missing));
            $names = implode("\n", array_map(static fn(array $part): string => "- {$part['name']}", $plan));
            $strict = $type === 'thutuc'
                ? 'Mọi ý phải lấy từ dữ kiện. Dữ kiện không nói tới phần nào thì để "y" của phần đó rỗng, không đoán.'
                : 'Lấy ý từ dữ kiện trước. Dữ kiện không nói tới thì chỉ nêu điều ai làm việc này cũng biết là đúng, không kèm con số.';
            $prompt = <<<PROMPT
                Dàn ý bài "{$topic}" còn thiếu các phần sau:
                {$list}
                Các mục đang có:
                {$names}
                Với từng phần thiếu, viết ý để người viết bài dùng:
                - "phan": mã của phần.
                - "muc": tên mục đang có hợp nhất để thêm vào, chép đúng từng chữ. Không mục nào hợp thì để rỗng.
                - "tieu_de": khi "muc" rỗng, tiêu đề mục mới dưới 14 từ, nói thẳng nội dung. Hai phần gần nhau được dùng chung một tiêu đề.
                - "y": 2 đến 6 ý, mỗi ý một câu ngắn đủ để làm theo. Phần các bước thì mỗi ý là một bước, đúng thứ tự.
                {$strict}
                Chỉ trả về JSON hợp lệ: { "bo_sung": [ { "phan": "", "muc": "", "tieu_de": "", "y": [""] } ] }
                PROMPT;
            $this->set_progress($post_id, 1);
            $answer = $gemini->askLite([$this->facts_prompt($post_id), $prompt], 'Bạn là biên tập viên lập dàn ý, chỉ dùng thông tin được cung cấp.');
            $data = $this->handle_gemini_json((string) $answer);
            $items = is_array($data) ? array_values(array_filter((array) ($data['bo_sung'] ?? []), 'is_array')) : [];
            $items = $type === 'thutuc' ? $this->backed_points($post_id, $items) : $items;
            $done = $this->add_outline_parts($outline, $plan, $items, $missing);
            error_log("Dàn ý - {$post_id} - kiểu {$type}, thiếu " . count($missing) . ' phần: ' . implode(' | ', $missing) . ($done === $outline ? ' => chưa có thông tin để thêm.' : ' => đã thêm.'));

            return $done;
        } catch (Throwable $e) {
            error_log("complete_outline [{$post_id}]: " . $e->getMessage());

            return $outline;
        }
    }

    /** Bỏ các ý mà dữ kiện không nói hoặc nói cho việc khác, như lấy thời gian cấp làm thời gian giao. */
    private function backed_points(int $post_id, array $items): array
    {
        $questions = [];
        foreach ($items as $row => $item) {
            foreach ((array) ($item['y'] ?? []) as $index => $point) {
                if (is_string($point)) {
                    $questions["y{$row}_{$index}"] = [
                        'type' => 'noul',
                        'instructions' => "Ý: \"{$point}\"\nDữ kiện có nói đúng như vậy không?",
                        'criteria' => [
                            'true_description' => 'Có: mọi con số, nơi chốn, giấy tờ, thứ tự trong ý đều có trong dữ kiện và gắn với đúng việc đó. Câu nối thông thường như "chuẩn bị hồ sơ" thì chấp nhận.',
                            'false_description' => 'Không: lấy con số hoặc điều kiện của việc này gán cho việc khác, hoặc thêm điều dữ kiện không nói.',
                        ],
                    ];
                }
            }
        }
        $scores = $questions ? (new SOCGemini())->decide($this->facts_prompt($post_id), $questions) : [];
        $dropped = [];
        foreach ($items as $row => $item) {
            foreach ((array) ($item['y'] ?? []) as $index => $point) {
                // Ý có con số dễ gán nhầm việc nên lọc chặt; ý chỉ nêu việc phải làm thì chỉ bỏ khi sai rõ.
                if ((float) ($scores["y{$row}_{$index}"]['noul'] ?? 0) < (preg_match('/\d\s*(?:ngày|giờ|tháng|năm|đồng|đ|%)/iu', (string) (is_string($point) ? preg_replace('/^bước\s*\d+/iu', '', $point) : '')) ? 0.25 : 0.08)) {
                    unset($items[$row]['y'][$index]);
                    $dropped[] = is_string($point) ? $point : '';
                }
            }
        }
        if ($dropped) {
            error_log("Dàn ý - {$post_id} - bỏ " . count($dropped) . ' ý không khớp dữ kiện: ' . mb_substr(implode(' | ', $dropped), 0, 500));
        }

        return $items;
    }

    /** Dòng tiêu đề của từng mục trong dàn ý. @return array<string, int> */
    private function outline_heads(string $outline, array $plan): array
    {
        $heads = [];
        $plain = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/[*`#\s]+/u', ' ', wp_strip_all_tags($text))));
        $from = 0;
        $lines = preg_split('/\R/u', $outline) ?: [];
        foreach ($plan as $part) {
            for ($number = $from; $number < count($lines); $number++) {
                if (str_contains($plain($lines[$number]), $plain($part['name'])) && preg_match('/^\s*(?:#|\*\*|<h|\d+[.)]|[\-–•*]?\s*\**h2)|\(\s*h2/iu', $lines[$number])) {
                    $heads[$part['name']] = $number;
                    $from = $number + 1;
                    break;
                }
            }
        }

        return $heads;
    }

    private function outline_body(string $outline, array $plan): string
    {
        $heads = $this->outline_heads($outline, $plan);

        return mb_substr($heads ? implode("\n", array_slice(preg_split('/\R/u', $outline) ?: [], min($heads))) : $outline, 0, 14000);
    }

    /** Thêm ý vào mục có sẵn, hoặc thêm mục mới trước phần kết và hỏi đáp. Dàn ý sau khi thêm mà đọc không ra đủ mục thì bỏ. */
    private function add_outline_parts(string $outline, array $plan, array $items, array $missing): string
    {
        $heads = $this->outline_heads($outline, $plan);
        if (count($heads) < count($plan)) {
            return $outline;
        }
        $clean = static fn($text): string => is_string($text) ? trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags($text))) : '';
        $added = [];
        $new = [];
        foreach ($items as $item) {
            $id = is_array($item) ? $clean($item['phan'] ?? '') : '';
            $points = isset($missing[$id]) ? array_slice(array_filter(array_map($clean, (array) ($item['y'] ?? [])), static fn(string $point): bool => mb_strlen($point) >= 10), 0, 6) : [];
            // Danh sách chỉ còn một, hai bước thì người đọc tưởng thế là đủ: thà không ghi.
            if (!$points || ($id === 'cacbuoc' && count($points) < 3)) {
                continue;
            }
            $points = array_map(static fn(string $point): string => (string) preg_replace('/^bước\s*\d+\s*[:.\-–]\s*/iu', '', $point), $points);
            $label = ($id === 'cacbuoc' ? 'Trình bày bằng danh sách đánh số' : 'Phải viết') . ' (' . mb_strtolower(mb_substr($missing[$id], 0, 1)) . mb_substr($missing[$id], 1) . ')';
            $block = "*   **{$label}:**\n    *   " . implode("\n    *   ", $points);
            $title = $clean($item['tieu_de'] ?? '');
            if (isset($heads[$clean($item['muc'] ?? '')])) {
                $added[$heads[$clean($item['muc'])]][] = $block;
            } elseif ($title !== '' && mb_strlen($title) <= 120 && (isset($new[$title]) || count($new) < 2)) {
                $new[$title][] = $block;
            }
            unset($missing[$id]);
        }
        if (!$added && !$new) {
            return $outline;
        }
        // Mục mới đứng sau mục đầu tiên nhận phần bổ sung, hoặc sau mục nói về giấy tờ, chuẩn bị; không thì trước phần từ chối, lưu ý, kết, hỏi đáp.
        $names = array_keys($heads);
        $end = count($names);
        foreach ($names as $index => $name) {
            if ($index > 0 && preg_match('/kết luận|chốt|tóm lại|câu hỏi|giải đáp|lưu ý|từ chối|sai lầm|lỗi/iu', $name)) {
                $end = $index;
                break;
            }
        }
        foreach ($names as $index => $name) {
            if ($index < $end && preg_match('/hồ sơ|giấy tờ|chuẩn bị|dụng cụ|nguyên liệu/iu', $name)) {
                $end = $index + 1;
                break;
            }
        }
        $lines = preg_split('/\R/u', $outline) ?: [];
        $words = (int) (round(array_sum(array_column($plan, 'words')) / count($plan) / 10) * 10);
        $sections = '';
        foreach ($new as $title => $blocks) {
            $sections .= "## H2: {$title}\n**Số từ dự kiến: {$words} từ**\n" . implode("\n", $blocks) . "\n\n";
        }
        $out = [];
        foreach ($lines as $number => $line) {
            if ($sections !== '' && $end < count($names) && $number === $heads[$names[$end]]) {
                $out[] = $sections;
            }
            $out[] = $line;
            if (isset($added[$number])) {
                $out[] = implode("\n", $added[$number]);
            }
        }
        $done = implode("\n", $out) . ($sections !== '' && $end >= count($names) ? "\n\n{$sections}" : '');

        return count($this->outline_word_plan($done)) === count($plan) + count($new) ? $done : $outline;
    }

    /**
     * Các mốc nối tiếp (dưới A, từ A đến B, từ B trở lên) phải đủ bộ: bài nêu vài mốc mà bỏ sót mốc đã có trong dữ kiện thì chèn câu đó cạnh mốc liền kề.
     * Dữ kiện cũng không đủ thì bỏ con số trong "ba mốc" để bài không hứa nhiều hơn phần nó nêu.
     */
    private function complete_level_sets(int $post_id, string $content): string
    {
        $levels = [];
        foreach ($this->article_facts($post_id) ?? [] as $item) {
            $range = self::level_ranges($item['fact']);
            if (count($range) === 1 && !self::fee_amounts($item)) {
                $levels[] = ['range' => $range[0], 'fact' => (string) preg_replace('/^[^:.]{2,60}:\s+(?=\p{Lu})/u', '', $item['fact'])];
            }
        }
        $sections = $this->article_sections($content);
        $blocks = static function (string $html): array {
            preg_match_all('~<(p|li|tr)\b[^>]*>(?:(?!</?(?:p|li|ul|ol|table|tr)\b).)*</\1>~isu', $html, $found, PREG_SET_ORDER);

            return $found;
        };
        $seen = static fn(array $list): array => array_merge([], ...array_map(static fn(array $block): array => self::level_ranges(html_entity_decode(wp_strip_all_tags(str_replace('<', ' <', $block[0])), ENT_QUOTES, 'UTF-8'), true), $list));
        $added = [];
        foreach ($levels as $level) {
            $mates = array_filter($levels, static fn(array $other): bool => self::levels_touch($level['range'], $other['range']) && self::same_level_subject($level['fact'], $other['fact']));
            if (!$mates || in_array($level['range'], $seen($blocks(implode('', array_slice($sections, 1)))), false)) {
                continue;
            }
            // Chỗ tốt nhất là nơi đã kể nhiều mốc cùng bộ nhất.
            $best = null;
            foreach (array_slice($sections, 1, null, true) as $index => $section) {
                foreach ($blocks($section) as $block) {
                    $text = html_entity_decode(wp_strip_all_tags(str_replace('<', ' <', $block[0])), ENT_QUOTES, 'UTF-8');
                    foreach (self::level_ranges($text, true) as $range) {
                        $mate = array_filter($mates, static fn(array $other): bool => $other['range'] == $range);
                        $rank = count($seen($blocks($section)));
                        if ($mate && !preg_match('/[?:]\s*$/u', $text) && count(array_intersect(self::fact_words($text . ' ' . wp_strip_all_tags($section)), self::fact_words($level['fact']))) >= 4 && ($best === null || $rank > $best[0])) {
                            $best = [$rank, $index, $block, $range];
                        }
                    }
                }
            }
            if (!$best) {
                continue;
            }
            [, $index, $block, $range] = $best;
            $at = (int) strpos($sections[$index], $block[0]);
            $tag = strtolower($block[1]);
            $sentence = esc_html(rtrim($level['fact'], ' .')) . '.';
            if ($tag === 'li') {
                $at += $range[1] >= $level['range'][2] - 0.01 ? 0 : strlen($block[0]);
                $new = "<li>{$sentence}</li>";
            } else {
                // Bảng có bao nhiêu cột cũng được: câu thiếu đặt ngay dưới bảng.
                $end = $tag === 'tr' ? stripos($sections[$index], '</table>', $at) : false;
                $at = $end === false ? $at + strlen($block[0]) : $end + 8;
                $at += $tag === 'tr' && preg_match('~\G\s*</(?:div|figure)>~i', $sections[$index], $close, 0, $at) ? strlen($close[0]) : 0;
                $new = "\n<p>{$sentence}</p>";
            }
            $sections[$index] = substr_replace($sections[$index], $new, $at, 0);
            $added[] = $level['fact'];
        }
        if ($added) {
            error_log("Mốc theo bậc - {$post_id} - thêm " . count($added) . ' mốc bài bỏ sót: ' . mb_substr(implode(' | ', $added), 0, 500));
        }
        $counts = ['hai' => 2, 'ba' => 3, 'bốn' => 4, 'năm' => 5, 'sáu' => 6];
        foreach ($sections as $index => $section) {
            $have = count(array_unique($seen($blocks($index ? $section : implode('', $sections))), SORT_REGULAR));
            if ($have > 0) {
                $sections[$index] = (string) preg_replace_callback('/(?<![\p{L}\d.,\/])(hai|ba|bốn|năm|sáu|0?[2-6])(?= (?:mốc|khung|ngưỡng)(?!\p{L}))/iu', static fn(array $found): string => ($counts[mb_strtolower($found[1])] ?? (int) $found[1]) > $have ? (preg_match('/^\p{Lu}/u', $found[1]) ? 'Các' : 'các') : $found[1], $section);
            }
        }

        return implode('', $sections);
    }
    /** Mục kể từ hai mốc trở lên mà mọi dữ kiện về các mốc đó chỉ nói cho một loại, trong khi cả mục không nhắc loại đó: thêm một câu nói rõ. */
    private function add_level_scope(int $post_id, string $content): string
    {
        $topic = self::fact_words($this->research_topic($post_id));
        $groups = [];
        foreach ($this->article_facts($post_id) ?? [] as $item) {
            $range = self::level_ranges($item['fact']);
            if (count($range) !== 1 || self::fee_amounts($item)) {
                continue;
            }
            $kind = preg_match('/\((?:chỉ áp dụng|nguồn nêu mức này) cho ([^()]{2,60})\)/u', $item['fact'], $named) ? $named[1] : trim((string) ($item['kind'] ?? ''));
            // Tên chỉ tả tình trạng ("bằng hết hạn") thì bài đã nói ở chính các mốc.
            $groups[implode('|', $range[0])][] = mb_stripos($item['fact'], $kind) !== false && array_diff(self::fact_words($kind), $topic) && !preg_match('/hết hạn|quá hạn|trường hợp|quy định|thủ tục/iu', $kind) ? $kind : '';
        }
        $count = [];
        foreach ($groups as $names) {
            // Một câu viết trống lẻ loi không phủ định được hai trang cùng nói rõ, nhưng hai loại khác nhau thì mốc là mức chung.
            $names = array_values(array_unique(array_filter($names)));
            if (count($names) === 1) {
                $count[$names[0]] = ($count[$names[0]] ?? 0) + 1;
            }
        }
        $sections = $this->article_sections($content);
        foreach ($count as $kind => $levels) {
            $extra = array_diff(self::fact_words((string) $kind), $topic);
            if ($levels < 2 || !$extra) {
                continue;
            }
            foreach (array_slice($sections, 1, null, true) as $index => $section) {
                $text = html_entity_decode(wp_strip_all_tags(str_replace('<', ' <', $section)), ENT_QUOTES, 'UTF-8');
                preg_match_all('~<(?:p|li|tr)\b[^>]*>(?:(?!</?(?:p|li|ul|ol|table|tr)\b).)*</(?:p|li|tr)>~isu', $section, $blocks);
                $seen = [];
                foreach ($blocks[0] as $block) {
                    foreach (self::level_ranges(html_entity_decode(wp_strip_all_tags(str_replace('<', ' <', $block)), ENT_QUOTES, 'UTF-8'), true) as $range) {
                        $seen[implode('|', $range)] = true;
                    }
                }
                $mine = array_filter(array_keys(array_intersect_key($seen, $groups)), static fn(string $key): bool => in_array($kind, $groups[$key], true));
                if (count($mine) < 2 || !array_diff($extra, self::fact_words($text))) {
                    continue;
                }
                $note = '<p>Các mốc trên áp dụng cho ' . esc_html((string) $kind) . '.</p>';
                $end = max((int) strripos($section, '</table>'), (int) strripos($section, '</ul>'), (int) strripos($section, '</ol>'));
                $table = strripos($section, '</table>');
                $at = $table !== false ? $table + 8 : ($end ? $end + 5 : strlen($section));
                $at += preg_match('~\G\s*</(?:div|figure)>~i', $section, $close, 0, $at) ? strlen($close[0]) : 0;
                $sections[$index] = substr_replace($section, "\n{$note}", $at, 0);
                error_log("Mốc theo bậc - {$post_id} - ghi rõ loại được áp dụng: {$kind}");
            }
        }

        return implode('', $sections);
    }

    /** Bài nói được miễn, giảm mà quên ngày hết hạn đã có trong dữ kiện: thêm một câu vào đúng đoạn đó. */
    private function add_exemption_end(int $post_id, string $content): string
    {
        $ends = array_count_values(array_filter(array_map(self::exemption_until(...), $this->article_facts($post_id) ?? [])));
        arsort($ends);
        $end = (string) array_key_first($ends);
        if ($end === '' || !preg_match('~(?:(\d+)/)?(\d+)/(20\d{2})$~', $end, $day)) {
            return $content;
        }
        $sections = $this->article_sections($content);
        $month = (int) $day[2];
        // Chỉ xét thân bài; mở bài được đối chiếu với thân bài ở bước sau.
        if (preg_match("~(?<!\d)0?{$month}\s*[/.-]\s*{$day[3]}(?!\d)~u", wp_strip_all_tags(implode('', array_slice($sections, 1))))) {
            return $content;
        }
        // Đoạn nói điều kiện để được miễn là chỗ đúng nhất; không có mới dùng đoạn chỉ nhắc tới.
        $best = null;
        foreach ($sections as $index => $section) {
            if ($index === 0) {
                continue;
            }
            preg_match_all('~<(p|li)\b[^>]*>(?:(?!</?(?:p|li|ul|ol|table)\b).)*</\1>~isu', $section, $blocks, PREG_SET_ORDER);
            foreach ($blocks as $block) {
                $text = trim(wp_strip_all_tags($block[0]));
                if (preg_match('/[:?]$/u', $text) || !preg_match('/(?<!\p{L})(?:được )?(miễn|giảm)(?!\p{L})[^.]{0,40}?(lệ phí|học phí|viện phí|phí|thuế|cước)(?!\p{L})/iu', $text, $word)) {
                    continue;
                }
                $rank = preg_match('/(?:để|muốn) (?:được )?(?:miễn|giảm|hưởng)|(?:miễn|giảm)[^.]*(?:nếu|khi|với điều kiện)|điều kiện[^.]*(?:miễn|giảm)/iu', $text) && !preg_match('/trừ (?:khi|trường hợp)[^.]*(?:miễn|giảm)/iu', $text) ? 2 : 1;
                if ($best === null || $rank > $best[0]) {
                    $best = [$rank, $index, $block, mb_strtolower("{$word[1]} {$word[2]}")];
                }
            }
        }
        if ($best) {
            [, $index, $block, $name] = $best;
            $closed = preg_match('/[.!]$/u', trim(wp_strip_all_tags($block[0]))) === 1;
            $new = (string) preg_replace('~\s*</' . $block[1] . '>$~i', ($closed ? '' : '.') . " Việc {$name} chỉ áp dụng đến hết " . (str_starts_with($end, 'tháng') ? '' : 'ngày ') . "{$end}.</{$block[1]}>", $block[0]);
            $sections[$index] = substr_replace($sections[$index], $new, (int) strpos($sections[$index], $block[0]), strlen($block[0]));
            error_log("Miễn, giảm - {$post_id} - thêm ngày hết hạn {$end}.");

            return implode('', $sections);
        }
        return $content;
    }

    /**
     * Mở bài và tóm tắt là phần được đọc nhiều nhất, lại viết trước khi các bước sau sửa thân bài: đoạn nào lệch thì viết lại theo thân bài.
     * Bản viết lại vẫn lệch thì bỏ nếu là một ý trong danh sách, còn đoạn văn thì để nguyên.
     */
    private function align_opening(int $post_id, int $partner_id, string $content): string
    {
        $sections = $this->article_sections($content);
        if (count($sections) < 3 || $this->is_product_article($post_id) || !$this->can_use_decision($partner_id)) {
            return $content;
        }
        try {
            $body = $this->plain_length_text((string) preg_replace('~<h2\b[^>]*>[^<]*nguồn tham khảo.*$~isu', '', implode('', array_slice($sections, 1))));
            $blocks = [];
            preg_match_all('~<(p|li)\b[^>]*>(?:(?!</?(?:p|li|ul|ol)\b).)*</\1>~isu', $sections[0], $found, PREG_SET_ORDER);
            foreach ($found as $block) {
                $text = trim(wp_strip_all_tags($block[0]));
                if ($this->count_length($text, 'word') >= 5 && !str_ends_with($text, ':') && substr_count($sections[0], $block[0]) === 1) {
                    $blocks[] = ['html' => $block[0], 'tag' => $block[1], 'text' => $text];
                }
            }
            $ask = static fn(string $text): array => [
                'type' => 'choice',
                'instructions' => "Câu ở phần tóm tắt: \"{$text}\"\nSo với tài liệu (thân bài) thì câu này thế nào?",
                'criteria' => [
                    'khop' => 'Khớp: thân bài nói như vậy, hoặc câu này nói gọn hơn nhưng không làm người đọc hiểu khác đi.',
                    'trai' => 'Trái: nhóm, loại, mức, mốc, số hoặc điều kiện trong câu khác với thân bài.',
                    'thieu' => 'Thiếu: câu hứa một quyền lợi hoặc một mức mà bỏ mất điều kiện bắt buộc hoặc ngày hết hạn thân bài có nêu, người đọc dễ tưởng ai cũng được hoặc được mãi.',
                    'ngoai' => 'Ngoài: câu khẳng định một mức, một điều kiện mà thân bài không hề nói.',
                ],
            ];
            $gemini = new SOCGemini();
            $input = "Tài liệu (thân bài):\n{$body}";
            $off = static fn(array $answer): bool => isset($answer['probabilities']['khop']) && (float) $answer['probabilities']['khop'] < 0.4;
            $check = static fn(array $items): array => $items ? $gemini->decide($input, array_combine(array_map(static fn(int $index): string => "m{$index}", array_keys($items)), array_map($ask, $items))) : [];
            $scores = $check(array_column($blocks, 'text'));
            // Mã loại, mã hạng ("B2", "16GB") mà thân bài không hề có thì chắc chắn lệch, không cần chờ AI chấm.
            $strange = static function (string $text) use ($body): bool {
                preg_match_all('/(?<![\p{L}\d])(?:\p{Lu}{1,3}\d{1,3}|\d{1,4}\p{Lu}{1,3})(?![\p{L}\d])/u', $text, $codes);

                return (bool) array_filter($codes[0], static fn(string $code): bool => !preg_match('/(?<![\p{L}\d])' . $code . '(?![\p{L}\d])/u', $body));
            };
            foreach ($blocks as $index => $block) {
                if ($strange($block['text'])) {
                    $scores["m{$index}"] = ['probabilities' => ['khop' => 0.0, 'trai' => 1.0, 'thieu' => 0.0, 'ngoai' => 0.0]];
                }
            }
            $bad = array_filter($blocks, static fn(int $index): bool => $off($scores["m{$index}"] ?? []), ARRAY_FILTER_USE_KEY);
            if (!$bad) {
                return $content;
            }
            $why = ['trai' => 'trái với thân bài', 'thieu' => 'thiếu điều kiện hoặc ngày hết hạn', 'ngoai' => 'thân bài không nói'];
            $list = [];
            foreach ($bad as $index => $block) {
                $points = array_intersect_key($scores["m{$index}"]['probabilities'] ?? [], $why);
                arsort($points);
                $list[$index] = "[m{$index}] (" . ($why[(string) array_key_first($points)] ?? 'lệch') . ") {$block['text']}";
            }
            // Ngày hết hạn của đợt miễn, giảm mà đứng trong câu không nói tới miễn, giảm là bị gán nhầm cho mức thường.
            $ends = array_filter(array_unique(array_map(self::exemption_until(...), $this->article_facts($post_id) ?? [])));
            $misplaced = static function (string $text) use ($ends): bool {
                foreach (preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', $text) ?: [] as $line) {
                    foreach ($ends as $end) {
                        if (str_contains($line, $end) && !preg_match('/miễn|giảm|ưu đãi/iu', $line)) {
                            return true;
                        }
                    }
                }

                return false;
            };
            $new = [];
            // Câu viết lại chưa đạt thì thử thêm một lượt.
            for ($try = 0; $try < 2 && $list; $try++) {
                $lines = implode("\n", $list);
                $prompt = <<<PROMPT
                    Các câu tóm tắt sau lệch với thân bài ở trên:
                    {$lines}
                    Viết lại từng câu cho khớp thân bài:
                    - Chỉ dùng thông tin, con số, tên nhóm, tên loại có trong thân bài, giữ đúng cách gọi ở đó.
                    - Sửa đúng chỗ lệch, giữ các ý còn lại, giọng văn và độ dài gần như cũ. Câu nói tới miễn, giảm thì ghi điều kiện chính và ngày hết hạn nếu thân bài có. Ngày hết hạn là của đợt miễn, giảm, không phải của mức phí thường.
                    Chỉ trả về JSON hợp lệ: { "cau": [ { "ma": "m0", "moi": "" } ] }
                    PROMPT;
                $this->set_progress($post_id, 1);
                $data = $this->handle_gemini_json($gemini->askLite([$input, $prompt], 'Bạn là biên tập viên tiếng Việt, chỉ dùng thông tin được cung cấp.'));
                $drafts = [];
                foreach (is_array($data) ? (array) ($data['cau'] ?? []) : [] as $row) {
                    $index = is_array($row) && is_string($row['ma'] ?? null) ? (int) substr(trim($row['ma'], '[] '), 1) : -1;
                    $text = is_array($row) && is_string($row['moi'] ?? null) ? trim(wp_strip_all_tags($row['moi'])) : '';
                    if (isset($list[$index]) && mb_strlen($text) >= 15 && mb_strlen($text) <= mb_strlen($bad[$index]['text']) * 1.6 + 80 && !$this->adds_new_number($text, $body) && !$misplaced($text) && !$strange($text) && !self::has_editor_note($text)) {
                        $drafts[$index] = $text;
                    }
                }
                foreach ($check($drafts) as $id => $answer) {
                    $index = (int) substr((string) $id, 1);
                    // Tóm tắt nói gọn là bình thường: chỉ câu vốn bị chê thiếu mới phải hết thiếu, câu khác chỉ cần không trái.
                    $points = (array) ($answer['probabilities'] ?? []);
                    $short = str_contains($list[$index], $why['thieu']) ? 0.0 : (float) ($points['thieu'] ?? 0);
                    if ((float) ($points['khop'] ?? 0) + $short >= 0.6) {
                        $new[$index] = $drafts[$index];
                        unset($list[$index]);
                    }
                }
            }
            $opening = $sections[0];
            $log = [];
            $items = preg_match_all('~<li\b~i', $opening);
            foreach ($bad as $index => $block) {
                if (isset($new[$index])) {
                    // Giữ nhãn in đậm đầu ý: "<strong>Lệ phí:</strong> ...".
                    $label = preg_match('~^<li\b[^>]*>\s*(<(strong|b)\b[^>]*>([^<]{2,40}:)</\2>)~iu', $block['html'], $bold) ? $bold : [];
                    $text = $label ? trim((string) preg_replace('/^' . preg_quote(trim($label[3]), '/') . '\s*/iu', '', $new[$index])) : $new[$index];
                    $open = (string) preg_replace('~^(<(?:p|li)\b[^>]*>).*$~isu', '$1', $block['html']);
                    $opening = str_replace($block['html'], $open . ($label ? $label[1] . ' ' : '') . esc_html($text) . "</{$block['tag']}>", $opening);
                    $log[] = "{$block['text']} => {$new[$index]}";
                } elseif ($block['tag'] === 'li' && $items > 3 && (float) ($scores["m{$index}"]['probabilities']['trai'] ?? 0) >= 0.6) {
                    $opening = str_replace($block['html'], '', $opening);
                    $items--;
                    $log[] = "bỏ: {$block['text']}";
                }
            }
            error_log("Mở bài - {$post_id} - " . count($bad) . '/' . count($blocks) . ' câu lệch thân bài, sửa ' . count($log) . ': ' . mb_substr(implode(' | ', $log ?: array_column($bad, 'text')), 0, 1200));

            return $opening . implode('', array_slice($sections, 1));
        } catch (Throwable $e) {
            error_log("align_opening [{$post_id}]: " . $e->getMessage());

            return $content;
        }
    }

    /** Lượt cuối của bài: cắt cho vừa độ dài, xem tiêu đề nào chưa được trả lời, rồi mới chỉnh mở bài theo thân bài đã xong. */
    private function finish_article_text(int $post_id, int $partner_id): void
    {
        $before = (string) get_post_field('post_content', $post_id, 'raw');
        $content = $this->add_level_scope($post_id, $this->add_exemption_end($post_id, $this->answer_headings($post_id, $partner_id, $this->trim_long_article($post_id, $before, 1.0))));
        $content = $this->align_opening($post_id, $partner_id, $this->complete_level_sets($post_id, $content));
        if ($content !== $before && trim($content) !== '') {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $content]));
        }
    }

    /**
     * Bài dài quá mức tối đa: chấm từng đoạn rồi xoá đoạn thừa nhất tới khi vừa. Chỉ xoá, không nhờ AI viết lại.
     * Mở bài, câu ngay dưới tiêu đề, bảng, danh sách đánh số và phần hỏi đáp không bị xoá.
     */
    private function trim_long_article(int $post_id, string $content, float $slack): string
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $range = $this->article_word_range($this->get_length_limits($post_id)['article'] ?? []);
        $words = $this->count_length($content, 'word');
        if (!$range || $words <= $range[1] * $slack || $this->is_product_article($post_id) || !$this->can_use_decision($partner_id)) {
            return $content;
        }
        try {
            $blocks = [];
            foreach (array_slice($this->article_sections($content), 1) as $section) {
                if (preg_match('~^<h2\b[^>]*>[^<]*(?:câu hỏi thường gặp|giải đáp|kết luận|tóm tắt)~iu', $section)) {
                    continue;
                }
                $open = (string) preg_replace('~<(table|ol)\b.*?</\1>~is', '', $section);
                preg_match_all('~(</h[1-6]>\s*)?<(p|li)\b[^>]*>(?:(?!</?(?:p|li|ul|ol)\b).)*</\2>~isu', $open, $found, PREG_SET_ORDER);
                foreach ($found as $block) {
                    $text = trim(wp_strip_all_tags($block[0]));
                    if ($block[1] === '' && !str_ends_with($text, ':') && $this->count_length($text, 'word') >= 12 && substr_count($content, $block[0]) === 1) {
                        $blocks[] = $block[0];
                    }
                }
            }
            $questions = [];
            foreach (array_slice($blocks, 0, 50) as $index => $block) {
                $questions["d{$index}"] = [
                    'type' => 'noul',
                    'instructions' => 'Đoạn: "' . trim(wp_strip_all_tags($block)) . "\"\nXoá đoạn này đi thì người đọc có mất thông tin cần để làm việc hoặc quyết định không?",
                    'criteria' => [
                        'true_description' => 'Không mất: đoạn nhắc lại điều chỗ khác trong bài đã nói, khen lợi ích chung chung, kể số liệu hoặc ví dụ của riêng một nơi, một người.',
                        'false_description' => 'Mất: đoạn có điều kiện, mức, mốc, bước làm, cảnh báo, ngoại lệ hoặc lý do mà chỗ khác trong bài không có.',
                    ],
                ];
            }
            $this->set_progress($post_id, 1);
            $scores = $questions ? array_map(static fn(array $answer): float => (float) ($answer['noul'] ?? 0), (new SOCGemini())->decide('Bài viết: ' . $this->plain_length_text($content), $questions)) : [];
            arsort($scores);
            $cut = [];
            $done = $content;
            foreach ($scores as $id => $score) {
                if ($score < 0.6 || $this->count_length($done, 'word') <= $range[1]) {
                    break;
                }
                $block = $blocks[(int) substr((string) $id, 1)] ?? '';
                $next = $block === '' ? $done : (string) preg_replace('~<(ul)\b[^>]*>\s*</\1>~i', '', str_replace($block, '', $done));
                if ($next !== $done && $this->count_length($next, 'word') >= $range[0]) {
                    $done = $next;
                    $cut[] = mb_substr(trim(wp_strip_all_tags($block)), 0, 90);
                }
            }
            error_log("Độ dài - {$post_id} - {$words} từ, tối đa {$range[1]}: xoá " . count($cut) . '/' . count($blocks) . ' đoạn, còn ' . $this->count_length($done, 'word') . ' từ' . ($cut ? ': ' . implode(' | ', $cut) : '.'));

            return $done;
        } catch (Throwable $e) {
            error_log("trim_long_article [{$post_id}]: " . $e->getMessage());

            return $content;
        }
    }

    /** Tiêu đề hỏi mà phần dưới không trả lời: dữ kiện có thì thêm câu trả lời lên đầu mục, không có thì đổi tiêu đề theo đúng nội dung. */
    private function answer_headings(int $post_id, int $partner_id, string $content): string
    {
        if ($this->is_product_article($post_id) || !$this->can_use_decision($partner_id)) {
            return $content;
        }
        try {
            $asks = '/\?|(?<!\p{L})(?:bao nhiêu|bao lâu|khi nào|ở đâu|thế nào|ra sao|là gì|gồm những gì|vì sao|tại sao|có (?:thể|cần|nên|được|phải|bị)(?!\p{L}).*(?<!\p{L})không)(?!\p{L})/iu';
            preg_match_all('~<h([23])\b[^>]*>(.*?)</h\1>~isu', $content, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $items = [];
            foreach ($found as $index => $head) {
                $title = trim(wp_strip_all_tags($head[2][0]));
                if (!preg_match($asks, $title) || preg_match('/câu hỏi thường gặp|giải đáp/iu', $title)) {
                    continue;
                }
                $from = $head[0][1] + strlen($head[0][0]);
                $to = strlen($content);
                foreach (array_slice($found, $index + 1) as $next) {
                    if ((int) $next[1][0] <= (int) $head[1][0]) {
                        $to = $next[0][1];
                        break;
                    }
                }
                $body = $this->plain_length_text(substr($content, $from, $to - $from));
                if ($body !== '' && substr_count($content, $head[0][0]) === 1) {
                    $items[] = ['tag' => $head[0][0], 'inner' => $head[2][0], 'title' => $title, 'body' => mb_substr($body, 0, 2500)];
                }
            }
            if (!$items) {
                return $content;
            }
            $ask = static fn(string $title, string $body): array => [
                'type' => 'noul',
                'instructions' => "Tiêu đề: \"{$title}\"\nPhần viết bên dưới: \"{$body}\"\nPhần viết có trả lời điều tiêu đề hỏi không? Tiêu đề hỏi hai việc thì phải trả lời cả hai.",
                'criteria' => [
                    'true_description' => 'Có: đọc xong biết câu trả lời cho mọi việc tiêu đề hỏi.',
                    'false_description' => 'Không: phần viết nói sang việc khác, hoặc bỏ qua một việc mà tiêu đề hỏi.',
                ],
            ];
            $gemini = new SOCGemini();
            $input = 'Biên tập viên soát tiêu đề của bài: ' . $this->research_topic($post_id);
            $scores = $gemini->decide($input, array_combine(array_map(static fn(int $index): string => "t{$index}", array_keys($items)), array_map(static fn(array $item): array => $ask($item['title'], $item['body']), $items)));
            $bad = array_filter($items, static fn(int $index): bool => isset($scores["t{$index}"]['noul']) && (float) $scores["t{$index}"]['noul'] < 0.4, ARRAY_FILTER_USE_KEY);
            // Chấm lại một lần cho chắc: đổi nhầm tiêu đề đang đúng thì hại hơn để nguyên.
            $again = $bad ? $gemini->decide($input, array_combine(array_map(static fn(int $index): string => "t{$index}", array_keys($bad)), array_map(static fn(array $item): array => $ask($item['title'], $item['body']), $bad))) : [];
            $bad = array_filter($bad, static fn(int $index): bool => (float) ($again["t{$index}"]['noul'] ?? 1) < 0.4, ARRAY_FILTER_USE_KEY);
            if (!$bad) {
                return $content;
            }
            $list = implode("\n\n", array_map(static fn(int $index, array $item): string => "[t{$index}] Tiêu đề: {$item['title']}\nPhần viết: {$item['body']}", array_keys($bad), $bad));
            $prompt = <<<PROMPT
                Các tiêu đề sau hỏi điều mà phần viết bên dưới chưa trả lời đủ:
                {$list}
                Với từng tiêu đề:
                - "cau": dữ kiện ở trên trả lời THẲNG được điều còn thiếu thì viết 1 hoặc 2 câu trả lời, đứng được ở đầu mục. Dữ kiện không nói rõ mà chỗ khác của bài có nói thì viết theo câu đó của bài. Cả hai đều không nói thì để rỗng, không suy ra. Không trả lời lửng ("còn tùy", "chưa cần lo") mà không nói tùy vào gì.
                - "trich": chép nguyên văn câu dữ kiện hoặc câu của bài đã dùng cho "cau"; không dùng thì để rỗng.
                - "tieu_de": tiêu đề mới dưới 14 từ, dạng câu kể, không phải câu hỏi: gọi tên đúng việc phần viết đang nói, bỏ hẳn điều phần viết không nhắc tới, giữ từ khóa của bài nếu tự nhiên.
                Chỉ trả về JSON hợp lệ: { "muc": [ { "ma": "t0", "cau": "", "trich": "", "tieu_de": "" } ] }
                PROMPT;
            $facts = $this->facts_prompt($post_id);
            $this->set_progress($post_id, 1);
            $data = $this->handle_gemini_json($gemini->askLite([$facts, "[CONTENT] => {$content}", $prompt], 'Bạn là biên tập viên tiếng Việt, chỉ dùng thông tin được cung cấp.'));
            $known = $facts . "\n" . wp_strip_all_tags(str_replace('<', ' <', $content));
            $flat = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/[\s*"“”]+/u', ' ', $text), ' .'));
            $clean = static fn($text): string => is_string($text) ? trim(wp_strip_all_tags($text)) : '';
            $tries = [];
            $questions = [];
            foreach (is_array($data) ? (array) ($data['muc'] ?? []) : [] as $row) {
                $index = is_array($row) ? (int) substr($clean($row['ma'] ?? ''), 1) : -1;
                if (!isset($bad[$index]) || isset($tries[$index])) {
                    continue;
                }
                [$line, $quote, $title] = [$clean($row['cau'] ?? ''), $clean($row['trich'] ?? ''), $clean($row['tieu_de'] ?? '')];
                if (mb_strlen($line) >= 20 && mb_strlen($line) <= 400 && mb_strlen($quote) >= 20 && str_contains($flat($known), $flat($quote)) && !$this->adds_new_number($line, $known)) {
                    $tries[$index]['line'] = $line;
                    $questions["c{$index}"] = $ask($bad[$index]['title'], $line . ' ' . $bad[$index]['body']);
                    $questions["d{$index}"] = [
                        'type' => 'noul',
                        'instructions' => "Dữ kiện: \"{$quote}\"\nCâu: \"{$line}\"\nMọi điều câu này khẳng định có nằm trong dữ kiện không?",
                        'criteria' => ['true_description' => 'Có, đúng nghĩa và đúng phạm vi.', 'false_description' => 'Không: thêm ý, đổi phạm vi hoặc suy ra điều dữ kiện không nói.'],
                    ];
                }
                if (mb_strlen($title) >= 10 && mb_strlen($title) <= 110 && !$this->adds_new_number($title, $content)) {
                    $tries[$index]['title'] = $title;
                    $questions["e{$index}"] = [
                        'type' => 'noul',
                        'instructions' => "Tiêu đề: \"{$title}\"\nPhần viết bên dưới: \"{$bad[$index]['body']}\"\nTiêu đề có gọi đúng tên nội dung phần viết không?",
                        'criteria' => ['true_description' => 'Có: mọi việc tiêu đề nhắc tới đều được phần viết nói tới.', 'false_description' => 'Không: tiêu đề nhắc một việc mà phần viết không nói.'],
                    ];
                }
            }
            $scores = $questions ? $gemini->decide($input, $questions) : [];
            $score = static fn(string $id): float => (float) ($scores[$id]['noul'] ?? 0);
            $log = [];
            foreach ($tries as $index => $try) {
                $tag = $bad[$index]['tag'];
                if (isset($try['line']) && $score("c{$index}") >= 0.6 && $score("d{$index}") >= 0.6) {
                    $content = str_replace($tag, $tag . "\n<p>" . esc_html($try['line']) . '</p>', $content);
                    $log[] = "{$bad[$index]['title']} => thêm: {$try['line']}";
                } elseif (isset($try['title']) && $score("e{$index}") >= 0.6) {
                    $content = str_replace($tag, str_replace($bad[$index]['inner'], esc_html($try['title']), $tag), $content);
                    $log[] = "{$bad[$index]['title']} => đổi: {$try['title']}";
                }
            }
            error_log("Tiêu đề hỏi - {$post_id} - " . count($bad) . '/' . count($items) . ' tiêu đề chưa được trả lời, xử lý ' . count($log) . ': ' . implode(' | ', $log ?: array_column($bad, 'title')));
        } catch (Throwable $e) {
            error_log("answer_headings [{$post_id}]: " . $e->getMessage());
        }

        return $content;
    }
    /** Danh sách "Ý bắt buộc" ghi ở đầu dàn ý, để bước kiểm tra biết bài còn thiếu ý nào. Prompt dàn ý không yêu cầu dòng này thì trả về rỗng. */
    private function required_points_prompt(int $post_id): string
    {
        $lines = preg_split('/\R/u', (string) get_post_meta($post_id, 'pg_crawl_handle_outline', true)) ?: [];
        $points = [];
        foreach ($lines as $index => $line) {
            if (!preg_match('/^(\s*)([-*+•]\s+|\d+[.)]\s+)?(?:#+\s*)?[*_]*Ý bắt buộc[*_]*\s*(?:\([^)]*\))?\s*:?\s*[*_]*\s*(.*)$/iu', $line, $m)) {
                continue;
            }
            $points = array_filter([trim($m[3])], 'strlen');
            foreach (array_slice($lines, $index + 1) as $next) {
                if (trim($next) === '') {
                    continue;
                }
                // Gạch đầu dòng cùng cấp với nhãn là mục khác của dàn ý, không phải ý con.
                if (!preg_match('/^(\s*)(?:[-*+•]|\d+[.)])\s+(.+)$/u', $next, $item) || ($m[2] !== '' && strlen($item[1]) <= strlen($m[1])) || ($m[2] === '' && $points && trim($m[3]) !== '')) {
                    break;
                }
                $points[] = trim($item[2]);
            }
            break;
        }

        return $points ? "Ý bắt buộc của bài:\n- " . mb_substr(implode("\n- ", $points), 0, 2000) : '';
    }

    /** Bài nêu mức, thời hạn do văn bản nhà nước quy định mà không gọi tên văn bản nào, trong khi dữ kiện có: nhờ bước sửa ghi tên vào. */
    private function law_names_prompt(int $post_id, string $content): string
    {
        $numbers = array_filter($this->single_numbers($content), static fn(string $number): bool => strlen((string) preg_replace('/\D/', '', $number)) >= 3);
        $lines = [];
        foreach ($this->article_facts($post_id) ?? [] as $item) {
            if (!preg_match('~(?:Thông tư|Nghị định|Nghị quyết|Luật|Quyết định)(?: liên tịch)?(?: số)? (\d+(?:\.\d+)?/20\d\d/[\p{Lu}\d-]+)~u', $item['fact'], $law) || str_contains($content, $law[1]) || isset($lines[$law[1]])) {
                continue;
            }
            // Dữ kiện phải nói về chính con số đang có trong bài, không tính số năm nằm trong tên văn bản.
            if (array_intersect($this->single_numbers(str_replace($law[0], '', $item['fact'])), $numbers)) {
                $lines[$law[1]] = "- {$law[0]}: {$item['fact']}";
            }
        }

        return $lines ? "[VĂN BẢN QUY ĐỊNH]\n" . implode("\n", array_slice($lines, 0, 3)) . "\n[HẾT VĂN BẢN QUY ĐỊNH]\nBài có mức hoặc thời hạn do văn bản trên quy định mà chưa gọi tên văn bản. Ở câu trong thân bài nêu đúng mức đó lần đầu, ghi thêm tên văn bản một cách tự nhiên (\"Theo ...\"). Mỗi văn bản một lần, không ghi ở mở bài, tóm tắt, tiêu đề hay hỏi đáp. Văn bản nói về việc khác hoặc mức cũ thì bỏ qua." : '';
    }

    /** Biên tập bằng danh sách chỗ sửa, phần còn lại của bài giữ nguyên từng ký tự. Trả về null khi AI chưa trả lời được, để bước này chờ chạy lại. */
    private function main_fix_edits(int $post_id, int $partner_id, string $content, string $prompt): ?string
    {
        // Chỉ trả về vài chỗ sửa nên giao cho AI làm việc phụ, nhanh hơn model viết bài. Lượt soát cuối (fix_review_findings) vẫn dùng model viết.
        $prompts = [
            ...array_filter([$this->facts_prompt($post_id), $this->required_points_prompt($post_id)]),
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
        ];
        $notes = array_filter([$this->law_names_prompt($post_id, $content), $this->unsourced_numbers_prompt($post_id, $content), $this->named_claims_prompt($post_id, $partner_id, $content), $this->weak_names_prompt($post_id, $content), $this->missing_conditions_prompt($post_id, $partner_id, $content), $this->overclaims_prompt($post_id, $partner_id, $content), $this->repeated_ideas_prompt($partner_id, $content), $this->repeated_numbers_prompt($content), $this->repeated_advice_prompt($content), $this->weak_claims_prompt($post_id, $content), $this->single_source_prompt($post_id, $content), $this->doubtful_claims_prompt($post_id, $partner_id, $content), $this->critique_prompt($post_id, $partner_id, $content)]);
        $data = null;
        // Đã dò ra lỗi mà AI trả về danh sách rỗng hoặc không đọc được thì hỏi thêm một lượt, không coi là bài hết lỗi.
        // Góp ý nhiều mà chỉ sửa vài chỗ cũng vậy: hỏi thêm một lượt cho phần còn lại.
        $wanted = (int) ceil((int) preg_match_all('/^\s*- ./mu', (string) end($notes)) / 3);
        for ($try = 0; $try < 2 && (!is_array($data['edits'] ?? null) || ($notes && count($data['edits']) < max(1, $wanted))); $try++) {
            $more = !empty($data['edits']) ? ["[ĐÃ SỬA]\n" . wp_json_encode($data['edits'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n[HẾT ĐÃ SỬA]\nCác chỗ trong [ĐÃ SỬA] đã xong, không trả lại. Xét nốt từng góp ý chưa xử lý, chỉ trả về chỗ sửa mới ở thẻ khác. Góp ý sai thì bỏ qua; không còn gì cần sửa thì trả về \"edits\" rỗng."] : [];
            $result = $this->call_gemini_v3($partner_id, [...$prompts, ...$notes, ...$more], true, null, '', false, $post_id, 'assist');
            if (!is_array($result) || !$this->is_valid_response_v3($result) || trim((string) ($result['text'] ?? '')) === '') {
                if ($try) {
                    break;
                }

                return null;
            }
            $answer = $this->handle_gemini_json($result['text']);
            if ($more) {
                $data['edits'] = [...$data['edits'], ...(is_array($answer['edits'] ?? null) ? $answer['edits'] : [])];
                break;
            }
            $data = is_array($answer) ? $answer : $data;
        }
        if (!is_array($data) || !is_array($data['edits'] ?? null)) {
            // Trả sai định dạng nhiều lần thì giữ bài đang có: bước soát sau vẫn kiểm tra lại cả bài.
            return $this->ai_output_rejected($post_id, 'main_fix', __('AI không biên tập được toàn bài, hãy tự kiểm tra lại.', 'spg')) ? $content : null;
        }

        // Danh sách hoặc bảng đổi thành đoạn văn thì khó đọc lướt hơn: bỏ chỗ sửa đó. Xoá hẳn thì được.
        $has_list = static fn(string $html): bool => preg_match('~<(?:li|td)\b~i', $html) === 1;
        $edits = array_filter($this->drop_new_number_edits($post_id, $data['edits'], $content), static fn($edit): bool => !is_array($edit) || !is_string($edit['before'] ?? null) || !is_string($edit['after'] ?? null)
            || trim($edit['after']) === '' || !$has_list($edit['before']) || $has_list($edit['after']));
        $edited = $this->apply_content_edits($post_id, $content, array_values($edits));
        if ($notes && $edited === $content) {
            error_log("Biên tập toàn bài - {$post_id} - AI trả " . count($data['edits']) . ' chỗ sửa, không áp dụng được chỗ nào; bước sửa theo checklist sẽ dò lại các lỗi này.');
        }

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
                $edited = $this->check_tables($post_id, $partner_id, $this->guard_edits($post_id, $partner_id, $current, $edited, 'biên tập'));
                // Bước sửa theo checklist chỉ được bỏ lượt dò thứ hai khi bước này đã sửa thật.
                update_post_meta($post_id, 'pg_main_edited', self::guard_changes($current, $edited) ? 1 : 0);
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
        - Câu đã đúng và đọc được thì để yên, không thay bằng từ đồng nghĩa. "after" là câu cho người đọc bài: không ghi lý do sửa, không ghi "sửa thành".
        - Không thêm, xoá hoặc chuyển chỗ khối "Tóm tắt nhanh" và tiêu đề phần câu hỏi thường gặp.
        - Chỉ điền meta_title hoặc meta_description khi chính nó mắc lỗi này hoặc không còn khớp với bài sau khi sửa.
        PROMPT;
    }

    /**
     * Sửa riêng từng mục có lỗi bằng AI làm việc phụ, mọi mục cùng lúc: lỗi chữ nằm gọn trong một mục nên không cần model viết bài.
     * Mục nào AI không sửa được thì lỗi của mục đó vẫn nằm trong $found, để lượt đọc cả bài sửa.
     *
     * @param array<int, array{0: string, 1: int|null}> $tasks
     * @param array<string, string> $found Lỗi theo mã phần; phần đã sửa xong thành chuỗi rỗng.
     */
    private function fix_sections_together(int $post_id, int $partner_id, string $content, array $tasks, array &$found): string
    {
        $hash = md5($content . wp_json_encode($found));
        $saved = get_post_meta($post_id, 'pg_sections_fixed', true);
        if (is_array($saved) && ($saved['hash'] ?? '') === $hash) {
            $found = (array) $saved['found'];
            return (string) $saved['content'];
        }
        $sections = $this->article_sections($content);
        $facts = $this->article_facts($post_id) ?? [];
        $jobs = [];
        $keys = [];
        foreach ($tasks as [$criterion, $index]) {
            $task = md5($criterion) . ':' . (int) $index;
            if ($index !== null && isset($sections[$index]) && trim($found[$task] ?? '') !== '') {
                $keys[$index][$task] = "## {$criterion}\n{$found[$task]}";
            }
        }
        foreach ($keys as $index => $errors) {
            // Chỉ gửi dữ kiện có chung con số với mục này: đủ để không sửa sai số mà không phải gửi cả danh sách.
            $numbers = $this->single_numbers($sections[$index]);
            $about = array_slice(array_filter($facts, fn(array $item): bool => (bool) array_intersect($this->single_numbers($item['fact']), $numbers)), 0, 15);
            $jobs["m{$index}"] = array_values(array_filter([
                $about ? "[DỮ KIỆN ĐÃ TRA NGUỒN]\n- " . implode("\n- ", array_column($about, 'fact')) : '',
                "[CONTENT] => {$sections[$index]}",
                '[LỖI TÌM ĐƯỢC] => ' . mb_substr(implode("\n\n", $errors), 0, 8000),
                $this->review_fix_prompt('Các tiêu chí ghi sau dấu ## trong [LỖI TÌM ĐƯỢC].')
                    . "\n- [CONTENT] chỉ là một mục của bài. Lỗi có thể bị báo nhầm: đọc lại câu trong mục, câu đã đúng thì bỏ qua. Không đổi con số, điều kiện hay lời khuyên, vì các mục khác cũng nhắc tới."
                    . "\n- Tiêu đề h2, h3 chỉ sửa chính tả hoặc từ sai, không đặt lại tên khác."
                    . "\n- Giữ nguyên cụm từ khóa chính \"" . $this->focus_keyword($post_id) . '".',
            ]));
        }
        if (!$jobs) {
            return $content;
        }

        try {
            $answers = (new SOCGemini())->askAssistTogether($partner_id, $jobs, 'Bạn là biên tập viên tiếng Việt khó tính, chỉ kết luận dựa trên bằng chứng có trong bài.', function () use ($post_id): void {
                $this->set_progress($post_id, 1);
            });
        } catch (Throwable $e) {
            error_log("fix_sections_together [{$post_id}]: " . $e->getMessage());

            return $content;
        }
        $done = 0;
        $edited = $content;
        foreach ($keys as $index => $errors) {
            $data = isset($answers["m{$index}"]) ? $this->handle_gemini_json($answers["m{$index}"]) : null;
            if (!is_array($data) || !is_array($data['edits'] ?? null)) {
                continue;
            }
            $edits = array_filter(
                $this->drop_new_number_edits($post_id, $data['edits'], $sections[$index]),
                fn($edit): bool => is_array($edit) && is_string($edit['before'] ?? null) && trim($edit['before']) !== '' && is_string($edit['after'] ?? null)
                    && !$this->renames_heading($edit['before'], $edit['after'])
            );
            $part = $this->apply_content_edits($post_id, $sections[$index], array_values($this->keep_lists_whole($sections[$index], $edits)), true);
            if (count($this->article_sections($part)) !== count($this->article_sections($sections[$index])) || substr_count($edited, $sections[$index]) !== 1) {
                continue;
            }
            $edited = str_replace($sections[$index], $part, $edited);
            $found = array_merge($found, array_fill_keys(array_keys($errors), ''));
            $done++;
        }
        error_log(sprintf('Sửa từng mục - %d - xong %d/%d mục có lỗi.', $post_id, $done, count($keys)));
        // Lượt đọc cả bài chưa xong thì bước này chạy lại: không sửa lại các mục đã sửa.
        update_post_meta($post_id, 'pg_sections_fixed', wp_slash(['hash' => $hash, 'content' => $edited, 'found' => $found]));

        return $edited;
    }

    /**
     * Hỏi model viết bài trong thời gian có hạn, tính cả đổi key và đổi model. Quá hạn thì AI làm việc phụ của cấu hình trả lời thay,
     * vì lỗi từng mục đã được sửa trước đó. $fallback = false thì quá hạn trả về null.
     */
    private function ask_within_limit(int $post_id, int $partner_id, string $api_key, array $prompts, string $system, bool $fallback = true): ?array
    {
        $seconds = max(60, (int) apply_filters('spg_final_fix_seconds', 300, $partner_id));
        $ask = function (string $key) use ($prompts, $system): ?array {
            $gemini = new SOCGemini();
            $gemini->setDefaultAPIKey($key);
            $result = $gemini->generate_content_AI_v3($prompts, $system, '');

            return is_array($result) && $this->is_valid_response_v3($result) && trim((string) ($result['text'] ?? '')) !== '' ? $result : null;
        };
        $result = SOCGemini::within($seconds, static fn(): ?array => $ask($api_key));
        if ($result || !$fallback) {
            return $result;
        }
        error_log("Sửa cuối - {$post_id} - model viết bài không trả lời kịp, chuyển cho AI làm việc phụ.");
        $this->set_progress($post_id, 1);

        return $ask($this->getApiKeyContent($partner_id, 'assist') ?: $api_key);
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

        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $content = $this->fix_sections_together($post_id, $partner_id, $content, $tasks, $found);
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
        // Bước biên tập đã dò và sửa các loại lỗi này rồi: dò lại chỉ thêm lượt viết lại những câu đang ổn. Bước đó chưa sửa được gì thì vẫn phải dò.
        $again = (int) get_post_meta($post_id, 'pg_main_edited', true) !== 1 ? array_filter([
            $this->repeated_ideas_prompt($partner_id, $content), $this->doubtful_claims_prompt($post_id, $partner_id, $content), $this->critique_prompt($post_id, $partner_id, $content, false),
            $this->named_claims_prompt($post_id, $partner_id, $content), $this->missing_conditions_prompt($post_id, $partner_id, $content), $this->overclaims_prompt($post_id, $partner_id, $content),
        ]) : [];
        $result = $this->ask_within_limit($post_id, $partner_id, $api_key, [
            ...array_filter([$this->facts_prompt($post_id)]),
            "[META_TITLE]: {$meta['meta_title']}\n[META_DESCRIPTION]: {$meta['meta_description']}",
            "[CONTENT] => {$content}",
            ...array_filter([$this->repeated_numbers_prompt($content), $this->repeated_advice_prompt($content), $this->weak_claims_prompt($post_id, $content), $this->single_source_prompt($post_id, $content), $this->law_names_prompt($post_id, $content)]),
            ...$again,
            '[LỖI TÌM ĐƯỢC] => ' . ($lines ? mb_substr(implode("\n\n", $lines), 0, 20000) : 'Không có.'),
            ...array_filter([$settle, $this->weak_names_prompt($post_id, $content)]),
            $this->review_fix_prompt('Các tiêu chí ghi sau dấu ## trong [LỖI TÌM ĐƯỢC], các số trong [SỐ NHẮC LẠI NHIỀU LẦN], các mục [TỶ LỆ CẦN XÉT LẠI], [MẪU SẢN PHẨM TỪ KHÓA KHÔNG HỎI] và [SỐ CHỈ CÓ Ở MỘT TRANG] (nếu có), [LỜI DẶN LẶP] (nếu có), [VĂN BẢN QUY ĐỊNH] (nếu có), các số trong [SỐ KHÔNG CÓ HÃNG XÁC NHẬN] (nếu có), các ý sai trong [CÂU NGHI SAI] (nếu có), các đoạn trong [ĐOẠN LẶP Ý] (nếu có), các góp ý đúng trong [PHẢN BIỆN], các đoạn trong [ĐOẠN CẦN XÉT] (nếu có), và các lỗi bạn tự tìm được theo quy tắc cuối cùng.')
                . "\n- [LỖI TÌM ĐƯỢC] do một AI khác lập và có thể báo nhầm: đọc lại từng chỗ trong bài. Báo nhầm thì bỏ qua, riêng từ địa phương hoặc từ không có trong tiếng Việt phổ thông luôn là lỗi thật; lỗi thật mà cách sửa đề xuất chưa tự nhiên thì tự viết cách sửa đúng. Không thay câu cụ thể bằng câu chung chung."
                . "\n- Nhiều lỗi trong cùng một thẻ thì gộp vào một phần tử của \"edits\"."
                . "\n- Trước khi trả lời, tự đọc lại cả bài một lượt và sửa thêm, dù danh sách không ghi: lời khuyên ở hai chỗ trái nhau (chỗ khuyên tránh, chỗ lại gợi ý làm; chỗ bắt buộc, chỗ tùy chọn; hai con số khác nhau cho cùng một việc; bài có quy tắc cộng thêm hoặc giảm bớt theo điều kiện thì áp quy tắc đó vào từng gợi ý có điều kiện ấy ở tóm tắt, bảng, mục chốt, ra số khác là lỗi; tần suất khuyên làm và cảnh báo về chính cách làm hoặc chất dùng đó), bước hướng dẫn thiếu thao tác nối tiếp (đã ngắt điện, khóa nước, tháo linh kiện mà không nhắc bật, mở, lắp lại trước bước cần dùng), câu sai kiến thức rõ ràng, câu vô nghĩa hoặc sai chính tả. Sửa ở câu lệch với phần lớn bài, không sửa câu đã đúng và không đổi văn phong."
                . "\n- Câu có cụm từ khóa chính \"" . $this->focus_keyword($post_id) . "\" mà mắc lỗi khác: sửa đúng lỗi đó, giữ nguyên cụm này trong câu. Không gỡ cụm này ra để câu gọn hơn."
                . "\n- Tiêu đề h2, h3 chỉ sửa chính tả, từ sai hoặc con số lệch, không đặt lại tên khác."
                . "\n- Meta nhắc tới thứ bài không có (công thức, bảng giá, số bước, số tiêu chí) thì viết lại meta đó cho đúng với bài, giữ nguyên từ khóa chính và độ dài.",
        ], 'Bạn là biên tập viên tiếng Việt khó tính, chỉ kết luận dựa trên bằng chứng có trong bài.');
        if (!$result) {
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
        delete_post_meta($post_id, 'pg_sections_fixed');

        $edits = array_filter($this->drop_new_number_edits($post_id, $data['edits'] ?? [], $content), fn($edit): bool => !is_array($edit) || !$this->renames_heading((string) ($edit['before'] ?? ''), (string) ($edit['after'] ?? '')));

        $content = $this->apply_content_edits($post_id, $content, array_values($this->keep_lists_whole($content, $edits)), true);
        $content = $this->settle_claims($post_id, (int) get_post_meta($post_id, 'pg_partner', true), $content, $api_key, $weak);
        $content = $this->fit_faq_answers($post_id, $partner_id, $content);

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

        // AI bỏ quên tiêu đề của phần hỏi đáp: các câu hỏi cuối bài dính vào mục chốt lại.
        if (!preg_match('~<h2\b[^>]*>[^<]*(?:câu hỏi|hỏi đáp|giải đáp|thắc mắc)~iu', $content)
            && preg_match('~(?<=</p>|</ul>|</ol>|</table>|</figure>)\s*((?:<h3\b[^>]*>[^<]*\?\s*</h3>(?:(?!<h[1-6]\b).)+){2,})\s*(?=<h2\b[^>]*>\s*Nguồn tham khảo|$)~isu', $content, $m, PREG_OFFSET_CAPTURE)) {
            $content = substr_replace($content, "<h2>Câu hỏi thường gặp</h2>\n", $m[1][1], 0);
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
        $keyword = $this->keyword_density_goal($post_id) ? $this->focus_keyword($post_id) : '';
        // Mốc của năm nay được từ hai trang xác nhận thì không chỗ sửa nào được làm mất khỏi bài: AI hay xoá vì nhớ theo quy định cũ.
        $sourced = array_values(array_unique([...$this->confirmed_amounts($post_id), ...$this->institute_amounts($post_id)]));
        $rewrites = $sourced ? $this->dated_amounts(implode(' ', array_map(static fn($edit): string => is_array($edit) && is_string($edit['after'] ?? null) ? $edit['after'] : '', $edits))) : [];
        $lost = 0;
        $kept_main = 0;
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
            if (self::drops_main_figure($content, $edited, $before, $after)) {
                $kept_main++;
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
        if ($kept_main) {
            error_log("Sửa bài - {$post_id} - giữ lại {$kept_main} chỗ có con số trả lời câu hỏi chính.");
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
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
            $fixed = (string) get_post_field('post_content', $post_id, 'raw');
            $checked = $this->check_tables($post_id, $partner_id, $this->guard_edits($post_id, $partner_id, $before, $fixed, 'sửa theo checklist'));
            // Đối chiếu sau cửa kiểm tra: cửa có thể trả lại một câu cũ vốn đã lệch nguồn.
            $checked = $this->match_facts($post_id, $partner_id, $checked);
            if ($checked !== $fixed) {
                wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $checked]));
            }
            $this->finish_article_text($post_id, $partner_id);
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
        $this->clean_editor_notes($post_id);
        $this->finish_open_sentences($post_id, (int) get_post_meta($post_id, 'pg_partner', true));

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
