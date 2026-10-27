<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Pure UC-091 contract between an AUTHORITATIVELY FETCHED WEB quote and a SIF
 * group scope. No database calls, payment, invoice, flags or SMTP side effects.
 *
 * The caller MUST authenticate the WEB->SIF read and reconcile invoice/payment
 * coverage under the existing SIF transaction. A SHA-256 digest is not a MAC,
 * legal consent, actor authorization or evidence of a bank charge.
 */
final class Uc091FrozenGroupQuoteContract
{
    /**
     * Commercial-only evidence. NO CHARGE, paid-before, fiscal authorization
     * or event-source identity is asserted by this method.
     */
    public static function verifyCommercial(array $quote, array $items, int $idpag): array
    {
        if ($idpag < 1 || count($items) < 3 || count($items) > 2000) {
            throw new \DomainException('UC091 invalid group scope');
        }
        $snapshotHash = $quote['snapshot_sha256'] ?? null;
        if (!is_string($snapshotHash) || preg_match('/^[a-f0-9]{64}$/D', $snapshotHash) !== 1) {
            throw new \DomainException('UC091 missing accepted quote fingerprint');
        }
        $unsigned = $quote;
        unset($unsigned['snapshot_sha256']);
        if (!hash_equals($snapshotHash, self::fingerprint($unsigned))) {
            throw new \DomainException('UC091 modified accepted quote');
        }
        $pricing = $quote['pricing'] ?? null;
        $edition = $quote['edition'] ?? null;
        $line = $quote['participant'] ?? null;
        $ids = $quote['inscription_ids'] ?? null;
        if (!is_array($pricing) || !is_array($edition) || !is_array($line)
            || !is_array($ids) || !array_is_list($ids)
            || !is_string($quote['quoted_at'] ?? null)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $quote['quoted_at']) !== 1) {
            throw new \DomainException('UC091 incomplete accepted quote');
        }
        if (!is_string($quote['group_payload_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $quote['group_payload_sha256']) !== 1
            || !is_string($quote['group_quoted_snapshot_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $quote['group_quoted_snapshot_sha256']) !== 1) {
            throw new \DomainException('UC091 missing final enrollment or presented commercial identity');
        }
        if (($pricing['source'] ?? null) !== 'descomptes_grup'
            || !is_int($pricing['id_preu'] ?? null)
            || !is_int($pricing['participant_count'] ?? null)
            || $pricing['id_preu'] < 1
            || $pricing['participant_count'] !== count($items)
            || ($edition['id_preu'] ?? null) !== $pricing['id_preu']) {
            throw new \DomainException('UC091 frozen price scope mismatch');
        }
        $pricingHash = $pricing['rule_hash'] ?? null;
        if (!is_string($pricingHash) || preg_match('/^[a-f0-9]{64}$/D', $pricingHash) !== 1) {
            throw new \DomainException('UC091 invalid tariff rule hash');
        }
        $rule = $pricing;
        unset($rule['rule_hash']);
        ksort($rule, SORT_STRING);
        if (!hash_equals($pricingHash, hash('sha256', json_encode(
            $rule, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        )))) {
            throw new \DomainException('UC091 modified tariff rule');
        }
        $base = self::cents($line['IMPORT_BASE'] ?? null);
        $discount = self::cents($line['DESC_IMPORT'] ?? null);
        $net = self::cents($line['TOTAL'] ?? null);
        $grossTotal = self::cents($quote['group_total'] ?? null);
        if ($base <= 0 || $net <= 0 || $base - $discount !== $net
            || $grossTotal !== $net * count($items)
            || ($pricing['unit_base_amount'] ?? null) !== $line['IMPORT_BASE']
            || ($pricing['unit_group_amount'] ?? null) !== $line['TOTAL']) {
            throw new \DomainException('UC091 inconsistent participant net/gross/discount');
        }

        if (!is_string($edition['course_code'] ?? null)
            || $edition['course_code'] === ''
            || !is_int($edition['year'] ?? null)
            || $edition['year'] < 2000 || $edition['year'] > 2199
            || !is_string($edition['month'] ?? null)
            || preg_match('/^[A-Za-z0-9]{1,2}$/D', $edition['month']) !== 1) {
            throw new \DomainException('UC091 missing edition identity');
        }
        $seen = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)
                || !is_array($item['course'] ?? null)) {
                throw new \DomainException('UC091 malformed group item');
            }
            $inscription = $item['inscription'];
            $course = $item['course'];
            $inscriptionId = self::positiveId($inscription['ID'] ?? null);
            if (isset($seen[$inscriptionId])
                || self::positiveId($inscription['IDPAG'] ?? null) !== $idpag
                || (string) ($inscription['CURS'] ?? '') !== $edition['course_code']
                || (string) ($inscription['ANY'] ?? '') !== (string) $edition['year']
                || (string) ($inscription['MES'] ?? '') !== $edition['month']
                || self::positiveId($course['ID_PREU'] ?? null) !== $pricing['id_preu']
                || ($inscription['IMPORT_BASE'] ?? null) !== $line['IMPORT_BASE']
                || ($inscription['DESC_IMPORT'] ?? null) !== $line['DESC_IMPORT']
                || ($inscription['TOTAL'] ?? null) !== $line['TOTAL']) {
                throw new \DomainException('UC091 group member or frozen price mismatch');
            }
            $seen[$inscriptionId] = true;
        }
        $actualIds = array_keys($seen);
        sort($actualIds, SORT_NUMERIC);
        if ($ids !== $actualIds) {
            throw new \DomainException('UC091 accepted membership no longer matches');
        }
        return [
            'idpag' => $idpag,
            'inscription_ids' => $actualIds,
            'commercial_total' => self::money($grossTotal),
            'pricing' => $pricing,
            'quote_sha256' => $snapshotHash,
        ];
    }

    /** Final, event-specific check; paidBefore MUST be locked SIF evidence. */
    public static function verify(
        array $quote,
        array $items,
        int $idpag,
        string $requestedAmount,
        string $paidBefore,
        string $sourceId
    ): array {
        $commercial = self::verifyCommercial($quote, $items, $idpag);
        $grossTotal = self::cents($commercial['commercial_total']);
        $paid = self::cents($paidBefore);
        $requested = self::cents($requestedAmount);
        $remaining = $grossTotal - $paid;
        if ($paid < 0 || $paid > $grossTotal || $requested < 1 || $requested > $remaining) {
            throw new \DomainException('UC091 payment not covered by frozen group obligation');
        }
        $canonicalSource = 'IDPAG:' . $idpag . '|PAID_BEFORE:' . $paid;
        if (!hash_equals($canonicalSource, $sourceId)) {
            throw new \DomainException('UC091 payment event source is not the current fraction');
        }
        return [
            'idpag' => $commercial['idpag'],
            'inscription_ids' => $commercial['inscription_ids'],
            'commercial_total' => $commercial['commercial_total'],
            'paid_before' => self::money($paid),
            'pending_before' => self::money($remaining),
            'requested_amount' => self::money($requested),
            'event_source_id' => $canonicalSource,
            'pricing' => $commercial['pricing'],
            'quote_sha256' => $commercial['quote_sha256'],
        ];
    }

    private static function fingerprint(array $payload): string
    {
        ksort($payload, SORT_STRING);
        return hash('sha256', json_encode(
            $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || (string) (int) $value !== (string) $value) {
            throw new \DomainException('UC091 invalid or noncanonical identifier');
        }
        return (int) $value;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            throw new \DomainException('UC091 currency must use canonical exact cents');
        }
        [$euros, $fraction] = explode('.', $value, 2);
        return (int) $euros * 100 + (int) $fraction;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
