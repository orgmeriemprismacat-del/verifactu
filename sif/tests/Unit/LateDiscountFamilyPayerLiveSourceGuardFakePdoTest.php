<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountVerifiedReceiptPayerReader
    {
        public static bool $valid=true;
        public function inspect(\PDO $db,string $payment,int $idInsc):array {
            return [
                'status'=>'RECEIPT_PAYER_PROVIDER_OR_ACCOUNTING_VERIFIED',
                'bank_payer_verified'=>self::$valid,
                'payer_party_key'=>self::$valid
                    ?'verified-receipt-'.str_repeat('a',64)
                    :'verified-receipt-'.str_repeat('b',64),
                'payer_consent_verified'=>false
            ];
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyData.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyPayerLiveSourceGuard.php';
}

namespace {
    use Prisma\Sif\Service\LateDiscountFamilyPayerLiveSourceGuard as Guard;
    use Prisma\Sif\Service\LateDiscountVerifiedReceiptPayerReader as Reader;

    final class LiveStatement extends \PDOStatement
    {
        private array $results=[];
        public function __construct(private LivePdo $db,private string $sql){}
        public function execute(?array $args=null):bool{
            $args??=[];
            if(str_contains($this->sql,'FROM enrollment_fund_movement m JOIN payment_transaction p')){
                $this->results=[$this->db->movement];return true;
            }
            if(str_contains($this->sql,"MOVEMENT_TYPE='REVERSAL'")){
                $this->results=$this->db->reversals;return true;
            }
            if(str_contains($this->sql,'FROM enrollment_fund_movement_provenance p')){
                $this->results=$this->db->consumptions;return true;
            }
            throw new \RuntimeException('Unexpected UC090 live SQL '.$this->sql);
        }
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{
            return $this->results;
        }
    }
    final class LivePdo extends \PDO
    {
        public bool $transaction=true;
        public array $movement=[];
        public array $reversals=[];
        public array $consumptions=[];
        public function __construct(){}
        public function inTransaction():bool{return $this->transaction;}
        public function prepare(string $sql,array $options=[]):\PDOStatement|false{
            return new LiveStatement($this,$sql);
        }
    }
    $p='verified-receipt-'.str_repeat('a',64);
    $invoice='11111111-1111-4111-8111-111111111111';
    $movement='22222222-2222-4222-8222-222222222222';
    $payment='33333333-3333-4333-8333-333333333333';
    $slice=['status'=>'FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED',
        'payer_party_key'=>$p,'candidate_cents'=>1300,
        'financial_effect_authorized'=>false,'payer_consent_verified'=>false,
        'selected_fund_lots'=>[[
            'uuid_movement'=>$movement,'line_ref'=>$invoice.':101',
            'return_cents'=>1300
        ]]
    ];
    $db=new LivePdo();
    $db->movement=[
        'UUID_MOVEMENT'=>$movement,'UUID_PAYMENT'=>$payment,
        'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>101,
        'ID_INSC_DESTI'=>71,'ID_INSC_ORIGEN'=>null,
        'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'100.00',
        'CURRENCY'=>'EUR','PAYMENT_TYPE'=>'CHARGE','PAYMENT_STATUS'=>'CONFIRMED'
    ];
    $guard=new Guard();
    $n=0;
    $ok=static function(bool $pass,string $case)use(&$n):void{
        if(!$pass)throw new \RuntimeException('UC090 live payer '.$case);
        ++$n;
    };
    $deny=static function(\Closure $run,string $case)use($ok):void{
        try{$run();}catch(\DomainException|\LogicException){$ok(true,$case);return;}
        throw new \RuntimeException('Expected UC090 denial '.$case);
    };
    $guard->assert($db,71,$slice);
    $ok(true,'original confirmed and owner matches');
    $proof=$guard->inspect($db,71,$slice);
    $ok($proof['status']==='FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED','read-only locked certificate status');
    $ok(count($proof['original_lots'])===1,'only one original receipt lot');
    $ok($proof['original_lots'][0]['uuid_payment']===$payment,'real confirmed receipt UUID frozen');
    $ok($proof['original_lots'][0]['return_cents']===1300,'exact cents retained');
    $ok($proof['financial_effect_authorized']===false && $proof['settlement_ready']===false,
        'certificate cannot execute money');
    $ok(preg_match('/^[a-f0-9]{64}$/D',$proof['source_scope_fingerprint'])===1,
        'deterministic source fingerprint present');
    $bad=$slice;$bad['candidate_cents']=1400;
    $deny(fn()=>$guard->assert($db,71,$bad),'sum changed');
    $bad=$slice;$bad['selected_fund_lots'][]=$bad['selected_fund_lots'][0];
    $deny(fn()=>$guard->assert($db,71,$bad),'duplicate lot');
    $bad=$slice;$bad['selected_fund_lots'][0]['return_cents']=1300.0;
    $deny(fn()=>$guard->assert($db,71,$bad),'float rejected');
    $bad=$slice;$bad['selected_fund_lots'][0]['line_ref']=$invoice.':102';
    $deny(fn()=>$guard->assert($db,71,$bad),'changed invoice line');
    $bad=$slice;$bad['payer_party_key']='verified-receipt-'.str_repeat('b',64);
    $deny(fn()=>$guard->assert($db,71,$bad),'other owner');
    $db->reversals=[['UUID_MOVEMENT'=>'44444444-4444-4444-8444-444444444444']];
    $deny(fn()=>$guard->assert($db,71,$slice),'reversed lot');
    $db->reversals=[];
    $db->consumptions=[['UUID_MOVEMENT'=>'55555555-5555-4555-8555-555555555555','IMPORT'=>'10.00']];
    $deny(fn()=>$guard->assert($db,71,$slice),'spent lot');
    $db->consumptions=[];
    Reader::$valid=false;
    $deny(fn()=>$guard->assert($db,71,$slice),'independent owner revoked');
    Reader::$valid=true;
    $db->movement['PAYMENT_STATUS']='REVIEW';
    $deny(fn()=>$guard->assert($db,71,$slice),'not confirmed');
    $db->movement['PAYMENT_STATUS']='CONFIRMED';
    $db->movement['CURRENCY']='USD';
    $deny(fn()=>$guard->assert($db,71,$slice),'not EUR');
    $db->movement['CURRENCY']='EUR';
    $db->movement['ID_INSC_DESTI']=72;
    $deny(fn()=>$guard->assert($db,71,$slice),'other enrollment');
    $db->movement['ID_INSC_DESTI']=71;
    $db->movement['IMPORT']='10.00';
    $deny(fn()=>$guard->assert($db,71,$slice),'insufficient original cash');
    $db->movement['IMPORT']='100.00';
    $db->transaction=false;
    $deny(fn()=>$guard->assert($db,71,$slice),'no transaction');
    echo "$n PASS / 0 FAIL\n";
}
