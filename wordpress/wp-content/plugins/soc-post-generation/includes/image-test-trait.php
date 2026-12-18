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
        $samples = $this->image_test_samples();

        include self::TEMPLATES_PATH . 'image-test.php';
    }

    /**
     * Prompt mẫu cho nút "Test nhanh", mỗi mẫu một ngành hàng và một nhóm bố cục ảnh.
     *
     * @return array<string, array{label: string, prompt: string}>
     */
    private function image_test_samples(): array
    {
        $sample = static fn(string $label, string $topic, string $content): array => ['label' => $label, 'prompt' => "## Chủ đề: {$topic}\n\n## Nội dung:\n{$content}"];

        return [
            'connect' => $sample('Điện tử – cổng kết nối', 'Cổng kết nối loa bluetooth để bàn', 'Loa có cổng AUX 3,5 mm, cổng USB-C để sạc và cổng quang optical kết nối với tivi. Kết nối bluetooth 5.3 ổn định trong phạm vi 10 m. Công suất 40 W.'),
            'accessory' => $sample('Thể thao – phụ kiện đi kèm', 'Phụ kiện đi kèm giày chạy bộ', 'Hộp giày chạy bộ đi kèm một bộ dây giày dự phòng, túi đựng giày bằng vải và lót giày êm ái. Giày nặng 240 g, đế foam đàn hồi giúp giảm chấn khi chạy đường dài.'),
            'inside' => $sample('Mỹ phẩm – thành phần', 'Thành phần serum vitamin C', 'Serum chứa 15% vitamin C, kết hợp vitamin E và ferulic acid giúp tăng hiệu quả chống oxy hoá. Hyaluronic acid giữ ẩm cho da. Dung tích 30 ml, dùng 2 đến 3 giọt mỗi sáng.'),
            'material' => $sample('Thời trang – chất liệu', 'Chất liệu vải cotton áo thun basic', 'Áo thun basic dùng vải cotton 100%, định lượng 220 gsm. Vải dày dặn, thấm hút mồ hôi tốt và ít nhăn. Đường may kép ở cổ và tay áo giúp áo bền form sau nhiều lần giặt.'),
            'howto' => $sample('Điện lạnh – hướng dẫn', 'Cách vệ sinh tủ lạnh 2 cánh đúng cách', 'Rút phích cắm và lấy hết thực phẩm ra trước khi vệ sinh. Tháo khay kính và hộc rau, rửa bằng nước ấm pha baking soda. Lau gioăng cửa bằng khăn mềm để tủ kín hơi. Vệ sinh tủ lạnh 3 tháng một lần.'),
            'compare' => $sample('Điện thoại – so sánh', 'So sánh điện thoại bản thường và bản Pro', 'Bản Pro có màn hình 6,7 inch, lớn hơn bản thường 6,1 inch. Bản Pro có 3 camera, thêm camera tele zoom quang 5x; bản thường có 2 camera. Bản thường nhẹ hơn, chỉ 170 g. Cả hai dùng chung chip và sạc nhanh 25 W.'),
            'variant' => $sample('Điện thoại – các màu', 'Các màu của điện thoại bản Pro', 'Điện thoại bản Pro có 4 phiên bản màu: đen titan, trắng titan, xanh sa mạc và titan tự nhiên. Khung viền titan phay xước mờ. Mặt lưng kính nhám hạn chế bám vân tay.'),
            'performance' => $sample('Gia dụng – công suất', 'Công suất nồi chiên không dầu 6 lít', 'Nồi chiên không dầu dung tích 6 lít, công suất 1700 W. Công nghệ khí nóng tuần hoàn giúp chín đều, giòn ngoài mềm trong. Nhiệt độ điều chỉnh từ 80 đến 200 độ C.'),
            'size' => $sample('Laptop – mỏng nhẹ', 'Thiết kế mỏng nhẹ laptop 13 inch', 'Laptop 13 inch có trọng lượng 1,2 kg và độ dày 14,9 mm. Vỏ nhôm nguyên khối, dễ bỏ vào túi xách hoặc ba lô. Bản lề mở 180 độ.'),
            'audience' => $sample('Nội thất – đối tượng dùng', 'Ghế công thái học phù hợp dân văn phòng', 'Ghế công thái học có tựa lưng lưới thoáng khí và đệm đỡ thắt lưng điều chỉnh được. Tay vịn 3D và tựa đầu giúp giảm mỏi vai gáy. Phù hợp người ngồi làm việc trên 8 giờ mỗi ngày.'),
            'deal' => $sample('Đồng hồ – giá và bảo hành', 'Giá bán và bảo hành đồng hồ cơ', 'Đồng hồ cơ máy automatic có giá bán 8,5 triệu đồng. Sản phẩm chính hãng, bảo hành 5 năm. Ưu đãi giảm 10% và tặng kèm dây da trong tháng này.'),
            'news' => $sample('Tin tức – không gắn sản phẩm', 'Xu hướng nhà thông minh năm 2027', 'Nhà thông minh đang trở nên phổ biến với đèn, rèm và khoá cửa điều khiển bằng giọng nói. Thiết bị tiết kiệm điện năng và tự động hoá theo thói quen gia đình. Chi phí lắp đặt ngày càng hợp lý.'),
        ];
    }

    /** Prompt thử dựng từ chính sản phẩm: lần lượt các chủ đề khác nhau, nội dung là thông số của sản phẩm. */
    private function product_test_prompt(WC_Product $product, int $index): string
    {
        $name = html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $topics = ['Thiết kế', 'Thông số nổi bật', 'Phụ kiện đi kèm', 'Cách sử dụng', 'Ai nên mua', 'Chất liệu và hoàn thiện'];
        $specs = array_slice($this->get_product_specs($product), 0, 8);
        $summary = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($product->get_short_description() ?: $product->get_description()), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $content = ($specs ? implode('. ', $specs) . '. ' : '') . mb_substr($summary, 0, 400);

        return "## Chủ đề: {$topics[$index % count($topics)]} {$name}\n\n## Nội dung:\n" . ($content !== '' ? $content : $name);
    }

    public function pg_test_image(): void
    {
        $partner_id = absint($_POST['partner_id'] ?? 0);
        if (!$partner_id) {
            wp_send_json_error(['message' => __('Không tìm thấy cấu hình.', 'spg')]);
        }

        $text = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim(wp_unslash($_POST[$key])) : '';
        // Sản phẩm có sẵn: dùng tên, thông số, mô tả ngoại hình và ảnh thật như khi viết bài thật.
        $shop_product = null;
        if ($text('product_ref') !== '') {
            $shop_product = $this->get_available_product($this->find_product_id(sanitize_text_field($text('product_ref'))));
            if (!$shop_product) {
                wp_send_json_error(['message' => __('Không tìm thấy sản phẩm theo ID hoặc SKU đã nhập.', 'spg')]);
            }
        }
        // Test nhanh gửi kèm số thứ tự để các ảnh chạy song song không trùng mẫu; bấm tay thì dùng bộ đếm.
        $counter_key = 'pg_test_image_index_' . get_current_user_id();
        if (is_numeric($_POST['index'] ?? null)) {
            $index = absint($_POST['index']);
        } else {
            $index = (int) get_transient($counter_key);
            set_transient($counter_key, $index + 1, DAY_IN_SECONDS);
        }
        $prompt = sanitize_textarea_field($text('prompt'));
        if ($prompt === '' && $shop_product && $text('auto_prompt') === '1') {
            $prompt = $this->product_test_prompt($shop_product, $index);
        }
        if ($prompt === '') {
            wp_send_json_error(['message' => __('Hãy nhập prompt.', 'spg')]);
        }
        $product = $shop_product ? [] : $this->read_test_product_image();
        if (is_wp_error($product)) {
            wp_send_json_error(['message' => $product->get_error_message()]);
        }

        $ratio = isset($this->image_ratio_options()[$text('ratio')]) ? $text('ratio') : '16:9';
        $look = isset($this->image_look_options()[$text('look')]) ? $text('look') : 'infographic';
        $topic = preg_match('/^#*\s*Chủ đề\s*:?\s*(.+)$/miu', $prompt, $match) ? trim($match[1]) : '';
        // Mỗi lần test là một mẫu khác, như các ảnh liền nhau trong bài.
        $variant = $this->image_variant($index, $topic ?: $prompt);
        if ($look === 'photo_text') {
            // Soạn chữ và chọn kiểu trình bày trước, để yêu cầu vẽ chừa đúng khoảng trống.
            $variant = $this->plan_image_text($partner_id, $topic, $prompt, [], $variant);
        }
        [$prompts, $system] = $this->build_test_image_prompts($partner_id, $prompt, $product, [
            'variant' => $variant,
            'look' => $look,
            'ratio' => $ratio,
            'use_system' => $text('use_system') === '1',
            'use_watermark' => $text('use_watermark') === '1',
            'type' => $text('type'),
            'style' => sanitize_text_field($text('style')),
            'shop_product' => $shop_product,
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        add_filter('spg_gemini_request_timeout', static fn(): int => 240);
        $started = microtime(true);
        $gemini = new SOCGemini();
        $gemini->setImageSize($this->image_resolution($partner_id, 'post'));
        $result = $gemini->testImage($partner_id, $text('provider'), $prompts, $ratio, $system);
        if (isset($result['error'])) {
            wp_send_json_error(['message' => $result['error']['message'], 'seconds' => round(microtime(true) - $started, 1)]);
        }

        $note = '';
        if ($look === 'photo_text') {
            $printed = $this->print_text_on_image($result, $variant['text'], $variant);
            is_wp_error($printed) ? $note = $printed->get_error_message() : $result = $printed;
        }
        wp_send_json_success([
            'src' => 'data:' . $result['mimeType'] . ';base64,' . $result['data'],
            'seconds' => round(microtime(true) - $started, 1),
            'ratio' => $ratio,
            'note' => $note,
            'prompt' => $prompt,
            'template' => sprintf(__('Mẫu chữ %1$d/200 · bố cục ảnh %2$s', 'spg'), $variant['template'], $variant['composition'])
                . (isset($variant['text']) ? sprintf(__(' · khung %1$s, xếp chữ %2$s, nền %3$s, lượng chữ %4$s', 'spg'), $variant['frame'], $variant['design'], $variant['skin'], $variant['text_load']) : ''),
        ]);
    }

    /** @return array{0: array, 1: string} Các phần prompt và prompt hệ thống, ghép như khi tạo ảnh cho bài thật. */
    private function build_test_image_prompts(int $partner_id, string $prompt, array $product, array $options): array
    {
        $addon = $options['use_system'] ? trim((string) $this->get_scoped_image_setting('pg_prompt_image', $partner_id, 'post')) : '';
        $is_photo = ($options['look'] ?? 'infographic') !== 'infographic';
        $system = $options['use_system'] && $is_photo
            ? $this->photo_system_prompt($options['look'], $options['ratio'], $addon, $options['variant'])
            : '';
        $parts = [['type' => 'text', 'text' => $prompt]];
        $shop_product = $options['shop_product'] ?? null;
        if ($shop_product instanceof WC_Product) {
            // Phần sản phẩm đứng trước chủ đề như khi viết bài thật.
            $parts = [
                ...$this->product_image_parts(
                    html_entity_decode($shop_product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    $this->get_source_category_names(get_post($shop_product->get_id())),
                    $shop_product,
                    0,
                    $partner_id
                ),
                ...$parts,
            ];
        }

        if ($product) {
            $parts[] = ['type' => 'text', 'text' => $this->reference_photo_label()];
            $parts[] = ['type' => 'image', 'mime_type' => $product['mimeType'], 'data' => $product['data']];
            // Ảnh sản phẩm: yêu cầu riêng đã nằm trong system prompt. Gửi thêm như đoạn chữ thì AI hay vẽ nó lên ảnh.
            if ($addon !== '' && !$is_photo) {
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
