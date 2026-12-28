<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\InvoicePaymentLinkScope as Scope;
use Prisma\Sif\Exception\SifException;

function check(bool $test): void { if (!$test) throw new RuntimeException('check failed'); }
function reject(callable $fn): void { try {$fn();} catch (SifException $e) {check($e->getCode()===409);return;} throw new RuntimeException('Expected conflict'); }
$invoice='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$member=['ID'=>15,'IDPAG'=>701,'TOTAL'=>'50.00'];
$web=['ID'=>11,'IDPAG'=>701,'TIPUS_INSC'=>null,'DATA_BAIXA'=>null,'TIPUS_DESC'=>0,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>null,'A_PAGAR'=>'50.00','PAGAMENT'=>'20.00'];
$a=Scope::memberScope(11,$member,2000,$web);
check($a===['id_insc'=>11,'idpag'=>701,'line_id'=>15,'pending_cents'=>3000]);
check(Scope::memberScope(11,$member,2000,array_replace($web,['TIPUS_INSC'=>'I']))===$a);
$b=Scope::memberScope(12,array_replace($member,['IDPAG'=>702,'TOTAL'=>'100.00']),0,array_replace($web,['ID'=>12,'IDPAG'=>702,'A_PAGAR'=>'100','PAGAMENT'=>0]));
$plan=Scope::summarize($invoice,[$a+['bank_review_required'=>false],$b+['bank_review_required'=>false]]);
check($plan['pending_cents']===13000&&$plan['replacement_preflight_ready']&&!$plan['replacement_authorized']);
check($plan['members'][0]['current_action']==='REVIEW'&&$plan['members'][1]['current_action']==='REVIEW');
$plan=Scope::summarize($invoice,[$a+['bank_review_required'=>true],$b+['bank_review_required'=>false]]);
check(!$plan['replacement_preflight_ready']&&$plan['bank_review_required']);
$zero=Scope::memberScope(11,$member,5000,array_replace($web,['PAGAMENT'=>'50.00']));
$plan=Scope::summarize($invoice,[$zero+['bank_review_required'=>false]]);
check(!$plan['replacement_preflight_ready']&&$plan['members'][0]['current_action']==='NO_BALANCE');
check(Scope::memberScope(11,$member,2000,array_replace($web,['TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT']))===$a);
foreach ([['TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],['TIPUS_DESC'=>4],['TIPUS_DESC'=>4,'VALID_DESC'=>0,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT'],['USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],['PAGAMENT'=>'19.99'],['IDPAG'=>999],['TIPUS_INSC'=>'P'],['DATA_BAIXA'=>'2026-12-01'],['A_PAGAR'=>50.0]] as $edit) {
    reject(fn()=>Scope::memberScope(11,$member,2000,array_replace($web,$edit)));
}
reject(fn()=>Scope::summarize($invoice,[$a+['bank_review_required'=>false],$a+['bank_review_required'=>false]]));
$key='INTRANET|FACTURA_ABANS_COBRAR|SEL:test';
$map=[11=>['amount'=>'50.00','idpag'=>701]];
$claims=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'11','IDEMPOTENCY_KEY'=>$key]];
$rels=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'11','RELATION_TYPE'=>'ORIGIN','ID_FACTURA_LINIA'=>15,'IDPAG'=>701]];
$single=\Prisma\Sif\Service\GroupedUc004Coverage::bind($map,$claims,$rels,['ID'=>15,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11],$key);
check($single[11]['SHARED_UC004']===false&&$single[11]['TOTAL']==='50.00');
echo "UC004 invoice collection preflight: PASS\n";

