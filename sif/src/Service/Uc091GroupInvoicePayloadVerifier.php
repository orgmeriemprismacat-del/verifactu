<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-091: last pure, fail-closed commercial boundary AFTER UC-016 builds its
 * invoice payload but BEFORE fiscal staging or bank-intent creation.
 *
 * This class is inert until the UC-016 owner calls it. It does not establish
 * billing-recipient eligibility, invoice coverage, or bank settlement.
 */
final class Uc091GroupInvoicePayloadVerifier
{
    public static function assertCommercialMatches(array $enriched, array $payload): void
    {
        $payment = $enriched['payment'] ?? null;
        if (!is_array($payment)) {
            throw new \DomainException('UC091 missing commercial group payment scope');
        }
        $idpag = self::id($payment['idpag'] ?? null);
        $quoteHash = $enriched['uc091_accepted_quote_sha256'] ?? null;
        $commercialHash = $enriched['uc091_group_quoted_snapshot_sha256'] ?? null;
        $enrollmentHash = $enriched['uc091_group_payload_sha256'] ?? null;
        $items = $enriched['items'] ?? null;
        $lines = $payload['lines'] ?? null;
        $totals = $payload['totals'] ?? null;
        if (!is_string($quoteHash) || preg_match('/^[a-f0-9]{64}$/D', $quoteHash) !== 1
            || !is_string($commercialHash) || preg_match('/^[a-f0-9]{64}$/D', $commercialHash) !== 1
            || !is_string($enrollmentHash) || preg_match('/^[a-f0-9]{64}$/D', $enrollmentHash) !== 1
            || !is_array($items) || !array_is_list($items) || count($items) < 3
            || count($items) > 2000 || !is_array($lines)
            || !array_is_list($lines) || count($items) !== count($lines)
            || !is_array($totals) || ($payload['source_type'] ?? null) !== 'GRUP') {
            throw new \DomainException('UC091 invoice payload is not linked to a trusted group quote');
        }
        $byInscription = [];
        $expectedGross = $expectedDiscount = $expectedNet = 0;
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw new \DomainException('UC091 malformed frozen commercial item');
            }
            $row = $item['inscription'];
            $id = self::id($row['ID'] ?? null);
            if (self::id($row['IDPAG'] ?? null) !== $idpag
                || ($row['TIPUS_INSC'] ?? null) !== 'G'
                || !in_array((string) ($row['INSC CURS'] ?? ''), ['0','1','M'], true)) {
                throw new \DomainException('UC091 frozen commercial enrollment scope changed');
            }
            if (isset($byInscription[$id])) {
                throw new \DomainException('UC091 duplicated enrollment in frozen commercial items');
            }
            $base = self::cents($row['IMPORT_BASE'] ?? null);
            $discount = self::cents($row['DESC_IMPORT'] ?? null);
            $net = self::cents($row['TOTAL'] ?? null);
            if ($base < 1 || $discount < 0 || $net < 1 || $base - $discount !== $net
                || self::cents($row['A_PAGAR'] ?? null) !== $net) {
                throw new \DomainException('UC091 invalid frozen gross/discount/net for participant');
            }
            $byInscription[$id] = [$base, $discount, $net];
            $expectedGross = self::sum($expectedGross, $base);
            $expectedDiscount = self::sum($expectedDiscount, $discount);
            $expectedNet = self::sum($expectedNet, $net);
        }
        $seen = [];
        foreach ($lines as $line) {
            if (!is_array($line) || ($line['source_type'] ?? null) !== 'INSCRIPCIO') {
                throw new \DomainException('UC091 fiscal line is not an inscription');
            }
            $id = self::id($line['source_id'] ?? null);
            if (!isset($byInscription[$id]) || isset($seen[$id])) {
                throw new \DomainException('UC091 fiscal line membership is missing or duplicated');
            }
            // The real UC016 builder emits one unit per enrollment. Older
            // minimal adapters may omit aliases; any supplied alias must agree.
            if (array_key_exists('quantity', $line) && $line['quantity'] !== '1.00') {
                throw new \DomainException('UC091 fiscal quantity differs from one frozen enrollment');
            }
            if (array_key_exists('base', $line)
                && self::cents($line['base']) !== $byInscription[$id][0]) {
                throw new \DomainException('UC091 fiscal base alias differs from accepted quote');
            }
            $seen[$id] = true;
            [$base, $discount, $net] = $byInscription[$id];
            foreach ([
                'unit_price' => $base, 'import_base' => $base,
                'discount_amount' => $discount, 'taxable_base' => $net,
                'total' => $net,
            ] as $key => $expected) {
                if (self::cents($line[$key] ?? null) !== $expected) {
                    throw new \DomainException('UC091 fiscal line amount differs from accepted quote');
                }
            }
        }
        // Relation metadata is also an economic/fiscal attribution surface.
        // Matching invoice lines alone cannot prevent a separate relation from
        // pointing to a different group or an unrelated enrollment.
        self::assertFrozenRelations(
            $payload['relations'] ?? null, $byInscription, $idpag
        );
        if (count($seen) !== count($byInscription)
            || self::cents($totals['import_base'] ?? null) !== $expectedGross
            || self::cents($totals['discount'] ?? null) !== $expectedDiscount
            || self::cents($totals['total'] ?? null) !== $expectedNet
            || (array_key_exists('taxable_base', $totals)
                && self::cents($totals['taxable_base']) !== $expectedNet)
            || self::cents($enriched['uc091_commercial_total'] ?? null) !== $expectedNet) {
            throw new \DomainException('UC091 fiscal totals differ from frozen commercial obligation');
        }
    }

    /** Effective debtor obligations, separate from the immutable accepted tariff. */
    public static function effectiveDebt(array $snapshot): ?array
    {
        if (!array_key_exists('uc091_effective_members', $snapshot)) return null;
        $rows = $snapshot['uc091_effective_members'];
        $original = [];
        foreach ($snapshot['items'] ?? [] as $item) {
            $i = $item['inscription'] ?? [];
            $id = self::id($i['ID'] ?? null);
            if (isset($original[$id])) throw new \DomainException('UC091 duplicate original participant');
            $original[$id] = ['cap'=>self::cents($i['TOTAL'] ?? null), 'paid'=>self::cents($i['PAGAMENT'] ?? null)];
        }
        if (!is_array($rows) || !array_is_list($rows) || count($rows) !== count($original) || !$rows)
            throw new \DomainException('UC091 effective participant scope changed');
        $debt = []; $previous = 0;
        foreach ($rows as $row) {
            $id = $row['id_insc'] ?? null; $cap = $row['cap_cents'] ?? null; $paid = $row['paid_cents'] ?? null;
            if (!is_int($id) || $id <= $previous || !isset($original[$id]) || !is_int($cap) || !is_int($paid)
                || $paid < 0 || $cap < $paid || $cap > $original[$id]['cap'] || $paid !== $original[$id]['paid'])
                throw new \DomainException('UC091 invalid effective participant debt');
            $debt[$id] = ['cap'=>$cap,'paid'=>$paid]; $previous = $id;
        }
        return $debt;
    }

    /** Final bank-event check; commercial validation never invents paid-before. */
    public static function assertMatches(array $enriched, array $payload): void
    {
        self::assertCommercialMatches($enriched, $payload);
        $sourceId = $enriched['uc091_payment_source_id'] ?? null;
        if (!is_string($sourceId)
            || preg_match('/^IDPAG:([1-9][0-9]*)\|PAID_BEFORE:(0|[1-9][0-9]*)$/D', $sourceId, $parts) !== 1) {
            throw new \DomainException('UC091 missing current SIF-locked payment event');
        }
        $payment = $enriched['payment'];
        $debt = self::effectiveDebt($enriched);
        $net = $debt===null ? self::cents($enriched['uc091_commercial_total']) : array_sum(array_column($debt,'cap'));
        $requested = self::cents($payment['amount'] ?? null);
        $paidDigits = $parts[2];
        if ((string) self::id($payment['idpag']) !== $parts[1]
            || (string) (int) $paidDigits !== $paidDigits
            || ($debt!==null && array_sum(array_column($debt,'paid')) !== (int)$paidDigits)
            || $requested < 1 || (int) $paidDigits >= $net
            || $requested > $net - (int) $paidDigits
            || (array_key_exists('paid_before', $payment)
                && self::cents($payment['paid_before']) !== (int) $paidDigits)
            || (array_key_exists('total', $payment)
                && self::cents($payment['total']) !== $net)
            || (array_key_exists('pending_before', $payment)
                && self::cents($payment['pending_before']) !== $net - (int) $paidDigits)) {
            throw new \DomainException('UC091 requested payment exceeds or contradicts SIF-locked coverage');
        }
    }

    /**
     * Validate that the fiscal provenance graph is exactly the accepted
     * group plus its frozen enrollment set, independently of row order.
     * Do not infer authorization of a payer or bank funds from this relation.
     *
     * @param array<int, array{0:int,1:int,2:int}> $byInscription
     */
    private static function assertFrozenRelations(mixed $relations, array $byInscription, int $idpag): void
    {
        if (!is_array($relations) || !array_is_list($relations)
            || count($relations) !== count($byInscription) + 1) {
            throw new \DomainException('UC091 fiscal relation count differs from frozen group membership');
        }
        $seenGroup = false;
        $seenMembers = [];
        foreach ($relations as $relation) {
            if (!is_array($relation) || self::id($relation['idpag'] ?? null) !== $idpag) {
                throw new \DomainException('UC091 fiscal relation targets a different group payment');
            }
            $relationId = self::id($relation['source_id'] ?? null);
            $relationType = $relation['source_type'] ?? null;
            if ($relationType === 'GRUP') {
                if ($seenGroup || $relationId !== $idpag) {
                    throw new \DomainException('UC091 fiscal group relation is missing or duplicated');
                }
                $seenGroup = true;
                continue;
            }
            if ($relationType !== 'INSCRIPCIO'
                || !isset($byInscription[$relationId])
                || isset($seenMembers[$relationId])) {
                throw new \DomainException('UC091 fiscal member relation differs from accepted enrollment');
            }
            $seenMembers[$relationId] = true;
        }
        if (!$seenGroup || count($seenMembers) !== count($byInscription)) {
            throw new \DomainException('UC091 incomplete frozen group fiscal relations');
        }
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || (string) (int) $value !== (string) $value) {
            throw new \DomainException('UC091 noncanonical enrollment identity');
        }
        return (int) $value;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $amount) !== 1) {
            throw new \DomainException('UC091 noncanonical invoice or commercial amount');
        }
        [$whole, $fraction] = explode('.', $amount, 2);
        return (int) $whole * 100 + (int) $fraction;
    }

    private static function sum(int $a, int $b): int
    {
        if ($b < 0 || $b > PHP_INT_MAX - $a) {
            throw new \DomainException('UC091 money total overflow');
        }
        return $a + $b;
    }
}
