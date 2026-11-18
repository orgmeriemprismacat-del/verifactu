<?php

declare(strict_types=1);

/** Purpose-specific HMAC client; never sends customer consent on staff's behalf. */
final class SifInternalLateDiscountPayerAdminClient
{
    private const PATH = '/api/late-discount/payer-admin.php';
    public function __construct(private string $keyId,private string $secret)
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strlen($secret) < 32
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $keyId) !== 1) {
            throw new RuntimeException('UC090_PAYER_ADMIN_TRANSPORT_DISABLED', 503);
        }
    }
    public function prepare(string $actor,array $roles,array $payload):array
    {
        if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || !in_array($payload['action'] ?? null,['authorize','revoke','status'],true)) {
            throw new RuntimeException('UC090_PAYER_ADMIN_COMMAND_INVALID', 422);
        }
        $validated=[];
        foreach ($roles as $role) {
            if (!is_string($role)
                || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role) !== 1) {
                throw new RuntimeException('UC090_PAYER_ADMIN_ROLE_INVALID',403);
            }
            $validated[$role]=true;
        }
        $rolesHeader=implode(',',array_keys($validated));
        if ($rolesHeader==='' || strlen($rolesHeader)>500) {
            throw new RuntimeException('UC090_PAYER_ADMIN_ROLES_EMPTY',403);
        }
        $body=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if (strlen($body)>3000000) {
            throw new RuntimeException('UC090_PAYER_ADMIN_PROOF_TOO_LARGE',422);
        }
        $b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);
        $h=bin2hex($b);
        $request=substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
        $time=(string)time();
        $canonical=implode("\n",[
            'POST',self::PATH,$time,$request,$actor,$rolesHeader,hash('sha256',$body),
        ]);
        return [
            'body'=>$body,
            'headers'=>[
                'Content-Type: application/json; charset=utf-8','Accept: application/json',
                'X-SIF-Key-Id: '.$this->keyId,
                'X-SIF-Timestamp: '.$time,'X-SIF-Request-Id: '.$request,
                'X-SIF-Actor-Id: '.$actor,'X-SIF-Actor-Roles: '.$rolesHeader,
                'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
            ],
        ];
    }
    public function call(string $actor,array $roles,array $payload):array
    {
        $request=$this->prepare($actor,$roles,$payload);
        if (!function_exists('curl_init')) throw new RuntimeException('UC090_HTTPS_UNAVAILABLE',503);
        $curl=curl_init((getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat' : 'https://pay-dev.prisma.cat').self::PATH);
        if ($curl===false) throw new RuntimeException('UC090_HTTPS_UNAVAILABLE',503);
        $body='';
        try {
            if (!curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],
                CURLOPT_HTTPHEADER=>$request['headers'],CURLOPT_CONNECTTIMEOUT=>10,
                CURLOPT_TIMEOUT=>60,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$body):int {
                    if (strlen($body)+strlen($chunk)>16384) return 0;
                    $body.=$chunk;return strlen($chunk);
                },
            ]) || curl_exec($curl)===false) {
                throw new RuntimeException('UC090_MANDATE_ACK_UNKNOWN_RETRY_SAME_ID',503);
            }
            $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            $json=json_decode($body,true,16,JSON_THROW_ON_ERROR);
            if ($status!==200 || !is_array($json) || ($json['ok']??null)!==true
                || !is_array($json['result']??null)) {
                throw new RuntimeException('UC090_MANDATE_NOT_CONFIRMED',
                    in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            return $json['result'];
        } finally {curl_close($curl);}
    }
}
