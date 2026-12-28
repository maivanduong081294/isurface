<?php

/** Nút "Hướng dẫn" và popup hướng dẫn kèm mẫu prompt ngành laptop trên các trang quản trị của plugin. */
trait SOCPostGenerationGuideTrait
{
    private function register_guide_hooks(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_guide_assets']);
        add_action('admin_footer', [$this, 'render_guide']);
    }

    private function is_guide_screen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen && (
            ($_GET['page'] ?? '') === 'pg-create-articles'
            || (in_array($screen->post_type, ['post_generation', 'post_generation_item'], true)
                && in_array($screen->base, ['post', 'edit'], true))
            || $screen->id === 'edit-gemini_api'
        );
    }

    public function enqueue_guide_assets(): void
    {
        if ($this->is_guide_screen()) {
            wp_enqueue_style('pg-guide', self::css_uri() . 'guide.css', [], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/css/guide.css'));
            wp_enqueue_script('pg-guide', self::js_uri() . 'guide.js', [], self::VERSION . '.' . filemtime(self::ADMIN_PATH . 'assets/js/guide.js'), true);
        }
    }

    public function render_guide(): void
    {
        if (!$this->is_guide_screen()) {
            return;
        }

        $shop = html_entity_decode(get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: 'shop';
        $prompts = include __DIR__ . '/guide-prompts.php';
        array_walk_recursive($prompts, static function (&$value) use ($shop): void {
            $value = str_replace(['[TÊN SHOP]', "\r\n"], [$shop, "\n"], $value);
        });
        // Chỉ trang sửa cấu hình mới có các ô prompt để điền.
        $screen = get_current_screen();
        $can_fill = $screen->base === 'post' && $screen->post_type === 'post_generation';
        $create_url = $this->create_articles_url();
        $api_url = $this->api_key_list_url();
        $current = $screen->id === 'edit-gemini_api' ? 'keys' : 'intro';

        include self::TEMPLATES_PATH . 'guide.php';
    }

    /** Một mẫu prompt: tên ô, ghi chú, nội dung và các nút. */
    private function render_guide_prompt(array $prompt, bool $can_fill): void
    {
        $id = 'pg-guide-' . $prompt['key'];
        ?>
        <section class="pg-guide-prompt">
            <div class="pg-guide-prompt-head">
                <h4 id="<?php echo esc_attr($id); ?>-title"><?php if (!empty($prompt['step'])) : ?><span class="pg-guide-num<?php echo $prompt['step'] === '•' ? ' is-shared' : ''; ?>"><?php echo $prompt['step'] === '•' ? '<span class="dashicons dashicons-menu" aria-hidden="true"></span>' : esc_html($prompt['step']); ?></span><?php endif; ?><?php echo esc_html($prompt['title']); ?><?php if (!empty($prompt['badge'])) : ?> <span class="pg-guide-badge is-best"><?php echo esc_html($prompt['badge']); ?></span><?php endif; ?></h4>
                <span class="pg-guide-actions">
                    <button type="button" class="button button-small" data-guide-copy="<?php echo esc_attr($id); ?>"><?php esc_html_e('Sao chép', 'spg'); ?></button>
                    <?php if ($can_fill && $prompt['field'] !== '') : ?>
                        <button type="button" class="button button-small button-primary" data-guide-fill="<?php echo esc_attr($id); ?>" data-field="<?php echo esc_attr($prompt['field']); ?>"<?php if (!empty($prompt['look'])) : ?> data-look="<?php echo esc_attr($prompt['look']); ?>"<?php endif; ?>><?php esc_html_e('Điền vào ô', 'spg'); ?></button>
                    <?php endif; ?>
                </span>
            </div>
            <?php if ($prompt['note'] !== '') : ?>
                <p><?php echo esc_html($prompt['note']); ?></p>
            <?php endif; ?>
            <details>
                <summary><?php esc_html_e('Xem nội dung mẫu', 'spg'); ?></summary>
                <textarea id="<?php echo esc_attr($id); ?>" aria-labelledby="<?php echo esc_attr($id); ?>-title" rows="<?php echo esc_attr((string) min(14, substr_count($prompt['text'], "\n") + 2)); ?>" readonly><?php echo esc_textarea($prompt['text']); ?></textarea>
            </details>
        </section>
        <?php
    }
}
