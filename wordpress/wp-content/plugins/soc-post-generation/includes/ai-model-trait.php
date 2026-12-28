<?php

/** Nút "Cài model" trên danh sách API: đổi tên và thứ tự model khi Google hoặc Agnes ra bản mới, không cần sửa code. */
trait SOCPostGenerationAiModelTrait
{
    private function register_ai_model_hooks(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_ai_model_assets']);
        add_action('admin_notices', [$this, 'ai_model_notice']);
        add_action('admin_footer', [$this, 'render_ai_model_dialog'], 11); // Sau Import, Export để nút đứng cuối.
        add_action('admin_post_pg_save_ai_models', [$this, 'handle_ai_model_save']);
        add_action('wp_ajax_pg_list_ai_models', [$this, 'handle_ai_model_list']);
    }

    public function enqueue_ai_model_assets(): void
    {
        if ($this->is_api_key_list()) {
            wp_enqueue_style('pg-ai-models', self::css_uri() . 'ai-models.css', ['pg-api-keys'], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/css/ai-models.css'));
            wp_enqueue_script('pg-ai-models', self::js_uri() . 'ai-models.js', ['pg-api-keys'], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/js/ai-models.js'), true);
        }
    }

    public function render_ai_model_dialog(): void
    {
        if (!$this->is_api_key_list()) {
            return;
        }
        $groups = [
            'gemini' => [
                'label' => __('Gemini', 'spg'),
                'job' => __('Viết và sửa bài', 'spg'),
                'help' => __('Model 1 hết lượt hoặc quá tải thì chuyển sang model 2, rồi tiếp tục xuống dưới.', 'spg'),
            ],
            'lite' => [
                'label' => __('Gemini Lite', 'spg'),
                'job' => __('Phân tích, soát lỗi, viết meta', 'spg'),
                'help' => __('Khi mọi model ở đây đều hết lượt, các bước này chuyển sang nhóm Gemini.', 'spg'),
            ],
            'agnes' => [
                'label' => __('Agnes', 'spg'),
                'job' => __('Viết, phân tích, soát lỗi', 'spg'),
                'help' => __('Model 1 lỗi thì chuyển sang model 2. Các bản Pro của Agnes có thể tính phí.', 'spg'),
            ],
            'gemini_image' => [
                'label' => __('Gemini tạo ảnh', 'spg'),
                'job' => __('Vẽ hình cho bài', 'spg'),
                'help' => __('Chỉ dùng model có chữ "image" trong tên. Model 1 lỗi thì chuyển sang model 2.', 'spg'),
            ],
            'agnes_image' => [
                'label' => __('Agnes tạo ảnh', 'spg'),
                'job' => __('Vẽ hình cho bài', 'spg'),
                'help' => __('Chỉ dùng model có chữ "image" trong tên. Model 1 lỗi thì chuyển sang model 2.', 'spg'),
            ],
        ];

        include self::TEMPLATES_PATH . 'ai-model-dialog.php';
    }

    public function ai_model_notice(): void
    {
        $notice_key = 'pg_ai_models_' . get_current_user_id();
        $notice = $this->is_api_key_list() ? get_transient($notice_key) : null;
        if (!is_array($notice)) {
            return;
        }
        delete_transient($notice_key);
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $notice['ignored'] ? 'warning' : 'success', esc_html(
            __('Đã lưu danh sách model. Lượt gọi AI kế tiếp sẽ dùng danh sách mới.', 'spg')
            . ($notice['ignored'] ? ' ' . sprintf(__('Bỏ qua tên không hợp lệ: %s', 'spg'), implode(', ', $notice['ignored'])) : '')
        ));
    }

    public function handle_ai_model_save(): void
    {
        check_admin_referer('pg_save_ai_models');
        if (!$this->can_import_api_keys()) {
            wp_die(esc_html__('Bạn không có quyền cài model.', 'spg'), '', ['response' => 403]);
        }
        $posted = is_array($_POST['models'] ?? null) ? wp_unslash($_POST['models']) : [];
        set_transient('pg_ai_models_' . get_current_user_id(), ['ignored' => $this->save_ai_models($posted)], 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect($this->api_key_list_url());
        exit;
    }

    /**
     * Danh sách trống hoặc giống mặc định thì không lưu, để bản cập nhật plugin sau này đổi được mặc định.
     *
     * @param array<string, mixed> $posted
     * @return string[] Các tên bị bỏ qua.
     */
    private function save_ai_models(array $posted): array
    {
        $before = SOCGemini::aiModels('gemini');
        $saved = [];
        $ignored = [];
        foreach (SOCGemini::defaultAiModels() as $group => $default) {
            $names = [];
            foreach (array_slice((array) ($posted[$group] ?? []), 0, 40) as $name) {
                $name = is_string($name) ? (string) preg_replace('~^models/~i', '', trim($name)) : '';
                if ($name === '') {
                    continue;
                }
                if (preg_match('/^[a-z0-9][a-z0-9._\-]{2,80}$/i', $name)) {
                    $names[] = $name;
                } else {
                    $ignored[] = mb_substr(sanitize_text_field($name), 0, 60);
                }
            }
            $names = array_slice(array_values(array_unique($names)), 0, 15);
            if ($names && $names !== $default) {
                $saved[$group] = $names;
            }
        }
        update_option('pg_ai_models', $saved);

        // Mỗi key đang nhớ vị trí model trong danh sách cũ.
        if (SOCGemini::aiModels('gemini') !== $before) {
            foreach (get_posts(['post_type' => 'gemini_api', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => 'gemini_model', 'suppress_filters' => true]) as $id) {
                update_post_meta($id, 'gemini_model', 0);
            }
        }

        return $ignored;
    }

    /** Danh sách model mà Google và Agnes đang mở cho key của bạn. */
    public function handle_ai_model_list(): void
    {
        check_ajax_referer('pg_save_ai_models');
        if (!$this->can_import_api_keys()) {
            wp_send_json_error(null, 403);
        }
        wp_send_json_success((new SOCGemini())->availableAiModels());
    }
}
