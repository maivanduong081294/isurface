<?php

/**
 * @var WP_Post               $post
 * @var int                   $partner_id
 * @var array<string, string> $destinations
 * @var string                $keywords
 * @var string                $category
 * @var string                $outline
 * @var string                $images
 * @var string                $warning
 * @var bool                  $is_rewrite   Bài đã có nội dung, khung này dùng để viết lại.
 * @var array<string, string> $rewrite_parts Các phần viết lại được.
 * @var string[]              $checked_parts
 */
wp_nonce_field('pg_article_input_' . $post->ID, 'pg_article_input_nonce');
?>
<?php if ($is_rewrite) : ?>
    <?php if ($this->source_needs_review($post->ID) && !get_post_meta($post->ID, 'pg_handle_push_cms_auto', true)) : ?>
        <div class="notice notice-info inline"><p><?php esc_html_e('Nội dung mới chưa được đưa lên bài đang hiển thị. Kiểm tra xong, hãy bấm "Đăng lên website". Nút này ghi toàn bộ bài nháp, nên sẽ thay cả phần bạn đã sửa trực tiếp trên bài đang hiển thị.', 'spg'); ?></p></div>
    <?php endif; ?>
    <p><?php esc_html_e('Bài đã viết xong. Muốn viết lại thì sửa các ô dưới đây nếu cần, chọn phần cần viết ở cuối khung rồi bấm nút. Nút Cập nhật của WordPress không lưu các ô này.', 'spg'); ?></p>
<?php endif; ?>
<?php if ($warning !== '') : ?>
    <div class="notice notice-warning inline"><p><?php echo esc_html($warning); ?></p></div>
<?php endif; ?>
<table class="form-table" role="presentation">
    <tr>
        <th><label for="pg-item-destination"><?php esc_html_e('Cấu hình và nơi đăng', 'spg'); ?></label></th>
        <td>
            <?php if ($partner_id) : ?>
                <?php echo esc_html(get_the_title($partner_id)); ?>
            <?php elseif ($destinations) : ?>
                <select id="pg-item-destination" name="pg_item_destination">
                    <?php foreach ($destinations as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e('Không đổi được cấu hình sau khi lưu.', 'spg'); ?></p>
            <?php else : ?>
                <?php esc_html_e('Chưa có cấu hình viết bài nào. Hãy tạo cấu hình trước.', 'spg'); ?>
            <?php endif; ?>
        </td>
    </tr>
    <tr>
        <th><label for="pg-item-keywords"><?php esc_html_e('Từ khoá', 'spg'); ?></label></th>
        <td>
            <textarea id="pg-item-keywords" name="pg_item_keywords" rows="4" class="large-text"><?php echo esc_textarea($keywords); ?></textarea>
            <p class="description"><?php esc_html_e('Mỗi dòng một từ khoá. Dòng đầu là từ khoá chính, cũng là tiêu đề tạm nếu bạn để trống tiêu đề.', 'spg'); ?></p>
        </td>
    </tr>
    <tr>
        <th><label for="pg-item-category"><?php esc_html_e('Danh mục', 'spg'); ?></label></th>
        <td>
            <input type="text" id="pg-item-category" name="pg_item_category" class="large-text" value="<?php echo esc_attr($category); ?>">
            <p class="description"><?php esc_html_e('Không bắt buộc. Nhập tên, cách nhau bằng dấu phẩy.', 'spg'); ?></p>
        </td>
    </tr>
    <tr>
        <th><label for="pg-item-outline"><?php esc_html_e('Outline', 'spg'); ?></label></th>
        <td>
            <textarea id="pg-item-outline" name="pg_item_outline" rows="5" class="large-text"><?php echo esc_textarea($outline); ?></textarea>
            <p class="description"><?php esc_html_e('Không bắt buộc. Để trống thì AI tự lên outline. Bài sản phẩm tạo từ từ khoá nên ghi thông số của máy vào đây, vì AI không tự thêm thông số.', 'spg'); ?></p>
        </td>
    </tr>
    <tr>
        <th><label for="pg-item-images"><?php esc_html_e('Hình ảnh', 'spg'); ?></label></th>
        <td>
            <textarea id="pg-item-images" name="pg_item_images" rows="2" class="large-text"><?php echo esc_textarea($images); ?></textarea>
            <p class="description"><?php esc_html_e('Nhập auto để AI tự tạo ảnh, hoặc mỗi dòng một link ảnh sản phẩm. Với sản phẩm có sẵn, auto vẽ theo ảnh đại diện và thư viện ảnh của sản phẩm. Để trống thì bài không có ảnh. Cấu hình phải bật "Cho phép tạo Hình ảnh".', 'spg'); ?></p>
        </td>
    </tr>
    <?php if ($is_rewrite) : ?>
    <tr>
        <th><?php esc_html_e('Phần cần viết lại', 'spg'); ?></th>
        <td>
            <fieldset>
                <legend class="screen-reader-text"><?php esc_html_e('Phần cần viết lại', 'spg'); ?></legend>
                <?php foreach ($rewrite_parts as $part => $label) : ?>
                    <label><input type="checkbox" name="pg_rewrite_parts[]" value="<?php echo esc_attr($part); ?>" <?php checked(in_array($part, $checked_parts, true)); ?>> <?php echo esc_html($label); ?></label><br>
                <?php endforeach; ?>
            </fieldset>
            <p class="description"><?php esc_html_e('Phần không chọn được giữ nguyên. Chọn Hình ảnh thì mọi ảnh trong bài bị gỡ ra và thay bằng ảnh mới. Chỉ chọn Nội dung thì ảnh cũ được đặt lại vào bài mới. File ảnh cũ vẫn còn trong Thư viện.', 'spg'); ?></p>
        </td>
    </tr>
    <?php endif; ?>
</table>
<p>
    <?php if ($is_rewrite) : ?>
        <button type="submit" class="button button-large" name="pg_start_article" value="rewrite" <?php disabled(!$partner_id && !$destinations); ?> onclick="return confirm('<?php echo esc_js($this->rewrite_confirm_message($post->ID)); ?>');">
            <?php esc_html_e('Lưu và viết lại phần đã chọn', 'spg'); ?>
        </button>
    <?php else : ?>
        <button type="submit" class="button button-primary button-large" name="pg_start_article" value="1" <?php disabled(!$partner_id && !$destinations); ?>>
            <?php esc_html_e('Lưu và viết bài tự động', 'spg'); ?>
        </button>
    <?php endif; ?>
</p>
