/* One public WEB-DEV shell for informational pages.
 * Navbar markup is owned by /ajax/mostrar_header_2.php (server-rendered).
 * Footer markup is owned by /ajax/mostrar_footer_2.php (same-origin GET).
 * No legacy WWW scripts, PAY endpoints or automatic write requests.
 */
(function () {
    'use strict';

    function cookieAccepted() {
        try { return window.localStorage.getItem('acceptCookies') === 'true'; }
        catch (_) { return false; }
    }

    function hideCookieNotice() {
        var notice = document.getElementById('cntCookies');
        if (notice && cookieAccepted()) notice.hidden = true;
    }

    function acceptCookies() {
        try { window.localStorage.setItem('acceptCookies', 'true'); }
        catch (_) { /* user may disable local storage */ }
        var notice = document.getElementById('cntCookies');
        if (notice) notice.hidden = true;
        // No analytics scripts or consent updates are loaded by this shell.
    }

    function toggleNav(open) {
        var nav = document.querySelector('.navbarPrisma');
        var close = document.querySelector('.closebtn');
        if (nav) nav.style.width = open ? '270px' : '0';
        if (close) close.style.display = open ? 'block' : 'none';
        document.body.style.overflowY = open ? 'hidden' : '';
        var button = document.querySelector('.navbar-toggle');
        if (button) button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function updateFooterPanels() {
        var compact = window.matchMedia('(max-width:575px)').matches;
        document.querySelectorAll('.prisma-footer .accordion-footer').forEach(function (button) {
            var panel = button.nextElementSibling;
            if (!panel || !panel.classList.contains('panel')) return;
            if (!compact) {
                panel.hidden = false;
                button.classList.remove('active');
            } else if (button.dataset.shellInitialized !== 'yes') {
                panel.hidden = true;
                button.classList.remove('active');
            }
            button.dataset.shellInitialized = compact ? 'yes' : 'no';
        });
    }

    function reportNewsletter(message, success) {
        var footer = document.querySelector('footer');
        if (!footer) return;
        var status = footer.querySelector('.prisma-newsletter-status');
        if (!status) {
            status = document.createElement('p');
            status.className = 'prisma-newsletter-status';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            (footer.querySelector('.form-footer') || footer).insertAdjacentElement('afterend', status);
        }
        status.textContent = message;
        var selector = success ? '#modalOkBody' : '#modalErrorBody';
        var modalBody = document.querySelector(selector);
        if (modalBody) modalBody.textContent = message;
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
            window.jQuery(success ? '#modalOK' : '#modalError').modal('show');
        }
    }

    async function requestNewsletter() {
        var field = document.getElementById('adreca-electronica');
        var button = document.getElementById('news');
        if (!field || !button || button.disabled) return;
        var email = field.value.trim();
        if (email.length < 3 || email.length > 100 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            reportNewsletter('Introdueix una adreça electrònica vàlida.', false);
            return;
        }
        var trap = document.getElementById('butlletiSpam');
        button.disabled = true;
        try {
            // User-initiated only. The separate endpoint handles consent and
            // confirmation; this script cannot activate a subscription.
            var response = await fetch('/ajax/mailingNou.php', {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'Accept': 'text/plain'
                },
                body: new URLSearchParams({
                    correu: email,
                    comprova: trap ? trap.value : ''
                }).toString()
            });
            if (!response.ok || (await response.text()).trim() !== 'ok') {
                throw new Error('NEWSLETTER_NOT_AVAILABLE');
            }
            reportNewsletter('Sol·licitud registrada. Revisa el correu electrònic per confirmar-la.', true);
        } catch (_) {
            reportNewsletter('No s’ha pogut tramitar la sol·licitud.', false);
        } finally {
            button.disabled = false;
        }
    }

    async function loadFooter() {
        var footer = document.querySelector('footer.prisma-footer');
        if (!footer) return;
        try {
            var response = await fetch('/ajax/mostrar_footer_2.php', {
                method: 'GET',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {'Accept': 'text/html'}
            });
            if (!response.ok) throw new Error('FOOTER_HTTP_UNAVAILABLE');
            var markup = await response.text();
            var parsed = new DOMParser().parseFromString(markup, 'text/html');
            if (!parsed.querySelector('.prisma-footer-content')) {
                throw new Error('FOOTER_MARKUP_INVALID');
            }
            footer.innerHTML = markup;
            hideCookieNotice();
            updateFooterPanels();
        } catch (_) {
            // The shared footer is a best-effort enhancement. Keep the
            // server-rendered legal/privacy links when the DB is unavailable.
            footer.setAttribute('data-shell-fallback', 'true');
        }
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;
        var target = event.target;
        if (target.closest('#cntCookies button')) {
            event.preventDefault();
            acceptCookies();
            return;
        }
        if (target.closest('#news')) {
            event.preventDefault();
            requestNewsletter();
            return;
        }
        if (target.closest('.navbar-toggle')) {
            event.preventDefault();
            toggleNav(true);
            return;
        }
        if (target.closest('.closebtn')) {
            event.preventDefault();
            toggleNav(false);
            return;
        }
        var heading = target.closest('.prisma-footer .accordion-footer');
        if (heading && window.matchMedia('(max-width:575px)').matches) {
            event.preventDefault();
            var panel = heading.nextElementSibling;
            if (panel && panel.classList.contains('panel')) {
                panel.hidden = !panel.hidden;
                heading.classList.toggle('active', !panel.hidden);
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        // The legacy FAQ uses clickable div.panel-heading controls. Make
        // them keyboard-usable without changing their original visual markup.
        var faqHeading = event.target instanceof Element
            ? event.target.closest('#accordion .panel-heading[data-toggle="collapse"]')
            : null;
        if (faqHeading && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            faqHeading.click();
            return;
        }
        if (event.key === 'Enter' && event.target && event.target.id === 'adreca-electronica') {
            event.preventDefault();
            requestNewsletter();
        }
        if (event.key === 'Escape') toggleNav(false);
    });

    function start() {
        loadFooter();
        window.addEventListener('resize', updateFooterPanels);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
}());
