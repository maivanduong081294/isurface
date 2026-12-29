<?php
trait SOCGeminiTrait
{
    public $apiKey;
    public $getAPI;
    public $apiKeyID = 0;
    /** Thời gian chờ mặc định của lượt gọi kế tiếp, tính bằng giây. */
    private int $requestTimeout = 600;

    /** Bật khi lượt gọi được phép đổi key: quá $hedgeAfter giây chưa có trả lời thì hỏi thêm key khác song song. */
    private bool $hedge = false;

    /** Ba phần tư lượt gọi thành công xong trước mốc này (đo trên 375 lượt); chậm hơn thường là bị kẹt tới lúc quá giờ. */
    private static int $hedgeAfter = 130;

    /** Key gọi song song báo model quá tải: chỉ chờ lượt đầu thêm chừng này giây rồi chuyển sang model khác. */
    private static int $hedgeGrace = 20;

    /** Lượt gọi còn được thử lại bằng model khác. Lượt cuối thì phải chờ đủ, không bỏ giữa chừng. */
    private bool $hedgeCut = false;

    /** Hạn chót chung cho mọi lượt gọi bên trong within(); 0 là không giới hạn. */
    private static float $deadline = 0.0;

    /**
     * Chạy một việc không bắt buộc trong thời gian cho phép, tính cả đổi key, đổi model. Hết giờ thì mọi lượt gọi trả lỗi ngay.
     *
     * @return mixed Kết quả của $ask.
     */
    public static function within(int $seconds, callable $ask)
    {
        $before = self::$deadline;
        $end = microtime(true) + $seconds;
        self::$deadline = $before > 0 ? min($before, $end) : $end;
        try {
            return $ask();
        } finally {
            self::$deadline = $before;
        }
    }

    /** Model viết bài vừa quá tải hoặc không trả lời: mọi key tránh nó trong chừng này giây. */
    private static int $modelRest = 180;

    /** Chỉ đổi qua lại trong chừng này model đầu danh sách; các model sau viết kém hơn nên không dùng chỉ vì nghẽn. */
    private static int $goodModels = 3;

    /** Số lượt gửi hỏng tới model viết mà một bước được dùng. Tới mức này thì cả bước nghỉ, thay vì đổi key và model liên tục lúc mọi model đang nghẽn. */
    private static int $stepFailLimit = 6;

    /** Số lượt hỏng của bước đang chạy; null khi không chạy trong một bước viết bài, lúc đó không giới hạn. */
    private static ?int $stepFails = null;

    /** Bắt đầu đếm cho một bước viết bài. $fails là số lượt đã hỏng ở các lần chạy trước của chính bước này. */
    public static function begin_step(int $fails = 0): void
    {
        self::$stepFails = $fails;
    }

    /** Kết thúc bước. @return array{0: int, 1: int} Số giây bài nên nghỉ trước khi chạy lại (0 là không cần) và số lượt đã hỏng. */
    public static function end_step(): array
    {
        $result = [self::step_spent() ? self::$modelRest : 0, (int) self::$stepFails];
        self::$stepFails = null;

        return $result;
    }

    private static function step_spent(): bool
    {
        return self::$stepFails !== null && self::$stepFails >= self::$stepFailLimit;
    }

    private static function count_step_fail(): void
    {
        if (self::$stepFails !== null) {
            self::$stepFails++;
        }
    }

    private static function busy_key(string $model): string
    {
        return 'spg_model_busy_' . md5($model);
    }

    /** Quá tải là lỗi của cả model bên Google, đổi key vẫn gặp, nên ghi chung cho mọi key. */
    private function rest_model(string $model): void
    {
        if (in_array($model, [...$this->list_model(), ...$this->lite_models()], true) && !self::model_rests($model)) {
            set_transient(self::busy_key($model), time() + self::$modelRest, self::$modelRest);
            error_log("Gemini - {$model} đang quá tải, mọi key tránh model này " . self::$modelRest . ' giây.');
        }
    }

    private static function model_rests(string $model): bool
    {
        $key = self::busy_key($model);
        if (!wp_using_ext_object_cache()) {
            // Bài khác đang viết ở tiến trình khác có thể vừa ghi: bỏ bản nhớ tạm của tiến trình này.
            foreach (["_transient_{$key}", "_transient_timeout_{$key}", 'notoptions'] as $name) {
                wp_cache_delete($name, 'options');
            }
        }

        return (int) get_transient($key) > time();
    }

    /** Model đang nghẽn thì lấy model tốt khác còn lượt; không có thì vẫn dùng model đó, vì nghẽn không có nghĩa là chắc chắn lỗi. */
    private function avoid_busy_model(string $model, array $limits): string
    {
        $models = $this->list_model();
        if (!in_array($model, $models, true) || !self::model_rests($model)) {
            return $model;
        }
        foreach (array_slice($models, 0, self::$goodModels) as $other) {
            if ($other !== $model && (int) ($limits[$other] ?? 0) <= time() && !self::model_rests($other)) {
                return $other;
            }
        }

        return $model;
    }

    /** Số giây một lượt gọi được chờ; 0 khi sắp hết hạn chung, không kịp hỏi nữa. */
    private static function allowed_seconds(int $timeout): int
    {
        if (self::$deadline <= 0) {
            return $timeout;
        }
        $left = (int) (self::$deadline - microtime(true));

        return $left < 8 ? 0 : min($timeout, $left);
    }
    public $default_model = '';
    /** Độ phân giải ảnh AI tạo: 1K hoặc 2K. */
    public $imageSize = '1K';
    private $apiURL = 'https://generativelanguage.googleapis.com/v1beta';
    private $geminiQuotaPostId = 0;
    private $geminiQuotaKeyHash = '';
    /** Việc viết và sửa bài khi chia việc cho hai AI: thà chờ model khác có lượt còn hơn dùng model yếu nhất. */
    private $skipWeakestModel = false;

    public function __construct($getApi = true)
    {
        $this->getAPI = $getApi === true;
    }

    public function initApi($isOld = false)
    {
        $args = [
            'post_type' => 'gemini_api',
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'suppress_filters' => false,
            'orderby' => [
                'gemini_limit_clause' => 'ASC',
                'ID' => 'ASC',
            ],
            'order' => null,
            'meta_query' => [
                'relation' => 'AND',
                // Danh sách API có cả key Agnes: Gemini chỉ lấy key loại Gemini.
                [
                    'relation' => 'OR',
                    ['key' => 'pg_api_provider', 'compare' => 'NOT EXISTS'],
                    ['key' => 'pg_api_provider', 'value' => 'gemini'],
                ],
                [
                    'relation' => 'OR',
                    [
                        'key' => 'gemini_limit',
                        'compare' => 'NOT EXISTS',
                    ],
                    'gemini_limit_clause' => [
                        'key' => 'gemini_limit',
                        'value' => date('Y-m-d H:i:s'),
                        'compare' => '<',
                        'type' => 'DATETIME',
                    ],
                ],
            ],
        ];

        $posts = get_posts($args);

        if (!empty($posts)) {
            // Mỗi key có hạn mức riêng theo model: chọn key còn model tốt nhất, ngang nhau thì theo thứ tự lâu chưa dùng.
            $rank = array_map(fn($item): int => $this->bestModelRank((int) $item->ID), $posts);
            $post = $posts[array_search(min($rank), $rank, true)];
            $this->apiKey = trim(get_post_meta($post->ID, 'pg_gemini_api_key', true));
            $this->apiKeyID = $post->ID;
            $this->setLimitApi(60, 'Get API');
        } else {
            $this->apiKey = '';
        }
    }

    /** Vị trí của model tốt nhất còn lượt của một key trong list_model(); hết sạch thì xếp cuối. */
    private function bestModelRank(int $key_id): int
    {
        $limits = get_post_meta($key_id, 'gemini_model_limits', true);
        $models = $this->list_model();
        foreach ($models as $rank => $model) {
            if ((int) (is_array($limits) ? ($limits[$model] ?? 0) : 0) <= time()) {
                return $rank;
            }
        }

        return count($models);
    }

    private function resetApi($apiKey)
    {
        global $wpdb;

        $post = $wpdb->get_row($wpdb->prepare(
            "SELECT DISTINCT p.*
            FROM {$wpdb->posts} AS p
            INNER JOIN {$wpdb->postmeta} AS pm ON pm.post_id = p.ID
            WHERE pm.meta_key = %s
            AND pm.meta_value = %s
            AND p.post_status = 'publish'
            AND p.post_type = 'gemini_api'
            LIMIT 1",
            'pg_gemini_api_key',
            $apiKey
        ));

        $this->apiKey = $apiKey;
        $this->apiKeyID = $post ? $post->ID : 0;
    }

    public function setImageSize(string $size): void
    {
        $this->imageSize = $size === '2K' ? '2K' : '1K';
    }

    public function setDefaultModel($model)
    {
        $this->default_model = $model;
    }

    public function setDefaultAPIKey($key)
    {
        $this->apiKey = $this->setProviderToken((string) $key) ? '' : $key;
    }

    public function getAPIKey()
    {
        return $this->apiKey;
    }

    public function checkApi($apiKey = '')
    {
        if ($apiKey) {
            $this->resetApi($apiKey);
        } else {
            $this->initApi();
        }

        return $this->apiKey;
    }

    /** Key còn model viết nào dùng được ngay không, không tính model vừa hết lượt. */
    private function has_open_model(string $apiKey, string $spent): bool
    {
        $limits = $this->getGeminiModelLimits($apiKey);
        foreach ($this->list_model() as $model) {
            if ($model !== $spent && (int) ($limits[$model] ?? 0) <= time()) {
                return true;
            }
        }

        return false;
    }

    private function setLimitApi($seconds = 10, $model = '', $apiKey = '', $status_code = 0)
    {
        if ($this->apiKeyID > 0) {
            $dt = new DateTime();
            $dt->modify("+{$seconds} seconds");

            // Hạn mức tính riêng từng model: hết lượt một model mà model khác còn thì key chỉ nghỉ một lát, không nghỉ cả ngày.
            // Mọi model đều hết thì nghỉ tới lúc model đầu tiên mở lại.
            if ((int) $status_code === 429 && $apiKey) {
                $limits = $this->getGeminiModelLimits((string) $apiKey);
                $opens = array_map(static fn(string $name): int => (int) ($limits[$name] ?? 0), $this->list_model());
                $dt = $this->has_open_model((string) $apiKey, (string) $model) || !$opens
                    ? new DateTime('+10 seconds')
                    : new DateTime('+' . max(10, min($opens) - time()) . ' seconds');
            }

            if (isset($status_code) && $status_code && in_array($status_code, [403, 400, 429], true)) {
                update_post_meta($this->apiKeyID, 'gemini_limit', $dt->format('Y-m-d H:i:s'));
            } else {
                if ($apiKey) {
                    $avaiModel = $this->checkModel($apiKey, $model);
                } else {
                    $avaiModel = $model;
                }
                if ($avaiModel) {
                    $dt = new DateTime();
                    $seconds = 10;
                    $dt->modify("+{$seconds} seconds");
                    update_post_meta($this->apiKeyID, 'gemini_limit', $dt->format('Y-m-d H:i:s'));
                } else {
                    update_post_meta($this->apiKeyID, 'gemini_limit', $dt->format('Y-m-d H:i:s'));
                }
            }

            if (!$model) {
                $model = $this->current_model('name');
            }
        }
    }

    private function getOriginLabel()
    {
        $domain = $_SERVER['HTTP_ORIGIN'] ?? '';
        return $domain ? ' - Origin from domain: ' . $domain : '';
    }

    private function normalizeText($text)
    {
        if (!is_string($text)) {
            return '';
        }

        return stripslashes(trim($text));
    }

    /** Resolve the post ID from the caller stack so Gemini errors can be traced back to a post. */
    private function getGeminiRequestPostId(): int
    {
        global $post;

        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 10) as $frame) {
            if (empty($frame['class']) || empty($frame['function']) || empty($frame['args'])) {
                continue;
            }

            try {
                $reflection = new ReflectionMethod($frame['class'], $frame['function']);
                foreach ($reflection->getParameters() as $index => $parameter) {
                    if ($parameter->getName() !== 'post_id' || !array_key_exists($index, $frame['args'])) {
                        continue;
                    }

                    $post_id = absint($frame['args'][$index]);
                    if ($post_id > 0) {
                        return $post_id;
                    }
                }
            } catch (ReflectionException $e) {
                continue;
            }
        }

        if (!empty($post) && !empty($post->ID)) {
            return (int) $post->ID;
        }

        return 0;
    }

    private function sendJsonRequest($url, array $data, array $headers = [])
    {
        if (!self::allowed_seconds(600)) {
            return ['success' => false, 'response' => null, 'error' => 'Time limit reached.', 'http_code' => 0, 'quota' => null];
        }
        $model = $this->getRequestModel($url, $data);
        $post_id = $this->getGeminiRequestPostId();
        error_log("Called Gemini API - post_id={$post_id} - key ID: {$this->apiKeyID} - model: {$model}{$this->getOriginLabel()}");
        $payload = json_encode($data);
        if ($payload === false) {
            return [
                'success' => false,
                'response' => null,
                'error' => 'Unable to encode request payload.',
                'http_code' => 0,
                'quota' => null
            ];
        }

        if (!$this->waitForGeminiRequestSlot($model)) {
            $error = 'Unable to reserve a Gemini API request slot.';
            error_log($error);
            return [
                'success' => false,
                'response' => json_encode(['error' => ['code' => 'rate_limiter_unavailable', 'message' => $error]]),
                'error' => $error,
                'http_code' => 0,
                'quota' => null,
            ];
        }

        $ch = curl_init($url);
        $default_headers = [
            'Content-Type: application/json',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ];
        $requestHeaders = array_merge($default_headers, $headers);
        $connect_timeout = function_exists('apply_filters')
            ? (int) apply_filters('spg_gemini_connect_timeout', 10, $model, $url)
            : 10;
        $model_name = strtolower((string) $model);
        $default_request_timeout = $this->requestTimeout;
        $request_timeout = function_exists('apply_filters')
            ? (int) apply_filters('spg_gemini_request_timeout', $default_request_timeout, $model, $url)
            : $default_request_timeout;
        $connect_timeout = max(3, $connect_timeout);
        $request_timeout = max($connect_timeout + 5, self::allowed_seconds($request_timeout));

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HEADER => true,
            CURLOPT_CONNECTTIMEOUT => $connect_timeout,
            CURLOPT_TIMEOUT => $request_timeout,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => $request_timeout,
        ]);

        // curl_setopt($ch, CURLOPT_PROXY, 'http://31.59.20.176:6754');

        $own_key = (string) $this->apiKey;
        if ($this->hedge && $request_timeout > self::$hedgeAfter) {
            [$ch, $rawResponse, $error, $curl_errno] = $this->first_answer($ch, (string) $url, $model, $post_id);
        } else {
            $rawResponse = curl_exec($ch);
            $error = curl_error($ch);
            $curl_errno = curl_errno($ch);
        }
        $curl_info = curl_getinfo($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $responseBody = null;
        $quotaInfo = [];

        if ($rawResponse !== false) {
            $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $headerText = substr($rawResponse, 0, $headerSize);
            $responseBody = substr($rawResponse, $headerSize);
            $quotaInfo = $this->parseQuotaHeaders($headerText);
        }

        curl_close($ch);

        if ($error !== '') {
            error_log(sprintf(
                'Gemini cURL request failed - post_id=%d model=%s errno=%d message=%s payload_bytes=%d dns=%.3fs connect=%.3fs starttransfer=%.3fs total=%.3fs timeout=%ds',
                $post_id,
                $model,
                $curl_errno,
                $error,
                strlen($payload),
                (float) ($curl_info['namelookup_time'] ?? 0),
                (float) ($curl_info['connect_time'] ?? 0),
                (float) ($curl_info['starttransfer_time'] ?? 0),
                (float) ($curl_info['total_time'] ?? 0),
                $request_timeout
            ));

            // Tạm tránh gọi lại model vừa gặp lỗi kết nối/timeout ở lần chạy kế tiếp.
            if (in_array($curl_errno, [6, 7, 28, 35, 52, 56], true)) {
                $this->updateGeminiModelLimit($this->apiKey, $model, time() + 60);
            }
        }

        if ($httpCode === 429 && $model !== '') {
            $retryAfter = $this->quota_wait(['response' => $responseBody], 60, (string) ($headerText ?? ''));
            // Model này không có lượt nào cho key: nghỉ riêng model đó một ngày, model khác vẫn dùng được.
            $model_off = preg_match('/"quota_limit_value"\s*:\s*"0"/', (string) $responseBody) === 1;
            $this->updateGeminiModelLimit($this->apiKey, $model, time() + ($model_off ? DAY_IN_SECONDS : $retryAfter));
            $this->setLimitApi($retryAfter, $model, $this->apiKey, 429);
        }

        $this->recordApiCall($this->apiKeyID, $model, $error === '' ? (int) $httpCode : 0, $error !== '' ? $error : (string) $responseBody, (string) $this->apiKey);

        $result = ['response' => $responseBody, 'error' => $error, 'http_code' => $httpCode];
        $timed_out = $curl_errno === 28 && (float) ($curl_info['connect_time'] ?? 0) > 0;
        if ((int) $httpCode === 503 || ($timed_out && $request_timeout > self::$hedgeAfter)) {
            $this->rest_model($model);
        } elseif ((int) $httpCode === 200 && $error === '') {
            delete_transient(self::busy_key($model)); // Đã trả lời được: hết nghẽn.
        }
        if ($this->is_gemini_key_invalid($result)) {
            $this->disable_invalid_key((int) $this->apiKeyID, (string) $this->apiKey, $httpCode === 429 ? 'no_quota' : '');
        }

        return [
            'success' => $rawResponse !== false && $error === '' && $httpCode === 200,
            'response' => $responseBody,
            'error' => $error,
            'http_code' => $httpCode,
            'timed_out' => $timed_out,
            'key' => $own_key !== (string) $this->apiKey ? (string) $this->apiKey : '', // Key gọi song song trả lời trước.
            'quota' => $quotaInfo // Trả về kèm thông tin Quota bóc tách được
        ];
    }

    /**
     * Gửi request; lâu quá thì gửi thêm bằng key khác và lấy bên trả lời trước. Lượt đầu vẫn chạy tiếp nên không mất cơ hội.
     * Key gọi thêm thắng thì trở thành key đang dùng, vì các bước sau nối tiếp hội thoại của chính key đó.
     *
     * @return array{0: CurlHandle, 1: string|false, 2: string, 3: int} Handle thắng, trả lời thô, lỗi, mã lỗi cURL.
     */
    private function first_answer(CurlHandle $main, string $url, string $model, int $post_id): array
    {
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $main);
        $started = microtime(true);
        $last = null; // Kết quả của lượt đầu khi nó lỗi mà lượt gọi thêm còn đang chạy.
        $extra = null;
        $tries = 0;
        $cut = 0.0; // Thời điểm thôi chờ lượt đầu, khi đã biết model quá tải.
        $used = [(int) $this->apiKeyID => true];
        $won = null;
        do {
            curl_multi_exec($multi, $running);
            while ($done = curl_multi_info_read($multi)) {
                $handle = $done['handle'];
                $raw = $done['result'] === CURLE_OK ? curl_multi_getcontent($handle) : false;
                $answer = [$handle, $raw, $done['result'] === CURLE_OK ? '' : (curl_error($handle) ?: curl_strerror($done['result'])), (int) $done['result']];
                curl_multi_remove_handle($multi, $handle);
                $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
                if ($handle === $main) {
                    $last = $answer;
                    if (($answer[3] === CURLE_OK && $status === 200) || !$extra) {
                        $won = $answer;
                    }
                } elseif ($answer[3] === CURLE_OK && $status === 200) {
                    $this->apiKey = $extra['key'];
                    $this->apiKeyID = $extra['id'];
                    $won = $answer;
                    error_log("Gemini - {$post_id} - key gọi song song {$extra['id']} trả lời trước, sau " . round(microtime(true) - $started) . ' giây.');
                } else {
                    $body = $raw === false ? '' : substr($raw, (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE));
                    $failed = ['response' => $body, 'error' => $answer[2], 'http_code' => $status];
                    $this->recordApiCall($extra['id'], $model, $status, $answer[2] ?: $body, $extra['key']);
                    self::count_step_fail();
                    $this->updateGeminiModelLimit($extra['key'], $model, time() + ($status === 429 ? $this->quota_wait($failed, 60) : 60));
                    curl_close($handle);
                    if ($status === 503) {
                        // Cả model đang quá tải: đổi thêm key cũng gặp đúng lỗi này, chỉ tốn lượt. Chờ lượt đầu thêm một chút.
                        $tries = 4;
                        $cut = microtime(true) + self::$hedgeGrace;
                        $this->rest_model($model);
                        error_log("Gemini - {$post_id} - {$model} báo quá tải ở key gọi song song {$extra['id']}, không hỏi thêm key nữa.");
                    }
                    $extra = null;
                    if ($last) {
                        $won = $last;
                    }
                }
                if ($won) {
                    break 2;
                }
            }
            if ($cut > 0 && $this->hedgeCut && microtime(true) >= $cut) {
                if ($this->avoid_busy_model($model, []) !== $model) {
                    $seconds = round(microtime(true) - $started);
                    error_log("Gemini - {$post_id} - {$model} quá tải, thôi chờ sau {$seconds} giây để chuyển model khác.");
                    curl_multi_remove_handle($multi, $main);
                    // Báo như quá giờ để lượt sau dùng key và model khác.
                    $won = [$main, false, "Stopped waiting after {$seconds} seconds: model overloaded", CURLE_OPERATION_TIMEDOUT];
                    break;
                }
                $cut = microtime(true) + self::$hedgeGrace; // Model tốt nào cũng đang nghẽn: chờ tiếp, lát nữa xem lại.
            }
            if (!$extra && !$last && $tries < 4 && microtime(true) - $started >= self::$hedgeAfter) {
                $tries++;
                $extra = $this->hedge_key($model, $used);
                if ($extra) {
                    $used[$extra['id']] = true;
                    $extra['handle'] = curl_copy_handle($main);
                    if (self::$deadline > 0) {
                        curl_setopt($extra['handle'], CURLOPT_TIMEOUT, max(1, (int) (self::$deadline - microtime(true))));
                    }
                    curl_setopt($extra['handle'], CURLOPT_URL, str_replace('key=' . $this->apiKey, 'key=' . $extra['key'], $url));
                    curl_multi_add_handle($multi, $extra['handle']);
                    error_log("Gemini - {$post_id} - {$model} chưa trả lời sau " . round(microtime(true) - $started) . " giây, hỏi thêm key {$extra['id']} song song.");
                    $this->keep_article_step_alive();
                } else {
                    $tries = 4;
                }
            }
            if (curl_multi_select($multi, 0.5) === -1) {
                usleep(100000);
            }
        } while (true);

        // Bỏ lượt còn đang chạy.
        foreach ([$main, $extra['handle'] ?? null] as $handle) {
            if ($handle && $handle !== $won[0]) {
                curl_multi_remove_handle($multi, $handle);
                curl_close($handle);
            }
        }
        curl_multi_close($multi);

        return $won;
    }

    /** Cấu hình của bài cho gửi thêm luồng thứ hai. Cấu hình cũ chưa có mục này thì vẫn bật. */
    private function hedge_allowed(): bool
    {
        $post_id = (int) $this->getGeminiRequestPostId();
        $partner_id = $post_id > 0 ? ((int) get_post_meta($post_id, 'pg_partner', true) ?: $post_id) : 0;

        return !$partner_id || !metadata_exists('post', $partner_id, 'pg_gemini_hedge_allow')
            || (int) get_post_meta($partner_id, 'pg_gemini_hedge_allow', true) === 1;
    }

    /** Key khác còn lượt cho đúng model này, lâu chưa dùng nhất. @param array<int, bool> $used @return array{id: int, key: string}|null */
    private function hedge_key(string $model, array $used): ?array
    {
        $found = null;
        $oldest = '9999';
        foreach (get_posts(['post_type' => 'gemini_api', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'suppress_filters' => true, 'no_found_rows' => true]) as $id) {
            $key = trim((string) get_post_meta($id, 'pg_gemini_api_key', true));
            $limits = get_post_meta($id, 'gemini_model_limits', true);
            $rest = (string) get_post_meta($id, 'gemini_limit', true);
            if (isset($used[$id]) || $key === '' || (get_post_meta($id, 'pg_api_provider', true) ?: 'gemini') !== 'gemini'
                || (int) (is_array($limits) ? ($limits[$model] ?? 0) : 0) > time() || $rest > gmdate('Y-m-d H:i:s') || $rest >= $oldest) {
                continue;
            }
            $oldest = $rest;
            $found = ['id' => (int) $id, 'key' => $key];
        }

        return $found;
    }

    /** @return array{0: string, 1: int} Tên hàm đang cần AI (nhãn ở apiPurposeLabels) và bài liên quan, 0 nếu không rõ. */
    private function apiCallPurpose(): array
    {
        $labels = self::apiPurposeLabels();
        $purpose = '';
        $post_id = 0;
        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 40) as $frame) {
            $function = (string) ($frame['function'] ?? '');
            if ($purpose === '' && isset($labels[$function])) {
                $purpose = $function;
            }
            if ($post_id === 0 && !empty($frame['class']) && !empty($frame['args']) && method_exists($frame['class'], $function)) {
                foreach ((new ReflectionMethod($frame['class'], $function))->getParameters() as $index => $parameter) {
                    if ($parameter->getName() === 'post_id' && is_numeric($frame['args'][$index] ?? null)) {
                        $post_id = absint($frame['args'][$index]);
                    }
                }
            }
            if ($purpose !== '' && $post_id > 0) {
                break;
            }
        }

        return [$purpose, $post_id];
    }

    /** @return array<string, string> Hàm gọi AI => việc đang làm, để hiện trong Danh sách API. */
    public static function apiPurposeLabels(): array
    {
        return [
            'extract_product_specs' => __('Lập bảng thông số', 'spg'),
            'handle_article_keywords' => __('Phân tích từ khoá', 'spg'),
            'handle_article_example' => __('Phân tích bài mẫu', 'spg'),
            'research_article_facts' => __('Tra dữ kiện có nguồn', 'spg'),
            'handle_article_outline' => __('Lên outline', 'spg'),
            'handle_article_content' => __('Viết bài', 'spg'),
            'handle_article_main_fix' => __('Biên tập toàn bài', 'spg'),
            'handle_article_meta' => __('Viết meta', 'spg'),
            'meta_generate_and_save' => __('Viết meta', 'spg'),
            'request_length_variants' => __('Chỉnh độ dài tiêu đề, mô tả', 'spg'),
            'quality_run_checklist' => __('Chấm checklist', 'spg'),
            'review_article_criteria' => __('Soát từng tiêu chí', 'spg'),
            'fix_review_findings' => __('Sửa các lỗi đã soát', 'spg'),
            'settle_claims' => __('Chốt lại từng câu', 'spg'),
            'handle_article_fix_content' => __('Sửa lỗi theo checklist', 'spg'),
            'blog_brand_from_text' => __('Đọc nhận diện thương hiệu', 'spg'),
            'blog_proofread_positions' => __('Soát chữ trên ảnh', 'spg'),
            'image_art_direction' => __('Lên ý tưởng ảnh', 'spg'),
            'photo_review' => __('Kiểm tra ảnh', 'spg'),
            'get_image_overlay_text' => __('Viết chữ trên ảnh', 'spg'),
            'pg_test_image' => __('Tạo ảnh thử', 'spg'),
            'auto_analyze_positions' => __('Chọn vị trí chèn ảnh', 'spg'),
            'manual_select_positions' => __('Chọn vị trí chèn ảnh', 'spg'),
            'insert_images_into_content' => __('Chèn ảnh vào bài', 'spg'),
            'generate_handle_insert_content_auto_images' => __('Tạo ảnh cho bài', 'spg'),
            'manual_analyze_image' => __('Phân tích ảnh', 'spg'),
            'manual_edit_image' => __('Sửa ảnh', 'spg'),
            'manual_edit_image_v2' => __('Sửa ảnh', 'spg'),
            'manual_optimize_image' => __('Viết chú thích ảnh', 'spg'),
            'pick_image_type' => __('Phân loại ảnh', 'spg'),
            'pg_generate_handle_content_thumbnail' => __('Tạo ảnh đại diện', 'spg'),
            'pg_generate_handle_content_prompts_image' => __('Viết prompt tạo ảnh', 'spg'),
            'handle_content_generate_image_index_worker' => __('Tạo ảnh cho bài', 'spg'),
            'pg_generate_handle_content_generate_image' => __('Tạo ảnh cho bài', 'spg'),
            'product_visual_brief' => __('Phân tích ảnh sản phẩm', 'spg'),
            'product_cutout' => __('Tách nền sản phẩm', 'spg'),
            'generate_handle_create_audio' => __('Tạo giọng đọc', 'spg'),
            'pg_generate_handle_audio_cb' => __('Tạo giọng đọc', 'spg'),
            'pg_generate_video_thumbnail' => __('Tạo ảnh bìa video', 'spg'),
            'omni_build_video_script' => __('Viết kịch bản video', 'spg'),
            'omni_render_video_step' => __('Tạo video', 'spg'),
            'pg_manual_video_generate' => __('Tạo video', 'spg'),
        ];
    }

    /** Lưu kết quả lần gọi gần nhất của một key trong Danh sách API. Mã 0 = không kết nối được. */
    private function recordApiCall($key_id, string $model, int $status, string $message, string $key): void
    {
        if ((int) $key_id <= 0) {
            return;
        }
        if ($status === 200) {
            $message = '';
        } else {
            $data = json_decode($message, true);
            $data = is_array($data) && isset($data[0]) ? $data[0] : $data;
            if (is_array($data)) {
                $message = (string) ($data['error']['message'] ?? $data['message'] ?? '');
            }
            if ($key !== '') {
                $message = str_replace($key, '***', $message);
            }
        }
        [$purpose, $post_id] = $this->apiCallPurpose();
        update_post_meta((int) $key_id, 'pg_api_last_call', wp_slash([
            'time' => time(),
            'purpose' => $purpose,
            'post_id' => $post_id,
            'model' => $model,
            'status' => $status,
            'message' => mb_substr(trim(wp_strip_all_tags($message)), 0, 200),
        ]));
    }

    /**
     * Hỏi model Gemini Decision: chỉ chấm và chọn, không viết chữ. Hạn mức free riêng và rất rộng, nên không
     * đụng tới lượt của các model viết. Rỗng khi không hỏi được: nơi gọi phải chạy tiếp như không có bước này.
     *
     * @param array<string, array<string, mixed>> $questions Khoá => câu hỏi theo Decisions API (type, instructions, criteria).
     * @return array<string, array<string, mixed>>
     */
    public function decide(string $input, array $questions): array
    {
        if (trim($input) === '' || !$questions) {
            return [];
        }
        $partner_id = $this->requestPartner();
        $mode = self::contentMode($partner_id);
        if ($mode === 'agnes') {
            return $this->agnesDecide($partner_id, $input, $questions);
        }
        $model = 'gemini-decision-2';
        $answers = $this->askWithSpareKey($model, 'https://generativelanguage.googleapis.com/v1beta/decisions', ['model' => $model, 'input' => $input, 'questions' => $questions], 25)['answers'] ?? null;
        $answers = is_array($answers) ? $answers : [];

        // Model chấm lỗi hoặc hết lượt: cấu hình có dùng Agnes thì Agnes chấm thay.
        return !$answers && in_array($mode, ['auto', 'split'], true) ? $this->agnesDecide($partner_id, $input, $questions) : $answers;
    }

    /** Các bản Lite theo thứ tự dùng: bản đầu hết lượt ở mọi key thì sang bản sau. @return string[] */
    private function lite_models(): array
    {
        return array_values((array) apply_filters('spg_gemini_lite_models', self::aiModels('lite')));
    }

    /** Các bản Lite không đang nghỉ vì quá tải. Bản nào cũng đang nghỉ thì trả đủ, vì việc soát vẫn phải có AI làm. @param string[] $models @return string[] */
    private static function open_lite_models(array $models): array
    {
        return array_values(array_filter($models, static fn(string $model): bool => !self::model_rests($model))) ?: $models;
    }

    /**
     * Hỏi Gemini bản Lite: nhanh, có hạn mức riêng, hợp việc phân tích, soát và viết ngắn. Hết lượt thì xoay key rồi xoay model.
     * Chuỗi rỗng khi mọi bản Lite đều lỗi hoặc hết lượt, để nơi gọi dùng AI khác.
     */
    public function askLite(array $texts, string $system = '', string $own_key = '', bool $use_agnes = true): string
    {
        $partner_id = $this->requestPartner();
        $mode = self::contentMode($partner_id);
        if ($mode === 'agnes') {
            return $this->askAgnes($partner_id, $texts, $system);
        }
        $models = $this->lite_models();
        $open = self::open_lite_models($models);
        // Bản đang nghỉ xếp sau, chỉ hỏi khi các bản kia không trả lời.
        foreach ([...$open, ...array_diff($models, $open)] as $model) {
            $text = $this->lite_text($this->askWithSpareKey($model, $this->lite_url($model), $this->lite_body($model, $texts, $system), 90, $own_key));
            if ($text !== '') {
                return $text;
            }
        }

        return $use_agnes && in_array($mode, ['auto', 'split'], true) ? $this->askAgnes($partner_id, $texts, $system) : '';
    }

    /**
     * Gửi nhiều câu hỏi độc lập tới Gemini Lite cùng lúc, mỗi câu một key. Câu lỗi được hỏi lại một lần, ưu tiên bản Lite khác.
     * Câu nào vẫn lỗi thì không có trong kết quả, để nơi gọi tự hỏi lại lần lượt.
     *
     * @param array<string, string[]> $jobs Mỗi việc là các đoạn prompt.
     * @param callable $before_batch Gọi trước mỗi nhóm, để làm mới mốc thời gian của bài.
     * @return array<string, string>
     */
    private function askLiteTogether(array $jobs, string $system, callable $before_batch, int $size, string $own_key = ''): array
    {
        $answers = [];
        $retry = [];
        $first_pass = true;
        $models = $this->lite_models();
        $size = max(1, $size);
        while ($jobs || ($first_pass && $retry)) {
            if (!$jobs) {
                $first_pass = false;
                $jobs = $retry;
                $models[] = array_shift($models);
            }
            $slots = [];
            // Bản đang nghỉ xếp sau: chỉ dùng tới khi các bản kia không còn key nào.
            $open = self::open_lite_models($models);
            foreach ([$open, array_diff($models, $open)] as $group) {
                foreach ($group as $model) {
                    foreach ($this->spare_keys($model, $own_key) as $item) {
                        $slots[] = $item + ['model' => $model];
                        if (count($slots) >= $size) {
                            break 3;
                        }
                    }
                }
                if ($slots) {
                    break;
                }
            }
            if (!$slots) {
                break;
            }

            $before_batch();
            $batch = array_slice($jobs, 0, count($slots), true);
            $jobs = array_diff_key($jobs, $batch);
            $requests = [];
            $used = [];
            foreach ($batch as $id => $texts) {
                $slot = $slots[count($used)];
                $body = wp_json_encode($this->lite_body($slot['model'], $texts, $system), JSON_UNESCAPED_UNICODE);
                if ($body === false) {
                    continue;
                }
                $used[$id] = $slot;
                $requests[$id] = [
                    'url' => $this->lite_url($slot['model']),
                    'type' => 'POST',
                    'headers' => ['Content-Type' => 'application/json', 'x-goog-api-key' => $slot['key']],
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
            $asked = array_count_values(array_column($used, 'model'));
            $busy = [];
            foreach ($used as $id => $slot) {
                $response = $responses[$id] ?? null;
                $ok = $response instanceof \WpOrg\Requests\Response;
                $request = [
                    'http_code' => $ok ? (int) $response->status_code : 0,
                    'response' => $ok ? (string) $response->body : '',
                    'error' => $ok ? '' : ($response instanceof Throwable ? $response->getMessage() : 'No response'),
                ];
                if ($request['http_code'] === 503 || self::timed_out($request)) {
                    $busy[$slot['model']] = ($busy[$slot['model']] ?? 0) + 1;
                }
                $text = $this->lite_text($this->read_spare_answer($slot['id'], $slot['key'], $slot['model'], $request));
                if ($text !== '') {
                    $answers[$id] = $text;
                } elseif ($request['http_code'] !== 400) {
                    $retry[$id] = $batch[$id];
                }
            }
            // Vài câu lỗi lẻ thì thôi; từ nửa nhóm trở lên là cả bản đó đang nghẽn, nhóm sau dùng bản khác.
            foreach ($busy as $model => $count) {
                if ($count * 2 >= $asked[$model]) {
                    $this->rest_model($model);
                }
            }
        }

        return $answers;
    }

    private function lite_url(string $model): string
    {
        return "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
    }

    private function lite_body(string $model, array $texts, string $system): array
    {
        $texts = array_filter(array_map('strval', array_values($texts)), static fn(string $text): bool => trim($text) !== '');
        $data = [
            'contents' => [['role' => 'user', 'parts' => array_map(fn(string $text): array => ['text' => $this->normalizeText($text)], array_values($texts))]],
        ];
        // Đời 2.x không nhận mức suy nghĩ kiểu này và trả lỗi 400.
        if (!preg_match('/gemini-[12]\b/', $model)) {
            $data['generationConfig'] = ['thinkingConfig' => ['thinkingLevel' => 'HIGH']];
        }
        if (trim($system) !== '') {
            $data['system_instruction'] = ['parts' => [['text' => trim($system)]]];
        }

        return $data;
    }

    /** Phần chữ trong trả lời. Rỗng khi không có trả lời hoặc bị cắt giữa chừng. */
    private function lite_text(array $result): string
    {
        if (($result['candidates'][0]['finishReason'] ?? '') === 'MAX_TOKENS') {
            return '';
        }
        $text = '';
        foreach ((array) ($result['candidates'][0]['content']['parts'] ?? []) as $part) {
            $text .= empty($part['thought']) ? (string) ($part['text'] ?? '') : '';
        }

        return trim($text);
    }

    /** Key Gemini còn lượt cho model này, xáo trộn để chia đều; key riêng của cấu hình đứng đầu. @return array<int, array{id: int, key: string}> */
    private function spare_keys(string $model, string $own_key = ''): array
    {
        $ids = get_posts([
            'post_type' => 'gemini_api',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'no_found_rows' => true,
        ]);
        shuffle($ids);
        $keys = $own_key !== '' && !get_transient($this->own_key_wait($own_key, $model)) ? [['id' => 0, 'key' => $own_key]] : [];
        foreach ($ids as $id) {
            $key = trim((string) get_post_meta($id, 'pg_gemini_api_key', true));
            if ($key !== '' && $key !== $own_key && (get_post_meta($id, 'pg_api_provider', true) ?: 'gemini') === 'gemini' && ($this->getGeminiModelLimits($key)[$model] ?? 0) <= time()) {
                $keys[] = ['id' => (int) $id, 'key' => $key];
            }
        }

        return $keys;
    }

    private function own_key_wait(string $key, string $model): string
    {
        return 'spg_lite_wait_' . md5($key . '|' . $model);
    }

    /** Gửi bằng một key Gemini còn lượt cho model này. Key hết lượt thì thử key khác; lỗi khác thì thử tối đa 4 lần. @return array Rỗng khi không có trả lời. */
    private function askWithSpareKey(string $model, string $url, array $data, int $timeout, string $own_key = ''): array
    {
        $body = wp_json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            return [];
        }
        $failed = 0;
        $limited = 0;
        foreach ($this->spare_keys($model, $own_key) as ['id' => $id, 'key' => $key]) {
            $seconds = self::allowed_seconds($timeout);
            if (!$seconds) {
                break;
            }
            $response = wp_remote_post($url, [
                'timeout' => $seconds,
                'headers' => ['Content-Type' => 'application/json', 'x-goog-api-key' => $key],
                'body' => $body,
            ]);
            $request = [
                'http_code' => (int) wp_remote_retrieve_response_code($response),
                'response' => wp_remote_retrieve_body($response),
                'error' => is_wp_error($response) ? $response->get_error_message() : '',
            ];
            $answer = $this->read_spare_answer($id, $key, $model, $request);
            if ($answer) {
                return $answer;
            }
            $request['http_code'] === 429 ? $limited++ : $failed++;
            if (($request['http_code'] === 503 || ($seconds >= 60 && self::timed_out($request))) && in_array($model, $this->lite_models(), true)) {
                $this->rest_model($model);
                if (array_filter($this->lite_models(), static fn(string $other): bool => $other !== $model && !self::model_rests($other))) {
                    break; // Còn bản Lite khác không nghẽn: nơi gọi hỏi bản đó, không thử thêm key.
                }
            }
            if ($failed >= 4 || $limited >= 12 || $this->is_gemini_model_missing($request) || ($request['http_code'] === 400 && !$this->is_gemini_key_invalid($request))) {
                break; // Model không còn hoặc lỗi 400 nằm ở nội dung gửi đi: đổi key cũng vậy.
            }
        }

        return [];
    }

    /** Đọc trả lời, ghi trạng thái key và cho key nghỉ đúng model vừa hết lượt. @return array Rỗng khi lỗi. */
    private function read_spare_answer(int $id, string $key, string $model, array $request): array
    {
        $this->recordApiCall($id, $model, $request['http_code'], $request['error'] ?: $request['response'], $key);
        $answer = $request['http_code'] === 200 ? json_decode($request['response'], true) : null;
        if (is_array($answer) && (isset($answer['answers']) || isset($answer['candidates'][0]['content']['parts']))) {
            return $answer;
        }
        $this->log_gemini_request_error($model, $request);
        if ($id > 0 && $this->is_gemini_key_invalid($request)) {
            $this->disable_invalid_key($id, $key, $request['http_code'] === 429 ? 'no_quota' : '');
        } elseif ($request['http_code'] === 429) {
            $wait = $this->quota_wait($request, 60);
            $id > 0
                ? $this->updateGeminiModelLimit($key, $model, time() + $wait)
                : set_transient($this->own_key_wait($key, $model), 1, $wait);
        }

        return [];
    }

    /** Đã nối được mà chờ hết giờ không có trả lời: model đang nghẽn, dù Google không báo 503. */
    private static function timed_out(array $request): bool
    {
        return $request['http_code'] === 0 && stripos((string) $request['error'], 'timed out') !== false && stripos((string) $request['error'], 'connect') === false;
    }

    /** Số giây nghỉ khi hết lượt. Hết lượt của cả ngày thì nghỉ tới lúc Google tính ngày mới (nửa đêm giờ Thái Bình Dương), không thử lại mỗi phút. */
    private function quota_wait(array $request, int $default, string $headers = ''): int
    {
        // Hết lượt cả ngày thì Google vẫn gửi kèm retryDelay vài chục giây, không dùng được số đó. Cộng 2 phút phòng hai bên lệch giờ.
        return preg_match('/per ?day/i', (string) ($request['response'] ?? ''))
            ? (new DateTime('tomorrow', new DateTimeZone('America/Los_Angeles')))->getTimestamp() - time() + 2 * MINUTE_IN_SECONDS
            : $this->getGeminiRetryDelay($headers, $request['response'] ?? '', $default);
    }

    /** Số giây cả key nghỉ khi bị từ chối. 403 là key hoặc dự án không có quyền; 400 là lỗi nội dung gửi đi, không phải lỗi của key. */
    private static function refused_wait(int $status): int
    {
        return $status === 403 ? DAY_IN_SECONDS : MINUTE_IN_SECONDS;
    }


    private function gemini_request_error(array $request): array
    {
        $decoded = json_decode((string) ($request['response'] ?? ''));
        if (is_array($decoded) && isset($decoded[0]) && is_object($decoded[0])) {
            $decoded = $decoded[0];
        }
        $error   = is_object($decoded) && isset($decoded->error) ? $decoded->error : null;
        $message = is_object($error)
            ? (string) ($error->message ?? '')
            : (is_object($decoded) ? (string) ($decoded->message ?? '') : '');
        if ($message === '') {
            $message = (string) ($request['error'] ?? '');
        }

        return [
            'status'  => (int) ($request['http_code'] ?? 0),
            'code'    => is_object($error) ? (string) ($error->code ?? $error->status ?? '') : '',
            'message' => $message,
        ];
    }

    private function log_gemini_request_error(string $model, array $request): void
    {
        $error = $this->gemini_request_error($request);
        $post_id = $this->getGeminiRequestPostId();
        error_log(sprintf(
            'API Gemini error - post_id=%d model=%s status=%d message=%s',
            $post_id,
            $model,
            $error['status'],
            $error['message'] !== '' ? $error['message'] : 'Unknown Gemini error'
        ));
    }

    private function is_gemini_model_unavailable(array $request): bool
    {
        $error = $this->gemini_request_error($request);
        return $error['status'] === 503
            || in_array(strtolower($error['code']), ['503', 'service_unavailable', 'unavailable'], true);
    }

    /** Google đã bỏ model này hoặc tên model gõ sai. Khác với 404 do không tìm thấy hội thoại cũ. */
    private function is_gemini_model_missing(array $request): bool
    {
        $error = $this->gemini_request_error($request);

        return $error['status'] === 404 && preg_match('/^\s*(?:this )?models?\b/i', $error['message']) === 1;
    }

    /** Chuyển key bị Google từ chối sang riêng tư để không dùng nữa. Sửa key rồi đăng lại là dùng tiếp. */
    private function disable_invalid_key(int $key_id, string $key, string $reason = ''): void
    {
        // Chỉ tắt đúng mục đang chứa key vừa bị từ chối: có thể người dùng đã thay key khác trong lúc chờ.
        if ($key_id <= 0 || $key === '' || get_post_type($key_id) !== 'gemini_api' || get_post_status($key_id) !== 'publish'
            || trim((string) get_post_meta($key_id, 'pg_gemini_api_key', true)) !== $key) {
            return;
        }
        wp_update_post(['ID' => $key_id, 'post_status' => 'private']);
        delete_post_meta($key_id, 'gemini_limit');
        update_post_meta($key_id, 'pg_api_off_reason', $reason);
        error_log("API Gemini - key ID: {$key_id} không dùng được, đã chuyển sang riêng tư.");
    }

    /** Key bị từ chối ở mọi model: key sai, dự án không có gói miễn phí hoặc được cấp 0 lượt. Không phải do nội dung yêu cầu. */
    private function is_gemini_key_invalid(array $request): bool
    {
        $error = $this->gemini_request_error($request);
        if ($error['status'] === 429) {
            return $this->is_gemini_quota_zero((string) ($request['response'] ?? ''));
        }

        return in_array($error['status'], [400, 401, 403], true)
            && preg_match('/api[ _]key (?:not valid|not found|expired|invalid)|API_KEY_INVALID|reported as leaked|free tier is not available/i', $error['message'] . ' ' . (string) ($request['response'] ?? '')) === 1;
    }

    /** Cả dự án của key được cấp 0 lượt, khác với hết lượt tạm thời hoặc chỉ một model không có lượt. */
    private function is_gemini_quota_zero(string $response): bool
    {
        return preg_match('/"quota_limit_value"\s*:\s*"0"/', $response) === 1
            && preg_match('/"quota_limit"\s*:\s*"[^"]*PerProject[^"]*"/', $response) === 1
            && stripos($response, 'PerModel') === false;
    }

    private function send_json_request_with_model_rotation(
        string $url,
        array $data,
        string &$apiKey,
        string &$apiModel,
        int $maxRotations = 2
    ): array {
        $models       = $this->list_model();
        $currentIndex = array_search($apiModel, $models, true);
        if ($currentIndex === false || empty($models)) {
            // Không tự ý đổi model ngoài danh sách text (ví dụ model tạo ảnh hoặc model Search riêng).
            return $this->sendJsonRequest($url, $data);
        }
        $currentIndex = (int) $currentIndex;
        $attempt       = 0;
        $badKeys       = 0;
        $busyKeys      = 0;
        $wantedModel   = $apiModel;
        $timeouts      = 0;
        $missing       = 0;
        // Đang nối tiếp hội thoại hoặc dùng key riêng thì không đổi được key, nên phải chờ đủ lâu ngay từ đầu.
        $canSwitchKey  = $this->apiKeyID > 0 && !isset($data['previous_interaction_id']);

        while (true) {
            // Hầu hết lượt chạy tốt xong trước mốc này; lâu hơn thì hỏi lại bằng key khác nhanh hơn là chờ tiếp.
            // Lần cuối chờ đủ lâu, để lúc Gemini chậm toàn bộ thì bài vẫn viết được.
            $this->requestTimeout = $canSwitchKey && $timeouts < 2 ? 285 : 600;
            $this->hedge = $canSwitchKey && $this->hedge_allowed();
            $this->hedgeCut = $canSwitchKey && $timeouts < 2;
            try {
                $request = $this->sendJsonRequest($url, $data);
            } finally {
                $this->requestTimeout = 600;
                $this->hedge = false;
                $this->hedgeCut = false;
            }
            if (($request['key'] ?? '') !== '') {
                $url = str_replace('key=' . $apiKey, 'key=' . $request['key'], $url);
                $apiKey = $request['key'];
            }
            $invalid = $this->is_gemini_key_invalid($request);
            if (empty($request['success']) && !$invalid && !$this->is_gemini_model_missing($request)) {
                self::count_step_fail();
                // Chỉ thôi đổi key trong danh sách chung. Key riêng, key trả phí vẫn được thử như cũ.
                if ($this->apiKeyID > 0 && self::step_spent()) {
                    if ($this->is_gemini_model_unavailable($request)) {
                        $this->updateGeminiModelLimit($apiKey, $apiModel, time() + 60);
                    }
                    $this->log_gemini_request_error($apiModel, $request);
                    error_log('Gemini - ' . $this->getGeminiRequestPostId() . ' - đã hỏng ' . self::$stepFails . ' lượt trong bước này, thôi gọi lại.');

                    return $request;
                }
            }
            // Key hết lượt (429), hoặc đã thử đủ model mà vẫn quá tải: key khác có thể còn lượt.
            $error = $this->gemini_request_error($request);
            $busy = !$invalid && $busyKeys < 4 && ($error['status'] === 429
                || ($attempt >= $maxRotations && $busyKeys < 2 && $this->is_gemini_model_unavailable($request)));
            $timedOut = !$invalid && $canSwitchKey && $timeouts < 2 && !empty($request['timed_out']);
            if ($timedOut) {
                $busy = true;
                $timeouts++;
                $busyKeys--; // Quá giờ có số lần thử riêng, không trừ vào lượt đổi key vì hết lượt.
                $this->keep_article_step_alive();
            }
            if ($invalid || ($busy && $this->apiKeyID > 0 && !isset($data['previous_interaction_id']))) {
                // Key sai đã được chuyển sang riêng tư: gửi lại bằng key khác. Đang nối tiếp hội thoại thì không đổi được key.
                if ($this->apiKeyID <= 0 || isset($data['previous_interaction_id']) || $badKeys >= 20) {
                    return $request;
                }
                if ($busy) {
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + ($error['status'] === 429 ? $this->quota_wait($request, 60) : 60));
                    $busyKeys++;
                    $attempt = 0;
                } else {
                    $badKeys++;
                }
                $this->log_gemini_request_error($apiModel, $request);
                $this->initApi();
                $nextKey = (string) $this->apiKey;
                $nextModel = $nextKey !== '' && $nextKey !== $apiKey ? $this->checkModel($nextKey, $busy ? $wantedModel : $apiModel) : '';
                if ($nextModel === '') {
                    return $request;
                }
                $url = str_replace(['key=' . $apiKey, '/models/' . $apiModel . ':'], ['key=' . $nextKey, '/models/' . $nextModel . ':'], $url);
                if (isset($data['model'])) {
                    $data['model'] = 'models/' . $nextModel;
                }
                $apiKey = $nextKey;
                $apiModel = $nextModel;
                $currentIndex = (int) array_search($apiModel, $models, true);
                continue;
            }
            // Model không còn thì sang model kế, không trừ vào số lần thử vì quá tải.
            $gone = $missing < count($models) && $this->is_gemini_model_missing($request);
            if (!$gone && (!$this->is_gemini_model_unavailable($request) || $attempt >= $maxRotations)) {
                return $request;
            }

            // Tạm tránh model đang quá tải để request kế tiếp không tiếp tục dồn vào đó.
            $this->updateGeminiModelLimit($apiKey, $apiModel, time() + ($gone ? DAY_IN_SECONDS : 60));
            if ($gone) {
                $this->log_gemini_request_error($apiModel, $request);
            }

            $nextModel = '';
            for ($i = 1; $i <= count($models); $i++) {
                $candidateIndex = ($currentIndex + $i) % count($models);
                $candidate       = $models[$candidateIndex];
                $limits          = $this->getGeminiModelLimits($apiKey);
                if ((int) ($limits[$candidate] ?? 0) <= time()) {
                    $nextModel    = $candidate;
                    $currentIndex = $candidateIndex;
                    break;
                }
            }

            if ($nextModel !== '' && !$gone) {
                $nextModel = $this->avoid_busy_model($nextModel, $this->getGeminiModelLimits($apiKey));
                $currentIndex = (int) array_search($nextModel, $models, true);
            }

            if ($nextModel === '' || $nextModel === $apiModel) {
                return $request;
            }

            if ($this->apiKeyID > 0) {
                update_post_meta($this->apiKeyID, 'gemini_model', $currentIndex);
            }

            $url = preg_replace(
                '#/models/[^/:?]+:generateContent#',
                '/models/' . $nextModel . ':generateContent',
                $url
            );
            if (isset($data['model'])) {
                $data['model'] = 'models/' . $nextModel;
            }

            $apiModel = $nextModel;
            $gone ? $missing++ : $attempt++;
        }
    }

    /** Sắp gọi lại sau khi chờ lâu: gia hạn cho bước đang chạy, để cron khác không tưởng bước đã chết mà chạy trùng. */
    private function keep_article_step_alive(): void
    {
        if ((int) ini_get('max_execution_time') > 0 && function_exists('set_time_limit')) {
            @set_time_limit(660);
        }
        $post_id = $this->getGeminiRequestPostId();
        if ($post_id > 0 && (int) get_post_meta($post_id, 'pg_crawl_progress', true) === 1) {
            update_post_meta($post_id, 'pg_crawl_progress_datetime', current_time('mysql', true));
        }
    }

    private function getRequestModel(string $url, array $data): string
    {
        if (!empty($data['model']) && is_string($data['model'])) {
            return preg_replace('#^models/#', '', $data['model']);
        }

        if (preg_match('#/models/([^/:?]+)#', $url, $matches)) {
            return $matches[1];
        }

        return '';
    }

    private function waitForGeminiRequestSlot(string $model): bool
    {
        $interval = function_exists('apply_filters')
            ? (int) apply_filters('spg_gemini_min_request_interval', 6, $model)
            : 6;
        if ($interval <= 0) {
            return true;
        }

        $model_key = $model !== '' ? $model : 'unknown';
        $slot_key = '_spg_gemini_next_' . md5($model_key);
        $lock_key = $slot_key . '_lock';
        $wait_started_at = microtime(true);

        while (true) {
            // Tiến trình khác có thể vừa đổi hoặc xoá hai option này: bỏ bản trong bộ nhớ, nếu không sẽ thấy khoá cũ mãi.
            wp_cache_delete($lock_key, 'options');
            wp_cache_delete($slot_key, 'options');
            $now = microtime(true);
            if (add_option($lock_key, (string) $now, '', 'no')) {
                $next_request = (float) get_option($slot_key, 0);
                $scheduled_at = max($now, $next_request);
                update_option($slot_key, sprintf('%.6F', $scheduled_at + $interval), false);
                delete_option($lock_key);

                $delay = $scheduled_at - microtime(true);
                if ($delay > 0) {
                    usleep((int) ceil($delay * 1000000));
                }
                return true;
            }

            $lock_created_at = (float) get_option($lock_key, 0);
            if ($lock_created_at <= 0 || microtime(true) - $lock_created_at > 15) {
                delete_option($lock_key);
            }
            if (microtime(true) - $wait_started_at > 30) {
                return false;
            }
            usleep(100000);
        }
    }

    private function getGeminiRetryDelay(string $headerText, $responseBody, int $default): int
    {
        foreach (explode("\r\n", $headerText) as $header) {
            if (stripos($header, 'Retry-After:') === 0) {
                $value = trim(substr($header, strlen('Retry-After:')));
                if (is_numeric($value)) {
                    return max(1, (int) ceil((float) $value));
                }

                $retryAt = strtotime($value);
                if ($retryAt !== false) {
                    return max(1, $retryAt - time());
                }
            }
        }

        $response = is_string($responseBody) ? json_decode($responseBody) : null;
        if (isset($response->error->details) && is_array($response->error->details)) {
            foreach ($response->error->details as $detail) {
                if (!isset($detail->retryDelay)) {
                    continue;
                }

                if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*s\s*$/i', (string) $detail->retryDelay, $matches)) {
                    return max(1, (int) ceil((float) $matches[1]));
                }
            }
        }

        // Một số lỗi chỉ ghi thời gian chờ trong câu báo, ví dụ "Please retry in 45s" hoặc "retry in 1m30s".
        if (is_string($responseBody) && preg_match('/retry in (?:(\d+)h)?\s*(?:(\d+)m(?!s))?\s*(?:(\d+(?:\.\d+)?)s)?/i', $responseBody, $found)) {
            $seconds = (int) ($found[1] ?? 0) * HOUR_IN_SECONDS + (int) ($found[2] ?? 0) * MINUTE_IN_SECONDS + (int) ceil((float) ($found[3] ?? 0));
            if ($seconds > 0) {
                return $seconds;
            }
        }

        return $default;
    }

    private function getGeminiQuotaPostId(string $apiKey): int
    {
        $keyHash = hash('sha256', $apiKey);
        if ($this->geminiQuotaPostId > 0 && $this->geminiQuotaKeyHash === $keyHash) {
            return $this->geminiQuotaPostId;
        }

        $this->geminiQuotaPostId = 0;
        $this->geminiQuotaKeyHash = $keyHash;
        if ($this->apiKeyID > 0 && $apiKey === (string) $this->apiKey && get_post($this->apiKeyID)) {
            $this->geminiQuotaPostId = (int) $this->apiKeyID;
            return $this->geminiQuotaPostId;
        }

        $owners = get_posts([
            'post_type' => ['gemini_api', 'post_generation'],
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'meta_query' => [
                'relation' => 'OR',
                ['key' => 'pg_gemini_api_key', 'value' => $apiKey, 'compare' => '='],
                ['key' => 'pg_api_key_content', 'value' => $apiKey, 'compare' => '='],
                ['key' => 'pg_api_key_image', 'value' => $apiKey, 'compare' => '='],
            ],
        ]);
        if (!empty($owners)) {
            $this->geminiQuotaPostId = (int) reset($owners);
            return $this->geminiQuotaPostId;
        }

        $quotaPosts = get_posts([
            'post_type' => 'gemini_api',
            'post_status' => 'private',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'meta_key' => '_spg_gemini_quota_key_hash',
            'meta_value' => $keyHash,
        ]);
        if (!empty($quotaPosts)) {
            $this->geminiQuotaPostId = (int) reset($quotaPosts);
            return $this->geminiQuotaPostId;
        }

        $quotaPostId = wp_insert_post([
            'post_type' => 'gemini_api',
            'post_status' => 'private',
            'post_title' => 'Gemini quota state',
            'post_name' => 'spg-gemini-quota-' . substr($keyHash, 0, 24),
            'post_content' => '',
        ], true);
        if (is_wp_error($quotaPostId) || (int) $quotaPostId <= 0) {
            error_log('Unable to create Gemini quota metadata owner: ' . (is_wp_error($quotaPostId) ? $quotaPostId->get_error_message() : 'invalid post ID'));
            return 0;
        }

        $this->geminiQuotaPostId = (int) $quotaPostId;
        update_post_meta($this->geminiQuotaPostId, '_spg_gemini_quota_key_hash', $keyHash);

        return $this->geminiQuotaPostId;
    }

    private function getGeminiModelLimits(string $apiKey): array
    {
        $quotaPostId = $this->getGeminiQuotaPostId($apiKey);
        if ($quotaPostId <= 0) {
            return [];
        }

        $limits = get_post_meta($quotaPostId, 'gemini_model_limits', true);
        $limits = is_array($limits) ? $limits : [];

        // Migrate old per-key options on first read, then remove the option.
        $legacyOptionKey = 'gemini_' . $apiKey;
        $legacyLimits = get_option($legacyOptionKey, null);
        if (is_array($legacyLimits)) {
            foreach ($legacyLimits as $model => $until) {
                if (is_string($model) && is_numeric($until)) {
                    $limits[$model] = max((int) ($limits[$model] ?? 0), (int) $until);
                }
            }
            update_post_meta($quotaPostId, 'gemini_model_limits', $limits);
            delete_option($legacyOptionKey);
        }

        return $limits;
    }

    private function updateGeminiModelLimit(string $apiKey, string $model, int $limitedUntil): void
    {
        if ($model === '' || $apiKey === '') {
            return;
        }

        $quotaPostId = $this->getGeminiQuotaPostId($apiKey);
        if ($quotaPostId <= 0) {
            error_log('Unable to store Gemini model limit in post meta.');
            return;
        }

        $limits = $this->getGeminiModelLimits($apiKey);
        $limits[$model] = max((int) ($limits[$model] ?? 0), $limitedUntil);
        update_post_meta($quotaPostId, 'gemini_model_limits', $limits);
    }

    private function parseQuotaHeaders($headerText)
    {
        $quotas = [];
        $lines = explode("\r\n", $headerText);
        foreach ($lines as $line) {
            if (stripos($line, 'x-ratelimit-') === 0) {
                list($key, $value) = explode(':', $line, 2);
                $quotas[trim($key)] = trim($value);
            }
        }
        return !empty($quotas) ? $quotas : null;
    }

    private function handleErrorResponse($response, $apiKey, $apiModel, $apiModelIndex, $defaultSeconds = 60)
    {
        if (is_string($response)) {
            $decoded = json_decode($response);
            $response = is_object($decoded) ? $decoded : null;
        } elseif (is_array($response)) {
            $response = json_decode((string) wp_json_encode($response));
        }

        $api_error = is_object($response) && is_object($response->error ?? null)
            ? $response->error
            : null;
        $errorCode = is_object($api_error)
            ? (string) ($api_error->code ?? $api_error->status ?? '')
            : '';
        $errorMessage = is_object($api_error) ? (string) ($api_error->message ?? '') : '';
        if ($errorMessage === '' && is_object($response)) {
            $errorMessage = (string) ($response->promptFeedback->blockReason
                ?? $response->candidates[0]->finishReason
                ?? $response->message
                ?? '');
        }
        if ($errorMessage === '' && $response === null) {
            $errorMessage = 'Empty or invalid Gemini response body';
        }
        $errorMessage = preg_replace('/\s+/', ' ', trim($errorMessage));
        $errorMessage = function_exists('mb_substr')
            ? mb_substr($errorMessage, 0, 240, 'UTF-8')
            : substr($errorMessage, 0, 240);

        error_log(sprintf(
            'API Gemini error - post_id=%d model=%s status=%s message=%s',
            $this->getGeminiRequestPostId(),
            $apiModel,
            $errorCode !== '' ? $errorCode : (is_object($response) ? (string) ($response->status ?? 'unknown') : 'unknown'),
            $errorMessage !== '' ? $errorMessage : 'Unknown Gemini error'
        ));

        $timePlus = $defaultSeconds;
        $status_code = 0;
        if (isset($response->error->code) && in_array($response->error->code, [429, 403, 400])) {
            $status_code = $response->error->code;
            if (isset($response->details) && isset($response->details[2]->retryDelay)) {
                $newTime = intval($response->details[2]->retryDelay);
                if ($newTime > 0) {
                    $timePlus = $newTime;
                }
            }

            if (in_array($response->error->code, [403, 400])) {
                $logs = get_post_meta($this->apiKeyID, 'error_log', true);
                if (!is_array($logs)) {
                    $logs = [];
                }
                $logs[] = date('d/m/Y');
                update_post_meta($this->apiKeyID, 'error_log', $logs);
                $timePlus = self::refused_wait((int) $response->error->code);
            } else {
                $timePlus = $this->quota_wait(['response' => wp_json_encode($response)], 60);
                $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $timePlus);
            }
        }

        $this->setLimitApi($timePlus, $apiModel, $apiKey, $status_code);
        $currentTime = current_time('mysql');
        wp_update_post([
            'ID' => $this->apiKeyID,
            'post_date' => $currentTime,
            'post_date_gmt' => get_gmt_from_date($currentTime),
        ]);
        $this->switcher_model($apiModelIndex);
    }

    public function handleKeyword($keyword)
    {
        if (mb_strpos($keyword, '(Không chèn vào bài viết)') !== false) {
            return '';
        }

        // $keyword = preg_replace('/\s*-\s*\d+.*$/u', '', $keyword);
        return trim(preg_replace('/\s+[-–—]\s*\d[\d.,]*\s*$/u', '', $keyword));
        // return trim($keyword);
    }

    public function checkModel($apiKey = '', $apiModel = '', $activeSearch = false)
    {
        // Token nhiều AI không nối tiếp hội thoại Gemini: trả rỗng để bước gọi gửi lại đủ ngữ cảnh.
        if (!$apiKey || strpos((string) $apiKey, self::$aiTokenPrefix) === 0) {
            return '';
        }

        if ($activeSearch) {
            $allModels = [$this->setApiGoogleSearch()];
        } else {
            $allModels = $this->list_model();
        }

        $this->checkApi($apiKey);

        $quota = $this->getGeminiModelLimits($apiKey);

        if ($apiModel) {
            $limitedUntil = isset($quota[$apiModel]) ? $quota[$apiModel] : 0;
            if ($limitedUntil <= time()) {
                return $activeSearch ? $apiModel : $this->avoid_busy_model($apiModel, $quota);
            }
        }

        foreach ($allModels as $model) {
            if ($model === $apiModel) {
                continue;
            }
            $limitedUntil = isset($quota[$model]) ? $quota[$model] : 0;
            if ($limitedUntil <= time()) {
                return $activeSearch ? $model : $this->avoid_busy_model($model, $quota);
            }
        }

        return '';
    }

    public function list_model($model = -1)
    {
        $models = self::aiModels('gemini');
        // Model cuối danh sách mặc định viết dài gần gấp đôi yêu cầu và hay tự thêm số liệu.
        if ($this->skipWeakestModel && $models === self::defaultAiModels()['gemini']) {
            array_pop($models);
        }

        if ($model < 0) {
            return $models;
        }

        return isset($models[$model]) ? $models[$model] : '';
    }

    public function current_model($type = 'index')
    {
        $model = '';
        if ($this->apiKeyID > 0) {
            $model = intval(get_post_meta($this->apiKeyID, 'gemini_model', true));
            if ($type === 'name') {
                return $this->list_model($model);
            }
        }

        return $model;
    }

    public function switcher_model($currentModel = 0)
    {
        if ($this->apiKeyID > 0) {
            $currentModel = intval($currentModel);
            $totalModels = count($this->list_model());
            if ($currentModel < 0) {
                $currentModel = 0;
            } elseif ($currentModel >= $totalModels - 1) {
                $currentModel = 0;
            } else {
                $currentModel++;
            }
            update_post_meta($this->apiKeyID, 'gemini_model', $currentModel);
        }
    }

    private function setApiGoogleSearch()
    {
        return $this->getAPI ? 'gemini-2.5-flash' : 'gemini-3.8-flash';
    }

    /** Google limits access to Gemini 2.5 for newer projects. Cache observed
     * eligibility per API key, since creation dates and apiKeyID cannot prove it.
     */
    private function getGeminiLegacySearchAccess(string $apiKey, string $model): string
    {
        $state = get_transient('spg_search_25_' . hash('sha256', $model . ':' . $apiKey));
        return in_array($state, ['allowed', 'denied'], true) ? $state : 'unknown';
    }

    private function setGeminiLegacySearchAccess(string $apiKey, string $model, string $state): void
    {
        if ($apiKey === '' || !in_array($state, ['allowed', 'denied'], true)) {
            return;
        }
        set_transient('spg_search_25_' . hash('sha256', $model . ':' . $apiKey), $state, 30 * DAY_IN_SECONDS);
    }

    /** Prefer keys that have actually run 2.5. Try at most a few unknown keys
     * from the configured pool when no eligible key is known.
     */
    private function getGeminiLegacySearchCandidates(string $preferredKey, string $model): array
    {
        $keys = [];
        if ($preferredKey !== '' && $preferredKey !== 'default') {
            $keys[] = $preferredKey;
        }
        $postIds = get_posts([
            'post_type' => 'gemini_api',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'suppress_filters' => true,
            'no_found_rows' => true,
            'meta_query' => [
                'relation' => 'OR',
                ['key' => 'pg_api_provider', 'compare' => 'NOT EXISTS'],
                ['key' => 'pg_api_provider', 'value' => 'gemini'],
            ],
        ]);
        foreach ((array) $postIds as $postId) {
            $key = trim((string) get_post_meta((int) $postId, 'pg_gemini_api_key', true));
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        $allowed = [];
        $unknown = [];
        foreach (array_unique($keys) as $key) {
            if (strpos($key, 'AQ') === 0) {
                continue;
            }
            $access = $this->getGeminiLegacySearchAccess($key, $model);
            if ($access === 'allowed') {
                $allowed[] = $key;
            } elseif ($access === 'unknown') {
                $unknown[] = $key;
            }
        }
        return array_merge($allowed, $unknown);
    }

    private function resolveApiModel(&$apiKey, &$apiModel, $oldModel = '')
    {
        $allModels = $this->list_model();
        if ($apiModel) {
            $availableModel = $this->checkModel($apiKey, $apiModel);
            if ($availableModel !== '') {
                $apiModel = $availableModel;
                return false;
            }

            return true;
        }
        $apiModel   = $this->checkModel($apiKey, $apiModel);
        if ($this->apiKey <= 0 && $apiModel) {
            return false;
        }

        $check = false;

        if (!$apiModel) {
            $check = true;

            if (!$oldModel) {
                $loop = true;
                while ($loop) {
                    $apiKey = $this->checkApi('');

                    if ($apiKey !== '') {
                        $apiModel = $this->checkModel($apiKey, $oldModel);
                    }

                    if ($apiKey === '' || $apiModel) {
                        $loop = false;
                    }
                }

                if ($apiModel) {
                    $check = false;
                }
            }
        }

        return $check;
    }

    public function api_models_config_high($apiModel)
    {
        $array = [
            'gemini-3.6-flash',
            'gemini-3.5-flash',
            'gemini-3-flash-preview',
            'gemini-3.1-flash-lite',
            'gemini-3.1-flash-lite-preview',
            'gemini-3.5-flash-lite'
        ];
        return in_array($apiModel, $array) ? true : false;
    }

    public function generate_content_AI(array $contents, $addonPrompts = [], $modelPrompts = [], $systemInstruction = '', array $tools = [])
    {
        $this->keepAgnesOnly();
        if ($this->hasProviderChain()) {
            return $this->runProviderChain(__FUNCTION__, func_get_args());
        }

        $apiModelIndex = $this->current_model();
        $apiModel = $this->getAPI ? ($this->default_model ?: $this->current_model('name')) : 'gemini-2.5-pro';
        $apiKey = $this->checkApi($this->apiKey);
        $useSearch = !empty($tools['search']);
        if (!$apiKey && (!$useSearch || !$this->getAPI)) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return !empty($tools['return_grounding_metadata'])
                ? ['error' => ['code' => 'api_not_available', 'message' => 'No Gemini API key available']]
                : 'No response returned!';
        }
        if ($useSearch) {
            $apiModel = $this->setApiGoogleSearch();
            if (!empty($tools['search_model']) && in_array($tools['search_model'], [
                'gemini-2.5-flash',
                'gemini-2.5-flash-lite',
                'gemini-3.8-flash'
            ], true)) {
                $apiModel = $tools['search_model'];
            }
        }
        if (!$useSearch) {
            $oldModel   = $apiModel;
            $checkModel = $this->resolveApiModel($apiKey, $apiModel, $oldModel);
            if ($checkModel) {
                error_log('Không còn Model khả dụng' . $this->getOriginLabel());
                return 'No response returned!';
            }
        }

        $fullPrompts = [];

        if (!empty($modelPrompts)) {
            $fullPrompts[] = [
                'role' => 'model',
                'parts' => array_map(function ($text) {
                    return ['text' => $this->normalizeText($text)];
                }, $modelPrompts),
            ];
        }

        $contentPart = array_map(function ($text) {
            return ['text' => $this->normalizeText($text)];
        }, (array) $contents);
        $fullPrompts[] = [
            'role' => 'user',
            'parts' => $contentPart,
        ];

        if (!empty($addonPrompts) && is_array($addonPrompts)) {
            $fullPrompts[] = [
                'role' => 'user',
                'parts' => array_map(function ($text) {
                    return ['text' => $this->normalizeText($text)];
                }, $addonPrompts),
            ];
        }

        $data = ['contents' => $fullPrompts];
        if ($this->api_models_config_high($apiModel)) {
            $data['generationConfig'] = ['thinkingConfig' => ['thinkingLevel' => 'HIGH']];
        }

        $data['tools'] = [];
        if (isset($tools['url']) && $tools['url']) {
            $data['tools'][] = [
                'urlContext' => new stdClass(),
            ];
        }
        if (isset($tools['search']) && $tools['search']) {
            $data['tools'][] = [
                'google_search' => new stdClass(),
            ];
        }

        if (trim($systemInstruction) !== '') {
            $data['system_instruction'] = ['parts' => [['text' => trim($systemInstruction)]]];
        }

        $legacySearch = $useSearch && $this->getAPI
            && in_array($apiModel, ['gemini-2.5-flash', 'gemini-2.5-flash-lite'], true);
        if ($legacySearch) {
            $request = null;
            $attempts = 0;
            foreach ($this->getGeminiLegacySearchCandidates((string) $apiKey, $apiModel) as $candidateKey) {
                // Switching keys here also keeps quota metadata attached to the
                // actual key rather than the originally selected post.
                $this->checkApi($candidateKey);
                $limits = $this->getGeminiModelLimits($candidateKey);
                if ((int) ($limits[$apiModel] ?? 0) > time()) {
                    continue;
                }
                if ($attempts >= 3) {
                    break;
                }
                $attempts++;
                $apiKey = $candidateKey;
                $url = sprintf('%s/models/%s:generateContent?key=%s', $this->apiURL, $apiModel, $apiKey);
                $request = $this->sendJsonRequest($url, $data);
                if ($request['success']) {
                    $this->setGeminiLegacySearchAccess($apiKey, $apiModel, 'allowed');
                    break;
                }
                $error = $this->gemini_request_error($request);
                if ($error['status'] === 404) {
                    $this->setGeminiLegacySearchAccess($apiKey, $apiModel, 'denied');
                    error_log('Gemini 2.5 Search is unavailable for this key/project; caching access denial');
                    continue;
                }
                if ($error['status'] === 429) {
                    $this->updateGeminiModelLimit(
                        $apiKey,
                        $apiModel,
                        time() + $this->quota_wait($request, 60)
                    );
                    continue;
                }
                // Invalid credentials and other request errors are not evidence
                // that the project lacks legacy 2.5 model access.
                break;
            }
            if ($request === null) {
                $message = 'No configured Gemini API key has available Gemini 2.5 Search access/quota. Google restricts 2.5 for new projects.';
                return !empty($tools['return_grounding_metadata'])
                    ? ['error' => ['code' => 'legacy_search_unavailable', 'message' => $message, 'model' => $apiModel]]
                    : 'No response returned!';
            }
        } else {
            if (!$apiKey) {
                return !empty($tools['return_grounding_metadata'])
                    ? ['error' => ['code' => 'api_not_available', 'message' => 'No Gemini API key available']]
                    : 'No response returned!';
            }
            $url = sprintf('%s/models/%s:generateContent?key=%s', $this->apiURL, $apiModel, $apiKey);
            $request = $useSearch
                ? $this->sendJsonRequest($url, $data)
                : $this->send_json_request_with_model_rotation($url, $data, $apiKey, $apiModel);
        }
        $response = json_decode((string) ($request['response'] ?? ''));

        if (!$request['success']) {
            $this->log_gemini_request_error($apiModel, $request);
            $error = $this->gemini_request_error($request);
            if ($error['code'] !== '') {
                $timePlus = 60 * 3;
                $status_code = $error['status'];
                if ($error['status'] === 429) {
                    $timePlus = $this->quota_wait($request, 60);
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $timePlus);
                }
                if ($useSearch && in_array($error['status'], [400, 403, 404], true)) {
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + 600);
                    $status_code = 0;
                    $timePlus = 60;
                }
                if (!$useSearch && in_array($error['status'], [403, 400], true)) {
                    $logs = get_post_meta($this->apiKeyID, 'error_log', true);
                    if (!is_array($logs)) {
                        $logs = [];
                    }
                    $logs[] = date('d/m/Y');
                    update_post_meta($this->apiKeyID, 'error_log', $logs);
                    $timePlus = self::refused_wait((int) $error['status']);
                }
                $this->setLimitApi($timePlus, $apiModel, $apiKey, $status_code);
            }
            if (!empty($tools['return_grounding_metadata'])) {
                return ['error' => [
                    'code' => $error['code'] !== '' ? $error['code'] : 'request_failed',
                    'message' => $error['message'] !== '' ? $error['message'] : 'Gemini Search request failed',
                    'status' => $error['status'],
                    'model' => $apiModel,
                ]];
            }
            return 'No response returned!';
        }

        $text = '';
        foreach (($response->candidates[0]->content->parts ?? []) as $part) {
            if (!empty($part->thought)) {
                continue;
            }
            if (isset($part->text)) {
                $text .= $part->text;
            }
        }

        if ($text !== '') {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');

            if (!$useSearch && get_post_meta($this->apiKeyID, 'error_log', true)) {
                delete_post_meta($this->apiKeyID, 'error_log');
            }

            if (!empty($tools['return_grounding_metadata'])) {
                $metadata = $response->candidates[0]->groundingMetadata ?? null;
                return [
                    'text'              => $text,
                    'key'               => $apiKey,
                    'model'             => $apiModel,
                    'groundingMetadata' => $metadata ? (json_decode((string) wp_json_encode($metadata), true) ?: []) : [],
                ];
            }
            return $text;
        }

        if ($useSearch) {
            return !empty($tools['return_grounding_metadata'])
                ? ['error' => ['code' => 'no_search_text', 'message' => 'Gemini Search returned no text', 'model' => $apiModel]]
                : 'No response returned!';
        }
        $this->handleErrorResponse($response, $apiKey, $apiModel, $apiModelIndex);
        return 'No response returned!';
    }

    public function generate_content_image_AI($contents, $imageData, $systemInstruction = '')
    {
        $this->keepAgnesOnly();
        if ($this->hasProviderChain()) {
            return $this->runProviderChain(__FUNCTION__, func_get_args());
        }

        $apiModelIndex = $this->current_model();
        $apiModel = $this->getAPI ? ($this->default_model ?: $this->current_model('name')) : 'gemini-2.5-pro';
        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return 'No response returned!';
        }

        $oldModel   = $apiModel;
        $checkModel = $this->resolveApiModel($apiKey, $apiModel, $oldModel);
        if ($checkModel) {
            error_log('Không còn Model khả dụng' . $this->getOriginLabel());
            return 'No response returned!';
        }

        $url = sprintf('%s/models/%s:generateContent?key=%s', $this->apiURL, $apiModel, $apiKey);
        $contentPart = [];
        if (is_array($imageData) && !empty($imageData) && isset($imageData['mimeType'], $imageData['data'])) {
            $contentPart[] = ['inlineData' => ['mimeType' => $imageData['mimeType'], 'data' => $imageData['data']]];
        }

        foreach ((array) $contents as $text) {
            $contentPart[] = ['text' => $this->normalizeText($text)];
        }

        $data = ['contents' => [['role' => 'user', 'parts' => $contentPart]]];
        if ($this->api_models_config_high($apiModel)) {
            $data['generationConfig'] = ['thinkingConfig' => ['thinkingLevel' => 'HIGH']];
        }

        if (trim($systemInstruction) !== '') {
            $data['system_instruction'] = ['parts' => [['text' => trim($systemInstruction)]]];
        }

        $request = $this->sendJsonRequest($url, $data);
        $response = json_decode((string) ($request['response'] ?? ''));

        if (!$request['success']) {
            $this->log_gemini_request_error($apiModel, $request);
            $error = $this->gemini_request_error($request);
            if ($error['code'] !== '') {
                $timePlus = 60 * 3;
                $status_code = $error['status'];
                if ($error['status'] === 429) {
                    $timePlus = $this->quota_wait($request, 60);
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $timePlus);
                } elseif (in_array($error['status'], [403, 400], true)) {
                    $logs = get_post_meta($this->apiKeyID, 'error_log', true);
                    if (!is_array($logs)) {
                        $logs = [];
                    }
                    $logs[] = date('d/m/Y');
                    update_post_meta($this->apiKeyID, 'error_log', $logs);
                    $timePlus = self::refused_wait((int) $error['status']);
                }
                $this->setLimitApi($timePlus, $apiModel, $apiKey, $status_code);
            }
            return 'No response returned!';
        }

        if (isset($response->candidates[0]->content->parts[0]->text)) {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');
            delete_post_meta($this->apiKeyID, 'error_log');
            return $response->candidates[0]->content->parts[0]->text;
        }

        $this->handleErrorResponse($response, $apiKey, $apiModel, $apiModelIndex);
        return 'No response returned!';
    }

    public function generate_content_AI_v3($contents = [], $systemInstruction = '', $interactionId = '', $activeSearch = false, $debug = false)
    {
        $this->keepAgnesOnly();
        if ($this->hasProviderChain()) {
            return $this->runProviderChain(__FUNCTION__, func_get_args());
        }

        $apiModel = $this->getAPI ? $this->default_model : 'gemini-2.5-pro';
        $apiKey = $this->checkApi($this->apiKey);

        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'api_not_available', 'message' => 'No response returned!']];
        }

        // Route Google Search through generateContent, where Gemini 2.5 Flash
        // supports free-tier grounding and returns groundingMetadata.
        if ($activeSearch && $this->getAPI && substr($apiKey, 0, 2) !== 'AQ') {
            $result = $this->generate_content_AI((array) $contents, [], [], $systemInstruction, [
                'search' => true,
                'return_grounding_metadata' => true,
            ]);
            if (is_array($result) && isset($result['error'])) {
                return $result;
            }
            if (!is_array($result) || trim((string) ($result['text'] ?? '')) === '') {
                return ['error' => ['code' => 'invalid_search_response', 'message' => 'No search response returned']];
            }
            return [
                'id' => '',
                'key' => $result['key'] ?? $this->apiKey,
                'model' => $result['model'] ?? $this->setApiGoogleSearch(),
                'text' => $result['text'],
                'groundingMetadata' => $result['groundingMetadata'] ?? [],
            ];
        }
        if ($activeSearch && substr($apiKey, 0, 2) === 'AQ') {
            return ['error' => [
                'code' => 'search_not_supported',
                'message' => 'Google Search grounding requires a Google Gemini API key',
            ]];
        }

        if ($this->apiKeyID > 0) {
            if (!$activeSearch) {
                $oldModel   = $apiModel;
                // error_log("Đang xử dụng model: " . $oldModel);
                $checkModel = $this->resolveApiModel($apiKey, $apiModel, $oldModel);
                if ($checkModel) {
                    error_log('Không còn Model khả dụng' . $this->getOriginLabel());
                    return ['error' => ['code' => 'full_quota_limit', 'message' => 'No response returned!']];
                }
            }
        } elseif (!$apiModel) {
            $apiModel = $this->list_model()[0];
        }

        // var_dump($apiModel);
        $url = sprintf('%s/interactions/?key=%s', $this->apiURL, $apiKey);
        $generationConfig = ['temperature' => 1];
        if ($this->api_models_config_high($apiModel)) {
            $generationConfig['thinking_level'] = 'high';
        }

        $prompts = array_map(function ($prompt) {
            return ['type' => 'text', 'text' => $prompt];
        }, (array) $contents);

        $data = [
            'model' => "models/{$apiModel}",
            'input' => $prompts,
            'generation_config' => $generationConfig,
        ];
        if ($activeSearch) {
            $data['tools'] = [['type' => 'google_search']];
        }

        if ($interactionId) {
            $data['previous_interaction_id'] = $interactionId;
        }

        if ($systemInstruction !== '') {
            $data['system_instruction'] = $systemInstruction;
        }

        // error_log('API Gemini (' . $apiKey . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');

        $request = $this->send_json_request_with_model_rotation($url, $data, $apiKey, $apiModel);
        $response = json_decode((string) ($request['response'] ?? ''));

        if (!$request['success']) {
            $this->log_gemini_request_error($apiModel, $request);
            $error = $this->gemini_request_error($request);
            if ($error['code'] !== '') {
                $timePlus = 60;
                if ($error['status'] === 429 || $error['code'] === 'too_many_requests') {
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $this->quota_wait($request, 60));
                    $this->setLimitApi($timePlus, $apiModel);
                }
                return ['error' => ['code' => $error['code'], 'message' => $error['message']]];
            }
            return ['error' => ['code' => 'fail', 'message' => $request['error']]];
        }

        $content = '';
        $check = false;
        if (isset($response->status) && $response->status === 'completed' && isset($response->steps)) {
            if ($debug) {
                var_dump('<pre>', $response, '</pre>');
            }
            foreach ($response->steps as $step) {
                if (!isset($step->content)) {
                    continue;
                }
                foreach ($step->content as $part) {
                    if (isset($part->type) && $part->type === 'text') {
                        $content = $part->text;
                        $check = true;
                    }
                }
            }
        }

        error_log('API Gemini completed - model=' . $apiModel . ' status=' . ($response->status ?? 'completed') . ' message=OK');
        if ($check && $content) {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');
            delete_post_meta($this->apiKeyID, 'error_log');
            return [
                'id' => isset($response->id) ? $response->id : '',
                'key' => $apiKey,
                'model' => $apiModel,
                'text' => $content,
                'full' => $response,
            ];
        } else {
            error_log('API Gemini error - model=' . $apiModel . ' status=' . ($response->status ?? 'invalid_response') . ' message=No text content returned');
        }

        return ['error' => ['code' => 'fail', 'message' => 'No response returned!']];
    }

    public function generate_content_AI_v4($prompts = [], $systemInstruction = '', $interactionId = '', $tools = [], $debug = false)
    {
        $apiModel = $this->getAPI ? $this->default_model : 'gemini-2.5-pro';
        $apiKey = $this->checkApi($this->apiKey);

        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'api_not_available', 'message' => 'No response returned!']];
        }

        $activeSearch = (isset($tools['search']) && $tools['search']) ? true : false;

        if ($this->apiKeyID > 0) {
            if ($activeSearch) {
                $activeSearch = substr($apiKey, 0, 2) !== 'AQ';
                if ($activeSearch) {
                    $apiModel = $this->setApiGoogleSearch();
                }
            }
            $oldModel   = $apiModel;
            // error_log("Đang xử dụng model: " . $oldModel);
            $checkModel = $this->resolveApiModel($apiKey, $apiModel, $oldModel);
            if ($checkModel) {
                error_log('Không còn Model khả dụng' . $this->getOriginLabel());
                return ['error' => ['code' => 'full_quota_limit', 'message' => 'No response returned!']];
            }
        } elseif (!$apiModel) {
            $apiModel = $this->list_model()[0];
        }

        // var_dump($apiModel);
        $url = sprintf('%s/interactions/?key=%s', $this->apiURL, $apiKey);
        $generationConfig = ['temperature' => 1];
        if ($this->api_models_config_high($apiModel)) {
            $generationConfig['thinking_level'] = 'high';
        }

        if (is_array($prompts)) {
            foreach ($prompts as $i => $part) {
                if (!is_array($part)) {
                    continue;
                }
                $pType = $part['type'] ?? '';
                if ($pType !== 'image' && $pType !== 'video') {
                    continue;
                }

                // Truyền bằng URI (Files API) -> giữ nguyên
                if (!empty($part['uri'])) {
                    continue;
                }

                $mediaData = (string) ($part['data'] ?? '');

                // Tách prefix data URI nếu có (data:image/png;base64,...)
                if (preg_match('#^data:([\w/+.-]+);base64,#', $mediaData, $m)) {
                    if (empty($part['mime_type'])) {
                        $part['mime_type'] = $m[1];
                    }
                    $mediaData = substr($mediaData, strlen($m[0]));
                }

                if ($mediaData === '') {
                    error_log('API Gemini Omni *Part ' . $pType . ' thiếu data/uri* (index ' . $i . ')');
                    return ['error' => ['code' => 'invalid_media', 'message' => 'Part ' . $pType . ' thiếu data hoặc uri']];
                }

                // Thiếu mime_type -> tự detect (image) hoặc dùng mặc định
                if (empty($part['mime_type'])) {
                    $mime = '';
                    if ($pType === 'image' && class_exists('finfo')) {
                        $raw = base64_decode($mediaData, true);
                        if ($raw !== false) {
                            $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($raw);
                        }
                    }
                    if ($pType === 'image') {
                        $part['mime_type'] = strpos($mime, 'image/') === 0 ? $mime : 'image/jpeg';
                    } else {
                        $part['mime_type'] = 'video/mp4';
                    }
                }

                $part['data'] = $mediaData;
                $prompts[$i] = $part;
            }
        }

        $data = [
            'model' => "models/{$apiModel}",
            'input' => $prompts,
            'generation_config' => $generationConfig,
        ];
        $data['tools'] = [];
        if ($activeSearch) {
            $data['tools'][] = [
                'type' => 'google_search',
            ];
        }

        if (!empty($tools['url'])) {
            $data['tools'][] = [
                'type' => 'url_context',
            ];
        }

        if ($interactionId) {
            $data['previous_interaction_id'] = $interactionId;
        }

        if ($systemInstruction !== '') {
            $data['system_instruction'] = $systemInstruction;
        }

        // var_dump('<pre>', $data, '</pre>');
        // return ['error' => ['code' => 'fail', 'message' => 'No response returned!']];

        // error_log('API Gemini (' . $apiKey . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');

        $request = $this->send_json_request_with_model_rotation($url, $data, $apiKey, $apiModel);
        $response = json_decode((string) ($request['response'] ?? ''));

        if (!$request['success']) {
            $this->log_gemini_request_error($apiModel, $request);
            $error = $this->gemini_request_error($request);
            if ($error['code'] !== '') {
                $timePlus = 60;
                if ($error['status'] === 429 || $error['code'] === 'too_many_requests') {
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $this->quota_wait($request, 60));
                    $this->setLimitApi($timePlus, $apiModel);
                }
                return ['error' => ['code' => $error['code'], 'message' => $error['message']]];
            }
            return ['error' => ['code' => 'fail', 'message' => $request['error']]];
        }

        $content = '';
        $check = false;
        if (isset($response->status) && $response->status === 'completed' && isset($response->steps)) {
            if ($debug) {
                var_dump('<pre>', $response, '</pre>');
            }
            foreach ($response->steps as $step) {
                if (!isset($step->content)) {
                    continue;
                }
                foreach ($step->content as $part) {
                    if (isset($part->type) && $part->type === 'text') {
                        $content = $part->text;
                        $check = true;
                    }
                }
            }
        }

        error_log('API Gemini completed - model=' . $apiModel . ' status=' . ($response->status ?? 'completed') . ' message=OK');
        if ($check && $content) {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');
            delete_post_meta($this->apiKeyID, 'error_log');
            return [
                'id' => isset($response->id) ? $response->id : '',
                'key' => $apiKey,
                'model' => $apiModel,
                'text' => $content,
                'full' => $response,
            ];
        } else {
            error_log('API Gemini error - model=' . $apiModel . ' status=' . ($response->status ?? 'invalid_response') . ' message=No text content returned');
        }

        return ['error' => ['code' => 'fail', 'message' => 'No response returned!']];
    }

    public function generate_content_image_AI_v3(array $contents, array $imageData = [], $systemInstruction = '', $interactionId = '')
    {
        $this->keepAgnesOnly();
        if ($this->hasProviderChain()) {
            return $this->runProviderChain(__FUNCTION__, func_get_args());
        }

        $apiModel = $this->getAPI ? ($this->default_model ?: $this->current_model('name')) : 'gemini-2.5-pro';
        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'api_not_available', 'message' => 'No response returned!']];
        }

        $oldModel = $apiModel;
        $checkModel = $this->resolveApiModel($apiKey, $apiModel, $oldModel);
        if ($checkModel) {
            error_log('Không còn Model khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'full_quota_limit', 'message' => 'No response returned!']];
        }

        $url = sprintf('%s/interactions/?key=%s', $this->apiURL, $apiKey);
        $generationConfig = ['temperature' => 1];
        if ($this->api_models_config_high($apiModel)) {
            $generationConfig['thinking_level'] = 'high';
        }

        $prompts = array_map(function ($prompt) {
            return ['type' => 'text', 'text' => $prompt];
        }, (array) $contents);

        if (!empty($imageData)) {
            $prompts[] = [
                'type' => 'image',
                'mime_type' => $imageData['mimeType'],
                'data' => $imageData['data'],
            ];
        }

        $data = [
            'model' => "models/{$apiModel}",
            'input' => $prompts,
            'generation_config' => $generationConfig,
        ];

        if ($interactionId) {
            $data['previous_interaction_id'] = $interactionId;
        }

        if ($systemInstruction !== '') {
            $data['system_instruction'] = $systemInstruction;
        }

        $request = $this->sendJsonRequest($url, $data);
        $response = json_decode((string) ($request['response'] ?? ''));

        if (!$request['success']) {
            $this->log_gemini_request_error($apiModel, $request);
            $error = $this->gemini_request_error($request);
            if ($error['code'] !== '') {
                $timePlus = 60;
                if ($error['status'] === 429 || $error['code'] === 'too_many_requests') {
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $this->quota_wait($request, 60));
                }
                $this->setLimitApi($timePlus, $apiModel);
                return ['error' => ['code' => $error['code'], 'message' => $error['message']]];
            }
            return ['error' => ['code' => 'fail', 'message' => $request['error']]];
        }

        $content = '';
        $check = false;
        if (isset($response->status) && $response->status === 'completed' && isset($response->steps)) {
            foreach ($response->steps as $step) {
                if (!isset($step->content)) {
                    continue;
                }
                foreach ($step->content as $part) {
                    if (isset($part->type) && $part->type === 'text') {
                        $content = $part->text;
                        $check = true;
                    }
                }
            }
        }

        if ($check && $content) {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');
            delete_post_meta($this->apiKeyID, 'error_log');
            return [
                'id' => isset($response->id) ? $response->id : '',
                'key' => $apiKey,
                'model' => $apiModel,
                'text' => $content,
            ];
        }

        return ['error' => ['code' => 'fail', 'message' => 'No response returned!']];
    }

    public function generate_video_AI_v3(string $prompt, array $source)
    {
        $apiModel = $this->getAPI ? ($this->default_model ?: $this->current_model('name')) : 'gemini-2.5-pro';
        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'api_not_available', 'message' => 'No response returned!']];
        }

        $apiModel = 'veo-3.1-generate-preview';
        $url = sprintf('%s/models/%s:predictLongRunning?key=%s', $this->apiURL, $apiModel, $apiKey);

        $data = [
            'instances' => [[
                'prompt' => $prompt,
                'video' => [
                    'inlineData' => [
                        'mimeType' => 'video/mp4',
                        'data' => $source['data'],
                    ],
                ],
            ]],
            'parameters' => [
                'personGeneration' => 'dont_allow',
                'aspectRatio' => '16:9',
                'sampleCount' => 1,
                'durationSeconds' => 8,
                'resolution' => '720p',
            ],
        ];

        if (!$this->waitForGeminiRequestSlot($apiModel)) {
            return ['error' => 'Unable to reserve a Gemini API request slot.'];
        }
        $payload = json_encode($data);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-goog-api-key: {$apiKey}"],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 300,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($error) {
            return ['error' => 'Request error: ' . $error];
        }

        $response = json_decode($response, true);
        if (empty($response['name'])) {
            return ['error' => 'Không lấy được operation name từ response khởi tạo.', 'raw' => $response];
        }

        $opName = $response['name'];
        $maxAttempts = 60;
        $attempt = 0;
        while ($attempt < $maxAttempts) {
            $statusUrl = "https://generativelanguage.googleapis.com/v1beta/{$opName}?key={$apiKey}";
            if (!$this->waitForGeminiRequestSlot($apiModel)) {
                return ['error' => 'Unable to reserve a Gemini API request slot.', 'op_name' => $opName];
            }
            $opCheck = veo_curl_get($statusUrl);

            if (!empty($opCheck['done'])) {
                $samples = $opCheck['response']['generateVideoResponse']['generatedSamples'] ?? [];
                if (empty($samples)) {
                    return ['error' => 'Operation done nhưng không có generatedSamples.', 'raw' => $opCheck];
                }

                $downloaded = [];
                foreach ($samples as $i => $sample) {
                    $videoUrl = $sample['video']['uri'] ?? '';
                    if (!$videoUrl) {
                        continue;
                    }
                    $outputPath = sys_get_temp_dir() . "/video_{$i}.mp4";
                    $ok = $this->veo_download_video($videoUrl, $apiKey, $outputPath);
                    $downloaded[] = [
                        'index' => $i,
                        'video_url' => $videoUrl,
                        'output_path' => $ok ? $outputPath : null,
                        'success' => $ok,
                    ];
                }

                return ['done' => true, 'samples' => $downloaded];
            }

            $attempt++;
            error_log("Video {$opName} chưa xong. Kiểm tra lại sau 10 giây... (lần {$attempt})");
            sleep(10);
        }

        return ['error' => 'Timeout — operation chưa done sau ' . ($maxAttempts * 10) . ' giây.', 'op_name' => $opName];
    }

    public function veo_download_video(string $videoUrl, string $apiKey, string $outputPath): bool
    {
        $separator = str_contains($videoUrl, '?') ? '&' : '?';
        $fullUrl = "{$videoUrl}{$separator}key={$apiKey}";

        $fp = fopen($outputPath, 'wb');
        if (!$fp) {
            return false;
        }

        $ch = curl_init($fullUrl);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 300,
        ]);

        $ok = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if ($err || !$ok) {
            error_log("Lỗi tải video: {$err}");
            return false;
        }

        return true;
    }

    public function generate_audio_AI($content, $voiceName = '', $style = '')
    {
        $apiKey = $this->checkApi($this->apiKey);
        $apiModelIndex = $this->current_model();
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'fail', 'message' => 'Không còn API Gemini khả dụng' . $this->getOriginLabel()]];
        }

        $voiceName = trim($voiceName) ?: 'Achird';
        // $apiModel = 'gemini-2.5-flash-preview-tts';
        $apiModel = 'gemini-3.8-flash-tts';
        $url = sprintf('%s/models/%s:streamGenerateContent?key=%s', $this->apiURL, $apiModel, $apiKey);

        $data = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $this->normalizeText($content)]],
                ]
            ],
            'generationConfig' => [
                'responseModalities' => ['audio'],
                'speech_config' => [
                    'voice_config' => [
                        'prebuilt_voice_config' => ['voice_name' => $voiceName],
                    ],
                ],
            ],
        ];
        if ($style) {
            $data['contents'][0]['parts'][0]['speechMetadata'] = [
                'style' => $style,
            ];
        }

        $request = $this->sendJsonRequest($url, $data);
        if (!$request['success']) {
            $this->log_gemini_request_error($apiModel, $request);
            $error = $this->gemini_request_error($request);
            return ['error' => ['code' => $error['code'] !== '' ? $error['code'] : 'fail', 'message' => $error['message']]];
        }

        $response = json_decode($request['response']);
        $audioData = '';
        foreach ((array) $response as $item) {
            if (isset($item->candidates[0]->content->parts[0]->inlineData)) {
                $audioData .= $item->candidates[0]->content->parts[0]->inlineData->data;
            }
        }

        if (!empty($audioData)) {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $apiModel . ' - ' . $this->apiKeyID . ')');
            delete_post_meta($this->apiKeyID, 'error_log');
            return ['success' => true, 'data' => $audioData];
        }

        $this->handleErrorResponse($response, $apiKey, $apiModel, $apiModelIndex);
        return $response;
    }

    public function generator_imagen3_AI($prompt, $ratio = '16:9', $model = '')
    {
        $apiKey = $this->checkApi($this->apiKey);
        if (!$model) {
            $model = 'imagen-3.0-generate-002';
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':predict?key=' . $apiKey;
        $prompt = filter_var($prompt, FILTER_SANITIZE_STRING);

        $data = [
            'instances' => [[
                'prompt' => $this->normalizeText($prompt) . '"No text displayed in image".',
            ]],
            'parameters' => [
                'outputMimeType' => 'image/jpeg',
                'sampleCount' => 1,
                'personGeneration' => 'ALLOW_ALL',
                'aspectRatio' => $ratio,
            ],
        ];

        $request = $this->sendJsonRequest($url, $data);
        if (!$request['success']) {
            return ['error' => ['code' => 'fail', 'message' => $request['error']]];
        }

        $response = json_decode($request['response']);
        $images = [];
        if (isset($response->predictions)) {
            error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $model . ' - ' . $this->apiKeyID . ')');
            foreach ($response->predictions as $image) {
                $images[] = [
                    'mimeType' => $image->mimeType,
                    'data' => $image->bytesBase64Encoded,
                ];
            }
            delete_post_meta($this->apiKeyID, 'error_log');
            return $images;
        }

        return $images;
    }

    /** Gọi lần lượt các model vẽ hình tới khi một model trả lời. @return array{0: string, 1: array} */
    private function requestImage(callable $path, string $api_key, callable $body): array
    {
        $model = '';
        $request = [];
        foreach (self::aiModels('gemini_image') as $model) {
            $request = $this->sendJsonRequest(sprintf('%s/%s?key=%s', $this->apiURL, $path($model), $api_key), $body($model));
            if ($request['success']) {
                break;
            }
            $this->log_gemini_request_error($model, $request);
        }

        return [$model, $request];
    }

    public function generator_image_AI(array $prompts, $ratio = '16:9', $imageData = [], $systemInstruction = '')
    {
        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return 'No response returned!';
        }

        $contentParts = [];
        if (is_array($imageData) && !empty($imageData) && isset($imageData['mimeType'], $imageData['data'])) {
            $contentParts[] = ['inlineData' => ['mimeType' => $imageData['mimeType'], 'data' => $imageData['data']]];
        }
        foreach ((array) $prompts as $text) {
            $contentParts[] = ['text' => $this->normalizeText($text)];
        }

        $data = [
            'contents' => [[
                'role' => 'user',
                'parts' => $contentParts,
            ]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'thinkingConfig' => ['thinkingLevel' => 'HIGH'],
                'imageConfig' => ['image_size' => $this->imageSize],
            ],
        ];

        if ($systemInstruction) {
            $data['systemInstruction'] = ['parts' => [['text' => $systemInstruction]]];
        }

        $data['generationConfig']['imageConfig'] = ['aspectRatio' => $ratio];

        [$model, $request] = $this->requestImage(static fn(string $model): string => "models/{$model}:generateContent", $apiKey, static fn(string $model): array => $data);
        if (!$request['success']) {
            $error = $this->gemini_request_error($request);
            return ['error' => ['code' => $error['code'] !== '' ? $error['code'] : 'fail', 'message' => $error['message']]];
        }

        $response = json_decode((string) ($request['response'] ?? ''));
        $images = [];
        if (isset($response->candidates[0]->content)) {
            foreach ($response->candidates[0]->content->parts as $part) {
                if (isset($part->inlineData->mimeType) && in_array($part->inlineData->mimeType, ['image/png', 'image/jpeg', 'image/jpg'])) {
                    $images[] = [
                        'mimeType' => $part->inlineData->mimeType,
                        'data' => $part->inlineData->data,
                    ];
                }
            }
        }

        if (empty($images)) {
            error_log('API Gemini error - model=' . $model . ' status=200 message=No image content returned');
        }

        return $images;
    }

    public function generator_image_AI_raw($prompts, $ratio = '16:9', $system = '')
    {
        if ($this->hasProviderChain()) {
            return $this->runProviderChain(__FUNCTION__, func_get_args());
        }

        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return 'No response returned!';
        }

        $data = [
            'contents' => [[
                'role' => 'user',
                'parts' => $prompts,
            ]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'thinkingConfig' => ['thinkingLevel' => 'HIGH'],
                'imageConfig' => ['image_size' => $this->imageSize],
            ],
        ];

        if ($system) {
            $data['systemInstruction'] = ['parts' => [['text' => $system]]];
        }
        $data['generationConfig']['imageConfig'] = ['aspectRatio' => $ratio];

        [$model, $request] = $this->requestImage(static fn(string $model): string => "models/{$model}:generateContent", $apiKey, static fn(string $model): array => $data);
        if (!$request['success']) {
            $error = $this->gemini_request_error($request);
            return ['error' => ['code' => $error['code'] !== '' ? $error['code'] : 'fail', 'message' => $error['message']]];
        }

        error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $model . ')');
        $response = json_decode($request['response']);
        $images = [];
        if (isset($response->candidates[0]->content->parts)) {
            foreach ($response->candidates[0]->content->parts as $part) {
                if (isset($part->inlineData->mimeType) && in_array($part->inlineData->mimeType, ['image/png', 'image/jpeg', 'image/jpg'])) {
                    $images[] = [
                        'mimeType' => $part->inlineData->mimeType,
                        'data' => $part->inlineData->data,
                    ];
                }
            }
        }

        return $images;
    }

    public function generator_image_AI_raw_v2($prompts, $ratio = '16:9', $system = '')
    {
        return $this->generator_image_AI_raw($prompts, $ratio, $system);
    }

    public function generator_image_AI_raw_v3(array $prompts, string $ratio = '16:9', string $system = '', $interactionId = '', $pro = false)
    {
        if ($this->hasProviderChain()) {
            return $this->runProviderChain(__FUNCTION__, func_get_args());
        }

        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'api_not_available', 'message' => 'No response returned!']];
        }

        $generationConfig = [
            'temperature' => 1,
            'thinking_level' => 'high',
            'image_config' => [
                'image_size' => $this->imageSize,
            ],
        ];

        if ($ratio) {
            $generationConfig['image_config']['aspect_ratio'] = $ratio;
        }

        $data = [
            'input' => $prompts,
            'generation_config' => $generationConfig,
            'response_modalities' => ['text', 'image'],
        ];

        if ($interactionId) {
            $data['previous_interaction_id'] = $interactionId;
        }

        if ($system !== '') {
            $data['system_instruction'] = $system;
        }

        [$model, $request] = $this->requestImage(static fn(): string => 'interactions/', $apiKey, static fn(string $model): array => ['model' => 'models/' . $model] + $data);
        if (!$request['success']) {
            $error = $this->gemini_request_error($request);
            return ['error' => ['code' => $error['code'] !== '' ? $error['code'] : 'fail', 'message' => $error['message']]];
        }

        error_log('API Gemini (…' . substr($apiKey, -4) . ' - ' . $model . ')');
        $response = json_decode($request['response']);
        $images = [];
        if (isset($response->steps)) {
            foreach ($response->steps as $step) {
                if (!isset($step->content)) {
                    continue;
                }
                foreach ($step->content as $part) {
                    if (isset($part->mime_type) && in_array($part->mime_type, ['image/png', 'image/jpeg', 'image/jpg'])) {
                        $images[] = [
                            'mimeType' => $part->mime_type,
                            'data' => $part->data,
                        ];
                    }
                }
            }
        }

        // if (empty($images)) {
        //     error_log('Respone gen image: ' . json_encode($response->steps));
        // }

        return $images;
    }

    public function generator_video_omni_v1($prompts, string $ratio = '16:9', string $resolution = '720p', string $system = '', $interactionId = '', bool $store = true, bool $save = true, string $filename = '', string $task = '', int $duration = 0, string $model = 'gemini-omni-1.1-flash')
    {
        $apiKey = $this->checkApi($this->apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return ['error' => ['code' => 'api_not_available', 'message' => 'No response returned!']];
        }

        if (!in_array($model, ['gemini-omni-1.1-flash', 'gemini-omni-1.2-flash'], true)) {
            return ['error' => ['code' => 'invalid_model', 'message' => 'Model Omni không hợp lệ.']];
        }

        // Omni chỉ hỗ trợ 2 tỉ lệ và 4 độ phân giải
        if (!in_array($ratio, ['16:9', '9:16'], true)) {
            error_log('Omni không hỗ trợ ratio ' . $ratio . ', dùng 16:9');
            $ratio = '16:9';
        }
        $resolution = strtolower($resolution);
        if (!in_array($resolution, ['360p', '720p', '1080p', '4k'], true)) {
            error_log('Omni không hỗ trợ resolution ' . $resolution . ', dùng 720p');
            $resolution = '720p';
        }

        // Chuẩn hóa part image/video đầu vào
        if (is_array($prompts)) {
            foreach ($prompts as $i => $part) {
                if (!is_array($part)) {
                    continue;
                }
                $pType = $part['type'] ?? '';
                if ($pType !== 'image' && $pType !== 'video') {
                    continue;
                }

                // Truyền bằng URI (Files API) -> giữ nguyên
                if (!empty($part['uri'])) {
                    continue;
                }

                $mediaData = (string) ($part['data'] ?? '');

                // Tách prefix data URI nếu có (data:image/png;base64,...)
                if (preg_match('#^data:([\w/+.-]+);base64,#', $mediaData, $m)) {
                    if (empty($part['mime_type'])) {
                        $part['mime_type'] = $m[1];
                    }
                    $mediaData = substr($mediaData, strlen($m[0]));
                }

                if ($mediaData === '') {
                    error_log('API Gemini Omni *Part ' . $pType . ' thiếu data/uri* (index ' . $i . ')');
                    return ['error' => ['code' => 'invalid_media', 'message' => 'Part ' . $pType . ' thiếu data hoặc uri']];
                }

                // Thiếu mime_type -> tự detect (image) hoặc dùng mặc định
                if (empty($part['mime_type'])) {
                    $mime = '';
                    if ($pType === 'image' && class_exists('finfo')) {
                        $raw = base64_decode($mediaData, true);
                        if ($raw !== false) {
                            $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($raw);
                        }
                    }
                    if ($pType === 'image') {
                        $part['mime_type'] = strpos($mime, 'image/') === 0 ? $mime : 'image/jpeg';
                    } else {
                        $part['mime_type'] = 'video/mp4';
                    }
                }

                $part['data'] = $mediaData;
                $prompts[$i] = $part;
            }
        }

        // Omni không hỗ trợ system_instruction -> gộp vào prompt text
        if ($system !== '') {
            if (is_string($prompts)) {
                // Prompt bắt đầu bằng khai báo [# Sources/References ...] thì system phải nối vào cuối
                $prompts = strpos(ltrim($prompts), '[#') === 0
                    ? $prompts . "\n\n" . $system
                    : $system . "\n\n" . $prompts;
            } elseif (is_array($prompts)) {
                $textIdx = null;
                foreach ($prompts as $i => $part) {
                    if (is_array($part) && ($part['type'] ?? '') === 'text') {
                        $textIdx = $i;
                    }
                }
                if ($textIdx !== null) {
                    $text = (string) ($prompts[$textIdx]['text'] ?? '');
                    $prompts[$textIdx]['text'] = strpos(ltrim($text), '[#') === 0
                        ? $text . "\n\n" . $system
                        : $system . "\n\n" . $text;
                } else {
                    $prompts[] = ['type' => 'text', 'text' => $system];
                }
            }
        }

        // Video lớn hơn ~4MB (1080p/4k) nên nhận qua URI thay vì base64 inline
        $useUri = in_array($resolution, ['1080p', '4k'], true);
        $responseFormat = [
            'type' => 'video',
            'aspect_ratio' => $ratio,
            'resolution' => $resolution,
        ];
        if ($duration > 0) {
            $duration = max(3, min($model === 'gemini-omni-1.2-flash' ? 15 : 10, $duration));
            $responseFormat['duration'] = (string) $duration . 's'; // nếu API từ chối, thử (string) $duration . 's'
        }
        if ($useUri) {
            $responseFormat['delivery'] = 'uri';
        }

        $url = sprintf('%s/interactions?key=%s', $this->apiURL, $apiKey);

        // Không dùng temperature / thinking_level / system_instruction / response_modalities:
        // Omni không hỗ trợ (hoặc không cần) các tham số này.
        $data = [
            'model' => $model,
            'input' => $prompts,
            'response_format' => $responseFormat,
            'stream' => false,
            'background' => false,
        ];

        if (!$store) {
            $data['store'] = false;
        }

        if ($interactionId) {
            $data['previous_interaction_id'] = $interactionId;
        }

        // Ép chế độ (tùy chọn). Nên ưu tiên để prompt/tag quyết định, chỉ dùng khi model hiểu sai.
        if ($task !== '') {
            if (in_array($task, ['text_to_video', 'image_to_video', 'reference_to_video', 'edit', 'extend'], true)) {
                $data['generation_config'] = ['video_config' => ['task' => $task]];
            } else {
                error_log('Omni không hỗ trợ task ' . $task . ', bỏ qua');
            }
        }

        $label = '...' . substr((string) $apiKey, -6) . ' - ' . $model . ' - ' . $resolution;

        // Tạo video đồng bộ có thể mất hơn 1 phút -> timeout của sendJsonRequest nên >= 300s
        $request = $this->sendJsonRequest($url, $data);
        if (!$request['success']) {
            $this->log_gemini_request_error($model, $request);
            $error = $this->gemini_request_error($request);
            return ['error' => ['code' => $error['code'] !== '' ? $error['code'] : 'fail', 'message' => $error['message']]];
        }

        error_log('API Gemini Omni (' . $label . ')');
        $response = json_decode($request['response']);
        if (!is_object($response)) {
            error_log('API Gemini Omni (' . $label . ') *Phản hồi không phải JSON*');
            return ['error' => ['code' => 'invalid_response', 'message' => 'Invalid response from Omni']];
        }

        $videos = [];
        $stepTypes = [];
        $notes = [];
        if (isset($response->steps) && is_array($response->steps)) {
            foreach ($response->steps as $step) {
                $stepTypes[] = $step->type ?? '?';
                if (!isset($step->content) || !is_array($step->content)) {
                    continue;
                }
                foreach ($step->content as $part) {
                    $type = $part->type ?? '';
                    if ($type === 'text' && ($step->type ?? '') === 'model_output' && !empty($part->text)) {
                        $notes[] = $part->text; // thường là lý do bị chặn / ghi chú của model
                    }

                    // Chỉ lấy video do model tạo ra, bỏ qua video input được echo lại ở step user_input
                    if ($type !== 'video' || ($step->type ?? '') !== 'model_output') {
                        continue;
                    }

                    $mime = $part->mime_type ?? 'video/mp4';
                    $bytes = null;
                    if (!empty($part->data)) {
                        $decoded = base64_decode($part->data, true);
                        $bytes = $decoded === false ? null : $decoded;
                        if ($bytes === null) {
                            error_log('API Gemini Omni (' . $label . ') *base64 video không hợp lệ*');
                        }
                    } elseif (!empty($part->uri)) {
                        $bytes = $this->omniDownloadVideoUri($part->uri, $apiKey);
                    }

                    if ($bytes === null || $bytes === '') {
                        continue;
                    }

                    $item = [
                        'mimeType' => $mime,
                        'interactionId' => $response->id ?? '',
                    ];

                    if ($save) {
                        $saved = $this->omniSaveVideo($bytes, $mime, $filename, count($videos));
                        if ($saved) {
                            $item += $saved;
                        } else {
                            // Lưu lỗi: vẫn trả base64 để không mất video đã trả tiền
                            $item['data'] = base64_encode($bytes);
                            $item['saveError'] = true;
                        }
                    } else {
                        $item['data'] = base64_encode($bytes);
                    }

                    $videos[] = $item;
                }
            }
        }

        if (empty($videos)) {
            error_log('API Gemini Omni (' . $label . ') *Không có video* status=' . ($response->status ?? '?') . ' steps=' . implode(',', $stepTypes) . ($notes ? ' note=' . implode(' | ', $notes) : ''));
            return ['error' => [
                'code' => 'no_video',
                'message' => $notes ? implode("\n", $notes) : 'Omni không trả về video (có thể bị bộ lọc an toàn chặn).',
            ]];
        }

        return $videos;
    }

    /**
     * Thư mục lưu video. Trong WordPress: uploads/omni-video/YYYY/MM. Ngoài WordPress: ./omni-video (không có url).
     * Có thể override trong class để đổi nơi lưu.
     *
     * @return array ['path' => đường dẫn thư mục, 'url' => url tương ứng hoặc '']
     */
    protected function omniVideoDir(): array
    {
        if (function_exists('wp_upload_dir')) {
            $u = wp_upload_dir();
            if (empty($u['error'])) {
                $sub = '/omni-video' . ($u['subdir'] ?? '');
                return ['path' => $u['basedir'] . $sub, 'url' => $u['baseurl'] . $sub];
            }
            error_log('Omni: wp_upload_dir lỗi: ' . $u['error']);
        }

        return ['path' => __DIR__ . '/omni-video', 'url' => ''];
    }

    /**
     * Ghi bytes video ra file, thêm vào Media Library nếu đang trong WordPress.
     *
     * @return array|null ['path', 'url', 'attachmentId', 'size'] hoặc null nếu lưu lỗi
     */
    public function omniSaveVideo(string $bytes, string $mime, string $filename = '', int $index = 0)
    {
        $extMap = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/mpeg' => 'mpg'];
        $ext = $extMap[strtolower($mime)] ?? 'mp4';

        $base = $filename !== ''
            ? pathinfo($filename, PATHINFO_FILENAME)
            : 'omni-' . date('Ymd-His') . '-' . substr(md5(uniqid('', true)), 0, 6);
        if ($index > 0) {
            $base .= '-' . ($index + 1);
        }
        $base = function_exists('sanitize_title')
            ? sanitize_title($base)
            : preg_replace('/[^A-Za-z0-9_-]+/', '-', $base);
        $base = trim((string) $base, '-');
        if ($base === '') {
            $base = 'omni-video';
        }

        $dir = $this->omniVideoDir();
        $dirPath = rtrim($dir['path'], '/\\');
        if (!is_dir($dirPath)) {
            $made = function_exists('wp_mkdir_p') ? wp_mkdir_p($dirPath) : @mkdir($dirPath, 0755, true);
            if (!$made && !is_dir($dirPath)) {
                error_log('Omni: không tạo được thư mục ' . $dirPath);
                return null;
            }
        }

        if (function_exists('wp_unique_filename')) {
            $name = wp_unique_filename($dirPath, $base . '.' . $ext);
        } else {
            $name = $base . '.' . $ext;
            for ($i = 2; file_exists($dirPath . '/' . $name); $i++) {
                $name = $base . '-' . $i . '.' . $ext;
            }
        }
        $path = $dirPath . '/' . $name;

        if (@file_put_contents($path, $bytes, LOCK_EX) === false) {
            error_log('Omni: ghi file thất bại ' . $path);
            return null;
        }

        $url = $dir['url'] !== '' ? rtrim($dir['url'], '/') . '/' . $name : '';
        $attachmentId = 0;

        if (function_exists('wp_insert_attachment')) {
            $attachmentId = (int) wp_insert_attachment([
                'post_mime_type' => $mime,
                'post_title' => pathinfo($name, PATHINFO_FILENAME),
                'post_content' => '',
                'post_status' => 'inherit',
            ], $path);

            if ($attachmentId > 0) {
                // Sinh metadata (thời lượng, kích thước...). Cần nạp file admin khi chạy ngoài wp-admin (cron, AJAX front-end).
                if (!function_exists('wp_generate_attachment_metadata') && defined('ABSPATH')) {
                    foreach (['file.php', 'image.php', 'media.php'] as $f) {
                        if (file_exists(ABSPATH . 'wp-admin/includes/' . $f)) {
                            require_once ABSPATH . 'wp-admin/includes/' . $f;
                        }
                    }
                }
                if (function_exists('wp_generate_attachment_metadata') && function_exists('wp_update_attachment_metadata')) {
                    try {
                        $meta = wp_generate_attachment_metadata($attachmentId, $path);
                        if (is_array($meta) && $meta) {
                            wp_update_attachment_metadata($attachmentId, $meta);
                        }
                    } catch (\Throwable $e) {
                        error_log('Omni: tạo metadata attachment lỗi: ' . $e->getMessage());
                    }
                }
                if (function_exists('wp_get_attachment_url')) {
                    $attachmentUrl = wp_get_attachment_url($attachmentId);
                    if ($attachmentUrl) {
                        $url = $attachmentUrl;
                    }
                }
            } else {
                error_log('Omni: wp_insert_attachment thất bại cho ' . $path);
                $attachmentId = 0;
            }
        }

        return [
            'path' => $path,
            'url' => $url,
            'attachmentId' => $attachmentId,
            'size' => strlen($bytes),
        ];
    }

    /**
     * Chờ file video ở trạng thái ACTIVE rồi tải về, trả về bytes thô (hoặc null nếu lỗi).
     */
    protected function omniDownloadVideoUri(string $uri, string $apiKey, int $maxWait = 240)
    {
        if (!preg_match('#/files/([^:/?]+)#', $uri, $m)) {
            error_log('Omni: không tách được file id từ URI ' . $uri);
            return null;
        }
        $statusUrl = sprintf('%s/files/%s?key=%s', $this->apiURL, $m[1], $apiKey);

        $deadline = time() + $maxWait;
        $state = '';
        while (time() < $deadline) {
            $info = $this->omniHttpGet($statusUrl, 30);
            if ($info['ok']) {
                $json = json_decode($info['body']);
                $state = is_object($json) ? ($json->state ?? '') : '';
                if ($state === 'ACTIVE') {
                    break;
                }
                if ($state === 'FAILED') {
                    error_log('Omni: file video ' . $m[1] . ' ở trạng thái FAILED');
                    return null;
                }
            }
            sleep(5);
        }
        if ($state !== 'ACTIVE') {
            error_log('Omni: hết thời gian chờ file video ' . $m[1] . ' (state=' . $state . ')');
            return null;
        }

        $downloadUrl = $uri . (strpos($uri, '?') === false ? '?' : '&') . 'key=' . $apiKey;
        $file = $this->omniHttpGet($downloadUrl, 300);
        if (!$file['ok'] || $file['body'] === '') {
            error_log('Omni: tải video thất bại HTTP ' . $file['code'] . ' ' . $file['error']);
            return null;
        }

        return $file['body'];
    }

    protected function omniHttpGet(string $url, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [
            'ok' => $body !== false && $code >= 200 && $code < 300,
            'body' => $body === false ? '' : $body,
            'code' => $code,
            'error' => $error,
        ];
    }
}

if (!class_exists('SOCGemini', false)) {
    class SOCGemini
    {
        use SOCGeminiTrait;
        use SOCAiProviderTrait;
    }
}
