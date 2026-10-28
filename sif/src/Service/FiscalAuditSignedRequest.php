<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;

/** UC035 adapters share the canonical signer and an acknowledged durable replay claim. */
final class FiscalAuditSignedRequest
{
    public function authenticate(\PDO $db, array $config, array $server, string $body,
        string $signedPath, int $maximumBytes): array
    {
        if (!in_array($signedPath, ['/api/fiscal-records/query.php', '/api/fiscal-audit-grants/command.php'], true)) {
            throw SifException::unavailable('Fiscal audit route is unavailable');
        }
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST') throw new SifException('Method not allowed', 405);
        if (strlen($body) > $maximumBytes) throw new SifException('Fiscal audit request too large', 413);
        $internal = $config['internal_api'] ?? [];
        if (!is_string($internal['secret'] ?? null)) {
            throw SifException::unavailable('Fiscal audit authentication is not configured');
        }
        $internal['secret'] = trim($internal['secret']);
        $internal['key_id'] = trim((string) ($internal['key_id'] ?? ''));
        if (strlen($internal['secret']) < 32 || $internal['key_id'] === '') {
            throw SifException::unavailable('Fiscal audit authentication is not configured');
        }
        $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
            $internal['key_id'], $internal['secret'], (int) ($internal['max_clock_skew_seconds'] ?? 300)))
            ->authenticate($server, $body, 'POST', $signedPath);
        $this->assertReplayClaimAcknowledged($db, $internal, $actor, $body, $signedPath);
        return $actor;
    }

    private function assertReplayClaimAcknowledged(\PDO $db, array $internal, array $actor,
        string $body, string $signedPath): void
    {
        // The shared authenticator claims in autocommit. An ignored/trigger-altered
        // INSERT must not grant access even when execute() returned true.
        try {
            if ($db->inTransaction()) throw new \RuntimeException('Replay claim has not committed');
            $sql = match ($db->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'mysql' => 'SELECT ROW_COUNT()', 'sqlite' => 'SELECT changes()',
                default => throw new \RuntimeException('Replay claim acknowledgement unavailable'),
            };
            $ack = $db->query($sql);
            if ($ack === false || !in_array($ack->fetchColumn(), [1, '1'], true)
                || (string) $ack->errorCode() !== '00000') {
                throw new \RuntimeException('Replay claim INSERT was not acknowledged');
            }
            $claim = $db->prepare('SELECT KEY_ID, ACTOR_ID, ACTOR_ROLES, HTTP_METHOD, REQUEST_PATH, BODY_HASH
                FROM internal_api_request WHERE REQUEST_ID = ?');
            if ($claim === false || !$claim->execute([$actor['request_id']])) {
                throw new \RuntimeException('Replay claim verification unavailable');
            }
            $rows = $claim->fetchAll(\PDO::FETCH_ASSOC);
            $expected = ['KEY_ID' => $internal['key_id'], 'ACTOR_ID' => $actor['actor_id'],
                'ACTOR_ROLES' => implode(',', $actor['roles']), 'HTTP_METHOD' => 'POST',
                'REQUEST_PATH' => $signedPath, 'BODY_HASH' => hash('sha256', $body)];
            if ($rows !== [$expected] || (string) $claim->errorCode() !== '00000' || $db->inTransaction()) {
                throw new \RuntimeException('Replay claim was not verified');
            }
        } catch (\Throwable $exception) {
            throw SifException::unavailable('Fiscal audit replay protection is unavailable');
        }
    }
}
