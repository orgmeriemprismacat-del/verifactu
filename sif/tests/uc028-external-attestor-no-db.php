<?php
declare(strict_types=1);

use Prisma\ExternalAttestor\ReviewedRefundEvidence as Reviewed;
use Prisma\ExternalAttestor\PrivateAttestorFiles as Files;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Sif\Service\RefundRegistrationEvidenceIntake as Intake;
use Prisma\Sif\Service\RefundRegistrationSourceResolver as Resolver;
use Prisma\Sif\Service\RefundRegistrationReservationScope as Scope;
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/tools/uc028-evidence-attestor/ReviewedRefundEvidence.php';
require dirname(__DIR__,2).'/tools/uc028-evidence-attestor/PrivateAttestorFiles.php';

function uid(int $id):string{return sprintf('00000000-0000-4000-8000-%012d',$id);}
function check(bool $valid):void{global $count;if(!$valid)throw new RuntimeException('Unexpected attestor result');++$count;}
function reject(callable $fn):void{global $count;try{$fn();}catch(SifException){++$count;return;}throw new RuntimeException('Invalid reviewed evidence accepted');}
function basePart(int $root,?int $enrollment,string $amount):array{
    return ['uuid_factura'=>uid($root),'source_enrollment_id'=>$enrollment,'amount'=>$amount,'origin_payment_uuids'=>[uid(90)],
        'owner_type'=>'ENTITY','owner_ref'=>'NIF:TEST','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'OWN-REVIEW',
        'consent_evidence_ref'=>null,'uuid_credit'=>null];
}
function creditPart(int $root,?int $enrollment,string $amount):array {
    return basePart($root,$enrollment,$amount)+['credit_ownership_bindings'=>[['uuid_credit'=>uid(91),'owner_type'=>'ENTITY',
        'owner_ref'=>'NIF:TEST','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'CREDIT-REVIEW','consent_evidence_ref'=>null]]];
}
function reserve(int $case,int $lot,string $amount):array{
    return ['case_id'=>uid($case),'lots'=>[['uuid_movement'=>uid($lot),'amount'=>$amount]]];
}
$count=0;$source='Synthetic bank receipt bytes for code-only QA';
$receipt=['version'=>Verifier::VERSION,'key_id'=>'fixture','environment'=>'development','external_refund_id'=>'RETURN-1',
    'provider'=>'BANK_AUTHORITY','method'=>'TRANSFERENCIA','reference'=>'REF-1','bank'=>'BANK','status'=>'SETTLED','amount'=>'32.00',
    'currency'=>'EUR','settled_at'=>'2020-01-01 10:00:00','source_evidence_sha256'=>hash('sha256',$source),
    'verified_by'=>'independent reviewer','verified_at'=>'2020-01-02 10:00:00',
    'beneficiary'=>['type'=>'ENTITY','ref'=>'NIF:TEST','name'=>'Entitat de prova','destination_sha256'=>str_repeat('b',64)],
    'notification'=>null];
$parts=[
    ['kind'=>'MEMBER','allocation'=>basePart(10,100,'8.00'),'pending_refund_reservations'=>[reserve(1,51,'3.00'),reserve(2,51,'5.00')]],
    ['kind'=>'MEMBER','allocation'=>basePart(10,101,'4.00'),'pending_refund_reservations'=>[reserve(3,52,'4.00')]],
    ['kind'=>'NATIVE','allocation'=>basePart(10,null,'2.00'),'uc004_entity_line'=>2],
    ['kind'=>'FREE','allocation'=>creditPart(20,null,'3.00'),'uc004_entity_line'=>1,'uuid_application'=>uid(61)],
    ['kind'=>'FREE','allocation'=>creditPart(20,null,'5.00'),'uc004_entity_line'=>1,'uuid_application'=>uid(62)],
    ['kind'=>'USOC','allocation'=>basePart(30,100,'4.00')],
    ['kind'=>'USOC','allocation'=>creditPart(30,100,'6.00'),'uuid_application'=>uid(63)]
];
$manifest=['review_version'=>Reviewed::REVIEW_VERSION,'receipt'=>$receipt,'parts'=>$parts];
$payload=Reviewed::build($manifest,$source);
check($payload['allocations'][0]['pending_refund_reservations']===$parts[0]['pending_refund_reservations']);
check($payload['allocations'][3]['uuid_application']===uid(61)&&$payload['allocations'][4]['uuid_application']===uid(62));
check($payload['allocations'][2]['uc004_entity_line']===2&&$payload['allocations'][5]['usoc_entity_account']===true);
check(Scope::caseCents($payload,uid(1))===300&&Scope::caseCents($payload,uid(2))===500);
check(Resolver::memberCents($payload)===1200);
check((new Resolver())->receiptPlan($payload)['amount']==='32.00');
check(Intake::selectorSummary($payload)===['member_case_count'=>3,'member_part_count'=>2,'usoc_entity_parts'=>2,'credit_application_parts'=>3]);
check(Reviewed::build($manifest,$source)===$payload);
check(str_starts_with(Verifier::signingMessage($payload),Verifier::DOMAIN));

$bad=$manifest;unset($bad['parts'][0]['pending_refund_reservations']);reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][0]['pending_refund_reservations'][1]['lots'][0]['amount']='4.99';reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][0]['pending_refund_reservations'][1]['case_id']=uid(1);reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;unset($bad['parts'][3]['uuid_application']);reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][4]['uuid_application']=uid(61);reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][6]['uuid_application']=uid(61);reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][6]['allocation']['owner_ref']='NIF:OTHER';reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][5]['pending_refund_reservations']=[reserve(2,51,'4.00')];reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][0]['allocation']['pending_refund_reservations']=[];reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['parts'][0]['allocation']['amount']=8;reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['receipt']['amount']='31.99';reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['receipt']['status']='PENDING';reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['receipt']['environment']='production';reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['receipt']['method']='MANUAL';reject(fn()=>Reviewed::build($bad,$source));
$bad=$manifest;$bad['receipt']['signature']='fake';reject(fn()=>Reviewed::build($bad,$source));
reject(fn()=>Reviewed::build($manifest,$source.' changed'));
$redsys=$manifest;$redsys['receipt']['method']='REDSYS';$redsys['receipt']['provider']='REDSYS_AUTHORITY';
reject(fn()=>Reviewed::build($redsys,$source));
$redsys['receipt']['redsys_origin']=['uuid_payment'=>uid(90),'ds_order'=>'1234ABC'];
$redPayload=Reviewed::build($redsys,$source);
check($redPayload['redsys_origin']['uuid_payment']===uid(90));
$bad=$redsys;$bad['parts'][1]['allocation']['origin_payment_uuids']=[uid(99)];reject(fn()=>Reviewed::build($bad,$source));
$bad=$redsys;$bad['receipt']['redsys_origin']['ds_order']='invalid';reject(fn()=>Reviewed::build($bad,$source));

// Existing unsigned semantic validator continues to accept the original
// single-part legacy shape, but the new issuer refuses to create it.
$legacy=$payload;$legacy['allocations']=[$payload['allocations'][0]];unset($legacy['allocations'][0]['pending_refund_reservations']);$legacy['amount']='8.00';
Verifier::validatePayload($legacy,$source);check(true);
$policy=['env'=>'development','refund_registration'=>['evidence_keys'=>['fixture'=>['environment'=>'development',
    'public_key_hex'=>str_repeat('a',64),'methods'=>['TRANSFERENCIA'],'providers'=>['BANK_AUTHORITY']]]]];
$v=new Verifier($policy);check($v->authorizedPublicKey($payload)===hex2bin(str_repeat('a',64)));
reject(fn()=>$v->authorizedPublicKey($redPayload));
reject(fn()=>Reviewed::attach($legacy,$source,$v,base64_encode(str_repeat('a',64))));

// Exercise private publication and exact replay; do not mock persistence.
$dir=sys_get_temp_dir().'/uc028-attestor-'.bin2hex(random_bytes(6));
if(!mkdir($dir,0700))throw new RuntimeException('Fixture private directory could not be created');
$name=str_repeat('a',64).'.payload.json';
try{
    // WASM's virtual filesystem does not support hard links. Probe the
    // capability explicitly and require fail-closed output if unavailable.
    file_put_contents($dir.'/probe','probe');chmod($dir.'/probe',0600);
    $links=@link($dir.'/probe',$dir.'/probe-link');
    @unlink($dir.'/probe');@unlink($dir.'/probe-link');
    if($links){
        Files::publish($dir,$name,Verifier::canonicalJson($payload)."\n");
        check(Files::read($dir.'/'.$name,131072)===Verifier::canonicalJson($payload)."\n");
        Files::publish($dir,$name,Verifier::canonicalJson($payload)."\n");check(true);
        reject(fn()=>Files::publish($dir,$name,'different bytes'));
        check(count(glob($dir.'/*'))===1);
    }else{
        reject(fn()=>Files::publish($dir,$name,Verifier::canonicalJson($payload)."\n"));
        check(!file_exists($dir.'/'.$name)&&glob($dir.'/.uc028-*')===[]);
        echo "SKIP atomic publication success: filesystem does not support hard links\n";
    }
    reject(fn()=>Files::publish($dir,'../../outside','invalid name'));
}finally{
    @unlink($dir.'/'.$name);@rmdir($dir);
}

if(function_exists('sodium_crypto_sign_keypair')){
    // Native Sodium only; genuinely sign and verify, never stub crypto.
    $pair=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($pair);
    $policy['refund_registration']['evidence_keys']['fixture']['public_key_hex']=bin2hex(sodium_crypto_sign_publickey($pair));
    $v=new Verifier($policy);
    $signed=Reviewed::sign($payload,$source,$v,$secret);$doc=$signed['document'];
    check($signed['evidence_id']===Verifier::documentId($doc));
    check($v->verify($doc,$source)['allocations']===$payload['allocations']);
    check(Reviewed::attach($payload,$source,$v,$doc['signature'])===$signed);
    $bad=$doc;$bad['allocations'][0]['pending_refund_reservations'][0]['lots'][0]['amount']='2.99';
    reject(fn()=>$v->verify($bad,$source));
    $bad=$doc;$bad['allocations'][4]['uuid_application']=uid(64);reject(fn()=>$v->verify($bad,$source));
    reject(fn()=>Reviewed::attach($payload,$source,$v,base64_encode(str_repeat('a',64))));
    sodium_memzero($secret);
    echo "PASS native Ed25519 signing, attachment and mutation rejection\n";
}else{
    echo "SKIP native Ed25519 verification: Sodium unavailable\n";
}
echo "PASS external attestor selectors: $count checks\n";

// Export the actual PHP canonical bytes for a separate native Ed25519
// interoperability test, without creating any operational evidence.
if(in_array('--crypto-fixture',$argv??[],true))
    echo "CRYPTO_FIXTURE ".base64_encode(Verifier::signingMessage($payload))."\n";
