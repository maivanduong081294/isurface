<?php

/**
 * Catalog "Y khoa": tờ hướng dẫn sức khoẻ. Nền trắng ngả xanh bạc hà, chữ xanh rêu đậm, tiêu đề serif
 * (Source Serif 4) tạo cảm giác tin cậy, nội dung Be Vietnam Pro.
 *
 * Điểm nhớ duy nhất: ảnh cắt tròn như soi qua kính lúp, có vòng viền lệch màu nhấn. Nội dung đặt trong
 * các tấm giấy trắng bo góc mềm, chỉ có viền mảnh, không đổ bóng. Màu nhấn lấy theo ảnh (ảnh xám thì xanh ngọc);
 * đỏ gạch chỉ cho cảnh báo, xanh lá cho điều nên làm. Không dùng chữ thập đỏ (biểu tượng được bảo hộ).
 */
class SPG_Blog_Catalog_Clinic extends SPG_Blog_Catalog
{
    private const X0 = 120;
    private const X1 = 1480;

    public function fonts(): array
    {
        return ['title' => 'SourceSerif4', 'body' => 'BeVietnamPro-Regular', 'extra' => 'BeVietnamPro-SemiBold'];
    }

    public function stage_class(): string
    {
        return 'cl';
    }

    public function brand_vars(): array
    {
        return ['bg' => '--bg', 'ink' => '--ink', 'muted' => '--muted', 'accent' => '--acc'];
    }

    public function modes(): array
    {
        return ['light', 'tint', 'dark'];
    }

    /** light: trắng bạc hà. tint: nền pha màu ảnh, tấm giấy trắng. dark: xanh đêm pha màu ảnh, chữ sáng. */
    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        $hh = $s < 0.18 ? 172 : (int) round($h);
        $warm = $hh >= 38 && $hh <= 170;
        if ($mode === 'dark') {
            return [
                '--bg' => "hsl({$hh},34%,12%)",
                '--card' => "hsl({$hh},28%,17%)",
                '--ink' => '#EAF3F0',
                '--muted' => 'rgba(234,243,240,.7)',
                '--line' => 'rgba(255,255,255,.12)',
                '--hue' => (string) $hh,
                '--acc' => "hsl({$hh},60%," . ($warm ? 56 : 64) . '%)',
                '--on' => '#0E1F1B',
                '--acc-t' => "hsl({$hh},32%,23%)",
                '--acc-m' => "hsl({$hh},26%,40%)",
                '--warn' => '#FF8D74',
                '--warn-t' => 'rgba(255,141,116,.14)',
                '--ok' => '#6FD3A0',
                '--ok-t' => 'rgba(111,211,160,.14)',
            ];
        }
        $tint = $mode === 'tint';
        $l = $warm ? ($tint ? 27 : 30) : ($tint ? 34 : 38);

        return [
            '--bg' => $tint ? "hsl({$hh},40%,88%)" : '#F4F8F7',
            '--card' => '#FFFFFF',
            '--ink' => '#17302C',
            '--muted' => $tint ? '#465955' : '#5A6E6A',
            '--line' => 'rgba(23,48,44,.13)',
            '--hue' => (string) $hh,
            '--acc' => "hsl({$hh},55%,{$l}%)",
            '--on' => '#FFFFFF',
            '--acc-t' => $tint ? "hsl({$hh},55%,96%)" : "hsl({$hh},48%,92%)",
            '--acc-m' => $tint ? "hsl({$hh},36%,66%)" : "hsl({$hh},40%,78%)",
            '--warn' => '#B4412F',
            '--warn-t' => '#FBEAE5',
            '--ok' => '#2E7D57',
            '--ok-t' => '#E3F2EA',
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
.cl{background:var(--bg);color:var(--ink)}
.cl .zone{justify-content:center}.cl .zone.top{justify-content:flex-start}
.title{font-family:var(--f-title);font-weight:600;font-size:8.2em;line-height:1.2;letter-spacing:-.01em;color:var(--ink)}
.title.xl{font-size:11.4em;line-height:1.14}
.sub{font-size:3.2em;line-height:1.56;color:var(--muted);margin-top:1em}
.label{font-family:var(--f-x);font-size:3.9em;line-height:1.38;color:var(--ink)}
.detail{font-size:2.9em;line-height:1.55;color:var(--muted);margin-top:.3em}
.serif{font-family:var(--f-title);font-weight:600}
.txt{min-width:0;flex:1}
.list{display:flex;flex-direction:column;gap:2.4em}.row{display:flex;align-items:flex-start;gap:2.2em}
.rule .row{padding-bottom:2em;border-bottom:2px solid var(--line)}.rule .row:last-child{border-bottom:0;padding-bottom:0}
.panel{background:var(--card);border:2px solid var(--line);border-radius:3.2em;padding:4em 4.4em}
.tile{background:var(--card);border:2px solid var(--line);border-radius:2.4em;padding:3.2em 3.4em;min-width:0}
.dot{flex:none;width:5.6em;height:5.6em;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--acc-t);color:var(--acc)}
.dot.fill{background:var(--acc);color:var(--on)}.dot.warn{background:var(--warn-t);color:var(--warn)}.dot.ok{background:var(--ok-t);color:var(--ok)}
.dot b{font-family:var(--f-title);font-weight:600;font-size:3.2em;line-height:1}
.dot svg:not(.lu){width:52%;height:52%}.dot svg:not(.lu) path{fill:none;stroke:currentColor;stroke-width:12;stroke-linecap:round;stroke-linejoin:round}
.pill{display:inline-block;border-radius:999px;padding:.5em 1.3em;background:var(--acc-t);color:var(--acc);color:color-mix(in srgb,var(--acc) 72%,var(--ink));font-family:var(--f-x)}
.cols{display:grid;gap:3em}
/* Ảnh tròn như soi qua kính lúp: vòng viền lệch màu nhấn phía sau. */
.lens{position:absolute;border-radius:50%}
.lens .ring{position:absolute;inset:0;border-radius:50%;border:4px solid var(--acc);transform:translate(26px,-18px)}
.lens .ph{position:absolute;inset:0;border-radius:50%;background:var(--acc-t)}
.side{position:absolute;left:1170px;top:80px;width:350px;height:740px}
.side .ring,.side .ph{position:absolute;inset:0;border-radius:175px 175px 36px 36px}
.side .ring{border:4px solid var(--acc);transform:translate(22px,-18px)}.side.corner .ring,.side.corner .ph{border-radius:28px}.side.corner .ring{transform:translate(16px,-12px)}.side .ph{background:var(--acc-t)}
CSS;
    }

    // ─── Tiện ích ──────────────────────────────────────────────────────────────

    private function hasp(array $d): bool
    {
        return ($d['photo'] ?? '') !== '';
    }

    protected function side_frame(): ?array
    {
        return [self::X0, self::X1, 1100];
    }

    /** Các dạng xếp hàng dọc: ảnh lớn ở ô vòm bên phải thay cho ảnh nhỏ cạnh tiêu đề. */
    public function tall_forms(): array
    {
        return ['contents', 'recipe', 'schedule', 'timeline', 'places'];
    }

    protected function wide_forms(): array
    {
        return ['steps'];
    }

    protected function corner_frame(): ?array
    {
        return [990, 260, 385];
    }

    /** Ảnh ngang bo góc, viền lệch, đặt cạnh tiêu đề. */
    protected function corner_photo(array $d): string
    {
        return '<div class="side corner" style="left:990px;top:52px;width:510px;height:300px"><span class="ring"></span><div class="ph"><img src="' . esc_attr($d['photo']) . '" alt=""></div></div>';
    }

    /** Ảnh dạng vòm, viền lệch như ống kính ở ảnh bìa. */
    protected function side_photo(array $d): string
    {
        return '<div class="side"><span class="ring"></span><div class="ph"><img src="' . esc_attr($d['photo']) . '" alt=""></div></div>';
    }

    /** Ảnh tròn đường kính $r px tại ($x, $y). */
    /** Ít mục thì chữ to hơn cho đầy khung (chữ tràn thì đoạn script co chữ tự thu nhỏ lại). */
    private function grow(int $n): string
    {
        $k = $n <= 3 ? 1.3 : ($n <= 4 ? 1.2 : ($n <= 6 ? 1.08 : 1));

        return 'font-size:' . $k . 'em';
    }

    private function lens(array $d, int $x, int $y, int $r): string
    {
        if (!$this->hasp($d)) {
            return '';
        }

        return '<div class="lens" style="left:' . $x . 'px;top:' . $y . 'px;width:' . $r . 'px;height:' . $r . 'px"><span class="ring"></span><div class="ph"><img src="' . esc_attr($d['photo']) . '" alt=""></div></div>';
    }

    private function head(array $d, int $w = self::X1 - self::X0, int $y = 60, int $h = 180, int $x = self::X0): string
    {
        return $this->zone($x, $y, $w, $h, $this->title($d), 'top');
    }

    private function icon(string $kind, string $class = ''): string
    {
        $paths = [
            'check' => '<path d="M18 54 L40 76 L84 26"/>',
            'cross' => '<path d="M26 26 L74 74"/><path d="M74 26 L26 74"/>',
            'plus' => '<path d="M50 18 L50 82"/><path d="M18 50 L82 50"/>',
            'minus' => '<path d="M18 50 L82 50"/>',
            'bang' => '<path d="M50 16 L50 60"/><path d="M50 82 L50 84"/>',
            'arrow' => '<path d="M16 50 L82 50"/><path d="M58 26 L84 50 L58 74"/>',
            'pin' => '<path d="M50 90 Q24 60 24 40 Q24 14 50 12 Q76 14 76 40 Q76 60 50 90 Z"/><path d="M50 32 L50 48"/>',
        ][$kind] ?? '';

        return '<span class="dot ' . $class . '"><svg viewBox="0 0 100 100">' . $paths . '</svg></span>';
    }

    /** Icon Lucide trong vòng tròn nhạt màu nhấn; không có icon hợp thì dùng $fallback. */
    private function badge(?string $name, string $fallback = '', string $style = ''): string
    {
        $svg = $this->lu($name, 'width:54%;height:54%', 1.9);

        return $svg !== '' ? '<span class="dot" style="' . $style . '">' . $svg . '</span>' : $fallback;
    }

    private function num(int $n, string $class = 'fill'): string
    {
        return '<span class="dot ' . $class . '"><b>' . $n . '</b></span>';
    }

    private function val(mixed $v): float
    {
        return $this->amount($v);
    }

    private function lr(array $d, string $key, string $default): array
    {
        $side = (array) ($d[$key] ?? []);

        return ['label' => (string) ($side['label'] ?? $default), 'items' => array_slice(array_values(array_filter((array) ($side['items'] ?? []), 'strlen')), 0, 5)];
    }

    private function grid(int $cols, string $inner, string $gap = '3em', string $extra = ''): string
    {
        return '<div class="cols" style="grid-template-columns:repeat(' . max(1, $cols) . ',minmax(0,1fr));gap:' . $gap . ';' . $extra . '">' . $inner . '</div>';
    }

    // ─── Mở đầu, tổng quan ─────────────────────────────────────────────────────

    public function cover(array $d): string
    {
        $p = $this->hasp($d);

        return $this->lens($d, 860, 140, 600)
            . $this->zone(self::X0, 80, $p ? 680 : 1160, 740, $this->title($d, 'xl') . $this->sub($d), $p ? '' : '');
    }

    public function takeaways(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        $items = $this->items($d, 6);
        foreach ($items as $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->icon('check') . $this->text($item) . '</div>';
        }

        return $this->lens($d, 1080, 260, 425)
            . $this->head($d)
            . $this->zone(self::X0, 250, $p ? 920 : 1360, 600, '<div style="' . $this->grow(count($items)) . '"><div class="panel"><div class="list rule" style="gap:2.2em">' . $rows . '</div></div></div>');
    }

    public function definition(array $d): string
    {
        $term = (string) (($d['term'] ?? '') ?: ($d['title'] ?? ''));
        $pills = '';
        foreach ($this->items($d, 4) as $item) {
            $pills .= '<span class="pill" style="font-size:3.4em">' . $this->e($item['label']) . '</span>';
        }

        return $this->zone(self::X0, 70, 1360, 760, '<div class="title" style="font-size:15em;line-height:1.12">' . $this->e($term) . '</div>'
            . '<div style="height:3em"></div>'
            . '<p style="font-family:var(--f-title);font-size:4.6em;line-height:1.48;max-width:24em">' . $this->e($d['sub'] ?? '') . '</p>'
            . ($pills !== '' ? '<div style="display:flex;flex-wrap:wrap;gap:1.6em;margin-top:4em">' . $pills . '</div>' : ''));
    }

    public function contents(array $d): string
    {
        $items = $this->items($d, 6);
        $tiles = '';
        foreach ($items as $i => $item) {
            $tiles .= '<div class="tile" style="display:flex;align-items:center;gap:2.4em' . ($this->place === '' ? '' : ';padding:1.2em 2.8em') . '">' . $this->num($i + 1, '') . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 300, 1360, 550, $this->grid(count($items) > 3 && $this->place === '' ? 2 : 1, $tiles, $this->place === '' ? '2.6em 3em' : '1.8em'));
    }

    // ─── Danh sách ─────────────────────────────────────────────────────────────

    public function topn(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->num($i + 1, $i ? '' : 'fill') . $this->text($item) . '</div>';
        }

        return $this->lens($d, 1020, 200, 460)
            . $this->head($d, $p ? 860 : 1360)
            . $this->zone(self::X0, 260, $p ? 820 : 1200, 590, '<div class="list rule" style="gap:2em">' . $rows . '</div>');
    }

    public function benefits(array $d): string
    {
        $items = $this->items($d, 6);
        $cols = count($items) === 3 ? 1 : (count($items) === 4 || count($items) <= 2 ? 2 : 3);
        $tiles = '';
        foreach ($items as $item) {
            $tiles .= '<div class="tile" style="display:flex;gap:2.4em;align-items:center">' . $this->badge($item['icon'] ?? '', $this->icon('plus', 'ok'), 'width:7.4em;height:7.4em') . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1360, 600, '<div style="font-size:1.14em">' . $this->grid($cols, $tiles, '2.8em', $cols > 1 ? 'grid-auto-rows:1fr;min-height:' . round(600 / 11.4, 1) . 'em' : '') . '</div>');
    }

    public function tips(array $d): string
    {
        $p = $this->hasp($d);
        $x = $p ? 680 : self::X0;
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row">' . $this->badge($item['icon'] ?? '', '<span class="dot" style="width:5em;height:5em"><span style="width:32%;height:32%;border-radius:50%;background:var(--acc)"></span></span>', 'width:5em;height:5em') . $this->text($item) . '</div>';
        }

        return $this->lens($d, 80, 170, 520)
            . $this->head($d, self::X1 - $x, 60, 180, $x)
            . $this->zone($x, 270, self::X1 - $x, 580, '<div class="list rule">' . $rows . '</div>');
    }

    public function checklist(array $d): string
    {
        $rows = '';
        $items = $this->items($d, 8);
        foreach ($items as $item) {
            $rows .= '<div class="row" style="align-items:center"><span style="flex:none;width:4.4em;height:4.4em;border-radius:1.2em;background:var(--acc);color:var(--on);display:flex;align-items:center;justify-content:center"><svg viewBox="0 0 100 100" style="width:60%;height:60%"><path d="M18 54 L40 76 L84 26" fill="none" stroke="currentColor" stroke-width="13" stroke-linecap="round" stroke-linejoin="round"/></svg></span>' . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1360, 600, '<div style="' . $this->grow(count($items)) . '"><div class="panel">' . $this->grid(2, $rows, '3em 5em') . '</div></div>');
    }

    public function types(array $d): string
    {
        $items = $this->items($d, 5);
        $cards = '';
        foreach ($items as $item) {
            $cards .= '<div style="background:var(--card);border:2px solid var(--line);border-radius:2.6em;overflow:hidden;min-width:0;display:grid;grid-template-rows:subgrid;grid-row:span 2;gap:0">'
                . '<div style="background:var(--acc-t);padding:2.8em 3em 2.4em">' . $this->lu($item['icon'] ?? '', 'width:6em;height:6em;color:var(--acc);margin-bottom:1.6em', 1.8) . '<div class="serif" style="font-size:5.6em;line-height:1.2;color:var(--acc)">' . $this->e($item['label']) . '</div></div>'
                . (($item['detail'] ?? '') !== '' ? '<div style="padding:2.6em 3em 3em"><div class="detail" style="margin:0;color:var(--ink);font-size:3.1em">' . $this->e($item['detail']) . '</div></div>' : '<div></div>') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1360, 570, $this->grid(count($items), $cards, '2.6em', 'align-items:stretch'));
    }

    // ─── Quy trình, thời gian ──────────────────────────────────────────────────

    /** Các bước nằm ngang trên một đường nối, số trong vòng tròn. */
    public function steps(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0;position:relative;padding-right:2em">'
                . '<span class="dot fill" style="width:10em;height:10em;position:relative;z-index:1;border:1.2em solid var(--bg);box-sizing:content-box;margin-left:-1.2em"><b style="font-size:5em">' . ($i + 1) . '</b></span>'
                . '<div style="margin-top:2.6em;font-size:1.2em">' . $this->text($item) . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 290, 1360, 570, '<div style="position:relative"><span style="position:absolute;left:5em;right:' . round(100 / $n) . '%;top:6.1em;height:4px;background:var(--acc-m)"></span>'
                . '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr))">' . $cells . '</div></div>');
    }

    public function flow(array $d): string
    {
        $items = $this->items($d, 5);
        // 5 bước: lề trong, khoảng cách và mũi tên gọn lại để chữ có chỗ.
        $many = count($items) >= 5;
        $out = '';
        foreach ($items as $i => $item) {
            if ($i > 0) {
                $out .= '<div style="flex:none;align-self:center' . ($many ? ';font-size:.72em' : '') . '">' . $this->icon('arrow', '') . '</div>';
            }
            $out .= '<div class="tile" style="flex:1;min-width:0;text-align:center;padding:' . ($many ? '3em 1.4em' : '3.4em 2.6em') . '"><div class="serif word" style="font-size:' . ($many ? '4.2em' : '4.8em') . ';line-height:1.24">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin-top:.8em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1360, 540, '<div style="display:flex;align-items:stretch;gap:' . ($many ? '1em' : '1.6em') . '">' . $out . '</div>');
    }

    /** Dòng thời gian dọc: mốc ở cột trái, chấm tròn trên đường dọc, nội dung bên phải. */
    public function timeline(array $d): string
    {
        $items = $this->items($d, 6);
        $rows = '';
        foreach ($items as $i => $item) {
            $rows .= '<div style="display:grid;grid-template-columns:22em 6em minmax(0,1fr);align-items:center;gap:0 2.4em">'
                . '<div class="serif" style="font-size:7.6em;line-height:1.1;text-align:right;color:var(--acc)">' . $this->e($item['value'] ?? '') . '</div>'
                . '<span style="justify-self:center;width:3.2em;height:3.2em;border-radius:50%;background:' . ($i === count($items) - 1 ? 'var(--acc)' : 'var(--card)') . ';border:5px solid var(--acc);position:relative;z-index:1"></span>'
                . '<div class="txt" style="display:flex;align-items:baseline;gap:1.8em;flex-wrap:wrap"><div class="label" style="font-size:4.8em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin:0;font-size:3.5em">' . $this->e($item['detail']) . '</div>' : '') . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1360, 590, '<div style="position:relative"><span style="position:absolute;left:calc(24.4em + 3em - 2px);top:2em;bottom:2em;width:4px;background:var(--acc-m)"></span><div class="list" style="gap:5em">' . $rows . '</div></div>');
    }

    public function schedule(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 7) as $item) {
            $rows .= '<div style="display:grid;grid-template-columns:19em minmax(0,1fr) minmax(0,1.1fr);align-items:center;gap:3.6em;padding:1.9em 0;border-bottom:2px solid var(--line)">'
                . '<span class="pill" style="font-size:3.4em;text-align:center;white-space:nowrap;min-width:4.6em">' . $this->e($item['value'] ?? '') . '</span>'
                . '<div class="label" style="font-size:4.6em">' . $this->e($item['label']) . '</div>'
                . '<div class="detail" style="margin:0;font-size:3.5em;color:var(--ink)">' . $this->e($item['detail'] ?? '') . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1360, 590, '<div class="panel" style="padding:2.4em 4.4em">' . $rows . '</div>');
    }

    public function recipe(array $d): string
    {
        $p = $this->hasp($d);
        $ing = '';
        foreach (array_slice(array_values(array_filter((array) ($d['ingredients'] ?? []), 'strlen')), 0, 8) as $line) {
            $ing .= '<div class="row" style="align-items:center;gap:1.6em"><span style="flex:none;width:1.4em;height:1.4em;border-radius:50%;background:var(--acc)"></span><div class="label" style="font-size:3.5em">' . $this->e($line) . '</div></div>';
        }
        $steps = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $steps .= '<div class="row" style="align-items:center">' . $this->num($i + 1, '') . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 270, 500, 580, '<div class="panel" style="background:var(--acc-t);border:0;padding:3.6em 3.6em"><div class="list" style="gap:1.8em">' . $ing . '</div></div>')
            . $this->zone(700, 270, 780, 580, '<div class="list" style="gap:2.4em">' . $steps . '</div>');
    }

    // ─── So sánh, ra quyết định ────────────────────────────────────────────────

    public function versus(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $rows = array_slice((array) ($d['rows'] ?? []), 0, 5);
        $card = function (int $k) use ($cols, $rows): string {
            $out = '';
            foreach ($rows as $row) {
                $row = array_values((array) $row);
                $out .= '<div style="padding:1.5em 0;border-top:2px solid var(--line)"><div class="detail" style="margin:0;font-size:3.2em">' . $this->e($row[0] ?? '') . '</div><div class="label" style="margin-top:.15em">' . $this->e($row[$k] ?? '') . '</div></div>';
            }

            return '<div class="panel" style="padding:3.4em 4em;min-width:0"><div class="serif" style="font-size:6.4em;line-height:1.16;margin-bottom:.6em;color:var(--acc)">' . $this->e($cols[$k - 1] ?? '') . '</div>' . $out . '</div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 250, 1360, 610, '<div style="position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6em">' . $card(1) . $card(2)
                . '<span class="dot fill" style="position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:9em;height:9em;border:1em solid var(--bg);box-sizing:content-box"><b style="font-size:3.8em;font-style:italic">vs</b></span></div>');
    }

    public function matrix(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $n = max(1, count($cols));
        $grid = 'display:grid;grid-template-columns:minmax(0,1.5fr) repeat(' . $n . ',minmax(0,1fr));gap:0 3em;align-items:center;padding:1.6em 3.4em';
        $cell = function ($value): string {
            $value = trim((string) $value);
            $low = mb_strtolower($value);
            if (in_array($low, ['✓', 'có', 'yes', 'x'], true)) {
                return $this->icon('check', 'ok');
            }
            if (in_array($low, ['✗', 'không', 'no', '-', '–', ''], true)) {
                return '<span class="dot" style="background:transparent;color:var(--acc-m)"><svg viewBox="0 0 100 100"><path d="M22 50 L78 50"/></svg></span>';
            }

            return '<div class="label">' . $this->e($value) . '</div>';
        };
        $out = '<div style="' . $grid . ';padding-top:0"><span></span>';
        foreach ($cols as $c) {
            $out .= '<div class="serif" style="font-size:5em;line-height:1.2;color:var(--acc)">' . $this->e($c) . '</div>';
        }
        $out .= '</div>';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 6) as $r => $row) {
            $row = array_values((array) $row);
            $out .= '<div style="' . $grid . ';border-radius:1.6em;background:' . ($r % 2 ? 'transparent' : 'var(--acc-t)') . '"><div class="label" style="font-family:var(--f-body)">' . $this->e($row[0] ?? '') . '</div>';
            for ($i = 1; $i <= $n; $i++) {
                $out .= '<div>' . $cell($row[$i] ?? '') . '</div>';
            }
            $out .= '</div>';
        }

        return $this->head($d) . $this->zone(self::X0, 250, 1360, 600, '<div class="panel" style="padding:3.4em 2em">' . $out . '</div>');
    }

    private function twocards(array $d, array $left, array $right, array $lstyle, array $rstyle): string
    {
        $card = function (array $side, array $st): string {
            [$tone, $tint, $mark] = $st;
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div class="row" style="align-items:center">' . $this->icon($mark, $tone) . '<div class="label">' . $this->e($line) . '</div></div>';
            }

            return '<div style="border-radius:3em;overflow:hidden;background:var(--card);border:2px solid var(--line);min-width:0;height:100%">'
                . '<div style="background:var(--' . $tint . ');padding:2.6em 4em"><div class="serif" style="font-size:6em;line-height:1.16;color:var(--' . $tone . ')">' . $this->e($side['label']) . '</div></div>'
                . '<div class="list" style="padding:3.4em 4em;gap:2.2em">' . $rows . '</div></div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 260, 1360, 600, $this->grid(2, $card($left, $lstyle) . $card($right, $rstyle), '4em', 'align-items:stretch'));
    }

    public function proscons(array $d): string
    {
        return $this->twocards($d, $this->lr($d, 'left', 'Ưu điểm'), $this->lr($d, 'right', 'Nhược điểm'), ['ok', 'ok-t', 'plus'], ['warn', 'warn-t', 'minus']);
    }

    public function dosdonts(array $d): string
    {
        return $this->twocards($d, $this->lr($d, 'left', 'Nên'), $right = $this->lr($d, 'right', 'Không nên'), ['ok', 'ok-t', 'check'], $this->is_dont($right['label']) ? ['warn', 'warn-t', 'cross'] : ['ok', 'ok-t', 'check']);
    }

    public function beforeafter(array $d): string
    {
        $card = function (array $side, bool $after): string {
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div class="row" style="align-items:flex-start"><span style="flex:none;width:1.6em;height:1.6em;border-radius:50%;margin-top:1.3em;background:' . ($after ? 'var(--acc)' : 'var(--acc-m)') . '"></span><div class="label" style="' . ($after ? '' : 'color:var(--muted);font-family:var(--f-body)') . '">' . $this->e($line) . '</div></div>';
            }

            return '<div class="panel" style="min-width:0;height:100%;' . ($after ? 'background:var(--acc-t);border-color:transparent' : '') . '"><div class="serif" style="font-size:7em;line-height:1.14;margin-bottom:.5em;color:' . ($after ? 'var(--acc)' : 'var(--muted)') . '">' . $this->e($side['label']) . '</div><div class="list" style="gap:2em">' . $rows . '</div></div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 260, 1360, 600, '<div style="position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6em;align-items:stretch">' . $card($this->lr($d, 'left', 'Trước'), false) . $card($this->lr($d, 'right', 'Sau'), true)
                . '<span style="position:absolute;left:50%;top:50%;transform:translate(-50%,-50%)">' . str_replace('class="dot fill"', 'class="dot fill" style="width:9em;height:9em;border:1em solid var(--bg);box-sizing:content-box"', $this->icon('arrow', 'fill')) . '</span></div>');
    }

    public function decision(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $gap = 40;
        $cw = (1360 - $gap * ($n - 1)) / $n;
        $paths = '';
        foreach ($items as $i => $item) {
            $x = round($i * ($cw + $gap) + $cw / 2);
            $paths .= '<path d="M680 0 C680 60 ' . $x . ' 40 ' . $x . ' 104"/>';
        }
        $cards = '';
        foreach ($items as $item) {
            $cards .= '<div class="tile" style="text-align:center"><div class="serif" style="font-size:5.4em;line-height:1.2;color:var(--acc)">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="color:var(--ink);margin-top:.6em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d, 1360, 50, 140)
            . '<svg viewBox="0 0 1360 110" style="position:absolute;left:' . self::X0 . 'px;top:370px;width:1360px;height:110px;overflow:visible"><g fill="none" stroke="var(--acc-m)" stroke-width="5" stroke-linecap="round">' . $paths . '</g></svg>'
            . $this->zone(330, 210, 940, 160, '<div style="background:var(--acc);color:var(--on);border-radius:999px;padding:2.4em 5em;text-align:center"><div class="label" style="color:var(--on);font-size:4.2em">' . $this->e($d['question'] ?? '') . '</div></div>')
            . $this->zone(self::X0, 480, 1360, 370, $this->grid($n, $cards, ($gap / 10) . 'em', 'align-items:start'), 'top');
    }

    // ─── Số liệu ───────────────────────────────────────────────────────────────

    /** Vòng tròn phần trăm (donut). */
    private function donut(float $pct, int $size, string $label = ''): string
    {
        $c = 2 * M_PI * 42;
        $on = round($c * max(0, min(100, $pct)) / 100, 1);

        return '<div style="position:relative;width:' . $size . 'px;height:' . $size . 'px">'
            . '<svg viewBox="0 0 100 100" style="width:100%;height:100%;transform:rotate(-90deg)"><circle cx="50" cy="50" r="42" fill="none" stroke="var(--acc-t)" stroke-width="12"/>'
            . '<circle cx="50" cy="50" r="42" fill="none" stroke="var(--acc)" stroke-width="12" stroke-linecap="round" stroke-dasharray="' . $on . ' ' . round($c, 1) . '"/></svg>'
            . ($label !== '' ? '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center">' . $label . '</div>' : '') . '</div>';
    }

    public function bigstat(array $d): string
    {
        $p = $this->hasp($d);
        $unit = trim((string) ($d['unit'] ?? ''));
        $v = $this->val($d['value'] ?? '');
        $pct = $unit === '%' && $v > 0 && $v <= 100;
        $number = '<span class="serif num" style="font-size:' . ($pct ? ($p ? '13.4em' : '19em') : '24em') . ';line-height:1;color:var(--acc)">' . $this->e($d['value'] ?? '') . '<span style="font-size:.4em">' . $this->e($unit) . '</span></span>';
        $text = '<p class="title" style="font-size:6em;line-height:1.3">' . $this->e($d['label'] ?? '') . '</p>'
            . (($d['source'] ?? '') !== '' ? '<p class="detail" style="margin-top:1.4em">' . $this->e($d['source']) . '</p>' : '');
        if ($pct) {
            // Có ảnh: vòng số ở trên, chữ ngay dưới, ảnh tròn lớn bên phải.
            return $p
                ? $this->lens($d, 930, 165, 560) . '<div style="position:absolute;left:' . self::X0 . 'px;top:70px">' . $this->donut($v, 450, $number) . '</div>'
                    . $this->zone(self::X0, 555, 760, 290, $text, 'top')
                : '<div style="position:absolute;left:' . self::X0 . 'px;top:130px">' . $this->donut($v, 640, $number) . '</div>' . $this->zone(840, 90, 640, 720, $text);
        }

        return $this->lens($d, 1000, 180, 540)
            . $this->zone(self::X0, 90, $p ? 820 : 1260, 720, '<div>' . $number . '</div>' . $text);
    }

    public function stats(array $d): string
    {
        $items = $this->items($d, 4);
        $tiles = '';
        $size = round(10 * $this->stat_scale($items), 1);
        foreach ($items as $item) {
            $value = (string) ($item['value'] ?? '');
            $v = $this->val($value);
            $big = '<div class="serif num" style="font-size:' . $size . 'em;line-height:1.1;color:var(--acc);white-space:nowrap">' . $this->e($value) . '</div>';
            if (str_ends_with(trim($value), '%') && $v > 0 && $v <= 100) {
                $big = $this->donut($v, 170, '<span class="serif num" style="font-size:4.8em;color:var(--acc)">' . $this->e($value) . '</span>');
            }
            $tiles .= '<div class="tile" style="text-align:center;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:4em 3em">' . $this->badge($item['icon'] ?? '', '', 'margin-bottom:2em') . $big
                . '<div style="font-size:.82em;margin-top:1em"><div class="label">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1360, 560, $this->grid(count($items), $tiles, '3em', 'align-items:stretch'));
    }

    /** Biểu đồ cột đứng bo tròn đầu, cột lớn nhất màu nhấn. */
    public function chart(array $d): string
    {
        $items = $this->items($d, 7);
        $vals = array_map(fn($i) => $this->val($i['value'] ?? 0), $items);
        $max = max(1, ...($vals ?: [1]));
        $cols = '';
        foreach ($items as $i => $item) {
            $top = $vals[$i] >= $max;
            $cols .= '<div style="min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%">'
                . '<div class="serif" style="font-size:5em;line-height:1.2;color:' . ($top ? 'var(--acc)' : 'var(--ink)') . '">' . $this->e($this->with_unit($item['value'] ?? '', $d['unit'] ?? '')) . '</div>'
                . '<div style="width:62%;height:' . round(max(3, $vals[$i] / $max * 100) * 0.3, 1) . 'em;border-radius:1.6em 1.6em 0 0;margin-top:1em;background:' . ($top ? 'var(--acc)' : 'var(--acc-m)') . '"></div></div>';
        }
        $labels = '';
        foreach ($items as $item) {
            $labels .= '<div class="label" style="text-align:center;font-size:3.4em">' . $this->e($item['label']) . '</div>';
        }
        $n = max(1, count($items));

        return $this->head($d)
            . $this->zone(self::X0, 250, 1360, 600, '<div class="panel" style="padding:3.6em 4em 3em"><div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:2em;height:38em;border-bottom:4px solid var(--ink)">' . $cols . '</div>'
                . '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:2em;margin-top:1.4em">' . $labels . '</div></div>');
    }

    public function pricetable(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->text($item) . '<span class="pill serif" style="font-size:4.4em;flex:none;padding:.3em 1em">' . $this->e($item['value'] ?? '') . '</span></div>';
        }

        return $this->lens($d, 1080, 270, 425)
            . $this->head($d, 1360)
            . $this->zone(self::X0, 250, $p ? 920 : 1200, 600, '<div class="panel" style="padding:3.4em 4em"><div class="list rule" style="gap:1.8em">' . $rows . '</div></div>');
    }

    // ─── Hiểu đúng, cảnh báo ───────────────────────────────────────────────────

    /** Mỗi cặp lầm tưởng / sự thật là một thẻ: lầm tưởng nhỏ phía trên, sự thật đậm phía dưới. */
    public function myths(array $d): string
    {
        $pairs = array_slice((array) ($d['pairs'] ?? []), 0, 4);
        $myth = (string) ($d['left']['label'] ?? 'Lầm tưởng');
        $fact = (string) ($d['right']['label'] ?? 'Sự thật');
        $cards = '';
        foreach ($pairs as $pair) {
            $pair = array_values((array) $pair);
            $cards .= '<div style="border-radius:2.6em;overflow:hidden;border:2px solid var(--line);background:var(--card);min-width:0;display:flex;flex-direction:column">'
                . '<div style="padding:2.8em 3.2em;background:var(--warn-t)"><div class="row" style="align-items:center;gap:1.4em;margin-bottom:1em">' . str_replace('class="dot warn"', 'class="dot warn" style="width:4em;height:4em;background:var(--card)"', $this->icon('cross', 'warn')) . '<span class="label" style="color:var(--warn);font-size:3.2em">' . $this->e($myth) . '</span></div>'
                . '<div class="label" style="font-family:var(--f-body);color:var(--muted);font-size:3.6em">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<div style="padding:2.8em 3.2em;flex:1"><div class="row" style="align-items:center;gap:1.4em;margin-bottom:1em">' . str_replace('class="dot ok"', 'class="dot ok" style="width:4em;height:4em"', $this->icon('check', 'ok')) . '<span class="label" style="color:var(--ok);font-size:3.2em">' . $this->e($fact) . '</span></div>'
                . '<div class="label" style="font-size:4em">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1360, 600, $this->grid(max(1, count($pairs)), $cards, '3em', 'align-items:stretch'));
    }

    public function warning(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row" style="align-items:center">' . str_replace('class="dot warn"', 'class="dot warn" style="background:var(--card)"', $this->icon('bang', 'warn')) . $this->text($item) . '</div>';
        }

        return $this->lens($d, 1080, 240, 425)
            . $this->zone(self::X0, 50, $p ? 920 : 1360, 800, '<div class="panel" style="background:var(--warn-t);border:0;padding:4em 5em">'
                . '<div class="title" style="font-size:7em;color:var(--warn);margin-bottom:.6em">' . $this->e($d['title'] ?? '') . '</div><div class="list" style="gap:2.2em">' . $rows . '</div></div>');
    }

    /** Ảnh tròn ở giữa, các dấu hiệu xếp quanh như chú thích trên ảnh chụp chẩn đoán. */
    public function signs(array $d): string
    {
        if (!$this->hasp($d)) {
            return $this->tips($d);
        }
        $items = $this->items($d, 6);
        $half = (int) ceil(count($items) / 2);
        $side = function (array $list, bool $left): string {
            $out = '';
            foreach ($list as $i => $item) {
                $shift = count($list) === 3 && $i === 1 ? ($left ? '-4em' : '4em') : '0';
                $out .= '<div class="tile" style="padding:2.2em 2.8em;text-align:' . ($left ? 'right' : 'left') . ';transform:translateX(' . $shift . ')">' . $this->text($item) . '</div>';
            }

            return '<div class="list" style="gap:2.6em">' . $out . '</div>';
        };

        return $this->lens($d, 570, 260, 460)
            . $this->head($d, 1360, 50, 150)
            . $this->zone(self::X0, 220, 440, 640, $side(array_slice($items, 0, $half), true))
            . $this->zone(1040, 220, 440, 640, $side(array_slice($items, $half), false));
    }

    public function causes(array $d): string
    {
        $pills = '';
        foreach ($this->items($d, 5) as $item) {
            $pills .= '<div style="background:var(--card);border:2px solid var(--line);border-radius:999px;padding:1.6em 3.4em"><div class="label">' . $this->e($item['label']) . '</div></div>';
        }
        $result = '<div class="panel" style="background:var(--warn-t);border:0;padding:4.4em 4.4em">'
            . '<div class="title" style="font-size:6.6em;line-height:1.22;color:var(--warn)">' . $this->e($d['label'] ?? '') . '</div>'
            . (($d['sub'] ?? '') !== '' ? '<div class="detail" style="font-size:3.2em;margin-top:1em;color:var(--ink)">' . $this->e($d['sub']) . '</div>' : '') . '</div>';
        $curves = '';
        foreach ([60, 190, 320, 450] as $y) {
            $curves .= '<path d="M0 ' . $y . ' C70 ' . $y . ' 70 260 150 260"/>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 720, 600, '<div class="list" style="gap:2em">' . $pills . '</div>')
            . '<svg viewBox="0 0 160 520" style="position:absolute;left:850px;top:290px;width:160px;height:520px;overflow:visible"><g fill="none" stroke="var(--acc-m)" stroke-width="5">' . $curves . '<path d="M150 260 L176 260"/><path d="M164 246 L180 260 L164 274" stroke-linejoin="round"/></g></svg>'
            . $this->zone(1040, 250, 440, 600, $result);
    }

    public function mistakes(array $d): string
    {
        $rows = '';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 4) as $pair) {
            $pair = array_values((array) $pair);
            $rows .= '<div class="tile" style="display:grid;grid-template-columns:minmax(0,1fr) 6em minmax(0,1fr);align-items:center;gap:2.4em;padding:2.2em 3.4em">'
                . '<div class="row" style="align-items:center">' . $this->icon('cross', 'warn') . '<div class="label" style="font-family:var(--f-body);color:var(--muted)">' . $this->e($pair[0] ?? '') . '</div></div>'
                . $this->icon('arrow', '')
                . '<div class="row" style="align-items:center">' . $this->icon('check', 'ok') . '<div class="label">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->head($d) . $this->zone(self::X0, 250, 1360, 600, '<div class="list" style="gap:2em">' . $rows . '</div>');
    }

    // ─── Tiếng nói, hỏi đáp ────────────────────────────────────────────────────

    /** Tên người nói thành chữ cái đầu trong vòng tròn (bỏ học hàm như BS., ThS.). */
    private function initial(string $name): string
    {
        $name = trim(preg_replace('/^((BS|ThS|TS|PGS|GS|CKI|CKII|DS|ĐD|Chị|Anh|Cô|Chú|Bác|Ông|Bà)\.?\s+)+/iu', '', $name) ?? $name);
        $parts = preg_split('/\s+/u', $name) ?: [''];

        return mb_strtoupper(mb_substr((string) end($parts), 0, 1));
    }

    public function quote(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $by = (string) ($q['by'] ?? '');

        return $this->zone(self::X0 + 60, 80, 1240, 740, '<div class="panel" style="padding:6em 7em 5.4em;position:relative">'
            . '<div class="serif" style="font-size:20em;line-height:1;height:.5em;margin-left:-.04em;color:var(--acc)">“</div>'
            . '<p class="title" style="font-size:7em;line-height:1.36;font-weight:500">' . $this->e($q['text'] ?? '') . '</p>'
            . ($by !== '' ? '<div class="row" style="align-items:center;margin-top:3.4em"><div class="txt"><div class="label">' . $this->e($by) . '</div>'
                . (($q['role'] ?? '') !== '' ? '<div class="detail" style="margin:0">' . $this->e($q['role']) . '</div>' : '') . '</div></div>' : '') . '</div>');
    }

    public function faq(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 4) as $i => $item) {
            $rows .= '<div class="tile" style="padding:2.6em 3.6em' . ($i === 0 ? ';border-color:var(--acc)' : '') . '"><div class="row" style="align-items:center"><span class="dot' . ($i === 0 ? ' fill' : '') . '">' . ($this->lu($item['icon'] ?? '', 'width:54%;height:54%', 2) ?: '<b style="font-size:4.8em;font-weight:700">?</b>') . '</span><div class="label">' . $this->e($item['label']) . '</div></div>'
                . (($item['detail'] ?? '') !== '' ? '<div style="margin:1em 0 0 7.8em"><div class="detail" style="margin:0;color:var(--ink);font-size:3em">' . $this->e($item['detail']) . '</div></div>' : '') . '</div>';
        }

        return $this->head($d) . $this->zone(self::X0, 250, 1360, 600, '<div class="list" style="gap:2em">' . $rows . '</div>');
    }

    public function review(array $d): string
    {
        $p = $this->hasp($d);
        $q = (array) ($d['quote'] ?? []);
        $rating = (int) round(max(0, min(5, (float) ($d['rating'] ?? 0))));
        $stars = '';
        for ($i = 1; $i <= 5 && $rating > 0; $i++) {
            $stars .= '<svg viewBox="0 0 100 100" style="width:5.4em;height:5.4em"><path d="M50 8 L62 38 L94 40 L69 60 L78 92 L50 74 L22 92 L31 60 L6 40 L38 38 Z" fill="' . ($i <= $rating ? 'var(--acc)' : 'var(--acc-t)') . '" stroke-linejoin="round"/></svg>';
        }
        $by = trim(($q['by'] ?? '') . (($q['role'] ?? '') !== '' ? ', ' . $q['role'] : ''));

        return $this->lens($d, 110, 170, 540)
            . $this->zone($p ? 740 : 260, 80, $p ? 740 : 1080, 740, '<div class="panel" style="padding:5em 5.4em">'
                . ($stars !== '' ? '<div style="display:flex;gap:.6em;margin-bottom:2.6em">' . $stars . '</div>' : '')
                . '<p class="title" style="font-size:5.8em;line-height:1.38;font-weight:500">' . $this->e($q['text'] ?? '') . '</p>'
                . ($by !== '' ? '<p class="label" style="margin-top:1.6em;color:var(--acc)">' . $this->e($by) . '</p>' : '') . '</div>');
    }

    // ─── Kết bài, tra cứu ──────────────────────────────────────────────────────

    public function conclusion(array $d): string
    {
        $items = $this->items($d, 3);
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div class="row" style="align-items:center">' . $this->icon('check', 'fill') . $this->text($item) . '</div>';
        }

        return $this->zone(self::X0, 70, 1360, 760, '<div class="panel" style="background:var(--acc-t);border:0;padding:5em 6em">'
            . '<div class="label" style="color:color-mix(in srgb,var(--acc) 60%,var(--ink));font-size:4em">' . $this->e($d['title'] ?? '') . '</div>'
            . '<p class="title" style="font-size:8em;line-height:1.28;margin-top:.4em">' . $this->e($d['sub'] ?? '') . '</p>'
            . ($cells !== '' ? '<div style="margin-top:4em;padding-top:3.4em;border-top:2px solid var(--acc-m)">' . $this->grid(count($items), $cells, '3em') . '</div>' : '') . '</div>');
    }

    public function cta(array $d): string
    {
        $p = $this->hasp($d);

        return $this->lens($d, 920, 150, 560)
            . $this->zone(self::X0, 80, $p ? 720 : 1160, 740, $this->title($d) . $this->sub($d)
                . (($d['action'] ?? '') !== '' ? '<div style="display:inline-block;margin-top:3.6em;background:var(--acc);border-radius:999px;padding:2.2em 4.4em"><span class="label" style="color:var(--on);font-size:4.4em">' . $this->e($d['action']) . '</span></div>' : '')
                . (($d['contact'] ?? '') !== '' ? '<p class="serif" style="font-size:5.4em;margin-top:1.2em;color:var(--acc)">' . $this->e($d['contact']) . '</p>' : ''));
    }

    public function cheatsheet(array $d): string
    {
        $items = $this->items($d, 12);
        $cols = count($items) > 8 ? 4 : (count($items) > 4 ? 3 : 2);
        $tiles = '';
        foreach ($items as $item) {
            $tiles .= '<div class="tile" style="padding:2.8em 3.6em;display:flex;flex-direction:column;justify-content:center;gap:.8em"><span class="serif" style="font-size:7.6em;line-height:1.1;color:var(--acc)">' . $this->e($item['value'] ?? '') . '</span>'
                . '<span class="detail" style="margin:0;color:var(--ink);font-size:3.5em">' . $this->e($item['label']) . '</span></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1360, 600, $this->grid($cols, $tiles, '2.8em', 'grid-auto-rows:1fr;min-height:60em'));
    }

    /** Lịch trình dọc: ghim ở mỗi điểm, đường chấm nối, khu vực bên phải. */
    public function places(array $d): string
    {
        $items = $this->items($d, 6);
        $rows = '';
        foreach ($items as $i => $item) {
            $rows .= '<div class="row" style="align-items:center;position:relative">' . $this->icon('pin', $i === 0 ? 'fill' : '')
                . '<div class="txt"><div class="serif" style="font-size:5.8em;line-height:1.2">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin:.2em 0 0;font-size:3.4em">' . $this->e($item['detail']) . '</div>' : '') . '</div>'
                . (($item['value'] ?? '') !== '' ? '<span class="pill" style="font-size:3.4em;flex:none">' . $this->e($item['value']) . '</span>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1360, 600, '<div style="position:relative"><span style="position:absolute;left:2.6em;top:3em;bottom:3em;border-left:4px dashed var(--acc-m)"></span><div class="list" style="gap:3.2em">' . $rows . '</div></div>');
    }
}
