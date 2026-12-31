<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Private independent original paid plan, bound to the confirmed operator
 * intent. Two distinct configured public keys attest the same exact bytes.
 * Internal commercial/funds approval is not additional payer consent. */
final class TransitionalCourseChangeOriginalApproval
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: original course-change approval unavailable');
    }

    private static function key(string $pem):array
    {
        self::check(str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $pem=str_replace('\\n',"\n",$pem);
        $key=@openssl_pkey_get_public($pem);
        self::check($key!==false);
        $details=openssl_pkey_get_details($key);
        self::check(is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048);
        return [$key,$details['rsa']['n']];
    }

    public static function verify(string $json,string $commercial,string $ownership,string $commercialPem,
        string $ownershipPem,string $operation,string $actor,int $now):array
    {
        self::check(strlen($json)<=1048576);
        [$one,$oneN]=self::key($commercialPem);[$two,$twoN]=self::key($ownershipPem);
        self::check($oneN!==$twoN);
        foreach (['COMMERCIAL'=>[$one,$commercial],'OWNERSHIP'=>[$two,$ownership]] as $role=>[$key,$sig]) {
            $bytes=base64_decode($sig,true);
            self::check($bytes!==false&&openssl_verify("SIF/DEV/COURSE_CHANGE/ORIGINAL/1/$role\n".$json,$bytes,$key,OPENSSL_ALGO_SHA256)===1);
        }
        $data=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        self::check(is_array($data)&&count($data)===4&&($data['schema']??null)==='UC071_ORIGINAL_APPROVAL_V1'
            &&is_int($data['issued']??null)&&is_int($data['expires']??null)
            &&$data['issued']<=$now&&$data['expires']>$now&&$data['expires']-$data['issued']<=900
            &&is_array($data['approval']??null));
        $a=$data['approval'];
        self::check(!array_key_exists('event',$a)&&($a['operation_key']??null)===$operation
            &&($a['actor']??null)===$actor&&($a['origin_kind']??null)==='COURSE_CHANGE');
        return $a;
    }

    /** CLI-only intake; independently signed envelope, no local signing key.
     * The owner checks the exact real WEB request and all money/academic proof. */
    public static function publish(string $operation,string $actor,array $record):string
    {
        $commercial=getenv('SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY');
        $ownership=getenv('SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY');
        self::check(is_string($commercial)&&is_string($ownership));
        $verify=static function(array $r,int $now)use($commercial,$ownership,$operation,$actor):array {
            self::check(count($r)===3&&is_string($r['json']??null)&&is_string($r['commercial']??null)
                &&is_string($r['ownership']??null));
            return self::verify($r['json'],$r['commercial'],$r['ownership'],$commercial,$ownership,$operation,$actor,$now);
        };
        return TransitionalCourseChangeEvidenceFile::publish(dirname(__DIR__,2).'/private/course-change-evidence',
            $operation,$record,$verify,2097152);
    }

    public static function withdraw(string $operation):void
    {
        TransitionalCourseChangeEvidenceFile::withdraw(dirname(__DIR__,2).'/private/course-change-evidence',$operation);
    }

    /** Hold the publisher lease for all owner sessions. A fresh signature
     * may renew expiry, but the committed original approval digest cannot
     * change. Reverify expiry on every owner reread. */
    public static function withCurrent(string $operation,string $actor,\Closure $consume):mixed
    {
        return self::withRecord($operation,$actor,static function(\Closure $verify,array $timing)use($operation,$actor,$consume):mixed {
            $verify(time()); // no NEW attempt for a missing/expired signed plan
            $reader=static function(PDO $sif,PDO $web,string $key,string $who)use($verify,$operation,$actor):array {
                self::check($key===$operation&&$who===$actor&&$sif!==$web&&$sif->inTransaction()&&$web->inTransaction());
                return $verify(time());
            };
            return $consume($reader);
        });
    }

    /** CLI-only historical read for independently re-signing a COMMITTED
     * zero-money event. Never use this record for execution. The caller must
     * compare its exact digest against the durable event and also revalidate
     * the live journal. withCurrent() still requires a currently valid record. */
    public static function historicalUnpaidForRenewal(string $operation,string $actor):array
    {
        self::check(PHP_SAPI==='cli');
        return self::withRecord($operation,$actor,static function(\Closure $verify,array $timing):array {
            self::check($timing['issued']<=time());
            $a=$verify($timing['issued']);
            self::check(($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'&&($a['approved']??null)===true);
            return ['approval'=>$a,'issued'=>$timing['issued'],'expires'=>$timing['expires']];
        });
    }

    /** Historical paid approval is only a renewal candidate, never a
     * substitute for withCurrent() in the executor. */
    public static function historicalPaidForRenewal(string $operation,string $actor):array
    {
        self::check(PHP_SAPI==='cli');
        return self::withRecord($operation,$actor,static function(\Closure $verify,array $timing):array {
            self::check($timing['issued']<=time());
            $a=$verify($timing['issued']);
            self::check(($a['schema']??null)!=='UC071_UNPAID_FISCAL_FINAL_V1'&&($a['approved']??null)===true
                &&is_int($a['amounts']['paid']??null)&&$a['amounts']['paid']>0);
            return ['approval'=>$a,'issued'=>$timing['issued'],'expires'=>$timing['expires']];
        });
    }

    /** A publication may have stopped between the two private stores.
     * Return the exact prior signed bytes (even if expired) only to the
     * independent publication workflow, never to an execution reader.
     * A withdrawn, corrupt, busy or unsafe store is not "missing". */
    public static function historicalForPublication(string $operation,string $actor):?array
    {
        self::check(PHP_SAPI==='cli');
        return self::withRecord($operation,$actor,static function(\Closure $verify,array $timing,array $record):array {
            self::check($timing['issued']<=time());
            $a=$verify($timing['issued']);
            self::check(($a['approved']??null)===true);
            return ['approval'=>$a,'issued'=>$timing['issued'],'expires'=>$timing['expires'],'record'=>$record];
        },true);
    }

    private static function withRecord(string $operation,string $actor,\Closure $consume,bool $allowMissing=false):mixed
    {
        self::check(getenv('SIF_ENV')==='development'&&extension_loaded('openssl')
            &&preg_match('/^cc2007:[a-f0-9]{48}$/D',$operation)===1);
        $commercial=getenv('SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY');
        $ownership=getenv('SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY');
        self::check(is_string($commercial)&&is_string($ownership));
        $dir=dirname(__DIR__,2).'/private/course-change-evidence';
        $base=$dir.'/'.hash('sha256',$operation);clearstatcache(true);
        if ($allowMissing&&!file_exists($dir)&&!is_link($dir)) return null;
        self::check(realpath($dir)===$dir&&is_dir($dir)&&!is_link($dir)&&(fileperms($dir)&0077)===0);
        $lockPath=$base.'.lock';$path=$base.'.json';
        self::check(!file_exists($base.'.withdrawn')&&!is_link($base.'.withdrawn'));
        if ($allowMissing&&!file_exists($lockPath)&&!is_link($lockPath)) {
            self::check(!file_exists($path)&&!is_link($path));
            return null;
        }
        $stat=@lstat($lockPath);
        self::check(!is_link($lockPath)&&is_array($stat)&&($stat['mode']&0170000)===0100000
            &&($stat['mode']&0077)===0&&$stat['nlink']===1);
        $lock=@fopen($lockPath,'rb');self::check($lock!==false);
        try {
            $open=fstat($lock);
            self::check(is_array($open)&&$open['dev']===$stat['dev']&&$open['ino']===$stat['ino']
                &&flock($lock,LOCK_SH|LOCK_NB));
            clearstatcache(true);$named=@lstat($lockPath);
            self::check(!is_link($lockPath)&&is_array($named)&&$named['dev']===$open['dev']&&$named['ino']===$open['ino']
                &&!file_exists($base.'.withdrawn')&&!is_link($base.'.withdrawn'));
            if ($allowMissing&&!file_exists($path)&&!is_link($path)) return null;
            self::check(is_file($path)&&!is_link($path)&&(fileperms($path)&0077)===0);
            $raw=@file_get_contents($path,false,null,0,2097153);
            self::check(is_string($raw)&&strlen($raw)<=2097152);
            $record=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            self::check(is_array($record)&&count($record)===3&&is_string($record['json']??null)
                &&is_string($record['commercial']??null)&&is_string($record['ownership']??null));
            $timing=json_decode($record['json'],true,32,JSON_THROW_ON_ERROR);
            self::check(is_array($timing)&&is_int($timing['issued']??null)&&is_int($timing['expires']??null));
            $verify=static fn(int $at):array=>self::verify($record['json'],$record['commercial'],$record['ownership'],
                $commercial,$ownership,$operation,$actor,$at);
            return $consume($verify,['issued'=>$timing['issued'],'expires'=>$timing['expires']],$record);
        } finally { fclose($lock); }
    }
}
