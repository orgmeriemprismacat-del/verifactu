<?php

declare(strict_types=1);

/**
 * UC-111: trusted WEB backend adapter for a REAL PHP-uploaded JASOM degree.
 * A future WEB session/receipt handler MUST provide an independent owner
 * resolver; this class is not an unauthenticated public upload controller.
 * No credentials, private paths or document bytes are returned to browsers.
 */
final class SifNovicePrivateEvidenceClient
{
    public static function assertOrigin(string $baseUrl, string $environment): void
    {
        $host = match (strtolower(trim($environment))) {
            'development', 'dev' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction', 'pre' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
            default => '',
        };
        $parts = parse_url($baseUrl);
        if ($host === '' || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $host
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)) {
            throw new RuntimeException('UC111 evidence destination is not the PAY host for WEB environment.');
        }
    }

    /**
     * @param array<string,mixed> $upload Raw $_FILES['file'] from a verified POST.
     * @param callable(int):string $resolveAuthorizedParty A trusted SESSION/OWNER
     *     resolver MUST verify the user owns idInsc and return the stable party
     *     key from WEB, NOT any value provided by a browser field.
     * @return array{storage_status:string,idempotency_reused:bool}
     */
    public function submitAuthorizedUpload(int $idInsc, array $upload, callable $resolveAuthorizedParty): array
    {
        if (getenv('SIF_NOVICE_EVIDENCE_INGRESS_ENABLED') !== '1') {
            throw new RuntimeException('UC111 documentary ingress remains disabled.');
        }
        if ($idInsc < 1) {
            throw new InvalidArgumentException('JASOM enrollment id is invalid.');
        }
        // Fail unless caller has executed the REAL account/receipt ownership
        // check; no browser-supplied party key is accepted by this client.
        $partyKey = $resolveAuthorizedParty($idInsc);
        if (!is_string($partyKey)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]{0,99}$/D', $partyKey) !== 1) {
            throw new RuntimeException('UC111 authenticated enrollment ownership was not confirmed.');
        }
        $path = $upload['tmp_name'] ?? null;
        $max = filter_var(getenv('SIF_NOVICE_EVIDENCE_MAX_BYTES'), FILTER_VALIDATE_INT);
        if (!is_int($max) || $max < 1 || $max > 5242880
            || ($upload['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($path) || !is_uploaded_file($path)) {
            throw new RuntimeException('UC111 secure documentary upload is not available.');
        }
        $size = filesize($path);
        if (!is_int($size) || $size < 1 || $size > $max
            || !is_int($upload['size'] ?? null) || $upload['size'] !== $size) {
            throw new RuntimeException('UC111 documentary source size is invalid.');
        }
        if (!class_exists(finfo::class)) {
            throw new RuntimeException('UC111 documentary MIME inspection is unavailable.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $allowedMime = array_values(array_filter(array_map(
            static fn (string $v): string => strtolower(trim($v)),
            explode(',', (string) getenv('SIF_NOVICE_EVIDENCE_ALLOWED_MIME'))
        )));
        if (!is_string($mime) || $allowedMime === [] || !in_array($mime, $allowedMime, true)
            || !in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw new RuntimeException('UC111 documentary content type was refused.');
        }
        $bytes = file_get_contents($path);
        if (!is_string($bytes) || strlen($bytes) !== $size) {
            throw new RuntimeException('UC111 documentary source could not be read safely.');
        }
        $encoded = base64_encode($bytes);
        unset($bytes);
        return $this->postValidatedPayload($idInsc, $mime, $encoded, 'WEB_AUTHORIZED_UPLOAD', $partyKey, $max);
    }

    /**
     * Trusted WEB backend only, AFTER the WEB transaction verifies and locks
     * a Moodle-origin + user-ID binding to this JASOM enrollment.
     * No browser-provided party key is accepted; PAY resolves its own key.
     * @return array{storage_status:string,idempotency_reused:bool}
     */
    public function submitVerifiedPortalBytes(int $idInsc, string $bytes, string $mime): array
    {
        if (getenv('SIF_NOVICE_EVIDENCE_INGRESS_ENABLED') !== '1') {
            throw new RuntimeException('UC111 documentary ingress remains disabled.');
        }
        $max = filter_var(getenv('SIF_NOVICE_EVIDENCE_MAX_BYTES'), FILTER_VALIDATE_INT);
        if ($idInsc < 1 || !is_int($max) || $max < 1 || $max > 5242880
            || $bytes === '' || strlen($bytes) > $max
            || !in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)
            || !class_exists(finfo::class)) {
            throw new RuntimeException('UC111 verified qualification bytes are invalid.');
        }
        $detected = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $allow = array_values(array_filter(array_map(
            static fn (string $v): string => strtolower(trim($v)),
            explode(',', (string) getenv('SIF_NOVICE_EVIDENCE_ALLOWED_MIME'))
        )));
        if (!is_string($detected) || !hash_equals($mime, strtolower($detected))
            || $allow === [] || !in_array($mime, $allow, true)) {
            throw new RuntimeException('UC111 verified qualification MIME refused.');
        }
        return $this->postValidatedPayload($idInsc, $mime, base64_encode($bytes), 'WEB_VERIFIED_CAMPUS', null, $max);
    }

    /** Shared WEB→PAY HMAC transport. */
    private function postValidatedPayload(
        int $idInsc, string $mime, string $encoded, string $source, ?string $partyKey, int $max
    ): array {
        if ($max < 1 || $max > 5242880) {
            throw new RuntimeException('UC111 documentary maximum is invalid.');
        }
        $payload = [
            'action' => 'submit_novice_qualification',
            'source' => $source,
            'id_insc' => $idInsc,
            'mime_type' => $mime,
            'evidence_base64' => $encoded,
        ];
        if ($partyKey !== null) $payload['canonical_party_key'] = $partyKey;
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > intdiv($max + 2, 3) * 4 + 4096) {
            throw new RuntimeException('UC111 documentary transport size exceeded.');
        }
        $base = rtrim(trim((string) getenv('SIF_INTERNAL_API_BASE_URL')), '/');
        self::assertOrigin($base, (string) (getenv('SIF_ENV') ?: getenv('PRISMA_ENV') ?: ''));
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        if ($keyId === '' || strlen($secret) < 32 || !function_exists('curl_init')) {
            throw new RuntimeException('UC111 evidence transport is not configured.');
        }

        $pathApi = '/api/novice-promotion/evidence.php';
        $requestId = self::uuidV4();
        $actor = 'web-novice-evidence';
        $roles = 'NOVICE_EVIDENCE_CHANNEL';
        $timestamp = (string) time();
        $canonical = implode("\n", [
            'POST', $pathApi, $timestamp, $requestId,
            $actor, $roles, hash('sha256', $body),
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);
        $reply = '';
        $curl = curl_init($base . $pathApi);
        if ($curl === false) {
            throw new RuntimeException('UC111 evidence transport failed to initialize.');
        }
        try {
            $options = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'X-SIF-Key-Id: ' . $keyId,
                    'X-SIF-Timestamp: ' . $timestamp,
                    'X-SIF-Request-Id: ' . $requestId,
                    'X-SIF-Actor-Id: ' . $actor,
                    'X-SIF-Actor-Roles: ' . $roles,
                    'X-SIF-Signature: ' . $signature,
                ],
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$reply): int {
                    if (strlen($reply) + strlen($chunk) > 16384) return 0;
                    $reply .= $chunk;
                    return strlen($chunk);
                },
            ];
            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
                $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            }
            if (!curl_setopt_array($curl, $options)) {
                throw new RuntimeException('UC111 secure transport options could not be applied.');
            }
            $ok = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($ok === false || $status !== 200) {
                // The receiving SIF may already have committed: never resend
                // another file/secret here automatically after a timeout.
                throw new RuntimeException('UC111 evidence submission requires reconciliation.');
            }
        } finally {
            curl_close($curl);
        }
        $decoded = json_decode($reply, true);
        $result = is_array($decoded) ? ($decoded['evidence'] ?? null) : null;
        if (($decoded['ok'] ?? false) !== true || !is_array($result)
            || ($result['storage_status'] ?? null) !== 'READY'
            || !is_bool($result['idempotency_reused'] ?? null)) {
            throw new RuntimeException('UC111 evidence receiver response could not be verified.');
        }
        return [
            'storage_status' => 'READY',
            'idempotency_reused' => $result['idempotency_reused'],
        ];
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $s = bin2hex($bytes);
        return substr($s, 0, 8) . '-' . substr($s, 8, 4) . '-'
            . substr($s, 12, 4) . '-' . substr($s, 16, 4) . '-' . substr($s, 20);
    }
}
