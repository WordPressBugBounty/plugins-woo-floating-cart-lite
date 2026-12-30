/**
 * The page of a plugin that can't start: install and activate what it needs in place, with
 * WordPress's own updater (it asks for FTP details when the site needs them), then open the plugin.
 */
( function ( $, wp, texts ) {
	'use strict';

	$( function () {
		var $button = $( '[data-xtfw-requirement]' );
		var $status = $( '.xtfw-requirement .xps-status' );
		var label = $button.text();
		var name = $button.data( 'name' );
		var slug = $button.data( 'slug' );
		var busy = false;

		if ( ! $button.length || ! wp || ! wp.updates || ! wp.updates.activatePlugin ) {
			return; // The link itself does it.
		}

		function say( text ) {
			$button.text( text.replace( '%s', name ) );
			wp.a11y.speak( $button.text(), 'polite' );
		}

		function fail( response ) {
			var text = response && response.errorMessage ? $( '<div>' ).html( response.errorMessage ).text() : '';
			busy = false;
			$button.removeAttr( 'aria-disabled' ).text( label );
			$status.text( text || texts.failed ).prop( 'hidden', false );
		}

		function activate( file ) {
			say( texts.activating );
			wp.updates.activatePlugin( {
				name: name,
				slug: slug,
				plugin: file,
				success: function () {
					say( texts.opening );
					window.location.href = texts.done;
				},
				error: fail
			} );
		}

		function install( event ) {
			wp.updates.maybeRequestFilesystemCredentials( event );
			say( texts.installing );
			wp.updates.installPlugin( {
				slug: slug,
				success: function ( response ) {
					// The file to activate is in the link WordPress sends back.
					var match = /[?&]plugin=([^&]+)/.exec( ( response && response.activateUrl || '' ).replace( /&amp;/g, '&' ) );
					var file = match ? decodeURIComponent( match[ 1 ] ) : slug + '/' + slug + '.php';
					label = texts.activating.replace( '%s', name );
					$button.attr( 'data-xtfw-requirement', 'activate' ).attr( 'data-file', file );
					// After this callback: until it ends the updater is locked, and it forgets an activation asked meanwhile.
					setTimeout( function () {
						activate( file );
					}, 0 );
				},
				error: function ( response ) {
					if ( response && 'folder_exists' === response.errorCode ) {
						window.location.reload(); // Installed meanwhile: the page offers to activate it.
						return;
					}
					fail( response );
				}
			} );
		}

		// The FTP details box was closed.
		$( document ).on( 'credential-modal-cancel', function () {
			fail();
			$status.prop( 'hidden', true );
		} );

		$button.on( 'click', function ( event ) {
			event.preventDefault();
			if ( busy ) {
				return;
			}
			busy = true;
			$button.attr( 'aria-disabled', 'true' );
			$status.prop( 'hidden', true );
			if ( 'activate' === $button.attr( 'data-xtfw-requirement' ) ) {
				activate( $button.attr( 'data-file' ) );
			} else {
				install( event );
			}
		} );
	} );
}( window.jQuery, window.wp, window.xtfwRequirement ) );
