<?php
declare(strict_types=1);
// Ephemeral TEST keys only. No private stores, runtime flags, DB or effects.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime as Runtime;
use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

function refuse(callable $fn):void {
    try {$fn();} catch (DomainException) {return;}
    throw new RuntimeException('Negative fixture was accepted');
}
function same(mixed $expected,mixed $actual):void {
    if($expected!==$actual)throw new RuntimeException('Different evidence');
}
putenv('SIF_ENV=development');
$keys=[];
foreach(['APPROVAL','OBLIGATION','OWNERSHIP'] as $role) {
    $k=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    if($k===false)throw new RuntimeException('Test RSA unavailable');
    $keys[$role]=$k;
    putenv('SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY='.openssl_pkey_get_details($k)['key']);
}
$channel=['evidence_ref'=>'fixture','destination_staged'=>true,'destination_checkout_blocked'=>true,
    'origin_sessions_safe'=>true,'destination_sessions_safe'=>true,'bank_outcomes_reconciled'=>true,
    'manual_and_bank_writers_excluded'=>true,'late_callback_writers_excluded'=>true];
$packet=static function(array $a, bool $expired=false)use($keys,$channel):array {
    $proofs=['APPROVAL'=>$a,'OBLIGATION'=>['protection_by_scope'=>[],
        'channel_new'=>$channel,'channel_recovery'=>$channel],
        'OWNERSHIP'=>['receipt_scope_hashes'=>[],'accounting_scope_hashes'=>[]]];
    $now=time();$out=[];
    foreach($proofs as $role=>$proof) {
        $json=json_encode(['operation_key'=>$a['operation_key'],'approval_sha256'=>Binding::digest($a),
            'issued'=>$now-($expired?601:1),'expires'=>$now+($expired?-1:600),'proof'=>$proof],JSON_THROW_ON_ERROR);
        if(!openssl_sign("SIF/DEV/UC071/1/$role\n".$json,$sig,$keys[$role],OPENSSL_ALGO_SHA256))
            throw new RuntimeException('Test signature unavailable');
        $out[$role]=['json'=>$json,'signature'=>base64_encode($sig)];
    }
    return $out;
};
$original=['operation_key'=>'cc2007:'.str_repeat('a',48),'approved'=>true,'origin_kind'=>'COURSE_CHANGE',
    'actor'=>'fixture','actor_role'=>'SECRETARIA','approval_ref'=>'fixture-ref','origin'=>18,'destination'=>19,
    'amounts'=>['paid'=>6000]];
$paid=$packet($original);
same($original,Runtime::assertFinalPacket($original,$paid)['APPROVAL']['proof']);
refuse(static fn()=>Runtime::assertFinalPacket(array_replace($original,['destination'=>20]),$paid));
refuse(static fn()=>Runtime::assertFinalPacket($original,$packet($original,true)));
$bad=$paid;$bad['OWNERSHIP']['signature']=$paid['APPROVAL']['signature'];
refuse(static fn()=>Runtime::assertFinalPacket($original,$bad));
$unpaid=array_replace($original,['schema'=>'UC071_UNPAID_FISCAL_FINAL_V1','amounts'=>['paid'=>0]]);
$originalUnpaid=$unpaid;unset($originalUnpaid['actor_role'],$originalUnpaid['approval_ref']);
same($originalUnpaid,Runtime::finalOriginal($unpaid));
same($unpaid,Runtime::assertFinalPacket($originalUnpaid,$packet($unpaid))['APPROVAL']['proof']);
refuse(static fn()=>Runtime::assertFinalPacket($originalUnpaid,$packet(array_replace($unpaid,['destination'=>20]))));

// Two physical F1 receipt groups; exact full roots, no invented grouping.
$id=static fn(int $i):string=>sprintf('%08d-0000-4000-8000-000000000001',$i);
$groups=[];$docs=[];$expected=[];
foreach([1=>3000,2=>2000] as $i=>$cents) {
    $invoice=$id($i);$lot=$id($i+10);$payment=$id($i+20);
    $groups[]=['current_invoice_uuid'=>$invoice,'cents'=>$cents,'lots'=>[$lot=>[
        'cents'=>$cents,'root'=>$lot,'payment'=>$payment,'original_invoice'=>$invoice,
        'original_line'=>$i,'original_enrollment'=>18]]];
    $docs[]=['uuid_factura'=>$invoice,'historical'=>false,'status'=>'ATTRIBUTED_CHARGE',
        'document_line_status'=>'DIRECT_DOCUMENT_NET','attributed_charge_cents'=>$cents,'receipt_roots'=>[[
        'root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'line_id'=>$i,'original_cents'=>$cents]]];
    $expected[$lot]=$invoice;
}
$scope=['origin'=>['enrollment_id'=>18],'intent'=>['amounts'=>['paid'=>5000,'price'=>6000,'due'=>1000,
    'fee'=>0,'reserved_at_origin'=>0,'refund'=>0,'treatment'=>'','destination_paid'=>5000]],
    'source_documents'=>$docs,'destination_documents'=>[],'receipt_fiscal_groups'=>$groups,
    'unresolved_lots'=>[],'reservations'=>[]];
same($expected,Context::nativeFiscalGroups($scope));
$cheaper=$scope;$cheaper['intent']['amounts']=array_replace($scope['intent']['amounts'],[
    'price'=>4000,'due'=>-1000,'destination_paid'=>4000,'reserved_at_origin'=>1000,'treatment'=>'decisio-pendent']);
same($expected,Context::nativeFiscalGroups($cheaper));
$cheaper['intent']['amounts']['treatment']='devolucio-total';
$cheaper['intent']['amounts']['refund']=1000;
same($expected,Context::nativeFiscalGroups($cheaper));
$bad=$cheaper;$bad['intent']['amounts']['treatment']='devolucio-parcial';$bad['intent']['amounts']['refund']=500;
refuse(static fn()=>Context::nativeFiscalGroups($bad));
foreach(['fee'=>100,'reserved_at_origin'=>100,'refund'=>100,'destination_paid'=>4900] as $field=>$value) {
    $bad=$scope;$bad['intent']['amounts'][$field]=$value;
    refuse(static fn()=>Context::nativeFiscalGroups($bad));
}
$bad=$scope;$bad['source_documents'][0]['historical']=true;
refuse(static fn()=>Context::nativeFiscalGroups($bad));
$bad=$scope;$bad['receipt_fiscal_groups'][0]['lots'][$id(11)]['root']=$id(40);
refuse(static fn()=>Context::nativeFiscalGroups($bad));
$bad=$scope;$bad['source_documents'][0]['document_line_status']='GROUPED_UC004_ORIGINAL_MEMBER';
refuse(static fn()=>Context::nativeFiscalGroups($bad));
$bad=$scope;$bad['source_documents'][]=$docs[0];
refuse(static fn()=>Context::nativeFiscalGroups($bad));
echo "PASS native final binding, independent signatures, zero-fund metadata and exact native F1 groups\n";
