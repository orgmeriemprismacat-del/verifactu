/* Load once in the authenticated intranet shell.
 * Canonical target restored from original/intranet/js/general_v5.js.
 * This adapter does not add permissions or route the fiscal /ajax/mostrarMain.php.
 */
(function () {
    'use strict';

    var target = '/perfil/mostra-perfil/';

    function isLegacyLink(href) {
        if (!href) return false;
        try {
            var url = new URL(href, window.location.href);
            return url.origin === window.location.origin
                && url.pathname === '/'
                && url.searchParams.get('vista') === 'perfil';
        } catch (error) {
            return false;
        }
    }

    function updateLegacyAnchors() {
        document.querySelectorAll('a[href]').forEach(function (anchor) {
            if (isLegacyLink(anchor.getAttribute('href'))) {
                anchor.setAttribute('href', target);
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        var anchor = event.target.closest && event.target.closest('a[href]');
        if (anchor && isLegacyLink(anchor.getAttribute('href'))) {
            event.preventDefault();
            window.location.assign(target);
            return;
        }

        // The original sidebar made both the photo and user name open the profile.
        if (event.target.closest && event.target.closest('.sidebar .photo, .sidebar .user-info')) {
            event.preventDefault();
            window.location.assign(target);
        }
    }, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', updateLegacyAnchors, { once: true });
    } else {
        updateLegacyAnchors();
    }
})();
