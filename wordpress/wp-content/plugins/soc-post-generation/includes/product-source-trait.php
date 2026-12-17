<?php

/** Đọc dữ liệu sản phẩm WooCommerce làm dữ liệu cho AI khi viết nội dung cho sản phẩm có sẵn. */
trait SOCPostGenerationProductSourceTrait
{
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
                $note = count($values) > 1 && $is_option($name) ? ' (khách chọn một trong các phiên bản này)' : '';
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

    /** Ô tìm sản phẩm của WooCommerce trên trang "Tạo bài hàng loạt". */
    public function enqueue_product_search(): void
    {
        if (($_GET['page'] ?? '') === 'pg-create-articles' && class_exists('WooCommerce')) {
            wp_enqueue_script('wc-enhanced-select');
            wp_enqueue_style('woocommerce_admin_styles');
        }
    }
}
