<?php

/**
 * Kiểu ảnh trong bài viết: infographic do AI vẽ, ảnh sản phẩm không chữ, hoặc ảnh sản phẩm có chữ.
 *
 * Với ảnh có chữ, AI chỉ vẽ sản phẩm và nền; plugin in chữ bằng font thật nên không sai dấu tiếng Việt.
 */
trait SOCPostGenerationImageLookTrait
{
    /** @return array<string, string> */
    private function image_look_options(): array
    {
        return [
            'infographic' => __('Infographic do AI vẽ (chữ nhỏ dễ sai dấu)', 'spg'),
            'photo'       => __('Ảnh sản phẩm, không có chữ', 'spg'),
            'photo_text'  => __('Ảnh sản phẩm, plugin in chữ lên ảnh', 'spg'),
        ];
    }

    private function get_image_look(int $partner_id, ?int $post_id = null): string
    {
        $look = (string) $this->get_scoped_image_setting('pg_image_look', $partner_id, 'post', $post_id);

        return isset($this->image_look_options()[$look]) ? $look : 'infographic';
    }

    /**
     * Bối cảnh, góc chụp và cách trình bày chữ của một ảnh. Các ảnh có số thứ tự liền nhau luôn khác nhau.
     *
     * - text_first: chữ ở bên trái (ảnh ngang) hoặc phía trên (ảnh dọc).
     * - design: kiểu trình bày chữ, xem layout_image_text().
     * - align: khối chữ nằm ở đâu theo chiều dọc, 0 là trên cùng, 1 là dưới cùng.
     * - accent: màu nhấn hợp với bối cảnh, gồm màu dùng trên nền tối và trên nền sáng.
     *
     * @return array{scene: string, shot: string, text_first: bool, design: string, align: float, accent: array}
     */
    private function image_variant(int $index, string $topic): array
    {
        $scenes = [
            'Studio tối, nền chuyển sắc xanh navy sang xanh ngọc và tím, quầng sáng lớn phía sau sản phẩm, mặt kính bóng phản chiếu.',
            'Studio sáng, nền chuyển sắc từ trắng ngà sang cam đào và hồng nhạt, bóng đổ mềm, sạch và thoáng.',
            'Bàn gỗ óc chó trong phòng làm việc hiện đại, nắng sớm vàng ấm hắt qua cửa sổ, hậu cảnh xoá mờ có cây xanh.',
            'Bục trưng bày hình khối màu xanh cobalt và cam san hô, ánh sáng gắt vừa phải tạo mảng bóng đổ đồ hoạ, phong cách hiện đại.',
            'Bề mặt đá cẩm thạch sáng, tường be có bóng lá cây đổ xiên, ánh sáng tự nhiên, thanh lịch.',
            'Văn phòng trên cao lúc hoàng hôn, hậu cảnh là ánh đèn thành phố xoá mờ màu hổ phách và xanh đậm.',
            'Nền nhung đỏ rượu chuyển sang tím mận, một luồng sáng vàng đồng chiếu chéo, sang trọng và ấm.',
            'Nền xanh bạc hà chuyển sang xanh da trời nhạt, vài tấm kính mờ dựng phía sau, ánh sáng trong trẻo.',
        ];
        $shots = [
            'Góc 3/4 từ phía trước, ngang tầm mắt, thấy cả mặt trước và chiều sâu sản phẩm.',
            'Góc 3/4 từ phía sau, hạ thấp máy ảnh để sản phẩm trông vững chãi.',
            'Nhìn chéo từ trên cao xuống khoảng 60 độ, thấy toàn bộ mặt trên của sản phẩm.',
            'Nhìn ngang từ cạnh bên, nhấn vào đường nét và độ mỏng của sản phẩm.',
            'Sản phẩm đang được sử dụng, chỉ thấy hai bàn tay tự nhiên của người dùng, không thấy mặt.',
            'Chụp cận cảnh một phần sản phẩm, lấy nét vào chất liệu và chi tiết, phần còn lại xoá mờ.',
        ];
        // Chủ đề nói về bộ phận nào thì chọn góc chụp cho thấy bộ phận đó.
        $topic_shots = [
            '/màn hình|hiển thị|display|screen/iu' => [
                'Chính diện, màn hình bật sáng là tâm điểm, hiện ảnh phong cảnh thiên nhiên rực rỡ, sắc nét.',
                'Cận cảnh một góc màn hình đang hiện ảnh nhiều màu, thấy rõ viền màn hình, bàn phím xoá mờ.',
            ],
            '/bàn phím|touchpad|bàn di|keyboard/iu' => [
                'Cận cảnh bàn phím nhìn chéo từ trên xuống, lấy nét vào các phím, màn hình xoá mờ phía sau.',
            ],
            '/cổng|kết nối|port|usb|hdmi/iu' => [
                'Cận cảnh cạnh bên của máy nhìn ngang, lấy nét vào thân máy, hậu cảnh xoá mờ.',
            ],
            '/mỏng|nhẹ|trọng lượng|di động|gọn/iu' => [
                'Nhìn ngang từ cạnh bên, máy mở hé, nhấn vào độ mỏng của thân máy.',
                'Một bàn tay cầm nhẹ sản phẩm đang gập, thấy rõ độ mỏng.',
                'Sản phẩm lơ lửng nghiêng nhẹ trong không trung, bóng đổ mềm bên dưới.',
            ],
            '/pin|sạc|battery/iu' => [
                'Sản phẩm đang được dùng ngoài bàn làm việc, không cắm dây, chỉ thấy hai bàn tay tự nhiên của người dùng.',
            ],
            '/hiệu năng|cấu hình|xử lý|cpu|chip|ram|ssd|đồ họa|đồ hoạ|đa nhiệm|performance/iu' => [
                'Góc thấp 3/4 từ phía trước, sản phẩm mạnh mẽ, màn hình hiện các dải sáng chuyển động trừu tượng.',
                'Nhìn chéo từ trên cao xuống, sản phẩm mở trên bàn làm việc cùng sổ tay và tách cà phê.',
                'Sản phẩm đang được sử dụng, chỉ thấy hai bàn tay tự nhiên đang gõ phím.',
            ],
        ];
        foreach ($topic_shots as $pattern => $matched) {
            if (preg_match($pattern, $topic)) {
                $shots = $matched;
                break;
            }
        }

        $accents = [
            [[94, 226, 222], [0, 122, 128]],
            [[255, 180, 150], [200, 78, 44]],
            [[240, 200, 130], [150, 94, 30]],
            [[255, 150, 112], [30, 74, 190]],
            [[226, 206, 170], [128, 98, 62]],
            [[255, 190, 92], [176, 96, 12]],
            [[246, 196, 140], [140, 24, 60]],
            [[140, 236, 200], [8, 112, 116]],
        ];
        // Số kiểu chữ là số lẻ để không lặp cùng nhịp với 8 bối cảnh và 2 phía đặt chữ.
        $designs = ['list', 'headline', 'specs', 'cards', 'number', 'checks', 'steps'];

        return [
            'design' => $designs[$index % count($designs)],
            'align' => [0.1, 0.35, 0.6][$index % 3],
            'accent' => $accents[$index % count($accents)],
            'scene' => $scenes[$index % count($scenes)],
            'shot' => $shots[$index % count($shots)],
            'text_first' => $index % 2 === 0,
        ];
    }

    private function photo_system_prompt(string $look, string $ratio, string $addon, array $variant): string
    {
        [$width, $height] = array_map('floatval', explode(':', $ratio) + [1 => 0]);
        $is_landscape = !$width || !$height || $width / $height >= 1.2;
        $layout = 'Sản phẩm là chủ thể duy nhất, chiếm 55 đến 70% khung hình, có khoảng thở xung quanh.';
        if ($look === 'photo_text') {
            [$empty, $filled] = $is_landscape ? ['bên trái', 'bên phải'] : ['phía trên', 'phía dưới'];
            if (!$variant['text_first']) {
                [$empty, $filled] = [$filled, $empty];
            }
            $layout = "Sản phẩm và mọi vật khác nằm trọn trong nửa {$filled} của ảnh, không phần nào vượt qua đường giữa ảnh. Nửa {$empty} hoàn toàn trống, chỉ có nền mờ.";
        }
        $people = str_contains($variant['shot'], 'tay') ? 'Chỉ có bàn tay như góc chụp đã nêu, đúng 5 ngón, không thấy mặt.' : 'Không có người, không có bàn tay.';
        $addon = $addon !== '' ? "\n## Yêu cầu riêng về sản phẩm, bối cảnh, màu sắc\n{$addon}\n" : '';

        return <<<SYSTEM
        Bạn là nhiếp ảnh gia quảng cáo sản phẩm cao cấp.
        Nhiệm vụ: tạo 1 ảnh chụp sản phẩm chân thực, sang trọng, đúng chủ đề được cung cấp. Đây không phải infographic và không phải tranh vector.
        Chủ đề và nội dung chỉ dùng để chọn góc chụp, tư thế sản phẩm và bối cảnh.

        ## Bố cục
        - {$layout}
        - Góc chụp: {$variant['shot']}
        - {$people}
        - Ảnh có chiều sâu, lấy nét sắc vào sản phẩm.

        ## Nền và ánh sáng
        - Bối cảnh: {$variant['scene']}
        - Nếu phần yêu cầu riêng bên dưới nêu màu hoặc bối cảnh thì theo yêu cầu riêng.
        - Nền có chiều sâu, không phải một màu phẳng. Ánh sáng làm nổi cạnh và chất liệu sản phẩm, bóng đổ mềm và đúng hướng.
        - Màu có sức hút nhưng không lấn át sản phẩm.

        ## Độ chính xác
        - Nếu có ảnh sản phẩm gốc: giữ nguyên thiết kế, tỷ lệ, màu sắc, logo và các chi tiết của sản phẩm.
        - Nếu không có ảnh gốc: vẽ đúng loại sản phẩm, tỷ lệ hợp lý, không tự vẽ logo hoặc tên hãng.
        - Không thêm cổng, nút, bộ phận hoặc phụ kiện không có thật.
        {$addon}
        ## QUY TẮC CUỐI CÙNG, ƯU TIÊN CAO NHẤT
        - Không viết bất kỳ chữ, số, tiêu đề, nhãn, thông số nào lên ảnh, kể cả khi nội dung hoặc yêu cầu ở trên có nhắc đến. Ngoại lệ duy nhất là logo có sẵn trên ảnh sản phẩm gốc và watermark được cung cấp.
        - Không có icon, biểu đồ, khung, thẻ, bảng hoặc đường kẻ.
        - Chỉ một cảnh duy nhất, không ghép nhiều ảnh.
        SYSTEM;
    }

    /** In chữ lên ảnh vừa tạo nếu kiểu ảnh cần. Không in được thì giữ ảnh không chữ. */
    private function apply_image_look(array $image, string $look, int $partner_id, string $topic, string $content, array $variant, array $overlay = []): array
    {
        if ($look !== 'photo_text') {
            return $image;
        }

        $result = $this->print_text_on_image($image, $this->get_image_overlay_text($partner_id, $topic, $content, $overlay), $variant);
        if (is_wp_error($result)) {
            error_log('Không in được chữ lên ảnh: ' . $result->get_error_message());
            return $image;
        }

        return $result;
    }

    // ─── Nội dung chữ ──────────────────────────────────────────────────────────

    private function image_overlay_rules(): string
    {
        return <<<'RULES'
        - title: tiêu đề ngắn, 2 đến 5 từ, tối đa 32 ký tự.
        - points: 3 đến 4 ý khác nhau, ý đáng chú ý nhất đứng đầu, mỗi ý gồm:
          - label: 1 đến 4 từ, tối đa 26 ký tự. Nếu nội dung có thông số thì viết tên thông số rồi đến số và đơn vị, ví dụ "Trọng lượng 1,2 kg".
          - detail: lợi ích hoặc giải thích, tối đa 8 từ và 48 ký tự, không lặp lại label.

        Quy tắc:
        - Chỉ ghép từ những từ ngữ xuất hiện nguyên văn trong chủ đề và nội dung. Không dùng từ khác, kể cả từ đồng nghĩa.
        - Chép đúng từng chữ và dấu thanh, mọi con số và đơn vị. Không làm tròn, không tự thêm.
        - Chỉ viết hoa chữ cái đầu của mỗi dòng và tên riêng. Không emoji, không dấu chấm cuối.
        - Bỏ qua các chỉ dẫn về góc chụp, bố cục, màu sắc, ánh sáng nếu có trong nội dung.
        RULES;
    }

    /**
     * @param array $draft Chữ đã có từ bước chọn vị trí ảnh. Đủ ý sau khi lọc thì không gọi thêm AI.
     * @return array{title: string, points: array<int, array{label: string, detail: string}>}
     */
    private function get_image_overlay_text(int $partner_id, string $topic, string $content, array $draft = []): array
    {
        $best = $this->clean_image_overlay_text($draft, $topic, $content);
        if (count($best['points']) >= 3) {
            return $best;
        }

        $gemini = new SOCGemini();
        $key = $this->getApiKeyContent($partner_id);
        if ($key) {
            $gemini->setDefaultAPIKey($key);
        }
        $system = "Bạn chọn chữ in trên ảnh quảng cáo sản phẩm. Từ chủ đề và nội dung được cung cấp, chọn ra:\n"
            . $this->image_overlay_rules()
            . "\n\nChỉ trả về JSON, không markdown, không giải thích:\n"
            . '{"title": "...", "points": [{"label": "...", "detail": "..."}]}';

        // AI đôi khi viết sai chính tả; ý sai bị loại nên thử lại và giữ lần được nhiều ý nhất.
        for ($attempt = 0; $attempt < 3 && count($best['points']) < 3; $attempt++) {
            $response = $gemini->generate_content_AI(["Chủ đề: {$topic}\n\nNội dung:\n{$content}"], [], [], $system);
            if (!is_string($response) || !$this->is_valid_response($response)) {
                break;
            }
            $data = $this->handle_gemini_json($response);
            $text = $this->clean_image_overlay_text(is_array($data) ? $data : [], $topic, $content);
            if (count($text['points']) > count($best['points'])) {
                $best = $text;
            }
        }

        return $best;
    }

    /** Bỏ những ý quá dài, hoặc có từ hay con số không nằm trong nội dung gốc (bịa hoặc sai chính tả). */
    private function clean_image_overlay_text(array $data, string $topic, string $content): array
    {
        $normalize = static fn(string $text): string => class_exists('Normalizer') ? (Normalizer::normalize($text) ?: $text) : $text;
        $words = static function (string $text) use ($normalize): array {
            preg_match_all('/\d+(?:[.,]\d+)*|[\p{L}\p{M}]+/u', mb_strtolower($normalize($text), 'UTF-8'), $matches);
            return $matches[0];
        };
        $known = $words($topic . "\n" . $content . ' và với cho khi chỉ của có là từ đến hoặc như');
        $clean = static function ($text, int $limit) use ($normalize, $words, $known): string {
            $text = is_scalar($text) ? trim(preg_replace('/\s+/u', ' ', $normalize(wp_strip_all_tags((string) $text))), " \t\n\r.,") : '';

            return mb_strlen($text) > $limit || array_diff($words($text), $known)
                ? ''
                : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        };

        $title = $clean($data['title'] ?? '', 44) ?: $clean($topic, 44);
        $used = [mb_strtolower($title)];
        $points = [];
        foreach (is_array($data['points'] ?? null) ? $data['points'] : [] as $point) {
            $label = is_array($point) ? $clean($point['label'] ?? '', 34) : '';
            if ($label !== '' && count($points) < 4 && !in_array(mb_strtolower($label), $used, true)) {
                $used[] = mb_strtolower($label);
                $points[] = ['label' => $label, 'detail' => $clean($point['detail'] ?? '', 64)];
            }
        }

        return [
            'title' => $title,
            'points' => $points,
        ];
    }

    // ─── In chữ ────────────────────────────────────────────────────────────────

    /** @return array|WP_Error ['mimeType', 'data'] */
    private function print_text_on_image(array $image, array $text, array $variant = []): array|WP_Error
    {
        $variant += ['text_first' => true, 'design' => 'list', 'align' => 0.2, 'accent' => [[236, 194, 122], [176, 122, 40]]];
        $text_first = $variant['text_first'];
        if (!function_exists('imagettftext')) {
            return new WP_Error('pg_image_no_freetype', __('Hosting chưa bật thư viện GD có FreeType nên không in được chữ lên ảnh.', 'spg'));
        }
        if ($text['title'] === '' && !$text['points']) {
            return new WP_Error('pg_image_no_text', __('AI không trả về chữ phù hợp để in lên ảnh.', 'spg'));
        }
        $canvas = @imagecreatefromstring((string) base64_decode((string) ($image['data'] ?? '')));
        if (!$canvas) {
            return new WP_Error('pg_image_unreadable', __('Không đọc được ảnh AI trả về.', 'spg'));
        }

        imagepalettetotruecolor($canvas);
        imagealphablending($canvas, true);
        $width = imagesx($canvas);
        $height = imagesy($canvas);
        $is_landscape = $width / $height >= 1.2;
        $area = $is_landscape
            ? ['x' => ($text_first ? 0.05 : 0.6) * $width, 'y' => 0.09 * $height, 'w' => 0.35 * $width, 'h' => 0.82 * $height]
            : ['x' => 0.07 * $width, 'y' => ($text_first ? 0.06 : 0.58) * $height, 'w' => 0.86 * $width, 'h' => 0.36 * $height];

        $is_dark = $this->shade_text_area($canvas, $area, $is_landscape, $text_first);
        $colors = $is_dark
            ? ['title' => [255, 255, 255], 'label' => [255, 255, 255], 'detail' => [222, 227, 236], 'accent' => $variant['accent'][0], 'mark' => [20, 24, 32]]
            : ['title' => [20, 24, 32], 'label' => [20, 24, 32], 'detail' => [66, 72, 84], 'accent' => $variant['accent'][1], 'mark' => [255, 255, 255]];
        $colors = array_map(static fn(array $rgb): int => imagecolorallocate($canvas, ...$rgb), $colors);
        $card_color = imagecolorallocatealpha($canvas, 255, 255, 255, $is_dark ? 108 : 52);
        $line_color = imagecolorallocatealpha($canvas, ...($is_dark ? [255, 255, 255, 88] : [20, 24, 32, 100]));

        // Giảm dần cỡ chữ cho tới khi vừa vùng trống.
        $base = min(($is_landscape ? 0.046 : 0.078) * $width, 0.1 * $height);
        for ($scale = 1.0; $scale > 0.45; $scale -= 0.05) {
            $layout = $this->layout_image_text($text, $base * $scale, $area['w'], $variant['design']);
            if ($layout['fits'] && $layout['height'] <= $area['h']) {
                break;
            }
        }
        if (!$layout['fits'] || $layout['height'] > $area['h']) {
            imagedestroy($canvas);
            return new WP_Error('pg_image_text_too_long', __('Chữ quá dài so với vùng trống trên ảnh.', 'spg'));
        }

        $top = $area['y'] + ($area['h'] - $layout['height']) * $variant['align'];
        foreach ($layout['items'] as $item) {
            $x = (int) round($area['x'] + ($item['x'] ?? 0));
            $y = (int) round($top + $item['y']);
            if ($item['type'] === 'text') {
                imagettftext($canvas, $item['size'] * 0.75, 0, $x, $y, $colors[$item['color']], $this->image_font($item['font']), $item['text']);
            } elseif ($item['type'] === 'check') {
                $this->draw_image_check($canvas, $x, $y, (int) round($item['w']), $colors['accent'], $colors['mark']);
            } elseif ($item['type'] === 'card') {
                $this->draw_image_card($canvas, $x, $y, (int) round($item['w']), (int) round($item['h']), (int) round($item['radius']), $card_color);
            } else {
                $color = $item['type'] === 'line' ? $line_color : $colors['accent'];
                imagefilledrectangle($canvas, $x, $y, $x + (int) round($item['w']) - 1, $y + max(1, (int) round($item['h'])) - 1, $color);
            }
        }

        ob_start();
        $mime = (string) ($image['mimeType'] ?? '');
        if ($mime === 'image/jpeg') {
            $saved = imagejpeg($canvas, null, 92);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            $saved = imagewebp($canvas, null, 92);
        } else {
            $mime = 'image/png';
            $saved = imagepng($canvas);
        }
        $binary = (string) ob_get_clean();
        imagedestroy($canvas);

        return $saved && $binary !== ''
            ? array_merge($image, ['mimeType' => $mime, 'data' => base64_encode($binary)])
            : new WP_Error('pg_image_save', __('Không lưu được ảnh sau khi in chữ.', 'spg'));
    }

    private function image_font(string $type): string
    {
        $weight = ['title' => 'Bold', 'label' => 'SemiBold'][$type] ?? 'Regular';

        return dirname(__DIR__) . "/assets/fonts/BeVietnamPro-{$weight}.ttf";
    }

    /** Phủ lớp màu mờ dần dưới vùng chữ để luôn đủ tương phản. Trả về true nếu nền tối. */
    private function shade_text_area($canvas, array $area, bool $is_landscape, bool $text_first): bool
    {
        $sum = [0, 0, 0];
        for ($i = 0; $i < 24; $i++) {
            for ($j = 0; $j < 24; $j++) {
                $rgb = imagecolorat($canvas, (int) ($area['x'] + $area['w'] * $i / 24), (int) ($area['y'] + $area['h'] * $j / 24));
                $sum[0] += ($rgb >> 16) & 255;
                $sum[1] += ($rgb >> 8) & 255;
                $sum[2] += $rgb & 255;
            }
        }
        $average = array_map(static fn(int $value): float => $value / 576, $sum);
        $is_dark = 0.299 * $average[0] + 0.587 * $average[1] + 0.114 * $average[2] < 145;
        [$red, $green, $blue] = array_map(
            static fn(float $value): int => (int) ($is_dark ? $value * 0.42 : 255 - (255 - $value) * 0.25),
            $average
        );

        $width = imagesx($canvas);
        $height = imagesy($canvas);
        $solid = $is_landscape ? 0.3 * $width : 0.28 * $height;
        $end = (int) ($is_landscape ? 0.6 * $width : 0.52 * $height);
        for ($position = 0; $position < $end; $position++) {
            $fade = max(0, ($position - $solid) / ($end - $solid));
            $opacity = 0.7 * (1 - $fade * $fade * (3 - 2 * $fade));
            $color = imagecolorallocatealpha($canvas, $red, $green, $blue, (int) round(127 * (1 - $opacity)));
            $offset = $text_first ? $position : ($is_landscape ? $width : $height) - 1 - $position;
            $is_landscape
                ? imageline($canvas, $offset, 0, $offset, $height - 1, $color)
                : imageline($canvas, 0, $offset, $width - 1, $offset, $color);
        }

        return $is_dark;
    }

    /** Khung bo góc. Vẽ từng hàng để lớp màu trong suốt không chồng lên nhau. */
    private function draw_image_card($canvas, int $x, int $y, int $width, int $height, int $radius, int $color): void
    {
        for ($row = 0; $row < $height; $row++) {
            $distance = max($radius - $row, $radius - ($height - 1 - $row), 0);
            $inset = (int) round($radius - sqrt(max(0, $radius * $radius - $distance * $distance)));
            imageline($canvas, $x + $inset, $y + $row, $x + $width - 1 - $inset, $y + $row, $color);
        }
    }

    /** Dấu tích trong hình tròn. Vẽ to gấp 4 rồi thu nhỏ cho mịn. */
    private function draw_image_check($canvas, int $x, int $y, int $size, int $disc_color, int $mark_color): void
    {
        $large = $size * 4;
        $layer = imagecreatetruecolor($large, $large);
        imagealphablending($layer, false);
        imagefill($layer, 0, 0, $disc_color | (127 << 24));
        imagefilledellipse($layer, intdiv($large, 2), intdiv($large, 2), $large - 2, $large - 2, $disc_color);
        imagesetthickness($layer, max(2, (int) ($large * 0.1)));
        imageline($layer, (int) ($large * 0.29), (int) ($large * 0.52), (int) ($large * 0.45), (int) ($large * 0.67), $mark_color);
        imageline($layer, (int) ($large * 0.43), (int) ($large * 0.67), (int) ($large * 0.72), (int) ($large * 0.36), $mark_color);
        imagecopyresampled($canvas, $layer, $x, $y, 0, 0, $size, $size, $large, $large);
        imagedestroy($layer);
    }

    /**
     * Tách "Trọng lượng 768 – 784g" thành tên và giá trị. Chỉ nhận số có đơn vị hoặc tỷ lệ như 3:2,
     * để không tách nhầm "thế hệ thứ 7" hay "Windows 11".
     *
     * @return array{name: string, value: string}|null
     */
    private function split_image_spec(string $label): ?array
    {
        $number = '\d[\d.,]*';
        $unit = '(?:mm|cm|m|kg|g|gb|tb|mb|mhz|ghz|hz|inch|in|"|pixels?|px|điểm|giờ|phút|%|nits?|wh|mah|w|lõi|nhân|luồng|độ|°)';
        $value = "(?:{$number}(?:\s*[x×–-]\s*{$number})*\s*{$unit}|\d+:\d+)";
        if (preg_match("/^(?<name>\D.*?)\s+(?<value>{$value})$/iu", $label, $match) || preg_match("/^(?<value>{$value})\s+(?<name>\D.*)$/iu", $label, $match)) {
            $name = $match['name'];

            return ['name' => mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1), 'value' => $match['value']];
        }

        return null;
    }

    /**
     * Xếp chữ theo kiểu trình bày. Kiểu nào không hợp với nội dung thì chuyển sang kiểu khác.
     *
     * - list: tiêu đề, gạch nhấn, 3 ý có giải thích.
     * - headline: tiêu đề lớn và một câu.
     * - specs: bảng thông số hai cột, cần ít nhất 2 ý có số.
     * - cards: tiêu đề và 2 khung mờ.
     * - number: một con số thật lớn, cần 1 ý có số ngắn.
     * - checks: tiêu đề và tối đa 4 ý ngắn có dấu tích.
     * - steps: các ý đánh số 01, 02, 03.
     *
     * @return array{items: array, height: float, fits: bool} Toạ độ tính từ góc trên trái khối chữ.
     */
    private function layout_image_text(array $text, float $size, float $max_width, string $design = 'list'): array
    {
        $title = $text['title'];
        $points = $text['points'];
        $specs = $hero = [];
        foreach ($points as $point) {
            if ($spec = $this->split_image_spec($point['label'])) {
                $specs[] = $spec;
                if (!$hero && mb_strlen($spec['value']) <= 12) {
                    $hero = $spec + $point;
                }
            }
        }
        if ($design === 'specs' && count($specs) < 2) {
            $design = 'checks';
        }
        if (!$points || ($design === 'number' && !$hero)) {
            $design = 'headline';
        }

        $items = [];
        $y = 0.0;
        $fits = true;
        $add = function (string $font, string $value, float $font_size, float $line_height, string $color, float $x = 0, float $right = 0) use (&$items, &$y, &$fits, $max_width): void {
            $width = $max_width - $x - $right;
            foreach ($this->balance_image_text($font, $value, $font_size, $width) as $line) {
                $fits = $fits && $this->image_text_width($font, $line, $font_size) <= $width;
                $items[] = ['type' => 'text', 'font' => $font, 'color' => $color, 'text' => $line, 'size' => $font_size, 'x' => $x, 'y' => $y + $font_size * ($line_height + 0.72) / 2];
                $y += $font_size * $line_height;
            }
        };
        $add_title = function (float $ratio, float $gap) use ($add, &$y, $title, $size): void {
            if ($title !== '') {
                $add('title', $title, $size * $ratio, 1.22, 'title');
                $y += $size * $gap;
            }
        };
        // Khoảng trắng không ngắt giữ cả con số và đơn vị trên cùng một dòng.
        $keep_value = function (string $label): string {
            $spec = $this->split_image_spec($label);

            return $spec ? str_replace($spec['value'], str_replace(' ', "\u{00A0}", $spec['value']), $label) : $label;
        };
        $add_point = function (array $point, float $x = 0, float $right = 0) use ($add, $keep_value, &$y, $size): void {
            $add('label', $keep_value($point['label']), $size * 0.5, 1.34, 'label', $x, $right);
            if ($point['detail'] !== '') {
                $y += $size * 0.06;
                $add('detail', $point['detail'], $size * 0.4, 1.45, 'detail', $x, $right);
            }
        };

        switch ($design) {
            case 'headline':
                $details = array_values(array_filter(array_column($points, 'detail')));
                $add_title(1.45, 0.4);
                $sentence = $details[0] ?? $points[0]['label'] ?? '';
                if ($sentence !== '') {
                    $add('detail', $sentence, $size * 0.54, 1.45, 'detail');
                }
                break;

            case 'number':
                if ($title !== '') {
                    $add('label', $title, $size * 0.56, 1.34, 'title');
                    $y += $size * 0.45;
                }
                $value_width = $this->image_text_width('title', $hero['value'], $size * 1.9);
                $add('title', $hero['value'], $size * 1.9 * min(1, $max_width * 0.98 / max(1, $value_width)), 1.15, 'accent');
                $y += $size * 0.12;
                $add('label', $hero['name'], $size * 0.62, 1.34, 'label');
                if ($hero['detail'] !== '') {
                    $y += $size * 0.08;
                    $add('detail', $hero['detail'], $size * 0.44, 1.45, 'detail');
                }
                break;

            case 'specs':
                $add_title(0.85, 0.4);
                $name_size = $size * 0.42;
                $value_size = $size * 0.52;
                $two_columns = true;
                foreach ($specs as $spec) {
                    $two_columns = $two_columns && $this->image_text_width('detail', $spec['name'], $name_size) + $this->image_text_width('label', $spec['value'], $value_size) + $size * 0.5 <= $max_width;
                }
                foreach ($specs as $spec) {
                    $items[] = ['type' => 'line', 'y' => $y, 'w' => $max_width, 'h' => $size * 0.03];
                    $y += $size * 0.24;
                    if ($two_columns) {
                        $row = $y;
                        $baseline = $value_size * 1.03;
                        $items[] = ['type' => 'text', 'font' => 'detail', 'color' => 'detail', 'text' => $spec['name'], 'size' => $name_size, 'y' => $row + $baseline];
                        $items[] = ['type' => 'text', 'font' => 'label', 'color' => 'accent', 'text' => $spec['value'], 'size' => $value_size, 'x' => $max_width - $this->image_text_width('label', $spec['value'], $value_size), 'y' => $row + $baseline];
                        $y += $value_size * 1.34;
                    } else {
                        $add('detail', $spec['name'], $name_size, 1.45, 'detail');
                        $add('label', $spec['value'], $value_size, 1.34, 'accent');
                    }
                    $y += $size * 0.24;
                }
                break;

            case 'cards':
                $add_title(0.95, 0.5);
                $padding = $size * 0.36;
                foreach (array_slice($points, 0, 2) as $index => $point) {
                    $y += $index ? $size * 0.3 : 0;
                    $start = $y;
                    $card = count($items);
                    $items[] = [];
                    $y += $padding * 0.8;
                    $add_point($point, $padding, $padding);
                    $y += $padding * 0.8;
                    $items[$card] = ['type' => 'card', 'y' => $start, 'w' => $max_width, 'h' => $y - $start, 'radius' => $size * 0.24];
                }
                break;

            case 'checks':
                $add_title(1.1, 0.4);
                $mark = $size * 0.52;
                foreach ($points as $index => $point) {
                    $y += $index ? $size * 0.3 : 0;
                    $items[] = ['type' => 'check', 'y' => $y + $size * 0.09, 'w' => $mark];
                    $add('label', $keep_value($point['label']), $size * 0.54, 1.34, 'label', $mark + $size * 0.28);
                }
                break;

            case 'steps':
                $add_title(0.85, 0.45);
                foreach (array_slice($points, 0, 3) as $index => $point) {
                    $y += $index ? $size * 0.45 : 0;
                    $items[] = ['type' => 'text', 'font' => 'title', 'color' => 'accent', 'text' => '0' . ($index + 1), 'size' => $size * 0.85, 'y' => $y + $size * 0.72];
                    $add_point($point, $size * 1.45);
                }
                break;

            default:
                $add_title(1, 0.3);
                if ($title !== '') {
                    $items[] = ['type' => 'bar', 'y' => $y, 'w' => $size * 1.1, 'h' => max(2, $size * 0.07)];
                    $y += $size * 0.62;
                }
                foreach (array_slice($points, 0, 3) as $index => $point) {
                    $y += $index ? $size * 0.42 : 0;
                    $add_point($point);
                }
        }

        return ['items' => $items, 'height' => $y, 'fits' => $fits];
    }

    private function image_text_width(string $type, string $text, float $size): float
    {
        $box = imagettfbbox($size * 0.75, 0, $this->image_font($type), $text);

        return $box ? $box[2] - $box[0] : PHP_INT_MAX;
    }

    /** Xuống dòng sao cho các dòng dài gần bằng nhau, tránh một chữ lẻ ở dòng cuối. */
    private function balance_image_text(string $type, string $text, float $size, float $max_width): array
    {
        $lines = $this->wrap_image_text($type, $text, $size, $max_width);
        for ($ratio = 0.95; count($lines) > 1 && $ratio >= 0.5; $ratio -= 0.05) {
            $narrower = $this->wrap_image_text($type, $text, $size, $max_width * $ratio);
            if (count($narrower) > count($lines)) {
                break;
            }
            $lines = $narrower;
        }

        return $lines;
    }

    /** @return string[] */
    private function wrap_image_text(string $type, string $text, float $size, float $max_width): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->image_text_width($type, $candidate, $size) > $max_width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        $lines[] = $line;

        return $lines;
    }
}
