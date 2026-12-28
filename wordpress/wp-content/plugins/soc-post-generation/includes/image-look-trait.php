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
            'blog'        => __('Ảnh minh hoạ blog, plugin dựng theo mẫu (cần API render HTML)', 'spg'),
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
     * - frame: bố cục tổng thể, chữ nằm ở đâu so với sản phẩm, xem image_text_frame().
     * - text_first: chữ ở bên trái (ảnh ngang) hoặc phía trên (ảnh dọc, dải chữ trên, poster).
     * - design: kiểu trình bày chữ, xem layout_image_text().
     * - align: khối chữ nằm ở đâu theo chiều dọc, 0 là trên cùng, 1 là dưới cùng.
     * - accent: màu nhấn hợp với bối cảnh, gồm màu dùng trên nền tối và trên nền sáng.
     * - composition, arrangement, shot, hands, props: bố cục hình do AI vẽ, xem image_compositions().
     *
     * @return array{scene: string, composition: string, arrangement: string, shot: string, hands: bool, props: bool, frame: string, text_first: bool, design: string, skin: string, align: float, accent: array}
     */
    private function image_variant(int $index, string $topic): array
    {
        $scenes = [
            'Studio tối, nền chuyển sắc xanh navy sang xanh ngọc và tím, quầng sáng lớn phía sau sản phẩm, mặt kính bóng phản chiếu.',
            'Studio sáng, nền chuyển sắc từ trắng ngà sang cam đào và hồng nhạt, bóng đổ mềm, sạch và thoáng.',
            'Mặt bàn gỗ óc chó trong không gian nội thất hiện đại, nắng sớm vàng ấm hắt qua cửa sổ, hậu cảnh xoá mờ có cây xanh.',
            'Bục trưng bày hình khối màu xanh cobalt và cam san hô, ánh sáng gắt vừa phải tạo mảng bóng đổ đồ hoạ, phong cách hiện đại.',
            'Bề mặt đá cẩm thạch sáng, tường be có bóng lá cây đổ xiên, ánh sáng tự nhiên, thanh lịch.',
            'Không gian trong toà nhà cao tầng lúc hoàng hôn, hậu cảnh là ánh đèn thành phố xoá mờ màu hổ phách và xanh đậm.',
            'Nền nhung đỏ rượu chuyển sang tím mận, một luồng sáng vàng đồng chiếu chéo, sang trọng và ấm.',
            'Nền xanh bạc hà chuyển sang xanh da trời nhạt, vài tấm kính mờ dựng phía sau, ánh sáng trong trẻo.',
            'Studio than chì gần đen, một dải đèn viền lạnh chạy dọc phía sau, mặt nền đá tối phản chiếu nhẹ, cao cấp và mạnh mẽ.',
            'Nền vàng bơ ấm chuyển sang kem, nắng chiều chiếu chéo tạo bóng đổ dài mềm, tươi vui.',
            'Mặt vải lụa màu xanh rêu gợn sóng mềm, ánh sáng dịu từ một bên, sang trọng tự nhiên.',
            'Nền xám xanh tối giản kiểu Bắc Âu, tường trơn, ánh sáng ban ngày khuếch tán, tinh tế.',
        ];
        $compositions = $this->image_compositions($topic);
        $composition = $compositions[$index % count($compositions)];

        $accents = [
            [[94, 226, 222], [0, 122, 128]],
            [[255, 180, 150], [200, 78, 44]],
            [[240, 200, 130], [150, 94, 30]],
            [[255, 150, 112], [30, 74, 190]],
            [[226, 206, 170], [128, 98, 62]],
            [[255, 190, 92], [176, 96, 12]],
            [[246, 196, 140], [140, 24, 60]],
            [[140, 236, 200], [8, 112, 116]],
            [[120, 200, 255], [20, 96, 170]],
            [[255, 196, 80], [168, 92, 0]],
            [[200, 226, 150], [62, 100, 40]],
            [[170, 200, 230], [40, 74, 110]],
        ];
        $templates = $this->image_text_templates();
        $template = $templates[$index % count($templates)];
        // Dải chữ trên và poster luôn để chữ phía trên, dải chữ dưới luôn để chữ phía dưới.
        $text_first = ['top' => true, 'poster' => true, 'bottom' => false][$template['frame']]
            ?? ($index + intdiv($index, count($templates))) % 2 === 0;

        return [
            'template' => $index % count($templates) + 1,
            'frame' => $template['frame'],
            'design' => $template['layout'],
            'skin' => $template['skin'],
            'align' => [0.1, 0.35, 0.6][$index % 3],
            // Màu nhấn đi cùng bối cảnh nên dùng chung thứ tự.
            'accent' => $accents[$index % count($scenes)],
            'scene' => $scenes[$index % count($scenes)],
            'composition' => $composition['key'],
            'arrangement' => $composition['arrangement'],
            'shot' => $composition['shot'],
            'hands' => $composition['hands'],
            'props' => $composition['props'],
            // Đổi phía mỗi vòng để cùng một mẫu lần sau nằm ở phía còn lại.
            'text_first' => $text_first,
        ];
    }

    /**
     * Chỉ đạo hình ảnh cho cả bài, do AI chọn theo sản phẩm và chủ đề từng ảnh, nên dùng được cho mọi ngành hàng:
     * - mood, scenes: một tông bối cảnh chung cho cả bài và 3 biến thể cùng tông, để các ảnh trông cùng một bộ.
     * - accent: màu nhấn hợp tông, dùng cho chữ in lên ảnh.
     * - images[i]: biến thể bối cảnh và đạo cụ minh hoạ đúng nội dung của ảnh thứ i.
     *
     * Gọi AI một lần cho mỗi bài và lưu lại; các ảnh vẽ song song chờ lượt đang soạn. Lỗi thì trả về mảng rỗng
     * để dùng bối cảnh xoay vòng như cũ.
     */
    private function image_art_direction(int $post_id, int $partner_id): array
    {
        $positions = array_values(array_filter((array) get_post_meta($post_id, 'pg_postitions_ai', true), 'is_array'));
        if (!$post_id || !$positions) {
            return [];
        }
        $title = wp_strip_all_tags((string) get_post_field('post_title', $post_id, 'raw'));
        $lines = [];
        foreach ($positions as $index => $item) {
            $summary = mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) ($item['section_summary'] ?? '')))), 0, 240);
            $lines[] = "Ảnh {$index}: " . trim((string) ($item['caption'] ?? '')) . ($summary !== '' ? " — {$summary}" : '');
        }
        $key = md5('v3|' . $title . '|' . implode('|', $lines));

        $lock = 'pg_art_direction_' . $post_id;
        for ($wait = 0; ; $wait++) {
            wp_cache_delete($post_id, 'post_meta');
            $saved = get_post_meta($post_id, 'pg_image_art_direction', true);
            if (is_array($saved) && ($saved['key'] ?? '') === $key) {
                return (array) ($saved['data'] ?? []);
            }
            if (!get_transient($lock) || $wait >= 20) {
                break;
            }
            sleep(3);
        }
        set_transient($lock, 1, 2 * MINUTE_IN_SECONDS);

        $brief = get_post_meta($post_id, 'pg_image_product_brief', true);
        $category = (string) get_post_meta($post_id, 'pg_crawl_category', true);
        $input = "Bài viết: {$title}\n"
            . ($category !== '' ? "Danh mục: {$category}\n" : '')
            . (is_array($brief) && !empty($brief['text']) ? "Sản phẩm trông như sau:\n{$brief['text']}\n" : '')
            . "\nCác ảnh trong bài:\n" . implode("\n", $lines);
        $system = <<<'SYSTEM'
        Bạn là giám đốc hình ảnh cho ảnh quảng cáo sản phẩm, làm cho mọi ngành hàng. Từ bài viết và danh sách ảnh, lên chỉ đạo hình ảnh chung cho cả bài.

        Quy tắc:
        - Xác định ngành hàng và khách hàng mục tiêu, rồi chọn bối cảnh, chất liệu, ánh sáng hợp với họ. Ví dụ: đồ công nghệ hợp studio tối, kim loại, đèn viền; thảo dược, thực phẩm hợp gỗ, vải lanh, gốm, lá xanh, nắng ấm; mỹ phẩm hợp đá cẩm thạch, màu pastel, lụa; đồ trẻ em hợp màu tươi sáng, mềm mại; nội thất hợp không gian sống thật. Đây chỉ là ví dụ, hãy tự chọn cho đúng ngành hàng của bài.
        - mood: một câu nêu tông màu, chất liệu và ánh sáng chung cho cả bài.
        - scenes: đúng 3 bối cảnh cùng tông màu và chất liệu với mood, khác nhau về góc nhìn, bề mặt hoặc hậu cảnh. Mỗi bối cảnh một câu, tả nền, bề mặt đặt sản phẩm và ánh sáng. Không có người, không có chữ.
        - accent: một mã màu hex làm màu nhấn cho chữ in trên ảnh, hợp với tông của bài.
        - images: mỗi ảnh trong danh sách một mục, đúng thứ tự:
          - scene: số thứ tự bối cảnh trong scenes (0, 1 hoặc 2). Các ảnh liền nhau dùng bối cảnh khác nhau.
          - shot: góc chụp và cỡ cảnh của ảnh này. Các ảnh trong bài phải khác nhau rõ về góc chụp, không ảnh nào cũng chụp chính diện. Chọn trong: chính diện ngang tầm mắt; nghiêng 3/4 hơi thấp; nhìn chéo từ trên xuống; nằm nghiêng trên mặt nền; cận cảnh phần đáng chú ý của sản phẩm (chất liệu, thành phần, chi tiết) mà vẫn nhận ra sản phẩm; sản phẩm đặt cạnh thành phẩm hoặc dụng cụ khi dùng. Chọn góc hợp với nội dung của ảnh, ví dụ ảnh về thành phần, chất lượng hợp cận cảnh; ảnh về cách dùng hợp góc có dụng cụ.
          - props: 1 đến 3 đạo cụ nhỏ minh hoạ đúng nội dung của ảnh đó, hoặc chuỗi rỗng nếu ảnh chỉ cần sản phẩm. Ví dụ ảnh về cách dùng thì có dụng cụ hoặc thành phẩm khi dùng; ảnh về thành phần, chất liệu thì có nguyên liệu hoặc mẫu chất liệu thật; ảnh về bảo quản thì có vật dụng bảo quản; ảnh về phụ kiện hay kết nối thì có đúng phụ kiện đó. Đạo cụ không có chữ, logo, không phải sản phẩm của hãng khác.
        - poster: chữ cho ảnh bìa đầu bài:
          - word: tên gọi ngắn của sản phẩm, 1 đến 3 từ, tối đa 16 ký tự, lấy nguyên văn từ tên bài, ví dụ "Bạch chỉ", "Máy lọc nước".
          - tagline: 2 đến 5 từ nói điểm nổi bật hoặc loại sản phẩm, tối đa 32 ký tự, lấy từ bài, ví dụ "Thảo dược lát khô".
        - Viết tiếng Việt. Chỉ trả về JSON, không giải thích:
        {"mood": "...", "scenes": ["...", "...", "..."], "accent": "#RRGGBB", "poster": {"word": "...", "tagline": "..."}, "images": [{"scene": 0, "shot": "...", "props": "..."}]}
        SYSTEM;

        $data = [];
        $gemini = new SOCGemini();
        $api_key = $this->getApiKeyContent($partner_id);
        if ($api_key) {
            $gemini->setDefaultAPIKey($api_key);
        }
        $response = $gemini->generate_content_AI([$input], [], [], $system);
        // AI đôi khi chèn chữ Hán, chữ Hàn hay chữ Nhật vào câu tiếng Việt: bỏ đi.
        $response = is_string($response) ? preg_replace('/[\p{Han}\p{Hangul}\p{Hiragana}\p{Katakana}]+/u', '', $response) : $response;
        $json = is_string($response) && $this->is_valid_response($response) ? $this->handle_gemini_json($response) : null;
        $scenes = is_array($json) ? array_values(array_filter(array_map(
            static fn($scene): string => is_scalar($scene) ? mb_substr(trim((string) $scene), 0, 300) : '',
            (array) ($json['scenes'] ?? [])
        ))) : [];
        if ($scenes) {
            $images = [];
            foreach (array_values((array) ($json['images'] ?? [])) as $index => $image) {
                $images[$index] = [
                    'scene' => is_numeric($image['scene'] ?? null) ? (int) $image['scene'] % count($scenes) : $index % count($scenes),
                    'shot' => is_scalar($image['shot'] ?? null) ? mb_substr(trim((string) $image['shot']), 0, 240) : '',
                    'props' => is_scalar($image['props'] ?? null) ? mb_substr(trim((string) $image['props']), 0, 240) : '',
                ];
            }
            $data = [
                'mood' => is_scalar($json['mood'] ?? null) ? mb_substr(trim((string) $json['mood']), 0, 300) : '',
                'scenes' => array_slice($scenes, 0, 3),
                'accent' => preg_match('/^#?([0-9a-f]{6})$/i', trim((string) ($json['accent'] ?? '')), $hex) ? $hex[1] : '',
                'images' => $images,
                'poster' => [
                    'word' => is_scalar($json['poster']['word'] ?? null) ? mb_substr(trim((string) $json['poster']['word']), 0, 20) : '',
                    'tagline' => is_scalar($json['poster']['tagline'] ?? null) ? mb_substr(trim((string) $json['poster']['tagline']), 0, 40) : '',
                ],
            ];
        }
        update_post_meta($post_id, 'pg_image_art_direction', ['key' => $key, 'data' => $data]);
        delete_transient($lock);

        return $data;
    }

    /** Áp chỉ đạo hình ảnh của bài vào biến thể của ảnh thứ $index: bối cảnh cùng tông, màu nhấn và đạo cụ theo nội dung. */
    private function apply_art_direction(array $variant, array $direction, int $index): array
    {
        if (empty($direction['scenes'])) {
            return $variant;
        }
        $image = $direction['images'][$index] ?? ['scene' => $index % count($direction['scenes']), 'props' => ''];
        $variant['scene'] = trim(($direction['scenes'][$image['scene']] ?? $direction['scenes'][0]) . ' ' . ($direction['mood'] ?? ''));
        // Góc chụp riêng cho từng ảnh để cả bộ không cùng một kiểu chính diện. Bố cục có bàn tay giữ nguyên góc của nó.
        if (($image['shot'] ?? '') !== '' && empty($variant['hands'])) {
            $variant['shot'] = $image['shot'];
        }
        if (($image['props'] ?? '') !== '') {
            $variant['props'] = true;
            $variant['props_hint'] = $image['props'];
        }
        if (($direction['accent'] ?? '') !== '') {
            $rgb = array_map('hexdec', str_split($direction['accent'], 2));
            $mix = static fn(array $color, int $to, float $amount): array => array_map(static fn(int $value): int => (int) round($value + ($to - $value) * $amount), $color);
            // Cặp màu nhấn: bản sáng dùng trên nền tối, bản đậm dùng trên nền sáng.
            $variant['accent'] = [$mix($rgb, 255, 0.35), $mix($rgb, 0, 0.3)];
        }

        return $variant;
    }

    /**
     * Bố cục hình do AI vẽ, chọn theo chủ đề của đoạn bài. Dùng được cho mọi ngành hàng và mọi kiểu bài:
     * ngoài ảnh một sản phẩm còn có ảnh kèm vật phụ như dây nối, phụ kiện, bộ phận tách lớp, các phiên bản xếp hàng...
     * Chủ đề khớp nhiều nhóm thì gộp các nhóm lại. Không khớp nhóm nào thì dùng các bố cục chung.
     *
     * @return array<int, array{key: string, arrangement: string, shot: string, hands: bool, props: bool}> props: có vật phụ ngoài sản phẩm.
     */
    private function image_compositions(string $topic): array
    {
        $hero = 'Một sản phẩm duy nhất là chủ thể, chiếm 55 đến 70% phần ảnh dành cho sản phẩm, có khoảng thở xung quanh.';
        $make = static fn(string $key, string $arrangement, string $shot, bool $hands = false): array => compact('key', 'arrangement', 'shot', 'hands') + ['props' => $arrangement !== $hero];
        $shots = [
            'front' => $make('hero_front', $hero, 'Góc 3/4 từ phía trước, ngang tầm mắt, thấy cả mặt trước và chiều sâu sản phẩm.'),
            'back' => $make('hero_back', $hero, 'Góc 3/4 từ phía sau hoặc mặt bên, hạ thấp máy ảnh để sản phẩm trông vững chãi.'),
            'top' => $make('hero_top', $hero, 'Nhìn chéo từ trên cao xuống khoảng 60 độ, thấy toàn bộ mặt trên của sản phẩm.'),
            'side' => $make('hero_side', $hero, 'Nhìn ngang từ cạnh bên, nhấn vào đường nét và độ dày của sản phẩm.'),
            'hands' => $make('hero_hands', $hero, 'Sản phẩm đang được sử dụng đúng cách, chỉ thấy bàn tay tự nhiên của người dùng, không thấy mặt.', true),
            'macro' => $make('hero_macro', $hero, 'Chụp cận cảnh một phần sản phẩm, lấy nét vào chất liệu và chi tiết, phần còn lại xoá mờ.'),
        ];
        // Ảnh so sánh phải cho thấy điểm khác, nếu không hai chiếc trông như một.
        $differ = 'Các bên phải khác nhau rõ ràng và đúng ở những điểm được so sánh trong nội dung, ví dụ kích thước (giữ đúng tỷ lệ kích thước thật giữa hai bên), số camera, kiểu dáng, màu sắc. Những điểm nội dung nói giống nhau thì vẽ giống nhau. Không rõ điểm khác thì cho hai bên khác màu.';
        $context = 'Sản phẩm đặt trong không gian sử dụng thật của chính nó (ví dụ phòng khách, nhà bếp, bàn làm việc, phòng tắm, tủ đồ, ngoài trời, tuỳ loại sản phẩm), kèm 2 đến 3 vật dụng nhỏ hợp không gian đó, nhỏ hơn hẳn sản phẩm.';

        $general = [
            $shots['front'],
            $make('context', $context, 'Góc 3/4 nhìn chéo từ trên xuống khoảng 35 độ.'),
            $shots['back'],
            $make('float', 'Sản phẩm lơ lửng nghiêng nhẹ trong không trung, xung quanh có 3 đến 4 khối hình học nhỏ (khối cầu, khối trụ, khối hộp) cùng tông màu bối cảnh lơ lửng ở các độ sâu khác nhau, bóng đổ mềm bên dưới.', 'Góc 3/4 từ phía trước, hơi thấp.'),
            $shots['top'],
            $make('pedestal', 'Sản phẩm đặt trên một bục trưng bày hình trụ, bên cạnh có 1 đến 2 bục thấp hơn để trống, kiểu trưng bày triển lãm cao cấp.', 'Ngang tầm mắt, hơi lệch sang một bên.'),
            $shots['hands'],
            $make('duo', 'Hai chiếc cùng mẫu sản phẩm đặt so le: chiếc phía trước quay mặt chính về người xem, chiếc phía sau quay mặt lưng hoặc mặt bên, để thấy được hai mặt của sản phẩm.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
            $shots['side'],
            $make('mirror', 'Sản phẩm đặt trên mặt phẳng bóng như gương hoặc mặt nước tĩnh, phản chiếu rõ và mềm bên dưới, xung quanh trống thoáng.', 'Ngang tầm mặt nền, hơi thấp, thấy trọn phần phản chiếu.'),
            $shots['macro'],
            $make('nature', 'Sản phẩm đặt trên chất liệu tự nhiên hợp tông màu sản phẩm như phiến đá phẳng, khúc gỗ cắt ngang hoặc lớp cát mịn, điểm 1 đến 2 nhành lá hoặc cành khô nhỏ.', 'Góc 3/4 từ phía trước, hơi thấp.'),
            $make('stack', 'Sản phẩm đặt trên bậc cao nhất của 2 đến 3 tấm phẳng xếp lệch nhau như bậc thang (tấm acrylic mờ, gỗ hoặc đá), các tấm trơn, cùng tông màu bối cảnh.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
            $make('arch', 'Sản phẩm đứng trước một khối vòm cong hoặc khung tròn lớn dựng phía sau như phông trưng bày kiến trúc, vòm trơn cùng tông màu bối cảnh, sản phẩm nổi bật trên nền vòm.', 'Chính diện, ngang tầm mắt.'),
            $make('minimal', 'Một sản phẩm đứng một mình trong khoảng trống rộng, tối giản tuyệt đối, một nguồn sáng gắt từ bên cạnh tạo bóng đổ dài, rõ nét trên mặt nền.', 'Ngang tầm mắt, hơi chéo.'),
        ];

        $compare = '/so sánh|khác nhau|khác biệt|\bvs\b|đời trước|thế hệ trước|thế hệ mới/iu';
        $groups = [
            // Kết nối: cổng, jack cắm, đầu nối, dây cáp, ổ cắm.
            '/cổng|kết nối|jack|giắc|đầu nối|dây cáp|\bcáp\b|usb|type-?c|thunderbolt|hdmi|displayport|rj45|ethernet|ổ cắm|phích cắm|khe thẻ|thẻ nhớ|\bport/iu' => [
                $make('connect_macro', 'Cận cảnh vị trí cổng, đầu nối hoặc khớp nối của sản phẩm là tâm điểm. 1 đến 2 dây hoặc đầu nối đúng loại được nhắc trong nội dung cắm hẳn vào đúng vị trí, dây nối liền và nằm trên mặt nền, uốn mềm ra khỏi khung hình. Các vị trí còn lại để trống, nhìn rõ hình dạng. Phần còn lại của sản phẩm xoá mờ dần.', 'Nhìn ngang ở tầm thấp, sát cạnh có cổng hoặc đầu nối, độ sâu trường ảnh nông.'),
                $make('connect_cables', 'Sản phẩm đặt chéo trên mặt nền, 2 đến 3 dây với đầu nối tương ứng được nhắc trong nội dung nằm trên mặt nền, xếp gọn thành những đường cong song song phía trước; đầu nối hướng về cạnh có cổng của sản phẩm, một sợi đang cắm vào. Cạnh có cổng quay về phía máy ảnh.', 'Nhìn chéo từ trên xuống khoảng 45 độ.'),
                $make('connect_setup', 'Sản phẩm nối dây gọn gàng với 1 đến 2 thiết bị được nhắc trong nội dung. Thiết bị phụ nhỏ hơn và lùi về phía sau, sản phẩm vẫn là tâm điểm.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
                $shots['side'],
            ],
            // Phụ kiện, quà tặng, trọn bộ, mở hộp.
            '/phụ kiện|đi kèm|tặng kèm|quà tặng|trọn bộ|combo|bộ sản phẩm|full ?box|mở hộp|unbox|hộp/iu' => [
                $make('flatlay', 'Bố cục flat-lay kiểu knolling: sản phẩm ở giữa, các phụ kiện hoặc món đi kèm được nhắc trong nội dung xếp ngay ngắn quanh sản phẩm theo hàng lối, khoảng cách đều nhau, song song với cạnh khung hình.', 'Nhìn thẳng từ trên xuống, vuông góc với mặt nền.'),
                $make('accessory_group', 'Sản phẩm ở giữa làm tâm điểm, 2 đến 3 phụ kiện hoặc món đi kèm được nhắc trong nội dung đặt phía trước và hai bên ở các độ cao khác nhau, nhỏ hơn sản phẩm, như ảnh trọn bộ.', 'Góc 3/4 từ phía trước, hơi thấp.'),
                $make('accessory_use', 'Sản phẩm đang được dùng cùng phụ kiện chính được nhắc trong nội dung, đúng cách dùng thật của phụ kiện đó.', 'Nhìn chéo từ trên xuống khoảng 45 độ, lấy nét vào chỗ phụ kiện gặp sản phẩm.', true),
                $make('accessory_unbox', 'Cảnh mở hộp: sản phẩm và các món đi kèm được nhắc trong nội dung đặt trong và cạnh một hộp giấy trơn màu trung tính đang mở nắp. Hộp không có chữ, không có logo.', 'Nhìn chéo từ trên xuống khoảng 50 độ.'),
            ],
            // Cấu tạo bên trong, bộ phận, linh kiện, thành phần, nguyên liệu.
            '/linh kiện|cấu tạo|cấu trúc|bên trong|bộ phận|thành phần|nguyên liệu|nâng cấp|\bram\b|ssd|ổ cứng|nvme|bo mạch|tản nhiệt|động cơ|lõi lọc|màng lọc/iu' => [
                $make('exploded', 'Ảnh render 3D chân thực kiểu exploded view: sản phẩm ở dưới, các bộ phận, linh kiện hoặc lớp cấu tạo được nhắc trong nội dung lơ lửng tách lớp phía trên theo một trục thẳng, khoảng cách đều, ánh sáng làm nổi chi tiết từng phần.', 'Góc 3/4 nhìn chéo từ trên xuống khoảng 30 độ.'),
                $make('parts_tray', 'Sản phẩm đặt một bên, cạnh đó các bộ phận, linh kiện hoặc thành phần được nhắc trong nội dung xếp ngay ngắn trên khay hoặc mặt nền sạch, kèm 1 đến 2 dụng cụ phù hợp nếu cần.', 'Nhìn chéo từ trên xuống khoảng 60 độ.'),
                $make('parts_macro', 'Cận cảnh macro bộ phận hoặc thành phần chính được nhắc trong nội dung, lấy nét vào chi tiết bề mặt. Sản phẩm xoá mờ phía sau nhưng vẫn nhận ra.', 'Góc thấp, gần như sát mặt nền.'),
            ],
            // Chất liệu, bề mặt, hoàn thiện.
            '/chất liệu|chất vải|\bvải\b|cotton|\bda\b|kim loại|nhôm|thép|\bgỗ\b|gốm|\bsứ\b|bề mặt|hoàn thiện|đường may|kết cấu/iu' => [
                $make('material_macro', $hero, 'Cận cảnh macro bề mặt chất liệu, thấy rõ vân, sợi hoặc độ bóng; ánh sáng xiên làm nổi kết cấu, phần còn lại xoá mờ.'),
                $make('material_raw', 'Sản phẩm đặt cạnh một mẫu nguyên liệu thô đúng chất liệu được nhắc trong nội dung (ví dụ cuộn vải, khối gỗ, tấm kim loại, viên đá), nhỏ hơn sản phẩm.', 'Góc 3/4 từ phía trước, hơi thấp.'),
                $make('material_touch', $hero, 'Một bàn tay chạm nhẹ lên bề mặt sản phẩm, lấy nét vào chỗ ngón tay chạm chất liệu.', true),
            ],
            // Màn hình, hiển thị.
            '/màn hình|hiển thị|display|screen/iu' => [
                $make('screen_front', $hero, 'Chính diện, màn hình của sản phẩm bật sáng là tâm điểm, hiện ảnh phong cảnh thiên nhiên rực rỡ, sắc nét.'),
                $make('screen_corner', $hero, 'Cận cảnh một góc màn hình đang hiện ảnh nhiều màu, thấy rõ viền màn hình, phần còn lại xoá mờ.'),
                $make('screen_context', $context . ' Màn hình bật sáng, hiện ảnh màu tươi sắc nét.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
            ],
            // Phím, nút, bảng điều khiển.
            '/bàn phím|phím bấm|nút bấm|nút điều khiển|bảng điều khiển|núm xoay|touchpad|bàn di|keyboard/iu' => [
                $make('controls_macro', $hero, 'Cận cảnh khu vực phím, nút hoặc bảng điều khiển của sản phẩm, lấy nét vào chi tiết, phần còn lại xoá mờ.'),
                $make('controls_hands', $hero, 'Một bàn tay đang thao tác trên phím, nút hoặc bảng điều khiển, lấy nét vào đầu ngón tay.', true),
            ],
            // Kích thước, độ mỏng, trọng lượng.
            '/mỏng|nhẹ|trọng lượng|kích thước|kích cỡ|nhỏ gọn|di động|dung tích|\bsize\b/iu' => [
                $make('size_side', $hero, 'Nhìn ngang từ cạnh bên ở tầm thấp, nhấn vào độ dày và đường nét của sản phẩm.'),
                $make('size_hand', $hero, 'Một bàn tay cầm hoặc nhấc sản phẩm để thấy kích thước thật; sản phẩm quá lớn để cầm thì bàn tay đặt lên sản phẩm.', true),
                $make('size_compare', 'Sản phẩm đặt cạnh một vật quen thuộc hợp ngành hàng (ví dụ cuốn sổ, cốc nước, chai nước, quả táo) để người xem ước lượng kích thước.', 'Nhìn ngang ở tầm thấp, sát mặt nền.'),
                $make('size_carry', 'Sản phẩm được đặt gọn vào nơi cất giữ hoặc mang theo phù hợp với nó, ví dụ túi, ba lô, ngăn tủ, góc bếp. Đồ đựng màu trung tính, không chữ, không logo.', 'Góc 3/4 từ phía trên.'),
            ],
            // Pin, sạc.
            '/\bpin\b|sạc|thời lượng|battery/iu' => [
                $make('power_charger', 'Sản phẩm đặt trên mặt nền, bộ sạc và dây sạc đúng loại được nhắc trong nội dung cuộn gọn bên cạnh, đầu sạc cắm vào sản phẩm.', 'Nhìn chéo từ trên xuống khoảng 45 độ.'),
                $make('power_onthego', $hero, 'Sản phẩm đang được dùng khi di chuyển hoặc ngoài trời, không cắm dây, chỉ thấy bàn tay tự nhiên của người dùng.', true),
                $make('power_outdoor', 'Sản phẩm đặt trên bàn nhỏ ở không gian ngoài trời thoáng đãng, không có dây cắm.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
            ],
            // Hiệu năng, công suất, vận hành.
            '/hiệu năng|công suất|mạnh mẽ|vận hành|tốc độ|performance|\bgame\b|gaming/iu' => [
                $make('perf_hero', $hero, 'Góc thấp 3/4 từ phía trước, ánh sáng tương phản mạnh, viền sáng sắc nét, sản phẩm trông mạnh mẽ.'),
                $make('perf_action', $context . ' Sản phẩm đang vận hành, có dấu hiệu hoạt động phù hợp với chính sản phẩm như đèn báo, luồng khí, hơi nước hoặc màn hình bật sáng.', 'Góc 3/4 từ phía trước, hơi thấp.'),
                $make('perf_hands', $hero, 'Sản phẩm đang được sử dụng cường độ cao, chỉ thấy bàn tay tự nhiên của người dùng.', true),
            ],
            // Hướng dẫn, mẹo, cách dùng, vệ sinh, bảo quản, lắp đặt.
            '/hướng dẫn|mẹo|cách (dùng|sử dụng|chọn|làm|vệ sinh|bảo quản|lắp|cài|kiểm tra|phối|chăm sóc)|vệ sinh|bảo quản|lắp đặt|cài đặt|các bước|quy trình/iu' => [
                $make('howto_hands', 'Đôi bàn tay đang thực hiện thao tác được nhắc trong chủ đề trên sản phẩm, ví dụ lắp, vệ sinh, kiểm tra, cất giữ. Cảnh rõ ràng, dễ hiểu ngay thao tác đang làm.', 'Nhìn chéo từ trên xuống khoảng 45 độ, lấy nét vào tay và chỗ đang thao tác.', true),
                $make('howto_prep', 'Sản phẩm và các dụng cụ hoặc vật dụng cần cho thao tác được nhắc trong nội dung bày gọn gàng trên mặt nền sạch, như cảnh chuẩn bị trước khi làm.', 'Nhìn thẳng từ trên xuống, vuông góc với mặt nền.'),
                $make('howto_context', $context, 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
            ],
            // So sánh, lựa chọn giữa các phiên bản hoặc đời máy.
            $compare => [
                $make('compare_pair', 'Hai sản phẩm hoặc hai phiên bản được so sánh trong chủ đề đặt cạnh nhau ngang hàng, cùng khoảng cách tới máy ảnh, cùng góc nhìn, cùng ánh sáng. ' . $differ, 'Chính diện hơi chéo, ngang tầm mắt.'),
                $make('compare_podium', 'Hai sản phẩm hoặc hai phiên bản được so sánh trong chủ đề, mỗi chiếc đứng trên một bục trưng bày riêng cùng chiều cao, hai bục cách nhau một khoảng nhỏ, đối xứng như hai bên của một cuộc so tài. ' . $differ, 'Ngang tầm mắt, chính diện.'),
                $make('compare_back', 'Hai sản phẩm hoặc hai phiên bản được so sánh trong chủ đề đặt cạnh nhau, chiếc bên trái quay mặt trước, chiếc bên phải quay mặt sau hoặc mặt có điểm khác biệt lớn nhất. ' . $differ, 'Góc 3/4 từ phía trước, hơi thấp.'),
                $make('compare_lineup', '2 đến 3 phiên bản hoặc dòng sản phẩm được nhắc trong nội dung xếp thành hàng chéo theo chiều sâu, cùng khoảng cách nhau. ' . $differ, 'Góc 3/4 từ phía trước, hơi thấp.'),
            ],
            // Màu sắc, phiên bản, bộ sưu tập.
            '/các màu|màu sắc|phiên bản|biến thể|bộ sưu tập|mẫu mới/iu' => [
                $make('variant_lineup', 'Các phiên bản màu hoặc mẫu được nhắc trong nội dung xếp thành hàng ngay ngắn, cùng góc, so le nhẹ theo chiều sâu.', 'Ngang tầm mắt, hơi chéo.'),
                $make('variant_fan', 'Các phiên bản màu hoặc mẫu được nhắc trong nội dung xếp xoè hình quạt hoặc chồng lớp so le gọn gàng.', 'Nhìn thẳng từ trên xuống.'),
            ],
            // Đối tượng người dùng, trải nghiệm thực tế.
            '/phù hợp|dành cho|đối tượng|ai nên|sinh viên|gia đình|văn phòng|trẻ em|người lớn tuổi|doanh nhân|trải nghiệm|thực tế/iu' => [
                $make('audience_context', 'Sản phẩm trong không gian sống, học tập hoặc làm việc của nhóm người dùng được nhắc trong nội dung, có vài vật dụng gợi đúng phong cách sống đó, không có người.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
                $make('audience_hands', $context, 'Sản phẩm đang được người dùng sử dụng đúng cách, thấy một phần cơ thể người dùng theo đúng tư thế dùng thật, không thấy mặt.', true),
            ],
            // Giá, khuyến mãi, bảo hành, nơi mua.
            '/giá bán|bảng giá|mức giá|giá (tốt|rẻ|bao nhiêu)|khuyến mãi|ưu đãi|giảm giá|bảo hành|chính hãng|mua ở đâu|cửa hàng/iu' => [
                $make('deal_pedestal', 'Sản phẩm đặt trên một bục trưng bày hình trụ dưới luồng sáng chiếu từ trên xuống, xung quanh tối dần, kiểu sản phẩm nổi bật trong cửa hàng cao cấp.', 'Ngang tầm mắt, hơi thấp.'),
                $make('deal_gift', 'Sản phẩm đặt cạnh một hộp quà trơn thắt nơ, hộp nhỏ hơn sản phẩm, không có chữ, không có logo.', 'Góc 3/4 từ phía trước, hơi cao.'),
                $make('deal_store', 'Sản phẩm đặt trên kệ trưng bày sáng sủa của cửa hàng, hậu cảnh kệ hàng xoá mờ, không có chữ, biển hiệu hay logo.', 'Góc 3/4 từ phía trước, ngang tầm mắt.'),
            ],
        ];

        // Bài so sánh cần thấy đủ các bên trong mọi ảnh nên không xen góc chụp một sản phẩm.
        if (preg_match($compare, $topic)) {
            return $groups[$compare];
        }

        $pool = [];
        foreach ($groups as $pattern => $group) {
            if (preg_match($pattern, $topic)) {
                foreach ($group as $item) {
                    $pool[$item['key']] = $item;
                }
            }
        }
        if (!$pool) {
            return $general;
        }
        // Thêm vài góc chụp chung để các ảnh cùng chủ đề vẫn khác nhau.
        foreach ([$shots['front'], $shots['top']] as $item) {
            $pool += [$item['key'] => $item];
        }

        return array_values($pool);
    }

    /**
     * 200 mẫu chữ in lên ảnh. Mỗi mẫu ghép 3 lựa chọn:
     *
     * Bố cục tổng thể (frame), xem image_text_frame():
     * - split: chữ một bên, sản phẩm một bên, chia gần đôi.
     * - wide: phần chữ rộng gần nửa ảnh, sản phẩm gọn hơn. Hợp với nhiều chữ.
     * - narrow: cột chữ hẹp, sản phẩm lớn. Hợp với ít chữ.
     * - top, bottom: dải chữ ngang phía trên hoặc phía dưới, sản phẩm ở phần còn lại.
     * - poster: chữ căn giữa phía trên, sản phẩm đứng giữa phía dưới như áp phích.
     *
     * Cách xếp chữ (layout), xem layout_image_text().
     *
     * Kiểu nền (skin):
     * - fade: lớp màu mờ dần từ mép ảnh.
     * - glass: tấm kính mờ bo góc ôm khối chữ.
     * - band: mảng màu đặc phủ phần chữ, kiểu trang tạp chí.
     * - frame: khung viền màu nhấn quanh khối chữ.
     * - rail: thanh màu nhấn dọc bên trái khối chữ.
     * - spotlight: quầng tối hoặc sáng hình bầu dục sau khối chữ.
     * - solid: khối màu nhấn đậm bo góc, chữ trắng, kiểu thẻ thương hiệu.
     *
     * Các mẫu liền nhau luôn khác bố cục tổng thể, và cùng bố cục thì khác cả cách xếp chữ lẫn kiểu nền.
     *
     * @return array<int, array{frame: string, layout: string, skin: string}>
     */
    private function image_text_templates(): array
    {
        static $templates = null;
        if ($templates !== null) {
            return $templates;
        }

        $designs = $this->image_frame_designs();
        $skins = ['fade', 'glass', 'band', 'frame', 'rail', 'spotlight', 'solid'];
        // Khung trong khung, hai đường dọc cạnh nhau hoặc thanh dọc cạnh chữ căn giữa trông rối.
        $skip = [
            'glass' => ['cards', 'grid'],
            'frame' => ['cards', 'grid'],
            'solid' => ['cards', 'grid'],
            'rail' => ['cards', 'grid', 'timeline', 'stats', 'columns'],
        ];
        // Hàng chờ của từng bố cục theo hình vuông Latin: mẫu thứ c lấy kiểu chữ c và kiểu nền c + vòng, không lặp cặp nào.
        // Mỗi bố cục bắt đầu lệch nhau để các mẫu liền nhau không cùng kiểu chữ hay kiểu nền.
        $queues = [];
        foreach (array_keys($designs) as $shift => $frame) {
            $list = $designs[$frame];
            for ($c = 0; $c < count($list) * count($skins); $c++) {
                $layout = $list[($c + $shift * 2) % count($list)];
                $skin = $skins[($c % count($list) + intdiv($c, count($list)) + $shift * 3) % count($skins)];
                if (!in_array($layout, $skip[$skin] ?? [], true) && !($frame === 'poster' && $skin === 'rail')) {
                    $queues[$frame][] = ['frame' => $frame, 'layout' => $layout, 'skin' => $skin];
                }
            }
        }
        // Chia đôi và chữ rộng dùng được nhiều kiểu chữ nhất nên xuất hiện nhiều hơn. Mỗi lượt lấy mẫu đầu hàng chờ
        // không trùng kiểu chữ và kiểu nền với mẫu vừa lấy.
        $cycle = ['split', 'top', 'wide', 'poster', 'narrow', 'bottom', 'split', 'wide'];
        $templates = [];
        for ($slot = 0; count($templates) < 200 && $slot < 1000; $slot++) {
            $frame = $cycle[$slot % count($cycle)];
            if (empty($queues[$frame])) {
                continue;
            }
            $previous = end($templates) ?: ['layout' => '', 'skin' => ''];
            $pick = 0;
            foreach ($queues[$frame] as $key => $candidate) {
                if ($candidate['layout'] !== $previous['layout'] && $candidate['skin'] !== $previous['skin']) {
                    $pick = $key;
                    break;
                }
            }
            $templates[] = $queues[$frame][$pick];
            array_splice($queues[$frame], $pick, 1);
        }

        return $templates;
    }

    /**
     * Kiểu xếp chữ dùng được trong từng bố cục tổng thể. Dải chữ ngang thấp nên chỉ hợp kiểu chữ trải ngang;
     * poster căn giữa nên chỉ hợp kiểu chữ ngắn, đối xứng.
     *
     * @return array<string, string[]>
     */
    private function image_frame_designs(): array
    {
        $all = ['list', 'headline', 'specs', 'cards', 'number', 'checks', 'steps', 'kicker', 'timeline', 'pills', 'inline', 'grid', 'stats'];
        // Kiểu chữ xếp chồng nhiều tầng (kicker, number) quá cao so với dải ngang nên chữ bị thu rất nhỏ.
        $band = ['headline', 'inline', 'pills', 'stats', 'columns'];

        return [
            'split' => $all,
            'wide' => array_merge($all, ['columns']),
            'narrow' => ['headline', 'number', 'kicker', 'checks', 'list', 'steps', 'specs', 'pills', 'timeline'],
            'top' => $band,
            'bottom' => $band,
            'poster' => ['headline', 'kicker', 'number', 'stats', 'pills', 'inline'],
        ];
    }

    /**
     * Vị trí vùng chữ của một bố cục tổng thể, theo tỷ lệ kích thước ảnh.
     *
     * - horizontal: chữ và sản phẩm chia theo chiều ngang (chữ bên trái hoặc phải), ngược lại chia theo chiều dọc.
     * - start, size: vùng chữ cách mép phía có chữ bao xa và dài bao nhiêu theo hướng chia.
     * - cross_start, cross_size: vị trí và độ dài theo hướng còn lại.
     * - center: khối chữ căn giữa (poster).
     * - band: dải chữ ngang thấp trên ảnh ngang, chỉ hợp kiểu chữ trải ngang.
     *
     * @return array{horizontal: bool, start: float, size: float, cross_start: float, cross_size: float, center: bool, band: bool}
     */
    private function image_text_frame(string $frame, bool $is_landscape): array
    {
        if ($is_landscape) {
            [$horizontal, $start, $size, $cross_start, $cross_size] = [
                'wide' => [true, 0.05, 0.42, 0.09, 0.82],
                'narrow' => [true, 0.05, 0.27, 0.1, 0.8],
                'top' => [false, 0.06, 0.3, 0.06, 0.88],
                'bottom' => [false, 0.06, 0.3, 0.06, 0.88],
                'poster' => [false, 0.06, 0.34, 0.14, 0.72],
            ][$frame] ?? [true, 0.05, 0.35, 0.09, 0.82];
        } else {
            // Ảnh dọc và vuông luôn chia trên dưới; các bố cục khác nhau ở độ cao phần chữ.
            [$horizontal, $start, $size, $cross_start, $cross_size] = [
                'wide' => [false, 0.05, 0.44, 0.07, 0.86],
                'narrow' => [false, 0.06, 0.27, 0.07, 0.86],
                'top' => [false, 0.06, 0.32, 0.07, 0.86],
                'bottom' => [false, 0.06, 0.32, 0.07, 0.86],
                'poster' => [false, 0.06, 0.34, 0.1, 0.8],
            ][$frame] ?? [false, 0.06, 0.36, 0.07, 0.86];
        }

        return [
            'horizontal' => $horizontal,
            'start' => $start,
            'size' => $size,
            'cross_start' => $cross_start,
            'cross_size' => $cross_size,
            'center' => $frame === 'poster',
            'band' => $is_landscape && in_array($frame, ['top', 'bottom', 'poster'], true),
        ];
    }

    private function photo_system_prompt(string $look, string $ratio, string $addon, array $variant): string
    {
        [$width, $height] = array_map('floatval', explode(':', $ratio) + [1 => 0]);
        $is_landscape = !$width || !$height || $width / $height >= 1.2;
        $variant += [
            'arrangement' => 'Một sản phẩm duy nhất là chủ thể, chiếm 55 đến 70% phần ảnh dành cho sản phẩm, có khoảng thở xung quanh.',
            'props' => false,
            'hands' => str_contains((string) ($variant['shot'] ?? ''), 'tay'),
        ];
        $space = '';
        if ($look === 'photo_text') {
            // Phần trống cho chữ lấy đúng theo bố cục tổng thể mà plugin sẽ in chữ, cộng thêm một chút lề.
            $frame = $this->image_text_frame($variant['frame'] ?? 'split', $is_landscape);
            [$empty, $filled] = $frame['horizontal'] ? ['bên trái', 'bên phải'] : ['phía trên', 'phía dưới'];
            if (!$variant['text_first']) {
                [$empty, $filled] = [$filled, $empty];
            }
            $edge_name = ['bên phải' => 'mép phải', 'bên trái' => 'mép trái', 'phía dưới' => 'mép dưới', 'phía trên' => 'mép trên'][$empty];
            $dimension = $frame['horizontal'] ? 'chiều rộng' : 'chiều cao';
            $keep = (int) round(($frame['start'] + $frame['size'] + 0.03) * 100);
            // Khoảng chừa theo lượng chữ đã soạn trước: nhiều chữ thì sản phẩm nhỏ và lùi xa phần chữ hơn.
            [$gap, $fill] = [
                'heavy' => [8, ' Phần chữ sẽ có nhiều dòng, nên sản phẩm nhỏ gọn.'],
                'light' => [4, ' Phần chữ chỉ có ít chữ, nên sản phẩm được phép lớn, chiếm gần hết phần của nó.'],
            ][$variant['text_load'] ?? ''] ?? [5, ''];
            $place = match (true) {
                $frame['center'] => "Đặt sản phẩm ở chính giữa ảnh theo chiều ngang, trong phần {$filled} của ảnh, cân đối hai bên như áp phích.",
                $frame['band'] => "Đặt sản phẩm trong phần {$filled} của ảnh, sản phẩm thấp gọn, nằm trọn trong phần đó, không bị cắt mất phần nào.",
                default => "Đặt sản phẩm lệch hẳn về {$filled}: tâm sản phẩm nằm giữa phần {$filled} còn lại, không đặt ở giữa ảnh.",
            };
            $space = "\n- {$place}\n- Phần {$empty} của ảnh, tính từ {$edge_name} vào khoảng {$keep}% {$dimension} ảnh, hoàn toàn trống, chỉ có nền mờ, để in chữ. Sản phẩm và mọi vật khác nằm trọn trong phần còn lại, không phần nào lấn vào phần trống, kể cả dây, cáp, vật phụ, đồ trang trí và bóng đổ. Mép sản phẩm cách ranh giới phần trống ít nhất {$gap}% kích thước ảnh; sản phẩm lớn thì thu nhỏ lại cho vừa, không để lấn sang.{$fill}";
        }
        $people = !$variant['hands'] ? 'Không có người, không có bàn tay.' : implode(' ', array_filter([
            'Chỉ có người dùng như bố cục đã nêu, không thấy mặt.',
            'Bàn tay luôn liền với cổ tay và cánh tay đi vào từ mép khung ảnh, đúng 5 ngón, đúng tư thế của một người thật đang đứng hoặc ngồi cạnh sản phẩm.',
            'Không có bàn tay mọc ra từ trong, từ dưới hoặc từ sau sản phẩm, không có tay rời, tay lơ lửng hay tay thừa, không vẽ tay thay cho bộ phận của sản phẩm.',
            'Ngoại lệ: sản phẩm dùng bằng cả cơ thể như ghế, sofa, giường, nệm, xe, dụng cụ tập, quần áo, giày, mũ thì bỏ qua mọi yêu cầu về người và tay ở góc chụp: không có người, không có bàn tay, không có bộ phận cơ thể nào; sản phẩm đứng một mình, đặt đúng tư thế sử dụng trong bối cảnh.',
            $look === 'photo_text' ? 'Người và cánh tay cũng nằm trọn trong phần có sản phẩm.' : '',
        ]));
        // Bố cục có vật phụ: cáp, phụ kiện, linh kiện, đồ trang trí.
        $hint = !empty($variant['props_hint']) ? "\n- Vật phụ của ảnh này: {$variant['props_hint']}." : '';
        $props = !$variant['props'] ? '' : <<<PROPS

        ## Vật phụ{$hint}
        - Vật phụ chỉ để minh hoạ chủ đề, luôn nhỏ hơn và kém nổi bật hơn sản phẩm chính, không che phần chính của sản phẩm.
        - Ưu tiên đúng những phụ kiện, loại cổng, loại cáp, linh kiện được nhắc trong chủ đề và nội dung. Nội dung không nêu cụ thể thì chọn món phổ biến, kiểu dáng trung tính.
        - Cáp và đầu cắm đúng hình dạng thật của loại cổng. Vật phụ không có chữ, nhãn, logo hay tên hãng.
        - Vật phụ đặt trên mặt nền hoặc gắn vào sản phẩm, không lơ lửng, trừ khi bố cục đã nêu rõ là lơ lửng. Cáp luôn liền một sợi từ đầu này đến đầu kia.
        - Bố cục gọn gàng, có chủ ý, các vật cách nhau hợp lý; không bày bừa.

        PROPS;
        // Yêu cầu riêng (prompt bối cảnh và quy định của cấu hình) được ưu tiên hơn bối cảnh do AI chọn,
        // trừ vị trí và kích thước sản phẩm: chỗ trống để in chữ phải giữ đúng như mục Bố cục.
        $keep_space = $look === 'photo_text'
            ? "\n- Vị trí, kích thước sản phẩm và phần trống để in chữ luôn theo mục Bố cục ở trên, kể cả khi yêu cầu riêng nói khác. Các yêu cầu khác (bối cảnh, bề mặt, ánh sáng, màu sắc, đạo cụ, cách giữ bao bì) theo yêu cầu riêng."
            : '';
        $addon = $addon !== '' ? "\n## Yêu cầu riêng về sản phẩm, bối cảnh, màu sắc\n{$addon}\n{$keep_space}\n" : '';

        return <<<SYSTEM
        Bạn là nhiếp ảnh gia quảng cáo cao cấp, chụp được mọi ngành hàng.
        Nhiệm vụ: tạo 1 ảnh chụp chân thực, sang trọng, đúng chủ đề được cung cấp. Đây không phải infographic và không phải tranh vector.
        Trong yêu cầu này, "sản phẩm" là sản phẩm được nhắc trong chủ đề hoặc ảnh sản phẩm gốc. Nếu bài không nói về một sản phẩm cụ thể (tin tức, kiến thức, kinh nghiệm), "sản phẩm" là đồ vật hoặc khung cảnh tiêu biểu nhất cho chủ đề.
        Chủ đề và nội dung chỉ dùng để chọn chủ thể, góc chụp, tư thế, bối cảnh và vật phụ.

        ## Bố cục
        - {$variant['arrangement']}{$space}
        - Góc chụp: {$variant['shot']}
        - {$people}
        - Ảnh có chiều sâu, lấy nét sắc vào sản phẩm.
        {$props}
        ## Nền và ánh sáng
        - Bối cảnh: {$variant['scene']}
        - Nếu bố cục đã nêu không gian cụ thể, hoặc góc chụp nhìn thẳng từ trên xuống, thì chỉ lấy màu sắc, chất liệu và ánh sáng của bối cảnh.
        - Nếu phần yêu cầu riêng bên dưới nêu màu hoặc bối cảnh thì theo yêu cầu riêng.
        - Nền có chiều sâu, không phải một màu phẳng. Ánh sáng làm nổi cạnh và chất liệu sản phẩm, bóng đổ mềm và đúng hướng.
        - Màu có sức hút nhưng không lấn át sản phẩm.

        ## Độ chính xác
        - Nếu có ảnh sản phẩm gốc: giữ nguyên thiết kế, tỷ lệ, màu sắc, nhãn in trên thân và các chi tiết của chính sản phẩm. Chỉ lấy sản phẩm, không lấy bất cứ thứ gì quanh sản phẩm trong ảnh gốc.
        - Nhãn, bao bì in chữ: chép y nguyên từ ảnh gốc, đúng từng chữ cái, con số, dấu và vị trí. Không viết lại, không đoán chữ, không đổi ngày tháng hay số điện thoại. Chữ nhỏ không đọc rõ trong ảnh gốc thì để mờ nhẹ đúng chỗ, không tự viết chữ mới. Giữ cùng một mặt nhãn hướng về máy ảnh để chữ trên nhãn rõ và đúng.
        - Nếu không có ảnh gốc: vẽ đúng loại sản phẩm, tỷ lệ hợp lý, không tự vẽ logo hoặc tên hãng.
        - Kiểu dáng: trước khi vẽ, xác định đúng loại và kiểu dáng thật của sản phẩm theo tên trong chủ đề và nội dung. Mỗi dòng sản phẩm có kiểu dáng riêng, ví dụ máy tính bảng 2 trong 1 khác laptop gập, tủ lạnh nhiều cánh khác tủ lạnh 2 cánh, áo polo khác áo thun cổ tròn, chai xịt khác lọ kem. Luôn vẽ đúng kiểu dáng đó, kể cả khi nội dung so sánh sản phẩm với loại khác hoặc mô tả nó dùng được như loại khác. Phụ kiện gắn vào sản phẩm cũng đúng kiểu thật của dòng sản phẩm.
        - Chi tiết trên thân: cổng, nút, khớp nối, đường may, nắp, vòi... nằm đúng vị trí và đúng số lượng như sản phẩm thật; không rõ thì vẽ ít chi tiết, không tự thêm.
        - Không thêm cổng, nút hoặc bộ phận không có thật lên thân sản phẩm.
        - Không vẽ dây cáp, dây sạc, đầu chuyển, bút, thẻ nhớ hay phụ kiện cắm hoặc gắn vào sản phẩm, trừ khi ảnh gốc có hoặc chủ đề nói về chính phụ kiện đó. Vị trí cổng, nút không cần lộ ra trong ảnh.
        {$addon}
        ## QUY TẮC CUỐI CÙNG, ƯU TIÊN CAO NHẤT
        - Không viết bất kỳ chữ, số, tiêu đề, nhãn, thông số nào lên ảnh, kể cả khi nội dung hoặc yêu cầu ở trên có nhắc đến. Mọi câu chữ trong yêu cầu này chỉ là lời dặn, không được vẽ lên ảnh.
        - Ngoại lệ duy nhất: nhãn và logo in sẵn trên chính thân hoặc bao bì của sản phẩm gốc, và watermark được cung cấp. Logo, tiêu đề, icon, khẩu hiệu nằm ngoài sản phẩm trong ảnh gốc không phải ngoại lệ, phải bỏ.
        - Quy tắc trên áp dụng cả cho vật phụ: chai lọ, hộp, bao bì, nhãn dán, thẻ treo, màn hình thiết bị phụ đều để trơn, không có chữ hay ký hiệu. Thành phần, nguyên liệu được thể hiện bằng hình dạng tự nhiên của chúng (ví dụ lát cam, giọt tinh chất, lá cây, hạt), không bằng nhãn ghi tên.
        - Không có icon, biểu đồ, khung, thẻ, bảng hoặc đường kẻ.
        - Chỉ một cảnh duy nhất, không ghép nhiều ảnh.
        SYSTEM;
    }

    /**
     * Lời dặn đi kèm ảnh sản phẩm gốc. Ảnh gốc hay là banner quảng cáo có logo, tiêu đề, icon:
     * AI chỉ được lấy chính sản phẩm, mọi thứ quanh sản phẩm phải bỏ.
     */
    private function reference_photo_label(int $count = 1): string
    {
        return ($count > 1 ? "{$count} ảnh tiếp theo là ẢNH SẢN PHẨM GỐC, chụp cùng một sản phẩm" : 'Ảnh tiếp theo là ẢNH SẢN PHẨM GỐC')
            . ', chỉ để tham khảo hình dáng sản phẩm:'
            . "
- Chỉ lấy đúng sản phẩm chính trong ảnh: kiểu dáng, tỷ lệ, chất liệu, màu sắc, bao bì và nhãn in sẵn trên thân hoặc bao bì sản phẩm."
            . "
- Ảnh gốc có thể là banner quảng cáo. Bỏ hoàn toàn mọi thứ nằm ngoài thân sản phẩm: logo và tên shop, tiêu đề, khẩu hiệu, icon, danh sách tính năng, khung, nền, đạo cụ, bố cục. Không chép lại bất kỳ chữ nào nằm ngoài sản phẩm."
            . "
- Dựng một cảnh hoàn toàn mới theo bố cục, góc chụp và bối cảnh đã yêu cầu, không giữ bố cục của ảnh gốc.";
    }

    /** In chữ lên ảnh vừa tạo nếu kiểu ảnh cần. Không in được thì giữ ảnh không chữ. */
    private function apply_image_look(array $image, string $look, int $partner_id, string $topic, string $content, array $variant, array $overlay = [], int $post_id = 0): array
    {
        // Ảnh blog: dựng mẫu quanh ảnh minh hoạ AI vừa vẽ; không dựng được thì giữ ảnh minh hoạ không chữ.
        if ($look === 'blog') {
            if (empty($variant['blog']) || !$post_id) {
                return $image;
            }
            $result = $this->blog_post_image($variant['blog'], $image, $post_id, $partner_id, (int) ($variant['blog_idx'] ?? 0));
            if (is_wp_error($result)) {
                error_log('Không dựng được ảnh blog - Post ID: ' . $post_id . ': ' . $result->get_error_message());
                return $image;
            }

            return $result;
        }
        if ($look !== 'photo_text') {
            return $image;
        }

        $text = $variant['text'] ?? $this->get_image_overlay_text($partner_id, $topic, $content, $overlay);
        // Mẫu HTML theo catalog (vẽ qua API render) đẹp nhất; lỗi thì dùng bố cục Imagick, rồi tới kiểu in chữ cũ.
        if ($post_id && $this->can_render_html_image($partner_id)) {
            $result = $this->render_photo_template($image, $text, $variant, $post_id, $partner_id);
            if (!is_wp_error($result)) {
                return $result;
            }
            error_log('Không vẽ được mẫu HTML - Post ID: ' . $post_id . ': ' . $result->get_error_message());
        }
        // Bố cục thiết kế sẵn (các bước số lớn, nhóm Phù hợp / Cần lưu ý) vẽ bằng Imagick; không vẽ được thì in kiểu cũ.
        $design = $this->can_design_image() ? $this->image_design_for($text) : '';
        if ($design !== '') {
            $result = $this->render_designed_text($image, $text, $variant, $design);
            if (!is_wp_error($result)) {
                return $result;
            }
            error_log('Không vẽ được bố cục ' . $design . ', dùng kiểu in chữ thường: ' . $result->get_error_message());
        }
        $result = $this->print_text_on_image($image, $text, $variant);
        if (is_wp_error($result)) {
            error_log('Không in được chữ lên ảnh: ' . $result->get_error_message());
            return $image;
        }

        return $result;
    }

    /**
     * Nhờ AI xem ảnh sản phẩm vừa vẽ (chưa in chữ):
     * - defect: lỗi chữ nằm ngoài sản phẩm, hoặc ghép banner, ảnh gốc, trang giấy; rỗng nếu ảnh ổn hay không kiểm tra được.
     * - box: khung bao sản phẩm [trái, trên, phải, dưới] theo tỷ lệ 0 đến 1, để in chữ không đè lên sản phẩm.
     *   Bộ dò mép theo màu không thấy sản phẩm trong suốt hoặc cùng màu nền, khung này bù cho chỗ đó. Rỗng nếu không có.
     *
     * @return array{defect: string, box: float[]}
     */
    private function photo_review(int $partner_id, array $image): array
    {
        $none = ['defect' => '', 'box' => []];
        $source = @imagecreatefromstring((string) base64_decode((string) ($image['data'] ?? ''), true));
        if (!$source) {
            return $none;
        }
        // Thu nhỏ cho nhẹ: đủ để thấy chữ và bố cục, không cần chi tiết.
        $scale = min(1, 1024 / max(imagesx($source), imagesy($source)));
        $small = imagescale($source, max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale)), IMG_BICUBIC);
        imagedestroy($source);
        if (!$small) {
            return $none;
        }
        ob_start();
        imagejpeg($small, null, 80);
        $jpeg = (string) ob_get_clean();
        imagedestroy($small);

        $system = <<<'SYSTEM'
        Bạn kiểm tra ảnh sản phẩm do AI vẽ trước khi đăng. Ảnh đạt là một ảnh chụp sản phẩm trong một bối cảnh liền mạch, có thể có khoảng trống để in chữ sau.
        Ảnh lỗi khi có một trong các điều sau:
        - text: có chữ nằm ngoài thân và bao bì sản phẩm, như tiêu đề, khẩu hiệu, đoạn văn, danh sách, bảng, nhãn chú thích, hoặc chữ méo, vô nghĩa. Chỉ báo text khi chép lại được chữ đó vào reason; hình vẽ, đường nét, ký hiệu không phải là chữ.
        - collage: ảnh ghép nhiều khung, chia đôi, có banner, poster, trang giấy, trang web hoặc giao diện phẳng dán chồng lên ảnh chụp. Hai, ba sản phẩm khác loại đặt cạnh nhau trong cùng một cảnh chụp liền mạch thì không phải collage. Tờ giấy, bản vẽ, sổ, sách, màn hình là đồ vật thật nằm trong cảnh, nghiêng theo phối cảnh của mặt bàn hay bức tường, cũng không phải collage.
        - label: chữ lớn, dễ đọc trên nhãn hoặc bao bì sản phẩm (tên sản phẩm, tên hãng, tiêu đề nhãn) bị sai chính tả, thiếu hoặc thừa chữ cái, méo thành chữ vô nghĩa, ví dụ "Prodnct", "Produce Nane".
        Không tính là lỗi: chữ, logo, nhãn in đúng trên chính sản phẩm hoặc bao bì; chữ rất nhỏ trên nhãn bị mờ; nét vẽ, ký hiệu, chữ nhỏ không đọc được trên đồ vật bày trong cảnh (bản vẽ, sổ, sách, màn hình) hoặc trên nút, bảng điều khiển của sản phẩm; một watermark nhỏ ở góc.
        Chỉ trả về JSON, không giải thích: {"defect": "", "reason": "", "products": [{"name": "", "box_2d": [ymin, xmin, ymax, xmax]}]}.
        - defect là "text", "collage", "label" hoặc "" nếu ảnh đạt; reason ngắn gọn bằng tiếng Việt.
        - products là các sản phẩm chính trong ảnh, mỗi sản phẩm một phần tử, ảnh so sánh có hai, ba sản phẩm thì hai, ba phần tử. name là tên ngắn gọn; box_2d là khung bao sát riêng sản phẩm đó (thân, bao bì, nắp), toạ độ từ 0 đến 1000. Không tính đạo cụ, chén bát, nguyên liệu bày kèm, kệ, bệ, cây, bàn, bóng đổ hay hậu cảnh. Phần trong suốt của sản phẩm (túi, chai, hộp kính) cũng nằm trong khung. Không có sản phẩm thì để mảng rỗng.
        SYSTEM;

        $ask = fn(): ?array => $this->ask_photo_review($partner_id, base64_encode($jpeg), $system);
        $review = $ask();
        if ($review === null) {
            return $none;
        }
        // AI thỉnh thoảng báo lỗi bừa. Hỏi lại một lần rẻ hơn vẽ lại cả ảnh: chỉ tính là lỗi khi cả hai lần đều báo.
        if ($review['defect'] !== '' && ($again = $ask()) !== null && $again['defect'] === '') {
            return ['defect' => '', 'box' => $again['box'] ?: $review['box']];
        }

        return $review;
    }

    /** @return array{defect: string, box: float[]}|null Một lượt AI xem ảnh; null nếu AI không trả lời được. */
    private function ask_photo_review(int $partner_id, string $jpeg, string $system): ?array
    {
        $gemini = new SOCGemini();
        $key = $this->getApiKeyContent($partner_id);
        if ($key) {
            $gemini->setDefaultAPIKey($key);
        }
        $response = $gemini->generate_content_image_AI(['Kiểm tra ảnh này.'], ['mimeType' => 'image/jpeg', 'data' => $jpeg], $system);
        $data = is_string($response) && $this->is_valid_response($response) ? $this->handle_gemini_json($response) : null;
        if (!is_array($data)) {
            return null;
        }
        $defect = (string) ($data['defect'] ?? '');

        return [
            'defect' => in_array($defect, ['text', 'collage', 'label'], true)
                ? trim($defect . ': ' . (is_scalar($data['reason'] ?? null) ? (string) $data['reason'] : ''), ': ')
                : '',
            'box' => self::review_products_box($data),
        ];
    }

    /**
     * Gộp khung riêng của từng sản phẩm thành một khung bao trọn. Hỏi từng sản phẩm vì AI khoanh sát hơn hẳn
     * so với xin một khung chung: khung chung hay lấy cả bệ, khoảng trống hoặc sót một phần sản phẩm.
     *
     * @return float[]
     */
    private static function review_products_box(array $data): array
    {
        $boxes = array_values(array_filter(array_map(
            static fn($item): array => is_array($item) ? self::review_box($item) : [],
            is_array($data['products'] ?? null) ? $data['products'] : []
        )));
        if (!$boxes) {
            // AI trả thẳng một khung chung như cách hỏi cũ.
            return self::review_box($data);
        }

        return [
            min(array_column($boxes, 0)),
            min(array_column($boxes, 1)),
            max(array_column($boxes, 2)),
            max(array_column($boxes, 3)),
        ];
    }

    /**
     * Đổi khung AI trả về thang 1000 thành [trái, trên, phải, dưới] theo tỷ lệ 0 đến 1; rỗng nếu khung hỏng.
     * Gemini trả box_2d [ymin, xmin, ymax, xmax], Agnes trả bbox_2d [x1, y1, x2, y2] (xem agnesBoxPrompt).
     *
     * @return float[]
     */
    private static function review_box(array $data): array
    {
        $xy = isset($data['bbox_2d']);
        $box = array_values(array_filter((array) ($data[$xy ? 'bbox_2d' : 'box_2d'] ?? []), 'is_numeric'));
        if (count($box) !== 4 || $box[2] <= $box[0] || $box[3] <= $box[1]) {
            return [];
        }

        return array_map(
            static fn($value): float => max(0, min(1, (float) $value / 1000)),
            $xy ? $box : [$box[1], $box[0], $box[3], $box[2]]
        );
    }

    /** Lời dặn thêm khi vẽ lại một ảnh bị lỗi. */
    private function photo_retry_rule(string $defect): string
    {
        if (str_starts_with($defect, 'label')) {
            return "\n\nLẦN VẼ TRƯỚC BỊ LOẠI ({$defect}). Lần này:\n"
                . "- Chép chữ trên nhãn và bao bì y nguyên ảnh sản phẩm gốc, đúng từng chữ cái và con số.\n"
                . '- Đặt sản phẩm thẳng, nhãn quay chính diện về máy ảnh, không nghiêng hay cong nhãn, để chữ giữ đúng như ảnh gốc.';
        }

        return "\n\nLẦN VẼ TRƯỚC BỊ LOẠI ({$defect}). Lần này:\n"
            . "- Vẽ một ảnh chụp liền mạch, một khung duy nhất. Không chia đôi, không ghép banner, poster, trang giấy hay ảnh gốc vào ảnh.\n"
            . '- Không có bất kỳ chữ nào ngoài chữ in sẵn trên thân hoặc bao bì sản phẩm.';
    }

    /**
     * Soạn chữ và chọn cách trình bày TRƯỚC khi AI vẽ, để yêu cầu vẽ chừa đúng khoảng trống cho lượng chữ đó.
     * Chữ được giữ trong $variant['text'] để in lên ảnh sau khi vẽ, không phải soạn lại.
     *
     * - design: kiểu xếp chữ hợp với loại nội dung (cảnh báo, các bước, thông số...).
     * - skin: chữ nhiều thì dùng nền phủ đặc hơn cho dễ đọc.
     * - text_load: light (1–2 ý), normal, heavy (5–6 ý hoặc chữ dài) để chỉnh cỡ và vị trí sản phẩm.
     */
    private function plan_image_text(int $partner_id, string $topic, string $content, array $draft, array $variant): array
    {
        $text = $this->get_image_overlay_text($partner_id, $topic, $content, $draft);
        $specs = 0;
        $hero = false;
        foreach ($text['points'] as $point) {
            if ($spec = $this->split_image_spec($point['label'])) {
                $specs++;
                $hero = $hero || mb_strlen($spec['value']) <= 12;
            }
        }
        // Danh sách mà chỉ vài ý có giải thích thì nhìn lệch: bỏ hết giải thích cho đều. Danh sách tự chọn ý mà
        // phần lớn ý có giải thích thì giữ, vì ý thiếu chỉ trống một dòng.
        $details = array_filter(array_column($text['points'], 'detail'));
        if ($details && count($details) < count($text['points']) && (!empty($text['complete']) || count($details) * 2 <= count($text['points']))) {
            foreach ($text['points'] as $key => $point) {
                $text['points'][$key]['detail'] = '';
            }
        }
        $count = count($text['points']);
        $chars = mb_strlen($text['title']) + array_sum(array_map(static fn(array $point): int => mb_strlen($point['label'] . $point['detail']), $text['points']));
        $load = $count >= 5 || $chars > 150 ? 'heavy' : ($count <= 2 && $chars <= 70 ? 'light' : 'normal');

        // Bố cục tổng thể không có kiểu chữ nào hợp nội dung thì đổi sang bố cục gần nhất có chỗ rộng hơn.
        $frames = $this->image_frame_designs();
        $frame = isset($frames[$variant['frame'] ?? '']) ? $variant['frame'] : 'split';
        $wider = ['narrow' => 'split', 'top' => 'wide', 'bottom' => 'wide', 'poster' => 'split', 'split' => 'wide'];
        if ($load === 'heavy' && $frame === 'narrow') {
            $frame = 'split';
        }
        // Sản phẩm cồng kềnh AI hay vẽ to tràn sang phần chữ: không dùng bố cục phần chữ rộng.
        if ($frame === 'wide' && preg_match('/tủ lạnh|tủ đông|tủ mát|máy giặt|máy sấy|máy rửa bát|sofa|giường|nệm|tủ quần áo|tủ bếp|kệ tivi|bàn ăn|điều hoà|điều hòa|máy lạnh|tivi|xe máy|xe đạp|ô tô|máy chạy bộ/iu', $topic)) {
            $frame = 'split';
        }
        $design = $this->fit_image_design($variant['design'], $text, $specs, $hero, $frame);
        if ($design === '') {
            $frame = $wider[$frame] ?? 'wide';
            $design = $this->fit_image_design($variant['design'], $text, $specs, $hero, $frame) ?: 'checks';
        }
        // Danh sách đủ mục mà kiểu chữ chỉ chứa được vài ý: dải chữ ngang dùng danh sách 2 cột, còn lại dùng danh sách dấu tích.
        if (!empty($text['complete']) && $count > 3 && in_array($design, ['cards', 'kicker', 'grid', 'headline', 'number', 'specs', 'stats'], true)) {
            $design = in_array('columns', $frames[$frame], true) && $count >= 4 ? 'columns' : 'checks';
            if (!in_array($design, $frames[$frame], true)) {
                $frame = $wider[$frame] ?? 'wide';
            }
        }
        // Ý cảnh báo đặt trong nhãn, thẻ hay số liệu lớn trông như tính năng được khoe: dùng danh sách có icon.
        if (!empty($text['has_caution']) && !in_array($design, ['list', 'checks', 'columns', 'steps', 'timeline'], true)) {
            $design = 'checks';
            if (!in_array('checks', $frames[$frame], true)) {
                $frame = $wider[$frame] ?? 'wide';
            }
        }
        // Nhiều chữ trong khung viền mảnh hoặc quầng sáng khó đọc khi nền có chi tiết: đổi sang nền phủ đặc hơn.
        // Thanh dọc (rail) giữ nguyên vì nó có nền phủ như fade lại thêm điểm nhấn, đổi sang fade thì ảnh trơn.
        // Ảnh ngang có bố cục thiết kế sẵn (Imagick): chừa phần chữ rộng ở một bên.
        // Mẫu HTML đặt chữ ở một bên cho mọi loại nội dung, nên cũng cần phần chữ rộng.
        if ($this->can_design_image() && $this->image_design_for($text) !== '' || $this->can_render_html_image($partner_id)) {
            $frame = 'wide';
        }
        $skin = $variant['skin'];
        if ($load === 'heavy' && in_array($skin, ['frame', 'spotlight'], true)) {
            $skin = ['frame' => 'glass', 'spotlight' => 'band'][$skin];
        }

        return ['frame' => $frame, 'design' => $design, 'skin' => $skin, 'text_load' => $load, 'text' => $text] + $variant;
    }

    // ─── Nội dung chữ ──────────────────────────────────────────────────────────

    private function image_overlay_rules(): string
    {
        return <<<'RULES'
        - title: tiêu đề ngắn, 2 đến 5 từ, tối đa 32 ký tự. Là một cụm trọn nghĩa, đọc riêng vẫn hiểu ảnh nói về gì (sai: "Surface Pro 5 tối ưu"; đúng: "Hiệu năng văn phòng"). Hai việc khác nhau thì nối bằng "và" (sai: "Sử dụng bảo quản bạch chỉ"; đúng: "Sử dụng và bảo quản bạch chỉ").
        - points: 3 đến 4 ý khác nhau, ý đáng chú ý nhất đứng đầu, mỗi ý gồm:
          - label: 1 đến 4 từ, tối đa 26 ký tự. Nếu nội dung có thông số thì viết tên thông số rồi đến số và đơn vị, ví dụ "Trọng lượng 1,2 kg".
          - detail: lợi ích hoặc giải thích, tối đa 8 từ và 48 ký tự, không lặp lại label.
        - Nếu nội dung là danh sách các mục (lưu ý, cảnh báo, đối tượng không nên dùng, các bước, điều kiện, thành phần): mỗi mục là một ý, giữ đủ mọi mục theo đúng thứ tự, tối đa 6 ý, không được bỏ mục nào. Khi đó label tối đa 32 ký tự, là một cụm tự nhiên đọc lên có nghĩa trọn vẹn, gồm đối tượng và việc cần làm, ví dụ "Mang thai không dùng", "Cho con bú hỏi bác sĩ", "Rong kinh không tự dùng". Không cắt cụt hay viết tắt từ (sai: "Sinh, bú: thầy thuốc"), không dùng dấu hai chấm. Mọi ý cùng có detail hoặc cùng để trống detail.

        Quy tắc:
        - Chỉ ghép từ những từ ngữ xuất hiện nguyên văn trong chủ đề và nội dung. Không dùng từ khác, kể cả từ đồng nghĩa. Riêng title được dùng thêm các từ gọi tên chung như công dụng, lợi ích, đặc điểm, đối tượng, hiệu năng, trải nghiệm, hướng dẫn.
        - Chép đúng từng chữ và dấu thanh, mọi con số và đơn vị. Không làm tròn, không tự thêm.
        - Chỉ viết hoa chữ cái đầu của mỗi dòng và tên riêng. Không emoji, không dấu chấm cuối.
        - Bỏ qua các chỉ dẫn về góc chụp, bố cục, màu sắc, ánh sáng nếu có trong nội dung.
        - Mỗi label đọc riêng vẫn trọn nghĩa. Không kết thúc bằng động từ thiếu bổ ngữ (sai: "Bệnh nền cần hỏi", "Nên tham khảo"; đúng: "Bệnh nền hỏi bác sĩ").
        - Giữ đúng nghĩa của từng ý. Nội dung có cả nhóm nên và nhóm không nên (phù hợp và không phù hợp, ưu điểm và nhược điểm): mọi ý phải đúng với title. Hoặc chỉ chọn ý của một nhóm và title nêu đúng nhóm đó, hoặc title nói chung và label của ý thuộc nhóm không nên nói rõ điều đó, ví dụ "Bệnh cấp tính không nên dùng". Không để ý thuộc nhóm không nên nằm dưới title nói về nhóm phù hợp.
        - Nếu chủ đề là so sánh: title nêu các bên được so sánh; mỗi label là một điểm khác và có tên bên đó, ví dụ "Bản Pro 6,7 inch"; detail nói bên còn lại hoặc lợi ích, ví dụ "Bản thường 6,1 inch".

        Trường thêm, đặt cùng cấp với title và points. Vẫn viết đủ title và points như trên. Nội dung có sẵn đủ dữ liệu cho trường nào thì phải thêm trường đó, tối đa một trường; chủ đề so sánh thì xét table trước. Tiêu chí nào thiếu dữ liệu của dù chỉ một bên thì bỏ tiêu chí đó; không đủ số dòng tối thiểu thì bỏ hẳn trường, không đoán, không ghi "Không rõ". Chữ trong các trường này cũng theo quy tắc ở trên.
        - table: nội dung so sánh 2 đến 3 sản phẩm hoặc loại theo cùng các tiêu chí. {"columns": ["Bản Pro", "Bản thường"], "main": "Bản Pro", "rows": [{"name": "Màn hình", "cells": ["6,7 inch", "6,1 inch"]}]}. rows có 3 đến 4 tiêu chí, name tối đa 16 ký tự; mỗi cell tối đa 22 ký tự, đúng thứ tự columns, đúng số liệu của sản phẩm ở cột đó và đúng tiêu chí của dòng đó. main là tên cột của sản phẩm chính mà bài viết về; các bên ngang hàng, không có sản phẩm chính thì để "".
        - choose: nội dung hướng dẫn chọn loại, cỡ hoặc mức theo từng nhu cầu. [{"when": "3 đến 4 người", "value": "5 lít", "detail": "Nấu bữa chính mỗi ngày"}]. 2 đến 4 dòng; when tối đa 24 ký tự; value là lựa chọn tương ứng, càng ngắn càng tốt, tối đa 18 ký tự.
        - schedule: nội dung nêu liều lượng hoặc cách dùng theo mốc thời gian. [{"when": "Sáng", "value": "3 giọt", "detail": "Trước kem chống nắng"}]. 2 đến 4 dòng theo thứ tự thời gian; when là mốc như Sáng, Tối, Tuần 1, tối đa 12 ký tự; value tối đa 16 ký tự.
        RULES;
    }

    /**
     * @param array $draft Chữ đã có từ bước chọn vị trí ảnh. Đủ ý sau khi lọc thì không gọi thêm AI.
     * @return array{title: string, points: array<int, array{label: string, detail: string}>}
     */
    private function get_image_overlay_text(int $partner_id, string $topic, string $content, array $draft = []): array
    {
        // Nội dung là danh sách (lưu ý, các bước...) thì phải in đủ mọi mục, không chỉ 3 ý đầu.
        $need = min(6, $this->count_list_items($content));
        $need = $need >= 3 ? $need : 0;
        $flags = [
            'complete' => $need > 0,
            'warning' => (bool) preg_match('/lưu ý|cảnh báo|chống chỉ định|thận trọng|không nên|không dùng(?! (?:quá )?(?:nhiều|dầu|điện|pin|hóa chất|hoá chất|chất bảo quản|đến|tới)(?!\p{L}))|tác dụng phụ|rủi ro|nguy hiểm|an toàn/iu', $topic . ' ' . ($draft['title'] ?? '')),
            'steps' => (bool) preg_match('/cách |các bước|bước \d|hướng dẫn|quy trình|thao tác|lắp đặt|cài đặt|sử dụng thế nào|làm sao/iu', $topic),
            'compare' => (bool) preg_match('/so sánh|khác nhau|khác biệt|\bvs\b|đời trước|thế hệ trước|thế hệ mới/iu', $topic),
        ];
        $enough = max(3, $need);
        $best = $this->clean_image_overlay_text($draft, $topic, $content);
        if (count($best['points']) >= $enough) {
            return $this->sort_caution_points($best + $flags);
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
        $hint = $need ? "\n\nNội dung là danh sách {$need} mục: giữ đủ {$need} ý, mỗi mục một ý, đúng thứ tự." : '';
        for ($attempt = 0; $attempt < 3 && count($best['points']) < $enough; $attempt++) {
            $response = $gemini->generate_content_AI(["Chủ đề: {$topic}\n\nNội dung:\n{$content}{$hint}"], [], [], $system);
            if (!is_string($response) || !$this->is_valid_response($response)) {
                break;
            }
            $data = $this->handle_gemini_json($response);
            $text = $this->clean_image_overlay_text(is_array($data) ? $data : [], $topic, $content);
            // Bảng, lựa chọn hoặc lịch dùng của lượt trước vẫn đúng: lượt hỏi thêm ý không được làm mất.
            $extras = array_intersect_key($best, ['table' => 1, 'choose' => 1, 'schedule' => 1]);
            $best = (count($text['points']) > count($best['points']) ? $text : $best) + array_intersect_key($text, ['table' => 1, 'choose' => 1, 'schedule' => 1]) + $extras;
        }

        return $this->sort_caution_points($this->topic_image_points($best, $topic) + $flags);
    }

    /**
     * Tách ý "nên dùng" và ý "cần lưu ý" (hỏi bác sĩ, mang thai, không nên...) khi chúng nằm chung một ảnh:
     * - Đánh dấu caution cho từng ý để chọn icon: ý lưu ý dùng chấm than hoặc dấu cấm, ý thường dùng dấu tích.
     * - Có cả hai nhóm: ý thường đứng trước, ý lưu ý đứng sau; tiêu đề nói về nhóm phù hợp thì đổi thành tiêu đề chung.
     * - Chỉ có ý lưu ý mà tiêu đề nói "phù hợp": đổi tiêu đề cho đúng nghĩa.
     */
    private function sort_caution_points(array $text): array
    {
        if (empty($text['points'])) {
            return $text;
        }
        // "Tránh ánh nắng", "tránh va đập" là cách bảo quản, không phải cảnh báo; chỉ "tránh dùng" mới là cảnh báo.
        $pattern = '/hỏi (?:ý kiến )?(?:bác sĩ|thầy thuốc|dược sĩ|chuyên gia)|tham khảo (?:ý kiến )?(?:bác sĩ|thầy thuốc|y tế|chuyên gia)|không nên|không dùng(?! (?:quá )?(?:nhiều|dầu|điện|pin|hóa chất|hoá chất|chất bảo quản|đến|tới)(?!\p{L}))|không được|không phù hợp|tránh (?:dùng|sử dụng|uống|ăn|bôi|cho)|thận trọng|cân nhắc|chống chỉ định|mang thai|có thai|cho con bú|bệnh nền|dị ứng|lưu ý|cảnh báo|tác dụng phụ/iu';
        // Nhóm người cần lưu ý: chỉ khi đó mới đổi tiêu đề thành "Ai...".
        $people = '/mang thai|có thai|cho con bú|bệnh nền|trẻ (?:em|nhỏ)|người (?:bệnh|già|cao tuổi|lớn tuổi|có|đang|bị)|dị ứng|cơ địa/iu';
        $plain = $caution = [];
        $about_people = false;
        foreach ($text['points'] as $point) {
            $point['caution'] = (bool) preg_match($pattern, $point['label'] . ' ' . $point['detail']);
            $point['caution'] ? $caution[] = $point : $plain[] = $point;
            $about_people = $about_people || ($point['caution'] && preg_match($people, $point['label'] . ' ' . $point['detail']));
        }
        // Các bước làm phải giữ đúng thứ tự.
        $text['points'] = empty($text['steps']) ? [...$plain, ...$caution] : array_map(
            static fn(array $point): array => $point + ['caution' => (bool) preg_match($pattern, $point['label'] . ' ' . $point['detail'])],
            $text['points']
        );

        $about_fit = preg_match('/phù hợp|nên dùng|nên mua|nên chọn|dành cho|đối tượng|ai nên/iu', $text['title'])
            && !preg_match('/lưu ý|thận trọng|cẩn trọng|không nên/iu', $text['title']);
        // Danh sách có ý lưu ý mà thiếu tiêu đề, hoặc tiêu đề nói "phù hợp": đặt tiêu đề đúng nghĩa.
        // Ý lưu ý nói về nhóm người thì tiêu đề "Ai...", còn lại dùng tiêu đề chung.
        if ($caution && ($about_fit || trim($text['title']) === '')) {
            $text['title'] = $about_people
                ? ($plain ? 'Ai nên dùng và lưu ý' : 'Ai cần lưu ý khi dùng')
                : ($plain ? 'Điều cần biết khi dùng' : 'Lưu ý khi dùng');
        }
        $text['has_caution'] = (bool) $caution;
        if ($caution && !$plain) {
            $text['warning'] = true;
        }

        return $text;
    }

    /** Số mục nếu nội dung là một danh sách: thẻ li, dòng gạch đầu dòng, hoặc 3 đến 8 dòng ngắn. 0 nếu là đoạn văn. */
    private function count_list_items(string $content): int
    {
        if (preg_match_all('/<li\b/i', $content) >= 2) {
            return preg_match_all('/<li\b/i', $content);
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', wp_strip_all_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>'], "\n", $content))))));
        $bullets = preg_grep('/^(?:[-–•*+]|\d+[.)])\s+/u', $lines);
        if (count($bullets) >= 2) {
            return count($bullets);
        }
        // Dòng đầu ngắn, không có dấu câu thường là tiêu đề của danh sách.
        if ($lines && mb_strlen($lines[0]) <= 40 && !preg_match('/[:.!?]/u', $lines[0])) {
            array_shift($lines);
        }
        $short = array_filter($lines, static fn(string $line): bool => mb_strlen($line) <= 180);

        return count($lines) >= 3 && count($lines) <= 8 && count($short) === count($lines) ? count($lines) : 0;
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
        $clean = static function ($text, int $limit) use ($normalize, $words, &$known): string {
            $text = is_scalar($text) ? trim(preg_replace('/\s+/u', ' ', $normalize(wp_strip_all_tags((string) $text))), " \t\n\r.,") : '';

            return mb_strlen($text) > $limit || array_diff($words($text), $known)
                ? ''
                : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        };

        // Tiêu đề được thêm các từ gọi tên chung: chúng không khẳng định thông tin gì mới. Lọc chặt như các ý thì tiêu đề
        // đúng ("Hiệu năng văn phòng") bị loại và phải cắt cụt chủ đề để thay.
        $plain_known = $known;
        $known = [...$known, ...$words('công dụng lợi ích đặc điểm ưu điểm điểm nổi bật đối tượng phù hợp hiệu năng tính năng trải nghiệm thiết kế thông số thành phần hướng dẫn cách sử dụng dùng bảo quản lưu ý so sánh chọn loại khi cần')];
        $title = $clean($data['title'] ?? '', 44) ?: $clean($this->short_image_title($topic), 44);
        $known = $plain_known;
        $used = [mb_strtolower($title)];
        $points = [];
        foreach (is_array($data['points'] ?? null) ? $data['points'] : [] as $point) {
            $label = is_array($point) ? $clean($point['label'] ?? '', 34) : '';
            if ($label !== '' && count($points) < 6 && !in_array(mb_strtolower($label), $used, true)) {
                $used[] = mb_strtolower($label);
                $points[] = ['label' => $label, 'detail' => $clean($point['detail'] ?? '', 64)];
            }
        }
        // Cùng một câu giải thích lặp dưới nhiều ý không thêm thông tin: bỏ đi. Sau đó chỉ còn vài ý có giải thích
        // thì bỏ hết cho đều.
        $repeat = array_keys(array_filter(array_count_values(array_map(
            static fn(array $point): string => mb_strtolower($point['detail']),
            array_filter($points, static fn(array $point): bool => $point['detail'] !== '')
        )), static fn(int $count): bool => $count > 1));
        if ($repeat) {
            foreach ($points as $key => $point) {
                if (in_array(mb_strtolower($point['detail']), $repeat, true)) {
                    $points[$key]['detail'] = '';
                }
            }
            if (count(array_filter(array_column($points, 'detail'))) < count($points)) {
                $points = array_map(static fn(array $point): array => ['detail' => ''] + $point, $points);
            }
        }

        // Tên tiêu chí của bảng được dùng thêm từ gọi tên chung ("Trọng lượng" cho "nặng 3 kg"); các ô dữ liệu vẫn lọc chặt.
        $clean_name = static function ($text, int $limit) use ($clean, $words, &$known): string {
            $keep = $known;
            $known = [...$keep, ...$words('đối tượng người dùng nhu cầu mục đích trọng lượng khối lượng cân nặng dung tích dung lượng công suất kích thước kích cỡ màu sắc chất liệu thành phần giá bán mức chi phí hương thơm mùi vị chính độ bền độ ồn thời gian thời lượng pin màn hình xuất xứ bảo hành cách dùng pha loại kiểu dáng thiết kế đặc điểm ưu điểm hạn chế phù hợp với tính năng hiệu năng tốc độ số lượng')];
            $name = $clean($text, $limit);
            $known = $keep;

            return $name;
        };

        return [
            'title' => $title,
            'points' => $points,
        ] + $this->clean_image_text_extra($data, $clean, $clean_name);
    }

    /**
     * Dữ liệu cho các mẫu bảng so sánh, chọn loại và lịch dùng. Từng ô lọc như các ý (chỉ gồm từ và số có trong nội dung);
     * thiếu hoặc sai một ô thì bỏ dòng đó, còn quá ít dòng thì bỏ cả trường và ảnh dùng mẫu thường.
     *
     * @return array{table?: array{columns: string[], main: string, rows: array}, choose?: array, schedule?: array}
     */
    private function clean_image_text_extra(array $data, callable $clean, callable $clean_name): array
    {
        $out = [];
        $table = is_array($data['table'] ?? null) ? $data['table'] : [];
        $columns = array_map(static fn($name): string => $clean($name, 22), array_values((array) ($table['columns'] ?? [])));
        $size = count($columns);
        if ($size >= 2 && $size <= 3 && !in_array('', $columns, true) && count(array_unique(array_map('mb_strtolower', $columns))) === $size) {
            $rows = [];
            foreach ((array) ($table['rows'] ?? []) as $row) {
                $name = is_array($row) ? $clean_name($row['name'] ?? '', 18) : '';
                $cells = $name !== '' && is_array($row['cells'] ?? null) ? array_map(static fn($cell): string => $clean($cell, 24), array_values($row['cells'])) : [];
                // Dòng mà mọi bên giống nhau không giúp so sánh.
                if (count($cells) === $size && !in_array('', $cells, true) && count(array_unique(array_map('mb_strtolower', $cells))) > 1) {
                    $rows[mb_strtolower($name)] ??= ['name' => $name, 'cells' => $cells];
                }
            }
            // Một cột có hai tiêu chí ghi cùng một câu là AI chép nhầm ô: bỏ dòng sau. Từ ngắn như "Có", "Cao" được lặp.
            $seen = [];
            foreach ($rows as $key => $row) {
                foreach ($row['cells'] as $i => $cell) {
                    $cell = mb_strtolower($cell);
                    if (mb_strlen($cell) > 5 && isset($seen[$i][$cell])) {
                        unset($rows[$key]);
                        continue 2;
                    }
                }
                foreach ($row['cells'] as $i => $cell) {
                    $seen[$i][mb_strtolower($cell)] = true;
                }
            }
            if (count($rows) >= 3) {
                $out['table'] = ['columns' => $columns, 'main' => $clean($table['main'] ?? '', 22), 'rows' => array_slice(array_values($rows), 0, 4)];
            }
        }
        $moments = '/^(?:buổi |mỗi )?(?:sáng|trưa|chiều|tối|đêm|trước|sau|khi|tuần|ngày|tháng|năm|giai đoạn|lần|\d+ (?:ngày|tuần|tháng))(?!\p{L})/iu';
        foreach (['choose' => [26, 20], 'schedule' => [14, 18]] as $field => [$when_max, $value_max]) {
            $source = is_array($data[$field] ?? null) ? array_values($data[$field]) : [];
            $rows = [];
            foreach ($source as $row) {
                $when = is_array($row) ? $clean($row['when'] ?? '', $when_max) : '';
                $value = is_array($row) ? $clean($row['value'] ?? '', $value_max) : '';
                if ($when === '' || $value === '' || $field === 'schedule' && !preg_match($moments, $when)) {
                    continue;
                }
                $rows[mb_strtolower($when)] ??= ['when' => $when, 'value' => $value, 'detail' => $clean($row['detail'] ?? '', 44)];
            }
            // Mất một dòng là thiếu một lựa chọn hoặc một mốc: người đọc hiểu sai, nên bỏ cả trường.
            if (count($rows) < 2 || count($rows) > 4 || count($rows) !== count($source)
                || $field === 'choose' && count(array_unique(array_map('mb_strtolower', array_column($rows, 'value')))) < 2) {
                continue;
            }
            $rows = array_values($rows);
            if (in_array('', array_column($rows, 'detail'), true)) {
                $rows = array_map(static fn(array $row): array => ['detail' => ''] + $row, $rows);
            }
            $out[$field] = $rows;
        }

        return $out;
    }

    /**
     * Rút gọn chủ đề của ảnh thành tiêu đề khi AI không trả về tiêu đề dùng được. Lấy phần trước dấu hai chấm,
     * rồi phần trước dấu phẩy hoặc chữ "và", cuối cùng cắt theo từ, không để cụm từ nối treo ở cuối.
     * Ví dụ "Công dụng bạch chỉ: giảm đau đầu..." thành "Công dụng bạch chỉ".
     */
    private function short_image_title(string $topic): string
    {
        $topic = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($topic)), " .,;:-–");
        $words = static fn(string $text): int => count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
        $head = trim((string) preg_split('/\s*:\s*/u', $topic, 2)[0]);
        if ($words($head) >= 2 && mb_strlen($head) <= 40) {
            return $head;
        }
        if (mb_strlen($topic) <= 40) {
            return $topic;
        }
        foreach (['/\s*[,;–]\s*|\s+-\s+/u', '/\s+(?:và|hoặc)\s+/u'] as $split) {
            $part = trim((string) preg_split($split, $topic, 2)[0]);
            if ($words($part) >= 3 && mb_strlen($part) <= 40) {
                return $part;
            }
        }
        // Cắt trước một từ nối (giúp, cho, phù hợp...) để phần còn lại là một cụm trọn nghĩa. Cắt giữa chừng theo số
        // ký tự dễ tách đôi từ ghép ("phù hợp gia | đình", "giúp nồi | chiên").
        $list = preg_split('/\s+/u', $topic);
        $best = '';
        for ($i = 2; $i < count($list); $i++) {
            $head = implode(' ', array_slice($list, 0, $i));
            if (mb_strlen($head) > 40) {
                break;
            }
            $next = mb_strtolower(implode(' ', array_slice($list, $i, 2)));
            // Động từ cần bổ ngữ đứng cuối thì cụm chưa trọn nghĩa ("Surface Pro 5 tối ưu"): bỏ động từ đó.
            $head = trim((string) preg_replace('/\s+(?:tối ưu|phù hợp|thích hợp|hỗ trợ|đáp ứng|giúp|cho phép|mang lại|đảm bảo|sử dụng)$/iu', '', $head));
            if (preg_match('/^(?:giúp|cho|để|với|khi|nhờ|của|trong|từ|đến|theo|và|hoặc|là|cần|nên|mà|vì|bằng|qua|tại|dành|phù hợp|hỗ trợ|đảm bảo|mang lại|có thể)(?:\s|$)/u', $next)) {
                $best = $head;
            }
        }
        if ($best !== '') {
            return $best;
        }
        $cut = '';
        foreach ($list as $word) {
            if (mb_strlen(trim("{$cut} {$word}")) > 32) {
                break;
            }
            $cut = trim("{$cut} {$word}");
        }

        return trim((string) preg_replace('/(?:\s+(?:và|hoặc|của|cho|với|khi|để|là|cần|nên|các|những|trong|từ|đến|theo))+$/iu', '', $cut), ' ,;:');
    }

    /**
     * Chữ in lên ảnh chỉ còn dưới 2 ý: lấy các ý liệt kê trong chủ đề, ví dụ chủ đề "Công dụng X: giảm đau đầu
     * và làm sáng da" cho 2 ý "Giảm đau đầu", "Làm sáng da". Chủ đề không liệt kê gì thì giữ nguyên.
     */
    private function topic_image_points(array $text, string $topic): array
    {
        if (count($text['points']) >= 2) {
            return $text;
        }
        $parts = preg_split('/\s*:\s*/u', wp_strip_all_tags($topic), 2);
        $list = count($parts) === 2 ? $parts[1] : '';
        $items = array_values(array_filter(array_map(
            static fn(string $item): string => trim($item, " .,;"),
            preg_split('/\s*[,;]\s*|\s+(?:và|hoặc)\s+/u', $list)
        ), static fn(string $item): bool => $item !== '' && mb_strlen($item) <= 32));
        if (count($items) < 2) {
            return $text;
        }
        $used = array_map('mb_strtolower', array_column($text['points'], 'label'));
        foreach ($items as $item) {
            $label = mb_strtoupper(mb_substr($item, 0, 1)) . mb_substr($item, 1);
            if (count($text['points']) < 4 && !in_array(mb_strtolower($label), $used, true)) {
                $used[] = mb_strtolower($label);
                $text['points'][] = ['label' => $label, 'detail' => ''];
            }
        }
        // Ý thêm vào không có giải thích: bỏ giải thích của ý cũ cho đều.
        $text['points'] = array_map(static fn(array $point): array => ['detail' => ''] + $point, $text['points']);

        return $text;
    }

    // ─── In chữ ────────────────────────────────────────────────────────────────

    /**
     * AI không phải lúc nào cũng chừa đúng chỗ trống đã dặn. Dựa vào khung sản phẩm của bước xem ảnh:
     * phía định in chữ thiếu chỗ mà một phía khác còn rộng thì chuyển chữ sang phía đó, để chữ không đè sản phẩm.
     * - Dải chữ trên, dưới, áp phích: chuyển sang chữ bên trái hoặc phải (ảnh ngang), hoặc đổi trên dưới (ảnh dọc).
     * - Chữ bên trái hoặc phải: đổi sang bên kia, hoặc dải trên dưới nếu ảnh ngang còn chỗ.
     */
    private function fit_frame_to_subject(array $variant, bool $is_landscape): array
    {
        $box = $variant['subject_box'] ?? [];
        if (count($box) !== 4) {
            return $variant;
        }
        [$left, $top, $right, $bottom] = $box;
        $frame = $variant['frame'] ?? 'split';
        $geo = $this->image_text_frame($frame, $is_landscape);
        // Chỗ trống từ mép ảnh tới sản phẩm, trừ lề, so với độ dài vùng chữ cần.
        $free = ['left' => $left, 'right' => 1 - $right, 'top' => $top, 'bottom' => 1 - $bottom];
        $side = $geo['horizontal'] ? ($variant['text_first'] ? 'left' : 'right') : ($variant['text_first'] ? 'top' : 'bottom');
        $room = static fn(string $where, array $geo): float => $free[$where] - $geo['start'] - 0.03;
        // Thu hẹp vùng chữ tới 75% vẫn chấp nhận được, như bước in chữ vẫn làm.
        if ($room($side, $geo) >= $geo['size'] * 0.75) {
            return $variant;
        }

        // Các phương án theo thứ tự ưu tiên, lấy phương án đầu tiên đủ chỗ.
        $options = $is_landscape
            ? [['split', 'left'], ['split', 'right'], ['narrow', 'left'], ['narrow', 'right'], ['top', 'top'], ['bottom', 'bottom']]
            : [['top', 'top'], ['bottom', 'bottom'], ['narrow', 'top'], ['narrow', 'bottom']];
        foreach ($options as [$option, $where]) {
            $next = $this->image_text_frame($option, $is_landscape);
            if ($room($where, $next) < $next['size'] * 0.85) {
                continue;
            }
            $variant['frame'] = $option;
            $variant['text_first'] = in_array($where, ['left', 'top'], true);
            if (!in_array($variant['design'] ?? '', $this->image_frame_designs()[$option], true)) {
                $variant['design'] = in_array('checks', $this->image_frame_designs()[$option], true) ? 'checks' : 'inline';
            }
            if ($option === 'poster' && ($variant['skin'] ?? '') === 'rail') {
                $variant['skin'] = 'fade';
            }

            return $variant;
        }

        return $variant;
    }

    /** @return array|WP_Error ['mimeType', 'data'] */
    private function print_text_on_image(array $image, array $text, array $variant = []): array|WP_Error
    {
        $variant += ['text_first' => true, 'design' => 'list', 'skin' => 'fade', 'align' => 0.2, 'accent' => [[236, 194, 122], [176, 122, 40]]];
        $text_first = $variant['text_first'];
        $skin = $variant['skin'];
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
        $variant = $this->fit_frame_to_subject($variant, $is_landscape);
        $text_first = $variant['text_first'];
        $frames = $this->image_frame_designs();
        $frame = isset($frames[$variant['frame'] ?? '']) ? $variant['frame'] : 'split';
        $solid = $skin === 'solid';
        // Kính mờ, khung và khối màu cần lề quanh chữ; thanh dọc cần chừa chỗ bên trái.
        $pad_ratio = ['glass' => 0.62, 'frame' => 0.66, 'solid' => 0.66][$skin] ?? 0;
        $indent_ratio = $skin === 'rail' ? 0.6 : 0;
        $base = min(($is_landscape ? 0.046 : 0.078) * $width, 0.1 * $height);

        // Thử bố cục đã chọn với kiểu chữ đã chọn, rồi kiểu gọn nhất của bố cục đó. Vẫn không vừa thì in theo
        // bố cục chia đôi với danh sách dấu tích: chữ chạm sản phẩm còn hơn mất chữ.
        $fallback = in_array('checks', $frames[$frame], true) ? 'checks' : 'columns';
        $attempts = [[$frame, array_unique([$variant['design'], $fallback])]];
        if ($frame !== 'split' || $variant['design'] !== 'checks') {
            $attempts[] = ['split', ['checks']];
        }
        $layout = null;
        foreach ($attempts as [$frame, $designs]) {
            $geo = $this->image_text_frame($frame, $is_landscape);
            $horizontal = $geo['horizontal'];
            $length = $horizontal ? $width : $height;
            $cross = $horizontal ? $height : $width;
            $along = ($text_first ? $geo['start'] : 1 - $geo['start'] - $geo['size']) * $length;
            $area = $horizontal
                ? ['x' => $along, 'y' => $geo['cross_start'] * $cross, 'w' => $geo['size'] * $length, 'h' => $geo['cross_size'] * $cross]
                : ['x' => $geo['cross_start'] * $cross, 'y' => $along, 'w' => $geo['cross_size'] * $cross, 'h' => $geo['size'] * $length];

            // Mép sản phẩm tính từ phía có chữ. Sản phẩm lấn vào vùng chữ thì thu hẹp vùng chữ, chữ tự nhỏ lại cho vừa.
            $edge = $this->image_subject_edge($canvas, $horizontal, $text_first);
            // Khung sản phẩm do AI xem ảnh trả về: lấy mép gần chữ hơn, vì bộ dò theo màu bỏ sót sản phẩm trong suốt.
            $box = $variant['subject_box'] ?? [];
            if (count($box) === 4) {
                [$left, $top, $right, $bottom] = $box;
                $edge = min($edge, $horizontal ? ($text_first ? $left : 1 - $right) : ($text_first ? $top : 1 - $bottom));
            }
            $axis = $horizontal ? ['x', 'w'] : ['y', 'h'];
            $near = $geo['start'] * $length;
            $room = $edge * $length - 0.03 * $length - $near;
            $full_area = $area;
            if ($room < $area[$axis[1]]) {
                $shrunk = max(min($area[$axis[1]], ($horizontal ? 0.26 : 0.24) * $length), $room);
                if (!$text_first) {
                    $area[$axis[0]] += $area[$axis[1]] - $shrunk;
                }
                $area[$axis[1]] = $shrunk;
            }

            // Giảm dần cỡ chữ cho tới khi vừa. Lượt đầu giới hạn số dòng của chữ lớn; chữ quá dài thì bỏ giới hạn.
            foreach ($area === $full_area ? [$area] : [$area, $full_area] as $area) {
                foreach ($designs as $design) {
                    // Dải chữ ngang rất rộng: tiêu đề và câu dài trên cả bề ngang khó đọc, nên chỉ dùng khoảng 55 đến 60%.
                    $max_w = $geo['band'] && in_array($design, ['headline', 'kicker', 'number', 'pills', 'inline'], true) ? min($area['w'], ($geo['center'] ? 0.55 : 0.6) * $width) : $area['w'];
                    foreach ([true, false] as $strict) {
                        for ($scale = 1.0; $scale > ($strict ? 0.55 : 0.45); $scale -= 0.05) {
                            $size = $base * $scale;
                            $pad = $size * $pad_ratio;
                            $indent = $size * $indent_ratio;
                            $layout = $this->layout_image_text($text, $size, $max_w - 2 * $pad - $indent, $design, $strict, $geo['center'], $fallback);
                            if ($layout['fits'] && $layout['height'] + 2 * $pad <= $area['h']) {
                                break 5;
                            }
                        }
                    }
                }
            }
        }
        if (!$layout || !$layout['fits'] || $layout['height'] + 2 * $pad > $area['h']) {
            imagedestroy($canvas);
            return new WP_Error('pg_image_text_too_long', __('Chữ quá dài so với vùng trống trên ảnh.', 'spg'));
        }

        $average = $this->image_area_color($canvas, $area);
        $is_dark = $solid || 0.299 * $average[0] + 0.587 * $average[1] + 0.114 * $average[2] < 145;
        // Màu và độ đậm của từng phần chữ, khung, đường kẻ. Khối màu đặc luôn là nền đậm nên dùng chữ trắng.
        $palette = $is_dark
            ? ['title' => [[255, 255, 255], 1], 'label' => [[255, 255, 255], 1], 'detail' => [[222, 227, 236], 1], 'accent' => [$variant['accent'][0], 1], 'mark' => [[20, 24, 32], 1], 'card' => [[255, 255, 255], 0.15], 'line' => [[255, 255, 255], 0.3]]
            : ['title' => [[20, 24, 32], 1], 'label' => [[20, 24, 32], 1], 'detail' => [[66, 72, 84], 1], 'accent' => [$variant['accent'][1], 1], 'mark' => [[255, 255, 255], 1], 'card' => [[255, 255, 255], 0.6], 'line' => [[20, 24, 32], 0.21]];
        // Khối màu đặc: màu nhấn đậm của bối cảnh, làm tối thêm cho chữ trắng đủ tương phản.
        $deep = array_map(static fn(int $value): int => (int) round($value * 0.72), $variant['accent'][1]);

        // Khung có lề thì ôm sát chữ và nằm giữa vùng trống; poster căn giữa; còn lại chữ canh trái.
        $box_w = $pad ? min($area['w'], $layout['width'] + 2 * $pad) : $layout['width'] + $indent;
        // Dải chữ trên, dưới và poster: khối chữ nằm gần mép ảnh, xa sản phẩm.
        $align = $horizontal ? $variant['align'] : ($text_first ? 0.3 : 0.7);
        $box = [
            'x' => $pad || $geo['center'] ? $area['x'] + ($area['w'] - $box_w) / 2 : $area['x'],
            'y' => $area['y'] + ($area['h'] - $layout['height'] - 2 * $pad) * $align,
            'w' => $box_w,
            'h' => $layout['height'] + 2 * $pad,
        ];
        $this->paint_image_skin($canvas, $skin, $average, $is_dark, $box, $horizontal, $text_first, $palette['accent'][0], $size, $edge, $deep);

        $left = $box['x'] + $pad + $indent;
        $top = $box['y'] + $pad;
        foreach ($layout['items'] as $item) {
            [$rgb, $opacity] = $palette[$item['color'] ?? 'accent'];
            $x = $left + ($item['x'] ?? 0);
            $y = $top + $item['y'];
            if ($item['type'] === 'text') {
                imagettftext($canvas, $item['size'] * 0.75, 0, (int) round($x), (int) round($y), imagecolorallocate($canvas, ...$rgb), $this->image_font($item['font']), $item['text']);
            } elseif ($item['type'] === 'check') {
                $this->draw_image_check($canvas, (int) round($x), (int) round($y), (int) round($item['w']), imagecolorallocate($canvas, ...$rgb), imagecolorallocate($canvas, ...$palette['mark'][0]));
            } elseif ($item['type'] === 'dot') {
                $this->paint_round($canvas, $x, $y, $item['w'], $item['w'], $item['w'] / 2, $rgb, $opacity);
            } else {
                $this->paint_round($canvas, $x, $y, $item['w'], max(1, $item['h']), $item['radius'] ?? 0, $rgb, $opacity * ($item['opacity'] ?? 1), $item['stroke'] ?? 0);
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
        if ($type === 'icon') {
            return dirname(__DIR__) . '/assets/fonts/MaterialIconsRound-Regular.otf';
        }
        $weight = ['title' => 'Bold', 'label' => 'SemiBold'][$type] ?? 'Regular';

        return dirname(__DIR__) . "/assets/fonts/BeVietnamPro-{$weight}.ttf";
    }

    /** @return float[] Màu trung bình của vùng chữ. */
    private function image_area_color($canvas, array $area): array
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

        return array_map(static fn(int $value): float => $value / 576, $sum);
    }

    /**
     * Vẽ nền dưới khối chữ theo kiểu nền của mẫu để chữ luôn đủ tương phản.
     *
     * @param bool $horizontal Chữ và sản phẩm chia theo chiều ngang (chữ bên trái hoặc phải).
     * @param int[] $deep Màu của khối màu đặc (solid).
     */
    private function paint_image_skin($canvas, string $skin, array $average, bool $is_dark, array $box, bool $horizontal, bool $text_first, array $accent, float $size, float $edge = 1.0, array $deep = [20, 24, 32]): void
    {
        $shade = array_map(static fn(float $value): int => (int) ($is_dark ? $value * 0.42 : 255 - (255 - $value) * 0.25), $average);
        // Lớp mờ dừng trước mép sản phẩm: tính từ phía có chữ, theo tỷ lệ chiều dài hướng chia.
        $length = $horizontal ? imagesx($canvas) : imagesy($canvas);
        $text_end = $horizontal
            ? ($text_first ? $box['x'] + $box['w'] : $length - $box['x'])
            : ($text_first ? $box['y'] + $box['h'] : $length - $box['y']);
        $end = $text_end / $length;
        $limit = [$end, $edge];
        // Lớp mờ đậm đến hết khối chữ rồi nhạt dần, theo đúng chỗ khối chữ kết thúc ở mọi bố cục.
        $range = [max(0.12, $end - 0.1), $end + 0.18];

        switch ($skin) {
            case 'glass':
                $this->shade_text_area($canvas, $shade, $horizontal, $text_first, 0.4, $range, $limit);
                $radius = $size * 0.42;
                // Trên nền tối, kính hơi sáng hơn xung quanh mới thấy là kính.
                $panel = $this->frost_image_area($canvas, $box, $is_dark ? array_map(static fn(int $value): int => min(255, $value + 34), $shade) : [255, 255, 255], $is_dark ? 0.6 : 0.58);
                $this->paint_round($canvas, $box['x'], $box['y'], $box['w'], $box['h'], $radius, $panel);
                imagedestroy($panel);
                $this->paint_round($canvas, $box['x'], $box['y'], $box['w'], $box['h'], $radius, [255, 255, 255], $is_dark ? 0.22 : 0.75, max(1, $size * 0.025));
                break;

            case 'solid':
                $this->shade_text_area($canvas, $shade, $horizontal, $text_first, 0.3, $range, $limit);
                $this->paint_round($canvas, $box['x'], $box['y'], $box['w'], $box['h'], $size * 0.42, $deep, 0.95);
                break;

            case 'band':
                // Mảng màu đặc lấy tông từ chính bối cảnh: tối thì đậm hơn, sáng thì gần trắng.
                $color = array_map(static fn(float $value): int => (int) round($is_dark ? $value * 0.3 + 6 : 252 - (255 - $value) * 0.14), $average);
                $this->shade_text_area($canvas, $color, $horizontal, $text_first, 0.97, [$end + 0.04, $end + 0.1], $limit);
                break;

            case 'frame':
                $this->shade_text_area($canvas, $shade, $horizontal, $text_first, 0.62, $range, $limit);
                $this->paint_round($canvas, $box['x'], $box['y'], $box['w'], $box['h'], $size * 0.3, $accent, 0.9, max(2, $size * 0.045));
                break;

            case 'rail':
                $this->shade_text_area($canvas, $shade, $horizontal, $text_first, 0.66, $range, $limit);
                $this->paint_round($canvas, $box['x'], $box['y'] + $size * 0.1, max(3, $size * 0.08), $box['h'] - $size * 0.2, $size * 0.04, $accent);
                break;

            case 'spotlight':
                // Quầng không lan sang sản phẩm: bán kính phía sản phẩm dừng ở mép sản phẩm, vẫn ôm hết khối chữ.
                $rx = $box['w'] * 0.85 + $size * 1.6;
                $ry = $box['h'] * 0.85 + $size * 1.6;
                $edge_px = $edge * $length;
                if ($horizontal) {
                    $center = $box['x'] + $box['w'] / 2;
                    $gap = $text_first ? $edge_px - $center : $center - ($length - $edge_px);
                    $rx = max($box['w'] / 2 + $size * 0.4, min($rx, $gap));
                } else {
                    $center = $box['y'] + $box['h'] / 2;
                    $gap = $text_first ? $edge_px - $center : $center - ($length - $edge_px);
                    $ry = max($box['h'] / 2 + $size * 0.4, min($ry, $gap));
                }
                $this->radial_shade($canvas, $box['x'] + $box['w'] / 2, $box['y'] + $box['h'] / 2, $rx, $ry, $shade, $is_dark ? 0.88 : 0.9);
                break;

            default:
                $this->shade_text_area($canvas, $shade, $horizontal, $text_first, 0.7, $range, $limit);
        }
    }

    /**
     * Phủ lớp màu mờ dần từ mép ảnh phía có chữ.
     *
     * @param float[] $range Vị trí bắt đầu mờ và hết màu, tính theo tỷ lệ chiều rộng (ảnh ngang) hoặc chiều cao (ảnh dọc).
     */
    private function shade_text_area($canvas, array $rgb, bool $is_landscape, bool $text_first, float $strength, array $range = [], array $limit = []): void
    {
        $width = imagesx($canvas);
        $height = imagesy($canvas);
        $length = $is_landscape ? $width : $height;
        [$from, $to] = $range ?: ($is_landscape ? [0.3, 0.6] : [0.28, 0.52]);
        if ($limit) {
            // Hết màu trước mép sản phẩm, nhưng vẫn phủ qua hết khối chữ.
            [$text_end, $edge] = $limit;
            $to = min($to, max($edge - 0.015, $text_end + 0.03));
            $from = min($from, $to - ($range ? 0.06 : 0.12));
        }
        $solid = $from * $length;
        $end = (int) ($to * $length);
        for ($position = 0; $position < $end; $position++) {
            $fade = max(0, ($position - $solid) / ($end - $solid));
            $opacity = $strength * (1 - $fade * $fade * (3 - 2 * $fade));
            $color = imagecolorallocatealpha($canvas, $rgb[0], $rgb[1], $rgb[2], (int) round(127 * (1 - $opacity)));
            $offset = $text_first ? $position : $length - 1 - $position;
            $is_landscape
                ? imageline($canvas, $offset, 0, $offset, $height - 1, $color)
                : imageline($canvas, 0, $offset, $width - 1, $offset, $color);
        }
    }

    /**
     * Vị trí mép gần nhất của sản phẩm tính từ phía có chữ, theo tỷ lệ 0..1. Phần nền trống thường mịn,
     * còn sản phẩm có nhiều chi tiết: dò từ khoảng giữa ảnh ra, gặp dải có độ chi tiết vượt hẳn phần nền là mép sản phẩm.
     * Độ chi tiết gồm chênh lệch trong cùng một dải và chênh lệch với dải liền trước, để bắt được cả mép thẳng
     * của sản phẩm mặt trơn như cánh tủ lạnh, mặt máy giặt.
     */
    private function image_subject_edge($canvas, bool $is_landscape, bool $text_first): float
    {
        $steps = 160;
        $cross = 90;
        $small = imagecreatetruecolor($is_landscape ? $steps : $cross, $is_landscape ? $cross : $steps);
        imagecopyresampled($small, $canvas, 0, 0, 0, 0, imagesx($small), imagesy($small), imagesx($canvas), imagesy($canvas));
        $energy = [];
        $last = [];
        for ($i = 0; $i < $steps; $i++) {
            $position = $text_first ? $i : $steps - 1 - $i;
            $sum = 0;
            $previous = null;
            $line = [];
            for ($j = 0; $j < $cross; $j++) {
                $rgb = imagecolorat($small, $is_landscape ? $position : $j, $is_landscape ? $j : $position);
                $value = 0.299 * ($rgb >> 16 & 255) + 0.587 * ($rgb >> 8 & 255) + 0.114 * ($rgb & 255);
                $sum += $previous === null ? 0 : abs($value - $previous);
                $sum += $last ? abs($value - $last[$j]) : 0;
                $previous = $value;
                $line[$j] = $value;
            }
            $energy[$i] = $sum;
            $last = $line;
        }
        imagedestroy($small);

        // Mức chi tiết của nền: trung vị vùng trống phía có chữ.
        $background = array_slice($energy, (int) ($steps * 0.05), (int) ($steps * 0.25));
        sort($background);
        $base = $background[intdiv(count($background), 2)] ?? 0;
        $threshold = max($base * 2.5, $base + 120);
        for ($i = (int) ($steps * 0.3); $i < (int) ($steps * 0.75) - 1; $i++) {
            if (($energy[$i] + $energy[$i + 1]) / 2 > $threshold && $energy[$i + 1] > $threshold * 0.8) {
                return $i / $steps;
            }
        }

        return 1.0;
    }

    /** @return GdImage Ảnh nền dưới khối chữ đã làm nhoè và phủ màu, để dán lại như tấm kính mờ. */
    private function frost_image_area($canvas, array $box, array $tint, float $opacity)
    {
        $width = max(1, (int) round($box['w']));
        $height = max(1, (int) round($box['h']));
        $small = imagecreatetruecolor(max(4, intdiv($width, 14)), max(4, intdiv($height, 14)));
        imagecopyresampled($small, $canvas, 0, 0, (int) round($box['x']), (int) round($box['y']), imagesx($small), imagesy($small), $width, $height);
        for ($i = 0; $i < 3; $i++) {
            imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
        }
        $panel = imagescale($small, $width, $height, IMG_BILINEAR_FIXED);
        imagedestroy($small);
        for ($i = 0; $i < 2; $i++) {
            imagefilter($panel, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imagealphablending($panel, true);
        imagefilledrectangle($panel, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($panel, $tint[0], $tint[1], $tint[2], (int) round(127 * (1 - $opacity))));

        return $panel;
    }

    /** Quầng màu hình bầu dục, đậm ở tâm và nhạt dần ra mép. Tính ở ảnh nhỏ rồi phóng to cho mượt. */
    private function radial_shade($canvas, float $cx, float $cy, float $rx, float $ry, array $rgb, float $opacity): void
    {
        $x0 = (int) max(0, floor($cx - $rx));
        $y0 = (int) max(0, floor($cy - $ry));
        $x1 = (int) min(imagesx($canvas), ceil($cx + $rx));
        $y1 = (int) min(imagesy($canvas), ceil($cy + $ry));
        if ($x1 - $x0 < 2 || $y1 - $y0 < 2) {
            return;
        }
        $columns = (int) max(2, ceil(($x1 - $x0) / 8));
        $rows = (int) max(2, ceil(($y1 - $y0) / 8));
        $layer = imagecreatetruecolor($columns, $rows);
        imagealphablending($layer, false);
        $color = ($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2];
        for ($i = 0; $i < $columns; $i++) {
            for ($j = 0; $j < $rows; $j++) {
                $dx = ($x0 + ($i + 0.5) * ($x1 - $x0) / $columns - $cx) / $rx;
                $dy = ($y0 + ($j + 0.5) * ($y1 - $y0) / $rows - $cy) / $ry;
                $t = min(1, sqrt($dx * $dx + $dy * $dy));
                $alpha = $opacity * (1 - $t * $t * (3 - 2 * $t));
                imagesetpixel($layer, $i, $j, ((127 - (int) round(127 * $alpha)) << 24) | $color);
            }
        }
        $large = imagescale($layer, $x1 - $x0, $y1 - $y0, IMG_BILINEAR_FIXED);
        imagedestroy($layer);
        imagecopy($canvas, $large, $x0, $y0, 0, 0, $x1 - $x0, $y1 - $y0);
        imagedestroy($large);
    }

    /**
     * Hình chữ nhật bo góc có khử răng cưa. Chỉ tính từng điểm ở mép; phần giữa tô một lần.
     *
     * @param array|GdImage $fill Màu [r, g, b], hoặc ảnh cùng kích thước để dán vào (khi đó độ đậm luôn là 1).
     * @param float $stroke Lớn hơn 0 thì chỉ vẽ viền với độ dày này.
     */
    private function paint_round($canvas, float $x, float $y, float $width, float $height, float $radius, $fill, float $opacity = 1.0, float $stroke = 0): void
    {
        $left = (int) round($x);
        $top = (int) round($y);
        $width = (int) round($width);
        $height = (int) round($height);
        if ($width < 1 || $height < 1 || $opacity <= 0) {
            return;
        }
        $radius = max(0, min($radius, $width / 2, $height / 2));
        $is_color = is_array($fill);
        $rgb = $is_color ? ($fill[0] << 16) | ($fill[1] << 8) | $fill[2] : 0;
        $canvas_w = imagesx($canvas);
        $canvas_h = imagesy($canvas);
        $ring = (int) ceil(max($radius, $stroke) + 1);

        $pixel = function (int $i, int $j) use ($canvas, $fill, $is_color, $rgb, $left, $top, $width, $height, $radius, $opacity, $stroke, $canvas_w, $canvas_h): void {
            $px = $left + $i;
            $py = $top + $j;
            if ($px < 0 || $py < 0 || $px >= $canvas_w || $py >= $canvas_h) {
                return;
            }
            $qx = abs($i + 0.5 - $width / 2) - ($width / 2 - $radius);
            $qy = abs($j + 0.5 - $height / 2) - ($height / 2 - $radius);
            $distance = sqrt(max($qx, 0) ** 2 + max($qy, 0) ** 2) + min(max($qx, $qy), 0) - $radius;
            $coverage = min(1, max(0, 0.5 - $distance));
            if ($stroke > 0) {
                $coverage *= min(1, max(0, $distance + $stroke + 0.5));
            }
            $alpha = 127 - (int) round(127 * $opacity * $coverage);
            if ($alpha < 127) {
                imagesetpixel($canvas, $px, $py, ($alpha << 24) | ($is_color ? $rgb : imagecolorat($fill, $i, $j) & 0xFFFFFF));
            }
        };

        for ($j = 0; $j < $height; $j++) {
            if ($j < $ring || $j >= $height - $ring) {
                for ($i = 0; $i < $width; $i++) {
                    $pixel($i, $j);
                }
                continue;
            }
            for ($i = 0; $i < min($ring, $width); $i++) {
                $pixel($i, $j);
            }
            for ($i = max($ring, $width - $ring); $i < $width; $i++) {
                $pixel($i, $j);
            }
        }

        if ($stroke <= 0 && $width > 2 * $ring && $height > 2 * $ring) {
            $is_color
                ? imagefilledrectangle($canvas, $left + $ring, $top + $ring, $left + $width - $ring - 1, $top + $height - $ring - 1, ((127 - (int) round(127 * $opacity)) << 24) | $rgb)
                : imagecopy($canvas, $fill, $left + $ring, $top + $ring, $ring, $ring, $width - 2 * $ring, $height - 2 * $ring);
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
        $unit = '(?:triệu đồng|nghìn đồng|ngàn đồng|triệu|nghìn|ngàn|tỷ|đồng|vnđ|đ|mm|cm|m|kg|g|gb|tb|mb|mhz|ghz|hz|inch|in|"|pixels?|px|điểm|giờ|phút|giây|năm|tháng|tuần|ngày|lít|ml|gsm|%|nits?|wh|mah|kw|hp|w|v|ms|db|km\/h|km|mg|kcal|lumen|lm|lux|rpm|vòng\/phút|bar|l|lõi|nhân|luồng|độ c|độ|°c|°|x)';
        $value = "(?:{$number}(?:\s*(?:[x×–-]|đến|tới)\s*{$number})*\s*{$unit}|\d+:\d+)";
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
     * - kicker, timeline, pills, inline, grid: xem từng nhánh bên dưới.
     * - stats: hàng 2 đến 4 chỉ số lớn đặt ngang nhau, mỗi chỉ số một cột, có vạch ngăn.
     * - columns: danh sách 2 hoặc 3 cột có icon, cho 4 đến 6 ý trên dải chữ ngang hoặc phần chữ rộng.
     *
     * @param bool $center Căn giữa từng dòng chữ (poster).
     * @param string $fallback Kiểu thay thế khi danh sách đủ mục không vừa kiểu đã chọn.
     * @return array{items: array, height: float, fits: bool} Toạ độ tính từ góc trên trái khối chữ.
     */
    private function layout_image_text(array $text, float $size, float $max_width, string $design = 'list', bool $strict = true, bool $center = false, string $fallback = 'checks'): array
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
        $design = $this->fit_image_design($design, $text, count($specs), (bool) $hero) ?: $fallback;
        if ($design === 'specs' && count($specs) < 2) {
            $design = 'checks';
        }
        if ($design === 'stats' && count($specs) < 2) {
            $design = $fallback === 'checks' ? 'checks' : 'inline';
        }
        if ($design === 'kicker' && ($title === '' || count($points) < 2)) {
            $design = 'list';
        }
        if (!$points || ($design === 'number' && !$hero)) {
            $design = 'headline';
        }
        // Danh sách phải in đủ mọi mục: kiểu nào chỉ chứa được ít ý hơn thì đổi sang danh sách dấu tích.
        // Danh sách đủ mục: kiểu danh sách, các bước, dòng thời gian in tới 6 ý.
        $shown = !empty($text['complete']) ? 6 : 3;
        $capacity = ['list' => $shown, 'cards' => 2, 'steps' => $shown, 'kicker' => 3, 'timeline' => $shown, 'grid' => 4, 'headline' => 1, 'number' => 1, 'specs' => count($specs), 'stats' => min(4, count($specs)), 'columns' => 6][$design] ?? PHP_INT_MAX;
        if (!empty($text['complete']) && count($points) > $capacity) {
            $design = $fallback;
        }
        // Lưu ý, cảnh báo: dấu tích dễ bị hiểu là "nên dùng", nên đổi sang chấm tròn.
        $marker = !empty($text['warning']) ? 'dot' : 'check';
        // Icon hợp nghĩa cho từng ý, rỗng nếu đa số ý không tìm được icon.
        $icons = $this->image_point_icons($points, !empty($text['warning']));

        $items = [];
        $y = 0.0;
        $fits = true;
        // Chữ càng to càng ít dòng: tiêu đề lớn xuống quá 2 dòng thì coi như không vừa để thu nhỏ cỡ chữ.
        $add = function (string $font, string $value, float $font_size, float $line_height, string $color, float $x = 0, float $right = 0) use (&$items, &$y, &$fits, $max_width, $size, $strict): void {
            $width = $max_width - $x - $right;
            $lines = $this->balance_image_text($font, $value, $font_size, $width);
            // Tiêu đề lớn tự thu nhỏ để không quá 2 dòng; phần chữ còn lại giữ nguyên cỡ nên vẫn dễ đọc.
            if ($font === 'title' && $font_size >= $size * 0.8) {
                $min = max($size * 0.8, $font_size * 0.6);
                while (count($lines) > 2 && $font_size * 0.94 >= $min) {
                    $font_size *= 0.94;
                    $lines = $this->balance_image_text($font, $value, $font_size, $width);
                }
            }
            $fits = $fits && (!$strict || count($lines) <= ($font_size >= $size * 1.15 ? 2 : ($font_size >= $size * 0.7 ? 3 : 5)));
            foreach ($lines as $line) {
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
        // Icon căn giữa theo dòng chữ đầu tiên của ý (center_y), cỡ icon_size.
        // Icon đặt trong một nền tròn nhạt màu nhấn để danh sách có điểm tựa, không bị trơn trên nền phẳng.
        $add_icon = function (int $index, float $x, float $center_y, float $icon_size, float $chip = 0) use (&$items, $icons): void {
            if (isset($icons[$index])) {
                if ($chip > 0) {
                    $items[] = ['type' => 'round', 'color' => 'accent', 'opacity' => 0.16, 'x' => $x, 'y' => $center_y - $chip / 2, 'w' => $chip, 'h' => $chip, 'radius' => $chip / 2];
                    $x += ($chip - $icon_size) / 2;
                }
                $items[] = ['type' => 'text', 'font' => 'icon', 'color' => 'accent', 'text' => $icons[$index], 'size' => $icon_size, 'x' => $x, 'y' => $center_y + $this->image_icon_offset($icons[$index], $icon_size)];
            }
        };
        // Xếp các nhãn ngắn nối tiếp nhau trên một dòng, hết chỗ thì xuống dòng. Nhãn không bị ngắt giữa chừng.
        // Mỗi mục ghi số hàng (row) để khi căn giữa thì dời cả hàng một lượt.
        $add_flow = function (array $labels, bool $pill) use (&$items, &$y, &$fits, $max_width, $size, $keep_value): void {
            $font_size = $size * ($pill ? 0.46 : 0.54);
            $pad = $pill ? $size * 0.36 : 0;
            $height = $font_size * ($pill ? 2.1 : 1.4);
            $gap = $pill ? $size * 0.2 : $size * 0.7;
            $x = 0.0;
            $row = 0;
            foreach ($labels as $label) {
                $label = $keep_value($label);
                $width = $this->image_text_width('label', $label, $font_size) + 2 * $pad;
                $fits = $fits && $width <= $max_width;
                if ($x > 0 && $x + $gap + $width > $max_width) {
                    $y += $height + ($pill ? $size * 0.2 : $size * 0.1);
                    $x = 0.0;
                    $row++;
                } elseif ($x > 0) {
                    if (!$pill) {
                        $dot = $size * 0.13;
                        $items[] = ['type' => 'dot', 'color' => 'accent', 'x' => $x + ($gap - $dot) / 2, 'y' => $y + ($height - $dot) / 2, 'w' => $dot, 'row' => $row];
                    }
                    $x += $gap;
                }
                if ($pill) {
                    $items[] = ['type' => 'round', 'color' => 'accent', 'x' => $x, 'y' => $y, 'w' => $width, 'h' => $height, 'radius' => $height / 2, 'stroke' => max(1.5, $size * 0.035), 'row' => $row];
                }
                $items[] = ['type' => 'text', 'font' => 'label', 'color' => 'label', 'text' => $label, 'size' => $font_size, 'x' => $x + $pad, 'y' => $y + $font_size * ($height / $font_size + 0.72) / 2, 'row' => $row];
                $x += $width;
            }
            $y += $height;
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
                    $items[] = ['type' => 'rect', 'color' => 'line', 'y' => $y, 'w' => $max_width, 'h' => $size * 0.03];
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
                    $add_icon($index, $padding, $y + $size * 0.335, $size * 0.66);
                    $add_point($point, $padding + ($icons ? $size * 0.9 : 0), $padding);
                    $y += $padding * 0.8;
                    $items[$card] = ['type' => 'round', 'color' => 'card', 'y' => $start, 'w' => $max_width, 'h' => $y - $start, 'radius' => $size * 0.24];
                }
                break;

            case 'checks':
                $add_title(1.1, 0.4);
                $mark = $size * 0.52;
                foreach ($points as $index => $point) {
                    $y += $index ? $size * 0.3 : 0;
                    if ($icons) {
                        $add_icon($index, 0, $y + $size * 0.36, $size * 0.6, $size * 0.98);
                        $add('label', $keep_value($point['label']), $size * 0.54, 1.34, 'label', $size * 1.24);
                        continue;
                    }
                    $items[] = $marker === 'dot'
                        ? ['type' => 'dot', 'color' => 'accent', 'x' => $mark * 0.25, 'y' => $y + $size * 0.09 + $mark * 0.25, 'w' => $mark * 0.5]
                        : ['type' => 'check', 'y' => $y + $size * 0.09, 'w' => $mark];
                    $add('label', $keep_value($point['label']), $size * 0.54, 1.34, 'label', $mark + $size * 0.28);
                }
                break;

            case 'steps':
                $add_title(0.85, 0.45);
                foreach (array_slice($points, 0, $shown) as $index => $point) {
                    $y += $index ? $size * 0.45 : 0;
                    $items[] = ['type' => 'text', 'font' => 'title', 'color' => 'accent', 'text' => '0' . ($index + 1), 'size' => $size * 0.85, 'y' => $y + $size * 0.72];
                    $add_point($point, $size * 1.45);
                }
                break;

            case 'kicker':
                // Tiêu đề nhỏ in hoa màu nhấn, ý đầu tiên thành tiêu đề lớn, các ý sau là phần phụ.
                $add('label', mb_strtoupper($title, 'UTF-8'), $size * 0.42, 1.4, 'accent');
                $y += $size * 0.22;
                $add('title', $keep_value($points[0]['label']), $size * 1.2, 1.2, 'title');
                if ($points[0]['detail'] !== '') {
                    $y += $size * 0.1;
                    $add('detail', $points[0]['detail'], $size * 0.48, 1.45, 'detail');
                }
                $y += $size * 0.5;
                $items[] = ['type' => 'rect', 'color' => 'line', 'y' => $y, 'w' => $max_width, 'h' => $size * 0.03];
                $y += $size * 0.42;
                foreach (array_slice($points, 1, 2) as $index => $point) {
                    $y += $index ? $size * 0.36 : 0;
                    $add_point($point);
                }
                break;

            case 'timeline':
                // Các ý nối với nhau bằng một đường dọc, mỗi ý có một chấm màu nhấn.
                $add_title(1, 0.55);
                $dot = $size * 0.3;
                $first = $last = 0.0;
                foreach (array_slice($points, 0, $shown) as $index => $point) {
                    $y += $index ? $size * 0.4 : 0;
                    $mid = $y + $size * 0.5 * 1.34 / 2;
                    $first = $index ? $first : $mid;
                    $last = $mid;
                    $items[] = ['type' => 'dot', 'color' => 'accent', 'x' => 0, 'y' => $mid - $dot / 2, 'w' => $dot];
                    $add_point($point, $size * 0.8);
                }
                if ($last > $first) {
                    $line = max(2, $size * 0.04);
                    $items[] = ['type' => 'rect', 'color' => 'accent', 'opacity' => 0.45, 'x' => ($dot - $line) / 2, 'y' => $first, 'w' => $line, 'h' => $last - $first];
                }
                break;

            case 'pills':
                // Tiêu đề, một câu giải thích, rồi các ý thành nhãn viền bo tròn.
                $details = array_values(array_filter(array_column($points, 'detail')));
                $add_title(1.2, 0.3);
                if ($details) {
                    $add('detail', $details[0], $size * 0.48, 1.45, 'detail');
                }
                $y += $size * 0.5;
                $add_flow(array_column($points, 'label'), true);
                break;

            case 'inline':
                // Tiêu đề rất lớn, gạch nhấn, các ý nối nhau trên một hai dòng, ngăn cách bằng chấm tròn.
                $add_title(1.4, 0.35);
                $items[] = ['type' => 'rect', 'color' => 'accent', 'y' => $y, 'w' => $size * 0.8, 'h' => max(2, $size * 0.07)];
                $y += $size * 0.45;
                $add_flow(array_column($points, 'label'), false);
                break;

            case 'grid':
                // Lưới ô vuông 2 cột. Ý có số thì số to màu nhấn, còn lại in nhãn.
                $add_title(0.95, 0.5);
                $gap = $size * 0.22;
                $pad = $size * 0.32;
                $tile = ($max_width - $gap) / 2;
                foreach (array_chunk(array_slice($points, 0, 4), 2) as $row_index => $row) {
                    $y += $row_index ? $gap : 0;
                    $start = $y;
                    $card = count($items);
                    $items[] = $items[] = [];
                    $bottom = $start;
                    foreach ($row as $column => $point) {
                        $y = $start + $pad * 0.85;
                        $x = $column ? $tile + $gap + $pad : $pad;
                        $right = count($row) === 1 ? $pad : ($column ? $pad : $tile + $gap + $pad);
                        $spec = $this->split_image_spec($point['label']);
                        if ($spec) {
                            // Số dài như "8,5 triệu đồng" tự thu nhỏ cho vừa ô thay vì làm nhỏ cả khối chữ.
                            $value = str_replace(' ', "\u{00A0}", $spec['value']);
                            $value_size = $size * 0.74;
                            $value_size *= min(1, ($max_width - $x - $right) / max(1, $this->image_text_width('title', $value, $value_size)));
                            $add('title', $value, max($size * 0.42, $value_size), 1.2, 'accent', $x, $right);
                            $add('detail', $spec['name'], $size * 0.4, 1.4, 'detail', $x, $right);
                        } else {
                            if (isset($icons[$row_index * 2 + $column])) {
                                $add_icon($row_index * 2 + $column, $x, $y + $size * 0.33, $size * 0.66);
                                $y += $size * 0.8;
                            }
                            $add('label', $point['label'], $size * 0.48, 1.34, 'label', $x, $right);
                        }
                        $bottom = max($bottom, $y + $pad * 0.85);
                    }
                    $y = $bottom;
                    foreach ($row as $column => $point) {
                        $items[$card + $column] = ['type' => 'round', 'color' => 'card', 'x' => $column ? $tile + $gap : 0, 'y' => $start, 'w' => count($row) === 1 ? $max_width : $tile, 'h' => $bottom - $start, 'radius' => $size * 0.22];
                    }
                    if (count($row) === 1) {
                        unset($items[$card + 1]);
                    }
                }
                $items = array_values($items);
                break;

            case 'stats':
                // Các chỉ số đứng ngang hàng: số lớn màu nhấn, tên thông số nhỏ bên dưới, căn giữa trong cột.
                $add_title(0.95, 0.55);
                $columns = array_slice($specs, 0, 4);
                $width = $max_width / count($columns);
                $value_size = $size * 1.05;
                foreach ($columns as $spec) {
                    $value = str_replace(' ', "\u{00A0}", $spec['value']);
                    $value_size = min($value_size, $width * 0.86 / max(1, $this->image_text_width('title', $value, $value_size)) * $value_size);
                }
                $fits = $fits && $value_size >= $size * 0.5;
                $name_size = $size * 0.4;
                $row = $y;
                $bottom = $row;
                foreach ($columns as $index => $spec) {
                    $x0 = $index * $width;
                    $value = str_replace(' ', "\u{00A0}", $spec['value']);
                    $items[] = ['type' => 'text', 'font' => 'title', 'color' => 'accent', 'text' => $value, 'size' => $value_size, 'x' => $x0 + ($width - $this->image_text_width('title', $value, $value_size)) / 2, 'y' => $row + $value_size * 0.95];
                    $line_y = $row + $value_size * 1.2;
                    $lines = $this->balance_image_text('detail', $spec['name'], $name_size, $width * 0.86);
                    $fits = $fits && (!$strict || count($lines) <= 2);
                    foreach ($lines as $line) {
                        $fits = $fits && $this->image_text_width('detail', $line, $name_size) <= $width * 0.92;
                        $line_y += $name_size * 1.4;
                        $items[] = ['type' => 'text', 'font' => 'detail', 'color' => 'detail', 'text' => $line, 'size' => $name_size, 'x' => $x0 + ($width - $this->image_text_width('detail', $line, $name_size)) / 2, 'y' => $line_y - $name_size * 0.34];
                    }
                    $bottom = max($bottom, $line_y);
                }
                for ($index = 1; $index < count($columns); $index++) {
                    $items[] = ['type' => 'rect', 'color' => 'line', 'x' => $index * $width, 'y' => $row + $size * 0.1, 'w' => max(1, $size * 0.03), 'h' => $bottom - $row - $size * 0.1];
                }
                $y = $bottom + $size * 0.1;
                break;

            case 'columns':
                // Các cột ý ngắn có icon hoặc dấu, các hàng thẳng nhau. Dải chữ rất rộng thì tiêu đề đứng bên trái,
                // các cột ý bên phải như banner ngang, cho khối chữ thấp lại và chữ to hơn.
                $gap = $size * 0.6;
                $side = $title !== '' && $max_width >= $size * 20 ? $max_width * 0.27 : 0;
                $add('title', $title, $size * 1.05, 1.22, 'title', 0, $side ? $max_width - $side : 0);
                if ($title !== '') {
                    $y += $size * 0.3;
                    $items[] = ['type' => 'rect', 'color' => 'accent', 'y' => $y, 'w' => $size * 1.1, 'h' => max(2, $size * 0.07)];
                    $y += $size * 0.55;
                }
                $title_bottom = $y;
                $y = $side ? $size * 0.12 : $y;
                $left = $side ? $side + $gap * 1.4 : 0;
                $per_row = !$side && count($points) >= 5 && $max_width >= $size * 16 ? 3 : 2;
                $width = ($max_width - $left - $gap * ($per_row - 1)) / $per_row;
                // Cột quá hẹp thì chữ xuống dòng từng từ: coi như không vừa để chuyển sang danh sách một cột.
                $fits = $fits && $width >= $size * 5.5;
                $mark = $size * 0.46;
                foreach (array_chunk($points, $per_row) as $row_index => $row) {
                    $y += $row_index ? $size * 0.3 : 0;
                    $start = $y;
                    $bottom = $y;
                    foreach ($row as $column => $point) {
                        $index = $row_index * $per_row + $column;
                        $x0 = $left + $column * ($width + $gap);
                        $right = $max_width - $x0 - $width;
                        $y = $start;
                        if ($icons) {
                            $add_icon($index, $x0, $y + $size * 0.33, $size * 0.52, $size * 0.86);
                            $offset = $size * 1.08;
                        } else {
                            $items[] = $marker === 'dot'
                                ? ['type' => 'dot', 'color' => 'accent', 'x' => $x0 + $mark * 0.25, 'y' => $y + $size * 0.08 + $mark * 0.25, 'w' => $mark * 0.5]
                                : ['type' => 'check', 'x' => $x0, 'y' => $y + $size * 0.08, 'w' => $mark];
                            $offset = $mark + $size * 0.26;
                        }
                        $add('label', $keep_value($point['label']), $size * 0.54, 1.34, 'label', $x0 + $offset, $right);
                        $bottom = max($bottom, $y);
                    }
                    $y = $bottom;
                }
                $y = max($y, $title_bottom);
                break;

            default:
                $add_title(1, 0.3);
                if ($title !== '') {
                    $items[] = ['type' => 'rect', 'color' => 'accent', 'y' => $y, 'w' => $size * 1.1, 'h' => max(2, $size * 0.07)];
                    $y += $size * 0.62;
                }
                foreach (array_slice($points, 0, $shown) as $index => $point) {
                    $y += $index ? $size * 0.42 : 0;
                    $add_icon($index, 0, $y + $size * 0.335, $size * 0.54, $size * 0.9);
                    $add_point($point, $icons ? $size * 1.16 : 0);
                }
        }

        $measure = fn(array $item): float => $item['type'] === 'text' ? $this->image_text_width($item['font'], $item['text'], $item['size']) : $item['w'];
        $width = 0.0;
        foreach ($items as $item) {
            $width = max($width, ($item['x'] ?? 0) + $measure($item));
        }
        // Poster: các dòng bắt đầu từ lề trái (tiêu đề, câu, gạch nhấn) được đưa ra giữa khối chữ;
        // các hàng nhãn dời cả hàng ra giữa.
        if ($center) {
            $rows = [];
            foreach ($items as $item) {
                if (isset($item['row'])) {
                    $rows[$item['row']] = max($rows[$item['row']] ?? 0, $item['x'] + $measure($item));
                }
            }
            foreach ($items as $key => $item) {
                if (isset($item['row'])) {
                    $items[$key]['x'] += ($width - $rows[$item['row']]) / 2;
                } elseif (empty($item['x'])) {
                    $items[$key]['x'] = ($width - $measure($item)) / 2;
                }
            }
        }

        return ['items' => $items, 'height' => $y, 'width' => $width, 'fits' => $fits];
    }

    /**
     * Đổi kiểu trình bày cho hợp loại nội dung và bố cục tổng thể, giữ sự đa dạng: kiểu đang có không hợp thì lấy
     * một kiểu hợp theo vị trí của nó trong danh sách, nên các ảnh liền nhau vẫn ra kiểu khác nhau.
     *
     * @return string Rỗng nếu bố cục tổng thể không có kiểu nào hợp với nội dung.
     */
    private function fit_image_design(string $design, array $text, int $spec_count, bool $has_hero, string $frame = 'wide'): string
    {
        $count = count($text['points']);
        $allowed = match (true) {
            // Dòng thời gian gợi các bước nối tiếp nên không dùng cho cảnh báo.
            !empty($text['warning']) => ['checks', 'list', 'columns'],
            !empty($text['steps']) => ['steps', 'timeline', 'list', 'steps'],
            !empty($text['compare']) => ['cards', 'list', 'grid', 'specs', 'stats'],
            $spec_count >= 3 => ['specs', 'grid', 'number', 'list', 'stats', 'specs'],
            $spec_count === 2 => ['specs', 'grid', 'number', 'cards', 'kicker', 'stats'],
            $count <= 1 => ['headline', 'number'],
            $count === 2 => ['cards', 'kicker', 'headline', 'list'],
            default => ['list', 'checks', 'cards', 'kicker', 'pills', 'inline', 'grid', 'headline', 'columns'],
        };
        if (!$has_hero) {
            $allowed = array_diff($allowed, ['number']);
        }
        // Hàng chỉ số cần ít nhất 2 thông số; danh sách 2 cột chỉ đáng dùng khi có từ 4 ý.
        if ($spec_count < 2) {
            $allowed = array_diff($allowed, ['stats']);
        }
        if ($count < 4) {
            $allowed = array_diff($allowed, ['columns']);
        }
        $allowed = array_values(array_intersect($allowed ?: ['list'], $this->image_frame_designs()[$frame] ?? []));
        if (!$allowed) {
            return '';
        }
        if (in_array($design, $allowed, true)) {
            return $design;
        }
        $layouts = ['list', 'headline', 'specs', 'cards', 'number', 'checks', 'steps', 'kicker', 'timeline', 'pills', 'inline', 'grid', 'stats', 'columns'];

        return $allowed[(int) array_search($design, $layouts, true) % count($allowed)];
    }

    /**
     * Icon cho từng ý theo từ khoá trong nhãn và giải thích. Dùng chung cho mọi ngành; ý không khớp lấy icon chung.
     * Trả mảng rỗng khi chưa tới một nửa số ý có icon riêng, để không ra một hàng icon chung chung.
     *
     * @return string[] Ký tự icon theo thứ tự các ý.
     */
    private function image_point_icons(array $points, bool $warning): array
    {
        if (count($points) < 2) {
            return [];
        }
        // Thứ tự quan trọng: đối tượng cụ thể đứng trước việc chung chung.
        $map = [
            'mang thai|bầu|thai phụ|có thai' => 0xe91e,
            'cho con bú|sau sinh|trẻ em|trẻ nhỏ|em bé|sơ sinh|bé' => 0xeb41,
            'thuốc|viên uống|liều' => 0xf033,
            'kinh nguyệt|rong kinh|rong huyết|ra kinh|máu|huyết áp' => 0xe91c,
            'bác sĩ|thầy thuốc|đi khám|khám|y tế|dược sĩ' => 0xf109,
            'pin|mah|wh' => 0xe1a4,
            'sạc|công suất|điện năng|\d+\s?w' => 0xea0b,
            'màn hình|hiển thị|inch|nits|tần số quét|hz' => 0xe30c,
            'trọng lượng|kg|gram|cân nặng|nặng|siêu nhẹ' => 0xeb5f,
            'usb|cổng|hdmi|jack|aux|kết nối|cáp' => 0xe1e0,
            'kích thước|mm|cm|chiều dài|chiều rộng|chiều cao|size' => 0xe41c,
            'bảo hành|chính hãng|cam kết' => 0xe8e8,
            '(?<!đánh )giá|đồng|triệu|giảm giá|khuyến mãi|ưu đãi|trả góp' => 0xf05b,
            'giao hàng|vận chuyển|miễn phí ship|ship' => 0xe558,
            'chống nước|nước|dưỡng ẩm|độ ẩm|ẩm|dung tích|lít|ml' => 0xe798,
            'làm mát|lạnh|đông đá|điều hoà' => 0xeb3b,
            'nhiệt độ|độ c|°c|nóng|giữ nhiệt' => 0xf076,
            'giờ|phút|giây|thời gian|thời lượng' => 0xe8b5,
            'tai nghe' => 0xf01f,
            'loa|âm thanh|âm lượng|âm bass' => 0xe050,
            'camera|chụp ảnh|quay video|ống kính' => 0xe412,
            'wifi|wi-fi|mạng không dây' => 0xe63e,
            'bluetooth' => 0xe1a7,
            'ram|chip|cpu|vi xử lý|bộ xử lý|hiệu năng|card đồ hoạ|gpu' => 0xe322,
            'ssd|bộ nhớ|lưu trữ|gb|tb' => 0xe1c2,
            'thảo dược|thiên nhiên|tự nhiên|hữu cơ|nguyên liệu sạch|thực vật' => 0xea35,
            'vệ sinh|làm sạch|lau chùi|rửa' => 0xf0ff,
            'không khí|lọc bụi|thoáng khí' => 0xefd8,
            'da|serum|giọt|kem|toner|tẩy trang|mỹ phẩm|làm đẹp|dưỡng|mụn' => 0xeb4c,
            'an toàn|bảo vệ' => 0xe1d5,
            'tiết kiệm' => 0xe2eb,
            'gia đình' => 0xf1a2,
            'áo|quần|váy|đầm|form|mặc' => 0xf19e,
            'chất liệu|vải|cotton|len|lụa|da thật|cao su|foam|lưới|kim loại|nhôm|gỗ|nhựa|thép|kính' => 0xe421,
            'màu|phối' => 0xe40a,
            'nấu|bếp|chiên|nướng|món ăn|hương vị|ăn' => 0xe56c,
            'tốc độ|nhanh|mạnh mẽ' => 0xe9e4,
            'bảo mật|khoá|vân tay|mật khẩu' => 0xe897,
            'chạy bộ|thể thao|luyện tập|tập luyện|gym' => 0xeb43,
            'học|sinh viên|học sinh' => 0xe80c,
            'văn phòng|công việc|làm việc' => 0xe8f9,
            'quà|tặng' => 0xe8f6,
            'phụ kiện|đi kèm|hộp' => 0xe1a1,
            'nâng cấp|lắp đặt|sửa chữa|lắp' => 0xe869,
            'chơi game|game' => 0xea28,
            'điều chỉnh|tuỳ chỉnh|tùy chỉnh|chế độ' => 0xe429,
            'cảm ứng|chạm' => 0xe913,
            'ánh sáng|đèn|độ sáng' => 0xe518,
        ];
        $normalize = static fn(string $value): string => class_exists('Normalizer') ? (Normalizer::normalize($value) ?: $value) : $value;
        $icons = [];
        $found = 0;
        foreach ($points as $point) {
            $value = $normalize(mb_strtolower($point['label'] . ' ' . $point['detail'], 'UTF-8'));
            $code = 0;
            foreach ($map as $words => $icon) {
                if (preg_match('/(?<![\p{L}\p{M}])(?:' . $words . ')(?![\p{L}\p{M}])/u', $value)) {
                    $code = $icon;
                    break;
                }
            }
            $found += $code ? 1 : 0;
            // Ý không có icon riêng: cảnh báo dùng dấu cấm hoặc chấm than, còn lại dấu tích tròn.
            $icons[] = mb_chr($code ?: (($point['caution'] ?? $warning) ? (preg_match('/không|tránh|cấm/u', $value) ? 0xe14b : 0xe001) : 0xe86c), 'UTF-8');
        }

        // Cả hàng chỉ một kiểu icon thì không thêm thông tin gì, giữ dấu tích như cũ.
        return $found * 2 >= count($points) && count(array_unique($icons)) >= min(2, count($icons)) ? $icons : [];
    }

    /** Khoảng cách từ tâm icon xuống đường chân chữ để icon căn giữa đúng dòng chữ. */
    private function image_icon_offset(string $icon, float $size): float
    {
        $box = imagettfbbox($size * 0.75, 0, $this->image_font('icon'), $icon);

        return $box ? -($box[1] + $box[7]) / 2 : $size * 0.4;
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
