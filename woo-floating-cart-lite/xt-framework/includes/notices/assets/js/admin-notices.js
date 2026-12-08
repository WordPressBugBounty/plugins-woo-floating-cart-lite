/**
 * XT admin notices: dismiss (remembered per user, and in a cookie), Deactivate over Ajax, and the
 * plugin's icon on the licensing service's notices of XT plugins (their markup is otherwise theirs).
 */
(function ($) {

    var cfg = window.xtfwNotices || {};
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function speak(text) {
        if (window.wp && wp.a11y && wp.a11y.speak) {
            wp.a11y.speak(text);
        }
    }

    function remember(id) {

        if (!id) {
            return;
        }

        // Half a year: "Keep activated" and the close button are a decision, not a snooze.
        document.cookie = id + '=yes;path=/;max-age=15552000;SameSite=Lax';

        if (cfg.ajaxUrl && cfg.nonce) {
            $.post(cfg.ajaxUrl, {action: 'xtfw_dismiss_notice', id: id, _nonce: cfg.nonce});
        }
    }

    function hide(notice) {

        remember(notice.data('id'));

        // Keyboard users land on the next notice or the page heading, not on <body>.
        var next = notice.nextAll('.notice:visible').first().find('a, button').first();
        var heading = $('.wrap h1').first();
        if (!heading.length) {
            heading = $('#wpbody-content');
        }

        var done = function () {
            notice.remove();
            if (next.length) {
                next.trigger('focus');
            } else if (heading.length) {
                heading.attr('tabindex', '-1').trigger('focus');
            }
        };

        if (reduce) {
            done();
            return;
        }

        // Same motion as WordPress' own dismiss.
        notice.fadeTo(100, 0, function () {
            notice.slideUp(100, done);
        });
    }

    $(document).on('click', '.xt-framework-notice .notice-dismiss, .xt-framework-notice [data-xtfw-dismiss]', function (evt) {
        evt.preventDefault();
        hide($(this).closest('.xt-framework-notice'));
    });

    // "Deactivate": over Ajax, then the notice says what happened. Without Ajax settings the link's own
    // admin-post URL runs instead (deactivates and comes back to this page).
    $(document).on('click', '.xt-framework-notice [data-xtfw-deactivate]', function (evt) {

        var link = $(this);
        var notice = link.closest('.xt-framework-notice');

        if ('true' === link.attr('aria-disabled')) {
            evt.preventDefault();
            return;
        }

        if (!cfg.ajaxUrl) {
            return;
        }

        evt.preventDefault();

        var label = link.text();
        var others = notice.find('.xtfw-n-acts a').not(link);

        link.attr('aria-disabled', 'true').addClass('disabled updating-message').text(link.attr('data-busy') || label);
        others.attr('aria-disabled', 'true').addClass('disabled');
        notice.find('.xtfw-n-error').remove();

        function fail(message) {
            link.removeAttr('aria-disabled').removeClass('disabled updating-message').text(label);
            others.removeAttr('aria-disabled').removeClass('disabled');
            $('<p class="xtfw-n-error" role="alert"/>').text(message || cfg.error || '').appendTo(notice.find('.xtfw-n-body'));
        }

        $.post(cfg.ajaxUrl, {
            action: 'xtfw_deactivate_plugin',
            plugin: link.attr('data-xtfw-deactivate'),
            name: link.attr('data-name') || '',
            by: link.attr('data-by') || '',
            _nonce: link.attr('data-nonce')
        }).done(function (res) {

            if (!res || !res.success) {
                fail(res && res.data && res.data.message);
                return;
            }

            notice.removeClass('notice-info notice-warning notice-error').addClass('notice-success');
            notice.find('.xtfw-n-body').html($('<p class="xtfw-n-text" tabindex="-1"/>').html(res.data.message));
            notice.find('.xtfw-n-text').trigger('focus');
            speak(notice.find('.xtfw-n-text').text());

            // On the Plugins screen the plugin's row is now stale.
            $('tr[data-plugin="' + link.attr('data-xtfw-deactivate') + '"]').removeClass('active').addClass('inactive');

        }).fail(function (xhr) {
            fail(xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message);
        });
    });

    // Network admin: XT plugins have no network admin pages (see XTFW_Notices::network_freemius_notices()).
    function fixNetworkLinks() {

        var net = window.xtfwNoticeNetwork;

        if (!net) {
            return;
        }

        $.each(net.hide || [], function (i, slug) {
            $('.fs-notice[data-slug="' + slug + '"]').remove();
        });

        $.each(net.rewrite || [], function (i, slug) {
            $('.fs-notice[data-slug="' + slug + '"] a[href^="' + net.network + '"]').each(function () {
                this.href = net.mainSite + this.getAttribute('href').substring(net.network.length);
            });
        });
    }

    function decorate() {

        var icons = window.xtfwNoticeIcons || {};

        fixNetworkLinks();

        $('.fs-notice[data-slug]').not('.xtfw-n').each(function () {

            var notice = $(this);
            var icon = icons[notice.attr('data-slug')];

            if (!icon || notice.hasClass('inline')) {
                return;
            }

            // WordPress' own notice classes, so the box is drawn like every other notice on the screen.
            var tone = notice.is('.error') ? 'error' : (notice.is('.warn, .warning') ? 'warning' : (notice.is('.success, .updated') ? 'success' : 'info'));

            notice.addClass('notice notice-' + tone + ' xtfw-n xtfw-n--icon xtfw-n--fs').prepend($('<img class="xtfw-n-icon" alt="" width="40" height="40">').attr('src', icon));
        });
    }

    $(decorate);

})(jQuery);
