<?php
declare(strict_types=1);

/** Case lookup only: separate route from the private document content API. */
final class Uc116CaseLookupClient
{
    private const PATH='/api/discount-evidence/case.php';
    private string $url;

    public function __construct(private string $keyId, private string $secret, private string $env)
    {
        $hosts=['development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat'];
        if (!isset($hosts[$env]) || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $keyId)
            || strlen($secret)<32) {
            throw new \RuntimeException('UC116_CASE_LOOKUP_CONFIGURATION_UNAVAILABLE',503);
        }
        $this->url='https://'.$hosts[$env].self::PATH;
    }

    public static function fromEnvironment(): self
    {
        return new self((string)(getenv('SIF_UC116_INTR_KEY_ID')?:''),
            (string)(getenv('SIF_UC116_INTR_SECRET')?:''),
            (string)(getenv('SIF_ENV')?:''));
    }

    public function prepare(string $actor,array $roles,array $payload): array
    {
        if (!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor) || $roles===[]) {
            throw new \RuntimeException('UC116_CASE_LOOKUP_IDENTITY_INVALID',401);
        }
        $roles=array_values(array_unique(array_map(
            static fn($role):string => strtoupper(trim((string)$role)), $roles
        )));
        foreach ($roles as $role) {
            if (!preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)) {
                throw new \RuntimeException('UC116_CASE_LOOKUP_ROLE_INVALID',401);
            }
        }
        if (!in_array($payload['action']??null,['lookup','list'],true)) {
            throw new \InvalidArgumentException('UC116_CASE_ACTION_INVALID');
        }
        $body=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($body)>4096 || strlen(implode(',',$roles))>500) {
            throw new \InvalidArgumentException('UC116_CASE_REQUEST_INVALID');
        }
        $nonce=random_bytes(16);
        $nonce[6]=chr((ord($nonce[6])&15)|64);
        $nonce[8]=chr((ord($nonce[8])&63)|128);
        $uuid=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($nonce),4));
        $time=(string)time();
        $joined=implode(',',$roles);
        $canonical=implode("\n",['POST',self::PATH,$time,$uuid,$actor,$joined,hash('sha256',$body)]);
        return ['url'=>$this->url,'body'=>$body,'headers'=>[
            'Content-Type: application/json','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,'X-SIF-Timestamp: '.$time,
            'X-SIF-Request-Id: '.$uuid,'X-SIF-Actor-Id: '.$actor,
            'X-SIF-Actor-Roles: '.$joined,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }

    public function call(string $actor,array $roles,array $payload): array
    {
        $prepared=$this->prepare($actor,$roles,$payload);
        if (!function_exists('curl_init')) throw new \RuntimeException('UC116_CASE_TRANSPORT_UNAVAILABLE',503);
        $handle=curl_init($prepared['url']);
        if ($handle===false) throw new \RuntimeException('UC116_CASE_TRANSPORT_UNAVAILABLE',503);
        $body='';
        try {
            curl_setopt_array($handle,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$prepared['body'],
                CURLOPT_HTTPHEADER=>$prepared['headers'],CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($resource,string $chunk)use(&$body):int {
                    if (strlen($body)+strlen($chunk)>100000) return 0;
                    $body.=$chunk;return strlen($chunk);
                },
            ]);
            if (curl_exec($handle)===false || (int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE)!==200) {
                throw new \RuntimeException('UC116_CASE_LOOKUP_UNCONFIRMED',503);
            }
            $decoded=json_decode($body,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || ($decoded['ok']??false)!==true
                || !is_array($decoded['result']??null)) {
                throw new \RuntimeException('UC116_CASE_LOOKUP_UNCONFIRMED',503);
            }
            return $decoded['result'];
        }catch(\JsonException $error) {
            throw new \RuntimeException('UC116_CASE_RESPONSE_INVALID',503);
        }finally {curl_close($handle);}
    }
}