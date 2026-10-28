<?php

declare(strict_types=1);

/** Separate HMAC signer for campus payer, never using the staff SIF key. */
final class CampusUC090PayerClient
{
    private const PATH = '/api/late-discount/payer.php';
    private const FAMILY_PATH = '/api/late-discount/family-payer.php';

    public function __construct(private string $key, private string $secret)
    {
        if (getenv('SIF_ENV') !== 'development'
            || preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $key) !== 1
            || strlen($secret) < 32) {
            throw new RuntimeException('UC090_PAYER_TRANSPORT_UNAVAILABLE', 503);
        }
    }

    /** A browser cannot inject a principal; read it from live Moodle server session. */
    public function prepare(array $principal, array $command): array
    {
        if (!is_string($principal['user_id'] ?? null)
            || preg_match('/^[1-9][0-9]{0,18}$/D', $principal['user_id']) !== 1
            || !is_string($principal['origin'] ?? null)
            || $principal['origin'] !== getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN')
            || !in_array($command['action'] ?? null, ['view','choose'], true)
            || array_key_exists('identity', $command)) {
            throw new RuntimeException('UC090_PAYER_PRINCIPAL_INVALID', 403);
        }
        $command['identity'] = [
            'provider'=>'MOODLE',
            'origin'=>$principal['origin'],
            'provider_subject_id'=>$principal['user_id'],
        ];
        $body = json_encode($command,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($body) > 8192) {
            throw new RuntimeException('UC090_PAYER_REQUEST_TOO_LARGE', 422);
        }
        $path = is_string($command['case_id'] ?? null)
            && preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D', $command['case_id']) === 1
            ? self::FAMILY_PATH : self::PATH;
        require_once __DIR__ . '/CampusUC090PayerSession.php';
        $request = CampusUC090PayerSession::requestId();
        $time = (string)time();
        $actor = 'MOODLE:' . $principal['user_id'];
        $canonical = implode("\n", [
            'POST', $path, $time, $request, $actor, 'EXTERNAL_CAMPUS',
            hash('sha256', $body),
        ]);
        return [
            'path'=>$path,
            'body'=>$body,
            'headers'=>[
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
                'X-SIF-Key-Id: ' . $this->key,
                'X-SIF-Timestamp: ' . $time,
                'X-SIF-Request-Id: ' . $request,
                'X-SIF-Actor-Id: ' . $actor,
                'X-SIF-Actor-Roles: EXTERNAL_CAMPUS',
                'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, $this->secret),
            ],
        ];
    }

    public function call(array $principal, array $command): array
    {
        $wire = $this->prepare($principal, $command);
        if (!function_exists('curl_init')) {
            throw new RuntimeException('UC090_HTTPS_UNAVAILABLE', 503);
        }
        $curl = curl_init('https://pay-dev.prisma.cat' . $wire['path']);
        $response = '';
        if ($curl === false) {
            throw new RuntimeException('UC090_HTTPS_UNAVAILABLE', 503);
        }
        try {
            if (!curl_setopt_array($curl, [
                CURLOPT_POST=>true,
                CURLOPT_POSTFIELDS=>$wire['body'],
                CURLOPT_HTTPHEADER=>$wire['headers'],
                CURLOPT_CONNECTTIMEOUT=>10,
                CURLOPT_TIMEOUT=>30,
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle, string $chunk) use (&$response): int {
                    if (strlen($response) + strlen($chunk) > 16384) return 0;
                    $response .= $chunk;
                    return strlen($chunk);
                },
            ]) || curl_exec($curl) === false) {
                throw new RuntimeException('UC090_PAYER_ACK_UNKNOWN', 503);
            }
            $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $json = json_decode($response, true, 16, JSON_THROW_ON_ERROR);
            if ($status !== 200 || !is_array($json)
                || ($json['ok'] ?? null) !== true
                || !is_array($json['result'] ?? null)) {
                throw new RuntimeException('UC090_PAYER_CASE_UNAVAILABLE',
                    in_array($status, [401,403,409,422,503], true) ? $status : 503);
            }
            return $json['result'];
        } finally {
            curl_close($curl);
        }
    }
}
