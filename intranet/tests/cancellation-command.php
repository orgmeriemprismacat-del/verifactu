<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCancellationCommand.php';
function verify2008(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected command result');
}
function reject2008(array $payload,int $paid=9000): void {
    try { IntranetCancellationCommand::normalize($payload,$paid); }
    catch (RuntimeException $error) { verify2008($error->getCode()===409); return; }
    throw new RuntimeException('Invalid request allowed');
}
$base=['reason'=>'Motiu','notes'=>'Test','skip'=>true,'partial'=>'','choice'=>'NO_PAYMENT'];
$zero=IntranetCancellationCommand::normalize($base,0);
reject2008($base);
reject2008($base+['actor'=>'X'],0);
foreach ([['reason'=>' '],['reason'=>str_repeat('à',81)],['skip'=>'false'],['notes'=>'[SIF_UC006:abc]'],['choice'=>'REFUND_TOTAL']] as $delta) {
    reject2008($delta+$base,0);
}
foreach (['KEEP','REFUND_PARTIAL','REFUND_TOTAL','REVIEW'] as $choice) {
    $in=['choice'=>$choice,'partial'=>$choice==='REFUND_PARTIAL'?'30,00':'']+$base;
    $decision=IntranetCancellationCommand::normalize($in,9000);
    verify2008($decision['refund']+$decision['keep']+$decision['hold']===9000);
    if ($choice==='REFUND_PARTIAL') verify2008($decision['keep']===6000 && $decision['refund']===3000);
    if ($choice==='REVIEW') verify2008($decision['hold']===9000);
}
foreach (['0','90.00','-1','1e1','10.123','100',''] as $v) reject2008(['choice'=>'REFUND_PARTIAL','partial'=>$v]+$base);
$row=['ID'=>5,'PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>null,'FRACCIONAT'=>0,'FRACCIO'=>0,'paid_at'=>null];
$snapshot=['enrollment_id'=>5,'invoice_count'=>0,'related_invoice_count'=>0,'fiscal_status'=>'NO_ISSUED_INVOICE',
 'fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK','fund_attribution_review_required'=>false,
 'invoice_before_payment_detected'=>false,'available_funds'=>'0.00','net_paid_allocated'=>'0.00'];
verify2008(IntranetCancellationCommand::automatic($row,$snapshot,$zero));
foreach (array_keys($snapshot) as $key) {
    $changed=$snapshot; unset($changed[$key]);
    verify2008(!IntranetCancellationCommand::automatic($row,$changed,$zero));
}
foreach (['PAGAMENT'=>'5.00','FRACCIONAT'=>1,'FACTURA_RELACIONADA'=>'F1','paid_at'=>'2026-01-02'] as $key=>$v) {
    verify2008(!IntranetCancellationCommand::automatic([$key=>$v]+$row,$snapshot,$zero));
}
foreach (['invoice_before_payment_detected'=>true,'fund_attribution_review_required'=>true,'available_funds'=>'1.00','invoice_count'=>1] as $key=>$v) {
    verify2008(!IntranetCancellationCommand::automatic($row,[$key=>$v]+$snapshot,$zero));
}
echo "OK cancellation decisions\n";
