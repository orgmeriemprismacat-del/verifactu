<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Service\CourseChangeEconomicPlanner;
use Prisma\Sif\Service\CourseChangeImpactClassifier;

/**
 * Synthetic canonical UC071 persistence for SQL-simulated tests, not bank data.
 * Shapes revalidated against main ebc252: CourseChangeRepository dc9a86b,
 * EconomicExecutionService 8ded7e1, CommandService 731a890 and planner f8a9521.
 * Economic executions are supplied by callers: the workflow integration uses
 * the real executeTransfer/executeCredit methods and real money repositories.
 * Fiscal/academic APIs and a complete UC071 request are NOT executed here.
 */
final class RefundCourseChangeFixture
{
    public const EVENT = 'a0710000-0000-4071-8071-000000000001';
    public const TRANSFER = 'a0710000-0000-4071-8071-000000000002';
    public const CREDIT = 'a0710000-0000-4071-8071-000000000003';
    public const CREDIT_EXIT = 'a0710000-0000-4071-8071-000000000004';
    public const ORIGINAL = '11111111-1111-4111-8111-111111111111';
    public const REPLACEMENT = '55555555-5555-4555-8555-555555555555';
    public const RECTIFICATION = 'a0710000-0000-4071-8071-000000000005';
    public const OPERATIONAL = 'a0710000-0000-4071-8071-000000000006';
    public const CLASSIFICATION = 'a0710000-0000-4071-8071-000000000007';
    public const RECT_AUDIT = 'a0710000-0000-4071-8071-000000000008';
    public const RECT_OPERATIONAL = 'a0710000-0000-4071-8071-000000000009';

    public static function make(array $executions, array $options = []): array
    {
        $eventId = $options['event_id'] ?? self::EVENT;
        $source = $options['source_enrollment_id'] ?? 28; $target = $options['target_enrollment_id'] ?? 29;
        $original = $options['source_invoice'] ?? self::ORIGINAL;
        $replacement = $options['replacement_invoice'] ?? self::REPLACEMENT;
        $fiscal = $options['fiscal_action'] ?? 'RECTIFY_AND_REISSUE';
        $transfer = $executions['REALLOCATE_COLLECTED_FUNDS']['amount'] ?? '0.00';
        $credit = $executions['CREATE_CREDIT_EXCESS']['import_disponible'] ?? '0.00';
        $paid = self::money(self::cents($transfer) + self::cents($credit));
        $targetAmount = $options['target_total'] ?? $transfer;
        $billingName = $options['billing_name'] ?? 'Synthetic fiscal recipient';
        $billingNif = $options['billing_nif'] ?? 'SYNTHETIC-FISCAL-071';
        $key = 'SYNTHETIC|COURSE_CHANGE|' . $eventId;
        $correlation = $options['correlation_id'] ?? $eventId;
        $invoiceContext = ['uuid_factura' => $original, 'billing_name' => $billingName, 'billing_nif' => $billingNif,
            'total' => $paid, 'status' => 'ISSUED', 'num_visible' => 'A2026/CC28'];
        $preview = ['source_enrollment_id' => $source, 'source_course' => 'SYNTHETIC-COURSE-A',
            'target_course' => $fiscal === 'RECTIFY_AND_REISSUE' ? 'SYNTHETIC-COURSE-B' : 'SYNTHETIC-COURSE-A', 'invoice_resolution' => 'ONE',
            'invoices' => [$invoiceContext], 'invoice' => $invoiceContext, 'can_confirm' => true,
            'source_funds' => ['confirmed' => true, 'expected_source_funds' => $paid],
            'holder' => ['name' => $billingName, 'nif_cif' => $billingNif],
            'balance' => ['available' => '0.00']];
        $preview['impact'] = (new CourseChangeImpactClassifier())->classify([
            'original_amount' => $fiscal === 'NONE' ? $targetAmount : $paid,
            'standard_target_amount' => $targetAmount, 'management_fee' => '0.00', 'paid_amount' => $paid,
            'invoice_issued' => true, 'service_changed' => $fiscal === 'RECTIFY_AND_REISSUE',
        ]);
        $plan = (new CourseChangeEconomicPlanner())->plan($preview, ['excess_resolution' => 'CREDIT'], true);
        $decision = ['economic_plan' => $plan, 'fiscal_action' => $fiscal, 'notification_recipients' => []];
        $event = ['UUID_EVENT' => $eventId, 'IDEMPOTENCY_KEY' => $key, 'SOURCE_ENROLLMENT_ID' => $source,
            'TARGET_ENROLLMENT_ID' => $target, 'PARENT_UUID_EVENT' => null,
            'SOURCE_COURSE' => $preview['source_course'], 'TARGET_COURSE' => $preview['target_course'],
            'PREVIEW_FINGERPRINT' => hash('sha256', 'synthetic-confirmed-preview-' . $eventId),
            'PREVIEW_JSON' => self::json($preview), 'DECISION_JSON' => self::json($decision),
            'ECONOMIC_ACTION' => $plan['action'], 'FISCAL_ACTION' => $fiscal, 'STATUS' => 'ACADEMIC_PENDING',
            'ACTOR_ID' => 'synthetic-operator-071', 'ACTOR_ROLE' => 'ADMIN', 'CORRELATION_ID' => $correlation,
            'REASON' => 'Synthetic independently traced course change'];
        $economic = []; $beforeEconomic = [];
        foreach ($plan['movements'] as $index => $part) {
            $type = $part['type']; $needsExecution = in_array($type,
                ['REALLOCATE_COLLECTED_FUNDS', 'CREATE_CREDIT_EXCESS', 'REFUND_EXCESS', 'APPLY_CREDIT'], true);
            if ($needsExecution && !isset($executions[$type])) throw new \LogicException('Fixture requires an actual execution for ' . $type);
            $details = $part + ['status' => $needsExecution ? 'PLANNED' : 'COMMITTED'];
            $row = ['UUID_MOVEMENT' => self::uuid(100 + $index), 'UUID_EVENT' => $eventId,
                'IDEMPOTENCY_KEY' => $key . '|ECONOMIC|' . ($index + 1), 'MOVEMENT_TYPE' => $type,
                'AMOUNT' => $part['amount'], 'STATUS' => $details['status'], 'DETAILS_JSON' => self::json($details)];
            $beforeEconomic[] = $row;
            if ($needsExecution) $details['execution'] = $executions[$type];
            $row['STATUS'] = 'COMMITTED'; $row['DETAILS_JSON'] = self::json($details); $economic[] = $row;
        }
        $before = ['event_status' => 'ECONOMIC_PENDING', 'economic_action' => $plan['action'], 'fiscal_action' => $fiscal,
            'source_enrollment_id' => $source, 'target_enrollment_id' => $target, 'source_available_funds' => $paid,
            'reconciliation' => ['created' => 0], 'movements' => $beforeEconomic];
        $after = ['event_status' => 'ACADEMIC_PENDING', 'source_enrollment_id' => $source,
            'target_enrollment_id' => $target, 'source_available_funds' => '0.00',
            'movements' => $economic, 'executions' => $executions];
        $operation = ['UUID_OPERATIONAL_EVENT' => self::OPERATIONAL, 'OPERATION_TYPE' => 'COURSE_CHANGE_ECONOMIC_EXECUTION',
            'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => (string) $source, 'UUID_FACTURA' => $original,
            'UUID_PAYMENT' => null, 'FISCAL_IMPACT' => $fiscal, 'ECONOMIC_IMPACT' => 'COURSE_CHANGE_FUNDS',
            'STATUS' => 'COMPLETED', 'REASON_CODE' => 'UC006_COURSE_CHANGE', 'ACTOR_ID' => $event['ACTOR_ID'],
            'ACTOR_TYPE' => 'INTERNAL_USER', 'ACTOR_ROLE' => 'ADMIN', 'CORRELATION_ID' => $correlation,
            'BEFORE_SNAPSHOT_JSON' => self::json($before), 'AFTER_SNAPSHOT_JSON' => self::json($after),
            'BEFORE_HASH' => hash('sha256', self::json($before)), 'AFTER_HASH' => hash('sha256', self::json($after))];
        $phases = [self::phase(1, $event, 'CONFIRMATION', 'SUCCEEDED', ['preview_fingerprint' => $event['PREVIEW_FINGERPRINT']]),
            self::phase(2, $event, 'EVENT', 'COMMITTED', ['parent_uuid_event' => null]),
            self::phase(3, $event, 'ECONOMIC', 'PENDING_EXECUTION', $plan + ['pending_execution_types' => array_keys($executions)]),
            self::phase(4, $event, 'FISCAL', $fiscal === 'NONE' ? 'NO_EFFECT' : 'PENDING_UC074',
                ['action' => $fiscal, 'economic_pending_types' => array_keys($executions)]),
            self::phase(6, $event, 'ECONOMIC', 'COMPLETED', ['target_enrollment_id' => $target,
                'remaining_source_funds' => '0.00', 'executions' => $executions, 'uuid_operational_event' => self::OPERATIONAL])];
        $invoices = [$original => ['UUID_FACTURA' => $original, 'NUM_VISIBLE' => 'A2026/CC28',
            'DATA_EMISSIO' => '2026-09-01 12:00:00', 'TIPUS_FACTURA' => 'F1', 'TOTAL' => $paid,
            'ESTAT_FACTURA' => $fiscal === 'NONE' ? 'ISSUED' : 'RECTIFIED', 'ESTAT_COBRAMENT' => 'PAID', 'BILLING_NIF_CIF' => $billingNif]];
        $effects = []; $audits = []; $rectifications = []; $operations = [self::OPERATIONAL => $operation];
        if ($fiscal !== 'NONE') {
            $fingerprint = hash('sha256', 'synthetic-authoritative-fiscal-decision-' . $eventId);
            $replacementId = $fiscal === 'RECTIFY_AND_REISSUE' ? $replacement : null;
            $effects[] = ['UUID_EVENT' => $eventId, 'CLASSIFICATION_EVENT_UUID' => self::CLASSIFICATION,
                'RECTIFICATION_AUDIT_EVENT_UUID' => self::RECT_AUDIT, 'RECTIFICATION_OPERATIONAL_EVENT_UUID' => self::RECT_OPERATIONAL,
                'UUID_FACTURA_ORIGINAL' => $original, 'UUID_FACTURA_RECTIFICATIVA' => self::RECTIFICATION,
                'UUID_FACTURA_REEMESA' => $replacementId, 'STATUS' => 'VERIFIED'];
            $phases[] = self::phase(5, $event, 'FISCAL', 'COMPLETED', ['classification_event_uuid' => self::CLASSIFICATION,
                'rectification_audit_event_uuid' => self::RECT_AUDIT, 'rectification_operational_event_uuid' => self::RECT_OPERATIONAL,
                'correction_fingerprint' => $fingerprint, 'original_invoice_uuid' => $original,
                'rectification_invoice_uuid' => self::RECTIFICATION, 'replacement_invoice_uuid' => $replacementId,
                'fiscal_action' => $fiscal, 'next_status' => 'ECONOMIC_PENDING']);
            $audits[self::CLASSIFICATION] = ['UUID_EVENT' => self::CLASSIFICATION, 'ACTION' => 'FISCAL_CORRECTION_CLASSIFIED',
                'RESULT' => 'SUCCEEDED', 'RESOURCE_TYPE' => 'FACTURA', 'RESOURCE_ID' => $original, 'REASON_CODE' => 'UC074_COURSE_CHANGE',
                'CHANGESET_JSON' => self::json(['correction_fingerprint' => $fingerprint, 'classification' => [
                    'decision' => 'RECTIFICATION', 'source_uc' => 'UC-74', 'reason_code' => 'UC074_COURSE_CHANGE',
                    'correction_fingerprint' => $fingerprint]])];
            $audits[self::RECT_AUDIT] = ['UUID_EVENT' => self::RECT_AUDIT, 'ACTION' => 'RECTIFICATION_CONFIRM',
                'RESULT' => 'SUCCEEDED', 'RESOURCE_TYPE' => 'FACTURA', 'RESOURCE_ID' => self::RECTIFICATION,
                'REASON_CODE' => 'UC074_COURSE_CHANGE', 'CHANGESET_JSON' => self::json(['classification' => [
                    'decision_event_uuid' => self::CLASSIFICATION, 'correction_fingerprint' => $fingerprint]])];
            $operations[self::RECT_OPERATIONAL] = ['UUID_OPERATIONAL_EVENT' => self::RECT_OPERATIONAL,
                'OPERATION_TYPE' => 'RECTIFICATION', 'STATUS' => 'COMMITTED', 'UUID_FACTURA' => self::RECTIFICATION,
                'REASON_CODE' => 'UC074_COURSE_CHANGE'];
            $rectifications[] = ['UUID_FACTURA_RECTIFICATIVA' => self::RECTIFICATION, 'UUID_FACTURA_RECTIFICADA' => $original];
            $invoices[self::RECTIFICATION] = array_replace($invoices[$original], ['UUID_FACTURA' => self::RECTIFICATION,
                'NUM_VISIBLE' => 'R2026/CC28', 'TIPUS_FACTURA' => 'R1', 'TOTAL' => '-' . $paid, 'ESTAT_FACTURA' => 'ISSUED']);
            if ($replacementId !== null) $invoices[$replacementId] = array_replace($invoices[$original],
                ['UUID_FACTURA' => $replacementId, 'NUM_VISIBLE' => 'A2026/CC29', 'TOTAL' => $targetAmount, 'ESTAT_FACTURA' => 'ISSUED']);
        }
        usort($phases, static fn ($a, $b) => $a['ID'] <=> $b['ID']);
        return ['event_id' => $eventId, 'event' => $event, 'preview' => $preview, 'phases' => $phases,
            'economic' => $economic, 'operational' => $operations, 'audit' => $audits,
            'fiscal_effects' => $effects, 'rectifications' => $rectifications, 'invoices' => $invoices,
            'relations' => [], 'direct_lines' => []];
    }

    /** Return null only for SQL outside this fixture's tables/identities. */
    public static function select(array $f, string $sql, array $p): ?array
    {
        $q = preg_replace('/\s+/', ' ', trim($sql));
        if ($q === 'SELECT * FROM course_change_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE') {
            $events = $f['events'] ?? [$f['event']];
            return array_slice(array_values(array_filter($events, static fn ($r) => $r['UUID_EVENT'] === $p[0])), 0, 2);
        }
        foreach (['course_change_phase_event' => ['phases', 'ID', 101],
            'course_change_economic_movement' => ['economic', 'UUID_MOVEMENT', 51]] as $table => [$key, $order, $limit]) {
            if ($q === "SELECT * FROM {$table} WHERE UUID_EVENT=? ORDER BY {$order} LIMIT {$limit} FOR UPDATE") {
                $rows = array_values(array_filter($f[$key], static fn ($r) => $r['UUID_EVENT'] === $p[0]));
                usort($rows, static fn ($a, $b) => $a[$order] <=> $b[$order]); return array_slice($rows, 0, $limit);
            }
        }
        if ($q === 'SELECT * FROM course_change_fiscal_effect WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE') {
            return array_slice(array_values(array_filter($f['fiscal_effects'], static fn ($r) => $r['UUID_EVENT'] === $p[0])), 0, 2);
        }
        foreach (['operational_event' => ['operational', 'UUID_OPERATIONAL_EVENT'], 'sif_audit_event' => ['audit', 'UUID_EVENT']] as $table => [$key, $id]) {
            if ($q === "SELECT * FROM {$table} WHERE {$id}=? LIMIT 2 FOR UPDATE" && isset($f[$key][$p[0]])) return [$f[$key][$p[0]]];
        }
        if ($q === 'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE') {
            return array_slice(array_values(array_filter($f['rectifications'], static fn ($r) =>
                $r['UUID_FACTURA_RECTIFICATIVA'] === $p[0] && $r['UUID_FACTURA_RECTIFICADA'] === $p[1])), 0, 2);
        }
        if ($q === "SELECT fr.ID, fr.ID_FACTURA_LINIA, fr.RELATION_TYPE, fl.TOTAL AS LINE_TOTAL FROM fact_rels fr JOIN factura_linia fl ON fl.ID=fr.ID_FACTURA_LINIA AND fl.UUID_FACTURA=fr.UUID_FACTURA WHERE fr.UUID_FACTURA=? AND fr.SOURCE_TYPE='INSCRIPCIO' AND fr.SOURCE_ID=? ORDER BY fr.ID LIMIT 2 FOR UPDATE") {
            $rows = array_values(array_filter($f['relations'], static fn ($r) => $r['UUID_FACTURA'] === $p[0] && $r['SOURCE_ID'] === $p[1]));
            return array_slice(array_map(static fn ($r) => array_intersect_key($r, array_flip(['ID', 'ID_FACTURA_LINIA', 'RELATION_TYPE', 'LINE_TOTAL'])), $rows), 0, 2);
        }
        if ($q === "SELECT ID, ORDRE, TOTAL FROM factura_linia WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY ID LIMIT 2 FOR UPDATE") {
            $rows = array_values(array_filter($f['direct_lines'], static fn ($r) => $r['UUID_FACTURA'] === $p[0] && $r['SOURCE_ID'] === $p[1]));
            return array_slice(array_map(static fn ($r) => array_intersect_key($r, array_flip(['ID', 'ORDRE', 'TOTAL'])), $rows), 0, 2);
        }
        return null;
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
    private static function phase(int $id, array $event, string $phase, string $result, array $details): array
    {
        return ['ID' => $id, 'UUID_PHASE_EVENT' => self::uuid(200 + $id), 'UUID_EVENT' => $event['UUID_EVENT'],
            'PHASE' => $phase, 'RESULT' => $result, 'DETAILS_JSON' => self::json($details), 'ACTOR_ID' => $event['ACTOR_ID']];
    }
    private static function uuid(int $suffix): string { return 'a0710000-0000-4071-8071-' . str_pad((string) $suffix, 12, '0', STR_PAD_LEFT); }
    private static function cents(string $money): int { return (int) str_replace('.', '', $money); }
    private static function money(int $cents): string { return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT); }
}
