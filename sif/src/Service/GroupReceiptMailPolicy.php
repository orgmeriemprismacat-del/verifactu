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
            || $allocations === [] || count($allocations) > 100) {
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
            $seenInvoices[$uuid] = true;
            $part = self::cents($allocation['amount'] ?? null);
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

        $ids = $payload['inscription_ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || $ids === [] || count($ids) > 1000) {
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
        $placeholders = implode(', ', array_fill(0, count($participants), '?'));
        $membersQuery = $legacy->prepare(
            'SELECT ID, IDPAG, TIPUS_INSC FROM inscripcions WHERE ID IN (' . $placeholders . ')'
        );
        $membersQuery->execute(array_keys($participants));
        $members = $membersQuery->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($members) || count($members) !== count($participants)) {
            throw new \RuntimeException('GRUP receipt participant scope has changed');
        }
        foreach ($members as $member) {
            $id = self::positiveId($member['ID'] ?? null);
            if (!isset($participants[$id]) || (int) ($member['IDPAG'] ?? 0) !== $idpag
                || ($member['TIPUS_INSC'] ?? null) !== 'G') {
                throw new \RuntimeException('GRUP receipt participant no longer matches its group');
            }
            unset($participants[$id]);
        }
        if ($participants !== []) {
            throw new \RuntimeException('GRUP receipt participant scope is incomplete');
        }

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
