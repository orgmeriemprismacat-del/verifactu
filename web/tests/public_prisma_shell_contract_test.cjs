#!/usr/bin/env node
'use strict';
// No network or DB: guard that every staged public PHP entrypoint uses
// the one canonical WEB header and does not widen its existing route flag.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const inc = path.join(root, 'app/inc');
const classes = [
    'PublicAccreditationDetailPage.php',
    'PublicAuthorDetailPage.php',
    'PublicCatalogReadOnlyPage.php',
    'PublicContactPage.php',
    'PublicContestsReadOnlyPage.php',
    'PublicDiscountInformationPage.php',
    'PublicGenericContentPage.php',
    'PublicJornadesReadOnlyPage.php',
    'PublicMeetingsReadOnlyPage.php',
    'PublicPeopleListPage.php',
    'PublicProfilesReadOnlyPage.php',
    'PublicSummerCatalogPage.php',
    'PublicTastetsReadOnlyPage.php',
    'PublicTutorDetailPage.php',
    'PublicWorkshopsListPage.php',
];
const originalFlags = new Map([
    ['PublicAccreditationDetailPage.php','WEB_ACCREDITATION_DETAIL_ENABLED'],
    ['PublicAuthorDetailPage.php','WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED'],
    ['PublicCatalogReadOnlyPage.php','WEB_CATALOG_READ_ONLY_ENABLED'],
    ['PublicContactPage.php','WEB_CONTACT_READ_ONLY_ENABLED'],
    ['PublicContestsReadOnlyPage.php','WEB_CONTESTS_READ_ONLY_ENABLED'],
    ['PublicDiscountInformationPage.php','WEB_DISCOUNT_INFO_ENABLED'],
    ['PublicGenericContentPage.php','WEB_GENERIC_PAGES_ENABLED'],
    ['PublicJornadesReadOnlyPage.php','WEB_JORNADES_READ_ONLY_ENABLED'],
    ['PublicMeetingsReadOnlyPage.php','WEB_MEETINGS_READ_ONLY_ENABLED'],
    ['PublicPeopleListPage.php','WEB_PEOPLE_LIST_ENABLED'],
    ['PublicProfilesReadOnlyPage.php','WEB_PROFILES_READ_ONLY_ENABLED'],
    ['PublicSummerCatalogPage.php','WEB_SUMMER_CATALOG_READ_ONLY_ENABLED'],
    ['PublicTastetsReadOnlyPage.php','WEB_TASTETS_READ_ONLY_ENABLED'],
    ['PublicTutorDetailPage.php','WEB_TUTOR_DETAIL_READ_ONLY_ENABLED'],
    ['PublicWorkshopsListPage.php','WEB_WORKSHOPS_READ_ONLY_ENABLED']
]);
let count = 0;
for (const filename of classes) {
    const source = fs.readFileSync(path.join(inc, filename), 'utf8');
    assert.match(source, /PublicPrismaShell::csp\(/, filename + ': CSP');
    assert.match(source, /PublicPrismaShell::decorate\(/, filename + ': actual shell');
    assert.match(source, /PublicPrismaShell\.php/, filename + ': shared class');
    assert.match(source, /getenv\('SIF_ENV'\)\s*!==\s*'development'/,
        filename + ': still DEV only');
    assert.match(source, /web-dev\.prisma\.cat/, filename + ': hostname gate retained');
    const flag = originalFlags.get(filename);
    assert.ok(source.includes(flag), filename + ': flag ' + flag + ' retained');
    count++;
}
const chrome = fs.readFileSync(path.join(inc, 'PublicPrismaShell.php'),'utf8');
assert.match(chrome, /ajax\/mostrar_header_2\.php/, 'Original canonical header source');
assert.match(chrome, /public-prisma-shell\.js/, 'Shared first-party script');
assert.doesNotMatch(chrome, /googletagmanager|gtag\(/i, 'No analytics loaded');
assert.match(chrome, /form-action.*contactForm/, 'Contact exception is explicit');

const script = fs.readFileSync(path.join(root, 'public/js1619773569/public-prisma-shell.js'), 'utf8');
new Function(script);
assert.ok(script.includes("fetch('/ajax/mostrar_footer_2.php'"), 'Original footer endpoint');
assert.ok(script.includes("credentials: 'same-origin'"), 'Same-origin footer');
assert.ok(script.includes("method: 'POST'"), 'Newsletter requires user click');
assert.ok(script.includes("document.addEventListener('click'"), 'Event delegation');
const headerSource = fs.readFileSync(path.join(root, 'public/ajax/mostrar_header_2.php'), 'utf8');
assert.match(headerSource, /id='boto-tancar'[^>]*class='closebtn position-absolute'[^>]*style='display:none'/,
    'canonical close button is initially hidden before JS runs');
assert.match(script, /close\.style\.display = open \? 'block' : 'none'/,
    'shared shell toggles close button only on menu open');
const cddScript = fs.readFileSync(path.join(root, 'public/js1619773569/public-prisma-cdd-shell.js'), 'utf8');
assert.match(cddScript, /close\.style\.display = open \? 'block' : 'none'/,
    'CDD also uses the canonical mobile close state');
assert.doesNotMatch(script, /https:\/\/www\.prisma\.cat\/ajax/, 'No production AJAX');
const manifest = require('../../sif/config/pay-domain-deployment.json');
assert.ok(manifest.webRuntimeFiles.includes('inc/PublicPrismaShell.php'));
assert.ok(manifest.webRuntimeFiles.includes('js1619773569/public-prisma-shell.js'));
// Runtime-style DOM check: the close control starts hidden, becomes visible
// only after opening the menu, then disappears after closing it. No browser.
function verifyMobileMenu(js, label) {
    class Target {
        constructor(selector) { this.selector = selector; }
        closest(selector) { return selector === this.selector ? this : null; }
    }
    const handlers = {};
    const nav = {style: {width: '0'}};
    const close = {style: {display: 'none'}};
    const toggle = {setAttribute() {}};
    const documentStub = {
        readyState: 'loading',
        body: {style: {}},
        addEventListener(name, callback) { handlers[name] = callback; },
        querySelector(selector) {
            if (selector === '.navbarPrisma') return nav;
            if (selector === '.closebtn') return close;
            if (selector === '.navbar-toggle') return toggle;
            return null;
        }
    };
    require('node:vm').runInNewContext(js, {
        window: {}, document: documentStub, Element: Target
    });
    assert.ok(handlers.click, label + ': delegated clicks exist');
    function click(selector) {
        let prevented = false;
        handlers.click({
            target: new Target(selector), preventDefault() {prevented = true;}
        });
        assert.ok(prevented, label + ': click prevented ' + selector);
    }
    assert.equal(close.style.display, 'none', label + ': hidden before any click');
    click('.navbar-toggle');
    assert.equal(nav.style.width, '270px', label + ': menu opens');
    assert.equal(close.style.display, 'block', label + ': close appears when open');
    click('.closebtn');
    assert.equal(nav.style.width, '0', label + ': menu closes');
    assert.equal(close.style.display, 'none', label + ': close hides again');
}
verifyMobileMenu(script, 'shared header');
verifyMobileMenu(cddScript, 'CDD shared header');

console.log('WEB public shared shell source contracts: ' + count +
    ' controllers PASS (no DB, no network, no FTP)');
