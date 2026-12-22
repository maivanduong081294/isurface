<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Bản vẽ": DIY, sửa chữa, xây dựng. Giấy kẻ ô kỹ thuật, khối nội dung là khung nét mảnh có dấu góc,
 * ảnh có đường kích thước ở hai cạnh như hình trong bản vẽ. Kiểu nền tối là giấy can xanh nét trắng.
 */
class SPG_Blog_Catalog_Blueprint extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'SpaceGrotesk', 'body' => 'Inter', 'extra' => 'Inter'];
    }

    public function stage_class(): string
    {
        return 'bp';
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return $this->tones($h, $s, $mode, $mode === 'dark'
            ? ['--bg' => '#173F6B', '--card' => '#173F6B', '--ink' => '#F3F8FD', '--muted' => 'rgba(243,248,253,.8)', '--line' => 'rgba(243,248,253,.32)', '--pen' => 'rgba(243,248,253,.85)', '--gr' => 'rgba(255,255,255,.07)', '--acc' => '#FFD166', '--on' => '#14304F', '--acc-t' => 'rgba(255,255,255,.12)', '--acc-m' => 'rgba(243,248,253,.5)']
            : ['--bg' => $mode === 'tint' ? 'hsl({h},32%,88%)' : '#F7F9FA', '--card' => $mode === 'tint' ? 'hsl({h},40%,95%)' : '#FFFFFF', '--pen' => 'rgba(27,36,48,.72)', '--gr' => 'rgba(30,70,120,' . ($mode === 'tint' ? '.1' : '.08') . ')'], 212);
    }

    protected function variants(): array
    {
        return ['takeaways' => 'box', 'contents' => 'cards', 'topn' => 'rows', 'benefits' => 'grid', 'tips' => 'grid', 'types' => 'rows', 'steps' => 'grid', 'flow' => 'line', 'checklist' => 'box',
            'timeline' => 'h', 'schedule' => 'table', 'versus' => 'mirror', 'stats' => 'strip', 'chart' => 'v', 'pricetable' => 'rows', 'myths' => 'rows', 'faq' => 'rows', 'quote' => 'card', 'proscons' => 'cards', 'warning' => 'box', 'cheatsheet' => 'table', 'places' => 'rail'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if (!$has) {
            return ['head' => [110, 60, 1380, 160], 'body' => [110, 245, 1380, 590]];
        }

        return match ($group) {
            'hero' => ['pic' => [850, 90, 620, 640], 'full' => [110, 80, 660, 740]],
            'list' => ['pic' => [1080, 90, 410, 660], 'head' => [110, 60, 880, 160], 'body' => [110, 240, 880, 600]],
            'small' => ['pic' => [980, 60, 510, 300], 'head' => [110, 60, 820, 270], 'body' => [110, 395, 1380, 455]],
            'signs' => ['pic' => [590, 240, 420, 520], 'head' => [110, 55, 1380, 140], 'left' => [110, 220, 400, 580], 'right' => [1090, 220, 400, 580]],
            default => ['pic' => [140, 80, 320, 680], 'head' => [560, 65, 930, 165], 'body' => [560, 245, 930, 595], 'full' => [560, 75, 930, 750]],
        };
    }

    /** Ảnh có đường kích thước bên trái và bên dưới (chỉ đường và mũi tên, không ghi số vì ảnh không có số đo thật). */
    protected function shot(array $d, array $r): string
    {
        $dim = '';
        if (!in_array($this->group, ['small', 'signs'], true)) {
            [$w, $h] = [$r[2], $r[3]];
            $dim = '<svg class="dim" viewBox="0 0 ' . $w . ' ' . $h . '" style="position:absolute;inset:0;width:100%;height:100%;overflow:visible"><g fill="none" stroke="var(--pen)" stroke-width="2.4">'
                . "<path d='M-34 0V{$h}M-46 0H-10M-46 {$h}H-10M0 " . ($h + 34) . "H{$w}M0 " . ($h + 10) . 'V' . ($h + 46) . "M{$w} " . ($h + 10) . 'V' . ($h + 46) . "'/>"
                . "<path d='M-41 16L-34 0L-27 16M-41 " . ($h - 16) . "L-34 {$h}L-27 " . ($h - 16) . 'M16 ' . ($h + 27) . 'L0 ' . ($h + 34) . 'L16 ' . ($h + 41) . 'M' . ($w - 16) . ' ' . ($h + 27) . "L{$w} " . ($h + 34) . 'L' . ($w - 16) . ' ' . ($h + 41) . "'/></g></svg>";
        }

        return '<div class="shot g-' . $this->group . '" style="' . $this->rect($r) . '">' . $this->photo($d) . $dim . '</div>';
    }

    protected function look(): string
    {
        return <<<'CSS'
.bp{background-color:var(--bg);background-image:linear-gradient(var(--gr) 2px,transparent 2px),linear-gradient(90deg,var(--gr) 2px,transparent 2px),linear-gradient(var(--gr) 1px,transparent 1px),linear-gradient(90deg,var(--gr) 1px,transparent 1px);background-size:100px 100px,100px 100px,20px 20px,20px 20px}
.bp .title{font-weight:700;letter-spacing:-.025em}.bp .big{letter-spacing:-.03em}
.shot .ph{border:3px solid var(--pen)}
.bp .c,.bp .solid,.bp .tb{border-radius:0;border:2.5px solid var(--pen);position:relative}.bp .c.w{border-color:var(--warn)}.bp .c.k{border-color:var(--ok)}
.bp .tb{background:var(--card);padding:3em 3.4em}
.bp .solid{border-color:var(--acc)}.bp .tag{border-radius:0;background:var(--card);border:2.5px solid var(--pen)}
.bp .mk{background:var(--card);border:2.5px solid currentColor;color:var(--acc)}.bp .mk.f{background:var(--acc);color:var(--on);border-color:var(--acc)}.bp .mk.w{color:var(--warn)}.bp .mk.k{color:var(--ok)}
.bp .bx{border-radius:0}.bp .bar{border-radius:0;border:2.5px solid var(--pen);background:repeating-linear-gradient(135deg,transparent 0 9px,var(--acc-m) 9px 12px)}.bp .bar.t{background:var(--acc)}
.bp .lk{position:absolute;left:6.6em;right:0;top:2.7em;border-top:2.5px solid var(--pen)}.bp .rail>.ln,.bp .br,.bp .tl{border-color:var(--pen)!important}
.bp .form-signs .sg,.bp .sg{overflow:visible}.bp .sg.l:after,.bp .sg.r:after{content:"";position:absolute;top:50%;width:92px;border-top:2.5px solid var(--pen)}.bp .sg.l:after{left:100%}.bp .sg.r:after{right:100%}
CSS;
    }
}
