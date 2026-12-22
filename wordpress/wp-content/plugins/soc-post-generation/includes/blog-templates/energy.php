<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Năng lượng": thể thao, ô tô, gaming. Ảnh cắt vát chéo chạy hết chiều cao khung, bên cạnh có hai vệt chéo
 * màu nhấn cùng góc nghiêng; thẻ vát hai góc; tiêu đề hẹp, đậm, nghiêng. Cả khung chỉ có một góc nghiêng duy nhất.
 */
class SPG_Blog_Catalog_Energy extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'BarlowCondensed-BoldItalic', 'body' => 'Barlow-Medium', 'extra' => 'Barlow-Bold'];
    }

    public function stage_class(): string
    {
        return 'en';
    }

    public function modes(): array
    {
        return ['dark', 'light', 'tint'];
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return $this->tones($h, $s, $mode, $mode === 'dark'
            ? ['--bg' => 'hsl({h},16%,11%)', '--card' => 'hsl({h},14%,19%)', '--acc' => 'hsl({h},88%,62%)', '--on' => '#111317']
            : ['--bg' => $mode === 'tint' ? 'hsl({h},48%,84%)' : '#F2F3F5', '--acc' => 'hsl({h},82%,30%)'], 18, 84);
    }

    protected function variants(): array
    {
        return ['takeaways' => 'cards', 'contents' => 'grid', 'topn' => 'podium', 'benefits' => 'cards', 'tips' => 'cards', 'types' => 'cols', 'steps' => 'stairs', 'flow' => 'chevron', 'checklist' => 'cards',
            'timeline' => 'cards', 'schedule' => 'cards', 'versus' => 'mirror', 'stats' => 'strip', 'chart' => 'h', 'pricetable' => 'rows', 'myths' => 'cols', 'faq' => 'cards', 'quote' => 'plain', 'proscons' => 'solid', 'dosdonts' => 'solid', 'warning' => 'cards', 'cheatsheet' => 'tiles', 'places' => 'grid'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if (!$has) {
            return ['head' => [90, 60, 1420, 160], 'body' => [90, 245, 1420, 600], 'full' => [90, 80, 1420, 740]];
        }

        return match ($group) {
            'hero' => ['pic' => [760, 0, 840, 900], 'full' => [90, 80, 700, 740]],
            'list' => ['pic' => [1050, 0, 550, 900], 'head' => [90, 60, 980, 150], 'body' => [90, 230, 880, 620]],
            'small' => ['pic' => [950, 0, 650, 340], 'head' => [90, 60, 800, 270], 'body' => [90, 385, 1420, 470]],
            'signs' => ['pic' => [520, 220, 560, 600], 'head' => [90, 50, 1420, 140], 'left' => [90, 220, 400, 600], 'right' => [1110, 220, 400, 600]],
            default => ['pic' => [1110, 0, 490, 900], 'head' => [90, 60, 1040, 160], 'body' => [90, 240, 935, 610], 'full' => [90, 80, 935, 740]],
        };
    }

    /** Ảnh vát chéo cùng một góc (nghiêng 0,18 bề cao) và hai vệt màu nhấn chạy song song. */
    protected function shot(array $d, array $r): string
    {
        [$w, $h] = [$r[2], $r[3]];
        $k = (int) round($h * .18);
        $both = $this->group === 'signs';
        $clip = "polygon({$k}px 0,{$w}px 0," . ($both ? $w - $k : $w) . "px {$h}px,0 {$h}px)";
        $bar = static fn(int $x, int $t): string => "M" . ($k - $x) . " 0H" . ($k - $x + $t) . "L" . ($t - $x) . " {$h}H" . (-$x) . 'Z';
        $bars = $both ? '' : '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="position:absolute;inset:0;width:100%;height:100%;overflow:visible"><path d="' . $bar(26, 16) . $bar(46, 8) . '" fill="var(--acc)"/></svg>';

        return '<div class="shot g-' . $this->group . '" style="' . $this->rect($r) . '">' . $bars . str_replace('class="ph', 'style="clip-path:' . $clip . '" class="ph', $this->photo($d)) . '</div>';
    }

    protected function look(): string
    {
        return <<<'CSS'
.en .title{font-weight:700;font-size:10em;line-height:1.14}.en .title.xl{font-size:15em;line-height:1.1}.en .hd .title{font-size:9em}
.en .big{line-height:1.12}.en .big:not(.num):not(.rank):not(.stp){font-size:6em}
.en .label{font-size:3.9em}.en .detail{font-size:3.1em}
.en .c,.en .solid{border-radius:0;--q:2em;clip-path:polygon(0 0,calc(100% - var(--q)) 0,100% var(--q),100% 100%,var(--q) 100%,0 calc(100% - var(--q)))}
.en .mk{border-radius:0;transform:skewX(-10deg)}.en .mk>*{transform:skewX(10deg)}
.en .tag{border-radius:0}.en .bar{border-radius:0;transform:skewX(-10deg)}
.en .title.say{font-size:7.6em!important;line-height:1.28!important}
.en .chv{background:var(--card);color:var(--ink);padding:2em 2.4em 2em 4em;clip-path:polygon(2.2em 0,100% 0,calc(100% - 2.2em) 100%,0 100%)}
.en .chv.t{background:var(--acc);color:var(--on)}
CSS;
    }
}
