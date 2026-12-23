/**
 * XT Framework: the product form contract (3.0.0.45).
 *
 * One check and two events every XT plugin can share on a single product form (`form.cart`),
 * with no plugin knowing which other XT plugins are installed:
 *
 *   xtfw.productForm.validate( form, { scroll: true, focus: true, offset: 0, trigger } )
 *     → { ok, first, errors }
 *     Runs the generic required checks (quantity, required add-on rows, [data-xt-required]),
 *     then asks plugins through `xt_atc_validate` (jQuery, [ $form, $trigger ], false = error).
 *     On error it scrolls the first `.xt_atc-error` row below every fixed or sticky bar at the
 *     top (admin bar, the theme's sticky header, [data-xtfw-fixed]), focuses its first control and pulses it (900ms).
 *
 *   xtfw.productForm.total( form, { unit, total, html, options } )
 *     Fires `xtfw_product_total` on the form (bubbles; detail = that object).
 *   xtfw.productForm.state( form, { missing } )
 *     Fires `xtfw_product_form_state` on the form (bubbles; detail = that object).
 *   xtfw.productForm.last( form, 'total' | 'state' )
 *     The last detail fired, for listeners that start late (a sticky bar built after the form).
 *
 * Plain DOM, no dependency; jQuery is used only when present (the legacy event and `:visible`).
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
	/*
	 * One instance per page, kept on `xtfwModules` (a namespace nothing replaces) and attached to
	 * `window.xtfw`. Runtimes before 3.0.0.46 (and any bundled copy of them still shipped by another
	 * XT plugin) replace `window.xtfw` when they start, then fire `xtfw:ready`: attach again then.
	 */
	var mods = root.xtfwModules = root.xtfwModules || {};
	mods.productForm = mods.productForm || api;
	var attach = function () {
		var ns = root.xtfw = root.xtfw || {};
		if ( ! ns.productForm ) {
			ns.productForm = mods.productForm;
		}
	};
	attach();
	if ( root.addEventListener ) {
		root.addEventListener( 'xtfw:ready', attach, true );
	}
} )( typeof window !== 'undefined' ? window : null, function ( win ) {
	'use strict';

	var ERROR = 'xt_atc-error';
	var PULSE = 'xtfw-pulse';
	var PULSE_MS = 900;
	var GAP = 16;
	var store = typeof WeakMap === 'function' ? new WeakMap() : null;

	function el( node ) {
		if ( ! node ) {
			return null;
		}
		// jQuery objects.
		if ( node.jquery ) {
			return node[ 0 ] || null;
		}
		return node;
	}

	function reducedMotion() {
		return !! ( win && win.matchMedia && win.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}

	function isShown( node ) {
		if ( ! node || ! node.getClientRects || ! node.getClientRects().length ) {
			return false;
		}
		if ( node.closest && ( node.closest( '.ppom-c-hide' ) || node.closest( '[hidden]' ) ) ) {
			return false;
		}
		return win.getComputedStyle( node ).visibility !== 'hidden';
	}

	var BARS = '[data-xtfw-fixed], #wpadminbar, header, [role="banner"], .site-header, .header, .sticky-header, .is-sticky';

	/**
	 * The fixed or sticky ancestor (or self) of `node`, below <body>.
	 *
	 * @param {Element} node Element.
	 * @return {Element|null} Bar.
	 */
	function pinnedAncestor( node ) {
		while ( node && node.nodeType === 1 && node !== win.document.body && node !== win.document.documentElement ) {
			var pos = win.getComputedStyle( node ).position;
			if ( pos === 'fixed' || pos === 'sticky' ) {
				return node;
			}
			node = node.parentElement;
		}
		return null;
	}

	/**
	 * Height covered at the top of the viewport by fixed or sticky bars once the page scrolls:
	 * the admin bar, `[data-xtfw-fixed]` bars, the theme's header (any `header`, banner or
	 * `.site-header` that is fixed or sticky) and any other fixed or sticky element found along
	 * the top edge. Nothing theme-specific: a bar counts when it is pinned near the top.
	 * - fixed: covers down to its bottom edge, when it sits in the top half;
	 * - sticky: covers its `top` offset plus its height (where it sticks once scrolled), when that
	 *   offset is set (`top: auto` never sticks to the top).
	 * Bars taller than 40% of the viewport (sticky gallery or sidebar columns) and bars anchored
	 * at the bottom (sticky add-to-cart bars) cover nothing at the top.
	 *
	 * @param {Document} doc Document.
	 * @return {number} Pixels.
	 */
	function topOffset( doc ) {
		doc = doc || win.document;
		var vh = win.innerHeight || doc.documentElement.clientHeight || 0;
		var vw = win.innerWidth || doc.documentElement.clientWidth || 0;
		var list = [].slice.call( doc.querySelectorAll( BARS ) );

		// Whatever is pinned along the top edge right now (generic: no class names needed).
		if ( doc.elementsFromPoint && vw > 0 ) {
			[ 0.1, 0.5, 0.9 ].forEach( function ( fx ) {
				var hits = doc.elementsFromPoint( Math.round( vw * fx ), 2 ) || [];
				for ( var h = 0; h < hits.length; h++ ) {
					var bar = pinnedAncestor( hits[ h ] );
					if ( bar && list.indexOf( bar ) === -1 ) {
						list.push( bar );
					}
				}
			} );
		}

		var bottom = 0;
		for ( var i = 0; i < list.length; i++ ) {
			var node = list[ i ];
			var cs = win.getComputedStyle( node );
			var pos = cs.position;
			if ( pos !== 'fixed' && pos !== 'sticky' ) {
				continue;
			}
			if ( ! isShown( node ) ) {
				continue;
			}
			var rect = node.getBoundingClientRect();
			if ( rect.height <= 0 || ( vh > 0 && rect.height > vh * 0.4 ) ) {
				continue;
			}
			var covers;
			if ( pos === 'fixed' ) {
				if ( rect.top > vh / 2 ) {
					continue;
				}
				covers = rect.bottom;
			} else {
				var stick = parseFloat( cs.top );
				if ( isNaN( stick ) || stick > vh / 2 ) {
					continue;
				}
				covers = stick + rect.height;
			}
			bottom = Math.max( bottom, covers );
		}

		return Math.max( 0, Math.round( bottom ) );
	}

	/**
	 * Where to scroll so `target` sits just below the fixed bars.
	 *
	 * @param {number} targetTop  Target's top relative to the viewport.
	 * @param {number} scrollY    Current scroll position.
	 * @param {number} covered    Covered height at the top (topOffset()).
	 * @param {number} extra      Caller's extra offset.
	 * @return {number} Scroll position (never negative).
	 */
	function scrollTarget( targetTop, scrollY, covered, extra ) {
		return Math.max( 0, Math.round( scrollY + targetTop - covered - ( extra || 0 ) - GAP ) );
	}

	function scrollParent( node ) {
		var p = node && node.parentElement;
		while ( p && p !== win.document.body && p !== win.document.documentElement ) {
			var oy = win.getComputedStyle( p ).overflowY;
			if ( ( oy === 'auto' || oy === 'scroll' ) && p.scrollHeight > p.clientHeight ) {
				return p;
			}
			p = p.parentElement;
		}
		return null;
	}

	function injectStyle() {
		var doc = win.document;
		if ( doc.getElementById( 'xtfw-product-form-css' ) ) {
			return;
		}
		var style = doc.createElement( 'style' );
		style.id = 'xtfw-product-form-css';
		style.textContent =
			'.' + PULSE + '{outline:2px solid var(--xtfw-error,#c0392b);outline-offset:4px;border-radius:var(--xtfw-pulse-radius,4px);' +
			'animation:xtfw-shake .32s cubic-bezier(.36,.07,.19,.97) both}' +
			'@keyframes xtfw-shake{20%,60%{transform:translateX(-2px)}40%,80%{transform:translateX(2px)}}' +
			'@media (prefers-reduced-motion:reduce){.' + PULSE + '{animation:none}}';
		doc.head.appendChild( style );
	}

	function pulse( node ) {
		if ( ! node ) {
			return;
		}
		injectStyle();
		node.classList.remove( PULSE );
		// Restart the animation when the same row fails twice in a row.
		void node.offsetWidth;
		node.classList.add( PULSE );
		clearTimeout( node._xtfwPulse );
		node._xtfwPulse = setTimeout( function () {
			node.classList.remove( PULSE );
		}, PULSE_MS );
	}

	function focusIn( node ) {
		if ( ! node ) {
			return;
		}
		var control = node.matches && node.matches( 'input,select,textarea,button' ) ? node :
			node.querySelector( 'input:not([type=hidden]):not([disabled]),select:not([disabled]),textarea:not([disabled]),button:not([disabled]),[tabindex]:not([tabindex="-1"])' );
		if ( control && control.focus ) {
			try {
				control.focus( { preventScroll: true } );
			} catch ( e ) {
				control.focus();
			}
		}
	}

	/**
	 * Scroll a row into view below the fixed bars (or inside its scrolling container, such as
	 * Quick View), focus it and pulse it.
	 *
	 * @param {Element} node Row.
	 * @param {Object}  opts { offset, focus, pulse }.
	 */
	function reveal( node, opts ) {
		node = el( node );
		opts = opts || {};
		if ( ! node ) {
			return;
		}
		var behavior = reducedMotion() ? 'auto' : 'smooth';
		var box = scrollParent( node );
		var rect = node.getBoundingClientRect();

		if ( box ) {
			var boxRect = box.getBoundingClientRect();
			box.scrollTo( { top: scrollTarget( rect.top - boxRect.top, box.scrollTop, 0, opts.offset ), behavior: behavior } );
		} else {
			var y = win.pageYOffset || win.document.documentElement.scrollTop || 0;
			win.scrollTo( { top: scrollTarget( rect.top, y, topOffset(), opts.offset ), behavior: behavior } );
		}
		if ( opts.focus !== false ) {
			focusIn( node );
		}
		if ( opts.pulse !== false ) {
			pulse( node );
		}
	}

	function inputs( row ) {
		return row.querySelectorAll( 'input,select,textarea' );
	}

	function rowFilled( row ) {
		var list = inputs( row );
		var first = list[ 0 ];
		if ( ! first ) {
			return true;
		}
		if ( first.type === 'checkbox' || first.type === 'radio' ) {
			for ( var i = 0; i < list.length; i++ ) {
				if ( ( list[ i ].type === 'checkbox' || list[ i ].type === 'radio' ) && list[ i ].checked ) {
					return true;
				}
			}
			return false;
		}
		return first.value !== '';
	}

	var REQUIRED = [
		'.wc-pao-required-addon',
		'.required-product-addon',
		'.ppom-field-wrapper .show_required',
		'.gfield_contains_required',
		'[data-xt-required]'
	];

	function requiredRows( form ) {
		var rows = [];
		var seen = [];
		var push = function ( node ) {
			if ( node && seen.indexOf( node ) === -1 ) {
				seen.push( node );
				rows.push( node );
			}
		};
		REQUIRED.forEach( function ( sel ) {
			var found = form.querySelectorAll( sel );
			for ( var i = 0; i < found.length; i++ ) {
				var node = found[ i ];
				if ( sel === '.ppom-field-wrapper .show_required' ) {
					node = node.closest( '.form-group' );
				}
				push( node );
			}
		} );
		// TM Extra Product Options.
		var tm = form.querySelectorAll( '.tm-has-required + div.tm-extra-product-options-container' );
		for ( var t = 0; t < tm.length; t++ ) {
			if ( ! tm[ t ].closest( '.tc-hidden' ) ) {
				push( tm[ t ] );
			}
		}
		return rows;
	}

	function checkQuantities( form ) {
		var errors = 0;
		var grouped = form.classList.contains( 'grouped_form' );
		var qty = [].filter.call( form.querySelectorAll( '.quantity input.qty' ), isShown );
		var empty = 0;

		qty.forEach( function ( input ) {
			input.classList.remove( ERROR );
			var value = input.value !== '' ? parseInt( input.value, 10 ) : 0;
			var min = input.hasAttribute( 'min' ) ? parseInt( input.getAttribute( 'min' ), 10 ) : 1;
			if ( value <= 0 ) {
				empty++;
			}
			if ( ! grouped && ( value < min || value <= 0 ) ) {
				input.classList.add( ERROR );
				errors++;
			}
		} );

		// Grouped products allow empty rows, but at least one needs a quantity.
		if ( grouped && qty.length && empty === qty.length ) {
			qty.forEach( function ( input ) {
				input.classList.add( ERROR );
			} );
			errors++;
		}
		return errors;
	}

	/**
	 * Check a product form.
	 *
	 * @param {HTMLFormElement|jQuery} form Form.
	 * @param {Object} opts { scroll = true, focus = true, pulse = true, offset = 0, trigger, silent }.
	 *                      `silent: true` checks without marking, scrolling or asking plugins.
	 * @return {{ok: boolean, first: (Element|null), errors: number}} Result.
	 */
	function validate( form, opts ) {
		form = el( form );
		opts = opts || {};
		if ( ! form ) {
			return { ok: true, first: null, errors: 0 };
		}

		var errors = opts.silent ? 0 : checkQuantities( form );

		requiredRows( form ).forEach( function ( row ) {
			if ( ! opts.silent ) {
				row.classList.remove( ERROR );
			}
			if ( isShown( row ) && ! rowFilled( row ) ) {
				errors++;
				if ( ! opts.silent ) {
					row.classList.add( ERROR );
				}
			}
		} );

		// Plugins with checks beyond "is it filled" answer here (3.0.0.44); false = error.
		var $ = win.jQuery;
		if ( ! opts.silent && $ ) {
			var trigger = opts.trigger ? $( el( opts.trigger ) ) : $( form ).find( '.single_add_to_cart_button' ).first();
			if ( false === $( win.document.body ).triggerHandler( 'xt_atc_validate', [ $( form ), trigger ] ) ) {
				errors++;
			}
		}

		var first = null;
		if ( errors > 0 && ! opts.silent ) {
			first = [].filter.call( form.querySelectorAll( '.' + ERROR ), isShown )[ 0 ] || form.querySelector( '.' + ERROR );
			if ( first && opts.scroll !== false ) {
				reveal( first, opts );
			}
		}

		return { ok: errors === 0, first: first, errors: errors };
	}

	function emit( form, name, key, detail ) {
		form = el( form );
		if ( ! form ) {
			return;
		}
		detail = detail || {};
		if ( store ) {
			var saved = store.get( form ) || {};
			saved[ key ] = detail;
			store.set( form, saved );
		}
		var evt;
		if ( typeof win.CustomEvent === 'function' ) {
			evt = new win.CustomEvent( name, { bubbles: true, detail: detail } );
		} else {
			evt = win.document.createEvent( 'CustomEvent' );
			evt.initCustomEvent( name, true, false, detail );
		}
		form.dispatchEvent( evt );
	}

	return {
		validate: validate,
		reveal: reveal,
		topOffset: topOffset,
		scrollTarget: scrollTarget,

		/**
		 * @param {Element} form   Form.
		 * @param {Object}  detail { unit, total, html, options: [ { label, price, html } ] }.
		 */
		total: function ( form, detail ) {
			emit( form, 'xtfw_product_total', 'total', detail );
		},

		/**
		 * @param {Element} form   Form.
		 * @param {Object}  detail { missing: number }.
		 */
		state: function ( form, detail ) {
			emit( form, 'xtfw_product_form_state', 'state', detail );
		},

		last: function ( form, key ) {
			form = el( form );
			var saved = store && form ? store.get( form ) : null;
			return saved && saved[ key ] ? saved[ key ] : null;
		}
	};
} );
