/* Single public WEB course/pack summary controller; no navigation/footer ownership. */
(function () {
    'use strict';

    var activeModal = null;
    var restoreFocus = null;
    var backdrop = null;
    var requestVersion = 0;
    var initialMedia = new WeakMap();
    var nativeFallback = false;

    function enabled() {
        return ['web-dev.prisma.cat', 'web-pre.prisma.cat', 'www.prisma.cat', 'prisma.cat'].includes(window.location.hostname);
    }

    function validCode(code) {
        return typeof code === 'string' && /^[A-Za-z0-9_-]{1,32}$/.test(code);
    }

    function typeValue(type) {
        return String(type) === '1' || type === 'pack' ? '1' : '0';
    }

    function entryId(code) {
        return 'veure_tastet_' + code;
    }

    // CDD and profile cards are clipped two-column flex rows. Feedback belongs
    // AFTER the card so it cannot shift the centered image overlay button.
    function feedbackNode(trigger, create) {
        if (!(trigger instanceof Element)) return null;
        var card = trigger.closest('.curs-cdd-container,.curs-perfil-container');
        if (card) {
            var next = card.nextElementSibling;
            if (next && next.classList.contains('prisma-summary-feedback')) return next;
            if (!create) return null;
            var status = document.createElement('p');
            status.className = 'prisma-summary-feedback';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            card.insertAdjacentElement('afterend', status);
            return status;
        }
        var parent = trigger.closest('.prisma-related-course,.prisma-course,.tastet-related-course') || trigger.parentElement;
        if (!parent) return null;
        var existing = parent.querySelector('.prisma-summary-feedback');
        if (existing || !create) return existing;
        var node = document.createElement('p');
        node.className = 'prisma-summary-feedback';
        node.setAttribute('role', 'status');
        node.setAttribute('aria-live', 'polite');
        parent.appendChild(node);
        return node;
    }

    function createFeedback(trigger, message) {
        var node = feedbackNode(trigger, true);
        if (node) node.textContent = message;
    }

    function clearFeedback(trigger) {
        var node = feedbackNode(trigger, false);
        if (node) node.remove();
    }


    function setupModal(modal) {
        if (modal.dataset.prismaSummaryReady !== '1') {
            modal.dataset.prismaSummaryReady = '1';
            var media = modal.querySelector('.summary-media');
            if (media) {
                initialMedia.set(media, Array.from(media.childNodes, function (node) {
                    return node.cloneNode(true);
                }));
            }
        }
        var $ = window.jQuery;
        if ($ && $.fn && $.fn.modal && modal.dataset.prismaSummaryJQueryBound !== '1') {
            modal.dataset.prismaSummaryJQueryBound = '1';
            // Bootstrap 4 emits jQuery events, not native CustomEvents.
            $(modal).on('hide.bs.modal', function () { stopVideo(modal); });
            $(modal).on('hidden.bs.modal', function () {
                stopVideo(modal);
                restoreFocusToTrigger();
                if (activeModal === modal) activeModal = null;
            });
        }
    }

    function restoreFocusToTrigger() {
        if (restoreFocus && restoreFocus.isConnected) {
            restoreFocus.focus({preventScroll: true});
        }
        restoreFocus = null;
    }

    function stopVideo(modal) {
        var media = modal && modal.querySelector('.summary-media');
        if (!media) return;
        // Removing the iframe, not rewriting its src, stops playback reliably.
        media.querySelectorAll('iframe').forEach(function (frame) { frame.remove(); });
        var original = initialMedia.get(media);
        if (original && !media.querySelector('[data-summary-video]')) {
            media.replaceChildren.apply(media, original.map(function (node) {
                return node.cloneNode(true);
            }));
        }
    }

    function show(modal, trigger) {
        var $ = window.jQuery;
        if (activeModal && activeModal !== modal) close(activeModal);
        activeModal = modal;
        restoreFocus = trigger instanceof Element ? trigger : document.activeElement;
        setupModal(modal);
        if ($ && $.fn && $.fn.modal) {
            nativeFallback = false;
            $(modal).modal('show');
            return;
        }
        nativeFallback = true;
        backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop fade show';
        document.body.appendChild(backdrop);
        modal.classList.add('show');
        modal.style.display = 'block';
        modal.setAttribute('aria-hidden', 'false');
        modal.setAttribute('aria-modal', 'true');
        document.body.classList.add('modal-open');
        var closeButton = modal.querySelector('.modal-close');
        if (closeButton) closeButton.focus();
    }

    function close(modal) {
        if (!modal) return;
        var $ = window.jQuery;
        if (!nativeFallback && $ && $.fn && $.fn.modal) {
            $(modal).modal('hide');
            // hide.bs.modal is fired before the fade animation finishes.
            return;
        }
        stopVideo(modal);
        modal.classList.remove('show');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        modal.removeAttribute('aria-modal');
        if (backdrop) {
            backdrop.remove();
            backdrop = null;
        }
        document.body.classList.remove('modal-open');
        activeModal = null;
        restoreFocusToTrigger();
    }

    async function open(code, type, scope, trigger) {
        if (!enabled()) return false;
        code = String(code || '');
        var idType = typeValue(type);
        scope = scope === 'cdd' ? 'cdd' : (scope === 'profile' ? 'profile' : (scope === 'tastet' ? 'tastet' : 'catalog'));
        if (!validCode(code) || (idType === '1' && !/^[1-9][0-9]{0,9}$/.test(code))
            || ((scope === 'cdd' || scope === 'profile' || scope === 'tastet') && idType !== '0')) {
            createFeedback(trigger, 'No es pot obrir el resum: codi de curs no vàlid.');
            return false;
        }
        var isCddCard = trigger instanceof Element &&
            !!trigger.closest('.curs-cdd-container');
        var isProfileCard = trigger instanceof Element &&
            !!trigger.closest('.curs-perfil-container');
        var token = ++requestVersion;
        // Old HTML used "veure_tastet_CODE", retained for legacy selectors.
        var modal = document.getElementById(entryId(code));
        var requestedKind = idType === '1' ? 'pack' : 'course';
        if (modal && modal.classList.contains('prisma-summary-modal') &&
            modal.dataset.summaryKind !== requestedKind) {
            // Course and pack can theoretically have the same short identifier.
            if (activeModal === modal) close(modal);
            modal.remove();
            modal = null;
        }
        if (modal && modal.classList.contains('prisma-summary-modal') &&
            modal.dataset.summaryKind === requestedKind) {
            clearFeedback(trigger);
            show(modal, trigger);
            return true;
        }
        if (isCddCard || isProfileCard) createFeedback(trigger, 'Carregant el resum del curs…');
        var serverDiagnostic = '';
        try {
            var params = new URLSearchParams({codi: code, tipus: idType, scope: scope});
            var response = await fetch('/ajax/mostrar_tastet.php?' + params.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {'Accept': 'text/html'}
            });
            if (!response.ok) {
                // The PHP endpoint exposes only typed, non-sensitive error
                // codes in WEB-DEV. Never render response text or SQL details.
                var responseDiagnostic = response.headers &&
                    typeof response.headers.get === 'function'
                    ? response.headers.get('X-Prisma-Summary-Diagnostic') : '';
                if (/^WEB_SUMMARY_[A-Z0-9_]{2,90}$/.test(responseDiagnostic || '')) {
                    serverDiagnostic = responseDiagnostic;
                }
                throw new Error('SUMMARY_HTTP_' + response.status);
            }
            var html = await response.text();
            if (token !== requestVersion) return false;
            var parsed = new DOMParser().parseFromString(html, 'text/html');
            var imported = parsed.querySelector('.prisma-summary-modal');
            if (!imported || imported.id !== entryId(code)
                || imported.dataset.summaryKind !== (idType === '1' ? 'pack' : 'course')
                || imported.querySelector('script,iframe,form,object')) {
                throw new Error('SUMMARY_MARKUP_INVALID');
            }
            if (modal && !modal.classList.contains('prisma-summary-modal')) {
                throw new Error('SUMMARY_ID_COLLISION');
            }
            modal = document.importNode(imported, true);
            document.body.appendChild(modal);
            clearFeedback(trigger);
            show(modal, trigger);
            return true;
        } catch (error) {
            if (token === requestVersion) {
                // Every failure now has an actionable category, not just the
                // HTTP errors. Do not expose arbitrary exceptions or PHP body.
                var reason = String(error && error.message || '');
                var match = /^SUMMARY_HTTP_([0-9]{3})$/.exec(reason);
                var detail = '';
                if (match) {
                    detail = ' (HTTP ' + match[1] +
                        (serverDiagnostic ? ', ' + serverDiagnostic : '') + ')';
                } else if (reason === 'SUMMARY_MARKUP_INVALID') {
                    detail = ' (el servidor ha retornat un HTML inesperat)';
                } else if (reason === 'SUMMARY_ID_COLLISION') {
                    detail = ' (conflicte amb un altre modal)';
                } else if (error instanceof TypeError) {
                    detail = ' (error de connexió o de JavaScript)';
                } else {
                    detail = ' (error de visualització)';
                }
                createFeedback(trigger, 'No s’ha pogut carregar el resum' + detail +
                    '. Pots obrir la fitxa del curs.');
            }
            return false;
        }
    }

    function playVideo(button) {
        var media = button.closest('.summary-media');
        if (!media || !activeModal || !activeModal.contains(media)) return;
        var code = button.getAttribute('data-summary-video') || '';
        if (!/^[a-zA-Z0-9_-]{11}$/.test(code)) return;
        var iframe = document.createElement('iframe');
        iframe.className = 'summary-video w-100 border-0';
        iframe.title = 'Vídeo de presentació del curs';
        iframe.src = 'https://www.youtube-nocookie.com/embed/' + code + '?autoplay=1&rel=0';
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        iframe.allow = 'autoplay; encrypted-media; picture-in-picture';
        iframe.allowFullscreen = true;
        media.replaceChildren(iframe);
    }

    document.addEventListener('click', function (event) {
        if (!enabled() || !(event.target instanceof Element)) return;
        var target = event.target;
        var play = target.closest('.prisma-summary-modal [data-summary-video]');
        if (play) {
            event.preventDefault();
            playVideo(play);
            return;
        }
        // Original Video::mostrarVideoTastet also played on poster click.
        // The central button remains available for keyboard activation.
        var poster = target.closest('.prisma-summary-modal .summary-media.has-video .summary-poster');
        if (poster) {
            var posterMedia = poster.closest('.summary-media');
            var posterPlay = posterMedia && posterMedia.querySelector('[data-summary-video]');
            if (posterPlay) {
                event.preventDefault();
                playVideo(posterPlay);
                return;
            }
        }
        var closeButton = target.closest('.prisma-summary-modal .modal-close');
        if (closeButton) {
            event.preventDefault();
            event.stopPropagation();
            close(closeButton.closest('.prisma-summary-modal'));
            return;
        }
        if (nativeFallback && activeModal && target === activeModal) {
            close(activeModal);
            return;
        }
        // El tastet reutilitza el resum genèric de cursos. Els enllaços
        // mantenen la navegació normal si no es carrega el JS.
        var tastetPreview = target.closest('.tastet-course-preview-trigger');
        if (tastetPreview) {
            var isImage = tastetPreview.classList.contains('tastet-course-image-link');
            if (isImage && !window.matchMedia('(min-width:768px)').matches) return;
            var courseCode = tastetPreview.getAttribute('data-codi');
            if (validCode(courseCode)) {
                event.preventDefault();
                open(courseCode, '0', 'tastet', tastetPreview);
            }
            return;
        }
        var trigger = target.closest('.cdd-tastet-trigger');
        if (trigger) {
            event.preventDefault();
            // The course is already validated as public CDD by the server-rendered
            // catalog. Reuse the exact same summary request as the generic lists.
            open(trigger.getAttribute('data-codi'), '0', 'catalog', trigger);
            return;
        }
        // Preserve legacy desktop behaviour: clicking the CDD cover opens
        // the same shared summary; on phones it remains a normal course link.
        var photo = target.closest('.cdd-card-photo');
        if (photo && window.matchMedia('(min-width:768px)').matches) {
            var card = photo.closest('.curs-cdd-container');
            var codeTrigger = card && card.querySelector('.cdd-tastet-trigger');
            if (codeTrigger) {
                event.preventDefault();
                open(codeTrigger.getAttribute('data-codi'), '0', 'catalog', photo);
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!enabled()) return;
        if (event.key === 'Escape' && activeModal) {
            event.preventDefault();
            close(activeModal);
            return;
        }
        if (nativeFallback && activeModal && event.key === 'Tab') {
            var controls = Array.from(activeModal.querySelectorAll(
                'a[href],button:not([disabled]),[tabindex]:not([tabindex="-1"])'
            ));
            if (!controls.length) return;
            var first = controls[0], last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault(); first.focus();
            }
        }
    });

    window.PrismaSummary = {
        enabled: enabled,
        open: open
    };
}());
