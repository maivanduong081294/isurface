<?php

trait SOCPostGenerationManualVideoTrait
{
    private function pg_can_create_manual_video(int $partner_id): bool
    {
        $user = wp_get_current_user();
        return $partner_id > 0
            && in_array('administrator', (array) $user->roles, true)
            && current_user_can('edit_post', $partner_id)
            && current_user_can('upload_files')
            && get_post_type($partner_id) === 'post_generation';
    }

    private function pg_manual_video_part(int $attachment_id, string $type)
    {
        $post = get_post($attachment_id);
        $mime = get_post_mime_type($attachment_id);
        $allowed = $type === 'video'
            ? ['video/mp4', 'video/webm', 'video/quicktime']
            : ['image/jpeg', 'image/png', 'image/webp'];

        if (!$post || $post->post_type !== 'attachment' || !in_array($mime, $allowed, true)) {
            return new WP_Error('invalid_media', 'Tệp tham chiếu không hợp lệ hoặc sai định dạng.');
        }

        $path = get_attached_file($attachment_id);
        if (!$path || !is_readable($path)) {
            return new WP_Error('missing_media', 'Không đọc được tệp trong Media Library.');
        }
        $size = filesize($path);
        if (!$size || $size > 15 * 1024 * 1024) {
            return new WP_Error('large_media', 'Tệp tham chiếu phải nhỏ hơn 15 MB.');
        }
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            return new WP_Error('read_media', 'Không đọc được nội dung tệp.');
        }

        return ['type' => $type, 'mime_type' => $mime, 'data' => base64_encode($bytes)];
    }

    public function pg_manual_video_generate(): void
    {
        check_ajax_referer('pg_manual_video_generate', 'nonce');
        $partner_id = absint($_POST['post_id'] ?? 0);
        if (!$this->pg_can_create_manual_video($partner_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền tạo video.'], 403);
        }

        $duration = filter_var(wp_unslash($_POST['duration'] ?? ''), FILTER_VALIDATE_INT);
        if ($duration === false || $duration < 3 || $duration > 15) {
            wp_send_json_error(['message' => 'Thời lượng phải từ 3 đến 15 giây.'], 400);
        }
        $prompt = trim(sanitize_textarea_field(wp_unslash($_POST['prompt'] ?? '')));
        if ($prompt === '' || mb_strlen($prompt) > 10000) {
            wp_send_json_error(['message' => 'Prompt bắt buộc và tối đa 10.000 ký tự.'], 400);
        }

        $ratio = trim(sanitize_textarea_field(wp_unslash($_POST['ratio'] ?? '')));
        $ratio = $ratio === '9:16' ? $ratio : '16:9';
        $video_id = absint($_POST['video_id'] ?? 0);
        $image_ids = array_filter(array_map('absint', (array) ($_POST['image_ids'] ?? [])));
        $image_ids = array_values(array_unique($image_ids));
        if (count($image_ids) > 8) {
            wp_send_json_error(['message' => 'Chọn tối đa 8 ảnh tham chiếu.'], 400);
        }
        if ($video_id && in_array($video_id, $image_ids, true)) {
            wp_send_json_error(['message' => 'Video và ảnh tham chiếu phải là các tệp khác nhau.'], 400);
        }

        $parts = [['type' => 'text', 'text' => $prompt]];
        if ($video_id) {
            $part = $this->pg_manual_video_part($video_id, 'video');
            if (is_wp_error($part)) {
                wp_send_json_error(['message' => $part->get_error_message()], 400);
            }
            $parts[] = $part;
        }
        foreach ($image_ids as $image_id) {
            $part = $this->pg_manual_video_part($image_id, 'image');
            if (is_wp_error($part)) {
                wp_send_json_error(['message' => $part->get_error_message()], 400);
            }
            $parts[] = $part;
        }

        $api_key = trim((string) $this->getApiKey($partner_id));
        if (!$api_key) {
            wp_send_json_error(['message' => 'Vui lòng cấu hình API Key - Generate Image trước khi tạo video.'], 400);
        }

        $gemini = new SOCGemini();
        $gemini->setDefaultAPIKey($api_key);
        $result = $gemini->generator_video_omni_v1(
            $parts,
            $ratio,
            '720p',
            '',
            '',
            false,
            true,
            'manual-video-' . $partner_id . '-' . gmdate('Ymd-His'),
            '',
            $duration,
            'gemini-omni-1.2-flash'
        );

        if (isset($result['error'])) {
            $error = $result['error'];
            $message = is_array($error) ? ($error['message'] ?? 'Không tạo được video.') : (string) $error;
            wp_send_json_error(['message' => $message], 502);
        }

        $video = $result[0] ?? null;
        $attachment_id = is_array($video) ? absint($video['attachmentId'] ?? 0) : 0;
        $url = $attachment_id ? wp_get_attachment_url($attachment_id) : '';
        if (!$attachment_id || !$url) {
            wp_send_json_error(['message' => 'API đã trả video nhưng chưa thể lưu vào Media Library.'], 500);
        }

        wp_update_post(['ID' => $attachment_id, 'post_parent' => $partner_id]);
        update_post_meta($attachment_id, 'pg_manual_video_prompt', $prompt);
        update_post_meta($attachment_id, 'pg_manual_video_duration', $duration);
        update_post_meta($attachment_id, 'pg_manual_video_source_video', $video_id);
        update_post_meta($attachment_id, 'pg_manual_video_source_images', $image_ids);

        wp_send_json_success([
            'message' => 'Đã tạo video và lưu vào Media Library.',
            'attachment_id' => $attachment_id,
            'url' => esc_url_raw($url),
            'edit_url' => get_edit_post_link($attachment_id, 'raw'),
        ]);
    }
}
