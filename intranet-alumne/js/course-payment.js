'use strict';

const coursePaymentEndpoint = new URL('../ajax/cursos/obtenirUrlPagament.php', document.currentScript.src);
const coursePaymentContext = new URL('contextPagament.php', coursePaymentEndpoint);
const coursePaymentPage = new URL('../../pagaments-cursos.php', coursePaymentEndpoint);
let coursePaymentOriginRequest;

async function coursePaymentOrigin() {
    const configured = document.body.dataset.payOrigin;
    if (configured) {
        if (!/^https:\/\/pay(?:-dev|-pre|-test)?\.prisma\.cat$/.test(configured)) {
            throw new Error('ACCESS_UNAVAILABLE');
        }
        return configured;
    }
    // Existing Meus cursos does not have a PAY-origin attribute. Resolve the
    // environment from the authenticated server, never from a query parameter.
    if (!coursePaymentOriginRequest) {
        coursePaymentOriginRequest = fetch(coursePaymentContext, {
            credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}
        }).then(async response => {
            if (!response.ok) throw new Error('ACCESS_UNAVAILABLE');
            const context = await response.json();
            if (context.ok !== true || !/^https:\/\/pay(?:-dev|-pre|-test)?\.prisma\.cat$/.test(context.payOrigin)) {
                throw new Error('ACCESS_UNAVAILABLE');
            }
            return context.payOrigin;
        }).catch(error => { coursePaymentOriginRequest = undefined; throw error; });
    }
    return coursePaymentOriginRequest;
}

function addCoursePaymentNavigation() {
    const container = document.querySelector('#content-page') || document.querySelector('.mainpanel');
    if (!container || container.querySelector('[data-uc106-navigation]')) return;
    const navigation = document.createElement('nav');
    navigation.setAttribute('data-uc106-navigation', '1');
    navigation.setAttribute('aria-label', 'Pagaments dels cursos');
    const link = document.createElement('a');
    link.href = coursePaymentPage.href;
    link.textContent = 'Pagaments dels meus cursos';
    navigation.appendChild(link);
    container.prepend(navigation);
}
addCoursePaymentNavigation();
new MutationObserver(addCoursePaymentNavigation).observe(document.documentElement, {childList: true, subtree: true});

// Also binds the original pay-IDPAG-TYPE buttons when installed on Meus cursos.
document.addEventListener('click', async function (event) {
    const button = event.target.closest && event.target.closest('.payInsc');
    if (!button) return;
    const hasOwnIdpag = Object.prototype.hasOwnProperty.call(button.dataset, 'idpag');
    const legacyParts = (button.id || '').split('-');
    // Only explicitly typed CURS buttons (I/R), or our standalone page's
    // data-idpag buttons, are handled. Unknown legacy products keep their JS.
    if (button.id) {
        if (legacyParts.length !== 3 || legacyParts[0] !== 'pay'
            || !['I', 'R'].includes(legacyParts[2])) return;
    } else if (!hasOwnIdpag) {
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    if (button.dataset.paymentBusy === '1') return;
    const legacyIdpag = button.id ? legacyParts[1] : null;
    const ownIdpag = hasOwnIdpag ? button.dataset.idpag : null;
    // Never let a second, conflicting DOM attribute silently select a
    // different course from the one named by the legacy typed button.
    const raw = legacyIdpag === null ? ownIdpag : legacyIdpag;
    const inconsistentSelection = legacyIdpag !== null
        && hasOwnIdpag && ownIdpag !== legacyIdpag;
    const message = document.getElementById('course-payment-message');
    const fail = () => {
        const text = 'No es pot obrir aquest pagament. Torna als teus cursos o contacta amb secretaria.';
        if (message) message.textContent = text;
        else window.alert(text);
    };
    if (inconsistentSelection || !/^[1-9][0-9]*$/.test(raw || '')) { fail(); return; }
    button.dataset.paymentBusy = '1';
    button.disabled = true;
    if (message) message.textContent = 'Obrint el pagament…';
    try {
        const expectedOrigin = await coursePaymentOrigin();
        const endpoint = new URL(coursePaymentEndpoint);
        endpoint.searchParams.set('idPag', raw);
        const response = await fetch(endpoint, {
            credentials: 'same-origin', cache: 'no-store',
            headers: {Accept: 'application/json'},
            // IDPAG is the sole browser selector, the server verifies ownership.
        });
        if (!response.ok) throw new Error('ACCESS_UNAVAILABLE');
        const result = await response.json();
        const target = new URL(result.url);
        if (result.ok !== true || !target.hash.startsWith('#v1.' + raw + '.') || target.origin !== expectedOrigin
            || target.username || target.password || target.search || target.pathname !== '/pagament/'
            || !/^#v1\.[1-9][0-9]*\.[1-9][0-9]*\.[1-9][0-9]*\.[A-Za-z0-9_-]{43}$/.test(target.hash)) {
            throw new Error('ACCESS_UNAVAILABLE');
        }
        window.location.assign(target.href);
    } catch (error) { fail(); }
    finally { delete button.dataset.paymentBusy; button.disabled = false; }
}, true);
