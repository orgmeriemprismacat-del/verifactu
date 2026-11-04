// Runs synchronously before resources; tokens never enter an analytics data layer.
(function () {
    'use strict';
    var route = window.location.pathname.replace(/\/$/, '');
    var exchange = /^(?:\/confirmacio|\/pagament|\/pagaments|\/tallers\/confirmacio|\/regal\/confirmacio|\/regal\/pagament|\/bescanvia\/confirmacio)$/.test(route);
    var fragment = window.location.hash;
    if (/^\/resposta(?:Ok|Ko)PagamentAutomatic\.php$/.test(route)) {
        var returnViews = new URLSearchParams(window.location.search).getAll('view');
        var returnQuery = returnViews.length === 1 && /^[a-f0-9]{32}$/.test(returnViews[0])
            ? '?view=' + returnViews[0] : '';
        window.history.replaceState(null, '', route + returnQuery);
        return; // No bank fields, business IDs, fragment or access token survive.
    }
    // Preserve route-owned migration code (packs/tastets) until it consumes its fragment.
    if (!exchange) {
        if (window.location.search) window.history.replaceState(null, '', window.location.pathname + fragment);
        return;
    }
    // A payment invitation is a link the student may bookmark and reopen.
    // Keep its access capability in the URL fragment (never in the HTTP path).
    // Exchange it via same-origin fetch rather than a page navigation, so
    // the final address still contains #<token> after setting the HttpOnly
    // cookie. The AJAX reader waits for this exchange before using its view.
    if (route === '/pagaments' && fragment.length > 1) {
        var payToken = '';
        try { payToken = decodeURIComponent(fragment.substring(1)); } catch (_) {}
        if (!/^[A-Za-z0-9._~+/=-]{1,2048}$/.test(payToken)) {
            window.prismaPaymentAccessReady = Promise.reject(new Error('PAY_ACCESS_LINK_INVALID'));
            return;
        }
        window.prismaPaymentAccessReady = fetch('/pagaments/', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: 'accessToken=' + encodeURIComponent(payToken),
            redirect: 'follow',
            cache: 'no-store'
        }).then(function (response) {
            if (!response.ok) throw new Error('PAY_ACCESS_LINK_UNAVAILABLE');
            var url = new URL(response.url);
            if (url.origin !== window.location.origin || url.pathname !== '/pagaments/'
                || !/^[a-f0-9]{16}$/.test(url.searchParams.get('view') || '')) {
                throw new Error('PAY_ACCESS_VIEW_INVALID');
            }
            var currentView = url.searchParams.get('view');
            // No token in server access logs; the hash is bookmarkable.
            window.history.replaceState(null, '', '/pagaments/?view=' + currentView + fragment);
        });
        return;
    }
    var view = new URLSearchParams(window.location.search).get('view');
    var selector = /^[a-f0-9]{16}$/.test(view || '') ? '?view=' + view : '';
    window.history.replaceState(null, '', route + '/' + selector);
    if (!fragment || fragment.length < 2) return;
    var token;
    try { token = decodeURIComponent(fragment.substring(1)); } catch (_) { token = ''; }
    if (!/^[A-Za-z0-9._~+/=-]{1,2048}$/.test(token)) {
        // Do not display a previous cookie's checkout for a malformed new link.
        token = ''; // POST is rejected before rendering, never reuse an older cookie.
    }
    var form = document.createElement('form');
    form.method = 'POST';
    form.action = route + '/';
    var input = document.createElement('input');
    input.type = 'hidden'; input.name = 'accessToken'; input.value = token;
    form.appendChild(input);
    document.documentElement.appendChild(form);
    form.submit();
}());
