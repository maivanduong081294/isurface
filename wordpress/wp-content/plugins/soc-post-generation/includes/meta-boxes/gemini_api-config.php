<?php
$post_id = $post->ID;
$api_key = get_post_meta($post_id, 'pg_gemini_api_key', true);
?>
<table class="form-table">
    <?php
    $fields = [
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
<style>
    #titlediv {
        display: none;
    }
</style>