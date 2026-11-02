/* WEB-DEV CDD: local, same-origin presentational shell. No legacy WWW scripts. */
(function () {
    'use strict';

    function initializeHeader() {
        var mobile = window.matchMedia('(max-width:768px)').matches;
        document.querySelectorAll('.prisma-header .navbar-nav > li').forEach(function (item) {
            item.classList.toggle('mobile', mobile);
            item.classList.toggle('computer', !mobile);
        });
        var close = document.querySelector('.prisma-header .closebtn');
        if (close) {
            var nav = document.querySelector('.prisma-header .navbarPrisma');
            var isOpen = !!(nav && nav.style.width === '270px');
            close.style.display = isOpen ? 'block' : 'none';
            close.setAttribute('aria-label', 'Tanca el menú');
            close.setAttribute('tabindex', isOpen ? '0' : '-1');
        }
        var toggle = document.querySelector('.prisma-header .navbar-toggle');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    }

    function initializeFooter() {
        var mobile = window.matchMedia('(max-width:575px)').matches;
        document.querySelectorAll('.prisma-footer .accordion-footer').forEach(function (button) {
            var panel = button.nextElementSibling;
            if (!panel || !panel.classList.contains('panel')) return;
            if (!mobile) {
                panel.hidden = false;
                button.classList.remove('active');
            } else if (!button.classList.contains('active')) {
                panel.hidden = true;
            }
            button.setAttribute('aria-expanded', String(!panel.hidden));
        });
        hideCookieNotice();
    }

    function cookieAccepted() {
        try { return window.localStorage.getItem('acceptCookies') === 'true'; }
        catch (_) { return false; }
    }

    function hideCookieNotice() {
        var notice = document.getElementById('cntCookies');
        if (notice && cookieAccepted()) notice.hidden = true;
    }

    function acceptCookies() {
        try { window.localStorage.setItem('acceptCookies', 'true'); } catch (_) { /* no storage */ }
        var notice = document.getElementById('cntCookies');
        if (notice) notice.hidden = true;
        // No analytics scripts are loaded on this staged read-only page.
    }

    function toggleNav(open) {
        var nav = document.querySelector('.navbarPrisma');
        var close = document.querySelector('.closebtn');
        if (nav) nav.style.width = open ? '270px' : '0';
        if (close) close.style.display = open ? 'block' : 'none';
        document.body.style.overflowY = open ? 'hidden' : '';
        var toggle = document.querySelector('.prisma-header .navbar-toggle');
        if (toggle) toggle.setAttribute('aria-expanded', String(open));
        if (close) close.setAttribute('tabindex', open ? '0' : '-1');
    }

    function reportNewsletter(success, message) {
        var footer = document.querySelector('footer');
        if (!footer) return;
        var target = footer.querySelector('.cdd-newsletter-status');
        if (!target) {
            target = document.createElement('p');
            target.className = 'cdd-newsletter-status';
            target.setAttribute('role', 'status');
            target.setAttribute('aria-live', 'polite');
            var container = footer.querySelector('.form-footer') || footer;
            container.insertAdjacentElement('afterend', target);
        }
        target.textContent = message;
        var modalSelector = success ? '#modalOK' : '#modalError';
        var bodySelector = success ? '#modalOkBody' : '#modalErrorBody';
        var modalBody = document.querySelector(bodySelector);
        if (modalBody && window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
            modalBody.textContent = message;
            window.jQuery(modalSelector).modal('show');
        }
    }

    async function requestNewsletter() {
        var field = document.getElementById('adreca-electronica');
        var button = document.getElementById('news');
        if (!field || !button || button.disabled) return;
        var email = field.value.trim();
        if (email.length < 3 || email.length > 100 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            reportNewsletter(false, 'Introdueix una adreça electrònica vàlida.');
            return;
        }
        var trap = document.getElementById('butlletiSpam');
        button.disabled = true;
        try {
            // Explicit user-initiated request to the separately reviewed POST
            // endpoint; no subscription is active until email confirmation.
            var response = await fetch('/ajax/mailingNou.php', {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'Accept': 'text/plain'
                },
                body: new URLSearchParams({correu: email, comprova: trap ? trap.value : ''}).toString()
            });
            var result = (await response.text()).trim();
            if (!response.ok || result !== 'ok') throw new Error('NEWSLETTER_NOT_AVAILABLE');
            reportNewsletter(true, 'Sol·licitud registrada. Revisa el correu electrònic per confirmar la subscripció.');
        } catch (_) {
            reportNewsletter(false, 'No s’ha pogut tramitar la sol·licitud. Torna-ho a provar més tard.');
        } finally {
            button.disabled = false;
        }
    }

    async function loadPart(selector, url, requiredClass) {
        var element = document.querySelector(selector);
        if (!element) return;
        try {
            var response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {'Accept': 'text/html'}
            });
            if (!response.ok) throw new Error('SHELL_HTTP_ERROR');
            var html = await response.text();
            var parsed = new DOMParser().parseFromString(html, 'text/html');
            if (!parsed.querySelector('.' + requiredClass)) throw new Error('SHELL_CONTENT_INVALID');
            // The partial is owned by this WEB host. Its historical inline
            // event handlers are blocked by CSP; actions below are delegated.
            element.innerHTML = html;
            if (selector === 'header') initializeHeader();
            if (selector === 'footer') initializeFooter();
        } catch (_) {
            // Preserve the server-rendered fallback links, never show a blank page.
            element.setAttribute('data-shell-fallback', 'true');
        }
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;
        var target = event.target;
        if (target.closest('#cntCookies button')) {
            event.preventDefault(); acceptCookies(); return;
        }
        if (target.closest('#news')) {
            event.preventDefault(); requestNewsletter(); return;
        }
        if (target.closest('.navbar-toggle')) {
            event.preventDefault(); toggleNav(true); return;
        }
        if (target.closest('.closebtn')) {
            event.preventDefault(); toggleNav(false); return;
        }
        var heading = target.closest('.prisma-footer .accordion-footer');
        if (heading && window.matchMedia('(max-width:575px)').matches) {
            event.preventDefault();
            var panel = heading.nextElementSibling;
            if (panel && panel.classList.contains('panel')) {
                panel.hidden = !panel.hidden;
                heading.classList.toggle('active', !panel.hidden);
                heading.setAttribute('aria-expanded', String(!panel.hidden));
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.target && event.target.id === 'adreca-electronica') {
            event.preventDefault(); requestNewsletter();
        }
    });

    document.addEventListener('focusin', function (event) {
        var target = event.target;
        if (target && target.matches && target.matches('.form-footer #adreca-electronica')) {
            var label = document.querySelector('.form-footer label[for="adreca-electronica"]');
            if (label) label.classList.add('active');
        }
        if (target && target.matches && target.matches('.prisma-header .md-form .form-control')) {
            var label = target.parentElement && target.parentElement.querySelector('label');
            if (label) label.classList.add('active');
        }
    });
    document.addEventListener('focusout', function (event) {
        var target = event.target;
        if (target && target.matches && target.matches('.form-footer #adreca-electronica') && !target.value.trim()) {
            var label = document.querySelector('.form-footer label[for="adreca-electronica"]');
            if (label) label.classList.remove('active');
        }
        if (target && target.matches && target.matches('.prisma-header .md-form .form-control') && !target.value.trim()) {
            var label = target.parentElement && target.parentElement.querySelector('label');
            if (label) label.classList.remove('active');
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') toggleNav(false);
        if ((event.key === 'Enter' || event.key === ' ') && event.target && event.target.classList &&
            event.target.classList.contains('closebtn')) {
            event.preventDefault(); toggleNav(false);
        }
    });

    function start() {
        loadPart('header', '/ajax/mostrar_header_2.php', 'prisma-header');
        loadPart('footer', '/ajax/mostrar_footer_2.php', 'prisma-footer-content');
        window.addEventListener('resize', function () {
            initializeHeader();
            initializeFooter();
        }, {passive:true});
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
}());
