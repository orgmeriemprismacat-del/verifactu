<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/autoload.php';
require_once dirname(__DIR__,2).'/private/checkout-release/CourseCheckoutToken.php';
require_once dirname(__DIR__,2).'/private/checkout-release/inc/GroupedPaymentAccessToken.php';
require_once dirname(__DIR__,2).'/private/checkout-release/GiftLegacyLinkToken.php';
use Prisma\Sif\Service\HistoricalPaymentAccess as History;
use Prisma\Sif\Service\GroupedPaymentInvitationPolicy as Policy;
$n=0;
function ok(bool $v):void {global $n;if(!$v)throw new RuntimeException('Assertion '.($n+1));++$n;}
function reject(callable $fn):void {try{$fn();}catch(RuntimeException $e){ok(true);return;}throw new RuntimeException('Expected denial');}
foreach(['SIF_ENV=development','SIF_PAYMENT_ACCESS_OTP_ENABLED=1','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1','SIF_PAYMENT_LINK_REVOCATION_ENABLED=1','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1','SIF_REDSYS_GROUP_CUTOVER_ENABLED=1','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1','UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('c',32),'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET='.str_repeat('p',32),'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET='.str_repeat('g',32)] as $setting)putenv($setting);
$id=3000000;$secret=str_repeat('s',32);$token=CourseCheckoutToken::issueInvitation($id);
ok(str_starts_with($token,'ci3.')&&!str_contains($token,'.'.$id.'.'));
ok(CourseCheckoutToken::verifyInvitation($token)===$id && CourseCheckoutToken::issueInvitation($id)===$token);
ok(History::candidateShape('pagament',$token)&&!History::candidateShape('pagaments',$token));
$old='ci2.'.$id;$old.='.'.hash_hmac('sha256','UC014|COURSE_INVITATION|development|'.$old,(string)getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET'));
ok(CourseCheckoutToken::verifyInvitation($old)===$id);
foreach(['PACK','GRUP'] as $source){
 $t=GroupedPaymentAccessToken::issuePermanent($id,$source,15);
 ok(GroupedPaymentAccessToken::decodeNative($t,new DateTimeImmutable('2100-01-01'))===['idpag'=>$id,'source'=>$source,'version'=>15]);
 ok(History::candidateShape('pagaments',$t)&&!History::candidateShape('pagament',$t));
 reject(fn()=>GroupedPaymentAccessToken::decodeNative(str_replace('.15.','.16.',$t)));
 reject(fn()=>GroupedPaymentAccessToken::decodeNative(str_replace('.'.$source.'.','.OTHER.',$t)));
 $legacy=GroupedPaymentAccessToken::issuePermanentLegacy($id,$source,$secret);
 ok(GroupedPaymentAccessToken::decodePermanentLegacy($legacy,$secret)===['source'=>$source,'idpag'=>$id]);
 reject(fn()=>GroupedPaymentAccessToken::decodePermanentLegacy($legacy,str_repeat('x',32)));
}
$gift=GiftLegacyLinkToken::issue('SYNTHETIC_GIFT',$secret,'payment');
ok(History::candidateShape('regal/pagament',$gift));ok(GiftLegacyLinkToken::verify($gift,$secret,'payment')==='SYNTHETIC_GIFT');
reject(fn()=>GiftLegacyLinkToken::verify($gift,$secret,'confirmation'));
putenv('SIF_ENV=preproduction');reject(fn()=>CourseCheckoutToken::verifyInvitation($token));reject(fn()=>CourseCheckoutToken::verifyInvitation($old));
putenv('SIF_ENV=development');putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('x',32));reject(fn()=>CourseCheckoutToken::verifyInvitation($token));reject(fn()=>CourseCheckoutToken::verifyInvitation($old));
$event=['EVENT_CODE'=>'PAY_INVITATION_ROTATED:PERMANENT','issued_epoch'=>time()-86400];Policy::assertNotExpired($event);ok(Policy::expiry($event)===null);
$oldEvent=['EVENT_CODE'=>Policy::rotationCode(time()-86400,time()-40000),'issued_epoch'=>time()-86400];reject(fn()=>Policy::assertNotExpired($oldEvent));
echo "PASS $n permanent invitation assertions\n";
