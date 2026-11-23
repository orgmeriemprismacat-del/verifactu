<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\ManualIndependentPendingPaymentScope;
use Prisma\Sif\Exception\SifException;

/**
 * Pure no-database PDO doubles. No SIF connection, invoice or CHARGE.
 * Verifies the fail-closed cross-route check before PaymentService.
 */
final class ManualIndependentBypassFakeStatement extends \PDOStatement
{
    private array $current=[];
    public function __construct(private ManualIndependentBypassFakeDb $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        if (!str_contains($this->sql,'FROM factura WHERE UUID_FACTURA=? FOR UPDATE')) {
            throw new \RuntimeException('Unexpected SIF SQL in pure bypass test');
        }
        $this->db->lockedInvoiceQueries++;
        $key=(string)($params[0]??'');
        $this->current=$this->db->invoices[$key]??[];
        return true;
    }
    public function fetch(
        int $mode=\PDO::FETCH_DEFAULT,
        int $cursorOrientation=\PDO::FETCH_ORI_NEXT,
        int $cursorOffset=0
    ):mixed {
        if ($mode!==\PDO::FETCH_ASSOC)throw new \RuntimeException('Unexpected fetch mode');
        return $this->current===[]?false:$this->current;
    }
}
final class ManualIndependentBypassFakeDb extends \PDO
{
    public int $lockedInvoiceQueries=0;
    public function __construct(public array $invoices){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):\PDOStatement|false
    {
        return new ManualIndependentBypassFakeStatement($this,$query);
    }
}

function assertBypass(bool $value,string $label):void {
    if(!$value)throw new \RuntimeException('FAILED '.$label);
}
function deniedBypass(callable $fn,string $label):void {
    try {$fn();}catch(SifException $e){
        assertBypass($e->getCode()===409,$label.' conflict');return;
    }
    throw new \RuntimeException('FAILED no reject: '.$label);
}

$uuid='22222222-2222-4222-8222-222222222222';
$invoice=[
    'SOURCE_CHANNEL'=>'INTRANET',
    'IDEMPOTENCY_KEY'=>'INTRANET|INDEPENDENT|11111111-1111-4111-8111-111111111111',
    'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','EMESA_ABANS_COBRAMENT'=>1,
];
$db=new ManualIndependentBypassFakeDb([$uuid=>$invoice]);
$payload=[
    'source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
    'movement_type'=>'CHARGE',
    'allocations'=>[[
        'uuid_factura'=>$uuid,'amount'=>'80.00','allocation_type'=>'INVOICE_PAYMENT',
    ]],
];
$guard=new ManualIndependentPendingPaymentScope();
deniedBypass(static fn()=> $guard->assertNoBypass($db,$payload,false,false),
    'ordinary pilot OFF cannot create independent CHARGE');
deniedBypass(static fn()=> $guard->assertNoBypass($db,$payload,true,false),
    'manual invoice scope must be separately authorized');
$guard->assertNoBypass($db,$payload,true,true);
$other=$payload;
$other['source_channel']='SIF_API';
deniedBypass(static fn()=> $guard->assertNoBypass($db,$other,true,true),
    'signed SIF_API source cannot bypass manual F1 restriction');
$other=$payload;
$other['source_channel']='ADMIN_TOOL';
deniedBypass(static fn()=> $guard->assertNoBypass($db,$other,true,true),
    'signed ADMIN_TOOL source cannot bypass manual F1 restriction');
$other=$payload;
$other['method']='MANUAL';
deniedBypass(static fn()=> $guard->assertNoBypass($db,$other,true,true),
    'generic MANUAL method cannot masquerade as reviewed transfer');
assertBypass($db->lockedInvoiceQueries===6,
    'every internal transfer attempt locks the target invoice');

// The generic PaymentPayloadValidator accepts an associative array here.
// Do not let a JSON object with named allocation keys bypass the SIF fence.
$associative=$payload;
$associative['allocations']=['forged'=>$payload['allocations'][0]];
deniedBypass(static fn()=> $guard->assertNoBypass($db,$associative,false,false),
    'associative allocations cannot bypass disabled manual pilot');
deniedBypass(static fn()=> $guard->assertNoBypass($db,$associative,true,true),
    'associative allocations cannot borrow approved manual status');
assertBypass($db->lockedInvoiceQueries===8,
    'associative allocations still lock original independent F1');

$two=$payload;
$two['allocations'][]=[
    'uuid_factura'=>'33333333-3333-4333-8333-333333333333',
    'amount'=>'20.00','allocation_type'=>'INVOICE_PAYMENT',
];
deniedBypass(static fn()=> $guard->assertNoBypass($db,$two,true,true),
    'multi-invoice transfer cannot borrow independent authorization');
$wrong=$invoice;$wrong['EMESA_ABANS_COBRAMENT']=0;
$db->invoices[$uuid]=$wrong;
deniedBypass(static fn()=> $guard->assertNoBypass($db,$payload,true,true),
    'manual F1 with no prepayment status cannot enter pending settlement');
$db->invoices[$uuid]=[
    'SOURCE_CHANNEL'=>'REDSYS','IDEMPOTENCY_KEY'=>'REDSYS|TEST',
    'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','EMESA_ABANS_COBRAMENT'=>0,
];
$guard->assertNoBypass($db,$payload,false,false);
assertBypass($db->lockedInvoiceQueries>=11,'ordinary foreign source remains scoped elsewhere');

echo "Manual independent cross-route bypass guards: PASS\n";
