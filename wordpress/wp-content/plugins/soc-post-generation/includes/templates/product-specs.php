<?php

/**
 * @var WP_Post  $post
 * @var string   $text
 * @var string   $error Lý do bước tự động không lập được bảng.
 * @var string   $note  Kết quả lần ghi vào sản phẩm gần nhất.
 * @var string[] $new   Thuộc tính website chưa có.
 */
wp_nonce_field('pg_product_specs_' . $post->ID, 'pg_product_specs_nonce');
?>
<?php if ($error !== '') : ?>
    <div class="notice notice-warning inline"><p><?php echo esc_html($error); ?></p></div>
<?php endif; ?>
<input type="hidden" name="pg_product_specs_hash" value="<?php echo esc_attr(md5($text)); ?>">
<label class="screen-reader-text" for="pg-product-specs"><?php esc_html_e('Bảng thông số kỹ thuật', 'spg'); ?></label>
<textarea id="pg-product-specs" name="pg_product_specs_text" rows="<?php echo esc_attr((string) min(24, max(8, substr_count($text, "\n") + 2))); ?>" class="large-text" placeholder="<?php echo esc_attr("[Bộ xử lý]\nCPU: Intel Core i5-8250U\n\n[Bộ nhớ]\nRAM: 8 GB"); ?>"><?php echo esc_textarea($text); ?></textarea>
<p class="description"><?php esc_html_e('Tên nhóm đặt trong [ ]. Mỗi dòng sau đó là "Thuộc tính: giá trị"; nhiều giá trị cách nhau bằng dấu |. Sửa xong hãy bấm Cập nhật, rồi "Đăng lên website" để ghi vào sản phẩm.', 'spg'); ?></p>
<?php if ($new) : ?>
    <p><strong><?php esc_html_e('Website chưa có, sẽ tạo mới khi đăng:', 'spg'); ?></strong> <?php echo esc_html(implode(', ', $new)); ?></p>
<?php endif; ?>
<?php if ($note !== '') : ?>
    <p><strong><?php esc_html_e('Lần đăng gần nhất:', 'spg'); ?></strong> <?php echo esc_html($note); ?></p>
<?php endif; ?>
