<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class PackPaymentNotificationService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    /**
     * One notification per confirmed DS_ORDER, covering the actual receipt,
     * not an assertion that the full PACK debt has been paid. Called within
     * InvoiceService::settleSharedConfirmedReceipt's fiscal transaction.
     */
    public function enqueueSharedReceipt(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        array $settled
    ): array {
        $pack = $snapshot['pack'] ?? null;
        $items = $snapshot['items'] ?? null;
        $first = is_array($items) ? ($items[0]['inscription'] ?? null) : null;
        if (!is_array($pack) || !is_array($items) || $items === [] || !is_array($first)) {
            throw SifException::validation('Atomic PACK notification needs frozen pack and inscriptions');
        }
        $email = strtolower(trim((string) ($first['CORREU'] ?? $first['correu'] ?? '')));
        $idpag = $snapshot['payment']['idpag'] ?? null;
        $packId = $pack['ID_PACK'] ?? $pack['id_pack'] ?? null;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || !ctype_digit((string) $idpag) || (int) $idpag <= 0
            || !ctype_digit((string) $packId) || (int) $packId <= 0
            || trim($dsOrder) === '') {
            throw SifException::validation('Atomic PACK notification identity is incomplete');
        }

        $ids = [];
        foreach ($items as $item) {
            $id = $item['inscription']['ID'] ?? null;
            if (!ctype_digit((string) $id) || (int) $id <= 0) {
                throw SifException::validation('Atomic PACK notification inscription is invalid');
            }
            $ids[] = (int) $id;
        }
        sort($ids, SORT_NUMERIC);

        $uuidPayment = strtolower(trim((string) ($settled['uuid_payment'] ?? '')));
        $stmt = $db->prepare(
            'SELECT IMPORT, DS_ORDER, IDPAG, ESTAT, TIPUS_MOVIMENT
             FROM payment_transaction WHERE UUID_PAYMENT = ? FOR UPDATE'
        );
        $stmt->execute([$uuidPayment]);
        $payment = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($payment)
            || (string) $payment['DS_ORDER'] !== $dsOrder
            || (int) $payment['IDPAG'] !== (int) $idpag
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE') {
            throw SifException::conflict('PACK outbox has no matching confirmed receipt');
        }

        $allocations = $settled['invoice_allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw SifException::conflict('PACK outbox requires all receipt invoice allocations');
        }
        $invoiceStmt = $db->prepare(
            "SELECT NUM_VISIBLE, ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = ?"
        );
        $invoiceRows = [];
        $seen = [];
        $totalCents = 0;
        foreach ($allocations as $allocation) {
            $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
            $amount = (string) ($allocation['amount'] ?? '');
            if ($uuid === '' || isset($seen[$uuid])) {
                throw SifException::conflict('PACK outbox has duplicate/missing invoice allocation');
            }
            $seen[$uuid] = true;
            $totalCents += $this->cents($amount);
            $invoiceStmt->execute([$uuid]);
            $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($invoice) || (string) $invoice['ESTAT_FACTURA'] !== 'ISSUED') {
                throw SifException::conflict('PACK outbox references an unissued invoice');
            }
            $invoiceRows[] = [
                'uuid_factura' => $uuid,
                'num_visible' => (string) $invoice['NUM_VISIBLE'],
                'amount' => $amount,
            ];
        }
        if ($totalCents !== $this->cents((string) $payment['IMPORT'])) {
            throw SifException::conflict('PACK outbox amount differs from confirmed CHARGE');
        }
        usort($invoiceRows, static fn (array $a, array $b): int =>
            strcmp($a['uuid_factura'], $b['uuid_factura']));

        $message = [
            'idempotency_key' => 'NOTIFY|PACK_RECEIPT_CONFIRMED|ORDER:' . $dsOrder,
            'template_code' => 'PACK_RECEIPT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', $email),
            // Multiple real invoices may be allocated to one receipt: never
            // misrepresent one as the unique fiscal document in the metadata.
            'uuid_factura' => null,
            'uuid_payment' => $uuidPayment,
            'correlation_id' => 'REDSYS|' . $dsOrder,
            'payload' => [
                'source_type' => 'PACK',
                'confirmation_scope' => 'RECEIPT_ONLY',
                'ds_order' => $dsOrder,
                'idpag' => (int) $idpag,
                'pack_id' => (int) $packId,
                'pack_title' => (string) ($pack['TITOL'] ?? ''),
                'inscription_ids' => $ids,
                'receipt_amount' => (string) $payment['IMPORT'],
                'uuid_payment' => $uuidPayment,
                'invoice_allocations' => $invoiceRows,
                'recipient_resolution' => 'LEGACY_IDPAG_AND_HASH',
            ],
        ];
        $mailDetails = OriginalPaymentMailSnapshot::pack($items);
        if ($mailDetails !== []) {
            $message['payload']['mail_details'] = $mailDetails;
        }
        $buyerNotice = $this->outbox->enqueue(
            $db, OriginalPaymentMailSnapshot::preserveLegacyPayload($db, $this->outbox, $message)
        );
        (new ConfirmedPaymentExtraMail())->enqueueSafely(
            $db, 'PACK', $dsOrder, $snapshot, $settled, false
        );
        return $buyerNotice;
    }

    private function cents(string $amount): int
    {
        if (!preg_match('/^(0|[1-9][0-9]*)\.([0-9]{2})$/D', $amount, $match)) {
            throw SifException::validation('Invalid PACK receipt cents');
        }
        return ((int) $match[1]) * 100 + (int) $match[2];
    }

    public function enqueue(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        array $invoiceResult
    ): array {
        $pack = $snapshot['pack'] ?? null;
        $items = $snapshot['items'] ?? null;
        if (!is_array($pack) || !is_array($items) || $items === []) {
            throw SifException::validation('Invalid pack notification snapshot');
        }

        $firstInscription = $items[0]['inscription'] ?? null;
        if (!is_array($firstInscription)) {
            throw SifException::validation('Missing pack notification recipient source');
        }

        $email = strtolower(trim((string) ($firstInscription['CORREU'] ?? $firstInscription['correu'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw SifException::validation('Invalid pack notification recipient');
        }

        $idpag = $snapshot['payment']['idpag'] ?? $firstInscription['IDPAG'] ?? null;
        if (!is_numeric($idpag) || (int) $idpag <= 0) {
            throw SifException::validation('Missing pack notification IDPAG');
        }

        $packId = $pack['ID_PACK'] ?? $pack['id_pack'] ?? null;
        if (!is_numeric($packId) || (int) $packId <= 0) {
            throw SifException::validation('Missing pack notification pack ID');
        }

        $inscriptionIds = [];
        foreach ($items as $item) {
            $id = $item['inscription']['ID'] ?? null;
            if (!is_numeric($id) || (int) $id <= 0) {
                throw SifException::validation('Invalid pack notification inscription ID');
            }
            $inscriptionIds[] = (int) $id;
        }

        $message = [
            'idempotency_key' => 'NOTIFY|PACK_PAYMENT_CONFIRMED|ORDER:' . $dsOrder,
            'template_code' => 'PACK_PAYMENT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', $email),
            'uuid_factura' => $invoiceResult['uuid_factura'] ?? null,
            'uuid_payment' => $invoiceResult['uuid_payment'] ?? null,
            'correlation_id' => 'REDSYS|' . $dsOrder,
            'payload' => [
                'source_type' => 'PACK',
                'ds_order' => $dsOrder,
                'idpag' => (int) $idpag,
                'pack_id' => (int) $packId,
                'pack_title' => (string) ($pack['TITOL'] ?? ''),
                'inscription_ids' => $inscriptionIds,
                'num_visible' => (string) ($invoiceResult['num_visible'] ?? ''),
                'recipient_resolution' => 'LEGACY_IDPAG_AND_HASH',
            ],
        ];
        $mailDetails = OriginalPaymentMailSnapshot::pack($items);
        if ($mailDetails !== []) {
            $message['payload']['mail_details'] = $mailDetails;
        }
        return $this->outbox->enqueue(
            $db, OriginalPaymentMailSnapshot::preserveLegacyPayload($db, $this->outbox, $message)
        );
    }
}
