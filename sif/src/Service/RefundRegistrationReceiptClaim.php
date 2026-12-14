<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Serialize intake and new registration for the same receipt, through COMMIT.
 * The lock is not a new ledger; the existing durable audit remains the authority.
 */
final class RefundRegistrationReceiptClaim
{
    public static function lockName(string $environment, string $digest): string
    {
        if (!in_array($environment, ['DEVELOPMENT', 'TEST', 'PREPRODUCTION', 'PRODUCTION'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
            throw SifException::conflict('Invalid private receipt identity');
        }
        // MySQL named locks are limited to 64 characters.
        return 'sif:uc028:receipt:' . substr(hash('sha256', $environment . '|' . $digest), 0, 40);
    }

    public static function acquire(PDO $db, string $environment, string $digest): string
    {
        if ($db->inTransaction()) throw new \LogicException('Receipt lock must precede the transaction');
        $name = self::lockName($environment, $digest);
        if ((string) RefundRegistrationSql::column($db, 'SELECT GET_LOCK(?, 5)', [$name]) !== '1') {
            throw SifException::conflict('Private refund receipt is being processed; consult the original intake');
        }
        return $name;
    }

    public static function release(PDO $db, string $name): void
    {
        if ((string) RefundRegistrationSql::column($db, 'SELECT RELEASE_LOCK(?)', [$name]) !== '1') {
            throw SifException::unavailable('Private receipt lock release could not be verified');
        }
    }

    /** Return null for no committed import; ambiguity never becomes absence. */
    public static function imported(PDO $db, string $environment, string $digest): ?string
    {
        self::lockName($environment, $digest);
        $rows = RefundRegistrationSql::rows($db, "SELECT DISTINCT RESOURCE_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='REFUND_EVIDENCE' AND ACTION='REFUND_EVIDENCE_IMPORTED'
            AND RESULT='SUCCEEDED' AND SOURCE_ENVIRONMENT=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.source_sha256'))=?
            LIMIT 2", [$environment, $digest]);
        if ($rows === []) return null;
        if (count($rows) !== 1 || !is_string($rows[0]['RESOURCE_ID'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $rows[0]['RESOURCE_ID'])) {
            throw SifException::conflict('Receipt requires one independently verified private attestation');
        }
        return $rows[0]['RESOURCE_ID'];
    }
}
