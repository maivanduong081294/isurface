<div class="pg-wrapper">
    <div class="pg-tabs">
        <div class="pg-tab-item pg-view-output active" data-tab-item="pg-view-output">
            <h2 class="pg-tab-item-heading">Dữ liệu đầu ra</h2>
            <div class="pg-tab-item-content">
                <div class="pg-tab-item-content-wrapper">
                    <div class="pg-tab-item-content-inner">
                        <div class="pg-field-list">
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Title'); ?><button type="button" class="output-copy">Sao chép</button></label>
                                <div class="output-value">
                                    <?php echo get_post_field('post_title', $post_id, 'raw'); ?>
                                </div>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Slug'); ?><button type="button" class="output-copy">Sao chép</button></label>
                                <div class="output-value">
                                    <?php echo get_post_field('post_name', $post_id, 'raw'); ?>
                                </div>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Mô tả ngắn', 'spg'); ?><button type="button" class="output-copy">Sao chép</button></label>
                                <div class="output-value">
                                    <?php echo wp_kses_post(get_post_field('post_excerpt', $post_id, 'raw')); ?>
                                </div>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Content'); ?><button type="button" class="output-copy">Sao chép</button></label>
                                <div class="output-value">
                                    <?php echo $content; ?>
                                </div>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Meta Title'); ?><button type="button" class="output-copy">Sao chép</button></label>
                                <div class="output-value">
                                    <?php echo get_post_meta($post_id, 'rank_math_title', 'raw'); ?>
                                </div>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Meta Description'); ?><button type="button" class="output-copy">Sao chép</button></label>
                                <div class="output-value">
                                    <?php echo get_post_meta($post_id, 'rank_math_description', 'raw'); ?>
                                </div>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php _e('Audio'); ?></label>
                                <?php if ($audio_url) {
                                    echo '<div class="audio-article audio-loaded"><audio src="' . $audio_url . '" preload="auto" controls></audio></div>';
                                } ?>
                            </div>
                            <div class="pg-field">
                                <label for="pg-article-content"><?php echo ('Gallery'); ?></label>
                                <div class="output-value">
                                    <?php
                                    $gallery = get_post_meta($post_id, 'pg_post_gallery', true);
                                    ?>
                                    <?php if (!empty($gallery)): ?>
                                        <div class="gallery-list">
                                            <?php foreach ($gallery as $attachment_id): ?>
                                                <div class="gallery-article-image">
                                                    <div class="image-cover">
                                                        <?php echo wp_get_attachment_image($attachment_id, 'full'); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="pg-actions">
                <div class="pg-actions-list">
                    <button type="button" class="pg-actions-item" id="pg-push-cms" data-post-id="<?php echo esc_attr($post_id); ?>"><?php echo esc_html($this->get_item_site_target((int) $post_id) ? __('Đăng lên website', 'spg') : __('Push CMS', 'spg')); ?></button>
                </div>
            </div>
        </div>
    </div>
</div>
