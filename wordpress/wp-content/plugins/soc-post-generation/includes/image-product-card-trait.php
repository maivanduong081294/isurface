<?php

/**
 * Các mẫu ảnh dựng quanh chính sản phẩm, dùng chung 8 catalog với image-template-trait.php:
 * - size-chart (Bảng size): thước dây là hàng tiêu đề của bảng số đo; với áo, thước vắt ngang ngực áo.
 * - inbox-tray (Trong hộp có gì): hộp mở nhìn từ trên, sản phẩm nằm ngăn lớn, phụ kiện nằm các ngăn nhỏ.
 * - dimension-lines (Kích thước trên ảnh): xem image-dimension-card-trait.php.
 *
 * Số đo và danh sách phụ kiện đọc thẳng từ bảng, danh sách trong bài, không qua AI. Không đọc được thì không dùng mẫu này.
 * Ảnh sản phẩm tách được nền thì đặt nổi trên mẫu; không thì ảnh AI vẽ nằm gọn trong ô ảnh hoặc ngăn hộp.
 */
trait SOCPostGenerationImageProductCardTrait
{
    /** Mẫu dựng quanh sản phẩm => trường dữ liệu. */
    private const TPL_CARDS = ['size-chart' => 'size', 'inbox-tray' => 'inbox', 'dimension-lines' => 'dims'];

    // ─── Đọc dữ liệu từ bài ────────────────────────────────────────────────────

    /**
     * Phần HTML của mục (giữa hai heading) chứa vị trí $offset.
     *
     * @return array{0: string, 1: string} [tiêu đề mục, HTML của mục]
     */
    private function card_section(string $content, int $offset): array
    {
        preg_match_all('~<h[1-6]\b[^>]*>(.*?)</h[1-6]>~is', $content, $headings, PREG_OFFSET_CAPTURE);
        [$title, $from, $to] = ['', 0, strlen($content)];
        foreach ($headings[0] as $i => [$tag, $at]) {
            if ($at > $offset) {
                $to = $at;
                break;
            }
            $from = $at + strlen($tag);
            $title = $this->card_text($headings[1][$i][0]);
        }

        return [$title, substr($content, $from, $to - $from)];
    }

    private function card_text(string $html): string
    {
        $text = html_entity_decode(wp_strip_all_tags((string) preg_replace('~<(?:br\s*/?|/p|/li)>~i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text), " \t\n,.;");
    }

    private function card_ucfirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /**
     * Bảng size trong mục: 2 đến 7 cỡ, 1 đến 6 số đo (một cỡ duy nhất thì không có gì để chọn, không dùng). Cỡ nằm ở hàng đầu hay cột đầu đều đọc được.
     * Dòng thiếu ô hoặc ghi cả câu thì bỏ dòng đó.
     *
     * @return array{sizes?: string[], rows?: array<int, array{name: string, cells: string[]}>, unit?: string, note?: string, title?: string}
     */
    private function section_size_table(string $content, int $offset): array
    {
        [$heading, $html] = $this->card_section($content, $offset);
        preg_match_all('~<table\b.*?</table>~is', $html, $tables);
        foreach ($tables[0] as $table) {
            // Ô gộp làm lệch cột: đọc sai số đo thì hại hơn không có ảnh.
            if (preg_match('/\b(?:col|row)span\s*=\s*["\']?(?!1\b)\d/i', $table)) {
                continue;
            }
            preg_match_all('~<tr\b[^>]*>(.*?)</tr>~is', $table, $lines);
            $grid = [];
            foreach ($lines[1] as $line) {
                preg_match_all('~<t[hd]\b[^>]*>(.*?)</t[hd]>~is', $line, $cells);
                $grid[] = array_map(fn(string $cell): string => $this->card_text($cell), $cells[1]);
            }
            $width = count($grid[0] ?? []);
            if (count($grid) < 2 || $width < 2 || array_filter($grid, static fn(array $line): bool => count($line) !== $width)) {
                continue;
            }
            if (!$this->card_sizes(array_slice($grid[0], 1), $grid[0][0])) {
                $first = array_column($grid, 0);
                if (!$this->card_sizes(array_slice($first, 1), $first[0])) {
                    continue;
                }
                $grid = array_map(null, ...$grid);
            }
            $sizes = $this->card_sizes(array_slice($grid[0], 1), $grid[0][0]);
            $rows = $units = [];
            foreach (array_slice($grid, 1) as $line) {
                $unit = '';
                $name = (string) preg_replace_callback('/\s*\(\s*(cm|mm|m|kg|g|inch|in)\s*\)/iu', static function (array $m) use (&$unit): string {
                    $unit = mb_strtolower($m[1]);
                    return '';
                }, $line[0]);
                $cells = array_slice($line, 1);
                foreach ($unit !== '' ? [$unit] : ['cm', 'mm', 'kg', 'inch', 'm', 'g'] as $try) {
                    $has = '/(\d)\s*' . $try . '(?![\p{L}\d])/iu';
                    if (count(preg_grep($has, $cells)) === count($cells)) {
                        $unit = $try;
                    }
                    if ($unit === $try) {
                        $cells = (array) preg_replace($has, '$1', $cells);
                        break;
                    }
                }
                $cells = array_map(static fn(string $cell): string => trim((string) preg_replace('/\s*(?:[-–—~]|đến|tới)\s*(?=\d)/iu', '–', $cell)), $cells);
                $name = $this->card_ucfirst(trim($name));
                $longest = max(array_map('mb_strlen', $cells));
                if ($name === '' || mb_strlen($name) > 22 || in_array('', $cells, true) || $longest > 11 || count(preg_grep('/\d/', $cells)) < count($cells)) {
                    continue;
                }
                $rows[] = ['name' => $name, 'cells' => $cells];
                $units[] = $unit;
            }
            if (!$rows) {
                continue;
            }
            [$rows, $units] = [array_slice($rows, 0, 6), array_slice($units, 0, 6)];
            // Đơn vị chung thì ghi một lần dưới tiêu đề, còn lại ghi ngay sau tên số đo.
            $kinds = array_values(array_unique($units));
            $line = '';
            if (count($kinds) === 1 && $kinds[0] !== '') {
                $line = 'Số đo tính bằng ' . $kinds[0];
            } elseif (count($kinds) === 2 && in_array('kg', $kinds, true) && array_intersect(['cm', 'mm'], $kinds)) {
                $line = 'Chiều dài tính bằng ' . array_values(array_diff($kinds, ['kg']))[0] . ', cân nặng bằng kg';
            } else {
                foreach ($rows as $i => $row) {
                    $rows[$i]['name'] .= $units[$i] !== '' ? ' (' . $units[$i] . ')' : '';
                }
            }
            // Lời khuyên khi số đo nằm giữa hai cỡ: chỉ in khi bài có viết, chép nguyên câu.
            $note = '';
            $prose = $this->card_text(str_replace($tables[0], ' ', $html));
            foreach (preg_split('/(?<=[.!?])\s+/u', $prose) as $sentence) {
                if (mb_strlen($sentence) <= 74 && preg_match('/giữa (?:hai|2) (?:size|cỡ)|phân vân.*(?:size|cỡ)|(?:size|cỡ).*(?:lớn hơn|nhỏ hơn|tăng lên|lùi)/iu', $sentence)) {
                    $note = rtrim($sentence, '.!? ') . '.';
                    break;
                }
            }

            return [
                'sizes' => $sizes,
                'rows' => $rows,
                'unit' => $line,
                'note' => $note,
                'title' => preg_match('/bảng (?:size|cỡ|kích cỡ|quy đổi size)/iu', $heading) && mb_strlen($heading) <= 34 ? $this->card_ucfirst(rtrim((string) preg_replace('/^[\d.\s]+/', '', $heading), ' ?:')) : '',
            ];
        }

        return [];
    }

    /**
     * Tên các cỡ, hoặc mảng rỗng khi đây không phải hàng tên cỡ. Cỡ chữ (S, M, XL) tự nhận ra;
     * cỡ số (36, 37) chỉ nhận khi ô đầu bảng nói về size và các số tăng dần.
     *
     * @return string[]
     */
    private function card_sizes(array $cells, string $corner): array
    {
        if (count($cells) < 2 || count($cells) > 7) {
            return [];
        }
        $names = array_map(static fn(string $cell): string => trim((string) preg_replace('/^(?:size|cỡ|sz)\s*/iu', '', $cell)), $cells);
        if (count(array_unique($names)) !== count($names)) {
            return [];
        }
        $one = '(?:[2-6]?X{0,4}[SML]|[2-6]X)';
        if (count(preg_grep('/^(?:' . $one . '(?:\s*[\/-]\s*' . $one . ')?|free ?size)$/iu', $names)) === count($names)) {
            return array_map('mb_strtoupper', $names);
        }
        $marked = preg_match('/size|cỡ/iu', $corner) || $names !== $cells;
        if (!$marked || count(preg_grep('/^\d{1,3}(?:[.,]5)?$/', $names)) !== count($names)) {
            return [];
        }
        $sorted = array_map(static fn(string $name): float => (float) str_replace(',', '.', $name), $names);
        $check = $sorted;
        sort($check);

        return $check === $sorted ? $names : [];
    }

    /**
     * Những món nằm trong hộp: danh sách đầu tiên của mục nói về trong hộp / phụ kiện đi kèm, hoặc câu "Trong hộp gồm: ...".
     * Phải đọc được đủ mọi món (1 đến 6 phụ kiện), thiếu một món là sai nội dung nên không dùng.
     *
     * @param string $product Tên sản phẩm bài viết về (tiêu đề bài, từ khoá), để biết món nào là sản phẩm chính.
     * @return array{main?: string, items?: array<int, array{name: string, count: string, icon: string}>, box?: bool}
     */
    private function section_inbox_items(string $content, int $offset, string $product): array
    {
        [$heading, $html] = $this->card_section($content, $offset);
        $about = '/trong hộp (?:có|gồm|bao gồm|sản phẩm|gì)|hộp (?:sản phẩm )?(?:gồm|bao gồm|có gì|có những)|full ?box|trọn bộ (?:gồm|bao gồm|sản phẩm|có)|bộ sản phẩm (?:gồm|bao gồm|có)|phụ kiện (?:đi kèm|kèm theo|theo máy|trong hộp)|đi kèm (?:gồm|bao gồm|có)/iu';
        $other = '/mua thêm|nên mua|bán riêng|mua riêng|tương thích|nên có|gợi ý|không (?:đi )?kèm|chưa (?:bao )?gồm/iu';
        $lines = [];
        $lead = '';
        if (preg_match('~^(.*?)<(ul|ol)\b[^>]*>(.*?)</\2>~is', $html, $list)) {
            // Câu ngay trước danh sách mới nói danh sách đó là gì.
            preg_match_all('~<p\b[^>]*>(.*?)</p>~is', $list[1], $before);
            $lead = $this->card_text((string) end($before[1]));
            if (preg_match('/<(?:ul|ol)\b/i', $list[3])) {
                return [];
            }
            preg_match_all('~<li\b[^>]*>(.*?)</li>~is', $list[3], $items);
            $lines = array_map(fn(string $item): string => $this->card_text($item), $items[1]);
            if (!preg_match($about, $heading . ' | ' . $lead) || preg_match($other, $heading . ' | ' . $lead)) {
                $lines = [];
            }
        }
        if (!$lines) {
            foreach (preg_split('/(?<=[.!?])\s+/u', $this->card_text((string) preg_replace('~<(ul|ol|table)\b.*?</\1>~is', ' ', $html))) as $sentence) {
                if (preg_match('/(?:trong hộp|hộp sản phẩm|trọn bộ|bộ sản phẩm|phụ kiện đi kèm|phụ kiện kèm theo)[^:,.]{0,24}?(?:gồm có|bao gồm|gồm|có)\s*:?\s+(.+)$/iu', $sentence, $match) && !preg_match($other, $sentence)) {
                    $lines = preg_split('/\s*,(?!\d)\s*(?:(?:và|cùng)\s+)?|\s+(?:và|cùng)\s+/u', rtrim($match[1], '.! '));
                    $lead = $sentence;
                    break;
                }
            }
        }

        $words = static function (string $text): array {
            preg_match_all('/[\p{L}\d]+/u', mb_strtolower($text), $found);
            return $found[0];
        };
        $about_words = ' ' . implode(' ', $words($product)) . ' ';
        $main = '';
        $items = [];
        foreach ($lines as $line) {
            // Dịch vụ và món không có trong hộp không phải phụ kiện.
            if ($line === '' || preg_match('/^(?:bảo hành|miễn phí|hỗ trợ|giảm|tặng voucher|voucher|freeship|đổi trả|tư vấn|không |chưa )/iu', $line)) {
                continue;
            }
            [$name, $count] = $this->card_item($line);
            if ($name === '' || mb_strlen($name) > 34) {
                return [];
            }
            $first = array_slice($words($name), 0, 2);
            $icon = $this->card_item_icon($name);
            if ($main === '' && count($first) === 2 && str_contains($about_words, ' ' . implode(' ', $first) . ' ') && ($icon === '' || !$items)) {
                $main = $name;
                continue;
            }
            $items[mb_strtolower($name)] = ['name' => $name, 'count' => $count, 'icon' => $icon];
        }
        // Chỉ một món mà không rõ đâu là sản phẩm chính: món đó có thể chính là sản phẩm.
        if (!$items || count($items) > 6 || count($items) === 1 && $main === '') {
            return [];
        }

        return ['main' => $main, 'items' => array_values($items), 'box' => (bool) preg_match('/hộp|full ?box/iu', $heading . ' ' . $lead)];
    }

    /** "01 sợi cáp sạc USB-C: sạc nhanh" thành ["Cáp sạc USB-C", "1 sợi"]. Số lượng để trống khi bài không ghi. */
    private function card_item(string $line): array
    {
        $unit = '(sợi|chiếc|cái|cuốn|quyển|viên|đôi|cặp|tờ)';
        $count = '';
        $line = (string) preg_replace('/\s*(?::|\s[–—-]\s|\bdùng để\b|\bđể\b|\bgiúp\b).*$/u', '', $line);
        $line = (string) preg_replace_callback('/\s*\(([^)]*)\)/u', static function (array $m) use (&$count, $unit): string {
            if (preg_match('/^(?:x\s*)?0*(\d{1,3})\s*' . $unit . '?$/iu', trim($m[1]), $found)) {
                $count = $found[1] . ' ' . mb_strtolower($found[2] ?? '');
            }
            return '';
        }, $line);
        if (preg_match('/^0*(\d{1,2})\s*(?:x\s+|×\s*)?(?:' . $unit . '\s+)?(?=\p{L})(.+)$/iu', $line, $found)) {
            $count = $found[1] . ' ' . mb_strtolower($found[2]);
            $line = $found[3];
        } elseif (preg_match('/^(.+?)\s*[x×]\s*0*(\d{1,2})$/iu', $line, $found)) {
            [$line, $count] = [$found[1], $found[2] . ' '];
        } elseif (preg_match('/^(?:một\s+)?' . $unit . '\s+(.+)$/iu', $line, $found) && preg_match('/^một\s/iu', $line)) {
            [$line, $count] = [$found[2], '1 ' . mb_strtolower($found[1])];
        }
        $count = trim($count);

        return [$this->card_ucfirst(trim($line, " .,;")), $count !== '' && ctype_digit($count) ? 'Số lượng: ' . $count : $count];
    }

    /** Hình vẽ hợp với phụ kiện; rỗng khi chưa có hình, ngăn đó chỉ in tên. */
    private function card_item_icon(string $name): string
    {
        // Thứ tự có nghĩa: "sách hướng dẫn sạc" là sách, "cáp sạc" là cáp chứ không phải củ sạc.
        foreach ([
            'book' => 'hướng dẫn|hdsd|sách|catalog',
            'paper' => 'phiếu|thẻ|giấy|tem|chứng nhận',
            'jack' => '3[.,]5|aux|audio|dây cắm tai|dây âm thanh',
            'plug' => 'dây nguồn|dây điện|cáp nguồn',
            'usb' => 'cáp|dây sạc|usb|type-?c|lightning',
            'charger' => 'củ sạc|cóc sạc|bộ sạc|đầu sạc|cục sạc|adapter|bộ nguồn|củ nguồn|bộ đổi nguồn|sạc',
            'remote' => 'điều khiển|remote',
            'battery' => 'pin|ắc quy',
            'tool' => 'tua ?vít|tô ?vít|tuốc nơ vít|lục giác|cờ lê',
            'screw' => 'ốc|vít|tắc kê|nở',
            'filter' => 'lõi lọc|màng lọc|bộ lọc|lưới lọc|tấm lọc|filter|hepa',
            'brush' => 'bàn chải|chổi|đầu hút|cọ',
            'cloth' => 'khăn',
            'strap' => 'dây đeo|quai đeo|dây treo|dây chuyền',
            'pouch' => 'túi',
            'mouse' => 'chuột',
            'glass' => 'cường lực|miếng dán|kính bảo vệ|ốp',
            'cup' => 'cốc|ly|ca đong|cối',
            'case' => 'hộp|bao đựng|case',
        ] as $icon => $pattern) {
            if (preg_match('/(?<!\p{L})(?:' . $pattern . ')(?!\p{L})/iu', $name)) {
                return $icon;
            }
        }

        return '';
    }

    // ─── Dữ liệu từ thông số sản phẩm ──────────────────────────────────────────

    /**
     * Kích thước và đồ trong hộp ghi ở thông số của sản phẩm. Bài sản phẩm không lặp lại bảng thông số
     * nên phần chữ của bài thường không có đủ dữ liệu cho hai mẫu này.
     *
     * @return array{section_dims?: array, section_inbox?: array}
     */
    private function product_card_data(int $post_id): array
    {
        $product = $this->get_image_product($post_id);
        if (!$product) {
            return [];
        }
        $name = html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $facts = $kit = '';
        foreach ($this->get_product_specs($product) as $spec) {
            [$label, $value] = explode(': ', $spec, 2) + [1 => ''];
            if (preg_match('/trong hộp|(?:phụ kiện|đồ).*kèm|bộ sản phẩm|trọn bộ|full ?box/iu', $label)) {
                foreach (preg_split('/\s*[;,\n](?!\d)\s*(?:(?:và|cùng)\s+)?|\s+và\s+/u', rtrim($value, '. ')) as $item) {
                    $kit .= '<li>' . esc_html($item) . '</li>';
                }
            } else {
                $facts .= '<li>' . esc_html($spec) . '</li>';
            }
        }
        $dims = '<h2>Thông số</h2><ul>' . $facts . '</ul>';
        $inbox = '<h2>Trong hộp có gì</h2><ul>' . $kit . '</ul>';

        return array_filter([
            'section_dims' => $facts === '' ? [] : $this->section_dimensions($dims, strlen($dims) - 5, $name),
            'section_inbox' => $kit === '' ? [] : $this->section_inbox_items($inbox, strlen($inbox) - 5, $name),
        ]);
    }

    /** Dặn AI chọn chỗ hợp với hai mẫu dựng từ thông số sản phẩm. */
    private function product_card_position_prompt(array $data): string
    {
        $rules = array_filter([
            isset($data['section_dims']) ? '- Một ảnh đặt ở đoạn nói về kích thước, trọng lượng hoặc thiết kế của sản phẩm. Ảnh này vẽ đường đo chiều cao, chiều rộng; caption phải có chữ "kích thước".' : '',
            isset($data['section_inbox']) ? '- Một ảnh đặt ở đoạn nhắc tới phụ kiện đi kèm hoặc quy cách đóng gói. Ảnh này bày các món trong hộp; caption phải có chữ "trong hộp".' : '',
        ]);

        return $rules ? "**ẢNH DỰNG TỪ THÔNG SỐ SẢN PHẨM** (ưu tiên hơn quy tắc phân bổ; bài không có đoạn phù hợp thì bỏ qua):\n" . implode("\n", $rules) . "\n- Các ảnh này không được là ảnh đầu tiên của bài." . (count($rules) > 1 ? ' Đây là hai ảnh riêng ở hai đoạn khác nhau, được phép nằm gần nhau; mỗi caption chỉ nói một chủ đề, không gộp kích thước với đồ trong hộp.' : '') : '';
    }

    /**
     * Gắn dữ liệu của sản phẩm vào ảnh có caption hoặc tiêu đề mục nói đúng về nó. Ảnh đầu bài là ảnh bìa nên không nhận;
     * bài đã tự có dữ liệu thì giữ dữ liệu của bài.
     */
    private function attach_product_card_data(array $positions, array $data): array
    {
        $about = [
            'section_inbox' => ['/trong hộp|phụ kiện|đóng gói|trọn bộ/iu'],
            'section_dims' => ['/kích thước/iu', '/thiết kế|trọng lượng|gọn|nhẹ/iu'],
        ];
        foreach ($about as $field => $patterns) {
            if (empty($data[$field]) || array_filter(array_column($positions, $field))) {
                continue;
            }
            foreach ($patterns as $pattern) {
                foreach (['caption', 'heading'] as $source) {
                    foreach ($positions as $index => $item) {
                        if ($index > 0 && empty($item['section_size']) && empty($item['section_inbox']) && empty($item['section_dims']) && is_string($item[$source] ?? null) && preg_match($pattern, $item[$source])) {
                            $positions[$index][$field] = $data[$field];
                            continue 4;
                        }
                    }
                }
            }
        }

        return $positions;
    }

    // ─── Dựng ảnh ──────────────────────────────────────────────────────────────

    /**
     * Ảnh bảng size / trong hộp có gì / kích thước dựng từ ảnh sản phẩm thật đã tách nền: không tốn lượt AI vẽ, sản phẩm đúng như thật.
     *
     * @return array ['mimeType', 'data'], hoặc mảng rỗng để quay về cách dùng ảnh AI vẽ.
     */
    private function product_card_image(int $post_id, int $partner_id, string $ratio, array $variant): array
    {
        [$rw, $rh] = array_map('floatval', explode(':', $ratio) + [1 => 0]);
        $layout = $this->pick_product_card((array) ($variant['text'] ?? []), $post_id);
        if ($layout === '' || !$rw || !$rh || $rw / $rh < 1.2 || !$this->can_render_html_image($partner_id) || !class_exists('Imagick')) {
            return [];
        }
        $ids = $this->get_product_photo_ids($post_id, $this->get_image_product($post_id));
        $cutout = $ids ? $this->product_cutout((int) $ids[0], $partner_id) : [];
        if (!$cutout) {
            return [];
        }
        try {
            $pack = new Imagick();
            $pack->readImageBlob((string) base64_decode($cutout['data'], true));
        } catch (Throwable) {
            return [];
        }
        $colors = $this->card_product_colors($pack);
        // Nền còn nguyên, hoặc sản phẩm bị ăn mất gần hết: ảnh tách nền này không đặt nổi lên mẫu được.
        if ($colors['share'] > 0.97 || $colors['share'] < 0.12) {
            return [];
        }
        if ($layout === 'dimension-lines' && !$this->dimension_photo_ok($pack, (array) $variant['text']['dims'], $partner_id)) {
            return [];
        }
        $result = $this->render_product_card($pack, true, [0, 0, 1, 1], $layout, (array) $variant['text'], 2624, (int) round(2624 * $rh / $rw), 'image/png', $post_id, $partner_id);
        if (is_wp_error($result)) {
            error_log('Không dựng được mẫu ' . $layout . ' - Post ID: ' . $post_id . ': ' . $result->get_error_message());
            return [];
        }
        $this->image_template_remember($post_id, 'pg_image_layouts_used', $layout);

        return $result;
    }

    /** Mẫu dựng quanh sản phẩm hợp với nội dung và chưa dùng trong bài. */
    private function pick_product_card(array $text, int $post_id): string
    {
        $extras = $this->image_template_extras($text);
        $used = $this->image_template_used($post_id, 'pg_image_layouts_used');
        foreach (self::TPL_CARDS as $layout => $field) {
            if (!empty($extras[$field]) && !in_array($layout, $used, true)) {
                return $layout;
            }
        }

        return '';
    }

    /**
     * @param bool    $cut  Ảnh đã tách nền; false: ảnh chụp còn nền, đặt trong ô.
     * @param float[] $box  Khung sản phẩm trong ảnh [trái, trên, phải, dưới] theo tỷ lệ.
     * @return array|WP_Error ['mimeType', 'data']
     */
    private function render_product_card(Imagick $image, bool $cut, array $box, string $layout, array $text, int $width, int $height, string $mime, int $post_id, int $partner_id, string $catalog = ''): array|WP_Error
    {
        $design_h = (int) round(self::TPL_WIDTH * $height / $width);
        if ($design_h < 840) {
            return new WP_Error('pg_tpl_skip', 'Ảnh quá dẹt cho mẫu này.');
        }
        $catalog = $catalog ?: $this->image_template_catalog_for($post_id, $partner_id);
        $html = $this->product_card_html($image, $cut, $box, $layout, $text, $catalog, $design_h, $post_id);

        return $html === '' ? new WP_Error('pg_tpl_none', 'Nội dung không có dữ liệu cho mẫu ' . $layout . '.') : $this->render_image_html($html, $width, $height, $mime, $partner_id);
    }

    private function product_card_html(Imagick $image, bool $cut, array $box, string $layout, array $text, string $catalog, int $design_h, int $post_id): string
    {
        $extra = $this->image_template_extras($text)[self::TPL_CARDS[$layout]] ?? [];
        if (!$extra) {
            return '';
        }
        $fit = [];
        if ($layout === 'dimension-lines') {
            // Đường đo cần sản phẩm tách nền, cắt sát mép, và chụp thẳng.
            $image = $cut ? $this->dimension_trim($image) : null;
            $fit = $image ? $this->dimension_fit($extra['dims'], $image->getImageWidth() / max(1, $image->getImageHeight())) : [];
            if (!$fit) {
                return '';
            }
        }
        $theme = $this->image_template_catalogs()[$catalog]['theme'];
        $palette = $this->image_template_palette($image, $box, 'left', 1, $theme === 'auto' ? 'light' : $theme, $cut, $catalog, $post_id);
        $colors = $cut ? $this->card_product_colors($image) : ['share' => 1, 'lum' => 0.5, 'pixels' => []];
        $title = trim((string) ($text['title'] ?? ''));
        $data = [
            'catalog' => $catalog,
            'h' => $design_h,
            'cut' => $cut,
            'box' => $box,
            'ratio' => $image->getImageWidth() / max(1, $image->getImageHeight()),
            'image' => $cut ? $this->image_template_cutout($image) : $this->image_template_jpeg($image, 86),
            'colors' => $colors,
            'extra' => $extra,
            'title' => $title,
            'product' => $this->image_template_product($post_id),
            'outline' => in_array($layout, ['inbox-tray', 'dimension-lines'], true) && $cut ? $this->card_outline($image) : [],
            'fit' => $fit,
            'body' => $layout === 'size-chart' && $cut ? $this->card_body_span($image) : null,
        ];

        return $this->build_image_template_html($layout, $catalog, $data, $palette, self::TPL_WIDTH, $design_h);
    }

    /**
     * Màu của sản phẩm trên ảnh tách nền: phần ảnh có sản phẩm, độ sáng trung bình, và các điểm màu để so với màu nền.
     *
     * @return array{share: float, lum: float, pixels: array<int, int[]>}
     */
    private function card_product_colors(Imagick $image): array
    {
        try {
            $small = clone $image;
            $small->thumbnailImage(64, 0);
            $raw = $small->exportImagePixels(0, 0, $small->getImageWidth(), $small->getImageHeight(), 'RGBA', Imagick::PIXEL_CHAR);
        } catch (Throwable) {
            return ['share' => 0, 'lum' => 0.5, 'pixels' => []];
        }
        $pixels = [];
        $lum = 0;
        for ($i = 0, $n = count($raw); $i + 3 < $n; $i += 4) {
            if ($raw[$i + 3] > 128) {
                $pixels[] = [$raw[$i], $raw[$i + 1], $raw[$i + 2]];
                $lum += (0.3 * $raw[$i] + 0.59 * $raw[$i + 1] + 0.11 * $raw[$i + 2]) / 255;
            }
        }

        return ['share' => count($pixels) * 4 / max(1, count($raw)), 'lum' => $pixels ? $lum / count($pixels) : 0.5, 'pixels' => $pixels];
    }

    /** Điểm ngoài cùng bên trái và bên phải của sản phẩm trên từng hàng, theo tỷ lệ ảnh. @return array<int, float[]> */
    private function card_outline(Imagick $image): array
    {
        try {
            $small = clone $image;
            $small->thumbnailImage(100, 0);
            [$w, $h] = [$small->getImageWidth(), $small->getImageHeight()];
            $raw = $small->exportImagePixels(0, 0, $w, $h, 'A', Imagick::PIXEL_CHAR);
        } catch (Throwable) {
            return [];
        }
        $points = [];
        for ($y = 0; $y < $h; $y++) {
            $row = array_keys(array_filter(array_slice($raw, $y * $w, $w), static fn($alpha): bool => $alpha > 100));
            if ($row) {
                array_push($points, [$row[0] / $w, ($y + 0.5) / $h], [(end($row) + 1) / $w, ($y + 0.5) / $h]);
            }
        }

        return $points;
    }

    /** Hơn một phần ba sản phẩm gần trùng màu này: đặt lên nền màu này sẽ chìm mất. */
    private function card_color_clash(array $colors, string $hex, int $reach = 14400): bool
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $near = 0;
        foreach ($colors['pixels'] as [$x, $y, $z]) {
            $mean = ($r + $x) / 2;
            $near += (int) ((2 + $mean / 256) * ($r - $x) ** 2 + 4 * ($g - $y) ** 2 + (2 + (255 - $mean) / 256) * ($b - $z) ** 2 < $reach);
        }

        return $colors['pixels'] && $near / count($colors['pixels']) > 0.35;
    }

    /**
     * Bề ngang thân áo ở ngang ngực (45% chiều cao), theo tỷ lệ bề rộng ảnh. Tay áo dính liền thân thì không đo được: null.
     *
     * @return ?float[] [trái, phải]
     */
    private function card_body_span(Imagick $image): ?array
    {
        try {
            $w = $image->getImageWidth();
            $raw = $image->exportImagePixels(0, (int) ($image->getImageHeight() * 0.45), $w, 1, 'A', Imagick::PIXEL_CHAR);
        } catch (Throwable) {
            return null;
        }
        $mid = intdiv($w, 2);
        if (($raw[$mid] ?? 0) < 128) {
            return null;
        }
        for ($l = $mid; $l > 0 && $raw[$l - 1] >= 128; $l--);
        for ($r = $mid; $r < $w - 1 && $raw[$r + 1] >= 128; $r++);
        $span = ($r - $l) / $w;

        return $span > 0.35 && $span < 0.8 ? [$l / $w, $r / $w] : null;
    }

    // ─── Bảng size ─────────────────────────────────────────────────────────────

    private function tpl_size_chart(array $d): string
    {
        $c = $d['catalog'];
        $H = $d['h'];
        $size = $d['extra'];
        $n = count($size['sizes']);
        $m = count($size['rows']);
        $flip = in_array($c, ['bold', 'organic', 'tech', 'luxury'], true);
        // Nhiều cỡ thì bảng rộng ra, sản phẩm nhường chỗ.
        $tw = ($n > 5 ? 920 : 820) - ($c === 'luxury' ? 54 : 0);
        $tx = $flip ? 64 : 1600 - 40 - $tw;
        $name = max(array_map(static fn(array $row): int => mb_strlen($row['name']), $size['rows']));
        // Ít cỡ, ít số đo thì chữ và dòng to lên cho đầy chỗ.
        $fs = $n <= 2 ? 40 : ($n === 3 ? 36 : ($n === 4 ? 32 : 28));
        $lx = (int) min($n > 5 ? 230 : 340, max($c === 'luxury' ? 176 : 190, $name * $fs * 0.56 + 14));
        $cw = ($tw - $lx - 4) / $n;
        $th = in_array($c, ['bold', 'playful'], true) ? 104 : 92;

        // Vùng của sản phẩm, và cỡ sản phẩm vừa vùng đó.
        [$ax, $aw] = $flip ? [$tx + $tw + 6, 1600 - $tx - $tw - 40] : [34, $tx - 34];
        $r = $d['ratio'];
        $pw = min($aw, ($H - 150) * $r);
        $ph = $pw / $r;
        $px = $ax + ($aw - $pw) / 2;
        $py = ($H - $ph) / 2;
        $ty = (int) round($H * 0.413 - ($m > 4 ? 26 : 0));
        $head = (int) round(($c === 'playful' ? 96 : 84) + ($H - 900) * 0.2);
        $note = $size['note'] !== '';
        $rh = (int) min([1 => 150, 2 => 116, 3 => 96][$m] ?? 74 * $H / 900, ($H - 62 - ($note ? 58 : 0) - $ty - $th - 16) / $m);
        // Bảng ngắn: hạ cả khối xuống cho cân giữa ảnh.
        $drop = (int) max(0, ($H - 70 - ($note ? 58 : 0) - $ty - $th - 16 - $m * $rh) * 0.42);
        [$ty, $head] = [$ty + $drop, $head + (int) ($drop * 0.8)];

        // Áo có số đo ngực: thước vắt đúng ngang ngực áo. Sản phẩm khác: thước chỉ là hàng tiêu đề của bảng.
        $chest = '';
        foreach ($size['rows'] as $row) {
            $chest = $chest === '' && preg_match('/ngực/iu', $row['name']) ? trim((string) preg_replace('/\s*\(.*$/u', '', $row['name'])) : $chest;
        }
        $shirt = $this->card_tape_on_shirt($d) && $ph > $H * 0.55;
        if ($shirt) {
            $py = min(max(40, $ty + $th / 2 - 0.45 * $ph), max(40, $H - $ph - 72));
            $ty = (int) round(max($H * 0.36, $py + 0.45 * $ph - $th / 2));
            [$bl, $br] = [$px + $d['body'][0] * $pw, $px + $d['body'][1] * $pw];
        }
        $right = $tx + $tw;
        [$tl, $tr] = $flip ? [-10, $shirt ? $br : $right + 14] : [$shirt ? $bl : $tx - 30, 1612];

        $top = $ty + $th + 16;
        $rh = (int) min($rh, ($H - 62 - ($note ? 58 : 0) - $top) / $m);
        $end = $top + $m * $rh;

        $ticks = '';
        for ($k = 0; $k * 12 + 30 < $tr - $tl - 28; $k++) {
            $x = $k * 12 + 30;
            $long = $k % 5 === 0 ? 26 : 14;
            $ticks .= "M{$x} {$th}v-{$long}M{$x} 0v{$long}";
        }
        $px_ = static fn(float $v): string => round($v, 1) . 'px';
        $line = in_array($c, ['editorial', 'tech'], true) ? 2 : ($c === 'playful' ? 6 : 0);
        $tape = '<svg style="height:' . $th . 'px;top:-' . $line . 'px"><path d="' . $ticks . '"/></svg>';
        if ($shirt) {
            $tape .= '<em style="left:' . $px_($bl - $tl + ($flip ? 0 : 20) - $line) . ';width:' . $px_($br - $bl - 20) . '"><span data-w="' . (int) ($br - $bl - 40) . '">Đo ' . $this->tpl_e(mb_strtolower(mb_substr($chest, 0, 1)) . mb_substr($chest, 1)) . ' ở đây</span></em>';
        }
        foreach ($size['sizes'] as $k => $label) {
            $tape .= '<i style="left:' . $px_($tx + $lx + $k * $cw - $tl - $line) . ';width:' . $px_($cw) . '">' . $this->tpl_e($label) . '</i>';
        }
        $rows = '';
        foreach ($size['rows'] as $i => $row) {
            $rows .= '<div class="row' . ($i === $m - 1 ? ' last' : '') . '" style="top:' . ($top + $i * $rh) . 'px"><b>' . $this->tpl_e($row['name']) . '</b>';
            foreach ($row['cells'] as $k => $cell) {
                $rows .= '<span style="left:' . $px_($lx + $k * $cw) . '">' . $this->tpl_e($cell) . '</span>';
            }
            $rows .= '</div>';
        }

        $title = $size['title'] ?: (preg_match('/size|cỡ|số đo/iu', $d['title']) && mb_strlen($d['title']) <= 34 ? $d['title'] : 'Bảng size');
        $deco = match ($c) {
            'editorial' => '<div class="vien"></div>',
            'bold' => $d['cut'] ? '<div class="vat" style="clip-path:polygon(' . ($right + 206) . 'px 0,100% 0,100% 100%,' . ($right + 31) . 'px 100%)"></div>' : '',
            'glass' => '<div class="the" style="left:' . ($tx - 36) . 'px;top:56px;width:' . ($tw + 48) . 'px;height:' . ($H - 100) . 'px"></div>',
            'playful' => '<div class="the" style="left:' . ($tx - 30) . 'px;top:' . ($ty + 30) . 'px;width:' . ($tw + 48) . 'px;height:' . ($end + ($note ? 72 : 22) - $ty - 30) . 'px"></div>',
            'organic' => $d['cut'] ? '<div class="vom" style="left:' . ($right + 20) . 'px;top:52px;right:76px;bottom:0"></div>' : '',
            'luxury' => $d['cut'] ? '<div class="khung" style="left:' . ($right + 32) . 'px;top:58px;right:30px;bottom:58px"></div>' : '',
            default => '',
        };
        if ($d['cut']) {
            $photo = '<img class="anh" alt="" src="' . $d['image'] . '" style="left:' . $px_($px) . ';top:' . $px_($py) . ';width:' . $px_($pw) . '">';
        } else {
            // Ảnh còn nền: đặt trong ô của catalog, bên cạnh bảng.
            $gap = ['minimal' => 0, 'bold' => 0, 'tech' => 0, 'luxury' => 58][$c] ?? 44;
            [$wx, $ww] = $flip ? [$right + 36, 1600 - $right - 36 - $gap] : [$gap, $tx - ($c === 'minimal' ? 56 : 66) - $gap];
            $clip = $c === 'bold' ? 'polygon(130px 0,100% 0,100% 100%,0 100%)' : '';
            $photo = $this->card_window($d, $wx, $gap, $ww, $H - 2 * $gap, 'o-anh', $clip);
        }

        return $deco . $photo
            . '<h1 style="left:' . $tx . 'px;top:' . $head . 'px" data-w="' . ($tw - 10) . '">' . $this->tpl_e($title) . '</h1>'
            . ($size['unit'] !== '' ? '<p class="s" style="left:' . ($tx + 2) . 'px;top:' . ($head + 142 - ($c === 'playful' ? 12 : 0)) . 'px">' . $this->tpl_e($size['unit']) . '</p>' : '')
            . '<div class="t ' . ($flip ? 'flip' : '') . '" data-same="i" style="left:' . $px_($tl) . ';width:' . $px_($tr - $tl) . ';top:' . $ty . 'px;height:' . $th . 'px;--th:' . $th . 'px">' . $tape . '</div>'
            . '<div class="bang" data-same="span,b" style="left:' . $tx . 'px;width:' . $tw . 'px;--rh:' . $rh . 'px;--lx:' . $lx . 'px;--cw:' . $px_($cw) . ';font-size:' . $fs . 'px">' . $rows . '</div>'
            . ($note ? '<p class="n" style="left:' . $tx . 'px;top:' . ($end + 12) . 'px" data-w="' . $tw . '">' . $this->tpl_e($size['note']) . '</p>' : '');
    }

    /** Áo có số đo ngực và đo được thân áo trên ảnh: thước vắt ngang ngực. Sản phẩm khác thì thước chỉ là hàng tiêu đề. */
    private function card_tape_on_shirt(array $d): bool
    {
        return $d['cut'] && $d['body']
            && preg_grep('/ngực/iu', array_column($d['extra']['rows'], 'name'))
            && preg_match('/(?<!\p{L})áo(?!\p{L})/iu', $d['product'] . ' ' . $d['title'] . ' ' . $d['extra']['title']);
    }

    /** Ảnh còn nền đặt trong một ô: lấp kín ô quanh sản phẩm; sản phẩm rộng hơn ô thì thu ảnh lại cho thấy đủ. */
    private function card_window(array $d, float $x, float $y, float $w, float $h, string $class, string $clip = ''): string
    {
        [$l, $t, $r, $b] = $d['box'];
        $iw = max($w, $h * $d['ratio']);
        $fit = max(min($iw, $w * 0.96 / max(0.05, $r - $l)), $w);
        // Chỉ hụt chút ít thì cứ lấp kín ô: mất vài phần trăm mép sản phẩm đỡ hơn hở viền.
        $iw = $fit < $iw * 0.86 ? $fit : $iw;
        $ih = $iw / $d['ratio'];
        if ($ih < $h) {
            [$y, $h] = [$y + ($h - $ih) / 2, $ih];
        }
        $dx = min(0, max($w - $iw, $w / 2 - ($l + $r) / 2 * $iw));
        $dy = min(0, max($h - $ih, $h / 2 - ($t + $b) / 2 * $ih));

        return '<div class="' . $class . '" style="left:' . round($x) . 'px;top:' . round($y) . 'px;width:' . round($w) . 'px;height:' . round($h) . 'px;' . ($clip !== '' ? 'clip-path:' . $clip . ';' : '')
            . 'background-image:url(' . $d['image'] . ');background-size:' . round($iw) . 'px ' . round($ih) . 'px;background-position:' . round($dx) . 'px ' . round($dy) . 'px"></div>';
    }

    // ─── Trong hộp có gì ───────────────────────────────────────────────────────

    /** Màu hộp theo catalog: nền, chữ tiêu đề, thành hộp, lót ngăn, chữ trong ngăn, hình vẽ, màu phụ; nền và chữ dự phòng khi sản phẩm trùng màu nền. */
    private function card_box_colors(string $catalog): array
    {
        return [
            'minimal' => ['#ffcb3d', '#141a2a', '#eef1f6', '#ffffff', '#141a2a', '#1a273c', '#2b55c4', '#8fc1ff', '#141a2a'],
            'editorial' => ['#131a2e', '#ffffff', '#e8ebf2', '#ffffff', '#131a2e', '#131a2e', '#2b55c4', '#8c2f39', '#ffffff'],
            'bold' => ['#ff5b1f', '#1b0b03', '#5a3a2b', '#ffffff', '#1b0b03', '#1b0b03', '#ff5b1f', '#ffd21f', '#1b0b03'],
            'glass' => ['#8fb0f5', '#0f1c44', '#ffffff', '#ffffff', '#14214a', '#1a2a5c', '#2b55c4', '#f3b6d6', '#3a0f2c'],
            'organic' => ['#47603a', '#fbf3df', '#d3a269', '#f8f0e0', '#2a1808', '#2a1808', '#1d43b8', '#7a3b22', '#fbf3df'],
            'tech' => ['#07090f', '#f2f6ff', '#2b3547', '#0d121d', '#eaf1ff', '#dfe9ff', '#6ea2ff', '#1d3a78', '#f2f6ff'],
            'playful' => ['#ff9cc3', '#17171f', '#ffffff', '#ffffff', '#17171f', '#17171f', '#2f55d4', '#7fdcc0', '#17171f'],
            'luxury' => ['#0d1326', '#f1dca8', '#c79a4f', '#f1e7d1', '#1d1a14', '#1d1a14', '#a87c36', '#4a1524', '#f1dca8'],
        ][$catalog];
    }

    private function tpl_inbox_tray(array $d): string
    {
        $c = $d['catalog'];
        $H = $d['h'];
        $items = $d['extra']['items'];
        $k = count($items);
        $wall = $this->card_box_colors($c)[2];
        $flip = in_array($c, ['bold', 'glass', 'tech', 'playful'], true);
        $X = static fn(float $x, float $w): string => round($flip ? 1600 - $x - $w : $x) . 'px';
        [$bx, $by, $bw, $bh, $D, $g] = [440, 84, 1112, $H - 168, 30, 14];
        [$ix, $iy, $iw, $ih] = [$bx + $D, $by + $D, $bw - 2 * $D, $bh - 2 * $D];
        $mix = static fn(int $p): string => "color-mix(in srgb,{$wall} {$p}%,#000)";
        $poly = static function (string $class, array $points, string $color) use ($flip): string {
            $path = implode(',', array_map(static fn(array $p): string => ($flip ? 1600 - $p[0] : $p[0]) . 'px ' . $p[1] . 'px', $points));
            return "<div class=\"{$class}\" style=\"clip-path:polygon({$path});background-color:{$color}\"></div>";
        };
        [$x2, $y2, $u2, $v2] = [$bx + $bw, $by + $bh, $ix + $iw, $iy + $ih];
        $html = '<div class="bong" style="left:' . $X($bx, $bw) . ';top:' . $by . 'px;width:' . $bw . 'px;height:' . $bh . 'px"></div>'
            . $poly('nap', [[$bx, $by], [$x2, $by], [$x2 - 46, -10], [$bx + 46, -10]], $mix(93))
            . $poly('nap', [[$bx, $y2], [$x2, $y2], [$x2 - 46, $H + 10], [$bx + 46, $H + 10]], $mix(88))
            . $poly('nap', [[$x2, $by], [$x2, $y2], [1612, $y2 - 40], [1612, $by + 40]], $mix(82))
            . $poly('th', [[$bx, $by], [$x2, $by], [$u2, $iy], [$ix, $iy]], $mix(52))
            . $poly('th', [[$bx, $by], [$ix, $iy], [$ix, $v2], [$bx, $y2]], $mix(66))
            . $poly('th', [[$x2, $by], [$x2, $y2], [$u2, $v2], [$u2, $iy]], $mix(78))
            . $poly('th', [[$bx, $y2], [$ix, $v2], [$u2, $v2], [$x2, $y2]], $mix(90))
            . '<div class="day" style="left:' . $X($ix, $iw) . ';top:' . $iy . 'px;width:' . $iw . 'px;height:' . $ih . 'px;background:' . $mix(74) . '"></div>';

        // Sản phẩm nằm ngang (bếp, máy hút bụi đặt nằm): ngăn lớn chiếm cả hàng trên, phụ kiện xếp hàng dưới.
        $shape = $d['cut'] ? $d['ratio'] : $d['ratio'] * ($d['box'][2] - $d['box'][0]) / max(0.05, $d['box'][3] - $d['box'][1]);
        $wide = $shape > 1.35;
        [$gx, $gy, $gw, $gh] = $wide ? [$ix + $g, $iy + $g, $iw - 2 * $g, (int) (($ih - 3 * $g) * 0.54)] : [$ix + $g, $iy + $g, 486, $ih - 2 * $g];
        // Số ô của từng hàng.
        $plan = $wide ? ($k <= 4 ? [$k] : [3, $k - 3]) : [1 => [1], 2 => [1, 1], 3 => [1, 1, 1], 4 => [2, 2], 5 => [2, 2, 1], 6 => [2, 2, 2]][$k];
        [$cx, $cy, $cw, $ch] = $wide ? [$gx, $gy + $gh + $g, $gw, $ih - $gh - 3 * $g] : [$gx + $gw + $g, $gy, $iw - $gw - 3 * $g, $gh];
        $html .= '<div class="o lon" style="left:' . $X($gx, $gw) . ';top:' . $gy . 'px;width:' . $gw . 'px;height:' . $gh . 'px"></div>';
        $html .= $d['cut'] ? '' : $this->card_window($d, (float) $X($gx, $gw), $gy, $gw, $gh, 'o anh-nen') . '<div class="o lom" style="left:' . $X($gx, $gw) . ';top:' . $gy . 'px;width:' . $gw . 'px;height:' . $gh . 'px"></div>';

        // Càng ít phụ kiện, ngăn càng rộng, chữ càng to.
        $fs = $k === 1 ? 46 : (max($plan) === 1 || $wide && $k === 2 ? 38 : 30);
        $i = 0;
        $oh = ($ch - $g * (count($plan) - 1)) / count($plan);
        foreach ($plan as $row => $cols) {
            $ow = ($cw - $g * ($cols - 1)) / $cols;
            for ($col = 0; $col < $cols; $col++, $i++) {
                $at = $flip ? $cols - 1 - $col : $col;
                $item = $items[$i];
                $icon = $item['icon'] !== '' ? $this->card_item_svg($item['icon'], (bool) preg_match('/tai nghe/iu', $d['product'] . ' ' . $d['extra']['main'])) : '';
                // Ô dẹt: hình bên trái, chữ bên phải.
                $flat = $icon !== '' && $ow > $oh * 1.7;
                $html .= '<div class="o o' . ($i % 4) . ($flat ? ' det' : '') . ($icon === '' ? ' chu' : '') . '" style="left:' . $X($cx + $at * ($ow + $g), $ow) . ';top:' . round($cy + $row * ($oh + $g)) . 'px;width:' . round($ow) . 'px;height:' . round($oh) . 'px">'
                    . ($icon !== '' ? '<svg viewBox="12 -4 264 142">' . $icon . '</svg>' : '')
                    . '<div class="ten" style="font-size:' . $fs . 'px"><b data-lines="2">' . $this->tpl_e($item['name']) . '</b>' . ($item['count'] !== '' ? '<span>' . $this->tpl_e($item['count']) . '</span>' : '') . '</div></div>';
            }
        }

        if ($d['cut']) {
            // Sản phẩm nghiêng nhẹ, tràn ra ngoài miệng hộp nhưng không che tiêu đề và phụ kiện.
            $turn = $wide ? 5 : 14;
            $rad = deg2rad($turn);
            [$max_w, $max_h] = $wide ? [$gw * 0.94, $gh * 1.22] : [690, $H * 0.86];
            $w = min($max_w / (cos($rad) + sin($rad) / $d['ratio']), $max_h / (sin($rad) + cos($rad) / $d['ratio']));
            $h = $w / $d['ratio'];
            $mid_x = $wide ? $gx + $gw / 2 : $gx + 180;
            $mid_y = $wide ? $gy + $gh / 2 - 22 : $H * 0.478;
            if (!$wide) {
                // Mép sản phẩm sau khi nghiêng không chạm tiêu đề (dòng đầu dài nhất) và không lấn sang ngăn phụ kiện.
                $left = $over = 0;
                foreach ($d['outline'] as [$fx, $fy]) {
                    $dx = (($flip ? 1 - $fx : $fx) - 0.5) * $w;
                    $dy = ($fy - 0.5) * $h;
                    $at_x = $mid_x + $dx * cos($rad) + $dy * sin($rad);
                    $at_y = $mid_y - $dx * sin($rad) + $dy * cos($rad);
                    $left = max($left, ($at_y < 250 ? 420 : 380) - $at_x);
                    $over = max($over, $at_x - 1004);
                }
                $mid_x += $left > 0 ? $left : 0;
                // Dời sang phải mà lấn ngăn phụ kiện thì thu nhỏ lại.
                $shrink = max(0.8, 1 - max(0, $over + $left) / $w);
                [$w, $h] = [$w * $shrink, $h * $shrink];
            }
            $html .= '<div class="sp" style="left:' . $X($mid_x - $w / 2, $w) . ';top:' . round($mid_y - $h / 2) . 'px;width:' . round($w) . 'px;transform:rotate(' . ($flip ? $turn : -$turn) . 'deg)"><img alt="" src="' . $d['image'] . '"></div>';
        }

        $main = $d['extra']['main'];
        $main = $main !== '' && mb_strlen($main) <= 40 ? $main : '';
        $sub = $main !== '' ? $this->tpl_e($main) . '<br>và ' . $k . '&nbsp;phụ&nbsp;kiện đi&nbsp;kèm' : 'Gồm ' . $k . '&nbsp;phụ&nbsp;kiện đi&nbsp;kèm';

        return $html . '<div class="cot' . ($flip ? ' flip' : '') . '"><h1 data-w="352">' . ($d['extra']['box'] ? 'Trong<br>hộp<br>có gì' : 'Trọn bộ<br>có gì') . '</h1><p class="s">' . $sub . '</p></div>';
    }

    /** Hình phụ kiện vẽ sẵn, khung 264 × 142. Màu theo biến --m (thân), --x (điểm nhấn), --h (nét sáng). */
    private function card_item_svg(string $icon, bool $headphone = false): string
    {
        $steel = '#a9adb3';
        $coil = '<g fill="none" stroke-linecap="round"><g stroke="var(--m)" stroke-width="9"><ellipse cx="144" cy="66" rx="62" ry="46"/><ellipse cx="150" cy="68" rx="50" ry="36"/><path d="M84 78C66 100 52 100 40 84M204 78C222 100 236 98 246 82"/></g><path d="M144 12v28" stroke="var(--x)" stroke-width="16"/></g>';
        $usb = static fn(int $x, int $r): string => "<g transform=\"translate({$x} 80) rotate({$r})\"><rect x=\"-11\" y=\"-36\" width=\"22\" height=\"36\" rx=\"5\" fill=\"var(--m)\"/><rect x=\"-8\" y=\"-52\" width=\"16\" height=\"18\" rx=\"5\" fill=\"{$steel}\"/></g>";
        $jack = static fn(int $x, int $r): string => "<g transform=\"translate({$x} 80) rotate({$r})\"><rect x=\"-9\" y=\"-34\" width=\"18\" height=\"34\" rx=\"5\" fill=\"var(--m)\"/><path d=\"M-4-34v-22l4-7 4 7v22z\" fill=\"#c9a24a\"/><path d=\"M-4-42h8M-4-50h8\" stroke=\"var(--m)\" stroke-width=\"2\"/></g>";
        $battery = static fn(int $x): string => "<g transform=\"translate({$x} 0)\"><rect x=\"13\" y=\"4\" width=\"18\" height=\"10\" rx=\"3\" fill=\"{$steel}\"/><rect y=\"12\" width=\"44\" height=\"112\" rx=\"8\" fill=\"var(--m)\"/><rect y=\"40\" width=\"44\" height=\"62\" fill=\"var(--x)\"/><path d=\"M22 58v26M9 71h26\" stroke=\"#fff\" stroke-width=\"6\" stroke-linecap=\"round\"/></g>";
        $screw = static fn(int $x, int $y, int $r): string => "<g transform=\"translate({$x} {$y}) rotate({$r})\"><path d=\"M-7 0h14v62l-7 14-7-14z\" fill=\"{$steel}\"/><path d=\"M-10 14l20 6M-10 27l20 6M-10 40l20 6M-10 53l20 6\" stroke=\"var(--m)\" stroke-width=\"4\"/><path d=\"M-22 0a22 16 0 0 1 44 0z\" fill=\"var(--m)\"/></g>";

        return match ($icon) {
            'case' => '<rect x="60" y="6" width="168" height="122" rx="52" fill="var(--m)"/><rect x="69" y="15" width="150" height="104" rx="44" fill="none" stroke="var(--h)" stroke-width="2.5" stroke-dasharray="5 4" opacity=".7"/><path d="M228 58h20a9 9 0 0 1 0 18h-20" fill="none" stroke="var(--x)" stroke-width="8"/><rect x="112" y="60" width="64" height="14" rx="7" fill="var(--h)" opacity=".28"/>',
            'usb' => $coil . $usb(38, -18) . $usb(248, 18),
            'jack' => $coil . $jack(38, -18) . $jack(248, 18),
            'plug' => $coil . $usb(248, 18) . '<g transform="translate(38 82) rotate(-18)"><path d="M-9-44v-20M9-44v-20" stroke="' . $steel . '" stroke-width="7" stroke-linecap="round"/><path d="M-20-46h40v22a20 20 0 0 1-12 18v8h-16v-8a20 20 0 0 1-12-18z" fill="var(--m)"/></g>',
            'charger' => '<path d="M124 30V2M164 30V2" stroke="' . $steel . '" stroke-width="10" stroke-linecap="round"/><rect x="92" y="24" width="104" height="104" rx="22" fill="var(--m)"/><rect x="92" y="96" width="104" height="8" fill="var(--x)"/><rect x="124" y="54" width="40" height="15" rx="7.5" fill="var(--h)"/><rect x="131" y="59" width="26" height="5" rx="2.5" fill="var(--m)"/>',
            'battery' => '<g transform="rotate(8 144 66)">' . $battery(94) . $battery(150) . '</g>',
            'remote' => '<g transform="rotate(20 144 66)"><rect x="112" y="-2" width="64" height="136" rx="20" fill="var(--m)"/><circle cx="144" cy="30" r="16" fill="none" stroke="var(--h)" stroke-width="5"/><circle cx="144" cy="30" r="5" fill="var(--h)"/><g fill="var(--h)"><circle cx="130" cy="66" r="6"/><circle cx="158" cy="66" r="6"/><circle cx="130" cy="86" r="6"/><circle cx="158" cy="86" r="6"/></g><rect x="126" y="104" width="36" height="12" rx="6" fill="var(--x)"/></g>',
            'screw' => $screw(84, 30, -16) . $screw(144, 22, 0) . $screw(204, 30, 16),
            'tool' => '<g transform="rotate(-24 144 66)"><rect x="138" y="57" width="112" height="18" fill="' . $steel . '"/><path d="M250 57l14 5v8l-14 5z" fill="' . $steel . '"/><rect x="30" y="40" width="114" height="52" rx="22" fill="var(--m)"/><path d="M50 54h66M50 66h66M50 78h66" stroke="var(--h)" stroke-width="4" stroke-linecap="round" opacity=".45"/><rect x="128" y="40" width="18" height="52" rx="6" fill="var(--x)"/></g>',
            'pouch' => '<path d="M92 34c-26 26-34 58-28 80a18 18 0 0 0 18 14h124a18 18 0 0 0 18-14c6-22-2-54-28-80z" fill="var(--m)"/><path d="M92 34L78 4c22 8 110 8 132 0l-14 30z" fill="var(--m)"/><path d="M88 34c30 9 82 9 112 0" fill="none" stroke="var(--x)" stroke-width="8" stroke-linecap="round"/><path d="M198 35c18 6 26 20 20 40M198 35c30-2 42 8 44 28" fill="none" stroke="var(--x)" stroke-width="6" stroke-linecap="round"/>',
            'mouse' => '<g transform="rotate(14 144 66)"><rect x="102" y="-2" width="84" height="136" rx="42" fill="var(--m)"/><path d="M102 52h84M144-2v54" stroke="var(--h)" stroke-width="3" opacity=".5"/><rect x="137" y="16" width="14" height="28" rx="7" fill="var(--x)"/></g>',
            'cloth' => '<g transform="rotate(-5 144 66)"><rect x="64" y="14" width="160" height="112" rx="10" fill="var(--x)"/><path d="M64 24a10 10 0 0 1 10-10h140a10 10 0 0 1 10 10v44H64z" fill="var(--m)"/><path d="M76 58h136" stroke="var(--h)" stroke-width="3" stroke-dasharray="7 6" opacity=".7"/><path d="M76 114h136" stroke="#fff" stroke-width="3" stroke-dasharray="7 6" opacity=".7"/></g>',
            'brush' => '<path d="M132 4h24v58h-24z" fill="' . $steel . '"/><path d="M84 88l28-30h64l28 30z" fill="var(--m)"/><rect x="60" y="82" width="168" height="24" rx="8" fill="var(--m)"/><path d="M70 108v18M86 108v22M102 108v18M118 108v22M134 108v18M150 108v22M166 108v18M182 108v22M198 108v18M214 108v22" stroke="var(--x)" stroke-width="9"/>',
            'filter' => '<ellipse cx="144" cy="100" rx="78" ry="28" fill="var(--m)"/><path d="M66 32h156v68H66z" fill="var(--h)"/><path d="M66 32v68M80 38v72M96 44v72M112 48v72M128 50v74M144 50v76M160 50v74M176 48v72M192 44v72M208 38v72M222 32v68" stroke="var(--m)" stroke-width="5"/><ellipse cx="144" cy="32" rx="78" ry="28" fill="var(--m)"/><ellipse cx="144" cy="32" rx="38" ry="13" fill="var(--x)"/>',
            'strap' => '<path d="M144 118C70 100 66 6 144 6s74 94 0 112z" fill="none" stroke="var(--m)" stroke-width="13"/><rect x="130" y="92" width="28" height="22" rx="5" fill="var(--x)"/><path d="M144 112v14" stroke="' . $steel . '" stroke-width="9" stroke-linecap="round"/>',
            'glass' => '<g transform="rotate(12 144 66)"><rect x="112" y="-2" width="78" height="136" rx="14" fill="var(--x)" opacity=".35"/><rect x="98" y="-2" width="78" height="136" rx="14" fill="var(--h)" stroke="var(--m)" stroke-width="6"/><path d="M112 62l40-44M112 84l26-28" stroke="var(--x)" stroke-width="6" stroke-linecap="round"/></g>',
            'cup' => '<path d="M84 8h108l-12 108a14 14 0 0 1-14 12h-56a14 14 0 0 1-14-12z" fill="var(--m)"/><path d="M190 30h22a18 18 0 0 1 18 20l-2 14a22 22 0 0 1-22 20h-20" fill="none" stroke="var(--m)" stroke-width="11"/><path d="M100 40h30M103 62h20M105 84h30" stroke="var(--h)" stroke-width="5" stroke-linecap="round"/><rect x="80" y="2" width="116" height="13" rx="6.5" fill="var(--x)"/>',
            'paper' => '<g transform="rotate(5 144 66)"><rect x="66" y="16" width="156" height="100" rx="10" fill="var(--m)"/><path d="M66 40h156v-14a10 10 0 0 0-10-10H76a10 10 0 0 0-10 10z" fill="var(--x)"/><path d="M84 62h62M84 80h44M84 98h54" stroke="var(--h)" stroke-width="6" stroke-linecap="round" opacity=".85"/><path d="M168 82l12 12 22-26" fill="none" stroke="var(--h)" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/></g>',
            'book' => '<g transform="rotate(-5 144 66)"><rect x="96" y="6" width="100" height="124" rx="4" fill="var(--m)" opacity=".22" transform="translate(5 5)"/><rect x="94" y="4" width="100" height="124" rx="4" fill="var(--x)"/><path d="M106 4v124" stroke="#fff" stroke-width="2" opacity=".5"/>'
                . ($headphone
                    ? '<path d="M122 70v-14a24 24 0 0 1 48 0v14" fill="none" stroke="#fff" stroke-width="6"/><rect x="117" y="62" width="13" height="24" rx="6" fill="#fff"/><rect x="162" y="62" width="13" height="24" rx="6" fill="#fff"/>'
                    : '<circle cx="150" cy="40" r="7" fill="#fff"/><path d="M150 58v34" stroke="#fff" stroke-width="12" stroke-linecap="round"/>')
                . '</g>',
            default => '',
        };
    }

    // ─── CSS ───────────────────────────────────────────────────────────────────

    private function product_card_css(string $layout, array $d): string
    {
        $c = $d['catalog'];
        $colors = $d['colors'];
        // Sản phẩm tối trên nền tối thì nâng sáng nhẹ; sản phẩm sáng giữ nguyên.
        $lift = $colors['lum'] < 0.18 ? '1.5' : ($colors['lum'] < 0.35 ? '1.25' : '1');
        [$title_size, $weight] = ['minimal' => [86, 700], 'editorial' => [94, 700], 'bold' => [112, 700], 'glass' => [82, 700], 'organic' => [92, 700], 'tech' => [88, 700], 'playful' => [100, 800], 'luxury' => [112, 700]][$c];
        $base = "*{box-sizing:border-box}.stage{position:relative;width:100%;height:100%;overflow:hidden;background:var(--surface);color:var(--ink);font-family:var(--f-body);font-weight:600;font-variant-numeric:lining-nums tabular-nums;-webkit-font-smoothing:antialiased;--lift:{$lift}}"
            . "h1{margin:0;font:{$weight} {$title_size}px/1.2 var(--f-title);letter-spacing:-.02em;white-space:nowrap;width:max-content;font-variant-numeric:lining-nums}.s,.n{margin:0;font-size:28px;line-height:1.45}"
            . '.o-anh{position:absolute;background-repeat:no-repeat}';

        if ($layout === 'dimension-lines') {
            return $base . $this->card_dimension_css($d);
        }

        return $base . ($layout === 'size-chart' ? $this->card_size_css($c, $colors, $this->card_tape_on_shirt($d)) : $this->card_box_css($c, $colors));
    }

    private function card_size_css(string $c, array $colors, bool $on_shirt): string
    {
        $base = <<<'CSS'
h1,.s,.n,.anh,.vat,.vien,.the,.vom,.khung,.bang{position:absolute}.n{font-size:26px;white-space:nowrap}.vat{inset:0}
.anh{display:block;filter:drop-shadow(0 16px 14px rgba(8,18,44,.28))}
.t{position:absolute;box-shadow:0 10px 16px -4px rgba(8,18,44,.4)}.t:before{content:'';position:absolute;left:0;top:0;bottom:0;width:20px;background:linear-gradient(90deg,#8d949c,#eef1f4 45%,#9aa1a9)}.t.flip:before{left:auto;right:0}
.t svg{position:absolute;left:0;width:100%;stroke:var(--tk);stroke-width:2;opacity:.62}.t em,.t i{position:absolute;top:calc(var(--th)*-.0);height:100%;display:flex;align-items:center;justify-content:center;color:var(--tn);white-space:nowrap;font-style:normal}
.t em{font:600 27px/1 var(--f-body)}.t em span{display:block;width:max-content;max-width:none}.t i{font:800 50px/1 var(--f-title)}
.bang{top:0;height:0;font-size:28px}.row{position:absolute;left:0;width:100%;height:var(--rh);border-bottom:2px solid var(--line)}.row.last{border-bottom:0!important}
.row b,.row span{font-weight:600;line-height:calc(var(--rh) - 2px);white-space:nowrap}.row b{display:block;width:calc(var(--lx) - 6px);font-size:1em}.row span{position:absolute;top:0;width:var(--cw);text-align:center;font-size:.93em}
CSS;
        $skin = [
            'minimal' => '.t{background:linear-gradient(#ffd84d,#fbc92f);--tk:#12213f;--tn:#12213f}',
            'editorial' => '.t{background:#fff;border:solid #111722;border-width:2px 0;box-shadow:none;--tk:#111722;--tn:#111722}.t:before{background:#111722}.t i{font-style:italic}.row{border-color:#111722;border-bottom-width:1px}.vien{inset:18px;border:1px solid #111722;opacity:.35}',
            'bold' => '.vat{background:var(--seed-light)}.t{background:#ff5b1f;box-shadow:none;--tk:#1b0b03;--tn:#1b0b03}.t:before{background:#1b0b03}.t i{font-size:66px}.row{border-color:var(--ink)}',
            'glass' => '.stage{background:radial-gradient(700px 520px at 12% 88%,#7fa4ea,transparent 72%),radial-gradient(760px 560px at 90% 4%,#b9a7f0,transparent 72%),radial-gradient(600px 420px at 66% 96%,#9fe0ea,transparent 70%),var(--seed-tint)}.t{background:linear-gradient(rgba(255,255,255,.9),rgba(255,255,255,.72));backdrop-filter:blur(14px);border:1.5px solid #fff;--tk:#1a273c;--tn:#1a273c}.t:before{background:linear-gradient(90deg,#fff,#c9d8f5)}.the{border-radius:36px;background:rgba(255,255,255,.5);backdrop-filter:blur(26px);border:1.5px solid rgba(255,255,255,.85)}.o-anh{border-radius:36px;border:1.5px solid #fff}',
            'organic' => '.row b,.row span,.s,.n,.t em{font-weight:750}.stage{background:#dfe3d2;--ink:#2c3320;color:#2c3320}.vom{background:#c3cdae;border-radius:999px 999px 0 0}.t{background:repeating-linear-gradient(90deg,rgba(120,90,40,.07) 0 2px,transparent 2px 5px),repeating-linear-gradient(rgba(120,90,40,.07) 0 2px,transparent 2px 5px),#f3e8cf;--tk:#5b4423;--tn:#3b2a10}.t:before{background:#a87b3f}.row{border-bottom-style:dashed}.o-anh{border-radius:300px 300px 0 0}',
            'tech' => '.stage{background:radial-gradient(620px 560px at 76% 48%,#4d6faf,transparent 74%),linear-gradient(rgba(140,175,235,.09) 1px,transparent 1px) 0 0/100% 50px,linear-gradient(90deg,rgba(140,175,235,.09) 1px,transparent 1px) 0 0/50px 100%,var(--surface)}.anh{filter:brightness(var(--lift))}.t{background:rgba(8,14,26,.92);border:solid #a8cbff;border-width:2px 0;box-shadow:0 0 34px rgba(110,165,255,.45);--tk:#a8cbff;--tn:#e8f1ff}.t:before{background:#a8cbff}',
            'playful' => '.stage{background:radial-gradient(color-mix(in srgb,var(--seed-deep) 24%,transparent) 3px,transparent 3.5px) 0 0/34px 34px,var(--surface)}.anh{filter:drop-shadow(7px 0 0 #fff) drop-shadow(-7px 0 0 #fff) drop-shadow(0 7px 0 #fff) drop-shadow(0 -7px 0 #fff)}.t{background:#ff8d5c;border:6px solid #17171f;box-shadow:0 10px 0 #17171f;--tk:#17171f;--tn:#17171f}.t:before{background:#ffd84d;border-right:6px solid #17171f;width:30px}.t.flip:before{border:0;border-left:6px solid #17171f}.the{background:#fff;border:6px solid #17171f;border-radius:34px;box-shadow:12px 12px 0 #17171f}.t i{font-size:58px}.o-anh{border:8px solid #17171f;border-radius:44px;box-shadow:12px 12px 0 #17171f}',
            'luxury' => '.anh{filter:brightness(var(--lift)) drop-shadow(0 16px 14px rgba(8,18,44,.3))}.khung{border:1px solid #d8b87a;outline:1px solid rgba(216,184,122,.45);outline-offset:14px;background:radial-gradient(closest-side,var(--seed-tint),var(--seed-light))}.t{background:linear-gradient(100deg,#b88a45,#f1dca8 28%,#c99c54 55%,#f0dba6 80%,#b88a45);--tk:#2d1f08;--tn:#241804}.t:before{background:#fff3d4}h1{color:#f1dca8}.t i{font-size:64px;letter-spacing:.02em}.row{border-color:rgba(216,184,122,.45)}.o-anh{outline:1px solid #d8b87a;outline-offset:14px}',
        ][$c];
        // Thước trùng màu sản phẩm: đổi sang màu thước khác của cùng catalog.
        [$tape, $swap] = [
            'minimal' => ['#fcd03e', '.t{background:linear-gradient(#ff9a6b,#fb7f4b)}'],
            'editorial' => ['#ffffff', '.t{background:#f6d860}'],
            'bold' => ['#ff5b1f', '.t{background:#ffd21f}'],
            'glass' => ['#ffffff', '.t{background:linear-gradient(#2f57c9,#2447ab);--tk:#fff;--tn:#fff}'],
            'organic' => ['#f3e8cf', '.t{background-color:#5f7442;--tk:#f8f0e0;--tn:#fff}'],
            'playful' => ['#ff8d5c', '.t{background:#7fdcc0}'],
            'luxury' => ['#d6b071', '.t{background:linear-gradient(100deg,#8f97a3,#f2f4f7 28%,#aab1bc 55%,#eef0f4 80%,#8f97a3);--tk:#1b1f27;--tn:#14171d}'],
        ][$c] ?? ['', ''];
        $skin .= $tape !== '' && $on_shirt && $this->card_color_clash($colors, $tape) ? $swap : '';
        // Sản phẩm trắng trên nền gần trắng: nền đậm hơn một bậc.
        if (in_array($c, ['minimal', 'editorial'], true) && $colors['lum'] > 0.78) {
            $skin .= '.stage{background:var(--seed-light)}.row{border-color:rgba(17,23,34,.4)}';
        }

        return $base . $skin;
    }

    private function card_box_css(string $c, array $colors): string
    {
        [$ground, $ink, $wall, $lining, $text, $m, $x, $ground2, $ink2] = $this->card_box_colors($c);
        $clash = $this->card_color_clash($colors, $ground);
        [$ground, $ink] = $clash ? [$ground2, $ink2] : [$ground, $ink];
        $size = ['minimal' => 128, 'editorial' => 140, 'bold' => 186, 'glass' => 118, 'organic' => 136, 'tech' => 126, 'playful' => 150, 'luxury' => 160][$c];
        $base = ".stage{background:{$ground};--m:{$m};--x:{$x};--h:{$lining}}.o{background-color:{$lining};color:{$text}}.cot{color:{$ink}}h1{font-size:{$size}px;line-height:1.14;letter-spacing:-.035em}" . <<<'CSS'
.nap,.th{position:absolute;inset:0}.bong{position:absolute;box-shadow:0 34px 70px rgba(0,0,0,.42)}.day{position:absolute}
.o{position:absolute;background-repeat:no-repeat;border-radius:4px;box-shadow:inset 0 20px 22px -10px rgba(10,12,24,.42),inset 12px 0 18px -10px rgba(10,12,24,.28);padding:26px 20px 18px;display:flex;flex-direction:column;overflow:hidden}.o.lom{background:none!important}.o.anh-nen{box-shadow:none;border:0}
.o svg{flex:1 1 0;min-height:0;width:100%;overflow:visible;filter:drop-shadow(0 9px 8px rgba(0,0,0,.28));margin-bottom:14px}.ten{flex:none;display:flex;flex-direction:column;min-width:0}.o b{font:700 1em/1.28 var(--f-body);text-wrap:balance}.o span{font-size:max(.83em,24px);line-height:1.4}
.o.det{flex-direction:row;align-items:center;gap:22px;padding:18px 24px}.o.det svg{flex:0 0 40%;min-width:0;width:40%;height:80%;margin:0}.o.det .ten{flex:1 1 0}.o.chu{justify-content:center;padding-top:22px}
.sp{position:absolute;filter:drop-shadow(0 34px 26px rgba(6,10,30,.5)) drop-shadow(0 6px 5px rgba(6,10,30,.35))}.sp img{width:100%;display:block}
.cot{position:absolute;left:56px;top:62px;bottom:62px;width:352px;display:flex;flex-direction:column;justify-content:space-between}.cot .s{font-size:29px}.cot.flip{left:auto;right:56px;text-align:right;align-items:flex-end}
CSS;
        $skin = [
            'editorial' => 'h1{font-style:italic}.o b{font:italic 700 1.1em/1.25 var(--f-title)}',
            'bold' => '.o b{font:600 1.25em/1.25 var(--f-title)}h1{line-height:1.1}',
            'glass' => '.th{opacity:.5}.o{background-color:rgba(255,255,255,.72);border-radius:22px}.nap{opacity:.28}.day{background:rgba(255,255,255,.35)!important}'
                . ($clash ? '.stage{background:radial-gradient(800px 640px at 4% 96%,#ff9e8a,transparent 70%),radial-gradient(820px 620px at 98% 0%,#ffd3a1,transparent 70%),radial-gradient(700px 500px at 60% 104%,#e58fd0,transparent 70%),#f3b6d6}'
                    : '.stage{background:radial-gradient(800px 640px at 4% 96%,#3f6fe8,transparent 70%),radial-gradient(820px 620px at 98% 0%,#b48bff,transparent 70%),radial-gradient(700px 500px at 60% 104%,#62e0ea,transparent 70%),#8fb0f5}'),
            'organic' => '.o b,.o span,.s{font-weight:750}.nap{background-image:repeating-linear-gradient(90deg,rgba(90,50,10,.13) 0 3px,transparent 3px 9px)}',
            'tech' => '.stage{background:radial-gradient(700px 620px at 68% 50%,#22407e,transparent 75%),' . $ground . '}.o{border:2px solid #46639f;box-shadow:inset 0 22px 26px -8px #000}.sp{filter:brightness(var(--lift)) drop-shadow(0 0 46px rgba(90,150,255,.75))}.day{background:#161d2b!important}'
                // Sản phẩm đen: ngăn lót sáng xanh phía sau để thấy viền sản phẩm.
                . ($colors['lum'] < 0.22 ? '.lon{background-color:#3a5a9c}' : ''),
            'playful' => '.o{border:6px solid #17171f;border-radius:26px;box-shadow:none}.lon{background-color:#cdbcff}.o0{background-color:#ffd95e}.o1{background-color:#ffb08f}.o2{background-color:#aeeabf}.o3{background-color:#a9d4ff}.day,.th{background:#17171f!important}.nap{background:#fff!important}.sp{filter:drop-shadow(7px 0 0 #fff) drop-shadow(-7px 0 0 #fff) drop-shadow(0 7px 0 #fff) drop-shadow(0 -7px 0 #fff) drop-shadow(0 22px 0 rgba(23,23,31,.9))}h1,.o b{font-weight:800}',
            'luxury' => '.stage{background:radial-gradient(760px 640px at 66% 50%,' . ($clash ? '#7a2b40' : '#2c3a66') . ',transparent 74%),' . $ground . '}.o b{font:700 1.27em/1.12 var(--f-title)}.o{border-radius:0}',
        ][$c] ?? '';
        // Sản phẩm trắng trong ngăn lót trắng: lót ngăn lớn sẫm hơn một bậc.
        if ($colors['lum'] > 0.78 && !in_array($c, ['tech', 'playful'], true)) {
            $skin .= ".lon{background-color:color-mix(in srgb,{$wall} 62%,{$m})}";
        }

        return $base . $skin;
    }
}
