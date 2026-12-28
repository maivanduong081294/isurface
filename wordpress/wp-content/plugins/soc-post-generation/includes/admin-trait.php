<?php
trait SOCPostGenerationAdminTrait
{
    public static function get_instance()
    {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function _init()
    {
        add_filter('cron_schedules', [$this, 'cron_schedules']);
        add_filter('action_scheduler_queue_runner_concurrent_batches', [$this, 'action_scheduler_queue_runner_concurrent_batches']);
        add_filter('action_scheduler_queue_runner_batch_size', [$this, 'action_scheduler_queue_runner_batch_size']);
        add_filter('action_scheduler_queue_runner_time_limit', [$this, 'action_scheduler_queue_runner_time_limit']);


        add_action('init', [$this, 'register_hooks'], 1);
        add_action('init', [$this, 'init']);
        $this->pg_register_user_access_hooks();
    }

    public function add_bulk_actions(array $bulk_actions): array
    {
        $bulk_actions['start_article'] = __('Viết bài tự động', 'spg');
        $bulk_actions['audio_gallery_push']    = __('Audio, Gallery, Push', 'spg');
        $bulk_actions['create_google_doc']    = __('Tạo Google Document', 'spg');
        return $bulk_actions;
    }

    public function handle_bulk_actions(string $redirect_to, string $action, array $post_ids): string
    {
        if (!in_array($action, ['start_article', 'audio_gallery_push', 'create_google_doc'], true)) {
            return $redirect_to; // không phải action của mình, bỏ qua
        }

        $success = 0;
        $fail    = 0;

        foreach ($post_ids as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                $fail++;
                continue;
            }

            $check = true;
            switch ($action) {
                case 'start_article':
                    $started = $this->start_article((int) $post_id);
                    $check = !is_wp_error($started);
                    if (!$check) {
                        $this->add_article_notice('error', get_the_title($post_id) . ': ' . $started->get_error_message());
                    } elseif (($warning = $this->product_data_warning((int) $post_id)) !== '') {
                        $this->add_article_notice('warning', get_the_title($post_id) . ': ' . $warning);
                    }
                    break;
                case 'audio_gallery_push':
                    $check = $this->handle_push_cms_auto($post_id);
                    break;
                case 'create_google_doc':
                    $check = $this->handle_create_google_doc($post_id);
                    break;
            }

            if ($check) {
                $success++;
            } else {
                $fail++;
            }
        }

        // Gắn kết quả vào redirect URL để hiển thị admin notice
        $redirect_to = add_query_arg([
            'bulk_action_done' => $action,
            'success_count'    => $success,
            'fail_count'       => $fail,
        ], $redirect_to);

        return $redirect_to;
    }

    public function bulk_action_admin_notice(): void
    {
        if (empty($_REQUEST['bulk_action_done'])) {
            return;
        }

        $action  = sanitize_text_field(wp_unslash($_REQUEST['bulk_action_done']));
        $success = isset($_REQUEST['success_count']) ? (int) $_REQUEST['success_count'] : 0;
        $fail    = isset($_REQUEST['fail_count']) ? (int) $_REQUEST['fail_count'] : 0;

        $labels = [
            'start_article'      => __('nội dung bài viết', 'spg'),
            'audio_gallery_push' => __('Audio, Gallery và Push CMS', 'spg'),
            'create_google_doc'  => __('Google Document', 'spg'),
        ];

        if (!isset($labels[$action])) {
            return;
        }

        $label = $labels[$action];

        if ($success > 0) {
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                esc_html(sprintf(
                    _n(
                        'Đã đưa %1$d item vào hàng đợi xử lý tạo %2$s.',
                        'Đã đưa %1$d items vào hàng đợi xử lý tạo %2$s.',
                        $success,
                        'spg'
                    ),
                    $success,
                    $label
                ))
            );
        }

        if ($fail > 0) {
            printf(
                '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
                esc_html(sprintf(
                    _n(
                        '%1$d item xử lý thất bại (%2$s) — vui lòng kiểm tra lại hoặc thử lại.',
                        '%1$d items xử lý thất bại (%2$s) — vui lòng kiểm tra lại hoặc thử lại.',
                        $fail,
                        'spg'
                    ),
                    $fail,
                    $label
                ))
            );
        }
    }

    public function pg_reload_notice()
    {
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        if (!$post_id) {
            wp_send_json_error(['message' => __('Không tìm thấy bài viết', 'spg')]);
        }

        $html = $this->get_notice($post_id);
        wp_send_json_success(['html' => $html]);
    }

    private function get_notice(int $post_id)
    {
        $message = '';
        $success = '';
        $html = '';

        $post = get_post($post_id);
        if (empty($post)) {
            return '';
        }

        if ((int) get_post_meta($post->ID, 'pg_crawl_status', true) === 1) {
            $step_map = $this->generator_step_map();
            $step = (int) get_post_meta($post->ID, 'pg_crawl_step', true);
            [$method, $title] = $step_map[$step];
            $message = sprintf(__('Đang tạo bài viết bước: %s', 'spg'), $title);
        } elseif ((int) get_post_meta($post->ID, 'pg_handle_push_cms_auto', true) > 0) {
            $step = (int) get_post_meta($post->ID, 'pg_handle_push_cms_auto', true);
            if ($step == 1) {
                $gallery = intval(get_post_meta($post->ID, 'pg_handle_push_cms_auto_gallery', true));
                $audio = intval(get_post_meta($post->ID, 'pg_handle_push_cms_auto_audio', true));
                $thumbnail = intval(get_post_meta($post->ID, 'pg_handle_push_cms_auto_thumbnail', true));
                if ($audio + $gallery > 0) {
                    $addon = [];
                    if ($audio) {
                        $addon[] = "Audio";
                    }
                    if ($gallery) {
                        $addon[] = "Gallery";
                    }
                    if ($thumbnail) {
                        $addon[] = "Thumbnail";
                    }
                    if (!empty($addon)) {
                        $addon = implode(", ", $addon);
                    } else {
                        $addon = '';
                    }
                    $message = sprintf(__('Đang tạo %s để đăng bài', 'spg'), $addon);
                } else {
                    $message = __('Đang tiến hành đăng bài', 'spg');
                }
            } else {
                $link_cms =  get_post_meta($post->ID, 'pg_handle_push_cms_auto_link', true);
                $success .= $this->get_site_post_id($post->ID)
                    ? sprintf('<a href="%s">%s</a><br>', esc_url($link_cms), esc_html__('Đã đăng lên website. Mở bài đã đăng', 'spg'))
                    : sprintf(__('Link CMS: %s', 'spg'), esc_html($link_cms)) . '<br>';
            }
        } elseif ((int) get_post_meta($post->ID, 'pg_handle_create_google_doc', true) > 0) {
            $step = (int) get_post_meta($post->ID, 'pg_handle_create_google_doc', true);
            if ($step == 1) {
                $message = __('Đang tiến hành tạo Google Document', 'spg');
            } else {
                $link_doc = get_post_meta($post->ID, 'pg_handle_create_google_doc_url', true);
                $success .= sprintf(__('Link Google Document: %s', 'spg'), esc_html($link_doc)) . '<br>';
            }
        }
        if ($success) {
            $html = '<div class="notice notice-success" style="background: #ebfff0;padding-top: 15px;padding-bottom: 15px;"><p style="font-size: 20px; margin: 0;">' . $success . '</p></div>';
        }
        if ($message) {
            $message .= '<span class="pg-notice-loading">
                <span class="dot"></span>
                <span class="dot"></span>
                <span class="dot"></span>
            </span>';
            $html = '<div class="notice notice-error pg-article-status" style="background: #ffbfc0;padding-top: 15px;padding-bottom: 15px;"><p style="font-size: 20px; margin: 0;">' . $message . '</p></div>';
        }
        return $html;
    }

    private function getApiKey($partner_id)
    {
        $pg_api_key = get_post_meta($partner_id, 'pg_api_key_image', true);
        return $pg_api_key;
    }
    /** $role: "content" cho bước viết và sửa bài, "assist" cho việc phụ (chỉ khác nhau khi cấu hình chọn chia việc cho hai AI). */
    private function getApiKeyContent($partner_id, string $role = 'assist')
    {
        return SOCGemini::providerToken((int) $partner_id, $role) ?: get_post_meta($partner_id, 'pg_api_key_content', true);
    }

    private function getImageProviderKey($partner_id)
    {
        return SOCGemini::providerToken((int) $partner_id, 'image') ?: $this->getApiKey($partner_id);
    }

    public function save_post_post_generation_item($post_id)
    {
        // Thiếu field này nghĩa là form dùng ô danh mục mặc định của WordPress, không được xoá danh mục đã gắn.
        if (!isset($_POST['post_generation_item_cat_terms'])) {
            return;
        }

        $tax_object = get_taxonomy('post_generation_item_cat');
        if (! current_user_can('edit_post', $post_id) || ! current_user_can($tax_object->cap->assign_terms)) {
            return;
        }

        $term_ids = array_map('absint', (array) $_POST['post_generation_item_cat_terms']);

        wp_set_object_terms($post_id, $term_ids, 'post_generation_item_cat');
    }

    public function edit_form_top($post)
    {
        if ($post->post_type !== 'post_generation_item') {
            return;
        }

        $job = get_post_meta($post->ID, self::PARTNER_MEDIA_JOB_META, true);
        $status = $job['status'] ?? '';
        if ($status === 'pending') {
            $message = sprintf(
                __('Đang nhập media từ API (%1$d/%2$d tệp đã xử lý).', 'spg'),
                (int) $job['processed'],
                count($job['files'])
            );
            echo '<div class="notice notice-info"><p>' . esc_html($message) . '</p></div>';
        } elseif ($status === 'complete') {
            $message = sprintf(
                __('Đã nhập đầy đủ media từ API (%d tệp).', 'spg'),
                count($job['files'])
            );
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        } elseif (in_array($status, ['partial', 'failed'], true)) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('Một số tệp media nhập từ API chưa được gắn vào bài. Xem chi tiết tại URL trạng thái media.', 'spg') . '</p></div>';
        }

        $article_error = (string) get_post_meta($post->ID, 'pg_article_error', true);
        if ($article_error !== '') {
            echo '<div class="notice notice-warning"><p>' . esc_html($article_error) . '</p></div>';
        }
        $push_error = get_post_meta($post->ID, '_pg_srcset_cms_push_error', true);
        if (is_string($push_error) && $push_error !== '') {
            echo '<div class="notice notice-warning"><p>' . esc_html($push_error) . '</p></div>';
        }

        $html = $this->get_notice($post->ID);
        if ($html) {
            echo $html;
        }
    }

    function phat_clear_partner_blog_cron_with_args(string $target_hook)
    {
        if (!$target_hook) {
            return;
        }

        // Lấy toàn bộ danh sách cron job thô lưu trong database
        $crons = _get_cron_array();

        if (! empty($crons)) {
            $updated_crons = $crons;
            $cron_was_deleted = false;

            foreach ($crons as $timestamp => $hooks) {
                if (isset($hooks[$target_hook])) {
                    // Duyệt qua từng bản ghi của hook này (vì có thể có nhiều args khác nhau ở cùng 1 timestamp)
                    foreach ($hooks[$target_hook] as $key => $cron_data) {
                        // Xóa bản ghi cụ thể đó khỏi mảng
                        unset($updated_crons[$timestamp][$target_hook][$key]);
                        $cron_was_deleted = true;
                    }

                    // Nếu sau khi xóa, hook đó ở timestamp này trống rỗng, xóa luôn hook
                    if (empty($updated_crons[$timestamp][$target_hook])) {
                        unset($updated_crons[$timestamp][$target_hook]);
                    }

                    // Nếu timestamp này không còn hook nào khác, xóa luôn timestamp
                    if (empty($updated_crons[$timestamp])) {
                        unset($updated_crons[$timestamp]);
                    }
                }
            }

            // Nếu có sự thay đổi (đã xóa), cập nhật lại vào cơ sở dữ liệu
            if ($cron_was_deleted) {
                _set_cron_array($updated_crons);
            }
        }
    }

    public function pg_handle_off_gemini_api()
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT pm.post_id, pm.meta_value
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = %s
           AND p.post_type = %s
           AND p.post_status = %s",
            'error_log',
            'gemini_api',
            'publish'
        ), ARRAY_A);

        if (empty($rows)) {
            return;
        }

        $max_errors = 5;
        foreach ($rows as $row) {
            $logs = maybe_unserialize($row['meta_value']);
            if (! is_array($logs) || count($logs) <= $max_errors) {
                continue;
            }

            $item_id = intval($row['post_id']);
            $result  = wp_update_post(array(
                'ID'          => $item_id,
                'post_status' => 'private',
            ), true);

            if (is_wp_error($result)) {
                error_log("Gemini API #{$item_id} off failed: " . $result->get_error_message());
                continue;
            }

            update_post_meta($item_id, 'day_off', wp_date('Y-m-d H:i:s'));
        }
    }

    private function show_cron()
    {
        $cron = get_option('cron');
        echo '<table border="1">';
        echo '<tr>';
        echo '<th>';
        _e('Time', 'spg');
        echo '</th>';
        echo '<th>';
        _e('Action', 'spg');
        echo '</th>';
        echo '<th>';
        _e('Args', 'spg');
        echo '</th>';
        echo '<th>';
        _e('Schedule', 'spg');
        echo '</th>';
        echo '</tr>';
        foreach ($cron as $time => $list) {
            $datetime = date("d/m/Y H:i:s", intval($time));
            if (is_array($list)) {
                foreach ($list as $action => $item) {
                    foreach ($item as $key => $value) {
                        $args = print_r($value['args'], true);
                        echo '<tr>';
                        echo "<td>{$datetime}</td>";
                        echo "<td>{$action}</td>";
                        echo "<td>{$args}</td>";
                        echo "<td>{$value['schedule']}</td>";
                        echo '</tr>';
                    }
                }
            }
        }
        echo '</table>';
    }

    public function init()
    {
        load_plugin_textdomain(
            'spg',
            false,
            dirname(plugin_basename(self::ADMIN_PATH . 'index.php')) . '/languages'
        );

        $this->register_post_types();
        $this->register_taxonomies();

        $this->remove_sheet_cron_events();
        $this->shift_article_steps();
        $this->soc_add_event('pg_set_partner_schedule', '', 'pg_schedule_partner');
        $this->soc_add_event('pg_push_cms_auto_handle', '', 'pg_schedule_article');
        $this->soc_add_event('pg_handle_off_gemini_api', '', 'hourly');
    }

    /** Bốn bước dẫn nguồn cũ (6 đến 9) đã bỏ: dời một lần số bước của các bài đang viết dở để không nhảy sai bước. */
    private function shift_article_steps(): void
    {
        if (get_option('spg_source_steps_removed') || !add_option('spg_source_steps_removed', 1)) {
            return;
        }

        $posts = get_posts([
            'post_type' => 'post_generation_item',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'meta_query' => [['key' => 'pg_crawl_step', 'value' => 6, 'compare' => '>=', 'type' => 'NUMERIC']],
        ]);
        foreach ($posts as $post_id) {
            update_post_meta($post_id, 'pg_crawl_step', max(6, (int) get_post_meta($post_id, 'pg_crawl_step', true) - 4));
        }
    }

    /** Dọn một lần các lịch chạy của phần Google Sheet và internal link đã bỏ. */
    private function remove_sheet_cron_events(): void
    {
        if (get_option('spg_sheet_cron_removed')) {
            return;
        }

        foreach (['pg_get_partner_blog_sheet', 'pg_handle_internal_link', 'pg_update_link_cms', 'pg_set_schedule_link_cms', 'pg_set_partner_schedule'] as $hook) {
            wp_unschedule_hook($hook);
        }
        update_option('spg_sheet_cron_removed', 1);
    }

    public function cancel_deleted_article_jobs(int $post_id, ?WP_Post $post = null): void
    {
        if (($post->post_type ?? get_post_type($post_id)) !== 'post_generation_item') {
            return;
        }

        $this->cancel_srcset_article_jobs($post_id);
        $article_hooks = array_flip([
            'pg_handle_article_by_post_id',
            'pg_generate_handle_audio_cb',
            'pg_generate_handle_insert_content_gallery_cb',
            'pg_generate_handle_insert_content_thumbnail_cb',
            'pg_generate_handle_insert_content_auto_images',
            'pg_generate_handle_content_generate_image_index',
            'pg_handle_manual_mode_image_index',
            'pg_manual_process_sequence_index',
            'pg_handle_push_cms_auto_by_post_id',
            'pg_handle_push_cms_auto_gen_audio',
            'pg_handle_push_cms_auto_gen_gallery',
            'pg_handle_push_cms_auto_gen_thumbnail',
            'pg_handle_push_cms_auto_gen_video',
            'pg_handle_create_google_doc_by_post_id',
        ]);

        foreach (_get_cron_array() as $timestamp => $hooks) {
            foreach (array_intersect_key($hooks, $article_hooks) as $hook => $events) {
                foreach ($events as $event) {
                    $args = $event['args'];
                    $scheduled_post_id = $args[0] ?? null;
                    if (is_numeric($scheduled_post_id) && (int) $scheduled_post_id === $post_id) {
                        wp_unschedule_event((int) $timestamp, $hook, $args);
                    }
                }
            }
        }
    }

    public function pause_trashed_article_jobs(int $post_id): void
    {
        if (get_post_type($post_id) === 'post_generation_item') {
            $this->cancel_srcset_article_jobs($post_id);
        }
    }

    public function delete_post_generation_item_attachments($post_id, $post = null): void
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            return;
        }

        if (!$post instanceof WP_Post) {
            $post = get_post($post_id);
        }
        if (!$post || $post->post_type !== 'post_generation_item') {
            return;
        }

        $attachment_ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'post_parent' => $post_id,
            'numberposts' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
        ]);
        $attachment_ids = array_map('intval', is_array($attachment_ids) ? $attachment_ids : []);

        // Audio created before it was assigned a post_parent is still linked by this meta.
        $audio_id = (int) get_post_meta($post_id, 'pg_post_audio', true);
        $linked_audio_id = (int) get_post_meta($post_id, '_pg_srcset_linked_audio_id', true);
        if ($audio_id > 0 && $audio_id !== $linked_audio_id) {
            $audio = get_post($audio_id);
            if (
                $audio instanceof WP_Post
                && $audio->post_type === 'attachment'
                && (int) $audio->post_parent === 0
            ) {
                $attachment_ids[] = $audio_id;
            }
        }

        foreach (array_unique($attachment_ids) as $attachment_id) {
            if (!wp_delete_attachment($attachment_id, true)) {
                error_log("Failed to delete attachment {$attachment_id} for post {$post_id}.");
            }
        }
    }

    public function register_hooks()
    {
        add_action('wp', [$this, 'wp']);
        add_action('before_delete_post', [$this, 'cancel_deleted_article_jobs'], 10, 2);
        add_filter('add_post_metadata', [$this, 'block_duplicate_api_key'], 10, 4);
        add_filter('update_post_metadata', [$this, 'block_duplicate_api_key'], 10, 4);
        // Sau save_post của plugin, khi key vừa nhập đã được ghi.
        add_action('save_post', [$this, 'draft_duplicate_api_key'], 30);
        add_filter('redirect_post_location', [$this, 'duplicate_api_key_location'], 10, 2);
        add_action('admin_notices', [$this, 'duplicate_api_key_notice']);
        $this->register_api_key_import_hooks();
        $this->register_ai_model_hooks();
        add_action('before_delete_post', [$this, 'delete_post_generation_item_attachments'], 10, 2);
        add_action('trashed_post', [$this, 'pause_trashed_article_jobs']);
        add_action('untrashed_post', [$this, 'resume_srcset_article_jobs']);
        add_action('pg_set_partner_schedule', [$this, 'set_partner_schedule']);
        add_action('pg_handle_article', [$this, 'handle_article']);
        add_action('rest_api_init', [$this, 'register_api_route']);
        add_action('pg_import_partner_article_media_file', [$this, 'import_partner_article_media_file'], 10, 2);
        add_action('pg_push_srcset_article_to_cms', [$this, 'push_srcset_article_to_cms']);
        add_action('post_submitbox_misc_actions', [$this, 'post_submitbox_misc_actions']);
        add_action('admin_menu', [$this, 'register_create_articles_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_create_articles_assets']);
        add_action('admin_post_pg_create_articles', [$this, 'handle_create_articles']);
        $this->register_article_queue_hooks();
        $this->register_article_rewrite_hooks();
        $this->register_image_test_hooks();
        $this->register_source_post_hooks();
        $this->register_product_specs_hooks();
        $this->register_guide_hooks();
        add_action('admin_enqueue_scripts', [$this, 'admin_enqueue_scripts']);
        add_action('add_meta_boxes_post_generation_item', [$this, 'register_check_list_result_meta_box']);
        add_filter('the_content', [$this, 'the_content']);
        add_action('pg_generate_handle_audio_cb', [$this, 'pg_generate_handle_audio_cb'], 10, 1);
        add_action('pg_generate_handle_insert_content_gallery_cb', [$this, 'pg_generate_handle_insert_content_gallery_cb']);
        add_action('pg_generate_handle_insert_content_thumbnail_cb', [$this, 'pg_generate_handle_insert_content_thumbnail_cb']);
        add_action('edit_form_top', [$this, 'edit_form_top']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('add_meta_boxes_post_generation', [$this, 'register_srcset_token_meta_box']);
        add_action('save_post_post_generation', [$this, 'save_srcset_token_meta_box']);
        add_action('pg_handle_article_by_post_id', [$this, 'handle_article_by_post_id'], 10, 1);
        add_action('wp_ajax_pg_continue_article', [$this, 'continue_article_request']);
        add_action('wp_ajax_nopriv_pg_continue_article', [$this, 'continue_article_request']);
        add_action('pg_generate_handle_insert_content_auto_images', [$this, 'generate_handle_insert_content_auto_images'], 10, 2);
        add_action('pg_push_cms_auto_handle', [$this, 'pg_push_cms_auto_handle'], 10);
        add_action('pg_handle_push_partner_cms', [$this, 'handle_push_partner_cms'], 10, 1);
        add_action('pg_handle_push_cms_auto_by_post_id', [$this, 'handle_push_cms_auto_by_post_id'], 10, 1);
        add_action('pg_handle_push_cms_auto_gen_audio', [$this, 'handle_push_cms_auto_gen_audio'], 10, 1);
        add_action('pg_handle_push_cms_auto_gen_gallery', [$this, 'handle_push_cms_auto_gen_gallery'], 10, 1);
        add_action('pg_handle_push_cms_auto_gen_thumbnail', [$this, 'handle_push_cms_auto_gen_thumbnail'], 10, 1);
        add_action('pg_generate_handle_content_generate_image_index', [$this, 'handle_content_generate_image_index'], 10, 2);
        add_action('pg_handle_create_google_doc_by_post_id', [$this, 'pg_handle_create_google_doc_by_post_id'], 10, 1);
        add_action('pg_handle_push_cms_auto_gen_video', [$this, 'handle_push_cms_auto_gen_video'], 10, 1);
        add_action('pg_handle_manual_mode_image_index', [$this, 'pg_handle_manual_mode_image_index'], 10, 2);
        add_action('pg_manual_process_sequence_index', [$this, 'pg_manual_process_sequence_index'], 10, 2);
        add_action('pg_handle_off_gemini_api', [$this, 'pg_handle_off_gemini_api']);


        $user = wp_get_current_user();
        add_filter('add_meta_boxes', [$this, 'add_meta_boxes'], 10, 2);

        add_filter('bulk_actions-edit-post_generation_item', [$this, 'add_bulk_actions']);
        add_filter('handle_bulk_actions-edit-post_generation_item', [$this, 'handle_bulk_actions'], 10, 3);
        add_action('admin_notices', [$this, 'bulk_action_admin_notice']);

        if (array_intersect($user->roles, ['administrator', 'editor', 'seo_tech'])) {
            add_action('restrict_manage_posts', [$this, 'partner_filter']);
            add_action('pre_get_posts', [$this, 'filter_by_partner']);
        }

        add_action('save_post', [$this, 'save_post']);

        $filter_posts_columns = self::$cpts;
        if (!empty($filter_posts_columns)) {
            foreach ($filter_posts_columns as $post_type) {
                $add_column = $post_type . '_add_columns';
                $render_column = $post_type . '_render_columns';
                $register_bulk = $post_type . '_register_bulk_actions';
                $handle_bulk = $post_type . '_handle_bulk_actions';

                if (method_exists($this, $add_column)) {
                    add_filter('manage_' . $post_type . '_posts_columns', [$this, $add_column]);
                }
                if (method_exists($this, $render_column)) {
                    add_action('manage_' . $post_type . '_posts_custom_column', [$this, $render_column], 10, 2);
                }
                if (method_exists($this, $register_bulk) && method_exists($this, $handle_bulk)) {
                    add_filter('bulk_actions-edit-' . $post_type, [$this,  $register_bulk]);
                    add_filter('handle_bulk_actions-edit-' . $post_type, [$this,  $handle_bulk], 10, 3);
                }
            }
            add_action('restrict_manage_posts', [$this, 'restrict_manage_posts']);
            add_action('pre_get_posts', [$this, 'admin_pre_get_posts']);
        }

        $functionsAjax = [
            'pg_generate_init_create_audio',
            'pg_generate_handle_create_audio',
            'pg_generate_handle_generate_init_audio',
            'pg_generate_handle_generate_handle_audio',
            'pg_generate_gallery',
            'pg_generate_handle_insert_gallery',
            'pg_generate_upload_insert_images',
            'pg_generate_handle_upload_images',
            'pg_view_output',
            'pg_recheck',
            'pg_push_partner_cms',
            'pg_push_cms_auto',
            'pg_reload_notice',
            'pg_google_document_create',
            'pg_gen_processsing_status',
            'pg_generate_thumbnail',
            'pg_generate_handle_insert_thumbnail',
            'pg_generate_handle_upload_thumbnail',
        ];
        // Video thủ công có kiểm tra quyền administrator + nonce trong callback.
        add_action('wp_ajax_pg_manual_video_generate', [$this, 'pg_manual_video_generate']);
        add_action('wp_ajax_pg_partner_media_list_status', [$this, 'pg_partner_media_list_status']);
        foreach ($functionsAjax as $ajax) {
            add_action('wp_ajax_' . $ajax, [$this, 'authorize_ajax_request'], 1);
            add_action('wp_ajax_' . $ajax, [$this, $ajax]);
        }
    }


    /** Chạy trước mọi lệnh AJAX: cần nonce và quyền sửa đúng bài hoặc cấu hình được gửi lên. */
    public function authorize_ajax_request(): void
    {
        if (!check_ajax_referer('pg_ajax', 'pg_nonce', false)) {
            wp_send_json_error(['message' => __('Phiên làm việc đã hết hạn. Hãy tải lại trang.', 'spg')]);
        }

        $can_edit = static fn($id, string $type): bool => is_scalar($id)
            && get_post_type(absint($id)) === $type
            && current_user_can('edit_post', absint($id));

        // Kiểm tra mọi ID được gửi lên, không chỉ ID đầu tiên.
        $checks = [];
        if (isset($_REQUEST['partner_id'])) {
            $checks[] = $can_edit($_REQUEST['partner_id'], 'post_generation');
        }
        if (isset($_REQUEST['post_id'])) {
            $checks[] = $can_edit($_REQUEST['post_id'], 'post_generation_item');
        }
        if (isset($_REQUEST['post_ids'])) {
            $_REQUEST['post_ids'] = array_values(array_filter(
                (array) $_REQUEST['post_ids'],
                static fn($id): bool => $can_edit($id, 'post_generation_item')
            ));
            $checks[] = $_REQUEST['post_ids'] !== [];
        }
        if (!$checks || in_array(false, $checks, true)) {
            wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'spg')]);
        }
    }

    /** @var array<int, int> Mục vừa bị chặn key trùng => mục đang giữ key đó. */
    private array $duplicate_api_keys = [];

    /** Mục API khác đang chứa đúng key này, 0 nếu không có. Mục trong thùng rác không tính. */
    private function find_duplicate_api_key(int $post_id, string $key): int
    {
        $key = trim($key);
        if ($key === '') {
            return 0;
        }
        global $wpdb;

        // So BINARY vì key phân biệt chữ hoa, chữ thường.
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
            WHERE m.meta_key = 'pg_gemini_api_key' AND BINARY TRIM(m.meta_value) = %s
            AND p.post_type = 'gemini_api' AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') AND p.ID <> %d
            ORDER BY p.ID LIMIT 1",
            $key,
            $post_id
        ));
    }

    /** Không ghi key đã có ở mục khác, dù lưu bằng cách nào. Mục đang sửa giữ nguyên key cũ. */
    public function block_duplicate_api_key($check, $post_id, $meta_key, $meta_value)
    {
        if ($meta_key !== 'pg_gemini_api_key' || !is_string($meta_value) || get_post_type($post_id) !== 'gemini_api') {
            return $check;
        }
        $other = $this->find_duplicate_api_key((int) $post_id, $meta_value);
        if (!$other) {
            return $check;
        }
        $this->duplicate_api_keys[(int) $post_id] = $other;

        return false;
    }

    /** Mục chưa có key riêng thì không để ở trạng thái đang dùng. */
    public function draft_duplicate_api_key($post_id): void
    {
        $post_id = (int) $post_id;
        if (get_post_type($post_id) !== 'gemini_api') {
            return;
        }
        $key = trim((string) get_post_meta($post_id, 'pg_gemini_api_key', true));
        $other = $this->find_duplicate_api_key($post_id, $key);
        if ($other) {
            $this->duplicate_api_keys[$post_id] = $other;
        }
        if (get_post_status($post_id) === 'publish' && ($other || ($key === '' && isset($this->duplicate_api_keys[$post_id])))) {
            wp_update_post(['ID' => $post_id, 'post_status' => 'draft']);
        }
    }

    public function duplicate_api_key_location($location, $post_id)
    {
        $other = $this->duplicate_api_keys[(int) $post_id] ?? 0;

        return $other ? add_query_arg('spg_duplicate_key', $other, remove_query_arg('message', $location)) : $location;
    }

    public function duplicate_api_key_notice(): void
    {
        $other = absint($_GET['spg_duplicate_key'] ?? 0);
        if (!$other || get_post_type($other) !== 'gemini_api' || !current_user_can('edit_post', $other)) {
            return;
        }
        printf(
            '<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
            esc_html__('Key này đã có trong danh sách API nên không được lưu.', 'spg'),
            esc_url((string) get_edit_post_link($other, 'raw')),
            esc_html(sprintf(__('Mở mục #%d đang dùng key này', 'spg'), $other))
        );
    }

    public function save_post(int $post_id)
    {
        if (self::$is_saving_order) {
            return;
        }
        self::$is_saving_order = true;

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $post_type = get_post_type($post_id);

        $nonce_action = 'soc_' . $post_type . '_save';
        $nonce_name = 'soc_' . $post_type . '_nonce';
        if (!isset($_POST[$nonce_name]) || !wp_verify_nonce($_POST[$nonce_name], $nonce_action)) {
            return;
        }

        $posted = isset($_POST['pg_layouts']) ? (array) wp_unslash($_POST['pg_layouts']) : [];

        foreach (array_intersect($this->get_layout_slugs($post_type, $post_id), $posted) as $slug) {
            $this->save_layout_post_fields($post_id, $slug);
        }

        $method = 'save_post_' . $post_type;
        if (method_exists($this, $method)) {
            $this->$method($post_id);
        }
    }

    public function restrict_manage_posts($post_type)
    {
        $instance = self::get_instance();
        $filter_posts_columns = self::$cpts;
        foreach ($filter_posts_columns as $_post_type) {
            if ($post_type === $_post_type) {
                $filter_render = self::ADMIN_PATH . 'includes/filters/' . $post_type . '.php';
                if (file_exists($filter_render)) {
                    include_once($filter_render);
                }
            }
        }
    }

    public function wp()
    {
        if (get_current_user_id() == 1 && is_singular('post_generation_item')) {
            // $partner_id = 10586;
            if (isset($_GET['job'])) {
                $this->show_cron();
            }
            // $post_id = 2496;
            //             $prompt = <<<PROMPT
            //             ## Chủ đề:
            //                 Hàm lượng vitamin C trong sơ ri tươi đạt 1.677mg/100g, cao gấp hơn 30 lần cam.

            //                 ## Nội dung:
            //                 Biểu đồ so sánh định lượng hàm lượng vitamin C trên 100g quả tươi giữa sơ ri (~1.677mg), ổi (~228mg), chanh (~53mg) và cam (~53mg). Hàm lượng vitamin C trong sơ ri cao vượt trội gấp hơn 30 lần so với cam tươi và hơn 7 lần so với ổi. Dù vậy, các quả có múi khác vẫn cung cấp lượng chất xơ dồi dào và bảo quản tiện lợi hơn.

            //                 ##Yêu cầu:
            //                 - Hình ảnh minh họa phải trực quan, dễ hiểu.
            // PROMPT;
            //             $data = [
            //                 'prompt' => $prompt,
            //                 'size' => '1280x720',
            //                 "seed" => 42
            //             ];

            //             $headers = [
            //                 'Content-Type: application/json',
            //                 'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            //                 'Origin: ' . site_url('/'),
            //                 'Referer: ' . site_url('/'),
            //                 'Accept-Language: vi-VN,vi;q=0.9,en-US;q=0.8,en;q=0.7',
            //                 'Cookie: SvID=sv191|avFoz|avFSV',
            //             ];

            //             $jsonPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            //             $url = 'https://ai.itmwg.vn/ai-mwg/gen-image/v1/images/generations';
            //             $result = $this->call_curl($url, $headers, $jsonPayload);
            //             if ($result['success']) {
            //                 echo '<img src="data:image/png;base64,' . base64_encode($result['response']) . '" style="max-width:100%">';
            //             }
            // var_dump('<pre>', $result, '</pre>');


            /* $ch      = curl_init();
            $debug   = false;
            $verbose = $debug ? fopen('php://temp', 'w+') : null;

            $options = [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $jsonPayload,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_CONNECTTIMEOUT => 15,
            ];
            if ($debug) {
                $options[CURLOPT_VERBOSE] = true;      // chỉ bật khi WP_DEBUG
                $options[CURLOPT_STDERR]  = $verbose;
            }
            curl_setopt_array($ch, $options);

            $response  = curl_exec($ch);               // false nếu curl_exec thất bại
            $curlErrno = curl_errno($ch);
            $curlError = curl_error($ch);
            $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);                           // chỉ đóng 1 lần, sau khi lấy hết dữ liệu cần

            $success = $curlErrno === 0 && $httpCode >= 200 && $httpCode < 300;

            // Chỉ ghi log verbose khi lỗi, và che API key
            if ($verbose) {
                rewind($verbose);
                $verboseLog = stream_get_contents($verbose);
                fclose($verbose);
                if (!$success && $verboseLog) {
                    $verboseLog = preg_replace('/(key=|x-goog-api-key:\s*)[^\s&]+/i', '$1***', $verboseLog);
                    var_dump('call_curl verbose: ' . $verboseLog);
                }
            }

            $result = [
                'success'    => $success,
                'response'   => $response,
                'http_code'  => $httpCode,
                'curl_errno' => $curlErrno,
                'curl_error' => $curlError,
                // caller (generate_audio_AI) đọc $request['error']
                'error'      => $curlErrno !== 0 ? $curlError : ($success ? '' : 'HTTP ' . $httpCode),
            ];
            var_dump('<pre>', $result, '</pre>'); */

            /*  if (!$result['success']) {
                error_log(sprintf(
                    '[Webhook lỗi] HTTP %d | cURL errno %d: %s | Response: %s',
                    $result['http_code'],
                    $result['curl_errno'],
                    $result['curl_error'] ?: '',
                    $result['response'] !== false ? $result['response'] : '(cURL thất bại, không có response)'
                ));
                return '';
            } */
            // update_post_meta($post_id, 'pg_handle_push_cms_auto_video', 2);
            // do_action('pg_handle_push_cms_auto_gen_video', $post_id);

            // $args = [
            //     'post_type' => 'post_generation_item',
            //     'post_status' => 'any',
            //     'posts_per_page' => -1,
            //     'meta_query' => [
            //         'relation' => 'AND',
            //         [
            //             'key'   => 'pg_partner',
            //             'value' => $partner_id,
            //         ],
            //         [
            //             'key'     => 'pg_link_cms',
            //             'value'   => '^https://cms\.thegioididong\.com/v2',
            //             'compare' => 'REGEXP',
            //         ],
            //     ],
            //     'fields' => 'ids',
            // ];
            // $posts = get_posts($args);
            // var_dump('<pre>', $posts, '</pre>');

            // global $wpdb;
            // $sql = "SELECT * FROM `{$wpdb->prefix}postmeta` WHERE `meta_key` LIKE 'pg_link_cms' AND `meta_value` LIKE 'https://cms.thegioididong.com/v2%';";
            // // update_post_meta($post_id, 'pg_handle_push_cms_auto_video', 1);

            // $post_id = 36578;
            // foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
            //     if (!empty($_SERVER[$k])) {
            //         $ip = trim(explode(',', $_SERVER[$k])[0]);
            //         if (filter_var($ip, FILTER_VALIDATE_IP)) break;
            //     }
            // }

            // $ip = '81.2.69.142';
            // $res = wp_remote_get("http://ip-api.com/json/{$ip}?fields=status,countryCode", ['timeout' => 2]);
            // $country = '';
            // if (!is_wp_error($res)) {
            //     $body = json_decode(wp_remote_retrieve_body($res), true);
            //     if (($body['status'] ?? '') === 'success') {
            //         var_dump('<pre>', $body, '</pre>');
            //         $country = $body['countryCode'];
            //     }
            // }

            // var_dump(function_exists('exec'), ini_get('disable_functions'));
            // $result = $this->omni_render_video_step($post_id);
            // var_dump('<pre>', $result, '</pre>');
            // $result = get_post_meta($post_id, 'video_scripts', true);
            // $result[0]['prompt'] = <<<PROMPT
            //             FIRST FRAME: the provided image is used exactly as frame 0. It already contains the title text inside the cream box. Do not redraw, alter or add any text.

            // A young Vietnamese woman in a wooden armchair inside a cozy home study room. Cinematic realism, warm ambient light, soft golden hues, steady fluid camera, inspiring atmosphere.

            // [0-1s] Title card held almost still, fixed camera, only a subtle ambient light flicker.
            // [1-4s] Hard cut. Medium shot, steady push in: she opens a hardcover book and flips a crisp page forward, warm amber desk lamp light.
            // [4-7s] Close-up, steady pan right: she scans the text with focused eyes, moving her fingers along the margin, soft golden reading light.
            // [7-10s] Medium close-up, steady crane down: she closes the thick book and sets a fabric bookmark inside, warm diffused lamplight.

            // Natural real-time motion, purposeful actions, no slow motion.
            // Ends on: she rests both hands over the closed book on her lap, smiling toward the room.

            // Sound: soft page-turning rustle, quiet room tone, low inspiring acoustic melody under the narration.
            // Off-screen narrator (warm adult Southern Vietnamese voice, medium pace) says in Vietnamese: "Đọc sách mỗi ngày giúp giảm căng thẳng cortisol, cải thiện giấc ngủ sâu và kích thích liên kết synapse bảo vệ não bộ khỏe mạnh.". Only the narrator speaks.
            // No captions, subtitles or other on-screen text after the title card.
            // PROMPT;

            // update_post_meta($post_id,'video_scripts',$result );

            /* global $wpdb; */

            // $content = get_post_field('post_content', $post_id, 'raw');
            // $content =  wpautop($content);
            // $style = "Hình ảnh con người phải là người Việt Nam. Âm thanh giọng nói phải là giọng miền Nam";
            // $result = $this->omni_build_video_script($post_id, $content, 10, $style);
            // if (!empty($result) && !isset($result['error'])) {
            //     update_post_meta($post_id, 'video_scripts', $result);
            // }
            // var_dump('<pre>', $result, '</pre>');
        }
    }
}
