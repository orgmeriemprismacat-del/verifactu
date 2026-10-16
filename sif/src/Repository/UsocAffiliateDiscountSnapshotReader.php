<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Only for ordinary affiliated USOC enrollment. Never creates an entity debt. */
final class UsocAffiliateDiscountSnapshotReader
{
    public function load(\PDO $webDb, array $inscription, array $course): array
    {
        if (($inscription['USOC_PAYMENT_MODEL'] ?? null) !== 'AFFILIATE_DISCOUNT'
            || !$this->exactState($inscription['TIPUS_DESC'] ?? null, 4)
            || !$this->exactState($inscription['VALID_DESC'] ?? null, 1)) {
            throw SifException::conflict('USOC affiliate tariff requires validated ordinary affiliation');
        }
        // PHP casts out-of-range decimal strings to PHP_INT_MAX and accepts
        // malformed numeric prefixes. Neither may select a different tariff.
        $priceId = $this->positiveId($course['ID_PREU'] ?? null);
        // WEB prices can be shared between courses and editions. Reuse the
        // course-specific scope of the WEB enrollment price validator so a
        // discount from another course/edition cannot authorize this receipt.
        $courseCode = trim((string) ($inscription['CURS'] ?? ''));
        $edition = trim((string) ($inscription['MES'] ?? ''));
        $courseHours = trim((string) ($course['HORES'] ?? ''));
        if ($courseCode === '' || $edition === '') {
            throw SifException::conflict('USOC affiliate tariff requires course and edition scope');
        }
        try {
            $stmt = $webDb->prepare(
                'SELECT p.IMPORT AS BASE_AMOUNT, d.PREU AS AFFILIATE_AMOUNT '
                . 'FROM preu p INNER JOIN descomptes d ON d.ID_PREU = p.ID '
                . 'WHERE p.ID = ? AND d.TIPUS = 4 '
                . 'AND (d.CURS = \'TOTS\' OR d.CURS = ? OR d.CURS = ?) '
                . 'AND (d.MES = \'TOTS\' OR d.MES = ?) '
                . 'AND p.DATAI <= CURRENT_TIMESTAMP '
                . 'AND (p.DATAF IS NULL OR CURRENT_TIMESTAMP <= p.DATAF) '
                . 'AND d.DATAI <= CURRENT_TIMESTAMP '
                . 'AND (d.DATAF IS NULL OR CURRENT_TIMESTAMP <= d.DATAF) LIMIT 2'
            );
            if ($stmt === false || !$stmt->execute([$priceId, $courseCode, $courseHours, $edition])) {
                throw SifException::conflict('WEB USOC affiliate tariff is unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            throw SifException::conflict('WEB USOC affiliate tariff cannot be read');
        }
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('USOC affiliate discount missing or ambiguous');
        }
        try {
            $base = DecimalAmount::cents($rows[0]['BASE_AMOUNT'] ?? null);
            $net = DecimalAmount::cents($rows[0]['AFFILIATE_AMOUNT'] ?? null);
            $payable = DecimalAmount::cents($inscription['A_PAGAR'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('Invalid WEB USOC affiliate tariff amount');
        }
        if ($base <= 0 || $net <= 0 || $net >= $base || $payable !== $net) {
            throw SifException::conflict('USOC affiliate discount does not match enrolled NET price');
        }
        return [
            'base_amount' => DecimalAmount::format($base),
            'discount_amount' => DecimalAmount::format($base - $net),
            'net_amount' => DecimalAmount::format($net),
            'price_id' => $priceId,
            'origin' => 'AFILIACIO_USOC',
        ];
    }

    private function exactState(mixed $value, int $expected): bool
    {
        if (is_int($value)) {
            return $value === $expected;
        }
        if (!is_string($value) || $value === '' || !ctype_digit($value)) {
            return false;
        }
        return ltrim($value, '0') === (string) $expected;
    }

    private function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::conflict('USOC affiliate course has invalid price ID');
        }
        $digits = trim((string) $value);
        if ($digits === '' || !ctype_digit($digits)) {
            throw SifException::conflict('USOC affiliate course has invalid price ID');
        }
        $digits = ltrim($digits, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::conflict('USOC affiliate course price ID is outside PHP integer range');
        }
        return (int) $digits;
    }
}
