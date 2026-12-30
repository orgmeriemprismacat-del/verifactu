<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/CourseDuplicateView.php';
function duplicateCheck(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS $name\n";
}
$sql = CourseDuplicateReader::sql();
duplicateCheck(str_starts_with($sql,'SELECT ') && !preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE INTO)\b/i',$sql),'SELECT only');
duplicateCheck(str_contains($sql,'INTERVAL 30 DAY') && substr_count($sql,"NOT LIKE '%REVISAT DUPLICAT%'")===2,'legacy window and marker');
duplicateCheck(str_contains($sql,'LIMIT 51 OFFSET ?') && str_contains($sql,'q.id DESC'),'bounded pagination');
foreach (['0','-1','1e2','1000000',[],null] as $bad) {
    try { CourseDuplicateReader::pageNumber($bad); throw new LogicException('invalid page accepted'); }
    catch (RuntimeException $e) { duplicateCheck($e->getCode()===404,'invalid page rejected'); }
}
duplicateCheck(CourseDuplicateReader::pageNumber('2')===2,'valid page');
$row=['id'=>1,'year'=>'2026','month'=>'12','course'=>'C<1','dni'=>'X-1','email'=>'<script>alert(1)</script>',
      'date'=>'2026-12-14 08:00:00','state'=>'0','price'=>'60.00','paid'=>'10.00','pending'=>1,'reason'=>'DUPLICAT'];
$html=CourseDuplicateView::render(['rows'=>[$row],'has_more'=>true],1,true);
duplicateCheck(str_contains($html,'<td>2026</td><td>12</td><td>C&lt;1</td>'),'correct column order');
duplicateCheck(!str_contains($html,'<script>') && str_contains($html,'&lt;script&gt;'),'escaped data');
duplicateCheck(str_contains($html,'/alumnes/mostrar-alumne/#/X-1') && !str_contains($html,'https://intranet.prisma.cat'),'same-origin student link');
duplicateCheck(str_contains($html,'duplicate-pending') && str_contains($html,'duplicate-payment-label">Pendent'), 'pending row and non-color status');
duplicateCheck(str_contains($html,'duplicate-state-pending">NO INSCRIT'), 'original not-enrolled badge');
duplicateCheck(str_contains($html,'Inscripció duplicada') && str_contains($html,'14/12/2026 08:00:00'), 'reason and date');
duplicateCheck(str_contains($html,'aria-label="Consultar l’alumne de la matrícula 1 (finestra nova)"') && str_contains($html,'rel="noopener noreferrer"'), 'accessible safe student link');
duplicateCheck(str_contains($html,'scope="col"') && str_contains($html,'tabindex="0"'), 'accessible scrollable table');
duplicateCheck(!str_contains($html,'>Duplicats</h2>') && str_contains($html,'Inscripcions per revisar'), 'single shell title');
$midnight = CourseDuplicateView::render(['rows'=>[array_replace($row,[
    'date'=>'2026-11-30 00:00:00','paid'=>null,'pending'=>1
])],'has_more'=>false],1,true);
duplicateCheck(str_contains($midnight,'<td>30/11/2026</td>') &&
    !str_contains($midnight,'30/11/2026 00:00:00'), 'original date format omits exactly midnight');
duplicateCheck(str_contains($midnight,'<td class="duplicate-amount">—<span class="duplicate-payment-label">Pendent</span></td>'),
    'NULL payment displayed as missing, not invented as a paid amount');
$other = array_replace($row, ['state'=>'1','pending'=>0,'reason'=>'REALITZAT','dni'=>'X / 2','paid'=>'60.00']);
$paid = CourseDuplicateView::render(['rows'=>[$other],'has_more'=>false],1,true);
duplicateCheck(str_contains($paid,'duplicate-state-active">INSCRIT') && !str_contains($paid,'duplicate-pending'), 'original enrolled badge, paid row');
duplicateCheck(str_contains($paid,'Curs ja realitzat') && str_contains($paid,'#/X%20%2F%202'), 'realitzat and encoded document');
$derived = CourseDuplicateView::render(['rows'=>[array_replace($other,['reason'=>'DERIVAT','dni'=>' '])],'has_more'=>false],1,true);
duplicateCheck(str_contains($derived,'Curs derivat') && !str_contains($derived,'/alumnes/mostrar-alumne/'), 'derivat and no empty document link');
duplicateCheck(str_contains($html,'?pagina=2') && !str_contains($html,'?pagina=0'),'next page');
$no=CourseDuplicateView::render(['rows'=>[$row],'has_more'=>false],2,false);
duplicateCheck(!str_contains($no,'/alumnes/mostrar-alumne/') && str_contains($no,'?pagina=1'),'permission and previous page');
duplicateCheck(str_contains(CourseDuplicateView::render(['rows'=>[],'has_more'=>false],1,false),'No hi ha resultats'),'empty state');
echo "NOT VERIFIED: MySQL, HTTP, session, ACL, PHP 8.5 hosting and deployment\n";
