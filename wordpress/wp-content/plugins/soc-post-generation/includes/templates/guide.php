<?php

/**
 * @var array  $prompts
 * @var bool   $can_fill
 * @var string $create_url
 * @var string $api_url
 * @var string $current Tab mở sẵn
 */
$nav = [
    __('Tổng quan', 'spg') => [
        'intro' => ['admin-home', __('Giới thiệu', 'spg')],
        'start' => ['flag', __('Bắt đầu', 'spg')],
        'keys' => ['admin-network', __('API key và model', 'spg')],
    ],
    __('Mẫu prompt', 'spg') => [
        'post' => ['admin-post', __('Bộ bài viết', 'spg')],
        'product' => ['cart', __('Bộ sản phẩm', 'spg')],
        'image' => ['format-image', __('Hình ảnh', 'spg')],
        'audio' => ['format-audio', __('Âm thanh', 'spg')],
        'groups' => ['category', __('Theo nhóm ngành', 'spg')],
    ],
    __('Sử dụng', 'spg') => [
        'rewrite' => ['update', __('Viết lại bài có sẵn', 'spg')],
        'errors' => ['sos', __('Lỗi thường gặp', 'spg')],
    ],
];
$sets = [
    'post' => [
        'label' => __('Bài viết', 'spg'),
        'title' => __('Bộ prompt cho bài viết', 'spg'),
        'intro' => __('Dành cho blog mọi lĩnh vực: tư vấn chọn mua, so sánh, kiến thức, hướng dẫn, tin tức.', 'spg'),
        'facts' => [
            __('Mục tiêu', 'spg') => __('Trả lời câu hỏi của người đọc', 'spg'),
            __('Độ dài', 'spg') => __('1.200 đến 1.800 từ', 'spg'),
            __('Thông số', 'spg') => __('Dùng kiến thức chung, không gán cho sản phẩm cụ thể', 'spg'),
            __('Bố cục', 'spg') => __('Tóm tắt nhanh, bảng so sánh, các bước và câu hỏi thường gặp', 'spg'),
        ],
    ],
    'product' => [
        'label' => __('Sản phẩm', 'spg'),
        'title' => __('Bộ prompt cho sản phẩm', 'spg'),
        'intro' => __('Dành cho phần mô tả trên trang sản phẩm mọi ngành hàng, viết riêng cho từng sản phẩm.', 'spg'),
        'facts' => [
            __('Mục tiêu', 'spg') => __('Giúp khách quyết định mua đúng sản phẩm', 'spg'),
            __('Độ dài', 'spg') => __('600 đến 900 từ', 'spg'),
            __('Thông số', 'spg') => __('Chỉ lấy từ dữ liệu sản phẩm, từ khóa và outline', 'spg'),
            __('Bố cục', 'spg') => __('Điểm mạnh, ai nên mua, ai nên cân nhắc', 'spg'),
        ],
    ],
];
$panel = static function (string $id) use ($current): void {
    printf(
        '<div role="tabpanel" id="pg-guide-panel-%1$s" aria-labelledby="pg-guide-tab-%1$s" tabindex="0"%2$s>',
        esc_attr($id),
        $id === $current ? '' : ' hidden'
    );
};
?>
<dialog id="pg-guide" aria-labelledby="pg-guide-title">
    <div class="pg-guide-header">
        <h2 id="pg-guide-title"><?php esc_html_e('Hướng dẫn viết bài bằng AI', 'spg'); ?></h2>
        <button type="button" class="button-link pg-guide-close" aria-label="<?php esc_attr_e('Đóng hướng dẫn', 'spg'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
    </div>
    <div class="pg-guide-tabs" role="tablist" aria-label="<?php esc_attr_e('Nội dung hướng dẫn', 'spg'); ?>">
        <?php foreach ($nav as $group => $tabs) : ?>
            <span class="pg-guide-nav-group" role="presentation"><?php echo esc_html($group); ?></span>
            <?php foreach ($tabs as $tab => [$icon, $label]) : ?>
                <button type="button" role="tab" id="pg-guide-tab-<?php echo esc_attr($tab); ?>" aria-controls="pg-guide-panel-<?php echo esc_attr($tab); ?>" aria-selected="<?php echo $tab === $current ? 'true' : 'false'; ?>" <?php echo $tab === $current ? '' : 'tabindex="-1"'; ?>><span class="dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span><?php echo esc_html($label); ?></button>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>

    <div class="pg-guide-main">
    <p class="pg-guide-message" role="status" hidden></p>
    <div class="pg-guide-body">
        <?php $panel('intro'); ?>
            <div class="pg-guide-hero">
                <h3>Viết nội dung bán hàng và blog bằng AI, ngay trong WordPress</h3>
                <p>Nhập từ khóa hoặc chọn sản phẩm có sẵn. Plugin viết bài, tự kiểm tra, viết thẻ SEO, tạo ảnh rồi lưu bản nháp <mark>chờ bạn duyệt</mark>.</p>
                <p class="pg-guide-hero-actions">
                    <button type="button" class="button button-hero" data-guide-tab="start">Xem cách cài đặt</button>
                    <a href="<?php echo esc_url($create_url); ?>">Mở trang tạo bài</a>
                </p>
            </div>

            <div class="pg-guide-points">
                <section>
                    <h4>Viết theo <mark>thông số thật</mark></h4>
                    <p>Plugin đọc thông số WooCommerce của từng sản phẩm để AI viết theo. Prompt cấm tự thêm giá, thông số, bảo hành, và có bước soát lại sau khi viết.</p>
                </section>
                <section>
                    <h4>Viết lại mà <mark>không mất bản cũ</mark></h4>
                    <p>Đường dẫn, giá, SKU, danh mục và ảnh đại diện giữ nguyên. Nội dung cũ được sao lưu, chưa ưng thì khôi phục bằng một nút.</p>
                </section>
                <section>
                    <h4>Chữ Việt trên ảnh <mark>đúng dấu</mark></h4>
                    <p>AI vẽ ảnh, plugin in chữ bằng font thật. Có 200 mẫu chữ, 57 bố cục ảnh, tự chọn theo nội dung từng ảnh và giữ chung một tông màu cho cả bài.</p>
                </section>
            </div>

            <h3>Mỗi bài đi qua 7 bước tự động</h3>
            <ol class="pg-guide-flow">
                <li>Phân tích từ khóa</li>
                <li>Tạo dàn ý</li>
                <li>Viết bài</li>
                <li>Kiểm tra và sửa</li>
                <li>Viết thẻ SEO</li>
                <li>Chấm checklist</li>
                <li>Tạo ảnh</li>
            </ol>
            <p>Bật tra nguồn thì plugin tìm thông tin từ các trang tham khảo trước khi tạo dàn ý. Viết xong, bài được lưu theo trạng thái bạn chọn. Mặc định là <strong>bản nháp</strong> để bạn đọc lại trước khi hiển thị.</p>

            <h3>Hai bộ prompt viết sẵn, dùng cho mọi ngành hàng</h3>
            <div class="pg-guide-scroll">
                <table class="pg-guide-table is-compare">
                    <thead>
                        <tr>
                            <td></td>
                            <?php foreach ($sets as $set) : ?><th scope="col"><?php echo esc_html($set['label']); ?></th><?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_keys($sets['post']['facts']) as $fact) : ?>
                            <tr>
                                <th scope="row"><?php echo esc_html($fact); ?></th>
                                <?php foreach ($sets as $set) : ?><td><?php echo esc_html($set['facts'][$fact]); ?></td><?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td></td>
                            <?php foreach ($sets as $type => $set) : ?><td><button type="button" class="button" data-guide-tab="<?php echo esc_attr($type); ?>"><?php echo esc_html(sprintf(__('Xem %s', 'spg'), mb_strtolower($set['title'], 'UTF-8'))); ?></button></td><?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h3>Có sẵn trong plugin</h3>
            <ul class="pg-guide-checks">
                <li><strong>Tạo bài hàng loạt</strong> từ danh sách từ khóa, file CSV hoặc sản phẩm có sẵn</li>
                <li><strong>Bảng thông số kỹ thuật tự động:</strong> đọc thông số bạn đưa vào, dùng lại nhóm và thuộc tính WooCommerce đã có, thiếu mới tạo thêm</li>
                <li><strong>Đếm độ dài bằng code:</strong> meta title, meta description và mô tả ngắn lệch yêu cầu trong prompt thì tự viết lại</li>
                <li><strong>Kết hợp Rank Math:</strong> lấy từ khóa, điền tiêu đề và mô tả SEO</li>
                <li><strong>Dùng key AI miễn phí trước,</strong> key trả phí sau, có giới hạn lượt gọi mỗi ngày</li>
                <li><strong>Gemini và Agnes:</strong> dùng cả hai hoặc chỉ một, hết lượt thì tự đổi key và model</li>
                <li><strong>Tra nguồn trước khi viết</strong> và liệt kê nguồn tham khảo cuối bài</li>
                <li><strong>Prompt riêng theo danh mục:</strong> điện tử, gia dụng, thời trang, mỹ phẩm, thực phẩm, hàng cũ, tin tức</li>
                <li><strong>Đăng vào nhiều loại nội dung:</strong> bài viết, sản phẩm, CPT khác, hoặc gửi sang CMS khác qua webhook</li>
                <li><strong>Tùy chọn thêm:</strong> ảnh đại diện, thư viện ảnh, âm thanh và video</li>
            </ul>

            <div class="pg-guide-note">
                <h4>Cần chuẩn bị trước khi dùng</h4>
                <ul>
                    <li><strong>Key AI</strong> của Gemini hoặc Agnes. Phí của nhà cung cấp AI, nếu có, tính riêng.</li>
                    <li><strong>Thông số sản phẩm</strong> đã nhập đủ. Dữ liệu càng đủ, bài càng cụ thể.</li>
                    <li><strong>Người duyệt bài.</strong> AI vẫn có thể sai, nên đọc lại trước khi đăng.</li>
                </ul>
            </div>
        </div>

        <?php $panel('keys'); ?>
            <h3>API key, model và tra nguồn</h3>
            <p>Key và model dùng chung cho mọi cấu hình, đặt ở trang <a href="<?php echo esc_url($api_url); ?>">Danh sách API</a>.</p>
            <h3>Các nút ở đầu trang Danh sách API</h3>
            <dl class="pg-guide-rows">
                <div><dt>Thêm api key mới</dt><dd>Thêm một key: chọn loại API rồi dán key. Key đã có trong danh sách thì không lưu trùng được.</dd></div>
                <div><dt>Import</dt><dd>Thêm nhiều key một lần từ file CSV hoặc danh sách dán vào, tối đa 200 key. Key trùng, sai định dạng và ô trống được bỏ qua.</dd></div>
                <div><dt>Export</dt><dd>Tải key ra file để sao lưu hoặc chuyển sang website khác. File chứa key thật, <strong>không gửi cho người khác</strong>.</dd></div>
                <div><dt>Cài model</dt><dd>Thêm, xóa và đổi thứ tự model của Gemini và Agnes, gồm cả model vẽ ảnh. Plugin gọi từ trên xuống; model hết lượt hoặc đã bị nhà cung cấp bỏ thì chuyển sang model kế tiếp. Bấm <strong>Kiểm tra model đang có</strong> khi nhà cung cấp ra phiên bản mới.</dd></div>
            </dl>
            <p>Key bị nhà cung cấp từ chối được chuyển sang trạng thái Riêng tư và không dùng nữa. Cột trạng thái cho biết lần gọi gần nhất của từng key.</p>
            <h3>Nên chọn AI nào để viết?</h3>
            <p>Chọn ở ô <strong>"AI viết nội dung"</strong> của từng cấu hình. Lựa chọn nào cũng chạy đủ các bước tra nguồn, viết, soát và sửa, chỉ khác AI thực hiện.</p>
            <dl class="pg-guide-rows">
                <div><dt>Cả hai</dt><dd>Gemini làm trước ở mọi bước, lỗi hoặc hết lượt thì chuyển sang Agnes. Cần key của cả hai.</dd></div>
                <div><dt>Gemini viết, Agnes soát lỗi</dt><dd>Tiết kiệm lượt Gemini. Cần key của cả hai.</dd></div>
                <div><dt>Chỉ Gemini</dt><dd>Gemini viết và sửa bài, bản Lite phân tích và soát lỗi. Chỉ cần key Gemini.</dd></div>
                <div><dt>Chỉ Agnes</dt><dd>Agnes viết, sửa, lọc nguồn và soát lỗi, không gọi Gemini. Chỉ cần key Agnes, nên có từ 2 key trở lên để chạy nhanh.</dd></div>
            </dl>
            <h3>Viết bài có nguồn tham khảo</h3>
            <p>Thêm key <strong>Tavily</strong> vào Danh sách API, rồi bật <strong>"Tra nguồn bằng Tavily trước khi viết"</strong> trong cấu hình. Dùng được với mọi lựa chọn AI, tốn khoảng 4–5 credit mỗi bài.</p>
            <dl class="pg-guide-rows">
                <div><dt>Hiện mục Nguồn tham khảo cuối bài</dt><dd>Tắt thì bài vẫn viết theo nguồn, chỉ không liệt kê nguồn ở cuối.</dd></div>
                <div><dt>Nguồn được phép dùng</dt><dd>Chỉ tra trong các trang ghi ở đây. Để trống cả ô này và ô "Trang không lấy" thì plugin chỉ dùng trang của cơ quan nhà nước, tổ chức chuyên môn, hãng và báo chí uy tín.</dd></div>
                <div><dt>Trang dùng nhưng không ghi nguồn</dt><dd>Vẫn lấy thông tin, nhưng không đưa vào mục Nguồn tham khảo.</dd></div>
                <div><dt>Trang không lấy</dt><dd>Bỏ hẳn các trang này khi tra nguồn.</dd></div>
            </dl>
        </div>

        <?php $panel('start'); ?>
            <h3>Cài đặt và viết bài đầu tiên</h3>
            <p>Nhập key một lần cho cả website, rồi làm bước 3 đến 7 cho từng cấu hình.</p>
            <ol class="pg-guide-steps">
                <li>
                    <h4>Tạo <mark>2 cấu hình riêng</mark></h4>
                    <p>Ví dụ "Viết bài blog" và "Viết sản phẩm". Mỗi cấu hình chỉ giữ được một bộ prompt, nên tách ra thì bài viết và sản phẩm mới có prompt đúng loại.</p>
                </li>
                <li>
                    <h4>Nhập key AI</h4>
                    <p>Vào <a href="<?php echo esc_url($api_url); ?>">Danh sách API</a>, bấm <strong>Thêm api key mới</strong> hoặc <strong>Import</strong> để thêm nhiều key. Một key Agnes dùng được cho cả viết bài, tạo ảnh và cho cả 2 cấu hình. Xem thêm ở <button type="button" class="button-link" data-guide-tab="keys">API key và model</button>.</p>
                </li>
                <li>
                    <h4>Chọn nơi đăng bài</h4>
                    <p>Cấu hình blog chỉ để dòng <strong>Bài viết (post)</strong>, cấu hình sản phẩm chỉ để dòng <strong>Sản phẩm (product)</strong>. Để trạng thái "Bản nháp" trong thời gian đầu. Ở dòng Sản phẩm, bật <strong>"Tạo bảng thông số kỹ thuật"</strong> nếu muốn plugin điền luôn thuộc tính.</p>
                </li>
                <li>
                    <h4>Điền <mark>đúng bộ prompt</mark></h4>
                    <p>Mở <button type="button" class="button-link" data-guide-tab="post">Bộ bài viết</button> hoặc <button type="button" class="button-link" data-guide-tab="product">Bộ sản phẩm</button> đúng với cấu hình. <?php echo $can_fill ? 'Bấm "Điền các ô đang trống" để điền một lượt.' : 'Mở trang sửa cấu hình để điền thẳng mẫu vào từng ô.'; ?></p>
                </li>
                <li>
                    <h4>Chọn thẻ heading</h4>
                    <p>Đặt "Thẻ Heading bắt đầu" là H3 nếu muốn bài đăng chỉ có H3 và H4.</p>
                </li>
                <li>
                    <h4>Thiết lập ảnh</h4>
                    <p>Bật "Cho phép tạo hình ảnh", rồi chọn Kiểu ảnh "Ảnh sản phẩm, plugin in chữ lên ảnh". Mở lại đúng bộ prompt và bấm "Điền các ô đang trống" để điền nốt hai ô ảnh.</p>
                </li>
                <li>
                    <h4>Lưu cấu hình, rồi test ảnh</h4>
                    <p>Dùng khung "Test tạo ảnh" ở cuối trang cấu hình.</p>
                </li>
                <li>
                    <h4>Viết thử một bài</h4>
                    <p>Vào trang <a href="<?php echo esc_url($create_url); ?>">Tạo bài hàng loạt</a>. <strong>Đọc lại bài trước khi chạy nhiều bài.</strong></p>
                </li>
            </ol>

            <h3>Ba điều quyết định chất lượng bài</h3>
            <dl class="pg-guide-rows">
                <div><dt>Thông số sản phẩm</dt><dd>AI chỉ được dùng thông số có trong sản phẩm hoặc ô Outline. Sản phẩm nhập đủ thông số, chất liệu, kích thước, màu sắc, tính năng thì bài mới riêng và cụ thể.</dd></div>
                <div><dt>Outline</dt><dd>Ghi thêm điểm khác biệt của sản phẩm vào đây, nhất là khi nhiều sản phẩm gần giống nhau.</dd></div>
                <div><dt>Ảnh thật</dt><dd>AI chỉ vẽ đúng sản phẩm khi có ảnh thật để làm theo. Sản phẩm có sẵn thì plugin tự lấy ảnh của sản phẩm. Bài tạo từ từ khóa thì dán link ảnh thật vào ô "Hình ảnh" thay cho <code>auto</code>.</dd></div>
            </dl>

            <h3>Plugin chọn cấu hình nào?</h3>
            <p>Khi bấm "Viết lại bằng AI" ở danh sách bài viết hoặc sản phẩm, plugin tự chọn cấu hình đầu tiên có đúng loại nội dung. Khi tạo bài từ từ khóa, bạn tự chọn cấu hình.</p>

            <div class="pg-guide-note">
                <h4>Đang dùng chung một cấu hình cho cả hai loại?</h4>
                <ol>
                    <li><strong>Đăng hoặc xử lý xong</strong> các bài nháp sản phẩm của cấu hình cũ.</li>
                    <li>Tạo cấu hình mới cho sản phẩm.</li>
                    <li>Ở cấu hình cũ, xóa dòng Sản phẩm trong "Nơi đăng bài".</li>
                    <li>Mở "Bộ bài viết", bấm "Thay toàn bộ bằng bộ này", rồi xóa nội dung ô "Yêu cầu riêng cho CPT này".</li>
                </ol>
            </div>
        </div>

        <?php foreach ($sets as $type => $set) : ?>
        <?php $panel($type); ?>
            <h3><?php echo esc_html($set['title']); ?></h3>
            <p><?php echo esc_html($set['intro']); ?></p>
            <dl class="pg-guide-facts">
                <?php foreach ($set['facts'] as $fact => $value) : ?>
                    <div><dt><?php echo esc_html($fact); ?></dt><dd><?php echo esc_html($value); ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <div class="pg-guide-fill-set" data-guide-set="<?php echo esc_attr($type); ?>" data-label="<?php echo esc_attr($set['label']); ?>">
                <p>Chỉ điền vào cấu hình có dòng <mark><?php echo esc_html($set['label']); ?></mark> trong "Nơi đăng bài". Nút điền gồm cả hai ô ảnh trong bài và tự chọn mẫu theo "Kiểu ảnh". Tên website đã được điền sẵn vào mẫu.</p>
                <?php if ($can_fill) : ?>
                    <p>
                        <button type="button" class="button button-primary" data-guide-fill-all="empty">Điền các ô đang trống</button>
                        <button type="button" class="button" data-guide-fill-all="replace">Thay toàn bộ bằng bộ này</button>
                        <span>Nhớ lưu cấu hình sau khi điền.</span>
                    </p>
                <?php endif; ?>
            </div>
            <div class="pg-guide-prompts">
                <?php foreach ($prompts[$type] as $prompt) {
                    $this->render_guide_prompt($prompt, $can_fill);
                } ?>
            </div>
            <h3>Ảnh trong bài</h3>
            <div class="pg-guide-prompts">
                <?php foreach ($prompts['image_' . $type] as $prompt) {
                    $this->render_guide_prompt($prompt, $can_fill);
                } ?>
            </div>
        </div>
        <?php endforeach; ?>

        <?php $panel('image'); ?>
            <h3>Nên chọn kiểu ảnh nào?</h3>
            <div class="pg-guide-scroll">
                <table class="pg-guide-table">
                    <thead><tr><th scope="col">Kiểu ảnh</th><th scope="col">Khi nào dùng</th></tr></thead>
                    <tbody>
                        <tr class="is-best"><th scope="row">Ảnh sản phẩm, plugin in chữ lên ảnh <span class="pg-guide-badge is-best">Nên dùng</span></th><td>Chữ đúng dấu vì được in bằng font thật, có hơn 60 kiểu trình bày thay đổi theo từng ảnh.</td></tr>
                        <tr><th scope="row">Ảnh sản phẩm, không có chữ</th><td>Khi muốn ảnh sạch, thông tin để ở bài viết và chú thích.</td></tr>
                        <tr><th scope="row">Infographic do AI vẽ</th><td>Khi cần sơ đồ hoặc nhiều ý. Chữ nhỏ dễ sai dấu, cần xem lại từng ảnh.</td></tr>
                    </tbody>
                </table>
            </div>
            <p>Ô <strong>"Prompt bối cảnh hình ảnh"</strong> để trống, vì ô này không dùng cho ảnh <code>auto</code>.</p>
            <h3>Làm sao để ảnh ra đúng sản phẩm?</h3>
            <dl class="pg-guide-rows">
                <div><dt>Sản phẩm có sẵn</dt><dd>Để <code>auto</code>. Plugin gửi tên sản phẩm, thông số ngoại hình, ảnh đại diện và tối đa 2 ảnh trong thư viện của sản phẩm cho AI vẽ theo. Bài blog nhắc tên sản phẩm có trong shop cũng được tự ghép. <strong>Nên dùng ảnh chụp sản phẩm, không dùng banner có chữ.</strong></dd></div>
                <div><dt>Chỉ có từ khóa</dt><dd>Dán link ảnh thật vào ô "Hình ảnh", mỗi dòng một link. Nếu để <code>auto</code>, AI chỉ biết tên sản phẩm nên ảnh chỉ gần giống.</dd></div>
            </dl>
            <h3>Ảnh trong bài</h3>
            <p>Mẫu cho ảnh trong bài nằm ở cuối <button type="button" class="button-link" data-guide-tab="post">Bộ bài viết</button> và <button type="button" class="button-link" data-guide-tab="product">Bộ sản phẩm</button>.</p>
            <h3>Mẫu khác</h3>
            <div class="pg-guide-prompts">
                <?php foreach ($prompts['image'] as $prompt) {
                    $this->render_guide_prompt($prompt, $can_fill);
                } ?>
            </div>
        </div>

        <?php $panel('audio'); ?>
            <h3>Giọng đọc bài viết</h3>
            <p>Bật <strong>"Cho phép tạo âm thanh"</strong>, rồi dán một mẫu vào ô <strong>"Prompt bối cảnh âm thanh"</strong>. Ô này chỉ chỉnh giọng, nhịp và cách đọc; nội dung đọc là chính bài viết đã bỏ HTML. Mẫu mặc định dùng được cho mọi ngành, các biến thể hợp với từng kiểu bài.</p>
            <p>Chọn giọng nam hoặc nữ ở ô <strong>"Giọng đọc"</strong>. Để "Ngẫu nhiên" thì mỗi bài có thể ra một giọng khác.</p>
            <div class="pg-guide-prompts">
                <?php foreach ($prompts['audio'] as $prompt) {
                    $this->render_guide_prompt($prompt, $can_fill);
                } ?>
            </div>
        </div>

        <?php $panel('groups'); ?>
            <h3>Prompt riêng cho từng nhóm ngành</h3>
            <p>Hai bộ prompt mặc định đã dùng được cho mọi ngành. Chỉ thêm dòng ở "Cấu hình tạo bài viết theo danh mục" khi một nhóm sản phẩm hoặc chuyên mục <mark>cần trọng tâm riêng</mark>. Đoạn bên dưới thêm được vào cả bộ bài viết lẫn bộ sản phẩm.</p>
            <ol class="pg-guide-steps">
                <li><h4>Nhập đúng tên danh mục</h4><p>Tên phải trùng với danh mục trên website: danh mục sản phẩm ở cấu hình sản phẩm, chuyên mục ở cấu hình blog.</p></li>
                <li><h4>Ghép Prompt bối cảnh</h4><p>Dán lại toàn bộ Prompt bối cảnh mặc định của chính cấu hình đó, rồi dán thêm đoạn của nhóm bên dưới vào cuối.</p></li>
                <li><h4>Dán lại hai ô bắt buộc</h4><p>Phân tích từ khóa và Viết bài. Ô khác để trống sẽ dùng mặc định.</p></li>
                <li><h4>Chọn lại thẻ heading</h4><p>Đặt "Thẻ Heading bắt đầu" là H3 cho từng dòng nếu cấu hình đang dùng H3.</p></li>
            </ol>
            <p><strong>Màu nền ảnh</strong> dán vào "Quy định về bối cảnh, vật phẩm và nhân vật khi tạo ảnh" ở "Cấu hình tạo hình ảnh trong bài viết theo danh mục", cùng với mẫu ảnh trong bài. Không ghi thì AI tự chọn tông theo ngành hàng của từng bài. Khi ghi màu nền, mọi bài của nhóm sẽ theo đúng màu đó.</p>
            <?php foreach ($prompts['groups'] as $group) : ?>
                <h3><?php echo esc_html($group['title']); ?></h3>
                <div class="pg-guide-prompts">
                    <?php foreach ($group['prompts'] as $prompt) {
                        $this->render_guide_prompt($prompt, $can_fill);
                    } ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php $panel('rewrite'); ?>
            <h3>Viết lại bài hoặc sản phẩm có sẵn</h3>
            <p>Nội dung mới được ghi vào chính bài đó, nên <mark>đường dẫn không đổi</mark>.</p>
            <ol class="pg-guide-steps">
                <li><h4>Mở danh sách</h4><p>Sản phẩm, Bài viết hoặc CPT đã khai báo trong "Nơi đăng bài".</p></li>
                <li><h4>Chọn bài cần viết</h4><p>Rê chuột vào một bài rồi bấm <strong>Viết lại bằng AI</strong> (với sản phẩm là <strong>Viết nội dung bằng AI</strong>). Nhiều bài thì tick chọn rồi dùng Thao tác hàng loạt.</p></li>
                <li><h4>Bấm "Tạo và viết ngay"</h4><p>Kiểm tra cấu hình và từ khóa trước khi bấm.</p></li>
                <li><h4>Duyệt rồi đăng</h4><p>Mở bài nháp, đọc lại và bấm <strong>Đăng lên website</strong>. Chưa ưng thì bấm <strong>Khôi phục nội dung cũ</strong>.</p></li>
            </ol>
            <h3>Bài nháp trung gian đã viết, muốn viết lại?</h3>
            <p>Mở bài trong danh sách bài của plugin. Ở khung "Viết bài tự động", chọn phần cần viết lại: <mark>nội dung, hình ảnh, meta hoặc mô tả ngắn</mark>, rồi bấm <strong>Lưu và viết lại phần đã chọn</strong>. Muốn viết lại cả bài thì bấm <strong>Viết lại từ đầu</strong> ngay trong danh sách. Bản cũ nằm trong <mark>Bản sửa đổi</mark> của bài, và bài đang hiển thị trên website chỉ đổi khi bạn bấm "Đăng lên website".</p>
            <h3>Phần nào được giữ, phần nào thay đổi?</h3>
            <div class="pg-guide-scroll">
                <table class="pg-guide-table">
                    <thead><tr><th scope="col">Phần</th><th scope="col">Khi viết lại</th></tr></thead>
                    <tbody>
                        <tr><th scope="row">Tiêu đề bài, đường dẫn, giá, SKU, danh mục, ảnh đại diện</th><td><span class="pg-guide-badge is-keep">Giữ nguyên</span> trong mọi trường hợp</td></tr>
                        <tr><th scope="row">Từ khóa</th><td><span class="pg-guide-badge is-keep">Giữ nguyên</span> từ khóa Rank Math đã nhập. Chưa có thì dùng tiêu đề</td></tr>
                        <tr><th scope="row">Tiêu đề SEO</th><td><span class="pg-guide-badge">Tùy chọn</span> Giữ nếu tick "Giữ tiêu đề SEO đang có"</td></tr>
                        <tr><th scope="row">Nội dung, mô tả ngắn, mô tả SEO</th><td><span class="pg-guide-badge is-change">Được thay</span> Bản cũ được sao lưu trong bài nháp</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="pg-guide-note">
                <h4>Lưu ý</h4>
                <ul>
                    <li><strong>Đừng xóa bài nháp</strong> nếu còn muốn khôi phục.</li>
                    <li>Trang chủ, giỏ hàng, thanh toán và trang dựng bằng UX Builder hoặc Elementor không viết lại được vì sẽ mất bố cục.</li>
                </ul>
            </div>
        </div>

        <?php $panel('errors'); ?>
            <h3>Lỗi thường gặp và cách xử lý</h3>
            <dl class="pg-guide-rows">
                <div><dt>Mô tả sản phẩm giống bài blog, hoặc bài blog giống trang bán hàng</dt><dd>Cấu hình đang dùng sai bộ prompt, hoặc một cấu hình dùng chung cho cả hai loại. <strong>Tách thành 2 cấu hình</strong> như ở mục "Bắt đầu".</dd></div>
                <div><dt>Bài và ảnh không ra đúng sản phẩm</dt><dd>Bài được tạo chỉ từ từ khóa nên AI không có thông số và ảnh thật. <strong>Chọn sản phẩm ở "Sản phẩm có sẵn"</strong>, hoặc ghi thông số vào Outline và dán link ảnh thật vào "Hình ảnh".</dd></div>
                <div><dt>Bài có câu "thông tin chưa được cung cấp"</dt><dd>Sản phẩm thiếu thông số. <strong>Nhập thêm thuộc tính cho sản phẩm</strong> và dùng mẫu Prompt bối cảnh của bộ sản phẩm, trong đó có phần "Khi thiếu dữ liệu".</dd></div>
                <div><dt>Bài có thông số sai hoặc tự đoán</dt><dd><strong>Kiểm tra lại dữ liệu sản phẩm</strong>, rồi dùng đủ ba mẫu: Bối cảnh, Kiểm tra, đánh giá và Kiểm tra chất lượng nội dung. Vẫn cần đọc lại trước khi đăng.</dd></div>
                <div><dt>Bảng thông số trống hoặc chưa chia nhóm</dt><dd>Plugin chỉ ghi thông số có trong Outline hoặc sản phẩm. <strong>Ghi thông số vào Outline</strong> rồi viết lại phần Bảng thông số. Bảng chỉ chia nhóm khi sản phẩm có danh mục.</dd></div>
                <div><dt>Bài viết xong nhưng không có checklist</dt><dd>AI trả kết quả sai định dạng, hoặc ô "Prompt danh sách kiểm tra chất lượng nội dung" của cấu hình đang trống. <strong>Mở bài, bấm "Chấm checklist"</strong> ở khung Check List Result.</dd></div>
                <div><dt>Meta dài hoặc ngắn hơn yêu cầu</dt><dd>Plugin đọc giới hạn ngay trong prompt. <strong>Ghi rõ dạng "50 đến 60 ký tự"</strong> dưới tên phần tương ứng. Khung Đăng của bài cho biết độ dài từng phần; phần nào lệch thì viết lại riêng phần đó.</dd></div>
                <div><dt>Ảnh nào cũng cùng một màu</dt><dd>Các ảnh trong <em>cùng một bài</em> cố ý dùng chung một tông cho đồng bộ; bài khác sẽ có tông khác. Nếu mọi bài đều cùng màu thì ô "Quy định về bối cảnh, vật phẩm và nhân vật khi tạo ảnh" đang ghi màu nền: <strong>xóa màu nền hoặc bối cảnh</strong> trong ô đó.</dd></div>
                <div><dt>Chữ trên ảnh sai dấu hoặc vỡ</dt><dd>Kiểu ảnh đang là Infographic. <strong>Đổi sang "Ảnh sản phẩm, plugin in chữ lên ảnh"</strong>.</dd></div>
                <div><dt>Ảnh không có chữ dù đã chọn kiểu in chữ</dt><dd>Nội dung đoạn đó quá ngắn, hoặc hosting thiếu thư viện GD có FreeType. <strong>Khung "Test tạo ảnh"</strong> sẽ báo lý do.</dd></div>
                <div><dt>Chữ chạm vào sản phẩm, sản phẩm bị vẽ sai</dt><dd><strong>Tạo lại ảnh đó</strong>, hoặc dùng ảnh sản phẩm thật.</dd></div>
                <div><dt>Bài đứng lâu ở một bước</dt><dd>Key free thường bị giới hạn lượt gọi, <strong>plugin sẽ tự thử lại sau ít phút</strong>. Trên localhost, hàng đợi chỉ chạy khi có người mở website. Quá 15 phút không đổi thì xem cột trạng thái ở Danh sách API và nhật ký lỗi PHP.</dd></div>
                <div><dt>Bài không có mục Nguồn tham khảo</dt><dd>Kiểm tra key Tavily và hai nút <strong>"Tra nguồn bằng Tavily trước khi viết"</strong>, <strong>"Hiện mục Nguồn tham khảo cuối bài"</strong>. Trang nằm ở ô "Trang dùng nhưng không ghi nguồn" không được liệt kê.</dd></div>
                <div><dt>Không bấm được "Điền vào ô"</dt><dd>Ô đó đang ẩn. <strong>Bật nút cho phép của tính năng tương ứng</strong>, rồi mở lại hướng dẫn. Mẫu của CPT cần có dòng CPT đó trong "Nơi đăng bài".</dd></div>
            </dl>
        </div>
    </div>
    </div>
</dialog>
