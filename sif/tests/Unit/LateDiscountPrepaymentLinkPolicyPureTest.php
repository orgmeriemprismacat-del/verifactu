<?php
require __DIR__.'/../../src/Service/LateDiscountPrepaymentLinkPolicy.php';
use Prisma\Sif\Service\LateDiscountPrepaymentLinkPolicy;
$p=new LateDiscountPrepaymentLinkPolicy();$n=0;
$check=static function(bool $ok,string $msg)use(&$n){if(!$ok)throw new RuntimeException('FAIL '.$msg);$n++;};
$check($p->assess(['discount_requested'=>false])['link_allowed']===true,'no requested discount');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'PENDING'])['link_allowed']===false,'pending blocks');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'APPROVED'])['link_allowed']===false,'missing frozen price blocks');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'APPROVED','approved_price_frozen'=>true])['link_allowed']===false,'mismatch blocks');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'APPROVED','approved_price_frozen'=>true,'confirmed_price_matches_approval'=>true])['link_allowed']===true,'correct approved snapshot');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'REJECTED'])['link_allowed']===false,'rejected needs reconfirmation');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'REJECTED','non_discount_offer_accepted'=>true])['link_allowed']===false,'rejected needs frozen replacement');
$check($p->assess(['discount_requested'=>true,'discount_status'=>'REJECTED','non_discount_offer_accepted'=>true,'non_discount_price_frozen'=>true])['link_allowed']===true,'reconfirmed alternative offer');
foreach([[],['discount_requested'=>1],['discount_requested'=>true,'discount_status'=>'UNKNOWN'],['discount_requested'=>true,'discount_status'=>null]] as $payload){
try{$p->assess($payload);throw new RuntimeException('Invalid state accepted');}catch(InvalidArgumentException|DomainException){$n++;}
}
echo "UC090 prepayment guard: $n PASS\n";
