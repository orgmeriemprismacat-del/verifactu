<?php
declare(strict_types=1);
require dirname(__DIR__).'/inc/PackPaymentGate.php';
require dirname(__DIR__).'/PackCheckoutToken.php';
require dirname(__DIR__).'/inc/PackBillingScope.php';
require dirname(__DIR__).'/inc/CourseBillingConfirmation.php';
require dirname(__DIR__).'/inc/PackBillingConfirmation.php';
require dirname(__DIR__,2).'/sif/src/autoload.php';
ob_start();
$flags=['SIF_ENV'=>'test','SIF_UC088_RECIPIENT_CHECKOUT_ENABLED'=>'1','SIF_SHARED_RECEIPT_ATOMIC_ENABLED'=>'1',
 'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'=>'1','SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED'=>'0',
 'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET'=>'uc088-synthetic-checkout-secret-at-least-32-characters'];
$original=[];$checks=0;
function checkRecipient(bool $value,string $message):void{global $checks;if(!$value)throw new RuntimeException($message);$checks++;}
function rejectRecipient(callable $fn):void{global $checks;try{$fn();}catch(RuntimeException){$checks++;return;}throw new RuntimeException('Expected recipient checkout rejection');}
try{
 foreach($flags as $key=>$value){$original[$key]=getenv($key);putenv($key.'='.$value);}
 $rows=[];
 foreach([701,702] as $i=>$id)$rows[]=['ID'=>$id,'IDPAG'=>940,'ANY'=>2026,'MES'=>'10','CURS'=>'C'.$i,
 'NOM'=>'Alumna','COGNOMS'=>'Exemple','DNI'=>'12345678Z','CORREU'=>'alumna@example.test',
 'ADRECA'=>'Carrer Alumna 1','Codi_Postal'=>'08001','Poblacio'=>'Barcelona','A_PAGAR'=>'50.00',
 'PAGAMENT'=>'0.00','FRACCIONAT'=>0,'NOM_CURS'=>'Curs '.$i,
 'OBSERVACIONS'=>'PACK|21 PACK_ORDINAL|'.($i+1).' PACK_BASE|60.00 PACK_DISCOUNT|10.00 PACK_DISCOUNT_PCT|16.67 PACK_TOTAL|50.00'];
 $post=['idPag'=>'940','dni'=>'12345678Z','importPagare'=>'50.00','uc088_choose'=>'1','pack_selected_ids'=>['702']];
 $approved=PackPaymentGate::authorizeRows($rows,$post,940);
 checkRecipient($approved['recipient_selection']===[702],'exact selection canonicalized');
 checkRecipient(count($approved['snapshot']['items'])===2,'whole commercial family retained');
 checkRecipient($approved['payment_amount']==='50.00','selected amount');
 $automatic=PackPaymentGate::authorizeRows($rows,array_replace($post,['importPagare'=>'100.00','uc088_pay_selected_total'=>'1']),940);
 checkRecipient($automatic['payment_amount']==='50.00','selected full balance calculated on server');
 rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,array_replace($post,['uc088_pay_selected_total'=>['1']]),940));
 $scope=PackBillingScope::fromApproved($approved);$token=PackCheckoutToken::issue(940);
 $payer=['name'=>'Persona Pagadora','document'=>'12345678Z'];
 $csrf=PackBillingConfirmation::begin($scope,$token,$payer);
 $billing=['name'=>'Empresa Receptora','nif'=>'B12345678','address'=>'Carrer Fiscal 1','cp'=>'08001',
 'city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'fiscal@example.test'];
 $consent=PackBillingConfirmation::confirm($scope,$token,$csrf,$billing);
 $confirmed=PackBillingConfirmation::requireConfirmed($scope,$token,$consent['nonce']);
 checkRecipient($confirmed['recipient_payment_scope']['inscription_ids']===[702],'nonce produces selected receipt scope');
 checkRecipient($confirmed['recipient_payment_scope']['recipient_key']==='NIF:B12345678','editable receiver is independent of learner');
 $normal=\Prisma\Sif\Service\PackRecipientCheckoutBinding::normalize($approved['snapshot'],$confirmed,940,21,'50.00');
 checkRecipient($normal['recipient_payment_scope']===$confirmed['recipient_payment_scope'],'PAY to SIF exact signed boundary parity');
 $other=PackPaymentGate::authorizeRows($rows,array_replace($post,['pack_selected_ids'=>['701']]),940);
 rejectRecipient(fn()=>PackBillingConfirmation::requireConfirmed(PackBillingScope::fromApproved($other),$token,$consent['nonce']));
 $changed=$confirmed;$changed['recipient_payment_scope']['inscription_ids']=[701];
 rejectRecipient(fn()=>\Prisma\Sif\Service\PackRecipientCheckoutBinding::normalize($approved['snapshot'],$changed,940,21,'50.00'));
 foreach([[],['999'],['701','701'],[['701']],['0701']] as $ids){
  rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,array_replace($post,['pack_selected_ids'=>$ids]),940));
 }
 $empty=$post;unset($empty['pack_selected_ids']);rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,$empty,940));
 rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,array_replace($post,['importPagare'=>'50.01']),940));
 rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,array_replace($post,['pack_selected_ids'=>['701','702']]),940));
 $paid=$rows;$paid[0]['PAGAMENT']='50.00';
 $next=PackPaymentGate::authorizeRows($paid,['dni'=>'12345678Z','importPagare'=>'50.00'],940);
 checkRecipient($next['recipient_selection']===[702],'paid lines excluded from default selection');
 rejectRecipient(fn()=>PackPaymentGate::authorizeRows($paid,array_replace($post,['pack_selected_ids'=>['701']]),940));
 foreach(['production','preproduction'] as $env){putenv('SIF_ENV='.$env);rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,$post,940));}
 putenv('SIF_ENV=test');putenv('SIF_UC088_RECIPIENT_CHECKOUT_ENABLED=0');
 rejectRecipient(fn()=>PackPaymentGate::authorizeRows($rows,$post,940));
 echo "UC088 PACK PAY selection and consent: $checks checks PASS\n";
}finally{foreach($original as $key=>$value)putenv($value===false?$key:$key.'='.$value);ob_end_flush();}
