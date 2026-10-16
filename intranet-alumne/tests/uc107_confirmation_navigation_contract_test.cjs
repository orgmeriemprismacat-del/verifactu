'use strict';
// UC107: source-level guards; prepared for final development validation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
let n = 0;
function has(body, regex) { assert.match(body,regex); n++; }
function lacks(body, regex) { assert.doesNotMatch(body,regex); n++; }

const web = read('web/inc/Uc107ConfirmationRecovery.php');
const issuer = read('web/ajax/uc107ConfirmationRecoveryInternal.php');
const signed = read('web/inc/Uc107RecoverySignedProtocol.php');
const client = read('web/inc/Uc107RecoveryPrivateClient.php');
const campus = read('intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php');
const portal = read('intranet-alumne/pagaments-cursos.php');
const js = read('intranet-alumne/js/course-confirmation.js');
const staff = read('intranet/confirmacio-matricula.php');
const staffJs = read('intranet/js/uc107-confirmation-secretary.js');
const migration = read('web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql');
const layout = read('intranet-alumne/meus-cursos.php');

has(web,/forStudent\(/);has(web,/forSecretary\(/);
has(web,/Uc106VerifiedCampusAccess::assertBoundEnrollment/);
has(web,/assertInnoDb\(\$db,\$principal!==null\)/);
const binding = read('web/inc/Uc106VerifiedCampusAccess.php');
has(binding,/LIMIT 2 FOR UPDATE/);
lacks(web,/OWNED_SQL|hash_equals\(\$username,\$row\['owner'\]\)/);
has(web,/NOT EXISTS \(SELECT 1 FROM inscripcions other/);
has(web,/Uc107ConfirmationTokenV2::issue/);
has(web,/SELECT VALOR FROM params/);
has(web,/UC107_CONFIRMATION_RECOVERY_ENABLED/);
has(web,/UC107_CONFIRMATION_RECOVERY_STAFF_ROLES/);
has(web,/REQUEST_HASH, CHANNEL, ENROLLMENT_ID/);
has(web,/\$db->begin_transaction\(\)/);
has(web,/\$db->commit\(\)/);
lacks(web,/UC107_CONFIRMATION_RECOVERY_MASTER_KEY/);
lacks(web,/(?:issueInvoice|reserveIdPag|registerPayment|LegacyPaymentToken)::/);

has(issuer,/Uc107RecoverySignedProtocol::verify/);
has(issuer,/Uc107ConfirmationRecovery::forStudent/);
has(issuer,/Uc107ConfirmationRecovery::forSecretary/);
has(issuer,/php:\/\/input/);
lacks(issuer,/HTTP_X_FORWARDED_HOST|HTTP_X_FORWARDED_PROTO/);

has(signed,/hash_hmac\('sha256'/);
has(signed,/hash_equals/);
has(signed,/UC107_RECOVERY_PORTAL_HMAC_SECRET/);
has(signed,/UC107_RECOVERY_SECRETARY_HMAC_SECRET/);
has(signed,/REQUEST_METHOD/);
has(signed,/request_hash/);

has(client,/CURLOPT_SSL_VERIFYPEER/);
has(client,/CURLOPT_FOLLOWLOCATION=>false/);
has(client,/CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS/);
lacks(client,/UC107_CONFIRMATION_RECOVERY_MASTER_KEY|WEB_DB_PASSWORD/);

has(campus,/CampusPaymentSession::principal\(\)/);
has(campus,/Uc106VerifiedCampusAccess::assertBoundEnrollment/);
has(campus,/confirm_sesskey\(/);
has(campus,/Uc107RecoveryPrivateClient::portal/);
has(campus,/ExistingCoursePaymentAccess::connect\(\)/);
has(campus,/Uc107RecoveryPrivateClient::portal\(\$principal,\$rawId\)/);
has(client,/public static function portal\(array \$principal/);
has(signed,/\['channel','idInsc','origin','userId','username'\]/);
has(portal,/course-confirmation\.js/);
has(portal,/data-uc107-confirmation/);
has(portal,/data-uc107-sesskey/);
has(js,/method: 'POST'/);
has(js,/credentials: 'same-origin'/);
has(js,/#uc107v2/);
has(js,/\/tallers\/confirmacio\//);

has(staff,/LegacyInvoiceReadContext::open/);
has(staff,/SifAuthenticatedActor::fromUser/);
has(staff,/IntranetMutationCsrf::assertValid/);
has(staff,/Uc107RecoveryPrivateClient::secretary/);
has(staff,/Uc107RecoveryPrivateClient::staffAuthorized/);
lacks(staff,/Uc107ConfirmationTokenV2::issue|ExistingCoursePaymentAccess::connect/);
has(staffJs,/X-CSRF-Token/);
has(staffJs,/navigator\.clipboard\.writeText/);
has(migration,/ENGINE=InnoDB/);
has(migration,/UNIQUE KEY uc107_reissue_request \(REQUEST_HASH\)/);
lacks(migration,/^\s*(?:RAW_TOKEN|DNI|EMAIL)\s+/mi);
has(layout,/course-payment\.js/);

const p = [
 'web/inc/Uc107RecoveryPrivateClient.php',
 'web/ajax/uc107ConfirmationRecoveryInternal.php',
 'web/inc/Uc107RecoverySignedProtocol.php',
 'web/inc/Uc107ConfirmationRecovery.php',
 'web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql',
];
for (const f of p) { assert.ok(fs.existsSync(path.join(root,f)),f); n++; }
console.log('UC107 V2 recovery broker structural checks: ' + n + ' PASS (static only)');
