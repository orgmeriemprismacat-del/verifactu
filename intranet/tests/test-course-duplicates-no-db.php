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
duplicateCheck(str_contains($html,'?pagina=2') && !str_contains($html,'?pagina=0'),'next page');
$no=CourseDuplicateView::render(['rows'=>[$row],'has_more'=>false],2,false);
duplicateCheck(!str_contains($no,'/alumnes/mostrar-alumne/') && str_contains($no,'?pagina=1'),'permission and previous page');
duplicateCheck(str_contains(CourseDuplicateView::render(['rows'=>[],'has_more'=>false],1,false),'No hi ha resultats'),'empty state');
echo "NOT VERIFIED: MySQL, HTTP, session, ACL, PHP 8.5 hosting and deployment\n";
