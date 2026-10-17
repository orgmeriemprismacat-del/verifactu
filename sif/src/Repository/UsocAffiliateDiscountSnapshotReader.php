<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-019 ordinary USOC affiliate: only the WEB write-once enrollment price,
 * never the mutable preu/descomptes catalogue or an ENTITY_FINANCING quote.
 * SELECT only; a legacy enrollment without a verified snapshot stays NO-GO.
 */
final class UsocAffiliateDiscountSnapshotReader
{
    public function load(\PDO $webDb, array $inscription, array $course): array
    {
        if (($inscription['USOC_PAYMENT_MODEL'] ?? null) !== 'AFFILIATE_DISCOUNT'
            || !$this->exactState($inscription['TIPUS_DESC'] ?? null, 4)
            || !$this->exactState($inscription['VALID_DESC'] ?? null, 1)) {
            throw SifException::conflict('USOC affiliate checkout needs a validated ordinary enrollment');
        }
        $idInsc = $this->positiveId($inscription['ID'] ?? null);
        $idpag = $this->positiveId($inscription['IDPAG'] ?? null);
        $priceId = $this->positiveId($course['ID_PREU'] ?? null);
        $year = $this->positiveId($inscription['ANY'] ?? null);
        $hours = $this->positiveId($course['HORES'] ?? null);
        $month = trim((string) ($inscription['MES'] ?? ''));
        $code = trim((string) ($inscription['CURS'] ?? ''));
        if ($month === '' || $code === '' || $hours < 1) {
            throw SifException::conflict('USOC affiliate course identity is incomplete');
        }
        try {
            $stmt = $webDb->prepare(
                'SELECT ID_INSC, IDPAG, ID_PREU, COURSE_YEAR, COURSE_MONTH, '
                . 'COURSE_CODE, COURSE_HOURS, DISCOUNT_REF_ID, '
                . 'BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT '
                . 'FROM usoc_affiliate_enrollment_price_snapshot '
                . 'WHERE ID_INSC = ? LIMIT 2'
            );
            if ($stmt === false || !$stmt->execute([$idInsc])) {
                throw SifException::unavailable('WEB USOC affiliate snapshot cannot be read');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('WEB USOC affiliate immutable snapshot schema unavailable');
        }
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('WEB USOC affiliate snapshot is absent or ambiguous');
        }
        $row = $rows[0];
        if ($this->positiveId($row['ID_INSC'] ?? null) !== $idInsc
            || $this->positiveId($row['IDPAG'] ?? null) !== $idpag
            || $this->positiveId($row['ID_PREU'] ?? null) !== $priceId
            || $this->positiveId($row['COURSE_YEAR'] ?? null) !== $year
            || $this->positiveId($row['COURSE_HOURS'] ?? null) !== $hours
            || $this->positiveId($row['DISCOUNT_REF_ID'] ?? null) < 1
            || ($row['COURSE_MONTH'] ?? null) !== $month
            || ($row['COURSE_CODE'] ?? null) !== $code) {
            throw SifException::conflict('WEB USOC affiliate frozen price belongs to another course or enrollment');
        }
        // MySQL DECIMAL columns are returned as exact strings. Never allow
        // floats or scientific notation before fiscal-line construction.
        foreach (['BASE_AMOUNT', 'DISCOUNT_AMOUNT', 'NET_AMOUNT'] as $field) {
            if (!is_string($row[$field] ?? null)) {
                throw SifException::conflict('WEB USOC affiliate snapshot money is not exact DECIMAL');
            }
        }
        try {
            $base = DecimalAmount::cents($row['BASE_AMOUNT']);
            $discount = DecimalAmount::cents($row['DISCOUNT_AMOUNT']);
            $net = DecimalAmount::cents($row['NET_AMOUNT']);
            $payable = DecimalAmount::cents($inscription['A_PAGAR'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('WEB USOC affiliate snapshot contains invalid cents');
        }
        if ($base <= 0 || $discount <= 0 || $net <= 0 || $base - $discount !== $net
            || $payable !== $net) {
            throw SifException::conflict('USOC affiliate frozen price differs from WEB enrollment payable');
        }
        return [
            'base_amount' => DecimalAmount::format($base),
            'discount_amount' => DecimalAmount::format($discount),
            'net_amount' => DecimalAmount::format($net),
            'price_id' => $priceId,
            'origin' => 'AFILIACIO_USOC',
        ];
    }

    private function exactState(mixed $value, int $expected): bool
    {
        if (is_int($value)) return $value === $expected;
        return is_string($value) && $value !== '' && ctype_digit($value)
            && ltrim($value, '0') === (string) $expected;
    }

    private function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::conflict('WEB USOC affiliate identifier must be an exact integer');
        }
        $digits = trim((string) $value);
        if ($digits === '' || !ctype_digit($digits)) {
            throw SifException::conflict('WEB USOC affiliate identifier is invalid');
        }
        $digits = ltrim($digits, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::conflict('WEB USOC affiliate identifier outside integer range');
        }
        return (int) $digits;
    }
}
