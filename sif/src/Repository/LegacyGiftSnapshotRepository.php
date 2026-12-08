<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class LegacyGiftSnapshotRepository
{
    public function loadById(\PDO $legacyDb, int $giftId, bool $forFiscalReview = false): array
    {
        if ($giftId <= 0) {
            throw SifException::validation('Invalid legacy gift ID');
        }

        return $this->loadOne($legacyDb, 'ID = ?', [$giftId], $forFiscalReview);
    }

    public function loadByCode(\PDO $legacyDb, string $code, bool $forFiscalReview = false): array
    {
        $code = trim($code);
        if ($code === '') {
            throw SifException::validation('Missing legacy gift code');
        }

        return $this->loadOne($legacyDb, 'CODI = ?', [$code], $forFiscalReview);
    }

    private function loadOne(\PDO $legacyDb, string $where, array $params, bool $forFiscalReview): array
    {
        // Manual review reads classification separately from frozen online snapshots.
        // Missing columns are an installation blocker, never an unknown legacy identity.
        $classification = $forFiscalReview ? ', TIPUS_DOCUMENT_COMPRADOR, PAIS_EMISSOR_DOCUMENT_COMPRADOR' : '';
        $stmt = $legacyDb->prepare(
            'SELECT ID, NOM_CURS, CCURS, NOMC, NIFC, MAILC, ADRECAC,
                    POBLEC, CPC, CODI, IMPORT, FACT_REL, ORIGEN, DESTI, OBSERVACIONS, ESTIL, DEDICATORIA' . $classification . '
             FROM regal
             WHERE ' . $where . ' LIMIT 2'
        );
        if ($stmt === false || $stmt->execute($params) !== true) {
            throw SifException::unavailable('Legacy gift snapshot is unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($stmt->errorCode() !== '00000') {
            throw SifException::unavailable('Legacy gift snapshot read is uncertain');
        }
        if (count($rows) === 0) {
            throw SifException::conflict('Legacy gift not found');
        }
        // Never select an arbitrary buyer or fiscal identity for an ambiguous code.
        if (count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('Legacy gift snapshot is ambiguous');
        }
        $row = $rows[0];

        if ($forFiscalReview && (!array_key_exists('TIPUS_DOCUMENT_COMPRADOR', $row)
            || !array_key_exists('PAIS_EMISSOR_DOCUMENT_COMPRADOR', $row))) {
            throw SifException::unavailable('Gift buyer document classification is unavailable');
        }
        return [
            'gift' => $this->normalise($row),
        ];
    }

    private function normalise(array $row): array
    {
        if (!isset($row['ID']) || !is_numeric($row['ID']) || (int) $row['ID'] <= 0) {
            throw SifException::validation('Invalid legacy gift ID');
        }

        if (isset($row['IMPORT']) && $row['IMPORT'] !== '') {
            // A fiscal source must never silently round a sub-cent amount.
            // MySQL DECIMAL values arrive as strings; a PHP float cannot
            // prove its original precision and is therefore rejected.
            try {
                if (is_float($row['IMPORT'])) {
                    throw new \InvalidArgumentException('Legacy gift amount lost its precision');
                }
                $cents = DecimalAmount::cents($row['IMPORT']);
            } catch (\InvalidArgumentException) {
                throw SifException::validation('Invalid legacy gift amount');
            }
            if ($cents <= 0) {
                throw SifException::validation('Invalid legacy gift amount');
            }

            $row['IMPORT'] = DecimalAmount::format($cents);
        }

        $row['ID'] = (int) $row['ID'];

        return $row;
    }
}
