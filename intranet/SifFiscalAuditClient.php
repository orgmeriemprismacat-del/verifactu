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

    /** Closed read-only grammar, independent from PAY's internal implementation. */
    public static function normalizeRequest(mixed $input): array
    {
        if (!is_array($input) || array_is_list($input)) self::invalid();
        if (!array_key_exists('action', $input)) {
            self::keys($input, ['uuid_factura'], ['uuid_factura']);
            return ['uuid_factura' => self::normalizeUuid($input['uuid_factura'])];
        }
        $action = $input['action'];
        if (!is_string($action)) self::invalid();
        $allowed = match ($action) {
            'search' => ['action', 'filters', 'limit', 'cursor'],
            'history' => ['action', 'uuid_factura', 'limit', 'cursor'],
            'record' => ['action', 'record_id', 'limit', 'queue_cursor', 'attempt_cursor'],
            'chain' => ['action'],
            'export' => ['action', 'query', 'reason'],
            default => throw new InvalidArgumentException('Unsupported fiscal read', 422),
        };
        self::keys($input, $allowed, ['action']);
        $result = ['action' => $action];
        if ($action === 'search') {
            $filters = $input['filters'] ?? [];
            if (array_key_exists('filters', $input) && $input['filters'] === null) self::invalid();
            if ($filters instanceof stdClass) $filters = (array) $filters;
            if (!is_array($filters) || ($filters !== [] && array_is_list($filters))) self::invalid();
            self::keys($filters, ['uuid_factura', 'record_id', 'number', 'from', 'to', 'aeat_state'], []);
            $result['filters'] = [];
            foreach ($filters as $key => $value) {
                $result['filters'][$key] = match ($key) {
                    'uuid_factura' => self::normalizeUuid($value),
                    'record_id' => self::recordId($value),
                    'number' => self::text($value, 80),
                    'from', 'to' => self::date($value),
                    'aeat_state' => self::aeatState($value),
                };
            }
            if (isset($result['filters']['from'], $result['filters']['to'])
                && $result['filters']['from'] > $result['filters']['to']) self::invalid();
            $result['filters'] = (object) $result['filters'];
        } elseif ($action === 'history') {
            $result['uuid_factura'] = self::normalizeUuid($input['uuid_factura'] ?? null);
        } elseif ($action === 'record') {
            $result['record_id'] = self::recordId($input['record_id'] ?? null);
        } elseif ($action === 'export') {
            $query = $input['query'] ?? null;
            if (!is_array($query) || !in_array($query['action'] ?? null, ['search', 'history', 'record'], true)) self::invalid();
            $result['query'] = self::normalizeRequest($query);
            $result['reason'] = self::text($input['reason'] ?? null, 240);
        }
        if (in_array($action, ['search', 'history', 'record'], true)) {
            $limit = $input['limit'] ?? 25;
            if (array_key_exists('limit', $input) && $input['limit'] === null) self::invalid();
            if (!is_int($limit) || $limit < 1 || $limit > 100) self::invalid();
            $result['limit'] = $limit;
        }
        foreach (['cursor', 'queue_cursor', 'attempt_cursor'] as $key) {
            if (array_key_exists($key, $input)) {
                $value = $input[$key];
                if (!is_string($value) || strlen($value) > 3000
                    || preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $value) !== 1) self::invalid();
                $result[$key] = $value;
            }
        }
        return $result;
    }

    public function request(string $actorId, array $roles, array $input): array
    {
        SifFiscalAuditRuntimeGate::assertEnabled();
        $input = self::normalizeRequest($input);
        if (!isset($input['action'])) return $this->query($actorId, $roles, $input['uuid_factura']);
        $response = $this->client->request($actorId, $roles, $input);
        $status = $response['_http_status'] ?? 0;
        if ($status !== 200 || ($response['ok'] ?? null) !== true) {
            throw new RuntimeException('Fiscal audit upstream unavailable',
                in_array($status, [403, 404, 409, 422, 503], true) ? $status : 502);
        }
        $data = $response['data'] ?? null;
        if (!is_array($data) || ($data['contract_version'] ?? null) !== 'uc035.v2'
            || ($data['operation'] ?? null) !== $input['action']
            || !is_string($data['queried_at'] ?? null)
            || !is_string($data['audit_event_uuid'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $data['audit_event_uuid']) !== 1
            || !is_array($data['scope'] ?? null) || ($data['scope']['kind'] ?? null) !== 'INTERNAL'
            || !is_array($data['warnings'] ?? null) || !array_is_list($data['warnings'])) {
            throw new RuntimeException('Invalid fiscal audit response', 502);
        }
        if ($input['action'] === 'history'
            && strtolower((string) ($data['invoice']['UUID_FACTURA'] ?? '')) !== $input['uuid_factura']) {
            throw new RuntimeException('Wrong fiscal invoice response', 502);
        }
        if ($input['action'] === 'record' && ($data['record']['ID'] ?? null) !== $input['record_id']) {
            throw new RuntimeException('Wrong fiscal record response', 502);
        }
        if ($input['action'] === 'export') {
            $export = $data['export'] ?? null;
            if (!is_array($export) || ($export['mime'] ?? null) !== 'application/json'
                || ($export['scope'] ?? null) !== 'SELECTED_QUERY_PAGE'
                || !is_string($export['content'] ?? null) || !is_int($export['bytes'] ?? null)
                || $export['bytes'] !== strlen($export['content'])
                || !is_string($export['sha256'] ?? null)
                || !hash_equals(hash('sha256', $export['content']), $export['sha256'])
                || ($export['actor_id'] ?? null) !== trim($actorId)
                || ($export['authorized_by'] ?? null) !== trim($actorId)
                || ($export['authorization_basis'] ?? null) !== 'INTERNAL_READ_ROLE'
                || !is_string($export['authorization_role'] ?? null)
                || !in_array($export['authorization_role'], $roles, true)
                || ($export['reason'] ?? null) !== $input['reason']
                || !is_string($export['selection']['query_sha256'] ?? null)
                || !hash_equals(hash('sha256', json_encode(self::canonicalQuery($input['query']), JSON_THROW_ON_ERROR)),
                    $export['selection']['query_sha256'])) {
                throw new RuntimeException('Invalid fiscal export response', 502);
            }
        }
        return ['ok' => true, 'data' => $data];
    }

    private static function keys(array $input, array $allowed, array $required): void
    {
        if (array_diff(array_keys($input), $allowed) !== []
            || array_diff($required, array_keys($input)) !== []) self::invalid();
    }

    /** Match the server's canonical request digest without exporting cursor tokens. */
    private static function canonicalQuery(mixed $value): mixed
    {
        if ($value instanceof stdClass) $value = (array) $value;
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) $value[$key] = self::canonicalQuery($item);
        return $value;
    }

    private static function recordId(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,18}$/D', $value) !== 1
            || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)) self::invalid();
        return $value;
    }

    private static function text(mixed $value, int $maximum): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1
            || preg_match('/\p{Cc}/u', $value)) self::invalid();
        $value = preg_replace('/^\s+|\s+$/u', '', $value);
        if ($value === '' || count(preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY)) > $maximum) self::invalid();
        return $value;
    }

    private static function date(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) self::invalid();
        return $value;
    }

    private static function aeatState(mixed $value): string
    {
        $value = strtoupper(self::text($value, 40));
        if (!in_array($value, ['PENDING', 'SENT', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS',
            'REJECTED', 'ERROR', 'NO_VERIFACTU', 'HISTORICAL', 'REVIEW', 'UNCERTAIN'], true)) self::invalid();
        return $value;
    }

    private static function invalid(): never
    {
        throw new InvalidArgumentException('Invalid fiscal read request', 422);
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
