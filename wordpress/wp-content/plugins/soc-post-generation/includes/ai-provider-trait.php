<?php

/**
 * Chọn AI cho từng lần gọi: Gemini và Agnes, key free trước, key trả phí sau.
 * Key Agnes free gồm key riêng của cấu hình rồi tới các key Agnes trong Danh sách API: key hết credit
 * hoặc bị từ chối thì tạm nghỉ và chuyển sang key kế tiếp, giống vòng lặp key Gemini.
 *
 * Cấu hình chỉ truyền một token dạng "spg-ai:{id cấu hình}:{content|image}". Key thật được đọc
 * từ meta ngay lúc gọi nên không bao giờ bị lưu vào bài viết hay ghi log.
 */
trait SOCAiProviderTrait
{
    private static string $aiTokenPrefix = 'spg-ai:';
    private int $aiPartnerId = 0;
    private string $aiRole = '';
    /** Bài trong Danh sách API của key Agnes đang gọi, 0 nếu là key riêng của cấu hình. */
    private int $agnesKeyId = 0;

    /** Token của cấu hình, hoặc chuỗi rỗng nếu cấu hình chỉ dùng key Gemini như trước. */
    public static function providerToken(int $partner_id, string $role): string
    {
        // Chia việc theo bước: luôn đi qua chuỗi AI để bước sau không nối hội thoại của AI khác.
        if ($role !== 'image' && get_post_meta($partner_id, 'pg_ai_content', true) === 'split') {
            return self::$aiTokenPrefix . $partner_id . ':' . $role;
        }
        foreach (self::providerChain($partner_id, $role) as $provider) {
            if ($provider['type'] === 'agnes' || $provider['paid']) {
                return self::$aiTokenPrefix . $partner_id . ':' . $role;
            }
        }

        return '';
    }

    /** @return array<int, array{type: string, key: string, paid: bool}> Thứ tự thử. Key Gemini rỗng = lấy từ danh sách Gemini API. */
    private static function providerChain(int $partner_id, string $role): array
    {
        $meta = static fn(string $key): string => trim((string) get_post_meta($partner_id, $key, true));
        $mode = $meta($role === 'image' ? 'pg_ai_image' : 'pg_ai_content') ?: 'auto';
        // "assist" là việc phụ: phân tích, chấm, meta. "content" là việc viết và sửa bài, hết lượt Gemini thì chờ chứ không giao cho Agnes.
        $split = $mode === 'split';
        if ($split) {
            $mode = $role === 'assist' ? 'agnes' : 'gemini';
        }

        $gemini = ['type' => 'gemini', 'key' => $meta($role === 'image' ? 'pg_api_key_image' : 'pg_api_key_content'), 'paid' => false];
        $gemini_paid = ['type' => 'gemini', 'key' => $meta('pg_api_key_gemini_paid'), 'paid' => true];
        $agnes = array_map(
            static fn(array $item): array => ['type' => 'agnes', 'key' => $item['key'], 'paid' => false, 'id' => $item['id']],
            self::agnesKeys($meta('pg_api_key_agnes'))
        );
        $agnes_paid = ['type' => 'agnes', 'key' => $meta('pg_api_key_agnes_paid'), 'paid' => true];

        // Gemini không tạo ảnh miễn phí: đã có key trả phí thì không gọi thử key free trong danh sách chung.
        $use_gemini = $role !== 'image' || $gemini['key'] !== '' || $gemini_paid['key'] === '';
        $free = $role === 'image' ? [...$agnes, $gemini] : [$gemini, ...$agnes];

        $chain = array_values(array_filter(
            [...$free, $gemini_paid, $agnes_paid],
            static fn(array $item): bool => ($mode === 'auto' || $mode === $item['type'])
                && ($item['key'] !== '' || ($item === $gemini && $use_gemini))
        ));

        // Chọn Agnes nhưng chưa nhập key Agnes: vẫn chạy bằng Gemini như trước.
        // Riêng khi chia việc, Agnes tạm hết lượt thì chờ, không dồn việc soát sang Gemini.
        return $chain ?: ($split && $role === 'assist' ? [] : [$gemini]);
    }

    private function setProviderToken(string $key): bool
    {
        $this->aiPartnerId = 0;
        $this->aiRole = '';
        if (strpos($key, self::$aiTokenPrefix) !== 0) {
            return false;
        }

        [, $partner_id, $role] = explode(':', $key) + ['', '0', 'content'];
        $this->aiPartnerId = (int) $partner_id;
        $this->aiRole = $role;

        return true;
    }

    private function hasProviderChain(): bool
    {
        return $this->aiPartnerId > 0;
    }

    /** Thử lần lượt từng AI tới khi có kết quả. Giữ nguyên kiểu trả về của hàm được gọi. */
    private function runProviderChain(string $method, array $args)
    {
        $partner_id = $this->aiPartnerId;
        $role = $this->aiRole;
        $saved_model = $this->default_model;
        $chain = self::providerChain($partner_id, $role);
        $is_image = in_array($method, ['generator_image_AI_raw', 'generator_image_AI_raw_v3'], true);

        // Google Search và đọc URL chỉ Gemini có.
        $needs_gemini = ($method === 'generate_content_AI' && (!empty($args[4]['search']) || !empty($args[4]['url'])))
            || ($method === 'generate_content_AI_v3' && !empty($args[3]));
        if ($needs_gemini) {
            $chain = array_values(array_filter($chain, static fn(array $item): bool => $item['type'] === 'gemini'))
                ?: [['type' => 'gemini', 'key' => '', 'paid' => false]];
        }

        // Mỗi lượt có thể do một AI khác trả lời nên không nối tiếp hội thoại cũ của Gemini.
        $interaction_index = ['generate_content_AI_v3' => 2, 'generate_content_image_AI_v3' => 3, 'generator_image_AI_raw_v3' => 3][$method] ?? null;
        if ($interaction_index !== null && isset($args[$interaction_index])) {
            $args[$interaction_index] = '';
        }

        $this->aiPartnerId = 0;
        $result = null;
        try {
            foreach ($chain as $provider) {
                if ($provider['paid'] && !$this->reservePaidCall($partner_id)) {
                    error_log("SPG AI: cấu hình {$partner_id} đã hết giới hạn lượt gọi key trả phí hôm nay.");
                    $result ??= $this->providerError($method, 'paid_limit', 'Paid key daily limit reached');
                    continue;
                }

                $this->agnesKeyId = (int) ($provider['id'] ?? 0);
                $attempt = $provider['type'] === 'agnes'
                    ? $this->callAgnes($method, $args, $provider['key'])
                    : $this->callGeminiProvider($method, $args, $provider, $saved_model, $is_image || $needs_gemini);
                $this->agnesKeyId = 0;
                if ($this->isProviderSuccess($attempt)) {
                    if (is_array($attempt) && isset($attempt['text'])) {
                        $attempt['key'] = '';
                        $attempt['id'] = '';
                    }
                    return $attempt;
                }

                $result = $attempt;
                error_log(sprintf('SPG AI: %s%s không trả kết quả cho %s, chuyển sang lựa chọn tiếp theo nếu có.', $provider['type'], $provider['paid'] ? ' (trả phí)' : '', $method));
            }
        } finally {
            $this->aiPartnerId = $partner_id;
            $this->aiRole = $role;
            $this->agnesKeyId = 0;
            $this->default_model = $saved_model;
            $this->apiKey = '';
            $this->apiKeyID = 0;
        }

        return $result ?? $this->providerError($method, 'full_quota_limit', 'No AI key available');
    }

    /** Các key tạo ảnh có thể chọn khi test. Key trả phí chỉ chạy khi được chọn đích danh. */
    private static function imageTestKeys(int $partner_id): array
    {
        $meta = static fn(string $key): string => trim((string) get_post_meta($partner_id, $key, true));
        $keys = [
            'agnes' => [__('Agnes free (key cấu hình và Danh sách API)', 'spg'), ['type' => 'agnes', 'key' => $meta('pg_api_key_agnes'), 'paid' => false, 'pool' => true]],
            'gemini' => [__('Gemini (key tạo ảnh hoặc danh sách Gemini API)', 'spg'), ['type' => 'gemini', 'key' => $meta('pg_api_key_image'), 'paid' => false]],
            'gemini_paid' => [__('Gemini trả phí', 'spg'), ['type' => 'gemini', 'key' => $meta('pg_api_key_gemini_paid'), 'paid' => true]],
            'agnes_paid' => [__('Agnes trả phí', 'spg'), ['type' => 'agnes', 'key' => $meta('pg_api_key_agnes_paid'), 'paid' => true]],
        ];

        $has_pool = (bool) self::agnesKeys('');

        return array_filter($keys, static fn(array $item, string $id): bool => $id === 'gemini' || $item[1]['key'] !== '' || ($id === 'agnes' && $has_pool), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, string> */
    public static function imageTestProviders(int $partner_id): array
    {
        return array_map(static fn(array $item): string => $item[0], self::imageTestKeys($partner_id));
    }

    /** Tạo một ảnh bằng đúng key được chọn, không chuyển sang key khác. Trả về ['mimeType', 'data'] hoặc ['error']. */
    public function testImage(int $partner_id, string $choice, array $prompts, string $ratio, string $system): array
    {
        $provider = self::imageTestKeys($partner_id)[$choice][1] ?? null;
        if (!$provider) {
            return ['error' => ['code' => 'no_key', 'message' => __('Cấu hình chưa có key cho AI này.', 'spg')]];
        }
        if ($provider['paid'] && !$this->reservePaidCall($partner_id)) {
            return ['error' => ['code' => 'paid_limit', 'message' => __('Đã hết giới hạn lượt gọi key trả phí hôm nay.', 'spg')]];
        }

        $args = [$prompts, $ratio, $system];
        if (!empty($provider['pool'])) {
            // Agnes free: thử lần lượt key cấu hình rồi các key trong Danh sách API.
            $result = ['error' => ['code' => 'agnes_cooldown', 'message' => '']];
            foreach (self::agnesKeys($provider['key']) as $item) {
                $this->agnesKeyId = $item['id'];
                $result = $this->callAgnes('generator_image_AI_raw_v3', $args, $item['key']);
                $this->agnesKeyId = 0;
                if ($this->isProviderSuccess($result)) {
                    return $result[0];
                }
                $result['error']['message'] = str_replace($item['key'], '***', (string) ($result['error']['message'] ?? ''));
            }
        } else {
            $result = $provider['type'] === 'agnes'
                ? $this->callAgnes('generator_image_AI_raw_v3', $args, $provider['key'])
                : $this->callGeminiProvider('generator_image_AI_raw_v3', $args, $provider, '', true);
        }
        if ($this->isProviderSuccess($result)) {
            return $result[0];
        }

        $code = (string) ($result['error']['code'] ?? '');
        $message = [
            'agnes_cooldown' => __('Key Agnes vừa bị từ chối hoặc hết lượt nên đang tạm nghỉ. Hãy thử lại sau 1 đến 10 phút.', 'spg'),
            'api_not_available' => __('Chưa có key Gemini nào dùng được.', 'spg'),
        ][$code] ?? (string) ($result['error']['message'] ?? '');
        if ($provider['key'] !== '') {
            $message = str_replace($provider['key'], '***', $message);
        }

        return ['error' => ['code' => $code ?: 'no_image', 'message' => $message ?: __('AI không trả về ảnh. Hãy thử đổi prompt.', 'spg')]];
    }

    private function callGeminiProvider(string $method, array $args, array $provider, string $model, bool $fixed_model)
    {
        $this->apiKey = $provider['key'];
        $this->apiKeyID = 0;
        $this->default_model = $model;

        // Mỗi model free có hạn mức riêng: chọn model còn lượt, hết sạch thì bỏ qua key này.
        if ($provider['key'] !== '' && !$fixed_model) {
            $this->default_model = $this->checkModel($provider['key'], $model);
            if ($this->default_model === '') {
                return $this->providerError($method, 'full_quota_limit', 'No Gemini model available');
            }
        }

        return $this->{$method}(...$args);
    }

    private function isProviderSuccess($result): bool
    {
        if (is_string($result)) {
            return trim($result) !== '' && $result !== 'No response returned!';
        }
        if (!is_array($result) || !$result || isset($result['error'])) {
            return false;
        }

        return array_key_exists('text', $result) ? trim((string) $result['text']) !== '' : !empty($result[0]['data']);
    }

    private function providerError(string $method, string $code, string $message)
    {
        return in_array($method, ['generate_content_AI', 'generate_content_image_AI'], true)
            ? 'No response returned!'
            : ['error' => ['code' => $code, 'message' => $message]];
    }

    /** Một bước lỗi được chạy lại liên tục, nên key trả phí cần có trần số lượt mỗi ngày. */
    private function reservePaidCall(int $partner_id): bool
    {
        $limit = metadata_exists('post', $partner_id, 'pg_paid_daily_limit')
            ? (int) get_post_meta($partner_id, 'pg_paid_daily_limit', true)
            : 200;
        if ($limit <= 0) {
            return true;
        }

        $key = "spg_paid_{$partner_id}_" . wp_date('Ymd');
        $used = (int) get_transient($key);
        if ($used >= $limit) {
            return false;
        }
        set_transient($key, $used + 1, 2 * DAY_IN_SECONDS);

        return true;
    }

    // ─── Agnes AI ──────────────────────────────────────────────────────────────

    /**
     * Key Agnes free theo thứ tự thử: key riêng của cấu hình, rồi các key Agnes đang sẵn sàng trong
     * Danh sách API, key dùng lâu nhất chưa tới lượt được thử trước để chia đều lượt gọi.
     *
     * @return array<int, array{key: string, id: int}>
     */
    private static function agnesKeys(string $own): array
    {
        $keys = $own !== '' ? [['key' => $own, 'id' => 0]] : [];
        $ids = get_posts([
            'post_type' => 'gemini_api',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'no_found_rows' => true,
            'meta_query' => [['key' => 'pg_api_provider', 'value' => 'agnes']],
        ]);

        $now = gmdate('Y-m-d H:i:s');
        $ready = [];
        foreach ((array) $ids as $id) {
            $key = trim((string) get_post_meta((int) $id, 'pg_gemini_api_key', true));
            if ($key === '' || $key === $own || (string) get_post_meta((int) $id, 'gemini_limit', true) > $now) {
                continue;
            }
            $ready[] = ['key' => $key, 'id' => (int) $id, 'used' => (int) get_post_meta((int) $id, 'pg_api_last_used', true)];
        }
        usort($ready, static fn(array $a, array $b): int => [$a['used'], $a['id']] <=> [$b['used'], $b['id']]);
        foreach ($ready as $item) {
            $keys[] = ['key' => $item['key'], 'id' => $item['id']];
        }

        return $keys;
    }

    /** Ghi trạng thái của key trong Danh sách API: thành công, tạm nghỉ, hoặc lỗi xác thực (đủ 6 lần thì tự tắt). */
    private function markAgnesKey(int $status, int $wait, string $message): void
    {
        $id = $this->agnesKeyId;
        if ($id <= 0) {
            return;
        }
        if ($status === 200) {
            update_post_meta($id, 'pg_api_last_used', time());
            delete_post_meta($id, 'error_log');
            return;
        }
        if ($wait > 0) {
            update_post_meta($id, 'gemini_limit', gmdate('Y-m-d H:i:s', time() + $wait));
        }
        if (in_array($status, [401, 403], true)) {
            $logs = get_post_meta($id, 'error_log', true);
            $logs = is_array($logs) ? $logs : [];
            $logs[] = ['time' => current_time('mysql'), 'status' => $status, 'message' => mb_substr($message, 0, 200)];
            update_post_meta($id, 'error_log', array_slice($logs, -10));
        }
    }

    private function callAgnes(string $method, array $args, string $key)
    {
        if ($method === 'generator_image_AI_raw' || $method === 'generator_image_AI_raw_v3') {
            return $this->agnesImage($key, (array) $args[0], (string) ($args[1] ?? ''), (string) ($args[2] ?? ''));
        }

        $image = [];
        switch ($method) {
            case 'generate_content_AI':
                $texts = [...array_values((array) ($args[2] ?? [])), ...array_values((array) $args[0]), ...array_values((array) ($args[1] ?? []))];
                $system = (string) ($args[3] ?? '');
                break;
            case 'generate_content_AI_v3':
                $texts = (array) ($args[0] ?? []);
                $system = (string) ($args[1] ?? '');
                break;
            default: // generate_content_image_AI, generate_content_image_AI_v3
                $texts = (array) $args[0];
                $image = (array) ($args[1] ?? []);
                $system = (string) ($args[2] ?? '');
        }

        $result = $this->agnesText($key, $texts, $system, $image);
        if (isset($result['error'])) {
            return $this->providerError($method, $result['error']['code'], $result['error']['message']);
        }

        return in_array($method, ['generate_content_AI', 'generate_content_image_AI'], true) ? $result['text'] : $result;
    }

    private function agnesText(string $key, array $texts, string $system, array $image = []): array
    {
        $model = (string) apply_filters('spg_agnes_text_model', 'agnes-3.0-flash');
        $content = implode("\n\n", array_filter(array_map('strval', $texts), static fn(string $text): bool => trim($text) !== ''));
        if (!empty($image['data'])) {
            $content = [
                ['type' => 'text', 'text' => $content],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:' . ($image['mimeType'] ?? 'image/jpeg') . ';base64,' . $image['data']]],
            ];
        }

        $messages = trim($system) !== '' ? [['role' => 'system', 'content' => $system]] : [];
        $messages[] = ['role' => 'user', 'content' => $content];

        $response = $this->agnesRequest($key, 'chat/completions', $model, [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => 32768,
        ]);
        if (isset($response['error'])) {
            return $response;
        }

        $choice = $response['choices'][0] ?? [];
        $text = $choice['message']['content'] ?? '';
        $text = is_string($text) ? trim(preg_replace('#^\s*<think>.*?</think>#s', '', $text) ?? $text) : '';
        if ($text === '' || ($choice['finish_reason'] ?? '') === 'length') {
            return ['error' => ['code' => 'agnes_incomplete', 'message' => 'Agnes returned an empty or truncated answer']];
        }

        return ['id' => '', 'key' => '', 'model' => $model, 'text' => $text];
    }

    /** @return array Danh sách ['mimeType', 'data'] như Gemini, hoặc ['error' => ...]. */
    private function agnesImage(string $key, array $prompts, string $ratio, string $system): array
    {
        $texts = trim($system) !== '' ? [trim($system)] : [];
        $images = [];
        foreach ($prompts as $part) {
            $data = $part['data'] ?? $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? '';
            if ($data) {
                $mime = $part['mime_type'] ?? $part['inlineData']['mimeType'] ?? $part['inline_data']['mime_type'] ?? 'image/jpeg';
                $images[] = "data:{$mime};base64,{$data}";
            } elseif (isset($part['text']) && trim((string) $part['text']) !== '') {
                $texts[] = trim((string) $part['text']);
            }
        }

        $ratio = ['5:4' => '4:3', '4:5' => '3:4'][$ratio] ?? $ratio;
        $model = (string) apply_filters('spg_agnes_image_model', 'agnes-image-2.5-flash');
        $extra = ['response_format' => 'b64_json'];
        if ($images) {
            $extra['image'] = $images;
        }

        $response = $this->agnesRequest($key, 'images/generations', $model, [
            'model' => $model,
            'prompt' => implode("\n\n", $texts),
            'size' => $this->imageSize,
            'ratio' => in_array($ratio, ['1:1', '3:4', '4:3', '16:9', '9:16', '2:3', '3:2', '21:9'], true) ? $ratio : '16:9',
            'extra_body' => $extra,
        ]);
        if (isset($response['error'])) {
            return $response;
        }

        $item = $response['data'][0] ?? [];
        $binary = '';
        if (!empty($item['b64_json'])) {
            $binary = (string) base64_decode(preg_replace('#^data:[^,]*,#', '', (string) $item['b64_json']), true);
        } elseif (!empty($item['url'])) {
            $file = wp_safe_remote_get((string) $item['url'], ['timeout' => 60, 'limit_response_size' => 30 * MB_IN_BYTES]);
            $binary = (int) wp_remote_retrieve_response_code($file) === 200 ? wp_remote_retrieve_body($file) : '';
        }

        $mime = $binary !== '' ? (string) (@getimagesizefromstring($binary)['mime'] ?? '') : '';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return ['error' => ['code' => 'agnes_no_image', 'message' => 'Agnes returned no usable image']];
        }

        return [['mimeType' => $mime, 'data' => base64_encode($binary)]];
    }

    private function agnesRequest(string $key, string $path, string $model, array $body): array
    {
        $cooldown = 'spg_agnes_wait_' . md5($key . '|' . $model);
        if (get_transient($cooldown)) {
            return ['error' => ['code' => 'agnes_cooldown', 'message' => 'Agnes key is cooling down']];
        }
        if (!$this->waitForGeminiRequestSlot('agnes-' . $model)) {
            return ['error' => ['code' => 'rate_limiter_unavailable', 'message' => 'Unable to reserve an Agnes request slot']];
        }

        $payload = wp_json_encode($body);
        if ($payload === false) {
            return ['error' => ['code' => 'agnes_payload', 'message' => 'Unable to encode request payload']];
        }

        $base = untrailingslashit((string) apply_filters('spg_agnes_api_url', 'https://apihub.agnes-ai.com/v1'));
        $response = wp_remote_post("{$base}/{$path}", [
            'timeout' => 240,
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key],
            'body' => $payload,
        ]);
        if (is_wp_error($response)) {
            error_log("API Agnes error - model={$model} message=" . $response->get_error_message());
            set_transient($cooldown, 1, MINUTE_IN_SECONDS);
            $this->recordApiCall($this->agnesKeyId, $model, 0, $response->get_error_message(), $key);
            return ['error' => ['code' => 'agnes_connection', 'message' => $response->get_error_message()]];
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($status === 200 && is_array($data) && empty($data['error'])) {
            error_log("API Agnes - model={$model} status=200");
            $this->markAgnesKey(200, 0, '');
            $this->recordApiCall($this->agnesKeyId, $model, 200, '', $key);
            return $data;
        }

        $error = is_array($data) ? ($data['error'] ?? $data['message'] ?? '') : '';
        $message = str_replace($key, '***', (string) (is_array($error) ? ($error['message'] ?? '') : $error)) ?: "HTTP {$status}";
        error_log("API Agnes error - model={$model} status={$status} message=" . mb_substr($message, 0, 300));

        // 429 = quá nhanh; 402 = hết credit; 401/403 = key sai hoặc bị khoá. Gọi lại ngay cũng vô ích.
        $retry_after = (int) wp_remote_retrieve_header($response, 'retry-after');
        $wait = [429 => max(60, min($retry_after, HOUR_IN_SECONDS)), 401 => 600, 402 => HOUR_IN_SECONDS, 403 => 600][$status] ?? 0;
        if ($wait) {
            set_transient($cooldown, 1, $wait);
        }
        $this->markAgnesKey($status, $wait, $message);
        $this->recordApiCall($this->agnesKeyId, $model, $status, $message, $key);

        return ['error' => ['code' => "agnes_{$status}", 'message' => $message]];
    }
}
