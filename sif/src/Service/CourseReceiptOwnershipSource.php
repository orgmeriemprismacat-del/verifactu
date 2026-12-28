<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Private DEV bridge from the independent FAC044 request and ownership
 * authorities. Their signatures authorize only the exact certificate action,
 * not a refund, academic cancellation, invoice or INTRA route permission.
 * PAY holds public keys only, never obtains ownership from the declared payer.
 */
final class CourseReceiptOwnershipSource
{
    private const DOMAIN = 'SIF/DEV/FAC044/COURSE-OWNER/1/';
    private const SCHEMA = 'FAC044_COURSE_OWNER_V1';
    private const SCOPE = ['uuid_payment','receipt_reference','uuid_operation','idpag',
        'enrollment_id','confirmed_charge_cents','coverage_fingerprint'];
    private const REVOKE = ['enrollment_id','receipt_reference','certificate_fingerprint','issue_event'];
    private const PROOF = ['verified','scope','proof_reference','proof_hash','valid_until',
        'payer_type','payer_ref','owner_type','owner_ref','basis','evidence_source'];

    private static function guard(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 independent course owner source unavailable');
    }

    private static function exact(mixed $value,array $keys):array
    {
        self::guard(is_array($value)&&count($value)===count($keys));
        $out=[];
        foreach ($keys as $key) {
            self::guard(array_key_exists($key,$value));
            $out[$key]=$value[$key];
        }
        return $out;
    }

    public static function reference(string $payment,int $enrollment):string
    {
        self::guard(CourseReceiptOwnershipJournal::uuid($payment)&&$enrollment>0&&$enrollment<=2147483647);
        return 'fac044-owner-source-v1:'.hash('sha256',json_encode([$payment,$enrollment],JSON_THROW_ON_ERROR));
    }

    private static function key(string $purpose):array
    {
        $encoded=getenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64');
        $pem=is_string($encoded)?base64_decode($encoded,true):false;
        self::guard(is_string($pem)&&str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $key=@openssl_pkey_get_public($pem);
        self::guard($key!==false);
        $details=openssl_pkey_get_details($key);
        self::guard(is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048);
        return [$key,$details['rsa']['n']];
    }

    private static function verify(string $purpose,\OpenSSLAsymmetricKey $key,string $json,string $signature):array
    {
        $sig=base64_decode($signature,true);
        self::guard(strlen($json)<=32768&&$sig!==false
            &&openssl_verify(self::DOMAIN.$purpose."\n".$json,$sig,$key,OPENSSL_ALGO_SHA256)===1);
        $doc=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        self::guard(is_array($doc)&&($doc['schema']??null)===self::SCHEMA
            &&is_int($doc['issued']??null)&&is_int($doc['expires']??null)
            &&$doc['issued']>0&&$doc['issued']<=time()&&$doc['expires']>$doc['issued']
            &&$doc['expires']-$doc['issued']<=900);
        return $doc;
    }

    /** Source action grants expire in 15 minutes. A recorded ISSUE can be
     * verified after that window, only while the signed underlying proof is
     * valid, present and identical to the immutable certificate journal. */
    public static function parse(string $bytes,string $reference,bool $fresh):array
    {
        self::guard(getenv('SIF_ENV')==='development'&&extension_loaded('openssl'));
        $pair=self::exact(json_decode($bytes,true,16,JSON_THROW_ON_ERROR),
            ['request','request_signature','ownership','ownership_signature']);
        foreach ($pair as $value) self::guard(is_string($value));
        [$requestKey,$n]=self::key('REQUEST');
        [$ownerKey,$other]=self::key('OWNERSHIP');
        self::guard($n!==$other);
        $request=self::exact(self::verify('REQUEST',$requestKey,$pair['request'],$pair['request_signature']),
            ['schema','issued','expires','request_id','actor','action','uuid_payment','scope']);
        $owner=self::exact(self::verify('OWNERSHIP',$ownerKey,$pair['ownership'],$pair['ownership_signature']),
            ['schema','issued','expires','request_sha256','proof']);
        self::guard(CourseReceiptOwnershipJournal::uuid($request['request_id'])
            &&CourseReceiptOwnershipJournal::actor($request['actor'])
            &&CourseReceiptOwnershipJournal::uuid($request['uuid_payment'])
            &&in_array($request['action'],['ISSUE','REVOKE'],true)
            &&$owner['request_sha256']===hash('sha256',$pair['request'])
            &&(!$fresh||min($request['expires'],$owner['expires'])>time()));
        $issue=$request['action']==='ISSUE';
        $scope=self::exact($request['scope'],$issue?self::SCOPE:self::REVOKE);
        self::guard(is_int($scope['enrollment_id'])&&self::reference($request['uuid_payment'],$scope['enrollment_id'])===$reference
            &&is_string($scope['receipt_reference']));
        CourseReceiptOwnershipJournal::reference($scope['receipt_reference'],$scope['enrollment_id']);
        if ($issue) {
            self::guard($scope['uuid_payment']===$request['uuid_payment']
                &&CourseReceiptOwnershipJournal::uuid($scope['uuid_operation'])
                &&is_int($scope['idpag'])&&$scope['idpag']>0
                &&is_int($scope['confirmed_charge_cents'])&&$scope['confirmed_charge_cents']>0
                &&CourseReceiptOwnershipJournal::sha($scope['coverage_fingerprint']));
            $context=['action'=>'ISSUE','request_id'=>$request['request_id'],'scope'=>$scope,'proof_reference'=>$reference];
            $proof=self::exact($owner['proof'],self::PROOF);
            $proof['scope']=self::exact($proof['scope'],self::SCOPE);
            CourseReceiptOwnershipProducer::approvedFields($proof,$scope,$reference,gmdate('Y-m-d H:i:s',$fresh?time():$owner['issued']).'.000000');
        } else {
            self::guard(CourseReceiptOwnershipJournal::sha($scope['certificate_fingerprint'])
                &&CourseReceiptOwnershipJournal::uuid($scope['issue_event']));
            $context=['action'=>'REVOKE','request_id'=>$request['request_id']]+$scope+['proof_reference'=>$reference];
            $proof=self::exact($owner['proof'],['verified','context','proof_hash']);
            $proof['context']=self::exact($proof['context'],array_keys($context));
            self::guard($proof['verified']===true&&$proof['context']===$context
                &&CourseReceiptOwnershipJournal::sha($proof['proof_hash']));
        }
        $request['scope']=$scope;
        return ['request'=>$request,'context'=>$context,'proof'=>$proof,'expires'=>min($request['expires'],$owner['expires'])];
    }

    private static function directory():string
    {
        $path=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/fac044-course-owner');
        self::guard((fileperms($path)&0077)===0);
        return $path;
    }

    /** Shared lock held across issuance/commit; custody publisher holds EX.
     * The lock inode is never replaced. Never wait for it under SQL locks. */
    private static function current(string $reference,bool $fresh,\Closure $consume):mixed
    {
        self::guard(preg_match('/^fac044-owner-source-v1:([a-f0-9]{64})$/D',$reference,$m)===1);
        $base=self::directory().'/'.$m[1];
        $path=$base.'.lock';
        clearstatcache(true,$path);
        $before=@lstat($path);
        self::guard(is_array($before)&&($before['mode']&0170000)===0100000
            &&($before['mode']&0077)===0&&$before['nlink']===1);
        $handle=@fopen($path,'rb');
        self::guard($handle!==false);
        try {
            $opened=fstat($handle);
            self::guard(is_array($opened)&&$opened['dev']===$before['dev']&&$opened['ino']===$before['ino']
                &&flock($handle,LOCK_SH|LOCK_NB));
            clearstatcache(true,$path);
            $after=@lstat($path);
            self::guard(is_array($after)&&$after['dev']===$opened['dev']&&$after['ino']===$opened['ino']);
            return $consume(self::parse(RefundRegistrationEvidenceSource::readPrivateFile($base.'.json',131072),$reference,$fresh));
        } finally {fclose($handle);}
    }

    public static function apply(PDO $db,string $reference):array
    {
        return self::current($reference,true,static function(array $source)use($db,$reference):array {
            $r=$source['request'];$s=$r['scope'];
            $authorize=static fn(PDO $connection,string $actor,string $action,array $context):bool=>
                $connection===$db&&$actor===$r['actor']&&$action===$r['action']
                &&$context===$source['context']&&time()<$source['expires'];
            $evidence=static function(PDO $connection,string $actor,array $context)use($authorize,$source,$r):array {
                self::guard($authorize($connection,$actor,$r['action'],$context));
                return $source['proof'];
            };
            $producer=new CourseReceiptOwnershipProducer($authorize,$evidence);
            return $r['action']==='ISSUE'
                ?$producer->issue($db,$r['request_id'],$r['actor'],$s['enrollment_id'],$r['uuid_payment'],$reference)
                :$producer->revoke($db,$r['request_id'],$r['actor'],$s['enrollment_id'],$s['receipt_reference'],
                    $s['certificate_fingerprint'],$reference);
        });
    }

    /** Preserve legacy private certificates; source-bound ones must never
     * silently fall back to a DB row on withdrawal, expiry or source outage. */
    public static function assertCurrent(PDO $db,array $row,array $history):void
    {
        $p=$history['proof'];
        $reference=self::reference($p['uuid_payment'],(int)$row['ID_INSC']);
        if (!hash_equals($p['proof_reference_hash'],hash('sha256',$reference))) return;
        self::current($reference,false,static function(array $source)use($db,$row,$history,$p,$reference):void {
            $r=$source['request'];$proof=$source['proof'];
            self::guard($r['action']==='ISSUE'&&$r['request_id']===$history['issue_request']
                &&$r['actor']===$row['VERIFIED_BY']&&$p['proof_hash']===$proof['proof_hash']
                &&$p['valid_until']===$proof['valid_until']);
            $scope=$r['scope'];
            self::guard($scope['receipt_reference']===$row['DS_ORDER']
                &&$scope['uuid_operation']===$row['UUID_OPERATION']
                &&$scope['idpag']===(int)$row['IDPAG']&&$scope['enrollment_id']===(int)$row['ID_INSC']
                &&$scope['coverage_fingerprint']===$p['coverage_fingerprint']
                &&$scope['uuid_payment']===$p['uuid_payment']);
            foreach (CourseReceiptOwnershipProducer::approvedFields($proof,$scope,$reference,CourseReceiptOwnershipJournal::clock($db)) as $field=>$value)
                self::guard($row[$field]===$value);
        });
    }

    /** Publish only an already independently signed document. A REVOKE
     * replaces ISSUE permanently; never let a later upload resurrect it.
     * A fresh signature may renew the same *action grant*, not the proof. */
    public static function publish(string $reference,string $bytes):array
    {
        self::guard(PHP_SAPI==='cli'&&getenv('SIF_COURSE_OWNER_CERT_DEV')==='1'
            &&preg_match('/^fac044-owner-source-v1:([a-f0-9]{64})$/D',$reference,$m)===1);
        $next=self::parse($bytes,$reference,true);
        $base=self::directory().'/'.$m[1];
        $lockPath=$base.'.lock';
        $mask=umask(0077);
        try {$new=@fopen($lockPath,'x+b');}
        finally {umask($mask);}
        if ($new!==false) fclose($new);
        clearstatcache(true,$lockPath);
        $before=@lstat($lockPath);
        self::guard(is_array($before)&&($before['mode']&0170000)===0100000
            &&($before['mode']&0077)===0&&$before['nlink']===1);
        $lock=@fopen($lockPath,'rb');
        self::guard($lock!==false);
        $temp=null;
        try {
            $opened=fstat($lock);
            self::guard(is_array($opened)&&$opened['dev']===$before['dev']&&$opened['ino']===$before['ino']
                &&flock($lock,LOCK_EX|LOCK_NB));
            clearstatcache(true,$lockPath);
            $after=@lstat($lockPath);
            self::guard(is_array($after)&&$after['dev']===$opened['dev']&&$after['ino']===$opened['ino']);
            $path=$base.'.json';
            clearstatcache(true,$path);
            self::guard(!is_link($path));
            if (file_exists($path)) {
                $oldBytes=RefundRegistrationEvidenceSource::readPrivateFile($path,131072);
                if (hash_equals(hash('sha256',$oldBytes),hash('sha256',$bytes))) return ['status'=>'PUBLISHED','reused'=>true];
                $old=self::parse($oldBytes,$reference,false);
                $oldRequest=$old['request'];$newRequest=$next['request'];
                $same=$old['context']===$next['context']&&$old['proof']===$next['proof']
                    &&$oldRequest['actor']===$newRequest['actor'];
                self::guard($same||($oldRequest['action']==='ISSUE'&&$newRequest['action']==='REVOKE'
                    &&$oldRequest['scope']['receipt_reference']===$newRequest['scope']['receipt_reference']
                    &&$oldRequest['request_id']!==$newRequest['request_id']));
            } else self::guard($next['request']['action']==='ISSUE');
            self::guard(time()<$next['expires']);
            $temp=$base.'.'.bin2hex(random_bytes(16)).'.tmp';
            $mask=umask(0077);
            try {$file=@fopen($temp,'x+b');}
            finally {umask($mask);}
            self::guard($file!==false);
            try {
                self::guard(fwrite($file,$bytes)===strlen($bytes)&&fflush($file)&&fsync($file));
            } finally {fclose($file);}
            self::guard(rename($temp,$path));
            $temp=null;
            return ['status'=>'PUBLISHED','reused'=>false];
        } finally {
            if ($temp!==null&&is_file($temp)) @unlink($temp);
            fclose($lock);
        }
    }

}
