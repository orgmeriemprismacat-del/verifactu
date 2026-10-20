<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * WEB owns membership and the denied replacement offer (ordinary/AP).
 * No fiscal writes or SMTP; the original USOC quote is preserved.
 */
final class UsocSecretaryLegacyWriter
{
    /** Bounded work queue; no contact details or discount evidence in the list. */
    public function pending(\PDO $webDb, int $afterId = 0): array
    {
        if ($afterId < 0) {
            throw SifException::validation('Invalid USOC queue cursor');
        }
        $stmt = $this->runRequired(
            $webDb,
            'SELECT ID, NOM, COGNOMS, CURS, MES, USOC_PAYMENT_MODEL '
                . 'FROM inscripcions WHERE ID > ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 '
                . "AND (USOC_PAYMENT_MODEL = 'AFFILIATE_DISCOUNT' OR "
                . "(USOC_PAYMENT_MODEL = 'ENTITY_FINANCING' AND UPPER(TRIM(ENTITAT)) = 'USOC')) "
                . "AND `INSC CURS` IN ('0', '1', 'M') AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T') "
                . 'ORDER BY ID LIMIT 26',
            [$afterId]
        );
        $rows = $this->rowsRequired($stmt);
        $more = count($rows) > 25;
        $entries = [];
        foreach (array_slice($rows, 0, 25) as $row) {
            $id = filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || $id <= $afterId
                || !in_array($row['USOC_PAYMENT_MODEL'] ?? null, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)) {
                throw SifException::conflict('Invalid USOC work queue row');
            }
            $entries[] = ['id_insc' => $id, 'name' => trim((string) $row['NOM'] . ' ' . (string) $row['COGNOMS']),
                'course' => (string) $row['CURS'], 'edition' => (string) $row['MES'],
                'payment_model' => $row['USOC_PAYMENT_MODEL']];
        }
        return ['entries' => $entries, 'has_more' => $more,
            'next_after_id' => $entries === [] ? $afterId : $entries[array_key_last($entries)]['id_insc']];
    }

    public function inspect(\PDO $webDb, int $idInsc): array
    {
        return $this->read($webDb, $idInsc, false);
    }

    public function assertTransactionalWeb(\PDO $webDb): void
    {
        // Validate physical engine before creating a SIF journal record.
        $engine = $this->tableEngine($webDb, 'inscripcions');
        if (strtoupper((string) $engine) !== 'INNODB') {
            throw SifException::conflict('WEB inscripcions requires InnoDB for secretary mutations');
        }
    }

    public function apply(\PDO $webDb, int $idInsc, int $desiredValidDesc, string $requestId = ''): array
    {
        if (!in_array($desiredValidDesc, [1, 2], true)) {
            throw SifException::validation('Invalid USOC secretary decision');
        }
        if ($webDb->inTransaction()) {
            throw SifException::conflict('Unexpected open WEB transaction for secretary decision');
        }
        $this->assertTransactionalWeb($webDb);
        $this->beginRequired($webDb);
        try {
            $current = $this->read($webDb, $idInsc, true);
            $before = $current['valid_desc'];
            if ($before === 2 && $desiredValidDesc === 2) {
                $row = $this->sourceRow($webDb, $idInsc, true);
                (new UsocSecretaryDenialOffer())->validate($webDb, $row, $requestId);
            }
            if ($before === $desiredValidDesc) {
                $this->commitRequired($webDb);
                return $current;
            }
            if ($before !== 0) {
                throw SifException::conflict('The WEB enrollment already has a different validation decision');
            }
            if ($desiredValidDesc === 2) {
                $engine = $this->tableEngine($webDb, 'usoc_secretary_denial_offer');
                if (strtoupper((string) $engine) !== 'INNODB') throw SifException::conflict('USOC denial offer requires InnoDB');
                $row = $this->sourceRow($webDb, $idInsc, true);
                $offers = new UsocSecretaryDenialOffer();
                $offer = $offers->prepare($webDb, $row);
                $offers->store($webDb, $row, $offer, $requestId);
                $stmt = $this->runRequired(
                    $webDb,
                    'UPDATE inscripcions SET VALID_DESC = 2, TIPUS_DESC = ?, A_PAGAR = ?, USOC_PAYMENT_MODEL = NULL, ENTITAT = NULL '
                        . 'WHERE ID = ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 AND USOC_PAYMENT_MODEL = ?',
                    [$offer['target_type'], $offer['net_amount'], $idInsc, $current['payment_model']]
                );
            } else {
                $stmt = $this->runRequired(
                    $webDb,
                    'UPDATE inscripcions SET VALID_DESC = ? '
                        . 'WHERE ID = ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 '
                        . 'AND USOC_PAYMENT_MODEL = ?',
                    [$desiredValidDesc, $idInsc, $current['payment_model']]
                );
            }
            if ($this->affectedRequired($stmt) !== 1) {
                throw SifException::conflict('USOC validation changed concurrently; reconcile before retry');
            }
            $updated = $this->read($webDb, $idInsc, false);
            $this->commitRequired($webDb);
            return $updated;
        } catch (\Throwable $error) {
            if ($webDb->inTransaction()) {
                $this->rollBackRequired($webDb);
            }
            throw $error;
        }
    }

    private function read(\PDO $webDb, int $idInsc, bool $forUpdate): array
    {
        $row = $this->sourceRow($webDb, $idInsc, $forUpdate);
        if (filter_var($row['IDPAG'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            || (int) ($row['ID'] ?? 0) !== $idInsc
            || !((int) ($row['TIPUS_DESC'] ?? -1) === 4 || ((int) ($row['VALID_DESC'] ?? -1) === 2 && in_array((int) ($row['TIPUS_DESC'] ?? -1), [0, 1], true)))
            || !in_array((int) ($row['VALID_DESC'] ?? -1), [0, 1, 2], true)
            || !in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)
            || ($row['TIPUS_INSC'] ?? null) === 'T') {
            throw SifException::conflict('Enrollment is not an eligible USOC validation case');
        }
        $offer = null;
        if ((int) $row['VALID_DESC'] === 2) {
            $offer = (new UsocSecretaryDenialOffer())->validate($webDb, $row);
        }
        $model = $offer['original_model'] ?? (string) ($row['USOC_PAYMENT_MODEL'] ?? '');
        if (!in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || ($offer === null && $model === 'ENTITY_FINANCING'
                && strtoupper(trim((string) ($row['ENTITAT'] ?? ''))) !== 'USOC')) {
            throw SifException::conflict('WEB enrollment has an ambiguous USOC payment model');
        }
        return [
            'denial_offer' => $offer,
            'id_insc' => $idInsc,
            'payment_model' => $model,
            'valid_desc' => (int) $row['VALID_DESC'],
            'name' => trim((string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? '')),
            'course' => (string) ($row['CURS'] ?? ''),
            'edition' => (string) ($row['MES'] ?? ''),
            'idpag' => (int) ($row['IDPAG'] ?? 0),
        ];
    }

    private function sourceRow(\PDO $webDb, int $idInsc, bool $forUpdate): array
    {
        if ($idInsc <= 0) {
            throw SifException::validation('Invalid USOC enrollment identifier');
        }
        $sql = 'SELECT ID, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT, '
            . 'NOM, COGNOMS, CURS, MES, IDPAG, `ANY`, DNI, A_PAGAR, PAGAMENT, FACTURA_RELACIONADA, GENERAT, `INSC CURS`, TIPUS_INSC '
            . 'FROM inscripcions WHERE ID = ? LIMIT 2';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $rows = $this->rowsRequired($this->runRequired($webDb, $sql, [$idInsc]));
        if (count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('USOC enrollment missing or ambiguous in WEB');
        }
        $row = $rows[0];
        return $row;
    }

    /** Never classify a failed read as an empty secretary queue or enrollment. */
    private function runRequired(\PDO $db, string $sql, array $params): \PDOStatement
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('USOC secretary WEB query unavailable');
            }
            return $stmt;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary WEB query unavailable');
        }
    }

    private function rowsRequired(\PDOStatement $stmt): array
    {
        try {
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('USOC secretary WEB result unavailable');
            }
            return $rows;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary WEB result unavailable');
        }
    }

    private function tableEngine(\PDO $db, string $table): mixed
    {
        // The table names are internal constants, never browser parameters.
        if (!in_array($table, ['inscripcions', 'usoc_secretary_denial_offer'], true)) {
            throw new \LogicException('Unexpected WEB table engine');
        }
        try {
            $stmt = $db->query(
                "SELECT ENGINE FROM information_schema.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $table . "'"
            );
            if ($stmt === false) {
                throw SifException::unavailable('USOC secretary WEB engine lookup unavailable');
            }
            $value = $stmt->fetchColumn();
            if ($value === false
                && !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('USOC secretary WEB engine lookup unavailable');
            }
            return $value;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary WEB engine lookup unavailable');
        }
    }

    private function affectedRequired(\PDOStatement $stmt): int
    {
        try {
            $count = $stmt->rowCount();
            if ($count < 0) {
                throw SifException::unavailable('USOC secretary conditional update unavailable');
            }
            return $count;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary conditional update unavailable');
        }
    }

    private function beginRequired(\PDO $db): void
    {
        try {
            if ($db->beginTransaction() !== true) {
                throw SifException::unavailable('USOC secretary transaction could not begin');
            }
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary transaction could not begin');
        }
    }

    private function commitRequired(\PDO $db): void
    {
        try {
            if ($db->commit() !== true) {
                // A commit returning false is ambiguous, not an accepted decision.
                throw SifException::unavailable('USOC secretary commit requires reconciliation');
            }
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary commit requires reconciliation');
        }
    }

    private function rollBackRequired(\PDO $db): void
    {
        try {
            if ($db->rollBack() !== true) {
                throw SifException::unavailable('USOC secretary rollback requires reconciliation');
            }
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC secretary rollback requires reconciliation');
        }
    }
}
