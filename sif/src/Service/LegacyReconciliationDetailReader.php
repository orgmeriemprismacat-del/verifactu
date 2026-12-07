<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-053 bounded detail for the canonical reconciliation capture.
 *
 * Reads inside the caller's two source transactions; never begins, commits or
 * repairs either source. The scalar payment rules remain owned by the existing
 * ConfirmedInvoicePaymentBalanceReader and PaymentStatusCalculator. The narrow
 * simple-invoice eligibility follows the reviewed #918 detailed source contract
 * (80a78582d1559a8941e136a38f432acba16ea1ee); it does not import LEGACY_IDENTITY.
 * Shared/lifecycle/rectification history is evidence for review, not a financial
 * mismatch inferred from an enrollment's A_PAGAR or from a shared receipt.
 */
final class LegacyReconciliationDetailReader
{
    public const CONTRACT = 'UC053-DETAIL-1';
    public const DIFFERENCES = [
        'SIF_RELATION_INVALID', 'SIF_RELATION_AMBIGUOUS', 'SIF_INVOICE_MISSING',
        'WEB_LINK_MISSING', 'WEB_LINK_DUPLICATE', 'WEB_LINK_CONFLICT',
        'SIF_PAYMENT_STATE_CONFLICT', 'PAYMENT_AMOUNT_CONFLICT',
        'PAYMENT_BALANCE_REVIEW', 'ECONOMIC_HISTORY_REVIEW',
    ];
    private const RELATION_LIMIT = 100;
    private const SOURCE_LIMIT = 1000;
    private const PAYMENT_LIMIT = 500;
    private bool $schemaChecked = false;

    public function __construct(private \PDO $sif, private \PDO $web)
    {
    }

    public function capture(int $enrollmentId): array
    {
        $this->sessions($enrollmentId, true);
        $this->schema();
        $selected = $this->selectedRelations($enrollmentId);
        $webRows = $this->rows($this->web,
            'SELECT ID, IDPAG, FACTURA_RELACIONADA, A_PAGAR, PAGAMENT
             FROM inscripcions WHERE ID=? ORDER BY ID LIMIT 2', [$enrollmentId], 1);
        $legacy = $webRows === [] ? null : [
            'idpag' => $this->reference($webRows[0]['IDPAG']),
            'factura_relacionada' => $this->reference($webRows[0]['FACTURA_RELACIONADA']),
            'due_amount' => $this->money($webRows[0]['A_PAGAR']),
            'paid_amount' => $this->money($webRows[0]['PAGAMENT']),
        ];
        $byInvoice = [];
        foreach ($selected as $relation) {
            $uuid = $this->uuid($relation['UUID_FACTURA'] ?? null);
            $byInvoice[$uuid][] = $relation;
        }
        ksort($byInvoice, SORT_STRING);
        $invoices = [];
        $allCodes = [];
        foreach ($byInvoice as $uuid => $targetRelations) {
            $codes = [];
            $fiscal = $this->rows($this->sif,
                'SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_FACTURA, ESTAT_FACTURA,
                        ESTAT_COBRAMENT, ESTAT_AEAT, SOURCE_CHANNEL, TOTAL
                 FROM factura WHERE UUID_FACTURA=? ORDER BY UUID_FACTURA LIMIT 2', [$uuid], 1);
            $relations = $this->rows($this->sif,
                'SELECT r.ID, r.SOURCE_TYPE, r.SOURCE_ID, r.RELATION_TYPE, r.ID_FACTURA_LINIA,
                        r.IDPAG, r.DS_ORDER, r.FACTURA_RELACIONADA,
                        l.UUID_FACTURA AS LINE_UUID, l.SOURCE_TYPE AS LINE_SOURCE_TYPE,
                        l.SOURCE_ID AS LINE_SOURCE_ID
                 FROM fact_rels r LEFT JOIN factura_linia l ON l.ID=r.ID_FACTURA_LINIA
                 WHERE r.UUID_FACTURA=? ORDER BY r.ID LIMIT 1001', [$uuid], self::SOURCE_LIMIT);
            $origins = [];
            $otherOrigin = false;
            $sourceRelations = [];
            foreach ($relations as $relation) {
                if ($relation['SOURCE_TYPE'] !== 'INSCRIPCIO') { $otherOrigin = true; continue; }
                $sourceId = $this->positiveId($relation['SOURCE_ID']);
                $origins[$sourceId] = true;
                if ($sourceId !== $enrollmentId) continue;
                $lineId = $relation['ID_FACTURA_LINIA'] === null ? null : $this->positiveId($relation['ID_FACTURA_LINIA']);
                $lineConsistent = $lineId === null || (
                    strtolower((string) ($relation['LINE_UUID'] ?? '')) === $uuid
                    && (($relation['LINE_SOURCE_TYPE'] ?? null) === null || $relation['LINE_SOURCE_TYPE'] === 'INSCRIPCIO')
                    && (($relation['LINE_SOURCE_ID'] ?? null) === null || (string) $relation['LINE_SOURCE_ID'] === (string) $sourceId)
                );
                if (!$lineConsistent) $codes[] = 'SIF_RELATION_INVALID';
                $sourceRelations[] = [
                    'source_id' => $sourceId, 'relation_type' => $this->text($relation['RELATION_TYPE']),
                    'line_id' => $lineId, 'idpag' => $this->reference($relation['IDPAG']),
                    'ds_order' => $this->nullableText($relation['DS_ORDER']),
                    'factura_relacionada' => $this->reference($relation['FACTURA_RELACIONADA']),
                    'line_consistent' => $lineConsistent,
                ];
            }
            if (count($sourceRelations) !== count($targetRelations)) {
                throw SifException::conflict('Reconciliation source relation changed within capture');
            }
            if (count($sourceRelations) > 1) $codes[] = 'SIF_RELATION_AMBIGUOUS';
            $links = $this->rows($this->web,
                'SELECT FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT, SYNC_STATE
                 FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=?
                 ORDER BY FACTURA_RELACIONADA, TIPUS_DOCUMENT, SYNC_STATE, ID LIMIT 501', [$uuid], self::PAYMENT_LIMIT);
            $webRelations = array_map(fn(array $row): array => [
                'factura_relacionada' => $this->reference($row['FACTURA_RELACIONADA']),
                'uuid_factura' => $this->uuid($row['SIF_UUID_FACTURA']),
                'document_type' => $this->text($row['TIPUS_DOCUMENT']),
                'sync_state' => $this->text($row['SYNC_STATE']),
            ], $links);
            $related = $this->rows($this->sif,
                'SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA=? OR UUID_FACTURA_RECTIFICADA=?
                 ORDER BY UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA LIMIT 101',
                [$uuid, $uuid], self::RELATION_LIMIT);
            $relatedUuids = [];
            foreach ($related as $relation) {
                foreach (['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'] as $field) {
                    $other = $this->uuid($relation[$field]);
                    if ($other !== $uuid) $relatedUuids[$other] = true;
                }
            }
            $relatedUuids = array_keys($relatedUuids);
            sort($relatedUuids, SORT_STRING);
            $invoice = [
                'uuid_factura' => $uuid, 'num_visible' => null, 'tipus_factura' => null,
                'estat_factura' => null, 'estat_cobrament' => null, 'estat_aeat' => null,
                'total' => null, 'confirmed_paid_amount' => null, 'calculated_payment_state' => null,
                'economic_scope' => 'MISSING', 'enrollment_count' => count($origins),
                'source_relations' => $sourceRelations, 'web_relations' => $webRelations,
                'related_invoice_uuids' => $relatedUuids,
            ];
            if ($fiscal === []) {
                $codes[] = 'SIF_INVOICE_MISSING';
            } else {
                $f = $fiscal[0];
                foreach (['num_visible' => 'NUM_VISIBLE', 'tipus_factura' => 'TIPUS_FACTURA',
                    'estat_factura' => 'ESTAT_FACTURA', 'estat_cobrament' => 'ESTAT_COBRAMENT', 'estat_aeat' => 'ESTAT_AEAT'] as $key => $column) {
                    $invoice[$key] = $this->nullableText($f[$column]);
                }
                $invoice['total'] = $this->money($f['TOTAL']);
                $bridgeApplicable = in_array($f['TIPUS_FACTURA'], ['F1', 'F2', 'R1', 'R3', 'R4'], true)
                    && in_array($f['ESTAT_FACTURA'], ['ISSUED', 'RECTIFIED'], true)
                    && $f['ESTAT_AEAT'] !== 'NO_VERIFACTU' && $f['SOURCE_CHANNEL'] !== 'MIGRACIO';
                if ($bridgeApplicable && $legacy !== null && $legacy['factura_relacionada'] !== null) {
                    $matching = array_values(array_filter($webRelations,
                        static fn(array $row): bool => $row['factura_relacionada'] === $legacy['factura_relacionada']));
                    if ($matching === []) $codes[] = 'WEB_LINK_MISSING';
                    if (count($matching) > 1) $codes[] = 'WEB_LINK_DUPLICATE';
                    $expectedType = str_starts_with($f['TIPUS_FACTURA'], 'R') ? 'RECTIFICATIVA' : 'INVOICE';
                    foreach ($matching as $row) {
                        if ($row['document_type'] !== $expectedType || $row['sync_state'] !== 'VERIFIED') $codes[] = 'WEB_LINK_CONFLICT';
                    }
                    if (count($origins) === 1 && count($matching) !== count($webRelations)) $codes[] = 'WEB_LINK_CONFLICT';
                    // Other groups can legitimately share an invoice. Their
                    // enrollment scope belongs to UC044/the WEB bridge writer.
                }
                $allocations = $this->rows($this->sif,
                    'SELECT pa.ID, pt.UUID_PAYMENT, pt.ESTAT, pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT
                     FROM payment_allocation pa INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT
                     WHERE pa.UUID_FACTURA=? ORDER BY pa.ID LIMIT 501', [$uuid], self::PAYMENT_LIMIT);
                $movements = $this->rows($this->sif,
                    'SELECT ID, MOVEMENT_TYPE, CURRENCY FROM enrollment_fund_movement
                     WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY ID LIMIT 501',
                    [$enrollmentId, $enrollmentId], self::PAYMENT_LIMIT);
                $simple = count($byInvoice) === 1 && count($origins) === 1 && count($sourceRelations) === 1
                    && $sourceRelations[0]['line_consistent'] && !$otherOrigin
                    && in_array($f['TIPUS_FACTURA'], ['F1', 'F2'], true) && $f['ESTAT_FACTURA'] === 'ISSUED'
                    && $bridgeApplicable && $related === [];
                foreach ($movements as $movement) {
                    if ($movement['MOVEMENT_TYPE'] !== 'EXTERNAL_ALLOCATION' || $movement['CURRENCY'] !== 'EUR') $simple = false;
                }
                foreach ($allocations as $allocation) {
                    if ($allocation['ESTAT'] === 'CONFIRMED' && $allocation['TIPUS_MOVIMENT'] !== 'CHARGE') $simple = false;
                }
                $idpags = [];
                foreach ($sourceRelations as $relation) if ($relation['idpag'] !== null) $idpags[$relation['idpag']] = true;
                foreach (array_keys($idpags) as $idpag) {
                    // Another confirmed receipt with this IDPAG is not silently
                    // attributed to this invoice or divided among its students.
                    $unallocated = $this->rows($this->sif,
                        "SELECT pt.UUID_PAYMENT FROM payment_transaction pt
                         WHERE pt.IDPAG=? AND pt.ESTAT='CONFIRMED' AND NOT EXISTS (
                             SELECT 1 FROM payment_allocation pa
                             WHERE pa.UUID_PAYMENT=pt.UUID_PAYMENT AND pa.UUID_FACTURA=?)
                         ORDER BY pt.ID LIMIT 1", [(string) $idpag, $uuid], 1);
                    if ($unallocated !== []) $simple = false;
                }
                try {
                    // The preceding bounded query and the caller's RR snapshot
                    // bound this canonical reader without duplicating its logic.
                    $invoice['confirmed_paid_amount'] = (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($this->sif, $uuid);
                } catch (SifException $error) {
                    if (!in_array($error->getCode(), [409, 422], true)) throw $error;
                    $codes[] = 'PAYMENT_BALANCE_REVIEW';
                    $simple = false;
                }
                if ($simple && DecimalAmount::cents($invoice['total']) < 0) {
                    $codes[] = 'PAYMENT_BALANCE_REVIEW';
                    $simple = false;
                }
                $invoice['economic_scope'] = $simple ? 'SIMPLE' : 'REVIEW_REQUIRED';
                if ($simple) {
                    $invoice['calculated_payment_state'] = (new PaymentStatusCalculator())->calculate(
                        $invoice['total'], $invoice['confirmed_paid_amount'], '0.00');
                    if ($invoice['calculated_payment_state'] !== $invoice['estat_cobrament']) $codes[] = 'SIF_PAYMENT_STATE_CONFLICT';
                    if ($legacy !== null && $legacy['idpag'] === $sourceRelations[0]['idpag']
                        && DecimalAmount::cents($legacy['paid_amount']) !== DecimalAmount::cents($invoice['confirmed_paid_amount'])) {
                        $codes[] = 'PAYMENT_AMOUNT_CONFLICT';
                    }
                } else {
                    $codes[] = 'ECONOMIC_HISTORY_REVIEW';
                }
            }
            $invoice['diagnostic_codes'] = self::codes($codes);
            $allCodes = array_merge($allCodes, $invoice['diagnostic_codes']);
            $invoices[] = $invoice;
        }
        $allCodes = self::codes($allCodes);
        $result = [
            'contract' => self::CONTRACT, 'source_id' => $enrollmentId,
            'sources' => ['web_enrollment_present' => $legacy !== null, 'sif_relations_present' => $selected !== []],
            'legacy' => $legacy, 'invoices' => $invoices, 'diagnostic_codes' => $allCodes,
            'recommendations' => array_map(static fn(string $code): array => ['code' => $code, 'use_case' => self::owner($code)], $allCodes),
        ];
        self::validate($result, $enrollmentId);
        return $result;
    }

    /** All SIF detail sources remain locked until the caller's terminal commit. */
    public function lockForVerification(int $enrollmentId): void
    {
        $this->sessions($enrollmentId, false);
        $selected = $this->selectedRelations($enrollmentId, true);
        $uuids = [];
        foreach ($selected as $row) $uuids[$this->uuid($row['UUID_FACTURA'])] = true;
        ksort($uuids, SORT_STRING);
        foreach (array_keys($uuids) as $uuid) {
            $this->rows($this->sif, 'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE', [$uuid], 1);
            $sources = $this->rows($this->sif,
                'SELECT ID, ID_FACTURA_LINIA, IDPAG FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID LIMIT 1001 FOR UPDATE',
                [$uuid], self::SOURCE_LIMIT);
            $lineIds = [];
            $idpags = [];
            foreach ($sources as $source) {
                if ($source['ID_FACTURA_LINIA'] !== null) $lineIds[$this->positiveId($source['ID_FACTURA_LINIA'])] = true;
                $idpag = $this->reference($source['IDPAG']);
                if ($idpag !== null) $idpags[$idpag] = true;
            }
            ksort($lineIds, SORT_NUMERIC);
            foreach (array_keys($lineIds) as $line) {
                $this->rows($this->sif, 'SELECT ID FROM factura_linia WHERE ID=? LIMIT 2 FOR UPDATE', [$line], 1);
            }
            $this->rows($this->sif,
                'SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA=? OR UUID_FACTURA_RECTIFICADA=?
                 ORDER BY UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA LIMIT 101 FOR UPDATE',
                [$uuid, $uuid], self::RELATION_LIMIT);
            $this->rows($this->sif,
                'SELECT pa.ID, pt.UUID_PAYMENT FROM payment_allocation pa
                 INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA=? ORDER BY pa.ID LIMIT 501 FOR UPDATE', [$uuid], self::PAYMENT_LIMIT);
            ksort($idpags, SORT_STRING);
            foreach (array_keys($idpags) as $idpag) {
                $payments = $this->rows($this->sif,
                    'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? ORDER BY ID LIMIT 501 FOR UPDATE',
                    [(string) $idpag], self::PAYMENT_LIMIT);
                foreach ($payments as $payment) {
                    $this->rows($this->sif,
                        'SELECT ID FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 501 FOR UPDATE',
                        [$this->uuid($payment['UUID_PAYMENT'])], self::PAYMENT_LIMIT);
                }
            }
        }
        $this->rows($this->sif,
            'SELECT ID FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY ID LIMIT 501 FOR UPDATE',
            [$enrollmentId, $enrollmentId], self::PAYMENT_LIMIT);
    }

    /** Frozen JSON may have reordered object keys; the caller validates its hash. */
    public static function validate(array $detail, int $id): void
    {
        self::keys($detail, ['contract', 'source_id', 'sources', 'legacy', 'invoices', 'diagnostic_codes', 'recommendations']);
        if (($detail['contract'] ?? null) !== self::CONTRACT || ($detail['source_id'] ?? null) !== $id || $id < 1) self::invalid();
        if (!is_array($detail['sources'])) self::invalid();
        self::keys($detail['sources'], ['web_enrollment_present', 'sif_relations_present']);
        foreach ($detail['sources'] as $present) if (!is_bool($present)) self::invalid();
        if (($detail['legacy'] !== null) !== $detail['sources']['web_enrollment_present']) self::invalid();
        if ($detail['legacy'] !== null) {
            if (!is_array($detail['legacy'])) self::invalid();
            self::keys($detail['legacy'], ['idpag', 'factura_relacionada', 'due_amount', 'paid_amount']);
            foreach (['idpag', 'factura_relacionada'] as $key) self::validReference($detail['legacy'][$key]);
            foreach (['due_amount', 'paid_amount'] as $key) self::validMoney($detail['legacy'][$key]);
        }
        self::list($detail['invoices'], self::RELATION_LIMIT);
        if (($detail['invoices'] !== []) !== $detail['sources']['sif_relations_present']) self::invalid();
        $all = [];
        $lastUuid = '';
        foreach ($detail['invoices'] as $invoice) {
            if (!is_array($invoice)) self::invalid();
            self::keys($invoice, ['uuid_factura', 'num_visible', 'tipus_factura', 'estat_factura', 'estat_cobrament', 'estat_aeat',
                'total', 'confirmed_paid_amount', 'calculated_payment_state', 'economic_scope', 'enrollment_count',
                'source_relations', 'web_relations', 'related_invoice_uuids', 'diagnostic_codes']);
            self::validUuid($invoice['uuid_factura']);
            if ($invoice['uuid_factura'] <= $lastUuid) self::invalid();
            $lastUuid = $invoice['uuid_factura'];
            foreach (['num_visible', 'tipus_factura', 'estat_factura', 'estat_cobrament', 'estat_aeat', 'calculated_payment_state'] as $key) {
                self::validText($invoice[$key], true);
            }
            foreach (['total', 'confirmed_paid_amount'] as $key) if ($invoice[$key] !== null) self::validMoney($invoice[$key]);
            if (!in_array($invoice['economic_scope'], ['SIMPLE', 'REVIEW_REQUIRED', 'MISSING'], true)
                || !is_int($invoice['enrollment_count']) || $invoice['enrollment_count'] < 1 || $invoice['enrollment_count'] > self::SOURCE_LIMIT) self::invalid();
            self::list($invoice['source_relations'], self::RELATION_LIMIT);
            if ($invoice['source_relations'] === []) self::invalid();
            foreach ($invoice['source_relations'] as $relation) {
                if (!is_array($relation)) self::invalid();
                self::keys($relation, ['source_id', 'relation_type', 'line_id', 'idpag', 'ds_order', 'factura_relacionada', 'line_consistent']);
                if ($relation['source_id'] !== $id || !is_bool($relation['line_consistent'])
                    || ($relation['line_id'] !== null && (!is_int($relation['line_id']) || $relation['line_id'] < 1))) self::invalid();
                self::validText($relation['relation_type']);
                self::validText($relation['ds_order'], true);
                foreach (['idpag', 'factura_relacionada'] as $key) self::validReference($relation[$key]);
            }
            self::list($invoice['web_relations'], self::PAYMENT_LIMIT);
            foreach ($invoice['web_relations'] as $relation) {
                if (!is_array($relation)) self::invalid();
                self::keys($relation, ['factura_relacionada', 'uuid_factura', 'document_type', 'sync_state']);
                self::validReference($relation['factura_relacionada']);
                if ($relation['uuid_factura'] !== $invoice['uuid_factura']) self::invalid();
                self::validText($relation['document_type']); self::validText($relation['sync_state']);
            }
            self::list($invoice['related_invoice_uuids'], self::RELATION_LIMIT * 2);
            foreach ($invoice['related_invoice_uuids'] as $related) self::validUuid($related);
            self::validCodes($invoice['diagnostic_codes']);
            if ($invoice['economic_scope'] === 'SIMPLE') {
                if ($invoice['total'] === null || $invoice['confirmed_paid_amount'] === null
                    || !in_array($invoice['calculated_payment_state'], ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID'], true)
                    || $invoice['estat_factura'] !== 'ISSUED' || !in_array($invoice['tipus_factura'], ['F1', 'F2'], true)
                    || $invoice['enrollment_count'] !== 1 || count($invoice['source_relations']) !== 1
                    || !$invoice['source_relations'][0]['line_consistent'] || $invoice['related_invoice_uuids'] !== []
                    || in_array('ECONOMIC_HISTORY_REVIEW', $invoice['diagnostic_codes'], true)) self::invalid();
            } elseif ($invoice['economic_scope'] === 'REVIEW_REQUIRED') {
                if ($invoice['total'] === null || $invoice['calculated_payment_state'] !== null
                    || !in_array('ECONOMIC_HISTORY_REVIEW', $invoice['diagnostic_codes'], true)) self::invalid();
            } else {
                foreach (['num_visible', 'tipus_factura', 'estat_factura', 'estat_cobrament', 'estat_aeat',
                    'total', 'confirmed_paid_amount', 'calculated_payment_state'] as $key) {
                    if ($invoice[$key] !== null) self::invalid();
                }
                if (!in_array('SIF_INVOICE_MISSING', $invoice['diagnostic_codes'], true)) self::invalid();
            }
            $all = array_merge($all, $invoice['diagnostic_codes']);
        }
        self::validCodes($detail['diagnostic_codes']);
        if ($detail['diagnostic_codes'] !== self::codes($all)) self::invalid();
        $expected = array_map(static fn(string $code): array => ['code' => $code, 'use_case' => self::owner($code)], $detail['diagnostic_codes']);
        self::list($detail['recommendations'], count(self::DIFFERENCES));
        if (count($expected) !== count($detail['recommendations'])) self::invalid();
        foreach ($expected as $index => $row) {
            $actual = $detail['recommendations'][$index];
            if (!is_array($actual)) self::invalid();
            self::keys($actual, ['code', 'use_case']);
            if ($actual['code'] !== $row['code'] || $actual['use_case'] !== $row['use_case']) self::invalid();
        }
    }

    private function selectedRelations(int $id, bool $lock = false): array
    {
        return $this->rows($this->sif,
            "SELECT ID, UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?
             ORDER BY UUID_FACTURA, ID LIMIT 101" . ($lock ? ' FOR UPDATE' : ''), [$id], self::RELATION_LIMIT);
    }

    private function sessions(int $id, bool $both): void
    {
        if ($id < 1 || $this->sif === $this->web || !$this->sif->inTransaction()
            || ($both && !$this->web->inTransaction())) {
            throw SifException::conflict('Reconciliation detail requires caller-owned independent source transactions');
        }
    }

    private function schema(): void
    {
        if ($this->schemaChecked) return;
        foreach ([[$this->sif, ['fact_rels', 'factura', 'factura_linia', 'factura_rectificacio',
            'payment_transaction', 'payment_allocation', 'enrollment_fund_movement']],
            [$this->web, ['inscripcions', 'fact_rels']]] as [$db, $tables]) {
            $marks = implode(',', array_fill(0, count($tables), '?'));
            $rows = $this->rows($db, "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($marks) ORDER BY TABLE_NAME", $tables, count($tables));
            $found = [];
            foreach ($rows as $row) {
                if (strtoupper((string) $row['ENGINE']) !== 'INNODB') throw SifException::unavailable('Reconciliation detail requires transactional sources');
                $found[$row['TABLE_NAME']] = true;
            }
            foreach ($tables as $table) if (!isset($found[$table])) throw SifException::unavailable('Reconciliation detail source schema unavailable');
        }
        $this->schemaChecked = true;
    }

    private function rows(\PDO $db, string $sql, array $parameters, int $limit): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($parameters)) throw SifException::unavailable('Reconciliation detail source unavailable');
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > $limit) throw SifException::conflict('Reconciliation detail exceeds its declared scope');
        return $rows;
    }

    private function uuid(mixed $value): string
    {
        if (!is_string($value)) self::invalid();
        $value = strtolower($value);
        self::validUuid($value);
        return $value;
    }

    private function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,17}$/D', (string) $value)
            || (int) $value < 1) self::invalid();
        return (int) $value;
    }

    private function reference(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') return null;
        $reference = (string) $this->positiveId($value);
        self::validReference($reference);
        return $reference;
    }

    private function money(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) self::invalid();
        try { return DecimalAmount::normalize($value); }
        catch (\InvalidArgumentException) { self::invalid(); }
    }

    private function text(mixed $value): string
    {
        self::validText($value);
        return $value;
    }

    private function nullableText(mixed $value): ?string
    {
        self::validText($value, true);
        return $value;
    }

    private static function owner(string $code): string
    {
        return match ($code) {
            'SIF_RELATION_INVALID', 'SIF_RELATION_AMBIGUOUS', 'SIF_INVOICE_MISSING',
            'WEB_LINK_MISSING', 'WEB_LINK_DUPLICATE', 'WEB_LINK_CONFLICT' => 'UC-044',
            'SIF_PAYMENT_STATE_CONFLICT', 'PAYMENT_BALANCE_REVIEW', 'ECONOMIC_HISTORY_REVIEW' => 'UC-074',
            'PAYMENT_AMOUNT_CONFLICT' => 'UC-056',
            default => throw SifException::conflict('Unknown reconciliation detail diagnostic'),
        };
    }

    private static function codes(array $codes): array
    {
        $codes = array_values(array_unique($codes)); sort($codes, SORT_STRING); return $codes;
    }

    private static function validCodes(mixed $codes): void
    {
        self::list($codes, count(self::DIFFERENCES));
        foreach ($codes as $code) if (!is_string($code) || !in_array($code, self::DIFFERENCES, true)) self::invalid();
        if ($codes !== self::codes($codes)) self::invalid();
    }

    private static function keys(array $object, array $keys): void
    {
        $actual = array_keys($object); sort($actual); sort($keys);
        if ($actual !== $keys) self::invalid();
    }

    private static function list(mixed $value, int $limit): void
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $limit) self::invalid();
    }

    private static function validReference(mixed $value): void
    {
        if ($value !== null && (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/D', $value))) self::invalid();
    }

    private static function validMoney(mixed $value): void
    {
        if (!is_string($value) || !preg_match('/^-?(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value)) self::invalid();
    }

    private static function validText(mixed $value, bool $nullable = false): void
    {
        if ($nullable && $value === null) return;
        if (!is_string($value) || strlen($value) > 120 || preg_match('/[\x00-\x1f\x7f]/', $value)) self::invalid();
    }

    private static function validUuid(mixed $value): void
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $value)) self::invalid();
    }

    private static function invalid(): never
    {
        throw SifException::conflict('Invalid reconciliation detail evidence');
    }
}
