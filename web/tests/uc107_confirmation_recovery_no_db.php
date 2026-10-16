<?php
declare(strict_types=1);
// UC107 offline contract; php -n. NO live DB, HTTP, Moodle, or fiscal writes.
// Final environment and UC107-FIN-01..17 remain expressly deferred.
if (extension_loaded('mysqli')) throw new RuntimeException('Use php -n');
require __DIR__.'/fixtures/uc107_confirmation_recovery_mysqli_model.php';
require __DIR__.'/../inc/Uc107RecoveryPrivateClient.php';
require __DIR__.'/../inc/Uc107ConfirmationRecovery.php';

putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=SECRETARIA');
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET='.str_repeat('p',48));
putenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET='.str_repeat('s',48));

$pass=0;
$check=static function(bool $yes,string $label)use(&$pass):void{
    if (!$yes)throw new LogicException($label);
    ++$pass;
};
$refuse=static function(callable $call,string $code)use($check):void{
    try{$call();}catch(RuntimeException $e){
        $check($e->getMessage()===$code,'refusal '.$code);
        return;
    }
    throw new LogicException('Expected '.$code);
};

$timestamp=time();
$nonce=str_repeat('a',32);
$principalOne=['origin'=>'https://campus-dev.prisma.cat','user_id'=>'81','username'=>'student.one'];
$principalTwo=['origin'=>'https://campus-dev.prisma.cat','user_id'=>'82','username'=>'student.two'];
$payload=['channel'=>'PORTAL','idInsc'=>'101',
    'origin'=>$principalOne['origin'],'userId'=>$principalOne['user_id'],
    'username'=>$principalOne['username']];
$request=Uc107RecoveryPrivateClient::prepare('PORTAL',$payload,$timestamp,$nonce);
$server=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json'];
foreach($request['headers'] as $name=>$value){
    $key='HTTP_'.strtoupper(str_replace('-','_',$name));
    $server[$key]=$value;
}
$signed=Uc107RecoverySignedProtocol::verify($server,$request['body'],$timestamp);
$check($signed['channel']==='PORTAL','channel authenticated');
$check($signed['request_hash']===hash('sha256','PORTAL:'.$nonce),'nonce uniquely bound');
$check(str_starts_with($request['url'],'https://web-dev.prisma.cat/ajax/uc107ConfirmationRecoveryInternal.php'),'pinned WEB');

$refuse(fn()=>Uc107RecoverySignedProtocol::verify($server,$request['body'].' ',$timestamp),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($server,$request['body'],$timestamp+91),
    'UC107_RECOVERY_REQUEST_EXPIRED');
$bad=$server; $bad['HTTP_X_UC107_RECOVERY_CHANNEL']='SECRETARIA';
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($bad,$request['body'],$timestamp),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$bad=$server; $bad['HTTP_X_UC107_RECOVERY_SIGNATURE']=str_repeat('0',64);
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($bad,$request['body'],$timestamp),
    'UC107_RECOVERY_NOT_AUTHORIZED');

$db=new mysqli();
$db->enrollments=[
    ['id'=>'101','idpag'=>'901','owner'=>'12345678','state'=>'0','type'=>'I'],
    ['id'=>'102','idpag'=>'902','owner'=>'87654321','state'=>'1','type'=>'T'],
    ['id'=>'103','idpag'=>'903','owner'=>'0','state'=>'0','type'=>'I'],
];
$db->bindings=[
    '101'=>['origin'=>$principalOne['origin'],'user_id'=>'81','status'=>'VERIFIED',
        'owner_snapshot'=>'12345678','idpag_snapshot'=>'901',
        'verified_by'=>'staff.one','proof_hash'=>str_repeat('a',64)],
    '102'=>['origin'=>$principalTwo['origin'],'user_id'=>'82','status'=>'VERIFIED',
        'owner_snapshot'=>'87654321','idpag_snapshot'=>'902',
        'verified_by'=>'staff.two','proof_hash'=>str_repeat('b',64)],
];
$key=$db->masterKey;
$link=Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',$signed['request_hash']);
$fragment=(string)parse_url($link,PHP_URL_FRAGMENT);
$check(str_starts_with($link,'https://pay-dev.prisma.cat/confirmacio/#uc107v2.'),'COURSE in fragment');
$check($db->audits[0]['actor']==='P:'.hash('sha256',$principalOne['origin']."\0".$principalOne['user_id']),
    'audit pseudonym uses stable Moodle ID rather than username');
$check(Uc107ConfirmationTokenV2::decode($fragment,$key,'COURSE')===101,'original ID confirmed');
$check(count($db->audits)===1 && $db->audits[0]['id']==='101'
    && $db->audits[0]['channel']==='PORTAL'
    && $db->audits[0]['token_sha256']===hash('sha256',$fragment)
    && !str_contains(json_encode($db->audits,JSON_THROW_ON_ERROR),$fragment),
    'portal issuance audited without bearer');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',$signed['request_hash']),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$check(count($db->audits)===1,'replayed signed nonce did not add an issuance');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalTwo,'101',str_repeat('b',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,[],'101',str_repeat('c',64)),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'01',str_repeat('d',64)),
    'UC107_RECOVERY_NOT_AVAILABLE');
$taller=Uc107ConfirmationRecovery::forStudent($db,$principalTwo,'102',str_repeat('e',64));
$check(str_contains($taller,'/tallers/confirmacio/#uc107v2.'),'TALLER correct path');
$check(Uc107ConfirmationTokenV2::decode((string)parse_url($taller,PHP_URL_FRAGMENT),$key,'TALLER')===102,
    'TALLER correct scope');
$refuse(fn()=>Uc107ConfirmationTokenV2::decode((string)parse_url($taller,PHP_URL_FRAGMENT),$key,'COURSE'),
    'UC107_CONFIRMATION_INVALID');
// Different username, same verified stable Moodle account => allowed.
$renamed=$principalOne;
$renamed['username']='new.name.same.account';
$renamedUrl=Uc107ConfirmationRecovery::forStudent($db,$renamed,'101',str_repeat('f',64));
$check(Uc107ConfirmationTokenV2::decode((string)parse_url($renamedUrl,PHP_URL_FRAGMENT),$key,'COURSE')===101,
    'username change does not revoke an accredited Moodle account');
$db->bindings['101']['status']='REVOKED';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',str_repeat('0',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->bindings['101']['status']='VERIFIED';
$db->bindingEngine='MyISAM';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',str_repeat('a',64)),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->bindingEngine='InnoDB';
$db->enrollments[0]['type']='P';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',str_repeat('f',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->enrollments[0]['type']='I';
$db->enrollments[]=['id'=>'104','idpag'=>'901','owner'=>'other','state'=>'D','type'=>'I'];
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',str_repeat('1',64)),
    'COURSE_ACCESS_UNAVAILABLE');
array_pop($db->enrollments);
$db->enrollments[0]['state']='D';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',str_repeat('2',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->enrollments[0]['state']='0';

$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['LECTURA'],
    'CASE-01',true,str_repeat('3',64)),'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],
    'CASE-01',false,str_repeat('4',64)),'UC107_RECOVERY_NOT_AUTHORIZED');
$db->auditEngine=null;
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],
    'CASE-01',true,str_repeat('5',64)),'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->auditEngine='MyISAM';
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],
    'CASE-01',true,str_repeat('6',64)),'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->auditEngine='InnoDB';
$db->failAuditInsert=true;
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],
    'CASE-01',true,str_repeat('7',64)),'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->failAuditInsert=false;
$staffLink=Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],
    'CASE-01',true,str_repeat('8',64));
$check(Uc107ConfirmationTokenV2::decode((string)parse_url($staffLink,PHP_URL_FRAGMENT),$key,'COURSE')===103,
    'secretary supports original no-campus account');
$last=end($db->audits);
$check($last['channel']==='SECRETARIA' && $last['actor']==='staff.one'
    && $last['reference']==='CASE-01','staff role and reference audited');

putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=0');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$principalOne,'101',str_repeat('9',64)),
    'UC107_RECOVERY_UNAVAILABLE');
$check(count(array_filter($db->queries,static function($q){
    return !str_starts_with($q,'SELECT ') &&
        !str_starts_with($q,'INSERT INTO uc107_confirmation_reissue_audit');
}))===0,'no inscription/payment/fiscal writes');
echo "UC107 confirmation WEB-only broker: $pass PASS (synthetic)\n";
