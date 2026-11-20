<?php
declare(strict_types=1);

/**
 * UC-NOTICES: conservative, read-only interpretation of the existing UC-042 SIF
 * response for staff communications. It is NOT a debtor ledger or a payment
 * command. Ambiguous invoices, allocations or payment actions fail closed.
 */
final class IntranetNoticeEconomicPolicy
{
    private const REVIEW = 'REVIEW';

    public static function assess(int $idInsc, array $read): array
    {
        if ($idInsc <= 0 || ($read['ok'] ?? null) !== true
            || ($read['read_only'] ?? null) !== true
            || ($read['projection'] ?? null) !== 'FULL'
            || (int) ($read['person']['anchor_enrollment_id'] ?? 0) !== $idInsc) {
            return self::review('SIF_READ_NOT_VERIFIED');
        }

        $ids = $read['person']['enrollment_ids'] ?? null;
        if (!is_array($ids) || !in_array($idInsc, array_map('intval', $ids), true)) {
            return self::review('ENROLLMENT_SCOPE_NOT_VERIFIED');
        }

        foreach (['invoice_outstanding', 'fact_rels', 'invoices', 'pending_review',
            'invoice_rectifications', 'fund_movements', 'credit_balances',
            'refunds', 'enrollment_transfers', 'fund_balances'] as $field) {
            if (!isset($read[$field]) || !is_array($read[$field])) {
                return self::review('READ_MODEL_INCOMPLETE');
            }
        }
        foreach ($read['pending_review'] as $key => $items) {
            if (!is_array($items) || $items !== []) {
                return self::review('ECONOMIC_REVIEW_REQUIRED');
            }
        }
        foreach (['invoice_rectifications', 'fund_movements', 'credit_balances',
            'refunds', 'enrollment_transfers'] as $field) {
            if ($read[$field] !== []) {
                return self::review('COMPLEX_PAYMENT_SCOPE');
            }
        }
        foreach ($read['fund_balances'] as $balance) {
            if (!is_array($balance)
                || ($balance['integrity_status'] ?? null) !== 'OK'
                || self::cents($balance['available_amount'] ?? null) !== 0) {
                return self::review('FUND_BALANCE_REVIEW_REQUIRED');
            }
        }

        // The SIF read is person-scoped. An invoice is safely attributable to
        // this matrícula only when every SIF relation on it names that matrícula.
        // Never infer a debt from the legacy A_PAGAR / PAGAMENT fields.
        $relations = [];
        foreach ($read['fact_rels'] as $relation) {
            if (!is_array($relation)) return self::review('INVALID_RELATION');
            $uuid = trim((string) ($relation['UUID_FACTURA'] ?? ''));
            $type = strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? '')));
            $source = (string) ($relation['SOURCE_ID'] ?? '');
            if ($uuid === '' || !in_array($type, ['INSCRIPCIO', 'ENROLLMENT'], true)
                || preg_match('/^[1-9][0-9]*$/D', $source) !== 1) {
                return self::review('NON_EXCLUSIVE_INVOICE_RELATION');
            }
            $relations[$uuid][(int) $source] = true;
        }

        $visible = [];
        foreach ($read['invoices'] as $view) {
            $uuid = trim((string) ($view['invoice']['uuid_factura'] ?? ''));
            if ($uuid === '' || isset($visible[$uuid])) return self::review('INVOICE_SCOPE_AMBIGUOUS');
            // The SIF view can include the same person's other enrollments.
            // Verify exclusivity against each invoice's own relationship,
            // then report only the requested matrícula below.
            $linked = array_keys($relations[$uuid] ?? []);
            if (count($linked) !== 1) return self::review('SHARED_INVOICE_REVIEW_REQUIRED');
            $expectedEnrollment = (int) $linked[0];
            // One relation is insufficient: the invoice may contain PACK, GRUP,
            // other enrollment or unclassified discount lines.
            $lines = $view['lines'] ?? null;
            if (!is_array($lines) || $lines === []) {
                return self::review('INVOICE_LINES_NOT_VERIFIED');
            }
            foreach ($lines as $line) {
                if (!is_array($line)
                    || !in_array(strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? ''))),
                        ['INSCRIPCIO', 'ENROLLMENT'], true)
                    || (string) ($line['SOURCE_ID'] ?? '') !== (string) $expectedEnrollment) {
                    return self::review('INVOICE_LINE_SCOPE_AMBIGUOUS');
                }
            }
            $visible[$uuid] = true;
        }

        $matched = 0;
        $dueCents = 0;
        $allocatedCents = 0;
        $rows = [];
        foreach ($read['invoice_outstanding'] as $invoice) {
            if (!is_array($invoice)) return self::review('INVALID_INVOICE');
            $uuid = trim((string) ($invoice['uuid_factura'] ?? ''));
            if ($uuid === '' || !isset($visible[$uuid]) || !isset($relations[$uuid])) {
                return self::review('INVOICE_LINK_NOT_VERIFIED');
            }
            $linked = array_keys($relations[$uuid]);
            if (count($linked) !== 1) return self::review('SHARED_INVOICE_REVIEW_REQUIRED');
            if ($linked[0] !== $idInsc) continue;
            $total = self::cents($invoice['total'] ?? null);
            $allocated = self::cents($invoice['net_allocated'] ?? null);
            $outstanding = self::cents($invoice['outstanding'] ?? null);
            if ($total === null || $allocated === null || $outstanding === null
                || $total < 0 || $allocated < 0 || $allocated > $total
                || $outstanding < 0 || $outstanding + $allocated !== $total) {
                return self::review('INVOICE_AMOUNT_NOT_RECONCILED');
            }
            $matched++;
            $dueCents += $outstanding;
            $allocatedCents += $allocated;
            if ($dueCents > 100000000000) return self::review('INVOICE_AMOUNT_LIMIT');
            $rows[] = $uuid;
        }
        if (count($visible) !== count($read['invoice_outstanding'])
            || $matched === 0) return self::review('NO_SCOPED_INVOICE');

        return [
            'status' => $dueCents > 0 ? 'PENDING' : 'COVERED',
            'amount_due' => self::money($dueCents),
            'amount_applied' => self::money($allocatedCents),
            'payment_instructions_allowed' => $dueCents > 0,
            'reason' => $dueCents > 0 ? 'EXCLUSIVE_INVOICE_BALANCE' : 'EXCLUSIVE_INVOICE_COVERED',
            'invoice_count' => $matched,
        ];
    }

    private static function cents(mixed $value): ?int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m) !== 1) {
            return null;
        }
        return ((int) $m[1] * 100) + (int) str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function review(string $reason): array
    {
        return [
            'status' => self::REVIEW,
            'amount_due' => null,
            'amount_applied' => null,
            'payment_instructions_allowed' => false,
            'reason' => $reason,
            'invoice_count' => 0,
        ];
    }
}
