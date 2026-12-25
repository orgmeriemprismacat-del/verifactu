<?php
declare(strict_types=1);

/** Private signed HTTPS owner. No database or direct UPDATE fallback. */
final class IntranetMoodleIdentityOwner
{
    private static function config(string $campus):array
    {
        if (!in_array($campus,['CURRENT','OLD'],true)||getenv('SIF_ENV')!=='development') self::fail();
        $prefix='INTRA_MOODLE_IDENTITY_'.$campus.'_DEV_';
        $url=getenv($prefix.'URL');$key=getenv($prefix.'SECRET');$site=getenv($prefix.'SITE_SHA256');
        $parts=is_string($url)?parse_url($url):false;
        if (!is_array($parts)||($parts['scheme']??null)!=='https'||empty($parts['host'])
            ||(isset($parts['user'])||isset($parts['pass']))||isset($parts['query'])||isset($parts['fragment'])
            ||!str_ends_with($parts['path']??'','/local/prismaidentity/identity.php')
            ||!is_string($key)||strlen($key)<32||!is_string($site)||preg_match('/^[a-f0-9]{64}$/D',$site)!==1) self::fail();
        return [$url,$key,$site];
    }
    private static function fail():never {throw new RuntimeException('Propietari Moodle DEV no disponible o pendent de conciliació.',503);}
    private static function call(string $campus,array $payload):array
    {
        [$url,$key,$site]=self::config($campus);
        $payload=['site'=>$site,'campus'=>$campus]+$payload;
        $body=json_encode($payload,JSON_THROW_ON_ERROR);$stamp=(string)time();
        $sig=hash_hmac('sha256',"identity-v1\n".$stamp."\n".$body,$key);
        if (!function_exists('curl_init')) self::fail();
        $ch=curl_init($url);$responseMac=null;$response='';
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Prisma-Timestamp: '.$stamp,'X-Prisma-Signature: '.$sig],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>($payload['action']==='inspect'?5:20),CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION=>static function($ch,string $line) use (&$responseMac):int {
                if (stripos($line,'X-Prisma-Response:')===0) $responseMac=trim(substr($line,18));
                return strlen($line);
            },CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$response):int {
                if(strlen($response)+strlen($chunk)>16384)return 0;
                $response.=$chunk;return strlen($chunk);
            }]);
        try {$ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);}
        finally {curl_close($ch);}
        if ($ok!==true||$status!==200||!is_string($responseMac)
            ||!hash_equals(hash_hmac('sha256',"identity-response-v1\n".hash('sha256',$body)."\n".$response,$key),$responseMac)) self::fail();
        $r=json_decode($response,true,16,JSON_THROW_ON_ERROR);
        if (($r['ok']??null)!==true||($r['site']??null)!==$site||($r['campus']??null)!==$campus||!is_array($r['result']??null)) self::fail();
        return $r['result'];
    }
    public static function inspect(string $campus,string $username,string $email):array
    {
        $r=self::call($campus,['action'=>'inspect','username'=>$username,'email'=>$email]);
        if (!is_array($r['accounts']??null)||!is_array($r['duplicates']??null)||count($r['accounts'])>2||count($r['duplicates'])>2) self::fail();
        return $r;
    }
    public static function fingerprint(array $account):string
    {
        $profile=[];
        foreach (['id','username','email','auth','deleted','suspended','mnethostid','timemodified','idnumber','local_host'] as $field) {
            if (!is_string($account[$field]??null)) self::fail();
            $profile[$field]=$account[$field];
        }
        return hash('sha256',json_encode($profile,JSON_THROW_ON_ERROR));
    }
    public static function site(string $campus):string {return self::config($campus)[2];}
    public static function apply(string $campus,string $username,string $email,string $accountId,string $fingerprint,string $operation,string $expectedSite):void
    {
        if (self::site($campus)!==$expectedSite) self::fail();
        $payload=['action'=>'apply','username'=>$username,'email'=>$email,'account_id'=>$accountId,
            'expected_fingerprint'=>$fingerprint,'operation_id'=>$operation];
        $r=self::call($campus,$payload);
        $canonical=['site'=>$expectedSite,'campus'=>$campus]+$payload;
        if (($r['state']??null)!=='DONE'||($r['operation_id']??null)!==$operation||($r['account_id']??null)!==$accountId
            ||($r['request_sha256']??null)!==hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR))) self::fail();
    }
}
