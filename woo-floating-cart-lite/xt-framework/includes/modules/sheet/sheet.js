/**
 * XT Framework: the storefront sheet (3.0.0.49).
 *
 * A `<dialog class="xtfw-sheet">`: a bottom sheet on phones, a side panel (or, with
 * `xtfw-sheet--modal`, a window in the middle) on larger screens. The browser's own modal dialog
 * keeps it above everything and the rest of the page out of reach; this file adds what it leaves out:
 * the keyboard loop, focus back where it came from, the page not scrolling behind, and the way out.
 *
 *   <button data-xtfw-sheet-open="filters">    opens the sheet with that id
 *   <button data-xtfw-sheet-close>             closes the sheet it is in
 *
 *   xtfw.sheet.open( sheet, { opener } ) → bool
 *   xtfw.sheet.close( sheet, reason ) → bool (false: a listener kept it open)
 *   xtfw.sheet.current() → the sheet on top, or null
 *
 * Events on the sheet (they bubble, detail = { opener, reason }):
 *   xtfw_sheet_open, xtfw_sheet_before_close (preventDefault() keeps it open), xtfw_sheet_close.
 * Reasons: button, escape, outside, api.
 *
 * @package XTFW_Framework
 */
( function ( root, factory ) {
	var api = factory( root );
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	}
	if ( ! root ) {
		return;
	}
	// One instance per page, attached again when a runtime replaces `window.xtfw` (see product-form.js).
	var mods = ( root.xtfwModules = root.xtfwModules || {} );
	if ( ! mods.sheet ) {
		mods.sheet = api;
		api.start();
	}
	var attach = function () {
		var ns = ( root.xtfw = root.xtfw || {} );
		ns.sheet = ns.sheet || mods.sheet;
	};
	attach();
	root.addEventListener( 'xtfw:ready', attach, true );
} )( typeof window !== 'undefined' ? window : null, function ( win ) {
	'use strict';

	var doc = win && win.document;
	var CLOSING = 'is-closing';
	var LOCK = 'xtfw-sheet-lock';
	var CONTROLS =
		'a[href],button,input,select,textarea,summary,iframe,audio[controls],video[controls],[contenteditable="true"],[tabindex]';
	var openers = new WeakMap();
	var down = null; // Where the pointer went down: text selected out of the sheet must not close it.

	function find( sheet ) {
		return typeof sheet === 'string' ? doc.getElementById( sheet ) : sheet;
	}

	function fire( sheet, name, reason, cancelable ) {
		return sheet.dispatchEvent(
			new win.CustomEvent( 'xtfw_sheet_' + name, {
				bubbles: true,
				cancelable: !! cancelable,
				detail: { opener: openers.get( sheet ) || null, reason: reason || '' },
			} )
		);
	}

	function current() {
		var all = doc.querySelectorAll( '.xtfw-sheet[open]' );
		var active = doc.activeElement && doc.activeElement.closest( '.xtfw-sheet[open]' );
		return active || all[ all.length - 1 ] || null;
	}

	function lock() {
		var html = doc.documentElement;
		var on = !! doc.querySelector( '.xtfw-sheet[open]' );
		if ( on && ! html.classList.contains( LOCK ) ) {
			// The width of the scroll bar that goes away, so the page behind doesn't jump.
			html.style.setProperty(
				'--xtfw-scrollbar',
				Math.max( 0, win.innerWidth - html.clientWidth ) + 'px'
			);
		}
		html.classList.toggle( LOCK, on );
	}

	function controls( sheet ) {
		return Array.prototype.filter.call(
			sheet.querySelectorAll( CONTROLS ),
			function ( node ) {
				return (
					! node.disabled &&
					node.tabIndex >= 0 &&
					node.getClientRects().length &&
					// Of a set of radio buttons the keyboard only reaches the chosen one.
					! (
						node.type === 'radio' &&
						! node.checked &&
						node.name &&
						sheet.querySelector(
							'input[type="radio"][name="' + win.CSS.escape( node.name ) + '"]:checked'
						)
					)
				);
			}
		);
	}

	function open( sheet, opts ) {
		sheet = find( sheet );
		if ( ! sheet || ! sheet.showModal ) {
			return false;
		}
		var first = sheet.querySelector( '[autofocus]' );
		if ( ! sheet.open || sheet.classList.contains( CLOSING ) ) {
			openers.set( sheet, ( opts && opts.opener ) || doc.activeElement );
			sheet.classList.remove( CLOSING );
			// `xtfw-sheet--inline` is part of the page on larger screens: only go to it.
			if ( ! sheet.open && win.getComputedStyle( sheet ).position !== 'static' ) {
				sheet.showModal();
			}
			lock();
			fire( sheet, 'open' );
		}
		// The sheet itself, not its first field: a phone would cover it with the keyboard.
		if ( ! first ) {
			sheet.tabIndex = -1;
			first = sheet;
		}
		first.focus();
		return true;
	}

	function close( sheet, reason ) {
		sheet = find( sheet );
		if ( ! sheet || ! sheet.open ) {
			return false;
		}
		if ( sheet.classList.contains( CLOSING ) ) {
			return true;
		}
		if ( ! fire( sheet, 'before_close', reason || 'api', true ) ) {
			return false;
		}
		sheet.xtfwReason = reason || 'api';
		sheet.classList.add( CLOSING );
		var ended = false;
		var end = function () {
			// Opened again while it was leaving: it stays.
			if ( ! ended && sheet.classList.contains( CLOSING ) ) {
				ended = true;
				sheet.close();
			}
		};
		// No animation (reduced motion, or the theme took it away): nothing to wait for.
		var moving = sheet.getAnimations ? sheet.getAnimations() : [];
		if ( ! moving.length ) {
			end();
		} else {
			moving[ 0 ].finished.then( end, end );
			win.setTimeout( end, 500 );
		}
		return true;
	}

	// However it closed (also the browser's own second Escape): the page is free, focus goes back.
	function closed( event ) {
		var sheet = event.target;
		if ( ! sheet.classList || ! sheet.classList.contains( 'xtfw-sheet' ) ) {
			return;
		}
		var opener = openers.get( sheet );
		sheet.classList.remove( CLOSING );
		lock();
		if ( opener && ! opener.isConnected && opener.id ) {
			opener = doc.getElementById( opener.id ); // Its part of the page was printed again.
		}
		if ( opener && opener.isConnected ) {
			opener.focus();
		}
		fire( sheet, 'close', sheet.xtfwReason || 'escape' );
		sheet.xtfwReason = '';
		openers.delete( sheet );
	}

	function outside( sheet, event ) {
		var box = sheet.getBoundingClientRect();
		return (
			event.clientX < box.left ||
			event.clientX > box.right ||
			event.clientY < box.top ||
			event.clientY > box.bottom
		);
	}

	function isSheet( node ) {
		return !! node && !! node.matches && node.matches( '.xtfw-sheet[open]' );
	}

	function click( event ) {
		var node = event.target;
		if ( ! node.closest ) {
			return;
		}
		var button = node.closest( '[data-xtfw-sheet-open]' );
		if ( button ) {
			if ( open( button.getAttribute( 'data-xtfw-sheet-open' ), { opener: button } ) ) {
				event.preventDefault();
			}
			return;
		}
		button = node.closest( '[data-xtfw-sheet-close]' );
		if ( button ) {
			if ( close( button.closest( '.xtfw-sheet' ), 'button' ) ) {
				event.preventDefault();
			}
			return;
		}
		// The dimmed page around a sheet is the dialog itself, outside its box.
		if (
			isSheet( node ) &&
			down === node &&
			! node.hasAttribute( 'data-xtfw-sheet-keep' ) &&
			outside( node, event )
		) {
			close( node, 'outside' );
		}
	}

	function press( event ) {
		down = isSheet( event.target ) && outside( event.target, event ) ? event.target : null;
	}

	function key( event ) {
		if ( event.key !== 'Tab' || event.defaultPrevented ) {
			return;
		}
		var sheet = current();
		var all = sheet ? controls( sheet ) : [];
		if ( ! sheet ) {
			return;
		}
		var at = doc.activeElement;
		var last = all[ all.length - 1 ];
		var to = null;
		if ( ! all.length ) {
			to = sheet;
		} else if ( event.shiftKey ? at === all[ 0 ] || at === sheet : at === last ) {
			to = event.shiftKey ? last : all[ 0 ];
		}
		if ( to ) {
			event.preventDefault();
			to.focus();
		}
	}

	return {
		open: open,
		close: close,
		current: current,
		start: function () {
			doc.addEventListener( 'click', click );
			doc.addEventListener( 'pointerdown', press, true );
			doc.addEventListener( 'keydown', key );
			doc.addEventListener( 'close', closed, true );
			doc.addEventListener(
				'cancel',
				function ( event ) {
					if ( isSheet( event.target ) ) {
						event.preventDefault();
						close( event.target, 'escape' );
					}
				},
				true
			);
		},
	};
} );
