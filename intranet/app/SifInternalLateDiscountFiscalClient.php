<?php

declare(strict_types=1);

/** DEV-only signed fiscal bridge; transport errors never imply rollback. */
final class SifInternalLateDiscountFiscalClient
{
    private const PATH = '/api/late-discount/fiscal.php';
    public function __construct(private string $keyId, private string $secret)
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || strlen($secret) < 32
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $keyId) !== 1) {
            throw new RuntimeException('UC090_FISCAL_TRANSPORT_UNAVAILABLE', 503);
        }
    }
    public function prepare(string $actor, array $roles, array $payload): array
    {
        if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || !in_array($payload['action'] ?? null, ['preview','confirm','status','settlement-preview','open-choice'], true)) {
            throw new InvalidArgumentException('UC090_FISCAL_REQUEST_INVALID', 422);
        }
        $canonical = [];
        foreach ($roles as $role) {
            if (!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1) {
                throw new RuntimeException('UC090_FISCAL_ROLE_INVALID', 403);
            }
            $canonical[$role] = true;
        }
        $joined = implode(',', array_keys($canonical));
        if ($joined === '' || strlen($joined) > 500) throw new RuntimeException('UC090_FISCAL_ROLES_MISSING', 403);
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($body) > 32768) throw new InvalidArgumentException('UC090_FISCAL_REQUEST_TOO_LARGE', 422);
        $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 15) | 64); $b[8] = chr((ord($b[8]) & 63) | 128);
        $h = bin2hex($b);
        $request = substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
        $time = (string)time();
        $signed = implode("\n", ['POST',self::PATH,$time,$request,$actor,$joined,hash('sha256',$body)]);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,'X-SIF-Timestamp: '.$time,'X-SIF-Request-Id: '.$request,
            'X-SIF-Actor-Id: '.$actor,'X-SIF-Actor-Roles: '.$joined,
            'X-SIF-Signature: '.hash_hmac('sha256',$signed,$this->secret),
        ]];
    }
    public function call(string $actor, array $roles, array $payload): array
    {
        $request = $this->prepare($actor, $roles, $payload);
        if (!function_exists('curl_init')) throw new RuntimeException('UC090_HTTPS_UNAVAILABLE', 503);
        $curl = curl_init((getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat' : 'https://pay-dev.prisma.cat') . self::PATH);
        if ($curl === false) throw new RuntimeException('UC090_HTTPS_UNAVAILABLE', 503);
        $response = '';
        try {
            if (!curl_setopt_array($curl, [
                CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$request['body'], CURLOPT_HTTPHEADER=>$request['headers'],
                CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>30, CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle, string $chunk) use (&$response): int {
                    if (strlen($response) + strlen($chunk) > 65536) return 0;
                    $response .= $chunk; return strlen($chunk);
                },
            ]) || curl_exec($curl) === false) {
                throw new RuntimeException('UC090_FISCAL_ACK_UNKNOWN_USE_STATUS', 503);
            }
            $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $json = json_decode($response, true, 32, JSON_THROW_ON_ERROR);
            if ($status !== 200 || !is_array($json) || ($json['ok'] ?? null) !== true || !is_array($json['result'] ?? null)) {
                throw new RuntimeException('UC090_FISCAL_NOT_ACKNOWLEDGED',
                    in_array($status, [401,403,409,422,503], true) ? $status : 503);
            }
            return $json['result'];
        } finally { curl_close($curl); }
    }
}
