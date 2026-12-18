<?php

/**
 * @var WP_Post               $post
 * @var array<string, string> $providers
 * @var array<string, string> $ratios
 * @var string                $ratio
 * @var string[]              $types
 * @var array<string, string> $looks
 * @var string                $look
 * @var bool                  $has_watermark
 * @var array<string, array{label: string, prompt: string}> $samples
 */
// Các ô không có thuộc tính name để không bị gửi kèm khi lưu cấu hình.
?>
<div id="pg-image-test" data-partner-id="<?php echo esc_attr((string) $post->ID); ?>">
    <p class="description"><?php esc_html_e('Dùng key và prompt đã lưu trong cấu hình. Nếu vừa sửa, hãy lưu trước khi test. Ảnh không được lưu vào Media.', 'spg'); ?></p>
    <div class="pg-test-quick" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:12px;margin:12px 0;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;">
        <strong><?php esc_html_e('Test nhanh ảnh sản phẩm có chữ:', 'spg'); ?></strong>
        <select id="pg-test-sample" aria-label="<?php esc_attr_e('Prompt mẫu', 'spg'); ?>">
            <option value="next"><?php esc_html_e('Lần lượt từng ngành', 'spg'); ?></option>
            <option value="product"><?php esc_html_e('Theo sản phẩm đã nhập bên dưới', 'spg'); ?></option>
            <?php foreach ($samples as $key => $sample) : ?>
                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($sample['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <label><?php esc_html_e('Số ảnh', 'spg'); ?> <input type="number" id="pg-test-count" value="6" min="1" max="12" step="1" style="width:64px;"></label>
        <button type="button" class="button button-secondary" id="pg-test-quick"><?php esc_html_e('Test nhanh', 'spg'); ?></button>
        <span class="description" style="flex-basis:100%;"><?php esc_html_e('Tự điền prompt mẫu, chọn kiểu "Ảnh sản phẩm, plugin in chữ lên ảnh", bật prompt hệ thống rồi tạo số ảnh đã chọn, chạy 3 ảnh cùng lúc. Các ảnh luôn khác mẫu chữ và bố cục.', 'spg'); ?></span>
    </div>
    <script type="application/json" id="pg-test-samples"><?php echo wp_json_encode(array_map(static fn(array $sample): string => $sample['prompt'], $samples), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?></script>
    <table class="form-table" role="presentation">
        <tr>
            <th><label for="pg-test-prompt"><?php esc_html_e('Prompt', 'spg'); ?></label></th>
            <td><textarea id="pg-test-prompt" rows="6" class="large-text" placeholder="<?php echo esc_attr("## Chủ đề:\n...\n\n## Nội dung:\n..."); ?>"></textarea></td>
        </tr>
        <tr>
            <th><label for="pg-test-provider"><?php esc_html_e('AI', 'spg'); ?></label></th>
            <td>
                <select id="pg-test-provider">
                    <?php foreach ($providers as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <tr>
            <th><label for="pg-test-ratio"><?php esc_html_e('Tỷ lệ', 'spg'); ?></label></th>
            <td>
                <select id="pg-test-ratio">
                    <?php foreach ($ratios as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($ratio ?: '16:9', $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <tr>
            <th><label for="pg-test-look"><?php esc_html_e('Kiểu ảnh', 'spg'); ?></label></th>
            <td>
                <select id="pg-test-look">
                    <?php foreach ($looks as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($look, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e('Khi plugin in chữ, AI chọn tiêu đề và tối đa 3 ý từ nội dung trong ô Prompt.', 'spg'); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="pg-test-product-ref"><?php esc_html_e('Sản phẩm trên site', 'spg'); ?></label></th>
            <td>
                <input type="text" id="pg-test-product-ref" class="regular-text" placeholder="<?php esc_attr_e('ID hoặc SKU sản phẩm', 'spg'); ?>">
                <p class="description"><?php esc_html_e('Không bắt buộc. Có nhập thì dùng tên, danh mục, thông số, mô tả ngoại hình và ảnh thật của sản phẩm như khi viết bài thật (bỏ qua ô Ảnh sản phẩm).', 'spg'); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="pg-test-product"><?php esc_html_e('Ảnh sản phẩm', 'spg'); ?></label></th>
            <td>
                <input type="file" id="pg-test-product" accept="image/jpeg,image/png,image/webp">
                <p class="description"><?php esc_html_e('Không bắt buộc. Có ảnh thì AI vẽ lại dựa trên sản phẩm này.', 'spg'); ?></p>
            </td>
        </tr>
        <tr>
            <th><?php esc_html_e('Ghép thêm', 'spg'); ?></th>
            <td>
                <label><input type="checkbox" id="pg-test-system" checked> <?php esc_html_e('Prompt hệ thống và yêu cầu tạo ảnh của cấu hình', 'spg'); ?></label><br>
                <label><input type="checkbox" id="pg-test-watermark" <?php checked($has_watermark); ?> <?php disabled(!$has_watermark); ?>> <?php esc_html_e('Watermark', 'spg'); ?></label>
                <?php if (!$has_watermark) : ?>
                    <span class="description"><?php esc_html_e('(cấu hình chưa có đủ ảnh watermark và ảnh mẫu gắn watermark)', 'spg'); ?></span>
                <?php endif; ?>
            </td>
        </tr>
        <tr id="pg-test-style-row">
            <th><label for="pg-test-type"><?php esc_html_e('Loại ảnh và phong cách', 'spg'); ?></label></th>
            <td>
                <select id="pg-test-type">
                    <?php foreach ($types as $type) : ?>
                        <option value="<?php echo esc_attr($type); ?>"><?php echo esc_html($type); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" id="pg-test-style" class="regular-text" placeholder="Clean editorial infographic" aria-label="<?php esc_attr_e('Phong cách', 'spg'); ?>">
                <p class="description"><?php esc_html_e('Khi viết bài thật, AI tự chọn hai mục này theo nội dung. Chỉ dùng khi ghép prompt hệ thống và không có ảnh sản phẩm.', 'spg'); ?></p>
            </td>
        </tr>
    </table>
    <p>
        <button type="button" class="button button-primary" id="pg-test-run"><?php esc_html_e('Tạo ảnh thử', 'spg'); ?></button>
        <span id="pg-test-status" role="status" style="margin-left:8px;"></span>
    </p>
    <div id="pg-test-results" style="display:flex;flex-wrap:wrap;gap:16px;"></div>
</div>
