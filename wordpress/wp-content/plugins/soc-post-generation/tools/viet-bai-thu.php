<?php
/**
 * Viết bài thử để so prompt cũ với mẫu mới. Chỉ dùng trên site local, không giao cho khách.
 *   php viet-bai-thu.php            xem trước
 *   php viet-bai-thu.php --tao      tạo bài trống (chỉ một lần cho mỗi BATCH)
 *   php viet-bai-thu.php --chay ID  viết một bài thử đã tạo
 *   php viet-bai-thu.php --tiep ID  chạy tiếp bài thử bị ngắt vì quá giờ, từ đúng bước đang dở
 * Mọi bài gắn với cấu hình thử đã tắt tự đẩy. Bài "cu" chỉ đọc prompt từ cấu hình gốc trong lúc chạy, không ghi vào cấu hình nào.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('DISABLE_WP_CRON', true);
$_SERVER['SERVER_NAME'] ??= 'isurface.test';
require dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }

// Thêm --agnes vào lệnh để dùng cấu hình thử "chỉ Agnes" với bộ từ khoá riêng.
define('AGNES', in_array('--agnes', $argv, true));
define('BATCH', AGNES ? '2026-12-29-agnes-26' : '2026-12-28-g');
const SETS = ['moi']; // Thêm 'cu' để so với prompt của cấu hình gốc.
const KEYWORDS = ['cách vệ sinh máy giặt cửa trước', 'nên mua laptop ram 16gb hay 32gb', 'bao lâu nên thay bàn chải đánh răng'];
$find = static fn(string $slug): int => (int) (get_posts(['post_type' => 'post_generation', 'name' => $slug, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);
$test = $find('thu-bai-viet-da-linh-vuc' . (AGNES ? '-agnes' : ''));
$old = $find('bai-viet-toi-uu-noi-dung-khong-anh');
if (!$test || !$old) { exit("Thieu cau hinh thu hoac cau hinh goc.\n"); }
if ((int) get_post_meta($test, 'pg_webhook_auto_push', true) !== 0) { exit("Cau hinh thu dang bat tu day bai, dung.\n"); }
// Bật tạo ảnh trong cấu hình thử thì bài thử có ảnh. Cấu hình chỉ Agnes thì ảnh cũng phải của Agnes.
$draw = (int) get_post_meta($test, 'pg_article_image_allow', true) === 1;
if ($draw && AGNES && get_post_meta($test, 'pg_ai_image', true) !== 'agnes') { exit("Cau hinh chi Agnes nhung anh khong dung Agnes, dung.\n"); }

// Chỉ tiến trình này được viết bài thử: không đặt lịch cron, không tự gọi lại website.
// Việc vẽ từng ảnh plugin giao cho cron: giữ lại để tiến trình này tự làm.
$image_jobs = [];
add_filter('pre_schedule_event', static function ($pre, $event) use (&$image_jobs) {
    if ((string) $event->hook === 'pg_generate_handle_insert_content_auto_images') { $image_jobs[implode('_', $event->args)] = $event->args; }
    return str_starts_with((string) $event->hook, 'pg_') ? false : $pre;
}, 10, 2);
add_filter('pre_http_request', static fn($pre, $args, $url) => preg_match('~^' . preg_quote(site_url(), '~') . '/(wp-cron\.php|wp-admin/admin-ajax\.php)~', $url) ? new WP_Error('spg_test', 'chan') : $pre, 10, 3);
add_filter('spg_article_chain_seconds', '__return_zero');

$plugin = $GLOBALS['SOCPostGeneration'] ?? null;
if (!$plugin instanceof SOCPostGeneration) { exit("Khong thay plugin.\n"); }
$call = static function (string $name, ...$args) use ($plugin) {
    $method = new ReflectionMethod($plugin, $name);
    $method->setAccessible(true);
    return $method->invoke($plugin, ...$args);
};
$items = get_posts(['post_type' => 'post_generation_item', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_spg_test_batch', 'meta_value' => BATCH, 'orderby' => 'ID', 'order' => 'ASC']);
foreach ($items as $item) { echo "#{$item->ID} ", get_post_meta($item->ID, '_spg_test_set', true), ' st=', get_post_meta($item->ID, 'pg_crawl_status', true), ' ', get_post_meta($item->ID, 'pg_crawl_all_kw', true)[0] ?? '', "\n"; }

if (in_array('--tao', $argv, true)) {
    if ($items) { exit("Da tao du dot nay, khong tao them.\n"); }
    foreach (KEYWORDS as $keyword) {
        foreach (SETS as $set) {
            $id = $call('create_article_item', $test, [$keyword], ['post_type' => 'post', 'images' => $draw ? ['auto'] : []]);
            if (!$id) { exit("Khong tao duoc bai.\n"); }
            update_post_meta($id, '_spg_test_batch', BATCH);
            update_post_meta($id, '_spg_test_set', $set);
            echo "tao #$id $set $keyword\n";
        }
    }
    exit;
}

$resume = in_array('--tiep', $argv, true);
$at = array_search($resume ? '--tiep' : '--chay', $argv, true);
if ($at === false) { exit('Xem truoc: ' . count(KEYWORDS) * count(SETS) . " bai, cau hinh thu #$test, prompt cu tu #$old.\n"); }
$id = (int) ($argv[$at + 1] ?? 0);
if (!in_array($id, wp_list_pluck($items, 'ID'), true)) { exit("Khong phai bai thu cua dot nay.\n"); }
if (get_post_meta($id, '_spg_test_set', true) === 'cu') {
    add_filter('get_post_metadata', static function ($value, $object, $key) use ($test, $old) {
        return (int) $object === $test && preg_match('/^pg_(prompt_|qc_prompt_content$|site_targets$|image_positions_prompt_post$)/', (string) $key)
            ? [get_post_meta($old, $key, true)] : $value;
    }, 10, 3);
}
$prompt = $call('get_article_prompt_config_for_post', $id)['article_prompt'] ?? '';
echo 'prompt viet bai ', md5($prompt), ' mat do ', (int) str_contains($prompt, 'Mật độ từ khóa chính'), "\n";
$log = $argv[$at + 2] ?? '';
if ($log !== '') { ini_set('error_log', $log); }

if ($resume) {
    if ((int) get_post_meta($id, 'pg_crawl_status', true) === 1 || (int) get_post_meta($id, 'pg_crawl_step', true) < 1) { exit("Bai dang chay hoac khong co buoc do.\n"); }
    update_post_meta($id, 'pg_crawl_progress', 0);
    update_post_meta($id, 'pg_crawl_status', 1);
} else {
    $started = $call('start_article', $id);
    if (is_wp_error($started)) { exit('Loi: ' . $started->get_error_message() . "\n"); }
}
// Đếm lượt gọi AI theo từng bước; không ghi địa chỉ vì địa chỉ có thể chứa key.
$calls = 0;
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$calls) {
    $calls += (int) (preg_match('~^https://(generativelanguage\.googleapis\.com/.*(generateContent|interactions)|apihub\.agnes-ai\.com/v1/chat/)~i', $url) && ($args['method'] ?? '') === 'POST');
    return $pre;
}, 11, 3);
// Plugin chỉ ghi log khi Gemini lỗi nên phải đếm thẳng ở chỗ xin lượt gọi và ở request gửi đi, gồm cả lượt chấm điểm.
$gemini_calls = 0;
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$gemini_calls) {
    $gemini_calls += (int) str_starts_with($url, 'https://generativelanguage.googleapis.com/');
    return $pre;
}, 11, 3);
add_filter('spg_gemini_min_request_interval', static function ($seconds, $model) use (&$gemini_calls) {
    $gemini_calls += (int) !str_starts_with((string) $model, 'agnes-');
    return $seconds;
}, 11, 2);
$steps = $call('generator_step_map');
$fails = 0;
$begin = time();
while (true) {
    clean_post_cache($id);
    if ((int) get_post_meta($id, 'pg_crawl_status', true) !== 1) { break; }
    $step = (int) get_post_meta($id, 'pg_crawl_step', true);
    // Bài đang nghỉ vì Gemini nghẽn: chờ hết giờ nghỉ rồi chạy lại, không tính là lỗi.
    $rest = (int) get_transient('spg_ai_rest_' . $id) - time();
    if ($rest > 0) {
        echo "nghi {$rest}s\n";
        sleep($rest + 1);
        $fails = 0;
        continue;
    }
    $t = microtime(true);
    $facts = !empty(get_post_meta($id, 'pg_crawl_handle_facts', true)['done']);
    $before = $calls;
    $plugin->handle_article_by_post_id($id);
    $drawn = 0;
    foreach ($image_jobs as $name => $args) {
        $at_image = microtime(true);
        do_action_ref_array('pg_generate_handle_insert_content_auto_images', $args);
        $done_image = (bool) (int) (is_array($state = get_post_meta($id, 'pg_postitions_ai_image_' . $args[1], true)) ? 0 : $state);
        $drawn += (int) $done_image;
        printf("   anh %s %s %.0fs\n", $name, $done_image ? 'ok' : 'chua', microtime(true) - $at_image);
    }
    $image_jobs = [];
    clean_post_cache($id);
    $moved = $drawn > 0 || (int) get_post_meta($id, 'pg_crawl_step', true) !== $step || (int) get_post_meta($id, 'pg_crawl_status', true) !== 1
        || (!$facts && !empty(get_post_meta($id, 'pg_crawl_handle_facts', true)['done'])); // Tra nguồn xong thì dừng lượt, chưa đổi số bước.
    printf("%s buoc %d %s %.0fs, %d luot AI, %d tu\n", $moved ? 'ok ' : 'LOI', $step, $steps[$step][0] ?? 'xong', microtime(true) - $t, $calls - $before, $call('count_length', get_post_field('post_content', $id, 'raw'), 'word'));
    // Dàn ý bị xoá khi xong bài: chép ra file log để đối chiếu số từ.
    if ($log !== '' && $moved && ($steps[$step][0] ?? '') === 'handle_article_outline') {
        file_put_contents($log . '.outline.md', get_post_meta($id, 'pg_crawl_handle_outline', true));
    }
    $fails = $moved ? 0 : $fails + ($calls === $before ? 0.25 : 1);
    if ($fails >= 2.5 || time() - $begin > 5400) {
        update_post_meta($id, 'pg_crawl_status', 2);
        update_post_meta($id, 'pg_crawl_progress', 0);
        exit('DUNG: ' . ($fails >= 2.5 ? "buoc $step loi lap lai" : 'qua 90 phut, chay --tiep de lam tiep') . ".\n");
    }
    // Bước lỗi phải chờ hết lượt giữ chỗ mới chạy lại được, giống cron của site thật.
    if (!$moved) { sleep($calls === $before ? 45 : 15); }
}
echo 'XONG ', time() - $begin, "s, {$calls} luot AI, gemini {$gemini_calls}, co bai ", wp_json_encode(get_post_meta($id, 'pg_article_size', true)), ', ', str_word_count(remove_accents(wp_strip_all_tags(get_post_field('post_content', $id, 'raw')))), " tu, loi: ", get_post_meta($id, 'pg_article_error', true) ?: 'khong', "\n";
