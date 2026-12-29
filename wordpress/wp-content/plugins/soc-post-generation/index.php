<?php

/**
 * Plugin Name: SEOoneclick - Post Generation
 * Plugin URI: https://seooneclick.vn/
 * Description: Viết bài bằng AI và đăng trực tiếp vào các post type của website (hoặc gửi sang CMS khác qua webhook)
 * Version: 1.0
 * Author: Silver
 * Author URI: https://www.facebook.com/duongsilver0812
 * License: GPLv2 or later
 * Text Domain: spg
 * Domain Path: /languages
 */

if (!defined('OMNI_FFMPEG_PATH')) {
    define('OMNI_FFMPEG_PATH', '/home/ueskgquj/bin/ffmpeg');
}

require_once __DIR__ . '/includes/admin-trait.php';
require_once __DIR__ . '/includes/ai-provider-trait.php';
require_once __DIR__ . '/includes/gemini-trait.php';
require_once __DIR__ . '/includes/video-trait.php';
require_once __DIR__ . '/includes/manual-video-trait.php';
require_once __DIR__ . '/includes/admin-ui-trait.php';
require_once __DIR__ . '/includes/research-trait.php';
require_once __DIR__ . '/includes/article-trait.php';
require_once __DIR__ . '/includes/image-trait.php';
require_once __DIR__ . '/includes/publishing-trait.php';
require_once __DIR__ . '/includes/media-trait.php';
require_once __DIR__ . '/includes/user-trait.php';
require_once __DIR__ . '/includes/site-publish-trait.php';
require_once __DIR__ . '/includes/article-queue-trait.php';
require_once __DIR__ . '/includes/article-rewrite-trait.php';
require_once __DIR__ . '/includes/image-test-trait.php';
require_once __DIR__ . '/includes/product-source-trait.php';
require_once __DIR__ . '/includes/product-specs-trait.php';
require_once __DIR__ . '/includes/text-length-trait.php';
require_once __DIR__ . '/includes/edit-guard-trait.php';
require_once __DIR__ . '/includes/source-post-trait.php';
require_once __DIR__ . '/includes/guide-trait.php';
require_once __DIR__ . '/includes/image-look-trait.php';
require_once __DIR__ . '/includes/image-design-trait.php';
require_once __DIR__ . '/includes/image-template-trait.php';
require_once __DIR__ . '/includes/image-product-card-trait.php';
require_once __DIR__ . '/includes/image-dimension-card-trait.php';
require_once __DIR__ . '/includes/blog-template-trait.php';
require_once __DIR__ . '/includes/api-key-import-trait.php';
require_once __DIR__ . '/includes/ai-model-trait.php';
require_once __DIR__ . '/includes/config-layout-trait.php';

class SOCPostGeneration
{
    private static $instance;
    private const VERSION = '1.9.1';
    private const ADMIN_PATH = __DIR__ . '/';
    private const META_BOXES_PATH = __DIR__ . '/includes/meta-boxes/';
    private const TEMPLATES_PATH = __DIR__ . '/includes/templates/';
    private const CSS_URI = __DIR__ . '/assets/css/';
    private const JS_URI = __DIR__ . '/assets/js/';
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/heic',
        'image/heif',
        'image/heic-sequence',
        'image/heif-sequence',
    ];
    private const SEO_META_KEYS = ['rank_math_title', 'rank_math_description', 'rank_math_focus_keyword'];
    private const PARTNER_MEDIA_JOB_META = '_pg_srcset_media_import';
    private const PARTNER_MEDIA_JOB_HOOK = 'pg_import_partner_article_media_file';
    private const PARTNER_MEDIA_FIELDS = [
        'thumbnail' => ['_thumbnail_id', 'image'],
        'gallery' => ['pg_post_gallery', 'image'],
        'audio' => ['pg_post_audio', 'audio'],
        'video' => ['pg_post_video', 'video'],
    ];
    private const PARTNER_MEDIA_LIMITS = ['image' => 10, 'audio' => 30, 'video' => 100];
    private const PARTNER_MEDIA_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/ogg' => 'ogg',
        'audio/flac' => 'flac',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/ogg' => 'ogv',
        'video/quicktime' => 'mov',
    ];
    private static $is_saving_order = false;
    private static $cpts = [
        'post_generation',
        'post_generation_item',
        'gemini_api',
    ];
    use SOCPostGenerationAdminTrait;
    use SOCPostGenerationVideoTrait;
    use SOCPostGenerationManualVideoTrait;
    use SOCPostGenerationAdminUiTrait;
    use SOCPostGenerationResearchTrait;
    use SOCPostGenerationArticleTrait;
    use SOCPostGenerationImageTrait;
    use SOCPostGenerationPublishingTrait;
    use SOCPostGenerationMediaTrait;
    use SOCPostGenerationUserTrait;
    use SOCPostGenerationSitePublishTrait;
    use SOCPostGenerationArticleQueueTrait;
    use SOCPostGenerationArticleRewriteTrait;
    use SOCPostGenerationImageTestTrait;
    use SOCPostGenerationProductSourceTrait;
    use SOCPostGenerationProductSpecsTrait;
    use SOCPostGenerationTextLengthTrait;
    use SOCPostGenerationEditGuardTrait;
    use SOCPostGenerationSourcePostTrait;
    use SOCPostGenerationGuideTrait;
    use SOCPostGenerationImageLookTrait;
    use SOCPostGenerationImageDesignTrait;
    use SOCPostGenerationImageTemplateTrait;
    use SOCPostGenerationImageProductCardTrait;
    use SOCPostGenerationImageDimensionCardTrait;
    use SOCPostGenerationBlogTemplateTrait;
    use SOCPostGenerationApiKeyImportTrait;
    use SOCPostGenerationAiModelTrait;
    use SOCPostGenerationConfigLayoutTrait;

    private static function css_uri(): string
    {
        return plugin_dir_url(__FILE__) . 'assets/css/';
    }

    private static function js_uri(): string
    {
        return plugin_dir_url(__FILE__) . 'assets/js/';
    }
}

$SOCPostGeneration = new SOCPostGeneration();
$SOCPostGeneration->_init();
