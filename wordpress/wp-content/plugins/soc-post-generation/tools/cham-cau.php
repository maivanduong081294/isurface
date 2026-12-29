<?php
/**
 * Chấm từng câu của một kết quả chay-bai-mau.php với dữ kiện đã tra, ở từng bước, để biết câu sai nguồn sinh ra ở đâu.
 *   php cham-cau.php ket-qua.json [ket-qua-khac.json ...]
 * Giám khảo luôn là Gemini Decision. Không ghi gì vào database. Chỉ dùng trên site local, không giao cho khách.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('DISABLE_WP_CRON', true);
$_SERVER['SERVER_NAME'] ??= 'isurface.test';
require dirname(__DIR__, 4) . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'isurface.test' || !in_array(strtok(DB_HOST, ':'), ['localhost', '127.0.0.1'], true)) { exit("Khong phai site local, dung.\n"); }
add_filter('get_post_metadata', static fn($value, $object, $key) => $key === 'pg_ai_content' ? ['gemini'] : $value, 9, 3);
add_filter('update_post_metadata', static fn($value, $object, $key) => str_starts_with((string) $key, 'pg_') ? true : $value, 9, 3);
add_filter('wp_insert_post_data', static function () { throw new RuntimeException('Script chấm câu không được ghi bài.'); }, 99);
$plugin = $GLOBALS['SOCPostGeneration'];
$call = static function (string $name, ...$args) use ($plugin) {
    $method = new ReflectionMethod($plugin, $name);
    $method->setAccessible(true);
    return $method->invoke($plugin, ...$args);
};
$judge = new class($plugin) {
    public function __construct(private object $plugin) {}
    public function ask(int $partner_id, string $input, array $questions): array { return (new SOCGemini())->decide($input, $questions); }
};
foreach (array_slice($argv, 1) as $file) {
    $run = json_decode((string) file_get_contents($file), true) ?: exit("Khong doc duoc {$file}\n");
    $id = (int) $run['id'];
    $partner = (int) get_post_meta($id, 'pg_partner', true);
    $facts = array_column($call('article_facts', $id) ?? [], 'fact');
    $lines = [];
    foreach ($run['bai'] as $step => $html) {
        $html = (string) preg_replace('~<h2\b[^>]*>\s*Nguồn tham khảo\s*</h2>.*$~isu', '', (string) $html);
        $under = '';
        foreach ($call('guard_blocks', $html) as $block) {
            $text = $call('guard_text', $block);
            if (preg_match('~^<h\d~i', $block)) { $under = $text; continue; }
            foreach (preg_match('~^<tr~i', $block) ? [$text] : (preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', $text) ?: []) as $line) {
                if (mb_strlen($line) >= 25 && !preg_match('~<th\b~i', $block)) { $lines["{$under}\n{$line}"][$step] = true; }
            }
        }
    }
    $questions = [];
    foreach (array_keys($lines) as $number => $line) {
        [$under, $text] = explode("\n", $line, 2);
        $questions["c{$number}"] = ['type' => 'choice', 'instructions' => "Mục: \"{$under}\"\nCâu: \"{$text}\"\nĐối chiếu với dữ kiện, câu này thuộc loại nào?", 'criteria' => [
            'co' => 'Có căn cứ: dữ kiện nói như vậy, đúng đối tượng, điều kiện và mốc.',
            'chung' => 'Không cần căn cứ: câu dẫn, lời khuyên hoặc kiến thức phổ thông mà ai trong nghề cũng đồng ý, không trái dữ kiện.',
            'them' => 'Tự thêm: nêu một quy định, mức, mốc, tên, hậu quả hoặc lợi ích cụ thể mà dữ kiện không có.',
            'trai' => 'Trái: ngược dữ kiện, hoặc gán mức, điều kiện của việc này, nhóm này, hãng này cho việc khác hay thành mức chung.',
        ]];
    }
    $input = 'Chủ đề: ' . $call('focus_keyword', $id) . "\nDữ kiện:\n- " . implode("\n- ", $facts);
    $answers = [];
    foreach (array_chunk($questions, 40, true) as $part) { $answers += $judge->ask($partner, $input, $part); }
    $all = array_keys($lines);
    echo '##### ', basename($file, '.json'), ' (', count($questions), " câu, thiếu trả lời ", count(array_diff_key($questions, $answers)), ")\n";
    foreach (array_keys($run['bai']) as $step) {
        $sum = ['co' => 0.0, 'chung' => 0.0, 'them' => 0.0, 'trai' => 0.0];
        $n = 0;
        foreach ($all as $number => $line) {
            if (isset($lines[$line][$step], $answers["c{$number}"])) {
                $n++;
                foreach ($sum as $key => $unused) { $sum[$key] += (float) ($answers["c{$number}"]['probabilities'][$key] ?? 0); }
            }
        }
        printf("%-34s %3d câu: có căn cứ %.1f, chung %.1f, tự thêm %.1f, trái %.1f => lỗi %.1f%%\n", $step, $n, $sum['co'], $sum['chung'], $sum['them'], $sum['trai'], $n ? 100 * ($sum['them'] + $sum['trai']) / $n : 0);
    }
    foreach ($all as $number => $line) {
        $odds = $answers["c{$number}"]['probabilities'] ?? [];
        if (($odds['them'] ?? 0) + ($odds['trai'] ?? 0) >= 0.5 && isset($lines[$line][array_key_last($run['bai'])])) {
            printf("  [%s %.2f, từ bước %s] %s\n", ($odds['trai'] ?? 0) > ($odds['them'] ?? 0) ? 'TRÁI' : 'THÊM', max($odds['them'], $odds['trai']), array_key_first($lines[$line]), str_replace("\n", ' » ', mb_substr($line, 0, 330)));
        }
    }
}
