<?php

require_once __DIR__ . '/blog-templates/base.php';

/**
 * Mẫu ảnh HTML cho bài blog: 12 catalog (phong cách) × 36 dạng nội dung, vẽ thành ảnh qua API render HTML.
 *
 * - Catalog: font, khung sườn, hoạ tiết. Mỗi catalog là một lớp trong includes/blog-templates/.
 * - Dạng nội dung: cấu trúc của ảnh (ảnh bìa, các bước, số liệu, so sánh...), chọn theo chữ AI soạn cho ảnh.
 * - Màu nhấn lấy theo ảnh minh hoạ của bài; ảnh không có màu rõ thì dùng màu mặc định của catalog.
 *
 * Dùng chung API render, đoạn script co chữ và cách nhúng font với mẫu ảnh sản phẩm (image-template-trait.php).
 */
trait SOCPostGenerationBlogTemplateTrait
{
    /**
     * @return array<string, array{name: string, class: string, file: string, fits: string}>
     */
    private function blog_template_catalogs(): array
    {
        return [
            'notebook' => ['name' => 'Sổ tay', 'class' => 'SPG_Blog_Catalog_Notebook', 'file' => 'notebook.php', 'fits' => 'Giáo dục, mẹo, đời sống'],
            'figures' => ['name' => 'Số liệu', 'class' => 'SPG_Blog_Catalog_Figures', 'file' => 'figures.php', 'fits' => 'Thống kê, tài chính, thị trường, so sánh'],
            'clinic' => ['name' => 'Y khoa', 'class' => 'SPG_Blog_Catalog_Clinic', 'file' => 'clinic.php', 'fits' => 'Sức khoẻ, y tế, dinh dưỡng, mẹ và bé'],
            'kitchen' => ['name' => 'Bếp nhà', 'class' => 'SPG_Blog_Catalog_Kitchen', 'file' => 'kitchen.php', 'fits' => 'Ẩm thực, đồ uống, công thức'],
            'journey' => ['name' => 'Hành trình', 'class' => 'SPG_Blog_Catalog_Journey', 'file' => 'journey.php', 'fits' => 'Du lịch, địa điểm, lịch sử'],
            'news' => ['name' => 'Tin nhanh', 'class' => 'SPG_Blog_Catalog_News', 'file' => 'news.php', 'fits' => 'Tin tức, xu hướng, sự kiện'],
            'swiss' => ['name' => 'Lưới Thụy Sĩ', 'class' => 'SPG_Blog_Catalog_Swiss', 'file' => 'swiss.php', 'fits' => 'Công nghệ, thiết kế, kinh doanh'],
            'pastel' => ['name' => 'Pastel mềm', 'class' => 'SPG_Blog_Catalog_Pastel', 'file' => 'pastel.php', 'fits' => 'Làm đẹp, mẹ và bé, thú cưng, phong cách sống'],
            'blueprint' => ['name' => 'Bản vẽ', 'class' => 'SPG_Blog_Catalog_Blueprint', 'file' => 'blueprint.php', 'fits' => 'DIY, sửa chữa, xây dựng, nội thất'],
            'chalk' => ['name' => 'Bảng phấn', 'class' => 'SPG_Blog_Catalog_Chalk', 'file' => 'chalk.php', 'fits' => 'Kiến thức, kỹ năng, học tập'],
            'corporate' => ['name' => 'Doanh nghiệp', 'class' => 'SPG_Blog_Catalog_Corporate', 'file' => 'corporate.php', 'fits' => 'Pháp luật, thủ tục, dịch vụ B2B'],
            'energy' => ['name' => 'Năng lượng', 'class' => 'SPG_Blog_Catalog_Energy', 'file' => 'energy.php', 'fits' => 'Thể thao, ô tô, xe máy, gaming'],
        ];
    }

    /** 36 dạng nội dung cho ảnh blog. */
    private function blog_template_forms(): array
    {
        return [
            'cover' => 'Ảnh bìa bài', 'takeaways' => 'Tóm tắt ý chính', 'definition' => 'Định nghĩa', 'contents' => 'Bài gồm những phần',
            'topn' => 'Top N, xếp hạng', 'benefits' => 'Lợi ích', 'tips' => 'Mẹo hay', 'checklist' => 'Checklist chuẩn bị', 'types' => 'Các loại',
            'steps' => 'Các bước', 'flow' => 'Sơ đồ quy trình', 'timeline' => 'Mốc thời gian', 'schedule' => 'Lộ trình theo ngày', 'recipe' => 'Công thức',
            'versus' => 'So sánh A với B', 'matrix' => 'So sánh nhiều lựa chọn', 'proscons' => 'Ưu và nhược điểm', 'dosdonts' => 'Nên và không nên',
            'beforeafter' => 'Trước và sau', 'decision' => 'Cây quyết định',
            'bigstat' => 'Một con số nổi bật', 'stats' => 'Bộ thống kê', 'chart' => 'Biểu đồ', 'pricetable' => 'Bảng giá',
            'myths' => 'Lầm tưởng và sự thật', 'warning' => 'Cảnh báo', 'signs' => 'Dấu hiệu nhận biết', 'causes' => 'Nguyên nhân và hậu quả', 'mistakes' => 'Lỗi thường gặp',
            'quote' => 'Trích dẫn', 'faq' => 'Hỏi đáp', 'review' => 'Nhận xét người dùng',
            'conclusion' => 'Kết luận', 'cta' => 'Kêu gọi hành động', 'cheatsheet' => 'Bảng tra cứu nhanh', 'places' => 'Danh sách địa điểm',
        ];
    }

    private function blog_catalog(string $key): ?SPG_Blog_Catalog
    {
        $info = $this->blog_template_catalogs()[$key] ?? null;
        if (!$info) {
            return null;
        }
        require_once __DIR__ . '/blog-templates/' . $info['file'];

        return class_exists($info['class']) ? new $info['class']() : null;
    }

    /**
     * Sắc độ chính của ảnh minh hoạ: màu đủ đậm đà và chiếm nhiều diện tích. Ảnh không có màu rõ thì s = 0.
     *
     * @return array{0: float, 1: float} [h 0-360, s 0-1]
     */
    private function blog_photo_hue(?Imagick $photo): array
    {
        if (!$photo) {
            return [0.0, 0.0];
        }
        try {
            $part = clone $photo;
            $part->thumbnailImage(140, 0);
            $part->quantizeImage(10, Imagick::COLORSPACE_RGB, 0, false, false);
            $best = 0.0;
            $pick = [0.0, 0.0];
            foreach ($part->getImageHistogram() as $pixel) {
                $c = $pixel->getColor();
                [$h, $s, $l] = $this->tpl_hsl([$c['r'], $c['g'], $c['b']]);
                if ($l < 0.18 || $l > 0.86) {
                    continue;
                }
                $score = $s * $s * sqrt($pixel->getColorCount());
                if ($s > 0.18 && $score > $best) {
                    [$best, $pick] = [$score, [$h, $s]];
                }
            }

            return $pick;
        } catch (Throwable) {
            return [0.0, 0.0];
        }
    }

    /** Sắc của ảnh; catalog dùng một màu cho cả bài thì giữ sắc của ảnh dựng đầu tiên (tạo lại toàn bộ ảnh thì chọn lại). */
    private function blog_post_hue(string $catalog_key, ?Imagick $photo, int $post_id): array
    {
        $hue = $this->blog_photo_hue($photo);
        if (!$post_id || !$this->blog_catalog($catalog_key)?->one_color()) {
            return $hue;
        }
        // Nhiều ảnh của bài có thể dựng cùng lúc: khoá để chỉ một ảnh được chọn màu, và đọc lại dữ liệu mới nhất.
        global $wpdb;
        $lock = 'pg_blog_hue_' . $wpdb->prefix . $post_id;
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock));
        wp_cache_delete($post_id, 'post_meta');
        $round = (int) get_post_meta($post_id, 'pg_image_round', true);
        $kept = get_post_meta($post_id, 'pg_blog_hue', true);
        if (is_array($kept) && ($kept['round'] ?? null) === $round && is_array($kept['hue'] ?? null)) {
            $hue = $kept['hue'];
        } else {
            update_post_meta($post_id, 'pg_blog_hue', ['round' => $round, 'hue' => $hue]);
        }
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));

        return $hue;
    }

    /** Ảnh minh hoạ thu nhỏ thành data URI (JPEG) để gửi kèm HTML, giữ thân yêu cầu dưới giới hạn của API. */
    private function blog_photo_uri(?Imagick $photo, int $max = 1400): string
    {
        if (!$photo) {
            return '';
        }
        $copy = clone $photo;
        if ($copy->getImageWidth() > $max || $copy->getImageHeight() > $max) {
            $copy->thumbnailImage($max, $max, true);
        }

        return $this->image_template_jpeg($copy, 84);
    }

    /**
     * Kiểu nền của ảnh: kiểu được chỉ định nếu catalog có, không thì chọn cố định theo dạng và tiêu đề
     * (cùng nội dung luôn ra cùng kiểu, các ảnh khác nhau trong bài xen kẽ sáng, màu, tối).
     * $allowed: các kiểu nền khách cho phép (theo prompt màu); rỗng là không giới hạn.
     */
    private function blog_template_mode(SPG_Blog_Catalog $catalog, string $mode, string $seed, array $allowed = []): string
    {
        $modes = $catalog->modes();
        if ($allowed) {
            $modes = array_values(array_intersect($modes, $allowed)) ?: [$modes[0]];
        }
        if (in_array($mode, $modes, true)) {
            return $mode;
        }

        return $modes[crc32($seed) % count($modes)];
    }

    // ─── Icon Lucide ───────────────────────────────────────────────────────────

    /**
     * Danh sách icon cho AI chọn khi soạn chữ ảnh: mỗi dòng "tên: nghĩa". AI chỉ được dùng tên trong danh sách;
     * không có icon đúng nghĩa thì để trống.
     */
    private function blog_icon_menu(): string
    {
        $lines = [];
        foreach (SPG_Blog_Catalog::lucide() as $name => [$meaning]) {
            $lines[] = $name . ': ' . $meaning;
        }

        return implode("\n", $lines);
    }

    /** Giữ icon AI chọn nếu có trong bộ, không thì bỏ (mẫu tự dùng dấu mặc định). */
    private function blog_clean_icons(array $d): array
    {
        $set = SPG_Blog_Catalog::lucide();
        foreach ((array) ($d['items'] ?? []) as $i => $item) {
            if (is_array($item)) {
                $name = strtolower(trim((string) ($item['icon'] ?? '')));
                $d['items'][$i]['icon'] = isset($set[$name]) ? $name : '';
            }
        }

        return $this->blog_vary_icons($d, $set);
    }

    /** Icon trùng trong một ảnh: mục đúng nghĩa giữ icon, mục còn lại đổi sang icon chưa dùng có nghĩa nằm trong tên mục. Không có thì để nguyên. */
    private function blog_vary_icons(array $d, array $set): array
    {
        $icons = array_filter(array_map(static fn($item): string => is_array($item) ? (string) ($item['icon'] ?? '') : '', (array) ($d['items'] ?? [])), 'strlen');
        // Độ dài cụm nghĩa dài nhất của icon có trong tên mục; 0 là không khớp.
        $match = static function (string $icon, string $label) use ($set): int {
            $best = 0;
            foreach (explode(',', mb_strtolower($set[$icon][0])) as $phrase) {
                $phrase = trim($phrase);
                if ($phrase !== '' && preg_match('/(?<![\p{L}\p{M}\d])' . preg_quote($phrase, '/') . '(?![\p{L}\p{M}\d])/u', mb_strtolower($label))) {
                    $best = max($best, mb_strlen($phrase));
                }
            }

            return $best;
        };
        foreach (array_keys(array_filter(array_count_values($icons), static fn(int $n): bool => $n > 1)) as $name) {
            $same = array_keys($icons, $name, true);
            usort($same, static fn($a, $b): int => $match($name, (string) $d['items'][$b]['label']) <=> $match($name, (string) $d['items'][$a]['label']) ?: $a <=> $b);
            foreach (array_slice($same, 1) as $i) {
                [$pick, $score] = ['', 0];
                foreach (array_keys(array_diff_key($set, array_flip($icons))) as $other) {
                    $value = $match((string) $other, (string) $d['items'][$i]['label']);
                    if ($value > $score) {
                        [$pick, $score] = [(string) $other, $value];
                    }
                }
                if ($pick !== '') {
                    $icons[$i] = $d['items'][$i]['icon'] = $pick;
                }
            }
        }

        return $d;
    }

    // ─── Màu khách quy định trong prompt ──────────────────────────────────────

    /** Prompt ảnh có nhắc màu không: chỉ khi có mới gọi AI. */
    private function blog_prompt_mentions_color(string $text): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{M}])(màu|gam|tông|pastel|nền|hồng|xanh|đỏ|vàng|cam|tím|nâu|đen|trắng|kem|ngà|be|ghi|xám|bạc|đồng|neon|color|colou?r)(?![\p{L}\p{M}])|#[0-9a-f]{6}\b/iu', $text);
    }

    /**
     * Bộ màu khách quy định trong prompt bối cảnh ảnh của cấu hình (gồm cấu hình riêng theo danh mục của bài).
     * Gọi AI một lần cho mỗi nội dung prompt và lưu vào cấu hình đối tác; prompt đổi thì tự đọc lại.
     * Prompt không nói về màu thì trả về mảng rỗng: màu lấy theo ảnh như thường.
     *
     * @return array{modes?: string[], light_bg?: string, tint_bg?: string, dark_bg?: string, accent?: string, ink?: string}
     */
    private function blog_brand_palette(int $partner_id, int $post_id = 0): array
    {
        if ($partner_id <= 0) {
            return [];
        }
        $text = trim(implode("\n", array_filter([
            (string) $this->get_scoped_image_setting('pg_prompt_system_image', $partner_id, 'post', $post_id ?: null),
            (string) $this->get_scoped_image_setting('pg_prompt_image', $partner_id, 'post', $post_id ?: null),
        ])));
        if ($text === '' || !$this->blog_prompt_mentions_color($text)) {
            return [];
        }
        $key = md5('v1|' . $text);
        $lock = 'pg_blog_brand_' . $partner_id . '_' . substr($key, 0, 8);
        for ($wait = 0; ; $wait++) {
            wp_cache_delete($partner_id, 'post_meta');
            $saved = (array) get_post_meta($partner_id, 'pg_blog_brand_palettes', true);
            if (isset($saved[$key]) && is_array($saved[$key])) {
                return $saved[$key];
            }
            if (!get_transient($lock) || $wait >= 20) {
                break;
            }
            sleep(3);
        }
        set_transient($lock, 1, 2 * MINUTE_IN_SECONDS);
        $brand = $this->blog_brand_from_text($text, $partner_id);
        // Giữ tối đa 12 bộ màu gần nhất (mỗi danh mục có thể có prompt riêng).
        $saved = array_slice(array_filter($saved, 'is_array'), -11, null, true);
        $saved[$key] = $brand;
        update_post_meta($partner_id, 'pg_blog_brand_palettes', $saved);
        delete_transient($lock);

        return $brand;
    }

    /** Gọi AI đọc yêu cầu màu trong prompt, trả về bộ màu đã kiểm tra độ tương phản. */
    private function blog_brand_from_text(string $text, int $partner_id = 0): array
    {
        $system = <<<'SYSTEM'
        Bạn là nhà thiết kế đồ hoạ. Đọc yêu cầu tạo ảnh của khách và rút ra bảng màu khách muốn cho ảnh infographic (nền, chữ, màu nhấn).

        Quy tắc:
        - Chỉ dựa vào màu sắc, tông màu, cảm giác mà yêu cầu nêu. Yêu cầu không nói gì về màu thì trả về {"has_colors": false}.
        - modes: các kiểu nền hợp với yêu cầu, chọn trong "light" (nền rất sáng), "tint" (nền màu nhạt), "dark" (nền tối). Chỉ đưa "dark" khi yêu cầu nói tới tông tối, đậm, sang trọng tối màu hoặc không cấm; yêu cầu nhẹ nhàng, pastel, sáng sủa thì không có "dark".
        - light_bg: màu nền rất sáng đúng tông khách nêu (ví dụ trắng ngà, kem trắng).
        - tint_bg: màu nền nhạt nhưng nhìn là thấy ngay màu chủ đạo khách nêu, đậm màu hơn hẳn light_bg (ví dụ hồng phấn), không phải kem hay trắng.
        - dark_bg: màu nền tối cùng tông, hoặc chuỗi rỗng nếu không có "dark".
        - accent: màu nhấn chính, đúng màu chủ đạo khách nêu, đủ đậm để nhận ra màu.
        - accent_deep: bản đậm của màu nhấn, cùng họ màu với accent, dùng cho con số và chữ lớn trên light_bg và tint_bg nên phải đọc rõ, vẫn giữ được sắc màu (ví dụ tông hồng thì hồng mận hoặc hồng đất đậm, không phải nâu xám, không phải đỏ tươi).
        - ink: màu chữ chính đọc rõ trên light_bg và tint_bg, cùng tông ấm hay lạnh với bảng màu (ví dụ nâu socola đậm cho tông hồng kem), không dùng màu nhạt.
        - Mã màu dạng #RRGGBB. Chỉ trả về JSON, không giải thích:
        {"has_colors": true, "modes": ["light", "tint"], "light_bg": "#RRGGBB", "tint_bg": "#RRGGBB", "dark_bg": "", "accent": "#RRGGBB", "accent_deep": "#RRGGBB", "ink": "#RRGGBB"}
        SYSTEM;
        $gemini = new SOCGemini();
        $api_key = $partner_id > 0 ? $this->getApiKeyContent($partner_id) : '';
        if ($api_key) {
            $gemini->setDefaultAPIKey($api_key);
        }
        $response = $gemini->generate_content_AI(["Yêu cầu tạo ảnh của khách:\n" . mb_substr($text, 0, 4000)], [], [], $system);
        $json = is_string($response) && $this->is_valid_response($response) ? $this->handle_gemini_json($response) : null;
        if (!is_array($json) || empty($json['has_colors'])) {
            return [];
        }

        return $this->blog_brand_sanitize($json);
    }

    /**
     * Làm sạch bộ màu AI trả về và bảo đảm đọc được: chữ chính tương phản ít nhất 7:1 với nền sáng và nền màu,
     * chữ phụ ít nhất 4,5:1; chưa đạt thì tự làm đậm (hoặc làm sáng với nền tối) cho tới khi đạt.
     */
    private function blog_brand_sanitize(array $json): array
    {
        $hex = static fn($v): string => is_string($v) && preg_match('/^#?([0-9a-f]{6})$/i', trim($v), $m) ? '#' . strtoupper($m[1]) : '';
        $rgb = static fn(string $h): array => array_map('hexdec', str_split(ltrim($h, '#'), 2));
        $out = static fn(array $c): string => sprintf('#%02X%02X%02X', ...array_map(static fn($v) => max(0, min(255, (int) round($v))), $c));
        $mix = static fn(array $a, array $b, float $t): array => [$a[0] + ($b[0] - $a[0]) * $t, $a[1] + ($b[1] - $a[1]) * $t, $a[2] + ($b[2] - $a[2]) * $t];
        // Đẩy màu chữ về phía $to (đen hoặc trắng) cho tới khi đủ tương phản với mọi nền.
        $fix = function (array $ink, array $bgs, float $need, array $to) use ($mix): array {
            for ($i = 0; $i < 20; $i++) {
                $ok = true;
                foreach ($bgs as $bg) {
                    $ok = $ok && $this->tpl_contrast($ink, $bg) >= $need;
                }
                if ($ok) {
                    break;
                }
                $ink = $mix($ink, $to, 0.15);
            }

            return $ink;
        };

        $modes = array_values(array_intersect(['light', 'tint', 'dark'], array_map('strval', (array) ($json['modes'] ?? []))));
        $light = $hex($json['light_bg'] ?? '');
        $tint = $hex($json['tint_bg'] ?? '');
        $dark = $hex($json['dark_bg'] ?? '');
        $accent = $hex($json['accent'] ?? '');
        $ink = $hex($json['ink'] ?? '') ?: '#2B2430';
        // Nền sáng phải thật sáng, nền tối phải thật tối; sai thì bỏ kiểu nền đó.
        if ($light !== '' && $this->tpl_luminance($rgb($light)) < 0.6) {
            $light = '';
        }
        if ($tint !== '' && $this->tpl_luminance($rgb($tint)) < 0.35) {
            $tint = '';
        }
        if ($dark !== '' && $this->tpl_luminance($rgb($dark)) > 0.06) {
            $dark = '';
        }
        // Nền màu phải khác hẳn nền sáng: chưa đủ thì pha dần màu nhấn vào cho tới khi nhìn rõ màu.
        if ($tint !== '' && $accent !== '') {
            $t = $rgb($tint);
            $base = $this->tpl_luminance($light !== '' ? $rgb($light) : [255, 255, 255]);
            for ($i = 0; $i < 6 && $base - $this->tpl_luminance($t) < 0.1 && $this->tpl_luminance($t) > 0.45; $i++) {
                $t = $mix($t, $rgb($accent), 0.3);
            }
            $tint = $out($t);
        }
        $modes = array_values(array_filter($modes ?: ['light', 'tint'], static fn($m) => ['light' => $light, 'tint' => $tint, 'dark' => $dark][$m] !== '' || $m === 'light'));
        $bgs = array_map($rgb, array_filter([$light, $tint]));
        $ink_rgb = $fix($rgb($ink), $bgs ?: [[255, 255, 255]], 7.0, [0, 0, 0]);
        $brand = ['modes' => $modes ?: ['light'], 'accent' => $accent, 'ink' => $out($ink_rgb)];
        // Màu nhấn dùng cho chữ lớn (con số, tiêu đề cột, thanh): giữ đúng màu khách chọn, chỉ làm sẫm vừa đủ đọc (3,2:1, chuẩn chữ lớn).
        // Ưu tiên bản đậm AI chọn; chưa đủ đọc thì giảm độ sáng nhưng giữ sắc và độ tươi (không pha đen để khỏi ra màu xám).
        $deep = $hex($json['accent_deep'] ?? '') ?: $accent;
        if ($deep !== '') {
            [$ah, $as, $al] = $this->tpl_hsl($rgb($deep));
            $as = max($as, 0.45);
            $c = $rgb($deep);
            for ($i = 0; $i < 30 && array_filter($bgs ?: [[255, 255, 255]], fn($bg) => $this->tpl_contrast($c, $bg) < 3.2); $i++) {
                $al -= 0.02;
                $c = $this->blog_hsl_rgb($ah, $as, max(0.12, $al));
            }
            $brand['accent_text'] = $out($c);
        }
        foreach (['light_bg' => $light, 'tint_bg' => $tint, 'dark_bg' => $dark] as $name => $bg) {
            if ($bg === '') {
                continue;
            }
            $brand[$name] = $bg;
            if ($name === 'dark_bg') {
                // Chữ trên nền tối: trắng pha nhẹ màu nhấn.
                $light_ink = $fix($mix([255, 255, 255], $accent !== '' ? $rgb($accent) : [255, 255, 255], 0.08), [$rgb($bg)], 7.0, [255, 255, 255]);
                $brand['dark_ink'] = $out($light_ink);
                $brand['dark_muted'] = $out($fix($mix($light_ink, $rgb($bg), 0.3), [$rgb($bg)], 4.5, [255, 255, 255]));
                continue;
            }
            // Chữ phụ: màu chữ chính pha nhạt về phía nền, vẫn đủ 4,5:1.
            $brand[$name === 'light_bg' ? 'light_muted' : 'tint_muted'] = $out($fix($mix($ink_rgb, $rgb($bg), 0.32), [$rgb($bg)], 4.5, [0, 0, 0]));
        }

        return $brand;
    }

    /** HSL (h độ, s và l từ 0 đến 1) sang RGB 0-255. */
    private function blog_hsl_rgb(float $h, float $s, float $l): array
    {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [($r + $m) * 255, ($g + $m) * 255, ($b + $m) * 255];
    }

    /** Sắc độ dùng cho màu nhấn: màu nhấn của khách nếu có, không thì theo ảnh. */
    private function blog_brand_hue(array $brand, array $hue): array
    {
        if (($brand['accent'] ?? '') === '') {
            return $hue;
        }
        [$h, $s] = $this->tpl_hsl(array_map('hexdec', str_split(ltrim($brand['accent'], '#'), 2)));

        return $s >= 0.12 ? [$h, max($s, 0.3)] : $hue;
    }

    /** Ghi đè biến nền và chữ của catalog bằng màu khách quy định cho kiểu nền đang dùng. */
    private function blog_brand_vars(SPG_Blog_Catalog $catalog, array $brand, string $mode): array
    {
        $map = $catalog->brand_vars();
        $bg = $brand[$mode . '_bg'] ?? '';
        if ($bg === '') {
            return [];
        }
        $vars = [$map['bg'] => $bg];
        if ($mode === 'dark') {
            $vars[$map['ink']] = $brand['dark_ink'] ?? '#FFFFFF';
            $vars[$map['muted']] = $brand['dark_muted'] ?? 'rgba(255,255,255,.72)';
        } else {
            $vars[$map['ink']] = $brand['ink'] ?? '';
            $vars[$map['muted']] = $brand[$mode . '_muted'] ?? '';
        }
        if ($mode !== 'dark' && isset($map['accent']) && ($brand['accent_text'] ?? '') !== '') {
            $vars[$map['accent']] = $brand['accent_text'];
        }
        if (isset($map['ink_l']) && ($brand['ink'] ?? '') !== '') {
            $vars[$map['ink_l']] = $brand['ink'];
        }

        return array_filter($vars);
    }

    private function build_blog_template_html(string $catalog_key, string $form, array $d, array $hue, int $design_h = SPG_Blog_Catalog::H, string $mode = '', array $brand = []): string|WP_Error
    {
        $catalog = $this->blog_catalog($catalog_key);
        if (!$catalog || !$catalog->has($form)) {
            return new WP_Error('pg_blog_tpl_none', 'Catalog chưa có dạng ' . $form . '.');
        }
        $font = function (string $file, string $family): string {
            $path = dirname(__DIR__) . '/assets/fonts/web/' . $file . '.woff2';
            $blob = is_readable($path) ? (string) file_get_contents($path) : '';
            return "@font-face{font-family:'{$family}';src:url(data:font/woff2;base64," . base64_encode($blob) . ") format('woff2');font-weight:100 900;font-display:block}";
        };
        $catalog->branded = $brand !== [];
        $files = $catalog->fonts();
        $fonts = $font($files['title'], 'T') . $font($files['body'], 'B') . (isset($files['extra']) ? $font($files['extra'], 'X') : '');
        // Màu khách quy định trong prompt được ưu tiên hơn màu lấy từ ảnh: sắc độ nhấn, kiểu nền cho phép, nền và chữ.
        [$h, $s] = $this->blog_brand_hue($brand, $hue);
        $mode = $this->blog_template_mode($catalog, $mode, $form . '|' . ($d['title'] ?? ''), (array) ($brand['modes'] ?? []));
        $vars = '';
        foreach (array_merge($catalog->palette($h, $s, $mode), $this->blog_brand_vars($catalog, $brand, $mode)) as $name => $value) {
            $vars .= $name . ':' . $value . ';';
        }
        $markup = $catalog->render($form, $d, $this->blog_photo_place($form));
        $base = '*{box-sizing:border-box;margin:0;padding:0}'
            . '.stage{position:relative;width:' . SPG_Blog_Catalog::W . 'px;height:' . $design_h . 'px;overflow:hidden;font-family:var(--f-body);-webkit-font-smoothing:antialiased}'
            . '.zone{position:absolute;display:flex;flex-direction:column;justify-content:center}.fit{font-size:calc(var(--k)*10px);width:100%}'
            . '.ph{position:absolute;overflow:hidden}.ph img{display:block;width:100%;height:100%;object-fit:cover}'
            . '.lu{display:block;flex:none;overflow:visible}.label,.title,.detail,.num,.tag{overflow-wrap:normal}.brk .label,.brk .title,.brk .detail,.brk .num,.brk .tag{overflow-wrap:anywhere}.title,.sub{text-wrap:balance}.label,.detail{text-wrap:pretty}';

        return '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>' . $fonts
            . ":root{{$vars}--f-title:'T',sans-serif;--f-body:'B',sans-serif;--f-x:'X','T',sans-serif;--k:1}"
            . 'html,body{margin:0;padding:0;background:transparent}body{width:100vw;height:100vh;overflow:hidden}'
            . '.frame{width:' . SPG_Blog_Catalog::W . 'px;height:' . $design_h . 'px;transform-origin:0 0}'
            . $base . $catalog->css() . '</style></head><body><div class="frame" id="frame"><div class="stage cat-' . esc_attr($catalog_key) . ' form-' . esc_attr($form) . ' mode-' . esc_attr($mode) . ' ' . esc_attr($catalog->stage_class()) . '">'
            . $markup . '</div></div><script>' . $this->blog_template_script() . '</script></body></html>';
    }

    /**
     * Script dựng ảnh blog: co khung theo kích thước ảnh, phóng to khối nội dung còn thưa (bài ít mục), rồi co chữ tràn.
     * Chỉ phóng khối nội dung cao từ 300px và không chứa tiêu đề chính; tối đa 1,45 lần, dừng khi nội dung gần đầy khối.
     */
    private function blog_template_script(): string
    {
        $w = SPG_Blog_Catalog::W;

        return <<<JS
(function(){
var f=document.getElementById('frame'),sc=Math.min(window.innerWidth/{$w},window.innerHeight/f.offsetHeight);f.style.transform='scale('+sc+')';
function over(box,root){
  if(root.scrollHeight>box.clientHeight+2)return true;
  var bad=false;root.querySelectorAll('.label,.title,.detail,.num,.word,.srow,.tag').forEach(function(e){if(e.scrollWidth>e.clientWidth+2)bad=true;});
  return bad;
}
function fit(){
  document.querySelectorAll('[data-fit]').forEach(function(box){
    var root=box.querySelector('.fit')||box,k=1;
    if(box.clientHeight>=300&&!box.querySelector('.title')){
      // Vật xoay nghiêng (giấy note, mũi tên) nhô ra mép vài px là bình thường; chỉ coi là tràn ngang khi quá 40px.
      var wide=function(){return root.scrollWidth>box.clientWidth+40;};
      if(!wide()){
        while(k<1.45&&!over(box,root)&&!wide()&&root.scrollHeight<box.clientHeight*0.92){k+=0.03;root.style.setProperty('--k',k.toFixed(2));}
        while(k>1&&(over(box,root)||wide())){k-=0.03;root.style.setProperty('--k',k.toFixed(2));}
      }
    }
    while(over(box,root)&&k>0.5){k-=0.03;root.style.setProperty('--k',k.toFixed(2));}
    // Từ quá dài so với cột: không ngắt giữa từ mà co cả khối; co hết mức vẫn tràn mới cho ngắt từ.
    if(over(box,root))root.classList.add('brk');
  });
  document.body.setAttribute('data-ready','1');
}
(document.fonts&&document.fonts.ready?document.fonts.ready:Promise.resolve()).then(fit);
})();
JS;
    }

    /**
     * Vẽ một ảnh blog theo catalog và dạng nội dung.
     *
     * @param string $photo_blob Ảnh minh hoạ (bytes) hoặc chuỗi rỗng với dạng chỉ có chữ.
     * @param array|null $brand Bộ màu khách quy định; null là tự đọc từ prompt ảnh của cấu hình đối tác (và danh mục của $post_id).
     * @return array|WP_Error ['mimeType', 'data']
     */
    private function render_blog_template(string $catalog, string $form, array $d, string $photo_blob, int $width, int $height, int $partner_id = 0, string $mime = 'image/jpeg', string $mode = '', ?array $brand = null, int $post_id = 0): array|WP_Error
    {
        $photo = null;
        if ($photo_blob !== '' && class_exists('Imagick')) {
            try {
                $photo = new Imagick();
                $photo->readImageBlob($photo_blob);
            } catch (Throwable $error) {
                return new WP_Error('pg_blog_tpl_image', $error->getMessage());
            }
        }
        $d = $this->blog_clean_icons($d);
        $d['photo'] = $this->blog_photo_uri($photo);
        $html = $this->build_blog_template_html($catalog, $form, $d, $this->blog_post_hue($catalog, $photo, $post_id), (int) round(SPG_Blog_Catalog::W * $height / $width), $mode, $brand ?? $this->blog_brand_palette($partner_id, $post_id));
        if (is_wp_error($html)) {
            return $html;
        }

        return $this->render_image_html($html, $width, $height, $mime, $partner_id);
    }

    // ─── Dùng trong quy trình tạo ảnh bài viết (Kiểu ảnh "blog") ─────────────────
    // Bước chọn vị trí ảnh: AI trả thêm trường "blog" (dạng nội dung và chữ của ảnh).
    // Bước tạo ảnh: mọi dạng đều có ảnh minh hoạ do AI vẽ (không chữ) đúng chủ đề và từ khoá chính, rồi plugin dựng mẫu.

    /** Các dạng có sẵn chỗ cho ảnh trong bố cục (ảnh ngang 16:9). Dạng khác đặt ảnh vào ô dọc bên phải (ảnh 9:16). */
    private function blog_photo_forms(): array
    {
        return ['cover', 'takeaways', 'contents', 'topn', 'tips', 'steps', 'recipe', 'bigstat', 'pricetable', 'warning', 'signs', 'review', 'cta'];
    }

    /**
     * Chỗ đặt ảnh của một dạng: '' = bố cục đã có sẵn chỗ ảnh; 'side' = ô dọc bên phải (dạng danh sách dọc);
     * 'corner' = ảnh ngang nhỏ ở góc trên phải cạnh tiêu đề (dạng xếp ngang nhiều cột, cần giữ đủ bề rộng).
     */
    private function blog_photo_place(string $form): string
    {
        return match (true) {
            in_array($form, $this->blog_photo_forms(), true) => '',
            in_array($form, ['types', 'flow', 'timeline', 'schedule', 'places', 'stats'], true) => 'corner',
            default => 'side',
        };
    }

    /** Khổ ảnh AI vẽ theo chỗ đặt ảnh: ô dọc thì 9:16, còn lại 16:9. */
    private function blog_photo_ratio(string $form, string $catalog_key = ''): string
    {
        $tall = $this->blog_catalog($catalog_key)?->tall_forms() ?? [];

        return $this->blog_photo_place($form) === 'side' || in_array($form, $tall, true) ? '9:16' : '16:9';
    }

    /** Lời dặn cho AI vẽ ảnh minh hoạ blog: ảnh phải đúng tiêu đề bài và từ khoá chính, không chọn cảnh chung chung. */
    private function blog_photo_topic(int $post_id): string
    {
        $title = trim(wp_strip_all_tags((string) get_the_title($post_id)));
        $keyword = trim((string) get_post_meta($post_id, 'rank_math_focus_keyword', true));
        if ($keyword === '') {
            $keyword = trim((string) (array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true)))[0] ?? ''));
        }
        $keyword = trim(explode(',', $keyword)[0]);

        return implode("\n", array_filter([
            '## Bài viết chứa ảnh này',
            $title !== '' ? 'Tiêu đề bài: ' . $title : '',
            $keyword !== '' ? 'Từ khoá chính: ' . $keyword : '',
            '',
            '## Ảnh phải đúng chủ đề',
            '- Chủ thể của ảnh là đồ vật, con người, món ăn, nơi chốn hoặc khung cảnh tiêu biểu nhất của từ khoá chính, gắn với ý của phần Chủ đề ở trên. Người xem nhìn ảnh là đoán được bài nói về gì.',
            '- Không chọn cảnh chung chung dùng được cho bài nào cũng được (bàn làm việc, cây xanh, người cười, nền trừu tượng), trừ khi từ khoá chính đúng là như vậy.',
            '- Ảnh có một chủ thể rõ ràng, đặt gần giữa ảnh, quanh chủ thể có khoảng thở, vì ảnh có thể bị cắt bớt mép khi đặt vào mẫu.',
            '',
            '## Ảnh không có chữ',
            '- Đây là ảnh minh hoạ đặt trong một mẫu đã có sẵn tiêu đề và các ý. Không vẽ chữ, số, tiêu đề, nhãn hay biểu tượng giao diện ở bất kỳ đâu. Yêu cầu nào khác nhắc tới tiêu đề, ý hoặc chữ trên ảnh là dành cho mẫu, không áp dụng cho ảnh này.',
            '- Giấy tờ, sổ, bao bì, nhãn chai để trống. Màn hình điện thoại, máy tính tắt hoặc chỉ hiện mảng màu mờ. Sách mở thì trang chữ mờ ngoài vùng nét.',
            '- Chủ đề về giấy tờ, hồ sơ, hợp đồng, hoá đơn, giấy phép, thẻ căn cước, bằng cấp: không vẽ mặt giấy, mặt thẻ hay biểu mẫu. Thay bằng kẹp hồ sơ hoặc bìa cứng đóng kín màu trơn, chồng hồ sơ nhìn từ cạnh, phong bì trơn, bút, con dấu gỗ nhìn từ bên hông. Không vẽ quốc huy, con dấu đã đóng, ảnh chân dung trên thẻ.',
        ], static fn($line) => $line !== null));
    }

    /** Trường dữ liệu của từng dạng, viết cho AI đọc. */
    private function blog_form_specs(): array
    {
        $items = static fn(string $fields, string $count): string => "items: {$count} mục, mỗi mục {" . $fields . '}';

        return [
            'cover' => 'title (tiêu đề bài), sub (1 câu giới thiệu)',
            'takeaways' => 'title, ' . $items('label', '3-5'),
            'definition' => 'term (thuật ngữ, 1-4 từ), title, sub (định nghĩa 1-2 câu), ' . $items('label', '2-3'),
            'contents' => 'title, ' . $items('label', '3-6'),
            'topn' => 'title, ' . $items('label (tên), detail', '3-5') . ', xếp theo thứ hạng',
            'benefits' => 'title, ' . $items('label, detail, icon', '3-6'),
            'tips' => 'title, ' . $items('label, detail, icon', '3-5'),
            'checklist' => 'title, ' . $items('label', '4-8'),
            'types' => 'title, ' . $items('label (tên loại), detail, icon', '2-4'),
            'steps' => 'title, ' . $items('label, detail', '3-5') . ', đúng thứ tự thực hiện',
            'flow' => 'title, ' . $items('label, detail', '3-5') . ', đúng thứ tự',
            'timeline' => 'title, ' . $items('value (năm hoặc mốc), label, detail', '3-6'),
            'schedule' => 'title, ' . $items('value (ví dụ Tuần 1, Ngày 2, 7:00), label, detail', '3-7'),
            'recipe' => 'title, ingredients (3-6 nguyên liệu kèm định lượng), ' . $items('label (bước làm)', '3-5'),
            'versus' => 'title, cols (đúng 2 tên bên được so sánh), rows (3-5 dòng, mỗi dòng [tiêu chí, giá trị bên 1, giá trị bên 2]; mỗi giá trị là cụm ngắn tối đa 36 ký tự, không viết cả câu)',
            'matrix' => 'title, cols (2-4 lựa chọn), rows (3-5 dòng, mỗi dòng [tiêu chí, giá trị từng lựa chọn]); giá trị chỉ có hoặc không thì viết "có" hoặc "không"',
            'proscons' => 'title, left {label: "Ưu điểm", items: 2-4 ý}, right {label: "Nhược điểm", items: 2-4 ý}',
            'dosdonts' => 'title, left {label: nhãn cột tích cực, items: 2-4 ý}, right {label: nhãn cột ngược lại, items: 2-4 ý}; nhãn đặt theo quy tắc nhãn hai cột bên dưới',
            'beforeafter' => 'title, left {label: "Trước", items: 2-4 ý}, right {label: "Sau", items: 2-4 ý}',
            'decision' => 'title, question (câu hỏi để chọn), ' . $items('label (câu trả lời), detail (lời khuyên)', '2-3'),
            'bigstat' => 'value (chỉ con số), unit (đơn vị, ví dụ %), label (con số nói về điều gì), source (nguồn nếu bài có nêu, không thì để trống)',
            'stats' => 'title, ' . $items('value (con số kèm đơn vị), label (con số nói về điều gì), icon', '2-4'),
            'chart' => 'title, unit (đơn vị chung, ví dụ %), ' . $items('label, value (chỉ con số)', '3-6'),
            'pricetable' => 'title, ' . $items('label (dịch vụ hoặc sản phẩm), detail, value (giá)', '3-6'),
            'myths' => 'title, pairs (2-4 cặp [lầm tưởng, sự thật])',
            'warning' => 'title, ' . $items('label, detail', '3-5'),
            'signs' => 'title, ' . $items('label, detail', '4-6'),
            'causes' => 'title, ' . $items('label (nguyên nhân)', '3-5') . ', label (hậu quả chung), sub (giải thích ngắn hậu quả)',
            'mistakes' => 'title, pairs (2-4 cặp [lỗi sai, cách làm đúng])',
            'quote' => 'quote {text: câu trích nguyên văn, by: người nói, role: chức danh}',
            'faq' => 'title, ' . $items('label (câu hỏi), detail (câu trả lời), icon', '2-4'),
            'review' => 'rating (số sao 1-5 nếu bài nêu, không thì 5), quote {text, by, role}',
            'conclusion' => 'title, sub (1 câu kết luận), ' . $items('label', '2-4'),
            'cta' => 'title, sub, action (chữ trên nút, 2-5 từ), contact (hotline hoặc địa chỉ nếu bài có nêu, không thì để trống)',
            'cheatsheet' => 'title, ' . $items('value (giá trị cần tra, ngắn), label', '4-12'),
            'places' => 'title, ' . $items('label (tên địa điểm), detail, value (khu vực)', '3-6'),
        ];
    }

    /** Phần yêu cầu thêm vào bước chọn vị trí ảnh: AI chọn dạng ảnh blog và soạn chữ cho ảnh. */
    private function blog_position_rules(): string
    {
        $forms = $this->blog_template_forms();
        $lines = [];
        foreach ($this->blog_form_specs() as $key => $spec) {
            $lines[] = "- {$key} ({$forms[$key]}): {$spec}";
        }
        $specs = implode("\n", $lines);
        $icons = $this->blog_icon_menu();

        return <<<RULES
        **TRƯỜNG blog** (ảnh minh hoạ do plugin dựng theo mẫu, viết sau cùng):
        Mỗi ảnh chọn 1 dạng (form) hợp nhất với đoạn nội dung của ảnh đó, rồi điền chữ theo đúng trường của dạng đó.
        Dạng và trường:
        {$specs}

        Quy tắc chọn dạng:
        - Chọn theo cấu trúc thật của đoạn nội dung: có các bước thì steps hoặc flow, có so sánh thì versus hoặc matrix, có con số thì bigstat, stats hoặc chart, có câu hỏi thì faq...
        - Các ảnh trong bài dùng các dạng khác nhau, không lặp lại một dạng.
        - cover chỉ dùng cho ảnh đầu tiên và khi đoạn đó là phần mở bài.
        - quote và review chỉ dùng khi bài có câu nói nguyên văn của một người có tên. cta chỉ dùng cho đoạn cuối bài có lời mời liên hệ hoặc mua hàng.
        - bigstat, stats, chart chỉ dùng khi bài có con số thật.

        Quy tắc viết chữ:
        - Chỉ dùng thông tin có trong nội dung bài. Không bịa tên người, con số, giá, nguồn, số điện thoại.
        - Chỉ dùng từ ngữ có trong bài (được thêm từ nối như và, với, cho, khi). Chép đúng chữ và dấu thanh, đúng con số và đơn vị. Chữ có từ không có trong bài sẽ bị bỏ khỏi ảnh.
        - Ngắn gọn để in lên ảnh: title tối đa 60 ký tự; label tối đa 40 ký tự; detail tối đa 70 ký tự; sub tối đa 140 ký tự.
        - Chỉ viết hoa chữ cái đầu câu và tên riêng. Không emoji, không dấu chấm cuối label.
        - Nhãn hai cột của dosdonts phải đúng nghĩa với các ý bên dưới, đọc liền nhãn với từng ý phải thành câu có nghĩa. Mỗi nhãn tối đa 26 ký tự, hai nhãn cùng kiểu diễn đạt:
          - Lời khuyên về việc làm (ý bắt đầu bằng động từ): "Nên" / "Không nên".
          - Điều kiện, đối tượng: "Đủ điều kiện" / "Không đủ điều kiện", "Được đăng ký" / "Không được đăng ký", "Phù hợp với" / "Không phù hợp với".
          - Dấu hiệu, chất lượng: "Bình thường" / "Bất thường", "Hàng thật" / "Hàng giả".
          - Khi nào chọn từng phương án: "Nên chọn A khi" / "Nên chọn B khi" (thay A, B bằng tên thật).
          Mỗi cột có ít nhất 2 ý, không để ý trống. Không đủ 2 ý mỗi cột thì chọn dạng khác, ví dụ tips hoặc checklist.
        - Trường không dùng thì bỏ đi. Không thêm trường lạ.
        - "form" chỉ được là đúng một tên trong danh sách dạng ở trên (viết thường, không dấu). Không tự đặt tên dạng mới; nội dung kiểu quy tắc, lưu ý thì dùng tips hoặc warning.
        - icon: chỉ dùng đúng tên trong danh sách dưới đây, chọn icon đúng nghĩa với từng mục; không có icon đúng nghĩa thì để trống "". Trong một ảnh, mỗi mục một icon khác nhau, không lặp lại icon.

        Danh sách icon (tên: nghĩa):
        {$icons}
        RULES;
    }

    /**
     * Làm sạch chữ AI soạn cho ảnh blog. Thiếu chữ chính của dạng thì chuyển sang dạng bìa; không có cả tiêu đề thì trả về null (ảnh dùng kiểu không chữ).
     *
     * @return array{form: string, d: array}|null
     */
    private function blog_clean_data($raw, string $caption = ''): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        // Tiêu đề bị bỏ ở bước soát chữ: lấy tiêu đề ngắn từ caption.
        if (trim((string) ($raw['title'] ?? '')) === '' && $caption !== '' && !in_array($raw['form'] ?? '', ['bigstat', 'quote', 'review'], true)) {
            $raw['title'] = $this->short_image_title($caption);
        }
        $form = $this->blog_form_name($raw);
        if ($form === '') {
            return null;
        }
        $str = static fn($v, int $max = 200): string => is_scalar($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $v))), 0, $max) : '';
        $list = static fn($v, int $max): array => array_slice(array_values(array_filter(array_map(static fn($x) => $str($x, 90), (array) $v), 'strlen')), 0, $max);

        $d = [];
        foreach (['title' => 90, 'sub' => 200, 'term' => 40, 'question' => 120, 'value' => 16, 'unit' => 12, 'label' => 120, 'source' => 90, 'action' => 40, 'contact' => 60] as $key => $max) {
            $value = $str($raw[$key] ?? '', $max);
            if ($value !== '') {
                $d[$key] = $value;
            }
        }
        $d['items'] = [];
        foreach (array_slice(array_values((array) ($raw['items'] ?? [])), 0, 12) as $item) {
            $item = is_array($item) ? $item : ['label' => $item];
            $row = ['label' => $str($item['label'] ?? '', 90), 'detail' => $str($item['detail'] ?? '', 120), 'value' => $str($item['value'] ?? '', 30), 'icon' => $str($item['icon'] ?? '', 40)];
            if ($form === 'chart') {
                // Biểu đồ cần con số: "35%" thành "35". Giữ cách viết của AI ("1,5") và khoảng giá trị ("8 - 10" thành "8–10").
                $row['value'] = preg_match('/\d+(?:[.,]\d+)*(?:\s*[-–]\s*\d+(?:[.,]\d+)*)?/u', $row['value'], $m) ? (string) preg_replace('/\s*[-–]\s*/u', '–', $m[0]) : '';
                if ($row['value'] === '') {
                    continue;
                }
            }
            if ($row['label'] !== '' || $row['value'] !== '') {
                $d['items'][] = $row;
            }
        }
        if ($form === 'bigstat' && isset($d['value']) && !preg_match('/\d/', $d['value'])) {
            unset($d['value']);
        }
        $d['ingredients'] = $list($raw['ingredients'] ?? [], 6);
        $d['cols'] = $list($raw['cols'] ?? [], $form === 'versus' ? 2 : 4);
        $d['rows'] = [];
        foreach (array_slice((array) ($raw['rows'] ?? []), 0, 6) as $row) {
            $cells = array_map(static fn($x) => $str($x, 60), array_values((array) $row));
            if (count($cells) >= 2 && $cells[0] !== '') {
                $d['rows'][] = array_pad(array_slice($cells, 0, count($d['cols']) + 1), count($d['cols']) + 1, '–');
            }
        }
        foreach (['left', 'right'] as $side) {
            $group = (array) ($raw[$side] ?? []);
            $d[$side] = ['label' => $str($group['label'] ?? '', 30), 'items' => $list($group['items'] ?? [], 4)];
        }
        $d['pairs'] = [];
        foreach (array_slice((array) ($raw['pairs'] ?? []), 0, 4) as $pair) {
            $pair = array_values((array) $pair);
            if ($str($pair[0] ?? '') !== '' && $str($pair[1] ?? '') !== '') {
                $d['pairs'][] = [$str($pair[0], 90), $str($pair[1], 90)];
            }
        }
        $quote = (array) ($raw['quote'] ?? []);
        $d['quote'] = ['text' => $str($quote['text'] ?? '', 260), 'by' => $str($quote['by'] ?? '', 50), 'role' => $str($quote['role'] ?? '', 60)];
        $d['rating'] = max(1, min(5, (int) ($raw['rating'] ?? 5)));

        // Bảng chỉ có 1 cột giá trị (AI để trống tên cột thứ hai): thực chất là danh sách "tiêu chí → nội dung",
        // chuyển thành mục có mô tả để ảnh vẫn có chữ.
        if (in_array($form, ['versus', 'matrix'], true) && count($d['cols']) < 2 && !$d['items']) {
            foreach (array_slice((array) ($raw['rows'] ?? []), 0, 6) as $row) {
                $cells = array_values(array_filter(array_map(static fn($x) => $str($x, 70), array_values((array) $row)), 'strlen'));
                if (count($cells) >= 2) {
                    $d['items'][] = ['label' => $cells[0], 'detail' => implode(', ', array_slice($cells, 1)), 'value' => '', 'icon' => ''];
                }
            }
            $form = 'tips';
        }
        // Chữ chính bắt buộc của từng dạng; thiếu thì không dựng được ảnh có nghĩa.
        $n = count($d['items']);
        $ok = match ($form) {
            'cover' => isset($d['title']),
            'bigstat' => isset($d['value'], $d['label']),
            'quote', 'review' => $d['quote']['text'] !== '' && $d['quote']['by'] !== '',
            'cta' => isset($d['title'], $d['action']),
            'versus', 'matrix' => isset($d['title']) && count($d['cols']) >= 2 && count($d['rows']) >= 2,
            'proscons', 'dosdonts', 'beforeafter' => isset($d['title']) && $d['left']['items'] && $d['right']['items'],
            'myths', 'mistakes' => isset($d['title']) && count($d['pairs']) >= 2,
            'definition' => isset($d['term'], $d['sub']),
            'recipe' => isset($d['title']) && $d['ingredients'] && $n >= 2,
            'decision' => isset($d['title'], $d['question']) && $n >= 2,
            'causes' => isset($d['title'], $d['label']) && $n >= 2,
            'chart' => isset($d['title']) && $n >= 2,
            default => isset($d['title']) && $n >= 2,
        };

        if (!$ok) {
            // AI soạn thiếu ý cho dạng đã chọn (ví dụ chỉ 1 cặp hiểu lầm): dùng dạng bìa để ảnh vẫn có tiêu đề và một câu.
            if (!isset($d['title'])) {
                return null;
            }
            $d['sub'] ??= $str($caption);
            if ($d['sub'] === '' || $d['sub'] === $d['title']) {
                unset($d['sub']);
            }

            return ['form' => 'cover', 'd' => $d];
        }
        // "5 lỗi thường gặp" mà chỉ còn 4 dòng: bỏ con số ở đầu tiêu đề.
        $count = in_array($form, ['myths', 'mistakes'], true) ? count($d['pairs']) : $n;
        if ($count && isset($d['title']) && preg_match('/^(\d{1,2})\s+((?:lỗi|sai lầm|bước|mẹo|cách|dấu hiệu|lý do|nguyên nhân|lợi ích|loại|tiêu chí|điều|yếu tố|hiểu lầm)(?![\p{L}\p{M}]).*)$/iu', $d['title'], $m) && (int) $m[1] !== $count) {
            $d['title'] = mb_strtoupper(mb_substr($m[2], 0, 1)) . mb_substr($m[2], 1);
        }

        return ['form' => $form, 'd' => $d];
    }

    /**
     * Tên dạng của ảnh. AI đôi khi tự đặt tên dạng không có trong danh sách ("rules", "guidelines", "comparison"...):
     * đổi về dạng gần nghĩa nhất, không thì chọn theo cấu trúc chữ đã soạn, để ảnh vẫn có chữ.
     */
    private function blog_form_name(array $raw): string
    {
        $forms = $this->blog_template_forms();
        $form = strtolower(trim(preg_replace('/[^a-z_]/i', '', (string) ($raw['form'] ?? ''))));
        if (isset($forms[$form])) {
            return $form;
        }
        $alias = [
            'rules' => 'tips', 'rule' => 'tips', 'guidelines' => 'tips', 'guide' => 'tips', 'advice' => 'tips', 'notes' => 'tips', 'note' => 'tips', 'principles' => 'tips', 'keypoints' => 'takeaways',
            'summary' => 'takeaways', 'highlights' => 'takeaways', 'list' => 'takeaways', 'keyfacts' => 'takeaways', 'facts' => 'takeaways', 'overview' => 'contents', 'toc' => 'contents',
            'howto' => 'steps', 'procedure' => 'steps', 'process' => 'flow', 'workflow' => 'flow', 'instructions' => 'steps', 'step' => 'steps',
            'comparison' => 'versus', 'compare' => 'versus', 'vs' => 'versus', 'table' => 'matrix', 'options' => 'matrix',
            'pros' => 'proscons', 'cons' => 'proscons', 'prosandcons' => 'proscons', 'dos' => 'dosdonts', 'donts' => 'dosdonts', 'dosanddonts' => 'dosdonts',
            'stat' => 'stats', 'statistics' => 'stats', 'numbers' => 'stats', 'figures' => 'stats', 'data' => 'stats', 'percent' => 'bigstat',
            'symptoms' => 'signs', 'symptom' => 'signs', 'indicators' => 'signs', 'cautions' => 'warning', 'caution' => 'warning', 'warnings' => 'warning', 'risks' => 'warning',
            'errors' => 'mistakes', 'mistake' => 'mistakes', 'myth' => 'myths', 'questions' => 'faq', 'qa' => 'faq', 'ranking' => 'topn', 'top' => 'topn',
            'benefit' => 'benefits', 'advantages' => 'benefits', 'tip' => 'tips', 'type' => 'types', 'categories' => 'types', 'kinds' => 'types',
            'timetable' => 'schedule', 'plan' => 'schedule', 'history' => 'timeline', 'milestones' => 'timeline', 'ingredients' => 'recipe', 'prices' => 'pricetable', 'price' => 'pricetable',
            'summaryend' => 'conclusion', 'ending' => 'conclusion', 'callout' => 'cta', 'contact' => 'cta', 'title' => 'cover', 'intro' => 'cover', 'introduction' => 'cover',
        ];
        if (isset($alias[$form])) {
            return $alias[$form];
        }
        // Không đoán được theo tên thì theo cấu trúc chữ AI đã soạn.
        $items = array_values(array_filter((array) ($raw['items'] ?? []), 'is_array'));
        $has = static fn(string $key): bool => (bool) array_filter($items, static fn(array $item): bool => trim((string) ($item[$key] ?? '')) !== '');

        return match (true) {
            !empty($raw['left']['items']) && !empty($raw['right']['items']) => 'proscons',
            !empty($raw['pairs']) => 'myths',
            !empty($raw['cols']) && !empty($raw['rows']) => count((array) $raw['cols']) === 2 ? 'versus' : 'matrix',
            !empty($raw['ingredients']) => 'recipe',
            !empty($raw['question']) => 'decision',
            !empty($raw['quote']['text']) => 'quote',
            count($items) >= 2 && $has('value') && !$has('detail') => 'stats',
            count($items) >= 2 && $has('detail') => 'tips',
            count($items) >= 2 => 'takeaways',
            trim((string) ($raw['title'] ?? '')) !== '' => 'cover',
            default => '',
        };
    }

    /** Hai cách đặt dấu thanh ("khoẻ" và "khỏe") coi là một khi so chữ. */
    private function blog_words(string $text): array
    {
        static $tone = ['òa' => 'oà', 'óa' => 'oá', 'ỏa' => 'oả', 'õa' => 'oã', 'ọa' => 'oạ', 'òe' => 'oè', 'óe' => 'oé', 'ỏe' => 'oẻ', 'õe' => 'oẽ', 'ọe' => 'oẹ', 'ùy' => 'uỳ', 'úy' => 'uý', 'ủy' => 'uỷ', 'ũy' => 'uỹ', 'ụy' => 'uỵ'];
        $text = mb_strtolower(class_exists('Normalizer') ? (Normalizer::normalize($text) ?: $text) : $text, 'UTF-8');
        preg_match_all('/\d+(?:[.,]\d+)*|[\p{L}\p{M}]+/u', strtr($text, $tone), $m);

        return $m[0];
    }

    /**
     * Soát chữ của các ảnh blog trong bài trước khi dựng ảnh. Cụm chữ có từ không xuất hiện trong bài
     * (thường là lỗi chính tả hoặc dùng sai từ, ví dụ "Thảo vận động" thay vì "Tạo vận động") được gửi cho AI
     * soát một lần cho cả bài: đúng thì giữ, sai thì sửa, bài không nói điều đó thì bỏ.
     * Không có cụm nào đáng ngờ thì không gọi AI. AI lỗi thì giữ nguyên chữ.
     */
    private function blog_proofread_positions(array $positions, int $post_id, int $partner_id): array
    {
        $source = implode("\n", [
            get_post_field('post_title', $post_id, 'raw'),
            wp_strip_all_tags((string) get_post_field('post_content', $post_id, 'raw')),
            (string) get_post_meta($post_id, 'pg_crawl_category', true),
        ]);
        $known = array_flip($this->blog_words($source . "\n" . implode("\n", array_column($positions, 'section_summary'))));
        // Mọi chuỗi chữ của trường blog: [vị trí ảnh, đường dẫn tới chuỗi, nội dung].
        $texts = [];
        $walk = function ($value, array $path) use (&$walk, &$texts): void {
            if (is_array($value)) {
                foreach ($value as $key => $child) {
                    if (!in_array($key, ['form', 'icon', 'rating'], true)) {
                        $walk($child, [...$path, $key]);
                    }
                }
            } elseif (is_string($value) && trim($value) !== '') {
                $texts[] = [$path, trim($value)];
            }
        };
        foreach ($positions as $index => $item) {
            if (is_array($item['blog'] ?? null)) {
                $walk($item['blog'], [$index, 'blog']);
            }
        }
        $suspects = array_values(array_filter($texts, fn(array $t): bool => (bool) array_diff_key(array_flip($this->blog_words($t[1])), $known)));
        if (!$suspects) {
            return $positions;
        }

        $list = [];
        foreach ($suspects as $i => [, $text]) {
            $list[] = ['i' => $i, 'text' => $text];
        }
        $system = <<<'SYSTEM'
        Bạn là biên tập viên tiếng Việt. Các cụm chữ dưới đây sẽ được in lên ảnh minh hoạ của bài viết. Soát từng cụm theo nội dung bài:
        - Đúng chính tả, dùng từ đúng và đúng ý bài (được diễn đạt lại): giữ nguyên.
        - Sai chính tả, sai dấu, dùng sai từ (ví dụ "Thảo vận động" thay vì "Tạo vận động"): sửa lại, giữ độ dài tương đương và ý của cụm.
        - Nói điều bài không có (con số, tên, giá, nguồn bịa ra): trả chuỗi rỗng.
        Chỉ viết hoa chữ cái đầu và tên riêng. Chỉ trả về JSON, không giải thích: [{"i": 0, "text": "..."}]
        SYSTEM;
        $gemini = new SOCGemini();
        $key = $this->getApiKeyContent($partner_id);
        if ($key) {
            $gemini->setDefaultAPIKey($key);
        }
        $response = $gemini->generate_content_AI([
            "Nội dung bài:\n" . mb_substr($source, 0, 12000),
            "Các cụm chữ cần soát:\n" . wp_json_encode($list, JSON_UNESCAPED_UNICODE),
        ], [], [], $system);
        $fixed = is_string($response) && $this->is_valid_response($response) ? $this->handle_gemini_json($response) : null;
        if (!is_array($fixed)) {
            error_log('Không soát được chữ ảnh blog - Post ID: ' . $post_id);
            return $positions;
        }
        $changes = 0;
        foreach ($fixed as $row) {
            $i = is_array($row) ? (int) ($row['i'] ?? -1) : -1;
            if (!isset($suspects[$i]) || !is_scalar($row['text'] ?? null)) {
                continue;
            }
            $text = trim((string) $row['text']);
            [$path, $old] = $suspects[$i];
            // Nhãn cột bị bỏ thì mẫu tự điền "Nên / Không nên", có thể sai nghĩa: giữ nhãn AI đã đặt.
            $is_side_label = in_array($path[2] ?? '', ['left', 'right'], true) && ($path[3] ?? '') === 'label';
            if ($text === $old || ($text === '' && $is_side_label)) {
                continue;
            }
            $ref = &$positions;
            foreach ($path as $step) {
                $ref = &$ref[$step];
            }
            $ref = $text;
            unset($ref);
            $changes++;
            error_log('Ảnh blog - Post ID: ' . $post_id . ' sửa chữ: "' . $old . '" thành "' . $text . '"');
        }
        if ($changes) {
            // Mục bị bỏ chữ thì bỏ hẳn mục đó (giải thích bị bỏ thì chỉ bỏ phần giải thích).
            foreach ($positions as $index => $item) {
                if (!is_array($item['blog'] ?? null)) {
                    continue;
                }
                $blog = $item['blog'];
                foreach (['items', 'pairs', 'rows', 'ingredients'] as $list_key) {
                    if (is_array($blog[$list_key] ?? null)) {
                        $blog[$list_key] = array_values(array_filter($blog[$list_key], static function ($entry) use ($list_key): bool {
                            if (!is_array($entry)) {
                                return trim((string) $entry) !== '';
                            }
                            return $list_key === 'items'
                                ? trim((string) ($entry['label'] ?? '')) !== '' || trim((string) ($entry['value'] ?? '')) !== ''
                                : !in_array('', array_map(static fn($cell): string => trim((string) $cell), $entry), true);
                        }));
                    }
                }
                $positions[$index]['blog'] = $blog;
            }
        }

        return $positions;
    }

    /**
     * Catalog của bài: cấu hình chọn sẵn (theo đối tác hoặc danh mục), hoặc tự chọn theo chủ đề bài.
     * Lưu lại theo lượt tạo ảnh để mọi ảnh trong bài cùng một phong cách.
     */
    private function blog_catalog_for(int $post_id, int $partner_id): string
    {
        $catalogs = $this->blog_template_catalogs();
        $fixed = (string) $this->get_scoped_image_setting('pg_blog_catalog', $partner_id, 'post', $post_id);
        if (isset($catalogs[$fixed])) {
            return $fixed;
        }
        $round = (int) get_post_meta($post_id, 'pg_image_round', true);
        $saved = get_post_meta($post_id, 'pg_blog_catalog_used', true);
        if (is_array($saved) && isset($catalogs[$saved['catalog'] ?? '']) && (int) ($saved['round'] ?? -1) === $round) {
            return $saved['catalog'];
        }
        $subject = mb_strtolower(implode(' ', [
            get_post_field('post_title', $post_id, 'raw'),
            (string) get_post_meta($post_id, 'pg_crawl_category', true),
            mb_substr(wp_strip_all_tags((string) get_post_field('post_content', $post_id, 'raw')), 0, 800),
        ]));
        $fits = [
            'clinic' => 'sức khoẻ|sức khỏe|y tế|y khoa|bệnh|bác sĩ|bệnh viện|phòng khám|thuốc|điều trị|triệu chứng|dinh dưỡng|vitamin|mẹ và bé|mang thai|bà bầu|thai kỳ|sau sinh|trẻ sơ sinh|em bé|da liễu|nha khoa|răng|giấc ngủ|miễn dịch|tiêu hoá|tiêu hóa|huyết áp|tiểu đường|xương khớp'
                . '|thảo dược|dược liệu|cây thuốc|vị thuốc|bài thuốc|thuốc nam|thuốc bắc|đông y|y học cổ truyền|thanh nhiệt|giải độc|kháng viêm|kháng khuẩn',
            'figures' => 'tài chính|ngân hàng|lãi suất|lãi kép|đầu tư|chứng khoán|cổ phiếu|tiền số|bảo hiểm|thị trường|thống kê|số liệu|doanh thu|lợi nhuận|kinh tế|giá vàng|tỷ giá|bất động sản|chi phí|ngân sách|báo cáo',
            'kitchen' => 'món ăn|món|nấu|nấu ăn|công thức|nguyên liệu|ẩm thực|đặc sản|đồ uống|thức uống|pha chế|cà phê|trà sữa|sinh tố|nước ép|làm bánh|bánh mì|bánh kem|bánh ngọt|bánh trung thu|bếp|nhà hàng|quán ăn|thực đơn|chiên|xào|luộc|nướng|hấp|thịt kho|cá kho|nồi chiên|nồi cơm|lẩu|phở|bún|cơm|ăn vặt|tráng miệng|gia vị|nước chấm|nước sốt',
            'journey' => 'du lịch|điểm đến|địa điểm|tham quan|check in|check-in|phượt|tour|khách sạn|homestay|resort|vé máy bay|hành trình|lịch trình|cắm trại|bãi biển|đi biển|hòn đảo|di tích|lịch sử|bảo tàng|lễ hội|visa|hộ chiếu',
            'news' => 'tin tức|tin nóng|xu hướng|sự kiện|ra mắt|công bố|thời sự|trend|dự báo',
            'swiss' => 'công nghệ|phần mềm|ứng dụng di động|app|trí tuệ nhân tạo|chatgpt|website|thiết kế|lập trình|dữ liệu|điện thoại|laptop|máy tính|marketing|seo|thương hiệu|khởi nghiệp|kinh doanh|bán hàng|thương mại điện tử|quảng cáo',
            'pastel' => 'làm đẹp|chăm sóc da|dưỡng da|skincare|mỹ phẩm|serum|kem chống nắng|son môi|trang điểm|tóc|dầu gội|nước hoa|spa|thời trang|phối đồ|váy|thú cưng|chó|mèo|cún|đồ chơi|bỉm|sữa|nuôi con|cưới|quà tặng',
            'blueprint' => 'sửa chữa|cách sửa|sửa nhà|tự làm|diy|lắp đặt|thi công|xây dựng|xây nhà|chống thấm|sơn nhà|sơn tường|ốp lát|gạch men|điện nước|ống nước|máy khoan|nội thất|tủ bếp|cải tạo|bảo trì|bảo dưỡng|máy lạnh|điều hoà|điều hòa|máy bơm|cửa nhôm|trần thạch cao',
            'chalk' => 'học tập|cách học|tự học|tiếng anh|ngữ pháp|từ vựng|ielts|toeic|môn toán|toán học|vật lý|hoá học|hóa học|bài tập|ôn thi|kỳ thi|kiến thức|kỹ năng|giáo viên|học sinh|sinh viên|đại học',
            'corporate' => 'pháp luật|bộ luật|luật đất đai|thủ tục|hồ sơ|giấy tờ|giấy phép|đăng ký kinh doanh|hợp đồng|thuế|kế toán|hoá đơn|hóa đơn|doanh nghiệp|công ty|nhân sự|tuyển dụng|bảo hiểm xã hội|sổ đỏ|công chứng|nghị định|thông tư|logistics|xuất nhập khẩu',
            'energy' => 'thể thao|bóng đá|cầu lông|pickleball|tennis|bơi|chạy bộ|gym|tập luyện|thể hình|yoga|xe đạp|ô tô|xe hơi|xe máy|xe điện|lốp|động cơ|gaming|game|esports|chơi game',
        ];
        $best = ['notebook', 0];
        foreach ($fits as $key => $pattern) {
            $hits = preg_match_all('/(?<![\p{L}\p{M}])(?:' . $pattern . ')(?![\p{L}\p{M}])/u', $subject, $found) ? count(array_unique($found[0])) : 0;
            if ($hits > $best[1]) {
                $best = [$key, $hits];
            }
        }
        update_post_meta($post_id, 'pg_blog_catalog_used', ['catalog' => $best[0], 'round' => $round]);

        return $best[0];
    }

    /** Kiểu nền của ảnh thứ $idx: xoay vòng sáng, màu, tối trong bài (chỉ trong các kiểu khách cho phép). */
    private function blog_mode_for(string $catalog_key, array $brand, int $post_id, int $idx): string
    {
        $catalog = $this->blog_catalog($catalog_key);
        if (!$catalog) {
            return '';
        }
        $modes = $catalog->modes();
        if (!empty($brand['modes'])) {
            $modes = array_values(array_intersect($modes, (array) $brand['modes'])) ?: [$modes[0]];
        }

        return $modes[($post_id + $idx) % count($modes)];
    }

    /** Kích thước ảnh blog (16:9) theo độ phân giải đã chọn. */
    private function blog_image_size(int $partner_id): array
    {
        return $this->image_resolution($partner_id, 'post') === '2K' ? [2560, 1440] : [1600, 900];
    }

    /**
     * Dựng ảnh blog của một vị trí. $image là ảnh minh hoạ AI vẽ (rỗng với dạng chỉ có chữ).
     *
     * @param array{form: string, d: array} $blog
     * @return array|WP_Error ['mimeType', 'data']
     */
    private function blog_post_image(array $blog, array $image, int $post_id, int $partner_id, int $idx): array|WP_Error
    {
        if (!$this->can_render_html_image($partner_id)) {
            return new WP_Error('pg_blog_tpl_api', 'Chưa cấu hình API render HTML.');
        }
        $catalog = $this->blog_catalog_for($post_id, $partner_id);
        $brand = $this->blog_brand_palette($partner_id, $post_id);
        [$width, $height] = $this->blog_image_size($partner_id);
        $blob = $image ? (string) base64_decode((string) ($image['data'] ?? ''), true) : '';

        return $this->render_blog_template($catalog, $blog['form'], $blog['d'], $blob, $width, $height, $partner_id, 'image/png', $this->blog_mode_for($catalog, $brand, $post_id, $idx), $brand, $post_id);
    }
}
