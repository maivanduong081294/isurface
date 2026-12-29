<?php

/**
 * Đưa bài vào quy trình viết tự động: khung nhập liệu, nút "Viết bài tự động" và "Viết lại từ đầu" trên từng bài,
 * thao tác trong danh sách bài, và đọc file CSV.
 */
trait SOCPostGenerationArticleQueueTrait
{
    private bool $saving_article_input = false;

    private function register_article_queue_hooks(): void
    {
        add_action('add_meta_boxes_post_generation_item', [$this, 'register_article_input_meta_box']);
        // Sau save_post mặc định của plugin để danh mục và CPT vừa chọn đã được lưu.
        add_action('save_post', [$this, 'save_article_input'], 20);
        add_filter('wp_insert_post_empty_content', [$this, 'allow_untitled_article'], 10, 2);
        add_action('admin_post_pg_start_article', [$this, 'handle_start_article']);
        add_filter('post_row_actions', [$this, 'article_row_actions'], 10, 2);
        add_action('admin_notices', [$this, 'render_article_notices']);
    }

    // ─── Chạy quy trình ────────────────────────────────────────────────────────

    private function article_has_content(int $post_id): bool
    {
        return trim(wp_strip_all_tags((string) get_post_field('post_content', $post_id, 'raw'))) !== '';
    }

    /** Bài còn trống và không đang chạy thì mới được nhập liệu và viết tự động. */
    private function article_is_writable(int $post_id): bool
    {
        return (int) get_post_meta($post_id, 'pg_crawl_status', true) !== 1
            && !$this->article_has_content($post_id)
            && !get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true)
            && !get_post_meta($post_id, '_pg_srcset_ingested', true);
    }

    /**
     * Kiểm tra dữ liệu rồi đưa bài vào hàng đợi.
     *
     * @param string[]|null $parts Các phần cần viết lại của bài đã có nội dung, xem REWRITE_PARTS. null: viết bài còn trống.
     */
    private function start_article(int $post_id, ?array $parts = null): bool|WP_Error
    {
        $rewrite = $parts !== null;
        $with_content = !$rewrite || in_array('content', $parts, true);
        if (get_post_type($post_id) !== 'post_generation_item') {
            return new WP_Error('pg_invalid_article', __('Không tìm thấy bài viết.', 'spg'));
        }
        if ((int) get_post_meta($post_id, 'pg_crawl_status', true) === 1) {
            return new WP_Error('pg_article_running', __('Bài đang được viết.', 'spg'));
        }
        $rewrite_error = $rewrite ? $this->rewrite_error($post_id, $parts) : null;
        if ($rewrite_error) {
            return $rewrite_error;
        }
        if (!$this->article_is_writable($post_id) && !($rewrite && $this->article_is_rewritable($post_id))) {
            return new WP_Error('pg_article_has_content', __('Bài đã có nội dung nên không viết tự động để tránh ghi đè.', 'spg'));
        }
        if (!in_array(get_post_status($post_id), ['draft', 'private', 'publish'], true)) {
            return new WP_Error('pg_article_status', __('Bài phải ở trạng thái Bản nháp, Riêng tư hoặc Đã xuất bản.', 'spg'));
        }

        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (!$this->is_valid_partner($partner_id) || !$this->check_post_available($partner_id)) {
            return new WP_Error('pg_config_missing', __('Hãy chọn cấu hình viết bài.', 'spg'));
        }

        $keywords = array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true)));
        if (!$keywords) {
            return new WP_Error('pg_no_keyword', __('Hãy nhập ít nhất một từ khoá.', 'spg'));
        }
        if ($this->get_publish_target($partner_id) === 'site' && !$this->get_item_site_target($post_id)) {
            return new WP_Error('pg_no_post_type', __('Cấu hình không còn loại nội dung (CPT) của bài này.', 'spg'));
        }
        $source_id = $this->get_source_id($post_id);
        $source_error = $source_id && $with_content ? $this->source_error($source_id, (string) get_post_meta($post_id, 'pg_input_outline', true)) : null;
        if ($source_error) {
            return $source_error;
        }
        if ($with_content && !$this->article_prompts_ready($partner_id, $this->get_article_category_for_post($post_id))) {
            return $this->missing_prompt_error();
        }

        // Dữ liệu của lần chạy trước. Kết quả checklist, gallery và audio chỉ bỏ khi nội dung được viết lại.
        $stale = 'pg_crawl_(handle_\w+|interaction_ids|key|insert_image|used_contexts|percent|image_data_\w+)|pg_postitions_ai\w*|pg_handle_(push_cms_auto|manual_mode_image_index)\w*|pg_manual_process_sequence_index\w*|_pg_srcset_cms_push_error|pg_bad_output|pg_article_error|pg_image_positions_failed'
            . ($with_content ? '|pg_analytic_source\w*|pg_check_list_(?:result|error)|pg_gallery_ai_image_\w+|pg_generate_audio\w*|pg_generate_content_(gallery|thumbnail)\w*' : '');
        foreach (array_keys(get_post_meta($post_id)) as $key) {
            if (preg_match("/^({$stale})$/", $key)) {
                delete_post_meta($post_id, $key);
            }
        }
        $this->clear_rewrite_state($post_id);
        delete_transient('spg_ai_rest_' . $post_id);
        delete_transient('spg_step_fails_' . $post_id);
        if ($rewrite) {
            $this->prepare_rewrite($post_id, $parts);
        }

        $title = get_post_field('post_title', $post_id, 'raw');
        if (trim($title) === '') {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_title' => $keywords[0]]));
        }

        $meta = [
            'rank_math_focus_keyword' => $keywords[0],
            'pg_crawl_outline' => (string) get_post_meta($post_id, 'pg_input_outline', true),
            'pg_crawl_images' => (array) (get_post_meta($post_id, 'pg_input_images', true) ?: []),
            'pg_crawl_progress' => 0,
            'pg_crawl_step' => 0,
            'pg_crawl_status' => 1,
        ];
        foreach ($meta as $key => $value) {
            update_post_meta($post_id, $key, wp_slash($value));
        }
        $this->wake_article_queue($partner_id);

        return true;
    }

    private function wake_article_queue(int $partner_id): void
    {
        update_post_meta($partner_id, '_processing', 1);
        $this->soc_add_event('pg_handle_article', [$partner_id], 'pg_schedule_article');
    }

    /** Thiếu prompt outline hoặc prompt viết bài thì quy trình chạy hết mà không sinh ra nội dung. */
    private function article_prompts_ready(int $partner_id, string $category): bool
    {
        $prompts = $this->get_article_prompt_config($partner_id, $category);

        return !empty($prompts['outline_prompt']) && !empty($prompts['article_prompt']);
    }

    private function missing_prompt_error(): WP_Error
    {
        return new WP_Error('pg_prompt_missing', __('Cấu hình này chưa có Prompt tạo outline hoặc Prompt viết bài. Hãy bổ sung trước khi viết.', 'spg'));
    }

    // ─── Thông báo ─────────────────────────────────────────────────────────────

    private function add_article_notice(string $type, string $message): void
    {
        $key = 'pg_article_notices_' . get_current_user_id();
        $notices = get_transient($key);
        $notices = is_array($notices) ? $notices : [];
        $notices[] = [$type, $message];
        set_transient($key, array_slice($notices, 0, 10), 5 * MINUTE_IN_SECONDS);
    }

    public function render_article_notices(): void
    {
        $key = 'pg_article_notices_' . get_current_user_id();
        $notices = get_transient($key);
        if (!is_array($notices)) {
            return;
        }

        delete_transient($key);
        foreach ($notices as [$type, $message]) {
            printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($type), esc_html($message));
        }
    }

    private function start_article_with_notice(int $post_id, ?array $parts = null): void
    {
        $result = $this->start_article($post_id, $parts);
        is_wp_error($result)
            ? $this->add_article_notice('error', $result->get_error_message())
            : $this->add_article_notice('success', __('Đã đưa bài vào hàng đợi viết tự động.', 'spg'));
        $needs_data = $parts === null || array_intersect(['content', 'images', 'specs'], $parts);
        $warning = !is_wp_error($result) && $needs_data ? $this->product_data_warning($post_id) : '';
        if ($warning !== '') {
            $this->add_article_notice('warning', $warning);
        }
    }

    // ─── Danh sách bài ─────────────────────────────────────────────────────────

    public function article_row_actions(array $actions, WP_Post $post): array
    {
        if (
            $post->post_type === 'post_generation_item'
            && $post->post_status !== 'trash'
            && current_user_can('edit_post', $post->ID)
            && $this->article_is_writable($post->ID)
        ) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=pg_start_article&post=' . $post->ID), 'pg_start_article_' . $post->ID);
            $actions['pg_start_article'] = sprintf('<a href="%s">%s</a>', esc_url($url), esc_html__('Viết bài tự động', 'spg'));
        }

        if (
            $post->post_type === 'post_generation_item'
            && $post->post_status !== 'trash'
            && current_user_can('edit_post', $post->ID)
            && $this->article_is_rewritable($post->ID)
        ) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=pg_start_article&rewrite=1&post=' . $post->ID), 'pg_rewrite_article_' . $post->ID);
            $actions['pg_rewrite_article'] = sprintf(
                '<a href="%s" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($url),
                esc_js($this->rewrite_confirm_message($post->ID)),
                esc_html__('Viết lại từ đầu', 'spg')
            );
        }

        // Xem nhanh bài đã đăng sang loại nội dung đích (CPT) ngoài website, mở tab mới.
        if ($post->post_type === 'post_generation_item' && $post->post_status !== 'trash') {
            $view_url = $this->get_site_post_view_url($post->ID);
            if ($view_url !== '') {
                $actions['pg_view_site_post'] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($view_url), esc_html__('Xem nhanh', 'spg'));
            }
        }

        return $actions;
    }

    public function handle_start_article(): void
    {
        $post_id = absint($_GET['post'] ?? 0);
        $rewrite = !empty($_GET['rewrite']);
        check_admin_referer(($rewrite ? 'pg_rewrite_article_' : 'pg_start_article_') . $post_id);
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'spg'), '', ['response' => 403]);
        }

        $this->start_article_with_notice($post_id, $rewrite ? $this->default_rewrite_parts($post_id) : null);
        wp_safe_redirect(wp_get_referer() ?: admin_url('edit.php?post_type=post_generation_item'));
        exit;
    }

    // ─── Khung nhập liệu trên màn hình sửa bài ─────────────────────────────────

    public function register_article_input_meta_box(): void
    {
        add_meta_box('soc_pg_article_input', __('Viết bài tự động', 'spg'), [$this, 'render_article_input_meta_box'], 'post_generation_item', 'normal', 'high');
    }

    /** @return array<string, string> "{cấu hình}:{CPT}" => tên hiển thị */
    private function get_article_destinations(): array
    {
        $labels = $this->get_available_target_post_types();
        $options = [];
        foreach (get_posts(['post_type' => 'post_generation', 'post_status' => ['publish', 'private'], 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $config) {
            if (!current_user_can('edit_post', $config->ID)) {
                continue;
            }
            $name = $config->post_title ?: '#' . $config->ID;
            if ($this->get_publish_target($config->ID) === 'webhook') {
                $options[$config->ID . ':'] = $name . ' → ' . __('CMS qua webhook', 'spg');
                continue;
            }
            foreach (array_keys($this->get_site_targets($config->ID)) as $type) {
                $options[$config->ID . ':' . $type] = $name . ' → ' . $labels[$type];
            }
        }

        return $options;
    }

    public function render_article_input_meta_box(WP_Post $post): void
    {
        if ((int) get_post_meta($post->ID, 'pg_crawl_status', true) === 1) {
            echo '<p>' . esc_html__('Bài đang được viết. Tiến độ hiển thị ở đầu trang.', 'spg') . '</p>';
            return;
        }
        $is_rewrite = $this->article_is_rewritable($post->ID);
        if (!$is_rewrite && !$this->article_is_writable($post->ID)) {
            echo '<p>' . ((int) get_post_meta($post->ID, 'pg_handle_push_cms_auto', true) === 1
                ? esc_html__('Bài đang chờ đăng. Đăng xong thì có thể viết lại.', 'spg')
                : esc_html__('Bài nhận từ API nên không viết tự động được.', 'spg')) . '</p>';
            return;
        }

        $partner_id = (int) get_post_meta($post->ID, 'pg_partner', true);
        $destinations = $partner_id ? [] : $this->get_article_destinations();
        $keywords = implode("\n", array_filter((array) get_post_meta($post->ID, 'pg_crawl_all_kw', true)));
        $category = (string) get_post_meta($post->ID, 'pg_crawl_category', true);
        $outline = (string) get_post_meta($post->ID, 'pg_input_outline', true);
        $images = implode("\n", array_filter((array) get_post_meta($post->ID, 'pg_input_images', true)));
        $warning = $partner_id ? $this->product_data_warning($post->ID) : '';
        $rewrite_parts = $is_rewrite ? $this->rewrite_part_options($post->ID) : [];
        $checked_parts = $is_rewrite ? $this->default_rewrite_parts($post->ID) : [];

        include self::TEMPLATES_PATH . 'article-input.php';
    }

    /** WordPress không lưu bài trống cả tiêu đề lẫn nội dung; ở đây tiêu đề sẽ lấy theo từ khoá. */
    public function allow_untitled_article($is_empty, $postarr)
    {
        return ($postarr['post_type'] ?? '') === 'post_generation_item' && isset($_POST['pg_article_input_nonce']) ? false : $is_empty;
    }

    public function save_article_input(int $post_id): void
    {
        $nonce = $_POST['pg_article_input_nonce'] ?? '';
        if (
            $this->saving_article_input
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || get_post_type($post_id) !== 'post_generation_item'
            || !is_string($nonce)
            || !wp_verify_nonce(wp_unslash($nonce), 'pg_article_input_' . $post_id)
            || !current_user_can('edit_post', $post_id)
            || (int) get_post_meta($post_id, 'pg_crawl_status', true) === 1
        ) {
            return;
        }
        // Bài đã viết xong: chỉ lưu các ô này khi bấm viết lại, để nút Cập nhật không đổi từ khoá SEO của bài.
        $is_rewrite = ($_POST['pg_start_article'] ?? '') === 'rewrite';
        if (!$is_rewrite && $this->article_is_rewritable($post_id)) {
            return;
        }

        $this->saving_article_input = true;
        $input = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim(wp_unslash($_POST[$key])) : '';

        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $destination = $input('pg_item_destination');
        if (!$partner_id && isset($this->get_article_destinations()[$destination])) {
            [$config_id, $type] = explode(':', $destination, 2);
            $partner_id = (int) $config_id;
            update_post_meta($post_id, 'pg_partner', $partner_id);
            update_post_meta($post_id, 'pg_target_post_type', $type);
        }

        $category = sanitize_text_field($input('pg_item_category'));
        if ($category !== (string) get_post_meta($post_id, 'pg_crawl_category', true)) {
            update_post_meta($post_id, 'pg_crawl_category', wp_slash($category));
            $this->set_article_categories($post_id, $partner_id, $category);
        }

        $this->save_article_source($post_id, $this->split_article_list($input('pg_item_keywords'), true), $input('pg_item_outline'), $this->split_article_list($input('pg_item_images')));

        if (!empty($_POST['pg_start_article'])) {
            $parts = array_values(array_intersect(self::REWRITE_PARTS, (array) ($_POST['pg_rewrite_parts'] ?? [])));
            $this->start_article_with_notice($post_id, $is_rewrite ? $parts : null);
        }
        $this->saving_article_input = false;
    }

    private function save_article_source(int $post_id, array $keywords, string $outline, array $images): void
    {
        $meta = [
            'pg_crawl_all_kw' => $keywords,
            'rank_math_focus_keyword' => $keywords[0] ?? '',
            'pg_input_outline' => wp_kses_post($outline),
            'pg_input_images' => array_values(array_filter(array_map(
                static fn(string $image): string => mb_strtolower($image) === 'auto' ? 'auto' : esc_url_raw($image, ['http', 'https']),
                $images
            ))),
        ];
        foreach ($meta as $key => $value) {
            update_post_meta($post_id, $key, wp_slash($value));
        }
    }

    private function set_article_categories(int $post_id, int $partner_id, string $category): void
    {
        $term_ids = [];
        foreach ($partner_id ? array_filter(array_map('trim', explode(',', $category))) : [] as $name) {
            $term_ids[] = (int) $this->create_simple_post_cat($name, $partner_id);
        }
        wp_set_object_terms($post_id, array_values(array_filter($term_ids)), 'post_generation_item_cat');
    }

    /** Tách danh sách theo dòng hoặc dấu |. */
    private function split_article_list(string $text, bool $is_keyword = false): array
    {
        $items = array_map('trim', preg_split('/\R|\|/u', $text) ?: []);
        if ($is_keyword) {
            $items = array_map(fn(string $item): string => $this->handle_keyword(sanitize_text_field($item)), $items);
        }

        return array_values(array_unique(array_filter($items, static fn(string $item): bool => $item !== '')));
    }

    // ─── CSV ───────────────────────────────────────────────────────────────────

    private function article_csv_columns(): array
    {
        return [
            'keywords' => ['tukhoa', 'tukhoachinh', 'keyword', 'keywords', 'primarykeyword', 'focuskeyword'],
            'secondary' => ['tukhoaphu', 'secondarykeyword', 'secondarykeywords'],
            'category' => ['danhmuc', 'chuyenmuc', 'category'],
            'outline' => ['outline', 'danbai', 'danyu'],
            'images' => ['hinhanh', 'anh', 'image', 'images'],
            'post_type' => ['cpt', 'loainoidung', 'loainoidungcpt', 'posttype'],
            'product' => ['sanpham', 'sanphamcosan', 'masanpham', 'idsanpham', 'sku', 'product', 'productid'],
            'source' => ['baicosan', 'baicu', 'idbai', 'urlbai', 'linkbai'],
        ];
    }

    private function article_csv_sample(): string
    {
        return "\xEF\xBB\xBF" . implode("\r\n", [
            'Từ khoá,Từ khoá phụ,Danh mục,Outline,Hình ảnh,CPT,Sản phẩm,Bài có sẵn',
            'đá thạch anh,đá ốp bếp|mặt bàn đá,Kiến thức,,auto,post,,',
            'cách vệ sinh mặt đá,,Hướng dẫn,"Mở bài' . "\n" . 'Các bước vệ sinh' . "\n" . 'Lưu ý",,,,',
        ]) . "\r\n";
    }

    /** @return array<int, array>|WP_Error Các dòng có từ khoá, khoá là số thứ tự dòng trong file. */
    private function parse_articles_csv(string $csv): array|WP_Error
    {
        if (str_starts_with($csv, "\xFF\xFE") || str_starts_with($csv, "\xFE\xFF")) {
            $csv = mb_convert_encoding(substr($csv, 2), 'UTF-8', str_starts_with($csv, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (!mb_check_encoding($csv, 'UTF-8')) {
            return new WP_Error('pg_csv_encoding', __('File không phải UTF-8 nên tiếng Việt sẽ bị lỗi. Trong Excel hãy chọn Save As → CSV UTF-8.', 'spg'));
        }

        // Excel tiếng Việt thường dùng dấu chấm phẩy thay dấu phẩy.
        $header_line = (string) strtok($csv, "\r\n");
        $delimiter = ',';
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($header_line, $candidate) > substr_count($header_line, $delimiter)) {
                $delimiter = $candidate;
            }
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $header = array_map(
            static fn($name): string => preg_replace('/[^a-z0-9]/', '', strtolower(remove_accents((string) $name))),
            fgetcsv($stream, null, $delimiter, '"', '') ?: []
        );
        $columns = [];
        foreach ($this->article_csv_columns() as $field => $names) {
            $matched = array_intersect($header, $names);
            if ($matched) {
                $columns[$field] = array_key_first($matched);
            }
        }
        if (!isset($columns['keywords']) && !isset($columns['product']) && !isset($columns['source'])) {
            fclose($stream);
            return new WP_Error('pg_csv_header', __('Không tìm thấy cột "Từ khoá" ở dòng đầu tiên của file. Hãy dùng file mẫu.', 'spg'));
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            $cell = static fn(string $field): string => isset($columns[$field]) ? trim((string) ($cells[$columns[$field]] ?? '')) : '';
            $keywords = $this->split_article_list($cell('keywords') . "\n" . $cell('secondary'), true);
            // Dòng gắn với bài có sẵn được để trống từ khoá: từ khoá lấy từ Rank Math hoặc tiêu đề của bài đó.
            $has_source = $cell('product') !== '' || $cell('source') !== '';
            if (!$has_source && ($cell('keywords') === '' || !$keywords)) {
                // Dòng trống bỏ qua; dòng có dữ liệu mà thiếu từ khoá phải báo để người dùng sửa.
                if (trim(implode('', array_map('strval', $cells))) !== '') {
                    fclose($stream);
                    return new WP_Error('pg_csv_keyword', sprintf(__('Dòng %d thiếu từ khoá. Chưa có bài nào được tạo.', 'spg'), $line));
                }
                continue;
            }
            $rows[$line] = [
                'keywords' => $cell('keywords') === '' ? [] : $keywords,
                'category' => sanitize_text_field($cell('category')),
                'outline' => $cell('outline'),
                'images' => $this->split_article_list($cell('images')),
                'post_type' => $cell('post_type'),
                'product' => $cell('product'),
                'source' => $cell('source'),
            ];
        }
        fclose($stream);

        return $rows ?: new WP_Error('pg_csv_empty', __('File không có dòng dữ liệu nào.', 'spg'));
    }

    /** @return array<string, true> Khoá "{CPT}|{từ khoá chính}" của các bài đã có trong cấu hình. */
    private function get_existing_article_keys(int $partner_id): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT k.meta_value AS keyword, t.meta_value AS post_type
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = 'pg_partner' AND c.meta_value = %s
            INNER JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = 'rank_math_focus_keyword'
            LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = 'pg_target_post_type'
            WHERE p.post_type = 'post_generation_item' AND p.post_status NOT IN ('trash', 'auto-draft')",
            (string) $partner_id
        ));

        $keys = [];
        foreach ($rows as $row) {
            $keys[$this->article_key((string) $row->post_type, $row->keyword)] = true;
        }

        return $keys;
    }

    private function article_key(string $post_type, string $keyword): string
    {
        return $post_type . '|' . mb_strtolower(trim($keyword), 'UTF-8');
    }
}
