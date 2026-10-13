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
    public function enqueue(PDO $sif, string $invoiceUuid): void
    {
        $stmt = $sif->prepare(
            "INSERT INTO web_invoice_relation_outbox (UUID_FACTURA, STATUS)
             VALUES (?, 'PENDING')
             ON DUPLICATE KEY UPDATE UUID_FACTURA = UUID_FACTURA"
        );
        $stmt->execute([$invoiceUuid]);
    }

    /** Lease one committed event; do not hold a SIF transaction across WEB I/O. */
    public function claim(PDO $sif): ?array
    {
        $sif->beginTransaction();
        try {
            $row = $sif->query(
                "SELECT UUID_FACTURA, ATTEMPTS
                 FROM web_invoice_relation_outbox
                 WHERE (
                     STATUS IN ('PENDING', 'RETRY') AND NEXT_ATTEMPT_AT <= NOW(6)
                 ) OR (
                     STATUS = 'IN_PROGRESS' AND LEASE_UNTIL < NOW(6)
                 )
                 ORDER BY CREATED_AT, UUID_FACTURA
                 LIMIT 1 FOR UPDATE SKIP LOCKED"
            )->fetch(PDO::FETCH_ASSOC);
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
            $stmt->execute([$token, $row['UUID_FACTURA']]);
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

    public function finish(PDO $sif, array $claim, string $state, string $code): bool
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
            $stmt->execute([$state, $code, $seconds, $claim['uuid'], $claim['token']]);
            if ($stmt->rowCount() !== 1) {
                $sif->rollBack();
                return false;
            }
            $event = $sif->prepare(
                'INSERT INTO web_invoice_relation_projection_event
                 (UUID_FACTURA, LEASE_TOKEN, ATTEMPT, RESULT_STATUS, RESULT_CODE)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $event->execute([$claim['uuid'], $claim['token'], $claim['attempt'], $state, $code]);
            $sif->commit();
            return true;
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }
}
