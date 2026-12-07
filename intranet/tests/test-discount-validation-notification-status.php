<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

/** Real presenters/proxy; synthetic replies only, no SMTP/DB/network. */
$source=dirname(__DIR__).'/app';
require_once $source.'/DiscountValidationNotificationStatus.php';
require_once $source.'/UC020bSecretaryProjectionGate.php';
$checks=0;
$check=static function(bool $condition,string $label)use(&$checks):void {
    if(!$condition)throw new RuntimeException('FAIL '.$label);
    ++$checks;
};
$unknown=['ALUMNE'=>'UNKNOWN','SECRETARIA'=>'UNKNOWN'];
$recorded=['ALUMNE'=>'RECORDED','SECRETARIA'=>'RECORDED'];
$check(DiscountValidationNotificationStatus::recorded()===$recorded,
    'outbox existence has its own state, not an invented PENDING or SENT');
foreach([null,false,'SENT',17,[],['ALUMNE'=>'SENT'],['ALUMNE'=>['status'=>true]],
    ['ALUMNE'=>['status'=>['SENT']]],['ALUMNE'=>['status'=>'<script>private</script>']],
    ['ALUMNE'=>['status'=>'sent']],['ALUMNE'=>['status'=>'RECORDED']]]as$bad) {
    $check(DiscountValidationNotificationStatus::fromReported($bad)===$unknown,
        'missing/malformed display metadata remains safe without losing a committed result');
}
foreach(['NOT_QUEUED','PENDING','SENDING','SENT','FAILED','CANCELLED']as$state) {
    $safe=DiscountValidationNotificationStatus::fromReported([
        'ALUMNE'=>['status'=>$state,'uuid_notification'=>'private-id','email'=>'private@example.test'],
        'SECRETARIA'=>['status'=>'SENT','payload'=>['sensitive'=>'not public']],
        'OTHER'=>['status'=>'SENT','email'=>'not-authorized@example.test'],
    ]);
    $check($safe===['ALUMNE'=>$state,'SECRETARIA'=>'SENT'],
        'only mandatory recipient/status pair escapes for '.$state);
    $aggregate=DiscountValidationNotificationStatus::aggregate($safe);
    $check(($aggregate==='SENT')===($state==='SENT'),
        'one recipient accepted cannot claim both accepted: '.$state);
}
$safe=DiscountValidationNotificationStatus::fromReported(['ALUMNE'=>['status'=>'SENT']]);
$check($safe===['ALUMNE'=>'SENT','SECRETARIA'=>'UNKNOWN']
    && DiscountValidationNotificationStatus::aggregate($safe)==='UNKNOWN',
    'missing second recipient preserves known first state but prevents a false aggregate');
$check(DiscountValidationNotificationStatus::aggregate(['ALUMNE'=>'FAILED','SECRETARIA'=>'PENDING'])==='FAILED'
    && DiscountValidationNotificationStatus::aggregate(['ALUMNE'=>'SENT','SECRETARIA'=>'SENDING'])==='SENDING',
    'failed or ambiguous deliveries remain distinct for review');

$uuid='123e4567-e89b-42d3-a456-426614174000';$request='documentary-notice-request';
$done=['status'=>'DONE','uuid_validation'=>$uuid,'request_id'=>$request,
    'payment_enabled'=>false,'web_applied'=>true,'idempotency_reused'=>false,
    'notification_deliveries'=>['ALUMNE'=>['status'=>'SENT'],'SECRETARIA'=>['status'=>'SENT']]];
foreach(['complete','reconcile']as$action) {
    $public=UC020bSecretaryProjectionGate::publicResult($action,$done,$uuid,$request);
    $check($public['status']==='DONE' && $public['web_applied']===true
        && $public['notification_deliveries']===$unknown && $public['notification_sent']===false,
        $action.' cannot infer outbox existence or SMTP from an unrecognized optional field');
    $public=UC020bSecretaryProjectionGate::publicResult($action,
        $done+['notification_recorded'=>true,'notification_delivery_performed'=>false],$uuid,$request);
    $check($public['notification_deliveries']===$recorded && $public['status']==='DONE',
        $action.' keeps confirmed application separate from proven outbox existence');
}
$notice=['status'=>'NOTIFICATION_RECORDED','uuid_validation'=>$uuid,'request_id'=>$request,
    'payment_enabled'=>false,'notification_recorded'=>true,'notification_delivery_performed'=>false,
    'uuid_notification'=>'private-notice','recipient'=>'private@example.test'];
$public=UC020bSecretaryProjectionGate::publicResult('reconcile-notification',$notice,$uuid,$request);
$check($public['notification_deliveries']===$recorded && $public['notification_sent']===false
    && !isset($public['uuid_notification']) && !isset($public['recipient']),
    'documentary reconciliation reports both durable recipients with no private fields');

// Execute the actual USOC POST adapter. The remote call is a fixed fake that
// has already returned COMMITTED; optional mail display data must not undo it.
$fixture=sys_get_temp_dir().'/discount-mail-presenter-'.bin2hex(random_bytes(8));
$saved=[];foreach(['SIF_ENV','SIF_UC019_SECRETARIA_DEV_ENABLED']as$key)$saved[$key]=getenv($key);
$remove=static function(string $path)use(&$remove):void {
    if(is_dir($path)){foreach(array_diff(scandir($path),['.','..'])as$name)$remove($path.'/'.$name);rmdir($path);}
    elseif(is_file($path))unlink($path);
};
try {
    mkdir($fixture.'/app/ajax/alumnes',0700,true);mkdir($fixture.'/app/inc',0700,true);
    copy($source.'/ajax/alumnes/sendMsgValidatCurosDescomptes.php',
        $fixture.'/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php');
    copy($source.'/UC019SecretaryAccess.php',$fixture.'/app/UC019SecretaryAccess.php');
    copy($source.'/IntranetUsocValidationFailureDiagnostic.php',
        $fixture.'/app/IntranetUsocValidationFailureDiagnostic.php');
    file_put_contents($fixture.'/app/DiscountValidationNotificationStatus.php',
        '<?php require_once '.var_export($source.'/DiscountValidationNotificationStatus.php',true).';');
    file_put_contents($fixture.'/app/IntranetRuntimeEnvironment.php',
        '<?php final class IntranetRuntimeEnvironment { public static function load():void {} }');
    file_put_contents($fixture.'/app/inc/comprovarSessio.php','<?php $configOk=true;');
    file_put_contents($fixture.'/app/IntranetDiscountSectionAccess.php', <<<'PHP'
<?php
final class IntranetDiscountSectionAccess {
    public static function actor(bool $verified,string $permission):array {
        if(!$verified||$permission!=='WRITE')throw new RuntimeException('Forbidden',403);
        return ['synthetic-secretary',['72']];
    }
}
PHP);
    file_put_contents($fixture.'/app/SifInternalUsocClient.php', <<<'PHP'
<?php
final class SifInternalUsocClient {
    public function secretaryValidationApply(string $actor,array $roles,string $request,int $id,int $desired):array {
        ++$GLOBALS['mailPresenterCalls'];
        return ['ok'=>true,'_http_status'=>200,'decision'=>array_replace([
            'state'=>'COMMITTED','request_id'=>$request,'id_insc'=>$id,'valid_desc'=>$desired,
            'notification_sent'=>false,'notification_status'=>'SENT','idempotency_reused'=>false,
        ],$GLOBALS['mailPresenterReply'])];
    }
}
PHP);
    putenv('SIF_ENV=development');putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
    $run=static function(array $overrides=[])use($fixture,$uuid):array {
        $GLOBALS['mailPresenterCalls']=0;$GLOBALS['mailPresenterReply']=$overrides;
        $_SERVER=['REQUEST_METHOD'=>'POST'];
        $_SESSION=['csrf_validar_descomptes'=>str_repeat('c',64)];
        $_POST=['action'=>'decide','csrfToken'=>str_repeat('c',64),
            'idInsc'=>'17','verificat'=>'1','requestId'=>$uuid];
        http_response_code(200);ob_start();
        require $fixture.'/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php';
        $reply=json_decode(ob_get_clean(),true,32,JSON_THROW_ON_ERROR);
        return [http_response_code(),$reply,$GLOBALS['mailPresenterCalls']];
    };
    foreach([[],['notification_deliveries'=>null],['notification_deliveries'=>'private'],
        ['notification_deliveries'=>['ALUMNE'=>['status'=>['SENT']]]],
        ['notification_deliveries'=>['ALUMNE'=>['status'=>'invalid-state']]]]as$metadata) {
        [$status,$reply,$calls]=$run($metadata);
        $check($status===200 && $reply['ok']===true && $reply['status']==='APPLIED'
            && $reply['requestId']===$uuid && $reply['notification_deliveries']===$unknown
            && $reply['notificationStatus']==='UNKNOWN' && $calls===1,
            'bad optional mail metadata does not invalidate COMMITTED or retry the write');
    }
    foreach([['SENT','PENDING'],['SENDING','SENT'],['SENT','FAILED'],['SENT','SENT']]as[$student,$secretary]) {
        [$status,$reply,$calls]=$run(['notification_deliveries'=>[
            'ALUMNE'=>['status'=>$student,'uuid_notification'=>'must-not-escape'],
            'SECRETARIA'=>['status'=>$secretary,'payload'=>['hidden'=>'fixture']],
        ]]);
        $check($status===200 && $reply['notification_deliveries']===['ALUMNE'=>$student,'SECRETARIA'=>$secretary]
            && $reply['notificationSent']===false && $calls===1
            && (($reply['notificationStatus']==='SENT')===($student==='SENT'&&$secretary==='SENT')),
            'actual USOC proxy preserves independent current states '.$student.'/'.$secretary);
    }
    [$status,$reply]=$run(['idempotency_reused'=>true,'notification_deliveries'=>[
        'ALUMNE'=>['status'=>'SENT'],'SECRETARIA'=>['status'=>'FAILED']]]);
    $check($status===200 && $reply['status']==='ALREADY_APPLIED'
        && $reply['notification_deliveries']===['ALUMNE'=>'SENT','SECRETARIA'=>'FAILED'],
        'partial mail failure never changes an already applied decision into another decision');
    [$status,$reply]=$run(['state'=>'REQUESTED']);
    $check($status===409 && $reply['ok']===false && !isset($reply['notification_deliveries']),
        'display tolerance does not weaken the existing committed-decision guard');
    [$status,$reply]=$run(['ok'=>false,'_http_status'=>503,
        'error'=>'UC-019 secretary validation is not enabled']);
    $check($status===503 && $reply['ok']===false
        && $reply['status']==='UNAVAILABLE'
        && !isset($reply['error']) && !isset($reply['notification_deliveries']),
        'real USOC POST keeps the PAY error private when upstream returns 503');
} finally {
    foreach($saved as$key=>$value)putenv($value===false?$key:$key.'='.$value);
    if(is_dir($fixture))$remove($fixture);
}
echo "Discount validation notification status: {$checks} checks PASS; synthetic replies only\n";
