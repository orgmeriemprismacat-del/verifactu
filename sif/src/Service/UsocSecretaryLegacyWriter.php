<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
if (!class_exists('Cur010PdoEditionLease', false)) require_once __DIR__.'/Cur010PdoEditionLease.php';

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
        $stmt = $webDb->prepare('SELECT ID, NOM, COGNOMS, CURS, MES, TIPUS_DESC, USOC_PAYMENT_MODEL, ENTITAT, CONEGUT '
            . 'FROM inscripcions WHERE ID > ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 '
            . "AND `INSC CURS` IN ('0', '1', 'M') AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T') "
            . 'ORDER BY ID LIMIT 26');
        $stmt->execute([$afterId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $more = count($rows) > 25;
        $entries = [];
        foreach (array_slice($rows, 0, 25) as $row) {
            $id = filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || $id <= $afterId) {
                throw SifException::conflict('Invalid USOC work queue row');
            }
            try {
                $model = UsocSecretaryEnrollmentModel::resolve($row);
            } catch (SifException $error) {
                // Keep an ambiguous legacy case visible for review; never guess
                // that every type 4 enrollment has a 10 EUR student contribution.
                $model = 'UNCLASSIFIED';
            }
            $entries[] = ['id_insc' => $id, 'name' => trim((string) $row['NOM'] . ' ' . (string) $row['COGNOMS']),
                'course' => (string) $row['CURS'], 'edition' => (string) $row['MES'],
                'payment_model' => $model, 'review_required' => $model === 'UNCLASSIFIED'];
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

    public function apply(\PDO $webDb, int $idInsc, int $desiredValidDesc, string $requestId = ''): array
    {
        if (!in_array($desiredValidDesc, [1, 2], true)) {
            throw SifException::validation('Invalid USOC secretary decision');
        }
        if ($webDb->inTransaction()) {
            throw SifException::conflict('Unexpected open WEB transaction for secretary decision');
        }
        $this->assertTransactionalWeb($webDb);
        $editionLease=\Cur010PdoEditionLease::forEnrollment($webDb,$idInsc);
        try {
            $webDb->beginTransaction();
            $current = $this->read($webDb, $idInsc, true);
            $before = $current['valid_desc'];
            if ($before === 2 && $desiredValidDesc === 2) {
                $row = $this->sourceRow($webDb, $idInsc, true);
                (new UsocSecretaryDenialOffer())->validate($webDb, $row, $requestId);
            }
            if ($before === $desiredValidDesc) {
                $webDb->commit();
                return $current;
            }
            if ($before !== 0) {
                throw SifException::conflict('The WEB enrollment already has a different validation decision');
            }
            $editionLease?->assertClear();
            $row = $this->sourceRow($webDb, $idInsc, true);
            $storedModel = $row['USOC_PAYMENT_MODEL'] ?? null;
            // Normalize only the explicit original route under the same row lock.
            // This local value also preserves the original model in a denial offer.
            $row['USOC_PAYMENT_MODEL'] = $current['payment_model'];
            if ($desiredValidDesc === 2) {
                $engine = $webDb->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usoc_secretary_denial_offer'")->fetchColumn();
                if (strtoupper((string) $engine) !== 'INNODB') throw SifException::conflict('USOC denial offer requires InnoDB');
                $offers = new UsocSecretaryDenialOffer();
                $offer = $offers->prepare($webDb, $row);
                $offers->store($webDb, $row, $offer, $requestId);
                $stmt = $webDb->prepare('UPDATE inscripcions SET VALID_DESC = 2, TIPUS_DESC = ?, A_PAGAR = ?, USOC_PAYMENT_MODEL = NULL, ENTITAT = NULL '
                    . 'WHERE ID = ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 AND USOC_PAYMENT_MODEL <=> ?');
                $stmt->execute([$offer['target_type'], $offer['net_amount'], $idInsc, $storedModel]);
            } else {
                $payable = (new UsocSecretaryEnrollmentPriceStage())->prepare($webDb, $row, $current['payment_model']);
                $stmt = $webDb->prepare(
                    'UPDATE inscripcions SET VALID_DESC = ?, USOC_PAYMENT_MODEL = ?, ENTITAT = ?, A_PAGAR = ? '
                    . 'WHERE ID = ? AND TIPUS_DESC = 4 AND VALID_DESC = 0 '
                    . 'AND USOC_PAYMENT_MODEL <=> ?'
                );
                $stmt->execute([$desiredValidDesc, $current['payment_model'],
                    $current['payment_model'] === 'ENTITY_FINANCING' ? 'USOC' : ($row['ENTITAT'] ?? null),
                    $payable, $idInsc, $storedModel]);
            }
            if ($stmt->rowCount() !== 1) {
                throw SifException::conflict('USOC validation changed concurrently; reconcile before retry');
            }
            $updated = $this->read($webDb, $idInsc, false);
            $webDb->commit();
            return $updated;
        } catch (\Throwable $error) {
            if ($webDb->inTransaction()) {
                $webDb->rollBack();
            }
            throw $error;
        } finally { $editionLease?->release(); }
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
        $model = $offer['original_model'] ?? UsocSecretaryEnrollmentModel::resolve($row);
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
        $sql = 'SELECT ID, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT, CONEGUT, '
            . 'NOM, COGNOMS, CURS, MES, IDPAG, `ANY`, DNI, A_PAGAR, PAGAMENT, FACTURA_RELACIONADA, GENERAT, `INSC CURS`, TIPUS_INSC '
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
        return $row;
    }
}
