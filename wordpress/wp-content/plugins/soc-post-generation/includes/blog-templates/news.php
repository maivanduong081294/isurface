<?php

require_once __DIR__ . '/kit.php';

/**
 * Catalog "Tin nhanh": tin tức, xu hướng. Ảnh chạy tràn mép khung như ảnh trang nhất, tiêu đề là các dòng chữ
 * có nền đặc dán đè lên ảnh. Góc vuông, không bo; nội dung bên dưới chia cột có kẻ đứng.
 */
class SPG_Blog_Catalog_News extends SPG_Blog_Catalog_Kit
{
    public function fonts(): array
    {
        return ['title' => 'RobotoSlab', 'body' => 'Inter', 'extra' => 'Inter'];
    }

    public function stage_class(): string
    {
        return 'nw';
    }

    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return $this->tones($h, $s, $mode, $mode === 'dark'
            ? ['--bg' => 'hsl({h},14%,12%)', '--hl' => '#F5F4F0', '--hlt' => '#16181C']
            : ['--bg' => $mode === 'tint' ? 'hsl({h},34%,90%)' : '#FFFFFF', '--card' => $mode === 'tint' ? '#FFFFFF' : 'hsl({h},18%,95%)', '--hl' => 'var(--acc)', '--hlt' => '#FFFFFF'], 4, 72);
    }

    /** Mép ảnh như giấy báo: xé, quét cọ, răng cưa tròn, vát chéo. */
    protected function edges(): array
    {
        return ['torn', 'slant'];
    }

    protected function variants(): array
    {
        return ['takeaways' => 'box', 'contents' => 'grid', 'topn' => 'podium', 'benefits' => 'rows', 'tips' => 'grid', 'types' => 'cols', 'steps' => 'grid', 'flow' => 'chevron', 'checklist' => 'box',
            'timeline' => 'cards', 'schedule' => 'table', 'versus' => 'mirror', 'stats' => 'strip', 'chart' => 'h', 'pricetable' => 'tiles', 'myths' => 'rows', 'faq' => 'cards', 'quote' => 'plain', 'proscons' => 'solid', 'dosdonts' => 'solid', 'warning' => 'grid', 'places' => 'grid', 'cheatsheet' => 'table'];
    }

    protected function layout(string $form, string $group, bool $has): array
    {
        if ($form === 'cover') {
            return ['pic' => [0, 0, 1600, 900], 'full' => [80, 330, 1180, 510]];
        }

        return match ($group) {
            'hero' => ['pic' => [0, 0, 720, 900], 'full' => $has ? [800, 70, 720, 760] : [90, 80, 1400, 740]],
            'tall' => $has ? ['pic' => [1160, 0, 440, 900], 'head' => [80, 60, 1000, 175], 'body' => [80, 255, 1000, 590], 'full' => [80, 70, 1000, 760]] : ['head' => [80, 60, 1440, 175], 'body' => [80, 255, 1440, 590], 'full' => [80, 70, 1440, 760]],
            'signs' => ['pic' => [530, 0, 540, 900], 'head' => [530, 640, 540, 230], 'left' => [70, 70, 400, 760], 'right' => [1130, 70, 400, 760]],
            // Dải ảnh mỏng hết bề ngang cắt mất vật chính nên ảnh nằm góc phải đủ khổ, tiêu đề có nền dán đè lên mép ảnh.
            'small' => $has ? ['pic' => [900, 0, 700, 380], 'head' => [80, 80, 1080, 260], 'body' => [80, 425, 1440, 430]] : ['pic' => [0, 0, 1600, 260], 'head' => [80, 80, 1300, 160], 'body' => [80, 300, 1440, 555]],
            default => $has ? ['pic' => [1080, 0, 520, 900], 'head' => [80, 60, 1180, 175], 'body' => [80, 255, 930, 590]] : ['pic' => [0, 0, 1600, 330], 'head' => [80, 140, 1300, 160], 'body' => [80, 375, 1440, 480]],
        };
    }

    protected function deco(string $form, bool $has): string
    {
        // Không có ảnh thì dải trên cùng là mảng màu đặc để tiêu đề vẫn nổi.
        return !$has && in_array($this->group, ['list', 'small'], true) ? '<div style="position:absolute;' . $this->rect($this->L['pic']) . 'background:var(--acc-m)"></div>' : '';
    }

    protected function title(array $d, string $class = ''): string
    {
        return ($d['title'] ?? '') !== '' ? '<h1 class="title ' . $class . '"><span class="hl">' . $this->e($d['title']) . '</span></h1>' : '';
    }

    /** Ảnh bìa: phụ đề cũng nằm trên nền đặc để đọc được trên mọi ảnh. */
    public function cover(array $d): string
    {
        return $this->zone(...[...$this->L['full'], $this->title($d, 'xl') . (($d['sub'] ?? '') !== '' ? '<p class="sub"><span class="hl s">' . $this->e($d['sub']) . '</span></p>' : ''), 'end']);
    }

    public function warning(array $d): string
    {
        return $this->head($d) . $this->body($this->listing($this->items($d, 6), fn() => $this->sign('bang', 'w'), 'grid'));
    }

    protected function look(): string
    {
        return <<<'CSS'
.nw .title{font-weight:750;font-size:6.8em;line-height:1.5;letter-spacing:-.012em}.nw .title.xl{font-size:9em;line-height:1.48}
.hl{background:var(--hl);color:var(--hlt);padding:.06em .32em .12em;-webkit-box-decoration-break:clone;box-decoration-break:clone}
.hl.s{background:var(--bg);color:var(--ink);padding:.3em .8em}.nw .sub{line-height:1.9}.nw .cover .sub{margin-top:.6em}
.zone.end{justify-content:flex-end}
.nw .term,.nw .say{line-height:1.36}.nw .big{letter-spacing:-.015em;font-weight:750}
.nw .label{font-weight:700;letter-spacing:-.008em}
.nw .c,.nw .solid,.nw .mk,.nw .bar,.nw .tag{border-radius:0}
.nw .solid{padding:2.2em 3.4em}
.nw .chv{background:var(--acc-m);color:var(--ink);padding:2.2em 2.8em 2.2em 4.4em;clip-path:polygon(0 0,calc(100% - 2.6em) 0,100% 50%,calc(100% - 2.6em) 100%,0 100%,2.6em 50%)}
.nw .chv.t{background:var(--acc);color:var(--on);padding-left:2.6em;clip-path:polygon(0 0,calc(100% - 2.6em) 0,100% 50%,calc(100% - 2.6em) 100%,0 100%)}
CSS;
    }
}
