<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Independent DEV authorities: never infer a payer from the receipt, the
 * commercial PAYER, WEB, or the invoice. The restricted authority's current
 * approval record and original evidence are separate from the PAY draft. */
final class Fac044CourseOwnerSourceIssuer
{
    private const DOMAIN='SIF/DEV/FAC044/COURSE-OWNER/1/';
    private const SCHEMA='FAC044_COURSE_OWNER_V1';
    private const SCOPE=['uuid_payment','receipt_reference','uuid_operation','idpag',
        'enrollment_id','confirmed_charge_cents','coverage_fingerprint'];

    private static function need(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 independent source approval differs or is unavailable');
    }

    private static function exact(mixed $v,array $keys):array
    {
        self::need(is_array($v)&&count($v)===count($keys));
        $out=[];
        foreach ($keys as $k) {
            self::need(array_key_exists($k,$v));
            $out[$k]=$v[$k];
        }
        return $out;
    }

    /** Source-only approval validity. Expiry is never silently renewed. */
    public static function approval(array $record,string $schema,string $evidence, array $fields):array
    {
        $record=self::exact($record,array_merge(['schema','status','approved_by','approved_at','valid_until',
            'evidence_sha256'],$fields));
        $now=gmdate('Y-m-d H:i:s').'.000000';
        self::need($record['schema']===$schema&&$record['status']==='APPROVED'
            &&CourseReceiptOwnershipJournal::actor($record['approved_by'])
            &&CourseReceiptOwnershipJournal::date($record['approved_at'])
            &&CourseReceiptOwnershipJournal::date($record['valid_until'])
            &&$record['approved_at']<=$now&&$record['valid_until']>$now
            &&CourseReceiptOwnershipJournal::sha($record['evidence_sha256'])
            &&$evidence!==''&&hash_equals($record['evidence_sha256'],hash('sha256',$evidence)));
        return $record;
    }

    private static function scope(mixed $raw):array
    {
        $s=self::exact($raw,self::SCOPE);
        self::need(CourseReceiptOwnershipJournal::uuid($s['uuid_payment'])
            &&CourseReceiptOwnershipJournal::uuid($s['uuid_operation'])
            &&is_int($s['idpag'])&&$s['idpag']>0
            &&is_int($s['enrollment_id'])&&$s['enrollment_id']>0
            &&is_int($s['confirmed_charge_cents'])&&$s['confirmed_charge_cents']>0
            &&is_string($s['receipt_reference'])&&CourseReceiptOwnershipJournal::sha($s['coverage_fingerprint']));
        CourseReceiptOwnershipJournal::reference($s['receipt_reference'],$s['enrollment_id']);
        return $s;
    }

    private static function live(PDO $sif,array $approved,string $ref):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
        $scope=self::scope($approved);
        self::need(CourseReceiptOwnershipSource::reference($scope['uuid_payment'],$scope['enrollment_id'])===$ref);
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$scope['enrollment_id']);
        $live=CourseReceiptOwnershipProducer::receiptScopeLocked($sif,$scope['enrollment_id'],$scope['uuid_payment']);
        self::need($scope===$live);
        return $live;
    }

    /** Shares the existing pinned FAC044 public keys, never private keys on PAY. */
    public static function publicKeys():array
    {
        $keys=[];$mod=[];
        foreach (['REQUEST','OWNERSHIP'] as $purpose) {
            $b64=getenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64');
            $pem=is_string($b64)?base64_decode($b64,true):false;
            $key=is_string($pem)&&str_starts_with($pem,'-----BEGIN PUBLIC KEY-----')?openssl_pkey_get_public($pem):false;
            self::need($key instanceof \OpenSSLAsymmetricKey);
            $d=openssl_pkey_get_details($key);
            self::need(is_array($d)&&$d['type']===OPENSSL_KEYTYPE_RSA&&$d['bits']>=2048);
            $keys[$purpose]=$key;$mod[$purpose]=$d['rsa']['n'];
        }
        self::need($mod['REQUEST']!==$mod['OWNERSHIP']);
        return $keys;
    }

    public static function assertKey(string $purpose,\OpenSSLAsymmetricKey $private,bool $requestOnly=false):void
    {
        if($purpose==='REQUEST'&&$requestOnly){
            $encoded=getenv('SIF_FAC044_DIRECT_REQUEST_PUBLIC_KEY_B64');
            $pem=is_string($encoded)?base64_decode($encoded,true):false;
            $key=is_string($pem)?openssl_pkey_get_public($pem):false;
            self::need($key instanceof \OpenSSLAsymmetricKey);
            $details=openssl_pkey_get_details($key);
            self::need(is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048);
            $keys=['REQUEST'=>$key];
        }else $keys=self::publicKeys();
        self::need(isset($keys[$purpose]));
        $d=openssl_pkey_get_details($private);$public=openssl_pkey_get_details($keys[$purpose]);
        self::need(is_array($d)&&is_array($public)&&$d['type']===OPENSSL_KEYTYPE_RSA
            &&$d['rsa']['n']===$public['rsa']['n']&&$d['rsa']['e']===$public['rsa']['e']);
    }

    private static function sign(string $purpose,string $bytes,\OpenSSLAsymmetricKey $private):string
    {
        self::assertKey($purpose,$private);
        self::need(strlen($bytes)<=32768&&openssl_sign(self::DOMAIN.$purpose."\n".$bytes,$signature,$private,OPENSSL_ALGO_SHA256));
        return base64_encode($signature);
    }

    /** REQUEST authority. The approved grant is bound to the exact original
     * request id, actor and live CURS coverage; no grant is authored by PAY. */
    public static function request(PDO $sif,string $reference,array $grant,string $evidence,
        \OpenSSLAsymmetricKey $private):array
    {
        self::need(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'
            &&getenv('FAC044_SOURCE_ISSUER_DEV')==='1'&&getenv('FAC044_SOURCE_ISSUER_PURPOSE')==='REQUEST');
        $g=self::approval($grant,'FAC044_COURSE_OWNER_GRANT_V1',$evidence,['request_id','actor','scope']);
        self::need(CourseReceiptOwnershipJournal::uuid($g['request_id'])
            &&CourseReceiptOwnershipJournal::actor($g['actor']));
        $scope=self::live($sif,$g['scope'],$reference);
        $issued=time();
        $expires=min($issued+900,self::epoch($g['valid_until']));
        self::need($expires>$issued);
        $bytes=json_encode(['schema'=>self::SCHEMA,'issued'=>$issued,'expires'=>$expires,
            'request_id'=>$g['request_id'],'actor'=>$g['actor'],'action'=>'ISSUE',
            'uuid_payment'=>$scope['uuid_payment'],'scope'=>$scope],JSON_THROW_ON_ERROR);
        return ['request'=>$bytes,'request_signature'=>self::sign('REQUEST',$bytes,$private)];
    }

    private static function epoch(string $date):int
    {
        $t=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$date,new \DateTimeZone('UTC'));
        self::need($t instanceof \DateTimeImmutable&&$t->format('Y-m-d H:i:s.u')===$date);
        return $t->getTimestamp();
    }

    /** OWNERSHIP authority. The signed request must be current and genuine.
     * Its independent, explicitly approved evidence file identifies the payer
     * and economic owner. Only the original document's verified digest leaves
     * the authority. Different private keys, no shared signing process. */
    public static function ownership(PDO $sif,string $reference,array $signedRequest,array $record,
        string $evidence,\OpenSSLAsymmetricKey $private):array
    {
        self::need(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'
            &&getenv('FAC044_SOURCE_ISSUER_DEV')==='1'&&getenv('FAC044_SOURCE_ISSUER_PURPOSE')==='OWNERSHIP');
        $first=self::exact($signedRequest,['request','request_signature']);
        $keys=self::publicKeys();
        $sig=is_string($first['request_signature'])?base64_decode($first['request_signature'],true):false;
        self::need(is_string($first['request'])&&strlen($first['request'])<=32768&&$sig!==false
            &&openssl_verify(self::DOMAIN."REQUEST\n".$first['request'],$sig,$keys['REQUEST'],OPENSSL_ALGO_SHA256)===1);
        $r=self::exact(json_decode($first['request'],true,16,JSON_THROW_ON_ERROR),
            ['schema','issued','expires','request_id','actor','action','uuid_payment','scope']);
        $now=time();
        self::need($r['schema']===self::SCHEMA&&$r['action']==='ISSUE'
            &&CourseReceiptOwnershipJournal::uuid($r['request_id'])&&CourseReceiptOwnershipJournal::actor($r['actor'])
            &&is_int($r['issued'])&&$r['issued']>0&&$r['issued']<=$now
            &&is_int($r['expires'])&&$r['expires']>$now&&$r['expires']-$r['issued']<=900);
        $scope=self::live($sif,$r['scope'],$reference);
        self::need($r['uuid_payment']===$scope['uuid_payment']);
        $approved=self::approval($record,'FAC044_COURSE_OWNER_PROOF_V1',$evidence,
            ['request_id','scope','payer_type','payer_ref','owner_type','owner_ref','basis','evidence_source']);
        self::need($approved['request_id']===$r['request_id']&&self::scope($approved['scope'])===$scope);
        $proof=['verified'=>true,'scope'=>$scope,'proof_reference'=>$reference,
            'proof_hash'=>$approved['evidence_sha256'],'valid_until'=>$approved['valid_until'],
            'payer_type'=>$approved['payer_type'],'payer_ref'=>$approved['payer_ref'],
            'owner_type'=>$approved['owner_type'],'owner_ref'=>$approved['owner_ref'],
            'basis'=>$approved['basis'],'evidence_source'=>$approved['evidence_source']];
        CourseReceiptOwnershipProducer::approvedFields($proof,$scope,$reference,CourseReceiptOwnershipJournal::clock($sif));
        $issued=time();$expires=min($issued+900,$r['expires'],self::epoch($approved['valid_until']));
        self::need($expires>$issued);
        $bytes=json_encode(['schema'=>self::SCHEMA,'issued'=>$issued,'expires'=>$expires,
            'request_sha256'=>hash('sha256',$first['request']),'proof'=>$proof],JSON_THROW_ON_ERROR);
        $pair=$first+['ownership'=>$bytes,'ownership_signature'=>self::sign('OWNERSHIP',$bytes,$private)];
        // Exercise the identical production validator before handing off.
        CourseReceiptOwnershipSource::parse(json_encode($pair,JSON_THROW_ON_ERROR),$reference,true);
        return $pair;
    }
}
