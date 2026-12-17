<?php

/**
 * @var WP_Post[]   $configs
 * @var int         $partner_id
 * @var array|false $notice
 * @var array       $old
 * @var int[]       $product_ids
 * @var int[]       $source_ids
 */
$targets = $partner_id ? $this->get_site_targets($partner_id) : [];
$labels = $this->get_available_target_post_types();
$selected_types = $old['post_types'] ?? [array_key_first($targets)];
$is_site = $partner_id && $this->get_publish_target($partner_id) === 'site';
$can_write_products = $partner_id && $this->can_rewrite_type($partner_id, 'product');
$sources = array_filter(array_map(fn($id) => $this->get_available_source((int) $id), $source_ids));
$products = $can_write_products ? array_filter(array_map(fn($id) => $this->get_available_product((int) $id), $product_ids)) : [];
$selected = array_filter(['products' => implode(',', $product_ids), 'sources' => implode(',', $source_ids)]);
$rewrite_types = array_diff(array_keys($targets), ['product']);
$image_allowed = $partner_id && get_post_meta($partner_id, 'pg_article_image_allow', true);
$can_create = $targets || !$is_site;
$list_url = admin_url('edit.php?post_type=post_generation_item&pg_partner=' . $partner_id);

// Mỗi thẻ là một nguồn bài; các nguồn cộng dồn khi gửi.
$tabs = ['keywords' => ['edit', __('Từ khoá', 'spg')], 'csv' => ['media-spreadsheet', __('File CSV', 'spg')]];
if ($can_write_products || $product_ids) {
    $tabs['products'] = ['cart', __('Sản phẩm có sẵn', 'spg')];
}
if ($sources || ($is_site && $rewrite_types)) {
    $tabs['sources'] = ['update', __('Viết lại bài', 'spg')];
}
// Mở sẵn thẻ đang có dữ liệu. Cấu hình chỉ viết sản phẩm thì mở thẻ sản phẩm vì chỉ có từ khoá là AI thiếu thông số.
$active_tab = match (true) {
    (bool) $product_ids => 'products',
    (bool) $sources => 'sources',
    trim($old['keywords'] ?? '') !== '' => 'keywords',
    $can_write_products && !$rewrite_types => 'products',
    default => 'keywords',
};
$panel = static function (string $id) use ($active_tab): void {
    printf(
        '<div class="pg-bulk-panel" role="tabpanel" id="pg-bulk-panel-%1$s" aria-labelledby="pg-bulk-tab-%1$s"%2$s>',
        esc_attr($id),
        $id === $active_tab ? '' : ' hidden'
    );
};
$switch = static function (string $name, bool $checked, string $title, string $description): void {
    ?>
    <label class="pg-bulk-switch">
        <span class="spg-switch"><input type="checkbox" role="switch" name="<?php echo esc_attr($name); ?>" value="1" <?php checked($checked); ?>><span class="spg-switch-track"></span></span>
        <span><strong><?php echo esc_html($title); ?></strong><span class="description"><?php echo esc_html($description); ?></span></span>
    </label>
    <?php
};
?>
<div class="wrap pg-bulk">
    <hr class="wp-header-end">
    <h1><?php esc_html_e('Tạo bài hàng loạt', 'spg'); ?></h1>
    <?php if ($configs) : ?>
        <a class="page-title-action" href="<?php echo esc_url($list_url); ?>"><?php esc_html_e('Danh sách bài', 'spg'); ?></a>
    <?php endif; ?>
    <p class="pg-bulk-lead"><?php esc_html_e('Đưa vào danh sách từ khoá, file CSV hoặc sản phẩm có sẵn. AI viết từng bài theo cấu hình bạn chọn.', 'spg'); ?></p>

    <?php if (is_array($notice)) : ?>
        <div class="notice inline notice-<?php echo esc_attr($notice['type']); ?>" role="<?php echo $notice['type'] === 'error' ? 'alert' : 'status'; ?>">
            <p>
                <?php echo esc_html($notice['message']); ?>
                <?php if ($notice['type'] === 'success') : ?>
                    <a href="<?php echo esc_url($list_url); ?>"><?php esc_html_e('Mở danh sách bài', 'spg'); ?></a>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if (!$configs) : ?>
        <div class="pg-bulk-card pg-bulk-empty">
            <span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
            <h2><?php esc_html_e('Chưa có cấu hình viết bài nào', 'spg'); ?></h2>
            <p><?php esc_html_e('Cấu hình chứa prompt, key AI và nơi đăng bài. Tạo một cấu hình để bắt đầu.', 'spg'); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url(admin_url('post-new.php?post_type=post_generation')); ?>"><?php esc_html_e('Tạo cấu hình', 'spg'); ?></a></p>
        </div>
    <?php else : ?>
        <form id="pg-bulk-form" class="pg-bulk-layout" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
            data-is-site="<?php echo $is_site ? '1' : '0'; ?>" data-limit="300"
            data-columns="<?php echo esc_attr((string) wp_json_encode($this->article_csv_columns())); ?>"
            data-text="<?php echo esc_attr((string) wp_json_encode([
                'times' => __('%1$d × %2$d loại = %3$d', 'spg'),
                'rows' => __('%d dòng hợp lệ', 'spg'),
                'more' => __('và %d dòng nữa', 'spg'),
                'leave' => __('Đổi cấu hình sẽ bỏ phần bạn vừa nhập. Tiếp tục?', 'spg'),
                'type' => __('Chỉ nhận file .csv tối đa 2 MB.', 'spg'),
                'encoding' => __('File không phải UTF-8 nên tiếng Việt sẽ bị lỗi. Trong Excel hãy chọn Save As → CSV UTF-8.', 'spg'),
                'header' => __('Không tìm thấy cột "Từ khoá" ở dòng đầu tiên của file. Hãy dùng file mẫu.', 'spg'),
                'keyword' => __('Dòng %d thiếu từ khoá.', 'spg'),
                'empty' => __('File không có dòng dữ liệu nào.', 'spg'),
                'auto' => __('AI tự tạo', 'spg'),
                'images' => __('%d ảnh', 'spg'),
            ])); ?>">
            <input type="hidden" name="action" value="pg_create_articles">
            <?php wp_nonce_field('pg_create_articles'); ?>

            <div class="pg-bulk-main">
                <section class="pg-bulk-card" aria-labelledby="pg-bulk-step-1">
                    <h2 id="pg-bulk-step-1"><span class="pg-bulk-step" aria-hidden="true">1</span><?php echo $is_site ? esc_html__('Cấu hình và nơi đăng', 'spg') : esc_html__('Cấu hình', 'spg'); ?></h2>
                    <div class="pg-bulk-fields">
                        <div>
                            <label class="pg-bulk-label" for="pg-create-config"><?php esc_html_e('Viết theo cấu hình', 'spg'); ?></label>
                            <div class="pg-bulk-inline">
                                <select id="pg-create-config" name="config">
                                    <?php foreach ($configs as $config) : ?>
                                        <option value="<?php echo esc_attr((string) $config->ID); ?>" data-url="<?php echo esc_url($this->create_articles_url(['config' => $config->ID] + $selected)); ?>" <?php selected($partner_id, $config->ID); ?>><?php echo esc_html($config->post_title ?: '#' . $config->ID); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <a href="<?php echo esc_url(admin_url('post.php?post=' . $partner_id . '&action=edit')); ?>"><?php esc_html_e('Sửa cấu hình', 'spg'); ?></a>
                            </div>
                        </div>
                        <?php if ($is_site) : ?>
                            <fieldset>
                                <legend class="pg-bulk-label"><?php esc_html_e('Loại nội dung', 'spg'); ?></legend>
                                <?php if ($targets) : ?>
                                    <div class="pg-bulk-chips">
                                        <?php foreach ($targets as $type => $target) : ?>
                                            <label class="pg-bulk-chip"><input type="checkbox" name="post_types[]" value="<?php echo esc_attr($type); ?>" <?php checked(in_array($type, $selected_types, true)); ?>> <?php echo esc_html($labels[$type]); ?></label>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if (count($targets) > 1) : ?>
                                        <p class="description"><?php esc_html_e('Chọn nhiều loại thì mỗi từ khoá được viết thành một bài riêng cho từng loại. Dòng CSV có ghi CPT sẽ dùng CPT của dòng đó.', 'spg'); ?></p>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <p class="pg-bulk-warning"><?php esc_html_e('Cấu hình này chưa khai báo CPT nào. Hãy thêm ở phần "Nơi đăng bài" trong cấu hình.', 'spg'); ?></p>
                                <?php endif; ?>
                            </fieldset>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="pg-bulk-card" aria-labelledby="pg-bulk-step-2">
                    <h2 id="pg-bulk-step-2"><span class="pg-bulk-step" aria-hidden="true">2</span><?php esc_html_e('Nguồn bài viết', 'spg'); ?></h2>
                    <p class="pg-bulk-hint"><?php esc_html_e('Dùng một hoặc nhiều nguồn cùng lúc, số bài được cộng lại.', 'spg'); ?></p>
                    <div class="pg-bulk-tabs" role="tablist" aria-labelledby="pg-bulk-step-2">
                        <?php foreach ($tabs as $id => [$icon, $label]) : ?>
                            <button type="button" role="tab" id="pg-bulk-tab-<?php echo esc_attr($id); ?>" aria-controls="pg-bulk-panel-<?php echo esc_attr($id); ?>" aria-selected="<?php echo $id === $active_tab ? 'true' : 'false'; ?>"<?php echo $id === $active_tab ? '' : ' tabindex="-1"'; ?>>
                                <span class="dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span><?php echo esc_html($label); ?><span class="pg-bulk-count" data-count="<?php echo esc_attr($id); ?>" hidden></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <?php $panel('keywords'); ?>
                        <label class="pg-bulk-label" for="pg-create-keywords"><?php esc_html_e('Danh sách từ khoá, mỗi dòng là một bài', 'spg'); ?></label>
                        <textarea id="pg-create-keywords" name="keywords" rows="9" placeholder="<?php echo esc_attr(__('laptop cho sinh viên', 'spg') . "\n" . __('cách vệ sinh laptop | vệ sinh bàn phím laptop | lau màn hình laptop', 'spg')); ?>"><?php echo esc_textarea($old['keywords'] ?? ''); ?></textarea>
                        <p class="description"><?php esc_html_e('Thêm từ khoá phụ sau dấu |, ví dụ: từ khoá chính | từ khoá phụ 1 | từ khoá phụ 2', 'spg'); ?></p>
                        <?php if ($can_write_products) : ?>
                            <p class="pg-bulk-warning"><strong><?php esc_html_e('Chỉ có từ khoá thì AI không biết thông số và hình dáng của máy.', 'spg'); ?></strong> <?php esc_html_e('Với sản phẩm, hãy dùng thẻ "Sản phẩm có sẵn", hoặc file CSV có cột Outline (thông số) và Hình ảnh (link ảnh thật).', 'spg'); ?></p>
                        <?php endif; ?>
                    </div>

                    <?php $panel('csv'); ?>
                        <label class="pg-bulk-drop" for="pg-create-csv">
                            <input type="file" id="pg-create-csv" name="csv" accept=".csv" aria-describedby="pg-bulk-csv-status">
                            <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                            <strong><?php esc_html_e('Kéo file CSV vào đây hoặc bấm để chọn', 'spg'); ?></strong>
                            <span class="description"><?php esc_html_e('CSV UTF-8, tối đa 2 MB', 'spg'); ?></span>
                        </label>
                        <div class="pg-bulk-file" hidden>
                            <span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span>
                            <span><strong class="pg-bulk-file-name"></strong><span id="pg-bulk-csv-status" role="status"></span></span>
                            <button type="button" class="button pg-bulk-file-remove"><?php esc_html_e('Bỏ file', 'spg'); ?></button>
                        </div>
                        <div class="pg-bulk-preview" hidden>
                            <table>
                                <thead><tr><th><?php esc_html_e('Từ khoá', 'spg'); ?></th><th><?php esc_html_e('Viết cho', 'spg'); ?></th><th><?php esc_html_e('Danh mục', 'spg'); ?></th><th><?php esc_html_e('Hình ảnh', 'spg'); ?></th></tr></thead>
                                <tbody></tbody>
                            </table>
                            <p class="description pg-bulk-preview-more"></p>
                        </div>
                        <p><a class="pg-bulk-sample" download="mau-tao-bai.csv" href="data:text/csv;charset=utf-8,<?php echo rawurlencode($this->article_csv_sample()); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e('Tải file mẫu', 'spg'); ?></a></p>
                        <details class="pg-bulk-more">
                            <summary><?php esc_html_e('Các cột trong file', 'spg'); ?></summary>
                            <dl>
                                <dt><?php esc_html_e('Từ khoá', 'spg'); ?></dt><dd><?php esc_html_e('Bắt buộc, trừ dòng có Sản phẩm hoặc Bài có sẵn.', 'spg'); ?></dd>
                                <dt><?php esc_html_e('Từ khoá phụ, Danh mục, Outline', 'spg'); ?></dt><dd><?php esc_html_e('Không bắt buộc.', 'spg'); ?></dd>
                                <dt><?php esc_html_e('Hình ảnh', 'spg'); ?></dt><dd><?php esc_html_e('Link ảnh, hoặc ghi auto để AI tự tạo.', 'spg'); ?></dd>
                                <dt><?php esc_html_e('CPT', 'spg'); ?></dt><dd><?php esc_html_e('Loại nội dung của riêng dòng đó.', 'spg'); ?></dd>
                                <dt><?php esc_html_e('Sản phẩm', 'spg'); ?></dt><dd><?php esc_html_e('SKU hoặc ID của sản phẩm có sẵn.', 'spg'); ?></dd>
                                <dt><?php esc_html_e('Bài có sẵn', 'spg'); ?></dt><dd><?php esc_html_e('ID hoặc đường dẫn của bài cần viết lại.', 'spg'); ?></dd>
                            </dl>
                            <p class="description"><?php esc_html_e('Ô có nhiều giá trị thì xuống dòng hoặc dùng dấu |. Từ khoá đã có bài sẽ được bỏ qua.', 'spg'); ?></p>
                        </details>
                    </div>

                    <?php if (isset($tabs['products'])) : ?>
                        <?php $panel('products'); ?>
                            <?php if ($can_write_products) : ?>
                                <label class="pg-bulk-label" for="pg-create-products"><?php esc_html_e('Chọn sản phẩm cần viết mô tả', 'spg'); ?></label>
                                <select id="pg-create-products" class="wc-product-search" name="products[]" multiple="multiple" style="width: 100%;" data-action="woocommerce_json_search_products" data-placeholder="<?php esc_attr_e('Gõ tên hoặc SKU để tìm…', 'spg'); ?>">
                                    <?php foreach ($products as $product) : ?>
                                        <option value="<?php echo esc_attr((string) $product->get_id()); ?>" selected="selected"><?php echo esc_html(wp_strip_all_tags($product->get_formatted_name())); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <ul class="pg-bulk-facts">
                                    <li class="is-new"><strong><?php esc_html_e('AI viết mới', 'spg'); ?></strong><?php esc_html_e('Mô tả, mô tả ngắn và meta, dựa trên thông số kỹ thuật của sản phẩm.', 'spg'); ?></li>
                                    <li class="is-kept"><strong><?php esc_html_e('Giữ nguyên', 'spg'); ?></strong><?php esc_html_e('Tên, giá, danh mục và ảnh đang có.', 'spg'); ?></li>
                                </ul>
                                <p class="description"><?php esc_html_e('Từ khoá lấy từ Rank Math của sản phẩm, nếu chưa có thì là tên sản phẩm.', 'spg'); ?></p>
                                <?php if ($targets['product']['post_status'] === 'publish') : ?>
                                    <p class="pg-bulk-warning"><?php esc_html_e('Cấu hình đang chọn "Xuất bản ngay": nội dung viết xong sẽ tự thay nội dung cũ của sản phẩm.', 'spg'); ?></p>
                                <?php else : ?>
                                    <p class="description"><?php esc_html_e('Với sản phẩm đang hiển thị, nội dung viết xong sẽ chờ bạn kiểm tra và bấm "Đăng lên website" trong bài.', 'spg'); ?></p>
                                <?php endif; ?>
                            <?php else : ?>
                                <p class="pg-bulk-warning"><?php esc_html_e('Cấu hình này chưa khai báo CPT sản phẩm (product) trong phần "Nơi đăng bài", nên không viết được cho sản phẩm đã chọn.', 'spg'); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($tabs['sources'])) : ?>
                        <?php $panel('sources'); ?>
                            <?php if ($sources) : ?>
                                <fieldset>
                                    <legend class="pg-bulk-label"><?php esc_html_e('Bài sẽ được viết lại', 'spg'); ?></legend>
                                    <div class="pg-bulk-sources">
                                        <?php foreach ($sources as $source) : ?>
                                            <label>
                                                <input type="checkbox" name="sources[]" value="<?php echo esc_attr((string) $source->ID); ?>" checked>
                                                <span>
                                                    <strong><?php echo esc_html($this->source_title($source) ?: '#' . $source->ID); ?></strong>
                                                    <span class="description"><?php echo esc_html($labels[$source->post_type] . ' · ' . sprintf(__('Từ khoá: %s', 'spg'), implode(', ', $this->get_source_keywords($source)))); ?></span>
                                                    <?php if (!isset($targets[$source->post_type])) : ?>
                                                        <span class="pg-bulk-warning"><?php esc_html_e('Cấu hình này chưa khai báo CPT của bài. Hãy chọn cấu hình khác hoặc bỏ chọn bài.', 'spg'); ?></span>
                                                    <?php endif; ?>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                                <ul class="pg-bulk-facts">
                                    <li class="is-new"><strong><?php esc_html_e('AI viết mới', 'spg'); ?></strong><?php esc_html_e('Nội dung, mô tả ngắn và meta, dựa trên nội dung cũ.', 'spg'); ?></li>
                                    <li class="is-kept"><strong><?php esc_html_e('Giữ nguyên', 'spg'); ?></strong><?php esc_html_e('Tiêu đề bài, đường dẫn, trạng thái, danh mục và ảnh đại diện.', 'spg'); ?></li>
                                </ul>
                                <p class="description"><?php esc_html_e('Bài đang hiển thị chỉ tự thay nội dung khi CPT của bài chọn "Xuất bản ngay". Trường hợp khác, hãy kiểm tra rồi bấm "Đăng lên website" trong bài nháp.', 'spg'); ?></p>
                            <?php else : ?>
                                <p><?php esc_html_e('Mở danh sách, chọn bài rồi dùng thao tác "Viết lại bằng AI". Các bài đã chọn sẽ hiện ở đây.', 'spg'); ?></p>
                                <p class="pg-bulk-inline">
                                    <?php foreach ($rewrite_types as $type) : ?>
                                        <a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=' . $type)); ?>"><?php echo esc_html(sprintf(__('Mở danh sách %s', 'spg'), $labels[$type])); ?></a>
                                    <?php endforeach; ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="pg-bulk-card" aria-labelledby="pg-bulk-step-3">
                    <h2 id="pg-bulk-step-3"><span class="pg-bulk-step" aria-hidden="true">3</span><?php esc_html_e('Tuỳ chọn', 'spg'); ?></h2>
                    <div class="pg-bulk-fields">
                        <?php
                        if ($image_allowed) {
                            $switch('auto_images', (bool) ($old['auto_images'] ?? true), __('Tự tạo và chèn ảnh AI', 'spg'), __('Áp dụng cho bài chưa có ảnh riêng. Với sản phẩm có sẵn, AI vẽ theo ảnh đại diện và thư viện ảnh của sản phẩm.', 'spg'));
                        }
                        if ($is_site) {
                            $switch('keep_seo_title', (bool) ($old['keep_seo_title'] ?? true), __('Giữ tiêu đề SEO đang có', 'spg'), __('Áp dụng cho bài và sản phẩm có sẵn đã có tiêu đề Rank Math. Tắt để AI viết tiêu đề SEO mới.', 'spg'));
                        }
                        ?>
                        <div>
                            <label class="pg-bulk-label" for="pg-create-category"><?php esc_html_e('Danh mục', 'spg'); ?> <span class="description"><?php esc_html_e('(không bắt buộc)', 'spg'); ?></span></label>
                            <input type="text" id="pg-create-category" name="category" value="<?php echo esc_attr($old['category'] ?? ''); ?>">
                            <p class="description"><?php esc_html_e('Nhập tên, cách nhau bằng dấu phẩy. Áp dụng cho bài chưa có danh mục riêng trong CSV. Danh mục chưa có sẽ được tạo khi đăng bài.', 'spg'); ?></p>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="pg-bulk-summary" aria-labelledby="pg-bulk-summary-title">
                <h2 id="pg-bulk-summary-title"><?php esc_html_e('Số bài sẽ tạo', 'spg'); ?></h2>
                <p class="pg-bulk-total" aria-live="polite"><strong data-total>0</strong> <?php esc_html_e('bài', 'spg'); ?></p>
                <dl>
                    <?php foreach ($tabs as $id => [$icon, $label]) : ?>
                        <div><dt><?php echo esc_html($label); ?></dt><dd data-line="<?php echo esc_attr($id); ?>">0</dd></div>
                    <?php endforeach; ?>
                </dl>
                <p class="pg-bulk-over" role="alert" hidden><?php echo esc_html(sprintf(__('Mỗi lần chỉ tạo tối đa %d bài. Hãy chia nhỏ danh sách.', 'spg'), 300)); ?></p>
                <div class="pg-bulk-actions">
                    <button type="submit" class="button button-primary" name="start" value="1" <?php disabled(!$can_create); ?>><?php esc_html_e('Tạo và viết ngay', 'spg'); ?></button>
                    <button type="submit" class="button" name="create" value="1" <?php disabled(!$can_create); ?>><?php esc_html_e('Chỉ tạo, viết sau', 'spg'); ?></button>
                </div>
                <p class="description"><?php esc_html_e('"Tạo và viết ngay" đưa bài vào hàng đợi và dùng lượt AI. Mục đã có bài sẽ được bỏ qua nên số bài thực tế có thể ít hơn.', 'spg'); ?></p>
            </aside>
        </form>
    <?php endif; ?>
</div>
