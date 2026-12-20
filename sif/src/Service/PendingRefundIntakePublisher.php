<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private custody publisher, not a financial or approval producer.
 * It only publishes an already signed request + ownership attestation.
 * Technical publisher access never replaces Apartats i rols, the live
 * economic approval or the canonical SIF/WEB checks at consumption.
 */
final class PendingRefundIntakePublisher
{
    private const MAX = 3145728;

    public function __construct(private string $directory)
    {
        $this->directory=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory);
    }

    private function guard(string $id):void
    {
        if (PHP_SAPI!=='cli' || getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DIRECT_PUBLISH_DEV')!=='1'
            || !CourseReceiptOwnershipJournal::uuid($id)) {
            throw new \DomainException('FAC044 private publisher unavailable');
        }
    }

    /** Publish only an opaque UUID and a pair already signed by the two
     * independent evidence owners. An exact re-publication is idempotent.
     * A renewed pair must preserve the identical approved input; the caller
     * must explicitly bind replacement to the previously published digest.
     * No withdrawn UUID can be reactivated. */
    public function publish(string $id,?string $actor,string $json,?string $expected=null):array
    {
        $this->guard($id);
        $pair=self::decodePair($json);
        $proof=PendingRefundApprovedIntake::forPublication($pair,$id,$actor);
        return $this->exclusive($id,function(string $path) use($id,$json,$pair,$proof,$expected):array {
            $proof->assertCurrent();
            $old=$this->current($path);
            $digest=hash('sha256',$json);
            if ($old!==null) {
                if (hash_equals(hash('sha256',$old),$digest)) return ['status'=>'PUBLISHED','sha256'=>$digest,'reused'=>true];
                if ($expected===null || !hash_equals(hash('sha256',$old),$expected)) {
                    throw new \DomainException('FAC044 publisher compare-and-set conflict');
                }
                $oldPair=self::decodePair($old); // Revocation tombstone cannot be decoded as a pair.
                // Preserve the approved human intent and grant set. The
                // already-custodied old document may be expired; it is not
                // used to authorize the new one. The new pair is verified.
                $before=json_decode($oldPair['request'],true,16,JSON_THROW_ON_ERROR);
                $after=json_decode($pair['request'],true,16,JSON_THROW_ON_ERROR);
                if (($before['schema']??'FAC044_DIRECT_SOURCE_V1')!==($after['schema']??'FAC044_DIRECT_SOURCE_V1')
                    || ($before['approval']??null)!==($after['approval']??null)
                    || ($before['source']??null)!==($after['source']??null)
                    || ($before['protection']??null)!==($after['protection']??null)) {
                    throw new \DomainException('FAC044 changed approval requires a new request and original case review');
                }
            } elseif ($expected!==null) {
                throw new \DomainException('FAC044 original publication not found');
            }
            $proof->assertCurrent();
            $this->replace($path,$json);
            return ['status'=>'PUBLISHED','sha256'=>$digest,'reused'=>false];
        });
    }

    /** Revocation is a permanent, atomic tombstone under the SAME lock.
     * Does not cancel a committed FAC044 case or release a single cent. */
    public function withdraw(string $id,string $expected):array
    {
        $this->guard($id);
        if (!CourseReceiptOwnershipJournal::sha($expected)) throw new \DomainException('Exact publication digest required');
        return $this->exclusive($id,function(string $path) use($id,$expected):array {
            $old=$this->current($path);
            if ($old===null) throw new \DomainException('FAC044 original publication not found');
            $decoded=json_decode($old,true,5,JSON_THROW_ON_ERROR);
            $tombstone=['schema'=>'FAC044_INTAKE_WITHDRAWN_V1','request_id'=>$id,'withdrawn_sha256'=>$expected];
            if ($decoded===$tombstone) return ['status'=>'WITHDRAWN','reused'=>true];
            if (!hash_equals(hash('sha256',$old),$expected)) throw new \DomainException('FAC044 withdrawal compare-and-set conflict');
            self::decodePair($old);
            $this->replace($path,json_encode($tombstone,JSON_THROW_ON_ERROR));
            return ['status'=>'WITHDRAWN','reused'=>false];
        });
    }

    private static function decodePair(string $json):array
    {
        if (strlen($json)>self::MAX) throw new \DomainException('FAC044 evidence too large');
        $pair=json_decode($json,true,5,JSON_THROW_ON_ERROR);
        if (!is_array($pair) || count($pair)!==4) throw new \DomainException('FAC044 publication is not an active signed pair');
        foreach (['request','request_signature','ownership','ownership_signature'] as $field)
            if (!is_string($pair[$field]??null)) throw new \DomainException('FAC044 malformed evidence pair');
        return $pair;
    }

    private function current(string $path):?string
    {
        clearstatcache(true,$path);
        if (is_link($path)) throw new \DomainException('FAC044 unsafe custody');
        return file_exists($path)?RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX):null;
    }

    /** Stable lock inode created once and never deleted, including withdrawal.
     * Consumers hold LOCK_SH across the SIF commit. No wait/retry side effect. */
    private function exclusive(string $id,\Closure $work):array
    {
        $lockPath=$this->directory.'/'.$id.'.lock';
        clearstatcache(true,$lockPath);
        if (is_link($lockPath)) throw new \DomainException('FAC044 unsafe lock');
        if (!file_exists($lockPath)) {
            $mask=umask(0077);
            try { $new=@fopen($lockPath,'x+b'); }
            finally { umask($mask); }
            if ($new!==false) {
                try {
                    if (!chmod($lockPath,0600)) throw new \DomainException('FAC044 lock permissions unavailable');
                } finally { fclose($new); }
            } // Another publisher may have created it.
        }
        clearstatcache(true,$lockPath);
        $before=@lstat($lockPath);
        if (!is_array($before) || ($before['mode']&0170000)!==0100000
            || ($before['mode']&0077)!==0 || ($before['nlink']??null)!==1) {
            throw new \DomainException('FAC044 unsafe lock');
        }
        $lock=@fopen($lockPath,'rb');
        if ($lock===false) throw new \DomainException('FAC044 publisher lock unavailable');
        try {
            $opened=fstat($lock);
            if (!is_array($opened) || $before['dev']!==$opened['dev'] || $before['ino']!==$opened['ino']
                || !flock($lock,LOCK_EX|LOCK_NB)) {
                throw new \DomainException('FAC044 publication busy or lock replaced');
            }
            clearstatcache(true,$lockPath);
            $actual=@lstat($lockPath);
            if (!is_array($actual) || $actual['dev']!==$opened['dev'] || $actual['ino']!==$opened['ino'])
                throw new \DomainException('FAC044 lock replaced');
            return $work($this->directory.'/'.$id.'.json');
        } finally { fclose($lock); }
    }

    /** Replace atomically within the private directory. No in-place truncation
     * and no fallback to a non-atomic write; exact digest verified after rename. */
    private function replace(string $path,string $bytes):void
    {
        $temp=$this->directory.'/.fac044-'.bin2hex(random_bytes(16));
        $mask=umask(0077);
        try { $handle=@fopen($temp,'x+b'); }
        finally { umask($mask); }
        if ($handle===false) throw new \RuntimeException('FAC044 temporary custody unavailable');
        try {
            if (!chmod($temp,0600) || fwrite($handle,$bytes)!==strlen($bytes) || !fflush($handle)
                || (function_exists('fsync') && !fsync($handle))) throw new \RuntimeException('FAC044 custody write uncertain');
            fclose($handle);$handle=null;
            if (!rename($temp,$path)) throw new \RuntimeException('FAC044 publication rename uncertain');
            if (!hash_equals(hash('sha256',$bytes),hash('sha256',RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX)))) {
                throw new \RuntimeException('FAC044 publication verification failed');
            }
        } finally {
            if (is_resource($handle)) fclose($handle);
            if (is_file($temp)) unlink($temp);
        }
    }
}
