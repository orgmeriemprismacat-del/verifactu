<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/IndividualSpecialistCancellationReadiness.php';
use Prisma\Sif\Service\IndividualSpecialistCancellationReadiness as Readiness;
$n=0;
function check(bool $valid):void{global $n;++$n;if(!$valid)throw new RuntimeException('contract assertion '.$n);}
check(Readiness::tableStatus(null,[],['id'])==='TABLE_MISSING');
check(Readiness::tableStatus('MyISAM',['id'],['id'])==='ENGINE_NOT_TRANSACTIONAL');
check(Readiness::tableStatus('InnoDB',['id'],['id','approval_json'])==='COLUMN_MISSING');
check(Readiness::tableStatus('InnoDB',['ID','ACK_JSON'],['id','ack_json'])==='READY');
$pk=['COLUMN_NAME'=>'enrollment_id','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'SUB_PART'=>null];
check(Readiness::journalPrimaryKey([$pk]));
check(!Readiness::journalPrimaryKey([]));
check(!Readiness::journalPrimaryKey([$pk,$pk]));
check(!Readiness::journalPrimaryKey([array_replace($pk,['NON_UNIQUE'=>1])]));
check(!Readiness::journalPrimaryKey([array_replace($pk,['COLUMN_NAME'=>'approval_hash'])]));
check(!Readiness::journalPrimaryKey([array_replace($pk,['SUB_PART'=>8])]));
$executor=file_get_contents(__DIR__.'/../../intranet/app/IndividualSpecialistCancellationExecutor.php');
check(substr_count($executor,'IndividualSpecialistCancellationReadiness::assertReady')===2);
check(strpos($executor,'IndividualSpecialistCancellationReadiness::assertReady')<strpos($executor,'INSERT INTO'));
check(strrpos($executor,'IndividualSpecialistCancellationReadiness::assertReady')<strpos($executor,'->complete($id,'));
echo "OK $n specialist cancellation readiness contracts (no DB)\n";
