/**
 * XT Framework: the shared product gallery swap (3.0.0.45).
 *
 *   xtfw.gallery.show( scope, image, { source } ) → Promise
 *     image: { src, srcset, sizes, full, w, h, alt, thumb }
 *     Shows `image` as the main product image of the gallery inside `scope` (an element inside
 *     the product, the form for example; default document). Goes to slide 0, swaps the
 *     attributes the way WooCommerce does (src, srcset, sizes, alt, data-src, data-large_image*,
 *     the link, the first thumbnail), re-inits zoom; PhotoSwipe reads the new image on open.
 *     The new image is preloaded first and crossfades in (280ms, opacity only; none with
 *     prefers-reduced-motion or animation 'none').
 *   xtfw.gallery.restore( scope, source ) → Promise
 *     Drops `source` from the stack and shows what is now on top: the variation image, then
 *     the original.
 *
 * Precedence: one stack per gallery, keyed by source (`variation`, `addon:<field>`, …). The last
 * pick wins; a source picked again moves to the top.
 *
 * Adapters (in order; the nearest ancestor of scope holding a gallery wins):
 *   - WooCommerce classic gallery / Product Image Gallery block (`.woocommerce-product-gallery`);
 *   - XT Quick View slider (`.xt_wooqv-slider`).
 * Themes add theirs with `xtfw.gallery.adapters.unshift( adapter )` or the `wp.hooks` filter
 * `xtfw_gallery_adapters`. An adapter is { name, find( container ) → gallery|null, img( gallery ),
 * read( gallery ), write( gallery, image ), start( gallery ) }.
 *
 * Settings come from `window.XTFW_GALLERY` = { animation: 'fade'|'none', duration: 280 }.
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
	mods.gallery = mods.gallery || api;
	var attach = function () {
		var ns = root.xtfw = root.xtfw || {};
		if ( ! ns.gallery ) {
			ns.gallery = mods.gallery;
		}
	};
	attach();
	if ( root.addEventListener ) {
		root.addEventListener( 'xtfw:ready', attach, true );
	}
} )( typeof window !== 'undefined' ? window : null, function ( win ) {
	'use strict';

	var EASE = 'cubic-bezier(0.16, 1, 0.3, 1)';
	var stacks = typeof WeakMap === 'function' ? new WeakMap() : null;
	var ATTRS = [ 'src', 'srcset', 'sizes', 'alt', 'title', 'data-src', 'data-caption', 'data-large_image', 'data-large_image_width', 'data-large_image_height', 'width', 'height' ];

	function config() {
		var c = ( win && win.XTFW_GALLERY ) || {};
		return {
			animation: c.animation === 'none' ? 'none' : 'fade',
			duration: parseInt( c.duration, 10 ) >= 0 && c.duration !== undefined ? parseInt( c.duration, 10 ) : 280
		};
	}

	function reducedMotion() {
		return !! ( win && win.matchMedia && win.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}

	function node( n ) {
		return n && n.jquery ? n[ 0 ] : n;
	}

	function setAttr( img, name, value ) {
		if ( value === undefined || value === null || value === '' ) {
			img.removeAttribute( name );
		} else {
			img.setAttribute( name, String( value ) );
		}
	}

	/* ------------------------------------------------------------------ Stack */

	/**
	 * A precedence stack: entries { source, image }, newest last.
	 *
	 * @return {Object} Stack.
	 */
	function createStack() {
		var entries = [];
		return {
			push: function ( source, image ) {
				entries = entries.filter( function ( e ) {
					return e.source !== source;
				} );
				entries.push( { source: source, image: image } );
				return this.top();
			},
			remove: function ( source ) {
				entries = entries.filter( function ( e ) {
					return e.source !== source;
				} );
				return this.top();
			},
			top: function () {
				return entries.length ? entries[ entries.length - 1 ] : null;
			},
			has: function ( source ) {
				return entries.some( function ( e ) {
					return e.source === source;
				} );
			},
			size: function () {
				return entries.length;
			}
		};
	}

	/* --------------------------------------------------------------- Adapters */

	var woo = {
		name: 'woocommerce',
		find: function ( rootEl ) {
			return rootEl.querySelector( '.woocommerce-product-gallery' );
		},
		wrap: function ( gallery ) {
			return gallery.querySelector( '.woocommerce-product-gallery__image, .woocommerce-product-gallery__image--placeholder' );
		},
		img: function ( gallery ) {
			var wrap = this.wrap( gallery );
			return wrap ? wrap.querySelector( 'img' ) : null;
		},
		read: function ( gallery ) {
			var img = this.img( gallery );
			var wrap = this.wrap( gallery );
			var link = wrap ? wrap.querySelector( 'a' ) : null;
			// WooCommerce keeps the untouched values as data-o_* once a variation swapped them.
			var o = function ( name ) {
				var v = img.getAttribute( 'data-o_' + name );
				return v !== null ? v : img.getAttribute( name );
			};
			return {
				src: o( 'src' ),
				srcset: o( 'srcset' ),
				sizes: o( 'sizes' ),
				alt: o( 'alt' ),
				title: o( 'title' ),
				caption: o( 'data-caption' ),
				full: o( 'data-large_image' ) || ( link && ( link.getAttribute( 'data-o_href' ) || link.getAttribute( 'href' ) ) ),
				w: o( 'data-large_image_width' ),
				h: o( 'data-large_image_height' ),
				thumb: wrap ? ( wrap.getAttribute( 'data-o_data-thumb' ) || wrap.getAttribute( 'data-thumb' ) ) : null
			};
		},
		write: function ( gallery, image ) {
			var img = this.img( gallery );
			var wrap = this.wrap( gallery );
			setAttr( img, 'src', image.src );
			setAttr( img, 'srcset', image.srcset );
			setAttr( img, 'sizes', image.sizes );
			setAttr( img, 'alt', image.alt );
			setAttr( img, 'title', image.title );
			setAttr( img, 'data-src', image.full || image.src );
			setAttr( img, 'data-caption', image.caption );
			setAttr( img, 'data-large_image', image.full || image.src );
			setAttr( img, 'data-large_image_width', image.w );
			setAttr( img, 'data-large_image_height', image.h );
			if ( wrap ) {
				var link = wrap.querySelector( 'a' );
				if ( link ) {
					link.setAttribute( 'href', image.full || image.src );
				}
				if ( image.thumb ) {
					wrap.setAttribute( 'data-thumb', image.thumb );
					var thumb = gallery.querySelector( '.flex-control-nav li:first-child img' );
					if ( thumb ) {
						thumb.setAttribute( 'src', image.thumb );
					}
				}
			}
			var $ = win.jQuery;
			if ( $ ) {
				// WooCommerce re-inits jQuery zoom on this event (single-product.js).
				$( gallery ).trigger( 'woocommerce_gallery_init_zoom' );
			}
		},
		start: function ( gallery ) {
			var $ = win.jQuery;
			if ( ! $ ) {
				return;
			}
			var slider = $( gallery ).data( 'flexslider' );
			if ( slider && slider.currentSlide !== 0 && typeof $( gallery ).flexslider === 'function' ) {
				$( gallery ).flexslider( 0 );
			}
			$( gallery ).trigger( 'woocommerce_gallery_reset_slide_position' );
		}
	};

	var quickView = {
		name: 'xt-quick-view',
		find: function ( rootEl ) {
			return rootEl.querySelector( '.xt_wooqv-slider' );
		},
		item: function ( gallery ) {
			return gallery.querySelector( 'li:not(.clone)' ) || gallery.querySelector( 'li' );
		},
		img: function ( gallery ) {
			var li = this.item( gallery );
			return li ? li.querySelector( 'img' ) : null;
		},
		read: function ( gallery ) {
			var img = this.img( gallery );
			var li = this.item( gallery );
			return {
				src: img.getAttribute( 'src' ),
				srcset: img.getAttribute( 'srcset' ),
				sizes: img.getAttribute( 'sizes' ),
				alt: img.getAttribute( 'alt' ),
				w: img.getAttribute( 'width' ),
				h: img.getAttribute( 'height' ),
				thumb: li ? li.getAttribute( 'data-thumb' ) : null
			};
		},
		write: function ( gallery, image ) {
			var img = this.img( gallery );
			setAttr( img, 'src', image.src );
			setAttr( img, 'srcset', image.srcset );
			setAttr( img, 'sizes', image.sizes );
			setAttr( img, 'alt', image.alt );
			var li = this.item( gallery );
			if ( li && image.thumb ) {
				li.setAttribute( 'data-thumb', image.thumb );
			}
		},
		start: function ( gallery ) {
			var $ = win.jQuery;
			var slider = $ ? $( gallery ).data( 'lightSlider' ) : null;
			if ( slider && typeof slider.goToSlide === 'function' ) {
				slider.goToSlide( 0 );
			}
		}
	};

	var adapters = [ woo, quickView ];

	function list() {
		var hooks = win && win.wp && win.wp.hooks;
		return hooks && typeof hooks.applyFilters === 'function' ? hooks.applyFilters( 'xtfw_gallery_adapters', adapters.slice() ) : adapters;
	}

	/**
	 * The gallery nearest to scope: walk up from scope and ask each adapter inside each
	 * ancestor, so a form in Quick View finds the Quick View slider, not the page's gallery.
	 */
	function resolve( scope ) {
		var all = list();
		var doc = win.document;
		var at = node( scope ) || doc;
		while ( at ) {
			if ( at.querySelector ) {
				for ( var i = 0; i < all.length; i++ ) {
					var gallery = all[ i ].find( at );
					if ( gallery && all[ i ].img( gallery ) ) {
						return { adapter: all[ i ], gallery: gallery };
					}
				}
			}
			if ( at === doc ) {
				break;
			}
			at = at.parentElement || doc;
		}
		return null;
	}

	/* ------------------------------------------------------------ Transition */

	function preload( image ) {
		return new Promise( function ( done ) {
			if ( ! image || ! image.src || typeof win.Image !== 'function' ) {
				done();
				return;
			}
			var probe = new win.Image();
			if ( image.sizes ) {
				probe.sizes = image.sizes;
			}
			if ( image.srcset ) {
				probe.srcset = image.srcset;
			}
			probe.src = image.src;
			var finish = function () {
				done();
			};
			if ( typeof probe.decode === 'function' ) {
				probe.decode().then( finish, finish );
			} else {
				probe.onload = finish;
				probe.onerror = finish;
			}
		} );
	}

	function same( a, b ) {
		return !! a && !! b && a.src === b.src && ( a.srcset || '' ) === ( b.srcset || '' );
	}

	/**
	 * Swap with a crossfade: a clone of the old image sits over the new one and fades out.
	 * Opacity only, so nothing moves and there is never a blank frame.
	 */
	function swap( state, image ) {
		var adapter = state.adapter;
		var gallery = state.gallery;
		var token = ( gallery._xtfwToken = ( gallery._xtfwToken || 0 ) + 1 );
		var cfg = config();

		return preload( image ).then( function () {
			if ( token !== gallery._xtfwToken ) {
				return; // A newer pick took over.
			}
			var img = adapter.img( gallery );
			adapter.start( gallery );

			var animate = cfg.animation !== 'none' && cfg.duration > 0 && ! reducedMotion() && img.getClientRects().length > 0;
			var clone = null;

			// Drop any clone still fading from the previous pick.
			var holder = img.parentNode;
			var stale = holder.querySelectorAll( '.xtfw-gallery-fade' );
			for ( var i = 0; i < stale.length; i++ ) {
				stale[ i ].parentNode.removeChild( stale[ i ] );
			}

			if ( animate ) {
				clone = img.cloneNode( false );
				clone.className = ( clone.className ? clone.className + ' ' : '' ) + 'xtfw-gallery-fade';
				clone.removeAttribute( 'id' );
				clone.setAttribute( 'aria-hidden', 'true' );
				clone.setAttribute( 'alt', '' );
				var s = clone.style;
				s.position = 'absolute';
				s.left = img.offsetLeft + 'px';
				s.top = img.offsetTop + 'px';
				s.width = img.offsetWidth + 'px';
				s.height = img.offsetHeight + 'px';
				s.margin = '0';
				s.maxWidth = 'none';
				s.pointerEvents = 'none';
				s.zIndex = '1';
				s.transition = 'opacity ' + cfg.duration + 'ms ' + EASE;
				s.opacity = '1';
				if ( win.getComputedStyle( holder ).position === 'static' ) {
					holder.style.position = 'relative';
				}
				holder.insertBefore( clone, img.nextSibling );
			}

			adapter.write( gallery, image );

			if ( clone ) {
				// Next frame: fade the old picture away over the new one.
				var raf = win.requestAnimationFrame || function ( cb ) {
					return setTimeout( cb, 16 );
				};
				raf( function () {
					raf( function () {
						clone.style.opacity = '0';
					} );
				} );
				setTimeout( function () {
					if ( clone.parentNode ) {
						clone.parentNode.removeChild( clone );
					}
				}, cfg.duration + 60 );
			}

			try {
				gallery.dispatchEvent( new win.CustomEvent( 'xtfw_gallery_changed', { bubbles: true, detail: { image: image, source: state.source } } ) );
			} catch ( e ) {}
		} );
	}

	function stateFor( scope ) {
		var found = resolve( scope );
		if ( ! found ) {
			return null;
		}
		var data = stacks ? stacks.get( found.gallery ) : found.gallery._xtfwGallery;
		if ( ! data ) {
			data = { stack: createStack(), original: found.adapter.read( found.gallery ) };
			if ( stacks ) {
				stacks.set( found.gallery, data );
			} else {
				found.gallery._xtfwGallery = data;
			}
		}
		found.data = data;
		return found;
	}

	function normalise( image ) {
		if ( typeof image === 'string' ) {
			return { src: image };
		}
		return image || {};
	}

	/**
	 * Show an image for a source.
	 *
	 * @param {Element|jQuery|null} scope  Somewhere inside the product (null: the page's gallery).
	 * @param {Object|string}       image  { src, srcset, sizes, full, w, h, alt, thumb } or a URL.
	 * @param {Object}              opts   { source = 'default' }.
	 * @return {Promise} Resolves once the swap is done (or skipped).
	 */
	function show( scope, image, opts ) {
		var state = stateFor( scope );
		image = normalise( image );
		if ( ! state || ! image.src ) {
			return Promise.resolve( false );
		}
		var source = ( opts && opts.source ) || 'default';
		var current = state.data.stack.top();
		state.data.stack.push( source, image );
		state.source = source;
		if ( current && same( current.image, image ) ) {
			return Promise.resolve( true );
		}
		return swap( state, image ).then( function () {
			return true;
		} );
	}

	/**
	 * Drop a source and show what is left on top (or the original image).
	 *
	 * @param {Element|jQuery|null} scope  Somewhere inside the product.
	 * @param {string}              source Source.
	 * @return {Promise} Resolves once done.
	 */
	function restore( scope, source ) {
		var state = stateFor( scope );
		if ( ! state ) {
			return Promise.resolve( false );
		}
		source = source || 'default';
		var before = state.data.stack.top();
		if ( ! state.data.stack.has( source ) ) {
			return Promise.resolve( false );
		}
		var top = state.data.stack.remove( source );
		var image = top ? top.image : state.data.original;
		state.source = top ? top.source : null;
		if ( before && same( before.image, image ) ) {
			return Promise.resolve( true );
		}
		return swap( state, image ).then( function () {
			return true;
		} );
	}

	return {
		show: show,
		restore: restore,
		adapters: adapters,
		createStack: createStack,
		/** The source on top for the gallery inside scope, or null. */
		current: function ( scope ) {
			var state = stateFor( scope );
			var top = state ? state.data.stack.top() : null;
			return top ? top.source : null;
		}
	};
} );
