<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetStudentEnrollmentScope.php';
use IntranetStudentEnrollmentScope as Scope;
$n=0;
function checkScope(bool $ok,string $why): void {
    global $n;
    if (!$ok) throw new RuntimeException($why);
    ++$n;
}
function rowScope(int $id,string $dni='TEST-A',int $visible=1,int $debtor=0,string $kind='I',string $state='1'): array {
    return ['ID'=>$id,'DNI'=>$dni,'ANY'=>'2026','MES'=>'12','CURS'=>'TEST<uno>','Grup'=>'A','TIPUS_INSC'=>$kind,
        'INSCRIT'=>$state,'VISIBLE_ORIGINAL'=>$visible,'DEUTOR'=>$debtor];
}
function legacyScope(int $id,string $title='Curs provat'): string {
    return '<tr><td>I</td><td>2026</td><td>12</td><td>TEST</td><td><span>INSCRIT</span></td><td>'.$title
        .'</td><td><button class="cns-academic-enrollment" id="info-academic-'.$id.'">info</button>'
        .'<button class="prisma-course-change-context" id="canvi-'.$id.'">canvi</button></td><td class="d-none">I</td></tr>';
}
function groupScope(string $id,string $rows,bool $error=false): string {
    return '<div id="'.$id.'" class="regCursos">'.($error?'<p class="alert-warning">No disponible</p>':'')
        .($rows!==''?'<p class="titol-apartat">Registres</p><table><tbody>'.$rows.'</tbody></table>':'').'</div>';
}
function fragmentScope(int $anchor,string $all='',string $pending='',string $active='',string $finished='',string $frozen='',bool $allError=false): string {
    return '<div class="card-body"><div id="dades-personals"><div id="id-cercat">'.$anchor.'</div></div><div id="moros">DEUTOR</div>'
        .groupScope('tots-cursos',$all,$allError).groupScope('cursos-pendents',$pending).groupScope('cursos-actius',$active)
        .groupScope('cursos-acabats',$finished).groupScope('cursos-congelats',$frozen).'</div>';
}
function xpathScope(string $html): DOMXPath {
    $dom=new DOMDocument('1.0','UTF-8');
    $prior=libxml_use_internal_errors(true);
    try { checkScope($dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET),'Parse scope'); }
    finally {libxml_clear_errors();libxml_use_internal_errors($prior);}
    return new DOMXPath($dom);
}
checkScope(str_contains(Scope::SQL,'DNI=? AND BINARY DNI=BINARY ?'),'Exact scope predicate');
checkScope(str_contains(Scope::SQL,"CASE WHEN `INSC CURS`!='D'")&&str_contains(Scope::SQL,'DEUTOR'),'Original duplicate and debtor meanings');
checkScope(str_contains(Scope::SQL,'LIMIT 2001')&&str_contains(Scope::SQL,'ORDER BY DATA_INSC DESC,ID DESC'),'Bounded stable scope');
$a=legacyScope(42);
$b=legacyScope(43,'Curs repetit');
$foreign=legacyScope(99,'ALTRA IDENTITAT');
$excluded=legacyScope(46,'Duplicat');
$ambiguous=legacyScope(44,'Curs A').legacyScope(44,'Curs B');
$html=fragmentScope(42,$a.$b.$b.$ambiguous.$foreign.$excluded,'',$a.$foreign,$a.$b,legacyScope(44,'Curs A'));
$rows=[rowScope(42)+['FACTURA_RELACIONADA'=>'123'],rowScope(43),rowScope(44),rowScope(45,'TEST-A',1,0,'P','0')+['FACTURA_RELACIONADA'=>'456'],rowScope(46,'TEST-A',0)];
$out=Scope::reconcile($html,'TEST-A',$rows);
$x=xpathScope($out);
checkScope(!str_contains($out,'ALTRA IDENTITAT')&&!str_contains($out,'info-academic-99'),'Foreign IDs never emitted');
checkScope(!str_contains($out,'info-academic-46'),'Original excluded duplicate not returned');
checkScope($x->query('//*[@id="tots-cursos"]//tbody/tr')->length===4,'Complete exact count');
checkScope($x->query('//*[@id="tots-cursos"][@data-v12-verified-count="4"]')->length===1,'Verified total marker');
checkScope($x->query('//*[@id="info-academic-42"]/ancestor::tr[@data-v12-invoice-linked="1"]')->length>0,'Exact positive WEB reference');
checkScope($x->query('//*[@id="info-academic-43"]/ancestor::tr[@data-v12-invoice-linked="0"]')->length>0,'No WEB reference');
checkScope($x->query('//*[@id="scope-info-45"]/ancestor::tr[@data-v12-invoice-linked="1"]')->length===1,'Partial row preserves original invoice reference');
checkScope(!Scope::hasInvoiceReference(null)&&!Scope::hasInvoiceReference('0')&&!Scope::hasInvoiceReference('bad'),'No invented reference');
checkScope($x->query('//*[@id="tots-cursos"]//*[@id="info-academic-43"]')->length===1,'Duplicate identical joins collapsed');
checkScope($x->query('//*[@id="cursos-actius"]//*[@id="info-academic-42"]')->length===1,'Last course day stays active');
checkScope($x->query('//*[@id="cursos-acabats"]//*[@id="info-academic-42"]')->length===0,'No same-day repeated group');
checkScope($x->query('//*[@id="cursos-acabats"]//*[@id="info-academic-43"]')->length===1,'Other established membership survives');
checkScope($x->query('//*[@id="tots-cursos"]//*[@id="scope-info-44"]')->length===1&&!str_contains($out,'Curs A')&&!str_contains($out,'Curs B'),'Ambiguous join degraded to exact WEB');
checkScope($x->query('//*[@id="cursos-congelats"]//*[@id="info-academic-44"]')->length===0,'Ambiguous record not assigned earned classification');
checkScope($x->query('//*[@id="scope-info-45" and @data-enrollment-id="45"]')->length===1,'Missing catalog record preserved');
checkScope($x->query('//*[@id="scope-info-45"]/ancestor::tr[@data-v12-incomplete="1"]//button')->length===1,'No unverified action buttons');
checkScope($x->query('//*[@id="scope-info-45" and contains(@class,"cns-academic-enrollment")]')->length===0,'Not a financial destination');
checkScope(str_contains($out,'TEST&lt;uno&gt;')&&!str_contains($out,'<uno>'),'Native WEB fields escaped');
checkScope(str_contains($out,'NO INSCRIT')&&str_contains($out,'PACK'),'Raw type and state preserved');
checkScope($x->query('//*[@id="moros"]')->length===0,'False collation-dependent debtor removed');
$debt=Scope::reconcile(fragmentScope(42),'TEST-A',[rowScope(42,'TEST-A',1,1,'I','M')]);
$x=xpathScope($debt);
checkScope($x->query('//*[@id="moros" and contains(@class,"v12-scope-debtor")]')->length===1,'Debtor only from exact snapshot');
checkScope($x->query('//*[@id="tots-cursos"]//*[@id="scope-info-42"]')->length===1,'All catalog rows may be reconstructed safely');
$failed=Scope::reconcile(fragmentScope(42,'','','','','',true),'TEST-A',[rowScope(42)]);
checkScope(str_contains($failed,'No disponible')&&str_contains($failed,'scope-info-42'),'Original read failure remains visible alongside exact rows');
$empty=Scope::reconcile(fragmentScope(42),'TEST-A',[rowScope(42,'TEST-A',0)]);
checkScope(str_contains($empty,'data-v12-verified-count="0"')&&str_contains($empty,'No hi ha inscripcions consultables'),'Verified empty distinct from unavailable');
try {Scope::reconcile(fragmentScope(43),'TEST-A',[rowScope(42)]);checkScope(false,'stale anchor accepted');}
catch (RuntimeException $e) {checkScope($e->getCode()===409,'Latest profile anchor checked');}
try {Scope::reconcile(fragmentScope(42),'TEST-A',[rowScope(42,'test-a')]);checkScope(false,'foreign read accepted');}
catch (RuntimeException $e) {checkScope($e->getCode()===503,'Exact DNI validated in scope');}
try {Scope::reconcile(fragmentScope(42),'TEST-A',[]);checkScope(false,'missing student accepted');}
catch (RuntimeException $e) {checkScope($e->getCode()===404,'Missing scope rejected');}
echo "STUDENT_ENROLLMENT_SCOPE: $n PASS (native PHP DOM, no DB)\n";
