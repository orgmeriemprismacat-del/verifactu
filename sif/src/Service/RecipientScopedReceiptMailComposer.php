<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Sends only the exact scoped recipient's committed receipt and verified PDFs. */
final class RecipientScopedReceiptMailComposer
{
    public function prepare(\PDO $sif, array $row, string $documentRoot): array
    {
        if (($row['TEMPLATE_CODE'] ?? null) !== 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED'
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1' || ($row['RECIPIENT_TYPE'] ?? null) !== 'FISCAL_RECIPIENT') {
            throw new \RuntimeException('Unsupported recipient receipt notification');
        }
        try { $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('Invalid recipient receipt notification'); }
        if (!is_array($payload) || !is_string($payload['ds_order'] ?? null)) {
            throw new \RuntimeException('Recipient receipt lacks its original order');
        }
        $evidence = (new RecipientScopedReceiptEvidence())->receipt($sif, $payload['ds_order']);
        if (($evidence['request']['STATUS'] ?? null) !== 'SETTLED') throw new \RuntimeException('Recipient settlement is not committed');
        $message = RecipientScopedReceiptNotificationService::message($evidence['scope']);
        $hashes = new PayloadIdempotencyValidator();
        if (!hash_equals($hashes->calculateHash($message['payload']), $hashes->calculateHash($payload))
            || !hash_equals($message['recipient_hash'], (string) ($row['RECIPIENT_HASH'] ?? ''))
            || ($row['UUID_PAYMENT'] ?? null) !== $message['uuid_payment']
            || !empty($row['UUID_FACTURA']) || ($row['IDEMPOTENCY_KEY'] ?? null) !== $message['idempotency_key']
            || ($row['CORRELATION_ID'] ?? null) !== $message['correlation_id']) {
            throw new \RuntimeException('Recipient receipt notification differs from its committed scope');
        }
        $scope = $evidence['scope'];
        $lines = [
            'Hem registrat el pagament confirmat per al destinatari fiscal indicat.',
            'Referència del cobrament: ' . $scope['ds_order'],
            'Import del rebut: ' . $scope['receipt_amount'] . ' EUR.',
            'Aquest rebut acredita aquest pagament; pot quedar un saldo pendent de la compra.',
        ];
        $attachments = [];
        $invoices = $scope['invoice_allocations'];
        // Large historical invoice families still receive one receipt notice;
        // their documents remain available through the authorized SIF channel.
        $attach = count($invoices) <= 10;
        foreach ($invoices as $invoice) {
            $lines[] = 'Factura ' . $invoice['num_visible'] . ': ' . $invoice['amount'] . ' EUR.';
            if (!$attach) continue;
            $statement = $sif->prepare(
                "SELECT PATH_FITXER, STORAGE_REF, HASH_FITXER FROM factura_documents
                 WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT IN ('READY', 'ARCHIVED') ORDER BY ID DESC LIMIT 1"
            );
            if ($statement === false || !$statement->execute([$invoice['uuid_factura']])) {
                throw new \RuntimeException('Recipient fiscal document lookup unavailable');
            }
            $document = $statement->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($document)) return ['ready' => false, 'reason' => 'WAIT_DOCUMENT', 'uuid_notification' => $row['UUID_NOTIFICATION'] ?? null];
            $storedPath = trim((string) ($document['STORAGE_REF'] ?? ''));
            if ($storedPath === '') $storedPath = (string) $document['PATH_FITXER'];
            $bytes = (new PrivateDocumentStore($documentRoot))->readVerified($storedPath, (string) $document['HASH_FITXER']);
            $attachments[] = ['name' => 'factura-' . $invoice['uuid_factura'] . '.pdf', 'bytes' => $bytes];
        }
        if (!$attach) $lines[] = 'Les factures es consulten als canals autoritzats.';
        $subject = 'Confirmació del rebut';
        $text = implode("\n", $lines) . "\n\nEquip PrisMa";
        $html = '<!doctype html><html lang="ca"><body><h2>' . $subject . '</h2>';
        foreach ($lines as $line) $html .= '<p>' . htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        $html .= '<p>Equip PrisMa</p></body></html>';
        return ['ready' => true, 'to' => $scope['email'], 'subject' => $subject,
            'html' => $html, 'text' => $text, 'attachments' => $attachments,
            'archive_payment_copy' => true];
    }
}
