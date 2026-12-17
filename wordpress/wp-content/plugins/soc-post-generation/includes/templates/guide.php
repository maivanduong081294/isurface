<?php

/**
 * @var array  $prompts
 * @var bool   $can_fill
 * @var string $create_url
 */
$tabs = [
    'start' => __('Bắt đầu', 'spg'),
    'article' => __('Prompt bài viết', 'spg'),
    'image' => __('Prompt hình ảnh', 'spg'),
    'groups' => __('Theo nhóm laptop', 'spg'),
    'rewrite' => __('Viết lại bài có sẵn', 'spg'),
    'errors' => __('Lỗi thường gặp', 'spg'),
];
?>
<dialog id="pg-guide" aria-labelledby="pg-guide-title">
    <div class="pg-guide-header">
        <h2 id="pg-guide-title"><?php esc_html_e('Hướng dẫn viết bài laptop', 'spg'); ?></h2>
        <button type="button" class="button-link pg-guide-close" aria-label="<?php esc_attr_e('Đóng hướng dẫn', 'spg'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
    </div>
    <div class="pg-guide-tabs" role="tablist" aria-label="<?php esc_attr_e('Nội dung hướng dẫn', 'spg'); ?>">
        <?php foreach ($tabs as $tab => $label) : ?>
            <button type="button" role="tab" id="pg-guide-tab-<?php echo esc_attr($tab); ?>" aria-controls="pg-guide-panel-<?php echo esc_attr($tab); ?>" aria-selected="<?php echo $tab === 'start' ? 'true' : 'false'; ?>" <?php echo $tab === 'start' ? '' : 'tabindex="-1"'; ?>><?php echo esc_html($label); ?></button>
        <?php endforeach; ?>
    </div>
    <p class="pg-guide-message" role="status" hidden></p>

    <div class="pg-guide-body">
        <div role="tabpanel" id="pg-guide-panel-start" aria-labelledby="pg-guide-tab-start" tabindex="0">
            <ol>
                <li><strong>Nhập key AI.</strong> Trong cấu hình, nhập key Agnes hoặc Gemini. Một key Agnes dùng được cho cả viết bài và tạo ảnh.</li>
                <li><strong>Chọn nơi đăng bài.</strong> Thêm dòng <em>Sản phẩm (product)</em> để viết mô tả sản phẩm, dòng <em>Bài viết (post)</em> để viết blog. Để trạng thái "Bản nháp" trong thời gian đầu.</li>
                <li><strong>Điền prompt bài viết.</strong> Mở tab "Prompt bài viết". <?php echo $can_fill ? 'Bấm "Điền các ô đang trống" để điền một lượt.' : 'Mở trang sửa cấu hình để điền thẳng mẫu vào từng ô.'; ?></li>
                <li><strong>Chọn "Thẻ Heading bắt đầu" là H3</strong> nếu muốn bài đăng chỉ có H3 và H4.</li>
                <li><strong>Thiết lập ảnh.</strong> Bật "Cho phép tạo Hình ảnh", lưu cấu hình, rồi chọn Kiểu ảnh "Ảnh sản phẩm, plugin in chữ lên ảnh" và điền mẫu ở tab "Prompt hình ảnh".</li>
                <li><strong>Lưu cấu hình, rồi test ảnh</strong> ở khung "Test tạo ảnh" cuối trang cấu hình.</li>
                <li><strong>Viết thử một bài</strong> ở trang <a href="<?php echo esc_url($create_url); ?>">Tạo bài hàng loạt</a>. Đọc lại trước khi chạy nhiều bài.</li>
            </ol>
            <h3>Ba điều quyết định chất lượng bài</h3>
            <ul>
                <li><strong>Thông số sản phẩm.</strong> AI chỉ được dùng thông số có trong sản phẩm hoặc ô Outline. Máy nhập đủ CPU, RAM, ổ cứng, màn hình, trọng lượng, pin, cổng kết nối thì bài mới riêng và cụ thể.</li>
                <li><strong>Outline.</strong> Ghi thêm điểm khác biệt của máy vào đây, nhất là khi nhiều máy gần giống nhau.</li>
                <li><strong>Ảnh thật.</strong> Ảnh AI tự vẽ không giống hệt máy thật và có thể sai logo. Bài về một model cụ thể nên dán link ảnh thật vào ô "Hình ảnh" thay cho <code>auto</code>.</li>
            </ul>
        </div>

        <div role="tabpanel" id="pg-guide-panel-article" aria-labelledby="pg-guide-tab-article" tabindex="0" hidden>
            <p>Mỗi mẫu ứng với một ô cùng tên trong cấu hình. Tên website đã được điền sẵn vào mẫu.</p>
            <?php if ($can_fill) : ?>
                <p><button type="button" class="button button-primary" data-guide-fill-all="article">Điền các ô đang trống</button> <span class="description">Ô đã có nội dung được giữ nguyên. Nhớ lưu cấu hình sau khi điền.</span></p>
            <?php endif; ?>
            <?php foreach ($prompts['article'] as $prompt) {
                $this->render_guide_prompt($prompt, $can_fill);
            } ?>
        </div>

        <div role="tabpanel" id="pg-guide-panel-image" aria-labelledby="pg-guide-tab-image" tabindex="0" hidden>
            <h3>Nên chọn kiểu ảnh nào?</h3>
            <table class="widefat striped">
                <thead><tr><th scope="col">Kiểu ảnh</th><th scope="col">Khi nào dùng</th></tr></thead>
                <tbody>
                    <tr><td>Ảnh sản phẩm, plugin in chữ lên ảnh</td><td>Nên dùng. Chữ đúng dấu vì được in bằng font thật, có 7 kiểu trình bày thay đổi theo từng ảnh.</td></tr>
                    <tr><td>Ảnh sản phẩm, không có chữ</td><td>Khi muốn ảnh sạch, thông tin để ở bài viết và chú thích.</td></tr>
                    <tr><td>Infographic do AI vẽ</td><td>Khi cần sơ đồ hoặc nhiều ý. Chữ nhỏ dễ sai dấu, cần xem lại từng ảnh.</td></tr>
                </tbody>
            </table>
            <p><strong>Prompt bối cảnh hình ảnh:</strong> để trống. Ô này không dùng cho ảnh <code>auto</code>.</p>
            <h3>Mẫu prompt</h3>
            <?php foreach ($prompts['image'] as $prompt) {
                $this->render_guide_prompt($prompt, $can_fill);
            } ?>
        </div>

        <div role="tabpanel" id="pg-guide-panel-groups" aria-labelledby="pg-guide-tab-groups" tabindex="0" hidden>
            <p>Một cấu hình dùng được cho mọi hãng. Chỉ thêm dòng ở "Cấu hình tạo bài theo danh mục" khi một nhóm máy cần trọng tâm riêng.</p>
            <ol>
                <li>Tên danh mục phải trùng với danh mục sản phẩm trên website.</li>
                <li>Ở ô "Prompt - Bối cảnh" của dòng đó, dán lại toàn bộ Prompt bối cảnh mặc định, rồi dán thêm đoạn của nhóm bên dưới vào cuối.</li>
                <li>Dán lại prompt mặc định cho hai ô bắt buộc: Phân tích từ khoá và Viết bài. Ô khác để trống sẽ dùng mặc định.</li>
                <li>Chọn lại "Thẻ Heading bắt đầu" là H3 cho từng dòng.</li>
            </ol>
            <p>Màu nền dán vào "Quy định bối cảnh, vật phẩm, nhân vật" ở "Cấu hình tạo hình ảnh bài viết theo danh mục", cùng với mẫu ảnh sản phẩm. Khi ghi màu nền, các ảnh của nhóm sẽ cùng tông và ít đa dạng hơn.</p>
            <?php foreach ($prompts['groups'] as $group) : ?>
                <h3><?php echo esc_html($group['title']); ?></h3>
                <?php foreach ($group['prompts'] as $prompt) {
                    $this->render_guide_prompt($prompt, $can_fill);
                } ?>
            <?php endforeach; ?>
        </div>

        <div role="tabpanel" id="pg-guide-panel-rewrite" aria-labelledby="pg-guide-tab-rewrite" tabindex="0" hidden>
            <ol>
                <li>Mở danh sách Sản phẩm, Bài viết hoặc CPT đã khai báo trong "Nơi đăng bài".</li>
                <li>Rê chuột vào một bài rồi bấm <strong>Viết lại bằng AI</strong> (với sản phẩm là <strong>Viết nội dung bằng AI</strong>). Nhiều bài thì tick chọn rồi dùng Thao tác hàng loạt.</li>
                <li>Kiểm tra cấu hình và từ khóa, rồi bấm <strong>Tạo và viết ngay</strong>.</li>
                <li>Viết xong, mở bài nháp để duyệt và bấm <strong>Đăng lên website</strong>. Chưa ưng thì bấm <strong>Khôi phục nội dung cũ</strong>.</li>
            </ol>
            <table class="widefat striped">
                <thead><tr><th scope="col">Phần</th><th scope="col">Khi viết lại</th></tr></thead>
                <tbody>
                    <tr><td>Tiêu đề bài, đường dẫn, giá, SKU, danh mục, ảnh đại diện</td><td>Luôn giữ nguyên</td></tr>
                    <tr><td>Từ khóa</td><td>Lấy từ Rank Math; chưa có thì dùng tiêu đề. Từ khóa đã nhập không bị thay</td></tr>
                    <tr><td>Tiêu đề SEO</td><td>Giữ nếu tick "Giữ tiêu đề SEO đang có"</td></tr>
                    <tr><td>Nội dung, mô tả ngắn, mô tả SEO</td><td>Được thay, bản cũ được sao lưu trong bài nháp</td></tr>
                </tbody>
            </table>
            <p>Đừng xóa bài nháp nếu còn muốn khôi phục. Trang chủ, giỏ hàng, thanh toán và trang dựng bằng UX Builder hoặc Elementor không viết lại được vì sẽ mất bố cục.</p>
        </div>

        <div role="tabpanel" id="pg-guide-panel-errors" aria-labelledby="pg-guide-tab-errors" tabindex="0" hidden>
            <dl>
                <dt>Bài có câu "thông tin chưa được cung cấp"</dt>
                <dd>Sản phẩm thiếu thông số. Nhập thêm thuộc tính cho sản phẩm và dùng mẫu Prompt bối cảnh mới, trong đó có phần "Khi thiếu dữ liệu".</dd>
                <dt>Bài có thông số sai hoặc tự đoán</dt>
                <dd>Kiểm tra lại dữ liệu sản phẩm, rồi dùng đủ ba mẫu: Bối cảnh, Kiểm tra đánh giá và Checklist Q/C. Vẫn cần đọc lại trước khi đăng.</dd>
                <dt>Ảnh nào cũng cùng một màu</dt>
                <dd>Xóa màu nền hoặc bối cảnh trong ô "Quy định bối cảnh, vật phẩm, nhân vật khi tạo ảnh".</dd>
                <dt>Chữ trên ảnh sai dấu hoặc vỡ</dt>
                <dd>Kiểu ảnh đang là Infographic. Đổi sang "Ảnh sản phẩm, plugin in chữ lên ảnh".</dd>
                <dt>Ảnh không có chữ dù đã chọn kiểu in chữ</dt>
                <dd>Nội dung đoạn đó quá ngắn, hoặc hosting thiếu thư viện GD có FreeType. Khung "Test tạo ảnh" sẽ báo lý do.</dd>
                <dt>Chữ chạm vào máy, máy bị vẽ sai</dt>
                <dd>Tạo lại ảnh đó, hoặc dùng ảnh sản phẩm thật.</dd>
                <dt>Bài đứng lâu ở một bước</dt>
                <dd>Key free thường bị giới hạn lượt gọi, plugin sẽ tự thử lại sau ít phút. Trên localhost, hàng đợi chỉ chạy khi có người mở website. Quá 15 phút không đổi thì kiểm tra key và nhật ký lỗi PHP.</dd>
                <dt>Không bấm được "Điền vào ô"</dt>
                <dd>Ô đó đang ẩn. Bật tính năng tương ứng, lưu cấu hình, rồi mở lại hướng dẫn. Mẫu của CPT cần có dòng CPT đó trong "Nơi đăng bài".</dd>
            </dl>
        </div>
    </div>
</dialog>
