<?php

/**
 * Viết lại bài trung gian đã có nội dung: toàn bộ, hoặc chỉ nội dung, hình ảnh, meta, mô tả ngắn, bảng thông số.
 *
 * Phần được chọn nằm trong pg_rewrite_parts khi bài đang chạy; quy trình bỏ qua các bước của phần còn lại.
 * Viết lại toàn bộ thì không có meta này và quy trình chạy như bài mới.
 */
trait SOCPostGenerationArticleRewriteTrait
{
    private const REWRITE_PARTS = ['content', 'images', 'meta', 'excerpt', 'specs'];

    /** Một ảnh trong bài, kèm chú thích và thẻ bao quanh nếu có. */
    private const CONTENT_IMAGE_PATTERN = '~\[caption\b[^\]]*\].*?\[/caption\]'
        . '|<figure\b[^>]*>(?:(?!</figure>).)*?<img\b(?:(?!</figure>).)*?</figure>'
        . '|<p\b[^>]*>\s*(?:<a\b[^>]*>\s*)?<img\b[^>]*>\s*(?:</a>\s*)?</p>'
        . '|<a\b[^>]*>\s*<img\b[^>]*>\s*</a>'
        . '|<img\b[^>]*>~is';

    private function register_article_rewrite_hooks(): void
    {
        add_filter('wp_post_revision_meta_keys', [$this, 'keep_seo_meta_in_revisions'], 10, 2);
    }

    /** Bản sửa đổi của bài trung gian giữ cả meta title và meta description. */
    public function keep_seo_meta_in_revisions(array $keys, string $post_type): array
    {
        return $post_type === 'post_generation_item' ? array_merge($keys, ['rank_math_title', 'rank_math_description']) : $keys;
    }

    /** Bài đã viết xong, không chờ tạo media để đăng và không phải bài nhận từ API. */
    private function article_is_rewritable(int $post_id): bool
    {
        return (int) get_post_meta($post_id, 'pg_crawl_status', true) !== 1
            && (int) get_post_meta($post_id, 'pg_handle_push_cms_auto', true) !== 1
            && $this->article_has_content($post_id)
            && !get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true)
            && !get_post_meta($post_id, '_pg_srcset_ingested', true);
    }

    /** @return array<string, string> Các phần mà cấu hình của bài cho phép tạo => tên hiển thị. */
    private function rewrite_part_options(int $post_id): array
    {
        $partner_id = (int) get_post_meta($post_id, 'pg_partner', true);
        $prompts = $this->get_article_prompt_config_for_post($post_id);

        return array_filter([
            'content' => __('Nội dung bài', 'spg'),
            'images' => get_post_meta($partner_id, 'pg_article_image_allow', true) ? __('Hình ảnh trong bài', 'spg') : '',
            'meta' => !empty($prompts['meta_prompt']) ? __('Meta title và meta description', 'spg') : '',
            'excerpt' => $this->get_excerpt_prompt($post_id) !== '' ? __('Mô tả ngắn', 'spg') : '',
            'specs' => $this->specs_enabled($post_id) ? __('Bảng thông số kỹ thuật', 'spg') : '',
        ]);
    }

    /** Mọi phần viết lại được; bỏ hình ảnh nếu bài vốn không dùng ảnh. */
    private function default_rewrite_parts(int $post_id): array
    {
        $parts = array_keys($this->rewrite_part_options($post_id));

        return array_filter((array) get_post_meta($post_id, 'pg_input_images', true)) ? $parts : array_values(array_diff($parts, ['images']));
    }

    /** Lý do không viết lại được các phần đã chọn, hoặc null. */
    private function rewrite_error(int $post_id, array $parts): ?WP_Error
    {
        if ((int) get_post_meta($post_id, 'pg_handle_push_cms_auto', true) === 1) {
            return new WP_Error('pg_article_pushing', __('Bài đang chờ đăng. Hãy đợi đăng xong rồi viết lại.', 'spg'));
        }
        if (!$parts) {
            return new WP_Error('pg_rewrite_empty', __('Hãy chọn ít nhất một phần để viết lại.', 'spg'));
        }
        if (array_diff($parts, array_keys($this->rewrite_part_options($post_id)))) {
            return new WP_Error('pg_rewrite_unavailable', __('Cấu hình chưa bật hoặc chưa có prompt cho phần đã chọn.', 'spg'));
        }
        if (in_array('images', $parts, true) && !array_filter((array) get_post_meta($post_id, 'pg_input_images', true))) {
            return new WP_Error('pg_rewrite_no_images', __('Ô Hình ảnh đang trống. Hãy nhập auto hoặc link ảnh, hoặc bỏ chọn phần Hình ảnh.', 'spg'));
        }

        return null;
    }

    /** Giữ bản cũ và chuẩn bị bài cho lần viết lại. */
    private function prepare_rewrite(int $post_id, array $parts): void
    {
        wp_save_post_revision($post_id);

        $content = (string) get_post_field('post_content', $post_id, 'raw');
        $with_content = in_array('content', $parts, true);
        if (in_array('images', $parts, true)) {
            // Đổi bối cảnh và góc chụp để không ra lại ảnh như lần trước.
            update_post_meta($post_id, 'pg_image_round', (int) get_post_meta($post_id, 'pg_image_round', true) + 1);
            if (!$with_content) {
                wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => trim(preg_replace(self::CONTENT_IMAGE_PATTERN, '', $content) ?? $content)]));
            }
        } elseif ($with_content && preg_match_all(self::CONTENT_IMAGE_PATTERN, $content, $matches)) {
            // Nội dung mới không có ảnh: giữ ảnh cũ để đặt lại sau khi viết xong.
            update_post_meta($post_id, 'pg_rewrite_images', wp_slash(array_values(array_unique($matches[0]))));
        }
        if (array_diff(self::REWRITE_PARTS, $parts, $this->specs_enabled($post_id) ? [] : ['specs'])) {
            update_post_meta($post_id, 'pg_rewrite_parts', $parts);
        }
    }

    /** @return string[] Các phần đang được viết lại; rỗng nếu quy trình đang viết toàn bộ bài. */
    private function get_rewrite_parts(int $post_id): array
    {
        $parts = (int) get_post_meta($post_id, 'pg_crawl_status', true) === 1 ? get_post_meta($post_id, 'pg_rewrite_parts', true) : [];

        return is_array($parts) ? $parts : [];
    }

    private function writes_part(int $post_id, string $part): bool
    {
        $parts = $this->get_rewrite_parts($post_id);

        return !$parts || in_array($part, $parts, true);
    }

    private function clear_rewrite_state(int $post_id): void
    {
        delete_post_meta($post_id, 'pg_rewrite_parts');
        delete_post_meta($post_id, 'pg_rewrite_images');
    }

    /** Bước đầu tiên từ $step trở đi thuộc phần được viết. */
    private function next_rewrite_step(int $post_id, int $step): int
    {
        $steps = $this->generator_step_map();
        while ($step < count($steps) - 1 && !$this->step_writes_selected_part($post_id, $steps[$step][0])) {
            if ($steps[$step][0] === 'handle_article_images') {
                $this->put_back_images($post_id);
            }
            $step++;
        }

        return $step;
    }

    private function step_writes_selected_part(int $post_id, ?string $method): bool
    {
        return match ($method) {
            null, 'handle_article_auto_push' => true,
            'handle_article_specs' => $this->specs_enabled($post_id) && $this->writes_part($post_id, 'specs'),
            'handle_article_images' => $this->writes_part($post_id, 'images'),
            'handle_article_meta' => $this->writes_part($post_id, 'meta') || $this->writes_part($post_id, 'excerpt'),
            default => $this->writes_part($post_id, 'content'),
        };
    }

    /** Chỉ viết lại nội dung: đặt ảnh cũ vào bài mới. */
    private function put_back_images(int $post_id): void
    {
        $images = get_post_meta($post_id, 'pg_rewrite_images', true);
        $content = (string) get_post_field('post_content', $post_id, 'raw');
        if (is_array($images) && $images && !preg_match('/<img\b/i', $content)) {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $this->spread_images($content, $images)]));
        }
    }

    /**
     * Rải ảnh vào cuối các mục, theo đúng thứ tự.
     *
     * @param string[] $images HTML hoặc shortcode của từng ảnh.
     */
    private function spread_images(string $content, array $images): string
    {
        $sections = preg_split('/(?=<h[2-6]\b)/i', $content);
        $first = count($sections) > 1 ? 1 : 0; // Phần trước tiêu đề đầu tiên là mở bài.
        $slots = count($sections) - $first;
        foreach ($images as $index => $image) {
            $sections[$first + intdiv($index * $slots, max($slots, count($images)))] .= "\n{$image}\n";
        }

        return implode('', $sections);
    }

    /** Câu hỏi trước khi viết lại. */
    private function rewrite_confirm_message(int $post_id): string
    {
        // Mỗi lần viết tạo khoảng 6 bản sửa đổi, giữ quá ít thì bản cũ bị đẩy ra.
        $kept = wp_revisions_to_keep(get_post($post_id));
        $message = $kept < 0 || $kept >= 10
            ? __('Bản hiện tại được lưu trong Bản sửa đổi của bài.', 'spg')
            : __('Website đang tắt hoặc giới hạn Bản sửa đổi nên có thể KHÔNG lấy lại được bản hiện tại.', 'spg');
        if (
            $this->get_publish_target((int) get_post_meta($post_id, 'pg_partner', true)) === 'webhook'
            && get_post_meta($post_id, 'pg_link_cms', true)
        ) {
            $message .= ' ' . __('Bài đã gửi sang CMS; gửi lại có thể tạo thêm một bài bên đó.', 'spg');
        }

        return __('Viết lại bài này bằng AI?', 'spg') . ' ' . $message;
    }
}
