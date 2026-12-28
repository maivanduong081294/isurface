<?php
$post_id = $post->ID;
$api_key = get_post_meta($post_id, 'pg_gemini_api_key', true);
$provider = get_post_meta($post_id, 'pg_api_provider', true);
$provider = isset(SOCPostGeneration::api_provider_options()[$provider]) ? $provider : 'gemini';
?>
<table class="form-table">
    <?php
    $fields = [
        [
            'type' => 'select',
            'title' => __('Loại API', 'spg'),
            'id' => 'pg_api_provider',
            'name' => 'pg_api_provider',
            'default' => $provider,
            'options' => SOCPostGeneration::api_provider_options(),
        ],
        [
            'type' => 'password',
            'title' =>  __('API Key', 'spg'),
            'id' => 'pg_gemini_api_key',
            'name' => 'pg_gemini_api_key',
            'default' => $api_key,
        ],
    ];
    foreach ($fields as $field) {
        $this->e_render_field($field, 1);
    }
    ?>
</table>
<p class="description"><?php esc_html_e('Key hết lượt, hết credit hoặc bị từ chối sẽ tạm nghỉ và plugin tự chuyển sang key kế tiếp cùng loại. Key Gemini không hợp lệ hoặc thuộc dự án không có gói miễn phí, được cấp 0 lượt sẽ tự chuyển sang trạng thái Riêng tư. Key đã có ở mục khác sẽ không được lưu.', 'spg'); ?></p>
<style>
    #titlediv {
        display: none;
    }
</style>