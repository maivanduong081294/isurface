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
    ];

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
                $limit['min'] = $rule['min'];
            }
        }

        return $limit;
    }

    /** @return array<string, array> Giới hạn áp dụng cho bài này. */
    private function get_length_limits(int $post_id): array
    {
        $prompts = $this->get_article_prompt_config_for_post($post_id);

        return array_filter($this->parse_meta_lengths((string) ($prompts['meta_prompt'] ?? '')) + [
            'short_description' => $this->merge_length_rules($this->find_length_rules($this->get_excerpt_prompt($post_id))),
            // Bài sản phẩm: độ dài do code đặt theo lượng dữ liệu, xem product_length_limit().
            'article' => $this->is_product_article($post_id)
                ? $this->product_length_limit($post_id)
                : $this->parse_article_length((string) ($prompts['article_prompt'] ?? '')),
        ]);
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
        $gemini = new SOCGemini();
        $api_key = $this->getApiKeyContent((int) get_post_meta($post_id, 'pg_partner', true));
        if ($api_key) {
            $gemini->setDefaultAPIKey($api_key);
        }
        $response = $gemini->generate_content_AI([$prompt], [], [], 'Bạn là biên tập viên SEO, chuyên chỉnh câu chữ cho đúng độ dài mà không đổi ý.');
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
                // Bài viết được lệch 10%: ép đúng số từ dễ làm bài lan man.
                'ok' => $gap === 0 || ($key === 'article' && $gap <= ($limit['max'] ?: $limit['min']) * 0.1),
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
