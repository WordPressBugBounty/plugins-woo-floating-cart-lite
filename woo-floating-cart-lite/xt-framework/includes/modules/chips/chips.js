/**
 * XT Framework: filter chips (3.0.0.49).
 *
 *   <div class="xtfw-chips" role="group" aria-label="Kind">            data-xtfw-single: one at a time
 *     <button type="button" class="xtfw-chip" aria-pressed="true" value="">All</button>
 *     <button type="button" class="xtfw-chip" aria-pressed="false" value="talk">Talks</button>
 *     <label class="xtfw-chip"><input type="checkbox" value="music"> Music</label>
 *   </div>
 *
 * Labels with a real checkbox or radio button and links with `aria-current` work without this file.
 * It makes the buttons switch, keeps "All" (the empty value) right, and says so in one event:
 *
 *   xtfw_chips_change on the group (bubbles; detail = { values: [ 'talk' ] })
 *   xtfw.chips.values( group ) → [ 'talk' ]
 *   xtfw.chips.set( group, [ 'talk' ] )   no event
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
	var mods = ( root.xtfwModules = root.xtfwModules || {} );
	if ( ! mods.chips ) {
		mods.chips = api;
		api.start();
	}
	var attach = function () {
		var ns = ( root.xtfw = root.xtfw || {} );
		ns.chips = ns.chips || mods.chips;
	};
	attach();
	root.addEventListener( 'xtfw:ready', attach, true );
} )( typeof window !== 'undefined' ? window : null, function ( win ) {
	'use strict';

	var doc = win && win.document;
	var CHIP = 'button.xtfw-chip[aria-pressed],.xtfw-chip input';

	function each( group, call ) {
		Array.prototype.forEach.call( group.querySelectorAll( CHIP ), call );
	}

	function isOn( chip ) {
		return chip.tagName === 'INPUT'
			? chip.checked
			: chip.getAttribute( 'aria-pressed' ) === 'true';
	}

	function values( group ) {
		var out = [];
		each( group, function ( chip ) {
			if ( isOn( chip ) && chip.value !== '' ) {
				out.push( chip.value );
			}
		} );
		return out;
	}

	function set( group, list ) {
		list = list.map( String );
		each( group, function ( chip ) {
			// The empty value is "All": on when nothing else is.
			var on = chip.value === '' ? ! list.length : list.indexOf( chip.value ) > -1;
			if ( chip.tagName === 'INPUT' ) {
				chip.checked = on;
			} else {
				chip.setAttribute( 'aria-pressed', on );
			}
		} );
	}

	function change( chip ) {
		var group = chip.closest( '.xtfw-chips' );
		if ( ! group ) {
			return;
		}
		var button = chip.tagName !== 'INPUT';
		var on = button ? ! isOn( chip ) : isOn( chip );
		var list = values( group ).filter( function ( value ) {
			return value !== chip.value;
		} );
		if ( chip.value === '' || group.hasAttribute( 'data-xtfw-single' ) || chip.type === 'radio' ) {
			list = [];
		}
		if ( on && chip.value !== '' ) {
			list.push( chip.value );
		}
		set( group, list );
		group.dispatchEvent(
			new win.CustomEvent( 'xtfw_chips_change', {
				bubbles: true,
				detail: { values: values( group ) },
			} )
		);
	}

	return {
		values: values,
		set: set,
		start: function () {
			doc.addEventListener( 'click', function ( event ) {
				var chip =
					event.target.closest && event.target.closest( 'button.xtfw-chip[aria-pressed]' );
				if ( chip && ! chip.disabled && chip.getAttribute( 'aria-disabled' ) !== 'true' ) {
					change( chip );
				}
			} );
			doc.addEventListener( 'change', function ( event ) {
				if ( event.target.matches && event.target.matches( '.xtfw-chip input' ) ) {
					change( event.target );
				}
			} );
		},
	};
} );
