<?php
declare(strict_types=1);
// PENDENT FINAL. Pure PHP + synthetic mysqli; no MySQL, HTTP or real identities.
if (extension_loaded('mysqli')) throw new RuntimeException('Run this model with php -n');
require __DIR__.'/fixtures/uc107_confirmation_recovery_mysqli_model.php';
require __DIR__.'/../inc/Uc107RecoveryPrivateClient.php';
require __DIR__.'/../inc/Uc107ConfirmationRecovery.php';

putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=SECRETARIA');
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET='.str_repeat('p',48));
putenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET='.str_repeat('s',48));

$passed=0;
$check=static function(bool $ok,string $description)use(&$passed):void{
    if(!$ok) throw new LogicException($description);
    ++$passed;
};
$refuse=static function(callable $call,string $code)use($check):void{
    try{$call();}catch(RuntimeException $exception){
        $check($exception->getMessage()===$code,
            'Expected '.$code.', got '.$exception->getMessage());
        return;
    }
    throw new LogicException('Missing refusal '.$code);
};
$p1=['origin'=>'https://campus.example.test','user_id'=>'501','username'=>'student.one'];
$p2=['origin'=>'https://campus.example.test','user_id'=>'502','username'=>'student.two'];
$timestamp=time();
$nonce=str_repeat('a',32);
$payload=['channel'=>'PORTAL','idInsc'=>'101',
    'moodleOrigin'=>$p1['origin'],'moodleUserId'=>$p1['user_id'],
    'username'=>$p1['username']];
$request=Uc107RecoveryPrivateClient::prepare('PORTAL',$payload,$timestamp,$nonce);
$server=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json'];
foreach($request['headers'] as $name=>$value){
    $server['HTTP_'.strtoupper(str_replace('-','_',$name))]=$value;
}
$verified=Uc107RecoverySignedProtocol::verify($server,$request['body'],$timestamp);
$check($verified['channel']==='PORTAL','portal machine signature verified');
$check($verified['request_hash']===hash('sha256','PORTAL:'.$nonce),
    'nonce bound to channel');
$check($verified['payload']['moodleUserId']==='501'
    && $verified['payload']['moodleOrigin']==='https://campus.example.test',
    'origin and stable Moodle user ID are HMAC authenticated');
$check(str_starts_with($request['url'],
    'https://web-dev.prisma.cat/ajax/uc107ConfirmationRecoveryInternal.php'),
    'WEB endpoint pinned by environment');
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($server,$request['body'].' ',$timestamp),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($server,$request['body'],$timestamp+91),
    'UC107_RECOVERY_REQUEST_EXPIRED');
$bad=$server;$bad['HTTP_X_UC107_RECOVERY_CHANNEL']='SECRETARIA';
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($bad,$request['body'],$timestamp),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$bad=$server;$bad['HTTP_X_UC107_RECOVERY_SIGNATURE']=str_repeat('0',64);
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($bad,$request['body'],$timestamp),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$badBody=json_encode(['channel'=>'PORTAL','idInsc'=>'101','username'=>'student.one'],
    JSON_THROW_ON_ERROR);
$badHeaders=Uc107RecoverySignedProtocol::sign('PORTAL',$badBody,str_repeat('p',48),
    $timestamp,str_repeat('b',32));
$oldShape=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json'];
foreach($badHeaders as $key=>$value){
    $oldShape['HTTP_'.strtoupper(str_replace('-','_',$key))]=$value;
}
$refuse(fn()=>Uc107RecoverySignedProtocol::verify($oldShape,$badBody,$timestamp),
    'UC107_RECOVERY_REQUEST_INVALID');

$db=new mysqli();
$db->enrollments=[
    // WEB.USUARI is document digits, NEVER a Moodle username or account ID.
    ['id'=>'101','idpag'=>'901','owner'=>'88776655','state'=>'0','type'=>'I',
        'paid'=>'90.00','total'=>'90.00'],
    ['id'=>'102','idpag'=>'902','owner'=>'66778899','state'=>'1','type'=>'T'],
    ['id'=>'103','idpag'=>'903','owner'=>'0','state'=>'0','type'=>'I'],
];
$binding=static function(string $id,string $owner,string $idpag,array $principal):array {
    return [
        'enrollment_id'=>$id,'origin'=>$principal['origin'],
        'user_id'=>$principal['user_id'],'owner_snapshot'=>$owner,
        'idpag_snapshot'=>$idpag,'status'=>'VERIFIED',
        'verified_at'=>'2026-10-16 12:00:00','revoked_at'=>null,
        'verified_by'=>'verified.staff','ref_hash'=>str_repeat('f',64),
    ];
};
$db->verifiedBindings=[
    $binding('101','88776655','901',$p1),
    $binding('102','66778899','902',$p2),
];
$key=$db->masterKey;
$link=Uc107ConfirmationRecovery::forStudent($db,$p1,'101',$verified['request_hash']);
$token=(string)parse_url($link,PHP_URL_FRAGMENT);
$check(str_starts_with($link,'https://pay-dev.prisma.cat/confirmacio/#uc107v2.'),
    'paid enrollment can reissue without payment guard');
$check(Uc107ConfirmationTokenV2::decode($token,$key,'COURSE')===101,
    'correct original enrollment ID, never a second enrollment');
$check(count($db->audits)===1
    && $db->audits[0]['channel']==='PORTAL'
    && $db->audits[0]['id']==='101'
    && $db->audits[0]['token_sha256']===hash('sha256',$token)
    && !str_contains(json_encode($db->audits,JSON_THROW_ON_ERROR),$token),
    'audit captures only bearer hash, no token');
$check(str_contains(implode("\n",$db->queries),"FOR UPDATE"),
    'verified binding is locked in the WEB issuance transaction');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',$verified['request_hash']),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');

// A username change does not change the authorization of the SAME stable account.
$renamed=array_replace($p1,['username'=>'renamed.student']);
$second=Uc107ConfirmationRecovery::forStudent($db,$renamed,'101',str_repeat('b',64));
$check(Uc107ConfirmationTokenV2::decode(
    (string)parse_url($second,PHP_URL_FRAGMENT),$key,'COURSE')===101,
    'verified stable account survives an unrelated Moodle username change');
$check($db->audits[0]['actor']===$db->audits[1]['actor'],
    'portal audit identity follows stable Moodle account, not display username');

// Different stable account IDs, origins, absent or revoked enrollment bindings deny.
$wrongId=array_replace($p1,['user_id'=>'999']);
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$wrongId,'101',str_repeat('c',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$wrongOrigin=array_replace($p1,['origin'=>'https://other-campus.example.test']);
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$wrongOrigin,'101',str_repeat('d',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->verifiedBindings[0]['status']='REVOKED';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('e',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->verifiedBindings[0]['status']='VERIFIED';
$db->verifiedBindings[0]['owner_snapshot']='00000000';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('f',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->verifiedBindings[0]['owner_snapshot']='88776655';
$db->verifiedBindings[0]['idpag_snapshot']='904';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('1',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->verifiedBindings[0]['idpag_snapshot']='901';
$db->bindingTablePresent=false;
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('2',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->bindingTablePresent=true;
$db->bindingEngine='MyISAM';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('0',64)),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->bindingEngine='InnoDB';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p2,'101',str_repeat('3',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'01',str_repeat('4',64)),
    'UC107_RECOVERY_NOT_AVAILABLE');

$taller=Uc107ConfirmationRecovery::forStudent($db,$p2,'102',str_repeat('5',64));
$check(str_contains($taller,'/tallers/confirmacio/#uc107v2.'),
    'verified TALLER uses separate PAY confirmation');
$check(Uc107ConfirmationTokenV2::decode(
    (string)parse_url($taller,PHP_URL_FRAGMENT),$key,'TALLER')===102,
    'TALLER scope tied to original enrollment');
$refuse(fn()=>Uc107ConfirmationTokenV2::decode(
    (string)parse_url($taller,PHP_URL_FRAGMENT),$key,'COURSE'),
    'UC107_CONFIRMATION_INVALID');
$db->enrollments[0]['type']='P';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('6',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->enrollments[0]['type']='I';
$db->enrollments[]=['id'=>'104','idpag'=>'901','owner'=>'other','state'=>'D','type'=>'I'];
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('7',64)),
    'COURSE_ACCESS_UNAVAILABLE');
array_pop($db->enrollments);
$db->enrollments[0]['state']='D';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('8',64)),
    'COURSE_ACCESS_UNAVAILABLE');
$db->enrollments[0]['state']='0';

$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary(
    $db,'103','staff.one',['LECTURA'],'CASE-01',true,str_repeat('9',64)),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary(
    $db,'103','staff.one',['SECRETARIA'],'CASE-01',false,str_repeat('a',64)),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$db->auditEngine=null;
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary(
    $db,'103','staff.one',['SECRETARIA'],'CASE-01',true,str_repeat('b',64)),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->auditEngine='InnoDB';
$db->failAuditInsert=true;
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary(
    $db,'103','staff.one',['SECRETARIA'],'CASE-01',true,str_repeat('c',64)),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->failAuditInsert=false;
// Secretaria never depends on a Moodle binding, including its engine.
$db->bindingEngine='MyISAM';
$secretary=Uc107ConfirmationRecovery::forSecretary(
    $db,'103','staff.one',['SECRETARIA'],'CASE-01',true,str_repeat('d',64));
$check(Uc107ConfirmationTokenV2::decode(
    (string)parse_url($secretary,PHP_URL_FRAGMENT),$key,'COURSE')===103,
    'secretary can verify an original enrollment without a Moodle binding');
$db->bindingEngine='InnoDB';
$last=end($db->audits);
$check($last['actor']==='staff.one' && $last['reference']==='CASE-01'
    && $last['channel']==='SECRETARIA','secretary independent role and audit');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=0');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,$p1,'101',str_repeat('e',64)),
    'UC107_RECOVERY_UNAVAILABLE');
$check(count(array_filter($db->queries, static function($sql):bool {
    return !str_starts_with($sql,'SELECT ')
        && !str_starts_with($sql,'INSERT INTO uc107_confirmation_reissue_audit');
}))===0, 'no enrollment, Redsys, SMTP or fiscal writes');
echo "UC107 verified Moodle V2 reissue model: $passed PASS (synthetic only)\n";
