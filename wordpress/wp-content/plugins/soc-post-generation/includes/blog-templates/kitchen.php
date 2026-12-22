<?php

/**
 * Catalog "Bếp nhà": ẩm thực, đồ uống, công thức. Nền là tường gạch men ô vuông của gian bếp (đường ron vẽ bằng CSS),
 * nội dung nằm trên các tấm men trắng sứ có viền đậm như đồ tráng men. Tiêu đề Fraunces, nội dung Nunito.
 *
 * Điểm nhớ duy nhất: ảnh đặt trong chiếc đĩa tròn nhìn từ trên xuống (vành sứ trắng, viền men đậm), ô ảnh dọc
 * là tấm thớt gỗ có lỗ treo. Nguyên liệu và bảng giá có hàng chấm dẫn như thực đơn quán. Màu nhấn lấy theo ảnh.
 */
class SPG_Blog_Catalog_Kitchen extends SPG_Blog_Catalog
{
    private const X0 = 130;
    private const X1 = 1470;

    public function fonts(): array
    {
        return ['title' => 'Fraunces', 'body' => 'Nunito', 'extra' => 'Nunito'];
    }

    public function stage_class(): string
    {
        return 'kt';
    }

    public function brand_vars(): array
    {
        return ['bg' => '--bg', 'ink' => '--ink', 'muted' => '--muted', 'accent' => '--acc'];
    }

    public function modes(): array
    {
        return ['light', 'tint', 'dark'];
    }

    /** light: gạch men xám xanh nhạt. tint: gạch nhuộm màu ảnh. dark: gạch đá phiến, tấm men màu kem. */
    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        $hh = $s < 0.18 ? 32 : (int) round($h);
        $warm = $hh >= 38 && $hh <= 170;
        if ($mode === 'dark') {
            return [
                '--bg' => "hsl({$hh},12%,14%)",
                '--grout' => 'rgba(255,255,255,.05)',
                '--card' => "hsl({$hh},10%,20%)",
                '--rim' => '#E8DFCC',
                '--ink' => '#F4EFE5',
                '--muted' => 'rgba(244,239,229,.7)',
                '--line' => 'rgba(244,239,229,.16)',
                '--acc' => "hsl({$hh},62%," . ($warm ? 58 : 66) . '%)',
                '--on' => '#1B1712',
                '--acc-t' => "hsl({$hh},26%,26%)",
                '--acc-m' => "hsl({$hh},22%,42%)",
                '--warn' => '#FF9078',
                '--warn-t' => 'rgba(255,144,120,.14)',
                '--ok' => '#7BD3A1',
                '--ok-t' => 'rgba(123,211,161,.14)',
            ];
        }
        $tint = $mode === 'tint';
        $l = $warm ? 33 : 40;

        return [
            '--bg' => $tint ? "hsl({$hh},36%,85%)" : "hsl({$hh},14%,93%)",
            '--grout' => $tint ? 'rgba(255,255,255,.42)' : 'rgba(30,39,51,.06)',
            '--card' => '#FFFEFA',
            '--rim' => '#24324A',
            '--ink' => '#1E2733',
            '--muted' => '#465160',
            '--line' => 'rgba(30,39,51,.16)',
            '--acc' => "hsl({$hh},62%,{$l}%)",
            '--on' => '#FFFFFF',
            '--acc-t' => "hsl({$hh},58%,93%)",
            '--acc-m' => "hsl({$hh},38%,74%)",
            '--warn' => '#B3412E',
            '--warn-t' => '#FBE9E3',
            '--ok' => '#2F7A4F',
            '--ok-t' => '#E2F1E7',
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
.kt{background-color:var(--bg);background-image:linear-gradient(var(--grout) 3px,transparent 3px),linear-gradient(90deg,var(--grout) 3px,transparent 3px);background-size:100px 100px;background-position:-2px -2px;color:var(--ink)}
.kt .zone{justify-content:center}.kt .zone.top{justify-content:flex-start}
.title{font-family:var(--f-title);font-weight:650;font-size:8.4em;line-height:1.16;letter-spacing:-.015em;color:var(--ink)}
.title.xl{font-size:12em;line-height:1.08}
.sub{font-size:3.3em;line-height:1.55;color:var(--muted);margin-top:1.1em}
.label{font-family:var(--f-x);font-weight:800;font-size:3.8em;line-height:1.36;color:var(--ink)}
.detail{font-size:2.9em;line-height:1.52;color:var(--muted);margin-top:.3em}
.fr{font-family:var(--f-title);font-weight:650}
.txt{min-width:0;flex:1}
.list{display:flex;flex-direction:column;gap:2.4em}.row{display:flex;align-items:flex-start;gap:2.2em}
.rule .row{padding-bottom:2em;border-bottom:2px dashed var(--line)}.rule .row:last-child{border-bottom:0;padding-bottom:0}
/* Tấm men: nền trắng sứ, viền men đậm. */
.en{background:var(--card);border:.36em solid var(--rim);border-radius:2.4em;padding:3.4em 3.8em;min-width:0}
.en.tint{background:var(--acc-t)}
.badge{flex:none;width:5.8em;height:5.8em;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--acc-t);color:var(--acc);border:.3em solid var(--rim)}
.badge.fill{background:var(--acc);color:var(--on)}.badge.warn{background:var(--warn-t);color:var(--warn)}.badge.ok{background:var(--ok-t);color:var(--ok)}
.badge b{font-family:var(--f-title);font-weight:700;font-size:3.2em;line-height:1}
.badge svg:not(.lu){width:50%;height:50%}.badge svg:not(.lu) path{fill:none;stroke:currentColor;stroke-width:12;stroke-linecap:round;stroke-linejoin:round}
.tag{display:inline-block;border-radius:999px;padding:.4em 1.3em;background:var(--card);border:.12em solid var(--rim);color:var(--ink);font-family:var(--f-x);font-weight:800}
.cols{display:grid;gap:3em}
/* Hàng chấm dẫn như thực đơn. */
.lead{display:flex;align-items:baseline;gap:1em}.lead .dots{flex:1;min-width:2em;border-bottom:.2em dotted var(--muted);transform:translateY(-.35em)}
/* Ảnh trong đĩa: vành sứ trắng, viền men đậm, bóng đổ mềm. */
.plate{position:absolute;border-radius:50%;background:var(--card);padding:16px;box-shadow:0 0 0 5px var(--rim),0 30px 50px -22px rgba(20,25,30,.45)}
.plate .ph{position:relative;width:100%;height:100%;border-radius:50%;background:var(--acc-t)}
.plate.tray{border-radius:44px}.plate.tray .ph{border-radius:30px}
/* Thớt gỗ có tay cầm và lỗ treo cho ô ảnh dọc: tay cầm hẹp nhô lên trên thân thớt. */
.board{position:absolute;left:1160px;top:196px;width:360px;height:650px;border-radius:70px 70px 44px 44px;padding:22px;background:#B8834F;background-image:repeating-linear-gradient(92deg,rgba(255,255,255,.07) 0 3px,transparent 3px 22px),linear-gradient(180deg,#C6915A,#A47240);box-shadow:0 30px 50px -24px rgba(20,25,30,.5)}
.board:before{content:"";position:absolute;left:50%;top:-152px;width:104px;height:170px;margin-left:-52px;border-radius:52px 52px 0 0;background:radial-gradient(circle at 52px 50px,var(--bg) 0 19px,#8A5C30 20px 23px,transparent 24px),repeating-linear-gradient(92deg,rgba(255,255,255,.07) 0 3px,transparent 3px 22px),#C6915A}
.board .ph{position:relative;width:100%;height:100%;border-radius:50px 50px 26px 26px}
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

    /** Ảnh trên tấm thớt gỗ dựng đứng bên phải. */
    protected function side_photo(array $d): string
    {
        return '<div class="board"><div class="ph"><img src="' . esc_attr($d['photo']) . '" alt=""></div></div>';
    }

    /** Các dạng xếp hàng dọc: ảnh lớn ở thớt bên phải thay cho ảnh nhỏ cạnh tiêu đề. */
    public function tall_forms(): array
    {
        return ['contents', 'recipe', 'schedule', 'places'];
    }

    protected function corner_frame(): ?array
    {
        return [975, 260, 395];
    }

    /** Đĩa nhỏ ở góc trên phải, cạnh tiêu đề. */
    protected function corner_photo(array $d): string
    {
        return '<div class="plate tray" style="left:975px;top:42px;width:505px;height:316px"><div class="ph"><img src="' . esc_attr($d['photo']) . '" alt=""></div></div>';
    }

    /** Ảnh trong đĩa tròn: đường kính $r px (kể cả vành) tại ($x, $y). */
    private function plate(array $d, int $x, int $y, int $r): string
    {
        if (!$this->hasp($d)) {
            return '';
        }

        return '<div class="plate" style="left:' . $x . 'px;top:' . $y . 'px;width:' . $r . 'px;height:' . $r . 'px"><div class="ph"><img src="' . esc_attr($d['photo']) . '" alt=""></div></div>';
    }

    private function head(array $d, int $w = self::X1 - self::X0, int $y = 60, int $h = 170, int $x = self::X0): string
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

        return '<span class="badge ' . $class . '"><svg viewBox="0 0 100 100">' . $paths . '</svg></span>';
    }

    /** Icon Lucide trong huy hiệu men; không có icon hợp thì dùng $fallback. */
    private function badge(?string $name, string $fallback = '', string $style = ''): string
    {
        $svg = $this->lu($name, 'width:52%;height:52%', 2);

        return $svg !== '' ? '<span class="badge" style="' . $style . '">' . $svg . '</span>' : $fallback;
    }

    private function num(int $n, string $class = 'fill', string $style = ''): string
    {
        return '<span class="badge ' . $class . '" style="' . $style . '"><b>' . $n . '</b></span>';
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

    /** Ít mục thì chữ to hơn cho đầy khung (tràn thì script tự co lại). */
    private function grow(int $n): string
    {
        return 'font-size:' . ($n <= 3 ? 1.28 : ($n <= 4 ? 1.16 : ($n <= 6 ? 1.06 : 1))) . 'em';
    }

    /** Hàng chấm dẫn: tên bên trái, giá trị bên phải. */
    private function lead(string $left, string $right, string $lstyle = '', string $rstyle = ''): string
    {
        return '<div class="lead"><span class="label" style="' . $lstyle . '">' . $this->e($left) . '</span><span class="dots"></span><span class="fr" style="color:var(--acc);white-space:nowrap;' . $rstyle . '">' . $this->e($right) . '</span></div>';
    }

    /** Tách định lượng ở đầu dòng nguyên liệu: "2 thìa mật ong" → ["mật ong", "2 thìa"]. */
    private function ingredient(string $line): array
    {
        $line = trim($line);
        $units = 'g|kg|gram|ml|l|lít|thìa|muỗng|chén|bát|cốc|ly|quả|trái|củ|lát|nhánh|tép|cây|lá|gói|hộp|miếng|nắm|chút|ít';
        if (preg_match('/^((?:[\d.,\/½¼¾]+|một|hai|ba|bốn|năm|nửa)\s*(?:' . $units . ')?)\s+(.+)$/iu', $line, $m)) {
            return [mb_strtoupper(mb_substr(trim($m[2]), 0, 1)) . mb_substr(trim($m[2]), 1), trim($m[1])];
        }

        return [$line, ''];
    }

    // ─── Mở đầu, tổng quan ─────────────────────────────────────────────────────

    public function cover(array $d): string
    {
        $p = $this->hasp($d);

        return $this->plate($d, 830, 110, 680)
            . $this->zone(self::X0, 90, $p ? 640 : 1180, 720, $this->title($d, 'xl') . $this->sub($d));
    }

    public function takeaways(array $d): string
    {
        $p = $this->hasp($d);
        $items = $this->items($d, 6);
        $rows = '';
        foreach ($items as $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->icon('check', 'ok') . $this->text($item) . '</div>';
        }

        return $this->plate($d, 1080, 265, 435)
            . $this->head($d, $p ? 1000 : 1340)
            . $this->zone(self::X0, 260, $p ? 920 : 1340, 590, '<div style="' . $this->grow(count($items)) . '"><div class="en"><div class="list rule" style="gap:2.2em">' . $rows . '</div></div></div>');
    }

    public function definition(array $d): string
    {
        $term = (string) (($d['term'] ?? '') ?: ($d['title'] ?? ''));
        $tags = '';
        foreach ($this->items($d, 4) as $item) {
            $tags .= '<span class="tag" style="font-size:3.2em">' . $this->e($item['label']) . '</span>';
        }

        return $this->zone(self::X0, 70, 1340, 760, '<div class="title" style="font-size:15em;line-height:1.1">' . $this->e($term) . '</div>'
            . '<p style="font-family:var(--f-title);font-size:4.6em;line-height:1.46;max-width:25em;margin-top:.8em">' . $this->e($d['sub'] ?? '') . '</p>'
            . ($tags !== '' ? '<div style="display:flex;flex-wrap:wrap;gap:1.6em;margin-top:4em">' . $tags . '</div>' : ''));
    }

    public function contents(array $d): string
    {
        $items = $this->items($d, 6);
        $tiles = '';
        foreach ($items as $i => $item) {
            $tiles .= '<div class="en" style="display:flex;align-items:center;gap:2.4em;padding:' . ($this->place === '' ? '2.6em 3.2em' : '1.1em 2.8em') . '">' . $this->num($i + 1, '') . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1340, 570, $this->grid(count($items) > 3 && $this->place === '' ? 2 : 1, $tiles, $this->place === '' ? '2.6em 3em' : '1.8em'));
    }

    // ─── Danh sách ─────────────────────────────────────────────────────────────

    /** Xếp hạng: số thứ hạng rất lớn bằng Fraunces, hạng nhất màu nhấn. */
    public function topn(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $rows .= '<div class="row" style="align-items:center"><span class="fr" style="flex:none;width:1.1em;font-size:8.4em;line-height:1;text-align:center;color:' . ($i ? 'var(--muted)' : 'var(--acc)') . '">' . ($i + 1) . '</span>' . $this->text($item) . '</div>';
        }

        return $this->plate($d, 1060, 230, 440)
            . $this->head($d, $p ? 880 : 1340)
            . $this->zone(self::X0, 260, $p ? 860 : 1200, 590, '<div class="list rule" style="gap:1.8em">' . $rows . '</div>');
    }

    public function benefits(array $d): string
    {
        $items = $this->items($d, 6);
        $cols = count($items) === 3 ? 3 : (count($items) <= 4 ? 2 : 3);
        if ($this->place === 'side') {
            $cols = count($items) <= 3 ? 1 : 2;
        }
        $tiles = '';
        foreach ($items as $item) {
            $tiles .= '<div class="en" style="display:flex;flex-direction:' . ($cols === 3 ? 'column' : 'row') . ';gap:2.4em;align-items:' . ($cols === 3 ? 'flex-start' : 'center') . '">' . $this->badge($item['icon'] ?? '', $this->icon('plus', 'ok'), 'width:7em;height:7em') . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1340, 590, '<div style="' . $this->grow(count($items)) . '">' . $this->grid($cols, $tiles, '2.8em', 'align-items:stretch') . '</div>');
    }

    public function tips(array $d): string
    {
        $p = $this->hasp($d);
        $x = $p ? 680 : self::X0;
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row">' . $this->badge($item['icon'] ?? '', '<span class="badge" style="width:5.4em;height:5.4em"><span style="width:32%;height:32%;border-radius:50%;background:var(--acc)"></span></span>', 'width:5.4em;height:5.4em') . $this->text($item) . '</div>';
        }

        return $this->plate($d, 90, 200, 520)
            . $this->head($d, self::X1 - $x, 60, 170, $x)
            . $this->zone($x, 260, self::X1 - $x, 590, '<div class="list rule">' . $rows . '</div>');
    }

    public function checklist(array $d): string
    {
        $items = $this->items($d, 8);
        $rows = '';
        foreach ($items as $item) {
            $rows .= '<div class="row" style="align-items:center"><span style="flex:none;width:4.2em;height:4.2em;border-radius:1em;border:.32em solid var(--rim);background:var(--acc);color:var(--on);display:flex;align-items:center;justify-content:center"><svg viewBox="0 0 100 100" style="width:62%;height:62%"><path d="M18 54 L40 76 L84 26" fill="none" stroke="currentColor" stroke-width="14" stroke-linecap="round" stroke-linejoin="round"/></svg></span>' . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1340, 590, '<div style="' . $this->grow(count($items)) . '"><div class="en">' . $this->grid(count($items) <= 4 ? 1 : 2, $rows, '2.6em 5em') . '</div></div>');
    }

    /** Mỗi loại là một tấm men: phần đầu nhuộm màu nhấn có icon và tên, phần dưới là mô tả. */
    public function types(array $d): string
    {
        $items = $this->items($d, 5);
        $cards = '';
        foreach ($items as $item) {
            $cards .= '<div style="background:var(--card);border:.36em solid var(--rim);border-radius:2.4em;overflow:hidden;min-width:0;display:grid;grid-template-rows:subgrid;grid-row:span 2;gap:0">'
                . '<div style="background:var(--acc-t);padding:2.8em 3em 2.4em">' . $this->lu($item['icon'] ?? '', 'width:6em;height:6em;color:var(--acc);margin-bottom:1.4em', 1.9) . '<div class="fr word" style="font-size:5.4em;line-height:1.16;color:var(--acc)">' . $this->e($item['label']) . '</div></div>'
                . (($item['detail'] ?? '') !== '' ? '<div style="padding:2.6em 3em 3em"><div class="detail" style="margin:0;color:var(--ink);font-size:3.1em">' . $this->e($item['detail']) . '</div></div>' : '<div></div>') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1340, 570, $this->grid(count($items), $cards, '2.6em', 'align-items:stretch'));
    }

    // ─── Quy trình, thời gian ──────────────────────────────────────────────────

    /** Các bước xếp dọc: số bước lớn bằng Fraunces bên trái, đường nối nét đứt giữa các số. */
    public function steps(array $d): string
    {
        $p = $this->hasp($d);
        $items = $this->items($d, 5);
        $rows = '';
        foreach ($items as $i => $item) {
            $rows .= '<div class="row" style="align-items:center;position:relative;z-index:1">' . $this->num($i + 1, $i ? '' : 'fill', 'width:7em;height:7em;background:' . ($i ? 'var(--card)' : 'var(--acc)')) . $this->text($item) . '</div>';
        }

        return $this->plate($d, 1050, 220, 460)
            . $this->head($d, $p ? 880 : 1340)
            . $this->zone(self::X0, 260, $p ? 860 : 1200, 590, '<div style="position:relative"><span style="position:absolute;left:3.5em;top:3em;bottom:3em;border-left:.3em dashed var(--acc-m)"></span><div class="list" style="gap:2.4em">' . $rows . '</div></div>');
    }

    public function flow(array $d): string
    {
        $items = $this->items($d, 5);
        $many = count($items) >= 5;
        $out = '';
        foreach ($items as $i => $item) {
            if ($i > 0) {
                $out .= '<div style="flex:none;align-self:center' . ($many ? ';font-size:.72em' : '') . '">' . $this->icon('arrow', 'fill') . '</div>';
            }
            $out .= '<div class="en" style="flex:1;text-align:center;padding:' . ($many ? '3em 1.4em' : '3.4em 2.4em') . '"><div class="fr word" style="font-size:' . ($many ? '4.4em' : '5em') . ';line-height:1.2">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin-top:.8em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1340, 540, '<div style="display:flex;align-items:stretch;gap:' . ($many ? '1em' : '1.6em') . '">' . $out . '</div>');
    }

    /** Dòng thời gian ngang: mốc lớn phía trên, chấm men trên đường kẻ, nội dung phía dưới. */
    public function timeline(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0;padding-right:2.4em">'
                . '<div class="fr" style="font-size:7.4em;line-height:1.1;color:var(--acc)">' . $this->e($item['value'] ?? '') . '</div>'
                . '<span style="display:block;width:3.6em;height:3.6em;border-radius:50%;margin:2em 0 2.4em;background:' . ($i === $n - 1 ? 'var(--acc)' : 'var(--card)') . ';border:.4em solid var(--rim);position:relative;z-index:1"></span>'
                . '<div class="label" style="font-size:4.2em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3.1em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1340, 570, '<div style="position:relative"><span style="position:absolute;left:0;right:0;top:12.3em;height:.35em;background:var(--rim);opacity:.8"></span>'
                . '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr))">' . $cells . '</div></div>');
    }

    public function schedule(array $d): string
    {
        $rows = '';
        $items = $this->items($d, 7);
        foreach ($items as $i => $item) {
            $rows .= '<div style="display:grid;grid-template-columns:17em minmax(0,1fr) minmax(0,1.1fr);align-items:center;gap:3.4em;padding:1.8em 0' . ($i < count($items) - 1 ? ';border-bottom:2px dashed var(--line)' : '') . '">'
                . '<span class="tag" style="font-size:3.3em;text-align:center;white-space:nowrap;background:var(--acc);color:var(--on)">' . $this->e($item['value'] ?? '') . '</span>'
                . '<div class="label" style="font-size:4.4em">' . $this->e($item['label']) . '</div>'
                . '<div class="detail" style="margin:0;font-size:3.4em;color:var(--ink)">' . $this->e($item['detail'] ?? '') . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1340, 590, '<div class="en" style="padding:2.2em 4.2em">' . $rows . '</div>');
    }

    /** Thẻ công thức: nguyên liệu có hàng chấm dẫn tới định lượng, các bước đánh số bên phải. */
    public function recipe(array $d): string
    {
        $p = $this->hasp($d);
        $ing = '';
        foreach (array_slice(array_values(array_filter((array) ($d['ingredients'] ?? []), 'strlen')), 0, 8) as $line) {
            [$name, $qty] = $this->ingredient((string) $line);
            $ing .= $qty !== '' ? $this->lead($name, $qty, 'font-size:3.3em', 'font-size:3.6em') : '<div class="label" style="font-size:3.3em">' . $this->e($name) . '</div>';
        }
        $steps = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $steps .= '<div class="row" style="align-items:center">' . $this->num($i + 1, '') . $this->text($item) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 520, 590, '<div class="en tint" style="padding:3.4em 3.4em"><div class="fr" style="font-size:4.6em;margin-bottom:.7em">Nguyên liệu</div><div class="list" style="gap:1.6em">' . $ing . '</div></div>')
            . $this->zone(710, 260, 760, 590, '<div class="list" style="gap:2.4em">' . $steps . '</div>');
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
                $out .= '<div style="padding:1.4em 0;border-top:2px dashed var(--line)"><div class="detail" style="margin:0;font-size:3.2em">' . $this->e($row[0] ?? '') . '</div><div class="label" style="margin-top:.1em">' . $this->e($row[$k] ?? '') . '</div></div>';
            }

            return '<div class="en" style="padding:3.2em 3.8em"><div class="fr" style="font-size:6.2em;line-height:1.14;margin-bottom:.5em;color:var(--acc)">' . $this->e($cols[$k - 1] ?? '') . '</div>' . $out . '</div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 250, 1340, 610, '<div style="position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6em">' . $card(1) . $card(2)
                . '<span class="badge fill" style="position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:8.6em;height:8.6em"><b style="font-size:3.8em">vs</b></span></div>');
    }

    public function matrix(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $n = max(1, count($cols));
        $grid = 'display:grid;grid-template-columns:minmax(0,1.5fr) repeat(' . $n . ',minmax(0,1fr));gap:0 3em;align-items:center;padding:1.6em 3.2em';
        $cell = function ($value): string {
            $low = mb_strtolower(trim((string) $value));
            if (in_array($low, ['✓', 'có', 'yes', 'x'], true)) {
                return $this->icon('check', 'ok');
            }
            if (in_array($low, ['✗', 'không', 'no', '-', '–', ''], true)) {
                return '<span style="display:block;width:3em;height:.4em;border-radius:.2em;background:var(--acc-m)"></span>';
            }

            return '<div class="label">' . $this->e($value) . '</div>';
        };
        $out = '<div style="' . $grid . ';padding-top:0"><span></span>';
        foreach ($cols as $c) {
            $out .= '<div class="fr" style="font-size:5em;line-height:1.2;color:var(--acc)">' . $this->e($c) . '</div>';
        }
        $out .= '</div>';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 6) as $r => $row) {
            $row = array_values((array) $row);
            $out .= '<div style="' . $grid . ';border-radius:1.4em;background:' . ($r % 2 ? 'transparent' : 'var(--acc-t)') . '"><div class="label" style="font-weight:600">' . $this->e($row[0] ?? '') . '</div>';
            for ($i = 1; $i <= $n; $i++) {
                $out .= '<div>' . $cell($row[$i] ?? '') . '</div>';
            }
            $out .= '</div>';
        }

        return $this->head($d) . $this->zone(self::X0, 250, 1340, 600, '<div class="en" style="padding:3.2em 2em">' . $out . '</div>');
    }

    private function twocards(array $d, array $left, array $right, array $lstyle, array $rstyle): string
    {
        $card = function (array $side, array $st): string {
            [$tone, $tint, $mark] = $st;
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div class="row" style="align-items:center">' . $this->icon($mark, $tone) . '<div class="label">' . $this->e($line) . '</div></div>';
            }

            return '<div style="border-radius:2.4em;overflow:hidden;background:var(--card);border:.36em solid var(--rim);min-width:0;height:100%">'
                . '<div style="background:var(--' . $tint . ');padding:2.4em 3.8em"><div class="fr" style="font-size:6em;line-height:1.14;color:var(--' . $tone . ')">' . $this->e($side['label']) . '</div></div>'
                . '<div class="list" style="padding:3.2em 3.8em;gap:2.2em">' . $rows . '</div></div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 260, 1340, 590, $this->grid(2, $card($left, $lstyle) . $card($right, $rstyle), '4em', 'align-items:stretch'));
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
                $rows .= '<div class="row"><span style="flex:none;width:1.6em;height:1.6em;border-radius:50%;margin-top:1.3em;background:' . ($after ? 'var(--acc)' : 'var(--acc-m)') . '"></span><div class="label" style="' . ($after ? '' : 'color:var(--muted);font-weight:600') . '">' . $this->e($line) . '</div></div>';
            }

            return '<div class="en' . ($after ? ' tint' : '') . '" style="height:100%"><div class="fr" style="font-size:7em;line-height:1.12;margin-bottom:.5em;color:' . ($after ? 'var(--acc)' : 'var(--muted)') . '">' . $this->e($side['label']) . '</div><div class="list" style="gap:2em">' . $rows . '</div></div>';
        };

        return $this->head($d)
            . $this->zone(self::X0, 260, 1340, 590, '<div style="position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6em;align-items:stretch">' . $card($this->lr($d, 'left', 'Trước'), false) . $card($this->lr($d, 'right', 'Sau'), true)
                . '<span style="position:absolute;left:50%;top:50%;transform:translate(-50%,-50%)">' . str_replace('class="badge fill"', 'class="badge fill" style="width:8.6em;height:8.6em"', $this->icon('arrow', 'fill')) . '</span></div>');
    }

    public function decision(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $gap = 40;
        $cw = (1340 - $gap * ($n - 1)) / $n;
        $paths = '';
        foreach ($items as $i => $item) {
            $x = round($i * ($cw + $gap) + $cw / 2);
            $paths .= '<path d="M670 0 C670 60 ' . $x . ' 40 ' . $x . ' 104"/>';
        }
        $cards = '';
        foreach ($items as $item) {
            $cards .= '<div class="en" style="text-align:center;padding:3em 2.6em"><div class="fr" style="font-size:5.2em;line-height:1.18;color:var(--acc)">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="color:var(--ink);margin-top:.6em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->head($d, 1340, 50, 140)
            . '<svg viewBox="0 0 1340 110" style="position:absolute;left:' . self::X0 . 'px;top:370px;width:1340px;height:110px;overflow:visible"><g fill="none" stroke="var(--rim)" stroke-width="5" stroke-linecap="round" stroke-dasharray="2 14">' . $paths . '</g></svg>'
            . $this->zone(330, 205, 940, 165, '<div style="background:var(--acc);border:.36em solid var(--rim);border-radius:999px;padding:2.2em 5em;text-align:center"><div class="label" style="color:var(--on);font-size:4.2em">' . $this->e($d['question'] ?? '') . '</div></div>')
            . $this->zone(self::X0, 480, 1340, 370, $this->grid($n, $cards, ($gap / 10) . 'em', 'align-items:start'), 'top');
    }

    // ─── Số liệu ───────────────────────────────────────────────────────────────

    public function bigstat(array $d): string
    {
        $p = $this->hasp($d);
        $unit = trim((string) ($d['unit'] ?? ''));
        $number = '<span class="fr num" style="font-size:24em;line-height:1;color:var(--acc);white-space:nowrap">' . $this->e($d['value'] ?? '') . '<span style="font-size:.4em">' . $this->e($unit) . '</span></span>';
        $text = '<p class="title" style="font-size:6em;line-height:1.28">' . $this->e($d['label'] ?? '') . '</p>'
            . (($d['source'] ?? '') !== '' ? '<p class="detail" style="margin-top:1.4em">' . $this->e($d['source']) . '</p>' : '');

        return $this->plate($d, 1000, 170, 560)
            . $this->zone(self::X0, 90, $p ? 820 : 1240, 720, '<div>' . $number . '</div><div style="height:2.6em"></div>' . $text);
    }

    public function stats(array $d): string
    {
        $items = $this->items($d, 4);
        $size = round(7.4 * $this->stat_scale($items), 1);
        $tiles = '';
        foreach ($items as $item) {
            $tiles .= '<div class="en" style="text-align:center;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:3.6em 2.6em">' . $this->badge($item['icon'] ?? '', '', 'margin-bottom:2em')
                . '<div class="fr num" style="font-size:' . $size . 'em;line-height:1.1;color:var(--acc);white-space:nowrap">' . $this->e($item['value'] ?? '') . '</div>'
                . '<div style="font-size:.82em;margin-top:1em"><div class="label">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 280, 1340, 560, $this->grid(count($items), $tiles, '3em', 'align-items:stretch'));
    }

    /** Biểu đồ hũ: mỗi cột là một chiếc hũ có viền men, phần đầy là giá trị; hũ đầy nhất màu nhấn. */
    public function chart(array $d): string
    {
        $items = $this->items($d, 7);
        $vals = array_map(fn($i) => $this->val($i['value'] ?? 0), $items);
        $max = max(1, ...($vals ?: [1]));
        $n = max(1, count($items));
        $cols = '';
        foreach ($items as $i => $item) {
            $top = $vals[$i] >= $max;
            $fill = round(max(4, $vals[$i] / $max * 100));
            $cols .= '<div style="min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%">'
                . '<div class="fr" style="font-size:5em;line-height:1.2;margin-bottom:.4em;color:' . ($top ? 'var(--acc)' : 'var(--ink)') . '">' . $this->e($this->with_unit($item['value'] ?? '', $d['unit'] ?? '')) . '</div>'
                . '<div style="width:64%;height:' . round(8 + $fill * 0.24, 1) . 'em;border:.36em solid var(--rim);border-top-width:1em;border-radius:1em 1em 2.2em 2.2em;background:var(--card);overflow:hidden;display:flex;align-items:flex-end">'
                . '<div style="width:100%;height:100%;background:' . ($top ? 'var(--acc)' : 'var(--acc-m)') . '"></div></div></div>';
        }
        $labels = '';
        foreach ($items as $item) {
            $labels .= '<div class="label" style="text-align:center;font-size:3.3em">' . $this->e($item['label']) . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1340, 600, '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:2em;height:40em;padding-bottom:1em;border-bottom:.36em solid var(--rim)">' . $cols . '</div>'
                . '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:2em;margin-top:1.6em">' . $labels . '</div>');
    }

    /** Bảng giá như thực đơn: tên món, hàng chấm dẫn, giá; mô tả nhỏ bên dưới. */
    public function pricetable(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div>' . $this->lead((string) $item['label'], (string) ($item['value'] ?? ''), '', 'font-size:4.6em')
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin-top:.2em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->plate($d, 1080, 265, 435)
            . $this->head($d, $p ? 1000 : 1340)
            . $this->zone(self::X0, 250, $p ? 920 : 1200, 600, '<div class="en" style="padding:3.4em 4.2em"><div class="list" style="gap:2.4em">' . $rows . '</div></div>');
    }

    // ─── Hiểu đúng, cảnh báo ───────────────────────────────────────────────────

    public function myths(array $d): string
    {
        $pairs = array_slice((array) ($d['pairs'] ?? []), 0, 4);
        $myth = (string) ($d['left']['label'] ?? 'Lầm tưởng');
        $fact = (string) ($d['right']['label'] ?? 'Sự thật');
        $cards = '';
        foreach ($pairs as $pair) {
            $pair = array_values((array) $pair);
            $cards .= '<div style="border-radius:2.4em;overflow:hidden;border:.36em solid var(--rim);background:var(--card);min-width:0;display:flex;flex-direction:column">'
                . '<div style="padding:2.6em 3em;background:var(--warn-t)"><div class="label" style="color:var(--warn);font-size:3em;margin-bottom:.5em">' . $this->e($myth) . '</div>'
                . '<div class="label" style="font-weight:600;color:var(--muted);font-size:3.5em;text-decoration:line-through;text-decoration-thickness:.08em">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<div style="padding:2.6em 3em;flex:1"><div class="label" style="color:var(--ok);font-size:3em;margin-bottom:.5em">' . $this->e($fact) . '</div>'
                . '<div class="label" style="font-size:4em">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 260, 1340, 590, $this->grid(max(1, count($pairs)), $cards, '3em', 'align-items:stretch'));
    }

    public function warning(array $d): string
    {
        $p = $this->hasp($d);
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->icon('bang', 'warn') . $this->text($item) . '</div>';
        }

        return $this->plate($d, 1080, 235, 435)
            . $this->zone(self::X0, 50, $p ? 910 : 1340, 800, '<div class="en" style="background:var(--warn-t);border-color:var(--warn);padding:4em 4.6em">'
                . '<div class="title" style="font-size:7em;color:var(--warn);margin-bottom:.6em">' . $this->e($d['title'] ?? '') . '</div><div class="list" style="gap:2.2em">' . $rows . '</div></div>');
    }

    /** Ảnh trong đĩa ở giữa, các dấu hiệu xếp hai bên. */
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
                $out .= '<div class="en" style="padding:2.2em 2.8em;text-align:' . ($left ? 'right' : 'left') . '">' . $this->text($item) . '</div>';
            }

            return '<div class="list" style="gap:2.4em">' . $out . '</div>';
        };

        return $this->plate($d, 588, 270, 424)
            . $this->head($d, 1340, 50, 150)
            . $this->zone(self::X0, 220, 420, 640, $side(array_slice($items, 0, $half), true))
            . $this->zone(1050, 220, 420, 640, $side(array_slice($items, $half), false));
    }

    public function causes(array $d): string
    {
        $pills = '';
        foreach ($this->items($d, 5) as $item) {
            $pills .= '<div style="background:var(--card);border:.3em solid var(--rim);border-radius:999px;padding:1.5em 3.2em"><div class="label">' . $this->e($item['label']) . '</div></div>';
        }
        $result = '<div class="en" style="background:var(--warn-t);border-color:var(--warn);padding:4.2em 4.2em">'
            . '<div class="title" style="font-size:6.4em;line-height:1.2;color:var(--warn)">' . $this->e($d['label'] ?? '') . '</div>'
            . (($d['sub'] ?? '') !== '' ? '<div class="detail" style="font-size:3.2em;margin-top:1em;color:var(--ink)">' . $this->e($d['sub']) . '</div>' : '') . '</div>';
        $curves = '';
        foreach ([60, 190, 320, 450] as $y) {
            $curves .= '<path d="M0 ' . $y . ' C70 ' . $y . ' 70 260 150 260"/>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 720, 600, '<div class="list" style="gap:2em">' . $pills . '</div>')
            . '<svg viewBox="0 0 160 520" style="position:absolute;left:860px;top:290px;width:160px;height:520px;overflow:visible"><g fill="none" stroke="var(--rim)" stroke-width="5" stroke-linecap="round">' . $curves . '<path d="M150 260 L176 260"/><path d="M164 246 L180 260 L164 274" stroke-linejoin="round"/></g></svg>'
            . $this->zone(1050, 250, 420, 600, $result);
    }

    public function mistakes(array $d): string
    {
        $rows = '';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 4) as $pair) {
            $pair = array_values((array) $pair);
            $rows .= '<div class="en" style="display:grid;grid-template-columns:minmax(0,1fr) 5em minmax(0,1fr);align-items:center;gap:2.4em;padding:2.2em 3.2em">'
                . '<div class="row" style="align-items:center">' . $this->icon('cross', 'warn') . '<div class="label" style="font-weight:600;color:var(--muted)">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<svg viewBox="0 0 100 100" style="width:5em;height:5em;color:var(--rim)"><path d="M14 50 L84 50 M60 26 L86 50 L60 74" fill="none" stroke="currentColor" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                . '<div class="row" style="align-items:center">' . $this->icon('check', 'ok') . '<div class="label">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->head($d) . $this->zone(self::X0, 250, 1340, 600, '<div class="list" style="gap:2em">' . $rows . '</div>');
    }

    // ─── Tiếng nói, hỏi đáp ────────────────────────────────────────────────────

    public function quote(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $by = (string) ($q['by'] ?? '');

        return $this->zone(self::X0 + 40, 80, 1260, 740, '<div class="en" style="padding:6em 7em 5.2em;position:relative">'
            . '<div class="fr" style="font-size:20em;line-height:1;height:.5em;margin-left:-.04em;color:var(--acc)">“</div>'
            . '<p class="title" style="font-size:7em;line-height:1.34;font-weight:500">' . $this->e($q['text'] ?? '') . '</p>'
            . ($by !== '' ? '<div style="margin-top:3.2em;display:flex;align-items:center;gap:2em"><div><div class="label">' . $this->e($by) . '</div>'
                . (($q['role'] ?? '') !== '' ? '<div class="detail" style="margin:0">' . $this->e($q['role']) . '</div>' : '') . '</div></div>' : '') . '</div>');
    }

    public function faq(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 4) as $i => $item) {
            $rows .= '<div class="en" style="padding:2.4em 3.4em' . ($i === 0 ? ';background:var(--acc-t)' : '') . '"><div class="row" style="align-items:center"><span class="badge' . ($i === 0 ? ' fill' : '') . '">' . ($this->lu($item['icon'] ?? '', 'width:52%;height:52%', 2) ?: '<b style="font-size:4.6em">?</b>') . '</span><div class="label">' . $this->e($item['label']) . '</div></div>'
                . (($item['detail'] ?? '') !== '' ? '<div style="margin:1em 0 0 8em"><div class="detail" style="margin:0;color:var(--ink);font-size:3em">' . $this->e($item['detail']) . '</div></div>' : '') . '</div>';
        }

        return $this->head($d) . $this->zone(self::X0, 250, 1340, 600, '<div class="list" style="gap:2em">' . $rows . '</div>');
    }

    public function review(array $d): string
    {
        $p = $this->hasp($d);
        $q = (array) ($d['quote'] ?? []);
        $rating = (int) round(max(0, min(5, (float) ($d['rating'] ?? 0))));
        $stars = '';
        for ($i = 1; $i <= 5 && $rating > 0; $i++) {
            $stars .= '<svg viewBox="0 0 100 100" style="width:5.4em;height:5.4em"><path d="M50 8 L62 38 L94 40 L69 60 L78 92 L50 74 L22 92 L31 60 L6 40 L38 38 Z" fill="' . ($i <= $rating ? 'var(--acc)' : 'var(--acc-t)') . '" stroke="var(--rim)" stroke-width="5" stroke-linejoin="round"/></svg>';
        }
        $by = trim(($q['by'] ?? '') . (($q['role'] ?? '') !== '' ? ', ' . $q['role'] : ''));

        return $this->plate($d, 100, 170, 560)
            . $this->zone($p ? 740 : 260, 80, $p ? 730 : 1080, 740, '<div class="en" style="padding:5em 5.2em">'
                . ($stars !== '' ? '<div style="display:flex;gap:.6em;margin-bottom:2.4em">' . $stars . '</div>' : '')
                . '<p class="title" style="font-size:5.8em;line-height:1.36;font-weight:500">' . $this->e($q['text'] ?? '') . '</p>'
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

        return $this->zone(self::X0, 70, 1340, 760, '<div class="en tint" style="padding:5em 5.6em">'
            . '<div class="label" style="color:color-mix(in srgb,var(--acc) 60%,var(--ink));font-size:4em">' . $this->e($d['title'] ?? '') . '</div>'
            . '<p class="title" style="font-size:8em;line-height:1.26;margin-top:.4em">' . $this->e($d['sub'] ?? '') . '</p>'
            . ($cells !== '' ? '<div style="margin-top:4em;padding-top:3.2em;border-top:2px dashed var(--acc-m)">' . $this->grid(count($items), $cells, '3em') . '</div>' : '') . '</div>');
    }

    public function cta(array $d): string
    {
        $p = $this->hasp($d);

        return $this->plate($d, 920, 150, 580)
            . $this->zone(self::X0, 80, $p ? 720 : 1160, 740, $this->title($d) . $this->sub($d)
                . (($d['action'] ?? '') !== '' ? '<div style="display:inline-block;margin-top:3.6em;background:var(--acc);border:.36em solid var(--rim);border-radius:999px;padding:2em 4.2em"><span class="label" style="color:var(--on);font-size:4.4em">' . $this->e($d['action']) . '</span></div>' : '')
                . (($d['contact'] ?? '') !== '' ? '<p class="fr" style="font-size:5.4em;margin-top:1.2em;color:var(--acc)">' . $this->e($d['contact']) . '</p>' : ''));
    }

    public function cheatsheet(array $d): string
    {
        $items = $this->items($d, 12);
        $cols = count($items) > 8 ? 4 : (count($items) > 4 ? 3 : 2);
        $tiles = '';
        foreach ($items as $item) {
            $tiles .= '<div class="en" style="padding:2.6em 3.4em;display:flex;flex-direction:column;justify-content:center;gap:.6em"><span class="fr" style="font-size:7.2em;line-height:1.1;color:var(--acc)">' . $this->e($item['value'] ?? '') . '</span>'
                . '<span class="detail" style="margin:0;color:var(--ink);font-size:3.4em">' . $this->e($item['label']) . '</span></div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1340, 600, $this->grid($cols, $tiles, '2.6em', 'grid-auto-rows:1fr;min-height:60em'));
    }

    public function places(array $d): string
    {
        $items = $this->items($d, 6);
        $rows = '';
        foreach ($items as $i => $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->icon('pin', $i === 0 ? 'fill' : '')
                . '<div class="txt"><div class="fr" style="font-size:5.6em;line-height:1.18">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin:.2em 0 0;font-size:3.3em">' . $this->e($item['detail']) . '</div>' : '') . '</div>'
                . (($item['value'] ?? '') !== '' ? '<span class="tag" style="font-size:3.2em;flex:none">' . $this->e($item['value']) . '</span>' : '') . '</div>';
        }

        return $this->head($d)
            . $this->zone(self::X0, 250, 1340, 600, '<div style="position:relative"><span style="position:absolute;left:2.75em;top:3em;bottom:3em;border-left:.3em dashed var(--acc-m)"></span><div class="list" style="gap:3em">' . $rows . '</div></div>');
    }
}
