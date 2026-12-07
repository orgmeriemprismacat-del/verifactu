<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyPayerLotReservationJournal;

final class ReservationStmt extends PDOStatement
{
    private array $results=[];
    private int $affected=0;
    public function __construct(private ReservationPdo $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        $params??=[];
        $this->affected=0;
        if(str_starts_with($this->sql,'INSERT INTO uc090_family_payer_lot_reservation')){
            $keys=['UUID_MOVEMENT','REQUEST_ID','APPROVAL_ID','ALLOCATION_HASH','LINE_REF',
                'PAYER_PARTY_KEY','RETURN_CENTS','RESERVATION_HASH'];
            $row=array_combine($keys,$params);
            if(!is_array($row)||isset($this->db->lotRows[$row['UUID_MOVEMENT']]))return false;
            $this->db->lotRows[$row['UUID_MOVEMENT']]=$row;
            $this->affected=1;
            return true;
        }
        if(str_contains($this->sql,'FROM uc090_family_payer_lot_reservation')){
            $this->results=array_values(array_filter($this->db->lotRows,
                static fn(array $r):bool=>$r['REQUEST_ID']===$params[0]));
            usort($this->results,static fn($a,$b)=>strcmp($a['UUID_MOVEMENT'],$b['UUID_MOVEMENT']));
            return true;
        }
        throw new RuntimeException('unexpected SQL');
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->results;}
    public function rowCount():int{return $this->affected;}
}
final class ReservationPdo extends PDO
{
    public array $lotRows=[];
    public function __construct(){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return new ReservationStmt($this,$query);
    }
}
$n=0;
$ok=static function(bool $condition,string $label)use(&$n):void {
    if(!$condition)throw new RuntimeException('UC090 lot reservation '.$label);
    ++$n;
};
$deny=static function(Closure $run,string $label)use($ok):void {
    try{$run();}catch(DomainException|RuntimeException|InvalidArgumentException $e){
        $ok(true,$label);return;
    }
    throw new RuntimeException('UC090 reservation expected reject '.$label);
};
$u1='11111111-1111-4111-8111-111111111111';
$u2='22222222-2222-4222-8222-222222222222';
$p1='verified-receipt-'.str_repeat('a',64);
$p2='verified-receipt-'.str_repeat('b',64);
$hash=str_repeat('c',64);
$intake=['request_id'=>'33333333-3333-4333-8333-333333333333'];
$plan=['status'=>'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED',
    'case_id'=>'UC090-CASE-12345','allocation_fingerprint'=>$hash,
    'payer_consent_verified'=>false,'financial_effect_authorized'=>false,
    'selected_fund_lots'=>[
        ['uuid_movement'=>$u2,'line_ref'=>'F1:101','payer_party_key'=>$p2,'return_cents'=>700],
        ['uuid_movement'=>$u1,'line_ref'=>'F1:101','payer_party_key'=>$p1,'return_cents'=>1300],
    ],
];
$db=new ReservationPdo();
$j=new LateDiscountFamilyPayerLotReservationJournal();
$j->reserve($db,$intake,$plan['case_id'],$plan);
$ok(count($db->lotRows)===2,'persists both original movements');
$j->verify($db,$intake,$plan['case_id'],$plan);
$ok(true,'verifies frozen allocation');
$clone=$intake;$clone['request_id']='44444444-4444-4444-8444-444444444444';
$clonePlan=$plan;$clonePlan['case_id']='UC090-CASE-OTHER';
$deny(fn()=>$j->reserve($db,$clone,$clonePlan['case_id'],$clonePlan),
    'different case cannot reserve the same movement');
$ok(count($db->lotRows)===2,'rejected duplicate does not add rows');
$deny(fn()=>$j->reserve($db,$intake,$plan['case_id'],$plan),
    'capture retry must use status and not duplicate insert');
$bad=$plan;$bad['selected_fund_lots'][0]['return_cents']=701;
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$bad),
    'changed returned amount rejected');
$bad=$plan;$bad['selected_fund_lots'][0]['payer_party_key']=$p1;
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$bad),
    'changed payer rejected');
$bad=$plan;$bad['selected_fund_lots'][]=$bad['selected_fund_lots'][0];
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$bad),
    'repeated movement rejected');
$bad=$plan;$bad['payer_consent_verified']=true;
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$bad),
    'cannot claim consent during cash lot reservation');
$bad=$plan;$bad['selected_fund_lots'][0]['return_cents']=700.0;
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$bad),
    'no floating point cents');
$bad=$plan;$bad['selected_fund_lots']=[];
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$bad),
    'empty allocation is not reservable');
$backup=$db->lotRows[$u1]['RESERVATION_HASH'];
$db->lotRows[$u1]['RESERVATION_HASH']=str_repeat('f',64);
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$plan),
    'tampered reservation hash rejected');
$db->lotRows[$u1]['RESERVATION_HASH']=$backup;
unset($db->lotRows[$u1]);
$deny(fn()=>$j->verify($db,$intake,$plan['case_id'],$plan),
    'missing partial reservation rejected');
echo "$n PASS / 0 FAIL\n";
