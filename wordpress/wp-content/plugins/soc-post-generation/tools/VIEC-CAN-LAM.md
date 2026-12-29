# Việc cần làm tiếp cho plugin soc-post-generation

Ghi ngày 29/12/2026, để làm tiếp trên máy khác. Đọc `AGENTS.md` ở gốc repo trước khi bắt đầu.

## Nguyên tắc đã chốt

- Plugin bán cho nhiều website, mọi lĩnh vực: quy tắc trong code phải dùng chung được, không viết riêng cho một bài.
- Ưu tiên viết tự nhiên hơn mật độ từ khoá. Viết đủ độ dài trong một lần (600–900 hoặc 1.200–1.700 từ). Câu trả lời FAQ 20–35 từ.
- Sửa luồng nào cũng phải áp dụng cho cả 4 lựa chọn AI (`auto`, `split`, `gemini`, `agnes`). "Chỉ Agnes" không bao giờ gọi Gemini.
- Tạm thời chỉ chạy thử bằng Agnes. Phần Gemini vẫn sửa theo nhưng phải nói rõ là chưa chạy thử.
- Sửa vào quy tắc đang có, không chồng thêm quy tắc mâu thuẫn.

## Tình trạng ngày 29/12/2026

Đã có trong code:

- So đủ ngày tháng của trang nguồn với ngày ban hành văn bản mới nhất (`leading_law`, `before_law`). Có danh sách giấy tờ mới thì bỏ danh sách cũ (`prefer_new_papers`).
- So câu rút gọn với câu gốc và sửa chỗ lệch (`faithful_facts`).
- Ghi rõ mốc áp dụng cho loại nào (`same_scope`, `add_level_scope`).
- Bỏ trang viết riêng cho thủ tục hoặc loại khác (`drop_other_pages`).
- Dùng lại câu đã hỏi AI trong cùng lượt chạy (`ask_once`).
- `tools/viet-bai-thu.php` tự vẽ ảnh khi cấu hình bật tạo ảnh.

Ảnh của #1873, #1874, #1875 đã dựng lại theo mẫu 1600×900 có ảnh chụp và chữ, dùng key của #1578.

Bài thử gần nhất, đều bằng Agnes, trên site local của máy cũ:

| Bài | Từ khoá | Thời gian | Lượt gọi model chữ |
|---|---|---|---|
| #1866 | thủ tục đổi giấy phép lái xe | 1.050 giây | 249 |
| #1873 | cách vệ sinh máy giặt cửa trước | 1.073 giây | 270 |
| #1874 | nên mua laptop ram 16gb hay 32gb | 1.096 giây | 278 |
| #1875 | bao lâu nên thay bàn chải đánh răng | 1.189 giây | 289 |

ChatGPT chấm #1866 được 76 và 74 điểm. Các bài bằng lái đều quanh 72–78 dù lỗi khác nhau, nên điểm này không đủ nhạy để đo từng lần sửa. Ba bài sau chưa chấm.

## Cần sửa, theo thứ tự ưu tiên

### 1. Giảm số câu hỏi AI ở khâu tra nguồn

- Hiện trạng: 250–290 lượt mỗi bài, riêng khâu tra nguồn 460–525 giây. Một khoá Agnes free ước tính khoảng 500 lượt/ngày (Agnes không công bố), tức chỉ khoảng 2 bài.
- Hướng làm: đếm lượt gọi theo từng bước để biết bước nào tốn nhất; gộp các câu hỏi về cùng một dữ kiện vào một lượt; bỏ hẳn dữ kiện chắc chắn không dùng trước khi chấm.
- Lưu ý: `viet-bai-thu.php` đếm thiếu các câu gửi cùng lúc (báo khoảng 70). Đếm đúng bằng số dòng `status=200` trong log.
- Kiểm tra: số lượt và thời gian giảm, các dữ kiện quan trọng của bài cũ vẫn còn.

### 2. Chặn trang "đề xuất", "dự thảo", "lấy ý kiến"

- Lỗi gặp: #1866 lấy trang có tiêu đề "Đề xuất mới nhất của Bộ Công an…" làm quy định, viết "quá hạn dưới 1 tháng do ốm đau cần giấy xác nhận".
- Hướng làm: trang có tiêu đề nói về đề xuất hoặc dự thảo thì không dùng làm căn cứ, trừ khi chủ đề hỏi chính bản đề xuất đó.

### 3. Con số thống nhất trong cả bài

- Lỗi gặp: #1875 chỗ ghi thay sau 2–3 tháng, chỗ ghi khoảng 3 tháng. Mô tả SEO hứa 4 dấu hiệu nhưng bài kê 3. Chú thích ảnh ghi "Bốn bước" trong khi bài có 5 bước.
- Hướng làm: khi các nguồn lệch nhau, chốt một mức chính trước khi viết rồi dùng ở mọi chỗ. Tạo mô tả SEO và chú thích ảnh từ bài đã sửa xong, đối chiếu số lượng mục.

### 4. Giữ cảnh báo an toàn

- Lỗi gặp: #1873 mất cảnh báo không trộn giấm với thuốc tẩy clo, trong khi bài cũ #1693 có. Dữ kiện tra được lần này cũng không có câu cảnh báo đó.
- Hướng làm: bài hướng dẫn có hoá chất, điện, nhiệt hoặc thuốc thì phải tra riêng câu về rủi ro và giữ lại khi lọc.

### 5. Giữ đủ điều kiện của ưu đãi

- Lỗi gặp: #1866 nói miễn phí 0 đồng nhưng thiếu điều kiện định danh mức 2 và 5 loại giấy tờ. Câu nêu đủ điều kiện đã bị lọc mất.
- Lỗi cùng loại: các mốc quá hạn không ghi là cho ô tô, vì những trang được chọn đều không ghi.

### 6. Câu chữ

- "gio cao su" thay vì "gioăng cao su", lặp nhiều lần (#1873), nghi do bước dịch nguồn tiếng Anh.
- Chép nguyên "điểm c khoản 1 của điều này" (#1866). Người đọc không biết "điều này" là điều nào.
- Bước làm không hợp lý: bảo rút phích điện rồi lại chạy máy (#1873). Bước bộ lọc không nói cách tháo.
- Tiêu đề tự thu hẹp từ khoá thành "cho nhu cầu văn phòng" (#1874), một ý lặp ở nhiều mục.

### 7. Ảnh

- Plugin cần Imagick để thu nhỏ ảnh và đọc màu trước khi gửi HTML lên API dựng ảnh. Thiếu Imagick thì ảnh ra chỉ có chữ, không báo lỗi. Cần làm được bằng GD (`blog_photo_uri`, `blog_photo_hue`, `render_blog_template` trong `includes/blog-template-trait.php`).
- Không dựng được mẫu (thiếu key API render) thì plugin chèn ảnh nền thô, nhiều ảnh khổ dọc 9:16 dù cấu hình đặt 16:9. Cần giữ đúng khổ đã đặt và báo cho người dùng biết là thiếu key.
- Khoảng số bị ngắt dòng giữa chừng: "1-" ở dòng trên, "2 tháng" ở dòng dưới (#1873, #1875). Cần giữ khoảng số trên cùng một dòng.
- Chữ trong ảnh so sánh Nên/Không nên bị hiểu ngược ý: #1874 ghi "Nên: Chọn RAM 16GB hàn chết". Lỗi con số lệch (mục 3) và chữ "gio cao su" (mục 6) cũng vào ảnh.
- Ảnh thứ 5 của #1873 được lưu nhiều bản, mã ảnh ghi trong thông tin bài (#1892) khác ảnh nằm trong bài (#1890). Chưa rõ nguyên nhân, cần kiểm tra vẽ trùng.
- Ảnh nền không khớp ý: chú thích "RAM hàn cứng" nhưng ảnh vẽ thanh RAM tháo rời.

## Chuẩn bị trên máy mới

- Database không nằm trong git. Cấu hình THỬ (chỉ Agnes) nhập bằng `php tools/cau-hinh-thu.php --nhap`, đủ prompt và thiết lập, không kèm API key. Chạy không có `--nhap` để xem trước.
- Key Agnes và key render phải nhập tay trong trang quản trị. Bài thử cũ không mang theo.
- Chỉnh prompt trong database xong thì chạy `php tools/cau-hinh-thu.php --xuat` rồi commit `cau-hinh-thu.json`, nếu không máy khác vẫn dùng bản cũ.
- Nhập "Key API render HTML" trong cấu hình nếu muốn ảnh có chữ. Trên máy cũ key có ở cấu hình #1578, cấu hình THỬ #1674 còn trống.
- Bật Imagick cho PHP (kiểm tra bằng `php -m`), nếu chưa sửa sang GD. Máy cũ đã cài bản 3.8.1 từ windows.php.net.
- Viết đợt bài mới: đổi `BATCH` và `KEYWORDS` trong `viet-bai-thu.php`, chạy `--agnes --tao` rồi `--agnes --chay ID`.

## Chưa được duyệt

- Deploy lên production.
- Chép prompt đã chỉnh trong cấu hình THỬ sang `includes/guide-prompts.php`.
