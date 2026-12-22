<?php

require_once __DIR__ . '/photo-edge.php';

/**
 * Lớp cơ sở cho một catalog mẫu ảnh blog. Mỗi catalog là một lớp con: css() trả CSS riêng,
 * mỗi dạng nội dung là một hàm cùng tên với khoá dạng (cover, takeaways, steps...) trả về HTML bên trong .stage.
 *
 * Khung thiết kế 1600 × 900. Chữ đặt trong khối [data-fit] > .fit, cỡ chữ tính bằng em (1em = 10px khi chưa co);
 * script của trang tự co cả khối khi chữ tràn. Các lớp chữ .title .label .detail .num .tag được script kiểm tra tràn ngang.
 *
 * Dữ liệu $d (mọi khoá đều có thể trống, hàm dạng tự bỏ phần trống):
 *   title, sub, photo (data URI), items: [{label, detail, value}], pairs: [[a, b]], cols: [], rows: [[...]],
 *   quote: {text, by, role}, value, unit, label, source, term, question, action, contact, rating,
 *   ingredients: [], left: {label, items}, right: {label, items}.
 */
abstract class SPG_Blog_Catalog
{
    use SPG_Blog_Photo_Edge;

    public const W = 1600;
    public const H = 900;

    /** Màu nhấn khi ảnh không có màu rõ (ảnh xám, ảnh trắng đen). */
    public const DEFAULT_HUE = 48;

    /** Font: ['title' => file woff2, 'body' => file woff2] trong assets/fonts/web. */
    abstract public function fonts(): array;

    abstract public function css(): string;

    /** Lớp thêm cho .stage (nền, hoạ tiết của catalog). */
    public function stage_class(): string
    {
        return '';
    }

    /**
     * Các kiểu nền của catalog: light (nền sáng), tint (nền màu pha từ ảnh), dark (nền tối pha từ ảnh, chữ sáng).
     * Mỗi ảnh dùng một kiểu, nên các ảnh trong cùng bài xen kẽ nền sáng, nền màu, nền tối.
     */
    public function modes(): array
    {
        return ['light'];
    }

    /** Màu riêng của catalog tính từ sắc độ của ảnh [h 0-360, s 0-1] và kiểu nền → biến CSS. */
    public function palette(float $h, float $s, string $mode = 'light'): array
    {
        return [];
    }

    /**
     * Biến CSS nhận màu khách quy định trong prompt: bg (nền trang), ink (chữ chính), muted (chữ phụ),
     * ink_l (chữ trên giấy sáng đặt trên nền, nếu catalog có), accent (màu nhấn dùng cho chữ, số, thanh).
     * Các sắc nhạt của màu nhấn (nền thẻ, vệt dạ quang) đi theo sắc độ của màu khách nên không cần khai.
     */
    public function brand_vars(): array
    {
        return ['bg' => '--bg', 'ink' => '--ink', 'muted' => '--muted'];
    }

    /** Các dạng có trong catalog: tên hàm dạng là khoá. */
    public function has(string $form): bool
    {
        return method_exists($this, $form) && (new ReflectionMethod($this, $form))->isPublic();
    }

    /**
     * Dựng một dạng. Với dạng vốn chỉ có chữ, $place nói chỗ đặt ảnh minh hoạ khi có ảnh:
     * 'side' = ô dọc bên phải, dồn toàn bộ bố cục chữ sang trái (toạ độ ngang và bề rộng theo px thu lại theo tỷ lệ, chữ tự co theo khối);
     * 'corner' = ảnh ngang ở góc trên phải (khoảng một phần ba bề rộng), tiêu đề hẹp lại, nội dung lùi xuống dưới ảnh.
     * Catalog đổi được chỗ này qua tall_forms() và wide_forms().
     */
    public function render(string $form, array $d, string $place = ''): string
    {
        $has = ($d['photo'] ?? '') !== '';
        $place = in_array($form, $this->tall_forms(), true) ? 'side' : (in_array($form, $this->wide_forms(), true) ? 'corner' : $place);
        $this->place = $has ? $place : '';
        // Dạng xếp ngang nhiều cột: ảnh ngang ở góc trên phải, nội dung giữ đủ bề rộng và bắt đầu dưới ảnh.
        $corner = $place === 'corner' && $has ? $this->corner_frame() : null;
        if ($corner) {
            [$photo_x, $bottom, $body] = $corner;
            $markup = (string) preg_replace_callback('/(<div class="zone[^"]*" data-fit style="left:(\d+)px;top:)(\d+)px;width:(\d+)px;height:(\d+)px/', static function (array $m) use ($photo_x, $bottom, $body): string {
                [$x, $y, $w, $h] = [(int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5]];
                if ($y + $h <= $bottom) {
                    $w = min($w, $photo_x - 50 - $x);
                    $h = $body - 30 - $y;
                } elseif ($y < $body) {
                    $h -= $body - $y;
                    $y = $body;
                }

                return "{$m[1]}{$y}px;width:{$w}px;height:{$h}px";
            }, $this->$form($d));

            return $this->corner_photo($d) . $markup;
        }
        $frame = $place === 'side' && $has ? $this->side_frame() : null;
        if (!$frame) {
            return $this->$form($d);
        }
        [$x0, $x1, $to] = $frame;
        $f = ($to - $x0) / ($x1 - $x0);
        $markup = (string) preg_replace_callback('/\b(left|width):(\d+(?:\.\d+)?)px/', static function (array $m) use ($x0, $f): string {
            $n = (float) $m[2];
            if ($m[1] === 'left') {
                $n = $n >= $x0 ? $x0 + ($n - $x0) * $f : $n;
            } elseif ($n >= 40) {
                $n *= $f;
            }

            return $m[1] . ':' . round($n) . 'px';
        }, $this->$form($d));

        return $this->side_photo($d) . $markup;
    }

    /** Chỗ đặt ảnh của lần dựng hiện tại ('', 'side', 'corner'): dạng dùng để đổi số cột khi vùng chữ hẹp lại. */
    protected string $place = '';

    /** Mọi ảnh của một bài dùng chung một sắc (lấy theo ảnh dựng đầu tiên) thay vì mỗi ảnh một sắc riêng. */
    public function one_color(): bool
    {
        return false;
    }

    /** Các dạng catalog này đặt ảnh vào ô dọc dù mặc định là ảnh ngang: AI vẽ ảnh 9:16. */
    public function tall_forms(): array
    {
        return [];
    }

    /** Các dạng catalog này xếp ngang nên đặt ảnh ngang ở góc trên phải. */
    protected function wide_forms(): array
    {
        return [];
    }

    /** Khách có quy định màu trong prompt: catalog không tự đổi sắc của mảng màu lớn. */
    public bool $branded = false;

    /** Ô ảnh bên phải cho dạng chỉ có chữ: [lề trái nội dung, mép phải nội dung gốc, mép phải mới]. null = catalog không hỗ trợ. */
    protected function side_frame(): ?array
    {
        return null;
    }

    /** HTML ô ảnh bên phải, đi cùng side_frame(). */
    protected function side_photo(array $d): string
    {
        return '';
    }

    /** Ảnh góc trên phải cho dạng xếp ngang: [mép trái ảnh, đáy vùng tiêu đề gốc, đỉnh vùng nội dung dưới ảnh]. null = catalog không hỗ trợ. */
    protected function corner_frame(): ?array
    {
        return null;
    }

    /** HTML ảnh góc trên phải, đi cùng corner_frame(). */
    protected function corner_photo(array $d): string
    {
        return '';
    }

    // ─── Tiện ích dùng chung ───────────────────────────────────────────────────

    protected function e(?string $text): string
    {
        return esc_html((string) $text);
    }

    /** Như e(), nhưng từ ghép và cụm "số + đơn vị" không bị tách khi xuống dòng (vẫn được tách nếu cụm rộng hơn cả cột). */
    protected function keep(?string $text): string
    {
        static $words = null;
        $words ??= (static function (): string {
            $list = array_unique(explode('|', require __DIR__ . '/viet-words.php'));
            usort($list, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

            return implode('|', $list);
        })();
        $html = $this->e($text);

        return preg_replace('/(?<![\p{L}\p{M}\d&#])(?:' . $words . '|\d[\d.,–-]*\s\p{L}{1,5})(?![\p{L}\p{M}])[,.?!:;]*/iu', '<span style="display:inline-block">$0</span>', $html) ?? $html;
    }

    /** Khối chữ tự co: vị trí tuyệt đối theo px trên khung 1600 × 900. */
    protected function zone(int $x, int $y, int $w, int $h, string $inner, string $class = ''): string
    {
        return '<div class="zone ' . $class . '" data-fit style="left:' . $x . 'px;top:' . $y . 'px;width:' . $w . 'px;height:' . $h . 'px"><div class="fit">' . $inner . '</div></div>';
    }

    protected function title(array $d, string $class = ''): string
    {
        return ($d['title'] ?? '') !== '' ? '<h1 class="title ' . $class . '">' . $this->e($d['title']) . '</h1>' : '';
    }

    protected function sub(array $d, string $class = ''): string
    {
        return ($d['sub'] ?? '') !== '' ? '<p class="sub ' . $class . '">' . $this->e($d['sub']) . '</p>' : '';
    }

    /** Nhãn và dòng giải thích của một ý. */
    protected function text(array $item, string $class = ''): string
    {
        return '<div class="txt ' . $class . '"><div class="label">' . $this->e($item['label'] ?? '') . '</div>'
            . (($item['detail'] ?? '') !== '' ? '<div class="detail">' . $this->e($item['detail']) . '</div>' : '') . '</div>';
    }

    /**
     * Hệ số cỡ số lớn của dạng thống kê theo giá trị dài nhất: số dài ("25 tỷ USD") nhỏ lại để mọi ô cùng cỡ
     * và số nằm trên một dòng; 4 ô thì nhỏ thêm.
     */
    protected function stat_scale(array $items): float
    {
        $len = max(array_map(static fn(array $item): int => mb_strlen(trim((string) ($item['value'] ?? ''))), $items ?: [[]]));
        $scale = match (true) {
            $len <= 4 => 1.0,
            $len <= 6 => 0.85,
            $len <= 9 => 0.71,
            default => 0.58,
        };

        return $scale * (count($items) >= 4 ? 0.82 : 1);
    }

    /** Giá trị số viết kiểu Việt Nam: "1,5" và "1.5" là 1,5; "1.200.000" là 1200000; khoảng "8 - 10" lấy số ở giữa. */
    protected function amount(mixed $v): float
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', (string) $v, $m);
        $nums = array_map(static function (string $n): float {
            if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$/', $n) || substr_count($n, '.') > 1) {
                $n = str_replace('.', '', $n);
            } elseif (substr_count($n, ',') > 1 || (str_contains($n, ',') && str_contains($n, '.'))) {
                $n = str_replace(',', '', $n);
            }

            return (float) str_replace(',', '.', $n);
        }, $m[0]);
        if (!$nums) {
            return 0.0;
        }
        $is_range = count($nums) > 1 && preg_match('/^\D*[\d.,]+\s*[-–]\s*[\d.,]+/u', (string) $v);

        return $is_range ? ($nums[0] + $nums[1]) / 2 : $nums[0];
    }

    /** Số kèm đơn vị: "35%", "8–10 tiếng" (đơn vị là chữ thì cách ra, không ngắt dòng). */
    protected function with_unit(mixed $value, mixed $unit): string
    {
        [$value, $unit] = [trim((string) $value), trim((string) $unit)];

        return $value . ($unit !== '' && preg_match('/^\p{L}/u', $unit) ? "\u{00A0}" : '') . $unit;
    }

    /** Bề rộng thanh ngang: đúng tỷ lệ số liệu, luôn chừa đủ chỗ cho giá trị dài nhất ($size: cỡ chữ của giá trị, em; font hẹp thì truyền nhỏ hơn). */
    protected function bar_width(array $d, float $ratio, float $size): string
    {
        $longest = max([1, ...array_map(fn($i): int => mb_strlen($this->with_unit($i['value'] ?? '', $d['unit'] ?? '')), $this->items($d))]);

        return 'calc((100% - ' . round($longest * $size * 0.55 + 3.6, 1) . 'em) * ' . round(max(0.03, $ratio), 3) . ')';
    }

    /** Cột phải của dạng nên/không nên có mang nghĩa phủ định không. "Nên chọn A khi / Nên chọn B khi" thì cả hai đều là lời khuyên. */
    protected function is_dont(string $label): bool
    {
        return !preg_match('/^\s*(?:nên|chọn|phù hợp|khi nào nên)(?![\p{L}\p{M}])(?!\s+(?:tránh|hạn chế|bỏ|ngừng|kiêng))/iu', $label);
    }

    protected function items(array $d, int $max = 8): array
    {
        return array_slice(array_values(array_filter((array) ($d['items'] ?? []), static fn($i) => is_array($i) && ($i['label'] ?? '') !== '')), 0, $max);
    }

    protected function photo(array $d, string $class = '', string $extra = ''): string
    {
        return ($d['photo'] ?? '') !== ''
            ? '<div class="ph ' . $class . '">' . $extra . '<img src="' . esc_attr($d['photo']) . '" alt=""></div>'
            : '';
    }

    private static ?array $lucide = null;

    /** Bộ icon Lucide đã chọn: tên => [nghĩa tiếng Việt, phần hình SVG]. */
    public static function lucide(): array
    {
        return self::$lucide ??= (array) require dirname(__DIR__, 2) . '/assets/icons/lucide.php';
    }

    /**
     * Icon Lucide nét (24 × 24), màu theo chữ (currentColor). Tên không có trong bộ thì trả về chuỗi rỗng:
     * mẫu tự bỏ chỗ icon, không bao giờ vẽ icon sai.
     */
    protected function lu(?string $name, string $style = '', float $stroke = 2, string $cap = 'round'): string
    {
        $set = self::lucide();
        $name = strtolower(trim((string) $name));
        if (!isset($set[$name])) {
            return '';
        }
        $join = $cap === 'round' ? 'round' : 'miter';

        return '<svg class="lu" viewBox="0 0 24 24" style="' . $style . '" fill="none" stroke="currentColor" stroke-width="' . $stroke . '" stroke-linecap="' . $cap . '" stroke-linejoin="' . $join . '">' . $set[$name][1] . '</svg>';
    }

    /** Số ngẫu nhiên cố định theo chuỗi: nét vẽ tay mỗi lần dựng giống nhau. */
    protected function jitter(string $seed, float $amp): float
    {
        return (hexdec(substr(md5($seed), 0, 6)) / 0xFFFFFF * 2 - 1) * $amp;
    }
}
