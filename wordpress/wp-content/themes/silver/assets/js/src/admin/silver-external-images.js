/**
 * Editor button "Tải ảnh ngoài về" (inc/admin/backend/media-external-images.php):
 * finds the images of the content on another domain, downloads them one by
 * one into the Media Library (AJAX), then replaces their links in the
 * content (visual or code tab). The post is not saved.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.silverExternalImages;
	if ( ! cfg ) {
		return;
	}
	var i18n = cfg.i18n || {};

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var index = 0;
		return String( text ).replace( /%(\d+\$)?d/g, function ( all, position ) {
			var value = position ? args[ parseInt( position, 10 ) - 1 ] : args[ index++ ];
			return value === undefined ? all : value;
		} );
	}

	// Attribute value as written in the HTML -> real URL.
	function decode( value ) {
		var area = document.createElement( 'textarea' );
		area.innerHTML = value;
		return area.value;
	}

	// Absolute http(s) URL of another domain, else ''.
	function externalUrl( raw ) {
		var url = decode( raw ).trim();
		if ( ! url || /^data:/i.test( url ) ) {
			return '';
		}
		if ( url.indexOf( '//' ) === 0 ) {
			url = window.location.protocol + url;
		}
		var parsed;
		try {
			parsed = new URL( url, window.location.href );
		} catch ( e ) {
			return '';
		}
		if ( ! /^https?:$/.test( parsed.protocol ) || cfg.hosts.indexOf( parsed.hostname.toLowerCase() ) >= 0 ) {
			return '';
		}
		return parsed.href;
	}

	function editorOf( id ) {
		var ed = window.tinymce && window.tinymce.get( id );
		return ed && ! ed.isHidden() ? ed : null;
	}

	function getContent( id ) {
		var ed = editorOf( id );
		return ed ? ed.getContent() : String( $( '#' + id ).val() || '' );
	}

	function setContent( id, html ) {
		var ed = editorOf( id );
		if ( ed ) {
			ed.setContent( html );
			ed.undoManager && ed.undoManager.add();
			ed.fire( 'change' );
			ed.save();
		} else {
			// "input" too: the UX Builder text editor listens to it.
			var area = $( '#' + id ).val( html ).trigger( 'change' )[ 0 ];
			if ( area && typeof window.Event === 'function' ) {
				area.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
			}
		}
	}

	function attr( tag, name ) {
		var match = tag.match( new RegExp( '\\s' + name + '\\s*=\\s*("([^"]*)"|\'([^\']*)\')', 'i' ) );
		return match ? ( match[ 2 ] !== undefined ? match[ 2 ] : match[ 3 ] ) : '';
	}

	// Text of an HTML piece (tags dropped, spaces joined).
	function text( piece ) {
		return decode( String( piece ).replace( /<br\s*\/?>/gi, ' ' ).replace( /<[^>]+>/g, '' ) ).replace( /\s+/g, ' ' ).trim();
	}

	// Captions of the images: raw src -> text. Classic editor
	// [caption]<img> Text[/caption] (or caption="Text"), block editor
	// <figure><img><figcaption>Text</figcaption></figure>.
	function captions( html ) {
		var out = {};
		html.replace( /\[caption\b([^\]]*)\]([\s\S]*?)\[\/caption\]/gi, function ( all, atts, inner ) {
			var img = inner.match( /<img\b[^>]*>/i );
			var raw = img && attr( img[ 0 ], 'src' );
			if ( raw ) {
				var old = attr( ' ' + atts, 'caption' );
				out[ raw ] = old ? text( old ) : text( inner.replace( /<a\b[^>]*>\s*<img\b[^>]*>\s*<\/a>|<img\b[^>]*>/gi, '' ) );
			}
			return all;
		} );
		html.replace( /<figure\b[^>]*>([\s\S]*?)<\/figure>/gi, function ( all, inner ) {
			var img = inner.match( /<img\b[^>]*>/i );
			var cap = inner.match( /<figcaption\b[^>]*>([\s\S]*?)<\/figcaption>/i );
			var raw = img && attr( img[ 0 ], 'src' );
			if ( raw && cap && ! out[ raw ] ) {
				out[ raw ] = text( cap[ 1 ] );
			}
			return all;
		} );
		return out;
	}

	// Images of the content on another domain: raw src (as written) -> data.
	function collect( html ) {
		var found = {};
		var caps = captions( html );
		( html.match( /<img\b[^>]*>/gi ) || [] ).forEach( function ( tag ) {
			var raw = attr( tag, 'src' );
			var url = raw && externalUrl( raw );
			if ( url && ! found[ raw ] ) {
				found[ raw ] = { raw: raw, url: url, alt: decode( attr( tag, 'alt' ) ), caption: caps[ raw ] || '' };
			}
		} );
		return Object.keys( found ).map( function ( key ) {
			return found[ key ];
		} );
	}

	// Replace the downloaded images (done: raw src -> { url, id }):
	// - in their img tags: the src, the media ID of the old site
	//   (class wp-image-{ID}, data-id) and its srcset / sizes (dropped:
	//   WordPress makes them again from the new media);
	// - the caption of the image: [caption id="attachment_{ID}"];
	// - any other link to the image (a link around it to the full size).
	function replace( html, done ) {
		// Caption: the ID of the image it holds (before its src changes).
		html = html.replace( /\[caption\b([^\]]*)\]([\s\S]*?)\[\/caption\]/gi, function ( all, atts, inner ) {
			var img = inner.match( /<img\b[^>]*>/i );
			var item = img && done[ attr( img[ 0 ], 'src' ) ];
			if ( ! item ) {
				return all;
			}
			return '[caption' + atts.replace( /(\bid\s*=\s*["']?attachment_)\d+/i, '$1' + item.id ) + ']' + inner + '[/caption]';
		} );
		html = html.replace( /<img\b[^>]*>/gi, function ( tag ) {
			var raw = attr( tag, 'src' );
			var item = raw && done[ raw ];
			if ( ! item ) {
				return tag;
			}
			var id = String( item.id );
			var old = tag.match( /\bwp-image-(\d+)\b/ );
			tag = tag
				.replace( /\s(?:srcset|sizes)\s*=\s*("[^"]*"|'[^']*')/gi, '' )
				.replace( /(\sdata-id\s*=\s*["'])\d+(["'])/i, '$1' + id + '$2' )
				.split( raw ).join( item.url );
			if ( old ) {
				tag = tag.replace( /\bwp-image-\d+\b/, 'wp-image-' + id );
			} else if ( /\sclass\s*=\s*["']/i.test( tag ) ) {
				tag = tag.replace( /(\sclass\s*=\s*["'])/i, '$1wp-image-' + id + ' ' );
			} else {
				tag = tag.replace( /^<img\b/i, '<img class="wp-image-' + id + '"' );
			}
			return tag;
		} );
		Object.keys( done ).forEach( function ( raw ) {
			html = html.split( raw ).join( done[ raw ].url );
		} );
		return html;
	}

	function status( $button, text, type ) {
		$button.next( '.silver-external-images__status' )
			.removeClass( 'is-error is-success' )
			.addClass( type ? 'is-' + type : '' )
			.text( text || '' );
	}

	$( document ).on( 'click', '.silver-external-images', function ( event ) {
		event.preventDefault();
		var $button = $( this );
		if ( $button.prop( 'disabled' ) ) {
			return;
		}
		var id = String( $button.data( 'editor' ) || 'content' );
		var images = collect( getContent( id ) );
		if ( ! images.length ) {
			status( $button, i18n.none, 'success' );
			return;
		}
		if ( ! window.confirm( format( i18n.confirm, images.length ) ) ) {
			return;
		}

		var $label = $button.find( '.silver-external-images__label' );
		var label = $label.text();
		var done = {};
		var errors = [];
		var index = 0;

		$button.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		$label.text( i18n.busy );

		function finish() {
			var count = Object.keys( done ).length;
			if ( count ) {
				setContent( id, replace( getContent( id ), done ) );
			}
			// UX Builder text editor (wp_editor "uxbuilder"): saved with the page.
			var text = count ? format( 'uxbuilder' === id && i18n.doneUxb ? i18n.doneUxb : i18n.done, count ) : '';
			if ( errors.length ) {
				text += ( text ? ' ' : '' ) + format( i18n.failed, errors.length ) + ' ' + errors.join( '; ' );
			}
			status( $button, text, errors.length ? 'error' : 'success' );
			$button.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			$label.text( label );
		}

		function next() {
			if ( index >= images.length ) {
				finish();
				return;
			}
			var image = images[ index++ ];
			status( $button, format( i18n.progress, index, images.length ) );
			$.post( cfg.ajaxUrl, {
				action: 'silver_external_images',
				nonce: cfg.nonce,
				post_id: cfg.postId,
				url: image.url,
				alt: image.alt,
				caption: image.caption,
			} ).done( function ( response ) {
				if ( response && response.success && response.data && response.data.url ) {
					done[ image.raw ] = { url: response.data.url, id: response.data.id };
				} else {
					errors.push( image.url + ' (' + ( ( response && response.data && response.data.message ) || 'error' ) + ')' );
				}
			} ).fail( function ( xhr ) {
				errors.push( image.url + ' (' + ( xhr.statusText || 'error' ) + ')' );
			} ).always( next );
		}

		next();
	} );
}( jQuery ) );
