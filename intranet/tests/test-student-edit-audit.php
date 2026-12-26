<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__).'/app/IntranetStudentEditAudit.php';
$check=static function(bool $ok):void { if (!$ok) throw new RuntimeException('Assertion failed'); };
$secret=str_repeat('test-secret!',4);
$request=str_repeat('a',32);
$changes=['nom'=>['old'=>'Maria','value'=>'Mària']];
$plan=IntranetStudentPersonalEditor::plan('general',42,'TEST-1',$changes+['cognoms'=>['old'=>'X','value'=>'X']]);
$check($plan['audit']===$changes);
$r=IntranetStudentEditAudit::envelope($secret,$request,'secretaria',42,'general','TEST-1',$plan['audit']);
$check($r['fields']==='["nom"]' && strlen($r['nonce'])===48);
$check(!str_contains(json_encode($r,JSON_THROW_ON_ERROR),'Maria')&&!str_contains(json_encode($r,JSON_THROW_ON_ERROR),'TEST-1'));
$key=hash_hmac('sha256','intranet-student-edit-audit/v1',$secret,true);
$meta=json_encode(['v1',$request,'secretaria',42,'general',$r['fields']],JSON_THROW_ON_ERROR);
$plain=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($r['ciphertext'],true),$meta,hex2bin($r['nonce']),$key);
$check(json_decode($plain,true,8,JSON_THROW_ON_ERROR)===['dni'=>'TEST-1','changes'=>$changes]);
$check(IntranetStudentEditAudit::recover($secret,['request_key'=>$request,'actor'=>'secretaria','enrollment_id'=>'42',
    'scope'=>'general','fields_json'=>'[ "nom" ]','nonce_hex'=>$r['nonce'],'encrypted_change'=>$r['ciphertext']])
    ===['dni'=>'TEST-1','changes'=>$changes]);
$check(sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($r['ciphertext'],true),$meta.'x',hex2bin($r['nonce']),$key)===false);
$r2=IntranetStudentEditAudit::envelope($secret,$request,'secretaria',42,'general','TEST-1',$changes);
$check($r['nonce']!==$r2['nonce']&&$r['ciphertext']!==$r2['ciphertext']);
try { IntranetStudentEditAudit::envelope('short',$request,'secretaria',42,'general','TEST-1',$changes); }
catch (RuntimeException $e) { $check($e->getCode()===503); echo "STUDENT_EDIT_AUDIT PASS (encryption, metadata binding; no DB)\n"; exit(0); }
throw new RuntimeException('Weak key accepted');
