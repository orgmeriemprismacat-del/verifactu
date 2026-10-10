<?php
/** A caller must never blindly retry a mutation after these outcomes. */
final class Uc108AtomicOutcomeException extends RuntimeException
{
    public function __construct(public readonly string $outcome, Throwable $cause)
    {
        parent::__construct('UC-108 ' . $outcome, 0, $cause);
    }
}

/**
 * UC-108 lock + transaction boundary. Caller owns the live DB connection.
 * The callback owns the SQL (including duplicate check and durable outbox).
 * No SMTP, Moodle, or HTTP side effects inside the callback.
 * Without real DDL and cooperating writers, this does NOT prove uniqueness.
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
            $document = strtoupper(preg_replace('/[\s.\-]+/', '', $document));
        }
        $digest = hash('sha256', json_encode([$courseCode, $documentType, $document], JSON_THROW_ON_ERROR));
        return 'UC108:' . substr($digest, 0, 58);
    }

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
        $commitAttempted = false;
        $committed = false;
        $result = null;
        $failure = null;

        try {
            if ($db->reserveNamedLock($key, $timeoutSeconds) === false) {
                throw new RuntimeException('UC-108 lock unavailable');
            }
            $locked = true;
            if ($db->beginTransaction() === false) {
                throw new RuntimeException('UC-108 transaction unavailable');
            }
            $transactionOpen = true;
            $result = $callback($db);
            $commitAttempted = true;
            if ($db->commitTransaction() === false) {
                throw new RuntimeException('UC-108 commit refused');
            }
            $transactionOpen = false;
            $committed = true;
        } catch (Throwable $error) {
            $failure = $error;
            if ($transactionOpen) {
                try {
                    if ($db->rollbackTransaction() === false) {
                        throw new RuntimeException('UC-108 rollback refused');
                    }
                } catch (Throwable $rollbackError) {
                    // An unsuccessful rollback cannot prove the DB state.
                    $failure = new Uc108AtomicOutcomeException(
                        $commitAttempted ? 'COMMIT_OUTCOME_UNKNOWN' : 'ROLLBACK_UNCERTAIN',
                        $error
                    );
                }
            }
            if ($commitAttempted && !($failure instanceof Uc108AtomicOutcomeException)) {
                // A failed/ambiguous COMMIT cannot be made safe by a later ROLLBACK.
                $failure = new Uc108AtomicOutcomeException('COMMIT_OUTCOME_UNKNOWN', $error);
            }
        }

        if ($locked) {
            try {
                if ($db->releaseNamedLock($key) === false) {
                    throw new RuntimeException('UC-108 lock release refused');
                }
            } catch (Throwable $releaseError) {
                if ($committed) {
                    $failure = new Uc108AtomicOutcomeException('COMMITTED_RELEASE_FAILED', $releaseError);
                } elseif ($failure !== null) {
                    // Preserve the primary failure instead of overwriting it in finally.
                    $failure = new Uc108AtomicOutcomeException('FAILED_RELEASE_FAILED', $failure);
                } else {
                    $failure = new Uc108AtomicOutcomeException('RELEASE_FAILED', $releaseError);
                }
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
        return $result;
    }
}

