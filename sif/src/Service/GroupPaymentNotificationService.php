<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * A GROUP receipt notification is an economic receipt, not proof that all
 * participants have finished paying. Called in the settlement transaction.
 */
final class GroupPaymentNotificationService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    public function enqueueSharedReceipt(\PDO $db, string $dsOrder, array $snapshot, array $settled): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('GRUP outbox must share the SIF settlement transaction');
        }
        $scope = $snapshot['confirmed_group_scope'] ?? null;
        $responsible = $snapshot['responsible'] ?? null;
        $items = $snapshot['items'] ?? null;
        $idpag = $snapshot['payment']['idpag'] ?? null;
        if (!is_array($scope) || !is_array($responsible) || !is_array($items)
            || $items === [] || !ctype_digit((string) $idpag) || (int) $idpag <= 0
            || (int) ($scope['idpag'] ?? 0) !== (int) $idpag || trim($dsOrder) === '') {
            throw SifException::conflict('GRUP notification lacks immutable confirmed scope');
        }
        $email = strtolower(trim((string) ($responsible['CORREU'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('GRUP notification lacks verified responsible contact');
        }
        $ids = [];
        foreach ($items as $item) {
            $inscription = $item['inscription'] ?? null;
            $id = is_array($inscription) ? ($inscription['ID'] ?? null) : null;
            if (!ctype_digit((string) $id) || (int) $id <= 0 || isset($ids[(int) $id])) {
                throw SifException::conflict('Invalid or duplicated GROUP inscription for notification');
            }
            $ids[(int) $id] = true;
        }
        $sortedIds = array_keys($ids);
        sort($sortedIds, SORT_NUMERIC);
        if (($scope['inscription_ids'] ?? null) !== $sortedIds) {
            throw SifException::conflict('GRUP notification scope changed after PAY confirmation');
        }

        $uuidPayment = strtolower(trim((string) ($settled['uuid_payment'] ?? '')));
        $statement = $db->prepare(
            'SELECT IMPORT, DS_ORDER, IDPAG, ESTAT, TIPUS_MOVIMENT
             FROM payment_transaction WHERE UUID_PAYMENT = ? FOR UPDATE'
        );
        $statement->execute([$uuidPayment]);
        $payment = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($payment) || (string) $payment['DS_ORDER'] !== $dsOrder
            || (int) $payment['IDPAG'] !== (int) $idpag
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE') {
            throw SifException::conflict('GRUP notification requires an immutable confirmed CHARGE');
        }

        $allocations = $settled['invoice_allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw SifException::conflict('GRUP notification lacks invoice allocations');
        }
        $invoice = $db->prepare(
            'SELECT NUM_VISIBLE, ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = ?'
        );
        $seen = [];
        $details = [];
        $cents = 0;
        foreach ($allocations as $allocation) {
            $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
            $amount = (string) ($allocation['amount'] ?? '');
            if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid)
                || isset($seen[$uuid])) {
                throw SifException::conflict('Duplicate or invalid GRUP invoice allocation');
            }
            $seen[$uuid] = true;
            $cents += self::cents($amount);
            $invoice->execute([$uuid]);
            $row = $invoice->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row) || (string) $row['ESTAT_FACTURA'] !== 'ISSUED') {
                throw SifException::conflict('GRUP notification references an unissued invoice');
            }
            $details[] = [
                'uuid_factura' => $uuid,
                'num_visible' => (string) $row['NUM_VISIBLE'],
                'amount' => $amount,
            ];
        }
        if ($cents !== self::cents((string) $payment['IMPORT'])) {
            throw SifException::conflict('GRUP notification allocation amount differs from receipt');
        }
        usort($details, static fn (array $a, array $b): int =>
            strcmp($a['uuid_factura'], $b['uuid_factura']));

        return $this->outbox->enqueue($db, [
            'idempotency_key' => 'NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:' . $dsOrder,
            'template_code' => 'GROUP_RECEIPT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'RESPONSABLE_GRUP',
            'recipient_hash' => hash('sha256', $email),
            'uuid_factura' => null,
            'uuid_payment' => $uuidPayment,
            'correlation_id' => 'REDSYS|' . $dsOrder,
            'payload' => [
                'source_type' => 'GRUP',
                'confirmation_scope' => 'RECEIPT_ONLY',
                'ds_order' => $dsOrder,
                'idpag' => (int) $idpag,
                'inscription_ids' => $sortedIds,
                'receipt_amount' => (string) $payment['IMPORT'],
                'uuid_payment' => $uuidPayment,
                'invoice_allocations' => $details,
                'recipient_resolution' => 'LEGACY_GROUP_RESPONSIBLE_EMAIL_HASH',
            ],
        ]);
    }

    private static function cents(string $amount): int
    {
        if (!preg_match('/^(0|[1-9][0-9]*)\.([0-9]{2})$/D', $amount, $m)) {
            throw SifException::validation('GRUP notification amount requires exact cents');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }
}
