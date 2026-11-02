<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\HistoricalStudentHistorySourcePreflight as P;
function r(string|int $id,string $dni): array {return ['ID'=>$id,'DNI'=>$dni];}
$passed=0;$failed=[];
function good(string $name,callable $fn,mixed $expected):void {global $passed,$failed;try{$actual=$fn();$ok=$actual===$expected;}catch(Throwable $e){$actual=$e->getMessage();$ok=false;}echo ($ok?'PASS ':'FAIL '),$name,"\n";if($ok)$passed++;else$failed[]=['name'=>$name,'actual'=>$actual,'expected'=>$expected];}
function bad(string $name,callable $fn,string $expected):void {global $passed,$failed;try{$fn();$actual='ACCEPTED';}catch(InvalidArgumentException $e){$actual=$e->getMessage();}catch(Throwable $e){$actual=get_class($e).':'.$e->getMessage();}$ok=$actual===$expected;echo ($ok?'PASS ':'FAIL '),$name,"\n";if($ok)$passed++;else$failed[]=['name'=>$name,'actual'=>$actual,'expected'=>$expected];}
good('contiguous-student-rows',fn()=>P::inspect([r(1,'12345A'),r(2,'12345A')]),['enrollments'=>2,'student_groups'=>1,'invalid_identity_rows'=>0]);
good('separate-student-rows',fn()=>P::inspect([r(1,'12345A'),r(2,'12345B')]),['enrollments'=>2,'student_groups'=>2,'invalid_identity_rows'=>0]);
good('five-characters-supported',fn()=>P::inspect([r(1,'12345')]),['enrollments'=>1,'student_groups'=>1,'invalid_identity_rows'=>0]);
good('nonbreaking-space-review',fn()=>P::inspect([r(1,"12345678\u{00A0}")]),['enrollments'=>1,'student_groups'=>1,'invalid_identity_rows'=>1]);
good('empty-short-space-review',fn()=>P::inspect([r(1,''),r(2,'1234'),r(3,'123 45')]),['enrollments'=>3,'student_groups'=>3,'invalid_identity_rows'=>3]);
good('tab-trim-format-not-identity',fn()=>P::inspect([r(1,"12345678A\t")]),['enrollments'=>1,'student_groups'=>1,'invalid_identity_rows'=>0]);
good('leading-zeros-canonical-id',fn()=>P::canonicalId('00025'),25);
good('known-source-id-with-zeros',fn()=>P::requireKnownId('00025',[25=>true]),25);
bad('unknown-source-id',fn()=>P::requireKnownId(25,[26=>true]),'ORPHAN_SOURCE_ENROLLMENT_LINK');
bad('noncontiguous-subject',fn()=>P::inspect([r(1,'12345A'),r(2,'12345B'),r(3,'12345A')]),'INPUT_NOT_GROUPED_BY_STUDENT');
bad('decreasing-in-group',fn()=>P::inspect([r(2,'12345A'),r(1,'12345A')]),'SOURCE_ENROLLMENT_IDS_NOT_ORDERED');
bad('duplicate-global-id',fn()=>P::inspect([r(1,'12345A'),r(1,'12345B')]),'DUPLICATE_SOURCE_ENROLLMENT_ID');
bad('zero-id',fn()=>P::inspect([r('0','12345A')]),'INVALID_SOURCE_ENROLLMENT_ID');
bad('empty-source',fn()=>P::inspect([]),'EMPTY_SOURCE_ENROLLMENT_EXPORT');
bad('missing-dni',fn()=>P::inspect([['ID'=>1]]),'INVALID_SOURCE_ENROLLMENT_ROW');
bad('overflow-id',fn()=>P::canonicalId(str_repeat('9',19)),'INVALID_SOURCE_ENROLLMENT_ID');
echo json_encode(['suite'=>'uc011-exact-owner-student-source-preflight','passed'=>$passed,'failed'=>count($failed),'errors'=>$failed,'real_data'=>false,'db_writes'=>false],JSON_THROW_ON_ERROR),"\n";
exit($passed===16&&$failed===[]?0:1);
