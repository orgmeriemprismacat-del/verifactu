<?php
declare(strict_types=1);
// Unit gate/codec regression only: synthetic values, no DB/SMTP/TPV.
require_once dirname(__DIR__,2).'/src/autoload.php';
require_once dirname(__DIR__,2).'/private/checkout-release/CourseCheckoutToken.php';
require_once dirname(__DIR__,3).'/web/app/inc/LegacyPaymentToken.php';
use Prisma\Sif\Service\PaymentAccessOtpService as Otp;
use Prisma\Sif\Service\HistoricalPaymentAccess as History;
use Prisma\Sif\Service\CoursePaymentContinuationLink as Links;
use Prisma\Sif\Service\CoursePaymentLegacySmtpProfile as Smtp;
use Prisma\Sif\Service\GroupedPaymentAccessOtpService as Grouped;
$n=0;
function checkP(bool $ok):void {global $n; if (!$ok) throw new RuntimeException('check failed #'.($n+1)); ++$n;}
function deniedP(callable $fn):void {try {$fn();} catch (Throwable $e) {checkP(true);return;} throw new RuntimeException('expected denial');}
putenv('SIF_PAY_WEB_ROOT='.dirname(__DIR__,2).'/private/checkout-release');
putenv('SIF_ENV=production');
$flags=['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED'];
foreach($flags as $flag)putenv($flag.'=0');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('synthetic-course-',3));
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET='.str_repeat('synthetic-otp-',3));
putenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED=1');
putenv('SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED=0');
putenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1');
putenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED=0');
$key='synthetic-key-for-legacy';
$legacy=rawurldecode(explode('#',Links::url(123,$key,'production'))[1]);
checkP(LegacyPaymentToken::decode($legacy,$key)===123);
checkP(!Otp::courseEnabled() && !CourseCheckoutToken::invitationEnabled() && !History::candidateEnabled('pagament',$legacy));
deniedP(fn()=>CourseCheckoutToken::issueInvitation(123));
$ct3=CourseCheckoutToken::enrollmentSigner('gestio',$key)(123);
checkP(str_starts_with($ct3,'ct3.') && CourseCheckoutToken::verifyProductionPermanent($ct3)===123);
checkP(CourseCheckoutToken::productionDirectAllowed() && !History::candidateEnabled('pagament',$ct3));
checkP(!History::nativeShape('pagament',$ct3) && History::candidateShape('pagament',$ct3));
deniedP(fn()=>CourseCheckoutToken::verifyInvitation($ct3));
deniedP(fn()=>CourseCheckoutToken::verifyProductionPermanent(substr($ct3,0,8).($ct3[8]==='a'?'b':'a').substr($ct3,9)));
deniedP(fn()=>CourseCheckoutToken::enrollmentSigner('web_dev',$key));
foreach($flags as $flag)putenv($flag.'=1');
checkP(Otp::courseEnabled() && CourseCheckoutToken::invitationEnabled());
checkP(!CourseCheckoutToken::productionDirectAllowed() && History::candidateEnabled('pagament',$ct3));
checkP(CourseCheckoutToken::verifyProductionPermanent($ct3)===123);
$prod=CourseCheckoutToken::issueInvitation(123);
checkP(CourseCheckoutToken::verifyInvitation($prod)===123);
checkP(CourseCheckoutToken::enrollmentSigner('gestio',$key)(123)===$prod);
deniedP(fn()=>CourseCheckoutToken::enrollmentSigner('web_dev',$key));
checkP(Links::url(123,$key,'production')==='https://pay.prisma.cat/pagament/#'.$prod);
checkP(History::candidateEnabled('pagament',$prod) && History::candidateEnabled('pagament',$legacy));
checkP(!History::candidateEnabled('pagaments',$legacy) && !History::candidateEnabled('regal/pagament',$legacy));
checkP(!Otp::enabled() && !Otp::giftEnabled() && !Grouped::enabled());
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET=');
checkP(CourseCheckoutToken::invitationEnabled() && !Otp::courseEnabled()); // no OTP secret on WEB
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET='.str_repeat('synthetic-otp-',3));
class ProdLinkStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}
class ProdLinkFixture extends PDO {
    public function __construct(private string $key, private array $rows){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return new ProdLinkStatement(str_contains($query,'params') ? [$this->key] : $this->rows);
    }
}
foreach ([
    [[['TIPUS_INSC'=>'T','INSC CURS'=>'1']],true],
    [[['TIPUS_INSC'=>'I','INSC CURS'=>'1']],false],
    [[['TIPUS_INSC'=>'P','INSC CURS'=>'1']],false],
    [[['TIPUS_INSC'=>'T','INSC CURS'=>'1'],['TIPUS_INSC'=>'T','INSC CURS'=>'1']],false],
    [[['TIPUS_INSC'=>'T','INSC CURS'=>'2']],false],
] as [$rows,$expected]) {
    $fixture = new ProdLinkFixture($key,$rows);
    checkP((new History($fixture,$fixture,[]))->isProductionLegacyTaller($legacy)===$expected);
}

History::assertCanonicalGates('CURS',false);
History::assertCanonicalGates('CURS',true);
deniedP(fn()=>History::assertCanonicalGates('PACK',true));
deniedP(fn()=>History::assertCanonicalGates('REGAL',false));
$short=CourseCheckoutToken::issue(123,456);
checkP(Otp::claims($short)['id_insc']===456);
checkP(Smtp::deliveryDestination('production','qa@example.invalid',false,true)==='qa@example.invalid');
deniedP(fn()=>Smtp::deliveryDestination('production','qa@example.invalid'));
foreach($flags as $flag){
    putenv($flag.'=0');
    checkP(!Otp::courseEnabled() && !CourseCheckoutToken::invitationEnabled());
    checkP(!History::candidateEnabled('pagament',$prod));
    deniedP(fn()=>CourseCheckoutToken::verifyInvitation($prod));
    putenv($flag.'=1');
}
putenv('SIF_ENV=development');
$dev=CourseCheckoutToken::issueInvitation(123);
deniedP(fn()=>CourseCheckoutToken::verifyProductionPermanent($ct3));
checkP($dev!==$prod);
deniedP(fn()=>CourseCheckoutToken::verifyInvitation($prod));
putenv('SIF_ENV=production');
deniedP(fn()=>CourseCheckoutToken::verifyInvitation($dev));
deniedP(fn()=>CourseCheckoutToken::verifyInvitation(substr($prod,0,-1).(str_ends_with($prod,'a')?'b':'a')));
echo "PASS $n PROD invitation assertions\n";
