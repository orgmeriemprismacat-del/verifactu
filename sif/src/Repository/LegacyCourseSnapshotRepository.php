<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyCarnetJovePriceSnapshotResolver;

final class LegacyCourseSnapshotRepository
{
    public function loadByIdpag(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount): array
    {
        $context = $this->loadCourseContextByIdpag($legacyDb, $idpag);

        $snapshot = [
            'inscription' => $context['inscription'],
            'course' => $context['course'],
            'payment' => [
                'amount' => $this->money($currentPaymentAmount),
                'idpag' => $idpag,
            ],
        ];
        if (isset($context['discount'])) {
            $snapshot['discount'] = $context['discount'];
        }
        return $snapshot;
    }

    public function loadCourseContextByIdpag(\PDO $legacyDb, int $idpag): array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid legacy IDPAG');
        }

        $inscription = $this->findInscriptionByIdpag($legacyDb, $idpag);
        if ($inscription === null) {
            throw SifException::conflict('Course inscription missing, excluded or ambiguous for IDPAG');
        }

        $inscription['IDPAG'] = $idpag;
        // WEB owns this classification; TIPUS_DESC=4 is shared by both modes.
        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 4) {
            $inscription['USOC_PAYMENT_MODEL'] =
                (new UsocWebEnrollmentClassificationReader())->load(
                    $legacyDb, (int) $inscription['ID'], $idpag
                );
        }
        $course = $this->findCourse($legacyDb, $inscription);
        if ($course === null) {
            throw SifException::conflict('Legacy course not found for inscription');
        }

        if (($inscription['USOC_PAYMENT_MODEL'] ?? null) === 'AFFILIATE_DISCOUNT') {
            // Ordinary USOC affiliation pays the full reduced NET amount.
            // These server-read amounts are for the affiliate discount only.
            $affiliate = (new UsocAffiliateDiscountSnapshotReader())->load(
                $legacyDb, $inscription, $course
            );
            $inscription['IMPORT_BASE'] = $affiliate['base_amount'];
            $inscription['DESC_IMPORT'] = $affiliate['discount_amount'];
        }
        $context = ['inscription' => $inscription, 'course' => $course];
        if (($inscription['USOC_PAYMENT_MODEL'] ?? null) === 'ENTITY_FINANCING') {
            // This reader selects only WEB-approved, unrevoked contract prices
            // for this specific inscription and course edition.
            $context['usoc_approved_terms'] = (new UsocApprovedContractQuoteReader())
                ->load($legacyDb, $inscription, $course);
        }
        // A temporal automatic discount must never be turned into a NET-only
        // invoice while the PAY/SIF reader is OFF. The unrelated historical
        // types continue through their existing pathways.
        $discountType = (int) ($inscription['TIPUS_DESC'] ?? 0);
        if ($discountType === 2) {
            // WEB has already verified Carnet Jove. Freeze the original course
            // and the historical reduced tariff, never only its NET A_PAGAR.
            $context['discount'] = (new LegacyCarnetJovePriceSnapshotResolver())
                ->resolve($legacyDb, $context);
        }
        $isTemporal = $discountType >= 11 && $discountType <= 99;
        $snapshotEnabled = getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED') === '1';
        $temporalEnabled = getenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED') === '1';
        if ($isTemporal && (!$snapshotEnabled || !$temporalEnabled)) {
            throw SifException::conflict('Temporal promotion snapshot reader is disabled');
        }
        if ($snapshotEnabled) {
            $discount = $isTemporal
                ? $this->loadFrozenTemporalDiscount($legacyDb, $inscription, $course, $idpag)
                : $this->loadFrozenPromotionalDiscount($legacyDb, $inscription, $idpag);
            if ($discount !== null) {
                if ($discountType === 2) {
                    // Carnet Jove plus a separate coupon needs an approved
                    // composite snapshot; never silently replace its reduction.
                    throw SifException::conflict('Carnet Jove cannot silently stack a separate promotion');
                }
                if ($discountType === 4) {
                    // No combination with either USOC model is approved.
                    throw SifException::conflict('USOC discount cannot silently stack with a promotion');
                }
                $context['discount'] = $discount;
            }
        }
        return $context;
    }

    private function findInscriptionByIdpag(\PDO $legacyDb, int $idpag): ?array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, `ANY`, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal,
                    Poblacio, FACTURA_RELACIONADA, A_PAGAR, `INSC CURS`, PAGAMENT, FRACCIONAT, FRACCIO,
                    TIPUS_DESC, VALID_DESC
             FROM inscripcions
             WHERE IDPAG = ? AND (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\' OR `INSC CURS` = \'M\')
               AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> \'T\')
               AND NOT EXISTS (
                   SELECT 1 FROM inscripcions AS other
                   WHERE other.IDPAG = inscripcions.IDPAG
                     AND other.ID <> inscripcions.ID
               )'
        );
        $stmt->execute([$idpag]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findCourse(\PDO $legacyDb, array $inscription): ?array
    {
        foreach (['ANY', 'MES', 'CURS'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '') {
                throw SifException::validation("Missing legacy inscription field {$field}");
            }
        }

        $stmt = $legacyDb->prepare(
            'SELECT NOM_CURS, DATAI, DATAF, HORES, ID_PREU
             FROM curs
             WHERE `ANY` = ? AND MES = ? AND CURS = ?'
        );
        $stmt->execute([
            (int) $inscription['ANY'],
            (string) $inscription['MES'],
            (string) $inscription['CURS'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * The UC-020c source is an additive WEB InnoDB snapshot, never the current
     * descomptes catalogue. Missing data/schema is a hard conflict.
     */
    private function loadFrozenTemporalDiscount(
        \PDO $db, array $inscription, array $course, int $idpag
    ): array {
        $row = (new TemporalCourseSnapshotReader())->load($db, (int) $inscription['ID']);
        // Only a separately qualified SIF cutover may request the second,
        // immutable WEB row. The ordinary temporal-only path remains valid;
        // a failed/missing schema is NOT mistaken for a missing stacked row.
        // With this flag OFF an actual stacked enrollment will still fail
        // TemporalCourseSnapshotPolicy (A_PAGAR != first temporal NET).
        if (getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') === '1') {
            $composed = (new TemporalCourseStackedSnapshotReader())->loadOptional(
                $db, (int) $inscription['ID']
            );
            if ($composed !== null) {
                return TemporalCourseStackedSnapshotPolicy::fromRows(
                    $composed, $row, $inscription, $course, $idpag
                );
            }
        }
        return TemporalCourseSnapshotPolicy::fromRow($row, $inscription, $course, $idpag);
    }

    /**
     * Read the WEB-owned frozen promotional price. Do not infer the original
     * tariff or coupon from mutable POST fields, legacy notes, or USED=1.
     * A missing table is tolerated only for historical deployments that
     * predate the additive WEB migration; new coupon enrollment fails closed
     * on WEB before it can write without the table.
     */
    private function loadFrozenPromotionalDiscount(
        \PDO $db, array $inscription, int $idpag
    ): ?array {
        try {
            $stmt = $db->prepare(
                'SELECT IDPAG, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                        DISCOUNT_KIND, DISCOUNT_CODE, DISCOUNT_MODE,
                        DISCOUNT_PCT, PROMOTION_REF_ID
                 FROM course_enrollment_pricing_snapshot WHERE ID_INSC = ?'
            );
            $stmt->execute([(int) $inscription['ID']]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S02') {
                return null; // Older WEB without additive migration, no new promo accepted.
            }
            throw $e;
        }
        if (!is_array($row)) {
            return null;
        }
        $base = $this->exactCents($row['BASE_AMOUNT'] ?? null);
        $net = $this->exactCents($row['NET_AMOUNT'] ?? null);
        $discount = $this->exactCents($row['DISCOUNT_AMOUNT'] ?? null);
        $registered = $this->exactCents($inscription['A_PAGAR'] ?? null);
        if ((int) $row['IDPAG'] !== $idpag || $base <= $net || $discount !== $base - $net
            || $registered !== $net
            || !in_array($row['DISCOUNT_KIND'] ?? '', ['UNIQUE', 'MEETING'], true)
            || !in_array($row['DISCOUNT_MODE'] ?? '', ['PERCENT', 'AMOUNT', 'FIXED'], true)) {
            throw SifException::conflict('Course promotional price snapshot does not match WEB enrollment');
        }
        $code = trim((string) ($row['DISCOUNT_CODE'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code)) {
            throw SifException::conflict('Invalid frozen course promotion code');
        }
        $pct = $row['DISCOUNT_PCT'] ?? null;
        if ($pct !== null && (!is_numeric($pct) || (int) $pct <= 0 || (int) $pct > 100)) {
            throw SifException::conflict('Invalid frozen course discount percent');
        }
        return [
            'base' => $this->exactAmount($base),
            'amount' => $this->exactAmount($discount),
            'origin' => $row['DISCOUNT_KIND'] === 'MEETING' ? 'TROBADES' : 'CODI_PROMO',
            'mode' => (string) $row['DISCOUNT_MODE'],
            'code' => $code,
            'id' => $row['PROMOTION_REF_ID'] === null ? null : (int) $row['PROMOTION_REF_ID'],
            'pct' => $pct === null ? null : (int) $pct,
            'text' => 'Descompte promocional ' . $code,
            'internal_reason' => 'WEB course_enrollment_pricing_snapshot verified against IDPAG/A_PAGAR',
        ];
    }

    private function exactCents(mixed $value): int
    {
        $value = (string) $value;
        if (!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value)) {
            throw SifException::conflict('Course promotional snapshot has invalid money');
        }
        [$euros, $fraction] = explode('.', $value, 2);
        return ((int) $euros * 100) + (int) $fraction;
    }

    private function exactAmount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function money(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Current payment amount must be an exact decimal');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation('Invalid current payment amount: exact cents required');
        }
        if ($cents <= 0) {
            throw SifException::validation('Current payment amount must be positive');
        }
        return DecimalAmount::format($cents);
    }
}