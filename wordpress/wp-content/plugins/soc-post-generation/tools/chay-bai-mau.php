<?php
/**
 * Chạy lại các bước sửa bài (biên tập, chấm, sửa theo checklist) trên bản nháp đầu tiên của một bài thử, để so quy trình trước và sau khi đổi.
 *   php chay-bai-mau.php agnes 1804 ket-qua.json
 * Bài và meta chỉ đổi trong bộ nhớ của tiến trình này, không ghi vào database. Chỉ dùng trên site local, không giao cho khách.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('DISABLE_WP_CRON', true);
$_SERVER['SERVER_NAME'] ??= 'isurface.test';
require dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }
[, $mode, $id, $out] = $argv + ['', '', 0, ''];
$id = (int) $id;
if (!in_array($mode, ['auto', 'split', 'gemini', 'agnes'], true) || get_post_type($id) !== 'post_generation_item' || $out === '') { exit("Dung: chay-bai-mau.php che-do ID file-ket-qua\n"); }
ini_set('error_log', $out . '.log');
$partner = (int) get_post_meta($id, 'pg_partner', true);
$drafts = array_values(array_reverse(wp_get_post_revisions($id)));
if (!$drafts || !str_starts_with(get_the_title($partner), 'THỬ')) { exit("Chi chay bai cua cau hinh THU con ban nhap.\n"); }

// Bản sao trong bộ nhớ của bài và meta.
$meta = array_map(static fn(array $list): mixed => maybe_unserialize($list[0]), get_post_meta($id));
foreach (['pg_check_list_result', 'pg_review_found', 'pg_critique_saved', 'pg_sections_fixed', 'pg_reviewed_hash', 'pg_crawl_handle_density', 'pg_crawl_interaction_ids'] as $key) { unset($meta[$key]); }
$post = clone get_post($id);
$post->post_content = $drafts[0]->post_content;
$pin = static function () use (&$post, $id): void { wp_cache_set($id, clone $post, 'posts'); };
$pin();
add_action('clean_post_cache', static fn($cleaned) => (int) $cleaned === $id ? $pin() : null, 99);
add_filter('get_post_metadata', static function ($value, $object, $key) use (&$meta, $id, $partner, $mode) {
    if ((int) $object === $partner && $key === 'pg_ai_content') { return [$mode]; }
    return (int) $object === $id && $key !== '' ? [array_key_exists($key, $meta) ? $meta[$key] : ''] : $value;
}, 9, 3);
$save = static function ($value, $object, $key, $new) use (&$meta, $id) {
    if ((int) $object !== $id) { return $value; }
    $meta[$key] = wp_unslash($new);
    return true;
};
add_filter('update_post_metadata', $save, 9, 4);
add_filter('add_post_metadata', $save, 9, 4);
add_filter('delete_post_metadata', static function ($value, $object, $key) use (&$meta, $id) {
    if ((int) $object !== $id) { return $value; }
    unset($meta[$key]);
    return true;
}, 9, 3);
// Trả "bài rỗng" thì WordPress dừng ngay trước khi ghi: chép nội dung vào bản trong bộ nhớ.
add_filter('wp_insert_post_empty_content', static function ($empty, $data) use (&$post, $id, $pin) {
    if ((int) ($data['ID'] ?? 0) === $id) {
        foreach (['post_content', 'post_title', 'post_name', 'post_excerpt'] as $field) {
            if (isset($data[$field])) { $post->$field = wp_unslash($data[$field]); }
        }
        $pin();
    }
    return true;
}, 99, 2);
add_filter('pre_schedule_event', static fn($pre, $event) => str_starts_with((string) $event->hook, 'pg_') ? false : $pre, 10, 2);

$calls = ['gemini' => 0, 'agnes' => 0];
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$calls, $mode) {
    if (str_starts_with($url, 'https://generativelanguage.googleapis.com/')) {
        $calls['gemini']++;
        if ($mode === 'agnes') { return new WP_Error('spg_test', 'chan gemini'); }
    }
    return $pre;
}, 99, 3);
add_filter('spg_gemini_min_request_interval', static function ($seconds, $model) use (&$calls) {
    $calls[str_starts_with((string) $model, 'agnes-') ? 'agnes' : 'gemini']++;
    return $seconds;
}, 99, 2);

$plugin = $GLOBALS['SOCPostGeneration'];
$stages = ['nhap' => $post->post_content];
$times = [];
foreach (['handle_article_main_fix', 'handle_article_quanlity_content', 'handle_article_fix_content'] as $step) {
    $method = new ReflectionMethod($plugin, $step);
    $method->setAccessible(true);
    $start = microtime(true);
    for ($try = 0, $done = 0; $try < 4 && (int) $done < 1; $try++) { $done = $method->invoke($plugin, $id); }
    $times[$step] = round(microtime(true) - $start);
    $stages[$step] = $post->post_content;
    echo "{$step}: {$done} sau {$try} luot, {$times[$step]}s, agnes {$calls['agnes']}, gemini {$calls['gemini']}\n";
    if ((int) $done < 1) { echo "DUNG: buoc chua xong\n"; break; }
}
file_put_contents($out, wp_json_encode(['id' => $id, 'che_do' => $mode, 'giay' => $times, 'luot' => $calls, 'bai' => $stages], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
