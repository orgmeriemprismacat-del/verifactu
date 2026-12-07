<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyData as D;
use Prisma\Sif\Service\LateDiscountFamilyExactFundExitWriter as Writer;

final class FamilyMoneyStmt extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private FamilyMoneyDb $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        $p=$params??[];$sql=preg_replace('/\s+/',' ',trim($this->sql));
        $this->rows=[];$this->affected=0;
        if(str_starts_with($sql,'SELECT UUID_CREDIT,IDEMPOTENCY_KEY,IMPORT_ORIGINAL,SOURCE_TYPE FROM credit_balance')){
            $this->rows=isset($this->db->credits[$p[0]])?[$this->db->credits[$p[0]]]:[];
        }elseif(str_starts_with($sql,'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT FROM payment_transaction')){
            $this->rows=isset($this->db->refunds[$p[0]])?[$this->db->refunds[$p[0]]]:[];
        }elseif(str_contains($sql,'FROM uc090_family_payer_lot_reservation')){
            $this->rows=array_values(array_filter($this->db->reservations,
                static fn($r):bool=>$r['REQUEST_ID']===$p[0]));
        }elseif(str_starts_with($sql,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY')){
            $this->rows=array_values(array_filter($this->db->exits,
                static fn($r):bool=>$r['IDEMPOTENCY_KEY']===$p[0]));
        }elseif(str_starts_with($sql,'INSERT INTO enrollment_fund_movement ')){
            $keys=['UUID_MOVEMENT','IDEMPOTENCY_KEY','MOVEMENT_TYPE','ORDRE',
                'UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA',
                'ID_INSC_ORIGEN','ID_INSC_DESTI','IMPORT','CURRENCY','UUID_OPERATION',
                'CORRELATION_ID','NOTES'];
            $row=array_combine($keys,$p);
            if(!is_array($row)||count($row)!==15)throw new RuntimeException('Malformed UC090 money write');
            foreach($this->db->exits as $prior)if($prior['IDEMPOTENCY_KEY']===$row['IDEMPOTENCY_KEY']){
                throw new RuntimeException('Duplicate idempotency key not handled by writer');
            }
            $this->db->exits[$row['UUID_MOVEMENT']]=$row;
            $this->db->writes++;
            $this->affected=1;
        }elseif(str_contains($sql,'FROM enrollment_fund_movement m JOIN payment_transaction pt')){
            $this->rows=isset($this->db->originals[$p[0]])?[$this->db->originals[$p[0]]]:[];
        }elseif(str_contains($sql,'WHERE REVERSES_UUID_MOVEMENT=?')){
            $this->rows=$this->db->reversals[$p[0]]??[];
        }elseif(str_starts_with($sql,'SELECT UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=')){
            $this->rows=array_values(array_filter($this->db->edges,
                static fn($r):bool=>$r['UUID_SOURCE_MOVEMENT']===$p[0]));
        }elseif(str_starts_with($sql,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=')){
            $this->rows=array_values(array_map(
                static fn($e)=>['UUID_MOVEMENT'=>$e['UUID_MOVEMENT']],
                array_filter($this->db->edges,static fn($e):bool=>$e['UUID_SOURCE_MOVEMENT']===$p[0] && $e['RELATION_TYPE']==='CONSUMES')
            ));
        }elseif(str_starts_with($sql,'INSERT INTO enrollment_fund_movement_provenance')){
            if(count($p)!==4)throw new RuntimeException('UC090 wrong exact provenance insert');
            $this->db->edges[]=['UUID_MOVEMENT'=>$p[0],'UUID_SOURCE_MOVEMENT'=>$p[1],
                'RELATION_TYPE'=>'CONSUMES','ORDRE'=>$p[2],'IMPORT'=>$p[3]];
            $this->db->writes++;$this->affected=1;
        }elseif(str_starts_with($sql,'SELECT UUID_MOVEMENT,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,')){
            $this->rows=array_values(array_filter($this->db->exits,static fn($r):bool=>$r['IDEMPOTENCY_KEY']===$p[0]));
        }elseif(str_starts_with($sql,'SELECT UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT FROM enrollment_fund_movement_provenance')){
            $this->rows=array_values(array_filter($this->db->edges,static fn($r):bool=>$r['UUID_MOVEMENT']===$p[0]));
            usort($this->rows,static fn($a,$b)=>$a['ORDRE']<=>$b['ORDRE']);
        }elseif(str_starts_with($sql,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_CREDIT=')){
            $this->rows=array_values(array_filter($this->db->exits,static fn($r):bool=>$r['UUID_CREDIT']===$p[0] && $r['MOVEMENT_TYPE']==='CREDIT_CREATE'));
        }elseif(str_starts_with($sql,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=')){
            $this->rows=array_values(array_filter($this->db->exits,static fn($r):bool=>$r['UUID_PAYMENT']===$p[0] && $r['MOVEMENT_TYPE']==='REFUND_EXIT'));
        }elseif(str_contains($sql,'FROM payment_allocation WHERE UUID_PAYMENT=')){
            $this->rows=$this->db->allocations[$p[0]]??[];
        }else{
            throw new RuntimeException('UC090 money fake unexpected SQL '.$sql);
        }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function rowCount():int{return $this->affected;}
}
final class FamilyMoneyDb extends PDO
{
    public array $credits=[], $refunds=[], $reservations=[], $originals=[], $reversals=[], $edges=[], $exits=[], $allocations=[];
    public int $writes=0;
    public bool $active=true;
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new FamilyMoneyStmt($this,$query);}
}
$case='UC090.FAMILY.'.str_repeat('a',64);
$request='11111111-1111-4111-8111-111111111111';
$f1='22222222-2222-4222-8222-222222222222';
$f2='33333333-3333-4333-8333-333333333333';
$source1='44444444-4444-4444-8444-444444444444';
$source2='55555555-5555-4555-8555-555555555555';
$payment1='66666666-6666-4666-8666-666666666666';
$payment2='77777777-7777-4777-8777-777777777777';
$effect='88888888-8888-4888-8888-888888888888';
$owner='verified-receipt-'.str_repeat('b',64);
$approval='UC090-APPROVAL-12345';
$plan=['version'=>'UC090_FAMILY_SETTLEMENT_PARTS_V1','case_id'=>$case,
    'request_id'=>$request,'approval_id'=>$approval,'id_insc'=>42,
    'payer_party_key'=>$owner,'choice'=>'CREDIT_BALANCE',
    'consent_proof_hash'=>str_repeat('c',64),
    'mandate_hash'=>str_repeat('d',64),
    'source_scope_hash'=>str_repeat('e',64),
    'fiscal_plan_hash'=>str_repeat('f',64),
    'amount_cents'=>2000,
    'invoices'=>[
        ['invoice_uuid'=>$f1,'amount_cents'=>1300,'lots'=>[
            ['uuid_movement'=>$source1,'uuid_payment'=>$payment1,'invoice_line_id'=>11,'return_cents'=>1300]]],
        ['invoice_uuid'=>$f2,'amount_cents'=>700,'lots'=>[
            ['uuid_movement'=>$source2,'uuid_payment'=>$payment2,'invoice_line_id'=>12,'return_cents'=>700]]],
    ]];
$hash=D::digest($plan);
$fixture=static function(string $choice)use($plan,$effect,$source1,$source2,$payment1,$payment2,$f1,$f2,$request,$approval,$owner,$case):array {
    $p=$plan;$p['choice']=$choice;
    $db=new FamilyMoneyDb();
    $db->reservations=[
        ['UUID_MOVEMENT'=>$source1,'REQUEST_ID'=>$request,'APPROVAL_ID'=>$approval,
            'PAYER_PARTY_KEY'=>$owner,'RETURN_CENTS'=>'1300','LINE_REF'=>$f1.':11'],
        ['UUID_MOVEMENT'=>$source2,'REQUEST_ID'=>$request,'APPROVAL_ID'=>$approval,
            'PAYER_PARTY_KEY'=>$owner,'RETURN_CENTS'=>'700','LINE_REF'=>$f2.':12'],
        ['UUID_MOVEMENT'=>'99999999-9999-4999-8999-999999999999','REQUEST_ID'=>$request,
            'APPROVAL_ID'=>$approval,'PAYER_PARTY_KEY'=>'verified-receipt-'.str_repeat('f',64),
            'RETURN_CENTS'=>'600','LINE_REF'=>$f1.':13'],
    ];
    foreach([[$source1,$payment1,$f1,11],[$source2,$payment2,$f2,12]] as [$uuid,$payment,$invoice,$line]){
        $db->originals[$uuid]=['UUID_MOVEMENT'=>$uuid,'UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,
            'ID_FACTURA_LINIA'=>$line,'ID_INSC_DESTI'=>42,'ID_INSC_ORIGEN'=>null,
            'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','IMPORT'=>'50.00',
            'PAYMENT_TYPE'=>'CHARGE','PAYMENT_STATUS'=>'CONFIRMED'];
    }
    if($choice==='CREDIT_BALANCE'){
        $db->credits[$effect]=['UUID_CREDIT'=>$effect,'IDEMPOTENCY_KEY'=>'UC090|FAMILY|CREDIT|'.hash('sha256',$case),
            'IMPORT_ORIGINAL'=>'20.00','SOURCE_TYPE'=>'UC090_FAMILY'];
    }else{
        $db->refunds[$effect]=['UUID_PAYMENT'=>$effect,'TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED','IMPORT'=>'20.00'];
        $db->allocations[$effect]=[
            ['UUID_FACTURA'=>$f1,'IMPORT_ASSIGNAT'=>'13.00','TIPUS_ASSIGNACIO'=>'INVOICE_REFUND'],
            ['UUID_FACTURA'=>$f2,'IMPORT_ASSIGNAT'=>'7.00','TIPUS_ASSIGNACIO'=>'INVOICE_REFUND'],
        ];
    }
    return [$db,$p,D::digest($p)];
};
$n=0;$ok=static function(bool $cond,string $label)use(&$n):void{
    if(!$cond)throw new RuntimeException('UC090 exact writer '.$label);++$n;
};
$reject=static function(Closure $fn,string $label)use($ok):void{
    try{$fn();}catch(DomainException|RuntimeException|InvalidArgumentException){$ok(true,$label);return;}
    throw new RuntimeException('Expected rejection '.$label);
};
$writer=new Writer();
[$creditDb,$creditPlan,$creditHash]=$fixture('CREDIT_BALANCE');
$credit=$writer->persist($creditDb,$creditPlan,$effect,$creditHash);
$ok($credit['status']==='FAMILY_EXACT_CANONICAL_FUND_EFFECT_RECORDED','credit canonical effect recorded');
$ok($credit['amount_cents']===2000,'credit total exact');
$ok($credit['original_lot_count']===2,'credit consumes exact two original movements');
$ok(count($creditDb->exits)===2,'two credit-create exits per F1');
$ok(count($creditDb->edges)===2,'two exact provenance edges');
$ok($creditDb->writes===4,'only four canonical writes');
$ok($credit['financial_effect_authorized']===false,'writer is not new monetary grant');
$before=$creditDb->writes;
$again=$writer->persist($creditDb,$creditPlan,$effect,$creditHash);
$ok($again['evidence_hash']===$credit['evidence_hash'],'credit original replay certificate');
$ok($creditDb->writes===$before,'credit replay creates no movement');
$ok($writer->verify($creditDb,$creditPlan,$effect,$creditHash)['evidence_hash']===$credit['evidence_hash'],'read-only credit verification');
$ok($creditDb->writes===$before,'credit verify only reads');
[$refundDb,$refundPlan,$refundHash]=$fixture('REFUND');
$refund=$writer->persist($refundDb,$refundPlan,$effect,$refundHash);
$ok($refund['choice']==='REFUND','refund canonical registry distinguished');
$ok($refund['amount_cents']===2000,'refund total equals signed bank amount');
$ok(count($refundDb->exits)===2 && count($refundDb->edges)===2,'refund exits and provenance N:F1');
$ok($writer->persist($refundDb,$refundPlan,$effect,$refundHash)['evidence_hash']===$refund['evidence_hash'],'refund idempotent replay');
$ok($refundDb->writes===4,'refund replay no additional money');
$bad=$creditPlan;$bad['amount_cents']=2001;
$reject(fn()=>$writer->persist($creditDb,$bad,$effect,$creditHash),'tampered plan digest');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$db->credits[$effect]['SOURCE_TYPE']='PROMOTIONAL';
$reject(fn()=>$writer->persist($db,$p,$effect,$h),'cannot create credit from a different source');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$db->reservations[0]['PAYER_PARTY_KEY']='verified-receipt-'.str_repeat('f',64);
$reject(fn()=>$writer->persist($db,$p,$effect,$h),'cannot spend foreign owner reservation');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$db->originals[$source1]['PAYMENT_STATUS']='PENDING';
$reject(fn()=>$writer->persist($db,$p,$effect,$h),'unconfirmed CHARGE excluded');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$db->reversals[$source1]=[['UUID_MOVEMENT'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']];
$reject(fn()=>$writer->persist($db,$p,$effect,$h),'reversed original cash rejected');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$db->edges[]=['UUID_MOVEMENT'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'UUID_SOURCE_MOVEMENT'=>$source1,'RELATION_TYPE'=>'CONSUMES','ORDRE'=>1,'IMPORT'=>'1.00'];
$reject(fn()=>$writer->persist($db,$p,$effect,$h),'previous source consumption rejected');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$p['invoices'][1]['lots'][0]['uuid_movement']=$source1;$p['invoices'][1]['lots'][0]['uuid_payment']=$payment1;
$reject(fn()=>$writer->persist($db,$p,$effect,D::digest($p)),'same root cannot finance two F1s');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$writer->persist($db,$p,$effect,$h);
$db->edges[0]['UUID_SOURCE_MOVEMENT']=$source2;
$reject(fn()=>$writer->verify($db,$p,$effect,$h),'tampered stored provenance denied');
[$db,$p,$h]=$fixture('REFUND');$writer->persist($db,$p,$effect,$h);
$db->allocations[$effect][1]['IMPORT_ASSIGNAT']='7.01';
$reject(fn()=>$writer->verify($db,$p,$effect,$h),'refund allocation cannot drift');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$writer->persist($db,$p,$effect,$h);
$foreign='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';$db->exits[$foreign]=['UUID_MOVEMENT'=>$foreign,
    'IDEMPOTENCY_KEY'=>'FOREIGN','MOVEMENT_TYPE'=>'CREDIT_CREATE','UUID_CREDIT'=>$effect];
$reject(fn()=>$writer->verify($db,$p,$effect,$h),'extra foreign fund exit refused');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$first=$p['invoices'][0];
$partial='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';$db->exits[$partial]=['UUID_MOVEMENT'=>$partial,
    'IDEMPOTENCY_KEY'=>'UC090|FAMILY|CREDIT|'.hash('sha256',$case.'|'.$f1)];
$reject(fn()=>$writer->persist($db,$p,$effect,$h),'partial prior case cannot be completed blindly');
[$db,$p,$h]=$fixture('CREDIT_BALANCE');$writer->persist($db,$p,$effect,$h);
$db->edges[]=['UUID_MOVEMENT'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'UUID_SOURCE_MOVEMENT'=>$source1,'RELATION_TYPE'=>'CONSUMES','ORDRE'=>1,'IMPORT'=>'1.00'];
$reject(fn()=>$writer->verify($db,$p,$effect,$h),
    'second consumer on a reserved original lot is forbidden');
echo "$n PASS / 0 FAIL\n";
