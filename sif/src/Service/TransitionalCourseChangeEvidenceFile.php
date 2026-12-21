<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;
/** Private atomic publication of externally signed UC071 evidence.
 * This class cannot sign a plan or confer a payment/channel authorization.
 * The two deployments have separate private stores and keys. */
final class TransitionalCourseChangeEvidenceFile
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: course-change evidence publication refused');
    }

    private static function syncDirectory(string $dir):void
    {
        $h=@fopen($dir,'r');self::check($h!==false);
        try {self::check(function_exists('fsync')&&@fsync($h));} finally {fclose($h);}
    }

    private static function file(string $path):bool
    {
        clearstatcache(true,$path);
        return is_file($path)&&!is_link($path)&&(fileperms($path)&0077)===0;
    }

    private static function base(string $dir,string $operation):string
    {
        self::check(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'
            &&preg_match('/^cc2007:[a-f0-9]{48}$/D',$operation)===1
            &&realpath($dir)===$dir&&is_dir($dir)&&!is_link($dir)&&(fileperms($dir)&0077)===0);
        return $dir.'/'.hash('sha256',$operation);
    }

    private static function lock(string $base):mixed
    {
        $path=$base.'.lock';
        $old=umask(0077);
        try {
            // Create only once. Never unlink or replace a stable lock inode.
            $h=@fopen($path,'x+b');
            if ($h===false) {
                self::check(self::file($path));
                $h=@fopen($path,'r+b');
            }
            self::check($h!==false);
        } finally {umask($old);}
        try {
            self::check(self::file($path)&&flock($h,LOCK_EX|LOCK_NB));
            $open=fstat($h);$named=stat($path);
            self::check(is_array($open)&&is_array($named)&&$open['ino']===$named['ino']&&$open['dev']===$named['dev']);
            return $h;
        } catch (\Throwable $e) {fclose($h);throw $e;}
    }

    private static function envelope(array $record):array
    {
        self::check(is_string($record['json']??null));
        $e=json_decode($record['json'],true,32,JSON_THROW_ON_ERROR);
        self::check(is_array($e)&&is_int($e['issued']??null)&&is_int($e['expires']??null));
        return $e;
    }

    private static function digest(array $a):string
    {
        $sort=static function(array &$v)use(&$sort):void {
            if (!array_is_list($v)) ksort($v,SORT_STRING);
            foreach ($v as &$x) if (is_array($x)) $sort($x);
            unset($x);
        };
        $sort($a);
        return hash('sha256',json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    /** Verify current authority; historical signature is checked at issuance
     * only to compare immutable original content, never to authorize execution. */
    public static function publish(string $dir,string $operation,array $record,\Closure $verify,int $limit):string
    {
        $base=self::base($dir,$operation);$lock=self::lock($base);
        try {
            $file=$base.'.json';$withdrawn=$base.'.withdrawn';
            clearstatcache(true);
            self::check(!file_exists($withdrawn)&&!is_link($withdrawn));
            $now=time();$approval=$verify($record,$now);self::check(is_array($approval));
            $incoming=self::envelope($record);$digest=self::digest($approval);
            $raw=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
            self::check(strlen($raw)<=$limit);
            if (file_exists($file)||is_link($file)) {
                self::check(self::file($file));
                $previous=@file_get_contents($file,false,null,0,$limit+1);
                self::check(is_string($previous)&&strlen($previous)<=$limit);
                $old=json_decode($previous,true,8,JSON_THROW_ON_ERROR);
                self::check(is_array($old));
                $envelope=self::envelope($old);
                $prior=$verify($old,$envelope['issued']);
                self::check(is_array($prior)&&self::digest($prior)===$digest);
                if (hash_equals($previous,$raw)) {self::syncDirectory($dir);return $digest;}
                // Renew only. Do not silently roll back timing or replace the
                // original independently approved intent, even after expiry.
                self::check($incoming['issued']>=$envelope['issued']&&$incoming['expires']>$envelope['expires']);
            }
            $tmp=$base.'.'.bin2hex(random_bytes(16)).'.tmp';
            $mask=umask(0077);
            try {$h=@fopen($tmp,'xb');} finally {umask($mask);}
            self::check($h!==false);
            try {
                self::check(chmod($tmp,0600)&&fwrite($h,$raw)===strlen($raw)&&fflush($h)
                    &&function_exists('fsync')&&fsync($h));
                fclose($h);$h=null;
                self::check(rename($tmp,$file)&&self::file($file));
                $saved=@file_get_contents($file,false,null,0,$limit+1);
                self::check(is_string($saved)&&hash_equals($saved,$raw));
                self::syncDirectory($dir);
            } finally {
                if (is_resource($h)) fclose($h);
                if (is_file($tmp)) @unlink($tmp);
            }
            return $digest;
        } finally {fclose($lock);}
    }

    /** Preserve revoked bytes for reconciliation and never re-publish over a
     * withdrawal. The original owner must explicitly reconcile a blocked intent;
     * this utility cannot create another operation key. */
    public static function withdraw(string $dir,string $operation):void
    {
        $base=self::base($dir,$operation);$lock=self::lock($base);
        try {
            $file=$base.'.json';$withdrawn=$base.'.withdrawn';
            if (self::file($withdrawn)) {
                self::check(!file_exists($file)&&!is_link($file));
                self::syncDirectory($dir);return;
            }
            self::check(!file_exists($withdrawn)&&!is_link($withdrawn)&&self::file($file)
                &&rename($file,$withdrawn)&&self::file($withdrawn));
            self::syncDirectory($dir);
        } finally {fclose($lock);}
    }
}
