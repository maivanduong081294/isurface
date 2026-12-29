<?php
trait SOCPostGenerationMetaBoxesTrait
{
    private function get_meta_boxes(): array
    {
        return [
            'post_generation' => [
                [
                    'id'    => 'admin-config',
                    'title' => __('AI và nội dung cần tạo', 'spg'),
                    'cap'   => 'manage_options',
                ],
                [
                    'id'    => 'publish',
                    'title' => __('Nơi đăng bài', 'spg'),
                ],
                [
                    'id'    => 'webhook',
                    'title' => __('Webhook', 'spg'),
                    'condition' => [
                        'field' => 'pg_publish_target',
                        'value' => 'webhook',
                        'operator' => '==',
                    ],
                ],
                [
                    'id'    => 'article',
                    'title' => __('Bài viết', 'spg'),
                ],
                [
                    'id'    => 'media',
                    'title' => __('Cài đặt chung cho ảnh', 'spg'),
                    'condition' => [
                        'any' => [
                            [
                                'field' => 'pg_article_image_allow',
                                'value' => '1',
                                'operator' => '==',
                            ],
                            [
                                'field' => 'pg_article_gallery_allow',
                                'value' => '1',
                                'operator' => '==',
                            ],
                        ],
                    ],
                ],
                [
                    'id'    => 'thumbnail',
                    'title' => __('Ảnh đại diện', 'spg'),
                    'condition' => [
                        'field' => 'pg_article_thumbnail_allow',
                        'value' => '1',
                        'operator' => '==',
                    ],
                ],
                [
                    'id'    => 'image',
                    'title' => __('Ảnh trong bài', 'spg'),
                    'condition' => [
                        'field' => 'pg_article_image_allow',
                        'value' => '1',
                        'operator' => '==',
                    ],
                ],
                [
                    'id'    => 'gallery',
                    'title' => __('Thư viện ảnh', 'spg'),
                    'condition' => [
                        'field' => 'pg_article_gallery_allow',
                        'value' => '1',
                        'operator' => '==',
                    ],
                ],
                [
                    'id'    => 'audio',
                    'title' => __('Audio', 'spg'),
                    'condition' => [
                        'field' => 'pg_article_audio_allow',
                        'value' => '1',
                        'operator' => '==',
                    ],
                ],
                [
                    'id'    => 'video',
                    'title' => __('Video', 'spg'),
                    'condition' => [
                        'field' => 'pg_article_video_allow',
                        'value' => '1',
                        'operator' => '==',
                    ],
                ],
            ],
            'gemini_api' => [
                [
                    'id'    => 'config',
                    'title' => __('Config', 'spg'),
                ],
            ],
            'post_generation_item' => [
                [
                    'id'      => 'target',
                    'title'   => __('Loại nội dung (CPT)', 'spg'),
                    'context' => 'side',
                ],
                [
                    'id'      => 'media-sidebar',
                    'title'   => __('Post Media', 'spg'),
                    'context' => 'side',
                ],
            ],
        ];
    }

    public function add_meta_boxes($post_type = '', $post = null)
    {
        $meta_boxes = $this->get_meta_boxes();

        foreach ($meta_boxes as $post_type => $groups) {
            foreach ($groups as $group) {
                $layout = $post_type . '-' . $group['id'];
                if (
                    !$this->user_can_meta_box($group)
                    || !$this->layout_is_available_for_post(
                        $layout,
                        is_object($post) && isset($post->ID) ? (int) $post->ID : 0
                    )
                    || !method_exists($this, $this->meta_fields_method($layout))
                ) {
                    continue;
                }

                $box_id = 'soc_' . $post_type . '_' . $group['id'];
                // Khung chưa đủ điều kiện vẫn có trên trang nhưng bị ẩn, để admin.js hiện ra ngay khi bật nút cho phép.
                if (!$this->meta_box_condition_is_met($group, $post)) {
                    add_filter("postbox_classes_{$post_type}_{$box_id}", static fn(array $classes): array => [...$classes, 'spg-box-hidden']);
                }
                add_meta_box(
                    $box_id,
                    $group['title'],
                    [$this, 'meta_box_render'],
                    $post_type,
                    $group['context'] ?? 'normal',
                    'high',
                    [
                        'layout' => $layout,
                        'cap' => $group['cap'] ?? '',
                        'context' => $group['context'] ?? 'normal',
                        'condition' => $group['condition'] ?? [],
                    ]
                );
            }
        }
    }

    public function meta_box_render($post, $meta_box)
    {
        $layout = $meta_box['args']['layout'] ?? '';
        if (
            !$layout
            || !$this->user_can_layout($layout, $post->ID, false)
            || !method_exists($this, $this->meta_fields_method($layout))
        ) {
            return;
        }

        static $nonce_printed = [];
        if (empty($nonce_printed[$post->post_type])) {
            wp_nonce_field(
                'soc_' . $post->post_type . '_save',
                'soc_' . $post->post_type . '_nonce'
            );
            $nonce_printed[$post->post_type] = true;
        }

        if (!empty($meta_box['args']['condition'])) {
            printf('<span hidden data-spg-box-condition="%s"></span>', esc_attr((string) wp_json_encode($this->normalize_field_condition($meta_box['args']['condition']))));
        }

        if (($meta_box['args']['context'] ?? 'normal') === 'side') {
            $this->render_layout_post_fields($post->ID, $layout, 0);
            return;
        }

        $this->render_layout_post_fields($post->ID, $layout, 0, true);
    }

    public function register_srcset_token_meta_box(WP_Post $post): void
    {
        if (!current_user_can('manage_options') || !current_user_can('edit_post', $post->ID)) {
            return;
        }

        add_meta_box(
            'soc_post_generation_srcset_token',
            __('Srcset Token', 'spg'),
            [$this, 'render_srcset_token_meta_box'],
            'post_generation'
        );
    }

    public function render_srcset_token_meta_box(WP_Post $post): void
    {
        $token = $this->get_partner_srcset_token($post->ID);
        wp_nonce_field('pg_save_srcset_token_' . $post->ID, 'pg_srcset_token_nonce', false);
        ?>
        <p><code><?php echo esc_html(rest_url('pg/v1/post-generation-items')); ?></code></p>
        <?php if ($token !== '') : ?>
            <p>
                <label for="pg_srcset_token"><?php esc_html_e('Srcset Token hiện tại', 'spg'); ?></label>
                <input type="text" id="pg_srcset_token" class="widefat code" readonly value="<?php echo esc_attr($token); ?>">
            </p>
        <?php endif; ?>
        <p>
            <label for="pg_srcset_token_action"><?php esc_html_e('Thao tác với token khi lưu', 'spg'); ?></label>
            <select id="pg_srcset_token_action" name="pg_srcset_token_action">
                <option value=""><?php esc_html_e('Giữ nguyên', 'spg'); ?></option>
                <option value="generate"><?php echo esc_html($token === '' ? __('Tạo token', 'spg') : __('Đổi token', 'spg')); ?></option>
                <?php if ($token !== '') : ?>
                    <option value="revoke"><?php esc_html_e('Thu hồi token', 'spg'); ?></option>
                <?php endif; ?>
            </select>
        </p>
        <p class="description"><?php esc_html_e('Gửi token qua header Authorization: Bearer. API chỉ nhận token của cấu hình đã xuất bản hoặc ở chế độ riêng tư. Token cũ hết hiệu lực khi đổi hoặc thu hồi.', 'spg'); ?></p>
        <?php
    }

    public function save_srcset_token_meta_box(int $post_id): void
    {
        $nonce = $_POST['pg_srcset_token_nonce'] ?? '';
        if (
            (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || !is_string($nonce)
            || !wp_verify_nonce(wp_unslash($nonce), 'pg_save_srcset_token_' . $post_id)
            || !current_user_can('manage_options')
            || !current_user_can('edit_post', $post_id)
        ) {
            return;
        }

        $action = $_POST['pg_srcset_token_action'] ?? '';
        if ($action === 'generate') {
            update_post_meta($post_id, '_pg_srcset_token_seed', bin2hex(random_bytes(32)));
        } elseif ($action === 'revoke') {
            delete_post_meta($post_id, '_pg_srcset_token_seed');
        }
    }

    private function get_partner_srcset_token(int $partner_id): string
    {
        $seed = get_post_meta($partner_id, '_pg_srcset_token_seed', true);
        if (!is_string($seed) || $seed === '') {
            return '';
        }

        $signature = hash_hmac('sha256', "spg-srcset:{$partner_id}:{$seed}", wp_salt('auth'));
        return "pg_{$partner_id}.{$signature}";
    }

    private function meta_fields_method(string $slug): string
    {
        return preg_replace('/[^a-z0-9_]/', '_', strtolower($slug)) . '_meta_fields';
    }

    /** Không xét điều kiện hiện khung ở đây: save_layout_post_fields() xét sau khi nút cho phép vừa gạt đã được lưu. */
    private function get_layout_slugs(string $post_type = '', int $post_id = 0): array
    {
        $slugs = [];

        foreach ($this->get_meta_boxes() as $type => $groups) {
            if ($post_type !== '' && $type !== $post_type) {
                continue;
            }
            foreach ($groups as $group) {
                if (!$this->user_can_meta_box($group)) {
                    continue;
                }

                $slug = $type . '-' . $group['id'];
                if (!$this->layout_is_available_for_post($slug, $post_id)) {
                    continue;
                }

                if (!method_exists($this, $this->meta_fields_method($slug))) {
                    continue;
                }

                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    private function user_can_meta_box(array $meta_box): bool
    {
        return empty($meta_box['cap']) || current_user_can($meta_box['cap']);
    }

    private function user_can_layout(string $layout, int $post_id = 0, bool $check_condition = true): bool
    {
        foreach ($this->get_meta_boxes() as $post_type => $groups) {
            foreach ($groups as $group) {
                if ($layout === $post_type . '-' . $group['id']) {
                    return $this->user_can_meta_box($group)
                        && (!$check_condition || $this->meta_box_condition_is_met($group, $post_id))
                        && $this->layout_is_available_for_post($layout, $post_id);
                }
            }
        }

        return false;
    }

    private function meta_box_condition_is_met(array $meta_box, $post): bool
    {
        if (empty($meta_box['condition']) || !is_array($meta_box['condition'])) {
            return true;
        }

        $post_id = is_object($post) && isset($post->ID)
            ? (int) $post->ID
            : (int) $post;
        if ($post_id <= 0) {
            return false;
        }

        return $this->meta_field_condition_matches($meta_box['condition'], $post_id);
    }

    private function meta_field_condition_matches(array $condition, int $post_id): bool
    {
        foreach (['any', 'all'] as $relation) {
            if (!isset($condition[$relation]) || !is_array($condition[$relation])) {
                continue;
            }

            $results = [];
            foreach ($condition[$relation] as $child_condition) {
                $results[] = is_array($child_condition)
                    && $this->meta_field_condition_matches($child_condition, $post_id);
            }
            $matches = $relation === 'any'
                ? in_array(true, $results, true)
                : !in_array(false, $results, true);

            return ($condition['action'] ?? 'show') === 'hide' ? !$matches : $matches;
        }

        if (empty($condition['field'])) {
            return true;
        }

        $value = $condition['field'] === 'pg_publish_target'
            ? $this->get_publish_target($post_id)
            : get_post_meta($post_id, $condition['field'], true);
        $expected = $condition['value'] ?? '';
        switch ($condition['operator'] ?? '==') {
            case '!=':
                $matches = (string) $value !== (string) $expected;
                break;
            case 'contains':
                $matches = is_array($value)
                    ? in_array($expected, $value, true)
                    : strpos((string) $value, (string) $expected) !== false;
                break;
            case 'not_contains':
                $matches = is_array($value)
                    ? !in_array($expected, $value, true)
                    : strpos((string) $value, (string) $expected) === false;
                break;
            case 'checked':
                $matches = in_array($value, [true, 1, '1', 'true'], true);
                break;
            case 'unchecked':
                $matches = !in_array($value, [true, 1, '1', 'true'], true);
                break;
            case 'empty':
                $matches = $value === '' || $value === null || $value === [];
                break;
            case 'not_empty':
                $matches = !($value === '' || $value === null || $value === []);
                break;
            case '==':
            default:
                $matches = (string) $value === (string) $expected;
                break;
        }

        return ($condition['action'] ?? 'show') === 'hide' ? !$matches : $matches;
    }

    private function resolve_meta_fields($source): array
    {
        if (is_array($source)) {
            return $source;
        }

        $method = $this->meta_fields_method((string) $source);

        return method_exists($this, $method) ? (array) $this->$method() : [];
    }

    private function layout_is_available_for_post(string $layout, int $post_id): bool
    {
        if ($layout === 'post_generation_item-target') {
            // Bài đã đăng thì không đổi CPT được nữa.
            return $this->get_item_target_fields($post_id) !== [] && !$this->get_site_post_id($post_id);
        }
        if ($layout !== 'post_generation_item-media-sidebar') {
            return true;
        }

        return $this->get_post_media_sidebar_fields($post_id) !== [];
    }

    /** Để layout 'target' được đăng ký; field thật phụ thuộc cấu hình của từng bài. */
    public function post_generation_item_target_meta_fields(): array
    {
        return [];
    }

    private function get_item_target_fields(int $post_id): array
    {
        $partner_id = $post_id > 0 ? (int) get_post_meta($post_id, 'pg_partner', true) : 0;
        if ($partner_id <= 0 || $this->get_publish_target($partner_id) !== 'site') {
            return [];
        }

        $options = array_intersect_key($this->get_available_target_post_types(), $this->get_site_targets($partner_id));

        return $options ? [
            'pg_target_post_type' => [
                'type'     => 'select',
                'title'    => __('Đăng vào', 'spg'),
                'options'  => $options,
                'sanitize' => 'sanitize_key',
            ],
        ] : [];
    }

    private function get_post_media_sidebar_fields(int $post_id): array
    {
        $partner_id = $post_id > 0 ? (int) get_post_meta($post_id, 'pg_partner', true) : 0;
        if ($partner_id <= 0) {
            return [];
        }

        $fields = $this->post_generation_item_media_sidebar_meta_fields();
        $job = get_post_meta($post_id, self::PARTNER_MEDIA_JOB_META, true);
        $rules = [
            'pg_post_audio' => ['audio', 'pg_article_audio_allow'],
            'pg_post_gallery' => ['gallery', 'pg_article_gallery_allow'],
            'pg_post_video' => ['video', 'pg_article_video_allow'],
        ];
        foreach ($rules as $field_key => [$media, $allow_key]) {
            $enabled = (int) get_post_meta($partner_id, $allow_key, true) === 1;
            $imported = !empty($job['media'][$media]) && !empty(get_post_meta($post_id, $field_key, true));
            if (!$enabled && !$imported) {
                unset($fields[$field_key]);
            }
        }

        return $fields;
    }

    private function resolve_meta_fields_for_post($source, int $post_id): array
    {
        if ($source === 'post_generation_item-media-sidebar') {
            return $this->get_post_media_sidebar_fields($post_id);
        }
        if ($source === 'post_generation_item-target') {
            return $this->get_item_target_fields($post_id);
        }

        return $this->resolve_meta_fields($source);
    }

    public function render_layout_post_fields($post_id, $source, int $field_layout = 1, bool $arrange = false)
    {
        $rendered = [];
        $fields = $this->resolve_meta_fields_for_post($source, (int) $post_id);
        if (!empty($fields)) {
            $fields['pg_layouts'] = [
                'type' => 'hidden',
                'id' => '',
                'name' => 'pg_layouts[]',
                'default' => $source,
            ];

            foreach ($fields as $key => $field) {
                if (!is_array($field) || !$this->spg_user_can_field($field)) {
                    continue;
                }

                $type  = $field['type'] ?? 'text';
                $value = metadata_exists('post', $post_id, $key)
                    ? get_post_meta($post_id, $key, true)
                    : ($field['default'] ?? '');
                if ($key === 'pg_publish_target') {
                    $value = $this->get_publish_target((int) $post_id);
                } elseif ($key === 'pg_target_post_type') {
                    $value = $this->get_item_site_target((int) $post_id)['post_type'] ?? '';
                }
                if ($key === 'pg_prompt_article' && is_array($value)) {
                    $default_article_prompt = '';
                    foreach ($value as $legacy_row) {
                        if (
                            is_array($legacy_row)
                            && trim((string) ($legacy_row['category_name'] ?? '')) === ''
                        ) {
                            $default_article_prompt = (string) ($legacy_row['article_prompt'] ?? $legacy_row['prompt'] ?? '');
                            break;
                        }
                    }
                    $value = $default_article_prompt;
                }
                if ($key === 'pg_qc_prompt_content' && !metadata_exists('post', $post_id, $key)) {
                    $value = [
                        'system_intro' => (string) get_post_meta($post_id, 'pg_qc_prompt_system_intro', true),
                        'check_list' => (string) get_post_meta($post_id, 'pg_qc_prompt_check_list', true),
                    ];
                }

                $prompt_default_meta = [
                    'pg_prompt_example' => 'example_ids',
                    'pg_prompt_system_intro' => 'system_intro',
                    'pg_prompt_keyword' => 'keyword_prompt',
                    'pg_prompt_outline' => 'outline_prompt',
                    'pg_prompt_article' => 'article_prompt',
                    'pg_prompt_main_check' => 'main_check_prompt',
                    'pg_prompt_meta' => 'meta_prompt',
                ];
                if (isset($prompt_default_meta[$key]) && !metadata_exists('post', $post_id, $key)) {
                    $saved_configs = get_post_meta($post_id, 'pg_article_prompt_configs', true);
                    if (is_array($saved_configs)) {
                        foreach ($saved_configs as $saved_config) {
                            if (
                                is_array($saved_config)
                                && trim((string) ($saved_config['category_name'] ?? '')) === ''
                                && isset($saved_config[$prompt_default_meta[$key]])
                            ) {
                                $value = $saved_config[$prompt_default_meta[$key]];
                                break;
                            }
                        }
                    }
                    if ($value === ($field['default'] ?? '')) {
                        $legacy_value = get_post_meta($post_id, $key, true);
                        if (is_scalar($legacy_value)) {
                            $value = $legacy_value;
                        }
                    }
                }

                if ($key === 'pg_article_prompt_configs') {
                    if (!metadata_exists('post', $post_id, $key)) {
                        $legacy_article_prompt = get_post_meta($post_id, 'pg_prompt_article', true);
                        if (is_array($legacy_article_prompt)) {
                            $value = [];
                            foreach ($legacy_article_prompt as $article_row) {
                                if (!is_array($article_row) || trim((string) ($article_row['category_name'] ?? '')) === '') {
                                    continue;
                                }
                                $value[] = [
                                    'category_name' => trim((string) ($article_row['category_name'] ?? '')),
                                    'article_prompt' => (string) ($article_row['article_prompt'] ?? $article_row['prompt'] ?? ''),
                                ];
                            }
                        } else {
                            $value = [];
                        }
                    }

                    $value = is_array($value)
                        ? array_values(array_filter($value, static function ($row) {
                            return is_array($row) && trim((string) ($row['category_name'] ?? '')) !== '';
                        }))
                        : [];
                } elseif (in_array($key, [
                    'pg_image_category_configs_post',
                    'pg_image_category_configs_gallery',
                    'pg_thumbnail_category_configs',
                ], true)) {
                    $value = is_array($value)
                        ? array_values(array_filter($value, static function ($row) {
                            return is_array($row) && trim((string) ($row['category_name'] ?? '')) !== '';
                        }))
                        : [];
                }

                if ($type === 'true/false') {
                    $value = $value ? 1 : 0;
                }
                $name = isset($field['name']) && trim($field['name']) ? trim($field['name']) : $key;
                $required = isset($field['required']) && $field['required'] === true;

                $field_args = array_merge($field, [
                    'type'    => $type,
                    'title'   => $field['title'] ?? $key,
                    'id'      => $key,
                    'name'    => $name,
                    'default' => $value,
                    'required' => $required
                ]);
                $rendered[$key] = $this->render_field($field_args, $field_layout);
            }
            echo $arrange ? $this->arrange_config_fields((string) $source, array_filter($rendered), $fields) : implode('', $rendered);
        }
    }

    public function save_layout_post_fields($post_id, $source)
    {
        if (is_string($source) && !$this->user_can_layout($source, (int) $post_id)) {
            return;
        }

        foreach ($this->resolve_meta_fields_for_post($source, (int) $post_id) as $key => $field) {
            if (!is_array($field) || !$this->spg_user_can_field($field)) {
                continue;
            }

            $type = $field['type'] ?? 'text';
            $name = isset($field['name']) && trim($field['name']) ? trim($field['name']) : $key;

            if ($type === 'true/false') {
                $value = isset($_POST[$name]) ? 1 : 0;
            } elseif (in_array($type, ['group', 'repeater'], true)) {
                $raw_value = isset($_POST[$name]) ? wp_unslash($_POST[$name]) : [];
                $existing_value = get_post_meta($post_id, $key, true);
                $value = $this->sanitize_meta_field_value($field, $raw_value, true, $existing_value);
                if ($type === 'repeater' && in_array($key, [
                    'pg_article_prompt_configs',
                    'pg_image_category_configs_post',
                    'pg_image_category_configs_gallery',
                    'pg_thumbnail_category_configs',
                ], true)) {
                    $value = array_values(array_filter($value, static function ($row) {
                        return is_array($row) && trim((string) ($row['category_name'] ?? '')) !== '';
                    }));
                }
            } elseif (isset($_POST[$name])) {
                $value = $type === 'password'
                    ? $this->resolve_posted_secret(
                        wp_unslash($_POST[$name]),
                        get_post_meta($post_id, $key, true),
                        in_array($name, (array) wp_unslash($_POST['pg_clear_secrets'] ?? []), true)
                    )
                    : $this->sanitize_meta_field_value($field, wp_unslash($_POST[$name]));
            } else {
                continue;
            }

            update_post_meta($post_id, $key, $value);
        }
    }

    private function sanitize_meta_field_value(array $field, $raw_value, bool $is_present = true, $existing_value = null)
    {
        $type = $field['type'] ?? 'text';

        if ($type === 'true/false') {
            return $is_present && !empty($raw_value) ? 1 : 0;
        }

        if ($type === 'group') {
            return $this->sanitize_meta_field_collection(
                isset($field['fields']) && is_array($field['fields']) ? $field['fields'] : [],
                is_array($raw_value) ? $raw_value : [],
                is_array($existing_value) ? $existing_value : []
            );
        }

        if ($type === 'repeater') {
            $rows = [];
            $fields = isset($field['fields']) && is_array($field['fields']) ? $field['fields'] : [];
            $existing_rows = is_array($existing_value) ? $existing_value : [];
            foreach (is_array($raw_value) ? $raw_value : [] as $row_key => $row) {
                if (is_array($row)) {
                    $existing_row = isset($existing_rows[$row_key]) && is_array($existing_rows[$row_key])
                        ? $existing_rows[$row_key]
                        : [];
                    $rows[] = $this->sanitize_meta_field_collection($fields, $row, $existing_row);
                }
            }
            return $rows;
        }

        if (!$is_present) {
            return null;
        }

        if ($type === 'media') {
            return absint($raw_value);
        }

        if ($type === 'gallery') {
            $ids = is_array($raw_value) ? $raw_value : explode(',', (string) $raw_value);
            return array_values(array_unique(array_filter(array_map('absint', $ids))));
        }

        $default_sanitize = [
            'textarea' => 'sanitize_textarea_field',
            'editor' => 'wp_kses_post',
        ][$type] ?? 'sanitize_text_field';
        $sanitize = $field['sanitize'] ?? $default_sanitize;
        if (is_array($raw_value)) {
            $value = [];
            foreach ($raw_value as $key => $item) {
                if (is_scalar($item)) {
                    $value[$key] = call_user_func($sanitize, trim((string) $item));
                }
            }
            return $value;
        }

        return is_scalar($raw_value)
            ? call_user_func($sanitize, trim((string) $raw_value))
            : '';
    }

    private function sanitize_meta_field_collection(array $fields, array $values, array $existing_values = []): array
    {
        $sanitized = [];

        foreach ($fields as $field_key => $field) {
            if (!is_array($field)) {
                continue;
            }

            $field_name = isset($field['name']) && $field['name'] !== ''
                ? (string) $field['name']
                : (string) $field_key;
            if (!$this->spg_user_can_field($field)) {
                if (array_key_exists($field_name, $existing_values)) {
                    $sanitized[$field_name] = $existing_values[$field_name];
                }
                continue;
            }

            $field_type = $field['type'] ?? 'text';
            $is_present = array_key_exists($field_name, $values);

            if (!$is_present && !in_array($field_type, ['true/false', 'checkbox', 'group', 'repeater'], true)) {
                continue;
            }

            $value = $this->sanitize_meta_field_value(
                $field,
                $is_present ? $values[$field_name] : null,
                $is_present,
                $existing_values[$field_name] ?? null
            );
            if ($value !== null) {
                $sanitized[$field_name] = $value;
            }
        }

        return $sanitized;
    }

    public function post_generation_admin_config_meta_fields()
    {
        return [
            'pg_ai_content' => [
                'type'    => 'select',
                'title'   => __('AI viết nội dung', 'spg'),
                'default' => 'auto',
                'options' => [
                    'auto'   => __('Cả hai: Gemini làm trước ở mọi bước, lỗi hoặc hết lượt thì Agnes', 'spg'),
                    'split'  => __('Gemini viết và sửa bài, Agnes phân tích và soát lỗi (tiết kiệm lượt Gemini)', 'spg'),
                    'gemini' => __('Chỉ Gemini: bản thường viết và sửa bài, bản Lite phân tích và soát lỗi', 'spg'),
                    'agnes'  => __('Chỉ Agnes: viết, sửa, lọc nguồn và soát lỗi đều bằng Agnes, không gọi Gemini', 'spg'),
                ],
            ],
            'pg_ai_image' => [
                'type'    => 'select',
                'title'   => __('AI tạo ảnh', 'spg'),
                'default' => 'auto',
                'options' => [
                    'auto'   => __('Cả hai: Agnes trước, lỗi hoặc hết lượt thì Gemini', 'spg'),
                    'gemini' => __('Chỉ Gemini (cần key trả phí)', 'spg'),
                    'agnes'  => __('Chỉ Agnes', 'spg'),
                ],
            ],
            'pg_api_key_content' => [
                'type'     => 'password',
                'title'    => __('Key Gemini miễn phí (dùng khi viết nội dung)', 'spg'),
                'sanitize' => 'sanitize_text_field',
            ],
            'pg_api_key_image' => [
                'type'     => 'password',
                'title'    => __('Key Gemini cho ảnh và video', 'spg'),
                'sanitize' => 'sanitize_text_field',
            ],
            'pg_api_key_agnes' => [
                'type'     => 'password',
                'title'    => __('Key Agnes miễn phí (được thử trước các key Agnes trong Danh sách API)', 'spg'),
                'sanitize' => 'sanitize_text_field',
            ],
            'pg_api_key_gemini_paid' => [
                'type'     => 'password',
                'title'    => __('Key Gemini trả phí (chỉ dùng khi key free lỗi hoặc hết lượt)', 'spg'),
                'sanitize' => 'sanitize_text_field',
            ],
            'pg_api_key_agnes_paid' => [
                'type'     => 'password',
                'title'    => __('Key Agnes trả phí (chỉ dùng khi các key trên lỗi hoặc hết lượt)', 'spg'),
                'sanitize' => 'sanitize_text_field',
            ],
            'pg_render_api_url' => [
                'type'     => 'text',
                'title'    => __('Địa chỉ API render HTML thành ảnh (để trống: dùng https://img.contentdigi.com/render khi đã nhập key; không có key thì vẽ chữ bằng Imagick)', 'spg'),
                'sanitize' => 'esc_url_raw',
            ],
            'pg_render_api_key' => [
                'type'     => 'password',
                'title'    => __('Key API render HTML (gửi qua header x-api-key)', 'spg'),
                'sanitize' => 'sanitize_text_field',
            ],
            'pg_paid_daily_limit' => [
                'type'     => 'number',
                'title'    => __('Số lượt gọi key trả phí tối đa mỗi ngày (0 = không giới hạn)', 'spg'),
                'default'  => 200,
                'sanitize' => 'absint',
            ],
            'pg_article_limit_gen' => [
                'type'     => 'number',
                'title'    => __('Số lượng bài tạo cùng lúc', 'spg'),
                'default'  => 1,
                'sanitize' => function ($v) {
                    return max(1, min(20, intval($v)));
                },
            ],
            'pg_gemini_hedge_allow' => [
                'type'    => 'true/false',
                'title'   => __('Mở luồng thứ hai khi Gemini trả lời chậm: quá 130 giây thì hỏi thêm bằng key khác, bên nào trả lời trước thì lấy. Tắt để tiết kiệm lượt gọi và token, nhưng có thể viết lâu hơn', 'spg'),
                'default' => 1,
                'condition' => [
                    'field'    => 'pg_ai_content',
                    'value'    => 'agnes',
                    'operator' => '!=',
                ],
            ],
            'pg_article_research_allow' => [
                'type'    => 'true/false',
                'title'   => __('Tra nguồn bằng Tavily trước khi viết: tốn khoảng 4–5 credit mỗi bài (cần key Tavily). Tắt thì cấu hình này không dùng key Tavily', 'spg'),
                'default' => 1,
            ],
            'pg_article_source_allow' => [
                'type'  => 'true/false',
                'title' => __('Hiện mục Nguồn tham khảo cuối bài: chỉ có khi đang bật tra nguồn. Tắt thì vẫn tra nguồn để viết, chỉ không ghi ra', 'spg'),
            ],
            'pg_article_image_allow' => [
                'type'  => 'true/false',
                'title' => __('Cho phép tạo Hình ảnh', 'spg'),
            ],
            'pg_article_audio_allow' => [
                'type'  => 'true/false',
                'title' => __('Cho phép tạo Audio', 'spg'),
            ],
            'pg_article_gallery_allow' => [
                'type'  => 'true/false',
                'title' => __('Cho phép tạo Gallery', 'spg'),
            ],
            'pg_article_thumbnail_allow' => [
                'type'  => 'true/false',
                'title' => __('Cho phép tạo Thumbnail', 'spg'),
            ],
            'pg_article_video_allow' => [
                'type'  => 'true/false',
                'title' => __('Cho phép tạo Video', 'spg'),
            ],
        ];
    }

    public function post_generation_publish_meta_fields()
    {
        return [
            'pg_publish_target' => [
                'type'    => 'select',
                'title'   => __('Đăng bài vào', 'spg'),
                'cap'     => 'manage_pg_partner',
                'options' => [
                    'site'    => __('Website này', 'spg'),
                    'webhook' => __('CMS khác qua webhook (lưu để hiện phần cấu hình)', 'spg'),
                ],
            ],
            'pg_url_source' => [
                'type'    => 'select',
                'title'   => __('Đường dẫn (URL) bài mới lấy theo (không đổi bài đã đăng và sản phẩm)', 'spg'),
                'default' => 'keyword',
                'options' => [
                    'keyword' => __('Từ khóa chính (ngắn hơn)', 'spg'),
                    'title'   => __('Tiêu đề bài', 'spg'),
                ],
            ],
            'pg_webhook_auto_push' => [
                'type'    => 'true/false',
                'title'   => __('Tự động đăng khi viết xong', 'spg'),
                'default' => 1,
            ],
            'pg_site_targets' => [
                'type'      => 'repeater',
                'title'     => __('Các loại nội dung (CPT) cần viết', 'spg'),
                'cap'       => 'manage_pg_partner',
                'default'   => [$this->site_target_defaults()],
                'condition' => [
                    'field'    => 'pg_publish_target',
                    'value'    => 'site',
                    'operator' => '==',
                ],
                'fields'    => [
                    'post_type' => [
                        'type'    => 'select',
                        'title'   => __('Loại nội dung (CPT)', 'spg'),
                        'options' => $this->get_available_target_post_types(),
                    ],
                    'post_status' => [
                        'type'    => 'select',
                        'title'   => __('Trạng thái khi đăng', 'spg'),
                        'default' => 'draft',
                        'options' => [
                            'draft'   => __('Bản nháp', 'spg'),
                            'pending' => __('Chờ duyệt', 'spg'),
                            'publish' => __('Xuất bản ngay', 'spg'),
                            'private' => __('Riêng tư', 'spg'),
                        ],
                    ],
                    'context_prompt' => [
                        'type'  => 'textarea',
                        'title' => __('Yêu cầu riêng cho CPT này (bổ sung vào Prompt bối cảnh)', 'spg'),
                    ],
                    'excerpt_allow' => [
                        'type'    => 'true/false',
                        'title'   => __('Viết mô tả ngắn', 'spg'),
                        'default' => 1,
                    ],
                    'excerpt_prompt' => [
                        'type'      => 'textarea',
                        'title'     => __('Prompt - Mô tả ngắn (để trống sẽ dùng prompt mặc định)', 'spg'),
                        'condition' => [
                            'field'    => 'excerpt_allow',
                            'operator' => 'checked',
                        ],
                    ],
                    'spec_allow' => [
                        'type'      => 'true/false',
                        'title'     => __('Tạo bảng thông số kỹ thuật (thuộc tính và nhóm thông số của WooCommerce)', 'spg'),
                        'condition' => [
                            'field'    => 'post_type',
                            'value'    => 'product',
                            'operator' => '==',
                        ],
                    ],
                ],
            ],
        ];
    }

    public function post_generation_webhook_meta_fields()
    {
        return [
            'pg_webhook' => [
                'type'     => 'text',
                'title'    => __('Partner Webhook API', 'spg'),
                'required' => true,
            ],
            'pg_webhook_header' => [
                'type'  => 'repeater',
                'title'    => __('Webhook Header Configs', 'spg'),
                'fields' => [
                    'pg_webhook_header_value' => [
                        'type'  => 'text',
                        'title' => __('Value', 'spg'),
                    ],
                ],
            ],
            'pg_fields' => [
                'type'  => 'group',
                'title'    => __('Webhook Data Send', 'spg'),
                'fields' => [
                    'pg_field_send_post_id' => [
                        'type'  => 'true/false',
                        'title' => __('Send Post ID', 'spg'),
                    ],
                    'pg_field_post_id' => [
                        'type'  => 'text',
                        'title' => __('Post ID', 'spg'),
                        'condition' => [
                            'field' => 'pg_field_send_post_id',
                            'value' => '1',
                            'operator' => '==',
                        ],
                    ],
                    'pg_field_category' => [
                        'type'  => 'text',
                        'title' => __('Category', 'spg'),
                    ],
                    'pg_field_title' => [
                        'type'  => 'text',
                        'title' => __('Title', 'spg'),
                    ],
                    'pg_field_slug' => [
                        'type'  => 'text',
                        'title' => __('Slug', 'spg'),
                    ],
                    'pg_field_description' => [
                        'type'  => 'text',
                        'title' => __('Description', 'spg'),
                    ],
                    'pg_field_meta_title' => [
                        'type'  => 'text',
                        'title' => __('Meta Title', 'spg'),
                    ],
                    'pg_field_meta_description' => [
                        'type'  => 'text',
                        'title' => __('Meta Description', 'spg'),
                    ],
                    'pg_field_meta_keywords' => [
                        'type'  => 'text',
                        'title' => __('Meta Keywords', 'spg'),
                    ],
                    'pg_field_audio' => [
                        'type'  => 'text',
                        'title' => __('Audio', 'spg'),
                        'condition' => [
                            'field' => 'pg_article_audio_allow',
                            'value' => '1',
                            'operator' => '==',
                        ],
                    ],
                    'pg_field_gallery' => [
                        'type'  => 'text',
                        'title' => __('Gallery', 'spg'),
                        'condition' => [
                            'field' => 'pg_article_gallery_allow',
                            'value' => '1',
                            'operator' => '==',
                        ],
                    ],
                    'pg_field_thumbnail' => [
                        'type'  => 'text',
                        'title' => __('Thumbnail', 'spg'),
                        'condition' => [
                            'field' => 'pg_article_thumbnail_allow',
                            'value' => '1',
                            'operator' => '==',
                        ],
                    ],
                    'pg_field_video' => [
                        'type'  => 'text',
                        'title' => __('Video', 'spg'),
                        'condition' => [
                            'field' => 'pg_article_video_allow',
                            'value' => '1',
                            'operator' => '==',
                        ],
                    ],
                ],
            ],
        ];
    }

    public function post_generation_article_meta_fields()
    {
        return [
            'pg_article_heading' => [
                'type'     => 'select',
                'title'    => __('Thẻ Heading bắt đầu', 'spg'),
                'default'  => '0',
                'options'  => [
                    '0' => __('H2', 'spg'),
                    '1' => __('H3', 'spg'),
                ],
            ],
            'pg_article_sapo' => [
                'type'     => 'select',
                'title'    => __('Định dạng Sapo', 'spg'),
                'default'  => '0',
                'options'  => [
                    '0' => __('Paragraph', 'spg'),
                    'h2' => __('Heading 2', 'spg'),
                ],
            ],
            'pg_prompt_example' => [
                'type'        => 'text',
                'title'       => __('Mặc định - Danh sách bài mẫu (IDs)', 'spg'),
                'placeholder' => __('1, 2, 3, 4, 5', 'spg'),
            ],
            'pg_prompt_system_intro' => [
                'type'  => 'textarea',
                'title' => __('Mặc định - Prompt - Bối cảnh', 'spg'),
            ],
            'pg_prompt_keyword' => [
                'type'  => 'textarea',
                'title' => __('Mặc định - Prompt - Phân tích từ khoá', 'spg'),
                'required' => true,
            ],
            'pg_prompt_outline' => [
                'type'  => 'textarea',
                'title' => __('Mặc định - Prompt - Tạo outline', 'spg'),
            ],
            'pg_prompt_article' => [
                'type'  => 'textarea',
                'title' => __('Mặc định - Prompt - Viết bài theo outline AI', 'spg'),
                'required' => true,
            ],
            'pg_prompt_main_check' => [
                'type'  => 'textarea',
                'title' => __('Mặc định - Prompt - Kiểm tra, đánh giá và bổ sung thông tin quan trọng', 'spg'),
            ],
            'pg_prompt_meta' => [
                'type'  => 'textarea',
                'title' => __('Mặc định - Prompt - Tạo Meta Title & Meta Description', 'spg'),
            ],
            'pg_sources_prompt_content' => [
                'type'  => 'group',
                'title' => __('Mặc định - Truy nguồn', 'spg'),
                'fields' => [
                    'sources' => ['type' => 'textarea', 'title' => __('Nguồn được phép dùng: tên miền cách nhau bằng dấu phẩy, mỗi dòng một nhóm, nhóm tin cậy nhất ở trên (để trống cả ô này và ô Trang không lấy: chỉ dùng trang của cơ quan nhà nước, tổ chức chuyên môn, hãng và báo chí uy tín)', 'spg')],
                    'hidden' => ['type' => 'textarea', 'title' => __('Trang dùng nhưng không ghi nguồn: vẫn lấy dữ kiện, không liệt kê ở mục Nguồn tham khảo', 'spg')],
                    'exclude' => ['type' => 'textarea', 'title' => __('Trang không lấy: tên miền cách nhau bằng dấu phẩy hoặc xuống dòng, không tìm và không dùng dữ kiện của các trang này', 'spg')],
                ],
            ],
            'pg_qc_prompt_content' => [
                'type'  => 'group',
                'title' => __('Mặc định - Prompt - Q/C Content', 'spg'),
                'fields' => [
                    'system_intro' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Bối cảnh Q/C Content', 'spg'),
                    ],
                    'check_list' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Checklist Q/C Content', 'spg'),
                    ],
                ],
            ],
            'pg_article_prompt_configs' => [
                'type'     => 'repeater',
                'title'    => __('Cấu hình tạo bài theo danh mục', 'spg'),
                'default'  => [],
                'fields'   => [
                    'category_name' => [
                        'type'        => 'text',
                        'title'       => __('Tên danh mục (có thể nhập nhiều tên, cách nhau bằng dấu phẩy)', 'spg'),
                        'placeholder' => __('Ví dụ: Tin tức, Công nghệ, Sản phẩm', 'spg'),
                        'required' => true,
                    ],
                    'article_heading' => [
                        'type'    => 'select',
                        'title'   => __('Thẻ Heading bắt đầu', 'spg'),
                        'options' => [
                            '0' => __('H2', 'spg'),
                            '1' => __('H3', 'spg'),
                        ],
                    ],
                    'article_sapo' => [
                        'type'    => 'select',
                        'title'   => __('Định dạng Sapo', 'spg'),
                        'options' => [
                            '0' => __('Paragraph', 'spg'),
                            'h2' => __('Heading 2', 'spg'),
                        ],
                    ],
                    'example_ids' => [
                        'type'        => 'text',
                        'title'       => __('Danh sách bài mẫu (IDs)', 'spg'),
                        'placeholder' => __('1, 2, 3, 4, 5', 'spg'),
                    ],
                    'system_intro' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Bối cảnh', 'spg'),
                    ],
                    'keyword_prompt' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Phân tích từ khoá (để trống: dùng prompt mặc định)', 'spg'),
                    ],
                    'outline_prompt' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Tạo outline', 'spg'),
                    ],
                    'article_prompt' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Viết bài theo outline AI (để trống: dùng prompt mặc định)', 'spg'),
                    ],
                    'main_check_prompt' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Kiểm tra, đánh giá và bổ sung thông tin quan trọng', 'spg'),
                    ],
                    'meta_prompt' => [
                        'type'  => 'textarea',
                        'title' => __('Prompt - Tạo Meta Title & Meta Description', 'spg'),
                    ],
                    'pg_sources_prompt_content' => [
                        'type'  => 'group',
                        'title' => __('Truy nguồn', 'spg'),
                        'fields' => [
                            'sources' => ['type' => 'textarea', 'title' => __('Nguồn được phép dùng: tên miền cách nhau bằng dấu phẩy, mỗi dòng một nhóm, nhóm tin cậy nhất ở trên (để trống cả ô này và ô Trang không lấy: chỉ dùng trang của cơ quan nhà nước, tổ chức chuyên môn, hãng và báo chí uy tín)', 'spg')],
                            'hidden' => ['type' => 'textarea', 'title' => __('Trang dùng nhưng không ghi nguồn: vẫn lấy dữ kiện, không liệt kê ở mục Nguồn tham khảo', 'spg')],
                            'exclude' => ['type' => 'textarea', 'title' => __('Trang không lấy: tên miền cách nhau bằng dấu phẩy hoặc xuống dòng, không tìm và không dùng dữ kiện của các trang này', 'spg')],
                        ],
                    ],
                    'qc_content' => [
                        'type'  => 'group',
                        'title' => __('Prompt - Q/C Content', 'spg'),
                        'fields' => [
                            'system_intro' => [
                                'type'  => 'textarea',
                                'title' => __('Prompt - Bối cảnh Q/C Content', 'spg'),
                            ],
                            'check_list' => [
                                'type'  => 'textarea',
                                'title' => __('Prompt - Checklist Q/C Content', 'spg'),
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function post_generation_media_meta_fields()
    {
        return [
            'pg_uniform_image' => [
                'type'     => 'upload',
                'title'    => __('Đồng phục cho kỹ sư hoặc nhân viên bán hàng trong ảnh nếu có', 'spg'),
            ],
            'pg_image_watermark' => [
                'type'     => 'image',
                'title'    => __('Ảnh chèn watermark', 'spg'),
            ],
            'pg_image_alt_style' => [
                'type'     => 'select',
                'title'    => __('Phong cách mô tả hình ảnh', 'spg'),
                'default'  => 'default',
                'options'  => [
                    'default'        => __('Tự động', 'spg'),
                    'keyword_heading' => __('Theo từ khoá chính + tiêu đề', 'spg'),
                    'keyword_count'   => __('Theo từ khoá chính + số đếm (1, 2, 3,...)', 'spg'),
                    'title_count'     => __('Theo tiêu đề + số đếm (1, 2, 3,...)', 'spg'),
                ],
            ],
            'pg_image_filename_style' => [
                'type'     => 'select',
                'title'    => __('Phong cách tên tệp hình ảnh', 'spg'),
                'default'  => 'caption',
                'options'  => [
                    'caption'         => __('Theo phụ đề ảnh', 'spg'),
                    'keyword_heading' => __('Theo từ khoá chính + heading', 'spg'),
                    'keyword_count'   => __('Theo từ khoá chính + số đếm (1, 2, 3,...)', 'spg'),
                    'title_count'     => __('Theo tiêu đề + số đếm (1, 2, 3,...)', 'spg'),
                ],
            ],
        ];
    }

    public function post_generation_image_meta_fields()
    {
        return [
            'pg_image_look_post' => [
                'type'    => 'select',
                'title'   => __('Kiểu ảnh', 'spg'),
                'default' => 'infographic',
                'options' => $this->image_look_options(),
            ],
            'pg_image_catalog_post' => [
                'type'    => 'select',
                'title'   => __('Phong cách mẫu ảnh có chữ (cần API render HTML)', 'spg'),
                'default' => 'auto',
                'options' => ['auto' => __('Tự chọn theo ngành hàng', 'spg')] + array_map(static fn(array $catalog): string => $catalog['name'], $this->image_template_catalogs()),
                'condition' => ['field' => 'pg_image_look_post', 'operator' => '==', 'value' => 'photo_text'],
            ],
            'pg_blog_catalog_post' => [
                'type'    => 'select',
                'title'   => __('Phong cách mẫu ảnh blog (cần API render HTML)', 'spg'),
                'default' => 'auto',
                'options' => ['auto' => __('Tự chọn theo chủ đề bài', 'spg')] + array_map(static fn(array $catalog): string => $catalog['name'] . ' - ' . $catalog['fits'], $this->blog_template_catalogs()),
                'condition' => ['field' => 'pg_image_look_post', 'operator' => '==', 'value' => 'blog'],
            ],
            'pg_image_only_prompt_post' => [
                'type'  => 'true/false',
                'title' => __('Tạo hình ảnh theo Prompt 100%', 'spg'),
            ],
            'pg_prompt_system_image_post' => [
                'type'     => 'textarea',
                'title'    => __('Prompt bối cảnh hình ảnh', 'spg'),
            ],
            'pg_prompt_image_post' => [
                'type'     => 'textarea',
                'title'    => __('Quy định bối cảnh, vật phẩm, nhân vật khi tạo ảnh', 'spg'),
            ],
            'pg_image_positions_prompt_post' => [
                'type'     => 'textarea',
                'title'    => __('Quy định chọn vị trí chèn hình', 'spg'),
            ],
            'pg_limit_insert_images_post' => [
                'type'     => 'number',
                'title'    => __('Số lượng hình ảnh tối đa được chèn', 'spg'),
                'required' => true,
                'min'      => 1,
            ],
            'pg_image_size_width_post' => [
                'type'     => 'number',
                'title'    => __('Chiều ngang hình tối đa (Width)', 'spg'),
                'min'      => 1,
            ],
            'pg_image_post_ratio' => [
                'type'     => 'select',
                'title'    => __('Tỷ lệ hình ảnh trong bài viết', 'spg'),
                'options'  => $this->image_ratio_options(),
            ],
            'pg_image_resolution_post' => [
                'type'    => 'select',
                'title'   => __('Độ phân giải ảnh trong bài viết', 'spg'),
                'default' => '1K',
                'options' => $this->image_resolution_options(),
            ],
            'pg_image_category_configs_post' => [
                'type'  => 'repeater',
                'title' => __('Cấu hình tạo hình ảnh bài viết theo danh mục', 'spg'),
                'fields' => [
                    'category_name' => [
                        'type' => 'text',
                        'title' => __('Tên danh mục (phân tách bằng dấu phẩy)', 'spg'),
                        'required' => true,
                    ],
                    'pg_image_look' => [
                        'type' => 'select',
                        'title' => __('Kiểu ảnh', 'spg'),
                        'null' => __('Dùng cấu hình mặc định', 'spg'),
                        'options' => $this->image_look_options(),
                    ],
                    'pg_blog_catalog' => [
                        'type' => 'select',
                        'title' => __('Phong cách mẫu ảnh blog', 'spg'),
                        'null' => __('Dùng cấu hình mặc định', 'spg'),
                        'options' => array_map(static fn(array $catalog): string => $catalog['name'] . ' - ' . $catalog['fits'], $this->blog_template_catalogs()),
                        // Hiện khi dòng này chọn ảnh blog, hoặc để "Dùng cấu hình mặc định" (cấu hình mặc định có thể là ảnh blog).
                        'condition' => ['any' => [
                            ['field' => 'pg_image_look', 'operator' => '==', 'value' => 'blog'],
                            ['field' => 'pg_image_look', 'operator' => 'empty'],
                        ]],
                    ],
                    'pg_image_only_prompt' => [
                        'type' => 'true/false',
                        'title' => __('Tạo hình ảnh theo Prompt 100%', 'spg'),
                    ],
                    'pg_prompt_system_image' => [
                        'type' => 'textarea',
                        'title' => __('Prompt bối cảnh hình ảnh', 'spg'),
                    ],
                    'pg_prompt_image' => [
                        'type' => 'textarea',
                        'title' => __('Quy định bối cảnh, vật phẩm, nhân vật', 'spg'),
                    ],
                    'pg_image_positions_prompt' => [
                        'type' => 'textarea',
                        'title' => __('Quy định chọn vị trí chèn hình', 'spg'),
                    ],
                    'pg_limit_insert_images' => [
                        'type' => 'number',
                        'title' => __('Số lượng hình ảnh tối đa được chèn', 'spg'),
                        'min' => 1,
                    ],
                    'pg_image_post_ratio' => [
                        'type' => 'select',
                        'title' => __('Tỷ lệ hình ảnh trong bài viết', 'spg'),
                        'null' => __('Dùng cấu hình mặc định', 'spg'),
                        'options' => $this->image_ratio_options(),
                    ],
                ],
            ],
        ];
    }

    public function post_generation_gallery_meta_fields()
    {
        return [
            'pg_image_only_prompt_gallery' => [
                'type'  => 'true/false',
                'title' => __('Tạo hình ảnh theo Prompt 100%', 'spg'),
            ],
            'pg_prompt_system_image_gallery' => [
                'type'     => 'textarea',
                'title'    => __('Prompt bối cảnh hình ảnh', 'spg'),
            ],
            'pg_prompt_image_gallery' => [
                'type'     => 'textarea',
                'title'    => __('Quy định bối cảnh, vật phẩm, nhân vật khi tạo ảnh', 'spg'),
            ],
            'pg_image_positions_prompt_gallery' => [
                'type'     => 'textarea',
                'title'    => __('Quy định số lượng, chủ đề và thứ tự ảnh', 'spg'),
            ],
            'pg_limit_insert_images_gallery' => [
                'type'     => 'number',
                'title'    => __('Số lượng hình ảnh tối đa', 'spg'),
            ],
            'pg_image_size_width_gallery' => [
                'type'     => 'number',
                'title'    => __('Chiều ngang hình tối đa (Width)', 'spg'),
            ],
            'pg_image_gallery_ratio' => [
                'type'     => 'select',
                'title'    => __('Tỷ lệ hình ảnh trong gallery', 'spg'),
                'options'  => $this->image_ratio_options(),
            ],
            'pg_image_resolution_gallery' => [
                'type'    => 'select',
                'title'   => __('Độ phân giải ảnh trong gallery', 'spg'),
                'default' => '1K',
                'options' => $this->image_resolution_options(),
            ],
            'pg_image_category_configs_gallery' => [
                'type'  => 'repeater',
                'title' => __('Cấu hình tạo gallery theo danh mục', 'spg'),
                'fields' => [
                    'category_name' => [
                        'type' => 'text',
                        'title' => __('Tên danh mục (phân tách bằng dấu phẩy)', 'spg'),
                        'required' => true,
                    ],
                    'pg_image_only_prompt' => [
                        'type' => 'true/false',
                        'title' => __('Tạo hình ảnh theo Prompt 100%', 'spg'),
                    ],
                    'pg_prompt_system_image' => [
                        'type' => 'textarea',
                        'title' => __('Prompt bối cảnh hình ảnh', 'spg'),
                    ],
                    'pg_prompt_image' => [
                        'type' => 'textarea',
                        'title' => __('Quy định bối cảnh, vật phẩm, nhân vật', 'spg'),
                    ],
                    'pg_image_positions_prompt' => [
                        'type' => 'textarea',
                        'title' => __('Quy định số lượng, chủ đề và thứ tự ảnh', 'spg'),
                    ],
                    'pg_limit_insert_images' => [
                        'type' => 'number',
                        'title' => __('Số lượng hình ảnh tối đa', 'spg'),
                    ],
                    'pg_image_gallery_ratio' => [
                        'type' => 'select',
                        'title' => __('Tỷ lệ hình ảnh trong gallery', 'spg'),
                        'null' => __('Dùng cấu hình mặc định', 'spg'),
                        'options' => $this->image_ratio_options(),
                    ],
                ],
            ],
        ];
    }

    public function post_generation_thumbnail_meta_fields()
    {
        return [
            'pg_thumbnail_prompt' => [
                'type'  => 'editor',
                'title' => __('Prompt - Yêu cầu Title và Hình ảnh', 'spg'),
            ],
            'pg_thumbnail_example' => [
                'type'  => 'upload',
                'title' => __('Ảnh mẫu', 'spg'),
            ],
            'pg_image_thumbnail_ratio' => [
                'type'    => 'select',
                'title'   => __('Tỷ lệ hình ảnh trong ảnh đại diện', 'spg'),
                'default' => '1:1',
                'options' => $this->image_ratio_options(),
            ],
            'pg_image_resolution_thumbnail' => [
                'type'    => 'select',
                'title'   => __('Độ phân giải ảnh đại diện', 'spg'),
                'default' => '1K',
                'options' => $this->image_resolution_options(),
            ],
            'pg_thumbnail_category_configs' => [
                'type'  => 'repeater',
                'title' => __('Cấu hình tạo thumbnail theo danh mục', 'spg'),
                'fields' => [
                    'category_name' => [
                        'type' => 'text',
                        'title' => __('Tên danh mục (phân tách bằng dấu phẩy)', 'spg'),
                        'required' => true,
                    ],
                    'pg_thumbnail_prompt' => [
                        'type' => 'textarea',
                        'title' => __('Prompt - Yêu cầu Title và Hình ảnh', 'spg'),
                    ],
                    'pg_thumbnail_example' => [
                        'type' => 'upload',
                        'title' => __('Ảnh mẫu', 'spg'),
                    ],
                    'pg_image_thumbnail_ratio' => [
                        'type' => 'select',
                        'title' => __('Tỷ lệ hình ảnh trong ảnh đại diện', 'spg'),
                        'null' => __('Dùng cấu hình mặc định', 'spg'),
                        'options' => $this->image_ratio_options(),
                    ],
                ],
            ],
        ];
    }

    public function post_generation_audio_meta_fields()
    {
        return [
            'pg_prompt_system_audio' => [
                'type'  => 'textarea',
                'title' => __('Prompt - Bối cảnh audio', 'spg'),
            ],
            'pg_prompt_voice_audio' => [
                'type'    => 'select',
                'title'   => __('Giọng đọc', 'spg'),
                'default' => '',
                'options' => [
                    '' => __('Ngẫu nhiên', 'spg'),
                    'Leda' => __('Giọng nữ', 'spg'),
                    'Achird' => __('Giọng nam', 'spg'),
                ],
            ],
        ];
    }

    public function post_generation_video_meta_fields()
    {
        return [
            'pg_video_ratio' => [
                'type'    => 'select',
                'title'   => __('Tỉ lệ Video', 'spg'),
                'default' => '9:16',
                'options' => [
                    '16:9' => '16:9',
                    '9:16' => '9:16',
                ],
            ],
            'pg_video_resolution' => [
                'type'    => 'select',
                'title'   => __('Chất lượng ảnh', 'spg'),
                'default' => '360p',
                'options' => [
                    '360p'  => '360p',
                    '720p'  => '720p',
                    '1080p' => '1080p',
                    '4k'    => '4k',
                ],
            ],
            'pg_video_intro_image' => [
                'type'  => 'upload',
                'title' => __('Hình ảnh Intro', 'spg'),
            ],
            'pg_video_intro_text' => [
                'type'  => 'textarea',
                'title' => __('Prompt - Thay đổi hình Intro', 'spg'),
            ],
            'pg_video_script_context' => [
                'type'  => 'textarea',
                'title' => __('Prompt - bối cảnh tạo kịch bản', 'spg'),
            ],
            'pg_video_prompt' => [
                'type'  => 'textarea',
                'title' => __('Prompt - yêu cầu kịch bản', 'spg'),
            ],
            'pg_video_context' => [
                'type'  => 'textarea',
                'title' => __('Prompt - bối cảnh tạo video', 'spg'),
            ],
            'pg_video_narration' => [
                'type'  => 'true/false',
                'title' => __('Chỉ thuyết minh', 'spg'),
            ],
            'pg_video_duration' => [
                'type'    => 'number',
                'title'   => __('Thời lượng Video', 'spg'),
                'default' => 60,
                'min'     => 3,
                'max'     => 60,
            ],
        ];
    }

    public function post_generation_item_media_sidebar_meta_fields(): array
    {
        return [
            'pg_post_audio' => [
                'type'      => 'media',
                'title'     => __('Audio', 'spg'),
                'mime_type' => 'audio',
            ],
            'pg_post_gallery' => [
                'type'  => 'gallery',
                'title' => __('Gallery', 'spg'),
            ],
            'pg_post_video' => [
                'type'      => 'media',
                'title'     => __('Video', 'spg'),
                'mime_type' => 'video',
            ],
        ];
    }

    public function gemini_api_config_meta_fields(): array
    {
        return [
            'pg_api_provider' => [
                'type'    => 'select',
                'title'   => __('Loại API', 'spg'),
                'default' => 'gemini',
                'options' => self::api_provider_options(),
            ],
            'pg_gemini_api_key' => [
                'type'  => 'password',
                'title' => __('API Key', 'spg'),
            ],
        ];
    }

    /** @return array<string, string> Loại key trong danh sách API. */
    public static function api_provider_options(): array
    {
        return [
            'gemini' => 'Gemini',
            'agnes'  => 'Agnes',
            'tavily' => __('Tavily (tìm nguồn)', 'spg'),
        ];
    }

    /** 2K nét hơn khi phóng to nhưng tạo chậm hơn, file nặng hơn và tốn lượt hơn. */
    private function image_resolution_options(): array
    {
        return [
            '1K' => __('1K - nhanh, nhẹ (nên dùng)', 'spg'),
            '2K' => __('2K - nét hơn khi phóng to, chậm và nặng hơn', 'spg'),
        ];
    }

    /** Độ phân giải AI tạo ảnh cho một loại ảnh: post, gallery hoặc thumbnail. */
    private function image_resolution(int $partner_id, string $scope): string
    {
        return get_post_meta($partner_id, 'pg_image_resolution_' . $scope, true) === '2K' ? '2K' : '1K';
    }

    private function image_ratio_options(): array
    {
        return [
            '1:1'  => '1:1',
            '9:16' => '9:16',
            '16:9' => '16:9',
            '3:4'  => '3:4',
            '4:3'  => '4:3',
            '3:2'  => '3:2',
            '2:3'  => '2:3',
            '5:4'  => '5:4',
            '4:5'  => '4:5',
            '21:9' => '21:9',
        ];
    }
}
