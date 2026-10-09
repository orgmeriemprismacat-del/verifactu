<?php
/**
 * UC-108: serialized transaction boundary for a single course + document.
 * A caller must supply an already connected ConnexioBBDDSTMT-compatible object.
 * No schema is assumed, and this class NEVER sends mail or issues invoices.
 *
 * The transaction callback MUST check for an existing registration before insert
 * and write any required outbox record before returning. Other writers must
 * obey the same lock, or the database must enforce uniqueness.
 */
final class Uc108AtomicEnrollment
{
    public static function lockName(string $courseCode, string $documentType, string $document): string
    {
        $courseCode = trim($courseCode);
        $documentType = trim($documentType);
        $document = trim($document);
        if ($courseCode === '' || !in_array($documentType, ['NIF/NIE', 'Altres'], true) || $document === '') {
            throw new InvalidArgumentException('Invalid UC-108 enrollment identity');
        }

        if ($documentType === 'NIF/NIE') {
            $document = strtoupper(preg_replace('/[\\s.\\-]+/', '', $document));
        }
        // A digest prevents document numbers and course identifiers leaking via
        // performance_schema or diagnostic reports containing named lock keys.
        $digest = hash('sha256', json_encode([$courseCode, $documentType, $document], JSON_THROW_ON_ERROR));
        return 'UC108:' . substr($digest, 0, 58); // MySQL GET_LOCK max 64 characters
    }

    /**
     * Caller owns connect/disconnect. Callback owns ALL SQL within the transaction.
     * Do not perform SMTP, Moodle calls, or HTTP requests inside callback.
     *
     * Required DB interface: reserveNamedLock, beginTransaction,
     * commitTransaction, rollbackTransaction, releaseNamedLock.
     * @return mixed Callback result, only after transaction commit succeeds.
     */
    public static function run(
        object $db,
        string $courseCode,
        string $documentType,
        string $document,
        callable $callback,
        int $timeoutSeconds = 10
    ): mixed {
        if ($timeoutSeconds < 0 || $timeoutSeconds > 30) {
            throw new InvalidArgumentException('Invalid UC-108 lock timeout');
        }
        $key = self::lockName($courseCode, $documentType, $document);
        $locked = false;
        $transactionOpen = false;
        try {
            $db->reserveNamedLock($key, $timeoutSeconds);
            $locked = true;
            $db->beginTransaction();
            $transactionOpen = true;

            $result = $callback($db);

            $db->commitTransaction();
            $transactionOpen = false;
            return $result;
        } catch (Throwable $error) {
            if ($transactionOpen) {
                try {
                    $db->rollbackTransaction();
                } catch (Throwable $rollbackError) {
                    throw new RuntimeException('UC-108 rollback failed', 0, $error);
                }
            }
            throw $error;
        } finally {
            if ($locked) {
                $db->releaseNamedLock($key);
            }
        }
    }
}
