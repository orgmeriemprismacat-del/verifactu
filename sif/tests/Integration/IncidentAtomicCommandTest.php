<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\IncidentCommandReceipt;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\IncidentActionRepository;

final class IncidentAtomicCommandTest
{
    private function actor(): array { return ['actor_id'=>'atomic-manager','roles'=>['SIF_ADMIN'],'request_id'=>'atomic-test']; }
    private function command(string $action='open',?int $id=null,array $extra=[]): array
    {
        $uuid=(new UuidGenerator())->generate();
        $fields=match($action) {
            'open'=>['type'=>'ATOMIC_TEST','message'=>'Synthetic note never stored in reservation','severity'=>'HIGH','reason_code'=>'MANUAL_OPEN'],
            'assign'=>['assignee_id'=>'synthetic-staff','severity'=>'HIGH','reason_code'=>'TRIAGE'],
            'evidence'=>['reason_code'=>'VERIFIED','evidence'=>['reference'=>'synthetic-proof']],
            'resolve','dismiss'=>['reason_code'=>'VERIFIED','closure_criteria'=>'Synthetic criterion','resolution_notes'=>'Synthetic resolution','evidence'=>['reference'=>'synthetic-proof']],
            'reopen'=>['reason_code'=>'NEW_EVIDENCE'],
        };
        return array_replace(['action'=>$action,'incident_id'=>$id,'idempotency_key'=>'ATOMIC|'.$uuid,'correlation_id'=>$uuid],$fields,$extra);
    }
    private function service(\PDO $db,?IncidentCommandReceipt $receipt): IncidentLifecycleService
    {
        return new IncidentLifecycleService($db,new TransactionRunner($db),new IncidentRepository(),new IncidentActionRepository(),['AUDITOR_FISCAL'],['SIF_ADMIN'],null,$receipt);
    }
    private function fixture(callable $run): void
    {
        $previous=getenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED');
        putenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED=1');
        try { $db=TestDatabase::fresh(); $receipt=new IncidentCommandReceipt($db,['SIF_ADMIN']); $run($db,$receipt,$this->service($db,$receipt)); }
        finally { $previous===false?putenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED'):putenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED='.$previous); }
    }
    private function execute(IncidentCommandReceipt $receipt,IncidentLifecycleService $service,array $command): array
    {
        $receipt->prepare($this->actor(),$command);
        return match($command['action']) {
            'open'=>$service->open($this->actor(),$command),
            'assign'=>$service->assign($this->actor(),$command['incident_id'],$command),
            'evidence'=>$service->addEvidence($this->actor(),$command['incident_id'],$command),
            'resolve'=>$service->resolve($this->actor(),$command['incident_id'],$command),
            'dismiss'=>$service->dismiss($this->actor(),$command['incident_id'],$command),
            'reopen'=>$service->reopen($this->actor(),$command['incident_id'],$command),
        };
    }
    public function testOpenCreatesContentBoundReceiptWithoutCopyingNotes(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $receipt->prepare($this->actor(),$command);
            $stored=$db->query('SELECT * FROM sif_incident_atomic_command')->fetch(\PDO::FETCH_ASSOC);
            Assert::same(null,$stored['REQUESTED_INCIDENT_ID']);
            Assert::same(false,str_contains(json_encode($stored),'Synthetic note'));
            $result=$service->open($this->actor(),$command);
            Assert::same(true,$result['command_recorded']);
            $status=$receipt->status($this->actor());
            Assert::same('RECORDED',$status['command_status']);
            Assert::same(false,$status['retry_authorized']);
            Assert::same($result['uuid_action'],$status['uuid_action']);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM sif_incident_command_binding')->fetchColumn());
            Assert::same(false,array_key_exists('request_hash',$status));
        });
    }
    public function testAllSixActionsHaveAtomicReceipts(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $opened=$this->execute($receipt,$service,$this->command()); $id=$opened['incident_id'];
            foreach (['assign','evidence','resolve','reopen','dismiss'] as $action) {
                $this->execute($receipt,$service,$this->command($action,$id));
                Assert::same('RECORDED',$receipt->status($this->actor())['command_status']);
            }
            Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM sif_incident_command_binding')->fetchColumn());
            Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
            Assert::same('DISMISSED',$service->view($this->actor(),$id)['incident']['ESTAT']);
        });
    }
    public function testUnpreparedCommandCannotMutate(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),$this->command()),409);
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        });
    }
    public function testChangedContentCannotClaimPreparation(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $receipt->prepare($this->actor(),$command);
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),array_replace($command,['message'=>'Different note'])),409);
            Assert::same(null,$db->query('SELECT ATTEMPTED_AT FROM sif_incident_atomic_command')->fetchColumn());
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),409);
        });
    }
    public function testReorderedObjectFieldsHaveSameFingerprintButNoSecondDispatch(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $first=$receipt->prepare($this->actor(),$command);
            $again=$receipt->prepare($this->actor(),array_reverse($command,true));
            Assert::same($first['command_id'],$again['command_id']);
            Assert::same(true,$again['reused']); Assert::same(false,$again['dispatch_authorized']);
            $service->open($this->actor(),$command);
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),$command),409);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        });
    }
    public function testBindingFailureRollsBackHeaderJournalAndClaimButKeepsReviewBarrier(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $receipt->prepare($this->actor(),$command);
            $db->exec("CREATE TRIGGER atomic_binding_fail BEFORE INSERT ON sif_incident_command_binding FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic binding failure'");
            try { Assert::throws(\PDOException::class,fn()=>$service->open($this->actor(),$command)); }
            finally { $db->exec('DROP TRIGGER atomic_binding_fail'); }
            foreach (['errors_verifactu','sif_incident_action','sif_incident_command_binding'] as $table) Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
            $row=$db->query('SELECT * FROM sif_incident_atomic_command')->fetch(\PDO::FETCH_ASSOC);
            Assert::same('PREPARED',$row['STATE']); Assert::same(true,$row['ATTEMPTED_AT']!==null);
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor())['command_status']);
            Assert::same(false,$receipt->status($this->actor())['cancel_authorized']);
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),$command),409);
            Assert::throws(SifException::class,fn()=>$receipt->cancel($this->actor(),$row['UUID_COMMAND'],'USER_NOT_SENT'),409);
        });
    }
    public function testLegacyJournalCannotBeRetroactivelyBound(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $this->service($db,null)->open($this->actor(),$command);
            $receipt->prepare($this->actor(),$command);
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),$command),409);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM sif_incident_command_binding')->fetchColumn());
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor())['command_status']);
        });
    }
    public function testMissingOrDivergentBindingNeverReportsRecorded(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $this->execute($receipt,$service,$this->command());
            $db->exec("UPDATE sif_incident_command_binding SET REQUEST_HASH=REPEAT('0',64)");
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor())['command_status']);
            Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),409);
            $db->exec('DELETE FROM sif_incident_command_binding');
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor())['command_status']);
            Assert::same('COMPLETED',$db->query('SELECT STATE FROM sif_incident_atomic_command')->fetchColumn());
        });
    }
    public function testOnlyUnattemptedOwnPreparationCanBeCancelled(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $prepared=$receipt->prepare($this->actor(),$command);
            $other=array_replace($this->actor(),['actor_id'=>'another-manager']);
            Assert::throws(SifException::class,fn()=>$receipt->cancel($other,$prepared['command_id'],'USER_NOT_SENT'),403);
            Assert::same('READY',$receipt->cancel($this->actor(),$prepared['command_id'],'USER_NOT_SENT')['command_status']);
            Assert::same('USER_NOT_SENT',$db->query('SELECT CANCEL_CODE FROM sif_incident_atomic_command')->fetchColumn());
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),$command),409);
            $this->execute($receipt,$service,$this->command());
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        });
    }
    public function testOtherActorAndRevokedRoleCannotConfirmOrDispatch(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $receipt->prepare($this->actor(),$command);
            $other=array_replace($this->actor(),['actor_id'=>'another-manager']);
            Assert::throws(SifException::class,fn()=>$service->open($other,$command),409);
            Assert::same('READY',$receipt->status($other)['command_status']);
            $reader=array_replace($this->actor(),['roles'=>['AUDITOR_FISCAL']]);
            Assert::throws(SifException::class,fn()=>$receipt->status($reader),403);
            Assert::throws(SifException::class,fn()=>$service->open($reader,$command),403);
        });
    }
    public function testModeOffAndWrongEnvironmentRejectBeforeCommandWrites(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            putenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED=0');
            Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),503);
            putenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED=1'); $env=getenv('SIF_ENV'); putenv('SIF_ENV=preproduction');
            try { Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),503); }
            finally { putenv('SIF_ENV='.$env); }
            $old=getenv('SIF_UC008_DURABLE_PREPARE_ENABLED'); putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=1');
            try { Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),503); }
            finally { $old===false?putenv('SIF_UC008_DURABLE_PREPARE_ENABLED'):putenv('SIF_UC008_DURABLE_PREPARE_ENABLED='.$old); }
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM sif_incident_atomic_command')->fetchColumn());
        });
    }
    public function testMissingSchemaIsUnavailableWithoutMutation(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $db->exec('RENAME TABLE sif_incident_command_binding TO atomic_binding_absent');
            try { Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),503); }
            finally { $db->exec('RENAME TABLE atomic_binding_absent TO sif_incident_command_binding'); }
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM sif_incident_atomic_command')->fetchColumn());
        });
    }
    public function testTwoProcessesHaveOnlyOneDispatch(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $receipt->prepare($this->actor(),$command);
            $outcomes=$this->workers('execute',[$command,$command]);
            Assert::same(1,count(array_filter($outcomes,fn($r)=>$r['ok']===true)));
            Assert::same(1,count(array_filter($outcomes,fn($r)=>($r['status']??0)===409)));
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM sif_incident_command_binding')->fetchColumn());
        });
    }
    public function testTwoPreparationsForOneActorCannotBothSucceed(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $outcomes=$this->workers('prepare',[$this->command(),$this->command()]);
            Assert::same(1,count(array_filter($outcomes,fn($r)=>$r['ok']===true)));
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM sif_incident_atomic_command')->fetchColumn());
        });
    }
    public function testProcessExitAfterClaimRollsBackClaimAndLeavesReview(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $receipt->prepare($this->actor(),$command);
            $outcomes=$this->workers('crash',[$command]);
            Assert::same(7,$outcomes[0]['exit']);
            Assert::same('PREPARED',$db->query('SELECT STATE FROM sif_incident_atomic_command')->fetchColumn());
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor())['command_status']);
            Assert::same(false,$receipt->status($this->actor())['cancel_authorized']);
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
            Assert::throws(SifException::class,fn()=>$service->open($this->actor(),$command),409);
        });
    }
    public function testRecoveryRequiresTheExactOriginalContent(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $result=$this->execute($receipt,$service,$command);
            Assert::same($result['uuid_action'],$receipt->status($this->actor(),$command)['uuid_action']);
            Assert::throws(SifException::class,fn()=>$receipt->status($this->actor(),array_replace($command,['message'=>'Another message'])),409);
            $missing=$this->command();
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor(),$missing)['command_status']);
            Assert::same(false,$receipt->status($this->actor(),$missing)['new_command_authorized']);
        });
    }
    public function testHistoricalReceiptDoesNotUnlockAnotherActiveCommand(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $first=$this->command(); $result=$this->execute($receipt,$service,$first);
            $second=$this->command('open',null,['correlation_id'=>$first['correlation_id'],'message'=>'Another request with reused correlation']);
            $this->execute($receipt,$service,$second);
            Assert::same($result['uuid_action'],$receipt->status($this->actor(),$first)['uuid_action']);
            $receipt->prepare($this->actor(),$this->command());
            $old=$receipt->status($this->actor(),$first);
            Assert::same('RECORDED',$old['command_status']);
            Assert::same(false,$old['new_command_authorized']);
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor())['command_status']);
        });
    }
    public function testInvalidPreparationDoesNotCreateAnUnnecessaryReservation(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            foreach ([['message'=>' '],['type'=>[]],['severity'=>'UNKNOWN']] as $change) {
                Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command('open',null,$change)),422);
            }
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM sif_incident_atomic_command')->fetchColumn());
        });
    }
    public function testChangedJournalContentCannotProduceAReceipt(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $this->execute($receipt,$service,$command);
            $before=$db->query('SELECT PAYLOAD_HASH FROM sif_incident_action')->fetchColumn();
            $db->exec("UPDATE sif_incident_action SET DETAILS='Corrupted synthetic journal content'");
            Assert::same($before,$db->query('SELECT PAYLOAD_HASH FROM sif_incident_action')->fetchColumn());
            Assert::same('REVIEW_REQUIRED',$receipt->status($this->actor(),$command)['command_status']);
            Assert::throws(SifException::class,fn()=>$receipt->prepare($this->actor(),$this->command()),409);
        });
    }
    public function testNumericEvidenceKeepsItsCanonicalHash(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $id=$this->execute($receipt,$service,$this->command())['incident_id'];
            $command=$this->command('evidence',$id,['evidence'=>['value'=>1.0,'zero'=>0.0,'fraction'=>1.25]]);
            $result=$this->execute($receipt,$service,$command);
            Assert::same(true,$result['command_recorded']);
            Assert::same('RECORDED',$receipt->status($this->actor(),$command)['command_status']);
        });
    }
    public function testCancellationAndDispatchCannotBothWinAcrossProcesses(): void
    {
        for ($round=0;$round<8;$round++) {
        $this->fixture(function($db,$receipt,$service):void {
            $command=$this->command(); $prepared=$receipt->prepare($this->actor(),$command);
            $results=$this->workers('mixed',[
                array_replace($command,['_worker_mode'=>'execute']),
                ['_worker_mode'=>'cancel','command_id'=>$prepared['command_id']],
            ]);
            if (count(array_filter($results,fn($r)=>$r['ok']===true))!==1
                || count(array_filter($results,fn($r)=>($r['status']??0)===409))!==1) {
                throw new \RuntimeException('Unexpected concurrent outcomes: '.json_encode($results));
            }
            $state=$db->query('SELECT STATE FROM sif_incident_atomic_command')->fetchColumn();
            $expected=$state==='COMPLETED'?1:0;
            Assert::same(true,in_array($state,['COMPLETED','CANCELLED'],true));
            Assert::same($expected,(int)$db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same($expected,(int)$db->query('SELECT COUNT(*) FROM sif_incident_command_binding')->fetchColumn());
        });
        }
    }
    public function testDispatchBodyCannotChangeThePreparedTargetType(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $id=$this->execute($receipt,$service,$this->command())['incident_id'];
            $command=$this->command('assign',$id); $receipt->prepare($this->actor(),$command);
            Assert::throws(SifException::class,fn()=>$service->assign($this->actor(),$id,array_replace($command,['incident_id'=>(string)$id])),422);
            Assert::same(true,$receipt->status($this->actor())['cancel_authorized']);
        });
    }
    public function testVersionIsBoundToPreparedCommandAndExactDispatch(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $id=$this->execute($receipt,$service,$this->command())['incident_id'];
            $version=$service->view($this->actor(),$id)['version'];
            $command=$this->command('assign',$id,['expected_version'=>$version]);
            $receipt->prepare($this->actor(),$command);
            Assert::throws(SifException::class,fn()=>$service->assign($this->actor(),$id,
                array_replace($command,['expected_version'=>str_repeat('0',64)])),409);
            $result=$service->assign($this->actor(),$id,$command);
            Assert::same(true,$result['command_recorded']);
            Assert::same('RECORDED',$receipt->status($this->actor(),$command)['command_status']);
        });
    }

    public function testStalePreparedVersionRollsBackMutationAndCannotClaimSuccess(): void
    {
        $this->fixture(function($db,$receipt,$service):void {
            $id=$this->execute($receipt,$service,$this->command())['incident_id'];
            $command=$this->command('resolve',$id,[
                'expected_version'=>$service->view($this->actor(),$id)['version']]);
            $receipt->prepare($this->actor(),$command);
            $legacy=$this->service($db,null);
            $legacy->addEvidence($this->actor(),$id,[
                'reason_code'=>'NEW_INFORMATION','idempotency_key'=>'ATOMIC|VERSION|winner',
                'evidence'=>['reference'=>'concurrent-investigation']]);
            Assert::throws(SifException::class,fn()=>$service->resolve($this->actor(),$id,$command),409);
            $view=$service->view($this->actor(),$id);
            Assert::same('OPEN',$view['incident']['ESTAT']); Assert::same(2,count($view['actions']));
            $status=$receipt->status($this->actor(),$command);
            Assert::same('REVIEW_REQUIRED',$status['command_status']);
            Assert::same(false,$status['retry_authorized']);
        });
    }

    private function workers(string $mode,array $commands): array
    {
        $gate=tempnam(sys_get_temp_dir(),'uc008-atomic-'); unlink($gate); $jobs=[];
        try {
            foreach ($commands as $command) {
                $workerMode=$command['_worker_mode']??$mode; unset($command['_worker_mode']);
                $arg=base64_encode(json_encode(['mode'=>$workerMode,'actor'=>$this->actor(),'command'=>$command,'gate'=>$gate],JSON_THROW_ON_ERROR));
                $proc=proc_open([PHP_BINARY,dirname(__DIR__).'/Support/AtomicIncidentWorker.php',$arg],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                if (!is_resource($proc)) throw new \RuntimeException('Cannot launch real atomic worker');
                fclose($pipes[0]); $jobs[]=[$proc,$pipes];
            }
            touch($gate); $results=[];
            foreach ($jobs as [$proc,$pipes]) {
                $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($proc);
                if ($mode==='crash') $results[]=['exit'=>$code];
                else { $result=json_decode($out,true); if (!is_array($result)) throw new \RuntimeException('Worker did not return JSON: '.$err.$out); $results[]=$result; }
            }
            return $results;
        } finally { if (is_file($gate)) unlink($gate); }
    }
}
