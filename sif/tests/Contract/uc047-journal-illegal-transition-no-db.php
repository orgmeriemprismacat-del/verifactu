<?php
declare(strict_types=1);
require dirname(__DIR__, 2).'/src/Exception/SifException.php';
require dirname(__DIR__, 2).'/src/Repository/LegacySummaryProjectionJournal.php';
require dirname(__DIR__).'/Support/Uc047JournalPdo.php';
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;
use Prisma\Sif\Exception\SifException;
$journal=new LegacySummaryProjectionJournal();
$db=new Uc047JournalPdo();
$payload=['version'=>2,'uuid_factura'=>'11111111-1111-4111-8111-111111111111','uuid_payment'=>null,
'num_visible'=>'A2026/7','estat_cobrament'=>'PAID','revision'=>1,
'snapshot_hash'=>hash('sha256',json_encode(['A2026/7','PAID'],JSON_THROW_ON_ERROR)),
'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>100]]];
$ok=[['source_type'=>'INSCRIPCIO','source_id'=>11,'result'=>'UPDATED']];
$review=[['source_type'=>'INSCRIPCIO','source_id'=>11,'result'=>'REVIEW_REQUIRED']];
$retry=[['source_type'=>'INSCRIPCIO','source_id'=>11,'result'=>'RETRY']];
$passed=0;$failed=0;
function check(bool $yes,string $name):void {global $passed,$failed; if($yes){$passed++;echo "PASS $name\n";}else{$failed++;echo "FAIL $name\n";}}
function rejects(callable $f,string $name):void {try{$f();check(false,$name);}catch(SifException $e){check($e->getCode()===409,$name.' 409');}}
$key=$journal->beginAttempt($db,$payload);
$journal->finish($db,$key,'REVIEW_REQUIRED',$review,'CONFLICT');
$events=count($db->events);
rejects(fn()=>$journal->finish($db,$key,'VERIFIED',$ok,null),'REVIEW_REQUIRED cannot turn VERIFIED without reviewed reopen');
check($db->projections[$key]['STATUS']==='REVIEW_REQUIRED' && count($db->events)===$events,'Review status and events immutable');
$journal->reopen($db,$key,'qa','SOURCE_FIXED');
rejects(fn()=>$journal->finish($db,$key,'VERIFIED',$ok,null),'RETRY cannot turn VERIFIED without a new attempt');
$journal->beginAttempt($db,$payload);
$journal->finish($db,$key,'VERIFIED',$ok,null);
$events=count($db->events);
rejects(fn()=>$journal->finish($db,$key,'REVIEW_REQUIRED',$review,'CONFLICT'),'VERIFIED cannot become REVIEW_REQUIRED absent new attempt');
check($db->projections[$key]['STATUS']==='VERIFIED' && count($db->events)===$events,'VERIFIED unchanged after rejected terminal rewrite');
$new=$payload;$new['revision']=2;$new['estat_cobrament']='REFUNDED';$new['snapshot_hash']=hash('sha256',json_encode(['A2026/7','REFUNDED'],JSON_THROW_ON_ERROR));
$newKey=$journal->beginAttempt($db,$new);$journal->finish($db,$newKey,'VERIFIED',$ok,null);
$journal->supersede($db,$key,$newKey);
$events=count($db->events);
rejects(fn()=>$journal->finish($db,$key,'VERIFIED',$ok,null),'SUPERSEDED cannot be revived with direct finish');
check($db->projections[$key]['STATUS']==='SUPERSEDED' && $db->projections[$key]['SUPERSEDED_BY']===$newKey && count($db->events)===$events,'SUPERSEDED remains linked and terminal');
echo "UC047 journal illegal transitions: $passed PASS / $failed FAIL\n";
exit($failed===0?0:1);
