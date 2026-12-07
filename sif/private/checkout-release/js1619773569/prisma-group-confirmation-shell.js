/* UC118 academic GRUP receipt: the real PrisMa WEB header/footer on PAY.
 * This file is strictly visual. Never read the confirmation token, submit
 * an enrollment, open a payment session or access fiscal data.
 */
(() => {
    'use strict';
    const header = document.getElementById('prisma-group-header');
    const footer = document.getElementById('prisma-group-footer');
    if (!header || !footer) return;

    async function mountOriginal(target, endpoint, expectedSelector) {
        try {
            const response = await fetch(endpoint, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                referrerPolicy: 'no-referrer',
                headers: {'Accept': 'text/html'}
            });
            if (!response.ok) return;
            const html = await response.text();
            if (typeof html !== 'string' || html.length === 0 || html.length > 160000) return;

            // The HTML is produced by the existing same-origin PrisMa endpoint,
            // not by the token-bearing academic AJAX or by a user-supplied value.
            const template = document.createElement('template');
            template.innerHTML = html;
            if (!template.content.querySelector(expectedSelector)) return;
            template.content.querySelectorAll('script,iframe,object,embed').forEach(node => node.remove());
            template.content.querySelectorAll('*').forEach(node => {
                Array.from(node.attributes).forEach(attribute => {
                    const name = attribute.name.toLowerCase();
                    if (name.startsWith('on') || (['href', 'src', 'action'].includes(name)
                        && /^\s*(?:javascript|data):/i.test(attribute.value))) {
                        node.removeAttribute(attribute.name);
                    }
                });
            });

            if (target === header) {
                // On PAY the Campus is reached via the existing public nav link;
                // never embed a credential-entry form on the receipt.
                template.content.querySelector('#modalLoginForm')?.remove();
            } else {
                // PAY is not WEB's newsletter endpoint. Keep the real original
                // footer, contact data and links without a nonfunctional form.
                const newsletter = template.content.querySelector('.form-footer');
                if (newsletter) {
                    const newsletterTitle = newsletter.parentElement?.querySelector('.seccio.titol');
                    if (newsletterTitle && /butllet/i.test(newsletterTitle.textContent || '')) {
                        newsletterTitle.remove();
                    }
                    newsletter.remove();
                }
                template.content.querySelector('#cntCookies')?.remove();
            }

            target.replaceChildren(template.content);
        } catch (_) {
            // Keep the accessible branded fallback if WEB DB or PAY gateway
            // cannot render the public page shell. Academic content is intact.
        }
    }

    void Promise.allSettled([
        mountOriginal(header, '/ajax/mostrar_header_2.php', '.prisma-header'),
        mountOriginal(footer, '/ajax/mostrar_footer_2.php', '.prisma-footer-content')
    ]);

    function setNavOpen(open) {
        const nav = header.querySelector('#sideNavPrisma');
        const close = header.querySelector('#boto-tancar');
        if (!nav || !close) return;
        nav.style.width = open ? 'min(86vw, 310px)' : '0';
        close.style.display = open ? 'block' : 'none';
        close.setAttribute('aria-label', 'Tanca el menú');
        const toggle = header.querySelector('.navbar-toggle');
        toggle?.setAttribute('aria-expanded', String(open));
    }

    header.addEventListener('click', event => {
        const open = event.target.closest('.navbar-toggle');
        const close = event.target.closest('#boto-tancar');
        if (!open && !close) return;
        event.preventDefault();
        event.stopPropagation();
        setNavOpen(Boolean(open));
    }, true);
    header.addEventListener('keydown', event => {
        if (event.key === 'Escape') setNavOpen(false);
        if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('#boto-tancar')) {
            event.preventDefault();
            setNavOpen(false);
        }
    });

    footer.addEventListener('click', event => {
        const accordion = event.target.closest('.accordion-footer');
        if (!accordion || window.innerWidth > 600) return;
        const panel = accordion.nextElementSibling;
        if (!panel?.classList.contains('panel')) return;
        event.preventDefault();
        const isOpen = panel.style.display === 'block';
        panel.style.display = isOpen ? 'none' : 'block';
        accordion.setAttribute('aria-expanded', String(!isOpen));
        accordion.classList.toggle('active', !isOpen);
    });
})();
