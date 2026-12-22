<?php

/**
 * Catalog "Sổ tay": trang vở lưới chấm có đường lề đỏ, chữ viết tay, ảnh dán băng keo kiểu polaroid.
 *
 * Điểm nhấn duy nhất là ảnh dán nghiêng; các nét vẽ tay (ô tích, vòng số, mũi tên, khung) nhỏ và tiết chế.
 * Mực bi xanh đen, bút đỏ cho cảnh báo, bút dạ quang lấy màu theo ảnh của bài (ảnh xám thì vàng).
 * Chỉ đánh số khi nội dung là thứ tự thật (các bước, xếp hạng, mục lục, lộ trình).
 */
class SPG_Blog_Catalog_Notebook extends SPG_Blog_Catalog
{
    /** Mép trái của chữ (sau đường lề đỏ) và mép phải trang. */
    private const X0 = 200;
    private const X1 = 1520;

    public function fonts(): array
    {
        return ['title' => 'PatrickHand', 'body' => 'Nunito'];
    }

    public function stage_class(): string
    {
        return 'nb';
    }

    public function brand_vars(): array
    {
        return ['bg' => '--paper', 'ink' => '--ink', 'muted' => '--pencil', 'ink_l' => '--ink-l', 'accent' => '--mark'];
    }

    public function modes(): array
    {
        return ['light', 'tint', 'dark'];
    }

    /**
     * light: giấy trắng chấm xanh. tint: giấy màu pha từ ảnh. dark: sổ bìa tối pha từ ảnh, mực sáng.
     * Giấy nhớ, thẻ chỉ mục, ảnh dán luôn là giấy sáng chữ tối (biến *-l), đặt lại trong CSS.
     */
    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        $hh = $s < 0.18 ? self::DEFAULT_HUE : round($h);
        $h2 = ($hh + 36) % 360;
        $paper = [
            '--ink-l' => '#1E2B4A',
            '--pencil-l' => '#566079',
            '--mark-l' => "hsl({$hh},68%,31%)",
            '--hi-l' => "hsla({$hh},96%,64%,.5)",
            '--note' => "hsl({$hh},92%,87%)",
            '--note2' => "hsl({$h2},80%,89%)",
            '--tape' => 'rgba(236,212,158,.8)',
        ];
        if ($mode === 'dark') {
            return [
                '--paper' => "hsl({$hh},26%,15%)",
                '--dot' => 'rgba(255,255,255,.13)',
                '--ink' => '#EEF1F6',
                '--pencil' => 'rgba(238,241,246,.7)',
                '--red' => '#FF8C7D',
                '--good' => '#7AD39B',
                '--hi' => "hsla({$hh},96%,58%,.42)",
                '--mark' => "hsl({$hh},85%,72%)",
                '--rule' => 'rgba(255,255,255,.14)',
                '--rule2' => 'rgba(255,255,255,.4)',
                '--sheet' => 'rgba(255,255,255,.06)',
                '--hole' => "hsl({$hh},24%,8%)",
            ] + $paper;
        }
        $tint = $mode === 'tint';

        return array_merge($paper, [
            '--paper' => $tint ? "hsl({$hh},48%,88%)" : '#F6F8FB',
            '--dot' => $tint ? 'rgba(30,43,74,.2)' : 'rgba(30,43,74,.16)',
            '--ink' => '#1E2B4A',
            '--pencil' => $tint ? '#454F66' : '#566079',
            '--red' => '#C2443B',
            '--good' => '#2A7047',
            '--hi' => $tint ? 'rgba(255,255,255,.8)' : "hsla({$hh},96%,64%,.5)",
            '--mark' => $tint ? "hsl({$hh},70%,30%)" : "hsl({$hh},68%,31%)",
            '--rule' => 'rgba(30,43,74,.14)',
            '--rule2' => 'rgba(30,43,74,.35)',
            '--sheet' => 'rgba(255,255,255,.72)',
            '--hole' => $tint ? "hsl({$hh},30%,80%)" : '#E3E8EF',
        ], $tint ? ['--note' => '#FFFDF5', '--note2' => "hsl({$h2},85%,94%)"] : []);
    }

    public function css(): string
    {
        return <<<'CSS'
.nb{background-color:var(--paper);background-image:radial-gradient(circle,var(--dot) 1.7px,transparent 2px);background-size:40px 40px;background-position:20px 20px;color:var(--ink)}
.nb:before{content:"";position:absolute;left:150px;top:0;bottom:0;width:3px;background:#E0665C;opacity:.7}
.nb .hole{position:absolute;left:50px;width:36px;height:36px;border-radius:50%;background:var(--hole);box-shadow:inset 3px 3px 5px rgba(0,0,0,.22)}
.title{font-family:var(--f-title);font-weight:400;font-size:8.6em;line-height:1.2;letter-spacing:.005em;color:var(--ink)}
.title.xl{font-size:12em;line-height:1.16}
.sub{font-weight:600;font-size:3.4em;line-height:1.5;color:var(--pencil);margin-top:.8em}
.label{font-family:var(--f-title);font-size:4.8em;line-height:1.26;color:var(--ink)}
.detail{font-weight:600;font-size:2.7em;line-height:1.46;color:var(--pencil);margin-top:.2em}
.txt{min-width:0;flex:1}
.hl{background:linear-gradient(transparent 52%,var(--hi) 52%,var(--hi) 90%,transparent 90%);-webkit-box-decoration-break:clone;box-decoration-break:clone;padding:0 .08em}
.mark{color:var(--mark)}
.sv{display:inline-block;flex:none;overflow:visible}.sv path{fill:none;stroke:currentColor;stroke-linecap:round;stroke-linejoin:round}
.rough{position:relative}.rough>.sv.rf{position:absolute;inset:-6px;width:calc(100% + 12px);height:calc(100% + 12px);color:var(--ink);opacity:.85;pointer-events:none}
/* Ảnh dán: viền trắng polaroid, hai mảnh băng keo, nghiêng nhẹ. */
.snap{position:absolute;background:#fff;padding:16px 16px 58px;box-shadow:0 22px 40px -12px rgba(30,43,74,.35),0 2px 6px rgba(30,43,74,.12)}
.snap .ph{position:relative;width:100%;height:100%}.snap.sm{padding:12px 12px 30px}
.tape{position:absolute;width:150px;height:46px;background:var(--tape);opacity:.9;clip-path:polygon(3% 0,97% 4%,100% 50%,96% 100%,2% 96%,0 52%);z-index:2}
.tape.l{left:-46px;top:-12px;transform:rotate(-38deg)}.tape.r{right:-46px;top:-12px;transform:rotate(36deg)}.tape.t{left:50%;top:-24px;margin-left:-75px;transform:rotate(-3deg)}
/* Danh sách */
.list{display:flex;flex-direction:column;gap:2.2em}.row{display:flex;align-items:flex-start;gap:2em}
.ruled .row{padding-bottom:1.4em;border-bottom:2px solid var(--rule)}
.ring{position:relative;flex:none;width:7.4em;height:7.4em;display:flex;align-items:center;justify-content:center;color:var(--mark)}
.ring .sv{position:absolute;inset:0;width:100%;height:100%}.ring .num{font-family:var(--f-title);font-size:4.6em;line-height:1.1;color:var(--ink)}
.bullet{flex:none;width:4.6em;height:4.6em;margin-top:.2em;color:var(--mark)}.bullet.red{color:var(--red)}.bullet.good{color:var(--good)}
.cols2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2.6em 5em}
/* Giấy nhớ */
.notes{display:grid;gap:4em 4em}
.note{position:relative;background:var(--note);padding:3.6em 3em 3.2em;box-shadow:0 18px 30px -16px rgba(30,43,74,.45);min-width:0}
.note:nth-child(even){background:var(--note2);transform:rotate(1.4deg)}.note:nth-child(odd){transform:rotate(-1.2deg)}
.note .tape.t{width:120px;height:38px;margin-left:-60px;top:-20px}
/* Thẻ chỉ mục */
.card{position:relative;background:#fff;box-shadow:0 14px 26px -16px rgba(30,43,74,.5);background-image:repeating-linear-gradient(transparent 0 3.9em,rgba(70,110,170,.18) 3.9em calc(3.9em + 2px));padding:0 2.6em 2.6em;min-width:0}
.card .tab{display:inline-block;background:var(--note);font-family:var(--f-title);font-size:4.6em;line-height:1.3;padding:.15em .55em;margin:-.6em 0 .5em -.3em;transform:rotate(-1.5deg)}
.small{font-size:.86em}
/* Đồ vật bằng giấy sáng: chữ luôn tối, kể cả trên sổ bìa tối. */
.note,.card,.snap,.paperobj{--ink:var(--ink-l);--pencil:var(--pencil-l);--mark:var(--mark-l);--hi:var(--hi-l);--rule:rgba(30,43,74,.14);color:var(--ink)}
.paperobj>.sv.rf{color:var(--ink-l)}
.nb .zone{justify-content:flex-start}.nb .zone.mid{justify-content:center}
CSS;
    }

    // ─── Nét vẽ tay ───────────────────────────────────────────────────────────

    /** Đường cong trơn qua các điểm (spline bậc hai qua trung điểm). */
    private function curve(array $pts, bool $closed = false): string
    {
        $n = count($pts);
        $mid = static fn(array $a, array $b): string => round(($a[0] + $b[0]) / 2, 1) . ' ' . round(($a[1] + $b[1]) / 2, 1);
        $d = 'M' . round($pts[0][0], 1) . ' ' . round($pts[0][1], 1);
        for ($i = 1; $i < $n - 1; $i++) {
            $d .= ' Q' . round($pts[$i][0], 1) . ' ' . round($pts[$i][1], 1) . ' ' . $mid($pts[$i], $pts[$i + 1]);
        }

        return $d . ' L' . round($pts[$n - 1][0], 1) . ' ' . round($pts[$n - 1][1], 1);
    }

    private function svg(string $paths, string $view, string $class = '', float $stroke = 3, string $extra = ''): string
    {
        return '<svg class="sv ' . $class . '" viewBox="' . $view . '" ' . $extra . '><g stroke-width="' . $stroke . '">' . $paths . '</g></svg>';
    }

    /** Vòng tròn vẽ tay quanh số, nét chồng lên nhau ở chỗ khép. */
    private function ring(int $n, string $seed = ''): string
    {
        $pts = [];
        $start = -100 + $this->jitter($seed . 'a', 25);
        for ($i = 0; $i <= 24; $i++) {
            $a = deg2rad($start + $i * 16);
            $r = 42 + $this->jitter($seed . $i, 2.6) + $i * 0.12;
            $pts[] = [50 + cos($a) * $r * 1.06, 50 + sin($a) * $r * 0.94];
        }

        return '<span class="ring">' . $this->svg('<path d="' . $this->curve($pts) . '"/>', '0 0 100 100', '', 3.2) . '<b class="num">' . $n . '</b></span>';
    }

    private function tick(string $seed = '', string $class = ''): string
    {
        $j = fn($k, $a) => round($this->jitter($seed . $k, $a), 1);
        $path = 'M' . (16 + $j(1, 3)) . ' ' . (52 + $j(2, 4)) . ' Q' . (28 + $j(3, 3)) . ' ' . (66 + $j(4, 3)) . ' ' . (40 + $j(5, 2)) . ' 82 Q' . (58 + $j(6, 4)) . ' ' . (44 + $j(7, 5)) . ' ' . (90 + $j(8, 3)) . ' ' . (14 + $j(9, 4));

        return $this->svg('<path d="' . $path . '"/>', '0 0 100 100', 'bullet ' . $class, 9);
    }

    private function cross(string $seed = '', string $class = 'red'): string
    {
        $j = fn($k) => round($this->jitter($seed . $k, 4), 1);

        return $this->svg('<path d="M' . (20 + $j(1)) . ' ' . (20 + $j(2)) . ' Q50 ' . (52 + $j(3)) . ' ' . (82 + $j(4)) . ' ' . (84 + $j(5)) . '"/><path d="M' . (80 + $j(6)) . ' ' . (18 + $j(7)) . ' Q' . (48 + $j(8)) . ' 50 ' . (18 + $j(9)) . ' ' . (82 + $j(10)) . '"/>', '0 0 100 100', 'bullet ' . $class, 9);
    }

    /** Ô vuông vẽ tay (để tích). */
    private function box(string $seed = ''): string
    {
        $j = fn($k) => round($this->jitter($seed . $k, 3.5), 1);
        $path = 'M' . (14 + $j(1)) . ' ' . (16 + $j(2)) . ' L' . (86 + $j(3)) . ' ' . (12 + $j(4)) . ' L' . (88 + $j(5)) . ' ' . (86 + $j(6)) . ' L' . (12 + $j(7)) . ' ' . (88 + $j(8)) . ' Z';

        return $this->svg('<path d="' . $path . '"/>', '0 0 100 100', 'bullet', 6);
    }

    private function star(string $seed = '', string $class = ''): string
    {
        $pts = [];
        for ($i = 0; $i <= 10; $i++) {
            $a = deg2rad(-90 + $i * 144);
            $pts[] = round(50 + cos($a) * (40 + $this->jitter($seed . $i, 3)), 1) . ' ' . round(54 + sin($a) * (40 + $this->jitter($seed . 'y' . $i, 3)), 1);
        }

        return $this->svg('<path d="M' . implode(' L', $pts) . '"/>', '0 0 100 100', 'bullet ' . $class, 6);
    }

    /** Khung chữ nhật vẽ tay phủ quanh phần tử (đặt trong phần tử có lớp .rough). */
    private function frame(string $seed = ''): string
    {
        $j = fn($k, $a = 1.2) => round($this->jitter($seed . $k, $a), 2);
        $side = static fn(string $a, string $b, string $c): string => 'M' . $a . ' Q' . $b . ' ' . $c;
        $paths = '<path d="' . $side((1 + $j(1)) . ' ' . (2 + $j(2)), (50 + $j(3)) . ' ' . (1 + $j(4)), (99 + $j(5)) . ' ' . (1.5 + $j(6))) . '"/>'
            . '<path d="' . $side((98.5 + $j(7)) . ' ' . (0 + $j(8)), (99.5 + $j(9)) . ' ' . (50 + $j(10)), (98 + $j(11)) . ' ' . (99 + $j(12))) . '"/>'
            . '<path d="' . $side((99.5 + $j(13)) . ' ' . (98.5 + $j(14)), (50 + $j(15)) . ' ' . (99.5 + $j(16)), (0.5 + $j(17)) . ' ' . (98 + $j(18))) . '"/>'
            . '<path d="' . $side((1.5 + $j(19)) . ' ' . (100 + $j(20)), (0.5 + $j(21)) . ' ' . (50 + $j(22)), (2 + $j(23)) . ' ' . (0 + $j(24))) . '"/>';

        return $this->svg($paths, '0 0 100 100', 'rf', 2.6, 'preserveAspectRatio="none"');
    }

    /** Mũi tên vẽ tay nằm ngang (xoay bằng CSS nếu cần), dài $w px. */
    private function arrow(int $w = 120, string $seed = '', string $style = ''): string
    {
        $b = 8 + $this->jitter($seed, 6);
        $path = 'M4 ' . round(30 + $b, 1) . ' Q' . round($w / 2, 1) . ' ' . round(30 - $b * 1.4, 1) . ' ' . ($w - 8) . ' 28';
        $head = 'M' . ($w - 30) . ' 14 L' . ($w - 6) . ' 28 L' . ($w - 32) . ' 44';

        return '<svg class="sv arrow" viewBox="0 0 ' . $w . ' 60" style="width:' . $w . 'px;height:60px;' . $style . '"><g stroke-width="4"><path d="' . $path . '"/><path d="' . $head . '"/></g></svg>';
    }

    private function squiggle(int $w = 220): string
    {
        $d = 'M2 12';
        for ($x = 0; $x < $w; $x += 24) {
            $d .= ' q6 -10 12 0 t12 0';
        }

        return '<svg class="sv sq" viewBox="0 0 ' . $w . ' 24" style="width:' . $w . 'px;height:24px;display:block"><g stroke-width="4"><path d="' . $d . '"/></g></svg>';
    }

    /** Ảnh dán: toạ độ, cỡ và góc nghiêng theo px. */
    private function snap(array $d, int $x, int $y, int $w, int $h, float $deg, string $tape = 'lr'): string
    {
        if (($d['photo'] ?? '') === '') {
            return '';
        }
        $tapes = $tape === 't' ? '<span class="tape t"></span>' : '<span class="tape l"></span><span class="tape r"></span>';

        return '<div class="snap" style="left:' . $x . 'px;top:' . $y . 'px;width:' . $w . 'px;height:' . $h . 'px;transform:rotate(' . $deg . 'deg)">' . $tapes . $this->photo($d) . '</div>';
    }

    private function holes(): string
    {
        $out = '';
        foreach ([120, 330, 540, 750] as $y) {
            $out .= '<span class="hole" style="top:' . $y . 'px"></span>';
        }

        return $out;
    }

    /** Chừa chỗ cho ảnh dán khi có ảnh: trả về bề rộng vùng chữ. */
    private function textw(array $d, int $with_photo, int $without = self::X1 - self::X0): int
    {
        return ($d['photo'] ?? '') !== '' ? $with_photo : $without;
    }

    protected function side_frame(): ?array
    {
        return [self::X0, self::X1, 1110];
    }

    protected function corner_frame(): ?array
    {
        return [985, 250, 400];
    }

    /** Ảnh dán nhỏ góc trên phải trang. */
    protected function corner_photo(array $d): string
    {
        return str_replace('class="snap"', 'class="snap sm"', $this->snap($d, 990, 32, 520, 336, 2, 't'));
    }

    /** Ảnh dán nghiêng có băng keo ở mép phải trang. */
    protected function side_photo(array $d): string
    {
        return $this->snap($d, 1150, 130, 362, 600, 2.6);
    }

    private function lr(array $d, string $key, string $default): array
    {
        $side = (array) ($d[$key] ?? []);

        return ['label' => (string) ($side['label'] ?? $default), 'items' => array_values(array_filter((array) ($side['items'] ?? []), 'strlen'))];
    }

    // ─── Mở đầu, tổng quan ─────────────────────────────────────────────────────

    public function cover(array $d): string
    {
        $w = $this->textw($d, 640);

        return $this->holes()
            . $this->snap($d, 880, 120, 620, 600, 2.6)
            . $this->zone(self::X0, 110, $w, 640, $this->title($d, 'xl') . $this->sub($d), 'mid')
            . (($d['photo'] ?? '') !== '' ? '<div style="position:absolute;left:740px;top:690px;color:var(--mark);transform:rotate(-24deg)">' . $this->arrow(150, 'cv') . '</div>' : '');
    }

    public function takeaways(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $rows .= '<div class="row">' . $this->tick('tk' . $i) . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->snap($d, 1085, 220, 415, 500, -3.2, 't')
            . $this->zone(self::X0, 70, 1240, 160, $this->title($d))
            . $this->zone(self::X0, 250, $this->textw($d, 840), 590, '<div class="list ruled">' . $rows . '</div>');
    }

    public function definition(array $d): string
    {
        $term = (string) (($d['term'] ?? '') ?: ($d['title'] ?? ''));
        $notes = '';
        foreach ($this->items($d, 3) as $item) {
            $notes .= '<div class="note"><span class="tape t"></span><div class="label">' . $this->e($item['label']) . '</div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 90, 1280, 270, '<h1 class="title" style="font-size:15em;line-height:1.14"><span class="hl">' . $this->e($term) . '</span></h1>')
            . $this->zone(self::X0, 380, 1140, 230, '<p style="font-weight:600;font-size:3.6em;line-height:1.52;color:var(--ink)">' . $this->e($d['sub'] ?? '') . '</p>')
            . ($notes !== '' ? $this->zone(self::X0 + 20, 650, 1240, 190, '<div class="notes" style="grid-template-columns:repeat(' . count($this->items($d, 3)) . ',minmax(0,1fr))">' . $notes . '</div>') : '');
    }

    public function contents(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 6) as $i => $item) {
            $rows .= '<div class="row" style="align-items:baseline"><span class="label mark" style="flex:none;width:1.4em">' . ($i + 1) . '.</span>' . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->snap($d, 1092, 225, 410, 500, 3, 't')
            . $this->zone(self::X0, 70, 1240, 160, $this->title($d))
            . $this->zone(self::X0, 250, $this->textw($d, 860), 590, '<div class="list ruled" style="gap:1.6em">' . $rows . '</div>');
    }

    // ─── Danh sách ─────────────────────────────────────────────────────────────

    public function topn(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->ring($i + 1, 'tn' . $i) . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->snap($d, 1090, 150, 415, 520, 3.4)
            . $this->zone(self::X0, 60, $this->textw($d, 860), 170, $this->title($d))
            . $this->zone(self::X0, 250, $this->textw($d, 880), 600, '<div class="list" style="gap:2.4em">' . $rows . '</div>');
    }

    public function benefits(array $d): string
    {
        $items = $this->items($d, 6);
        $cols = count($items) === 4 ? 2 : min(3, count($items));
        // Có ô ảnh bên cạnh thì vùng chữ hẹp: luôn 2 cột để ghi chú đủ rộng mà chữ vẫn to.
        if ($this->place === 'side') {
            $cols = 2;
        }
        $notes = '';
        foreach ($items as $item) {
            $notes .= '<div class="note"><span class="tape t"></span>' . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 60, 1300, 160, $this->title($d))
            . $this->zone(self::X0 + 20, 250, 1280, 600, ($this->place === 'side' ? '<div style="font-size:1.3em">' : '<div>') . '<div class="notes" style="grid-template-columns:repeat(' . $cols . ',minmax(0,1fr))">' . $notes . '</div></div>');
    }

    public function tips(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 6) as $i => $item) {
            $rows .= '<div class="row">' . $this->star('st' . $i) . $this->text($item) . '</div>';
        }
        $x = ($d['photo'] ?? '') !== '' ? 730 : self::X0;

        return $this->holes()
            . $this->snap($d, 210, 170, 440, 560, -2.8)
            . $this->zone($x, 60, self::X1 - $x, 170, $this->title($d))
            . $this->zone($x, 250, self::X1 - $x, 600, '<div class="list">' . $rows . '</div>');
    }

    public function checklist(array $d): string
    {
        $rows = '';
        $items = $this->items($d, 8);
        foreach ($items as $i => $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->box('ck' . $i) . $this->text($item) . '</div>';
        }
        // Ít mục thì một cột cho chữ to, đọc liền mạch.
        $list = count($items) <= 4 ? '<div class="list ruled">' . $rows . '</div>' : '<div class="cols2 ruled">' . $rows . '</div>';

        return $this->holes()
            . $this->zone(self::X0, 60, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 250, 1300, 590, $list);
    }

    public function types(array $d): string
    {
        $items = $this->items($d, 6);
        $cols = count($items) <= 4 ? max(2, count($items)) : 3;
        $cards = '';
        foreach ($items as $item) {
            $cards .= '<div class="card"><div class="tab">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3.1em;line-height:1.5;color:var(--ink)">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 60, 1300, 160, $this->title($d))
            . $this->zone(self::X0 + 10, 270, 1290, 580, '<div class="notes" style="grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:5em 3.6em;grid-auto-rows:minmax(' . ($cols < count($items) ? 19 : 44) . 'em,auto)">' . $cards . '</div>');
    }

    // ─── Quy trình, thời gian ──────────────────────────────────────────────────

    public function steps(array $d): string
    {
        $rows = '';
        $items = $this->items($d, 6);
        foreach ($items as $i => $item) {
            $line = $i < count($items) - 1 ? '<span style="position:absolute;left:3.7em;top:7.6em;bottom:-2.4em;border-left:3px dashed var(--mark);opacity:.55"></span>' : '';
            $rows .= '<div class="row" style="position:relative;align-items:center">' . $line . $this->ring($i + 1, 'sp' . $i) . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->snap($d, 1100, 190, 390, 460, 2.8)
            . $this->zone(self::X0, 50, $this->textw($d, 860), 170, $this->title($d))
            . $this->zone(self::X0, 240, $this->textw($d, 860), 620, '<div class="list" style="gap:2.4em">' . $rows . '</div>');
    }

    public function flow(array $d): string
    {
        $items = $this->items($d, 5);
        $boxes = '';
        foreach ($items as $i => $item) {
            if ($i > 0) {
                $boxes .= '<div style="flex:none;align-self:center;color:var(--mark)">' . $this->arrow(90, 'fl' . $i) . '</div>';
            }
            $boxes .= '<div class="rough" style="flex:1;min-width:0;padding:3em 2.4em;background:var(--sheet)">' . $this->frame('fb' . $i) . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 70, 1300, 180, $this->title($d))
            . $this->zone(self::X0, 300, 1300, 480, '<div style="display:flex;align-items:stretch;gap:1em">' . $boxes . '</div>', 'mid');
    }

    public function timeline(array $d): string
    {
        $items = $this->items($d, 6);
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0;padding-top:1em"><div class="label mark" style="font-size:6.4em;line-height:1.1">' . $this->e($item['value'] ?? '') . '</div>'
                . '<div style="width:2.6em;height:2.6em;border-radius:50%;background:var(--paper);border:5px solid var(--ink);margin:1.4em 0 2em"></div>'
                . $this->text($item) . '</div>';
        }
        $line = '<svg class="sv" viewBox="0 0 1300 20" preserveAspectRatio="none" style="position:absolute;left:0;right:0;top:12.6em;width:100%;height:20px;color:var(--ink)"><g stroke-width="4"><path d="M0 10 Q320 4 650 11 T1300 9"/></g></svg>';

        return $this->holes()
            . $this->zone(self::X0, 70, 1300, 170, $this->title($d))
            . $this->zone(self::X0, 280, 1300, 560, '<div style="position:relative;display:grid;grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr));gap:3em">' . $line . $cells . '</div>');
    }

    public function schedule(array $d): string
    {
        $items = $this->items($d, 7);
        $cols = '';
        foreach ($items as $i => $item) {
            $cols .= '<div class="card" style="padding-top:2.2em"><div class="label" style="font-size:5em"><span class="hl">' . $this->e($item['value'] ?? '') . '</span></div>'
                . '<div class="label" style="font-size:4.2em;margin-top:.5em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 60, 1300, 170, $this->title($d))
            . $this->zone(self::X0, 260, 1300, 590, '<div style="display:grid;grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr));gap:2.4em;grid-auto-rows:minmax(46em,auto)">' . $cols . '</div>');
    }

    public function recipe(array $d): string
    {
        $ing = '';
        foreach (array_slice(array_values(array_filter((array) ($d['ingredients'] ?? []), 'strlen')), 0, 8) as $line) {
            $ing .= '<div class="label" style="font-size:3.4em;line-height:1.3">– ' . $this->e($line) . '</div>';
        }
        $steps = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $steps .= '<div class="row" style="align-items:center;gap:1.4em">' . $this->ring($i + 1, 'rc' . $i) . $this->text($item) . '</div>';
        }
        $photo = ($d['photo'] ?? '') !== '';

        return $this->holes()
            . $this->snap($d, 1180, 150, 330, 580, 3, 't')
            . $this->zone(self::X0, 50, $photo ? 950 : 1300, 170, $this->title($d))
            . $this->zone(self::X0, 250, 440, 590, '<div class="note" style="transform:rotate(-1.6deg)"><span class="tape t"></span><div style="display:flex;flex-direction:column;gap:.9em">' . $ing . '</div></div>')
            . $this->zone(700, 250, $photo ? 435 : 820, 590, '<div class="list" style="gap:2em">' . $steps . '</div>');
    }

    // ─── So sánh, ra quyết định ────────────────────────────────────────────────

    public function versus(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $rows = '';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 5) as $row) {
            $row = array_values((array) $row);
            $rows .= '<div style="display:grid;grid-template-columns:minmax(0,1fr) 24em minmax(0,1fr);align-items:center;gap:2em;padding:1.4em 0;border-bottom:2px solid var(--rule)">'
                . '<div class="label" style="text-align:right">' . $this->e($row[1] ?? '') . '</div>'
                . '<div class="detail" style="text-align:center;margin:0;font-size:3.5em">' . $this->e($row[0] ?? '') . '</div>'
                . '<div class="label">' . $this->e($row[2] ?? '') . '</div></div>';
        }
        $head = '<div style="display:grid;grid-template-columns:minmax(0,1fr) 24em minmax(0,1fr);align-items:center;gap:2em;margin-bottom:1.2em">'
            . '<div class="label mark" style="text-align:right;font-size:6.4em">' . $this->e($cols[0] ?? '') . '</div>'
            . '<div style="display:flex;justify-content:center"><span class="ring" style="width:9em;height:9em"><b class="num" style="font-size:4.4em">vs</b>' . $this->svg('<path d="' . $this->curve(array_map(fn($i) => [50 + cos(deg2rad(-90 + $i * 16)) * 44, 50 + sin(deg2rad(-90 + $i * 16)) * 40], range(0, 24))) . '"/>', '0 0 100 100', '', 3.2) . '</span></div>'
            . '<div class="label mark" style="font-size:6.4em">' . $this->e($cols[1] ?? '') . '</div></div>';

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 230, 1300, 620, $head . $rows);
    }

    public function matrix(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $n = count($cols);
        $grid = 'display:grid;grid-template-columns:minmax(0,1.2fr) repeat(' . $n . ',minmax(0,1fr));gap:0 2em;align-items:center';
        $cell = function ($value, string $seed): string {
            $value = trim((string) $value);
            if (in_array(mb_strtolower($value), ['✓', 'có', 'yes', 'x'], true)) {
                return $this->tick($seed, 'good');
            }
            if (in_array(mb_strtolower($value), ['✗', 'không', 'no', '-', '–'], true)) {
                return $this->cross($seed);
            }

            return '<div class="label" style="font-size:4.4em">' . $this->e($value) . '</div>';
        };
        $out = '<div style="' . $grid . ';padding-bottom:1.2em;border-bottom:4px solid var(--ink)"><span></span>';
        foreach ($cols as $c) {
            $out .= '<div class="label mark" style="font-size:4.6em">' . $this->e($c) . '</div>';
        }
        $out .= '</div>';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 6) as $r => $row) {
            $row = array_values((array) $row);
            $out .= '<div style="' . $grid . ';padding:1.3em 0;border-bottom:2px solid var(--rule)"><div class="detail" style="margin:0;color:var(--ink);font-size:3.2em">' . $this->e($row[0] ?? '') . '</div>';
            for ($i = 1; $i <= $n; $i++) {
                $out .= '<div>' . $cell($row[$i] ?? '', 'mx' . $r . $i) . '</div>';
            }
            $out .= '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 1300, 610, $out);
    }

    /** Hai cột có tiêu đề riêng, mỗi ý có dấu (tích, chéo, cộng, trừ). */
    private function twocols(array $d, array $left, array $right, callable $lmark, callable $rmark, string $lclass = '', string $rclass = 'mark'): string
    {
        $col = function (array $side, callable $mark, string $class, string $seed): string {
            $rows = '';
            foreach (array_slice($side['items'], 0, 5) as $i => $line) {
                $rows .= '<div class="row" style="align-items:center">' . $mark($seed . $i) . '<div class="txt"><div class="label" style="font-size:4.6em">' . $this->e($line) . '</div></div></div>';
            }

            return '<div style="min-width:0"><div class="label ' . $class . '" style="font-size:6em;margin-bottom:.5em">' . $this->e($side['label']) . '</div>' . $this->squiggle(200) . '<div class="list" style="gap:1.8em;margin-top:2.6em">' . $rows . '</div></div>';
        };

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . '<svg class="sv" viewBox="0 0 20 600" preserveAspectRatio="none" style="position:absolute;left:858px;top:250px;width:16px;height:580px;color:var(--rule2)"><g stroke-width="3"><path d="M10 0 Q4 300 11 600"/></g></svg>'
            . $this->zone(self::X0, 240, 600, 610, $col($left, $lmark, $lclass, 'l'))
            . $this->zone(920, 240, 600, 610, $col($right, $rmark, $rclass, 'r'));
    }

    public function proscons(array $d): string
    {
        $plus = fn($s) => $this->svg('<path d="M50 14 Q52 50 50 86"/><path d="M14 52 Q50 48 86 50"/>', '0 0 100 100', 'bullet good', 9);
        $minus = fn($s) => $this->svg('<path d="M14 52 Q50 46 86 50"/>', '0 0 100 100', 'bullet red', 9);

        return $this->twocols($d, $this->lr($d, 'left', 'Ưu điểm'), $this->lr($d, 'right', 'Nhược điểm'), $plus, $minus, '', '');
    }

    public function dosdonts(array $d): string
    {
        return $this->twocols($d, $this->lr($d, 'left', 'Nên'), $right = $this->lr($d, 'right', 'Không nên'), fn($s) => $this->tick($s, 'good'), $this->is_dont($right['label']) ? fn($s) => $this->cross($s) : fn($s) => $this->tick($s, 'good'), '', '');
    }

    public function beforeafter(array $d): string
    {
        $left = $this->lr($d, 'left', 'Trước');
        $right = $this->lr($d, 'right', 'Sau');
        $card = function (array $side, string $bg, string $seed): string {
            $rows = '';
            foreach (array_slice($side['items'], 0, 5) as $line) {
                $rows .= '<div class="label" style="font-size:4.6em">– ' . $this->e($line) . '</div>';
            }

            return '<div class="note" style="background:' . $bg . ';height:100%"><span class="tape t"></span><div class="label" style="font-size:6em;margin-bottom:.6em">' . $this->e($side['label']) . '</div><div style="display:flex;flex-direction:column;gap:1.2em">' . $rows . '</div></div>';
        };

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0 + 10, 260, 540, 570, $card($left, '#fff', 'b'))
            . '<div style="position:absolute;left:790px;top:480px;color:var(--mark)">' . $this->arrow(150, 'ba') . '</div>'
            . $this->zone(980, 260, 530, 570, $card($right, 'var(--note)', 'a'));
    }

    public function decision(array $d): string
    {
        $items = $this->items($d, 4);
        $n = max(1, count($items));
        $branches = '';
        $lines = '';
        foreach ($items as $i => $item) {
            $branches .= '<div class="rough" style="min-width:0;padding:2.6em 2.4em;background:var(--sheet)">' . $this->frame('dc' . $i) . $this->text($item) . '</div>';
            $x = round((($i + 0.5) / $n) * 1300);
            $lines .= '<path d="M650 0 Q' . round((650 + $x) / 2 + $this->jitter('dl' . $i, 30)) . ' 40 ' . $x . ' 92"/><path d="M' . ($x - 16) . ' 70 L' . $x . ' 94 L' . ($x + 14) . ' 70"/>';
        }

        return $this->holes()
            . $this->zone(self::X0, 40, 1300, 130, $this->title($d))
            . $this->zone(430, 180, 740, 170, '<div class="rough paperobj" style="padding:2em 3em;background:var(--note);text-align:center">' . $this->frame('dq') . '<div class="label" style="font-size:4.6em">' . $this->e($d['question'] ?? '') . '</div></div>')
            . '<svg class="sv" viewBox="0 0 1300 100" style="position:absolute;left:200px;top:362px;width:1300px;height:100px;color:var(--mark)"><g stroke-width="4">' . $lines . '</g></svg>'
            . $this->zone(self::X0, 480, 1300, 370, '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:3em">' . $branches . '</div>');
    }

    // ─── Số liệu ───────────────────────────────────────────────────────────────

    public function bigstat(array $d): string
    {
        $w = $this->textw($d, 860);
        $inner = '<div class="num" style="font-family:var(--f-title);font-size:24em;line-height:1.05;color:var(--ink)"><span class="hl">' . $this->e($d['value'] ?? '') . '</span>'
            . (($d['unit'] ?? '') !== '' ? '<span style="font-size:.36em;margin-left:.2em">' . $this->e($d['unit']) . '</span>' : '') . '</div>'
            . '<p class="label" style="font-size:5em;margin-top:.4em">' . $this->e($d['label'] ?? '') . '</p>'
            . (($d['source'] ?? '') !== '' ? '<p class="detail" style="margin-top:1.4em">' . $this->e($d['source']) . '</p>' : '');

        return $this->holes()
            . $this->snap($d, 1110, 170, 380, 450, 3.2)
            . $this->zone(self::X0, 90, $w, 720, $inner, 'mid');
    }

    public function stats(array $d): string
    {
        $items = $this->items($d, 4);
        $size = 13 * $this->stat_scale($items);
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div style="min-width:0"><div class="num mark" style="font-family:var(--f-title);font-size:' . round($size, 1) . 'em;line-height:1.1;white-space:nowrap">' . $this->e($item['value'] ?? '') . '</div>'
                . '<div style="color:var(--mark);margin:.6em 0 1.8em">' . $this->squiggle(180) . '</div><div style="font-size:.8em">' . $this->text($item) . '</div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 60, 1300, 170, $this->title($d))
            . $this->zone(self::X0, 280, 1300, 560, '<div style="display:grid;grid-template-columns:repeat(' . count($items) . ',minmax(0,1fr));gap:4em">' . $cells . '</div>', 'mid');
    }

    public function chart(array $d): string
    {
        $items = $this->items($d, 6);
        $max = max(1, ...array_map(fn($i) => $this->amount($i['value'] ?? 0), $items ?: [['value' => 1]]));
        $rows = '';
        foreach ($items as $i => $item) {
            $v = $this->amount($item['value'] ?? 0);
            $rows .= '<div style="display:grid;grid-template-columns:' . ($this->place === 'side' ? 20 : 30) . 'em minmax(0,1fr);align-items:center;gap:2.4em">'
                . '<div class="label" style="font-size:3.6em;text-align:right">' . $this->e($item['label']) . '</div>'
                . '<div style="display:flex;align-items:center;gap:1.4em"><div class="rough" style="height:5.4em;flex:none;width:' . $this->bar_width($d, $v / $max, 3.6) . ';background:repeating-linear-gradient(-45deg,var(--hi) 0 10px,transparent 10px 18px)">' . $this->frame('ch' . $i) . '</div>'
                . '<span class="label mark" style="font-size:4.4em;white-space:nowrap">' . $this->e($this->with_unit($item['value'] ?? '', $d['unit'] ?? '')) . '</span></div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 170, $this->title($d))
            . $this->zone(self::X0, 250, 1300, 600, '<div style="display:flex;flex-direction:column;gap:2.6em">' . $rows . '</div>');
    }

    public function pricetable(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 6) as $item) {
            $rows .= '<div><div style="display:flex;align-items:baseline;gap:1em"><span class="label" style="flex:none;max-width:70%">' . $this->e($item['label']) . '</span>'
                . '<span style="flex:1;border-bottom:4px dotted var(--rule2);transform:translateY(-.5em)"></span>'
                . '<span class="label mark" style="flex:none">' . $this->e($item['value'] ?? '') . '</span></div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->holes()
            . $this->snap($d, 1085, 200, 410, 500, 3.4, 't')
            . $this->zone(self::X0, 50, $this->textw($d, 880), 170, $this->title($d))
            . $this->zone(self::X0, 250, $this->textw($d, 815), 600, '<div class="list" style="gap:2.4em">' . $rows . '</div>');
    }

    // ─── Hiểu đúng, cảnh báo ───────────────────────────────────────────────────

    public function myths(array $d): string
    {
        $left = (string) ($d['left']['label'] ?? 'Lầm tưởng');
        $right = (string) ($d['right']['label'] ?? 'Sự thật');
        $rows = '<div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr);gap:4em;margin-bottom:1em"><div class="label" style="font-size:5em;color:var(--red)">' . $this->e($left) . '</div><div class="label" style="font-size:5em;color:var(--good)">' . $this->e($right) . '</div></div>';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 3) as $i => $pair) {
            $pair = array_values((array) $pair);
            $rows .= '<div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr);gap:4em;align-items:center;padding:1.6em 0;border-top:2px solid var(--rule)">'
                . '<div class="row" style="align-items:center">' . $this->cross('my' . $i) . '<div class="label" style="font-size:4.4em;color:var(--pencil);text-decoration:line-through;text-decoration-color:rgba(207,75,66,.7);text-decoration-thickness:3px">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<div class="row" style="align-items:center">' . $this->tick('mf' . $i, 'good') . '<div class="label" style="font-size:4.4em">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 1300, 610, $rows);
    }

    public function warning(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 6) as $i => $item) {
            $rows .= '<div class="row"><span class="ring" style="width:4.8em;height:4.8em;color:var(--red)">' . $this->svg('<path d="' . $this->curve(array_map(fn($k) => [50 + cos(deg2rad(-90 + $k * 16)) * 42, 50 + sin(deg2rad(-90 + $k * 16)) * 42], range(0, 24))) . '"/>', '0 0 100 100', '', 6) . '<b class="num" style="font-size:3.4em;color:var(--red)">!</b></span>' . $this->text($item) . '</div>';
        }
        $tri = $this->svg('<path d="M50 8 Q30 46 8 88 Q50 92 92 87 Q72 48 50 8 Z"/><path d="M50 34 L50 62"/><path d="M50 74 L50 76"/>', '0 0 100 100', '', 5, 'style="width:12em;height:12em;color:var(--red);flex:none"');

        return $this->holes()
            . $this->snap($d, 1085, 200, 415, 510, -3, 't')
            . $this->zone(self::X0, 40, $this->textw($d, 880), 190, '<div style="display:flex;align-items:center;gap:2.4em">' . $tri . '<div style="font-size:.82em">' . $this->title($d) . '</div></div>')
            . $this->zone(self::X0, 260, $this->textw($d, 870), 590, '<div class="list" style="gap:2.2em">' . $rows . '</div>');
    }

    public function signs(array $d): string
    {
        $items = $this->items($d, 6);
        if (($d['photo'] ?? '') === '') {
            return $this->tips($d);
        }
        $half = (int) ceil(count($items) / 2);
        $side = function (array $list, string $align, string $seed): string {
            $out = '';
            foreach ($list as $i => $item) {
                $out .= '<div style="text-align:' . $align . '">' . $this->text($item) . '</div>';
            }
            return '<div class="list" style="gap:3.6em">' . $out . '</div>';
        };

        return $this->holes()
            . $this->snap($d, 600, 200, 420, 500, -2)
            . $this->zone(self::X0, 40, 1300, 140, $this->title($d))
            . $this->zone(self::X0, 210, 340, 620, $side(array_slice($items, 0, $half), 'right', 'l'))
            . $this->zone(1100, 210, 420, 620, $side(array_slice($items, $half), 'left', 'r'))
            . '<div style="position:absolute;left:545px;top:440px;color:var(--mark)">' . $this->arrow(70, 'sl') . '</div>'
            . '<div style="position:absolute;left:1032px;top:440px;color:var(--mark);transform:scaleX(-1)">' . $this->arrow(70, 'sr') . '</div>';
    }

    public function causes(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $rows .= '<div class="rough" style="padding:1.8em 2.4em;background:var(--sheet)">' . $this->frame('cs' . $i) . $this->text($item) . '</div>';
        }
        $brace = '<svg class="sv" viewBox="0 0 60 600" preserveAspectRatio="none" style="position:absolute;left:850px;top:250px;width:60px;height:580px;color:var(--ink)"><g stroke-width="4"><path d="M6 4 Q32 8 30 150 Q30 280 54 300 Q30 320 30 450 Q32 592 6 596"/></g></svg>';

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 620, 610, '<div class="list" style="gap:2em">' . $rows . '</div>')
            . $brace
            . '<div style="position:absolute;left:920px;top:510px;color:var(--mark)">' . $this->arrow(100, 'ca') . '</div>'
            . $this->zone(1040, 300, 480, 470, '<div class="note" style="transform:rotate(1.8deg)"><span class="tape t"></span><div class="label" style="font-size:5.4em">' . $this->e($d['label'] ?? '') . '</div>' . (($d['sub'] ?? '') !== '' ? '<div class="detail" style="margin-top:.6em">' . $this->e($d['sub']) . '</div>' : '') . '</div>');
    }

    public function mistakes(array $d): string
    {
        $rows = '';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 4) as $i => $pair) {
            $pair = array_values((array) $pair);
            $rows .= '<div style="display:grid;grid-template-columns:minmax(0,1fr) 9em minmax(0,1.15fr);align-items:center;gap:1.6em;padding:1.4em 0;border-bottom:2px solid var(--rule)">'
                . '<div class="row" style="align-items:center">' . $this->cross('ms' . $i) . '<div class="label" style="font-size:4.4em;color:var(--pencil)">' . $this->e($pair[0] ?? '') . '</div></div>'
                . '<div style="color:var(--mark)">' . $this->arrow(84, 'ma' . $i) . '</div>'
                . '<div class="row" style="align-items:center">' . $this->tick('mt' . $i, 'good') . '<div class="label" style="font-size:4.4em">' . $this->e($pair[1] ?? '') . '</div></div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 1300, 610, $rows);
    }

    // ─── Tiếng nói, hỏi đáp ────────────────────────────────────────────────────

    public function quote(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $marks = $this->svg('<path d="M30 20 Q10 30 12 56 Q14 70 28 70 Q40 68 38 56 Q36 46 24 48"/><path d="M76 20 Q56 30 58 56 Q60 70 74 70 Q86 68 84 56 Q82 46 70 48"/>', '0 0 100 90', '', 5, 'style="width:15em;height:13em;color:var(--mark);display:block"');
        $by = trim(($q['by'] ?? '') . (($q['role'] ?? '') !== '' ? ', ' . $q['role'] : ''));

        return $this->holes()
            . $this->zone(230, 90, 1240, 720, $marks
                . '<p class="title" style="font-size:7.2em;line-height:1.32;margin-top:.2em">' . $this->e($q['text'] ?? '') . '</p>'
                . ($by !== '' ? '<div style="display:flex;align-items:center;gap:1.6em;margin-top:2.6em"><span style="width:5em;border-top:3px solid var(--ink)"></span><span class="label" style="font-size:4.2em">' . $this->e($by) . '</span></div>' : ''), 'mid');
    }

    public function faq(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 3) as $i => $item) {
            $rows .= '<div class="row"><span class="ring" style="width:6.4em;height:6.4em">' . $this->svg('<path d="' . $this->curve(array_map(fn($k) => [50 + cos(deg2rad(-80 + $k * 16)) * 42, 50 + sin(deg2rad(-80 + $k * 16)) * 42], range(0, 24))) . '"/>', '0 0 100 100', '', 4) . ($this->lu($item['icon'] ?? '', 'width:3.4em;height:3.4em;color:var(--ink);position:relative', 2) ?: '<b class="num">?</b>') . '</span>'
                . '<div class="txt"><div class="label" style="font-size:4.8em">' . $this->e($item['label']) . '</div>'
                . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3em;color:var(--ink);margin-top:.5em">' . $this->e($item['detail']) . '</div>' : '') . '</div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 1300, 610, '<div class="list ruled" style="gap:2.8em">' . $rows . '</div>');
    }

    public function review(array $d): string
    {
        $q = (array) ($d['quote'] ?? []);
        $stars = '';
        for ($i = 0; $i < min(5, (int) ($d['rating'] ?? 0)); $i++) {
            $stars .= $this->star('rv' . $i, '');
        }
        $photo = ($d['photo'] ?? '') !== '';
        $x = $photo ? 720 : 330;

        return $this->holes()
            . $this->snap($d, 210, 170, 420, 520, -3.4)
            . $this->zone($x, 110, $photo ? 790 : 1000, 680, '<div class="note" style="padding:5em 4.4em;transform:rotate(1.2deg)"><span class="tape t"></span>'
                . ($stars !== '' ? '<div style="display:flex;gap:.6em;margin-bottom:2em;font-size:1.3em">' . $stars . '</div>' : '')
                . '<p class="label" style="font-size:5.4em;line-height:1.3">' . $this->e($q['text'] ?? '') . '</p>'
                . (($q['by'] ?? '') !== '' ? '<p class="detail" style="font-size:3em;margin-top:1.4em;color:var(--ink)">– ' . $this->e(trim($q['by'] . (($q['role'] ?? '') !== '' ? ', ' . $q['role'] : ''))) . '</p>' : '') . '</div>', 'mid');
    }

    // ─── Kết bài, tra cứu ──────────────────────────────────────────────────────

    public function conclusion(array $d): string
    {
        $rows = '';
        foreach ($this->items($d, 3) as $i => $item) {
            $rows .= '<div class="row" style="align-items:center">' . $this->tick('cl' . $i) . $this->text($item) . '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 1300, 300, '<p class="title" style="font-size:7.4em;line-height:1.3"><span class="hl">' . $this->e($d['sub'] ?? '') . '</span></p>')
            . ($rows !== '' ? $this->zone(self::X0, 580, 1300, 270, '<div class="cols2" style="grid-template-columns:repeat(' . min(3, count($this->items($d, 3))) . ',minmax(0,1fr))">' . $rows . '</div>') : '');
    }

    public function cta(array $d): string
    {
        $w = $this->textw($d, 860);

        return $this->holes()
            . $this->snap($d, 1110, 180, 380, 460, 3)
            . $this->zone(self::X0, 90, $w, 720, $this->title($d) . $this->sub($d)
                . (($d['action'] ?? '') !== '' ? '<div style="display:flex;align-items:center;gap:2em;margin-top:3.4em"><div class="rough paperobj" style="display:inline-block;padding:1.4em 3em;background:var(--note)">' . $this->frame('ct') . '<span class="label" style="font-size:5em">' . $this->e($d['action']) . '</span></div>'
                    . '<span style="color:var(--mark);transform:scaleX(-1) rotate(10deg)">' . $this->arrow(120, 'cta') . '</span></div>' : '')
                . (($d['contact'] ?? '') !== '' ? '<p class="label mark" style="font-size:4.4em;margin-top:1.6em">' . $this->e($d['contact']) . '</p>' : ''), 'mid');
    }

    public function cheatsheet(array $d): string
    {
        $items = $this->items($d, 12);
        $cols = count($items) > 8 ? 4 : (count($items) > 4 ? 3 : 2);
        $cells = '';
        foreach ($items as $i => $item) {
            $cells .= '<div class="rough" style="padding:2em 2.2em;background:var(--sheet);min-width:0">' . $this->frame('cs' . $i)
                . '<div class="label mark" style="font-size:4.4em">' . $this->e($item['value'] ?? '') . '</div>'
                . '<div class="detail" style="color:var(--ink);font-size:2.6em">' . $this->e($item['label']) . '</div></div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 240, 1300, 610, '<div style="display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:2.8em">' . $cells . '</div>');
    }

    public function places(array $d): string
    {
        $items = $this->items($d, 5);
        $n = max(1, count($items));
        $cells = '';
        foreach ($items as $i => $item) {
            $pin = $this->svg('<path d="M50 92 Q22 58 22 38 Q22 12 50 10 Q78 12 78 38 Q78 58 50 92 Z"/><path d="M50 28 Q60 30 60 38 Q58 48 50 48 Q40 46 41 38 Q42 29 50 28"/>', '0 0 100 100', '', 6, 'style="width:7em;height:7em;color:var(--red);display:block;margin:0 auto 1em"');
            // Đường nối đi từ ghim này sang ghim kế, chỉ nằm trong khoảng giữa hai ghim nên không cắt qua chữ.
            $route = $i < $n - 1 ? '<svg viewBox="0 0 100 100" preserveAspectRatio="none" style="position:absolute;left:calc(50% + 4.6em);top:' . ($i % 2 ? -5.5 : 3.5) . 'em;width:calc(100% - 6.2em);height:9em;overflow:visible"><path d="M0 ' . ($i % 2 ? '100 C40 100 60 0 100 0' : '0 C40 0 60 100 100 100') . '" fill="none" stroke="var(--rule2)" stroke-width="4" stroke-dasharray="12 12" vector-effect="non-scaling-stroke"/></svg>' : '';
            $cells .= '<div style="position:relative;min-width:0;text-align:center;margin-top:' . ($i % 2 ? 9 : 0) . 'em">' . $route . $pin
                . '<div class="label">' . $this->e($item['label']) . '</div>'
                . (($item['value'] ?? '') !== '' ? '<div class="detail mark" style="margin-top:.3em">' . $this->e($item['value']) . '</div>' : '')
                . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
        }

        return $this->holes()
            . $this->zone(self::X0, 50, 1300, 160, $this->title($d))
            . $this->zone(self::X0, 270, 1300, 580, '<div style="display:grid;grid-template-columns:repeat(' . $n . ',minmax(0,1fr));gap:3em">' . $cells . '</div>');
    }
}
