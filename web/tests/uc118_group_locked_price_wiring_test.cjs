'use strict';
// UC118: executable read-only source contract, no DB or SMTP.
// From repository root: node web/tests/uc118_group_locked_price_wiring_test.cjs
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..', '..');
const read = x => fs.readFileSync(path.join(root, x), 'utf8');
const group = read('web/DescompteGrup.php');
const guard = read('web/inc/Uc118GroupCurrentPriceGuard.php');
const endpoint = read('web/ajax/enviaDades_DescompteGrup.php');
const browser = read('web/js1619773569/mostrarDescompteGrup.min.js');
const upload = group.slice(group.indexOf('public function enviarDades('));
const location = token => {
  const i = upload.indexOf(token);
  assert.ok(i >= 0, 'missing source token: ' + token);
  return i;
};
const replay = location('$completedGroupToken = $this->groupEnrollmentCommittedToken(');
const preflight = location("$priceGuard->loadCurrent(");
const reserve = location('$connexio->reserveIdPag()');
const smtp = location('new MailSMTPComvive(');
const begin = location('$connexio->beginTransaction()');
const second = upload.indexOf('$priceGuard->loadCurrent(', preflight + 1);
const insert = location('INSERT INTO group_enrollment_attempts');
const committed = location('$connexio->commitTransaction()');
assert.ok(replay < preflight && preflight < reserve && reserve < smtp);
assert.ok(smtp < begin && begin < second && second < insert && insert < committed);
assert.match(upload.slice(begin, insert), /'UC118_GROUP_OFFER_CHANGED_AFTER_INTERNAL_MAIL'/);
assert.match(upload.slice(begin, insert), /Uc118GroupCurrentPriceGuard::assertSameOffer/);
assert.match(upload.slice(second, insert), /, true\s*\)/);
assert.match(guard, /bool \$lockRows = false/);
assert.match(guard, /\$lockSuffix = \$lockRows \? ' FOR UPDATE' : ''/);
const selects = [...guard.matchAll(/'SELECT /g)];
assert.equal(selects.length, 3, 'guard must query only three sources');
const lockUses = [...guard.matchAll(/LIMIT 2'\s*\.\s*\$lockSuffix/g)];
assert.equal(lockUses.length, 3, 'each source must lock in final recheck');
assert.match(endpoint, /UC118_GROUP_OFFER_STALE/);
assert.match(endpoint, /http_response_code\(409\)/);
assert.match(endpoint, /http_response_code\(503\)/);
assert.doesNotMatch(endpoint, /UC118_GROUP_OFFER_CHANGED_AFTER_INTERNAL_MAIL[\s\S]{0,180}http_response_code\(409\)/);
assert.match(group, /VALUES \(\?,\?,\?,CURRENT_TIMESTAMP,\?/);
assert.doesNotMatch(group, /VALUES \(\?,\?,\?,CURRENT_TIME,\?/);
assert.match(group, /groupEnrollmentCommittedToken/);
assert.match(group, /uc107GroupBatch->assertOwned\(\)/);
const engineQuery = upload.slice(
  upload.indexOf("'respGrups', 'inscripcions', 'poblacions_validar', 'group_enrollment_attempts'"),
  upload.indexOf('groupEnrollmentCommittedToken(')
);
assert.match(engineQuery, /'curs', 'preu', 'descomptes_grup'/);
for (const table of ['curs', 'preu', 'descomptes_grup']) {
  assert.ok(engineQuery.includes(table), 'InnoDB guard must include ' + table);
}
assert.match(browser, /if \(jqXHR\.status === 409\)/);
assert.match(browser, /else if \(jqXHR\.status === 422\)/);
assert.match(browser, /else if \(jqXHR\.status === 503\)/);
assert.match(browser, /Contacta amb Secretaria abans de tornar-la a enviar/);
assert.match(browser, /Torna a seleccionar el curs/);
assert.ok(browser.includes("$('#modalLoading').modal('hide')"), 'loading modal closes on error');
assert.match(browser, /errorFunction\(jqXHR, textStatus, errorThrown/);
const groupFormStart = group.indexOf('public function mostraFormulariInscripcionsGrup(');
const groupFormEnd = group.indexOf('public function mostraFormulariDadesContacte(', groupFormStart);
assert.ok(groupFormStart >= 0 && groupFormEnd > groupFormStart);
const groupForm = group.slice(groupFormStart, groupFormEnd);
assert.match(groupForm, /\$this->preus = \[\]/);
assert.ok(groupForm.indexOf('$this->preus = []') < groupForm.indexOf('require_once'), 'stale tier reset must happen before DB load');
assert.match(groupForm, /UC118_GROUP_COURSE_NOT_AVAILABLE/);
assert.match(groupForm, /ctype_digit\(\(string\) \$idPreu\)/);
assert.match(groupForm, /WHERE ID_PREU = \?/);
assert.match(groupForm, /ORDER BY NUM_ALUMN_MIN, NUM_ALUMN_MAX, ID/);
assert.match(groupForm, /Uc118GroupCurrentPriceGuard::normalizeActiveTiers/);
assert.match(groupForm, /\$stmtGrupsPart->bind_param\('i', \$idPreu\)/);
assert.doesNotMatch(groupForm, /GROUP BY NUM_ALUMN_MIN, NUM_ALUMN_MAX/);
assert.doesNotMatch(groupForm, /SELECT preu FROM descomptes_grup WHERE ID_PREU=\?/);
assert.match(guard, /public static function normalizeActiveTiers\(array \$rows\): array/);
assert.match(guard, /UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS/);
console.log('UC-118 locked price source contract PASS (static, no MySQL, no SMTP)');
