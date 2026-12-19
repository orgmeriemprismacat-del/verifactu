/* #2022: preserve legacy hash deep links without loading a legacy AJAX writer. */
(function () {
    'use strict';
    if (location.pathname !== '/curs/mostrar-curs/' && location.pathname !== '/curs/mostrar-curs') return;
    if (new URLSearchParams(location.search).has('codi')) return;
    var match = /^#\/([0-9]{4}[A-Za-z0-9-]{1,11}[A-Za-z0-9])$/.exec(location.hash);
    if (match) location.replace('/curs/mostrar-curs/?codi=' + encodeURIComponent(match[1]) + location.hash);
}());
