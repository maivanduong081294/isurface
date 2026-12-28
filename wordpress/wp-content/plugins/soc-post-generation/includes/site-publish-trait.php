<?php

/**
 * Đăng bài đã tạo trực tiếp vào các post type của website hiện tại.
 *
 * Bài nháp (post_generation_item) vẫn là nơi chạy quy trình AI. Khi hoàn tất, nội dung được
 * ghi sang post type đích và hai bài liên kết với nhau qua pg_site_post_id / _pg_source_item.
 */
trait SOCPostGenerationSitePublishTrait
{
    /** 'site' = website hiện tại, 'webhook' = CMS bên ngoài. */
    private function get_publish_target(int $partner_id): string
    {
        $target = (string) get_post_meta($partner_id, 'pg_publish_target', true);
        if (in_array($target, ['site', 'webhook'], true)) {
            return $target;
        }

        // Cấu hình cũ đã khai báo webhook thì tiếp tục gửi webhook cho tới khi được lưu lại.
        return trim((string) get_post_meta($partner_id, 'pg_webhook', true)) !== '' ? 'webhook' : 'site';
    }

    /** @return array<string, string> slug => label */
    private function get_available_target_post_types(): array
    {
        $types = [];
        foreach (get_post_types(['public' => true, 'show_ui' => true], 'objects') as $type) {
            if (!in_array($type->name, ['attachment', 'blocks', ...self::$cpts], true)) {
                $types[$type->name] = $type->labels->singular_name . ' (' . $type->name . ')';
            }
        }

        return (array) apply_filters('spg_target_post_types', $types);
    }

    private function site_target_defaults(): array
    {
        return [
            'post_type' => 'post',
            'post_status' => 'draft',
            'context_prompt' => '',
            'excerpt_allow' => 1,
            'excerpt_prompt' => '',
            'spec_allow' => 0,
        ];
    }

    /** @return array<string, array> Các CPT của cấu hình, theo slug. CPT không còn tồn tại sẽ bị bỏ qua. */
    private function get_site_targets(int $partner_id): array
    {
        $rows = metadata_exists('post', $partner_id, 'pg_site_targets')
            ? get_post_meta($partner_id, 'pg_site_targets', true)
            : [$this->site_target_defaults()];
        $available = $this->get_available_target_post_types();
        $targets = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $type = is_array($row) ? (string) ($row['post_type'] ?? '') : '';
            if (isset($available[$type]) && !isset($targets[$type])) {
                $targets[$type] = array_merge($this->site_target_defaults(), $row);
            }
        }

        return $targets;
    }

    /** CPT đích của một bài, hoặc mảng rỗng nếu bài không đăng lên website này. */
    private function get_item_site_target(int $post_id): array
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if ($partner_id <= 0 || $this->get_publish_target($partner_id) !== 'site') {
            return [];
        }

        $targets = $this->get_site_targets($partner_id);
        $type = (string) get_post_meta($post_id, 'pg_target_post_type', true);
        if ($type === '') {
            return $targets ? reset($targets) : [];
        }

        return $targets[$type] ?? [];
    }

    /** Tìm CPT từ slug hoặc tên hiển thị ghi trong file CSV. */
    private function match_site_target(int $partner_id, string $name): string
    {
        $name = mb_strtolower(trim($name), 'UTF-8');
        foreach (array_keys($this->get_site_targets($partner_id)) as $type) {
            $labels = get_post_type_object($type)->labels;
            foreach ([$type, $labels->singular_name, $labels->name] as $candidate) {
                if (mb_strtolower((string) $candidate, 'UTF-8') === $name) {
                    return $type;
                }
            }
        }

        return '';
    }

    /** Bổ sung yêu cầu riêng của CPT và dữ liệu của bài có sẵn vào prompt bối cảnh. */
    private function apply_site_target_context(array $config, int $post_id): array
    {
        $context = trim((string) ($this->get_item_site_target($post_id)['context_prompt'] ?? ''));
        if ($context !== '') {
            $config['system_intro'] = trim(($config['system_intro'] ?? '') . "\n\n## YÊU CẦU RIÊNG CHO LOẠI NỘI DUNG NÀY\n" . $context);
        }
        $source_context = $this->source_context($post_id);
        if ($source_context !== '') {
            $config['system_intro'] = trim(($config['system_intro'] ?? '') . $source_context);
        } elseif ($this->specs_enabled($post_id) && $this->get_saved_specs($post_id)) {
            $config['system_intro'] = trim(($config['system_intro'] ?? '') . "\n\nTrang sản phẩm đã có bảng thông số kỹ thuật riêng, không lập lại bảng hoặc danh sách toàn bộ thông số trong bài.");
        }
        if ($this->is_product_article($post_id)) {
            $config['system_intro'] = trim(($config['system_intro'] ?? '') . $this->product_writing_rules($post_id));
        }

        return $config;
    }

    /** Prompt mô tả ngắn của bài, hoặc chuỗi rỗng nếu không cần viết. */
    private function get_excerpt_prompt(int $post_id): string
    {
        $target = $this->get_item_site_target($post_id);
        if (empty($target['excerpt_allow'])) {
            return '';
        }

        return trim((string) $target['excerpt_prompt']) ?: <<<'PROMPT'
        Viết mô tả ngắn (short_description) cho bài viết:
        - 2 đến 3 câu, khoảng 40 đến 60 từ, cùng ngôn ngữ với bài viết.
        - Nêu đúng giá trị chính người đọc nhận được, chứa từ khoá chính một cách tự nhiên.
        - Chỉ dùng thông tin có trong bài. Không chép nguyên câu mở bài, không lặp lại meta description.
        - Văn bản thuần, không HTML, không markdown.
        PROMPT;
    }

    /** Bài đã đăng trên website, 0 nếu chưa có hoặc đã bị xoá. */
    private function get_site_post_id(int $post_id): int
    {
        $site_post_id = (int) get_post_meta($post_id, 'pg_site_post_id', true);

        return $site_post_id > 0
            && $this->check_post_available($site_post_id)
            && (int) get_post_meta($site_post_id, '_pg_source_item', true) === $post_id
            ? $site_post_id
            : 0;
    }

    /**
     * Link xem bài đã đăng ngoài website: bài đã xuất bản dùng link thật, bài nháp hoặc chờ duyệt dùng link xem trước
     * (link thật của bài nháp báo lỗi 404). Rỗng nếu chưa đăng hoặc loại nội dung không có trang xem.
     */
    private function get_site_post_view_url(int $post_id): string
    {
        $site_post_id = $this->get_site_post_id($post_id);
        $type = $site_post_id ? get_post_type_object((string) get_post_type($site_post_id)) : null;
        if (!$type || !is_post_type_viewable($type)) {
            return '';
        }

        return (string) (get_post_status($site_post_id) === 'publish' ? get_permalink($site_post_id) : get_preview_post_link($site_post_id));
    }

    /**
     * Đường dẫn của bài: theo từ khóa chính, hoặc theo tiêu đề nếu cấu hình chọn vậy.
     * Bài đã đăng hoặc viết lại từ bài cũ giữ đường dẫn đang có, để không hỏng link đã được lưu.
     */
    private function article_slug(int $post_id, string $title): string
    {
        $current = (string) get_post_field('post_name', $post_id, 'raw');
        if ($current !== '' && ($this->get_source_id($post_id) || $this->get_site_post_id($post_id) || get_post_meta($post_id, 'pg_link_cms', true))) {
            return $current;
        }

        return $this->keyword_slug($post_id) ?: sanitize_title($title);
    }

    /** Rỗng khi cấu hình chọn theo tiêu đề, bài không có từ khóa chính, hoặc là sản phẩm (đường dẫn theo tên sản phẩm). */
    private function keyword_slug(int $post_id): string
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (get_post_meta($partner_id, 'pg_url_source', true) === 'title' || $this->is_product_article($post_id)) {
            return '';
        }
        $slug = sanitize_title($this->focus_keyword($post_id));
        if (strlen($slug) <= 60) {
            return $slug;
        }
        $cut = strrpos(substr($slug, 0, 61), '-');

        return substr($slug, 0, $cut ?: 60);
    }

    /** Đường dẫn gửi đi khi đăng. Bài trung gian trùng từ khóa bị WordPress thêm "-2", trang đích tự xét trùng nên bỏ đuôi đó. */
    private function output_slug(int $post_id): string
    {
        $slug = (string) get_post_field('post_name', $post_id, 'raw');
        $base = $this->keyword_slug($post_id);
        if ($base !== '' && preg_match('/^' . preg_quote($base, '/') . '-\d+$/', $slug) && !get_post_meta($post_id, 'pg_link_cms', true)) {
            return $base;
        }

        return $slug ?: ($base ?: sanitize_title((string) get_post_field('post_title', $post_id, 'raw')));
    }

    /** Tạo hoặc cập nhật bài trên website. Trả về link chỉnh sửa. */
    private function publish_article_to_site(int $post_id): string|WP_Error
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $target = $this->get_item_site_target($post_id);
        if (!$target) {
            return new WP_Error('pg_site_target_missing', __('Cấu hình chưa khai báo loại nội dung (CPT) này, hoặc CPT không còn tồn tại.', 'spg'));
        }

        $content = $this->prepare_output_content($post_id, $partner_id);
        if (trim(wp_strip_all_tags($content)) === '') {
            return new WP_Error('pg_site_content_empty', __('Bài viết chưa có nội dung nên không được đăng. Hãy kiểm tra prompt outline và prompt viết bài.', 'spg'));
        }

        $source_id = $this->get_source_id($post_id);
        if ($source_id) {
            return $this->fill_source($post_id, $source_id, $content);
        }

        $site_post_id = $this->get_site_post_id($post_id);
        $title = get_post_field('post_title', $post_id, 'raw');
        $data = [
            'post_title' => $title,
            'post_content' => $content,
        ];
        $excerpt = trim((string) get_post_field('post_excerpt', $post_id, 'raw'));
        if ($excerpt !== '') {
            $data['post_excerpt'] = $excerpt;
        }

        $parts = $site_post_id ? $this->get_rewrite_parts($post_id) : [];
        if ($site_post_id) {
            // Giữ nguyên slug, trạng thái và tác giả của bài đã có.
            $data = ['ID' => $site_post_id] + $this->only_rewritten_fields($post_id, $data);
            $result = count($data) > 1 ? wp_update_post(wp_slash($data), true) : $site_post_id;
        } else {
            $data += [
                'post_type' => $target['post_type'],
                'post_status' => in_array($target['post_status'], ['draft', 'pending', 'publish', 'private'], true) ? $target['post_status'] : 'draft',
                'post_name' => $this->output_slug($post_id),
                'post_author' => (int) get_post_field('post_author', $post_id) ?: (int) get_post_field('post_author', $partner_id),
                'meta_input' => ['_pg_source_item' => $post_id],
            ];
            $result = wp_insert_post(wp_slash($data), true);
        }
        if (is_wp_error($result)) {
            return $result;
        }

        $site_post_id = (int) $result;
        update_post_meta($post_id, 'pg_site_post_id', $site_post_id);
        if ($this->writes_part($post_id, 'meta') || !$parts) {
            $this->copy_article_seo_to_site_post($post_id, $site_post_id, $parts ? ['rank_math_focus_keyword'] : []);
        }
        if (!$parts) {
            $this->assign_site_post_terms($post_id, $site_post_id);
        }
        $this->copy_article_media_to_site_post($post_id, $site_post_id, (bool) $parts);
        $this->publish_product_specs($post_id, $site_post_id);

        do_action('spg_article_published_to_site', $site_post_id, $post_id, $partner_id);

        return admin_url("post.php?post={$site_post_id}&action=edit");
    }

    /** Chỉ viết lại một phần thì chỉ ghi các trường của phần đó lên bài đã đăng. */
    private function only_rewritten_fields(int $post_id, array $data): array
    {
        $fields = [
            'post_title' => $this->writes_part($post_id, 'content'),
            'post_content' => $this->writes_part($post_id, 'content') || $this->writes_part($post_id, 'images'),
            'post_excerpt' => $this->writes_part($post_id, 'excerpt'),
        ];

        return array_filter($data, static fn(string $key): bool => $fields[$key] ?? true, ARRAY_FILTER_USE_KEY);
    }

    /** @param string[] $keep Các meta không được thay. */
    private function copy_article_seo_to_site_post(int $post_id, int $site_post_id, array $keep = []): void
    {
        foreach (array_diff(self::SEO_META_KEYS, $keep) as $key) {
            $value = (string) get_post_meta($post_id, $key, true);
            if ($value !== '') {
                update_post_meta($site_post_id, $key, wp_slash($value));
            }
        }
    }

    /** Danh mục chính của CPT: category, product_cat hoặc taxonomy phân cấp công khai đầu tiên. */
    private function get_site_category_taxonomy(string $post_type): string
    {
        $taxonomies = array_filter(
            get_object_taxonomies($post_type, 'objects'),
            static fn($taxonomy): bool => $taxonomy->hierarchical && $taxonomy->public && $taxonomy->show_ui
        );
        foreach (['category', 'product_cat'] as $preferred) {
            if (isset($taxonomies[$preferred])) {
                return $preferred;
            }
        }

        return (string) array_key_first($taxonomies);
    }

    private function assign_site_post_terms(int $post_id, int $site_post_id): void
    {
        $taxonomy = $this->get_site_category_taxonomy((string) get_post_type($site_post_id));
        if ($taxonomy === '') {
            return;
        }

        $names = wp_get_object_terms($post_id, 'post_generation_item_cat', ['fields' => 'names']);
        if (is_wp_error($names) || !$names) {
            $names = [(string) get_post_meta($post_id, 'pg_crawl_category', true)];
        }

        $term_ids = [];
        foreach (array_filter(array_map('trim', explode(',', implode(',', $names)))) as $name) {
            $term = get_term_by('name', $name, $taxonomy);
            if ($term) {
                $term_ids[] = (int) $term->term_id;
                continue;
            }
            $created = wp_insert_term($name, $taxonomy);
            if (!is_wp_error($created)) {
                $term_ids[] = (int) $created['term_id'];
            }
        }

        if ($term_ids) {
            wp_set_object_terms($site_post_id, $term_ids, $taxonomy);
            update_post_meta($site_post_id, 'rank_math_primary_' . $taxonomy, $term_ids[0]);
        }
    }

    /** @param bool $keep_existing Giữ ảnh đại diện và gallery mà bài đích đã có. */
    private function copy_article_media_to_site_post(int $post_id, int $site_post_id, bool $keep_existing = false): void
    {
        $thumbnail_id = (int) get_post_thumbnail_id($post_id);
        $audio_id = (int) get_post_meta($post_id, 'pg_post_audio', true);
        $video_id = (int) get_post_meta($post_id, 'pg_generate_video_merged_id', true)
            ?: (int) get_post_meta($post_id, 'pg_post_video', true);
        $gallery = get_post_meta($post_id, 'pg_post_gallery', true);
        $gallery = is_array($gallery) ? array_values(array_filter(array_map('absint', $gallery))) : [];

        if ($thumbnail_id && !($keep_existing && has_post_thumbnail($site_post_id))) {
            set_post_thumbnail($site_post_id, $thumbnail_id);
        }
        if ($audio_id) {
            update_post_meta($site_post_id, 'pg_post_audio', $audio_id);
        }
        if ($video_id) {
            update_post_meta($site_post_id, 'pg_post_video', $video_id);
        }

        $product = get_post_type($site_post_id) === 'product' && function_exists('wc_get_product')
            ? wc_get_product($site_post_id)
            : null;
        if ($product) {
            if ($gallery && !($keep_existing && $product->get_gallery_image_ids())) {
                $product->set_gallery_image_ids($gallery);
            }
            $product->save();
        } elseif ($gallery) {
            update_post_meta($site_post_id, 'pg_post_gallery', $gallery);
        }

        // Xoá bài nháp sẽ xoá mọi media con của nó, nên media phải thuộc về bài đã đăng.
        $children = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'post_parent' => $post_id,
            'numberposts' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
        ]);
        if ($audio_id && (int) wp_get_post_parent_id($audio_id) === 0) {
            $children[] = $audio_id;
        }
        foreach (array_unique(array_map('intval', $children)) as $attachment_id) {
            wp_update_post(['ID' => $attachment_id, 'post_parent' => $site_post_id]);
        }
    }

    /** Tạo một bài chờ viết. Trả về 0 nếu không tạo được. */
    private function create_article_item(int $partner_id, array $keywords, array $args = []): int
    {
        $category = sanitize_text_field((string) ($args['category'] ?? ''));
        $post_id = wp_insert_post(wp_slash([
            'post_title' => $keywords[0] ?? ('Tạo tự động - ' . wp_date('d/m/Y H:i:s')),
            'post_status' => 'private',
            'post_type' => 'post_generation_item',
        ]));
        if (!$post_id || is_wp_error($post_id)) {
            return 0;
        }

        $this->set_article_categories($post_id, $partner_id, $category);
        $meta = [
            'pg_partner' => $partner_id,
            'pg_target_post_type' => (string) ($args['post_type'] ?? ''),
            'pg_crawl_category' => $category,
        ];
        if (!empty($args['source_id'])) {
            $meta['pg_source_product'] = (int) $args['source_id'];
            $meta['pg_keep_seo_title'] = empty($args['keep_seo_title']) ? 0 : 1;
        }
        foreach ($meta as $key => $value) {
            update_post_meta($post_id, $key, wp_slash($value));
        }
        $this->save_article_source($post_id, $keywords, (string) ($args['outline'] ?? ''), (array) ($args['images'] ?? []));

        return $post_id;
    }

    // ─── Trang "Tạo bài hàng loạt" ─────────────────────────────────────────────

    public function register_create_articles_page(): void
    {
        add_submenu_page(
            'edit.php?post_type=post_generation',
            __('Tạo bài hàng loạt', 'spg'),
            __('Tạo bài hàng loạt', 'spg'),
            'manage_pg_partner',
            'pg-create-articles',
            [$this, 'render_create_articles_page'],
            1
        );
    }

    public function enqueue_create_articles_assets(): void
    {
        if (($_GET['page'] ?? '') === 'pg-create-articles') {
            wp_enqueue_style('pg-create-articles', self::css_uri() . 'create-articles.css', [], self::VERSION);
            wp_enqueue_script('pg-create-articles', self::js_uri() . 'create-articles.js', ['jquery'], self::VERSION, true);
        }
    }

    private function create_articles_url(array $args = []): string
    {
        return add_query_arg(
            ['post_type' => 'post_generation', 'page' => 'pg-create-articles'] + $args,
            admin_url('edit.php')
        );
    }

    public function render_create_articles_page(): void
    {
        $configs = get_posts([
            'post_type' => 'post_generation',
            'post_status' => ['publish', 'private'],
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        $config_ids = wp_list_pluck($configs, 'ID');
        $partner_id = absint($_GET['config'] ?? 0);
        $product_ids = wp_parse_id_list(is_string($_GET['products'] ?? null) ? $_GET['products'] : '');
        $source_ids = wp_parse_id_list(is_string($_GET['sources'] ?? null) ? $_GET['sources'] : '');
        if (!in_array($partner_id, $config_ids, true)) {
            // Mở từ danh sách bài hoặc sản phẩm thì chọn sẵn cấu hình đầu tiên viết được cho chúng.
            $types = array_unique(array_filter(array_map('get_post_type', [...$product_ids, ...$source_ids])));
            $suitable = array_filter($config_ids, fn(int $id): bool => !array_filter($types, fn(string $type): bool => !$this->can_rewrite_type($id, $type)));
            $partner_id = (int) reset($suitable) ?: (int) reset($config_ids);
        }

        $notice_key = 'pg_create_articles_' . get_current_user_id();
        $notice = get_transient($notice_key);
        delete_transient($notice_key);
        $old = is_array($notice) ? (array) ($notice['input'] ?? []) : [];
        $product_ids = $old['products'] ?? $product_ids;
        $source_ids = $old['sources'] ?? $source_ids;

        include self::TEMPLATES_PATH . 'create-articles.php';
    }

    public function handle_create_articles(): void
    {
        check_admin_referer('pg_create_articles');
        $partner_id = absint($_POST['config'] ?? 0);
        if (
            !current_user_can('manage_pg_partner')
            || !$this->is_valid_partner($partner_id)
            || !current_user_can('edit_post', $partner_id)
        ) {
            wp_die(esc_html__('Bạn không có quyền tạo bài bằng cấu hình này.', 'spg'), '', ['response' => 403]);
        }

        $input = [
            'post_types' => array_map('sanitize_key', array_filter((array) ($_POST['post_types'] ?? []), 'is_scalar')),
            'category' => sanitize_text_field(wp_unslash($_POST['category'] ?? '')),
            'keywords' => sanitize_textarea_field(wp_unslash($_POST['keywords'] ?? '')),
            'products' => wp_parse_id_list(array_filter((array) ($_POST['products'] ?? []), 'is_scalar')),
            'sources' => wp_parse_id_list(array_filter((array) ($_POST['sources'] ?? []), 'is_scalar')),
            'keep_seo_title' => !empty($_POST['keep_seo_title']),
            'auto_images' => !empty($_POST['auto_images']),
            'start' => isset($_POST['start']),
        ];
        $csv = $this->read_uploaded_csv();
        $result = is_wp_error($csv) ? $csv : $this->create_articles_from_input($partner_id, $input + ['rows' => $csv]);
        $notice = is_wp_error($result)
            ? ['type' => 'error', 'message' => $result->get_error_message(), 'input' => $input]
            : ['type' => 'success', 'message' => trim(sprintf(
                $input['start']
                    ? __('Đã tạo %d bài và đưa vào hàng đợi viết.', 'spg')
                    : __('Đã tạo %d bài chờ viết. Trong danh sách bài, bấm "Viết bài tự động" ở từng bài hoặc chọn nhiều bài rồi dùng Thao tác hàng loạt.', 'spg'),
                $result['created']
            ) . ($result['skipped'] ? ' ' . sprintf(__('Bỏ qua %d mục vì đã có bài.', 'spg'), $result['skipped']) : ''))];
        foreach (is_wp_error($result) ? [] : $result['warnings'] as $warning => $count) {
            $this->add_article_notice('warning', sprintf(__('%d bài sản phẩm:', 'spg'), $count) . ' ' . $warning);
        }

        set_transient('pg_create_articles_' . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect($this->create_articles_url(['config' => $partner_id]));
        exit;
    }

    /** Nội dung CSV đã đọc thành các dòng; mảng rỗng nếu không gửi file. */
    private function read_uploaded_csv(): array|WP_Error
    {
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('pg_csv_upload', __('Không tải được file lên. Hãy thử lại.', 'spg'));
        }
        if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv' || $file['size'] > 2 * MB_IN_BYTES) {
            return new WP_Error('pg_csv_type', __('Chỉ nhận file .csv tối đa 2 MB.', 'spg'));
        }

        return $this->parse_articles_csv((string) file_get_contents($file['tmp_name']));
    }

    /**
     * Mỗi từ khoá × mỗi CPT là một bài. Dòng CSV có ghi CPT thì chỉ tạo cho CPT đó.
     * Mỗi bài hoặc sản phẩm có sẵn là một bài nháp; từ khoá lấy từ bài đó, trừ khi CSV ghi từ khoá riêng.
     * Kiểm tra hết rồi mới tạo, nên có lỗi thì chưa bài nào được tạo.
     *
     * @return array{created: int, skipped: int, warnings: array<string, int>}|WP_Error
     */
    private function create_articles_from_input(int $partner_id, array $input): array|WP_Error
    {
        $is_site = $this->get_publish_target($partner_id) === 'site';
        $post_types = $is_site
            ? array_values(array_intersect(array_keys($this->get_site_targets($partner_id)), $input['post_types']))
            : [''];

        $rows = [];
        foreach ($input['rows'] ?? [] as $line => $row) {
            if ($row['product'] !== '') {
                $row['source_id'] = $this->find_product_id($row['product']);
                if (!$row['source_id']) {
                    return new WP_Error('pg_csv_product', sprintf(__('Dòng %1$d: không tìm thấy sản phẩm có SKU hoặc ID "%2$s". Chưa có bài nào được tạo.', 'spg'), $line, $row['product']));
                }
            } elseif ($row['source'] !== '') {
                $row['source_id'] = $this->find_source_id($row['source']);
                if (!$row['source_id']) {
                    return new WP_Error('pg_csv_source', sprintf(__('Dòng %1$d: không tìm thấy bài có ID hoặc đường dẫn "%2$s". Chưa có bài nào được tạo.', 'spg'), $line, $row['source']));
                }
            } elseif ($is_site && $row['post_type'] !== '') {
                $type = $this->match_site_target($partner_id, $row['post_type']);
                if ($type === '') {
                    return new WP_Error('pg_csv_post_type', sprintf(__('Dòng %1$d: CPT "%2$s" chưa khai báo trong cấu hình. Chưa có bài nào được tạo.', 'spg'), $line, $row['post_type']));
                }
                $row['post_type'] = $type;
            } else {
                $row['post_type'] = '';
            }
            $rows[] = $row + ['csv' => true];
        }
        foreach (preg_split('/\R/u', $input['keywords']) as $line) {
            $keywords = $this->split_article_list($line, true);
            if ($keywords) {
                $rows[] = ['keywords' => $keywords, 'category' => '', 'outline' => '', 'images' => [], 'post_type' => '', 'csv' => false];
            }
        }
        foreach ([...($input['products'] ?? []), ...($input['sources'] ?? [])] as $source_id) {
            $rows[] = ['keywords' => [], 'category' => '', 'outline' => '', 'images' => [], 'post_type' => '', 'csv' => false, 'source_id' => $source_id];
        }
        if (!$rows) {
            return new WP_Error('pg_no_keyword', __('Hãy chọn bài hoặc sản phẩm có sẵn, nhập từ khoá hoặc chọn file CSV.', 'spg'));
        }
        $rows = $this->prepare_source_rows($partner_id, $rows, $input['start'] ?? true);
        if (is_wp_error($rows)) {
            return $rows;
        }

        $articles = [];
        $skipped = 0;
        $existing = $this->get_existing_article_keys($partner_id);
        $pending_sources = $this->get_pending_source_ids();
        foreach ($rows as $row) {
            $row['category'] = $row['category'] !== '' ? $row['category'] : $input['category'];
            $row['images'] = $row['images'] ?: ($input['auto_images'] ? ['auto'] : []);
            if (!empty($row['source_id'])) {
                if (isset($pending_sources[$row['source_id']])) {
                    $skipped++;
                    continue;
                }
                $pending_sources[$row['source_id']] = true;
                $articles[] = $row + ['keep_seo_title' => !empty($input['keep_seo_title'])];
                continue;
            }
            $row_types = $row['post_type'] !== '' ? [$row['post_type']] : $post_types;
            if (!$row_types) {
                return new WP_Error('pg_no_post_type', __('Hãy chọn ít nhất một loại nội dung (CPT).', 'spg'));
            }
            foreach ($row_types as $type) {
                $key = $this->article_key($type, $row['keywords'][0]);
                if ($row['csv'] && isset($existing[$key])) {
                    $skipped++;
                    continue;
                }
                $existing[$key] = true;
                $articles[] = ['post_type' => $type] + $row;
            }
        }

        $limit = 300;
        if (count($articles) > $limit) {
            return new WP_Error('pg_too_many_articles', sprintf(__('Mỗi lần chỉ tạo tối đa %d bài (số từ khoá × số CPT).', 'spg'), $limit));
        }
        if (!$articles) {
            return new WP_Error('pg_all_duplicates', __('Mọi mục đã chọn đều đã có bài. Nếu bài hoặc sản phẩm có sẵn đang có bài nháp chưa đăng, hãy đăng hoặc xoá bài nháp đó trước.', 'spg'));
        }
        if ($input['start'] ?? true) {
            foreach (array_unique(array_column($articles, 'category')) as $category) {
                if (!$this->article_prompts_ready($partner_id, $category)) {
                    return $this->missing_prompt_error();
                }
            }
        }

        $created = 0;
        $warnings = [];
        foreach ($articles as $article) {
            $post_id = $this->create_article_item($partner_id, $article['keywords'], $article);
            if (!$post_id) {
                continue;
            }
            $created++;
            $warning = $this->product_data_warning($post_id);
            if ($warning !== '') {
                $warnings[$warning] = ($warnings[$warning] ?? 0) + 1;
            }
            if ($input['start'] ?? true) {
                $this->start_article($post_id);
            }
        }

        return $created
            ? ['created' => $created, 'skipped' => $skipped, 'warnings' => $warnings]
            : new WP_Error('pg_article_insert_failed', __('Không thể tạo bài viết.', 'spg'));
    }
}
