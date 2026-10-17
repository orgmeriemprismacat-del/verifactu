<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\DiscountEvidenceOfferAcceptanceService;
use Prisma\Sif\Exception\SifException;
class FakeOfferPdo extends PDO
{
    public bool $tx=false; public array $state; private ?array $snapshot=null; public int $commits=0;
    public function __construct(public string $kind,public bool $ap=true) {
        $this->state=$kind==='sif' ? ['work'=>'AWAITING_RECONFIRMATION','decision'=>'REJECTED',
            'has_economic'=>false,'has_proof'=>true] :
        ['enrollment'=>['ID'=>42,'IDPAG'=>16,'TIPUS_DESC'=>5,'VALID_DESC'=>0,'INSC CURS'=>'0',
           'GENERAT'=>0,'FACTURA_RELACIONADA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>'74.00',
           'USUARI'=>'student-20','DNI'=>'AB-2341','CURS'=>'COURSE','ANY'=>'2026','MES'=>'10'],
         'offer'=>['UUID_VALIDATION'=>'validation-1','REQUEST_ID'=>'review-request-1','ID_INSC'=>42,
            'IDPAG'=>16,'DECISION'=>'REJECTED','ORIGINAL_TYPE'=>5,'TARGET_TYPE'=>1,
            'ORIGINAL_AMOUNT'=>'74.00','TARGET_AMOUNT'=>'82.00','BASE_AMOUNT'=>'100.00',
            'STATE'=>'AWAITING_RECONFIRMATION','ACCEPTED_AT'=>null,'ACCEPTANCE_REQUEST_HASH'=>null],
         'binding'=>['ENROLLMENT_ID'=>42,'IDPAG_SNAPSHOT'=>16,'WEB_OWNER_SNAPSHOT'=>'student-20',
            'STATUS'=>'VERIFIED','VERIFIED_AT'=>'2026-10-17','VERIFIED_BY'=>'registrar',
            'REVOKED_AT'=>null,'MOODLE_ORIGIN'=>'https://campus.example','MOODLE_USER_ID'=>'55'],
         'base_price'=>'100.00','student_price'=>'82.00','force_bad_price'=>false];
    }
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->snapshot=$this->state;$this->tx=true;return true;}
    public function commit():bool{$this->snapshot=null;$this->tx=false;$this->commits++;return true;}
    public function rollBack():bool{$this->state=$this->snapshot;$this->snapshot=null;$this->tx=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new FakeOfferStmt($this,$query);}
}
class FakeOfferStmt extends PDOStatement
{
    public array $rows=[];public int $n=0;
    public function __construct(public FakeOfferPdo $db,public string $sql){}
    public function execute(?array $params=null):bool{
        $p=$params??[];$this->rows=[];$this->n=0;$state=&$this->db->state;
        if($this->db->kind==='sif'){
            if(str_contains($this->sql,'FROM commercial_operation o JOIN discount_validation v')){
                $this->rows=[['UUID_OPERATION'=>'op-1','SOURCE_TYPE'=>'UC116_DOC','SOURCE_ID'=>'42',
                    'CLASSIFICATION'=>'NON_BILLABLE','PRODUCT_CODE'=>'COURSE','PRODUCT_EDITION'=>'2026/10',
                    'UUID_INTENT'=>null,'UUID_FACTURA'=>null,'UUID_VALIDATION'=>'validation-1',
                    'SUBJECT_PARTY_KEY'=>'legacy-dni-sha256:'.hash('sha256','AB2341'),
                    'DECISION'=>$state['decision'],'REQUEST_ID'=>'review-request-1','WORK_STATUS'=>$state['work']]];
            }elseif(str_contains($this->sql,'FROM discount_evidence WHERE')){
                $this->rows=$state['has_proof']?[['UUID_EVIDENCE'=>'ev-1']]:[];
            }elseif(str_contains($this->sql,'FROM redsys_payment_intent')||
                str_contains($this->sql,'FROM factura_linia')||
                str_contains($this->sql,'FROM commercial_operation WHERE')){
                $this->rows=$state['has_economic']?[['UUID_INTENT'=>'intent']]:[];
            }elseif(str_starts_with($this->sql,'UPDATE discount_evidence_work')){
                $state['work']='OFFER_ACCEPTED';$this->n=1;
            }else throw new RuntimeException('Unexpected SIF SQL');
        }else{
            if(str_contains($this->sql,'FROM inscripcions WHERE ID=? FOR UPDATE')){
                $this->rows=[$state['enrollment']];
            }elseif(str_contains($this->sql,'FROM discount_documentary_projection WHERE ID_INSC')){
                $this->rows=[$state['offer']];
            }elseif(str_contains($this->sql,'FROM uc106_campus_enrollment_binding')){
                $this->rows=[$state['binding']];
            }elseif(str_contains($this->sql,'FROM curs WHERE')){
                $this->rows=[['ID_PREU'=>1,'HORES'=>'30']];
            }elseif(str_contains($this->sql,'FROM preu WHERE')){
                $this->rows=[['AMOUNT'=>$state['base_price']]];
            }elseif(str_contains($this->sql,'FROM inscripcions WHERE DNI=?')){
                $this->rows=$this->db->ap?[['ID'=>3]]:[];
            }elseif(str_contains($this->sql,'FROM descomptes WHERE')){
                $this->rows=[['AMOUNT'=>$state['force_bad_price']?'82.01':$state['student_price']]];
            }elseif(str_starts_with($this->sql,'UPDATE inscripcions SET')){
                $state['enrollment']['TIPUS_DESC']=$p[0];$state['enrollment']['VALID_DESC']=1;
                $state['enrollment']['A_PAGAR']=$p[1];$this->n=1;
            }elseif(str_starts_with($this->sql,'UPDATE discount_documentary_projection')){
                $state['offer']['STATE']='ACCEPTED';$state['offer']['ACCEPTED_AT']='2026-10-17 13:00:00';
                $state['offer']['ACCEPTANCE_REQUEST_HASH']=$p[0];$this->n=1;
            }else throw new RuntimeException('Unexpected WEB SQL');
        }
        return true;
    }
    public function rowCount():int{return $this->n;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array{return $this->rows;}
}
$count=0;
function good(bool $v,string $name):void{global $count;if(!$v)throw new RuntimeException('FAIL '.$name);$count++;}
function denied(callable $fn,string $name):void{
    try{$fn();}catch(SifException $e){good(in_array($e->getCode(),[403,409,422],true),$name);return;}
    throw new RuntimeException('NOT BLOCKED '.$name);
}
$service=new DiscountEvidenceOfferAcceptanceService();
$req='12345678-1234-4234-8234-123456789abc';
$args=fn($sif,$web,$do)=>$service->accept($sif,$web,42,16,'https://campus.example','55',$req,$do);
$sif=new FakeOfferPdo('sif');$web=new FakeOfferPdo('web');
$dry=$args($sif,$web,false);
good($dry['applied']===false,'dry-run');
good($web->state['offer']['STATE']==='AWAITING_RECONFIRMATION','dry no change WEB');
good($sif->state['work']==='AWAITING_RECONFIRMATION','dry no change SIF');
good(!$sif->tx&&!$web->tx,'dry closes tx');
$applied=$args($sif,$web,true);
good($applied['state']==='ACCEPTED','accepted response');
good($web->state['enrollment']['TIPUS_DESC']===1&&$web->state['enrollment']['VALID_DESC']===1,'AP activation');
good($web->state['enrollment']['A_PAGAR']==='82.00','exact AP price');
good($web->state['offer']['STATE']==='ACCEPTED','WEB checkpoint');
good($sif->state['work']==='OFFER_ACCEPTED','SIF checkpoint');
$again=$args($sif,$web,true);
good($again['idempotency_reused']===true,'replay');
denied(fn()=>$service->accept($sif,$web,42,16,'https://campus.example','55',
    '22345678-1234-4234-8234-123456789abc',true),'other request rejected');
foreach(['decision','has_economic','has_proof'] as $field){
    $s=new FakeOfferPdo('sif');$w=new FakeOfferPdo('web');
    $s->state[$field]=match($field){'decision'=>'APPROVED','has_economic'=>true,'has_proof'=>false};
    denied(fn()=>$args($s,$w,true),'bad SIF '.$field);
    good($w->state['offer']['STATE']==='AWAITING_RECONFIRMATION','SIF error no write '.$field);
}
foreach(['STATUS','MOODLE_USER_ID','REVOKED_AT','WEB_OWNER_SNAPSHOT'] as $field){
    $s=new FakeOfferPdo('sif');$w=new FakeOfferPdo('web');
    $w->state['binding'][$field]=match($field){
        'STATUS'=>'REVOKED','MOODLE_USER_ID'=>'22','REVOKED_AT'=>'2026-10-17','WEB_OWNER_SNAPSHOT'=>'other'};
    denied(fn()=>$args($s,$w,true),'binding '.$field);
    good($w->state['offer']['STATE']==='AWAITING_RECONFIRMATION','owner fail no write '.$field);
}
$s=new FakeOfferPdo('sif');$w=new FakeOfferPdo('web');$w->state['force_bad_price']=true;
denied(fn()=>$args($s,$w,true),'reprice mismatch');
good($w->state['offer']['STATE']==='AWAITING_RECONFIRMATION','changed price blocked');
$s=new FakeOfferPdo('sif');$w=new FakeOfferPdo('web',false);
$w->state['offer']['TARGET_TYPE']=0;$w->state['offer']['TARGET_AMOUNT']='100.00';
$out=$args($s,$w,true);
good($out['target_type']===0&&$out['target_amount']==='100.00','ordinary without AP');
good($w->state['enrollment']['TIPUS_DESC']===0,'ordinary actual');
$s=new FakeOfferPdo('sif');$w=new FakeOfferPdo('web',true);
$w->state['offer']['TARGET_TYPE']=0;$w->state['offer']['TARGET_AMOUNT']='100.00';
denied(fn()=>$args($s,$w,true),'new AP eligibility blocks stale ordinary offer');
echo "UC116 offer acceptance fake PDO: {$count} PASS / 0 FAIL\n";