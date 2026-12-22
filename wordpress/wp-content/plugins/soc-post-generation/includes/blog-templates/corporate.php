<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Doanh nghiệp": pháp luật, thủ tục, B2B. Trang trình bày: tiêu đề trắng trên dải màu đậm suốt chiều ngang,
 * nội dung là bảng và thẻ phẳng gọn bên dưới, ảnh áp sát mép phải dưới dải. Nghiêm túc, dễ quét mắt.
 */
class SPG_Blog_Catalog_Corporate extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'PlusJakartaSans', 'body' => 'Inter', 'extra' => 'PlusJakartaSans'];
    }

    public function stage_class(): string
    {
        return 'cp';
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        // Ảnh tông ấm: dải tiêu đề giữ xanh than cho nghiêm túc, màu ảnh chỉ làm màu nhấn. Khách có quy định màu thì theo màu khách.
        $b = !$this->branded && ($s < .18 || $h < 75 || $h > 330) ? 216 : (int) round($h);

        return $this->tones($h, $s, $mode, $mode === 'dark'
            ? ['--bg' => "hsl({$b},30%,14%)", '--card' => "hsl({$b},24%,21%)", '--band' => "hsl({$b},38%,25%)", '--acc-t' => "hsl({$b},24%,30%)"]
            : ['--bg' => $mode === 'tint' ? "hsl({$b},32%,90%)" : '#F6F7F9', '--band' => "hsl({$b},48%,21%)", '--acc' => 'hsl({h},62%,34%)'], 216, 56);
    }

    /** Mép ảnh là cung tròn hoặc mũi nhọn, có viền đôi. */
    protected function edges(): array
    {
        return ['arc', 'bowl', 'quarter'];
    }

    protected function variants(): array
    {
        return ['takeaways' => 'cards', 'contents' => 'cards', 'topn' => 'cards', 'benefits' => 'cards', 'tips' => 'box', 'types' => 'cols', 'steps' => 'num', 'flow' => 'chevron', 'checklist' => 'box',
            'timeline' => 'h', 'schedule' => 'table', 'versus' => 'cards', 'stats' => 'cards', 'chart' => 'h', 'pricetable' => 'rows', 'myths' => 'rows', 'faq' => 'cards', 'quote' => 'plain', 'proscons' => 'cards', 'warning' => 'box', 'cheatsheet' => 'tiles', 'places' => 'grid'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if ($group === 'hero' || in_array($form, ['quote', 'definition', 'conclusion'], true)) {
            return ['pic' => [900, 0, 700, 900], 'full' => $has ? [100, 80, 720, 740] : [100, 80, 1300, 740]];
        }
        $head = [100, 35, 1400, 130];

        return match ($group) {
            'list' => ['pic' => [1110, 200, 490, 700], 'head' => $head, 'body' => $has ? [100, 240, 930, 610] : [100, 240, 1400, 610]],
            'small' => $has ? ['pic' => [1040, 0, 560, 335], 'head' => [100, 50, 860, 235], 'body' => [100, 385, 1400, 465]] : ['head' => $head, 'body' => [100, 245, 1400, 600]],
            'signs' => ['pic' => [570, 200, 460, 700], 'head' => $head, 'left' => [100, 245, 410, 600], 'right' => [1090, 245, 410, 600]],
            default => ['pic' => [1200, 200, 400, 700], 'head' => $head, 'body' => $has ? [100, 240, 1030, 610] : [100, 240, 1400, 610]],
        };
    }

    protected function deco(string $form, bool $has): string
    {
        return isset($this->L['head']) && !($this->group === 'hero' || in_array($form, ['quote', 'definition', 'conclusion'], true))
            ? '<div class="band" style="height:' . ($has && $this->group === 'small' ? 335 : 200) . 'px"></div>' : '<div class="band" style="height:900px"></div>';
    }

    /** Dạng toàn trang (bìa, con số, trích dẫn...): chữ sáng trên mảng màu đậm. */
    protected function full(string $inner, string $class = ''): string
    {
        return parent::full($inner, 'inv ' . $class);
    }

    /** Các bước: mỗi bước một thanh có ô số vuông áp sát mép trái. */
    public function steps(array $d): string
    {
        $out = '';
        foreach ($this->items($d, 5) as $i => $item) {
            $out .= '<div class="c" style="display:flex;padding:0;overflow:hidden"><div class="big" style="flex:none;width:1.9em;font-size:5.4em;display:flex;align-items:center;justify-content:center;background:var(--band);color:#FFFFFF">' . ($i + 1) . '</div><div style="padding:2.2em 3em;flex:1;min-width:0">' . $this->text($item) . '</div></div>';
        }

        return $this->head($d) . $this->body('<div class="list" style="gap:1.6em">' . $out . '</div>');
    }

    protected function look(): string
    {
        return <<<'CSS'
.band{position:absolute;left:0;top:0;width:100%;background:var(--band)}
.cp .title,.cp .big,.cp .label{word-spacing:.06em}.cp .title{font-weight:750;letter-spacing:-.025em;font-size:7em}.cp .title.xl{font-size:9.6em;line-height:1.18}.cp .big{font-weight:750;letter-spacing:-.025em}
.cp .hd{justify-content:center!important}.cp .hd .title{color:#FFFFFF!important;font-size:6em}
.cp .inv{color:#FFFFFF;--ink:#FFFFFF;--muted:rgba(255,255,255,.82);--acc:#FFFFFF;--on:var(--band);--line:rgba(255,255,255,.28);--acc-t:rgba(255,255,255,.14);--acc-m:rgba(255,255,255,.35);--ok:#FFFFFF;--ok-t:rgba(255,255,255,.16)}
.cp .c,.cp .solid,.cp .tb{border-radius:.9em}.cp .tb{background:var(--card);padding:3em 3.6em}
.cp .mk{border-radius:.9em}.cp .tag{border-radius:.5em}.cp .bar{border-radius:.3em}
.cp .chv{background:var(--acc-m);color:var(--ink);padding:2.2em 2.6em 2.2em 4.2em;clip-path:polygon(0 0,calc(100% - 2.4em) 0,100% 50%,calc(100% - 2.4em) 100%,0 100%,2.4em 50%)}
.cp .chv.t{background:var(--band);color:#FFFFFF;padding-left:2.6em;clip-path:polygon(0 0,calc(100% - 2.4em) 0,100% 50%,calc(100% - 2.4em) 100%,0 100%)}
CSS;
    }
}
