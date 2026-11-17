<?php

declare(strict_types=1);

/** Signed Secretariat -> PAY commercial approval, DEV only. No money. */
final class SifInternalLateDiscountApprovalClient
{
    private const PATH = '/api/late-discount/approve.php';
    private string $url;

    public function __construct(private string $keyId, private string $secret)
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || strlen($secret) < 32
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $keyId) !== 1) {
            throw new RuntimeException('UC090 signed transport is disabled or unsafe.', 503);
        }
        $this->url = (getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat' : 'https://pay-dev.prisma.cat') . self::PATH;
    }

    /** @return array{body:string,headers:list<string>} */
    public function prepare(string $actor, array $roles, array $payload): array
    {
        if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || !in_array($payload['action'] ?? null, ['readiness','preview','approve','reviewed-preview','prepare-and-approve','economic-review'], true)) {
            throw new InvalidArgumentException('UC090 signed approval is invalid.', 422);
        }
        $canonicalRoles = [];
        foreach ($roles as $role) {
            if (!is_string($role)) throw new RuntimeException('UC090 role malformed.', 403);
            $r = strtoupper(trim($role));
            if (preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $r) !== 1) {
                throw new RuntimeException('UC090 role malformed.', 403);
            }
            $canonicalRoles[$r] = true;
        }
        $joined = implode(',', array_keys($canonicalRoles));
        if ($joined === '' || strlen($joined) > 500) {
            throw new RuntimeException('UC090 actor roles unavailable.', 403);
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($body) > 4096) throw new InvalidArgumentException('UC090 request too large.', 422);
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        $id = substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
        $time = (string)time();
        $signed = implode("\n", ['POST',self::PATH,$time,$id,$actor,$joined,hash('sha256',$body)]);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8', 'Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId, 'X-SIF-Timestamp: '.$time,
            'X-SIF-Request-Id: '.$id, 'X-SIF-Actor-Id: '.$actor,
            'X-SIF-Actor-Roles: '.$joined,
            'X-SIF-Signature: '.hash_hmac('sha256',$signed,$this->secret),
        ]];
    }

    public function call(string $actor, array $roles, array $payload): array
    {
        $request = $this->prepare($actor,$roles,$payload);
        if (!function_exists('curl_init')) throw new RuntimeException('UC090 HTTPS unavailable.', 503);
        $curl = curl_init($this->url);
        if ($curl === false) throw new RuntimeException('UC090 HTTPS unavailable.', 503);
        $response = '';
        try {
            if (!curl_setopt_array($curl,[
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $request['body'],
                CURLOPT_HTTPHEADER => $request['headers'],
                CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION => static function($handle,string $chunk)use(&$response):int {
                    if (strlen($response)+strlen($chunk)>8192) return 0;
                    $response.=$chunk;
                    return strlen($chunk);
                },
            ])) throw new RuntimeException('UC090 secure transport unavailable.',503);
            if (curl_exec($curl) === false) {
                throw new RuntimeException('UC090 uncertain response: retry same business request id.',503);
            }
            $status = (int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            try {$json=json_decode($response,true,8,JSON_THROW_ON_ERROR);}
            catch (JsonException) {throw new RuntimeException('UC090 invalid internal response.',503);}
            if ($status !== 200 || !is_array($json) || ($json['ok'] ?? null) !== true
                || !is_array($json['result'] ?? null)) {
                throw new RuntimeException('UC090 request not confirmed.',
                    in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            return $json['result'];
        } finally {
            curl_close($curl);
        }
    }
}
