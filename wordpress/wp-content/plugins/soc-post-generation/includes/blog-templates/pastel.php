<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Pastel mềm": làm đẹp, mẹ và bé, thú cưng, lifestyle. Mỗi khối một màu phấn khác nhau xoay quanh màu ảnh,
 * bo tròn lớn, không viền. Ảnh cắt theo hình giọt mềm hoặc viên nang; lời nói nằm trong bong bóng thoại.
 */
class SPG_Blog_Catalog_Pastel extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'Quicksand', 'body' => 'Nunito', 'extra' => 'Nunito'];
    }

    public function stage_class(): string
    {
        return 'ps';
    }

    /** Không có nền tối: màu phấn đặt trên nền tối thành xỉn, mất chất của catalog. */
    public function modes(): array
    {
        return ['light', 'tint'];
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        $hh = $s < 0.18 ? 340 : (int) round($h);
        $dark = $mode === 'dark';
        $over = ['--ink' => $dark ? '#FBF6FA' : 'hsl({h},26%,22%)', '--muted' => $dark ? 'rgba(251,246,250,.78)' : 'hsl({h},16%,30%)', '--bg' => $dark ? 'hsl({h},24%,18%)' : ($mode === 'tint' ? 'hsl({h},58%,89%)' : 'hsl({h},50%,97%)')];
        // Bốn màu phấn cách nhau trên vòng màu: đủ khác để phân biệt, cùng độ nhạt để vẫn là một bộ.
        foreach ([0, 48, 150, 215] as $i => $turn) {
            $over['--p' . ($i + 1)] = 'hsl(' . (($hh + $turn) % 360) . ',' . ($dark ? '24%,30%' : ($mode === 'tint' ? '72%,96%' : '62%,89%')) . ')';
        }

        return $this->tones($h, $s, $mode, $over, 340, 54);
    }

    protected function variants(): array
    {
        return ['takeaways' => 'cards', 'contents' => 'grid', 'topn' => 'cards', 'benefits' => 'grid', 'tips' => 'cards', 'types' => 'cols', 'steps' => 'stairs', 'flow' => 'cards', 'checklist' => 'cards',
            'timeline' => 'cards', 'schedule' => 'cards', 'versus' => 'cards', 'stats' => 'cards', 'chart' => 'v', 'pricetable' => 'tiles', 'myths' => 'cols', 'faq' => 'bubble', 'quote' => 'bubble', 'places' => 'grid'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if (!$has) {
            return [];
        }

        return match ($group) {
            'hero' => ['pic' => [840, 100, 680, 700], 'full' => [110, 80, 680, 740]],
            'list' => ['pic' => [80, 230, 470, 520], 'head' => [620, 60, 870, 160], 'body' => [620, 235, 870, 610]],
            'small' => ['pic' => [970, 40, 510, 315], 'head' => [120, 65, 800, 270], 'body' => [120, 385, 1360, 470]],
            'signs' => ['pic' => [570, 240, 460, 540]],
            default => ['pic' => [1150, 70, 350, 760], 'head' => [110, 65, 970, 165], 'body' => [110, 245, 970, 600], 'full' => [110, 80, 970, 740]],
        };
    }

    protected function look(): string
    {
        return <<<'CSS'
.ps .title{font-weight:700;letter-spacing:-.015em}.ps .label{font-weight:800}
.ps .c{border-radius:3.4em}.ps .solid{border-radius:99em}
.ps .g>.c:nth-child(4n+1),.ps .list>.c:nth-child(4n+1),.ps .g>div:nth-child(4n+1)>.c:not(.w):not(.k){background:var(--p1)}
.ps .g>.c:nth-child(4n+2),.ps .list>.c:nth-child(4n+2),.ps .g>div:nth-child(4n+2)>.c:not(.w):not(.k){background:var(--p2)}
.ps .g>.c:nth-child(4n+3),.ps .list>.c:nth-child(4n+3),.ps .g>div:nth-child(4n+3)>.c:not(.w):not(.k){background:var(--p3)}
.ps .g>.c:nth-child(4n+4),.ps .list>.c:nth-child(4n+4),.ps .g>div:nth-child(4n+4)>.c:not(.w):not(.k){background:var(--p4)}
.ps .g>.c.w,.ps .list>.c.w{background:var(--warn-t)}.ps .g>.c.k{background:var(--ok-t)}
.ps .c .mk:not(.f){background:var(--bg)}.ps .c .big.rank{color:var(--acc)!important;font-size:6em!important}
.ps .bar.v{border-radius:3em}.ps .bub{position:relative;background:var(--p1)!important}
.ps .bub:after{content:"";position:absolute;left:5em;bottom:-2.3em;width:4.6em;height:2.6em;background:inherit;clip-path:path("M0 0H46C40 14 24 24 2 26C12 18 12 8 0 0Z")}
.ps .bub+div{margin-top:1.4em}
.shot .ph{border-radius:50%}.shot.g-hero .ph{border-radius:56% 44% 48% 52%/52% 46% 54% 48%}.shot.g-list .ph{border-radius:46% 54% 56% 44%/54% 44% 56% 46%}
.shot.g-small .ph{border-radius:150px}.shot.g-tall .ph{border-radius:175px}.shot.g-signs .ph{border-radius:230px}
.ps .dot{display:none!important}
CSS;
    }
}
