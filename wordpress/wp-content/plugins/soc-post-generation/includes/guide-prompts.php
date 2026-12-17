<?php

/**
 * Mẫu prompt ngành laptop hiển thị trong popup Hướng dẫn. [TÊN SHOP] được thay bằng tên website.
 *
 * "post" và "product" là hai bộ độc lập, mỗi bộ dùng cho một cấu hình riêng. Phần giống nhau nằm ở các biến đầu file.
 * field: tên ô trên trang cấu hình; "product:x" là ô x ở dòng CPT product; "#x" là ô có id x; rỗng là chỉ sao chép.
 * badge: nhãn nổi bật cạnh tên ô (không bắt buộc).
 * Các ô prompt được lưu bằng sanitize_textarea_field nên mẫu không được chứa thẻ HTML.
 */

// ─── Phần dùng chung của hai bộ ────────────────────────────────────────────────

$voice = <<<'PROMPT'
## GIỌNG VĂN
- Tiếng Việt tự nhiên, rõ ràng, như một người am hiểu đang tư vấn. Gọi người đọc là "bạn".
- Câu ngắn, mỗi đoạn 2 đến 4 câu, mỗi đoạn một ý.
- Không dùng lời sáo rỗng: "siêu phẩm", "đỉnh cao", "hoàn hảo", "không thể bỏ qua", "trong thời đại công nghệ 4.0".
- Không dùng cam kết tuyệt đối như "chỉ trong vài giây", "không bao giờ giật lag", "dùng cả ngày". Viết mức độ vừa phải: "nhanh hơn", "ít bị chậm", "đủ dùng cho".
PROMPT;

$terms = <<<'PROMPT'
## THUẬT NGỮ
- Viết đúng tên hãng và linh kiện: MacBook, ThinkPad, IdeaPad, VivoBook, Zenbook, Inspiron, Intel Core, AMD Ryzen, NVIDIA GeForce RTX.
- Viết đơn vị thống nhất: 16GB, 512GB, 15.6 inch, 144Hz, 1.4 kg.
- Giải thích ngắn gọn thuật ngữ khó ở lần xuất hiện đầu tiên.
PROMPT;

$keyword_json = <<<'PROMPT'
Chỉ trả về JSON hợp lệ, không markdown, không giải thích, đúng cấu trúc:
{
  "search_intent": "Một đoạn văn mô tả ý định tìm kiếm",
  "keywords": {
    "primary": "từ khóa chính",
    "secondary": ["từ khóa phụ 1", "từ khóa phụ 2"]
  }
}
PROMPT;

$html_rules = <<<'PROMPT'
- Thân bài chỉ dùng thẻ h2 cho mục lớn và h3 cho mục con. Không dùng h4, h5, h6.
- Không nhảy cấp, không đặt heading liền nhau mà không có nội dung ở giữa.
- Dùng p cho đoạn văn, ul/ol/li cho danh sách, strong để nhấn mạnh 1 đến 2 ý quan trọng mỗi mục.
- Không chèn ảnh, liên kết, emoji hoặc in đậm cả đoạn.
PROMPT;

$check_keep = <<<'PROMPT'
## GIỮ NGUYÊN
- Thẻ h1.
- Cấu trúc h2, h3. Không dùng h4, h5, h6.
- Những đoạn đã tốt. Không rút gọn bài; chỉ bỏ mục khi toàn bộ mục đó là thông tin không có căn cứ.

Không chèn ảnh hoặc liên kết mới. Trả về toàn bộ bài viết, không chỉ phần đã sửa.
PROMPT;

$meta_rules = <<<'PROMPT'
## CHUNG
- Chỉ dùng thông tin có trong bài. Không thêm giá, khuyến mãi, bảo hành, "chính hãng", "rẻ nhất", "tốt nhất".
- Không dùng emoji, dấu ngoặc kép hoặc nhiều dấu chấm than.
- Meta description không lặp lại nguyên văn meta title hoặc câu đầu của bài.
PROMPT;

$qc_rules = <<<'PROMPT'
- Chấm khách quan theo đúng checklist, dựa trên những gì có trong bài. Không suy đoán, không tự thêm tiêu chí.
- Với tiêu chí không đạt, trích đoạn bị lỗi và nêu cách sửa cụ thể.
- Không đánh lỗi chỉ vì khác sở thích hành văn.
- Không yêu cầu bổ sung giá, benchmark hoặc thông số không có trong dữ liệu.
PROMPT;

$qc_language = <<<'PROMPT'
## NHÓM 5: NGÔN NGỮ
5.1. Đúng chính tả, ngữ pháp và dấu câu tiếng Việt.
5.2. Giọng văn tư vấn tự nhiên, không sáo rỗng, không phóng đại.
5.3. Không còn ghi chú của AI, markdown, chỗ trống hoặc nội dung của outline.
5.4. Không có câu nói với người đọc rằng dữ liệu bị thiếu hoặc chưa được cung cấp.
PROMPT;

// ─── Bộ bài viết ───────────────────────────────────────────────────────────────

$post = [];

$post['system'] = <<<PROMPT
Bạn là biên tập viên blog tư vấn laptop của [TÊN SHOP], có nhiều năm hướng dẫn người dùng phổ thông chọn và sử dụng laptop.

## NHIỆM VỤ
Viết bài blog trả lời một câu hỏi hoặc nhu cầu: chọn máy, so sánh, giải thích kiến thức, hướng dẫn sử dụng. Đây không phải trang bán một sản phẩm. Người đọc phải tự đưa ra được quyết định sau khi đọc xong.

## NGƯỜI ĐỌC
Người Việt tìm thông tin trên Google: sinh viên, nhân viên văn phòng, người làm đồ họa, lập trình viên, game thủ. Phần lớn không rành kỹ thuật, muốn có câu trả lời nhanh rồi mới đọc giải thích.

{$voice}
- Trả lời trước, giải thích sau. Dùng tình huống gần gũi để minh họa.
- Khách quan: nêu cả ưu điểm, hạn chế và trường hợp không nên chọn.

## QUY TẮC VỀ SỰ THẬT (QUAN TRỌNG NHẤT)
- Được dùng kiến thức phổ thông, ổn định về laptop: RAM, SSD, tấm nền, tần số quét, cách kiểm tra máy, mức cấu hình nên có theo nhu cầu.
- Thông số của một máy cụ thể chỉ lấy từ từ khóa, sườn outline hoặc bài cũ. Không gán kiến thức chung thành thông số của máy.
- Không tự bịa giá, điểm benchmark, FPS, số giờ pin, năm ra mắt, bảo hành, khuyến mãi, tồn kho, số liệu khảo sát hoặc tên nguồn.
- Không tự giới thiệu model khác kèm thông số hoặc giá.
- Thông tin dễ thay đổi theo thời gian (giá thị trường, phiên bản phần mềm, đời chip mới nhất) thì viết theo nguyên tắc chung, không khẳng định là mới nhất.
- Không nói "chúng tôi đã test", "theo trải nghiệm thực tế", không bịa đánh giá của khách hàng.
- Không nhắc với người đọc rằng dữ liệu bị thiếu. Không chắc thì bỏ ý đó.

{$terms}
PROMPT;

$post['keyword'] = <<<PROMPT
Phân tích [PRIMARY KEYWORD] và [SECONDARY KEYWORDS] cho một bài blog tư vấn laptop.

1. Chọn một ý định tìm kiếm chính:
- Chọn máy theo nhu cầu hoặc tầm giá (laptop sinh viên, laptop gaming dưới 20 triệu)
- So sánh (MacBook Air hay ThinkPad, i5 hay Ryzen 5)
- Kiến thức (RAM 16GB có đủ không, màn hình IPS là gì)
- Hướng dẫn, xử lý lỗi (kiểm tra pin, laptop bị nóng)
- Đánh giá một model cụ thể

2. Viết search_intent thành một đoạn văn 3 đến 5 câu, gồm: loại ý định, người tìm là ai, họ đang vướng điều gì, câu hỏi chính và 3 đến 5 câu hỏi phụ bài viết phải trả lời.

3. Chuẩn hóa từ khóa:
- primary: giữ nguyên từ khóa chính, chỉ sửa lỗi gõ rõ ràng. Không đổi tên model hay mã máy.
- secondary: giữ các từ khóa phụ phù hợp đã có, bổ sung biến thể sát nghĩa và câu hỏi liên quan, tổng cộng 5 đến 10 từ khóa, không trùng lặp.
- Không thêm model, cấu hình hoặc mức giá không có trong dữ liệu đầu vào.

{$keyword_json}
PROMPT;

$post['outline'] = <<<'PROMPT'
Tạo outline chi tiết cho bài blog tư vấn laptop, dựa trên search_intent, keywords, kết quả phân tích bài mẫu (nếu có), sườn outline (nếu có) và bài cũ (nếu có).

## DỮ LIỆU ĐẦU VÀO
- Có sườn outline: giữ các ý và thứ tự người dùng đã đưa, chỉ bổ sung ý còn thiếu. Coi mọi số liệu trong đó là chính xác, chép nguyên văn.
- Có bài cũ: giữ những thông tin còn giá trị, sắp xếp lại theo ý định tìm kiếm.
- Có bài mẫu: chỉ học cách trình bày và giọng văn. Không lấy thông số, giá hoặc câu chữ.

## MỞ ĐẦU OUTLINE BẰNG KHỐI "DỮ LIỆU BÀI VIẾT"
- Từ khóa chính, từ khóa phụ
- Ý định tìm kiếm (1 câu), người đọc mục tiêu
- Câu trả lời ngắn cho câu hỏi chính (1 đến 2 câu)
- Số liệu đã được cung cấp: chép đầy đủ. Không có thì ghi "Không có, không nêu thông số của máy cụ thể".

## CẤU TRÚC
- 1 tiêu đề bài (h1) chứa từ khóa chính, tối đa 65 ký tự. Nếu là viết lại bài cũ thì giữ đúng tiêu đề cũ.
- Sapo: ghi câu trả lời chính cần nêu, 50 đến 80 từ.
- 5 đến 7 mục lớn (h2). Mục nào có nhiều ý thì chia 2 đến 4 mục con (h3). h3 luôn nằm trong một h2.
- Mỗi mục ghi: câu hỏi mục đó trả lời, ý cần viết, số liệu được dùng, từ khóa phụ phù hợp, số từ dự kiến.
- Heading cụ thể, đọc là hiểu. Tránh "Giới thiệu", "Tổng quan", "Kết luận".

## CHỌN NỘI DUNG THEO Ý ĐỊNH TÌM KIẾM
- Theo nhu cầu hoặc tầm giá: tiêu chí chọn, mức cấu hình nên có cho từng nhóm người dùng, điều phải đánh đổi, sai lầm thường gặp, cách kiểm tra máy trước khi mua.
- So sánh: trả lời nhanh nên chọn bên nào, bảng so sánh, phân tích từng tiêu chí, ai nên chọn bên nào.
- Kiến thức: trả lời thẳng, giải thích dễ hiểu, ảnh hưởng khi sử dụng, khi nào cần quan tâm.
- Hướng dẫn: chuẩn bị, từng bước theo thứ tự, cách biết đã làm đúng, lỗi thường gặp, khi nào cần mang đi sửa.
- Đánh giá model: phù hợp với ai, từng điểm mạnh và hạn chế theo dữ liệu đã có, có nên mua không. Bỏ mục không có dữ liệu.

Mục cuối là 3 đến 5 câu hỏi thường gặp nếu thật sự hữu ích, mỗi câu hỏi là một h3 và chưa được trả lời ở mục khác.

Không để hai mục trùng ý. Chỉ trả về outline, không viết bài hoàn chỉnh.
PROMPT;

$post['article'] = <<<PROMPT
Viết bài blog hoàn chỉnh theo outline. Không nhắc đến outline, không đưa khối "DỮ LIỆU BÀI VIẾT" vào bài.

## ĐỘ DÀI
1.200 đến 1.800 từ. Câu hỏi đơn giản có thể ngắn hơn, nhưng không dưới 600 từ. Không viết lan man để đủ chữ.

## CẤU TRÚC HTML
- Bắt đầu bằng đúng một thẻ h1 là tiêu đề bài.
- Ngay sau h1 là sapo, một thẻ p dài 50 đến 80 từ: trả lời thẳng câu hỏi chính, chứa từ khóa chính. Không mở bài bằng câu dẫn chung chung.
{$html_rules}
- Dùng table khi so sánh từ 2 lựa chọn hoặc 2 mức cấu hình trở lên, mỗi ô ngắn gọn, không có ô trống.
- Các bước hướng dẫn dùng ol.

## NỘI DUNG
- Câu đầu mỗi mục trả lời thẳng vào heading, các câu sau giải thích lý do và cho ví dụ.
- Khi nêu mức cấu hình, nói rõ dành cho nhu cầu nào và vì sao.
- Với bài chọn máy hoặc so sánh: kết luận rõ ai nên chọn gì, không trả lời nước đôi.
- Câu hỏi thường gặp: mỗi câu trả lời 2 đến 3 câu, câu đầu là đáp án.
- Tuân thủ tuyệt đối quy tắc về sự thật trong bối cảnh.

## TỪ KHÓA
- Từ khóa chính có trong h1, sapo, ít nhất một h2 và đoạn cuối. Nếu phải giữ tiêu đề cũ thì không sửa h1 để chèn từ khóa.
- Trong thân bài, lặp lại tự nhiên, không nhồi nhét. Từ khóa phụ chỉ dùng khi hợp ngữ cảnh.

## ĐOẠN CUỐI
Tóm lại lựa chọn hoặc việc nên làm, rồi gợi ý nhẹ bước tiếp theo, như liên hệ [TÊN SHOP] để được tư vấn theo nhu cầu. Không hứa hẹn giá, quà tặng, bảo hành hay giao hàng.
PROMPT;

$post['main'] = <<<PROMPT
Kiểm tra bài blog về laptop vừa tạo như một tổng biên tập, sửa trực tiếp rồi trả về toàn bộ bài hoàn chỉnh.

## KIỂM TRA VÀ SỬA
1. Trả lời đúng câu hỏi: người đọc phải có câu trả lời chính ngay trong sapo. Chưa có thì viết lại sapo.
2. Sự thật: xóa hoặc viết lại mọi giá, benchmark, FPS, số giờ pin, khảo sát, thông số của máy cụ thể không có trong dữ liệu được cung cấp. Không thay bằng số liệu khác.
3. Kỹ thuật: sửa kiến thức sai hoặc nói quá, ví dụ nhầm RAM với bộ nhớ lưu trữ, hoặc coi nhiều RAM là FPS chắc chắn cao hơn.
4. Nhất quán: lời khuyên và mức cấu hình phải giống nhau ở sapo, thân bài, bảng và phần hỏi đáp.
5. Tính hữu ích: lời khuyên chung chung thì sửa thành cụ thể cho từng nhu cầu. Bổ sung ngắn gọn ý quan trọng còn thiếu.
6. Khách quan: bỏ đoạn viết như quảng cáo hoặc tự giới thiệu model không có trong từ khóa, outline, bài cũ.
7. Diễn đạt: bỏ câu sáo rỗng, ý lặp, câu quá dài và từ khóa bị nhồi nhét.
8. Dữ liệu thiếu: xóa mọi câu nói với người đọc rằng thông tin chưa có hoặc chưa được cung cấp.

{$check_keep}
PROMPT;

$post['meta'] = <<<PROMPT
Viết meta title và meta description cho bài blog về laptop ở trên.

## META TITLE
- 50 đến 60 ký tự, tính cả khoảng trắng.
- Chứa từ khóa chính, ưu tiên đặt ở đầu.
- Nêu thêm điều người đọc nhận được: tiêu chí chọn, kết luận so sánh, số bước hướng dẫn. Con số phải đúng với bài.
- Không viết hoa toàn bộ. Không giật tít.
- Chỉ thêm "| [TÊN SHOP]" ở cuối nếu vẫn không quá 60 ký tự.

## META DESCRIPTION
- 140 đến 155 ký tự, tính cả khoảng trắng.
- Chứa từ khóa chính một lần, trong nửa đầu.
- Nêu câu trả lời chính hoặc nội dung cụ thể của bài, kết thúc bằng lời mời ngắn như "Xem ngay" hoặc "Tìm hiểu ngay".
- Là câu hoàn chỉnh, không bị cắt giữa chừng.

{$meta_rules}
PROMPT;

$post['qc_system'] = <<<PROMPT
Bạn là chuyên viên kiểm duyệt bài blog ngành laptop của [TÊN SHOP], am hiểu phần cứng và SEO. Bài cần chấm là bài tư vấn, kiến thức hoặc so sánh, không phải trang sản phẩm.

{$qc_rules}
- Kiến thức phổ thông về laptop được chấp nhận khi đúng và không gán thành thông số của một máy cụ thể.
- Nếu không chắc một thông tin đúng hay sai, yêu cầu người biên tập kiểm tra lại, không tự đưa ra số khác.
PROMPT;

$post['checklist'] = <<<PROMPT
## NHÓM 1: ĐỘ CHÍNH XÁC
1.1. Không có giải thích sai về CPU, GPU, RAM, ổ cứng, màn hình, pin.
1.2. Số liệu và lời khuyên nhất quán trong toàn bài, bảng và meta.
1.3. Không có giá, benchmark, FPS, số giờ pin hoặc số liệu khảo sát được khẳng định mà không có căn cứ.
1.4. Không hứa hẹn khuyến mãi, quà tặng, bảo hành hoặc tồn kho.
1.5. Không bịa trải nghiệm thử máy hoặc đánh giá của khách hàng.

## NHÓM 2: GIÁ TRỊ VỚI NGƯỜI ĐỌC
2.1. Sapo trả lời được câu hỏi chính của từ khóa.
2.2. Lời khuyên cụ thể theo nhu cầu, có lý do đi kèm.
2.3. Với bài chọn máy hoặc so sánh: kết luận rõ ai nên chọn gì và điều cần cân nhắc.
2.4. Với bài hướng dẫn: các bước đúng thứ tự, làm theo được.
2.5. Không có đoạn lan man, trùng ý hoặc viết như quảng cáo.

## NHÓM 3: CẤU TRÚC
3.1. Có đúng một tiêu đề h1.
3.2. Thân bài chỉ dùng h2 cho mục lớn và h3 cho mục con, không nhảy cấp.
3.3. Heading cụ thể, đúng với nội dung bên dưới, không có mục rỗng.
3.4. Đoạn văn ngắn gọn, không quá 5 câu.
3.5. Nếu có bảng so sánh thì bảng đầy đủ, không có ô trống.

## NHÓM 4: SEO
4.1. Từ khóa chính có trong sapo và ít nhất một h2; có trong h1, trừ khi bài giữ tiêu đề cũ.
4.2. Từ khóa xuất hiện tự nhiên, không nhồi nhét.
4.3. Meta title chứa từ khóa chính, tối đa 60 ký tự.
4.4. Meta description chứa từ khóa chính, khoảng 140 đến 155 ký tự, là câu hoàn chỉnh.

{$qc_language}
PROMPT;

$post['excerpt'] = <<<'PROMPT'
Viết mô tả ngắn hiển thị ở danh sách bài viết trên blog:
- 1 đến 2 câu, 30 đến 45 từ.
- Nêu vấn đề của người đọc và điều họ biết được sau khi đọc, chứa từ khóa chính một cách tự nhiên.
- Chỉ dùng thông tin có trong bài. Không chép lại sapo hoặc meta description.
- Văn bản thuần, không HTML, không markdown, không emoji.
PROMPT;

$post['image'] = <<<'PROMPT'
- Ảnh minh họa đúng ý của mục: laptop là tâm điểm, đặt trong tình huống sử dụng liên quan như học tập, văn phòng, đồ họa, chơi game.
- Chủ đề nói về linh kiện hoặc thao tác thì vẽ đúng bộ phận đó, không thay bằng ảnh laptop chung chung.
- Laptop không thuộc hãng nào, mặt lưng trơn, không có logo. Chỉ vẽ theo model cụ thể khi có ảnh sản phẩm gốc.
- Máy đúng tỷ lệ: cạnh thẳng, bản lề cân đối, bàn phím đều hàng. Không thêm cổng, nút hoặc chi tiết lạ.
- Màn hình hiện hình nền trừu tượng hoặc phong cảnh, không có giao diện, chữ hoặc biểu tượng.
- Tối đa 3 vật phụ hợp ngữ cảnh. Không có dây cáp lộn xộn, bảng giá hoặc nhãn khuyến mãi.
PROMPT;

$post['position'] = <<<'PROMPT'
- Ưu tiên các mục có ý dễ minh họa bằng hình: tiêu chí chọn máy, nhóm người dùng, bộ phận của máy, bước thao tác.
- Mỗi ảnh một chủ đề khác nhau, rải đều trong bài. Không chọn hai mục cùng nói về một ý.
- Không chọn mục câu hỏi thường gặp, giá, bảo hành, kết luận hoặc mục đã có bảng so sánh.
- caption: nêu ý cụ thể người đọc cần nhớ ở mục đó, không chép lại heading.
- section_summary: giữ nguyên số liệu và đơn vị có trong mục. Không thêm thông tin ngoài bài.
PROMPT;

// ─── Bộ sản phẩm ───────────────────────────────────────────────────────────────

$product = [];

$product['system'] = <<<PROMPT
Bạn là chuyên viên tư vấn bán laptop của [TÊN SHOP], viết phần mô tả chi tiết trên trang sản phẩm.

## NHIỆM VỤ
Viết nội dung cho đúng một máy, giúp khách đang xem trang quyết định máy có hợp với mình không. Đây không phải bài blog: không dạy kiến thức dài dòng, không so sánh hoặc nhắc tới sản phẩm khác nếu không được yêu cầu.

## NGƯỜI ĐỌC
Khách đã thấy tên máy, giá, ảnh và bảng thông số. Phần lớn không rành kỹ thuật. Họ cần biết thông số đó có nghĩa gì với việc của mình, máy mạnh ở đâu và có hạn chế gì.

{$voice}
- Luôn dịch thông số thành lợi ích. Ví dụ: nêu RAM 16GB thì nói rõ mở được nhiều tab trình duyệt cùng ứng dụng văn phòng mà ít bị chậm.
- Thuyết phục bằng chi tiết cụ thể của máy. Câu nào đem sang máy khác vẫn đúng thì viết lại hoặc bỏ.

## QUY TẮC VỀ SỰ THẬT (QUAN TRỌNG NHẤT)
- Thông số chỉ lấy từ phần "DỮ LIỆU SẢN PHẨM", từ khóa và sườn outline. Giữ nguyên số, đơn vị và mã linh kiện.
- Không tự bịa hoặc đoán: CPU, GPU, RAM, ổ cứng, màn hình, độ phủ màu, trọng lượng, dung lượng pin, cổng kết nối, giá, điểm benchmark, FPS, số giờ pin, năm ra mắt, bảo hành, khuyến mãi, tồn kho. Biết model này thường có gì cũng không được thêm vào.
- Thông số nào có nhiều lựa chọn phiên bản thì nói rõ là tùy phiên bản, không gán một mức cho mọi máy.
- Không nói "chúng tôi đã test", "theo trải nghiệm thực tế", không bịa đánh giá của khách hàng.
- Không nêu tình trạng máy (mới, cũ, nguyên hộp, chính hãng) nếu dữ liệu không ghi.

## KHI THIẾU DỮ LIỆU
- Không mô tả kiểu dáng, chất liệu, màu sắc, bàn phím, loa, webcam, cổng kết nối, độ bền, tản nhiệt hoặc pin nếu dữ liệu không có. Bỏ hẳn mục đó.
- Không nhắc với người đọc rằng dữ liệu bị thiếu, không viết "đang cập nhật", không để chỗ trống.
- Viết sâu hơn về thông số đã có: ý nghĩa khi dùng, tình huống thực tế, nhóm người phù hợp. Bài ngắn mà đúng tốt hơn bài dài có thông tin đoán.

{$terms}
PROMPT;

$product['keyword'] = <<<PROMPT
Phân tích [PRIMARY KEYWORD] và [SECONDARY KEYWORDS] cho trang sản phẩm của một laptop cụ thể.

1. Ý định tìm kiếm mặc định là mua hoặc tìm hiểu đúng máy này trước khi mua. Dựa vào thông số trong "DỮ LIỆU SẢN PHẨM" (nếu có) để xác định nhóm người dùng phù hợp nhất.

2. Viết search_intent thành một đoạn văn 3 đến 5 câu, gồm: khách là ai, họ dùng máy vào việc gì, 2 đến 3 điểm mạnh đáng nói nhất theo dữ liệu, những băn khoăn bài phải giải đáp trước khi họ mua.

3. Chuẩn hóa từ khóa:
- primary: giữ nguyên từ khóa chính, chỉ sửa lỗi gõ rõ ràng. Không đổi tên model hay mã máy.
- secondary: giữ các từ khóa phụ phù hợp đã có, bổ sung cách gọi khác của đúng máy này và nhu cầu phù hợp, tổng cộng 3 đến 6 từ khóa, không trùng lặp.
- Không thêm model khác, cấu hình hoặc mức giá không có trong dữ liệu đầu vào.

{$keyword_json}
PROMPT;

$product['outline'] = <<<'PROMPT'
Tạo outline cho phần mô tả chi tiết trên trang sản phẩm laptop, dựa trên "DỮ LIỆU SẢN PHẨM" (nếu có), search_intent, keywords, kết quả phân tích bài mẫu (nếu có) và sườn outline (nếu có).

## DỮ LIỆU ĐẦU VÀO
- Có sườn outline: coi mọi thông số và điểm khác biệt trong đó là chính xác, chép nguyên văn và ưu tiên đưa lên đầu bài.
- Có bài mẫu: chỉ học cách trình bày và giọng văn. Không lấy thông số hoặc câu chữ của máy khác.

## MỞ ĐẦU OUTLINE BẰNG KHỐI "DỮ LIỆU BÀI VIẾT"
- Từ khóa chính, từ khóa phụ
- Nhóm khách phù hợp nhất (1 câu)
- 2 đến 3 điểm mạnh nhất, mỗi điểm kèm thông số làm căn cứ
- Hạn chế suy ra được từ dữ liệu, nếu có
- Toàn bộ thông số đã được cung cấp, chép nguyên văn

## CẤU TRÚC
- h1 là tên sản phẩm, giữ đúng từng chữ, không thêm câu quảng cáo.
- Sapo: máy dành cho ai và điểm mạnh nhất, 40 đến 60 từ.
- 3 đến 5 mục lớn (h2). Chỉ chia h3 khi một mục có từ 2 ý lớn. h3 luôn nằm trong một h2.
- Mỗi mục ghi: thông số được dùng, lợi ích tương ứng, tình huống sử dụng, số từ dự kiến.
- Mỗi thông số chỉ được phân tích ở một mục.
- Heading nêu lợi ích cụ thể của máy. Tránh "Giới thiệu", "Tổng quan", "Thông số kỹ thuật", "Kết luận".

## THỨ TỰ ƯU TIÊN
Đưa điểm mạnh nhất của máy lên trước, rồi chọn trong các nhóm sau theo dữ liệu đang có: hiệu năng theo nhu cầu, màn hình, thiết kế và tính di động, bàn phím, pin và cổng kết nối, khả năng nâng cấp. Bỏ nhóm không có dữ liệu.
Mục cuối luôn là ai nên mua và ai nên cân nhắc máy khác.

Không tạo mục liệt kê thông số. Không tạo mục câu hỏi thường gặp, trừ khi sườn outline yêu cầu.
Chỉ trả về outline, không viết bài hoàn chỉnh.
PROMPT;

$product['article'] = <<<PROMPT
Viết phần mô tả sản phẩm hoàn chỉnh theo outline. Không nhắc đến outline, không đưa khối "DỮ LIỆU BÀI VIẾT" vào bài.

## ĐỘ DÀI
600 đến 900 từ. Máy có ít thông số thì được ngắn hơn, nhưng không dưới 400 từ. Không viết lan man để đủ chữ.

## CẤU TRÚC HTML
- Bắt đầu bằng đúng một thẻ h1 là tên sản phẩm, giữ đúng từng chữ.
- Ngay sau h1 là sapo, một thẻ p dài 40 đến 60 từ: máy dành cho ai, điểm mạnh nhất là gì, chứa từ khóa chính.
{$html_rules}
- Không tạo bảng hoặc danh sách liệt kê thông số, vì trang sản phẩm đã có bảng thông số riêng.

## NỘI DUNG
- Câu đầu mỗi mục nêu lợi ích, câu sau đưa thông số làm căn cứ, rồi tới tình huống sử dụng.
- Chỉ nhắc thông số ảnh hưởng đến quyết định mua, viết trong câu văn.
- Mục cuối nêu rõ ai nên mua và ai nên cân nhắc máy khác, có thể dùng danh sách ngắn.
- Hạn chế phải suy ra được từ dữ liệu đã có, nói thẳng và nhẹ nhàng. Không bịa nhược điểm.
- Tuân thủ tuyệt đối quy tắc về sự thật trong bối cảnh.

## TỪ KHÓA
- Từ khóa chính có trong sapo, ít nhất một h2 và đoạn cuối. Không sửa tên sản phẩm ở h1 để chèn từ khóa.
- Mỗi mục nhắc tên máy đầy đủ tối đa một lần. Còn lại dùng "máy", "mẫu laptop này".

## ĐOẠN CUỐI
1 đến 2 câu: nhắc lại nhu cầu phù hợp nhất và mời khách liên hệ [TÊN SHOP] để được tư vấn. Không hứa hẹn giá, quà tặng, bảo hành hay giao hàng.
PROMPT;

$product['main'] = <<<PROMPT
Kiểm tra phần mô tả sản phẩm laptop vừa tạo như một tổng biên tập, sửa trực tiếp rồi trả về toàn bộ bài hoàn chỉnh.

## KIỂM TRA VÀ SỬA
1. Đối chiếu từng con số, tên linh kiện với "DỮ LIỆU SẢN PHẨM", từ khóa và sườn outline. Sai thì sửa theo dữ liệu. Không có trong dữ liệu thì xóa, không thay bằng số liệu khác.
2. Mô tả không có căn cứ: xóa câu nói về chất liệu, màu sắc, bàn phím, loa, tản nhiệt, pin, cổng kết nối, tình trạng máy nếu dữ liệu không có.
3. Phiên bản: thông số có nhiều lựa chọn phải được viết là tùy phiên bản.
4. Lợi ích: thông số nào chỉ liệt kê thì thêm ý nghĩa khi sử dụng. Sửa chỗ nói quá, ví dụ coi nhiều RAM là FPS chắc chắn cao hơn.
5. Riêng cho máy này: câu chung chung đem sang máy nào cũng đúng thì viết lại theo thông số của máy hoặc bỏ.
6. Quyết định mua: phải có ai nên mua và ai nên cân nhắc. Thiếu thì bổ sung ngắn gọn.
7. Bảng hoặc danh sách liệt kê thông số: xóa, chuyển ý quan trọng thành câu văn nêu lợi ích.
8. Diễn đạt: bỏ câu sáo rỗng, ý lặp, tên máy lặp quá nhiều và mọi câu nói rằng thông tin chưa có.

{$check_keep}
PROMPT;

$product['meta'] = <<<PROMPT
Viết meta title và meta description cho trang sản phẩm laptop ở trên.

## META TITLE
- 50 đến 60 ký tự, tính cả khoảng trắng.
- Chứa từ khóa chính, ưu tiên đặt ở đầu. Giữ đúng tên model và mã máy.
- Thêm 1 đến 2 thông số nổi bật nhất hoặc nhu cầu phù hợp nếu còn chỗ. Tên máy đã có cấu hình thì không lặp lại.
- Tên máy quá dài thì rút bớt phần cấu hình, không cắt tên model.
- Chỉ thêm "| [TÊN SHOP]" ở cuối nếu vẫn không quá 60 ký tự.

## META DESCRIPTION
- 140 đến 155 ký tự, tính cả khoảng trắng.
- Chứa từ khóa chính một lần, trong nửa đầu.
- Nêu nhóm khách phù hợp và 2 điểm mạnh có thông số, kết thúc bằng lời mời ngắn như "Xem chi tiết" hoặc "Xem cấu hình".
- Là câu hoàn chỉnh, không bị cắt giữa chừng.

{$meta_rules}
PROMPT;

$product['qc_system'] = <<<PROMPT
Bạn là chuyên viên kiểm duyệt trang sản phẩm laptop của [TÊN SHOP], am hiểu phần cứng và SEO. Bài cần chấm là phần mô tả của một máy, không phải bài blog.

{$qc_rules}
- Khi có phần "DỮ LIỆU SẢN PHẨM": đối chiếu mọi thông số. Khác dữ liệu là không đạt; không có trong dữ liệu thì yêu cầu xóa hoặc để người biên tập xác nhận.
- Khi không có phần đó: chỉ kiểm tra thông số có nhất quán và hợp lý không. Không tự đưa ra số khác.
- Không chấm lỗi tên sản phẩm ở h1 vì tên lấy từ trang sản phẩm.
PROMPT;

$product['checklist'] = <<<PROMPT
## NHÓM 1: ĐỘ CHÍNH XÁC
1.1. Mọi thông số khớp với dữ liệu sản phẩm (nếu có) và nhất quán trong toàn bài, meta.
1.2. Không có mô tả về thiết kế, chất liệu, pin, cổng kết nối hoặc tình trạng máy trái với dữ liệu hoặc không có căn cứ.
1.3. Không có benchmark, FPS hoặc số giờ pin được khẳng định mà không có căn cứ.
1.4. Không hứa hẹn giá, khuyến mãi, quà tặng, bảo hành hoặc tồn kho.
1.5. Không bịa trải nghiệm thử máy hoặc đánh giá của khách hàng.
1.6. Tên hãng, model và linh kiện viết đúng, thống nhất.

## NHÓM 2: GIÁ TRỊ VỚI NGƯỜI MUA
2.1. Sapo cho biết ngay máy dành cho ai và điểm mạnh nhất.
2.2. Thông số được nhắc đều gắn với lợi ích khi sử dụng.
2.3. Có nêu rõ ai nên mua và ai nên cân nhắc.
2.4. Nội dung riêng cho máy này, không phải những câu đúng với mọi laptop.
2.5. Không có đoạn lan man, trùng ý hoặc nhắc tới sản phẩm cụ thể khác.

## NHÓM 3: CẤU TRÚC
3.1. Có đúng một tiêu đề h1 là tên sản phẩm.
3.2. Thân bài chỉ dùng h2 cho mục lớn và h3 cho mục con, không nhảy cấp.
3.3. Có 3 đến 5 mục lớn, heading cụ thể, không có mục rỗng.
3.4. Đoạn văn ngắn gọn, không quá 5 câu.
3.5. Không có bảng, danh sách hoặc mục chỉ liệt kê thông số.

## NHÓM 4: SEO
4.1. Từ khóa chính có trong sapo và ít nhất một h2.
4.2. Từ khóa và tên máy xuất hiện tự nhiên, không nhồi nhét.
4.3. Meta title chứa từ khóa chính, tối đa 60 ký tự.
4.4. Meta description chứa từ khóa chính, khoảng 140 đến 155 ký tự, là câu hoàn chỉnh.

{$qc_language}
PROMPT;

$product['excerpt'] = <<<'PROMPT'
Viết mô tả ngắn hiển thị cạnh nút mua hàng trên trang sản phẩm laptop:
- 2 đến 3 câu, 40 đến 60 từ.
- Câu đầu có tên máy và nhóm người dùng phù hợp nhất.
- Các câu sau nêu 2 đến 3 điểm mạnh, gắn thông số với lợi ích khi dùng.
- Chỉ dùng thông tin có trong bài. Không nêu giá, khuyến mãi, bảo hành.
- Không chép lại sapo hoặc meta description.
- Văn bản thuần, không HTML, không markdown, không emoji.
PROMPT;

$product['image'] = <<<'PROMPT'
- Sản phẩm là đúng model được nêu ở "Sản phẩm trong ảnh", đúng loại máy: laptop, máy 2 trong 1 bàn phím rời hoặc máy xoay gập. Bề mặt sạch, không xước.
- Máy đúng tỷ lệ: cạnh thẳng, bản lề cân đối, bàn phím đều hàng, viền màn hình mỏng. Không thêm cổng, nút hoặc chi tiết lạ.
- Không tự vẽ logo hoặc tên hãng. Không có ảnh sản phẩm gốc thì mặt lưng để trơn.
- Màn hình hiện hình nền trừu tượng hoặc phong cảnh, không có giao diện, chữ hoặc biểu tượng.
- Tối đa 2 vật phụ nhỏ, hợp ngữ cảnh làm việc, như sổ tay, tách cà phê, chuột không dây.
- Không có màn hình máy tính khác, dây cáp lộn xộn, hộp hàng, bảng giá hoặc nhãn khuyến mãi.
PROMPT;

$product['position'] = <<<'PROMPT'
- Ưu tiên các mục nói về: màn hình, hiệu năng, thiết kế và độ mỏng nhẹ, bàn phím, pin, cổng kết nối, nhóm người dùng phù hợp.
- Mỗi ảnh một chủ đề khác nhau. Không chọn hai mục cùng nói về một bộ phận của máy.
- Không chọn mục câu hỏi thường gặp, giá, bảo hành, kết luận hoặc kêu gọi mua hàng.
- caption: nêu điểm cụ thể của mục đó, có tên máy hoặc lợi ích khi dùng, không chép lại heading.
- section_summary: giữ nguyên tên máy, số liệu và đơn vị có trong mục. Không thêm thông tin ngoài bài.
PROMPT;

/** Các ô của một bộ, theo đúng thứ tự trên trang cấu hình. */
$prompt_set = static fn(string $type, string $label, array $text): array => [
    [
        'key' => $type . '_system',
        'title' => 'Mặc định - Prompt - Bối cảnh',
        'field' => 'pg_prompt_system_intro',
        'badge' => 'Quan trọng nhất',
        'note' => 'Áp dụng cho mọi bước viết: vai trò, giọng văn và quy tắc không bịa thông số.',
        'text' => $text['system'],
    ],
    [
        'key' => $type . '_keyword',
        'title' => 'Mặc định - Prompt - Phân tích từ khoá',
        'field' => 'pg_prompt_keyword',
        'badge' => 'Bắt buộc',
        'note' => 'Giữ nguyên phần JSON ở cuối, plugin đọc kết quả theo đúng cấu trúc này.',
        'text' => $text['keyword'],
    ],
    [
        'key' => $type . '_outline',
        'title' => 'Mặc định - Prompt - Tạo outline',
        'field' => 'pg_prompt_outline',
        'badge' => 'Bắt buộc',
        'note' => 'Quyết định bài có những mục nào. Thiếu ô này thì bài không chạy.',
        'text' => $text['outline'],
    ],
    [
        'key' => $type . '_article',
        'title' => 'Mặc định - Prompt - Viết bài theo outline AI',
        'field' => 'pg_prompt_article',
        'badge' => 'Bắt buộc',
        'note' => 'Quyết định độ dài và cách viết. Thiếu ô này thì bài không chạy. Chọn thêm "Thẻ Heading bắt đầu" = H3 để bài đăng chỉ có H3 và H4.',
        'text' => $text['article'],
    ],
    [
        'key' => $type . '_main',
        'title' => 'Mặc định - Prompt - Kiểm tra, đánh giá và bổ sung thông tin quan trọng',
        'field' => 'pg_prompt_main_check',
        'note' => '',
        'text' => $text['main'],
    ],
    [
        'key' => $type . '_meta',
        'title' => 'Mặc định - Prompt - Tạo Meta Title & Meta Description',
        'field' => 'pg_prompt_meta',
        'note' => '',
        'text' => $text['meta'],
    ],
    [
        'key' => $type . '_qcsys',
        'title' => 'Q/C Content - Prompt - Bối cảnh',
        'field' => 'pg_qc_prompt_content[system_intro]',
        'note' => '',
        'text' => $text['qc_system'],
    ],
    [
        'key' => $type . '_check',
        'title' => 'Q/C Content - Prompt - Checklist',
        'field' => 'pg_qc_prompt_content[check_list]',
        'note' => '',
        'text' => $text['checklist'],
    ],
    [
        'key' => $type . '_excerpt',
        'title' => "Nơi đăng bài - dòng {$label} - Prompt - Mô tả ngắn",
        'field' => $type . ':excerpt_prompt',
        'note' => "Cần có dòng {$label} ({$type}) trong phần \"Nơi đăng bài\". Ô \"Yêu cầu riêng cho CPT này\" để trống, vì cả bộ đã viết riêng cho loại nội dung này.",
        'text' => $text['excerpt'],
    ],
];

/** Hai ô ảnh trong bài của một bộ. */
$image_set = static fn(string $type, array $text): array => [
    [
        'key' => $type . '_image',
        'title' => 'Quy định bối cảnh, vật phẩm, nhân vật khi tạo ảnh',
        'field' => 'pg_prompt_image_post',
        'look' => 'photo',
        'note' => 'Nội dung bên dưới dành cho "Kiểu ảnh" là Ảnh sản phẩm. Nếu đang chọn Infographic, nút "Điền vào ô" tự lấy mẫu infographic. Không ghi màu nền ở đây, vì mọi ảnh sẽ ra cùng một màu; plugin đã tự đổi 8 bối cảnh.',
        'text' => $text['image'],
    ],
    [
        'key' => $type . '_position',
        'title' => 'Quy định chọn vị trí chèn hình',
        'field' => 'pg_image_positions_prompt_post',
        'note' => 'Chữ in trên ảnh lấy từ caption và section_summary, nên hai dòng cuối quyết định chữ có cụ thể hay không.',
        'text' => $text['position'],
    ],
];

return [
    'post' => $prompt_set('post', 'Bài viết', $post),
    'product' => $prompt_set('product', 'Sản phẩm', $product),
    'image_post' => $image_set('post', $post),
    'image_product' => $image_set('product', $product),
    'image' => [
        [
            'key' => 'img_infographic',
            'title' => 'Quy định bối cảnh… (khi chọn Kiểu ảnh = Infographic)',
            'field' => 'pg_prompt_image_post',
            'look' => 'infographic',
            'note' => 'Thay cho mẫu "Quy định bối cảnh" của hai bộ, không dùng chung. Nút điền ở hai bộ tự chọn mẫu này khi "Kiểu ảnh" là Infographic. Chữ do AI vẽ nên dễ sai dấu; nên ưu tiên kiểu "Ảnh sản phẩm, plugin in chữ lên ảnh".',
            'text' => <<<'PROMPT'
- Một máy vẽ đúng tỷ lệ là tâm điểm, chiếm khoảng một nửa ảnh. Có nêu model thì vẽ đúng kiểu dáng model đó, không có thì vẽ laptop thông thường.
- Tối đa 1 tiêu đề dưới 6 từ và 3 ý, mỗi ý dưới 6 từ. Không có đoạn văn.
- Chữ sans-serif hiện đại, nét đều, cỡ lớn, tương phản rõ với nền. Tiếng Việt đúng chính tả, đủ dấu.
- Mọi con số phải có trong nội dung được cung cấp.
- Nền chuyển sắc có chiều sâu, tối đa 3 màu chính. Không dùng icon vẽ tay.
- Không tự vẽ logo hoặc tên hãng.
PROMPT,
        ],
        [
            'key' => 'gallery_image',
            'title' => 'Gallery - Quy định bối cảnh, vật phẩm, nhân vật khi tạo ảnh',
            'field' => 'pg_prompt_image_gallery',
            'note' => 'Chỉ cần khi bật "Cho phép tạo Gallery".',
            'text' => <<<'PROMPT'
- Chủ đề là laptop. Hình máy đúng tỷ lệ, bàn phím đều hàng, không có cổng hoặc nút lạ.
- Không tự vẽ logo hoặc tên hãng.
- Các ảnh trong bộ dùng chung bảng màu: nền sáng, chữ xanh than đậm, một màu nhấn xanh dương.
- Chữ to, rõ, tiếng Việt đúng chính tả và đủ dấu. Mỗi ảnh tối đa 4 ý ngắn.
- Không thêm giá, quà tặng, bảo hành hoặc thông số không có trong nội dung.
PROMPT,
        ],
        [
            'key' => 'gallery_position',
            'title' => 'Gallery - Quy định số lượng, chủ đề và thứ tự ảnh',
            'field' => 'pg_image_positions_prompt_gallery',
            'note' => '',
            'text' => <<<'PROMPT'
- Tạo 4 đến 6 ảnh, mỗi ảnh một chủ đề, theo thứ tự: điểm nổi bật của máy, hiệu năng, màn hình, thiết kế và tính di động, pin và kết nối, ai nên mua.
- Bỏ chủ đề nào bài không có thông tin. Không gộp hai chủ đề vào một ảnh.
- Không tạo ảnh cho phần câu hỏi thường gặp hoặc lời kêu gọi mua hàng.
PROMPT,
        ],
        [
            'key' => 'thumbnail',
            'title' => 'Thumbnail - Prompt - Yêu cầu Title và Hình ảnh',
            'field' => '',
            'note' => 'Cần có "Ảnh mẫu" thì nút tạo ảnh đại diện mới hiện. Ô này là khung soạn thảo nên hãy sao chép rồi dán.',
            'text' => <<<'PROMPT'
Tạo ảnh đại diện cho bài viết về laptop, dựa trên bố cục của ảnh mẫu đính kèm.
- Giữ bố cục, vị trí logo, kiểu chữ và màu thương hiệu của ảnh mẫu.
- Tiêu đề trên ảnh lấy từ [TITLE]. Chép đúng từng chữ, dấu và mã máy. Tiêu đề dài thì rút còn tối đa 8 từ, giữ lại tên máy.
- Tiêu đề chiếm tối đa 3 dòng, cỡ lớn, đọc được khi ảnh thu nhỏ.
- Hình chính là một laptop đúng loại được nhắc trong tiêu đề, đúng tỷ lệ, không che chữ.
- Không thêm giá, khuyến mãi, thông số hoặc logo hãng không có trong ảnh mẫu.
PROMPT,
        ],
        [
            'key' => 'test_screen',
            'title' => 'Test tạo ảnh - mẫu 1: màn hình',
            'field' => '#pg-test-prompt',
            'note' => '',
            'text' => <<<'PROMPT'
## Chủ đề:
Màn hình 14 inch sắc nét cho công việc

## Nội dung:
Laptop có màn hình 14 inch, độ phân giải 1920 x 1200, tỷ lệ 16:10 hiển thị được nhiều dòng hơn khi đọc tài liệu. Tần số quét 60Hz, tấm nền IPS cho góc nhìn rộng.
PROMPT,
        ],
        [
            'key' => 'test_design',
            'title' => 'Test tạo ảnh - mẫu 2: mỏng nhẹ',
            'field' => '#pg-test-prompt',
            'note' => '',
            'text' => <<<'PROMPT'
## Chủ đề:
Thiết kế mỏng nhẹ, dễ mang theo

## Nội dung:
Máy có trọng lượng 1,3 kg, dày 15,9 mm, vỏ kim loại chắc chắn. Kích thước gọn, dễ dàng mang theo khi đi học, đi làm và đi công tác.
PROMPT,
        ],
        [
            'key' => 'test_power',
            'title' => 'Test tạo ảnh - mẫu 3: hiệu năng',
            'field' => '#pg-test-prompt',
            'note' => '',
            'text' => <<<'PROMPT'
## Chủ đề:
Hiệu năng ổn định cho văn phòng

## Nội dung:
Bộ xử lý Intel Core i5, RAM 16GB, ổ cứng SSD 512GB. Máy mở nhiều tab trình duyệt cùng ứng dụng văn phòng mà ít bị chậm, khởi động hệ thống nhanh chóng.
PROMPT,
        ],
    ],
    'groups' => [
        [
            'title' => 'Văn phòng, sinh viên',
            'prompts' => [
        [
            'key' => 'grp_office',
            'title' => 'Thêm vào cuối Prompt - Bối cảnh',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
## TRỌNG TÂM NHÓM LAPTOP VĂN PHÒNG, SINH VIÊN
- Ưu tiên đa nhiệm, trọng lượng, màn hình dễ nhìn, bàn phím và pin khi có dữ liệu.
- Nói rõ giới hạn khi chơi game nặng, dựng video hoặc làm 3D.
- Ví dụ sử dụng gần gũi: học trực tuyến, làm báo cáo, bảng tính, họp video.
PROMPT,
        ],
        [
            'key' => 'bg_office',
            'title' => 'Màu nền ảnh (không bắt buộc)',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
Nền chuyển sắc xanh navy sang xanh ngọc, hoặc bàn gỗ sáng cạnh cửa sổ.
PROMPT,
        ],
            ],
        ],
        [
            'title' => 'Gaming',
            'prompts' => [
        [
            'key' => 'grp_gaming',
            'title' => 'Thêm vào cuối Prompt - Bối cảnh',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
## TRỌNG TÂM NHÓM LAPTOP GAMING
- Ưu tiên card đồ họa, CPU, tần số quét màn hình và khả năng nâng cấp khi có dữ liệu.
- Không nêu FPS, nhiệt độ, độ ồn hoặc tên game chạy mượt nếu không có số liệu.
- Nói rõ điều cần cân nhắc: trọng lượng, thời lượng pin khi chơi game, tính di động.
PROMPT,
        ],
        [
            'key' => 'bg_gaming',
            'title' => 'Màu nền ảnh (không bắt buộc)',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
Nền tối, ánh sáng viền tím và đỏ, có chiều sâu. Không dùng khói hoặc tia lửa.
PROMPT,
        ],
            ],
        ],
        [
            'title' => 'Đồ họa, kỹ thuật',
            'prompts' => [
        [
            'key' => 'grp_creator',
            'title' => 'Thêm vào cuối Prompt - Bối cảnh',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
## TRỌNG TÂM NHÓM LAPTOP ĐỒ HỌA, KỸ THUẬT
- Ưu tiên CPU, RAM, card rời, màn hình và ổ cứng, gắn với công việc: chỉnh ảnh, dựng video, thiết kế 2D và 3D.
- Chỉ nêu độ phủ màu, độ sáng hoặc khả năng chạy một phần mềm cụ thể khi có dữ liệu.
- Phân biệt mức dùng cơ bản và chuyên nghiệp để người đọc không mua thiếu cấu hình.
PROMPT,
        ],
        [
            'key' => 'bg_creator',
            'title' => 'Màu nền ảnh (không bắt buộc)',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
Nền chuyển sắc tím than, hồng tím và cam, màn hình hiện hình nghệ thuật nhiều màu.
PROMPT,
        ],
            ],
        ],
        [
            'title' => 'Mỏng nhẹ, cao cấp',
            'prompts' => [
        [
            'key' => 'grp_ultrabook',
            'title' => 'Thêm vào cuối Prompt - Bối cảnh',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
## TRỌNG TÂM NHÓM LAPTOP MỎNG NHẸ, CAO CẤP
- Ưu tiên trọng lượng, độ mỏng, chất liệu, màn hình và tính di động khi có dữ liệu.
- Nêu rõ điều phải đánh đổi: ít cổng kết nối, khó nâng cấp, hiệu năng đồ họa. Chỉ nêu khi suy ra được từ dữ liệu.
- Giọng văn tinh gọn, không khoa trương.
PROMPT,
        ],
        [
            'key' => 'bg_ultrabook',
            'title' => 'Màu nền ảnh (không bắt buộc)',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
Nền trắng ngà sang cam đào, hoặc đá cẩm thạch sáng, ánh sáng tự nhiên.
PROMPT,
        ],
            ],
        ],
        [
            'title' => 'Laptop cũ',
            'prompts' => [
        [
            'key' => 'grp_used',
            'title' => 'Thêm vào cuối Prompt - Bối cảnh',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
## TRỌNG TÂM NHÓM LAPTOP CŨ
- Nói rõ đây là máy đã qua sử dụng. Không viết như máy mới.
- Chỉ nêu ngoại hình, độ chai pin, linh kiện đã thay, nguồn gốc và bảo hành khi có dữ liệu.
- Hướng dẫn người mua tự kiểm tra: màn hình, bàn phím, pin, ổ cứng, cổng kết nối, bản lề.
- So với nhu cầu hiện tại, nói rõ máy còn phù hợp với việc gì và không phù hợp với việc gì.
PROMPT,
        ],
        [
            'key' => 'bg_used',
            'title' => 'Màu nền ảnh (không bắt buộc)',
            'field' => '',
            'note' => '',
            'text' => <<<'PROMPT'
Nền xám xanh sạch, ánh sáng studio đều, thấy rõ tình trạng bề mặt máy.
PROMPT,
        ],
            ],
        ],
    ],
];
