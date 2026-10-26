<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountPaymentScopeReader.php';

use Prisma\Sif\Service\LateDiscountPaymentScopeReader;

final class PaymentScopeFakeDb extends PDO {
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $fixtures = [];
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        $this->queries[] = $query;
        if($this->failPrepare) return false;
        return new PaymentScopeFakeStatement($this,$query);
    }
}
final class PaymentScopeFakeStatement extends PDOStatement {
    private string $kind;
    public function __construct(private PaymentScopeFakeDb $db,string $sql){
        $this->kind = match(true){
            str_contains($sql,'FROM payment_transaction WHERE UUID_PAYMENT') => 'payment',
            str_contains($sql,'FROM payment_allocation WHERE UUID_PAYMENT') => 'invoice',
            str_contains($sql,'FROM enrollment_fund_movement WHERE UUID_PAYMENT') => 'fund',
            str_contains($sql,'FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT') => 'reversal',
            default => throw new RuntimeException('Unexpected SQL '.$sql)
        };
    }
    public function execute(?array $params=null): bool {return !$this->db->failExecute && is_array($params);}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array|false {return $this->db->fixtures[$this->kind] ?? [];}
}

$uuid='aaaaaaaa-1111-4222-8333-123456789012';
$invoice='bbbbbbbb-1111-4222-8333-123456789012';
$move='cccccccc-1111-4222-8333-123456789012';
$second='dddddddd-1111-4222-8333-123456789012';
$reverse='eeeeeeee-1111-4222-8333-123456789012';
$original=[
    'payment'=>[['UUID_PAYMENT'=>$uuid,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'100.00','IDPAG'=>441]],
    'invoice'=>[['ID'=>1,'UUID_PAYMENT'=>$uuid,'UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'100.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']],
    'fund'=>[
        ['ID'=>1,'UUID_MOVEMENT'=>$move,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$uuid,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>31,'ID_INSC_DESTI'=>10,'IMPORT'=>'60.00','CURRENCY'=>'EUR'],
        ['ID'=>2,'UUID_MOVEMENT'=>$second,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$uuid,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>32,'ID_INSC_DESTI'=>11,'IMPORT'=>'40.00','CURRENCY'=>'EUR'],
    ],
    'reversal'=>[],
];
$db=new PaymentScopeFakeDb();$db->fixtures=$original;$reader=new LateDiscountPaymentScopeReader();
$n=0;
$ok=static function(bool $good,string $label)use(&$n):void{if(!$good)throw new RuntimeException('FAIL '.$label);$n++;};
$bad=static function(callable $call,string $label)use($ok):void{
 try{$call();}catch(DomainException|InvalidArgumentException|LogicException|RuntimeException){$ok(true,$label);return;}
 $ok(false,$label);
};
$a=$reader->inspect($db,$uuid);
$ok($a['confirmed_charge_cents']===10000,'confirmed cents');
$ok($a['idpag']===441,'original idpag');
$ok($a['invoice_allocated_cents']===10000,'invoice sum');
$ok($a['enrollment_attributed_cents']===10000,'group sum');
$ok($a['by_enrollment_recorded'][10]===6000,'first enrollment');
$ok($a['by_enrollment_recorded'][11]===4000,'second enrollment');
$ok($a['has_attribution_gaps']===false,'complete bookkeeping only');
$ok($a['status']==='REVIEW_REQUIRED','never approves');
$ok($a['payer_party_key']===null&&$a['available_surplus_cents']===null,'not payer proof');
$ok($a['financial_effect_authorized']===false&&$a['bank_refund_verified']===false,'never payout');
$ok(strlen($a['snapshot_fingerprint'])===64,'fingerprint');
$ok($reader->inspect($db,$uuid)['snapshot_fingerprint']===$a['snapshot_fingerprint'],'deterministic');
$ok(count($db->queries)===8,'four queries twice');
$ok(count(array_filter($db->queries,fn($s)=>str_contains($s,'FOR UPDATE')))==8,'locked');

$db->fixtures=$original;$db->fixtures['invoice'][]=$original['invoice'][0];
$bad(fn()=> $reader->inspect($db,$uuid),'over-invoiced charge');
$db->fixtures=$original;$db->fixtures['fund'][]=$original['fund'][0];
$bad(fn()=> $reader->inspect($db,$uuid),'duplicate movement');
$db->fixtures=$original;$db->fixtures['fund'][0]['IMPORT']='90.00';
$bad(fn()=> $reader->inspect($db,$uuid),'group over-allocated');
$db->fixtures=$original;$db->fixtures['invoice'][0]['IMPORT_ASSIGNAT']='80.00';
$bad(fn()=> $reader->inspect($db,$uuid),'invoice-linked funds exceed assigned amount');
$db->fixtures=$original;$db->fixtures['fund'][0]['UUID_FACTURA']='ffffffff-1111-4222-8333-123456789012';
$bad(fn()=> $reader->inspect($db,$uuid),'wrong invoice');
$db->fixtures=$original;$db->fixtures['fund'][0]['MOVEMENT_TYPE']='REFUND_EXIT';
$bad(fn()=> $reader->inspect($db,$uuid),'refund on charge rejected');
$db->fixtures=$original;$db->fixtures['fund'][0]['IMPORT']='60.001';
$bad(fn()=> $reader->inspect($db,$uuid),'fractional cents');
$db->fixtures=$original;$db->fixtures['payment'][0]['TIPUS_MOVIMENT']='REFUND';
$bad(fn()=> $reader->inspect($db,$uuid),'refund not charge');
$db->fixtures=$original;$db->fixtures['payment'][0]['ESTAT']='PENDING';
$bad(fn()=> $reader->inspect($db,$uuid),'pending charge');
$db->fixtures=$original;$db->fixtures['payment']=[];
$bad(fn()=> $reader->inspect($db,$uuid),'missing payment');
$db->fixtures=$original;$db->fixtures['fund']=array_fill(0,201,$original['fund'][0]);
$bad(fn()=> $reader->inspect($db,$uuid),'bounded');
$db->fixtures=$original;$db->fixtures['reversal']=[['UUID_MOVEMENT'=>$reverse,'REVERSES_UUID_MOVEMENT'=>$move,'MOVEMENT_TYPE'=>'REVERSAL','IMPORT'=>'60.00','CURRENCY'=>'EUR']];
$rev=$reader->inspect($db,$uuid);
$ok($rev['reversal_count']===1&&$rev['has_attribution_gaps']===true,'cross-enrollment reversal detected');
$db->fixtures['reversal'][]=$db->fixtures['reversal'][0];
$bad(fn()=> $reader->inspect($db,$uuid),'duplicate reversal rejected');
$db->fixtures=$original;$db->fixtures['fund'][0]['ID_FACTURA_LINIA']=null;
$ok($reader->inspect($db,$uuid)['has_attribution_gaps']===true,'historical missing line flagged');
$db->fixtures=$original;
$ok($reader->inspect($db,$uuid)['has_unreviewed_allocation_type']===false,'ordinary invoice allocation type recognized');
$db->fixtures=$original;$db->fixtures['invoice'][0]['TIPUS_ASSIGNACIO']='INSTALLMENT_PAYMENT';
$ok($reader->inspect($db,$uuid)['has_attribution_gaps']===false,'known installment allocation remains evidence');
$db->fixtures=$original;$db->fixtures['invoice'][0]['TIPUS_ASSIGNACIO']='CUSTOM_ACCOUNTING';
$review=$reader->inspect($db,$uuid);
$ok($review['has_unreviewed_allocation_type']===true&&$review['has_attribution_gaps']===true,'unknown allocation type requires review');
$ok($review['allocation_types_observed']===['CUSTOM_ACCOUNTING'],'unknown kind retained for reconciliation');
$db->fixtures=$original;$db->fixtures['invoice'][0]['TIPUS_ASSIGNACIO']='';
$bad(fn()=> $reader->inspect($db,$uuid),'empty allocation type rejected');
$db->fixtures=$original;$db->fixtures['invoice'][0]['TIPUS_ASSIGNACIO']='REFUND EXIT';
$bad(fn()=> $reader->inspect($db,$uuid),'allocation type with whitespace rejected');
$db->fixtures=$original;$db->fixtures['invoice'][0]['TIPUS_ASSIGNACIO']=42;
$bad(fn()=> $reader->inspect($db,$uuid),'non-string allocation type rejected');
$db->fixtures=$original;$db->failPrepare=true;
$bad(fn()=> $reader->inspect($db,$uuid),'PDO prepare false');
$db->failPrepare=false;$db->failExecute=true;
$bad(fn()=> $reader->inspect($db,$uuid),'PDO execute false');
$db->failExecute=false;$db->active=false;
$bad(fn()=> $reader->inspect($db,$uuid),'transaction required');
$db->active=true;$bad(fn()=> $reader->inspect($db,'invalid'),'invalid payment uuid');
$db->fixtures=$original;$db->fixtures['fund']=[];
$ok($reader->inspect($db,$uuid)['has_attribution_gaps']===true,'missing attribution flagged');
echo "UC090 global payment scope: {$n} PASS / 0 FAIL\n";
