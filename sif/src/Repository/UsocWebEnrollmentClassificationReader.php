<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** WEB-only, read-only USOC model lookup shared by student and entity legs. */
final class UsocWebEnrollmentClassificationReader
{
    public function load(\PDO $webDb, int $idInsc, int $idpag): string
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid WEB USOC classification identity');
        }
        try {
            $stmt = $webDb->prepare(
                'SELECT USOC_PAYMENT_MODEL, ENTITAT FROM inscripcions '
                . 'WHERE ID = ? AND IDPAG = ? LIMIT 2'
            );
            if ($stmt === false || !$stmt->execute([$idInsc, $idpag])) {
                throw SifException::conflict('WEB USOC payment model read failed');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            throw SifException::conflict('WEB USOC payment model is not available');
        }

        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('WEB USOC payment model is absent or ambiguous');
        }
        $model = trim((string) ($rows[0]['USOC_PAYMENT_MODEL'] ?? ''));
        if (!in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)) {
            throw SifException::conflict('WEB USOC payment model is not classified');
        }
        if ($model === 'ENTITY_FINANCING'
            && strtoupper(trim((string) ($rows[0]['ENTITAT'] ?? ''))) !== 'USOC'
        ) {
            throw SifException::conflict('WEB USOC entity financing has no matching entity');
        }
        return $model;
    }
}
