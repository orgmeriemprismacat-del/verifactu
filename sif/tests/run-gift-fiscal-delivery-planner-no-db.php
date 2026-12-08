<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\GiftCheckoutFiscalEvidence;
use Prisma\Sif\Service\GiftFiscalDeliveryPlanner as Planner;

$invoice='00000000-0000-4000-8000-000000000001';
$payment='00000000-0000-4000-8000-000000000002';
$proof=[
    'invoice_uuid'=>$invoice,'payment_uuid'=>$payment,
    'intent_uuid'=>'00000000-0000-4000-8000-000000000003',
    'ds_order'=>'1234ABC','gift_id'=>'42',
    'buyer_hash'=>hash('sha256','buyer@example.test'),
    'fiscal_recipient_hash'=>hash('sha256','fiscal@example.test'),
    'confirmation_sha256'=>str_repeat('a',64),'alta_sha256'=>str_repeat('b',64),
    'evidence_policy'=>GiftCheckoutFiscalEvidence::POLICY,
    'delivery_scope'=>'SEPARATE_REQUIRED','send_allowed'=>false,
];
$pdf=['ID'=>42,'UUID_FACTURA'=>$invoice,'TIPUS'=>'PDF','ESTAT'=>'READY','HASH_FITXER'=>str_repeat('c',64)];
$commercial=['TEMPLATE_CODE'=>'GIFT_PAYMENT_CONFIRMED','TEMPLATE_VERSION'=>'v1',
    'RECIPIENT_TYPE'=>'COMPRADOR','RECIPIENT_HASH'=>$proof['buyer_hash'],
    'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,'STATUS'=>'PENDING'];
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
    echo 'PASS: '.$label.PHP_EOL;
};
$plan=static fn(array $notices=[],?array $docs=null): array=>Planner::plan($proof,$notices,$docs ?? [$pdf]);

$candidate=$plan([$commercial]);
$check($candidate['state']==='CANDIDATE_REQUIRES_AUTHORIZATION','different recipients');
$check($candidate['send_allowed']===false && $candidate['enqueue_allowed']===false,'candidate cannot send or enqueue');
$m=$candidate['message'];
$check($m['recipient_hash']===$proof['fiscal_recipient_hash'] && $m['template_code']===Planner::TEMPLATE,'only fiscal contact');
$check(!str_contains(json_encode($m),'@'),'no plaintext email');
$check(!array_key_exists('gift_code',$m['payload']) && !array_key_exists('card',$m['payload']),'no gift credentials');
$check($plan([])['message']===$m,'stable message independent of commercial notification');
$command=\Prisma\Sif\Service\GiftPaymentResguard::command('1234ABC',42,$invoice,$payment);
$resguard=[];
foreach (['idempotency_key','template_code','template_version','recipient_type',
    'recipient_hash','uuid_factura','uuid_payment','correlation_id'] as $field) {
    $resguard[strtoupper($field)]=$command[$field];
}
$resguard['PAYLOAD_JSON']=json_encode($command['payload'],JSON_THROW_ON_ERROR);
foreach (['PENDING','SENDING','SENT','FAILED','CANCELLED'] as $status) {
    $resguard['STATUS']=$status;
    $check($plan([$commercial,$resguard])['message']===$m,'independent resguard '.$status.' does not block');
}
$check($plan([$commercial,$resguard,$resguard])['message']===null,'duplicate resguard blocks');
foreach (['RECIPIENT_TYPE'=>'COMPRADOR','RECIPIENT_HASH'=>$proof['buyer_hash'],
    'UUID_FACTURA'=>$payment,'UUID_PAYMENT'=>$invoice,'TEMPLATE_VERSION'=>'v2',
    'IDEMPOTENCY_KEY'=>'other','CORRELATION_ID'=>'other',
    'PAYLOAD_JSON'=>'{"source_type":"REGAL","gift_id":43,"ds_order":"1234ABC"}'] as $field=>$value) {
    $badResguard=array_replace($resguard,[$field=>$value]);
    $check($plan([$commercial,$badResguard])['state']==='EXISTING_NOTIFICATION_REVIEW',
        'resguard mismatch '.$field.' blocks');
}
$reorderedResguard=$resguard;
$reorderedResguard['PAYLOAD_JSON']=json_encode(array_reverse($command['payload'],true),JSON_THROW_ON_ERROR);
$check($plan([$commercial,$reorderedResguard])['message']===$m,'resguard JSON member order irrelevant');
$sent=$commercial;
$sent['STATUS']='SENT';
$check($plan([$sent])['message']===$m,'commercial SMTP not fiscal acceptance');
$check($plan([],[])['state']==='WAITING_PDF','missing PDF');
$check($plan([],[$pdf,$pdf])['state']==='REVIEW_REQUIRED','ambiguous PDF');
$bad=$pdf;
$bad['HASH_FITXER']='bad';
$check($plan([],[$bad])['state']==='REVIEW_REQUIRED','corrupt metadata');
$pending=$pdf;
$pending['ESTAT']='PENDING';
$check($plan([],[$pending])['state']==='WAITING_PDF','pending PDF');
$check($plan([$commercial,$commercial])['state']==='REVIEW_REQUIRED','duplicate commercial original');
$wrong=$commercial;
$wrong['RECIPIENT_HASH']=$proof['fiscal_recipient_hash'];
$check($plan([$wrong])['state']==='EXISTING_NOTIFICATION_REVIEW','commercial row with fiscal hash requires review');
$manual=$commercial;
$manual['TEMPLATE_CODE']='UC049_FISCAL_INVOICE';
foreach (['PENDING','SENDING','SENT','FAILED','CANCELLED'] as $status) {
    $manual['STATUS']=$status;
    $check($plan([$manual])['message']===null,'existing manual '.$status.' blocks candidate');
}
$own=['TEMPLATE_CODE'=>Planner::TEMPLATE,'TEMPLATE_VERSION'=>'v1','RECIPIENT_TYPE'=>'FISCAL_CONTACT',
    'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,'RECIPIENT_HASH'=>$proof['fiscal_recipient_hash'],
    'IDEMPOTENCY_KEY'=>$m['idempotency_key']];
foreach (['PENDING'=>'EXISTING_PENDING','SENDING'=>'AMBIGUOUS_REVIEW','SENT'=>'ACCEPTANCE_REVIEW',
    'FAILED'=>'EXISTING_NOTIFICATION_REVIEW','CANCELLED'=>'EXISTING_NOTIFICATION_REVIEW'] as $status=>$expected) {
    $own['STATUS']=$status;
    $r=$plan([$own]);
    $check($r['state']===$expected && $r['message']===null,'existing automatic '.$status.' no new message');
}
$same=$proof;
$same['fiscal_recipient_hash']=$same['buyer_hash'];
$same['delivery_scope']='BUYER_SCOPE';
$check(Planner::plan($same,[],[$pdf])['message']===null,'same contact no separate message');
$check($plan(array_fill(0,101,$commercial))['state']==='REVIEW_REQUIRED','bounded history fails closed');
echo $checks.' checks passed'.PHP_EOL;
