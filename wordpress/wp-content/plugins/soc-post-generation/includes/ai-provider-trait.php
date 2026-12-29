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

    /** @return array<string, string[]> Model đi kèm plugin, theo thứ tự dùng. */
    public static function defaultAiModels(): array
    {
        return [
            'gemini' => ['gemini-helium', 'gemini-4-hydrogen', 'gemini-3.8-flash', 'gemini-3.7-flash', 'gemini-3.6-flash', 'gemini-3.5-flash', 'gemini-3-flash-preview'],
            'lite' => ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite'],
            'agnes' => ['agnes-3.0-flash'],
            'gemini_image' => ['gemini-3.1-flash-lite-image'],
            'agnes_image' => ['agnes-image-2.5-flash'],
        ];
    }

    /** @return string[] Model đang dùng: danh sách cài trong Danh sách API, chưa cài thì theo mặc định. */
    public static function aiModels(string $group): array
    {
        $saved = get_option('pg_ai_models');
        $names = is_array($saved) && is_array($saved[$group] ?? null) ? array_values(array_filter($saved[$group], 'is_string')) : [];

        return $names ?: self::defaultAiModels()[$group];
    }

    /** Model viết chữ và vẽ hình mà Google và Agnes đang mở cho key trong Danh sách API. Rỗng khi không key nào trả lời. @return array{gemini: string[], agnes: string[]} */
    public function availableAiModels(): array
    {
        $ask = static function (string $url, array $headers): array {
            $response = wp_remote_get($url, ['timeout' => 15, 'headers' => $headers]);
            $data = (int) wp_remote_retrieve_response_code($response) === 200 ? json_decode(wp_remote_retrieve_body($response), true) : null;

            return is_array($data) ? $data : [];
        };
        $other_kind = '/video|audio|tts|transcribe|omni|veo|lyria|robotics|computer-use|embedding|gemma|antigravity|deep-research|live|customtools/i';
        $names = ['gemini' => [], 'agnes' => []];
        foreach (array_slice($this->spare_keys('models-list'), 0, 3) as $item) {
            foreach ($ask('https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000', ['x-goog-api-key' => $item['key']])['models'] ?? [] as $model) {
                if (in_array('generateContent', (array) ($model['supportedGenerationMethods'] ?? []), true)) {
                    $names['gemini'][] = (string) preg_replace('~^models/~', '', (string) ($model['name'] ?? ''));
                }
            }
            if ($names['gemini']) {
                break;
            }
        }
        $base = untrailingslashit((string) apply_filters('spg_agnes_api_url', 'https://apihub.agnes-ai.com/v1'));
        foreach (array_slice(self::agnesKeys(''), 0, 3) as $item) {
            $names['agnes'] = array_map(static fn($model): string => (string) ($model['id'] ?? ''), (array) ($ask("{$base}/models", ['Authorization' => 'Bearer ' . $item['key']])['data'] ?? []));
            if ($names['agnes']) {
                break;
            }
        }

        return array_map(static function (array $list) use ($other_kind): array {
            $list = array_values(array_unique(array_filter($list, static fn(string $name): bool => $name !== '' && !preg_match($other_kind, $name))));
            rsort($list, SORT_NATURAL);

            return $list;
        }, $names);
    }

    /** @return string[] */
    private static function agnesTextModels(): array
    {
        $models = self::aiModels('agnes');
        $first = (string) apply_filters('spg_agnes_text_model', $models[0]);

        return array_values(array_unique([$first, ...$models]));
    }

    /**
     * Mọi cấu hình đều chạy đủ các bước tra nguồn, soát, phản biện, chốt câu; lựa chọn "AI viết nội dung" chỉ quyết định AI nào làm:
     * - auto: Gemini viết, bản Lite làm việc phụ, model chấm của Gemini lọc; việc nào Gemini lỗi hoặc hết lượt thì Agnes làm.
     * - split: Gemini viết và lọc, Agnes làm việc phụ. Agnes chấm thay khi model chấm lỗi, nhưng không viết bài.
     * - gemini: mọi việc bằng Gemini.
     * - agnes: mọi việc bằng Agnes.
     */
    public static function usesFullFlow(int $partner_id): bool
    {
        return $partner_id > 0;
    }

    /** @return string auto, split, gemini hoặc agnes. Rỗng khi không có cấu hình. */
    public static function contentMode(int $partner_id): string
    {
        if ($partner_id <= 0) {
            return '';
        }
        $mode = trim((string) get_post_meta($partner_id, 'pg_ai_content', true));

        return in_array($mode, ['split', 'gemini', 'agnes'], true) ? $mode : 'auto';
    }

    /** Cấu hình "Chỉ Agnes": không việc nào của bài được gọi Gemini, kể cả chấm lọc và việc phụ. */
    private static function agnesOnly(int $partner_id): bool
    {
        return self::contentMode($partner_id) === 'agnes';
    }

    /** Cấu hình của việc đang làm, tìm theo bài hoặc cấu hình trong chuỗi hàm đang gọi. 0 nếu không rõ. */
    private function requestPartner(): int
    {
        foreach (debug_backtrace(0, 40) as $frame) {
            if (empty($frame['class']) || empty($frame['args']) || !method_exists($frame['class'], $frame['function'])) {
                continue;
            }
            $post_id = 0;
            foreach ((new ReflectionMethod($frame['class'], $frame['function']))->getParameters() as $index => $parameter) {
                $value = $frame['args'][$index] ?? null;
                if (!is_numeric($value) || (int) $value <= 0) {
                    continue;
                }
                if ($parameter->getName() === 'partner_id') {
                    return (int) $value;
                }
                if ($parameter->getName() === 'post_id') {
                    $post_id = (int) $value;
                }
            }
            if ($post_id > 0) {
                return (int) get_post_meta($post_id, 'pg_partner', true);
            }
        }

        return 0;
    }

    /** Nơi gọi quên đặt key: cấu hình "Chỉ Agnes" vẫn đi qua Agnes chứ không lấy key Gemini trong danh sách. */
    private function keepAgnesOnly(): void
    {
        if ($this->aiPartnerId === 0 && (string) $this->apiKey === '') {
            $partner_id = $this->requestPartner();
            if (self::agnesOnly($partner_id)) {
                $this->setProviderToken(self::$aiTokenPrefix . $partner_id . ':content');
            }
        }
    }

    /** Token của cấu hình, hoặc chuỗi rỗng nếu cấu hình chỉ dùng key Gemini như trước. */
    public static function providerToken(int $partner_id, string $role): string
    {
        // Chia việc theo bước: luôn đi qua chuỗi AI để bước sau không nối hội thoại của AI khác.
        if ($role !== 'image' && self::usesFullFlow($partner_id)) {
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
        $mode = $role === 'image' ? ($meta('pg_ai_image') ?: 'auto') : (self::contentMode($partner_id) ?: 'auto');
        // "assist" là việc phụ: phân tích, chấm, meta. Lượt sửa bài đầu tiên cũng là việc phụ. "content" là việc viết và lượt sửa cuối, chia việc thì hết lượt Gemini sẽ chờ chứ không giao cho Agnes.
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
        // Việc phụ: bản Lite lỗi thì tới Agnes, để dành lượt Gemini bản thường cho việc viết.
        $free = $role === 'content' ? [$gemini, ...$agnes] : [...$agnes, $gemini];

        // Việc phụ do bản Lite làm, mọi bản Lite hết lượt mới tới AI kế tiếp.
        $lite = in_array($mode, ['gemini', 'auto'], true) && $role === 'assist' ? [['type' => 'lite', 'key' => $gemini['key'], 'paid' => false]] : [];

        $chain = array_values(array_filter(
            [...$free, $gemini_paid, $agnes_paid],
            static fn(array $item): bool => ($mode === 'auto' || $mode === $item['type'])
                && ($item['key'] !== '' || ($item === $gemini && $use_gemini))
        ));

        // Chỉ Agnes, hoặc việc soát khi chia việc: Agnes tạm hết lượt thì chờ, không chuyển sang Gemini.
        return [...$lite, ...($chain ?: ($role !== 'image' && $mode === 'agnes' ? [] : [$gemini]))];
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

        // Google Search và đọc URL chỉ Gemini có; cấu hình "Chỉ Agnes" thì hỏi không kèm hai công cụ này.
        if ($role !== 'image' && self::agnesOnly($partner_id)) {
            if ($method === 'generate_content_AI') {
                unset($args[4]);
            } elseif ($method === 'generate_content_AI_v3') {
                $args[3] = false;
            }
        }
        $needs_gemini = ($method === 'generate_content_AI' && (!empty($args[4]['search']) || !empty($args[4]['url'])))
            || ($method === 'generate_content_AI_v3' && !empty($args[3]));
        if ($needs_gemini) {
            $chain = array_values(array_filter($chain, static fn(array $item): bool => $item['type'] === 'gemini'))
                ?: [['type' => 'gemini', 'key' => '', 'paid' => false]];
        }
        if (!in_array($method, ['generate_content_AI', 'generate_content_AI_v3'], true)) {
            $chain = array_values(array_filter($chain, static fn(array $item): bool => $item['type'] !== 'lite'));
        }

        // Mỗi lượt có thể do một AI khác trả lời nên không nối tiếp hội thoại cũ của Gemini.
        $interaction_index = ['generate_content_AI_v3' => 2, 'generate_content_image_AI_v3' => 3, 'generator_image_AI_raw_v3' => 3][$method] ?? null;
        if ($interaction_index !== null && isset($args[$interaction_index])) {
            $args[$interaction_index] = '';
        }

        $this->aiPartnerId = 0;
        $this->skipWeakestModel = $role === 'content' && self::usesFullFlow($partner_id);
        $result = null;
        try {
            foreach ($chain as $provider) {
                if ($provider['paid'] && !$this->reservePaidCall($partner_id)) {
                    error_log("SPG AI: cấu hình {$partner_id} đã hết giới hạn lượt gọi key trả phí hôm nay.");
                    $result ??= $this->providerError($method, 'paid_limit', 'Paid key daily limit reached');
                    continue;
                }

                $this->agnesKeyId = (int) ($provider['id'] ?? 0);
                $attempt = match ($provider['type']) {
                    'agnes' => $this->callAgnes($method, $args, $provider['key']),
                    'lite' => $this->callLite($method, $args, $provider['key']),
                    default => $this->callGeminiProvider($method, $args, $provider, $saved_model, $is_image || $needs_gemini),
                };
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
            $this->skipWeakestModel = false;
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

    /** Key Tavily đang bật trong Danh sách API, key ít dùng nhất đứng trước. @return array<int, array{id: int, key: string}> */
    private static function tavilyKeys(bool $ready_only): array
    {
        $ids = get_posts([
            'post_type' => 'gemini_api',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'no_found_rows' => true,
            'meta_query' => [['key' => 'pg_api_provider', 'value' => 'tavily']],
        ]);
        $now = gmdate('Y-m-d H:i:s');
        $keys = [];
        foreach ((array) $ids as $id) {
            $key = trim((string) get_post_meta((int) $id, 'pg_gemini_api_key', true));
            if ($key !== '' && (!$ready_only || (string) get_post_meta((int) $id, 'gemini_limit', true) <= $now)) {
                $keys[] = ['id' => (int) $id, 'key' => $key, 'used' => (int) get_post_meta((int) $id, 'pg_api_last_used', true)];
            }
        }
        usort($keys, static fn(array $a, array $b): int => [$a['used'], $a['id']] <=> [$b['used'], $b['id']]);

        return $keys;
    }

    public static function hasWebSearchKey(): bool
    {
        return self::tavilyKeys(false) !== [];
    }

    /**
     * Tìm trang web bằng Tavily (1 credit mỗi lượt), kèm nội dung chữ của từng trang.
     *
     * @param string[] $exclude Tên miền không lấy.
     * @param string[] $include Chỉ lấy trong các tên miền này, rỗng là mọi trang.
     * @return array<int, array<string, mixed>>|null null khi không key nào dùng được.
     */
    public function webSearch(string $query, array $exclude = [], array $include = [], bool $recent = false): ?array
    {
        $job = md5(self::searchBody($query, $exclude, $include, $recent));
        if (isset(self::$readySearches[$job])) {
            return self::$readySearches[$job];
        }
        foreach (self::tavilyKeys(true) as $item) {
            $response = wp_remote_post('https://api.tavily.com/search', [
                'timeout' => 45,
                'headers' => ['Authorization' => 'Bearer ' . $item['key'], 'Content-Type' => 'application/json'],
                'body' => self::searchBody($query, $exclude, $include, $recent),
            ]);
            $failed = is_wp_error($response);
            $status = $failed ? 0 : (int) wp_remote_retrieve_response_code($response);
            $body = $failed ? '' : (string) wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            $message = $failed ? $response->get_error_message() : (string) (is_array($data) && is_string($data['detail']['error'] ?? null) ? $data['detail']['error'] : '');
            $this->recordApiCall($item['id'], 'tavily-search', $status, (string) wp_json_encode(['message' => $message]), $item['key']);

            $wait = self::tavilyWait($status, $failed ? 0 : (int) wp_remote_retrieve_header($response, 'retry-after'));
            $this->agnesKeyId = $item['id'];
            $this->markAgnesKey($status, $wait, $message);
            $this->agnesKeyId = 0;
            if ($status === 200 && is_array($data)) {
                return array_values(array_filter((array) ($data['results'] ?? []), 'is_array'));
            }
            error_log("Tavily - key {$item['id']} - mã {$status}");
        }

        return null;
    }

    /**
     * Số giây key Tavily nghỉ. Gọi quá nhanh (429) thì theo Retry-After, không có thì một phút.
     * Hết credit (432, 433): Tavily cấp lại vào 0 giờ UTC ngày 1 hằng tháng. Vẫn thử lại mỗi ngày vì chủ key có thể nâng gói giữa tháng; lượt bị từ chối không mất credit.
     */
    private static function tavilyWait(int $status, int $retry_after): int
    {
        if ($status === 432 || $status === 433) {
            $reset = (new DateTime('first day of next month midnight', new DateTimeZone('UTC')))->getTimestamp() + 2 * MINUTE_IN_SECONDS;

            return min(DAY_IN_SECONDS, $reset - time());
        }

        return match (true) {
            $status === 429 => $retry_after > 0 ? min($retry_after, HOUR_IN_SECONDS) : MINUTE_IN_SECONDS,
            in_array($status, [401, 403], true) => DAY_IN_SECONDS,
            $status === 0 || $status >= 500 => 10,
            default => 0,
        };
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

    /**
     * Khung toạ độ: Gemini quen "box_2d" (y trước, x sau), Agnes trả đúng hơn hẳn với "bbox_2d" (x trước, y sau).
     * Nơi đọc kết quả phân biệt hai kiểu theo tên trường, vì một lượt gọi có thể chuyển từ AI này sang AI kia.
     */
    private static function agnesBoxPrompt(string $system): string
    {
        if (!str_contains($system, '[ymin, xmin, ymax, xmax]')) {
            return $system;
        }

        return strtr($system, [
            '[ymin, xmin, ymax, xmax]' => '[x1, y1, x2, y2]',
            'box_2d' => 'bbox_2d',
            'toạ độ từ 0 đến 1000.' => 'toạ độ chuẩn hóa 0-1000 theo từng chiều của ảnh.',
        ]);
    }

    private function callLite(string $method, array $args, string $key)
    {
        [$texts, $system] = self::textArguments($method, $args);
        $text = $this->askLite($texts, $system, $key, false); // Lite lỗi thì chuỗi AI tự thử AI kế tiếp.
        if ($text === '') {
            return $this->providerError($method, 'full_quota_limit', 'No Gemini Lite model available');
        }

        return $method === 'generate_content_AI' ? $text : ['id' => '', 'key' => '', 'model' => 'gemini-lite', 'text' => $text];
    }

    /** @return array{0: array, 1: string} Các đoạn prompt và chỉ dẫn hệ thống của hàm viết chữ. */
    private static function textArguments(string $method, array $args): array
    {
        return $method === 'generate_content_AI'
            ? [[...array_values((array) ($args[2] ?? [])), ...array_values((array) $args[0]), ...array_values((array) ($args[1] ?? []))], (string) ($args[3] ?? '')]
            : [(array) ($args[0] ?? []), (string) ($args[1] ?? '')];
    }

    private function callAgnes(string $method, array $args, string $key)
    {
        if ($method === 'generator_image_AI_raw' || $method === 'generator_image_AI_raw_v3') {
            return $this->agnesImage($key, (array) $args[0], (string) ($args[1] ?? ''), (string) ($args[2] ?? ''));
        }

        $image = [];
        switch ($method) {
            case 'generate_content_AI':
            case 'generate_content_AI_v3':
                [$texts, $system] = self::textArguments($method, $args);
                break;
            default: // generate_content_image_AI, generate_content_image_AI_v3
                $texts = (array) $args[0];
                $image = (array) ($args[1] ?? []);
                $system = self::agnesBoxPrompt((string) ($args[2] ?? ''));
        }

        $result = $this->agnesText($key, $texts, $system, $image);
        if (isset($result['error'])) {
            return $this->providerError($method, $result['error']['code'], $result['error']['message']);
        }

        return in_array($method, ['generate_content_AI', 'generate_content_image_AI'], true) ? $result['text'] : $result;
    }

    private function agnesText(string $key, array $texts, string $system, array $image = []): array
    {
        $content = implode("\n\n", array_filter(array_map('strval', $texts), static fn(string $text): bool => trim($text) !== ''));
        if (!empty($image['data'])) {
            $content = [
                ['type' => 'text', 'text' => $content],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:' . ($image['mimeType'] ?? 'image/jpeg') . ';base64,' . $image['data']]],
            ];
        }

        $result = [];
        foreach (self::agnesTextModels() as $model) {
            $result = $this->agnesAnswer($this->agnesRequest($key, 'chat/completions', $model, $this->agnesTextBody($model, $content, $system)), $model);
            if (!isset($result['error'])) {
                break;
            }
        }

        return $result;
    }

    /** @param string|array $content */
    private function agnesTextBody(string $model, $content, string $system): array
    {
        $messages = trim($system) !== '' ? [['role' => 'system', 'content' => $system]] : [];
        $messages[] = ['role' => 'user', 'content' => $content];

        return ['model' => $model, 'messages' => $messages, 'max_tokens' => 32768];
    }

    private function agnesAnswer(array $response, string $model): array
    {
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
        $extra = ['response_format' => 'b64_json'];
        if ($images) {
            $extra['image'] = $images;
        }

        $models = self::aiModels('agnes_image');
        $models = array_unique([(string) apply_filters('spg_agnes_image_model', $models[0]), ...$models]);
        $result = [];
        foreach ($models as $model) {
            $result = $this->agnesImageFrom($key, $model, [
                'model' => $model,
                'prompt' => implode("\n\n", $texts),
                'size' => $this->imageSize,
                'ratio' => in_array($ratio, ['1:1', '3:4', '4:3', '16:9', '9:16', '2:3', '3:2', '21:9'], true) ? $ratio : '16:9',
                'extra_body' => $extra,
            ]);
            if (!isset($result['error'])) {
                break;
            }
        }

        return $result;
    }

    private function agnesImageFrom(string $key, string $model, array $body): array
    {
        $response = $this->agnesRequest($key, 'images/generations', $model, $body);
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
        // Giãn nhịp theo từng key khi hỏi chữ. Tạo ảnh vẫn giãn chung cho mọi key.
        if (!$this->waitForGeminiRequestSlot('agnes-' . $model . ($path === 'chat/completions' ? '-' . md5($key) : ''))) {
            return ['error' => ['code' => 'rate_limiter_unavailable', 'message' => 'Unable to reserve an Agnes request slot']];
        }

        $payload = wp_json_encode($body);
        if ($payload === false) {
            return ['error' => ['code' => 'agnes_payload', 'message' => 'Unable to encode request payload']];
        }

        $base = untrailingslashit((string) apply_filters('spg_agnes_api_url', 'https://apihub.agnes-ai.com/v1'));
        $response = wp_remote_post("{$base}/{$path}", [
            'timeout' => max(1, self::allowed_seconds(240)),
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key],
            'body' => $payload,
        ]);
        if (is_wp_error($response)) {
            error_log("API Agnes error - model={$model} message=" . $response->get_error_message());
            set_transient($cooldown, 1, MINUTE_IN_SECONDS);
            $this->recordApiCall($this->agnesKeyId, $model, 0, $response->get_error_message(), $key);
            return ['error' => ['code' => 'agnes_connection', 'message' => $response->get_error_message()]];
        }

        return $this->agnesResult(
            $key,
            $model,
            (int) wp_remote_retrieve_response_code($response),
            wp_remote_retrieve_body($response),
            (int) wp_remote_retrieve_header($response, 'retry-after')
        );
    }

    /** Đọc trả lời của Agnes, ghi trạng thái key và cho key tạm nghỉ khi bị từ chối. */
    private function agnesResult(string $key, string $model, int $status, string $body, int $retry_after): array
    {
        $cooldown = 'spg_agnes_wait_' . md5($key . '|' . $model);
        $data = json_decode($body, true);
        if ($status === 200 && is_array($data) && empty($data['error'])) {
            error_log("API Agnes - model={$model} status=200");
            $this->markAgnesKey(200, 0, '');
            $this->recordApiCall($this->agnesKeyId, $model, 200, '', $key);
            return $data;
        }

        $error = is_array($data) ? ($data['error'] ?? $data['message'] ?? '') : '';
        $message = str_replace($key, '***', (string) (is_array($error) ? ($error['message'] ?? '') : $error)) ?: "HTTP {$status}";
        error_log("API Agnes error - model={$model} status={$status} message=" . mb_substr($message, 0, 300));

        // 429 = quá số lượt mỗi phút; 402 = hết credit, Agnes không công bố giờ cấp lại nên mỗi giờ thử một lần; 401/403 = key sai hoặc bị khoá. Gọi lại ngay cũng vô ích.
        // 408 và 5xx là lỗi tạm của máy chủ: nghỉ ngắn rồi thử lại.
        // Hết lượt miễn phí trong ngày thì key chỉ còn nhận một câu mỗi năm phút: cho nghỉ lâu để dồn việc sang key khác.
        $wait = $status === 408 || $status >= 500 ? 10 : ($status === 429 && self::agnesDayIsOver($message) ? max(20 * MINUTE_IN_SECONDS, min($retry_after, HOUR_IN_SECONDS)) : 0);
        $wait = $wait ?: ([429 => max(60, min($retry_after, HOUR_IN_SECONDS)), 401 => 600, 402 => HOUR_IN_SECONDS, 403 => 600][$status] ?? 0);
        if ($wait) {
            set_transient($cooldown, 1, $wait);
        }
        $this->markAgnesKey($status, $wait, $message);
        $this->recordApiCall($this->agnesKeyId, $model, $status, $message, $key);

        return ['error' => ['code' => "agnes_{$status}", 'message' => $message]];
    }

    /** Agnes báo key đã dùng hết lượt của ngày, khác với gửi quá nhanh. */
    private static function agnesDayIsOver(string $message): bool
    {
        return preg_match('/used up today|daily (?:quota|limit)|quota[^.]*(?:today|per day)/i', $message) === 1;
    }

    /**
     * Gửi nhiều câu hỏi độc lập cùng lúc tới AI làm việc phụ của cấu hình: Gemini Lite khi chọn "Chỉ Gemini" hoặc "Cả hai", còn lại là Agnes.
     * Chọn "Cả hai" thì câu Lite không trả lời được chuyển sang Agnes.
     *
     * @param array<string, string[]> $jobs Mỗi việc là các đoạn prompt.
     * @return array<string, string> Câu lỗi thì không có.
     */
    public function askAssistTogether(int $partner_id, array $jobs, string $system, callable $before_batch): array
    {
        $mode = self::contentMode($partner_id) ?: 'auto';
        if (in_array($mode, ['split', 'agnes'], true)) {
            return $this->askAgnesEach($partner_id, $jobs, $this->askAgnesTogether($partner_id, $jobs, $system, $before_batch), $system, $before_batch);
        }

        $answers = $this->askLiteTogether($jobs, $system, $before_batch, (int) apply_filters('spg_lite_parallel', 10, $partner_id), trim((string) get_post_meta($partner_id, 'pg_api_key_content', true)));
        $missing = $mode === 'auto' ? array_diff_key($jobs, $answers) : [];

        return $missing ? $answers + $this->askAgnesEach($partner_id, $missing, $this->askAgnesTogether($partner_id, $missing, $system, $before_batch), $system, $before_batch) : $answers;
    }

    /**
     * Việc nào chưa có câu trả lời sau lượt hỏi cùng lúc thì hỏi lần lượt. Hỏi cùng lúc có thể không chạy (đang tạm tắt, chỉ còn một key),
     * lúc đó trả về rỗng sẽ khiến trang vừa tìm được bị bỏ trắng. Hai câu liền không ai trả lời thì hết key, dừng.
     *
     * @param array<string, string[]> $jobs
     * @param array<string, string> $answers
     * @return array<string, string>
     */
    private function askAgnesEach(int $partner_id, array $jobs, array $answers, string $system, callable $before_batch): array
    {
        $fails = 0;
        foreach (array_diff_key($jobs, $answers) as $id => $texts) {
            $before_batch();
            $text = $this->askAgnes($partner_id, $texts, $system);
            if ($text !== '') {
                $answers[$id] = $text;
                $fails = 0;
            } elseif (++$fails >= 2) {
                break;
            }
        }

        return $answers;
    }

    /** Hỏi Agnes một câu, lần lượt từng key còn lượt rồi tới key trả phí. Chuỗi rỗng khi không key nào trả lời. */
    private function askAgnes(int $partner_id, array $texts, string $system): string
    {
        foreach (self::providerChain($partner_id, 'assist') as $provider) {
            if ($provider['type'] !== 'agnes' || ($provider['paid'] && !$this->reservePaidCall($partner_id))) {
                continue;
            }
            $this->agnesKeyId = (int) ($provider['id'] ?? 0);
            $result = $this->agnesText($provider['key'], $texts, $system);
            $this->agnesKeyId = 0;
            if (isset($result['text'])) {
                return $result['text'];
            }
        }

        return '';
    }

    /**
     * Agnes chấm thay model chấm của Gemini, trả đúng dạng của decide(): 'noul' là xác suất Có, 'probabilities' là xác suất từng lựa chọn.
     *
     * @return array<string, array<string, mixed>> Câu nào không chấm được thì không có.
     */
    private function agnesDecide(int $partner_id, string $input, array $questions): array
    {
        $system = 'Bạn là người chấm khách quan, đọc kỹ từng câu hỏi rồi chọn theo đúng mô tả của từng lựa chọn. Chỉ trả về JSON.';
        $jobs = [];
        $asked = [];
        foreach (array_chunk($questions, (int) apply_filters('spg_agnes_decide_size', 10, $partner_id), true) as $group) {
            $lines = [];
            $ids = [];
            foreach ($group as $id => $question) {
                $number = 'c' . (count($ids) + 1);
                $ids[$number] = (string) $id;
                $criteria = (array) ($question['criteria'] ?? []);
                $options = ($question['type'] ?? '') === 'noul'
                    ? ['co' => $criteria['true_description'] ?? 'Có.', 'khong' => $criteria['false_description'] ?? 'Không.']
                    : $criteria;
                $text = "### {$number}\n" . ($question['instructions'] ?? '') . "\nLựa chọn:";
                foreach ($options as $key => $description) {
                    $text .= "\n- {$key}: " . (is_scalar($description) ? $description : wp_json_encode($description, JSON_UNESCAPED_UNICODE));
                }
                $lines[] = $text;
            }
            $jobs[] = [
                "Tài liệu:\n{$input}",
                "Các câu cần chấm, mỗi câu độc lập với câu khác:\n\n" . implode("\n\n", $lines),
                'Với mỗi câu, cho điểm từ 0 đến 1 cho TẤT CẢ lựa chọn của câu đó, tổng bằng 1, theo mức chắc chắn của bạn. Phân vân thì chia điểm, không dồn hết cho một lựa chọn. '
                    . 'Trả về một đối tượng JSON, khoá là mã câu, giá trị là {"mã lựa chọn": điểm}. Ví dụ dạng: {"c1":{"a":0.8,"b":0.2}}. Phải đủ ' . count($ids) . ' câu, không giải thích.',
            ];
            $asked[] = $ids;
        }

        $texts = $this->askAgnesTogether($partner_id, $jobs, $system, static function (): void {});
        $answers = [];
        foreach ($jobs as $index => $job) {
            $scored = self::readAgnesScores($texts[$index] ?? '', $asked[$index], $questions);
            if (!$scored) {
                $scored = self::readAgnesScores($this->askAgnes($partner_id, $job, $system), $asked[$index], $questions);
            }
            $answers += $scored;
        }

        return $answers;
    }

    /** @param array<string, string> $ids Mã câu gửi cho Agnes => mã câu của nơi gọi. */
    private static function readAgnesScores(string $text, array $ids, array $questions): array
    {
        $data = preg_match('/\{.*\}/s', $text, $found) ? json_decode($found[0], true) : null;
        $answers = [];
        foreach (is_array($data) ? $ids : [] as $number => $id) {
            $yes_no = ($questions[$id]['type'] ?? '') === 'noul';
            $options = $yes_no ? ['co', 'khong'] : array_map('strval', array_keys((array) ($questions[$id]['criteria'] ?? [])));
            $scores = [];
            foreach ($options as $key) {
                $score = is_array($data[$number] ?? null) ? ($data[$number][$key] ?? 0) : 0;
                $scores[$key] = is_numeric($score) ? max(0.0, (float) $score) : 0.0;
            }
            $total = array_sum($scores);
            if ($total <= 0) {
                continue;
            }
            $scores = array_map(static fn(float $score): float => $score / $total, $scores);
            arsort($scores);
            $answers[$id] = $yes_no
                ? ['type' => 'noul', 'noul' => $scores['co']]
                : ['type' => 'choice', 'choice' => (string) array_key_first($scores), 'probabilities' => $scores];
        }

        return $answers;
    }

    /**
     * Gửi nhiều câu hỏi độc lập tới Agnes cùng lúc, mỗi key free một câu trong một nhóm.
     * Câu nào lỗi thì không có trong kết quả để nơi gọi tự hỏi lại lần lượt. Không dùng key trả phí.
     *
     * @param array<string, string[]> $jobs Mỗi việc là các đoạn prompt.
     * @param callable $before_batch Gọi trước mỗi nhóm, để làm mới mốc thời gian của bài.
     * @return array<string, string>
     */
    private function askAgnesTogether(int $partner_id, array $jobs, string $system, callable $before_batch): array
    {
        $size = (int) apply_filters('spg_agnes_parallel', 5, $partner_id);
        if ($size < 2 || count($jobs) < 2 || get_transient('spg_agnes_parallel_off')) {
            return [];
        }

        $model = self::agnesTextModels()[0];
        $url = untrailingslashit((string) apply_filters('spg_agnes_api_url', 'https://apihub.agnes-ai.com/v1')) . '/chat/completions';
        $answers = [];
        while ($jobs) {
            $keys = array_filter(
                self::agnesKeys(trim((string) get_post_meta($partner_id, 'pg_api_key_agnes', true))),
                static fn(array $item): bool => !get_transient('spg_agnes_wait_' . md5($item['key'] . '|' . $model))
            );
            $keys = array_slice(array_values($keys), 0, $size);
            if (count($keys) < 2) {
                break;
            }

            $before_batch();
            $batch = array_slice($jobs, 0, count($keys), true);
            $jobs = array_diff_key($jobs, $batch);
            $requests = [];
            $used = [];
            foreach ($batch as $id => $texts) {
                $item = $keys[count($used)];
                $body = wp_json_encode($this->agnesTextBody($model, implode("\n\n", $texts), $system));
                if ($body === false || !$this->waitForGeminiRequestSlot('agnes-' . $model . '-' . md5($item['key']))) {
                    continue;
                }
                $used[$id] = $item;
                $requests[$id] = [
                    'url' => $url,
                    'type' => 'POST',
                    'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $item['key']],
                    'data' => $body,
                ];
            }
            if (!$requests) {
                break;
            }

            $responses = \WpOrg\Requests\Requests::request_multiple($requests, [
                'timeout' => 90,
                'connect_timeout' => 15,
                'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
            ]);
            $rejected = false;
            foreach ($used as $id => $item) {
                $response = $responses[$id] ?? null;
                if (!$response instanceof \WpOrg\Requests\Response) {
                    $message = $response instanceof Throwable ? $response->getMessage() : 'No response';
                    error_log("API Agnes error - model={$model} message=" . str_replace($item['key'], '***', $message));
                    continue;
                }
                $this->agnesKeyId = $item['id'];
                $result = $this->agnesAnswer($this->agnesResult($item['key'], $model, (int) $response->status_code, (string) $response->body, (int) $response->headers['retry-after']), $model);
                $this->agnesKeyId = 0;
                if (isset($result['text'])) {
                    $answers[$id] = $result['text'];
                }
                if (($result['error']['code'] ?? '') === 'agnes_429') {
                    // Một key hết lượt trong ngày thì chuyển câu đó sang key khác, các key còn lại vẫn hỏi cùng lúc được.
                    if (self::agnesDayIsOver((string) ($result['error']['message'] ?? ''))) {
                        $jobs[$id] = $batch[$id];
                    } else {
                        $rejected = true;
                    }
                }
            }
            if ($rejected) {
                // Agnes chê gửi quá nhanh: quay về hỏi lần lượt trong 10 phút.
                set_transient('spg_agnes_parallel_off', 1, 10 * MINUTE_IN_SECONDS);
                break;
            }
        }

        return $answers;
    }

    /** Kết quả tìm đã lấy trước bằng lượt chạy cùng lúc. @var array<string, array> */
    private static array $readySearches = [];

    private static function searchBody(string $query, array $exclude, array $include, bool $recent): string
    {
        return (string) wp_json_encode(($include ? ['include_domains' => array_slice(array_values($include), 0, 300)] : []) + ($recent ? ['time_range' => 'year'] : []) + [
            'query' => mb_substr($query, 0, 380),
            'search_depth' => 'basic',
            'max_results' => 10,
            'include_raw_content' => 'text',
            'country' => 'vietnam',
            'exclude_domains' => array_values(array_filter($exclude)),
        ]);
    }

    /**
     * Gửi nhiều câu tìm cùng lúc. webSearch() gọi sau với đúng tham số đó thì lấy kết quả sẵn; câu lỗi thì webSearch() tự tìm lại như thường.
     *
     * @param array<int, array{0: string, 1: array, 2: array, 3: bool}> $jobs
     */
    public function prepareSearches(array $jobs): void
    {
        $item = self::tavilyKeys(true)[0] ?? null;
        $requests = [];
        foreach ($jobs as $job) {
            $body = self::searchBody(...$job);
            if (!isset(self::$readySearches[md5($body)])) {
                $requests[md5($body)] = ['url' => 'https://api.tavily.com/search', 'type' => 'POST', 'headers' => ['Authorization' => 'Bearer ' . ($item['key'] ?? ''), 'Content-Type' => 'application/json'], 'data' => $body];
            }
        }
        if (!$item || count($requests) < 2) {
            return;
        }
        try {
            // Mỗi lượt tối đa sáu câu để không chạm giới hạn của dịch vụ.
            foreach (array_chunk($requests, 6, true) as $group) {
                foreach (\WpOrg\Requests\Requests::request_multiple($group, ['timeout' => 45, 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt']) as $id => $response) {
                    $status = $response instanceof \WpOrg\Requests\Response ? (int) $response->status_code : 0;
                    $data = $status === 200 ? json_decode((string) $response->body, true) : null;
                    if (is_array($data)) {
                        $this->recordApiCall($item['id'], 'tavily-search', $status, (string) wp_json_encode(['message' => '']), $item['key']);
                        self::$readySearches[$id] = array_values(array_filter((array) ($data['results'] ?? []), 'is_array'));
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Tavily - tìm cùng lúc: ' . $e->getMessage());
        }
    }
}
