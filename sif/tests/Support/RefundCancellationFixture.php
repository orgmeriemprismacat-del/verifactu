<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;

/**
 * Synthetic persistence shaped from canonical main ebc252d5: ExecutionService
 * d3fb9250, CaseRepository c2d29732, EventRepository 43c1f069, SnapshotService
 * 0f7e4bc4. The real decision validator runs here. Creating this fixture does
 * not execute the producer or claim a bank, fiscal or academic environment test.
 */
final class RefundCancellationFixture
{
    public const REQUEST = 'synthetic-cancellation-028';
    public const CASE_ID = 'a0270000-0000-4027-8027-000000000001';
    public const TRANSFER = 'a0270000-0000-4027-8027-000000000002';
    public const CREDIT = 'a0270000-0000-4027-8027-000000000003';
    public const CREDIT_EXIT = 'a0270000-0000-4027-8027-000000000004';
    public const ORIGINAL = '11111111-1111-4111-8111-111111111111';
    public const TARGET = '55555555-5555-4555-8555-555555555555';
    public const RECTIFICATION = 'a0270000-0000-4027-8027-000000000005';
    public const OPERATIONAL = 'a0270000-0000-4027-8027-000000000006';
    public const CLASSIFICATION = 'a0270000-0000-4027-8027-000000000007';
    public const REVISION = 'a0270000-0000-4027-8027-000000000008';
    public const CANCELLATION = 'a0270000-0000-4027-8027-000000000009';
    public const REFUND = 'a0270000-0000-4027-8027-000000000010';
    public const REFUND_EXIT = 'a0270000-0000-4027-8027-000000000011';
    public const NON_RETURN = 'a0270000-0000-4027-8027-000000000012';

    /** $executions contains the producer's credit/compensation/refund/non_return results. */
    public static function make(array $executions, array $options = []): array
    {
        $requestId = $options['request_id'] ?? self::REQUEST;
        $source = $options['source_enrollment_id'] ?? 28; $target = $options['target_enrollment_id'] ?? 29;
        $original = $options['source_invoice'] ?? self::ORIGINAL;
        $fiscal = $options['fiscal_action'] ?? 'RECTIFICATION_COMPLETED';
        $amounts = ['return_amount' => $options['return_amount'] ?? '0.00',
            'credit_amount' => $executions['credit']['import_disponible'] ?? '0.00',
            'compensation_amount' => $executions['compensation']['amount'] ?? '0.00',
            'non_return_amount' => $executions['non_return']['amount'] ?? '0.00'];
        $total = self::money(array_sum(array_map([self::class, 'cents'], $amounts)));
        $name = $options['billing_name'] ?? 'Synthetic fiscal recipient';
        $nif = $options['billing_nif'] ?? 'SYNTHETIC-FISCAL-027';
        $invoice = ['UUID_FACTURA' => $original, 'NUM_VISIBLE' => 'A2026/CA28', 'DATA_EMISSIO' => '2026-09-01',
            'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'F', 'TOTAL' => $options['invoice_total'] ?? $total,
            'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PAID', 'ESTAT_AEAT' => 'PENDING',
            'BILLING_NOM_RAO' => $name, 'BILLING_NIF_CIF' => $nif === '' ? null : $nif];
        $root = ['uuid_factura' => $original, 'num_visible' => $invoice['NUM_VISIBLE'], 'total' => $invoice['TOTAL'],
            'estat_factura' => 'ISSUED', 'estat_cobrament' => 'PAID', 'estat_aeat' => 'PENDING',
            'billing_name' => $name, 'billing_nif' => $nif, 'net_paid' => $total, 'fiscal_role' => 'ROOT',
            'enrollment_attribution' => 'EXCLUSIVE_OR_SINGLE_ENROLLMENT', 'rectifications' => [], 'rectifies' => []];
        $snapshot = $options['snapshot'] ?? ['enrollment_id' => $source, 'invoice_count' => 1, 'related_invoice_count' => 1,
            'invoices' => [$root], 'fiscal_roots' => [$root], 'net_paid_allocated' => $total, 'available_funds' => $total,
            'fund_source' => 'ENROLLMENT_FUND_LEDGER', 'fund_attribution_review_required' => false,
            'invoice_before_payment_detected' => false, 'fiscal_status' => 'REVIEW_REQUIRED'];
        $economicAction = count($executions) > 1 ? 'PARTIAL' : match (array_key_first($executions)) {
            'credit' => 'CREDIT', 'compensation' => 'COMPENSATE', 'refund' => 'RETURN', 'non_return' => 'NO_RETURN',
            default => throw new \LogicException('Cancellation fixture requires positive executions') };
        $input = $amounts + ['administrative_reason' => 'Synthetic cancellation', 'economic_action' => $economicAction,
            'target_enrollment_id' => $target, 'economic_reason' => 'Synthetic explicit economic allocation',
            'refund_confirmed' => isset($executions['refund']), 'refund_method' => 'TRANSFERENCIA',
            'refund_reference' => 'SYNTHETIC-CANCEL-REFUND', 'refund_movement_date' => '2026-10-20 10:00:00',
            'fiscal_action' => $fiscal, 'classification_event_uuid' => self::CLASSIFICATION,
            'uuid_rectifying_invoice' => $fiscal === 'RECTIFICATION_COMPLETED' ? self::RECTIFICATION : null,
            'fiscal_reason' => null];
        $decision = (new EnrollmentCancellationDecisionValidator())->validate($snapshot, $input);
        $result = ['economic' => $executions, 'fund_reconciliation' => $options['fund_reconciliation'] ?? null,
            'remaining_enrollment_funds' => '0.00', 'fiscal' => ['status' => 'RESOLVED', 'action' => $fiscal,
                'classification_event_uuid' => self::CLASSIFICATION, 'uuid_rectifying_invoice' => $decision['uuid_rectifying_invoice']],
            'can_apply_academic' => true];
        $request = ['enrollment_id' => $source, 'reason_code' => 'UC027_CANCELLATION'];
        $caseResult = $result + ['uuid_operational_event' => self::OPERATIONAL];
        $case = ['ID' => 1, 'UUID_CASE' => self::CASE_ID, 'REQUEST_ID' => $requestId, 'CORRELATION_ID' => 'CANCELLATION|' . $requestId,
            'ENROLLMENT_ID' => $source, 'STATE' => 'ECONOMIC_FISCAL_APPLIED', 'REASON_CODE' => 'UC027_CANCELLATION',
            'ACTOR_ID' => 'synthetic-operator-027', 'ACTOR_ROLES' => 'ADMIN', 'REQUEST_HASH' => hash('sha256', self::json($request)),
            'REQUEST_JSON' => self::json($request), 'SNAPSHOT_HASH' => hash('sha256', self::json($snapshot)), 'SNAPSHOT_JSON' => self::json($snapshot),
            'DECISION_HASH' => hash('sha256', self::json($decision)), 'DECISION_JSON' => self::json($decision),
            'RESULT_JSON' => self::json($caseResult), 'REVIEW_REASON' => null, 'CREATED_AT' => '2026-10-20 10:00:00.000000',
            'UPDATED_AT' => '2026-10-20 10:01:00.000000', 'COMPLETED_AT' => null];
        $revision = ['ID' => 1, 'UUID_REVISION' => self::REVISION, 'REQUEST_ID' => $requestId, 'REVISION_NO' => 1,
            'DECISION_HASH' => $case['DECISION_HASH'], 'DECISION_JSON' => $case['DECISION_JSON'], 'RESULT_JSON' => $case['RESULT_JSON'],
            'REVIEW_REQUIRED' => 0, 'REVIEW_REASON' => null, 'ACTOR_ID' => $case['ACTOR_ID'], 'CREATED_AT' => '2026-10-20 10:01:00.000000'];
        $after = ['decision' => $decision, 'result' => $result];
        $op = ['UUID_OPERATIONAL_EVENT' => self::OPERATIONAL, 'OPERATION_TYPE' => 'ENROLLMENT_CANCELLATION',
            'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => (string) $source, 'UUID_FACTURA' => $original,
            'UUID_PAYMENT' => $executions['refund']['uuid_payment'] ?? null, 'FISCAL_IMPACT' => $fiscal,
            'ECONOMIC_IMPACT' => $economicAction, 'STATUS' => 'COMPLETED', 'REASON_CODE' => $case['REASON_CODE'],
            'BEFORE_SNAPSHOT_JSON' => self::json($snapshot), 'AFTER_SNAPSHOT_JSON' => self::json($after),
            'BEFORE_HASH' => hash('sha256', self::json($snapshot)), 'AFTER_HASH' => hash('sha256', self::json($after)),
            'ACTOR_TYPE' => 'INTERNAL_USER', 'ACTOR_ID' => $case['ACTOR_ID'], 'ACTOR_ROLE' => 'ADMIN', 'SOURCE_CHANNEL' => 'INTRANET',
            'CORRELATION_ID' => $case['CORRELATION_ID'], 'OCCURRED_AT' => '2026-10-20 10:01:00.000000'];
        $event = ['UUID_CANCELLATION' => self::CANCELLATION, 'UUID_OPERATIONAL_EVENT' => self::OPERATIONAL,
            'ENROLLMENT_ID' => $source, 'CANCELLATION_REASON' => strtoupper($decision['administrative_reason']),
            'EFFECTIVE_AT' => $op['OCCURRED_AT'], 'ECONOMIC_DECISION' => $economicAction,
            'RETURN_AMOUNT' => $decision['return_amount'], 'CREDIT_AMOUNT' => $decision['credit_amount'],
            'NON_RETURN_REASON' => $decision['economic_reason'], 'FISCAL_DECISION' => $fiscal,
            'UUID_RECTIFYING_INVOICE' => $decision['uuid_rectifying_invoice'], 'UUID_REFUND_PAYMENT' => $executions['refund']['uuid_payment'] ?? null,
            'UUID_CREDIT' => $executions['credit']['uuid_credit'] ?? null];
        $classification = ['UUID_EVENT' => self::CLASSIFICATION, 'ACTION' => 'FISCAL_CORRECTION_CLASSIFIED', 'RESULT' => 'SUCCEEDED',
            'RESOURCE_TYPE' => 'FACTURA', 'RESOURCE_ID' => $original, 'REASON_CODE' => 'UC074_CANCELLATION',
            'CHANGESET_JSON' => self::json(['source_fingerprint' => hash('sha256', 'synthetic-cancellation-fiscal-context'), 'classification' => [
                'source_uc' => 'UC-74', 'decision' => $fiscal === 'RECTIFICATION_COMPLETED' ? 'RECTIFICATION' : 'NO_FISCAL_EFFECT',
                'reason_code' => 'UC074_CANCELLATION', 'policy_version' => 'SYNTHETIC-v1',
                'invoice_type' => $fiscal === 'RECTIFICATION_COMPLETED' ? 'R1' : '',
                'rectification_mode' => $fiscal === 'RECTIFICATION_COMPLETED' ? ($options['rectification_mode'] ?? 'SUBSTITUCIO') : '']])];
        $invoices = [$original => $invoice]; $rectifications = [];
        if ($fiscal === 'RECTIFICATION_COMPLETED') {
            $invoices[self::RECTIFICATION] = array_replace($invoice, ['UUID_FACTURA' => self::RECTIFICATION,
                'NUM_VISIBLE' => 'R2026/CA28', 'TIPUS_FACTURA' => 'R1', 'TIPUS_SERIE' => 'R',
                'TOTAL' => $options['rectification_total'] ?? '50.00']);
            $rectifications[] = ['UUID_FACTURA_RECTIFICATIVA' => self::RECTIFICATION, 'UUID_FACTURA_RECTIFICADA' => $original,
                'MODE_RECTIFICACIO' => $options['rectification_mode'] ?? 'SUBSTITUCIO'];
        }
        return ['request_id' => $requestId, 'case' => $case, 'revisions' => [$revision],
            'operational' => [self::OPERATIONAL => $op], 'cancellation_events' => [$event],
            'audit' => [self::CLASSIFICATION => $classification], 'rectifications' => $rectifications,
            'invoices' => $invoices, 'relations' => [], 'direct_lines' => []];
    }

    /** null means SQL owned by another fixture (e.g. the real economic writer). */
    public static function select(array $f, string $sql, array $p): ?array
    {
        $q = preg_replace('/\s+/', ' ', trim($sql));
        if ($q === 'SELECT * FROM enrollment_cancellation_case WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE') {
            $rows = $f['cases'] ?? [$f['case']]; return array_slice(array_values(array_filter($rows, static fn ($r) => $r['REQUEST_ID'] === $p[0])), 0, 2);
        }
        if ($q === 'SELECT * FROM enrollment_cancellation_case_revision WHERE REQUEST_ID=? ORDER BY REVISION_NO LIMIT 101 FOR UPDATE') {
            $rows = array_values(array_filter($f['revisions'], static fn ($r) => $r['REQUEST_ID'] === $p[0]));
            usort($rows, static fn ($a, $b) => $a['REVISION_NO'] <=> $b['REVISION_NO']); return array_slice($rows, 0, 101);
        }
        if ($q === 'SELECT * FROM enrollment_cancellation_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE') {
            return array_slice(array_values(array_filter($f['cancellation_events'], static fn ($r) => $r['UUID_OPERATIONAL_EVENT'] === $p[0])), 0, 2);
        }
        foreach (['operational_event' => ['operational', 'UUID_OPERATIONAL_EVENT'], 'sif_audit_event' => ['audit', 'UUID_EVENT']] as $table => [$key, $field]) {
            if ($q === "SELECT * FROM {$table} WHERE {$field}=? LIMIT 2 FOR UPDATE" && isset($f[$key][$p[0]])) return [$f[$key][$p[0]]];
        }
        if ($q === 'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE') {
            return array_slice(array_values(array_filter($f['rectifications'], static fn ($r) => $r['UUID_FACTURA_RECTIFICATIVA'] === $p[0] && $r['UUID_FACTURA_RECTIFICADA'] === $p[1])), 0, 2);
        }
        if ($q === "SELECT fr.ID, fr.UUID_FACTURA, fr.ID_FACTURA_LINIA, fr.RELATION_TYPE, fl.UUID_FACTURA AS LINE_UUID_FACTURA, fl.TOTAL AS LINE_TOTAL FROM fact_rels fr LEFT JOIN factura_linia fl ON fl.ID=fr.ID_FACTURA_LINIA WHERE fr.SOURCE_TYPE='INSCRIPCIO' AND fr.SOURCE_ID=? ORDER BY fr.ID LIMIT 101 FOR UPDATE") {
            $rows = array_values(array_filter($f['relations'], static fn ($r) => (int) $r['SOURCE_ID'] === (int) $p[0]));
            usort($rows, static fn ($a, $b) => $a['ID'] <=> $b['ID']);
            return array_slice(array_map(static fn ($r) => array_intersect_key($r, array_flip(['ID', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'RELATION_TYPE', 'LINE_UUID_FACTURA', 'LINE_TOTAL'])), $rows), 0, 101);
        }
        if ($q === "SELECT ID, UUID_FACTURA, ORDRE, TOTAL FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY ID LIMIT 101 FOR UPDATE") {
            $rows = array_values(array_filter($f['direct_lines'], static fn ($r) => (int) $r['SOURCE_ID'] === (int) $p[0]));
            usort($rows, static fn ($a, $b) => $a['ID'] <=> $b['ID']);
            return array_slice(array_map(static fn ($r) => array_intersect_key($r, array_flip(['ID', 'UUID_FACTURA', 'ORDRE', 'TOTAL'])), $rows), 0, 101);
        }
        return null;
    }

    public static function json(array $v): string { return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION); }
    public static function cents(string $v): int { return (int) str_replace('.', '', $v); }
    public static function money(int $v): string { return intdiv($v, 100) . '.' . str_pad((string) ($v % 100), 2, '0', STR_PAD_LEFT); }
}
