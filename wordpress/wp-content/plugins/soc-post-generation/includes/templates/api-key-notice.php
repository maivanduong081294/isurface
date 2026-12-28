<?php

/**
 * Kết quả nhập key, hiện trên danh sách API.
 *
 * @var array                 $notice
 * @var array<string, string> $providers
 */
if (!empty($notice['error'])) {
    printf('<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html($notice['error']));

    return;
}
?>
<div class="notice is-dismissible notice-<?php echo $notice['created'] ? 'success' : 'warning'; ?>">
    <p><strong><?php echo esc_html(sprintf(__('Đã thêm %1$d key %2$s.', 'spg'), $notice['created'], $providers[$notice['provider']] ?? '')); ?></strong></p>
    <?php if ($notice['duplicates']) : ?>
        <p>
            <?php echo esc_html(sprintf(__('%d key đã có sẵn nên bỏ qua, ở mục:', 'spg'), count($notice['duplicates']))); ?>
            <?php foreach (array_slice($notice['duplicates'], 0, 20) as $id) : ?>
                <a href="<?php echo esc_url((string) get_edit_post_link($id, 'raw')); ?>">#<?php echo (int) $id; ?></a>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <?php foreach ([
        'repeated' => __('%d key lặp lại trong danh sách, chỉ lấy một lần.', 'spg'),
        'wrong_type' => __('%d key không thuộc loại đã chọn nên không thêm.', 'spg'),
        'ignored' => __('%d ô không giống API key (tiêu đề, ghi chú) nên bỏ qua.', 'spg'),
        'failed' => __('%d key không lưu được, hãy nhập lại.', 'spg'),
    ] as $field => $text) : ?>
        <?php if (!empty($notice[$field])) : ?>
            <p><?php echo esc_html(sprintf($text, $notice[$field])); ?></p>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
