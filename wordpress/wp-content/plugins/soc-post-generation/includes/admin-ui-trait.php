<?php
require_once __DIR__ . '/admin-meta-boxes-trait.php';
require_once __DIR__ . '/partner-media-import-trait.php';

trait SOCPostGenerationAdminUiTrait
{
    use SOCPostGenerationMetaBoxesTrait;
    use SOCPostGenerationPartnerMediaImportTrait;

    public function the_content($content)
    {
        $check = true;
        if (is_singular('post_generation_item') && $check) {
            $post_id = get_the_ID();
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

            $content = $this->handle_content($post_id, $partner_id, false, [], true);

            ob_start();
            include self::TEMPLATES_PATH . 'addon_the_content.php';
            $addon_html = ob_get_contents();
            ob_end_clean();

            $content = $addon_html . $content;
        } elseif (
            !class_exists('SOC_Post_API') // Plugin Post API tự hiển thị audio và gallery.
            && is_singular()
            && get_the_ID() === get_queried_object_id()
            && get_post_meta(get_the_ID(), '_pg_source_item', true)
        ) {
            ob_start();
            include self::TEMPLATES_PATH . 'addon_the_content.php';
            $content = ob_get_clean() . $content;
        }
        return $content;
    }

    public function admin_enqueue_scripts($hook_suffix)
    {
        if (in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
            $screen = get_current_screen();
            if ($screen && in_array($screen->post_type, ['post_generation', 'post_generation_item'], true)) {
                wp_enqueue_media();
                if (
                    $screen->post_type === 'post_generation'
                    && in_array('administrator', (array) wp_get_current_user()->roles, true)
                    && current_user_can('upload_files')
                ) {
                    wp_enqueue_script('pg-manual-video', self::js_uri() . 'manual-video.js', ['jquery', 'media-views'], self::VERSION, true);
                    wp_localize_script('pg-manual-video', 'pgManualVideo', [
                        'ajaxurl' => admin_url('admin-ajax.php'),
                        'nonce' => wp_create_nonce('pg_manual_video_generate'),
                    ]);
                }
            }
        }

        if ($hook_suffix == 'post.php' || $hook_suffix == 'edit.php') {
            wp_enqueue_editor();
            wp_enqueue_style('pg-post', self::css_uri() .  'post.css', array(), time());
            wp_enqueue_script('pg-post', self::js_uri() .  'post.js', array('jquery', 'pg'), time());
        }
        if (!in_array($hook_suffix, ['upload.php'])) {
            wp_enqueue_script('pg', self::js_uri() . 'admin.js', ['jquery', 'jquery-ui-sortable'], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/js/admin.js'));
        }

        $object_script = [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'ajaxNonce' => wp_create_nonce('pg_ajax'),
            'pushCmsNonce' => wp_create_nonce('pg_push_cms'),
            'mediaListStatusNonce' => wp_create_nonce('pg_partner_media_list_status'),
        ];
        wp_localize_script('pg', 'pg', $object_script);
        wp_enqueue_style('pg', self::css_uri() . 'admin.css', array(),  self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/css/admin.css'));
        if (in_array(get_current_screen()->id ?? '', ['post_generation', 'gemini_api'], true)) {
            wp_enqueue_style('pg-config', self::css_uri() . 'config.css', ['pg'], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/css/config.css'));
            wp_enqueue_script('pg-config', self::js_uri() . 'config.js', ['pg'], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/js/config.js'), true);
        }
    }

    public function post_submitbox_misc_actions($post)
    {
        if ($post->post_type == 'post_generation') {
            if ($this->pg_can_create_manual_video((int) $post->ID)) {
                echo '<div class="misc-pub-section pg-misc pg-manual-video"><i class="dashicons dashicons-format-video"></i> <a href="#" data-post-id="' . esc_attr($post->ID) . '">';
                esc_html_e('Tạo Video', 'spg');
                echo '</a></div>';
            }
        }
        if ($post->post_type == 'post_generation_item') {
            $this->render_length_report($post->ID);
            $allow_audio = $this->allow_create_audio($post->ID);
            $allow_gallery = $this->allow_create_gallery($post->ID);
            $allow_thumbnail = $this->allow_create_thumbnail($post->ID);
            $allow_video = $this->allow_create_video($post->ID);
            if ($allow_audio) {
                echo '<div class="misc-pub-section pg-misc pg-generate-summary-audio"><i class="dashicons dashicons-microphone"></i><a href="#" data-post-id="' . $post->ID . '">';
                _e('Tạo audio tóm tắt', 'spg');
                echo '</a></div>';
            }
            if ($allow_gallery) {
                echo '<div class="misc-pub-section pg-misc pg-generate-images"><i class="dashicons dashicons-format-gallery"></i><a href="#" data-post-id="' . $post->ID . '">';
                _e('Tạo gallery bài viết', 'spg');
                echo '</a></div>';
            }
            if ($allow_thumbnail) {
                echo '<div class="misc-pub-section pg-misc pg-generate-thumbnail"><i class="dashicons dashicons-format-image"></i><a href="#" data-post-id="' . $post->ID . '">';
                _e('Tạo ảnh đại diện', 'spg');
                echo '</a></div>';
            }
            if ($allow_video) {
                echo '<div class="misc-pub-section pg-misc pg-generate-video"><i class="dashicons dashicons-format-video"></i><a href="#" data-post-id="' . $post->ID . '">';
                _e('Tạo video', 'spg');
                echo '</a></div>';
            }
            echo '<div class="misc-pub-section pg-misc pg-view-output"><i class="dashicons dashicons-media-text"></i><a href="#" data-post-id="' . $post->ID . '">';
            _e('Xem dữ liệu đầu ra', 'spg');
            echo '</a></div>';
            echo '<div class="misc-pub-section pg-misc pg-push-cms"><i class="dashicons dashicons-cloud-upload"></i><a href="#" data-post-id="' . $post->ID . '">';
            echo esc_html($this->get_item_site_target($post->ID) ? __('Đăng lên website', 'spg') : __('Push CMS', 'spg'));
            echo '</a></div>';
            $summary_text = [];
            if ($allow_audio) {
                $summary_text[] = 'Audio';
            }
            if ($allow_gallery) {
                $summary_text[] = 'Gallery';
            }
            if ($allow_thumbnail) {
                $summary_text[] = 'Thumbnail';
            }
            if ($allow_video) {
                $summary_text[] = 'Video';
            }
            if (count($summary_text) > 1) {
                $summary_text = sprintf(
                    __('Tạo %s và đăng bài', 'spg'),
                    implode(', ', $summary_text)
                );
            } else {
                $summary_text = '';
            }
            if ($summary_text) {
                echo '<div class="misc-pub-section pg-misc pg-push-cms-auto"><i class="dashicons dashicons-cloud-upload"></i><a href="#" data-post-id="' . $post->ID . '">' . $summary_text . '</a></div>';
            }
            if ($this->allow_create_doc($post->ID)) {
                echo '<div class="misc-pub-section pg-misc pg-create-doc"><i class="dashicons dashicons-media-text"></i><a href="#" data-post-id="' . $post->ID . '">';
                _e('Tạo Google Document', 'spg');
                echo '</a></div>';
            }
        }
    }

    private function allow_create_doc(int $post_id, int $partner_id = 0)
    {
        if ($partner_id <= 0) {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        }
        $allow_create_doc = intval(get_post_meta($partner_id, 'pg_google_doc_allow', true));
        return $allow_create_doc;
    }

    private function allow_create_audio(int $post_id, int $partner_id = 0)
    {
        if ($partner_id <= 0) {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        }
        $allow_create_doc = intval(get_post_meta($partner_id, 'pg_article_audio_allow', true));
        return $allow_create_doc;
    }

    private function allow_create_gallery(int $post_id, int $partner_id = 0)
    {
        if ($partner_id <= 0) {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        }
        $allow_create_doc = intval(get_post_meta($partner_id, 'pg_article_gallery_allow', true));
        return $allow_create_doc;
    }

    private function allow_create_thumbnail(int $post_id, int $partner_id = 0): bool
    {
        if ($post_id <= 0) {
            return false;
        }
        if ($partner_id <= 0) {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        }
        if ($partner_id <= 0) {
            return false;
        }
        if ((int) get_post_meta($partner_id, 'pg_article_thumbnail_allow', true) !== 1) {
            return false;
        }
        $pg_thumbnail_prompt = $this->get_scoped_image_setting('pg_thumbnail_prompt', $partner_id, 'thumbnail', $post_id);
        $pg_thumbnail_example = (int) $this->get_scoped_image_setting('pg_thumbnail_example', $partner_id, 'thumbnail', $post_id);
        return $pg_thumbnail_example > 0 && !empty($pg_thumbnail_prompt);
    }

    private function allow_create_video(int $post_id, int $partner_id = 0)
    {
        if ($partner_id <= 0) {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        }
        $allow = intval(get_post_meta($partner_id, 'pg_article_video_allow', true));
        return $allow;
    }

    private function register_post_type_label(string $name)
    {
        $lower = mb_strtolower($name, 'UTF-8');

        return [
            'name'               => $name,
            'singular_name'      => $name,
            'menu_name'          => $name,
            'add_new'            => sprintf(__('Thêm %s mới', 'spg'), $lower),
            'add_new_item'       => sprintf(__('Thêm %s mới', 'spg'), $lower),
            'edit_item'          => sprintf(__('Chỉnh sửa thông tin %s', 'spg'), $lower),
            'new_item'           => sprintf(__('%s mới', 'spg'), $name),
            'view_item'          => sprintf(__('Xem %s', 'spg'), $lower),
            'search_items'       => sprintf(__('Tìm %s', 'spg'), $lower),
            'not_found'          => sprintf(__('Không tìm thấy %s', 'spg'), $lower),
            'not_found_in_trash' => sprintf(__('Không có %s trong thùng rác', 'spg'), $lower),
        ];
    }

    private function register_post_types()
    {
        //Công trình
        $post_types = [];
        $post_types['post_generation'] = array(
            'labels' => $this->register_post_type_label(__('Cấu hình viết bài', 'spg')),
            'description' => __('Danh sách cấu hình viết bài', 'spg'),
            'public' => false,
            'hierarchical' => false,
            'publicly_queryable' => false,
            'menu_position' => 5,
            'supports' => array(
                'title',
            ),
            'has_archive' => false,
            'show_ui' => true,
            'show_in_admin_bar' => false,
            'show_in_nav_menus' => false,
            'menu_icon' => 'dashicons-rest-api',
            'rewrite' => false,
            'query_var' => false,
        );

        $post_types['post_generation_item'] = array(
            'labels' => $this->register_post_type_label(__('Bài viết', 'spg')),
            'description' => __('Danh sách bài viết', 'spg'),
            'public' => true,
            'hierarchical' => false,
            'publicly_queryable' => true,
            'menu_position' => 5,
            'supports' => array(
                'title',
                'thumbnail',
                'editor',
                'excerpt',
                'revisions'
            ),
            'show_in_menu' => 'edit.php?post_type=post_generation',
            'has_archive' => false,
            'rewrite' => [
                'slug' => 'content',
                'with_front' => false,
            ],
            'show_in_admin_bar' => true,
            'show_in_nav_menus' => false,
            'menu_icon' => 'dashicons-clipboard',
            'query_var' => true,
        );

        $post_types['gemini_api'] = array(
            'labels' => array_merge($this->register_post_type_label(__('API key', 'spg')), ['menu_name' => __('Danh sách API', 'spg')]),
            'description' =>  __('Danh sách API key Gemini và Agnes', 'spg'),
            'public' => false,
            'hierarchical' => false,
            'publicly_queryable' => false,
            'menu_position' => 5,
            'supports' => [
                'revisions'
            ],
            'show_in_menu' => 'edit.php?post_type=post_generation',
            'has_archive' => false,
            'show_ui' => true,
            'show_in_admin_bar' => false,
            'show_in_nav_menus' => false,
            'rewrite' => false,
            'query_var' => false,
        );

        if (!empty($post_types)) {
            foreach ($post_types as $key => $type) {
                register_post_type($key, $type);
            }
        }
    }

    function register_taxonomies()
    {
        //Bảng màu
        $taxonomies = array();

        $taxonomies['post_generation_item_cat'] = [
            'label'             => __('Danh mục bài viết', 'spg'),
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => false,
            'query_var'         => true,
            'rewrite'           => false,
            'post_type' => 'post_generation_item',
            'capabilities' => [
                'manage_terms' => 'manage_pg_partner',
                'edit_terms'   => 'manage_pg_partner',
                'delete_terms' => 'manage_pg_partner',
                'assign_terms' => 'edit_post_generation_items',
            ],
        ];

        if (!empty($taxonomies)) {
            foreach ($taxonomies as $key => $taxonomy) {
                register_taxonomy($key, $taxonomy['post_type'], $taxonomy);
            }
        }
    }

    public function gemini_api_add_columns($columns)
    {
        $new_columns = [];

        foreach ($columns as $key => $label) {

            if ($key === 'title') {
                $new_columns['key'] = __('API Key', 'spg');
                $new_columns['provider'] = __('Loại', 'spg');
                $new_columns['limit'] = __('Trạng thái', 'spg');
                $new_columns['last_call'] = __('Lần gọi gần nhất', 'spg');
            } else {
                $new_columns[$key] = $label;
            }
        }
        return $new_columns;
    }

    public function gemini_api_render_columns($column, $post_id)
    {
        switch ($column) {
            case 'key':
                $api_key = get_post_meta($post_id, 'pg_gemini_api_key', true);
                echo esc_html($this->mask_secret((string) $api_key));
                break;
            case 'provider':
                $providers = self::api_provider_options();
                echo esc_html($providers[get_post_meta($post_id, 'pg_api_provider', true)] ?? $providers['gemini']);
                break;
            case 'limit':
                if (get_post_status($post_id) !== 'publish') {
                    $call = get_post_meta($post_id, 'pg_api_last_call', true);
                    $invalid = is_array($call) && in_array((int) ($call['status'] ?? 0), [400, 401, 403], true);
                    if (get_post_meta($post_id, 'pg_api_off_reason', true) === 'no_quota' && is_array($call) && (int) ($call['status'] ?? 0) === 429) {
                        esc_html_e('Đã tắt: Google cấp cho dự án của key 0 lượt. Bật thanh toán hoặc đổi key rồi đăng lại để dùng.', 'spg');
                        break;
                    }
                    if ($invalid && stripos((string) ($call['message'] ?? ''), 'free tier is not available') !== false) {
                        esc_html_e('Đã tắt: dự án của key không có gói miễn phí. Bật thanh toán hoặc đổi key rồi đăng lại để dùng.', 'spg');
                        break;
                    }
                    echo esc_html($invalid ? __('Đã tắt: key không hợp lệ. Sửa key rồi đăng lại để dùng.', 'spg') : __('Đang tắt', 'spg'));
                    break;
                }
                $until = (string) get_post_meta($post_id, 'gemini_limit', true);
                $time = $until !== '' ? strtotime($until . ' UTC') : 0;
                $errors = get_post_meta($post_id, 'error_log', true);
                $errors = is_array($errors) ? count($errors) : 0;
                $text = $time > time()
                    ? sprintf(__('Tạm nghỉ đến %s', 'spg'), wp_date('H:i d/m', $time))
                    : __('Sẵn sàng', 'spg');
                if ($errors) {
                    $text .= ' · ' . sprintf(__('%d lỗi', 'spg'), $errors);
                }
                echo esc_html($text);
                break;
            case 'last_call':
                $call = get_post_meta($post_id, 'pg_api_last_call', true);
                if (!is_array($call) || empty($call['time'])) {
                    echo esc_html__('Chưa có lượt gọi', 'spg');
                    break;
                }
                $status = (int) ($call['status'] ?? 0);
                $reasons = [
                    0 => __('không kết nối được', 'spg'),
                    400 => __('yêu cầu hoặc key không hợp lệ', 'spg'),
                    401 => __('key sai', 'spg'),
                    402 => __('hết credit', 'spg'),
                    403 => __('key bị từ chối', 'spg'),
                    404 => __('không có model này', 'spg'),
                    429 => __('hết lượt hoặc gọi quá nhanh', 'spg'),
                    432 => __('hết credit của gói', 'spg'),
                    433 => __('hết hạn mức trả thêm', 'spg'),
                    500 => __('máy chủ AI lỗi', 'spg'),
                    503 => __('máy chủ AI quá tải', 'spg'),
                ];
                if ($status === 200) {
                    $label = __('Thành công', 'spg');
                } else {
                    $label = $status ? sprintf(__('Lỗi %d', 'spg'), $status) : __('Lỗi', 'spg');
                    $label .= isset($reasons[$status]) ? ': ' . $reasons[$status] : '';
                }
                printf(
                    '<span style="color:%s;font-weight:600">%s</span><br><small>%s · %s</small>',
                    $status === 200 ? '#007017' : '#b32d2e',
                    esc_html($label),
                    esc_html(wp_date('H:i:s d/m/Y', (int) $call['time'])),
                    esc_html((string) ($call['model'] ?? ''))
                );
                $purpose = SOCGemini::apiPurposeLabels()[$call['purpose'] ?? ''] ?? '';
                $related = (int) ($call['post_id'] ?? 0);
                $related_title = $related ? get_post_field('post_title', $related, 'raw') : '';
                if ($purpose !== '' || $related_title) {
                    $link = $related_title ? get_edit_post_link($related) : '';
                    echo '<br><small>' . esc_html($purpose);
                    if ($related_title) {
                        echo esc_html($purpose !== '' ? ': ' : '');
                        $short = esc_html(mb_strimwidth((string) $related_title, 0, 60, '…'));
                        echo $link ? '<a href="' . esc_url($link) . '">' . $short . '</a>' : $short;
                    }
                    echo '</small>';
                }
                if (!empty($call['message'])) {
                    echo '<br><small>' . esc_html(mb_strimwidth((string) $call['message'], 0, 120, '…')) . '</small>';
                }
                break;
        }
    }

    public function post_generation_item_add_columns($columns)
    {
        $new_columns = [];

        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;

            if ($key === 'title') {
                $new_columns['partner'] = __('Cấu hình', 'spg');
                $new_columns['target'] = __('Đăng vào', 'spg');
                $new_columns['status'] = __('Trạng thái', 'spg');
            }
        }

        return $new_columns;
    }

    public function post_generation_item_render_columns($column, $post_id)
    {
        if ($column === 'partner') {
            echo get_post_field('post_title', intval(get_post_meta($post_id, 'pg_partner', true)), 'raw');
        } elseif ($column === 'target') {
            $site_post_id = $this->get_site_post_id((int) $post_id);
            $type = $site_post_id
                ? get_post_type($site_post_id)
                : ($this->get_item_site_target((int) $post_id)['post_type'] ?? '');
            $type_object = $type ? get_post_type_object($type) : null;
            echo esc_html($type_object ? $type_object->labels->singular_name : '—');
            if ($site_post_id) {
                printf(
                    '<br><a href="%s">%s</a>',
                    esc_url(admin_url("post.php?post={$site_post_id}&action=edit")),
                    esc_html__('Mở bài đã đăng', 'spg')
                );
                $view_url = $this->get_site_post_view_url((int) $post_id);
                if ($view_url !== '') {
                    printf(
                        ' | <a href="%s" target="_blank" rel="noopener">%s</a>',
                        esc_url($view_url),
                        get_post_status($site_post_id) === 'publish' ? esc_html__('Xem nhanh', 'spg') : esc_html__('Xem nhanh (bản nháp)', 'spg')
                    );
                }
            }
        } elseif ($column === 'status') {
            echo $this->check_process_status_html($post_id);
            echo $this->render_partner_media_list_status((int) $post_id);
        }
    }

    private function render_partner_media_list_status(int $post_id): string
    {
        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        $status = $job['status'] ?? '';
        $total = count($job['files'] ?? []);
        $processed = max(0, min((int) ($job['processed'] ?? 0), $total));

        switch ($status) {
            case 'pending':
                $label = sprintf(__('Đang nhập media (%1$d/%2$d)', 'spg'), $processed, $total);
                return sprintf(
                    '<div class="pg-media-list-status" data-post-id="%1$d" style="margin-top:4px;">'
                    . '<progress value="%2$d" max="%3$d" aria-label="%4$s" style="width:100px;vertical-align:middle;"></progress> %5$s</div>',
                    $post_id,
                    $processed,
                    max(1, $total),
                    esc_attr($label),
                    esc_html($label)
                );
            case 'complete':
                $label = sprintf(__('Đã nhập đủ media (%d tệp)', 'spg'), $total);
                return '<div style="margin-top:4px;color:#008000;">' . esc_html($label) . '</div>';
            case 'partial':
            case 'failed':
                $label = sprintf(__('Nhập media có lỗi (%1$d/%2$d đã xử lý)', 'spg'), $processed, $total);
                return '<div style="margin-top:4px;color:#b32d2e;">' . esc_html($label) . '</div>';
            default:
                return '';
        }
    }

    public function pg_partner_media_list_status(): void
    {
        check_ajax_referer('pg_partner_media_list_status', 'nonce');

        $post_ids = isset($_POST['post_ids']) && is_array($_POST['post_ids']) ? $_POST['post_ids'] : [];
        $data = [];
        foreach (array_unique(array_map('absint', array_filter($post_ids, 'is_scalar'))) as $post_id) {
            if ($post_id > 0 && get_post_type($post_id) === 'post_generation_item' && current_user_can('read_post', $post_id)) {
                $data[$post_id] = $this->render_partner_media_list_status($post_id);
            }
        }

        wp_send_json_success($data);
    }

    private function check_process_status_html($post_id)
    {
        $message = '';
        $success = '';
        $status = (int) get_post_meta($post_id, 'pg_crawl_status', true);
        $percent = (int) get_post_meta($post_id, 'pg_crawl_percent', true);
        $max_percent = 100;
        $min_percent = 0;
        $addon_percent = 1;
        $process_bar = true;
        if ($status === 1) {
            $step_map = $this->generator_step_map();
            $step = (int) get_post_meta($post_id, 'pg_crawl_step', true);
            $step = max(0, min($step, count($step_map) - 1));
            [$method, $title] = $step_map[$step] ?? [null, __('Hoàn tất tạo nội dung', 'spg')];
            $max_percent = ceil(100 * ($step + 1) / count($step_map));
            $min_percent = ceil(100 * $step / count($step_map));
            $message = "{$title}";
            // Bước này tra nguồn trước rồi mới lập dàn ý; tra nguồn thường lâu hơn nên báo riêng.
            if ($method === 'handle_article_outline') {
                $message = $this->research_finished((int) $post_id, (int) get_post_meta($post_id, 'pg_partner', true))
                    ? __('Đang tạo dàn ý', 'spg')
                    : __('Đang tra nguồn', 'spg');
            }
        } elseif ((int) get_post_meta($post_id, 'pg_handle_push_cms_auto', true) > 0) {
            $step = (int) get_post_meta($post_id, 'pg_handle_push_cms_auto', true);
            if ($step == 1) {
                $gallery = intval(get_post_meta($post_id, 'pg_handle_push_cms_auto_gallery', true));
                $audio = intval(get_post_meta($post_id, 'pg_handle_push_cms_auto_audio', true));
                $thumbnail = intval(get_post_meta($post_id, 'pg_handle_push_cms_auto_thumbnail', true));
                $full_step = 5;
                $availabel_step = 1;
                $component_per = 1;
                $addon = [];
                if ($audio) {
                    $addon[] = "Audio";
                    $availabel_step++;
                }
                if ($gallery) {
                    $addon[] = "Gallery";
                    $component_per = 2;
                    $availabel_step += 2;
                }
                if ($thumbnail) {
                    $addon[] = "Thumbnail";
                    $availabel_step++;
                }
                if (!empty($addon)) {
                    $addon_text = implode(", ", $addon);
                } else {
                    $addon_text = '';
                }
                if (count($addon) > 0) {
                    $addon_percent = rand(2, 4);
                    $message = sprintf(__('Tạo %s để đăng bài', 'spg'), $addon_text);
                } else {
                    $addon_percent = rand(3, 6);
                    $message = __('Đang đăng bài', 'spg');
                }
                $percent += $addon_percent;
                $step = $full_step - $availabel_step;
                $max_percent = ceil(100 * ($step + $component_per) / $full_step);
                $min_percent = ceil(100 * $step / $full_step);
            } else {
                $success = __('Đã đăng bài', 'spg');
            }
        } elseif ((int) get_post_meta($post_id, 'pg_handle_create_google_doc', true) > 0) {
            $process_bar = false;
            $step = (int) get_post_meta($post_id, 'pg_handle_create_google_doc', true);
            if ($step == 1) {
                $message = __('Đang tiến hành tạo Google Document', 'spg');
            } else {
                $percent = 100;
                $url = get_post_meta($post_id, 'pg_handle_create_google_doc_url', true);
                $error = get_post_meta($post_id, 'pg_handle_create_google_doc_error', true);
                if ($url) {
                    $success = __('Đã tạo Google Document', 'spg');
                } else {
                    $message = $error;
                }
            }
        } elseif ($status === 0 && !$this->article_has_content((int) $post_id)) {
            return esc_html__('Chưa viết', 'spg');
        } elseif (!$this->article_has_content((int) $post_id) && get_post_meta($post_id, 'pg_article_error', true)) {
            return '<span style="color:#b32d2e">' . esc_html__('Đã dừng, mở bài để xem lý do', 'spg') . '</span>';
        } else {
            $success = __('Hoàn tất', 'spg');
        }
        if ($message) {
            if ($process_bar) {
                if ($percent >= $max_percent - 1) {
                    $percent = $max_percent - 1;
                } elseif ($percent < $min_percent) {
                    $percent = $min_percent + 1;
                } else {
                    $percent += $addon_percent;
                }
                if ($percent >= $max_percent - 1) {
                    $percent = $max_percent - 1;
                }
                update_post_meta($post_id, 'pg_crawl_percent', $percent);
                $html = sprintf(
                    '<span class="pg-gen-processing" data-post-id="%1$d">
                        <span class="pg-gen-processing-bar-row">
                            <span class="pg-gen-processing-track">
                                <span class="pg-gen-processing-fill" style="width:%2$d%%;"></span>
                            </span>
                            <span class="pg-gen-processing-percent">%2$d%%</span>
                        </span>
                        <span class="pg-gen-processing-label">%3$s</span>
                    </span>',
                    $post_id,
                    $percent,
                    esc_html($message)
                );
            } else {
                $html = sprintf(
                    '<span class="pg-gen-processing pg-gen-processing-only-label" data-post-id="%1$d">
                        <b>%2$s</b>
                    </span>',
                    $post_id,
                    esc_html($message)
                );
            }
            return $html;
        }
        if ($success) {
            return '<span style="color: green">' . $success . '</span>';
        }
        return '';
    }

    public function partner_filter()
    {
        global $typenow;

        if ($typenow !== 'post_generation_item') {
            return;
        }

        $selected = $_GET['pg_partner'] ?? '';

        $partners = get_posts([
            'post_type' => 'post_generation',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        echo '<select name="pg_partner">';
        echo '<option value="">';
        _e('Tất cả cấu hình', 'spg');
        echo '</option>';

        foreach ($partners as $partner) {
            printf(
                '<option value="%d" %s>%s</option>',
                $partner->ID,
                selected($selected, $partner->ID, false),
                esc_html($partner->post_title)
            );
        }

        echo '</select>';
    }

    public function filter_by_partner($query)
    {
        global $pagenow;

        if (
            !is_admin()
            || $pagenow !== 'edit.php'
            || $query->get('post_type') !== 'post_generation_item'
            || empty($_GET['pg_partner'])
        ) {
            return;
        }

        $query->set('meta_query', [
            [
                'key' => 'pg_partner',
                'value' => intval($_GET['pg_partner']),
                'compare' => '=',
                'type' => 'NUMERIC',
            ],
        ]);
    }

    public function action_scheduler_queue_runner_concurrent_batches()
    {
        return 12;
    }

    public function action_scheduler_queue_runner_batch_size()
    {
        return 2;
    }

    public function action_scheduler_queue_runner_time_limit()
    {
        return 180;
    }

    public function cron_schedules($schedules)
    {
        $schedules['pg_schedule_article'] = array(
            'interval' => 60,
            'display' => __('Post Generation - Every Minute', 'spg')
        );
        $schedules['pg_schedule_article_10s'] = array(
            'interval' => 10,
            'display' => __('Post Generation - Every 10 Seconds', 'spg')
        );
        $minute = 15;
        $schedules['pg_schedule_partner'] = array(
            'interval' => 60 * $minute,
            'display' => __('Post Generation - Every 15 Minutes', 'spg')
        );
        return $schedules;
    }


    public function set_partner_schedule(): void
    {
        $partners = get_posts([
            'post_type' => 'post_generation',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);

        if (empty($partners)) {
            return;
        }

        foreach ($partners as $partner_id) {
            $this->soc_add_event('pg_handle_article', [$partner_id], 'pg_schedule_article');
        }
        spawn_cron();
    }

    public function register_api_route(): void
    {
        $media_url = ['type' => 'string', 'minLength' => 1, 'maxLength' => 4096];
        register_rest_route('pg/v1', '/post-generation-items', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'create_partner_post_generation_item'],
            'permission_callback' => [$this, 'authorize_partner_post_generation_item'],
            'args' => [
                'title' => ['type' => 'string', 'required' => true],
                'content' => ['type' => 'string', 'required' => true],
                'excerpt' => ['type' => 'string', 'default' => ''],
                'slug' => ['type' => 'string'],
                'thumbnail' => $media_url,
                'gallery' => ['type' => 'array', 'items' => $media_url, 'maxItems' => 10],
                'audio' => $media_url,
                'video' => $media_url,
                'category' => [
                    'type' => ['string', 'integer'],
                    'minLength' => 1,
                    'maxLength' => 200,
                    'minimum' => 1,
                ],
                'meta_title' => ['type' => 'string'],
                'meta_description' => ['type' => 'string'],
                'focus_keyword' => ['type' => 'string'],
            ],
        ]);

        register_rest_route('pg/v1', '/post-generation-items/(?P<id>[1-9][0-9]*)/media', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_partner_article_media_status'],
            'permission_callback' => [$this, 'authorize_partner_post_generation_item'],
            'args' => ['id' => ['type' => 'integer', 'minimum' => 1]],
        ]);

        register_rest_route('pg/v1', '/pull-link-cms', [
            'methods' => WP_REST_Server::CREATABLE, // thay string 'POST'
            'callback' => [$this, 'pull_link_cms'], // bỏ get_instance()
            'permission_callback' => '__return_true',
            'args' => [
                'post_id' => [
                    'required' => true,
                    'sanitize_callback' => 'absint',
                ],
                'link' => [
                    'required' => true,
                    'sanitize_callback' => 'esc_url_raw',
                ],
            ],
        ]);

        // register_rest_route('pg/v1', '/get-api-key', [
        //     'methods' => WP_REST_Server::READABLE, // thay string 'GET'
        //     'callback' => [$this, 'get_api_key'], // bỏ get_instance()
        //     'permission_callback' => '__return_true',
        //     'args' => [],
        // ]);
    }

    public function authorize_partner_post_generation_item(WP_REST_Request $request): bool|WP_Error
    {
        $partner = $this->get_srcset_request_partner($request);
        return is_wp_error($partner) ? $partner : true;
    }

    private function get_srcset_request_partner(WP_REST_Request $request): WP_Post|WP_Error
    {
        $authorization = (string) $request->get_header('authorization');
        if (preg_match('/\A(?i:Bearer) +(pg_([1-9][0-9]*)\.[a-f0-9]{64})\z/', $authorization, $matches)) {
            $partner_id = (int) $matches[2];
            $partner = (string) $partner_id === $matches[2] ? get_post($partner_id) : null;
            if (
                $partner instanceof WP_Post
                && $partner->post_type === 'post_generation'
                && in_array($partner->post_status, ['publish', 'private'], true)
            ) {
                $token = $this->get_partner_srcset_token($partner_id);
                if ($token !== '' && hash_equals($token, $matches[1])) {
                    return $partner;
                }
            }
        }

        return new WP_Error('pg_invalid_srcset_token', __('Srcset Token không hợp lệ.', 'spg'), ['status' => 401]);
    }

    public function create_partner_post_generation_item(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $partner = $this->get_srcset_request_partner($request);
        if (is_wp_error($partner)) {
            return $partner;
        }

        $title = sanitize_text_field($request->get_param('title'));
        // Partner HTML must not invoke Gutenberg blocks or shortcodes during preview or export.
        $content = preg_replace('/<!--.*?(?:-->|\z)/s', '', $request->get_param('content'));
        $content = strtr(wp_kses_post($content), ['[' => '&#91;', ']' => '&#93;']);
        $excerpt = sanitize_textarea_field($request->get_param('excerpt'));
        if ($title === '' || trim($content) === '') {
            return new WP_Error('pg_empty_article', __('Cần cung cấp tiêu đề và nội dung bài viết.', 'spg'), ['status' => 400]);
        }

        $partner_id = (int) $partner->ID;
        $files = $this->get_partner_article_media_files($request, $content);
        if (is_wp_error($files)) {
            return $files;
        }
        $meta = ['pg_partner' => $partner_id, '_pg_srcset_ingested' => 1];

        $category = $this->resolve_partner_article_category($request->get_param('category'), $partner_id);
        if (is_wp_error($category)) {
            return $category;
        }
        if ($category instanceof WP_Term) {
            $meta['pg_crawl_category'] = $category->name;
        }

        $seo_fields = [
            'meta_title' => 'rank_math_title',
            'meta_description' => 'rank_math_description',
            'focus_keyword' => 'rank_math_focus_keyword',
        ];
        foreach ($seo_fields as $field => $key) {
            $value = $request->get_param($field);
            if ($value !== null) {
                $meta[$key] = sanitize_text_field($value);
            }
        }

        $post_id = wp_insert_post(wp_slash([
            'post_type' => 'post_generation_item',
            'post_status' => 'draft',
            'post_author' => 0,
            'post_title' => $title,
            'post_name' => sanitize_title((string) $request->get_param('slug')) ?: sanitize_title($title),
            'post_content' => $content,
            'post_excerpt' => $excerpt,
            'meta_input' => $meta,
        ]), true);

        if (is_wp_error($post_id) || !$post_id) {
            return new WP_Error('pg_article_insert_failed', __('Không thể tạo bài viết.', 'spg'), ['status' => 500]);
        }

        foreach ($meta as $key => $value) {
            $expected = is_array($value) ? $value : (string) $value;
            $stored = get_post_meta($post_id, $key, true);
            if ($stored !== $expected) {
                wp_delete_post($post_id, true);
                return new WP_Error('pg_article_meta_failed', __('Không thể lưu metadata của bài viết.', 'spg'), ['status' => 500]);
            }
        }

        if ($category instanceof WP_Term) {
            $assigned = wp_set_object_terms($post_id, [(int) $category->term_id], 'post_generation_item_cat');
            if (is_wp_error($assigned) || !$assigned) {
                wp_delete_post($post_id, true);
                return new WP_Error('pg_article_category_failed', __('Không thể gắn danh mục cho bài viết.', 'spg'), ['status' => 500]);
            }
        }

        if ($files && !$this->start_partner_article_media_import($post_id, $files)) {
            wp_delete_post($post_id, true);
            return new WP_Error('pg_article_media_queue_failed', __('Không thể lên lịch nhập media cho bài viết.', 'spg'), ['status' => 500]);
        }
        if (!$files) {
            $this->queue_srcset_article_cms_push($post_id, $partner_id);
        }

        $data = [
            'post_id' => $post_id,
            'partner_id' => $partner_id,
            'status' => 'draft',
        ];
        if ($files) {
            $data['media_status'] = 'pending';
            $data['media_status_url'] = rest_url("pg/v1/post-generation-items/{$post_id}/media");
        }

        return new WP_REST_Response($data, 201);
    }

    private function resolve_partner_article_category(string|int|null $category, int $partner_id): WP_Term|WP_Error|null
    {
        if ($category === null) {
            return null;
        }

        if (is_string($category)) {
            $name = sanitize_text_field($category);
            if ($name === '') {
                return new WP_Error('pg_invalid_article_category', __('Tên danh mục không được để trống.', 'spg'), ['status' => 400]);
            }

            $category = (int) $this->create_simple_post_cat($name, $partner_id);
            if ($category <= 0) {
                return new WP_Error('pg_article_category_create_failed', __('Không thể tạo danh mục cho đối tác này.', 'spg'), ['status' => 500]);
            }
        }

        $term = get_term($category, 'post_generation_item_cat');
        if (!$term instanceof WP_Term || (int) get_term_meta($category, 'pg_partner', true) !== $partner_id) {
            return new WP_Error('pg_invalid_article_category', __('Danh mục không hợp lệ cho đối tác này.', 'spg'), ['status' => 400]);
        }

        return $term;
    }

    public function get_api_key()
    {
        $gemini = new SOCGemini();
        $api_key = $gemini->getAPIKey();
        $model = $gemini->checkModel($api_key);
        if (!$model) {
            $api_key = '';
        }
        return new WP_REST_Response([
            'success' => true,
            'api_key' => $api_key,
        ], 200);
    }

    public function pull_link_cms(WP_REST_Request $request): WP_REST_Response
    {
        $post_id = $request->get_param('post_id');
        $link_cms = $request->get_param('link');

        $post = get_post($post_id);
        if ($post === null || $post->post_type !== 'post_generation_item') {
            return new WP_REST_Response(['success' => false, 'message' => __('Post not found', 'spg')], 404);
        }

        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (!$this->is_valid_partner($partner_id)) {
            return new WP_REST_Response(['success' => false, 'message' => __('Partner not found', 'spg')], 404);
        }

        $webhook_url = get_post_meta($partner_id, 'pg_webhook', true);
        if (!$webhook_url) {
            return new WP_REST_Response(['success' => false, 'message' => __('Webhook URL not found', 'spg')], 404);
        }

        $domain = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (!$domain) {
            return new WP_REST_Response(['success' => false, 'message' => __('Domain not found', 'spg')], 404);
        }

        $webhook_host = parse_url($webhook_url, PHP_URL_HOST);
        $origin_host  = parse_url($domain, PHP_URL_HOST);

        if (!$webhook_host || !$origin_host || strcasecmp($webhook_host, $origin_host) !== 0) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Domain không khớp với Webhook URL đã đăng ký', 'spg'),
            ], 403);
        }

        update_post_meta($post_id, 'pg_link_cms', wp_slash($link_cms));

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Pull link CMS thành công', 'spg'),
        ], 200);
    }

    // Extract validation dùng chung cho cả REST và AJAX
    private function is_valid_partner(int $partner_id): bool
    {
        return $partner_id > 0 && get_post_type($partner_id) === 'post_generation';
    }

    public function handle_keyword(string $keyword): string
    {
        if (mb_strpos(mb_strtolower($this->convertString($keyword)), '(không chèn') !== false) {
            return '';
        }

        return trim(preg_replace('/\s+[-–—]\s*\d[\d.,]*\s*$/u', '', $keyword));
    }

    function create_simple_post_cat($title, $partner_id)
    {
        $taxonomy = 'post_generation_item_cat';
        $title = trim($title);
        if ($title === '') {
            return false;
        }
        $existing = get_terms([
            'taxonomy'   => $taxonomy,
            'name'       => $title,
            'hide_empty' => false,
            'meta_query' => [
                [
                    'key'   => 'pg_partner',
                    'value' => $partner_id,
                ],
            ],
        ]);

        if (!is_wp_error($existing) && !empty($existing)) {
            return $existing[0]->term_id;
        }

        $term = wp_insert_term($title, $taxonomy, [
            'slug' => sanitize_title($title . '-' . $partner_id),
        ]);

        if (is_wp_error($term)) {
            $existing_id = $term->get_error_data('term_exists');
            return is_numeric($existing_id) && (int) $existing_id > 0 && (int) get_term_meta((int) $existing_id, 'pg_partner', true) === (int) $partner_id
                ? (int) $existing_id
                : 0;
        }

        $term_id = (int) $term['term_id'];
        add_term_meta($term_id, 'pg_partner', $partner_id, true);

        return (int) get_term_meta($term_id, 'pg_partner', true) === (int) $partner_id ? $term_id : 0;
    }

    public function admin_pre_get_posts($query)
    {
        global $pagenow;

        if (!is_admin() || $pagenow !== 'edit.php' || !$query->is_main_query()) {
            return;
        }

        $filter_posts_columns = self::$cpts;
        $filter_posts_columns[] = 'product';
        foreach ($filter_posts_columns as $_post_type) {
            if ($query->get('post_type') === $_post_type) {
                $filter_column = $_post_type . '_filter';
                if (method_exists($this, $filter_column)) {
                    $this->$filter_column($query);
                }
            }
        }
    }

    /** Danh sách API: lọc theo loại AI (key cũ chưa ghi loại là key Gemini), ẩn bản ghi nội bộ nhớ hạn mức. */
    public function gemini_api_filter($query)
    {
        $meta_query = $query->get('meta_query');
        $meta_query = is_array($meta_query) ? $meta_query : [];
        $meta_query[] = ['key' => '_spg_gemini_quota_key_hash', 'compare' => 'NOT EXISTS'];

        $provider = sanitize_key($_GET['pg_api_provider'] ?? '');
        if (in_array($provider, ['agnes', 'tavily'], true)) {
            $meta_query[] = ['key' => 'pg_api_provider', 'value' => $provider];
        } elseif ($provider === 'gemini') {
            $meta_query[] = [
                'relation' => 'OR',
                ['key' => 'pg_api_provider', 'value' => 'gemini'],
                ['key' => 'pg_api_provider', 'compare' => 'NOT EXISTS'],
            ];
        }
        $query->set('meta_query', $meta_query);
    }

    public function handle_article(int $partner_id): void
    {
        if (!$this->check_post_available($partner_id)) {
            $this->soc_clear_event('pg_handle_create_google_doc_by_post_id', [$partner_id]);
        }

        if (!$partner_id) {
            return;
        }

        $partner_processing = get_post_meta($partner_id, '_processing', true);
        if (!$partner_processing) {
            $this->soc_clear_event('pg_handle_article', [$partner_id]);
            // Bài mới có thể được thêm ngay lúc đang xoá lịch: đọc lại, còn việc thì đặt lịch lại.
            wp_cache_delete($partner_id, 'post_meta');
            if (get_post_meta($partner_id, '_processing', true)) {
                $this->soc_add_event('pg_handle_article', [$partner_id], 'pg_schedule_article');
            }
            return;
        }

        $limit = intval(get_post_meta($partner_id, 'pg_article_limit_gen', true));
        if ($limit < 1) {
            $limit = 1;
        } elseif ($limit > 20) {
            $limit = 20;
        }

        $query = [
            'post_type' => 'post_generation_item',
            'post_status' => ['private', 'publish', 'draft'],
            'posts_per_page' => $limit,
            'order' => 'ASC',
            'orderby' => 'ID',
            'fields' => 'ids',
            'cache_results' => false,
            'meta_query' => [
                'relation' => 'AND',
                ['key' => 'pg_crawl_status', 'value' => 1, 'compare' => '=', 'type' => 'NUMERIC'],
                ['key' => 'pg_partner', 'value' => $partner_id, 'compare' => '=', 'type' => 'NUMERIC'],
            ],
        ];
        $posts = get_posts($query);

        if (empty($posts)) {
            update_post_meta($partner_id, '_processing', 0);
            // Bài thêm vào giữa lúc tìm và lúc tắt hàng đợi sẽ bị bỏ quên, nên tìm lại một lần sau khi tắt.
            $posts = get_posts($query);
            if (empty($posts)) {
                return;
            }
            update_post_meta($partner_id, '_processing', 1);
        }

        foreach ($posts as $post_id) {
            // Một lượt cron chạy lần lượt từng bài, nên bài mới vào hàng đợi được gọi riêng để không phải chờ bài trước.
            if ($this->soc_add_event('pg_handle_article_by_post_id', [$post_id])) {
                $this->request_next_run((int) $post_id);
            }
        }

        $this->soc_add_event('pg_handle_article', [$partner_id], 'pg_schedule_article');
    }

    private function soc_add_single_event(string $action_hook, array $action_args, string $group = 'pg-content'): bool
    {
        if (function_exists('as_enqueue_async_action') && did_action('action_scheduler_init')) {
            if (as_next_scheduled_action($action_hook, $action_args, $group) !== false) {
                return true;
            }

            if (as_enqueue_async_action($action_hook, $action_args, $group, true) > 0) {
                return true;
            }
        }

        $scheduled = wp_next_scheduled($action_hook, $action_args) !== false
            || wp_schedule_single_event(time(), $action_hook, $action_args);

        if ($scheduled && !wp_doing_cron() && !(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON)) {
            // Start due jobs after the response, including on sites that check cron before REST dispatch.
            add_action('shutdown', 'spawn_cron', 11, 0);
        }

        return $scheduled;
    }

    /** Lên lịch lặp lại nếu chưa có. Trả về true khi vừa tạo lịch mới. */
    private function soc_add_event(string $action_hook, $action_args, $schedule_time = 'pg_schedule_article_10s'): bool
    {
        if (is_string($action_args) && !trim($action_args)) {
            $action_args = [];
        } elseif (!is_array($action_args)) {
            $action_args = [$action_args];
        }

        if (wp_next_scheduled($action_hook, $action_args)) {
            return false;
        }

        return wp_schedule_event(time(), $schedule_time, $action_hook, $action_args) === true;
    }

    private function soc_clear_event(string $action_hook, $action_args)
    {
        if (is_string($action_args) && !trim($action_args)) {
            $action_args = [];
        } elseif (!is_array($action_args)) {
            $action_args = [$action_args];
        }
        if ($timestamp = wp_next_scheduled($action_hook, $action_args)) {
            wp_unschedule_event($timestamp, $action_hook, $action_args);
        }
    }

    private function schedule_name_to_seconds(string $schedule_name): int
    {
        $schedules = wp_get_schedules();

        return isset($schedules[$schedule_name])
            ? (int) $schedules[$schedule_name]['interval']
            : HOUR_IN_SECONDS;
    }

    public function handle_article_by_post_id($post_id): void
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_article_by_post_id', [$post_id]);
            return;
        }

        // Khoá theo bài: hai lượt cron chạy cùng lúc không được làm cùng một bước.
        global $wpdb;
        $lock = 'spg_' . md5(DB_NAME . $wpdb->prefix . $post_id);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === '0') {
            return;
        }
        try {
            $this->run_article_steps((int) $post_id);
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }

        $crawl_status = get_post_meta($post_id, 'pg_crawl_status', true);
        $crawl_progress = (int) get_post_meta($post_id, 'pg_crawl_progress', true);
        if ($crawl_progress <= 0) {
            if ($crawl_status == 1) {
                $this->soc_add_event('pg_handle_article_by_post_id', [$post_id]);
            } else {
                $this->soc_clear_event('pg_handle_article_by_post_id', [$post_id]);
            }
            // $this->call_api_handle_article_by_post_id($post_id);
        }
        // error_log("END - {$post_id} - " . date("d/m/Y H:i:s", $time));
    }

    /**
     * Chạy nối tiếp các bước của một bài, không chờ lượt cron sau cho từng bước.
     *
     * Dừng khi bước chưa xong (chờ ảnh, AI lỗi) hoặc lượt cron đã chạy đủ lâu; khi đó gọi lượt cron mới để viết tiếp.
     * Filter spg_article_chain_seconds = 0 thì mỗi lượt cron chỉ chạy một bước.
     */
    private function run_article_steps(int $post_id): void
    {
        $limit = (int) apply_filters('spg_article_chain_seconds', 90, $post_id);
        $resumed = $this->resumedPost === $post_id;
        $this->resumedPost = 0;
        // Bước vừa hỏng nhiều lượt gọi vì Gemini nghẽn: chờ hết giờ nghỉ. Chỉ lời gọi viết tiếp mới hẹn lần sau, để cron không tạo thêm lời gọi.
        $rest = (int) get_transient('spg_ai_rest_' . $post_id) - time();
        if ($rest > 0) {
            if ($resumed && $limit > 0) {
                $this->request_next_run($post_id, min(30, $rest));
            }
            return;
        }
        $started_at = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));

        do {
            // Bài có thể bị dừng, sửa hoặc xoá ở nơi khác trong lúc chờ AI.
            clean_post_cache($post_id);
            if (!$this->check_post_available($post_id)) {
                return;
            }

            $progress_time = get_post_meta($post_id, 'pg_crawl_progress_datetime', true);
            $elapsed = $progress_time ? time() - strtotime($progress_time . ' UTC') : PHP_INT_MAX;
            if ((int) get_post_meta($post_id, 'pg_crawl_progress', true) > 0) {
                if ($elapsed <= 5 * MINUTE_IN_SECONDS) {
                    return;
                }
                error_log('Đang khoá thời gian: ' . $progress_time . " - {$elapsed}");
            }

            if (function_exists('set_time_limit')) {
                @set_time_limit(660); // Mỗi bước có hạn riêng; một lượt gọi AI chờ tối đa 600 giây.
            }
            $step = (int) get_post_meta($post_id, 'pg_crawl_step', true);
            $this->researchedPost = 0;
            // Bước hỏng được chạy lại sau vài giây: cộng dồn số lượt hỏng của các lần đó.
            $fails_key = 'spg_step_fails_' . $post_id;
            $saved = get_transient($fails_key);
            SOCGemini::begin_step(is_array($saved) && $saved[0] === $step ? (int) $saved[1] : 0);
            delete_transient($fails_key);
            try {
                $this->process_article_step($post_id);
            } finally {
                [$rest, $fails] = SOCGemini::end_step();
            }

            // Tra nguồn xong: không phải lỗi nên gọi ngay lượt mới để lập dàn ý, không chờ và không tính là một lần thử lại.
            if ($this->researchedPost === $post_id) {
                delete_transient('spg_retry_' . $post_id);
                if ($limit > 0) {
                    $this->request_next_run($post_id);
                }
                return;
            }

            $advanced = (int) get_post_meta($post_id, 'pg_crawl_status', true) === 1
                && (int) get_post_meta($post_id, 'pg_crawl_progress', true) <= 0
                && (int) get_post_meta($post_id, 'pg_crawl_step', true) !== $step;
        } while ($advanced && microtime(true) - $started_at < $limit);

        if ($advanced) {
            delete_transient('spg_retry_' . $post_id);
            if ($limit > 0) {
                $this->request_next_run($post_id);
            }
            return;
        }

        // Bước chưa xong, thường do AI quá tải: tự thử lại sau 10 đến 30 giây, tối đa 8 lần liền. Sau đó để cron 10 giây một lần lo tiếp.
        $waiting = (int) get_post_meta($post_id, 'pg_crawl_status', true) === 1 && (int) get_post_meta($post_id, 'pg_crawl_progress', true) <= 0;
        if ($waiting && $rest > 0) {
            set_transient('spg_ai_rest_' . $post_id, time() + $rest, $rest);
            error_log("Bài {$post_id} nghỉ {$rest} giây vì Gemini đang nghẽn, sau đó chạy lại bước này.");
            if ($limit > 0) {
                $this->request_next_run($post_id, 30);
            }
            return;
        }
        if ($waiting && $fails > 0) {
            set_transient($fails_key, [$step, $fails], 10 * MINUTE_IN_SECONDS);
        }
        $tries = (int) get_transient('spg_retry_' . $post_id);
        if ($limit > 0 && $waiting && $tries < 8 && ($this->generator_step_map()[$step][0] ?? '') !== 'handle_article_images') {
            set_transient('spg_retry_' . $post_id, $tries + 1, 30 * MINUTE_IN_SECONDS);
            $this->request_next_run($post_id, min(30, 10 * ($tries + 1)));
        }
    }

    /**
     * Viết tiếp bài ngay sau khi request này kết thúc.
     *
     * WordPress chỉ cho một lượt cron giữ khoá trong 60 giây: lượt cron của bài khác vừa chạy thì lời gọi wp-cron.php bị bỏ qua.
     * Vì vậy gọi thẳng vào bài, và vẫn gọi wp-cron.php để dự phòng. Khoá theo bài không cho hai lượt cùng làm một bước.
     */
    private function request_next_run(int $post_id, int $delay = 0): void
    {
        add_action('shutdown', static function () use ($post_id, $delay): void {
            wp_remote_post(admin_url('admin-ajax.php'), [
                'timeout' => 0.01,
                'blocking' => false,
                'sslverify' => apply_filters('https_local_ssl_verify', false),
                'body' => ['action' => 'pg_continue_article', 'post_id' => $post_id, 'delay' => $delay, 'token' => wp_hash('pg_continue_article|' . $post_id . '|' . $delay)],
            ]);
        }, 19, 0);
        // Đang chờ thử lại thì không gọi cron ngay, nếu không bài lại chạy liền.
        if (!$delay) {
            $this->request_cron_run();
        }
    }

    /** Gọi wp-cron.php ngay sau khi request này kết thúc, không đợi có người mở website. */
    private function request_cron_run(): void
    {
        static $requested = false;
        if ($requested) {
            return;
        }
        $requested = true;

        // spawn_cron() không chạy được khi đang ở trong cron nên gọi thẳng. Khoá cron của lượt này đã được nhả lúc shutdown.
        add_action('shutdown', static function (): void {
            $request = apply_filters('cron_request', [
                'url' => site_url('wp-cron.php'),
                'key' => '',
                'args' => [
                    'timeout' => 0.01,
                    'blocking' => false,
                    'sslverify' => apply_filters('https_local_ssl_verify', false),
                ],
            ], '');
            wp_remote_post($request['url'], $request['args']);
        }, 20, 0);
    }

    /** Nhận lời gọi từ request_next_run(). Chỉ viết tiếp bài đang chạy, không nhận dữ liệu nào khác. */
    public function continue_article_request(): void
    {
        $post_id = absint($_POST['post_id'] ?? 0);
        $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
        $delay = absint($_POST['delay'] ?? 0);
        if (!$post_id || !hash_equals(wp_hash('pg_continue_article|' . $post_id . '|' . $delay), $token) || get_post_type($post_id) !== 'post_generation_item') {
            wp_die('', '', ['response' => 403]);
        }

        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        if ($delay) {
            sleep(min(30, $delay));
            // Tính giờ chạy nối tiếp từ lúc hết chờ, và đọc lại trạng thái mới nhất của bài.
            $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
            clean_post_cache($post_id);
        }
        if ((int) get_post_meta($post_id, 'pg_crawl_status', true) === 1) {
            $this->resumedPost = $post_id;
            $this->handle_article_by_post_id($post_id);
        }
        wp_die('', '', ['response' => 200]);
    }

    private function generator_step_map()
    {
        return [
            // Đặt ở đầu: các bước sau nhảy cóc theo số bước nên không chèn vào giữa được.
            ['handle_article_specs', __('Lập bảng thông số', 'spg')],
            ['handle_article_keywords', __('Phân tích từ khoá', 'spg')],
            ['handle_article_example', __('Phân tích bài mẫu', 'spg')],
            ['handle_article_outline', __('Lên outline', 'spg')],
            ['handle_article_content', __('Tạo bài viết', 'spg')],
            ['handle_article_main_fix', __('Kiểm tra và chỉnh sửa', 'spg')],
            ['handle_article_meta', __('Tạo Meta Tags và mô tả ngắn', 'spg')],
            ['handle_article_quanlity_content', __('Kiểm tra nội dung lần 1', 'spg')],
            ['handle_article_fix_content', __('Chỉnh sửa bài viết', 'spg')],
            // [null, 'Pending tạo ảnh'],
            ['handle_article_images', __('Tạo ảnh', 'spg')],
            ['handle_article_quanlity_content', __('Kiểm tra nội dung lần 2', 'spg')],
            ['handle_article_auto_push', __('Tự động đăng bài', 'spg')],
            [null, __('Hoàn tất tạo nội dung', 'spg')],
        ];
    }
}
