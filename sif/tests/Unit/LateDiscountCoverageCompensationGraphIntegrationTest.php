<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    // The enrollment and global-CHARGE readers are bounded input fixtures.
    // The coverage journal, compensation resolver and receipt identity are REAL.
    final class LateDiscountSifLedgerEvidenceReader {
        public function inspect(\PDO $db,int $id):array {
            if (!$db instanceof \Uc090GraphDb || !$db->inTransaction() || $id!==71) throw new \LogicException('Untrusted fixture scope');
            return ['fund_movements'=>array_values(array_filter($db->funds,
                static fn(array $f):bool=>(string)($f['ID_INSC_ORIGEN']??'')==='71'||(string)($f['ID_INSC_DESTI']??'')==='71')),
                'invoice_composition'=>[$db->originalInvoice=>[]], 'invoice_lines'=>[], 'relations'=>[]];
        }
    }
    final class LateDiscountPaymentScopeReader {
        public function inspect(\PDO $db,string $payment):array {
            if (!$db instanceof \Uc090GraphDb || $payment!==$db->charge || !$db->inTransaction()) throw new \LogicException('Untrusted charge');
            return ['uuid_payment'=>$payment,'by_enrollment_recorded'=>[71=>10000]];
        }
    }
}
namespace {
    require_once __DIR__.'/../../src/Domain/CreditCompensationReceiptIdentity.php';
    require_once __DIR__.'/../../src/Service/LateDiscountCompensationCreditResolver.php';
    require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCoverageJournal.php';

    use Prisma\Sif\Domain\CreditCompensationReceiptIdentity as Receipt;
    use Prisma\Sif\Service\LateDiscountPostpaymentCoverageJournal as Journal;

    function graphId(int $n):string{return sprintf('%08d-1111-4111-8111-111111111111',$n);}
    final class Uc090GraphDb extends PDO {
        public bool $active=true;
        public string $charge,$originalInvoice;
        public array $invoices=[],$lines=[],$payments=[],$funds=[],$edges=[],$allocations=[],$credits=[],$queries=[];
        public ?array $coverage=null;
        public int $writes=0;
        public function __construct(){$this->charge=graphId(1);$this->originalInvoice=graphId(101);}
        public function inTransaction():bool{return $this->active;}
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            if(!str_starts_with($sql,'INSERT INTO uc090_postpayment_coverage')&&!str_contains($sql,'FOR UPDATE'))throw new LogicException('Missing graph lock');
            return new Uc090GraphStmt($this,$sql);
        }
    }
    final class Uc090GraphStmt extends PDOStatement {
        private array $rows=[];
        private int $affected=0;
        public function __construct(private Uc090GraphDb $db,private string $sql){}
        public function execute(?array $p=null):bool {
            $p??=[];$s=$this->sql;$this->rows=[];$this->affected=0;$this->db->queries[]=[$s,$p];
            if(str_starts_with($s,'INSERT INTO uc090_postpayment_coverage')) {
                if($this->db->coverage!==null)throw new RuntimeException('Cannot rewrite attachment');
                $this->db->coverage=array_combine(['APPROVAL_ID','APPROVAL_SNAPSHOT_HASH','CONTRACT_VERSION','SNAPSHOT_JSON','SNAPSHOT_HASH','CAPTURED_AT'],$p);
                ++$this->db->writes;$this->affected=1;return true;
            }
            if(str_contains($s,'FROM uc090_postpayment_coverage')){$this->rows=$this->db->coverage===null?[]:[$this->db->coverage];return true;}
            if(str_contains($s,'FROM enrollment_fund_movement_provenance')) {
                $this->rows=array_values(array_filter($this->db->edges,static fn(array $e):bool=>$e['UUID_MOVEMENT']===$p[0]||$e['UUID_SOURCE_MOVEMENT']===$p[1]));return true;
            }
            if(str_contains($s,'FROM enrollment_fund_movement ') && !str_contains($s,'FROM payment_transaction p ')) {
                foreach($this->db->funds as $f) {
                    $match=match(true){
                        str_contains($s,'WHERE REVERSES_UUID_MOVEMENT')=>($f['REVERSES_UUID_MOVEMENT']??null)===$p[0],
                        str_contains($s,'WHERE UUID_MOVEMENT')=>$f['UUID_MOVEMENT']===$p[0],
                        str_contains($s,'WHERE UUID_CREDIT')=>($f['UUID_CREDIT']??null)===$p[0],
                        str_contains($s,'WHERE UUID_PAYMENT')=>($f['UUID_PAYMENT']??null)===$p[0],
                        default=>throw new LogicException('Unknown fund predicate')
                    };
                    if($match&&(!str_contains($s,"MOVEMENT_TYPE='COMPENSATION_ALLOCATION'")||$f['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'))$this->rows[]=$f;
                }return true;
            }
            if(str_contains($s,'FROM factura_rectificacio'))return true;
            if(str_contains($s,'FROM factura_linia')){
                $this->rows=array_values(array_filter($this->db->lines,static fn(array $l):bool=>$l['UUID_FACTURA']===$p[0]));return true;
            }
            if(str_contains($s,'FROM factura ')){$this->rows=isset($this->db->invoices[$p[0]])?[$this->db->invoices[$p[0]]]:[];return true;}
            if(str_contains($s,'FROM payment_allocation')) {
                $byPayment=str_contains($s,'WHERE UUID_PAYMENT');
                $this->rows=array_values(array_filter($this->db->allocations,static fn(array $a):bool=>$a[$byPayment?'UUID_PAYMENT':'UUID_FACTURA']===$p[0]));return true;
            }
            if(str_contains($s,'FROM payment_transaction p ')) {
                foreach($this->db->payments as $v) if($v['TIPUS_MOVIMENT']==='COMPENSATION'&&Receipt::matches($v,$p[0]))$this->rows[]=$v;
                usort($this->rows,static fn(array $a,array $b):int=>strcmp($a['UUID_PAYMENT'],$b['UUID_PAYMENT']));return true;
            }
            if(str_contains($s,'FROM payment_transaction ')) {
                if(isset($this->db->payments[$p[0]])) {
                    $v=$this->db->payments[$p[0]];
                    $columns=str_contains($s,'UUID_PAYMENT,TIPUS_MOVIMENT,PROVIDER_REF,IDEMPOTENCY_KEY')
                        ?['UUID_PAYMENT','TIPUS_MOVIMENT','PROVIDER_REF','IDEMPOTENCY_KEY']
                        :['UUID_PAYMENT','TIPUS_MOVIMENT','ESTAT','IMPORT','IDPAG','DATA_MOVIMENT','PROVIDER_REF'];
                    $this->rows=[array_intersect_key($v,array_flip($columns))];
                }return true;
            }
            if(str_contains($s,'FROM credit_balance ')) {
                if(str_contains($s,"CONCAT('COMP|'")) {
                    foreach($this->db->credits as $v)if(Receipt::reference($v['UUID_CREDIT'],$p[0])===$p[1])$this->rows[]=['UUID_CREDIT'=>$v['UUID_CREDIT']];
                } elseif(isset($this->db->credits[$p[0]])) {
                    $this->rows=[str_starts_with($s,'SELECT UUID_CREDIT FROM')?['UUID_CREDIT'=>$p[0]]:$this->db->credits[$p[0]]];
                }return true;
            }
            throw new LogicException('Unhandled real graph query: '.$s);
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
        public function rowCount():int{return $this->affected;}
    }
    $n=0;
    $ok=static function(bool $v,string $name)use(&$n):void{if(!$v)throw new RuntimeException('UC090 graph FAIL: '.$name);++$n;};
    $deny=static function(Closure $fn,string $name)use($ok):void{try{$fn();}catch(DomainException|RuntimeException|LogicException $e){$ok(true,$name);return;}throw new RuntimeException('Missing graph denial '.$name);};
    $db=new Uc090GraphDb();$credit=graphId(401);$comp=graphId(2);$otherInvoice=graphId(102);
    foreach([101=>['71','100.00'],102=>['99','30.00']] as $id=>[$enrollment,$amount]) {
        $inv=graphId($id);$db->invoices[$inv]=['UUID_FACTURA'=>$inv,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID','ESTAT_AEAT'=>'PENDING'];
        $db->lines[]=['ID'=>(string)$id,'UUID_FACTURA'=>$inv,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>$enrollment,'TOTAL'=>$amount];
    }
    $db->payments[$db->charge]=['UUID_PAYMENT'=>$db->charge,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'100.00','IDPAG'=>'77','DATA_MOVIMENT'=>'2026-10-20 10:00:00','PROVIDER_REF'=>null];
    $db->payments[$comp]=['UUID_PAYMENT'=>$comp,'TIPUS_MOVIMENT'=>'COMPENSATION','ESTAT'=>'CONFIRMED','IMPORT'=>'5.00','IDPAG'=>null,'DATA_MOVIMENT'=>'2026-10-20 11:00:00','PROVIDER_REF'=>Receipt::reference($credit,'APPLY-001'),'IDEMPOTENCY_KEY'=>'APPLY-001'];
    $db->credits[$credit]=['UUID_CREDIT'=>$credit,'HOLDER_TYPE'=>'PERSON','HOLDER_ID'=>'71','IMPORT_ORIGINAL'=>'20.00','IMPORT_DISPONIBLE'=>'15.00','SOURCE_TYPE'=>'RECTIFICATION','SOURCE_ID'=>'71','UUID_FACTURA_ORIGEN'=>$db->originalInvoice,'UUID_FACTURA_RECTIFICATIVA'=>null,'ESTAT'=>'ACTIVE'];
    foreach([[1,$db->charge,$db->originalInvoice,'100.00','INVOICE_PAYMENT'],[2,$comp,$otherInvoice,'5.00','CREDIT_COMPENSATION']] as [$id,$pay,$inv,$amount,$kind])
        $db->allocations[]=['ID'=>(string)$id,'UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$inv,'IMPORT_ASSIGNAT'=>$amount,'TIPUS_ASSIGNACIO'=>$kind];
    $source=graphId(201);$consumer=graphId(202);
    $db->funds[$source]=['ID'=>'201','UUID_MOVEMENT'=>$source,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$db->charge,'UUID_CREDIT'=>null,'UUID_FACTURA'=>$db->originalInvoice,'ID_FACTURA_LINIA'=>'101','ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>'71','IMPORT'=>'100.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null];
    $db->funds[$consumer]=['ID'=>'202','UUID_MOVEMENT'=>$consumer,'MOVEMENT_TYPE'=>'CREDIT_CREATE','UUID_PAYMENT'=>null,'UUID_CREDIT'=>$credit,'UUID_FACTURA'=>$db->originalInvoice,'ID_FACTURA_LINIA'=>null,'ID_INSC_ORIGEN'=>'71','ID_INSC_DESTI'=>null,'IMPORT'=>'20.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null];
    $db->edges[]=['ID'=>'1','UUID_MOVEMENT'=>$consumer,'UUID_SOURCE_MOVEMENT'=>$source,'RELATION_TYPE'=>'CONSUMES','ORDRE'=>'1','IMPORT'=>'20.00'];
    $approval=['status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW','financial_effect_authorized'=>false,'fiscal_effect_authorized'=>false,'reconciliation_complete'=>false,
        'approval_id'=>'UC090-GRAPH-CASE','source_ref'=>'UC090-GRAPH-SOURCE','snapshot_fingerprint'=>str_repeat('a',64),'id_insc'=>71,'uuid_payment'=>$db->charge];
    $journal=new Journal();$record=$journal->record($db,$approval,false);
    $ok($record['invoice_count']===2,'other invoice reached through modern compensation without a lot');
    $ok($record['payment_count']===2 && $record['credit_balance_count']===1,'all application and credit nodes captured');
    $ok($record['fund_movement_count']===2,'does not invent compensation allocation');
    $frozen=$db->coverage;$snapshot=json_decode($frozen['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
    $ok(isset($snapshot['evidence']['payments'][$comp]),'modern COMP application is frozen');
    $ok(isset($snapshot['evidence']['invoices'][$otherInvoice]),'distant invoice details are frozen');
    $ok($journal->inspect($db,$approval)['current_matches_recorded']===true,'unchanged fixed point');
    $db->lines[1]['TOTAL']='31.00';
    $ok($journal->inspect($db,$approval)['current_matches_recorded']===false,'distant invoice edit detected');
    $ok($db->coverage===$frozen,'changed graph never rewrites frozen attachment');
    $db->lines[1]['TOTAL']='30.00';
    $legacy=graphId(3);$db->payments[$legacy]=$db->payments[$comp];
    $db->payments[$legacy]['UUID_PAYMENT']=$legacy;$db->payments[$legacy]['PROVIDER_REF']=$credit;$db->payments[$legacy]['IDEMPOTENCY_KEY']='HISTORICAL';
    $db->allocations[]=['ID'=>'3','UUID_PAYMENT'=>$legacy,'UUID_FACTURA'=>$otherInvoice,'IMPORT_ASSIGNAT'=>'5.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION'];
    $r=$journal->inspect($db,$approval);
    $ok($r['current_matches_recorded']===false,'additional legacy application without a lot detected');
    $ok($r['financial_effect_authorized']===false && $r['available_surplus_cents']===null,'coverage cannot create a payout entitlement');
    $journal->record($db,$approval,true);
    $ok($db->coverage===$frozen && $db->writes===1,'replay preserves the original graph despite new spending');
    $db->coverage=null;
    $new=$journal->record($db,$approval,false);
    $ok($new['payment_count']===3 && $new['invoice_count']===2,'legacy and modern applications captured together');
    $ok($journal->inspect($db,$approval)['current_matches_recorded']===true,'mixed history stable');
    $db->payments[$comp]['IDEMPOTENCY_KEY']='TAMPERED';
    $deny(fn()=>$journal->inspect($db,$approval),'tampered modern reference cannot produce a trustworthy graph');
    $db->payments[$comp]['IDEMPOTENCY_KEY']='APPLY-001';
    $db->active=false;
    $deny(fn()=>$journal->inspect($db,$approval),'snapshot read requires existing transaction');
    echo "$n PASS / 0 FAIL\n";
}
