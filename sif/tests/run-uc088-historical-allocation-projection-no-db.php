<?php
declare(strict_types=1);

/**
 * UC088 invoice-level payment allocations only project to a commercial line
 * when the complete verified invoice has EXACTLY ONE linked UUID_LINE.
 * No DB, no bank, no accounting records modified.
 */
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientHistoricalAllocationProjection as Projection;

$invoiceA='11111111-1111-4111-8111-111111111111';
$invoiceB='22222222-2222-4222-8222-222222222222';
$lineA='33333333-3333-4333-8333-333333333333';
$lineB='44444444-4444-4444-8444-444444444444';
$paymentA='55555555-5555-4555-8555-555555555555';
$paymentB='66666666-6666-4666-8666-666666666666';
$links=[
 ['uuid_factura'=>$invoiceA,'uuid_line'=>$lineA,'linked_amount'=>'0.50'],
 ['uuid_factura'=>$invoiceB,'uuid_line'=>$lineB,'linked_amount'=>'0.80'],
];
$allocations=[
 ['uuid_payment'=>$paymentB,'uuid_factura'=>$invoiceA,'amount'=>'0.30'],
 ['uuid_payment'=>$paymentA,'uuid_factura'=>$invoiceA,'amount'=>'0.20'],
 ['uuid_payment'=>$paymentA,'uuid_factura'=>$invoiceB,'amount'=>'0.25'],
];
$n=0;
$ok=static function(bool $pass,string $why) use (&$n): void {
 if(!$pass) throw new RuntimeException('UC088 projection fail: '.$why);
 ++$n;
};
$deny=static function(array $links,array $alloc,string $why) use($ok): void {
 try {Projection::expand($links,$alloc);}
 catch(SifException $error){$ok(in_array($error->getCode(),[409,422],true),$why);return;}
 throw new RuntimeException('UC088 projection unexpectedly accepted '.$why);
};
$result=Projection::expand($links,$allocations);
$ok(count($result)===3,'three exact invoice-to-line allocations');
$ok(array_column($result,'uuid_line')===[$lineA,$lineB,$lineA],
    'stable sort by UUID_PAYMENT/UUID_FACTURA');
$ok(array_column($result,'amount')===['0.20','0.25','0.30'],'exact 20+25+30 cents');
$ok(!array_key_exists('ds_order',$result[0]),'never invents DS_ORDER');
$ok($result===Projection::expand(array_reverse($links),array_reverse($allocations)),
    'result independent of SQL row ordering');
$bad=$links;$bad[]=['uuid_factura'=>$invoiceA,'uuid_line'=>$lineB,'linked_amount'=>'0.05'];
$deny($bad,$allocations,'multi-line invoice must not be projected by heuristics');
$bad=$links;$bad[]=$bad[0];$deny($bad,$allocations,'duplicate invoice link');
$bad=$links;$bad[0]['linked_amount']='0.00';
$deny($bad,$allocations,'zero fiscal line coverage');
$bad=$links;$bad[0]['linked_amount']='0.001';
$deny($bad,$allocations,'sub-cent link rejected');
$bad=$links;$bad[0]['uuid_line']='X';
$deny($bad,$allocations,'malformed commercial line UUID');
$bad=$allocations;$bad[]=['uuid_payment'=>$paymentA,'uuid_factura'=>$invoiceA,'amount'=>'0.05'];
$deny($links,$bad,'duplicate charge/invoice allocation');
$bad=$allocations;$bad[]=['uuid_payment'=>$paymentB,'uuid_factura'=>$invoiceB,'amount'=>'0.81'];
$deny($links,$bad,'allocated amount cannot exceed covered invoice share');
$bad=$allocations;$bad[0]['uuid_factura']='77777777-7777-4777-8777-777777777777';
$deny($links,$bad,'unlinked invoice');
$bad=$allocations;$bad[0]['amount']='-0.30';
$deny($links,$bad,'negative historical receipt');
$bad=$allocations;$bad[0]['amount']=0.30;
$deny($links,$bad,'float amount');
$bad=$allocations;$bad[0]['uuid_payment']='not-uuid';
$deny($links,$bad,'invalid payment UUID');
$bad=$allocations;$bad[0]['amount']='0.00';
$deny($links,$bad,'zero receipt');
$deny([],[],'missing link family');
echo "UC088 invoice-to-line payment projection: {$n}/18 PASS (pure, no DB).\n";
