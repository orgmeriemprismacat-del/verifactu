<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-088: structural document composition, independent of bank payments.
 *
 * decide() accepts complete, fiscally qualified SIF snapshots, never browser
 * declarations. It does not establish entitlement, select an exemption, read
 * coverage, issue invoices or authorize a payment. Existing documents remain
 * separate; an ambiguous/partial coverage must be resolved by its SIF reader.
 */
final class MultiConceptInvoiceDecisionService
{
    /**
     * @param list<array{component_id:string,issuer:array,invoice:array,existing_invoice_uuid?:string}> $components
     * @return array<string,mixed> A deterministic proposal, never an issuance command.
     */
    public function decide(array $components): array
    {
        try {
            return $this->plan($components);
        } catch (SifException $exception) {
            return [
                'status' => 'REVIEW', 'documents' => [], 'existing_documents' => [],
                'new_invoice_required' => false, 'reason' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Central intake guard. Absent per-line metadata retains the established
     * builder contract; its absence is NOT evidence of legal eligibility.
     * Explicit metadata cannot contradict the invoice's one fiscal identity.
     * $issuerNif is supplied only by the pure, multi-issuer planner; the issuer
     * intake always calls this without it and uses the configured SIF issuer.
     */
    public static function assertSingleDocument(array $payload, ?string $issuerNif = null): void
    {
        $billing = $payload['billing'] ?? [];
        if (!is_array($billing)) {
            throw SifException::validation('UC088 document requires recipient billing');
        }
        $expectedRecipient = null;
        $expectedIssuer = $issuerNif;
        $scopes = [$payload];
        $lines = $payload['lines'] ?? [];
        if (!is_array($lines)) throw SifException::validation('UC088 invalid document lines');
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw SifException::validation('UC088 invalid document line');
            }
            $scopes[] = $line;
        }
        foreach ($scopes as $scopeIndex => $scope) {
            foreach (['issuer', 'issuer_nif'] as $field) {
                if (!array_key_exists($field, $scope)) continue;
                $expectedIssuer ??= FiscalSnapshotFactory::runtimeIssuerNif();
                if ($field === 'issuer' && !is_array($scope[$field])) {
                    throw SifException::validation('UC088 invalid explicit fiscal issuer');
                }
                $value = $field === 'issuer' && is_array($scope[$field])
                    ? ($scope[$field]['nif'] ?? null) : $scope[$field];
                if (self::issuer($value) !== self::issuer($expectedIssuer)) {
                    throw SifException::conflict('UC088 document contains a different fiscal issuer');
                }
            }
            foreach (['billing', 'recipient', 'billing_recipient', 'fiscal_recipient'] as $field) {
                if (!array_key_exists($field, $scope)) continue;
                // The top-level billing is the reference, not an extra claim.
                if ($scopeIndex === 0 && $field === 'billing') continue;
                if (!is_array($scope[$field])) {
                    throw SifException::validation('UC088 invalid explicit line recipient');
                }
                self::assertBillingCompatible($billing, $scope[$field]);
            }
            if (array_key_exists('recipient_key', $scope)) {
                $expectedRecipient ??= self::recipientKey($billing);
                if (!is_string($scope['recipient_key'])
                    || $scope['recipient_key'] !== $expectedRecipient) {
                    throw SifException::conflict('UC088 document contains a different fiscal recipient');
                }
            }
        }
    }

    private function plan(array $components): array
    {
        if (!array_is_list($components) || count($components) < 1 || count($components) > 500) {
            throw SifException::validation('UC088 requires a bounded complete component list');
        }
        $seen = []; $new = []; $existing = []; $canonical = []; $lineCount = 0;
        $newOperationLines = [];
        foreach ($components as $component) {
            if (!is_array($component) || !is_string($component['component_id'] ?? null)
                || trim($component['component_id']) !== $component['component_id']
                || $component['component_id'] === '' || strlen($component['component_id']) > 120
                || !is_array($component['issuer'] ?? null)
                || !is_array($component['invoice'] ?? null)) {
                throw SifException::validation('UC088 incomplete qualified component');
            }
            $id = $component['component_id'];
            if (isset($seen[$id])) throw SifException::conflict('UC088 duplicate component identifier');
            $seen[$id] = true;
            $issuer = self::issuer($component['issuer']['nif'] ?? null);
            $invoice = $component['invoice'];
            if (!is_array($invoice['lines'] ?? null) || !array_is_list($invoice['lines'])
                || $invoice['lines'] === []) {
                throw SifException::validation('UC088 component requires complete document lines');
            }
            if (array_key_exists('payment', $invoice)) {
                throw SifException::conflict('UC088 composition cannot merge or create payment commands');
            }
            if (array_key_exists('coverage', $component)
                || array_key_exists('covered_amount', $component)) {
                throw SifException::conflict('UC088 partial coverage needs authoritative reconciliation');
            }
            self::assertSingleDocument($invoice, $issuer);
            // Validate all existing fiscal/arithmetic intake rules without
            // pretending this SIF runtime can issue for another issuer.
            $validationCopy = $invoice;
            unset($validationCopy['issuer'], $validationCopy['issuer_nif']);
            foreach ($validationCopy['lines'] as &$line) {
                unset($line['issuer'], $line['issuer_nif']);
            }
            unset($line);
            $validated = (new InvoicePayloadValidator())->validate($validationCopy);
            (new FiscalMapper())->assertQualifiedInvoiceLines($validated['lines'], $validated['totals']);
            if (!is_int($invoice['year'] ?? null) || $invoice['year'] < 1 || $invoice['year'] > 9999
                || ($invoice['currency'] ?? 'EUR') !== 'EUR') {
                throw SifException::validation('UC088 component requires explicit year and supported currency');
            }
            // Rectifying/simplified documents have their own legal grouping
            // rules. The active PACK/GRUP composition is ordinary F1 only.
            if ($validated['type'] !== 'F1') {
                throw SifException::conflict('UC088 specialized document composition requires review');
            }
            $lineCount += count($validated['lines']);
            if ($lineCount > 2000) throw SifException::validation('UC088 component lines exceed bounded scope');
            $amount = DecimalAmount::cents($validated['totals']['total']);
            if ($amount <= 0) throw SifException::conflict('UC088 component must have positive net coverage');
            $key = self::recipientKey($validated['billing']);
            $identity = [
                'issuer_nif' => $issuer, 'recipient_key' => $key,
                'series' => $validated['series'], 'year' => $invoice['year'],
                'type' => $validated['type'], 'currency' => 'EUR',
                // The current writer freezes one operation/date/timing per
                // document. A proposed merge cannot discard these attributes.
                'document_context' => self::documentContext($validated),
            ];
            $groupKey = self::encode($identity);
            $entry = $identity + ['component_ids' => [], 'total_cents' => 0];
            if (array_key_exists('existing_invoice_uuid', $component)) {
                $uuid = $component['existing_invoice_uuid'];
                if (!is_string($uuid)
                    || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
                    throw SifException::validation('UC088 existing coverage requires one canonical invoice UUID');
                }
                // Whole-document snapshots cannot be counted twice. A reader
                // with line-level partial coverage must reconcile it first.
                if (isset($existing[$uuid])) {
                    throw SifException::conflict('UC088 repeated existing invoice requires quantitative reconciliation');
                }
                $existing[$uuid] = $entry + ['uuid_factura' => $uuid];
                $existing[$uuid]['component_ids'] = [$id];
                $existing[$uuid]['total_cents'] = $amount;
            } else {
                foreach ($validated['lines'] as $line) {
                    $uuidLine = $line['uuid_operation_line'] ?? null;
                    if (!is_string($uuidLine) || $uuidLine === '') continue;
                    if (isset($newOperationLines[$uuidLine]) && $newOperationLines[$uuidLine] !== $id) {
                        throw SifException::conflict('UC088 overlapping complete components require quantitative reconciliation');
                    }
                    // A product and its discount may legitimately share the
                    // same commercial origin within one complete component.
                    $newOperationLines[$uuidLine] = $id;
                }
                if (isset($new[$groupKey])) {
                    self::assertBillingCompatible($new[$groupKey]['billing'], $validated['billing']);
                    self::assertBillingCompatible($validated['billing'], $new[$groupKey]['billing']);
                }
                $new[$groupKey] ??= $entry + [
                    'billing' => $validated['billing'], 'lines' => [], 'base_cents' => 0, 'vat_cents' => 0,
                ];
                $new[$groupKey]['component_ids'][] = $id;
                $new[$groupKey]['total_cents'] += $amount;
                $new[$groupKey]['base_cents'] += DecimalAmount::cents($validated['totals']['taxable_base']);
                $new[$groupKey]['vat_cents'] += DecimalAmount::cents($validated['totals']['iva_import']);
                array_push($new[$groupKey]['lines'], ...$validated['lines']);
            }
            $canonical[$id] = ['issuer_nif' => $issuer, 'invoice' => $invoice]
                + (isset($component['existing_invoice_uuid'])
                    ? ['existing_invoice_uuid' => $component['existing_invoice_uuid']] : []);
        }
        ksort($new, SORT_STRING); ksort($existing, SORT_STRING); ksort($canonical, SORT_STRING);
        foreach ($new as $row) {
            (new FiscalMapper())->assertQualifiedInvoiceLines($row['lines'], [
                'taxable_base' => DecimalAmount::format($row['base_cents']),
                'iva_import' => DecimalAmount::format($row['vat_cents']),
                'total' => DecimalAmount::format($row['total_cents']),
            ]);
        }
        $format = static function (array $row): array {
            sort($row['component_ids'], SORT_STRING);
            $row['total'] = DecimalAmount::format($row['total_cents']);
            unset($row['total_cents'], $row['billing'], $row['base_cents'], $row['vat_cents'], $row['lines']);
            return $row;
        };
        return [
            'status' => count($new) + count($existing) > 1
                ? 'SEPARATE_DOCUMENTS_REQUIRED' : 'SINGLE_DOCUMENT_COMPATIBLE',
            'documents' => array_values(array_map($format, $new)),
            'existing_documents' => array_values(array_map($format, $existing)),
            'new_invoice_required' => $new !== [],
            'decision_sha256' => hash('sha256', self::encode($canonical)),
        ];
    }

    private static function assertBillingCompatible(array $expected, array $actual): void
    {
        if (self::recipientKey($expected) !== self::recipientKey($actual)) {
            throw SifException::conflict('UC088 document contains a different fiscal recipient');
        }
        // Email is a communication destination, not fiscal identity. Optional
        // fiscal attributes, when explicitly carried by a line, must agree.
        foreach (['name', 'address', 'cp', 'city', 'province', 'country'] as $field) {
            if (array_key_exists($field, $actual)
                && (!is_string($actual[$field])
                    || trim($actual[$field]) !== trim((string) ($expected[$field] ?? '')))) {
                throw SifException::conflict('UC088 document contains divergent fiscal recipient data');
            }
        }
    }

    private static function recipientKey(array $billing): string
    {
        FiscalRecipientIdentificationBoundary::assertReadyToIssue($billing);
        $id = FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
        return isset($id['NIF']) ? 'NIF:' . $id['NIF']
            : 'IDOTRO:' . self::encode($id['IDOtro']);
    }

    private static function documentContext(array $invoice): array
    {
        $context = [];
        foreach (['uuid_operation', 'operation_date', 'issue_date', 'fiscal_timing'] as $field) {
            $value = $invoice[$field] ?? null;
            if ($value !== null && (!is_string($value) || trim($value) === '')) {
                throw SifException::validation('UC088 invalid explicit document context');
            }
            $context[$field] = $value;
        }
        foreach (['emesa_abans_cobrament', 'uc004_invoice_before_payment'] as $field) {
            $value = $invoice[$field] ?? 0;
            if (!in_array($value, [0, 1, '0', '1', false, true], true)) {
                throw SifException::validation('UC088 invalid explicit document timing');
            }
            $context[$field] = (int) $value;
        }
        return $context;
    }

    private static function issuer(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[A-Z0-9]{9}$/D', strtoupper(trim($value))) !== 1) {
            throw SifException::validation('UC088 explicit issuer requires an AEAT NIF');
        }
        return strtoupper(trim($value));
    }

    private static function encode(array $value): string
    {
        $sort = static function (array $row) use (&$sort): array {
            if (!array_is_list($row)) ksort($row, SORT_STRING);
            foreach ($row as &$item) if (is_array($item)) $item = $sort($item);
            return $row;
        };
        try {
            return json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            throw SifException::validation('UC088 component snapshot is not canonical JSON');
        }
    }
}
