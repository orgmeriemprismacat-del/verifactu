<?php

declare(strict_types=1);

require_once __DIR__ . '/SifFiscalAuditRuntimeGate.php';
require_once __DIR__ . '/SifInternalAeatClient.php';

/** Read-only UC-035 adapter; no browser action, URL or actor is forwarded. */
final class SifFiscalAuditClient
{
    public const SIGNED_PATH = '/api/fiscal-records/query.php';
    private SifInternalAeatClient $client;

    public function __construct(?string $url = null, ?string $keyId = null, ?string $secret = null, int $timeout = 10)
    {
        SifFiscalAuditRuntimeGate::assertEnabled();
        $target = $url ?? (getenv('SIF_INTERNAL_FISCAL_AUDIT_URL') ?: '');
        $this->client = new SifInternalAeatClient($target, self::SIGNED_PATH, $keyId, $secret, $timeout);
    }

    public static function normalizeUuid(mixed $uuid): string
    {
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $uuid) !== 1) {
            throw new InvalidArgumentException('Invalid invoice UUID', 422);
        }
        return strtolower($uuid);
    }

    public function query(string $actorId, array $roles, string $uuid): array
    {
        SifFiscalAuditRuntimeGate::assertEnabled();
        $uuid = self::normalizeUuid($uuid);
        $response = $this->client->request($actorId, $roles, ['uuid_factura' => $uuid]);
        $status = $response['_http_status'] ?? 0;
        if ($status !== 200 || ($response['ok'] ?? null) !== true) {
            // A failed internal signature is a service fault, not a browser login failure.
            throw new RuntimeException('Fiscal audit upstream unavailable',
                in_array($status, [403, 404, 422, 503], true) ? $status : 502);
        }
        $data = $response['data'] ?? null;
        if (!is_array($data) || ($data['contract_version'] ?? null) !== 'uc035.v1'
            || !is_array($data['invoice'] ?? null)
            || !is_string($data['invoice']['UUID_FACTURA'] ?? null)
            || !hash_equals($uuid, strtolower($data['invoice']['UUID_FACTURA']))
            || !is_array($data['records'] ?? null) || !array_is_list($data['records'])
            || !is_array($data['chain'] ?? null)
            || !is_array($data['warnings'] ?? null) || !array_is_list($data['warnings'])) {
            throw new RuntimeException('Invalid fiscal audit response', 502);
        }
        return ['ok' => true, 'data' => $data];
    }
}
