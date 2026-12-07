<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Signed PAY-only status query; SELECTs only, never settles or retries a charge. */
final class RedsysGroupPaymentStatusService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue
    ) {
    }

    public function status(\PDO $db, string $dsOrder, int $idpag, ?string $uuidIntent = null): array
    {
        if ($idpag < 1 || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::validation('Invalid group receipt identity');
        }

        if ($uuidIntent !== null
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuidIntent) !== 1) {
            throw SifException::validation('Invalid group intent UUID');
        }
        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if (!is_array($intent)
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'GRUP'
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || ($uuidIntent !== null
                && strtolower((string) ($intent['UUID_INTENT'] ?? '')) !== strtolower($uuidIntent))) {
            // Do not disclose whether another DS_ORDER/IDPAG/variant exists.
            throw SifException::notFound('Group receipt not found');
        }

        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        $job = null;
        $payment = null;
        $allocations = [];

        if (is_array($notification) && ($notification['STATUS'] ?? null) === 'VALIDATED') {
            $job = $this->queue->findByNotificationId($db, (int) ($notification['ID'] ?? 0));
            if (is_array($job) && ($job['STATUS'] ?? null) === 'PROCESSED') {
                // Exactly one DS_ORDER-bound movement; no inferred CHARGE.
                $stmt = $db->prepare(
                    'SELECT UUID_PAYMENT, DS_ORDER, IDPAG, IMPORT, TIPUS_MOVIMENT, ESTAT
                     FROM payment_transaction
                     WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
                     LIMIT 2'
                );
                $stmt->execute([$dsOrder, $dsOrder]);
                $payments = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                if (count($payments) === 1) {
                    $payment = $payments[0];
                    $stmt = $db->prepare(
                        'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO, f.ESTAT_FACTURA
                         FROM payment_allocation pa
                         JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
                         WHERE pa.UUID_PAYMENT = ? ORDER BY pa.ID'
                    );
                    $stmt->execute([(string) ($payment['UUID_PAYMENT'] ?? '')]);
                    $allocations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                }
            }
        }

        return [
            'ds_order' => $dsOrder, 'idpag' => $idpag,
        ] + RedsysGroupPaymentStatusPolicy::project(
            $intent, $notification, $job, $payment, $allocations
        );
    }
}
