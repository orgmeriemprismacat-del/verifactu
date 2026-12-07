<?php
declare(strict_types=1);
// Doubles isolate the real PHP session/nonce code from token cryptography and fiscal normalization.
final class GiftCheckoutToken { public static function verify(string $token): int { return match($token) {'qa-token'=>42,'other-token'=>43,default=>throw new RuntimeException('BAD_TOKEN')}; }}
final class CourseBillingConfirmation { public static function normalize(array $input): array { if (empty($input['name'])) throw new RuntimeException('BAD_BILLING'); return $input; }}
require dirname(__DIR__).'/app/inc/GiftBillingConfirmation.php';
$path = sys_get_temp_dir().'/uc017-session-'.bin2hex(random_bytes(6));
mkdir($path,0700); session_save_path($path); ini_set('session.use_cookies','1');
$trusted=['gift_scope'=>['gift_id'=>42,'amount'=>'150.00','code_sha256'=>str_repeat('a',64)],'amount'=>'150.00'];
$payer=['name'=>'Persona QA','document'=>'12345678Z'];
$fields=['name'=>'Fiscal QA','nif'=>'12345678Z'];
$n=0;
function check(bool $ok): void { global $n; if (!$ok) throw new RuntimeException('assertion '.($n+1)); ++$n; }
function reject(callable $fn,string $message): void { try {$fn();} catch (RuntimeException $e) {check($e->getMessage()===$message); return;} throw new RuntimeException('Expected rejection '.$message); }
function sessionEntry(): array { session_start(); try{return $_SESSION['uc017_billing_confirmation_v1'];} finally {session_write_close();} }
try {
 $csrf=GiftBillingConfirmation::begin($trusted,'qa-token',$payer);
 $expiry=sessionEntry()['expires_at'];
 check(strlen($csrf)===64);
 reject(fn()=>GiftBillingConfirmation::confirm($trusted,'qa-token',str_repeat('0',64),$fields),'GIFT_BILLING_CSRF_INVALID');
 reject(fn()=>GiftBillingConfirmation::confirm($trusted,'qa-token',$csrf,['name'=>'']),'BAD_BILLING');
 $old=GiftBillingConfirmation::confirm($trusted,'qa-token',$csrf,$fields);
 check($old['billing']===$fields);
 reject(fn()=>GiftBillingConfirmation::confirm($trusted,'qa-token',$csrf,$fields),'GIFT_BILLING_CSRF_INVALID');
 reject(fn()=>GiftBillingConfirmation::reopenForEdit($trusted,'qa-token',str_repeat('0',64)),'GIFT_BILLING_CONFIRMATION_REQUIRED');
 $altered=$trusted; $altered['gift_scope']['code_sha256']=str_repeat('b',64);
 reject(fn()=>GiftBillingConfirmation::reopenForEdit($altered,'qa-token',$old['nonce']),'GIFT_BILLING_CONFIRMATION_REQUIRED');
 check(GiftBillingConfirmation::requireConfirmed($trusted,'qa-token',$old['nonce'])['billing']===$fields);
 $edit=GiftBillingConfirmation::reopenForEdit($trusted,'qa-token',$old['nonce']);
 check($edit['billing']===$fields && $edit['csrf']!==$csrf);
 check(sessionEntry()['expires_at']===$expiry && sessionEntry()['payer']['name']===$payer['name']);
 reject(fn()=>GiftBillingConfirmation::requireConfirmed($trusted,'qa-token',$old['nonce']),'GIFT_BILLING_CONFIRMATION_REQUIRED');
 reject(fn()=>GiftBillingConfirmation::reopenForEdit($trusted,'qa-token',$old['nonce']),'GIFT_BILLING_CONFIRMATION_REQUIRED');
 $fields['name']='Fiscal QA corregit';
 $new=GiftBillingConfirmation::confirm($trusted,'qa-token',$edit['csrf'],$fields);
 check($new['nonce']!==$old['nonce']);
 $saved=GiftBillingConfirmation::requireConfirmed($trusted,'qa-token',$new['nonce']);
 check($saved['billing']===$fields && $saved['payer']['name']===$payer['name']);
 reject(fn()=>GiftBillingConfirmation::requireConfirmed($trusted,'qa-token',$old['nonce']),'GIFT_BILLING_CONFIRMATION_REQUIRED');
 session_start(); $_SESSION['uc017_billing_confirmation_v1']['expires_at']=time()-1;session_write_close();
 reject(fn()=>GiftBillingConfirmation::reopenForEdit($trusted,'qa-token',$new['nonce']),'GIFT_BILLING_CONFIRMATION_REQUIRED');
 check(session_status()===PHP_SESSION_NONE);
 echo "$n assertions PASS (native PHP, real session, simulated token and normalization)\n";
} finally { if(session_status()===PHP_SESSION_ACTIVE)session_write_close(); foreach(glob($path.'/*') as $f)unlink($f);rmdir($path); }
