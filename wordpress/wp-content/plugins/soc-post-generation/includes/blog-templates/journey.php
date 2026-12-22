<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Hành trình": du lịch, địa điểm, lịch sử. Ảnh là bưu thiếp đặt nghiêng hoặc con tem răng cưa có dấu bưu điện,
 * lộ trình vẽ nét đứt như đường trên bản đồ, đáy khung có dải sọc thư máy bay. Ảnh dọc nằm bên trái.
 */
class SPG_Blog_Catalog_Journey extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'BricolageGrotesque', 'body' => 'BeVietnamPro-Regular', 'extra' => 'BeVietnamPro-SemiBold'];
    }

    public function stage_class(): string
    {
        return 'jn';
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return $this->tones($h, $s, $mode, $mode === 'dark'
            ? ['--bg' => 'hsl({h},30%,15%)', '--paper' => '#F4F1E8', '--mark' => 'rgba(226,104,90,.95)']
            : ['--bg' => $mode === 'tint' ? 'hsl({h},44%,84%)' : 'hsl({h},26%,94%)', '--paper' => '#FFFFFF', '--mark' => 'rgba(20,28,40,.62)'], 200);
    }

    protected function variants(): array
    {
        return ['takeaways' => 'rows', 'contents' => 'grid', 'topn' => 'rows', 'benefits' => 'cards', 'tips' => 'cards', 'types' => 'cols', 'steps' => 'rail', 'flow' => 'line',
            'timeline' => 'h', 'schedule' => 'cards', 'versus' => 'cards', 'stats' => 'strip', 'chart' => 'h', 'pricetable' => 'lead', 'myths' => 'rows', 'faq' => 'rows', 'quote' => 'plain', 'proscons' => 'lines', 'dosdonts' => 'lines', 'cheatsheet' => 'tiles', 'warning' => 'rows'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if (!$has) {
            return ['head' => [120, 60, 1360, 160], 'body' => [120, 240, 1360, 590], 'full' => [120, 80, 1300, 720]];
        }

        return match ($group) {
            'hero' => ['pic' => [780, 130, 710, 560], 'full' => [110, 80, 600, 730]],
            'list' => ['pic' => [1034, 225, 442, 572], 'head' => [110, 60, 1370, 140], 'body' => [110, 225, 850, 610]],
            'small' => ['pic' => [960, 40, 530, 336], 'head' => [110, 60, 800, 270], 'body' => [110, 405, 1380, 440]],
            'signs' => ['pic' => [579, 260, 442, 494], 'head' => [110, 55, 1380, 140], 'left' => [110, 220, 410, 620], 'right' => [1080, 220, 410, 620]],
            default => ['pic' => [96, 86, 390, 702], 'head' => [560, 65, 930, 165], 'body' => [560, 245, 930, 595], 'full' => [560, 75, 930, 750]],
        };
    }

    protected function deco(string $form, bool $has): string
    {
        return '<div class="air"></div>';
    }

    /** Bưu thiếp hoặc tem, kèm dấu bưu điện: vòng tròn đôi và mấy gạch sóng, không có chữ. */
    protected function shot(array $d, array $r): string
    {
        $waves = '';
        foreach ([34, 48, 62, 76] as $y) {
            $waves .= '<path d="M108 ' . $y . 'q12 -9 24 0t24 0t24 0t24 0"/>';
        }
        $mark = '<svg class="pm" viewBox="0 0 210 110"><g fill="none" stroke="var(--mark)" stroke-width="3.4"><circle cx="55" cy="55" r="50"/><circle cx="55" cy="55" r="34"/>' . $waves . '</g></svg>';

        return '<div class="shot g-' . $this->group . ' ' . ($this->group === 'hero' ? 'card' : 'stamp') . '" style="' . $this->rect($r) . '"><div class="pp">' . $this->photo($d) . '</div>' . ($this->group === 'small' ? '' : $mark) . '</div>';
    }

    protected function look(): string
    {
        return <<<'CSS'
.air{position:absolute;left:0;right:0;bottom:0;height:26px;background:repeating-linear-gradient(115deg,#C4473C 0 44px,var(--paper) 44px 66px,#33609C 66px 110px,var(--paper) 110px 132px)}
.jn .title{font-weight:750;letter-spacing:-.022em}.jn .big{letter-spacing:-.02em;font-weight:750}
.shot .pp{position:absolute;inset:0;background:var(--paper);filter:none}
.shot.card{transform:rotate(2.2deg);filter:drop-shadow(0 22px 26px rgba(15,25,40,.28))}.shot.card .ph{inset:22px}
.shot.stamp{filter:drop-shadow(0 12px 14px rgba(15,25,40,.26))}
.shot.stamp .pp{-webkit-mask:radial-gradient(circle,transparent 0 8.6px,#000 9.2px) -13px -13px/26px 26px,linear-gradient(#000 0 0) center/calc(100% - 20px) calc(100% - 20px) no-repeat}
.shot.stamp .ph{inset:28px}.shot.g-small.stamp .ph{inset:20px}
.shot.g-list,.shot.g-signs{transform:rotate(-1.6deg)}
.pm{position:absolute;width:270px;left:-74px;bottom:-34px;transform:rotate(-12deg)}.g-tall .pm{left:auto;right:-96px;bottom:10px;width:220px;display:none}.g-hero .pm{left:-60px;bottom:-40px}
.jn .c{border-radius:1em}
.jn .rail>.ln{border-left-style:dashed}.jn .tl{border-top-style:dashed!important}.jn .lk{position:absolute;left:7em;right:.6em;top:2.65em;border-top:.35em dashed var(--acc-m)}
.jn .rule>*{border-bottom-style:dashed}
.jn .solid{border-radius:1em}
.jn .bar{border-radius:0 .8em .8em 0}
CSS;
    }
}
