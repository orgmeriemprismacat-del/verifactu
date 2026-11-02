// PrisMa project helper, introduced for the WEB/PAY domain split (not a library).
// url() targets payment; webUrl() targets public content/assets of the same environment.
(function (root) {
    'use strict';
    var hosts = {
        'www.prisma.cat': 'pay.prisma.cat',
        'prisma.cat': 'pay.prisma.cat',
        'pay.prisma.cat': 'pay.prisma.cat',
        'web-dev.prisma.cat': 'pay-dev.prisma.cat',
        'pay-dev.prisma.cat': 'pay-dev.prisma.cat',
        'web-pre.prisma.cat': 'pay-pre.prisma.cat',
        'pay-pre.prisma.cat': 'pay-pre.prisma.cat',
        'pay-test.prisma.cat': 'pay-test.prisma.cat'
    };
    var webHosts = {
        'www.prisma.cat': 'www.prisma.cat',
        'prisma.cat': 'www.prisma.cat',
        'pay.prisma.cat': 'www.prisma.cat',
        'web-dev.prisma.cat': 'web-dev.prisma.cat',
        'pay-dev.prisma.cat': 'web-dev.prisma.cat',
        'web-pre.prisma.cat': 'web-pre.prisma.cat',
        'pay-pre.prisma.cat': 'web-pre.prisma.cat'
    };
    function urlFor(mapping, path, error) {
        var host = mapping[root.location.hostname];
        if (!host) throw new Error(error);
        if (typeof path !== 'string' || path[0] !== '/' || path.slice(0, 2) === '//'
            || /[\x00-\x20\\]/.test(path)) {
            throw new Error('INVALID_PAY_URL_PATH');
        }
        return 'https://' + host + path;
    }
    root.PrismaPay = Object.freeze({
        url: function (path) {
            return urlFor(hosts, path, 'PAY_URL_HOST_NOT_CONFIGURED');
        },
        webUrl: function (path) {
            return urlFor(webHosts, path, 'WEB_URL_HOST_NOT_CONFIGURED');
        }
    });
}(window));

// Recovery is opt-in by this exact list of existing read-only PAY consumers.
// Never retry registration, notifications, intents, billing POSTs or bank requests.
(function (root) {
    'use strict';
    var document = root.document;
    if (!document || !/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(root.location.hostname)) return;
    var targets = {
        '/ajax/mostrar_confirmacio_inscripcio_automatic.php': 'cnt-inscripcio',
        '/ajax/mostrar_pagina_pagament_automatic.php': 'cnt-pagament-inscripcio',
        '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php': 'cnt-pagament-grup',
        '/ajax/mostrar_pagina_pagament_grup_automatic.php': 'cnt-pagament-inscripcio',
        '/ajax/mostrar_confirmacio_taller_automatic.php': 'cnt-inscripcio',
        '/ajax/mostrar_confirmacio_regal_pagament_automatic.php': 'contingut',
        '/ajax/mostrar_pagina_pagament_regal_automatic.php': 'cnt-pagament-regal'
    };
    var generation = {};
    var installed = false;
    function install() {
        var $ = root.jQuery;
        if (installed || !$ || typeof $.ajaxPrefilter !== 'function') return;
        installed = true;
        document.removeEventListener('load', install, true);
        document.removeEventListener('DOMContentLoaded', install);
        $.ajaxPrefilter(function (options, originalOptions, xhr) {
            var url;
            try { url = new URL(options.url, root.location.href); } catch (_) { return; }
            var target = targets[url.pathname];
            if (!target || url.origin !== root.location.origin
                || String(options.type || options.method || 'GET').toUpperCase() !== 'GET'
                || /script|jsonp/i.test(String(options.dataType || ''))) return;
            if (url.pathname === '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php'
                && root.prismaPackTokenExchange === true) {
                xhr.abort('pack-token-exchange');
                return;
            }
            var serial = generation[target] = (generation[target] || 0) + 1;
            if (!options.timeout) options.timeout = 15000;
            xhr.fail(function (failed, reason) {
                if (reason === 'abort' || serial !== generation[target]) return;
                var container = document.getElementById(target);
                if (!container) return;
                var status = Number(failed.status) || 0;
                var temporary = status === 0 || status === 408 || status === 429 || status >= 500;
                // Never expose responseText, exception messages, tokens or customer data.
                var panel = document.createElement('section');
                panel.setAttribute('role', 'alert');
                panel.setAttribute('class', 'pay-read-error');
                var message = document.createElement('p');
                message.textContent = temporary
                    ? 'No hem pogut carregar aquesta informació. Pots tornar a consultar-la sense repetir cap cobrament.'
                    : 'Aquest enllaç o formulari ja no està disponible. Torna a obrir l\'enllaç original o contacta amb secretaria.';
                panel.appendChild(message);
                if (temporary) {
                    var retry = document.createElement('button');
                    retry.type = 'button';
                    retry.textContent = 'Torna a carregar la informació';
                    retry.addEventListener('click', function () {
                        if (retry.disabled) return;
                        retry.disabled = true;
                        // Repeat only the same allowlisted GET, on explicit user action.
                        var request = $.extend({}, originalOptions, {
                            url: url.href, type: 'GET', method: 'GET',
                            cache: false, timeout: 15000, dataType: 'html'
                        });
                        $.ajax(request);
                    });
                    panel.appendChild(retry);
                }
                var safety = document.createElement('p');
                safety.textContent = 'Si ja has passat pel TPV, no tornis a pagar fins a confirmar l\'estat del cobrament.';
                panel.appendChild(safety);
                try {
                    var contact = document.createElement('a');
                    contact.href = root.PrismaPay.webUrl('/contacte');
                    contact.textContent = 'Contacta amb secretaria';
                    panel.appendChild(contact);
                } catch (_) {
                    // TEST has no WEB origin. Never invent a production fallback.
                }
                container.textContent = '';
                container.appendChild(panel);
            });
        });
    }
    // The helper is loaded before jQuery; capture its load before async consumers run.
    document.addEventListener('load', install, true);
    document.addEventListener('DOMContentLoaded', install);
    install();
}(window));
