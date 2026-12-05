/**
 * Media modal: an image needs alt text before it can be chosen.
 *
 * - Thumbnails without alt get a red "Thiếu alt" badge.
 * - The primary button (Select, Insert, Set featured image, Create gallery…)
 *   stays disabled while a chosen image has no alt, with a notice and a link
 *   that opens the first such image and focuses its Alt field.
 * - The Alt field saves while typing, so the button turns on right away.
 *
 * The Media Library screen (upload.php grid, bulk delete…) is not affected.
 */
( function ( $, wp, l10n ) {
	'use strict';

	if ( ! wp || ! wp.media || ! wp.media.view || ! wp.media.view.Toolbar ) {
		return;
	}

	l10n = l10n || {};

	var media = wp.media;

	function noAlt( model ) {
		return (
			model &&
			'image' === model.get( 'type' ) &&
			! model.get( 'uploading' ) &&
			! $.trim( model.get( 'alt' ) || '' )
		);
	}

	function isManageFrame( frame ) {
		var Frame = media.view.MediaFrame;
		return !! (
			frame &&
			Frame &&
			( ( Frame.Manage && frame instanceof Frame.Manage ) ||
				( Frame.EditAttachments && frame instanceof Frame.EditAttachments ) )
		);
	}

	function notice( count ) {
		return ( 1 === count ? l10n.one : l10n.many || '' ).replace( '%d', count );
	}

	/* ---------- Toolbar: disable the primary button ---------- */

	var Toolbar = media.view.Toolbar;
	var initialize = Toolbar.prototype.initialize;
	var refresh = Toolbar.prototype.refresh;

	Toolbar.prototype.initialize = function () {
		initialize.apply( this, arguments );

		if ( this.selection ) {
			this.selection.on( 'change:alt change:uploading', this.refresh, this );
		}
		if ( this.library ) {
			this.library.on( 'change:alt change:uploading', this.refresh, this );
		}
		this.refresh();
	};

	Toolbar.prototype.refresh = function () {
		refresh.apply( this, arguments );

		if ( ! this.controller || isManageFrame( this.controller ) ) {
			return;
		}

		var state = this.controller.state();
		if ( ! state ) {
			return;
		}

		var selection = state.get( 'selection' );
		var library = state.get( 'library' );
		var missing = [];

		_.each( this._views, function ( button ) {
			if ( ! button.model || ! button.options || ! button.options.requires ) {
				return;
			}
			// wp.media.view.Button moves `style` from options to its model.
			if ( 'primary' !== ( button.model.get( 'style' ) || button.options.style ) ) {
				return;
			}

			var requires = button.options.requires;
			var list = requires.selection ? selection : requires.library ? library : null;
			if ( ! list || ! list.models ) {
				return;
			}

			var bad = _.filter( list.models, noAlt );
			if ( bad.length ) {
				button.model.set( 'disabled', true );
				if ( bad.length > missing.length ) {
					missing = bad;
				}
			}
		} );

		this.silverAltNotice( missing );
	};

	Toolbar.prototype.silverAltNotice = function ( missing ) {
		var $box = this.$el.children( '.silver-alt-notice' );

		if ( ! missing.length ) {
			$box.remove();
			return;
		}

		if ( ! $box.length ) {
			$box = $( '<div class="silver-alt-notice" role="status"><span></span> <button type="button" class="button-link"></button></div>' );
			$box.find( 'button' ).text( l10n.fix || '' );
			this.$el.append( $box );
		}

		$box.find( 'span' ).text( notice( missing.length ) );
		$box.find( 'button' ).off( 'click' ).on( 'click', _.bind( this.silverAltFocus, this, missing[ 0 ] ) );
	};

	Toolbar.prototype.silverAltFocus = function ( model ) {
		var frame = this.controller;
		var state = frame.state();
		var selection = state && state.get( 'selection' );

		// Show this image in the sidebar (keeps the rest of the selection).
		if ( selection && selection.single && selection.get( model ) ) {
			selection.single( model );
		}

		setTimeout( function () {
			var $field = frame.$el.find( '.attachment-details [data-setting="alt"] textarea, .attachment-details [data-setting="alt"] input' ).first();
			if ( $field.length ) {
				$field.trigger( 'focus' );
				$field.closest( '.setting' ).addClass( 'silver-alt-required' );
			}
		}, 60 );
	};

	/* ---------- Thumbnails: "Thiếu alt" badge ---------- */

	var Attachment = media.view.Attachment;
	var attInitialize = Attachment.prototype.initialize;
	var attRender = Attachment.prototype.render;

	function badge( view ) {
		if ( ! view.model || isManageFrame( view.controller ) ) {
			return;
		}
		view.$el
			.toggleClass( 'silver-no-alt', noAlt( view.model ) )
			.attr( 'data-silver-alt', l10n.badge || '' );
	}

	Attachment.prototype.initialize = function () {
		attInitialize.apply( this, arguments );
		if ( this.model ) {
			this.listenTo( this.model, 'change:alt change:uploading', function () {
				badge( this );
			} );
		}
	};

	Attachment.prototype.render = function () {
		var out = attRender.apply( this, arguments );
		badge( this );
		return out;
	};

	/* ---------- Alt field: save while typing ---------- */

	var timer;
	$( document ).on(
		'input',
		'.media-modal .attachment-details [data-setting="alt"] textarea, .media-modal .attachment-details [data-setting="alt"] input',
		function () {
			var $field = $( this );
			$field.closest( '.setting' ).toggleClass( 'silver-alt-required', ! $.trim( $field.val() ) );
			clearTimeout( timer );
			timer = setTimeout( function () {
				$field.trigger( 'change' );
			}, 400 );
		}
	);
} )( window.jQuery, window.wp, window.silverMediaAlt );
