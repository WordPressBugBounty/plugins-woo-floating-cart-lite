(function( $, window ) {
	'use strict';

	window.XT_WOOFC = window.XT_WOOFC || {};

	$.fn.mutated = function(cb, e) {
		e = e || { subtree:true, childList:true, characterData:true };
		$(this).each(function() {
			function callback(changes) { cb.call(node, changes, this); }
			let node = this;
			(new MutationObserver(callback)).observe(node, e);
		});
	};

	//jQuery Cache
	const $$ = (() => {
		let cache = {};
		return ((selector) => {
			if(selector === 'flush') {
				cache = {};
				return true;
			}
			return cache[selector] || ( cache[selector] = $(selector) );
		});
	})();

	const lang = (key) => {
		return XT_WOOFC.lang[key] ? XT_WOOFC.lang[key] : null;
	};

	const option = (key) => {
		return XT_WOOFC[key] ? XT_WOOFC[key] : null;
	};

	const optionIs = (key, value) => {
		return (option(key) === value);
	};

	const optionEnabled = (key) => {
		return (option(key) === "1");
	};

	// Respect prefers-reduced-motion: states change without movement.
	const reducedMotionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

	const reduceMotion = () => {
		return !!(reducedMotionQuery && reducedMotionQuery.matches);
	};

	const motionDuration = (duration) => {
		return reduceMotion() ? 0 : duration;
	};

	const cart = {

		el: {
			singleAddToCartBtn: 'form .single_add_to_cart_button, .letiations .single_add_to_cart_button',
			wooPageNotices: '.woocommerce-notices-wrapper',
			wooNotices: '.xt_woofc-wc-notices',
			notice: '.xt_woofc-notice',
			container: '.xt_woofc',
			inner: '.xt_woofc-inner',
			wrapper: '.xt_woofc-wrapper',
			header: '.xt_woofc-header',
			title: '.xt_woofc-title',
			body: '.xt_woofc-body',
			bodyHeader: '.xt_woofc-body-header',
			bodyFooter: '.xt_woofc-body-footer',
			listWrap: '.xt_woofc-list-wrap',
			list: 'ul.xt_woofc-list',
			trigger: '.xt_woofc-trigger',
			counter: '.xt_woofc-count',
			checkoutButton: '.xt_woofc-checkout',
		},
		cartNoticeTimeoutId: null,
		undoTimeoutId: null,
		lastRemovedKey: null,
		winWidth: null,
		cartWidth: null,
		isLoading: false,
		isActive: false,
		isEmpty: true,
		isTransitioning: false,
		isReady: false,
		ajaxInit: false,
		animationType: null,
		triggerEvent: null,
		hoverdelay: null,
		viewMode: 'desktop',
		triggers: [],
		hooks: {},
		keepNoticeTypes: ['remove', 'restore'],
		fragmentTypes: ['refresh'],
		refreshTypes: ['restore'],

		/**
		 * Extension points: an add-on script registers callbacks before the page is ready.
		 * runHook calls them in order; filterHook passes a value through them.
		 */
		addHook(name, callback) {

			(cart.hooks[name] = cart.hooks[name] || []).push(callback);
		},

		runHook(name, ...args) {

			(cart.hooks[name] || []).forEach((callback) => callback(...args));
		},

		filterHook(name, value, ...args) {

			return (cart.hooks[name] || []).reduce((current, callback) => callback(current, ...args), value);
		},

		init() {

			cart.initVars();
			cart.updateDynamicVars();
			cart.setTriggers();
			cart.removeUnwantedAjaxRequests();
			cart.initEvents();
			cart.resize();
			cart.setTriggerDefaultText();
			cart.refreshCartCountSize();
			cart.removeUnwantedElements();
			cart.refreshCartVisibility();
			cart.initMutationObserver();

			cart.runHook('init');

			if(cart.ajaxInit) {

				cart.refreshCart(() => {

					cart.cartReady();
				});

			}else{

				cart.cartReady();
			}
		},

		initVars() {

			cart.ajaxInit = $$(cart.el.container).attr('data-ajax-init') === '1' || optionEnabled('is_customize_preview');
		},

		updateDynamicVars() {

			cart.animationType = $$(cart.el.container).attr('data-animation');
			cart.triggerEvent = $$(cart.el.container).attr('data-trigger-event');
			cart.hoverdelay = $$(cart.el.container).attr('data-hoverdelay') ? $$(cart.el.container).attr('data-hoverdelay') : 0;

			cart.runHook('updateDynamicVars');
		},

		flushCache() {

			$$('flush');

			cart.updateDynamicVars();
		},

		setTriggers() {

			cart.triggers = [cart.el.trigger];

			let triggers = option('trigger_selectors');

			if(triggers && triggers.length) {
				triggers.forEach((item) => {

					if(item.selector !== '') {
						cart.triggers.push(item.selector);
					}
				});
			}
		},

		bindTriggers() {

			// Namespaced, so the triggers can be bound again when the settings change in the preview.
			$(document.body).off('click.xtWoofcTrigger');

			if(cart.boundTriggers) {
				$(cart.boundTriggers.join(',')).off('.xtWoofcTrigger');
			}

			cart.boundTriggers = cart.triggers.slice();

			cart.triggers.forEach((trigger, i) => {

				$(document.body).on('click.xtWoofcTrigger', trigger, (evt) => {
					if($(cart.el.container).is(':visible')) {
						evt.preventDefault();
						evt.stopPropagation();
						cart.toggleCart();
					}
				});

				if($(trigger).hasClass('xt_woofc-trigger') && cart.triggerEvent === 'mouseenter' && !XT.isTouchDevice()) {

					let mouseEnterTimer;
					$(trigger).on('mouseenter.xtWoofcTrigger', (evt) => {

						mouseEnterTimer = setTimeout(() => {

							if(!cart.isActive) {
								evt.preventDefault();
								cart.toggleCart();
							}

						}, cart.hoverdelay);

					}).on('mouseleave.xtWoofcTrigger', () => {

						clearTimeout(mouseEnterTimer);
					});

				}
			});
		},

		/**
		 * "Theme cart opens Floating Cart" (on or off): the preview sets the draft in place on the cart
		 * (`data-xtfw-theme-cart-opens-cart`), so it is read on each click.
		 *
		 * @return {boolean}
		 */
		themeCartOpens() {

			const container = document.getElementById('xt_woofc');
			const draft = container ? container.getAttribute('data-xtfw-theme-cart-opens-cart') : null;

			return draft !== null ? draft === '1' : optionEnabled('theme_cart_opens_cart');
		},

		/**
		 * The theme's own cart (WooCommerce's Mini-Cart button, a classic theme's header cart link) opens this
		 * cart instead of the theme's drawer or the cart page, while the cart is on the page. Capture phase, so
		 * it runs before the Mini-Cart's own click handler. Any theme: the selectors come from the server
		 * (`xt_woofc_theme_cart_selectors`). The Mini-Cart's count and total refresh after changes made here.
		 */
		bindThemeCart() {

			const selectors = option('theme_cart_selectors');

			if(cart.themeCartBound || !selectors) {
				return;
			}

			cart.themeCartBound = true;

			document.addEventListener('click', (evt) => {

				const link = evt.target && evt.target.closest ? evt.target.closest(selectors) : null;
				const container = document.getElementById('xt_woofc');

				if(!link || !container || link.closest(cart.filterHook('ownCartLinks', '#xt_woofc')) || !cart.themeCartOpens() || !$(container).is(':visible')) {
					return;
				}

				evt.preventDefault();
				evt.stopPropagation();
				cart.toggleCart();

			}, true);

			$(document.body).on('xt_woofc_request_done.xtWoofcThemeCart', () => {

				if(document.querySelector('.wc-block-mini-cart')) {
					document.body.dispatchEvent(new CustomEvent('wc-blocks_removed_from_cart', {bubbles: true}));
				}
			});
		},

		/**
		 * Set up again what is bound or read when the page loads, after part of the cart or its settings
		 * changed in place (the settings app's live preview). Safe to call any number of times.
		 *
		 * @param {string} part Preview part that changed.
		 */
		reinit(part) {

			if(!$$(cart.el.container).length) {
				return;
			}

			cart.flushCache();
			cart.setTriggers();
			cart.bindTriggers();
			cart.removeUnwantedAjaxRequests();

			cart.runHook('reinit', part);

			$(document.body).trigger('xt_woofc_reinit', [part]);
		},

		removeUnwantedAjaxRequests() {

			cart.runHook('removeUnwantedAjaxRequests');

		},

		isSetDemoAction() {

			let params = new URLSearchParams(window.location.search);
			return params.get('action') === 'xt_set_demo';
		},

		initEvents() {

			if (cart.isSetDemoAction() && sessionStorage.getItem('wc_cart_created') !== null) {
				sessionStorage.removeItem('wc_cart_created');
				location.reload();
				return;
			}

			$( window ).on( "beforeunload", () => {

				if (cart.isSetDemoAction()) {
					sessionStorage.removeItem('wc_cart_created');
				}
			});

			// Bound on every page, with or without the cart
			$(window).on('resize', () => {

				window.requestAnimationFrame(cart.resize);
			});

			if(!$$(cart.el.container).length) {
				return;
			}

			// Make sure to burst the cache and refresh the cart after a browser back button event
			$(window).on('pageshow', () => {

				if(!cart.isReady) {
					cart.refreshCart(() => {

						cart.cartReady();
					});
				}

			});

			$(document.body).on('xt_atc_adding_to_cart', () => {

				$$(cart.el.container).removeClass('xt_woofc-empty');
				cart.maybeShowNotice();
			});

			$(document.body).on('pointerdown', cart.el.notice, (evt) => {

				if($(evt.currentTarget).find('a').length === 0) {
					cart.hideNotice();
				}
			});

			// Update Cart List Obj
			$(document.body).on('wc_fragments_refreshed wc_fragments_loaded', () => {

				cart.onFragmentsRefreshed();
			});

			//open/close cart
			cart.bindTriggers();
			cart.bindThemeCart();

			//close cart when clicking on the .xt_woofc::before (bg layer)
			$$(cart.el.container).on('pointerdown', (evt) => {
				if( evt.target === evt.currentTarget ) {
					cart.toggleCart(false);
				}
			});

			//delete an item from the cart
			$$(cart.el.body).on('pointerdown', '.xt_woofc-delete-item', (evt) => {
				evt.preventDefault();

				// Simulate native cart remove to keep analytics / tracking plugins working as they should
				let $quantityInput = $(evt.currentTarget).closest('li').find('.xt_woofc-quantity-row input');
				let quantity = $quantityInput.length ? $quantityInput.val() : 0;

				let $clone = $(evt.currentTarget).clone().addClass('remove').removeClass('xt_woofc-delete-item').hide();
				$(evt.currentTarget).parent().append($clone);

				let $wrap = $clone.wrap('<span class="mini_cart_item"></span>').parent();
				$wrap.hide().append('<span class="quantity">'+quantity+'></span>');

				$clone.trigger('click');

				let key = $(evt.target).parents('.xt_woofc-product').data('key');
				cart.removeProduct(key);
			});

			//update item quantity

			$( document ).on('keyup', '.xt_woofc-quantity-row input', (evt) => {

				let $target = $(evt.currentTarget);
				cart.updateQuantityInputWidth($target);
			});

			$( document ).on('change', '.xt_woofc-quantity-row input', (evt) => {

				evt.preventDefault();

				let $target = $(evt.currentTarget);

				let $parent = $target.parent();
				let min = parseFloat( $target.attr( 'min' ) );
				let max	= parseFloat( $target.attr( 'max' ) );

				if ( min && min > 0 && parseFloat( $target.val() ) < min ) {

					$target.val( min );
					cart.setNotice(lang('min_qty_required'), 'error', $parent);
					return;

				}else if ( max && max > 0 && parseFloat( $target.val() ) > max ) {

					$target.val( max );
					cart.setNotice(lang('max_stock_reached'), 'error', $parent);
					return;

				}

				let product = $target.closest('.xt_woofc-product');
				let qty = $target.val();
				let key = product.data('key');

				cart.updateQuantityInputWidth($target);
				cart.updateProduct(key, qty);
			});

			let quantityChangeTimeout;
			$( document ).on( 'pointerdown', '.xt_woofc-quantity-col-minus, .xt_woofc-quantity-col-plus', (evt) => {

				evt.preventDefault();

				if(quantityChangeTimeout) {
					clearTimeout(quantityChangeTimeout);
				}

				let $target = $(evt.currentTarget);

				// Get values

				let $parent 	= $target.closest( '.xt_woofc-quantity-row' ),
					$qty_input	= $parent.find( 'input' ),
					currentVal	= parseFloat( $qty_input.val() ),
					max			= parseFloat( $qty_input.attr( 'max' ) ),
					min			= parseFloat( $qty_input.attr( 'min' ) ),
					step		= $qty_input.attr( 'step' ),
					newQty		= currentVal;

				// Format values
				if ( ! currentVal || isNaN(currentVal)) {
					currentVal = 0;
				}
				if (isNaN(max)) {
					max = 0;
				}
				if (isNaN(min)) {
					min = 0;
				}
				if ( step === 'any' || step === '' || step === undefined || isNaN(step) ) {
					step = 1;
				}

				// Change the value
				if ( $target.is( '.xt_woofc-quantity-col-plus' ) ) {

					if ( max && ( max === currentVal || currentVal > max ) ) {
						cart.setNotice(lang('max_stock_reached'), 'error', $parent);
						return;
					} else {
						newQty = ( currentVal + parseFloat( step ) );
					}

				} else {

					if ( min && ( min === currentVal || currentVal < min ) ) {
						cart.setNotice(lang('min_qty_required'), 'error', $parent);
						return;
					} else if ( currentVal > 0 ) {
						newQty = ( currentVal - parseFloat( step ) );
					}

				}

				// Trigger change event

				let product = $qty_input.closest('.xt_woofc-product');
				let key = product.data('key');

				if(currentVal !== newQty) {

					$qty_input.val(newQty);

					// throttle update
					quantityChangeTimeout = setTimeout(() => {

						// Update product quantity
						cart.updateProduct(key, newQty);

					}, 500);
				}
			});

			//reinsert item deleted from the cart
			$(document.body).on('pointerdown', '.xt_woofc-undo', (evt) => {

				if(cart.undoTimeoutId) {
					clearInterval(cart.undoTimeoutId);
				}
				evt.preventDefault();

				cart.hideNotice(true);
				cart.showLoading(true);

				let timeout = 0;
				let key = cart.lastRemovedKey;

				let product = $$(cart.el.list).find('.xt_woofc-deleted');
				let lastProduct = product.last();

				const onAnimationEnd = (el) => {

					el.removeClass('xt_woofc-deleted xt_woofc-undo-deleted').removeAttr('style');
					cart.refreshCartVisibility();
				};

				const onLastAnimationEnd = () => {

					cart.autoHeight();

					cart.undoProductRemove(key, () => {
						$( document.body ).trigger( 'xt_woofc_undo_product_remove', [ key ] );
					});
				};

				$$(cart.el.container).removeClass('xt_woofc-empty');

				cart.animationEnd(lastProduct, true, onLastAnimationEnd);

				product.each(function() {

					let $this = $(this);

					cart.animationEnd($this, true, onAnimationEnd);

					setTimeout(() => {

						$this.addClass('xt_woofc-undo-deleted');

					}, timeout);

					timeout = timeout + 270;

				});

				$$(cart.el.list).find('.xt_woofc-deleting-last').removeClass('xt_woofc-deleting-last');

			});

			$(document).on('wc_update_cart', () => {

				cart.refreshCart();
			});

			$(document.body).on('xtfw_customizer_xt_woofc_changed', (e, setting_id, setting_value) => {

				if(XT_WOOFC.hasOwnProperty(setting_id)) {
					XT_WOOFC[setting_id] = setting_value;
				}

				cart.onFragmentsRefreshed();
			});

			$(document.body).on('xtfw_customizer_saved', () => {
				cart.refreshCart();
			});

			$(document).on('click', cart.el.checkoutButton, (evt) => {

				if(cart.isLoading) {
					evt.preventDefault();
					evt.stopPropagation();
					return;
				}

				if(cart.filterHook('checkoutClick', false, evt)) {
					return;
				}

				cart.checkoutButtonProcessing();
				cart.updateCartButtonLabel('wait');

			});

			cart.runHook('initEvents');

		},

		showLoading(hideContent = false) {

			if(cart.isLoading) {
				return;
			}

			cart.isLoading = true;
			$$('html').removeClass('xt_woofc-stoploading').addClass('xt_woofc-loading');

			if(hideContent) {
				$$('html').addClass('xt_woofc-loading-hide-content');
			}
		},

		hideLoading() {

			if(!cart.isLoading) {
				return;
			}

			let loadingTimout = $$(cart.el.container).attr('data-loadingtimeout') ? parseInt($$(cart.el.container).attr('data-loadingtimeout')) : 0;

			setTimeout(() => {

				$$('html').removeClass('xt_woofc-loading-hide-content');
				$$('html').addClass('xt_woofc-stoploading');

				setTimeout(() => {
					$$('html').removeClass('xt_woofc-stoploading xt_woofc-loading');
					cart.isLoading = false;
				}, 310);

			}, cart.isActive ? loadingTimout + 100 : 0);
		},

		enableBodyScroll($el) {

			bodyScrollLock.enableBodyScroll($el.get(0));
		},

		disableBodyScroll($el) {

			bodyScrollLock.disableBodyScroll($el.get(0));
		},

		digitsCount(n) {

			let count = 0;
			if (n >= 1) ++count;

			while (n / 10 >= 1) {
				n /= 10;
				++count;
			}
			return count;
		},

		updateQuantityInputWidth(input) {

			let qty = $(input).val();
			let digits = cart.digitsCount(qty);
			let width = 25 * (digits / 2) + 'px';
			if(digits < 2) {
				width = 25;
			}
			$( input ).css('width', width);
		},

		autoHeight() {

			if(cart.filterHook('autoHeight', false)) {
				return;
			}

			$$(cart.el.inner).css('height', '');

		},

		resize() {

			let layouts = option('layouts');

			cart.winWidth = $(window).width();

			if(cart.winWidth <= layouts.S) {

				cart.viewMode = 'mobile';

				$('body').removeClass('xt_woofc-is-desktop xt_woofc-is-tablet').addClass('xt_woofc-is-mobile');

			}else if(cart.winWidth <= layouts.M) {

				cart.viewMode = 'tablet';

				$('body').removeClass('xt_woofc-is-desktop xt_woofc-is-mobile').addClass('xt_woofc-is-tablet');

			}else{

				cart.viewMode = 'desktop';

				$('body').removeClass('xt_woofc-is-mobile xt_woofc-is-tablet').addClass('xt_woofc-is-desktop');

			}

			if($$(cart.el.container).length) {

				cart.cartWidth = $$(cart.el.inner).width();

				if (cart.cartWidth <= layouts.XS) {

					$$(cart.el.container).addClass('xt_woofc-narrow-cart xt-framework-notice-narrow');

				} else {

					$$(cart.el.container).removeClass('xt_woofc-narrow-cart xt-framework-notice-narrow');
				}
			}

			$(document.body).trigger('xt_woofc_resize', [cart.viewMode]);

			cart.runHook('resize');

			setTimeout(() => {
				cart.refreshCartVisibility();
			}, 10)

		},

		initMutationObserver() {

			if(cart.isReady) {
				return false;
			}

			$('body').mutated((changes) => {

				if(cart.isReady) {
					return false;
				}

				changes.some((change) => {

					return Array.prototype.slice.call(change.addedNodes).some((item) => {

						if($(item).hasClass('add_to_cart_button') || $(item).hasClass('single_add_to_cart_button')) {

							cart.flushCache();
							cart.setTriggerDefaultText();

							return true;
						}

					});
				});
			});
		},

		setTriggerDefaultText() {

			if($$(cart.el.singleAddToCartBtn).length > 0) {

				$$(cart.el.singleAddToCartBtn).each(function() {

					$(this).data('defaultText', $(this).html().trim());

					if($(this).data('defaultText') !== '') {
						$(this).html(lang('wait'));
					}

					$(this).data('loading', true).addClass('loading');

				});
			}
		},

		resetTriggerDefaultText() {

			$$(cart.el.singleAddToCartBtn).each(function() {

				$(this).removeData('loading').removeClass('loading');

				if($(this).data('defaultText') !== '') {
					$(this).html($(this).data('defaultText'));
				}

			});
		},

		transitionEnd(el, once, callback) {

			let events = 'webkitTransitionEnd otransitionend oTransitionEnd msTransitionEnd transitionend';

			if(once) {

				el.one(events, (evt) => {

					$(this).off(events);

					evt.stopPropagation();
					callback($(this));
				});

			}else{

				el.on(events, function(evt) {

					evt.stopPropagation();
					callback($(this));
				});
			}
		},

		transitionEndClear(el) {

			el.off('webkitTransitionEnd otransitionend oTransitionEnd msTransitionEnd transitionend');
		},

		animationEnd(el, once, callback) {

			let events = 'webkitAnimationEnd oanimationend oAnimationEnd msAnimationEnd animationend';

			if(once) {

				el.one(events, function(evt) {

					$(this).off(events);

					evt.stopPropagation();
					callback($(this));
				});

			}else{

				el.on(events, function(evt) {

					evt.stopPropagation();
					callback($(this));
				});
			}
		},

		toggleCart(flag = null) {

			if(cart.isTransitioning || cart.isLoading) {
				return false;
			}

			cart.isTransitioning = true;

			let action;

			if(flag) {
				action = flag ? 'open' : 'close';
			}else{
				action = cart.isActive ? 'close' : 'open';
			}

			let toggleFinished = false;

			const onToggleEnd = () => {

				if(toggleFinished) {
					return;
				}
				toggleFinished = true;

				cart.isTransitioning = false;

				if (cart.isActive) {

					$$(cart.el.container).addClass('xt_woofc-cart-opened');
					$$(cart.el.container).removeClass('xt_woofc-cart-closed');

					// lets scripts that draw into the cart refresh
					$(document.body).trigger('wc_fragments_loaded');

					cart.hideNotice();
					cart.hideLoading();

					$(document.body).trigger('xt_woofc_on_opened');

				} else {

					cart.runHook('beforeClosed');

					$$(cart.el.container).removeClass('xt_woofc-cart-opened');
					$$(cart.el.container).addClass('xt_woofc-cart-closed');

					cart.runHook('afterClosed');

					$(document.body).trigger('xt_woofc_on_closed');

				}

				cart.refreshCartVisibility();
				cart.autoHeight();

			};

			cart.transitionEnd($$(cart.el.wrapper), true, onToggleEnd);

			if( action === 'close' && cart.isActive) {

				cart.isActive = false;

				$$(cart.el.container).removeClass('xt_woofc-cart-open');
				$$(cart.el.container).addClass('xt_woofc-cart-close');

				$(document.body).trigger('xt_woofc_on_closing');

				if(optionEnabled('body_lock_scroll')) {
					cart.enableBodyScroll($$(cart.el.body));
				}

				cart.resetUndo();
				cart.hideNotice();

				setTimeout(() => {
					$$(cart.el.body).scrollTop(0);
					//check if cart empty to hide it
					cart.refreshCartVisibility();

					cart.runHook('closing');

				}, 500);

			} else if( action === 'open' && !cart.isActive) {

				$(document.body).trigger('xt_woofc_on_opening');

				cart.isActive = true;

				$$(cart.el.container).removeClass('xt_woofc-cart-close');
				$$(cart.el.container).addClass('xt_woofc-cart-open');

				if(optionEnabled('body_lock_scroll')) {
					cart.disableBodyScroll($$(cart.el.body));
				}

				cart.runHook('opening');

				cart.autoHeight();
				cart.hideNotice();

			}

			// Without a running transition (reduced motion, or a theme that removes
			// transitions) transitionend never fires, which would leave the cart
			// stuck open or closed. Finish the toggle once the transition time is up.
			let wrapperTransitionTime = cart.transitionTime($$(cart.el.wrapper));

			if(reduceMotion() || wrapperTransitionTime === 0) {
				setTimeout(onToggleEnd, wrapperTransitionTime + 50);
			}

		},

		transitionTime(el) {

			let node = el && el.jquery ? el.get(0) : el;

			if(!node || !window.getComputedStyle) {
				return 0;
			}

			let style = window.getComputedStyle(node);

			if(!style.transitionProperty || style.transitionProperty === 'none') {
				return 0;
			}

			const toMs = (value) => (value || '0s').split(',').map((part) => {
				part = part.trim();
				let num = parseFloat(part) || 0;
				return part.slice(-2) === 'ms' ? num : num * 1000;
			});

			let durations = toMs(style.transitionDuration);
			let delays = toMs(style.transitionDelay);
			let total = 0;

			durations.forEach((duration, i) => {
				total = Math.max(total, duration + delays[i % delays.length]);
			});

			return total;
		},

		refreshNonce() {

			return $.ajax({
				url: cart.get_url('xt_woofc_refresh_nonce'),
				type: 'post',
				cache: false,
				dataType: 'json'
			}).then((response) => {

				if(!response || !response.nonce) {
					return $.Deferred().reject().promise();
				}

				XT_WOOFC.nonce = response.nonce;
				return response.nonce;
			});
		},

		nonceProtectedRequest(request, done, fail) {

			let retried = false;

			const send = () => {

				request().done(done).fail((xhr) => {

					if(!retried && xhr && xhr.status === 403) {
						retried = true;

						cart.refreshNonce().done(send).fail(() => {
							cart.setNotice(lang('request_failed'), 'error');
							fail(xhr);
						});
						return;
					}

					cart.setNotice(lang('request_failed'), 'error');
					fail(xhr);
				});
			};

			// A guest without a cart gets no key with the page: the first product starts their session, and an earlier key would be refused.
			if(option('nonce')) {
				send();
				return;
			}

			cart.refreshNonce().done(send).fail((xhr) => {
				cart.setNotice(lang('request_failed'), 'error');
				fail(xhr);
			});
		},

		request(type, args, callback) {

			$(document.body).trigger('xt_woofc_request_start', [args]);

			cart.removeAllBodyNotices();
			cart.showLoading();

			if(!cart.keepNoticeTypes.includes(type)) {
				cart.lastRemovedKey = null;
				cart.hideNotice();
			}

			if(cart.fragmentTypes.includes(type)) {

				cart.refreshFragments(type, callback);
				return false;
			}

			args = $.extend(args, {
				type: type
			});

			cart.nonceProtectedRequest(() => {

				return $.XT_Ajax_Queue({
					url: cart.get_url('xt_woofc_'+type),
					data: $.extend({}, args, {
						security: option('nonce')
					}),
					type: 'post'
				});

			}, (data) => {

				cart.flushCache();

				$(document.body).trigger('xt_woofc_request_done');

				if(cart.refreshTypes.includes(type)) {
					// The cart is drawn again by a second request, which brings no notices: a refused undo is said here.
					const refused = data?.fragments?.['.xt_woofc-notice'];
					cart.refreshCart(() => {
						if(refused && $(refused).data('type') === 'error') {
							cart.setNotice($(refused).html(), 'error');
						}
						if(callback) {
							callback();
						}
					});
				}else {
					cart.onRequestDone(data, type, callback);
				}
			}, () => {
				cart.hideLoading();
				$(document.body).trigger('xt_woofc_request_failed', [type]);
			});
		},

		refreshFragments(type, callback) {

			$.XT_Ajax_Queue({
				url: cart.get_url('get_refreshed_fragments'),
				data: {
					type: type
				},
				type: 'post'

			}).done((data) => {

				cart.onRequestDone(data, type, callback);
			});
		},

		onRequestDone(data, type, callback = null) {

			$.each( data.fragments, ( key, value ) => {

				$(key).replaceWith(value);
			});

			if (type !== 'add') {

				$(document.body).trigger('wc_fragments_refreshed');

			} else {

				cart.onFragmentsRefreshed();
			}

			cart.hideLoading();

			if(callback) {
				callback(data);
			}
		},

		onFragmentsRefreshed() {

			cart.flushCache();
			cart.removeUnwantedElements();
			cart.refreshCartCountSize();
			cart.maybeShowNotice();
			cart.refreshCartVisibility();

			if(cart.hasErrors()) {
				$( document.body ).trigger( 'xt_woofc_has_errors' );
			}

			setTimeout(() => {
				cart.autoHeight();
			}, 100);

			cart.runHook('fragmentsRefreshed');

		},

		updateProduct(key, qty, callback = null) {

			if(qty > 0) {

				cart.request('update', {

					cart_item_key: key,
					cart_item_qty: qty

				}, (data) => {

					$( document.body ).trigger( 'xt_woofc_product_update', [ key, qty ] );

					if(callback) {
						callback(data);
					}

				});

			}else{
				cart.removeProduct(key, callback);
			}
		},

		removeProduct(key, callback = null) {

			cart.showLoading(true);
			cart.lastRemovedKey = key;

			cart.request('remove', {

				cart_item_key: key

			}, () => {

				cart.resetUndo();

				let timeout = 0;
				let product = $$(cart.el.list).find('li[data-key="'+key+'"]');
				let isBundle = product.hasClass('xt_woofc-bundle');
				let isComposite = product.hasClass('xt_woofc-composite');
				let toRemove = [];
				let $prev;
				let $next;

				toRemove.push(product);

				if(isBundle || isComposite) {

					let selector = '';
					let group_id = product.data('key');

					if(isBundle) {
						selector += '.xt_woofc-bundled-item[data-group="'+group_id+'"]';
					}else{
						selector += '.xt_woofc-composite-item[data-group="'+group_id+'"]';
					}

					let groupedProducts = $($$(cart.el.list).find(selector).get().reverse());

					groupedProducts.each(function() {
						toRemove.push($(this));
					});
				}

				toRemove.reverse().forEach(($item) => {

					setTimeout(() => {

						$prev = $item.prev();
						if($prev.length && $item.is(':last-of-type')) {
							$prev.addClass('xt_woofc-deleting-last');
						}

						$next = $item.next();
						if($next.length) {
							$next.css('--xt-woofc-list-prev-item-height', $item.outerHeight(true) + 'px');
						}

						$item.addClass('xt_woofc-deleted');

					}, timeout);

					timeout = timeout + 270;

				});

				setTimeout(() => {

					cart.refreshCartVisibility();
					cart.autoHeight();

					$( document.body ).trigger( 'xt_woofc_product_removed', [ key ] );

					//wait 8sec before completely remove the item
					cart.undoTimeoutId = setTimeout(() => {

						$( document.body ).trigger( 'xt_woofc_product_dom_removed', [ key ] );

						cart.resetUndo();
						cart.hideNotice();
						$$(cart.el.list).find('.xt_woofc-deleting-last').removeClass('xt_woofc-deleting-last');

						if(callback) {
							callback();
						}

					}, 8000);

				}, timeout);
			});

		},

		hideCartTitle() {

			if(cart.noticeCollidingWithTitle()) {
				$$(cart.el.title).css({'opacity': 0.3, 'transform': 'translateX(-150%)'});

				// Measured while the cart was still growing: look again at its full size.
				setTimeout(() => {
					if(!cart.noticeCollidingWithTitle()) {
						cart.showCartTitle();
					}
				}, 700);
			}
		},

		showCartTitle() {
			$$(cart.el.title).css({'opacity': 1, 'transform': 'translateX(0)'});
		},

		noticeCollidingWithTitle() {

			// Nothing to read (the notice is empty or its type is hidden): the title keeps its place.
			if(!$(cart.el.notice).first().text().trim()) {
				return false;
			}

			let maxWidth = $(cart.el.header).width() - $(cart.el.title).outerWidth(true);
			$(cart.filterHook('headerActionsSelector', '.xt_woofc-header-action')).each(function() {

				maxWidth -= $(this).outerWidth(true);
			});

			return $(cart.el.notice).outerWidth(true) >= maxWidth;
		},

		shakeElement(elemToShake, type = null) {
			if(elemToShake && elemToShake.length) {
				const selector = 'xt_woofc-shake' + (type ? '-'+type : '');
				cart.animationEnd(elemToShake, true, () => {
					elemToShake.removeClass(selector);
				});
				elemToShake.addClass(selector);
			}
		},

		hideNotice(hideToggle = false) {

			$(document.body).trigger('xt_woofc_before_hide_notice', [hideToggle]);

			if(cart.el.noticeTimeoutId) {
				clearTimeout(cart.el.noticeTimeoutId);
			}

			$$(cart.el.notice).removeClass('xt_woofc-visible');

			cart.showCartTitle();
			cart.transitionEnd($$(cart.el.notice), true, () => {

				// A newer notice came in while the old one was leaving: keep it.
				if($$(cart.el.notice).hasClass('xt_woofc-visible')) {
					return;
				}

				$$(cart.el.notice).empty();
				$(document.body).trigger('xt_woofc_after_hide_notice', [hideToggle]);
			});
		},

		showNotice(elemToShake = null) {

			cart.transitionEndClear($$(cart.el.notice));

			$(document.body).trigger('xt_woofc_before_show_notice', [elemToShake]);

			let timeout = elemToShake ? 100 : 0;

			$$(cart.el.notice).removeClass('xt_woofc-visible');

			if(elemToShake) {

				cart.shakeElement(elemToShake);
			}

			setTimeout(() => {

				$$(cart.el.notice).addClass('xt_woofc-visible');
				cart.hideCartTitle();

				if(cart.noticeHasError()) {

					cart.shakeElement($$(cart.el.notice));

					if(elemToShake) {

						cart.shakeElement(elemToShake);
					}
				}

				if(cart.el.noticeTimeoutId) {
					clearTimeout(cart.el.noticeTimeoutId);
				}

				if($$(cart.el.notice).find('a').length === 0) {
					cart.el.noticeTimeoutId = setTimeout(() => {
						cart.hideNotice();
					}, 6000);
				}

				$(document.body).trigger('xt_woofc_after_show_notice', [elemToShake]);

			}, timeout);
		},

		maybeShowNotice() {

			if($$(cart.el.notice).length && $$(cart.el.notice).html().trim() !== '') {
				cart.showNotice();
			}
		},

		noticeHasError() {

			return $$(cart.el.notice).data('type') === 'error';
		},

		setNotice(notice, type = 'success', elemToShake = null) {

			if(!cart.isActive) {
				return;
			}

			$$(cart.el.notice).removeClass (function (index, className) {
				return (className.match (/(^|\s)xt_woofc-notice-\S+/g) || []).join(' ');
			});

			$$(cart.el.notice).data('type', type).addClass('xt_woofc-notice-'+type).html(notice);

			cart.showNotice(elemToShake);
		},

		resetUndo() {

			if(cart.undoTimeoutId) {
				clearInterval(cart.undoTimeoutId);
			}

			$$(cart.el.list).find('.xt_woofc-deleted').remove();
		},

		undoProductRemove(key, callback) {

			cart.request('restore', {

				cart_item_key: key,

			}, callback);
		},

		hasErrors() {

			return $$(cart.el.container).find('.woocommerce-error').length > 0;
		},

		getFirstError() {

			return $$(cart.el.container).find('.woocommerce-error').first();
		},

		refreshCart(callback = null) {

			cart.request('refresh', {}, () => {

				if(callback) {
					callback();
				}
			});
		},

		refreshCartVisibility() {

			if( $$(cart.el.list).find('li:not(.xt_woofc-deleted):not(.xt_woofc-no-product)').length === 0) {
				$$(cart.el.container).addClass('xt_woofc-empty');
				cart.isEmpty = true;
				$(document.body).trigger('xt_woofc_emptied');
			}else{
				$$(cart.el.container).removeClass('xt_woofc-empty');
				cart.isEmpty = false;
			}

			$(document.body).trigger('xt_woofc_refresh_visibility');

		},

		refreshCartCountSize() {

			let quantity = Number($$(cart.el.counter).find('li').eq(0).text());

			if(quantity > 999) {

				$$(cart.el.counter).removeClass('xt_woofc-count-big');
				$$(cart.el.counter).addClass('xt_woofc-count-bigger');

			}else if(quantity > 99) {

				$$(cart.el.counter).removeClass('xt_woofc-count-bigger');
				$$(cart.el.counter).addClass('xt_woofc-count-big');

			}else{

				$$(cart.el.counter).removeClass('xt_woofc-count-big');
				$$(cart.el.counter).removeClass('xt_woofc-count-bigger');
			}

			$(document.body).trigger('xt_woofc_refresh_counter_size', [quantity]);

		},

		removeUnwantedElements() {

			if($$(cart.el.body).find('.woocommerce-cart-form').length > 1) {
				$$(cart.el.body).find('.woocommerce-cart-form').each(function(i) {
					if(i > 0) {
						$(this).remove();
					}
				});
				$$(cart.el.body).find('.woocommerce-cart-form').empty();
			}

			if($$(cart.el.body).find('.woocommerce-notices-wrapper').length) {
				$$(cart.el.body).find('.woocommerce-notices-wrapper').remove();
			}

			cart.runHook('removeUnwantedElements');
		},

		scrollTo(top, instant = false) {

			if(instant) {
				$$(cart.el.body).scrollTop(top);
				return;
			}

			$$(cart.el.body).animate({scrollTop: top}, motionDuration(400));

			setTimeout(() => {
				$$(cart.el.body).animate({scrollTop: top}, motionDuration(400));
			}, 100);
		},

		scrollToTop(instant = false) {

			cart.scrollTo(0, instant);
		},

		scrollToBottom(instant = false) {

			cart.scrollTo($$(cart.el.body).get(0).scrollHeight, instant);
		},

		removeAllBodyNotices() {

			let $notices = $$(cart.el.bodyFooter).find('.woocommerce-error, .woocommerce-message');
			if($notices.length) {
				$notices.each(function() {
					$(this).slideUp("fast", function() {
						$(this).remove();
					});
				});
			}
		},

		checkoutButtonProcessing() {

			$$(cart.el.checkoutButton).addClass('xt_woofc-processing');
		},

		checkoutButtonIdle() {

			$$(cart.el.checkoutButton).removeClass('xt_woofc-processing');
		},

		resetCheckoutButtonLabel(label = null) {

			label = label ? label : 'checkout';

			label = cart.filterHook('checkoutButtonLabel', label);

			cart.checkoutButtonIdle();
			cart.updateCartButtonLabel(label);
		},

		cartReady() {

			cart.resetTriggerDefaultText();
			cart.resetCheckoutButtonLabel();

			$$(cart.el.container).addClass('xt_woofc-cart-closed');
			$('body').addClass('xt_woofc-ready');

			cart.resize();
			$(document.body).trigger('xt_woofc_ready');

			cart.isReady = true;
		},

		get_url( endpoint ) {
			return option('wc_ajax_url').toString().replace(
				'%%endpoint%%',
				endpoint
			);
		},

		updateCartButtonLabel(label_key) {

			$$(cart.el.checkoutButton).find('.xt_woofc-footer-label').text(lang(label_key));
		},

	};

	$(function() {

		cart.init();

	});

	window.xt_woofc_is_loading = () => cart.isLoading;
	window.xt_woofc_is_cart_open = () => cart.isActive;
	window.xt_woofc_is_cart_empty = () => cart.isEmpty;
	window.xt_woofc_show_loading = (...args) => cart.showLoading(...args);
	window.xt_woofc_hide_loading = () => cart.hideLoading();
	window.xt_woofc_refresh_cart = (...args) => cart.refreshCart(...args);
	window.xt_woofc_toggle_cart = (...args) => cart.toggleCart(...args);
	window.xt_woofc_open_cart = () => cart.toggleCart(true);
	window.xt_woofc_close_cart = () => cart.toggleCart(false);
	window.xt_woofc_refresh_visibility = () => cart.refreshCartVisibility();
	window.xt_woofc_scroll_to = (...args) => cart.scrollTo(...args);
	window.xt_woofc_scroll_to_top = (...args) => cart.scrollToTop(...args);
	window.xt_woofc_scroll_to_bottom = (...args) => cart.scrollToBottom(...args);
	window.xt_woofc_reinit = (part) => cart.reinit(part);

	// Shared with add-on scripts that extend the cart (see cart.addHook).
	window.XT_WOOFC_Frontend = { cart, $$, lang, option, optionIs, optionEnabled, reduceMotion, motionDuration };

})( jQuery, window);
