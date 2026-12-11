<?php
declare(strict_types=1);

require_once __DIR__ . '/PackEnrollmentMoneyAllocator.php';

/** UC071 PACK commercial preview. Never authority to issue, refund or transfer funds. */
final class PackCourseChangePreview
{
    private static function invalid(string $reason): never
    {
        throw new RuntimeException($reason, 409);
    }

    private static function integer(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) !== 1
            || (int) $value > 2147483647) {
            self::invalid('PACK_MEMBER_INVALID');
        }
        return (int) $value;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string) $value) !== 1) {
            self::invalid('PACK_AMOUNT_INVALID');
        }
        $parts = explode('.', (string) $value, 2);
        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $value): string
    {
        return ($value < 0 ? '-' : '') . intdiv(abs($value), 100) . '.'
            . str_pad((string) (abs($value) % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function metadata(string $observations): array
    {
        $fields = ['PACK', 'PACK_ORDINAL', 'PACK_BASE', 'PACK_DISCOUNT', 'PACK_DISCOUNT_PCT', 'PACK_TOTAL'];
        $out = [];
        foreach (preg_split('/\s+/', trim($observations)) ?: [] as $token) {
            $parts = explode('|', $token, 2);
            if (count($parts) !== 2) continue;
            $key = strtoupper($parts[0]);
            if (!in_array($key, $fields, true)) continue;
            if (isset($out[$key])) self::invalid('PACK_SNAPSHOT_AMBIGUOUS');
            $out[$key] = $parts[1];
        }
        if (count($out) !== count($fields)) self::invalid('PACK_SNAPSHOT_NOT_READY');
        return $out;
    }

    /**
     * Optional quote, not an authorized charge. The legacy fee is based on
     * source hours (INTRA.params), not on the destination or PACK discount.
     */
    public static function withManagementFee(array $plan, mixed $requested, mixed $responsibility,
        callable $feeResolver): array
    {
        if (!is_bool($requested) || !is_string($responsibility)
            || !in_array($responsibility, ['UNSPECIFIED','STUDENT','PRISMA'], true)) {
            throw new RuntimeException('PACK_FEE_SELECTION_INVALID', 422);
        }
        if ($requested && $responsibility !== 'STUDENT') {
            self::invalid('PACK_FEE_NOT_ALLOWED');
        }
        $fee = $requested
            ? self::cents($feeResolver($plan['source']['hours']))
            : 0;
        $total = self::cents($plan['total_after']) + $fee;
        $paid = self::cents($plan['web_projection']['paid_before']);
        $plan['management_fee'] = [
            'requested'=>$requested, 'responsibility'=>$responsibility,
            'amount'=>self::money($fee), 'basis_hours'=>$plan['source']['hours'],
            'status'=>'COMMERCIAL_QUOTE_ONLY',
        ];
        $plan['management_fee_status'] = 'COMMERCIAL_QUOTE_ONLY';
        $plan['total_after_including_fee'] = self::money($total);
        $plan['web_projection']['potential_pending_including_fee'] = self::money(max(0,$total-$paid));
        $plan['web_projection']['potential_excess_including_fee'] = self::money(max(0,$paid-$total));
        return $plan;
    }

    private static function edition(array $row): array
    {
        $year = $row['ANY'] ?? null;
        $month = $row['MES'] ?? null;
        $course = $row['CURS'] ?? null;
        if ((!is_string($year) && !is_int($year)) || preg_match('/^[0-9]{4}$/D', (string) $year) !== 1
            || !is_string($month) || !is_string($course) || $month === '' || $course === ''
            || strlen($month) > 32 || strlen($course) > 64
            || trim($month) !== $month || trim($course) !== $course
            || preg_match('/[\x00-\x1f\x7f]/', $month . $course) !== 0) {
            self::invalid('PACK_EDITION_INVALID');
        }
        return ['year'=>(int) $year, 'month'=>$month, 'course'=>$course,
            'hours'=>self::integer($row['HORES'] ?? null),
            'title'=>(string) ($row['NOM_CURS'] ?? '')];
    }

    private static function combination(array $hours): string
    {
        sort($hours, SORT_NUMERIC);
        return implode('+', $hours);
    }

    /**
     * All family members obtained from WEB, including inactive non-D rows.
     * $tariff resolves a unique reference price for (INDIVIDUAL|PACK, hours)
     * at one DB timestamp. It is not a request value.
     */
    public static function plan(array $family, int $sourceId, string $dni, int $idpag,
        array $target, callable $tariff): array
    {
        if ($sourceId < 1 || $idpag < 1 || $dni === '' || count($family) > 500) {
            self::invalid('PACK_SCOPE_INVALID');
        }
        $lines = [];
        $seen = [];
        $packId = null;
        $source = null;
        foreach ($family as $row) {
            if (strtoupper((string) ($row['ESTAT'] ?? '')) === 'D') continue;
            $id = self::integer($row['ID'] ?? null);
            if (isset($seen[$id]) || (string) ($row['DNI'] ?? '') !== $dni
                || self::integer($row['IDPAG'] ?? null) !== $idpag
                || strtoupper((string) ($row['TIPUS_INSC'] ?? '')) !== 'P') {
                self::invalid('PACK_SCOPE_AMBIGUOUS');
            }
            $seen[$id] = true;
            $state = strtoupper((string) ($row['ESTAT'] ?? ''));
            if ($state === 'C') {
                if ($id === $sourceId || self::cents($row['PAGAMENT'] ?? null) !== 0) {
                    self::invalid('PACK_HISTORICAL_FUNDS_REVIEW');
                }
                continue;
            }
            if (!in_array($state, ['0','1','M'], true)) self::invalid('PACK_INACTIVE_MEMBER_REVIEW');
            $meta = self::metadata((string) ($row['OBSERVACIONS'] ?? ''));
            $memberPack = self::integer($meta['PACK']);
            if ($packId !== null && $packId !== $memberPack) self::invalid('PACK_IDENTITY_AMBIGUOUS');
            $packId = $memberPack;
            $ordinal = self::integer($meta['PACK_ORDINAL']);
            if (isset($lines[$ordinal])) self::invalid('PACK_ORDINAL_AMBIGUOUS');
            $base = self::cents($meta['PACK_BASE']);
            $discount = self::cents($meta['PACK_DISCOUNT']);
            $net = self::cents($meta['PACK_TOTAL']);
            $paid = self::cents($row['PAGAMENT'] ?? null);
            $pct = self::cents($meta['PACK_DISCOUNT_PCT']);
            if ($base < $discount || $base - $discount !== $net
                || $net !== self::cents($row['A_PAGAR'] ?? null) || $paid > $net
                || $pct !== ($base === 0 ? 0 : intdiv($discount * 10000 + intdiv($base, 2), $base))) {
                self::invalid('PACK_SNAPSHOT_OR_FUNDS_REVIEW');
            }
            $line = ['id'=>$id, 'ordinal'=>$ordinal, 'edition'=>self::edition($row),
                'base'=>$base, 'net'=>$net, 'paid'=>$paid];
            $lines[$ordinal] = $line;
            if ($id === $sourceId) $source = $line;
        }
        if ($source === null || count($lines) < 2) self::invalid('PACK_SOURCE_NOT_ACTIVE');
        ksort($lines, SORT_NUMERIC);
        if (array_keys($lines) !== range(1, count($lines))) self::invalid('PACK_ORDINAL_AMBIGUOUS');
        $destination = self::edition($target);
        foreach ($lines as $line) {
            if ($line['edition']['year'] === $destination['year']
                && $line['edition']['month'] === $destination['month']
                && $line['edition']['course'] === $destination['course']) {
                self::invalid('PACK_DESTINATION_ALREADY_MEMBER');
            }
        }

        $sameHours = $source['edition']['hours'] === $destination['hours'];
        $oldHours = array_map(static fn(array $line): int => $line['edition']['hours'], $lines);
        $newHours = $oldHours;
        $newHours[$source['ordinal']] = $destination['hours'];
        $oldTotal = array_sum(array_column($lines, 'net'));
        $paidTotal = array_sum(array_column($lines, 'paid'));
        $newCombination = self::combination($newHours);
        $tariffs = [];
        $new = [];
        if ($sameHours) {
            // Frozen commercial agreement: no catalogue revaluation.
            $newTotal = $oldTotal;
            foreach ($lines as $ordinal => $line) $new[$ordinal] = ['base'=>$line['base'], 'net'=>$line['net']];
        } else {
            // Revalue the whole new composition at the requested change time.
            $packTariff = $tariff('PACK', $newCombination);
            $newTotal = self::cents($packTariff['amount'] ?? null);
            $tariffs['pack'] = $packTariff;
            $bases = [];
            $individual = [];
            foreach ($newHours as $ordinal => $hours) {
                if (!isset($individual[$hours])) $individual[$hours] = $tariff('INDIVIDUAL', (string) $hours);
                $base = self::cents($individual[$hours]['amount'] ?? null);
                $bases[] = self::money($base);
                $tariffs['components'][$ordinal] = $individual[$hours];
            }
            try {
                $allocation = PackEnrollmentMoneyAllocator::allocate(self::money($newTotal), $bases);
            } catch (RuntimeException $error) {
                throw new RuntimeException('PACK_REFERENCE_PRICE_INCONSISTENT', 409, $error);
            }
            foreach ($allocation['lines'] as $index => $line) {
                $new[$index + 1] = ['base'=>$line['original_cents'], 'net'=>$line['payable_cents']];
            }
        }

        $resultLines = [];
        foreach ($lines as $ordinal => $line) {
            $after = $new[$ordinal];
            $resultLines[] = ['enrollment_id'=>$line['id'], 'ordinal'=>$ordinal,
                'replaced'=>$line['id'] === $sourceId,
                'before_edition'=>$line['edition'],
                'after_edition'=>$line['id'] === $sourceId ? $destination : $line['edition'],
                'base_before'=>self::money($line['base']),
                'base_after'=>self::money($after['base']),
                'a_pagar_before'=>self::money($line['net']),
                'a_pagar_after'=>self::money($after['net']),
                'discount_after'=>self::money($after['base'] - $after['net']),
                'delta'=>self::money($after['net'] - $line['net']),
                'pagament_web_before'=>self::money($line['paid'])];
        }
        return [
            'kind'=>'PACK', 'status'=>'COMMERCIAL_PREVIEW_ONLY', 'can_confirm'=>false,
            'pack_origin_id'=>$packId, 'idpag'=>$idpag,
            'source'=>$source['edition'], 'target'=>$destination,
            'same_hours'=>$sameHours, 'combination_before'=>self::combination($oldHours),
            'combination_after'=>$newCombination, 'lines'=>$resultLines,
            'total_before'=>self::money($oldTotal), 'total_after'=>self::money($newTotal),
            'delta'=>self::money($newTotal - $oldTotal), 'tariffs'=>$tariffs,
            'web_projection'=>['paid_before'=>self::money($paidTotal),
                'potential_pending_excluding_fee'=>self::money(max(0, $newTotal - $paidTotal)),
                'potential_excess_excluding_fee'=>self::money(max(0, $paidTotal - $newTotal)),
                'is_confirmed_funds'=>false],
            'management_fee_status'=>'PENDING_SERVER_VALIDATION',
            'fiscal_decision'=>'REVIEW_REQUIRED',
            'requires'=>['SIF_FAMILY_RECONCILIATION','TARGET_AVAILABILITY',
                'MANAGEMENT_FEE_DECISION','PAY_LINK_REVOCATION',
                'LOCKED_REVALIDATION','TRANSITIONAL_OR_FULL_EXECUTOR'],
        ];
    }
}
