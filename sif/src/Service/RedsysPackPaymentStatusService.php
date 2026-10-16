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

    public function status(\PDO $db, string $dsOrder, int $idpag, string $uuidIntent): array
    {
        if ($idpag < 1 || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuidIntent) !== 1) {
            throw SifException::validation('Invalid PACK receipt status selector');
        }
        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if (!is_array($intent) || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'PACK'
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || strtolower((string) ($intent['UUID_INTENT'] ?? '')) !== strtolower($uuidIntent)) {
            throw SifException::notFound('PACK receipt status unavailable');
        }
        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        $job = is_array($notification)
            ? $this->queue->findByNotificationId($db, (int) ($notification['ID'] ?? 0))
            : null;
        // Inspect the physical ledger even for ERROR, cancellation, absent
        // callback or a nonterminal worker. Otherwise a contradictory CHARGE
        // could be displayed as a bank rejection or a fresh PENDING attempt.
        $statement = $db->prepare(
            "SELECT UUID_PAYMENT, DS_ORDER, IDPAG, IMPORT, TIPUS_MOVIMENT, ESTAT
               FROM payment_transaction
              WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
              ORDER BY UUID_PAYMENT LIMIT 2"
        );
        $statement->execute([$dsOrder, $dsOrder]);
        $charges = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $allocations = [];
        $funds = [];
        if (is_array($job) && strtoupper((string) ($job['STATUS'] ?? '')) === 'PROCESSED') {
            // A PROCESSED job is necessary but not sufficient. A charge without
            // complete fiscal allocation must never be shown as CONFIRMED.
            if (count($charges) === 1) {
                $statement = $db->prepare(
                    'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO, f.ESTAT_FACTURA
                       FROM payment_allocation pa
                  LEFT JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
                      WHERE pa.UUID_PAYMENT = ? ORDER BY pa.ID LIMIT 10001'
                );
                $statement->execute([(string) $charges[0]['UUID_PAYMENT']]);
                $allocations = $statement->fetchAll(\PDO::FETCH_ASSOC);
                if (count($allocations) > 10000) $allocations = [];
                $statement = $db->prepare(
                    "SELECT fm.UUID_FACTURA, fm.IMPORT, fm.ID_INSC_DESTI,
                            fm.CURRENCY, fl.SOURCE_TYPE, fl.SOURCE_ID
                       FROM enrollment_fund_movement fm
                  LEFT JOIN factura_linia fl ON fl.ID = fm.ID_FACTURA_LINIA
                       AND fl.UUID_FACTURA = fm.UUID_FACTURA
                      WHERE fm.UUID_PAYMENT = ? AND fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                   ORDER BY fm.ID LIMIT 20001"
                );
                $statement->execute([(string) $charges[0]['UUID_PAYMENT']]);
                $funds = $statement->fetchAll(\PDO::FETCH_ASSOC);
                if (count($funds) > 20000) $funds = [];
            }
        }
        $result = PackReturnReceiptStatusPolicy::classify(
            $intent, $notification, $job, $charges, $allocations, $funds
        );
        // Only the authenticated PAY service sees these correlation identifiers;
        // the browser adapter exposes the enumerated state, never fiscal IDs.
        return [
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'uuid_intent' => strtolower($uuidIntent),
            'source_type' => 'PACK',
            'status' => $result['status'],
            'uuid_payment' => $result['uuid_payment'],
            'invoice_count' => $result['invoice_count'],
            'document_status' => 'NOT_CHECKED',
        ];
    }
}
