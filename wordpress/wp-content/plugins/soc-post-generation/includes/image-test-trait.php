<?php

/** Khung "Test tạo ảnh" trên trang cấu hình: thử prompt mà không tạo bài và không lưu Media. */
trait SOCPostGenerationImageTestTrait
{
    private const IMAGE_TEST_TYPES = ['INFOGRAPHIC', 'CHART', 'ILLUSTRATION', 'DIAGRAM'];

    private function register_image_test_hooks(): void
    {
        add_action('add_meta_boxes_post_generation', [$this, 'register_image_test_meta_box']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_image_test_script']);
        add_action('wp_ajax_pg_test_image', [$this, 'authorize_ajax_request'], 1);
        add_action('wp_ajax_pg_test_image', [$this, 'pg_test_image']);
    }

    public function register_image_test_meta_box(WP_Post $post): void
    {
        if (current_user_can('edit_post', $post->ID)) {
            add_meta_box('soc_pg_image_test', __('Test tạo ảnh', 'spg'), [$this, 'render_image_test_meta_box'], 'post_generation', 'normal', 'low');
        }
    }

    public function enqueue_image_test_script(string $hook_suffix): void
    {
        $screen = get_current_screen();
        if ($hook_suffix === 'post.php' && $screen && $screen->post_type === 'post_generation') {
            wp_enqueue_script('pg-image-test', self::js_uri() . 'image-test.js', ['jquery', 'pg'], self::VERSION, true);
        }
    }

    public function render_image_test_meta_box(WP_Post $post): void
    {
        if ($post->post_status === 'auto-draft') {
            echo '<p>' . esc_html__('Hãy lưu cấu hình trước khi test.', 'spg') . '</p>';
            return;
        }

        $providers = SOCGemini::imageTestProviders($post->ID);
        $ratios = $this->image_ratio_options();
        $ratio = (string) $this->get_scoped_image_setting('pg_image_post_ratio', $post->ID, 'post');
        $types = self::IMAGE_TEST_TYPES;
        $looks = $this->image_look_options();
        $look = $this->get_image_look($post->ID);
        $has_watermark = $this->has_image_watermark($post->ID);

        include self::TEMPLATES_PATH . 'image-test.php';
    }

    public function pg_test_image(): void
    {
        $partner_id = absint($_POST['partner_id'] ?? 0);
        if (!$partner_id) {
            wp_send_json_error(['message' => __('Không tìm thấy cấu hình.', 'spg')]);
        }

        $text = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim(wp_unslash($_POST[$key])) : '';
        $prompt = sanitize_textarea_field($text('prompt'));
        if ($prompt === '') {
            wp_send_json_error(['message' => __('Hãy nhập prompt.', 'spg')]);
        }
        $product = $this->read_test_product_image();
        if (is_wp_error($product)) {
            wp_send_json_error(['message' => $product->get_error_message()]);
        }

        $ratio = isset($this->image_ratio_options()[$text('ratio')]) ? $text('ratio') : '16:9';
        $look = isset($this->image_look_options()[$text('look')]) ? $text('look') : 'infographic';
        $topic = preg_match('/^#*\s*Chủ đề\s*:?\s*(.+)$/miu', $prompt, $match) ? trim($match[1]) : '';
        // Mỗi lần test là một mẫu khác, như các ảnh liền nhau trong bài.
        $counter_key = 'pg_test_image_index_' . get_current_user_id();
        $index = (int) get_transient($counter_key);
        set_transient($counter_key, $index + 1, DAY_IN_SECONDS);
        $variant = $this->image_variant($index, $topic ?: $prompt);
        [$prompts, $system] = $this->build_test_image_prompts($partner_id, $prompt, $product, [
            'variant' => $variant,
            'look' => $look,
            'ratio' => $ratio,
            'use_system' => $text('use_system') === '1',
            'use_watermark' => $text('use_watermark') === '1',
            'type' => $text('type'),
            'style' => sanitize_text_field($text('style')),
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        add_filter('spg_gemini_request_timeout', static fn(): int => 240);
        $started = microtime(true);
        $result = (new SOCGemini())->testImage($partner_id, $text('provider'), $prompts, $ratio, $system);
        if (isset($result['error'])) {
            wp_send_json_error(['message' => $result['error']['message'], 'seconds' => round(microtime(true) - $started, 1)]);
        }

        $note = '';
        if ($look === 'photo_text') {
            $printed = $this->print_text_on_image($result, $this->get_image_overlay_text($partner_id, $topic, $prompt), $variant);
            is_wp_error($printed) ? $note = $printed->get_error_message() : $result = $printed;
        }
        wp_send_json_success([
            'src' => 'data:' . $result['mimeType'] . ';base64,' . $result['data'],
            'seconds' => round(microtime(true) - $started, 1),
            'ratio' => $ratio,
            'note' => $note,
        ]);
    }

    /** @return array{0: array, 1: string} Các phần prompt và prompt hệ thống, ghép như khi tạo ảnh cho bài thật. */
    private function build_test_image_prompts(int $partner_id, string $prompt, array $product, array $options): array
    {
        $addon = $options['use_system'] ? trim((string) $this->get_scoped_image_setting('pg_prompt_image', $partner_id, 'post')) : '';
        $is_photo = ($options['look'] ?? 'infographic') !== 'infographic';
        $system = $options['use_system'] && $is_photo
            ? $this->photo_system_prompt($options['look'], $options['ratio'], $product ? '' : $addon, $options['variant'])
            : '';
        $parts = [['type' => 'text', 'text' => $prompt]];

        if ($product) {
            $parts[] = ['type' => 'text', 'text' => 'ẢNH SẢN PHẨM GỐC: dùng làm căn cứ để tạo ảnh mới theo nội dung yêu cầu ở trên.'];
            $parts[] = ['type' => 'image', 'mime_type' => $product['mimeType'], 'data' => $product['data']];
            if ($addon !== '') {
                $parts[] = ['type' => 'text', 'text' => "Một số yêu cầu khi tạo ảnh:\n\n{$addon}"];
            }
        } elseif ($options['use_system'] && !$is_photo) {
            $type = in_array($options['type'], self::IMAGE_TEST_TYPES, true) ? $options['type'] : 'INFOGRAPHIC';
            $system = $this->build_image_system_prompt($type, $options['style'] ?: 'Clean editorial infographic', $addon);
        }

        if ($options['use_watermark']) {
            $watermark = $this->image_watermark_prompts($partner_id);
            if ($watermark) {
                $parts = [...$parts, ...$watermark];
                $system .= $this->getWatermarkSystemRule();
            }
        }

        return [$parts, $system];
    }

    /** @return array|WP_Error ['mimeType', 'data'], hoặc mảng rỗng nếu không gửi ảnh. */
    private function read_test_product_image(): array|WP_Error
    {
        $file = $_FILES['product'] ?? null;
        if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('pg_test_upload', __('Không tải được ảnh sản phẩm lên. Ảnh có thể quá lớn.', 'spg'));
        }

        $mime = (string) (@getimagesize($file['tmp_name'])['mime'] ?? '');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $file['size'] > 8 * MB_IN_BYTES) {
            return new WP_Error('pg_test_image_type', __('Ảnh sản phẩm phải là JPG, PNG hoặc WebP, tối đa 8 MB.', 'spg'));
        }

        return ['mimeType' => $mime, 'data' => base64_encode((string) file_get_contents($file['tmp_name']))];
    }
}
