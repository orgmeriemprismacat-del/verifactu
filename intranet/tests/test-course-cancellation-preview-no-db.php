<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/CourseCancellationPreview.php';
require_once __DIR__ . '/../app/CourseCancellationPreviewView.php';
function check(bool $ok, string $name): void { if (!$ok) { throw new RuntimeException($name); } echo "PASS: $name\n"; }
function rejected(Closure $f, int $code): bool { try { $f(); } catch (Throwable $e) { return $e->getCode() === $code; } return false; }
$fixture=['edition'=>['key'=>'2026:12:CURS','state'=>'1'],'rooms'=>[['AULA'=>'A','ID_CUHO'=>2]],
'legacy_rooms'=>[],'tutors'=>[['NOM'=>'<script>','COGNOMS'=>'Prova','AULA'=>'A']],'future_editions'=>[],
'enrollments'=>[]];
foreach (['0','1','M','X','C','?'] as $i=>$state) {
    $fixture['enrollments'][]=['id'=>$i+1,'state'=>$state,'web_paid_cents'=>$i===0?10000:0,'web_due_cents'=>15000,
        'invoice_hint'=>$i===1,'payment_link_hint'=>$i===0];
}
$p=CourseCancellationPreview::build($fixture);
check($p['counts']['academic_cancellations']===1,'preserves only state 0');
check($p['counts']['closed']===2 && $p['counts']['review']===3,'closed preserved; states 1/M and unknown review only');
check($p['counts']['invoice_hints']===1 && $p['enrollments'][1]['fiscal_action']==='CHECK_COVERAGE','invoice before payment');
check($p['enrollments'][0]['available_cents']===null,'WEB not authority');
check($p['enrollments'][1]['economic_action']==='READ_SIF_AND_REVIEW','zero WEB not proof');
check(!$p['execution_allowed'],'preview never writes');
check(rejected(fn()=>CourseCancellationPreview::confirm($fixture,$p['fingerprint'],false),422),'explicit confirmation');
check(CourseCancellationPreview::confirm($fixture,$p['fingerprint'],true)['http_status']===503,'dependency gate remains closed');
$changed=$fixture; $changed['enrollments'][0]['web_paid_cents']++;
check(rejected(fn()=>CourseCancellationPreview::confirm($changed,$p['fingerprint'],true),409),'stale snapshot');
$duplicate=$fixture; $duplicate['enrollments'][]=$duplicate['enrollments'][0];
check(rejected(fn()=>CourseCancellationPreview::build($duplicate),409),'duplicate enrollment');
$negative=$fixture; $negative['enrollments'][0]['web_paid_cents']=-1;
check(rejected(fn()=>CourseCancellationPreview::build($negative),409),'negative money');
check(CourseCancellationPreview::childKey('op-1',1)===CourseCancellationPreview::childKey('op-1',1),'stable retry');
check(CourseCancellationPreview::childKey('op-1',1)!==CourseCancellationPreview::childKey('op-1',2),'per child identity');
$html=renderCourseCancellationPreview($p);
check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'escaped tutor');
check(str_contains($html,'button type="button" disabled'),'execution disabled');
