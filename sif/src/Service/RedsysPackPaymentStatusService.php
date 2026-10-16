<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Signed internal, SELECT-only receipt status for a particular PACK attempt. */
final class RedsysPackPaymentStatusService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue
    ) {}

    public function status(\PDO $db, string $dsOrder, int $idpag): array
    {
        if ($idpag < 1 || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::validation('Invalid PACK receipt status selector');
        }
        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if (!is_array($intent) || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'PACK'
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder) {
            throw SifException::notFound('PACK receipt status unavailable');
        }
        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        $job = is_array($notification)
            ? $this->queue->findByNotificationId($db, (int) ($notification['ID'] ?? 0))
            : null;
        $charges = [];
        $allocations = [];
        if (is_array($job) && strtoupper((string) ($job['STATUS'] ?? '')) === 'PROCESSED') {
            // A PROCESSED job is necessary but not sufficient. A charge without
            // complete fiscal allocation must never be shown as CONFIRMED.
            $statement = $db->prepare(
                "SELECT UUID_PAYMENT, IMPORT, TIPUS_MOVIMENT, ESTAT
                   FROM payment_transaction
                  WHERE DS_ORDER = ? AND IDPAG = ? AND TIPUS_MOVIMENT = 'CHARGE'
                  ORDER BY UUID_PAYMENT LIMIT 3"
            );
            $statement->execute([$dsOrder, $idpag]);
            $charges = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (count($charges) === 1) {
                $statement = $db->prepare(
                    'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, f.ESTAT_FACTURA
                       FROM payment_allocation pa
                  LEFT JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
                      WHERE pa.UUID_PAYMENT = ? ORDER BY pa.ID LIMIT 1001'
                );
                $statement->execute([(string) $charges[0]['UUID_PAYMENT']]);
                $allocations = $statement->fetchAll(\PDO::FETCH_ASSOC);
                if (count($allocations) > 1000) $allocations = [];
            }
        }
        $result = PackReturnReceiptStatusPolicy::classify(
            $intent, $notification, $job, $charges, $allocations
        );
        // Only the authenticated PAY service sees these correlation identifiers;
        // the browser adapter exposes the enumerated state, never fiscal IDs.
        return [
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'source_type' => 'PACK',
            'status' => $result['status'],
            'uuid_payment' => $result['uuid_payment'],
            'invoice_count' => $result['invoice_count'],
            'document_status' => 'NOT_CHECKED',
        ];
    }
}
