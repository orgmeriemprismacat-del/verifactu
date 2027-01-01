<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;

/** Custody for already approved cancellation evidence; never creates a
 * signature, decides the debt, grants roles or moves money. Use the same
 * stable lease for renewal, revocation and SIF execution. */
final class EnrollmentCancellationEvidenceCustody
{
    private const MAX=6291456;
    private readonly string $directory;

    public function __construct(string $directory)
    {
        $this->directory=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory);
    }

    private static function guard(bool $ok): void
    {
        if (!$ok) throw new DomainException('Cancellation approved evidence unavailable or changed');
    }

    private static function request(string $request): void
    {
        self::guard(TransitionalBusinessRuntime::individualCancellation()
            && getenv('SIF_CANCELLATION_2008_PAID')==='1'
            && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)===1);
    }

    private static function publisher(): void
    {
        self::guard(PHP_SAPI==='cli' && getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')==='1');
    }

    /** Stable inode: never remove or replace the lock file. */
    private function locked(string $request,bool $exclusive,bool $create,\Closure $work): mixed
    {
        self::request($request);
        $base=$this->directory.'/'.hash('sha256',$request);
        $path=$base.'.lock';
        clearstatcache(true,$path);
        self::guard(!is_link($path));
        if ($create && !file_exists($path)) {
            $mask=umask(0077);
            try { $new=@fopen($path,'x+b'); }
            finally { umask($mask); }
            if (is_resource($new)) {
                try { self::guard(chmod($path,0600)); }
                finally { fclose($new); }
            }
        }
        clearstatcache(true,$path);
        $before=@lstat($path);
        self::guard(is_array($before) && ($before['mode']&0170000)===0100000
            && ($before['mode']&0077)===0 && ($before['nlink']??null)===1);
        $lock=@fopen($path,'rb');
        self::guard(is_resource($lock));
        try {
            $opened=fstat($lock);
            self::guard(is_array($opened) && $opened['dev']===$before['dev']
                && $opened['ino']===$before['ino']
                && flock($lock,($exclusive?LOCK_EX:LOCK_SH)|LOCK_NB));
            clearstatcache(true,$path);
            $current=@lstat($path);
            self::guard(!is_link($path) && is_array($current)
                && $current['dev']===$opened['dev'] && $current['ino']===$opened['ino']);
            return $work($base.'.json');
        } finally { fclose($lock); }
    }

    private static function current(string $path): ?string
    {
        clearstatcache(true,$path);
        self::guard(!is_link($path));
        if (!file_exists($path)) return null;
        $stat=@lstat($path);
        self::guard(is_array($stat) && ($stat['nlink']??null)===1);
        return RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX);
    }

    public function consume(string $request,\Closure $consume): mixed
    {
        return $this->locked($request,false,false,static function(string $path) use ($consume): mixed {
            $raw=self::current($path);
            self::guard($raw!==null);
            return $consume($raw);
        });
    }

    /** Verify all signatures and the scope before publication. The runtime
     * independently re-reads live ACLs, source hash, custody and ledger. */
    public static function approvedBundle(string $raw,string $request,string $actor,int $id): array
    {
        self::request($request);
        self::guard(strlen($raw)<=self::MAX && $id>0 && $actor!=='');
        $pair=json_decode($raw,true,4,JSON_THROW_ON_ERROR);
        self::guard(is_array($pair) && count($pair)===6);
        foreach (['quote','quote_signature','owners','owners_signature','approval','approval_signature'] as $name)
            self::guard(is_string($pair[$name]??null));
        $proof=TransitionalEnrollmentSignedEvidence::forCancellation($pair['quote'],$pair['quote_signature'],
            $pair['owners'],$pair['owners_signature']);
        $approved=$proof->readApproval($pair['approval'],$pair['approval_signature']);
        $plan=$approved['plan'];
        self::guard($plan['actor_id']===$actor && $plan['decision']['request_id']===$request
            && $plan['decision']['enrollment_id']===$id);
        return $approved;
    }

    /** Exact retries are harmless. Renewals require compare-and-set. A changed
     * draft remains the same request; only a newly signed plan matching live
     * WEB + SIF can execute. A withdrawn request cannot be resurrected here. */
    public function publish(string $request,string $actor,int $id,string $raw,?string $expected=null): array
    {
        self::publisher();
        self::guard($expected===null || preg_match('/^[a-f0-9]{64}$/D',$expected)===1);
        self::approvedBundle($raw,$request,$actor,$id);
        return $this->locked($request,true,true,function(string $path) use($request,$actor,$id,$raw,$expected): array {
            $approved=self::approvedBundle($raw,$request,$actor,$id);
            $old=self::current($path);
            $digest=hash('sha256',$raw);
            if ($old!==null) {
                if (hash_equals(hash('sha256',$old),$digest))
                    return ['state'=>'PUBLISHED','sha256'=>$digest,'reused'=>true];
                self::guard($expected!==null && hash_equals(hash('sha256',$old),$expected));
                $previous=json_decode($old,true,4,JSON_THROW_ON_ERROR);
                self::guard(is_array($previous) && is_string($previous['approval']??null));
                // Previous proof may have expired. It is not authoritative
                // for execution; it only binds the private custody identity.
                $context=json_decode($previous['approval'],true,16,JSON_THROW_ON_ERROR)['context']??[];
                self::guard(($context['request_id']??null)===$request && ($context['actor_id']??null)===$actor
                    && ($context['enrollment_id']??null)===$id);
            } else self::guard($expected===null);
            self::guard(time()<$approved['expires']);
            $this->replace($path,$raw);
            return ['state'=>'PUBLISHED','sha256'=>$digest,'reused'=>false];
        });
    }

    public function withdraw(string $request,string $expected): array
    {
        self::publisher();
        self::guard(preg_match('/^[a-f0-9]{64}$/D',$expected)===1);
        return $this->locked($request,true,false,function(string $path) use($request,$expected): array {
            $old=self::current($path);
            self::guard($old!==null);
            $marker=['schema'=>'CANCELLATION_EVIDENCE_WITHDRAWN_V1','request_id'=>$request,'withdrawn_sha256'=>$expected];
            if (json_decode($old,true,4,JSON_THROW_ON_ERROR)===$marker)
                return ['state'=>'WITHDRAWN','reused'=>true];
            self::guard(hash_equals(hash('sha256',$old),$expected));
            $pair=json_decode($old,true,4,JSON_THROW_ON_ERROR);
            self::guard(is_array($pair) && is_string($pair['approval']??null));
            $this->replace($path,json_encode($marker,JSON_THROW_ON_ERROR));
            return ['state'=>'WITHDRAWN','reused'=>false];
        });
    }

    private function replace(string $path,string $raw): void
    {
        $tmp=$this->directory.'/.cancel-'.bin2hex(random_bytes(16));
        $mask=umask(0077);
        try { $file=@fopen($tmp,'x+b'); }
        finally { umask($mask); }
        self::guard(is_resource($file));
        try {
            self::guard(chmod($tmp,0600) && fwrite($file,$raw)===strlen($raw) && fflush($file)
                && (!function_exists('fsync') || fsync($file)));
            fclose($file);$file=null;
            self::guard(rename($tmp,$path));
            self::guard(hash_equals(hash('sha256',$raw),hash('sha256',RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX))));
        } finally {
            if (is_resource($file)) fclose($file);
            if (is_file($tmp)) unlink($tmp);
        }
    }
}
