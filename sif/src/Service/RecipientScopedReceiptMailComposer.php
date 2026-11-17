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
        $attachments = [];
        $invoices = $scope['invoice_allocations'];
        // Recipient-scoped PACK receipts use the same AEAT gate as the
        // standard PACK composer. GRUP receipts keep their existing policy.
        if (($scope['source_type'] ?? null) === 'PACK') {
            if (!is_array($invoices)) {
                throw new \RuntimeException('PACK fiscal invoice allocations missing');
            }
            $invoiceUuids = array_map(
                static fn (mixed $invoice): mixed =>
                    is_array($invoice) ? ($invoice['uuid_factura'] ?? null) : null,
                $invoices
            );
            $registration = (new FiscalInvoiceMailAeatGate())->check($sif, $invoiceUuids);
            if ($registration['ready'] !== true) {
                return [
                    'ready' => false,
                    'reason' => (string) $registration['reason'],
                    'uuid_notification' => $row['UUID_NOTIFICATION'] ?? null,
                ];
            }
        }
        // The original buyer/management emails never authorize fiscal
        // attachments. This composer serves ONLY the confirmed F1 recipient.
        // Preserve the existing guarded verified-PDF delivery gate.
        $attach = count($invoices) <= 10;
        foreach ($invoices as $invoice) {
            if (!$attach) continue;
            $statement = $sif->prepare(
                "SELECT PATH_FITXER, STORAGE_REF, HASH_FITXER FROM factura_documents
                 WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT IN ('READY', 'ARCHIVED')
                 ORDER BY ID DESC LIMIT 1"
            );
            if ($statement === false || !$statement->execute([$invoice['uuid_factura']])) {
                throw new \RuntimeException('Recipient fiscal document lookup unavailable');
            }
            $document = $statement->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($document)) {
                return ['ready' => false, 'reason' => 'WAIT_DOCUMENT',
                    'uuid_notification' => $row['UUID_NOTIFICATION'] ?? null];
            }
            $storedPath = trim((string) ($document['STORAGE_REF'] ?? ''));
            if ($storedPath === '') $storedPath = (string) $document['PATH_FITXER'];
            $bytes = (new PrivateDocumentStore($documentRoot))->readVerified(
                $storedPath, (string) $document['HASH_FITXER']
            );
            $attachments[] = ['name' => 'factura-' . $invoice['uuid_factura'] . '.pdf', 'bytes' => $bytes];
        }

        // Rebuild only the PRESENTATION, never the immutable v1 outbox payload.
        // The receipt evidence already verified the unique CHARGE, per-recipient
        // ledger, original intent and all invoice ownership boundaries.
        $source = (string) $scope['source_type'];
        $snapshot = $evidence['snapshot'];
        if (!in_array($source, ['PACK', 'GRUP'], true) || !is_array($snapshot)) {
            throw new \RuntimeException('Unsupported frozen original receipt source');
        }
        $context = ConfirmedPaymentExtraMail::transientPresentation(
            $sif, $source, $snapshot, $scope['ds_order'],
            $scope['email'], $scope['receipt_amount']
        );
        $context['mail_invoice_numbers'] = array_map(
            static fn (array $invoice): string => (string) $invoice['num_visible'],
            $invoices
        );
        $context['mail_invoice_attached'] = $attach && count($attachments) === count($invoices);
        $billing = $scope['billing'];
        $name = is_array($billing)
            ? trim((string) ($billing['name'] ?? $billing['legal_name'] ?? ''))
            : '';
        $rendered = $source === 'PACK'
            ? OriginalPaymentMailTemplate::pack(
                $context, $name, $scope['receipt_amount'],
                $context['mail_invoice_numbers']
            )
            : OriginalPaymentMailTemplate::group($context, $name);
        return [
            'ready' => true, 'to' => $scope['email'],
            'subject' => $rendered['subject'],
            'html' => $rendered['html'], 'text' => $rendered['text'],
            'attachments' => $attachments, 'archive_payment_copy' => true,
            'dev_qa_banner' => 'ORIGINAL_PAYMENT',
        ];
    }
}
