<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * UC-091: pure quote evidence from SERVER-READ price and tier rows.
 *
 * It never queries a DB, creates an enrollment/intent, grants eligibility,
 * or edits an issued invoice. The caller must read the authoritative pricing
 * rows and current group membership under the appropriate consistency guard.
 */
final class Uc091GroupTierQuotePolicy
{
    /**
     * @param list<array<string, mixed>> $tierRows Authoritative descomptes_grup rows for this ID_PREU.
     * @return array{pricing: array<string, mixed>, participant: array<string, string>, group_total: string}
     */
    public static function resolve(
        int $priceId,
        int $participants,
        string $basePrice,
        string $baseValidFrom,
        ?string $baseValidTo,
        array $tierRows,
        string $quotedAt,
        ?array $selectedScope = null
    ): array {
        if ($priceId <= 0 || $participants < 1 || $participants > 2000) {
            throw new InvalidArgumentException('Invalid group pricing scope');
        }
        $now = self::time($quotedAt, false);
        $baseFrom = self::time($baseValidFrom, false);
        $baseTo = $baseValidTo === null ? null : self::time($baseValidTo, true);
        if ($now < $baseFrom || ($baseTo !== null && $now > $baseTo)) {
            throw new DomainException('Group base tariff is not effective');
        }
        $baseCents = self::cents($basePrice);
        if ($baseCents <= 0) {
            throw new DomainException('Group base tariff must be positive');
        }

        if ($selectedScope !== null
            && (!is_string($selectedScope['course'] ?? null)
                || !is_string($selectedScope['edition'] ?? null)
                || !array_key_exists('hours', $selectedScope))) {
            throw new DomainException('UC118_GROUP_TIER_SCOPE_INVALID');
        }
        $eligible = [];
        foreach ($tierRows as $row) {
            if (!is_array($row)
                || !array_key_exists('ID_PREU', $row)
                || !is_int($row['ID_PREU']) && !self::decimalInteger($row['ID_PREU'])
                || (int) $row['ID_PREU'] !== $priceId
            ) {
                throw new InvalidArgumentException('Group tier row is not from the requested tariff');
            }
            $min = self::positiveInteger($row['NUM_ALUMN_MIN'] ?? null);
            $maxRaw = $row['NUM_ALUMN_MAX'] ?? null;
            $max = $maxRaw === null || $maxRaw === '' || $maxRaw === 0 || $maxRaw === '0'
                ? null : self::positiveInteger($maxRaw);
            if ($max !== null && $max < $min) {
                throw new InvalidArgumentException('Invalid group tier interval');
            }
            $from = self::time($row['DATAI'] ?? null, false);
            $until = ($row['DATAF'] ?? null) === null
                ? null : self::time($row['DATAF'], true);
            if ($until !== null && $until < $from) {
                throw new InvalidArgumentException('Invalid group tier validity interval');
            }
            $tierCents = self::cents($row['PREU'] ?? null);
            if ($tierCents <= 0 || $tierCents > $baseCents) {
                throw new DomainException('Invalid group discounted tariff');
            }
            if ($min <= $participants
                && ($max === null || $participants <= $max)
                && $now >= $from
                && ($until === null || $now <= $until)
            ) {
                // Applied only to the effective participant count/time;
                // unrelated or future edition rows are never given priority.
                $scopeCourse = $row['CURS'] ?? null;
                $scopeEdition = $row['MES'] ?? null;
                if ($selectedScope !== null) {
                    require_once PrismaWebLayout::path('inc/Uc118GroupTierScopeGuard.php');
                    Uc118GroupTierScopeGuard::assertApplicable(
                        $scopeCourse, $scopeEdition, $selectedScope['course'],
                        $selectedScope['edition'], $selectedScope['hours']
                    );
                }
                $eligible[] = ['min' => $min, 'max' => $max,
                    'price' => $tierCents, 'from' => $from, 'to' => $until,
                    'scope_course' => $scopeCourse, 'scope_edition' => $scopeEdition];
            }
        }
        if (count($eligible) !== 1) {
            throw new DomainException('Missing or ambiguous effective group tier');
        }

        $tier = $eligible[0];
        $pricing = [
            'source' => 'descomptes_grup',
            'id_preu' => $priceId,
            'participant_count' => $participants,
            'tier_min' => $tier['min'],
            'tier_max' => $tier['max'],
            'unit_base_amount' => self::money($baseCents),
            'unit_group_amount' => self::money($tier['price']),
            'base_valid_from' => $baseFrom,
            'base_valid_to' => $baseTo,
            'tier_valid_from' => $tier['from'],
            'tier_valid_to' => $tier['to'],
        ];
        if ($selectedScope !== null) {
            // The precise legacy scope that was shown is part of the
            // immutable pricing identity, even if euros are unchanged.
            $pricing['tier_scope_curs'] = $tier['scope_course'];
            $pricing['tier_scope_mes'] = $tier['scope_edition'];
        }
        $canonical = $pricing;
        ksort($canonical, SORT_STRING);
        $pricing['rule_hash'] = hash('sha256', json_encode(
            $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));

        return [
            'pricing' => $pricing,
            'participant' => [
                'IMPORT_BASE' => self::money($baseCents),
                'DESC_IMPORT' => self::money($baseCents - $tier['price']),
                'TOTAL' => self::money($tier['price']),
            ],
            'group_total' => self::money($tier['price'] * $participants),
            'quoted_at' => $now,
        ];
    }

    private static function decimalInteger(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1;
    }

    private static function positiveInteger(mixed $value): int
    {
        if ((!is_int($value) && !self::decimalInteger($value))
            || (int) $value < 1 || (string) (int) $value !== (string) $value) {
            throw new InvalidArgumentException('Invalid group tier bound');
        }
        return (int) $value;
    }

    private static function cents(mixed $raw): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new InvalidArgumentException('Group tariff must use exact decimal text');
        }
        $text = (string) $raw;
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $text) !== 1) {
            throw new InvalidArgumentException('Invalid group tariff decimal');
        }
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function time(mixed $value, bool $endOfDay): string
    {
        if (!is_string($value)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid group tariff validity date');
        }
        $timestamp = strlen($value) === 10
            ? $value . ($endOfDay ? ' 23:59:59' : ' 00:00:00') : $value;
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $timestamp, new DateTimeZone('UTC'));
        if (!$parsed || $parsed->format('Y-m-d H:i:s') !== $timestamp) {
            throw new InvalidArgumentException('Invalid group tariff calendar date');
        }
        return $timestamp;
    }
}
