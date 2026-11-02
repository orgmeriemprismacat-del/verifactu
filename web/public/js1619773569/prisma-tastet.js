/* Common tastet for PrisMa courses, packs and read-only CDD.
 * The endpoints retain their separate authorization policies; the UI, video
 * lifecycle, and modal behavior have a single owner.
 */
(function () {
    'use strict';
    if (window.PrismaTastet) return;
    var pending = Object.create(null);
    var lastTrigger = null;

    function modalId(code, context) {
        return (context === 'cdd' ? 'veure_tastet_cdd_' : 'veure_tastet_') + code;
    }

    function show(node) {
        var $ = window.jQuery;
        if ($ && $.fn && typeof $.fn.modal === 'function') {
            $(node).modal('show');
            return;
        }
        node.style.display = 'block';
        node.classList.add('show');
        node.setAttribute('aria-hidden', 'false');
        node.setAttribute('aria-modal', 'true');
        node.querySelector('.modal-close')?.focus();
    }

    function stopVideo(node) {
        node.querySelectorAll('.video-tastet').forEach(function (media) {
            media.querySelector('iframe')?.remove();
            media.querySelector('img')?.classList.remove('d-none');
            media.querySelector('img')?.removeAttribute('hidden');
            media.querySelector('.youtube-btn')?.classList.remove('d-none');
        });
    }

    function close(node) {
        var $ = window.jQuery;
        if ($ && $.fn && typeof $.fn.modal === 'function') {
            $(node).modal('hide');
        } else {
            node.style.display = 'none';
            node.classList.remove('show');
            node.setAttribute('aria-hidden', 'true');
            node.removeAttribute('aria-modal');
            stopVideo(node);
            if (lastTrigger && lastTrigger.isConnected) lastTrigger.focus();
        }
    }

    function pausePresentationVideo() {
        var presentation = document.querySelector('#video-presentacio');
        if (!presentation) return;
        var frame = presentation.querySelector('iframe');
        if (frame) {
            // Reset autoplay but keep the original presentation player usable.
            var src = frame.getAttribute('src') || '';
            if (/^https:\/\/www\.youtube\.com\/embed\/[A-Za-z0-9_-]{11}/.test(src) ||
                /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}/.test(src)) {
                frame.setAttribute('src', src.replace(/autoplay=1/, 'autoplay=0'));
            }
        }
        presentation.querySelector('img')?.classList.remove('d-none');
        presentation.querySelector('.youtube-btn')?.classList.remove('d-none');
    }

    function bindModal(node) {
        var $ = window.jQuery;
        if ($ && $.fn && typeof $.fn.modal === 'function') {
            $(node).on('show.bs.modal', pausePresentationVideo);
            $(node).on('hide.bs.modal', function () { stopVideo(node); });
            $(node).on('hidden.bs.modal', function () {
                stopVideo(node);
                if (lastTrigger && lastTrigger.isConnected) lastTrigger.focus();
            });
        }
    }

    async function open(code, type, context, trigger) {
        code = String(code || '');
        if (context !== 'cdd') code = code.toLowerCase();
        if (!/^[A-Za-z0-9_-]{1,40}$/.test(code)) return false;
        if (context !== 'cdd' && !(type === 0 || type === 1)) return false;
        var id = modalId(code, context);
        if (trigger) lastTrigger = trigger;
        var node = document.getElementById(id);
        if (node) {
            show(node);
            return true;
        }
        if (pending[id]) return pending[id];
        var url, params = new URLSearchParams();
        params.set('codi', code);
        if (context === 'cdd') {
            url = '/ajax/mostrar_tastet_cdd.php';
        } else {
            url = '/ajax/mostrar_tastet.php';
            params.set('tipus', String(type));
            params.set('dispositiu', 'ordinador');
        }
        pending[id] = (async function () {
            try {
                var response = await fetch(url + '?' + params.toString(), {
                    method: 'GET', credentials: 'same-origin',
                    redirect: 'error', cache: 'no-store',
                    headers: {'Accept': 'text/html'}
                });
                if (!response.ok) throw new Error('WEB_TASTET_HTTP_' + response.status);
                var html = await response.text();
                var template = document.createElement('template');
                template.innerHTML = html.trim();
                node = template.content.firstElementChild;
                // Never append error documents, scripts, or an unrelated response.
                if (!node || !node.classList.contains('prisma-tastet-modal') ||
                    node.id !== id || template.content.children.length !== 1 ||
                    node.querySelector('script, form, iframe')) {
                    throw new Error('WEB_TASTET_INVALID_RESPONSE');
                }
                document.body.appendChild(node);
                bindModal(node);
                show(node);
                return true;
            } catch (error) {
                // Avoid inserting untrusted error pages or exposing DB details.
                window.alert('No s’ha pogut carregar el tastet. Torna-ho a provar més tard.');
                return false;
            } finally {
                delete pending[id];
            }
        }());
        return pending[id];
    }

    function play(media) {
        var id = media.getAttribute('data-video-id') || '';
        if (!/^[A-Za-z0-9_-]{11}$/.test(id) || media.querySelector('iframe')) return;
        var frame = document.createElement('iframe');
        frame.className = 'position-absolute w-100 border-0';
        frame.title = 'Vídeo de presentació del curs';
        frame.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0';
        frame.allow = 'autoplay; encrypted-media; picture-in-picture';
        frame.allowFullscreen = true;
        frame.referrerPolicy = 'strict-origin-when-cross-origin';
        media.querySelector('img')?.classList.add('d-none');
        media.querySelector('.youtube-btn')?.classList.add('d-none');
        media.appendChild(frame);
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;
        var trigger = event.target.closest('.cdd-tastet-trigger');
        if (trigger) {
            event.preventDefault();
            open(trigger.getAttribute('data-codi'), 0, 'cdd', trigger);
            return;
        }
        var player = event.target.closest('.prisma-tastet-modal .video-tastet .youtube-btn');
        if (player) {
            event.preventDefault();
            play(player.closest('.video-tastet'));
            return;
        }
        var closeButton = event.target.closest('.prisma-tastet-modal .modal-close');
        if (closeButton) {
            event.preventDefault();
            close(closeButton.closest('.prisma-tastet-modal'));
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!(event.target instanceof Element)) return;
        if (event.key === 'Escape') {
            var node = document.querySelector('.prisma-tastet-modal.show');
            if (node) close(node);
        }
        var heading = event.target.closest('.cdd-faq-heading[role="button"]');
        if (heading && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            heading.click();
        }
    });

    window.PrismaTastet = {
        openLegacy: function (code, type) {
            return open(code, Number(type), 'legacy', document.activeElement);
        },
        openCdd: function (code, trigger) {
            return open(code, 0, 'cdd', trigger);
        }
    };
    window.mostrarTaset = window.PrismaTastet.openLegacy;
}());
