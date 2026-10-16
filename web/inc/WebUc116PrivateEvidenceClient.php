<?php

declare(strict_types=1);

/** WEB backend only. Never expose the shared HMAC credential in JavaScript. */
final class WebUc116PrivateEvidenceClient
{
    private string $base;
    private string $role;
    private string $actor;
    private string $keyId;
    private string $secret;

    public function __construct(array $environment)
    {
        $env = strtolower(trim((string)($environment['env'] ?? '')));
        $hosts = [
            'development' => 'pay-dev.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
        ];
        if (!isset($hosts[$env])) throw new RuntimeException('UC116_WEB_ENV_NOT_SUPPORTED');
        $this->base = 'https://' . $hosts[$env];
        $this->role = (string)($environment['role'] ?? '');
        $this->actor = (string)($environment['actor'] ?? '');
        $this->keyId = (string)($environment['key_id'] ?? '');
        $this->secret = (string)($environment['secret'] ?? '');
        if (!preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$this->role)
            || !preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$this->actor)
            || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$this->keyId)
            || strlen($this->secret)<32) throw new RuntimeException('UC116_WEB_KEY_NOT_CONFIGURED');
    }

    /** Deterministic canonical contract with fresh transport nonce for unit tests. */
    public function prepare(string $action, array $payload): array
    {
        if (!in_array($action,['provision','submit'],true)) throw new InvalidArgumentException('UC116_INVALID_ACTION');
        $path = $action==='provision'
            ? '/api/discount-evidence/provision.php'
            : '/api/discount-evidence/manage.php';
        $payload['action']=$action;
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($body) > 3000000) throw new InvalidArgumentException('UC116_WEB_PAYLOAD_TOO_LARGE');
        $nonce=random_bytes(16);$nonce[6]=chr((ord($nonce[6])&0x0f)|0x40);$nonce[8]=chr((ord($nonce[8])&0x3f)|0x80);
        $uuid=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($nonce),4));
        $time=(string)time();
        $canonical=implode("\n",['POST',$path,$time,$uuid,$this->actor,$this->role,hash('sha256',$body)]);
        return ['path'=>$path,'body'=>$body,'headers'=>[
            'Content-Type: application/json','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,
            'X-SIF-Timestamp: '.$time,
            'X-SIF-Request-Id: '.$uuid,
            'X-SIF-Actor-Id: '.$this->actor,
            'X-SIF-Actor-Roles: '.$this->role,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }

    public function call(string $action, array $payload): array
    {
        $prepared = $this->prepare($action, $payload);
        $path = $prepared['path'];
        $body = $prepared['body'];
        if (!function_exists('curl_init')) throw new RuntimeException('UC116_WEB_TLS_UNAVAILABLE');
        $curl=curl_init($this->base.$path);
        if ($curl===false) throw new RuntimeException('UC116_WEB_TLS_UNAVAILABLE');
        $received='';
        try {
            curl_setopt_array($curl,[
                CURLOPT_POST=>true,
                CURLOPT_POSTFIELDS=>$body,
                CURLOPT_HTTPHEADER=>[
                    ...$prepared['headers'],
                ],
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$received):int{
                    if(strlen($received)+strlen($chunk)>4000000)return 0;
                    $received.=$chunk;return strlen($chunk);
                },
            ]);
            if(curl_exec($curl)===false) throw new RuntimeException('UC116_WEB_UNCONFIRMED');
            $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            $decoded=json_decode($received,true,16,JSON_THROW_ON_ERROR);
            if($status!==200||!is_array($decoded)||($decoded['ok']??false)!==true
                ||!is_array($decoded['result']??null))throw new RuntimeException('UC116_WEB_UNCONFIRMED');
            return $decoded['result'];
        } finally {curl_close($curl);}
    }
}
