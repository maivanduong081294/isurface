<?php
trait SOCGeminiTrait
{
    public $apiKey;
    public $getAPI;
    public $apiKeyID = 0;
    public $default_model = '';
    /** Độ phân giải ảnh AI tạo: 1K hoặc 2K. */
    public $imageSize = '1K';
    private $apiURL = 'https://generativelanguage.googleapis.com/v1beta';
    private $geminiQuotaPostId = 0;
    private $geminiQuotaKeyHash = '';

    public function __construct($getApi = true)
    {
        $this->getAPI = $getApi === true;
    }

    public function initApi($isOld = false)
    {
        $args = [
            'post_type' => 'gemini_api',
            'post_status' => 'publish',
            'posts_per_page' => 1,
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
            $post = $posts[0];
            $this->apiKey = trim(get_post_meta($post->ID, 'pg_gemini_api_key', true));
            $this->apiKeyID = $post->ID;
            $this->setLimitApi(60, 'Get API');
        } else {
            $this->apiKey = '';
        }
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

    private function setLimitApi($seconds = 10, $model = '', $apiKey = '', $status_code = 0)
    {
        if ($this->apiKeyID > 0) {
            $dt = new DateTime();
            $dt->modify("+{$seconds} seconds");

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
        $default_request_timeout = 600;
        $request_timeout = function_exists('apply_filters')
            ? (int) apply_filters('spg_gemini_request_timeout', $default_request_timeout, $model, $url)
            : $default_request_timeout;
        $connect_timeout = max(3, $connect_timeout);
        $request_timeout = max($connect_timeout + 5, $request_timeout);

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

        $rawResponse = curl_exec($ch);
        $error = curl_error($ch);
        $curl_errno = curl_errno($ch);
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
            $retryAfter = $this->getGeminiRetryDelay($headerText ?? '', $responseBody, 60);
            $this->updateGeminiModelLimit($this->apiKey, $model, time() + $retryAfter);
            $this->setLimitApi($retryAfter, $model, $this->apiKey, 429);
        }

        $this->recordApiCall($this->apiKeyID, $model, $error === '' ? (int) $httpCode : 0, $error !== '' ? $error : (string) $responseBody, (string) $this->apiKey);

        return [
            'success' => $rawResponse !== false && $error === '' && $httpCode === 200,
            'response' => $responseBody,
            'error' => $error,
            'http_code' => $httpCode,
            'quota' => $quotaInfo // Trả về kèm thông tin Quota bóc tách được
        ];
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
            'handle_article_outline' => __('Lên outline', 'spg'),
            'handle_article_content' => __('Viết bài', 'spg'),
            'handle_article_main_fix' => __('Biên tập toàn bài', 'spg'),
            'handle_article_analytic_source' => __('Tìm ý cần dẫn nguồn', 'spg'),
            'handle_article_listing_source_allow' => __('Lập danh sách nguồn', 'spg'),
            'handle_article_find_source' => __('Tìm nguồn', 'spg'),
            'handle_article_find_source_v2' => __('Tìm nguồn', 'spg'),
            'handle_article_add_source' => __('Chèn nguồn vào bài', 'spg'),
            'handle_article_meta' => __('Viết meta', 'spg'),
            'meta_generate_and_save' => __('Viết meta', 'spg'),
            'request_length_variants' => __('Chỉnh độ dài tiêu đề, mô tả', 'spg'),
            'quality_run_checklist' => __('Chấm checklist', 'spg'),
            'review_article_criteria' => __('Soát từng tiêu chí', 'spg'),
            'fix_review_findings' => __('Sửa các lỗi đã soát', 'spg'),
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

    private function send_json_request_with_model_rotation(
        string $url,
        array $data,
        string $apiKey,
        string $apiModel,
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

        while (true) {
            $request = $this->sendJsonRequest($url, $data);
            if (!$this->is_gemini_model_unavailable($request) || $attempt >= $maxRotations) {
                return $request;
            }

            // Tạm tránh model đang quá tải để request kế tiếp không tiếp tục dồn vào đó.
            $this->updateGeminiModelLimit($apiKey, $apiModel, time() + 60);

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
            $attempt++;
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
        if ($this->apiKeyID > 0 && get_post($this->apiKeyID)) {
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
                $timePlus = 60 * 60 * 72;
            } else {
                $timePlus = 60 * 60 * 3;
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
                return $apiModel;
            }
        }

        foreach ($allModels as $model) {
            if ($model === $apiModel) {
                continue;
            }
            $limitedUntil = isset($quota[$model]) ? $quota[$model] : 0;
            if ($limitedUntil <= time()) {
                return $model;
            }
        }

        return '';
    }

    public function list_model($model = -1)
    {
        $models = [
            'gemini-helium',
            'gemini-4-hydrogen',
            'gemini-3.8-flash',
            'gemini-3.7-flash',
            'gemini-3.6-flash',
            'gemini-3.5-flash',
            'gemini-3-flash-preview',
            // 'gemini-2.5-flash',
        ];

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
                        time() + $this->getGeminiRetryDelay('', $request['response'] ?? '', 60)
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
                    $timePlus = $this->getGeminiRetryDelay('', $request['response'] ?? '', 60 * 60 * 3);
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
                    $timePlus = 60 * 60 * 72;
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
                    $timePlus = 60 * 60 * 3;
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + $timePlus);
                } elseif (in_array($error['status'], [403, 400], true)) {
                    $logs = get_post_meta($this->apiKeyID, 'error_log', true);
                    if (!is_array($logs)) {
                        $logs = [];
                    }
                    $logs[] = date('d/m/Y');
                    update_post_meta($this->apiKeyID, 'error_log', $logs);
                    $timePlus = 60 * 60 * 72;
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
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + (60 * MINUTE_IN_SECONDS));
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
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + (60 * MINUTE_IN_SECONDS));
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
                    $this->updateGeminiModelLimit($apiKey, $apiModel, time() + (60 * MINUTE_IN_SECONDS));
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

    public function generator_image_AI(array $prompts, $ratio = '16:9', $imageData = [], $systemInstruction = '')
    {
        $apiVIPKey = get_option('options_content_ai_api_vip', false);
        $apiKey = $this->apiKey;
        $model = $apiVIPKey ? 'gemini-3.1-flash-image-preview' : ($this->default_model ?: 'gemini-2.0-flash-preview-image-generation');
        $apiKey = $this->checkApi($apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return 'No response returned!';
        }

        $model = 'gemini-3.1-flash-lite-image';
        $url = sprintf('%s/models/%s:generateContent?key=%s', $this->apiURL, $model, $apiKey);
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

        if (in_array($model, ['gemini-3.1-flash-image-preview', 'gemini-3.1-flash-lite-image'])) {
            $data['generationConfig']['imageConfig'] = ['aspectRatio' => $ratio];
        }

        $request = $this->sendJsonRequest($url, $data);
        if (!$request['success']) {
            $this->log_gemini_request_error($model, $request);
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

        $apiVIPKey = get_option('options_content_ai_api_vip', false);
        $apiKey = $this->apiKey;
        $model = $apiVIPKey ? 'gemini-3.1-flash-image-preview' : ($this->default_model ?: 'gemini-2.0-flash-preview-image-generation');
        $apiKey = $this->checkApi($apiKey);
        if (!$apiKey) {
            error_log('Không còn API Gemini khả dụng' . $this->getOriginLabel());
            return 'No response returned!';
        }

        $model = 'gemini-3.1-flash-lite-image';
        $url = sprintf('%s/models/%s:generateContent?key=%s', $this->apiURL, $model, $apiKey);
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
        if (in_array($model, ['gemini-3.1-flash-image-preview', 'gemini-3.1-flash-lite-image'])) {
            $data['generationConfig']['imageConfig'] = ['aspectRatio' => $ratio];
        }

        $request = $this->sendJsonRequest($url, $data);
        if (!$request['success']) {
            $this->log_gemini_request_error($model, $request);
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

        $url = sprintf('%s/interactions/?key=%s', $this->apiURL, $apiKey);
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

        // $model = $pro ? 'models/gemini-3-pro-image' : 'models/gemini-3.1-flash-image';
        // $model = 'models/gemini-3.1-flash-image';
        $model = 'models/gemini-3.1-flash-lite-image';
        $data = [
            'model' => $model,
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

        $request = $this->sendJsonRequest($url, $data);
        if (!$request['success']) {
            $this->log_gemini_request_error($model, $request);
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
