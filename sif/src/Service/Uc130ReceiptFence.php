<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Serializes the UC130 commercial callback with authoritative SIF writes.
 *
 * The separately reviewed candidate schema installs a shared row-lock trigger
 * on every table read by UC130 fiscal coverage. This class also retains table
 * metadata locks, so DROP TRIGGER, TRUNCATE and table DDL cannot bypass those
 * triggers during the callback. Installation is attested on every invocation.
 *
 * Use the SAME PDO for the coverage reader and this fence. The callback may
 * commit its own commercial DB transaction; this is NOT a distributed commit,
 * bank lock, tariff lock or authorization to change fiscal records.
 */
final class Uc130ReceiptFence
{
    public const PROTOCOL_VERSION = 'UC130-RF-1';
    public const MUTEX_TABLE = 'uc130_receipt_fence_mutex';

    private ?Closure $releaseFailureObserver;

    public function __construct(private PDO $sif, private int $lockTimeoutSeconds = 5,
        ?callable $releaseFailureObserver = null)
    {
        if ($lockTimeoutSeconds < 1 || $lockTimeoutSeconds > 30) {
            throw new RuntimeException('UC130_PAYMENT_FENCE_TIMEOUT_INVALID', 503);
        }
        $this->releaseFailureObserver = $releaseFailureObserver === null
            ? null : Closure::fromCallable($releaseFailureObserver);
    }

    /** @return list<string> */
    public static function guardedTables(): array
    {
        return ['payment_transaction', 'payment_allocation', 'factura',
            'factura_linia', 'fact_rels', 'redsys_payment_intent',
            'redsys_notifications', 'redsys_callback_queue',
            'redsys_verified_intent_retirement'];
    }

    /** @return array<string,array{table:string,event:string,timing:string,body:string}> */
    public static function expectedTriggers(): array
    {
        $body = "BEGIN\n"
            . "    DECLARE selected_version VARCHAR(32) DEFAULT NULL;\n"
            . "    SELECT protocol_version INTO selected_version\n"
            . "      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;\n"
            . "    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN\n"
            . "        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';\n"
            . "    END IF;\nEND";
        $result = [];
        foreach (self::guardedTables() as $table) {
            foreach (['bi'=>'INSERT', 'bu'=>'UPDATE', 'bd'=>'DELETE'] as $suffix=>$event) {
                $result['trg_uc130_rf_' . $table . '_' . $suffix] = [
                    'table'=>$table, 'event'=>$event, 'timing'=>'BEFORE', 'body'=>$body,
                ];
            }
        }
        return $result;
    }

    public function __invoke(string $actor, string $company, array $enrollmentIds,
        callable $operation): mixed
    {
        self::validateScope($actor, $company, $enrollmentIds);
        if ($this->sif->inTransaction()) {
            throw new RuntimeException('UC130_PAYMENT_FENCE_NESTED_TRANSACTION', 503);
        }
        $savedTimeouts = null;
        $admission = null;
        $operationEntered = false;
        $operationCompleted = false;
        try {
            $this->assertWritablePrimary();
            // Admission is shared with the canonical UC130 intent consumer.
            // It precedes BOTH the SIF sentinel and WEB/commercial locks, and
            // survives the owner's separate per-line SIF commits. Without it,
            // the opposite cross-server lock order could time out cyclically.
            $database=(string)$this->sif->query('SELECT DATABASE()')->fetchColumn();
            if($database==='')throw new RuntimeException('selected schema required');
            $name='uc130:admission:'.substr(hash('sha256',$database),0,32);
            $q=$this->sif->prepare('SELECT GET_LOCK(?, ?)');$q->execute([$name,$this->lockTimeoutSeconds]);
            if((int)$q->fetchColumn()!==1)throw new RuntimeException('UC130 admission unavailable');
            $admission=$name;
            $savedTimeouts = $this->sif->query('SELECT @@SESSION.innodb_lock_wait_timeout AS row_timeout, '
                . '@@SESSION.lock_wait_timeout AS metadata_timeout')->fetch(PDO::FETCH_ASSOC);
            if (!is_array($savedTimeouts)) throw new RuntimeException('timeout unavailable');
            $this->sif->exec('SET SESSION innodb_lock_wait_timeout = ' . $this->lockTimeoutSeconds);
            $this->sif->exec('SET SESSION lock_wait_timeout = ' . $this->lockTimeoutSeconds);
            // Coverage must not reuse a pre-lock repeatable-read snapshot.
            $this->sif->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->sif->beginTransaction();

            // In an explicit transaction these reads retain MDL until rollback.
            // Acquire MDL BEFORE trusting trigger metadata, not the reverse.
            foreach (array_merge([self::MUTEX_TABLE], self::guardedTables()) as $table) {
                $this->sif->query('SELECT 1 FROM `' . $table . '` LIMIT 0')->closeCursor();
            }
            $this->assertInstallation();
            $stmt = $this->sif->query('SELECT protocol_version FROM uc130_receipt_fence_mutex '
                . 'WHERE mutex_id = 1 FOR UPDATE');
            $version = $stmt->fetchColumn();
            $stmt->closeCursor();
            if ($version !== self::PROTOCOL_VERSION) throw new RuntimeException('sentinel unavailable');
            // The row may have been held by a writer when MDL was acquired.
            // Attest again after waiting, with MDL and row lock both retained.
            $this->assertInstallation();
            $operationEntered = true;
            $result = $operation();
            $operationCompleted = true;
        } catch (Throwable $error) {
            if ($operationEntered) throw $error;
            throw new RuntimeException('UC130_PAYMENT_FENCE_UNAVAILABLE', 503, $error);
        } finally {
            try {
                if ($this->sif->inTransaction() && !$this->sif->rollBack()) {
                    $this->reportReleaseFailure($operationCompleted);
                }
            } catch (Throwable) { $this->reportReleaseFailure($operationCompleted); }
            // Cleanup errors must never turn an already committed commercial
            // result into a claimed rollback or cause a blind replay.
            if (is_array($savedTimeouts)) {
                try {
                    $this->sif->exec('SET SESSION innodb_lock_wait_timeout = ' . (int)$savedTimeouts['row_timeout']);
                    $this->sif->exec('SET SESSION lock_wait_timeout = ' . (int)$savedTimeouts['metadata_timeout']);
                } catch (Throwable) { $this->reportReleaseFailure($operationCompleted); }
            }
            if($admission!==null) {
                try {
                    $q=$this->sif->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$admission]);
                    if((int)$q->fetchColumn()!==1)$this->reportReleaseFailure($operationCompleted);
                }catch(Throwable){$this->reportReleaseFailure($operationCompleted);}
            }
        }
        return $result;
    }

    private function assertWritablePrimary(): void
    {
        if ($this->sif->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || !preg_match('/^8\./D', (string)$this->sif->getAttribute(PDO::ATTR_SERVER_VERSION))) {
            throw new RuntimeException('MySQL 8 required');
        }
        $flags = $this->sif->query('SELECT @@GLOBAL.read_only AS read_only, '
            . '@@GLOBAL.super_read_only AS super_read_only')->fetch(PDO::FETCH_ASSOC);
        if (!is_array($flags) || (int)$flags['read_only'] !== 0 || (int)$flags['super_read_only'] !== 0) {
            throw new RuntimeException('writable primary required');
        }
        // Row-based incoming replication does not execute local table triggers.
        // Permission failure is deliberately fatal, never assumed to mean none.
        $replicas = $this->sif->query('SHOW REPLICA STATUS')->fetchAll(PDO::FETCH_ASSOC);
        if ($replicas !== []) throw new RuntimeException('incoming replication is unsupported');
    }

    private function assertInstallation(): void
    {
        $tables = array_merge([self::MUTEX_TABLE], self::guardedTables());
        $stmt = $this->sif->prepare('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . self::marks($tables) . ')');
        $stmt->execute($tables);
        $found = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['ENGINE'] !== 'InnoDB') throw new RuntimeException('nontransactional coverage table');
            $found[] = $row['TABLE_NAME'];
        }
        sort($found, SORT_STRING); sort($tables, SORT_STRING);
        if ($found !== $tables) throw new RuntimeException('missing coverage table');

        // MySQL does not run child-table triggers for foreign-key cascades.
        // Any cascading parent must therefore be guarded by this protocol too.
        $stmt = $this->sif->prepare('SELECT TABLE_NAME, REFERENCED_TABLE_NAME, '
            . '(UNIQUE_CONSTRAINT_SCHEMA = DATABASE()) AS SAME_SCHEMA '
            . 'FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() '
            . 'AND TABLE_NAME IN (' . self::marks(self::guardedTables()) . ') '
            . "AND (UPDATE_RULE IN ('CASCADE','SET NULL') OR DELETE_RULE IN ('CASCADE','SET NULL'))");
        $stmt->execute(self::guardedTables());
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $constraint) {
            if ((int)$constraint['SAME_SCHEMA'] !== 1
                || !in_array($constraint['REFERENCED_TABLE_NAME'], self::guardedTables(), true)) {
                throw new RuntimeException('unguarded cascading coverage parent');
            }
        }

        $expected = self::expectedTriggers();
        $stmt = $this->sif->prepare('SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, '
            . 'EVENT_MANIPULATION, ACTION_ORIENTATION, ACTION_STATEMENT FROM information_schema.TRIGGERS '
            . 'WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN (' . self::marks(array_keys($expected)) . ')');
        $stmt->execute(array_keys($expected));
        $seen = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $name = $row['TRIGGER_NAME']; $trigger = $expected[$name] ?? null;
            if ($trigger === null || isset($seen[$name])
                || $row['EVENT_OBJECT_TABLE'] !== $trigger['table']
                || $row['ACTION_TIMING'] !== $trigger['timing']
                || $row['EVENT_MANIPULATION'] !== $trigger['event']
                || $row['ACTION_ORIENTATION'] !== 'ROW'
                || self::normalizedSql($row['ACTION_STATEMENT']) !== self::normalizedSql($trigger['body'])) {
                throw new RuntimeException('unrecognized receipt trigger');
            }
            $seen[$name] = true;
        }
        if (count($seen) !== count($expected)) throw new RuntimeException('missing receipt trigger');
    }

    private function reportReleaseFailure(bool $commercialResultKnown): void
    {
        $event = ['code'=>'UC130_RECEIPT_FENCE_RELEASE_REVIEW',
            'commercial_result_known'=>$commercialResultKnown, 'consult_commercial_journal'=>true];
        if ($this->releaseFailureObserver !== null) {
            try { ($this->releaseFailureObserver)($event); return; } catch (Throwable) {}
        }
        error_log('UC130_RECEIPT_FENCE_RELEASE_REVIEW; consult commercial journal; result_known='
            . ($commercialResultKnown ? '1' : '0'));
    }

    private static function validateScope(string $actor, string $company, array $ids): void
    {
        if (trim($actor) === '' || strlen($actor) > 120 || trim($company) === '' || strlen($company) > 128
            || preg_match('/[\x00-\x1f\x7f]/', $actor . $company)
            || !array_is_list($ids) || count($ids) < 1 || count($ids) > 5000) {
            throw new RuntimeException('UC130_PAYMENT_FENCE_SCOPE_INVALID', 422);
        }
        $seen = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || $id > 2147483647 || isset($seen[$id])) {
                throw new RuntimeException('UC130_PAYMENT_FENCE_SCOPE_INVALID', 422);
            }
            $seen[$id] = true;
        }
    }
    private static function marks(array $values): string { return implode(',', array_fill(0, count($values), '?')); }
    private static function normalizedSql(string $sql): string { return preg_replace('/\s+/', ' ', trim($sql)); }
}
