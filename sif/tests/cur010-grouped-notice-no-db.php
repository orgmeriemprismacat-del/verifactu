<?php
declare(strict_types=1);
namespace Prisma\Sif\Service {
    // The test exercises the existing policy + real token codec with simulated
    // authoritative reads; no database, checkout, OTP challenge or payment.
    final class HistoricalPaymentAccess {
        public static function assertCanonicalGates(string $source):void {
            if (!in_array($source,['PACK','GRUP'],true)) throw new \RuntimeException('scope');
        }
    }
    final class GroupedPaymentAccessIdentity {
        public static array $contact;
        public static function contact(...$args):array {return self::$contact;}
    }
    final class CoursePaymentContinuationLink {
        public static function loadPrivateCodec(string $logical):void {
            require_once __DIR__.'/../private/checkout-release/'.$logical;
        }
    }
}
namespace {
    use Prisma\Sif\Service\GroupedPaymentInvitationPolicy as Policy;
    use Prisma\Sif\Service\GroupedPaymentAccessIdentity as Identity;
    require __DIR__.'/../src/Service/GroupedPaymentInvitationPolicy.php';
    final class NoticeStatement extends PDOStatement {
        public function __construct(private mixed $value) {}
        public function execute(?array $params=null):bool {return true;}
        public function fetchColumn(int $column=0):mixed {return $this->value;}
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed {return $this->value;}
        public function closeCursor():bool {return true;}
    }
    final class NoticeDb extends PDO {
        public ?array $event=null;
        public array $queries=[];
        public function __construct(private string $schema) {}
        public function inTransaction():bool {return false;}
        public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
            if ($query!=='SELECT DATABASE()') throw new RuntimeException('Unexpected query');
            return new NoticeStatement($this->schema);
        }
        public function prepare(string $query,array $options=[]):PDOStatement|false {
            $this->queries[]=$query;
            if (str_contains($query,'GET_LOCK')||str_contains($query,'RELEASE_LOCK')) return new NoticeStatement(1);
            if (str_contains($query,'FROM payment_access_audit')) return new NoticeStatement($this->event??false);
            throw new RuntimeException('Unexpected SQL');
        }
    }
    // Local process only, synthetic secret, never change a deployment flag.
    foreach (['SIF_ENV=development','SIF_PAYMENT_ACCESS_OTP_ENABLED=1',
        'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1','SIF_PAYMENT_LINK_REVOCATION_ENABLED=1',
        'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1',
        'SIF_REDSYS_GROUP_CUTOVER_ENABLED=1','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1',
        'SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=300','SIF_UC015_PACK_CHECKOUT_HMAC_SECRET='.str_repeat('p',40),
        'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET='.str_repeat('g',40)] as $env) putenv($env);
    $sif=new NoticeDb('sif_dev');$web=new NoticeDb('web_dev');
    $hash=hash('sha256','payer@example.org');
    Identity::$contact=['uuid'=>'','id_insc'=>9,'email_hash'=>$hash];
    $check=static function(bool $v):void {if(!$v)throw new RuntimeException('FAIL notice invitation');};
    $deny=static function(Closure $f):void {
        try {$f();} catch (RuntimeException $e) {return;} throw new LogicException('Expected denial');
    };
    foreach (['PACK','GRUP'] as $source) {
        $url=Policy::noticeInvitation($sif,$web,$source,12,$hash);
        $check(str_starts_with($url,'https://pay-dev.prisma.cat/pagaments/#gp3.'.$source.'.'));
        $decoded=GroupedPaymentAccessToken::decodeNative(parse_url($url,PHP_URL_FRAGMENT));
        $check($decoded['idpag']===12 && $decoded['source']===$source && ($decoded['version']??0)===0);
    }
    $deny(fn()=>Policy::noticeInvitation($sif,$web,'PACK',12,str_repeat('1',64)));
    Identity::$contact['uuid']='now-overridden';
    $deny(fn()=>Policy::noticeInvitation($sif,$web,'PACK',12,$hash));
    $now=time();
    $sif->event=['ID'=>'17','EVENT_CODE'=>Policy::rotationCode($now,$now+300),'ID_INSC'=>9,
        'UUID_AUTHORIZATION'=>'now-overridden','RECIPIENT_SHA256'=>$hash,'issued_epoch'=>$now];
    $url=Policy::noticeInvitation($sif,$web,'PACK',12,$hash);
    $decoded=GroupedPaymentAccessToken::decodeNative(parse_url($url,PHP_URL_FRAGMENT));
    $check($decoded['idpag']===12 && $decoded['version']===17);
    $sif->event['EVENT_CODE']='PAY_INVITATION_REVOKED';
    $deny(fn()=>Policy::noticeInvitation($sif,$web,'PACK',12,$hash));
    $sif->event['EVENT_CODE']=Policy::rotationCode($now-400,$now-100);
    $sif->event['issued_epoch']=$now-400;
    $deny(fn()=>Policy::noticeInvitation($sif,$web,'PACK',12,$hash));
    $check(count(array_filter($sif->queries,fn($q)=>str_contains($q,'GET_LOCK')))===count(array_filter($sif->queries,fn($q)=>str_contains($q,'RELEASE_LOCK'))));
    echo "PASS initial PACK/GRUP, rotated generation, override, revoked and expired (fake DB, real codec)\n";
}
