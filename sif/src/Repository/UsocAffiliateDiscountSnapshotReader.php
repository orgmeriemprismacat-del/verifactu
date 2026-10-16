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
            || (int) ($inscription['TIPUS_DESC'] ?? 0) !== 4
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
            throw SifException::conflict('USOC affiliate tariff requires validated ordinary affiliation');
        }
        $priceId = (int) ($course['ID_PREU'] ?? 0);
        if ($priceId <= 0) {
            throw SifException::conflict('USOC affiliate course has no valid price ID');
        }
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
}
