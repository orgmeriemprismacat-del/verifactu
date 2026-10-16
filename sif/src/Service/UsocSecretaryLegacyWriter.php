<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * WEB owns the enrollment. Only its existing membership validation state changes.
 * No repricing, payer reassignment, fiscal writes, or SMTP.
 */
final class UsocSecretaryLegacyWriter
{
    /** Bounded work queue; no contact details or discount evidence in the list. */
    public function pending(\PDO $webDb, int $afterId = 0): array
    {
        if ($afterId < 0) {
            throw SifException::validation('Invalid USOC queue cursor');
        }
        $stmt = $webDb->prepare('SELECT ID, NOM, COGNOMS, CURS, MES, USOC_PAYMENT_MODEL '
            . 'FROM inscripcions WHERE ID > ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 '
            . "AND (USOC_PAYMENT_MODEL = 'AFFILIATE_DISCOUNT' OR "
            . "(USOC_PAYMENT_MODEL = 'ENTITY_FINANCING' AND UPPER(TRIM(ENTITAT)) = 'USOC')) "
            . "AND `INSC CURS` IN ('0', '1', 'M') AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T') "
            . 'ORDER BY ID LIMIT 26');
        $stmt->execute([$afterId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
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
        try {
            $stmt = $webDb->query(
                "SELECT ENGINE FROM information_schema.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'"
            );
            $engine = $stmt === false ? null : $stmt->fetchColumn();
        } catch (\PDOException $exception) {
            throw SifException::unavailable('WEB enrollment engine preflight is unavailable');
        }
        if (strtoupper((string) $engine) !== 'INNODB') {
            throw SifException::conflict('WEB inscripcions requires InnoDB for secretary mutations');
        }
    }

    public function apply(\PDO $webDb, int $idInsc, int $desiredValidDesc): array
    {
        if (!in_array($desiredValidDesc, [1, 2], true)) {
            throw SifException::validation('Invalid USOC secretary decision');
        }
        if ($webDb->inTransaction()) {
            throw SifException::conflict('Unexpected open WEB transaction for secretary decision');
        }
        $this->assertTransactionalWeb($webDb);
        $webDb->beginTransaction();
        try {
            $current = $this->read($webDb, $idInsc, true);
            $before = $current['valid_desc'];
            if ($before === $desiredValidDesc) {
                $webDb->commit();
                return $current;
            }
            if ($before !== 0) {
                throw SifException::conflict('The WEB enrollment already has a different validation decision');
            }
            $stmt = $webDb->prepare(
                'UPDATE inscripcions SET VALID_DESC = ? '
                . 'WHERE ID = ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 '
                . 'AND USOC_PAYMENT_MODEL = ?'
            );
            $stmt->execute([$desiredValidDesc, $idInsc, $current['payment_model']]);
            if ($stmt->rowCount() !== 1) {
                throw SifException::conflict('USOC validation changed concurrently; reconcile before retry');
            }
            $webDb->commit();
            $current['valid_desc'] = $desiredValidDesc;
            return $current;
        } catch (\Throwable $error) {
            if ($webDb->inTransaction()) {
                $webDb->rollBack();
            }
            throw $error;
        }
    }

    private function read(\PDO $webDb, int $idInsc, bool $forUpdate): array
    {
        if ($idInsc <= 0) {
            throw SifException::validation('Invalid USOC enrollment identifier');
        }
        $sql = 'SELECT ID, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT, '
            . 'NOM, COGNOMS, CURS, MES, IDPAG, `INSC CURS`, TIPUS_INSC '
            . 'FROM inscripcions WHERE ID = ? LIMIT 2';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $webDb->prepare($sql);
        $stmt->execute([$idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('USOC enrollment missing or ambiguous in WEB');
        }
        $row = $rows[0];
        if ((int) ($row['ID'] ?? 0) !== $idInsc
            || (int) ($row['TIPUS_DESC'] ?? -1) !== 4
            || !in_array((int) ($row['VALID_DESC'] ?? -1), [0, 1, 2], true)
            || !in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)
            || ($row['TIPUS_INSC'] ?? null) === 'T') {
            throw SifException::conflict('Enrollment is not an eligible USOC validation case');
        }
        $model = (string) ($row['USOC_PAYMENT_MODEL'] ?? '');
        if (!in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || ($model === 'ENTITY_FINANCING'
                && strtoupper(trim((string) ($row['ENTITAT'] ?? ''))) !== 'USOC')) {
            throw SifException::conflict('WEB enrollment has an ambiguous USOC payment model');
        }
        return [
            'id_insc' => $idInsc,
            'payment_model' => $model,
            'valid_desc' => (int) $row['VALID_DESC'],
            'name' => trim((string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? '')),
            'course' => (string) ($row['CURS'] ?? ''),
            'edition' => (string) ($row['MES'] ?? ''),
            'idpag' => (int) ($row['IDPAG'] ?? 0),
        ];
    }
}
