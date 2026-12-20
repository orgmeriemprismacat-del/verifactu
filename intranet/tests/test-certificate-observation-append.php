<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }

require_once dirname(__DIR__).'/app/IntranetStudentPersonalEditor.php';
require_once dirname(__DIR__).'/app/IntranetAcademicCertificateService.php';

$n=0;
$check=static function(bool $ok,string $label) use (&$n):void {
    if (!$ok) throw new RuntimeException($label);
    ++$n;
};
$reject=static function(callable $fn,int $code,string $label) use ($check):void {
    try { $fn(); } catch (RuntimeException $error) { $check($error->getCode()===$code,$label); return; }
    throw new RuntimeException('Unexpected acceptance: '.$label);
};
$before='12/11/2026 (D)  ';
$note='Revisió acadèmica';
$after=IntranetStudentPersonalEditor::appendCertificateNote($before,$note);
$check($after===$before.' - Nota: '.$note,'Exact original bytes preserved');
$check(IntranetStudentPersonalEditor::appendCertificateNote(null,'Primera nota')==='Nota: Primera nota','Empty journal');
$check(strlen(IntranetStudentPersonalEditor::appendCertificateNote('',str_repeat('a',127)))===133,'Reserve one subsequent issuance');
$reject(static fn()=>IntranetStudentPersonalEditor::appendCertificateNote('',str_repeat('a',128)),409,'Overflow');
$reject(static fn()=>IntranetStudentPersonalEditor::appendCertificateNote($before,'19/12/2026 (P)'),422,'Cannot impersonate generated PDF');
$reject(static fn()=>IntranetStudentPersonalEditor::appendCertificateNote($before,'<script>'),422,'Unsafe note');
$reject(static fn()=>IntranetStudentPersonalEditor::appendCertificateNote($before,''),422,'No removal');
$plan=IntranetStudentPersonalEditor::plan('enrollment',42,'TEST-A',['obs_cert'=>['old'=>$before,'value'=>$note]]);
$check($plan['params']===[$after,42,'TEST-A',$before],'Atomic compare old OBS CERT');
$check(str_contains($plan['sql'],'BINARY i.DNI = BINARY ?') && str_contains($plan['sql'],'BINARY CONVERT(i.`OBS CERT` USING utf8mb4) <=> BINARY ?'),'Exact enrollment and journal CAS');
$reject(static fn()=>IntranetStudentPersonalEditor::plan('general',42,'TEST-A',['obs_cert'=>['old'=>$before,'value'=>$note]]),422,'Not general student write');
$reject(static fn()=>IntranetStudentPersonalEditor::plan('payment',42,'TEST-A',['obs_cert'=>['old'=>$before,'value'=>$note]]),422,'Not a financial write');
$next=IntranetAcademicCertificateService::appendJournal($after,'DIGITAL',new DateTimeImmutable('2026-12-19'));
$check($next===$after.' - 19/12/2026 (D)','Subsequent PDF journal append preserves administrative observation');
echo 'CERTIFICATE OBSERVATION APPEND: '.$n.' PASS (no DB)'.PHP_EOL;
