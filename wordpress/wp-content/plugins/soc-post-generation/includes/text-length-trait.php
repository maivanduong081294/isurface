<?php

/**
 * Đếm độ dài bằng code, vì AI đếm ký tự không chính xác.
 *
 * Giới hạn được đọc từ chính prompt của cấu hình ("50 đến 60 ký tự", "tối đa 155 ký tự", "40-60 từ").
 * Meta title, meta description và mô tả ngắn bị lệch thì gửi lại AI kèm số đã đếm; bài viết chỉ cảnh báo.
 * Prompt không nêu giới hạn thì không kiểm tra.
 *
 * Một giới hạn có dạng ['min' => int, 'max' => int, 'unit' => 'char'|'word']; 0 nghĩa là không giới hạn đầu đó.
 */
trait SOCPostGenerationTextLengthTrait
{
    private const LENGTH_LABELS = [
        'meta_title' => 'Meta title',
        'meta_description' => 'Meta description',
        'short_description' => 'Mô tả ngắn',
        'article' => 'Nội dung bài',
        'keyword_density' => 'Mật độ từ khóa chính',
    ];

    /** Từ mức này trở lên thì câu có từ khóa bị coi là gượng. */
    private const AWKWARD = 0.36;

    /** Cả bài nhận nhiều nhất chừng này câu mở bằng vế đệm có từ khóa, kiểu "Khi tìm hiểu [từ khóa], ...". */
    private const FILLERS = 2;

    private const LENGTH_NUMBER = '(\d{1,3}(?:[.,]\d{3})+|\d+)';

    // ─── Đọc giới hạn trong prompt ─────────────────────────────────────────────

    /**
     * Mọi yêu cầu độ dài trong văn bản, theo thứ tự xuất hiện.
     *
     * @return array[] ['min', 'max', 'unit', 'offset', 'end'], offset tính theo byte.
     */
    private function find_length_rules(string $text): array
    {
        $number = self::LENGTH_NUMBER;
        // "60 từ khóa" không phải độ dài; "100 ký tự đầu" là vị trí.
        $unit = '\s*(k[ýí]\s*tự|characters?|chars?|từ(?!\s+kh[oóòỏõọ])|words?)(?![\p{L}\d])(?!\s+đầu)';
        $between = '\s*(?:ký tự|kí tự|từ)?\s*(?:-|–|—|đến|tới|to)\s*';
        preg_match_all(
            "/(?<![\\d.,]){$number}{$between}{$number}{$unit}"
                . "|(?:(tối đa|không quá|không vượt quá|không dài quá|dưới|ít hơn|nhiều nhất|<=|≤|<|max|under|up to|at most"
                . "|tối thiểu|ít nhất|không dưới|không ít hơn|trên|nhiều hơn|>=|≥|>|min|at least|over|khoảng|tầm|about|around)\\s*)?(?<![\\d.,]){$number}{$unit}/iu",
            $text,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE
        );

        $rules = [];
        foreach ($matches as $match) {
            $value = static fn(int $index): string => (string) ($match[$index][0] ?? '');
            $int = static fn(int $index): int => (int) preg_replace('/\D/', '', $value($index));
            [$offset, $end] = [$match[0][1], $match[0][1] + strlen($match[0][0])];
            // Giới hạn của từng câu, từng đoạn không phải độ dài của cả phần.
            $line_start = (int) strrpos("\n" . substr($text, 0, $offset), "\n");
            if (preg_match('/(?:mỗi|từng|một)\s+(?:câu|ý|đoạn|mục|dòng|thẻ|phần|h[2-6])(?![\p{L}])|each|per sentence/iu', substr($text, $line_start, $offset - $line_start))) {
                continue;
            }

            if ($value(1) !== '') {
                [$min, $max, $type] = [$int(1), $int(2), $value(3)];
            } else {
                [$size, $type, $word] = [$int(5), $value(6), mb_strtolower($value(4), 'UTF-8')];
                [$min, $max] = match (true) {
                    in_array($word, ['tối thiểu', 'ít nhất', 'không dưới', 'không ít hơn', 'trên', 'nhiều hơn', '>=', '≥', '>', 'min', 'at least', 'over'], true) => [$size, 0],
                    in_array($word, ['khoảng', 'tầm', 'about', 'around', ''], true) => [(int) ceil($size * 0.9), (int) floor($size * 1.1)],
                    default => [0, $size],
                };
            }
            if ($max && $min > $max) {
                continue;
            }
            $rules[] = [
                'min' => $min,
                'max' => $max,
                'unit' => preg_match('/^(?:từ|word)/iu', $type) ? 'word' : 'char',
                'offset' => $offset,
                'end' => $end,
            ];
        }

        return $rules;
    }

    /** Yêu cầu đầu tiên, bổ sung đầu còn thiếu từ các yêu cầu sau ("tối thiểu 50 ký tự… tối đa 60 ký tự"). */
    private function merge_length_rules(array $rules): array
    {
        $limit = [];
        foreach ($rules as $rule) {
            if (!$limit) {
                $limit = ['min' => $rule['min'], 'max' => $rule['max'], 'unit' => $rule['unit']];
            } elseif ($rule['unit'] === $limit['unit']) {
                if (!$limit['max'] && $rule['max'] >= $limit['min']) {
                    $limit['max'] = $rule['max'];
                }
                if (!$limit['min'] && $rule['min'] <= $limit['max']) {
                    $limit['min'] = $rule['min'];
                }
            }
        }

        return $limit;
    }

    /** @return array<string, array> Giới hạn của meta_title và meta_description nêu trong prompt meta. */
    private function parse_meta_lengths(string $prompt): array
    {
        $subject_pattern = '(?:(?<title>(?:meta|seo)\s*title|thẻ\s+title|title|tiêu\s+đề)|(?<description>(?:meta|seo)\s*description|description|mô\s+tả))(?![\p{L}])';
        preg_match_all("/{$subject_pattern}/iu", $prompt, $subjects, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $name = static fn(array $match): string => ($match['title'][1] ?? -1) >= 0 && $match['title'][0] !== '' ? 'meta_title' : 'meta_description';

        $rules = ['meta_title' => [], 'meta_description' => []];
        foreach ($this->find_length_rules($prompt) as $rule) {
            // "tối đa 60 ký tự cho title"; còn lại là phần được nhắc tới gần nhất phía trước.
            $subject = '';
            if (preg_match("/^\\s*(?:cho|với|đối với|for)\\s+(?:thẻ\\s+)?{$subject_pattern}/iu", substr($prompt, $rule['end'], 80), $after)) {
                $subject = ($after['title'] ?? '') !== '' ? 'meta_title' : 'meta_description';
            } else {
                foreach ($subjects as $match) {
                    if ($match[0][1] < $rule['offset']) {
                        $subject = $name($match);
                    }
                }
            }
            if ($subject !== '') {
                $rules[$subject][] = $rule;
            }
        }

        return array_filter(array_map([$this, 'merge_length_rules'], $rules));
    }

    /** Giới hạn số từ của cả bài: yêu cầu đầu tiên từ 300 từ trở lên; nới mức thấp nhất nếu prompt cho phép ngắn hơn. */
    private function parse_article_length(string $prompt): array
    {
        $rules = array_values(array_filter(
            $this->find_length_rules($prompt),
            static fn(array $rule): bool => $rule['unit'] === 'word' && max($rule['min'], $rule['max']) >= 300
        ));
        $limit = $this->merge_length_rules($rules);
        foreach ($rules as $rule) {
            if ($rule['min'] && !$rule['max'] && $rule['min'] < $limit['min']) {
                $limit['from'] ??= $limit['min']; // Mức nhắm vẫn là mức đầu tiên.
                $limit['min'] = $rule['min'];
            }
        }

        // "1.200 đến 1.800 từ, tối đa 2.000 từ": 1.800 là mức nhắm, 2.000 là mức được dài tới khi thiếu chỗ.
        $cap = max([0, ...array_column($rules, 'max')]);
        if (!empty($limit['max']) && $cap > $limit['max'] && $cap <= $limit['max'] * 1.3) {
            $limit['cap'] = $cap;
        }

        return $limit;
    }

    /** Số từ nhiều nhất bài được phép có. Prompt không ghi mức riêng thì cho lệch 10%: ép đúng số từ dễ làm bài lan man. */
    private function length_cap(array $limit): int
    {
        return (int) ($limit['cap'] ?? ($limit['max'] ?: $limit['min']) * 1.1);
    }

    /** @return array<string, array> Giới hạn áp dụng cho bài này. */
    private function get_length_limits(int $post_id): array
    {
        $prompts = $this->get_article_prompt_config_for_post($post_id);
        // Prompt outline cho chọn cỡ bài: từ lúc có dàn ý, giới hạn là đúng cỡ đã chọn.
        $size = get_post_meta($post_id, 'pg_article_size', true);
        $size = is_array($size) && count($size) === 2 ? ['min' => (int) $size[0], 'max' => (int) $size[1], 'unit' => 'word'] : [];

        return array_filter($this->parse_meta_lengths((string) ($prompts['meta_prompt'] ?? '')) + [
            'short_description' => $this->merge_length_rules($this->find_length_rules($this->get_excerpt_prompt($post_id))),
            // Bài sản phẩm: độ dài do code đặt theo lượng dữ liệu, xem product_length_limit().
            'article' => $this->is_product_article($post_id)
                ? $this->product_length_limit($post_id)
                : ($size ?: $this->parse_article_length((string) ($prompts['article_prompt'] ?? ''))),
        ]);
    }

    // ─── Độ dài bài: dàn ý và bài viết dùng chung một mức, không gọi thêm AI ───

    /** Khoảng số từ cần nhắm: mức nêu đầu tiên trong prompt, không tính mức thấp nhất đã nới. @return int[] [từ, đến] hoặc rỗng. */
    private function article_word_range(array $limit): array
    {
        if (($limit['unit'] ?? '') !== 'word') {
            return [];
        }
        $min = (int) ($limit['from'] ?? $limit['min']);
        $max = (int) $limit['max'];

        return [$min ?: (int) round($max * 0.7), $max ?: (int) round($min * 1.3)];
    }

    /**
     * Các cỡ bài mà prompt outline cho AI chọn ("bài ngắn 600 đến 900 từ, bài thường 1.200 đến 1.700 từ").
     * Chỉ tính cỡ nằm trong giới hạn của prompt viết bài; ít hơn hai cỡ thì không có gì để chọn.
     *
     * @return array<int, int[]>
     */
    private function article_sizes(string $outline_prompt, array $limit): array
    {
        $sizes = [];
        foreach (($limit['unit'] ?? '') === 'word' ? $this->find_length_rules($outline_prompt) : [] as $rule) {
            if ($rule['unit'] === 'word' && $rule['min'] >= 300 && $rule['max'] && $rule['min'] >= $limit['min'] && (!$limit['max'] || $rule['max'] <= ($limit['cap'] ?? $limit['max']))) {
                $sizes["{$rule['min']}-{$rule['max']}"] = [$rule['min'], $rule['max']];
            }
        }

        return count($sizes) > 1 ? array_values($sizes) : [];
    }

    /** Số từ dự kiến của từng mục lớn trong dàn ý; mục con được cộng vào mục lớn chứa nó. @return array<int, array{name: string, words: int}> */
    private function outline_word_plan(string $outline): array
    {
        $plan = [];
        $name = '';
        [$own, $sub, $in_sub] = [0, 0, false];
        $close = static function () use (&$plan, &$name, &$own, &$sub, &$in_sub): void {
            // Mục lớn ghi tổng rồi mục con ghi lại từng phần thì không cộng hai lần.
            if ($name !== '' && max($own, $sub) > 0) {
                $plan[] = ['name' => $name, 'words' => max($own, $sub)];
            }
            [$own, $sub, $in_sub] = [0, 0, false];
        };
        foreach (preg_split('/\R/u', $outline) ?: [] as $line) {
            $text = trim((string) preg_replace('/^[\s#*>\-–•]+|[*`]+/u', '', wp_strip_all_tags($line)));
            if (preg_match('/số từ dự kiến(.*)$/iu', $text, $rest)) {
                if (!preg_match('/(?:tổng|cộng)[^:]*số từ dự kiến|số từ dự kiến[^:]*(?:tổng|cộng)/iu', $text) && preg_match('/' . self::LENGTH_NUMBER . '(?:\s*(?:-|–|—|đến|tới)\s*' . self::LENGTH_NUMBER . ')?/u', $rest[1], $found)) {
                    $low = (int) preg_replace('/\D/', '', $found[1]);
                    $high = (int) preg_replace('/\D/', '', $found[2] ?? '') ?: $low;
                    $words = intdiv($low + $high, 2);
                    if ($in_sub) {
                        $sub += $words;
                    } else {
                        $own += $words;
                    }
                }
                continue;
            }
            if (!preg_match('/^\s*(#{1,6})\s|<h([1-6])\b|^[\s*\-]*\**\s*h([1-6])\b[^\p{L}]*[:.\-–#\d(]/iu', $line, $heading)) {
                continue;
            }
            // "### H2: ..." là mục lớn: tên thẻ ghi trong dòng đáng tin hơn số dấu thăng.
            $level = preg_match('/^h([1-6])\b/iu', $text, $tag) ? (int) $tag[1] : (int) (($heading[3] ?? '') ?: (($heading[2] ?? '') ?: strlen($heading[1])));
            if ($level >= 3) {
                $in_sub = true;
                continue;
            }
            $close();
            $name = trim((string) preg_replace('/^h[1-6]\b[\s#\d:.()\-–]*/iu', '', $text));
        }
        $close();

        // Dàn ý đặt các mục dưới một tiêu đề chung ("## CẤU TRÚC") hoặc không dùng dấu thăng thì cách đọc trên gộp cả bài thành một mục.
        $words = array_column($plan, 'words');
        if (count($plan) < 4 || max($words) > array_sum($words) * 0.6) {
            $loose = $this->outline_loose_plan($outline);
            if (count($loose) >= 4 && count($loose) > count($plan)) {
                return $loose;
            }
        }

        return $plan;
    }

    /** Tên mục nếu dòng này là tiêu đề của một mục trong dàn ý viết không theo mẫu, không phải thì rỗng. */
    private static function outline_title(string $line): string
    {
        $line = trim(wp_strip_all_tags($line));
        $text = trim((string) preg_replace('/^[\s#*>\-–•]+|[*`]+/u', '', $line));
        $title = trim((string) preg_replace(['/\(\s*(?:số từ dự kiến|h[12]\b)[^)]*\)/iu', '/^(?:\d+[.)]\s*(?=h[1-6]\b))?(?:h[1-6]\b[\s:.\-–]*)?\d*[\s.):\-–]*(?=\p{L}|\d)/iu'], '', $text));

        return preg_match('/^#{1,6}\s|^\*\*.+\*\*(?:\s*\([^)]*\))?$|^[^(]+\(\s*h2\b[^)]*\)$|^[\s\-–•]*(?:\d+[.)]\s*)?h2\s*:/iu', $line)
            && !preg_match('/^(?:số từ dự kiến|cỡ bài|h3\b)/iu', $text) && mb_strlen($title) <= 150 ? $title : '';
    }

    /** AI viết xong dàn ý, tự chê thiếu số từ rồi chép lại cả dàn ý lần nữa: chỉ giữ bản cuối, bỏ bản nháp và phần tự tính ở giữa. */
    private function last_outline_draft(string $outline): string
    {
        $lines = preg_split('/\R/u', $outline) ?: [];
        $seen = [];
        foreach ($lines as $number => $line) {
            $name = mb_strtolower(self::outline_title($line));
            if ($name !== '') {
                $seen[$name][] = $number;
            }
        }
        // Tiêu đề khung như "CẤU TRÚC" có thể lặp lại, nên phải trùng từ ba mục trở lên mới là hai bản.
        $twice = array_filter($seen, static fn(array $at): bool => count($at) > 1);
        if (count($twice) < 3) {
            return $this->marked_final_outline($outline, $lines);
        }
        $first = min(array_map('min', $twice));
        $last = min(array_map('max', $twice));

        return $last > max(array_map(static fn(array $at): int => $at[count($at) - 2], $twice)) ? implode("\n", [...array_slice($lines, 0, $first), ...array_slice($lines, $last)]) : $outline;
    }

    /** Đọc dàn ý không theo mẫu: tên mục là dòng tiêu đề, dòng in đậm hoặc dòng ghi "(H2)" đứng gần nhất phía trên dòng số từ. @return array<int, array{name: string, words: int}> */
    /** AI viết dàn ý, tự kiểm tra rồi ghi lại "cấu trúc cuối cùng" với tên mục khác: chỉ giữ phần thông tin chung và bản cuối. */
    private function marked_final_outline(string $outline, array $lines): string
    {
        $plain = static fn(string $line): string => trim((string) preg_replace('/[\s#*`:>_\-]+/u', ' ', wp_strip_all_tags($line)));
        $marks = array_keys(array_filter($lines, static fn(string $line): bool => preg_match('/^(?:\d+[.)]\s*)?(?:cấu trúc|dàn ý|outline|bản)(?:\s+\p{L}+){0,3}\s+(?:cuối cùng|cuối|hoàn chỉnh|chính thức|đã (?:điều )?chỉnh|sau (?:khi )?(?:điều )?chỉnh)(?:\s*\([^)]*\))?$/iu', $plain($line)) === 1));
        $mark = $marks ? end($marks) : 0;
        if (!$mark || count($this->outline_word_plan(implode("\n", array_slice($lines, $mark)))) < 4) {
            return $outline;
        }
        $old = $this->outline_word_plan(implode("\n", array_slice($lines, 0, $mark)));
        if (count($old) < 4) {
            return $outline;
        }
        foreach (array_slice($lines, 0, $mark, true) as $number => $line) {
            if (mb_stripos($plain($line), $plain($old[0]['name'])) !== false && self::outline_title($line) !== '') {
                return implode("\n", [...array_slice($lines, 0, $number), ...array_slice($lines, $mark)]);
            }
        }

        return $outline;
    }

    private function outline_loose_plan(string $outline): array
    {
        $plan = [];
        $name = '';
        foreach (preg_split('/\R/u', $outline) ?: [] as $line) {
            $line = trim(wp_strip_all_tags($line));
            $text = trim((string) preg_replace('/^[\s#*>\-–•]+|[*`]+/u', '', $line));
            // Dòng cộng tổng ở cuối dàn ý không phải số từ của mục nào.
            if ($text === '' || preg_match('/(?:tổng|cộng)[^:]*số từ dự kiến|số từ dự kiến[^:]*(?:tổng|cộng)/iu', $text)) {
                continue;
            }
            $name = self::outline_title($line) ?: $name;
            // Mỗi mục chỉ lấy dòng số từ đầu tiên.
            if ($name !== '' && preg_match('/số từ dự kiến\D*' . self::LENGTH_NUMBER . '(?:\s*(?:-|–|—|đến|tới)\s*' . self::LENGTH_NUMBER . ')?/iu', $text, $found)) {
                $low = (int) preg_replace('/\D/', '', $found[1]);
                $high = (int) preg_replace('/\D/', '', $found[2] ?? '') ?: $low;
                $plan[] = ['name' => $name, 'words' => intdiv($low + $high, 2)];
                $name = '';
            }
        }

        return $plan;
    }

    /** Mức độ dài ghi vào cuối prompt outline, lấy từ prompt viết bài để hai bước không lệch nhau. */
    private function outline_length_rules(int $post_id): string
    {
        $limit = $this->get_length_limits($post_id)['article'] ?? [];
        $range = $this->article_word_range($limit);
        if (!$range) {
            return '';
        }
        $sizes = $this->is_product_article($post_id) ? [] : $this->article_sizes((string) ($this->get_article_prompt_config_for_post($post_id)['outline_prompt'] ?? ''), $limit);
        $text = static fn(array $size): string => number_format($size[0], 0, ',', '.') . ' đến ' . number_format($size[1], 0, ',', '.') . ' từ';

        return "## ĐỘ DÀI BẮT BUỘC CỦA BÀI (ưu tiên hơn mức khác ở trên)\n"
            . ($sizes
                ? '- Chọn đúng một cỡ: ' . implode(' hoặc ', array_map($text, $sizes)) . ". Ở đầu outline ghi riêng một dòng đúng mẫu \"Cỡ bài: {$text($sizes[0])}\", thay bằng cỡ đã chọn.\n"
                : "- Cả bài {$text($range)}.\n")
            . "- Ghi ngay dưới tiêu đề của mở bài, tóm tắt, từng h2 và phần câu hỏi thường gặp một dòng đúng mẫu \"Số từ dự kiến: 150 từ\". Mục có h3 thì ghi tổng của cả mục ở h2.\n"
            . '- Tổng các dòng đó: ' . implode('; ', array_map(static fn(array $size): string => ($sizes ? "cỡ {$text($size)} thì " : '') . 'từ ' . $text([$size[0], (int) (round(($size[0] + ($size[1] - $size[0]) * 0.4) / 10) * 10)]), $sizes ?: [$range]))
            . ". Thấp hơn mức của cả bài vì bài viết ra luôn dài hơn dàn ý.\n"
            . '- Số ý cần viết của mỗi mục không quá số từ của mục chia cho 40, một dòng bảng tính nửa ý. Nhiều ý hơn thì bỏ ý phụ, không ghi vào dàn ý.';
    }

    /** Lưu cỡ bài AI đã chọn trong dàn ý, để bước viết, bước sửa và bảng kiểm tra cùng dùng một mức. */
    private function save_article_size(int $post_id, string $outline): void
    {
        delete_post_meta($post_id, 'pg_article_size');
        if ($this->is_product_article($post_id)) {
            return;
        }
        $sizes = $this->article_sizes((string) ($this->get_article_prompt_config_for_post($post_id)['outline_prompt'] ?? ''), $this->get_length_limits($post_id)['article'] ?? []);
        if (!$sizes) {
            return;
        }
        $chosen = [];
        if (preg_match('/cỡ bài[^\r\n]*/iu', str_replace(['*', '`'], '', wp_strip_all_tags($outline)), $line)) {
            $chosen = array_values(array_filter($this->find_length_rules($line[0]), static fn(array $rule): bool => in_array([$rule['min'], $rule['max']], $sizes, true)));
        }
        $total = array_sum(array_column($this->outline_word_plan($outline), 'words'));
        foreach ($chosen ? [] : $sizes as $size) {
            if ($total >= $size[0] && $total <= $size[1]) {
                $chosen[] = ['min' => $size[0], 'max' => $size[1]];
            }
        }
        // Dòng chép lại cả hai cỡ thì không biết AI chọn cỡ nào: dùng giới hạn chung của prompt viết bài.
        if (count($chosen) === 1) {
            update_post_meta($post_id, 'pg_article_size', [$chosen[0]['min'], $chosen[0]['max']]);
        }
    }

    /**
     * Số từ của từng mục, ghi vào cuối prompt viết bài. AI không đếm được cả bài nhưng giữ được từng mục ngắn,
     * nên code chia sẵn theo tỉ lệ trong dàn ý. Tổng được giao là mức thấp nhất của khoảng: đo trên bài thật, AI viết dài hơn
     * mức được giao tới 1,6 lần. Độ dài chỉ tính ở bước này, các bước sửa sau không bớt hoặc thêm chữ cho đủ số từ.
     */
    private function article_length_rules(int $post_id, string $outline): string
    {
        $range = $this->article_word_range($this->get_length_limits($post_id)['article'] ?? []);
        if (!$range) {
            return '';
        }
        $number = static fn(int $value): string => number_format($value, 0, ',', '.');
        // Gemini viết dài hơn mức được giao nên giao mức thấp nhất; Agnes viết hụt, thường chỉ ra 85–95% mức được giao, nên giao dư.
        $agnes = get_post_meta((int) get_post_meta($post_id, 'pg_partner', true), 'pg_ai_content', true) === 'agnes';
        $target = $agnes ? (int) (round(min($range[0] * 1.25, $range[1] * 0.9) / 10) * 10) : $range[0];
        $rules = "## ĐỘ DÀI BẮT BUỘC (ưu tiên hơn mọi mức khác ở trên)\n"
            . "Cả bài khoảng {$number($target)} từ, không được quá {$number($range[1])} từ, tính cả bảng, danh sách và câu hỏi thường gặp. Viết một lần là đạt, không có lượt viết lại. Câu nào cũng viết trọn ý, không bỏ lửng bằng dấu ba chấm.";
        $plan = $this->outline_word_plan($outline);
        $planned = array_sum(array_column($plan, 'words'));
        if (count($plan) < 3 || !$planned) {
            return $rules;
        }

        $rules .= "\nSố từ của từng mục, thay cho \"số từ dự kiến\" trong outline:";
        foreach ($plan as $part) {
            $words = max(20, (int) (round($part['words'] * $target / $planned / 5) * 5));
            $rules .= "\n- {$part['name']}: {$words} từ, tối đa " . max(1, (int) round($words / 20)) . ' câu';
        }

        return $rules . "\nMỗi câu khoảng 20 từ. Mỗi ý trong danh sách, mỗi dòng của bảng, mỗi câu trả lời trong phần hỏi đáp đều tính vào số câu này; ý dài hai câu thì tính là hai. Đủ số câu của mục thì dừng, sang mục sau. "
            . 'Outline có nhiều ý hơn số câu cho phép thì giữ ý trả lời thẳng câu hỏi của mục, bỏ ý phụ. Còn thiếu câu thì giải thích lý do hoặc nêu ví dụ cho ý đã có, không lặp ý, không thêm số liệu. Không thêm mục ngoài outline. Không ghi số từ ra bài.';
    }

    /**
     * Chia các mục của dàn ý thành hai nửa gần bằng nhau về số từ, giữ thứ tự. Rỗng khi dàn ý không ghi đủ số từ từng mục hoặc quá ít mục.
     *
     * @return array<int, array<int, array{name: string, words: int}>>
     */
    private function outline_halves(int $post_id, string $outline): array
    {
        $range = $this->article_word_range($this->get_length_limits($post_id)['article'] ?? []);
        $plan = $this->outline_word_plan($outline);
        $planned = array_sum(array_column($plan, 'words'));
        if (!$range || $range[0] < 1000 || count($plan) < 5 || !$planned) {
            return [];
        }
        // Nhắm một phần ba dưới của khoảng: các bước sửa sau còn cắt bớt câu trùng, câu sai.
        $target = $range[0] + ($range[1] - $range[0]) * 0.4;
        foreach ($plan as &$part) {
            $part['words'] = max(20, (int) (round($part['words'] * $target / $planned / 5) * 5));
        }
        unset($part);
        $total = array_sum(array_column($plan, 'words'));
        $cut = 2;
        $best = $total;
        $sum = $plan[0]['words'];
        for ($index = 1; $index < count($plan) - 2; $index++) {
            $sum += $plan[$index]['words'];
            if (abs($total / 2 - $sum) < $best) {
                [$cut, $best] = [$index + 1, abs($total / 2 - $sum)];
            }
        }

        return [array_slice($plan, 0, $cut), array_slice($plan, $cut)];
    }

    /** Số từ của từng mục trong nửa bài được giao. @param array<int, array{name: string, words: int}> $part */
    private function half_length_rules(array $part): string
    {
        $total = number_format(array_sum(array_column($part, 'words')), 0, ',', '.');
        $limit = number_format((int) (round(array_sum(array_column($part, 'words')) * 1.15 / 10) * 10), 0, ',', '.');
        $rules = "## ĐỘ DÀI BẮT BUỘC (ưu tiên hơn mọi mức khác ở trên)\nPhần của bạn dài khoảng {$total} từ, viết đủ, không dừng sớm, không quá {$limit} từ. Số từ của từng mục, thay cho \"số từ dự kiến\" trong outline:";
        foreach ($part as $item) {
            $rules .= "\n- {$item['name']}: {$item['words']} từ, khoảng " . max(1, (int) round($item['words'] / 20)) . ' câu';
        }

        return $rules . "\nMỗi câu khoảng 20 từ. Mỗi ý trong danh sách, mỗi dòng của bảng, mỗi câu trả lời hỏi đáp đều tính vào số câu này. Thiếu câu thì giải thích lý do, nêu điều kiện hoặc tình huống cho ý đã có, không lặp ý, không thêm số liệu. Không thêm mục ngoài phần được giao. Không ghi số từ ra bài.";
    }

    // ─── Đếm ───────────────────────────────────────────────────────────────────

    private function plain_length_text(string $text): string
    {
        $text = html_entity_decode(wp_strip_all_tags(preg_replace('~<br\s*/?>|</(?:p|li|t[dhr]|div|h[1-6])>~i', "$0 ", strip_shortcodes($text))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = class_exists('Normalizer') ? (Normalizer::normalize($text) ?: $text) : $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function count_length(string $text, string $unit): int
    {
        $text = $this->plain_length_text($text);

        // Dấu đứng riêng như "-" hoặc "|" không phải là từ.
        return $unit === 'word' ? (int) preg_match_all('/\S*[\p{L}\p{N}]\S*/u', $text) : mb_strlen($text, 'UTF-8');
    }

    /** Số ký tự hoặc từ bị lệch: âm là thiếu, dương là thừa, 0 là đạt. */
    private function length_gap(string $text, array $limit): int
    {
        $count = $this->count_length($text, $limit['unit']);
        if ($limit['max'] && $count > $limit['max']) {
            return $count - $limit['max'];
        }

        return min(0, $count - $limit['min']);
    }

    private function length_text(array $limit): string
    {
        $unit = $limit['unit'] === 'word' ? __('từ', 'spg') : __('ký tự', 'spg');

        return match (true) {
            !$limit['max'] => sprintf(__('từ %1$d %2$s trở lên', 'spg'), $limit['min'], $unit),
            !$limit['min'] => sprintf(__('tối đa %1$d %2$s', 'spg'), $limit['max'], $unit),
            default => sprintf('%d–%d %s', $limit['min'], $limit['max'], $unit),
        };
    }

    /** AI ước lượng theo từ tốt hơn theo ký tự. Một từ tiếng Việt dài khoảng 4,2 đến 4,7 ký tự, tính cả khoảng trắng. */
    private function length_in_words(int $min, int $max): string
    {
        return sprintf('khoảng %d đến %d từ tiếng Việt', floor($min / 4.7), ceil($max / 4.2));
    }

    /** Cách đếm cho AI, giống count_length(). Giữ thật ngắn và đặt ở cuối prompt, cạnh giới hạn: quy tắc dài làm AI viết lệch hơn. */
    private function length_counting_rules(): string
    {
        return 'Mỗi chữ cái (kể cả có dấu), chữ số, dấu câu và khoảng trắng là 1 ký tự: "Nhà thuốc uy tín." = 17.'
            . "\nĐếm thật, lệch thì sửa tới khi đạt. Chỉ trả nội dung cuối, không kèm số đếm.";
    }

    /** Báo trước độ dài ngay trong prompt viết meta và mô tả ngắn. */
    private function length_instruction(int $post_id, array $keys): string
    {
        $lines = '';
        foreach (array_intersect_key($this->get_length_limits($post_id), array_flip($keys)) as $key => $limit) {
            $words = $limit['unit'] === 'char' ? ' (' . $this->length_in_words($limit['min'] ?: (int) ($limit['max'] * 0.85), $limit['max'] ?: (int) ($limit['min'] * 1.15)) . ')' : '';
            $lines .= "\n- {$key}: " . $this->length_text($limit) . $words;
        }

        return $lines === '' ? '' : "\n\n## ĐỘ DÀI BẮT BUỘC (nhắm khoảng giữa){$lines}\n" . $this->length_counting_rules();
    }

    // ─── Sửa phần bị lệch ──────────────────────────────────────────────────────

    /**
     * Nhờ AI viết lại những phần lệch độ dài. Mỗi lượt xin nhiều phương án và code chọn phương án đạt.
     * Không bao giờ cắt chữ: vẫn lệch sau các lượt thì giữ bản gần đạt nhất.
     *
     * @param array<string, string> $texts meta_title, meta_description, short_description
     * @return array<string, string> Cùng các khoá, đã sửa.
     */
    private function fix_text_lengths(int $post_id, array $texts): array
    {
        try {
            $limits = array_intersect_key($this->get_length_limits($post_id), $texts);
            $rounds = (int) apply_filters('spg_length_fix_rounds', 2, $post_id);
            for ($round = 1; $round <= $rounds; $round++) {
                $wrong = array_filter($limits, fn(array $limit, string $key): bool => $this->length_gap($texts[$key], $limit) !== 0, ARRAY_FILTER_USE_BOTH);
                if (!$wrong) {
                    break;
                }
                $answers = $this->request_length_variants($post_id, $texts, $wrong);
                foreach ($wrong as $key => $limit) {
                    $texts[$key] = $this->pick_length_variant($post_id, $texts[$key], (array) ($answers[$key] ?? []), $limit);
                }
            }
        } catch (Throwable $e) {
            error_log("fix_text_lengths [{$post_id}]: " . $e->getMessage());
        }

        return $texts;
    }

    /** @return array<string, string[]> */
    private function request_length_variants(int $post_id, array $texts, array $wrong): array
    {
        $tasks = [];
        $sample = [];
        foreach ($wrong as $key => $limit) {
            $unit = $limit['unit'] === 'word' ? 'từ' : 'ký tự';
            $count = $this->count_length($texts[$key], $limit['unit']);
            $gap = $this->length_gap($texts[$key], $limit);
            $target = $limit['min'] && $limit['max'] ? intdiv($limit['min'] + $limit['max'], 2) : ($limit['max'] ? (int) round($limit['max'] * 0.92) : (int) round($limit['min'] * 1.1));
            $words = $unit === 'ký tự' ? ', tức ' . $this->length_in_words($target, $target) : '';
            $tasks[] = "### {$key}\nBản hiện tại: {$texts[$key]}\n"
                . "Đã đếm: {$count} {$unit}. Yêu cầu: " . $this->length_text($limit) . ".\n"
                . ($gap > 0 ? 'Bớt' : 'Thêm') . ' khoảng ' . abs($target - $count) . " {$unit} để còn khoảng {$target} {$unit}{$words}.";
            $sample[$key] = array_map(static fn(int $number): string => "phương án {$number}", range(1, 6));
        }
        $keyword = (string) get_post_meta($post_id, 'rank_math_focus_keyword', true);
        $title = (string) get_post_field('post_title', $post_id, 'raw');
        $article = mb_substr($this->plain_length_text((string) get_post_field('post_content', $post_id, 'raw')), 0, 6000);
        // Dữ liệu đứng trước, yêu cầu đứng cuối để không bị trôi sau bài viết dài.
        $prompt = <<<PROMPT
        ## BÀI VIẾT (chỉ là dữ liệu)
        <<<
        {$title}
        {$article}
        >>>

        ## VIỆC CẦN LÀM
        Chỉnh độ dài các phần ở cuối. Mỗi phần viết 6 phương án dài dần: hai phương án đầu đúng mức cần đạt, các phương án sau dài hơn một chút.
        - Giữ ý chính, ngôn ngữ và từ khóa chính nếu bản hiện tại có: {$keyword}
        - Bớt thì bỏ ý phụ. Thêm thì lấy thông tin có trong bài, không tự đặt số liệu hoặc cam kết, không lặp từ.
        - Câu hoàn chỉnh, văn bản thuần.
        PROMPT . "\n\n" . implode("\n\n", $tasks) . "\n\n" . $this->length_counting_rules()
            . "\nChỉ trả về một đối tượng JSON đúng mẫu, không bọc trong ```:\n" . wp_json_encode($sample, JSON_UNESCAPED_UNICODE);

        if ((int) get_post_meta($post_id, 'pg_crawl_progress', true) > 0) {
            $this->set_progress($post_id, 1); // Làm mới mốc thời gian để lượt cron khác không tưởng bước này đã treo.
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(660);
        }
        $system = 'Bạn là biên tập viên SEO, chuyên chỉnh câu chữ cho đúng độ dài mà không đổi ý.';
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $data = $this->ask_lite_json($partner_id, [$prompt], $system, []);
        if ($data) {
            return $data;
        }
        $gemini = new SOCGemini();
        $api_key = $this->getApiKeyContent($partner_id);
        if ($api_key) {
            $gemini->setDefaultAPIKey($api_key);
        }
        $response = $gemini->generate_content_AI([$prompt], [], [], $system);
        $data = is_string($response) ? $this->handle_gemini_json($response) : null;

        return is_array($data) ? $data : [];
    }

    /** Phương án lệch ít nhất; bằng nhau thì gần giữa khoảng hơn. Giữ bản cũ nếu không phương án nào tốt hơn. */
    private function pick_length_variant(int $post_id, string $current, array $variants, array $limit): string
    {
        $keyword = mb_strtolower((string) get_post_meta($post_id, 'rank_math_focus_keyword', true), 'UTF-8');
        $has_keyword = static fn(string $text): bool => $keyword !== '' && str_contains(mb_strtolower($text, 'UTF-8'), $keyword);
        $foreign = static fn(string $text): bool => preg_match('/(?!\p{Latin})\p{L}/u', $text) === 1;
        $middle = $limit['min'] && $limit['max'] ? ($limit['min'] + $limit['max']) / 2 : ($limit['max'] ?: $limit['min']);

        $best = $current;
        $best_score = [abs($this->length_gap($current, $limit)), PHP_INT_MAX];
        foreach ($variants as $variant) {
            $variant = is_string($variant) ? $this->plain_length_text($variant) : '';
            // AI đôi khi ghi số đã đếm vào cuối câu, ví dụ "... cho mọi loại da. (146)".
            $variant = (string) preg_replace('/\s*\(\d{2,3}(?:\s*(?:ký tự|từ))?\)\s*$/u', '', $variant);
            if ($variant === '' || ($has_keyword($current) && !$has_keyword($variant)) || ($foreign($variant) && !$foreign($current))) {
                continue;
            }
            $gap = abs($this->length_gap($variant, $limit));
            $score = [$gap, abs($this->count_length($variant, $limit['unit']) - $middle)];
            if ($gap < abs($this->length_gap($current, $limit)) && $score < $best_score) {
                [$best, $best_score] = [$variant, $score];
            }
        }

        return $best;
    }

    // ─── Mật độ từ khóa ────────────────────────────────────────────────────────

    /** @return float[] [thấp nhất, cao nhất] theo %, đọc từ dòng "Mật độ từ khóa chính: 0,9% đến 1,5%" trong prompt viết bài. Rỗng khi prompt không yêu cầu. */
    private function keyword_density_goal(int $post_id): array
    {
        $prompt = (string) ($this->get_article_prompt_config_for_post($post_id)['article_prompt'] ?? '');
        if (!preg_match('/mật độ từ kh[oó]a[^\n%\d]{0,60}(\d+(?:[.,]\d+)?)\s*%?\s*(?:-|–|—|đến|tới)\s*(\d+(?:[.,]\d+)?)\s*%/iu', $prompt, $m)) {
            return [];
        }
        [$min, $max] = [(float) str_replace(',', '.', $m[1]), (float) str_replace(',', '.', $m[2])];

        return $min > 0 && $max >= $min && $max <= 5 ? [$min, $max] : [];
    }

    private function focus_keyword(int $post_id): string
    {
        return trim(explode(',', (string) get_post_meta($post_id, 'rank_math_focus_keyword', true))[0]);
    }

    /** Đếm như Rank Math: chữ thường, bỏ dấu câu, đúng nguyên cụm. */
    private function keyword_count(string $html, string $keyword): int
    {
        $plain = fn(string $text): string => trim((string) preg_replace('/[^\p{L}\p{M}\p{N}%]+/u', ' ', mb_strtolower($this->plain_length_text($text), 'UTF-8')));
        $keyword = $plain($keyword);

        return $keyword === '' ? 0 : substr_count(' ' . str_replace(' ', '  ', $plain($html)) . ' ', ' ' . str_replace(' ', '  ', $keyword) . ' ');
    }

    /**
     * Đưa mật độ từ khóa chính về khoảng prompt yêu cầu, chạy sau mọi lượt soát vì các lượt đó hay bỏ câu lặp.
     * AI viết lại từng thẻ đã đánh số; code đếm, bỏ câu đổi ý hoặc thêm số liệu, rồi chọn các chỗ cách đều nhau.
     *
     * @return bool False khi AI chưa trả lời được, để bước này chờ chạy lại.
     */
    private function reach_keyword_density(int $post_id): bool
    {
        $goal = $this->keyword_density_goal($post_id);
        $keyword = $this->focus_keyword($post_id);
        $content = (string) get_post_field('post_content', $post_id, 'raw');
        if (!$goal || $keyword === '' || trim($content) === '') {
            return true;
        }

        $original = $content;
        $answered = false;
        $extra = $this->words_added_later($post_id, $content);
        for ($round = 1; $round <= 4; $round++) {
            $need = max(0, $this->keyword_shortage($content, $keyword, $goal[0] * 1.05, $extra));
            $awkward = $this->awkward_blocks($content, $keyword);
            // Thiếu một hai lần so với mức nhắm mà đã qua mức thấp nhất thì thôi, không gọi thêm lượt AI viết chính.
            $enough = $need <= 0 || ($round > 1 && $this->keyword_shortage($content, $keyword, $goal[0], $extra) <= 0);
            if ($enough && (!$awkward || $round > 2)) {
                $answered = true;
                break;
            }
            $this->set_progress($post_id, 1); // Làm mới mốc thời gian để lượt cron khác không tưởng bước này đã treo.
            $rewrites = $this->request_keyword_rewrites($post_id, $content, $keyword, $need, $awkward, $round > 2);
            if ($rewrites === null) {
                break;
            }
            $answered = true;
            $content = $this->apply_keyword_rewrites($post_id, $content, $keyword, $need, $rewrites, $round < 3, $awkward, $round > 3 ? self::AWKWARD + 0.24 : self::AWKWARD);
        }

        if ($content !== $original) {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $content]));
            clean_post_cache($post_id);
        }
        error_log(sprintf('Mật độ từ khóa - %d - %d lần thành %d lần trong %d từ.', $post_id, $this->keyword_count($original, $keyword), $this->keyword_count($content, $keyword), $this->count_length($content, 'word')));

        return $answered;
    }

    /** Số lần từ khóa còn thiếu để đạt $aim %. $extra: số từ sẽ thêm vào bài sau bước này. */
    private function keyword_shortage(string $content, string $keyword, float $aim, int $extra = 0): int
    {
        return (int) ceil(($this->count_length($content, 'word') + $extra) * $aim / 100) - $this->keyword_count($content, $keyword);
    }

    /** Mục nguồn tham khảo và chữ của ảnh được thêm sau, Rank Math vẫn đếm: không tính trước thì mật độ tụt khi đăng. Đo trên ba bài: mỗi phần khoảng 60 đến 100 từ. */
    private function words_added_later(int $post_id, string $content): int
    {
        $extra = 0;
        if ($this->article_facts($post_id) && !preg_match('~<h2\b[^>]*>\s*Nguồn tham khảo~iu', $content)) {
            $extra += $this->get_source_prompt_settings($post_id, (int) get_post_meta($post_id, 'pg_partner', true))['allow'] ? 90 : 0;
        }
        if (get_post_meta($post_id, 'pg_crawl_images', true) && !preg_match('~<img\b|\[caption~i', $content)) {
            $extra += 90;
        }

        return $extra;
    }

    /** Câu mở bằng vế đệm chỉ để có chỗ cho từ khóa: "Khi tìm hiểu [từ khóa], ...", "Muốn nắm [từ khóa], ...", "Trong [từ khóa], ...". Bỏ vế đó đi câu không mất gì. */
    private function is_filler(string $html, string $keyword): bool
    {
        $keyword = preg_quote($keyword, '~');
        $verb = 'tìm hiểu|tìm|học|nắm|biết|yên tâm|hiểu|áp dụng|thực hiện|xem xét|nghiên cứu|tham khảo|dự trù|băn khoăn|phân vân|quan tâm|rõ|bắt đầu|nói|nhắc|bàn|tính|cân nhắc';

        return preg_match("~(?:^|[.!?:]\s*)(?:(?:khi|để|muốn|trước khi|sau khi|nếu|nhiều người|bạn)(?!\p{L})[^.!?,:]{0,45}?(?<!\p{L})(?:{$verb})(?!\p{L})[^.!?,:]{0,25}|(?:trong|với|về)\s+(?:việc\s+)?){$keyword}(?:[^.!?,:]{0,20},|\s+(?:thấy|thì|nên)(?!\p{L}))~iu", $this->plain_length_text($html)) === 1;
    }

    /** @return array[] Các thẻ chữ của bài, theo thứ tự: ['html', 'tag', 'offset', 'has']. Không gồm ô bảng, nhãn tóm tắt, chú thích ảnh và mục nguồn tham khảo. */
    private function keyword_blocks(string $content, string $keyword): array
    {
        $masked = (string) preg_replace_callback('~<(table|figure)\b.*?</\1>~is', static fn(array $m): string => str_repeat(' ', strlen($m[0])), $content);
        $masked = (string) preg_replace('~<h2\b[^>]*>\s*Nguồn tham khảo.*$~isu', '', $masked);
        preg_match_all('~<(p|li|h2|h3)\b[^>]*>(?:(?!<(?:p|li|h2|h3|ul|ol)\b).)*?</\1>~is', $masked, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $blocks = [];
        foreach ($found as $match) {
            $html = $match[0][0];
            $tag = strtolower($match[1][0]);
            $heading = $tag[0] === 'h';
            if (preg_match('~câu hỏi thường gặp|tóm tắt nhanh~iu', $html) || (!$heading && $this->count_length($html, 'word') < 9)) {
                continue;
            }
            $blocks[] = ['html' => $html, 'tag' => $tag, 'offset' => $match[0][1], 'has' => $this->keyword_count($html, $keyword)];
        }

        return $blocks;
    }

    /**
     * Chấm câu có từ khóa đọc có xuôi không. Đếm đúng cụm thì câu "Cách chọn kem nên hạn chế cồn" vẫn đạt dù sai vai.
     *
     * @param array<int, string> $blocks Khoá => HTML của thẻ có từ khóa.
     * @return array<int, float> Khoá => mức gượng từ 0 tới 1. Rỗng khi không hỏi được.
     */
    private function awkward_scores(array $blocks, string $keyword): array
    {
        $questions = [];
        foreach ($blocks as $index => $html) {
            $text = $this->plain_length_text($html);
            foreach (preg_split('/(?<=[.!?])\s+/u', $text) ?: [] as $sentence) {
                if (mb_stripos($sentence, $keyword) !== false) {
                    $text = $sentence;
                    break;
                }
            }
            $questions["a{$index}"] = [
                'type' => 'choice',
                'instructions' => "Câu: \"{$text}\"\nCụm \"{$keyword}\" nằm trong câu này thế nào?",
                'criteria' => [
                    'tot' => 'Tự nhiên: người viết giỏi không quan tâm từ khóa cũng viết như vậy; cụm này là một phần có nghĩa của câu.',
                    'duoc' => 'Đọc được, đúng ngữ pháp, nhưng cụm hơi dài hoặc thừa, nói gọn "việc này", "loại này" là đủ.',
                    'guong' => 'Gượng: cụm bị ép vào, sai vai (cách làm mà lại "cần hiểu", "nên hạn chế", "phụ thuộc vào kết cấu"; câu hỏi mà lại làm tân ngữ), câu rườm rà, hoặc bỏ cụm đi thì câu hay hơn.',
                ],
            ];
        }
        $scores = [];
        foreach ($questions ? (new SOCGemini())->decide('Biên tập viên tiếng Việt soát câu trong một bài báo.', $questions) : [] as $id => $answer) {
            $odds = $answer['probabilities'] ?? [];
            if (isset($odds['guong'])) {
                // Câu thừa chữ không sai nhưng nhiều câu như vậy thì cả bài thành nhồi từ khóa.
                $scores[(int) substr((string) $id, 1)] = (float) $odds['guong'] + 0.5 * (float) ($odds['duoc'] ?? 0);
            }
        }

        return $scores;
    }

    /** @return int[] Số thứ tự các thẻ đang có từ khóa mà đọc gượng. */
    private function awkward_blocks(string $content, string $keyword): array
    {
        $blocks = array_filter($this->keyword_blocks($content, $keyword), static fn(array $block): bool => $block['has'] > 0);

        $awkward = array_keys(array_filter($this->awkward_scores(array_map(static fn(array $block): string => $block['html'], $blocks), $keyword), static fn(float $score): bool => $score >= self::AWKWARD));
        // Từng câu có vế đệm thì đọc vẫn xuôi nên bộ chấm cho qua, nhưng cả bài lặp lại một kiểu là nhồi từ khóa.
        $fillers = array_diff(array_keys(array_filter($blocks, fn(array $block): bool => $this->is_filler($block['html'], $keyword))), $awkward);

        return [...$awkward, ...array_slice(array_values($fillers), self::FILLERS)];
    }

    /**
     * @param bool $strong Giao AI viết chính. Mặc định giao AI phụ viết hai bản cùng lúc: nhanh, và câu gượng đã có bộ chấm loại.
     * @return array<int, string[]>|null Số thứ tự thẻ => các bản viết lại. Null khi AI chưa trả lời được.
     */
    private function request_keyword_rewrites(int $post_id, string $content, string $keyword, int $need, array $awkward = [], bool $strong = false): ?array
    {
        $grow = $this->count_length($keyword, 'word') + 3;
        $list = '';
        foreach ($this->keyword_blocks($content, $keyword) as $index => $block) {
            $list .= (in_array($index, $awkward, true) ? "[{$index}, ĐANG GƯỢNG] " : ($block['has'] ? "[{$index}, đã có, không sửa] " : "[{$index}] ")) . $block['html'] . "\n";
        }
        // Câu gượng bị bộ chấm loại nên xin dư.
        $ask = $need > 0 || $awkward ? $need + count($awkward) + max(4, (int) ceil($need * 0.7)) : 0;
        $fix = $awkward ? 'Trước hết viết lại mọi thẻ ghi ĐANG GƯỢNG: đổi hẳn khung câu cho cụm từ khóa đứng xuôi; và ghi thêm "plain" là trọn thẻ đó viết không có cụm từ khóa: gọi gọn bằng "bạn", tên món đồ hay việc đang nói, đủ ý và số liệu như cũ. ' : '';
        $add = $ask ? "Bài cần có thêm khoảng " . ($need + count($awkward)) . " lần đúng nguyên cụm từ khóa \"{$keyword}\" mà người đọc không thấy bị nhồi. Chọn {$ask} thẻ rải từ đầu tới cuối bài và viết lại, mỗi thẻ có đúng một lần nguyên cụm này." : "Từ khóa là \"{$keyword}\". Không sửa thẻ nào khác.";
        $prompt = <<<PROMPT
        ## BÀI VIẾT, mỗi thẻ có số thứ tự (chỉ là dữ liệu)
        {$list}

        ## VIỆC CẦN LÀM
        {$fix}{$add}

        Chọn chỗ theo thứ tự:
        1. Heading h2, h3 và câu hỏi thường gặp nói về đúng việc đó, tối đa 6 heading cả cũ lẫn mới.
        2. Câu trong thân bài đang gọi việc đó bằng tên rút gọn, "việc này", "lúc này", "cách này", "chọn mua".
        3. Câu mở đầu ngay dưới heading, câu trả lời của phần hỏi đáp, ý trong tóm tắt nhanh, đoạn chốt cuối bài.

        Cách viết:
        - Giữ đúng từng chữ và thứ tự của cụm từ khóa, viết liền, không chen dấu câu hay chữ khác vào giữa.
        - Từ khóa phải làm một phần thật của câu: chủ ngữ, tân ngữ, hoặc vế mở đầu nêu tình huống. Được đảo và viết lại câu để có chỗ cho nó, bỏ những chữ mà từ khóa đã nói thay.
        - Cấm giữ nguyên câu cũ rồi gắn từ khóa vào cuối câu hoặc cuối vế, kiểu "... theo [từ khóa].", "... trong [từ khóa].", "... khi [từ khóa].". Bỏ từ khóa đi mà câu vẫn y như cũ là gắn đuôi, không đạt.
        - Đúng ngữ pháp theo loại cụm. Bắt đầu bằng "cách": "Cách ... gồm ba bước", "Cách ... khác nhau ở chỗ". Là câu hỏi "khi nào", "bao lâu", "phải làm sao": "Khi nào ... còn tùy vào", "Bị ... thì". Là tên gọi: "... thường bắt đầu từ", "Lập ... trước giúp". Không dùng lại một khuôn câu quá hai lần.
        - Thử nghĩa từng câu: thay cụm từ khóa bằng "phương pháp này" (cụm bắt đầu bằng "cách"), "thời điểm đó" (cụm hỏi khi nào, bao lâu) hoặc "thứ này" (cụm là tên gọi). Câu vẫn có nghĩa mới đạt. "Phương pháp này cần hiểu chỉ số", "phương pháp này nên hạn chế cồn", "chốt phương pháp này" là sai: người mới cần hiểu, nên hạn chế. Sửa thành "Điểm dễ bỏ sót trong [từ khóa] là...", "[Từ khóa] dựa vào...".
        - Từ khóa phải mang tin của câu. Khung đọc xuôi với tên gọi hoặc "cách ...": "[Từ khóa] thay đổi theo...", "[Từ khóa] dựa vào ba điều: ...", "Phần dễ sai nhất trong [từ khóa] là...", "Không có [từ khóa] nào đúng cho mọi người, vì...", "[Từ khóa] khác nhau giữa người... và người..."; heading: "[Từ khóa] theo...", "[Từ khóa] khi...", "[Từ khóa] có khác nhau giữa... không?". Không để từ khóa làm chủ ngữ của "cần", "nên", "phải", "có thể", "kéo theo", "hướng tới".
        - CẤM vế đệm: "Khi tìm hiểu [từ khóa], ...", "Muốn nắm [từ khóa], ...", "Để yên tâm về [từ khóa], ...", "Trước khi tìm [từ khóa], ...", "Nhiều người khi học [từ khóa] thấy ...", "Trong [từ khóa], ...". Bỏ vế đó đi mà câu không mất gì là đệm. Cả bài nhiều nhất hai câu như vậy, tính cả câu đã có.
        - Không để tên hãng, tên trang hay bác sĩ đứng làm chủ ngữ ngay sau vế có từ khóa: "Khi chọn X, hãng A cho biết" là sai nghĩa.
        - Từ khóa là câu hỏi ("... phải làm sao", "khi nào ...", "... bao nhiêu"): cách xuôi nhất là để nó đứng thành một câu hỏi ngắn rồi trả lời ngay trong cùng thẻ: "[Từ khóa]? Trước hết, bạn...". Heading thì đặt từ khóa đầu câu rồi hỏi tiếp: "[Từ khóa], làm lại ở đâu?". Cũng dùng được: "Câu hỏi [từ khóa] thường gặp khi...". Không viết "xử lý", "giải quyết", "giải đáp", "gặp tình huống" trước từ khóa dạng này.
        - Không dùng khung "Khi thực hiện [từ khóa], bạn nên", "Khi áp dụng [từ khóa], bạn nhớ", "Để hỗ trợ [từ khóa]", "việc áp dụng [từ khóa]" cho việc chọn, mua, tìm hiểu.
        - Câu đang gọn và đủ ý mà thêm từ khóa chỉ làm rườm rà thì bỏ qua, chọn thẻ khác.
        - Ngoài heading, nhiều nhất 3 thẻ mở đầu bằng từ khóa. Tóm tắt nhanh nhiều nhất một ý có từ khóa. Hai thẻ đứng liền nhau không cùng có từ khóa.
        - Câu trả lời của phần hỏi đáp vẫn phải trả lời đúng câu hỏi ngay từ đầu.
        - Câu phải có nghĩa thật và đúng với đoạn. Thẻ không nói về việc trong từ khóa thì không chọn.
        - Mỗi thẻ dài hơn bản cũ nhiều nhất {$grow} từ, tính cả cụm từ khóa.
        - Giữ nguyên ý, mọi con số, đơn vị, tên riêng, tên nguồn, điều kiện, lời cảnh báo và các thẻ HTML bên trong. Không thêm lý do hay kết quả mới.

        Đọc lại từng câu như người đọc khó tính, câu nào gượng thì viết lại hoặc đổi thẻ khác.
        Chỉ trả về một đối tượng JSON hợp lệ, không bọc markdown: {"edits":[{"n":<số thứ tự>,"after":"<trọn thẻ sau khi viết lại>","plain":"<chỉ với thẻ ĐANG GƯỢNG: trọn thẻ không có từ khóa>"}]}
        PROMPT;

        // AI phụ hay chép nguyên chữ "[Từ khóa]" của khung mẫu vào câu: điền sẵn từ khóa thật.
        $prompt = $this->fill_keyword($prompt, $keyword);

        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $texts = [];
        if (!$strong) {
            try {
                $texts = (new SOCGemini())->askAssistTogether($partner_id, ['a' => [$prompt], 'b' => [$prompt]], 'Bạn là biên tập viên tiếng Việt, viết câu gọn và tự nhiên. Chỉ trả về JSON.', fn() => $this->set_progress($post_id, 1));
            } catch (Throwable $e) {
                error_log("request_keyword_rewrites [{$post_id}]: " . $e->getMessage());
            }
        }
        $rewrites = $this->read_keyword_rewrites($texts);
        if ($rewrites === null) {
            $result = $this->call_gemini_v3($partner_id, [$prompt], true, null, '', false, $post_id);
            $rewrites = is_array($result) && $this->is_valid_response_v3($result) ? $this->read_keyword_rewrites([(string) ($result['text'] ?? '')]) : null;
        }

        return $rewrites;
    }

    private function fill_keyword(string $text, string $keyword): string
    {
        $first = mb_strtoupper(mb_substr($keyword, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($keyword, 1, null, 'UTF-8');

        return strtr($text, ['[Từ khóa]' => $first, '[từ khóa]' => $keyword]);
    }

    /** @return array<int, string[]>|null */
    private function read_keyword_rewrites(array $texts): ?array
    {
        $rewrites = null;
        foreach ($texts as $text) {
            $data = $this->handle_gemini_json((string) $text);
            if (!is_array($data) || !is_array($data['edits'] ?? null)) {
                continue;
            }
            $rewrites ??= [];
            foreach ($data['edits'] as $edit) {
                if (is_array($edit) && is_numeric($edit['n'] ?? null) && is_string($edit['after'] ?? null)) {
                    $rewrites[(int) $edit['n']][] = trim($edit['after']);
                    if (is_string($edit['plain'] ?? null) && trim($edit['plain']) !== '') {
                        $rewrites[(int) $edit['n']][] = trim($edit['plain']);
                    }
                }
            }
        }

        return $rewrites;
    }

    /**
     * Nhận các thẻ viết lại đạt yêu cầu, ưu tiên chỗ xa những chỗ đã có từ khóa. $spread: bỏ qua thẻ đứng ngay cạnh một thẻ đã có.
     * $awkward: thẻ đã có từ khóa nhưng gượng, được thay bằng bản xuôi hơn. $most: mức gượng còn nhận; lượt chót nới ra để đạt mật độ.
     */
    private function apply_keyword_rewrites(int $post_id, string $content, string $keyword, int $need, array $rewrites, bool $spread = true, array $awkward = [], float $most = self::AWKWARD): string
    {
        $blocks = $this->keyword_blocks($content, $keyword);
        $size = $this->count_length($keyword, 'word');
        $usable = [];
        $versions = [];
        $plainer = [];
        foreach ($rewrites as $index => $list) {
            foreach (isset($blocks[$index]) ? $list : [] as $after) {
                $fixing = in_array($index, $awkward, true);
                // Thẻ đang gượng thì không nhận bản mới vẫn là vế đệm.
                if ($fixing && $this->is_filler($after, $keyword)) {
                    continue;
                }
                if ((!$blocks[$index]['has'] || $fixing) && $this->keyword_rewrite_ok($blocks[$index]['html'], $after, $keyword, $size)) {
                    $versions[] = [$index, $after];
                } elseif ($fixing && $index !== 0 && $this->keyword_rewrite_ok($blocks[$index]['html'], $after, $keyword, $size, 0)) {
                    $plainer[$index] = $after;
                }
            }
        }
        // Mỗi thẻ có thể có hai bản: giữ bản đọc xuôi hơn.
        $scores = $this->awkward_scores(array_column($versions, 1), $keyword);
        $best_score = [];
        foreach ($versions as $number => [$index, $after]) {
            $score = $scores[$number] ?? 0.0;
            if ($score < $most && $score < ($best_score[$index] ?? 1)) {
                $usable[$index] = $after;
                $best_score[$index] = $score;
            }
        }
        // Câu gượng không cứu được thì bỏ từ khóa, chỗ khác bù vào.
        $plainer = array_diff_key($plainer, $usable);
        $need += count($plainer);
        $chosen = [];
        foreach (array_intersect_key($usable, array_flip($awkward)) + $plainer as $index => $after) {
            $chosen[$index] = $after;
        }
        $usable = array_diff_key($usable, array_flip($awkward));
        $need += count($chosen);

        $taken = array_values(array_diff(array_keys(array_filter($blocks, static fn(array $block): bool => $block['has'] > 0)), array_keys($plainer)));
        $headings = count(array_filter($blocks, static fn(array $block): bool => $block['has'] > 0 && $block['tag'][0] === 'h'));
        // Nhiều câu cùng mở đầu bằng từ khóa thì đọc như liệt kê từ khóa.
        $starts = fn(string $html): bool => mb_stripos($this->plain_length_text($html), $keyword) === 0;
        $opened = count(array_filter($blocks, static fn(array $block): bool => $block['tag'][0] !== 'h' && $starts($block['html'])));
        $fillers = count(array_filter($blocks, fn(array $block, int $index): bool => !in_array($index, $awkward, true) && $this->is_filler($block['html'], $keyword), ARRAY_FILTER_USE_BOTH));
        while ($usable && count($chosen) < $need) {
            $best = null;
            $far = -1;
            foreach ($usable as $index => $after) {
                $gap = $taken ? min(array_map(static fn(int $other): int => abs($other - $index), $taken)) : 99;
                // Đoạn mở đầu bắt buộc có từ khóa.
                $gap = $index === 0 ? 100 : $gap;
                if ($gap > $far) {
                    [$best, $far] = [$index, $gap];
                }
            }
            $after = $usable[$best];
            unset($usable[$best]);
            $heading = $blocks[$best]['tag'][0] === 'h';
            $opens = !$heading && $starts($after);
            $filler = !$heading && $this->is_filler($after, $keyword);
            if (($filler && $fillers >= self::FILLERS) || ($heading && $headings >= 6) || ($opens && $opened >= 4) || ($spread && $far < 2)) {
                continue;
            }
            $headings += $heading ? 1 : 0;
            $opened += $opens ? 1 : 0;
            $fillers += $filler ? 1 : 0;
            $chosen[$best] = $after;
            $taken[] = $best;
        }

        krsort($chosen);
        foreach ($chosen as $index => $after) {
            $content = substr_replace($content, $after, $blocks[$index]['offset'], strlen($blocks[$index]['html']));
        }

        return $content;
    }

    /** Thẻ viết lại có đúng $times lần từ khóa, cùng thẻ HTML, cùng số liệu và giữ gần hết chữ cũ. */
    private function keyword_rewrite_ok(string $before, string $after, string $keyword, int $size, int $times = 1): bool
    {
        $tags = static function (string $html): array {
            preg_match_all('~</?[a-z][^>]*>~i', $html, $m);

            return $m[0];
        };
        $numbers = static function (string $html): array {
            preg_match_all('/\d+(?:[.,]\d+)*/', wp_strip_all_tags($html), $m);
            sort($m[0]);

            return $m[0];
        };
        // Số trong từ khóa, ví dụ "phòng 20m2", không phải số liệu mới.
        $plain = static fn(string $html): string => str_ireplace($keyword, '', $html);
        if ($this->keyword_count($after, $keyword) !== $times || $tags($before) !== $tags($after) || $numbers($plain($before)) !== $numbers($plain($after))) {
            return false;
        }

        $words = fn(string $html): array => preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($this->plain_length_text($html), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        [$old, $new, $own] = [$words($before), $words($after), $words($keyword)];
        $kept = array_diff($old, $own);
        // Từ phủ định hoặc điều kiện mất đi là đổi nghĩa.
        foreach (['không', 'chưa', 'đừng', 'tránh', 'nếu', 'trừ', 'chỉ'] as $word) {
            if (in_array($word, $kept, true) && !in_array($word, $new, true)) {
                return false;
            }
        }

        // Bỏ từ khóa và vài chữ nối đi mà còn y câu cũ, từ khóa lại đứng cuối vế: chỉ là gắn đuôi.
        $heading = preg_match('~^\s*<h[23]~i', $before) === 1;
        if (!$heading) {
            $text = fn(string $html): string => ' ' . implode(' ', $words($html)) . ' ';
            [$left, $right] = explode(' ' . implode(' ', $own) . ' ', $text($after), 2) + ['', ''];
            $line = $this->plain_length_text($after);
            $opening = preg_match('~(?:^|[.!?:;])[^.!?:;]{0,30}' . preg_quote($keyword, '~') . '~iu', $line) === 1
                || !preg_match('~(?<!của )' . preg_quote($keyword, '~') . '\s*(?:[.,;:!?)]|$)~iu', $line);
            $lead = explode(' ', trim($left));
            for ($cut = 0; !$opening && $cut <= 5 && $cut <= count($lead); $cut++) {
                $rest = trim(implode(' ', array_slice($lead, 0, count($lead) - $cut)) . ' ' . trim($right));
                if ($rest === trim($text($before))) {
                    return false;
                }
            }
        }

        return count($new) - count($old) <= $size + 5
            && (!$kept || count(array_intersect($kept, $new)) >= count($kept) * ($heading ? 0.4 : 0.6));
    }

    // ─── Báo kết quả ───────────────────────────────────────────────────────────

    /**
     * @return array<string, array> ['count', 'limit', 'ok']; limit rỗng nếu prompt không nêu giới hạn.
     */
    private function get_length_report(int $post_id): array
    {
        $texts = array_filter([
            'meta_title' => (string) get_post_meta($post_id, 'rank_math_title', true),
            'meta_description' => (string) get_post_meta($post_id, 'rank_math_description', true),
            'short_description' => (string) get_post_field('post_excerpt', $post_id, 'raw'),
            'article' => (string) get_post_field('post_content', $post_id, 'raw'),
        ], static fn(string $text): bool => trim($text) !== '');
        $limits = $this->get_length_limits($post_id);

        $report = [];
        foreach ($texts as $key => $text) {
            $limit = $limits[$key] ?? [];
            $unit = $limit['unit'] ?? (str_starts_with($key, 'meta_') ? 'char' : 'word');
            $gap = $limit ? abs($this->length_gap($text, $limit)) : 0;
            $report[$key] = [
                'count' => $this->count_length($text, $unit) . ' ' . ($unit === 'word' ? __('từ', 'spg') : __('ký tự', 'spg')),
                'limit' => $limit ? $this->length_text($limit) : '',
                'ok' => $gap === 0 || ($key === 'article' && $gap <= ($limit['max'] ? $this->length_cap($limit) - $limit['max'] : $limit['min'] * 0.1)),
            ];
        }

        $goal = $this->keyword_density_goal($post_id);
        $keyword = $this->focus_keyword($post_id);
        $words = $this->count_length($texts['article'] ?? '', 'word');
        if ($goal && $keyword !== '' && $words) {
            $times = $this->keyword_count($texts['article'], $keyword);
            $density = round($times / $words * 100, 2);
            $percent = static fn(float $value): string => str_replace('.', ',', (string) $value) . '%';
            $report['keyword_density'] = [
                'count' => sprintf(__('%1$s (%2$d lần)', 'spg'), $percent($density), $times),
                'limit' => $percent($goal[0]) . '–' . $percent($goal[1]),
                'ok' => $density >= $goal[0] && $density <= $goal[1],
            ];
        }

        return $report;
    }

    /** Số đếm chính xác đưa vào prompt chấm bài, để AI không chấm sai vì tự đếm. */
    private function length_facts(int $post_id): string
    {
        $facts = '[ĐỘ DÀI ĐÃ ĐẾM CHÍNH XÁC] Dùng các số này khi chấm tiêu chí về độ dài, không tự đếm lại:';
        $facts .= "\n- Tiêu đề h1: " . $this->count_length((string) get_post_field('post_title', $post_id, 'raw'), 'char') . ' ký tự';
        foreach ($this->get_length_report($post_id) as $key => $item) {
            $facts .= "\n- " . self::LENGTH_LABELS[$key] . ": {$item['count']}";
        }

        return $facts;
    }

    /** Độ dài từng phần trong khung Đăng của bài trung gian. */
    private function render_length_report(int $post_id): void
    {
        $report = $this->get_length_report($post_id);
        if (!$report) {
            return;
        }
        echo '<div class="misc-pub-section pg-misc"><i class="dashicons dashicons-editor-alignleft"></i> ' . esc_html__('Độ dài', 'spg') . '<ul style="margin:4px 0 0 24px">';
        foreach ($report as $key => $item) {
            printf(
                '<li>%s: <strong>%s</strong>%s</li>',
                esc_html(self::LENGTH_LABELS[$key]),
                esc_html($item['count']),
                $item['limit'] === '' ? '' : ' <span style="color:' . ($item['ok'] ? '#007017' : '#b32d2e') . '">'
                    . esc_html(($item['ok'] ? __('đạt', 'spg') : __('lệch', 'spg')) . ', ' . sprintf(__('yêu cầu %s', 'spg'), $item['limit'])) . '</span>'
            );
        }
        echo '</ul></div>';
    }
}
