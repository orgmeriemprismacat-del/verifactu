/* CDD-only preview. The shared PublicPrismaShell remains sole owner of nav/footer. */
(function () {
    'use strict';
    var modal = null;
    var currentRequest = 0;
    var previousFocus = null;

    function ensureModal() {
        if (modal) return modal;
        modal = document.createElement('div');
        modal.id = 'cdd-tastet-modal';
        modal.className = 'veure-tastet modal fade';
        modal.setAttribute('tabindex', '-1');
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-hidden', 'true');
        modal.setAttribute('aria-labelledby', 'cdd-tastet-heading');
        modal.innerHTML =
            '<div class="modal-dialog modal-dialog-centered" role="document">' +
            '<div class="modal-content border-0">' +
            '<div class="modal-body">' +
            '<button type="button" class="modal-close border-0 position-absolute" ' +
            'data-dismiss="modal" aria-label="Tanca el tastet">&times;</button>' +
            '<div class="cdd-tastet-media"></div>' +
            '<div class="cdd-tastet-content p-3">' +
            '<div class="modal-titol-curs font-weight-bold" id="cdd-tastet-heading"></div>' +
            '<p class="modal-descripcio-curta cdd-tastet-description"></p>' +
            '<a class="consulta-edicions cdd-tastet-link" href="/cursos">Informació del curs</a>' +
            '</div></div></div></div>';
        document.body.appendChild(modal);
        var $ = window.jQuery;
        if ($ && $.fn && $.fn.modal) {
            $(modal).on('hidden.bs.modal', function () {
                currentRequest++;
                modal.querySelector('.cdd-tastet-media').replaceChildren();
                if (previousFocus && previousFocus.isConnected) previousFocus.focus();
            });
        }
        return modal;
    }

    function showModal() {
        var node = ensureModal();
        var $ = window.jQuery;
        if ($ && $.fn && $.fn.modal) {
            $(node).modal('show');
        } else {
            node.classList.add('show');
            node.style.display = 'block';
            node.setAttribute('aria-hidden', 'false');
            node.setAttribute('aria-modal', 'true');
            node.querySelector('.modal-close').focus();
        }
    }

    function closeModal() {
        if (!modal) return;
        var $ = window.jQuery;
        if ($ && $.fn && $.fn.modal) {
            $(modal).modal('hide');
        } else {
            modal.classList.remove('show');
            modal.style.display = 'none';
            modal.setAttribute('aria-hidden', 'true');
            modal.removeAttribute('aria-modal');
            currentRequest++;
            modal.querySelector('.cdd-tastet-media').replaceChildren();
            if (previousFocus && previousFocus.isConnected) previousFocus.focus();
        }
    }

    function displayPoster(media, image) {
        media.replaceChildren();
        if (!image) return;
        var raw = image.getAttribute('src') || '';
        if (!/^\/(?:img|img_cursos)\/[A-Za-z0-9_./-]+\.(?:jpg|jpeg|webp|png|gif)$/i.test(raw)
            || raw.includes('..')) return;
        var poster = document.createElement('img');
        poster.src = raw;
        poster.alt = image.alt || '';
        poster.className = 'w-100';
        media.appendChild(poster);
    }

    function displayVideo(media, id) {
        if (!/^[A-Za-z0-9_-]{11}$/.test(id)) return false;
        var frame = document.createElement('iframe');
        frame.className = 'cdd-tastet-iframe border-0 w-100';
        frame.title = 'Vídeo del tastet del curs';
        frame.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0';
        frame.referrerPolicy = 'strict-origin-when-cross-origin';
        frame.allow = 'autoplay; encrypted-media; picture-in-picture';
        frame.allowFullscreen = true;
        media.replaceChildren(frame);
        return true;
    }

    async function openPreview(trigger) {
        var code = trigger.getAttribute('data-codi') || '';
        if (!/^[A-Za-z0-9_-]{1,24}$/.test(code)) return;
        var card = trigger.closest('.curs-cdd-container');
        if (!card) return;
        var courseLink = card.querySelector('.curs-cdd a.color-text[href^="/cursos/"]');
        if (!courseLink) return;
        var url = courseLink.getAttribute('href') || '';
        if (!/^\/cursos\/[a-z0-9][a-z0-9/_-]{1,144}$/.test(url) || url.includes('..')) return;
        var title = card.querySelector('.curs-cdd h4');
        var poster = card.querySelector('.cdd-card-media img');
        var dialog = ensureModal();
        var media = dialog.querySelector('.cdd-tastet-media');
        var description = dialog.querySelector('.cdd-tastet-description');
        previousFocus = trigger;
        var request = ++currentRequest;

        dialog.querySelector('#cdd-tastet-heading').textContent = title ? title.textContent : '';
        dialog.querySelector('.cdd-tastet-link').setAttribute('href', url);
        description.textContent = '';
        displayPoster(media, poster);
        showModal();

        try {
            var response = await fetch('/ajax/mostrar_tastet_cdd.php?codi=' + encodeURIComponent(code), {
                method: 'GET',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {'Accept': 'application/json'}
            });
            if (!response.ok) throw new Error('CDD_PREVIEW_HTTP_UNAVAILABLE');
            var data = await response.json();
            if (currentRequest !== request || !dialog.isConnected) return;
            description.textContent = typeof data.description === 'string' ? data.description : '';
            if (typeof data.title === 'string' && data.title.trim()) {
                dialog.querySelector('#cdd-tastet-heading').textContent = data.title;
            }
            if (typeof data.videoId !== 'string' || !displayVideo(media, data.videoId)) {
                // Historical courses without a video show their image and description.
                displayPoster(media, poster);
            }
        } catch (_) {
            if (currentRequest === request) {
                description.textContent = 'No s’ha pogut carregar el tastet. Pots consultar la informació del curs.';
            }
        }
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;
        var trigger = event.target.closest('.cdd-tastet-trigger');
        if (trigger) {
            event.preventDefault();
            openPreview(trigger);
            return;
        }
        if (modal && event.target.closest('#cdd-tastet-modal .modal-close')) {
            event.preventDefault();
            closeModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!(event.target instanceof Element)) return;
        if (event.key === 'Escape' && modal && modal.classList.contains('show')) {
            closeModal();
            return;
        }
        var heading = event.target.closest('.cdd-faq-heading[role="button"]');
        if (heading && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            heading.click(); // Bootstrap handles collapsed class / aria-expanded.
        }
    });
}());
