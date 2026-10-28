<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;

/** Same authenticated handler for the HTTP adapter and local boundary tests. */
final class FiscalAuditQueryHandler
{
    public const SIGNED_PATH = '/api/fiscal-records/query.php';
    public const MAX_BODY_BYTES = 8192;

    public function handle(\PDO $db, array $config, array $server, string $rawBody): array
    {
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new SifException('Method not allowed', 405);
        }
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            throw new SifException('Fiscal audit request too large', 413);
        }
        $internal = $config['internal_api'] ?? [];
        if (!is_string($internal['secret'] ?? null)) {
            throw SifException::unavailable('Fiscal audit authentication is not configured');
        }
        // Match the canonical Intranet client's normalization, including INI
        // padding. Whitespace is not an authentication secret.
        $internal['secret'] = trim($internal['secret']);
        $internal['key_id'] = trim((string) ($internal['key_id'] ?? ''));
        if (strlen($internal['secret']) < 32 || $internal['key_id'] === '') {
            throw SifException::unavailable('Fiscal audit authentication is not configured');
        }
        $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
            (string) ($internal['key_id'] ?? ''), $internal['secret'],
            (int) ($internal['max_clock_skew_seconds'] ?? 300)))
            ->authenticate($server, $rawBody, 'POST', self::SIGNED_PATH);
        $this->assertReplayClaimAcknowledged($db, $internal, $actor, $rawBody);
        try {
            $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw SifException::validation('Invalid fiscal audit JSON');
        }
        if (!is_array($payload)) {
            throw SifException::validation('Invalid fiscal audit request');
        }
        if (!array_key_exists('action', $payload) && strlen($rawBody) > 1024) {
            throw new SifException('Legacy fiscal audit request too large', 413);
        }
        return ['ok' => true, 'data' => array_key_exists('action', $payload)
            ? (new FiscalAuditWorkspaceService())->query($db, $actor, $payload, $config)
            : (new FiscalAuditReadService())->history($db, $actor, $payload, $config)];
    }

    private function assertReplayClaimAcknowledged(\PDO $db, array $internal, array $actor, string $body): void
    {
        // The shared authenticator claims the request in autocommit. Verify
        // its actual INSERT acknowledgement before any further SQL: a trigger
        // or ignored INSERT returning execute()=true is not a durable claim.
        // Do not implement another signer or alter the shared authentication front.
        try {
            if ($db->inTransaction()) {
                throw new \RuntimeException('Replay claim has not committed');
            }
            $sql = match ($db->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'mysql' => 'SELECT ROW_COUNT()',
                'sqlite' => 'SELECT changes()',
                default => throw new \RuntimeException('Replay claim acknowledgement unavailable'),
            };
            $ack = $db->query($sql);
            if ($ack === false || !in_array($ack->fetchColumn(), [1, '1'], true)
                || (string) $ack->errorCode() !== '00000'
            ) {
                throw new \RuntimeException('Replay claim INSERT was not acknowledged');
            }
            $claim = $db->prepare('SELECT KEY_ID, ACTOR_ID, ACTOR_ROLES, HTTP_METHOD, REQUEST_PATH, BODY_HASH
                FROM internal_api_request WHERE REQUEST_ID = ?');
            if ($claim === false || !$claim->execute([$actor['request_id']])) {
                throw new \RuntimeException('Replay claim verification unavailable');
            }
            $rows = $claim->fetchAll(\PDO::FETCH_ASSOC);
            $expected = [
                'KEY_ID' => (string) ($internal['key_id'] ?? ''),
                'ACTOR_ID' => $actor['actor_id'], 'ACTOR_ROLES' => implode(',', $actor['roles']),
                'HTTP_METHOD' => 'POST', 'REQUEST_PATH' => self::SIGNED_PATH,
                'BODY_HASH' => hash('sha256', $body),
            ];
            if ($rows !== [$expected] || (string) $claim->errorCode() !== '00000' || $db->inTransaction()) {
                throw new \RuntimeException('Replay claim was not verified');
            }
        } catch (\Throwable $exception) {
            throw SifException::unavailable('Fiscal audit replay protection is unavailable');
        }
    }
}
