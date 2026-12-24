<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Service\RedsysOrderCriticalSection;
use Prisma\Sif\Service\RedsysWorkerResultClassifier;

final class RedsysCallbackQueueRepository
{
    public function __construct(private UuidGenerator $uuidGenerator)
    {
    }

    public function enqueue(\PDO $db, int $notificationId, string $uuidIntent): array
    {
        $uuidJob = $this->uuidGenerator->generate();

        try {
            $db->prepare(
                'INSERT INTO redsys_callback_queue (
                    UUID_JOB, NOTIFICATION_ID, UUID_INTENT, STATUS
                ) VALUES (?, ?, ?, ?)'
            )->execute([$uuidJob, $notificationId, $uuidIntent, 'QUEUED']);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByNotificationId($db, $notificationId);
            if ($existing === null) {
                throw $exception;
            }

            return $existing;
        }

        return $this->findByNotificationId($db, $notificationId)
            ?? throw new \RuntimeException('Could not reload queued Redsys callback');
    }

    public function findByNotificationId(\PDO $db, int $notificationId, bool $forUpdate = false): ?array
    {
        $stmt = $db->prepare('SELECT * FROM redsys_callback_queue WHERE NOTIFICATION_ID = ?' . ($forUpdate ? ' FOR UPDATE' : ''));
        $stmt->execute([$notificationId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Re-arm only an unclaimed terminal incident, preserving original job,
     * attempts and failure evidence. Caller owns the order lock, verified
     * signed receipt and payment-absence proof. Never acknowledge settlement. */
    public function retryVerifiedUnmaterializedIncident(\PDO $db, array $job): array
    {
        if (!\Prisma\Sif\Service\ManualWorkspaceTpvRecovery::TERMINAL_RELEASED
            || getenv('SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')!=='1')
            throw SifException::unavailable('Manual TPV incident retry disabled');
        if (!$db->inTransaction()) throw SifException::conflict('TPV incident retry requires transaction');
        $stmt=$db->prepare("UPDATE redsys_callback_queue SET STATUS='RETRY', AVAILABLE_AT=CURRENT_TIMESTAMP
            WHERE ID=? AND UUID_JOB=? AND UUID_INTENT=? AND NOTIFICATION_ID=? AND STATUS='INCIDENT' AND ATTEMPTS=?
            AND LOCKED_AT IS NULL AND LOCKED_BY IS NULL AND RESULT_JSON IS NULL
            AND UUID_PAYMENT IS NULL AND UUID_FACTURA IS NULL AND PROCESSED_AT IS NULL
            AND NOT EXISTS (SELECT 1 FROM redsys_payment_intent i JOIN payment_transaction p
                ON (p.DS_ORDER=i.DS_ORDER OR p.PROVIDER_REF=i.DS_ORDER OR p.REFERENCIA_BANCARIA=i.DS_ORDER)
                WHERE i.UUID_INTENT=redsys_callback_queue.UUID_INTENT)");
        $stmt->execute([(int)$job['ID'],$job['UUID_JOB'],$job['UUID_INTENT'],(int)$job['NOTIFICATION_ID'],(int)$job['ATTEMPTS']]);
        if($stmt->rowCount()!==1)throw SifException::conflict('Original TPV incident changed');
        return $this->findByNotificationId($db,(int)$job['NOTIFICATION_ID'],true)
            ?? throw SifException::conflict('Original TPV incident unavailable after retry');
    }

    /** Terminal accounting handoff, distinct from a worker lease ACK. The
     * historical command proves complete allocations before calling this. */
    public function completeHistoricalFiscalHandoff(\PDO $db,array $config,array $proof,array $result):array
    {
        if(!\Prisma\Sif\Service\ManualHistoricalTpvHandoff::enabled($config)||!$db->inTransaction()
            ||!in_array($result['completion_mode']??null,['MANUAL_HISTORICAL_FISCAL',\Prisma\Sif\Service\ManualHistoricalTpvHandoff::ACK_MODE],true)
            ||(($result['completion_mode']??null)===\Prisma\Sif\Service\ManualHistoricalTpvHandoff::ACK_MODE
                &&(($result['payment_registered']??null)!==false||($result['invoice_created']??null)!==false))||($result['status']??null)!=='PROCESSED'
            ||($result['ok']??null)!==true||($result['uuid_payment']??null)!==$proof['uuid_payment']
            ||!HistoricalFundFiscalLinkRepository::uuid($result['uuid_factura']??null))
            throw SifException::conflict('Invalid historical TPV terminal handoff');
        $ackOnly=$result['completion_mode']===\Prisma\Sif\Service\ManualHistoricalTpvHandoff::ACK_MODE;
        $status=$proof['job_status']??'INCIDENT';
        if($proof['uuid_job']!==null&&!in_array($status,$ackOnly?['INCIDENT','QUEUED','RETRY']:['INCIDENT'],true))
            throw SifException::conflict('Original TPV queue task has no admissible idle state');
        $job=$this->findByNotificationId($db,$proof['notification_id'],true);
        $json=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if($proof['uuid_job']===null){
            if($job!==null)throw SifException::conflict('Original TPV task appeared during handoff');
            $uuid=$this->uuidGenerator->generate();
            $q=$db->prepare("INSERT INTO redsys_callback_queue
                (UUID_JOB,NOTIFICATION_ID,UUID_INTENT,STATUS,RESULT_JSON,UUID_FACTURA,UUID_PAYMENT,PROCESSED_AT)
                VALUES (?,?,?,'PROCESSED',?,?,?,CURRENT_TIMESTAMP)");
            $args=[$uuid,$proof['notification_id'],$proof['uuid_intent'],$json,$result['uuid_factura'],$result['uuid_payment']];
        }else{
            if(!$job||$job['UUID_JOB']!==$proof['uuid_job']||$job['UUID_INTENT']!==$proof['uuid_intent']
                ||(int)$job['ID']!==$proof['job_id']||(int)$job['ATTEMPTS']!==$proof['attempts']
                ||$job['UPDATED_AT']!==$proof['job_updated_at']||$job['STATUS']!==$status
                ||$job['LOCKED_BY']!==null||$job['LOCKED_AT']!==null||$job['RESULT_JSON']!==null||$job['PROCESSED_AT']!==null
                ||$job['UUID_PAYMENT']!==$proof['job_payment']||$job['UUID_FACTURA']!==$proof['job_invoice'])
                throw SifException::conflict('Original TPV incident changed during fiscal handoff');
            // Preserve attempts and previous failure diagnostic; do not
            // claim a worker performed the accounting operation.
            $q=$db->prepare("UPDATE redsys_callback_queue SET STATUS='PROCESSED',RESULT_JSON=?,UUID_FACTURA=?,UUID_PAYMENT=?,PROCESSED_AT=CURRENT_TIMESTAMP
                WHERE ID=? AND UUID_JOB=? AND UUID_INTENT=? AND NOTIFICATION_ID=? AND STATUS=? AND ATTEMPTS=?
                AND UPDATED_AT <=> ? AND LOCKED_BY IS NULL AND LOCKED_AT IS NULL AND RESULT_JSON IS NULL AND PROCESSED_AT IS NULL
                AND UUID_PAYMENT <=> ? AND UUID_FACTURA <=> ?");
            $args=[$json,$result['uuid_factura'],$result['uuid_payment'],$proof['job_id'],$proof['uuid_job'],$proof['uuid_intent'],
                $proof['notification_id'],$status,$proof['attempts'],$proof['job_updated_at'],$proof['job_payment'],$proof['job_invoice']];
        }
        if(!$q->execute($args)||$q->rowCount()!==1)throw SifException::conflict('Original TPV handoff not persisted');
        return $this->findByNotificationId($db,$proof['notification_id'],true)
            ?? throw SifException::conflict('Original TPV terminal result unavailable');
    }

    public function claimNext(\PDO $db, string $workerId, \DateTimeImmutable $now): ?array
    {
        // A direct repository caller must not acquire a lease without an identity.
        if (trim($workerId) === '') {
            throw SifException::validation('Redsys worker identity is required');
        }
        $timestamp = $now->format('Y-m-d H:i:s');
        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                "SELECT q.*, n.DS_ORDER, i.SOURCE_TYPE, i.SOURCE_ID, i.SNAPSHOT_JSON
                 FROM redsys_callback_queue q
                 JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
                 JOIN redsys_payment_intent i ON i.UUID_INTENT = q.UUID_INTENT
                 WHERE q.STATUS IN ('QUEUED', 'RETRY') AND q.AVAILABLE_AT <= ?
                 ORDER BY q.AVAILABLE_AT, q.ID
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmt->execute([$timestamp]);
            $job = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$job) {
                $db->commit();

                return null;
            }

            $update = $db->prepare(
                "UPDATE redsys_callback_queue
                 SET STATUS = 'PROCESSING', ATTEMPTS = ATTEMPTS + 1,
                     LOCKED_AT = ?, LOCKED_BY = ?
                 WHERE ID = ? AND STATUS IN ('QUEUED', 'RETRY')"
            );
            $update->execute([$timestamp, $workerId, $job['ID']]);
            if ($update->rowCount() !== 1) {
                throw SifException::conflict('Redsys callback claim lost during acquisition');
            }
            $db->commit();

            $job['STATUS'] = 'PROCESSING';
            $job['ATTEMPTS'] = (int) $job['ATTEMPTS'] + 1;
            $job['LOCKED_AT'] = $timestamp;
            $job['LOCKED_BY'] = $workerId;

            return $job;
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }


    public function claimByDsOrder(
        \PDO $db,
        string $dsOrder,
        string $workerId,
        \DateTimeImmutable $now
    ): ?array {
        $dsOrder = trim($dsOrder);
        if (preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1 || trim($workerId) === '') {
            throw SifException::validation('DS_ORDER and worker identity are required');
        }
        $timestamp = $now->format('Y-m-d H:i:s');
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                "SELECT q.*, n.DS_ORDER, i.SOURCE_TYPE, i.SOURCE_ID, i.SNAPSHOT_JSON
                 FROM redsys_callback_queue q
                 JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
                 JOIN redsys_payment_intent i ON i.UUID_INTENT = q.UUID_INTENT
                 WHERE n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?
                   AND q.STATUS IN ('QUEUED', 'RETRY') AND q.AVAILABLE_AT <= ?
                 ORDER BY q.AVAILABLE_AT, q.ID LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$dsOrder, $dsOrder, $timestamp]);
            $job = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$job) {
                $db->commit();
                return null;
            }
            $update = $db->prepare(
                "UPDATE redsys_callback_queue
                 SET STATUS = 'PROCESSING', ATTEMPTS = ATTEMPTS + 1,
                     LOCKED_AT = ?, LOCKED_BY = ?
                 WHERE ID = ? AND STATUS IN ('QUEUED', 'RETRY')"
            );
            $update->execute([$timestamp, $workerId, $job['ID']]);
            if ($update->rowCount() !== 1) {
                throw SifException::conflict('Redsys callback claim lost during acquisition');
            }
            $db->commit();
            $job['STATUS'] = 'PROCESSING';
            $job['ATTEMPTS'] = (int) $job['ATTEMPTS'] + 1;
            $job['LOCKED_AT'] = $timestamp;
            $job['LOCKED_BY'] = $workerId;
            return $job;
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    /** Re-check after acquiring the DS_ORDER lock, BEFORE any business effect. */
    public function assertClaimOwned(
        \PDO $db,
        int $id,
        string $workerId,
        int $attempts
    ): void {
        if ($id <= 0 || trim($workerId) === '' || $attempts <= 0) {
            throw new StaleRedsysJobClaimException('Invalid Redsys callback claim');
        }
        // Current read. The caller keeps the shared order lock until the
        // processor and terminal queue transition complete; the reaper uses
        // that same lock and cannot steal a live claim during settlement.
        $stmt = $db->prepare(
            "SELECT 1 FROM redsys_callback_queue
             WHERE ID = ? AND STATUS = 'PROCESSING'
               AND LOCKED_BY = ? AND BINARY LOCKED_BY = BINARY ?
               AND ATTEMPTS = ? LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$id, $workerId, $workerId, $attempts]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw new StaleRedsysJobClaimException('Redsys callback job is not owned by this claim');
        }
    }

    public function markProcessed(\PDO $db, int $id, array $result, \DateTimeImmutable $now, string $workerId, int $attempts): void
    {
        // Defense in depth: callers other than the worker cannot persist a false success.
        if (($result['ok'] ?? null) !== true) {
            throw SifException::conflict('Cannot mark Redsys callback processed without success');
        }
        foreach (['uuid_factura', 'uuid_payment'] as $field) {
            if (!isset($result[$field]) || !is_string($result[$field]) || trim($result[$field]) === '') {
                throw SifException::conflict('Cannot mark Redsys callback processed without ' . $field);
            }
        }

        // Defense in depth for callers other than RedsysCallbackWorker: an
        // economic success cannot be persisted as PROCESSED with a conflicting,
        // non-text or false terminal status. The worker normalizes fiscal
        // projections before reaching this persistence boundary (UC-003 #994).
        try {
            if ((new RedsysWorkerResultClassifier())->classify($result) !== 'PROCESSED') {
                throw new \UnexpectedValueException('Incompatible Redsys terminal state');
            }
        } catch (\UnexpectedValueException $exception) {
            throw SifException::conflict('Cannot mark Redsys callback processed with invalid terminal status');
        }

        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw SifException::validation('Invalid Redsys callback result');
        }

        $stmt = $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'PROCESSED', RESULT_JSON = ?, UUID_FACTURA = ?, UUID_PAYMENT = ?,
                 PROCESSED_AT = ?, LOCKED_AT = NULL, LOCKED_BY = NULL, LAST_ERROR = NULL
             WHERE ID = ? AND STATUS = 'PROCESSING' AND LOCKED_BY = ? AND ATTEMPTS = ?"
        );
        $stmt->execute([
            $json,
            $result['uuid_factura'] ?? null,
            $result['uuid_payment'] ?? null,
            $now->format('Y-m-d H:i:s'),
            $id,
            $workerId,
            $attempts,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new StaleRedsysJobClaimException('Redsys callback job is not owned by this claim');
        }
    }

    public function markRetry(
        \PDO $db,
        int $id,
        \DateTimeImmutable $availableAt,
        string $error,
        string $workerId,
        int $attempts
    ): void {
        $stmt = $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'RETRY', AVAILABLE_AT = ?, LAST_ERROR = ?,
                 LOCKED_AT = NULL, LOCKED_BY = NULL
             WHERE ID = ? AND STATUS = 'PROCESSING' AND LOCKED_BY = ? AND ATTEMPTS = ?"
        );
        $stmt->execute([$availableAt->format('Y-m-d H:i:s'), $error, $id, $workerId, $attempts]);

        if ($stmt->rowCount() !== 1) {
            throw new StaleRedsysJobClaimException('Redsys callback job is not owned by this claim');
        }
    }

    public function markIncident(\PDO $db, int $id, string $error, string $workerId, int $attempts): void
    {
        $stmt = $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'INCIDENT', LAST_ERROR = ?, LOCKED_AT = NULL, LOCKED_BY = NULL
             WHERE ID = ? AND STATUS = 'PROCESSING' AND LOCKED_BY = ? AND ATTEMPTS = ?"
        );
        $stmt->execute([$error, $id, $workerId, $attempts]);

        if ($stmt->rowCount() !== 1) {
            throw new StaleRedsysJobClaimException('Redsys callback job is not owned by this claim');
        }
    }


    public function recoverStaleLockByDsOrder(
        \PDO $db,
        string $dsOrder,
        \DateTimeImmutable $now
    ): int {
        $dsOrder = trim($dsOrder);
        if (preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1) {
            throw SifException::validation('Valid DS_ORDER is required');
        }
        // The UPDATE must commit before releasing the session-level lock.
        if ($db->inTransaction()) {
            throw new \RuntimeException('REDSYS_RECOVERY_REQUIRES_AUTOCOMMIT');
        }
        try {
            $lock = RedsysOrderCriticalSection::acquire($db, $dsOrder, 0);
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'REDSYS_ORDER_LOCK_UNAVAILABLE') {
                // A live callback/worker owns this order, even if its queue
                // timestamp is older than the lease. Do not reclaim it.
                return 0;
            }
            throw $exception;
        }
        try {
            $stmt = $db->prepare(
                "UPDATE redsys_callback_queue q
                 JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
                 SET q.STATUS = 'RETRY', q.AVAILABLE_AT = ?, q.LOCKED_AT = NULL,
                     q.LOCKED_BY = NULL, q.LAST_ERROR = 'Recovered stale processing lock'
                 WHERE n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?
                   AND q.STATUS = 'PROCESSING' AND q.LOCKED_AT < ?"
            );
            $stmt->execute([
                $now->format('Y-m-d H:i:s'),
                $dsOrder,
                $dsOrder,
                $now->modify('-15 minutes')->format('Y-m-d H:i:s'),
            ]);
            return $stmt->rowCount();
        } finally {
            RedsysOrderCriticalSection::release($db, $lock);
        }
    }

    public function recoverStaleLocks(\PDO $db, \DateTimeImmutable $now): int
    {
        if ($db->inTransaction()) {
            throw new \RuntimeException('REDSYS_RECOVERY_REQUIRES_AUTOCOMMIT');
        }
        // Candidate discovery does not acquire row locks. Each current-state
        // UPDATE is serialized with that order's callback and fiscal worker.
        $stmt = $db->prepare(
            "SELECT DISTINCT n.DS_ORDER
             FROM redsys_callback_queue q
             JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
             WHERE q.STATUS = 'PROCESSING' AND q.LOCKED_AT < ?"
        );
        $stmt->execute([$now->modify('-15 minutes')->format('Y-m-d H:i:s')]);
        $orders = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        $recovered = 0;
        foreach ($orders as $order) {
            $recovered += $this->recoverStaleLockByDsOrder($db, (string) $order, $now);
        }
        return $recovered;
    }
}
