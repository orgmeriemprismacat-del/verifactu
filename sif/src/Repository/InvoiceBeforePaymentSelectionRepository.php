<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class InvoiceBeforePaymentSelectionRepository
{
    public function loadByIds(\PDO $legacyDb, array $ids): array
    {
        $ids = $this->normaliseIds($ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $stmt = $legacyDb->prepare(
                'SELECT
                    i.ID,
                    i.IDPAG,
                    i.TIPUS_INSC,
                    i.TIPUS_DESC,
                    i.VALID_DESC,
                    i.USOC_PAYMENT_MODEL,
                    i.DATA_BAIXA,
                    i.`ANY`,
                    i.MES,
                    i.CURS,
                    i.NOM,
                    i.COGNOMS,
                    i.DNI,
                    i.CORREU,
                    i.A_PAGAR,
                    i.PAGAMENT,
                    i.FACTURA_RELACIONADA,
                    i.`INSC CURS` AS INSC_CURS,
                    c.NOM_CURS,
                    c.HORES,
                    c.DATAI,
                    c.DATAF
                 FROM inscripcions AS i
                 INNER JOIN curs AS c
                   ON i.`ANY` = c.`ANY`
                  AND i.MES = c.MES
                  AND i.CURS = c.CURS
                 WHERE i.ID IN (' . $placeholders . ')
                 ORDER BY i.ID'
            );
            if (!$stmt instanceof \PDOStatement) {
                throw SifException::unavailable('UC004 legacy inscription selection could not be prepared');
            }

            if ($stmt->execute($ids) !== true) {
                throw SifException::unavailable('UC004 legacy inscription selection could not be executed');
            }

            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                // A silent PDO failure is not evidence of a missing inscription.
                throw SifException::unavailable('UC004 legacy inscription selection returned no usable result');
            }
        } catch (\PDOException $error) {
            // Both ERRMODE_EXCEPTION and ERRMODE_SILENT must fail closed.
            // Never misreport an unavailable WEB DB as an absent inscription.
            throw new SifException('UC004 legacy inscription selection query failed',503,$error);
        }
        if (count($rows) !== count($ids)) {
            throw SifException::conflict(
                'One or more selected legacy inscriptions no longer exist or have no matching course'
            );
        }

        $byId = [];
        foreach ($rows as $row) {
            // Do not coerce a malformed or overflowed SQL value into the
            // identifier of another inscription.
            $id = $this->positiveInscriptionId($row['ID'] ?? null, true);
            if (isset($byId[$id])) {
                throw SifException::conflict('Invalid or duplicated legacy inscription row');
            }
            $byId[$id] = $row;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (!isset($byId[$id])) {
                throw SifException::conflict("Legacy inscription {$id} was not returned");
            }
            $ordered[] = $byId[$id];
        }

        return $ordered;
    }

    private function normaliseIds(array $ids): array
    {
        if ($ids === []) {
            throw SifException::validation('Invoice before payment requires at least one inscription ID');
        }
        // Same maximum as the signed UC004 HTTP contract. Also protects the
        // legacy CLI/internal callers before preparing a dynamic IN (...) list.
        if (count($ids) > 200) {
            throw SifException::validation('Invoice before payment accepts at most 200 inscriptions');
        }

        $normalised = [];
        $seen = [];

        foreach ($ids as $value) {
            $id = $this->positiveInscriptionId($value, false);

            if (isset($seen[$id])) {
                throw SifException::validation(
                    "Duplicate invoice before payment inscription ID {$id}"
                );
            }

            $seen[$id] = true;
            $normalised[] = $id;
        }

        sort($normalised, SORT_NUMERIC);

        return $normalised;
    }

    private function positiveInscriptionId(mixed $value, bool $fromLegacyRow): int
    {
        // Preserve historical whitespace/leading-zero numeric text, but
        // check the original digits and range before casting to an integer.
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : '');
        $digits = ltrim($text, '0');
        $max = (string) PHP_INT_MAX;
        if ($text === '' || preg_match('/^[0-9]+$/D', $text) !== 1
            || $digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)
        ) {
            if ($fromLegacyRow) {
                throw SifException::conflict('Invalid or duplicated legacy inscription row');
            }
            throw SifException::validation('Invalid invoice before payment inscription ID');
        }
        return (int) $digits;
    }
}
