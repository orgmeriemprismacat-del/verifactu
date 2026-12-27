<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetStudentProfileDetails.php';
require_once __DIR__.'/../app/IntranetEnrollmentAcademicReader.php';
require_once __DIR__.'/../app/IntranetEnrollmentPaymentReader.php';
require_once __DIR__.'/../app/IntranetStudentProfileRecovery.php';

function checkNative(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
function domNative(string $html): array {
    $dom=new DOMDocument('1.0','UTF-8');
    $old=libxml_use_internal_errors(true);
    try {
        checkNative($dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET),'DOM parse');
    } finally {libxml_clear_errors();libxml_use_internal_errors($old);}
    return [$dom,new DOMXPath($dom)];
}
// A representative already-sanitized legacy profile, including hidden anchor,
// optional values and an unknown field. No read, write or DB in this test.
[$dom,$xp]=domNative('<section id="dades-personals"><div><p class="titol-apartat">Dades personals
<button type="button" class="prisma-edit-general" style="display:none">edit</button></p><button id="mostra-tots-registres"></button></div>
<div class="apartat"><div class="d-flex"><div class="field-wrap hide"><label>ID</label><div id="id-cercat">42</div></div>
<div class="field-wrap"><label>NOM</label><div id="nom-cercat">Noelle</div></div><div class="field-wrap"><label>COGNOMS</label><div id="cognoms-cercat">Silva</div></div>
<div class="field-wrap"><label>DNI</label><div id="dni-cercat">TEST123</div></div></div><div class="d-flex"><div class="field-wrap"><label>EMAIL</label><div id="email-cercat">test@example.invalid</div></div><div class="field-wrap"><label>ALTRE</label><div id="future-field">&lt;valor&gt;</div></div></div>
<div class="field-wrap" data-profile-field="TIPUS_DOCUMENT"><label>TIPUS DE DOCUMENT</label><div>No consta</div></div></div></section>');
$target=$xp->query('//*[@class="apartat"]')->item(0);
$layout=new ReflectionMethod(IntranetStudentProfileDetails::class,'layout');
$layout->invoke(null,$dom,$xp,$target);
checkNative($target->getAttribute('class')==='apartat v12-native-profile','Native grid');
checkNative($xp->query('.//*[contains(@class,"v12-native-value")]',$target)->length===7,'All wrappers preserved once');
foreach (['id-cercat','nom-cercat','cognoms-cercat','dni-cercat','email-cercat','future-field','mostra-tots-registres'] as $id)
    checkNative($xp->query('//*[@id="'.$id.'"]')->length===1,'Stable ID '.$id);
checkNative($xp->query('.//*[contains(@class,"v12-profile-name")]',$target)->item(0)->textContent==='Noelle Silva','Native name');
checkNative($xp->query('.//*[contains(@class,"v12-profile-actions")]//*[@id="mostra-tots-registres"]',$target)->length===1,'Records control inside actions');
checkNative($xp->query('.//*[contains(@class,"v12-profile-actions")]//*[contains(@class,"prisma-edit-general") and @style="display:none"]',$target)->length===1,'Edit still hidden pending authorization');
checkNative($xp->query('.//*[contains(@class,"prisma-edit-general") and @aria-label="Edita les dades personals"]/i[@aria-hidden="true"]',$target)->item(0)->textContent==='edit','Accessible pencil without changing edit permission');
checkNative($xp->query('//*[@id="future-field"]')->item(0)->textContent==='<valor>','No reinterpretation');
checkNative($xp->query('//*[@id="id-cercat"]/parent::*[contains(@class,"hide")]')->length===1,'Hidden anchor remains hidden');
$profile=IntranetStudentProfileRecovery::render(['NOM'=>'Example','COGNOMS'=>'Student','DNI'=>'TEST123'],[['ID'=>42,'ANY'=>'2026','MES'=>'12','CURS'=>'TEST','Grup'=>'B','INSCRIT'=>'1']],'Resultat');
[, $xp]=domNative($profile);
checkNative($xp->query('//*[contains(@class,"v12-recovery-grid")]/div')->length===14,'Recovery fields same grid');
checkNative($xp->query('//*[@id="info-academic-42"]')->length===1,'Recovery exact consultation');
checkNative($xp->query('//*[contains(@class,"prisma-edit-general")]')->length===0,'Recovery not promoted to editor');

$row=['A_PAGAR'=>'100.00','PAGAMENT'=>'0.00','DATA_PAG'=>'','IDPAG'=>'7','PAG_OBSERVACIONS'=>'<note>','FRACCIONAT'=>0,'FRACCIO'=>'','FACTURA_RELACIONADA'=>'','DATA_RECLAMACIO'=>'','RECLAMAT'=>''];
$html=IntranetEnrollmentPaymentReader::render($row,['matched'=>[],'review'=>[]],42);
[, $xp]=domNative($html);
checkNative($xp->query('//*[contains(@class,"v12-native-payment")]/section')->length===4,'Four native payment groups');
foreach(array_keys($row) as $field)
    checkNative($xp->query('//*[@id="prisma-payment-field-'.strtolower($field).'"]')->length===1,'Payment ID '.$field);
checkNative($xp->query('//*[@id="prisma-payment-field-pagament"]')->item(0)->textContent==='0.00','Actual zero preserved');
checkNative($xp->query('//*[@id="prisma-payment-field-pag_observacions"]')->item(0)->textContent==='<note>','Text escaped');
checkNative($xp->query('//*[contains(@class,"v12-payment-invoice-entry")]')->length===1,'Contextual entry pending authorized channel');
checkNative(!str_contains($html,'/alumnes/factura/#/enrollment/42'),'Full invoice route not bypassed');
echo "V12 native profile, recovery and payment DOM PASS (no DB)\n";
