<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Same authenticated handler for the HTTP adapter and local boundary tests. */
final class FiscalAuditQueryHandler
{
    public const SIGNED_PATH = '/api/fiscal-records/query.php';
    public const MAX_BODY_BYTES = 8192;

    public function handle(\PDO $db, array $config, array $server, string $rawBody): array
    {
        $actor = (new FiscalAuditSignedRequest())->authenticate($db, $config, $server, $rawBody,
            self::SIGNED_PATH, self::MAX_BODY_BYTES);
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
        // Credentials are authenticated by the body HMAC but are never query
        // filters, cursor contents or exported metadata. An explicit invalid
        // grant cannot fall back to the actor's internal role.
        if (array_key_exists('access', $payload)) {
            $actor['fiscal_audit_access'] = $payload['access'];
            unset($payload['access']);
        }
        return ['ok' => true, 'data' => array_key_exists('action', $payload)
            ? (new FiscalAuditWorkspaceService())->query($db, $actor, $payload, $config)
            : (new FiscalAuditReadService())->history($db, $actor, $payload, $config)];
    }

}
