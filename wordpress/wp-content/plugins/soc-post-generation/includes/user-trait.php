<?php
trait SOCPostGenerationUserTrait
{
    private function pg_custom_roles(): array
    {
        return [
            'content_partner' => [
                'name' => 'Content Partner',
                'post_types' => ['post_generation', 'post_generation_item'],
            ],
            'seo_tech' => [
                'name' => 'SEO Tech',
                'post_types' => ['post', 'page', 'post_generation', 'post_generation_item'],
            ],
        ];
    }

    private function pg_cpt_capabilities(string $slug): array
    {
        return [
            'edit_post' => "edit_{$slug}",
            'read_post' => "read_{$slug}",
            'delete_post' => "delete_{$slug}",
            'edit_posts' => "edit_{$slug}s",
            'edit_others_posts' => "edit_others_{$slug}s",
            'edit_published_posts' => "edit_published_{$slug}s",
            'edit_private_posts' => "edit_private_{$slug}s",
            'create_posts' => "create_{$slug}s",
            'publish_posts' => "publish_{$slug}s",
            'read_private_posts' => "read_private_{$slug}s",
            'delete_posts' => "delete_{$slug}s",
            'delete_published_posts' => "delete_published_{$slug}s",
            'delete_others_posts' => "delete_others_{$slug}s",
            'delete_private_posts' => "delete_private_{$slug}s",
        ];
    }

    private function pg_user_has_role(WP_User $user, string $role): bool
    {
        return in_array($role, (array) $user->roles, true);
    }

    private function pg_is_custom_role_user(WP_User $user): bool
    {
        return (bool) array_intersect(array_keys($this->pg_custom_roles()), (array) $user->roles);
    }

    private function pg_user_post_types(WP_User $user): array
    {
        $post_types = [];
        foreach ($this->pg_custom_roles() as $role => $config) {
            if ($this->pg_user_has_role($user, $role)) {
                $post_types = array_merge($post_types, $config['post_types']);
            }
        }

        return array_values(array_unique($post_types));
    }

    public function pg_register_custom_roles(): void
    {
        foreach ($this->pg_custom_roles() as $slug => $config) {
            if (!get_role($slug)) {
                add_role($slug, $config['name'], ['read' => true, 'upload_files' => true]);
            }

            $role = get_role($slug);
            if (!$role) {
                continue;
            }

            foreach ($config['post_types'] as $post_type) {
                if (in_array($post_type, ['post_generation', 'post_generation_item'], true)) {
                    foreach (array_values($this->pg_cpt_capabilities($post_type)) as $capability) {
                        $this->pg_add_role_cap_if_missing($role, $capability);
                    }
                    continue;
                }

                foreach ($this->pg_standard_post_capabilities($post_type) as $capability) {
                    $this->pg_add_role_cap_if_missing($role, $capability);
                }
            }
        }
    }

    private function pg_add_role_cap_if_missing(WP_Role $role, string $capability): void
    {
        if (!$role->has_cap($capability)) {
            $role->add_cap($capability);
        }
    }

    private function pg_standard_post_capabilities(string $post_type): array
    {
        $plural = $post_type === 'page' ? 'pages' : 'posts';

        return [
            'edit_' . $plural,
            'edit_others_' . $plural,
            'edit_published_' . $plural,
            'edit_private_' . $plural,
            'publish_' . $plural,
            'read_private_' . $plural,
            'delete_' . $plural,
            'delete_published_' . $plural,
            'delete_others_' . $plural,
            'delete_private_' . $plural,
        ];
    }

    public function pg_register_user_access_hooks(): void
    {
        add_action('init', [$this, 'pg_register_custom_roles'], 0);
        add_filter('register_post_type_args', [$this, 'pg_filter_post_type_args'], 10, 2);
        add_filter('user_has_cap', [$this, 'pg_filter_user_caps'], 10, 4);
        add_action('wp_loaded', [$this, 'pg_refresh_item_rewrite']);
        add_filter('posts_results', [$this, 'pg_open_item_view'], 10, 2);
        add_action('pre_get_posts', [$this, 'pg_filter_partner_posts']);
        add_action('pre_get_terms', [$this, 'pg_filter_partner_post_categories']);
        add_action('admin_menu', [$this, 'pg_filter_admin_menu'], 999);
        add_action('admin_init', [$this, 'pg_redirect_partner_config'], 1);
        add_action('load-edit.php', [$this, 'pg_redirect_partner_list']);
        add_action('load-post-new.php', [$this, 'pg_block_partner_post_creation']);
        add_action('edit_user_profile', [$this, 'pg_render_partner_user_field']);
        add_action('show_user_profile', [$this, 'pg_render_partner_user_field']);
        add_action('edit_user_profile_update', [$this, 'pg_save_partner_user_field']);
        add_action('personal_options_update', [$this, 'pg_save_partner_user_field']);
        add_filter('rest_pre_insert_user', [$this, 'pg_filter_rest_user_meta'], 10, 2);
        add_filter('ajax_query_attachments_args', [$this, 'pg_filter_media_library']);
        add_action('add_attachment', [$this, 'pg_assign_uploaded_attachment_partner']);
    }

    /** Danh sách đường dẫn lưu từ trước khi có loại bài này thì thiếu /content/..., mọi bài thành 404: tạo lại. */
    public function pg_refresh_item_rewrite(): void
    {
        $rules = get_option('rewrite_rules');
        if (
            !is_array($rules)
            || !$rules
            || preg_grep('/[?&]post_generation_item=/', $rules)
            || get_transient('pg_item_rewrite_checked')
        ) {
            return;
        }

        set_transient('pg_item_rewrite_checked', 1, HOUR_IN_SECONDS);
        flush_rewrite_rules(false);
    }

    /**
     * Trang xem bài trung gian: người đã đăng nhập xem được cả bài riêng tư và bản nháp, khách thì không.
     * Quyền chỉ mở trong lúc WordPress kiểm tra bài đang xem, không cho thêm quyền sửa.
     */
    public function pg_open_item_view($posts, $query)
    {
        $post = is_array($posts) ? ($posts[0] ?? null) : null;
        if (
            is_admin()
            || !$post instanceof WP_Post
            || $post->post_type !== 'post_generation_item'
            || !$query->is_main_query()
            || !$query->is_singular()
        ) {
            return $posts;
        }
        if (!is_user_logged_in()) {
            return [];
        }
        if (!in_array($post->post_status, ['publish', 'private', 'draft', 'pending', 'future'], true)) {
            return $posts;
        }

        // Trả về "read" để pg_filter_user_caps vẫn chặn đối tác xem bài của cấu hình khác.
        $allow = static fn(array $caps, string $cap, int $user_id, array $args): array =>
            in_array($cap, ['read_post', 'edit_post'], true) && (int) ($args[0] ?? 0) === $post->ID ? ['read'] : $caps;
        $close = static function ($found) use ($allow, &$close) {
            remove_filter('map_meta_cap', $allow, 99);
            remove_filter('the_posts', $close, 0);
            return $found;
        };
        add_filter('map_meta_cap', $allow, 99, 4);
        add_filter('the_posts', $close, 0);

        // Bài đã xuất bản không qua bước kiểm tra quyền của WordPress nên tự kiểm tra.
        return current_user_can('read_post', $post->ID) ? $posts : [];
    }

    public function pg_filter_post_type_args(array $args, string $post_type): array
    {
        if (!in_array($post_type, ['post_generation', 'post_generation_item'], true)) {
            return $args;
        }

        $args['capability_type'] = $post_type;
        $args['map_meta_cap'] = true;
        $args['capabilities'] = $this->pg_cpt_capabilities($post_type);

        $user = wp_get_current_user();
        if ($this->pg_is_custom_role_user($user) && $post_type === 'post_generation_item') {
            $args['show_in_menu'] = true;
        }

        return $args;
    }

    public function pg_filter_user_caps(array $allcaps, array $caps, array $args, WP_User $user): array
    {
        if ($this->pg_user_has_role($user, 'administrator') || $this->pg_user_has_role($user, 'editor')) {
            foreach (['post_generation', 'post_generation_item'] as $post_type) {
                foreach (array_values($this->pg_cpt_capabilities($post_type)) as $capability) {
                    $allcaps[$capability] = true;
                }
            }
            $allcaps['manage_pg_partner'] = true;
            return $allcaps;
        }

        if (
            !$this->pg_user_has_role($user, 'content_partner')
            || $this->pg_user_has_role($user, 'seo_tech')
        ) {
            return $allcaps;
        }

        if (in_array('create_post_generations', $caps, true)) {
            $allcaps['create_post_generations'] = false;
        }

        if (empty($args[2]) || !is_numeric($args[2])) {
            return $allcaps;
        }

        $post_id = (int) $args[2];
        $post = get_post($post_id);
        if (!$post) {
            return $allcaps;
        }

        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        $resource_partner_id = 0;
        if ($post->post_type === 'post_generation') {
            $resource_partner_id = $post_id;
        } elseif (in_array($post->post_type, ['post_generation_item', 'attachment'], true)) {
            $resource_partner_id = absint(get_post_meta($post_id, 'pg_partner', true));
        } else {
            return $allcaps;
        }

        if (!$partner_id || $resource_partner_id !== $partner_id) {
            foreach ($caps as $capability) {
                $allcaps[$capability] = false;
            }
        }

        return $allcaps;
    }

    public function pg_filter_partner_posts(WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query() || $query->get('post_type') !== 'post_generation_item') {
            return;
        }

        $user = wp_get_current_user();
        if (
            !$this->pg_user_has_role($user, 'content_partner')
            || $this->pg_user_has_role($user, 'seo_tech')
        ) {
            return;
        }

        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        if (!$partner_id) {
            $query->set('post__in', [0]);
            return;
        }

        $meta_query = $query->get('meta_query');
        $meta_query = is_array($meta_query) ? $meta_query : [];
        $meta_query[] = [
            'key' => 'pg_partner',
            'value' => $partner_id,
            'compare' => '=',
            'type' => 'NUMERIC',
        ];
        $query->set('meta_query', $meta_query);
    }

    public function pg_filter_partner_post_categories(WP_Term_Query $query): void
    {
        if (!is_admin()) {
            return;
        }

        $taxonomies = $query->query_vars['taxonomy'] ?? [];
        $taxonomies = is_array($taxonomies) ? $taxonomies : [$taxonomies];
        if (!in_array('post_generation_item_cat', $taxonomies, true)) {
            return;
        }

        $post_id = absint($_GET['post'] ?? $_POST['post_ID'] ?? 0);
        if (!$post_id || get_post_type($post_id) !== 'post_generation_item') {
            return;
        }

        $partner_id = absint(get_post_meta($post_id, 'pg_partner', true));
        if (!$partner_id) {
            $query->query_vars['term__in'] = [0];
            return;
        }

        $meta_query = $query->query_vars['meta_query'] ?? [];
        $meta_query = is_array($meta_query) ? $meta_query : [];
        foreach ($meta_query as $clause) {
            if (is_array($clause) && ($clause['key'] ?? '') === 'pg_partner') {
                return;
            }
        }
        $meta_query[] = [
            'key' => 'pg_partner',
            'value' => $partner_id,
            'compare' => '=',
            'type' => 'NUMERIC',
        ];
        $query->query_vars['meta_query'] = $meta_query;
    }

    public function pg_filter_admin_menu(): void
    {
        $user = wp_get_current_user();
        if (!$this->pg_is_custom_role_user($user)) {
            return;
        }

        global $menu;

        $allowed_slugs = [
            'upload.php',
            'profile.php',
            'index.php',
        ];
        foreach ($this->pg_user_post_types($user) as $post_type) {
            if (in_array($post_type, ['post_generation', 'post_generation_item', 'post', 'page'], true)) {
                $allowed_slugs[] = 'edit.php?post_type=' . $post_type;
            }
        }
        if ($this->pg_user_has_role($user, 'seo_tech')) {
            $allowed_slugs[] = 'edit.php';
        }

        foreach ((array) $menu as $item) {
            $slug = $item[2] ?? '';
            if ($slug !== '' && !in_array($slug, $allowed_slugs, true)) {
                remove_menu_page($slug);
            }
        }

        if (
            $this->pg_user_has_role($user, 'content_partner')
            && !$this->pg_user_has_role($user, 'seo_tech')
        ) {
            remove_menu_page('edit.php?post_type=post_generation');

            if (absint(get_user_meta($user->ID, 'partner_id', true))) {
                add_menu_page(
                    __('Cấu hình', 'spg'),
                    __('Cấu hình', 'spg'),
                    'read',
                    'pg-partner-config',
                    [$this, 'pg_redirect_partner_config'],
                    'dashicons-admin-generic',
                    8
                );
            }
        }
    }

    public function pg_redirect_partner_config(): void
    {
        if (($_GET['page'] ?? '') !== 'pg-partner-config') {
            return;
        }

        $user = wp_get_current_user();
        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        if (
            !$this->pg_user_has_role($user, 'content_partner')
            || !$partner_id
            || get_post_type($partner_id) !== 'post_generation'
            || !current_user_can('edit_post', $partner_id)
        ) {
            wp_die(esc_html__('Tài khoản chưa được gán đối tác hợp lệ.', 'spg'), '', ['response' => 403]);
        }

        wp_safe_redirect(admin_url('post.php?post=' . $partner_id . '&action=edit'));
        exit;
    }

    public function pg_redirect_partner_list(): void
    {
        if (($_GET['post_type'] ?? '') !== 'post_generation') {
            return;
        }

        $user = wp_get_current_user();
        if (
            !$this->pg_user_has_role($user, 'content_partner')
            || $this->pg_user_has_role($user, 'seo_tech')
        ) {
            return;
        }

        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        if (!$partner_id || get_post_type($partner_id) !== 'post_generation') {
            wp_die(esc_html__('Tài khoản chưa được gán đối tác hợp lệ.', 'spg'), '', ['response' => 403]);
        }

        wp_safe_redirect(admin_url('post.php?post=' . $partner_id . '&action=edit'));
        exit;
    }

    public function pg_block_partner_post_creation(): void
    {
        if (($_GET['post_type'] ?? '') !== 'post_generation') {
            return;
        }

        $user = wp_get_current_user();
        if (
            !$this->pg_user_has_role($user, 'content_partner')
            || $this->pg_user_has_role($user, 'seo_tech')
        ) {
            return;
        }

        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        if (!$partner_id || get_post_type($partner_id) !== 'post_generation') {
            wp_die(esc_html__('Tài khoản chưa được gán đối tác hợp lệ.', 'spg'), '', ['response' => 403]);
        }

        wp_safe_redirect(admin_url('post.php?post=' . $partner_id . '&action=edit'));
        exit;
    }

    public function pg_render_partner_user_field(WP_User $user): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_nonce_field('pg_partner_user_meta_' . $user->ID, 'pg_partner_user_meta_nonce');
        $partners = get_posts([
            'post_type' => 'post_generation',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
?>
        <h2><?php esc_html_e('Thông tin đối tác', 'spg'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="pg_partner_id"><?php esc_html_e('Đối tác', 'spg'); ?></label></th>
                <td>
                    <select name="pg_partner_id" id="pg_partner_id">
                        <option value=""><?php esc_html_e('Chọn đối tác', 'spg'); ?></option>
                        <?php foreach ($partners as $partner) : ?>
                            <option value="<?php echo esc_attr((string) $partner->ID); ?>" <?php selected($partner_id, $partner->ID); ?>>
                                <?php echo esc_html($partner->post_title); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
        </table>
<?php
    }

    public function pg_save_partner_user_field(int $user_id): void
    {
        if (!current_user_can('manage_options') || !current_user_can('edit_user', $user_id)) {
            return;
        }

        $nonce = isset($_POST['pg_partner_user_meta_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['pg_partner_user_meta_nonce']))
            : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'pg_partner_user_meta_' . $user_id)) {
            return;
        }

        $partner_id = isset($_POST['pg_partner_id']) ? absint($_POST['pg_partner_id']) : 0;
        if ($partner_id && get_post_type($partner_id) !== 'post_generation') {
            return;
        }

        if ($partner_id) {
            update_user_meta($user_id, 'partner_id', $partner_id);
        } else {
            delete_user_meta($user_id, 'partner_id');
        }
    }

    public function pg_filter_rest_user_meta($prepared_user, WP_REST_Request $request)
    {
        if (current_user_can('manage_options') || !is_object($prepared_user) || !isset($prepared_user->meta)) {
            return $prepared_user;
        }

        if (is_array($prepared_user->meta)) {
            unset($prepared_user->meta['partner_id']);
        } elseif (is_object($prepared_user->meta)) {
            unset($prepared_user->meta->partner_id);
        }

        return $prepared_user;
    }

    public function pg_filter_media_library(array $query): array
    {
        $user = wp_get_current_user();
        if (
            !$this->pg_user_has_role($user, 'content_partner')
            || $this->pg_user_has_role($user, 'seo_tech')
        ) {
            return $query;
        }

        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        if (!$partner_id) {
            $query['post__in'] = [0];
            return $query;
        }

        $meta_query = isset($query['meta_query']) && is_array($query['meta_query'])
            ? $query['meta_query']
            : [];
        $meta_query[] = [
            'key' => 'pg_partner',
            'value' => $partner_id,
            'compare' => '=',
            'type' => 'NUMERIC',
        ];
        $query['meta_query'] = $meta_query;

        return $query;
    }

    public function pg_assign_uploaded_attachment_partner(int $attachment_id): void
    {
        $user = wp_get_current_user();
        if (!$this->pg_user_has_role($user, 'content_partner')) {
            return;
        }

        $partner_id = absint(get_user_meta($user->ID, 'partner_id', true));
        if ($partner_id && get_post_type($partner_id) === 'post_generation') {
            update_post_meta($attachment_id, 'pg_partner', $partner_id);
        }
    }
}
