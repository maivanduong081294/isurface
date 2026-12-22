<?php

/**
 * Đường cắt mép ảnh cho các catalog có ảnh tràn khung. Cạnh ảnh giáp nội dung không cắt thẳng mà theo một hình của riêng catalog:
 * Số liệu là hình biểu đồ, Tin nhanh là giấy báo, Doanh nghiệp là cung tròn. Lưới Thụy Sĩ giữ mép thẳng vì cả catalog dựng bằng các khối màu xếp theo lưới.
 * Mỗi ảnh chỉ có một cử chỉ hình; không xếp dãy hoạ tiết dọc mép vì chúng tranh chỗ với vật trong ảnh.
 * Hình luôn ăn vào phía trong ảnh nên không bao giờ lấn sang chữ. Cùng tiêu đề và cùng chỗ đặt ảnh thì luôn ra cùng một kiểu.
 */
trait SPG_Blog_Photo_Edge
{
    /** Các kiểu cắt của catalog; rỗng = giữ mép thẳng hoặc khung ảnh riêng. */
    protected function edges(): array
    {
        return [];
    }

    /** Kiểu cắt của ảnh này. '' khi ảnh nằm giữa khung hoặc phủ kín khung (không có một mép giáp nội dung). */
    protected function edge_kind(array $d, array $r): string
    {
        $kinds = $this->edges();
        $inside = $r[0] > 0 && $r[0] + $r[2] < 1600;
        if (!$kinds || $inside || ($r[2] >= 1600 && $r[3] >= 900)) {
            return '';
        }

        // Ảnh góc thấp: đường biểu đồ bị nén thành răng cưa nên không dùng.
        if ($r[3] < 500) {
            $kinds = array_values(array_diff($kinds, ['chart']));
        }

        return $kinds[crc32(($d['title'] ?? '') . ($d['term'] ?? '') . ($d['sub'] ?? '') . implode(',', $r)) % count($kinds)];
    }

    /** Ảnh cắt theo kiểu $kind trong ô $r = [x, y, rộng, cao]. $color là màu nét chạy theo mép. */
    protected function edge_photo(array $d, array $r, string $kind, string $color): string
    {
        [$x, $y, $w, $h] = $r;
        $box = 'position:absolute;left:' . $x . 'px;top:' . $y . 'px;width:' . $w . 'px;height:' . $h . 'px;';
        $side = $w > 1200 ? 'bottom' : ($x <= 0 ? 'right' : 'left');
        $svg = static fn(string $in): string => '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="position:absolute;inset:0;width:100%;height:100%;overflow:visible">' . $in . '</svg>';
        $long = $side === 'bottom' ? $w : $h;
        $depth = $h < 500 ? min(90, $w * .16) : min(135, $w * .25);
        // Kiểu không đối xứng được lật ngược ở một nửa số ảnh; biểu đồ luôn đi lên nên giữ nguyên.
        $back = in_array($kind, ['swell', 'waves', 'slant', 'quarter'], true) && (crc32('lat' . ($d['title'] ?? '') . ($d['sub'] ?? '')) >> 3) % 2 === 1;
        $path = function (string $k, float $shift = 0, float $scale = 1) use ($long, $depth, $side, $w, $h, $back): string {
            $pts = [];
            for ($i = 0; $i <= 220; $i++) {
                $u = $i / 220;
                $n = $this->edge_depth($k, $back ? 1 - $u : $u, $long) * $depth * $scale + $shift;
                $pts[] = match ($side) {
                    'left' => round($n, 1) . ' ' . round($u * $h, 1),
                    'right' => round($w - $n, 1) . ' ' . round($u * $h, 1),
                    default => round($u * $w, 1) . ' ' . round($h - $n, 1),
                };
            }

            return 'M' . implode('L', $pts);
        };
        $close = match ($side) {
            'left' => "L{$w} {$h}L{$w} 0Z",
            'right' => "L0 {$h}L0 0Z",
            default => "L{$w} 0L0 0Z",
        };
        $line = static fn(string $p, float $sw, float $o = 1): string => '<path d="' . $p . '" fill="none" stroke="' . $color . '" stroke-width="' . $sw . '" opacity="' . $o . '" stroke-linejoin="round"/>';
        $clip = $path($kind);
        [$under, $over] = ['', ''];
        switch ($kind) {
            case 'chart':
                $over = $line($clip, 12);
                foreach ([.18, .5, .8] as $u) {
                    $n = $this->edge_depth($kind, $u, $long) * $depth;
                    [$cx, $cy] = $side === 'bottom' ? [$u * $w, $h - $n] : [$side === 'left' ? $n : $w - $n, $u * $h];
                    $over .= '<circle cx="' . round($cx, 1) . '" cy="' . round($cy, 1) . '" r="15" fill="var(--bg)" stroke="' . $color . '" stroke-width="8"/>';
                }
                break;
            case 'torn':
                // Lõi giấy trắng lộ ra giữa hai đường xé lệch nhau.
                $under = '<path d="' . $path('torn2', -6) . $close . '" fill="#FFFFFF" style="filter:drop-shadow(0 6px 10px rgba(0,0,0,.28))"/>';
                $clip = $path('torn', 18);
                break;
            default:
                $over = $line($clip, $h < 500 ? 10 : 14);
                break;
        }

        return '<div style="' . $box . '">' . ($under ? $svg($under) : '')
            . str_replace('class="ph ', 'style="position:absolute;inset:0;background:none;clip-path:path(\'' . $clip . $close . '\')" class="ph ', $this->photo($d))
            . ($over ? $svg($over) : '') . '</div>';
    }

    /** Độ sâu của mép ở vị trí $u (0 = đầu trên hoặc trái, 1 = đầu kia), từ 0 (sát mép gốc) tới 1. */
    private function edge_depth(string $kind, float $u, float $long): float
    {
        $noise = static function (float $at, int $seed): float {
            $i = floor($at);
            $f = $at - $i;
            $r = static fn(float $n): float => (crc32($seed . ':' . (int) $n) % 1000) / 1000;

            return $r($i) + ($r($i + 1) - $r($i)) * $f * $f * (3 - 2 * $f);
        };

        switch ($kind) {
            case 'chart':
                // Đọc từ dưới lên: đường đi lên, có một nhịp chững như biểu đồ thật.
                $k = [0, .06, .34, .28, .62, .6, 1];
                $p = (1 - $u) * 6;
                $i = min(5, (int) floor($p));
                $f = $p - $i;

                return $k[$i] + ($k[$i + 1] - $k[$i]) * $f * $f * (3 - 2 * $f);
            case 'swell':
                return .5 + .5 * cos(M_PI * $u);
            case 'waves':
                return .45 + .4 * sin(2 * M_PI * $u * 1.15 + .6);
            case 'torn':
            case 'torn2':
                $s = $kind === 'torn' ? 3 : 8;

                return .2 + .34 * $noise($u * 5, 1) + .1 * $noise($u * $long / 34, $s) + .06 * $noise($u * $long / 11, $s + 1);
            case 'slant':
                return 1 - $u;
            case 'arc':
                return 1 - sqrt(max(0, 1 - (2 * $u - 1) ** 2));
            case 'bowl':
                return sqrt(max(0, 1 - (2 * $u - 1) ** 2));
            case 'quarter':
                return 1.35 * (1 - sqrt(max(0, 1 - $u * $u)));
        }

        return 0;
    }
}
