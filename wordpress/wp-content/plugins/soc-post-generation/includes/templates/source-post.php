<?php

/**
 * @var WP_Post $source
 * @var string[]|null $specs Thông số sản phẩm, null nếu không phải sản phẩm.
 * @var bool       $is_filled
 * @var bool       $needs_review
 * @var string     $restore_url
 */
?>
<p>
    <strong><a href="<?php echo esc_url((string) get_edit_post_link($source->ID)); ?>"><?php echo esc_html($this->source_title($source) ?: '#' . $source->ID); ?></a></strong>
</p>
<?php if ($specs) : ?>
    <details>
        <summary><?php echo esc_html(sprintf(__('%d thông số gửi cho AI', 'spg'), count($specs))); ?></summary>
        <ul class="ul-disc">
            <?php foreach ($specs as $spec) : ?>
                <li><?php echo esc_html($spec); ?></li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php elseif ($specs !== null) : ?>
    <p><?php esc_html_e('Sản phẩm chưa có thông số nên AI chỉ dựa vào tên, danh mục và mô tả hiện có, không tự đưa số liệu. Muốn bài có số liệu cụ thể thì nhập thuộc tính cho sản phẩm, hoặc ghi thông số vào ô Outline.', 'spg'); ?></p>
<?php endif; ?>
<?php if ($is_filled) : ?>
    <p><?php esc_html_e('Nội dung mới đã được ghi vào bài có sẵn. Xoá bài này sẽ xoá luôn bản nội dung cũ dùng để khôi phục.', 'spg'); ?></p>
    <p>
        <a class="button" href="<?php echo esc_url($restore_url); ?>" onclick="return confirm('<?php echo esc_js(__('Thay nội dung, mô tả ngắn và meta hiện tại bằng nội dung cũ?', 'spg')); ?>');"><?php esc_html_e('Khôi phục nội dung cũ', 'spg'); ?></a>
    </p>
<?php elseif ($needs_review) : ?>
    <p><?php esc_html_e('Bài có sẵn đang hiển thị nên nội dung không tự ghi đè. Khi bài viết xong, hãy kiểm tra rồi bấm "Đăng lên website".', 'spg'); ?></p>
<?php endif; ?>
