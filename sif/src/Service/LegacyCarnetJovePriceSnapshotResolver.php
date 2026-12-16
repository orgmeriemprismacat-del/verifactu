<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Recover the original WEB Carnet Jove (TIPUS_DESC=2) price at enrollment time.
 *
 * WEB validates the Carnet Jove entitlement before enrolling. SIF must not
 * infer its original price from a current tariff, the browser, or the amount
 * collected by Redsys. An ambiguous or changed historic tariff is a conflict,
 * never permission to issue a NET-only invoice.
 */
final class LegacyCarnetJovePriceSnapshotResolver
{
    public function resolve(\PDO $legacyDb, array $context): array
    {
        $inscription = $context['inscription'] ?? null;
        $course = $context['course'] ?? null;
        if (!is_array($inscription) || !is_array($course)
            || (int) ($inscription['TIPUS_DESC'] ?? -1) !== 2
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
            throw SifException::conflict('Carnet Jove discount is not an approved WEB enrollment');
        }

        $idPreu = $this->positiveInt($course['ID_PREU'] ?? null);
        $date = $inscription['DATA_INSC'] ?? null;
        $courseCode = trim((string) ($inscription['CURS'] ?? ''));
        $courseHours = trim((string) ($course['HORES'] ?? ''));
        $month = trim((string) ($inscription['MES'] ?? ''));
        if (!is_string($date)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date) !== 1
            || $courseCode === '' || $courseHours === '' || $month === '') {
            throw SifException::conflict('Carnet Jove enrollment lacks its historical price scope');
        }

        $baseRows = $this->many(
            $legacyDb,
            'SELECT IMPORT FROM preu
             WHERE ID = ? AND DATAI <= ? AND (DATAF IS NULL OR DATAF >= ?)',
            [$idPreu, $date, $date]
        );
        $discountRows = $this->many(
            $legacyDb,
            "SELECT PREU FROM descomptes
             WHERE ID_PREU = ? AND TIPUS = 2
               AND DATAI <= ? AND (DATAF IS NULL OR DATAF >= ?)
               AND (CURS = 'TOTS' OR CURS = ? OR CURS = ?)
               AND (MES = 'TOTS' OR MES = ?)",
            [$idPreu, $date, $date, $courseCode, $courseHours, $month]
        );
        if (count($baseRows) !== 1 || count($discountRows) !== 1) {
            throw SifException::conflict('Carnet Jove historical course tariff is missing or ambiguous');
        }

        $gross = $this->cents($baseRows[0]['IMPORT'] ?? null);
        $net = $this->cents($discountRows[0]['PREU'] ?? null);
        $registered = $this->cents($inscription['A_PAGAR'] ?? null);
        if ($gross <= 0 || $net <= 0 || $net >= $gross || $net !== $registered) {
            throw SifException::conflict('Carnet Jove historical price differs from the enrolled payable amount');
        }

        return [
            'base' => $this->money($gross),
            'amount' => $this->money($gross - $net),
            'origin' => 'CARNET_JOVE',
            'mode' => 'FIXED_PRICE',
            'text' => 'Descompte Carnet Jove',
            'rule_version' => 'LEGACY_CJ_TARIFF_AT_ENROLLMENT_V1',
            'price_source' => [
                'id_preu' => $idPreu,
                'evaluated_at' => $date,
            ],
            'internal_reason' => 'WEB historical Carnet Jove tariff verified against inscription A_PAGAR',
        ];
    }

    private function many(\PDO $db, string $sql, array $parameters): array
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($parameters) !== true) {
                throw SifException::unavailable('Historical Carnet Jove tariff query failed');
            }
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Historical Carnet Jove tariff read failed');
            }
            return $rows;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Historical Carnet Jove tariff is unavailable');
        }
    }

    private function positiveInt(mixed $value): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw)) {
            throw SifException::conflict('Carnet Jove course has no valid price identifier');
        }
        $digits = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::conflict('Carnet Jove course price identifier is out of range');
        }
        return (int) $digits;
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::conflict('Carnet Jove historical price is not an exact amount');
        }
        $raw = trim((string) $value);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::conflict('Carnet Jove historical price is not an exact amount');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
