<?php
declare(strict_types=1);

/** Owner-only, signed INTRANET→PAY administrative action; no browser secret. */
final class SifInternalUc020bGrantAdminClient
{
    private const PATH='/api/discount-evidence/grants.php';
    private const URLS = [
        'development' => 'https://pay-dev.prisma.cat/api/discount-evidence/grants.php',
        'preproduction' => 'https://pay-pre.prisma.cat/api/discount-evidence/grants.php',
    ];
    public function __construct(private string $keyId,private string $secret)
    {
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED')!=='1'
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)!==1
            || strlen($secret)<32){
            throw new RuntimeException('UC020b owner grant client unavailable.',503);
        }
    }
    /** @return array{body:string,headers:list<string>} */
    public function prepare(string $actor,array $roles,array $payload):array
    {
        if(preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1||$roles===[]){
            throw new RuntimeException('UC020b owner identity unavailable.',401);
        }
        $accepted=[];
        foreach($roles as $role){
            if(!is_string($role)||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1){
                throw new RuntimeException('UC020b owner roles invalid.',401);
            }
            $accepted[$role]=true;
        }
        $joined=implode(',',array_keys($accepted));
        if(strlen($joined)>500)throw new RuntimeException('UC020b owner role header invalid.',401);
        $json=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(strlen($json)>4096)throw new RuntimeException('UC020b owner payload too large.',422);
        $nonce=random_bytes(16);
        $nonce[6]=chr((ord($nonce[6])&15)|64);
        $nonce[8]=chr((ord($nonce[8])&63)|128);
        $requestId=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($nonce),4));
        $ts=(string)time();
        $canonical=implode("\n",['POST',self::PATH,$ts,$requestId,$actor,$joined,hash('sha256',$json)]);
        return ['body'=>$json,'headers'=>[
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json','X-SIF-Key-Id: '.$this->keyId,
            'X-SIF-Timestamp: '.$ts,'X-SIF-Request-Id: '.$requestId,
            'X-SIF-Actor-Id: '.$actor,'X-SIF-Actor-Roles: '.$joined,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }

    public function call(string $actor,array $roles,array $payload):array
    {
        $request=$this->prepare($actor,$roles,$payload);
        if(!function_exists('curl_init'))throw new RuntimeException('UC020b owner transport unavailable.',503);
        $ch=curl_init(self::URLS[(string)getenv('SIF_ENV')]
            ?? throw new RuntimeException('UC020b owner environment unavailable.',503));
        if($ch===false)throw new RuntimeException('UC020b owner transport unavailable.',503);
        $response='';
        try{
            if(curl_setopt_array($ch,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],
                CURLOPT_HTTPHEADER=>$request['headers'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response):int{
                    if(strlen($response)+strlen($chunk)>4096)return 0;
                    $response.=$chunk;return strlen($chunk);
                },
            ])!==true || curl_exec($ch)===false){
                throw new RuntimeException('UC020b owner transport uncertain; inspect result before retry.',503);
            }
            $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            try{$json=json_decode($response,true,8,JSON_THROW_ON_ERROR);}
            catch(JsonException $e){throw new RuntimeException('UC020b owner response invalid.',503);}
            if($status!==200||!is_array($json)||($json['ok']??null)!==true
                || !is_array($json['result']??null)){
                throw new RuntimeException('UC020b owner action not confirmed.',
                    in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            return $json['result'];
        }finally{curl_close($ch);}
    }
}
