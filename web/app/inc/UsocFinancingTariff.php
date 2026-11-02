<?php
declare(strict_types=1);

/** WEB tariff and immutable enrollment quote; no invoice, payment or approval of affiliation. */
final class UsocFinancingTariff
{
    public static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/^(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m)) {
            throw new RuntimeException('USOC_TARIFF_INVALID_MONEY');
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public static function amount(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function split(mixed $base, mixed $net, mixed $student): array
    {
        $base = self::cents($base);
        $net = self::cents($net);
        $student = self::cents($student);
        if ($student !== 1000 || $net <= $student || $base <= $net) {
            throw new RuntimeException('USOC_TARIFF_INVALID_SPLIT');
        }
        return [
            'base_amount' => self::amount($base),
            'discount_amount' => self::amount($base - $net),
            'contract_amount' => self::amount($net),
            'student_amount' => self::amount($student),
            'entity_amount' => self::amount($net - $student),
        ];
    }

    /** Exact course edition only. Multiple active rows always fail, no precedence guessing. */
    public static function load(object $db, int $priceId, int $year, string $month, string $course, mixed $student): array
    {
        if ($priceId <= 0 || $year < 2000 || $month === '' || $course === '') {
            throw new RuntimeException('USOC_TARIFF_INVALID_CONTEXT');
        }
        $sql = "SELECT p.IMPORT, d.PREU, d.ID, d.USOC_CONTRACT_REF,
                d.USOC_APPROVAL_REF, d.USOC_APPROVED_BY, UNIX_TIMESTAMP(d.DATAI), UNIX_TIMESTAMP(d.DATAF)
            FROM descomptes d INNER JOIN preu p ON p.ID = d.ID_PREU
            WHERE d.ID_PREU = ? AND d.TIPUS = 0
              AND d.USOC_PAYMENT_MODEL = 'ENTITY_FINANCING'
              AND d.USOC_COURSE_YEAR = ? AND d.MES = ? AND d.CURS = ?
              AND d.DATAI <= CURRENT_TIMESTAMP AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP)
              AND p.DATAI <= CURRENT_TIMESTAMP AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
            LIMIT 2";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('USOC_TARIFF_SCHEMA_UNAVAILABLE');
        }
        try {
            $stmt->bind_param('iiss', $priceId, $year, $month, $course);
            if (!$stmt->execute()) {
                throw new RuntimeException('USOC_TARIFF_READ_FAILED');
            }
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('USOC_TARIFF_MISSING_OR_AMBIGUOUS');
            }
            $stmt->bind_result($base, $net, $discountId, $contract, $approval, $actor, $from, $until);
            if (!$stmt->fetch()) {
                throw new RuntimeException('USOC_TARIFF_READ_FAILED');
            }
        } finally {
            $stmt->close();
        }
        foreach ([$contract, $approval, $actor] as $value) {
            if (!is_string($value) || trim($value) === '') {
                throw new RuntimeException('USOC_TARIFF_APPROVAL_MISSING');
            }
        }
        return self::split($base, $net, $student) + [
            'price_id' => $priceId, 'course_year' => $year,
            'course_month' => $month, 'course_code' => $course,
            'contract_ref' => trim($contract),
            // Preserve which descomptes record supplied the frozen price.
            'approval_ref' => self::approvalRef((string) $approval, (int) $discountId),
            'approved_by' => trim($actor), 'approved_at' => gmdate('Y-m-d H:i:s', (int) $from),
            'valid_until' => $until === null ? null : gmdate('Y-m-d H:i:s', (int) $until),
        ];
    }

    public static function approvalRef(string $approval, int $discountId): string
    {
        $value = 'descomptes:' . $discountId . '|' . trim($approval);
        if ($discountId <= 0 || strlen($value) > 180) {
            throw new RuntimeException('USOC_TARIFF_APPROVAL_INVALID');
        }
        return $value;
    }

    public static function assertTransactional(object $db): void
    {
        $stmt = $db->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME IN ('inscripcions', 'usoc_enrollment_contract_quote')");
        if (!$stmt || !$stmt->execute()) {
            throw new RuntimeException('USOC_QUOTE_ENGINE_UNAVAILABLE');
        }
        try {
            $stmt->bind_result($name, $engine);
            $found = [];
            while ($stmt->fetch()) {
                $found[$name] = strtoupper((string) $engine);
            }
            if (($found['inscripcions'] ?? '') !== 'INNODB'
                || ($found['usoc_enrollment_contract_quote'] ?? '') !== 'INNODB') {
                throw new RuntimeException('USOC_QUOTE_REQUIRES_INNODB');
            }
        } finally {
            $stmt->close();
        }
    }

    /** Caller owns the same transaction as INSERT inscripcions. Never UPDATE a quote. */
    public static function freeze(object $db, int $idInsc, int $idpag, array $quote): void
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw new RuntimeException('USOC_QUOTE_INVALID_IDENTITY');
        }
        $stmt = $db->prepare('INSERT INTO usoc_enrollment_contract_quote
            (ID_INSC, IDPAG, ID_PREU, COURSE_YEAR, COURSE_MONTH, COURSE_CODE,
             CONTRACT_REF, APPROVAL_REF, APPROVED_BY, APPROVED_AT, VALID_UNTIL,
             BASE_AMOUNT, DISCOUNT_AMOUNT, CONTRACT_AMOUNT, STUDENT_AMOUNT, ENTITY_AMOUNT)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        if (!$stmt) {
            throw new RuntimeException('USOC_QUOTE_SCHEMA_UNAVAILABLE');
        }
        try {
            $stmt->bind_param('iiiissssssssssss', $idInsc, $idpag, $quote['price_id'],
                $quote['course_year'], $quote['course_month'], $quote['course_code'],
                $quote['contract_ref'], $quote['approval_ref'], $quote['approved_by'],
                $quote['approved_at'], $quote['valid_until'], $quote['base_amount'],
                $quote['discount_amount'], $quote['contract_amount'],
                $quote['student_amount'], $quote['entity_amount']);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('USOC_QUOTE_WRITE_FAILED');
            }
        } finally {
            $stmt->close();
        }
    }
}
