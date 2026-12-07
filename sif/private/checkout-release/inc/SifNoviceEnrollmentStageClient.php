<?php

declare(strict_types=1);

/**
 * UC-111 authenticated WEB -> PAY staging and read-only recovery.
 * NEVER construct a canonical person or tax snapshot from browser POST.
 * A read-only recovery result never authorizes a new POST automatically.
 */
final class SifNoviceEnrollmentStageClient
{
    public static function assertOrigin(string $url, string $environment): void
    {
        $allowed = match (strtolower(trim($environment))) {
            'development', 'dev' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction', 'pre' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
            default => '',
        };
        $parts = parse_url($url);
        if ($allowed === '' || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $allowed
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['query'])
            || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)) {
            throw new RuntimeException('UC111 PAY staging origin does not match WEB environment.');
        }
    }

    /** @return array{uuid_operation:string,uuid_validation:string,status:string,idempotency_reused:bool} */
    public function stageCommitted(int $idInsc, string $canonicalPartyKey, array $trustedPriceSnapshot): array
    {
        if (getenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED') !== '1') {
            throw new RuntimeException('UC111 JASOM staging not enabled.');
        }
        if ($idInsc <= 0 || $canonicalPartyKey === '' || strlen($canonicalPartyKey) > 100
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]*$/D', $canonicalPartyKey)) {
            throw new InvalidArgumentException('Invalid trusted JASOM identity.');
        }
        $response = $this->request(
            '/api/novice-promotion/stage.php',
            ['action'=>'stage_jasom','source'=>'WEB_SERVER_CANONICAL',
             'id_insc'=>$idInsc,'canonical_party_key'=>$canonicalPartyKey,
             'trusted_price_snapshot'=>$trustedPriceSnapshot],
            8192
        );
        $operation = $response['operation'] ?? null;
        self::assertOperation($operation);
        return $operation;
    }

    /**
     * A read-only authenticated lookup. An absence or progressed state is a
     * human-review result, NEVER permission to invoke stageCommitted again.
     * @return array{found:bool,ack_eligible:bool,manual_review:bool,operation?:array<string,mixed>}
     */
    public function lookupCommitted(int $idInsc): array
    {
        if (getenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED') !== '1') {
            throw new RuntimeException('UC111 stage recovery is disabled.');
        }
        if ($idInsc < 1) {
            throw new InvalidArgumentException('Invalid UC111 recovery origin.');
        }
        $response = $this->request(
            '/api/novice-promotion/recovery.php',
            ['action'=>'lookup_jasom_stage','source'=>'WEB_SERVER_CANONICAL','id_insc'=>$idInsc],
            512
        );
        $status = $response['recovery'] ?? null;
        if (!is_array($status)
            || !is_bool($status['found'] ?? null)
            || !is_bool($status['ack_eligible'] ?? null)
            || !is_bool($status['manual_review'] ?? null)) {
            throw new RuntimeException('Untrusted UC111 stage recovery response.');
        }
        if ($status['found'] === true && $status['ack_eligible'] === true
            && $status['manual_review'] === false) {
            self::assertOperation($status['operation'] ?? null);
            // Recovery can acknowledge only an already-staged PAY operation.
            // A fresh/false marker is not evidence that an earlier uncertain
            // POST committed; never classify it as safe to ACK in WEB.
            if ($status['operation']['idempotency_reused'] !== true) {
                throw new RuntimeException('Untrusted UC111 stage recovery response.');
            }
        } elseif ($status['ack_eligible'] !== false || $status['manual_review'] !== true
            || array_key_exists('operation', $status)) {
            throw new RuntimeException('Inconsistent UC111 recovery state.');
        }
        return $status;
    }

    /**
     * Exactly one signed request; no redirects, no retry of uncertain POST.
     * @return array<string,mixed>
     */
    private function request(string $path, array $payload, int $limit): array
    {
        $url = rtrim(trim((string)getenv('SIF_INTERNAL_API_BASE_URL')), '/');
        self::assertOrigin($url, (string)(getenv('SIF_ENV') ?: getenv('PRISMA_ENV') ?: ''));
        $keyId = trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = (string)getenv('SIF_INTERNAL_API_SECRET');
        if ($keyId === '' || strlen($secret) < 32) {
            throw new RuntimeException('UC111 HMAC runtime not configured.');
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > $limit) {
            throw new InvalidArgumentException('UC111 trusted request too large.');
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $h = bin2hex($bytes);
        $requestId = substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);
        $actor = 'web-novice-enrollment';
        $roles = 'NOVICE_ENROLLMENT_CHANNEL';
        $timestamp = (string)time();
        $signature = hash_hmac('sha256', implode("\n", [
            'POST',$path,$timestamp,$requestId,$actor,$roles,hash('sha256',$body),
        ]), $secret);
        if (!function_exists('curl_init')) {
            throw new RuntimeException('UC111 secure cURL transport unavailable.');
        }
        $curl = curl_init($url.$path);
        if ($curl === false) throw new RuntimeException('Cannot start UC111 staging client.');
        try {
            if (!curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'X-SIF-Key-Id: '.$keyId,
                    'X-SIF-Timestamp: '.$timestamp,
                    'X-SIF-Request-Id: '.$requestId,
                    'X-SIF-Actor-Id: '.$actor,
                    'X-SIF-Actor-Roles: '.$roles,
                    'X-SIF-Signature: '.$signature,
                ],
            ])) {
                throw new RuntimeException('UC111 secure cURL options failed.');
            }
            $json = curl_exec($curl);
            $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error = curl_error($curl);
        } finally {
            curl_close($curl);
        }
        if (!is_string($json) || $error !== '' || $status !== 200) {
            throw new RuntimeException('UC111 remote outcome requires reconciliation.');
        }
        $reply = json_decode($json, true);
        if (!is_array($reply) || ($reply['ok'] ?? false) !== true) {
            throw new RuntimeException('Untrusted UC111 remote reply.');
        }
        return $reply;
    }

    private static function assertOperation(mixed $operation): void
    {
        if (!is_array($operation)
            || !is_string($operation['uuid_operation'] ?? null)
            || !is_string($operation['uuid_validation'] ?? null)
            || !self::uuidV4($operation['uuid_operation'])
            || !self::uuidV4($operation['uuid_validation'])
            || ($operation['status'] ?? null) !== 'PENDING_VALIDATION'
            || !is_bool($operation['idempotency_reused'] ?? null)) {
            throw new RuntimeException('Untrusted UC111 stage operation.');
        }
    }

    private static function uuidV4(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$value) === 1;
    }
}
