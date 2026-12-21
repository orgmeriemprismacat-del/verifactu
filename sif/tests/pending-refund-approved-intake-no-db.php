<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundApprovedIntake as Intake;
require dirname(__DIR__).'/src/autoload.php';

function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected direct intake result'); }
function reject(Closure $work):void {
    try { $work(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Invalid intake accepted');
}
function ephemeral():OpenSSLAsymmetricKey {
    $options=['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048];
    if (getenv('FAC044_TEST_OPENSSL_CONFIG')) $options['config']=getenv('FAC044_TEST_OPENSSL_CONFIG');
    $key=openssl_pkey_new($options);
    if ($key===false) throw new RuntimeException('Ephemeral signing key unavailable');
    return $key;
}
function configure(string $purpose,OpenSSLAsymmetricKey $key):void {
    putenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64='.base64_encode(openssl_pkey_get_details($key)['key']));
}
function signDocument(string $purpose,array $doc,OpenSSLAsymmetricKey $key):array {
    $json=json_encode($doc,JSON_THROW_ON_ERROR);
    check(openssl_sign("SIF/DEV/FAC044/DIRECT/1/$purpose\n".$json,$sig,$key,OPENSSL_ALGO_SHA256));
    return [$json,base64_encode($sig)];
}
putenv('SIF_ENV=development');
$commercial=ephemeral();$ownership=ephemeral();
configure('REQUEST',$commercial);configure('OWNERSHIP',$ownership);
$id='11111111-1111-4111-8111-111111111111';
$lot='22222222-2222-4222-8222-222222222222';
$pay='33333333-3333-4333-8333-333333333333';
$actor='operator';
$source=['enrollment_id'=>42,'idpag'=>73,'state'=>'1','price_cents'=>6500,'payment_cents'=>10000];
$approval=['request_verified'=>true,'request_id'=>$id,'kind'=>'EXCESS','intent'=>'RETURN_REQUESTED',
    'case_id'=>'44444444-4444-4444-8444-444444444444','actor_id'=>$actor,'enrollment_id'=>42,'uuid_payment'=>$pay,
    'uuid_factura'=>'55555555-5555-4555-8555-555555555555','line_id'=>1,'requested_cents'=>3500,'eligible_cents'=>3500,
    'display'=>['reason'=>'Committed reduction','charges'=>[['reference'=>'TEST']]],
    'lots'=>[$lot=>['enrollment_id'=>42,'cents'=>3500]],
    'grants'=>[['actor_id'=>$actor,'manage'=>true,'decide'=>false]]];
$protection=['enrollment_id'=>42,'idpag'=>73,'state'=>'1','protected_cents'=>6500,'approved'=>true,
    'basis'=>'VERIFIED_ACTIVE_OBLIGATION','evidence_ref'=>'test-proof'];
$receipt=['lot_uuid'=>$lot,'uuid_payment'=>$pay,'remaining_cents'=>10000,'current_idpag'=>73];
$now=time();
$request=['issued'=>$now,'expires'=>$now+300,'approval'=>$approval,'source'=>$source,'protection'=>$protection];
$pair=static function(array $request,array $receipts,array $extra=[])use($commercial,$ownership,$now):array {
    [$r,$rs]=signDocument('REQUEST',$request,$commercial);
    [$o,$os]=signDocument('OWNERSHIP',array_replace(['issued'=>$now,'expires'=>$now+300,
        'request_sha256'=>hash('sha256',$r),'receipts'=>$receipts],$extra),$ownership);
    return ['request'=>$r,'request_signature'=>$rs,'ownership'=>$o,'ownership_signature'=>$os];
};
$valid=$pair($request,[$lot=>$receipt]);
$intake=Intake::fromPair($valid,$id,$actor);
check($intake->request()===$approval+['_source_attestation'=>[
    'request_sha256'=>hash('sha256',$valid['request']),'ownership_sha256'=>hash('sha256',$valid['ownership'])]]);
$intake->assertSource($source);
$previewToken=$intake->reviewToken($actor);
check(strlen($previewToken)===64);
$intake->assertReviewed($actor,$previewToken);
reject(fn()=>$intake->assertReviewed($actor,str_repeat('0',64)));
reject(fn()=>$intake->assertReviewed('other',$previewToken));
reject(fn()=>$intake->assertSource(array_replace($source,['price_cents'=>6501])));
reject(fn()=>$intake->assertSource(array_replace($source,['idpag'=>74])));
reject(fn()=>Intake::fromPair($valid,$id,'different'));
// V1 is still bound to the named actor. V2 facts may be used by one of
// the current route editors with a signed economic manage concession.
reject(fn()=>Intake::forPublication($valid,$id,null));
$sharedApproval=$approval;
unset($sharedApproval['actor_id']);
$sharedApproval['grants'][]=['actor_id'=>'second','manage'=>true,'decide'=>true];
$sharedApproval['grants'][]=['actor_id'=>'decider','manage'=>false,'decide'=>true];
$sharedRequest=array_replace($request,['schema'=>'FAC044_DIRECT_SOURCE_V2','approval'=>$sharedApproval]);
$shared=$pair($sharedRequest,[$lot=>$receipt]);
$firstActor=Intake::fromPair($shared,$id,$actor)->request();
$secondActor=Intake::fromPair($shared,$id,'second')->request();
check($firstActor['actor_id']===$actor && $secondActor['actor_id']==='second');
check($firstActor['_source_attestation']===$secondActor['_source_attestation']);
$sharedOperator=Intake::fromPair($shared,$id,$actor);
$sharedSecond=Intake::fromPair($shared,$id,'second');
check($sharedOperator->reviewToken($actor)!==$sharedSecond->reviewToken('second'));
reject(fn()=>$sharedSecond->assertReviewed('second',$sharedOperator->reviewToken($actor)));
$normal=Prisma\Sif\Service\PendingRefundDirectRequest::normalize(...);
check($normal($firstActor,42,$pay,$actor)===$normal($secondActor,42,$pay,'second'));
check(Intake::forPublication($shared,$id,null)->request()['actor_id']===$actor);
reject(fn()=>Intake::fromPair($shared,$id,'decider'));
reject(fn()=>Intake::fromPair($shared,$id,'different'));
reject(fn()=>Intake::fromPair($shared,$id,''));
reject(fn()=>Intake::fromPair($pair(array_replace($sharedRequest,
    ['approval'=>$sharedApproval+['actor_id'=>$actor]]),[$lot=>$receipt]),$id,$actor));
reject(fn()=>Intake::fromPair($pair(array_replace($sharedRequest,
    ['schema'=>'UNSUPPORTED']),[$lot=>$receipt]),$id,$actor));
reject(fn()=>Intake::forPublication($pair(array_replace($sharedRequest,
    ['approval'=>array_replace($sharedApproval,['grants'=>[['actor_id'=>'decider','manage'=>false,'decide'=>true]]])]),
    [$lot=>$receipt]),$id,null));

reject(fn()=>Intake::fromPair($valid,$lot,$actor));
reject(fn()=>Intake::fromPair(array_replace($valid,['request'=>$valid['request'].' ']),$id,$actor));
reject(fn()=>Intake::fromPair($pair($request,[$lot=>$receipt],['request_sha256'=>str_repeat('a',64)]),$id,$actor));
reject(fn()=>Intake::fromPair($pair(array_replace($request,['expires'=>$now-1]),[$lot=>$receipt]),$id,$actor));
reject(fn()=>Intake::fromPair($pair(array_replace($request,['expires'=>$now+901]),[$lot=>$receipt]),$id,$actor));
reject(fn()=>Intake::fromPair($pair($request,[]),$id,$actor));
reject(fn()=>Intake::fromPair($pair($request,[$lot=>array_replace($receipt,['lot_uuid'=>$pay])]),$id,$actor));
reject(fn()=>Intake::fromPair($pair(array_replace($request,['protection'=>array_replace($protection,['protected_cents'=>0])]),[$lot=>$receipt]),$id,$actor));
configure('OWNERSHIP',$commercial);
reject(fn()=>Intake::fromPair($valid,$id,$actor));
configure('OWNERSHIP',$ownership);
final class IntakePdo extends PDO {
    public function __construct() {}
    public function inTransaction():bool {return true;}
}
$s=new IntakePdo();$w=new IntakePdo();
check($intake->protection($s,$w,$source)===$protection);
check($intake->receipt($s,$w,array_reverse($receipt,true)));
check(!$intake->receipt($s,$w,array_replace($receipt,['remaining_cents'=>9999])));
check(!$intake->receipt($s,$w,array_replace($receipt,['current_idpag'=>74])));
check(!$intake->receipt($s,$w,$receipt+['unverified'=>true]));
// Private custody: initial publish, exact retry, renewal CAS and permanent withdrawal.
putenv('SIF_PENDING_REFUNDS_DIRECT_PUBLISH_DEV=1');
$dir=sys_get_temp_dir().'/fac044-intake-'.bin2hex(random_bytes(8));
check(mkdir($dir,0700));
$publish=new Prisma\Sif\Service\PendingRefundIntakePublisher($dir);
$bytes=json_encode($valid,JSON_THROW_ON_ERROR);
$digest=hash('sha256',$bytes);
try {
    $first=$publish->publish($id,$actor,$bytes);
    check($first===['status'=>'PUBLISHED','sha256'=>$digest,'reused'=>false]);
    check($publish->publish($id,$actor,$bytes)['reused']===true);
    $renewal=$pair(array_replace($request,['expires'=>$now+301]),[$lot=>$receipt]);
    $renewed=json_encode($renewal,JSON_THROW_ON_ERROR);
    reject(fn()=>Intake::fromPair($renewal,$id,$actor)->assertReviewed($actor,$previewToken));
    $newDigest=hash('sha256',$renewed);
    reject(fn()=>$publish->publish($id,$actor,$renewed));
    reject(fn()=>$publish->publish($id,$actor,$renewed,str_repeat('0',64)));
    check($publish->publish($id,$actor,$renewed,$digest)['sha256']===$newDigest);
    reject(fn()=>$publish->publish($id,null,json_encode($shared,JSON_THROW_ON_ERROR),$newDigest));
    $changed=$pair(array_replace($request,['approval'=>array_replace($approval,['intent'=>'DECIDE_LATER'])]),[$lot=>$receipt]);
    reject(fn()=>$publish->publish($id,$actor,json_encode($changed,JSON_THROW_ON_ERROR),$newDigest));
    reject(fn()=>$publish->withdraw($id,$digest));
    check($publish->withdraw($id,$newDigest)['reused']===false);
    check($publish->withdraw($id,$newDigest)['reused']===true);
    reject(fn()=>$publish->publish($id,$actor,$bytes,hash_file('sha256',$dir.'/'.$id.'.json')));
    check(is_file($dir.'/'.$id.'.lock'));
    // A brand new source can be published without preassigning a person,
    // and renewal cannot change the approved evidence/grant contract.
    $sharedId='66666666-6666-4666-8666-666666666666';
    $fresh=array_replace($sharedRequest,['approval'=>array_replace($sharedApproval,['request_id'=>$sharedId])]);
    $sharedBytes=json_encode($pair($fresh,[$lot=>$receipt]),JSON_THROW_ON_ERROR);
    $sharedDigest=$publish->publish($sharedId,null,$sharedBytes)['sha256'];
    check($publish->publish($sharedId,null,$sharedBytes)['reused']===true);
    $renewedShared=json_encode($pair(array_replace($fresh,['expires'=>$now+302]),[$lot=>$receipt]),JSON_THROW_ON_ERROR);
    check(!$publish->publish($sharedId,null,$renewedShared,$sharedDigest)['reused']);
    putenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV=1');
    $oldId='77777777-7777-4777-8777-777777777777';
    file_put_contents($dir.'/'.$oldId.'.json','{}');
    touch($dir.'/'.$oldId.'.json',time()-1001);
    file_put_contents($dir.'/not-a-uuid.json','{}');
    file_put_contents($dir.'/88888888-8888-4888-8888-888888888888.lock','');
    // Filenames include the fresh tombstone, but only the verifier may
    // disclose a request. Missing/old/noncanonical entries aren't read.
    check(Intake::publishedIds($dir)==[$id,$sharedId]);
    check(Intake::publishedIds($dir,$id)==[$sharedId]);
    reject(fn()=>Intake::publishedIds($dir,'../../private'));
    putenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV=0');
    reject(fn()=>Intake::publishedIds($dir));
    putenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV=1');
    $page=Prisma\Sif\Service\PendingRefundRuntimeOwner::directRequestPage(
        Intake::publishedIds($dir),
        static function(string $candidate)use($dir,$actor):array {
            $pair=json_decode(file_get_contents($dir.'/'.$candidate.'.json'),true,5,JSON_THROW_ON_ERROR);
            $proof=Intake::fromPair($pair,$candidate,$actor);
            return ['status'=>'READY_FOR_REVIEW','preview'=>['cents'=>$proof->request()['requested_cents']],
                'review_token'=>$proof->reviewToken($actor)];
        });
    check($page===['ok'=>true,'requests'=>[['request_id'=>$sharedId,'status'=>'READY_FOR_REVIEW','preview'=>['cents'=>3500]]]]);
    $foreign=Prisma\Sif\Service\PendingRefundRuntimeOwner::directRequestPage(
        Intake::publishedIds($dir),
        static function(string $candidate)use($dir):array {
            $pair=json_decode(file_get_contents($dir.'/'.$candidate.'.json'),true,5,JSON_THROW_ON_ERROR);
            Intake::fromPair($pair,$candidate,'foreign-editor');throw new RuntimeException('Foreign source accepted');
        });
    check($foreign===['ok'=>true,'requests'=>[]]);
    // Page continuation is a visible ID, not a rejected candidate or a
    // filesystem position. Existing-case verification can itself deny ACL.
    $ids=array_map(static fn(int $i):string=>sprintf('%08x-1111-4111-8111-111111111111',$i),range(1,25));
    $page=Prisma\Sif\Service\PendingRefundRuntimeOwner::directRequestPage($ids,
        static function(string $id)use($ids):array {
            if ($id===$ids[0] || $id===$ids[20]) throw new DomainException('Revoked or foreign');
            return ['status'=>'REVIEW_EXISTING','case_id'=>$id];
        });
    check(count($page['requests'])===20 && $page['next_cursor']===$ids[21]
        && $page['requests'][0]['request_id']===$ids[1] && $page['requests'][19]['request_id']===$ids[21]);
    $changedGrant=array_replace($fresh,['approval'=>array_replace($fresh['approval'],['grants'=>[$sharedApproval['grants'][0]]])]);
    reject(fn()=>$publish->publish($sharedId,null,json_encode($pair($changedGrant,[$lot=>$receipt]),JSON_THROW_ON_ERROR),
        hash('sha256',$renewedShared)));
    putenv('SIF_PENDING_REFUNDS_DIRECT_PUBLISH_DEV=0');
    reject(fn()=>$publish->publish($id,$actor,$bytes));
} finally {
    foreach (glob($dir.'/*') as $path) unlink($path);
    rmdir($dir);
}
echo "PASS FAC044 private custody publication and revocation\n";
putenv('SIF_ENV=production');
reject(fn()=>Intake::fromPair($valid,$id,$actor));
echo "PASS FAC044 independent signed direct intake (ephemeral keys and synthetic scope)\n";
