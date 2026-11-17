/* Compatibility loader for old, cached CDD pages.
 * There is no CDD-specific summary implementation any longer.
 * All catalog screens use the canonical prisma-resum.js and .css.
 */
(function () {
    'use strict';
    if (window.location.hostname !== 'web-dev.prisma.cat') return;
    if (!document.querySelector('link[href*="/prisma-resum.css"]')) {
        var css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = '/css1619773569/prisma-resum.css?ver=6';
        document.head.appendChild(css);
    }
    if (!document.querySelector('script[src*="/prisma-resum.js"]')) {
        var js = document.createElement('script');
        js.src = '/js1619773569/prisma-resum.js?ver=6';
        document.head.appendChild(js);
    }
}());
