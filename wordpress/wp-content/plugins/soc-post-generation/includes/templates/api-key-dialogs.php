<?php

/**
 * Hộp thoại Import và Export trên danh sách API. Script đặt hai nút mở cạnh tiêu đề trang.
 *
 * @var array<string, string> $providers
 * @var array<string, int>    $counts    Số key đang bật của từng loại.
 * @var string                $provider
 */
$provider_choices = '';
foreach ($providers as $value => $label) {
    $provider_choices .= sprintf(
        '<label class="pg-bulk-chip pg-key-choice"><input type="radio" name="provider" value="%s" required%s><span><strong>%s</strong><span>%s</span></span></label>',
        esc_attr($value),
        checked($provider, $value, false),
        esc_html($label),
        esc_html(sprintf(__('%d key đang bật', 'spg'), $counts[$value]))
    );
}
?>
<dialog id="pg-key-import" class="pg-bulk pg-key-dialog" aria-labelledby="pg-key-import-title" data-button="<?php esc_attr_e('Import', 'spg'); ?>">
    <form method="post" enctype="multipart/form-data" autocomplete="off" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
        data-found="<?php esc_attr_e('Tìm thấy %d key', 'spg'); ?>" data-none="<?php esc_attr_e('Không tìm thấy key nào', 'spg'); ?>">
        <input type="hidden" name="action" value="pg_import_api_keys">
        <?php wp_nonce_field('pg_import_api_keys', '_wpnonce', false); ?>
        <header class="pg-key-head">
            <h2 id="pg-key-import-title"><?php esc_html_e('Import API key', 'spg'); ?></h2>
            <p><?php esc_html_e('Thêm tối đa 200 key mỗi lần.', 'spg'); ?></p>
            <button type="button" class="pg-key-x" data-close aria-label="<?php esc_attr_e('Đóng', 'spg'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
        </header>
        <div class="pg-key-body">
            <fieldset>
                <legend class="pg-bulk-label"><?php esc_html_e('Loại API', 'spg'); ?></legend>
                <div class="pg-key-choices"><?php echo $provider_choices; ?></div>
            </fieldset>
            <div class="pg-key-sources">
                <div>
                    <span class="pg-bulk-label"><?php esc_html_e('Từ file', 'spg'); ?></span>
                    <label class="pg-bulk-drop" for="pg-key-file">
                        <input type="file" id="pg-key-file" name="csv" accept=".csv,.txt" aria-describedby="pg-key-status">
                        <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                        <strong><?php esc_html_e('Kéo file CSV vào đây hoặc bấm để chọn', 'spg'); ?></strong>
                        <span class="description"><?php esc_html_e('Mỗi key một cột hoặc một dòng', 'spg'); ?></span>
                    </label>
                    <div class="pg-bulk-file" hidden>
                        <span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span>
                        <span><strong class="pg-bulk-file-name"></strong><span id="pg-key-status" role="status"></span></span>
                        <button type="button" class="button pg-bulk-file-remove"><?php esc_html_e('Bỏ file', 'spg'); ?></button>
                    </div>
                </div>
                <div>
                    <label class="pg-bulk-label" for="pg-key-text"><?php esc_html_e('Hoặc dán danh sách', 'spg'); ?></label>
                    <textarea id="pg-key-text" name="keys" spellcheck="false" autocomplete="off" aria-describedby="pg-key-text-status" placeholder="<?php esc_attr_e('Cách nhau bằng dấu phẩy hoặc xuống dòng', 'spg'); ?>"></textarea>
                    <span id="pg-key-text-status" class="description" role="status"></span>
                </div>
            </div>
        </div>
        <footer class="pg-key-foot">
            <span class="pg-key-note"><?php esc_html_e('Key trùng, sai định dạng hoặc ô trống sẽ được bỏ qua.', 'spg'); ?></span>
            <button type="button" class="button" data-close><?php esc_html_e('Hủy', 'spg'); ?></button>
            <button type="submit" class="button button-primary"><span class="dashicons dashicons-upload" aria-hidden="true"></span><?php esc_html_e('Import', 'spg'); ?></button>
        </footer>
    </form>
</dialog>

<dialog id="pg-key-export" class="pg-bulk pg-key-dialog" aria-labelledby="pg-key-export-title" data-button="<?php esc_attr_e('Export', 'spg'); ?>">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="pg_export_api_keys">
        <?php wp_nonce_field('pg_export_api_keys', '_wpnonce', false); ?>
        <header class="pg-key-head">
            <h2 id="pg-key-export-title"><?php esc_html_e('Export API key', 'spg'); ?></h2>
            <p><?php esc_html_e('Tải key về file CSV để nhập vào trang khác.', 'spg'); ?></p>
            <button type="button" class="pg-key-x" data-close aria-label="<?php esc_attr_e('Đóng', 'spg'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
        </header>
        <div class="pg-key-body">
            <fieldset>
                <legend class="pg-bulk-label"><?php esc_html_e('Loại API', 'spg'); ?></legend>
                <div class="pg-key-choices"><?php echo $provider_choices; ?></div>
            </fieldset>
            <label><input type="checkbox" name="include_private" value="1"> <?php esc_html_e('Lấy cả key đang tắt (Riêng tư, Bản nháp)', 'spg'); ?></label>
            <p class="pg-bulk-warning"><?php esc_html_e('File CSV chứa key đầy đủ. Ai có file này đều dùng được key của bạn.', 'spg'); ?></p>
        </div>
        <footer class="pg-key-foot">
            <span class="pg-key-note"></span>
            <button type="button" class="button" data-close><?php esc_html_e('Hủy', 'spg'); ?></button>
            <button type="submit" class="button button-primary"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e('Tải file CSV', 'spg'); ?></button>
        </footer>
    </form>
</dialog>
