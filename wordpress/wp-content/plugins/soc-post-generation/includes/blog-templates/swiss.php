<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Lưới Thụy Sĩ": công nghệ, thiết kế, kinh doanh. Áp phích một sắc màu: mỗi bài một màu từ đậm tới nhạt, chữ Archivo lớn,
 * mảng màu ghép kín thay cho thẻ và dòng kẻ. Mỗi dạng một bố cục lấy hình từ chính nội dung (bậc thang, mũi tên, hai bên cân nhau...).
 */
class SPG_Blog_Catalog_Swiss extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'Archivo', 'body' => 'Inter', 'extra' => 'Archivo'];
    }

    public function one_color(): bool
    {
        return true;
    }

    public function tall_forms(): array
    {
        return ['takeaways', 'topn', 'tips', 'steps', 'pricetable', 'signs', 'review', 'cta', 'bigstat', 'types', 'schedule', 'stats'];
    }

    public function stage_class(): string
    {
        return 'sw';
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return $this->key_colors($h, $s, $mode) + $this->tones($h, $s, $mode === 'tint' ? 'light' : $mode, $mode === 'dark' ? ['--bg' => '#17191D'] : ['--bg' => '#FFFFFF'], 14, 78);
    }

    /**
     * Màu của các dạng áp phích, theo lối "in một mực": mỗi bài một sắc duy nhất từ đậm tới nhạt, không dùng đen.
     * Sắc lấy theo ảnh nhưng quy về 4 bộ đã chọn; ảnh gần như không màu thì dùng xanh dương. Khách có quy định màu thì theo sắc của khách.
     * --g/--t/--m/--a nền, chữ, chữ phụ, màu nhấn; --q/--qt mảng lớn và chữ trên mảng; --s1..5 và --s1t..5t các nấc màu; --v* dạng so sánh.
     */
    private function key_colors(float $h, float $s, string $mode): array
    {
        // [đậm, chính, chữ trên màu chính, vừa, nhạt, rất nhạt]
        [$deep, $key, $on, $soft, $pale, $faint] = match (true) {
            $this->branded => $this->brand_steps($h),
            $s < 0.22, $h >= 175 && $h < 330 => ['#0B1C5A', '#1A49E0', '#FFFFFF', '#9DB8FF', '#D3E0FF', '#EEF3FF'],
            $h >= 70 && $h < 175 => ['#053324', '#00734A', '#FFFFFF', '#86D3AE', '#C8EBD8', '#EDF8F2'],
            $h >= 22 && $h < 70 => ['#2B2000', '#FFC21A', '#2B2000', '#FFDB75', '#FFEBB3', '#FFF7E0'],
            default => ['#450B05', '#CF2A12', '#FFFFFF', '#FFAA98', '#FFD7CD', '#FFF2EE'],
        };
        // --bar/--top: thanh biểu đồ thường và thanh lớn nhất.
        [$bar, $top] = match ($mode) {
            'tint' => [$soft, $on === '#FFFFFF' ? '#FFFFFF' : $deep],
            'dark' => [$key, $pale],
            default => [$soft, $key],
        };
        $accent = $on === '#FFFFFF' ? $key : $deep;
        $white = '#FFFFFF';
        [$base, $steps] = match ($mode) {
            'tint' => [['--g' => $key, '--t' => $on, '--m' => $on, '--a' => $on, '--q' => $deep, '--qt' => $white, '--vg' => $white, '--vt' => $deep, '--vm' => $deep, '--vh' => $key, '--vht' => $on],
                [[$deep, $white], [$soft, $deep], [$pale, $deep], [$faint, $deep], [$white, $deep]]],
            'dark' => [['--g' => $deep, '--t' => $white, '--m' => $pale, '--a' => $soft, '--q' => $key, '--qt' => $on, '--vg' => $deep, '--vt' => $white, '--vm' => $pale, '--vh' => $deep, '--vht' => $white],
                [[$key, $on], [$soft, $deep], [$pale, $deep], [$faint, $deep], [$white, $deep]]],
            default => [['--g' => $faint, '--t' => $deep, '--m' => $deep, '--a' => $accent, '--q' => $key, '--qt' => $on, '--vg' => $white, '--vt' => $deep, '--vm' => $deep, '--vh' => $white, '--vht' => $deep],
                [[$key, $on], [$soft, $deep], [$pale, $deep], [$faint, $deep], [$white, $deep]]],
        };
        // Khách quy định nền, chữ: dùng đúng nền, chữ đó cho phần nền chung.
        if ($this->branded && $mode !== 'tint') {
            $base = ['--g' => 'var(--bg)', '--t' => 'var(--ink)', '--m' => 'var(--ink)', '--vg' => 'var(--bg)', '--vt' => 'var(--ink)', '--vm' => 'var(--ink)', '--vh' => 'var(--bg)', '--vht' => 'var(--ink)'] + $base;
        }
        foreach ($steps as $i => [$fill, $text]) {
            $base['--s' . ($i + 1)] = $fill;
            $base['--s' . ($i + 1) . 't'] = $text;
        }

        return $base + ['--bar' => $bar, '--top' => $top, '--v1' => $key, '--v1t' => $on];
    }

    /** Các nấc màu từ sắc của khách: màu chính được làm đậm tới khi chữ trắng đủ tương phản 4,5; sắc vàng giữ tươi và dùng chữ đậm. */
    private function brand_steps(float $h): array
    {
        $h = round($h);
        $rest = ["hsl($h,80%,78%)", "hsl($h,85%,90%)", "hsl($h,80%,96%)"];
        $deep = "hsl($h,62%,12%)";
        if ($h >= 38 && $h < 72) {
            return [$deep, "hsl($h,95%,55%)", $deep, ...$rest];
        }
        $light = 40;
        while ($light > 16 && $this->white_contrast($h, .72, $light / 100) < 4.6) {
            $light--;
        }

        return [$deep, "hsl($h,72%,$light%)", '#FFFFFF', ...$rest];
    }

    /** Tương phản của chữ trắng trên màu hsl (công thức WCAG). */
    private function white_contrast(float $h, float $s, float $l): float
    {
        $sum = 0.0;
        foreach ([0 => .2126, 8 => .7152, 4 => .0722] as $n => $weight) {
            $k = fmod($n + $h / 30, 12);
            $c = $l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1));
            $sum += $weight * ($c <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4);
        }

        return 1.05 / ($sum + .05);
    }

    protected function variants(): array
    {
        return [];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        return ['pic' => [
            'cover' => [0, 0, 1600, 450], 'takeaways' => [0, 0, 440, 900], 'definition' => [1120, 0, 480, 900], 'contents' => [0, 430, 620, 470],
            'topn' => [1100, 0, 500, 900], 'benefits' => [0, 0, 440, 900], 'tips' => [1100, 0, 500, 900], 'checklist' => [0, 0, 600, 900], 'types' => [1100, 0, 500, 900],
            'steps' => [1140, 0, 460, 900], 'flow' => [700, 0, 900, 400], 'timeline' => [760, 0, 840, 360], 'schedule' => [1160, 0, 440, 900], 'recipe' => [0, 0, 660, 400],
            'versus' => [0, 0, 460, 900], 'matrix' => [0, 0, 320, 900], 'proscons' => [570, 190, 460, 710], 'dosdonts' => [0, 0, 420, 900], 'beforeafter' => [1180, 0, 420, 900], 'decision' => [1140, 0, 460, 900],
            'bigstat' => [1040, 0, 560, 900], 'stats' => [1120, 0, 480, 900], 'chart' => [1160, 0, 440, 900], 'pricetable' => [0, 0, 440, 900],
            'myths' => [0, 0, 360, 900], 'warning' => [600, 0, 1000, 300], 'signs' => [560, 190, 480, 710], 'causes' => [1200, 0, 400, 900], 'mistakes' => [1120, 0, 480, 900],
            'quote' => [0, 0, 560, 900], 'faq' => [1140, 0, 460, 900], 'review' => [1060, 0, 540, 900],
            'conclusion' => [1140, 0, 460, 900], 'cta' => [1040, 0, 560, 900], 'cheatsheet' => [0, 0, 400, 900], 'places' => [0, 420, 800, 480],
        ][$form] ?? null];
    }

    // ─── Dạng áp phích ─────────────────────────────────────────────────────────

    private function has_photo(array $d): bool
    {
        return ($d['photo'] ?? '') !== '';
    }

    /** Bề rộng (em) của chữ dài nhất khi in Archivo đậm: chữ hoa và số rộng hơn chữ thường. Dùng để chọn cỡ chữ lớn nhất còn vừa một dòng. */
    private function longest(array $texts): float
    {
        $wide = 1.0;
        foreach ($texts as $text) {
            $w = 0.0;
            foreach (mb_str_split((string) $text) as $c) {
                $w += match (true) {
                    $c === ' ' => .3,
                    (bool) preg_match('/[MWmw]/u', $c) => .95,
                    (bool) preg_match('/[\p{Lu}\d]/u', $c) => .76,
                    default => .6,
                };
            }
            $wide = max($wide, $w);
        }

        return $wide;
    }

    /** Cỡ chữ đã tính vừa bề ngang: được thu nhỏ theo khung nhưng không phóng to thêm. */
    private function capped(float $size): string
    {
        return 'min(' . round($size, 2) . 'em,' . round($size * 10) . 'px)';
    }

    /** Phân loại: mỗi loại một dải màu kín bề ngang, cùng một sắc và nhạt dần như bảng mẫu màu; tên loại là chữ lớn nhất. */
    public function types(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $w = $this->has_photo($d) ? 1100 : 1600;
        $inner = $w - 80 - 60;
        $long = $this->longest(array_column($items, 'label')) + 1.05; // cả chỗ của icon
        $cap = [1 => 13, 2 => 12, 3 => 10.5, 4 => 7.6, 5 => 6][$n];
        // Tên ngắn: mô tả đứng cạnh, thẳng cột giữa các dải. Tên dài: mô tả xuống dưới.
        $name_w = $inner * .5;
        $beside = ($name_w - 36) / ($long * 10) >= min(5.2, $cap);
        $size = min($cap, ($beside ? $name_w - 36 : $inner) / ($long * 10));
        $top = mb_strlen((string) ($d['title'] ?? '')) > 34 && $w < 1200 ? 210 : 170;
        $h = (900 - $top) / $n;
        $bands = $out = '';
        foreach ($items as $i => $item) {
            $bands .= '<div class="fld" style="left:0;top:' . round($top + $i * $h, 1) . 'px;width:' . $w . 'px;height:' . ceil($h + .5) . 'px;background:var(--s' . ($i + 1) . ')"></div>';
            $out .= '<div class="bd1" style="color:var(--s' . ($i + 1) . 't)"><div class="nm" style="font-size:' . $this->capped($size) . '">' . $this->lu($item['icon'] ?? '', 'width:.78em;height:.78em', 2.2) . '<span class="word">' . $this->e($item['label']) . '</span></div><div class="ds">' . $this->keep($item['detail'] ?? '') . '</div></div>';
        }

        return $bands . $this->zone(80, 24, $w - 140, $top - 44, '<h1 class="tt sm">' . $this->keep($d['title'] ?? '') . '</h1>', 'px mid')
            . $this->zone(80, $top, $inner, 900 - $top, '<div class="bds' . ($beside ? ' by' : '') . '" style="--nw:' . round($name_w) . 'px">' . $out . '</div>', 'px fill');
    }

    /** Sơ đồ chọn: câu hỏi chiếm mảng màu lớn, mỗi câu trả lời một mảng riêng có mũi nhọn chỉ xuống từ câu hỏi. */
    public function decision(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $w = $this->has_photo($d) ? 1140 : 1600;
        $rows = $n > 3 || ($n === 3 && $w < 1200); // nhiều câu trả lời: xếp hàng ngang để chữ không bị nhỏ
        $qh = $rows ? 390 : 450;
        $question = (string) ($d['question'] ?? '');
        $len = mb_strlen($question);
        $tips = $panes = $out = '';
        foreach ($items as $i => $item) {
            $box = $rows ? [0, $qh + $i * (900 - $qh) / $n, $w, (900 - $qh) / $n] : [$i * $w / $n, $qh, $w / $n, 900 - $qh];
            $step = 2 + $i % 3;
            $panes .= '<div class="fld" style="left:' . round($box[0], 1) . 'px;top:' . round($box[1], 1) . 'px;width:' . ceil($box[2]) . 'px;height:' . ceil($box[3] + .5) . 'px;background:var(--s' . $step . ')"></div>';
            if (!$rows || ($i === 0 && $n < 4)) {
                $tips .= '<span class="tip" style="left:' . round($box[0] + 80) . 'px;top:' . ($qh - 1) . 'px"></span>';
            }
            $out .= '<div class="pn" style="color:var(--s' . $step . 't)"><div class="an label">' . $this->keep($item['label']) . '</div><div class="ds">' . $this->keep($item['detail'] ?? '') . '</div></div>';
        }

        return $panes . '<div class="fld" style="left:0;top:0;width:' . $w . 'px;height:' . $qh . 'px;background:var(--q)"></div>' . $tips
            . $this->zone(80, 50, $w - 140, $qh - 90, '<div class="qs"><h1 class="tt" style="font-size:' . ($len <= 34 ? 10 : ($len <= 56 ? 8.4 : 6.6)) . 'em">' . $this->keep($question) . '</h1><div class="kick">' . $this->keep($d['title'] ?? '') . '</div></div>', 'px onk mid')
            . $this->zone(0, $qh, $w, 900 - $qh, '<div class="ans' . ($rows ? ' rw' : '') . '" style="grid-template-columns:repeat(' . ($rows ? 1 : $n) . ',minmax(0,1fr))">' . $out . '</div>', 'px fill');
    }

    /** So sánh từ 4 tiêu chí: tên tiêu chí sang cột riêng bên trái, ảnh hẹp lại để nhường chỗ cho chữ. */
    private function long_versus(array $d): bool
    {
        return count((array) ($d['rows'] ?? [])) > 3;
    }

    protected function shot(array $d, array $r): string
    {
        if (count((array) ($d['cols'] ?? [])) === 2 && $r === [0, 0, 460, 900] && $this->long_versus($d)) {
            $r[2] = 340;
        }

        // Danh sách kiểm tra nhiều mục: ảnh hẹp lại để hai cột chữ đủ lớn.
        if ($r === [0, 0, 600, 900] && count((array) ($d['items'] ?? [])) > 5) {
            $r[2] = 460;
        }

        return parent::shot($d, $r);
    }

    /** So sánh: tên hai bên là chữ lớn nhất ảnh, nằm chung một mảng màu; giá trị thẳng hàng ngay dưới tên trên một nền chung. */
    public function versus(array $d): string
    {
        $cols = array_slice(array_values((array) ($d['cols'] ?? [])), 0, 2);
        $rows = array_map(static fn($r) => array_values((array) $r), array_slice((array) ($d['rows'] ?? []), 0, 5));
        $table = $this->long_versus($d);
        $x = $this->has_photo($d) ? ($table ? 340 : 460) : 0;
        $w = 1600 - $x;
        // Lưới chung cho tên và giá trị: lề 60, cột tiêu chí (nếu có), hai cột bằng nhau cách nhau 40.
        $crit = $table ? ($x ? 250 : 330) : 0;
        $lead = 60 + ($crit ? $crit + 40 : 0);
        $col = ($w - $lead - 40 - 50) / 2;
        // Cỡ tên: vừa một dòng nếu còn lớn, không thì xuống hai dòng.
        $whole = $this->longest($cols);
        $one = ($col - 10) / ($whole * 10);
        $words = $this->longest(array_merge(...array_map(static fn($c) => preg_split('/\s+/u', (string) $c) ?: [''], $cols)));
        $two = min(7, ($col - 10) / (max($words, $whole * .66) * 10));
        $size = min($table ? 9.6 : 17, $one >= 6 ? $one : max($one, $two));
        $y1 = $table ? 156 : 176;
        $y2 = $y1 + ($table ? 170 : 220);
        $names = '';
        foreach ($cols as $i => $name) {
            $names .= $this->zone(round($x + $lead + $i * ($col + 40)), $y1 + 10, round($col), $y2 - $y1 - 20, '<div class="vn" style="font-size:' . $this->capped($size) . '">' . $this->keep($name) . '</div>', 'px mid');
        }
        $out = '';
        foreach ($rows as $r) {
            $out .= '<div class="vr"><div class="cr1">' . $this->keep($r[0] ?? '') . '</div><div class="vl label">' . $this->keep($r[1] ?? '') . '</div><div class="vl label">' . $this->keep($r[2] ?? '') . '</div></div>';
        }
        $field = static fn(int $top, int $h, string $color): string => '<div class="fld" style="left:' . $x . 'px;top:' . $top . 'px;width:' . $w . 'px;height:' . $h . 'px;background:var(' . $color . ')"></div>';

        return $field(0, 900, '--vg') . $field(0, $y1, '--vh') . $field($y1, $y2 - $y1, '--v1') . $names
            . $this->zone($x + 60, 20, $w - 110, $y1 - 30, '<h1 class="tt sm" style="color:var(--vht)' . ($table ? ';font-size:4.7em' : '') . '">' . $this->keep($d['title'] ?? '') . '</h1>', 'px mid')
            . $this->zone($x + 60, $y2 + 36, $w - 110, 900 - $y2 - 80, '<div class="vg' . ($table ? ' tb' : '') . '" style="--vc:' . $crit . 'px">' . $out . '</div>', 'px fill');
    }

    /** Danh sách kiểm tra: ảnh lớn, tiêu đề to, mỗi mục một dấu tích nét đậm, không khung không dòng kẻ. */
    public function checklist(array $d): string
    {
        $items = $this->items($d, 8);
        $n = count($items);
        $two = $n > 5 || (!$this->has_photo($d) && $n > 3);
        [$x, $w] = $this->has_photo($d) ? ($two ? [540, 1000] : [680, 860]) : [90, 1420];
        $out = '';
        foreach ($items as $item) {
            $out .= '<div class="ck"><svg viewBox="0 0 24 24" fill="none" stroke="var(--a)" stroke-width="4" stroke-linecap="butt"><path d="M3 12.500l6 6L21.500 5.500"/></svg><div class="label">' . $this->keep($item['label']) . '</div></div>';
        }
        $len = mb_strlen((string) ($d['title'] ?? ''));

        return $this->zone($x, 72, $w, 300, '<h1 class="tt" style="font-size:' . ($len <= 30 ? 9.6 : ($len <= 48 ? 8 : 6.6)) . 'em">' . $this->keep($d['title'] ?? '') . '</h1>', 'px')
            . $this->zone($x, 380, $w, 450, '<div class="cks" style="grid-template-columns:repeat(' . ($two ? 2 : 1) . ',minmax(0,1fr))">' . $out . '</div>', 'px end');
    }

    // ─── Khối dùng chung của các dạng ──────────────────────────────────────────

    /** Mảng màu đặc theo px. $color là tên biến: 'q' mảng lớn, 's1'..'s5' các nấc màu. */
    private function field(float $x, float $y, float $w, float $h, string $color, string $style = ''): string
    {
        return '<div class="fld" style="left:' . round($x, 1) . 'px;top:' . round($y, 1) . 'px;width:' . ceil($w) . 'px;height:' . ceil($h) . 'px;background:var(--' . $color . ');' . $style . '"></div>';
    }

    /** Mép phải của vùng nội dung khi ảnh đứng bên phải (không có ảnh thì hết khung). */
    private function right(array $d): int
    {
        return $this->has_photo($d) ? (int) $this->L['pic'][0] : 1600;
    }

    /** Mép trái của vùng nội dung khi ảnh đứng bên trái. */
    private function left(array $d): int
    {
        return $this->has_photo($d) ? (int) $this->L['pic'][2] : 0;
    }

    /** Khối chữ lớn: cỡ chữ lớn nhất còn vừa khung, tính theo độ dài. $color là tên biến màu chữ. */
    private function big(string $text, int $x, int $y, int $w, int $h, float $max, string $color = 't', string $class = 'mid'): string
    {
        if ($text === '') {
            return '';
        }
        $len = max(6, mb_strlen($text));
        $size = min($max, sqrt($w * $h * ($len > 60 ? .8 : .62) / ($len * .6 * 1.16)) / 10);

        return $this->zone($x, $y, $w, $h, '<h1 class="tt" style="color:var(--' . $color . ');font-size:' . $this->capped(max(4, $size)) . '">' . $this->keep($text) . '</h1>', 'px ' . $class);
    }

    /** Tên và mô tả của một ý. */
    private function say(array $item, float $size = 4.4): string
    {
        return '<div class="sy"><div class="label" style="font-size:' . $size . 'em">' . $this->keep($item['label'] ?? '') . '</div>' . (($item['detail'] ?? '') !== '' ? '<div class="ds">' . $this->keep($item['detail']) . '</div>' : '') . '</div>';
    }

    /** Các hàng cao bằng nhau, khớp với các dải màu cùng số hàng. */
    private function rows(int $x, int $y, int $w, int $h, string $cells, string $class = '', string $style = ''): string
    {
        return $this->zone($x, $y, $w, $h, '<div class="bds ' . $class . '" style="' . $style . '">' . $cells . '</div>', 'px fill');
    }

    private function mark(string $kind, string $class = ''): string
    {
        $path = ['check' => 'M3 12.500l6 6L21.500 5.500', 'cross' => 'M5 5l14 14M19 5L5 19', 'minus' => 'M5 12h14'][$kind];

        return '<svg class="mrk ' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4"><path d="' . $path . '"/></svg>';
    }

    // ─── Mở đầu, tổng quan ─────────────────────────────────────────────────────

    /** Ảnh ngang hết khung, dưới là mảng màu mang tiêu đề lớn và câu giới thiệu. */
    public function cover(array $d): string
    {
        $y = $this->has_photo($d) ? 450 : 0;
        $sub = (string) ($d['sub'] ?? '');
        $w = $sub !== '' ? 940 : 1440;

        return $this->field(0, $y, 1600, 900 - $y, 'q') . $this->big((string) ($d['title'] ?? ''), 80, $y + 50, $w, 800 - $y, $y ? 9.4 : 15, 'qt', $y ? '' : 'mid')
            . ($sub !== '' ? $this->zone(1100, $y + 62, 420, 780 - $y, '<div class="ds">' . $this->keep($sub) . '</div>', 'px onk' . ($y ? '' : ' mid')) : '');
    }

    /** Tiêu đề trên mảng màu, dưới là các câu cần nhớ viết lớn. */
    public function takeaways(array $d): string
    {
        $x = $this->left($d);
        $out = '';
        foreach ($this->items($d, 6) as $item) {
            $out .= '<div class="ln"><i class="sq"></i>' . $this->say($item, 4.6) . '</div>';
        }

        return $this->field($x, 0, 1600 - $x, 270, 'q') . $this->big((string) ($d['title'] ?? ''), $x + 80, 30, 1600 - $x - 150, 210, 8, 'qt')
            . $this->rows($x + 80, 300, 1600 - $x - 150, 570, $out);
    }

    /** Thuật ngữ là chữ lớn nhất, định nghĩa ngay dưới, các ý đi kèm là hàng ô màu ở đáy. */
    public function definition(array $d): string
    {
        $w = $this->right($d);
        $items = $this->items($d, 3);
        $n = count($items);
        $foot = $n ? 230 : 0;
        $term = (string) (($d['term'] ?? '') ?: ($d['title'] ?? ''));
        $panes = $cells = '';
        foreach ($items as $i => $item) {
            $panes .= $this->field($i * $w / $n, 900 - $foot, $w / $n, $foot, 's' . ($i + 1));
            $cells .= '<div class="cell" style="color:var(--s' . ($i + 1) . 't)"><div class="label" style="font-size:4.2em">' . $this->keep($item['label']) . '</div></div>';
        }

        return $panes . $this->big($term, 80, 60, $w - 140, 250, 21, 'a')
            . $this->zone(80, 330, $w - 150, 900 - $foot - 370, '<div class="ds" style="font-size:4.6em">' . $this->keep($d['sub'] ?? '') . '</div>', 'px')
            . ($n ? $this->zone(0, 900 - $foot, $w, $foot, '<div class="cols" style="--n:' . $n . '">' . $cells . '</div>', 'px fill') : '');
    }

    /** Mục lục: tiêu đề trên cột màu, bên phải là các phần đánh số theo thứ tự trong bài. */
    public function contents(array $d): string
    {
        $out = '';
        foreach ($this->items($d, 6) as $i => $item) {
            $out .= '<div class="ln"><span class="no" style="color:var(--a)">' . ($i + 1) . '</span>' . $this->say($item, 4.6) . '</div>';
        }

        return $this->field(0, 0, 620, $this->has_photo($d) ? 430 : 900, 'q') . $this->big((string) ($d['title'] ?? ''), 80, 60, 480, $this->has_photo($d) ? 330 : 780, 8.6, 'qt', '') . $this->rows(700, 40, 830, 820, $out);
    }

    // ─── Danh sách ─────────────────────────────────────────────────────────────

    /** Xếp hạng: hạng 1 chiếm dải lớn nhất, các hạng sau nhỏ và nhạt dần. */
    public function topn(array $d): string
    {
        $items = $this->items($d, 5);
        $w = $this->right($d);
        $n = max(1, count($items));
        $top = 150;
        $first = $n > 1 ? 270 : 750;
        $h = $n > 1 ? (900 - $top - $first) / ($n - 1) : 0;
        $out = $rest = '';
        foreach ($items as $i => $item) {
            $out .= $this->field(0, $i ? $top + $first + ($i - 1) * $h : $top, $w, $i ? $h : $first, 's' . ($i + 1));
            if ($i) {
                $rest .= '<div class="ln" style="color:var(--s' . ($i + 1) . 't)"><span class="no">' . ($i + 1) . '</span>' . $this->say($item, 4.2) . '</div>';
            }
        }

        return $out . $this->big((string) ($d['title'] ?? ''), 80, 20, $w - 140, 110, 5.6)
            . $this->zone(80, $top + 10, $w - 130, $first - 20, '<div class="ln" style="color:var(--s1t)"><span class="no" style="font-size:' . $this->capped(19) . '">1</span>' . $this->say($items[0] ?? [], 6.4) . '</div>', 'px mid')
            . ($rest !== '' ? $this->rows(80, $top + $first, $w - 130, 900 - $top - $first, $rest, 'tn') : '');
    }

    /** Lợi ích: các ô màu ghép kín, mỗi ô một icon lớn. */
    public function benefits(array $d): string
    {
        $items = $this->items($d, 6);
        $n = count($items);
        $x = $this->left($d);
        $cols = $n > 4 && $x < 400 ? 3 : ($n < 3 ? 1 : 2);
        $rows = (int) ceil($n / $cols);
        [$cw, $ch] = [(1600 - $x) / $cols, 690 / max(1, $rows)];
        $panes = $cells = '';
        foreach ($items as $i => $item) {
            [$r, $c] = [intdiv($i, $cols), $i % $cols];
            // Ô cuối của hàng lẻ kéo hết bề ngang để không hở chỗ trống.
            $span = $i === $n - 1 ? $cols - $c : 1;
            $s = 1 + ($r * ($cols === 2 ? 2 : 1) + ($r % 2 && $cols === 2 ? 1 - $c : $c)) % 4;
            $panes .= $this->field($x + $c * $cw, 210 + $r * $ch, $cw * $span, $ch, 's' . $s);
            $cells .= '<div class="cell bf" style="grid-column:span ' . $span . ';color:var(--s' . $s . 't)">' . $this->lu($item['icon'] ?? '', 'width:7em;height:7em', 1.9) . $this->say($item, 4.4) . '</div>';
        }

        return $panes . $this->big((string) ($d['title'] ?? ''), $x + 60, 24, 1600 - $x - 120, 162, 7)
            . $this->zone($x, 210, 1600 - $x, 690, '<div class="cols eq" style="--n:' . $cols . '">' . $cells . '</div>', 'px fill');
    }

    /** Mẹo: icon đứng trong một cột màu chạy suốt, chữ bên phải. */
    public function tips(array $d): string
    {
        $w = $this->right($d);
        $out = '';
        foreach ($this->items($d, 5) as $item) {
            $out .= '<div class="tp"><span class="ic">' . ($this->lu($item['icon'] ?? '', 'width:6.4em;height:6.4em', 1.9) ?: '<i class="sq" style="background:currentColor"></i>') . '</span>' . $this->say($item, 4.6) . '</div>';
        }

        return $this->field(0, 0, 200, 900, 'q') . $this->big((string) ($d['title'] ?? ''), 260, 40, $w - 320, 170, 7.4) . $this->rows(0, 230, $w - 50, 640, $out);
    }

    // ─── Quy trình, thời gian ──────────────────────────────────────────────────

    /** Các bước: mỗi bước một bậc thụt vào và đậm dần, bước cuối đậm nhất. */
    public function steps(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $w = $this->right($d);
        $h = 710 / $n;
        $in = min(80, 260 / $n);
        $panes = $out = '';
        foreach ($items as $i => $item) {
            $s = max(1, min(4, $n - $i));
            $panes .= $this->field($i * $in, 190 + $i * $h, $w - $i * $in, $h, 's' . $s);
            $out .= '<div class="ln" style="padding-left:' . round($i * $in) . 'px;color:var(--s' . $s . 't)"><span class="no" style="font-size:' . ($n > 4 ? 9 : 11) . 'em">' . ($i + 1) . '</span>' . $this->say($item, 4.6) . '</div>';
        }

        return $panes . $this->big((string) ($d['title'] ?? ''), 80, 24, $w - 140, 145, 6.6) . $this->rows(80, 190, $w - 130, 710, $out);
    }

    /** Quy trình: các ô hình mũi tên nối nhau từ trái sang phải. */
    public function flow(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $y = $this->has_photo($d) ? 400 : 260;
        $cw = 1600 / $n;
        $panes = $cells = '';
        for ($i = $n - 1; $i >= 0; $i--) {
            $s = 1 + $i % 4;
            // Vẽ từ phải sang trái để mũi của ô trước đè lên ô sau.
            $panes .= $this->field($i * $cw, $y, $cw + ($i < $n - 1 ? 46 : 0), 900 - $y, 's' . $s, $i < $n - 1 ? 'clip-path:polygon(0 0,calc(100% - 46px) 0,100% 50%,calc(100% - 46px) 100%,0 100%)' : '');
        }
        foreach ($items as $i => $item) {
            $cells .= '<div class="cell fw' . ($i ? ' nx' : '') . '" style="color:var(--s' . (1 + $i % 4) . 't)"><div class="no" style="font-size:9em">' . ($i + 1) . '</div>' . $this->say($item, $n > 4 ? 4 : 4.4) . '</div>';
        }
        $w = $this->has_photo($d) ? 700 : 1600;

        return $this->field(0, 0, $w, $y, 'q') . $panes . $this->big((string) ($d['title'] ?? ''), 80, 40, $w - 140, $y - 80, 8.4, 'qt')
            . $this->zone(0, $y, 1600, 900 - $y, '<div class="cols" style="--n:' . $n . '">' . $cells . '</div>', 'px fill');
    }

    /** Dòng thời gian: các mốc lớn đứng trên một trục màu dày chạy hết khung. */
    public function timeline(array $d): string
    {
        $items = $this->items($d, 6);
        $n = max(1, count($items));
        $has = $this->has_photo($d);
        $y0 = $has ? 360 : 180;
        $per = $n > 4 ? 3 : $n;
        $lines = (int) ceil($n / $per);
        $cw = 1480 / $per;
        $size = min($lines > 1 ? 6.4 : 10.4, ($cw - 50) / ($this->longest(array_column($items, 'value')) * 10));
        $out = '';
        $rh = (900 - $y0) / $lines;
        $bar = $lines > 1 ? 84 : 150;
        $panes = '';
        for ($r = 0; $r < $lines; $r++) {
            $y = $y0 + $r * $rh;
            $panes .= $this->field(0, $y, 1600, $bar, 'q');
            $years = $texts = '';
            foreach (array_slice($items, $r * $per, $per) as $item) {
                $years .= '<div class="word yr" style="font-size:' . $this->capped($size) . '">' . $this->e($item['value'] ?? '') . '</div>';
                $texts .= '<div style="padding-right:40px">' . $this->say($item, $lines > 1 ? 3.8 : 4.4) . '</div>';
            }
            $out .= $this->zone(80, (int) $y, 1480, $bar, '<div class="cols" style="--n:' . $per . '">' . $years . '</div>', 'px mid onk')
                . $this->zone(80, (int) $y + $bar + 24, 1480, (int) ($rh - $bar - 40), '<div class="cols" style="--n:' . $per . '">' . $texts . '</div>', 'px');
        }

        return $panes . $this->big((string) ($d['title'] ?? ''), 80, 24, $has ? 620 : 1440, $y0 - 50, 8.4) . $out;
    }

    /** Lịch: cột thời điểm trên nền đậm, việc cần làm trên các hàng nhạt xen kẽ. */
    public function schedule(array $d): string
    {
        $items = $this->items($d, 7);
        $n = max(1, count($items));
        $w = $this->right($d);
        $h = 730 / $n;
        $lead = 300;
        $size = min(5.4, ($lead - 110) / ($this->longest(array_column($items, 'value')) * 10));
        $panes = $out = '';
        foreach ($items as $i => $item) {
            $panes .= $this->field($lead, 170 + $i * $h, $w - $lead, $h + 1, 's' . (3 + $i % 2));
            $out .= '<div class="sc" style="color:var(--s3t)"><span class="word yr" style="color:var(--qt);font-size:' . $this->capped($size) . '">' . $this->e($item['value'] ?? '') . '</span>' . $this->say($item, 4.2) . '</div>';
        }

        return $panes . $this->field(0, 170, $lead, 730, 'q') . $this->big((string) ($d['title'] ?? ''), 80, 20, $w - 140, 130, 6.4)
            . $this->rows(80, 170, $w - 130, 730, $out, $n < 6 ? '' : 'one', '--lw:' . ($lead - 80 + 50) . 'px');
    }

    /** Công thức: ảnh món và nguyên liệu bên trái, các bước nấu bên phải. */
    public function recipe(array $d): string
    {
        $y = $this->has_photo($d) ? 400 : 0;
        $list = $steps = '';
        foreach (array_slice((array) ($d['ingredients'] ?? []), 0, 6) as $line) {
            [$name, $amount] = $this->ingredient((string) $line);
            $list .= '<div class="ing"><span class="label">' . $this->keep($name) . '</span><span class="amt">' . $this->e($amount) . '</span></div>';
        }
        foreach ($this->items($d, 5) as $i => $item) {
            $steps .= '<div class="ln"><span class="no" style="color:var(--a)">' . ($i + 1) . '</span>' . $this->say($item, 4.4) . '</div>';
        }

        return $this->field(0, $y, 660, 900 - $y, 'q') . $this->rows(70, $y + 30, 530, 840 - $y, $list, 'onk')
            . $this->big((string) ($d['title'] ?? ''), 740, 40, 790, 210, 7.6) . $this->rows(740, 270, 790, 600, $steps);
    }

    // ─── So sánh ───────────────────────────────────────────────────────────────

    /** Bảng nhiều lựa chọn: tên các lựa chọn chung một mảng màu; "có" và "không" thành dấu. */
    public function matrix(array $d): string
    {
        $x = $this->left($d);
        $cols = array_slice(array_values((array) ($d['cols'] ?? [])), 0, 4);
        $rows = array_slice((array) ($d['rows'] ?? []), 0, 6);
        $n = max(1, count($cols));
        $nr = max(1, count($rows));
        $w = 1600 - $x;
        $crit = $n > 3 ? 280 : 340;
        $cw = ($w - 60 - $crit - 30 - $n * 30) / $n;
        $words = $this->longest(array_merge(...array_map(static fn($c) => preg_split('/\s+/u', (string) $c) ?: [''], $cols ?: [''])));
        $size = min(6.4, max($cw / ($this->longest($cols) * 10), min(4.8, $cw / ($words * 10))));
        $names = '<div></div>';
        foreach ($cols as $name) {
            $names .= '<div class="vn" style="color:var(--qt);font-size:' . $this->capped($size) . '">' . $this->keep($name) . '</div>';
        }
        $panes = $out = '';
        foreach ($rows as $i => $r) {
            $r = array_values((array) $r);
            $panes .= $this->field($x, 330 + $i * 570 / $nr, $w, 570 / $nr + 1, 's' . (3 + $i % 2));
            $out .= '<div class="mx" style="color:var(--s3t)"><div class="ds" style="font-size:3.5em">' . $this->keep($r[0] ?? '') . '</div>';
            for ($k = 1; $k <= $n; $k++) {
                $v = trim((string) ($r[$k] ?? ''));
                $out .= '<div class="label" style="font-size:4.2em">' . match (mb_strtolower($v)) {
                    'có', 'yes', '✓' => $this->mark('check', 'in'),
                    'không', 'no', '✗', '-', '–', '—', '' => $this->mark('minus', 'in off'),
                    default => $this->keep($v),
                } . '</div>';
            }
            $out .= '</div>';
        }
        $grid = '--mx:' . $crit . 'px repeat(' . $n . ',minmax(0,1fr))';

        return $panes . $this->field($x, 180, $w, 150, 'q') . $this->big((string) ($d['title'] ?? ''), $x + 60, 20, $w - 110, 140, 6.6)
            . $this->zone($x + 60, 186, $w - 90, 138, '<div class="mx" style="' . $grid . '">' . $names . '</div>', 'px mid') . $this->rows($x + 60, 330, $w - 90, 570, $out, '', $grid);
    }

    /** Hai cột ý. $marks: dấu của cột trái và cột phải. */
    private function points(array $side, string $mark, float $size = 4): string
    {
        $out = '';
        foreach ($side['items'] as $text) {
            $out .= '<div class="pt">' . ($mark !== '' ? $this->mark($mark) : '') . '<div class="label" style="font-size:' . $size . 'em">' . $this->keep((string) $text) . '</div></div>';
        }

        return '<div class="pts">' . $out . '</div>';
    }

    /** Ưu và nhược: chủ thể ở giữa, hai mảng cân nhau hai bên. */
    public function proscons(array $d): string
    {
        [$l, $r] = [$this->side($d, 'left', 'Ưu điểm'), $this->side($d, 'right', 'Nhược điểm')];
        $w = $this->has_photo($d) ? 570 : 800;
        $pane = fn(int $x, array $s, string $c, string $mark): string => $this->field($x, 190, $w, 710, $c)
            . $this->zone($x + 60, 230, $w - 110, 90, '<div class="vn" style="color:var(--' . $c . 't);font-size:' . $this->capped(6.6) . '">' . $this->keep($s['label']) . '</div>', 'px')
            . $this->zone($x + 60, 350, $w - 110, 510, '<div style="color:var(--' . $c . 't)">' . $this->points($s, $mark, 4.2) . '</div>', 'px');

        return $this->big((string) ($d['title'] ?? ''), 60, 24, 1480, 142, 7.6) . $pane(0, $l, 's1', 'check') . $pane(1600 - $w, $r, 's3', 'minus');
    }

    /** Nên và không nên: hai mảng chồng nhau, nhãn lớn bên trái mỗi mảng. */
    public function dosdonts(array $d): string
    {
        [$l, $r] = [$this->side($d, 'left', 'Nên'), $this->side($d, 'right', 'Không nên')];
        $x = $this->left($d);
        $w = 1600 - $x;
        $size = min(8, 290 / ($this->longest(array_merge(...array_map(static fn($t) => preg_split('/\s+/u', $t) ?: [''], [$l['label'], $r['label']]))) * 10));
        $pane = fn(int $y, array $s, string $c, string $mark): string => $this->field($x, $y, $w, 361, $c)
            . $this->zone($x + 60, $y + 30, 300, 300, '<div class="vn" style="color:var(--' . $c . 't);font-size:' . $this->capped($size) . '">' . $this->keep($s['label']) . '</div>', 'px mid')
            . $this->zone($x + 400, $y + 26, $w - 450, 308, '<div style="color:var(--' . $c . 't)">' . $this->points($s, $mark, 4.2) . '</div>', 'px mid');

        return $this->big((string) ($d['title'] ?? ''), $x + 60, 20, $w - 110, 140, 7) . $pane(180, $l, 's1', 'check') . $pane(540, $r, 's3', $this->is_dont($r['label']) ? 'cross' : 'check');
    }

    /** Trước và sau: mảng "trước" hẹp và nhạt, mũi nhọn chỉ sang mảng "sau" rộng và đậm. */
    public function beforeafter(array $d): string
    {
        [$l, $r] = [$this->side($d, 'left', 'Trước'), $this->side($d, 'right', 'Sau')];
        $w = $this->right($d);
        $a = (int) round($w * .44);
        $pane = fn(int $x, int $pw, array $s, string $c, float $size): string => $this->field($x, 190, $pw, 710, $c)
            . $this->zone($x + 80, 230, $pw - 130, 130, '<div class="vn" style="color:var(--' . $c . 't);font-size:' . $this->capped(min($size, ($pw - 130) / ($this->longest([$s['label']]) * 10))) . '">' . $this->keep($s['label']) . '</div>', 'px mid')
            . $this->zone($x + 80, 390, $pw - 130, 470, '<div style="color:var(--' . $c . 't)">' . $this->points($s, '', 4.2) . '</div>', 'px');

        return $this->big((string) ($d['title'] ?? ''), 80, 24, $w - 140, 142, 7) . $pane($a, $w - $a, $r, 's1', 10.4) . $pane(0, $a, $l, 's3', 8)
            . '<span class="tip" style="left:' . ($a - 1) . 'px;top:261px;border:34px solid transparent;border-left-color:var(--s3);border-right:0"></span>';
    }

    // ─── Số liệu ───────────────────────────────────────────────────────────────

    /** Một con số lớn hết bề ngang mảng màu. */
    public function bigstat(array $d): string
    {
        $w = $this->right($d);
        $text = $this->with_unit($d['value'] ?? '', $d['unit'] ?? '');
        $size = min(46, ($w - 130) / ($this->longest([$text]) * 10.9));

        return $this->field(0, 0, $w, 900, 'q')
            . $this->zone(76, 50, $w - 110, 430, '<div class="vn word" style="color:var(--qt);line-height:1;font-size:' . $this->capped($size) . '">' . $this->e($text) . '</div>', 'px end')
            . $this->zone(80, 520, $w - 160, 230, '<div class="label" style="font-size:5.6em;line-height:1.24">' . $this->keep($d['label'] ?? '') . '</div>', 'px onk')
            . (($d['source'] ?? '') !== '' ? $this->zone(80, 780, $w - 160, 80, '<div class="ds" style="font-size:3.4em">' . $this->keep($d['source']) . '</div>', 'px onk end') : '');
    }

    /** Bộ số liệu: các con số cùng cỡ xếp dọc trên một mảng màu. */
    public function stats(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $w = $this->right($d);
        $size = min($n > 3 ? 11 : 14, $w * .54 / ($this->longest(array_column($items, 'value')) * 10));
        $out = '';
        foreach ($items as $item) {
            $out .= '<div class="st"><div class="vn word" style="color:var(--qt);font-size:' . $this->capped($size) . '">' . $this->e($item['value'] ?? '') . '</div><div class="ds" style="font-size:4em">' . $this->keep($item['label']) . '</div></div>';
        }

        return $this->field(0, 190, $w, 710, 'q') . $this->big((string) ($d['title'] ?? ''), 80, 24, $w - 140, 142, 6.6) . $this->rows(80, 210, $w - 130, 670, $out, 'onk');
    }

    /** Biểu đồ: thanh dày chạy từ một mốc chung; mục lớn nhất đậm nhất. */
    public function chart(array $d): string
    {
        $items = $this->items($d, 7);
        $n = max(1, count($items));
        $w = $this->right($d);
        $vals = array_map(fn($i) => $this->amount($i['value'] ?? 0), $items);
        $max = max([1, ...$vals]);
        $texts = array_map(fn($i): string => $this->with_unit($i['value'] ?? '', $d['unit'] ?? ''), $items);
        $h = 670 / $n;
        $vsize = min(5.6, $h / 24);
        $room = (int) ($this->longest($texts) * $vsize * 10) + 60;
        $x0 = 420;
        $bars = $names = $nums = '';
        foreach ($items as $i => $item) {
            $bw = max(8, ($w - $x0 - $room) * $vals[$i] / $max);
            $y = 200 + $i * $h;
            $bars .= $this->field($x0, $y + $h * .13, $bw, $h * .74, $vals[$i] >= $max ? 'top' : 'bar');
            $names .= '<div class="ln"><div class="label" style="font-size:4em">' . $this->keep($item['label']) . '</div></div>';
            $nums .= $this->zone((int) ($x0 + $bw + 24), (int) $y, $room, (int) $h, '<div class="vn word" style="color:var(--t);font-size:' . $this->capped($vsize) . '">' . $this->e($texts[$i]) . '</div>', 'px mid');
        }

        return $this->big((string) ($d['title'] ?? ''), 80, 24, $w - 140, 150, 7) . $bars . $this->rows(80, 200, $x0 - 110, 670, $names) . $nums;
    }

    /** Bảng giá: giá là chữ lớn nhất mỗi hàng, thẳng một cột bên phải. */
    public function pricetable(array $d): string
    {
        $items = $this->items($d, 6);
        $n = max(1, count($items));
        $x = $this->left($d);
        $w = 1600 - $x;
        $size = min(6.6, 400 / ($this->longest(array_column($items, 'value')) * 10));
        $panes = $out = '';
        foreach ($items as $i => $item) {
            $panes .= $this->field($x, 210 + $i * 690 / $n, $w, 690 / $n + 1, 's' . (3 + $i % 2));
            $out .= '<div class="pr" style="color:var(--s3t)">' . $this->say($item, 4.4) . '<div class="vn word" style="color:inherit;font-size:' . $this->capped($size) . '">' . $this->e($item['value'] ?? '') . '</div></div>';
        }

        return $this->field($x, 0, $w, 210, 'q') . $panes . $this->big((string) ($d['title'] ?? ''), $x + 70, 24, $w - 130, 162, 7.6, 'qt') . $this->rows($x + 70, 210, $w - 130, 690, $out);
    }

    // ─── Cảnh báo, giải đáp ────────────────────────────────────────────────────

    /** Lầm tưởng và sự thật: mỗi hàng một cặp, sự thật luôn nằm trên mảng đậm. */
    public function myths(array $d): string
    {
        $pairs = array_slice((array) ($d['pairs'] ?? []), 0, 4);
        $x = $this->left($d);
        $w = 1600 - $x;
        $a = $w * .46;
        $rows = '';
        foreach ($pairs as $p) {
            $p = array_values((array) $p);
            $rows .= '<div class="my"><div class="ds" style="color:var(--s3t)">' . $this->keep($p[0] ?? '') . '</div><div class="label" style="color:var(--s1t);font-size:4.2em">' . $this->keep($p[1] ?? '') . '</div></div>';
        }
        $grid = '--my:' . round($a - 110) . 'px minmax(0,1fr)';

        return $this->field($x, 180, $a, 720, 's3') . $this->field($x + $a, 180, $w - $a, 720, 's1') . $this->big((string) ($d['title'] ?? ''), $x + 60, 20, $w - 110, 140, 7)
            . $this->zone($x + 60, 210, $w - 110, 60, '<div class="my" style="' . $grid . '"><div class="label" style="color:var(--s3t);font-size:4em">Lầm tưởng</div><div class="label" style="color:var(--s1t);font-size:4em">Sự thật</div></div>', 'px mid')
            . $this->rows($x + 60, 290, $w - 110, 580, $rows, '', $grid);
    }

    /** Cảnh báo: dấu cảnh báo và tiêu đề trên cột màu lớn, các lưu ý thành ô bên phải. */
    public function warning(array $d): string
    {
        $items = $this->items($d, 5);
        $n = count($items);
        $y = $this->has_photo($d) ? 300 : 0;
        $cols = $n > 3 ? 2 : 1;
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div style="padding-right:40px">' . $this->say($item, 4.4) . '</div>';
        }

        return $this->field(0, 0, 600, 900, 'q') . $this->zone(76, 70, 240, 220, $this->lu('triangle-alert', 'width:20em;height:20em;color:var(--qt)', 2), 'px')
            . $this->big((string) ($d['title'] ?? ''), 80, 340, 460, 500, 8.4, 'qt', 'end')
            . $this->zone(670, $y + 40, 890, 820 - $y, '<div class="cols gp" style="--n:' . $cols . '">' . $cells . '</div>', 'px fill');
    }

    /** Dấu hiệu nhận biết: chủ thể ở giữa, các dấu hiệu chia hai bên. */
    public function signs(array $d): string
    {
        $items = $this->items($d, 6);
        $half = (int) ceil(count($items) / 2);
        $has = $this->has_photo($d);
        $w = $has ? 440 : 680;
        $col = function (array $list, int $x) use ($w): string {
            $out = '';
            foreach ($list as $item) {
                $out .= '<div class="ln">' . $this->say($item, 4.4) . '</div>';
            }

            return $this->rows($x, 230, $w, 630, $out);
        };

        return $this->field(0, 0, 1600, 190, 'q') . $this->big((string) ($d['title'] ?? ''), 80, 20, 1440, 150, 7.6, 'qt') . $col(array_slice($items, 0, $half), 80) . $col(array_slice($items, $half), 1600 - $w - 50);
    }

    /** Nguyên nhân và hậu quả: các dải nguyên nhân cùng dồn vào một mảng hậu quả. */
    public function causes(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $w = $this->right($d);
        $a = (int) round($w * .54);
        $h = 710 / $n;
        $panes = $out = '';
        foreach ($items as $i => $item) {
            $s = 2 + $i % 3;
            $panes .= $this->field(0, 190 + $i * $h, $a + 40, $h + 1, 's' . $s, 'clip-path:polygon(0 0,calc(100% - 40px) 0,100% 50%,calc(100% - 40px) 100%,0 100%);z-index:1');
            $out .= '<div class="ln" style="color:var(--s' . $s . 't)">' . $this->say($item, 4.4) . '</div>';
        }

        return $this->field($a, 190, $w - $a, 710, 'q') . $panes . $this->big((string) ($d['title'] ?? ''), 80, 24, $w - 140, 142, 7) . str_replace('class="zone', 'class="zone up', $this->rows(80, 190, $a - 110, 710, $out))
            . $this->zone($a + 90, 230, $w - $a - 140, 630, '<div class="tt" style="font-size:6.2em">' . $this->keep($d['label'] ?? '') . '</div><div class="ds" style="margin-top:.8em">' . $this->keep($d['sub'] ?? '') . '</div>', 'px onk mid');
    }

    /** Lỗi thường gặp: lỗi viết nhỏ có dấu gạch chéo, cách làm đúng viết lớn ngay dưới. */
    public function mistakes(array $d): string
    {
        $pairs = array_slice((array) ($d['pairs'] ?? []), 0, 4);
        $n = max(1, count($pairs));
        $w = $this->right($d);
        $panes = $out = '';
        foreach ($pairs as $i => $p) {
            $p = array_values((array) $p);
            $panes .= $this->field(0, 180 + $i * 720 / $n, $w, 720 / $n + 1, 's' . (3 + $i % 2));
            $out .= '<div class="ms" style="color:var(--s3t)"><div class="pt">' . $this->mark('cross', 'sm') . '<div class="ds">' . $this->keep($p[0] ?? '') . '</div></div><div class="pt">' . $this->mark('check', 'sm') . '<div class="label" style="font-size:4.8em">' . $this->keep($p[1] ?? '') . '</div></div></div>';
        }

        return $this->field(0, 0, $w, 180, 'q') . $panes . $this->big((string) ($d['title'] ?? ''), 80, 20, $w - 140, 140, 7, 'qt') . $this->rows(80, 180, $w - 130, 720, $out);
    }

    /** Trích dẫn: lời nói là chữ lớn nhất trên mảng màu. */
    public function quote(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $x = $this->left($d);

        return $this->field($x, 0, 1600 - $x, 900, 'q') . $this->big('“' . trim((string) ($q['text'] ?? ''), " \"“”") . '”', $x + 90, 60, 1600 - $x - 160, 600, 10, 'qt')
            . $this->zone($x + 90, 700, 1600 - $x - 160, 140, '<div class="label" style="font-size:4.4em">' . $this->keep($q['by'] ?? '') . '</div><div class="ds">' . $this->keep($q['role'] ?? '') . '</div>', 'px onk end');
    }

    /** Hỏi đáp: thanh câu hỏi có mũi nhọn chỉ xuống câu trả lời. */
    public function faq(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $w = $this->right($d);
        $h = 710 / $n;
        $bar = $h * .44;
        $out = '';
        foreach ($items as $i => $item) {
            $y = 170 + $i * $h;
            $out .= $this->field(0, $y, $w, $bar, 'q') . '<span class="tip" style="left:80px;top:' . round($y + $bar - 1) . 'px;border-width:26px 26px 0"></span>'
                . $this->zone(80, (int) $y, $w - 130, (int) $bar, '<div class="ln">' . $this->lu($item['icon'] ?? '', 'width:5em;height:5em;flex:none;color:var(--qt)', 2) . '<div class="label" style="font-size:4.4em">' . $this->keep($item['label']) . '</div></div>', 'px onk mid')
                . $this->zone(80, (int) ($y + $bar + 28), $w - 130, (int) ($h - $bar - 38), '<div class="ds">' . $this->keep($item['detail'] ?? '') . '</div>', 'px');
        }

        return $this->big((string) ($d['title'] ?? ''), 80, 20, $w - 140, 130, 6.8) . $out;
    }

    /** Nhận xét: hàng sao lớn rồi tới lời khách nói. */
    public function review(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $w = $this->right($d);
        $stars = '';
        for ($i = 1; $i <= 5; $i++) {
            $stars .= '<svg viewBox="0 0 24 24" style="width:9.4em;height:9.4em;display:block;fill:' . ($i <= (int) round((float) ($d['rating'] ?? 5)) ? 'var(--a)' : 'none') . ';stroke:var(--a);stroke-width:1.4"><path d="M12 1.800l3.150 6.700 7.050.9-5.200 5 1.350 7.200L12 18.100l-6.350 3.500 1.350-7.200-5.200-5 7.050-.9z"/></svg>';
        }

        return $this->zone(74, 60, $w - 130, 120, '<div style="display:flex;gap:1.2em">' . $stars . '</div>', 'px')
            . $this->big('“' . trim((string) ($q['text'] ?? ''), " \"“”") . '”', 80, 210, $w - 150, 450, 7.6)
            . $this->field(0, 720, $w, 180, 'q') . $this->zone(80, 730, $w - 150, 160, '<div class="label" style="font-size:4.8em">' . $this->keep($q['by'] ?? '') . '</div><div class="ds">' . $this->keep($q['role'] ?? '') . '</div>', 'px onk mid');
    }

    // ─── Kết bài, tra cứu ──────────────────────────────────────────────────────

    /** Kết luận: câu chốt lớn trên mảng màu, các ý đi kèm thành ô bên dưới. */
    public function conclusion(array $d): string
    {
        $w = $this->right($d);
        $items = $this->items($d, 4);
        $n = count($items);
        $y = $n ? 560 : 900;
        $text = (string) (($d['sub'] ?? '') ?: ($d['title'] ?? ''));
        $cols = $n > 3 ? 2 : max(1, $n);
        $h = (900 - $y) / max(1, ceil($n / $cols));
        $panes = $cells = '';
        foreach ($items as $i => $item) {
            $s = 2 + ($i + intdiv($i, $cols) * ($cols === 2 ? 1 : 0)) % 3;
            $panes .= $this->field(($i % $cols) * $w / $cols, $y + intdiv($i, $cols) * $h, $w / $cols + 1, $h + 1, 's' . $s);
            // "Nhà có trẻ nhỏ: vải chống bám bẩn" tách thành trường hợp và lời khuyên.
            [$case, $advice] = array_pad(array_map('trim', explode(':', (string) $item['label'], 2)), 2, '');
            $cells .= '<div class="cell tp0" style="color:var(--s' . $s . 't)">' . ($advice !== '' ? $this->say(['label' => mb_strtoupper(mb_substr($advice, 0, 1)) . mb_substr($advice, 1), 'detail' => ''], 4.2) . '<div class="ds" style="order:-1;margin-bottom:.4em">' . $this->keep($case) . '</div>' : $this->say($item, 4.2)) . '</div>';
        }

        return $this->field(0, 0, $w, $y, 'q') . $panes . (($d['sub'] ?? '') !== '' ? $this->zone(80, 50, $w - 140, 70, '<div class="ds" style="font-size:4.2em">' . $this->keep($d['title'] ?? '') . '</div>', 'px onk') : '')
            . $this->big($text, 80, 130, $w - 140, $y - 170, 9, 'qt', '') . ($n ? $this->zone(0, $y, $w, 900 - $y, '<div class="cols eq" style="--n:' . $cols . '">' . $cells . '</div>', 'px fill') : '');
    }

    /** Kêu gọi: lời mời lớn, việc cần làm là một khối đặc ở đáy, số liên hệ ngay cạnh. */
    public function cta(array $d): string
    {
        $w = $this->right($d);
        $action = (string) ($d['action'] ?? '');
        $contact = (string) ($d['contact'] ?? '');
        $foot = $action . $contact !== '' ? 190 : 0;
        $a = $action !== '' && $contact !== '' ? (int) ($w * .5) : ($action !== '' ? $w : 0);

        return $this->field(0, 0, $w, 900, 'q') . $this->zone(80, 60, $w - 150, 820 - $foot, '<h1 class="tt" style="font-size:' . $this->capped(mb_strlen((string) ($d['title'] ?? '')) > 44 ? 8.6 : 10.6) . '">' . $this->keep($d['title'] ?? '') . '</h1><div class="ds" style="font-size:4.2em;margin-top:1em">' . $this->keep($d['sub'] ?? '') . '</div>', 'px onk mid')
            . ($a ? $this->field(0, 900 - $foot, $a, $foot, 's2') . $this->zone(80, 900 - $foot, $a - 120, $foot, '<div class="label" style="color:var(--s2t);font-size:5em">' . $this->keep($action) . '</div>', 'px mid') : '')
            . ($contact !== '' ? $this->field($a, 900 - $foot, $w - $a, $foot, 's3') . $this->zone($a + ($a ? 50 : 80), 900 - $foot, $w - $a - 90, $foot, '<div class="label" style="color:var(--s3t);font-size:4.4em">' . $this->keep($contact) . '</div>', 'px mid') : '');
    }

    /** Bảng tra cứu: các ô ghép kín, giá trị cần tra là chữ lớn nhất trong ô. */
    public function cheatsheet(array $d): string
    {
        $items = $this->items($d, 12);
        $n = max(1, count($items));
        $x = $this->left($d);
        $w = 1600 - $x;
        $cols = $n > 6 ? 3 : 2;
        $rows = (int) ceil($n / $cols);
        [$cw, $ch] = [$w / $cols, 720 / $rows];
        $size = min($rows > 3 ? 5.4 : 7.4, ($cw - 90) / ($this->longest(array_column($items, 'value')) * 10));
        $panes = $cells = '';
        foreach ($items as $i => $item) {
            [$r, $c] = [intdiv($i, $cols), $i % $cols];
            $span = $i === $n - 1 ? $cols - $c : 1;
            $s = 3 + ($r + $c) % 2;
            $panes .= $this->field($x + $c * $cw, 180 + $r * $ch, $cw * $span, $ch + 1, 's' . $s);
            $cells .= '<div class="cell cs" style="grid-column:span ' . $span . ';color:var(--s' . $s . 't)"><div class="vn word" style="color:inherit;font-size:' . $this->capped($size) . '">' . $this->e($item['value'] ?? '') . '</div><div class="ds" style="font-size:3.4em">' . $this->keep($item['label']) . '</div></div>';
        }

        return $this->field($x, 0, $w, 180, 'q') . $panes . $this->big((string) ($d['title'] ?? ''), $x + 60, 20, $w - 110, 140, 7.4, 'qt')
            . $this->zone($x, 180, $w, 720, '<div class="cols eq" style="--n:' . $cols . '">' . $cells . '</div>', 'px fill');
    }

    /** Địa điểm: ảnh ngang lớn dưới tiêu đề, bên phải là các điểm đến kèm khu vực. */
    public function places(array $d): string
    {
        $items = $this->items($d, 6);
        $n = max(1, count($items));
        $has = $this->has_photo($d);
        $x = $has ? 800 : 620;
        $panes = $out = '';
        foreach ($items as $i => $item) {
            $s = 1 + $i % 4;
            $panes .= $this->field($x, $i * 900 / $n, 1600 - $x, 900 / $n + 1, 's' . $s);
            $out .= '<div class="ln" style="color:var(--s' . $s . 't)">' . $this->lu('map-pin', 'width:5.4em;height:5.4em;flex:none', 2) . '<div class="sy"><div class="label" style="font-size:4.6em">' . $this->keep($item['label']) . '</div><div class="ds">' . $this->keep(implode(', ', array_filter([$item['detail'] ?? '', $item['value'] ?? '']))) . '</div></div></div>';
        }

        return $panes . $this->big((string) ($d['title'] ?? ''), 80, 50, $x - 140, $has ? 330 : 800, 9.4) . $this->rows($x + 60, 0, 1600 - $x - 110, 900, $out);
    }

    protected function look(): string
    {
        return <<<'CSS'
.stage.sw{background:var(--g);color:var(--t)}
.sw .fld{position:absolute}.sw .zone{justify-content:flex-start}.sw .px.mid{justify-content:center}.sw .px.end{justify-content:flex-end}.sw .zone.up{z-index:2}
.sw .tt{font-family:var(--f-title);font-weight:800;line-height:1.14;letter-spacing:-.03em;word-spacing:.06em;text-wrap:balance}.sw .tt.sm{font-size:5.2em;letter-spacing:-.022em}
.sw .label{font-weight:750;line-height:1.24;color:inherit;letter-spacing:-.015em;word-spacing:.05em;text-wrap:balance}
.sw .ds{font-size:3.6em;line-height:1.36;color:inherit;text-wrap:pretty}
.sw .onk{color:var(--qt)}
.sw .nm,.sw .vn,.sw .no,.sw .yr{font-family:var(--f-title);font-weight:850;line-height:1.12;letter-spacing:-.03em;word-spacing:.08em}
.sw .nm{display:flex;align-items:center;gap:.24em;white-space:nowrap}.sw .vn{line-height:1.1;letter-spacing:-.035em;color:var(--v1t);text-wrap:balance}.sw .vn.word,.sw .yr{white-space:nowrap}
.sw .no{font-size:7.4em;line-height:1;flex:none;min-width:1em}
.sw .sy{min-width:0}.sw .sy .ds{margin-top:.3em}
.sw .ln{display:flex;align-items:center;gap:2.4em;min-width:0;padding:1.5em 0}.sw .sq{flex:none;width:2.2em;height:2.2em;background:var(--a)}
.sw .tn .no{font-size:7em}
.sw .cols{display:grid;grid-template-columns:repeat(var(--n),minmax(0,1fr))}.sw .cols.eq{grid-auto-rows:1fr}.sw .cols.gp{gap:3em 0;align-content:space-evenly}
.sw .cell{padding:2.4em 40px 2.4em 60px;display:flex;flex-direction:column;justify-content:center;min-width:0}.sw .definition .cell:first-child{padding-left:80px}
.sw .cell.bf{flex-direction:row;align-items:center;justify-content:flex-start;gap:2.8em}.sw .bf .lu{flex:none}.sw .bf .sy{flex:1}
.sw .cell.tp0{justify-content:flex-start;padding-top:4em}.sw .cell.cs{gap:.8em}.sw .cell.fw{justify-content:flex-start;gap:2em;padding:4em 34px 3em 50px}.sw .cell.fw.nx{padding-left:76px}.sw .cell.fw:first-child{padding-left:80px}
.sw .tp{display:grid;grid-template-columns:200px minmax(0,1fr);column-gap:60px;align-items:center;padding:1.8em 0}.sw .ic{display:flex;justify-content:center;color:var(--qt)}
.sw .sc{display:grid;grid-template-columns:var(--lw) minmax(0,1fr);align-items:center;padding:1.3em 0}.sw .one .sy{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:30px;align-items:center}.sw .one .sy .ds{margin:0}
.sw .ing{display:flex;align-items:center;justify-content:space-between;gap:2em}.sw .ing .label{font-size:4em}.sw .amt{font-size:4em;line-height:1.3;white-space:nowrap}
.sw .mx{display:grid;grid-template-columns:var(--mx);column-gap:30px;align-items:center;padding:.5em 0}
.sw .mrk{flex:none;display:block;width:4.2em;height:4.2em;margin-top:.3em}.sw .mrk.in{width:1.15em;height:1.15em;margin:0}.sw .mrk.off{opacity:.55}.sw .mrk.sm{width:3.6em;height:3.6em;margin-top:.7em}
.sw .pts{display:grid;gap:2.8em}.sw .pt{display:flex;gap:2em;align-items:flex-start;min-width:0}.sw .pt>:last-child{min-width:0;flex:1}
.sw .st{display:grid;grid-template-columns:56% minmax(0,1fr);column-gap:40px;align-items:center}
.sw .pr{display:flex;align-items:center;justify-content:space-between;gap:40px;padding:1.7em 0}
.sw .my{display:grid;grid-template-columns:var(--my);column-gap:100px;align-items:center}
.sw .ms{display:flex;flex-direction:column;justify-content:center;gap:.8em;padding:1em 0}
.sw .bds{display:grid;grid-auto-rows:1fr}.sw .bd1{display:flex;flex-direction:column;justify-content:center;gap:.5em;padding:1.2em 0}.sw .by .bd1{display:grid;grid-template-columns:var(--nw) minmax(0,1fr);align-items:center}
.sw .qs{display:grid;gap:2.4em}.sw .kick{font-size:3.8em;line-height:1.3;font-weight:500}
.sw .tip{position:absolute;width:0;height:0;border:34px solid transparent;border-top-color:var(--q);border-bottom:0}
.sw .ans{display:grid}.sw .pn{padding:7.4em 40px 3em 80px}.sw .an{font-size:5em;line-height:1.18;font-weight:800;text-wrap:balance}.sw .ans .ds{margin-top:.5em}
.sw .ans.rw{grid-auto-rows:1fr}.sw .rw .pn{display:grid;grid-template-columns:39% minmax(0,1fr);column-gap:40px;align-items:center;padding:1.4em 60px 1.4em 80px}.sw .rw .an{font-size:4.2em}.sw .rw .ds{margin:0;font-size:3.4em;line-height:1.3}
.sw .vg{display:grid;align-content:space-evenly;row-gap:2.6em;color:var(--vt)}.sw .vr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:40px}
.sw .cr1{grid-column:1/-1;font-size:3.7em;line-height:1.3;color:var(--vm);margin-bottom:.15em}.sw .vl{font-size:4.2em;line-height:1.22}
.sw .vg.tb{row-gap:2.2em}.sw .tb .vr{grid-template-columns:var(--vc) repeat(2,minmax(0,1fr));align-items:baseline}.sw .tb .cr1{grid-column:auto;margin:0;font-size:3.5em;line-height:1.25;text-wrap:balance}.sw .tb .vl{font-size:3.8em}
.sw .cks{display:grid;gap:3em 3.6em}.sw .ck{display:flex;gap:2em;align-items:flex-start}.sw .ck svg{flex:none;width:4.4em;height:4.4em;margin-top:.3em}.sw .ck .label{font-size:4.3em;line-height:1.26;font-weight:650}
[data-ready] .sw .fill>.fit{height:100%;display:flex}[data-ready] .sw .fill>.fit>*{flex:1;min-width:0}
CSS;
    }
}
