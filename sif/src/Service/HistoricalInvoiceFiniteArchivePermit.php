<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Exact, source-reviewed documentary cohort. Never an operational UC004 right. */
final class HistoricalInvoiceFiniteArchivePermit
{
    public const FORMAT = 'PRISMA_UC011_FINITE_ARCHIVE8_PERMIT_V1';
    public const DECISION_ID = 'DEC-UC011-HISTORICAL-BEFOREPAYMENT-ARCHIVE8-2026-11-05-01';
    public const POLICY_VERSION = 'UC011_ARCHIVE8_2026-11-05_V1';
    public const POLICY_SHA256 = '4f4d611a3206b828437f30002c56934e652c16ab31de73071e989d50bbb3ce01';
    public const BINDINGS_SHA256 = 'c36dccda12167cbcff799f998e265b8d8b7089190ea4a968dad9933ddfee86ee';

    public const ARTIFACT_SHA256 = 'ec52ff1a99f8df33b1809b42dc8869bb95252b467f74fa313d96fce2a13fd190';
    public const REVIEWED_SOURCES_SHA256 = 'e1e478a727273a8815fd3766c14aa3bbf89b8e1ecc432001fa258ca297683704';

    private function __construct(private array $document, private string $artifactSha256) {}

    /** An external release digest and the compiled policy/cohort pins are required. */
    public static function fromJson(string $bytes, string $expectedSha256): self
    {
        self::digest($expectedSha256);
        if (!hash_equals(self::ARTIFACT_SHA256, $expectedSha256)
            || strlen($bytes) > 65536 || !hash_equals($expectedSha256, hash('sha256', $bytes))) {
            throw SifException::validation('Finite historical archive artifact differs from the reviewed digest');
        }
        try {
            $document = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::validation('Invalid finite historical archive artifact JSON');
        }
        if (!is_array($document) || array_is_list($document)) {
            throw SifException::validation('Finite historical archive artifact must be an object');
        }
        self::keys($document, ['format', 'decision_id', 'policy_version', 'policy_sha256',
            'bindings_sha256', 'reviewed_sources_sha256', 'invoices']);
        if ($document['format'] !== self::FORMAT || $document['decision_id'] !== self::DECISION_ID
            || $document['policy_version'] !== self::POLICY_VERSION
            || $document['policy_sha256'] !== self::POLICY_SHA256
            || $document['bindings_sha256'] !== self::BINDINGS_SHA256
            || $document['reviewed_sources_sha256'] !== self::REVIEWED_SOURCES_SHA256) {
            throw SifException::validation('Finite historical archive artifact is outside the approved policy or cohort');
        }
        foreach (['policy_sha256', 'bindings_sha256', 'reviewed_sources_sha256'] as $field) {
            self::digest($document[$field]);
        }
        if (!is_array($document['invoices']) || !array_is_list($document['invoices'])
            || count($document['invoices']) !== 8) {
            throw SifException::validation('Finite historical archive requires exactly the reviewed eight invoices');
        }
        $ids = $numbers = $keys = [];
        $previousId = 0;
        foreach ($document['invoices'] as $invoice) {
            if (!is_array($invoice) || array_is_list($invoice)) {
                throw SifException::validation('Invalid finite historical archive invoice binding');
            }
            self::keys($invoice, ['legacy_id', 'num_visible', 'idempotency_key',
                'material_sha256', 'source_row_sha256']);
            self::digest($invoice['material_sha256']);
            self::digest($invoice['source_row_sha256']);
            if (!is_int($invoice['legacy_id']) || $invoice['legacy_id'] <= $previousId
                || $invoice['legacy_id'] > 2147483647
                || !is_string($invoice['num_visible']) || strlen($invoice['num_visible']) > 30
                || preg_match('/^A[0-9]{4}\/[0-9]{1,10}$/D', $invoice['num_visible']) !== 1
                || !is_string($invoice['idempotency_key']) || trim($invoice['idempotency_key']) === ''
                || strlen($invoice['idempotency_key']) > 100
                || isset($ids[$invoice['legacy_id']]) || isset($numbers[$invoice['num_visible']])
                || isset($keys[$invoice['idempotency_key']])) {
                throw SifException::validation('Finite historical archive identities must be unique and source-ordered');
            }
            $previousId = $invoice['legacy_id'];
            $ids[$invoice['legacy_id']] = true;
            $numbers[$invoice['num_visible']] = true;
            $keys[$invoice['idempotency_key']] = true;
        }
        $bindingsHash = (new PayloadIdempotencyValidator())->calculateHash($document['invoices']);
        if (!hash_equals(self::BINDINGS_SHA256, $bindingsHash)) {
            throw SifException::validation('Finite historical archive bindings differ from the approved source material');
        }
        return new self($document, $expectedSha256);
    }

    /** Pure gate before the existing transaction. It does not replace any other owner guard. */
    public function assertAllows(array $payload, array $historicalMaterial): void
    {
        // The normalized source-backed input has a closed surface. Trace
        // metadata stays outside owner idempotency by its existing contract.
        $allowed = ['E_FACT', 'actor_type', 'actor_id', 'actor_role', 'request_id', 'correlation_id',
            'aeat_status', 'billing', 'created_by', 'emesa_abans_cobrament', 'idempotency_key',
            'invoice_status', 'issue_date', 'issuer', 'legacy_e_fact', 'legacy_id', 'lines',
            'num_seq', 'num_visible', 'operation_date', 'operation_description', 'payment_date',
            'payment_status', 'relations', 'series', 'source_channel', 'source_type', 'totals',
            'type', 'year'];
        if (array_diff(array_keys($payload), $allowed) !== []
            || (array_key_exists('E_FACT', $payload)
                && $payload['E_FACT'] !== ($payload['legacy_e_fact'] ?? null))) {
            throw SifException::validation('Finite historical archive payload contains unreviewed fields or conflicting source flags');
        }
        $binding = null;
        foreach ($this->document['invoices'] as $invoice) {
            if (($payload['legacy_id'] ?? null) === $invoice['legacy_id']) {
                $binding = $invoice;
                break;
            }
        }
        if ($binding === null || ($payload['num_visible'] ?? null) !== $binding['num_visible']
            || ($payload['idempotency_key'] ?? null) !== $binding['idempotency_key']
            || ($payload['series'] ?? null) !== 'A' || ($payload['type'] ?? null) !== 'F1'
            || ($payload['invoice_status'] ?? null) !== 'HISTORICAL'
            || ($payload['aeat_status'] ?? null) !== 'NO_VERIFACTU'
            || ($payload['payment_status'] ?? null) !== 'UNKNOWN'
            || ($payload['source_channel'] ?? null) !== 'MIGRACIO'
            || ($payload['source_type'] ?? null) !== 'HISTORIC_WEB_FACTURES'
            || ($payload['emesa_abans_cobrament'] ?? null) !== 1
            || ($payload['actor_type'] ?? 'PROCESS') !== 'PROCESS') {
            throw SifException::conflict('Invoice is outside the finite historical documentary contract');
        }
        foreach (['payment', 'payments', 'allocations', 'rectification', 'document',
            'uc004_invoice_before_payment', 'create_entitlement', 'activate_fiscal'] as $field) {
            if (array_key_exists($field, $payload) && $payload[$field] !== null) {
                throw SifException::validation('Finite historical archive cannot include operational or rectification instructions');
            }
        }
        $relations = $payload['relations'] ?? null;
        if (!is_array($relations) || !array_is_list($relations) || count($relations) !== 1) {
            throw SifException::validation('Finite historical archive requires only its original documentary source relation');
        }
        $relation = $relations[0];
        if (!is_array($relation)
            || array_diff(array_keys($relation), ['factura_relacionada', 'source_type', 'source_id',
                'relation_type', 'idpag', 'ds_order', 'visible_alumne']) !== []
            || ($relation['source_type'] ?? null) !== 'HISTORIC_WEB_FACTURES'
            || ($relation['relation_type'] ?? null) !== 'HISTORIC_LINK'
            || ($relation['source_id'] ?? null) !== $binding['legacy_id']
            || ($relation['visible_alumne'] ?? 0) !== 0
            || ($relation['idpag'] ?? null) !== null || ($relation['ds_order'] ?? null) !== null) {
            throw SifException::validation('Finite historical archive cannot infer an enrollment or operational payment relation');
        }
        // Use the repository's existing idempotency material projection, never
        // a new invoice hash or a fiscal/AEAT hash. Replays retain that contract.
        $materialHash = (new PayloadIdempotencyValidator())->calculateHash($historicalMaterial);
        if (!hash_equals($binding['material_sha256'], $materialHash)) {
            throw SifException::conflict('Finite historical archive invoice differs from the reviewed exact material');
        }
    }

    public function auditBinding(): array
    {
        return [
            'decision_id' => self::DECISION_ID,
            'policy_version' => self::POLICY_VERSION,
            'policy_sha256' => self::POLICY_SHA256,
            'bindings_sha256' => self::BINDINGS_SHA256,
            'reviewed_sources_sha256' => $this->document['reviewed_sources_sha256'],
            'artifact_sha256' => $this->artifactSha256,
            'operational_before_payment_coverage_created' => false,
        ];
    }

    private static function keys(array $value, array $expected): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw SifException::validation('Finite historical archive fields are missing or unexpected');
        }
    }

    private static function digest(mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[0-9a-f]{64}$/D', $value) !== 1) {
            throw SifException::validation('Invalid finite historical archive SHA256');
        }
    }
}
