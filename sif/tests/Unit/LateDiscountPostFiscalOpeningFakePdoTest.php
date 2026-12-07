<?php

declare(strict_types=1);

// Real new reconciliation, application, historical adapter, choice journal and
// outbox. Upstream fiscal/ledger/ownership readers are contract doubles.
namespace Prisma\Sif\Service {
    final class LateDiscountFiscalWorkflow {
        public function __construct(private \PDO $db) {}
        public function statusInTransaction(string $case,string $invoice):array {
            if (!$this->db->inTransaction()) throw new \LogicException('No fiscal transaction');
            ++$this->db->fiscalReads;
            if ($case!==$this->db->case || $invoice!==$this->db->invoice) throw new \DomainException('Wrong case');
            return $this->db->fiscal;
        }
    }
    final class LateDiscountPostpaymentCoverageJournal {
        public function record(\PDO $db,array $grant,bool $reused):array {
            if (!$reused || !$db->inTransaction() || $grant['approval_id']!==$db->case) throw new \LogicException('No historical-only contract');
            return ['reused'=>true,'approval_id'=>$db->case,'status'=>'SIF_COVERAGE_RECORDED_REVIEW',
                'coverage_fingerprint'=>$db->checkedHash];
        }
    }
    final class LateDiscountSifLedgerEvidenceReader {
        public function inspect(\PDO $db,int $id):array {return $db->ledger;}
    }
    final class LateDiscountPaymentScopeReader {
        public function inspect(\PDO $db,string $charge):array {return $db->scopes[$charge];}
    }
    final class LateDiscountChargeDeclaredPayerSource {
        public function inspect(\PDO $db,string $charge):array {
            ++$db->declarationReads;
            return ['uuid_payment'=>$charge,'uuid_operation'=>$db->operation];
        }
    }
    final class SharedReceiptVerifiedOwnerResolver {
        public function resolve(\PDO $db,array $route,array $scope):array {
            ++$db->ownerReads;
            if (!$db->ownershipTrusted || $route['uuid_operation']!==$db->operation
                || $route['idpag']!==77 || $scope!==[['id_insc'=>7]]) throw new \DomainException('No verified ownership');
            return $db->owners[$route['receipt_reference']];
        }
    }
    final class LateDiscountCustomerChoicePolicy {
        public function plan(mixed ...$args):never {throw new \LogicException('Opening must not choose');}
    }
    final class LateDiscountPayerConsentProofPolicy {
        public function assertBound(mixed ...$args):never {throw new \LogicException('Opening must not assert consent');}
    }
}
namespace {
    use Prisma\Sif\Service\LateDiscountFiscalWorkflow;
    use Prisma\Sif\Service\LateDiscountPostFiscalReconciliation;
    use Prisma\Sif\Service\LateDiscountPostFiscalChoiceApplication;
    foreach (['LateDiscountRecordedCoverageSource','LateDiscountPostFiscalReconciliation',
        'LateDiscountChoiceJournal','LateDiscountNotificationOutbox','LateDiscountPostFiscalChoiceApplication'] as $name) {
        require_once __DIR__.'/../../src/Service/'.$name.'.php';
    }
    set_error_handler(static function(int $severity,string $message,string $file,int $line):never {
        throw new ErrorException($message,0,$severity,$file,$line);
    });
    final class Uc090OpeningPDO extends PDO {
        public bool $active=false;
        public bool $failBegin=false;
        public bool $failPrepare=false;
        public string $failExecute='';
        public string $commitMode='normal';
        public int $begins=0,$commits=0,$rollbacks=0,$fiscalReads=0,$ownerReads=0,$declarationReads=0;
        public bool $ownershipTrusted=true;
        public array $choices=[],$outbox=[],$before=[],$fiscal=[],$ledger=[],$scopes=[],$payments=[],$receiptRows=[],$owners=[];
        public array $links=[],$allocations=[],$consumption=[],$credits=[],$queries=[];
        public string $json='', $checkedHash='', $storedHash='';
        public string $case='UC090-CASE-OPEN-1';
        public string $invoice='11111111-1111-4111-8111-111111111111';
        public string $corrector='22222222-2222-4222-8222-222222222222';
        public string $operation='aaaaaaaa-1111-4111-8111-111111111111';
        public function __construct() {}
        public function inTransaction():bool {return $this->active;}
        public function beginTransaction():bool {
            ++$this->begins;if($this->active)throw new LogicException('Nested BEGIN');
            if($this->failBegin)return false;
            $this->before=[$this->choices,$this->outbox];$this->active=true;return true;
        }
        public function commit():bool {
            ++$this->commits;if(!$this->active)throw new LogicException('Missing BEGIN');
            if($this->commitMode==='false-before')return false;
            $this->active=false;
            if($this->commitMode==='false-after')return false;
            if($this->commitMode==='throw-after')throw new RuntimeException('Lost commit ACK');
            return true;
        }
        public function rollBack():bool {
            ++$this->rollbacks;[$this->choices,$this->outbox]=$this->before;
            $this->active=false;return true;
        }
        public function prepare(string $query,array $options=[]):PDOStatement|false {
            if(!$this->active)throw new LogicException('SQL outside transaction');
            if($this->failPrepare)return false;
            if(str_starts_with($query,'SELECT') && !str_contains($query,'FOR UPDATE'))throw new LogicException('Unlocked query');
            $this->queries[]=$query;
            return new Uc090OpeningStatement($this,$query);
        }
    }
    final class Uc090OpeningStatement extends PDOStatement {
        private array $rows=[];private int $changed=0;
        public function __construct(private Uc090OpeningPDO $db,private string $sql) {}
        public function execute(?array $params=null):bool {
            $this->rows=[];$this->changed=0;$p=$params??[];
            if($this->db->failExecute!=='' && str_contains($this->sql,$this->db->failExecute))return false;
            if(str_contains($this->sql,'FROM uc090_postpayment_coverage')) {
                if($p!==[$this->db->case])throw new LogicException('Unbound coverage');
                $this->rows=[['SNAPSHOT_JSON'=>$this->db->json,'SNAPSHOT_HASH'=>$this->db->storedHash]];
            } elseif(str_contains($this->sql,'FROM factura_rectificacio')) {
                $this->rows=$this->db->links;
            } elseif(str_contains($this->sql,'FROM payment_allocation')) {
                $this->rows=$this->db->allocations;
            } elseif(str_contains($this->sql,'FROM enrollment_fund_movement_provenance')) {
                $this->rows=$this->db->consumption;
            } elseif(str_contains($this->sql,'FROM credit_balance')) {
                $this->rows=$this->db->credits;
            } elseif(str_contains($this->sql,'FROM payment_transaction')) {
                if(str_contains($this->sql,'DS_ORDER'))$this->rows=isset($this->db->receiptRows[$p[0]])?[$this->db->receiptRows[$p[0]]]:[];
                else $this->rows=isset($this->db->payments[$p[0]])?[$this->db->payments[$p[0]]]:[];
            } elseif(str_contains($this->sql,'FROM uc090_late_discount_choice')) {
                $this->rows=isset($this->db->choices[$p[0]])?[$this->db->choices[$p[0]]]:[];
            } elseif(str_contains($this->sql,'FROM uc090_notification_outbox')) {
                $this->rows=isset($this->db->outbox[$p[0]])?[$this->db->outbox[$p[0]]]:[];
            } elseif(str_starts_with($this->sql,'INSERT INTO uc090_late_discount_choice')) {
                [$case,$source,$payer,$hash,$amount]=$p;
                foreach($this->db->choices as $old)if($old['SOURCE_REF']===$source)throw new RuntimeException('Duplicate source');
                $this->db->choices[$case]=['CASE_ID'=>$case,'SOURCE_REF'=>$source,'PAYER_PARTY_KEY'=>$payer,
                    'SOURCE_FINGERPRINT'=>$hash,'AVAILABLE_SURPLUS_CENTS'=>(string)$amount,'STATUS'=>'AWAITING_CHOICE',
                    'CHOICE_OPTION'=>null,'CHOICE_REQUEST_ID'=>null,'CHOICE_PAYLOAD_HASH'=>null,'CHOICE_EVIDENCE_HASH'=>null];
                $this->changed=1;
            } elseif(str_starts_with($this->sql,'INSERT INTO uc090_notification_outbox')) {
                [$key,$case,$type,$hash]=$p;
                if(isset($this->db->outbox[$key]))throw new RuntimeException('Duplicate event');
                $this->db->outbox[$key]=['EVENT_KEY'=>$key,'CASE_ID'=>$case,'EVENT_TYPE'=>$type,'EVIDENCE_HASH'=>$hash,'STATUS'=>'PENDING'];
                $this->changed=1;
            } else throw new LogicException('Unexpected SQL '.$this->sql);
            return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {return $this->rows[0]??false;}
        public function rowCount():int {return $this->changed;}
    }
    function fixture(array $amounts=[10000]):Uc090OpeningPDO {
        $db=new Uc090OpeningPDO();$hash=str_repeat('a',64);
        $grant=['approval_id'=>$db->case,'id_insc'=>7,'source_snapshot_hash'=>$hash,
            'snapshot_fingerprint'=>str_repeat('b',64),'line_ref'=>'UC090.LINIA.9',
            'before_net_cents'=>10000,'after_net_cents'=>8000];
        $db->fiscal=['status'=>'FISCAL_CORRECTION_RECORDED','case_id'=>$db->case,'invoice_uuid'=>$db->invoice,
            'rectification_uuid'=>$db->corrector,'fiscal_proof_hash'=>str_repeat('c',64),
            'financial_effect_authorized'=>false,'fiscal_effect_cents'=>-2000,
            'locked_grant'=>$grant,'locked_intake'=>['id_insc'=>7,'idpag'=>77,'source_fingerprint'=>$hash]];
        $lines=[['ID'=>'9','UUID_FACTURA'=>$db->invoice,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'7','TOTAL'=>'100.00']];
        $funds=[];
        foreach($amounts as $index=>$cents) {
            $charge=sprintf('%08x-1111-4111-8111-111111111111',$index+3);
            $movement=sprintf('%08x-2222-4222-8222-222222222222',$index+30);
            $decimal=intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
            $db->payments[$charge]=['UUID_PAYMENT'=>$charge,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED',
                'IMPORT'=>$decimal,'IDPAG'=>'77','DATA_MOVIMENT'=>'2026-10-01 10:00:00','PROVIDER_REF'=>null];
            $db->allocations[]=['ID'=>(string)($index+1),'UUID_PAYMENT'=>$charge,'UUID_FACTURA'=>$db->invoice,
                'IMPORT_ASSIGNAT'=>$decimal,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
            $funds[$movement]=['ID'=>(string)($index+1),'UUID_MOVEMENT'=>$movement,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
                'UUID_PAYMENT'=>$charge,'UUID_CREDIT'=>null,'UUID_FACTURA'=>$db->invoice,'ID_FACTURA_LINIA'=>'9',
                'ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>'7','IMPORT'=>$decimal,'CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null];
            $db->scopes[$charge]=['has_attribution_gaps'=>false,'has_unreviewed_allocation_type'=>false,
                'reversal_count'=>0,'confirmed_charge_cents'=>$cents,'invoice_allocated_cents'=>$cents,
                'enrollment_attributed_cents'=>$cents,'by_enrollment_recorded'=>[7=>$cents],
                'by_invoice'=>[$db->invoice=>$cents],'idpag'=>77,'snapshot_fingerprint'=>hash('sha256',$charge.'|'.$decimal)];
            $order='ORDER'.($index+1);$db->receiptRows[$charge]=['UUID_PAYMENT'=>$charge,'DS_ORDER'=>$order];
            $db->owners[$order]=['payer'=>['type'=>'ENTITY','ref'=>'company:77'],
                'owners'=>[7=>['type'=>'ENTITY','ref'=>'company:77','ownership_basis'=>'DIRECT','evidence_ref'=>'accounting/proof-77']]];
        }
        $db->ledger=['id_insc'=>7,'has_shared_invoice'=>false,'invoice_composition'=>[$db->invoice=>$lines],
            'fund_movements'=>array_values($funds)];
        $evidence=['invoices'=>[$db->invoice=>['lines'=>$lines,'allocations'=>$db->allocations]],
            'payments'=>$db->payments,'fund_movements'=>$funds,'global_confirmed_charge_scopes'=>$db->scopes,
            'fund_provenance'=>[],'credit_balances'=>[],'rectification_relations'=>[]];
        $db->json=json_encode(['evidence'=>$evidence],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        $db->checkedHash=$db->storedHash=hash('sha256',$db->json);
        $db->links=[['UUID_FACTURA_RECTIFICATIVA'=>$db->corrector,'UUID_FACTURA_RECTIFICADA'=>$db->invoice]];
        return $db;
    }
    function app(Uc090OpeningPDO $db):LateDiscountPostFiscalChoiceApplication {
        return new LateDiscountPostFiscalChoiceApplication($db,new LateDiscountPostFiscalReconciliation($db,new LateDiscountFiscalWorkflow($db)));
    }
    $pass=0;
    $ok=static function(bool $condition,string $label)use(&$pass):void {
        if(!$condition)throw new RuntimeException('UC090 post-fiscal opening FAIL '.$label);++$pass;
    };
    $reject=static function(callable $job,string $label)use($ok):void {
        try{$job();}catch(DomainException|InvalidArgumentException|LogicException|RuntimeException $e){$ok(true,$label);return;}
        throw new RuntimeException('Expected fail-closed rejection '.$label);
    };
    $db=fixture();$application=app($db);$preview=$application->preview($db->case,$db->invoice);
    $ok($preview['available_surplus_cents']===2000,'100 paid -> 80 net gives 20 surplus');
    $ok($preview['remaining_debt_cents']===0,'no negative or invented debt');
    $ok($preview['status']==='SURPLUS_VERIFIED_CHOICE_PREVIEW','preview cannot imply opening');
    $ok($db->choices===[]&&$db->outbox===[]&&!$db->active,'preview rolls back without business writes');
    $ok($db->ownerReads===1&&$db->declarationReads===1,'positive surplus uses independent ownership');
    $ok(!isset($preview['payer_party_key'])&&!isset($preview['locked_grant']),'safe response omits private payer/ledger');
    $opened=$application->open($db->case,$db->invoice,$preview['reconciliation_fingerprint']);
    $ok($opened['status']==='AWAITING_CHOICE','real journal opened from real new reconciler');
    $ok($opened['choice_case_opened']&&$opened['notification_queued'],'choice and invitation committed together');
    $ok(!$opened['notification_dispatched_by_this_call']&&!$opened['financial_effect_authorized'],'no fake email or money');
    $ok(count($db->choices)===1&&count($db->outbox)===1,'one durable case and intent');
    $ok($db->choices[$db->case]['CHOICE_OPTION']===null,'no default payer decision');
    $ok($db->choices[$db->case]['PAYER_PARTY_KEY']==='verified-receipt-'.hash('sha256','ENTITY|company:77'),'company payer not student');
    $ok($db->fiscalReads===3,'journal rereads canonical reconciliation under same transaction');
    $retry=$application->open($db->case,$db->invoice,$preview['reconciliation_fingerprint']);
    $ok($retry['reused']&&count($db->outbox)===1,'same opening retries without duplication');
    $ok($db->commits===2&&$db->rollbacks===1,'one commit per opening and preview rollback');
    foreach([5000=>3000,8000=>0] as $paid=>$debt) {
        $d=fixture([$paid]);$d->ownershipTrusted=false;
        $p=app($d)->preview($d->case,$d->invoice);
        $ok($p['available_surplus_cents']===0&&$p['remaining_debt_cents']===$debt,'no-surplus arithmetic '.$paid);
        $ok($d->ownerReads===0,'no irrelevant bank-owner proof for debt-only '.$paid);
        $result=app($d)->open($d->case,$d->invoice,$p['reconciliation_fingerprint']);
        $ok($result['status']==='FISCAL_CORRECTION_RECORDED_NO_SURPLUS'&&!$result['choice_case_opened'],'no-surplus no fake case '.$paid);
        $ok($d->choices===[]&&$d->outbox===[],'no-surplus no notifications '.$paid);
    }
    $multi=fixture([4000,6000]);$m=app($multi)->preview($multi->case,$multi->invoice);
    $ok($m['available_surplus_cents']===2000&&$multi->ownerReads===2,'multiple receipts same owner reconciled');
    $multi->owners['ORDER2']['payer']['ref']='another-company';
    $multi->owners['ORDER2']['owners'][7]['ref']='another-company';
    $reject(fn()=>app($multi)->preview($multi->case,$multi->invoice),'no invented mixed-payer distribution');
    $invalid=[
        'unverified owner'=>function($d){$d->ownershipTrusted=false;},
        'assigned owner'=>function($d){$d->owners['ORDER1']['owners'][7]['ownership_basis']='ASSIGNMENT';},
        'different owner'=>function($d){$d->owners['ORDER1']['owners'][7]['ref']='student:7';},
        'missing owner evidence'=>function($d){$d->owners['ORDER1']['owners'][7]['evidence_ref']='';},
        'wrong fiscal state'=>function($d){$d->fiscal['status']='FISCAL_NOT_RECORDED';},
        'wrong fiscal amount'=>function($d){$d->fiscal['fiscal_effect_cents']=-1000;},
        'wrong fiscal proof'=>function($d){$d->fiscal['fiscal_proof_hash']='bad';},
        'wrong fiscal grant'=>function($d){$d->fiscal['locked_grant']['approval_id']='OTHER-CASE';},
        'corrupt historical hash'=>function($d){$d->storedHash=str_repeat('0',64);},
        'changed historical bytes'=>function($d){$d->json.=' ';$d->storedHash=hash('sha256',$d->json);},
        'other fiscal obligation'=>function($d){$d->ledger['invoice_composition']['another']=[];},
        'shared invoice'=>function($d){$d->ledger['has_shared_invoice']=true;},
        'changed original price'=>function($d){$d->ledger['invoice_composition'][$d->invoice][0]['TOTAL']='90.00';},
        'another rectification'=>function($d){$d->links[]=$d->links[0];},
        'changed allocation'=>function($d){$d->allocations[0]['IMPORT_ASSIGNAT']='99.00';},
        'hidden consumption'=>function($d){$d->consumption=[['ID'=>1]];},
        'existing credit'=>function($d){$d->credits=[['UUID_CREDIT'=>'unneeded']];},
        'changed lot'=>function($d){$d->ledger['fund_movements'][0]['IMPORT']='99.00';},
        'whole charge gap'=>function($d){$k=array_key_first($d->scopes);$d->scopes[$k]['has_attribution_gaps']=true;},
        'unknown allocation type'=>function($d){$k=array_key_first($d->scopes);$d->scopes[$k]['has_unreviewed_allocation_type']=true;},
        'reversed root'=>function($d){$k=array_key_first($d->scopes);$d->scopes[$k]['reversal_count']=1;},
        'underallocated charge'=>function($d){$k=array_key_first($d->scopes);$d->scopes[$k]['invoice_allocated_cents']=9000;},
        'changed root date'=>function($d){$k=array_key_first($d->payments);$d->payments[$k]['DATA_MOVIMENT']='2026-10-03 12:00:00';},
        'missing online owner route'=>function($d){$k=array_key_first($d->receiptRows);$d->receiptRows[$k]['DS_ORDER']='';},
        'prepare false'=>function($d){$d->failPrepare=true;},
        'execute false'=>function($d){$d->failExecute='FROM payment_allocation';},
    ];
    foreach($invalid as $label=>$mutate) {
        $d=fixture();$mutate($d);$reject(fn()=>app($d)->preview($d->case,$d->invoice),$label);
        $ok(!$d->active&&$d->choices===[]&&$d->outbox===[],'failure rolls back without a phantom outcome: '.$label);
    }
    $bad=fixture([11000]);$reject(fn()=>app($bad)->preview($bad->case,$bad->invoice),'overpaid contract needs review');
    $d=fixture();$a=app($d);$p=$a->preview($d->case,$d->invoice);
    $reject(fn()=>$a->open($d->case,$d->invoice,str_repeat('0',64)),'stale browser reconciliation fingerprint');
    $ok($d->choices===[]&&$d->outbox===[],'stale preview has no writes');
    $d->failExecute='INSERT INTO uc090_notification_outbox';
    $reject(fn()=>$a->open($d->case,$d->invoice,$p['reconciliation_fingerprint']),'outbox insert fails');
    $ok($d->choices===[]&&$d->outbox===[],'journal insertion rolled back with failed queue');
    $d->failExecute='';$d->commitMode='false-before';
    $reject(fn()=>$a->open($d->case,$d->invoice,$p['reconciliation_fingerprint']),'commit false before durable write');
    $ok($d->choices===[]&&!$d->active,'uncommitted opening rolled back');
    $d->commitMode='false-after';
    $reject(fn()=>$a->open($d->case,$d->invoice,$p['reconciliation_fingerprint']),'ambiguous committed ACK not success');
    $ok(count($d->choices)===1&&count($d->outbox)===1&&!$d->active,'unknown ACK preserves already committed rows');
    $d->commitMode='normal';$r=$a->open($d->case,$d->invoice,$p['reconciliation_fingerprint']);
    $ok($r['reused']&&count($d->choices)===1&&count($d->outbox)===1,'recover lost ACK without duplicates');
    $d=fixture();$d->failBegin=true;
    $reject(fn()=>app($d)->preview($d->case,$d->invoice),'BEGIN false');
    $ok($d->fiscalReads===0,'no reads/writes after failed BEGIN');
    $d=fixture();$d->beginTransaction();
    $reject(fn()=>app($d)->preview($d->case,$d->invoice),'application cannot borrow a caller transaction');
    $ok($d->active,'foreign transaction left to its owner');$d->rollBack();
    $d=fixture();$d->beginTransaction();
    $reader=new LateDiscountPostFiscalReconciliation($d,new LateDiscountFiscalWorkflow($d));
    $first=$reader->inspect($d->case,$d->invoice);
    $d->ledger['fund_movements'][0]['ID']=1;$d->ledger['fund_movements'][0]['ID_INSC_DESTI']=7;
    $second=$reader->inspect($d->case,$d->invoice);
    $ok($first['source_fingerprint']===$second['source_fingerprint'],'PDO integer/string IDs do not change source');
    $ok($d->active&&$d->commits===0,'reconciliation retains caller locks');$d->rollBack();
    $reject(fn()=>$reader->inspect($d->case,$d->invoice),'direct reader requires transaction');
    $existingPreview=$application->preview($db->case,$db->invoice);
    $ok($existingPreview['choice_case_exists'] && $existingPreview['choice_status']==='AWAITING_CHOICE','preview acknowledges existing case after lost reply');
    $ok(count($db->choices)===1&&count($db->outbox)===1,'preview of existing case never duplicates it');
    foreach($db->queries as $sql) {
        $ok(!preg_match('/^(UPDATE|DELETE|INSERT INTO (factura|payment_transaction|credit_balance))\b/',$sql),'no fiscal/monetary writes in SQL');
    }
    echo "$pass PASS / 0 FAIL\n";
}
