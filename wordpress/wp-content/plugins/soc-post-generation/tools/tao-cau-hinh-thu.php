<?php
/**
 * Tạo cấu hình thử từ bộ mẫu prompt bài viết trong includes/guide-prompts.php. Chỉ dùng trên site local, không giao cho khách.
 *   php tao-cau-hinh-thu.php          xem trước, chưa ghi gì
 *   php tao-cau-hinh-thu.php --ghi    tạo mới; đã có cấu hình cùng slug thì dừng, không ghi đè
 */
if (PHP_SAPI !== 'cli') { exit; }
define('DISABLE_WP_CRON', true);
require dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }
if (!post_type_exists('post_generation')) { exit("Plugin chua bat.\n"); }

const SLUG = 'thu-bai-viet-da-linh-vuc';
const SOURCE = 'bai-viet-toi-uu-noi-dung-khong-anh';
$find = static fn(string $slug): int => (int) (get_posts(['post_type' => 'post_generation', 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);

// Thiết lập ngoài prompt lấy theo cấu hình gốc để hai bên chỉ khác nhau ở prompt.
$source = $find(SOURCE);
if (!$source) { exit("Khong thay cau hinh goc: " . SOURCE . "\n"); }
$meta = [];
foreach (get_post_meta($source) as $key => $values) {
    if (str_starts_with($key, 'pg_')) { $meta[$key] = maybe_unserialize($values[0]); }
}

$shop = html_entity_decode(get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: 'shop';
$filled = [];
$walk = static function (array $node) use (&$walk, &$meta, &$filled, $shop): void {
    if (isset($node['key'], $node['field'], $node['text']) && str_starts_with((string) $node['key'], 'post_')) {
        $text = trim(str_replace(['[TÊN SHOP]', "\r\n"], [$shop, "\n"], $node['text']));
        if (preg_match('/^(\w+)\[(\w+)\]$/', $node['field'], $m)) {
            $meta[$m[1]] = array_merge((array) ($meta[$m[1]] ?? []), [$m[2] => $text]);
        } elseif (preg_match('/^(\w+):(\w+)$/', $node['field'], $m)) {
            foreach ((array) ($meta['pg_site_targets'] ?? []) as $i => $row) {
                if (($row['post_type'] ?? '') === $m[1]) { $meta['pg_site_targets'][$i][$m[2]] = $text; }
            }
        } elseif (str_starts_with($node['field'], 'pg_')) {
            $meta[$node['field']] = $text;
        } else {
            return;
        }
        $filled[] = $node['field'];
        return;
    }
    foreach ($node as $child) { if (is_array($child)) { $walk($child); } }
};
$walk(include dirname(__DIR__) . '/includes/guide-prompts.php');
$meta['pg_webhook_auto_push'] = '0';
$meta['pg_article_image_allow'] = '0';

$exists = $find(SLUG);
echo 'Site: ', home_url(), "\nGoc: #$source\nO lay tu mau: ", implode(', ', $filled), "\n", $exists ? "Da co #$exists, khong ghi de.\n" : 'Se tao moi, ' . count($meta) . " o thiet lap.\n";
if ($exists) { exit; }
if (!in_array('--ghi', $argv, true)) { exit("Moi xem truoc. Them --ghi de thuc hien.\n"); }
$admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
$id = wp_insert_post(['post_type' => 'post_generation', 'post_status' => 'publish', 'post_title' => 'THỬ - Bài viết đa lĩnh vực (mẫu mới)', 'post_name' => SLUG, 'post_author' => (int) ($admin[0] ?? 0)], true);
if (is_wp_error($id)) { exit($id->get_error_message() . "\n"); }
$wrong = [];
foreach ($meta as $key => $value) {
    update_post_meta($id, $key, wp_slash($value));
    if (maybe_serialize(get_post_meta($id, $key, true)) !== maybe_serialize($value)) { $wrong[] = $key; }
}
echo $wrong ? 'Lech: ' . implode(', ', $wrong) . "\n" : "Xong, cau hinh #$id khop toan bo.\n";
