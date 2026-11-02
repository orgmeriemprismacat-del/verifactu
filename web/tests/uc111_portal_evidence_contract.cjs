'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Offline structural contract for owner-only WEB route: no PHP execution or DB.
const fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const root=path.join(__dirname,'..');
const php=fs.readFileSync(sourcePath(path.join(root,'ajax/uc111PortalEvidenceInternal.php')),'utf8');
const policy=fs.readFileSync(sourcePath(path.join(root,'inc/Uc111PortalEvidenceAdmission.php')),'utf8');
const transport=fs.readFileSync(sourcePath(path.join(root,'inc/SifNovicePrivateEvidenceClient.php')),'utf8');
const portal=fs.readFileSync(sourcePath(path.join(root,'../intranet-alumne/ajax/cursos/enviarTitulacioNovell.php')),'utf8');
let count=0;const check=(c,msg)=>{assert.ok(c,msg);count++};
check(php.indexOf("getenv('UC111_PORTAL_EVIDENCE_ENABLED')")<php.indexOf('require_once'),'default off before includes');
check(php.includes("Uc111PortalEvidenceSignedProtocol::verify($_SERVER,$raw)"),'signed protocol before DB');
check(php.indexOf('::verify($_SERVER,$raw)')<php.indexOf('WebDatabaseConfig::read()'),'before DB credentials');
check(php.includes('Uc111PortalEvidenceAdmission::assertInnoDb($db)'),'InnoDB preflight');
check(php.includes('assertBoundEnrollment($db,$principal,$id,true)'),'automatic canonical Moodle.username owner check with FOR UPDATE');
check(php.includes('assertPendingJasom($db,$id)'),'raw JASOM pending');
check(php.includes('submitVerifiedPortalBytes('),'PAY only after owner check');
check(php.includes('if ($active)')&&php.includes('$db->rollback()'),'rollback on ambiguous failure');
check(php.includes('$db->commit()'),'release owner lock after PAY');
check(!php.includes('SELECT * FROM params')&&!php.includes('MailSMTP'),'no legacy email or URL');
check(policy.includes("'inscripcions','recent_titulat'") && !policy.includes('uc106_campus_enrollment_binding'),'only live WEB InnoDB tables; no obsolete binding');
check(policy.includes("r.VALIDAT")&&policy.includes("[0,'0']"),'pending statuses strict');
check(portal.indexOf("getenv('UC111_PORTAL_EVIDENCE_ENABLED')")<portal.indexOf('CampusPaymentSession'),'portal default off');
check(portal.includes('confirm_sesskey')&&portal.includes('CampusPaymentSession::principal()'),'authenticated session/CSRF');
check(portal.includes('Uc106VerifiedCampusAccess::assertBoundEnrollment'),'Moodle username maps to WEB.USUARI automatically');
check(!portal.includes('$_POST[\'dni\']')&&!portal.includes('$_POST[\'canonical_party_key\']'),'no browser identity');
check(transport.includes('?string $partyKey, int $max'), 'private evidence transport receives checked max bytes');
check(transport.includes("'WEB_AUTHORIZED_UPLOAD', $partyKey, $max"), 'regular upload passes max bytes');
check(transport.includes("'WEB_VERIFIED_CAMPUS', null, $max"), 'verified portal passes max bytes');
check(transport.includes('if (!curl_setopt_array($curl, $options))'), 'cURL options failure blocks transport');
console.log(`UC111 portal WEB boundary static: ${count} PASS / 0 FAIL; no DB/HTTP.`);
const ingressSource=sourcePath(path.join(root,'../sif/src/Service/NovicePromotionEvidenceIngress.php'));
if(fs.existsSync(ingressSource)) {
  const ingress=fs.readFileSync(ingressSource,'utf8');
  check(ingress.includes('WEB_VERIFIED_CAMPUS'),'portal source explicit');
  check(ingress.includes('$useWebLock ?'), 'PAY conditional WEB FOR UPDATE');
  check(ingress.includes('$localWebLock'), 'separate remote owner lock');
  check(ingress.includes('if ($localWebLock &&'), 'PAY must not commit WEB transaction owned by caller');
}
