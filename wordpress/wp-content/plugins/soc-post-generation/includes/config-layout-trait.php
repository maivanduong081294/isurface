<?php

/** Bố cục các khung cấu hình bài viết: chia ô theo nhóm, prompt xếp thành từng bước, tách phần giải thích khỏi tên ô. */
trait SOCPostGenerationConfigLayoutTrait
{
    /**
     * Ô không có trong danh sách vẫn hiện ở cuối khung.
     *
     * @return array<string, array<int, array{title: string, help?: string, style?: string, fields: string[]}>>
     */
    private function config_sections(): array
    {
        return [
            'post_generation-admin-config' => [
                [
                    'title' => __('Model AI', 'spg'),
                    'fields' => ['pg_ai_content', 'pg_ai_image', 'pg_article_limit_gen', 'pg_gemini_hedge_allow'],
                ],
                [
                    'title' => __('Nội dung tạo kèm bài viết', 'spg'),
                    'help' => __('Bật loại nào thì phần cài đặt của loại đó hiện ra bên dưới.', 'spg'),
                    'fields' => ['pg_article_image_allow', 'pg_article_gallery_allow', 'pg_article_thumbnail_allow', 'pg_article_audio_allow', 'pg_article_video_allow'],
                ],
                [
                    'title' => __('Tra nguồn', 'spg'),
                    'fields' => ['pg_article_research_allow', 'pg_article_source_allow'],
                ],
                [
                    'title' => __('API key riêng', 'spg'),
                    'help' => __('Không bắt buộc. Để trống thì dùng các key trong Danh sách API.', 'spg'),
                    'style' => 'fold',
                    'fields' => ['pg_api_key_content', 'pg_api_key_agnes', 'pg_api_key_image', 'pg_api_key_gemini_paid', 'pg_api_key_agnes_paid', 'pg_paid_daily_limit'],
                ],
                [
                    'title' => __('Render HTML thành ảnh', 'spg'),
                    'help' => __('Dùng cho mẫu ảnh có chữ và mẫu ảnh blog.', 'spg'),
                    'style' => 'fold',
                    'fields' => ['pg_render_api_url', 'pg_render_api_key'],
                ],
            ],
            'post_generation-article' => [
                [
                    'title' => __('Trình bày', 'spg'),
                    'fields' => ['pg_article_heading', 'pg_article_sapo', 'pg_prompt_example'],
                ],
                [
                    'title' => __('Prompt theo từng bước', 'spg'),
                    'help' => __('Bối cảnh dùng chung cho mọi bước. Các bước còn lại chạy lần lượt từ trên xuống.', 'spg'),
                    'style' => 'steps',
                    'fields' => ['pg_prompt_system_intro', 'pg_prompt_keyword', 'pg_prompt_outline', 'pg_prompt_article', 'pg_prompt_main_check', 'pg_prompt_meta', 'pg_qc_prompt_content'],
                ],
                [
                    'title' => __('Trang nguồn', 'spg'),
                    'help' => __('Có tác dụng khi đang bật tra nguồn.', 'spg'),
                    'fields' => ['pg_sources_prompt_content'],
                ],
                [
                    'title' => __('Cấu hình riêng theo danh mục', 'spg'),
                    'fields' => ['pg_article_prompt_configs'],
                ],
            ],
        ];
    }

    /** @param array<string, string> $rendered HTML từng ô, theo tên ô. */
    private function arrange_config_fields(string $layout, array $rendered, array $fields): string
    {
        $html = '';
        foreach ($this->config_sections()[$layout] ?? [] as $section) {
            $inner = '';
            foreach ($section['fields'] as $key) {
                if (!isset($rendered[$key])) {
                    continue;
                }
                $inner .= ($section['style'] ?? '') === 'steps'
                    ? $this->config_step($key, $rendered[$key], $fields[$key] ?? [])
                    : $rendered[$key];
                unset($rendered[$key]);
            }
            if ($inner === '') {
                continue;
            }
            $head = sprintf('<h3>%s</h3>', esc_html($section['title']))
                . (isset($section['help']) ? sprintf('<p class="description">%s</p>', esc_html($section['help'])) : '');
            $html .= ($section['style'] ?? '') === 'fold'
                ? "<details class=\"pg-cfg-section pg-cfg-fold\"><summary>{$head}</summary><div class=\"pg-cfg-fields\">{$inner}</div></details>"
                : sprintf('<section class="pg-cfg-section"><div class="pg-cfg-head">%s</div><div class="%s">%s</div></section>', $head, ($section['style'] ?? '') === 'steps' ? 'pg-cfg-steps' : 'pg-cfg-fields', $inner);
        }
        $rest = implode('', $rendered);

        return '<div class="pg-cfg">' . $html . ($rest !== '' ? "<div class=\"pg-cfg-fields\">{$rest}</div>" : '') . '</div>';
    }

    private function config_step(string $key, string $field_html, array $field): string
    {
        [$title, $help] = $this->split_field_title((string) ($field['title'] ?? $key));
        // Cả nhóm đều là prompt nên không nhắc lại ở từng bước.
        $title = (string) preg_replace_callback('/^Prompt\s+(?:-\s+)?(\p{L})/u', static fn(array $match): string => mb_strtoupper($match[1]), $title);

        return sprintf(
            '<details class="pg-cfg-step%s"><summary><span class="pg-cfg-step-title">%s%s</span><span class="pg-cfg-size" data-unit="%s" data-empty="%s"></span></summary>%s</details>',
            $key === 'pg_prompt_system_intro' ? ' is-shared' : '',
            esc_html($title . ($help !== '' ? " ({$help})" : '')),
            !empty($field['required']) ? ' <span class="spg-meta-box-required-mark">*</span>' : '',
            esc_attr__('từ', 'spg'),
            esc_attr__('Chưa nhập', 'spg'),
            $field_html
        );
    }

    /**
     * "Tên ô (giải thích)" hoặc "Tên ô: giải thích" thành hai phần; bỏ tiền tố "Mặc định -" đã có ở tên nhóm.
     *
     * @return array{0: string, 1: string}
     */
    private function split_field_title(string $title): array
    {
        $title = trim((string) preg_replace('/^(?:Mặc định|Default)\s+-\s+/u', '', trim($title)));
        // "Prompt - Bối cảnh" thành "Prompt bối cảnh"; giữ nguyên từ viết tắt.
        $title = (string) preg_replace_callback('/^Prompt\s+-\s+(\p{L})(?=\p{Ll}|\s)/u', static fn(array $match): string => 'Prompt ' . mb_strtolower($match[1]), $title);
        $help = '';
        if (preg_match('/^([^(:]{3,}?)\s*\((.+\s.+)\)$/us', $title, $match) || preg_match('/^([^(:]{3,}?):\s+(.+)$/us', $title, $match)) {
            [, $title, $help] = $match;
        }

        return [mb_strtoupper(mb_substr($title, 0, 1)) . mb_substr($title, 1), $help === '' ? '' : mb_strtoupper(mb_substr($help, 0, 1)) . mb_substr($help, 1)];
    }

    private function field_label(string $title, string $mark, string $for, string $class = ''): string
    {
        [$name, $help] = $this->split_field_title($title);

        return sprintf('<label%s%s>%s%s</label>', $class !== '' ? ' class="' . esc_attr($class) . '"' : '', $for !== '' ? ' for="' . esc_attr($for) . '"' : '', esc_html($name), $mark)
            . ($help !== '' ? '<p class="description pg-cfg-help">' . esc_html($help) . '</p>' : '');
    }
}
