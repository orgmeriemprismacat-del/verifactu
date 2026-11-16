<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * One durable, receipt-scoped notice for a confirmed atomic GRUP payment.
 * Never sends mail, reissues invoices or changes economic records.
 */
final class GroupPaymentNotificationService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    public function enqueueSharedReceipt(\PDO $db, string $dsOrder, array $snapshot, array $settled): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('GRUP receipt notification must share the SIF settlement transaction');
        }

        $uuidPayment = strtolower(trim((string) ($settled['uuid_payment'] ?? '')));
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidPayment)) {
            throw SifException::conflict('GRUP receipt notification lacks payment identity');
        }
        $paymentStmt = $db->prepare(
            'SELECT UUID_PAYMENT, DS_ORDER, IDPAG, ESTAT, TIPUS_MOVIMENT, IMPORT
             FROM payment_transaction WHERE UUID_PAYMENT = ? FOR UPDATE'
        );
        $paymentStmt->execute([$uuidPayment]);
        $payment = $paymentStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($payment)) {
            throw SifException::conflict('GRUP notification payment is not persisted');
        }

        $allocations = $settled['invoice_allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw SifException::conflict('GRUP notification lacks fiscal allocations');
        }
        $invoiceStmt = $db->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $invoices = [];
        foreach ($allocations as $allocation) {
            $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
            if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) || isset($invoices[$uuid])) {
                throw SifException::conflict('GRUP notification has duplicate or invalid invoice allocations');
            }
            $invoiceStmt->execute([$uuid]);
            $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($invoice)) {
                throw SifException::conflict('GRUP notification invoice is missing');
            }
            $invoices[$uuid] = $invoice;
        }

        $message = self::buildMessage($dsOrder, $snapshot, $settled, $payment, $invoices);
        $buyerNotice = $this->outbox->enqueue(
            $db, OriginalPaymentMailSnapshot::preserveLegacyPayload($db, $this->outbox, $message)
        );
        (new ConfirmedPaymentExtraMail())->enqueueSafely(
            $db, 'GRUP', $dsOrder, $snapshot, $settled, false
        );
        return $buyerNotice;
    }

    /**
     * Pure, deterministic contract for no-DB regression tests.
     * The group responsible receives the receipt notice; invoice ownership and
     * student document access remain governed by the granular SIF relations.
     */
    public static function buildMessage(
        string $dsOrder,
        array $snapshot,
        array $settled,
        array $payment,
        array $invoiceRows
    ): array {
        $email = self::assertFrozenSourceReady($snapshot);
        $idpag = self::positiveGroupIdpag($snapshot['payment']['idpag'] ?? null);
        $inscriptionIds = GroupBillingConfirmationPolicy::idsFromSnapshot($snapshot);
        if (trim($dsOrder) === '') {
            throw SifException::validation('GRUP receipt notification requires DS_ORDER');
        }

        $uuidPayment = strtolower(trim((string) ($settled['uuid_payment'] ?? '')));
        if ($uuidPayment === '' || strtolower((string) ($payment['UUID_PAYMENT'] ?? '')) !== $uuidPayment
            || (string) ($payment['DS_ORDER'] ?? '') !== $dsOrder
            || self::positiveGroupIdpag($payment['IDPAG'] ?? null) !== $idpag
            || (string) ($payment['ESTAT'] ?? '') !== 'CONFIRMED'
            || (string) ($payment['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE') {
            throw SifException::conflict('GRUP notification must reference one confirmed original CHARGE');
        }

        $allocations = $settled['invoice_allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw SifException::conflict('GRUP receipt has no original invoice allocations');
        }
        $rows = [];
        $seen = [];
        $sum = 0;
        foreach ($allocations as $allocation) {
            $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
            $amount = (string) ($allocation['amount'] ?? '');
            if ($uuid === '' || isset($seen[$uuid]) || !isset($invoiceRows[$uuid])) {
                throw SifException::conflict('GRUP receipt allocation duplicates or lacks fiscal invoice');
            }
            $seen[$uuid] = true;
            $invoice = $invoiceRows[$uuid];
            $status = (string) ($invoice['ESTAT_FACTURA'] ?? '');
            if (!in_array($status, ['ISSUED', 'RECTIFIED'], true)
                || ($status === 'RECTIFIED' && ($settled['idempotency_reused'] ?? false) !== true)) {
                throw SifException::conflict('GRUP receipt references an unissued or changed invoice');
            }
            $allocationCents = self::cents($amount);
            // Keep the accumulated receipt inside the fiscal parser's range.
            if ($sum > 999999999999 - $allocationCents) {
                throw SifException::validation('GRUP receipt allocation sum exceeds supported range');
            }
            $sum += $allocationCents;
            $rows[] = [
                'uuid_factura' => $uuid,
                'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
                'amount' => $amount,
            ];
        }
        $charged = self::cents((string) ($payment['IMPORT'] ?? ''));
        if ($charged <= 0 || $sum !== $charged) {
            throw SifException::conflict('GRUP receipt allocations do not equal confirmed CHARGE');
        }
        usort($rows, static fn (array $a, array $b): int =>
            strcmp($a['uuid_factura'], $b['uuid_factura']));

        // The original group receipt names the course and its dates. Freeze
        // only a course shared by the entire signed participant scope.
        $mailDetails = OriginalPaymentMailSnapshot::group($snapshot['items'] ?? []);
        return [
            'idempotency_key' => 'NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:' . $dsOrder,
            'template_code' => 'GROUP_RECEIPT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'RESPONSABLE_GRUP',
            'recipient_hash' => hash('sha256', $email),
            // A receipt may cover multiple real invoices, never mislabel one as the only one.
            'uuid_factura' => null,
            'uuid_payment' => $uuidPayment,
            'correlation_id' => 'REDSYS|' . $dsOrder,
            'payload' => [
                'source_type' => 'GRUP',
                'confirmation_scope' => 'RECEIPT_ONLY',
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'inscription_ids' => $inscriptionIds,
                'receipt_amount' => (string) $payment['IMPORT'],
                'uuid_payment' => $uuidPayment,
                'invoice_allocations' => $rows,
                'recipient_resolution' => 'LEGACY_RESP_GRUPS_IDPAG_EMAIL_HASH',
                ...($mailDetails !== [] ? ['mail_details' => $mailDetails] : []),
            ],
        ];
    }

    /**
     * Called at intent creation BEFORE opening Redsys, as well as during
     * settlement. A mandatory notification contact cannot fail only after
     * the bank has confirmed a charge.
     */
    public static function assertFrozenSourceReady(array $snapshot): string
    {
        $idpag = self::positiveGroupIdpag($snapshot['payment']['idpag'] ?? null);
        $responsible = $snapshot['responsible'] ?? null;
        $email = is_array($responsible)
            ? strtolower(trim((string) ($responsible['CORREU'] ?? ''))) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw SifException::validation('GRUP confirmed receipt lacks a valid responsible email');
        }
        $ids = GroupBillingConfirmationPolicy::idsFromSnapshot($snapshot);
        $scope = $snapshot['confirmed_group_scope'] ?? null;
        if (!is_array($scope) || ($scope['idpag'] ?? null) !== $idpag
            || ($scope['inscription_ids'] ?? null) !== $ids) {
            throw SifException::conflict('GRUP receipt contact scope differs from frozen confirmation');
        }
        return $email;
    }

    private static function positiveGroupIdpag(mixed $value): int
    {
        // Notification outbox is scoped to one original bank charge.
        // A numeric alias must not redirect a receipt to another group.
        if (is_int($value)) {
            if ($value > 0) return $value;
        } elseif (is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (string) (int) $value === $value) {
            return (int) $value;
        }
        throw SifException::validation('Invalid GRUP receipt IDPAG');
    }

    private static function cents(string $amount): int
    {
        // Never cast an unbounded numeric string to int before fiscal validation.
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount)) {
            throw SifException::validation('GRUP notification requires exact decimal cents within range');
        }
        try {
            return DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException $error) {
            throw SifException::validation('GRUP receipt monetary amount: ' . $error->getMessage());
        }
    }
}
