'use strict';
// PENDENT FINAL DEL DESENVOLUPAMENT. Static contract; no HTTP or environment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const source = p => fs.readFileSync(path.join(root,p),'utf8');
let count = 0;
const has = (body, expression) => { assert.match(body,expression); count++; };
const lacks = (body, expression) => { assert.doesNotMatch(body,expression); count++; };

const web = source('web/inc/Uc107ConfirmationRecovery.php');
const campus = source('intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php');
const portal = source('intranet-alumne/pagaments-cursos.php');
const js = source('intranet-alumne/js/course-confirmation.js');
const staff = source('intranet/confirmacio-matricula.php');
const staffJs = source('intranet/js/uc107-confirmation-secretary.js');
const migration = source('web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql');

has(web,/public static function forStudent/);
has(web,/public static function forSecretary/);
has(web,/i\.USUARI = \?/);
has(web,/i\.\x60INSC CURS\x60 IN \('0','1'\)/);
has(web,/NOT EXISTS \(SELECT 1 FROM inscripcions other/);
has(web,/Uc107ConfirmationTokenV2::issue/);
has(web,/UC107_CONFIRMATION_RECOVERY_ENABLED/);
has(web,/UC107_CONFIRMATION_RECOVERY_STAFF_ROLES/);
has(web,/INSERT INTO uc107_confirmation_reissue_audit/);
lacks(web,/\b(?:issueInvoice|reserveIdPag|Redsys|LegacyPaymentToken)::/);

has(campus,/CampusPaymentSession::open\(\)/);
has(campus,/Uc107ConfirmationRecovery::forStudent/);
has(campus,/ExistingCoursePaymentAccess::connect/);
has(portal,/course-confirmation\.js/);
has(portal,/data-uc107-confirmation/);
has(js,/credentials:\s*'same-origin'/);
has(js,/\/tallers\/confirmacio\//);
has(js,/\^#uc107v2/);
lacks(js,/\/confirmacio\/\s*\+\s*(?:raw|idInsc)/);

has(staff,/LegacyInvoiceReadContext::open/);
has(staff,/SifAuthenticatedActor::fromUser/);
has(staff,/IntranetMutationCsrf::assertValid/);
has(staff,/UC107_RECOVERY_NOT_AUTHORIZED/);
has(staff,/Uc107ConfirmationRecovery::forSecretary/);
has(staffJs,/X-CSRF-Token/);
has(staffJs,/navigator\.clipboard\.writeText/);
has(migration,/ENGINE=InnoDB/);
lacks(migration,/^\s*(?:TOKEN_CLEAR|RAW_TOKEN|DNI|EMAIL)\s+/mi);

const files = [
 'web/inc/Uc107ConfirmationRecovery.php',
 'web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql',
 'intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php',
 'intranet/confirmacio-matricula.php',
];
for (const f of files) {
 assert.ok(fs.existsSync(path.join(root,f)), f); count++;
}
console.log('UC107 confirmation recovery static contract: ' + count + ' assertions PASS (offline only)');
