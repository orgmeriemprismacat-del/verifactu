<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Aeat\FiscalSnapshotFactory;

final class InvoicePayloadValidator
{
    public function validate(array $payload): array
    {
        foreach (['aeat_fields', 'aeat_header', 'aeat'] as $forbidden) {
            if (array_key_exists($forbidden, $payload)) {
                throw SifException::validation(
                    'Caller-supplied AEAT structures are forbidden; the central fiscal mapper owns them'
                );
            }
        }

        foreach (['idempotency_key', 'series', 'type', 'source_channel', 'billing', 'totals', 'lines'] as $key) {
            if (!array_key_exists($key, $payload)) {
                throw SifException::validation("Missing invoice field {$key}");
            }
        }

        $this->assertIdempotencyKey($payload['idempotency_key']);
        $this->assertSourceChannel($payload['source_channel']);
        $this->assertTraceMetadata($payload);
        $this->assertOperationUuid($payload);
        if (array_key_exists('uuid_operation', $payload) && $payload['uuid_operation'] !== null && $payload['uuid_operation'] !== '') {
            $payload['uuid_operation'] = strtolower(trim((string) $payload['uuid_operation']));
        }
        $payload['idempotency_key'] = trim((string) $payload['idempotency_key']);
        $payload['source_channel'] = strtoupper(trim((string) $payload['source_channel']));

        if (!in_array($payload['series'], ['A', 'R'], true)) {
            throw SifException::validation('Invalid invoice series');
        }

        if (in_array($payload['type'], ['F3', 'R2', 'R5'], true)) {
            throw SifException::validation(
                'F3/R2/R5 are intentionally outside the declared SIF PrisMa 1.0.0 functional scope'
            );
        }

        // Scope 1.0.0: F3 (no simplificada canje), R2 (no concurs),
        // R5 (no rectificatives de simplificades).
        // See documentacio/06-compliment-aeat/decisio-exclusio-r2-r5-2026-10-10.md.
        if (!in_array($payload['type'], ['F1', 'F2', 'R1', 'R3', 'R4'], true)) {
            throw SifException::validation('Invalid invoice type');
        }

        $ordinary = in_array($payload['type'], ['F1', 'F2'], true);
        if (($payload['series'] === 'A') !== $ordinary) {
            throw SifException::validation('Invoice series does not match invoice type');
        }

        if (!is_array($payload['billing'])) {
            throw SifException::validation('Invalid billing block');
        }

        // UC087: catch PDF/AEAT identity parity errors at invoice intake,
        // before the transaction may reserve a fiscal number or chain lock.
        // Repeat at freeze and official registration for prebuilt snapshots.
        FiscalSnapshotFactory::assertCanonicalRecipientForDocument($payload);

        foreach (['name', 'nif'] as $key) {
            if (!isset($payload['billing'][$key])
                || !FiscalTextXmlGuard::hasMeaningfulXmlCharacters($payload['billing'][$key])) {
                throw SifException::validation("Missing billing field {$key}");
            }
            $payload['billing'][$key] = trim($payload['billing'][$key]);
        }

        // Full invoices/rectifications require classified AEAT NIF or IDOtro
        // before fiscal writes. Unapproved IDOtro issuance fails closed.
        // F2 (simplified invoice) remains outside this recipient-specific guard.
        if ($payload['type'] !== 'F2') {
            FiscalRecipientIdentificationBoundary::assertReadyToIssue($payload['billing']);
        }

        // Full F1/rectification postal presence, ES province and XML-safe
        // fields already block immutable freeze. Check them at intake too,
        // BEFORE InvoiceService acquires transaction locks/fiscal sequence.
        // Keep the same check at freeze and RegistrationSnapshot for callers
        // that supply a prebuilt payload; F2 keeps its existing exception.
        FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration($payload);

        if (!is_array($payload['totals'])) {
            throw SifException::validation('Invalid totals block');
        }

        foreach (['import_base', 'taxable_base', 'iva_import', 'total'] as $key) {
            if (!isset($payload['totals'][$key]) || !is_numeric($payload['totals'][$key])) {
                throw SifException::validation("Invalid total {$key}");
            }
            $this->toCents($payload['totals'][$key]);
        }
        if (array_key_exists('discount', $payload['totals'])) {
            $this->toCents($payload['totals']['discount']);
        }

        if (!is_string($payload['totals']['iva_regim'] ?? null)
            || trim($payload['totals']['iva_regim']) === '') {
            throw SifException::validation('Missing mandatory PDF tax field totals.iva_regim');
        }

        $this->assertExemptionReason($payload['totals']);

        if (!is_array($payload['lines']) || count($payload['lines']) < 1) {
            throw SifException::validation('Invoice requires at least one line');
        }

        foreach ($payload['lines'] as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation("Invalid invoice line {$index}");
            }

            foreach (['concept', 'quantity', 'unit_price', 'base', 'total'] as $key) {
                if (!array_key_exists($key, $line)) {
                    throw SifException::validation("Missing invoice line field {$key}");
                }
            }

            if (!is_string($line['concept']) || trim($line['concept']) === '') {
                throw SifException::validation("Invalid invoice line concept {$index}");
            }
            $payload['lines'][$index]['concept'] = trim($line['concept']);

            foreach (['quantity', 'unit_price', 'base', 'total'] as $key) {
                if (!is_numeric($line[$key])) {
                    throw SifException::validation("Invalid invoice line amount {$key}");
                }
            }
            // Monetary fields require exact cents even if a field is not
            // used by the header reconciliation (e.g. unit_price).
            // Quantity and IVA percentage are not monetary amounts.
            foreach (['unit_price', 'base', 'total', 'import_base',
                      'discount_amount', 'taxable_base', 'iva_import'] as $key) {
                if (array_key_exists($key, $line)) {
                    $this->toCents($line[$key]);
                }
            }

            $this->assertExemptionReason($line);
            $this->assertOperationLineUuid($line);
            $this->assertOperationLineHasOperation($payload, $line);
        }

        if (isset($payload['uc004_context']['line_schema'])) GroupedUc004Coverage::validate($payload);
        $this->assertLineTotalsMatchHeader($payload);

        // UC-088: a builder may omit per-line identity because this payload is
        // already one document. Explicit identities must never be ignored or
        // silently replaced with the header/runtime issuer during freezing.
        MultiConceptInvoiceDecisionService::assertSingleDocument($payload);

        return $payload;
    }

    private function assertIdempotencyKey(mixed $value): void
    {
        if (!is_string($value)) {
            throw SifException::validation('Invalid invoice idempotency key');
        }

        $key = trim($value);
        if ($key === '' || strlen($key) > 100) {
            throw SifException::validation('Invalid invoice idempotency key');
        }
    }

    private function assertSourceChannel(mixed $value): void
    {
        if (!is_string($value)) {
            throw SifException::validation('Invalid invoice source channel');
        }

        $channel = trim($value);
        if ($channel === '' || strlen($channel) > 30) {
            throw SifException::validation('Invalid invoice source channel');
        }
    }

    private function assertTraceMetadata(array $payload): void
    {
        foreach (['request_id' => 120, 'correlation_id' => 120, 'actor_role' => 80] as $field => $maxLength) {
            if (!array_key_exists($field, $payload) || $payload[$field] === null || $payload[$field] === '') {
                continue;
            }
            if (!is_string($payload[$field])) {
                throw SifException::validation("Invalid invoice trace field {$field}");
            }

            $value = trim($payload[$field]);
            // UC-069: the signed human role/request ID must be validated even
            // on PHP hosts without mbstring. Invalid UTF-8 is never accepted.
            $length = preg_match('//u', $value) === 1
                ? (function_exists('mb_strlen')
                    ? mb_strlen($value, 'UTF-8')
                    : preg_match_all('/./us', $value))
                : false;
            if ($value === '' || $value !== $payload[$field]
                || !is_int($length) || $length > $maxLength) {
                throw SifException::validation("Invalid invoice trace field {$field}");
            }
        }

        if (array_key_exists('actor_type', $payload)
            && $payload['actor_type'] !== null
            && $payload['actor_type'] !== ''
        ) {
            if (!is_string($payload['actor_type'])) {
                throw SifException::validation('Invalid invoice trace field actor_type');
            }
            $actorType = strtoupper(trim($payload['actor_type']));
            if ($actorType !== $payload['actor_type']
                || !in_array($actorType, ['HUMAN', 'SYSTEM', 'PROCESS'], true)
            ) {
                throw SifException::validation('Invalid invoice trace field actor_type');
            }
        }
    }


    private function assertOperationUuid(array $payload): void
    {
        if (!array_key_exists('uuid_operation', $payload)
            || $payload['uuid_operation'] === null
            || $payload['uuid_operation'] === ''
        ) {
            return;
        }

        $uuid = strtolower(trim((string) $payload['uuid_operation']));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
            $uuid
        ) !== 1) {
            throw SifException::validation('Invalid commercial operation UUID');
        }
    }

    private function assertLineTotalsMatchHeader(array $payload): void
    {
        $sums = ['import_base' => 0, 'discount' => 0, 'taxable_base' => 0, 'iva_import' => 0, 'total' => 0];

        foreach ($payload['lines'] as $line) {
            $sums['import_base'] += $this->toCents($line['import_base'] ?? $line['base']);
            $sums['discount'] += $this->toCents($line['discount_amount'] ?? '0.00');
            $sums['taxable_base'] += $this->toCents($line['taxable_base'] ?? $line['base']);
            $sums['iva_import'] += $this->toCents($line['iva_import'] ?? '0.00');
            $sums['total'] += $this->toCents($line['total']);
        }

        $expected = [
            'import_base' => $this->toCents($payload['totals']['import_base']),
            'discount' => $this->toCents($payload['totals']['discount'] ?? '0.00'),
            'taxable_base' => $this->toCents($payload['totals']['taxable_base']),
            'iva_import' => $this->toCents($payload['totals']['iva_import'] ?? '0.00'),
            'total' => $this->toCents($payload['totals']['total']),
        ];

        foreach ($expected as $field => $value) {
            if ($sums[$field] !== $value) {
                throw SifException::validation("Invoice {$field} does not match line totals");
            }
        }
    }

    private function toCents(mixed $value): int
    {
        // JSON decimal strings (or whole integers) retain the original
        // monetary precision. PHP floats do not: their source precision
        // may already be lost, so the fiscal boundary must reject them.
        if ((!is_string($value) && !is_int($value)) || !is_numeric($value)) {
            throw SifException::validation('Invalid invoice monetary value');
        }

        try {
            return DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            // Fail closed: never round a subcent input into an issued invoice.
            throw SifException::validation('Invalid invoice monetary value');
        }
    }

    private function assertOperationLineUuid(array $line): void
    {
        if (!array_key_exists('uuid_operation_line', $line)
            || $line['uuid_operation_line'] === null
            || $line['uuid_operation_line'] === ''
        ) {
            return;
        }

        $uuid = strtolower(trim((string) $line['uuid_operation_line']));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
            $uuid
        ) !== 1) {
            throw SifException::validation('Invalid commercial operation line UUID');
        }
    }

    private function assertOperationLineHasOperation(array $payload, array $line): void
    {
        if (!array_key_exists('uuid_operation_line', $line)
            || $line['uuid_operation_line'] === null
            || $line['uuid_operation_line'] === ''
        ) {
            return;
        }

        if (!array_key_exists('uuid_operation', $payload)
            || $payload['uuid_operation'] === null
            || trim((string) $payload['uuid_operation']) === ''
        ) {
            throw SifException::validation(
                'Commercial operation line requires commercial operation UUID'
            );
        }
    }

    private function assertExemptionReason(array $block): void
    {
        if (!is_string($block['iva_regim'] ?? null) || trim($block['iva_regim']) === '') {
            throw SifException::validation('Missing IVA regime');
        }
        $regime = strtoupper(trim($block['iva_regim']));
        $rawReason = $block['exemption_reason'] ?? '';
        if (!is_string($rawReason)) {
            throw SifException::validation('Invalid exemption reason');
        }
        $reason = strtoupper(trim($rawReason));
        if ($regime !== 'EXEMPT') {
            if ($reason === '') return;
            throw SifException::validation('Exemption reason requires EXEMPT IVA regime');
        }
        if (!in_array($reason, ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'], true)) {
            throw SifException::validation('EXEMPT IVA regime requires explicit exemption reason E1-E8');
        }
        foreach (['iva_pct', 'iva_import'] as $field) {
            // Match numeric zero exactly, without rounding a non-zero quota away.
            $value = $block[$field] ?? null;
            if ((!is_string($value) && !is_int($value) && !is_float($value))
                || preg_match('/^[+-]?0+(?:\.0+)?$/D', (string) $value) !== 1) {
                throw SifException::validation('EXEMPT IVA regime requires zero ' . $field);
            }
        }
    }
}
