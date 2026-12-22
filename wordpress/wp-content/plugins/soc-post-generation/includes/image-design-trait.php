<?php

/**
 * Bố cục chữ thiết kế sẵn, vẽ bằng Imagick cho đẹp hơn kiểu in chữ bằng GD:
 * - poster: ảnh bìa dựng từ ảnh sản phẩm đã tách nền, tên sản phẩm cỡ lớn nằm sau sản phẩm, không cần AI vẽ.
 * - steps: các bước với số thứ tự lớn viền rỗng, đặt ở phía trống của ảnh AI vẽ.
 * - groups: hai nhóm thẻ "Phù hợp" và "Cần lưu ý" (hoặc một nhóm), mỗi ý có icon.
 *
 * Kích thước thiết kế theo ảnh ngang rộng 2624px rồi nhân theo tỷ lệ ảnh thật. Máy chủ không có Imagick,
 * ảnh không phải ảnh ngang, hoặc không đủ chỗ trống thì trả về WP_Error để in chữ kiểu cũ.
 */
trait SOCPostGenerationImageDesignTrait
{
    private function can_design_image(): bool
    {
        return class_exists('Imagick') && class_exists('ImagickDraw') && class_exists('ImagickPixel');
    }

    /** Bố cục thiết kế hợp với chữ của ảnh: steps, groups, hoặc rỗng nếu dùng kiểu in chữ thường. */
    private function image_design_for(array $text): string
    {
        $count = count($text['points'] ?? []);
        if ($count < 2 || $count > 6) {
            return '';
        }
        if (!empty($text['steps']) && empty($text['has_caution']) && $count >= 3) {
            return 'steps';
        }

        return !empty($text['has_caution']) || $this->is_caution_title((string) ($text['title'] ?? '')) ? 'groups' : '';
    }

    /** Tiêu đề nói về lưu ý, cảnh báo hay nhóm cần hỏi bác sĩ: mọi ý bên dưới là ý cần lưu ý. */
    private function is_caution_title(string $title): bool
    {
        return (bool) preg_match('/lưu ý|cảnh báo|thận trọng|không nên|hỏi (?:ý kiến )?(?:bác sĩ|thầy thuốc|chuyên gia)|chống chỉ định|kiêng/iu', $title);
    }

    /** Tên ngắn của sản phẩm cho ảnh bìa khi AI chưa soạn được: tên sản phẩm, quá dài thì lấy 2 từ đầu. */
    private function poster_word_from_product(?WC_Product $product): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) ($product ? $product->get_name() : ''))));
        if ($name === '' || mb_strlen($name) <= 16) {
            return $name;
        }
        $words = explode(' ', $name);

        return mb_strlen($words[0] . ' ' . ($words[1] ?? '')) <= 16 ? trim($words[0] . ' ' . ($words[1] ?? '')) : '';
    }

    // ─── Ảnh bìa từ ảnh tách nền ───────────────────────────────────────────────

    /**
     * Ảnh bìa cho ảnh đầu bài sản phẩm: nền màu theo tông của bài, tên sản phẩm cỡ lớn, ảnh sản phẩm tách nền
     * đặt đè lên chữ, vài nhãn ngắn phía dưới. Nhãn in trên bao bì giữ đúng như ảnh thật vì không qua AI vẽ lại.
     *
     * @return array ['mimeType', 'data'], hoặc mảng rỗng nếu không dựng được.
     */
    private function product_poster_image(int $post_id, int $partner_id, string $ratio, array $variant): array
    {
        [$rw, $rh] = array_map('floatval', explode(':', $ratio) + [1 => 0]);
        if (!$this->can_design_image() || !$rw || !$rh || $rw / $rh < 1.2) {
            return [];
        }
        $product = $this->get_image_product($post_id);
        $ids = $this->get_product_photo_ids($post_id, $product);
        $cutout = $ids ? $this->product_cutout((int) $ids[0], $partner_id) : [];
        $poster = $this->image_art_direction($post_id, $partner_id)['poster'] ?? [];
        // AI chưa soạn được chữ cho ảnh bìa (lỗi, hết lượt) thì dùng tên sản phẩm.
        if (empty($poster['word'])) {
            $poster = ['word' => $this->poster_word_from_product($product), 'tagline' => $poster['tagline'] ?? ''];
        }
        if (!$cutout || $poster['word'] === '') {
            return [];
        }
        $chips = [];
        foreach ((array) ($variant['text']['points'] ?? []) as $point) {
            if (mb_strlen($point['label']) <= 24 && count($chips) < 3) {
                $chips[] = $point['label'];
            }
        }
        $cover = ['word' => $poster['word'], 'tagline' => $poster['tagline'] ?? '', 'chips' => count($chips) >= 2 ? $chips : []];
        $accent = $variant['accent'] ?? [[149, 170, 151], [64, 87, 67]];
        // Mẫu HTML ảnh bìa trước, lỗi thì dựng bằng Imagick.
        if ($this->can_render_html_image($partner_id)) {
            $result = $this->render_cover_template((string) base64_decode($cutout['data'], true), $cover, $accent, 2624, (int) round(2624 * $rh / $rw), $post_id, $partner_id);
            if (!is_wp_error($result)) {
                return $result;
            }
            error_log('Không vẽ được ảnh bìa HTML - Post ID: ' . $post_id . ': ' . $result->get_error_message());
        }
        $result = $this->render_product_poster(
            (string) base64_decode($cutout['data'], true),
            ['word' => $poster['word'], 'tagline' => $poster['tagline'] ?? '', 'chips' => count($chips) >= 2 ? $chips : []],
            $variant['accent'] ?? [[149, 170, 151], [64, 87, 67]],
            2624,
            (int) round(2624 * $rh / $rw)
        );
        if (is_wp_error($result)) {
            error_log('Không dựng được ảnh bìa - Post ID: ' . $post_id . ': ' . $result->get_error_message());
            return [];
        }

        return $result;
    }

    /** @return array|WP_Error ['mimeType' => 'image/png', 'data'] */
    private function render_product_poster(string $cutout_png, array $data, array $accent, int $width, int $height): array|WP_Error
    {
        try {
            $s = $width / 2624;
            [$light, $deep] = $accent;
            $mix = static fn(array $color, int $to, float $amount): array => array_map(static fn($value): int => (int) round($value + ($to - $value) * $amount), $color);
            $hex = static fn(array $color): string => sprintf('#%02x%02x%02x', ...$color);

            // Nền: màu nhấn sáng pha trắng, tối dần ra các góc.
            $canvas = new Imagick();
            $canvas->newPseudoImage($width, $height, 'radial-gradient:' . $hex($mix($light, 255, 0.9)) . '-' . $hex($mix($mix($light, 255, 0.6), 0, 0.08)));
            $canvas->setImageFormat('png');
            // Làm mờ ở 1/8 kích thước rồi phóng lên: kết quả như nhau mà nhanh hơn nhiều lần.
            $glow = new Imagick();
            $glow->newImage((int) ceil($width / 8), (int) ceil($height / 8), new ImagickPixel('transparent'), 'png');
            $draw = new ImagickDraw();
            $draw->setFillColor(new ImagickPixel($this->design_rgba($light, 0.6)));
            $draw->circle($width / 16, $height * 0.54 / 8, $width / 16 + $height * 0.36 / 8, $height * 0.54 / 8);
            $glow->drawImage($draw);
            $glow->blurImage(0, 5 * $s);
            $glow->resizeImage($width, $height, Imagick::FILTER_TRIANGLE, 1);
            $canvas->compositeImage($glow, Imagick::COMPOSITE_OVER, 0, 0);
            // Nền chuyển màu mịn hay bị vằn thành vòng: rắc hạt nhiễu rất nhẹ để mắt không thấy vằn.
            $grain = new Imagick();
            $grain->newPseudoImage($width, $height, 'xc:gray50');
            $grain->addNoiseImage(Imagick::NOISE_GAUSSIAN);
            $grain->transformImageColorspace(Imagick::COLORSPACE_GRAY);
            $grain->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
            $grain->evaluateImage(Imagick::EVALUATE_MULTIPLY, 0.06, Imagick::CHANNEL_ALPHA);
            $canvas->compositeImage($grain, Imagick::COMPOSITE_OVER, 0, 0);

            // Tên sản phẩm cỡ lớn, vừa 86% bề ngang.
            $word = mb_strtoupper(trim((string) $data['word']), 'UTF-8');
            $font = $this->image_font('title');
            $size = 400 * $s;
            $size = min($size, $size * $width * 0.86 / max(1, $this->design_text_width($word, $font, $size, -0.04 * $size)));
            $this->design_text($canvas, $word, $font, $size, $this->design_rgba($deep, 0.94), ($width - $this->design_text_width($word, $font, $size, -0.04 * $size)) / 2, $height * 0.12 + $size * 0.95, -0.04 * $size);

            // Sản phẩm: thu vừa 73% chiều cao, nghiêng nhẹ, có bóng đổ mềm.
            $pack = new Imagick();
            $pack->readImageBlob($cutout_png);
            $pack->setImageFormat('png');
            $scale = min($height * 0.68 / $pack->getImageHeight(), $width * 0.4 / $pack->getImageWidth());
            $pack->resizeImage((int) round($pack->getImageWidth() * $scale), (int) round($pack->getImageHeight() * $scale), Imagick::FILTER_LANCZOS, 1);
            $pack->rotateImage(new ImagickPixel('transparent'), -4);
            // Bóng đổ cũng tính ở 1/4 kích thước rồi phóng lên.
            $shadow = clone $pack;
            $shadow->scaleImage((int) ceil($pack->getImageWidth() / 4), (int) ceil($pack->getImageHeight() / 4));
            $shadow->setImageBackgroundColor(new ImagickPixel('rgb(40,30,20)'));
            $shadow->shadowImage(45, 11 * $s, 0, 0);
            $shadow->resizeImage($shadow->getImageWidth() * 4, $shadow->getImageHeight() * 4, Imagick::FILTER_TRIANGLE, 1);
            $px = (int) round(($width - $pack->getImageWidth()) / 2);
            // Đáy sản phẩm nằm trên hàng nhãn ngắn phía dưới.
            $py = (int) round(min($height * 0.17, $height - 230 * $s - $pack->getImageHeight()));
            $canvas->compositeImage($shadow, Imagick::COMPOSITE_OVER, $px - (int) round(($shadow->getImageWidth() - $pack->getImageWidth()) / 2), $py + (int) round(55 * $s) - (int) round(($shadow->getImageHeight() - $pack->getImageHeight()) / 2));
            $canvas->compositeImage($pack, Imagick::COMPOSITE_OVER, $px, $py);

            $ink = [27, 23, 18];
            if (trim((string) $data['tagline']) !== '') {
                $this->design_eyebrow($canvas, (string) $data['tagline'], 130 * $s, 90 * $s, 30 * $s, $this->design_rgba($deep, 1));
            }

            // Nhãn ngắn phía dưới, nhãn đầu tô màu nhấn.
            $chips = array_values((array) $data['chips']);
            $chip_font = $this->image_font('label');
            $chip_size = 42 * $s;
            while ($chips) {
                $widths = array_map(fn(string $chip): float => $this->design_text_width($chip, $chip_font, $chip_size) + 88 * $s, $chips);
                $total = array_sum($widths) + 28 * $s * (count($chips) - 1);
                if ($total <= $width * 0.9) {
                    break;
                }
                array_pop($chips);
            }
            if (count($chips) >= 2) {
                $x = ($width - $total) / 2;
                $y = $height - 70 * $s - 96 * $s;
                foreach ($chips as $i => $chip) {
                    $this->design_shadow_box($canvas, $x, $y, $widths[$i], 96 * $s, 48 * $s, 24 * $s, 0.16);
                    $this->design_box($canvas, $x, $y, $widths[$i], 96 * $s, 48 * $s, $i === 0 ? $this->design_rgba($deep, 1) : 'rgba(255,255,255,0.86)');
                    $this->design_text($canvas, $chip, $chip_font, $chip_size, $i === 0 ? '#ffffff' : $this->design_rgba($ink, 1), $x + 44 * $s, $y + 48 * $s + $chip_size * 0.36);
                    $x += $widths[$i] + 28 * $s;
                }
            }

            return $this->design_export($canvas, 'image/png');
        } catch (Throwable $error) {
            return new WP_Error('pg_poster_render', $error->getMessage());
        }
    }

    // ─── Chữ trên ảnh AI vẽ ────────────────────────────────────────────────────

    /**
     * Vẽ bố cục steps hoặc groups ở phía còn trống của ảnh (theo khung sản phẩm của bước xem ảnh).
     *
     * @return array|WP_Error ['mimeType', 'data']
     */
    private function render_designed_text(array $image, array $text, array $variant, string $design): array|WP_Error
    {
        try {
            $canvas = new Imagick();
            $canvas->readImageBlob((string) base64_decode((string) ($image['data'] ?? ''), true));
            $width = $canvas->getImageWidth();
            $height = $canvas->getImageHeight();
            $box = $variant['subject_box'] ?? [];
            if ($width / $height < 1.2 || count($box) !== 4) {
                return new WP_Error('pg_design_skip', 'Không phải ảnh ngang hoặc chưa có khung sản phẩm.');
            }
            [$left, , $right] = $box;
            $side = $left >= 1 - $right ? 'left' : 'right';
            $free = max($left, 1 - $right);
            if ($free < 0.3) {
                return new WP_Error('pg_design_room', 'Không đủ chỗ trống hai bên sản phẩm.');
            }
            $margin = 0.046 * $width;
            $panel = min(0.36 * $width, $free * $width - $margin - 0.035 * $width);
            $x0 = $side === 'left' ? $margin : $width - $margin - $panel;

            // Nền sau chữ sáng hay tối quyết định màu chữ và lớp phủ.
            $probe = clone $canvas;
            $probe->cropImage((int) $panel, (int) ($height * 0.7), (int) $x0, (int) ($height * 0.15));
            $probe->scaleImage(1, 1);
            $avg = $probe->getImagePixelColor(0, 0)->getColor();
            $dark = 0.299 * $avg['r'] + 0.587 * $avg['g'] + 0.114 * $avg['b'] < 140;
            [$light, $deep] = $variant['accent'] ?? [[149, 170, 151], [64, 87, 67]];
            $theme = [
                'dark' => $dark,
                'ink' => $dark ? '#ffffff' : '#1b1712',
                'soft' => $dark ? 'rgba(255,255,255,0.74)' : 'rgba(27,23,18,0.68)',
                'accent' => $this->design_rgba($dark ? $light : $deep, 1),
                'warn' => $dark ? '#fb923c' : '#c2410c',
                'card' => $dark ? 'rgba(255,255,255,0.10)' : 'rgba(255,255,255,0.72)',
                'card_warn' => $dark ? 'rgba(255,255,255,0.13)' : 'rgba(255,247,240,0.84)',
                'stroke' => $dark ? 'rgba(255,255,255,0.16)' : 'rgba(27,23,18,0.08)',
            ];

            // Thu nhỏ dần cho tới khi vừa 86% chiều cao.
            for ($k = 1.0; $k >= 0.6; $k -= 0.05) {
                $plan = $this->design_plan($design, $text, $panel, $width / 2624 * $k, $theme, $variant);
                if ($plan['height'] <= $height * 0.86) {
                    break;
                }
            }
            if ($plan['height'] > $height * 0.86) {
                return new WP_Error('pg_design_tall', 'Chữ quá dài so với chỗ trống.');
            }

            // Độ phủ tính từ mép ảnh phía có chữ tới hết khối chữ.
            $this->design_scrim($canvas, $side, ($margin + $panel) / $width, $dark);
            $y0 = ($height - $plan['height']) / 2;
            foreach ($plan['ops'] as $op) {
                $this->design_draw($canvas, $op, $x0, $y0, $theme);
            }

            return $this->design_export($canvas, (string) ($image['mimeType'] ?? 'image/png'));
        } catch (Throwable $error) {
            return new WP_Error('pg_design_render', $error->getMessage());
        }
    }

    /**
     * Xếp chữ của bố cục thành danh sách lệnh vẽ, toạ độ tính từ góc trên trái của khối chữ.
     *
     * @return array{ops: array, height: float}
     */
    private function design_plan(string $design, array $text, float $panel, float $s, array $theme, array $variant): array
    {
        $ops = [];
        $y = 0.0;
        $bold = $this->image_font('title');
        $semi = $this->image_font('label');
        $regular = $this->image_font('detail');
        $icon = $this->image_font('icon');
        $points = array_values($text['points']);

        $eyebrow = $design === 'steps' ? 'Hướng dẫn' : 'Trước khi dùng';
        $ops[] = ['eyebrow', 0, $y, $eyebrow, 30 * $s];
        $y += 30 * $s * 1.3 + 24 * $s;
        if (trim($text['title']) !== '') {
            foreach ($this->design_wrap($text['title'], $bold, 96 * $s, $panel) as $line) {
                $ops[] = ['text', 0, $y, $line, $bold, 96 * $s, 'ink', 1.08];
                $y += 96 * $s * 1.08;
            }
            $y += 52 * $s;
        }

        if ($design === 'steps') {
            $two = count($points) % 2 === 0 || count($points) >= 5;
            if ($two) {
                $col = ($panel - 40 * $s) / 2;
                $rows = array_chunk($points, 2, true);
                foreach ($rows as $row) {
                    $row_height = 0;
                    foreach ($row as $index => $point) {
                        $x = ($index % 2) * ($col + 40 * $s);
                        $h = 0;
                        $ops[] = ['outline', $x, $y, sprintf('%02d', $index + 1), $bold, 150 * $s];
                        $h += 150 * $s * 0.95 + 18 * $s;
                        foreach ($this->design_wrap($point['label'], $bold, 48 * $s, $col) as $line) {
                            $ops[] = ['text', $x, $y + $h, $line, $bold, 48 * $s, 'ink', 1.2];
                            $h += 48 * $s * 1.2;
                        }
                        foreach ($point['detail'] !== '' ? $this->design_wrap($point['detail'], $regular, 32 * $s, $col) : [] as $line) {
                            $ops[] = ['text', $x, $y + $h + 4 * $s, $line, $regular, 32 * $s, 'soft', 1.35];
                            $h += 32 * $s * 1.35;
                        }
                        $row_height = max($row_height, $h);
                    }
                    $y += $row_height + 56 * $s;
                }
                $y -= 56 * $s;
            } else {
                foreach ($points as $index => $point) {
                    $text_x = 200 * $s;
                    $lines = $this->design_wrap($point['label'], $bold, 50 * $s, $panel - $text_x);
                    $details = $point['detail'] !== '' ? $this->design_wrap($point['detail'], $regular, 32 * $s, $panel - $text_x) : [];
                    $h = max(125 * $s, count($lines) * 50 * $s * 1.2 + count($details) * 32 * $s * 1.35);
                    $ops[] = ['outline', 0, $y + ($h - 125 * $s) / 2, sprintf('%02d', $index + 1), $bold, 125 * $s];
                    $ty = $y + ($h - (count($lines) * 50 * $s * 1.2 + count($details) * 32 * $s * 1.35)) / 2;
                    foreach ($lines as $line) {
                        $ops[] = ['text', $text_x, $ty, $line, $bold, 50 * $s, 'ink', 1.2];
                        $ty += 50 * $s * 1.2;
                    }
                    foreach ($details as $line) {
                        $ops[] = ['text', $text_x, $ty, $line, $regular, 32 * $s, 'soft', 1.35];
                        $ty += 32 * $s * 1.35;
                    }
                    $y += $h + 44 * $s;
                }
                $y -= 44 * $s;
            }

            return ['ops' => $ops, 'height' => $y];
        }

        // groups: ý thường vào nhóm "Phù hợp", ý lưu ý vào nhóm "Cần lưu ý". Tiêu đề nói về lưu ý mà chưa ý nào
        // được đánh dấu thì cả danh sách là ý cần lưu ý.
        $all_caution = !array_filter(array_column($points, 'caution')) && $this->is_caution_title($text['title']);
        $icons = $this->image_point_icons($points, !empty($text['warning']) || $all_caution);
        $groups = [];
        foreach ($points as $index => $point) {
            $caution = $all_caution || !empty($point['caution']);
            $groups[$caution ? 'warn' : 'ok'][] = [
                'label' => $point['label'],
                'icon' => $icons[$index] ?? ($caution ? "\u{e002}" : "\u{e86c}"),
            ];
        }
        $groups = array_filter(['ok' => $groups['ok'] ?? [], 'warn' => $groups['warn'] ?? []]);
        $gap = 24 * $s;
        // Chỗ trống hẹp thì xếp hai nhóm chồng lên nhau, không đặt cạnh nhau làm chữ ngắt từng từ.
        $stack = count($groups) === 2 && $panel < 880 * ($s ?: 1);
        $widths = count($groups) === 2 && !$stack ? [($panel - $gap) * 0.465, ($panel - $gap) * 0.535] : [$panel, $panel];
        $x = 0;
        $card_bottom = $y;
        foreach (array_values(array_keys($groups)) as $n => $key) {
            $w = $widths[$n];
            if ($stack && $n > 0) {
                $x = 0;
                $y = $card_bottom + $gap;
            }
            $pad = 38 * $s;
            $cy = $y + $pad;
            $inner = [];
            $inner[] = ['dot', $x + $pad + 9 * $s, $cy + 26 * $s, 9 * $s, $key];
            $inner[] = ['text', $x + $pad + 32 * $s, $cy, $key === 'ok' ? 'Phù hợp' : 'Cần lưu ý', $bold, 40 * $s, $key === 'ok' ? 'accent' : 'warn', 1.3];
            $cy += 40 * $s * 1.3 + 24 * $s;
            foreach ($groups[$key] as $item) {
                $lines = $this->design_wrap($item['label'], $semi, 36 * $s, $w - 2 * $pad - 62 * $s);
                $inner[] = ['icon', $x + $pad, $cy + 2 * $s, $item['icon'], $icon, 44 * $s, $key === 'ok' ? 'accent' : 'warn'];
                foreach ($lines as $line) {
                    $inner[] = ['text', $x + $pad + 62 * $s, $cy, $line, $semi, 36 * $s, 'ink', 1.28];
                    $cy += 36 * $s * 1.28;
                }
                $cy += 22 * $s;
            }
            $cy += $pad - 22 * $s;
            $ops[] = ['card', $x, $y, $w, $cy - $y, 34 * $s, $key === 'ok' ? 'card' : 'card_warn'];
            array_push($ops, ...$inner);
            $card_bottom = max($card_bottom, $cy);
            $x += $w + $gap;
        }

        return ['ops' => $ops, 'height' => $card_bottom];
    }

    private function design_draw(Imagick $canvas, array $op, float $x0, float $y0, array $theme): void
    {
        $color = static fn(string $name): string => $theme[$name] ?? $name;
        switch ($op[0]) {
            case 'eyebrow':
                $this->design_eyebrow($canvas, $op[3], $x0 + $op[1], $y0 + $op[2], $op[4], $theme['accent']);
                break;
            case 'text':
                [, $x, $y, $line, $font, $size, $name, $height] = $op;
                $this->design_text($canvas, $line, $font, $size, $color($name), $x0 + $x, $y0 + $y + $size * (($height - 1.25) / 2 + 1));
                break;
            case 'outline':
                [, $x, $y, $line, $font, $size] = $op;
                $this->design_text($canvas, $line, $font, $size, 'transparent', $x0 + $x, $y0 + $y + $size * 0.95, -0.02 * $size, [$theme['accent'], max(2, $size / 50)]);
                break;
            case 'icon':
                [, $x, $y, $glyph, $font, $size, $name] = $op;
                $this->design_text($canvas, $glyph, $font, $size, $color($name), $x0 + $x, $y0 + $y + $size);
                break;
            case 'dot':
                [, $cx, $cy, $r, $key] = $op;
                $draw = new ImagickDraw();
                $draw->setFillColor(new ImagickPixel($key === 'ok' ? $theme['accent'] : $theme['warn']));
                $draw->circle($x0 + $cx, $y0 + $cy, $x0 + $cx + $r, $y0 + $cy);
                $canvas->drawImage($draw);
                break;
            case 'card':
                [, $x, $y, $w, $h, $r, $fill] = $op;
                $this->design_glass($canvas, $x0 + $x, $y0 + $y, $w, $h, $r, $theme[$fill], $theme['stroke']);
                break;
        }
    }

    // ─── Công cụ vẽ ────────────────────────────────────────────────────────────

    private function design_rgba(array $rgb, float $alpha): string
    {
        return sprintf('rgba(%d,%d,%d,%s)', $rgb[0], $rgb[1], $rgb[2], rtrim(rtrim(number_format($alpha, 3, '.', ''), '0'), '.') ?: '0');
    }

    private function design_draw_font(string $font, float $size, float $kerning = 0): ImagickDraw
    {
        $draw = new ImagickDraw();
        $draw->setFont($font);
        $draw->setFontSize($size);
        $draw->setTextAntialias(true);
        if ($kerning && method_exists($draw, 'setTextKerning')) {
            $draw->setTextKerning($kerning);
        }

        return $draw;
    }

    private function design_text_width(string $text, string $font, float $size, float $kerning = 0): float
    {
        static $probe = null;
        $probe ??= new Imagick();
        $metrics = $probe->queryFontMetrics($this->design_draw_font($font, $size, $kerning), $text);

        return (float) $metrics['textWidth'];
    }

    /** @return string[] Các dòng sau khi ngắt theo bề rộng. */
    private function design_wrap(string $text, string $font, float $size, float $max): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->design_text_width($try, $font, $size) > $max) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        // Dòng cuối chỉ còn một từ trông lẻ loi: kéo thêm một từ của dòng trên xuống.
        $count = count($lines);
        if ($count >= 2 && !str_contains($lines[$count - 1], ' ')) {
            $prev = explode(' ', $lines[$count - 2]);
            if (count($prev) >= 3) {
                $moved = array_pop($prev);
                $candidate = "{$moved} {$lines[$count - 1]}";
                if ($this->design_text_width($candidate, $font, $size) <= $max) {
                    $lines[$count - 2] = implode(' ', $prev);
                    $lines[$count - 1] = $candidate;
                }
            }
        }

        return $lines;
    }

    private function design_text(Imagick $canvas, string $text, string $font, float $size, string $fill, float $x, float $baseline, float $kerning = 0, ?array $stroke = null): void
    {
        $draw = $this->design_draw_font($font, $size, $kerning);
        $draw->setFillColor(new ImagickPixel($fill));
        if ($stroke) {
            $draw->setStrokeColor(new ImagickPixel($stroke[0]));
            $draw->setStrokeWidth($stroke[1]);
            $draw->setStrokeAntialias(true);
        }
        $canvas->annotateImage($draw, $x, $baseline, 0, $text);
    }

    /** Dòng chữ nhỏ in hoa giãn chữ, có gạch ngang phía trước. */
    private function design_eyebrow(Imagick $canvas, string $text, float $x, float $y, float $size, string $color): void
    {
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel($color));
        $draw->roundRectangle($x, $y + $size * 0.62, $x + $size * 1.85, $y + $size * 0.62 + max(2, $size * 0.13), 4, 4);
        $canvas->drawImage($draw);
        $this->design_text($canvas, mb_strtoupper($text, 'UTF-8'), $this->image_font('label'), $size, $color, $x + $size * 2.45, $y + $size * 1.02, $size * 0.18);
    }

    private function design_box(Imagick $canvas, float $x, float $y, float $w, float $h, float $r, string $fill, string $stroke = ''): void
    {
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel($fill));
        if ($stroke !== '') {
            $draw->setStrokeColor(new ImagickPixel($stroke));
            $draw->setStrokeWidth(2);
        }
        $draw->roundRectangle($x, $y, $x + $w, $y + $h, $r, $r);
        $canvas->drawImage($draw);
    }

    /** Bóng đổ mềm phía dưới một khối bo góc. */
    private function design_shadow_box(Imagick $canvas, float $x, float $y, float $w, float $h, float $r, float $blur, float $alpha): void
    {
        $pad = (int) ceil($blur * 3);
        $layer = new Imagick();
        $layer->newImage((int) ceil($w) + 2 * $pad, (int) ceil($h) + 2 * $pad, new ImagickPixel('transparent'), 'png');
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel("rgba(40,30,20,{$alpha})"));
        $draw->roundRectangle($pad, $pad, $pad + $w, $pad + $h, $r, $r);
        $layer->drawImage($draw);
        $layer->blurImage(0, $blur);
        $canvas->compositeImage($layer, Imagick::COMPOSITE_OVER, (int) round($x - $pad), (int) round($y - $pad + $blur * 0.5));
    }

    /** Thẻ kính mờ: làm mờ phần ảnh phía sau thẻ rồi phủ màu nửa trong suốt. */
    private function design_glass(Imagick $canvas, float $x, float $y, float $w, float $h, float $r, string $fill, string $stroke): void
    {
        [$ix, $iy, $iw, $ih] = array_map(static fn($v): int => (int) round($v), [$x, $y, $w, $h]);
        $region = clone $canvas;
        $region->cropImage($iw, $ih, $ix, $iy);
        $region->setImagePage(0, 0, 0, 0);
        $region->blurImage(0, max(6, $r * 0.5));
        $mask = new Imagick();
        $mask->newImage($iw, $ih, new ImagickPixel('transparent'), 'png');
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel('white'));
        $draw->roundRectangle(0, 0, $iw - 1, $ih - 1, $r, $r);
        $mask->drawImage($draw);
        $region->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $region->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
        $canvas->compositeImage($region, Imagick::COMPOSITE_OVER, $ix, $iy);
        $this->design_box($canvas, $x, $y, $w, $h, $r, $fill, $stroke);
    }

    /** Lớp phủ mờ dần từ mép có chữ, đậm tới hết khối chữ rồi nhạt hẳn trong 12% bề ngang. */
    private function design_scrim(Imagick $canvas, string $side, float $until, bool $dark): void
    {
        $width = $canvas->getImageWidth();
        $height = $canvas->getImageHeight();
        $rgb = $dark ? '18,15,12' : '247,242,234';
        $reach = $until;
        $draw = new ImagickDraw();
        $step = 4;
        for ($x = 0; $x < $width; $x += $step) {
            $t = $x / $width;
            $d = $side === 'left' ? $t : 1 - $t;
            $alpha = match (true) {
                $d <= $reach - 0.02 => 0.9 - 0.32 * $d / max(0.01, $reach),
                $d <= $reach + 0.12 => max(0, 0.58 * (1 - ($d - $reach + 0.02) / 0.14)),
                default => 0,
            };
            if ($alpha <= 0.005) {
                continue;
            }
            $draw->setFillColor(new ImagickPixel("rgba({$rgb},{$alpha})"));
            $draw->rectangle($x, 0, $x + $step - 1, $height);
        }
        $canvas->drawImage($draw);
    }

    /** @return array ['mimeType', 'data'] */
    private function design_export(Imagick $canvas, string $mime): array
    {
        $format = ['image/jpeg' => 'jpeg', 'image/webp' => 'webp'][$mime] ?? 'png';
        $canvas->setImageFormat($format);
        if ($format === 'png') {
            // Giữ đủ màu: không để Imagick tự đổi sang bảng 256 màu làm nền bị vằn.
            $canvas->setOption('png:format', 'png24');
        }
        if ($format !== 'png') {
            $canvas->setImageCompressionQuality(92);
        }
        $blob = $canvas->getImageBlob();

        return ['mimeType' => $format === 'png' ? 'image/png' : $mime, 'data' => base64_encode($blob)];
    }
}
