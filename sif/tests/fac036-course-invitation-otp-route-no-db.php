<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/HistoricalPaymentAccess.php';
require_once __DIR__.'/../src/Http/HistoricalPaymentAccessController.php';
require_once __DIR__.'/../src/Http/PayBrowserPrivacy.php';
require_once __DIR__.'/../src/Http/PayWebRouter.php';
require_once __DIR__.'/../src/Service/PaymentAccessOtpService.php';
require_once __DIR__.'/../src/Service/CoursePaymentContinuationLink.php';
use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;
use Prisma\Sif\Http\PayWebRouter;
use Prisma\Sif\Service\HistoricalPaymentAccess as Access;
use Prisma\Sif\Service\CoursePaymentContinuationLink as Link;
function ok(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
// Isolated process test configuration only; never coupled to deployed secrets,
// a database, SMTP, a real enrollment, Redsys, or an HTTP payment operation.
foreach(['SIF_ENV'=>'development','SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
 'SIF_PAYMENT_LINK_REVOCATION_ENABLED'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
 'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'=>'0',
 'SIF_PAYMENT_ACCESS_OTP_SECRET'=>str_repeat('a',32),'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('b',32),
 'SIF_PAY_WEB_ROOT'=>__DIR__.'/../private/checkout-release'] as $name=>$value)putenv($name.'='.$value);
Access::loadPrivateCheckout(__DIR__.'/../public', true);
$router=new PayWebRouter(require __DIR__.'/../config/pay-web-routes.php');
$url=Link::nativeUrl(123456,'development');$parts=parse_url($url);
ok(($parts['host']??null)==='pay-dev.prisma.cat'&&($parts['path']??null)==='/pagament/'&&!isset($parts['query']),'Fragment-only native locator');
$token=$parts['fragment']??'';ok(\CourseCheckoutToken::verifyInvitation($token)===123456,'Original signed invitation');
$get=$router->resolve('/pagament/','GET');ok(Controller::candidate($get,'GET')===null,'GET without token grants nothing');
$post=$router->resolve('/pagament/','POST');$candidate=Controller::candidate($post,'POST',$token);ok($candidate===['prefix'=>'pagament','token'=>$token],'Exact fragment POST route');
ok(Access::candidateEnabled('pagament',$token)&&!Access::enabled(),'Native invitation does not require legacy recovery flag');
ok(Controller::candidate($router->resolve('/pagaments/','POST'),'POST',$token)===null,'Wrong product rejected');
$view='0123456789abcdef';$now=time();$sealed=Controller::seal($view,$candidate,$now);
ok(Controller::parseCookie($view,$sealed,$now)===$candidate,'View cookie scoped to original invitation');
$rejected=0;foreach([fn()=>Controller::parseCookie('abcdef0123456789',$sealed,$now),fn()=>Controller::parseCookie($view,$sealed,$now+900),fn()=>\CourseCheckoutToken::verifyInvitation(substr($token,0,-1).($token[-1]==='a'?'b':'a'))] as $fail){try{$fail();}catch(RuntimeException){$rejected++;}}
ok($rejected===3,'Tampered, swapped or expired locator rejected');
$asset=$router->resolve('/js1619773569/fresh-paid-access-code.js?ver=20261228-fac036-otp','GET');ok($asset['status']===200&&$asset['file']==='js1619773569/fresh-paid-access-code.js','OTP asset routed');
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');$blocked=false;try{Link::nativeUrl(123456,'development');}catch(RuntimeException){$blocked=true;}ok($blocked,'No invitation generated with OTP gate disabled');
echo "PASS native CURS invitation / fragment route / cookie integrity / OTP gate (no DB or mail)\n";
