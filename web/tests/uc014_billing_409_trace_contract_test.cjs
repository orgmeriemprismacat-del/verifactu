'use strict';
// UC-014 PAY-DEV: fixed diagnostic trace must never change billing authority.
// Static source contract only; no PHP/HTTP/Comvive execution is claimed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const canonical = fs.readFileSync(sourcePath(path.join(root, 'web/pagina_confirmar_facturacio_automatic.php')), 'utf8');
const mirror = fs.readFileSync(path.join(root, 'sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php'), 'utf8');
assert.equal(canonical, mirror, 'PAY private checkout must match canonical billing page');

for (const tag of [
    'X-Prisma-Billing-Revision: uc014-409-trace-20261109',
    "X-Prisma-Billing-Trace: ",
    'UC014_BILLING_409 trace=',
    "stage=' . $billingStage",
    "reason=' . $reason",
    "kind=' . $errorKind",
    "in_array($rawReason, $safeReasons, true)",
    "'UNCLASSIFIED'",
]) {
    assert.ok(canonical.includes(tag), 'missing fixed diagnostic field ' + tag);
}
for (const stage of [
    'AUTHORIZE_CHECKOUT', 'CHECKOUT_DATABASE_RECHECK', 'APPROVED_CONTEXT',
    'REVIEW_SESSION', 'EDIT_SESSION', 'ENROLLMENT_READ',
    'ENROLLMENT_FETCH', 'BEGIN_BILLING_SESSION',
]) {
    assert.ok(canonical.includes("'" + stage + "'"), 'missing fixed 409 stage ' + stage);
}
const diagnostic = canonical.slice(
    canonical.indexOf('// Known fixed reasons only:'),
    canonical.indexOf("exit('No s\\'ha pogut confirmar", canonical.indexOf('// Known fixed reasons only:'))
);
assert.ok(diagnostic.includes("bin2hex(random_bytes(8))"),
    'trace identifiers must be unpredictable, opaque, and independent of identity');
assert.ok(!diagnostic.includes("error_log($error->getMessage())")
    && !diagnostic.includes("error_log($rawReason)")
    && !diagnostic.includes("error_log($_POST")
    && !diagnostic.includes("error_log($posted"),
    'never log arbitrary exception messages or checkout POST data');
assert.ok(diagnostic.includes("http_response_code(409);"),
    'fail closed on actual billing validation errors');
assert.ok(canonical.includes("CourseCheckoutPostGuard::authorize('POST'"),
    'checkout authorisation must remain the first business gate');
assert.ok(canonical.includes("CourseBillingConfirmation::review("),
    'trusted fiscal review must remain unchanged');
assert.equal((canonical.match(/<form\b/g) || []).length, 2,
    'checkout review form structure must remain unchanged');
console.log('UC014 409 trace: exact mirror, fixed stages, fail-closed and no PII PASS');
