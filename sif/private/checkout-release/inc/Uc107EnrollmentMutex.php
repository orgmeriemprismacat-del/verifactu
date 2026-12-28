<?php
declare(strict_types=1);

/**
 * UC-107: safety boundary for a single enrollment attempt.
 * The store must use the SAME WEB MySQL server as the enrollment writer.
 * Every writer for the same academic key must adopt this guard for mutual exclusion.
 */
interface Uc107EnrollmentMutexStore
{
    /** Authoritative selected WEB schema; never a client-controlled value. */
    public function databaseScope(): string;
    public function acquire(string $lockName, int $timeoutSeconds): bool;
    /** Fail-closed if the current DB session no longer owns the named lock. */
    public function assertOwned(string $lockName): void;
    /**
     * SQL comparison for the original DNI/CURS/MES writer values and validated
     * integer ANY under the acquired lock (statuses '0'/'1'). Do NOT pass
     * the uppercased GET_LOCK key as the SQL identity.
     */
    public function hasMatchingEnrollment(array $key): bool;
    public function release(string $lockName): void;
}

/**
 * Additional proof needed by multi-participant writers. All mutexes, receipt
 * claims and final enrollment INSERTs must use the SAME physical mysqli
 * session; matching schema names alone does not prove mutual exclusion.
 */
interface Uc107EnrollmentConnectionBoundStore extends Uc107EnrollmentMutexStore
{
    public function assertSameConnection(mysqli $db): void;
}

/**
 * Preserve BOTH causes if cleanup fails while another failure is in flight.
 * The operation must be reconciled before a retry; neither outcome is success.
 */
final class Uc107LockCleanupException extends RuntimeException
{
    public function __construct(Throwable $primaryFailure, private Throwable $unlockFailure)
    {
        parent::__construct('UC107_UNLOCK_FAILED_AFTER_ERROR', 0, $primaryFailure);
    }

    public function unlockFailure(): Throwable
    {
        return $this->unlockFailure;
    }
}

final class Uc107EnrollmentMutex
{
    /**
     * Lock spans the full callback, INCLUDING any pre-insert IDPAG/SMTP and DB commit.
     * Caller must finish durable insertion before returning persisted=true.
     * Duplicates follow DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.
     * The guard does not authorize payment, invoicing or other admission rules.
     *
     * @return array{status:string,reason?:string,result?:array,write_authorized:bool}
     */
    public static function run(
        Uc107EnrollmentMutexStore $store,
        array $identity,
        callable $persistEnrollment,
        int $timeoutSeconds = 5
    ): array {
        if ($timeoutSeconds < 0 || $timeoutSeconds > 30) {
            throw new InvalidArgumentException('UC107_INVALID_LOCK_TIMEOUT');
        }
        $key = self::normalize($identity);
        // The named lock deliberately uses a coarser uppercase academic key.
        // The SELECT must compare the values the writer will insert instead:
        // on a case-sensitive WEB collation, rewriting them to uppercase can
        // miss the existing exact row or invent a duplicate that SQL does not
        // consider equal. Keep the same distinction as EnrollmentWriteScope.
        $lookup = [
            'dni' => (string) $identity['dni'],
            'curs' => (string) $identity['curs'],
            'any' => $key['any'],
            'mes' => (string) $identity['mes'],
        ];
        // GET_LOCK is SERVER-global: DEV/PRE/PROD can share one MySQL server.
        // The actual selected WEB database must be part of the lock identity.
        $scope = self::requireDatabaseScope($store->databaseScope());
        $name = self::lockName($key, $scope);
        if (!$store->acquire($name, $timeoutSeconds)) {
            return [
                'status' => 'RETRY_LATER',
                'reason' => 'LOCK_UNAVAILABLE',
                'write_authorized' => false,
            ];
        }
        $primaryFailure = null;
        try {
            if ($store instanceof Uc107MysqliEnrollmentMutexStore) $store->acquireCourseEdition($name,$identity);
            self::assertOwnedAndScope($store, $name, $scope);
            if ($store->hasMatchingEnrollment($lookup)) {
                return [
                    'status' => 'DUPLICATE',
                    'reason' => 'EXISTING_ACTIVE_ENROLLMENT',
                    'write_authorized' => false,
                ];
            }
            // A connection lost while checking the candidate must not start a write.
            self::assertOwnedAndScope($store, $name, $scope);
            // This technical guard cannot replace other business/fiscal authorizations.
            $result = $persistEnrollment();
            // The caller may have closed/replaced its MySQL connection mid-write.
            // Do not acknowledge such an uncertain commit as a successful write.
            self::assertOwnedAndScope($store, $name, $scope);
            if (!is_array($result) || ($result['persisted'] ?? null) !== true) {
                throw new RuntimeException('UC107_PERSISTENCE_NOT_CONFIRMED');
            }
            return ['status' => 'WRITE_ACKNOWLEDGED', 'result' => $result, 'write_authorized' => false];
        } catch (Throwable $failure) {
            $primaryFailure = $failure;
            throw $failure;
        } finally {
            // A failed unlock must never conceal the original writer/connection
            // failure: both causes are necessary for safe incident recovery.
            try {
                $store->release($name);
            } catch (Throwable $unlockFailure) {
                if ($primaryFailure !== null) {
                    throw new Uc107LockCleanupException($primaryFailure, $unlockFailure);
                }
                throw $unlockFailure;
            }
        }
    }

    /**
     * The callback must never quietly switch to another database on the same
     * mysqli session, because the lock is scoped to the starting WEB schema.
     */
    private static function assertOwnedAndScope(
        Uc107EnrollmentMutexStore $store,
        string $lockName,
        string $scope
    ): void {
        $store->assertOwned($lockName);
        if (self::requireDatabaseScope($store->databaseScope()) !== $scope) {
            throw new RuntimeException('UC107_DATABASE_SCOPE_CHANGED');
        }
    }

    private static function requireDatabaseScope(string $scope): string
    {
        if (trim($scope) === '' || strlen($scope) > 256
            || preg_match('/[\x00-\x1f\x7f]/', $scope) === 1) {
            throw new RuntimeException('UC107_DATABASE_SCOPE_INVALID');
        }
        return $scope;
    }

    /** @return array{dni:string,curs:string,any:int,mes:string} */
    public static function normalize(array $input): array
    {
        $data = [];
        foreach (['dni', 'curs', 'any', 'mes'] as $field) {
            if (!isset($input[$field]) || !is_string($input[$field]) && !is_int($input[$field])) {
                throw new InvalidArgumentException('UC107_INVALID_' . strtoupper($field));
            }
            $raw = trim((string) $input[$field]);
            if ($raw === '' || preg_match('/[\x00-\x1f\x7f]/', $raw) === 1) {
                throw new InvalidArgumentException('UC107_INVALID_' . strtoupper($field));
            }
            // Until WEB collation and identity policy are revalidated, refuse
            // non-ASCII bytes: PHP strtoupper() cannot mirror MySQL's Unicode
            // case/accent equivalences, which could produce different mutexes
            // for values that SQL considers equal.
            if (preg_match('/[^\x20-\x7e]/', $raw) === 1) {
                throw new InvalidArgumentException('UC107_AMBIGUOUS_COLLATION');
            }
            $data[$field] = $raw;
        }
        if (!preg_match('/^[0-9]{4}$/D', $data['any'])) {
            throw new InvalidArgumentException('UC107_INVALID_ANY');
        }
        // Match WEB's DNI / CURS / MES source fields, not email or IDPAG.
        // UC087: inscripcions.DNI is widened to VARCHAR(30) by a versioned
        // WEB migration. Keep the other academic identity bounds unchanged.
        if (strlen($data['dni']) > 30 || strlen($data['curs']) > 10 || strlen($data['mes']) > 2) {
            throw new InvalidArgumentException('UC107_INVALID_LENGTH');
        }
        return [
            'dni' => strtoupper($data['dni']),
            'curs' => strtoupper($data['curs']),
            'any' => (int) $data['any'],
            'mes' => strtoupper($data['mes']),
        ];
    }

    /** A hashed key avoids putting personal data in a MySQL named lock. */
    public static function lockName(array $normalized, string $databaseScope): string
    {
        $databaseScope = self::requireDatabaseScope($databaseScope);
        $encoded = json_encode(
            [$databaseScope, $normalized['dni'], $normalized['curs'], $normalized['any'], $normalized['mes']],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );
        return 'uc107:reg:' . substr(hash('sha256', $encoded), 0, 54);
    }
}
