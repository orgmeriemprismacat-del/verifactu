<?php
declare(strict_types=1);

/** Restricted WEB→PAY read-only HMAC client for UC111 holder balance. */
final class SifNoviceHolderBalanceClient
{
    public static function assertOrigin(string $origin,string $environment):void
    {
        $host=match($environment){
            'development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat',
            'production'=>'pay.prisma.cat',default=>'',
        };
        $parts=parse_url($origin);
        if($host===''||!is_array($parts)||($parts['scheme']??null)!=='https'
            ||($parts['host']??null)!==$host||isset($parts['port'])||isset($parts['user'])
            ||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])
            ||!in_array($parts['path']??'', ['', '/'],true)
            ||str_contains($origin,'\\')||preg_match('/[\x00-\x20]/',$origin)) {
            throw new RuntimeException('UC111_BALANCE_PAY_ORIGIN_INVALID',503);
        }
    }

    public function read(int $idInsc):array
    {
        if(getenv('SIF_NOVICE_HOLDER_BALANCE_ENABLED')!=='1') {
            throw new RuntimeException('UC111_BALANCE_SIF_DISABLED',503);
        }
        if($idInsc<1)throw new InvalidArgumentException('UC111_BALANCE_INVALID',422);
        $base=trim((string)getenv('SIF_INTERNAL_API_BASE_URL'));
        self::assertOrigin($base,(string)getenv('SIF_ENV'));
        $keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret=getenv('SIF_INTERNAL_API_SECRET');
        if($keyId===''||!is_string($secret)||strlen($secret)<32
            ||!function_exists('curl_init'))throw new RuntimeException('UC111_BALANCE_SIF_UNAVAILABLE',503);
        $path='/api/novice-promotion/holder-balance.php';
        $body=json_encode(['action'=>'holder_balance','id_insc'=>$idInsc],JSON_THROW_ON_ERROR);
        $bytes=random_bytes(16);
        $bytes[6]=chr((ord($bytes[6])&0x0f)|0x40);
        $bytes[8]=chr((ord($bytes[8])&0x3f)|0x80);
        $v=bin2hex($bytes);
        $requestId=substr($v,0,8).'-'.substr($v,8,4).'-'.substr($v,12,4).'-'.substr($v,16,4).'-'.substr($v,20);
        $actor='web-novice-holder-balance';
        $roles='NOVICE_HOLDER_READ_CHANNEL';
        $timestamp=(string)time();
        $canonical=implode("\n",['POST',$path,$timestamp,$requestId,$actor,$roles,hash('sha256',$body)]);
        $signature=hash_hmac('sha256',$canonical,$secret);
        $curl=curl_init(rtrim($base,'/').$path);
        if($curl===false)throw new RuntimeException('UC111_BALANCE_SIF_UNAVAILABLE',503);
        $reply='';
        try{
            if (!curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_HTTPHEADER=>[
                    'Content-Type: application/json','Accept: application/json',
                    'X-SIF-Key-Id: '.$keyId,'X-SIF-Timestamp: '.$timestamp,
                    'X-SIF-Request-Id: '.$requestId,'X-SIF-Actor-Id: '.$actor,
                    'X-SIF-Actor-Roles: '.$roles,'X-SIF-Signature: '.$signature,
                ],
                CURLOPT_WRITEFUNCTION=>static function($handle,string $piece)use(&$reply):int{
                    if(strlen($reply)+strlen($piece)>32768)return 0;
                    $reply.=$piece;return strlen($piece);
                },
            ])) throw new RuntimeException('UC111_BALANCE_SIF_UNAVAILABLE',503);
            if(defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS')){
                if (!curl_setopt($curl,CURLOPT_PROTOCOLS,CURLPROTO_HTTPS)) {
                    throw new RuntimeException('UC111_BALANCE_SIF_UNAVAILABLE',503);
                }
            }
            $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            if($ok===false||$status!==200)throw new RuntimeException('UC111_BALANCE_SIF_UNAVAILABLE',503);
        }finally{curl_close($curl);}
        $data=json_decode($reply,true);
        if(!is_array($data)||($data['ok']??null)!==true||!is_array($data['balance']??null)){
            throw new RuntimeException('UC111_BALANCE_SIF_UNAVAILABLE',503);
        }
        return $data['balance'];
    }
}
