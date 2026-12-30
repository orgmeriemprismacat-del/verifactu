'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const web = path.resolve(__dirname, '..');
const source = p => fs.readFileSync(path.join(web, p), 'utf8');

const js = source('public/js1619773569/mostrarInscripcions.min.js');
const pendingRoute = source('public/ajax/requestSensitiveDiscountPendingEnrollment.php');
const pendingWriter = source('app/inc/UC020bPendingEnrollmentWriter.php');
const courseRoute = source('public/ajax/enviarInscripcio.php');
const courseDiagnostic = source('app/inc/Uc107CourseFailureDiagnostic.php');
const enrollmentPage = source('public/pagina_inscripcions.php');

// Keep the agreed academic predicate, including both original active states.
assert.match(pendingWriter, /SELECT ID FROM inscripcions WHERE DNI=\? AND CURS=\? AND ANY=\? AND MES=\?/);
assert.match(pendingWriter, /\x60INSC CURS\x60='0' OR \x60INSC CURS\x60='1'/);
assert.match(courseRoute, /UC107_EXISTING_ACTIVE_ENROLLMENT/);
assert.match(courseDiagnostic, /UC107_EXISTING_ACTIVE_ENROLLMENT'\) return 'CURS_ACADEMIC_CONFLICT'/);

// UC020b exposes only a bounded code for this specific conflict, not all 409s.
assert.match(pendingRoute, /\$alreadyEnrolled = \$status === 409 && \$error->getMessage\(\) === 'UC020B_ENROLLMENT_ALREADY_EXISTS'/);
assert.match(pendingRoute, /\$alreadyEnrolled\?'ALREADY_ENROLLED':\(\$status===409\?'REVIEW_REQUIRED':'UNAVAILABLE'\)/);
assert.match(js, /mostrarModalError\(uc107CursErrorMessage\(jqXHRMailing, \$\('\.nom-curs'\)\.text\(\)\.trim\(\), dates\)\)/);
assert.match(pendingRoute, /UC020B_PENDING_FAILURE ref=/, 'Preserve private operational diagnostics');
assert.match(pendingRoute, /X-Prisma-UC020B-Reference/, 'Preserve error reference header for operators');
assert.match(js, /X-Prisma-UC020B-Reference/, 'Browser may show bounded diagnostic reference');
assert.match(enrollmentPage, /mostrarInscripcions\.min\.js\?ver=[^"']*uc107-duplicat-20261115-1/, 'Bust cached enrollment JS');
assert.doesNotMatch(js, /url:\s*path\s*\+\s*['"]ajax\/inscripcioDuplicada\.php/);

// Execute the *actual* isolated browser formatter (no DB, SMTP, DOM or network).
const start = js.indexOf('function uc107CursErrorMessage(');
const end = js.indexOf('\nfunction errorFunction(', start);
assert.ok(start >= 0 && end > start);
const format = new Function(js.slice(start, end) + '\nreturn uc107CursErrorMessage;')();
function xhr(status, code, responseText) {
    return {
        status, responseText,
        getResponseHeader: key => key === 'X-Prisma-Enrollment-Error' ? code
            : key === 'X-Prisma-UC020B-Reference' ? '4ed40d1c5741a9ba' : ''
    };
}
const original = "Ja t'has inscrit en el curs";
const ordinary = format(xhr(409, 'CURS_ACADEMIC_CONFLICT', 'Error'), 'Curs X', 'De l\'1 al 15');
const duplicateMessage = 'Ja estàs inscrit/a en aquest curs i edició.';
assert.ok(ordinary.includes(duplicateMessage));
assert.ok(ordinary.includes('contacta amb Secretaria.'));
assert.ok(!ordinary.includes('CURS_ACADEMIC_CONFLICT') && !ordinary.includes('Referència:'));
const fixedBody = 'Error: ' + duplicateMessage + ' Si necessites modificar la teva inscripció o tens dubtes, contacta amb Secretaria.';
assert.ok(courseDiagnostic.includes(fixedBody));
assert.equal(format(xhr(409, '', fixedBody)), ordinary);
assert.ok(!format(xhr(503, '', fixedBody)).includes(duplicateMessage));
assert.ok(!format(xhr(409, 'CURS_PENDING_REVIEW', fixedBody)).includes(duplicateMessage));
assert.ok(!format(xhr(409, '', fixedBody + '<script>')).includes(duplicateMessage));

const documentary = format(xhr(409, '', JSON.stringify({status:'ALREADY_ENROLLED'})),
    'Curs amb descompte', '1 de novembre');
const pendingReview = format(xhr(409, '', JSON.stringify({status:'REVIEW_REQUIRED'})), 'Curs X', 'Dates');
assert.ok(pendingReview.includes('Referència: 4ed40d1c5741a9ba'),
    'Other UC020b conflicts include a safe support reference');
assert.ok(documentary.includes(original));
assert.ok(documentary.includes('Curs amb descompte'));

for (const problem of [
    xhr(409, '', JSON.stringify({status:'REVIEW_REQUIRED'})),
    xhr(409, 'CURS_PENDING_REVIEW', 'Error'),
    xhr(503, 'CURS_ACADEMIC_CONFLICT', JSON.stringify({status:'ALREADY_ENROLLED'})),
    xhr(409, '', 'not-json'),
]) {
    assert.ok(!format(problem, 'Curs X', 'Dates').includes(original) && !format(problem, 'Curs X', 'Dates').includes(duplicateMessage),
        'Other errors may not falsely say enrollment already exists');
}
const encoded = format(xhr(409, '', JSON.stringify({status:'ALREADY_ENROLLED'})),
    '<img src=x onerror=alert(1)>', '<script>alert(2)</script>');
assert.ok(encoded.includes('&lt;img') && encoded.includes('&lt;script'));
assert.ok(!encoded.includes('<img') && !encoded.includes('<script'));

console.log('UC107 duplicate alert: academic predicate, exact PHP classifier, normal/pending UX, no false positives, HTML escaping PASS');

const storage = new Map();
const retired = 'a'.repeat(64), live = 'b'.repeat(64);
const prefix = 'uc107:request:';
storage.set(prefix + live, live);
storage.set('unrelated', retired);
storage.set(prefix + retired, retired);
const session = {
    get length() { return storage.size; },
    key: i => [...storage.keys()][i],
    getItem: k => storage.get(k),
    removeItem: k => storage.delete(k)
};
const forget = new Function('sessionStorage', js.slice(js.indexOf('function uc107ForgetRetired('), start)
    + '\nreturn uc107ForgetRetired;')(session);
forget(retired);
assert.deepEqual([...storage.keys()], [prefix + live, 'unrelated']);
assert.match(format(xhr(409, 'CURS_REQUEST_RETIRED', '')), /tancat sense matrícula/);
assert.match(format(xhr(503, 'CURS_PAYMENT_LINK_UNAVAILABLE', '')), /enllaç de pagament/);
console.log('UC107 isolated retired capability and link diagnostics PASS');

const privacy = source('../sif/private/checkout-release/js1619773569/pay-browser-privacy.js');
const fragment = 'ct1.125.' + 'a'.repeat(64);
let clean, submitted;
const form = {appendChild(field) { this.field = field; }, submit() { submitted = this; }};
require('node:vm').runInNewContext(privacy, {
    URLSearchParams,
    window: {location:{pathname:'/pagament/', search:'', hash:'#'+fragment},
        history:{replaceState(a,b,url){ clean=url; }}},
    document: {createElement: tag => tag==='form'?form:{}, documentElement:{appendChild(){}}}
});
assert.equal(clean, '/pagament/');
assert.equal(submitted.action, '/pagament/');
assert.equal(submitted.method, 'POST');
assert.equal(submitted.field.name, 'accessToken');
assert.equal(submitted.field.value, fragment);
console.log('PAY fragment exchange PASS');
