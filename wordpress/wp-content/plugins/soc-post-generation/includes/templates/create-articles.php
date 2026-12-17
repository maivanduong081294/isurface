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
$selected = array_filter(['products' => implode(',', $product_ids), 'sources' => implode(',', $source_ids)]);
$rewrite_types = array_diff(array_keys($targets), ['product']);
$image_allowed = $partner_id && get_post_meta($partner_id, 'pg_article_image_allow', true);
?>
<div class="wrap">
    <h1><?php esc_html_e('Tạo bài hàng loạt', 'spg'); ?></h1>

    <?php if (is_array($notice)) : ?>
        <div class="notice notice-<?php echo esc_attr($notice['type']); ?>">
            <p>
                <?php echo esc_html($notice['message']); ?>
                <?php if ($notice['type'] === 'success') : ?>
                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=post_generation_item&pg_partner=' . $partner_id)); ?>"><?php esc_html_e('Mở danh sách bài', 'spg'); ?></a>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if (!$configs) : ?>
        <p><?php esc_html_e('Chưa có cấu hình viết bài nào.', 'spg'); ?></p>
        <p><a class="button button-primary" href="<?php echo esc_url(admin_url('post-new.php?post_type=post_generation')); ?>"><?php esc_html_e('Tạo cấu hình', 'spg'); ?></a></p>
    <?php else : ?>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="pg_create_articles">
            <?php wp_nonce_field('pg_create_articles'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th><label for="pg-create-config"><?php esc_html_e('Cấu hình', 'spg'); ?></label></th>
                    <td>
                        <select id="pg-create-config" name="config" onchange="window.location.href = this.options[this.selectedIndex].dataset.url">
                            <?php foreach ($configs as $config) : ?>
                                <option value="<?php echo esc_attr((string) $config->ID); ?>" data-url="<?php echo esc_url($this->create_articles_url(['config' => $config->ID] + $selected)); ?>" <?php selected($partner_id, $config->ID); ?>><?php echo esc_html($config->post_title ?: '#' . $config->ID); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <a href="<?php echo esc_url(admin_url('post.php?post=' . $partner_id . '&action=edit')); ?>"><?php esc_html_e('Sửa cấu hình', 'spg'); ?></a>
                    </td>
                </tr>
                <?php if ($is_site) : ?>
                <tr>
                    <th><?php esc_html_e('Loại nội dung (CPT)', 'spg'); ?></th>
                    <td>
                        <fieldset>
                            <legend class="screen-reader-text"><?php esc_html_e('Loại nội dung (CPT)', 'spg'); ?></legend>
                            <?php foreach ($targets as $type => $target) : ?>
                                <label><input type="checkbox" name="post_types[]" value="<?php echo esc_attr($type); ?>" <?php checked(in_array($type, $selected_types, true)); ?>> <?php echo esc_html($labels[$type]); ?></label><br>
                            <?php endforeach; ?>
                        </fieldset>
                        <p class="description">
                            <?php echo $targets
                                ? esc_html__('Chọn nhiều CPT thì mỗi từ khoá được viết thành một bài riêng cho từng CPT. Dòng CSV có ghi CPT sẽ dùng CPT của dòng đó.', 'spg')
                                : esc_html__('Cấu hình này chưa khai báo CPT nào.', 'spg'); ?>
                        </p>
                    </td>
                </tr>
                <?php endif; ?>
                <?php if ($can_write_products) : ?>
                <tr>
                    <th><label for="pg-create-products"><?php esc_html_e('Sản phẩm có sẵn', 'spg'); ?></label></th>
                    <td>
                        <select id="pg-create-products" class="wc-product-search" name="products[]" multiple="multiple" style="width: 100%;" data-action="woocommerce_json_search_products" data-placeholder="<?php esc_attr_e('Gõ tên hoặc SKU để tìm…', 'spg'); ?>">
                            <?php foreach (array_filter(array_map(fn($id) => $this->get_available_product((int) $id), $product_ids)) as $product) : ?>
                                <option value="<?php echo esc_attr((string) $product->get_id()); ?>" selected="selected"><?php echo esc_html(wp_strip_all_tags($product->get_formatted_name())); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('AI đọc thông số kỹ thuật của sản phẩm, rồi ghi mô tả, mô tả ngắn và meta vào chính sản phẩm đó. Từ khoá lấy từ Rank Math của sản phẩm, nếu chưa có thì là tên sản phẩm. Tên, giá, danh mục và ảnh đang có được giữ nguyên.', 'spg'); ?></p>
                        <p class="description"><?php echo $targets['product']['post_status'] === 'publish'
                            ? esc_html__('Cấu hình đang chọn "Xuất bản ngay": nội dung viết xong sẽ tự thay nội dung cũ của sản phẩm.', 'spg')
                            : esc_html__('Với sản phẩm đang hiển thị, nội dung viết xong sẽ chờ bạn kiểm tra và bấm "Đăng lên website" trong bài.', 'spg'); ?></p>
                    </td>
                </tr>
                <?php elseif ($product_ids) : ?>
                <tr>
                    <th><?php esc_html_e('Sản phẩm có sẵn', 'spg'); ?></th>
                    <td><?php esc_html_e('Cấu hình này chưa khai báo CPT sản phẩm (product) trong phần "Nơi đăng bài", nên không viết được cho sản phẩm đã chọn.', 'spg'); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($sources || ($is_site && $rewrite_types)) : ?>
                <tr>
                    <th><?php esc_html_e('Bài có sẵn cần viết lại', 'spg'); ?></th>
                    <td>
                        <?php if ($sources) : ?>
                            <fieldset>
                                <legend class="screen-reader-text"><?php esc_html_e('Bài có sẵn cần viết lại', 'spg'); ?></legend>
                                <?php foreach ($sources as $source) : ?>
                                    <label><input type="checkbox" name="sources[]" value="<?php echo esc_attr((string) $source->ID); ?>" checked> <?php echo esc_html(($this->source_title($source) ?: '#' . $source->ID) . ' – ' . $labels[$source->post_type]); ?></label>
                                    <span class="description"><?php echo esc_html(sprintf(__('(từ khoá: %s)', 'spg'), implode(', ', $this->get_source_keywords($source)))); ?></span><br>
                                    <?php if (!isset($targets[$source->post_type])) : ?>
                                        <p class="description"><?php esc_html_e('Cấu hình này chưa khai báo CPT của bài trên. Hãy chọn cấu hình khác hoặc bỏ chọn bài.', 'spg'); ?></p>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </fieldset>
                            <p class="description"><?php esc_html_e('AI đọc nội dung cũ, rồi ghi nội dung, mô tả ngắn và meta mới vào chính bài đó. Tiêu đề bài, đường dẫn, trạng thái, danh mục và ảnh đại diện luôn được giữ nguyên. Từ khoá lấy từ Rank Math, nếu chưa có thì là tiêu đề.', 'spg'); ?></p>
                            <p class="description"><?php esc_html_e('Bài đang hiển thị chỉ tự thay nội dung khi CPT của bài chọn "Xuất bản ngay". Trường hợp khác, hãy kiểm tra rồi bấm "Đăng lên website" trong bài nháp.', 'spg'); ?></p>
                        <?php else : ?>
                            <p>
                                <?php esc_html_e('Mở danh sách, chọn bài rồi dùng thao tác "Viết lại bằng AI":', 'spg'); ?>
                                <?php foreach ($rewrite_types as $type) : ?>
                                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=' . $type)); ?>"><?php echo esc_html($labels[$type]); ?></a>
                                <?php endforeach; ?>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
                <?php if ($is_site) : ?>
                <tr>
                    <th><?php esc_html_e('Tiêu đề SEO', 'spg'); ?></th>
                    <td>
                        <label><input type="checkbox" name="keep_seo_title" value="1" <?php checked($old['keep_seo_title'] ?? true); ?>> <?php esc_html_e('Giữ tiêu đề SEO (Rank Math) đang có của bài và sản phẩm có sẵn', 'spg'); ?></label>
                        <p class="description"><?php esc_html_e('Bỏ chọn để AI viết tiêu đề SEO mới. Bài chưa có tiêu đề SEO thì luôn được viết mới. Tiêu đề bài và từ khoá Rank Math đã nhập không bị thay.', 'spg'); ?></p>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th><label for="pg-create-csv"><?php esc_html_e('File CSV', 'spg'); ?></label></th>
                    <td>
                        <input type="file" id="pg-create-csv" name="csv" accept=".csv">
                        <a download="mau-tao-bai.csv" href="data:text/csv;charset=utf-8,<?php echo rawurlencode($this->article_csv_sample()); ?>"><?php esc_html_e('Tải file mẫu', 'spg'); ?></a>
                        <p class="description"><?php esc_html_e('Cột bắt buộc: Từ khoá (được để trống nếu dòng có Sản phẩm hoặc Bài có sẵn). Cột tuỳ chọn: Từ khoá phụ, Danh mục, Outline, Hình ảnh, CPT, Sản phẩm (SKU hoặc ID của sản phẩm có sẵn), Bài có sẵn (ID hoặc đường dẫn của bài cần viết lại). Ô có nhiều giá trị thì xuống dòng hoặc dùng dấu |. Từ khoá đã có bài sẽ được bỏ qua.', 'spg'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="pg-create-keywords"><?php esc_html_e('Từ khoá', 'spg'); ?></label></th>
                    <td>
                        <textarea id="pg-create-keywords" name="keywords" rows="10" class="large-text"><?php echo esc_textarea($old['keywords'] ?? ''); ?></textarea>
                        <p class="description"><?php esc_html_e('Nhập trực tiếp nếu không dùng CSV. Mỗi dòng là một bài. Thêm từ khoá phụ bằng dấu |, ví dụ: từ khoá chính | từ khoá phụ 1 | từ khoá phụ 2', 'spg'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="pg-create-category"><?php esc_html_e('Danh mục', 'spg'); ?></label></th>
                    <td>
                        <input type="text" id="pg-create-category" name="category" class="regular-text" value="<?php echo esc_attr($old['category'] ?? ''); ?>">
                        <p class="description"><?php esc_html_e('Không bắt buộc. Nhập tên, cách nhau bằng dấu phẩy. Áp dụng cho bài chưa có danh mục riêng trong CSV. Danh mục chưa có trong CPT sẽ được tạo khi đăng bài.', 'spg'); ?></p>
                    </td>
                </tr>
                <?php if ($image_allowed) : ?>
                    <tr>
                        <th><?php esc_html_e('Hình ảnh', 'spg'); ?></th>
                        <td><label><input type="checkbox" name="auto_images" value="1" <?php checked($old['auto_images'] ?? true); ?>> <?php esc_html_e('Tự tạo và chèn ảnh AI vào bài chưa có ảnh riêng', 'spg'); ?></label></td>
                    </tr>
                <?php endif; ?>
            </table>
            <?php $can_create = $targets || !$is_site; ?>
            <p class="submit">
                <button type="submit" class="button button-primary" name="create" value="1" <?php disabled(!$can_create); ?>><?php esc_html_e('Tạo bài', 'spg'); ?></button>
                <button type="submit" class="button" name="start" value="1" <?php disabled(!$can_create); ?>><?php esc_html_e('Tạo và viết ngay', 'spg'); ?></button>
            </p>
        </form>
    <?php endif; ?>
</div>
