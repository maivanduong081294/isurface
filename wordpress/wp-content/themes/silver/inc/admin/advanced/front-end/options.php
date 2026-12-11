<div class="wrap silver-of-screen" id="of_container">

	<div id="of-popup-save" class="of-save-popup" role="status">
		<div class="of-save-save"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Đã lưu thay đổi', 'silver' ); ?></div>
	</div>
	
	<div id="of-popup-fail" class="of-save-popup" role="alert">
		<div class="of-save-fail"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php esc_html_e( 'Chưa lưu được, hãy thử lại.', 'silver' ); ?></div>
	</div>
	
	<span style="display: none;" id="hooks"><?php echo json_encode(of_get_header_classes_array()); ?></span>
	<?php // Old tab links (?tab=of-option-sitesearch...) and a remembered tab that no longer exists: open the tab that holds those options now (functions.options-layout.php). ?>
	<script>
	( function () {
		var hooks = <?php echo wp_json_encode( of_get_header_classes_array() ); ?>;
		var moved = <?php echo wp_json_encode( silver_of_options_tab_redirects() ); ?>;
		var fix = function ( hook ) {
			hook = String( hook || '' ).replace( /^#?of-option-/, '' );
			if ( -1 !== hooks.indexOf( hook ) ) { return hook; }
			return moved[ hook ] || '';
		};
		var url = new URL( window.location.href );
		var tab = url.searchParams.get( 'tab' );
		if ( tab ) {
			var fixed = fix( tab );
			if ( fixed ) { url.searchParams.set( 'tab', 'of-option-' + fixed ); } else { url.searchParams.delete( 'tab' ); }
			window.history.replaceState( null, '', url.toString() );
		}
		var match = document.cookie.match( /(?:^|; )of_current_opt=([^;]*)/ );
		if ( match ) {
			var saved = fix( decodeURIComponent( match[1] ) );
			document.cookie = saved ? 'of_current_opt=' + encodeURIComponent( '#of-option-' + saved ) + '; path=/; max-age=604800' : 'of_current_opt=; path=/; max-age=0';
		}
	} )();
	</script>
	<input type="hidden" id="security" name="security" value="<?php echo wp_create_nonce('of_ajax_nonce'); ?>" />

	<header class="silver-of-hero">
		<span class="silver-of-hero__icon dashicons dashicons-admin-settings" aria-hidden="true"></span>
		<div class="silver-of-hero__text">
			<h1 class="silver-of-hero__title"><?php esc_html_e( 'Tùy chọn nâng cao', 'silver' ); ?></h1>
			<p><?php printf( esc_html__( 'Mã tùy chỉnh, hiệu suất, tìm kiếm, bảo trì và cài đặt hệ thống của theme. Phiên bản %s.', 'silver' ), esc_html( THEMEVERSION ) ); ?></p>
		</div>
		<a class="silver-of-hero__link" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>">
			<span class="dashicons dashicons-admin-customizer" aria-hidden="true"></span>
			<?php esc_html_e( 'Theme Options', 'silver' ); ?>
		</a>
	</header>
	<hr class="wp-header-end">

	<form id="of_form" method="post" action="<?php echo esc_attr( $_SERVER['REQUEST_URI'] ) ?>" enctype="multipart/form-data" >

		<div id="main" class="silver-of-workspace">

			<aside id="of-nav" class="silver-of-card silver-of-nav" aria-labelledby="silver-of-nav-title">
				<h2 id="silver-of-nav-title" class="silver-of-nav__title"><?php esc_html_e( 'Nhóm cài đặt', 'silver' ); ?></h2>
				<ul>
				  <?php echo $options_machine->Menu ?>
				</ul>

				<?php if ( function_exists( 'pll_get_post' ) ) : ?>
					<div class="silver-of-nav__foot">
						<h3><?php esc_html_e( 'Dịch theme options', 'silver' ); ?></h3>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=mlang&tab=strings' ) ); ?>"><?php esc_html_e( 'Dịch chuỗi Theme Options (Polylang)', 'silver' ); ?></a>
						<p><?php esc_html_e( 'Sau khi đổi Theme Options, hãy dịch lại các chuỗi đã đổi.', 'silver' ); ?></p>
					</div>
				<?php endif; ?>
			</aside>

			<div id="content" class="silver-of-card silver-of-content">
		  		<?php echo $options_machine->Inputs /* Settings */ ?>
	  			<div class="save_bar silver-of-actions">
					<span class="silver-of-actions__hint"><?php esc_html_e( 'Thay đổi ở mọi nhóm được lưu cùng lúc.', 'silver' ); ?></span>
					<img style="display:none" src="<?php echo ADMIN_DIR; ?>assets/images/loading-bottom.gif" class="ajax-loading-img ajax-loading-img-bottom" alt="" />
					<button id="of_save" type="button" class="button-primary silver-of-save"><?php esc_html_e( 'Lưu thay đổi', 'silver' ); ?></button>
				</div><!--.save_bar-->
		  	</div>

		</div>

	</form>

</div><!--wrap-->