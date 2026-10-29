<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientSubsequentReceiptLedgerPolicy as Ledger;

$I='11111111-1111-4111-8111-111111111111';
$LA='22222222-2222-4222-8222-222222222222';
$LB='33333333-3333-4333-8333-333333333333';
$P='44444444-4444-4444-8444-444444444444';
$A='NIF:12345678Z';$B='NIF:B12345678';
$lines=[
 ['idpag'=>940,'id_insc'=>701,'uuid_line'=>$LA,'recipient_key'=>$A,
  'commercial_net_amount'=>'0.50','coverage_status'=>'LOCKED_RECONCILED'],
 ['idpag'=>940,'id_insc'=>702,'uuid_line'=>$LB,'recipient_key'=>$B,
  'commercial_net_amount'=>'0.80','coverage_status'=>'LOCKED_RECONCILED'],
];
$invoices=[
 ['uuid_factura'=>$I,'uuid_line'=>$LA,'recipient_key'=>$A,
  'status'=>'ISSUED_VALID','covered_amount'=>'0.40'],
];
$charges=[['uuid_payment'=>$P,'idpag'=>940,'ds_order'=>'123456789012',
 'recipient_key'=>$A,'status'=>'PROCESSED','amount'=>'0.40']];
$links=[['uuid_factura'=>$I,'uuid_line'=>$LA,'linked_amount'=>'0.40']];
$alloc=[['uuid_payment'=>$P,'uuid_factura'=>$I,'amount'=>'0.40']];
$passes=0;
$ok=static function(bool $v,string $msg) use (&$passes): void {
 if(!$v)throw new RuntimeException('UC088 bridge fail: '.$msg);
 ++$passes;
};
$reject=static function(callable $f,string $msg) use($ok): void {
 try {$f();}catch(SifException $e){$ok(in_array($e->getCode(),[409,422],true),$msg);return;}
 throw new RuntimeException('UC088 bridge accepted invalid '.$msg);
};
$call=static fn (array $inv,array $lnk,array $payments,array $bank)
  => Ledger::planNextFromInvoiceAllocations(940,$lines,$inv,$bank,$lnk,$payments,[],$B,[702],'0.50');
$next=$call($invoices,$links,$alloc,$charges);
$ok($next['previous_charge_count']===1,'separate previous charge accounted for');
$ok($next['paid_before']==='0.40','previous paid amount exactly 40 cents');
$ok($next['receipt_amount']==='0.50','new B receipt 50 cents');
$ok($next['selected_remaining_after']==='0.30','remaining B charge balance 30 cents');
$ok($next['allocations']===[['id_insc'=>702,'uuid_line'=>$LB,'amount'=>'0.50']],
 'B only selected recipient line');
$wrong=$invoices;$wrong[0]['covered_amount']='0.39';
$reject(static fn()=>$call($wrong,$links,$alloc,$charges),'wrong linked fiscal covered cents');
$wrong=$links;$wrong[0]['linked_amount']='0.41';
$reject(static fn()=>$call($invoices,$wrong,$alloc,$charges),'wrong commercial invoice cents');
$wrong=$links;$wrong[]=['uuid_factura'=>$I,'uuid_line'=>$LB,'linked_amount'=>'0.01'];
$more=$invoices;$more[]=['uuid_factura'=>$I,'uuid_line'=>$LB,
 'recipient_key'=>$B,'status'=>'ISSUED_VALID','covered_amount'=>'0.01'];
$reject(static fn()=>$call($more,$wrong,$alloc,$charges),'one invoice with two commercial lines');
$wrong=$links;$wrong[]=$links[0];$more=$invoices;$more[]=$invoices[0];
$reject(static fn()=>$call($more,$wrong,$alloc,$charges),'duplicate invoice-to-line link');
$reject(static fn()=>$call([],$links,$alloc,$charges),'missing invoice coverage family');
$reject(static fn()=>$call($invoices,[],$alloc,$charges),'missing commercial invoice link');
$wrong=$alloc;$wrong[0]['amount']='0.41';
$reject(static fn()=>$call($invoices,$links,$wrong,$charges),'previous receipt exceeds invoice coverage');
$wrong=$alloc;$wrong[0]['uuid_factura']=$LB;
$reject(static fn()=>$call($invoices,$links,$wrong,$charges),'unknown invoice allocation');
$wrong=$charges;$wrong[0]['recipient_key']=$B;
$reject(static fn()=>$call($invoices,$links,$alloc,$wrong),'wrong previous charge fiscal receiver');
$wrong=$charges;$wrong[0]['amount']='0.41';
$reject(static fn()=>$call($invoices,$links,$alloc,$wrong),'bank charge not fully allocated');
echo "UC088 subsequent receipt from SIF invoice-level history: {$passes}/15 PASS (pure/no DB).\n";
