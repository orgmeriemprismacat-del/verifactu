<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * Worker boundary: only an explicit development/test opt-in can enter the
 * new atomic path. Legacy GRUP/PACK paths remain unchanged otherwise.
 */
final class SharedReceiptWorkerBridge
{
    public function settle(
        \PDO $db,
        InvoiceService $invoices,
        string $uuidOperation,
        string $dsOrder,
        array $billing,
        ?callable $onSettledInTransaction = null
    ): array {
        if (!(new SharedReceiptRuntimePolicy())->enabled()) {
            throw SifException::conflict('Shared PACK/GRUP runtime is not authorized');
        }
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
        $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder);
        if (!is_array($intent)
            || !in_array((string) $intent['SOURCE_TYPE'], ['PACK','GRUP'], true)
            || (int) $intent['IDPAG'] <= 0) {
            throw SifException::conflict('Shared receipt has no approved PACK/GRUP intent');
        }

        // The mutable legacy snapshot is not authoritative for a corrected
        // invoice recipient. Prefer SIF's immutable, validated PAY confirmation.
        $frozenSnapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($frozenSnapshot)) {
            throw SifException::conflict('Shared checkout intent has an invalid frozen snapshot');
        }
        // The current shared executor creates at most one new fiscal F1.
        // Explicit per-inscription recipient maps must not be silently reduced
        // to its single confirmed_billing (even if upstream intent checks change).
        SharedSingleRecipientWorkerBoundary::assertSupported(
            $frozenSnapshot, (string) $intent['SOURCE_TYPE']
        );
        if (array_key_exists('confirmed_billing', $frozenSnapshot)) {
            if (!is_array($frozenSnapshot['confirmed_billing'])) {
                throw SifException::conflict('Shared checkout has invalid confirmed recipient');
            }
            $billing = $frozenSnapshot['confirmed_billing'];
        }

        $result = $invoices->settleSharedConfirmedReceipt(
            $uuidOperation, $dsOrder, $billing,
            [new SharedReceiptCheckoutPayerResolver(), 'resolve'],
            'ON_RECEIPT',
            $onSettledInTransaction
        );
        $invoiceUuid = (string) ($result['new_invoice_uuid'] ?? '');
        if ($invoiceUuid === '') {
            $allocation = $result['invoice_allocations'][0] ?? null;
            $invoiceUuid = is_array($allocation)
                ? (string) ($allocation['uuid_factura'] ?? '') : '';
        }
        if ($invoiceUuid === '') {
            throw SifException::conflict('Shared receipt has no fiscal invoice identity');
        }
        $stmt = $db->prepare(
            'SELECT NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$invoiceUuid]);
        $fiscal = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($fiscal) || (string) $fiscal['ESTAT_FACTURA'] !== 'ISSUED') {
            throw SifException::conflict('Shared receipt references an invalid issued invoice');
        }
        $notification = (new \Prisma\Sif\Repository\RedsysNotificationRepository())
            ->findByDsOrder($db, $dsOrder);
        $date = is_array($notification)
            ? (new ConfirmedRedsysReceiptDate())->fromNotification($notification)
                ?? (string) ($notification['CREATED_AT'] ?? '')
            : '';
        if ($date === '') {
            throw SifException::conflict('Missing confirmed shared receipt date');
        }
        $result['uuid_factura'] = $invoiceUuid;
        $result['num_visible'] = (string) $fiscal['NUM_VISIBLE'];
        $result['status'] = [
            'invoice' => (string) $fiscal['ESTAT_FACTURA'],
            'payment' => (string) $fiscal['ESTAT_COBRAMENT'],
            'aeat' => (string) $fiscal['ESTAT_AEAT'],
        ];
        // A postcommit adapter reads the SIF ledger again; the worker is not
        // completed until its legacy projection succeeds or is retried.
        $result['shared_receipt_sync'] = [
            'source_type' => (string) $intent['SOURCE_TYPE'],
            'uuid_operation' => strtolower($uuidOperation),
            'ds_order' => $dsOrder,
            'idpag' => (int) $intent['IDPAG'],
            'movement_date' => $date,
        ];
        return $result;
    }
}
