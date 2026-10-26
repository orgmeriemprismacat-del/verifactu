<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * SIF+WEB bounded READ ONLY proof source for one PACK/GRUP obligation.
 * No transactions are shared between hosts and no write-capable method is used.
 * Ambiguous history must remain REVIEW_REQUIRED, not inferred as paid.
 */
final class PdoLegacySharedEnrollmentEconomicSource
{
    private const DB_PAIRS = [
        'development' => ['sif_dev', 'web_dev'],
        'preproduction' => ['sif_pre', 'web_pre'],
    ];

    public function __construct(private PDO $sif, private PDO $web)
    {
        if ($sif === $web) throw SifException::conflict('UC082 requires independent source sessions');
    }

    /** @return array<string,mixed> Capture with explicit source completeness. */
    public function read(array $request, string $environment): array
    {
        if (!isset(self::DB_PAIRS[$environment]) || $this->sif->inTransaction() || $this->web->inTransaction()) {
            throw SifException::conflict('UC082 disallows this source environment or existing transaction');
        }
        $idpag = $request['idpag'] ?? null;
        $type = $request['source_type'] ?? null;
        $op = $request['uuid_operation'] ?? null;
        $payment = $request['required_uuid_payment'] ?? null;
        if ((!is_int($idpag) && !is_string($idpag))
            || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$idpag)
            || (int)$idpag > 2147483647 || !in_array($type, ['GRUP','PACK'], true)
            || !self::uuid($op) || !self::uuid($payment)) {
            throw SifException::validation('UC082 shared read scope invalid');
        }
        $idpag = (int)$idpag;
        foreach ([$this->sif, $this->web] as $i => $db) {
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== self::DB_PAIRS[$environment][$i]) {
                throw SifException::conflict('UC082 physical source database mismatch');
            }
        }
        $this->assertInnoDb($this->sif, [
            'commercial_operation', 'commercial_operation_line', 'operation_line_invoice_link',
            'factura', 'factura_linia', 'factura_rectificacio',
            'payment_transaction', 'payment_allocation', 'enrollment_fund_movement',
            'shared_receipt_fund_ownership',
        ]);
        $this->assertInnoDb($this->web, ['inscripcions']);
        foreach ([$this->sif, $this->web] as $db) {
            if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false
                || $db->exec('SET TRANSACTION READ ONLY') === false) {
                throw SifException::unavailable('UC082 read-only isolation could not be set');
            }
        }
        try {
            if (!$this->sif->beginTransaction() || !$this->web->beginTransaction()) {
                throw SifException::unavailable('UC082 read-only snapshots unavailable');
            }
            $started = gmdate('Y-m-d\TH:i:s\Z');
            $operation = $this->rows($this->sif,
                'SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT,CURRENCY FROM commercial_operation WHERE UUID_OPERATION=?',
                [$op], 1);
            $expectedSource = $type === 'GRUP' ? 'GRUP_INVOICE' : 'PACK_PAYMENT';
            $expectedPrefix = 'IDPAG:' . $idpag;
            if (count($operation) !== 1 || $operation[0]['SOURCE_TYPE'] !== $expectedSource
                || $operation[0]['CURRENCY'] !== 'EUR'
                || ($type === 'GRUP' && (string)$operation[0]['SOURCE_ID'] !== $expectedPrefix)
                || ($type === 'PACK' && !str_starts_with((string)$operation[0]['SOURCE_ID'], $expectedPrefix . '|PACK:'))) {
                return $this->reviewAndClose('UC082_SHARED_COMMERCIAL_OPERATION_UNMATCHED');
            }
            // Select every row under IDPAG, not only the desired TYPE/status;
            // an omitted/moved enrollment is a reason to review, not disappear.
            $web = $this->rows($this->web,
                'SELECT ID,IDPAG,TIPUS_INSC,A_PAGAR,PAGAMENT,`INSC CURS` AS INSC_STATUS
                 FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501', [$idpag], 500);
            if ($web === []) return $this->reviewAndClose('UC082_SHARED_WEB_INSCRIPTIONS_MISSING');
            $inscriptions = [];
            $ids = [];
            foreach ($web as $row) {
                if (!in_array((string)($row['INSC_STATUS'] ?? ''), ['0','1','M'], true)) {
                    return $this->reviewAndClose('UC082_SHARED_ACADEMIC_HISTORY_REVIEW');
                }
                $id = (int)($row['ID'] ?? 0);
                if ($id <= 0 || isset($ids[$id])) return $this->reviewAndClose('UC082_SHARED_WEB_SCOPE_INVALID');
                $ids[$id] = true;
                $inscriptions[] = ['id' => $id, 'idpag' => $row['IDPAG'],
                    'tipus_insc' => $row['TIPUS_INSC'], 'a_pagar' => (string)$row['A_PAGAR'],
                    'pagament' => $row['PAGAMENT'] === null ? null : (string)$row['PAGAMENT']];
            }
            $commercial = $this->rows($this->sif,
                'SELECT UUID_LINE,SNAPSHOT_JSON,NET_AMOUNT FROM commercial_operation_line
                 WHERE UUID_OPERATION=? ORDER BY ORDRE LIMIT 501', [$op], 500);
            if ($commercial === [] || count($commercial) !== count($inscriptions)) {
                return $this->reviewAndClose('UC082_SHARED_COMMERCIAL_LINES_INCOMPLETE');
            }
            $caps = [];
            $net = 0;
            foreach ($commercial as $row) {
                $snapshot = json_decode((string)$row['SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
                $id = is_array($snapshot) ? (int)($snapshot['source_id'] ?? 0) : 0;
                if ($id <= 0 || !isset($ids[$id]) || isset($caps[$id])
                    || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO') {
                    return $this->reviewAndClose('UC082_SHARED_COMMERCIAL_ORIGIN_UNVERIFIED');
                }
                $caps[$id] = ['id_insc' => $id, 'net_amount' => (string)$row['NET_AMOUNT']];
                $net += DecimalAmount::cents((string)$row['NET_AMOUNT']);
            }
            if ($net !== DecimalAmount::cents((string)$operation[0]['NET_AMOUNT'])) {
                return $this->reviewAndClose('UC082_SHARED_CONTRACT_SUM_CONFLICT');
            }
            $idMarks = self::marks(count($ids));
            $params = array_keys($ids);
            $lifecycle = $this->rows($this->sif,
                'SELECT ID FROM enrollment_fund_movement WHERE
                 (ID_INSC_ORIGEN IN (' . $idMarks . ') OR ID_INSC_DESTI IN (' . $idMarks . "))
                  AND MOVEMENT_TYPE <> 'EXTERNAL_ALLOCATION' LIMIT 1", [...$params,...$params], 1);
            if ($lifecycle !== []) return $this->reviewAndClose('UC082_SHARED_LIFECYCLE_REVIEW_REQUIRED');
            $invoices = $this->rows($this->sif,
                'SELECT DISTINCT fl.UUID_FACTURA, f.ESTAT_FACTURA, f.TIPUS_FACTURA
                 FROM commercial_operation_line col
                 JOIN operation_line_invoice_link l ON l.UUID_LINE=col.UUID_LINE
                 JOIN factura_linia fl ON fl.ID=l.FACTURA_LINE_ID
                 JOIN factura f ON f.UUID_FACTURA=fl.UUID_FACTURA
                 WHERE col.UUID_OPERATION=? LIMIT 501', [$op], 500);
            if ($invoices === []) return $this->reviewAndClose('UC082_SHARED_INVOICE_COVERAGE_MISSING');
            $invoiceIds = [];
            foreach ($invoices as $row) {
                if ($row['ESTAT_FACTURA'] !== 'ISSUED' || $row['TIPUS_FACTURA'] !== 'F1') {
                    return $this->reviewAndClose('UC082_SHARED_INVOICE_HISTORY_REVIEW');
                }
                $invoiceIds[] = $row['UUID_FACTURA'];
            }
            $invoiceMarks = self::marks(count($invoiceIds));
            $rectified = $this->rows($this->sif,
                'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA IN (' . $invoiceMarks
                . ') OR UUID_FACTURA_RECTIFICATIVA IN (' . $invoiceMarks . ') LIMIT 1',
                [...$invoiceIds,...$invoiceIds], 1);
            if ($rectified !== []) return $this->reviewAndClose('UC082_SHARED_RECTIFICATION_HISTORY_REVIEW');
            $foreignInvoices = $this->rows($this->sif,
                "SELECT fl.ID FROM factura_linia fl JOIN factura f ON f.UUID_FACTURA=fl.UUID_FACTURA
                 WHERE fl.SOURCE_TYPE='INSCRIPCIO' AND fl.SOURCE_ID IN (" . $idMarks
                    . ") AND fl.UUID_FACTURA NOT IN (" . $invoiceMarks
                    . ") AND f.ESTAT_FACTURA='ISSUED' LIMIT 1",
                [...$params,...$invoiceIds], 1);
            if ($foreignInvoices !== []) return $this->reviewAndClose('UC082_SHARED_OTHER_INVOICE_HISTORY_REVIEW');
            $allocationRows = $this->rows($this->sif,
                "SELECT pa.UUID_PAYMENT,pa.UUID_FACTURA,pa.IMPORT_ASSIGNAT AS AMOUNT,
                        pt.IMPORT AS RECEIPT_AMOUNT,pt.ESTAT AS PAYMENT_STATUS,
                        pt.TIPUS_MOVIMENT AS PAYMENT_TYPE,
                        (SELECT COALESCE(SUM(pa2.IMPORT_ASSIGNAT),0)
                         FROM payment_allocation pa2 WHERE pa2.UUID_PAYMENT=pa.UUID_PAYMENT) AS GLOBAL_ALLOCATED
                 FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA IN (
                    SELECT DISTINCT fl.UUID_FACTURA FROM commercial_operation_line col
                    JOIN operation_line_invoice_link l ON l.UUID_LINE=col.UUID_LINE
                    JOIN factura_linia fl ON fl.ID=l.FACTURA_LINE_ID WHERE col.UUID_OPERATION=?
                 ) ORDER BY pa.UUID_PAYMENT,pa.UUID_FACTURA,pa.ID LIMIT 5001", [$op], 5000);
            $allocations = [];
            $coveredPayments = [];
            foreach ($allocationRows as $row) {
                $coveredPayments[strtolower((string)$row['UUID_PAYMENT'])] = true;
                $allocations[] = [
                    'uuid_payment' => (string)$row['UUID_PAYMENT'],
                    'uuid_factura' => (string)$row['UUID_FACTURA'],
                    'amount' => (string)$row['AMOUNT'],
                    'receipt_amount' => (string)$row['RECEIPT_AMOUNT'],
                    'global_allocated' => (string)$row['GLOBAL_ALLOCATED'],
                    'status' => (string)$row['PAYMENT_STATUS'],
                    'movement_type' => (string)$row['PAYMENT_TYPE']];
            }
            $paidRows = $this->rows($this->sif,
                "SELECT UUID_PAYMENT,TIPUS_MOVIMENT FROM payment_transaction
                 WHERE IDPAG=? AND ESTAT='CONFIRMED' LIMIT 501", [$idpag], 500);
            if ($paidRows === [] || count($paidRows) !== count($coveredPayments)) {
                return $this->reviewAndClose('UC082_SHARED_CONFIRMED_PAYMENT_SCOPE_INCOMPLETE');
            }
            foreach ($paidRows as $row) {
                if ($row['TIPUS_MOVIMENT'] !== 'CHARGE'
                    || !isset($coveredPayments[strtolower((string)$row['UUID_PAYMENT'])])) {
                    return $this->reviewAndClose('UC082_SHARED_OUTSIDE_FAMILY_PAYMENT_REVIEW');
                }
            }
            $fundRows = $this->rows($this->sif,
                'SELECT fm.UUID_PAYMENT,fm.UUID_FACTURA,fm.ID_FACTURA_LINIA,fm.ID_INSC_DESTI,
                    fm.IMPORT,fm.MOVEMENT_TYPE,fm.CURRENCY,
                    own.UUID_MOVEMENT AS OWNER_EVIDENCE,own.SOURCE_TYPE AS OWNER_SOURCE_TYPE,
                    fl.SOURCE_TYPE AS FISCAL_SOURCE_TYPE,fl.SOURCE_ID AS FISCAL_SOURCE_ID,
                    col.UUID_OPERATION AS LINE_OPERATION,l.LINK_TYPE
                 FROM enrollment_fund_movement fm
                 LEFT JOIN shared_receipt_fund_ownership own
                   ON own.UUID_MOVEMENT=fm.UUID_MOVEMENT AND own.UUID_PAYMENT=fm.UUID_PAYMENT
                 LEFT JOIN factura_linia fl ON fl.ID=fm.ID_FACTURA_LINIA
                    AND fl.UUID_FACTURA=fm.UUID_FACTURA
                 LEFT JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID=fl.ID
                 LEFT JOIN commercial_operation_line col ON col.UUID_LINE=l.UUID_LINE
                 WHERE fm.UUID_OPERATION=? ORDER BY fm.ID LIMIT 5001', [$op], 5000);
            $lots = [];
            foreach ($fundRows as $row) {
                if ($row['CURRENCY'] !== 'EUR') return $this->reviewAndClose('UC082_SHARED_CURRENCY_CONFLICT');
                $lots[] = ['uuid_payment'=>(string)$row['UUID_PAYMENT'],
                    'uuid_factura'=>(string)$row['UUID_FACTURA'],
                    'invoice_line_id'=>(int)$row['ID_FACTURA_LINIA'],
                    'id_insc'=>(int)$row['ID_INSC_DESTI'],'amount'=>(string)$row['IMPORT'],
                    'movement_type'=>(string)$row['MOVEMENT_TYPE'],
                    'owner_evidence'=>(string)($row['OWNER_EVIDENCE']??''),
                    'owner_source_type'=>(string)($row['OWNER_SOURCE_TYPE']??''),
                    'fiscal_source_type'=>(string)($row['FISCAL_SOURCE_TYPE']??''),
                    'fiscal_source_id'=>(int)$row['FISCAL_SOURCE_ID'],
                    'line_operation'=>(string)($row['LINE_OPERATION']??''),
                    'link_type'=>(string)($row['LINK_TYPE']??'')];
            }
            $capture = ['scope_complete'=>true,'source_type'=>$type,'idpag'=>$idpag,'currency'=>'EUR',
                'uuid_operation'=>$op,'required_uuid_payment'=>$payment,
                'commercial_lines'=>array_values($caps),'web_inscriptions'=>$inscriptions,
                'allocations'=>$allocations,'fund_lots'=>$lots];
            // These are read-only transactions; no cross-host atomic instant.
            if (!$this->web->commit() || !$this->sif->commit()) {
                throw SifException::unavailable('UC082 read-only source commit failed');
            }
            return ['capture'=>$capture,'read_started_at'=>$started,
                'read_finished_at'=>gmdate('Y-m-d\TH:i:s\Z'),
                'cross_host_atomicity_verified'=>false];
        } catch (\Throwable $error) {
            foreach ([$this->web,$this->sif] as $db) {
                if ($db->inTransaction()) $db->rollBack();
            }
            throw $error;
        }
    }

    private function reviewAndClose(string $code): array
    {
        if (!$this->web->commit() || !$this->sif->commit()) {
            throw SifException::unavailable('UC082 partial source commit failed');
        }
        return ['source_status'=>'REVIEW_REQUIRED','source_code'=>$code,
            'cross_host_atomicity_verified'=>false];
    }

    private function assertInnoDb(PDO $db,array $tables): void
    {
        $rows=$this->rows($db,
            'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . self::marks(count($tables)) . ')',
            $tables, count($tables));
        if (count($rows)!==count($tables))throw SifException::conflict('UC082 source schema incomplete');
        foreach($rows as $row)if(strtoupper((string)$row['ENGINE'])!=='INNODB'){
            throw SifException::conflict('UC082 source requires InnoDB');
        }
    }

    private function rows(PDO $db,string $sql,array $args,int $limit): array
    {
        $stmt=$db->prepare($sql);
        if($stmt===false||!$stmt->execute($args))throw SifException::unavailable('UC082 source SELECT unavailable');
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>$limit)throw SifException::conflict('UC082 source bound exceeded');
        return $rows;
    }

    private static function marks(int $count): string
    {
        return implode(',',array_fill(0,$count,'?'));
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D',$value)===1;
    }
}
