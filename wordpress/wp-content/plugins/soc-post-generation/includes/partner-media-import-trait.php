<?php

trait SOCPostGenerationPartnerMediaImportTrait
{
    private function get_partner_article_media_files(WP_REST_Request $request, string $content): array|WP_Error
    {
        $files = [];
        $images = [];
        foreach (self::PARTNER_MEDIA_FIELDS as $field => [, $type]) {
            foreach ((array) $request->get_param($field) as $position => $url) {
                $url = trim($url);
                if ($this->parse_partner_media_url($url) === null) {
                    return new WP_Error(
                        'pg_invalid_article_media_url',
                        __('URL media phải là đường dẫn HTTP hoặc HTTPS công khai.', 'spg'),
                        ['status' => 400, 'field' => $field, 'index' => $position]
                    );
                }
                $file = ['field' => $field, 'index' => $position, 'url' => $url];
                if ($type === 'image') {
                    $file['reuse'] = $images[$url] ?? null;
                    $images[$url] = count($files);
                }
                $files[] = $file;
            }
        }

        $content_images = [];
        $this->map_partner_content_image_urls($content, function (string $url) use (&$content_images): string {
            $source = $this->normalize_partner_content_image_url($url);
            if ($this->parse_partner_media_url($source) !== null) {
                $content_images[$source] = true;
            }
            return $url;
        });

        foreach (array_keys($content_images) as $position => $url) {
            $files[] = ['field' => 'content_images', 'index' => $position, 'url' => $url, 'reuse' => $images[$url] ?? null];
        }

        return $files;
    }

    private function normalize_partner_content_image_url(string $url): string
    {
        $url = trim($url);
        return str_starts_with($url, '//') ? 'https:' . $url : $url;
    }

    private function map_partner_content_image_urls(string $content, callable $replace): string
    {
        if (!class_exists('WP_HTML_Tag_Processor')) {
            return $content;
        }

        $html = new WP_HTML_Tag_Processor($content);
        while ($html->next_tag()) {
            $attributes = match ($html->get_tag()) {
                'IMG' => ['src', 'srcset', 'data-src', 'data-srcset'],
                'SOURCE' => ['srcset', 'data-srcset'],
                default => [],
            };

            foreach ($attributes as $attribute) {
                $value = $html->get_attribute($attribute);
                if (!is_string($value) || $value === '') {
                    continue;
                }
                $mapped = str_ends_with($attribute, 'srcset')
                    ? $this->map_partner_image_srcset($value, $replace)
                    : $replace($value);
                if ($mapped !== $value) {
                    $html->set_attribute($attribute, $mapped);
                }
            }
        }

        return $html->get_updated_html();
    }

    private function map_partner_image_srcset(string $srcset, callable $replace): string
    {
        $whitespace = " \t\n\r\f";
        $offset = 0;
        $length = strlen($srcset);
        $changes = [];
        while ($offset < $length) {
            $offset += strspn($srcset, ',' . $whitespace, $offset);
            if ($offset >= $length) {
                break;
            }

            // A candidate URL can contain commas. Only trailing commas delimit a URL without descriptors.
            $token_length = strcspn($srcset, $whitespace, $offset);
            $token = substr($srcset, $offset, $token_length);
            $url = rtrim($token, ',');
            $mapped = $replace($url);
            if ($mapped !== $url) {
                $changes[] = [$offset, strlen($url), $mapped];
            }

            $offset += $token_length;
            if ($token === $url && $offset < $length) {
                $offset += strcspn($srcset, ',', $offset);
            }
        }

        foreach (array_reverse($changes) as [$start, $size, $mapped]) {
            $srcset = substr_replace($srcset, $mapped, $start, $size);
        }
        return $srcset;
    }

    private function start_partner_article_media_import(int $post_id, array $files): bool
    {
        $job = ['status' => 'pending', 'processed' => 0, 'files' => $files, 'media' => [], 'errors' => []];
        return add_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, wp_slash($job), true)
            && $this->schedule_srcset_article_media($post_id, (int) get_post_meta($post_id, 'pg_partner', true), 0);
    }

    private function schedule_srcset_article_media(int $post_id, int $partner_id, int $index): bool
    {
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            return false;
        }

        $args = [$post_id, $index];
        $scheduled = $this->soc_add_single_event(self::PARTNER_MEDIA_JOB_HOOK, $args);
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            $this->cancel_srcset_article_action(self::PARTNER_MEDIA_JOB_HOOK, $args);
            return false;
        }

        return $scheduled;
    }

    private function cancel_srcset_article_jobs(int $post_id): void
    {
        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        foreach (array_keys($job['files'] ?? []) as $index) {
            $this->cancel_srcset_article_action(self::PARTNER_MEDIA_JOB_HOOK, [$post_id, $index]);
        }
        $this->cancel_srcset_article_action('pg_push_srcset_article_to_cms', [$post_id]);
    }

    private function cancel_srcset_article_action(string $hook, array $args): void
    {
        wp_clear_scheduled_hook($hook, $args);
        if (function_exists('as_unschedule_all_actions') && did_action('action_scheduler_init')) {
            as_unschedule_all_actions($hook, $args, 'pg-content');
        }
    }

    public function resume_srcset_article_jobs(int $post_id): void
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            return;
        }

        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        if (($job['status'] ?? '') === 'pending') {
            $this->schedule_srcset_article_media($post_id, $partner_id, $job['processed']);
        } elseif (($job['status'] ?? '') === 'complete' || (!$job && get_post_meta($post_id, '_pg_srcset_ingested', true))) {
            $this->queue_srcset_article_cms_push($post_id, $partner_id);
        }
    }

    public function get_partner_article_media_status(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $partner = $this->get_srcset_request_partner($request);
        if (is_wp_error($partner)) {
            return $partner;
        }

        // Read the path ID directly so a query parameter cannot override it.
        $post_id = (int) $request->get_url_params()['id'];
        if (!$this->is_partner_media_import_post($post_id, (int) $partner->ID)) {
            return new WP_Error('pg_article_not_found', __('Không tìm thấy bài viết.', 'spg'), ['status' => 404]);
        }

        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        $response = new WP_REST_Response([
            'post_id' => $post_id,
            'media_status' => $job['status'] ?? 'none',
            'processed' => $job['processed'] ?? 0,
            'total' => count($job['files'] ?? []),
            'media' => (object) ($job['media'] ?? []),
            'errors' => $job['errors'] ?? [],
        ], 200);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    public function import_partner_article_media_file(int $post_id, int $index): void
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            return;
        }

        $lock = "pg_srcset_media_batch_{$post_id}";
        if (!add_option($lock, time(), '', false)) {
            return;
        }

        try {
            $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
            if (($job['status'] ?? '') !== 'pending' || $job['processed'] !== $index || empty($job['files'][$index]['url'])) {
                return;
            }

            $image_batch = $this->is_partner_media_image_field($job['files'][$index]['field']);
            $limit = $image_batch ? 5 : 1;
            $deadline = microtime(true) + 12;
            for ($count = 0; $count < $limit; $count++) {
                $job = $this->process_partner_article_media_item($post_id, $partner_id, $job);
                if ($job === null) {
                    return;
                }

                $next_field = $job['files'][$job['processed']]['field'] ?? '';
                if ($job['status'] !== 'pending' || !$this->is_partner_media_image_field($next_field) || microtime(true) >= $deadline) {
                    break;
                }
            }
        } finally {
            delete_option($lock);
        }

        // A follow-up worker can start as soon as it is scheduled.
        if ($job['status'] === 'complete') {
            $this->queue_srcset_article_cms_push($post_id, $partner_id);
        } elseif (
            $job['status'] === 'pending'
            && !$this->schedule_srcset_article_media($post_id, $partner_id, $job['processed'])
            && $this->is_partner_media_import_post($post_id, $partner_id)
        ) {
            $previous = $job;
            $job['status'] = $job['media'] ? 'partial' : 'failed';
            $job['errors'][] = ['code' => 'media_queue_failed'];
            update_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, wp_slash($job), $previous);
        }
    }

    private function is_partner_media_image_field(string $field): bool
    {
        return $field === 'content_images' || (self::PARTNER_MEDIA_FIELDS[$field][1] ?? '') === 'image';
    }

    private function process_partner_article_media_item(int $post_id, int $partner_id, array $job): ?array
    {
        $index = $job['processed'];
        $file = $job['files'][$index];
        $field = $file['field'];
        $inline_image = $field === 'content_images';
        [$meta_key, $type] = $inline_image ? [null, 'image'] : self::PARTNER_MEDIA_FIELDS[$field];
        $reuse_index = $file['reuse'] ?? -1;
        $attachment = (int) ($job['files'][$reuse_index]['attachment_id'] ?? 0);
        $reused = $attachment > 0 && get_post_type($attachment) === 'attachment' && get_post_status($attachment) !== 'trash';
        if (!$reused) {
            try {
                $attachment = $this->sideload_partner_article_media($post_id, $partner_id, $field, $type, $file['url']);
            } catch (Throwable $error) {
                $attachment = new WP_Error('media_processing_failed');
            }
        }
        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            if (!$reused && !is_wp_error($attachment)) {
                wp_delete_attachment($attachment, true);
            }
            return null;
        }

        if (!is_wp_error($attachment)) {
            $value = in_array($field, ['gallery', 'content_images'], true)
                ? [...($job['media'][$field] ?? []), $attachment]
                : $attachment;

            if ($inline_image) {
                $previous = (string) get_post_field('post_content', $post_id, 'raw');
                $updated = $this->replace_partner_content_image($previous, $file['url'], $attachment);
                $saved = $updated !== null && ($updated === $previous
                    || wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $updated]), true) === $post_id);
            } else {
                $previous = get_post_meta($post_id, $meta_key, true);
                $saved = $field === 'thumbnail'
                    ? set_post_thumbnail($post_id, $attachment)
                    : update_post_meta($post_id, $meta_key, $value);
            }

            if ($saved) {
                $job['media'][$field] = $value;
            } else {
                if (!$reused) {
                    wp_delete_attachment($attachment, true);
                }
                $attachment = new WP_Error('media_link_failed');
            }
        }
        if (is_wp_error($attachment)) {
            $job['errors'][] = ['field' => $field, 'index' => $file['index'], 'code' => $attachment->get_error_code()];
        } else {
            if ($type === 'image') {
                $job['files'][$index]['attachment_id'] = $attachment;
            }
            unset($job['files'][$index]['url']);
        }

        $job['processed']++;
        if ($job['processed'] === count($job['files'])) {
            $job['status'] = $job['errors'] ? ($job['media'] ? 'partial' : 'failed') : 'complete';
        }

        if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
            if (!$reused && !is_wp_error($attachment)) {
                wp_delete_attachment($attachment, true);
            }
            return null;
        }

        if (!update_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, wp_slash($job))) {
            if (!is_wp_error($attachment)) {
                if ($inline_image) {
                    if ($updated !== $previous && get_post_field('post_content', $post_id, 'raw') === $updated) {
                        wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $previous]), true);
                    }
                } elseif ($previous === '') {
                    delete_post_meta($post_id, $meta_key, $value);
                } else {
                    update_post_meta($post_id, $meta_key, $previous, $value);
                }
                if (!$reused) {
                    wp_delete_attachment($attachment, true);
                }
            }
            throw new RuntimeException('Could not save partner media import progress.');
        }

        return $job;
    }

    private function replace_partner_content_image(string $content, string $source, int $attachment_id): ?string
    {
        $local_url = wp_get_attachment_url($attachment_id);
        if (!$local_url || !class_exists('WP_HTML_Tag_Processor')) {
            return null;
        }

        return $this->map_partner_content_image_urls($content, function (string $url) use ($source, $local_url): string {
            return $this->normalize_partner_content_image_url($url) === $source ? $local_url : $url;
        });
    }

    private function is_partner_media_import_post(int $post_id, int $partner_id): bool
    {
        return $post_id > 0 && $partner_id > 0
            && get_post_type($post_id) === 'post_generation_item'
            && get_post_status($post_id) !== 'trash'
            && (int) get_post_meta($post_id, 'pg_partner', true) === $partner_id;
    }

    private function sideload_partner_article_media(int $post_id, int $partner_id, string $field, string $type, string $url): int|WP_Error
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $temp = wp_tempnam('spg-partner-media');
        if (!$temp) {
            return new WP_Error('media_temp_failed');
        }

        try {
            $download = $this->download_partner_media_url($url, $temp, self::PARTNER_MEDIA_LIMITS[$type] * MB_IN_BYTES);
            if (is_wp_error($download)) {
                return $download;
            }

            $mime = $type === 'image'
                ? wp_get_image_mime($temp)
                : (class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($temp) : false);
            if (!is_string($mime) || !str_starts_with($mime, $type . '/') || !isset(self::PARTNER_MEDIA_EXTENSIONS[$mime])) {
                return new WP_Error('media_invalid_type');
            }
            if (!$this->is_partner_media_import_post($post_id, $partner_id)) {
                return new WP_Error('media_post_unavailable');
            }

            $name = sanitize_file_name(pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME));
            $name = ($name !== '' ? substr($name, 0, 150) : $field) . '.' . self::PARTNER_MEDIA_EXTENSIONS[$mime];
            $attachment = media_handle_sideload(
                ['name' => $name, 'tmp_name' => $temp],
                $post_id,
                null,
                ['meta_input' => ['pg_partner' => $partner_id, '_pg_srcset_import_field' => $field]]
            );
            if (is_wp_error($attachment) || !$attachment) {
                return new WP_Error('media_upload_failed');
            }

            return $attachment;
        } finally {
            if (is_file($temp)) {
                wp_delete_file($temp);
            }
        }
    }

    private function parse_partner_media_url(string $url): ?array
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }

        $parts = wp_parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';
        if (!in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $port = $scheme === 'https' ? 443 : 80;
        if (isset($parts['port']) && $parts['port'] !== $port) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $this->is_public_partner_media_ip($host) ? [$host, $port] : null;
        }

        // Exclude ambiguous numeric hosts which libcurl could parse as IP literals.
        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && preg_match('/\.(?:[a-z]{2,63}|xn--[a-z0-9-]+)\z/i', $host) ? [$host, $port] : null;
    }

    private function is_public_partner_media_ip(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        [$a, $b, $c] = array_map('intval', explode('.', $ip));
        return $a < 224
            && !($a === 100 && $b >= 64 && $b <= 127)
            && !($a === 169 && $b === 254)
            && !($a === 192 && (($b === 0 && in_array($c, [0, 2], true)) || ($b === 88 && $c === 99)))
            && !($a === 198 && (in_array($b, [18, 19], true) || ($b === 51 && $c === 100)))
            && !($a === 203 && $b === 0 && $c === 113)
            && $ip !== '168.63.129.16';
    }

    private function download_partner_media_url(string $url, string $temp, int $limit): bool|WP_Error
    {
        if (!function_exists('curl_init')) {
            return new WP_Error('media_http_unavailable');
        }

        $deadline = microtime(true) + 45;
        for ($redirects = 0; $redirects <= 3; $redirects++) {
            $target = $this->parse_partner_media_url($url);
            if ($target === null) {
                return new WP_Error('media_unsafe_url');
            }
            [$host, $port] = $target;
            $addresses = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? [$host] : gethostbynamel($host);
            $addresses = array_values(array_filter($addresses ?: [], [$this, 'is_public_partner_media_ip']));
            if (!$addresses) {
                return new WP_Error('media_unsafe_url');
            }

            $remaining_ms = (int) (($deadline - microtime(true)) * 1000);
            if ($remaining_ms <= 0) {
                return new WP_Error('media_download_timeout');
            }
            $stream = fopen($temp, 'wb');
            if (!$stream) {
                return new WP_Error('media_temp_failed');
            }

            $bytes = 0;
            $too_large = false;
            $curl = curl_init($url);
            try {
                // Pin DNS for each hop and disable proxy resolution of partner-supplied hosts.
                $options = [
                    CURLOPT_RESOLVE => ["{$host}:{$port}:{$addresses[0]}"],
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    CURLOPT_PROXY => '',
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_CONNECTTIMEOUT_MS => min(5000, $remaining_ms),
                    CURLOPT_TIMEOUT_MS => $remaining_ms,
                    CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($stream, $limit, &$bytes, &$too_large): int {
                        $length = strlen($chunk);
                        if ($bytes + $length > $limit) {
                            $too_large = true;
                            return 0;
                        }
                        $written = (int) fwrite($stream, $chunk);
                        $bytes += $written;
                        return $written;
                    },
                ];
                $ca_bundle = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
                if (is_readable($ca_bundle)) {
                    $options[CURLOPT_CAINFO] = $ca_bundle;
                }

                if (!$curl || !curl_setopt_array($curl, $options) || curl_exec($curl) === false) {
                    return new WP_Error($too_large ? 'media_too_large' : 'media_download_failed');
                }
                $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                $redirect = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
            } finally {
                unset($curl);
                fclose($stream);
            }

            if ($status >= 300 && $status < 400 && is_string($redirect) && $redirect !== '') {
                $url = $redirect;
                continue;
            }

            return $status === 200 && $bytes > 0 ? true : new WP_Error('media_download_failed');
        }

        return new WP_Error('media_too_many_redirects');
    }
}
