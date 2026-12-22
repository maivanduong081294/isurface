<?php

/**
 * Catalog "Số liệu": trang báo cáo phân tích. Nền trắng lạnh có lưới biểu đồ rất mờ, chữ xanh mực,
 * con số khổng lồ dạng chữ hẹp (Barlow Condensed) là điểm nhớ duy nhất.
 *
 * Màu chỉ dành cho dữ liệu: thanh, con số, hạng nhất, mốc thời gian. Màu dữ liệu lấy theo ảnh của bài
 * (ảnh xám thì xanh lam); đỏ và xanh lá chỉ dùng cho sai / đúng. Ảnh cắt tràn mép như ảnh báo cáo,
 * không bo góc, không đổ bóng. Số liệu vẽ thành biểu đồ thật (waffle 100 ô, thanh ngang, tuyến đường).
 */
class SPG_Blog_Catalog_Figures extends SPG_Blog_Catalog
{
    private const X0 = 110;
    private const X1 = 1490;

    public function fonts(): array
    {
        return ['title' => 'BarlowCondensed-Bold', 'body' => 'Inter', 'extra' => 'BarlowCondensed-SemiBold'];
    }

    public function stage_class(): string
    {
        return 'dt';
    }

    public function brand_vars(): array
    {
        return ['bg' => '--bg', 'ink' => '--ink', 'muted' => '--muted', 'accent' => '--data'];
    }

    public function modes(): array
    {
        return ['light', 'tint', 'dark'];
    }

    /** light: trắng lạnh. tint: nền pha màu ảnh, thẻ trắng. dark: xanh đêm pha màu ảnh, số liệu sáng. */
    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        $hh = $s < 0.18 ? 205 : (int) round($h);
        // Vàng, xanh lá sáng tự nhiên: hạ độ sáng để chữ số màu vẫn đọc rõ trên nền sáng.
        $warm = $hh >= 38 && $hh <= 170;
        if ($mode === 'dark') {
            return [
                '--bg' => "hsl({$hh},40%,11%)",
                '--card' => "hsl({$hh},34%,16%)",
                '--shade' => 'rgba(255,255,255,.05)',
                '--grid' => 'rgba(255,255,255,.05)',
                '--line' => 'rgba(255,255,255,.16)',
                '--ink' => '#EEF2F6',
                '--muted' => 'rgba(238,242,246,.68)',
                '--hue' => (string) $hh,
                '--data' => "hsl({$hh},80%," . ($warm ? 56 : 64) . '%)',
                '--on' => '#0B1420',
                '--soft' => "hsl({$hh},26%,36%)",
                '--tint' => "hsl({$hh},36%,18%)",
                '--neg' => '#FF7E68',
                '--pos' => '#62D59C',
            ];
        }
        $tint = $mode === 'tint';
        $l = $warm ? ($tint ? 29 : 33) : ($tint ? 38 : 43);

        return [
            '--bg' => $tint ? "hsl({$hh},44%,86%)" : '#F6F8FA',
            '--card' => '#FFFFFF',
            '--shade' => $tint ? 'rgba(255,255,255,.55)' : 'rgba(15,27,45,.05)',
            '--grid' => $tint ? 'rgba(15,27,45,.06)' : 'rgba(15,27,45,.045)',
            '--line' => $tint ? 'rgba(15,27,45,.16)' : 'rgba(15,27,45,.14)',
            '--ink' => '#0F1B2D',
            '--muted' => $tint ? '#465165' : '#566174',
            '--hue' => (string) $hh,
            '--data' => "hsl({$hh},72%,{$l}%)",
            '--on' => '#FFFFFF',
            '--soft' => $tint ? "hsl({$hh},34%,70%)" : "hsl({$hh},40%,76%)",
            '--tint' => $tint ? '#FFFFFF' : "hsl({$hh},62%,93%)",
            '--neg' => '#C2412D',
            '--pos' => '#1F7A4A',
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
.dt{background-color:var(--bg);background-image:linear-gradient(var(--grid) 2px,transparent 2px),linear-gradient(90deg,var(--grid) 2px,transparent 2px);background-size:100px 100px;background-position:10px 10px;color:var(--ink)}
.dt .zone{justify-content:center}.dt .zone.top{justify-content:flex-start}
.title{font-family:var(--f-title);font-weight:700;font-size:9.2em;line-height:1.14;color:var(--ink)}
.title.xl{font-size:13em;line-height:1.1}
.sub{font-weight:500;font-size:3.1em;line-height:1.52;color:var(--muted);margin-top:1em}
.label{font-weight:600;font-size:4.2em;line-height:1.34;color:var(--ink)}
.detail{font-weight:400;font-size:3em;line-height:1.5;color:var(--muted);margin-top:.3em}
.cond{font-family:var(--f-title);font-weight:700}
.num{font-family:var(--f-title);font-weight:700;line-height:1.06;color:var(--data);font-variant-numeric:tabular-nums;white-space:nowrap}
.num small{font-size:.42em;margin-left:.12em;font-weight:700}
.txt{min-width:0;flex:1}
.list{display:flex;flex-direction:column;gap:2.2em}.row{display:flex;align-items:flex-start;gap:2.2em}
.rule .row{padding-bottom:2em;border-bottom:2px solid var(--line)}.rule .row:last-child{border-bottom:0;padding-bottom:0}
.sq{flex:none;width:1.6em;height:1.6em;background:var(--data);margin-top:1.4em}
.dash{flex:none;width:2.8em;height:.7em;background:var(--data);margin-top:2.5em}
.box{flex:none;width:5em;height:5em;display:flex;align-items:center;justify-content:center;background:var(--data);color:var(--on)}
.box b{font-family:var(--f-title);font-weight:700;font-size:3.6em;line-height:1}
.ic{flex:none;width:4.4em;height:4.4em;margin-top:.2em;overflow:visible}.ic path{fill:none;stroke:currentColor;stroke-linecap:square;stroke-linejoin:miter}
.pos{color:var(--pos)}.neg{color:var(--neg)}.dc{color:var(--data)}.mu{color:var(--muted)}
.cols{display:grid;gap:3em 5em}
.ph{position:absolute;overflow:hidden;background:#dfe4ea}
.bar{height:100%;background:var(--data)}
CSS;
    }

    // ─── Tiện ích ──────────────────────────────────────────────────────────────

    /** Mép ảnh là hình biểu đồ. */
    protected function edges(): array
    {
        return ['chart', 'waves', 'swell'];
    }

    private function hasp(array $d): bool
    {
        return ($d['photo'] ?? '') !== '';
    }

    protected function side_frame(): ?array
    {
        return [self::X0, self::X1, 1080];
    }

    protected function corner_frame(): ?array
    {
        return [1040, 260, 390];
    }

    /** Ảnh tràn góc trên phải, vạch màu số liệu dưới chân ảnh. */
    protected function corner_photo(array $d): string
    {
        return $this->pic($d, 1040, 0, 560, 328);
    }

    /** Ảnh tràn mép phải, có vạch màu số liệu ngăn với phần chữ như ảnh bìa. */
    protected function side_photo(array $d): string
    {
        return $this->pic($d, 1140, 0, 460);
    }

    /** Ảnh cắt tràn: $h = 0 là cao hết khung (theo cả khung khác tỉ lệ 16:9). */
    private function pic(array $d, int $x, int $y, int $w, int $h = 0): string
    {
        if (!$this->hasp($d)) {
            return '';
        }
        $rect = [$x, $y, $w, $h ?: 900];
        $kind = $this->edge_kind($d, $rect);
        if ($kind !== '') {
            return $this->edge_photo($d, $rect, $kind, 'var(--data)');
        }
        $box = $h > 0 ? 'top:' . $y . 'px;height:' . $h . 'px' : 'top:0;bottom:0';

        return '<div class="ph" style="left:' . $x . 'px;width:' . $w . 'px;' . $box . '"><img src="' . esc_attr($d['photo']) . '" alt=""></div>';
    }

    private function head(array $d, int $w = self::X1 - self::X0, int $y = 64, int $h = 170): string
    {
        return $this->zone(self::X0, $y, $w, $h, $this->title($d), 'top');
    }

    private function icon(string $kind, string $class = ''): string
    {
        $paths = [
            'check' => '<path d="M14 52 L40 76 L88 22"/>',
            'cross' => '<path d="M22 22 L78 78"/><path d="M78 22 L22 78"/>',
            'plus' => '<path d="M50 14 L50 86"/><path d="M14 50 L86 50"/>',
            'minus' => '<path d="M14 50 L86 50"/>',
        ][$kind] ?? '';

        return '<svg class="ic ' . $class . '" viewBox="0 0 100 100"><g stroke-width="12">' . $paths . '</g></svg>';
    }

    private function arrow(int $w, string $style = ''): string
    {
        return '<svg viewBox="0 0 ' . $w . ' 40" style="width:' . $w . 'px;height:40px;overflow:visible;' . $style . '"><g fill="none" stroke="currentColor" stroke-width="5"><path d="M0 20 L' . ($w - 6) . ' 20"/><path d="M' . ($w - 22) . ' 6 L' . ($w - 4) . ' 20 L' . ($w - 22) . ' 34"/></g></svg>';
    }

    private function val(mixed $v): float
    {
        return $this->amount($v);
    }

    /** Tách phần số và đơn vị để vẽ đơn vị nhỏ hơn: "25 tỷ USD" → 25 <small>tỷ USD</small>. */
    private function figure(string $value, string $unit = ''): string
    {
        $value = trim($value);
        if (preg_match('/^([+\-−]?[\d.,]+(?:\s*[-–]\s*[\d.,]+)?)\s*(.*)$/u', $value, $m)) {
            [$n, $rest] = [$m[1], trim($m[2] . ' ' . $unit)];
        } else {
            [$n, $rest] = [$value, trim($unit)];
        }
        $tight = $rest === '%' || $rest === '+';

        return $this->e($n) . ($rest !== '' ? '<small' . ($tight ? ' style="margin-left:0"' : '') . '>' . $this->e($rest) . '</small>' : '');
    }

    private function lr(array $d, string $key, string $default): array
    {
        $side = (array) ($d[$key] ?? []);

        return ['label' => (string) ($side['label'] ?? $default), 'items' => array_slice(array_values(array_filter((array) ($side['items'] ?? []), 'strlen')), 0, 5)];
    }

    // ─── Mở đầu, tổng quan ─────────────────────────────────────────────────────

    public function cover(array $d): string
    {
        $p = $this->hasp($d);

        return $this->pic($d, 900, 0, 700)
            . $this->zone(self::X0, 80, $p ? 700 : 1200, 740, $this->title($d, 'xl') . $this->sub($d), 'mid');
    }

    public function takeaways(array $d): string
    {
        $p = $this->hasp($d);
        $items = $this->items($d, 6);
        $rows = '';
        foreach ($items as $item) {
            $rows .= '<div class="row"><span class="sq"></span>' . $this->text($item) . '</div>';
        }
        $wrap = !$p && count($items) > 3 ? '<div class="cols rule" style="grid-template-columns:repeat(2,minmax(0,1fr))">' : '<div class="list rule">';

        return $this->pic($d, 1050, 0, 550)
            . $this->head($d, $p ? 860 : 1380)
            . $this->zone(self::X0, 280, $p ? 860 : 1380, 560, $wrap . $rows . '</div>');
    }

    public function definition(array $d): string
    {
        $term = (string) (($d['term'] ?? '') ?: ($d['title'] ?? ''));
        $items = $this->items($d, 3);
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div style="border-top:8px solid var(--data);padding-top:1.6em;min-width:0">' . $this->text($item) . '</div>';
        }

        return $this->zone(self::X0, 60, 1380, 290, '<div class="num" style="font-size:20em;color:var(--ink);white-space:normal;line-height:1.08">' . $this->e($term) . '</div>')
            . $this->zone(self::X0, 380, 1180, 240, '<p style="font-weight:500;font-size:3.6em;line-height:1.52">' . $this->e($d['sub'] ?? '') . '</p>')
            . ($cells !== '' ? $this->zone(self::X0, 660, 1380, 190, '<div class="cols" style="grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr));gap:4em">' . $cells . '</div>') : '');
    }

    public function contents(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $i => $item) {
            $rows .= '<div class="row" style="align-items:baseline"><span class="num" style="font-size:6.4em;width:1.4em;flex:none">' . ($i + 1) . '</span>' . $this->text($item) . '</div>';
        }

        return $this->pic($d, 1050, 0, 550)
            . $this->head($d, $p ? 860 : 1380)
            . $this->zone(self::X0, 270, $p ? 860 : 1100, 580, '<div class="list rule" style="gap:1.6em">' . $rows . '</div>');
    }

    // ─── Danh sách ─────────────────────────────────────────────────────────────

    public function topn(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $rows .= '<div class="row" style="align-items:center"><span class="num" style="font-size:9em;width:1em;flex:none;text-align:center;' . ($i ? 'color:var(--muted)' : '') . '">' . ($i + 1) . '</span>' . $this->text($item) . '</div>';
        }

        return $this->pic($d, 1050, 0, 550)
            . $this->head($d, $p ? 860 : 1380)
            . $this->zone(self::X0, 270, $p ? 860 : 1200, 580, '<div class="list rule" style="gap:1.6em">' . $rows . '</div>');
    }

    public function benefits(array $d): string
    {
        $items = $this->items($d, 6);
        $cols = count($items) === 4 || count($items) <= 2 ? 2 : 3;
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div style="border-top:8px solid var(--data);padding-top:2.4em;min-width:0">' . $this->lu($item['icon'] ?? '', 'width:6.4em;height:6.4em;color:var(--data);margin-bottom:1.6em', 2.2, 'square') . '<div class="label" style="font-size:4.4em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 290, 1380, 560, '<div class="cols" style="grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:6em 7em">' . $cells . '</div>');
    }

    public function tips(array $d): string
    {
        $x = $this->hasp($d) ? 660 : self::X0;
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $mark = $this->lu($item['icon'] ?? '', 'width:5em;height:5em;color:var(--data);margin-top:.4em', 2.2, 'square') ?: '<span class="dash"></span>';
            $rows .= '<div class="row">' . $mark . $this->text($item) . '</div>';
        }

        return $this->pic($d, 0, 0, 560)
            . $this->zone($x, 64, self::X1 - $x, 170, $this->title($d), 'top')
            . $this->zone($x, 280, self::X1 - $x, 570, '<div class="list rule">' . $rows . '</div>');
    }

    public function checklist(array $d): string
    {
        $rows = '';
        $items = $this->items($d, 8);
        foreach ($items as $item) {
            $rows .= '<div class="row" style="align-items:center;padding-bottom:1.6em;border-bottom:2px solid var(--line)"><span style="flex:none;width:4.2em;height:4.2em;border:4px solid var(--ink);display:flex;align-items:center;justify-content:center">'
                . '<svg class="ic dc" viewBox="0 0 100 100" style="width:2.8em;height:2.8em;margin:0"><g stroke-width="14"><path d="M12 52 L40 78 L90 20"/></g></svg></span>' . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1380, 570, '<div class="cols" style="grid-template-columns:repeat(' . (count($items) <= 4 ? 1 : 2) . ',minmax(0,1fr));gap:2em 6em">' . $rows . '</div>');
    }

    public function types(array $d): string
    {
        $items = $this->items($d, 5);
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0;padding:0 3em;' . ($i ? 'border-left:2px solid var(--line)' : 'padding-left:0') . '">'
                . $this->lu($item['icon'] ?? '', 'width:7.2em;height:7.2em;color:var(--data);margin-bottom:2.4em', 2, 'square')
                . '<div class="label cond" style="font-size:7.2em;line-height:1.14">' . $this->e($item['label']) . '</div>'
                . '<div style="height:1.6em"></div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3em;color:var(--ink)">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 290, 1380, 560, '<div style="display:grid;grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr))">' . $cells . '</div>');
    }

    // ─── Quy trình, thời gian ──────────────────────────────────────────────────

    public function steps(array $d): string
    {
        $p = $this->hasp($d);
        $items = $this->items($d, 6);
        $rows = '';
        foreach ($items as $i => $item) {
            $line = $i < count($items) - 1 ? '<span style="position:absolute;left:2.35em;top:5em;bottom:-2.6em;width:3px;background:var(--ink);opacity:.25"></span>' : '';
            $rows .= '<div class="row" style="position:relative;align-items:center">' . $line . '<span class="box"><b>' . ($i + 1) . '</b></span>' . $this->text($item) . '</div>';
        }

        return $this->pic($d, 1050, 0, 550)
            . $this->head($d, $p ? 860 : 1380)
            . $this->zone(self::X0, 270, $p ? 860 : 1200, 580, '<div class="list" style="gap:2.6em">' . $rows . '</div>');
    }

    public function flow(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $cells = '';
        foreach ($items as $i => $item) {
            $light = 92 - round($i * (26 / max(1, $n - 1)));
            $shape = $i === 0 ? 'polygon(0 0,calc(100% - 4em) 0,100% 50%,calc(100% - 4em) 100%,0 100%)' : 'polygon(0 0,calc(100% - 4em) 0,100% 50%,calc(100% - 4em) 100%,0 100%,4em 50%)';
            $cells .= '<div style="--ink:#0F1B2D;color:#0F1B2D;min-width:0;margin-left:' . ($i ? '-2.4em' : '0') . ';background:hsl(var(--hue),58%,' . $light . '%);clip-path:' . $shape . ';padding:4em 5.4em 4em ' . ($i ? '6.4em' : '3.4em') . ';display:flex;flex-direction:column;justify-content:center">'
                . '<div class="num" style="font-size:5em;color:var(--ink);opacity:.5">' . ($i + 1) . '</div>'
                . '<div class="label">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="color:var(--ink);opacity:.78">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 300, 1380, 480, '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));min-height:34em">' . $cells . '</div>', 'mid');
    }

    public function timeline(array $d): string
    {
        $items = $this->items($d, 6);
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div style="min-width:0"><div class="num" style="font-size:8em;margin-bottom:.3em">' . $this->e($item['value'] ?? '') . '</div>'
                . '<div style="position:relative;height:4px;background:var(--ink)"><span style="position:absolute;left:0;top:-1.1em;width:2.6em;height:2.6em;border-radius:50%;background:var(--bg);border:6px solid var(--data)"></span></div>'
                . '<div style="padding:3.4em 3em 0 0">' . $this->text($item) . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 290, 1380, 560, '<div style="display:grid;grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr))">' . $cells . '</div>');
    }

    public function schedule(array $d): string
    {
        $items = $this->items($d, 7);
        $n = max(1, count($items));
        $head = '';
        $body = '';
        foreach ($items as $i => $item) {
            $edge = $i ? 'border-left:2px solid var(--line);' : '';
            $head .= '<div style="' . $edge . 'padding:0 2em 1.4em;border-bottom:8px solid ' . ($i === $n - 1 ? 'var(--data)' : 'var(--soft)') . '"><div class="num" style="font-size:6em;color:var(--ink)">' . $this->e($item['value'] ?? '') . '</div></div>';
            $body .= '<div style="' . $edge . 'padding:2.4em 2em 0;min-width:0"><div class="label">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }
        $grid = 'display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr))';

        return $this->head($d)
            . $this->zone(self::X0, 290, 1380, 560, '<div style="' . $grid . '">' . $head . '</div><div style="' . $grid . ';min-height:30em">' . $body . '</div>');
    }

    public function recipe(array $d): string
    {
        $p = $this->hasp($d);
        $ing = '';
        foreach (array_slice(array_values(array_filter((array) ($d['ingredients'] ?? []), 'strlen')), 0, 8) as $line) {
            $ing .= '<div class="label" style="font-size:3.2em;padding:.55em 0;border-bottom:2px solid var(--line)">' . $this->e($line) . '</div>';
        }
        $steps = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $steps .= '<div class="row" style="align-items:center"><span class="box" style="width:4.4em;height:4.4em"><b style="font-size:3.2em">' . ($i + 1) . '</b></span>' . $this->text($item) . '</div>';
        }

        return $this->pic($d, 1250, 0, 350)
            . $this->head($d, $p ? 1060 : 1380)
            . $this->zone(self::X0, 280, 460, 570, '<div style="background:var(--card);border-left:10px solid var(--data);padding:1.6em 3em 2em">' . $ing . '</div>')
            . $this->zone(660, 280, $p ? 520 : 830, 570, '<div class="list" style="gap:2.4em">' . $steps . '</div>');
    }

    // ─── So sánh, ra quyết định ────────────────────────────────────────────────

    public function versus(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $grid = 'display:grid;grid-template-columns:minmax(0,1fr) 22em minmax(0,1fr);align-items:center;gap:3em';
        $out = '<div style="' . $grid . ';padding-bottom:1.6em;border-bottom:4px solid var(--ink)">'
            . '<div class="num" style="font-size:8em;text-align:right;white-space:normal">' . $this->e($cols[0] ?? '') . '</div>'
            . '<div class="cond mu" style="font-size:4em;text-align:center">vs</div>'
            . '<div class="num" style="font-size:8em;white-space:normal">' . $this->e($cols[1] ?? '') . '</div></div>';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 5) as $row) {
            $row = array_values((array) $row);
            $out .= '<div style="' . $grid . ';padding:1.6em 0;border-bottom:2px solid var(--line)">'
                . '<div class="label" style="text-align:right">' . $this->e($row[1] ?? '') . '</div>'
                . '<div class="detail" style="text-align:center;margin:0;font-size:3.5em">' . $this->e($row[0] ?? '') . '</div>'
                . '<div class="label">' . $this->e($row[2] ?? '') . '</div></div>';
        }

        return $this->head($d) . $this->zone(self::X0, 260, 1380, 590, $out);
    }

    public function matrix(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $n = max(1, count($cols));
        $grid = 'display:grid;grid-template-columns:minmax(0,1.5fr) repeat(' . $n . ',minmax(0,1fr));gap:0 3em;align-items:center';
        $cell = function ($value): string {
            $value = trim((string) $value);
            $low = mb_strtolower($value);
            if (in_array($low, ['✓', 'có', 'yes', 'x'], true)) {
                return '<span style="display:block;width:3.8em;height:3.8em;border-radius:50%;background:var(--data)"></span>';
            }
            if (in_array($low, ['✗', 'không', 'no', '-', '–', ''], true)) {
                return '<span style="display:block;width:3.8em;height:3.8em;border-radius:50%;border:5px solid var(--soft)"></span>';
            }

            return '<div class="label" style="font-size:4em">' . $this->e($value) . '</div>';
        };
        $out = '<div style="' . $grid . ';padding-bottom:1.4em;border-bottom:4px solid var(--ink)"><span></span>';
        foreach ($cols as $c) {
            $out .= '<div class="num" style="font-size:6em;color:var(--ink);white-space:normal">' . $this->e($c) . '</div>';
        }
        $out .= '</div>';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 6) as $row) {
            $row = array_values((array) $row);
            $out .= '<div style="' . $grid . ';padding:1.5em 0;border-bottom:2px solid var(--line)"><div class="label" style="font-size:3.8em;font-weight:500">' . $this->e($row[0] ?? '') . '</div>';
            for ($i = 1; $i <= $n; $i++) {
                $out .= '<div>' . $cell($row[$i] ?? '') . '</div>';
            }
            $out .= '</div>';
        }

        return $this->head($d) . $this->zone(self::X0, 260, 1380, 590, $out);
    }

    /** Hai cột đối xứng quanh trục giữa: số ý của mỗi bên là con số đầu cột. */
    public function proscons(array $d): string
    {
        $sides = [[$this->lr($d, 'left', 'Ưu điểm'), 'pos', 'plus', 'right'], [$this->lr($d, 'right', 'Nhược điểm'), 'neg', 'minus', 'left']];
        $out = '';
        foreach ($sides as [$side, $tone, $mark, $align]) {
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div style="display:flex;align-items:center;gap:1.6em;flex-direction:' . ($align === 'right' ? 'row-reverse' : 'row') . ';padding:1.5em 2.4em;background:var(--' . ($tone === 'pos' ? 'tint' : 'bg') . ');border-' . ($align === 'right' ? 'right' : 'left') . ':8px solid var(--' . $tone . ')">'
                    . $this->icon($mark, $tone) . '<div class="label" style="text-align:' . $align . ';flex:1;min-width:0">' . $this->e($line) . '</div></div>';
            }
            $out .= '<div style="min-width:0"><div style="display:flex;align-items:baseline;gap:1.6em;justify-content:' . ($align === 'right' ? 'flex-end' : 'flex-start') . ';margin-bottom:2.4em">'
                . '<span class="num ' . $tone . '" style="font-size:9em">' . count($side['items']) . '</span><span class="cond" style="font-size:6em">' . $this->e($side['label']) . '</span></div>'
                . '<div class="list" style="gap:1.4em">' . $rows . '</div></div>';
        }

        return $this->head($d)
            . '<div style="position:absolute;left:799px;top:270px;bottom:60px;width:3px;background:var(--ink)"></div>'
            . $this->zone(self::X0, 250, 1380, 600, '<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 8em">' . $out . '</div>');
    }

    public function dosdonts(array $d): string
    {
        $out = '';
        $right = $this->lr($d, 'right', 'Không nên');
        foreach ([[$this->lr($d, 'left', 'Nên'), 'pos', 'check'], [$right, ...($this->is_dont($right['label']) ? ['neg', 'cross'] : ['pos', 'check'])]] as [$side, $tone, $mark]) {
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div class="row" style="align-items:center;padding-bottom:1.6em;border-bottom:2px solid var(--line)">' . $this->icon($mark, $tone) . '<div class="label">' . $this->e($line) . '</div></div>';
            }
            $out .= '<div style="min-width:0"><div class="cond ' . $tone . '" style="font-size:7.6em;line-height:1.12;padding-bottom:.3em;border-bottom:6px solid currentColor;margin-bottom:.6em">' . $this->e($side['label']) . '</div>'
                . '<div class="list" style="gap:1.6em">' . $rows . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 270, 1380, 580, '<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 9em">' . $out . '</div>');
    }

    public function beforeafter(array $d): string
    {
        $panel = function (array $side, string $bg, string $tone): string {
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div class="row" style="align-items:flex-start"><span class="dash" style="background:' . $tone . ';margin-top:1.15em"></span><div class="label" style="font-size:3.8em">' . $this->e($line) . '</div></div>';
            }

            return '<div style="background:' . $bg . ';padding:4em 4em 4.4em;min-height:56em"><div class="cond" style="font-size:8em;line-height:1.1;color:' . $tone . ';margin-bottom:.5em">' . $this->e($side['label']) . '</div><div class="list" style="gap:2em">' . $rows . '</div></div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 270, 600, 580, $panel($this->lr($d, 'left', 'Trước'), 'var(--shade)', 'var(--muted)'))
            . '<div style="position:absolute;left:735px;top:530px;color:var(--ink)">' . $this->arrow(130) . '</div>'
            . $this->zone(890, 270, 600, 580, $panel($this->lr($d, 'right', 'Sau'), 'var(--tint)', 'var(--data)'));
    }

    public function decision(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $gap = 40;
        $cw = (1380 - $gap * ($n - 1)) / $n;
        $lines = '<div style="position:absolute;left:799px;top:300px;width:4px;height:100px;background:var(--ink)"></div>';
        $first = self::X0 + $cw / 2;
        $last = self::X0 + ($n - 1) * ($cw + $gap) + $cw / 2;
        $lines .= '<div style="position:absolute;left:' . round($first) . 'px;top:398px;width:' . round($last - $first + 4) . 'px;height:4px;background:var(--ink)"></div>';
        $branches = '';
        foreach ($items as $i => $item) {
            $x = self::X0 + $i * ($cw + $gap) + $cw / 2;
            $lines .= '<div style="position:absolute;left:' . round($x) . 'px;top:398px;width:4px;height:84px;background:var(--ink)"></div>';
            $branches .= '<div style="background:var(--card);border-top:10px solid var(--data);padding:2.6em 3em 3em;min-width:0">'
                . '<div class="label cond" style="font-size:6em;line-height:1.14">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3em;color:var(--ink)">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d, 1380, 50, 150)
            . $lines
            . $this->zone(340, 210, 920, 150, '<div style="background:var(--ink);color:var(--bg);padding:2.6em 4em;text-align:center"><div class="label" style="color:var(--bg);font-size:4em">' . $this->e($d['question'] ?? '') . '</div></div>', 'mid')
            . $this->zone(self::X0, 480, 1380, 370, '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:' . ($gap / 10) . 'em">' . $branches . '</div>');
    }

    // ─── Số liệu ───────────────────────────────────────────────────────────────

    public function bigstat(array $d): string
    {
        $p = $this->hasp($d);
        $unit = (string) ($d['unit'] ?? '');
        $v = $this->val($d['value'] ?? '');
        $pct = trim($unit) === '%' && $v > 0 && $v <= 100;
        $inner = '<div class="num" style="font-size:30em;line-height:1">' . $this->figure((string) ($d['value'] ?? ''), $unit) . '</div>'
            . ($pct && $p ? '<div style="height:2.4em;background:var(--soft);margin:2em 0 .4em;width:100%"><div class="bar" style="width:' . $v . '%"></div></div>' : '')
            . '<p class="label" style="font-size:5em;line-height:1.28;margin-top:.6em">' . $this->e($d['label'] ?? '') . '</p>'
            . (($d['source'] ?? '') !== '' ? '<p class="detail" style="margin-top:1.6em">' . $this->e($d['source']) . '</p>' : '');
        $waffle = '';
        if ($pct && !$p) {
            $cells = '';
            for ($i = 0; $i < 100; $i++) {
                $cells .= '<span style="background:' . ($i < round($v) ? 'var(--data)' : 'var(--soft)') . ';opacity:' . ($i < round($v) ? 1 : .45) . '"></span>';
            }
            $waffle = '<div style="position:absolute;left:930px;top:150px;width:560px;height:560px;display:grid;grid-template-columns:repeat(10,1fr);grid-template-rows:repeat(10,1fr);gap:8px">' . $cells . '</div>';
        }

        return $this->pic($d, 1000, 0, 600)
            . $waffle
            . $this->zone(self::X0, 80, $p || $pct ? 760 : 1200, 740, $inner, 'mid');
    }

    public function stats(array $d): string
    {
        $items = $this->items($d, 4);
        // Đơn vị in nhỏ cạnh số nên chỉ tính độ dài phần số.
        $size = round(12 * $this->stat_scale(array_map(static fn(array $item): array => ['value' => preg_match('/^[+\-−]?[\d.,]+/u', trim((string) ($item['value'] ?? '')), $m) ? $m[0] : (string) ($item['value'] ?? '')], $items)), 1);
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0;border-left:' . ($i ? '3px solid var(--line)' : '10px solid var(--data)') . ';padding:1em 0 1em 3em">'
                . $this->lu($item['icon'] ?? '', 'width:6em;height:6em;color:var(--ink);opacity:.82;margin-bottom:2em', 2, 'square')
                . '<div class="num" style="font-size:' . $size . 'em;white-space:nowrap">' . $this->figure((string) ($item['value'] ?? '')) . '</div>'
                . '<div class="label" style="font-size:2.9em;margin-top:.8em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 300, 1380, 520, '<div style="display:grid;grid-template-columns:repeat(' . max(1, count($items)) . ',minmax(0,1fr));gap:4em">' . $cells . '</div>', 'mid');
    }

    public function chart(array $d): string
    {
        $items = $this->items($d, 7);
        $vals = array_map(fn($i) => $this->val($i['value'] ?? 0), $items);
        $max = max(1, ...($vals ?: [1]));
        $col = $this->place === 'side' ? 21 : 28; // Có ảnh dọc bên phải: thu cột tên để thanh đủ dài.
        $rows = '';
        foreach ($items as $i => $item) {
            $top = $vals[$i] >= $max;
            $rows .= '<div style="display:grid;grid-template-columns:' . $col . 'em minmax(0,1fr);align-items:center;gap:3em">'
                . '<div class="label" style="text-align:right;font-weight:' . ($top ? 700 : 500) . '">' . $this->e($item['label']) . '</div>'
                . '<div style="display:flex;align-items:center;gap:1.6em;height:5.6em"><div class="bar" style="flex:none;width:' . $this->bar_width($d, $vals[$i] / $max, 3.6) . ';' . ($top ? '' : 'background:var(--soft)') . '"></div>'
                . '<span class="num" style="font-size:6em;white-space:nowrap;' . ($top ? '' : 'color:var(--ink)') . '">' . $this->figure((string) ($item['value'] ?? ''), (string) ($d['unit'] ?? '')) . '</span></div></div>';
        }

        // Trục dọc nằm trong khối chữ, đặt theo em: luôn ở giữa cột nhãn và cột thanh, kể cả khi chữ co lại hay vùng chữ hẹp vì có ảnh.
        return $this->head($d)
            . $this->zone(self::X0, 280, 1380, 560, '<div style="position:relative;display:flex;flex-direction:column;gap:2em"><span style="position:absolute;left:' . ($col + 1.35) . 'em;top:-1.4em;bottom:-1.4em;width:3px;background:var(--ink)"></span>' . $rows . '</div>', 'mid');
    }

    public function pricetable(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->text($item) . '<span class="num" style="font-size:6.4em;flex:none">' . $this->e($item['value'] ?? '') . '</span></div>';
        }

        return $this->pic($d, 1140, 0, 460)
            . $this->head($d, $p ? 940 : 1380)
            . $this->zone(self::X0, 270, $p ? 940 : 1200, 580, '<div class="list rule" style="gap:1.6em">' . $rows . '</div>');
    }

    // ─── Hiểu đúng, cảnh báo ───────────────────────────────────────────────────

    public function myths(array $d): string
    {
        $grid = 'display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.15fr);gap:6em';
        $out = '<div style="' . $grid . ';padding-bottom:1.2em;border-bottom:4px solid var(--ink)">'
            . '<div class="cond mu" style="font-size:6.4em;line-height:1.14">' . $this->e($d['left']['label'] ?? 'Lầm tưởng') . '</div>'
            . '<div class="cond dc" style="font-size:6.4em;line-height:1.14">' . $this->e($d['right']['label'] ?? 'Sự thật') . '</div></div>';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 4) as $pair) {
            $pair = array_values((array) $pair);
            $out .= '<div style="' . $grid . ';align-items:center;padding:2em 0;border-bottom:2px solid var(--line)">'
                . '<div class="row" style="align-items:center">' . $this->icon('cross', 'neg') . '<div class="label" style="color:var(--muted);font-weight:500">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<div class="row" style="align-items:center">' . $this->icon('check', 'pos') . '<div class="label">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->head($d) . $this->zone(self::X0, 270, 1380, 580, $out);
    }

    public function warning(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row"><span class="box" style="background:var(--neg);width:4.4em;height:4.4em"><b style="font-size:3.4em">!</b></span>' . $this->text($item) . '</div>';
        }
        $tri = '<svg viewBox="0 0 100 90" style="flex:none;width:11em;height:10em"><path d="M50 4 L97 86 L3 86 Z" fill="var(--neg)"/><path d="M50 30 L50 60 M50 70 L50 76" stroke="#fff" stroke-width="9"/></svg>';

        return $this->pic($d, 1140, 0, 460)
            . '<div style="position:absolute;left:0;top:0;width:' . ($p ? 1140 : 1600) . 'px;height:12px;background:var(--neg)"></div>'
            . $this->zone(self::X0, 60, $p ? 960 : 1380, 180, '<div style="display:flex;align-items:center;gap:3em">' . $tri . '<div style="min-width:0">' . $this->title($d) . '</div></div>')
            . $this->zone(self::X0, 280, $p ? 940 : 1200, 570, '<div class="list rule" style="gap:1.8em">' . $rows . '</div>');
    }

    public function signs(array $d): string
    {
        if (!$this->hasp($d)) {
            return $this->tips($d);
        }
        $items = $this->items($d, 6);
        $half = (int) ceil(count($items) / 2);
        $side = function (array $list, bool $left): string {
            $out = '';
            foreach ($list as $item) {
                $lead = '<span style="flex:1;min-width:3em;height:3px;background:var(--ink);opacity:.5"></span><span style="flex:none;width:1.8em;height:1.8em;border-radius:50%;background:var(--data)"></span>';
                $text = '<div style="flex:none;max-width:78%;text-align:' . ($left ? 'right' : 'left') . '">' . $this->text($item) . '</div>';
                $out .= '<div style="display:flex;align-items:center;gap:1.4em;flex-direction:' . ($left ? 'row' : 'row-reverse') . '">' . $text . $lead . '</div>';
            }

            return '<div class="list" style="gap:4.4em">' . $out . '</div>';
        };

        return $this->pic($d, 580, 230, 440, 620)
            . $this->head($d, 1380, 54, 150)
            . $this->zone(self::X0, 250, 480, 600, $side(array_slice($items, 0, $half), true), 'mid')
            . $this->zone(1010, 250, 480, 600, $side(array_slice($items, $half), false), 'mid');
    }

    public function causes(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 5) as $item) {
            $rows .= '<div style="display:flex;align-items:center"><div style="flex:none;width:86%;background:var(--card);border-left:8px solid var(--soft);padding:1.6em 2.4em">' . $this->text($item) . '</div><span style="flex:1;height:3px;background:var(--ink)"></span></div>';
        }
        $result = '<div style="background:var(--ink);padding:4.4em 4em"><div class="label cond" style="color:var(--bg);font-size:7em;line-height:1.14">' . $this->e($d['label'] ?? '') . '</div>'
            . (($d['sub'] ?? '') !== '' ? '<div class="detail" style="color:var(--bg);opacity:.78;font-size:3em;margin-top:.8em">' . $this->e($d['sub']) . '</div>' : '') . '</div>';

        return $this->head($d)
            . $this->zone(self::X0, 270, 800, 580, '<div style="display:flex;align-items:stretch"><div class="list" style="flex:1;gap:2em;min-width:0">' . $rows . '</div><span style="flex:none;width:3px;background:var(--ink);margin:2.6em 0"></span></div>', 'mid')
            . '<div style="position:absolute;left:913px;top:540px;color:var(--ink)">' . $this->arrow(100) . '</div>'
            . $this->zone(1030, 270, 460, 580, $result, 'mid');
    }

    public function mistakes(array $d): string
    {
        $out = '';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 4) as $pair) {
            $pair = array_values((array) $pair);
            $out .= '<div style="display:grid;grid-template-columns:minmax(0,1fr) 10em minmax(0,1.1fr);align-items:center;gap:2em;padding:2em 0;border-bottom:2px solid var(--line)">'
                . '<div class="row" style="align-items:center">' . $this->icon('cross', 'neg') . '<div class="label" style="color:var(--muted);font-weight:500">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<div style="color:var(--data)">' . $this->arrow(90) . '</div>'
                . '<div class="row" style="align-items:center">' . $this->icon('check', 'pos') . '<div class="label">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->head($d) . $this->zone(self::X0, 260, 1380, 590, $out);
    }

    // ─── Tiếng nói, hỏi đáp ────────────────────────────────────────────────────

    public function quote(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $by = (string) ($q['by'] ?? '');

        return '<div class="num" style="position:absolute;left:96px;top:-40px;font-size:420px;line-height:1">“</div>'
            . $this->zone(330, 110, 1160, 700, '<p class="title" style="font-size:8.4em;line-height:1.2">' . $this->e($q['text'] ?? '') . '</p>'
                . ($by !== '' ? '<div style="margin-top:3.4em;padding-left:2.4em;border-left:8px solid var(--data)"><div class="label" style="font-size:4em">' . $this->e($by) . '</div>'
                    . (($q['role'] ?? '') !== '' ? '<div class="detail" style="font-size:3em">' . $this->e($q['role']) . '</div>' : '') . '</div>' : ''), 'mid');
    }

    public function faq(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 4) as $item) {
            $rows .= '<div class="row"><span class="box" style="width:5.6em;height:5.6em">' . ($this->lu($item['icon'] ?? '', 'width:3.2em;height:3.2em', 2.2) ?: '<b style="font-size:4.4em">?</b>') . '</span><div class="txt"><div class="label" style="font-size:4em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3em;color:var(--ink);margin-top:.5em">' . $this->e($item['detail']) . '</div>' : '') . '</div></div>';
        }

        return $this->head($d) . $this->zone(self::X0, 270, 1300, 580, '<div class="list rule" style="gap:2.2em">' . $rows . '</div>');
    }

    public function review(array $d): string
    {
        $p = $this->hasp($d);
        $q = (array) ($d['quote'] ?? []);
        $rating = max(0, min(5, (float) ($d['rating'] ?? 0)));
        $stars = '';
        for ($i = 1; $i <= 5; $i++) {
            $stars .= '<svg viewBox="0 0 100 100" style="width:5em;height:5em"><path d="M50 6 L62 38 L96 38 L68 59 L79 93 L50 72 L21 93 L32 59 L4 38 L38 38 Z" fill="' . ($i <= round($rating) ? 'var(--data)' : 'var(--soft)') . '"/></svg>';
        }
        $x = $p ? 680 : self::X0;
        $score = $rating > 0 ? '<div style="display:flex;align-items:center;gap:3em;margin-bottom:3em"><span class="num" style="font-size:14em">' . number_format($rating, 1, ',', '') . '</span><div style="display:flex;gap:.8em">' . $stars . '</div></div>' : '';

        return $this->pic($d, 0, 0, 580)
            . $this->zone($x, 80, self::X1 - $x, 740, $score
                . '<p class="label" style="font-size:5em;line-height:1.36;font-weight:500">' . $this->e($q['text'] ?? '') . '</p>'
                . (($q['by'] ?? '') !== '' ? '<div style="margin-top:2.6em;padding-left:2.4em;border-left:8px solid var(--data)"><div class="label" style="font-size:3.6em">' . $this->e($q['by']) . '</div>'
                    . (($q['role'] ?? '') !== '' ? '<div class="detail">' . $this->e($q['role']) . '</div>' : '') . '</div>' : ''), 'mid');
    }

    // ─── Kết bài, tra cứu ──────────────────────────────────────────────────────

    public function conclusion(array $d): string
    {
        $items = $this->items($d, 3);
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div class="row" style="align-items:flex-start">' . $this->icon('check', 'dc') . $this->text($item) . '</div>';
        }

        return $this->head($d, 1380, 64, 130)
            . $this->zone(self::X0, 230, 1380, 330, '<p class="title" style="font-size:8.6em;line-height:1.18;padding-left:.4em;border-left:.12em solid var(--data)">' . $this->e($d['sub'] ?? '') . '</p>', 'mid')
            . ($cells !== '' ? $this->zone(self::X0, 610, 1380, 240, '<div class="cols" style="grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr));gap:4em;padding-top:3em;border-top:3px solid var(--ink)">' . $cells . '</div>') : '');
    }

    public function cta(array $d): string
    {
        $p = $this->hasp($d);

        return $this->pic($d, 960, 0, 640)
            . $this->zone(self::X0, 80, $p ? 760 : 1200, 740, $this->title($d) . $this->sub($d)
                . (($d['action'] ?? '') !== '' ? '<div style="display:inline-flex;align-items:center;gap:2em;margin-top:3.6em;background:var(--data);padding:2em 3.6em"><span class="label" style="color:var(--on);font-size:4.4em">' . $this->e($d['action']) . '</span></div>' : '')
                . (($d['contact'] ?? '') !== '' ? '<p class="num" style="font-size:6em;color:var(--ink);margin-top:1em">' . $this->e($d['contact']) . '</p>' : ''), 'mid');
    }

    public function cheatsheet(array $d): string
    {
        $items = $this->items($d, 12);
        $cols = count($items) > 8 ? 4 : (count($items) > 4 ? 3 : 2);
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0;padding:2.4em 2.8em;border-top:2px solid var(--line);' . ($i % $cols ? 'border-left:2px solid var(--line)' : '') . '">'
                . '<div class="num" style="font-size:7.4em">' . $this->e($item['value'] ?? '') . '</div>'
                . '<div class="label" style="font-size:3em;font-weight:500;margin-top:.3em">' . $this->e($item['label']) . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 270, 1380, 580, '<div style="display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));border-bottom:2px solid var(--line)">' . $cells . '</div>', 'mid');
    }

    /** Sơ đồ tuyến kiểu bản đồ tàu điện: các điểm dừng trên một đường màu, chữ so le trên dưới. */
    public function places(array $d): string
    {
        $items = $this->items($d, 6);
        $cells = '';
        foreach ($items as $i => $item) {
            $text = '<div style="text-align:center;padding:0 1em"><div class="label cond" style="font-size:5.6em;line-height:1.14">' . $this->e($item['label']) . '</div>'
                . (($item['value'] ?? '') !== '' ? '<div class="detail dc" style="font-weight:600;margin-top:.2em">' . $this->e($item['value']) . '</div>' : '')
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin-top:.1em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
            $up = $i % 2 === 0;
            $cells .= '<div style="min-width:0;display:grid;grid-template-rows:22em 7em 22em">'
                . '<div style="display:flex;flex-direction:column;justify-content:flex-end;padding-bottom:2em">' . ($up ? $text : '') . '</div>'
                . '<div style="display:flex;align-items:center;justify-content:center"><span style="width:6em;height:6em;border-radius:50%;background:var(--card);border:1.2em solid var(--data);position:relative;z-index:1"></span></div>'
                . '<div style="padding-top:2em">' . ($up ? '' : $text) . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1380, 590, '<div style="position:relative;display:grid;grid-template-columns:repeat(' . max(1, count($items)) . ',minmax(0,1fr))"><span style="position:absolute;left:4%;right:4%;top:24.7em;height:1.6em;background:var(--data)"></span>' . $cells . '</div>', 'mid');
    }
}
