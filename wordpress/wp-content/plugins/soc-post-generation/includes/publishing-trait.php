<?php
trait SOCPostGenerationPublishingTrait
{
    private array $spg_repeater_state = [];
    private ?string $spg_active_repeater_key = null;

    private function get_scoped_image_setting(
        string $key,
        int $partner_id,
        string $context = 'post',
        ?int $post_id = null
    ) {
        $context_suffix = [
            'post' => '_post',
            'gallery' => '_gallery',
        ][$context] ?? '';
        $ratio_keys = ['pg_image_post_ratio', 'pg_image_gallery_ratio', 'pg_image_thumbnail_ratio'];
        $scoped_key = $context_suffix !== '' && !in_array($key, $ratio_keys, true)
            ? $key . $context_suffix
            : $key;

        if (metadata_exists('post', $partner_id, $scoped_key)) {
            $value = get_post_meta($partner_id, $scoped_key, true);
        } elseif (metadata_exists('post', $partner_id, $key)) {
            $value = get_post_meta($partner_id, $key, true);
        } else {
            $value = '';
        }

        if ($post_id && $partner_id > 0) {
            $category_configs_key = [
                'post' => 'pg_image_category_configs_post',
                'gallery' => 'pg_image_category_configs_gallery',
                'thumbnail' => 'pg_thumbnail_category_configs',
            ][$context] ?? '';
            if ($category_configs_key !== '') {
                $category = trim((string) get_post_meta($post_id, 'pg_crawl_category', true));
                if ($category === '') {
                    $terms = wp_get_object_terms($post_id, 'post_generation_item_cat', ['fields' => 'names']);
                    if (!is_wp_error($terms) && !empty($terms)) {
                        $category = implode(',', $terms);
                    }
                }

                $normalized_categories = array_filter(array_map(
                    static function ($category_name) {
                        return mb_strtolower(trim($category_name), 'UTF-8');
                    },
                    explode(',', $category)
                ));
                $category_configs = get_post_meta($partner_id, $category_configs_key, true);
                foreach (is_array($category_configs) ? $category_configs : [] as $config) {
                    if (!is_array($config) || !array_intersect(
                        $normalized_categories,
                        array_filter(array_map(
                            static function ($category_name) {
                                return mb_strtolower(trim($category_name), 'UTF-8');
                            },
                            explode(',', (string) ($config['category_name'] ?? ''))
                        ))
                    )) {
                        continue;
                    }

                    if (array_key_exists($key, $config) && is_scalar($config[$key])) {
                        $config_value = $config[$key];
                        if ($config_value === 0 || $config_value === '0' || trim((string) $config_value) !== '') {
                            $value = $config_value;
                        }
                    }
                }
            }
        }

        return $value;
    }

    public function spg_have_rows(string $selector, $post_id = false): bool
    {
        $state_key = md5(serialize([$selector, $post_id]));

        if (!isset($this->spg_repeater_state[$state_key])) {
            $rows = get_post_meta($post_id, $selector, true);
            if (!is_array($rows) || $rows === []) {
                return false;
            }
            $rows = array_values(array_filter($rows, 'is_array'));
            if ($rows === []) {
                return false;
            }

            $this->spg_repeater_state[$state_key] = [
                'rows' => $rows,
                'index' => 0,
                'current' => null,
            ];
        }

        if ($this->spg_repeater_state[$state_key]['index'] >= count($this->spg_repeater_state[$state_key]['rows'])) {
            unset($this->spg_repeater_state[$state_key]);
            if ($this->spg_active_repeater_key === $state_key) {
                $this->spg_active_repeater_key = null;
            }
            return false;
        }

        $this->spg_active_repeater_key = $state_key;
        return true;
    }

    public function spg_the_row(): void
    {
        $state_key = $this->spg_active_repeater_key;
        if ($state_key === null || !isset($this->spg_repeater_state[$state_key])) {
            return;
        }

        $index = $this->spg_repeater_state[$state_key]['index'];
        $this->spg_repeater_state[$state_key]['current'] = $this->spg_repeater_state[$state_key]['rows'][$index];
        $this->spg_repeater_state[$state_key]['index']++;
    }

    public function spg_get_sub_field(string $selector)
    {
        $state_key = $this->spg_active_repeater_key;
        if ($state_key === null || !isset($this->spg_repeater_state[$state_key]['current'])) {
            return false;
        }

        return $this->spg_repeater_state[$state_key]['current'][$selector] ?? false;
    }

    public function handle_article_meta(int $post_id): int
    {
        $this->set_progress($post_id, 1);

        try {
            $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));
            if ($partner_id <= 0) {
                return $this->done($post_id);
            }

            $prompt_meta = $this->get_article_prompt_config_for_post($post_id)['meta_prompt'] ?? '';
            $prompt_excerpt = $this->get_excerpt_prompt($post_id);
            $prompt_meta = $this->writes_part($post_id, 'meta') ? $prompt_meta : '';
            $prompt_excerpt = $this->writes_part($post_id, 'excerpt') ? $prompt_excerpt : '';
            if (!$prompt_meta && !$prompt_excerpt) {
                $step_advance = 1;
                if (empty($this->get_article_prompt_config_for_post($post_id)['qc_check_list'])) {
                    $step_advance += 2;
                }
                return $this->done($post_id, $step_advance);
            }
            $required_keys = array_merge(
                $prompt_meta ? ['meta_title', 'meta_description'] : [],
                $prompt_excerpt ? ['short_description'] : []
            );

            $keywords = (array) get_post_meta($post_id, 'pg_crawl_handle_kw', true);
            if (empty($keywords)) {
                return $this->done($post_id, 1);
            }

            $interaction_ids = get_post_meta($post_id, 'pg_crawl_interaction_ids', true);
            $interaction_id = isset($interaction_ids['article']) ? $interaction_ids['article'] : '';

            $partnerApiKey = $this->getApiKeyContent($partner_id);
            $api_key = $partnerApiKey ?: get_post_meta($post_id, 'pg_crawl_key', true);

            $gemini = new SOCGemini();
            $api_model = $gemini->checkModel($api_key);
            if ($api_model && $interaction_id) {
                $gemini->setDefaultAPIKey($api_key);
                $gemini->setDefaultModel($api_model);
                $call_system = false;
            } else {
                $interaction_ids = [];
                $interaction_id = '';
                $call_system = true;
            }

            $primary_keyword = $keywords['primary'] ?? get_post_meta($post_id, 'rank_math_focus_keyword', true);
            $primary_keyword = is_scalar($primary_keyword) ? $primary_keyword : wp_json_encode($primary_keyword, JSON_UNESCAPED_UNICODE);
            $content = '<h1>' . get_post_field('post_title', $post_id, 'raw') . '</h1>' . get_post_field('post_content', $post_id, 'raw');
            $article_prompts = [
                "`[PRIMARY KEYWORD]`: {$primary_keyword}",
                "`[CONTENT]`:\n{$content}",
            ];

            // $saved = $this->meta_generate_and_save($post_id, $partner_id, $prompt_meta, $keywords);
            // Meta và mô tả ngắn dùng chung một lượt gọi AI.
            $request = implode("\n\n", array_filter([$prompt_meta, $prompt_excerpt]))
                . $this->length_instruction($post_id, [...($prompt_meta ? ['meta_title', 'meta_description'] : []), ...($prompt_excerpt ? ['short_description'] : [])])
                . $this->meta_output_format((bool) $prompt_meta, (bool) $prompt_excerpt);

            // Bản Lite viết meta đúng độ dài hơn Agnes. Lite lỗi, hết lượt hoặc trả thiếu phần thì dùng AI của cấu hình như cũ.
            $data = $this->ask_lite_json($partner_id, [...$article_prompts, $request], (string) ($this->get_article_prompt_config_for_post($post_id)['system_intro'] ?? ''), $required_keys);
            $result = [];
            if (!$data) {
                $prompts = $call_system ? [...$article_prompts, $request] : [$request];
                $result = $this->call_gemini_v3($partner_id, $prompts, $call_system, $gemini, $interaction_id, false, $post_id, 'assist');
                if (empty($result) || isset($result['error'])) {
                    if (($result['error']['code'] ?? '') == 'not_found') {
                        update_post_meta($post_id, 'pg_crawl_key', '');
                    }
                    return $this->done($post_id);
                }
                $data = $this->handle_gemini_json($result['text']);
            }

            foreach ($required_keys as $key) {
                if (!is_array($data) || !is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                    return $this->done($post_id, $this->ai_output_rejected($post_id, 'meta', __('AI không viết được meta hoặc mô tả ngắn. Hãy viết lại riêng phần đó.', 'spg'))
                        ? (empty($this->get_article_prompt_config_for_post($post_id)['qc_check_list']) ? 3 : 1)
                        : 0);
                }
            }

            $data = array_merge($data, $this->fix_text_lengths($post_id, array_map('strval', array_intersect_key($data, array_flip($required_keys)))));

            if ($prompt_meta) {
                update_post_meta($post_id, 'rank_math_title', $data['meta_title']);
                update_post_meta($post_id, 'rank_math_description', $data['meta_description']);
            }
            if ($prompt_excerpt) {
                wp_update_post(wp_slash([
                    'ID' => $post_id,
                    'post_excerpt' => wp_kses_post(trim($data['short_description'])),
                ]));
            }
            $interaction_ids = is_array($interaction_ids) ? $interaction_ids : [];
            $interaction_ids['meta'] = $result['id'] ?? '';

            update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);


            $prompt_check_list = $this->get_article_prompt_config_for_post($post_id)['qc_check_list'] ?? '';
            $addon_step = $prompt_check_list ? 1 : 3;
            return $this->done($post_id, $addon_step);
        } catch (Exception $e) {
            error_log("handle_article_meta [{$post_id}]: " . $e->getMessage());
            return $this->done($post_id);
        }
    }

    /**
     * Hỏi bản Lite, hoặc Agnes khi cấu hình chọn "Chỉ Agnes" hay khi Lite không trả lời.
     *
     * @param string[] $required_keys Các khoá phải có chữ.
     * @return array<string, mixed> Rỗng khi không được dùng Lite hoặc trả lời không dùng được.
     */
    private function ask_lite_json(int $partner_id, array $prompts, string $system, array $required_keys): array
    {
        if (!SOCGemini::usesFullFlow($partner_id)) {
            return [];
        }
        $text = (new SOCGemini())->askLite($prompts, $system);
        $data = $text !== '' ? $this->handle_gemini_json($text) : null;
        foreach ($required_keys as $key) {
            if (!is_array($data) || !is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                return [];
            }
        }

        return is_array($data) ? $data : [];
    }

    private function meta_generate_and_save(
        int $post_id,
        int $partner_id,
        string $prompt_meta,
        array $keywords
    ): bool {
        $primary_keyword = $keywords[0];
        $title = get_post_field('post_title', $post_id, 'raw');
        $content = get_post_field('post_content', $post_id, 'raw');

        $prompts = [
            "[PRIMARY KEYWORD] => {$primary_keyword}",
            "[TITLE] => {$title}",
            "[CONTENT] => {$content}",
            $prompt_meta . $this->meta_output_format(),
        ];

        $system = $this->get_article_prompt_config_for_post($post_id)['system_intro'] ?? '';
        $gemini = new SOCGemini();
        $partnerApiKey = $this->getApiKeyContent($partner_id);
        if ($partnerApiKey) {
            $gemini->setDefaultAPIKey($partnerApiKey);
        }
        $response = $gemini->generate_content_AI($prompts, [], [], $system);

        if (!$this->is_valid_response($response)) {
            return false;
        }

        $data = $this->handle_gemini_json($response);

        if (
            !is_array($data)
            || empty($data)
            || empty(trim($data['meta_title'] ?? ''))
            || empty(trim($data['meta_description'] ?? ''))
        ) {
            return false;
        }

        update_post_meta($post_id, 'rank_math_title', $data['meta_title']);
        update_post_meta($post_id, 'rank_math_description', $data['meta_description']);

        return true;
    }

    private function meta_output_format(bool $with_meta = true, bool $with_excerpt = false): string
    {
        $sample = wp_json_encode(array_merge(
            $with_meta ? [
                'meta_title' => 'Nội dung tiêu đề meta title',
                'meta_description' => 'Nội dung mô tả meta description',
            ] : [],
            $with_excerpt ? ['short_description' => 'Nội dung mô tả ngắn của bài viết'] : []
        ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return <<<FORMAT
 
    ════════════════════════════════════════
    QUY TẮC ĐỊNH DẠNG ĐẦU RA (BẮT BUỘC)
    ════════════════════════════════════════
    1. Chỉ trả về một đối tượng JSON duy nhất.
    2. KHÔNG kèm theo bất kỳ văn bản giải thích nào trước hoặc sau khối JSON.
    3. KHÔNG bọc khối JSON trong các thẻ đánh dấu mã như ```json ... ``` hoặc ```text ... ```.
    4. Các thuộc tính bên trong JSON phải tuân thủ chính xác cấu trúc mẫu dưới đây.
 
    [MẪU ĐỐI TƯỢNG JSON ĐẦU RA]
    {$sample}
    FORMAT;
    }

    public function handle_article_auto_push(int $post_id): int
    {
        $this->set_progress($post_id, 1);

        try {
            $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));
            if ($partner_id <= 0) {
                return $this->done($post_id);
            }

            $auto_push = intval(get_post_meta($partner_id, 'pg_webhook_auto_push', true));
            if (!$auto_push || $this->source_needs_review($post_id)) {
                return $this->done($post_id, 1);
            }

            $auto = [];
            if ($this->allow_create_audio($post_id)) {
                $auto[] = 'audio';
            }
            if ($this->allow_create_gallery($post_id)) {
                $auto[] = 'gallery';
            }
            if ($this->allow_create_thumbnail($post_id)) {
                $auto[] = 'thumbnail';
            }
            // Nội dung không đổi thì không tạo lại audio, gallery và ảnh đại diện.
            if (!empty($auto) && $this->writes_part($post_id, 'content')) {
                $this->handle_push_cms_auto($post_id);
                return $this->done($post_id, -99);
            } else {
                $result = $this->push_article_webhook($post_id);
                if (!is_wp_error($result)) {
                    return $this->done($post_id, 1);
                }
                // Lỗi khi đăng lên website này không tự hết khi thử lại: ghi lỗi và kết thúc.
                return $this->done($post_id, $this->stop_on_site_publish_error($post_id, $result) ? 1 : 0);
            }
        } catch (Exception $e) {
            error_log("handle_article_quanlity_content [{$post_id}]: " . $e->getMessage());
            return $this->done($post_id);
        }
    }

    public function handle_article_quanlity_content(int $post_id): int
    {
        $this->set_progress($post_id, 1);

        try {
            $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));
            if ($partner_id <= 0) {
                return $this->done($post_id);
            }

            $prompt_check_list = $this->get_article_prompt_config_for_post($post_id)['qc_check_list'] ?? '';
            if (!$prompt_check_list) {
                return $this->done($post_id, 1);
            }

            // Lần 2 (ngay sau bước tạo ảnh): lần 1 đã đạt hết nên bài không bị sửa, không cần chấm lại.
            if ($this->is_step_after_images($post_id)) {
                $old_result = get_post_meta($post_id, 'pg_check_list_result', true);
                if (!empty($old_result['nhom']) && !$this->failed_checklist_items($old_result)) {
                    return $this->done($post_id, 1);
                }
            }

            $completed_without_new_result = false;
            $saved = $this->quality_run_checklist(
                $post_id,
                $partner_id,
                $prompt_check_list,
                $completed_without_new_result
            );

            return $this->done($post_id, ($saved || $completed_without_new_result) ? 1 : 0);
        } catch (Exception $e) {
            error_log("handle_article_quanlity_content [{$post_id}]: " . $e->getMessage());
            return $this->done($post_id);
        }
    }


    /** Bài đang chạy quy trình tự động và ở bước ngay sau "Tạo ảnh". */
    private function is_step_after_images(int $post_id): bool
    {
        $step = (int) get_post_meta($post_id, 'pg_crawl_step', true);

        return (int) get_post_meta($post_id, 'pg_crawl_status', true) === 1
            && ($this->generator_step_map()[$step - 1][0] ?? '') === 'handle_article_images';
    }

    /** Tiêu chí không đạt. "Không áp dụng" không phải là lỗi. */
    private function failed_checklist_items($result): array
    {
        $failed = [];
        foreach (is_array($result) && is_array($result['nhom'] ?? null) ? $result['nhom'] : [] as $group) {
            foreach (is_array($group) && is_array($group['tieu_chi'] ?? null) ? $group['tieu_chi'] : [] as $item) {
                if (is_array($item) && !in_array($item['dat'] ?? null, ['DAT', 'KHONG_AP_DUNG', true], true)) {
                    $failed[] = $item;
                }
            }
        }

        return $failed;
    }

    private function quality_run_checklist(
        int $post_id,
        int $partner_id,
        string $prompt_check_list,
        bool &$completed_without_new_result = false
    ): bool {
        $completed_without_new_result = false;
        // ── Thu thập dữ liệu ─────────────────────────────────────────────────────
        $title = get_post_field('post_title', $post_id, 'raw');
        $content = get_post_field('post_content', $post_id, 'raw');
        $meta_title = get_post_meta($post_id, 'rank_math_title', true);
        $meta_description = get_post_meta($post_id, 'rank_math_description', true);
        $old_result = get_post_meta($post_id, 'pg_check_list_result', true);
        $primary_keyword = (string) get_post_meta($post_id, 'rank_math_focus_keyword', true);
        if (get_post_type($post_id) === 'post_generation_item') {
            $content = $this->render_caption_shortcodes($content);
        } else {
            $content = do_shortcode($content);
        }

        $has_old = !empty($old_result);
        if ($has_old) {
            $content = $this->apply_sil($partner_id, $post_id, $content);
            $content = preg_replace('/(<a\s[^>]*?)\s+rel=["\'][^"\']*["\']([^>]*>)/i', '$1$2', $content);
        }

        // ── Xây system prompt ─────────────────────────────────────────────────────
        $system = ($this->get_article_prompt_config_for_post($post_id)['qc_system_intro'] ?? '')
            . $this->source_context($post_id)
            . $this->quality_system_suffix();

        // ── Xây checklist prompt ──────────────────────────────────────────────────

        $full_prompt = $prompt_check_list
            . ($has_old ? $this->quality_recheck_instruction() : '')
            . $this->quality_output_format();

        // ── Xây danh sách prompts ─────────────────────────────────────────────────
        $prompts = [
            "[KEYWORD] => {$primary_keyword}",
            "[CONTENT] => <h1>{$title}</h1>{$content}",
            "**Meta Title** => {$meta_title}",
            "**Meta Description** => {$meta_description}",
            $this->length_facts($post_id),
        ];

        if ($has_old) {
            $prompts[] = '**Old Result** (đã có — re-check tất cả tiêu chí `dat` != "DAT" và các tiêu chí mới) => '
                . json_encode($old_result);
        }

        $prompts[] = $full_prompt;

        // ── Gọi Gemini ────────────────────────────────────────────────────────────
        $gemini = new SOCGemini();
        $partnerApiKey = $this->getApiKeyContent($partner_id);
        if ($partnerApiKey) {
            $gemini->setDefaultAPIKey($partnerApiKey);
        }

        // Content check không dùng interaction_id ở bước sau, nên gọi trực tiếp
        // generateContent để tránh phải chờ workflow /interactions/ hoàn tất.
        // AI đôi khi trả về sai định dạng; chấm lại một lần trước khi bỏ qua.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $result = $gemini->generate_content_AI($prompts, [], [], $system);
            if (!is_string($result) || trim($result) === '' || $result === 'No response returned!') {
                return false;
            }

            $data = $this->handle_gemini_json($result);
            if (!is_array($data) || empty($data['nhom']) || !is_array($data['nhom'])) {
                $data = $this->salvage_checklist($result);
            }
            if (!empty($data['nhom'])) {
                $data = $this->fill_checklist_descriptions($data, $prompt_check_list);
                break;
            }
            $data = [];
            error_log(sprintf(
                'Checklist sai định dạng (lần %d) - Post ID: %d - %d ký tự - đầu: %s - cuối: %s',
                $attempt,
                $post_id,
                mb_strlen($result),
                mb_substr(trim($result), 0, 150),
                mb_substr(trim($result), -150)
            ));
        }
        if (!$data) {
            $completed_without_new_result = true;
            update_post_meta($post_id, 'pg_check_list_error', 1);
            return false;
        }
        delete_post_meta($post_id, 'pg_check_list_error');

        $interaction_ids = [];
        $interaction_ids['check'] = '';

        update_post_meta($post_id, 'pg_check_list_result', $data);
        update_post_meta($post_id, 'pg_crawl_key', $gemini->getAPIKey());
        update_post_meta($post_id, 'pg_crawl_interaction_ids', $interaction_ids);

        return true;
    }

    /**
     * JSON hỏng ở một chỗ, như thiếu ngoặc giữa hai nhóm: đọc riêng từng tiêu chí. Chỉ nhận khi đọc được đủ mọi tiêu chí,
     * vì tiêu chí bị mất có thể chính là lỗi cần sửa.
     */
    private function salvage_checklist(string $text): array
    {
        $total = preg_match_all('/\{\s*"index"\s*:/', $text);
        // Câu trả lời bị cắt giữa chừng thì phần đọc được vẫn thiếu tiêu chí.
        if (!$total || !str_ends_with(rtrim($text, " \n\r\t`"), '}')) {
            return [];
        }
        $groups = [];
        foreach (preg_split('/(?=\{\s*"(?:id|index)"\s*:)/', $text) ?: [] as $piece) {
            if (preg_match('/^\{\s*"id"\s*:\s*"([^"]*)"\s*,\s*"ten"\s*:\s*"([^"]*)"/u', $piece, $m)) {
                $groups[] = ['id' => $m[1], 'ten' => $m[2], 'tieu_chi' => []];
                continue;
            }
            if (!preg_match('/^\{\s*"index"/', $piece)) {
                continue;
            }
            for ($end = strrpos($piece, '}'); $end !== false && $end > 0; $end = strrpos(substr($piece, 0, $end), '}')) {
                $json = substr($piece, 0, $end + 1);
                $item = json_decode($json, true) ?? json_decode($this->repair_json($json), true);
                if (is_array($item) && isset($item['ten'], $item['dat'])) {
                    $groups = $groups ?: [['id' => 'A', 'ten' => '', 'tieu_chi' => []]];
                    $groups[count($groups) - 1]['tieu_chi'][] = $item;
                    $total--;
                    break;
                }
            }
        }

        return $total === 0 ? ['nhom' => $groups] : [];
    }

    /** Mô tả tiêu chí lấy từ prompt trong cấu hình, để AI không phải chép lại. Chỉ dùng để hiển thị. */
    private function fill_checklist_descriptions(array $data, string $prompt): array
    {
        $key = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/^[\s\d.\-*]+/u', '', $text)));
        $lines = array_values(array_filter(array_map(static fn(string $line): string => trim((string) preg_replace('/^[\s\d.\-*]+/u', '', $line)), preg_split('/\R/u', $prompt) ?: [])));
        $words = static fn(string $text): array => array_unique(preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        foreach ($data['nhom'] as &$group) {
            if (!is_array($group) || !is_array($group['tieu_chi'] ?? null)) {
                continue;
            }
            foreach ($group['tieu_chi'] as &$item) {
                if (!is_array($item) || (string) (is_scalar($item['mo_ta'] ?? '') ? $item['mo_ta'] ?? '' : '') !== '') {
                    continue;
                }
                $item['mo_ta'] = '';
                $needle = mb_substr($key(is_scalar($item['ten'] ?? null) ? (string) $item['ten'] : ''), 0, 30);
                foreach ($needle === '' ? [] : $lines as $line) {
                    if (str_starts_with($key($line), $needle)) {
                        $item['mo_ta'] = $line;
                        break;
                    }
                }
                if ($item['mo_ta'] !== '' || $needle === '') {
                    continue;
                }
                // AI rút gọn tên tiêu chí: lấy dòng chứa nhiều chữ của tên nhất.
                $name = $words($key((string) $item['ten']));
                $best = 0.7 * count($name);
                foreach ($lines as $line) {
                    $same = count(array_intersect($name, $words($key(explode('Cách chấm', $line)[0]))));
                    if ($same > $best) {
                        $best = $same;
                        $item['mo_ta'] = $line;
                    }
                }
            }
            unset($item);
        }
        unset($group);

        return $data;
    }

    /** Phần bổ sung vào system prompt: cách làm việc và cách chấm độ dài. */
    private function quality_system_suffix(): string
    {
        return <<<'SYSTEM'
 
    ## CÁCH LÀM VIỆC
    1. **Điểm tổng quan** — Đánh giá nhanh 2-3 câu về chất lượng tổng thể.
    2. **Điểm mạnh** — Liệt kê những gì bài làm tốt (có dẫn chứng cụ thể).
    3. **Vấn đề cần sửa** — Phân loại theo mức độ:
       - 🔴 Bắt buộc sửa (sai thông tin, vi phạm SEO nghiêm trọng, gây hiểu nhầm)
       - 🟡 Nên sửa (giọng văn, cấu trúc, logic)
       - 🟢 Có thể cải thiện (tối ưu thêm nếu muốn)
    4. **Checklist** — Bảng tick/cross các tiêu chí cơ bản.
 
    ## NGUYÊN TẮC
    - Nhận xét phải có dẫn chứng cụ thể (trích đoạn từ bài, nêu rõ vị trí).
    - Không nhận xét chung chung kiểu "bài viết cần cải thiện thêm".
    - Không viết lại bài — chỉ chỉ ra vấn đề và gợi ý hướng sửa.
    - Ưu tiên tính chính xác của thông tin sản phẩm trên hết.
 
    ## TIÊU CHÍ VỀ ĐỘ DÀI
    - Số ký tự và số từ đã được đếm sẵn ở phần [ĐỘ DÀI ĐÃ ĐẾM CHÍNH XÁC]. So số đó với giới hạn của tiêu chí, không tự đếm lại.
    - Nằm trong giới hạn là đạt. Nêu đúng con số đó trong lý do.
    SYSTEM;
    }

    /** Instruction bổ sung khi đã có kết quả cũ (re-check mode). */
    private function quality_recheck_instruction(): string
    {
        return <<<'RECHECK'
 
    ## CHẾ ĐỘ RE-CHECK — ÁP DỤNG KHI CÓ OLD RESULT
    Bạn đã có kết quả kiểm tra trước (Old Result).
 
    **Quy tắc bắt buộc:**
    - Chỉ chạy lại kiểm tra cho các tiêu chí thuộc một trong hai trường hợp:
      1. Có trong Old Result với `dat` != "DAT"
      2. Có trong checklist nhưng KHÔNG xuất hiện trong Old Result (tiêu chí mới)
    - Các tiêu chí đã có trong Old Result với `dat` = "DAT" → COPY NGUYÊN từ Old Result vào output, KHÔNG kiểm tra lại.
    - Output vẫn phải đủ 100% tiêu chí (copy + check mới gộp lại).
    RECHECK;
    }

    /** Phần cuối prompt yêu cầu định dạng JSON đầu ra cho checklist. */
    private function quality_output_format(): string
    {
        return <<<'FORMAT'
        ## NHIỆM VỤ
        Đánh giá nội dung theo từng tiêu chí đã định nghĩa. Trả về JSON thuần túy — không markdown, không ```json, không giải thích. Bắt đầu bằng { và kết thúc bằng }.

        ---

        ## CẤU TRÚC OUTPUT

        {
        "nhom": [
            {
            "id": "<A | B | C>",
            "ten": "<tên nhóm>",
            "tieu_chi": [
                {
                "index": <số thứ tự trong nhóm, bắt đầu từ 1>,
                "ten": "<chép nguyên văn phần đầu của tiêu chí, tối đa 20 từ, không chép phần Cách chấm>",
                "pham_vi": "<loại mục/đoạn tiêu chí này áp dụng>",
                "dat": <"DAT" | "KHONG_DAT" | "KHONG_AP_DUNG">,
                "ly_do": "<string> hoặc [<array>]"
                }
            ]
            }
        ]
        }

        ---

        ## GIÁ TRỊ "dat" — CHỈ 3 GIÁ TRỊ SAU (viết hoa toàn bộ)
        - "DAT"           → tiêu chí được đáp ứng
        - "KHONG_DAT"     → tiêu chí không được đáp ứng
        - "KHONG_AP_DUNG" → tiêu chí không áp dụng cho vị trí này

        Trong các chuỗi, khi trích dẫn bài viết thì dùng dấu nháy đơn ', không dùng dấu nháy kép và không xuống dòng.

        Nghiêm cấm: true, false, 1, 0, "Đạt", "đạt"

        ---

        ## QUY TẮC "ly_do"

        ### dat = "DAT"
        → string: trích tối đa 12 từ trong bài chứng minh tiêu chí được đáp ứng. Vẫn phải đọc hết bài trước khi kết luận đạt.

        ### dat = "KHONG_AP_DUNG"
        → string theo mẫu:
        "Tiêu chí [tên] chỉ áp dụng tại [pham_vi]. Vị trí được xét ([loại đoạn]) không thuộc phạm vi này — không flag."

        ### dat = "KHONG_DAT"
        → array — thực hiện tuần tự 5 bước sau:

        **Bước 1 — Kiểm tra phạm vi**
        Xác định loại đoạn tại vị trí vi phạm → đối chiếu với pham_vi của tiêu chí.
        Nếu KHÔNG khớp → chuyển dat: "KHONG_AP_DUNG". Nếu KHỚP → tiếp tục.

        **Bước 2 — Xác định phong cách bài (đọc 3–5 câu quanh lỗi)**
        (a) Mức độ trang trọng: học thuật | trung tính | gần gũi
        (b) Đại từ xưng hô: bạn | anh/chị | người dùng | không có
        (c) Tỉ lệ thuật ngữ tiếng Anh: nhiều | ít | không có
        → "change" phải giữ nguyên cả 3 yếu tố.

        **Bước 3 — Soạn bản sửa (chưa ghi vào JSON)**
        Ràng buộc bắt buộc:
        - CÙNG NGÔN NGỮ với [CONTENT]
        - Không làm câu trở nên vô nghĩa hoặc sai chính tả ngữ pháp
        - Giữ nguyên thể câu (chủ động / bị động)
        - Không tách/gộp câu so với "object"
        - Không thêm/bỏ mệnh đề
        - Không đổi thứ tự chủ-vị-bổ ngữ

        **Bước 4 — Kiểm tra xung đột (bắt buộc, không được bỏ qua)**
        Liệt kê tất cả tiêu chí có pham_vi khớp với loại đoạn đang sửa.
        Áp từng tiêu chí đó lên bản nháp → nếu vi phạm → sửa lại.
        Lặp đến khi vượt qua toàn bộ danh sách → mới ghi vào JSON.

        **Bước 5 — Ghi vào JSON (array)**
        [
        {
            "position": "<tên section/heading chứa lỗi>",
            "type": "<phân tích | thông số | so sánh | chuyển tiếp | CTA>",
            "location": "H2 '[tên heading]' — câu bắt đầu bằng '[3–5 từ đầu câu lỗi]'",
            "object": "<nguyên văn câu/cụm lỗi — đủ ngắn để Ctrl+F tìm được>",
            "reason": "<vi phạm tiêu chí nào — nêu tên cụ thể>",
            "impact": "<ảnh hưởng đến chất lượng/mục tiêu đoạn>",
            "change": "<câu/cụm đã sửa — đã qua Bước 3 và Bước 4>",
            "change_note": "Nguyên tắc: <lỗi đã sửa> | Cấu trúc: <kiểu câu gốc> — giữ nguyên | Phong cách: <học thuật/trung tính/gần gũi> — giữ nguyên | Xung đột đã kiểm tra: <tên tiêu chí 1>, <tên tiêu chí 2> — pass"
        }
        ]

        ---

        ## RÀNG BUỘC ĐIỀN "ly_do" (dat = "KHONG_DAT")
        - "object": nguyên văn, không diễn giải, không tóm tắt.
        - "location": bắt buộc với mọi vi phạm — dùng đúng format, không ghi chung chung.
        - "change": viết lại TOÀN BỘ câu/cụm đã trích — không được ghi nếu chưa xong Bước 3 & 4.
        - "change_note": đủ 4 phần, không bỏ bất kỳ phần nào.
        - Mỗi object chỉ chứa MỘT lỗi.
        - Không dừng ở lỗi đầu tiên nếu còn lỗi khác trong phạm vi.
        - Không flag vị trí ngoài pham_vi của tiêu chí.

        ---

        ## XỬ LÝ THIẾU DỮ LIỆU
        Nếu tiêu chí không thể kiểm tra vì nội dung thiếu thông tin (không có <head>, không có <img>...):
        → dat: "KHONG_DAT"
        → ly_do[0].reason: "Không tìm thấy trong nội dung được cung cấp — cần kiểm tra trực tiếp trên trang live trước khi publish."
        Không dùng "KHONG_AP_DUNG" vì tiêu chí vẫn cần được kiểm tra.

        ---

        ## KIỂM TRA TRƯỚC KHI ĐÓNG }
        Đếm tổng tieu_chi đã output = tổng tiêu chí đã định nghĩa.
        Nếu thiếu → chèn phần còn thiếu trước khi kết thúc JSON.
        Không được đóng } nếu chưa đủ.
        FORMAT;
    }

    private function queue_srcset_article_cms_push(int $post_id, int $partner_id): void
    {
        if (
            !$this->is_partner_media_import_post($post_id, $partner_id)
            || (int) get_post_meta($partner_id, 'pg_webhook_auto_push', true) !== 1
            || get_post_meta($post_id, 'pg_link_cms', true)
            || get_post_meta($post_id, 'pg_handle_push_cms_auto_link', true)
        ) {
            return;
        }

        $scheduled = $this->soc_add_single_event('pg_push_srcset_article_to_cms', [$post_id]);
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            $this->cancel_srcset_article_action('pg_push_srcset_article_to_cms', [$post_id]);
        } elseif (!$scheduled) {
            update_post_meta($post_id, '_pg_srcset_cms_push_error', __('Không thể lên lịch Auto Push sang CMS.', 'spg'));
        }
    }

    public function push_srcset_article_to_cms(int $post_id): void
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (
            !$this->is_partner_media_import_post($post_id, $partner_id)
            || (int) get_post_meta($partner_id, 'pg_webhook_auto_push', true) !== 1
        ) {
            return;
        }

        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        if ($job && ($job['status'] ?? '') !== 'complete') {
            return;
        }

        $result = $this->push_article_webhook($post_id);
        if (is_wp_error($result) && $result->get_error_code() !== 'pg_cms_push_in_progress') {
            update_post_meta($post_id, '_pg_srcset_cms_push_error', $result->get_error_message());
        }
    }

    /** Trả về true nếu lỗi thuộc về việc đăng lên website hiện tại và không nên tự thử lại. */
    private function stop_on_site_publish_error(int $post_id, WP_Error $error): bool
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (
            $this->get_publish_target($partner_id) !== 'site'
            || in_array($error->get_error_code(), ['pg_cms_push_in_progress', 'pg_cms_media_pending'], true)
        ) {
            return false;
        }

        update_post_meta($post_id, '_pg_srcset_cms_push_error', $error->get_error_message());
        return true;
    }

    /** Đăng bài tới nơi nhận của cấu hình: website hiện tại hoặc webhook CMS. */
    private function push_article_webhook(int $post_id): string|WP_Error
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            return new WP_Error('pg_invalid_cms_article', __('Không tìm thấy bài viết hoặc cấu hình đối tác.', 'spg'));
        }

        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        if (($job['status'] ?? '') === 'pending') {
            return new WP_Error('pg_cms_media_pending', __('Bài viết đang nhập media. Hãy đợi import xử lý xong trước khi Push CMS.', 'spg'));
        }

        $is_rest_article = $job || get_post_meta($post_id, '_pg_srcset_ingested', true);
        $lock = "pg_cms_push_{$post_id}";
        if (!add_option($lock, 1, '', false)) {
            return new WP_Error('pg_cms_push_in_progress', __('Bài viết đang được đăng.', 'spg'));
        }

        try {
            if ($this->get_publish_target($partner_id) === 'site') {
                $link = $this->publish_article_to_site($post_id);
                if (is_wp_error($link)) {
                    return $link;
                }

                update_post_meta($post_id, 'pg_link_cms', $link);
                update_post_meta($post_id, 'pg_handle_push_cms_auto_link', $link);
                update_post_meta($post_id, 'pg_handle_push_cms_auto', 2);
                delete_post_meta($post_id, '_pg_srcset_cms_push_error');

                return $link;
            }

            if ($is_rest_article) {
                $existing = (string) (get_post_meta($post_id, 'pg_link_cms', true) ?: get_post_meta($post_id, 'pg_handle_push_cms_auto_link', true));
                if ($existing !== '') {
                    delete_post_meta($post_id, '_pg_srcset_cms_push_error');
                    return $existing;
                }
            }

            $link = $this->send_webhook($partner_id, $this->complete_build_webhook_data($post_id, $partner_id));
            if (is_wp_error($link)) {
                return $link;
            }

            update_post_meta($post_id, 'pg_link_cms', $link);
            if ($is_rest_article) {
                update_post_meta($post_id, 'pg_handle_push_cms_auto_link', $link);
                update_post_meta($post_id, 'pg_handle_push_cms_auto', 2);
                delete_post_meta($post_id, '_pg_srcset_cms_push_error');
            }

            return $link;
        } catch (Throwable $error) {
            return new WP_Error('pg_cms_push_failed', __('Không thể chuẩn bị hoặc đăng bài viết.', 'spg'));
        } finally {
            delete_option($lock);
        }
    }

    private function add_missing_img_title(string $content): string
    {
        return preg_replace_callback(
            '/<img\b([^>]*)>/i',
            function (array $matches): string {
                $attrs = $matches[1];

                // Đã có title rồi → giữ nguyên, không đụng vào
                if (preg_match('/\btitle\s*=/i', $attrs)) {
                    return $matches[0];
                }

                // Lấy giá trị alt (hỗ trợ cả nháy đơn và nháy kép)
                if (!preg_match('/\balt\s*=\s*(["\'])(.*?)\1/i', $attrs, $altMatch)) {
                    return $matches[0]; // không có alt → không có gì để lấy, giữ nguyên
                }

                $altValue = $altMatch[2];
                if ($altValue === '') {
                    return $matches[0]; // alt rỗng → không thêm title rỗng
                }

                $titleValue = esc_attr($altValue);

                return "<img{$attrs} title=\"{$titleValue}\">";
            },
            $content
        );
    }

    private function handle_content_final(string $content): string
    {
        $content = preg_replace(
            '/<figcaption\b([^>]*)>/i',
            '<figcaption$1 style="text-align: center; margin-top: 10px;">',
            $content
        );

        $content = preg_replace(
            '/<figure[^>]*>\s*(<figure[^>]*>.*?<\/figure>)\s*<\/figure>/is',
            '$1',
            $content
        );

        $content = preg_replace(
            '/(<figure[^>]*)\s+style="[^"]*"([^>]*>)/i',
            '$1$2',
            $content
        );

        $content = $this->add_missing_img_title($content);

        return $content;
    }

    private function render_caption_shortcodes(string $content): string
    {
        if (!shortcode_exists('caption')) {
            return $content;
        }

        $pattern = get_shortcode_regex(['caption']);
        $processed = preg_replace_callback(
            "/{$pattern}/s",
            static function (array $matches): string {
                return do_shortcode($matches[0]);
            },
            $content
        );

        return is_string($processed) ? $processed : $content;
    }

    private function protect_shortcodes(string $content, array &$shortcodes, array $tags = []): string
    {
        $pattern = get_shortcode_regex($tags);
        $protected = preg_replace_callback(
            "/{$pattern}/s",
            static function (array $matches) use (&$shortcodes): string {
                $index = count($shortcodes);
                $shortcodes[$index] = $matches[0];
                return "__SPG_SHORTCODE_{$index}__";
            },
            $content
        );

        return is_string($protected) ? $protected : $content;
    }

    private function restore_shortcodes(string $content, array $shortcodes): string
    {
        foreach ($shortcodes as $index => $shortcode) {
            $content = str_replace("__SPG_SHORTCODE_{$index}__", $shortcode, $content);
        }

        return $content;
    }

    private function handle_content(
        int $post_id,
        int $partner_id,
        bool $render_shortcodes = true,
        array $excluded_shortcodes = [],
        bool $render_caption_shortcode = true,
        bool $prepare_image_urls = false
    ): string {
        $content = $this->strip_image_flags(get_post_field('post_content', $post_id, 'raw'));
        $protected_shortcodes = [];
        if ($render_shortcodes) {
            if (!empty($excluded_shortcodes)) {
                $content = $this->protect_shortcodes($content, $protected_shortcodes, $excluded_shortcodes);
            }
            $content = do_shortcode($content);
        } else {
            if ($render_caption_shortcode) {
                $content = $this->render_caption_shortcodes($content);
            }
            $content = $this->protect_shortcodes($content, $protected_shortcodes);
        }
        $content = wpautop($content);

        $partner_id = get_post_meta($post_id, 'pg_partner', true);

        $article_config = $this->get_article_prompt_config_for_post($post_id);
        $upgrade_heading = intval($article_config['article_heading'] ?? get_post_meta($partner_id, 'pg_article_heading', true));
        if ($upgrade_heading > 0) {
            $content = preg_replace_callback(
                '/<(\/?)h([1-6])((?:\s[^>]*)?)>/i',
                function ($matches) use ($upgrade_heading) {
                    $closing   = $matches[1];
                    $level     = (int) $matches[2];
                    $attrs     = $matches[3];
                    $new_level = min(6, $level + $upgrade_heading);
                    return "<{$closing}h{$new_level}{$attrs}>";
                },
                $content
            );
        }

        $format_sapo = $article_config['article_sapo'] ?? get_post_meta($partner_id, 'pg_article_sapo', true);
        if ($format_sapo && $format_sapo !== '0') {
            $tag = preg_replace('/[^a-zA-Z0-9]/', '', $format_sapo);

            if ($tag !== '' && preg_match('/^\s*<p(\s[^>]*)?>/i', $content)) {
                $content = preg_replace('/<p(\s[^>]*)?>/i', "<{$tag}$1>", $content, 1);
                $content = preg_replace('/<\/p>/i', "</{$tag}>", $content, 1);
            }
        }


        if ($prepare_image_urls) {
            $content = $this->prepare_content_image_urls($content);
        }

        $content = $this->apply_sil($partner_id, $post_id, $content);

        return $render_shortcodes && empty($protected_shortcodes)
            ? $content
            : $this->restore_shortcodes($content, $protected_shortcodes);
    }

    private function apply_sil(int $partner_id, int $post_id, string $content): string
    {
        $handler_class = '\\SOCLinkBotAI\\Handle';
        if (!class_exists($handler_class)) {
            error_log('SOCLinkBotAI plugin is unavailable; skipping content link processing.');
            return $content;
        }

        $handler = new $handler_class();
        if (!method_exists($handler, 'changeContent')) {
            error_log('SOCLinkBotAI\\Handle::changeContent is unavailable; skipping content link processing.');
            return $content;
        }

        $processed_content = $handler->changeContent($partner_id, $post_id, $content);
        if (!is_string($processed_content)) {
            error_log('SOCLinkBotAI\\Handle::changeContent returned a non-string value; keeping original content.');
            return $content;
        }


        return $processed_content;
    }

    private function encode_image_url(string $url): string
    {
        return preg_replace_callback('/[^\x00-\x7F]+/', static fn(array $match): string => rawurlencode($match[0]), $url);
    }

    private function restore_attachment_image_url(string $src, int $attachment_id): string
    {
        $attachment_url = wp_get_attachment_url($attachment_id);
        if (!$attachment_url) {
            return $src;
        }

        $src_path = wp_parse_url($src, PHP_URL_PATH);
        $attachment_path = wp_parse_url($attachment_url, PHP_URL_PATH);
        if (!$src_path || !$attachment_path) {
            return $src;
        }

        $src_file = rawurldecode($src_path);
        $attachment_file = rawurldecode($attachment_path);
        // Match legacy path variants while preserving the exact path from WordPress.
        $normalize = static fn(string $path): string => preg_replace('~/+~', '/', str_replace(['–', '—'], '-', $path));
        if ($src_file === $attachment_file || $normalize($src_file) !== $normalize($attachment_file)) {
            return $src;
        }

        $path_end = strcspn($src, '?#');
        return substr($src, 0, $path_end - strlen($src_path)) . $attachment_path . substr($src, $path_end);
    }

    private function prepare_output_content(int $post_id, int $partner_id): string
    {
        $content = $this->handle_content($post_id, $partner_id, false, prepare_image_urls: true);
        $content = $this->handle_content_final($content);
        return $this->prepare_content_image_urls($content);
    }

    private function prepare_content_image_urls(string $content): string
    {
        if (!class_exists('WP_HTML_Tag_Processor')) {
            return $content;
        }

        $html = new WP_HTML_Tag_Processor($content);
        while ($html->next_tag()) {
            $attributes = match ($html->get_tag()) {
                'IMG' => ['src', 'srcset'],
                'SOURCE' => ['srcset'],
                default => [],
            };
            foreach ($attributes as $attribute) {
                $value = $html->get_attribute($attribute);
                if (!is_string($value)) {
                    continue;
                }
                if ($attribute === 'src' && !preg_match('~^(?:https?://|/)~i', $value)) {
                    continue;
                }

                $url = $value;
                $class = $attribute === 'src' ? $html->get_attribute('class') : null;
                if (is_string($class) && preg_match('/(?:^|\s)wp-image-([1-9][0-9]*)(?=\s|$)/', $class, $match)) {
                    $attachment_id = (int) $match[1];
                    $url = $this->restore_attachment_image_url($value, $attachment_id);
                    if ($url !== $value && $html->get_attribute('srcset') !== null) {
                        $srcset = wp_get_attachment_image_srcset($attachment_id, 'full');
                        if ($srcset) {
                            $html->set_attribute('srcset', $this->encode_image_url($srcset));
                        } else {
                            $html->remove_attribute('srcset');
                        }
                    }
                }

                $encoded = $this->encode_image_url($url);
                if ($encoded !== $value) {
                    $html->set_attribute($attribute, $encoded);
                }
            }
        }

        return $html->get_updated_html();
    }

    /**
     * Đọc post fields + ACF sub-fields để build payload gửi webhook.
     */
    private function complete_build_webhook_data(int $post_id, int $partner_id): array
    {
        $content = $this->prepare_output_content($post_id, $partner_id);

        $thumbnail = get_the_post_thumbnail_url($post_id, 'full');
        if ($thumbnail) {
            $thumbnail = $this->encode_image_url($thumbnail);
        }

        $keywords = get_post_meta($post_id, 'rank_math_focus_keyword', true);

        $audio_id = (int) get_post_meta($post_id, 'pg_post_audio', true);
        $audio_item = [];

        if ($audio_id) {
            $mime = get_post_mime_type($audio_id);
            $linked_audio_id = (int) get_post_meta($post_id, '_pg_srcset_linked_audio_id', true);
            $imported_audio = (string) get_post_meta($audio_id, '_pg_srcset_import_field', true) === 'audio';
            if (
                $mime === 'audio/wav'
                || $mime === 'audio/x-wav'
                || (($audio_id === $linked_audio_id || $imported_audio) && str_starts_with((string) $mime, 'audio/'))
            ) {
                $url = wp_get_attachment_url($audio_id);
                if ($url) {
                    $audio_item = [
                        'title' => get_the_title($audio_id),
                        'url' => $url,
                    ];
                }
            }
        }

        $video_id = (int) get_post_meta($post_id, 'pg_generate_video_merged_id', true);
        $video_url = $video_id ? wp_get_attachment_url($video_id) : '';
        if (!$video_url) {
            $video_id = (int) get_post_meta($post_id, 'pg_post_video', true);
            $video_url = $video_id ? wp_get_attachment_url($video_id) : '';
        }
        if (!$video_url) {
            $video_ids = get_post_meta($post_id, 'pg_generate_video_attachment_ids', true);
            $video_urls = [];
            foreach (is_array($video_ids) ? $video_ids : [] as $attachment_id) {
                $url = wp_get_attachment_url((int) $attachment_id);
                if ($url) {
                    $video_urls[] = $url;
                }
            }
            $video_url = count($video_urls) === 1 ? $video_urls[0] : $video_urls;
        }

        $gallery = get_post_meta($post_id, 'pg_post_gallery', true);
        if (!empty($gallery)) {
            $_gallery = [];
            foreach ($gallery as $attachment_id) {
                $url = wp_get_attachment_url($attachment_id);
                $_gallery[] = [
                    'title' => get_the_title($attachment_id),
                    'url' => $url ? $this->encode_image_url($url) : $url,
                ];
            }
        } else {
            $_gallery = [];
        }

        $terms = get_the_terms($post_id, 'post_generation_item_cat');
        $category = '';
        if ($terms && !is_wp_error($terms)) {
            $categories = [];
            foreach ($terms as $term) {
                $categories[] = $term->name;
            }
            $category = implode(',', $categories);
        }

        $fields = [
            'pg_field_category' => ['name' => 'category', 'value' => $category],
            'pg_field_post_id' => ['name' => 'post_id', 'value' => $post_id],
            'pg_field_title' => ['name' => 'post_title', 'value' => get_post_field('post_title', $post_id, 'raw')],
            'pg_field_slug' => ['name' => 'post_name', 'value' => $this->output_slug($post_id)],
            'pg_field_description' => ['name' => 'post_content', 'value' => $content],
            'pg_field_meta_title' => ['name' => 'meta_title', 'value' => get_post_meta($post_id, 'rank_math_title', true)],
            'pg_field_meta_description' => ['name' => 'meta_description', 'value' => get_post_meta($post_id, 'rank_math_description', true)],
            'pg_field_meta_keywords' => ['name' => 'meta_keywords', 'value' => $keywords],
            'pg_field_audio' => ['name' => 'audio', 'value' => $audio_item],
            'pg_field_gallery' => ['name' => 'gallery', 'value' => $_gallery],
            'pg_field_thumbnail' => ['name' => 'post_thumbnail', 'value' => $thumbnail],
            'pg_field_video' => ['name' => 'video', 'value' => $video_url],
        ];

        $partner_fields = get_post_meta($partner_id, 'pg_fields', true);
        $partner_fields = is_array($partner_fields) ? $partner_fields : [];
        $send_post_id = !empty($partner_fields['pg_field_send_post_id']);

        foreach ($fields as $field_key => &$field) {
            $override = trim((string) ($partner_fields[$field_key] ?? ''));
            if ($override !== '') {
                $field['name'] = $override;
            }
            if ($field_key === 'pg_field_post_id' && !$send_post_id) {
                $field['name'] = '';
            }
            if ($field_key === 'pg_field_audio' && !$audio_item) {
                $field['name'] = '';
            }
        }
        unset($field);

        // Send all configured fields, including values that are currently empty.
        $payload = [];
        foreach ($fields as ['name' => $name, 'value' => $value]) {
            if ($name !== '') {
                $payload[$name] = $value;
            }
        }

        // error_log('Webhook Payload: ' . json_encode($payload));
        return $payload;
    }


    // ─────────────────────────────────────────────────────────────────────────────
    // send_webhook
    // ─────────────────────────────────────────────────────────────────────────────

    private function send_webhook(int $partner_id, array $data): string|WP_Error
    {
        if (!$partner_id || empty($data)) {
            return new WP_Error('pg_cms_webhook_payload', __('Không có dữ liệu để đẩy sang CMS.', 'spg'));
        }

        $url = get_post_meta($partner_id, 'pg_webhook', true);
        if (!$url) {
            return new WP_Error('pg_cms_webhook_missing', __('Đối tác chưa cấu hình URL webhook CMS.', 'spg'));
        }

        $headers = ['Content-Type: application/json'];

        while ($this->spg_have_rows('pg_webhook_header', $partner_id)) {
            $this->spg_the_row();
            $value = trim((string) $this->spg_get_sub_field('pg_webhook_header_value'));
            if ($value !== '') {
                $headers[] = $value;
            }
        }
        $payload = wp_json_encode($data);
        if ($payload === false) {
            return new WP_Error('pg_cms_webhook_payload', __('Không thể mã hóa dữ liệu bài viết để gửi sang CMS.', 'spg'));
        }

        $result = $this->call_curl($url, $headers, $payload, 30);

        if (!$result['success']) {
            $code = $result['http_code'];
            $message = $code > 0
                ? sprintf(__('CMS đối tác trả về HTTP %d.', 'spg'), $code)
                : __('Không kết nối được tới webhook CMS của đối tác.', 'spg');
            return new WP_Error('pg_cms_webhook_failed', $message);
        }

        $decoded = json_decode((string) $result['response'], true);

        $link = is_string($decoded['link_cms'] ?? null) ? trim($decoded['link_cms']) : '';
        return $link !== '' ? $link : new WP_Error('pg_cms_webhook_missing_link', __('CMS đã phản hồi nhưng không trả về link_cms.', 'spg'));
    }

    private function call_curl(string $url, array $headers, string $payload, int $timeout = 60): array
    {
        $ch = curl_init();

        $options = [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => $timeout,
        ];
        curl_setopt_array($ch, $options);

        $response  = curl_exec($ch);               // false nếu curl_exec thất bại
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);                           // chỉ đóng 1 lần, sau khi lấy hết dữ liệu cần

        $success = $curlErrno === 0 && $httpCode >= 200 && $httpCode < 300;

        return [
            'success'    => $success,
            'response'   => $response,
            'http_code'  => $httpCode,
            'curl_errno' => $curlErrno,
            'curl_error' => $curlError,
            // caller (generate_audio_AI) đọc $request['error']
            'error'      => $curlErrno !== 0 ? $curlError : ($success ? '' : 'HTTP ' . $httpCode),
        ];
    }


    // ─────────────────────────────────────────────────────────────────────────────
    // handle_gemini_json
    // ─────────────────────────────────────────────────────────────────────────────

    public function handle_gemini_json(string $content): array|string|null
    {
        // Thử parse thẳng trước
        $decoded = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        // Tách block ```json ... ```
        $normalised = str_replace("```json\n", '```json ', $content);
        if (preg_match('/```json\s*(.*?)```/is', $normalised, $m)) {
            $decoded = json_decode($m[1], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }

            // Aggressive clean: xóa fence, ép thành single-line
            $json = preg_replace('/^```(json)?|```$/m', '', $normalised);
            $json = trim(str_replace(['  ', "\n"], ['', ''], $json), "'\"");
            $json = str_replace('\\"', '\"', $json);

            $decoded = json_decode($json, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }

            $decoded = json_decode(stripcslashes($json), true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        // Có lời dẫn trước hoặc sau JSON, hoặc JSON lỗi nhẹ.
        $length = strcspn($content, '{[');
        $end = max((int) strrpos($content, '}'), (int) strrpos($content, ']'));
        if ($end > $length) {
            $json = substr($content, $length, $end - $length + 1);
            foreach ([$json, $this->repair_json($json)] as $candidate) {
                $decoded = json_decode($candidate, true);
                // Bỏ qua những thứ như [1] trong văn bản thường.
                if (is_array($decoded) && (!array_is_list($decoded) || is_array($decoded[0] ?? null))) {
                    return $decoded;
                }
            }
        }

        return [];
    }

    /** Sửa lỗi JSON hay gặp của AI: nháy kép và xuống dòng trong chuỗi, dấu \ và dấu phẩy thừa. */
    private function repair_json(string $json): string
    {
        $result = '';
        $in_string = false;
        $open = []; // Các { [ đang mở.
        for ($i = 0, $length = strlen($json); $i < $length; $i++) {
            $char = $json[$i];
            if (!$in_string) {
                if ($char === ',' && preg_match('/\G\s*[}\]]/', $json, $match, 0, $i + 1)) {
                    continue;
                }
                if ($char === '{' || $char === '[') {
                    $open[] = $char;
                } elseif ($char === '}' || $char === ']') {
                    array_pop($open);
                }
                $in_string = $char === '"';
                $result .= $char;
            } elseif ($char === '\\') {
                $next = $json[++$i] ?? '';
                $result .= $next !== '' && str_contains('"\\/bfnrtu', $next) ? '\\' . $next : $next;
            } elseif ($char === '"') {
                // Nháy kết thúc chuỗi luôn đứng trước : } ] hoặc dấu phẩy rồi tới khoá (trong object) hay giá trị (trong mảng) tiếp theo.
                $next = end($open) === '{' ? '"\w+"\s*:' : '["{\[]|-?\d|true\b|false\b|null\b';
                $closes = preg_match('/\G\s*(?:[:}\]]|,\s*(?:[}\]]|' . $next . ')|$)/', $json, $match, 0, $i + 1) === 1;
                $in_string = !$closes;
                $result .= $closes ? '"' : '\\"';
            } else {
                $result .= ["\n" => '\n', "\r" => '', "\t" => '\t'][$char] ?? $char;
            }
        }

        return $result;
    }


    // ─────────────────────────────────────────────────────────────────────────────
    // handle_url  — chuẩn hoá Google Drive URL
    // ─────────────────────────────────────────────────────────────────────────────

    public function handle_url(string $url): string
    {
        if (strpos($url, 'drive.google.com') === false) {
            return $url;
        }

        $patterns = [
            '/\/file\/d\/([a-zA-Z0-9_-]+)/',       // /file/d/{ID}/view
            '/\/folders\/([a-zA-Z0-9_-]+)/',        // /folders/{ID}
            '/[?&]id=([a-zA-Z0-9_-]+)/',            // ?id={ID} hoặc &id={ID}
            '/\/open\?id=([a-zA-Z0-9_-]+)/',        // /open?id={ID}
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $m)) {
                return 'https://drive.google.com/uc?export=view&id=' . $m[1];
            }
        }

        return $url;
    }


    // ─────────────────────────────────────────────────────────────────────────────
    // convert_heic_to_jpg
    // ─────────────────────────────────────────────────────────────────────────────

    public function convert_heic_to_jpg(string $heic_path): string|false
    {
        $jpg_path = preg_replace('/\.heic$/i', '.jpg', $heic_path);

        try {
            $imagick = new Imagick();
            $imagick->readImage($heic_path);
            $imagick->setImageFormat('jpeg');
            $imagick->setImageCompressionQuality(95);
            $imagick->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $imagick->writeImage($jpg_path);
            $imagick->clear();
            $imagick->destroy();

            return $jpg_path;
        } catch (ImagickException $e) {
            error_log('HEIC convert error: ' . $e->getMessage());
            return false;
        }
    }


    // ─────────────────────────────────────────────────────────────────────────────
    // detect_mime_from_binary
    // ─────────────────────────────────────────────────────────────────────────────

    public function detect_mime_from_binary(string $binary_data): string
    {
        // Magic-byte signatures cho các định dạng ảnh phổ biến
        $signatures = [
            'image/jpeg' => ["\xFF\xD8\xFF"],
            'image/png' => ["\x89\x50\x4E\x47\x0D\x0A\x1A\x0A"],
            'image/gif' => ["\x47\x49\x46\x38\x37\x61", "\x47\x49\x46\x38\x39\x61"],
            'image/webp' => ["\x52\x49\x46\x46"],
            'image/heic' => [
                "\x00\x00\x00\x18\x66\x74\x79\x70\x68\x65\x69\x63",
                "\x00\x00\x00\x1C\x66\x74\x79\x70\x68\x65\x69\x63",
            ],
            'image/heif' => ["\x00\x00\x00\x18\x66\x74\x79\x70\x6D\x69\x66\x31"],
        ];

        foreach ($signatures as $mime => $patterns) {
            foreach ($patterns as $pattern) {
                if (str_starts_with($binary_data, $pattern)) {
                    return $mime;
                }
            }
        }

        // Fallback: Fileinfo extension
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_buffer($finfo, $binary_data);
            finfo_close($finfo);
            return $mime ?: 'application/octet-stream';
        }

        return 'application/octet-stream';
    }

    public function handle_url_to_image(string $url, bool $bypass = false): array
    {
        $response = wp_remote_get($this->handle_url($url), [
            'timeout' => 30,
            'redirection' => 10,
            'sslverify' => false,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);

        if (is_wp_error($response)) {
            return [];
        }

        $mime_type = strtok(trim(wp_remote_retrieve_header($response, 'content-type')), ';');
        $binary_data = wp_remote_retrieve_body($response);

        // Fallback MIME detection từ magic bytes
        if (!$mime_type || $mime_type === 'application/octet-stream') {
            $mime_type = $this->detect_mime_from_binary($binary_data);
        }

        if (!$bypass && !in_array($mime_type, self::ALLOWED_IMAGE_MIMES, true)) {
            return [];
        }

        $base64 = base64_encode($binary_data);
        if (!$base64) {
            return [];
        }

        return ['mimeType' => $mime_type, 'data' => $base64];
    }


    // ─────────────────────────────────────────────────────────────────────────────
    // save_base_image
    // ─────────────────────────────────────────────────────────────────────────────

    public function save_base_image(array $image_data, int $post_id, string|array|null $options = null, bool $allowResize = true, string $image_context = 'post'): array|false
    {
        $binary_data = base64_decode($image_data['data']);
        if (!$binary_data) {
            error_log("save_base_image [{$post_id}]: base64_decode thất bại");
            return false;
        }

        $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));
        $max_width = intval($this->get_scoped_image_setting('pg_image_size_width', $partner_id, $image_context));

        if (is_array($options)) {
            $name = isset($options['filename']) ? $options['filename'] : '';
            $caption = isset($options['caption']) ? $options['caption'] : '';
            if ($name) {
                if (!$caption && $caption !== false) {
                    $caption = $name;
                }
            } elseif ($caption) {
                $name = $caption;
            }
        } else {
            $name = $options;
            $caption = $options;
        }

        $mime_type = $image_data['mimeType'];
        $ext = $mime_type === 'image/jpeg' ? 'jpg' : strtolower(explode('/', $mime_type)[1]);
        $name = $name && trim($name) ? $name : get_the_title($post_id);
        $name = strtolower(remove_accents($name));
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', $name), '-');
        $filename = ($name !== '' ? $name : 'image-' . $post_id) . '.' . $ext;

        $filter = static function (array $dirs) use ($partner_id): array {
            $subdir = trim(preg_replace('#/+#', '/', $dirs['subdir']), '/');
            $dirs['subdir'] = '/partners/' . $partner_id . ($subdir !== '' ? '/' . $subdir : '');
            $dirs['path']   = rtrim($dirs['basedir'], '/\\') . $dirs['subdir'];
            $dirs['url']    = rtrim($dirs['baseurl'], '/') . $dirs['subdir'];
            return $dirs;
        };

        add_filter('upload_dir', $filter);
        $upload = wp_upload_bits($filename, null, $binary_data);
        remove_filter('upload_dir', $filter);
        if ($upload['error']) {
            error_log("save_base_image [{$post_id}] wp_upload_bits: " . $upload['error']);
            return false;
        }

        if ($max_width > 0 && $allowResize) {
            $editor = wp_get_image_editor($upload['file']);

            if (is_wp_error($editor)) {
                error_log("save_base_image [{$post_id}] wp_get_image_editor: " . $editor->get_error_message());
            } else {
                $size = $editor->get_size();

                // Chỉ resize khi ảnh gốc LỚN HƠN max_width, tránh phóng to ảnh nhỏ gây vỡ nét
                if ($size && $size['width'] > $max_width) {
                    $resized = $editor->resize($max_width, null, false); // null height = tự scale theo tỉ lệ, false = không crop

                    if (is_wp_error($resized)) {
                        error_log("save_base_image [{$post_id}] resize: " . $resized->get_error_message());
                    } else {
                        $saved = $editor->save($upload['file']); // ghi đè đúng file gốc, giữ nguyên path/url

                        if (is_wp_error($saved)) {
                            error_log("save_base_image [{$post_id}] editor save: " . $saved->get_error_message());
                        }
                    }
                }
            }
        }

        $attachment_id = wp_insert_attachment([
            'post_mime_type' => $mime_type,
            'post_title' => $caption,
            'post_content' => $caption,
            'post_excerpt' => $caption,
            'post_status' => 'inherit',
            'post_parent' => $post_id,
        ], $upload['file'], $post_id);

        if (is_wp_error($attachment_id)) {
            error_log("save_base_image [{$post_id}] wp_insert_attachment: " . $attachment_id->get_error_message());
            return false;
        }

        update_post_meta($attachment_id, '_wp_attachment_image_alt', $caption);
        update_post_meta($attachment_id, 'pg_partner', $partner_id);

        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata(
            $attachment_id,
            wp_generate_attachment_metadata($attachment_id, $upload['file'])
        );

        return ['id' => $attachment_id, 'url' => $upload['url']];
    }

    public function render_filtered_item_cat_metabox($post)
    {
        $partner_value = get_post_meta($post->ID, 'pg_partner', true);

        wp_nonce_field('pg_item_cat_save', 'pg_item_cat_nonce');

        if ('' === $partner_value) {
            echo '<p>';
            _e('Bài viết chưa có giá trị pg_partner.', 'spg');
            echo '</p>';
            return;
        }

        $matched_terms = get_terms([
            'taxonomy'   => 'post_generation_item_cat',
            'hide_empty' => false,
            'meta_query' => [
                [
                    'key'   => 'pg_partner',
                    'value' => $partner_value,
                ],
            ],
        ]);

        if (is_wp_error($matched_terms) || empty($matched_terms)) {
            echo '<p>';
            _e('Không tìm thấy chuyên mục phù hợp.', 'spg');
            echo '</p>';
            return;
        }

        $selected = wp_get_object_terms($post->ID, 'post_generation_item_cat', ['fields' => 'ids']);

        echo '<ul style="margin:0;">';
        foreach ($matched_terms as $term) {
            printf(
                '<li><label><input type="checkbox" name="post_generation_item_cat_terms[]" value="%1$d" %2$s /> %3$s</label></li>',
                $term->term_id,
                checked(in_array($term->term_id, $selected, true), true, false),
                esc_html($term->name)
            );
        }
        echo '</ul>';
    }

    public function register_check_list_result_meta_box(): void
    {
        add_meta_box(
            'soc_check_list_result',
            __('Check List Result', 'spg'),
            [$this, 'check_list_result_meta_box'],
            'post_generation_item',
            'normal',
            'high'
        );
    }

    public function check_list_result_meta_box($post)
    {
        $raw = get_post_meta($post->ID, 'pg_check_list_result', true);
        if (empty($raw)) {
            echo '<p>' . (get_post_meta($post->ID, 'pg_check_list_error', true)
                ? esc_html__('AI đã chấm nhưng trả kết quả sai định dạng nên không lưu được. Nội dung bài không bị ảnh hưởng. Hãy bấm chấm lại.', 'spg')
                : esc_html__('Chưa có dữ liệu.', 'spg')) . '</p>';
            if (
                $this->article_has_content($post->ID)
                && (int) get_post_meta($post->ID, 'pg_crawl_status', true) !== 1
                && !empty($this->get_article_prompt_config_for_post($post->ID)['qc_check_list'])
            ) {
                echo '<p><button type="button" id="pg-recheck-btn" class="button button-primary" data-post-id="' . (int) $post->ID . '">' . esc_html__('Chấm checklist', 'spg') . '</button>'
                    . '<span id="pg-recheck-status" style="margin-left:12px;font-size:13px;color:#666;"></span></p>';
            }
            return;
        }

        $data = is_array($raw) ? $raw : maybe_unserialize($raw);
        // var_dump('<pre>', $data, '</pre>');
        if (empty($data['nhom'])) {
            echo '<p>';
            _e('Dữ liệu không hợp lệ.', 'spg');
            echo '</p>';
            return;
        }

        // $group_colors = ['A' => '#e8f4fd', 'B' => '#f0fdf4', 'C' => '#fff7ed'];

        foreach ($data['nhom'] as $nhom) {
            $color = '#fff7ed';
            echo '<div style="margin-bottom:24px;">';
            echo '<h3 style="background:' . $color . ';padding:8px 12px;border-left:4px solid #2271b1;margin:0 0 8px;">';
            _e('Nhóm', 'spg');
            echo ' ' . esc_html($nhom['id']) . ' — ' . esc_html($nhom['ten']);
            echo '</h3>';
            echo '<table style="width:100%;border-collapse:collapse;font-size:13px;">';
            echo '<thead><tr style="background:#f1f1f1;">';
            echo '<th style="padding:6px 10px;border:1px solid #ddd;width:30px">#</th>';
            echo '<th style="padding:6px 10px;border:1px solid #ddd;width:100px">';
            _e('Tiêu chí', 'spg');
            echo '</th>';
            echo '<th style="padding:6px 10px;border:1px solid #ddd;width:180px">';
            _e('Mô tả', 'spg');
            echo '</th>';
            echo '<th style="padding:6px 10px;border:1px solid #ddd;width:60px;text-align:center">';
            _e('Đạt', 'spg');
            echo '</th>';
            echo '<th style="padding:6px 10px;border:1px solid #ddd;">';
            _e('Lý do', 'spg');
            echo '</th>';
            echo '</tr></thead><tbody>';

            foreach ($nhom['tieu_chi'] as $tc) {
                $lydo = wpautop($this->handle_reason_checklist($tc['ly_do'], true));
                $dat = $tc['dat'];
                if (is_string($dat) && $dat == 'KHONG_AP_DUNG') {
                    $badge = '<span style="background:#d97706;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;">⚠</span>';
                    $row_bg = '#fffbeb';
                } elseif ($dat == 'DAT' || (is_bool($dat) && $dat)) {
                    $badge = '<span style="background:#16a34a;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;">✓</span>';
                    $row_bg = '#f0fdf4';
                } else {
                    $badge = '<span style="background:#dc2626;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;">✗</span>';
                    $row_bg = '#fff5f5';
                }

                echo '<tr style="background:' . $row_bg . ';">';
                echo '<td style="padding:6px 10px;border:1px solid #ddd;text-align:center">' . (int) $tc['index'] . '</td>';
                echo '<td style="padding:6px 10px;border:1px solid #ddd;font-weight:600">' . esc_html($tc['ten']) . '</td>';
                echo '<td style="padding:6px 10px;border:1px solid #ddd;">' . esc_html($tc['mo_ta']) . '</td>';
                echo '<td style="padding:6px 10px;border:1px solid #ddd;text-align:center">' . $badge . '</td>';
                echo '<td style="padding:6px 10px;border:1px solid #ddd;color:#444">' . $lydo . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table></div>';
        }

        $post_id = $post->ID;
        echo '<div style="margin-top:16px;">';
        echo '<button type="button" id="pg-recheck-btn" class="button button-primary" data-post-id="' . $post_id . '">';
        _e('🔄 Re-check tiêu chí chưa đạt', 'spg');
        echo '</button>';
        echo '<span id="pg-recheck-status" style="margin-left:12px;font-size:13px;color:#666;"></span>';
        echo '</div>';
    }

    private function check_post_available(int $post_id): bool
    {
        $status = get_post_status($post_id);
        return $status !== false && $status !== 'trash';
    }

    public static function convertString(string $string): string
    {
        $string = htmlspecialchars_decode($string);
        $string = html_entity_decode($string);

        if (class_exists('Normalizer')) {
            $string = Normalizer::normalize($string, Normalizer::FORM_C);
        }

        // BOM, zero-width space, invisible chars
        $string = preg_replace('/^\xEF\xBB\xBF/', '', $string);
        $string = str_replace("\u{200B}", '', $string);
        $string = preg_replace('/\p{Cf}/u', '', $string);
        $string = preg_replace('/\p{Cc}/u', '', $string);

        return $string;
    }

    public function e_render_field(array $args, int $layout = 0)
    {
        echo $this->render_field($args, $layout);
    }

    public function render_field(array $args, int $layout = 0): string
    {
        if (!$this->spg_user_can_field($args)) {
            return '';
        }

        $wp_data_value = isset($args['default']) ? $args['default'] : '';
        $is_required   = isset($args['required']) && $args['required'] === true;
        $type          = isset($args['type']) ? $args['type'] : '';

        if ((!isset($args['name']) || !$args['name']) && isset($args['id']) && $args['id']) {
            $args['name'] = $args['id'];
        }
        if ((!isset($args['id']) || !$args['id']) && isset($args['name']) && $args['name']) {
            $args['id'] = $args['name'];
        }

        $id   = isset($args['id']) ? esc_attr($args['id']) : '';
        $name = isset($args['name']) ? $args['name'] : '';
        $textarea_rows = isset($args['rows']) ? abs($args['rows']) : 5;
        $input_min = isset($args['min']) ? $args['min'] : '';
        $input_step = isset($args['step']) ? $args['step'] : '';

        $input_class = 'spg-meta-box-main-field ' . $id;
        if ($is_required) {
            $input_class .= ' spg-meta-box-required';
        }
        $readonly = isset($args['readonly']) ? $args['readonly'] : '';
        $placeholder = isset($args['placeholder']) ? $args['placeholder'] : '';

        $render = '';

        switch ($type) {
            case 'text':
            case 'number':
            case 'email':
            case 'tel':
            case 'date':
            case 'time':
            case 'search':
            case 'hidden':
                $value = $wp_data_value;
                $addon = '';
                if (isset($input_step)) {
                    $addon .= ' step="' . $input_step . '"';
                }
                if ($input_min) {
                    $addon .= ' min="' . $input_min . '"';
                }
                if ($readonly) {
                    $addon .= ' readonly="true"';
                }
                if ($placeholder) {
                    $addon .= ' placeholder="' . $placeholder . '"';
                }
                $render .= '<input type="' . esc_attr($type) . '" id="' . $id . '" class="' . esc_attr($input_class) . '" name="' . $name . '" value="' . esc_attr($value) . '"' . $addon . '/>';
                break;

            // Khoá API: ô luôn trống, bản che nằm ở placeholder, key thật không có trong mã nguồn HTML.
            // new-password: để trình duyệt không tự điền mật khẩu đăng nhập vào rồi bị lưu thành key.
            case 'password':
                $masked = $this->mask_secret((string) $wp_data_value);
                $render .= '<input type="password" id="' . $id . '" class="' . esc_attr($input_class) . '" name="' . esc_attr($name) . '" value="" placeholder="' . esc_attr($masked !== '' ? $masked : $placeholder) . '" autocomplete="new-password"' . ($readonly ? ' readonly="true"' : '') . '/>';
                if ($masked !== '') {
                    $render .= ' <button type="button" class="button spg-secret-clear" data-undo="' . esc_attr__('Hoàn tác', 'spg') . '" data-pending="' . esc_attr__('Key sẽ bị xoá khi bấm Cập nhật', 'spg') . '">' . esc_html__('Xoá key', 'spg') . '</button>'
                        . '<input type="hidden" name="pg_clear_secrets[]" value="' . esc_attr($name) . '" disabled />'
                        . '<p class="description">' . esc_html__('Đã lưu key. Để trống nếu không đổi, dán key mới để thay.', 'spg') . '</p>';
                }
                break;

            case 'true/false':
                $value   = $wp_data_value;
                $checked = in_array($value, [true, 'true', '1', 1], true) ? 'checked' : '';
                $render .= '<label class="spg-switch">';
                $render .= '<input type="checkbox" role="switch" id="' . $id . '" class="' . esc_attr($input_class) . '" name="' . $name . '" value="1" ' . $checked . ' />';
                $render .= '<span class="spg-switch-track"></span>';
                $render .= '</label>';
                break;

            case 'checkbox':
                $selected    = is_array($wp_data_value) ? array_map('strval', $wp_data_value) : [];
                $group_class = 'spg-checkbox-group' . ($is_required ? ' spg-meta-box-required' : '');
                $render .= '<div class="' . esc_attr($group_class) . '" data-name="' . $name . '">';
                foreach ($args['options'] as $key => $option_label) {
                    $checked = in_array((string) $key, $selected, true) ? 'checked' : '';
                    $render .= '<label class="spg-checkbox-group-item">';
                    $render .= '<input type="checkbox" name="' . $name . '[]" value="' . esc_attr($key) . '" ' . $checked . ' /> ';
                    $render .= esc_html($option_label);
                    $render .= '</label>';
                }
                $render .= '</div>';
                break;

            case 'radio':
                $value       = $wp_data_value;
                $group_class = 'spg-radio-group' . ($is_required ? ' spg-meta-box-required' : '');
                $render .= '<div class="' . esc_attr($group_class) . '" data-name="' . $name . '">';
                foreach ($args['options'] as $key => $option_label) {
                    $checked = ((string) $key === (string) $value) ? 'checked' : '';
                    $render .= '<label class="spg-radio-group-item">';
                    $render .= '<input type="radio" name="' . $name . '" value="' . esc_attr($key) . '" ' . $checked . ' /> ';
                    $render .= esc_html($option_label);
                    $render .= '</label>';
                }
                $render .= '</div>';
                break;

            case 'textarea':
                $value = $wp_data_value;
                $render .= '<textarea id="' . $id . '" class="' . esc_attr($input_class) . '" name="' . $name . '" rows="' . $textarea_rows . '">' . $value . '</textarea>';
                break;

            case 'group':
                $fields = isset($args['fields']) && is_array($args['fields']) ? $args['fields'] : [];
                $values = is_array($wp_data_value) ? $wp_data_value : [];
                $render .= '<div class="spg-meta-box-group-fields">';
                foreach ($fields as $field_key => $field) {
                    if (!is_array($field) || !$this->spg_user_can_field($field)) {
                        continue;
                    }

                    $field_name = isset($field['name']) && $field['name'] !== ''
                        ? (string) $field['name']
                        : (string) $field_key;
                    $field_id = sanitize_html_class($id . '_' . $field_name);
                    $field_args = array_merge($field, [
                        'id' => $field_id,
                        'name' => $name . '[' . $field_name . ']',
                        'title' => $field['title'] ?? $field_name,
                        'default' => $values[$field_name] ?? ($field['default'] ?? ''),
                    ]);
                    $field_condition_attributes = $this->get_field_condition_attributes($field_args);
                    unset($field_args['condition'], $field_args['condition_action'], $field_args['condition_operator']);
                    $field_condition_style = $field_condition_attributes ? ' style="display:none;"' : '';
                    $render .= '<div class="spg-meta-box-group-field"' . $field_condition_attributes . $field_condition_style . '>';
                    $required_mark = !empty($field['required']) ? ' <span class="spg-meta-box-required-mark">*</span>' : '';
                    $render .= $this->field_label((string) $field_args['title'], $required_mark, $field_id, 'spg-meta-box-group-label');
                    $render .= '<div class="spg-meta-box-group-value">';
                    $render .= $this->render_field($field_args, 2);
                    $render .= '</div></div>';
                }
                $render .= '</div>';
                break;

            case 'repeater':
                $fields = isset($args['fields']) && is_array($args['fields']) ? $args['fields'] : [];
                $rows = is_array($wp_data_value) ? $wp_data_value : [];
                $default_category_field = !empty($args['default_row'])
                    ? (string) ($args['default_category_field'] ?? '')
                    : '';
                $render .= '<div class="spg-repeater">';
                $render .= '<table class="spg-repeater-table"><tbody class="spg-repeater-rows">';
                foreach ($rows as $row_index => $row_values) {
                    if (is_array($row_values)) {
                        $render .= $this->render_repeater_row(
                            $fields,
                            $row_values,
                            $name,
                            $id,
                            (string) $row_index,
                            $default_category_field !== '' && $row_index === 0,
                            $default_category_field
                        );
                    }
                }
                $render .= '</tbody></table>';
                $render .= '<template class="spg-repeater-template">';
                $render .= $this->render_repeater_row($fields, [], $name, $id, '__INDEX__', false, $default_category_field);
                $render .= '</template>';
                $render .= '<button type="button" class="button button-primary spg-repeater-add">' . esc_html__('Add Row', 'spg') . '</button>';
                $render .= '</div>';
                break;

            case 'editor':
                $value = $wp_data_value;
                ob_start();
                $settings = array(
                    'editor_height' => 400,
                    'textarea_rows' => 20,
                    'editor_class'  => $input_class,
                );
                wp_editor($value, $id, $settings);
                $render .= ob_get_contents();
                ob_end_clean();
                break;

            case 'select':
                $value = $wp_data_value;
                $render .= '<select class="spg-select ' . esc_attr($input_class) . '" id="' . $id . '" name="' . $name . '">';
                if (isset($args['null']) && $args['null']) {
                    $render .= '<option value="">' . esc_html($args['null']) . '</option>';
                }
                foreach ($args['options'] as $key => $option_label) {
                    $render .= '<option value="' . esc_attr($key) . '"' . ($key == $value ? ' selected' : '') . '>' . esc_html($option_label) . '</option>';
                }
                $render .= '</select>';
                break;

            case 'upload':
                $value = (int) $wp_data_value;
                $image = $value > 0 ? wp_get_attachment_image($value, 'medium') : '';
                $render .= '<input type="hidden" class="spg-meta-box-upload-value ' . esc_attr($input_class) . '" name="' . $name . '" value="' . $value . '" />';
                $render .= '<div class="spg-meta-box-upload-wrapper' . ($image ? ' show-image' : '') . '">';
                $render .= '<div>
                <a class="spg-meta-box-upload-edit" href="#"><i class="dashicons dashicons-edit-large"></i></a>
                <a class="spg-meta-box-upload-remove" href="#"><i class="dashicons dashicons-no-alt"></i></a>
            </div>';
                if ($image) {
                    $render .= $image;
                }
                $render .= '</div>';
                $render .= '<button type="button" class="spg-meta-box-upload-btn button" data-title="Background">Add Image</button>';
                break;
            case 'media':
                $value = absint($wp_data_value);
                $attachment_url = $value > 0 ? wp_get_attachment_url($value) : false;
                $attachment_name = $value > 0 ? get_the_title($value) : '';
                $attachment_name = $attachment_name !== '' ? $attachment_name : basename((string) $attachment_url);
                $mime_type = isset($args['mime_type']) ? (string) $args['mime_type'] : '';
                $render .= '<input type="hidden" class="spg-meta-box-media-value ' . esc_attr($input_class) . '" name="' . esc_attr($name) . '" value="' . $value . '" />';
                $render .= '<div class="spg-meta-box-media-preview"' . ($attachment_url ? '' : ' style="display:none;"') . '>';
                if ($mime_type === 'audio') {
                    $render .= '<audio class="spg-meta-box-media-player" controls preload="metadata"' . ($attachment_url ? ' src="' . esc_url($attachment_url) . '"' : '') . '></audio>';
                } elseif ($mime_type === 'video') {
                    $render .= '<video class="spg-meta-box-media-player" controls preload="metadata" playsinline' . ($attachment_url ? ' src="' . esc_url($attachment_url) . '"' : '') . '></video>';
                }
                $render .= '<div class="spg-meta-box-media-details">';
                $render .= '<a class="spg-meta-box-media-link" href="' . esc_url($attachment_url ?: '') . '" target="_blank" rel="noopener noreferrer">' . esc_html($attachment_name) . '</a>';
                $render .= '<button type="button" class="button-link spg-meta-box-media-remove">' . esc_html__('Remove', 'spg') . '</button>';
                $render .= '</div>';
                $render .= '</div>';
                $render .= '<button type="button" class="spg-meta-box-media-btn button" data-title="' . esc_attr($args['title'] ?? __('Select media', 'spg')) . '" data-library-type="' . esc_attr($mime_type) . '">' . esc_html($attachment_url ? __('Change media', 'spg') : __('Select media', 'spg')) . '</button>';
                break;
            case 'gallery':
                $gallery_ids = is_array($wp_data_value) ? $wp_data_value : explode(',', (string) $wp_data_value);
                $value = array_values(array_filter(array_map('absint', $gallery_ids)));
                $render .= '<input type="hidden" class="spg-meta-box-gallery-value ' . esc_attr($input_class) . '" name="' . $name . '" value="' . esc_attr(implode(',', $value)) . '" />';
                $render .= '<ul class="spg-meta-box-gallery-wrapper' . (!empty($value) ? ' show-image' : '') . '">';
                foreach ($value as $attachment_id) {
                    $thumb = wp_get_attachment_image($attachment_id, 'thumbnail');
                    if (!$thumb) {
                        continue;
                    }
                    $render .= '<li class="spg-meta-box-gallery-item" data-id="' . esc_attr($attachment_id) . '">';
                    $render .= $thumb;
                    $render .= '<a class="spg-meta-box-gallery-remove" href="#"><i class="dashicons dashicons-no-alt"></i></a>';
                    $render .= '</li>';
                }
                $render .= '</ul>';
                $render .= '<button type="button" class="spg-meta-box-gallery-btn button" data-title="Gallery">Add Images</button>';
                break;
        }

        $render = trim($render);
        if (!$render) {
            return '';
        }

        $title         = isset($args['title']) ? $args['title'] : '';
        $required_mark = $is_required ? ' <span class="spg-meta-box-required-mark">*</span>' : '';
        $condition_attributes = $this->get_field_condition_attributes($args);

        $style = '';
        if ($type == 'hidden') {
            $style .= "display: none;";
        }
        if ($layout == 1) {
            $col_span = $title ? 1 : 2;
            if ($condition_attributes) {
                $style .= "display: none;";
            }
            $html  = '<tr class="spg-meta-box"' . $condition_attributes . ' style="' . $style . '">';
            if ($title) {
                $html .= '<th class="spg-meta-box-label"><label>' . esc_html($title) . $required_mark . '</label></th>';
            }
            $html .= '<td colspan="' . $col_span . '" class="spg-meta-box-' . esc_attr($type) . '">' . $render . '</td>';
            $html .= '</tr>';
        } elseif ($layout == 2) {
            if ($type === 'hidden' || $condition_attributes) {
                $conditional_class = $condition_attributes ? ' class="spg-conditional-field"' : '';
                $html = '<div' . $conditional_class . $condition_attributes . ' style="display:none;">' . $render . '</div>';
            } else {
                $html = $render;
            }
        } else {
            $condition_style = ($type === 'hidden' || $condition_attributes) ? ' style="display:none;"' : '';
            $html  = '<div class="spg-meta-box pg-type-' . esc_attr(str_replace('/', '-', $type)) . '"' . $condition_attributes . $condition_style . '>';
            if ($title) {
                $has_input = in_array($type, ['text', 'number', 'email', 'tel', 'date', 'time', 'search', 'password', 'textarea', 'select', 'true/false'], true);
                $html .= '<div class="spg-meta-box-label">' . $this->field_label((string) $title, $required_mark, $has_input ? (string) ($args['id'] ?? '') : '') . '</div>';
            }
            $html .= '<div class="spg-meta-box-value spg-meta-box-' . esc_attr($type) . '">' . $render . '</div>';
            $html .= '</div>';
        }

        return $html;
    }

    /** AIza****wxyz. Key quá ngắn thì che hết để không lộ phần lớn key. */
    private function mask_secret(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }

        return strlen($secret) < 16 ? '****' : substr($secret, 0, 4) . '****' . substr($secret, -4);
    }

    /** Ô trống là giữ key đang lưu; chỉ gỡ khi đã bấm nút "Xoá key". Key thật không có dấu * nên bản che dán vào cũng bị bỏ qua. */
    private function resolve_posted_secret($posted, $saved, bool $clear): string
    {
        $posted = is_scalar($posted) ? sanitize_text_field(trim((string) $posted)) : '';
        if ($posted !== '' && !str_contains($posted, '*')) {
            return $posted;
        }

        return $clear || !is_string($saved) ? '' : $saved;
    }

    private function render_repeater_row(
        array $fields,
        array $values,
        string $name,
        string $id,
        string $index,
        bool $is_default_row = false,
        string $default_category_field = ''
    ): string {
        $default_class = $is_default_row ? ' spg-repeater-default-row' : '';
        $html = '<tr class="spg-repeater-row' . $default_class . '">';
        $html .= '<td class="spg-repeater-index-cell"><button type="button" class="spg-repeater-drag-handle" aria-label="' . esc_attr__('Drag to reorder row', 'spg') . '"><span class="spg-repeater-row-number"></span></button>';
        if (!$is_default_row) {
            $html .= '<button type="button" class="spg-repeater-remove" aria-label="' . esc_attr__('Remove row', 'spg') . '"><span class="dashicons dashicons-no-alt"></span></button>';
        }
        $html .= '</td>';
        $html .= '<td class="spg-repeater-fields-cell"><div class="spg-repeater-fields">';

        foreach ($fields as $field_key => $field) {
            if (!is_array($field) || !$this->spg_user_can_field($field)) {
                continue;
            }

            $field_name = isset($field['name']) && $field['name'] !== '' ? (string) $field['name'] : (string) $field_key;
            $field_id = sanitize_html_class($id . '_' . $index . '_' . $field_name);
            $field_title = $field['title'] ?? $field_name;
            $input_name = $name . '[' . $index . '][' . $field_name . ']';
            $field_value = array_key_exists($field_name, $values)
                ? $values[$field_name]
                : ($field['default'] ?? '');

            if ($is_default_row && $field_name === $default_category_field) {
                $html .= '<input type="hidden" name="' . esc_attr($input_name) . '" value="" />';
                continue;
            }

            $field_args = array_merge($field, [
                'id' => $field_id,
                'name' => $input_name,
                'default' => $field_value,
            ]);

            $required_mark = !empty($field['required']) ? ' <span class="spg-repeater-required">*</span>' : '';
            $field_condition_attributes = $this->get_field_condition_attributes($field_args);
            $field_condition_style = $field_condition_attributes ? ' style="display:none;"' : '';
            $html .= '<div class="spg-repeater-field"' . $field_condition_attributes . $field_condition_style . '>';
            $html .= $this->field_label((string) $field_title, $required_mark, $field_id, 'spg-repeater-field-label');
            $html .= '<div class="spg-repeater-field-value">' . $this->render_field($field_args, 2) . '</div>';
            $html .= '</div>';
        }

        $html .= '</div></td>';
        $html .= '</tr>';

        return $html;
    }

    private function spg_user_can_field(array $field): bool
    {
        return !isset($field['cap']) || $field['cap'] === '' || current_user_can($field['cap']);
    }

    private function get_field_condition_attributes(array $args): string
    {
        if (!isset($args['condition'])) {
            return '';
        }

        $condition = $args['condition'];
        if (is_string($condition)) {
            $condition = ['field' => $condition];
        }
        if (
            !is_array($condition)
            || (empty($condition['field']) && empty($condition['any']) && empty($condition['all']))
        ) {
            return '';
        }

        $data = $this->normalize_field_condition($condition, $args);

        return ' data-spg-condition="' . esc_attr(wp_json_encode($data)) . '"';
    }

    private function normalize_field_condition(array $condition, array $field_args = []): array
    {
        foreach (['any', 'all'] as $relation) {
            if (isset($condition[$relation]) && is_array($condition[$relation])) {
                $children = [];
                foreach ($condition[$relation] as $child_condition) {
                    if (is_array($child_condition)) {
                        $children[] = $this->normalize_field_condition($child_condition);
                    }
                }

                return [
                    $relation => $children,
                    'action' => in_array($condition['action'] ?? 'show', ['show', 'hide'], true)
                        ? ($condition['action'] ?? 'show')
                        : 'show',
                ];
            }
        }

        $operator = $condition['operator'] ?? ($field_args['condition_operator'] ?? '==');
        $action = $condition['action'] ?? ($field_args['condition_action'] ?? 'show');

        return [
            'field' => (string) ($condition['field'] ?? ''),
            'operator' => in_array($operator, ['==', '!=', 'contains', 'not_contains', 'empty', 'not_empty', 'checked', 'unchecked'], true)
                ? $operator
                : '==',
            'value' => $condition['value'] ?? '',
            'action' => in_array($action, ['show', 'hide'], true) ? $action : 'show',
        ];
    }

    public function render_table_template(string $value, string $title = ''): string
    {
        $col_span = $title ? 1 : 2;
        $html  = '<tr class="spg-meta-box">';
        if ($title) {
            $html .= '<th class="spg-meta-box-label"><label>' . esc_html($title) . '</label></th>';
        }
        $html .= '<td colspan="' . $col_span . '" class="spg-meta-box-value">' . $value . '</td>';
        $html .= '</tr>';
        return $html;
    }

    public function render_template(string $value, string $title = ''): string
    {
        $col_span = $title ? 1 : 2;
        $html  = '<div class="spg-meta-box">';
        if ($title) {
            $html .= '<div class="spg-meta-box-label"><label>' . esc_html($title) . '</label></div>';
        }
        $html .= '<div colspan="' . $col_span . '" class="spg-meta-box-value">' . $value . '</div>';
        $html .= '</div>';
        return $html;
    }
}
