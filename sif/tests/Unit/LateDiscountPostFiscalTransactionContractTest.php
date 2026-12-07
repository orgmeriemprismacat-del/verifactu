<?php

declare(strict_types=1);

// Actual fiscal source and workflow; upstream fiscal/ACL readers use doubles.
namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if(!$db->inTransaction()||$id!==7)throw new \LogicException('Missing enrollment transaction');
            $db->flowLocked=true;
        }
    }
    final class ManualPaymentInvoiceRepository {
        public function findByUuid(\PDO $db,string $id,bool $locked=false):?array {
            if(!$locked||!$db->inTransaction()||!$db->flowLocked)throw new \LogicException('Fiscal evidence unlocked');
            return $db->invoices[$id]??null;
        }
        public function findLatestFiscalRecordByUuid(\PDO $db,string $id,bool $locked=false):?array {
            if(!$locked||!$db->inTransaction()||!$db->flowLocked)throw new \LogicException('Record unlocked');
            return $db->records[$id]??null;
        }
    }
}
namespace Prisma\Sif\Service {
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            if(!$db->flowLocked||$request!==$db->request||$id!==7||$payment!==$db->payment)throw new \DomainException('Intake mismatch');
            return $db->intake;
        }
    }
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(array $roles) {}
        public function allowed(\PDO $db,string $actor,array $roles,array $intake):bool {
            if(!$db->flowLocked||!$db->inTransaction())throw new \LogicException('ACL not locked');
            return $db->allowed && $actor==='secretaria' && $roles===['FISCAL'];
        }
    }
    final class LateDiscountPostpaymentApprovalEvidenceReader {
        public function inspect(\PDO $db,mixed ...$args):array {return $db->grant;}
        public function inspectWithIntakeCoverage(\PDO $db,mixed ...$args):array {
            return $db->grant+['intake_binding'=>['status'=>'BOUND_PENDING_FISCAL'],
                'sif_coverage'=>['status'=>'SIF_COVERAGE_RECORDED_REVIEW','approval_id'=>$db->case,'current_matches_recorded'=>true]];
        }
    }
    final class LateDiscountGrantIntakeLinkJournal {
        public function inspect(\PDO $db,array $intake,array $grant):array {return ['status'=>'BOUND_PENDING_FISCAL'];}
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $intake):array {return ['invoice_uuid'=>$db->invoice,'line_ref'=>'UC090.LINIA.9','before_net_cents'=>10000];}
    }
    final class CourseCommercialReceiptScope {
        public function resolve(array $op,int $id,int $idpag,string $receipt):array {return ['contract_total'=>$op['NET_AMOUNT']];}
    }
    final class RectificationDecisionFingerprint {
        public function calculate(array $input):string {return hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));}
    }
    final class FiscalCorrectionDecisionResolver {
        public function resolve(\PDO $db,string $event,string $invoice,array $correction):array {
            $change=json_decode($db->approvalEvent['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            return $change['classification']+['decision_event_uuid'=>$event,
                'source_fingerprint'=>$change['source_fingerprint'],'correction_fingerprint'=>$change['correction_fingerprint']];
        }
    }
    final class FiscalCorrectionSourceGuard {
        public function assertUsable(array $invoice,array $record):void {
            if(($record['TIPUS_REGISTRE']??null)!=='ALTA'||($record['ESTAT_AEAT']??null)==='REJECTED')throw new \DomainException('Unusable fiscal record');
        }
    }
    final class FiscalCorrectionSourceFingerprint {
        public function calculate(array $invoice,array $record):string {
            return hash('sha256',json_encode([$invoice['UUID_FACTURA'],$invoice['TOTAL'],$record['PAYLOAD_JSON']],JSON_THROW_ON_ERROR));
        }
    }
    final class LateDiscountFiscalRectificationHandoff {
        public int $issues=0;
        public static function correlation(string $case,string $invoice):string {return 'UC090:'.$case.':'.$invoice;}
        public static function bindingFingerprint(array $binding,string $fingerprint):string {
            return hash('sha256',$binding['grant_fingerprint'].'|'.$binding['fiscal_approval_fingerprint'].'|'.$fingerprint);
        }
        public function preview(mixed ...$args):never {throw new \LogicException('Status cannot preview an issuance');}
        public function confirm(mixed ...$args):never {++$this->issues;throw new \LogicException('Recovery cannot reissue');}
    }
}
namespace {
    require_once __DIR__.'/../../src/Service/LateDiscountRecordedFiscalSource.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFiscalWorkflow.php';
    use Prisma\Sif\Service\LateDiscountRecordedFiscalSource;
    use Prisma\Sif\Service\LateDiscountFiscalWorkflow;
    use Prisma\Sif\Service\LateDiscountFiscalRectificationHandoff;
    use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
    use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
    use Prisma\Sif\Service\RectificationDecisionFingerprint;
    set_error_handler(static function(int $severity,string $message,string $file,int $line):never {
        throw new ErrorException($message,0,$severity,$file,$line);
    });
    final class Uc090RetainedPDO extends PDO {
        public bool $active=false,$flowLocked=false,$allowed=true,$beginFailsActive=false;
        public int $begins=0,$commits=0,$rollbacks=0;
        public string $case='UC090-CASE-TX-1', $invoice='11111111-1111-4111-8111-111111111111',
            $rect='22222222-2222-4222-8222-222222222222', $payment='33333333-3333-4333-8333-333333333333',
            $request='44444444-4444-4444-8444-444444444444', $decision='55555555-5555-4555-8555-555555555555';
        public array $intake=[],$grant=[],$approvalEvent=[],$terminalEvents=[],$invoices=[],$records=[],$operation=[],$links=[];
        public function __construct() {}
        public function inTransaction():bool {return $this->active;}
        public function beginTransaction():bool {++$this->begins;$this->active=true;return !$this->beginFailsActive;}
        public function commit():bool {++$this->commits;$this->active=false;return true;}
        public function rollBack():bool {++$this->rollbacks;$this->active=false;return true;}
        public function prepare(string $query,array $options=[]):PDOStatement|false {return new Uc090RetainedStmt($this,$query);}
    }
    final class Uc090RetainedStmt extends PDOStatement {
        private array $rows=[];private mixed $scalar=false;
        public function __construct(private Uc090RetainedPDO $db,private string $sql) {}
        public function execute(?array $params=null):bool {
            if(str_contains($this->sql,'FROM uc090_postpayment_request')) {
                $this->rows=[['REQUEST_ID'=>$this->db->request,'ID_INSC'=>7,'UUID_PAYMENT'=>$this->db->payment]];
            } elseif(str_contains($this->sql,'operation_line_invoice_link')) {
                $this->rows=[$this->db->operation];
            } elseif(str_contains($this->sql,'WHERE UUID_EVENT')) {
                $this->rows=[$this->db->approvalEvent];
            } elseif(str_contains($this->sql,'FROM sif_audit_event')) {
                $this->rows=$this->db->terminalEvents;
            } elseif(str_contains($this->sql,'FROM factura_rectificacio')) {
                $this->rows=$this->db->links;
            } elseif(str_contains($this->sql,'GET_LOCK')||str_contains($this->sql,'RELEASE_LOCK')) {
                $this->scalar='1';
            } else throw new LogicException('Unexpected retained-lock SQL '.$this->sql);
            return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
        public function fetchColumn(int $column=0):mixed {return $this->scalar;}
    }
    $db=new Uc090RetainedPDO();$correction=['mode'=>'DIFERENCIES','amount'=>'-20.00'];
    $db->intake=['source_ref'=>'UC090.REQUEST.'.str_repeat('a',64),'source_fingerprint'=>str_repeat('b',64),
        'idpag'=>77,'frozen_payment_cents'=>10000,'snapshot'=>['funds'=>[['uuid_factura'=>$db->invoice,'invoice_line_id'=>9]]]];
    $db->grant=['status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW','source_snapshot_hash'=>str_repeat('b',64),
        'snapshot_fingerprint'=>str_repeat('c',64),'candidate_reduction_cents'=>2000,'before_net_cents'=>10000,
        'after_net_cents'=>8000,'line_ref'=>'UC090.LINIA.9'];
    $classification=['source_uc'=>'UC-74','decision'=>'RECTIFICATION','invoice_type'=>'R1',
        'rectification_mode'=>'DIFERENCIES','reason_code'=>'LATE_DISCOUNT','policy_version'=>'v1'];
    $change=['classification'=>$classification,'source_fingerprint'=>str_repeat('d',64),
        'correction_fingerprint'=>(new RectificationDecisionFingerprint())->calculate($correction),
        'approval_evidence'=>['legal_basis'=>'Human-approved fiscal basis','business_facts'=>'Human-reviewed commercial grant']];
    $db->approvalEvent=['UUID_EVENT'=>$db->decision,'ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
        'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>$db->invoice,'SOURCE_ENVIRONMENT'=>'DEVELOPMENT',
        'ACTOR_TYPE'=>'INTERNAL_USER','ACTOR_ID'=>'human-fiscal-reviewer','ACTOR_ROLE'=>'FISCAL',
        'CHANGESET_JSON'=>json_encode($change,JSON_THROW_ON_ERROR)];
    $db->operation=['NET_AMOUNT'=>'100.00'];
    $db->invoices[$db->invoice]=['UUID_FACTURA'=>$db->invoice,'ESTAT_FACTURA'=>'RECTIFIED','TIPUS_FACTURA'=>'F1','TOTAL'=>'100.00'];
    $db->invoices[$db->rect]=['UUID_FACTURA'=>$db->rect,'ESTAT_FACTURA'=>'ISSUED','TIPUS_FACTURA'=>'R1','TOTAL'=>'-20.00'];
    foreach([$db->invoice,$db->rect] as $id)$db->records[$id]=['TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'PENDING','PAYLOAD_JSON'=>'{"immutable":"'.$id.'"}'];
    $sourceHash=(new FiscalCorrectionSourceFingerprint())->calculate($db->invoices[$db->invoice],$db->records[$db->invoice]);
    $terminalChange=['fingerprint'=>str_repeat('e',64),'classification'=>$classification+[
        'decision_event_uuid'=>$db->decision,'source_fingerprints'=>[$db->invoice=>$sourceHash]]];
    $db->terminalEvents=[['UUID_EVENT'=>'66666666-6666-4666-8666-666666666666','RESOURCE_ID'=>$db->rect,
        'SOURCE_ENVIRONMENT'=>'DEVELOPMENT','ACTOR_TYPE'=>'INTERNAL_USER','CHANGESET_JSON'=>json_encode($terminalChange,JSON_THROW_ON_ERROR)]];
    $db->links=[['UUID_FACTURA_RECTIFICATIVA'=>$db->rect,'UUID_FACTURA_RECTIFICADA'=>$db->invoice,'MODE_RECTIFICACIO'=>'DIFERENCIES']];
    $source=new LateDiscountRecordedFiscalSource($db,['actor_id'=>'secretaria','roles'=>['FISCAL']],['FISCAL'],
        $db->request,$db->decision,$correction,new FiscalCorrectionDecisionResolver(),'development');
    $handoff=new LateDiscountFiscalRectificationHandoff();$workflow=new LateDiscountFiscalWorkflow($db,$source,$handoff);
    $pass=0;$ok=static function(bool $v,string $label)use(&$pass):void {if(!$v)throw new RuntimeException('FAIL '.$label);++$pass;};
    $reject=static function(callable $f,string $label)use($ok):void {try{$f();}catch(DomainException|LogicException|RuntimeException $e){$ok(true,$label);return;}throw new RuntimeException('Expected '.$label);};
    $reject(fn()=>$source->historicalInTransaction($db->case,$db->invoice),'borrowed source requires transaction');
    $reject(fn()=>$workflow->statusInTransaction($db->case,$db->invoice),'borrowed workflow requires transaction');
    $db->beginTransaction();$binding=$source->historicalInTransaction($db->case,$db->invoice);
    $ok($db->active&&$db->commits===0&&$db->rollbacks===0,'source retains caller locks');
    $ok($binding['locked_grant']===$db->grant&&$binding['locked_intake']===$db->intake,'internal source carries verified bindings');
    $ack=$workflow->statusInTransaction($db->case,$db->invoice);
    $ok($ack['status']==='FISCAL_CORRECTION_RECORDED'&&$ack['fiscal_effect_cents']===-2000,'actual fiscal verifier reused');
    $ok($db->active&&$db->begins===1&&$db->commits===0,'no nested transactions or early commit');
    $ok(strlen($ack['fiscal_proof_hash'])===64,'immutable original/corrector/audit proof hashed');
    $again=$workflow->statusInTransaction($db->case,$db->invoice);
    $ok($again['fiscal_proof_hash']===$ack['fiscal_proof_hash'],'repeat fiscal snapshot stable');
    $db->records[$db->rect]['ESTAT_AEAT']='ACCEPTED';$again=$workflow->statusInTransaction($db->case,$db->invoice);
    $ok($again['fiscal_proof_hash']===$ack['fiscal_proof_hash'],'delivery status not monetary authority');
    $db->records[$db->rect]['PAYLOAD_JSON']='{"changed":true}';$again=$workflow->statusInTransaction($db->case,$db->invoice);
    $ok($again['fiscal_proof_hash']!==$ack['fiscal_proof_hash'],'changed corrector changes settlement proof');
    $db->records[$db->rect]['PAYLOAD_JSON']='{"immutable":"'.$db->rect.'"}';
    $db->allowed=false;$reject(fn()=>$workflow->statusInTransaction($db->case,$db->invoice),'live ACL revoked');
    $ok($db->active&&$db->rollbacks===0,'borrowed failure propagates without rolling back caller');$db->allowed=true;
    $reject(fn()=>$source->historical($db->case,$db->invoice),'owned source rejects caller transaction');
    $db->rollBack();$old=$source->historical($db->case,$db->invoice);
    $ok(!$db->active&&$db->commits===1,'owned historical API preserved');
    $ok(!isset($old['locked_intake'])&&!isset($old['locked_grant']),'owned API does not expose new internal objects');
    $status=$workflow->status($db->case,$db->invoice);
    $ok($status['status']==='FISCAL_CORRECTION_RECORDED'&&!$db->active,'public status still owns its reads');
    $before=$db->commits;$replay=$workflow->confirm(['actor_id'=>'secretaria'], $db->case,$db->invoice,
        $status['fingerprint'],$status['uc090_binding_fingerprint']);
    $ok($replay['reused']&&$handoff->issues===0,'lost fiscal ACK recovered without issuing again');
    $db->beginFailsActive=true;$reject(fn()=>$source->historical($db->case,$db->invoice),'BEGIN false with active connection');
    $ok(!$db->active,'unconfirmed BEGIN rolled back');$db->beginFailsActive=false;
    $db->beginTransaction();$db->invoices[$db->rect]['TOTAL']='-10.00';
    $reject(fn()=>$workflow->statusInTransaction($db->case,$db->invoice),'fiscal amount mismatch');
    $ok($db->active,'financial mismatch does not release borrowed locks');$db->rollBack();
    $db->invoices[$db->rect]['TOTAL']='-20.00';$db->terminalEvents=[];$db->beginTransaction();
    $pending=$workflow->statusInTransaction($db->case,$db->invoice);
    $ok($pending['status']==='FISCAL_NOT_RECORDED'&&$db->active,'missing canonical ACK remains pending under lock');$db->rollBack();
    $db->allowed=false;$reject(fn()=>$source->historical($db->case,$db->invoice),'owned ACL failure');
    $ok(!$db->active,'owned read failure rolls back its own transaction');
    echo "$pass PASS / 0 FAIL\n";
}
