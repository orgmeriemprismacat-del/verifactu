<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * SIF-owned outbox. enqueue() MUST run in the fiscal invoice transaction.
 * Claim/finish run after that transaction commits. WEB is never a fiscal issuer.
 */
final class WebInvoiceRelationOutbox
{
    public function enqueue(PDO $sif, string $invoiceUuid, bool $strict = false): void
    {
        $stmt = $sif->prepare(
            "INSERT INTO web_invoice_relation_outbox (UUID_FACTURA, STATUS)
             VALUES (?, 'PENDING')
             ON DUPLICATE KEY UPDATE UUID_FACTURA = UUID_FACTURA"
        );
        if ($strict && !$stmt instanceof \PDOStatement) throw new \RuntimeException('HISTORICAL_OUTBOX_WRITE_FAILED');
        $ok = $stmt->execute([$invoiceUuid]);
        if ($strict && ($ok !== true || $stmt->errorCode() !== '00000')) throw new \RuntimeException('HISTORICAL_OUTBOX_WRITE_FAILED');
    }

    /** Lease one committed event; do not hold a SIF transaction across WEB I/O. */
    public function claim(PDO $sif): ?array
    {
        return $this->claimScoped($sif, null);
    }

    /** Same lease protocol, explicitly restricted to the externally pinned plan. */
    public function claimForHistorical(PDO $sif, array $plan): ?array
    {
        try { WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan); }
        catch (\Throwable $error) {
            throw new \InvalidArgumentException('HISTORICAL_OUTBOX_SCOPE_REQUIRED', 0, $error);
        }
        $uuids = array_column($plan['cases'], 'uuid_factura');
        $profile = WebSifInvoiceBridgePlanner::historicalCohort($plan['policy']);
        if (count($uuids) !== $profile['count'] || count(array_unique($uuids)) !== $profile['count']) {
            throw new \InvalidArgumentException('HISTORICAL_OUTBOX_SCOPE_REQUIRED');
        }
        foreach ($uuids as $uuid) {
            if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
                throw new \InvalidArgumentException('HISTORICAL_OUTBOX_SCOPE_REQUIRED');
            }
        }
        return $this->claimScoped($sif, $uuids);
    }

    private function claimScoped(PDO $sif, ?array $uuids): ?array
    {
        $sif->beginTransaction();
        try {
            if ($uuids === null) {
                $row = $sif->query(
                    "SELECT UUID_FACTURA, ATTEMPTS
                     FROM web_invoice_relation_outbox
                     WHERE ((
                         STATUS IN ('PENDING', 'RETRY') AND NEXT_ATTEMPT_AT <= NOW(6)
                     ) OR (
                         STATUS = 'IN_PROGRESS' AND LEASE_UNTIL < NOW(6)
                     )) AND NOT EXISTS (
                         SELECT 1 FROM factura historical_document
                         WHERE historical_document.UUID_FACTURA=web_invoice_relation_outbox.UUID_FACTURA
                           AND (historical_document.ESTAT_FACTURA='HISTORICAL'
                             OR historical_document.ESTAT_AEAT='NO_VERIFACTU'
                             OR historical_document.SOURCE_CHANNEL='MIGRACIO')
                     )
                     ORDER BY CREATED_AT, UUID_FACTURA
                     LIMIT 1 FOR UPDATE SKIP LOCKED"
                )->fetch(PDO::FETCH_ASSOC);
            } else {
                $marks = implode(',', array_fill(0, count($uuids), '?'));
                $stmt = $sif->prepare("SELECT UUID_FACTURA, ATTEMPTS
                    FROM web_invoice_relation_outbox
                    WHERE UUID_FACTURA IN ($marks) AND (
                        (STATUS IN ('PENDING','RETRY') AND NEXT_ATTEMPT_AT <= NOW(6))
                        OR (STATUS='IN_PROGRESS' AND LEASE_UNTIL < NOW(6)))
                    ORDER BY CREATED_AT,UUID_FACTURA LIMIT 1 FOR UPDATE SKIP LOCKED");
                if (!$stmt instanceof \PDOStatement || $stmt->execute($uuids) !== true
                    || $stmt->errorCode() !== '00000') throw new \RuntimeException('HISTORICAL_OUTBOX_READ_FAILED');
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($stmt->errorCode() !== '00000') throw new \RuntimeException('HISTORICAL_OUTBOX_READ_FAILED');
            }
            if (!is_array($row)) {
                $sif->commit();
                return null;
            }
            $token = bin2hex(random_bytes(16));
            $stmt = $sif->prepare(
                "UPDATE web_invoice_relation_outbox
                 SET STATUS='IN_PROGRESS', LEASE_TOKEN=?,
                     LEASE_UNTIL=DATE_ADD(NOW(6), INTERVAL 180 SECOND),
                     ATTEMPTS=ATTEMPTS+1, LAST_CODE=NULL
                 WHERE UUID_FACTURA=?"
            );
            if ($uuids !== null && !$stmt instanceof \PDOStatement) throw new \RuntimeException('HISTORICAL_OUTBOX_WRITE_FAILED');
            $ok = $stmt->execute([$token, $row['UUID_FACTURA']]);
            if ($uuids !== null && ($ok !== true || $stmt->errorCode() !== '00000' || $stmt->rowCount() !== 1)) {
                throw new \RuntimeException('HISTORICAL_OUTBOX_WRITE_FAILED');
            }
            $sif->commit();
            return [
                'uuid' => (string) $row['UUID_FACTURA'],
                'token' => $token,
                'attempt' => (int) $row['ATTEMPTS'] + 1,
            ];
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }

    public function finish(PDO $sif, array $claim, string $state, string $code, bool $strict = false): bool
    {
        if (!in_array($state, ['DONE','RETRY','REVIEW_REQUIRED','SKIPPED'], true)
            || preg_match('/^[A-Z0-9_]{2,80}$/D', $code) !== 1) {
            throw new \InvalidArgumentException('Invalid WEB projection result');
        }
        $seconds = $state === 'RETRY'
            ? min(3600, (2 ** min((int) $claim['attempt'], 10)) * 5)
            : 0;
        $sif->beginTransaction();
        try {
            $stmt = $sif->prepare(
                "UPDATE web_invoice_relation_outbox
                 SET STATUS=?, LAST_CODE=?,
                     NEXT_ATTEMPT_AT=DATE_ADD(NOW(6), INTERVAL ? SECOND),
                     LEASE_TOKEN=NULL, LEASE_UNTIL=NULL
                 WHERE UUID_FACTURA=? AND STATUS='IN_PROGRESS'
                   AND LEASE_TOKEN=? AND LEASE_UNTIL >= NOW(6)"
            );
            if ($strict && !$stmt instanceof \PDOStatement) throw new \RuntimeException('HISTORICAL_OUTBOX_WRITE_FAILED');
            $ok = $stmt->execute([$state, $code, $seconds, $claim['uuid'], $claim['token']]);
            if ($strict && ($ok !== true || $stmt->errorCode() !== '00000')) throw new \RuntimeException('HISTORICAL_OUTBOX_WRITE_FAILED');
            if ($stmt->rowCount() !== 1) {
                $sif->rollBack();
                return false;
            }
            $event = $sif->prepare(
                'INSERT INTO web_invoice_relation_projection_event
                 (UUID_FACTURA, LEASE_TOKEN, ATTEMPT, RESULT_STATUS, RESULT_CODE)
                 VALUES (?, ?, ?, ?, ?)'
            );
            if ($strict && !$event instanceof \PDOStatement) throw new \RuntimeException('HISTORICAL_OUTBOX_EVENT_FAILED');
            $ok = $event->execute([$claim['uuid'], $claim['token'], $claim['attempt'], $state, $code]);
            if ($strict && ($ok !== true || $event->errorCode() !== '00000' || $event->rowCount() !== 1)) {
                throw new \RuntimeException('HISTORICAL_OUTBOX_EVENT_FAILED');
            }
            $sif->commit();
            return true;
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }
}
