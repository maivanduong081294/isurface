<?php

/** Nút Import, Export trên danh sách API: nhập nhiều key từ CSV hoặc danh sách dán vào, và xuất key ra CSV. */
trait SOCPostGenerationApiKeyImportTrait
{
    private function register_api_key_import_hooks(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_api_key_import_assets']);
        add_action('admin_notices', [$this, 'api_key_import_notice']);
        add_action('admin_footer', [$this, 'render_api_key_dialogs']);
        add_action('admin_post_pg_import_api_keys', [$this, 'handle_api_key_import']);
        add_action('admin_post_pg_export_api_keys', [$this, 'handle_api_key_export']);
    }

    private function can_import_api_keys(): bool
    {
        return current_user_can('manage_pg_partner') && current_user_can('publish_posts');
    }

    /** Hai nút Import, Export chỉ có trên trang danh sách API. */
    private function is_api_key_list(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen && $screen->id === 'edit-gemini_api' && $this->can_import_api_keys();
    }

    public function enqueue_api_key_import_assets(): void
    {
        if ($this->is_api_key_list()) {
            wp_enqueue_style('pg-create-articles', self::css_uri() . 'create-articles.css', [], self::VERSION);
            wp_enqueue_style('pg-api-keys', self::css_uri() . 'api-keys.css', ['pg-create-articles'], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/css/api-keys.css'));
            wp_enqueue_script('pg-api-keys', self::js_uri() . 'api-keys.js', [], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/js/api-keys.js'), true);
        }
    }

    private function api_key_list_url(string $provider = ''): string
    {
        $url = admin_url('edit.php?post_type=gemini_api');

        return isset(self::api_provider_options()[$provider]) ? add_query_arg('pg_api_provider', $provider, $url) : $url;
    }

    public function api_key_import_notice(): void
    {
        if (!$this->is_api_key_list()) {
            return;
        }
        $notice_key = 'pg_import_api_keys_' . get_current_user_id();
        $notice = get_transient($notice_key);
        if (!is_array($notice)) {
            return;
        }
        delete_transient($notice_key);
        $providers = self::api_provider_options();

        include self::TEMPLATES_PATH . 'api-key-notice.php';
    }

    public function render_api_key_dialogs(): void
    {
        if (!$this->is_api_key_list()) {
            return;
        }
        $providers = self::api_provider_options();
        // Đang lọc loại nào thì chọn sẵn loại đó.
        $provider = is_string($_GET['pg_api_provider'] ?? null) ? sanitize_key($_GET['pg_api_provider']) : '';
        $provider = isset($providers[$provider]) ? $provider : (string) array_key_first($providers);
        $counts = array_map(fn(string $value): int => count($this->export_api_keys($value, false)), array_combine(array_keys($providers), array_keys($providers)));

        include self::TEMPLATES_PATH . 'api-key-dialogs.php';
    }

    /** Xuất mỗi dòng một key, đúng dạng mà phần Import đọc được. */
    public function handle_api_key_export(): void
    {
        check_admin_referer('pg_export_api_keys');
        if (!$this->can_import_api_keys()) {
            wp_die(esc_html__('Bạn không có quyền xuất API key.', 'spg'), '', ['response' => 403]);
        }
        $provider = is_string($_POST['provider'] ?? null) ? sanitize_key($_POST['provider']) : '';
        $keys = $this->export_api_keys($provider, !empty($_POST['include_private']));
        if (!$keys) {
            set_transient('pg_import_api_keys_' . get_current_user_id(), ['provider' => $provider, 'error' => __('Không có key nào để xuất với lựa chọn này.', 'spg')], 5 * MINUTE_IN_SECONDS);
            wp_safe_redirect($this->api_key_list_url($provider));
            exit;
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header(sprintf('Content-Disposition: attachment; filename="api-key-%s-%s.csv"', $provider, wp_date('Y-m-d')));
        echo implode("\r\n", $keys) . "\r\n";
        exit;
    }

    /** @return string[] */
    private function export_api_keys(string $provider, bool $include_private): array
    {
        if (!isset(self::api_provider_options()[$provider])) {
            return [];
        }
        $ids = get_posts([
            'post_type' => 'gemini_api',
            'post_status' => $include_private ? ['publish', 'private', 'draft', 'pending', 'future'] : 'publish',
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'fields' => 'ids',
        ]);
        $keys = [];
        foreach ($ids as $id) {
            $key = trim((string) get_post_meta($id, 'pg_gemini_api_key', true));
            // Mục cũ chưa lưu loại là Gemini.
            if ($key !== '' && (get_post_meta($id, 'pg_api_provider', true) ?: 'gemini') === $provider) {
                $keys[$key] = $key;
            }
        }

        return array_values($keys);
    }

    public function handle_api_key_import(): void
    {
        check_admin_referer('pg_import_api_keys');
        if (!$this->can_import_api_keys()) {
            wp_die(esc_html__('Bạn không có quyền thêm API key.', 'spg'), '', ['response' => 403]);
        }

        $provider = is_string($_POST['provider'] ?? null) ? sanitize_key($_POST['provider']) : '';
        $file = $this->read_uploaded_api_keys();
        $pasted = is_string($_POST['keys'] ?? null) ? wp_unslash($_POST['keys']) : '';
        $result = is_wp_error($file) ? $file : $this->import_api_keys($provider, $file . "\n" . $pasted);

        // Chỉ lưu số lượng và mã mục, không lưu nội dung key.
        set_transient(
            'pg_import_api_keys_' . get_current_user_id(),
            ['provider' => $provider] + (is_wp_error($result) ? ['error' => $result->get_error_message()] : $result),
            5 * MINUTE_IN_SECONDS
        );
        wp_safe_redirect($this->api_key_list_url($provider));
        exit;
    }

    private function read_uploaded_api_keys(): string|WP_Error
    {
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('pg_keys_upload', __('Không tải được file lên. Hãy thử lại.', 'spg'));
        }
        if (!in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true) || $file['size'] > MB_IN_BYTES) {
            return new WP_Error('pg_keys_type', __('Chỉ nhận file .csv hoặc .txt tối đa 1 MB. File Excel hãy chọn Save As → CSV.', 'spg'));
        }

        return $this->api_key_file_text((string) file_get_contents($file['tmp_name']));
    }

    /** Excel lưu "Unicode Text" thành UTF-16. */
    private function api_key_file_text(string $text): string
    {
        return match (substr($text, 0, 2)) {
            "\xFF\xFE" => (string) mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'),
            "\xFE\xFF" => (string) mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE'),
            default => $text,
        };
    }

    /**
     * Mỗi ô là một key, xếp theo cột hay theo dòng đều được. Ô tiêu đề, ô ghi chú không giống key thì bỏ qua.
     *
     * @return array{keys: string[], repeated: int, ignored: int}
     */
    private function parse_api_keys(string $text): array
    {
        $text = str_replace(["\xEF\xBB\xBF", "\xC2\xA0", "\xE2\x80\x8B"], ['', ' ', ''], $text);

        $keys = [];
        $repeated = $ignored = 0;
        foreach (preg_split('/[,;|\t\r\n]+/', $text) ?: [] as $cell) {
            $cell = trim($cell, " \"'");
            if ($cell === '') {
                continue;
            }
            if (!preg_match('/^(?=.*\d)[A-Za-z0-9._\-]{20,200}$/', $cell)) {
                $ignored++;
            } elseif (in_array($cell, $keys, true)) {
                $repeated++;
            } else {
                $keys[] = $cell;
            }
        }

        return ['keys' => $keys, 'repeated' => $repeated, 'ignored' => $ignored];
    }

    /** Key của Gemini và Tavily có phần đầu cố định, nên biết được khi chọn nhầm loại. */
    private function guess_api_provider(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'AIza'), str_starts_with($key, 'AQ.') => 'gemini',
            str_starts_with($key, 'tvly-') => 'tavily',
            default => '',
        };
    }

    /** @return array{created: int, repeated: int, ignored: int, wrong_type: int, duplicates: int[]}|WP_Error */
    private function import_api_keys(string $provider, string $text): array|WP_Error
    {
        if (!isset(self::api_provider_options()[$provider])) {
            return new WP_Error('pg_keys_provider', __('Hãy chọn loại API.', 'spg'));
        }
        $parsed = $this->parse_api_keys($text);
        if (!$parsed['keys']) {
            return new WP_Error('pg_keys_empty', __('Không tìm thấy key nào. Hãy chọn file hoặc dán danh sách, mỗi ô hoặc mỗi dòng một key.', 'spg'));
        }
        if (count($parsed['keys']) > 200) {
            return new WP_Error('pg_keys_many', sprintf(__('Mỗi lần nhập tối đa %d key. Chưa có key nào được thêm.', 'spg'), 200));
        }

        $result = ['created' => 0, 'repeated' => $parsed['repeated'], 'ignored' => $parsed['ignored'], 'wrong_type' => 0, 'failed' => 0, 'duplicates' => []];
        foreach ($parsed['keys'] as $key) {
            if (!in_array($this->guess_api_provider($key), ['', $provider], true)) {
                $result['wrong_type']++;
                continue;
            }
            $other = $this->find_duplicate_api_key(0, $key);
            if ($other) {
                $result['duplicates'][] = $other;
                continue;
            }
            $post_id = wp_insert_post([
                'post_type' => 'gemini_api',
                'post_status' => 'publish',
                'meta_input' => ['pg_api_provider' => $provider, 'pg_gemini_api_key' => $key],
            ]);
            $result[$post_id ? 'created' : 'failed']++;
        }

        return $result;
    }
}
