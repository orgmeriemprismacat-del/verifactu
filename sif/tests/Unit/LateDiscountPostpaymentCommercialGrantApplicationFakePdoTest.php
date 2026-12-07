<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountPostpaymentEvidencePreparationService {}
    final class LateDiscountPostpaymentApprovalJournal {
        public string $mode='success';
        public int $calls=0;
        public function prepareAndRecordFromIntakeWithCoverage(
            \PDO $db,LateDiscountPostpaymentEvidencePreparationService $writer,
            string $intake,string $approval,string $business,int $id,string $payment
        ):array {
            ++$this->calls;
            if (!$db->inTransaction() || $id !== 42 || $intake !== 'UC090-INTAKE-1')
                throw new \LogicException('Journal called outside expected transaction/scope');
            if ($this->mode==='throw') throw new \DomainException('Upstream price or proof invalid');
            if ($this->mode==='incomplete') return ['status'=>'PENDING_FISCAL_REVIEW'];
            return [
                'status'=>'PENDING_FISCAL_REVIEW',
                'intake_binding'=>['status'=>'BOUND_PENDING_FISCAL'],
                'prepared_evidence'=>['commercial_grant_recorded'=>true,'reused'=>false],
                'reused'=>false,
                'candidate_reduction_cents'=>2000,
                'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false,
            ];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCommercialGrantApplication.php';

use Prisma\Sif\Service\LateDiscountPostpaymentCommercialGrantApplication;
use Prisma\Sif\Service\LateDiscountPostpaymentEvidencePreparationService;
use Prisma\Sif\Service\LateDiscountPostpaymentApprovalJournal;

final class Uc090ApplicationPDO extends \PDO {
    public bool $active=false;
    public bool $failBegin=false;
    public bool $failCommit=false;
    public bool $failRollback=false;
    public int $begins=0;
    public int $commits=0;
    public int $rollbacks=0;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{
        ++$this->begins;
        if($this->failBegin)return false;
        $this->active=true;return true;
    }
    public function commit():bool{
        ++$this->commits;
        if($this->failCommit)return false;
        $this->active=false;return true;
    }
    public function rollBack():bool{
        ++$this->rollbacks;
        if($this->failRollback)throw new \RuntimeException('DB rollback failed');
        $this->active=false;return true;
    }
}
$db=new Uc090ApplicationPDO();
$journal=new LateDiscountPostpaymentApprovalJournal();
$service=new LateDiscountPostpaymentCommercialGrantApplication(
    new LateDiscountPostpaymentEvidencePreparationService(),$journal
);
$run=static fn()=> $service->execute($db,'UC090-INTAKE-1','UC090-APPROVAL-1','UC090-REQUEST-1',42,'11111111-1111-4111-8111-111111111111');
$pass=0;
$ok=static function(bool $truth,string $label)use(&$pass):void{
    if(!$truth)throw new \RuntimeException('UC090 atomic app FAIL '.$label);
    ++$pass;
};
$reject=static function(callable $fn,string $expected,string $label)use($ok):void{
    try{$fn();}catch(\Throwable $e){
        if(!($e instanceof $expected))throw new \RuntimeException('Wrong exception '.$label);
        $ok(true,$label);return;
    }
    throw new \RuntimeException('Expected failure '.$label);
};
$a=$run();
$ok($a['status']==='PENDING_FISCAL_REVIEW','commercial grant only');
$ok($a['candidate_reduction_cents']===2000,'commercial net reduction remains exact cents');
$ok($a['fiscal_effect_authorized']===false && $a['financial_effect_authorized']===false,'never funds/fiscal effects');
$ok($db->begins===1 && $db->commits===1 && $db->rollbacks===0,'successful commit exactly once');
$ok($journal->calls===1,'journal invoked exactly once');
$db->active=true;
$reject($run,\LogicException::class,'caller cannot inherit transaction');
$ok($db->begins===1 && $journal->calls===1,'inherited transaction not mutated');
$db->active=false;
$db->failBegin=true;
$reject($run,\RuntimeException::class,'failed begin stops writes');
$ok($journal->calls===1,'journal not called when begin fails');
$db->failBegin=false;
$journal->mode='throw';
$reject($run,\DomainException::class,'upstream review exception propagates');
$ok(!$db->active && $db->rollbacks===1,'upstream failure rolls back');
$journal->mode='incomplete';
$reject($run,\DomainException::class,'incomplete coverage ACK cannot commit');
$ok($db->rollbacks===2 && !$db->active,'incomplete grant rolls back');
$journal->mode='success';
$db->failCommit=true;
$reject($run,\RuntimeException::class,'commit error propagates');
$ok($db->rollbacks===3 && !$db->active,'failed commit attempts rollback');
$db->failCommit=false;
$journal->mode='throw';
$db->failRollback=true;
try { $run(); throw new \RuntimeException('Expected uncertain rollback'); }
catch (\RuntimeException $e){
    $ok(str_contains($e->getMessage(),'reconcile SIF'),'unknown rollback requires reconciliation');
    $ok($e->getPrevious() instanceof \DomainException,'original failure preserved');
}
echo "$pass PASS / 0 FAIL\n";
}
