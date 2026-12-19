<?php
declare(strict_types=1);

/** Independent commercial/fiscal preparation evidence. A public key and
 * private file publisher are provisioned by the responsible service, never
 * by an operator or the browser. The signature domain cannot authorize a
 * cancellation or a monetary transfer. No receipt consent is requested. */
final class IntranetCourseChangePreparationEvidence
{
    private static function guard(bool $ok):void
    {
        if (!$ok) throw new DomainException('REVIEW: independent preparation evidence unavailable');
    }

    /** Testable verification. Production caller supplies only the configured key. */
    public static function verify(array $request,string $json,string $signature,string $pem,int $now):array
    {
        self::guard(strlen($json)<=65536&&str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $key=@openssl_pkey_get_public($pem);
        self::guard($key!==false);
        $details=openssl_pkey_get_details($key);
        $sig=base64_decode($signature,true);
        self::guard(is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048
            &&$sig!==false&&openssl_verify("PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n".$json,$sig,$key,OPENSSL_ALGO_SHA256)===1);
        $data=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        self::guard(is_array($data)&&count($data)===4&&($data['schema']??null)==='UC071_PREPARATION_APPROVAL_V1'
            &&is_int($data['issued']??null)&&is_int($data['expires']??null)
            &&$data['issued']<=$now&&$data['expires']>$now&&$data['expires']-$data['issued']<=900
            &&is_array($data['approval']??null));
        $a=$data['approval'];
        self::guard(($a['origin']??null)===(int)$request['source_id']
            &&($a['source_idpag']??null)===(int)$request['source_idpag']
            &&($a['actor']??null)===$request['actor']
            &&($a['operation_key']??null)===$request['operation_key']
            &&($a['request_input_hash']??null)===$request['input_hash']);
        return $a;
    }

    /** Hold a shared publisher lock through the producer's commit. Publisher
     * replacement/withdrawal must use the same stable lock with LOCK_EX.
     * Always verify again whenever the owner rereads its current approval. */
    public static function withApproval(array $request,Closure $operation):mixed
    {
        self::guard(getenv('SIF_ENV')==='development'&&extension_loaded('openssl'));
        $pem=getenv('INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
        self::guard(is_string($pem));
        $dir=dirname(__DIR__).'/private/course-change-evidence';
        $base=$dir.'/'.hash('sha256',$request['operation_key']);
        clearstatcache(true);
        self::guard(realpath($dir)===$dir&&is_file($base.'.lock')&&!is_link($base.'.lock'));
        $lock=@fopen($base.'.lock','rb');
        self::guard($lock!==false);
        try {
            self::guard(flock($lock,LOCK_SH|LOCK_NB));
            clearstatcache(true);
            $path=$base.'.json';
            self::guard(is_file($path)&&!is_link($path));
            $raw=@file_get_contents($path,false,null,0,131073);
            self::guard(is_string($raw)&&strlen($raw)<=131072);
            $record=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            self::guard(is_array($record)&&count($record)===2&&is_string($record['json']??null)
                &&is_string($record['signature']??null));
            $read=static fn():array=>self::verify($request,$record['json'],$record['signature'],$pem,time());
            $read();
            return $operation($read);
        } finally { fclose($lock); }
    }
}
