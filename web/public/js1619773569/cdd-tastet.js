/* Compatibility loader for old, cached CDD pages.
 * There is no CDD-specific summary implementation any longer.
 * All catalog screens use the canonical prisma-resum.js and .css.
 */
(function () {
    'use strict';
    if (!['web-dev.prisma.cat', 'web-pre.prisma.cat', 'www.prisma.cat', 'prisma.cat'].includes(window.location.hostname)) return;
    if (!document.querySelector('link[href*="/prisma-resum.css"]')) {
        var css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = '/css1619773569/prisma-resum.css?ver=7';
        document.head.appendChild(css);
    }
    if (!document.querySelector('script[src*="/prisma-resum.js"]')) {
        var js = document.createElement('script');
        js.src = '/js1619773569/prisma-resum.js?ver=7-prod-20270102';
        document.head.appendChild(js);
    }
}());
