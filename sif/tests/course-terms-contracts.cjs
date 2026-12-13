// Optional arguments are the #2181 and #2182 repository roots. Static compatibility only.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = (file, base = root) => fs.readFileSync(path.join(base, 'sif/src', file + '.php'), 'utf8');
const checks = read('Service/CourseTermsSharedChecks');
const authority = read('Service/LockedCourseTermsAuthority');
const clients = [
    [read('Repository/InvoiceBeforePaymentCoverageRepository'), 'findClaims', ['db','relations','forUpdate']],
    [read('Service/RedsysCourseSifBalanceGuard'), 'reconcile',
        ['db','idInsc','idpag','legacyPaidCents','totalCents','uc130Context','initializeLock']],
    [read('Service/PendingRefundCases', process.argv[2]), 'reservations', ['enrollment']],
    [read('Domain/TransitionalEnrollmentFundAvailability', process.argv[3]), 'calculate',
        ['ledgerCents','webPaymentCents','protectedCents','reservedCents','originalReceiptsVerified','economicOwnerVerified']],
    [read('Repository/EnrollmentFundMovementRepository'), 'availableAmountForInscription', ['db','idInsc','forUpdate']],
    [read('Service/PaymentLinkSourceBlockGuard'), 'assertCourseLinkUsable', ['db','idInsc','idpag']],
    [read('Repository/RedsysPaymentIntentRepository'), 'findUnnotifiedBySource',
        ['db','sourceType','sourceId','excludeVerifiedRetired','idpag','forUpdate']],
    [read('Repository/RedsysPaymentIntentRepository'), 'findUnnotifiedByIdpag',
        ['db','sourceType','idpag','excludeVerifiedRetired','forUpdate']]
];
for (const [source, method, parameters] of clients) {
    const signature = source.split('function ' + method + '(')[1].split(')')[0];
    assert.deepEqual(Array.from(signature.matchAll(/\$(\w+)/g), match => match[1]), parameters, method);
    assert(checks.includes(method + '('));
}
assert(authority.includes('CourseTermsSharedChecks::verify($sif,$row,$funds,$command)'));
for (const file of ['Service/TransitionalCourseTerms','Service/CourseTermsMailWorker']) {
    const source = read(file);
    assert(source.indexOf('lockInscription(') >= 0 && source.indexOf('lockInscription(') < source.indexOf('->verifyLocked('));
    assert(source.includes('SELECT ID,IDPAG,DNI'));
}
assert(checks.includes('initializeLock:false'));
assert(checks.includes('new RedsysCourseSifBalanceGuard()'));
assert(!/->(?:reserve|transition|claim|commit|rollBack|insertOrReuseInternalTransfer)\(/.test(checks));
assert.strictEqual((checks.match(/->reconcile\(/g) || []).length, 1);
assert(!/\b(?:UPDATE\s+redsys_|INSERT\s+INTO|DELETE\s+FROM)/i.test(checks));
console.log('PASS #2179 shared signatures and consumer boundaries (static)');
