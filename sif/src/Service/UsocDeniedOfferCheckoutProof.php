<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only UC-019 proof for a DENIED USOC enrollment reclassified to
 * ordinary (0) or Alumne PrisMa (1). This is NOT payment authorization.
 *
 * The actual payment caller must still perform its existing SIF source lock,
 * ledger/invoice checks, billing confirmation, DS_ORDER and fiscal controls.
 * Do not accept any of these rows or prices from the browser.
 */
final class UsocDeniedOfferCheckoutProof
{
    public function load(\PDO $sif, \PDO $web, array $trustedContext, ?int $requiredTargetType = null): array
    {
        $enrollment = $trustedContext['inscription'] ?? null;
        $course = $trustedContext['course'] ?? null;
        if (!is_array($enrollment) || !is_array($course)) {
            throw SifException::conflict('Denied USOC checkout requires trusted course context');
        }
        $idInsc = self::positiveId($enrollment['ID'] ?? null);
        $idpag = self::positiveId($enrollment['IDPAG'] ?? null);
        if (!in_array($requiredTargetType, [null, 0, 1], true)) {
            throw SifException::validation('Invalid denied USOC target type');
        }

        try {
            $sourceStmt = $web->prepare(
                'SELECT ID, IDPAG, `ANY`, MES, CURS, DATA_INSC, A_PAGAR, '
                . 'TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT '
                . 'FROM inscripcions WHERE ID = ? AND IDPAG = ? AND `INSC CURS` IN (\'0\', \'1\', \'M\') '
                . 'AND NOT EXISTS (SELECT 1 FROM inscripcions other '
                . 'WHERE other.IDPAG = inscripcions.IDPAG AND other.ID <> inscripcions.ID AND other.`INSC CURS` IN (\'0\', \'1\', \'M\')) LIMIT 2'
            );
            if ($sourceStmt === false || !$sourceStmt->execute([$idInsc, $idpag])) {
                throw SifException::unavailable('WEB denied USOC source is unavailable');
            }
            $rows = $sourceStmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
                throw SifException::conflict('WEB denied USOC source is absent, shared or ambiguous');
            }

            // The shared CURS reader can select the first course row.
            // Verify the physical edition is unique before trusting its
            // ID_PREU or title: no duplicate/other edition may price a denial.
            $courseStmt = $web->prepare(
                'SELECT ID_PREU, HORES FROM curs WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2'
            );
            if ($courseStmt === false || !$courseStmt->execute([
                $rows[0]['ANY'], $rows[0]['MES'], $rows[0]['CURS'],
            ])) {
                throw SifException::unavailable('WEB denied USOC course is unavailable');
            }
            $courses = $courseStmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($courses) || count($courses) !== 1 || !is_array($courses[0])
                || self::positiveId($courses[0]['ID_PREU'] ?? null)
                    !== self::positiveId($course['ID_PREU'] ?? null)
                || self::positiveId($courses[0]['HORES'] ?? null)
                    !== self::positiveId($course['HORES'] ?? null)) {
                throw SifException::conflict('WEB denied USOC course or edition missing, changed or ambiguous');
            }

            $decisionStmt = $sif->prepare(
                'SELECT REQUEST_ID, STATE, ID_INSC, DESIRED_VALID_DESC, ACTOR_ID '
                . 'FROM usoc_validation_decision WHERE ID_INSC = ? ORDER BY ID DESC LIMIT 1'
            );
            if ($decisionStmt === false || !$decisionStmt->execute([$idInsc])) {
                throw SifException::unavailable('SIF USOC decision is unavailable');
            }
            $decision = $decisionStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($decision) || !is_string($decision['REQUEST_ID'] ?? null)
                || trim($decision['REQUEST_ID']) === '') {
                throw SifException::conflict('Committed USOC denial is missing');
            }
            // Check the latest committed decision BEFORE reading the frozen
            // offer; the offer validator binds its immutable REQUEST_ID.
            if (($decision['STATE'] ?? null) !== 'COMMITTED'
                || self::positiveId($decision['ID_INSC'] ?? null) !== $idInsc
                || self::exactState($decision['DESIRED_VALID_DESC'] ?? null) !== 2
                || trim((string) ($decision['ACTOR_ID'] ?? '')) === '') {
                throw SifException::conflict('USOC denial decision is not committed');
            }
            $offer = (new UsocSecretaryDenialOffer())->validate($web, $rows[0], $decision['REQUEST_ID']);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Authoritative USOC denial proof cannot be read');
        }

        return self::assertMatches($trustedContext, $rows[0], $decision, $offer, $requiredTargetType);
    }

    /**
     * Pure correspondence check. Inputs must come from the authoritative
     * readers in load(); calling this alone NEVER authorizes a payment.
     */
    public static function assertMatches(
        array $trustedContext,
        array $source,
        array $decision,
        array $offer,
        ?int $requiredTargetType = null
    ): array {
        $enrollment = $trustedContext['inscription'] ?? null;
        $course = $trustedContext['course'] ?? null;
        if (!is_array($enrollment) || !is_array($course)
            || !in_array($requiredTargetType, [null, 0, 1], true)) {
            throw SifException::conflict('Denied USOC proof context is invalid');
        }
        $id = self::positiveId($enrollment['ID'] ?? null);
        $idpag = self::positiveId($enrollment['IDPAG'] ?? null);
        if ($id !== self::positiveId($source['ID'] ?? null)
            || $idpag !== self::positiveId($source['IDPAG'] ?? null)) {
            throw SifException::conflict('Denied USOC enrollment identity changed');
        }
        foreach (['ANY', 'MES', 'CURS', 'DATA_INSC'] as $field) {
            if (!is_scalar($enrollment[$field] ?? null) || !is_scalar($source[$field] ?? null)
                || (string) $enrollment[$field] !== (string) $source[$field]) {
                throw SifException::conflict('Denied USOC enrollment course or edition changed');
            }
        }
        $type = self::exactState($source['TIPUS_DESC'] ?? null);
        if (!in_array($type, [0, 1], true) || ($requiredTargetType !== null && $type !== $requiredTargetType)
            || $type !== self::exactState($enrollment['TIPUS_DESC'] ?? null)
            || self::exactState($source['VALID_DESC'] ?? null) !== 2
            || self::exactState($enrollment['VALID_DESC'] ?? null) !== 2
            || !array_key_exists('USOC_PAYMENT_MODEL', $source)
            || $source['USOC_PAYMENT_MODEL'] !== null
            // The canonical CURS reader deliberately omits this column for
            // TYPE 0/1. When present in a trusted context, it must be null;
            // the fresh WEB SELECT above is the authoritative model proof.
            || (array_key_exists('USOC_PAYMENT_MODEL', $enrollment)
                && $enrollment['USOC_PAYMENT_MODEL'] !== null)
            || trim((string) ($source['ENTITAT'] ?? '')) !== '') {
            throw SifException::conflict('Denied USOC enrollment is not in a reclassified payable model');
        }
        $requestId = $decision['REQUEST_ID'] ?? null;
        if (!is_string($requestId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1
            || ($decision['STATE'] ?? null) !== 'COMMITTED'
            || self::positiveId($decision['ID_INSC'] ?? null) !== $id
            || self::exactState($decision['DESIRED_VALID_DESC'] ?? null) !== 2
            || trim((string) ($decision['ACTOR_ID'] ?? '')) === ''
            || ($offer['request_id'] ?? null) !== $requestId) {
            throw SifException::conflict('Denied USOC frozen offer does not match committed SIF decision');
        }
        if (!in_array($offer['original_model'] ?? null, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || ($offer['target_type'] ?? null) !== $type
            || self::positiveId($offer['id_preu'] ?? null) !== self::positiveId($course['ID_PREU'] ?? null)) {
            throw SifException::conflict('Denied USOC offer target or original course tariff changed');
        }
        $base = self::money($offer['base_amount'] ?? null);
        $discount = self::money($offer['discount_amount'] ?? null);
        $net = self::money($offer['net_amount'] ?? null);
        if ($base <= 0 || $net <= 0 || $base - $discount !== $net
            || ($type === 0 && $discount !== 0)
            || ($type === 1 && $discount <= 0)
            || self::money($offer['student_amount'] ?? null) !== $net
            || self::money($offer['entity_amount'] ?? null) !== 0
            || self::money($source['A_PAGAR'] ?? null) !== $net
            || self::money($enrollment['A_PAGAR'] ?? null) !== $net) {
            throw SifException::conflict('Denied USOC immutable offer price differs from enrollment');
        }
        return [
            'source' => 'WEB_USOC_DENIAL_OFFER_AND_SIF_COMMITTED',
            'id_insc' => $id,
            'idpag' => $idpag,
            'request_id' => $requestId,
            'target_type' => $type,
            'price_id' => self::positiveId($course['ID_PREU']),
            'base_amount' => DecimalAmount::format($base),
            'discount_amount' => DecimalAmount::format($discount),
            'net_amount' => DecimalAmount::format($net),
        ];
    }

    private static function money(mixed $amount): int
    {
        if (!is_string($amount) && !is_int($amount)) {
            throw SifException::conflict('Denied USOC money requires an exact persisted decimal');
        }
        try {
            return DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('Denied USOC price is not an exact decimal');
        }
    }

    private static function exactState(mixed $value): int
    {
        if (is_int($value) && $value >= 0 && $value <= 9) return $value;
        if (is_string($value) && preg_match('/^[0-9]$/D', $value) === 1) return (int) $value;
        throw SifException::conflict('Invalid WEB USOC discount state');
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::conflict('Invalid USOC enrollment or price identifier');
        }
        $value = (string) $value;
        if ($value === '' || !ctype_digit($value)) {
            throw SifException::conflict('Invalid USOC enrollment or price identifier');
        }
        $digits = ltrim($value, '0');
        $maximum = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            throw SifException::conflict('USOC identifier outside supported integer range');
        }
        return (int) $digits;
    }
}
