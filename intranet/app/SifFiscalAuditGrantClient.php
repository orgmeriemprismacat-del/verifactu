<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifFiscalAuditRuntimeGate.php';
require_once dirname(__DIR__) . '/SifFiscalAuditGrantSession.php';
require_once dirname(__DIR__) . '/SifInternalAeatClient.php';

/** Closed management grammar; beneficiary attestation is supplied only by the server lookup. */
final class SifFiscalAuditGrantClient
{
    public const SIGNED_PATH = '/api/fiscal-audit-grants/command.php';
    private SifInternalAeatClient $client;

    public function __construct(?string $url = null, ?string $keyId = null, ?string $secret = null, int $timeout = 15)
    {
        SifFiscalAuditRuntimeGate::assertGrantsEnabled();
        $this->client = new SifInternalAeatClient($url ?? (getenv('SIF_INTERNAL_FISCAL_AUDIT_GRANTS_URL') ?: ''),
            self::SIGNED_PATH, $keyId, $secret, $timeout);
    }

    public static function normalizeRequest(mixed $input): array
    {
        if (!is_array($input) || array_is_list($input) || !is_string($input['action'] ?? null)) self::invalid();
        $action = $input['action'];
        $allowed = match ($action) {
            'create' => ['action', 'beneficiary_actor_id', 'invoice_uuids', 'valid_from', 'valid_until', 'can_export', 'reason'],
            'list' => ['action', 'beneficiary_actor_id', 'after_grant_id', 'limit'],
            'revoke' => ['action', 'grant_id', 'expected_version', 'reason'],
            'activity' => ['action', 'grant_id', 'after_event_id', 'limit'],
            default => throw new InvalidArgumentException('Unsupported grant command', 422),
        };
        if (array_diff(array_keys($input), $allowed) !== []) self::invalid();
        $result = ['action' => $action];
        if ($action === 'create') {
            $result['beneficiary_actor_id'] = self::text($input['beneficiary_actor_id'] ?? null, 120);
            $invoices = $input['invoice_uuids'] ?? null;
            if (!is_array($invoices) || !array_is_list($invoices) || count($invoices) < 1 || count($invoices) > 100) self::invalid();
            $result['invoice_uuids'] = array_map(self::uuid(...), $invoices);
            if (count(array_unique($result['invoice_uuids'])) !== count($invoices)) self::invalid();
            sort($result['invoice_uuids'], SORT_STRING);
            $result['valid_from'] = self::date($input['valid_from'] ?? null);
            $result['valid_until'] = self::date($input['valid_until'] ?? null);
            if ($result['valid_from'] >= $result['valid_until'] || !is_bool($input['can_export'] ?? null)) self::invalid();
            $result['can_export'] = $input['can_export'];
            $result['reason'] = self::text($input['reason'] ?? null, 240);
        } elseif ($action === 'revoke') {
            $result['grant_id'] = self::uuid($input['grant_id'] ?? null);
            $result['expected_version'] = self::integer($input['expected_version'] ?? null);
            $result['reason'] = self::text($input['reason'] ?? null, 240);
        } elseif ($action === 'activity') {
            $result['grant_id'] = self::uuid($input['grant_id'] ?? null);
            if (array_key_exists('after_event_id', $input)) $result['after_event_id'] = self::integer($input['after_event_id']);
        } else {
            if (array_key_exists('beneficiary_actor_id', $input)) $result['beneficiary_actor_id'] = self::text($input['beneficiary_actor_id'], 120);
            if (array_key_exists('after_grant_id', $input)) $result['after_grant_id'] = self::uuid($input['after_grant_id']);
        }
        if (in_array($action, ['list', 'activity'], true)) {
            $limit = array_key_exists('limit', $input) ? $input['limit'] : 25;
            if (!is_int($limit) || $limit < 1 || $limit > 100) self::invalid();
            $result['limit'] = $limit;
        }
        return $result;
    }

    public function request(string $actor, array $roles, array $input, ?array $identity = null): array
    {
        SifFiscalAuditRuntimeGate::assertGrantsEnabled();
        $input = self::normalizeRequest($input);
        $wire = $input;
        if ($input['action'] === 'create') {
            $keys = is_array($identity) ? array_keys($identity) : []; sort($keys);
            if ($keys !== ['actor_id', 'roles', 'source'] || $identity['source'] !== 'INTRANET_ACCOUNT'
                || $identity['actor_id'] !== $input['beneficiary_actor_id'] || !is_array($identity['roles'])
                || !array_is_list($identity['roles']) || $identity['roles'] === [] || count($identity['roles']) > 50) {
                throw new RuntimeException('Verified beneficiary is required', 503);
            }
            foreach ($identity['roles'] as $role) {
                if (!is_string($role) || strlen($role) > 80 || self::text($role, 80) !== $role) {
                    throw new RuntimeException('Invalid verified beneficiary role', 503);
                }
            }
            $wire['beneficiary_identity'] = $identity;
        } elseif ($identity !== null) {
            throw new InvalidArgumentException('Unexpected beneficiary attestation', 422);
        }
        $response = $this->client->request($actor, $roles, $wire);
        $status = $response['_http_status'] ?? 0;
        if ($status !== 200 || ($response['ok'] ?? null) !== true) {
            throw new RuntimeException('Grant service unavailable',
                in_array($status, [403, 404, 409, 422, 503], true) ? $status : 502);
        }
        try { self::assertResponse($response['data'] ?? null, $input, $actor); }
        catch (Throwable) { throw new RuntimeException('Invalid grant service response', 502); }
        return ['ok' => true, 'data' => $response['data']];
    }

    private static function assertResponse(mixed $data, array $input, string $actor): void
    {
        $action = $input['action'];
        $allowed = ['contract_version', 'operation', 'audit_event_uuid', ...match ($action) {
            'create' => ['grant', 'token'], 'revoke' => ['grant', 'changed'],
            'list' => ['grants', 'page'], 'activity' => ['grant_id', 'events', 'page'],
        }];
        if (!is_array($data) || array_diff(array_keys($data), $allowed) !== []
            || ($data['contract_version'] ?? null) !== 'uc035.grant.v1'
            || ($data['operation'] ?? null) !== $action || self::uuid($data['audit_event_uuid'] ?? null) !== $data['audit_event_uuid']) self::invalid();
        if (in_array($action, ['create', 'revoke'], true)) {
            self::grant($data['grant'] ?? null);
            if ($action === 'create') {
                SifFiscalAuditGrantSession::normalize(['grant_id' => $data['grant']['grant_id'], 'token' => $data['token'] ?? null]);
                if ($data['grant']['granted_by'] !== $actor) self::invalid();
                foreach (['beneficiary_actor_id', 'invoice_uuids', 'valid_from', 'valid_until', 'can_export', 'reason'] as $key) {
                    if ($data['grant'][$key] !== $input[$key]) self::invalid();
                }
            } elseif ($data['grant']['grant_id'] !== $input['grant_id'] || !is_bool($data['changed'] ?? null)
                || $data['grant']['status'] !== 'REVOKED') self::invalid();
            return;
        }
        $page = $data['page'] ?? null;
        if (!is_array($page) || !is_bool($page['has_more'] ?? null) || ($page['limit'] ?? null) !== $input['limit']) self::invalid();
        if ($action === 'list') {
            if (!is_array($data['grants'] ?? null) || !array_is_list($data['grants']) || count($data['grants']) > $input['limit']) self::invalid();
            foreach ($data['grants'] as $grant) {
                self::grant($grant);
                if (isset($input['beneficiary_actor_id']) && $grant['beneficiary_actor_id'] !== $input['beneficiary_actor_id']) self::invalid();
            }
            if (!array_key_exists('next_after_grant_id', $page)
                || $page['has_more'] !== ($page['next_after_grant_id'] !== null)) self::invalid();
            if ($page['has_more'] && (self::uuid($page['next_after_grant_id']) !== $page['next_after_grant_id']
                || ($data['grants'][array_key_last($data['grants'])]['grant_id'] ?? null) !== $page['next_after_grant_id'])) self::invalid();
        } else {
            if (($data['grant_id'] ?? null) !== $input['grant_id'] || !is_array($data['events'] ?? null)
                || !array_is_list($data['events']) || count($data['events']) > $input['limit']
                || !array_key_exists('next_after_event_id', $page)
                || $page['has_more'] !== ($page['next_after_event_id'] !== null)
                || ($page['consistency'] ?? null) !== 'APPEND_ONLY_LIVE_JOURNAL'
                || ($page['timezone'] ?? null) !== 'STORED_DATETIME_NO_OFFSET') self::invalid();
            foreach ($data['events'] as $event) self::event($event);
            if ($page['has_more'] && (self::integer($page['next_after_event_id']) !== $page['next_after_event_id']
                || ($data['events'][array_key_last($data['events'])]['event_id'] ?? null) !== $page['next_after_event_id'])) self::invalid();
        }
    }

    private static function grant(mixed $grant): void
    {
        $expected = ['grant_id', 'version', 'beneficiary_actor_id', 'granted_by', 'invoice_uuids', 'can_export',
            'valid_from', 'valid_until', 'status', 'reason', 'created_at', 'revoked_at', 'revoked_by', 'revoke_reason'];
        if (!is_array($grant) || array_diff(array_keys($grant), $expected) !== [] || array_diff($expected, array_keys($grant)) !== []) self::invalid();
        if (self::uuid($grant['grant_id']) !== $grant['grant_id'] || self::integer($grant['version']) !== $grant['version']
            || self::text($grant['beneficiary_actor_id'], 120) !== $grant['beneficiary_actor_id']
            || self::text($grant['granted_by'], 120) !== $grant['granted_by'] || !is_bool($grant['can_export'])
            || self::text($grant['reason'], 240) !== $grant['reason']
            || !in_array($grant['status'], ['ACTIVE', 'SCHEDULED', 'EXPIRED', 'REVOKED'], true)
            || !is_array($grant['invoice_uuids']) || !array_is_list($grant['invoice_uuids'])
            || count($grant['invoice_uuids']) < 1 || count($grant['invoice_uuids']) > 100) self::invalid();
        foreach ($grant['invoice_uuids'] as $uuid) if (self::uuid($uuid) !== $uuid) self::invalid();
        if (count(array_unique($grant['invoice_uuids'])) !== count($grant['invoice_uuids'])) self::invalid();
        if (self::date($grant['valid_from']) !== $grant['valid_from'] || self::date($grant['valid_until']) !== $grant['valid_until']
            || $grant['valid_from'] >= $grant['valid_until'] || !is_string($grant['created_at'])) self::invalid();
        foreach (['revoked_at', 'revoked_by', 'revoke_reason'] as $key) if ($grant[$key] !== null && !is_string($grant[$key])) self::invalid();
    }

    private static function event(mixed $event): void
    {
        $expected = ['event_id', 'uuid_event', 'request_id', 'actor_id', 'actor_role', 'action', 'result',
            'resource_type', 'resource_id', 'read_selection', 'occurred_at'];
        if (!is_array($event) || array_diff(array_keys($event), $expected) !== [] || array_diff($expected, array_keys($event)) !== []) self::invalid();
        self::integer($event['event_id']);
        foreach (['uuid_event', 'request_id'] as $key) if ($event[$key] !== null) self::uuid($event[$key]);
        foreach (['actor_id', 'actor_role', 'action', 'result', 'resource_type', 'resource_id', 'occurred_at'] as $key) {
            if ($event[$key] !== null && !is_string($event[$key])) self::invalid();
        }
        $selection = $event['read_selection'];
        if (!is_array($selection) || array_diff(array_keys($selection), ['record_ids', 'invoice_uuids']) !== []) self::invalid();
        foreach (['record_ids', 'invoice_uuids'] as $key) {
            if (!is_array($selection[$key] ?? null) || !array_is_list($selection[$key]) || count($selection[$key]) > 1000) self::invalid();
            foreach ($selection[$key] as $value) $key === 'record_ids' ? self::integer($value) : self::uuid($value);
        }
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) self::invalid();
        return strtolower($value);
    }

    private static function integer(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,18}$/D', $value) !== 1
            || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)) self::invalid();
        return $value;
    }

    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/\p{Cc}/u', $value)) self::invalid();
        $value = trim($value);
        if ($value === '' || preg_match_all('/./us', $value) > $max) self::invalid();
        return $value;
    }

    private static function date(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D', $value) !== 1) self::invalid();
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) self::invalid();
        return $value;
    }

    private static function invalid(): never
    {
        throw new InvalidArgumentException('Invalid fiscal auditor grant request', 422);
    }
}
