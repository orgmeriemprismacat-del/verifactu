<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountFundLineageReader.php';

use Prisma\Sif\Service\LateDiscountFundLineageReader;

final class Uc090LineagePdo extends PDO {
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $fixtures = [];
    public array $sql = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        $this->sql[] = $query;
        if ($this->failPrepare) return false;
        return new Uc090LineageStatement($this,$query);
    }
}
final class Uc090LineageStatement extends PDOStatement {
    private string $kind;
    private array $params = [];
    public function __construct(private Uc090LineagePdo $db,string $query) {
        $this->kind = match(true) {
            str_contains($query,'WHERE ID_INSC_ORIGEN = ? OR ID_INSC_DESTI = ?') => 'fund',
            str_contains($query,'WHERE REVERSES_UUID_MOVEMENT IN') => 'reversal',
            str_contains($query,'FROM payment_transaction WHERE UUID_PAYMENT = ?') => 'payment',
            default => throw new RuntimeException('Unexpected SQL: '.$query),
        };
    }
    public function execute(?array $params=null): bool {
        if ($this->db->failExecute) return false;
        if (!is_array($params)) throw new RuntimeException('Unbound SQL');
        $this->params=$params;
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array|false {
        if ($this->kind === 'payment') return $this->db->fixtures['payment'][$this->params[0]] ?? [];
        return $this->db->fixtures[$this->kind] ?? [];
    }
}
$invoice='aaaaaaaa-1111-4222-8333-123456789012';
$charge='bbbbbbbb-1111-4222-8333-123456789012';
$refund='cccccccc-1111-4222-8333-123456789012';
$external='dddddddd-1111-4222-8333-123456789012';
$exit='eeeeeeee-1111-4222-8333-123456789012';
$credit='ffffffff-1111-4222-8333-123456789012';
$transfer='12345678-1111-4222-8333-123456789012';
$reverse='87654321-1111-4222-8333-123456789012';
$make = static fn(string $uuid,string $kind,?string $payment,?int $origin,?int $dest,string $amount):array=>[
    'ID'=>1,'UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>$kind,'UUID_PAYMENT'=>$payment,
    'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>11,'ID_INSC_ORIGEN'=>$origin,
    'ID_INSC_DESTI'=>$dest,'REVERSES_UUID_MOVEMENT'=>null,
    'IMPORT'=>$amount,'CURRENCY'=>'EUR',
];
$base=[
    'fund'=>[
        $make($external,'EXTERNAL_ALLOCATION',$charge,null,101,'100.00'),
        $make($exit,'REFUND_EXIT',$refund,101,null,'20.00'),
        $make($credit,'CREDIT_CREATE',null,101,null,'10.00'),
        $make($transfer,'INTERNAL_TRANSFER',null,102,101,'5.00'),
    ],
    'reversal'=>[],
    'payment'=>[
        $charge=>[['UUID_PAYMENT'=>$charge,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'100.00','IDPAG'=>500]],
        $refund=>[['UUID_PAYMENT'=>$refund,'TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED','IMPORT'=>'20.00','IDPAG'=>500]],
    ],
];
$db=new Uc090LineagePdo();$db->fixtures=$base;$reader=new LateDiscountFundLineageReader();
$n=0;
$check=static function(bool $good,string $name)use(&$n):void {
    if(!$good)throw new RuntimeException('FAIL: '.$name);
    ++$n;
};
$reject=static function(callable $callback,string $name)use($check):void {
    try {$callback();}
    catch(DomainException|InvalidArgumentException|LogicException|RuntimeException){$check(true,$name);return;}
    $check(false,$name);
};
$result=$reader->inspect($db,101);
$check($result['external_allocated_cents']===10000,'exact external allocation');
$check($result['refund_exit_recorded_cents']===2000,'confirmed refund exit recorded');
$check($result['credit_created_cents']===1000,'credit created recorded');
$check($result['net_internal_transfer_cents']===500,'transfer cannot be external');
$check($result['movement_count']===4,'four original entries');
$check($result['payment_count']===2,'two payment transactions');
$check($result['snapshot_fingerprint']=== $reader->inspect($db,101)['snapshot_fingerprint'],'stable snapshot');
$check($result['reconciliation_complete']===false,'not yet reconciled');
$check($result['bank_refund_verified']===false,'not bank proof');
$check($result['payer_party_key']===null,'cannot infer payer');
$check($result['available_surplus_cents']===null,'not entitlement');
$check($result['financial_effect_authorized']===false,'money forbidden');
$check(count($db->sql)>5,'SQL queries executed');
$check(count(array_filter($db->sql,static fn($s)=>str_contains($s,'FOR UPDATE')))===count($db->sql),'all locks required');
$check(count(array_filter($db->sql,static fn($s)=>str_contains($s,'LIMIT 2 FOR UPDATE')))>=4,'bounded unique payments');
$db->fixtures=$base;
$db->fixtures['fund']=[$base['fund'][0]];
$db->fixtures['reversal']=[['UUID_MOVEMENT'=>$reverse,'REVERSES_UUID_MOVEMENT'=>$external,
    'MOVEMENT_TYPE'=>'REVERSAL','IMPORT'=>'100.00','CURRENCY'=>'EUR']];
$check($reader->inspect($db,101)['external_allocated_cents']===0,'reversed charge not counted');
$db->fixtures['reversal'][]=$db->fixtures['reversal'][0];
$reject(static fn()=> $reader->inspect($db,101),'duplicate reversal fails closed');
$db->fixtures['reversal'][1]['UUID_MOVEMENT']='77777777-1111-4222-8333-123456789012';
$reject(static fn()=> $reader->inspect($db,101),'second independent reversal rejected');
$db->fixtures=$base;
$db->fixtures['fund'][]=$base['fund'][0];
$reject(static fn()=> $reader->inspect($db,101),'duplicate movement rejected');
$db->fixtures=$base;
$db->fixtures['fund'][0]['ID_INSC_DESTI']=102;
$reject(static fn()=> $reader->inspect($db,101),'source/destination mismatch');
$db->fixtures=$base;
$db->fixtures['fund'][0]['IMPORT']='100.001';
$reject(static fn()=> $reader->inspect($db,101),'invalid decimal precision');
$db->fixtures=$base;
$db->fixtures['fund'][0]['CURRENCY']='USD';
$reject(static fn()=> $reader->inspect($db,101),'wrong currency');
$db->fixtures=$base;
$db->fixtures['payment'][$charge][0]['ESTAT']='PENDING';
$reject(static fn()=> $reader->inspect($db,101),'unconfirmed charge rejected');
$db->fixtures=$base;
$db->fixtures['payment'][$charge][0]['TIPUS_MOVIMENT']='REFUND';
$reject(static fn()=> $reader->inspect($db,101),'wrong type for external rejected');
$db->fixtures=$base;
$db->fixtures['payment'][$refund][0]['TIPUS_MOVIMENT']='CHARGE';
$reject(static fn()=> $reader->inspect($db,101),'wrong type for refund exit rejected');
$db->fixtures=$base;
$db->fixtures['payment'][$charge]=[];
$reject(static fn()=> $reader->inspect($db,101),'missing payment rejected');
$db->fixtures=$base;
$db->fixtures['fund']=array_fill(0,201,$base['fund'][0]);
$reject(static fn()=> $reader->inspect($db,101),'row bound enforced');
$db->fixtures=$base;
$db->failPrepare=true;
$reject(static fn()=> $reader->inspect($db,101),'prepare failure rejects');
$db->failPrepare=false;
$db->failExecute=true;
$reject(static fn()=> $reader->inspect($db,101),'execute failure rejects');
$db->failExecute=false;
$db->active=false;
$reject(static fn()=> $reader->inspect($db,101),'requires transaction');
$db->active=true;
$reject(static fn()=> $reader->inspect($db,0),'requires valid ID_INSC');
$db->fixtures=$base;
$db->fixtures['fund'][]=$make('55555555-1111-4222-8333-123456789012','EXTERNAL_ALLOCATION',$charge,null,101,'5.00');
$reject(static fn()=> $reader->inspect($db,101),'two allocations on same charge exceed original amount');
$db->fixtures=$base;
$db->fixtures['fund'][1]['IMPORT']='21.00';
$reject(static fn()=> $reader->inspect($db,101),'refund exit exceeds confirmed refund amount');
$db->fixtures=$base;
$db->fixtures=['fund'=>[],'reversal'=>[],'payment'=>[]];
$empty=$reader->inspect($db,101);
$check($empty['external_allocated_cents']===0,'empty history is zero evidence');
$check($empty['available_surplus_cents']===null,'empty is not entitlement');
echo "UC090 fund lineage: {$n} PASS / 0 FAIL\n";
