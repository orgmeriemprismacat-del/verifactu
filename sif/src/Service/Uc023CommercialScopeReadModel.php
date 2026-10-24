<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;

/**
 * UC-002/023: read-only SIF commercial and invoice identity preflight.
 * An observed snapshot is NOT a locked approval to charge or issue an F1.
 */
final class Uc023CommercialScopeReadModel
{
    /**
     * Resolve an operation from an enrollment and IDPAG already re-read by
     * the authorized WEB-side server. No browser-supplied UUID_OPERATION.
     * Multiple events or corrupt source identity always require review.
     */
    public function resolveEnrollment(
        PDO $db, int $idInsc, int $idpag, string $amount
    ): array {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid UC023 enrollment payment scope');
        }
        $prefix = 'ID_INSC:' . $idInsc . '|IDPAG:' . $idpag . '|PAID_BEFORE:';
        $stmt = $db->prepare(
            "SELECT UUID_OPERATION, SOURCE_ID FROM commercial_operation
              WHERE SOURCE_TYPE = 'CURS_PAYMENT'
                AND SOURCE_ID LIKE CONCAT(?, CHAR(37))
              ORDER BY UUID_OPERATION LIMIT 3"
        );
        if (!$stmt || $stmt->execute([$prefix]) !== true) {
            throw SifException::unavailable('UC023 commercial operation lookup unavailable');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::conflict('UC023 enrollment has no unique frozen payment operation');
        }
        $found = $rows[0];
        if (!is_array($found) || !self::uuid($found['UUID_OPERATION'] ?? null)
            || preg_match('/^' . preg_quote($prefix, '/') . '[0-9]+$/D',
                (string) ($found['SOURCE_ID'] ?? '')) !== 1) {
            throw SifException::conflict('UC023 source operation is not uniquely bound to this enrollment');
        }
        $scope = $this->inspect($db, $found['UUID_OPERATION'], $amount);
        if ($scope['inscription_id'] !== $idInsc || $scope['idpag'] !== $idpag
            || ($scope['payment_authorized'] ?? null) !== false) {
            throw SifException::conflict('UC023 source/payment identity changed on re-read');
        }
        return $scope;
    }

    public function inspect(PDO $db, string $operationUuid, string $receiptAmount): array
    {
        if (!self::uuid($operationUuid)) {
            throw SifException::validation('Invalid UC023 commercial operation UUID');
        }
        $operation = (new CommercialOperationRepository())->findByUuid(
            $db, strtolower($operationUuid), false
        );
        if (!is_array($operation)) {
            throw SifException::notFound('UC023 commercial operation not found');
        }
        $source = (string) ($operation['SOURCE_ID'] ?? '');
        if (($operation['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
            || preg_match('/^ID_INSC:([1-9][0-9]*)\\|IDPAG:([1-9][0-9]*)\\|PAID_BEFORE:([0-9]+)$/D',
                $source, $groups) !== 1) {
            throw SifException::conflict('UC023 source is not an immutable CURS_PAYMENT receipt');
        }
        $idInsc = self::positive($groups[1]);
        $idpag = self::positive($groups[2]);

        $coverage = $this->select($db,
            "SELECT UUID_FACTURA, COVERED_AMOUNT, BILLING_NIF_CIF
               FROM commercial_course_invoice_coverage
              WHERE SOURCE_TYPE = 'CURS' AND SOURCE_ID = ?
              ORDER BY UUID_FACTURA",
            [(string) $idInsc]);
        $relations = $this->select($db,
            "SELECT f.UUID_FACTURA, f.TIPUS_FACTURA, f.ESTAT_FACTURA,
                    f.TOTAL, f.BILLING_NIF_CIF,
                    (SELECT COUNT(*) FROM factura_rectificacio x
                      WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA) AS RECTIFICATIONS
               FROM fact_rels r
               JOIN factura f ON f.UUID_FACTURA = r.UUID_FACTURA
              WHERE r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?
              ORDER BY f.UUID_FACTURA",
            [(string) $idInsc]);
        // A different CURS/CURS_PAYMENT operation may already point to a
        // prior invoice even when this exact operation has no fiscal UUID.
        // A missing historic relation is a REVIEW condition, never "no F1".
        $operations = $this->select($db,
            "SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, CURRENCY
               FROM commercial_operation
              WHERE (SOURCE_TYPE = 'CURS' AND SOURCE_ID = ?)
                 OR (SOURCE_TYPE = 'CURS_PAYMENT'
                     AND SOURCE_ID LIKE CONCAT('ID_INSC:', ?, '|IDPAG:%'))
              ORDER BY UUID_OPERATION LIMIT 201",
            [(string) $idInsc, (string) $idInsc]);
        if (count($operations) > 200) {
            throw SifException::conflict('UC023 commercial operation history too large');
        }
        return self::validateSnapshot($operation, $receiptAmount,
            $idInsc, $idpag, $coverage, $relations, $operations);
    }

    /** Validates supplied SQL rows; available to offline tests without PDO. */
    public static function validateSnapshot(
        array $operation, string $amount, int $idInsc, int $idpag,
        array $coverage, array $relations, array $operations
    ): array {
        $source = 'ID_INSC:' . $idInsc . '|IDPAG:' . $idpag . '|PAID_BEFORE:';
        if (($operation['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
            || !str_starts_with((string) ($operation['SOURCE_ID'] ?? ''), $source)
            || !self::uuid($operation['UUID_OPERATION'] ?? null)) {
            throw SifException::conflict('UC023 commercial source identity changed');
        }
        // Strict commercial amount check uses the same SIF domain service as
        // the atomic first-F1 writer. Never infer cents from JS/float.
        $scope = (new CourseCommercialReceiptScope())->resolve(
            $operation, $idInsc, $idpag, $amount
        );
        $ledger = [];
        foreach ($coverage as $row) {
            if (!is_array($row) || !self::uuid($row['UUID_FACTURA'] ?? null)
                || !is_string($row['BILLING_NIF_CIF'] ?? null)) {
                throw SifException::conflict('UC023 course coverage is incomplete');
            }
            $uuid = strtolower($row['UUID_FACTURA']);
            if (isset($ledger[$uuid])) throw SifException::conflict('Duplicate course invoice coverage');
            $ledger[$uuid] = [
                'amount'=>self::cents((string) ($row['COVERED_AMOUNT'] ?? '')),
                'nif'=>trim($row['BILLING_NIF_CIF']),
            ];
            if ($ledger[$uuid]['amount'] <= 0 || $ledger[$uuid]['nif'] === '') {
                throw SifException::conflict('Invalid course fiscal coverage');
            }
        }
        $actual = [];
        foreach ($relations as $row) {
            if (!is_array($row) || !self::uuid($row['UUID_FACTURA'] ?? null)) {
                throw SifException::conflict('Invalid course relation');
            }
            $uuid = strtolower($row['UUID_FACTURA']);
            if (isset($actual[$uuid])) continue; // Multiple relation rows are valid.
            if (($row['TIPUS_FACTURA'] ?? null) !== 'F1'
                || ($row['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || (int) ($row['RECTIFICATIONS'] ?? -1) !== 0
                || !isset($ledger[$uuid])
                || self::cents((string) ($row['TOTAL'] ?? '')) !== $ledger[$uuid]['amount']
                || trim((string) ($row['BILLING_NIF_CIF'] ?? '')) !== $ledger[$uuid]['nif']) {
                throw SifException::conflict('Historic course invoice requires fiscal reconciliation');
            }
            $actual[$uuid] = true;
        }
        if (count($actual) !== count($ledger)) {
            throw SifException::conflict('UC023 course fiscal coverage ledger is not reconciled');
        }
        $primary = strtolower(trim((string) ($operation['UUID_FACTURA'] ?? '')));
        $found = false;
        foreach ($operations as $sourceOperation) {
            if (!is_array($sourceOperation)
                || ($sourceOperation['CURRENCY'] ?? null) !== 'EUR'
                || !self::uuid($sourceOperation['UUID_OPERATION'] ?? null)) {
                throw SifException::conflict('UC023 commercial history is invalid');
            }
            $historyType = $sourceOperation['SOURCE_TYPE'] ?? null;
            $historySource = (string) ($sourceOperation['SOURCE_ID'] ?? '');
            if ($historyType === 'CURS') {
                if ($historySource !== (string) $idInsc) {
                    throw SifException::conflict('UC023 historic course identity differs');
                }
            } elseif ($historyType === 'CURS_PAYMENT') {
                if (preg_match('/^ID_INSC:([1-9][0-9]*)\\|IDPAG:([1-9][0-9]*)\\|PAID_BEFORE:([0-9]+)$/D',
                    $historySource, $matches) !== 1
                    || $matches[1] !== (string) $idInsc) {
                    throw SifException::conflict('UC023 historic course payment identity differs');
                }
            } else {
                throw SifException::conflict('UC023 historic operation type invalid');
            }
            $opInvoice = strtolower(trim((string) ($sourceOperation['UUID_FACTURA'] ?? '')));
            if ($opInvoice !== '' && !isset($ledger[$opInvoice])) {
                throw SifException::conflict('UC023 earlier course operation has unreconciled F1');
            }
            if (strcasecmp($sourceOperation['UUID_OPERATION'], $operation['UUID_OPERATION']) === 0) {
                $found = true;
            }
        }
        if (!$found) throw SifException::conflict('UC023 requested operation absent from course history');
        if ($primary !== '' && !isset($ledger[$primary])) {
            throw SifException::conflict('UC023 operation points to an unreconciled invoice');
        }
        // More than one F1 requires specific allocation/routing in the fiscal
        // owner. Never choose one invoice from a list by browser input.
        if (count($ledger) > 1) {
            throw SifException::conflict('UC023 multiple invoice routing requires fiscal reconciliation');
        }
        return [
            'origin'=>'SIF_FROZEN_COMMERCIAL_SCOPE',
            'uuid_operation'=>strtolower($operation['UUID_OPERATION']),
            'inscription_id'=>$idInsc,
            'idpag'=>$idpag,
            'amount'=>self::money(self::cents($amount)),
            'contract_total'=>$scope['contract_total'],
            'invoice_already_issued'=>count($ledger) === 1,
            'uuid_factura'=>count($ledger) === 1 ? array_key_first($ledger) : null,
            'read_only'=>true,
            'consistent_snapshot'=>false,
            'requires_locked_revalidation'=>true,
            'billing_snapshot_confirmed'=>false,
            'payment_authorized'=>false,
            'invoice_issuance_authorized'=>false,
        ];
    }

    private function select(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || $stmt->execute($params) !== true) {
            throw SifException::unavailable('UC023 read-only commercial scope unavailable');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 100) {
            throw SifException::conflict('UC023 commercial scope is incomplete or excessive');
        }
        return $rows;
    }
    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match(
            '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $v
        ) === 1;
    }
    private static function positive(string $v): int
    {
        if (preg_match('/^[1-9][0-9]*$/D', $v) !== 1
            || strlen($v) > strlen((string) PHP_INT_MAX)
            || (strlen($v) === strlen((string) PHP_INT_MAX)
                && strcmp($v, (string) PHP_INT_MAX) > 0)) {
            throw SifException::validation('UC023 SIF commercial identity out of range');
        }
        return (int) $v;
    }
    private static function cents(string $v): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $v) !== 1) {
            throw SifException::validation('Invalid exact EUR amount');
        }
        [$whole,$part] = array_pad(explode('.', $v, 2),2,'');
        return (int) $whole * 100 + (int) str_pad($part,2,'0',STR_PAD_RIGHT);
    }
    private static function money(int $v): string
    {
        return intdiv($v,100) . '.' . str_pad((string) ($v%100),2,'0',STR_PAD_LEFT);
    }
}
