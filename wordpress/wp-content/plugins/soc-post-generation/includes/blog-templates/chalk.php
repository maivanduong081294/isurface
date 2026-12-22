<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Bảng phấn": kiến thức, kỹ năng, học tập. Bảng xanh khung gỗ, chữ viết tay, khung và vạch là nét phấn
 * hơi run (bộ lọc SVG). Kiểu nền sáng là bảng trắng khung nhôm viết bút dạ. Ảnh dán lên bảng bằng nam châm.
 */
class SPG_Blog_Catalog_Chalk extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'Pangolin', 'body' => 'Nunito', 'extra' => 'Pangolin'];
    }

    public function stage_class(): string
    {
        return 'ck';
    }

    public function modes(): array
    {
        return ['dark', 'light'];
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return $mode === 'dark'
            ? $this->tones($h, max($s, .3), 'dark', ['--bg' => '#24493D', '--card' => 'transparent', '--ink' => '#F6F5EC', '--muted' => 'rgba(246,245,236,.84)', '--line' => 'rgba(246,245,236,.34)', '--pen' => 'rgba(246,245,236,.8)', '--acc' => 'hsl({h},82%,80%)', '--on' => '#1C3A30',
                '--acc-t' => 'rgba(246,245,236,.1)', '--acc-m' => 'rgba(246,245,236,.45)', '--ok' => '#B9EBAF', '--ok-t' => 'rgba(185,235,175,.1)', '--warn' => '#FFB9A6', '--warn-t' => 'rgba(255,185,166,.1)', '--fr' => 'linear-gradient(180deg,#A9764A,#8A5B35)'], 48)
            : $this->tones($h, max($s, .3), 'light', ['--bg' => '#FBFCFC', '--card' => 'transparent', '--pen' => 'rgba(27,36,48,.72)', '--fr' => 'linear-gradient(180deg,#D3D8DB,#AEB5BA)', '--acc-t' => 'hsl({h},60%,94%)'], 212, 74);
    }

    protected function variants(): array
    {
        return ['takeaways' => 'rows', 'contents' => 'cards', 'topn' => 'rows', 'benefits' => 'grid', 'tips' => 'rows', 'types' => 'cols', 'steps' => 'rail', 'flow' => 'cards', 'checklist' => 'box',
            'timeline' => 'h', 'schedule' => 'table', 'versus' => 'cards', 'stats' => 'cards', 'chart' => 'v', 'pricetable' => 'lead', 'myths' => 'cols', 'faq' => 'cards', 'quote' => 'plain', 'proscons' => 'cards', 'warning' => 'rows', 'places' => 'rail'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if (!$has) {
            return ['head' => [120, 80, 1360, 150], 'body' => [120, 250, 1360, 560], 'full' => [120, 90, 1360, 710]];
        }

        return match ($group) {
            'hero' => ['pic' => [870, 160, 580, 570], 'full' => [130, 100, 660, 690]],
            'list' => ['pic' => [1050, 250, 410, 490], 'head' => [120, 80, 1340, 145], 'body' => [120, 245, 850, 565]],
            'small' => ['pic' => [950, 78, 520, 316], 'head' => [120, 80, 780, 280], 'body' => [120, 420, 1360, 405]],
            'signs' => ['pic' => [590, 270, 420, 480], 'head' => [120, 75, 1360, 140], 'left' => [120, 235, 400, 580], 'right' => [1080, 235, 400, 580]],
            default => ['pic' => [1130, 120, 330, 650], 'head' => [120, 80, 940, 150], 'body' => [120, 250, 940, 565], 'full' => [120, 90, 940, 710]],
        };
    }

    protected function deco(string $form, bool $has): string
    {
        // Bộ lọc làm nét kẻ hơi run như phấn; vệt lau bảng mờ rất nhẹ để mặt bảng không phẳng lì.
        return '<svg width="0" height="0" style="position:absolute"><filter id="ck" x="-5%" y="-5%" width="110%" height="110%"><feTurbulence type="fractalNoise" baseFrequency=".035" numOctaves="3" seed="7"/><feDisplacementMap in="SourceGraphic" scale="7"/></filter></svg><div class="wipe"></div><div class="fr"></div>';
    }

    protected function look(): string
    {
        return <<<'CSS'
.ck .fr{position:absolute;inset:0;padding:30px;background:var(--fr);-webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);-webkit-mask-composite:xor;mask-composite:exclude}
.ck .wipe{position:absolute;inset:0;background:radial-gradient(60% 40% at 24% 70%,rgba(255,255,255,.055),transparent),radial-gradient(50% 50% at 80% 22%,rgba(255,255,255,.05),transparent);box-shadow:inset 0 0 0 30px transparent,inset 0 10px 60px rgba(0,0,0,.16)}
.ck .title{font-weight:400;line-height:1.24}.ck .title.xl{line-height:1.2;font-size:11.4em}.ck .label,.ck .big{font-weight:400}.ck .label{font-size:4.1em;line-height:1.32}.ck .detail{font-size:3em}
.ck .c{position:relative;background:none!important;isolation:isolate}.ck .c:before{content:"";position:absolute;inset:0;border:.34em solid var(--pen);border-radius:1.6em;filter:url(#ck);z-index:-1}
.ck .c.a:before{background:var(--acc-t);border-color:var(--acc)}.ck .c.w:before{border-color:var(--warn)}.ck .c.k:before{border-color:var(--ok)}
.ck .mk{background:none;border:.3em solid currentColor;filter:url(#ck)}.ck .mk.f{background:none;color:var(--acc)}.ck .bx{border-radius:.8em}
.ck .rule>*{border-bottom:3px dashed var(--line)}.ck .rule>:last-child{border-bottom:0}.ck .title,.ck .label,.ck .big{word-spacing:.12em}.ck .rail>.ln{border-left-style:dashed}.ck .rail .mk{background:var(--bg)}
.ck .solid{border-radius:1.6em}.ck .tag{background:none;border:.1em solid var(--acc);color:var(--acc);font-weight:400}
.ck .bar{filter:url(#ck);border-radius:.4em;background:repeating-linear-gradient(120deg,var(--acc-m) 0 5px,transparent 5px 11px);border:.3em solid var(--pen)}.ck .bar.t{background:repeating-linear-gradient(120deg,var(--acc) 0 6px,transparent 6px 10px);border-color:var(--acc)}
.shot{background:#FFFFFF;padding:0;transform:rotate(1.4deg);box-shadow:0 14px 26px rgba(0,0,0,.3)}.shot .ph{inset:16px}.shot.g-small .ph{inset:12px}
.shot:after{content:"";position:absolute;left:50%;top:-15px;width:36px;height:36px;margin-left:-18px;border-radius:50%;background:radial-gradient(circle at 36% 32%,#F0705E,#B7372A 70%);box-shadow:0 5px 7px rgba(0,0,0,.35)}.shot.g-small:after{width:26px;height:26px;margin-left:-13px;top:-10px}
CSS;
    }
}
