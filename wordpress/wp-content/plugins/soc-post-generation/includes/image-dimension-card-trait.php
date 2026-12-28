<?php

/**
 * Mẫu "Kích thước trên ảnh" (dimension-lines), dùng chung khung dựng với image-product-card-trait.php:
 * đường đo chạm đúng mép sản phẩm đã tách nền, bên cạnh là một vật quen thuộc vẽ đúng tỷ lệ (người, tờ A4, điện thoại, thẻ).
 *
 * Số đo đọc thẳng từ mục trong bài, không qua AI. Chỉ dựng khi tỷ lệ số đo khớp tỷ lệ sản phẩm trên ảnh:
 * lệch nhiều nghĩa là ảnh chụp chéo góc, đường đo sẽ sai.
 */
trait SOCPostGenerationImageDimensionCardTrait
{
    // ─── Đọc số đo từ bài ──────────────────────────────────────────────────────

    /**
     * Kích thước sản phẩm ghi trong mục: ít nhất hai chiều có tên rõ ràng, đổi về cm. Một chiều có hai số khác nhau
     * (nhiều phiên bản) thì không dùng. "60 x 45 x 85 cm" không ghi chiều nào là chiều nào cũng không dùng.
     *
     * @param string $product Tên sản phẩm bài viết về.
     * @return array{dims?: array<string, array{name: string, cm: float}>, more?: array<int, array{name: string, value: string}>, title?: string}
     */
    private function section_dimensions(string $content, int $offset, string $product): array
    {
        [$heading, $html] = $this->card_section($content, $offset);
        $pieces = [];
        // Bảng thông số hai cột: mỗi dòng một thông số. Bảng nhiều cột là bảng so sánh, bảng size: số đo không của riêng một sản phẩm.
        preg_match_all('~<table\b.*?</table>~is', $html, $tables);
        foreach ($tables[0] as $table) {
            preg_match_all('~<tr\b[^>]*>(.*?)</tr>~is', $table, $lines);
            foreach ($lines[1] as $line) {
                preg_match_all('~<t[hd]\b[^>]*>(.*?)</t[hd]>~is', $line, $cells);
                if (count($cells[1]) === 2) {
                    $pieces[] = $this->card_text($cells[1][0]) . ' | ' . $this->card_text($cells[1][1]);
                }
            }
        }
        $prose = (string) preg_replace('~</(?:p|li|div|h[1-6])>|<br\s*/?>~i', "\n", str_replace($tables[0], "\n", $html));
        foreach (explode("\n", $prose) as $line) {
            array_push($pieces, ...preg_split('/(?<=[.!?;])\s+(?=\p{Lu})/u', $this->card_text($line)));
        }

        preg_match_all('/[\p{L}\d]+/u', mb_strtolower($product), $words);
        $own = $words[0];
        // Số đo của bao bì, của một bộ phận, của người dùng hoặc của chỗ đặt: không phải kích thước sản phẩm.
        $other = ['hộp', 'thùng', 'đóng gói', 'bao bì', 'lòng', 'bên trong', 'màn hình', 'người', 'bạn', 'bé', 'trẻ', 'mẫu mặc', 'phòng', 'khoang', 'khoét', 'lắp đặt', 'khoảng cách', 'trần', 'tường', 'gấp', 'gập', 'xếp gọn',
            'dây', 'đế', 'gót', 'chân', 'tay cầm', 'tay áo', 'quai', 'nắp', 'mặt bàn', 'mặt ghế', 'lưng ghế', 'ống', 'cổ', 'đáy', 'ngăn', 'viền', 'cánh', 'tối đa', 'tối thiểu', 'ít nhất', 'size', 'cỡ'];
        $other = array_filter($other, static fn(string $word): bool => !str_contains(' ' . implode(' ', $own) . ' ', ' ' . $word . ' '));
        $other = '/(?<!\p{L})(?:(?:' . implode('|', $other) . ')(?!\p{L})|(?:từ|đến|dưới|trên|hơn|khoảng|tầm|gần|chừng)\s+\d)/iu';

        $number = '(\d+(?:[.,]\d+)*)';
        $unit = '(cm|mm|m|xăng-?ti-?mét|mét)(?![\p{L}\d²³])';
        $axis = '(?:chiều\s+|bề\s+)?(cao|rộng|ngang|sâu|dày|dài|đường kính)';
        $letter = '(?:(?:chiều\s+)?(?:cao|rộng|ngang|sâu|dày|dài)|[DRCSNLWH])';
        $order = '(' . $letter . '(?:\s*[x×*]\s*' . $letter . '){1,2})';
        $values = $number . '\s*(?:' . $unit . ')?\s*[x×*]\s*' . $number . '\s*(?:' . $unit . ')?(?:\s*[x×*]\s*' . $number . '\s*(?:' . $unit . ')?)?';
        $found = [];
        $clash = false;
        $add = function (string $name, string $value, string $unit) use (&$found, &$clash): void {
            [$key, $label] = $this->dimension_axis($name);
            $cm = $this->dimension_cm($value, $unit);
            if ($key === '' || $cm <= 0) {
                return;
            }
            $clash = $clash || isset($found[$key]) && abs($found[$key]['cm'] - $cm) > 0.01;
            $found[$key] ??= ['name' => $label, 'cm' => $cm];
        };
        $more = [];
        foreach ($pieces as $piece) {
            if (!preg_match('/\d/', $piece)) {
                continue;
            }
            foreach ([
                'Nặng' => '/(?<!\p{L})(?:trọng lượng|khối lượng|cân nặng|nặng)(?:\s+(?:tịnh|sản phẩm|máy))?\s*(?:\((kg|g)\))?\s*(?:[:|]|là)?\s*' . $number . '\s*(kg|g|gram)?(?![\p{L}\d]|\s*[-–~]\s*\d)/iu',
                'Dung tích' => '/(?<!\p{L})dung tích\s*(?:\((ml|lít|l)\))?\s*(?:[:|]|là)?\s*' . $number . '\s*(ml|lít|l)?(?![\p{L}\d]|\s*[-–~]\s*\d)/iu',
            ] as $name => $pattern) {
                if (!preg_match($other, $piece) && !preg_match('/chịu|tải trọng/iu', $piece) && preg_match($pattern, $piece, $m) && ($of = mb_strtolower(($m[3] ?? '') ?: $m[1])) !== '') {
                    $value = $m[2] . ' ' . (['gram' => 'g', 'l' => 'lít'][$of] ?? $of);
                    $more[$name] = isset($more[$name]) && $more[$name] !== $value ? '' : $value;
                }
            }
            if (preg_match($other, $piece)) {
                continue;
            }
            // "D x R x C: 160 x 75 x 135 cm", hoặc tên các chiều đứng sau số.
            $names = $set = null;
            if (preg_match('/(?<!\p{L})' . $order . '(?!\p{L})([^\d]{0,24})' . $values . '/iu', $piece, $m)) {
                [$names, $hint, $set] = [$m[1], $m[2], array_slice($m, 3)];
            } elseif (preg_match('/' . $values . '\s*\(?\s*' . $order . '(?!\p{L})/iu', $piece, $m)) {
                [$names, $hint, $set] = [$m[7], '', array_slice($m, 1, 6)];
            }
            if ($set) {
                $names = preg_split('/\s*[x×*]\s*/u', $names);
                $numbers = array_values(array_filter([$set[0] ?? '', $set[2] ?? '', $set[4] ?? ''], 'strlen'));
                $units = array_values(array_filter([$set[1] ?? '', $set[3] ?? '', $set[5] ?? ''], 'strlen'));
                if (!$units && preg_match('/(?<!\p{L})' . $unit . '/iu', $hint, $m)) {
                    $units = [$m[1]];
                }
                if (count($names) === count($numbers) && $units && count(array_unique(array_map(fn(string $name): string => $this->dimension_axis($name)[0], $names))) === count($names)) {
                    foreach ($names as $i => $name) {
                        $add($name, $numbers[$i], count($units) === count($numbers) ? $units[$i] : end($units));
                    }
                }
                continue;
            }
            // "Chiều cao: 135 cm", "Máy cao 135 cm, rộng 75 cm": từng chiều một.
            preg_match_all('/(?:^|(?<=[\s,;:(|]))' . $axis . '(?:\s+(?:tổng thể|sản phẩm|tổng|máy|thân máy))?\s*(?:\(' . $unit . '\))?\s*(?:[:|]|là)?\s*' . $number . '(?!\d)(?:\s*' . $unit . ')?(?!\s*[-–~]\s*\d)/iu', $piece, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
            $units = array_values(array_unique(array_filter(array_map(static fn(array $m): string => mb_strtolower((string) (($m[4][0] ?? '') ?: ($m[2][0] ?? ''))), $all))));
            foreach ($all as $m) {
                $before = trim(substr($piece, 0, $m[0][1]));
                // "Quạt cao 40 cm" là của sản phẩm; "kệ phụ cao 5 cm" thì chưa chắc.
                if ($before !== '' && !preg_match('/^(?:chiều|bề|đường)\s/iu', $m[0][0]) && !preg_match('/(?:[,;:(|x×]|kích thước|và|có)$/iu', $before)
                    && !in_array(mb_strtolower((string) preg_replace('/^.*[^\p{L}\d]/u', '', $before)), $own, true)) {
                    continue;
                }
                $of = (string) (($m[4][0] ?? '') ?: (($m[2][0] ?? '') ?: (count($units) === 1 ? $units[0] : '')));
                if ($of !== '') {
                    $add($m[1][0], $m[3][0], $of);
                }
            }
        }
        if ($clash || count(array_diff_key($found, ['sau' => 1])) < 2) {
            return [];
        }

        $title = trim((string) preg_replace('/^[\d.\s]+/', '', $heading));
        if (!preg_match('/^kích thước(?!.*(?:trọng lượng|thông số))/iu', $title) || str_contains($title, '?') || mb_strlen($title) > 36) {
            $title = '';
        }

        return [
            'dims' => $found,
            'more' => array_map(static fn(string $name, string $value): array => ['name' => $name, 'value' => $value], array_keys(array_filter($more)), array_values(array_filter($more))),
            'title' => $title,
        ];
    }

    /** @return array{0: string, 1: string} [chiều: cao | rong | dai | sau, tên in trên ảnh] */
    private function dimension_axis(string $name): array
    {
        $name = trim((string) preg_replace('/^(?:chiều|bề)\s+/iu', '', mb_strtolower(trim($name))));

        return [
            'cao' => ['cao', 'Cao'], 'c' => ['cao', 'Cao'], 'h' => ['cao', 'Cao'],
            'rộng' => ['rong', 'Rộng'], 'ngang' => ['rong', 'Ngang'], 'r' => ['rong', 'Rộng'], 'n' => ['rong', 'Ngang'], 'w' => ['rong', 'Rộng'], 'đường kính' => ['rong', 'Đường kính'],
            'dài' => ['dai', 'Dài'], 'd' => ['dai', 'Dài'], 'l' => ['dai', 'Dài'],
            'sâu' => ['sau', 'Sâu'], 's' => ['sau', 'Sâu'], 'dày' => ['sau', 'Dày'],
        ][$name] ?? ['', ''];
    }

    private function dimension_cm(string $value, string $unit): float
    {
        $unit = mb_strtolower($unit);
        $rate = $unit === 'mm' ? 0.1 : (in_array($unit, ['m', 'mét'], true) ? 100 : 1);
        // "1.200 mm" là một nghìn hai trăm; "1.2 m" là một phẩy hai.
        $value = $rate < 100 && preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/', $value) ? str_replace(['.', ','], '', $value) : str_replace(',', '.', $value);

        return is_numeric($value) ? round((float) $value * $rate, 2) : 0;
    }

    // ─── Dựng ảnh ──────────────────────────────────────────────────────────────

    /** Cắt sát phần thấy rõ của sản phẩm, để đường đo chạm đúng mép. */
    private function dimension_trim(Imagick $image): ?Imagick
    {
        try {
            $small = clone $image;
            $small->thumbnailImage(400, 0);
            [$w, $h] = [$small->getImageWidth(), $small->getImageHeight()];
            $raw = $small->exportImagePixels(0, 0, $w, $h, 'A', Imagick::PIXEL_CHAR);
            [$left, $top, $right, $bottom] = [$w, $h, -1, -1];
            for ($y = 0; $y < $h; $y++) {
                $row = array_keys(array_filter(array_slice($raw, $y * $w, $w), static fn($alpha): bool => $alpha > 70));
                if (count($row) > 1) {
                    [$left, $right, $top, $bottom] = [min($left, $row[0]), max($right, end($row)), min($top, $y), $y];
                }
            }
            if ($right <= $left || $bottom <= $top) {
                return null;
            }
            [$sx, $sy] = [$image->getImageWidth() / $w, $image->getImageHeight() / $h];
            $cut = clone $image;
            $cut->cropImage((int) round(($right - $left + 1) * $sx), (int) round(($bottom - $top + 1) * $sy), (int) round($left * $sx), (int) round($top * $sy));
            $cut->setImagePage(0, 0, 0, 0);

            return $cut;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Chiều nào nằm ngang, chiều nào đứng trên ảnh: cặp có tỷ lệ gần tỷ lệ sản phẩm trên ảnh nhất.
     * Chiều còn lại là chiều sâu, chỉ ghi ở cột chữ. Không cặp nào khớp (lệch quá 20%): mảng rỗng.
     *
     * @return array{0?: array{name: string, cm: float}, 1?: array{name: string, cm: float}, 2?: ?array{name: string, cm: float}} [ngang, đứng, sâu]
     */
    private function dimension_fit(array $dims, float $ratio): array
    {
        $best = [];
        $least = log(1.2);
        foreach (isset($dims['cao']) ? ['cao'] : ['dai', 'rong'] as $v) {
            foreach (['rong', 'dai'] as $h) {
                if ($h === $v || !isset($dims[$h], $dims[$v])) {
                    continue;
                }
                $off = abs(log($ratio * $dims[$v]['cm'] / $dims[$h]['cm']));
                if ($off <= $least) {
                    $least = $off;
                    $best = [$dims[$h], $dims[$v], array_values(array_diff_key($dims, [$h => 1, $v => 1]))[0] ?? null];
                }
            }
        }

        return $best;
    }

    /**
     * Ảnh tách nền dùng được để đo: tỷ lệ khớp số đo, chụp thẳng và thấy đủ sản phẩm. Ảnh chụp chéo có khi tình cờ
     * khớp tỷ lệ, nên phải nhờ AI xem góc chụp. AI không trả lời được thì coi như không dùng được: đo sai hại hơn thiếu ảnh.
     */
    private function dimension_photo_ok(Imagick $image, array $extra, int $partner_id): bool
    {
        $trimmed = $this->dimension_trim($image);
        if (!$trimmed || !$this->dimension_fit($extra['dims'] ?? [], $trimmed->getImageWidth() / max(1, $trimmed->getImageHeight()))) {
            return false;
        }
        try {
            $trimmed->setImageBackgroundColor('#d9dde3');
            $flat = $trimmed->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $flat->borderImage('#d9dde3', (int) round($flat->getImageWidth() * .08), (int) round($flat->getImageHeight() * .08));
            $flat->thumbnailImage(768, 768, true);
            $flat->setImageFormat('jpeg');
            $flat->setImageCompressionQuality(85);
            $jpeg = $flat->getImageBlob();
        } catch (Throwable) {
            return false;
        }
        $system = <<<'SYSTEM'
        Bạn xem ảnh một sản phẩm đã tách nền để quyết định có kẻ được đường đo chiều rộng và chiều cao lên ảnh không.
        - view: "straight" khi máy ảnh nhìn thẳng vuông góc vào mặt trước, mặt sau hoặc mặt bên, chỉ thấy một mặt chính (thấy rất ít mặt trên hoặc mặt dưới vẫn là straight). "angled" khi chụp chéo góc: thấy rõ hai mặt đứng kề nhau, hoặc chiều dài của sản phẩm chạy xiên vào trong ảnh. "top" khi nhìn từ trên xuống.
          Vật tròn xoay như chai, cốc, bình, chậu nhìn ngang thân là straight. Quần áo, túi trải phẳng nhìn vuông góc là straight.
        - cropped: true khi sản phẩm bị cắt cụt ở mép: một phần thân biến mất theo một đường thẳng đứng hoặc ngang.
        Chỉ trả về JSON, không giải thích: {"view": "", "cropped": false}
        SYSTEM;
        $gemini = new SOCGemini();
        $key = $this->getApiKeyContent($partner_id);
        if ($key) {
            $gemini->setDefaultAPIKey($key);
        }
        $response = $gemini->generate_content_image_AI(['Ảnh sản phẩm này chụp góc nào?'], ['mimeType' => 'image/jpeg', 'data' => base64_encode($jpeg)], $system);
        $data = is_string($response) && $this->is_valid_response($response) ? $this->handle_gemini_json($response) : null;

        return is_array($data) && ($data['view'] ?? '') === 'straight' && ($data['cropped'] ?? null) === false;
    }

    private function dimension_title(array $d): string
    {
        if (!preg_match('/^(?:kích thước)?$/iu', trim($d['extra']['title'], ' :'))) {
            return $this->card_ucfirst($d['extra']['title']);
        }
        $name = $d['product'];
        // Từ khoá dạng câu tìm kiếm ("giá máy…", "… nào tốt") không phải tên sản phẩm.
        $usable = $name !== '' && mb_strlen($name) <= 26 && !preg_match('/(?<!\p{L})(?:giá|mua|bán|tốt|nào|cách|review|đánh giá|là gì|nên|bao nhiêu|kích thước|rẻ|chính hãng|top)(?!\p{L})/iu', $name);

        return 'Kích thước ' . ($usable ? $name : 'sản phẩm');
    }

    private function tpl_dimension_lines(array $d): string
    {
        [$W, $V, $D] = $d['fit'];
        $c = $d['catalog'];
        $H = $d['h'];
        $r = $d['ratio'];
        $p = static fn(float $v): string => (string) round($v, 1);
        $num = static fn(float $v): string => str_replace('.', ',', (string) round($v, 1));
        $tag = in_array($c, ['organic', 'playful'], true);
        $bold = $c === 'bold';
        $wide = $r > 1.5;

        $title = $this->dimension_title($d);
        $rest = trim((string) preg_replace('/^Kích thước\s+/u', '', $title));
        // Tên dài thì xuống thêm một dòng, chia ở chỗ hai dòng gần bằng nhau nhất.
        $lines = [$rest];
        if (mb_strlen($rest) > 14) {
            $words = explode(' ', $rest);
            $least = 99;
            for ($i = 1; $i < count($words); $i++) {
                $pair = [implode(' ', array_slice($words, 0, $i)), implode(' ', array_slice($words, $i))];
                if (max(array_map('mb_strlen', $pair)) < $least) {
                    [$least, $lines] = [max(array_map('mb_strlen', $pair)), $pair];
                }
            }
        }

        // Vùng của sản phẩm: bên phải cột chữ, hoặc cả bề ngang dưới tiêu đề khi sản phẩm nằm dài.
        $long = max(array_map('mb_strlen', $lines)) > 9;
        [$sx, $sw] = $wide ? [72, 1456] : ($long ? [590, 950] : ($bold ? [556, 984] : [530, 1010]));
        $top = $wide ? 262 : ($bold ? 64 : ($tag ? 68 : 76));
        $floor = $H - ($wide ? 206 : ($bold ? 204 : ($tag ? 188 : ($c === 'glass' ? 184 : 166))));

        // Số đo chiều cao là chữ lớn nhất trên ảnh: sản phẩm lấy đủ chỗ trước, phần bề ngang còn lại dành cho con số.
        $digits = $num($V['cm']);
        $ems = mb_strlen($digits) * (['bold' => .5, 'luxury' => .53, 'editorial' => .57][$c] ?? .635) - (str_contains($digits, ',') ? ($bold ? .26 : .33) : 0);
        $around = $bold ? 190 : ($tag ? 200 : 165);
        $size = mb_strlen($digits) > 4 ? ($bold ? 136 : 84) : ($bold ? 170 : 100);
        $label = mb_strlen($W['name']) * 17 + mb_strlen($num($W['cm'])) * 42 + ($tag ? 160 : 110);
        $k = ($floor - $top) / $V['cm'];
        $k = min($k, ($sw - $around - $ems * $size) / ($V['cm'] * $r));
        $ph = $V['cm'] * $k;
        $pw = $ph * $r;
        $size = max($size, min(['bold' => 270, 'luxury' => 240, 'editorial' => 225, 'organic' => 150, 'playful' => 150][$c] ?? 200, ($sw - $around - $pw) / $ems, $ph * .5));
        // Khung cao mà sản phẩm bị giới hạn bởi bề ngang: nhấc mặt sàn lên cho cân.
        $floor -= (int) min(max(0, $H - 900) * .6, max(0, $floor - $top - $ph) * .4);
        $px = $sx + max(0, $sw - $around - $pw - $ems * $size) / 2;
        // Nhãn chiều ngang rộng hơn sản phẩm thì nhích sản phẩm sang phải cho nhãn không lấn cột chữ.
        $px = max($px, min($sx + ($label - $pw) / 2, $sx + $sw - $around - $pw - $ems * $size));
        $py = $floor - $ph;
        $right = $px + $pw;

        // Điểm xa nhất của sản phẩm về mỗi phía: đường gióng xuất phát từ đó.
        [$first, $last, $far] = [$d['outline'][0], $d['outline'][1], $d['outline'][1]];
        foreach ($d['outline'] as $i => $point) {
            if ($i % 2 === 0 && $point[0] < $first[0]) {
                $first = $point;
            } elseif ($i % 2 && $point[0] >= $far[0]) {
                $far = $point;
            }
        }
        $hx = $right + ($bold ? 64 : 52);
        $on = $tag && $pw > $label + 150;
        $wy = $floor + ($on ? 66 : ($bold ? 44 : 36));
        $draw = '<path class="ex" d="M' . $p($px + $last[0] * $pw + 8) . ' ' . $p($py) . 'H' . $p($hx + 18) . 'M' . $p($right + 6) . ' ' . $floor . 'H' . $p($hx + 18)
            . 'M' . $p($px) . ' ' . $p($py + $first[1] * $ph + 8) . 'V' . $p($wy + 18) . 'M' . $p($right) . ' ' . $p($py + $far[1] * $ph + 8) . 'V' . $p($wy + 18) . '"/>';
        $inset = $bold ? min(40, $pw / 2 - 1, $ph / 2 - 1) : 0;
        foreach (in_array($c, ['organic', 'playful'], true) ? ['d1', 'd2'] : ['d1'] as $class) {
            $draw .= '<path class="' . $class . '" d="M' . $p($hx) . ' ' . $p($py + $inset) . 'V' . $p($floor - $inset) . 'M' . $p($px + $inset) . ' ' . $p($wy) . 'H' . $p($right - $inset) . '"/>';
        }
        foreach ([[$hx, $py, 0], [$right, $wy, 90], [$hx, $floor, 180], [$px, $wy, 270]] as [$x, $y, $turn]) {
            $draw .= '<path class="mu" transform="translate(' . $p($x) . ' ' . $p($y) . ')' . ($c === 'editorial' ? '' : ' rotate(' . $turn . ')') . '" d="' . match ($c) {
                'bold' => 'M0 0L30 46H-30z',
                'editorial' => 'M-15 15L15-15',
                'luxury' => 'M0-13L13 0 0 13-13 0z',
                'minimal' => 'M-17 0H17',
                default => (static fn(int $q): string => "M-{$q} 0a{$q} {$q} 0 1 0 " . 2 * $q . " 0a{$q} {$q} 0 1 0-" . 2 * $q . ' 0z')(['organic' => 11, 'tech' => 7, 'glass' => 10, 'playful' => 15][$c]),
            } . '"/>';
        }

        $scene = $this->dimension_scene($c, $H, $floor, $wide, [$px, $py, $pw, $ph], $hx, max($label, $pw) / 2, $k, $sx);

        $value = static fn(array $dim): string => '<b>' . $num($dim['cm']) . '</b><u>cm</u>';
        $numbers = '<div class="so v" style="left:' . $p($hx + ($bold ? 46 : 30)) . 'px;top:' . $p(min(($py + $floor) / 2, $floor - $size * .62 - ($tag ? 50 : 34))) . 'px"><em>' . $V['name'] . '</em><span style="--co:' . $p($size) . 'px">' . $value($V) . '</span></div>'
            . '<div class="so h" style="left:' . $p($px + $pw / 2) . 'px;top:' . $p($wy + ($on ? 0 : ($bold ? 78 : ($tag ? 70 : 62)))) . 'px"><span><em>' . $W['name'] . '</em>' . $value($W) . '</span></div>';

        // Chiều sâu không vẽ được trên ảnh chụp thẳng: hộp phối cảnh đúng tỷ lệ ba chiều, cạnh sâu tô đậm.
        $list = '';
        if ($D) {
            $box = '';
            if (!$wide) {
                [$a, $b, $dx, $dy] = [$W['cm'], $V['cm'], $D['cm'] * .62, $D['cm'] * .36];
                $q = min(200 / ($a + $dx), ($H > 1000 ? 190 : ($bold ? (count($lines) < 2 ? 140 : 84) : (count($lines) < 2 ? 190 : 150))) / ($b + $dy));
                [$a, $b, $dx, $dy] = [$a * $q, $b * $q, $dx * $q, $dy * $q];
                $box = '<svg width="' . $p($a + $dx + 20) . '" height="' . $p($b + $dy + 20) . '" viewBox="-10 ' . $p(-$dy - 10) . ' ' . $p($a + $dx + 20) . ' ' . $p($b + $dy + 20) . '"><path class="mat1" d="M0 0H' . $p($a) . 'V' . $p($b) . 'H0z"/><path class="mat2" d="M0 0L' . $p($dx) . ' ' . $p(-$dy) . 'H' . $p($a + $dx) . 'L' . $p($a) . ' 0z"/><path class="mat3" d="M' . $p($a) . ' 0L' . $p($a + $dx) . ' ' . $p(-$dy) . 'V' . $p($b - $dy) . 'L' . $p($a) . ' ' . $p($b) . 'z"/><path class="hop" d="M0 0H' . $p($a) . 'V' . $p($b) . 'H0zM0 0L' . $p($dx) . ' ' . $p(-$dy) . 'H' . $p($a + $dx) . 'V' . $p($b - $dy) . 'L' . $p($a) . ' ' . $p($b) . 'M' . $p($a) . ' 0L' . $p($a + $dx) . ' ' . $p(-$dy) . '"/><path class="canh" d="M' . $p($a) . ' ' . $p($b) . 'L' . $p($a + $dx) . ' ' . $p($b - $dy) . '"/></svg>';
            }
            $list .= $box . '<p><em>' . $D['name'] . '</em><strong>' . $num($D['cm']) . ' cm</strong></p>';
        }
        $more = array_slice($d['extra']['more'], 0, $D ? 1 : 2);
        foreach ($more as $item) {
            $list .= '<p><em>' . $this->tpl_e($item['name']) . '</em><strong>' . $this->tpl_e($item['value']) . '</strong></p>';
        }

        // Bóng chỉ rộng bằng phần chân chạm sàn.
        $feet = array_column(array_filter($d['outline'], static fn(array $point): bool => $point[1] > .93), 0) ?: [0, 1];
        $foot = [min($feet) * $pw, max($feet) * $pw];

        return $scene . '<i class="bong" style="left:' . $p($px + $foot[0]) . 'px;top:' . ($floor - 12) . 'px;width:' . $p($foot[1] - $foot[0]) . 'px"></i>'
            . '<img class="sp" alt="" src="' . $d['image'] . '" style="left:' . $p($px) . 'px;top:' . $p($py) . 'px;width:' . $p($pw) . 'px"><svg class="do" viewBox="0 0 1600 ' . $H . '">' . $draw . '</svg>' . $numbers
            . '<h1' . (count($lines) > 1 && !$wide ? ' class="ba"' : '') . ' data-w="' . ($wide ? 1456 - 230 * (count($more) + ($D ? 1 : 0)) : round(($sx - (['editorial' => 146, 'glass' => 146, 'luxury' => 172, 'minimal' => 122][$c] ?? 90)) / (count($lines) > 1 ? .84 : 1))) . '">'
            . ($wide ? $this->tpl_e($title) : 'Kích thước<br>' . implode('<br>', array_map(fn(string $line): string => $this->tpl_e($line), $lines))) . '</h1>'
            . '<div class="ds' . ($wide ? ' ngang' : '') . '"' . ($wide ? '' : ' style="bottom:' . ($H - $floor + ($bold || $c === 'playful' ? 34 : 6)) . 'px"') . '>' . $list . '</div>';
    }

    /**
     * Phông nền riêng của từng bộ, dựng theo đúng chỗ đứng và cỡ của sản phẩm.
     *
     * @param float[] $at [trái, trên, rộng, cao] của sản phẩm
     */
    private function dimension_scene(string $c, int $H, int $floor, bool $wide, array $at, float $hx, float $half, float $k, int $sx): string
    {
        [$px, $py, $pw, $ph] = $at;
        $middle = $px + $pw / 2;
        $box = static fn(string $class, float $x, float $y, float $w, float $h, string $inner = ''): string => '<div class="canh-nen ' . $class . '" style="left:' . round($x, 1) . 'px;top:' . round($y, 1) . 'px;width:' . round($w, 1) . 'px;height:' . round($h, 1) . 'px">' . $inner . '</div>';
        switch ($c) {
            case 'minimal':
                // Khung trắng chính là hình chữ nhật cao x rộng đang được đo.
                return $box('khung', $px, $py, $pw, $ph);
            case 'editorial':
                $y = $wide ? $py : 0;
                $x = $wide ? 0 : max($sx - 24, $px - 90);

                return $box('mang', $x, $y, 1600 - $x, $floor - $y);
            case 'glass':
                $x = $wide ? 40 : max($sx - 34, min($px, $middle - $half) - 40);
                $y = $wide ? $py - 34 : 30;

                return $box('kinh', $x, $y, 1560 - $x, min($H - 26, $floor + 160) - $y);
            case 'organic':
                $size = $wide ? $ph * 1.5 : min($ph * 1.02, 760);

                return $box('dia', $middle - $size / 2, $floor - $size * ($wide ? .8 : .93), $size, $size)
                    . '<svg class="canh-nen" style="left:0;top:0;width:1600px;height:' . $H . 'px" viewBox="0 0 1600 ' . $H . '"><path class="doi" d="M0 ' . ($floor + 22) . 'Q' . round($middle) . ' ' . ($floor - 36) . ' 1600 ' . ($floor + 16) . 'V' . $H . 'H0z"/></svg>';
            case 'tech':
                // Lưới đúng tỷ lệ với sản phẩm: đếm ô là ra cỡ thật.
                $cell = 100;
                foreach ([.5, 1, 2, 5, 10, 20, 50, 100] as $unit) {
                    if ($unit * $k >= 44) {
                        $cell = $unit;
                        break;
                    }
                }
                $step = $cell * $k;
                $x = $wide ? 0 : $sx - 30;
                $y = $wide ? $py - 24 : 0;

                return '<div class="canh-nen luoi' . ($wide ? ' ngang' : '') . '" style="left:' . round($x, 1) . 'px;top:' . round($y, 1) . 'px;right:0;height:' . round($floor - $y + 1, 1) . 'px;background-size:' . round($step, 2) . 'px ' . round($step, 2) . 'px;background-position:' . round($px - $x, 1) . 'px 100%"></div>'
                    . '<p class="ty-le" style="' . ($wide ? 'right' : 'left') . ':72px;top:' . ($floor + 44) . 'px"><i></i>Mỗi ô ' . str_replace('.', ',', (string) $cell) . ' cm</p>';
            case 'luxury':
                $x = max(40, $px - 56);
                $left = $wide ? 0 : min($middle - $half - 30, $px - 90);
                $edge = $wide ? 1600 : max($middle + $half + 50, $hx + 56);

                return $box('hoc', $x, max(24, $py - 44), $px + $pw + 26 - $x, $floor - max(24, $py - 44)) . $box('be', $left, $floor, $edge - $left, $H - $floor);
            default:
                return $box('san', 0, $floor, 1600, $H - $floor);
        }
    }

    private function card_dimension_css(array $d): string
    {
        $c = $d['catalog'];
        $colors = $d['colors'];
        $yellow = $c === 'bold' && $this->card_color_clash($colors, '#ffd21f', 23000);
        $orange = $c === 'playful' && $this->card_color_clash($colors, '#ff8d5c', 23000);
        // Sản phẩm trắng trên nền gần trắng: nền đậm hơn một bậc.
        $pale = $colors['lum'] > 0.78 ? 'var(--seed-light)' : '';
        $skin = [
            'minimal' => '.stage{--do:var(--seed-deep);background:' . ($pale ?: 'var(--surface)') . '}.khung{background:' . ($colors['lum'] > 0.6 ? 'color-mix(in srgb,var(--seed-light) 55%,#fff)' : '#fff') . '}.sp{filter:none}.d1{stroke-width:4}',
            'editorial' => '.stage{--do:#111722;--ink:#111722;color:#111722;background:#f4f5f6}.mang{background:color-mix(in srgb,var(--seed-light) 62%,#e6e9ed)}h1{font-style:italic;font-size:92px}.so b,.ds strong{font-style:italic;font-weight:700}.so u{margin-left:18px}.so.h b{font-size:82px}.d1{stroke-width:2}.mu{stroke-width:4}.ex{stroke-width:1.5;stroke-dasharray:none;opacity:.45}',
            'bold' => '.stage{--do:#e8400c;--sc:#111722;--ink:#111722;color:#111722;' . ($yellow ? '--nen:#6cbcf2;background:#9ed8ff' : '--nen:#ffb000;background:#ffd21f') . '}.san{background:var(--nen)}h1{font-size:112px;line-height:1.1;top:54px}.d1{stroke-width:22}.mu{stroke:none;fill:var(--do)}.so.h b{font-size:96px}.so em{font-size:38px}.ds strong{font-size:68px}.ex{stroke:#111722;stroke-width:2.5}',
            'glass' => '.stage{--do:#2447ab;--sc:#16306f;--ink:#1a273c;color:#1a273c;background:radial-gradient(720px 560px at 34% 100%,#5f8df0,transparent 74%),radial-gradient(820px 620px at 98% 0,#a184f2,transparent 74%),radial-gradient(700px 520px at 100% 100%,#6fd6e4,transparent 72%),#dbe5fa}.kinh{border-radius:44px;background:linear-gradient(135deg,rgba(255,255,255,.78),rgba(255,255,255,.42) 60%,rgba(255,255,255,.6));border:2px solid rgba(255,255,255,.95);box-shadow:0 30px 70px rgba(34,52,130,.24),inset 0 0 50px rgba(255,255,255,.5)}.d1{stroke-width:7;stroke-linecap:round}.mu{fill:#fff;stroke-width:6}',
            'organic' => '.stage{--do:#8a5a24;--sc:#3b2a10;--ink:#2c3320;color:#2c3320;background:#d8dfc6}.dia{border-radius:50%;background:#f4ecd4}.doi{fill:#adbd90}.ds em,.so em{font-weight:750}.d1{stroke-width:11;stroke-linecap:round}.d2{stroke:#e2c08a;stroke-width:7;stroke-dasharray:7 6}.mu{fill:#f4ecd4;stroke-width:7}.so span{background:#fffaf0;padding:8px 26px 12px;border-radius:14px;box-shadow:0 6px 14px rgba(60,45,10,.22)}.so.v span{margin-top:8px}',
            'tech' => '.stage{--do:#5fe0ff;--sc:#f0fbff;--ink:#dcecf8;background:#0b1a2b}.luoi{background-image:linear-gradient(to right,rgba(122,190,232,.34) 1.5px,transparent 1.5px),linear-gradient(to top,rgba(122,190,232,.34) 1.5px,transparent 1.5px);background-color:#193d5b;-webkit-mask-image:linear-gradient(to right,transparent,#000 90px)}.luoi.ngang{-webkit-mask-image:linear-gradient(transparent,#000 60px)}.ty-le{position:absolute;font-size:30px;display:flex;align-items:center;gap:16px}.ty-le i{width:34px;height:34px;border:2px solid #7abee8;background:#1d4666}.sp{filter:brightness(max(1.12,var(--lift))) drop-shadow(0 14px 20px rgba(0,0,0,.45))}.d1{stroke-width:5}.mu{fill:#0b1a2b;stroke-width:4}',
            'playful' => '.stage{--do:#17171f;--sc:#17171f;--ink:#17171f;color:#17171f;background:radial-gradient(rgba(60,60,120,.2) 3px,transparent 3.5px) 0 0/34px 34px,#d9d3ff}.san{background:#8fe0c4;border-top:6px solid #17171f;box-sizing:border-box}h1,.so em,.ds em{font-weight:800}.d1{stroke-width:26;stroke-linecap:round}.d2{stroke:' . ($orange ? '#ffd84d' : '#ff8d5c') . ';stroke-width:14;stroke-linecap:round}.mu{fill:#fff;stroke-width:6}.ex{stroke-width:3.5;stroke-dasharray:2 11}.bong{display:none}.sp{filter:drop-shadow(6px 0 0 #fff) drop-shadow(-6px 0 0 #fff) drop-shadow(0 6px 0 #fff) drop-shadow(0 -6px 0 #fff)}.so span{background:#ffd84d;border:6px solid #17171f;border-radius:24px;padding:8px 26px 12px;box-shadow:7px 7px 0 #17171f}.so.v span{margin-top:10px}.so.h b{font-size:70px}.hop{opacity:1;stroke-width:5}.mat1{fill:#fff;opacity:1}.mat2{fill:#ffd84d;opacity:1}.mat3{fill:#8fe0c4;opacity:1}.canh{stroke:#ff6f3c;stroke-width:13}',
            'luxury' => '.stage{--do:#e0bf80;--sc:#f3dfae;--ink:#f4ecdc;color:#f4ecdc;background:#1a2036}.hoc{box-sizing:border-box;border:2px solid #b99a5f;border-bottom:0;background:radial-gradient(closest-side at 50% 58%,#8d93b5,#4b5479 72%,#3a4367)}.be{background:linear-gradient(#39415f,#232a45);border-top:3px solid #e0bf80;box-sizing:border-box}h1{color:#f3dfae;font-size:96px}.sp{filter:brightness(max(1.12,var(--lift))) drop-shadow(0 16px 18px rgba(0,0,0,.42))}.d1{stroke-width:2.5}.mu{stroke:none;fill:#f3dfae}.so u{margin-left:14px}.so.h b{font-size:88px}',
        ][$c];

        return <<<'CSS'
h1{position:absolute;left:72px;top:66px;font-size:84px;line-height:1.16;letter-spacing:-.025em}p{margin:0}em,u{font-style:normal;text-decoration:none}
.ds{position:absolute;left:72px;width:460px;display:flex;flex-wrap:wrap;align-items:flex-end;column-gap:42px;row-gap:22px}.ds.ngang{left:auto;right:72px;top:72px;width:auto;flex-wrap:nowrap;gap:52px}.ds em{display:block;font-size:32px;line-height:1.35}.ds strong{display:block;font:700 55px/1.15 var(--f-title);white-space:nowrap}.ds.ngang em{font-size:28px}.ds.ngang strong{font-size:50px}.ds svg{display:block;flex:none;overflow:visible;margin-right:200px}.hop{fill:none;stroke:currentColor;stroke-width:2.5;stroke-linejoin:round;opacity:.6}.mat1,.mat2,.mat3{fill:currentColor;opacity:.07}.mat2{opacity:.02}.mat3{opacity:.2}.canh{stroke:var(--do);stroke-width:9;stroke-linecap:round}
.sp,.do,.canh-nen,.bong{position:absolute}.sp{display:block;filter:drop-shadow(0 12px 12px rgba(8,18,44,.2))}.bong{height:24px;border-radius:50%;background:rgba(8,14,30,.42);filter:blur(9px)}.do{left:0;top:0;width:100%;height:100%;fill:none}
.ex{stroke:var(--do);stroke-width:2;stroke-dasharray:3 8;stroke-linecap:round}.d1,.mu{stroke:var(--do);stroke-width:5}
.so{position:absolute;color:var(--sc,var(--do));white-space:nowrap}.so.v{transform:translateY(-50%)}.so.h{transform:translate(-50%,-50%)}.so em{display:block;font-size:36px;line-height:1.2;color:var(--ink)}.so.h em{display:inline;margin-right:14px;font-size:34px}.so b{font:800 var(--co,76px)/1 var(--f-title);letter-spacing:-.03em}.so u{font-size:42px;margin-left:10px}.so.h u{font-size:36px}.so span{display:flex;align-items:baseline}.so.v span{width:max-content}
CSS
            . $skin . '.so b,.ds strong{font-variant-numeric:lining-nums}h1.ba{transform:scale(.84);transform-origin:0 0}';
    }
}
