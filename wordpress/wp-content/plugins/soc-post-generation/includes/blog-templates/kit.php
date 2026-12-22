<?php

/**
 * Bộ khung cho các catalog ảnh blog: dựng sẵn cấu trúc của 36 dạng, mỗi dạng nhiều biến thể bố cục.
 * Catalog con quyết định ba thứ để không giống nhau:
 *   layout()   chỗ đặt ảnh, tiêu đề, nội dung trên khung 1600 × 900 cho từng nhóm dạng;
 *   variants() biến thể bố cục của từng dạng (ví dụ timeline: h ngang, v dọc, cards thẻ);
 *   look()     CSS chất liệu: chữ, thẻ, dấu số, khung ảnh. Cần khác hẳn thì ghi đè luôn hàm dạng.
 */
abstract class SPG_Blog_Catalog_Kit extends SPG_Blog_Catalog
{
    /** Khung của ảnh đang dựng: pic, head, body, full, left, right là [x, y, rộng, cao] theo px. */
    protected array $L = [];

    protected string $group = '';

    /**
     * Chỗ đặt các khối theo nhóm dạng: hero (bìa, con số, đánh giá, kêu gọi), list (danh sách có ảnh lớn),
     * small (dạng ngang cần rộng, ảnh ngang ở góc trên phải), tall (danh sách có ảnh dọc 9:16), signs (ảnh giữa, ý hai bên).
     */
    abstract protected function layout(string $form, string $group, bool $has): array;

    abstract protected function look(): string;

    protected function variants(): array
    {
        return [];
    }

    /** Dạng xếp ngang cần đủ bề rộng: ảnh ngang ở góc trên phải, nội dung bên dưới. */
    protected function small_forms(): array
    {
        return ['types', 'flow', 'timeline', 'stats'];
    }

    /** Dạng xếp dọc: ảnh lớn ở ô dọc, AI vẽ ảnh 9:16. */
    public function tall_forms(): array
    {
        return ['contents', 'recipe', 'schedule', 'places'];
    }

    /** Hoạ tiết nền của catalog, nằm dưới ảnh và chữ. */
    protected function deco(string $form, bool $has): string
    {
        return '';
    }

    protected function shot(array $d, array $r): string
    {
        $kind = $this->edge_kind($d, $r);
        if ($kind !== '') {
            return $this->edge_photo($d, $r, $kind, 'var(--edge,var(--acc))');
        }

        return '<div class="shot g-' . $this->group . '" style="' . $this->rect($r) . '">' . $this->photo($d) . '</div>';
    }

    public function brand_vars(): array
    {
        return ['bg' => '--bg', 'ink' => '--ink', 'muted' => '--muted', 'accent' => '--acc'];
    }

    public function modes(): array
    {
        return ['light', 'tint', 'dark'];
    }

    public function render(string $form, array $d, string $place = ''): string
    {
        $has = ($d['photo'] ?? '') !== '';
        $this->place = $has ? $place : '';
        $this->group = match (true) {
            in_array($form, ['cover', 'bigstat', 'review', 'cta'], true) => 'hero',
            in_array($form, ['takeaways', 'topn', 'tips', 'steps', 'pricetable', 'warning'], true) => 'list',
            in_array($form, $this->small_forms(), true) => 'small',
            $form === 'signs' => 'signs',
            default => 'tall',
        };
        $this->L = $this->layout($form, $this->group, $has) + [
            'pic' => null, 'head' => [130, 60, 1340, 170], 'body' => [130, 250, 1340, 600], 'full' => [130, 80, 1340, 740],
            'left' => [130, 230, 410, 620], 'right' => [1060, 230, 410, 620],
        ];

        return $this->deco($form, $has) . ($has && $this->L['pic'] ? $this->shot($d, $this->L['pic']) : '') . $this->$form($d);
    }

    /**
     * Bộ màu dùng chung: màu nhấn theo ảnh, đủ đậm để đọc trên nền. $over ghi đè màu riêng của catalog.
     * Sắc vàng và lục nhìn sáng hơn nên hạ độ sáng để chữ màu nhấn vẫn đọc rõ.
     */
    protected function tones(float $h, float $s, string $mode, array $over = [], int $gray_hue = 210, int $sat = 62): array
    {
        $hh = $s < 0.18 ? $gray_hue : (int) round($h);
        $warm = $hh >= 38 && $hh <= 190;
        $t = $mode === 'dark' ? [
            '--bg' => "hsl({$hh},18%,13%)", '--card' => "hsl({$hh},14%,20%)", '--ink' => '#F5F4F0', '--muted' => 'rgba(245,244,240,.72)',
            '--line' => 'rgba(245,244,240,.2)', '--acc' => "hsl({$hh},{$sat}%," . ($warm ? 60 : 70) . '%)', '--on' => '#16181C',
            '--acc-t' => "hsl({$hh},26%,27%)", '--acc-m' => "hsl({$hh},24%,45%)",
            '--warn' => '#FF9A84', '--warn-t' => 'rgba(255,154,132,.15)', '--ok' => '#7FD6A5', '--ok-t' => 'rgba(127,214,165,.15)',
        ] : [
            '--bg' => $mode === 'tint' ? "hsl({$hh},42%,88%)" : "hsl({$hh},20%,96%)", '--card' => '#FFFFFF', '--ink' => '#1B2430', '--muted' => '#465160',
            '--line' => 'rgba(27,36,48,.17)', '--acc' => "hsl({$hh},{$sat}%," . ($warm ? 31 : 42) . '%)', '--on' => '#FFFFFF',
            '--acc-t' => "hsl({$hh},56%,90%)", '--acc-m' => "hsl({$hh},38%,74%)",
            '--warn' => '#B23A2A', '--warn-t' => '#FBE7E2', '--ok' => '#23754A', '--ok-t' => '#DFF1E6',
        ];
        foreach ($over as $name => $value) {
            $t[$name] = str_replace('{h}', (string) $hh, $value);
        }

        return $t;
    }

    public function css(): string
    {
        return <<<'CSS'
.stage{background:var(--bg);color:var(--ink)}
.zone.top{justify-content:flex-start}
.title{font-family:var(--f-title);font-weight:700;font-size:8em;line-height:1.18;color:var(--ink)}
.title.xl{font-size:11.6em;line-height:1.14}
.sub{font-size:3.4em;line-height:1.55;color:var(--muted);margin-top:1em}
.label{font-family:var(--f-x);font-weight:700;font-size:3.7em;line-height:1.36;color:var(--ink)}
.detail{font-size:2.9em;line-height:1.5;color:var(--muted);margin-top:.25em}
.big{font-family:var(--f-title);font-weight:700;line-height:1.14;color:var(--acc)}
.txt{min-width:0;flex:1}.list{display:flex;flex-direction:column;gap:2em;min-width:0}.num,.lead .big{white-space:nowrap}
.chvs{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);grid-template-rows:auto auto}.chv{display:flex;align-items:center;min-height:12em;min-width:0}
.row{display:flex;align-items:center;gap:2.2em;min-width:0}
.rule>*{padding-bottom:2em;border-bottom:2px solid var(--line)}.rule>:last-child{border-bottom:0;padding-bottom:0}
.g{display:grid;gap:2.6em;min-width:0}
.c{background:var(--card);border-radius:2em;padding:3em 3.4em;min-width:0}
.c.a{background:var(--acc-t)}.c.w{background:var(--warn-t)}.c.k{background:var(--ok-t)}
.mk{flex:none;width:5.6em;height:5.6em;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--acc-t);color:var(--acc);color:color-mix(in srgb,var(--acc) 72%,var(--ink))}
.mk b{font-family:var(--f-title);font-weight:700;font-size:3.1em;line-height:1}.mk svg{width:52%;height:52%}
.mk.f{background:var(--acc);color:var(--on)}.mk.w{background:var(--warn-t);color:var(--warn)}.mk.k{background:var(--ok-t);color:var(--ok)}
.tag{display:inline-block;border-radius:999px;padding:.4em 1.2em;background:var(--acc-t);color:var(--ink);font-family:var(--f-x);font-weight:700;font-size:3.1em}
.lead{display:flex;align-items:baseline;gap:1em}.lead i{flex:1;min-width:2em;border-bottom:.2em dotted var(--muted);transform:translateY(-.35em)}
.solid{background:var(--acc);border-radius:2em;padding:2.2em 4em}.solid .label{color:var(--on)}
.rail{position:relative}.rail>.ln{position:absolute;left:2.65em;top:3em;bottom:3em;border-left:.3em solid var(--acc-m)}.rail .mk{position:relative;z-index:1}
.bar{height:5em;background:var(--acc-m);border-radius:.6em;min-width:.8em}.bar.t{background:var(--acc)}
.shot{position:absolute}.shot .ph{inset:0}

CSS . $this->look();
    }

    // ─── Khối và dấu ───────────────────────────────────────────────────────────

    protected function rect(array $r): string
    {
        return "left:{$r[0]}px;top:{$r[1]}px;width:{$r[2]}px;height:{$r[3]}px;";
    }

    protected function head(array $d): string
    {
        return ($d['title'] ?? '') !== '' ? $this->zone(...[...$this->L['head'], $this->title($d), 'top hd']) : '';
    }

    protected function body(string $inner, string $class = ''): string
    {
        return $this->zone(...[...$this->L['body'], $inner, $class]);
    }

    protected function full(string $inner, string $class = ''): string
    {
        return $this->zone(...[...$this->L['full'], $inner, 'fl ' . $class]);
    }

    /** Bề rộng vùng nội dung: quyết định số cột. */
    protected function w(): int
    {
        return (int) $this->L['body'][2];
    }

    protected function v(string $form, string $default): string
    {
        return $this->variants()[$form] ?? $default;
    }

    protected function mk(string $inner, string $class = ''): string
    {
        return '<span class="mk ' . $class . '">' . $inner . '</span>';
    }

    protected function no(int $n, string $class = ''): string
    {
        return $this->mk('<b>' . $n . '</b>', 'n ' . $class);
    }

    protected function sign(string $kind, string $class = ''): string
    {
        $p = ['check' => 'M4 13l5 5L20 6', 'cross' => 'M6 6l12 12M18 6L6 18', 'plus' => 'M12 4v16M4 12h16', 'minus' => 'M4 12h16', 'bang' => 'M12 4v10M12 19.5v.5', 'arrow' => 'M4 12h16M14 6l6 6-6 6', 'pin' => 'M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.500C5 14.800 12 21 12 21zM12 8.500v2'][$kind];

        return $this->mk('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="' . $p . '"/></svg>', $class);
    }

    /** Icon AI chọn; không có icon hợp thì dùng dấu tròn trung tính cho thẳng hàng. */
    protected function ico(array $item, string $class = ''): string
    {
        return $this->mk($this->lu($item['icon'] ?? '') ?: '<span style="width:30%;height:30%;border-radius:inherit;background:currentColor"></span>', $class);
    }

    protected function g(string $cols, string $inner, string $style = ''): string
    {
        return '<div class="g" style="grid-template-columns:' . (is_numeric($cols) ? 'repeat(' . max(1, (int) $cols) . ',minmax(0,1fr))' : $cols) . ';' . $style . '">' . $inner . '</div>';
    }

    protected function side(array $d, string $key, string $default): array
    {
        $s = (array) ($d[$key] ?? []);

        return ['label' => (string) (($s['label'] ?? '') ?: $default), 'items' => array_slice(array_values(array_filter((array) ($s['items'] ?? []), 'strlen')), 0, 5)];
    }

    protected function number(mixed $v): float
    {
        return $this->amount($v);
    }

    /** "2 thìa mật ong" → ["Mật ong", "2 thìa"]. */
    protected function ingredient(string $line): array
    {
        $units = 'g|kg|gram|ml|l|lít|thìa|muỗng|chén|bát|cốc|ly|quả|trái|củ|lát|nhánh|tép|cây|lá|gói|hộp|miếng|nắm|chút|ít';
        $cap = static fn(string $t): string => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
        if (preg_match('/^((?:[\d.,\/½¼¾]+|một|hai|ba|bốn|năm|nửa)\s*(?:' . $units . ')?)\s+(.+)$/iu', trim($line), $m)) {
            return [$cap(trim($m[2])), trim($m[1])];
        }

        return [$cap(trim($line)), ''];
    }

    protected function lead(string $left, string $right, float $size = 4.2): string
    {
        return '<div class="lead srow"><span class="label">' . $this->e($left) . '</span><i></i><span class="big" style="font-size:' . $size . 'em;white-space:nowrap">' . $this->e($right) . '</span></div>';
    }

    /**
     * Danh sách ý. rows: hàng có kẻ ngăn; box: gom trong một thẻ; cards: mỗi ý một thẻ nằm ngang; grid: thẻ xếp lưới.
     * Số cột tính theo bề rộng thật của vùng nội dung.
     */
    protected function listing(array $items, callable $mark, string $style): string
    {
        $n = count($items);
        $w = $this->w();
        $cols = match ($style) {
            'rows' => 1,
            'grid' => $w > 1100 ? ($n === 3 || $n > 4 ? 3 : 2) : ($n <= 3 || $w < 700 ? 1 : 2),
            default => $n > 4 && $w > 860 ? 2 : 1,
        };
        $out = '';
        foreach ($items as $i => $item) {
            $stack = $style === 'grid' && $cols === 3;
            $row = '<div class="row it"' . ($stack ? ' style="flex-direction:column;align-items:flex-start;gap:1.6em"' : '') . '>' . $mark($item, $i) . $this->text($item) . '</div>';
            $last = $cols === 2 && $n % 2 && $i === $n - 1 ? 'grid-column:1/-1;' : '';
            $out .= in_array($style, ['cards', 'grid'], true) ? '<div class="c" style="display:flex;' . $last . ($style === 'cards' ? 'padding:2em 3em' : '') . '">' . $row . '</div>' : $row;
        }
        if ($style === 'rows') {
            return '<div class="list rule">' . $out . '</div>';
        }
        $grid = $this->g((string) $cols, $out, $style === 'box' ? 'gap:2.4em 4em' : 'gap:2.2em 2.6em');

        return $style === 'box' ? '<div class="c">' . $grid . '</div>' : $grid;
    }

    // ─── Mở đầu, tổng quan ─────────────────────────────────────────────────────

    public function cover(array $d): string
    {
        return $this->full($this->title($d, 'xl') . $this->sub($d));
    }

    public function takeaways(array $d): string
    {
        return $this->head($d) . $this->body($this->listing($this->items($d, 6), fn() => $this->sign('check', 'k'), $this->v('takeaways', 'rows')));
    }

    public function definition(array $d): string
    {
        $tags = '';
        foreach ($this->items($d, 4) as $item) {
            $tags .= '<span class="tag">' . $this->e($item['label']) . '</span>';
        }

        return $this->full('<div class="title term" style="font-size:14em;line-height:1.16">' . $this->e(($d['term'] ?? '') ?: ($d['title'] ?? '')) . '</div>'
            . '<p class="def" style="font-size:4.4em;line-height:1.5;margin-top:.7em">' . $this->e($d['sub'] ?? '') . '</p>'
            . ($tags !== '' ? '<div style="display:flex;flex-wrap:wrap;gap:1.4em;margin-top:3.6em">' . $tags . '</div>' : ''));
    }

    public function contents(array $d): string
    {
        return $this->head($d) . $this->body($this->listing($this->items($d, 6), fn($i, $k) => $this->no($k + 1), $this->v('contents', 'cards')));
    }

    // ─── Danh sách ─────────────────────────────────────────────────────────────

    public function topn(array $d): string
    {
        $items = $this->items($d, 5);
        $num = fn(int $i, string $size): string => '<span class="big rank" style="flex:none;min-width:.9em;font-size:' . $size . ';line-height:1;text-align:center;' . ($i ? 'color:var(--muted)' : '') . '">' . ($i + 1) . '</span>';
        if ($this->v('topn', 'rows') === 'podium' && count($items) > 2) {
            $rest = '';
            foreach (array_slice($items, 1) as $i => $item) {
                $rest .= '<div class="row">' . $num($i + 1, '6.4em') . $this->text($item) . '</div>';
            }
            $first = '<div class="c a first" style="display:flex;flex-direction:column;justify-content:center;gap:2em">' . $num(0, '16em') . '<div style="font-size:1.2em">' . $this->text($items[0]) . '</div></div>';

            return $this->head($d) . $this->body($this->g('minmax(0,.85fr) minmax(0,1.15fr)', str_replace('text-align:center', 'text-align:left', $first) . '<div class="list rule" style="align-self:center">' . $rest . '</div>', 'gap:4em'));
        }

        return $this->head($d) . $this->body($this->listing($items, fn($it, $i) => $num($i, '7.6em'), $this->v('topn', 'rows')));
    }

    public function benefits(array $d): string
    {
        return $this->head($d) . $this->body($this->listing($this->items($d, 6), fn($i) => $this->ico($i), $this->v('benefits', 'grid')));
    }

    public function tips(array $d): string
    {
        return $this->head($d) . $this->body($this->listing($this->items($d, 6), fn($i) => $this->ico($i), $this->v('tips', 'rows')));
    }

    public function checklist(array $d): string
    {
        return $this->head($d) . $this->body($this->listing($this->items($d, 8), fn() => $this->sign('check', 'f bx'), $this->v('checklist', 'box')));
    }

    public function types(array $d): string
    {
        $items = $this->items($d, 5);
        $out = '';
        if ($this->v('types', 'cols') === 'rows') {
            foreach ($items as $item) {
                $out .= '<div class="g" style="grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);gap:3em;align-items:center"><div class="row">' . $this->lu($item['icon'] ?? '', 'width:4.6em;height:4.6em;color:var(--acc)') . '<div class="big word" style="font-size:5em">' . $this->e($item['label']) . '</div></div><div class="detail" style="margin:0;font-size:3.2em;color:var(--ink)">' . $this->e($item['detail'] ?? '') . '</div></div>';
            }

            return $this->head($d) . $this->body('<div class="list rule">' . $out . '</div>');
        }
        foreach ($items as $item) {
            $out .= '<div class="c">' . $this->lu($item['icon'] ?? '', 'width:6.4em;height:6.4em;color:var(--acc);margin-bottom:1.8em', 1.8) . '<div class="big word" style="font-size:5em">' . $this->e($item['label']) . '</div><div class="detail" style="margin-top:.7em;font-size:3.1em;color:var(--ink)">' . $this->e($item['detail'] ?? '') . '</div></div>';
        }

        return $this->head($d) . $this->body($this->g((string) count($items), $out));
    }

    // ─── Quy trình, thời gian ──────────────────────────────────────────────────

    public function steps(array $d): string
    {
        $items = $this->items($d, 5);
        $kind = $this->v('steps', 'rail');
        // 5 bước trên lưới 2 cột: chữ nhỏ và lẻ một ô, nên xếp dọc.
        if ($kind === 'grid' && count($items) === 5 && $this->w() <= 1000) {
            $kind = 'rail';
        }
        $out = '';
        if ($kind === 'grid') {
            foreach ($items as $i => $item) {
                $out .= '<div class="c"><div class="big stp" style="font-size:9em;line-height:1">' . ($i + 1) . '</div><div style="margin-top:1.4em">' . $this->text($item) . '</div></div>';
            }

            return $this->head($d) . $this->body($this->g((string) (count($items) === 3 && $this->w() > 1000 ? 3 : (count($items) > 4 && $this->w() > 1000 ? 5 : ($this->w() > 1200 ? count($items) : 2))), $out));
        }
        foreach ($items as $i => $item) {
            $row = '<div class="row it">' . $this->no($i + 1, $i ? '' : 'f') . $this->text($item) . '</div>';
            $out .= $kind === 'stairs' ? '<div class="c" style="margin-left:' . ($i * 4.4) . 'em;margin-right:' . ((count($items) - 1 - $i) * 4.4) . 'em;padding:1.9em 2.8em">' . $row . '</div>' : $row;
        }

        return $this->head($d) . $this->body($kind === 'rail' ? '<div class="rail"><span class="ln"></span><div class="list" style="gap:2.4em">' . $out . '</div></div>' : '<div class="list" style="gap:1.6em">' . $out . '</div>');
    }

    public function flow(array $d): string
    {
        $items = $this->items($d, 5);
        $n = count($items);
        $kind = $this->v('flow', 'cards');
        $out = '';
        if ($kind === 'down') {
            foreach ($items as $i => $item) {
                $out .= '<div class="row it">' . $this->no($i + 1, 'f') . '<div class="g txt" style="grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:3em;align-items:center"><div class="big word" style="font-size:4.8em">' . $this->e($item['label']) . '</div><div class="detail" style="margin:0;font-size:3.2em">' . $this->e($item['detail'] ?? '') . '</div></div></div>';
            }

            return $this->head($d) . $this->body('<div class="rail"><span class="ln"></span><div class="list" style="gap:3em">' . $out . '</div></div>');
        }
        foreach ($items as $i => $item) {
            $detail = ($item['detail'] ?? '') !== '' ? '<div class="detail" style="margin-top:.8em;font-size:3.1em">' . $this->e($item['detail']) . '</div>' : '';
            $name = '<div class="big word" style="font-size:' . ($n > 4 ? 4 : 4.8) . 'em;';
            if ($kind === 'chevron') {
                $out .= '<div style="display:grid;grid-template-rows:subgrid;grid-row:span 2;min-width:0"><div class="chv' . ($i ? '' : ' t') . '">' . $name . 'color:inherit">' . $this->e($item['label']) . '</div></div><div style="padding:1.6em 2.4em 0 ' . ($i ? 4.4 : 2.6) . 'em">' . $detail . '</div></div>';
            } elseif ($kind === 'line') {
                $out .= '<div style="flex:1;min-width:0;position:relative">' . ($i < $n - 1 ? '<span class="lk"></span>' : '') . $this->no($i + 1, 'f') . '<div style="padding:2.4em 2em 0 0">' . $name . '">' . $this->e($item['label']) . '</div>' . $detail . '</div></div>';
            } else {
                $out .= ($i ? '<div style="flex:none;align-self:center;font-size:.8em">' . $this->sign('arrow', 'f') . '</div>' : '')
                    . '<div class="c" style="flex:1;text-align:center;padding:3.4em 1.8em">' . $name . '">' . $this->e($item['label']) . '</div>' . $detail . '</div>';
            }
        }

        return $this->head($d) . $this->body($kind === 'chevron' ? '<div class="chvs">' . $out . '</div>' : '<div style="display:flex;align-items:stretch;gap:' . (($kind === 'line' ? '1em' : '1.2em')) . '">' . $out . '</div>');
    }

    public function timeline(array $d): string
    {
        $items = $this->items($d, 6);
        $n = max(1, count($items));
        $kind = $this->v('timeline', 'h');
        // Từ 5 mốc trở lên, hàng ngang bị chật và chữ nhỏ: xếp dọc.
        if ($kind === 'h' && $n > 4) {
            $kind = 'v';
        }
        $out = '';
        foreach ($items as $i => $item) {
            $value = '<div class="big num" style="font-size:' . ($kind === 'v' ? 6 : 6.8) . 'em;white-space:nowrap">' . $this->e($item['value'] ?? '') . '</div>';
            $out .= match ($kind) {
                'v' => '<div class="row" style="gap:3em"><div style="width:24%;text-align:right">' . $value . '</div><span class="dot' . ($i === $n - 1 ? ' t' : '') . '"></span>' . $this->text($item) . '</div>',
                'cards' => '<div class="c">' . $value . '<div style="margin-top:1.4em">' . $this->text($item) . '</div></div>',
                default => '<div style="min-width:0;padding-right:2.4em">' . $value . '<span class="dot' . ($i === $n - 1 ? ' t' : '') . '" style="display:block;margin:1.8em 0 2.2em"></span>' . $this->text($item) . '</div>',
            };
        }
        $css = '<style>.dot{flex:none;width:3em;height:3em;border-radius:50%;background:var(--bg);border:.5em solid var(--acc);position:relative;z-index:1}.dot.t{background:var(--acc)}</style>';

        return $css . $this->head($d) . $this->body(match ($kind) {
            'v' => '<div style="position:relative"><span class="tl" style="position:absolute;left:calc(24% + 4.35em);top:2em;bottom:2em;border-left:.3em solid var(--acc-m)"></span><div class="list" style="gap:2.6em">' . $out . '</div></div>',
            'cards' => $this->g((string) ($n > 4 ? 3 : $n), $out),
            default => '<div style="position:relative"><span class="tl" style="position:absolute;left:0;right:0;top:10.9em;border-top:.3em solid var(--acc-m)"></span>' . $this->g((string) $n, $out, 'gap:0') . '</div>',
        });
    }

    public function schedule(array $d): string
    {
        $items = $this->items($d, 7);
        $out = '';
        $n = count($items);
        if ($this->v('schedule', 'table') === 'cards') {
            $cols = $n <= 4 ? $n : ($n <= 6 ? 3 : 4);
            if ($this->w() < 1100) {
                $cols = $n === 3 ? 3 : 2;
            }
            foreach ($items as $i => $item) {
                $out .= '<div class="c"' . ($cols === 2 && $n % 2 && $i === $n - 1 ? ' style="grid-column:1/-1"' : '') . '><div class="big num" style="font-size:4.8em;white-space:nowrap">' . $this->e($item['value'] ?? '') . '</div><div style="margin-top:1.2em">' . $this->text($item) . '</div></div>';
            }

            return $this->head($d) . $this->body($this->g((string) $cols, $out, $this->w() < 1100 ? 'gap:1.8em 2.2em' : ''));
        }
        foreach ($items as $item) {
            $out .= '<div class="g" style="grid-template-columns:minmax(0,.55fr) minmax(0,1fr) minmax(0,1.1fr);gap:3em;align-items:center"><div class="big num" style="font-size:4.4em;white-space:nowrap">' . $this->e($item['value'] ?? '') . '</div><div class="label" style="font-size:4.1em">' . $this->e($item['label']) . '</div><div class="detail" style="margin:0;font-size:3.2em">' . $this->e($item['detail'] ?? '') . '</div></div>';
        }

        return $this->head($d) . $this->body('<div class="tb"><div class="list rule" style="gap:1.8em">' . $out . '</div></div>');
    }

    public function recipe(array $d): string
    {
        $ing = '';
        foreach (array_slice(array_values(array_filter((array) ($d['ingredients'] ?? []), 'strlen')), 0, 8) as $line) {
            [$name, $qty] = $this->ingredient((string) $line);
            $ing .= $qty !== '' ? $this->lead($name, $qty, 3.7) : '<div class="label">' . $this->e($name) . '</div>';
        }
        $steps = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $steps .= '<div class="row">' . $this->no($i + 1) . $this->text($item) . '</div>';
        }

        return $this->head($d) . $this->body($this->g($this->w() < 1100 ? '2' : 'minmax(0,.85fr) minmax(0,1.15fr)', '<div class="c a"><div class="big" style="font-size:4.6em;margin-bottom:.6em">Nguyên liệu</div><div class="list" style="gap:1.5em">' . $ing . '</div></div><div class="list" style="align-self:center;gap:2.6em">' . $steps . '</div>', 'gap:4.4em'));
    }

    // ─── So sánh, ra quyết định ────────────────────────────────────────────────

    /** So sánh hai bên: hai cột cùng màu, không tô đậm một bên để khỏi hiểu nhầm là lựa chọn được khuyên. */
    public function versus(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $rows = array_map(static fn($r) => array_values((array) $r), array_slice((array) ($d['rows'] ?? []), 0, 5));
        if ($this->v('versus', 'cards') === 'mirror') {
            $out = '<div class="g mir hd2" style="grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.6em"><div class="solid" style="text-align:center"><div class="big word" style="font-size:5.2em;color:var(--on)">' . $this->e($cols[0] ?? '') . '</div></div><div class="solid" style="text-align:center"><div class="big word" style="font-size:5.2em;color:var(--on)">' . $this->e($cols[1] ?? '') . '</div></div></div>';
            foreach ($rows as $r) {
                $out .= '<div class="mir" style="text-align:center"><div class="detail" style="margin:0 0 .2em;font-size:3.6em">' . $this->e($r[0] ?? '') . '</div><div class="g" style="grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:3em"><div class="label">' . $this->e($r[1] ?? '') . '</div><div class="label">' . $this->e($r[2] ?? '') . '</div></div></div>';
            }

            return $this->head($d) . $this->body('<div class="list rule" style="gap:1.6em">' . $out . '</div>');
        }
        $card = function (int $k) use ($cols, $rows): string {
            $out = '';
            foreach ($rows as $r) {
                $out .= '<div><div class="detail" style="margin:0;font-size:3.2em">' . $this->e($r[0] ?? '') . '</div><div class="label">' . $this->e($r[$k] ?? '') . '</div></div>';
            }

            return '<div class="c"><div class="big word" style="font-size:5.8em;margin-bottom:.5em">' . $this->e($cols[$k - 1] ?? '') . '</div><div class="list rule" style="gap:1.4em">' . $out . '</div></div>';
        };

        return $this->head($d) . $this->body($this->g('2', $card(1) . $card(2), 'gap:3em'));
    }

    public function matrix(array $d): string
    {
        $cols = array_values((array) ($d['cols'] ?? []));
        $n = max(1, count($cols));
        $grid = 'grid-template-columns:minmax(0,1.4fr) repeat(' . $n . ',minmax(0,1fr));gap:0 2.4em;align-items:center';
        $out = '<div class="g" style="' . $grid . '"><span></span>';
        foreach ($cols as $c) {
            $out .= '<div class="big word" style="font-size:4.4em">' . $this->e($c) . '</div>';
        }
        $out .= '</div>';
        foreach (array_slice((array) ($d['rows'] ?? []), 0, 6) as $row) {
            $row = array_values((array) $row);
            $out .= '<div class="g" style="' . $grid . '"><div class="label" style="font-size:3.2em">' . $this->e($row[0] ?? '') . '</div>';
            for ($i = 1; $i <= $n; $i++) {
                $low = mb_strtolower(trim((string) ($row[$i] ?? '')));
                $out .= '<div>' . match (true) {
                    in_array($low, ['✓', 'có', 'yes', 'x'], true) => '<div style="font-size:.85em">' . $this->sign('check', 'k') . '</div>',
                    in_array($low, ['✗', 'không', 'no', '-', '–', ''], true) => '<span style="display:block;width:2.6em;height:.4em;background:var(--muted);opacity:.5"></span>',
                    default => '<div class="label" style="font-size:3.4em">' . $this->e($row[$i]) . '</div>',
                } . '</div>';
            }
            $out .= '</div>';
        }

        return $this->head($d) . $this->body('<div class="tb"><div class="list rule" style="gap:1.7em">' . $out . '</div></div>');
    }

    /** Hai cột đối nhau. cards: thẻ nhạt; solid: hai mảng màu đặc; lines: chỉ có tiêu đề và vạch trên đầu cột. */
    protected function pair(array $d, array $l, array $r, array $ls, array $rs, string $kind): string
    {
        $col = function (array $side, array $st) use ($kind): string {
            [$cls, $var, $mark] = $st;
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div class="row">' . $this->sign($mark, $cls) . '<div class="label">' . $this->e($line) . '</div></div>';
            }
            $name = '<div class="big word" style="font-size:5.6em;color:var(--' . $var . ')">' . $this->e($side['label']) . '</div>';

            return match ($kind) {
                'lines' => '<div style="border-top:.8em solid var(--' . $var . ');padding-top:2.2em;min-width:0">' . $name . '<div class="list rule" style="margin-top:2.4em">' . $rows . '</div></div>',
                'solid' => '<div class="c sld" style="background:var(--' . $var . ')"><div class="big word" style="font-size:5.6em;color:var(--on)">' . $this->e($side['label']) . '</div><div class="list" style="margin-top:2.4em">' . str_replace(['class="label"', 'class="mk ' . $cls . '"'], ['class="label" style="color:var(--on)"', 'class="mk" style="background:var(--bg);color:var(--' . $var . ')"'], $rows) . '</div></div>',
                default => '<div class="c ' . $cls . '">' . $name . '<div class="list" style="margin-top:2.4em">' . $rows . '</div></div>',
            };
        };

        return $this->head($d) . $this->body($this->g('2', $col($l, $ls) . $col($r, $rs), 'gap:3em'));
    }

    public function proscons(array $d): string
    {
        return $this->pair($d, $this->side($d, 'left', 'Ưu điểm'), $this->side($d, 'right', 'Nhược điểm'), ['k', 'ok', 'plus'], ['w', 'warn', 'minus'], $this->v('proscons', 'cards'));
    }

    public function dosdonts(array $d): string
    {
        return $this->pair($d, $this->side($d, 'left', 'Nên'), $right = $this->side($d, 'right', 'Không nên'), ['k', 'ok', 'check'], $this->is_dont($right['label']) ? ['w', 'warn', 'cross'] : ['k', 'ok', 'check'], $this->v('dosdonts', 'cards'));
    }

    public function beforeafter(array $d): string
    {
        $col = function (array $side, bool $after): string {
            $rows = '';
            foreach ($side['items'] as $line) {
                $rows .= '<div><div class="label"' . ($after ? '' : ' style="color:var(--muted)"') . '>' . $this->e($line) . '</div></div>';
            }

            return '<div class="c' . ($after ? ' a' : ' b4') . '"><div class="big word" style="font-size:6.4em;margin-bottom:.5em;' . ($after ? '' : 'color:var(--muted)') . '">' . $this->e($side['label']) . '</div><div class="list rule" style="gap:1.6em">' . $rows . '</div></div>';
        };

        return $this->head($d) . $this->body('<div style="display:flex;align-items:stretch;gap:1.4em"><div style="flex:1;display:grid;min-width:0">' . $col($this->side($d, 'left', 'Trước'), false) . '</div><div style="align-self:center">' . $this->sign('arrow', 'f') . '</div><div style="flex:1;display:grid;min-width:0">' . $col($this->side($d, 'right', 'Sau'), true) . '</div></div>');
    }

    public function decision(array $d): string
    {
        $items = $this->items($d, 4);
        $n = count($items);
        $out = '';
        foreach ($items as $i => $item) {
            $out .= '<div style="position:relative;padding-top:5em;display:grid"><span class="br" style="position:absolute;top:0;left:' . ($i ? '-1.3em' : '50%') . ';right:' . ($i < $n - 1 ? '-1.3em' : '50%') . ';border-top:.3em solid var(--acc-m)"></span><span class="br" style="position:absolute;top:0;left:50%;height:5em;border-left:.3em solid var(--acc-m)"></span>'
                . '<div class="c" style="text-align:center;padding:2.8em 2em"><div class="big word" style="font-size:4.8em">' . $this->e($item['label']) . '</div><div class="detail" style="margin-top:.6em;font-size:3em;color:var(--ink)">' . $this->e($item['detail'] ?? '') . '</div></div></div>';
        }

        return $this->head($d) . $this->body('<div class="solid" style="text-align:center;margin:0 8%"><div class="label" style="font-size:4.2em">' . $this->e($d['question'] ?? '') . '</div></div><div style="height:4em;width:0;margin:0 auto;border-left:.3em solid var(--acc-m)"></div>' . $this->g((string) $n, $out));
    }

    // ─── Số liệu ───────────────────────────────────────────────────────────────

    public function bigstat(array $d): string
    {
        $len = mb_strlen(($d['value'] ?? '') . ($d['unit'] ?? ''));

        return $this->full('<div class="big num" style="font-size:' . ($len <= 4 ? 26 : ($len <= 7 ? 18 : 12)) . 'em;line-height:1.05;white-space:nowrap">' . $this->e($d['value'] ?? '') . '<span style="font-size:.45em">' . $this->e(trim((string) ($d['unit'] ?? ''))) . '</span></div>'
            . '<p class="title" style="font-size:5.4em;line-height:1.34;margin-top:.5em">' . $this->e($d['label'] ?? '') . '</p>'
            . (($d['source'] ?? '') !== '' ? '<p class="detail" style="margin-top:1.4em">' . $this->e($d['source']) . '</p>' : ''));
    }

    public function stats(array $d): string
    {
        $items = $this->items($d, 4);
        $kind = $this->v('stats', 'cards');
        $size = round(($kind === 'stack' ? 11 : 8) * $this->stat_scale($items) * min(1, $this->w() / 1340), 1);
        $out = '';
        foreach ($items as $i => $item) {
            $value = '<div class="big num" style="font-size:' . $size . 'em;white-space:nowrap">' . $this->e($item['value'] ?? '') . '</div>';
            $out .= match ($kind) {
                'stack' => '<div class="g" style="grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:3em;align-items:center">' . $value . $this->text($item) . '</div>',
                'strip' => '<div style="min-width:0;padding:1em 2em 1em ' . ($i ? '3.4em' : '0') . ';' . ($i ? 'border-left:3px solid var(--line)' : '') . '">' . $value . '<div style="margin-top:1.4em">' . $this->text($item) . '</div></div>',
                default => '<div class="c" style="padding:3.4em 2.6em">' . $this->ico($item) . '<div style="height:2em"></div>' . $value . '<div style="margin-top:.8em">' . $this->text($item) . '</div></div>',
            };
        }

        return $this->head($d) . $this->body($kind === 'stack' ? '<div class="list rule">' . $out . '</div>' : $this->g((string) count($items), $out, $kind === 'strip' ? 'gap:0' : ''));
    }

    public function chart(array $d): string
    {
        $items = $this->items($d, 7);
        $vals = array_map(fn($i) => $this->number($i['value'] ?? 0), $items);
        $max = max([1, ...$vals]);
        $n = count($items);
        $out = '';
        $vertical = $this->v('chart', 'h') === 'v';
        $names = '';
        foreach ($items as $i => $item) {
            $top = $vals[$i] >= $max ? ' t' : '';
            $names .= '<div class="label" style="font-size:3.1em;text-align:center">' . $this->e($item['label']) . '</div>';
            $pct = max(2, $vals[$i] / $max * 100);
            $value = '<div class="big" style="font-size:4.6em;white-space:nowrap;' . ($top ? '' : 'color:var(--ink)') . '">' . $this->e($this->with_unit($item['value'] ?? '', $d['unit'] ?? '')) . '</div>';
            $out .= $vertical
                ? '<div style="min-width:0;text-align:center">' . $value . '<div class="bar v' . $top . '" style="height:' . round($pct * .3, 1) . 'em;margin:1em 12% 0"></div></div>'
                : '<div class="g" style="grid-template-columns:28% minmax(0,1fr);gap:2.4em;align-items:center"><div class="label" style="text-align:right">' . $this->e($item['label']) . '</div><div class="row" style="gap:1.6em"><div style="flex:1;min-width:0;display:flex;align-items:center;gap:1.6em"><div class="bar' . $top . '" style="flex:none;width:' . $this->bar_width($d, $pct / 100, 4.6) . '"></div>' . $value . '</div></div></div>';
        }

        return $this->head($d) . $this->body($vertical ? '<div class="g" style="grid-template-columns:repeat(' . max(1, $n) . ',minmax(0,1fr));gap:1.4em;align-items:end">' . $out . '</div><div class="g" style="grid-template-columns:repeat(' . max(1, $n) . ',minmax(0,1fr));gap:1.4em;margin-top:1.6em">' . $names . '</div>' : '<div class="list">' . $out . '</div>');
    }

    public function pricetable(array $d): string
    {
        $items = $this->items($d, 6);
        $out = '';
        $kind = $this->v('pricetable', 'rows');
        foreach ($items as $item) {
            $price = '<span class="big num" style="font-size:4.6em;white-space:nowrap">' . $this->e($item['value'] ?? '') . '</span>';
            $out .= match ($kind) {
                'tiles' => '<div class="c">' . $this->text($item) . '<div style="margin-top:1.4em">' . $price . '</div></div>',
                'lead' => '<div>' . $this->lead((string) $item['label'], (string) ($item['value'] ?? ''), 4.6) . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>',
                default => '<div class="row">' . $this->text($item) . $price . '</div>',
            };
        }

        return $this->head($d) . $this->body($kind === 'tiles' ? $this->g('2', $out) : '<div class="tb"><div class="list ' . ($kind === 'rows' ? 'rule' : '') . '">' . $out . '</div></div>');
    }

    // ─── Hiểu đúng, cảnh báo ───────────────────────────────────────────────────

    public function myths(array $d): string
    {
        $rows = $this->v('myths', 'cols') === 'rows';
        $pairs = array_slice((array) ($d['pairs'] ?? []), 0, 4);
        $out = '';
        foreach ($pairs as $p) {
            $p = array_values((array) $p);
            $a = '<div class="c w" style="padding:2.2em 2.8em"><div class="label" style="color:var(--warn);font-size:2.9em">' . $this->e(($d['left']['label'] ?? '') ?: 'Lầm tưởng') . '</div><div class="label" style="font-size:3.4em;margin-top:.3em;font-weight:500">' . $this->e($p[0] ?? '') . '</div></div>';
            $b = '<div class="c k" style="padding:2.2em 2.8em"><div class="label" style="color:var(--ok);font-size:2.9em">' . $this->e(($d['right']['label'] ?? '') ?: 'Sự thật') . '</div><div class="label" style="font-size:3.6em;margin-top:.3em">' . $this->e($p[1] ?? '') . '</div></div>';
            $out .= $rows ? $this->g('minmax(0,.9fr) minmax(0,1.1fr)', $a . $b, 'gap:1.2em') : '<div class="g" style="grid-template-rows:subgrid;grid-row:span 2;gap:1.2em">' . $a . $b . '</div>';
        }

        return $this->head($d) . $this->body($rows ? '<div class="list" style="gap:1.8em">' . $out . '</div>' : $this->g((string) count($pairs), $out, 'gap:1.2em 2.4em'));
    }

    public function warning(array $d): string
    {
        return str_replace('class="title', 'style="color:var(--warn)" class="title', $this->head($d)) . $this->body($this->listing($this->items($d, 6), fn() => $this->sign('bang', 'w'), $this->v('warning', 'cards')));
    }

    public function signs(array $d): string
    {
        $items = $this->items($d, 6);
        if (($d['photo'] ?? '') === '') {
            return $this->head($d) . $this->body($this->listing($items, fn($i) => $this->ico($i), 'grid'));
        }
        $half = (int) ceil(count($items) / 2);
        $col = function (array $list, string $cls): string {
            $out = '';
            foreach ($list as $item) {
                $out .= '<div class="c sg ' . $cls . '" style="padding:2.2em 2.6em">' . $this->text($item) . '</div>';
            }

            return '<div class="list" style="gap:2.4em">' . $out . '</div>';
        };

        return $this->head($d) . $this->zone(...[...$this->L['left'], $col(array_slice($items, 0, $half), 'l')]) . $this->zone(...[...$this->L['right'], $col(array_slice($items, $half), 'r')]);
    }

    public function causes(array $d): string
    {
        $out = '';
        foreach ($this->items($d, 5) as $item) {
            $out .= '<div class="c" style="padding:1.8em 2.8em"><div class="label">' . $this->e($item['label']) . '</div></div>';
        }
        $end = '<div class="c w" style="align-self:center;padding:3.6em 3.2em"><div class="big word" style="font-size:5.2em;color:var(--warn)">' . $this->e($d['label'] ?? '') . '</div>' . (($d['sub'] ?? '') !== '' ? '<div class="detail" style="margin-top:.9em;color:var(--ink)">' . $this->e($d['sub']) . '</div>' : '') . '</div>';

        return $this->head($d) . $this->body('<div class="g" style="grid-template-columns:minmax(0,1.15fr) 5em minmax(0,1fr);gap:1.6em"><div class="list" style="gap:1.6em">' . $out . '</div><div style="display:flex;align-items:center;margin:3em 0"><span class="br" style="flex:1;align-self:stretch;border:.3em solid var(--acc-m);border-left:0"></span><span class="br" style="flex:1;border-top:.3em solid var(--acc-m)"></span></div>' . $end . '</div>');
    }

    public function mistakes(array $d): string
    {
        $out = '';
        foreach (array_slice((array) ($d['pairs'] ?? []), 0, 4) as $p) {
            $p = array_values((array) $p);
            $out .= '<div class="c" style="padding:2em 2.8em">' . $this->g('2', '<div class="row">' . $this->sign('cross', 'w') . '<div class="label" style="color:var(--muted);font-weight:500">' . $this->e($p[0] ?? '') . '</div></div><div class="row">' . $this->sign('check', 'k') . '<div class="label">' . $this->e($p[1] ?? '') . '</div></div>', 'align-items:center') . '</div>';
        }

        return $this->head($d) . $this->body('<div class="list">' . $out . '</div>');
    }

    // ─── Tiếng nói, hỏi đáp ────────────────────────────────────────────────────

    protected function said(array $d, string $before = ''): string
    {
        $q = (array) ($d['quote'] ?? []);
        $by = ($q['by'] ?? '') !== '' ? '<div class="by" style="margin-top:3em"><div class="label" style="color:var(--acc)">' . $this->e($q['by']) . '</div>' . (($q['role'] ?? '') !== '' ? '<div class="detail">' . $this->e($q['role']) . '</div>' : '') . '</div>' : '';
        $text = $before . '<p class="title say" style="font-size:' . (mb_strlen((string) ($q['text'] ?? '')) > 110 ? 5.4 : 6.4) . 'em;line-height:1.4">' . $this->e($q['text'] ?? '') . '</p>';

        return match ($this->v('quote', 'card')) {
            'plain' => $text . $by,
            'bubble' => '<div class="c bub" style="padding:4.4em 5em">' . $text . '</div><div style="padding-left:5em">' . $by . '</div>',
            default => '<div class="c" style="padding:4.6em 5em">' . $text . $by . '</div>',
        };
    }

    public function quote(array $d): string
    {
        return $this->full($this->said($d, '<div class="big" style="font-size:18em;line-height:1;height:.5em;margin-left:-.04em">“</div>'));
    }

    public function review(array $d): string
    {
        $rating = (int) round(max(0, min(5, (float) ($d['rating'] ?? 0))));
        $stars = '';
        for ($i = 1; $i <= 5 && $rating > 0; $i++) {
            $stars .= '<svg viewBox="0 0 100 100" style="width:5em;height:5em"><path d="M50 8L62 38L94 40L69 60L78 92L50 74L22 92L31 60L6 40L38 38Z" fill="' . ($i <= $rating ? 'var(--acc)' : 'var(--acc-m)') . '"/></svg>';
        }

        return $this->full($this->said($d, $stars !== '' ? '<div style="display:flex;gap:.6em;margin-bottom:2.2em">' . $stars . '</div>' : ''));
    }

    public function faq(array $d): string
    {
        $kind = $this->v('faq', 'cards');
        $out = '';
        foreach ($this->items($d, 4) as $item) {
            $q = '<div class="label">' . $this->e($item['label']) . '</div>';
            $a = '<div class="detail" style="margin:0;font-size:3.1em;color:var(--ink)">' . $this->e($item['detail'] ?? '') . '</div>';
            $icon = $this->mk($this->lu($item['icon'] ?? '') ?: '<b style="font-size:3.8em">?</b>');
            $out .= match ($kind) {
                'bubble' => '<div><div class="c a bub" style="display:inline-block;padding:1.8em 3em">' . $q . '</div><div style="padding:1.6em 0 0 7em">' . $a . '</div></div>',
                'rows' => '<div class="g" style="grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:3em">' . $q . $a . '</div>',
                default => '<div class="c" style="padding:2.4em 3em"><div class="row" style="align-items:flex-start">' . $icon . '<div class="txt">' . $q . '<div style="margin-top:.8em">' . $a . '</div></div></div></div>',
            };
        }

        return $this->head($d) . $this->body('<div class="list ' . ($kind === 'rows' ? 'rule' : '') . '">' . $out . '</div>');
    }

    // ─── Kết bài, tra cứu ──────────────────────────────────────────────────────

    public function conclusion(array $d): string
    {
        $out = '';
        foreach ($this->items($d, 3) as $item) {
            $out .= '<div class="row">' . $this->sign('check', 'k') . $this->text($item) . '</div>';
        }

        return $this->full('<div class="label" style="font-size:4em;color:var(--acc)">' . $this->e($d['title'] ?? '') . '</div><p class="title" style="font-size:7em;line-height:1.3;margin-top:.4em">' . $this->e($d['sub'] ?? '') . '</p>'
            . ($out !== '' ? '<div class="list rule" style="margin-top:3.6em">' . $out . '</div>' : ''));
    }

    public function cta(array $d): string
    {
        return $this->full($this->title($d) . $this->sub($d)
            . (($d['action'] ?? '') !== '' ? '<div class="solid" style="display:inline-block;margin-top:3.4em"><span class="label" style="font-size:4.2em">' . $this->e($d['action']) . '</span></div>' : '')
            . (($d['contact'] ?? '') !== '' ? '<p class="big" style="font-size:5em;margin-top:.8em">' . $this->e($d['contact']) . '</p>' : ''));
    }

    public function cheatsheet(array $d): string
    {
        $items = $this->items($d, 12);
        $n = count($items);
        $table = $this->v('cheatsheet', 'tiles') === 'table';
        $cols = $table ? ($n > 5 ? 2 : 1) : ($n > 8 ? 4 : ($n > 4 ? 3 : 2));
        $out = '';
        foreach ($items as $item) {
            $value = '<div class="big num" style="font-size:' . ($table ? 4.8 : 6) . 'em">' . $this->e($item['value'] ?? '') . '</div>';
            $label = '<div class="detail" style="margin:0;font-size:3.2em;color:var(--ink)">' . $this->e($item['label']) . '</div>';
            $out .= $table ? '<div class="g" style="grid-column:span 2;grid-template-columns:subgrid;align-items:center;padding-bottom:1.6em;border-bottom:2px solid var(--line)">' . $value . $label . '</div>' : '<div class="c" style="padding:2.4em 2.8em">' . $value . '<div style="height:.8em"></div>' . $label . '</div>';
        }

        // Dạng bảng: mọi hàng dùng chung hai cột (giá trị, giải thích) nên phần giải thích thẳng một hàng dọc.
        return $this->head($d) . $this->body($this->g($table ? 'repeat(' . $cols . ',max-content minmax(0,1fr))' : (string) $cols, $out, $table ? 'gap:1.8em 3em' : ''));
    }

    public function places(array $d): string
    {
        $items = $this->items($d, 6);
        $grid = $this->v('places', 'rail') === 'grid';
        $out = '';
        foreach ($items as $item) {
            $tag = ($item['value'] ?? '') !== '' ? '<span class="tag" style="flex:none">' . $this->e($item['value']) . '</span>' : '';
            $txt = '<div class="txt"><div class="big word" style="font-size:4.8em;color:var(--ink)">' . $this->e($item['label']) . '</div>' . (($item['detail'] ?? '') !== '' ? '<div class="detail" style="font-size:3.1em">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
            $out .= $grid ? '<div class="c"><div class="row" style="align-items:flex-start">' . $this->sign('pin', 'f') . '<div class="txt">' . $txt . ($tag ? '<div style="margin-top:1.4em">' . $tag . '</div>' : '') . '</div></div></div>' : '<div class="row">' . $this->sign('pin', 'f') . $txt . $tag . '</div>';
        }

        return $this->head($d) . $this->body($grid ? $this->g(count($items) === 3 ? '3' : '2', $out) : '<div class="rail"><span class="ln"></span><div class="list" style="gap:2.8em">' . $out . '</div></div>');
    }
}
