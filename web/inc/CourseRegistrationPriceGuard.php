<?php
declare(strict_types=1);

/**
 * UC-014 / UC-020: validate the ordinary course enrollment price against WEB
 * tables before IDPAG is reserved, any recovery SMTP is sent or any INSERT.
 * The browser amount is a stale-price detector, never the price authority.
 */
final class CourseRegistrationPriceGuard
{
    public static function cents(mixed $amount): int
    {
        if (!is_string($amount) && !is_int($amount)) {
            throw new RuntimeException('COURSE_PRICE_INVALID_MONEY');
        }
        $amount = trim((string) $amount);
        if (!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D', $amount, $m)) {
            throw new RuntimeException('COURSE_PRICE_INVALID_MONEY');
        }
        return ((int) $m[1] * 100) + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    public static function amount(int $cents): string
    {
        if ($cents < 0) {
            throw new RuntimeException('COURSE_PRICE_NEGATIVE');
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** True only for a proven denial, never for an unavailable verification. */
    public static function allowsPrismaStudentFallback(int $requestedType, string $reason): bool
    {
        return ($requestedType === 2 && $reason === 'COURSE_CARNET_JOVE_NOT_ELIGIBLE')
            || ($requestedType === 3 && $reason === 'COURSE_DISCOUNT_NOT_ELIGIBLE');
    }

    /**
     * Opaque proof of the WEB base tariff read by the authoritative price
     * validator. It is compared again under FOR SHARE before any coupon claim.
     * Use canonical cents so MySQL INT/DECIMAL/string fetches agree.
     */
    public static function baseTariffProof(int $priceId, mixed $rawAmount, mixed $starts, mixed $ends): string
    {
        if ($priceId <= 0 || !is_string($starts) || $starts === ''
            || ($ends !== null && !is_string($ends))) {
            throw new RuntimeException('COURSE_BASE_TARIFF_PROOF_INVALID');
        }
        return hash('sha256', json_encode([
            $priceId,
            self::cents($rawAmount),
            $starts,
            $ends,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The personal and meeting coupon fields must be scalar POST strings.
     * An array would otherwise be coerced to the literal code "Array".
     * No monetary value or entitlement is accepted from the browser.
     * @return array{0:string,1:string}
     */
    public static function promotionClaims(array $posted): array
    {
        $unique = $posted['promocioAplicada'] ?? '';
        $meeting = $posted['promocioATrobadaplicada'] ?? '';
        if (!is_string($unique) || !is_string($meeting)) {
            throw new RuntimeException('COURSE_PROMOTION_INPUT_INVALID');
        }
        return [trim($unique), trim($meeting)];
    }

    /**
     * Persist a correct, server-derived human-readable explanation of the
     * UNIQUE coupon. The third pipe-delimited component of the canonical
     * coupon is its CALCULATION MODE (0/1/2), never an amount in euros.
     * This text is informational; the immutable pricing snapshot remains the
     * source of fiscal truth.
     */
    public static function uniquePromotionNote(
        array $promotion, string $baseAmount, string $netAmount
    ): string {
        $code = $promotion['code'] ?? null;
        $mode = $promotion['mode'] ?? null;
        $expectedNet = $promotion['net_cents'] ?? null;
        if (($promotion['kind'] ?? null) !== 'UNIQUE'
            || !is_string($code)
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) !== 1
            || !is_int($expectedNet)) {
            throw new RuntimeException('COURSE_PROMOTION_NOTE_INVALID');
        }

        $base = self::cents($baseAmount);
        $net = self::cents($netAmount);
        if ($base <= 0 || $net < 0 || $net >= $base || $net !== $expectedNet) {
            throw new RuntimeException('COURSE_PROMOTION_NOTE_INVALID');
        }
        $quote = $promotion['stacked_quote'] ?? null;
        $basis = $base;
        if ($quote !== null) {
            if (!is_array($quote) || ($quote['acum'] ?? null) !== 1
                || ($quote['original_base_cents'] ?? null) !== $base
                || ($quote['final_net_cents'] ?? null) !== $net
                || !is_int($quote['promotion_basis_cents'] ?? null)
                || ($quote['promotion_reduction_cents'] ?? 0) <= 0) {
                throw new RuntimeException('COURSE_PROMOTION_NOTE_INVALID');
            }
            $basis = $quote['promotion_basis_cents'];
        }
        if ($mode === 'PERCENT') {
            $pct = $promotion['pct'] ?? null;
            if (!is_int($pct) || $pct < 1 || $pct > 100
                || $net !== $basis - intdiv($basis * $pct + 50, 100)) {
                throw new RuntimeException('COURSE_PROMOTION_NOTE_INVALID');
            }
            return 'Promoció ' . $code . ' del ' . $pct . '%';
        }
        if ($mode === 'AMOUNT') {
            return 'Promoció ' . $code . ' de ' . self::amount($basis - $net) . '€';
        }
        if ($mode === 'FIXED') {
            return 'Promoció ' . $code . ' amb preu final de ' . self::amount($net) . '€';
        }
        throw new RuntimeException('COURSE_PROMOTION_NOTE_INVALID');
    }

    /**
     * UC-020d safety boundary: the ordinary PAY/Redsys course intent cannot
     * collect EUR 0.00. Until an approved no-charge enrollment/entitlement
     * workflow exists, refuse the coupon BEFORE UC107 STARTED, IDPAG,
     * recovery SMTP, claim, enrollment or the WEB fiscal snapshot.
     * This does not redefine the discount, issue a zero invoice, or decide
     * whether a legitimate 100% promotional right may be honored separately.
     */
    public static function assertPayablePromotionalEnrollment(array $promotion): void
    {
        $base = $promotion['base_price_cents'] ?? null;
        $net = $promotion['net_cents'] ?? null;
        if (!in_array($promotion['kind'] ?? null, ['UNIQUE', 'MEETING'], true)
            || !is_int($base) || $base <= 0
            || !is_int($net) || $net < 0 || $net > $base) {
            throw new RuntimeException('COURSE_PROMOTION_NET_PROOF_INVALID');
        }
        if ($net === 0) {
            throw new RuntimeException('COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED');
        }
        // On a very small base tariff, a percentage can round to a zero-cent
        // reduction. The immutable snapshot forbids BASE <= NET, so refuse
        // before reserving IDPAG or sending unrollbackable recovery email.
        if ($net === $base) {
            throw new RuntimeException('COURSE_PROMOTION_NO_EFFECTIVE_DISCOUNT');
        }
    }

    /** @return array{base:string,net:string,discount_type:int} */
    public static function validate(
        mysqli $db,
        int $idPrice,
        string $courseCode,
        string $courseHours,
        string $edition,
        string $document,
        string $courseType,
        array $posted
    ): array {
        // No amount supplied by the browser is allowed to become a fiscal credit.
        $credit = (string) ($posted['aplicarSaldo'] ?? '0');
        $creditId = trim((string) ($posted['saldoSeleccionat'] ?? ''));
        $creditAmount = trim((string) ($posted['importSaldoSollicitat'] ?? ''));
        if ($credit !== '0' || $creditId !== '' || $creditAmount !== '') {
            throw new RuntimeException('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE');
        }
        if ($idPrice <= 0 || $courseCode === '' || $edition === '') {
            throw new RuntimeException('COURSE_PRICE_CONTEXT_INVALID');
        }

        $stmt = null;
        try {
            $stmt = $db->prepare('SELECT IMPORT, DATAI, DATAF FROM preu WHERE ID = ? AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)');
            if ($stmt === false || !$stmt->bind_param('i', $idPrice)
                || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('COURSE_BASE_PRICE_QUERY_FAILED', 503);
            }
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_BASE_PRICE_NOT_UNIQUE');
            }
            if (!$stmt->bind_result($baseValue, $baseStarts, $baseEnds) || !$stmt->fetch()) {
                throw new RuntimeException('COURSE_BASE_PRICE_QUERY_FAILED', 503);
            }
        } catch (mysqli_sql_exception $sqlError) {
            throw new RuntimeException('COURSE_BASE_PRICE_QUERY_FAILED', 503, $sqlError);
        } finally {
            if ($stmt instanceof mysqli_stmt) {
                $stmt->close();
            }
        }
        $baseCents = self::cents((string) $baseValue);
        if ($baseCents <= 0) {
            throw new RuntimeException('COURSE_BASE_PRICE_INVALID');
        }

        $discountTypeRaw = $posted['tipusDescompte'] ?? null;
        if ((!is_string($discountTypeRaw) && !is_int($discountTypeRaw))
            || !preg_match('/^(0|[1-9][0-9]{0,2})$/D', (string) $discountTypeRaw)) {
            throw new RuntimeException('COURSE_DISCOUNT_TYPE_INVALID');
        }
        $type = (int) $discountTypeRaw;
        $netCents = $courseType === 'S' ? 0 : $baseCents;
        if ($courseType === 'S' && $type !== 0) {
            throw new RuntimeException('COURSE_SUBSIDIZED_DISCOUNT_INVALID');
        }

        if ($courseType !== 'S' && $type !== 0) {
            if (!in_array($type, [1, 2, 3, 4, 5, 6, 7, 8, 15], true)
                && ($type < 11 || $type > 99)) {
                throw new RuntimeException('COURSE_DISCOUNT_UNSUPPORTED');
            }
            try {
                self::assertEntitlement($db, $type, $courseCode, $document, $posted);
            } catch (RuntimeException $eligibilityError) {
                // A definitive denial is not a technical failure or a pending
                // documentary verification. Try Alumne PrisMa before ordinary.
                // The final price must still match the browser's displayed
                // price, or COURSE_PRICE_CHANGED_RECONFIRM prevents INSERT.
                $denied = $eligibilityError->getMessage();
                if (self::allowsPrismaStudentFallback($type, $denied)) {
                    try {
                        self::assertEntitlement($db, 1, $courseCode, $document, $posted);
                        $type = 1;
                    } catch (RuntimeException $apError) {
                        if ($apError->getMessage() !== 'COURSE_DISCOUNT_NOT_ELIGIBLE') {
                            throw $apError;
                        }
                        $type = 0;
                    }
                } else {
                    throw $eligibilityError;
                }
            }
            if ($type === 0) {
                $netCents = $baseCents;
            } else {
                $stmt = null;
                try {
                    $stmt = $db->prepare("SELECT PREU FROM descomptes
                        WHERE ID_PREU = ? AND TIPUS = ?
                        AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
                        AND (CURS = 'TOTS' OR CURS = ? OR CURS = ?)
                        AND (MES = 'TOTS' OR MES = ?)");
                    if ($stmt === false
                        || !$stmt->bind_param('iisss', $idPrice, $type, $courseCode, $courseHours, $edition)
                        || !$stmt->execute() || !$stmt->store_result()) {
                        throw new RuntimeException('COURSE_DISCOUNT_QUERY_FAILED', 503);
                    }
                    if ($stmt->num_rows !== 1) {
                        throw new RuntimeException('COURSE_DISCOUNT_NOT_UNIQUE');
                    }
                    if (!$stmt->bind_result($discountValue) || !$stmt->fetch()) {
                        throw new RuntimeException('COURSE_DISCOUNT_QUERY_FAILED', 503);
                    }
                } catch (mysqli_sql_exception $sqlError) {
                    throw new RuntimeException('COURSE_DISCOUNT_QUERY_FAILED', 503, $sqlError);
                } finally {
                    if ($stmt instanceof mysqli_stmt) {
                        $stmt->close();
                    }
                }
                $netCents = self::cents((string) $discountValue);
                if ($netCents > $baseCents
                    || ($type === 1 && ($netCents <= 0 || $netCents >= $baseCents))) {
                    // Legacy AP already required a strictly positive tariff
                    // strictly below base; do not relax it in the new guard.
                    throw new RuntimeException('COURSE_DISCOUNT_PRICE_INVALID');
                }
            }
        }

        // A definitive denial can resolve to AP or ordinary, but a changed
        // discount TYPE also needs explicit browser reconfirmation, even when
        // the resulting amount happens to be the same. No silent relabeling.
        if ($type !== (int) $discountTypeRaw) {
            throw new RuntimeException('COURSE_DISCOUNT_CHANGED_RECONFIRM');
        }

        // Ordinary personal/meeting coupons use the original base. A UNIQUE
        // ACUM=1 coupon may instead follow a verified temporal offer, with a
        // separate immutable two-component fiscal proof (owner UC020c).
        // No browser amount, ACUM value, rule ID or fiscal data is trusted.
        $promotion = null;
        $temporalProof = null;
        [$uniqueClaim, $meetingClaim] = self::promotionClaims($posted);
        if ($type >= 11 && $type <= 99) {
            if (getenv('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED') !== '1'
                || getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1') {
                throw new RuntimeException('COURSE_TEMPORAL_BRIDGE_UNAVAILABLE');
            }
            if ($type === 15 && $uniqueClaim !== '') {
                throw new RuntimeException('COURSE_TEMPORAL_TYPE15_PRECEDENCE_UNRESOLVED');
            }
            if ($meetingClaim !== '') {
                throw new RuntimeException('COURSE_PROMOTION_COMBINATION_NOT_APPROVED');
            }
            require_once __DIR__ . '/CourseTemporalPromotionEnrollment.php';
            if ($uniqueClaim !== '') {
                if (getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1') {
                    throw new RuntimeException('COURSE_STACKED_CHECKOUT_DISABLED');
                }
                require_once __DIR__ . '/CourseTemporalStackedCheckoutPlan.php';
                CourseTemporalStackedCheckoutPlan::assertReadyBeforeSideEffects($db);
            } else {
                CourseTemporalPromotionEnrollment::assertAvailable($db);
            }
            $temporalProof = CourseTemporalPromotionEnrollment::selectedProof(
                $db, $idPrice, $courseCode, $courseHours, $edition,
                $type, self::amount($baseCents), self::amount($netCents)
            );
        }
        if ($uniqueClaim !== '' || $meetingClaim !== '') {
            if ($courseType === 'S') {
                throw new RuntimeException('COURSE_SUBSIDIZED_PROMOTION_INVALID');
            }
            require_once __DIR__ . '/CourseRegistrationPromotionGuard.php';
            $promotion = CourseRegistrationPromotionGuard::validate(
                $db, $uniqueClaim, $meetingClaim, $baseCents,
                $courseCode, $courseHours, $edition, $document, $type,
                $temporalProof
            );
            // Provenance is issued here, from WEB database values only.
            $promotion['base_price_id'] = $idPrice;
            $promotion['base_price_cents'] = $baseCents;
            $promotion['base_price_proof'] = self::baseTariffProof(
                $idPrice, $baseValue, $baseStarts, $baseEnds
            );
            $netCents = $promotion['net_cents'];
            // A zero-euro coupon has no qualified ordinary Redsys/academic
            // completion route. Fail before UC107 claims, IDPAG or SMTP.
            self::assertPayablePromotionalEnrollment($promotion);
            // The later FOR SHARE protects row contents under the enrollment
            // transaction; preflight the engine here to avoid recovery SMTP
            // being sent for a knowingly nontransactional academic table.
            CourseRegistrationPromotionGuard::assertCourseTransactionalEngine($db);
            // Fail before the UC107 journal, IDPAG and recovery SMTP if the
            // additive snapshot table has drifted or is not yet migrated.
            CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($db);
            // Freeze the human-readable explanation during the same
            // authoritative validation, before reserving IDPAG or SMTP.
            // It is not a fiscal source: the monetary snapshot is.
            if (($promotion['kind'] ?? null) === 'UNIQUE') {
                $promotion['observation_note'] = self::uniquePromotionNote(
                    $promotion, self::amount($baseCents), self::amount($netCents)
                );
            }
        }

        // Compare the amount displayed by the browser with the frozen WEB
        // contract. A changed price requires a new explicit user confirmation.
        if (self::cents($posted['preuCar'] ?? null) !== $baseCents
            || self::cents($posted['preuDescompte'] ?? null) !== $netCents) {
            throw new RuntimeException('COURSE_PRICE_CHANGED_RECONFIRM');
        }

        return [
            'base' => self::amount($baseCents),
            'net' => self::amount($netCents),
            'discount_type' => $type,
            'promotion' => $promotion,
            'temporal_proof' => $temporalProof,
        ];
    }

    private static function assertEntitlement(
        mysqli $db,
        int $type,
        string $courseCode,
        string $document,
        array $posted
    ): void {
        $flags = [
            2 => 'checkCarnet', 4 => 'checkUSOC',
            5 => 'checkDiscapacitat', 6 => 'checkFamNum',
            7 => 'checkFamMono', 8 => 'checkVictViolencia',
        ];
        if (isset($flags[$type]) && (string) ($posted[$flags[$type]] ?? '0') !== '1') {
            throw new RuntimeException('COURSE_DISCOUNT_OPTION_NOT_SELECTED');
        }
        if ($type === 15) {
            foreach (['checkUSOC', 'checkDiscapacitat', 'checkFamNum', 'checkFamMono', 'checkVictViolencia'] as $flag) {
                if ((string) ($posted[$flag] ?? '0') === '1') {
                    throw new RuntimeException('COURSE_DISCOUNT_COMBINATION_INVALID');
                }
            }
        }
        if ($type === 1 || $type === 3) {
            if ($document === '') {
                throw new RuntimeException('COURSE_DISCOUNT_DOCUMENT_REQUIRED');
            }
            if ($type === 1) {
                $sql = "SELECT ID FROM inscripcions WHERE DNI = ?
                    AND ((A_PAGAR > 0 AND PAGAMENT > 0)
                    OR (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%') OR GENERAT = 1)
                    AND UPPER(`INSC CURS`) != 'D'
                    AND UPPER(`INSC CURS`) != 'M' LIMIT 1";
            } else {
                $sql = "SELECT ID FROM inscripcions WHERE CURS LIKE ? AND DNI = ?
                    AND ((A_PAGAR > 0 AND PAGAMENT > 0)
                    OR (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%'))
                    AND UPPER(`INSC CURS`) != 'D' LIMIT 1";
            }
            $stmt = null;
            try {
                $stmt = $db->prepare($sql);
                if ($stmt === false) {
                    throw new RuntimeException('COURSE_DISCOUNT_HISTORY_QUERY_FAILED', 503);
                }
                if ($type === 1) {
                    $bound = $stmt->bind_param('s', $document);
                } else {
                    $pattern = $courseCode . '%0%';
                    $bound = $stmt->bind_param('ss', $pattern, $document);
                }
                if (!$bound || !$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('COURSE_DISCOUNT_HISTORY_QUERY_FAILED', 503);
                }
                if ($stmt->num_rows < 1) {
                    throw new RuntimeException('COURSE_DISCOUNT_NOT_ELIGIBLE');
                }
            } catch (mysqli_sql_exception $sqlError) {
                throw new RuntimeException('COURSE_DISCOUNT_HISTORY_QUERY_FAILED', 503, $sqlError);
            } finally {
                if ($stmt instanceof mysqli_stmt) {
                    $stmt->close();
                }
            }
        }
        if ($type === 2) {
            // The optional Carnet Jove SOAP check is required before granting
            // its lower price. No unchecked screenshot or browser flag suffices.
            if (!filter_var(getenv('WEB_CARNET_JOVE_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
                throw new RuntimeException('COURSE_CARNET_JOVE_NOT_VERIFIED');
            }
            $url = trim((string) getenv('WEB_CARNET_JOVE_WSDL'));
            $user = trim((string) getenv('WEB_CARNET_JOVE_USER'));
            $password = getenv('WEB_CARNET_JOVE_PASSWORD');
            if (!class_exists('SoapClient') || !str_starts_with($url, 'https://')
                || $user === '' || !is_string($password) || $password === '') {
                throw new RuntimeException('COURSE_CARNET_JOVE_NOT_CONFIGURED');
            }
            $client = new SoapClient($url, ['exceptions' => true, 'connection_timeout' => 10, 'cache_wsdl' => WSDL_CACHE_NONE]);
            $response = $client->__soapCall('usuariExistent', [[
                'login' => $user, 'password' => $password, 'numeroDocument' => $document,
            ]]);
            $found = is_object($response) ? ($response->return ?? null)
                : (is_array($response) ? ($response['return'] ?? null) : null);
            if (!in_array($found, [true, false, 'true', 'false'], true)) {
                throw new RuntimeException('COURSE_CARNET_JOVE_RESPONSE_INVALID');
            }
            if ($found === false || $found === 'false') {
                throw new RuntimeException('COURSE_CARNET_JOVE_NOT_ELIGIBLE');
            }
        }
        // Types 4..8 still require academic verification (VALID_DESC=0)
        // before PAY can charge. A checkbox is not documentary proof.
    }
}
