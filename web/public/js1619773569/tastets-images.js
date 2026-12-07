/* Els recursos de img_cursos poden faltar al FTP tot i existir a imatges.URL.
 * Alternatives exclusivament locals, sense recuperar fitxers de www.prisma.cat.
 * No toca inscripcions ni usa cap endpoint mutador.
 */
(function () {
    'use strict';
    var selector = 'img[data-tastet-fallbacks]';

    function safeLocal(url) {
        return typeof url === 'string' && url.length < 300 &&
            !url.includes('..') &&
            /^\/(?:img|img_cursos)\/(?:[A-Za-z0-9_-]+\/)*[A-Za-z0-9_.-]+\.(?:jpe?g|png|webp|gif|avif)(?:\?ver=[0-9]{1,12})?$/i.test(url);
    }

    function replaceBrokenImage(image) {
        if (!image || !image.matches(selector)) return;
        var list = (image.getAttribute('data-tastet-fallbacks') || '').split('|');
        var failed = image.currentSrc || image.src;
        var position = parseInt(image.dataset.tastetFallbackIndex || '0', 10);
        if (!Number.isSafeInteger(position) || position < 0) position = 0;
        if (window.console && window.console.warn) {
            console.warn('WEB_TASTETS_IMAGE_NOT_FOUND', failed);
        }
        while (position < list.length) {
            var candidate = list[position++];
            if (!safeLocal(candidate) || candidate === image.getAttribute('src')) continue;
            image.dataset.tastetFallbackIndex = String(position);
            image.setAttribute('src', candidate);
            return;
        }
        // Cap fotografia disponible: no deixar una icona trencada ni una
        // zona inaccessible. El problema d'FTP continua identificable a Network.
        var picture = image.closest('picture');
        if (!picture) return;
        var placeholder = document.createElement('span');
        placeholder.className = 'tastet-image-placeholder';
        placeholder.setAttribute('role', 'img');
        placeholder.setAttribute('aria-label', image.alt || 'Imatge no disponible');
        placeholder.textContent = 'Imatge no disponible';
        picture.replaceWith(placeholder);
    }

    document.addEventListener('error', function (event) {
        if (event.target instanceof HTMLImageElement) replaceBrokenImage(event.target);
    }, true);

    function verifyLoadedImages() {
        document.querySelectorAll(selector).forEach(function (image) {
            if (image.complete && image.naturalWidth === 0) replaceBrokenImage(image);
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', verifyLoadedImages);
    } else {
        verifyLoadedImages();
    }
}());
