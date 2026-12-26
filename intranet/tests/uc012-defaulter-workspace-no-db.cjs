'use strict';
// Static presentation contract; no runtime, HTTP, SQL or transport.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const page = read('intranet/app/pages/facturacio-control-morosos.php');
const css = read('intranet/public/css/facturacio-control-morosos.css');
const shell = read('intranet/app/IntranetDevHome.php');
const access = read('intranet/app/IntranetDevAccess.php');
const shellCss = read('intranet/public/css/intra-dev-access.css');
const shellJs = read('intranet/public/js/intra-dev-shell.js');
const js = read('intranet/public/js/facturacio-control-morosos.js');

assert.match(page, /IntranetDevHome::render\(/);
assert.match(page, /'route'=>Uc012DefaulterAccess::ROUTE/);
assert.match(page, /IntranetDevAccess::renderDefaulterPortal\(\$shell\)/);
assert.match(shell, /\$workspace = \$authorizedPage !== null/);
assert.match(shell, /\$open = !\$workspace/);
assert.match(shell, /inert aria-hidden="true"/);
assert.match(shellCss, /\.intra-workspace\{[^}]*min-height:100dvh;background:#edf2f6/);
assert.match(shellJs, /aria-expanded/);
assert.match(page, /id="uc012-defaulters" class="morosos-workspace"/);
assert.match(page, /class="morosos-card morosos-section"[^\n]*data-category=/);
assert.match(page, /Uc012DefaulterReadModel::LABELS as \$key=>\$label/);
assert.match(page, /class="morosos-table-wrap" tabindex="0" role="region" aria-labelledby=/);
assert.match(page, /class="morosos-dialog-header".*id="morosos-close"[^\n]*aria-label=/);
assert.match(page, /class="morosos-dialog-body"/);
assert.doesNotMatch(page, /class="[^"]*\b(?:card-blau|card-header|card-body|titol-apartat|table-striped)\b/);
assert.doesNotMatch(page, /Tornar a la intranet|Mode transitori|breadcrumb|id="dev-sidebar"/);
assert.match(access, /facturacio-control-morosos\.css\?v=.*hash_file\('sha256'/);
assert.match(css, /#uc012-defaulters \.morosos-heading\s*\{[^}]*linear-gradient\(105deg, #496baa, #264987\)/);
assert.match(css, /#uc012-defaulters \.morosos-table-wrap\s*\{[^}]*overflow: auto/);
assert.match(css, /#uc012-defaulters \.morosos-table th \{[^}]*position: sticky/);
assert.match(css, /#uc012-defaulters \[hidden\] \{ display: none !important; \}/);
assert.match(css, /#uc012-defaulters \.morosos-dialog-header \{[^}]*position: sticky/);
assert.match(css, /@media \(max-width: 600px\)/);
assert.match(css, /:focus-visible/);
// Every non-media selector stays within this workspace, including modal rules.
for (const m of css.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/(?:^|\})\s*([^{}]+)\{/gm)) {
    const selector = m[1].trim();
    if (selector.startsWith('@media')) continue;
    assert.ok(selector.startsWith('#uc012-defaulters'), 'Unscoped selector: '+selector);
}
// Keep the existing browser hooks and all write/QA gates; do not make a second UI circuit.
for (const [, id] of js.matchAll(/\bget\('(morosos-[^']+)'\)/g)) assert.ok(page.includes('id="'+id+'"'), id);
for (const cls of ['morosos-count','morosos-total','morosos-batch','morosos-batch-select','morosos-batch-clear','morosos-batch-verify','morosos-batch-prepare','morosos-batch-deliver','morosos-batch-summary','morosos-batch-results','morosos-prev','morosos-next','morosos-page','morosos-sort-column','morosos-entities']) {
    assert.ok(page.includes(cls), cls);
}
assert.match(page, /data-write="<\?= \$canWrite\?'1':'0' \?>"/);
assert.match(page, /data-payment="<\?= getenv\('SIF_CLAIM_PAYMENT_UI_ENABLED'\)==='1'\?'1':'0' \?>"/);
assert.match(page, /if \(\$canWrite && getenv\('SIF_NOTIFICATION_SMTP_ENABLED'\)==='1'\):/);
assert.match(page, /IntranetMutationCsrf::token\(ClaimLegacyMutationGuard::CSRF_SCOPE\)/);
assert.match(page, /No crea cap cobrament\./);
assert.match(page, /No emet cap factura\./);
assert.match(page, /No facis un altre cobrament\./);
console.log('FAC-028 workspace contract PASS (static; no PHP/DB/SMTP/HTTP)');
