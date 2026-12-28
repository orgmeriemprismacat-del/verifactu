<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseStatusReader.php';
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
check(CourseStatusReader::filters('2026','01','estat','0') === [2026,'01','estat',0], 'valid filters');
foreach ([[[], '01'],['2026','00'],['2026','13'],['2026','01','PAGAMENT'],['2026','01','codi',[]]] as $bad) {
    try { CourseStatusReader::filters(...$bad); throw new LogicException('invalid filter accepted'); }
    catch (RuntimeException $e) { check($e->getCode() === 422, 'invalid filter'); }
}
foreach (['0'=>'ANUL·LAT','1'=>'ACTIU','P'=>'PENDENT','T'=>'TANCAT','X'=>'ESTAT DESCONEGUT'] as $state=>$label) {
    check(CourseStatusReader::stateLabel((string)$state) === $label,'state');
}
$row = static fn($c,$t,$s,$p,$g,$n)=>['codi'=>$c,'titol'=>$t,'estat'=>$s,
    'estat_label'=>CourseStatusReader::stateLabel($s),'inscrits'=>4,'pagats'=>$p,'regals'=>$g,'entitats'=>$n];
$rows = [$row('B','Zulu','P',20,2,0),$row('A','<script>','1',1,1,2),$row('C','Alfa','0',8,0,0)];
check(array_column(CourseStatusReader::sortRows($rows,'estat',1),'codi') === ['A','C','B'],'state not paid');
check(array_column(CourseStatusReader::sortRows($rows,'estat',0),'codi') === ['B','C','A'],'state descending');
check(array_column(CourseStatusReader::sortRows($rows,'codi',0),'codi') === ['C','B','A'],'code descending');
check(array_column(CourseStatusReader::sortRows($rows,'titol',1),'codi') === ['A','C','B'],'title ascending');
check(CourseStatusReader::sortRows([],'codi',1) === [],'empty');
$body = CourseStatusReader::render($rows,2026,'01','estat',0);
check(str_contains($body,'2 REGALS') && str_contains($body,'1 REGAL)'),'gift plural independent');
check(substr_count($body,'infoCurs') === 3,'info icon both directions');
check(str_contains($body,"<h2 class='course-status-result-title'>RESULTATS DE LA CERCA 01/2026</h2>"),'visible semantic heading');
check(str_contains($body,'3 cursos'),'result count');
check(str_contains($body,'course-status-table-scroll') && str_contains($body,'table-bordered'),'responsive table wrapper');
check(substr_count($body,"class='sorting") === 3,'sortable original columns');
check(!str_contains($body,'<script>') && str_contains($body,'&lt;script&gt;'),'escaping');
check(!str_contains($body,'guardar-canvis-envia'),'no mutation');
check(str_contains(CourseStatusReader::render([],2026,'01','codi',1),'No hi ha cursos'),'empty state');
// Approved overlap: the reader renders one registered gift and the additional gift count,
 // without adding it to paid/registered totals or introducing an entity-specific column.
$gift = $row('REGAL','Regal valid','1',0,1,0);
$gift['inscrits'] = 1;
$giftHtml = CourseStatusReader::render([$gift],2026,'01','codi',1);
check(str_contains($giftHtml,'1 curs'),'singular count');
check(str_contains($giftHtml,"<td>1</td><td>0 (+ 1 REGAL)</td><td>0</td>"),'valid gift overlap display');
$entity = $row('USOC','Curs amb entitat','1',1,0,1);
$entity['inscrits'] = 1;
$entityHtml = CourseStatusReader::render([$entity],2026,'01','codi',1);
check(str_contains($entityHtml,"<td>1</td><td>1</td><td>1 D&#039;ENTITAT</td>"),'legacy entity display');
check(!str_contains($entityHtml,'<th>USOC</th>'),'no USOC-specific column');
check(!str_contains($giftHtml,'no implica liquidació completa ni conciliació SIF') && !str_contains($giftHtml,'course-status-source'),'unrequested projection text removed');
$sql = CourseStatusReader::sql();
check(str_contains($sql,"i.`INSC CURS` IN ('0','1')"),'original census ignores D and non-active enrollments');
require_once dirname(__DIR__).'/app/CourseCancellationPreview.php';
$source=['edition'=>['key'=>'2026:12:ACO','state'=>'1'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],'enrollments'=>[
    ['id'=>1,'state'=>'0','web_paid_cents'=>5000,'web_due_cents'=>10000,'invoice_hint'=>true,'payment_link_hint'=>true],
]];
$before=CourseCancellationPreview::build($source);
$source['enrollments'][]=['id'=>2,'state'=>'D','web_paid_cents'=>null]; // ignored before monetary evidence validation
$after=CourseCancellationPreview::build($source);
check($before===$after && $after['counts']['enrollments']===1,'D has no impact, counts or fingerprint');
check(str_contains(file_get_contents(dirname(__DIR__).'/app/CourseCancellationImpactReader.php'),"UPPER(i.`INSC CURS`)<>"),'D filtered before monetary parsing at source');

check(substr_count($sql,'?') === 4,'prepared period only');
check(str_contains($sql,'PAGAMENT > 0 AND A_PAGAR > 0'),'legacy paid partial');
check(str_contains($sql,'g.USAT=i.ID') && str_contains($sql,'g.FACT_REL <=> i.FACTURA_RELACIONADA'),'gift authority guard');
check(str_contains($sql,'i.A_PAGAR=0') && str_contains($sql,'COUNT(*) FROM regal g WHERE BINARY g.CODI=BINARY i.pag_observacions)=1') && str_contains($sql,'COUNT(*) FROM regal g WHERE g.USAT=i.ID)=1'),'gift eligibility uniqueness and zero amount');
check(str_contains($sql,"LIKE '%CURS REGAL%'") && str_contains($sql,'gift_candidate=1 AND valid_gift=1'),'only valid gifts in the common census');
check(str_contains($sql,"TRIM(COALESCE(ENTITAT,''))<>''") && str_contains($sql,"USOC_PAYMENT_MODEL='ENTITY_FINANCING'"),'entity and USOC financing enrollment');
$gift['regals_revisio']=2;check(str_contains(CourseStatusReader::render([$gift],2026,'01','codi',1),'2 regals en revisió'),'unverified gifts visibly separate');
check(preg_match('/^\s*SELECT\b/i',$sql)===1, 'actual read connection admits SELECT only');
check(str_contains(CourseStatusReader::sql(false),'NULL AS USOC_PAYMENT_MODEL') && !str_contains(CourseStatusReader::sql(false),'i.USOC_PAYMENT_MODEL'),'legacy WEB can read before optional USOC migration');
check(!preg_match('/\b(UPDATE|DELETE|INSERT|REPLACE)\b/i',$sql),'read only');
echo "CUR-010 no-db checks OK\n";
