<?php
/**
 * Chấm cửa kiểm tra chỗ sửa trên bộ bài mẫu cố định, chạy trước và sau mỗi lần đổi quy trình sửa bài.
 *   php cham-bai-mau.php agnes            một chế độ AI: auto, split, gemini, agnes
 *   php cham-bai-mau.php agnes 1804S1     chỉ các mẫu có tên bắt đầu như vậy
 * Mẫu nằm ở bai-mau.json: bài trước và sau khi sửa, dữ kiện, và đáp án từng chỗ sửa ("bo" phải trả lại, "giu" phải nhận).
 * Không ghi gì vào database. Chỉ dùng trên site local, không giao cho khách.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('DISABLE_WP_CRON', true);
$_SERVER['SERVER_NAME'] ??= 'isurface.test';
require dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }
$mode = $argv[1] ?? '';
if (!in_array($mode, ['auto', 'split', 'gemini', 'agnes'], true)) { exit("Chon che do: auto, split, gemini, agnes\n"); }
$only = $argv[2] ?? '';
$partner = (int) (get_posts(['post_type' => 'post_generation', 'name' => 'thu-bai-viet-da-linh-vuc-agnes', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);
if (!$partner) { exit("Thieu cau hinh thu.\n"); }

const FAKE_ID = 990000001; // Bài giả: mọi meta của nó lấy từ file mẫu.
$sample = [];
add_filter('get_post_metadata', static function ($value, $id, $key) use (&$sample, $mode, $partner) {
    if ($key === 'pg_ai_content' && (int) $id === $partner) { return [$mode]; }
    if ((int) $id !== FAKE_ID) { return $value; }
    return match ($key) {
        'pg_partner' => [$partner],
        'pg_crawl_handle_kw' => [['primary' => $sample['tu_khoa'], 'secondary' => []]],
        'rank_math_focus_keyword' => [$sample['tu_khoa']],
        'pg_crawl_handle_facts' => [['done' => 1, 'facts' => $sample['du_kien']]],
        default => [''],
    };
}, 9, 3);
foreach (['update', 'add', 'delete'] as $action) {
    add_filter("{$action}_post_metadata", static fn($value, $id) => (int) $id === FAKE_ID ? true : $value, 9, 2);
}
add_filter('wp_insert_post_data', static function () { throw new RuntimeException('Script chấm không được ghi bài.'); }, 99);
$gemini = 0;
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$gemini) {
    $gemini += str_starts_with($url, 'https://generativelanguage.googleapis.com/') ? 1 : 0;
    return $pre;
}, 99, 3);

$plugin = $GLOBALS['SOCPostGeneration'];
$call = static function (string $name, ...$args) use ($plugin) {
    $method = new ReflectionMethod($plugin, $name);
    $method->setAccessible(true);
    return $method->invoke($plugin, ...$args);
};
$total = ['bo' => [0, 0], 'giu' => [0, 0]];
$start = microtime(true);
foreach (json_decode((string) file_get_contents(__DIR__ . '/bai-mau.json'), true) as $sample) {
    if ($only !== '' && !str_starts_with($sample['ten'], $only)) { continue; }
    $after = $call('fix_slipped_words', $sample['sau'], wp_strip_all_tags(str_replace('<', ' <', $sample['truoc'])) . ' . ' . implode(' . ', array_column($sample['du_kien'], 'fact')));
    $changes = $call('guard_changes', $sample['truoc'], $after);
    $bad = $call('guard_verdicts', FAKE_ID, $partner, $sample['truoc'], $after, $changes);
    printf("== %s: %d cho sua, tra lai %d\n", $sample['ten'], count($changes), count($bad));
    $known = [];
    foreach ($sample['nhan'] as $label) {
        foreach ($changes as $index => $change) {
            if (!str_contains($call('guard_text', (string) ($change['new'] ?? $change['old'])), $label['doan'])) { continue; }
            $known[$index] = true;
            $right = isset($bad[$index]) === ($label['mong'] === 'bo');
            $total[$label['mong']][0] += $right ? 1 : 0;
            $total[$label['mong']][1]++;
            if (!$right) { echo $label['mong'] === 'bo' ? '   LOT: ' : "   CHAN NHAM ({$bad[$index]}): ", $label['doan'], "\n"; }
        }
    }
    foreach (array_diff_key($bad, $known) as $index => $why) {
        echo "   khac ({$why}): - ", mb_substr($call('guard_text', (string) $changes[$index]['old']), 0, 230), "\n      + ", mb_substr($call('guard_text', (string) $changes[$index]['new']), 0, 230), "\n";
    }
}
printf("TONG %s: bat loi %d/%d, giu dung %d/%d, %ds, gemini %d\n", $mode, ...[...$total['bo'], ...$total['giu'], round(microtime(true) - $start), $gemini]);
