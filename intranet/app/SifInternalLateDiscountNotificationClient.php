<?php

declare(strict_types=1);

/** Staff-only fixed destination. Does not send customer email or move money. */
final class SifInternalLateDiscountNotificationClient
{
    private const PATH='/api/late-discount/reconcile-notification.php';

    public function __construct(private string $key,private string $secret)
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || strlen($secret)<32
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$key)!==1) {
            throw new RuntimeException('UC090_NOTIFICATION_RECOVERY_DISABLED',503);
        }
    }

    public function prepare(string $actor,array $roles,array $payload):array
    {
        if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1
            || $roles===[] || !array_is_list($roles)
            || !in_array($payload['action']??null,['inspect','preview','confirm'],true)) {
            throw new InvalidArgumentException('UC090_NOTIFICATION_RECOVERY_INVALID',422);
        }
        foreach($roles as $role) if(!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
            throw new RuntimeException('UC090_NOTIFICATION_RECOVERY_ROLE_INVALID',403);
        }
        $joined=implode(',',array_values(array_unique($roles)));
        if(strlen($joined)>500) throw new RuntimeException('UC090_NOTIFICATION_RECOVERY_ROLE_INVALID',403);
        $body=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if(strlen($body)>4096) throw new InvalidArgumentException('UC090_NOTIFICATION_RECOVERY_TOO_LARGE',422);
        $bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&15)|64);$bytes[8]=chr((ord($bytes[8])&63)|128);
        $h=bin2hex($bytes);$request=substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
        $at=(string)time();
        $signature=hash_hmac('sha256',implode("\n",['POST',self::PATH,$at,$request,$actor,$joined,hash('sha256',$body)]),$this->secret);
        return ['body'=>$body,'headers'=>['Content-Type: application/json; charset=utf-8','Accept: application/json',
            'X-SIF-Key-Id: '.$this->key,'X-SIF-Timestamp: '.$at,'X-SIF-Request-Id: '.$request,
            'X-SIF-Actor-Id: '.$actor,'X-SIF-Actor-Roles: '.$joined,'X-SIF-Signature: '.$signature]];
    }

    public function call(string $actor,array $roles,array $payload):array
    {
        $request=$this->prepare($actor,$roles,$payload);
        if(!function_exists('curl_init')) throw new RuntimeException('UC090_RECOVERY_HTTPS_UNAVAILABLE',503);
        $curl=curl_init((getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat' : 'https://pay-dev.prisma.cat').self::PATH);
        if($curl===false) throw new RuntimeException('UC090_RECOVERY_HTTPS_UNAVAILABLE',503);
        $answer='';
        try {
            if(!curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],
                CURLOPT_HTTPHEADER=>$request['headers'],CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$answer):int{
                    if(strlen($answer)+strlen($chunk)>8192)return 0;
                    $answer.=$chunk;return strlen($chunk);
                }]) || curl_exec($curl)===false) throw new RuntimeException('UC090_RECOVERY_ACK_UNKNOWN',503);
            $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            $decoded=json_decode($answer,true,16,JSON_THROW_ON_ERROR);
            if($status!==200 || !is_array($decoded) || ($decoded['ok']??null)!==true
                || !is_array($decoded['result']??null)) {
                throw new RuntimeException('UC090_RECOVERY_REVIEW_REQUIRED',in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            return $decoded['result'];
        } finally {curl_close($curl);}
    }
}
