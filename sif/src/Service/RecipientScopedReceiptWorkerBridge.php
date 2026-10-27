<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Explicit dispatch for the new reserved protocol; never relaxes the old worker. */
final class RecipientScopedReceiptWorkerBridge
{
    public function settle(\PDO $db, InvoiceService $invoices, string $dsOrder, ?array $expectedSnapshot = null): array
    {
        (new RecipientScopedPaymentRuntimePolicy())->assertEnabled();
        (new RecipientScopedPaymentRuntimePolicy())->assertDatabase($db);
        $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder);
        if (!is_array($intent)) throw SifException::conflict('Recipient worker has no frozen original intent');
        $receipt = RecipientScopedReceiptContract::fromIntent($intent);
        if ($expectedSnapshot !== null
            && !hash_equals($receipt['snapshot_sha256'], (new PayloadIdempotencyValidator())->calculateHash($expectedSnapshot))) {
            throw SifException::conflict('Recipient worker snapshot differs from its original intent');
        }
        $result = $invoices->settleRecipientScopedConfirmedReceipt($receipt['uuid_operation'], $dsOrder);
        $notification = (new RedsysNotificationRepository())->findByDsOrder($db, $dsOrder);
        $date = is_array($notification)
            ? (new ConfirmedRedsysReceiptDate())->fromNotification($notification) ?? (string) ($notification['CREATED_AT'] ?? '')
            : '';
        if ($date === '') throw SifException::conflict('Recipient receipt lacks its original movement date');
        $result['shared_receipt_sync'] = [
            'source_type' => $receipt['source_type'], 'uuid_operation' => $receipt['uuid_operation'],
            'ds_order' => $dsOrder, 'idpag' => $receipt['idpag'], 'movement_date' => $date,
            'recipient_scoped_protocol' => RecipientScopedReceiptContract::PROTOCOL,
            'selected_inscription_ids' => $receipt['selected_inscription_ids'],
        ];
        return $result;
    }
}
