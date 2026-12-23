(function( $ ) {
    'use strict';

    window.XTFW_ATC = window.XTFW_ATC || {};

    $(function() {

        // var supportStorage = ( 'sessionStorage' in window && window.sessionStorage !== null );
        var singleAddedParams;

        // Shop Vars
        XTFW_ATC.ajaxAddToCart = !!XTFW_ATC.ajaxAddToCart;
        XTFW_ATC.ajaxSinglePageAddToCart = !!XTFW_ATC.ajaxSinglePageAddToCart;
        XTFW_ATC.isProductPage = !!XTFW_ATC.isProductPage;

        // Single Product Page Vars
        XTFW_ATC.singleRefreshFragments = !!XTFW_ATC.singleRefreshFragments;
        XTFW_ATC.singleScrollToNotice = !!XTFW_ATC.singleScrollToNotice;
        XTFW_ATC.singleScrollToNoticeTimeout = parseInt(XTFW_ATC.singleScrollToNoticeTimeout);

        // Spinner Override Vars
        XTFW_ATC.overrideSpinner = !!XTFW_ATC.overrideSpinner;

        // Spinner Redirection Vars
        XTFW_ATC.redirectionEnabled = !!XTFW_ATC.redirectionEnabled;

        function init() {

            fixCartForms();
            observeCartForms();

            $(document.body).on('should_send_ajax_request.adding_to_cart', shouldAddToCart);
            $(document.body).on('adding_to_cart', onAddingToCart);
            $(document.body).on('added_to_cart', onAddedToCart);
            $(document.body).on('click.xt_atc', '.single_add_to_cart_button', onSingleAddToCart);
            $(document.body).on('wc_fragments_refreshed', onSingleFragmentsRefreshed);

            initBlockButtons();

            moveEventToTheTop();
        }

        function fixCartForms() {

            $('form .add_to_cart_button').each(function () {
                if($(this).closest('.product-type-grouped').length === 0) {
                    $(this).removeClass('add_to_cart_button').addClass('single_add_to_cart_button');
                }
            });

            $('form.cart').each(function() {

                var trigger = $(this).find('[type="submit"]').not('.single_add_to_cart_button');
                if(trigger.length){
                    trigger.addClass('single_add_to_cart_button');
                }
            });
        }

        function observeCartForms() {

            var observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.addedNodes && mutation.addedNodes.length > 0) {
                        // element added to DOM
                        var isCartForm = [].some.call(mutation.addedNodes, function(el) {
                            return $(el).find('form.cart').length;
                        });
                        if (isCartForm) {
                            fixCartForms();
                        }
                    }
                });
            });

            observer.observe(document.body, { attributes:true, childList:true, characterData:true });
        }

        function moveEventToTheTop() {

            var interval = setInterval(function() {

                if(!isEventBindedFirst(document.body, 'click', 'xt_atc')) {
                    eventBindFirst(document.body, 'click', 'xt_atc');
                }else{
                    clearInterval(interval);
                }

            }, 1000);
        }

        function isEventBindedFirst(element, type, namespace) {

            var events = $._data(element).events[type];
            if(events && events.length > 0) {
                return (events[0].namespace === namespace);
            }
            return false;
        }

        function eventBindFirst(element, type, namespace) {

            var events = $._data(element).events[type];

            if(events && events.length > 0) {
                events.find(function(event, index) {
                    if(namespace === event.namespace) {
                        events.unshift(events.splice(index, 1)[0]);
                    }
                });
            }
        }

        function shouldAddToCart(evt, trigger) {

            return !isButtonLoading(trigger);
        }

        function onAddingToCart(evt, trigger) {

            if(trigger) {
                startButtonLoader(trigger);
            }

            $(document.body).trigger('xt_atc_adding_to_cart', [trigger]);
        }

        function onAddedToCart(evt, fragments, cart_hash, trigger) {

            if(trigger) {
                stopButtonLoader(trigger);
            }

            if (!cartHasErrors(fragments)) {
                $(document.body).trigger('xt_atc_added_to_cart', [{fragments: fragments}, trigger, cart_hash]);
            }
        }

        function onSingleAddToCart(evt) {

            var trigger = $(evt.currentTarget);
            var form = trigger.closest('form');

            if (!skipSingleAddToCart(trigger)) {

                evt.preventDefault();
                //evt.stopPropagation(); // had to be removed to make sure analytics plugins work
                evt.stopImmediatePropagation(); // Might still cause issues

                if(!isButtonLoading(trigger) && !isButtonDisabled(trigger) && validSingleAddToCart(form, trigger)) {
                    singleAddToCart(form, trigger);
                }
            }
        }

        function cartHasErrors(fragments) {

            if (fragments && fragments.hasOwnProperty('.woocommerce-notices-wrapper') && $(fragments['.woocommerce-notices-wrapper']).length) {

                return $(fragments['.woocommerce-notices-wrapper']).find('.woocommerce-error').length > 0;
            }
            return false;
        }

        function validSingleAddToCart(form, trigger) {

            // 3.0.0.45: the shared product form contract does the check, scrolls the first error
            // below fixed bars ([data-xtfw-fixed]), focuses and pulses it.
            if (window.xtfw && window.xtfw.productForm && typeof window.xtfw.productForm.validate === 'function') {
                return window.xtfw.productForm.validate(form.get(0), {trigger: trigger.get(0)}).ok;
            }

            // validate required options from multiple plugins
            var errors = 0;
            var is_grouped = form.hasClass('grouped_form');

            // Check if has quantity
            var $qty_input = form.find('.quantity input.qty:visible');

            if ($qty_input.length) {

                $qty_input.each(function () {

                    $(this).removeClass('xt_atc-error');

                    var value = $(this).val() !== '' ? parseInt($(this).val()) : 0;
                    var has_min = $(this).get(0).hasAttribute("min");
                    var min = has_min ? parseInt($(this).attr('min')) : 1;

                    if (value < min || (!is_grouped && value <= 0)) {

                        $(this).addClass('xt_atc-error');
                        errors++;
                    }
                });

                // Allow empty quantities in grouped products, however, at least 1 product requires a quantity > 0
                if(is_grouped) {
                    var total_empty = 0;
                    $qty_input.each(function () {
                        var value = $(this).val() !== '' ? parseInt($(this).val()) : 0;
                        if (value <= 0) {
                            total_empty++;
                        }
                    });

                    if(total_empty > 0 && $qty_input.length === total_empty) {
                        $qty_input.addClass('xt_atc-error');
                        errors++;
                    }
                }

            }


            // https://woocommerce.com/products/product-add-ons/
            var $elements = form.find('.wc-pao-required-addon, .required-product-addon');

            // https://codecanyon.net/item/woocommerce-extra-product-options/7908619
            $elements = $.merge(
                $elements,
                form.find('.tm-has-required + div.tm-extra-product-options-container').not('.tc-hidden div.tm-extra-product-options-container')
            );

            // https://wordpress.org/plugins/woocommerce-product-addon/
            $elements = $.merge(
                $elements,
                form.find('.ppom-field-wrapper .show_required').closest('.form-group')
            );

            // https://woocommerce.com/products/gravity-forms-add-ons/
            $elements = $.merge(
                $elements,
                form.find('.gfield_contains_required')
            );

            // Any plugin's required row (3.0.0.44): the first input in the row carries the value.
            $elements = $.merge(
                $elements,
                form.find('[data-xt-required]').not('.required-product-addon')
            );

            $elements.each(function () {

                var $row = $(this);

                if (isFieldRowShown($row)) {
                    var $input = $row.find(':input');

                    if ($input.attr('type') === 'checkbox' || $input.attr('type') === 'radio') {
                        $row.removeClass('xt_atc-error');
                        if (!$input.is(':checked')) {
                            errors++;
                            $row.addClass('xt_atc-error');
                        }
                    } else {
                        $row.removeClass('xt_atc-error');
                        if ($input.val() === '') {
                            errors++;
                            $row.addClass('xt_atc-error');
                        }
                    }
                } else {
                    $row.removeClass('xt_atc-error');
                }
            });

            // Plugins with checks beyond "is it filled" (lengths, limits, uploads still sending) answer
            // here (3.0.0.44). A handler returning false counts as an error; it marks its own rows
            // with xt_atc-error and shows its own message.
            if (false === $(document.body).triggerHandler('xt_atc_validate', [form, trigger])) {
                errors++;
            }

            if (errors > 0) {
                var $firstError = form.find('.xt_atc-error').first();
                var $scrollElm = maybeInQuickView(trigger) ? form : $('html,body');

                if ($firstError.length) {
                    $scrollElm.animate({scrollTop: $firstError.offset().top - 100}, 500);
                }
            }

            return (errors === 0);
        }

        function isFieldRowShown($row) {

            if (!$row.is(':visible')) {
                return false;
            }

            // Conditionally hidden fields can stay in the layout with visibility:hidden (e.g. PPOM's .ppom-c-hide)
            if ($row.closest('.ppom-c-hide').length) {
                return false;
            }

            return window.getComputedStyle($row.get(0)).visibility !== 'hidden';
        }

        function skipSingleAddToCart(trigger) {

            if(
                trigger.closest('.wc-product-table').length ||
                trigger.closest('.product').hasClass('product-type-external') ||
                // skip WP Swing Upsell Order Bump Offer plugin
                trigger.hasClass('wps_ubo_bump_add_to_cart_button') ||
                hasClassRegEx(trigger, [
                    /buy-now/,
                    /buy_now/,
                    /buynow/
                ])
            ) {
                return true;
            }

            if(!XTFW_ATC.ajaxAddToCart && !isSingleProductPage(trigger)) {
                return true;
            }

            if(!XTFW_ATC.ajaxSinglePageAddToCart && isSingleProductPage(trigger)) {
                return true;
            }

            return false;
        }

        function hasClassRegEx(el, regex) {

            var classes = $(el).attr('class');

            if(!classes || !regex){ return false; }

            classes = classes.split(' ');

            for(var i=0; i < classes.length; i++) {

                if(typeof(regex) === 'object' && regex.hasOwnProperty('length')) {

                    for(var r=0; r < regex.length; r++) {

                        if (classes[i].match(regex[r]) !== null) {
                            return true;
                        }
                    }

                }else {

                    if (classes[i].match(regex) !== null) {
                        return true;
                    }
                }
            }

            return false;
        }

        function isButtonLoading(trigger) {

            return !!trigger.data('loading');
        }

        function isButtonDisabled(trigger) {

            return trigger.hasClass('disabled');
        }

        // WooCommerce block Product Buttons add through the Store API and never fire
        // "adding_to_cart". Start the custom spinner on click; the XT cart bridge replays
        // "added_to_cart" with the same button, which stops it through stopButtonLoader().
        function isBlockButton(trigger) {

            return trigger.hasClass('wc-block-components-product-button__button');
        }

        function initBlockButtons() {

            if (!XTFW_ATC.overrideSpinner) {
                return;
            }

            document.addEventListener('click', function (evt) {

                var button = evt.target && evt.target.closest ? evt.target.closest('.wc-block-components-product-button__button.ajax_add_to_cart') : null;

                if (!button || button.disabled || button.getAttribute('aria-disabled') === 'true') {
                    return;
                }

                var trigger = $(button);

                if (isButtonLoading(trigger)) {
                    return;
                }

                startButtonLoader(trigger);

                // Safety net if the add fails and no "added_to_cart" follows.
                setTimeout(function () {
                    if (trigger.hasClass('xt_atc-loading')) {
                        trigger.find('.xt_atc-button-spinner-wrap').remove();
                        trigger.removeClass('xt_atc-loading').removeData('loading');
                        trigger.css({backgroundColor: '', color: '', width: '', height: ''});
                    }
                }, 15000);
            }, true);
        }

        function startButtonLoader(trigger) {

            trigger.data('loading', true);
            trigger.removeClass('added loading');

            if (XTFW_ATC.overrideSpinner) {

                // Timers belong to each button: several adds can run at once, and one
                // button finishing must not cancel another's spinner or checkmark.
                clearTimeout(trigger.data('xt_atc_start_timer'));

                var trigger_html = trigger.html();

                // The colours are held while the label is swapped for the spinner. A tap starts the
                // theme's hover transition at the same moment, so read them with transitions off:
                // the settled colour, not a frame from the middle of the fade.
                var triggerEl = trigger.get(0);
                var prevTransition = triggerEl.style.getPropertyValue('transition');
                var prevTransitionPriority = triggerEl.style.getPropertyPriority('transition');
                triggerEl.style.setProperty('transition', 'none', 'important');

                var computedStyles = window.getComputedStyle(triggerEl);

                var trigger_bgcolor = computedStyles.backgroundColor;
                var trigger_color = computedStyles.color;
                var trigger_width = computedStyles.width;
                var trigger_height = computedStyles.height;

                if (prevTransition) {
                    triggerEl.style.setProperty('transition', prevTransition, prevTransitionPriority);
                } else {
                    triggerEl.style.removeProperty('transition');
                }

                if (!isBlockButton(trigger)) {
                    trigger.data('html', trigger_html);
                }
                trigger.addClass('xt_atc-loading');

                trigger.css({
                    backgroundColor: trigger_bgcolor,
                    color: trigger_color,
                    width: trigger_width,
                    height: trigger_height
                });

                var $spinnerWrap = trigger.find('.xt_atc-button-spinner-wrap');
                var $spinner;

                if ($spinnerWrap.length === 0) {
                    $spinnerWrap = $('<span class="xt_atc-button-spinner-wrap"></span>');
                    $spinner = $('<span class="xt_atc-button-spinner ' + XTFW_ATC.spinnerIcon + '"></span>');
                    $spinnerWrap.html($spinner);

                    if (isBlockButton(trigger)) {
                        // Keep the block's own markup (it is bound by the Interactivity API).
                        trigger.append($spinnerWrap);
                    } else {
                        trigger.html($spinnerWrap);
                    }
                } else {
                    $spinner = $spinnerWrap.find('.xt_atc-button-spinner');
                    $spinner.removeClass(XTFW_ATC.checkmarkIcon).addClass(XTFW_ATC.spinnerIcon);
                }

                trigger.data('xt_atc_start_timer', setTimeout(function () {
                    $spinnerWrap.addClass('xt_atc-button-spinner-ready');
                }, 5));

            }else{

                trigger.addClass('loading');
            }
        }

        function stopButtonLoader(trigger) {

            if (XTFW_ATC.overrideSpinner) {

                clearTimeout(trigger.data('xt_atc_stop_timer'));

                var $spinnerWrap = trigger.find('.xt_atc-button-spinner-wrap');

                // remove spinner
                if ($spinnerWrap.length) {

                    $spinnerWrap.removeClass('xt_atc-button-spinner-ready');

                    var $spinner = $spinnerWrap.find('.xt_atc-button-spinner');

                    var resetStyles = {
                        backgroundColor: '',
                        color: '',
                        width: '',
                        height: ''
                    };

                    trigger.data('xt_atc_stop_timer', setTimeout(function () {

                        // add checkmark
                        $spinner.removeClass(XTFW_ATC.spinnerIcon).addClass(XTFW_ATC.checkmarkIcon);
                        $spinnerWrap.addClass('xt_atc-button-spinner-ready');

                        setTimeout(function () {

                            if (isBlockButton(trigger)) {
                                $spinnerWrap.remove();
                            } else {
                                trigger.html(trigger.data('html'));
                            }

                            trigger.removeClass('xt_atc-loading').addClass('added');
                            trigger.removeData('loading');

                            trigger.css(resetStyles);

                        }, 2000);

                    }, 300));
                }

            } else {

                trigger.removeClass('loading').addClass('added');
                trigger.removeData('loading');
            }
        }

        // Back to the plain button: nothing was added, so no checkmark.
        function cancelButtonLoader(trigger) {

            clearTimeout(trigger.data('xt_atc_start_timer'));

            if (trigger.hasClass('xt_atc-loading')) {
                trigger.html(trigger.data('html'));
                trigger.css({backgroundColor: '', color: '', width: '', height: ''});
            }

            trigger.removeClass('xt_atc-loading loading added').removeData('loading');
        }

        function clearLineErrors(form) {

            form.find('.xt_atc-line-error').remove();
            form.find('[data-xtfw-line].xt_atc-error').removeClass('xt_atc-error');
        }

        // Each reason in the row it is about (`data-xtfw-line`), what is left above the button.
        // A plugin that shows them itself returns false from `xt_atc_lines_refused`.
        function showLineErrors(form, trigger, lines) {

            if (false === $(document.body).triggerHandler('xt_atc_lines_refused', [form, trigger, lines])) {
                return;
            }

            var rest = lines.message ? [lines.message] : [];

            var note = function (text) {
                return $('<p class="xt_atc-line-error" role="alert"></p>').text(text);
            };

            $.each(lines.errors || {}, function (key, text) {

                var $row = form.find('[data-xtfw-line]').filter(function () {
                    return $(this).attr('data-xtfw-line') === key;
                }).first();

                if ($row.length) {
                    $row.addClass('xt_atc-error').append(note(text));
                } else {
                    rest.push(text);
                }
            });

            if (rest.length) {
                trigger.before(note(rest.join(' ')));
            }

            var first = form.find('.xt_atc-line-error').get(0);

            if (first && first.scrollIntoView) {
                first.scrollIntoView({block: 'nearest'});
            }
        }

        function getFormData(form, trigger) {

            var formData = new FormData(form.get(0));

            // Get data from all buttons that contains a name and a value
            form.find('button').each(function() {

                var key = $(this).attr('name');
                var value = $(this).val();

                if(key && value && !formData.has(key)) {

                    formData.append(key, value);
                }
            });

            // Fetch changes that are directly added by calling trigger.data( key, value )
            $.each( trigger.data(), function( key, value ) {

                if(!formData.has(key)) {
                    formData.append(key, value);
                }
            });

            // Fetch data attributes in trigger. Give preference to data-attributes because they can be directly modified by javascript
            // while `.data` are jquery specific memory stores.
            $.each( trigger[0].dataset, function( key, value ) {

                if(!formData.has(key)) {
                    formData.append(key, value);
                }
            });

            //If no add-to-cart / product_id found and has form action attr, look for the form action URL
            if( !formData.has('add-to-cart') && !formData.has('product_id') && form.attr('action')){
                var is_url = form.attr('action').match(/add-to-cart=([0-9]+)/);
                var productID = is_url ? is_url[1] : false;

                if( productID ){
                    formData.append('add-to-cart', productID);
                }
            }

            //If no add-to-cart found but product_id is found, use it.
            if( !formData.has('add-to-cart') && formData.has('product_id')){

                formData.append('add-to-cart', formData.get('product_id'));
            }

            return formData;
        }

        function singleAddToCart(form, trigger) {

            trigger.removeClass('added');

            var data = getFormData(form, trigger);

            // Allow 3rd parties to validate and quit early.
            if ( false === $( document.body ).triggerHandler( 'should_send_ajax_request.adding_to_cart', [ trigger ] ) ) {
                $( document.body ).trigger( 'ajax_request_not_sent.adding_to_cart', [ false, false, trigger ] );
                return true;
            }

            // Trigger event.
            $(document.body).trigger( 'adding_to_cart', [ trigger, data ] );

            // Fix issue in customizer preview. Restore original form data
            $.ajaxPrefilter(function( options, originalOptions ) {
                if(options.url.search('xt_atc_single') !== -1) {
                    options.data = originalOptions.data;
                }
            });

            $.XT_Ajax_Queue({
                url: XTFW_ATC.ajaxUrl.toString().replace('%%endpoint%%', 'xt_atc_single'),
                enctype: 'multipart/form-data',
                type: 'post',
                data: data,
                processData: false,  // Important!
                contentType: false,
                cache: false,
                timeout: 600000
            }).done(function(data) {

                // Several products in one add (XTFW\Cart\Lines): all were added, or none and the reasons.
                if (data && data.fragments && data.fragments.xtfw_lines) {

                    var lines = data.fragments.xtfw_lines;
                    delete data.fragments.xtfw_lines;
                    clearLineErrors(form);

                    if (!lines.ok) {
                        cancelButtonLoader(trigger);
                        $(document.body).trigger('ajax_request_not_sent.adding_to_cart', [false, false, trigger]);
                        showLineErrors(form, trigger, lines);
                        return;
                    }
                }

                // Redirect to cart option
                if (XTFW_ATC.redirectionEnabled) {
                    window.location = XTFW_ATC.redirectionTo;
                    return;
                }

                if (!isSingleProductPage(trigger) && !maybeInQuickView(trigger) && !wc_add_to_cart_params.is_cart && trigger.parent().find('.added_to_cart').length === 0) {
                    trigger.after('<a href="' + wc_add_to_cart_params.cart_url + '" class="added_to_cart wc-forward" title="' + wc_add_to_cart_params.i18n_view_cart + '">' + wc_add_to_cart_params.i18n_view_cart + '</a>');
                }

                if (!isSingleProductPage(trigger) && data.fragments && data.fragments.hasOwnProperty('.woocommerce-notices-wrapper')) {
                    delete data.fragments['.woocommerce-notices-wrapper'];
                }

                if(XTFW_ATC.singleRefreshFragments) {

                    singleAddedParams = {
                        'fragments': data.fragments,
                        'cart_hash': data.cart_hash,
                        'trigger': trigger
                    };

                    $(document.body).trigger('wc_fragment_refresh');

                }else{

                    triggerSingleAddedToCart(data.fragments, data.cart_hash, trigger);
                }



            }).fail(function() {

                stopButtonLoader(trigger);
            });
        }

        function triggerSingleAddedToCart(fragments, cart_hash, trigger) {

            singleAddedParams = null;

            // Trigger event so themes can refresh other areas.
            $(document.body).trigger('added_to_cart', [fragments, cart_hash, trigger]);

            // if(supportStorage) {
            //     sessionStorage.removeItem('wc_cart_created');
            // }

            maybeScrollToNotice(trigger);
        }

        function onSingleFragmentsRefreshed() {

            if(singleAddedParams) {
                triggerSingleAddedToCart(singleAddedParams.fragments, singleAddedParams.cart_hash, singleAddedParams.trigger);
            }
        }

        function maybeInQuickView(trigger) {

            var maybeQuickViewContainer = trigger.closest('.single-product');
            return maybeQuickViewContainer.length > 0 && (maybeQuickViewContainer.prop('tagName') !== 'BODY');
        }

        function maybeInProductList(trigger) {

            var maybeProductListContainer = trigger.closest('.products');
            var maybeVariableProductOnArchivePage = trigger.closest('.xt_woovs-archives-product');

            return maybeProductListContainer.length > 0 || maybeVariableProductOnArchivePage.length > 0;
        }

        function isSingleProductPage(trigger) {

            return (maybeInQuickView(trigger) || maybeInProductList(trigger)) ? false : XTFW_ATC.isProductPage;
        }

        function maybeScrollToNotice(trigger) {

            var wooNotices = $('.woocommerce-notices-wrapper')

            if(isSingleProductPage(trigger) && wooNotices.length && XTFW_ATC.singleScrollToNotice) {

                // If cart has errors, scroll to error
                setTimeout(function () {

                    // Only to a notice the shopper can read. A cart plugin that shows the add itself
                    // (Floating Cart hides WooCommerce's success notice) leaves an empty wrapper, and
                    // scrolling to it pulled phone shoppers to the top of the page after every add.
                    var $shown = $('.woocommerce-notices-wrapper').filter(function () {
                        return $(this).is(':visible') && $(this).children().filter(':visible').length > 0;
                    }).first();

                    if (!$shown.length) {
                        return;
                    }

                    var scrollTop = $(window).scrollTop();
                    var offset = $shown.offset().top - 100;

                    if(scrollTop >= offset) {
                        $('html,body').animate({scrollTop: offset}, 500);
                    }

                }, (XTFW_ATC.singleScrollToNoticeTimeout + 500));
            }
        }

        init();
    });

})( jQuery, window );