<?php
declare(strict_types=1);

/** Private Moodle-verified portal -> PAY/SIF acceptance transport. */
final class Uc116PortalOfferClient
{
    private const PATH='/api/discount-evidence/offer-accept.php';
    private string $url;
    public function __construct(
        private string $keyId, private string $secret, private string $actor,
        private string $role, private string $environment
    ) {
        $hosts=['development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat'];
        if (!isset($hosts[$environment])
            || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)
            || strlen($secret)<32
            || !preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)
            || !preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)) {
            throw new RuntimeException('UC116_PORTAL_TRANSPORT_UNAVAILABLE',503);
        }
        $this->url='https://'.$hosts[$environment].self::PATH;
    }
    public static function fromEnvironment(): self
    {
        return new self((string)(getenv('SIF_UC116_PORTAL_KEY_ID')?:''),
            (string)(getenv('SIF_UC116_PORTAL_SECRET')?:''),
            (string)(getenv('SIF_UC116_PORTAL_ACTOR')?:''),
            (string)(getenv('SIF_UC116_PORTAL_ROLE')?:''),
            (string)(getenv('SIF_ENV')?:''));
    }
    public function prepare(array $principal,int $idInsc,int $idpag,string $requestId):array
    {
        if ($idInsc<1||$idpag<1
            || !is_string($principal['origin']??null)
            || !is_string($principal['user_id']??null)
            || !preg_match('/^[1-9][0-9]*$/D',$principal['user_id'])
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$requestId)) {
            throw new InvalidArgumentException('UC116_PORTAL_ACCEPTANCE_CONTEXT_INVALID');
        }
        $claims=['action'=>'accept','id_insc'=>$idInsc,'idpag'=>$idpag,
            'moodle_origin'=>$principal['origin'],
            'moodle_user_id'=>$principal['user_id'],'request_id'=>$requestId];
        $body=json_encode($claims,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(strlen($body)>4096)throw new InvalidArgumentException('UC116_PORTAL_REQUEST_TOO_LARGE');
        $nonce=random_bytes(16);$nonce[6]=chr((ord($nonce[6])&15)|64);$nonce[8]=chr((ord($nonce[8])&63)|128);
        $uuid=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($nonce),4));
        $timestamp=(string)time();
        $canonical=implode("\n",['POST',self::PATH,$timestamp,$uuid,$this->actor,$this->role,
            hash('sha256',$body)]);
        return ['url'=>$this->url,'body'=>$body,'headers'=>[
            'Content-Type: application/json','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,'X-SIF-Timestamp: '.$timestamp,
            'X-SIF-Request-Id: '.$uuid,'X-SIF-Actor-Id: '.$this->actor,
            'X-SIF-Actor-Roles: '.$this->role,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }
    public function accept(array $principal,int $idInsc,int $idpag,string $requestId):array
    {
        $p=$this->prepare($principal,$idInsc,$idpag,$requestId);
        if(!function_exists('curl_init'))throw new RuntimeException('UC116_PORTAL_TRANSPORT_UNAVAILABLE',503);
        $c=curl_init($p['url']);if($c===false)throw new RuntimeException('UC116_PORTAL_TRANSPORT_UNAVAILABLE',503);
        $body='';
        try {
            curl_setopt_array($c,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$p['body'],CURLOPT_HTTPHEADER=>$p['headers'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$body):int {
                    if(strlen($body)+strlen($chunk)>65536)return 0;
                    $body.=$chunk;return strlen($chunk);
                },
            ]);
            if(curl_exec($c)===false||curl_getinfo($c,CURLINFO_RESPONSE_CODE)!==200) {
                throw new RuntimeException('UC116_PORTAL_ACCEPTANCE_UNCONFIRMED',503);
            }
            $data=json_decode($body,true,8,JSON_THROW_ON_ERROR);
            if(!is_array($data)||($data['ok']??null)!==true||!is_array($data['result']??null)
                || ($data['result']['state']??null)!=='ACCEPTED'
                || ($data['result']['applied']??null)!==true) {
                throw new RuntimeException('UC116_PORTAL_ACCEPTANCE_UNCONFIRMED',503);
            }
            return $data['result'];
        }catch(JsonException $e) {
            throw new RuntimeException('UC116_PORTAL_RESPONSE_INVALID',503);
        }finally{curl_close($c);}
    }
}