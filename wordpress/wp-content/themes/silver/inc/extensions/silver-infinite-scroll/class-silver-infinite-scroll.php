<?php
/**
 * Silver Infinite scroll extension
 *
 * @author     UX Themes
 * @category   Extension
 * @package    Silver/Extensions
 * @since      3.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Silver_Infinite_Scroll
 */
class Silver_Infinite_Scroll {

	/**
	 * Version number
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Holds loader type selected from theme settings.
	 * ex. button, spinner, image, etc.
	 *
	 * @var string
	 */
	private $loader_type;

	/**
	 * Holds category list style from theme settings.
	 * ex. grid, list, masonry
	 *
	 * @var string
	 */
	private $list_style;

	/**
	 * Where it runs on this page: 'shop' (product archives, Shop pagination)
	 * or 'blog' (post archives, Blog pagination).
	 *
	 * @var string
	 */
	private $context;

	/**
	 * Static instance
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Silver_Infinite_Scroll constructor.
	 */
	private function __construct() {
		$theme         = wp_get_theme( get_template() );
		$this->version = $theme->get( 'Version' );

		add_action( 'wp', array( $this, 'init' ) );
	}

	/**
	 * Initializes the extension object and returns its instance
	 *
	 * @return object The extension object instance
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize extension
	 */
	public function init() {
		if ( is_admin() ) {
			return;
		}

		$shop_pagination = get_theme_mod( 'shop_pagination' );

		if (
			function_exists( 'silver_is_shop_archive' ) && silver_is_shop_archive()
			&& in_array( $shop_pagination, array( 'infinite-scroll', 'load-more' ), true )
		) {
			// Shop: "Load more button", or "Infinite scroll" with its Loading type
			// (Button (On click) is the older way to get a load more button).
			$this->context     = 'shop';
			$this->loader_type = 'load-more' === $shop_pagination ? 'button' : get_theme_mod( 'infinite_scroll_loader_type', 'spinner' );
			$this->list_style  = get_theme_mod( 'category_grid_style', 'grid' );
			add_action( 'woocommerce_after_shop_loop', array( $this, 'add_page_loader' ), 20 );
		} elseif ( silver_is_blog_archive() && 'load-more' === get_theme_mod( 'blog_pagination' ) ) {
			$this->context     = 'blog';
			$this->loader_type = 'button';
			$this->list_style  = get_theme_mod( 'blog_style_type', 'masonry' );
			add_action( 'silver_after_posts_pagination', array( $this, 'add_page_loader' ) );
		} else {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'add_scripts' ), 99 );
		add_action( 'wp_head', array( $this, 'add_css' ), 110 );
	}

	/**
	 * Add extension scripts
	 */
	public function add_scripts() {
		global $extensions_uri;
		wp_enqueue_script( 'silver-infinite-scroll-js', get_template_directory_uri() . '/assets/libs/infinite-scroll.pkgd.min.js', array( 'jquery', 'silver-js' ), '4.0.1', true );
		wp_enqueue_script( 'silver-infinite-scroll', $extensions_uri . '/silver-infinite-scroll/silver-infinite-scroll.js', array( 'jquery', 'silver-js' ), $this->version, true );

		$params = array(
			'scroll_threshold' => 400,
			'fade_in_duration' => 300,
			'type'             => $this->loader_type,
			'list_style'       => $this->list_style,
			'history'          => 'push',
			'context'          => $this->context,
		);

		wp_localize_script( 'silver-infinite-scroll', 'flatsome_infinite_scroll', apply_filters( 'silver_infinite_scroll_params', $params ) );
	}

	/**
	 *  Adds page loader template
	 */
	public function add_page_loader() {
		$this->get_template( $this->loader_type );
	}

	/**
	 * URL of the next page of the archive.
	 *
	 * @return string Empty on the last page.
	 */
	private function get_next_page_url() {
		if ( 'shop' === $this->context ) {
			$current = (int) wc_get_loop_prop( 'current_page' );
			$total   = (int) wc_get_loop_prop( 'total_pages' );
		} else {
			$current = (int) get_query_var( 'paged' );
			$total   = (int) $GLOBALS['wp_query']->max_num_pages;
		}
		$current = max( 1, $current );

		if ( $current >= $total ) {
			return '';
		}

		// The same URL as the pagination (woocommerce/loop/pagination.php).
		return remove_query_arg( 'add-to-cart', get_pagenum_link( $current + 1, false ) );
	}

	/**
	 * Add extension CSS
	 */
	public function add_css() {
		ob_start();
		?>
		<style id="infinite-scroll-css" type="text/css">
			.page-load-status,
			<?php echo 'blog' === $this->context ? '#post-list .page-numbers.nav-pagination' : '.archive .woocommerce-pagination'; ?> {
				display: none;
			}
			<?php if ( 'shop' === $this->context ) : // Its wrapper would still take a row gap. ?>
			.archive .container:has(> .woocommerce-pagination) {
				display: none;
			}
			<?php endif; ?>
		</style>
		<?php
		$css = ob_get_clean();
		echo silver_minify_css( $css ); // @codingStandardsIgnoreLine
	}

	/**
	 * Gets and includes loader template file specified by name.
	 *
	 * @param string $name Name of the template.
	 */
	private function get_template( $name ) {
		global $extensions_url;
		$template = $extensions_url . "/silver-infinite-scroll/templates/{$name}.php";
		include $template;
	}
}

/**
 * Init Silver_Infinite_Scroll
 */
Silver_Infinite_Scroll::get_instance();
