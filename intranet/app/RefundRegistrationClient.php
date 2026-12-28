<?php

declare(strict_types=1);

/** Fixed UC-028 transport, adapted from CreditCreationClient at main ebc252d5. */
final class RefundRegistrationClient
{
    private const PATH = '/api/payments/refund-registration.php';
    private const MAX_RESPONSE_BYTES = 1048576;
    private string $url;
    private string $key;
    private string $secret;
    private ?Closure $transport;
    private bool $studentWalletOnly;

    /** The optional transport is an in-process test seam, never browser input. */
    public function __construct(?callable $transport = null, bool $studentWalletOnly = false)
    {
        $this->studentWalletOnly=$studentWalletOnly;
        if ($studentWalletOnly) {
            // Fixed read-only DEV endpoint, independent of the UC028 writer
            // URL and query configuration. No alternate host or path.
            if (getenv('SIF_ENV')!=='development' || getenv('INTRA_PENDING_REFUNDS_DEV')!=='1')
                throw new RuntimeException('Pending cases disabled',503);
            $url='https://pay-dev.prisma.cat'.self::PATH;
        } else $url = getenv('SIF_INTERNAL_REFUND_REGISTRATION_API_URL');
        if (!is_string($url) || $url === '') {
            $base = (string) (getenv('SIF_INTERNAL_QUERY_API_URL') ?: getenv('SIF_INTERNAL_API_URL'));
            $parts = parse_url($base);
            if (!is_array($parts) || ($parts['path'] ?? '') !== '/api/factures/query.php'
                || isset($parts['user'])
                || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                throw new RuntimeException('Canonical refund endpoint unavailable', 503);
            }
            $url = substr($base, 0, -strlen('/api/factures/query.php')) . self::PATH;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['path'] ?? '') !== self::PATH
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('Canonical refund endpoint unavailable', 503);
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $development = getenv('SIF_ENV') === 'development' && $scheme === 'https'
            && $host === 'pay-dev.prisma.cat' && (!isset($parts['port']) || $parts['port'] === 443);
        $test = getenv('SIF_ENV') === 'test' && getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'
            && $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
        $prepared = false;
        if (in_array(getenv('SIF_ENV'), ['preproduction', 'production'], true)) {
            require_once __DIR__ . '/IntranetIdentityEnvironment.php';
            IntranetIdentityEnvironment::assertPrepared();
            $expected = getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay.prisma.cat';
            $prepared = $scheme === 'https' && $host === $expected
                && (!isset($parts['port']) || $parts['port'] === 443);
        }
        $signedPath = getenv('SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH');
        if ((!$development && !$test && !$prepared)
            || (!$studentWalletOnly && is_string($signedPath) && $signedPath !== '' && $signedPath !== self::PATH)) {
            throw new RuntimeException('Refund endpoint outside authorized environment', 503);
        }
        $this->key = (string) getenv('SIF_INTERNAL_API_KEY_ID');
        $this->secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $this->key) !== 1 || strlen($this->secret) < 32) {
            throw new RuntimeException('Refund internal identity unavailable', 503);
        }
        $this->url = $url;
        $this->transport = $transport === null ? null : Closure::fromCallable($transport);
    }

    public static function normalize(array $request): array
    {
        $action = $request['action'] ?? null;
        $fields = match ($action) {
            'preview_refund' => ['action', 'evidence_id', 'reason_code', 'reason', 'decision_ref'],
            'confirm_refund' => ['action', 'case_id', 'preview_hash'],
            'refund_status', 'queue_refund_notice' => ['action', 'case_id'],
            default => throw new InvalidArgumentException('Unsupported refund command', 422),
        };
        if (array_diff(array_keys($request), $fields) !== [] || array_diff($fields, array_keys($request)) !== []) {
            throw new InvalidArgumentException('Unexpected or missing refund fields', 422);
        }
        foreach (['evidence_id', 'case_id', 'preview_hash'] as $field) {
            if (array_key_exists($field, $request)
                && (!is_string($request[$field]) || preg_match('/^[a-f0-9]{64}$/D', $request[$field]) !== 1)) {
                throw new InvalidArgumentException('Invalid refund reference', 422);
            }
        }
        if ($action === 'preview_refund') {
            if (!is_string($request['reason_code'])
                || preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D', $request['reason_code']) !== 1
                || !is_string($request['reason']) || trim($request['reason']) !== $request['reason']
                || $request['reason'] === '' || mb_strlen($request['reason'], 'UTF-8') > 500
                || preg_match('/[\x00-\x1F\x7F]/u', $request['reason']) !== 0
                || !is_string($request['decision_ref'])
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/|\-]{0,119}$/D', $request['decision_ref']) !== 1
                || str_contains($request['decision_ref'], '://') || str_contains($request['decision_ref'], '..')) {
                throw new InvalidArgumentException('Invalid refund decision', 422);
            }
        }
        return array_replace(array_fill_keys($fields, null), $request);
    }

    public function request(string $actor, array $roles, array $request): array
    {
        if ($this->studentWalletOnly) throw new RuntimeException('Wallet transport is read only',403);
        return $this->signedRequest($actor,$roles,self::normalize($request),self::PATH);
    }

    /** #2180 verifies the signed document and the staged source. No upload or financial command. */
    public static function canImportEvidence(string $actor): bool
    {
        $allowed=getenv('INTRA_REFUND_INTAKE_ACTOR_DEV');
        return getenv('SIF_ENV')==='development' && getenv('INTRA_PENDING_REFUNDS_DEV')==='1'
            && getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')==='1'
            && is_string($allowed) && $allowed!=='' && hash_equals($allowed,$actor);
    }

    public function importStagedEvidence(string $actor,array $roles,string $id): void
    {
        if ($this->studentWalletOnly || !self::canImportEvidence($actor) || !preg_match('/^[a-f0-9]{64}$/D',$id)) {
            throw new RuntimeException('Evidence import unavailable',403);
        }
        $copy=clone $this;
        $path='/api/payments/refund-evidence-import.php';
        $copy->url=substr($this->url,0,-strlen(self::PATH)).$path;
        $ack=$copy->signedRequest($actor,$roles,['evidence_id'=>$id],$path);
        if (($ack['_http_status']??null)!==200 || ($ack['ok']??null)!==true
            || ($ack['state']??null)!=='VERIFIED_PRIVATE_SOURCE' || ($ack['creates_payment']??null)!==false
            || ($ack['evidence_id']??null)!==$id) throw new RuntimeException('Evidence import unconfirmed',409);
    }

    /** Fixed FAC-044 route. No arbitrary path or environment override. */
    public function pendingCases(string $actor,array $roles,array $command): array
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_PENDING_REFUNDS_DEV')!=='1') {
            throw new RuntimeException('Pending cases disabled',503);
        }
        if ($this->studentWalletOnly && (($command['action']??null)!=='wallet_summary'
            || count($command)!==3 || !is_int($command['enrollment_id']??null)
            || $command['enrollment_id']<1 || $command['enrollment_id']>2147483647
            || !is_string($command['dni']??null) || trim($command['dni'])==='' || strlen($command['dni'])>150
            || !in_array('FAC044_READ',$roles,true))) {
            throw new RuntimeException('Wallet transport is read only',403);
        }
        $copy=clone $this;
        $path='/api/payments/pending-refunds.php';
        $copy->url=substr($this->url,0,-strlen(self::PATH)).$path;
        return $copy->signedRequest($actor,$roles,$command,$path);
    }

    private function signedRequest(string $actor,array $roles,array $request,string $path): array
    {
        if ($actor === '' || trim($actor) !== $actor || strlen($actor) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $actor) !== 0) {
            throw new RuntimeException('Invalid authenticated refund actor', 401);
        }
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role) && !is_int($role)) {
                throw new RuntimeException('Invalid authenticated refund role', 401);
            }
            $value = strtoupper(trim((string) $role));
            if ($value === '' || strlen($value) > 80 || preg_match('/[,\x00-\x1F\x7F]/', $value) !== 0) {
                throw new RuntimeException('Invalid authenticated refund role', 401);
            }
            $normalized[$value] = true;
        }
        if ($normalized === []) throw new RuntimeException('Authenticated refund roles unavailable', 401);
        $body = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > 16384) throw new InvalidArgumentException('Refund command too large', 413);
        $timestamp = (string) time();
        $requestId = self::uuid(); // Transport replay protection; never the economic idempotency key.
        $canonicalRoles = implode(',', array_keys($normalized));
        $signature = hash_hmac('sha256', implode("\n", ['POST', $path, $timestamp, $requestId,
            $actor, $canonicalRoles, hash('sha256', $body)]), $this->secret);
        $headers = ['Content-Type: application/json; charset=utf-8', 'Accept: application/json',
            'X-SIF-Key-Id: ' . $this->key, 'X-SIF-Timestamp: ' . $timestamp, 'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: ' . $actor, 'X-SIF-Actor-Roles: ' . $canonicalRoles, 'X-SIF-Signature: ' . $signature];
        $wallet=($request['action']??null)==='wallet_summary' && $path==='/api/payments/pending-refunds.php';
        $ref=$wallet?substr(hash('sha256',$requestId),0,16):'';
        try {
            [$status, $bytes] = $this->transport === null
                ? $this->send($headers, $body) : ($this->transport)($this->url, $headers, $body);
        } catch (Throwable $error) {
            if ($wallet) error_log('INTRA_STUDENT_WALLET_TRANSPORT_FAIL stage=TRANSPORT pay_ref='.$ref.' class='.get_class($error));
            throw $error;
        }
        if (!is_int($status) || $status < 200 || $status > 599 || ($status >= 300 && $status < 400)
            || !is_string($bytes) || strlen($bytes) > self::MAX_RESPONSE_BYTES) {
            if ($wallet) error_log('INTRA_STUDENT_WALLET_TRANSPORT_FAIL stage=RESPONSE pay_ref='.$ref);
            throw new RuntimeException('Refund transport unavailable', 502);
        }
        $invalidResponse = $path === '/api/payments/pending-refunds.php'
            ? 'FAC044_SIF_HTTP_'.$status.'_INVALID_RESPONSE' : 'Invalid canonical refund response';
        try { $decoded = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR); }
        catch (JsonException) {
            if ($wallet) error_log('INTRA_STUDENT_WALLET_TRANSPORT_FAIL stage=NON_JSON http='.$status.' pay_ref='.$ref);
            throw new RuntimeException($invalidResponse, 502);
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            if ($wallet) error_log('INTRA_STUDENT_WALLET_TRANSPORT_FAIL stage=PROTOCOL http='.$status.' pay_ref='.$ref);
            throw new RuntimeException($invalidResponse, 502);
        }
        $decoded['_http_status'] = $status;
        if ($wallet) $decoded['_wallet_read_reference']=$ref;
        return $decoded;
    }

    private function send(array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $handle = curl_init($this->url);
            if ($handle === false) throw new RuntimeException('Refund transport unavailable', 502);
            $bytes = '';
            $overflow = false;
            curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_RETURNTRANSFER => false,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bytes, &$overflow): int {
                    if (strlen($chunk) > self::MAX_RESPONSE_BYTES - strlen($bytes)) { $overflow = true; return 0; }
                    $bytes .= $chunk;
                    return strlen($chunk);
                }]);
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            if ($result === false || $overflow) throw new RuntimeException('Refund transport unavailable', 502);
            return [$status, $bytes];
        }
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers),
            'content' => $body, 'timeout' => 20, 'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $bytes = @file_get_contents($this->url, false, $context, 0, self::MAX_RESPONSE_BYTES + 1);
        $status = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $header, $match) === 1) $status = (int) $match[1];
        }
        return [$status, $bytes];
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
