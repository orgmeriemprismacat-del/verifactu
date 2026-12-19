<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * #2113 transitional DEV fence for the original individual CURS order.
 * Signed evidence/DS_ORDER are retained by the existing queue/incident path.
 * Never reinterpret an original order as WITHDRAWN_COURSE_DEBT.
 */
final class RedsysCancellationCallbackFence
{
    public function run(\PDO $web, array $job, callable $process): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? ''))) !== 'CURS') {
            return $process();
        }

        $snapshot = json_decode((string) ($job['SNAPSHOT_JSON'] ?? ''), true);
        $id = (string) ($job['SOURCE_ID'] ?? '');
        $idpag = (string) ($snapshot['payment']['idpag'] ?? '');
        if (!is_array($snapshot) || !preg_match('/^[1-9][0-9]*$/D', $id)
            || !preg_match('/^[1-9][0-9]*$/D', $idpag)
            || (string) ($snapshot['inscription']['ID'] ?? '') !== $id) {
            throw SifException::conflict('Original course callback identity is not verifiable');
        }

        if ($web->inTransaction()) {
            throw SifException::unavailable('Cancellation callback fence requires independent WEB session');
        }

        // Same WEB mutex as IntranetCancellationCommand and applyTransitional.
        // Lock contention is transient, not evidence that the payment failed.
        $lock = 'intra-cancel-2008:' . $id;
        $stmt = $web->prepare('SELECT GET_LOCK(?,2)');
        if (!$stmt || !$stmt->execute([$lock]) || (int) $stmt->fetchColumn() !== 1) {
            throw SifException::unavailable('Cancellation callback WEB lock unavailable');
        }
        try {
            $stmt = $web->prepare(
                'SELECT ID, IDPAG, `INSC CURS` AS state, DATA_BAIXA FROM inscripcions WHERE ID=?'
            );
            if (!$stmt || !$stmt->execute([$id])) {
                throw SifException::unavailable('Cancellation callback WEB state unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) !== 1
                || (string) ($rows[0]['ID'] ?? '') !== $id
                || (string) ($rows[0]['IDPAG'] ?? '') !== $idpag
                || !array_key_exists('DATA_BAIXA', $rows[0])
                || !isset($rows[0]['state'])) {
                throw SifException::conflict('Original course callback WEB identity changed; reconcile signed receipt');
            }
            if ((string) $rows[0]['state'] === 'X'
                || !in_array((string) $rows[0]['DATA_BAIXA'], ['', '0000-00-00', '0000-00-00 00:00:00'], true)) {
                // A 409 becomes a durable queue INCIDENT via RedsysCallbackWorker.
                // Includes previously committed receipts needing postcommit review:
                // do not replay legacy projection or send ordinary payment notices.
                throw SifException::conflict('REDSYS_CALLBACK_AFTER_WITHDRAWAL: reconcile signed receipt before any settlement');
            }
            // Keep the lock across fiscal work AND WEB projection/notice enqueue.
            return $process();
        } finally {
            $release = $web->prepare('SELECT RELEASE_LOCK(?)');
            if (!$release || !$release->execute([$lock]) || (int) $release->fetchColumn() !== 1) {
                throw SifException::unavailable('Cancellation callback WEB lock release failed');
            }
        }
    }
}
