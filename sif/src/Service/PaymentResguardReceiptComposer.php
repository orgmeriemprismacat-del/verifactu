<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Original PrisMa's independent internal payment resguard copy, for PACK/GRUP.
 * It is never an authority to send individual fiscal PDFs or student data.
 */
final class PaymentResguardReceiptComposer
{
    /** @return array{ready:bool,to:string,subject:string,html:string,text:string,attachments:array} */
    public function prepare(\PDO $sif, array $row): array
    {
        if (($row['TEMPLATE_CODE'] ?? null) !== PaymentResguardReceiptNotice::CODE
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'RESGUARD'
            || ($row['RECIPIENT_HASH'] ?? null) !== hash('sha256', PaymentResguardReceiptNotice::EMAIL)
            || trim((string) ($row['UUID_FACTURA'] ?? '')) !== '') {
            throw new \RuntimeException('Resguard notice identity or attachment boundary invalid');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload) || array_is_list($payload)
            || ($payload['source'] ?? null) !== 'SIGNED_RECEIPT_OUTBOX'
            || !is_string($payload['source_notification_uuid'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $payload['source_notification_uuid']) !== 1) {
            throw new \RuntimeException('Resguard source notification reference invalid');
        }
        $source = $this->one(
            $sif,
            'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION,
                    RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, STATUS,
                    UUID_FACTURA, UUID_PAYMENT, CORRELATION_ID
             FROM notification_outbox WHERE UUID_NOTIFICATION = ?',
            [$payload['source_notification_uuid']]
        );
        if ($source === null
            || !in_array((string) $source['STATUS'], ['PENDING', 'SENDING', 'SENT', 'FAILED'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', (string) ($source['RECIPIENT_HASH'] ?? ''))) {
            throw new \RuntimeException('Resguard has no immutable original outbox evidence');
        }
        $original = json_decode((string) ($source['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($original) || array_is_list($original)) {
            throw new \RuntimeException('Resguard original outbox payload invalid');
        }
        // Reconstruct the expected staff message from the persisted original,
        // not from an untrusted duplicate fiscal/payer email or browser input.
        $expected = PaymentResguardReceiptNotice::message([
            'idempotency_key' => $source['IDEMPOTENCY_KEY'],
            'template_code' => $source['TEMPLATE_CODE'],
            'template_version' => $source['TEMPLATE_VERSION'],
            'recipient_type' => $source['RECIPIENT_TYPE'],
            'uuid_payment' => $source['UUID_PAYMENT'],
            'correlation_id' => $source['CORRELATION_ID'],
            'payload' => $original,
        ], ['uuid_notification' => $source['UUID_NOTIFICATION']]);
        foreach ([
            'IDEMPOTENCY_KEY' => 'idempotency_key',
            'TEMPLATE_CODE' => 'template_code',
            'TEMPLATE_VERSION' => 'template_version',
            'RECIPIENT_TYPE' => 'recipient_type',
            'RECIPIENT_HASH' => 'recipient_hash',
            'UUID_PAYMENT' => 'uuid_payment',
            'CORRELATION_ID' => 'correlation_id',
        ] as $dbKey => $expectedKey) {
            if ((string) ($row[$dbKey] ?? '') !== (string) $expected[$expectedKey]) {
                throw new \RuntimeException('Resguard notice does not match its original payment');
            }
        }
        if (PaymentResguardReceiptNotice::payloadFingerprint($payload)
            !== PaymentResguardReceiptNotice::payloadFingerprint($expected['payload'])) {
            throw new \RuntimeException('Resguard payload no longer matches its source');
        }

        $order = (string) $original['ds_order'];
        $payment = $this->one(
            $sif,
            'SELECT DS_ORDER, ESTAT, TIPUS_MOVIMENT, IMPORT FROM payment_transaction WHERE UUID_PAYMENT = ?',
            [(string) $source['UUID_PAYMENT']]
        );
        if ($payment === null || (string) $payment['DS_ORDER'] !== $order
            || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE') {
            throw new \RuntimeException('Resguard has no confirmed bank CHARGE');
        }
        $amount = PrismaPaymentEmailTemplate::euros((string) $payment['IMPORT']);
        $sourceCode = (string) $source['TEMPLATE_CODE'];
        $isScoped = $sourceCode === 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED';
        $sourceType = (string) ($original['source_type'] ?? '');
        $isGroup = $sourceType === 'GRUP';
        if (!in_array($sourceType, ['PACK', 'GRUP'], true)
            || (!$isScoped && $isGroup !== ($sourceCode === 'GROUP_RECEIPT_CONFIRMED'))) {
            throw new \RuntimeException('Resguard original receipt source type invalid');
        }
        if ($isGroup || $sourceCode === 'PACK_RECEIPT_CONFIRMED' || $isScoped) {
            $frozenAmount = (string) ($original['receipt_amount'] ?? '');
            $allocations = $original['invoice_allocations'] ?? null;
            if ($frozenAmount !== (string) $payment['IMPORT']
                || !is_array($allocations) || $allocations === []
                || ($original['confirmation_scope'] ?? null) !==
                    ($isScoped ? 'RECIPIENT_RECEIPT_ONLY' : 'RECEIPT_ONLY')) {
                throw new \RuntimeException('Resguard original receipt allocation scope invalid');
            }
            // The frozen allocations must STILL be exactly those of the
            // confirmed CHARGE. The group has no participant invoice details.
            (new GroupReceiptMailPolicy())->assertCommittedAllocations(
                $sif, (string) $source['UUID_PAYMENT'], $frozenAmount, $allocations
            );
        } else {
            $invoiceUuid = $source['UUID_FACTURA'] ?? null;
            $visible = $original['num_visible'] ?? null;
            if (!is_string($invoiceUuid)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $invoiceUuid) !== 1
                || !is_string($visible) || trim($visible) === '') {
                throw new \RuntimeException('Resguard original PACK invoice is missing');
            }
            // Verify the legacy PACK invoice belongs to this exact CHARGE.
            $invoice = $this->one(
                $sif,
                'SELECT f.NUM_VISIBLE, f.ESTAT_FACTURA
                 FROM payment_allocation a JOIN factura f ON f.UUID_FACTURA = a.UUID_FACTURA
                 WHERE a.UUID_PAYMENT = ? AND a.UUID_FACTURA = ? LIMIT 2',
                [(string) $source['UUID_PAYMENT'], $invoiceUuid]
            );
            if ($invoice === null || ($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || (string) ($invoice['NUM_VISIBLE'] ?? '') !== $visible) {
                throw new \RuntimeException('Resguard legacy PACK invoice not linked to its CHARGE');
            }
        }

        $title = $isGroup
            ? 'inscripció de grup'
            : ($isScoped ? 'pack' : trim((string) ($original['pack_title'] ?? '')));
        if ($title === '') {
            throw new \RuntimeException('Resguard lacks original title');
        }
        $notes = [
            'Còpia interna per al Departament de Gestió de PrisMa.',
            'Aquesta confirmació acredita aquest cobrament, no necessàriament el pagament total de la inscripció.',
        ];
        if (!$isGroup) {
            if ($sourceCode === 'PACK_RECEIPT_CONFIRMED' || $isScoped) {
                foreach ($original['invoice_allocations'] as $invoice) {
                    $notes[] = 'Factura ' . (string) $invoice['num_visible'] . ': '
                        . PrismaPaymentEmailTemplate::euros((string) $invoice['amount']) . '.';
                }
            } else {
                $notes[] = 'Factura associada: ' . (string) $original['num_visible'] . '.';
            }
        }
        $notes[] = 'No s’adjunten factures personals dels participants: els PDF fiscals '
            . 's’envien únicament als destinataris autoritzats.';
        $body = PrismaPaymentEmailTemplate::compose(
            '', 'Hem rebut correctament el pagament de ',
            $title, '.', [
                'N. de comanda' => $order,
                'Concepte' => $title,
                'Import' => $amount,
                'Resultat' => 'Acceptat',
            ], $notes, false
        );
        return [
            'ready' => true,
            'to' => PaymentResguardReceiptNotice::EMAIL,
            'subject' => 'Confirmació pagament ' . $title . ' | ' . $order . ' | Resguard',
            'html' => $body['html'],
            'text' => $body['text'],
            'attachments' => [],
        ];
    }

    /** @return array<string,mixed>|null */
    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('Resguard committed source lookup unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1
            || !in_array($stmt->errorCode(), ['00000', '02000', null], true)) {
            throw new \RuntimeException('Resguard committed source is ambiguous');
        }
        return $rows[0] ?? null;
    }
}
