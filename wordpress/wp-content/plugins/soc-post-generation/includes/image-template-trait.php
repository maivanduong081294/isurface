<?php

/**
 * Mẫu ảnh HTML: 8 catalog (phong cách) × khung bố cục, vẽ thành ảnh qua API render HTML (Chrome headless).
 *
 * - Catalog quyết định font, bo góc, kiểu thẻ, hoạ tiết. Cả bài dùng chung một catalog cho đồng bộ.
 * - Khung bố cục quyết định cấu trúc, chọn theo loại nội dung của từng ảnh (bìa, lợi ích, các bước, lưu ý, thông số...).
 * - Màu chữ, màu nền, màu nhấn tính theo ảnh sản phẩm của từng bài, có kiểm tra độ tương phản.
 *
 * Mọi kích thước thiết kế theo khung rộng 1600px rồi phóng theo cỡ ảnh thật. Chữ trong khối .fit tính bằng em
 * (1em = 10px khi chưa co), đoạn script trong trang tự co chữ cho vừa chỗ trước khi chụp.
 * Lỗi (chưa cấu hình API, API lỗi, ảnh dọc...) thì trả WP_Error để quay về cách vẽ bằng Imagick.
 */
trait SOCPostGenerationImageTemplateTrait
{
    /** Bề rộng khung thiết kế. */
    private const TPL_WIDTH = 1600;

    /** Máy chủ render mặc định khi cấu hình có key mà để trống địa chỉ. */
    private const TPL_RENDER_URL = 'https://img.contentdigi.com/render';

    /** Vị trí chữ so với ảnh: trái, phải, dưới dải ảnh, trên dải ảnh, hai bên ảnh. */
    private const TPL_POSITIONS = ['left', 'right', 'bottom', 'top', 'split'];

    // ─── Danh mục ──────────────────────────────────────────────────────────────

    /**
     * 8 catalog. title/body: tên file woff2 trong assets/fonts/web. theme: auto theo ảnh, hoặc ép dark/light.
     * frame: khung sườn riêng của catalog (cách đặt ảnh và khối chữ), mỗi catalog một kiểu để các bộ mẫu khác hẳn nhau:
     *   block (khối màu trơn cắt thẳng), inset (ảnh đặt trong khung chữ nhật trên nền giấy), diagonal (khối màu cắt chéo),
     *   float (thẻ kính nổi trên ảnh), arch (ảnh trong khung vòm), hud (ảnh tối, khung ngắm quanh sản phẩm),
     *   sticker (ảnh như miếng dán nghiêng viền đậm), gallery (ảnh trong khung viền đôi trên nền tối).
     *
     * @return array<string, array{name: string, title: string, body: string, theme: string, frame: string}>
     */
    private function image_template_catalogs(): array
    {
        return [
            'minimal' => ['name' => 'Tối giản', 'title' => 'BeVietnamPro-Bold', 'body' => 'BeVietnamPro-SemiBold', 'theme' => 'auto', 'frame' => 'block'],
            'editorial' => ['name' => 'Tạp chí', 'title' => 'PlayfairDisplay', 'body' => 'BeVietnamPro-SemiBold', 'theme' => 'light', 'frame' => 'inset'],
            'bold' => ['name' => 'Chữ lớn táo bạo', 'title' => 'Oswald', 'body' => 'BeVietnamPro-SemiBold', 'theme' => 'auto', 'frame' => 'diagonal'],
            'glass' => ['name' => 'Kính mờ', 'title' => 'Lexend', 'body' => 'Lexend', 'theme' => 'auto', 'frame' => 'float'],
            'organic' => ['name' => 'Mộc mạc tự nhiên', 'title' => 'Lora', 'body' => 'Nunito', 'theme' => 'light', 'frame' => 'arch'],
            'tech' => ['name' => 'Công nghệ', 'title' => 'SpaceGrotesk', 'body' => 'Inter', 'theme' => 'dark', 'frame' => 'hud'],
            'playful' => ['name' => 'Vui tươi', 'title' => 'Baloo2', 'body' => 'Baloo2', 'theme' => 'light', 'frame' => 'sticker'],
            'luxury' => ['name' => 'Sang trọng', 'title' => 'CormorantGaramond', 'body' => 'Montserrat', 'theme' => 'dark', 'frame' => 'gallery'],
        ];
    }

    /**
     * Khung bố cục. kind: loại nội dung hợp. min/max: số ý. cover: dựng từ ảnh tách nền, không cần ảnh AI vẽ.
     *
     * data: mẫu cần dữ liệu riêng (xem image_template_extras), không xét số ý.
     *
     * @return array<string, array{kind: string, min: int, max: int, cover?: bool, specs?: bool, mixed?: bool, data?: string, cut?: bool}>
     */
    private function image_template_layouts(): array
    {
        return [
            'cover-behind' => ['kind' => 'cover', 'min' => 0, 'max' => 3, 'cover' => true],
            'cover-split' => ['kind' => 'cover', 'min' => 0, 'max' => 3, 'cover' => true],
            'benefits-checklist' => ['kind' => 'benefits', 'min' => 2, 'max' => 6],
            'benefits-bento' => ['kind' => 'benefits', 'min' => 3, 'max' => 5],
            'benefits-iconcards' => ['kind' => 'benefits', 'min' => 3, 'max' => 4],
            'steps-numbers' => ['kind' => 'steps', 'min' => 3, 'max' => 6],
            'steps-timeline' => ['kind' => 'steps', 'min' => 3, 'max' => 5],
            'caution-groups' => ['kind' => 'caution', 'min' => 2, 'max' => 6],
            'caution-dosdonts' => ['kind' => 'caution', 'min' => 2, 'max' => 6, 'mixed' => true],
            'specs-stats' => ['kind' => 'specs', 'min' => 2, 'max' => 4, 'specs' => true],
            'cover-podium' => ['kind' => 'cover', 'min' => 0, 'max' => 3, 'cover' => true],
            'benefits-hero' => ['kind' => 'benefits', 'min' => 2, 'max' => 5],
            'benefits-tags' => ['kind' => 'benefits', 'min' => 3, 'max' => 6, 'short' => 30],
            'benefits-rows' => ['kind' => 'benefits', 'min' => 2, 'max' => 5],
            'steps-cards' => ['kind' => 'steps', 'min' => 3, 'max' => 4],
            'steps-path' => ['kind' => 'steps', 'min' => 3, 'max' => 5],
            'caution-alert' => ['kind' => 'caution', 'min' => 2, 'max' => 5],
            'caution-xlist' => ['kind' => 'caution', 'min' => 2, 'max' => 6],
            'specs-table' => ['kind' => 'specs', 'min' => 2, 'max' => 6, 'specs' => true],
            'specs-hero' => ['kind' => 'specs', 'min' => 2, 'max' => 4, 'specs' => true],
            'ingredients-grid' => ['kind' => 'ingredients', 'min' => 3, 'max' => 6],
            'ingredients-chips' => ['kind' => 'ingredients', 'min' => 2, 'max' => 6],
            'compare-rows' => ['kind' => 'compare', 'min' => 2, 'max' => 5],
            'compare-vs' => ['kind' => 'compare', 'min' => 2, 'max' => 4],
            'faq-answer' => ['kind' => 'faq', 'min' => 1, 'max' => 4],
            'compare-table' => ['kind' => 'compare', 'min' => 0, 'max' => 0, 'data' => 'table'],
            'choose-list' => ['kind' => 'choose', 'min' => 0, 'max' => 0, 'data' => 'choose'],
            'schedule-list' => ['kind' => 'schedule', 'min' => 0, 'max' => 0, 'data' => 'schedule'],
            'big-number' => ['kind' => 'number', 'min' => 0, 'max' => 0, 'data' => 'number'],
            'size-chart' => ['kind' => 'size', 'min' => 0, 'max' => 0, 'data' => 'size'],
            'inbox-tray' => ['kind' => 'inbox', 'min' => 0, 'max' => 0, 'data' => 'inbox'],
            // Chỉ dựng được từ ảnh tách nền (product_card_image), không đặt lên ảnh AI vẽ.
            'dimension-lines' => ['kind' => 'dims', 'min' => 0, 'max' => 0, 'data' => 'dims', 'cut' => true],
        ];
    }

    /**
     * Dữ liệu riêng mà nội dung ảnh này có: bảng so sánh, chọn loại, lịch dùng, bảng size, đồ trong hộp, một con số nổi bật.
     * Có ý cảnh báo thì không dùng mẫu nào ở đây, vì các mẫu này không in các ý đó.
     */
    private function image_template_extras(array $text): array
    {
        if (!empty($text['has_caution']) || !empty($text['warning'])) {
            return [];
        }
        $out = array_filter(['table' => $text['table'] ?? [], 'choose' => $text['choose'] ?? [], 'schedule' => $text['schedule'] ?? [], 'size' => $text['size'] ?? [], 'inbox' => $text['inbox'] ?? [], 'dims' => $text['dims'] ?? []]);
        $points = array_values($text['points'] ?? []);
        // Danh sách phải in đủ mục: mẫu ít dòng hơn số mục sẽ làm mất nội dung.
        if (!empty($text['complete'])) {
            foreach (['choose', 'schedule'] as $field) {
                if (isset($out[$field]) && count($out[$field]) < count($points)) {
                    unset($out[$field]);
                }
            }

            return $out;
        }
        // Một con số lớn: ý đứng đầu (đáng chú ý nhất) là một thông số ngắn có tên và có giải thích.
        $spec = $points && empty($text['steps']) && empty($text['compare']) ? $this->split_image_spec((string) $points[0]['label']) : null;
        if ($spec && ($points[0]['detail'] ?? '') !== '' && preg_match('/^(\d[\d.,]{0,5})\s*(\D{1,7})$/u', $spec['value'], $match)) {
            $out['number'] = ['number' => $match[1], 'unit' => trim($match[2]), 'name' => $spec['name'], 'detail' => (string) $points[0]['detail']];
        }

        return $out;
    }

    /** Từ khoá chính của bài (tên sản phẩm bài viết về). */
    private function image_template_product(int $post_id): string
    {
        return $post_id ? trim((string) (array_values(array_filter((array) get_post_meta($post_id, 'pg_crawl_all_kw', true)))[0] ?? '')) : '';
    }

    /**
     * Đưa cột của sản phẩm chính lên đầu để tô nổi. Chỉ tô khi AI đánh dấu cột đó VÀ tên cột khớp từ khoá chính của bài,
     * đồng thời không cột nào khác cũng khớp. Các bên ngang hàng thì không tô cột nào.
     *
     * @return array{columns: string[], rows: array, main: bool}
     */
    private function image_template_table(array $table, string $product): array
    {
        $words = static fn(string $text): array => array_values(array_diff(
            preg_match_all('/[\p{L}\p{M}\d]+/u', mb_strtolower($text), $found) ? $found[0] : [],
            ['bản', 'loại', 'dòng', 'mẫu', 'sản', 'phẩm', 'chiếc', 'cái']
        ));
        $key = $words($product);
        $hits = array_keys(array_filter($table['columns'], static function (string $name) use ($words, $key): bool {
            $own = $words($name);

            return $own && $key && (!array_diff($own, $key) || !array_diff($key, $own));
        }));
        $marked = array_search(mb_strtolower((string) ($table['main'] ?? '')), array_map('mb_strtolower', $table['columns']), true);
        $marked = ($table['main'] ?? '') === '*' ? ($hits[0] ?? false) : $marked;
        $main = $marked !== false && $hits === [$marked];
        if ($main && $marked > 0) {
            $first = static fn(array $list): array => [$list[$marked], ...array_values(array_diff_key($list, [$marked => 1]))];
            $table['columns'] = $first($table['columns']);
            $table['rows'] = array_map(static fn(array $row): array => ['cells' => $first($row['cells'])] + $row, $table['rows']);
        }

        return ['columns' => $table['columns'], 'rows' => $table['rows'], 'main' => $main];
    }

    // ─── Chọn mẫu ──────────────────────────────────────────────────────────────

    /** Đã cấu hình API render HTML cho cấu hình này. */
    private function can_render_html_image(int $partner_id = 0): bool
    {
        $api = $this->render_api_config($partner_id);

        return $api['url'] !== '' && $api['key'] !== '';
    }

    /** @return array{url: string, key: string, timeout: int} */
    private function render_api_config(int $partner_id = 0): array
    {
        $api = apply_filters('pg_render_api', [
            'url' => $partner_id ? (string) get_post_meta($partner_id, 'pg_render_api_url', true) : '',
            'key' => $partner_id ? (string) get_post_meta($partner_id, 'pg_render_api_key', true) : '',
            'timeout' => 60,
        ], $partner_id);

        $url = trim((string) ($api['url'] ?? ''));
        $key = trim((string) ($api['key'] ?? ''));
        // Có key mà chưa nhập địa chỉ, hoặc còn lưu tên miền cũ đã ngừng: dùng máy chủ render mặc định.
        if (($url === '' && $key !== '') || wp_parse_url($url, PHP_URL_HOST) === 'img.seooneclick.vn') {
            $url = self::TPL_RENDER_URL;
        }

        return ['url' => $url, 'key' => $key, 'timeout' => max(10, (int) ($api['timeout'] ?? 60))];
    }

    /** Loại nội dung của ảnh: steps, caution, specs, compare, ingredients, benefits. */
    private function image_template_kind(array $text): string
    {
        $points = $text['points'] ?? [];
        if (!empty($text['steps']) && empty($text['has_caution']) && $this->image_points_are_steps($points)) {
            return 'steps';
        }
        if (!empty($text['has_caution']) || $this->is_caution_title((string) ($text['title'] ?? ''))) {
            return 'caution';
        }
        // Câu hỏi nhận trước thông số: câu trả lời hay có số ("sau 1 đến 2 tuần") dễ bị hiểu nhầm là thông số.
        if (preg_match('/\?\s*$|^(có nên|bao lâu|vì sao|tại sao|làm sao|làm thế nào|có an toàn|có tốt)/iu', trim((string) ($text['title'] ?? '')))) {
            return 'faq';
        }
        $specs = count(array_filter($points, fn(array $point): bool => (bool) $this->split_image_spec($point['label'])));
        if ($specs >= 2 && $specs * 2 >= count($points)) {
            return 'specs';
        }
        if (!empty($text['compare'])) {
            return 'compare';
        }
        if (preg_match('/thành phần|nguyên liệu|chất liệu|cấu tạo/iu', (string) ($text['title'] ?? ''))) {
            return 'ingredients';
        }

        return 'benefits';
    }

    /**
     * Các ý là việc cần làm (mở đầu bằng động từ như "Nghiền", "Trộn", "Đắp"), không phải công dụng.
     * Chủ đề "Cách dùng..." nhưng các ý là công dụng ("Giảm đau đầu", "Thông mũi") thì không đánh số bước.
     */
    private function image_points_are_steps(array $points): bool
    {
        if (count($points) < 2) {
            return false;
        }
        $verbs = 'nghiền|xay|trộn|khuấy|đắp|thoa|bôi|xoa|massage|rửa|lau|sắc|đun|nấu|hãm|pha|ngâm|rót|đổ|cho|thêm|lọc|uống|ăn|dùng|sử dụng|bảo quản|cất|giữ|để|đặt|phơi|sấy|cắt|thái|bóc|lấy|chọn|mở|đóng|bật|tắt|nhấn|bấm|giữ|cắm|rút|sạc|kết nối|ghép|lắp|tháo|gắn|vặn|siết|cài|cài đặt|tải|đăng nhập|chọn|kiểm tra|vệ sinh|xịt|làm sạch|làm khô|làm ẩm|chờ|đợi|ủ|hấp|chiên|nướng|luộc|xào|trải|gấp|treo|đeo|mặc|tập|khởi động|thư giãn|hít|thở';
        $hits = 0;
        foreach ($points as $point) {
            $hits += (int) preg_match('/^(?:bước \d+\s*[:.-]?\s*)?(?:' . $verbs . ')(?:\s|$)/iu', trim((string) $point['label']));
        }

        return $hits * 2 >= count($points);
    }

    /**
     * Catalog của bài: cấu hình chọn sẵn, hoặc tự chọn theo ngành hàng. Lưu lại để mọi ảnh của bài dùng chung.
     */
    private function image_template_catalog_for(int $post_id, int $partner_id): string
    {
        $catalogs = $this->image_template_catalogs();
        $fixed = (string) $this->get_scoped_image_setting('pg_image_catalog', $partner_id, 'post', $post_id);
        if (isset($catalogs[$fixed])) {
            return $fixed;
        }
        $round = (int) get_post_meta($post_id, 'pg_image_round', true);
        $saved = get_post_meta($post_id, 'pg_image_catalog_used', true);
        if (is_array($saved) && isset($catalogs[$saved['catalog'] ?? '']) && (int) ($saved['round'] ?? -1) === $round) {
            return $saved['catalog'];
        }
        $subject = mb_strtolower(implode(' ', [
            get_post_field('post_title', $post_id, 'raw'),
            (string) get_post_meta($post_id, 'pg_crawl_category', true),
        ]));
        // Mỗi ngành vài phong cách hợp; chọn xoay theo bài để các bài cùng ngành không giống hệt nhau.
        $fits = [
            'thảo dược|dược liệu|đông y|trà|thực phẩm|hạt dinh dưỡng|mật ong|nông sản|hữu cơ|organic|thiên nhiên|đặc sản|ngũ cốc' => ['organic', 'editorial', 'minimal'],
            'mỹ phẩm|làm đẹp|serum|kem dưỡng|kem chống nắng|son|nước hoa|dưỡng da|chăm sóc da|skincare|spa|trang điểm' => ['luxury', 'glass', 'editorial'],
            'điện thoại|smartphone|iphone|samsung|laptop|macbook|surface|máy tính|tablet|ipad|tai nghe|loa|camera|điện tử|công nghệ|sạc|chuột|bàn phím|màn hình|router|wifi|đồng hồ thông minh|smartwatch|gaming|chip|ssd|ổ cứng|bluetooth' => ['tech', 'glass', 'bold'],
            'trẻ em|em bé|mẹ và bé|đồ chơi|bỉm|sữa bột|xe đẩy|trẻ sơ sinh' => ['playful', 'minimal', 'organic'],
            'thú cưng|chó|mèo|cún|pet' => ['playful', 'organic', 'minimal'],
            'thời trang|quần|áo|váy|giày|dép|túi xách|trang sức|đồng hồ' => ['editorial', 'luxury', 'bold'],
            'nội thất|sofa|giường|tủ|bàn ăn|bàn làm việc|ghế|đèn|trang trí|decor|phòng khách|phòng ngủ' => ['minimal', 'editorial', 'glass'],
            'gia dụng|nhà bếp|nồi|chảo|máy xay|lò nướng|lò vi sóng|nồi chiên|máy lọc|máy hút bụi|robot hút bụi|quạt|bếp từ|ấm siêu tốc' => ['minimal', 'glass', 'editorial'],
            'thể thao|gym|tập luyện|chạy bộ|xe đạp|ô tô|xe máy|dụng cụ|máy khoan|máy mài|cơ khí' => ['bold', 'tech', 'minimal'],
        ];
        $pool = ['minimal', 'glass', 'editorial', 'bold'];
        // Ngành có nhiều từ khoá khớp nhất (khớp nguyên từ: "sạc" không khớp vào "sạch", "loa" không khớp vào "loại").
        // Tên bài và chuyên mục trước; không khớp ngành nào thì đoán theo đoạn đầu nội dung bài.
        $intro = mb_strtolower(mb_substr(wp_strip_all_tags((string) get_post_field('post_content', $post_id, 'raw')), 0, 800));
        foreach ([$subject, $intro] as $haystack) {
            $best = 0;
            foreach ($fits as $pattern => $list) {
                $hits = preg_match_all('/(?<![\p{L}\p{M}])(?:' . $pattern . ')(?![\p{L}\p{M}])/u', $haystack, $found) ? count(array_unique($found[0])) : 0;
                if ($hits > $best) {
                    [$best, $pool] = [$hits, $list];
                }
            }
            if ($best) {
                break;
            }
        }
        $catalog = $pool[($post_id + $round) % count($pool)];
        update_post_meta($post_id, 'pg_image_catalog_used', ['catalog' => $catalog, 'round' => $round]);

        return $catalog;
    }

    /**
     * Khung bố cục cho ảnh: đúng loại nội dung, đủ dữ liệu, chưa dùng trong bài và lâu chưa dùng ở cấu hình này.
     */
    private function pick_image_template(array $text, string $kind, int $post_id, int $partner_id, bool $cover): string
    {
        $layouts = $this->image_template_layouts();
        $count = count($text['points'] ?? []);
        $specs = count(array_filter($text['points'] ?? [], fn(array $point): bool => (bool) $this->split_image_spec($point['label'])));
        $mixed = count(array_filter(array_column($text['points'] ?? [], 'caution'))) > 0 && count(array_filter(array_column($text['points'] ?? [], 'caution'))) < $count;
        $candidates = [];
        $extras = $cover ? [] : $this->image_template_extras($text);
        $used = $this->image_template_used($post_id, 'pg_image_layouts_used');
        foreach ($layouts as $id => $layout) {
            if (!empty($layout['data'])) {
                // Một con số lớn để đổi nhịp: mỗi bài tối đa một ảnh, và chỉ thay cho ảnh lợi ích hoặc thông số.
                if (empty($layout['cut']) && isset($extras[$layout['data']]) && ($id !== 'big-number' || in_array($kind, ['benefits', 'specs'], true) && !in_array($id, $used, true))) {
                    $candidates[] = $id;
                }
                continue;
            }
            if (!empty($layout['cover']) !== $cover || ($cover ? false : $layout['kind'] !== $kind)) {
                continue;
            }
            if (!$cover && ($count < $layout['min'] || $count > $layout['max'])) {
                continue;
            }
            $longest = max(array_map(static fn(array $point): int => mb_strlen((string) $point['label']), $text['points'] ?? []) ?: [0]);
            if (!empty($layout['specs']) && $specs < 2 || !empty($layout['mixed']) && !$mixed || !empty($layout['short']) && $longest > $layout['short']) {
                continue;
            }
            $candidates[] = $id;
        }
        // Không có khung đúng loại: lợi ích dạng danh sách chứa được mọi nội dung.
        if (!$candidates) {
            $candidates = $cover ? [] : array_values(array_filter(['benefits-checklist'], fn($id) => $count >= 2 && $count <= 6));
        }
        if (!$candidates) {
            return '';
        }
        // Nội dung có sẵn bảng, lựa chọn hoặc lịch dùng thì mẫu đúng dạng đó rõ nghĩa hơn; trong bài đã dùng rồi thì xoay mẫu khác.
        $exact = array_diff(array_intersect(['compare-table', 'choose-list', 'schedule-list'], $candidates), $used);
        // Bảng size và đồ trong hộp đọc thẳng từ bài: rõ nghĩa nhất, xét trước.
        $cards = array_diff(array_intersect(array_keys(self::TPL_CARDS), $candidates), $used);
        $exact = $cards ?: $exact;
        $candidates = $exact ? array_values($exact) : $candidates;
        $recent = (array) get_option('pg_image_layouts_recent_' . $partner_id, []);
        usort($candidates, static function (string $a, string $b) use ($used, $recent): int {
            $score = static fn(string $id): int => (in_array($id, $used, true) ? 100 : 0) + (int) (array_search($id, array_reverse($recent), true) === false ? 0 : 50 - array_search($id, array_reverse($recent), true));
            return $score($a) <=> $score($b) ?: strcmp($a, $b);
        });
        $pick = $candidates[0];
        $this->image_template_remember($post_id, 'pg_image_layouts_used', $pick);
        update_option('pg_image_layouts_recent_' . $partner_id, array_slice([...array_diff($recent, [$pick]), $pick], -30), false);

        return $pick;
    }

    /**
     * Danh sách đã dùng của lượt tạo ảnh hiện tại; sang lượt mới (tạo lại ảnh) thì tính lại từ đầu.
     * Mỗi lần dùng là một dòng meta riêng "lượt|giá trị": các ảnh của cùng bài xử lý song song
     * chỉ thêm dòng, không ghi đè danh sách của nhau.
     */
    private function image_template_used(int $post_id, string $key): array
    {
        $round = (int) get_post_meta($post_id, 'pg_image_round', true);
        $out = [];
        foreach (get_post_meta($post_id, $key, false) as $row) {
            if (is_string($row) && str_starts_with($row, $round . '|')) {
                $out[] = substr($row, strlen($round . '|'));
            }
        }

        return $out;
    }

    private function image_template_remember(int $post_id, string $key, string $value): void
    {
        $round = (int) get_post_meta($post_id, 'pg_image_round', true);
        // Bỏ dòng của các lượt cũ (và dạng mảng lưu trước đây).
        foreach (get_post_meta($post_id, $key, false) as $row) {
            if (!is_string($row) || !str_starts_with($row, $round . '|')) {
                delete_post_meta($post_id, $key, $row);
            }
        }
        add_post_meta($post_id, $key, $round . '|' . $value);
    }
    // ─── Dựng ảnh ──────────────────────────────────────────────────────────────

    /**
     * Ảnh có chữ từ ảnh AI vẽ: chọn khung theo nội dung, tính màu theo ảnh rồi gửi lên API render.
     *
     * @return array|WP_Error ['mimeType', 'data']
     */
    private function render_photo_template(array $image, array $text, array $variant, int $post_id, int $partner_id, string $catalog = '', string $layout = '', string $pos = ''): array|WP_Error
    {
        if (!$this->can_render_html_image($partner_id) || !class_exists('Imagick')) {
            return new WP_Error('pg_tpl_off', 'Chưa cấu hình API render HTML hoặc thiếu Imagick.');
        }
        try {
            $photo = new Imagick();
            $photo->readImageBlob((string) base64_decode((string) ($image['data'] ?? ''), true));
        } catch (Throwable $error) {
            return new WP_Error('pg_tpl_image', $error->getMessage());
        }
        $width = $photo->getImageWidth();
        $height = $photo->getImageHeight();
        $box = array_map('floatval', array_values($variant['subject_box'] ?? []));
        if ($width / $height < 1.2 || count($box) !== 4) {
            return new WP_Error('pg_tpl_skip', 'Không phải ảnh ngang hoặc chưa có khung sản phẩm.');
        }
        $text = $this->image_template_drop_title_echo($text);
        $catalog = $catalog ?: $this->image_template_catalog_for($post_id, $partner_id);
        $kind = $this->image_template_kind($text);
        $layout = $layout ?: $this->pick_image_template($text, $kind, $post_id, $partner_id, false);
        if ($layout === '') {
            return new WP_Error('pg_tpl_none', 'Không có khung hợp với nội dung.');
        }
        if (isset(self::TPL_CARDS[$layout])) {
            return $this->render_product_card($photo, false, $box, $layout, $text, $width, $height, (string) ($image['mimeType'] ?? 'image/png'), $post_id, $partner_id, $catalog);
        }
        // Mẫu có dữ liệu riêng: chỗ của chữ tính theo các dòng của nó, không theo các ý.
        $extra = null;
        $shape = $text;
        $only = [];
        if ($need = $this->image_template_layouts()[$layout]['data'] ?? '') {
            $extra = $this->image_template_extras($text)[$need] ?? null;
            if (!$extra) {
                return new WP_Error('pg_tpl_none', 'Nội dung không có dữ liệu cho mẫu ' . $layout . '.');
            }
            $kind = $this->image_template_layouts()[$layout]['kind'];
            $labels = $need === 'number' ? ['', ''] : array_column($need === 'table' ? $extra['rows'] : $extra, $need === 'table' ? 'name' : 'when');
            $shape['points'] = array_map(static fn(string $label): array => ['label' => $label, 'detail' => ''], $labels);
            if ($need === 'table') {
                $extra = $this->image_template_table($extra, $this->image_template_product($post_id));
                // Bảng 3 cột, hoặc khung chéo có cột chữ hẹp: cần cả bề ngang ảnh. Bảng 2 cột đặt cạnh ảnh thì chữ to hơn.
                $wide = count($extra['columns']) > 2 || $this->image_template_catalogs()[$catalog]['frame'] === 'diagonal';
                $only = $wide ? ['bottom', 'top'] : ['left', 'right'];
            } elseif ($need !== 'number' && count($extra) > 3) {
                // Bốn dòng đặt cạnh ảnh thì chữ quá nhỏ: chia thành bốn cột dưới hoặc trên ảnh.
                $only = ['bottom', 'top'];
            }
            $text['points'] = [];
        }
        [$left, , $right] = $box;
        $side = $left >= 1 - $right ? 'left' : 'right';
        $free = max($left, 1 - $right);
        $design_h = (int) round(self::TPL_WIDTH * $height / $width);
        $info = $this->image_template_catalogs()[$catalog];
        // Ảnh có hai sản phẩm đứng cạnh nhau: ô dọc (khung vòm hẹp hơn) cắt mất một bên, dùng dải ảnh ngang.
        $wide = $right - $left > ($info['frame'] === 'arch' ? 0.46 : 0.52);
        if ($wide && $need && $need !== 'number') {
            $only = ['bottom', 'top'];
        }
        $pos = in_array($pos, self::TPL_POSITIONS, true) ? $pos : $this->pick_image_template_position($shape, $side, $post_id, $layout, $info['frame'], $only, $wide);
        if ($only && !in_array($pos, $only, true)) {
            $pos = $only[0];
        }
        if ($pos === 'split' && !$this->image_template_can_split($layout, $info['frame'])) {
            $pos = $side;
        }
        $geo = $this->image_template_geometry($info['frame'], $box, $side, $free, $design_h, $pos);
        $palette = $this->image_template_palette($photo, $box, $side, $free, $geo['win'] ? ($info['theme'] === 'auto' ? 'light' : $info['theme']) : $info['theme'], false, $catalog, $post_id);

        $data = [
            'kind' => $kind,
            'title' => (string) ($text['title'] ?? ''),
            'eyebrow' => $this->image_template_eyebrow_for($text, $kind, $post_id),
            'points' => $this->image_template_points($text),
            'extra' => $extra,
            'side' => $geo['side'],
            'pos' => $geo['pos'],
            'frame' => $info['frame'],
            'panel' => $geo['panel'],
            'panel2' => $geo['panel2'] ?? null,
            'win' => $geo['win'],
            'box' => $box,
            'bg' => $this->image_template_jpeg($photo, 84),
        ];
        $html = $this->build_image_template_html($layout, $catalog, $data, $palette, self::TPL_WIDTH, $design_h);

        return $this->render_image_html($html, $width, $height, (string) ($image['mimeType'] ?? 'image/png'), $partner_id);
    }

    /**
     * Vị trí chữ và ảnh của ảnh này: hợp với lượng chữ, ít dùng nhất trong bài để các ảnh liền nhau đổi chỗ.
     *
     * left/right: chữ bên trái/phải. bottom/top: tiêu đề cạnh ảnh ngang (ảnh bên phải/trái), các ý dàn một hàng bên dưới.
     * split: ảnh ở giữa, tiêu đề một bên, nội dung bên kia.
     */
    /**
     * Ảnh ở giữa để hai cột chữ hẹp: chỉ hợp kiểu danh sách một cột.
     * Khung float (Kính mờ) mất thêm lề trong của thẻ kính nên không dùng; faq-answer cần câu trả lời nằm trọn một dòng.
     */
    private function image_template_can_split(string $layout, string $frame): bool
    {
        return $frame !== 'float'
            && in_array($layout, ['benefits-checklist', 'benefits-rows', 'steps-timeline', 'steps-numbers', 'steps-path', 'specs-stats', 'specs-table', 'caution-xlist', 'compare-rows'], true);
    }

    private function pick_image_template_position(array $text, string $side, int $post_id, string $layout = '', string $frame = '', array $only = [], bool $wide = false): string
    {
        $points = array_values($text['points'] ?? []);
        $count = count($points);
        // Dòng giải thích in nhỏ và tự xuống dòng; độ dài nhãn mới quyết định bố cục có vừa không.
        $longest = 0;
        foreach ($points as $point) {
            $longest = max($longest, mb_strlen(trim((string) $point['label'])));
        }
        // Phía trống trong ảnh AI vẽ luôn hợp; phía kia cần cắt ảnh vào ô.
        $options = [$side, $side === 'left' ? 'right' : 'left'];
        // Dải ảnh ngang chỉ chừa một dải chữ thấp: chỉ hợp ít ý, ý ngắn.
        if ($count >= 2 && $count <= 4 && $longest <= 34 && mb_strlen((string) ($text['title'] ?? '')) <= 48) {
            array_push($options, 'bottom', 'top');
        }
        if ($count >= 2 && $count <= 5 && $longest <= 30 && $this->image_template_can_split($layout, $frame)) {
            $options[] = 'split';
        }
        if ($wide && in_array('bottom', $options, true)) {
            $options = ['bottom', 'top'];
        }
        if ($only) {
            // Giữ thứ tự ưu tiên ở trên: phía trống của ảnh đứng trước.
            $options = array_values(array_intersect($options, $only)) ?: array_values($only);
        }
        $used = $post_id ? $this->image_template_used($post_id, 'pg_image_positions_used') : [];
        $uses = array_count_values(array_filter($used, 'is_string'));
        $last = end($used) ?: '';
        usort($options, static function (string $a, string $b) use ($uses, $last, $options): int {
            $score = static fn(string $id): int => ($uses[$id] ?? 0) * 10 + ($id === $last ? 100 : 0) + array_search($id, $options, true);
            return $score($a) <=> $score($b);
        });
        if ($post_id) {
            $this->image_template_remember($post_id, 'pg_image_positions_used', $options[0]);
        }

        return $options[0];
    }

    /**
     * Vị trí khối chữ và khung ảnh (đơn vị px của khung thiết kế 1600px).
     *
     * - Ảnh phủ kín (block, diagonal, float, hud) khi chữ đặt ở phía trống của ảnh và đủ rộng.
     * - Còn lại ảnh đặt trong ô: ô dọc bên trái/phải/giữa cắt quanh sản phẩm, hoặc hai hàng (bottom/top):
     *   hàng trên là tiêu đề cạnh ảnh ngang (bottom: ảnh bên phải, top: ảnh bên trái), hàng dưới là các ý dàn hết bề ngang.
     * - Khung block và diagonal: ảnh tràn sát mép khung, không viền.
     *
     * @return array{pos: string, side: string, panel: array, panel2?: array, win: ?array}
     */
    private function image_template_geometry(string $frame, array $box, string $side, float $free, int $design_h, string $pos = ''): array
    {
        $W = self::TPL_WIDTH;
        $H = $design_h;
        $m = 76;
        $pos = $pos ?: $side;
        [$l, $t, $r, $b] = $box;
        $panel = static fn(float $x, float $y, float $w, float $h): array => ['x' => (int) $x, 'y' => (int) $y, 'w' => (int) $w, 'h' => (int) $h, 'reach' => ($x + $w) / $W];
        if (!in_array($frame, ['inset', 'arch', 'sticker', 'gallery'], true) && $pos === $side) {
            $pad = $frame === 'float' ? 40 : 0;
            $w = (int) min($W * 0.42, $free * $W - $m - 50 - $pad);
            // Chỗ trống quá hẹp cho khối chữ: chuyển sang đặt ảnh vào ô.
            // Khung chéo: mảng màu hẹp dần 140px về phía đáy, khối chữ chừa phần đó để chữ không bị cắt chéo
            // (độ vươn của mảng màu vẫn tính theo bề rộng đầy đủ).
            $cut = $frame === 'diagonal' ? 150 : 0;
            if ($w - $cut >= 460) {
                $x = $side === 'left' ? $m : $W - $m - $w + $cut;
                $out = $panel($x, 70, $w - $cut, $H - 140);
                $out['cut'] = $cut;
                $out['reach'] = ($m + $w) / $W;

                return ['pos' => $pos, 'side' => $side, 'panel' => $out, 'win' => null];
            }
        }
        $mx = $frame === 'sticker' ? 110 : ($frame === 'gallery' ? 96 : $m);
        $my = $frame === 'arch' ? 56 : ($frame === 'sticker' ? 84 : $m);
        $cxr = ($l + $r) / 2;
        $cyr = ($t + $b) / 2;
        $bleed = in_array($frame, ['block', 'diagonal'], true);

        if ($pos === 'top' || $pos === 'bottom') {
            $photo_right = $pos === 'bottom';
            $top = $bleed ? 0 : ($frame === 'sticker' ? 64 : ($frame === 'gallery' ? 68 : 52));
            $h = (int) round($H * ($bleed ? 0.56 : 0.5));
            // Sản phẩm thu vừa chiều cao ô, ảnh chỉ rộng tới hết phần nét (không lấp mép bằng ảnh nhoè).
            $sc = max($h / $H, min(1.2, ($h - 36) / max(0.2, ($b - $t) * $H), $W * 0.54 / max(0.2, ($r - $l) * $W)));
            $w = (int) min($W * 0.56, $W * $sc);
            $sc = max($sc, $w / $W);
            $side_x = $bleed ? 0 : $mx;
            $x = $photo_right ? $W - $side_x - $w : $side_x;
            $bx = (int) round(min(0, max($w - $W * $sc, $w / 2 - $cxr * $W * $sc)));
            $by = (int) round(min(0, max($h - $H * $sc, $h / 2 - $cyr * $H * $sc)));
            $gap = $frame === 'diagonal' ? 50 : 70;
            $head_w = $W - $w - $side_x - $m - $gap;
            $text_y = $top + $h + ($frame === 'sticker' ? 50 : 42);

            return [
                'pos' => $pos, 'side' => $photo_right ? 'left' : 'right',
                'panel' => $panel($photo_right ? $m : $x + $w + $gap, $top + ($bleed ? 44 : 0), $head_w, $h - ($bleed ? 60 : 0)),
                'panel2' => $panel($m, $text_y, $W - 2 * $m, $H - $text_y - 46),
                'win' => ['x' => $x, 'y' => $top, 'w' => $w, 'h' => $h, 'bw' => (int) round($W * $sc), 'bh' => (int) round($H * $sc), 'bx' => $bx, 'by' => $by],
            ];
        }

        if ($bleed) {
            $my = 0;
            $mx = 0;
        }
        $win_h = $H - 2 * $my;
        $sc = $win_h / $H;
        if ($pos === 'split') {
            // Khung chéo: hai mép nghiêng lấn vào ô mỗi bên 90px, nới ô để không cắt vào sản phẩm.
            $win_w = (int) ($frame === 'diagonal'
                ? max($W * 0.28, min($W * 0.36, ($r - $l) * $W * $sc + 200))
                : max($W * 0.26, min($W * 0.32, ($r - $l) * $W * $sc + 90)));
        } else {
            // Ô đủ rộng chứa trọn sản phẩm (tối thiểu 36%, tối đa 50% bề ngang; thẻ kính mất thêm lề trong nên ô ảnh nhường 6%).
            $win_w = (int) min($W * ($frame === 'float' ? 0.44 : 0.5), max($W * 0.36, ($r - $l) * $W * $sc + 150));
        }
        if ($frame === 'arch') {
            $win_w = (int) min($win_w, $win_h * 0.82);
        }
        $sc = max($sc, $win_w / $W);
        $bx = (int) round(min(0, max($win_w - $W * $sc, $win_w / 2 - $cxr * $W * $sc)));
        $by = (int) round(min(0, max($win_h - $H * $sc, $win_h / 2 - $cyr * $H * $sc)));
        $win = ['y' => $my, 'w' => $win_w, 'h' => $win_h, 'bw' => (int) round($W * $sc), 'bh' => (int) round($H * $sc), 'bx' => $bx, 'by' => $by];
        $gap = 84;
        if ($pos === 'split') {
            $win['x'] = (int) round(($W - $win_w) / 2);
            $pw = $win['x'] - $gap - $m;

            return [
                'pos' => 'split', 'side' => 'left',
                'panel' => $panel($m, 70, $pw, $H - 140),
                'panel2' => $panel($win['x'] + $win_w + $gap, 70, $pw, $H - 140),
                'win' => $win,
            ];
        }
        $win['x'] = $pos === 'left' ? $W - $mx - $win_w : $mx;
        $pw = $W - $mx - $m - $win_w - $gap - 6;

        return [
            'pos' => $pos, 'side' => $pos,
            'panel' => $panel($pos === 'left' ? $m : $mx + $win_w + $gap, 70, $pw, $H - 140),
            'win' => $win,
        ];
    }

    /**
     * Ảnh bìa từ ảnh sản phẩm tách nền.
     *
     * @param array $cover ['word', 'tagline', 'chips' => string[]]
     * @return array|WP_Error
     */
    private function render_cover_template(string $cutout_png, array $cover, array $accent, int $width, int $height, int $post_id, int $partner_id, string $catalog = '', string $layout = ''): array|WP_Error
    {
        if (!$this->can_render_html_image($partner_id) || !class_exists('Imagick')) {
            return new WP_Error('pg_tpl_off', 'Chưa cấu hình API render HTML hoặc thiếu Imagick.');
        }
        if ($width / $height < 1.2) {
            return new WP_Error('pg_tpl_skip', 'Ảnh bìa HTML chỉ dựng cho ảnh ngang.');
        }
        try {
            $pack = new Imagick();
            $pack->readImageBlob($cutout_png);
        } catch (Throwable $error) {
            return new WP_Error('pg_tpl_image', $error->getMessage());
        }
        $catalog = $catalog ?: $this->image_template_catalog_for($post_id, $partner_id);
        $layout = $layout ?: $this->pick_image_template(['points' => []], 'cover', $post_id, $partner_id, true);
        if ($layout === '') {
            return new WP_Error('pg_tpl_none', 'Không có khung ảnh bìa.');
        }
        $palette = $this->image_template_palette($pack, [0, 0, 1, 1], 'left', 1, $this->image_template_catalogs()[$catalog]['theme'], true, $catalog, $post_id);
        $data = [
            'kind' => 'cover',
            'word' => (string) ($cover['word'] ?? ''),
            'tagline' => (string) ($cover['tagline'] ?? ''),
            'chips' => array_values(array_slice((array) ($cover['chips'] ?? []), 0, 3)),
            'cutout' => $this->image_template_cutout($pack),
            'ratio' => $pack->getImageWidth() / max(1, $pack->getImageHeight()),
        ];
        $html = $this->build_image_template_html($layout, $catalog, $data, $palette, self::TPL_WIDTH, (int) round(self::TPL_WIDTH * $height / $width));

        return $this->render_image_html($html, $width, $height, 'image/png', $partner_id);
    }

    /** Gửi trang HTML lên API render. @return array|WP_Error */
    private function render_image_html(string $html, int $width, int $height, string $mime, int $partner_id = 0): array|WP_Error
    {
        $api = $this->render_api_config($partner_id);
        if ($api['url'] === '' || $api['key'] === '') {
            return new WP_Error('pg_tpl_off', 'Chưa cấu hình API render HTML.');
        }
        // Máy chủ render giới hạn cỡ ảnh (bề ngang tối đa 2400px): xin ảnh nhỏ hơn đúng tỷ lệ rồi phóng lại cỡ gốc.
        $max = (int) apply_filters('pg_render_api_max_side', 2400);
        $scale = min(1, $max / max($width, $height));
        $req_w = (int) round($width * $scale);
        $req_h = (int) round($height * $scale);
        // Máy chủ render đôi khi mở Chrome lỗi (5xx): thử lại, tối đa 3 lượt gửi.
        for ($try = 0; $try < 3; $try++) {
            $response = wp_remote_post($api['url'], [
                'timeout' => $api['timeout'],
                'headers' => ['Content-Type' => 'application/json', 'x-api-key' => $api['key']],
                'body' => wp_json_encode(['html' => $html, 'width' => $req_w, 'height' => $req_h, 'output' => 'base64']),
            ]);
            $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
            // Mã 200 mà không kèm ảnh (máy chủ chụp hỏng) cũng thử lại như lỗi 5xx.
            $has_image = $code === 200 && str_contains((string) wp_remote_retrieve_body($response), "\"base64\"");
            // 429: máy chủ đang bận (nhiều ảnh dựng cùng lúc), chờ lâu dần rồi thử lại; lỗi 4xx khác thì dừng.
            if ($has_image || ($code >= 400 && $code < 500 && $code !== 429)) {
                break;
            }
            // 504: HTML chạy quá 30 giây, gửi lại nhiều lần cũng vậy nên chỉ thử thêm một lượt.
            if ($try === 2 || ($code === 504 && $try >= 1)) {
                break;
            }
            sleep($code === 429 ? 4 * ($try + 1) : 2);
        }
        if (is_wp_error($response)) {
            return $response;
        }
        $json = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code !== 200 || empty($json['base64'])) {
            return new WP_Error('pg_tpl_api', 'API render trả về ' . $code . ': ' . mb_substr((string) ($json['error'] ?? wp_remote_retrieve_body($response)), 0, 200));
        }
        $png = (string) base64_decode(preg_replace('#^data:[^,]+,#', '', (string) $json['base64']), true);
        if (!class_exists('Imagick')) {
            return ['mimeType' => 'image/png', 'data' => base64_encode($png)];
        }
        try {
            $out = new Imagick();
            $out->readImageBlob($png);
            if ($out->getImageWidth() !== $width || $out->getImageHeight() !== $height) {
                $out->resizeImage($width, $height, Imagick::FILTER_LANCZOS, 1);
                $png = $out->getImageBlob();
            }
        } catch (Throwable $error) {
            return new WP_Error('pg_tpl_api', 'Ảnh API trả về không đọc được: ' . $error->getMessage());
        }
        // Giữ đúng định dạng ảnh gốc (jpeg/webp nhẹ hơn png nhiều).
        if ($mime !== 'image/png') {
            try {
                $out->setImageFormat($mime === 'image/webp' ? 'webp' : 'jpeg');
                $out->setImageCompressionQuality(92);
                return ['mimeType' => $mime === 'image/webp' ? 'image/webp' : 'image/jpeg', 'data' => base64_encode($out->getImageBlob())];
            } catch (Throwable) {
                // Không đổi được thì trả png.
            }
        }

        return ['mimeType' => 'image/png', 'data' => base64_encode($png)];
    }

    // ─── Dữ liệu cho mẫu ───────────────────────────────────────────────────────

    /**
     * Dòng nhỏ phía trên tiêu đề, chỉ in khi cho người xem thêm thông tin:
     * cụm chung của các ý ("Tham khảo bác sĩ"), rồi tên sản phẩm khi tiêu đề chưa nhắc tới,
     * rồi loại nội dung (So sánh, Hướng dẫn...) khi tiêu đề chưa nói rõ. Không có gì thêm thì để trống:
     * nhãn chung chung như "Điểm nổi bật" lặp trên mọi ảnh không giúp gì.
     */
    private function image_template_eyebrow_for(array $text, string $kind, int $post_id): string
    {
        $suffix = $this->image_template_shared_suffix(array_values($text['points'] ?? []))[1];
        if ($suffix !== '') {
            return $suffix;
        }
        $title = mb_strtolower((string) ($text['title'] ?? ''));
        $product = $this->image_template_product($post_id);
        if ($product !== '' && mb_strlen($product) <= 36) {
            // Tiêu đề đã có 2 chữ đầu của tên sản phẩm ("Mật ong...", "Nồi chiên...") thì coi như đã nhắc tới.
            $head = implode(' ', array_slice(preg_split('/\s+/u', mb_strtolower($product)), 0, 2));
            if (!str_contains($title, $head)) {
                return mb_strtoupper(mb_substr($product, 0, 1)) . mb_substr($product, 1);
            }
        }
        $said = [
            'steps' => '/cách|hướng dẫn|bước|quy trình/u',
            'caution' => '/lưu ý|cảnh báo|thận trọng|không nên|trước khi|an toàn/u',
            'specs' => '/thông số|cấu hình|kích thước/u',
            'compare' => '/so sánh|khác|\bvs\b|hay /u',
            'ingredients' => '/thành phần|nguyên liệu/u',
            'faq' => '/\?$/u',
        ];
        if (isset($said[$kind]) && !preg_match($said[$kind], $title)) {
            return $this->image_template_eyebrow($kind);
        }

        return '';
    }

    /** Bỏ ý chỉ nhắc lại tiêu đề (tiêu đề "Điều khiển tập trung giúp..." và ý "Điều khiển tập trung"), miễn còn từ 2 ý. */
    private function image_template_drop_title_echo(array $text): array
    {
        $title = mb_strtolower(trim((string) ($text['title'] ?? '')));
        $points = array_values($text['points'] ?? []);
        if ($title === '' || count($points) < 3) {
            return $text;
        }
        $keep = array_values(array_filter($points, static function ($point) use ($title): bool {
            $label = mb_strtolower(trim((string) ($point['label'] ?? '')));
            return $label === '' || (!str_contains($title, $label) && !str_contains($label, $title));
        }));
        if (count($keep) >= 2 && count($keep) < count($points)) {
            $text['points'] = $keep;
        }

        return $text;
    }
    private function image_template_eyebrow(string $kind): string
    {
        return [
            'steps' => 'Hướng dẫn',
            'caution' => 'Lưu ý',
            'specs' => 'Thông số',
            'compare' => 'So sánh',
            'ingredients' => 'Thành phần',
            'faq' => 'Hỏi đáp',
        ][$kind] ?? 'Điểm nổi bật';
    }

    /** @return array<int, array{label: string, detail: string, caution: bool, icon: string, value: string, name: string}> */
    /**
     * Cụm từ lặp ở cuối mọi ý (ví dụ "... hỏi bác sĩ"): bỏ khỏi từng ý cho gọn, trả cụm đó để in một lần phía trên tiêu đề.
     * Chỉ áp dụng khi có từ 3 ý, cụm dài từ 2 từ và mỗi ý vẫn còn ít nhất một từ.
     *
     * @return array{0: array, 1: string}
     */
    private function image_template_shared_suffix(array $points): array
    {
        if (count($points) < 3) {
            return [$points, ''];
        }
        $words = array_map(static fn(array $p): array => preg_split('/\s+/u', trim((string) $p['label'])), $points);
        // Cụm đuôi chung của mọi ý, hoặc thiếu ở tối đa một ý (vẫn cần ít nhất 3 ý có cụm).
        $need = max(3, count($words) - 1);
        $suffix = [];
        for ($n = 2; $n <= 4; $n++) {
            $tails = [];
            foreach ($words as $i => $w) {
                if (count($w) > $n) {
                    $tails[mb_strtolower(implode(' ', array_slice($w, -$n)))][] = $i;
                }
            }
            uasort($tails, static fn(array $a, array $b): int => count($b) <=> count($a));
            $best = reset($tails);
            if (!$best || count($best) < $need) {
                break;
            }
            $suffix = ['n' => $n, 'rows' => $best, 'words' => array_slice($words[$best[0]], -$n)];
        }
        if (!$suffix) {
            return [$points, ''];
        }
        foreach ($suffix['rows'] as $i) {
            $points[$i]['label'] = implode(' ', array_slice($words[$i], 0, -$suffix['n']));
        }
        $phrase = implode(' ', $suffix['words']);

        return [$points, mb_strtoupper(mb_substr($phrase, 0, 1)) . mb_substr($phrase, 1)];
    }

    private function image_template_points(array $text): array
    {
        [$points] = $this->image_template_shared_suffix(array_values($text['points'] ?? []));
        $all_caution = !array_filter(array_column($points, 'caution')) && $this->is_caution_title((string) ($text['title'] ?? ''));
        $icons = $this->image_point_icons($points, !empty($text['warning']) || $all_caution);
        $out = [];
        foreach ($points as $index => $point) {
            $caution = $all_caution || !empty($point['caution']);
            $spec = $this->split_image_spec($point['label']) ?: [];
            $out[] = [
                'label' => (string) $point['label'],
                'detail' => (string) ($point['detail'] ?? ''),
                'caution' => $caution,
                'icon' => $icons[$index] ?? ($caution ? "\u{e002}" : "\u{e86c}"),
                'value' => (string) ($spec['value'] ?? ''),
                'name' => (string) ($spec['name'] ?? ''),
            ];
        }

        return $out;
    }

    private function image_template_jpeg(Imagick $image, int $quality): string
    {
        $copy = clone $image;
        $copy->setImageFormat('jpeg');
        $copy->setImageCompressionQuality($quality);

        return 'data:image/jpeg;base64,' . base64_encode($copy->getImageBlob());
    }

    private function image_template_cutout(Imagick $pack): string
    {
        $copy = clone $pack;
        if ($copy->getImageHeight() > 1100) {
            $copy->resizeImage(0, 1100, Imagick::FILTER_LANCZOS, 1);
        }
        $webp = in_array('WEBP', Imagick::queryFormats('WEBP'), true);
        $copy->setImageFormat($webp ? 'webp' : 'png');
        if ($webp) {
            $copy->setImageCompressionQuality(88);
        }

        return 'data:image/' . ($webp ? 'webp' : 'png') . ';base64,' . base64_encode($copy->getImageBlob());
    }

    // ─── Màu theo ảnh ──────────────────────────────────────────────────────────

    /**
     * Màu chủ đạo của bài: tính một lần cho mỗi lượt tạo ảnh rồi dùng chung, để các ảnh trong bài đồng bộ màu.
     * Ưu tiên ảnh sản phẩm thật đã tách nền; không có thì lấy từ ảnh AI dựng xong đầu tiên.
     *
     * @return int[]
     */
    private function image_template_seed_for(int $post_id, Imagick $image, array $box, bool $cutout): array
    {
        $key = 'pg_image_seed_used';
        $saved = $post_id > 0 ? $this->image_template_used($post_id, $key) : [];
        if ($saved && preg_match('/^\d+,\d+,\d+$/', $saved[0])) {
            return array_map('intval', explode(',', $saved[0]));
        }
        if (!$cutout && $post_id > 0) {
            $ids = $this->get_product_photo_ids($post_id, $this->get_image_product($post_id));
            $file = $ids ? wp_upload_dir()['basedir'] . '/spg-cutouts/' . (int) $ids[0] . '.png' : '';
            if ($file !== '' && is_readable($file)) {
                try {
                    [$image, $box, $cutout] = [new Imagick($file), [0, 0, 1, 1], true];
                } catch (Throwable) {
                    // Ảnh tách nền hỏng: dùng ảnh AI.
                }
            }
        }
        $seed = $this->image_template_seed($image, $box, $cutout);
        if ($post_id > 0) {
            $this->image_template_remember($post_id, $key, implode(',', $seed));
            // Các ảnh dựng song song: ảnh nào ghi trước thì cả bài theo màu của ảnh đó.
            wp_cache_delete($post_id, 'post_meta');
            $first = $this->image_template_used($post_id, $key)[0] ?? '';
            $seed = preg_match('/^\d+,\d+,\d+$/', $first) ? array_map('intval', explode(',', $first)) : $seed;
        }

        return $seed;
    }

    /**
     * Màu nổi bật của sản phẩm trong khung. Bỏ qua màu da khi chỉ chiếm phần nhỏ (bàn tay cầm sản phẩm);
     * sản phẩm xám, đen, trắng thì trả về màu xám trung tính.
     *
     * @return int[]
     */
    private function image_template_seed(Imagick $image, array $box, bool $cutout): array
    {
        $neutral = [92, 97, 104];
        try {
            $w = $image->getImageWidth();
            $h = $image->getImageHeight();
            $part = clone $image;
            [$l, $t, $r, $b] = $box;
            $part->cropImage(max(1, (int) (($r - $l) * $w)), max(1, (int) (($b - $t) * $h)), (int) ($l * $w), (int) ($t * $h));
            $part->setImagePage(0, 0, 0, 0);
            $part->thumbnailImage(120, 0);
            // Đếm từng điểm ảnh rồi gom theo sắc độ: gộp màu trước thì màu da lẫn vào màu sản phẩm.
            $pixels = $part->exportImagePixels(0, 0, $part->getImageWidth(), $part->getImageHeight(), 'RGBA', Imagick::PIXEL_CHAR);
            $total = $skin = 0;
            $groups = [];
            for ($i = 0, $count = count($pixels); $i + 3 < $count; $i += 4) {
                if ($pixels[$i + 3] < 128) {
                    continue;
                }
                $total++;
                $rgb = [$pixels[$i], $pixels[$i + 1], $pixels[$i + 2]];
                [$hue, $sat, $lum] = $this->tpl_hsl($rgb);
                $chroma = (max($rgb) - min($rgb)) / 255;
                if ($lum > 0.9 || $lum < 0.14 || $chroma < 0.07) {
                    continue;
                }
                $is_skin = $hue >= 6 && $hue <= 34 && $sat >= 0.18 && $sat <= 0.72 && $lum >= 0.38;
                $skin += $is_skin ? 1 : 0;
                $group = (int) floor($hue / 20) . '|' . (int) floor($lum * 5) . '|' . (int) $is_skin;
                $groups[$group] ??= ['n' => 0, 'sum' => [0, 0, 0], 'skin' => $is_skin];
                $groups[$group]['n']++;
                foreach ($rgb as $channel => $value) {
                    $groups[$group]['sum'][$channel] += $value;
                }
            }
            $best = 0;
            $seed = $neutral;
            $colored = 0;
            $ignore_skin = $total > 0 && $skin / $total < 0.3;
            foreach ($groups as $group) {
                if ($group['skin'] && $ignore_skin) {
                    continue;
                }
                $colored += $group['n'];
                $rgb = array_map(static fn($sum): int => (int) round($sum / $group['n']), $group['sum']);
                $chroma = (max($rgb) - min($rgb)) / 255;
                $lum = (max($rgb) + min($rgb)) / 510;
                // Ưu tiên màu tươi, sáng vừa: phần tối của sản phẩm (đáy hũ mật ong) nhiều điểm ảnh nhưng cho màu xỉn.
                $score = $group['n'] * (0.15 + $chroma) ** 1.6 * (1 - abs($lum - 0.48)) ** 2;
                if ($score > $best) {
                    [$best, $seed] = [$score, $rgb];
                }
            }

            return $total > 0 && $colored / $total >= 0.15 ? $seed : $neutral;
        } catch (Throwable) {
            return $neutral;
        }
    }

    /**
     * Bảng màu cho mẫu: màu nhấn lấy từ màu nổi bật của sản phẩm, nền và chữ theo độ sáng phần ảnh đặt chữ.
     *
     * @param float[] $box  Khung sản phẩm [trái, trên, phải, dưới] theo tỷ lệ.
     * @return array<string, string> Biến CSS.
     */
    private function image_template_palette(Imagick $image, array $box, string $side, float $free, string $force, bool $cutout = false, string $catalog = '', int $post_id = 0): array
    {
        $w = $image->getImageWidth();
        $h = $image->getImageHeight();
        $seed = $this->image_template_seed_for($post_id, $image, $box, $cutout);
        // Độ sáng phần ảnh đặt chữ quyết định nền phủ sáng hay tối.
        $dark = $force === 'dark';
        if ($force === 'auto' && !$cutout) {
            try {
                $probe = clone $image;
                $x = $side === 'left' ? 0 : (int) ((1 - $free) * $w);
                $probe->cropImage(max(1, (int) ($free * $w)), (int) ($h * 0.8), $x, (int) ($h * 0.1));
                $probe->scaleImage(1, 1);
                $c = $probe->getImagePixelColor(0, 0)->getColor();
                $dark = $this->tpl_luminance([$c['r'], $c['g'], $c['b']]) < 0.32;
            } catch (Throwable) {
                $dark = false;
            }
        }
        $mix = static fn(array $a, array $b, float $t): array => array_map(static fn($x, $y): int => (int) round($x + ($y - $x) * $t), $a, $b);
        // Đổi độ sáng ngay trên sắc màu của sản phẩm (HSL) thay vì pha trắng/đen/kem, để màu không xỉn và nền không ngả kem.
        [$hue, $sat] = $this->tpl_hsl($seed);
        $tone = fn(float $s, float $l): array => $this->tpl_rgb($hue, $s, $l);
        // [độ đậm màu, độ sáng] của nền: mỗi catalog một sắc độ riêng.
        [$ground_s, $ground_l] = $dark
            ? (['luxury' => [0.42, 0.10], 'tech' => [0.30, 0.065]][$catalog] ?? [0.30, 0.10])
            : (['editorial' => [0.30, 0.95], 'organic' => [0.34, 0.885], 'playful' => [0.78, 0.83], 'minimal' => [0.38, 0.925]][$catalog] ?? [0.32, 0.93]);
        // Sản phẩm xám, đen, trắng: giữ tông trung tính, không ép màu.
        $neutral = $sat < 0.12;
        $min_s = static fn(float $floor): float => $neutral ? 0.1 : $floor;
        $ground_s = $neutral ? min($ground_s, 0.14) : $ground_s;
        $surface = $tone($ground_s, $ground_l);
        $ink = $dark ? $tone(0.15, 0.97) : $tone(0.35, 0.10);
        // Màu nhấn: tươi tối thiểu 42%, chỉnh độ sáng tới khi chữ nhỏ cũng đọc rõ trên nền (4,6:1).
        $accent_s = min(0.8, max($min_s(0.42), $sat));
        $accent_l = $dark ? ($neutral ? 0.78 : 0.6) : ($neutral ? 0.26 : 0.42);
        while ($this->tpl_contrast($tone($accent_s, $accent_l), $surface) < 4.8 && $accent_l > 0.08 && $accent_l < 0.92) {
            $accent_l += $dark ? 0.02 : -0.02;
        }
        $accent_rgb = $tone($accent_s, $accent_l);
        // Mảng màu lớn của "Chữ lớn táo bạo": vàng, cam sáng đi với chữ đen; màu khác hạ sáng tới khi chữ trắng nổi rõ.
        $block = $accent_rgb;
        if ($catalog === 'bold') {
            $block_l = $neutral ? 0.2 : ($hue >= 24 && $hue <= 50 ? 0.56 : 0.42);
            while ($block_l < 0.5 && $block_l > 0.08 && $this->tpl_contrast($tone($accent_s, $block_l), [255, 255, 255]) < 6.5) {
                $block_l -= 0.02;
            }
            $block = $tone($block_l > 0.5 ? max(0.72, $accent_s) : $accent_s, $block_l);
        }
        $warn = $dark ? [253, 164, 98] : [154, 52, 18];
        $hex = static fn(array $c): string => sprintf('#%02x%02x%02x', ...$c);
        $rgba = static fn(array $c, float $a): string => sprintf('rgba(%d,%d,%d,%s)', $c[0], $c[1], $c[2], $a);
        $on = fn(array $c): string => $this->tpl_contrast($c, [255, 255, 255]) >= $this->tpl_contrast($c, [22, 19, 15]) ? '#ffffff' : '#16130f';

        return [
            '--accent' => $hex($accent_rgb),
            '--accent-orig' => $hex($block),
            '--accent-soft' => $hex($mix($accent_rgb, $surface, 0.84)),
            '--on-accent' => $on($accent_rgb),
            '--on-accent-orig' => $on($block),
            '--seed' => $hex($seed),
            '--seed-light' => $hex($tone(min(0.75, max($min_s(0.34), $sat)), 0.78)),
            '--seed-tint' => $hex($tone(min(0.7, max($min_s(0.3), $sat)), 0.91)),
            '--seed-deep' => $hex($tone(max($min_s(0.35), $sat * 0.8), 0.17)),
            '--surface' => $hex($surface),
            '--surface-a' => $rgba($surface, 0.9),
            '--surface-0' => $rgba($surface, 0),
            '--card' => $dark ? 'rgba(255,255,255,0.08)' : 'rgba(255,255,255,0.78)',
            '--line' => $rgba($ink, $dark ? 0.2 : 0.16),
            '--ink' => $hex($ink),
            '--soft' => $rgba($ink, $dark ? 0.78 : 0.76),
            '--warn' => $hex($warn),
            '--warn-soft' => $rgba($warn, $dark ? 0.14 : 0.08),
            '--scheme' => $dark ? 'dark' : 'light',
        ];
    }

    /** Đổi HSL (hue 0-360, còn lại 0-1) sang RGB 0-255. @return int[] */
    private function tpl_rgb(float $h, float $s, float $l): array
    {
        $a = $s * min($l, 1 - $l);
        $f = static function (int $n) use ($h, $l, $a): int {
            $k = fmod($n + $h / 30, 12);

            return (int) round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return [$f(0), $f(8), $f(4)];
    }

    /** @return float[] [hue 0-360, saturation 0-1, lightness 0-1] */
    private function tpl_hsl(array $rgb): array
    {
        [$r, $g, $b] = array_map(static fn($v): float => $v / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0, 0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => fmod(($g - $b) / $d + 6, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        } * 60;

        return [$h, $s, $l];
    }

    private function tpl_luminance(array $rgb): float
    {
        [$r, $g, $b] = array_map(static function ($v): float {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private function tpl_contrast(array $a, array $b): float
    {
        [$x, $y] = [$this->tpl_luminance($a), $this->tpl_luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    // ─── HTML ──────────────────────────────────────────────────────────────────

    private function build_image_template_html(string $layout, string $catalog, array $data, array $palette, int $design_w, int $design_h): string
    {
        $info = $this->image_template_catalogs()[$catalog];
        $font = function (string $file, string $family): string {
            $path = dirname(__DIR__) . '/assets/fonts/web/' . $file . '.woff2';
            $blob = is_readable($path) ? (string) file_get_contents($path) : '';
            return "@font-face{font-family:'{$family}';src:url(data:font/woff2;base64," . base64_encode($blob) . ") format('woff2');font-weight:100 900;font-display:block}";
        };
        $fonts = $font($info['title'], 'T') . ($info['body'] !== $info['title'] ? $font($info['body'], 'B') : '') . $font('MaterialIconsRound', 'I');
        $body_family = $info['body'] !== $info['title'] ? 'B' : 'T';
        $vars = '';
        foreach ($palette as $name => $value) {
            $vars .= $name . ':' . $value . ';';
        }
        $panel = $data['panel'] ?? null;
        if ($panel) {
            $vars .= "--px:{$panel['x']}px;--pw:{$panel['w']}px;";
        }
        $scale = 1;
        $markup = $this->{'tpl_' . str_replace('-', '_', $layout)}($data);
        $classes = 'stage cat-' . $catalog . ' lay-' . $layout . ' scheme-' . $palette['--scheme'] . (isset($data['side']) ? ' side-' . $data['side'] : '') . (isset($data['frame']) ? ' frame-' . $data['frame'] : '') . (isset($data['pos']) ? ' pos-' . $data['pos'] . (in_array($data['pos'], ['top', 'bottom'], true) ? ' pos-band' : '') . (!empty($data['win']) ? ' has-win' : ' full-photo') : '');
        $css = isset(self::TPL_CARDS[$layout]) ? $this->product_card_css($layout, $data) : $this->image_template_css($catalog, $data);

        return '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>' . $fonts
            . ":root{{$vars}--f-title:'T',sans-serif;--f-body:'{$body_family}',sans-serif;--k:1}"
            . "html,body{margin:0;padding:0;background:transparent}body{width:100vw;height:100vh;overflow:hidden}"
            . ".frame{width:{$design_w}px;height:{$design_h}px;transform-origin:0 0}"
            . $css . '</style></head><body><div class="frame" id="frame"><div class="' . esc_attr($classes) . '">' . $markup . '</div></div>'
            . '<script>' . $this->image_template_script($design_w) . '</script></body></html>';
    }

    /** Phóng khung thiết kế theo cỡ ảnh, chờ font rồi co chữ cho vừa chỗ. */
    private function image_template_script(int $design_w): string
    {
        return <<<JS
(function(){
var f=document.getElementById('frame'),sc=Math.min(window.innerWidth/{$design_w},window.innerHeight/f.offsetHeight);f.style.transform='scale('+sc+')';
function fit(){
  document.querySelectorAll('[data-fit]').forEach(function(box){
    var root=box.querySelector('.fit')||box,k=1;
    function over(){
      if(root.scrollHeight>box.clientHeight+2)return true;
      var bad=false;root.querySelectorAll('.label,.title,.detail,.num,.word,.srow,.tag').forEach(function(e){if(e.scrollWidth>e.clientWidth+2)bad=true;});
      return bad;
    }
    function set(v){k=v;root.style.setProperty('--k',k.toFixed(2));}
    var t=root.querySelector('.title');
    function lines(){return t?Math.round(t.getBoundingClientRect().height/sc/parseFloat(getComputedStyle(t).lineHeight)):0;}
    // Tiêu đề không quá 3 dòng: thu riêng tiêu đề trước khi co cả khối.
    if(t){var ts=parseFloat(getComputedStyle(t).fontSize)/parseFloat(getComputedStyle(root).fontSize),t0=ts;while(lines()>3&&ts>t0*0.62){ts-=0.2;t.style.fontSize=ts.toFixed(2)+'em';}}
    while(over()&&k>0.5)set(k-0.03);
    // Còn trống thì phóng chữ lên, dừng khi chạm mép hoặc tiêu đề phải thêm dòng.
    var n0=lines(),max=parseFloat(box.getAttribute('data-fit'))||1.3;
    if(k===1){while(k<max){set(k+0.03);if(over()||root.scrollHeight>box.clientHeight*0.97||lines()>n0){set(k-0.03);break;}}}
  });
  document.querySelectorAll('[data-fit-word]').forEach(function(w){
    var max=parseFloat(w.getAttribute('data-fit-word')),s=parseFloat(getComputedStyle(w).fontSize);
    w.style.display='inline-block';w.style.whiteSpace='nowrap';
    while(w.getBoundingClientRect().width/sc>max&&s>40){s-=4;w.style.fontSize=s+'px';}
  });
  // Mẫu dựng quanh sản phẩm: chữ một dòng (data-w), cả nhóm cùng cỡ (data-same), tên phụ kiện tối đa n dòng (data-lines).
  function px(e){return parseFloat(getComputedStyle(e).fontSize);}
  document.querySelectorAll('[data-w]').forEach(function(e){var s=px(e);while(e.scrollWidth>+e.getAttribute('data-w')&&s>18)e.style.fontSize=(s-=1)+'px';});
  document.querySelectorAll('[data-same]').forEach(function(g){
    var all=[].slice.call(g.querySelectorAll(g.getAttribute('data-same')));
    function over(){return all.some(function(e){var r=document.createRange();r.selectNodeContents(e);return r.getBoundingClientRect().width/sc>e.clientWidth-(e.tagName==='B'?0:8);});}
    var s0=all.map(px),k=1;while(over()&&k>.6){k-=.03;all.forEach(function(e,i){e.style.fontSize=(s0[i]*k)+'px';});}
  });
  var names=[].slice.call(document.querySelectorAll('[data-lines]'));
  if(names.length){
    var s0=px(names[0].parentNode),s=s0;
    function size(v,wrap){s=v;names.forEach(function(e){e.style.whiteSpace=wrap;e.parentNode.style.fontSize=v+'px';});}
    function wide(){return names.some(function(e){return e.scrollWidth>e.clientWidth+1;});}
    // Thu nhẹ mà mọi tên nằm gọn một dòng thì để một dòng; không thì giữ cỡ chữ và cho xuống dòng.
    size(s0,'nowrap');while(wide()&&s>s0*.86)size(s-1,'nowrap');
    if(wide())size(s0,'normal');
    while(s>22&&names.some(function(e){return e.scrollWidth>e.clientWidth+1||e.offsetHeight>parseFloat(getComputedStyle(e).lineHeight)*(+e.getAttribute('data-lines')+.4);}))size(s-1,'normal');}
  document.body.setAttribute('data-ready','1');
}
(document.fonts&&document.fonts.ready?document.fonts.ready:Promise.resolve()).then(fit);
})();
JS;
    }

    private function tpl_e(string $text): string
    {
        // Khoảng số không bị ngắt sau dấu gạch ("3–4 người"); số đi liền đơn vị khi xuống dòng ("240 g", "15 phút").
        $text = (string) preg_replace('/(?<=\d)([–-])(?=\d)/u', "\u{2060}$1\u{2060}", esc_html($text));

        return (string) preg_replace('/(\d)\s+(?=[\p{L}°%][\p{L}\/]{0,5}(?![\p{L}]))/u', "$1\u{00A0}", $text);
    }

    /** Chữ của tiêu đề: tên riêng đi liền con số ("Surface Pro 5") để không bị tách dòng. */
    private function tpl_title(string $text): string
    {
        $text = (string) preg_replace_callback(
            '/(?<![\p{L}\d])\p{Lu}[\p{L}\d]*(?: \p{Lu}[\p{L}\d]*){0,2} \d+[\p{L}]{0,3}(?![\p{L}\d%°.,\/])/u',
            static fn(array $m): string => mb_strlen($m[0]) <= 15 ? str_replace(' ', "\u{00A0}", $m[0]) : (string) preg_replace('/ (?=\d+\p{L}*$)/u', "\u{00A0}", $m[0]),
            $text
        );

        // Một chữ cái viết hoa đứng riêng thuộc từ liền trước ("vitamin C"): không để rơi xuống đầu dòng sau.
        $text = (string) preg_replace('/(?<=\p{Ll}) (?=\p{Lu}(?:\s|$))/u', "\u{00A0}", $text);

        // Số thuộc tên riêng thì không dính với chữ đứng sau ("Surface Pro 5 | chuyển đổi").
        return (string) preg_replace('/(\x{00A0}\d+\p{L}{0,3})\x{00A0}(?=\p{L})/u', '$1 ', $this->tpl_e($text));
    }

    /** Khối tiêu đề chung: dòng nhỏ phía trên và tiêu đề. */
    private function tpl_head(array $d): string
    {
        return ($d['eyebrow'] !== '' ? '<div class="eyebrow">' . $this->tpl_e($d['eyebrow']) . '</div>' : '')
            . ($d['title'] !== '' ? '<h1 class="title">' . $this->tpl_title($d['title']) . '</h1>' : '');
    }

    /**
     * Ảnh AI vẽ đặt theo khung sườn của catalog và vị trí, các lớp trang trí và khối chữ.
     * $body là phần nội dung; tiêu đề do hàm này đặt (vị trí split để tiêu đề và nội dung ở hai bên ảnh).
     */
    private function tpl_photo(array $d, string $body, string $extra = ''): string
    {
        $frame = $d['frame'] ?? 'block';
        $win = $d['win'] ?? null;
        $px = static fn(array $r): string => sprintf('left:%dpx;top:%dpx;width:%dpx;height:%dpx', $r['x'], $r['y'], $r['w'], $r['h']);
        $html = '';
        if ($win) {
            if ($frame === 'float') {
                $html .= '<div class="blurbg" style="background-image:url(' . $d['bg'] . ')"></div><div class="blurveil"></div>';
            }
            $html .= '<div class="deco" style="' . $px($win) . '"></div>';
            $html .= '<div class="win" style="' . $px($win) . ';background-image:url(' . $d['bg'] . ');background-size:' . $win['bw'] . 'px ' . $win['bh'] . 'px;background-position:' . $win['bx'] . 'px ' . $win['by'] . 'px"></div>';
            if ($frame === 'hud') {
                $html .= '<div class="reticle" style="' . $px($win) . '"><i></i><i></i><i></i><i></i></div>';
            }
            if ($frame === 'inset' && in_array($d['pos'], ['left', 'right'], true)) {
                $line_x = $d['pos'] === 'left' ? $win['x'] - 42 : $win['x'] + $win['w'] + 42;
                $html .= '<div class="rule" style="left:' . $line_x . 'px"></div>';
            }
        } else {
            $reach = round($d['panel']['reach'] * 100, 2);
            if ($d['side'] === 'right') {
                $reach = round((self::TPL_WIDTH - $d['panel']['x'] + ($d['panel']['cut'] ?? 0)) / self::TPL_WIDTH * 100, 2);
            }
            [$l, , $r] = $d['box'];
            $html .= '<div class="bgimg" style="background-image:url(' . $d['bg'] . ')"></div>';
            if ($frame === 'hud') {
                [$l, $t, $r, $b] = $d['box'];
                $html .= '<div class="scrim" style="--reach:' . $reach . '%"></div>'
                    . sprintf('<div class="reticle" style="left:%.2f%%;top:%.2f%%;width:%.2f%%;height:%.2f%%"><i></i><i></i><i></i><i></i></div>', $l * 100, $t * 100, ($r - $l) * 100, ($b - $t) * 100)
                    . '<div class="hudline" style="left:' . ($d['side'] === 'left' ? $d['panel']['x'] - 34 : $d['panel']['x'] + $d['panel']['w'] + 32) . 'px"></div>';
            } elseif ($frame === 'float') {
                $html .= '<div class="scrim" style="--reach:' . $reach . '%"></div>';
            } else {
                $html .= '<div class="slab" style="--reach:' . $reach . '%;--free:' . round(max($l, 1 - $r) * 100 - 1, 2) . '%"></div>';
            }
        }
        if ($frame === 'sticker') {
            // Xoá chấm bi phía sau chữ để chữ nhỏ không bị chấm xuyên qua.
            foreach (array_filter([$d['panel'], $d['panel2'] ?? null]) as $p) {
                $html = '<div class="nodots" style="' . $px($p) . '"></div>' . $html;
            }
        }
        $cls = static fn(array $p): string => ($win ? ' boxed' : '') . ($p['w'] < 580 ? ' narrow' : '');
        $head = $this->tpl_head($d);
        if (!empty($d['panel2'])) {
            return $html . '<div class="panel head-only' . $cls($d['panel']) . '" style="' . $px($d['panel']) . '" data-fit><div class="fit">' . $head . '</div></div>'
                . '<div class="panel ' . $extra . $cls($d['panel2']) . '" style="' . $px($d['panel2']) . '" data-fit><div class="fit"><div class="body">' . $body . '</div></div></div>';
        }

        return $html . '<div class="panel ' . $extra . $cls($d['panel']) . '" style="' . $px($d['panel']) . '" data-fit><div class="fit">' . $head . '<div class="body">' . $body . '</div></div></div>';
    }

    private function tpl_icon(string $glyph): string
    {
        return '<i class="ico">' . $glyph . '</i>';
    }

    private function tpl_point_text(array $p): string
    {
        return '<div class="txt"><b class="label">' . $this->tpl_e($p['label']) . '</b>'
            . ($p['detail'] !== '' ? '<span class="detail">' . $this->tpl_e($p['detail']) . '</span>' : '') . '</div>';
    }

    // ─── Khung bố cục ──────────────────────────────────────────────────────────

    private function tpl_cover_behind(array $d): string
    {
        $list = '';
        foreach ($d['chips'] as $chip) {
            $list .= '<li>' . $this->tpl_e($chip) . '</li>';
        }

        return '<div class="cover-bg"></div>'
            . '<div class="word"><span data-fit-word="1440">' . $this->tpl_e($d['word']) . '</span></div>'
            . '<img class="pack" src="' . $d['cutout'] . '">'
            . ($d['tagline'] !== '' ? '<div class="cv-tag">' . $this->tpl_e($d['tagline']) . '</div>' : '')
            . ($list !== '' ? '<ul class="cv-list">' . $list . '</ul>' : '');
    }

    private function tpl_cover_split(array $d): string
    {
        $list = '';
        foreach ($d['chips'] as $chip) {
            $list .= '<li>' . $this->tpl_icon("\u{e86c}") . '<span>' . $this->tpl_e($chip) . '</span></li>';
        }

        return '<div class="split-l"><div class="inner" data-fit><div class="fit">'
            . ($d['tagline'] !== '' ? '<div class="eyebrow">' . $this->tpl_e($d['tagline']) . '</div>' : '')
            . '<h1 class="title big">' . $this->tpl_title($d['word']) . '</h1>'
            . ($list !== '' ? '<ul class="ticks">' . $list . '</ul>' : '')
            . '</div></div></div><div class="split-r"><div class="disc"></div><img class="pack" src="' . $d['cutout'] . '"></div>';
    }

    private function tpl_benefits_checklist(array $d): string
    {
        $items = '';
        foreach ($d['points'] as $p) {
            $items .= '<li>' . $this->tpl_icon($p['icon']) . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<ul class="checks">' . $items . '</ul>');
    }

    private function tpl_benefits_bento(array $d): string
    {
        $cells = '';
        foreach ($d['points'] as $i => $p) {
            $wide = $i === 0 || (count($d['points']) % 2 === 0 && $i === count($d['points']) - 1 && count($d['points']) > 3);
            $cells .= '<div class="card' . ($i === 0 ? ' hero' : '') . ($wide ? ' wide' : '') . '">' . $this->tpl_icon($p['icon']) . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="bento">' . $cells . '</div>');
    }

    private function tpl_benefits_iconcards(array $d): string
    {
        $cells = '';
        foreach ($d['points'] as $p) {
            $cells .= '<div class="card">' . '<span class="ico-wrap">' . $this->tpl_icon($p['icon']) . '</span>' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="grid2">' . $cells . '</div>');
    }

    private function tpl_steps_numbers(array $d): string
    {
        $cells = '';
        foreach ($d['points'] as $i => $p) {
            $cells .= '<div class="step"><span class="num">' . ($i + 1) . '</span>' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="steps' . (count($d['points']) % 2 === 0 || count($d['points']) > 4 ? ' two' : '') . '">' . $cells . '</div>');
    }

    private function tpl_steps_timeline(array $d): string
    {
        $items = '';
        foreach ($d['points'] as $i => $p) {
            $items .= '<li><span class="dot">' . ($i + 1) . '</span>' . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<ol class="timeline">' . $items . '</ol>');
    }

    private function tpl_caution_groups(array $d): string
    {
        $groups = ['ok' => [], 'warn' => []];
        foreach ($d['points'] as $p) {
            $groups[$p['caution'] ? 'warn' : 'ok'][] = '<li>' . $this->tpl_icon($p['icon']) . $this->tpl_point_text($p) . '</li>';
        }
        $html = '';
        foreach (array_filter($groups) as $key => $items) {
            $html .= '<div class="card group ' . $key . '"><div class="ghead"><span class="gdot"></span>' . ($key === 'ok' ? 'Phù hợp' : 'Cần lưu ý') . '</div><ul>' . implode('', $items) . '</ul></div>';
        }

        return $this->tpl_photo($d, '<div class="groups n' . count(array_filter($groups)) . '">' . $html . '</div>');
    }

    private function tpl_caution_dosdonts(array $d): string
    {
        $cols = ['ok' => '', 'warn' => ''];
        foreach ($d['points'] as $p) {
            $cols[$p['caution'] ? 'warn' : 'ok'] .= '<li>' . $this->tpl_icon($p['caution'] ? "\u{e5c9}" : "\u{e86c}") . $this->tpl_point_text($p) . '</li>';
        }

        // Ý nói về người dùng ("Người ho, đau họng") thì "Nên dùng"; ý là việc làm ("Lau bằng khăn ẩm") thì "Nên làm".
        $ok = array_filter($d['points'], static fn(array $p): bool => !$p['caution']);
        $people = array_filter($ok, static fn(array $p): bool => (bool) preg_match('/^(người|trẻ|bé|phụ nữ|mẹ|bà bầu|da|tóc|ai|gia đình)(?!\p{L})/ui', $p['label']));
        $head = $ok && count($people) * 2 > count($ok) ? 'Nên dùng' : 'Nên làm';

        return $this->tpl_photo($d, '<div class="dd"><div class="col ok"><div class="dhead">' . $head . '</div><ul>' . $cols['ok'] . '</ul></div>'
            . '<div class="col warn"><div class="dhead">Cần tránh</div><ul>' . $cols['warn'] . '</ul></div></div>');
    }

    private function tpl_specs_stats(array $d): string
    {
        $cells = '';
        foreach ($d['points'] as $p) {
            if ($p['value'] === '') {
                $cells .= '<div class="stat plain">' . $this->tpl_point_text($p) . '</div>';
                continue;
            }
            $value = $p['value'];
            $cells .= '<div class="stat"><span class="num">' . $this->tpl_e($value) . '</span><span class="label">' . $this->tpl_e($p['name'] !== '' ? $p['name'] : $p['detail']) . '</span></div>';
        }

        return $this->tpl_photo($d, '<div class="stats">' . $cells . '</div>');
    }

    // ─── Khung bố cục bổ sung ──────────────────────────────────────────────────

    private function tpl_cover_podium(array $d): string
    {
        $list = '';
        foreach ($d['chips'] as $chip) {
            $list .= '<li>' . $this->tpl_icon("\u{e86c}") . '<span>' . $this->tpl_e($chip) . '</span></li>';
        }

        return '<div class="pod-bg"></div><div class="pod-text" data-fit><div class="fit">'
            . ($d['tagline'] !== '' ? '<div class="eyebrow">' . $this->tpl_e($d['tagline']) . '</div>' : '')
            . '<h1 class="title big">' . $this->tpl_title($d['word']) . '</h1>' . ($list !== '' ? '<ul class="ticks">' . $list . '</ul>' : '')
            . '</div></div><div class="pod-stage"><div class="pod-disc"></div><img class="pack" src="' . $d['cutout'] . '"></div>';
    }

    private function tpl_benefits_hero(array $d): string
    {
        $points = $d['points'];
        $first = array_shift($points);
        $minor = '';
        foreach ($points as $p) {
            $minor .= '<li>' . $this->tpl_icon($p['icon']) . '<b class="label">' . $this->tpl_e($p['label']) . '</b></li>';
        }

        return $this->tpl_photo($d, '<div class="hero1">' . ($first['icon'] !== "\u{e86c}" ? $this->tpl_icon($first['icon']) : '') . $this->tpl_point_text($first) . '</div>'
            . ($minor !== '' ? '<ul class="minor">' . $minor . '</ul>' : ''));
    }

    private function tpl_benefits_tags(array $d): string
    {
        $tags = '';
        foreach ($d['points'] as $p) {
            $tags .= '<span class="tag">' . $this->tpl_icon($p['icon']) . $this->tpl_e($p['label']) . '</span>';
        }

        return $this->tpl_photo($d, '<div class="tags">' . $tags . '</div>');
    }

    private function tpl_benefits_rows(array $d): string
    {
        $rows = '';
        foreach ($d['points'] as $p) {
            $rows .= '<div class="row"><span class="tile">' . $this->tpl_icon($p['icon']) . '</span>' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="rows">' . $rows . '</div>');
    }

    private function tpl_steps_cards(array $d): string
    {
        $cards = '';
        foreach ($d['points'] as $i => $p) {
            $cards .= '<div class="card scard"><span class="badge">' . ($i + 1) . '</span>' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="scards">' . $cards . '</div>');
    }

    private function tpl_steps_path(array $d): string
    {
        $items = '';
        foreach ($d['points'] as $i => $p) {
            $items .= '<li style="--i:' . $i . '"><span class="pnum">' . ($i + 1) . '</span>' . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<ol class="path">' . $items . '</ol>');
    }

    private function tpl_caution_alert(array $d): string
    {
        $points = $d['points'];
        // Ý cần lưu ý nhất lên khung cảnh báo: ý cảnh báo đầu tiên, không có thì ý đầu.
        $key = array_key_first(array_filter($points, static fn(array $p): bool => $p['caution'])) ?? 0;
        $first = $points[$key];
        unset($points[$key]);
        $rest = '';
        foreach ($points as $p) {
            $rest .= '<li class="' . ($p['caution'] ? 'warn' : 'ok') . '">' . $this->tpl_icon($p['caution'] ? "\u{e5c9}" : "\u{e86c}") . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<div class="alert">' . $this->tpl_icon("\u{e002}") . $this->tpl_point_text($first) . '</div>'
            . ($rest !== '' ? '<ul class="alist">' . $rest . '</ul>' : ''));
    }

    private function tpl_caution_xlist(array $d): string
    {
        $items = '';
        foreach ($d['points'] as $p) {
            $items .= '<li class="' . ($p['caution'] ? 'warn' : 'ok') . '"><span class="xi">' . $this->tpl_icon($p['caution'] ? "\u{e5c9}" : "\u{e86c}") . '</span>' . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<ul class="xlist">' . $items . '</ul>');
    }

    /** Một dòng bảng thông số: tên, đường chấm, giá trị. */
    private function tpl_spec_row(array $p): string
    {
        if ($p['value'] === '') {
            return '<div class="srow"><b class="sname">' . $this->tpl_e($p['label'] . ($p['detail'] !== '' ? ': ' . $p['detail'] : '')) . '</b></div>';
        }
        $value = $p['value'];
        $name = $p['name'] !== '' ? $p['name'] : $p['detail'];

        return '<div class="srow"><span class="sname">' . $this->tpl_e($name) . '</span><span class="sdots"></span><b class="sval">' . $this->tpl_e($value) . '</b></div>';
    }

    private function tpl_specs_table(array $d): string
    {
        return $this->tpl_photo($d, '<div class="stable">' . implode('', array_map([$this, 'tpl_spec_row'], $d['points'])) . '</div>');
    }

    private function tpl_specs_hero(array $d): string
    {
        $points = $d['points'];
        $first = array_shift($points);

        return $this->tpl_photo($d, '<div class="shero"><span class="num">' . $this->tpl_e($first['value'] !== '' ? $first['value'] : $first['label']) . '</span>'
            . '<span class="label">' . $this->tpl_e($first['name'] !== '' ? $first['name'] : $first['detail']) . '</span></div>'
            . '<div class="stable">' . implode('', array_map([$this, 'tpl_spec_row'], $points)) . '</div>');
    }

    private function tpl_ingredients_grid(array $d): string
    {
        $cells = '';
        foreach ($d['points'] as $p) {
            $cells .= '<div class="ing"><span class="ring">' . $this->tpl_icon($p['icon']) . '</span>' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="igrid">' . $cells . '</div>');
    }

    private function tpl_ingredients_chips(array $d): string
    {
        $cells = '';
        foreach ($d['points'] as $p) {
            $cells .= '<div class="card ichip">' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="ichips">' . $cells . '</div>');
    }

    private function tpl_compare_rows(array $d): string
    {
        $rows = '';
        foreach ($d['points'] as $p) {
            $rows .= '<div class="crow">' . $this->tpl_point_text($p) . '</div>';
        }

        return $this->tpl_photo($d, '<div class="crows">' . $rows . '</div>');
    }

    private function tpl_compare_vs(array $d): string
    {
        $points = $d['points'];
        [$a, $b] = [array_shift($points), array_shift($points)];
        $rest = '';
        foreach ($points as $p) {
            $rest .= '<li>' . $this->tpl_icon("\u{e86c}") . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<div class="vsbox"><div class="card">' . $this->tpl_point_text($a) . '</div><span class="vsmark">VS</span><div class="card">' . $this->tpl_point_text($b) . '</div></div>'
            . ($rest !== '' ? '<ul class="alist">' . $rest . '</ul>' : ''));
    }

    private function tpl_compare_table(array $d): string
    {
        ['columns' => $columns, 'rows' => $rows, 'main' => $main] = $d['extra'];
        $cell = fn(string $tag, string $text, int $i): string => '<' . $tag . ($main && $i === 0 ? ' class="me"' : '') . '>' . $this->tpl_e($text) . '</' . $tag . '>';
        $head = $body = '';
        foreach ($columns as $i => $name) {
            $head .= $cell('th', $name, $i);
        }
        foreach ($rows as $row) {
            $body .= '<tr><th>' . $this->tpl_e($row['name']) . '</th>';
            foreach ($row['cells'] as $i => $text) {
                $body .= $cell('td', $text, $i);
            }
            $body .= '</tr>';
        }

        return $this->tpl_photo($d, '<table class="ctab' . (max(array_map(static fn(array $row): int => mb_strlen($row['name']), $rows)) <= 14 ? ' short' : '') . '"><thead><tr><th class="crit"></th>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>');
    }

    private function tpl_choose_list(array $d): string
    {
        $items = '';
        foreach ($d['extra'] as $row) {
            $items .= '<li>' . $this->tpl_point_text(['label' => $row['when'], 'detail' => $row['detail']]) . '<b class="ans">' . $this->tpl_e($row['value']) . '</b></li>';
        }

        return $this->tpl_photo($d, '<ul class="pick' . (max(array_map(static fn(array $row): int => mb_strlen($row['value']), $d['extra'])) > 9 ? ' long' : '') . '">' . $items . '</ul>');
    }

    private function tpl_schedule_list(array $d): string
    {
        $items = '';
        foreach ($d['extra'] as $row) {
            $items .= '<li><div class="when">' . $this->tpl_e($row['when']) . '</div>' . $this->tpl_point_text(['label' => $row['value'], 'detail' => $row['detail']]) . '</li>';
        }

        return $this->tpl_photo($d, '<ol class="sched">' . $items . '</ol>');
    }

    private function tpl_big_number(array $d): string
    {
        $n = $d['extra'];
        // Bề ngang tối đa của con số: hết khối chữ (trừ lề trong của thẻ kính), hoặc 60% khi nằm cạnh phần giải thích.
        $width = (int) (empty($d['panel2']) ? $d['panel']['w'] - (($d['frame'] ?? '') === 'float' ? 100 : 0) : $d['panel2']['w'] * 0.6);

        return $this->tpl_photo($d, '<div class="big1"><div class="bn"><span data-fit-word="' . $width . '">' . $this->tpl_e($n['number']) . '<span class="bu">' . $this->tpl_e($n['unit']) . '</span></span></div>'
            . $this->tpl_point_text(['label' => $n['name'], 'detail' => $n['detail']]) . '</div>');
    }

    private function tpl_faq_answer(array $d): string
    {
        $items = '';
        foreach ($d['points'] as $p) {
            $items .= '<li>' . $this->tpl_point_text($p) . '</li>';
        }

        return $this->tpl_photo($d, '<ul class="answer">' . $items . '</ul>');
    }

    // ─── CSS ───────────────────────────────────────────────────────────────────

    private function image_template_css(string $catalog, array $data): string
    {
        $base = <<<'CSS'
*{box-sizing:border-box}
.stage{position:relative;width:100%;height:100%;overflow:hidden;color:var(--ink);font-family:var(--f-body);background:var(--surface);font-variant-numeric:lining-nums;-webkit-font-smoothing:antialiased;text-rendering:geometricPrecision}
ul,ol{list-style:none;margin:0;padding:0}h1{margin:0;font-weight:inherit}
.ico{font-family:'I';font-style:normal;font-weight:400;line-height:1;display:inline-block;flex:none;color:var(--accent)}
.bgimg{position:absolute;inset:0;background-size:cover;background-position:center}
.scrim{position:absolute;inset:0}
.side-left .scrim{background:linear-gradient(90deg,var(--surface-a) 0%,var(--surface-a) calc(var(--reach) - 6%),var(--surface-0) calc(var(--reach) + 12%))}
.side-right .scrim{background:linear-gradient(270deg,var(--surface-a) 0%,var(--surface-a) calc(var(--reach) - 6%),var(--surface-0) calc(var(--reach) + 12%))}
.panel{position:absolute;display:flex;flex-direction:column;justify-content:center}
.fit{font-size:calc(var(--k) * 11px)}
.narrow .dd,.narrow .groups{grid-template-columns:1fr}.narrow .dd .col.warn{border-left:0;padding-left:0;border-top:.25em solid var(--line);margin-top:2.2em}.narrow .dd .col{padding-right:0}
.eyebrow{display:flex;align-items:center;gap:.8em;font-size:2.4em;font-weight:600;letter-spacing:.01em;color:var(--accent);margin-bottom:.9em}

.head-only .title{margin-bottom:0}.title{font-family:var(--f-title);font-weight:700;font-size:6.6em;line-height:1.2;letter-spacing:-.02em;margin-bottom:.55em;text-wrap:balance}
.txt{min-width:0;max-width:100%;flex:0 1 auto}.card,.ing,.stat,.step,.crow{min-width:0}.label{display:block;font-weight:700;font-size:3.2em;line-height:1.32;text-wrap:pretty}
.detail{display:block;font-weight:500;font-size:2.55em;line-height:1.42;color:var(--soft);margin-top:.25em;text-wrap:pretty}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r,2.4em);backdrop-filter:blur(18px)}
/* danh sách tích */
.checks{display:flex;flex-direction:column;gap:2.2em}.checks li{display:flex;gap:1.4em;align-items:flex-start}.checks .ico{font-size:4em;margin-top:-.04em}
/* bento */
.bento{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.6em}.bento .card{padding:2.4em 2.4em 2.6em;display:flex;flex-direction:column;gap:1.2em;justify-content:flex-end;min-height:16em}.bento .wide{grid-column:span 2;min-height:0}
.bento .hero{background:var(--accent);border-color:transparent;color:var(--on-accent)}.bento .hero .ico,.bento .hero .detail{color:var(--on-accent)}.bento .ico{font-size:4.2em}
/* thẻ icon 2x2 */
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.6em}.grid2 .card{padding:2.6em 2.4em;display:flex;flex-direction:column;gap:1.6em}
.grid2 .card:last-child:nth-child(odd){grid-column:1/-1;flex-direction:row;align-items:center}
.ico-wrap{width:7.2em;height:7.2em;border-radius:50%;background:var(--accent-soft);display:flex;align-items:center;justify-content:center}.ico-wrap .ico{font-size:4em}
.stage:not(.pos-band) .grid2{grid-template-columns:minmax(0,1fr);gap:.9em}
.stage:not(.pos-band) .grid2 .card{flex-direction:row;align-items:center;gap:1.6em;padding:1em 1.8em}.stage:not(.pos-band) .grid2 .ico-wrap{width:5.8em;height:5.8em}.stage:not(.pos-band) .grid2 .ico{font-size:3.4em}
/* số lớn */
.steps{display:flex;flex-direction:column;gap:2.6em}.steps.two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3em 3.6em}
.num{display:block;font-family:var(--f-title);font-weight:700;font-size:10em;line-height:1.1;letter-spacing:-.03em;color:var(--accent);margin-bottom:.12em}
.steps:not(.two) .step{display:flex;gap:2.4em;align-items:center}.steps:not(.two) .num{font-size:8em;margin:0;min-width:1.3em}
/* timeline */
.timeline{position:relative;display:flex;flex-direction:column;gap:2.8em;padding-left:.2em}
.timeline:before{content:'';position:absolute;left:3em;top:3em;bottom:3em;width:.3em;background:var(--accent-soft)}
.timeline li{position:relative;display:flex;gap:2.4em;align-items:center}
.dot{position:relative;flex:none;width:6.2em;height:6.2em;border-radius:50%;background:var(--accent);color:var(--on-accent);display:flex;align-items:center;justify-content:center;font-family:var(--f-title);font-weight:700;font-size:1em}
.dot{font-size:2.8em;width:2.2em;height:2.2em}
/* nhóm phù hợp / lưu ý */
.groups{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(30em,100%),1fr));gap:1.8em}
.group{padding:2.6em}.ghead{display:flex;align-items:center;gap:.6em;font-family:var(--f-title);font-weight:700;font-size:3em;margin-bottom:.8em}
.gdot{width:.45em;height:.45em;border-radius:50%;background:currentColor}
.group.ok .ghead{color:var(--accent)}.group.warn .ghead{color:var(--warn)}.group.warn{background:var(--warn-soft)}.group.warn .ico{color:var(--warn)}
.group ul{display:flex;flex-direction:column;gap:1.6em}.group li{display:flex;gap:1.2em;align-items:flex-start}.group .ico{font-size:3.6em}.group .label{font-size:2.9em;font-weight:600}
/* nên / tránh */
.dd{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0;border-top:.25em solid var(--line)}
.dd .col{padding:2.4em 2.4em 0 0}.dd .col.warn{padding-left:2.4em;border-left:.25em solid var(--line)}
.dhead{font-family:var(--f-title);font-weight:700;font-size:3.2em;margin-bottom:.9em}.dd .ok .dhead,.dd .ok .ico{color:var(--accent)}.dd .warn .dhead,.dd .warn .ico{color:var(--warn)}
.dd ul{display:flex;flex-direction:column;gap:1.8em}.dd li{display:flex;gap:1.1em;align-items:flex-start}.dd .ico{font-size:3.8em}.dd .label{font-size:2.9em;font-weight:600}
/* số liệu */
.stat.plain .label{color:var(--ink);font-size:3.2em;font-weight:700}.stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3.4em 3em}.stat{border-top:.3em solid var(--accent);padding-top:1.6em}
.stat .num{color:var(--ink);font-size:8.4em;margin-bottom:.15em;white-space:nowrap}.num{white-space:nowrap}.stat .label{font-weight:600;font-size:2.6em;color:var(--soft)}
/* khung sườn */
.panel{z-index:3}.win,.deco{position:absolute;z-index:1}.win{background-repeat:no-repeat;z-index:2}
.slab{position:absolute;top:0;bottom:0;background:var(--surface);z-index:1}
.side-left .slab{left:0;width:min(calc(var(--reach) + 3%),var(--free))}.side-right .slab{right:0;width:min(calc(var(--reach) + 3%),var(--free))}
.frame-diagonal .slab{background:var(--accent-orig)}.side-left.frame-diagonal .slab{width:min(calc(var(--reach) + 5%),var(--free));clip-path:polygon(0 0,100% 0,calc(100% - 140px) 100%,0 100%)}
.side-right.frame-diagonal .slab{width:min(calc(var(--reach) + 5%),var(--free));clip-path:polygon(140px 0,100% 0,100% 100%,0 100%)}
.frame-diagonal .panel{--ink:var(--on-accent-orig);--accent:var(--on-accent-orig);--on-accent:var(--accent-orig);--soft:color-mix(in srgb,var(--ink) 90%,transparent);--card:color-mix(in srgb,var(--ink) 12%,transparent);--line:color-mix(in srgb,var(--ink) 30%,transparent);--accent-soft:color-mix(in srgb,var(--ink) 20%,transparent);--warn:var(--ink);--warn-soft:rgba(0,0,0,.14);color:var(--ink)}
.frame-diagonal .panel .card{background:var(--card)}.frame-diagonal .panel .bento .hero{background:var(--accent);color:var(--on-accent)}.frame-diagonal .panel .bento .hero .ico,.frame-diagonal .panel .bento .hero .detail{color:var(--on-accent)}
/* mảng màu đậm: phần cảnh báo đặt trên thẻ trắng, chữ và dấu đỏ, tách hẳn khỏi phần nên làm */
.frame-diagonal .panel :is(.group.warn,.dd .col.warn,.alert){--ink:#1d1611;--soft:rgba(29,22,17,.8);--warn:#b3261e;background:#fff;color:var(--ink)}
.frame-diagonal .dd{border:0;gap:1.8em}.frame-diagonal .dd .col,.frame-diagonal .dd .col.warn{padding:2.2em 2.4em;margin:0;border:0;border-radius:var(--r)}.frame-diagonal .dd .col.ok{background:var(--card)}
.frame-diagonal .xlist .warn .xi{background:#fff}.frame-diagonal .xlist .warn .ico{color:#b3261e}.frame-diagonal .alist .warn .ico{color:#b3261e;background:#fff;border-radius:50%}
/* khối chữ hẹp cạnh ảnh: nên / tránh xếp dọc để chữ không gãy vụn */
:is(.frame-float,.frame-block):not(.pos-band) .dd,.frame-float:not(.pos-band) .groups{grid-template-columns:minmax(0,1fr)}:is(.frame-float,.frame-block):not(.pos-band) .dd .col{padding-right:0}:is(.frame-float,.frame-block):not(.pos-band) .dd .col.warn{border-left:0;padding-left:0;border-top:.25em solid var(--line);margin-top:2.2em}.frame-float:not(.pos-band) .group{padding:2em 2.4em}
.frame-float .scrim{opacity:.3}.frame-float .fit{padding:4.6em 4.4em;border-radius:5em;background:color-mix(in srgb,var(--surface) 66%,transparent);backdrop-filter:blur(30px) saturate(1.4);border:1px solid rgba(255,255,255,.42);box-shadow:0 3em 8em rgba(0,0,0,.2)}
.frame-hud .bgimg{filter:saturate(.85) brightness(.78)}.reticle{position:absolute;z-index:2}
.reticle i{position:absolute;width:48px;height:48px;border:0 solid var(--accent)}.reticle i:nth-child(1){left:-16px;top:-16px;border-width:3px 0 0 3px}.reticle i:nth-child(2){right:-16px;top:-16px;border-width:3px 3px 0 0}
.reticle i:nth-child(3){left:-16px;bottom:-16px;border-width:0 0 3px 3px}.reticle i:nth-child(4){right:-16px;bottom:-16px;border-width:0 3px 3px 0}
.reticle span{position:absolute;left:14px;top:12px;font:600 17px/1 var(--f-title);letter-spacing:.22em;color:var(--accent);background:rgba(0,0,0,.45);padding:6px 10px;border-radius:4px}
.hudline{position:absolute;top:70px;bottom:70px;width:2px;background:linear-gradient(var(--accent),transparent);z-index:3}
.frame-inset .rule{position:absolute;top:76px;bottom:76px;width:1px;background:var(--ink);opacity:.35}.folio{position:absolute;bottom:26px;left:var(--px);font:italic 600 22px/1 var(--f-title);letter-spacing:.1em;color:var(--soft)}
.frame-arch .win,.frame-arch .deco{border-radius:9999px 9999px 40px 40px}.frame-arch .deco{background:var(--seed-light);transform:translate(-26px,0)}
.side-right.frame-arch .deco{transform:translate(26px,0)}.frame-arch.pos-split .deco{transform:scale(1.07)}
.frame-sticker{background:var(--seed-tint) radial-gradient(color-mix(in srgb,var(--seed-deep) 22%,transparent) 2.5px,transparent 3px) 0 0/30px 30px}
.frame-sticker .win{border:7px solid #1b1712;border-radius:44px;box-shadow:16px 16px 0 #1b1712;transform:rotate(2deg)}.frame-sticker .deco{background:var(--accent-orig);border-radius:44px;transform:rotate(-5deg) translate(-20px,14px)}
.side-right.frame-sticker .win{transform:rotate(-2deg)}.side-right.frame-sticker .deco{transform:rotate(5deg) translate(20px,14px)}
.frame-gallery{background:var(--surface) radial-gradient(90% 120% at 70% 50%,color-mix(in srgb,var(--seed) 16%,var(--surface)) 0%,var(--surface) 70%)}.side-right.frame-gallery{background:var(--surface) radial-gradient(90% 120% at 30% 50%,color-mix(in srgb,var(--seed) 16%,var(--surface)) 0%,var(--surface) 70%)}
.frame-gallery .win{outline:1px solid color-mix(in srgb,var(--accent) 70%,transparent);outline-offset:20px;box-shadow:0 2.4em 5em rgba(0,0,0,.45)}
/* bố cục bổ sung */
.pod-bg{position:absolute;inset:0;background:linear-gradient(180deg,var(--seed-tint) 82%,var(--seed-light) 82%)}
.scheme-dark .pod-bg{background:linear-gradient(180deg,var(--surface) 82%,color-mix(in srgb,var(--seed) 24%,var(--surface)) 82%)}
.pod-text{position:absolute;left:84px;top:70px;bottom:190px;width:44%;display:flex;flex-direction:column;justify-content:center;z-index:2}
.pod-stage{position:absolute;right:5%;bottom:9%;width:44%;height:84%}
.pod-disc{position:absolute;left:50%;border-radius:50%;transform:translateX(-50%)}
.pod-disc{bottom:0;width:460px;height:110px;background:var(--accent-orig);box-shadow:inset 0 -18px 0 rgba(0,0,0,.18)}
.pod-stage .pack{position:absolute;left:50%;bottom:52px;height:84%;transform:translateX(-50%);filter:drop-shadow(0 24px 30px rgba(30,20,10,.3))}
.hero1 .ico{font-size:7em;margin-bottom:.25em}.hero1 .label{font-family:var(--f-title);font-size:5.6em;line-height:1.2}.hero1 .detail{font-size:2.7em}
.minor{display:flex;flex-wrap:wrap;gap:1.4em 3.4em;border-top:.18em solid var(--line);padding-top:2.4em;margin-top:2.8em}.minor li{display:flex;gap:.7em;align-items:center}.minor .ico{font-size:3.4em}.minor .label{font-size:2.8em;font-weight:600}
.tags{display:flex;flex-wrap:wrap;gap:1.4em}.tag{display:inline-flex;align-items:center;gap:.6em;padding:.85em 1.5em .85em 1.1em;border-radius:9em;background:var(--card);border:1px solid var(--line);font-weight:700;font-size:3em;line-height:1.3;max-width:100%}
.tag .ico{font-size:1.25em}.tag:first-child{background:var(--accent);border-color:transparent;color:var(--on-accent)}.tag:first-child .ico{color:var(--on-accent)}
.cat-editorial .tag,.cat-luxury .tag{border-radius:0}.cat-playful .tag{border:.12em solid #1b1712;box-shadow:.18em .18em 0 #1b1712;background:#fff;color:#1b1712}.cat-playful .tag:first-child{background:var(--accent);color:var(--on-accent)}
.rows .row{display:flex;gap:2em;align-items:center;padding:1.9em 0;border-bottom:1px solid var(--line)}.rows .row:first-child{border-top:1px solid var(--line)}
.tile{width:6.6em;height:6.6em;border-radius:1.4em;background:var(--accent);display:flex;align-items:center;justify-content:center;flex:none}.tile .ico{color:var(--on-accent);font-size:3.6em}
.cat-editorial .tile,.cat-luxury .tile{border-radius:0}.cat-organic .tile,.cat-playful .tile{border-radius:50%}
.scards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.6em}.scard{padding:2.4em 2.4em 2.6em}
.badge{display:inline-flex;width:1.9em;height:1.9em;border-radius:50%;background:var(--accent);color:var(--on-accent);align-items:center;justify-content:center;font-family:var(--f-title);font-weight:700;font-size:2.8em;margin-bottom:.7em}
.path{display:flex;flex-direction:column;gap:2.4em}.path li{display:flex;gap:2em;align-items:center}.path li{padding-left:calc(var(--i)*4.4em)}.narrow .path li{padding-left:0}
.pnum{flex:none;min-width:.75em;color:var(--accent);font-family:var(--f-title);font-weight:700;font-size:7em;line-height:1.1}
.alert{display:flex;gap:1.6em;align-items:flex-start;padding:2.6em 2.8em;border-radius:var(--r,2em);background:var(--warn-soft)}.alert .ico{color:var(--warn);font-size:5.4em}.alert .label{font-size:3.7em}
.alist{margin-top:2.6em;display:flex;flex-direction:column;gap:1.6em}.alist li{display:flex;gap:1em;align-items:flex-start}.alist .ico{font-size:3.4em}.alist .warn .ico{color:var(--warn)}.alist .label{font-size:2.9em;font-weight:600}
.xlist{display:flex;flex-direction:column;gap:1.7em}.xlist li{display:flex;gap:1.6em;align-items:center;padding-bottom:1.7em;border-bottom:1px dashed var(--line)}.xlist li:last-child{border-bottom:0;padding-bottom:0}
.xi{width:5.8em;height:5.8em;border-radius:50%;background:var(--warn-soft);display:flex;align-items:center;justify-content:center;flex:none}.xi .ico{color:var(--warn);font-size:3.5em}.xlist .ok .xi{background:var(--accent-soft)}.xlist .ok .xi .ico{color:var(--accent)}
.srow{display:flex;align-items:baseline;gap:.8em;padding:.7em 0;font-size:3.2em}.sname:only-child{white-space:normal;color:var(--ink);font-weight:600}.sname{color:var(--soft);font-weight:500;white-space:nowrap}.sdots{flex:1;min-width:1em;border-bottom:.09em dotted var(--soft);opacity:.6}
.sval{font-family:var(--f-title);font-weight:700;white-space:nowrap;font-size:1.15em}
.shero{margin-bottom:2.4em}.shero .num{font-size:15em;color:var(--accent);margin-bottom:.06em}.shero .label{font-size:3em;color:var(--soft);font-weight:600}
.igrid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:2.6em 2em;text-align:center}.narrow .igrid,.igrid:has(.ing:nth-child(4):last-child){grid-template-columns:repeat(2,minmax(0,1fr))}
.ing{display:flex;flex-direction:column;align-items:center;gap:1.2em}.ring{width:8em;height:8em;border-radius:50%;border:.22em solid var(--accent);background:var(--accent-soft);display:flex;align-items:center;justify-content:center}.ring .ico{font-size:4.2em}
.ing .label{font-size:2.9em}.ing .detail{font-size:2.5em;margin-top:.1em}
.ichips{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.6em}.ichip{padding:2em 2.2em}.ichip .label{font-size:2.9em}.narrow .ichips:not(:has(.ichip:nth-child(5))){grid-template-columns:minmax(0,1fr);gap:1.2em}.narrow .ichips:not(:has(.ichip:nth-child(5))) .ichip{padding:1.5em 2.2em}
.crows{display:flex;flex-direction:column;gap:1.8em}.crow{padding-top:1.6em;border-top:.25em solid var(--line)}.crow .label{font-size:3.4em}
.vsbox{position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.6em;align-items:stretch}.vsbox .card{padding:2.4em 1.8em}
.vsmark{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);z-index:1;width:2.2em;height:2.2em;border-radius:50%;background:var(--accent);color:var(--on-accent);display:flex;align-items:center;justify-content:center;font-family:var(--f-title);font-weight:800;font-size:2.8em}
.vsbox .card:last-child{padding-left:3.2em}.narrow .vsbox{grid-template-columns:1fr;grid-auto-rows:1fr}.narrow .vsbox .card:last-child{padding-left:1.8em}
.fit{position:relative}.qmark{position:absolute;right:-.05em;top:-.2em;font-family:var(--f-title);font-weight:800;font-size:24em;line-height:1;color:var(--accent);opacity:.16;pointer-events:none}
.answer{display:flex;flex-direction:column;gap:2.2em}.answer .label{font-size:3.2em;font-weight:600}.answer li:first-child .label{font-family:var(--f-title);font-size:4.4em;line-height:1.24;color:var(--accent)}
.pos-band .rows,.pos-band .xlist,.pos-band .path,.pos-band .igrid,.pos-band .scards,.pos-band .ichips,.pos-band .crows{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);grid-template-columns:none;gap:3em}
.pos-band .answer{flex-direction:row;flex-wrap:wrap;gap:2em 4em}.pos-band .answer li{flex:1 1 0;min-width:0;border-top:.2em solid var(--line);padding-top:1.4em}.pos-band .answer li:first-child{flex:0 0 100%;border:0;padding:0}.pos-band .answer li:first-child .label{font-size:6em}
.pos-band .rows .row{border:0;padding:0;flex-direction:column;align-items:flex-start;gap:1em}.pos-band .path li{padding:0;flex-direction:column;align-items:flex-start;gap:1em}
.pos-band .xlist li{border:0;padding:0;flex-direction:column;align-items:flex-start;gap:1em}.pos-band .stable{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:7em}.pos-band .srow{padding:.42em 0;font-size:3.3em}
.pos-band .body>.stable:first-child:has(.srow:nth-child(odd):last-child){grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);column-gap:2.6em}
.pos-band .body>.stable:first-child:has(.srow:nth-child(odd):last-child) .srow{flex-direction:column;gap:.35em;padding:0 0 0 .7em;border-left:.09em solid var(--line);font-size:2.9em}.pos-band .body>.stable:first-child:has(.srow:nth-child(odd):last-child) .sdots{display:none}.pos-band .body>.stable:first-child:has(.srow:nth-child(odd):last-child) .sname{white-space:normal}.pos-band .body>.stable:first-child:has(.srow:nth-child(odd):last-child) .sval{font-size:1.5em}
.pos-band .body:has(.alert),.pos-band .body:has(.shero),.pos-band .body:has(.hero1){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4em;align-items:center}.pos-band .body:has(.vsbox){display:grid;grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);gap:4em;align-items:center}.pos-band .body>:only-child{grid-column:1/-1}.pos-band .alist{margin:0}.pos-band .shero{margin:0}.pos-band .shero~.stable{display:block}
.pos-band .minor{margin:0;padding:0;border:0;flex-direction:column}.pos-band .qmark{display:none}
/* bảng so sánh nhiều tiêu chí: cột .me là sản phẩm chính của bài */
.ctab{width:100%;border-collapse:separate;border-spacing:0;table-layout:fixed}.ctab th,.ctab td{text-align:left;vertical-align:middle;font-size:2.9em;line-height:1.3;padding:.72em .7em;border-bottom:1px solid var(--line);font-weight:600}.ctab .crit{width:24%}.pos-left .ctab.short,.pos-right .ctab.short{table-layout:auto}.pos-left .ctab.short .crit,.pos-right .ctab.short .crit{width:auto}.ctab.short tbody th{white-space:nowrap}
.ctab tbody th{color:var(--soft);font-weight:500;padding-left:0}.ctab thead th{font-family:var(--f-title);font-weight:700;font-size:3.2em}.ctab tbody tr:last-child>*{border-bottom:0}
.ctab .me{background:var(--accent-soft)}.ctab thead .me{background:var(--accent);color:var(--on-accent);border-radius:.35em .35em 0 0}.ctab tbody tr:last-child .me{border-radius:0 0 .35em .35em}
.cat-editorial .ctab .me,.cat-luxury .ctab .me,.cat-bold .ctab .me{border-radius:0!important}
.pos-band .ctab th,.pos-band .ctab td{padding:.4em .9em;font-size:2.8em}.pos-band .ctab thead th{font-size:3.2em}.pos-band .ctab tbody th{padding-left:0}.pos-band .ctab .crit{width:18%}.frame-float.pos-band .ctab :is(th,td){padding-top:.2em;padding-bottom:.2em;line-height:1.2}
/* chọn loại nào: nhu cầu bên trái, lựa chọn lớn bên phải */
.pick li{display:flex;align-items:center;justify-content:space-between;gap:2em;padding:1.9em 0;border-top:1px solid var(--line)}.pick li:last-child{border-bottom:1px solid var(--line)}.pick .label{font-size:3.3em}
.ans{flex:none;font-family:var(--f-title);font-weight:700;font-size:6.4em;line-height:1.2;color:var(--accent);white-space:nowrap;letter-spacing:-.02em}.pick.long .ans{font-size:4.2em;white-space:normal;max-width:52%;text-align:right}
.pos-band .pick{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:3.4em}.pos-band .pick li{flex-direction:column;align-items:flex-start;justify-content:flex-start;gap:.8em;border:0;border-top:.3em solid var(--accent);padding:1.4em 0 0}.pos-band .ans{order:-1}.pos-band .pick.long .ans{font-size:4em;max-width:none;text-align:left}
/* lịch dùng: mốc thời gian là một cột riêng */
.sched li{display:grid;grid-template-columns:auto minmax(0,1fr);column-gap:3em;align-items:center;padding:1.9em 0;border-top:1px solid var(--line)}.sched li:last-child{border-bottom:1px solid var(--line)}.sched{display:grid;grid-template-columns:auto minmax(0,1fr);column-gap:3em}.sched li{grid-column:1/-1;grid-template-columns:subgrid}
.when{font-family:var(--f-title);font-weight:700;font-size:3.2em;color:var(--accent);white-space:nowrap}.sched .label{font-size:4.2em;line-height:1.25}.sched .detail{font-size:2.7em}
.pos-band .sched{grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);column-gap:0}.pos-band .sched li{display:block;grid-column:auto;border:0;padding:0 2.6em 0 0}.pos-band .when{border-bottom:.1em solid var(--accent);padding-bottom:.35em;margin:0 -.82em .5em 0}.pos-band .sched li:last-child{padding-right:0}.pos-band .sched li:last-child .when{margin-right:0}
/* một con số lớn */
.fit:has(.big1) .title{font-size:4.2em;margin-bottom:.3em}.bn{font-family:var(--f-title);font-weight:700;color:var(--accent);line-height:1;letter-spacing:-.045em;white-space:nowrap;margin-bottom:1.6em}.bn>span{display:inline-block;font-size:36em;line-height:1.02}.bu{font-size:.3em;letter-spacing:-.01em;margin-left:.22em}
.big1 .label{font-size:4.2em;line-height:1.25}.big1 .detail{font-size:2.9em;margin-top:.4em}
.pos-band .big1{display:grid;grid-template-columns:auto minmax(0,1fr);gap:5em;align-items:center}.pos-band .bn{margin:0}.pos-band .bn>span{font-size:24em}.frame-sticker.pos-band .bn>span{font-size:19em}.pos-band .big1 .label{font-size:4.8em}.pos-band .big1 .detail{font-size:3.1em}.frame-float.pos-band .bn>span{font-size:19em}
.cat-luxury :is(.ans,.bn,.when,.ctab td){font-weight:500}.cat-luxury .ctab thead th{font-weight:600}.cat-editorial :is(.ans,.bn),.cat-organic :is(.ans,.bn){font-style:italic;font-weight:600}
/* vị trí chữ và ảnh */
.blurbg{position:absolute;inset:-160px;background-size:cover;background-position:center;filter:blur(110px)}
.blurveil{position:absolute;inset:0;background:linear-gradient(150deg,color-mix(in srgb,var(--seed-tint) 90%,transparent),color-mix(in srgb,var(--seed-light) 80%,transparent))}.scheme-dark .blurveil{background:color-mix(in srgb,var(--surface) 72%,transparent)}
.nodots{position:absolute;background:var(--seed-tint);box-shadow:0 0 24px 26px var(--seed-tint)}
.pos-band .checks,.pos-band .steps,.pos-band .timeline,.pos-band .stats,.pos-band .grid2,.pos-band .bento{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);grid-template-columns:none;gap:3.2em}
.pos-band .checks li{flex-direction:column;gap:.8em}
.pos-band .timeline:before{display:none}.pos-band .timeline li{flex-direction:column;align-items:flex-start;gap:1.2em}
.pos-band .steps .step{display:flex;flex-direction:column;gap:.4em;align-items:flex-start}.pos-band .steps .num{font-size:7em;min-width:0;margin:0}
.pos-band .bento .card,.pos-band .grid2 .card{min-height:0;padding:2.2em}.pos-band .bento .wide{grid-column:auto}.pos-band .grid2 .card:last-child{grid-column:auto;flex-direction:column;align-items:stretch}
.pos-band .groups{grid-template-columns:repeat(auto-fit,minmax(0,1fr))}.pos-band .stat .num{font-size:7em}
.pos-split .head-only .title{font-size:6.4em;margin-bottom:0;text-wrap:balance}
.frame-diagonal.has-win{background:var(--accent-orig)}.frame-diagonal.side-left .win{clip-path:polygon(110px 0,100% 0,100% 100%,0 100%)}.frame-diagonal.side-right .win{clip-path:polygon(0 0,100% 0,calc(100% - 110px) 100%,0 100%)}
.frame-diagonal.pos-split .win{clip-path:polygon(90px 0,100% 0,calc(100% - 90px) 100%,0 100%)}
.frame-float .win{border-radius:3.2em;box-shadow:0 30px 80px rgba(0,0,0,.28)}
.frame-arch.pos-band .win,.frame-arch.pos-band .deco{border-radius:230px 230px 36px 36px}
.frame-sticker.pos-band .win{transform:rotate(-1deg)}.frame-sticker.pos-band .deco{transform:rotate(1.4deg) translate(12px,12px)}
.pos-split.frame-gallery{background:var(--surface) radial-gradient(55% 100% at 50% 50%,color-mix(in srgb,var(--seed) 18%,var(--surface)) 0%,var(--surface) 75%)}
.narrow .stats{grid-template-columns:1fr;gap:1.8em}.narrow .stat{padding-top:1.1em}.narrow .stat .num{font-size:6em;margin:0}
.narrow .steps.two{grid-template-columns:1fr;gap:2.4em}.narrow .steps .step{display:flex;gap:2em;align-items:center}.narrow .steps .num{font-size:7em;margin:0;min-width:.8em}
.pos-band .bento .card{justify-content:flex-start}.frame-float.pos-band .fit,.frame-float .narrow .fit{padding:3em 3.4em;border-radius:4em}
/* ảnh bìa */
.cover-bg{position:absolute;inset:0;background:var(--seed-tint)}.cover-bg:after{content:'';position:absolute}
.scheme-dark .cover-bg{background:color-mix(in srgb,var(--seed) 14%,var(--surface))}
.word{position:absolute;left:0;right:0;top:2%;text-align:center;font-family:var(--f-title);font-weight:800;font-size:330px;line-height:1.25;letter-spacing:-.03em;color:var(--accent);white-space:nowrap}
.lay-cover-behind .pack{position:absolute;left:50%;bottom:44px;height:64%;transform:translateX(-50%);filter:drop-shadow(0 28px 32px rgba(20,15,10,.3))}
.cv-tag{position:absolute;left:84px;bottom:84px;width:360px;font-family:var(--f-title);font-weight:600;font-size:46px;line-height:1.28;text-wrap:balance}
.cv-list{position:absolute;right:84px;bottom:84px;width:360px;font-size:30px;font-weight:600;line-height:1.35}.cv-list li{padding:16px 0;border-top:2px solid var(--line)}.cv-list li:last-child{padding-bottom:0}
.split-l{position:absolute;left:0;top:0;bottom:0;width:46%;background:var(--accent);color:var(--on-accent);padding:90px 70px 90px 80px;display:flex}
.split-l .inner{display:flex;flex-direction:column;justify-content:center;width:100%;height:100%}.split-l .eyebrow,.split-l .ico{color:var(--on-accent)}.split-l .eyebrow{opacity:.8}
.title.big{font-size:11em;line-height:1.12;margin-bottom:.4em}
.ticks{display:flex;flex-direction:column;gap:1.4em}.ticks li{display:flex;gap:1em;align-items:center;font-size:3em;font-weight:600}.ticks .ico{font-size:1.2em}
.split-r{position:absolute;right:0;top:0;bottom:0;width:54%;background:var(--seed-tint)}
.disc{position:absolute;left:50%;top:50%;width:640px;height:640px;margin:-320px 0 0 -320px;border-radius:50%;background:var(--seed-light)}
.split-r .pack{position:absolute;left:50%;top:50%;height:76%;transform:translate(-50%,-50%) rotate(5deg);filter:drop-shadow(0 30px 40px rgba(40,30,20,.3))}
CSS;

        $cat = [
            'minimal' => '.stage{--r:2.4em}.disc{display:none}.split-r .pack{height:84%}.pod-disc{height:84px;border-radius:0;box-shadow:none}',
            'editorial' => <<<'CSS'
.stage{--r:0}.title{font-weight:600;font-style:italic;letter-spacing:-.01em;font-size:7.2em}.eyebrow{font-family:var(--f-title);font-style:italic;font-weight:500;letter-spacing:0;font-size:2.7em;color:var(--ink)}
.card{backdrop-filter:none;background:transparent;border:0;border-top:.18em solid var(--ink);border-radius:0}.bento .hero{background:transparent;color:var(--ink);border-top:.5em solid var(--accent)}.bento .hero .ico,.bento .hero .detail{color:inherit}
.num{font-style:italic;font-weight:500;color:var(--accent)}.label{font-weight:600}.ico-wrap{background:transparent;border:.12em solid var(--accent)}
.word{font-style:italic;font-weight:700;text-transform:none;letter-spacing:-.02em}
.split-l{background:var(--surface);color:var(--ink)}.split-l .eyebrow,.split-l .ico{color:var(--accent)}.title.big{font-style:italic}
.cover-bg:after{inset:32px;border:2px solid var(--ink)}.split-r{background:var(--seed-light)}.disc{border-radius:0;width:auto;height:auto;margin:0;inset:44px;background:none;border:2px solid var(--ink)}
.split-r .pack{transform:translate(-50%,-50%)}.pod-bg{background:var(--surface)}.pod-bg:after{content:"";position:absolute;left:52%;right:0;top:0;bottom:0;background:var(--seed-light)}.pod-disc{display:none}.pod-stage .pack{bottom:0;height:88%}.pod-text{bottom:80px}
CSS,
            'bold' => <<<'CSS'
.stage{--r:.6em}.title{text-transform:uppercase;font-weight:700;letter-spacing:.005em;line-height:1.3;font-size:8em}.eyebrow{background:var(--accent);color:var(--on-accent);padding:.3em .7em;display:inline-flex;align-self:flex-start;letter-spacing:.02em;font-family:var(--f-title);font-weight:500}
.panel .fit{display:flex;flex-direction:column;align-items:flex-start}.panel .fit>*{width:100%}.panel .fit>.eyebrow{width:auto}
.card{backdrop-filter:none;border:0;background:var(--surface)}.bento .hero{background:var(--accent)}.label{font-family:var(--f-title);font-weight:600;font-size:3.4em;line-height:1.34}
.num{color:var(--accent)}.word{font-weight:700;letter-spacing:-.01em}
.cover-bg{background:var(--accent-orig)}.cover-bg:after{inset:0;background:rgba(0,0,0,.1);clip-path:polygon(62% 0,100% 0,100% 100%,38% 100%)}.lay-cover-behind{--line:color-mix(in srgb,var(--on-accent-orig) 40%,transparent)}.word,.cv-tag,.cv-list{color:var(--on-accent-orig)}.word{text-transform:uppercase}.lay-cover-behind .word{top:4%}
.split-l{background:var(--accent-orig);color:var(--on-accent-orig);width:54%;padding-right:170px;clip-path:polygon(0 0,100% 0,calc(100% - 140px) 100%,0 100%);z-index:1}.split-l .ico{color:inherit}.disc{display:none}.split-r .pack{height:84%}
.panel .fit>.eyebrow,.split-l .eyebrow,.pod-text .eyebrow{width:fit-content}.frame-diagonal .card{background:var(--card)}
.pod-bg{background:linear-gradient(180deg,var(--accent-orig) 82%,color-mix(in srgb,var(--accent-orig) 84%,#000) 82%)}.lay-cover-podium{--ink:var(--on-accent-orig);--accent:var(--on-accent-orig);--on-accent:var(--accent-orig)}.pod-disc{height:90px;border-radius:0;background:var(--on-accent-orig);box-shadow:none}
CSS,
            'glass' => <<<'CSS'
.stage{--r:3.2em}.card{background:color-mix(in srgb,var(--surface) 55%,transparent);backdrop-filter:blur(26px) saturate(1.3);border:1px solid rgba(255,255,255,.35);box-shadow:0 1.6em 4em rgba(0,0,0,.12)}
.title{font-weight:600;letter-spacing:-.03em}.label{font-weight:600}.scrim{opacity:.75}
.cover-bg,.split-r{background:linear-gradient(150deg,var(--seed-tint),var(--seed-light))}.cv-list{padding:14px 30px 24px;border-radius:32px;background:rgba(255,255,255,.5);right:64px;bottom:64px}.cv-list li:first-child{border:0}.disc{border-radius:64px;background:rgba(255,255,255,.4);width:600px;height:700px;margin:-350px 0 0 -300px}
.pod-bg{background:linear-gradient(150deg,var(--seed-tint),var(--seed-light))}.pod-disc{height:120px;border-radius:40px;background:rgba(255,255,255,.55);box-shadow:0 30px 60px rgba(40,30,20,.14)}.pod-text{bottom:80px}
CSS,
            'organic' => <<<'CSS'
.stage{--r:3em}.title{font-weight:600;letter-spacing:-.01em}.eyebrow{text-transform:none;letter-spacing:.04em;font-size:2.4em;font-style:italic;font-family:var(--f-title)}
.card{backdrop-filter:none;background:color-mix(in srgb,var(--surface) 88%,#fff);border:0;box-shadow:0 1.2em 3em rgba(60,40,20,.10)}.label{font-weight:800}.num{color:var(--accent);font-style:italic;font-weight:600}
.word{text-transform:none;font-weight:700;letter-spacing:-.02em}.split-l{border-radius:0 60px 60px 0}
.cover-bg:after{left:50%;bottom:0;width:580px;height:760px;margin-left:-290px;border-radius:290px 290px 0 0;background:var(--seed-light)}.disc{top:auto;bottom:0;height:780px;margin:0 0 0 -320px;border-radius:320px 320px 0 0}.split-r .pack{top:auto;bottom:60px;transform:translateX(-50%)}
.pod-bg:after{content:"";position:absolute;right:7%;bottom:0;width:560px;height:760px;border-radius:280px 280px 0 0;background:var(--seed-light)}.pod-bg{background:var(--seed-tint)}.pod-disc{background:var(--accent)}.pod-text{bottom:80px}
CSS,
            'tech' => <<<'CSS'
.stage{--r:1em}.title{font-weight:700;letter-spacing:-.035em}.eyebrow{font-family:var(--f-title);letter-spacing:.02em}
.card{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px)}.bento .hero{background:var(--accent)}
.num{font-family:var(--f-title);font-weight:600}.stage:after{content:'';position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.04) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.04) 1px,transparent 1px);background-size:60px 60px;pointer-events:none}
.word{letter-spacing:-.05em}
.disc{left:50%;top:auto;bottom:60px;width:560px;height:600px;margin:0 0 0 -280px;border-radius:0;--c:var(--accent);background:linear-gradient(var(--c),var(--c)) 0 0/48px 3px,linear-gradient(var(--c),var(--c)) 0 0/3px 48px,linear-gradient(var(--c),var(--c)) 100% 0/48px 3px,linear-gradient(var(--c),var(--c)) 100% 0/3px 48px,linear-gradient(var(--c),var(--c)) 0 100%/48px 3px,linear-gradient(var(--c),var(--c)) 0 100%/3px 48px,linear-gradient(var(--c),var(--c)) 100% 100%/48px 3px,linear-gradient(var(--c),var(--c)) 100% 100%/3px 48px;background-repeat:no-repeat}.disc{width:640px;height:760px;margin-left:-320px;bottom:70px}.split-r{background:color-mix(in srgb,var(--seed) 22%,var(--surface))}
CSS,
            'playful' => <<<'CSS'
.stage{--r:3.6em}.title{font-weight:800;letter-spacing:-.01em;line-height:1.2}.eyebrow{background:var(--accent-soft);padding:.4em .9em;border-radius:9em;display:inline-flex;letter-spacing:.01em;align-self:flex-start}
.panel .fit{display:flex;flex-direction:column;align-items:flex-start}.panel .fit>*{width:100%}.panel .fit>.eyebrow{width:auto}
.card{backdrop-filter:none;background:#fff;color:#1b1712;border:.3em solid #1b1712;box-shadow:.6em .6em 0 #1b1712}.card .detail{color:rgba(27,23,18,.66)}.label{font-weight:800}
.num{color:var(--accent);font-weight:800}.dot{border:.12em solid #1b1712}.word{font-weight:800;letter-spacing:-.02em}
.cover-bg,.split-r{background:var(--surface) radial-gradient(color-mix(in srgb,var(--seed-deep) 22%,transparent) 2.5px,transparent 3px) 0 0/30px 30px}.word{color:#fff;-webkit-text-stroke:18px #1b1712;paint-order:stroke fill}.cv-tag{font-weight:800}.cv-list li{border-top:4px solid #1b1712;font-weight:700}
.cv-tag,.cv-list,.pod-text .fit{background:var(--surface);box-shadow:0 0 18px 18px var(--surface)}
.disc{border-radius:60px;border:7px solid #1b1712;width:600px;height:660px;margin:-330px 0 0 -300px;transform:rotate(-4deg);background:#fff}.panel .fit>.eyebrow,.split-l .eyebrow,.pod-text .eyebrow{width:fit-content}.split-l .eyebrow{color:var(--accent);opacity:1}
.eyebrow,.split-l .eyebrow{color:#1b1712}.pod-bg{background:radial-gradient(color-mix(in srgb,var(--seed-deep) 22%,transparent) 2.5px,transparent 3px) 0 0/30px 30px,linear-gradient(180deg,var(--surface) 82%,var(--accent-orig) 82%)}.pod-disc{background:#fff;border:7px solid #1b1712;box-shadow:none}
CSS,
            'luxury' => <<<'CSS'
.stage{--r:0}.title{font-weight:600;font-size:7.6em;letter-spacing:.005em;line-height:1.16}.eyebrow{font-family:var(--f-title);font-style:italic;font-size:2.8em;letter-spacing:.03em;font-weight:500}
.label{font-weight:500;letter-spacing:.02em}.detail{font-weight:400;letter-spacing:.02em}.card{backdrop-filter:none;background:transparent;border:1px solid color-mix(in srgb,var(--accent) 55%,transparent);border-radius:0}
.bento .hero{background:transparent;color:var(--ink);border:1px solid var(--accent)}.bento .hero .ico{color:var(--accent)}.bento .hero .detail{color:var(--soft);opacity:1}.ico{font-weight:400}
.num{font-weight:500;color:var(--accent)}.word{text-transform:none;font-weight:500;letter-spacing:.04em}
.split-l{background:#12100e;color:#f3ece0}.split-l .eyebrow,.split-l .ico{color:var(--seed-light)}
.cover-bg:after{left:50%;top:50%;width:760px;height:760px;margin:-380px 0 0 -380px;border-radius:50%;border:1px solid var(--accent)}.cv-tag{font-weight:500}.cv-list{font-weight:500}.split-r{background:color-mix(in srgb,var(--seed) 18%,var(--surface))}.split-r .pack{transform:translate(-50%,-50%)}.disc{background:none;border:1px solid var(--accent)}
CSS,
        ];

        return $base . ($cat[$catalog] ?? '');
    }
}
