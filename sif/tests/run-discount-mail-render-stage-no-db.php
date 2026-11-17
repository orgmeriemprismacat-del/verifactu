<?php
declare(strict_types=1);

/** Pure diagnostic contract: real factory, injected read-only fakes, no SMTP/DB. */
namespace Prisma\Sif\Service {
    final class DiscountValidationEnrollmentMailContext {
        public static bool $unavailable=false;
        public static function load(\PDO $web,int $id):array {
            if(self::$unavailable)throw \Prisma\Sif\Exception\SifException::unavailable('synthetic mail context unavailable');
            return ['id_insc'=>$id];
        }
    }
    final class DiscountValidationPaymentAccess {
        public static bool $unavailable=false;
        public function createForNotice(\PDO $sif,\PDO $web,int $id,bool $legacy=false,bool $bookmarkable=false):array {
            if(self::$unavailable)throw \Prisma\Sif\Exception\SifException::unavailable('synthetic payment access unavailable');
            return ['access'=>['available'=>false,'url'=>null],'documentary'=>null];
        }
    }
    final class DiscountValidationEnrollmentMailComposer {
        public static function compose(array $context,array $event):array {
            return ['to'=>'student@example.test','subject'=>'synthetic','html'=>'synthetic','text'=>'synthetic'];
        }
    }
}
namespace {
    require dirname(__DIR__).'/src/Exception/SifException.php';
    require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticeMessageFactory.php';
    $db=new class extends \PDO {public function __construct(){}};
    $verified=[
        'plan'=>[
            'template_code'=>'COURSE_PRICE_UPDATED_ALUMNE',
            'template_version'=>'v2',
            'recipient_type'=>'ALUMNE',
            'recipient_hash'=>hash('sha256','student@example.test'),
            'payload'=>['inscription_id'=>712],
        ],
        'review_result'=>['decision'=>'APPROVED','discount_type'=>6],
        'email'=>'student@example.test',
    ];
    $factory=new \Prisma\Sif\Service\DiscountEvidenceNoticeMessageFactory();
    $stage='';
    $observe=static function(string $value)use(&$stage):void{$stage=$value;};
    $check=static function(bool $value,string $name):void {
        if(!$value)throw new \RuntimeException('FAIL '.$name);
    };
    \Prisma\Sif\Service\DiscountValidationEnrollmentMailContext::$unavailable=true;
    try {
        $factory->build($db,$db,$verified,[],$observe);
        throw new \RuntimeException('Context outage was accepted');
    } catch(\Prisma\Sif\Exception\SifException $error) {
        $check($error->getCode()===503&&$stage==='MAIL_ENROLLMENT_CONTEXT','context outage stage');
    }
    \Prisma\Sif\Service\DiscountValidationEnrollmentMailContext::$unavailable=false;
    \Prisma\Sif\Service\DiscountValidationPaymentAccess::$unavailable=true;
    try {
        $factory->build($db,$db,$verified,[],$observe);
        throw new \RuntimeException('Access outage was accepted');
    } catch(\Prisma\Sif\Exception\SifException $error) {
        $check($error->getCode()===503&&$stage==='MAIL_PAYMENT_ACCESS','payment access outage stage');
    }
    \Prisma\Sif\Service\DiscountValidationPaymentAccess::$unavailable=false;
    $ready=$factory->build($db,$db,$verified,[],$observe);
    $check($stage==='MAIL_FINGERPRINT'&&($ready['message']['to']??null)==='student@example.test'
        &&preg_match('/^[a-f0-9]{64}$/D',(string)($ready['fingerprint']??''))===1,'successful render');
    echo "Discount mail render stages: 3 PASS / 0 FAIL (no DB or SMTP)\n";
}
