<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class InternalApiRequestRepository
{
    public function claim(
        \PDO $db,
        string $requestId,
        string $keyId,
        string $actorId,
        array $roles,
        string $method,
        string $path,
        string $bodyHash,
        \DateTimeImmutable $requestedAt
    ): void {
        // A replay claim must be durable before a signed action is allowed.
        // Reject caller-owned transactions whose later rollback would erase it.
        if ($db->inTransaction()) {
            throw SifException::unavailable('Internal API replay journal requires autocommit');
        }

        try {
            $statement = $db->prepare(
                'INSERT INTO internal_api_request (
                    REQUEST_ID, KEY_ID, ACTOR_ID, ACTOR_ROLES, HTTP_METHOD,
                    REQUEST_PATH, BODY_HASH, REQUESTED_AT
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($statement === false) {
                throw SifException::unavailable('Internal API replay journal is unavailable');
            }
            $success = $statement->execute([
                $requestId,
                $keyId,
                $actorId,
                implode(',', $roles),
                $method,
                $path,
                $bodyHash,
                $requestedAt->format('Y-m-d H:i:s'),
            ]);
            if (!$success) {
                // ERRMODE_SILENT does not throw for a duplicate/replay.
                // Never accept a signature unless the request ID was claimed.
                if ((string) $statement->errorCode() === '23000') {
                    throw SifException::conflict('Internal API request replay detected');
                }
                throw SifException::unavailable('Internal API replay journal write failed');
            }
            // With autocommit disabled, INSERT may start an implicit
            // transaction even when inTransaction() was initially false.
            if ($db->inTransaction()) {
                throw SifException::unavailable('Internal API replay journal is not committed');
            }
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw SifException::conflict('Internal API request replay detected');
            }

            throw $exception;
        }
    }
}
