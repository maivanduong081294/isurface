<?php

/**
 * @var WP_Post               $post
 * @var int                   $partner_id
 * @var array<string, string> $destinations
 * @var string                $keywords
 * @var string                $category
 * @var string                $outline
 * @var string                $images
 */
wp_nonce_field('pg_article_input_' . $post->ID, 'pg_article_input_nonce');
?>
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
            <p class="description"><?php esc_html_e('Không bắt buộc. Để trống thì AI tự lên outline.', 'spg'); ?></p>
        </td>
    </tr>
    <tr>
        <th><label for="pg-item-images"><?php esc_html_e('Hình ảnh', 'spg'); ?></label></th>
        <td>
            <textarea id="pg-item-images" name="pg_item_images" rows="2" class="large-text"><?php echo esc_textarea($images); ?></textarea>
            <p class="description"><?php esc_html_e('Nhập auto để AI tự tạo ảnh, hoặc mỗi dòng một link ảnh sản phẩm. Để trống thì bài không có ảnh. Cấu hình phải bật "Cho phép tạo Hình ảnh".', 'spg'); ?></p>
        </td>
    </tr>
</table>
<p>
    <button type="submit" class="button button-primary button-large" name="pg_start_article" value="1" <?php disabled(!$partner_id && !$destinations); ?>>
        <?php esc_html_e('Lưu và viết bài tự động', 'spg'); ?>
    </button>
</p>
