<?php

/**
 * Hộp thoại "Cài model" trên danh sách API: trái là nhóm việc, phải là chuỗi model theo thứ tự gọi.
 *
 * @var array<string, array{label: string, job: string, help: string}> $groups
 */
$defaults = SOCGemini::defaultAiModels();
$first = array_key_first($groups);
?>
<dialog id="pg-ai-models" class="pg-bulk pg-key-dialog pg-model-dialog" aria-labelledby="pg-ai-models-title" data-button="<?php esc_attr_e('Cài model', 'spg'); ?>">
    <form method="post" autocomplete="off" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
        data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-loading="<?php esc_attr_e('Đang kiểm tra…', 'spg'); ?>"
        data-done="<?php esc_attr_e('Đã kiểm tra. Bấm vào ô tên để chọn model đang có.', 'spg'); ?>"
        data-failed="<?php esc_attr_e('Không lấy được danh sách của %s. Kiểm tra key rồi thử lại.', 'spg'); ?>"
        data-ok="<?php esc_attr_e('Đang có', 'spg'); ?>" data-missing="<?php esc_attr_e('Không thấy', 'spg'); ?>" data-empty="<?php esc_attr_e('Dùng mặc định', 'spg'); ?>">
        <input type="hidden" name="action" value="pg_save_ai_models">
        <?php wp_nonce_field('pg_save_ai_models', '_wpnonce', false); ?>
        <header class="pg-key-head">
            <h2 id="pg-ai-models-title"><?php esc_html_e('Cài model', 'spg'); ?></h2>
            <p><?php esc_html_e('Áp dụng cho mọi cấu hình bài viết.', 'spg'); ?></p>
            <button type="button" class="pg-key-x" data-close aria-label="<?php esc_attr_e('Đóng', 'spg'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
        </header>
        <div class="pg-model-layout">
            <div class="pg-model-rail" role="tablist" aria-label="<?php esc_attr_e('Nhóm model', 'spg'); ?>">
                <?php foreach ($groups as $group => $info) : ?>
                    <button type="button" role="tab" id="pg-model-tab-<?php echo esc_attr($group); ?>" aria-controls="pg-model-<?php echo esc_attr($group); ?>" aria-selected="<?php echo $group === $first ? 'true' : 'false'; ?>" <?php echo $group === $first ? '' : 'tabindex="-1"'; ?>>
                        <strong><?php echo esc_html($info['label']); ?></strong>
                        <span data-current><?php echo esc_html(SOCGemini::aiModels($group)[0]); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php foreach ($groups as $group => $info) : ?>
                <section id="pg-model-<?php echo esc_attr($group); ?>" class="pg-model-panel" role="tabpanel" aria-labelledby="pg-model-tab-<?php echo esc_attr($group); ?>" data-group="<?php echo esc_attr($group); ?>" data-default="<?php echo esc_attr((string) wp_json_encode($defaults[$group])); ?>" <?php echo $group === $first ? '' : 'hidden'; ?>>
                    <h3><?php echo esc_html($info['job']); ?></h3>
                    <p><?php echo esc_html($info['help']); ?></p>
                    <ol class="pg-model-list">
                        <?php foreach (SOCGemini::aiModels($group) as $name) : ?>
                            <li><input type="text" name="models[<?php echo esc_attr($group); ?>][]" value="<?php echo esc_attr($name); ?>"></li>
                        <?php endforeach; ?>
                    </ol>
                    <datalist id="pg-model-options-<?php echo esc_attr($group); ?>"></datalist>
                    <div class="pg-model-tools">
                        <button type="button" class="button" data-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('Thêm model', 'spg'); ?></button>
                        <button type="button" class="pg-model-reset" data-reset><span class="dashicons dashicons-undo" aria-hidden="true"></span><?php esc_html_e('Về mặc định', 'spg'); ?></button>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
        <template id="pg-model-row">
            <li>
                <input type="text" maxlength="90" spellcheck="false" placeholder="<?php esc_attr_e('Tên model', 'spg'); ?>" aria-label="<?php esc_attr_e('Tên model', 'spg'); ?>">
                <span class="pg-model-state"></span>
                <span class="pg-model-moves">
                    <button type="button" data-move="-1" aria-label="<?php esc_attr_e('Đưa lên', 'spg'); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
                    <button type="button" data-move="1" aria-label="<?php esc_attr_e('Đưa xuống', 'spg'); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
                    <button type="button" data-remove aria-label="<?php esc_attr_e('Xóa', 'spg'); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                </span>
            </li>
        </template>
        <footer class="pg-key-foot">
            <button type="button" class="button" data-check><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e('Kiểm tra model đang có', 'spg'); ?></button>
            <span class="pg-key-note" role="status" data-status></span>
            <button type="button" class="button" data-close><?php esc_html_e('Hủy', 'spg'); ?></button>
            <button type="submit" class="button button-primary"><?php esc_html_e('Lưu', 'spg'); ?></button>
        </footer>
    </form>
</dialog>
