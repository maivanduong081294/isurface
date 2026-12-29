<?php

/**
 * Cửa kiểm tra chung cho mọi bước AI sửa bài.
 *
 * So bài trước và sau bước sửa theo từng đoạn. Đoạn sửa thêm điều không có nguồn, đảo nghĩa, làm mất thông tin
 * hoặc hỏng câu chữ thì lấy lại đoạn cũ; các đoạn sửa tốt vẫn giữ.
 */
trait SOCPostGenerationEditGuardTrait
{
    /** Điểm "nên nhận" thấp hơn mức này thì trả lại đoạn cũ. */
    private static float $guardFloor = 0.45;

    /** @return string[] Từng đoạn, mục danh sách, dòng bảng, tiêu đề của bài, chép đúng nguyên văn. */
    private static function guard_blocks(string $html): array
    {
        preg_match_all('~<(h[1-6]|p|li|tr)\b[^>]*>(?:(?!</?(?:h[1-6]|p|li|ul|ol|table|tr)\b).)*</\1>~isu', $html, $found);

        return $found[0];
    }

    private static function guard_text(string $block): string
    {
        $cells = (string) preg_replace('~</t[dh]>\s*(?=<t[dh]\b)~i', ' | ', $block);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($cells), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return string[] */
    private static function guard_words(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}%]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Hai đoạn giống nhau bao nhiêu phần chữ, từ 0 đến 1. */
    private static function guard_likeness(string $a, string $b): float
    {
        [$a, $b] = [array_count_values(self::guard_words($a)), array_count_values(self::guard_words($b))];
        $same = 0;
        foreach ($a as $word => $count) {
            $same += min($count, $b[$word] ?? 0);
        }

        return 2 * $same / max(1, array_sum($a) + array_sum($b));
    }

    /**
     * Ghép đoạn cũ với đoạn mới theo đúng thứ tự trong bài.
     *
     * @return array<int, array{old: ?string, new: ?string, prev: ?string}> Chỉ những chỗ đã đổi; prev là đoạn mới đứng ngay trước.
     */
    private static function guard_changes(string $before, string $after): array
    {
        [$old, $new] = [self::guard_blocks($before), self::guard_blocks($after)];
        [$old_text, $new_text] = [array_map(self::guard_text(...), $old), array_map(self::guard_text(...), $new)];
        $tag = static fn(string $block): string => strtolower((string) preg_replace('~^<(\w+).*~s', '$1', $block));
        [$rows, $cols] = [count($old), count($new)];
        $like = $best = [];
        for ($i = $rows; $i >= 0; $i--) {
            for ($j = $cols; $j >= 0; $j--) {
                if ($i === $rows || $j === $cols) {
                    $best[$i][$j] = 0.0;
                    continue;
                }
                $score = $old_text[$i] === $new_text[$j] ? 1.0 : self::guard_likeness($old_text[$i], $new_text[$j]) * 0.95;
                $like[$i][$j] = $score >= 0.35 && $tag($old[$i]) === $tag($new[$j]) ? $score : 0.0;
                $best[$i][$j] = max($best[$i + 1][$j], $best[$i][$j + 1], $like[$i][$j] > 0 ? $like[$i][$j] + $best[$i + 1][$j + 1] : 0.0);
            }
        }
        $changes = [];
        $i = $j = 0;
        while ($i < $rows || $j < $cols) {
            $prev = $j > 0 ? $new[$j - 1] : null;
            if ($i < $rows && $j < $cols && $like[$i][$j] > 0 && $best[$i][$j] <= $like[$i][$j] + $best[$i + 1][$j + 1] + 1e-9) {
                if (self::guard_words($old_text[$i]) !== self::guard_words($new_text[$j])) {
                    $changes[] = ['old' => $old[$i], 'new' => $new[$j], 'prev' => $prev];
                }
                $i++;
                $j++;
            } elseif ($i < $rows && ($j >= $cols || $best[$i + 1][$j] >= $best[$i][$j + 1])) {
                $changes[] = ['old' => $old[$i++], 'new' => null, 'prev' => $prev];
            } else {
                $changes[] = ['old' => null, 'new' => $new[$j++], 'prev' => $prev];
            }
        }

        return $changes;
    }

    /** Lời của người sửa lọt vào câu: "bài ghi A -> sửa thành B", nhãn của prompt, tên trường JSON. */
    private static function has_editor_note(string $text): bool
    {
        return preg_match('/(?:->|→|=>|⇒)\s*(?:đã\s+)?(?:sửa|đổi|thay|xóa|xoá|bỏ|viết lại)(?!\p{L})|(?<!\p{L})(?:không|chưa) có (?:thông tin|dữ kiện)(?: cụ thể| chính thức)? (?:về|cho|nào)(?!\p{L})|(?<!\p{L})(?:dữ kiện|bài|bài viết|đoạn|câu|bản) (?:gốc |cũ |này )?(?:ghi|nêu|viết)[^.]{0,120}(?:sửa|đổi) (?:thành|lại)|\[(?:CONTENT|LỖI|DỮ KIỆN|ĐOẠN|SỐ KHÔNG|SỐ CHỈ|CẦN DẶN|TÙY TRƯỜNG|MỨC THAM|ĐÃ ĐỐI|PHẢN BIỆN|TỪ \d)|"(?:before|after|edits)"\s*:|(?<!\p{L})(?:theo|trong) (?:các )?dữ kiện (?:đã|được) (?:tra|cung cấp)/iu', $text) === 1;
    }

    /**
     * Lần quét cuối cả bài: xóa ghi chú sửa bài còn sót, từ bước nào cũng vậy. Chỉ bắt những mẫu chắc chắn không phải lời viết cho người đọc.
     * Ghi chú trong ngoặc thì xóa phần ngoặc; nằm trong câu thì xóa câu đó.
     */
    private static function strip_editor_notes(string $html, array &$removed = []): string
    {
        $arrow = '(?:-(?:>|&gt;)|=(?:>|&gt;)|→|⇒)';
        $note = "(?:{$arrow}\\s*(?:đã |cần |nên )?(?:sửa|đổi|viết lại)\\s+(?:lại\\s+)?thành|(?<!\\p{L})(?:dữ kiện|bài|bài viết) (?:gốc |cũ |này )?(?:ghi|nêu|viết)[^.()<]{0,120}(?:sửa|đổi) (?:lại )?thành|\\[(?:CONTENT|LỖI|DỮ KIỆN|ĐOẠN|SỐ KHÔNG|SỐ CHỈ|CẦN DẶN|TÙY TRƯỜNG|MỨC THAM|ĐÃ ĐỐI|PHẢN BIỆN)[^\\]<]*\\]|(?:\"|&quot;)(?:before|after|edits)(?:\"|&quot;)\\s*:)";
        $take = static function (array $found) use (&$removed): string {
            $removed[] = trim(wp_strip_all_tags($found[0]));

            return '';
        };
        $html = (string) preg_replace_callback("~\\s*\\((?:[^()<]*?){$note}[^()<]*\\)~iu", $take, $html);
        if (!preg_match("~{$note}~iu", $html)) {
            return $html;
        }

        // Ghi chú không nằm trong ngoặc: bỏ câu chứa nó, giữ các câu khác của đoạn. Dấu chấm giữa hai chữ số không phải hết câu.
        return (string) preg_replace_callback('~(<(p|li|td|h[2-6])\b[^>]*>)((?:(?!</?(?:p|li|td|h[2-6]|ul|ol|table)\b).)*)(</\2>)~isu', static function (array $block) use ($note, &$removed): string {
            if (!preg_match("~{$note}~iu", $block[3])) {
                return $block[0];
            }
            $lines = preg_split('~(?<=[.!?])\s+(?=[\p{Lu}\d<])~u', $block[3]) ?: [];
            $bad = preg_grep("~{$note}~iu", $lines);
            $left = implode(' ', array_diff_key($lines, $bad));
            // Cắt ngang một thẻ in đậm, liên kết thì hỏng HTML: bỏ thẻ chữ trong đoạn còn lại.
            $left = force_balance_tags($left) === $left ? $left : wp_strip_all_tags($left);
            array_push($removed, ...array_values(array_map('wp_strip_all_tags', $bad)));

            return trim(wp_strip_all_tags($left)) === '' && strtolower($block[2]) !== 'td' ? '' : $block[1] . $left . $block[4];
        }, $html);
    }

    /** Quét ghi chú sửa bài trong nội dung đã lưu, có thì lưu lại bản sạch. */
    private function clean_editor_notes(int $post_id): void
    {
        $content = (string) get_post_field('post_content', $post_id, 'raw');
        $removed = [];
        $clean = self::strip_editor_notes($content, $removed);
        if ($removed && trim($clean) !== '' && $clean !== $content) {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $clean]));
            error_log("Cửa kiểm tra - {$post_id} - xóa " . count($removed) . ' ghi chú sửa bài: ' . mb_substr(implode(' | ', $removed), 0, 500));
        }
    }

    /** Đoạn, ý hoặc ô bảng kết thúc bằng dấu ba chấm: câu bị bỏ lửng. Dấu ba chấm trong ngoặc ("(B, C, D...)") là liệt kê, không tính. @return string[] */
    private static function open_blocks(string $html): array
    {
        $html = (string) preg_replace('~<h2\b[^>]*>\s*Nguồn tham khảo\s*</h2>.*$~isu', '', $html);
        preg_match_all('~<(p|li|td)\b[^>]*>(?:(?!</?(?:p|li|td|ul|ol|table)\b).)*</\1>~isu', $html, $found);

        return array_values(array_filter(array_unique($found[0]), static fn(string $block): bool => preg_match('/(?:\.{3}|…)\s*$/u', self::guard_text($block)) === 1));
    }

    /** Viết nốt câu bỏ lửng theo dữ kiện. Không viết được thì bỏ câu đó, cả đoạn chỉ có một câu thì khép lại bằng dấu chấm. */
    private function finish_open_sentences(int $post_id, int $partner_id): void
    {
        $content = $before = (string) get_post_field('post_content', $post_id, 'raw');
        $open = array_values(array_filter(self::open_blocks($content), static fn(string $block): bool => substr_count($content, $block) === 1));
        if (!$open) {
            return;
        }
        $new = [];
        try {
            $this->set_progress($post_id, 1);
            $list = [];
            foreach ($open as $index => $block) {
                preg_match_all('~<h[23]\b[^>]*>(.*?)</h[23]>~isu', (string) strstr($content, $block, true), $heads);
                $list[] = "[{$index}] Dưới tiêu đề \"" . trim(wp_strip_all_tags((string) end($heads[1]))) . "\": {$block}";
            }
            $result = $this->call_gemini_v3($partner_id, [$this->facts_prompt($post_id), "[ĐOẠN BỎ LỬNG]\n" . implode("\n\n", $list), <<<'PROMPT'
                Các đoạn trên kết thúc bằng câu bỏ lửng "...". Viết lại từng đoạn cho trọn:
                - Câu bỏ lửng phải nói hết ý mà người đọc đang chờ dưới tiêu đề đó, dựa vào dữ kiện. Liệt kê ví dụ thì khép lại bằng dấu chấm. Không có căn cứ để viết tiếp thì bỏ câu đó.
                - Các câu khác giữ nguyên. Thêm tối đa 25 từ. Không thêm số liệu mới, không nhắc tới "dữ kiện", không dùng dấu ba chấm. Giữ thẻ bao ngoài.
                Chỉ trả về JSON hợp lệ, không bọc markdown: { "items": [ { "id": <số trong ngoặc vuông>, "html": "<cả đoạn sau khi sửa>" } ] }.
                PROMPT], true, null, 'Bạn là biên tập viên, viết câu trọn ý.', false, $post_id, 'assist');
            $data = is_array($result) ? $this->handle_gemini_json((string) ($result['text'] ?? '')) : null;
            foreach (is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
                $index = is_array($item) && is_numeric($item['id'] ?? null) ? (int) $item['id'] : -1;
                $html = is_array($item) && is_string($item['html'] ?? null) ? trim($item['html']) : '';
                if (!isset($open[$index]) || self::guard_text($html) === '' || preg_match('/\.{3}|…|dữ kiện/iu', $html)) {
                    continue;
                }
                $tag = static fn(string $block): string => preg_match('~^<(\w+)\b.*</\1>$~su', $block, $name) ? strtolower($name[1]) : '';
                if ($tag($html) !== '' && $tag($html) === $tag($open[$index]) && preg_match_all('~<(?:p|li|td|ul|ol|table|h\d)\b~i', $html) === 1 && !$this->html_tag_balance($html)
                    && $this->count_length($html, 'word') <= $this->count_length($open[$index], 'word') + 35 && !$this->adds_new_number($html, $content . "\n" . $this->facts_text($post_id))) {
                    $new[$index] = $html;
                }
            }
        } catch (Throwable $e) {
            error_log("finish_open_sentences [{$post_id}]: " . $e->getMessage());
        }
        foreach ($open as $index => $block) {
            $content = str_replace($block, $new[$index] ?? self::close_open_block($block), $content);
        }
        if ($content !== $before && trim($content) !== '') {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $content]));
            error_log("Cửa kiểm tra - {$post_id} - " . count($open) . ' câu bỏ lửng, viết nốt ' . count($new) . ': ' . mb_substr(implode(' | ', array_map(static fn(int $index): string => self::guard_text($open[$index]) . ' => ' . self::guard_text($new[$index] ?? self::close_open_block($open[$index])), array_keys($open))), 0, 900));
        }
    }

    private static function close_open_block(string $block): string
    {
        $cut = (string) preg_replace('~(?<=[.!?])\s+[^.!?<>]*(?:\.{3}|…)\s*(?=</\w+>$)~u', '', $block);

        return $cut !== $block ? $cut : (string) preg_replace('~\s*(?:\.{3}|…)(\s*(?:</\w+>\s*)+)$~u', '.$1', $block);
    }

    /**
     * AI viết rơi chữ trong một cụm quen thuộc ("gấp phép lái xe"): bài và nguồn đều chỉ dùng một chữ đứng trước ba chữ sau đó thì sửa theo.
     */
    private static function fix_slipped_words(string $html, string $reference): string
    {
        $words = self::guard_words($reference);
        $heads = [];
        for ($i = 0; $i + 3 < count($words); $i++) {
            $tail = "{$words[$i + 1]} {$words[$i + 2]} {$words[$i + 3]}";
            $heads[$tail][$words[$i]] = ($heads[$tail][$words[$i]] ?? 0) + 1;
        }

        return (string) preg_replace_callback('/(?<![\p{L}\p{N}])(\p{L}+)(?=\s+(\p{L}+)\s+(\p{L}+)\s+(\p{L}+))/u', static function (array $found) use ($heads): string {
            $list = $heads[mb_strtolower("{$found[2]} {$found[3]} {$found[4]}")] ?? [];
            $word = mb_strtolower($found[1]);
            arsort($list);
            $right = (string) array_key_first($list);
            if (isset($list[$word]) || ($list[$right] ?? 0) < 4 || $list[$right] < array_sum($list) * 0.8) {
                return $found[0];
            }
            [$a, $b] = [remove_accents($word), remove_accents($right)];
            if ($a === '' || $b === '' || $a[0] !== $b[0] || strlen($b) < 3 || levenshtein($a, $b) > 2) {
                return $found[0];
            }

            return preg_match('/^\p{Lu}/u', $found[1]) ? mb_strtoupper(mb_substr($right, 0, 1)) . mb_substr($right, 1) : $right;
        }, $html);
    }

    /**
     * Chấm từng chỗ sửa của một bước. Trả về lý do trả lại, theo vị trí trong $changes.
     *
     * @param array<int, array{old: ?string, new: ?string, prev: ?string}> $changes
     * @return array<int, string>
     */
    private function guard_verdicts(int $post_id, int $partner_id, string $before, string $after, array $changes): array
    {
        $bad = $edits = $losses = [];
        $flat = static fn(string $html): array => array_flip(array_map(static fn(string $block): string => implode(' ', self::guard_words(self::guard_text($block))), self::guard_blocks($html)));
        [$had, $has] = [$flat($before), $flat($after)];
        foreach ($changes as $index => $change) {
            [$old, $new] = [self::guard_text((string) $change['old']), self::guard_text((string) $change['new'])];
            // Đoạn chỉ chuyển chỗ trong bài thì không phải thêm hay mất.
            if (($change['new'] === null && isset($has[implode(' ', self::guard_words($old))])) || ($change['old'] === null && isset($had[implode(' ', self::guard_words($new))]))) {
                continue;
            }
            if ($change['new'] !== null && self::has_editor_note($new) && !self::has_editor_note($old)) {
                $bad[$index] = 'lẫn ghi chú';
                continue;
            }
            if ($change['new'] !== null) {
                $edits["e{$index}"] = [
                    'type' => 'choice',
                    'instructions' => ($old === '' ? 'Đoạn cũ: (chưa có, đoạn mới được viết thêm)' : "Đoạn cũ: \"{$old}\"") . "\nĐoạn mới: \"{$new}\"\nBiên tập viên muốn thay đoạn cũ bằng đoạn mới. Xét riêng phần khác nhau: có nhận không?",
                    'criteria' => [
                        'nhan' => 'Nhận: phần đổi chỉ là cách diễn đạt, hoặc nói đúng hơn, đủ hơn; điều mới có trong dữ kiện, có ở chỗ khác của bài, hoặc là thao tác và kiến thức thông thường ai trong nghề cũng đồng ý.',
                        'them' => 'Không: phần mới nêu một quy định, điều kiện, đối tượng, ngưỡng, hậu quả hoặc nguồn cụ thể mà cả đoạn cũ, dữ kiện và phần còn lại của bài đều không có.',
                        'nguoc' => 'Không: phần mới làm câu trái với dữ kiện hoặc trái nghĩa đoạn cũ đang đúng: trước thành sau, được thành không được, đổi đối tượng, đổi mốc áp dụng.',
                        'hong' => 'Không: câu mới sai chữ, cụt, vô nghĩa, hoặc ô trong dòng bảng không còn nói về cùng một việc.',
                    ],
                ];
            }
            // Xoá hẳn: hỏi tách hai câu ngắn, AI nhỏ chấm chắc hơn một câu gộp.
            if ($new === '') {
                $losses["m{$index}"] = [
                    'type' => 'choice',
                    'instructions' => "Đoạn đã bị xoá khỏi bài: \"{$old}\"\nBài sau khi sửa (ở phần tài liệu) có chỗ nào nói lại ý này không?",
                    'criteria' => ['con' => 'Còn: có câu, ô bảng hoặc gạch đầu dòng khác nói cùng ý.', 'mat' => 'Không còn chỗ nào nói ý này.'],
                ];
                $losses["i{$index}"] = [
                    'type' => 'choice',
                    'instructions' => "Đoạn: \"{$old}\"\nĐoạn này là loại nào?",
                    'criteria' => [
                        'ich' => 'Cho người đọc biết một điều cụ thể: giấy tờ, bước, cách làm, cảnh báo, mức, mốc, giới hạn, hoặc khi nào không cần, không có lợi.',
                        'chung' => 'Câu dẫn, câu nối, lời chung chung, hoặc khen chê không kèm điều gì cụ thể.',
                    ],
                ];
                continue;
            }
            // Bản mới mất con số hay mất nhiều chữ: hỏi xem người đọc có hụt điều gì không.
            $gone = array_diff(self::guard_words($old), self::guard_words($new));
            if ($old !== '' && ( count($gone) >= 6 || preg_grep('/\d/', $gone))) {
                $losses["m{$index}"] = [
                    'type' => 'choice',
                    'instructions' => "Đoạn trước khi sửa: \"{$old}\"\nSau khi sửa: \"{$new}\"\nBài sau khi sửa (ở phần tài liệu) có bị hụt điều gì người đọc cần không?",
                    'criteria' => [
                        'du' => 'Không hụt: ý bị bỏ vẫn còn ở chỗ khác trong bài, hoặc là câu dẫn, lời chung chung, ý lặp, hoặc điều dữ kiện không xác nhận.',
                        'mat' => 'Hụt: bỏ mất một giấy tờ, bước, điều kiện, mức hoặc mốc mà dữ kiện có nêu, người đọc cần để làm hoặc để chọn, và không còn ở chỗ nào khác trong bài.',
                    ],
                ];
            }
        }
        $facts = array_column($this->article_facts($post_id) ?? [], 'fact');
        // Tên văn bản là căn cứ để người đọc tra lại: cả bài không còn chỗ nào nhắc thì trả lại câu cũ.
        $laws = static function (string $text): array {
            preg_match_all('~\d+(?:\.\d+)?/20\d\d/[\p{Lu}\d-]+~u', $text, $found);

            return array_unique($found[0]);
        };
        $gone_laws = array_diff(array_intersect($laws($before), $laws(implode("\n", $facts))), $laws($after));
        foreach ($gone_laws ? $changes : [] as $index => $change) {
            if (array_intersect($gone_laws, $laws((string) $change['old']))) {
                $bad[$index] ??= 'mất tên văn bản';
                unset($edits["e{$index}"], $losses["m{$index}"], $losses["i{$index}"]);
            }
        }
        $head = 'Chủ đề: ' . $this->focus_keyword($post_id) . '. Hôm nay là ngày ' . wp_date('d/m/Y') . ".\n\nDữ kiện đã tra:\n- " . ($facts ? mb_substr(implode("\n- ", $facts), 0, 14000) : 'chưa có');
        $plain = static fn(string $html): string => mb_substr(implode("\n", array_map(self::guard_text(...), self::guard_blocks($html))), 0, 16000);
        $gemini = new SOCGemini();
        // AI nghẽn thì câu chưa trả lời được hỏi lại một lần; vẫn không có thì ghi log, vì chỗ sửa đó chưa được kiểm tra.
        $ask = static function (string $input, array $questions) use ($gemini, $post_id): array {
            $answers = $questions ? $gemini->decide($input, $questions) : [];
            $left = array_diff_key($questions, $answers);
            $answers += $left ? $gemini->decide($input, $left) : [];
            $left = count(array_diff_key($questions, $answers));
            if ($left) {
                error_log("Cửa kiểm tra - {$post_id} - AI không trả lời {$left}/" . count($questions) . ' câu, các chỗ sửa đó chưa được kiểm tra.');
            }

            return $answers;
        };
        $answers = $ask("{$head}\n\nBài trước khi sửa:\n" . $plain($before), $edits);
        $doubt = [];
        $names = ['them' => 'thêm điều không có nguồn', 'nguoc' => 'đảo nghĩa', 'hong' => 'hỏng câu'];
        foreach ($edits as $id => $unused) {
            $scores = array_map('floatval', (array) ($answers[$id]['probabilities'] ?? []));
            if ($scores && ($scores['nhan'] ?? 0) < self::$guardFloor) {
                unset($scores['nhan']);
                arsort($scores);
                $doubt[(int) substr($id, 1)] = $names[array_key_first($scores)] ?? 'không nên nhận';
            }
        }
        $bad += $this->confirm_bad_edits($head, $changes, $doubt);
        // Đoạn mới bảo dùng, bảo làm đúng thứ mà chỗ khác của bài dặn tránh: đặt hai câu cạnh nhau rồi hỏi.
        $clash = [];
        foreach ($changes as $index => $change) {
            // Dòng bảng nêu mức cho từng trường hợp ("dưới 30 ngày không phải thi", "trên 1 năm thi lại"), khác nhau là đúng.
            if ($change['new'] === null || isset($bad[$index]) || preg_match('/<t[dr]\b/i', $change['new'])) {
                continue;
            }
            $new = self::guard_text($change['new']);
            foreach (self::clashing_lines($after, self::guard_text((string) $change['old']), $new) as $n => $line) {
                $clash["x{$index}_{$n}"] = [
                    'type' => 'noul',
                    'instructions' => "Lời dặn: \"{$line}\"\nHướng dẫn: \"{$new}\"\nHai câu ở cùng một bài. Người làm theo hướng dẫn có vi phạm lời dặn không?",
                    'criteria' => [
                        'true_description' => 'Có: hướng dẫn bảo dùng hoặc làm đúng thứ lời dặn cấm.',
                        'false_description' => 'Không: hướng dẫn không bảo dùng, không bảo làm thứ đó, hoặc cũng dặn tránh như vậy.',
                    ],
                ];
            }
        }
        // Chỉ gửi hai câu cần so, không kèm dữ kiện: một nguồn có thể khuyên đúng thứ mà bài dặn tránh.
        foreach ($ask('Chủ đề: ' . $this->focus_keyword($post_id), $clash) as $id => $answer) {
            if ((float) ($answer['noul'] ?? 0) >= 0.5) {
                $bad[(int) substr((string) $id, 1)] ??= 'trái lời dặn khác trong bài';
            }
        }
        $answers = $ask("{$head}\n\nBài sau khi sửa:\n" . $plain($after), $losses);
        // Điều bị bỏ có thể vốn đã sai so với nguồn: lấy lại đoạn cũ là lấy lại lỗi. Hỏi rõ trước khi trả lại.
        $lost = array_filter($losses, static fn(string $id): bool => $id[0] === 'm' && (float) ($answers['i' . substr($id, 1)]['probabilities']['chung'] ?? 0) <= 0.5 && !isset($bad[(int) substr($id, 1)]) && (float) ($answers[$id]['probabilities']['mat'] ?? 0) > 1 - self::$guardFloor, ARRAY_FILTER_USE_KEY);
        $check = [];
        foreach ($lost as $id => $unused) {
            [$old, $new] = [self::guard_text((string) $changes[(int) substr($id, 1)]['old']), self::guard_text((string) $changes[(int) substr($id, 1)]['new'])];
            $check[$id] = [
                'type' => 'choice',
                'instructions' => "Đoạn cũ: \"{$old}\"\n" . ($new === '' ? 'Đoạn này đã bị xoá.' : "Đoạn mới: \"{$new}\"") . "\nĐối chiếu với dữ kiện: điều có ở đoạn cũ mà không còn ở đoạn mới là đúng hay sai?",
                'criteria' => [
                    'dung' => 'Đúng: dữ kiện có nói như vậy, hoặc là bước, cảnh báo, giấy tờ, kiến thức phổ thông không trái với dữ kiện.',
                    'sai' => 'Sai: con số có thật nhưng gán cho việc khác, khoảng số khác với khoảng dữ kiện nêu, mức của riêng một hãng hay một loại nói thành mức chung, hoặc điều chỉ thông báo nói thành việc bắt buộc.',
                ],
            ];
        }
        $answers = $ask($head, $check);
        foreach ($check as $id => $unused) {
            $scores = (array) ($answers[$id]['probabilities'] ?? []);
            if ((float) ($scores['sai'] ?? 0) <= 0.5) {
                $bad[(int) substr($id, 1)] = 'mất thông tin';
            }
        }

        return $bad;
    }

    /** @return string[] Câu dặn tránh ở chỗ khác của bài, có chung ít nhất một cụm hai chữ với phần vừa thêm vào đoạn mới; tối đa hai câu. */
    private static function clashing_lines(string $article, string $old, string $new): array
    {
        $pairs = static function (string $text): array {
            $words = self::guard_words($text);

            return array_map(static fn(int $at): string => "{$words[$at]} {$words[$at + 1]}", array_keys(array_slice($words, 0, -1)));
        };
        $added = array_diff($pairs($new), $pairs($old));
        $lines = [];
        foreach ($added ? self::guard_blocks($article) : [] as $block) {
            $text = self::guard_text($block);
            if ($text === $new) {
                continue;
            }
            foreach (preg_split('/(?<=[.!?;])\s+/u', $text) ?: [] as $line) {
                if (!preg_match('/(?<!\p{L})(?:tránh|đừng|cấm|(?:không|chớ)(?: \p{L}+)? (?:nên|được|dùng|sử dụng|cho|để|đổ|bật|ăn|uống|mua|chọn|trộn))(?!\p{L})(.*)$/iu', $line, $what)) {
                    continue;
                }
                // Chỉ tính phần đứng sau chữ dặn tránh: đó mới là thứ phải tránh.
                $same = count(array_intersect($added, $pairs($what[1])));
                if ($same) {
                    $lines[$line] = $same;
                }
            }
        }
        arsort($lines);

        return array_slice(array_keys($lines), 0, 2);
    }

    /**
     * Hỏi lại các chỗ bị nghi bằng câu hỏi khác: phần khác nhau là loại gì. Dặn thêm một thao tác an toàn thì không sao,
     * còn thêm quy định, đối tượng hay con số mà nguồn không có thì người đọc làm theo sẽ sai.
     *
     * @param array<int, string> $doubt
     * @return array<int, string>
     */
    private function confirm_bad_edits(string $head, array $changes, array $doubt): array
    {
        $questions = [];
        foreach ($doubt as $index => $why) {
            [$old, $new] = [self::guard_text((string) $changes[$index]['old']), self::guard_text((string) $changes[$index]['new'])];
            $questions["d{$index}"] = [
                'type' => 'choice',
                'instructions' => 'Câu A: "' . ($old === '' ? '(không có)' : $old) . "\"\nCâu B: \"{$new}\"\nĐiều câu B nói khác câu A thuộc loại nào?",
                'criteria' => [
                    'dien_dat' => 'Cùng ý, chỉ khác cách nói; hoặc câu B nói chừng mực hơn, rõ điều kiện hơn; hoặc câu B bớt đi một phần.',
                    'dung' => 'Điều khác đó có trong dữ kiện, hoặc câu B đúng theo dữ kiện hơn câu A.',
                    'thao_tac' => 'Câu B dặn thêm thao tác, cách kiểm tra, cách dùng an toàn hoặc giải thích phổ thông, làm theo không gây hại và không cần nguồn.',
                    'bia' => 'Câu B khẳng định một quy định, quyền lợi, đối tượng áp dụng, con số, mốc hoặc đặc điểm cụ thể mà dữ kiện không nêu.',
                    'trai' => 'Câu B nói ngược câu A hoặc ngược dữ kiện, người làm theo câu B sẽ làm sai.',
                    'hong' => 'Câu B sai chữ, cụt, vô nghĩa, hoặc các ô trong dòng bảng không nói về cùng một việc.',
                ],
            ];
        }
        $answers = $questions ? (new SOCGemini())->decide($head, $questions) : [];
        $bad = [];
        foreach ($doubt as $index => $why) {
            $scores = array_map('floatval', (array) ($answers["d{$index}"]['probabilities'] ?? []));
            // Không hỏi lại được thì tin lần chấm đầu: đoạn cũ là bản đã qua các bước trước.
            if (!$scores || ($scores['bia'] ?? 0) + ($scores['trai'] ?? 0) + ($scores['hong'] ?? 0) > 0.5) {
                $bad[$index] = $why;
            }
        }

        return $bad;
    }

    /** Bài sau bước sửa, với những chỗ sửa hỏng đã trả lại như trước. */
    private function guard_edits(int $post_id, int $partner_id, string $before, string $after, string $step = ''): string
    {
        if (trim($before) === '' || trim($after) === '' || $before === $after) {
            return $after;
        }
        try {
            $after = self::fix_slipped_words($after, wp_strip_all_tags(str_replace('<', ' <', $before)) . ' . ' . implode(' . ', array_column($this->article_facts($post_id) ?? [], 'fact')));
            $changes = self::guard_changes($before, $after);
            if (!$changes || !$this->can_use_decision($partner_id)) {
                return $after;
            }
            $this->set_progress($post_id, 1);
            $bad = $this->guard_verdicts($post_id, $partner_id, $before, $after, $changes);
            $result = $after;
            $undone = [];
            foreach ($bad as $index => $why) {
                $next = $this->undo_edit($result, $changes[$index]);
                if ($next !== null) {
                    $result = $next;
                    $undone[] = "({$why}) " . mb_substr(self::guard_text((string) ($changes[$index]['new'] ?? $changes[$index]['old'])), 0, 160);
                }
            }
            $result = $this->refill_sections($post_id, $before, $result);
            error_log("Cửa kiểm tra - {$post_id} - {$step}: " . count($changes) . ' chỗ sửa, trả lại ' . count($undone) . '/' . count($bad) . ($undone ? ': ' . implode(' | ', $undone) : ''));

            return $result;
        } catch (Throwable $e) {
            error_log("guard_edits [{$post_id}]: " . $e->getMessage());

            return $after;
        }
    }

    /**
     * Bảng có tên cột nói một việc mà các dòng nói việc khác thì người đọc tra nhầm: nhờ AI dựng lại từ dữ kiện,
     * dựng hai lần chưa đạt thì hỏi lại lần nữa rồi mới bỏ bảng, vì bộ chấm cũng có lúc chê nhầm bảng tốt.
     */
    private function check_tables(int $post_id, int $partner_id, string $content): string
    {
        preg_match_all('~<table\b.*?</table>~is', $content, $found);
        $tables = array_values(array_filter(array_unique($found[0]), static fn(string $table): bool => substr_count($content, $table) === 1));
        if (!$tables || !$this->can_use_decision($partner_id)) {
            return $content;
        }
        $rows = static fn(string $table): string => implode("\n", array_map(self::guard_text(...), self::guard_blocks($table)));
        $topic = 'Chủ đề bài viết: ' . $this->focus_keyword($post_id);
        // Hỏi từng dòng: chấm cả bảng một lượt thì AI hay bỏ sót hoặc chê nhầm.
        $wrong = static function (array $list, float $share = 0.5) use ($topic): array {
            $questions = $count = [];
            foreach ($list as $index => $table) {
                $lines = array_map(static fn(string $row): array => array_map('trim', explode(' | ', self::guard_text($row))), self::guard_blocks($table));
                $names = array_shift($lines) ?? [];
                $lines = array_slice(array_filter($lines, static fn(array $cells): bool => count($cells) === count($names)), 0, 10);
                $count[$index] = count($lines);
                foreach ($lines as $row => $cells) {
                    $questions["t{$index}_{$row}"] = [
                        'type' => 'noul',
                        'instructions' => "Trong một bảng có các dòng:\n" . implode("\n", array_map(static fn(string $name, string $cell): string => "- Cột \"{$name}\" ghi: \"{$cell}\"", $names, $cells)) . "\nNội dung ghi có đúng loại thông tin mà tên cột gọi không?",
                        'criteria' => [
                            'true_description' => "Đúng loại: \"{$cells[0]}\" là một trường hợp, một mục hoặc một giá trị thuộc \"{$names[0]}\"; các cột sau nói về nó. Ghi ngắn hay thiếu chi tiết vẫn tính là đúng.",
                            'false_description' => "Sai loại: \"{$cells[0]}\" không thể gọi là \"{$names[0]}\", hoặc các cột sau trả lời một câu hỏi khác hẳn tên cột.",
                        ],
                    ];
                }
            }
            $answers = $questions ? (new SOCGemini())->decide($topic, $questions) : [];

            return array_filter($list, static function (int $index) use ($answers, $count, $share): bool {
                $bad = 0;
                for ($row = 0; $row < $count[$index]; $row++) {
                    $bad += (float) ($answers["t{$index}_{$row}"]['noul'] ?? 1) < 0.4 ? 1 : 0;
                }

                return $count[$index] >= 2 && $bad >= $count[$index] * $share;
            }, ARRAY_FILTER_USE_KEY);
        };
        try {
            foreach ($wrong($tables) as $table) {
                $at = (int) strpos($content, $table);
                $near = self::guard_text((string) substr($content, max(0, (int) strrpos(substr($content, 0, $at), '<h2')), $at - max(0, (int) strrpos(substr($content, 0, $at), '<h2'))));
                $prompt = [
                    $this->facts_prompt($post_id),
                    "[PHẦN CHỮ NGAY TRƯỚC BẢNG]\n" . mb_substr($near, -1500),
                    "[BẢNG]\n{$table}",
                    "Bảng trên có tên cột và nội dung các dòng không khớp nhau. Dựng lại bảng cho đúng điều phần chữ ngay trước bảng giới thiệu:\n"
                        . "- Mỗi ô đúng loại thông tin của tên cột, các ô cùng dòng nói về cùng một thứ. Tên cột sai thì đổi tên cột, dòng lạc thì bỏ, dòng thiếu thì thêm từ dữ kiện.\n"
                        . "- Mọi con số và quy định phải có trong dữ kiện hoặc phần chữ đã cho. Ô ngắn gọn, từ hai đến sáu dòng.\n"
                        . 'Chỉ trả về đúng một thẻ <table> hoàn chỉnh với thead, tbody, không CSS, không giải thích.',
                ];
                for ($try = 0, $good = false; $try < 2 && !$good; $try++) {
                    $new = (string) (new SOCGemini())->askLite($prompt);
                    $new = preg_match('~<table\b.*?</table>~is', $new, $match) ? (string) preg_replace('~\s+(?:style|class)="[^"]*"~i', '', $match[0]) : '';
                    $good = $new !== '' && substr_count(strtolower($new), '<tr') >= 3 && !self::has_editor_note(self::guard_text($new))
                        && !$this->adds_new_number($new, $content . "\n" . $this->facts_text($post_id)) && !$wrong([$new]);
                }
                $drop = !$good && $wrong([$table], 0.75);
                $content = $good ? str_replace($table, $new, $content) : ($drop ? $this->without_table($content, $table) : $content);
                error_log("Kiểm tra bảng - {$post_id} - bảng lệch tên cột, " . ($good ? 'dựng lại' : ($drop ? 'không dựng lại được, bỏ bảng' : 'chưa dựng lại được, giữ bảng cũ')) . ': ' . mb_substr(str_replace("\n", ' / ', $rows($table)), 0, 300));
            }
        } catch (Throwable $e) {
            error_log("check_tables [{$post_id}]: " . $e->getMessage());
        }

        return $content;
    }

    /** Bỏ một bảng cùng câu dẫn tới nó. Mục chỉ có mỗi bảng thì giữ, vì bỏ đi còn trơ tiêu đề. */
    private function without_table(string $content, string $table): string
    {
        $at = (int) strpos($content, $table);
        [$head, $tail] = [substr($content, 0, $at), substr($content, $at + strlen($table))];
        // Thẻ bọc ngoài bảng phải bỏ cùng.
        if (preg_match('~<figure\b[^>]*>\s*$~i', $head, $open) && preg_match('~^(?:(?!<figure\b).)*?</figure>~is', $tail, $close)) {
            [$head, $tail] = [substr($head, 0, -strlen($open[0])), substr($tail, strlen($close[0]))];
        }
        $head = (string) preg_replace_callback('~<p\b[^>]*>((?:(?!</p>).)*)</p>\s*$~isu', static function (array $found): string {
            $lines = preg_split('~(?<=[.!?:])\s+(?=[\p{Lu}<])~u', trim($found[1])) ?: [];
            $kept = array_filter($lines, static fn(string $line): bool => !preg_match('/(?<!\p{L})bảng (?:dưới|sau|trên|này|bên)|(?:dưới đây|sau đây|như sau)[^.]*[:.]?\s*$|:\s*$/iu', wp_strip_all_tags($line)));

            return count($kept) === count($lines) ? $found[0] : ($kept ? '<p>' . force_balance_tags(implode(' ', $kept)) . '</p>' : '');
        }, $head);
        if (preg_match('~<h[2-4]\b[^>]*>(?:(?!</h[2-4]>).)*</h[2-4]>\s*$~isu', $head) && !preg_match('~^\s*<(?:p|ul|ol|table|figure)\b~i', $tail)) {
            return $content;
        }

        return rtrim($head) . "\n" . ltrim($tail);
    }

    /** Mục mất cả danh sách hoặc bảng, chỉ còn câu dẫn ("gồm các trường hợp dưới đây") thì đặt lại danh sách, bảng cũ ngay sau câu dẫn. */
    private function refill_sections(int $post_id, string $before, string $after): string
    {
        $title = static fn(string $part): string => preg_match('~^<h2\b.*?</h2>~is', $part, $head) ? implode(' ', self::guard_words(self::guard_text($head[0]))) : '';
        $old = [];
        foreach ($this->article_sections($before) as $part) {
            $old[$title($part)] = $part;
        }
        $kept = array_flip(array_map(static fn(string $block): string => implode(' ', self::guard_words(self::guard_text($block))), self::guard_blocks($after)));
        $parts = $this->article_sections($after);
        foreach ($parts as $index => $part) {
            $was = $old[$title($part)] ?? '';
            if ($title($part) === '' || $was === '' || preg_match('~<(?:ul|ol|table|h3)\b~i', $part) || !preg_match('~<(ul|ol|table)\b.*?</\1>~is', $was, $list)) {
                continue;
            }
            preg_match_all('~<p\b[^>]*>(?:(?!</p>).)*</p>~is', $part, $lines);
            $lead = self::guard_text($lines[0][0] ?? '');
            $rows = self::guard_blocks($list[0]);
            $moved = count(array_filter($rows, static fn(string $row): bool => isset($kept[implode(' ', self::guard_words(self::guard_text($row)))])));
            if (!$rows || $moved * 2 >= count($rows) || (count($lines[0]) > 1 && !preg_match('/:$|(?:dưới đây|sau đây|như sau)[^.]*\.?$/iu', $lead))) {
                continue;
            }
            $at = $lead === '' ? strlen((string) preg_replace('~^(<h2\b.*?</h2>).*$~is', '$1', $part)) : strpos($part, $lines[0][0]) + strlen($lines[0][0]);
            $parts[$index] = substr($part, 0, $at) . "\n" . $list[0] . "\n" . ltrim(substr($part, $at));
            error_log("Cửa kiểm tra - {$post_id} - đặt lại danh sách của mục chỉ còn câu dẫn: " . $title($part));
        }

        return implode('', $parts);
    }

    /** Trả một chỗ sửa về như cũ. Không tìm được đúng một chỗ thì để nguyên và trả về null. */
    private function undo_edit(string $content, array $change): ?string
    {
        ['old' => $old, 'new' => $new, 'prev' => $prev] = $change;
        if ($new !== null) {
            if (substr_count($content, $new) !== 1) {
                return null;
            }
            if ($old !== null) {
                return str_replace($new, $old, $content);
            }

            return $this->drop_block($content, $new);
        }
        // Đoạn bị xoá: chỉ đặt lại khi chỗ cũ còn nguyên, là ngay sau một đoạn cùng loại, hoặc sau tiêu đề với đoạn văn.
        $tag = static fn(?string $block): string => strtolower((string) preg_replace('~^<(\w+).*~s', '$1', (string) $block));
        $same = $tag($prev) === $tag($old) || ($tag($old) === 'p' && preg_match('/^h[2-6]$/', $tag($prev)));
        if ($prev === null || !$same || preg_match('/^h[1-6]$/', $tag($old)) || substr_count($content, $prev) !== 1) {
            return null;
        }

        return str_replace($prev, $prev . "\n" . $old, $content);
    }
}
