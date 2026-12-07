<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/CoursePromotionClaimFingerprint.php');
require_once PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php');

/**
 * UC-014: only server-sourced promotional values can change A_PAGAR.
 * Distinguishes reusable trobades codes from unique promocions.
 * No trusted browser percentage, monetary amount, USED flag or expiry.
 */
final class CourseRegistrationPromotionGuard
{
    /**
     * DEC-UC020C-2026-10-17-02: ACUM=1 with no earlier discount
     * uses the original base and the one-coupon snapshot path.
     * validate() intentionally rejects discount combinations; the distinct
     * validateStackedUnique() handles server-verified temporal ACUM=1 and
     * the dual immutable WEB/SIF commercial proof in PR #1097.
     * ACUM=0 replaces an earlier discount through a type-0, single-coupon
     * checkout, not through this stacked calculation.
     */
    public static function singleCodeAccumulation(mixed $value): int
    {
        if (!in_array($value, [0, 1, '0', '1'], true)) {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_UNAVAILABLE');
        }
        return (int) $value;
    }

    /** @return array{kind:string,net_cents:int,code:string,canonical:string,id:int|null} */
    public static function validate(
        mysqli $db,
        string $uniqueClaim,
        string $meetingClaim,
        int $baseCents,
        string $courseCode,
        string $hours,
        string $edition,
        string $document,
        int $regularDiscountType
    ): array {
        if ($regularDiscountType !== 0 || ($uniqueClaim !== '' && $meetingClaim !== '')) {
            throw new RuntimeException('COURSE_PROMOTION_COMBINATION_NOT_APPROVED');
        }
        $claimed = trim($uniqueClaim !== '' ? $uniqueClaim : $meetingClaim);
        $pieces = explode('|', $claimed);
        $code = trim($pieces[0] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code)) {
            throw new RuntimeException('COURSE_PROMOTION_INVALID_CODE');
        }
        if ($meetingClaim !== '') {
            return self::fromMeeting($db, $code, $baseCents, $courseCode, $edition);
        }
        return self::fromUnique($db, $code, $baseCents, $courseCode, $hours, $edition, $document);
    }

    /**
     * UC-020c/d only: server-owned temporal net + unique ACUM=1 coupon.
     * The existing standalone validate() retains its no-combination policy.
     * No browser value can supply the coupon rule, ACUM or the prior net.
     */
    public static function validateStackedUnique(
        mysqli $db, string $uniqueClaim, string $meetingClaim,
        int $baseCents, int $temporalNetCents,
        string $courseCode, string $hours, string $edition,
        string $document, int $temporalType
    ): array {
        if ($temporalType < 11 || $temporalType > 99
            || $baseCents <= 0 || $temporalNetCents <= 0
            || $temporalNetCents >= $baseCents || $meetingClaim !== ''
            || $uniqueClaim === '') {
            throw new RuntimeException('COURSE_STACKED_COMBINATION_NOT_APPROVED');
        }
        // TYPE15 follows the original WEB selector: it is available only
        // when none of the documentary benefit flags is selected. The
        // authoritative PriceGuard::assertEntitlement() checks those flags
        // before this method; a validated TYPE15 remains a temporal offer.
        // DEC-UC020C-2026-10-17-02 then applies ACUM=1 to its verified net.
        $claimed = trim(explode('|', $uniqueClaim, 2)[0]);
        if (preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $claimed) !== 1) {
            throw new RuntimeException('COURSE_PROMOTION_INVALID_CODE');
        }
        $promotion = self::fromUnique(
            $db, $claimed, $baseCents, $courseCode, $hours, $edition, $document
        );
        if ($promotion['acum'] !== 1) {
            // ACUM=0 intentionally replaces prior discounts; that is a
            // different fiscal/academic decision requiring reconfirmation.
            throw new RuntimeException('COURSE_STACKED_REQUIRES_ACUM_1');
        }
        require_once PrismaWebLayout::path('inc/CoursePromotionSequentialQuote.php');
        $quote = CoursePromotionSequentialQuote::calculate(
            $baseCents, $temporalNetCents, $promotion['coupon_rule']
        );
        if (($quote['acum'] ?? null) !== 1
            || ($quote['source_table'] ?? null) !== 'promocions'
            || ($quote['final_net_cents'] ?? 0) <= 0
            || ($quote['raises_price_against_current'] ?? null) !== false
            || ($quote['replaces_existing_discount'] ?? null) !== false) {
            throw new RuntimeException('COURSE_STACKED_QUOTE_INVALID');
        }
        $promotion['net_cents'] = $quote['final_net_cents'];
        $promotion['temporal_net_cents'] = $temporalNetCents;
        $promotion['stacked_quote'] = $quote;
        $promotion['observation_note'] =
            'Promoció ' . $promotion['code'] . ' acumulada: -'
            . CourseRegistrationPriceGuard::amount($quote['promotion_reduction_cents'])
            . '€';
        // Remove raw interim calculation values: future fiscal consumers
        // use the canonical quote and the locked row fingerprint only.
        unset($promotion['coupon_rule']);
        return $promotion;
    }

    /** @return array{kind:string,net_cents:int,code:string,canonical:string,id:int|null} */
    private static function fromMeeting(
        mysqli $db, string $code, int $baseCents, string $courseCode, string $edition
    ): array {
        self::assertTransactionalTables($db, false);
        $stmt = $db->prepare("SELECT ID, CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI, ESTAT
            FROM trobades WHERE ESTAT = 1 AND SUBSTRING_INDEX(CODI_DESCOMPTE, '|', 1) = ?");
        if (!$stmt) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_READ_FAILED');
        }
        try {
            $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_MEETING_PROMOTION_NOT_UNIQUE');
            }
            $stmt->bind_result($id, $rawCode, $scope, $starts, $state);
            if ($stmt->fetch() !== true) {
                throw new RuntimeException('COURSE_MEETING_PROMOTION_READ_FAILED');
            }
        } finally {
            $stmt->close();
        }
        $codeParts = explode('|', (string) $rawCode);
        if (count($codeParts) !== 2
            || !hash_equals($code, $codeParts[0])
            || !preg_match('/^[1-9][0-9]{0,3}$/D', $codeParts[1])) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_SCOPE_INVALID');
        }
        // The mail formatter and the public meeting preview accept only
        // canonical course/edition strings. Confirm that contract before
        // any IDPAG, recovery SMTP or enrollment claim; do not allow a raw
        // DB scope that would fail only during downstream email rendering.
        $percent = self::assertMeetingCanonicalScope((string) $scope, $courseCode, $edition);
        // Expiration is inclusive through the end of the last Madrid day.
        self::assertMeetingWindow((string) $rawCode, $starts);
        return [
            'kind' => 'MEETING',
            'mode' => 'PERCENT',
            'pct' => $percent,
            'net_cents' => self::percentageNet($baseCents, $percent),
            'code' => $code,
            'canonical' => $code . '|' . $percent . '|' . $edition,
            'id' => (int) $id,
            'meeting_row_fingerprint' => self::meetingRowFingerprint([
                'ID' => $id, 'CODI_DESCOMPTE' => $rawCode,
                'CURS_DESCOMPTE' => $scope, 'DATA_INICI' => $starts, 'ESTAT' => $state,
            ]),
        ];
    }

    /**
     * The personal/mail preview of MEETING uses the same ASCII-safe scope.
     * This is a pure guard for the WEB-owned database row (not browser data).
     * It must run during authoritative pricing, before UC107 allocates IDPAG
     * or sends its existing pre-enrollment recovery mail.
     */
    public static function assertMeetingCanonicalScope(
        string $rawScope, string $expectedCourse, string $expectedEdition
    ): int {
        $parts = explode('|', $rawScope);
        if (count($parts) !== 3
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $parts[0]) !== 1
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $parts[2]) !== 1
            || preg_match('/^(0|[1-9][0-9]{0,2})$/D', $parts[1]) !== 1
            || !hash_equals($expectedCourse, $parts[0])
            || !hash_equals($expectedEdition, $parts[2])) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_SCOPE_INVALID');
        }
        $percent = (int) $parts[1];
        if ($percent < 1 || $percent > 100) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_PERCENT_INVALID');
        }
        return $percent;
    }

    /** @return array{kind:string,net_cents:int,code:string,canonical:string,id:int|null} */
    private static function fromUnique(
        mysqli $db, string $code, int $baseCents, string $courseCode,
        string $hours, string $edition, string $document
    ): array {
        self::assertTransactionalTables($db);
        $stmt = $db->prepare(
            'SELECT ID, CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED, DATAI, DATAF, TIPUS_CALC, PREU, PREU_FIX, ACUM,
                    CASE WHEN DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS VALID_NOW
             FROM promocions WHERE CODI_DESCOMPTE = ?'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_READ_FAILED');
        }
        try {
            $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_UNIQUE_PROMOTION_NOT_UNIQUE');
            }
            $stmt->bind_result($id, $storedCode, $holder, $month, $course, $percentage, $used, $from, $to, $mode, $amount, $fixed, $accum, $validNow);
            if ($stmt->fetch() !== true) {
                throw new RuntimeException('COURSE_UNIQUE_PROMOTION_READ_FAILED');
            }
        } finally {
            $stmt->close();
        }
        // MySQL's utf8mb4_unicode_ci lookup can match a case variation of
        // the code typed by the buyer. Freeze the database's actual, canonical
        // code instead of persisting browser spelling as fiscal provenance.
        // Fail closed if collation equality matched a noncanonical DB value.
        $storedCode = self::canonicalUniqueCode($code, $storedCode);
        if ((string) $used !== '0') {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_UNAVAILABLE');
        }
        // A sole coupon may be either ACUM=0 or ACUM=1: with no
        // previous reduction, both quote the original base. The outer
        // validate() still refuses any combined promotion.
        $singleAccum = self::singleCodeAccumulation($accum);
        // Historical DATAI/DATAF are MySQL TIMESTAMP. Compare their value
        // with the DB session's CURRENT_TIMESTAMP, not a PHP timezone guess.
        if ((int) $validNow !== 1) {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_EXPIRED');
        }
        if (((string) $holder !== '' && strcasecmp(trim((string) $holder), $document) !== 0)
            || (!in_array((string) $month, ['TOTS', $edition], true))
            || (!in_array((string) $course, ['TOTS', $courseCode, $hours], true))) {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_SCOPE_INVALID');
        }
        if (!in_array((string) $mode, ['0', '1', '2'], true)) {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_CALC_INVALID');
        }
        $calc = (int) $mode;
        if ($calc === 0) {
            $pct = (int) $percentage;
            if ($pct < 1 || $pct > 100) {
                throw new RuntimeException('COURSE_UNIQUE_PROMOTION_PERCENT_INVALID');
            }
            $net = self::percentageNet($baseCents, $pct);
            $display = (string) $pct;
        } elseif ($calc === 1) {
            $discount = CourseRegistrationPriceGuard::cents((string) $amount);
            if ($discount <= 0 || $discount > $baseCents) {
                throw new RuntimeException('COURSE_UNIQUE_PROMOTION_AMOUNT_INVALID');
            }
            $net = $baseCents - $discount;
            $display = CourseRegistrationPriceGuard::amount($discount);
        } elseif ($calc === 2) {
            $net = CourseRegistrationPriceGuard::cents((string) $fixed);
            if ($net >= $baseCents) {
                throw new RuntimeException('COURSE_UNIQUE_PROMOTION_FIXED_INVALID');
            }
            $display = CourseRegistrationPriceGuard::amount($net);
        } else {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_CALC_INVALID');
        }
        return [
            'kind' => 'UNIQUE',
            'mode' => $calc === 0 ? 'PERCENT' : ($calc === 1 ? 'AMOUNT' : 'FIXED'),
            'pct' => $calc === 0 ? $pct : null,
            'net_cents' => $net,
            'code' => $storedCode,
            'canonical' => $storedCode . '|' . $display . '|' . $calc,
            'id' => (int) $id,
            'acum' => $singleAccum,
            // Non-PII normalized source, NOT user input. Only the standalone
            // path ignores it; stacked quote computes exact cents from here.
            'coupon_rule' => [
                'ID' => $id, 'CODI_DESCOMPTE' => $storedCode,
                'ACUM' => $accum, 'TIPUS_CALC' => $mode,
                'PERCENTATGE' => $percentage, 'PREU' => (string) $amount,
                'PREU_FIX' => (string) $fixed, 'USED' => $used,
                'VALID_NOW' => $validNow,
            ],
            // Commercial rule proof is computed from DB values, never POST.
            // The claim reloads this exact row under FOR UPDATE before WRITE.
            'row_fingerprint' => CoursePromotionClaimFingerprint::fingerprint([
                'ID' => $id, 'CODI_DESCOMPTE' => $storedCode, 'DNI' => $holder,
                'MES' => $month, 'CURS' => $course, 'PERCENTATGE' => $percentage,
                'USED' => $used, 'DATAI' => $from, 'DATAF' => $to,
                'TIPUS_CALC' => $mode, 'PREU' => $amount,
                'PREU_FIX' => $fixed, 'ACUM' => $accum,
            ]),
        ];
    }

    /**
     * Canonicalize a unique coupon from the matched WEB database row.
     * The lookup collation may accept ASCII case variations; only the stored
     * code is frozen in WEB/SIF, and all other collation aliases fail closed.
     */
    public static function canonicalUniqueCode(string $requested, mixed $stored): string
    {
        if (!is_string($stored)
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $requested) !== 1
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $stored) !== 1
            || strcasecmp($stored, $requested) !== 0) {
            throw new RuntimeException('COURSE_UNIQUE_PROMOTION_CODE_NONCANONICAL');
        }
        return $stored;
    }

    public static function percentageNet(int $baseCents, int $percent): int
    {
        if ($baseCents < 0 || $percent < 0 || $percent > 100) {
            throw new RuntimeException('COURSE_PROMOTION_PERCENT_INVALID');
        }
        // Rounded half up exactly once, no floats.
        $discount = intdiv($baseCents * $percent + 50, 100);
        return $baseCents - $discount;
    }

    /**
     * Proof of the exact, active reusable meeting row. Only metadata in the
     * validated WEB row contributes: neither buyer input nor fiscal output
     * supplies any of these values. Status must be exactly active.
     */
    public static function meetingRowFingerprint(array $row): string
    {
        $values = [];
        foreach (['ID', 'CODI_DESCOMPTE', 'CURS_DESCOMPTE', 'DATA_INICI', 'ESTAT'] as $field) {
            if (!array_key_exists($field, $row)) {
                throw new RuntimeException('COURSE_MEETING_PROMOTION_EVIDENCE_INCOMPLETE');
            }
            $value = $row[$field];
            if ($value === null || !is_scalar($value)) {
                throw new RuntimeException('COURSE_MEETING_PROMOTION_EVIDENCE_INVALID');
            }
            $values[] = (string) $value;
        }
        if (preg_match('/^[0-9]+$/D', $values[0]) !== 1 || (int) $values[0] <= 0 || $values[4] !== '1') {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_EVIDENCE_INVALID');
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    /**
     * Meeting DATA_INICI is a DATETIME in WEB (unlike promotion TIMESTAMP).
     * Preserve the historically documented Madrid-calendar inclusive expiry.
     * $now is injectable ONLY for deterministic, offline pure tests.
     */
    public static function assertMeetingWindow(
        string $rawCode, mixed $starts, ?DateTimeImmutable $now = null
    ): void {
        $codeParts = explode('|', $rawCode);
        if (count($codeParts) !== 2
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $codeParts[0]) !== 1
            || preg_match('/^[1-9][0-9]{0,3}$/D', $codeParts[1]) !== 1) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_SCOPE_INVALID');
        }
        $tz = new DateTimeZone('Europe/Madrid');
        $start = is_string($starts)
            ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $starts, $tz)
            : false;
        if (!$start || $start->format('Y-m-d H:i:s') !== $starts) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_DATE_INVALID');
        }
        $current = $now ?? new DateTimeImmutable('now', $tz);
        $expiry = $start->modify('+' . (int) $codeParts[1] . ' days')->setTime(23, 59, 59);
        if ($start > $current || $expiry < $current) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_EXPIRED');
        }
    }

    /**
     * Only run inside the existing enrollment InnoDB transaction. We must
     * re-read the entire active-code scope, not just ID, to detect a newly
     * duplicated active meeting discount or any change of commercial terms.
     * FOR SHARE allows concurrent legitimate buyers of a reusable code while
     * holding shared next-key locks against edits and duplicate inserts under
     * REPEATABLE READ. On WEB's small unindexed trobades table it scans widely:
     * benchmark in a disposable MySQL 8 schema before enabling the route.
     */
    private static function lockMeetingRow(mysqli $db, array $promotion): void
    {
        $code = $promotion['code'] ?? null;
        $proof = $promotion['meeting_row_fingerprint'] ?? null;
        if (!is_string($code) || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) !== 1
            || !is_string($proof) || preg_match('/^[a-f0-9]{64}$/D', $proof) !== 1) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_PROOF_REQUIRED');
        }
        $stmt = $db->prepare(
            "SELECT ID, CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI, ESTAT
             FROM trobades WHERE ESTAT = 1
               AND SUBSTRING_INDEX(CODI_DESCOMPTE, '|', 1) = ? FOR SHARE"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_LOCK_FAILED');
        }
        try {
            $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_MEETING_PROMOTION_CHANGED_RECONFIRM');
            }
            $stmt->bind_result($id, $raw, $scope, $starts, $state);
            if ($stmt->fetch() !== true) {
                throw new RuntimeException('COURSE_MEETING_PROMOTION_READ_FAILED');
            }
        } finally {
            $stmt->close();
        }
        if (!hash_equals($proof, self::meetingRowFingerprint([
            'ID' => $id, 'CODI_DESCOMPTE' => $raw,
            'CURS_DESCOMPTE' => $scope, 'DATA_INICI' => $starts, 'ESTAT' => $state,
        ]))) {
            throw new RuntimeException('COURSE_MEETING_PROMOTION_CHANGED_RECONFIRM');
        }
        self::assertMeetingWindow((string) $raw, $starts);
    }

    /**
     * MySQL 8 / InnoDB: range locks on a non-unique coupon index require
     * REPEATABLE READ (or stricter SERIALIZABLE) to prevent a phantom row
     * being inserted after the locked uniqueness check.
     */
    public static function assertUniqueClaimIsolation(mixed $isolation): void
    {
        if (!is_string($isolation) || !in_array(strtoupper($isolation),
            ['REPEATABLE-READ', 'SERIALIZABLE'], true)) {
            throw new RuntimeException('COURSE_PROMOTION_REQUIRES_REPEATABLE_READ');
        }
    }

    public static function assertTransactionalTables(mysqli $db, bool $unique = true): void
    {
        $expected = $unique
            ? ['inscripcions', 'promocions', 'course_enrollment_pricing_snapshot', 'preu']
            : ['inscripcions', 'course_enrollment_pricing_snapshot', 'preu', 'trobades'];
        $stmt = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
              ('inscripcions', 'promocions', 'course_enrollment_pricing_snapshot', 'preu', 'trobades')"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_PROMOTION_ENGINE_READ_FAILED');
        }
        try {
            $stmt->execute();
            $stmt->bind_result($name, $engine);
            $tables = [];
            while ($stmt->fetch()) {
                $tables[(string) $name] = strtoupper((string) $engine);
            }
        } finally {
            $stmt->close();
        }
        foreach ($expected as $table) {
            if (!isset($tables[$table]) || $tables[$table] !== 'INNODB') {
                throw new RuntimeException('COURSE_PROMOTION_REQUIRES_INNODB');
            }
        }
        // UNIQUE and MEETING use nonunique coupon strings. Both require
        // InnoDB range locking to exclude duplicate active rows during claim.
        // CODI_DESCOMPTE is historically indexed but NOT UNIQUE. A
        // current-value locking read of a nonunique code must retain
        // InnoDB next-key/gap locks until the enrollment commits.
        // READ COMMITTED disables most gap locking and could permit a
        // concurrent duplicate insert after SELECT ... FOR UPDATE.
        // Verify session default only. MySQL also supports SET TRANSACTION
        // ISOLATION LEVEL for the next transaction without changing this
        // variable; the caller must not override it and must have an
        // explicit active transaction. Never silently reconfigure hosting.
        $isolationQuery = $db->prepare('SELECT @@session.transaction_isolation');
        if (!$isolationQuery) {
            throw new RuntimeException('COURSE_PROMOTION_ISOLATION_READ_FAILED');
        }
        try {
            $isolationQuery->execute();
            $isolationQuery->bind_result($isolation);
            if ($isolationQuery->fetch() !== true) {
                throw new RuntimeException('COURSE_PROMOTION_ISOLATION_READ_FAILED');
            }
        } finally {
            $isolationQuery->close();
        }
        self::assertUniqueClaimIsolation($isolation);
    }


    /**
     * Prevent known broken WEB snapshot schema from reaching UC107 STARTED,
     * IDPAG or pre-enrollment SMTP. This is a zero-row SELECT, never a write:
     * MySQL validates every column expected by insertPriceSnapshot() while
     * reading no personal values. InnoDB is checked separately by the existing
     * assertTransactionalTables() call during price validation.
     */
    public static function assertSnapshotInsertReadiness(mysqli $db): void
    {
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT ID_INSC, IDPAG, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                        DISCOUNT_KIND, DISCOUNT_CODE, DISCOUNT_MODE, DISCOUNT_PCT,
                        PROMOTION_REF_ID FROM course_enrollment_pricing_snapshot LIMIT 0'
            );
            if (!$stmt || !$stmt->execute()) {
                throw new RuntimeException('COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY');
            }
        } catch (Throwable $error) {
            // mysqli in exception mode throws instead of returning false.
            // Normalize a missing table/column to the same operational 503
            // used when the old mysqli return-value API fails.
            throw new RuntimeException('COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY', 0, $error);
        } finally {
            if ($stmt) {
                try {
                    if (!$stmt->close()) {
                        throw new RuntimeException('COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY');
                    }
                } catch (Throwable $cleanupError) {
                    throw new RuntimeException('COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY', 0, $cleanupError);
                }
            }
        }
    }

    /**
     * Pure fail-closed comparison between the enrollment's original server
     * course/edition tariff and the row re-read under an InnoDB shared lock.
     * Numeric MySQL columns may be returned as numeric strings by mysqli.
     */
    public static function assertCourseBindingFields(
        array $promotion, mixed $lockedPriceId, mixed $lockedHours,
        mixed $lockedStatus, string $expectedHours, string $expectedStatus,
        mixed $lockedCourseId, string $expectedCourseId
    ): void {
        $expectedPrice = $promotion['base_price_id'] ?? null;
        if (!is_int($expectedPrice) || $expectedPrice <= 0 || $expectedCourseId === '') {
            throw new RuntimeException('COURSE_PROMOTION_COURSE_PROOF_REQUIRED');
        }
        foreach ([$lockedPriceId, $lockedHours, $lockedStatus] as $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new RuntimeException('COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM');
            }
        }
        if (!is_string($lockedCourseId)
            || !hash_equals($expectedCourseId, $lockedCourseId)
            || (string) $lockedPriceId !== (string) $expectedPrice
            || (string) $lockedHours !== $expectedHours
            || (string) $lockedStatus !== $expectedStatus) {
            throw new RuntimeException('COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM');
        }
    }

    /**
     * Preflight academic row atomicity before assigning IDPAG or sending
     * pre-enrollment SMTP. It is repeated inside the business transaction
     * before FOR SHARE in case an operator changes the schema meanwhile.
     */
    public static function assertCourseTransactionalEngine(mysqli $db): void
    {
        $engineQuery = $db->prepare(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curs'"
        );
        if (!$engineQuery) {
            throw new RuntimeException('COURSE_PROMOTION_COURSE_ENGINE_READ_FAILED');
        }
        try {
            $engineQuery->execute();
            $engineQuery->store_result();
            if ($engineQuery->num_rows !== 1) {
                throw new RuntimeException('COURSE_PROMOTION_COURSE_REQUIRES_INNODB');
            }
            $engineQuery->bind_result($engine);
            if ($engineQuery->fetch() !== true
                || strtoupper((string) $engine) !== 'INNODB') {
                throw new RuntimeException('COURSE_PROMOTION_COURSE_REQUIRES_INNODB');
            }
        } finally {
            $engineQuery->close();
        }
    }

    /**
     * Validate and keep the WEB academic edition -> tariff binding locked
     * until the caller's enrollment transaction commits or rolls back.
     * Revalidating the preu row alone would miss an operator changing ID_PREU
     * on curs between the initial quote and the enrollment.
     */
    public static function assertCourseTariffBinding(
        mysqli $db, array $promotion, string $courseCode, int $year,
        string $edition, string $expectedHours, string $expectedStatus,
        string $expectedCourseId
    ): void {
        if ($courseCode === '' || $year <= 0 || $edition === ''
            || $expectedCourseId === '') {
            throw new RuntimeException('COURSE_PROMOTION_COURSE_CONTEXT_INVALID');
        }
        self::assertCourseTransactionalEngine($db);
        $stmt = $db->prepare(
            'SELECT ID_CURS, ID_PREU, HORES, ESTAT FROM curs
               WHERE CURS = ? AND ANY = ? AND MES = ? FOR SHARE'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_PROMOTION_COURSE_LOCK_FAILED');
        }
        try {
            $stmt->bind_param('sis', $courseCode, $year, $edition);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM');
            }
            $stmt->bind_result($lockedCourseId, $lockedPrice, $lockedHours, $lockedStatus);
            if ($stmt->fetch() !== true) {
                throw new RuntimeException('COURSE_PROMOTION_COURSE_LOCK_FAILED');
            }
        } finally {
            $stmt->close();
        }
        self::assertCourseBindingFields(
            $promotion, $lockedPrice, $lockedHours, $lockedStatus,
            $expectedHours, $expectedStatus, $lockedCourseId, $expectedCourseId
        );
    }

    /**
     * UC-020d: lock the authoritative base tariff before locking the unique
     * promotion. An administrator must not change IMPORT or its effective
     * window between the initial price validation and the enrollment commit.
     *
     * The caller MUST hold an outer WEB InnoDB transaction. This method does
     * not start/commit one; a FOR SHARE lock in autocommit mode is insufficient.
     */
    private static function lockBaseTariff(mysqli $db, array $promotion): void
    {
        $id = $promotion['base_price_id'] ?? null;
        $expectedCents = $promotion['base_price_cents'] ?? null;
        $proof = $promotion['base_price_proof'] ?? null;
        if (!is_int($id) || $id <= 0 || !is_int($expectedCents) || $expectedCents <= 0
            || !is_string($proof) || preg_match('/^[a-f0-9]{64}$/D', $proof) !== 1) {
            throw new RuntimeException('COURSE_BASE_TARIFF_PROOF_REQUIRED');
        }
        $stmt = $db->prepare(
            'SELECT IMPORT, DATAI, DATAF,
                    CASE WHEN DATAI <= CURRENT_TIMESTAMP
                          AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
                         THEN 1 ELSE 0 END AS VALID_NOW
               FROM preu WHERE ID = ? FOR SHARE'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_BASE_TARIFF_LOCK_FAILED');
        }
        try {
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_BASE_PRICE_CHANGED_RECONFIRM');
            }
            $stmt->bind_result($amount, $starts, $ends, $validNow);
            if ($stmt->fetch() !== true) {
                throw new RuntimeException('COURSE_BASE_TARIFF_READ_FAILED');
            }
        } finally {
            $stmt->close();
        }
        if (CourseRegistrationPriceGuard::cents($amount) !== $expectedCents
            || !hash_equals($proof, CourseRegistrationPriceGuard::baseTariffProof(
                $id, $amount, $starts, $ends
            ))) {
            throw new RuntimeException('COURSE_BASE_PRICE_CHANGED_RECONFIRM');
        }
        if ((int) $validNow !== 1) {
            throw new RuntimeException('COURSE_BASE_PRICE_EXPIRED_RECONFIRM');
        }
    }

    /**
     * Verify exact money and provenance before touching MySQL. A frozen
     * snapshot must use the very same base and net as the WEB validator,
     * never a second caller-provided base with the same discounted net.
     * @return array{0:int,1:int} [base cents, net cents]
     */
    public static function validatedSnapshotAmounts(
        array $promotion, int $idInsc, int $idpag,
        string $baseAmount, string $netAmount
    ): array {
        $base = CourseRegistrationPriceGuard::cents($baseAmount);
        $net = CourseRegistrationPriceGuard::cents($netAmount);
        $expectedBase = $promotion['base_price_cents'] ?? null;
        $expectedNet = $promotion['net_cents'] ?? null;
        if ($idInsc <= 0 || $idpag <= 0 || $base <= $net
            || !is_int($expectedBase) || $base !== $expectedBase
            || !is_int($expectedNet) || $net !== $expectedNet
            || !in_array($promotion['kind'] ?? '', ['UNIQUE', 'MEETING'], true)) {
            throw new RuntimeException('COURSE_PRICING_SNAPSHOT_INVALID');
        }
        return [$base, $net];
    }

    /**
     * Freeze WEB tariff and discount origin in the SAME transaction as the
     * enrollment and the optional unique-code claim. SIF must read this
     * snapshot by ID_INSC and verify matching IDPAG/A_PAGAR before issuance.
     */
    public static function insertPriceSnapshot(
        mysqli $db, array $promotion, int $idInsc, int $idpag,
        string $baseAmount, string $netAmount
    ): void {
        // Reject inconsistent amounts without any database side effect.
        [$base, $net] = self::validatedSnapshotAmounts(
            $promotion, $idInsc, $idpag, $baseAmount, $netAmount
        );
        self::assertTransactionalTables($db, ($promotion['kind'] ?? null) === 'UNIQUE');
        // Also applies to reusable MEETING codes, which have no claimUnique().
        self::lockBaseTariff($db, $promotion);
        if (($promotion['kind'] ?? '') === 'MEETING') {
            self::lockMeetingRow($db, $promotion);
        }
        $discount = CourseRegistrationPriceGuard::amount($base - $net);
        $kind = (string) $promotion['kind'];
        $code = (string) $promotion['code'];
        $mode = (string) $promotion['mode'];
        $pct = $promotion['pct'] ?? null;
        $promoId = $promotion['id'] ?? null;
        $stmt = $db->prepare(
            'INSERT INTO course_enrollment_pricing_snapshot
             (ID_INSC, IDPAG, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
              DISCOUNT_KIND, DISCOUNT_CODE, DISCOUNT_MODE, DISCOUNT_PCT, PROMOTION_REF_ID)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_PRICING_SNAPSHOT_PREPARE_FAILED');
        }
        try {
            $stmt->bind_param('iissssssii', $idInsc, $idpag, $baseAmount, $discount,
                $netAmount, $kind, $code, $mode, $pct, $promoId);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('COURSE_PRICING_SNAPSHOT_INSERT_FAILED');
            }
        } finally {
            $stmt->close();
        }
    }

    /**
     * Must run in the already-open WEB InnoDB enrollment transaction.
     * SELECT FOR UPDATE is the serialization point: no edited holder, scope,
     * mode or amount can slip in between validation and the irreversible
     * USED=1 claim. The caller commits the enrollment+snapshot together.
     *
     * This does not release codes on payment failure, nor prove SIF payment.
     */
    public static function claimUnique(mysqli $db, array $promotion): void
    {
        if (($promotion['kind'] ?? '') !== 'UNIQUE') {
            return;
        }
        self::assertTransactionalTables($db);
        $id = (int) ($promotion['id'] ?? 0);
        $code = (string) ($promotion['code'] ?? '');
        $proof = $promotion['row_fingerprint'] ?? null;
        $expectedAcum = $promotion['acum'] ?? null;
        if ($id <= 0 || $code === '' || !is_string($proof)
            || preg_match('/^[a-f0-9]{64}$/D', $proof) !== 1
            || !is_int($expectedAcum) || !in_array($expectedAcum, [0, 1], true)) {
            throw new RuntimeException('COURSE_PROMOTION_CLAIM_INVALID');
        }

        // First lock/revalidate the base tariff. An updated course price
        // must not be combined with an old, otherwise valid coupon claim.
        self::lockBaseTariff($db, $promotion);

        // Do not lock only by ID: the same coupon string must still identify
        // exactly one row at claim time. Requires an active outer transaction.
        $locked = $db->prepare(
            'SELECT ID, CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED,
                    DATAI, DATAF, TIPUS_CALC, PREU, PREU_FIX, ACUM,
                    CASE WHEN DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS VALID_NOW
               FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE'
        );
        if (!$locked) {
            throw new RuntimeException('COURSE_PROMOTION_CLAIM_LOCK_FAILED');
        }
        try {
            $locked->bind_param('s', $code);
            $locked->execute();
            $locked->store_result();
            if ($locked->num_rows !== 1) {
                throw new RuntimeException('COURSE_PROMOTION_CHANGED_RECONFIRM');
            }
            $locked->bind_result(
                $lockedId, $storedCode, $holder, $month, $course, $percentage,
                $used, $from, $to, $mode, $amount, $fixed, $accum, $validAtClaim
            );
            if ($locked->fetch() !== true) {
                throw new RuntimeException('COURSE_PROMOTION_CLAIM_READ_FAILED');
            }
        } finally {
            $locked->close();
        }

        if ((int) $used !== 0) {
            throw new RuntimeException('COURSE_PROMOTION_ALREADY_CLAIMED');
        }
        // Recheck the exact server-read ACUM value, not a caller or browser
        // hint. The full row fingerprint also covers ACUM.
        if ((string) $accum !== (string) $expectedAcum) {
            throw new RuntimeException('COURSE_PROMOTION_CHANGED_RECONFIRM');
        }
        // The claim must use the exact, server-read spelling of the same
        // coupon, not merely an alias matched by a CI/PAD SPACE collation.
        if (!is_string($storedCode) || !hash_equals($storedCode, $code)) {
            throw new RuntimeException('COURSE_PROMOTION_CHANGED_RECONFIRM');
        }
        $latest = [
            'ID' => $lockedId, 'CODI_DESCOMPTE' => $storedCode,
            'DNI' => $holder, 'MES' => $month, 'CURS' => $course,
            'PERCENTATGE' => $percentage, 'USED' => $used,
            'DATAI' => $from, 'DATAF' => $to, 'TIPUS_CALC' => $mode,
            'PREU' => $amount, 'PREU_FIX' => $fixed, 'ACUM' => $accum,
        ];
        if (!CoursePromotionClaimFingerprint::matches($proof, $latest)) {
            throw new RuntimeException('COURSE_PROMOTION_CHANGED_RECONFIRM');
        }
        if (isset($promotion['stacked_quote'])) {
            $quote = $promotion['stacked_quote'];
            $originalBase = $promotion['base_price_cents'] ?? null;
            $temporalNet = $promotion['temporal_net_cents'] ?? null;
            if (!is_array($quote) || !is_int($originalBase)
                || !is_int($temporalNet) || $originalBase <= $temporalNet
                || $temporalNet <= 0 || $expectedAcum !== 1) {
                throw new RuntimeException('COURSE_STACKED_CLAIM_PROOF_INVALID');
            }
            require_once PrismaWebLayout::path('inc/CoursePromotionSequentialQuote.php');
            $lockedQuote = CoursePromotionSequentialQuote::calculate(
                $originalBase, $temporalNet,
                $latest + ['VALID_NOW' => $validAtClaim]
            );
            if (!is_string($quote['quote_fingerprint'] ?? null)
                || !hash_equals($quote['quote_fingerprint'], $lockedQuote['quote_fingerprint'])
                || ($lockedQuote['final_net_cents'] ?? null) !== ($promotion['net_cents'] ?? null)) {
                throw new RuntimeException('COURSE_STACKED_CHANGED_RECONFIRM');
            }
        }

        // The same database clock is authoritative for TIMESTAMP validity
        // on both reads and the final conditional UPDATE. Never reinterpret
        // DB-session TIMESTAMP text as a Europe/Madrid DATETIME in PHP.
        if ((int) $validAtClaim !== 1) {
            throw new RuntimeException('COURSE_PROMOTION_EXPIRED_RECONFIRM');
        }
        $stmt = $db->prepare(
            'UPDATE promocions SET USED = 1
               WHERE ID = ? AND CODI_DESCOMPTE = ? AND USED = 0 AND ACUM = ?
                 AND DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_PROMOTION_CLAIM_PREPARE_FAILED');
        }
        try {
            $stmt->bind_param('isi', $id, $code, $expectedAcum);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('COURSE_PROMOTION_ALREADY_CLAIMED');
            }
        } finally {
            $stmt->close();
        }
    }
}
