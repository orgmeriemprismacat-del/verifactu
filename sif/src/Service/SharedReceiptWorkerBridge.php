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
        ?callable $onSettledInTransaction = null,
        ?PackRecipientSettlementScope $recipientScope = null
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
        if ($recipientScope !== null) $recipientScope->assertFrozen($frozenSnapshot);
        else SharedSingleRecipientWorkerBoundary::assertSupported($frozenSnapshot, (string) $intent['SOURCE_TYPE']);
        if (array_key_exists('confirmed_billing', $frozenSnapshot)) {
            if (!is_array($frozenSnapshot['confirmed_billing'])) {
                throw SifException::conflict('Shared checkout has invalid confirmed recipient');
            }
            $billing = $frozenSnapshot['confirmed_billing'];
        }

        // The fiscal reconciliation must happen inside InvoiceService's
        // transaction, BEFORE its only commit (including idempotent replay).
        // Keep the existing PACK notification callback in the same transaction.
        $verifiedFiscalResult = null;
        $validateBeforeCommit = function (\PDO $tx, array $settled) use (
            &$verifiedFiscalResult, $intent, $onSettledInTransaction
        ): array {
            $verifiedFiscalResult = (new SharedReceiptFiscalDocumentReader())
                ->projectLocked($tx, $settled, (string) $intent['EXPECTED_AMOUNT']);
            return $onSettledInTransaction !== null
                ? $onSettledInTransaction($tx, $settled) : [];
        };
        $result = $invoices->settleSharedConfirmedReceipt(
            $uuidOperation, $dsOrder, $billing,
            [new SharedReceiptCheckoutPayerResolver(), 'resolve'],
            'ON_RECEIPT',
            $validateBeforeCommit, $recipientScope
        );
        if ($verifiedFiscalResult === null) {
            throw SifException::conflict('Shared receipt did not validate fiscal documents before commit');
        }
        // The callback projection contains only validated scalar/display
        // fields and leaves notification_outbox produced by the original
        // in-transaction callback intact.
        $result = array_replace($result, $verifiedFiscalResult);
        if ($onSettledInTransaction === null) {
            unset($result['notification_outbox']);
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
