<?php

declare(strict_types=1);

/** Fixed same-environment family endpoints, signed by the authenticated staff session. */
final class SifInternalLateDiscountFamilyClient
{
    private const ROUTES=[
        'scope'=>'/api/late-discount/family-scope.php',
        'allocation'=>'/api/late-discount/family-fiscal-allocation.php',
        'fiscal'=>'/api/late-discount/family-fiscal-command.php',
        'payer-review'=>'/api/late-discount/family-payer-review.php',
        'payer-allocation'=>'/api/late-discount/family-payer-allocation.php',
        'settlement-preview'=>'/api/late-discount/family-settlement-preview.php',
        'settle-credit'=>'/api/late-discount/family-settle-credit.php',
        'settle-refund'=>'/api/late-discount/family-settle-refund.php',
        'notification-contact'=>'/api/late-discount/family-notification-contact.php',
        'notification-recovery'=>'/api/late-discount/family-reconcile-notification.php',
    ];
    public function __construct(private string $key,private string $secret)
    {
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)||strlen($secret)<32||preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$key)!==1)throw new RuntimeException('UC090_FAMILY_TRANSPORT_DISABLED',503);
    }
    public function prepare(string $route,string $actor,array $roles,array $payload):array
    {
        $path=self::ROUTES[$route]??null;
        if($path===null||preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1||$roles===[]||!array_is_list($roles))throw new InvalidArgumentException('UC090_FAMILY_TRANSPORT_INVALID',422);
        foreach($roles as $role)if(!is_string($role)||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1)throw new RuntimeException('UC090_FAMILY_ROLE_INVALID',403);
        $joined=implode(',',array_values(array_unique($roles)));
        if(strlen($joined)>500)throw new RuntimeException('UC090_FAMILY_ROLE_INVALID',403);
        $body=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if(strlen($body)>(in_array($route,['scope','payer-review'],true)?2048:
            (($route==='payer-allocation' && ($payload['action']??null)==='mandate-open')
                ?3000000:($route==='notification-contact'?3000000:65536))))throw new InvalidArgumentException('UC090_FAMILY_REQUEST_TOO_LARGE',422);
        $b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);$h=bin2hex($b);
        $request=substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
        $time=(string)time();$signature=hash_hmac('sha256',implode("\n",['POST',$path,$time,$request,$actor,$joined,hash('sha256',$body)]),$this->secret);
        return ['path'=>$path,'body'=>$body,'headers'=>['Content-Type: application/json; charset=utf-8','Accept: application/json',
            'X-SIF-Key-Id: '.$this->key,'X-SIF-Timestamp: '.$time,'X-SIF-Request-Id: '.$request,
            'X-SIF-Actor-Id: '.$actor,'X-SIF-Actor-Roles: '.$joined,'X-SIF-Signature: '.$signature]];
    }
    public function call(string $route,string $actor,array $roles,array $payload):array
    {
        $r=$this->prepare($route,$actor,$roles,$payload);
        if(!function_exists('curl_init'))throw new RuntimeException('UC090_FAMILY_HTTPS_UNAVAILABLE',503);
        $curl=curl_init((getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat' : 'https://pay-dev.prisma.cat').$r['path']);
        if($curl===false)throw new RuntimeException('UC090_FAMILY_HTTPS_UNAVAILABLE',503);
        $answer='';
        try{
            if(!curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$r['body'],CURLOPT_HTTPHEADER=>$r['headers'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>60,CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$answer):int{
                    if(strlen($answer)+strlen($chunk)>262144)return 0;$answer.=$chunk;return strlen($chunk);
                }])||curl_exec($curl)===false)throw new RuntimeException('UC090_FAMILY_ACK_UNKNOWN_USE_SAME_CASE',503);
            $code=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$json=json_decode($answer,true,32,JSON_THROW_ON_ERROR);
            if($code!==200||!is_array($json)||($json['ok']??null)!==true||!is_array($json['result']??null))throw new RuntimeException('UC090_FAMILY_REVIEW_REQUIRED',in_array($code,[401,403,409,422,503],true)?$code:503);
            return $json['result'];
        }finally{curl_close($curl);}
    }
}
