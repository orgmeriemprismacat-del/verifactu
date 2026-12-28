<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-023 only: project one course enrollment from the COMPLETE SIF F1 family.
 * Never creates money, fiscal documents or extra enrollment allocations.
 * Refunds, corrections and shared/special-family money fail closed for REVIEW.
 */
final class CourseInstallmentFamilyWebProjection
{
    public function sync(PDO $sif, PDO $web, int $inscriptionId, ?int $expectedIdpag = null): array
    {
        if ($inscriptionId <= 0 || ($expectedIdpag !== null && $expectedIdpag <= 0) || $sif === $web
            || $sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('UC023 projection needs fresh distinct SIF and WEB connections and enrollment ID');
        }
        return Cur010ProjectionScope::run($sif,$web,[$inscriptionId],
            fn(callable $editionCheckpoint):array=>$this->syncOwned($sif,$web,$inscriptionId,$expectedIdpag,$editionCheckpoint));
    }

    private function syncOwned(PDO $sif,PDO $web,int $inscriptionId,?int $expectedIdpag,callable $editionCheckpoint):array
    {
        $engine = $web->prepare("SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
        $engine->execute();
        $engines = $engine->fetchAll(PDO::FETCH_ASSOC);
        if (count($engines) !== 1 || strtoupper((string) ($engines[0]['ENGINE'] ?? '')) !== 'INNODB') {
            throw SifException::conflict('UC023 projection requires transactional WEB enrollment storage');
        }
        // Same mutex as ordinary UC-002 and CURS callback projectors.
        $mutex = 'SIF.CURS.' . substr(hash('sha256', (string) $inscriptionId), 0, 40);
        $lock = $sif->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$mutex]);
        if ((string) $lock->fetchColumn() !== '1') {
            throw SifException::conflict('UC023 enrollment projection mutex unavailable');
        }
        try {
            $lease=TransitionalProjectionIngress::admitOrdinary($sif,[$inscriptionId]);
            $editionCheckpoint();
            if (!$web->beginTransaction()) {
                throw SifException::conflict('UC023 WEB projection transaction unavailable');
            }
            $stmt = $web->prepare('SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT, `INSC CURS`
                FROM inscripcions WHERE ID = ? FOR UPDATE');
            $stmt->execute([$inscriptionId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) {
                throw SifException::conflict('UC023 WEB enrollment must resolve uniquely');
            }
            $webRow = $rows[0];
            if (self::id($webRow['ID'] ?? null) !== $inscriptionId
                || ($expectedIdpag !== null && self::id($webRow['IDPAG'] ?? null) !== $expectedIdpag)
                || !in_array($webRow['TIPUS_INSC'] ?? null, [null, ''], true)
                || !in_array($webRow['INSC CURS'] ?? null, ['0', '1', 'M'], true)) {
                throw SifException::conflict('UC023 WEB contract is not an ordinary single enrollment');
            }
            $resolvedIdpag = self::id($webRow['IDPAG'] ?? null);
            $contract = self::money($webRow['A_PAGAR'] ?? null);
            $current = self::cents(in_array($webRow['PAGAMENT'] ?? null, [null, ''], true)
                ? '0.00' : $webRow['PAGAMENT']);
            if (!$sif->beginTransaction()) {
                throw SifException::conflict('UC023 SIF post-lock read snapshot unavailable');
            }
            $snapshot = $this->family($sif, $inscriptionId, $resolvedIdpag);
            // WEB.A_PAGAR is a projection, not authority for the immutable
            // course price. Reconcile it with the SIF commercial staging in
            // this same post-lock snapshot before writing any WEB balance.
            (new CourseInstallmentFrozenContractGuard())->assertMatches(
                $inscriptionId, $resolvedIdpag, $contract,
                $this->commercialOperations($sif, $inscriptionId),
                $snapshot['invoices']
            );
            $plan = (new CourseInstallmentFamilyProjectionPlan())->calculate(
                $inscriptionId, $resolvedIdpag, $contract,
                $snapshot['invoices'], $snapshot['allocations'], $snapshot['funds']
            );
            if (!$sif->commit()) {
                throw SifException::conflict('UC023 SIF reconciliation snapshot could not close');
            }
            $target = self::cents($plan['projected_payment']);
            $due = self::cents($contract);
            if ($current > $target || $target > $due) {
                // A smaller SIF total may reflect a refund/change that this
                // projector cannot reconcile. Never silently subtract WEB cash.
                throw SifException::conflict('UC023 projection requires lifecycle review before reducing WEB summary');
            }
            $paid = $target === $due;
            $update = $web->prepare("UPDATE inscripcions SET PAGAMENT = ?,
                `DATA PAG` = CASE WHEN ? = 1 AND (`DATA PAG` IS NULL OR `DATA PAG` = '')
                    THEN ? ELSE `DATA PAG` END,
                `INSC CURS` = CASE WHEN ? = 1 AND `INSC CURS` = 'M' THEN '1'
                    ELSE `INSC CURS` END WHERE ID = ? AND IDPAG = ?");
            if (!$update->execute([$plan['projected_payment'], $paid ? 1 : 0,
                    $plan['last_movement_date'], $paid ? 1 : 0, $inscriptionId, $resolvedIdpag])
                || $update->rowCount() > 1) {
                throw SifException::conflict('UC023 WEB summary update failed');
            }
            $verify = $web->prepare('SELECT ID, IDPAG, PAGAMENT, `INSC CURS` FROM inscripcions WHERE ID = ?');
            $verify->execute([$inscriptionId]);
            $new = $verify->fetchAll(PDO::FETCH_ASSOC);
            $academic = $paid && $webRow['INSC CURS'] === 'M' ? '1' : $webRow['INSC CURS'];
            if (count($new) !== 1 || self::id($new[0]['IDPAG'] ?? null) !== $resolvedIdpag
                || self::cents($new[0]['PAGAMENT'] ?? null) !== $target
                || ($new[0]['INSC CURS'] ?? null) !== $academic) {
                throw SifException::conflict('UC023 WEB payment projection postcondition failed');
            }
            TransitionalProjectionIngress::assertStillOwned($sif,[$inscriptionId],$lease);
            $editionCheckpoint();
            if (!$web->commit()) {
                throw SifException::conflict('UC023 WEB commit acknowledgement unknown; reread SIF and WEB');
            }
            TransitionalProjectionIngress::assertStillOwned($sif,[$inscriptionId],$lease);
            $editionCheckpoint();
            return ['ok' => true, 'inscription_id' => $inscriptionId, 'idpag' => $resolvedIdpag,
                'projected_payment' => $plan['projected_payment'], 'status' => $plan['status'],
                'invoice_uuids' => $plan['invoice_uuids'], 'payment_count' => $plan['payment_count']];
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            if ($web->inTransaction()) $web->rollBack();
            // An already committed CHARGE stays committed if WEB fails.
            throw $error;
        } finally {
            $release = $sif->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$mutex]);
            if ((string) $release->fetchColumn() !== '1') {
                throw SifException::conflict('UC023 projection mutex release failed; inspect durable WEB state');
            }
        }
    }

    private function commercialOperations(PDO $sif, int $insc): array
    {
        $rows = $this->all($sif, "SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID,
                CURRENCY, NET_AMOUNT, PRICE_SNAPSHOT_JSON
            FROM commercial_operation
            WHERE (SOURCE_TYPE = 'CURS' AND SOURCE_ID = ?)
               OR (SOURCE_TYPE = 'CURS_PAYMENT' AND SOURCE_ID LIKE ?)
            ORDER BY UUID_OPERATION LIMIT 202",
            [(string) $insc, 'ID_INSC:' . $insc . '|IDPAG:%']);
        if (count($rows) > 200) {
            throw SifException::conflict('UC023 commercial source history exceeds safe bound');
        }
        return $rows;
    }

    private function family(PDO $sif, int $insc, int $idpag): array
    {
        // Compare the union of invoice sources: no fiscal invoice can escape
        // reconciliation simply because its fact_rels origin was omitted.
        $rels = $this->all($sif, 'SELECT DISTINCT UUID_FACTURA FROM fact_rels
            WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? ORDER BY UUID_FACTURA LIMIT 51', ['INSCRIPCIO', $insc]);
        $lines = $this->all($sif, 'SELECT DISTINCT UUID_FACTURA FROM factura_linia
            WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? ORDER BY UUID_FACTURA LIMIT 51', ['INSCRIPCIO', $insc]);
        $fromRels = array_map(static fn (array $r): string => strtolower((string) $r['UUID_FACTURA']), $rels);
        $fromLines = array_map(static fn (array $r): string => strtolower((string) $r['UUID_FACTURA']), $lines);
        if ($fromRels === [] || count($fromRels) > 50 || $fromRels !== $fromLines) {
            throw SifException::conflict('UC023 complete enrollment fiscal family cannot be established');
        }
        $invoices = [];
        foreach ($fromRels as $uuid) {
            $in = $this->all($sif, 'SELECT UUID_FACTURA, TOTAL, ESTAT_FACTURA, TIPUS_FACTURA,
                TIPUS_SERIE, BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA = ?', [$uuid]);
            if (count($in) !== 1) {
                throw SifException::conflict('UC023 invoice header missing or ambiguous');
            }
            $header = $in[0];
            $rect = $this->one($sif, 'SELECT COUNT(*) FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICADA = ? OR UUID_FACTURA_RECTIFICATIVA = ?', [$uuid, $uuid]);
            $relations = $this->all($sif, 'SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE
                FROM fact_rels WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 202', [$uuid]);
            $items = $this->all($sif, 'SELECT ID, SOURCE_TYPE, SOURCE_ID, TOTAL, DESC_IMPORT
                FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE LIMIT 22', [$uuid]);
            if (count($relations) > 200 || count($items) > 21) {
                throw SifException::conflict('UC023 invoice contains excessive relation or fiscal lines');
            }
            $invoices[] = [
                'uuid_factura' => strtolower((string) $header['UUID_FACTURA']),
                'total' => self::money($header['TOTAL']),
                'estat_factura' => (string) $header['ESTAT_FACTURA'],
                'tipus_factura' => (string) $header['TIPUS_FACTURA'],
                'tipus_serie' => (string) $header['TIPUS_SERIE'],
                'billing_nif' => (string) $header['BILLING_NIF_CIF'],
                'has_rectification' => (int) $rect > 0,
                'relations' => array_map(static fn (array $row): array => [
                    'source_type' => $row['SOURCE_TYPE'], 'source_id' => $row['SOURCE_ID'],
                    'relation_type' => $row['RELATION_TYPE'],
                ], $relations),
                'lines' => array_map(static fn (array $row): array => [
                    'id' => $row['ID'], 'source_type' => $row['SOURCE_TYPE'],
                    'source_id' => $row['SOURCE_ID'], 'total' => self::signedMoney($row['TOTAL']),
                    'desc_import' => self::money($row['DESC_IMPORT']),
                ], $items),
            ];
        }
        $invoiceParams = implode(',', array_fill(0, count($fromRels), '?'));
        // Include every invoice allocation for any CHARGE touching the family.
        // A mixed receipt with a foreign invoice is then rejected by the plan.
        $pay = $this->all($sif, "SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT,
                pa.TIPUS_ASSIGNACIO, pt.IMPORT AS PAYMENT_AMOUNT, pt.ESTAT,
                pt.TIPUS_MOVIMENT, pt.SOURCE_CHANNEL, pt.METODE, pt.IDPAG, pt.DATA_MOVIMENT
            FROM payment_allocation pa
            JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_PAYMENT IN (
                SELECT DISTINCT UUID_PAYMENT FROM payment_allocation
                WHERE UUID_FACTURA IN ($invoiceParams)
            ) ORDER BY pa.UUID_PAYMENT, pa.UUID_FACTURA LIMIT 2001", $fromRels);
        if ($pay === [] || count($pay) > 2000) {
            throw SifException::conflict('UC023 confirmed fiscal family has no bounded payments');
        }
        $allocations = [];
        $paymentIds = [];
        foreach ($pay as $row) {
            $uuidPayment = strtolower((string) $row['UUID_PAYMENT']);
            $paymentIds[$uuidPayment] = true;
            $allocations[] = [
                'uuid_payment' => $uuidPayment,
                'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
                'amount' => self::money($row['IMPORT_ASSIGNAT']),
                'allocation_type' => $row['TIPUS_ASSIGNACIO'],
                'payment_status' => $row['ESTAT'], 'movement_type' => $row['TIPUS_MOVIMENT'],
                'source_channel' => $row['SOURCE_CHANNEL'], 'method' => $row['METODE'],
                'idpag' => $row['IDPAG'], 'payment_amount' => self::money($row['PAYMENT_AMOUNT']),
                'movement_date' => (string) $row['DATA_MOVIMENT'],
            ];
        }
        // An IDPAG-level historical/special movement outside this family
        // cannot be silently discarded from WEB payment projection.
        $orphan = $this->one($sif, "SELECT COUNT(*) FROM payment_transaction pt
            WHERE pt.IDPAG = ? AND pt.ESTAT = 'CONFIRMED'
              AND (pt.TIPUS_MOVIMENT <> 'CHARGE'
                OR NOT EXISTS (SELECT 1 FROM payment_allocation pa
                  WHERE pa.UUID_PAYMENT = pt.UUID_PAYMENT
                    AND pa.UUID_FACTURA IN ($invoiceParams)))", array_merge([$idpag], $fromRels));
        if ((int) $orphan !== 0) {
            throw SifException::conflict('UC023 confirmed IDPAG money is outside complete fiscal family');
        }
        $paymentList = array_keys($paymentIds);
        $paymentParams = implode(',', array_fill(0, count($paymentList), '?'));
        $fundRows = $this->all($sif, "SELECT UUID_PAYMENT, UUID_FACTURA, ID_FACTURA_LINIA,
                ID_INSC_ORIGEN, ID_INSC_DESTI, MOVEMENT_TYPE, IMPORT, CURRENCY
            FROM enrollment_fund_movement
            WHERE UUID_PAYMENT IN ($paymentParams) OR UUID_FACTURA IN ($invoiceParams)
            ORDER BY ID LIMIT 2001", array_merge($paymentList, $fromRels));
        if (count($fundRows) > 2000) {
            throw SifException::conflict('UC023 enrollment funds exceed safe projection limit');
        }
        $funds = array_map(static fn (array $row): array => [
            'uuid_payment' => $row['UUID_PAYMENT'], 'uuid_factura' => $row['UUID_FACTURA'],
            'id_factura_linia' => $row['ID_FACTURA_LINIA'],
            'id_insc_origen' => $row['ID_INSC_ORIGEN'], 'id_insc_desti' => $row['ID_INSC_DESTI'],
            'movement_type' => $row['MOVEMENT_TYPE'], 'amount' => self::money($row['IMPORT']),
            'currency' => $row['CURRENCY'],
        ], $fundRows);
        return compact('invoices', 'allocations', 'funds');
    }

    private function all(PDO $db, string $sql, array $params): array
    {
        $query = $db->prepare($sql);
        $query->execute($params);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::conflict('UC023 unable to read complete SIF snapshot');
        }
        return $rows;
    }

    private function one(PDO $db, string $sql, array $params): mixed
    {
        $query = $db->prepare($sql);
        $query->execute($params);
        return $query->fetchColumn();
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)
            || (int) $value <= 0 || (string) (int) $value !== (string) $value) {
            throw SifException::conflict('UC023 WEB enrollment has invalid identifier');
        }
        return (int) $value;
    }

    private static function money(mixed $value): string
    {
        $raw = (string) $value;
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw SifException::conflict('UC023 source database amount is not exact decimal EUR');
        }
        [$whole, $dec] = array_pad(explode('.', $raw, 2), 2, '');
        return $whole . '.' . str_pad($dec, 2, '0', STR_PAD_RIGHT);
    }

    private static function signedMoney(mixed $value): string
    {
        $raw = (string) $value;
        return str_starts_with($raw, '-')
            ? '-' . self::money(substr($raw, 1)) : self::money($raw);
    }

    private static function cents(mixed $value): int
    {
        $money = self::money($value);
        [$euros, $fraction] = explode('.', $money);
        return (int) $euros * 100 + (int) $fraction;
    }
}
