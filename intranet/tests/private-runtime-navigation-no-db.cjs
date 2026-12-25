'use strict';
// Static regression against the current source, not a PHP/HTTP/DB acceptance.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const exists = p => fs.existsSync(path.join(root,p));
const monoliths = ['Intranet.php','IntranetProva.php'];
for (const name of monoliths) {
    const source = read('app/'+name);
    assert.doesNotMatch(source, /dirname\(__DIR__\)\s*\.\s*'\/(?:IntranetProva|LegacyConnexioWeb|Date|Text)\.php'/, name);
    assert.match(source, /require_once __DIR__ \. '\/LegacyConnexioWeb\.php';/);
}
assert.match(read('app/Intranet.php'), /require_once __DIR__ \. '\/IntranetProva\.php';/);
for (const name of ['IntranetProva.php','LegacyConnexioWeb.php','Date.php','Text.php']) assert(exists('app/'+name));
for (const name of ['InvoiceFiscalCaseAccess.php','InvoiceTreatmentReviewRuntime.php','RefundRegistrationAccess.php','Uc001HistoricalDocumentRuntime.php','InvoiceTreatmentWorkflowRuntime.php']) {
    assert.doesNotMatch(read('app/'+name), /dirname\(__DIR__\)\s*\.\s*'\/'\s*\.\s*\$file/, name);
}
assert.match(read('app/LegacyConnexioWeb.php'), /private\/config\/parametres-connexio-web\.php/);
assert.match(read('app/InvoiceTreatmentWorkflowRuntime.php'), /file_get_contents\(__DIR__\s*\.\s*'\/LegacyInvoiceReadContext\.php'\)/);
assert.match(read('app/SifIncidentSyncApplication.php'), /__DIR__ \. '\/SifInternalApiClient\.php'/);
const routes=read('app/IntranetNavigationRoutes.php');
const ht=read('public/.htaccess');
const boundary=read('app/IntranetPublicBoundary.php');
for(const [,route,target] of routes.matchAll(/'(\/[^']+\/)'\s*=>\s*'([^']+\.php)'/g)){
    assert(exists('public/'+target), route);
    assert(exists('app/pages/'+target), route);
    assert(ht.includes('RewriteRule ^'+route.slice(1)+'?$ '+target+' '),route+' rewrite');
    assert(boundary.includes("case '"+target+"':"),route+' public boundary');
}
for(const menu of ['app/IntranetDevHome.php','app/ajax/menu.php']){
    const source=read(menu);
    assert.match(source,/IntranetNavigationRoutes::href\([^;]+/);
    assert(source.includes('/gestio/devolucions/'),menu);
    assert(source.includes('ID_NIVELL_PARE')||source.includes("entry['parent']"),menu);
}
assert(routes.includes("getenv('INTRA_PENDING_REFUNDS_DEV') !== '1'"));
const refunds=read('app/pages/gestio-devolucions.php');
assert(refunds.includes("getenv('INTRA_PENDING_REFUNDS_DEV') !== '1'"));
assert(refunds.includes("LegacyInvoiceReadAuthorization::assertCanView($user, '/gestio/devolucions/');"));
assert(refunds.includes('PendingRefundInbox::writable($actor,$roles)'));
assert(refunds.includes("IntranetMutationCsrf::assertValid('pending_refund_cases',"));
console.log('PASS private runtime and navigation contracts (static; no PHP/DB/HTTP)');
