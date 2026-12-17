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
    private function product_context(WC_Product $product): string
    {
        $name = html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $category = $this->get_source_category_names(get_post($product->get_id()));
        $specs = $this->get_product_specs($product);

        return "\n\n## DỮ LIỆU SẢN PHẨM\n"
            . "Tên sản phẩm: {$name}\n"
            . ($category !== '' ? "Danh mục: {$category}\n" : '')
            . ($specs ? "Thông số kỹ thuật:\n- " . implode("\n- ", $specs) . "\n" : '')
            . "\nQuy tắc dùng dữ liệu sản phẩm:\n"
            . "- Đây là dữ liệu chính xác. Thông số của sản phẩm chỉ lấy từ đây và từ sườn outline (nếu có); không thêm hoặc đoán thông số khác.\n"
            . "- Tiêu đề h1 của bài là tên sản phẩm.\n"
            . '- Trang sản phẩm đã có bảng thông số kỹ thuật riêng, không lập lại bảng hoặc danh sách toàn bộ thông số trong bài.';
    }

    // ─── Vẽ ảnh đúng sản phẩm ──────────────────────────────────────────────────

    /** Bài viết cho một sản phẩm: sản phẩm có sẵn hoặc sản phẩm mới tạo từ từ khoá. */
    private function is_product_article(int $post_id): bool
    {
        $source = $this->get_available_source($this->get_source_id($post_id));

        return ($source ? $source->post_type : ($this->get_item_site_target($post_id)['post_type'] ?? '')) === 'product';
    }

    /** @return int[] Ảnh đại diện rồi tới thư viện ảnh của sản phẩm có sẵn, bỏ ảnh do plugin tạo. */
    private function get_product_photo_ids(int $post_id): array
    {
        $product = $this->get_available_product($this->get_source_id($post_id));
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
     * Phần prompt cho AI biết phải vẽ máy nào, kèm ảnh thật của sản phẩm nếu có.
     * Ảnh thật phải đứng trước mọi ảnh khác trong prompt. Trả về mảng rỗng nếu không phải bài sản phẩm.
     */
    private function product_image_prompts(int $post_id): array
    {
        if (!$this->is_product_article($post_id)) {
            return [];
        }

        $source = $this->get_available_source($this->get_source_id($post_id));
        $keywords = array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true)));
        $title = wp_strip_all_tags((string) get_post_field('post_title', $post_id, 'raw'));
        $name = $source ? $this->source_title($source) : $this->convertString($title ?: (string) ($keywords[0] ?? ''));
        $category = $source ? $this->get_source_category_names($source) : (string) get_post_meta($post_id, 'pg_crawl_category', true);

        $photos = [];
        foreach (array_slice($this->get_product_photo_ids($post_id), 0, 3) as $id) {
            $photo = $this->read_product_photo($id);
            if ($photo) {
                $photos[] = ['type' => 'image', 'mime_type' => $photo['mimeType'], 'data' => $photo['data']];
            }
        }

        $rules = $photos
            ? sprintf('- %d ảnh đính kèm đầu tiên là ẢNH SẢN PHẨM GỐC, chụp cùng một máy. Vẽ lại đúng máy này: giữ nguyên kiểu dáng, tỷ lệ, màu sắc, logo và vị trí các chi tiết.', count($photos)) . "\n"
                . '- Chỉ lấy hình dáng máy từ ảnh gốc. Không chép nền, chữ, khung hoặc nhãn quảng cáo, không ghép nhiều ảnh lại.'
            : "- Vẽ đúng kiểu dáng thật của model này: loại máy, bản lề hoặc chân chống, kiểu bàn phím, tỷ lệ màn hình, màu vỏ.\n"
                . "- Không thay bằng laptop thông thường hoặc máy của hãng khác.\n"
                . '- Không vẽ logo hoặc tên hãng.';

        return [[
            'type' => 'text',
            'text' => "## Sản phẩm trong ảnh:\nTên máy: {$name}\n"
                . ($category !== '' ? "Danh mục: {$category}\n" : '')
                . $rules . "\n"
                . "- Áp dụng cả khi chủ đề không nhắc tên máy, và ưu tiên hơn các quy định chung về loại máy.\n"
                . '- Tên máy và danh mục chỉ để vẽ đúng máy, không phải chữ cần in lên ảnh.',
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

    /** Cảnh báo khi bài sản phẩm thiếu thông số hoặc ảnh thật; chuỗi rỗng nếu đã đủ. */
    private function product_data_warning(int $post_id): string
    {
        if (!$this->is_product_article($post_id)) {
            return '';
        }

        $missing = [];
        $product = $this->get_available_product($this->get_source_id($post_id));
        if (trim((string) get_post_meta($post_id, 'pg_input_outline', true)) === '' && (!$product || !$this->get_product_specs($product))) {
            $missing[] = __('Chưa có thông số nên nội dung sẽ chung chung: hãy ghi CPU, RAM, ổ cứng, màn hình, trọng lượng vào ô Outline.', 'spg');
        }
        $images = array_values(array_filter((array) get_post_meta($post_id, 'pg_input_images', true)));
        if (
            $images
            && $this->is_auto_mode($images)
            && get_post_meta((int) get_post_meta($post_id, 'pg_partner', true), 'pg_article_image_allow', true)
            && !$this->get_product_photo_ids($post_id)
        ) {
            $missing[] = __('Chưa có ảnh thật nên ảnh AI sẽ không giống hẳn máy: hãy thay auto ở ô Hình ảnh bằng link ảnh chụp máy.', 'spg');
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
