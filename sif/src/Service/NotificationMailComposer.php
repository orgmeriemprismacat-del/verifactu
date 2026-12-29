<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Builds mail ONLY from committed SIF outbox identities and re-resolved legacy
 * addresses. The outbox intentionally stores hashes instead of plaintext PII.
 * PACK/GRUP/REGAL receipts and verified USOC course change confirmations are supported.
 * Never consumes COURSE (owned by main's existing worker) or gift redeem/reserve
 * (owned by WEB's signed endpoints).
 */
final class NotificationMailComposer
{
    /** Optional isolated session resolver for the dedicated DEV manual cron. */
    public function __construct(private ?\Closure $manualLinkWeb=null, private ?\Closure $directUc004Collection=null) {}
    public function prepare(\PDO $sif, \PDO $legacy, array $row, string $documentRoot, bool $allowGiftRender = false, bool $allowInvoiceLinkPublish = false): array
    {
        $code = (string) ($row['TEMPLATE_CODE'] ?? '');
        if($code===InvoicePaymentLinkMail::CODE)return (new InvoicePaymentLinkMail())->prepare($sif,$legacy,$row,$documentRoot,$this->manualLinkWeb);
        if ($code === GiftPaymentResguard::CODE) {
            return (new GiftPaymentResguard())->prepare($sif, $row);
        }
        if (in_array($code, CourseLegacyNoticePolicy::codes(), true)) {
            return (new CourseLegacyNoticeComposer())->prepare($sif, $row, $legacy);
        }
        if (in_array($code, RedsysDeniedPaymentNoticePolicy::codes(), true)) {
            return (new RedsysDeniedPaymentNoticeComposer())->prepare($sif, $row, $legacy);
        }
        if ($code === GiftCardRecoveryService::RESEND) {
            return (new GiftCardRecoveryService(
                new PaidGiftCardService(new GiftCardCustody($documentRoot, dirname(__DIR__,2).'/public')),
                new \Prisma\Sif\Repository\NotificationOutboxRepository(new \Prisma\Sif\Domain\UuidGenerator()),
                new \Prisma\Sif\Repository\SifAuditEventRepository()
            ))->prepareResend($sif,$legacy,$row);
        }
        if ($code === GiftFiscalDeliveryPlanner::TEMPLATE) return (new GiftFiscalInvoiceMailComposer())->prepare($sif, $row, $documentRoot);
        if (in_array($code, [
            ManualIndependentInvoiceNotice::TEMPLATE,
            ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE,
        ], true)) {
            return (new ManualIndependentInvoiceResguardMailComposer())->prepare($sif, $row, $documentRoot);
        }
        if(in_array($code,[ManualWorkspaceInvoiceMail::PRIMARY,ManualWorkspaceInvoiceMail::COPY,ManualWorkspaceInvoiceMail::DIRECT_PRIMARY,ManualWorkspaceInvoiceMail::DIRECT_COPY],true))return (new ManualWorkspaceInvoiceMail())->prepare($sif,$row,$documentRoot,$legacy,$allowInvoiceLinkPublish,$this->manualLinkWeb,$this->directUc004Collection);
        if ($code === 'UC049_DEV_INVOICE_QA') return (new Uc049DevQaInvoiceMailComposer())->prepare($sif, $row, $documentRoot);
        if ($code === 'UC049_FISCAL_INVOICE') return (new Uc049DevQaInvoiceMailComposer(Uc049InvoiceMailScope::FISCAL))->prepare($sif, $row, $documentRoot);
        if ($code === 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED') return (new RecipientScopedReceiptMailComposer())->prepare($sif, $row, $documentRoot);
        if (in_array($code, ConfirmedPaymentExtraMail::codes(), true)) {
            return (new ConfirmedPaymentExtraMail())->prepare($sif, $row);
        }
        if ($code === 'COURSE_CHANGE_CONFIRMED') return (new UsocCourseChangeNoticeComposer())->prepare($sif,$legacy,$row);
        $version = (string) ($row['TEMPLATE_VERSION'] ?? '');
        if (!in_array($version, ['1', 'v1'], true)) {
            throw new \RuntimeException('Unsupported notification template version');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload)) {
            throw new \RuntimeException('Invalid notification payload');
        }

        $kind = '';
        $recipient = '';
        // Names are re-resolved from the very same WEB contact proven by
        // RECIPIENT_HASH; never copy them from untrusted user HTML or another
        // group participant's invoice.
        $recipientName = '';
        $lines = [];
        $invoiceIds = [];
        if (in_array($code, ['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED'], true)) {
            if (($row['RECIPIENT_TYPE'] ?? '') !== 'ALUMNE') {
                throw new \RuntimeException('PACK notification recipient type mismatch');
            }
            $kind = 'Confirmació del rebut del pack';
            $idpag = $this->id($payload['idpag'] ?? null);
            $ids = $payload['inscription_ids'] ?? [];
            if (!is_array($ids) || $ids === []) {
                throw new \RuntimeException('Pack mail inscription list missing');
            }
            foreach ($ids as $idValue) {
                $record = $this->find(
                    $legacy, 'SELECT CORREU, IDPAG, NOM FROM inscripcions WHERE ID = ?',
                    [$this->id($idValue)]
                );
                if (!$record || (int) $record['IDPAG'] !== $idpag) {
                    throw new \RuntimeException('Pack mail receipt identity changed');
                }
                $email = strtolower(trim((string) $record['CORREU']));
                if ($recipient !== '' && $recipient !== $email) {
                    // One outbox message cannot silently become several payers.
                    throw new \RuntimeException('Pack receipt has multiple distinct mail recipients');
                }
                $recipient = $email;
                if ($recipientName === '') {
                    $recipientName = trim((string) ($record['NOM'] ?? ''));
                }
            }
            $lines = [
                'Hem registrat un rebut del pack: ' . (string) ($payload['pack_title'] ?? ''),
                'Referència del cobrament: ' . (string) ($payload['ds_order'] ?? ''),
                'Aquesta confirmació acredita el rebut, no necessàriament la liquidació de tot el deute.',
            ];
            if ($code === 'PACK_PAYMENT_CONFIRMED') {
                if (!empty($row['UUID_FACTURA'])) {
                    $invoiceIds[] = (string) $row['UUID_FACTURA'];
                }
            } else {
                $allocations = $payload['invoice_allocations'] ?? null;
                if (!is_array($allocations) || $allocations === []) {
                    throw new \RuntimeException('Pack mail lacks invoice allocations');
                }
                $lines[] = 'Import del rebut: ' . (string) ($payload['receipt_amount'] ?? '') . ' EUR.';
                foreach ($allocations as $allocation) {
                    if (!is_array($allocation) || empty($allocation['uuid_factura'])) {
                        throw new \RuntimeException('Invalid invoice allocation in mail');
                    }
                    $invoiceIds[] = (string) $allocation['uuid_factura'];
                    $lines[] = 'Factura ' . (string) ($allocation['num_visible'] ?? '')
                        . ': ' . (string) ($allocation['amount'] ?? '') . ' EUR.';
                }
            }
        } elseif ($code === 'GROUP_RECEIPT_CONFIRMED') {
            // GRUP owns a receipt-only notice to the frozen responsible person.
            // The responsible is not automatically authorized to receive individual
            // participants' fiscal PDFs. No invoice attachment or names in this mail.
            if (($row['RECIPIENT_TYPE'] ?? '') !== 'RESPONSABLE_GRUP'
                || ($payload['source_type'] ?? '') !== 'GRUP'
                || ($payload['confirmation_scope'] ?? '') !== 'RECEIPT_ONLY'
                || ($payload['recipient_resolution'] ?? '') !== 'LEGACY_RESP_GRUPS_IDPAG_EMAIL_HASH'
                || (string) ($payload['uuid_payment'] ?? '') !== (string) ($row['UUID_PAYMENT'] ?? '')
                // A group responsible must never inherit a participant's fiscal PDF
                // through the shared invoice attachment tail. Ledger guard #1017
                // remains separately owned by its UC-016 integration front.
                || trim((string) ($row['UUID_FACTURA'] ?? '')) !== ''
            ) {
                throw new \RuntimeException('Group receipt notification scope mismatch');
            }

            $idpag = $this->id($payload['idpag'] ?? null);
            $inscriptions = $payload['inscription_ids'] ?? null;
            if (!is_array($inscriptions) || !array_is_list($inscriptions)
                || $inscriptions === [] || count($inscriptions) > 500
            ) {
                throw new \RuntimeException('Group receipt has invalid frozen enrollment scope');
            }
            foreach ($inscriptions as $id) {
                if (!is_int($id) || $id < 1) {
                    throw new \RuntimeException('Group receipt includes an invalid enrollment');
                }
            }
            if (count($inscriptions) !== count(array_unique($inscriptions))) {
                throw new \RuntimeException('Group receipt enrollment scope contains duplicates');
            }

            $statement = $legacy->prepare(
                'SELECT CORREU, NOM FROM respGrups WHERE IDPAG = ? LIMIT 2'
            );
            if (!$statement instanceof \PDOStatement
                || !$statement->execute([$idpag])) {
                throw new \RuntimeException('Group receipt responsible lookup failed');
            }
            $responsibles = $statement->fetchAll(\PDO::FETCH_ASSOC);
            $sqlState = $statement->errorCode();
            if (!is_array($responsibles) || ($sqlState !== null && $sqlState !== ''
                && !in_array($sqlState, ['00000', '02000'], true))) {
                throw new \RuntimeException('Group receipt responsible data unavailable');
            }
            if (count($responsibles) !== 1) {
                throw new \RuntimeException('Group receipt responsible is missing or ambiguous');
            }
            $recipient = (string) ($responsibles[0]['CORREU'] ?? '');
            $recipientName = trim((string) ($responsibles[0]['NOM'] ?? ''));

            $receiptAmount = (string) ($payload['receipt_amount'] ?? '');
            $receiptCents = $this->groupReceiptCents($receiptAmount);
            $allocations = $payload['invoice_allocations'] ?? null;
            if (!is_array($allocations) || !array_is_list($allocations)
                || $allocations === [] || count($allocations) > 500
            ) {
                throw new \RuntimeException('Group receipt has no immutable invoice allocations');
            }
            $totalAllocated = 0;
            $seenInvoices = [];
            foreach ($allocations as $allocation) {
                $uuid = is_array($allocation) ? ($allocation['uuid_factura'] ?? null) : null;
                if (!is_string($uuid)
                    || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1
                    || isset($seenInvoices[strtolower($uuid)])
                ) {
                    throw new \RuntimeException('Group receipt invoice allocation is invalid');
                }
                $seenInvoices[strtolower($uuid)] = true;
                $amount = $allocation['amount'] ?? null;
                if (!is_string($amount)) {
                    throw new \RuntimeException('Group receipt allocated amount is not canonical');
                }
                $cents = $this->groupReceiptCents($amount);
                if ($cents <= 0 || $totalAllocated > 999999999999 - $cents) {
                    throw new \RuntimeException('Group receipt allocated amount is outside range');
                }
                $totalAllocated += $cents;
            }
            if ($receiptCents <= 0 || $receiptCents !== $totalAllocated) {
                throw new \RuntimeException('Group receipt allocations differ from charged amount');
            }
            $kind = 'Confirmació del rebut del grup';
            $lines = [
                'Hem registrat un cobrament del grup.',
                'Referència del cobrament: ' . (string) ($payload['ds_order'] ?? ''),
                'Import del rebut: ' . $receiptAmount . ' EUR.',
                'El rebut no acredita necessàriament la liquidació total del deute.',
                'Les factures individuals es consulten als canals autoritzats.',
            ];
            // GROUP intentionally keeps invoiceIds empty: no third-party PDFs.
        } elseif ($code === 'GIFT_PAYMENT_CONFIRMED') {
            if (($row['RECIPIENT_TYPE'] ?? '') !== 'COMPRADOR') {
                throw new \RuntimeException('Gift payment recipient type mismatch');
            }
            $kind = 'Confirmació de compra del regal';
            $giftId = $this->id($payload['gift_id'] ?? null);
            $record = $this->find($legacy, 'SELECT MAILC FROM regal WHERE ID = ?', [$giftId]);
            if (!$record) {
                throw new \RuntimeException('Gift purchase buyer not found');
            }
            $recipient = (string) $record['MAILC'];
            $lines = [
                'Hem confirmat la compra del regal.',
                'Factura: ' . (string) ($payload['num_visible'] ?? ''),
                'La compra no equival al bescanvi ni a la inscripció de la persona destinatària.',
            ];
        } else {
            // Dedicated COURSE/WEB/UC-012/UC-111 mailers have separate ownership.
            throw new \RuntimeException('Notification template not approved for private SMTP');
        }

        $recipient = strtolower(trim($recipient));
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !hash_equals(
                strtolower((string) ($row['RECIPIENT_HASH'] ?? '')),
                hash('sha256', $recipient)
            )
        ) {
            throw new \RuntimeException('Recipient no longer matches committed outbox hash');
        }
        $uuidPayment = trim((string) ($row['UUID_PAYMENT'] ?? ''));
        $dsOrder = trim((string) ($payload['ds_order'] ?? ''));
        if ($uuidPayment === '' || $dsOrder === '') {
            throw new \RuntimeException('Notification has no confirmed payment identity');
        }
        $payment = $this->find(
            $sif,
            'SELECT TIPUS_MOVIMENT, ESTAT, DS_ORDER, IDPAG, IMPORT FROM payment_transaction
             WHERE UUID_PAYMENT = ?',
            [$uuidPayment]
        );
        if (!is_array($payment)
            || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || (string) $payment['DS_ORDER'] !== $dsOrder
        ) {
            throw new \RuntimeException('Notification cannot prove a confirmed receipt');
        }
        if ($code === 'GROUP_RECEIPT_CONFIRMED') {
            if ((int) ($payment['IDPAG'] ?? 0) !== $idpag
                || $this->groupReceiptCents((string) ($payment['IMPORT'] ?? '')) !== $receiptCents
            ) {
                throw new \RuntimeException('Group receipt does not match confirmed bank CHARGE');
            }
            // Verify the committed fiscal allocations before the email can leave PAY.
            // One receipt may cover several lines of the same immutable invoice.
            (new GroupReceiptMailPolicy())->assertCommittedAllocations(
                $sif, $uuidPayment, $receiptAmount, $allocations
            );
        }

        $giftCutover = $code === 'GIFT_PAYMENT_CONFIRMED'
            && filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
        $uuidFactura = trim((string) ($row['UUID_FACTURA'] ?? ''));
        if ($code === 'GIFT_PAYMENT_CONFIRMED' && $uuidFactura === '') {
            throw new \RuntimeException('Gift purchase notification missing fiscal invoice');
        }
        if ($uuidFactura !== '') {
            // A commercial gift belongs to the buyer. A different fiscal
            // recipient's PDF must never be attached to that buyer's mail.
            if (!$giftCutover || $this->giftFiscalDeliveryScope($sif, $uuidFactura, hash('sha256', $recipient)) === 'BUYER_SCOPE') {
                $invoiceIds[] = $uuidFactura;
            }
        }
        $invoiceIds = array_values(array_unique(array_filter($invoiceIds)));
        if (count($invoiceIds) > 10) {
            throw new \RuntimeException('Too many invoice attachments for notification');
        }

        // Validate EVERY frozen fiscal receiver before touching private PDF
        // bytes. Payment/inscription contact and outbox hash alone are not
        // authorization to transmit a different person's fiscal invoice.
        // The UC-058 worker re-runs this composer after its durable claim.
        $fiscalAttachmentGuard = new Uc049FiscalAttachmentRecipientGuard();
        foreach ($invoiceIds as $uuid) {
            $fiscalAttachmentGuard->assertCanAttach($sif, $uuid, $recipient);
        }
        $attachments = [];
        foreach ($invoiceIds as $uuid) {
            $attachment = $this->readyInvoicePdf($sif, $uuid, $documentRoot);
            if ($attachment === null) {
                return ['ready' => false, 'reason' => 'WAIT_DOCUMENT', 'uuid_notification' => $row['UUID_NOTIFICATION']];
            }
            $attachments[] = $attachment;
        }

        if ($giftCutover) {
            $card = (new PaidGiftCardService(new GiftCardCustody(
                $documentRoot, dirname(__DIR__, 2) . '/public'
            )))->prepare(
                $sif, (string) $row['UUID_NOTIFICATION'], $recipient,
                new PaidGiftCardRenderer(), $allowGiftRender, true
            );
            if ($card === null) {
                return ['ready' => false, 'reason' => 'WAIT_DOCUMENT', 'uuid_notification' => $row['UUID_NOTIFICATION']];
            }

            $attachments[] = ['name' => 'targeta-regal.pdf', 'bytes' => $card['bytes']];
            $giftRendered = OriginalPaymentMailTemplate::gift(
                $card['buyer_name'], $card['course_title'], $card['amount'], $card['ds_order'],
                $card['purchase_date'], $card['expires_at'], count($invoiceIds) > 0, false,
                $card['buyer_subject_code']
            );
            // Original subject is restricted to the verified buyer. Never
            // copy it or the card to Resguard, the outbox or logs.
        }

        // Restore the original course/pack/group enrollment confirmation
        // wording and PrisMa signature. Reuse the already authorized frozen
        // payment identity and PDF scope: no mutable WEB titles are guessed.
        // The archive copy is sent in the same SMTP message, not by a second
        // worker. GIFT and other notices retain their separate templates.
        $archivePayment = false;
        if ($giftCutover) {
            $rendered = $giftRendered;
        } elseif (in_array($code, ['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED', 'GROUP_RECEIPT_CONFIRMED'], true)) {
            $source = $code === 'GROUP_RECEIPT_CONFIRMED' ? 'GRUP' : 'PACK';
            $renderPayload = $payload;
            // Payment date and payer document come ONLY from the frozen
            // intent and cryptographically verified bank callback. The
            // persisted outbox v1 payload is never rewritten for old receipts.
            $trusted = $this->originalPaymentPresentation(
                $sif, $dsOrder, $source, $recipient, (string) $payment['IMPORT']
            );
            foreach (['payment_datetime', 'mail_payer_document', 'mail_contact_email',
                'mail_contact_name', 'contract_total', 'paid_after', 'remaining_after', 'course_code'] as $key) {
                if (array_key_exists($key, $trusted)) $renderPayload[$key] = $trusted[$key];
            }
            if ($source === 'PACK' && !empty($trusted['mail_details'])) {
                // Outbox remains immutable: enrich only the in-memory render,
                // after proving it describes the same frozen course editions.
                if (!empty($renderPayload['mail_details'])
                    && (!is_array($renderPayload['mail_details'])
                        || !OriginalPaymentMailSnapshot::samePackAcademicScope(
                            $renderPayload['mail_details'], $trusted['mail_details']
                        ))) {
                    throw new \RuntimeException('PACK mail academic details disagree with confirmed intent');
                }
                $renderPayload['mail_details'] = $trusted['mail_details'];
            } elseif (empty($renderPayload['mail_details']) && !empty($trusted['mail_details'])) {
                $renderPayload['mail_details'] = $trusted['mail_details'];
            }
            $renderPayload['mail_invoice_attached'] =
                count($attachments) > 0 && count($attachments) === count($invoiceIds);
            if ($source === 'PACK') {
                $invoiceNumbers = [];
                if (isset($payload['num_visible']) && is_string($payload['num_visible'])) {
                    $invoiceNumbers[] = $payload['num_visible'];
                }
                foreach (($payload['invoice_allocations'] ?? []) as $allocation) {
                    if (is_array($allocation) && is_string($allocation['num_visible'] ?? null)) {
                        $invoiceNumbers[] = $allocation['num_visible'];
                    }
                }
                $rendered = OriginalPaymentMailTemplate::pack(
                    $renderPayload, $recipientName, (string) $payment['IMPORT'], $invoiceNumbers
                );
            } else {
                // The group responsible never inherits another participant's
                // invoice list or fiscal PDFs.
                $rendered = OriginalPaymentMailTemplate::group($renderPayload, $recipientName);
            }
            $archivePayment = true;
        } else {
            $text = implode("\n", $lines) . "\n\nEquip PrisMa";
            $html = '<!doctype html><html lang="ca"><body><h2>'
                . $this->escape($kind) . '</h2>';
            foreach ($lines as $line) {
                $html .= '<p>' . $this->escape($line) . '</p>';
            }
            $html .= '<p>Equip PrisMa</p></body></html>';
            $rendered = ['subject' => $kind, 'html' => $html, 'text' => $text];
        }

        return [
            'ready' => true, 'to' => $recipient,
            'subject' => $rendered['subject'],
            'html' => $rendered['html'], 'text' => $rendered['text'],
            'attachments' => $attachments,
            'archive_payment_copy' => $archivePayment,
            'dev_qa_banner' => ($archivePayment || $giftCutover) ? 'ORIGINAL_PAYMENT' : null,
        ];
    }

    /**
     * Read-only, signed presentational enrichment. A historic notice without
     * an available frozen intent keeps its original committed fields.
     */
    /** Read-only scope classification; never authorizes or confirms fiscal delivery. */
    public function giftFiscalDeliveryScope(\PDO $sif, string $uuid, string $buyerHash): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $buyerHash) !== 1) {
            throw new \RuntimeException('Gift buyer fingerprint unavailable');
        }
        $invoice = $this->find($sif,
            'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL
             FROM factura WHERE UUID_FACTURA = ?', [$uuid]);
        $frozen = (new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($sif, $uuid);
        $billing = $frozen['payload']['billing'] ?? null;
        $email = is_array($billing) && is_string($billing['email'] ?? null)
            ? strtolower(trim($billing['email'])) : '';
        if (!is_array($invoice) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Gift invoice fiscal contact unavailable');
        }
        // Verify the exact same fiscal guard for the actual fiscal contact,
        // never infer that a guard exception means the addresses differ.
        Uc049FiscalAttachmentRecipientGuard::assertMatches($invoice, $frozen, $uuid, $email);
        return hash_equals(hash('sha256', $email), $buyerHash) ? 'BUYER_SCOPE' : 'SEPARATE_REQUIRED';
    }

    private function originalPaymentPresentation(
        \PDO $sif, string $order, string $source, string $email, string $amount
    ): array {
        $statement = $sif->prepare(
            'SELECT SOURCE_TYPE, SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = ?'
        );
        if (!$statement instanceof \PDOStatement || !$statement->execute([$order])) {
            throw new \RuntimeException('Original payment intent lookup failed');
        }
        $intent = $statement->fetch(\PDO::FETCH_ASSOC);
        if ($intent === false) return [];
        if (!is_array($intent) || ($intent['SOURCE_TYPE'] ?? null) !== $source) {
            throw new \RuntimeException('Original payment intent has a different commercial source');
        }
        try { $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true, 128, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return []; }
        if (!is_array($snapshot)) return [];
        return ConfirmedPaymentExtraMail::transientPresentation(
            $sif, $source, $snapshot, $order, $email, $amount
        );
    }

    private function groupReceiptCents(string $amount): int
    {
        // Identical supported range and decimal representation as the producer.
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $amount) !== 1) {
            throw new \RuntimeException('Group receipt monetary field is not canonical');
        }
        try {
            return \Prisma\Sif\Domain\DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException) {
            throw new \RuntimeException('Group receipt amount is outside fiscal range');
        }
    }

    private function readyInvoicePdf(\PDO $sif, string $uuid, string $root): ?array
    {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
            throw new \RuntimeException('Fiscal PDF invoice identity is invalid');
        }
        $doc = $this->find(
            $sif,
            "SELECT STORAGE_REF, PATH_FITXER, HASH_FITXER FROM factura_documents
             WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY'
             ORDER BY ID DESC LIMIT 1",
            [$uuid]
        );
        if ($doc === null) {
            return null;
        }

        // Reuse the same private custody reader as the signed document API:
        // reject all symlink ancestors, traversal outside custody, mutations
        // during IO, unreadable/oversized bytes and incorrect SHA-256.
        $storedRef = $doc['STORAGE_REF'] ?? null;
        $legacyRef = $doc['PATH_FITXER'] ?? null;
        $storedHash = $doc['HASH_FITXER'] ?? null;
        if ($storedRef !== null && !is_string($storedRef)) {
            throw new \RuntimeException('Fiscal PDF storage reference has invalid type');
        }
        $path = is_string($storedRef) && trim($storedRef) !== '' ? $storedRef : $legacyRef;
        if (!is_string($path) || trim($path) === ''
            || !is_string($storedHash)
            || preg_match('/^[a-f0-9]{64}$/iD', trim($storedHash)) !== 1
        ) {
            throw new \RuntimeException('Fiscal PDF custody metadata incomplete');
        }
        $bytes = (new PrivateDocumentStore($root))->readVerified($path, $storedHash);
        if (!str_starts_with($bytes, '%PDF-')
            || !str_contains(substr($bytes, -1024), '%%EOF')
        ) {
            throw new \RuntimeException('Verified fiscal attachment is not a PDF');
        }
        return [
            'name' => 'factura-' . strtolower($uuid) . '.pdf',
            'bytes' => $bytes,
        ];
    }

    private function find(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        // With ERRMODE_SILENT, a failed SELECT must not masquerade as a
        // missing document/payment/recipient and trigger unsafe fallbacks.
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('Fiscal notification source lookup unavailable');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $state = $stmt->errorCode();
        if ($state !== null && $state !== ''
            && !in_array($state, ['00000', '02000'], true)) {
            throw new \RuntimeException('Fiscal notification source fetch failed');
        }
        if ($row === false) {
            return null;
        }
        if (!is_array($row)) {
            throw new \RuntimeException('Fiscal notification source returned invalid row');
        }
        return $row;
    }

    private function id(mixed $value): int
    {
        if (!ctype_digit((string) $value) || (int) $value < 1) {
            throw new \RuntimeException('Invalid notification business reference');
        }
        return (int) $value;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

