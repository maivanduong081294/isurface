<?php
/**
 * So hai kết quả của chay-bai-mau.php trên cùng một bài: quy trình cũ và quy trình mới.
 *   php so-bai-mau.php cu.json moi.json
 * Giám khảo luôn là Gemini Decision, không biết bài nào của quy trình nào, và chấm hai lần với thứ tự đảo ngược.
 * Không ghi gì vào database. Chỉ dùng trên site local, không giao cho khách.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('DISABLE_WP_CRON', true);
$_SERVER['SERVER_NAME'] ??= 'isurface.test';
require dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }
$runs = array_map(static fn(string $file): array => json_decode((string) file_get_contents($file), true) ?: [], array_slice($argv, 1, 2));
if (count($runs) !== 2 || ($runs[0]['id'] ?? 0) !== ($runs[1]['id'] ?? 1)) { exit("Can hai ket qua cua cung mot bai.\n"); }
$id = (int) $runs[0]['id'];
$partner = (int) get_post_meta($id, 'pg_partner', true);
add_filter('get_post_metadata', static fn($value, $object, $key) => $key === 'pg_ai_content' ? ['gemini'] : $value, 9, 3);
add_filter('update_post_metadata', static fn($value, $object, $key) => str_starts_with((string) $key, 'pg_') ? true : $value, 9, 3);
add_filter('wp_insert_post_data', static function () { throw new RuntimeException('Script so bài không được ghi bài.'); }, 99);
$plugin = $GLOBALS['SOCPostGeneration'];
$call = static function (string $name, ...$args) use ($plugin) {
    $method = new ReflectionMethod($plugin, $name);
    $method->setAccessible(true);
    return $method->invoke($plugin, ...$args);
};
$facts = $call('article_facts', $id) ?? [];
$text = [];
foreach ($runs as $side => $run) {
    $final = (string) end($run['bai']);
    $blocks = array_values(array_filter($call('guard_blocks', $final), static fn(string $block): bool => !preg_match('~^<(?:h\d|tr[^>]*>\s*<th)~i', $block) && substr_count($final, $block) === 1 && mb_strlen($call('guard_text', $block)) >= 25));
    $wrong = $call('fact_conflicts', $id, $facts, $final, $blocks);
    $text[$side] = implode("\n", array_map(static fn(string $block): string => $call('guard_text', $block), $call('guard_blocks', $final)));
    printf("%s #%d %s: %ds, %d luot AI, %d tu, %d cho da sua, %d doan sai nguon, %s\n", $side ? 'MOI' : 'CU ', $id, $run['che_do'], array_sum($run['giay']), array_sum($run['luot']),
        $call('count_length', $final, 'word'), count($call('guard_changes', $run['bai']['nhap'], $final)), count($wrong), $call('has_editor_note', $text[$side]) ? 'LAN GHI CHU' : 'khong lan ghi chu');
    foreach ($wrong as $claims) {
        foreach ($claims as $claim => $why) { echo '      - (', $why, ') ', mb_substr($claim, 0, 200), "\n"; }
    }
}
$judge = new class($plugin) {
    public function __construct(private object $plugin) {}
    public function ask(int $partner_id, string $input, array $questions): array { return (new SOCGemini())->decide($input, $questions); }
};
$asks = [
    'dung' => 'Bài nào đúng với dữ kiện hơn, ít câu sai hoặc câu không có căn cứ hơn?',
    'du' => 'Bài nào cho người đọc đủ thông tin để làm hoặc để chọn hơn?',
    'van' => 'Bài nào đọc tự nhiên, rõ ràng, ít lặp và ít lỗi chữ hơn?',
];
$score = array_fill_keys(array_keys($asks), 0.0);
foreach ([[0, 1], [1, 0]] as [$first, $second]) {
    $questions = array_map(static fn(string $ask): array => ['type' => 'choice', 'instructions' => $ask, 'criteria' => ['a' => 'BÀI A hơn.', 'b' => 'BÀI B hơn.', 'nhu' => 'Hai bài như nhau.']], $asks);
    $answers = $judge->ask($partner, "Dữ kiện:\n- " . implode("\n- ", array_column($facts, 'fact')) . "\n\n===== BÀI A =====\n{$text[$first]}\n\n===== BÀI B =====\n{$text[$second]}", $questions);
    foreach ($asks as $key => $unused) {
        $odds = $answers[$key]['probabilities'] ?? [];
        $score[$key] += (($odds[$first === 1 ? 'a' : 'b'] ?? 0) - ($odds[$first === 1 ? 'b' : 'a'] ?? 0)) / 2;
    }
}
printf("SO SANH #%d (duong la bai MOI hon): dung nguon %+.2f, du y %+.2f, van %+.2f\n", $id, ...array_values($score));
