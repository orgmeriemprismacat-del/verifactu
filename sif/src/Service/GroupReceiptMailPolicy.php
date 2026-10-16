<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;

/**
 * Read-only GRUP receipt mail policy shared with the existing private SMTP
 * consumer. The group responsible is not automatically the fiscal recipient:
 * never attach PDFs or expose invoice numbers from a group-wide receipt.
 */
final class GroupReceiptMailPolicy
{
    public function prepare(\PDO $sif, \PDO $legacy, array $row, array $payload): array
    {
        if (($row['TEMPLATE_CODE'] ?? null) !== 'GROUP_RECEIPT_CONFIRMED'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'RESPONSABLE_GRUP'
            || trim((string) ($row['UUID_FACTURA'] ?? '')) !== ''
            || ($payload['source_type'] ?? null) !== 'GRUP'
            || ($payload['confirmation_scope'] ?? null) !== 'RECEIPT_ONLY'
            || ($payload['recipient_resolution'] ?? null) !== 'LEGACY_RESP_GRUPS_IDPAG_EMAIL_HASH') {
            throw new \RuntimeException('Unsupported GRUP receipt scope');
        }

        $idpag = self::positiveId($payload['idpag'] ?? null);
        $order = $payload['ds_order'] ?? null;
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || ($row['CORRELATION_ID'] ?? null) !== 'REDSYS|' . $order) {
            throw new \RuntimeException('GRUP receipt has an invalid signed intent identity');
        }
        $paymentUuid = strtolower(trim((string) ($payload['uuid_payment'] ?? '')));
        if (!self::uuid($paymentUuid)
            || strtolower(trim((string) ($row['UUID_PAYMENT'] ?? ''))) !== $paymentUuid) {
            throw new \RuntimeException('GRUP receipt payment identity mismatch');
        }

        $amount = $payload['receipt_amount'] ?? null;
        $chargedCents = self::cents($amount);
        $allocations = $payload['invoice_allocations'] ?? null;
        if (!is_array($allocations) || !array_is_list($allocations)
            || $allocations === []) {
            throw new \RuntimeException('GRUP receipt fiscal allocations are invalid');
        }
        $allocatedCents = 0;
        $seenInvoices = [];
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)) {
                throw new \RuntimeException('GRUP receipt fiscal allocation is invalid');
            }
            $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
            if (!self::uuid($uuid) || isset($seenInvoices[$uuid])) {
                throw new \RuntimeException('GRUP receipt has invalid or duplicate fiscal references');
            }
            $part = self::cents($allocation['amount'] ?? null);
            $seenInvoices[$uuid] = $part;
            if ($allocatedCents > 999999999999 - $part) {
                throw new \RuntimeException('GRUP receipt amount overflow');
            }
            $allocatedCents += $part;
        }
        if ($chargedCents !== $allocatedCents) {
            throw new \RuntimeException('GRUP receipt allocations disagree with the charge');
        }

        $paymentQuery = $sif->prepare(
            'SELECT IDPAG, DS_ORDER, ESTAT, TIPUS_MOVIMENT, IMPORT
             FROM payment_transaction WHERE UUID_PAYMENT = ?'
        );
        $paymentQuery->execute([$paymentUuid]);
        $payment = $paymentQuery->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($payment) || (int) ($payment['IDPAG'] ?? 0) !== $idpag
            || ($payment['DS_ORDER'] ?? null) !== $order
            || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || self::cents($payment['IMPORT'] ?? null) !== $chargedCents) {
            throw new \RuntimeException('GRUP receipt has no matching confirmed original CHARGE');
        }

        // The outbox is an immutable snapshot, not a replacement for the
        // committed allocation ledger. Before SMTP, verify the *same* invoice
        // amounts still exist for this CHARGE; extra, missing or changed rows
        // must stay in REVIEW, not produce a misleading receipt.
        $allocationQuery = $sif->prepare(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation WHERE UUID_PAYMENT = ?'
        );
        $allocationQuery->execute([$paymentUuid]);
        $storedAllocations = $allocationQuery->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($storedAllocations) || $storedAllocations === []) {
            throw new \RuntimeException('GRUP receipt stored allocations are missing');
        }
        // Multiple ledger rows for one invoice can be legitimate. Compare
        // aggregated integer cents per invoice; do not impose a row-count cap
        // or assume one physical payment_allocation row per invoice.
        $storedAmounts = [];
        foreach ($storedAllocations as $stored) {
            if (!is_array($stored)) {
                throw new \RuntimeException('GRUP receipt stored allocation row is invalid');
            }
            $uuid = strtolower(trim((string) ($stored['UUID_FACTURA'] ?? '')));
            if (!self::uuid($uuid) || !array_key_exists($uuid, $seenInvoices)
                || ($stored['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT') {
                throw new \RuntimeException('GRUP receipt stored invoice allocation is inconsistent');
            }
            $part = self::cents($stored['IMPORT_ASSIGNAT'] ?? null);
            $previous = $storedAmounts[$uuid] ?? 0;
            if ($previous > 999999999999 - $part) {
                throw new \RuntimeException('GRUP receipt stored allocation overflow');
            }
            $storedAmounts[$uuid] = $previous + $part;
        }
        if (count($storedAmounts) !== count($seenInvoices)) {
            throw new \RuntimeException('GRUP receipt stored fiscal coverage mismatch');
        }
        foreach ($seenInvoices as $uuid => $expectedCents) {
            if (($storedAmounts[$uuid] ?? null) !== $expectedCents) {
                throw new \RuntimeException('GRUP receipt stored invoice amount differs from original receipt');
            }
        }

        $ids = $payload['inscription_ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || $ids === []) {
            throw new \RuntimeException('GRUP receipt participant scope is invalid');
        }
        $participants = [];
        foreach ($ids as $rawId) {
            $id = self::positiveId($rawId);
            if (isset($participants[$id])) {
                throw new \RuntimeException('GRUP receipt participant is duplicated');
            }
            $participants[$id] = true;
        }
        // The original member scope was verified atomically when the outbox
        // was created. Later academic changes/withdrawals may legitimately
        // alter today's WEB rows; they must not erase an earlier paid receipt.
        // No participant identifiers or invoice details appear in the mail.

        $responsibleQuery = $legacy->prepare('SELECT CORREU FROM respGrups WHERE IDPAG = ?');
        $responsibleQuery->execute([$idpag]);
        $responsibles = $responsibleQuery->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($responsibles) || count($responsibles) !== 1) {
            throw new \RuntimeException('GRUP receipt responsible is missing or ambiguous');
        }
        $recipient = strtolower(trim((string) ($responsibles[0]['CORREU'] ?? '')));
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !hash_equals(strtolower((string) ($row['RECIPIENT_HASH'] ?? '')), hash('sha256', $recipient))) {
            throw new \RuntimeException('GRUP receipt contact no longer matches the committed hash');
        }

        // A receipt to the responsible is not an invoice authorization. The
        // caller MUST leave invoiceIds/attachments empty for this template.
        return [
            'recipient' => $recipient,
            'lines' => [
                'Hem registrat un cobrament del grup.',
                'Referència del cobrament: ' . $order,
                'Import rebut: ' . $amount . ' EUR.',
                'Aquest missatge acredita només aquest cobrament, no el pagament complet del grup.',
                'Les factures només són accessibles als seus destinataris autoritzats.',
            ],
        ];
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
            throw new \RuntimeException('Invalid GRUP receipt business identity');
        }
        $id = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($id)) {
            throw new \RuntimeException('Invalid GRUP receipt business identity');
        }
        return $id;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1) {
            throw new \RuntimeException('Invalid GRUP receipt exact amount');
        }
        try {
            $cents = DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException $error) {
            throw new \RuntimeException('Invalid GRUP receipt amount range', 0, $error);
        }
        if ($cents <= 0) {
            throw new \RuntimeException('GRUP receipt amount must be positive');
        }
        return $cents;
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) === 1;
    }
}
