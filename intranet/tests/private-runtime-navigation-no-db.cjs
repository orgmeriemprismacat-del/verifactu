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
assert.match(read('app/LegacyConnexioWeb.php'), /IntranetLegacyDatabaseConfig::read\('WEB'\)/);
assert.match(read('app/IntranetLegacyDatabaseConfig.php'), /parametres-connexio-web\.php/);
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
assert(routes.includes("'/facturacio/gestio-devolucions/' => 'gestio-devolucions.php'"));
const routePolicy=read('app/PendingRefundRoute.php');
assert(routePolicy.includes('FAC044_ROUTE_MISSING_OR_AMBIGUOUS'));
assert(routePolicy.includes('count($routes) !== 1'));
assert(routePolicy.includes('BINARY URL IN (BINARY ?, BINARY ?) LIMIT 2'));
const readAuth=read('app/LegacyInvoiceReadAuthorization.php');
assert(readAuth.includes('PendingRefundRoute::databaseUrl($connection->connexio)'));
assert(readAuth.includes('$reader->pendingRefundRoute()'));
const writeAuth=read('app/PendingRefundInbox.php');
assert(writeAuth.includes('PendingRefundRoute::databaseUrl($db->connexio)'));
assert(writeAuth.includes("$acl->assertUsernameRoute($actor,$route,'READ')"));
assert(writeAuth.includes("$acl->assertUsernameRoute($actor,$route,'WRITE')"));
assert(read('app/NotificationAudienceResolver.php').includes('PendingRefundRoute::databaseUrl($db)'));
assert(routes.includes("if ($route === '/alumnes/pagaments/') {"));
assert(routes.includes("if (!Uc002PaymentAccess::devEntryEnabled()) return null;"));
assert(!read('app/ajax/menu.php').includes("$file = $intranetRoot . '/public' . $route"));
const direct=routes.split('private const DIRECT_PAGES = [')[1].split('];')[0];
for(const [,target] of direct.matchAll(/'([^']+\.php)'/g)){
    assert(exists('public/'+target),target);
    assert(exists('app/pages/'+target),target);
}
assert(!direct.includes("'alumnes-recuperacio-pagaments-v1.php'"));
assert(!direct.includes("'alumnes-pagaments-compartits.php'"));
const refunds=read('app/pages/gestio-devolucions.php');
assert(refunds.includes("getenv('INTRA_PENDING_REFUNDS_DEV') !== '1'"));
assert(refunds.includes("LegacyInvoiceReadAuthorization::assertCanView($user, '/gestio/devolucions/');"));
assert(refunds.includes('PendingRefundInbox::writable($actor,$roles)'));
assert(refunds.includes("IntranetMutationCsrf::assertValid('pending_refund_cases',"));
console.log('PASS private runtime and navigation contracts (static; no PHP/DB/HTTP)');
