<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** #2007 private delivery capability cache. Never persisted in the fiscal
 * journal, shown to the operator or logged. A receipt replay must use the
 * same link bytes; incompatible rotation/key change requires REVIEW. */
final class TransitionalCourseChangeStableInvitation
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: original notice invitation unavailable');
    }

    private static function validUrl(string $url):bool
    {
        return str_starts_with($url,'https://pay-dev.prisma.cat/pagament/#')
            &&strlen($url)>strlen('https://pay-dev.prisma.cat/pagament/#')
            &&strlen($url)<=4096&&!preg_match('/[\x00-\x20\\\\]/',$url);
    }

    /** Encrypt the URL at rest with an independent 256-bit DEV secret and
     * authenticated original scope. The URL itself is not a fiscal fact. */
    public static function seal(string $scope,string $url,string $key):string
    {
        self::check(strlen($key)===32&&self::validUrl($url));
        $iv=random_bytes(12);$tag='';
        $ct=openssl_encrypt($url,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,$scope,16);
        self::check(is_string($ct)&&strlen($tag)===16);
        return base64_encode($iv.$tag.$ct);
    }

    public static function unseal(string $scope,string $sealed,string $key):string
    {
        $raw=base64_decode($sealed,true);
        self::check(strlen($key)===32&&is_string($raw)&&strlen($raw)>28&&strlen($raw)<=4124);
        $url=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,
            substr($raw,0,12),substr($raw,12,16),$scope);
        self::check(is_string($url)&&self::validUrl($url));
        return $url;
    }

    /** A rename must also be durable before transport can use this URL. */
    private static function syncDirectory(string $dir):void
    {
        $handle=@fopen($dir,'r');
        self::check($handle!==false);
        try { self::check(function_exists('fsync')&&@fsync($handle)); }
        finally { fclose($handle); }
    }

    public static function resolve(array $context,array $request,\Closure $issue,\Closure $verifyCurrent):string
    {
        self::check(getenv('SIF_ENV')==='development');
        TransitionalCourseChangeDestinationLink::assertScope($context,$request);
        $encoded=getenv('SIF_DEV_COURSE_CHANGE_NOTICE_KEY');
        $key=is_string($encoded)?base64_decode($encoded,true):false;
        self::check(is_string($key)&&strlen($key)===32);
        $dir=dirname(__DIR__,2).'/private/course-change-invitations';
        $base=$dir.'/'.hash('sha256',$context['event']);clearstatcache(true);
        self::check(realpath($dir)===$dir&&is_dir($dir)&&!is_link($dir)&&(fileperms($dir)&0077)===0);
        // A private pre-provisioned directory is enough. Create a stable
        // per-event lock with exclusive creation, never a world-readable
        // handle or a replaced lock on concurrent first delivery.
        $path=$base.'.lock';
        $old=umask(0077);
        try {
            $lock=@fopen($path,'x+b');
        } finally {umask($old);}
        if ($lock===false) {
            clearstatcache(true,$path);
            self::check(is_file($path)&&!is_link($path)&&(fileperms($path)&0077)===0);
            $lock=@fopen($path,'r+b');
        }
        self::check($lock!==false);
        $scope=TransitionalCourseChangeEventBinding::digest(['schema'=>'UC071_NOTICE_INVITATION_V1',
            'request'=>$request,'approval'=>$context['approval_sha256'],'projection'=>$context['projection_sha256'],
            'notice'=>$context['notice_data_sha256']]);
        try {
            self::check(flock($lock,LOCK_EX|LOCK_NB));clearstatcache(true);
            $actual=fstat($lock);$named=lstat($path);
            self::check(is_array($actual)&&is_array($named)&&!is_link($path)
                &&($actual['mode']&0170000)===0100000&&($actual['mode']&0077)===0
                &&$actual['dev']===$named['dev']&&$actual['ino']===$named['ino']&&$actual['nlink']===1);
            // The lock identity must survive a crash before any URL is sent.
            self::syncDirectory($dir);
            $file=$base.'.sealed';
            if (is_file($file)) {
                self::check(!is_link($file)&&(fileperms($file)&0077)===0);
                $raw=@file_get_contents($file,false,null,0,8193);
                self::check(is_string($raw)&&strlen($raw)<=8192);
                $url=self::unseal($scope,$raw,$key);
                self::check($verifyCurrent($url)===true);
                self::syncDirectory($dir);
                return $url;
            }
            self::check(!file_exists($file)&&!is_link($file));
            $url=$issue();
            self::check(is_string($url)&&self::validUrl($url)&&$verifyCurrent($url)===true);
            $sealed=self::seal($scope,$url,$key);
            $tmp=$base.'.'.bin2hex(random_bytes(16)).'.tmp';
            $old=umask(0077);
            try {$f=@fopen($tmp,'xb');} finally {umask($old);}
            self::check($f!==false);
            try {
                self::check(chmod($tmp,0600)&&fwrite($f,$sealed)===strlen($sealed)&&fflush($f)
                    &&function_exists('fsync')&&fsync($f));
                fclose($f);$f=null;
                self::check(rename($tmp,$file));
                $saved=@file_get_contents($file,false,null,0,8193);
                self::check(is_string($saved)&&hash_equals($sealed,$saved));
                self::syncDirectory($dir);
            } finally {
                if (is_resource($f)) fclose($f);
                if (is_file($tmp)) @unlink($tmp);
            }
            return $url;
        } finally { fclose($lock); }
    }
}
