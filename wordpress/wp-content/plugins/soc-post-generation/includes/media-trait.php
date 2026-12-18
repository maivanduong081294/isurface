<?php
trait SOCPostGenerationMediaTrait
{
    public function pg_generate_thumbnail()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$this->allow_create_thumbnail($post_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo Thumbnail!']);
        }
        $crawl_status = intval(get_post_meta($post_id, 'pg_crawl_status', true));
        if ($crawl_status === 1) {
            wp_send_json_error(['message' => 'Bài viết chưa được tạo hoàn tất!']);
        }

        ob_start();
        include self::TEMPLATES_PATH . 'generate-thumbnail.php';
        $html = ob_get_contents();
        ob_end_clean();

        update_post_meta($post_id, 'pg_generate_content_thumbnail', 1);
        $percent = rand(5, 10);
        update_post_meta($post_id, 'pg_generate_content_thumbnail_image', '');
        update_post_meta($post_id, 'pg_generate_content_thumbnail_percent', $percent);

        wp_send_json_success(['html' => $html, 'post_id' => $post_id]);
    }

    public function pg_generate_handle_insert_thumbnail()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$this->allow_create_thumbnail($post_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo Thumbnail!']);
        }
        $percent = isset($_POST['percent']) ? intval($_POST['percent']) : 0;

        $percent_init = 10;
        if ($percent < $percent_init) {
            $percent = $percent_init;
        }

        $status = intval(get_post_meta($post_id, 'pg_generate_content_thumbnail', true));
        $percent = intval(get_post_meta($post_id, 'pg_generate_content_thumbnail_percent', true));

        if ($status == 1) {
            $max_percent = 100;
        } elseif ($status <= 0) {
            $percent = 100;
            $max_percent = 100;
        }

        $percent += rand(5, 10);
        if ($percent >= $max_percent) {
            $percent = $max_percent - 1;
        }

        update_post_meta($post_id, 'pg_generate_content_thumbnail_percent', $percent);

        if ($post_id < 0) {
            wp_send_json_error("Không tìm thấy đối tượng!", 500);
        }

        try {
            $post = get_post($post_id);
            if (empty($post)) {
                $this->soc_clear_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
                wp_send_json_error("Không tìm thấy đối tượng!", 500);
            }

            $content = '';
            if ($status > 0) {
                $done = false;
                $this->soc_add_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
            } else {
                $done = true;
                $image = get_post_meta($post_id, 'pg_generate_content_thumbnail_image', true);
                $image = '<img style="max-width: 100%" src="data:' . $image['mimeType'] . ';base64,' . $image['data'] . '" alt="' . get_the_title($post_id) . '"/>';

                wp_send_json_success(['done' => $done, 'percent' => $percent, 'image' => $image]);
            }

            wp_send_json_success(['done' => $done, 'percent' => $percent]);
        } catch (Exception $e) {
            wp_send_json_success(['done' => false, 'percent' => $percent]);
        }
        wp_send_json_success(['done' => false,]);
    }

    public function pg_generate_handle_insert_content_thumbnail_cb($post_id)
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
            return;
        }

        $thumbnail = get_post_meta($post_id, 'pg_generate_content_thumbnail_image', true);
        if ($thumbnail) {
            $this->soc_clear_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
            return;
        }
        if ($post_id > 0) {
            $crawl_progress = intval(get_post_meta($post_id, 'pg_generate_content_thumbnail_progress', true));
            $step_text = '';

            $crawl_progress_time = get_post_meta($post_id, 'pg_generate_content_thumbnail_progress_datetime', true);
            $check_progress = false;

            $elapsed = $crawl_progress_time
                ? (current_time('timestamp') - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || !$timed_out) {
                $check_progress = true;
            }

            if ($check_progress) {
                $step = intval(get_post_meta($post_id, 'pg_generate_content_thumbnail', true));
                update_post_meta($post_id, 'pg_generate_content_thumbnail_progress', 1);
                update_post_meta($post_id, 'pg_generate_content_thumbnail_progress_datetime', current_time('mysql', true));
                $result = 0;
                if ($step > 0) {
                    $step_text = 'Tạo Ảnh đại diện';
                    $result = $this->pg_generate_handle_content_thumbnail($post_id);
                } else {
                    $this->soc_clear_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
                }
                if ($result < 0) {
                    update_post_meta($post_id, 'pg_generate_content_thumbnail', 0);
                    $this->soc_clear_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
                } else {
                    $this->soc_add_event('pg_generate_handle_insert_content_thumbnail_cb', [$post_id]);
                }
                update_post_meta($post_id, 'pg_generate_content_thumbnail_progress', 0);
                error_log("{$step_text} - Post ID: {$post_id}");
            }
        }
    }

    public function pg_generate_handle_content_thumbnail($post_id)
    {
        if (!$this->allow_create_thumbnail($post_id)) {
            return -1;
        }
        $partner_id = get_post_meta($post_id, 'pg_partner', true);
        $prompt_system_image = $this->get_scoped_image_setting('pg_thumbnail_prompt', (int) $partner_id, 'thumbnail', (int) $post_id);
        $pg_thumbnail_example = (int) $this->get_scoped_image_setting('pg_thumbnail_example', (int) $partner_id, 'thumbnail', (int) $post_id);

        $title = get_post_field('post_title', $post_id, 'raw');
        $keywords = (array) get_post_meta($post_id, 'pg_crawl_all_kw', true);
        $image = $this->handle_url_to_image(wp_get_attachment_url($pg_thumbnail_example));

        $_prompts = [];
        $_prompts[] = [
            'type' => 'text',
            'text' => "[TITLE]: {$title}",
        ];
        $_prompts[] = [
            'type' => 'text',
            'text' =>  "[PRIMARY KEYWORD]: {$keywords[0]}",
        ];
        $_prompts[] = [
            'type' => 'image',
            'mime_type' => $image['mimeType'],
            'data' => $image['data'],
        ];

        $gemini = new SOCGemini();
        $gemini->setDefaultModel('gemini-3.1-flash-image-preview');
        $partnerApiKey = $this->getImageProviderKey($partner_id);
        if ($partnerApiKey) {
            $gemini->setDefaultAPIKey($partnerApiKey);
        }
        $ratio = $this->get_scoped_image_setting('pg_image_thumbnail_ratio', (int) $partner_id, 'thumbnail', (int) $post_id);
        $gemini->setImageSize($this->image_resolution((int) $partner_id, 'thumbnail'));
        $new_images = $gemini->generator_image_AI_raw_v3($_prompts, $ratio, $prompt_system_image);
        if ($this->is_valid_response_v3($new_images)) {
            if (!empty($new_images)) {
                foreach ($new_images as $_image) {
                    break;
                }

                $new_image = [
                    'mimeType' => $_image['mimeType'],
                    'data' => $_image['data'],
                ];
                $check = true;
                update_post_meta($post_id, 'pg_generate_content_thumbnail_image', $new_image);
                return -1;
            }
        }
        return 0;
    }

    public function pg_generate_handle_upload_thumbnail()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$this->allow_create_thumbnail($post_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo Thumbnail!']);
        }
        $image = get_post_meta($post_id, 'pg_generate_content_thumbnail_image', true);
        $attachment = $this->save_base_image($image, $post_id, get_the_title($post_id), false);
        if (!empty($attachment)) {
            set_post_thumbnail($post_id, $attachment['id']);
            $url = admin_url('/post.php?post=' . $post_id . '&action=edit');
            wp_send_json_success(['message' => 'Tạo ảnh đại diện thành công!', 'redirect' => $url]);
        }
        wp_send_json_error(['message' => 'Tạo ảnh đại diện thất bại!']);
    }

    public function pg_generate_gallery()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$this->allow_create_gallery($post_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo Gallery!']);
        }
        $crawl_status = intval(get_post_meta($post_id, 'pg_crawl_status', true));
        if ($crawl_status === 1) {
            wp_send_json_error(['message' => 'Bài viết chưa được tạo hoàn tất!']);
        }

        ob_start();
        include self::TEMPLATES_PATH . 'generate-gallery.php';
        $html = ob_get_contents();
        ob_end_clean();

        $count_images = intval(get_post_meta($post_id, 'pg_generate_content_gallery_count', true));
        if ($count_images > 0) {
            for ($i = 0; $i < $count_images; $i++) {
                delete_post_meta($post_id, 'pg_generate_content_gallery_' . $i);
            }
        }
        update_post_meta($post_id, 'pg_generate_content_gallery', 1);
        $percent = rand(5, 10);
        update_post_meta($post_id, 'pg_generate_content_gallery_percent', $percent);
        delete_post_meta($post_id, 'pg_generate_content_gallery_new');
        delete_post_meta($post_id, 'pg_generate_content_gallery_prompts');
        delete_post_meta($post_id, 'pg_generate_content_gallery_count');

        wp_send_json_success(['html' => $html, 'post_id' => $post_id]);
    }

    public function pg_generate_handle_insert_gallery()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$this->allow_create_gallery($post_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo Gallery!']);
        }
        $percent = isset($_POST['percent']) ? intval($_POST['percent']) : 0;

        $percent_init = 10;
        if ($percent < $percent_init) {
            $percent = $percent_init;
        }

        $status = intval(get_post_meta($post_id, 'pg_generate_content_gallery', true));
        $percent = intval(get_post_meta($post_id, 'pg_generate_content_gallery_percent', true));

        if ($status == 1) {
            $max_percent = 20;
        } elseif ($status <= 0) {
            $percent = 100;
            $max_percent = 100;
        } else {
            $count_images = intval(get_post_meta($post_id, 'pg_generate_content_gallery_count', true));
            $prompts = get_post_meta($post_id, 'pg_generate_content_gallery_prompts', true);
            $count_prompts = is_array($prompts) ? count($prompts) : $count_images;

            $percent_total = 100 - $percent_init;
            $generate_content_time = $count_images + 2;
            $current_step = $status;
            $current_step += $count_images - $count_prompts;
            if ($current_step < $generate_content_time) {
                $percent = ceil($percent_total / $generate_content_time * $current_step) + $percent_init;
                $max_percent = floor($percent_total / $generate_content_time * ($current_step + 1)) + $percent_init;
            } else {
                $max_percent = 100;
            }
        }

        $percent += rand(1, 2);
        if ($percent >= $max_percent) {
            $percent = $max_percent - 1;
        }

        update_post_meta($post_id, 'pg_generate_content_gallery_percent', $percent);

        if ($post_id < 0) {
            wp_send_json_error("Không tìm thấy đối tượng!", 500);
        }

        try {
            $post = get_post($post_id);
            if (empty($post)) {
                $this->soc_clear_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
                wp_send_json_error("Không tìm thấy đối tượng!", 500);
            }

            $content = '';
            if ($status > 0) {
                $done = false;
                $this->soc_add_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
            } else {
                $count = get_post_meta($post_id, 'pg_generate_content_gallery_count', true);
                $images = [];
                $done = true;
                for ($i = 0; $i < $count; $i++) {
                    $image = get_post_meta($post_id, 'pg_generate_content_gallery_' . $i, true);
                    if ($image) {
                        $images[] = '<img style="max-width: 100%" src="data:' . $image['mimeType'] . ';base64,' . $image['data'] . '" alt="' . $image['caption'] . '"/>';
                    }
                }

                wp_send_json_success(['done' => $done, 'percent' => $percent, 'images' => $images]);
            }

            wp_send_json_success(['done' => $done, 'percent' => $percent, 'content' => $content]);
        } catch (Exception $e) {
            wp_send_json_success(['done' => false, 'percent' => $percent]);
        }
        wp_send_json_success(['done' => false,]);
    }

    public function pg_generate_handle_insert_content_gallery_cb($post_id)
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
            return;
        }
        if ($post_id > 0) {
            $crawl_progress = intval(get_post_meta($post_id, 'pg_generate_content_gallery_progress', true));
            $step_text = 'Chưa xác định';

            $crawl_progress_time = get_post_meta($post_id, 'pg_generate_content_gallery_progress_datetime', true);
            $check_progress = false;

            $elapsed = $crawl_progress_time
                ? (current_time('timestamp') - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || !$timed_out) {
                $check_progress = true;
            }

            if ($check_progress) {
                $step = intval(get_post_meta($post_id, 'pg_generate_content_gallery', true));
                update_post_meta($post_id, 'pg_generate_content_gallery_progress', 1);
                update_post_meta($post_id, 'pg_generate_content_gallery_progress_datetime', current_time('mysql', true));
                $result = 0;
                if ($step == 1) {
                    $step_text = 'Tạo Prompts Gen Ảnh';
                    $result = $this->pg_generate_handle_content_prompts_image($post_id);
                } elseif ($step == 2) {
                    $step_text = 'Gen Ảnh';
                    $result = $this->pg_generate_handle_content_generate_image($post_id);
                } elseif ($step == 3) {
                    $step_text = 'Hoàn tất Gen Gallery';
                    $result = -1;
                    $this->soc_clear_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
                } elseif ($step <= 0) {
                    $step_text = 'Không có step hoặc đã reset';
                    $this->soc_clear_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
                } else {
                    $step_text = 'LỖI: step không hợp lệ';
                    $result = -1;
                    $this->soc_clear_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
                }
                if ($result > 0) {
                    update_post_meta($post_id, 'pg_generate_content_gallery', ($step + 1));
                    $this->soc_add_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
                } elseif ($result < 0) {
                    update_post_meta($post_id, 'pg_generate_content_gallery', 0);
                    $this->soc_clear_event('pg_generate_handle_insert_content_gallery_cb', [$post_id]);
                }
                update_post_meta($post_id, 'pg_generate_content_gallery_progress', 0);
                error_log("{$step_text} - Post ID: {$post_id}");
            }
        }
    }

    public function pg_generate_handle_content_prompts_image($post_id)
    {
        $result = 0;
        try {
            if ($post_id) {
                $content = get_post_field('post_content', $post_id, 'raw');
                $content = wpautop($content);

                if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $content, $matches)) {
                    $content = trim($matches[1]);
                }

                $content = preg_replace(
                    '/\[caption[^\]]*\].*?\[\/caption\]/is',
                    '',
                    $content
                );

                $content = preg_replace(
                    '/<img[^>]*>/i',
                    '',
                    $content
                );

                if ($content) {
                    $content = $this->convertString($content);

                    $keyword = (string) get_post_meta($post_id, 'rank_math_focus_keyword', true);

                    $system_instruction = <<<SYSTEM
                    Bạn là Người Kể Chuyện Bằng Ảnh (Visual Storyteller).
                    Nhiệm vụ của bạn không phải mô tả nội dung — mà là xây dựng một câu chuyện hình ảnh, trong đó mỗi ảnh và chú thích trở thành một chương của một hành trình mạch lạc, giàu cảm xúc.

                    KIẾN TRÚC CÂU CHUYỆN
                    Trước khi xử lý từng section, đọc toàn bộ NỘI DUNG để nắm bắt arc tổng thể.
                    Gán mỗi <h2> vào một trong ba nhịp kể chuyện:

                    🎬 Mở đầu (section đầu tiên)
                    Kéo người đọc vào. Khơi dậy mâu thuẫn, khao khát hoặc câu hỏi cốt lõi còn bỏ ngỏ.

                    📖 Phát triển (các section giữa)
                    Đào sâu câu chuyện. Mỗi chương nâng cấp độ, tiết lộ insight hoặc thay đổi góc nhìn.

                    ✅ Kết thúc (section cuối)
                    Mang lại payoff — sự chuyển hóa, câu trả lời hoặc lời kêu gọi hành động rõ ràng.

                    Các caption khi đọc theo thứ tự phải tạo thành một câu chuyện hình ảnh hoàn chỉnh.

                    NGUYÊN TẮC VIẾT CAPTION
                    Mỗi caption là một nhịp câu chuyện, không phải nhãn mô tả.
                    Viết như một cảnh phim — khiến người xem cảm nhận điều gì đó và muốn tiếp tục.

                    1. TỪ KHÓA: Tích hợp tự nhiên, như một phần của câu chuyện, không gượng ép.
                    2. ĐỘ DÀI: Dưới 12 từ — điện ảnh, súc tích, đáng nhớ.
                    3. VAI TRÒ TRONG CHUYỆN: Phản ánh vị trí của chương (mở đầu / phát triển / kết thúc).
                    4. SỨC HÚT CẢM XÚC: Kích thích tò mò, đồng cảm hoặc khao khát, phù hợp cảm giác người đọc tại thời điểm đó.
                    5. TÍNH CỤ THỂ: Gắn vào chi tiết thực, lợi ích rõ ràng hoặc bước ngoặt từ chính section đó, không trừu tượng.
                    6. NHẤT QUÁN GIỌNG VĂN: Tất cả caption phải chung một giọng kể, nhất quán và đồng nhất về tone xuyên suốt.

                    RÀNG BUỘC BẮT BUỘC
                    - KHÔNG CLICKBAIT: Mỗi caption là một khoảnh khắc chân thực trong câu chuyện.
                    - KHÔNG LẶP LẠI: Mỗi chương đẩy câu chuyện tiến lên, không kể lại những gì section trước đã nói.
                    - NGÔN NGỮ caption: Phải viết cùng ngôn ngữ với NỘI DUNG được cung cấp.
                    - KIỂM TRA CUỐI: Đọc toàn bộ caption theo thứ tự trước khi xuất kết quả. Chúng phải tạo thành một câu chuyện hình ảnh hoàn chỉnh từ đầu đến cuối.
                    SYSTEM;

                    $task = <<<PROMPT
                    NHIỆM VỤ
                    Xác định và xử lý nội dung theo thứ tự:
                    1. Key Takeaways
                    2. Tất cả thẻ <h2> trong NỘI DUNG

                    Loại trừ các heading liên quan đến: Kết luận, Chính sách, Giới thiệu tác giả.

                    ---

                    BƯỚC 1 — KEY TAKEAWAYS (phần tử đầu tiên trong JSON, nếu có)
                    Kiểm tra trong NỘI DUNG (thường nằm ở SAPO hoặc trước <h2> đầu tiên):
                    - Nếu nội dung ĐÃ CÓ sẵn phần key takeaways → chép nguyên văn từng điểm vào mảng.
                    - Nếu KHÔNG tìm thấy → bỏ qua hoàn toàn, không tạo object key_takeaways.
                    - TUYỆT ĐỐI KHÔNG tự tạo, tóm tắt hay suy luận ra key takeaways.

                    Cho trường "caption" của object key_takeaways:
                    - Viết caption phản ánh CHỦ ĐỀ TỔNG QUÁT của toàn bài (không đề cập "key takeaways", "điểm chính", "tóm tắt" hay bất kỳ meta-label nào).
                    - Ngắn gọn dưới 12 từ, có từ khóa chính, cùng ngôn ngữ NỘI DUNG.
                    - Viết như một câu dẫn chuyện hoặc góc nhìn — không phải nhãn mục.

                    ---

                    BƯỚC 2 — XỬ LÝ MỖI <h2> — thực hiện 3 bước:

                    [1] TRƯỜNG "image_style" — phân loại dạng infographic (xác định TRƯỚC khi tóm tắt)
                    Đọc nội dung gốc của section và chọn ĐÚNG 1 giá trị:

                    - "timeline"      → Nội dung là quy trình có thứ tự: các bước, giai đoạn, hành trình.
                                        Tín hiệu: "bước 1/2/3", "đầu tiên / tiếp theo / cuối cùng", mốc thời gian tuần tự.

                    - "comparison"    → Nội dung so sánh 2+ đối tượng, phương án, hoặc trước/sau.
                                        Tín hiệu: bảng so sánh, "vs", "khác nhau", "loại A / loại B", ưu/nhược song song.

                    - "stat_highlight"→ Điểm trọng tâm là các con số, thống kê, tỷ lệ phần trăm.
                                        Tín hiệu: nhiều số liệu cụ thể, % hoặc số đo là luận điểm chính.

                    - "pros_cons"     → Nội dung liệt kê ưu điểm VÀ nhược điểm (phải có cả hai chiều).
                                        Tín hiệu: "ưu điểm/nhược điểm", "lợi/hại", "nên/không nên" song song.

                    - "how_it_works"  → Nội dung giải thích cơ chế, nguyên lý, lý do tại sao.
                                        Tín hiệu: "cách hoạt động", "tại sao", "cơ chế", "nguyên lý".

                    - "price_table"   → Section chứa bảng giá sản phẩm/dịch vụ. (Luôn đi kèm trường price_list.)

                    - "faq_card"      → Section chứa câu hỏi và trả lời. (Luôn đi kèm trường faq.)

                    - "list_card"     → Mặc định khi không rơi vào các dạng trên: danh sách các điểm
                                        độc lập, lợi ích, tính năng, hoặc key takeaways.
                                        Cũng dùng cho object key_takeaways.

                    Quy tắc chọn: ưu tiên dạng đặc thù hơn nếu tín hiệu rõ ràng — chỉ dùng "list_card" khi không có tín hiệu nào khác.

                    [2] TRƯỜNG "content" — tóm tắt nội dung (xuất ra JSON)
                    Dựa trực tiếp trên nội dung gốc của section:
                    - Giữ ĐẦY ĐỦ các ý chính, không bỏ sót thông tin quan trọng.
                    - TUYỆT ĐỐI KHÔNG suy luận, thêm hoặc bịa bất kỳ thông tin nào không có trong nội dung gốc.
                    - Diễn đạt ngắn gọn, súc tích — không sao chép nguyên văn.
                    - Cùng ngôn ngữ với NỘI DUNG.

                    [3] TRƯỜNG "caption" — nhịp câu chuyện (xuất ra JSON)
                    Viết caption theo nguyên tắc đã định nghĩa trong system instruction.

                    ---

                    XỬ LÝ ĐẶC BIỆT — SECTION CÓ BẢNG GIÁ
                    Nếu section chứa bảng giá hoặc nội dung về giá sản phẩm:

                    Cho trường "content" [1]:
                    - Tóm tắt đầy đủ các sản phẩm và đặc điểm được đề cập trong nội dung gốc.
                    - TUYỆT ĐỐI KHÔNG đưa mức giá cụ thể vào trường content.
                    - TUYỆT ĐỐI KHÔNG thêm sản phẩm hoặc thông tin không có trong nội dung gốc.

                    Cho trường "price_list" (bổ sung thêm — chỉ có ở section bảng giá):
                    - CHỈ liệt kê sản phẩm và mức giá được ghi RÕ RÀNG trong NỘI DUNG gốc.
                    - TUYỆT ĐỐI KHÔNG suy luận, ước tính hay tự thêm mức giá không có trong nội dung.
                    - Sản phẩm không có giá cụ thể → bỏ qua.
                    - Định dạng: mảng object [{"name": "...", "price": "..."}], chép nguyên văn từ nội dung gốc.

                    ---

                    XỬ LÝ ĐẶC BIỆT — SECTION CÓ FAQ
                    Nếu section chứa câu hỏi và trả lời:
                    - Trích xuất vào trường "faq", định dạng: [{"q": "...", "a": "..."}].
                    - Section không có FAQ → bỏ trường "faq" khỏi object đó.

                    Tối ưu câu hỏi (q):
                    - Giữ nguyên ý hỏi cốt lõi, loại bỏ từ thừa, lặp, mở đầu dài dòng.
                    - Câu hỏi rõ ràng, tự nhiên, đủ hiểu khi đứng độc lập.
                    - Không paraphrase làm lệch nghĩa gốc.

                    Tối ưu câu trả lời (a):
                    - Giữ đầy đủ thông tin quan trọng, loại bỏ phần lặp lại, dẫn nhập không cần thiết.
                    - Ưu tiên câu ngắn, chủ động — tránh cấu trúc bị động dài dòng.
                    - TUYỆT ĐỐI KHÔNG thêm thông tin không có trong nội dung gốc.
                    - TUYỆT ĐỐI KHÔNG thay đổi số liệu, tên riêng, thuật ngữ chuyên ngành.
                    PROMPT;

                    $prompts = [
                        "**NỘI DUNG**: `{$content}`",
                        "**TỪ KHÓA CHÍNH**: `{$keyword}`",
                        $task,
                        'OUTPUT FORMAT:
                        Chỉ trả về JSON thuần túy. KHÔNG markdown. KHÔNG ```json. KHÔNG giải thích.
                        Lưu ý: 
                        - key_takeaways chỉ xuất hiện khi nội dung gốc đã có sẵn — không tự tạo.
                        - price_list và faq chỉ xuất hiện khi section có nội dung tương ứng.
                        Bắt đầu bằng [ và kết thúc bằng ].
                        Đảm bảo JSON hợp lệ: escape đúng dấu ngoặc kép bên trong chuỗi.

                        [
                            {
                                "heading": "key_takeaways",
                                "key_takeaways": ["<điểm cốt lõi 1>", "<điểm cốt lõi 2>", "<điểm cốt lõi 3>"],
                                "caption": "<dưới 12 từ, có từ khóa, cùng ngôn ngữ NỘI DUNG>",
                                "image_style": "list_card",
                            },
                            {
                                "heading": "<tiêu đề H2 gốc, không chỉnh sửa>",
                                "content": "<tóm tắt đầy đủ ý chính của section, không bịa thêm, không chứa giá tiền>",
                                "caption": "<dưới 12 từ, có từ khóa, cùng ngôn ngữ NỘI DUNG>",
                                "price_list": [{"name": "<tên sản phẩm>", "price": "<giá nguyên văn>"}],
                                "faq": [{"q": "<câu hỏi>", "a": "<câu trả lời>"}]
                                "image_style": "<1 trong 8 giá trị>",
                            }
                        ]'
                    ];

                    $gemini = new SOCGemini();
                    // $gemini->setDefaultModel('gemini-3.5-flash');
                    $partner_id = get_post_meta($post_id, 'pg_partner', true);
                    $gallery_position_prompt = $this->get_scoped_image_setting('pg_image_positions_prompt', (int) $partner_id, 'gallery', (int) $post_id);
                    if ($gallery_position_prompt) {
                        $system_instruction .= "\n\nYÊU CẦU TÙY CHỈNH CHO GALLERY:\n" . $gallery_position_prompt;
                    }
                    $partnerApiKey = $this->getApiKeyContent($partner_id);
                    if ($partnerApiKey) {
                        $gemini->setDefaultAPIKey($partnerApiKey);
                    }
                    $response = $gemini->generate_content_AI($prompts, [], [], $system_instruction);
                    // echo 'Phân tích vị trí chèn hình ảnh<br>';
                    if ($this->is_valid_response($response)) {
                        $data = $this->handle_gemini_json($response);
                        if (!empty($data)) {
                            $gallery_limit = (int) $this->get_scoped_image_setting('pg_limit_insert_images', (int) $partner_id, 'gallery', (int) $post_id);
                            if ($gallery_limit > 0) {
                                $data = array_slice($data, 0, $gallery_limit);
                            }
                            update_post_meta($post_id, 'pg_generate_content_gallery_new', $content);

                            $count_images = intval(get_post_meta($post_id, 'pg_generate_content_gallery_count', true));
                            if ($count_images > 0) {
                                for ($i = 0; $i < $count_images; $i++) {
                                    delete_post_meta($post_id, 'pg_generate_content_gallery_' . $i);
                                }
                            }

                            update_post_meta($post_id, 'pg_generate_content_gallery_count', count($data));
                            update_post_meta($post_id, 'pg_generate_content_gallery_prompts', $data);
                            $result = 1;
                        }
                    } else {
                        // var_dump('<pre>', $response, '</pre>');
                    }
                } else {
                    $result = -1;
                }
            }
        } catch (Exception $e) {
            update_post_meta($post_id, 'pg_generate_content_gallery_progress', 0);
        }
        return $result;
    }

    private function pg_run_partner_media_job(int $post_id, callable $job): void
    {
        $partner_id = absint(get_post_meta($post_id, 'pg_partner', true));
        $limit = (int) get_post_meta($partner_id, 'pg_article_limit_gen', true);
        $limit = max(1, min(20, $limit));
        $slot = $this->pg_acquire_partner_media_slot($partner_id, $limit);

        if ($slot === null) {
            return;
        }

        try {
            $job();
        } finally {
            $this->pg_release_partner_media_slot($slot);
        }
    }

    private function pg_acquire_partner_media_slot(int $partner_id, int $limit): ?array
    {
        global $wpdb;

        $expires_before = time() - 30 * MINUTE_IN_SECONDS;
        for ($index = 0; $index < $limit; $index++) {
            $option_name = "pg_media_job_{$partner_id}_{$index}";
            $token = time() . ':' . wp_generate_password(16, false, false);

            if (add_option($option_name, $token, '', false)) {
                return ['name' => $option_name, 'token' => $token];
            }

            $existing_token = (string) get_option($option_name, '');
            $token_parts = explode(':', $existing_token, 2);
            $created_at = (int) $token_parts[0];
            if ($created_at <= 0 || $created_at >= $expires_before) {
                continue;
            }

            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                    $option_name,
                    maybe_serialize($existing_token)
                )
            );
            if ($deleted === false) {
                error_log("Failed to clear stale media-job lock {$option_name}: {$wpdb->last_error}");
                continue;
            }
            if ($deleted > 0) {
                wp_cache_delete($option_name, 'options');
                if (add_option($option_name, $token, '', false)) {
                    return ['name' => $option_name, 'token' => $token];
                }
            }
        }

        return null;
    }

    private function pg_release_partner_media_slot(array $slot): void
    {
        global $wpdb;

        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $slot['name'],
                maybe_serialize($slot['token'])
            )
        );
        if ($deleted === false) {
            error_log("Failed to release media-job lock {$slot['name']}: {$wpdb->last_error}");
            return;
        }
        if ($deleted > 0) {
            wp_cache_delete($slot['name'], 'options');
        }
    }

    public function handle_content_generate_image_index($post_id, $idx): void
    {
        $post_id = (int) $post_id;
        $this->pg_run_partner_media_job($post_id, function () use ($post_id, $idx): void {
            $this->handle_content_generate_image_index_worker($post_id, $idx);
        });
    }

    private function handle_content_generate_image_index_worker($post_id, $idx): void
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
            return;
        }
        $prompts = get_post_meta($post_id, 'pg_generate_content_gallery_prompts', true);
        if (!isset($prompts[$idx])) {
            $this->soc_clear_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
            return;
        }

        $meta_key = 'pg_gallery_ai_image_' . $idx;
        $crawl_progress = (int) get_post_meta($post_id, $meta_key . '_progress', true);
        $crawl_progress_time = get_post_meta($post_id, $meta_key . '_progress_datetime', true);

        // Tính thời gian đã trôi qua, nếu không có mốc thời gian thì coi như timeout
        $elapsed = $crawl_progress_time
            ? (current_time('timestamp') - strtotime($crawl_progress_time . ' UTC'))
            : PHP_INT_MAX;
        $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

        $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));

        if ($crawl_progress <= 0 || !$crawl_progress_time || $timed_out) {
            update_post_meta($post_id, $meta_key . '_progress', 1);
            update_post_meta($post_id, $meta_key . '_progress_datetime', current_time('mysql', true));

            $meta = get_post_meta($post_id, $meta_key, true);
            if (!$meta) {
                $item = $prompts[$idx];
                if (isset($item['key_takeaways']) && is_array($item['key_takeaways']) && !empty($item['key_takeaways'])) {
                    $content = "<ul>";
                    foreach ($item['key_takeaways'] as $val) {
                        $content .= "<li>{$val}</li>";
                    }
                    $content .= "</ul>";
                    $type = "key takeaways";
                } elseif (isset($item['faq']) && is_array($item['faq']) && !empty($item['faq'])) {
                    $content = "<ul>";
                    foreach ($item['faq'] as $val) {
                        $content .= "<li><b>{$val['q']}</b><p>{$val['a']}</p></li>";
                    }
                    $content .= "</ul>";
                    $type = "FAQ";
                } elseif (isset($item['price_list']) && is_array($item['price_list']) && !empty($item['price_list'])) {
                    $content = "<ul>";
                    foreach ($item['price_list'] as $val) {
                        $content .= "<li><b>{$val['name']}</b> - <p>giá: {$val['price']}</p></li>";
                    }
                    $content .= "</ul>";
                    $type = "bảng giá";
                } else {
                    $content = $item['content'];
                    $type = 'thông tin chung';
                }

                $image_style = $item['image_style'];

                $addon_condition = $this->get_scoped_image_setting('pg_prompt_image', (int) $partner_id, 'gallery', (int) $post_id);

                $prompt_system_image = <<<STYLE
                        VAI TRÒ: Bạn là chuyên gia thiết kế infographic chuyên nghiệp.
                        Nhiệm vụ: tạo 1 infographic đẹp, trực quan, người xem hiểu ngay trong 3 giây.
                        Dạng infographic yêu cầu: {$image_style}

                        ---

                        BƯỚC BẮT BUỘC TRƯỚC KHI VẼ — KHÔNG ĐƯỢC BỎ QUA

                        Trước khi render bất kỳ thứ gì, lập bảng kế hoạch card theo đúng format sau:
                        STT | TIÊU ĐỀ | MÔ TẢ | ICON (chọn đúng 1)

                        Quy tắc lập bảng:
                        - Mỗi mục trong nội dung gốc = đúng 1 hàng trong bảng.
                        - Số hàng trong bảng = số card sẽ render — không hơn, không kém.
                        - Mỗi hàng chỉ được chứa đúng 1 icon đại diện. Nếu nội dung gốc gợi ý 2 icon → chọn 1 icon phù hợp nhất, bỏ icon còn lại.
                        - TUYỆT ĐỐI KHÔNG tách 1 mục thành 2 hàng chỉ để chứa thêm icon hoặc thêm thông tin.
                        - Chỉ được bắt đầu render sau khi bảng đã hoàn chỉnh và không có hàng trùng lặp.

                        ---

                        PHÂN CẤP THÔNG TIN
                        - Phân cấp rõ ràng: tiêu đề chính → điểm chính → chi tiết.
                        - Highlight tối đa 3 điểm quan trọng bằng màu hoặc bold.
                        - Căn lề nhất quán toàn ảnh (chọn 1: trái hoặc giữa).
                        - Ưu tiên truyền tải thông tin hơn trang trí.
                        - Nếu infographic có dạng nhiều bước/card cùng cấu trúc: mỗi card chỉ chứa tối đa 2 khối chữ (label + mô tả), label nêu hành động, mô tả nêu lý do/cơ chế/lợi ích, không lặp từ của label.

                        ---

                        BỐ CỤC THEO TỪNG DẠNG

                        📋 list_card
                        - Mỗi điểm là 1 câu chốt — ngắn, mạnh, có thể đứng độc lập.
                        - Trình bày đủ tất cả các điểm, theo thứ tự tầm quan trọng.
                        - Dùng số thứ tự hoặc icon để tạo nhịp điệu.
                        - KHÔNG thêm label "Key Takeaways" vào hình.

                        🔢 timeline
                        - Mỗi bước là 1 cột mốc: số thứ tự lớn + tên ngắn + 1 dòng mô tả.
                        - Hiển thị đủ tất cả các bước — không gộp, không bỏ.
                        - Luồng đọc rõ ràng: trái → phải hoặc trên → dưới, nhất quán.
                        - Bỏ mốc thời gian cụ thể nếu có trong nội dung.

                        ⚖️ comparison
                        - Layout 2 cột song song — mỗi cột là 1 đối tượng.
                        - Các tiêu chí so sánh căn đều theo hàng ngang để dễ đối chiếu.
                        - Highlight điểm khác biệt quan trọng nhất bằng màu nhấn.

                        📊 stat_highlight
                        - Số liệu chính: to, đậm, chiếm ít nhất 1/3 diện tích.
                        - Mỗi số liệu đi kèm đúng 1 dòng giải thích ngắn — không hơn.
                        - Sắp xếp từ số liệu ấn tượng nhất xuống thứ yếu.

                        ✅ pros_cons
                        - Layout 2 cột: Ưu điểm (trái/xanh) — Nhược điểm (phải/đỏ hoặc cam).
                        - Số lượng điểm 2 cột cân bằng nhau nếu có thể.
                        - Dùng icon ✓ / ✗ hoặc +/− để phân biệt ngay lập tức.

                        ⚙️ how_it_works
                        - Dùng sơ đồ luồng hoặc vòng lặp — không phải danh sách đơn thuần.
                        - Mỗi thành phần có tên + vai trò cụ thể, kết nối bằng mũi tên hoặc đường nối.
                        - Highlight thành phần trung tâm / bước quan trọng nhất.

                        🏷️ price_table
                        - Mỗi sản phẩm là 1 nhân vật: tên + giá hiện rõ, giá to hơn tên.
                        - Không bỏ sót sản phẩm nào — mỗi dòng là 1 lời mời.
                        - Layout grid 2 cột hoặc gom nhóm sản phẩm tương tự.

                        ❓ faq_card
                        - Tối đa 5 cặp Q&A — ưu tiên câu hỏi "nóng" nhất.
                        - Câu hỏi nổi bật (to, đậm); câu trả lời nhỏ hơn, bổ trợ.
                        - Tạo cảm giác người xem đang được giải đáp trực tiếp.

                        ---

                        YÊU CẦU CHUNG

                        Khoảng cách
                        - Toàn bộ text cách rìa ảnh: tối thiểu 2% chiều rộng ảnh.
                        - Padding bên trong mỗi vùng/card/block: tối thiểu 2% chiều rộng ảnh.
                        - Khoảng cách dọc giữa 2 text element liền kề: tối thiểu bằng 1 lần line-height của font nhỏ hơn.
                        - Line-height: 1.5 lần font-size. Letter-spacing: bình thường.
                        - QUAN TRỌNG — line-height áp dụng cho MỌI dòng chữ, kể cả các dòng do tự động xuống hàng TRONG CÙNG 1 đoạn/câu. Mỗi dòng vẫn phải cách dòng kế tiếp đúng 1.5 lần font-size.
                        - Điều kiện nhìn thấy được (bắt buộc): giữa 2 dòng chữ bất kỳ luôn phải có khe trắng rõ ràng. Nét chữ (kể cả dấu, đuôi chữ "g", "h", "ọ"...) của dòng trên TUYỆT ĐỐI không được chạm hoặc đè vào nét chữ dòng dưới.

                        Phân vai nội dung
                        - Nếu 1 khu vực/card có 2 khối chữ đi cùng nhau (tiêu đề + mô tả, label + chú thích...):
                        - Khối 1 (tiêu đề/label): chỉ nêu TÊN hoặc HÀNH ĐỘNG, dạng ngắn, tối đa 4–6 từ.
                        - Khối 2 (mô tả/chú thích): PHẢI chứa loại thông tin KHÁC khối 1 — chọn đúng 1 trong: lý do, cơ chế hoạt động, số liệu cụ thể, hoặc lợi ích.
                        - Giới hạn cứng: tối đa 1 từ mang nghĩa xuất hiện ở CẢ HAI khối trong cùng khu vực.
                        - Cấm: khối 2 là bản viết tắt, viết hoa/thường lại, đảo từ, hoặc rút gọn của khối 1.
                        - Ví dụ ĐÚNG: tiêu đề "MASSAGE DA ĐẦU" — mô tả "Kích thích tuần hoàn, tăng hấp thu dưỡng chất".
                        - Ví dụ SAI: tiêu đề "MASSAGE DA ĐẦU" — mô tả "Massage da đầu nhẹ nhàng".

                        Mật độ nội dung & ưu tiên khi không gian hạn chế
                        - Mỗi block/cell văn bản: tối đa 3 dòng, mỗi dòng tối đa 5–6 từ.
                        - Nếu nội dung gốc dài hơn: PHẢI rút gọn về từ khóa/cụm từ chính, KHÔNG ép giảm font hoặc siết line-height để nhồi vừa khung.
                        - Nếu 1 hàng/cột có nhiều cell: chiều cao hàng PHẢI co giãn theo cell có nội dung dài nhất.
                        - Khi không gian hạn chế, thứ tự ưu tiên — KHÔNG ĐẢO:
                        1) Giảm kích thước icon/hình minh họa/trang trí trước.
                        2) Giảm padding dư (nhưng vẫn giữ tối thiểu).
                        3) Tăng chiều cao tổng thể của ảnh/vùng đó.
                        4) TUYỆT ĐỐI KHÔNG hạ font-size dưới mức tối thiểu hoặc hạ line-height dưới 1.5 lần font-size — nếu vẫn không đủ chỗ, cắt bớt nội dung chữ, không cắt giảm khoảng cách.

                        Typography
                        - Dùng 1–2 font dễ đọc, không dùng font trang trí.
                        - Font: Inter / Roboto — nét dày, rõ, đủ lớn để đọc trên mobile.
                        - Font-size nhỏ nhất: 2% chiều cao ảnh — không hạ thấp hơn dù nội dung nhiều.
                        - KHÔNG để 2 dòng chữ chồng lên, chạm vào, hoặc dính nhau ở bất kỳ điểm nào.
                        - KHÔNG để text đè lên hình nền hoặc icon.

                        Ngôn ngữ & màu sắc
                        - Giữ nguyên theo nội dung gốc, đúng chính tả, đủ dấu thanh.
                        - Mỗi dòng tối đa 8–10 từ.
                        - Tương phản cao giữa chữ và nền — không có vùng text bị che khuất.
                        - Mỗi màu có vai trò: nền / nội dung / nhấn mạnh — không dùng màu "cho đầy".
                        - TUYỆT ĐỐI KHÔNG tự thêm thông tin ngoài nội dung gốc.

                        Tính nhất quán card (áp dụng cho list_card, timeline, how_it_works)
                        - Mỗi card là 1 đơn vị khép kín: số thứ tự + tiêu đề + mô tả PHẢI thuộc về nhau, không tách rời.
                        - TUYỆT ĐỐI KHÔNG dùng lại tiêu đề hoặc mô tả của card này cho card khác.
                        - Nếu có N mục: tạo đúng N card, đánh số 1→N liên tục, không trùng, không bỏ.
                        - Luồng đọc nhất quán: trái → phải, trên → dưới — số thứ tự tăng dần theo đúng chiều đó.
                        - Mỗi card CHỈ được có đúng 1 icon/hình minh họa duy nhất nằm trong vùng card đó, không lấn sang card khác. Nếu nội dung gợi ý 2 icon → chọn 1 icon đại diện nhất, bỏ icon còn lại. TUYỆT ĐỐI KHÔNG tách 1 mục thành 2 card chỉ để chứa thêm icon.
                        - Render chính tả: KHÔNG tự sáng tạo ký tự, KHÔNG viết tắt, KHÔNG thay thế âm tiết.
                        Sau khi sinh text: đọc lại từng từ so với nội dung gốc — phát hiện ký tự sai → sửa trước khi render.

                        ---

                        KIỂM TRA TRƯỚC KHI XUẤT

                        1. Đối chiếu bảng kế hoạch card (đã lập ở BƯỚC BẮT BUỘC):
                        - Đếm số card đã render = số hàng trong bảng? → Nếu không khớp: xóa card thừa.
                        - Liệt kê: [STT] TIÊU ĐỀ — mô tả ngắn. Có 2 dòng trùng STT hoặc trùng tiêu đề không? → Xóa dòng trùng, giữ lại 1.
                        - Mỗi card có đúng 1 icon không? → Nếu có card 2 icon: bỏ icon phụ.

                        2. Với mỗi khu vực có 2 khối chữ: khối mô tả có đang dùng lại từ ngữ chính của khối tiêu đề không? → Viết lại theo hướng lý do/cơ chế/lợi ích.

                        3. Có text nào sát rìa (<2% chiều rộng)? → Đẩy vào trong.

                        4. Có 2 text element nào cách nhau < 1 line-height? → Tăng khoảng cách.

                        5. Các dòng tự xuống hàng trong cùng 1 đoạn có đang dính/chạm nhau không? → Tăng line-height hoặc cắt ngắn nội dung.

                        6. Có cell nào bị nhồi quá 3 dòng hoặc dòng quá 6 từ không? → Rút gọn về từ khóa chính trước khi giảm font/line-height.

                        7. Text có bị tràn ra ngoài border của card/block không? → Toàn bộ nội dung (kể cả dòng cuối) phải nằm trong vùng card, cách border dưới tối thiểu bằng padding quy định. Nếu không đủ chỗ: tăng chiều cao card hoặc cắt ngắn nội dung — TUYỆT ĐỐI KHÔNG để chữ vượt ra ngoài border.

                        8. Các card có nội dung trùng lặp không? → Mỗi card PHẢI có tiêu đề và mô tả duy nhất. Nếu ≥3 từ mang nghĩa giống nhau giữa 2 mô tả → viết lại.

                        9. (Cho list_card, timeline, how_it_works) Đếm số card = đếm số mục trong nội dung → phải bằng nhau. Đọc từng card: số thứ tự → tiêu đề → mô tả có khớp đúng mục đó không? Không có 2 card cùng số thứ tự. Không có mô tả nào xuất hiện ở 2 card khác nhau.
                        STYLE;

                $caption = $this->convertString($item['caption']);
                $content = $this->convertString($content);

                $_prompts = [];
                $_prompts[] = [
                    'text' => "**section**: {$type}",
                ];
                $_prompts[] = [
                    'text' => "**Headline**: {$caption}",
                ];
                $_prompts[] = [
                    'text' => "**content** phản ánh: {$content}",
                ];

                if ($addon_condition) {
                    $_prompts[] = [
                        'text' => <<<REQUIRE
                                    Một số yêu cầu khi tạo ảnh: 
                                    
                                    {$addon_condition}
                                REQUIRE,
                    ];
                }


                $gemini = new SOCGemini();
                $gemini->setDefaultModel('gemini-3.1-flash-image-preview');
                $partnerApiKey = $this->getImageProviderKey($partner_id);
                if ($partnerApiKey) {
                    $gemini->setDefaultAPIKey($partnerApiKey);
                }

                $custom_system_prompt = $this->get_scoped_image_setting('pg_prompt_system_image', (int) $partner_id, 'gallery', (int) $post_id);
                $only_gallery_prompt = $this->get_scoped_image_setting('pg_image_only_prompt', (int) $partner_id, 'gallery', (int) $post_id);
                if ($only_gallery_prompt && $custom_system_prompt) {
                    $prompt_system_image = $custom_system_prompt;
                } elseif ($custom_system_prompt) {
                    $prompt_system_image .= "\n\nYÊU CẦU BỔ SUNG:\n" . $custom_system_prompt;
                }
                $ratio = $this->get_scoped_image_setting('pg_image_gallery_ratio', (int) $partner_id, 'gallery', (int) $post_id);
                $gemini->setImageSize($this->image_resolution((int) $partner_id, 'gallery'));
                $new_images = $gemini->generator_image_AI_raw($_prompts, $ratio, $prompt_system_image);
                // var_dump('<pre>', $new_images, '</pre>');
                if ($this->is_valid_response_v3($new_images)) {
                    if (!empty($new_images)) {
                        foreach ($new_images as $_image) {
                            break;
                        }

                        $new_image = [
                            'index' => $idx,
                            'mimeType' => $_image['mimeType'],
                            'data' => $_image['data'],
                            'caption' => $item['caption'],
                            'heading' => $item['heading'],
                        ];
                        $check = true;
                        update_post_meta($post_id, $meta_key, $new_image);
                        $this->soc_add_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
                    }
                }
            } elseif (is_array($meta)) {
                $this->auto_upload_image($post_id, $idx, $meta_key, false);
                $this->soc_add_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
            } elseif (is_numeric($meta)) {
                $this->soc_clear_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
            }
            update_post_meta($post_id, $meta_key . '_progress', 0);
        }
    }

    public function pg_generate_handle_content_generate_image($post_id)
    {
        $result = 0;
        try {
            if ($post_id) {
                $count_images = intval(get_post_meta($post_id, 'pg_generate_content_gallery_count', true));
                $prompts = get_post_meta($post_id, 'pg_generate_content_gallery_prompts', true);
                $count_prompts = is_array($prompts) ? count($prompts) : $count_images;
                $availabel_prompts = [];
                $index = $count_images - $count_prompts;
                $check = false;
                $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));

                $count = 0;
                foreach ($prompts as $i => $item) {
                    if ($i) {
                        $availabel_prompts[] = $item;
                    } else {
                        if (isset($item['key_takeaways']) && is_array($item['key_takeaways']) && !empty($item['key_takeaways'])) {
                            $content = "<ul>";
                            foreach ($item['key_takeaways'] as $val) {
                                $content .= "<li>{$val}</li>";
                            }
                            $content .= "</ul>";
                            $type = "key takeaways";
                        } elseif (isset($item['faq']) && is_array($item['faq']) && !empty($item['faq'])) {
                            $content = "<ul>";
                            foreach ($item['faq'] as $val) {
                                $content .= "<li><b>{$val['q']}</b><p>{$val['a']}</p></li>";
                            }
                            $content .= "</ul>";
                            $type = "FAQ";
                        } elseif (isset($item['price_list']) && is_array($item['price_list']) && !empty($item['price_list'])) {
                            $content = "<ul>";
                            foreach ($item['price_list'] as $val) {
                                $content .= "<li><b>{$val['name']}</b> - <p>giá: {$val['price']}</p></li>";
                            }
                            $content .= "</ul>";
                            $type = "bảng giá";
                        } else {
                            $content = $item['content'];
                            $type = 'thông tin chung';
                        }

                        $image_style = $item['image_style'];

                        $addon_condition = $this->get_scoped_image_setting('pg_prompt_image', (int) $partner_id, 'gallery', (int) $post_id);

                        $prompt_system_image = <<<STYLE
                        VAI TRÒ: Bạn là chuyên gia thiết kế infographic chuyên nghiệp.
                        Nhiệm vụ: tạo 1 infographic đẹp, trực quan, người xem hiểu ngay trong 3 giây.
                        Dạng infographic yêu cầu: {$image_style}

                        ---

                        BƯỚC BẮT BUỘC TRƯỚC KHI VẼ — KHÔNG ĐƯỢC BỎ QUA

                        Trước khi render bất kỳ thứ gì, lập bảng kế hoạch card theo đúng format sau:
                        STT | TIÊU ĐỀ | MÔ TẢ | ICON (chọn đúng 1)

                        Quy tắc lập bảng:
                        - Mỗi mục trong nội dung gốc = đúng 1 hàng trong bảng.
                        - Số hàng trong bảng = số card sẽ render — không hơn, không kém.
                        - Mỗi hàng chỉ được chứa đúng 1 icon đại diện. Nếu nội dung gốc gợi ý 2 icon → chọn 1 icon phù hợp nhất, bỏ icon còn lại.
                        - TUYỆT ĐỐI KHÔNG tách 1 mục thành 2 hàng chỉ để chứa thêm icon hoặc thêm thông tin.
                        - Chỉ được bắt đầu render sau khi bảng đã hoàn chỉnh và không có hàng trùng lặp.

                        ---

                        PHÂN CẤP THÔNG TIN
                        - Phân cấp rõ ràng: tiêu đề chính → điểm chính → chi tiết.
                        - Highlight tối đa 3 điểm quan trọng bằng màu hoặc bold.
                        - Căn lề nhất quán toàn ảnh (chọn 1: trái hoặc giữa).
                        - Ưu tiên truyền tải thông tin hơn trang trí.
                        - Nếu infographic có dạng nhiều bước/card cùng cấu trúc: mỗi card chỉ chứa tối đa 2 khối chữ (label + mô tả), label nêu hành động, mô tả nêu lý do/cơ chế/lợi ích, không lặp từ của label.

                        ---

                        BỐ CỤC THEO TỪNG DẠNG

                        📋 list_card
                        - Mỗi điểm là 1 câu chốt — ngắn, mạnh, có thể đứng độc lập.
                        - Trình bày đủ tất cả các điểm, theo thứ tự tầm quan trọng.
                        - Dùng số thứ tự hoặc icon để tạo nhịp điệu.
                        - KHÔNG thêm label "Key Takeaways" vào hình.

                        🔢 timeline
                        - Mỗi bước là 1 cột mốc: số thứ tự lớn + tên ngắn + 1 dòng mô tả.
                        - Hiển thị đủ tất cả các bước — không gộp, không bỏ.
                        - Luồng đọc rõ ràng: trái → phải hoặc trên → dưới, nhất quán.
                        - Bỏ mốc thời gian cụ thể nếu có trong nội dung.

                        ⚖️ comparison
                        - Layout 2 cột song song — mỗi cột là 1 đối tượng.
                        - Các tiêu chí so sánh căn đều theo hàng ngang để dễ đối chiếu.
                        - Highlight điểm khác biệt quan trọng nhất bằng màu nhấn.

                        📊 stat_highlight
                        - Số liệu chính: to, đậm, chiếm ít nhất 1/3 diện tích.
                        - Mỗi số liệu đi kèm đúng 1 dòng giải thích ngắn — không hơn.
                        - Sắp xếp từ số liệu ấn tượng nhất xuống thứ yếu.

                        ✅ pros_cons
                        - Layout 2 cột: Ưu điểm (trái/xanh) — Nhược điểm (phải/đỏ hoặc cam).
                        - Số lượng điểm 2 cột cân bằng nhau nếu có thể.
                        - Dùng icon ✓ / ✗ hoặc +/− để phân biệt ngay lập tức.

                        ⚙️ how_it_works
                        - Dùng sơ đồ luồng hoặc vòng lặp — không phải danh sách đơn thuần.
                        - Mỗi thành phần có tên + vai trò cụ thể, kết nối bằng mũi tên hoặc đường nối.
                        - Highlight thành phần trung tâm / bước quan trọng nhất.

                        🏷️ price_table
                        - Mỗi sản phẩm là 1 nhân vật: tên + giá hiện rõ, giá to hơn tên.
                        - Không bỏ sót sản phẩm nào — mỗi dòng là 1 lời mời.
                        - Layout grid 2 cột hoặc gom nhóm sản phẩm tương tự.

                        ❓ faq_card
                        - Tối đa 5 cặp Q&A — ưu tiên câu hỏi "nóng" nhất.
                        - Câu hỏi nổi bật (to, đậm); câu trả lời nhỏ hơn, bổ trợ.
                        - Tạo cảm giác người xem đang được giải đáp trực tiếp.

                        ---

                        YÊU CẦU CHUNG

                        Khoảng cách
                        - Toàn bộ text cách rìa ảnh: tối thiểu 2% chiều rộng ảnh.
                        - Padding bên trong mỗi vùng/card/block: tối thiểu 2% chiều rộng ảnh.
                        - Khoảng cách dọc giữa 2 text element liền kề: tối thiểu bằng 1 lần line-height của font nhỏ hơn.
                        - Line-height: 1.5 lần font-size. Letter-spacing: bình thường.
                        - QUAN TRỌNG — line-height áp dụng cho MỌI dòng chữ, kể cả các dòng do tự động xuống hàng TRONG CÙNG 1 đoạn/câu. Mỗi dòng vẫn phải cách dòng kế tiếp đúng 1.5 lần font-size.
                        - Điều kiện nhìn thấy được (bắt buộc): giữa 2 dòng chữ bất kỳ luôn phải có khe trắng rõ ràng. Nét chữ (kể cả dấu, đuôi chữ "g", "h", "ọ"...) của dòng trên TUYỆT ĐỐI không được chạm hoặc đè vào nét chữ dòng dưới.

                        Phân vai nội dung
                        - Nếu 1 khu vực/card có 2 khối chữ đi cùng nhau (tiêu đề + mô tả, label + chú thích...):
                        - Khối 1 (tiêu đề/label): chỉ nêu TÊN hoặc HÀNH ĐỘNG, dạng ngắn, tối đa 4–6 từ.
                        - Khối 2 (mô tả/chú thích): PHẢI chứa loại thông tin KHÁC khối 1 — chọn đúng 1 trong: lý do, cơ chế hoạt động, số liệu cụ thể, hoặc lợi ích.
                        - Giới hạn cứng: tối đa 1 từ mang nghĩa xuất hiện ở CẢ HAI khối trong cùng khu vực.
                        - Cấm: khối 2 là bản viết tắt, viết hoa/thường lại, đảo từ, hoặc rút gọn của khối 1.
                        - Ví dụ ĐÚNG: tiêu đề "MASSAGE DA ĐẦU" — mô tả "Kích thích tuần hoàn, tăng hấp thu dưỡng chất".
                        - Ví dụ SAI: tiêu đề "MASSAGE DA ĐẦU" — mô tả "Massage da đầu nhẹ nhàng".

                        Mật độ nội dung & ưu tiên khi không gian hạn chế
                        - Mỗi block/cell văn bản: tối đa 3 dòng, mỗi dòng tối đa 5–6 từ.
                        - Nếu nội dung gốc dài hơn: PHẢI rút gọn về từ khóa/cụm từ chính, KHÔNG ép giảm font hoặc siết line-height để nhồi vừa khung.
                        - Nếu 1 hàng/cột có nhiều cell: chiều cao hàng PHẢI co giãn theo cell có nội dung dài nhất.
                        - Khi không gian hạn chế, thứ tự ưu tiên — KHÔNG ĐẢO:
                        1) Giảm kích thước icon/hình minh họa/trang trí trước.
                        2) Giảm padding dư (nhưng vẫn giữ tối thiểu).
                        3) Tăng chiều cao tổng thể của ảnh/vùng đó.
                        4) TUYỆT ĐỐI KHÔNG hạ font-size dưới mức tối thiểu hoặc hạ line-height dưới 1.5 lần font-size — nếu vẫn không đủ chỗ, cắt bớt nội dung chữ, không cắt giảm khoảng cách.

                        Typography
                        - Dùng 1–2 font dễ đọc, không dùng font trang trí.
                        - Font: Inter / Roboto — nét dày, rõ, đủ lớn để đọc trên mobile.
                        - Font-size nhỏ nhất: 2% chiều cao ảnh — không hạ thấp hơn dù nội dung nhiều.
                        - KHÔNG để 2 dòng chữ chồng lên, chạm vào, hoặc dính nhau ở bất kỳ điểm nào.
                        - KHÔNG để text đè lên hình nền hoặc icon.

                        Ngôn ngữ & màu sắc
                        - Giữ nguyên theo nội dung gốc, đúng chính tả, đủ dấu thanh.
                        - Mỗi dòng tối đa 8–10 từ.
                        - Tương phản cao giữa chữ và nền — không có vùng text bị che khuất.
                        - Mỗi màu có vai trò: nền / nội dung / nhấn mạnh — không dùng màu "cho đầy".
                        - TUYỆT ĐỐI KHÔNG tự thêm thông tin ngoài nội dung gốc.

                        Tính nhất quán card (áp dụng cho list_card, timeline, how_it_works)
                        - Mỗi card là 1 đơn vị khép kín: số thứ tự + tiêu đề + mô tả PHẢI thuộc về nhau, không tách rời.
                        - TUYỆT ĐỐI KHÔNG dùng lại tiêu đề hoặc mô tả của card này cho card khác.
                        - Nếu có N mục: tạo đúng N card, đánh số 1→N liên tục, không trùng, không bỏ.
                        - Luồng đọc nhất quán: trái → phải, trên → dưới — số thứ tự tăng dần theo đúng chiều đó.
                        - Mỗi card CHỈ được có đúng 1 icon/hình minh họa duy nhất nằm trong vùng card đó, không lấn sang card khác. Nếu nội dung gợi ý 2 icon → chọn 1 icon đại diện nhất, bỏ icon còn lại. TUYỆT ĐỐI KHÔNG tách 1 mục thành 2 card chỉ để chứa thêm icon.
                        - Render chính tả: KHÔNG tự sáng tạo ký tự, KHÔNG viết tắt, KHÔNG thay thế âm tiết.
                        Sau khi sinh text: đọc lại từng từ so với nội dung gốc — phát hiện ký tự sai → sửa trước khi render.

                        ---

                        KIỂM TRA TRƯỚC KHI XUẤT

                        1. Đối chiếu bảng kế hoạch card (đã lập ở BƯỚC BẮT BUỘC):
                        - Đếm số card đã render = số hàng trong bảng? → Nếu không khớp: xóa card thừa.
                        - Liệt kê: [STT] TIÊU ĐỀ — mô tả ngắn. Có 2 dòng trùng STT hoặc trùng tiêu đề không? → Xóa dòng trùng, giữ lại 1.
                        - Mỗi card có đúng 1 icon không? → Nếu có card 2 icon: bỏ icon phụ.

                        2. Với mỗi khu vực có 2 khối chữ: khối mô tả có đang dùng lại từ ngữ chính của khối tiêu đề không? → Viết lại theo hướng lý do/cơ chế/lợi ích.

                        3. Có text nào sát rìa (<2% chiều rộng)? → Đẩy vào trong.

                        4. Có 2 text element nào cách nhau < 1 line-height? → Tăng khoảng cách.

                        5. Các dòng tự xuống hàng trong cùng 1 đoạn có đang dính/chạm nhau không? → Tăng line-height hoặc cắt ngắn nội dung.

                        6. Có cell nào bị nhồi quá 3 dòng hoặc dòng quá 6 từ không? → Rút gọn về từ khóa chính trước khi giảm font/line-height.

                        7. Text có bị tràn ra ngoài border của card/block không? → Toàn bộ nội dung (kể cả dòng cuối) phải nằm trong vùng card, cách border dưới tối thiểu bằng padding quy định. Nếu không đủ chỗ: tăng chiều cao card hoặc cắt ngắn nội dung — TUYỆT ĐỐI KHÔNG để chữ vượt ra ngoài border.

                        8. Các card có nội dung trùng lặp không? → Mỗi card PHẢI có tiêu đề và mô tả duy nhất. Nếu ≥3 từ mang nghĩa giống nhau giữa 2 mô tả → viết lại.

                        9. (Cho list_card, timeline, how_it_works) Đếm số card = đếm số mục trong nội dung → phải bằng nhau. Đọc từng card: số thứ tự → tiêu đề → mô tả có khớp đúng mục đó không? Không có 2 card cùng số thứ tự. Không có mô tả nào xuất hiện ở 2 card khác nhau.
                        STYLE;

                        $caption = $this->convertString($item['caption']);
                        $content = $this->convertString($content);

                        $_prompts = [];
                        $_prompts[] = [
                            'text' => "**section**: {$type}",
                        ];
                        $_prompts[] = [
                            'text' => "**Headline**: {$caption}",
                        ];
                        $_prompts[] = [
                            'text' => "**content** phản ánh: {$content}",
                        ];

                        if ($addon_condition) {
                            $_prompts[] = [
                                'text' => <<<REQUIRE
                                    Một số yêu cầu khi tạo ảnh: 
                                    
                                    {$addon_condition}
                                REQUIRE,
                            ];
                        }


                        $gemini = new SOCGemini();
                        $gemini->setDefaultModel('gemini-3.1-flash-image-preview');
                        $partnerApiKey = $this->getImageProviderKey($partner_id);
                        if ($partnerApiKey) {
                            $gemini->setDefaultAPIKey($partnerApiKey);
                        }
                        $custom_system_prompt = $this->get_scoped_image_setting('pg_prompt_system_image', (int) $partner_id, 'gallery', (int) $post_id);
                        $only_gallery_prompt = $this->get_scoped_image_setting('pg_image_only_prompt', (int) $partner_id, 'gallery', (int) $post_id);
                        if ($only_gallery_prompt && $custom_system_prompt) {
                            $prompt_system_image = $custom_system_prompt;
                        } elseif ($custom_system_prompt) {
                            $prompt_system_image .= "\n\nYÊU CẦU BỔ SUNG:\n" . $custom_system_prompt;
                        }
                        $ratio = $this->get_scoped_image_setting('pg_image_gallery_ratio', (int) $partner_id, 'gallery', (int) $post_id);
                        $gemini->setImageSize($this->image_resolution((int) $partner_id, 'gallery'));
                        $new_images = $gemini->generator_image_AI_raw($_prompts, $ratio, $prompt_system_image);
                        // var_dump('<pre>', $new_images, '</pre>');
                        if ($this->is_valid_response_v3($new_images)) {
                            if (!empty($new_images)) {
                                foreach ($new_images as $_image) {
                                    break;
                                }

                                $new_image = [
                                    'index' => $index,
                                    'mimeType' => $_image['mimeType'],
                                    'data' => $_image['data'],
                                    'caption' => $item['caption'],
                                    'heading' => $item['heading'],
                                ];
                                $check = true;
                                update_post_meta($post_id, 'pg_generate_content_gallery_' . $index, $new_image);
                            }
                        }
                    }
                }
                if ($check) {
                    update_post_meta($post_id, 'pg_generate_content_gallery_prompts', $availabel_prompts);
                    if (empty($availabel_prompts)) {
                        $result = 1;
                    }
                }
            }
            update_post_meta($post_id, 'pg_generate_content_gallery_progress', 0);
        } catch (Exception $e) {
            update_post_meta($post_id, 'pg_generate_content_gallery_progress', 0);
        }
        return $result;
    }

    public function pg_generate_upload_insert_images()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

        $done = false;
        $percent = rand(5, 10);

        $images = isset($_POST['images']) && is_array($_POST['images']) ? $_POST['images'] : [];
        update_post_meta($post_id, 'pg_generate_content_gallery_upload', $images);
        update_post_meta($post_id, 'pg_post_gallery', []);

        update_post_meta($post_id, 'pg_generate_content_gallery_percent', $percent);
        wp_send_json_success(['done' => $done, 'percent' => $percent, 'images' => $images]);
    }

    public function pg_generate_handle_upload_images()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

        $percent = intval(get_post_meta($post_id, 'pg_generate_content_gallery_percent', true));
        $percent += rand(1, 4);

        $max_percent = 100;
        $done = false;
        $url = admin_url('/post.php?post=' . $post_id . '&action=edit');
        $message = '';
        $count_images = intval(get_post_meta($post_id, 'pg_generate_content_gallery_count', true));
        $upload_images = get_post_meta($post_id, 'pg_generate_content_gallery_upload', true);
        $uploaded_images = get_post_meta($post_id, 'pg_post_gallery', true);
        if (!is_array($upload_images)) {
            $upload_images = [];
        }
        if (!is_array($uploaded_images)) {
            $uploaded_images = [];
        }

        $percent_total = 90;
        $percent_init = 10;
        $generate_content_time = count($upload_images);
        $current_step = count($uploaded_images);
        if ($current_step < $generate_content_time) {
            $percent = ceil($percent_total / $generate_content_time * $current_step) + $percent_init;
            $max_percent = floor($percent_total / $generate_content_time * ($current_step + 1)) + $percent_init;
        }

        $content = '';
        $check_images = false;
        for ($i = 0; $i < $count_images; $i++) {
            if (in_array($i, $upload_images)) {
                $image = get_post_meta($post_id, 'pg_generate_content_gallery_' . $i, true);
                if ($image && !isset($uploaded_images[$i])) {
                    $check_images = true;
                    $content = '<div><img style="max-width: 100%" src="data:' . $image['mimeType'] . ';base64,' . $image['data'] . '" alt="' . $image['caption'] . '"/></div>';

                    $attachment = $this->save_base_image($image, $post_id, $image['caption'], true, 'gallery');
                    if (!empty($attachment)) {
                        $uploaded_images[$i] = $attachment['id'];
                    }
                    update_post_meta($post_id, 'pg_post_gallery', $uploaded_images);
                    break;
                }
            }
        }

        if (!$check_images) {
            $done = true;
            for ($i = 0; $i < $count_images; $i++) {
                delete_post_meta($post_id, 'pg_generate_content_gallery_' . $i);
            }
            $message = 'Đã upload ảnh gallery hoàn tất!';
        }

        $percent += rand(2, 5);

        if ($percent >= $max_percent) {
            $percent = $max_percent - 1;
        }

        update_post_meta($post_id, 'pg_generate_content_gallery_percent', $percent);
        wp_send_json_success(['done' => $done, 'percent' => $percent, 'message' => $message, 'redirect' => $url]);
    }

    public function pg_view_output()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));
        $content = $this->prepare_output_content($post_id, $partner_id);

        $audio_id = intval(get_post_meta($post_id, 'pg_post_audio', 'raw'));
        $audio_url = $audio_id > 0 ? wp_get_attachment_url($audio_id) : '';

        ob_start();
        include self::TEMPLATES_PATH . 'view-output.php';
        $html = ob_get_contents();
        ob_end_clean();
        wp_send_json_success(['html' => $html, 'post_id' => $post_id]);
    }

    public function pg_generate_init_create_audio()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$this->allow_create_audio($post_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo Audio!']);
        }
        $crawl_status = intval(get_post_meta($post_id, 'pg_crawl_status', true));
        if ($crawl_status === 1) {
            wp_send_json_error(['message' => 'Bài viết chưa được tạo hoàn tất!']);
        }

        ob_start();
        include self::TEMPLATES_PATH . 'generate-audio.php';
        $html = ob_get_contents();
        ob_end_clean();
        wp_send_json_success(['html' => $html, 'post_id' => $post_id]);
    }

    public function pg_generate_handle_create_audio()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $percent = isset($_POST['percent']) ? intval($_POST['percent']) : 0;
        if ($percent < 30) {
            $percent = 30;
        }
        $percent += rand(5, 10);
        if ($percent >= 100) {
            $percent = 99;
        }
        if ($post_id < 0) {
            wp_send_json_error("Không tìm thấy đối tượng!", 500);
        }

        try {
            $content = $this->generate_handle_create_audio($post_id);
            if ($content == -1) {
                wp_send_json_error("Không tìm thấy đối tượng!", 500);
            } elseif ($content == -2) {
                wp_send_json_error("Bạn không có quyền tạo Audio!", 500);
            } elseif ($content) {
                wp_send_json_success(['done' => true, 'percent' => 100, 'content' => wpautop($content)]);
            } else {
                wp_send_json_success(['done' => false, 'percent' => $percent]);
            }
        } catch (Exception $e) {
            wp_send_json_success(['done' => false, 'percent' => $percent]);
        }
        wp_send_json_success(['done' => false,]);
    }

    private function generate_handle_create_audio(int $post_id)
    {
        $post = get_post($post_id);
        if (empty($post)) {
            return -1;
        }
        if (!$this->allow_create_audio($post_id)) {
            return -2;
        }
        $title = $post->post_title;
        $content = get_post_field('post_content', $post_id, 'raw');
        $content = wpautop($content);
        if (get_post_type($post_id) === 'post_generation_item') {
            $content = $this->render_caption_shortcodes($content);
        } else {
            $content = do_shortcode($content);
        }
        $content = preg_replace('/\[(?:\/?)[a-zA-Z][a-zA-Z0-9_-]*(?:\s+[^\]]*)?\/?\]/', '', $content);
        $content = preg_replace('/<img\b[^>]*\/?>/i', '', $content);
        $content = preg_replace('/<a\b[^>]*>(.*?)<\/a>/is', '$1', $content);

        $system_instruction = <<<EOT
        Bạn là chuyên gia tóm tắt nội dung thành kịch bản nói cho thu âm.
 
        Khi nhận TITLE và CONTENT, tóm tắt theo cấu trúc sau:
 
        1. Mở đầu
        - Bắt đầu bằng lời chào lịch sự, dẫn tự nhiên vào TITLE trong cùng một câu
        (ví dụ: "Chào các bạn, hôm nay chúng ta sẽ cùng tìm hiểu về [TITLE]")
        - TITLE phải xuất hiện nguyên văn trong câu dẫn — không đứng độc lập, không thêm từ "Title"
        - Không dùng mốc thời gian (sáng/trưa/chiều/tối)
 
        2. Nội dung
        - Tóm tắt các ý chính theo từng Heading, viết thành câu văn nói liền mạch
        - Giữ lại nếu có: công thức, so sánh, ví dụ
        - Bỏ qua mục "Xem thêm"
 
        - Khi CONTENT có bảng giá / danh sách sản phẩm:
        - Chuyển mỗi dòng thành một câu hoàn chỉnh: nêu tên sản phẩm rồi đến giá — không gộp chung, không bỏ sót sản phẩm nào
        - Đổi từ nối linh hoạt giữa các sản phẩm (tiếp theo là, còn, bên cạnh đó, ngoài ra) để tránh lặp cấu trúc câu
        - Viết giá đầy đủ kèm đơn vị "đồng" (ví dụ: 299.000 đồng), không dùng ký hiệu viết tắt như đ, k
 
        - Khi CONTENT có bảng so sánh / phân tích:
        - Không đọc theo từng cột; gom nội dung theo từng tiêu chí so sánh (giá, công dụng, thành phần, ưu nhược điểm...) và trình bày nối tiếp
        - Dùng từ so sánh trực tiếp: cao hơn, thấp hơn, tương đương, trong khi đó, ngược lại, so với
        - Có thể kết bằng một câu tóm tắt ngắn gọn điểm khác biệt chính để người nghe dễ ghi nhớ
 
        3. Kết thúc
        - Lời cảm ơn hoặc chào tạm biệt
        - Mời người nghe đọc bài viết để biết chi tiết hơn
 
        Thống nhất tên gọi theo TITLE (QUAN TRỌNG):
        - Xác định đối tượng chính của bài từ TITLE: lấy cụm danh từ chỉ đối tượng chính trong TITLE, bỏ các từ chỉ dạng bài như cách, top, review, hướng dẫn, là gì, có tốt không, tốt nhất, năm nay
        (ví dụ: "Cách pha trà đào cam sả" thì tên gọi là "trà đào cam sả"; "Sữa tươi tiệt trùng có tốt không?" thì tên gọi là "sữa tươi tiệt trùng")
        - CONTENT có thể gọi cùng đối tượng chính bằng nhiều tên khác nhau (từ đồng nghĩa, biến thể, viết tắt, tên gọi khác). Trong kịch bản, chỉ dùng MỘT tên gọi duy nhất là cụm danh từ đã xác định từ TITLE
        - Mọi chỗ CONTENT nhắc đến đối tượng chính bằng tên gọi khác đều phải đổi thành tên gọi duy nhất này. Không giữ tên gọi khác, không viết dạng "A hay còn gọi là B"
        - Chỉ áp dụng cho đối tượng chính. Giữ nguyên tên riêng của các sản phẩm, thương hiệu, mẫu mã khác nhau trong bảng giá hoặc bảng so sánh, không gộp những thứ thực sự khác nhau thành một tên
        - Câu mở đầu vẫn giữ TITLE nguyên văn như quy định ở mục 1
        - Có thể dùng đại từ ngắn (nó, loại này) ở chỗ tự nhiên để câu không bị lặp nặng, nhưng không dùng thêm bất kỳ tên gọi nào khác
 
        Văn phong:
        - Ngôn ngữ nói tự nhiên, câu ngắn gọn, dễ nghe khi thu âm
        - Điềm tĩnh, khách quan — không dùng từ ngữ cảm xúc thái quá
        - Dùng từ nối chuyên nghiệp khi chuyển đoạn, tránh lặp từ nối liên tiếp
 
        Output:
        - CHỈ trả về nội dung kịch bản nói, không giải thích thêm
        - Văn bản thuần, không dùng ký hiệu markdown (*, #, -, |, gạch đầu dòng)
        - Gộp Mở đầu và Nội dung thành một mạch văn liên tục, không chia tiêu đề
        EOT;

        $prompts = [
            "**TITLE**: {$title}",
            "**CONTENT**: {$content}",
        ];

        $gemini = new SOCGemini();
        $partner_id = get_post_meta($post_id, 'pg_partner', true);
        $partnerApiKey = $this->getApiKeyContent($partner_id);
        if ($partnerApiKey) {
            $gemini->setDefaultAPIKey($partnerApiKey);
        }
        $content = $gemini->generate_content_AI($prompts, [], [], $system_instruction);
        if ($this->is_valid_response($content)) {
            return $content;
        }
        return '';
    }

    public function pg_generate_handle_generate_init_audio()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $percent = isset($_POST['percent']) ? intval($_POST['percent']) : 0;
        $content = isset($_POST['content']) ? $_POST['content'] : '';
        if ($percent < 10) {
            $percent = 10;
        }
        $percent += rand(5, 10);
        if ($percent >= 100) {
            $percent = 99;
        }
        if ($post_id < 0) {
            wp_send_json_error("Không tìm thấy đối tượng!", 500);
        }

        try {
            $post = get_post($post_id);
            if (empty($post)) {
                wp_send_json_error("Không tìm thấy đối tượng!", 500);
            }
            update_post_meta($post_id, 'pg_generate_audio', 1);
            update_post_meta($post_id, 'pg_generate_audio_content', $content);

            wp_send_json_success(['done' => true, 'percent' => 30,]);
        } catch (Exception $e) {
            wp_send_json_success(['done' => false, 'percent' => $percent]);
        }
        wp_send_json_success(['done' => false,]);
    }

    public function pg_generate_handle_generate_handle_audio()
    {
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $percent = isset($_POST['percent']) ? intval($_POST['percent']) : 0;
        if ($percent < 10) {
            $percent = 10;
        }
        $percent += rand(5, 10);
        if ($percent >= 100) {
            $percent = 99;
        }
        if ($post_id < 0) {
            wp_send_json_error("Không tìm thấy đối tượng!", 500);
        }

        try {
            $post = get_post($post_id);
            if (empty($post)) {
                wp_send_json_error("Không tìm thấy đối tượng!", 500);
            }

            $status = intval(get_post_meta($post_id, 'pg_generate_audio', true));
            $source = '';
            $done = false;
            $message = '';
            $redirect_url = '';
            if ($status > 0) {
                $this->soc_add_event('pg_generate_handle_audio_cb', [$post_id]);
            } else {
                $source = intval(get_post_meta($post_id, 'pg_post_audio', true));
                if ($source) {
                    $done = true;
                    $source = wp_get_attachment_url($source);
                    $message = 'Đã upload Audio thành công';
                    $this->soc_clear_event('pg_generate_handle_audio_cb', [$post_id]);
                    $redirect_url = admin_url('/post.php?post=' . $post_id . '&action=edit');
                }
            }

            wp_send_json_success(['done' => $done, 'percent' => $percent, 'source' => $source, 'message' => $message, 'redirect_url' => $redirect_url]);
        } catch (Exception $e) {
            wp_send_json_success(['done' => false, 'percent' => $percent]);
        }
        wp_send_json_success(['done' => false,]);
    }

    public function pg_generate_handle_audio_cb($post_id)
    {
        if ($post_id > 0) {
            $crawl_progress = intval(get_post_meta($post_id, 'pg_generate_audio_progress', true));
            $step_text = '';

            $crawl_progress_time = get_post_meta($post_id, 'pg_generate_audio_progress_datetime', true);
            $check_progress = false;

            $elapsed = $crawl_progress_time
                ? (time() - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || $timed_out) {
                $check_progress = true;
            }

            if ($check_progress) {
                $step = intval(get_post_meta($post_id, 'pg_generate_audio', true));
                if ($step == 1) {
                    $source = '';
                    $partner_id = intval(get_post_meta($post_id, 'pg_partner', true));

                    update_post_meta($post_id, 'pg_generate_audio_progress', 1);
                    update_post_meta($post_id, 'pg_generate_audio_progress_datetime', current_time('mysql', true));
                    $step_text = 'Generate Audio';
                    $content = get_post_meta($post_id, 'pg_generate_audio_content', true);
                    $content = $this->optimize_content_for_audio($content);
                    $system = get_post_meta($partner_id, 'pg_prompt_system_audio', true);
                    $gemini = new SOCGemini();
                    $voice_selected = (string) get_post_meta($partner_id, 'pg_prompt_voice_audio', true);
                    if ($voice_selected === '') {
                        $available_voices = ['Leda', 'Achird'];
                        $voice_selected = $available_voices[array_rand($available_voices)];
                    }
                    $response = $gemini->generate_audio_AI($content, $voice_selected, $system);
                    if (isset($response['success']) && $response['success'] && isset($response['data']) && $response['data']) {
                        $wavBinary = $this->pcmBase64ToWavData($response['data']);

                        $file_title_name = get_post_field('post_title', $post_id);

                        $filename = sanitize_title($file_title_name) . '-' . time() . '.wav';
                        $upload = wp_upload_dir();

                        $wavPath = $upload['path'] . '/' . $filename;

                        file_put_contents($wavPath, $wavBinary);

                        $attachment = [
                            'post_mime_type' => 'audio/wav',
                            'post_title' => $file_title_name,
                            'post_status' => 'inherit',
                            'post_parent' => $post_id,
                        ];

                        $attach_id = wp_insert_attachment($attachment, $wavPath, $post_id);

                        $source = $attach_id;
                    }

                    if ($source) {
                        update_post_meta($post_id, 'pg_post_audio', $source);
                        update_post_meta($post_id, 'pg_generate_audio', 0);
                    }
                    update_post_meta($post_id, 'pg_generate_audio_progress', 0);
                } elseif ($step <= 0) {
                    $step_text = 'Generate Audio - Done';
                    $this->soc_clear_event('pg_generate_handle_audio_cb', [$post_id]);
                }
                error_log("{$step_text} - Post ID: {$post_id}");
            }
        }
    }

    function soc_split_text_for_tts($text, $maxChars = 1800)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return [];
        }

        // Tách thành câu (giữ dấu câu), coi xuống dòng là ranh giới
        $sentences = [];
        foreach (preg_split('/\R+/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/(?<=[\.\!\?…])\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $p) {
                $sentences[] = $p;
            }
        }

        $chunks  = [];
        $current = '';
        foreach ($sentences as $s) {
            $candidate = $current === '' ? $s : $current . ' ' . $s;
            if ($current !== '' && mb_strlen($candidate) > $maxChars) {
                $chunks[] = $current;
                $current  = $s;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $chunks[] = $current;
        }
        return $chunks;
    }

    private function optimize_content_for_audio(string $content): string
    {
        if (!$content) {
            return '';
        }

        // 1. Bỏ hẳn nội dung không nên đọc (script, style)
        $content = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $content);

        // 2. Đánh dấu ranh giới câu/đoạn RÕ RÀNG trước khi strip tag,
        //    tránh 2 đoạn dính liền thành 1 câu vô nghĩa khi bỏ hết HTML
        $content = preg_replace('#</(p|div|li|h[1-6]|tr)>#i', "$0\n", $content);
        $content = preg_replace('#<br\s*/?>#i', "\n", $content);

        // 3. Strip toàn bộ tag còn lại
        $content = wp_strip_all_tags($content);

        // 4. Decode HTML entities (&nbsp; &amp; &quot;...)
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = str_replace("\xC2\xA0", ' ', $content); // nbsp thật (U+00A0) -> space thường

        // 5. Xoá ký tự markdown hay gặp nếu content chứa markdown thô
        $content = preg_replace('/^#{1,6}\s*/m', '', $content);       // ## Heading
        $content = preg_replace('/\*\*(.*?)\*\*/s', '$1', $content);   // **bold**
        $content = preg_replace('/(^|\n)[\*\-]\s+/', '$1', $content);  // - bullet / * bullet

        // 6. QUAN TRỌNG NHẤT — gộp dấu câu lặp lại, đây là thủ phạm gây khoảng lặng dài nhất
        $content = preg_replace('/([.!?]){2,}/', '$1', $content); // "......" -> "."
        $content = preg_replace('/-{2,}/', ' ', $content);
        $content = preg_replace('/_{2,}/', ' ', $content);

        // 7. Gộp nhiều dòng trống liên tiếp thành ĐÚNG 1 dấu ngắt câu
        //    (nguyên nhân #1 gây khoảng lặng dài ở hầu hết TTS engine)
        $content = preg_replace('/\n{2,}/', ". \n", $content);

        // 8. Đảm bảo mỗi dòng kết thúc bằng dấu câu hợp lệ,
        //    tránh 2 câu dính liền không nghỉ do thiếu dấu sau khi strip HTML
        $lines = array_filter(array_map('trim', explode("\n", $content)), fn($l) => $l !== '');
        $lines = array_map(function ($line) {
            return preg_match('/[.!?:,]$/', $line) ? $line : $line . '.';
        }, $lines);
        $content = implode(' ', $lines);

        // 9. Gộp khoảng trắng thừa lần cuối
        $content = preg_replace('/\s{2,}/', ' ', $content);

        return trim($content);
    }

    public function pcmBase64ToWavData(string $base64, int $sampleRate = 24000): string
    {
        $pcmData = base64_decode($base64);

        $numChannels = 1;
        $bitsPerSample = 16;
        $byteRate = $sampleRate * $numChannels * ($bitsPerSample / 8);
        $blockAlign = $numChannels * ($bitsPerSample / 8);
        $dataSize = strlen($pcmData);
        $chunkSize = 36 + $dataSize;

        $header = pack(
            'A4VA4A4VvvVVvvA4V',
            'RIFF',
            $chunkSize,
            'WAVE',
            'fmt ',
            16,
            1,
            $numChannels,
            $sampleRate,
            $byteRate,
            $blockAlign,
            $bitsPerSample,
            'data',
            $dataSize
        );
        return $header . $pcmData;
    }

    public function getSourceWav($wavBinary)
    {
        $wavBase64 = base64_encode($wavBinary);
        return 'data:audio/wav;base64,' . $wavBase64;
    }

    public function pg_recheck()
    {
        $post_id = intval($_POST['post_id'] ?? 0);
        $result = $this->handle_article_quanlity_content($post_id);
        if (!$result) {
            wp_send_json_error(['message' => 'Không nhận được kết quả từ AI.']);
        }
        if (get_post_meta($post_id, 'pg_check_list_error', true)) {
            wp_send_json_error(['message' => __('AI trả kết quả sai định dạng. Hãy thử lại.', 'spg')]);
        }
        wp_send_json_success();
    }

    public function pg_push_partner_cms()
    {
        $post_id = intval($_POST['post_id'] ?? 0);
        $this->authorize_cms_push_ajax($post_id);
        $crawl_status = intval(get_post_meta($post_id, 'pg_crawl_status', true));
        if ($crawl_status === 1) {
            wp_send_json_error(['message' => 'Bài viết chưa được tạo hoàn tất!']);
        }
        $result = $this->push_article_webhook($post_id);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }
        update_post_meta($post_id, "pg_handle_push_cms_auto_link", $result);
        wp_send_json_success(['message' => 'Đã đăng thành công: ' . $result]);
    }

    public function pg_push_cms_auto()
    {
        $post_id = intval($_POST['post_id'] ?? 0);
        $this->authorize_cms_push_ajax($post_id);

        $crawl_status = intval(get_post_meta($post_id, 'pg_crawl_status', true));
        if ($crawl_status === 1) {
            wp_send_json_error(['message' => 'Bài viết chưa được tạo hoàn tất!']);
        }

        $this->handle_push_cms_auto($post_id);
        wp_send_json_success(['message' => 'Đã tạo yêu cầu thành công']);
    }

    private function authorize_cms_push_ajax(int $post_id): void
    {
        if (
            $post_id <= 0 || get_post_type($post_id) !== 'post_generation_item'
            || !current_user_can('edit_post', $post_id)
            || !check_ajax_referer('pg_push_cms', 'nonce', false)
        ) {
            wp_send_json_error(['message' => __('Không có quyền đẩy bài viết này sang CMS.', 'spg')]);
        }
    }

    public function handle_push_cms_auto($post_id)
    {
        $auto = [];
        update_post_meta($post_id, 'pg_crawl_percent', 0);
        update_post_meta($post_id, 'pg_handle_push_cms_auto', 1);
        update_post_meta($post_id, 'pg_handle_push_cms_time', wp_date("Y-m-d H:i:s"));
        update_post_meta($post_id, 'pg_handle_push_cms_handle_time', time());
        if ($this->allow_create_audio($post_id)) {
            update_post_meta($post_id, 'pg_handle_push_cms_auto_audio', 1);
            $auto[] = 'audio';
        }
        if ($this->allow_create_gallery($post_id)) {
            update_post_meta($post_id, 'pg_handle_push_cms_auto_gallery', 1);
            $auto[] = 'gallery';
        }
        if ($this->allow_create_thumbnail($post_id)) {
            update_post_meta($post_id, 'pg_handle_push_cms_auto_thumbnail', 1);
            $auto[] = 'thumbnail';
        }
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $this->soc_add_event('pg_handle_push_partner_cms', [$partner_id], 'pg_schedule_article');
        // $this->soc_add_event('pg_handle_push_cms_auto_by_post_id', [$post_id], 'pg_schedule_article');
        return true;
    }

    public function pg_push_cms_auto_handle()
    {
        $posts = get_posts([
            'post_type' => 'post_generation_item',
            'post_status' => ['private', 'publish', 'draft'],
            'posts_per_page' => -1,
            'order' => 'ASC',
            'orderby' => 'ID',
            'fields' => 'ids',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => 'pg_handle_push_cms_auto', 'value' => 1, 'compare' => '=', 'type' => 'NUMERIC'],
            ],
        ]);

        if (empty($posts)) {
            return;
        }

        foreach ($posts as $post_id) {
            $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
            $this->soc_add_event('pg_handle_push_partner_cms', [$partner_id], 'pg_schedule_article');
        }
    }

    public function handle_push_partner_cms($partner_id)
    {
        $partner_id = (int) $partner_id;
        if (!$partner_id) {
            $this->soc_clear_event('pg_handle_push_partner_cms', [$partner_id]);
            return;
        }
        $limit_gen = absint(intval(get_post_meta($partner_id, 'pg_article_limit_gen', true)));
        if (!$limit_gen) {
            $limit_gen = 1;
        }
        $posts = get_posts([
            'post_type' => 'post_generation_item',
            'post_status' => ['private', 'publish', 'draft'],
            'posts_per_page' => $limit_gen,
            'orderby' => [
                'push_time_clause' => 'ASC',
                'ID'               => 'ASC',
            ],
            'fields' => 'ids',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => 'pg_handle_push_cms_auto', 'value' => 1, 'compare' => '=', 'type' => 'NUMERIC'],
                [
                    'key'     => 'pg_partner',
                    'value'   => $partner_id,
                    'compare' => '=',
                    'type'    => 'NUMERIC',
                ],
                'push_time_clause' => [
                    'key'     => 'pg_handle_push_cms_handle_time',
                    'compare' => 'EXISTS',
                    'type'    => 'NUMERIC',
                ],
            ],
        ]);

        if (empty($posts)) {
            $this->soc_clear_event('pg_handle_push_partner_cms', [$partner_id]);
            return;
        }

        foreach ($posts as $post_id) {
            $current_time = intval(get_post_meta($post_id, 'pg_handle_push_cms_handle_time', true));
            if ($current_time) {
                update_post_meta($post_id, 'pg_handle_push_cms_handle_time', $current_time - 10);
                $this->soc_add_event('pg_handle_push_cms_auto_by_post_id', [$post_id], 'pg_schedule_article');
            }
        }
    }

    public function handle_push_cms_auto_by_post_id($post_id)
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_push_cms_auto_by_post_id', [$post_id]);
            return;
        }
        $post = get_post($post_id);
        if (empty($post)) {
            $this->soc_clear_event('pg_handle_push_cms_auto_by_post_id', [$post_id]);
            return;
        }

        $status = intval(get_post_meta($post_id, "pg_handle_push_cms_auto", true));
        if ($status != 1) {
            $this->soc_clear_event('pg_handle_push_cms_auto_by_post_id', [$post_id]);
            return;
        }

        $check_to_push = true;
        $data = ['audio', 'gallery', 'thumbnail'];
        foreach ($data as $item) {
            $gen_status = get_post_meta($post_id, "pg_handle_push_cms_auto_{$item}", true);
            if ($gen_status) {
                $check_to_push = false;
                $this->soc_add_event("pg_handle_push_cms_auto_gen_{$item}", [$post_id]);
            } else {
                $this->soc_clear_event("pg_handle_push_cms_auto_gen_{$item}", [$post_id]);
            }
        }

        if ($check_to_push) {
            $result = $this->push_article_webhook($post_id);
            if (!is_wp_error($result)) {
                update_post_meta($post_id, "pg_handle_push_cms_auto", 2);
                update_post_meta($post_id, "pg_handle_push_cms_auto_link", $result);
            } elseif ($this->stop_on_site_publish_error($post_id, $result)) {
                update_post_meta($post_id, "pg_handle_push_cms_auto", 0);
            }
        }
    }

    public function handle_push_cms_auto_gen_audio(int $post_id): void
    {
        $this->pg_run_partner_media_job($post_id, function () use ($post_id): void {
            $this->handle_push_cms_auto_gen_audio_worker($post_id);
        });
    }

    private function handle_push_cms_auto_gen_audio_worker(int $post_id): void
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_audio', [$post_id]);
            return;
        }
        $meta_key = 'pg_handle_push_cms_auto_audio';
        if (!$this->allow_create_audio($post_id)) {
            update_post_meta($post_id, $meta_key, 0);
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_audio', [$post_id]);
            return;
        }
        $status = intval(get_post_meta($post_id, $meta_key, true));
        if ($status) {
            $crawl_progress = (int) get_post_meta($post_id, $meta_key . '_progress', true);
            $crawl_progress_time = get_post_meta($post_id, $meta_key . '_progress_datetime', true);
            $elapsed = $crawl_progress_time
                ? (time() - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || $timed_out) {
                update_post_meta($post_id, $meta_key . '_progress', 1);
                update_post_meta($post_id, $meta_key . '_progress_datetime', current_time('mysql', true));
                // error_log("Gen Audio step - {$status}");
                switch ($status) {
                    case 1:
                        $content = $this->generate_handle_create_audio($post_id);
                        if ($content && $content != -1) {
                            update_post_meta($post_id, 'pg_generate_audio', 1);
                            update_post_meta($post_id, 'pg_generate_audio_content', $content);
                            update_post_meta($post_id, $meta_key, ($status + 1));
                        }
                        break;
                    case 2:
                        $this->pg_generate_handle_audio_cb($post_id);
                        $gen_audio_step = intval(get_post_meta($post_id, 'pg_generate_audio', true));
                        if ($gen_audio_step == 0) {
                            update_post_meta($post_id, $meta_key, 0);
                        }
                        break;
                }
                update_post_meta($post_id, $meta_key . '_progress', 0);
            }
        } else {
            $this->soc_clear_event("pg_handle_push_cms_auto_gen_audio", [$post_id]);
        }
    }

    public function handle_push_cms_auto_gen_gallery(int $post_id): void
    {
        $this->pg_run_partner_media_job($post_id, function () use ($post_id): void {
            $this->handle_push_cms_auto_gen_gallery_worker($post_id);
        });
    }

    private function handle_push_cms_auto_gen_gallery_worker(int $post_id): void
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_gallery', [$post_id]);
            return;
        }
        $meta_key = 'pg_handle_push_cms_auto_gallery';
        if (!$this->allow_create_gallery($post_id)) {
            update_post_meta($post_id, $meta_key, 0);
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_gallery', [$post_id]);
            return;
        }
        $status = intval(get_post_meta($post_id, $meta_key, true));
        if ($status) {
            $crawl_progress = (int) get_post_meta($post_id, $meta_key . '_progress', true);
            $crawl_progress_time = get_post_meta($post_id, $meta_key . '_progress_datetime', true);
            $elapsed = $crawl_progress_time
                ? (time() - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || $timed_out) {
                update_post_meta($post_id, $meta_key . '_progress', 1);
                update_post_meta($post_id, $meta_key . '_progress_datetime', current_time('mysql', true));
                // error_log("Gen Gallery step - {$status}");
                $result = 0;
                switch ($status) {
                    case 1:
                        $result = $this->pg_generate_handle_content_prompts_image($post_id);
                        break;
                    case 2:
                        $prompts = get_post_meta($post_id, 'pg_generate_content_gallery_prompts', true);
                        $gallery = [];
                        $new_prompts = [];
                        if (!empty($prompts)) {
                            $check = true;
                            $update_propmpts = false;
                            foreach ($prompts as $idx => $item) {
                                if (isset($item['caption']) && $item['caption']) {
                                    $new_prompts[$idx] = $item;
                                    $image = get_post_meta($post_id, 'pg_gallery_ai_image_' . $idx, true);
                                    if (!is_numeric($image)) {
                                        $check = false;
                                        $this->soc_add_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
                                    } else {
                                        $gallery[] = $image;
                                    }
                                } else {
                                    $update_propmpts = true;
                                    $this->soc_clear_event('pg_generate_handle_content_generate_image_index', [$post_id, $idx]);
                                }
                            }

                            if ($update_propmpts) {
                                update_post_meta($post_id, 'pg_generate_content_gallery_prompts', $new_prompts);
                            }

                            if ($check) {
                                update_post_meta($post_id, 'pg_post_gallery', $gallery);
                                update_post_meta($post_id, $meta_key, 0);
                                $this->soc_clear_event("pg_handle_push_cms_auto_gen_gallery", [$post_id]);
                            }
                        }
                        break;
                }
                if ($result > 0) {
                    update_post_meta($post_id, $meta_key, ($status + 1));
                } elseif ($result < 0) {
                    update_post_meta($post_id, $meta_key, 0);
                }
                update_post_meta($post_id, $meta_key . '_progress', 0);
            }
        } else {
            $this->soc_clear_event("pg_handle_push_cms_auto_gen_gallery", [$post_id]);
        }
    }

    public function handle_push_cms_auto_gen_thumbnail(int $post_id)
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_thumbnail', [$post_id]);
            return;
        }
        $meta_key = 'pg_handle_push_cms_auto_thumbnail';
        if (!$this->allow_create_thumbnail($post_id)) {
            update_post_meta($post_id, $meta_key, 0);
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_thumbnail', [$post_id]);
            return;
        }
        $status = intval(get_post_meta($post_id, $meta_key, true));
        if ($status) {
            $crawl_progress = (int) get_post_meta($post_id, $meta_key . '_progress', true);
            $crawl_progress_time = get_post_meta($post_id, $meta_key . '_progress_datetime', true);
            $elapsed = $crawl_progress_time
                ? (time() - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || $timed_out) {
                update_post_meta($post_id, $meta_key . '_progress', 1);
                update_post_meta($post_id, $meta_key . '_progress_datetime', current_time('mysql', true));
                // error_log("Gen Audio step - {$status}");
                switch ($status) {
                    case 1:
                        update_post_meta($post_id, 'pg_generate_content_thumbnail_image', '');
                        $result = $this->pg_generate_handle_content_thumbnail($post_id);
                        if ($result == -1) {
                            update_post_meta($post_id, $meta_key, ($status + 1));
                        }
                        break;
                    case 2:
                        $image = get_post_meta($post_id, 'pg_generate_content_thumbnail_image', true);
                        $attachment = $this->save_base_image($image, $post_id, get_the_title($post_id), false);
                        if (!empty($attachment)) {
                            set_post_thumbnail($post_id, $attachment['id']);
                            update_post_meta($post_id, $meta_key, 0);
                        }
                        break;
                }
                update_post_meta($post_id, $meta_key . '_progress', 0);
            }
        } else {
            $this->soc_clear_event("pg_handle_push_cms_auto_gen_thumbnail", [$post_id]);
        }
    }

    public function handle_push_cms_auto_gen_video(int $post_id)
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_video', [$post_id]);
            return;
        }
        $meta_key = 'pg_handle_push_cms_auto_video';
        if (!$this->allow_create_video($post_id)) {
            update_post_meta($post_id, $meta_key, 0);
            $this->soc_clear_event('pg_handle_push_cms_auto_gen_video', [$post_id]);
            return;
        }
        $status = intval(get_post_meta($post_id, $meta_key, true));
        if ($status) {
            $crawl_progress = (int) get_post_meta($post_id, $meta_key . '_progress', true);
            $crawl_progress_time = get_post_meta($post_id, $meta_key . '_progress_datetime', true);
            $elapsed = $crawl_progress_time
                ? (time() - strtotime($crawl_progress_time . ' UTC'))
                : PHP_INT_MAX;
            $timed_out = $elapsed > 5 * MINUTE_IN_SECONDS;

            if ($crawl_progress <= 0 || $timed_out) {
                update_post_meta($post_id, $meta_key . '_progress', 1);
                update_post_meta($post_id, $meta_key . '_progress_datetime', current_time('mysql', true));
                // error_log("Gen Audio step - {$status}");
                switch ($status) {
                    case 1:
                        _e('Tạo ảnh thumbnail', 'spg');
                        $result = $this->pg_generate_video_thumbnail($post_id);
                        if ($result) {
                            update_post_meta($post_id, $meta_key, ($status + $result));
                        }
                        break;
                    case 2:
                        $result = $this->pg_generate_video_scripts($post_id);
                        if ($result) {
                            update_post_meta($post_id, $meta_key, ($status + $result));
                        }
                        break;
                    case 3:
                        $result = $this->pg_generate_video_create($post_id);
                        if ($result) {
                            update_post_meta($post_id, $meta_key, ($status + $result));
                        }
                        break;
                    case 4:
                        $result = $this->omni_merge_videos($post_id);
                        if (isset($result['status']) && $result['status'] == 'done') {
                            update_post_meta($post_id, $meta_key, ($status + 1));
                        }
                        break;
                    case 5:
                        var_dump('<pre>', 'Video đã tạo xong', '</pre>');
                        $thumbnail = get_post_meta($post_id, 'pg_generate_content_thumbnail_image', true);
                        if ($thumbnail) {
                            var_dump('<pre>', $thumbnail, '</pre>');
                        }
                        $scripts = get_post_meta($post_id, 'pg_generate_video_scripts', true);
                        var_dump('<pre>', $scripts, '</pre>');
                        $video = get_post_meta($post_id, 'pg_post_video', true);
                        var_dump('<pre>', $video, '</pre>');
                        break;
                }
                update_post_meta($post_id, $meta_key . '_progress', 0);
            }
        } else {
            $this->soc_clear_event("pg_handle_push_cms_auto_gen_video", [$post_id]);
        }
    }

    public function pg_generate_video_thumbnail($post_id)
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $intro_image = intval(get_post_meta($partner_id, 'pg_video_intro_image', true));
        $intro_text = get_post_meta($partner_id, 'pg_video_intro_text', true);
        if ($intro_image && $intro_text) {
            $_prompts = [];
            $title = get_post_field('post_title', $post_id, 'raw');
            $keywords = (array) get_post_meta($post_id, 'pg_crawl_all_kw', true);
            $image = $this->handle_url_to_image(wp_get_attachment_url($intro_image));
            $_prompts[] = [
                'type' => 'text',
                'text' => "[TITLE]: {$title}",
            ];
            $_prompts[] = [
                'type' => 'text',
                'text' =>  "[PRIMARY KEYWORD]: {$keywords[0]}",
            ];
            $_prompts[] = [
                'type' => 'image',
                'mime_type' => $image['mimeType'],
                'data' => $image['data'],
            ];

            $gemini = new SOCGemini();
            $gemini->setDefaultModel('gemini-3.1-flash-image-preview');
            $partnerApiKey = $this->getImageProviderKey($partner_id);
            if ($partnerApiKey) {
                $gemini->setDefaultAPIKey($partnerApiKey);
            }
            $ratio = get_post_meta($partner_id, 'pg_video_ratio', true);
            $new_images = $gemini->generator_image_AI_raw_v3($_prompts, $ratio, $intro_text);
            if ($this->is_valid_response_v3($new_images)) {
                if (!empty($new_images)) {
                    foreach ($new_images as $_image) {
                        break;
                    }

                    $new_image = [
                        'mimeType' => $_image['mimeType'],
                        'data' => $_image['data'],
                    ];
                    echo '<img src="data:' . $_image['mimeType'] . ';base64,' . $_image['data'] . '"/><br>';
                    update_post_meta($post_id, 'pg_generate_video_thumbnail', $new_image);
                    return 1;
                }
            }
        } else {
            if ($intro_image) {
                $image = $this->handle_url_to_image(wp_get_attachment_url($intro_image));
                update_post_meta($post_id, 'pg_generate_video_thumbnail', $image);
            }
            return 1;
        }
        return 0;
    }

    public function pg_generate_video_scripts($post_id)
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $content = get_post_field('post_content', $post_id, 'raw');
        $content =  wpautop($content);
        $result = $this->omni_build_video_script($post_id, $content);
        if (!empty($result) && !isset($result['error'])) {
            update_post_meta($post_id, 'pg_generate_video_scripts', $result);
            var_dump('<pre>', $result, '</pre>');
            return 1;
        }
        return 0;
    }

    public function pg_generate_video_create($post_id)
    {
        $result = $this->omni_render_video_step($post_id);
        if (isset($result['status']) && $result['status'] == 'done') {
            $attachmentIds = [];
            if (!empty($result['clips'])) {
                foreach ($result['clips'] as $clip) {
                    $attachmentId = (isset($clip['attachmentId']) && intval($clip['attachmentId'])) ? intval($clip['attachmentId']) : 0;
                    if ($attachmentId) {
                        $attachmentIds[] = $attachmentId;
                    }
                }
            }
            if (!empty($attachmentIds)) {
                update_post_meta($post_id, 'pg_generate_video_attachment_ids', $attachmentIds);
                return 1;
            }
        }
        var_dump('<pre>', $result, '</pre>');
        return 0;
    }

    public function omni_merge_videos($post_id, array $options = [])
    {
        $post_id = (int) $post_id;
        $opt = $options + [
            'ffmpeg' => defined('OMNI_FFMPEG_PATH') ? OMNI_FFMPEG_PATH : 'ffmpeg',
            'meta_ids' => 'pg_generate_video_attachment_ids',
            'meta_out' => 'pg_post_video',
            'copy' => true,  // true: thử ghép không mã hóa lại (nhanh); lỗi thì tự chuyển sang mã hóa lại
            'force' => false, // true: ghép lại dù đã ghép đúng bộ video này
        ];

        $ids = get_post_meta($post_id, $opt['meta_ids'], true);
        $ids = is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
        if (!$ids) {
            return ['status' => 'error', 'error' => ['code' => 'no_videos', 'message' => 'Chưa có video nào để ghép.']];
        }
        // Chỉ có một video thì không cần ghép
        if (count($ids) === 1) {
            return [
                'status' => 'done',
                'merged' => false,
                'attachment_id' => $ids[0],
                'url' => wp_get_attachment_url($ids[0]),
                'sources' => $ids,
            ];
        }

        // Đã ghép đúng bộ video này rồi thì trả lại, không ghép lại
        $srcKey = md5(implode(',', $ids));
        $doneId = (int) get_post_meta($post_id, $opt['meta_out'], true);
        if (
            !$opt['force'] && $doneId
            && get_post_meta($post_id, $opt['meta_out'] . '_src', true) === $srcKey
            && ($donePath = get_attached_file($doneId)) && is_file($donePath)
        ) {
            return [
                'status' => 'done',
                'merged' => true,
                'attachment_id' => $doneId,
                'url' => wp_get_attachment_url($doneId),
                'sources' => $ids,
            ];
        }

        if (!function_exists('exec')) {
            return ['status' => 'error', 'error' => ['code' => 'no_exec', 'message' => 'Server tắt hàm exec(), không chạy được ffmpeg.']];
        }

        $paths = [];
        foreach ($ids as $id) {
            $p = get_attached_file($id);
            if (!$p || !is_file($p)) {
                return ['status' => 'error', 'error' => ['code' => 'missing_file', 'message' => 'Không tìm thấy file của attachment ' . $id . '.']];
            }
            $paths[] = $p;
        }

        $up = wp_upload_dir();
        if (!empty($up['error'])) {
            return ['status' => 'error', 'error' => ['code' => 'upload_dir', 'message' => (string) $up['error']]];
        }
        $title = wp_strip_all_tags((string) get_post_field('post_title', $post_id, 'raw'));
        $base = sanitize_title($title);
        if ($base === '') {
            $base = 'video-' . $post_id;
        }
        $name = wp_unique_filename($up['path'], $base . '-full.mp4');
        $out = trailingslashit($up['path']) . $name;

        // File danh sách cho concat demuxer của ffmpeg
        $list = tempnam(sys_get_temp_dir(), 'omnilist');
        if ($list === false) {
            return ['status' => 'error', 'error' => ['code' => 'tmp_failed', 'message' => 'Không tạo được file tạm.']];
        }
        $body = '';
        foreach ($paths as $p) {
            $body .= "file '" . str_replace("'", "'\\''", $p) . "'\n";
        }
        file_put_contents($list, $body);

        $reencode = '-c:v libx264 -preset veryfast -crf 20 -pix_fmt yuv420p -c:a aac -b:a 128k -movflags +faststart';
        $attempts = $opt['copy'] ? ['-c copy -movflags +faststart', $reencode] : [$reencode];

        $ff = escapeshellarg((string) $opt['ffmpeg']);
        $ok = false;
        $log = [];
        foreach ($attempts as $args) {
            $log = [];
            $code = 1;
            exec(
                $ff . ' -y -v error -f concat -safe 0 -i ' . escapeshellarg($list) . ' ' . $args . ' ' . escapeshellarg($out) . ' 2>&1',
                $log,
                $code
            );
            if ($code === 0 && is_file($out) && filesize($out) > 0) {
                $ok = true;
                break;
            }
            if (is_file($out)) {
                @unlink($out);
            }
        }
        @unlink($list);

        if (!$ok) {
            error_log('Omni merge: ffmpeg lỗi: ' . implode(' | ', $log));
            return ['status' => 'error', 'error' => ['code' => 'ffmpeg_failed', 'message' => 'Không ghép được video bằng ffmpeg.']];
        }

        // Đưa file vào thư viện media và gắn vào bài viết
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $attId = wp_insert_attachment([
            'post_mime_type' => 'video/mp4',
            'post_title' => $title !== '' ? 'Video ' . $title : $name,
            'post_content' => '',
            'post_status' => 'inherit',
        ], $out, $post_id);
        if (is_wp_error($attId) || !$attId) {
            @unlink($out);
            return ['status' => 'error', 'error' => ['code' => 'attach_failed', 'message' => 'Không lưu được video đã ghép vào thư viện media.']];
        }
        wp_update_attachment_metadata($attId, wp_generate_attachment_metadata($attId, $out));

        update_post_meta($post_id, $opt['meta_out'], $attId);
        update_post_meta($post_id, $opt['meta_out'] . '_src', $srcKey);

        return [
            'status' => 'done',
            'merged' => true,
            'attachment_id' => (int) $attId,
            'url' => wp_get_attachment_url($attId),
            'sources' => $ids,
        ];
    }

    public function pg_google_document_create()
    {
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        if (!$post_id) {
            wp_send_json_error(['message' => 'Không tìm thấy bài viết']);
        }

        $result = $this->handle_article_create_doc($post_id);
        if (isset($result['error']) && $result['error']) {
            wp_send_json_error(['message' => $result['error']]);
        } else {
            $result['message'] = "Tạo file thành công: {$result['url']}";
            wp_send_json_success($result);
        }
    }

    private function handle_article_create_doc(int $post_id): array
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);

        if (!$partner_id) {
            return ['error' => 'Không tìm thấy thông tin đối tác', 'stop' => true];
        }

        $allow_create_doc = get_post_meta($partner_id, 'pg_google_doc_allow', true);
        if (!$allow_create_doc) {
            return ['error' => 'Bạn không có quyền tạo file Google Document', 'stop' => true];
        }

        $emails_raw = get_post_meta($partner_id, 'pg_google_doc_emails', true);

        $emails = array_filter(
            array_map('trim', explode("\n", $emails_raw)),
            function ($line) {
                return $line !== '';
            }
        );

        $emails = array_values($emails);
        if (empty($emails)) {
            return ['error' => 'Chưa cài đặt email được chia sẻ file Google Document', 'stop' => true];
        }

        $content = get_post_field('post_content', $post_id, 'raw');
        $content = $this->handle_content($post_id, $partner_id);
        $content = $this->handle_content_final($content);
        $title = get_post_field('post_title', $post_id, 'raw');
        $meta_title = get_post_meta($post_id, 'rank_math_title', true);
        $meta_description = get_post_meta($post_id, 'rank_math_description', true);

        $full_content = "TITLE: {$title}";
        if ($meta_title) {
            $full_content .= "<br>META TITLE: {$meta_title}";
        }
        if ($meta_description) {
            $full_content .= "<br>META DESCRIPTION: {$meta_description}";
        }
        $full_content .= "<br><br>{$content}";

        if (strpos($full_content, '<img') !== false) {
            $full_content = preg_replace_callback(
                '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i',
                function ($matches) {
                    $img_tag = $matches[0];
                    $src     = $matches[1];

                    return '<p><a href="' . esc_url($src) . '" target="_blank" rel="noopener">Chèn ảnh: ' . $src . '</a></p>';
                },
                $full_content
            );
        }

        $full_content = preg_replace_callback(
            '/<figcaption([^>]*)>(.*?)<\/figcaption>/is',
            function ($matches) {
                $attrs = $matches[1];
                $text  = $matches[2];
                return '<figcaption' . $attrs . '><p style="text-align:center"><b>' . $text . '</b></p></figcaption>';
            },
            $full_content
        );

        soc_check_ranking_include_api();
        $result = scr_api_create_doc_from_html($full_content, $title, $emails);
        if (isset($result['url']) && $result['url']) {
            return $result;
        } else {
            return ['error' => 'Tạo file không thành công'];
        }
    }

    public function handle_create_google_doc($post_id)
    {
        if ($this->allow_create_doc($post_id)) {
            update_post_meta($post_id, 'pg_handle_create_google_doc', 1);
            $this->soc_add_event('pg_handle_create_google_doc_by_post_id', [$post_id]);
            return true;
        }
        return false;
    }

    public function pg_handle_create_google_doc_by_post_id($post_id)
    {
        if (!$this->check_post_available($post_id)) {
            $this->soc_clear_event('pg_handle_create_google_doc_by_post_id', [$post_id]);
            return;
        }
        if (!$this->allow_create_doc($post_id)) {
            update_post_meta($post_id, 'pg_handle_create_google_doc', 0);
            $this->soc_clear_event('pg_handle_create_google_doc_by_post_id', [$post_id]);
            return;
        }
        $status = get_post_meta($post_id, 'pg_handle_create_google_doc', 1);
        if ($status) {
            $result = $this->handle_article_create_doc($post_id);
            if (isset($result['error']) && $result['error']) {
                if (isset($result['stop']) && $result['stop']) {
                    update_post_meta($post_id, 'pg_handle_create_google_doc', 3);
                    update_post_meta($post_id, 'pg_handle_create_google_doc_error', $result['error']);
                    $this->soc_clear_event('pg_handle_create_google_doc_by_post_id', [$post_id]);
                } else {
                    error_log($result['error']);
                }
            } else {
                update_post_meta($post_id, 'pg_handle_create_google_doc', 2);
                update_post_meta($post_id, 'pg_handle_create_google_doc_url', $result['url']);
                $this->soc_clear_event('pg_handle_create_google_doc_by_post_id', [$post_id]);
            }
        } else {
            $this->soc_clear_event('pg_handle_create_google_doc_by_post_id', [$post_id]);
        }
    }

    public function pg_gen_processsing_status()
    {
        $post_ids = isset($_REQUEST['post_ids']) ? $_REQUEST['post_ids'] : [];
        if (empty($post_ids)) {
            wp_send_json_error(['message' => 'Không tìm thấy bài viết']);
        }

        $data = [];
        foreach ($post_ids as $post_id) {
            $data[$post_id] = $this->check_process_status_html($post_id);
        }
        wp_send_json_success($data);
    }
}
