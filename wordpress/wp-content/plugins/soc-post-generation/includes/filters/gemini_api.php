<?php
if (!defined('ABSPATH')) {
    exit;
}

$provider = sanitize_key($_GET['pg_api_provider'] ?? '');
?>
<label class="screen-reader-text" for="pg-api-provider"><?php esc_html_e('Lọc theo loại AI', 'spg'); ?></label>
<select name="pg_api_provider" id="pg-api-provider">
    <option value=""><?php esc_html_e('Tất cả loại AI', 'spg'); ?></option>
    <option value="gemini" <?php selected($provider, 'gemini'); ?>>Gemini</option>
    <option value="agnes" <?php selected($provider, 'agnes'); ?>>Agnes</option>
    <option value="tavily" <?php selected($provider, 'tavily'); ?>>Tavily</option>
</select>
