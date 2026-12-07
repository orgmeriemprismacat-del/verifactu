'use strict';

// Structural safety contract. Does not claim database or HTTP E2E.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
let passed = 0;
function check(name, test) {
    assert.ok(test, name);
    passed++;
}
const endpoint = read('intranet/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php');
const page = read('intranet/app/pages/alumnes-validar-descomptes.php');
const availability = read('intranet/app/DiscountValidationAvailability.php');
const access = read('intranet/app/UC019SecretaryAccess.php');
const client = read('intranet/app/SifInternalUsocClient.php');
const api = read('sif/public/api/usoc/manage.php');
const writer = read('sif/src/Service/UsocSecretaryLegacyWriter.php');
const service = read('sif/src/Service/UsocSecretaryValidationService.php');
const js = read('intranet/public/js/uc019-secretaria.js');
check('Shared availability respects the same DEV gate as the decision endpoint',
    page.includes('DiscountValidationAvailability::fromEnvironment($canWrite)') &&
    availability.includes("[UC019SecretaryAccess::class, 'assertEnabled']") &&
    endpoint.includes('UC019SecretaryAccess::assertEnabled()'));
check('Business role from apartats and DB-backed session recheck',
    access.includes('IntranetDiscountSectionAccess::actor(') &&
    !access.includes("getenv('SIF_USOC_MANAGE_ROLES')") &&
    endpoint.includes("inc/comprovarSessio.php") &&
    page.includes("inc/comprovarSessio.php"));
check('Read vs write actions are separated',
    endpoint.includes("['list', 'preview'], true) ? 'READ' : 'WRITE'"));
check('Default OFF, strictly DEV and not PROD',
    access.includes("getenv('SIF_ENV') !== 'development'") &&
    access.includes("getenv('SIF_UC019_SECRETARIA_DEV_ENABLED') !== '1'"));
check('CSRF required from session',
    endpoint.includes("csrf_validar_descomptes") &&
    endpoint.includes('hash_equals'));
check('No legacy mutator or legacy Intranet class',
    !endpoint.includes('->sendMsgValidatCurosDescomptes(') &&
    !endpoint.includes("include ('../../Intranet.php')"));
check('Authenticated HMAC calls stay on SIF client',
    client.includes("'secretary_validation_apply'") &&
    client.includes('X-SIF-Signature'));
check('SIF management role and database pair bound',
    api.includes("assertUsocRole($actor, $manageRoles, 'manage')") &&
    api.includes("'web_dev'") && api.includes("'sif_dev'"));
check('Separate and scoped WEB writer credentials',
    api.includes('makeUsocSecretaryWriter') &&
    api.includes("$writerDb->query('SELECT DATABASE()')") &&
    service.includes('$webReadDb') && service.includes('$webWriteDb'));
check('No generic money creation',
    !service.includes('issueInvoice(') && !service.includes('registerPayment('));
check('Durable begin before WEB mutation then complete',
    service.indexOf('$this->decisions->begin(') < service.indexOf('$this->webWriter->apply(') &&
    service.indexOf('$this->webWriter->apply(') < service.indexOf('$this->decisions->complete('));
check('InnoDB before starting a journal',
    service.indexOf('assertTransactionalWeb') < service.indexOf('$this->decisions->begin('));
check('Conditional UPDATE only for USOC and pending validation',
    writer.includes('AND TIPUS_DESC = 4 AND VALID_DESC = 0') &&
    writer.includes('USOC_PAYMENT_MODEL = ?'));
check('No automatic mail, price, payer or fiscal side effect',
    !writer.includes('INSERT INTO') && !writer.includes('notification_outbox') &&
    !service.includes('sendMail('));
check('Cryptographically secure retry IDs',
    js.includes('crypto.getRandomValues') && !js.includes('Math.random('));
check('Retry survives same-actor browser reload',
    js.includes('sessionStorage.setItem') && js.includes('sessionStorage.getItem'));
check('Uncertain 409,503 retain identifier',
    js.includes('[401, 403, 405, 422]') &&
    js.includes('No facis una nova decisio'));
check('No false email success claim',
    endpoint.includes("'notificationSent' => false") &&
    service.includes("'notification_sent' => false"));
check('UI uses textContent rather than HTML injection',
    js.includes('textContent =') && !js.includes('innerHTML ='));
console.log('UC019 secretary boundary: ' + passed + ' PASS / 0 FAIL');

