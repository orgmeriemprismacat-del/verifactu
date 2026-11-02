'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..', '..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');

const web = read('web/ConnexioBBDD_PreparedStatment.php');
const intranet = read('intranet/legacy-idpag/ConnexioWeb.php');
const sql = read('web/database/migrations/2026_10_14_idpag_sequence.sql');

for (const [name, body] of [['WEB', web], ['INTRANET legacy', intranet]]) {
    assert.match(body, /UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID\(/, name + ': durable update absent');
    assert.match(body, /LAST_IDPAG \+ 1/, name + ': monotonic counter absent');
    assert.match(body, /SELECT GET_LOCK\(/, name + ': shared lock absent');
    assert.match(body, /SELECT RELEASE_LOCK\(/, name + ': shared lock release absent');
    assert.doesNotMatch(body, /COALESCE\(MAX\(IDPAG\), 0\) \+ 1/, name + ': legacy MAX allocator remains');
}
assert.match(intranet, /\$db = new mysqli\(/, 'INTRANET must reserve outside any enrollment transaction');
assert.match(sql, /MAX\(IDPAG\).*FROM inscripcions/);
assert.match(sql, /MAX\(IDPAG\).*FROM respGrups/);

const callers = [
    'web/DescompteGrup.php',
    'web/ajax/enviarInscripcio.php',
    'web/ajax/enviarInscripcioPack.php',
    'web/ajax/enviarInscripcioAfiliat.php',
    'web/ajax/enviarInscripcioTaller.php',
    'web/ajax/enviarInscripcioBescanvia.php',
];
for (const file of callers) {
    const source = read(file);
    assert.match(source, /reserveIdPag\(/, file + ': reservation absent');
    assert.doesNotMatch(source, /->releaseIdPag\(/, file + ': obsolete release after allocator returned');
}
assert.match(read('web/ajax/enviarInscripcioBescanvia.php'), /\$idPagAllocator->reserveIdPag\(/);
// GRUP: pre-INSERT SMTP de recuperacio, alta atomica i resposta post-commit.
const group = read('web/DescompteGrup.php');
const groupStart = group.indexOf('public function enviarDades($comentaris, $mailing, $tipusInsc) {');
const groupEnd = group.indexOf('private function __prepararMsgLlargAlumne(', groupStart);
assert.ok(groupStart !== -1 && groupEnd > groupStart, 'GRUP: no es localitza el metode d\'alta');
const groupMethod = group.slice(groupStart, groupEnd);
const findGroup = (needle) => {
    const offset = groupMethod.indexOf(needle);
    assert.ok(offset >= 0, 'GRUP: absent ' + needle);
    return offset;
};
const engineCheck = findGroup('information_schema.TABLES');
const reserved = findGroup('$idPag = $connexio->reserveIdPag();');
const firstRecoveryEmail = findGroup('$mailInscripcions = new MailSMTPComvive(');
const beginGroup = findGroup('$connexio->beginTransaction();');
const insertResponsible = findGroup('INSERT INTO respGrups');
const insertParticipant = findGroup('INSERT INTO inscripcions');
const commitGroup = findGroup('$connexio->commitTransaction();');
const notifyCustomer = findGroup('$correuTo = $emailPersonaContacte;');
const returned = findGroup('return $hashIdPag;');
assert.match(groupMethod, /if \(\$numAlumnes < 1\)/,
    'GRUP: cal rebutjar altes sense participants');
assert.match(groupMethod, /if \(!\$trobat\)/,
    'GRUP: cal rebutjar trams comercials sense preu');
assert.doesNotMatch(groupMethod.slice(0, firstRecoveryEmail),
    /INSERT INTO (?:respGrups|inscripcions|poblacions_validar)/,
    'GRUP: cap INSERT anterior al primer correu intern');
assert.doesNotMatch(groupMethod.slice(beginGroup, commitGroup), /new MailSMTPComvive\(/,
    'GRUP: no enviar correus mentre la transaccio d\'inscripcio esta oberta');
assert.ok(engineCheck < reserved && reserved < firstRecoveryEmail,
    'GRUP: motor InnoDB i IDPAG han de validar-se abans del correu');
assert.ok(firstRecoveryEmail < beginGroup && beginGroup < insertResponsible &&
    insertResponsible < insertParticipant && insertParticipant < commitGroup &&
    commitGroup < notifyCustomer && notifyCustomer < returned,
    'GRUP: ordre del SMTP de recuperacio, transaccio i notificacions incorrecte');
assert.match(groupMethod, /'respGrups', 'inscripcions', 'poblacions_validar'/,
    'GRUP: verificar totes les taules escrites abans del commit');
assert.match(groupMethod, /\$connexio->rollbackTransaction\(\)/,
    'GRUP: rollback explicit absent');
assert.match(groupMethod, /catch \(Throwable \$enrollmentError\)/,
    'GRUP: falta recuperar errors de persistencia');
assert.match(groupMethod, /\$stmt->affected_rows !== 1/,
    'GRUP: comprovar insercions SQL sense dependre de mysqli strict');
const atomicBody = groupMethod.slice(beginGroup, commitGroup);
assert.match(atomicBody, /\$idPag\b/, 'GRUP: assignacio IDPAG absent dins transaccio');
assert.equal((atomicBody.match(/INSERT INTO respGrups/g) || []).length, 1);
assert.equal((atomicBody.match(/INSERT INTO inscripcions/g) || []).length, 1);
assert.match(groupMethod, /GRUP postcommit incident; idpag=/,
    'GRUP: registre d\'incidencia recuperable sense dades personals');
assert.match(groupMethod.slice(commitGroup), /catch \(Throwable \$postCommitError\)/,
    'GRUP: fallades SMTP post-commit no han de repetir la inscripcio');
assert.match(groupMethod.slice(commitGroup), /finally \{[\s\S]*?\$connexio->desconectarBD\(\)/,
    'GRUP: tancament de la connexio post-commit absent');

// Idempotencia: el journal s'escriu en el mateix COMMIT; mai no és un claim parcial.
const groupIdempotencySql = read('web/database/migrations/2026_10_14_group_enrollment_idempotency.sql');
assert.match(groupIdempotencySql, /PRIMARY KEY \(REQUEST_KEY\)/);
assert.match(groupIdempotencySql, /UNIQUE KEY uq_group_enrollment_idpag \(IDPAG\)/);
assert.match(groupIdempotencySql, /ENGINE=InnoDB/);
assert.match(group, /private \$groupEnrollmentRequestKey;/);
assert.match(group, /private \$groupEnrollmentCommitted = false;/);
assert.match(group, /bin2hex\(random_bytes\(16\)\)/, 'GRUP: clau aleatoria 128 bits');
assert.match(group, /preg_match\('\/\^\[a-f0-9\]\{32\}\$\/D'/,
    'GRUP: cal validar la clau, no regenerar-la en cada reintent');
assert.match(group, /private function groupEnrollmentCommittedToken\(/);
const groupPreCheck = findGroup('$completedGroupToken = $this->groupEnrollmentCommittedToken(');
const groupJournal = findGroup('INSERT INTO group_enrollment_attempts');
const groupConflictCheck = findGroup('$completedAfterConflict = $this->groupEnrollmentCommittedToken(');
assert.ok(engineCheck < groupPreCheck && groupPreCheck < reserved,
    'GRUP: lookup abans de nou IDPAG i SMTP');
assert.ok(beginGroup < groupJournal && groupJournal < insertResponsible,
    'GRUP: UNIQUE request a la mateixa transaccio que responsable i alumnes');
assert.ok(commitGroup < groupConflictCheck,
    'GRUP: recuperar resultat despres de conflicte SQL sense nova alta');
assert.match(groupMethod, /hash\('sha256', serialize\(array\(/,
    'GRUP: fingerprint autentic de les dades comercials i alumnes');
assert.match(groupMethod, /\$this->groupEnrollmentCommitted = true;/);
assert.match(group, /hash_equals\(\(string\) \$previousHash/,
    'GRUP: una clau no pot representar dues compres diferents');
assert.match(groupMethod.slice(beginGroup, commitGroup), /\$requestStmt->affected_rows !== 1/,
    'GRUP: verificacio del journal abans de crear participants');
assert.match(groupIdempotencySql, /NOTIFICATION_STATUS ENUM\('PENDING', 'SMTP_ACCEPTED', 'REVIEW_REQUIRED'\)/,
    'GRUP: estat durable de notificacio absent');
assert.match(groupIdempotencySql, /DEFAULT 'PENDING'/,
    'GRUP: un crash post-COMMIT ha de quedar marcat com a estat pendent');
assert.match(group, /private function groupEnrollmentNotificationStatus\(/,
    'GRUP: falta el writer de resultat del transport');
assert.match(group, /private function groupRequireSmtpAccepted\(/,
    'GRUP: la comprovacio del resultat send() es obligatoria');
const groupPostCommit = groupMethod.slice(commitGroup);
assert.equal((groupPostCommit.match(/groupRequireSmtpAccepted\(\$mail/g) || []).length, 5,
    'GRUP: tots els 5 enviaments post-COMMIT han de verificar send()');
assert.match(groupPostCommit, /groupEnrollmentNotificationStatus\(\$connexio, \$groupRequestKey, 'SMTP_ACCEPTED'\)/,
    'GRUP: estat ACCEPTED nomes despres de tots els correus');
assert.match(groupPostCommit, /groupEnrollmentNotificationStatus\(\$connexio, \$groupRequestKey, 'REVIEW_REQUIRED'\)/,
    'GRUP: fallada de correu ha de requerir revisio manual');
assert.match(groupPostCommit, /GRUP mail journal pending; idpag=/,
    'GRUP: fallada de persistencia de l\'estat no ha de semblar una notificacio correcta');
assert.match(group, /if \(\$this->groupEnrollmentCommitted\)/,
    'GRUP: la següent compra legítima necessita una altra clau');

// La ruta de GRUP del codi-drive era un mutador GET i ha quedat staged per revisar.
const groupEndpoint = read('web/ajax/enviaDades_DescompteGrup.php');
const groupFrontend = read('web/js1619773569/mostrarDescompteGrup.min.js');
assert.match(groupEndpoint, /REQUEST_METHOD'\] \?\? ''\) !== 'POST'/);
assert.match(groupEndpoint, /hash_equals\(\$expectedCsrf, \$providedCsrf\)/,
    'GRUP: token CSRF ha d\'estar vinculat a la sessio');
assert.match(groupEndpoint, /unserialize\(\$_SESSION\['descompteGrup'\]/,
    'GRUP: cal preservar objecte+nonce de sessio');
assert.match(groupEndpoint, /\$_SESSION\['descompteGrup'\] = serialize\(\$descompteGrup\)/,
    'GRUP: sessio desada despres de la resposta');
assert.match(groupEndpoint, /instanceof DescompteGrup/);
assert.doesNotMatch(groupEndpoint, /\$_GET\[/,
    'GRUP: cap parametre GET pot modificar inscripcions');
const groupSubmit = groupFrontend.slice(groupFrontend.indexOf('function enviarDades()'), groupFrontend.indexOf('//Mostra el modal d\'afegir alumne'));
assert.match(groupSubmit, /method: "POST"/, 'GRUP: POST al fitxer JS executable');
assert.match(groupSubmit, /csrf_token: \$\("#grup-inscripcio-csrf"\)\.val\(\)/, 'GRUP: CSRF real en el payload');
assert.match(groupSubmit, /url: "\/ajax\/enviaDades_DescompteGrup.php"/, 'GRUP: endpoint mateix host');
assert.doesNotMatch(groupSubmit, /method: "GET"/, 'GRUP: el mutador no pot seguir fent GET');
assert.match(groupSubmit, /window.location.origin \+ "\/descompte-curs-grup\/confirmacio\/"/,
    'GRUP: la confirmacio ha de quedar al WEB actiu');
assert.doesNotMatch(groupFrontend, /https:\/\/www\.prisma\.cat\//,
    'GRUP: cap peticio o asset intern pot apuntar fixament a produccio');
assert.match(group, /id='grup-inscripcio-csrf'/,
    'GRUP: el resum ha de publicar el CSRF en el seu formulari');
assert.match(read('intranet/legacy-idpag/Intranet-nova-idpag.patch'), /\+\s*\$idPagBD = \$conWeb->reserveIdPag\(\)/);
const directIntranet = read('intranet/Intranet.php');
assert.ok(directIntranet.includes('$idPagBD = $conWeb->reserveIdPag();'),
    'Direct intranet: persistent allocator call absent');
assert.ok(directIntranet.includes('if ( $idpag == 0 )'),
    'Direct intranet: existing IDPAG must be preserved');
for (const old of ['buscarIdPagInsc', 'lastIdPag', 'idPagLockReserved', '->releaseIdPag(']) {
    assert.ok(!directIntranet.includes(old), 'Direct intranet: old allocator reference ' + old);
}
// Una transaccio iniciada amb START TRANSACTION pot coexistir amb @@autocommit=1.
// El comptador no pot dependre de la connexio d'inscripcio.
const reserveMethod = web.slice(web.indexOf('function reserveIdPag('), web.indexOf('function releaseIdPag('));
assert.match(reserveMethod, /\$db = new mysqli\(\$this->servidor/, 'WEB: allocator must use a dedicated connection');
assert.match(reserveMethod, /\$db->query\('SELECT @@autocommit AS enabled'\)/, 'WEB: dedicated connection autocommit check');
assert.match(reserveMethod, /if \(\$lockHeld\)/, 'WEB: lock release should be conditional');
assert.match(reserveMethod, /\$db->close\(\)/, 'WEB: dedicated connection must close');
assert.doesNotMatch(reserveMethod, /\$this->connexio->(?:query|prepare|commit|rollback)\(/, 'WEB: allocator must not use business connection');
assert.doesNotMatch(reserveMethod, /\$this->releaseIdPag\(\)/, 'WEB: do not release a lock on the business connection');
assert.ok(!web.includes('->get_autocommit('), 'mysqli has no get_autocommit()');
assert.ok(web.includes('SELECT @@autocommit AS enabled'), 'autocommit guard missing');

console.log('IDPAG contracte estatic: WEB, intranet directa, SQL i 6 callers OK. No es prova MySQL ni SMTP.');
