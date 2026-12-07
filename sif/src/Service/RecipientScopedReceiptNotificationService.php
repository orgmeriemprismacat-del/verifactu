<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** Durable receipt-only notice to the fiscal contact confirmed for this payment. */
final class RecipientScopedReceiptNotificationService
{
    private NotificationOutboxRepository $outbox;

    public function __construct(?NotificationOutboxRepository $outbox = null)
    {
        $this->outbox = $outbox ?? new NotificationOutboxRepository(new UuidGenerator());
    }

    public function enqueue(\PDO $db, string $dsOrder, array $snapshot, array $settled): array
    {
        if (!$db->inTransaction()) throw SifException::conflict('Recipient outbox must share the settlement transaction');
        $evidence = (new RecipientScopedReceiptEvidence())->receipt($db, $dsOrder, true);
        if (!hash_equals($evidence['scope']['snapshot_sha256'], (new PayloadIdempotencyValidator())->calculateHash($snapshot))) {
            throw SifException::conflict('Recipient outbox snapshot differs from its frozen intent');
        }
        $scope = $evidence['scope'];
        if (($settled['ok'] ?? null) !== true || ($settled['uuid_payment'] ?? null) !== $scope['uuid_payment']
            || (isset($settled['recipient_key']) && $settled['recipient_key'] !== $scope['recipient_key'])
            || (isset($settled['selected_inscription_ids']) && $settled['selected_inscription_ids'] !== $scope['inscription_ids'])) {
            throw SifException::conflict('Recipient outbox has a different settlement scope');
        }
        $candidate = $settled['invoice_allocations'] ?? null;
        if (!is_array($candidate) || !array_is_list($candidate)) throw SifException::conflict('Recipient outbox lacks settlement allocations');
        // MySQL JSON may reorder object members on a replay. Compare the
        // complete known allocation shape without depending on member order.
        $normalized = [];
        foreach ($candidate as $allocation) {
            if (!is_array($allocation) || count($allocation) !== 2
                || !array_key_exists('uuid_factura', $allocation) || !array_key_exists('amount', $allocation)) {
                throw SifException::conflict('Recipient outbox has an unsupported settlement allocation');
            }
            $normalized[] = ['uuid_factura' => $allocation['uuid_factura'], 'amount' => $allocation['amount']];
        }
        $candidate = $normalized;
        $actual = array_map(static fn (array $row): array => [
            'uuid_factura' => $row['uuid_factura'], 'amount' => $row['amount'],
        ], $scope['invoice_allocations']);
        usort($candidate, static fn (array $a, array $b): int => strcmp((string) ($a['uuid_factura'] ?? ''), (string) ($b['uuid_factura'] ?? '')));
        if ($candidate !== $actual) throw SifException::conflict('Recipient outbox settlement allocations differ from stored receipt');
        $fiscalNotice = $this->outbox->enqueue($db, self::message($scope));
        // Restore the original WEB buyer / Gestió / conditional Secretaria
        // notices only on a NEW committed receipt. Each uses its own outbox
        // identity; the fiscal notification and PDF owner never change.
        (new ConfirmedPaymentExtraMail())->enqueueSafely(
            $db, (string) $scope['source_type'], $dsOrder, $snapshot, $settled, true
        );
        return $fiscalNotice;
    }

    public static function message(array $scope): array
    {
        return [
            'idempotency_key' => 'NOTIFY|RECIPIENT_RECEIPT|ORDER:' . $scope['ds_order'],
            'template_code' => 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED', 'template_version' => 'v1',
            'recipient_type' => 'FISCAL_RECIPIENT', 'recipient_hash' => hash('sha256', $scope['email']),
            'uuid_factura' => null, 'uuid_payment' => $scope['uuid_payment'],
            'correlation_id' => 'REDSYS|' . $scope['ds_order'],
            'payload' => [
                'source_type' => $scope['source_type'], 'confirmation_scope' => 'RECIPIENT_RECEIPT_ONLY',
                'ds_order' => $scope['ds_order'], 'idpag' => $scope['idpag'], 'uuid_intent' => $scope['uuid_intent'],
                'inscription_ids' => $scope['inscription_ids'], 'receipt_amount' => $scope['receipt_amount'],
                'uuid_payment' => $scope['uuid_payment'], 'invoice_allocations' => $scope['invoice_allocations'],
                'recipient_key_sha256' => hash('sha256', $scope['recipient_key']),
                'snapshot_sha256' => $scope['snapshot_sha256'], 'recipient_resolution' => 'SIF_FROZEN_RECIPIENT_EMAIL_HASH',
            ],
        ];
    }
}
