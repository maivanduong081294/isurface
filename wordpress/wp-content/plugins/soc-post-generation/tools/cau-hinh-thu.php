<?php
/**
 * Mang cấu hình thử (đủ prompt và thiết lập, không kèm API key) giữa các máy qua file cau-hinh-thu.json. Chỉ dùng trên site local, không giao cho khách.
 *   php cau-hinh-thu.php --xuat    ghi cấu hình trong database ra file json
 *   php cau-hinh-thu.php           so file json với database, chưa ghi gì
 *   php cau-hinh-thu.php --nhap    tạo cấu hình từ file json; đã có thì sao lưu ô cũ rồi cập nhật
 */
if (PHP_SAPI !== 'cli') { exit; }
if (!defined('DISABLE_WP_CRON')) { define('DISABLE_WP_CRON', true); }
require_once dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }
if (!post_type_exists('post_generation')) { exit("Plugin chua bat.\n"); }

$file = __DIR__ . '/cau-hinh-thu.json';
$slug = 'thu-bai-viet-da-linh-vuc-agnes';
// Ô chứa key, mật khẩu không bao giờ được xuất hoặc ghi đè.
$allowed = static fn(string $key): bool => str_starts_with($key, 'pg_') && !preg_match('/api_key|token|secret|password/i', $key);
$id = (int) (get_posts(['post_type' => 'post_generation', 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);
$current = [];
foreach ($id ? get_post_meta($id) : [] as $key => $values) {
    if ($allowed($key)) { $current[$key] = maybe_unserialize($values[0]); }
}

if (in_array('--xuat', $argv, true)) {
    if (!$id) { exit("Khong thay cau hinh: $slug\n"); }
    ksort($current);
    $json = wp_json_encode(['title' => get_post($id)->post_title, 'slug' => $slug, 'meta' => $current], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!$json || json_decode($json, true)['meta'] !== $current) { exit("Du lieu khong xuat duoc nguyen ven, dung.\n"); }
    if (preg_match('/AIza[\w-]{20}|sk-[\w-]{20}/', $json)) { exit("Co chuoi giong API key trong cau hinh, dung.\n"); }
    if (file_put_contents($file, $json . "\n") === false) { exit("Khong ghi duoc file.\n"); }
    exit("Da xuat #$id, " . count($current) . " o, khong kem key.\n");
}

$data = json_decode((string) @file_get_contents($file), true);
if (empty($data['meta']) || ($data['slug'] ?? '') !== $slug) { exit("File json thieu hoac hong.\n"); }
$meta = array_filter($data['meta'], $allowed, ARRAY_FILTER_USE_KEY);
$changed = array_filter($meta, static fn($value, $key) => !array_key_exists($key, $current) || $current[$key] !== $value, ARRAY_FILTER_USE_BOTH);
echo 'Site: ', home_url(), "\n", $id ? "Da co #$id" : 'Chua co, se tao moi', ', ', count($meta), ' o trong file, ', count($changed), ' o khac: ', implode(', ', array_keys($changed)), "\n";
if (!in_array('--nhap', $argv, true)) { exit("Moi xem truoc. Them --nhap de thuc hien.\n"); }
if ($id && !$changed) { exit("Da khop, khong can ghi.\n"); }

if ($id) {
    $backup = '_spg_backup_' . wp_date('Ymd_His');
    update_post_meta($id, $backup, wp_slash(array_intersect_key($current, $changed)));
    echo "Gia tri cu luu o: $backup\n";
} else {
    $admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
    $id = wp_insert_post(['post_type' => 'post_generation', 'post_status' => 'publish', 'post_title' => wp_slash($data['title']), 'post_name' => $slug, 'post_author' => (int) ($admin[0] ?? 0)], true);
    if (is_wp_error($id)) { exit($id->get_error_message() . "\n"); }
}
$wrong = [];
foreach ($changed as $key => $value) {
    update_post_meta($id, $key, wp_slash($value));
    if (get_post_meta($id, $key, true) !== $value) { $wrong[] = $key; }
}
echo $wrong ? 'Lech: ' . implode(', ', $wrong) . "\n" : "Xong, cau hinh #$id khop file json. Nhap tay API key trong trang quan tri.\n";
