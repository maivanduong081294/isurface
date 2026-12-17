<?php
$post_id = get_the_ID();
$audio_id = get_post_meta($post_id, 'pg_post_audio', true);
$mime = $audio_id ? get_post_mime_type($audio_id) : '';
$audio_url = '';
if ($mime === 'audio/wav' || $mime === 'audio/x-wav') {
    $audio_url = wp_get_attachment_url($audio_id);
}

$gallery = get_post_meta($post_id, 'pg_post_gallery', true);
?>
<?php if ($audio_url || !empty($gallery)): ?>
    <div class="soc-media">
        <?php
        if ($audio_url) {
            echo '<div class="soc-audio-article audio-loaded"><audio src="' . $audio_url . '" preload="auto" controls=""' . (is_singular('post_generation_item') ? ' autoplay=""' : '') . '></audio></div>';
        }
        ?>
        <?php if (!empty($gallery)): ?>
            <div class="soc-gallery-article">
                <div class="swiper soc-gallery-article-wrapper">
                    <div class="swiper-wrapper">
                        <?php foreach ($gallery as $attachment_id): ?>
                            <div class="swiper-slide soc-gallery-article-image">
                                <div class="image-cover">
                                    <?php echo wp_get_attachment_image($attachment_id, 'full'); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="swiper-button swiper-button-prev"></div>
                    <div class="swiper-button swiper-button-next"></div>
                </div>
                <div class="swiper soc-gallery-article-thumbnails">
                    <div class="swiper-wrapper">
                        <?php foreach ($gallery as $attachment_id): ?>
                            <div class="swiper-slide soc-gallery-article-thumbnail">
                                <div class="image-cover">
                                    <?php echo wp_get_attachment_image($attachment_id, 'woocommerce_thumbnail'); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <script>
                const script = document.createElement("script");
                script.src = 'https://cdn.jsdelivr.net/npm/swiper@12/swiper-bundle.min.js';
                script.onload = async function() {
                    const thumbSwiper = new Swiper('.soc-gallery-article-thumbnails', {
                        spaceBetween: 0,
                        autoHeight: true,
                        slidesPerView: 4,
                        freeMode: true,
                        watchSlidesProgress: true,
                    });

                    const mainSwiper = new Swiper('.soc-gallery-article-wrapper', {
                        spaceBetween: 0,
                        autoHeight: true,
                        navigation: {
                            nextEl: '.swiper-button-next',
                            prevEl: '.swiper-button-prev',
                        },
                        thumbs: {
                            swiper: thumbSwiper,
                        },
                    });
                };
                document.head.appendChild(script);
            </script>
            <style>
                .soc-gallery-article {
                    --swiper-button: 30px;
                    background: #D6EEDD;
                    padding: 10px;
                    border-radius: 12px;
                    margin: 20px 0;
                }

                .soc-gallery-article-wrapper {
                    margin-bottom: 10px;
                }

                .soc-gallery-article-thumbnails .swiper-slide {
                    opacity: 0.5;
                    cursor: pointer;
                    transition: opacity 0.2s;
                    height: auto;
                    flex: 0 0 25%;
                }

                .soc-gallery-article-thumbnails .swiper-slide-thumb-active {
                    opacity: 1;
                }

                .soc-gallery-article .swiper {
                    overflow: hidden;
                    margin-left: -5px;
                    margin-right: -5px;
                    position: relative;
                }

                .soc-gallery-article .swiper-wrapper {
                    display: flex;
                    flex-flow: row nowrap;
                }

                .soc-gallery-article .swiper-slide {
                    height: auto;
                    padding-left: 5px;
                    padding-right: 5px;
                }

                .soc-gallery-article-wrapper .swiper-slide {
                    height: auto;
                    flex: 0 0 100%;
                }

                .soc-gallery-article .image-cover {
                    height: auto;
                    padding-top: 0;
                }

                .soc-gallery-article .image-cover img {
                    width: 100%;
                    height: auto;
                    display: block;
                    object-fit: unset;
                    position: relative;
                }

                .soc-gallery-article-thumbnails .swiper-slide {
                    height: auto;
                }

                .image-cover img {
                    width: 100%;
                    height: 100%;
                    object-fit: cover;
                    display: block;
                    border-radius: 12px;
                }

                .soc-audio-article {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    padding: 10px;
                    background: #D6EEDD;
                    border-radius: 12px;
                    cursor: pointer;
                    margin-bottom: 15px;
                }

                .soc-audio-article audio {
                    width: 100%;
                    height: 35px;
                    background: #D6EEDD;
                }

                .swiper-button {
                    position: absolute;
                    top: 50%;
                    width: var(--swiper-button);
                    height: var(--swiper-button);
                    line-height: 1;
                    transform: translateY(-50%) rotate(180deg);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: #fff;
                    background: var(--fs-color-primary);
                    border-radius: 100%;
                    cursor: pointer;
                }

                .swiper-button svg {
                    width: 50%;
                    height: 50%;
                }

                .swiper-button.swiper-button-disabled {
                    background: #a6a6b0;
                }

                .swiper-button.swiper-button-prev {
                    left: 20px;
                }

                .swiper-button.swiper-button-next {
                    transform: translateY(-50%);
                    right: 20px;
                }
            </style>
        <?php endif; ?>
    </div>
<?php endif; ?>