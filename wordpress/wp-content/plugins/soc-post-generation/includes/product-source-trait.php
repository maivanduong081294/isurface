<?php

/** Đọc dữ liệu sản phẩm WooCommerce làm dữ liệu cho AI khi viết nội dung cho sản phẩm có sẵn. */
trait SOCPostGenerationProductSourceTrait
{
    private const SPEC_OPTION_NOTE = ' (khách chọn một trong các phiên bản này)';

    /** Sản phẩm gốc (không phải biến thể), hoặc null nếu không tồn tại hay đã bị xoá. */
    private function get_available_product(int $product_id): ?WC_Product
    {
        $product = $product_id > 0 && function_exists('wc_get_product') ? wc_get_product($product_id) : null;
        if ($product && $product->is_type('variation')) {
            $product = wc_get_product($product->get_parent_id());
        }

        return $product && !in_array($product->get_status(), ['trash', 'auto-draft'], true) ? $product : null;
    }

    /** Tìm sản phẩm theo SKU, rồi theo ID. Trả về 0 nếu không có. */
    private function find_product_id(string $reference): int
    {
        if ($reference === '' || !function_exists('wc_get_product_id_by_sku')) {
            return 0;
        }

        $product = $this->get_available_product((int) wc_get_product_id_by_sku($reference))
            ?: $this->get_available_product(ctype_digit($reference) ? (int) $reference : 0);

        return $product ? $product->get_id() : 0;
    }

    /**
     * Thông số khách nhìn thấy: các nhóm "Thông số kỹ thuật" của theme, rồi tới những thuộc tính
     * hiển thị khác của sản phẩm.
     *
     * @return string[] Mỗi phần tử có dạng "Nhãn: giá trị".
     */
    private function get_product_specs(WC_Product $product): array
    {
        $clean = static fn($text): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $attributes = array_filter($product->get_attributes(), static fn($attribute): bool => $attribute instanceof WC_Product_Attribute);
        $is_option = static fn(string $name): bool => $product->is_type('variable')
            && isset($attributes[$name])
            && $attributes[$name]->get_variation();

        $specs = [];
        $add = static function (string $name, string $label, array $values) use (&$specs, $clean, $is_option): void {
            $values = array_values(array_filter(array_map($clean, $values), static fn(string $value): bool => $value !== ''));
            if ($values) {
                $note = count($values) > 1 && $is_option($name) ? self::SPEC_OPTION_NOTE : '';
                $specs[$name] = $clean($label) . ': ' . implode(', ', $values) . $note;
            }
        };

        foreach (function_exists('silver_spec_groups_rows') ? (silver_spec_groups_rows($product) ?: []) : [] as $group) {
            foreach ($group['rows'] as $row) {
                $add($row['taxonomy'], $row['label'], $row['values']);
            }
        }
        foreach ($attributes as $name => $attribute) {
            if (isset($specs[$name]) || (!$attribute->get_visible() && !$is_option($name))) {
                continue;
            }
            $is_taxonomy = $attribute->is_taxonomy();
            $add(
                $name,
                $is_taxonomy && function_exists('silver_attribute_frontend_label')
                    ? silver_attribute_frontend_label($attribute->get_name())
                    : wc_attribute_label($attribute->get_name(), $product),
                $is_taxonomy
                    ? (array) wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'names'])
                    : $attribute->get_options()
            );
        }

        return array_values($specs);
    }

    /** Phần dữ liệu sản phẩm thêm vào prompt bối cảnh. */
    private function product_context(WC_Product $product, int $post_id = 0): string
    {
        $name = html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $category = $this->get_source_category_names(get_post($product->get_id()));
        $specs = $this->get_product_specs($product);
        $plain = static fn(string $html, int $limit): string => mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(
            wp_strip_all_tags(strip_shortcodes($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'
        ))), 0, $limit);
        [$short, $description] = $this->product_original_text($product, $post_id);
        $short = $plain($short, 600);
        $description = $plain($description, 2000);

        return "\n\n## DỮ LIỆU SẢN PHẨM\n"
            . "Tên sản phẩm: {$name}\n"
            . ($category !== '' ? "Danh mục: {$category}\n" : '')
            . ($specs ? "Thông số kỹ thuật:\n- " . implode("\n- ", $specs) . "\n" : '')
            . ($short !== '' ? "Mô tả ngắn hiện có:\n{$short}\n" : '')
            . ($description !== '' ? "Mô tả hiện có:\n{$description}\n" : '')
            . "\nQuy tắc dùng dữ liệu sản phẩm:\n"
            . "- Đây là dữ liệu chính xác. Thông số của sản phẩm chỉ lấy từ đây và từ sườn outline (nếu có); không thêm hoặc đoán thông số khác.\n"
            . ($short !== '' || $description !== ''
                ? "- Mô tả hiện có là dữ liệu về sản phẩm, dùng để hiểu đúng sản phẩm; viết lại bằng lời mới, không chép nguyên câu.\n"
                : '')
            . (!$specs && $short === '' && $description === ''
                ? "- Sản phẩm chưa có thông số và mô tả: chỉ viết kiến thức chung, đúng với loại sản phẩm này. Không đưa con số, kích thước, trọng lượng, xuất xứ, thành phần, giá hay cam kết cụ thể nào không có trong sườn outline.\n"
                : '')
            . "- Tiêu đề h1 của bài là tên sản phẩm.\n"
            . '- Trang sản phẩm đã có bảng thông số kỹ thuật riêng, không lập lại bảng hoặc danh sách toàn bộ thông số trong bài.';
    }

    /**
     * Mô tả ngắn và mô tả của sản phẩm trước khi plugin ghi đè. Sau khi đăng, sản phẩm đã mang nội dung do AI viết,
     * nên lấy bản sao lưu để AI không coi bài cũ của chính nó là dữ liệu.
     *
     * @return array{0: string, 1: string}
     */
    private function product_original_text(WC_Product $product, int $post_id = 0): array
    {
        $backup = $post_id ? get_post_meta($post_id, 'pg_product_backup', true) : null;
        if (is_array($backup) && isset($backup['post_content'])) {
            return [(string) ($backup['post_excerpt'] ?? ""), (string) $backup['post_content']];
        }

        return [$product->get_short_description(), $product->get_description()];
    }

    /**
     * Số từ của bài sản phẩm. Mức chuẩn lấy từ prompt viết bài của cấu hình (không ghi thì 600 đến 900 từ),
     * rồi co giãn theo lượng dữ liệu: từ 15 thông số được dài thêm khoảng một phần ba, không có dữ liệu
     * thì ngắn lại còn khoảng nửa đến hai phần ba, không dưới 300 từ. Dùng chung cho prompt và bảng kiểm tra độ dài.
     *
     * @return array{min: int, max: int, unit: string, data: string} data: many, few hoặc chuỗi rỗng.
     */
    private function product_length_limit(int $post_id): array
    {
        // Đọc cấu hình gốc: get_article_prompt_config_for_post() gọi lại hàm này qua apply_site_target_context().
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $config = $partner_id > 0 ? $this->get_article_prompt_config($partner_id, $this->get_article_category_for_post($post_id)) : [];
        $prompt = (string) ($config['article_prompt'] ?? '');
        $base = $this->parse_article_length($prompt);
        [$min, $max] = [(int) ($base['min'] ?? 0), (int) ($base['max'] ?? 0)];
        if (!$min && !$max) {
            [$min, $max] = [600, 900];
        }
        $max = $max ?: (int) ($min * 1.5);
        $min = $min ?: (int) ($max * 2 / 3);

        $source = $this->get_available_source($this->get_source_id($post_id));
        $product = $source && $source->post_type === 'product' ? wc_get_product($source->ID) : null;
        $spec_count = $product ? count($this->get_product_specs($product)) : count($this->get_saved_specs($post_id));
        $has_data = $spec_count > 0
            || trim((string) get_post_meta($post_id, 'pg_input_outline', true)) !== ''
            || ($product && trim(wp_strip_all_tags(implode(' ', $this->product_original_text($product, $post_id)))) !== '');

        $round = static fn(float $words): int => (int) (round($words / 50) * 50);
        $data = $spec_count >= 15 ? 'many' : ($has_data ? '' : 'few');
        if ($data === 'many') {
            [$min, $max] = [$round($min * 4 / 3), $round($max * 4 / 3)];
        } elseif ($data === 'few') {
            $min = max(300, $round($min / 2));
            $max = max($min + 100, $round($max * 2 / 3));
        }

        return ['min' => $min, 'max' => $max, 'unit' => 'word', 'data' => $data];
    }
    /**
     * Quy tắc trình bày và độ dài cho mọi bài sản phẩm, thêm vào prompt bối cảnh bằng code
     * để có hiệu lực cả với prompt đã lưu trong cấu hình.
     */
    private function product_writing_rules(int $post_id): string
    {
        $limit = $this->product_length_limit($post_id);
        $length = sprintf('%s đến %s từ', number_format_i18n($limit['min']), number_format_i18n($limit['max']))
            . match ($limit['data']) {
                'many' => ', dài hơn mức chung vì sản phẩm có nhiều thông số đáng nói',
                'few' => ', ngắn hơn mức chung vì sản phẩm có ít dữ liệu. Không kéo dài bằng câu chung chung',
                default => '',
            };

        // Lời dặn của cấu hình thường nêu tên cửa hàng ("chuyên viên của X"): sản phẩm ít dữ liệu dễ bị AI
        // viết thành sản phẩm của chính cửa hàng hoặc ghép tên cửa hàng vào tên sản phẩm.
        $keyword = trim((string) (array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true)))[0] ?? ''));
        $identity = $keyword !== ''
            ? "- Sản phẩm của bài là đúng \"{$keyword}\". Thẻ h1 là \"{$keyword}\" hoặc tên đầy đủ hơn của chính sản phẩm đó. Tên cửa hàng hay thương hiệu nêu trong vai trò của bạn chỉ là nơi bán: không ghép vào tên sản phẩm, không coi là hãng sản xuất, không viết sang sản phẩm khác của cửa hàng.\n"
            : '';

        return "\n\n## QUY TẮC CHO BÀI SẢN PHẨM (ưu tiên hơn yêu cầu về độ dài và trình bày ở nơi khác)\n"
            . $identity
            . "- Độ dài: {$length}.\n"
            . "- Ngay sau sapo là danh sách ul gồm 3 đến 5 điểm nổi bật nhất. Mỗi li bắt đầu bằng strong nêu điểm nổi bật, sau đó là căn cứ ngắn, tối đa 20 từ. Đây là danh sách lợi ích, không phải danh sách liệt kê thông số; khi biên tập lại phải giữ danh sách này.\n"
            . "- Mỗi đoạn văn tối đa 4 câu, khoảng 80 từ. Ý dài thì tách đoạn.\n"
            . "- Phải có đặc điểm nhận biết sản phẩm khi dữ liệu có: hình dạng, màu sắc, mùi, chất liệu, quy cách đóng gói hoặc khối lượng.\n"
            . "- Sản phẩm sức khỏe (dược liệu, thảo dược, thực phẩm, thực phẩm chức năng, mỹ phẩm, thiết bị y tế):\n"
            . "  - Trọng tâm là công dụng phổ biến và được ghi nhận rộng rãi nhất của chính loại sản phẩm này, nói rõ nguồn như \"theo Đông y\", \"theo kinh nghiệm dân gian\". Không đưa công dụng phụ hoặc ít được nhắc tới lên làm điểm chính, tiêu đề hay nhóm khách chính.\n"
            . "  - Công dụng truyền thống được ghi nhận rộng rãi trong tài liệu phổ thông về loại sản phẩm này, có ghi nguồn, được coi là có căn cứ dù dữ liệu sản phẩm không nhắc; khi biên tập không xoá các ý này.\n"
            . "  - Dùng \"hỗ trợ\", không hứa chữa khỏi, không nói hiệu quả tuyệt đối.\n"
            . "  - Bắt buộc có mục cách dùng cụ thể: sơ chế, pha, sắc, thoa hoặc kết hợp thế nào. Không nêu liều cố định nếu dữ liệu không có, khi đó khuyên hỏi thầy thuốc. Phần bảo quản không thay cho cách dùng.\n"
            . '  - Bắt buộc nêu ai không nên dùng hoặc cần hỏi bác sĩ trước: phụ nữ mang thai, cho con bú, người có bệnh nền, và nhóm cơ địa không hợp theo tài liệu phổ biến về loại sản phẩm này.';
    }

    // ─── Vẽ ảnh đúng sản phẩm ──────────────────────────────────────────────────

    /** Bài viết cho một sản phẩm: sản phẩm có sẵn hoặc sản phẩm mới tạo từ từ khoá. */
    private function is_product_article(int $post_id): bool
    {
        $source = $this->get_available_source($this->get_source_id($post_id));

        return ($source ? $source->post_type : ($this->get_item_site_target($post_id)['post_type'] ?? '')) === 'product';
    }

    /** @return int[] Ảnh đại diện rồi tới thư viện ảnh của sản phẩm (mặc định là sản phẩm của bài), bỏ ảnh do plugin tạo. */
    private function get_product_photo_ids(int $post_id, ?WC_Product $product = null): array
    {
        $product ??= $this->get_available_product($this->get_source_id($post_id));
        if (!$product) {
            return [];
        }

        return array_values(array_filter(
            array_unique(array_map('intval', [$product->get_image_id(), ...$product->get_gallery_image_ids()])),
            static fn(int $id): bool => $id > 0
                && wp_attachment_is_image($id)
                && !str_starts_with((string) get_post_meta($id, '_wp_attached_file', true), 'partners/')
        ));
    }

    /**
     * Sản phẩm dùng để vẽ ảnh: sản phẩm của bài sản phẩm, hoặc với bài blog là sản phẩm WooCommerce
     * có tên được nhắc trong tiêu đề hay từ khoá. Kết quả tìm được lưu lại để các ảnh sau không tìm lại.
     */
    private function get_image_product(int $post_id): ?WC_Product
    {
        $product = $this->get_available_product($this->get_source_id($post_id));
        if ($product || $this->is_product_article($post_id)) {
            return $product;
        }

        $saved = get_post_meta($post_id, 'pg_image_product', true);
        if ($saved === '') {
            $keywords = array_slice(array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true), 'is_string')), 0, 3);
            $saved = $this->match_product_by_name((string) get_post_field('post_title', $post_id, 'raw') . "\n" . implode("\n", $keywords));
            update_post_meta($post_id, 'pg_image_product', $saved);
        }

        return $this->get_available_product((int) $saved);
    }

    /**
     * Tìm sản phẩm đang bán có tên được nhắc trong đoạn chữ. Một đoạn liền nhau của tên (tính từ chữ đầu,
     * hoặc từ chữ thứ hai để bỏ tên hãng) phải có trong đoạn chữ, và đoạn đó phải có số hiệu model
     * (một chữ có chữ số) hoặc là cả tên. Nhờ vậy "tủ lạnh Panasonic" không khớp nhầm một mẫu tủ lạnh bất kỳ.
     *
     * @return int ID sản phẩm khớp dài nhất, 0 nếu không có.
     */
    private function match_product_by_name(string $text): int
    {
        $words = fn(string $value): array => preg_split('/[^\p{L}\p{N}\-]+/u', mb_strtolower($this->convertString(wp_strip_all_tags($value)), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $haystack = ' ' . implode(' ', $words($text)) . ' ';
        if (trim($haystack) === '' || !post_type_exists('product')) {
            return 0;
        }

        global $wpdb;
        $products = wp_cache_get('pg_product_titles', 'spg');
        if (!is_array($products)) {
            $products = $wpdb->get_results("SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'");
            wp_cache_set('pg_product_titles', $products, 'spg', 5 * MINUTE_IN_SECONDS);
        }

        $mentioned = array_flip($words($text));
        $best = 0;
        $best_length = 1;
        foreach ($products as $product) {
            $name = $words((string) $product->post_title);
            // Mã model riêng như "nr-bv280qsvn", "hd9252" đủ để nhận ra sản phẩm; dung lượng như "256gb" thì không.
            foreach ($name as $word) {
                if (
                    $best_length < 2.5 && isset($mentioned[$word]) && mb_strlen($word) >= 4
                    && preg_match('/\p{L}/u', $word) && preg_match('/\d/u', $word)
                    && !preg_match('/^\d+(?:[.,]\d+)?(?:gb|tb|mb|kg|g|kw|w|l|ml|mm|cm|hz|mah|inch|nits)$/u', $word)
                ) {
                    $best = (int) $product->ID;
                    $best_length = 2.5;
                }
            }
            foreach ([0, 1] as $start) {
                for ($end = count($name); $end - $start > $best_length; $end--) {
                    $part = array_slice($name, $start, $end - $start);
                    if (!str_contains($haystack, ' ' . implode(' ', $part) . ' ')) {
                        continue;
                    }
                    if (preg_grep('/\d/u', $part) || ($start === 0 && $end === count($name))) {
                        $best = (int) $product->ID;
                        $best_length = count($part);
                    }
                    break;
                }
            }
        }

        return $best;
    }

    /**
     * Thông số dùng để vẽ: của sản phẩm có sẵn, hoặc bảng thông số plugin đã lấy ra khi viết bài.
     *
     * @return array{0: string[], 1: string[]} Mọi thông số, và những thông số về ngoại hình.
     */
    private function product_image_specs(int $post_id, ?WC_Product $product): array
    {
        $specs = $product ? $this->get_product_specs($product) : [];
        foreach ($this->get_saved_specs($post_id) as $row) {
            $specs[] = $row['attribute'] . ': ' . implode(', ', (array) $row['values']);
        }
        $specs = array_values(array_unique(array_slice($specs, 0, 60)));
        $looks = preg_grep('/^[^:]*(màu|chất liệu|vật liệu|kích thước|kích cỡ|trọng lượng|khối lượng|kiểu dáng|thiết kế|dung tích|màn hình|cổng|kết nối|chiều|độ dày|số cánh|số cửa|kiểu|size|form|hoàn thiện|vỏ|khung|đế|chân|hình dáng|bề mặt)/iu', $specs) ?: [];

        return [$specs, array_values($looks)];
    }

    /**
     * Mô tả ngoại hình sản phẩm cho cả bài, để các ảnh vẽ cùng một sản phẩm và đúng sản phẩm khi thiếu ảnh thật.
     * Gọi AI viết chữ một lần cho mỗi bài; dữ liệu sản phẩm đổi thì viết lại. Lỗi thì trả về chuỗi rỗng và không thử lại.
     */
    private function product_visual_brief(int $post_id, int $partner_id, string $name, string $category, array $specs, string $context = ''): string
    {
        // Ngữ cảnh không vào khoá: bài viết xong dần trong lúc vẽ, đổi khoá sẽ làm các ảnh sau vẽ khác sản phẩm.
        $key = md5('v2|' . $name . '|' . $category . '|' . implode('|', $specs));
        // Khung test không có bài nên lưu tạm một ngày.
        $saved = $post_id ? get_post_meta($post_id, 'pg_image_product_brief', true) : get_transient('pg_image_product_brief_' . $key);
        if (is_array($saved) && ($saved['key'] ?? '') === $key) {
            return (string) ($saved['text'] ?? '');
        }

        $system = <<<'SYSTEM'
        Bạn mô tả ngoại hình một sản phẩm để hoạ sĩ vẽ đúng sản phẩm đó khi không có ảnh.
        Viết 4 đến 6 gạch đầu dòng, mỗi dòng một câu ngắn, theo thứ tự:
        - Loại sản phẩm và kiểu dáng tổng thể.
        - Hình khối, tỷ lệ và kích thước tương đối.
        - Chất liệu, màu sắc, độ hoàn thiện bề mặt.
        - Các chi tiết đặc trưng và vị trí của chúng, ví dụ nút, cổng, nắp, tay cầm, đường may, đèn.
        - Điểm dễ vẽ nhầm với sản phẩm cùng loại và cách vẽ cho đúng.

        Quy tắc:
        - Xác định loại sản phẩm theo danh mục và ngữ cảnh bài viết, không theo nghĩa đen của từng chữ trong tên. Tên dược liệu, món ăn, giống cây hay tên riêng có thể trùng với tên đồ vật khác.
        - Ưu tiên dữ liệu được cung cấp. Ngoài dữ liệu, chỉ ghi điều chắc chắn đúng với đúng mẫu sản phẩm này; không chắc thì mô tả chung theo loại sản phẩm, không đoán.
        - Không ghi giá, khuyến mãi, thông số không liên quan đến ngoại hình. Không yêu cầu vẽ chữ hay logo.
        - Chỉ trả về các gạch đầu dòng, không tiêu đề, không định dạng markdown khác.
        SYSTEM;
        $input = "Tên sản phẩm: {$name}\n"
            . ($category !== '' ? "Danh mục: {$category}\n" : '')
            . ($specs ? "Thông số:\n- " . implode("\n- ", $specs) . "\n" : '')
            . ($context !== '' ? "Ngữ cảnh bài viết về sản phẩm:\n{$context}" : '');

        $gemini = new SOCGemini();
        $api_key = $this->getApiKeyContent($partner_id);
        if ($api_key) {
            $gemini->setDefaultAPIKey($api_key);
        }
        $response = $gemini->generate_content_AI([$input], [], [], $system);

        $lines = [];
        if (is_string($response) && $this->is_valid_response($response)) {
            foreach (preg_split('/\R/u', $response) ?: [] as $line) {
                $line = trim(preg_replace('/^[\s\-*•\d.]+|[*_#`]/u', '', $line));
                if ($line !== '' && count($lines) < 6) {
                    $lines[] = '- ' . mb_substr($line, 0, 220);
                }
            }
        }
        $text = count($lines) >= 2 ? implode("\n", $lines) : '';
        $post_id
            ? update_post_meta($post_id, 'pg_image_product_brief', ['key' => $key, 'text' => $text])
            : set_transient('pg_image_product_brief_' . $key, ['key' => $key, 'text' => $text], DAY_IN_SECONDS);

        return $text;
    }

    /**
     * Đoạn văn giúp AI hiểu sản phẩm là gì khi chỉ có tên: mô tả của sản phẩm WooCommerce, hoặc ý định tìm kiếm
     * và phần đầu bài đang viết. Rỗng nếu không có gì.
     */
    private function product_visual_context(int $post_id, ?WC_Product $product): string
    {
        $parts = $product ? $this->product_original_text($product, $post_id) : [];
        if ($post_id) {
            $parts[] = (string) get_post_meta($post_id, 'pg_crawl_handle_intent', true);
            $parts[] = (string) get_post_field('post_content', $post_id, 'raw');
        }
        $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(implode("\n", array_map('strval', $parts)))));

        return mb_substr(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 1500);
    }

    /**
     * Phần prompt cho AI biết phải vẽ sản phẩm nào: tên, danh mục, thông số ngoại hình, mô tả ngoại hình
     * và ảnh thật nếu có. Lời dặn dùng chung cho mọi ngành hàng. Ảnh thật phải đứng trước mọi ảnh khác trong prompt.
     * Trả về mảng rỗng nếu bài không gắn với sản phẩm nào.
     */
    private function product_image_prompts(int $post_id): array
    {
        $is_product = $this->is_product_article($post_id);
        $product = $this->get_image_product($post_id);
        if (!$is_product && !$product) {
            return [];
        }

        if ($is_product) {
            $source = $this->get_available_source($this->get_source_id($post_id));
            $keywords = array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true)));
            $title = wp_strip_all_tags((string) get_post_field('post_title', $post_id, 'raw'));
            $name = $source ? $this->source_title($source) : $this->convertString($title ?: (string) ($keywords[0] ?? ''));
            $category = $source ? $this->get_source_category_names($source) : (string) get_post_meta($post_id, 'pg_crawl_category', true);
        } else {
            $name = html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $category = $this->get_source_category_names(get_post($product->get_id()));
        }

        return $this->product_image_parts($name, $category, $product, $post_id, (int) get_post_meta($post_id, 'pg_partner', true), $is_product);
    }

    /**
     * Dựng phần prompt sản phẩm. Dùng chung cho bài thật và khung test (khi đó $post_id là 0).
     *
     * @param bool $is_product Bài viết cho chính sản phẩm này; sai khi bài blog chỉ nhắc đến sản phẩm.
     */
    private function product_image_parts(string $name, string $category, ?WC_Product $product, int $post_id, int $partner_id, bool $is_product = true): array
    {
        $photos = [];
        foreach (array_slice($this->get_product_photo_ids($post_id, $product), 0, 3) as $id) {
            $photo = $this->product_cutout($id, $partner_id) ?: $this->read_product_photo($id);
            if ($photo) {
                $photos[] = ['type' => 'image', 'mime_type' => $photo['mimeType'], 'data' => $photo['data']];
            }
        }
        [$specs, $looks] = $this->product_image_specs($post_id, $product);
        $brief = $this->product_visual_brief($post_id, $partner_id, $name, $category, $specs, $this->product_visual_context($post_id, $product));

        $rules = $photos
            ? sprintf('- %d ảnh đính kèm đầu tiên là ẢNH SẢN PHẨM GỐC, chụp cùng một sản phẩm. Vẽ lại đúng sản phẩm này: giữ nguyên kiểu dáng, tỷ lệ, chất liệu, màu sắc, nhãn và logo in trên chính thân hoặc bao bì, vị trí các chi tiết.', count($photos)) . "\n"
                . "- Chỉ lấy chính sản phẩm từ ảnh gốc. Ảnh gốc có thể là banner: bỏ hết logo và tên shop, tiêu đề, khẩu hiệu, icon, danh sách tính năng, khung, nền, đạo cụ và bố cục nằm ngoài thân sản phẩm; không chép chữ nằm ngoài sản phẩm, không ghép nhiều ảnh lại.\n"
                . '- Ảnh gốc là căn cứ chính; thông số và mô tả ngoại hình chỉ để vẽ đúng những mặt mà ảnh gốc không chụp tới.'
            : "- Vẽ đúng loại và kiểu dáng thật của sản phẩm này theo tên, danh mục, thông số và mô tả ngoại hình: hình khối, tỷ lệ, chất liệu, màu sắc, vị trí các chi tiết đặc trưng.\n"
                . "- Mọi ảnh trong bài vẽ cùng một sản phẩm đúng như mô tả này, chỉ đổi góc chụp và bối cảnh.\n"
                . "- Không thay bằng một sản phẩm cùng loại có kiểu dáng phổ thông hoặc sản phẩm của hãng khác.\n"
                . '- Không vẽ logo hoặc tên hãng.';

        return [[
            'type' => 'text',
            'text' => "## Sản phẩm trong ảnh:\nTên sản phẩm: {$name}\n"
                . ($category !== '' ? "Danh mục: {$category}\n" : '')
                . ($looks ? "Thông số ngoại hình:\n- " . implode("\n- ", $looks) . "\n" : '')
                . ($brief !== '' ? "Mô tả ngoại hình:\n{$brief}\n" : '')
                . $rules . "\n"
                . ($is_product
                    ? "- Áp dụng cả khi chủ đề không nhắc tên sản phẩm, và ưu tiên hơn các quy định chung về loại sản phẩm.\n"
                    : "- Bài viết nhắc đến sản phẩm này. Khi ảnh có sản phẩm thì vẽ đúng sản phẩm này; chủ đề của ảnh không cần sản phẩm thì không bắt buộc đưa vào.\n")
                . ($brief !== '' ? "- Loại sản phẩm lấy theo mô tả ngoại hình, không theo nghĩa đen của từng chữ trong tên.\n" : '')
                . '- Tên sản phẩm, danh mục, thông số và mô tả ngoại hình chỉ để vẽ đúng sản phẩm, không phải chữ cần in lên ảnh.',
        ], ...$photos];
    }

    /** @return array ['mimeType', 'data'] của ảnh cỡ vừa, hoặc mảng rỗng nếu không đọc được. */
    private function read_product_photo(int $attachment_id): array
    {
        $file = (string) get_attached_file($attachment_id);
        $size = image_get_intermediate_size($attachment_id, 'large');
        if ($size && is_file(path_join(dirname($file), $size['file']))) {
            $file = path_join(dirname($file), $size['file']);
        }
        if (!is_file($file)) {
            // Ảnh lưu ở dịch vụ khác, không có trên máy chủ.
            return $this->handle_url_to_image((string) wp_get_attachment_image_url($attachment_id, 'large'));
        }

        $mime = (string) wp_get_image_mime($file);
        $data = in_array($mime, self::ALLOWED_IMAGE_MIMES, true) ? (string) file_get_contents($file) : '';

        return $data !== '' ? ['mimeType' => $mime, 'data' => base64_encode($data)] : [];
    }

    /**
     * Ảnh chỉ có sản phẩm trên nền trong suốt, tách từ ảnh thật trước khi đưa vào luồng vẽ ảnh của bài.
     * Ảnh thật thường là banner có chữ, logo shop, icon; gửi thẳng thì AI hay chép cả banner vào ảnh mới.
     *
     * Tách một lần cho mỗi ảnh, lưu ở uploads/spg-cutouts và dùng lại cho mọi bài; ảnh gốc đổi thì tách lại.
     * Không tách được thì trả về mảng rỗng để dùng ảnh gốc, và một ngày sau mới thử lại.
     *
     * @return array ['mimeType', 'data'], hoặc mảng rỗng.
     */
    private function product_cutout(int $attachment_id, int $partner_id): array
    {
        $file = (string) get_attached_file($attachment_id);
        // "nen-mau": cách tách trên nền màu; ảnh tách theo cách cũ (nền trắng) được tách lại một lần.
        $version = md5('nen-mau|' . (is_file($file) ? $file . '|' . filesize($file) . '|' . filemtime($file) : (string) wp_get_attachment_url($attachment_id)));
        $old_version = is_file($file) ? md5($file . '|' . filesize($file) . '|' . filemtime($file)) : md5((string) wp_get_attachment_url($attachment_id));
        $upload = wp_upload_dir();
        $lock = 'pg_cutout_lock_' . $attachment_id;
        // Ảnh đã tách dùng chung cho mọi hình và mọi bài. Đang có lượt khác tách thì chờ lượt đó xong (tối đa ~2 phút),
        // để mọi hình của bài đều vẽ từ cùng một ảnh tách nền.
        for ($wait = 0; ; $wait++) {
            wp_cache_delete($attachment_id, 'post_meta');
            $saved = get_post_meta($attachment_id, '_pg_cutout', true);
            if (is_array($saved) && ($saved['version'] ?? '') === $version) {
                $path = path_join($upload['basedir'], (string) ($saved['file'] ?? ''));
                if (!empty($saved['file']) && is_file($path)) {
                    return ['mimeType' => 'image/png', 'data' => base64_encode((string) file_get_contents($path))];
                }
                if (!empty($saved['failed']) && time() - (int) $saved['failed'] < DAY_IN_SECONDS) {
                    return [];
                }
            }
            if (!get_transient($lock) || $wait >= 40) {
                break;
            }
            sleep(3);
        }
        if (get_transient($lock) || !function_exists('imagecreatefromstring')) {
            return [];
        }
        set_transient($lock, 1, 3 * MINUTE_IN_SECONDS);

        $png = '';
        $photo = $this->read_product_photo($attachment_id);
        if ($photo) {
            // Nền màu thay vì nền trắng: phần trắng của sản phẩm và bóng đổ không lẫn với nền.
            $shares = $this->cutout_key_shares((string) base64_decode((string) $photo['data'], true));
            // AI làm theo nền xanh lá đều nhất; ảnh rất nhiều xanh lá thì thử hồng tím trước.
            $keys = [$shares['green'] > 0.1 && $shares['green'] > $shares['magenta'] ? 'magenta' : 'green', 'green'];
            $colors = ['green' => 'xanh lá thuần #00FF00 (pure green screen)', 'magenta' => 'hồng tím thuần #FF00FF (pure magenta screen)'];
            $system = <<<'SYSTEM'
            Tách sản phẩm trong ảnh đính kèm ra khỏi mọi thứ xung quanh.
            - Ảnh kết quả chỉ có đúng một sản phẩm chính, nguyên vẹn, không bị cắt mép. Ảnh gốc có nhiều góc chụp hoặc nhiều sản phẩm giống nhau thì chỉ lấy một sản phẩm rõ nhất, chụp chính diện.
            - Giữ đúng hình dáng, tỷ lệ, màu sắc, chất liệu, nhãn và logo in trên chính thân hoặc bao bì sản phẩm. Không vẽ lại kiểu khác, không thêm chi tiết.
            - Bỏ hết những gì nằm ngoài thân sản phẩm: chữ, tiêu đề, khẩu hiệu, logo shop, icon, khung, bảng, nền, đạo cụ, tay người, bóng đổ, phản chiếu.
            - Nền {color} đồng nhất khắp ảnh, không vân, không đổ bóng, kể cả phần nhìn xuyên qua khe hở của sản phẩm. Màu nền không hắt lên sản phẩm; phần trắng, xám của sản phẩm giữ đúng màu trắng, xám.
            - Sản phẩm nằm giữa ảnh, chiếm khoảng 80% chiều cao hoặc chiều rộng.
            SYSTEM;
            $gemini = new SOCGemini();
            $api_key = $this->getImageProviderKey($partner_id);
            if ($api_key) {
                $gemini->setDefaultAPIKey($api_key);
            }
            $gemini->setImageSize('1K');
            $drawn = '';
            // AI đôi khi vẫn trả nền trắng: vẽ lại một lần, vẫn vậy thì mới lọc theo nền trắng.
            foreach ($keys as $try => $key) {
                $result = $gemini->generator_image_AI_raw_v3([
                    ['type' => 'image', 'mime_type' => $photo['mimeType'], 'data' => $photo['data']],
                    ['type' => 'text', 'text' => "Tách sản phẩm trong ảnh này ra nền {$colors[$key]}." . ($try ? ' Toàn bộ nền phải là đúng màu này, tuyệt đối không dùng nền trắng.' : '')],
                ], '1:1', str_replace('{color}', $colors[$key], $system));
                if (!$this->is_valid_response_v3($result) || empty($result[0]['data'])) {
                    break;
                }
                $drawn = (string) base64_decode((string) $result[0]['data'], true);
                $png = $this->key_to_transparent($drawn, $key, $shares[$key] >= 0.002);
                if ($png !== '') {
                    break;
                }
            }
            if ($png === '' && $drawn !== '') {
                $png = $this->white_to_transparent($drawn);
            }
        }

        $relative = 'spg-cutouts/' . $attachment_id . '.png';
        $path = path_join($upload['basedir'], $relative);
        if ($png !== '' && wp_mkdir_p(dirname($path)) && file_put_contents($path, $png) !== false) {
            update_post_meta($attachment_id, '_pg_cutout', ['version' => $version, 'file' => $relative]);
        } elseif (is_array($saved) && !empty($saved['file']) && is_file(path_join($upload['basedir'], (string) $saved['file'])) && ($saved['version'] ?? '') === $old_version) {
            // Tách lại không được mà ảnh gốc không đổi: dùng tiếp ảnh tách theo cách cũ.
            $png = (string) file_get_contents(path_join($upload['basedir'], (string) $saved['file']));
            update_post_meta($attachment_id, '_pg_cutout', ['version' => $version, 'file' => (string) $saved['file']]);
        } else {
            update_post_meta($attachment_id, '_pg_cutout', ['version' => $version, 'failed' => time()]);
            $png = '';
        }
        delete_transient($lock);

        return $png !== '' ? ['mimeType' => 'image/png', 'data' => base64_encode($png)] : [];
    }

    /**
     * Phần ảnh gốc có tông xanh lá và tông hồng tím, để chọn màu nền tách.
     *
     * @return array{green: float, magenta: float}
     */
    private function cutout_key_shares(string $binary): array
    {
        $source = $binary !== '' ? @imagecreatefromstring($binary) : false;
        if (!$source) {
            return ['green' => 1.0, 'magenta' => 1.0];
        }
        $small = imagescale($source, 120, -1, IMG_BILINEAR_FIXED);
        imagedestroy($source);
        if (!$small) {
            return ['green' => 1.0, 'magenta' => 1.0];
        }
        $green = $magenta = 0;
        for ($y = 0, $h = imagesy($small); $y < $h; $y++) {
            for ($x = 0; $x < 120; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                [$r, $g, $b] = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
                $green += (int) ($g - max($r, $b) > 18);
                $magenta += (int) (min($r, $b) - $g > 18);
            }
        }
        imagedestroy($small);

        return ['green' => $green / (120 * $h), 'magenta' => $magenta / (120 * $h)];
    }

    /**
     * Đổi nền xanh lá hoặc hồng tím thành trong suốt, rồi cắt sát sản phẩm.
     * - Nền và bóng đổ trên nền: loang từ mép ảnh qua mọi điểm còn sắc của nền, kể cả chỗ tối.
     * - Khe hở nằm giữa sản phẩm: chỉ xoá khi màu gần trùng nền, để không đục mất chữ, logo cùng tông.
     * - Viền sản phẩm: trong suốt dần và bỏ màu nền hắt lên.
     * - Ảnh gốc cũng có tông màu nền ($same_tone, ví dụ lá cây, logo xanh): chỉ coi là nền khi màu gần như thuần.
     * - Ảnh gốc không có tông đó mà sản phẩm vẫn ám màu nền là thuỷ tinh, nhựa trong: đổi phần ám thành độ trong suốt.
     * Trả về PNG, hoặc chuỗi rỗng nếu mép ảnh không phải màu nền đã yêu cầu.
     */
    private function key_to_transparent(string $binary, string $key, bool $same_tone = false): string
    {
        $source = $binary !== '' ? @imagecreatefromstring($binary) : false;
        if (!$source) {
            return '';
        }
        $scale = min(1, 1024 / max(imagesx($source), imagesy($source)));
        [$w, $h] = [max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale))];
        $image = imagecreatetruecolor($w, $h);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, imagesx($source), imagesy($source));
        imagedestroy($source);

        $is_green = $key === 'green';
        // Phần sắc nền trong một điểm màu: [chênh lệch, tỷ lệ so với độ sáng của điểm đó].
        $tint = static function (int $rgb) use ($is_green): array {
            [$r, $g, $b] = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
            [$high, $low] = $is_green ? [$g, max($r, $b)] : [min($r, $b), $g];

            return [$high - $low, $high > 0 ? ($high - $low) / $high : 0];
        };
        $border = [];
        for ($x = 0; $x < $w; $x += 4) {
            array_push($border, $x, ($h - 1) * $w + $x);
        }
        for ($y = 0; $y < $h; $y += 4) {
            array_push($border, $y * $w, $y * $w + $w - 1);
        }
        $sum = [0, 0, 0];
        $match = 0;
        foreach ($border as $i) {
            $rgb = imagecolorat($image, $i % $w, intdiv($i, $w));
            [$diff, $ratio] = $tint($rgb);
            if ($diff > 90 && $ratio > 0.6) {
                $match++;
                $sum = [$sum[0] + (($rgb >> 16) & 255), $sum[1] + (($rgb >> 8) & 255), $sum[2] + ($rgb & 255)];
            }
        }
        if ($match < count($border) * 0.8) {
            imagedestroy($image);
            return '';
        }
        $back = array_map(static fn(int $value): float => $value / $match, $sum);

        $min_ratio = $same_tone ? 0.84 : 0.55;
        // Sản phẩm cùng tông nền: chỗ rất tối chỉ là bóng đổ khi tối dần đều; đổi màu đột ngột là mép sản phẩm (lá tối).
        $bright = $same_tone ? 0.4 * ($is_green ? $back[1] : min($back[0], $back[2])) : 0;
        // 0: sản phẩm, 1: nền.
        $clear = str_repeat("\0", $w * $h);
        $queue = $border;
        while ($queue) {
            $i = array_pop($queue);
            if ($clear[$i] === "\1") {
                continue;
            }
            [$x, $y] = [$i % $w, intdiv($i, $w)];
            [$diff, $ratio] = $tint(imagecolorat($image, $x, $y));
            if ($diff < 22 || $ratio < $min_ratio) {
                continue;
            }
            if ($diff < $bright) {
                $smooth = false;
                foreach ([[-2, 0], [2, 0], [0, -2], [0, 2]] as [$dx, $dy]) {
                    [$nx, $ny] = [$x + $dx, $y + $dy];
                    if ($nx >= 0 && $ny >= 0 && $nx < $w && $ny < $h && $clear[$ny * $w + $nx] === "\1") {
                        $step = $tint(imagecolorat($image, $nx, $ny))[0] - $diff;
                        if ($step > 16) {
                            $smooth = false;
                            break;
                        }
                        $smooth = true;
                    }
                }
                if (!$smooth) {
                    continue;
                }
            }
            $clear[$i] = "\1";
            if ($x > 0) $queue[] = $i - 1;
            if ($x < $w - 1) $queue[] = $i + 1;
            if ($y > 0) $queue[] = $i - $w;
            if ($y < $h - 1) $queue[] = $i + $w;
        }
        for ($i = 0, $n = $w * $h; $i < $n; $i++) {
            if ($clear[$i] === "\0") {
                $rgb = imagecolorat($image, $i % $w, intdiv($i, $w));
                if (abs((($rgb >> 16) & 255) - $back[0]) + abs((($rgb >> 8) & 255) - $back[1]) + abs(($rgb & 255) - $back[2]) < 70) {
                    $clear[$i] = "\1";
                }
            }
        }
        $share = substr_count($clear, "\1") / ($w * $h);
        if ($share < 0.05 || $share > 0.985) {
            imagedestroy($image);
            return '';
        }

        [$left, $top, $right, $bottom] = [$w, $h, 0, 0];
        for ($y = 0; $y < $h; $y++) {
            $row = substr($clear, $y * $w, $w);
            // Bụi lẻ một hai điểm không tính vào khung sản phẩm.
            if (substr_count($row, "\0") > 2) {
                [$left, $right] = [min($left, (int) strpos($row, "\0")), max($right, (int) strrpos($row, "\0"))];
                [$top, $bottom] = [min($top, $y), max($bottom, $y)];
            }
        }
        $glass = false;
        if (!$same_tone) {
            // Ám màu nền trên hơn 4% sản phẩm mới là vật trong suốt; ít hơn chỉ là màu hắt nhẹ ở viền.
            $tinted = $solid = 0;
            for ($i = 0, $n = $w * $h; $i < $n; $i += 3) {
                if ($clear[$i] === "\0") {
                    [$diff, $ratio] = $tint(imagecolorat($image, $i % $w, intdiv($i, $w)));
                    $solid++;
                    $tinted += (int) ($diff > 40 && $ratio > 0.3);
                }
            }
            $glass = $tinted > $solid * 0.04;
        }
        $back_diff = $is_green ? $back[1] - max($back[0], $back[2]) : min($back[0], $back[2]) - $back[1];
        $pad = (int) round(max($right - $left, $bottom - $top) * 0.04);
        [$left, $top] = [max(0, $left - $pad), max(0, $top - $pad)];
        [$right, $bottom] = [min($w - 1, $right + $pad), min($h - 1, $bottom + $pad)];

        $out = imagecreatetruecolor($right - $left + 1, $bottom - $top + 1);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $transparent = imagecolorallocatealpha($out, 255, 255, 255, 127);
        for ($y = $top; $y <= $bottom; $y++) {
            for ($x = $left; $x <= $right; $x++) {
                $i = $y * $w + $x;
                // Vật trong suốt: độ trong tính theo từng điểm ở dưới, không cắt cứng thành từng mảng.
                if (!$glass && $clear[$i] === "\1") {
                    imagesetpixel($out, $x - $left, $y - $top, $transparent);
                    continue;
                }
                $rgb = imagecolorat($image, $x, $y);
                [$diff, $ratio] = $tint($rgb);
                if ($glass && $diff > 0) {
                    // Điểm màu = màu thật × độ đặc + màu nền × phần nhìn xuyên: giải ngược ra màu thật.
                    $through = $diff / $back_diff;
                    // 6% cuối là độ lệch màu tự nhiên của nền.
                    $solid = max(0, (1 - $through - 0.06) / 0.94);
                    if ($solid <= 0) {
                        imagesetpixel($out, $x - $left, $y - $top, $transparent);
                        continue;
                    }
                    $real = [];
                    foreach ([16, 8, 0] as $channel => $shift) {
                        $real[] = (int) max(0, min(255, round(((($rgb >> $shift) & 255) - $back[$channel] * $through) / (1 - $through))));
                    }
                    imagesetpixel($out, $x - $left, $y - $top, ((int) round(127 * (1 - $solid)) << 24) | ($real[0] << 16) | ($real[1] << 8) | $real[2]);
                    continue;
                }
                if ($same_tone) {
                    $rgb = $this->cutout_edge_pixel($image, $clear, $x, $y, $w, $h, $back);
                    imagesetpixel($out, $x - $left, $y - $top, $rgb);
                    continue;
                }
                $edge = false;
                // Ba điểm sát nền mới là viền; phần trong giữ nguyên màu thật.
                for ($step = 1; $diff > 0 && !$edge && $step <= 3; $step++) {
                    $edge = $x >= $step && $clear[$i - $step] === "\1" || $x + $step < $w && $clear[$i + $step] === "\1"
                        || $y >= $step && $clear[$i - $step * $w] === "\1" || $y + $step < $h && $clear[$i + $step * $w] === "\1";
                }
                if ($edge) {
                    [$r, $g, $b] = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
                    [$r, $g, $b] = $is_green ? [$r, $g - $diff, $b] : [$r - $diff, $g, $b - $diff];
                    $alpha = (int) round(127 * min(1, max(0, ($ratio - 0.12) / 0.5)));
                    $rgb = ($alpha << 24) | ($r << 16) | ($g << 8) | $b;
                }
                imagesetpixel($out, $x - $left, $y - $top, $rgb);
            }
        }
        imagedestroy($image);
        ob_start();
        imagepng($out);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    /**
     * Điểm ở viền sản phẩm cùng tông với nền: so với màu bên trong ngay cạnh để biết nền lẫn vào bao nhiêu,
     * nhờ vậy viền lá cây vẫn xanh còn viền chậu trắng không ám xanh. Điểm không ở viền giữ nguyên.
     *
     * @param array<int, float> $back Màu nền.
     */
    private function cutout_edge_pixel(\GdImage $image, string $clear, int $x, int $y, int $w, int $h, array $back): int
    {
        $rgb = imagecolorat($image, $x, $y);
        for ($step = 1; $step <= 3; $step++) {
            foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                [$bx, $by] = [$x + $dx * $step, $y + $dy * $step];
                if ($bx < 0 || $by < 0 || $bx >= $w || $by >= $h || $clear[$by * $w + $bx] !== "\1") {
                    continue;
                }
                $depth = 5 - $step;
                [$ix, $iy] = [$x - $dx * $depth, $y - $dy * $depth];
                if ($ix < 0 || $iy < 0 || $ix >= $w || $iy >= $h || $clear[$iy * $w + $ix] === "\1") {
                    continue;
                }
                $inner = imagecolorat($image, $ix, $iy);
                $dot = $length = 0.0;
                foreach ([16, 8, 0] as $channel => $shift) {
                    $toward = $back[$channel] - (($inner >> $shift) & 255);
                    $dot += ((($rgb >> $shift) & 255) - (($inner >> $shift) & 255)) * $toward;
                    $length += $toward * $toward;
                }
                $through = $length > 0 ? min(1, max(0, $dot / $length)) : 0;

                return $through > 0.06 ? ((int) round(127 * $through) << 24) | ($inner & 0xFFFFFF) : $rgb;
            }
        }

        return $rgb;
    }

    /**
     * Đổi nền trắng nối liền với mép ảnh thành trong suốt (loang từ mép nên phần trắng bên trong sản phẩm vẫn giữ),
     * rồi cắt sát sản phẩm. Trả về PNG, hoặc chuỗi rỗng nếu ảnh không giống ảnh tách nền
     * (sản phẩm quá nhỏ, hoặc gần như không có nền trắng).
     */
    private function white_to_transparent(string $binary): string
    {
        $source = $binary !== '' ? @imagecreatefromstring($binary) : false;
        if (!$source) {
            return '';
        }
        $scale = min(1, 1024 / max(imagesx($source), imagesy($source)));
        [$w, $h] = [max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale))];
        $image = imagecreatetruecolor($w, $h);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, imagesx($source), imagesy($source));
        imagedestroy($source);

        $is_white = static function (int $rgb): bool {
            return (($rgb >> 16) & 255) >= 238 && (($rgb >> 8) & 255) >= 238 && ($rgb & 255) >= 238;
        };
        $clear = array_fill(0, $w * $h, false);
        $queue = [];
        for ($x = 0; $x < $w; $x++) {
            $queue[] = $x;
            $queue[] = ($h - 1) * $w + $x;
        }
        for ($y = 0; $y < $h; $y++) {
            $queue[] = $y * $w;
            $queue[] = $y * $w + $w - 1;
        }
        $count = 0;
        while ($queue) {
            $i = array_pop($queue);
            if ($clear[$i]) {
                continue;
            }
            [$x, $y] = [$i % $w, intdiv($i, $w)];
            if (!$is_white(imagecolorat($image, $x, $y))) {
                continue;
            }
            $clear[$i] = true;
            $count++;
            if ($x > 0) $queue[] = $i - 1;
            if ($x < $w - 1) $queue[] = $i + 1;
            if ($y > 0) $queue[] = $i - $w;
            if ($y < $h - 1) $queue[] = $i + $w;
        }
        $share = $count / ($w * $h);
        if ($share < 0.05 || $share > 0.97) {
            imagedestroy($image);
            return '';
        }

        // Cắt sát phần sản phẩm, chừa lề 4%.
        [$left, $top, $right, $bottom] = [$w, $h, 0, 0];
        for ($i = 0, $n = $w * $h; $i < $n; $i++) {
            if (!$clear[$i]) {
                [$x, $y] = [$i % $w, intdiv($i, $w)];
                [$left, $top, $right, $bottom] = [min($left, $x), min($top, $y), max($right, $x), max($bottom, $y)];
            }
        }
        $pad = (int) round(max($right - $left, $bottom - $top) * 0.04);
        [$left, $top] = [max(0, $left - $pad), max(0, $top - $pad)];
        [$right, $bottom] = [min($w - 1, $right + $pad), min($h - 1, $bottom + $pad)];

        $out = imagecreatetruecolor($right - $left + 1, $bottom - $top + 1);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $transparent = imagecolorallocatealpha($out, 255, 255, 255, 127);
        for ($y = $top; $y <= $bottom; $y++) {
            for ($x = $left; $x <= $right; $x++) {
                imagesetpixel($out, $x - $left, $y - $top, $clear[$y * $w + $x] ? $transparent : imagecolorat($image, $x, $y));
            }
        }
        imagedestroy($image);
        ob_start();
        imagepng($out);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    /** Cảnh báo khi bài sản phẩm thiếu thông số hoặc ảnh thật; chuỗi rỗng nếu đã đủ. */
    private function product_data_warning(int $post_id): string
    {
        if (!$this->is_product_article($post_id)) {
            return '';
        }

        $missing = [];
        $product = $this->get_available_product($this->get_source_id($post_id));
        if (trim((string) get_post_meta($post_id, 'pg_input_outline', true)) === '' && (!$product || !$this->get_product_specs($product))) {
            $missing[] = __('Chưa có thông số nên nội dung sẽ chung chung: hãy ghi các thông số chính của sản phẩm (kích thước, chất liệu, màu sắc, tính năng…) vào ô Outline.', 'spg');
        }
        $images = array_values(array_filter((array) get_post_meta($post_id, 'pg_input_images', true)));
        if (
            $images
            && $this->is_auto_mode($images)
            && get_post_meta((int) get_post_meta($post_id, 'pg_partner', true), 'pg_article_image_allow', true)
            && !$this->get_product_photo_ids($post_id)
        ) {
            $missing[] = __('Chưa có ảnh thật nên ảnh AI sẽ không giống hẳn sản phẩm: hãy thay auto ở ô Hình ảnh bằng link ảnh chụp sản phẩm.', 'spg');
        }

        return implode(' ', $missing);
    }

    /** Ô tìm sản phẩm của WooCommerce trên trang "Tạo bài hàng loạt". */
    public function enqueue_product_search(): void
    {
        if (($_GET['page'] ?? '') === 'pg-create-articles' && class_exists('WooCommerce')) {
            wp_enqueue_script('wc-enhanced-select');
            wp_enqueue_style('woocommerce_admin_styles');
        }
    }
}
