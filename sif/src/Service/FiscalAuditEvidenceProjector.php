<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Redacted technical evidence from stored bytes, never a regenerated XML.
 * JSON byte digests describe bytes returned by PDO: MySQL JSON storage may
 * normalize its representation. They are not HASH_FACT or an AEAT Huella.
 */
final class FiscalAuditEvidenceProjector
{
    private const MAX_BIGINT = '9223372036854775807';

    public function project(array $row): array
    {
        $warnings = [];
        [$payloadEvidence, $payload] = $this->jsonEvidence($row, 'PAYLOAD_JSON');
        $responseSource = array_key_exists('AEAT_RESPONSE_JSON', $row) ? 'AEAT_RESPONSE_JSON'
            : (array_key_exists('RESPONSE_JSON', $row) ? 'RESPONSE_JSON' : null);
        [$responseEvidence] = $this->jsonEvidence($row, $responseSource ?? 'AEAT_RESPONSE_JSON');
        if (array_key_exists('AEAT_RESPONSE_JSON', $row) && array_key_exists('RESPONSE_JSON', $row)
            && $row['AEAT_RESPONSE_JSON'] !== $row['RESPONSE_JSON']) {
            $responseSource = 'AMBIGUOUS';
            $responseEvidence = ['status' => 'INVALID', 'sha256' => null, 'byte_count' => null];
            $warnings[] = 'RESPONSE_SOURCE_AMBIGUOUS';
        }
        if ($payloadEvidence['status'] === 'INVALID') $warnings[] = 'PAYLOAD_JSON_INVALID';
        if ($responseEvidence['status'] === 'INVALID') $warnings[] = 'RESPONSE_JSON_INVALID';

        $record = [
            'ID' => $this->decimal($row['ID'] ?? null),
            'FISCAL_ORDER' => $this->decimal($row['FISCAL_ORDER'] ?? null),
            'TIPUS_REGISTRE' => $this->enum($row['TIPUS_REGISTRE'] ?? null, ['ALTA', 'ANULACIO', 'SUBSANACIO']),
        ];
        if (in_array(null, $record, true)) $warnings[] = 'RECORD_METADATA_INVALID';
        $frozenOrder = $this->decimal($payload['fiscal_order'] ?? null);
        $frozenType = $this->enum($payload['record_type'] ?? null, ['ALTA', 'ANULACIO', 'SUBSANACIO']);
        if ($payload !== null && ($frozenOrder === null || $frozenOrder !== $record['FISCAL_ORDER']
            || (array_key_exists('record_type', $payload)
                && ($frozenType === null || $frozenType !== $record['TIPUS_REGISTRE'])))) {
            $warnings[] = 'FROZEN_RECORD_METADATA_INVALID';
        }
        $lineCount = null;
        if ($payload !== null && array_key_exists('lines', $payload)) {
            if (is_array($payload['lines']) && array_is_list($payload['lines'])
                && count(array_filter($payload['lines'], 'is_array')) === count($payload['lines'])) {
                $lineCount = (string) count($payload['lines']);
            } else {
                $warnings[] = 'FROZEN_LINES_INVALID';
            }
        }
        $totals = [];
        $rawTotals = $payload['totals'] ?? null;
        if ($rawTotals !== null && !is_array($rawTotals)) $warnings[] = 'FROZEN_TOTALS_INVALID';
        foreach (['import_base', 'discount', 'taxable_base', 'iva_import', 'total'] as $field) {
            $raw = is_array($rawTotals) ? ($rawTotals[$field] ?? null) : null;
            $totals[$field] = $this->money($raw);
            if ($raw !== null && $totals[$field] === null) $warnings[] = 'FROZEN_AMOUNT_INVALID';
        }
        $fiscalInvoice = $payload['fiscal_snapshot']['invoice'] ?? null;
        $issuedAt = is_array($fiscalInvoice) ? $this->date($fiscalInvoice['issued_at'] ?? null) : null;
        if (is_array($fiscalInvoice) && ($fiscalInvoice['issued_at'] ?? null) !== null && $issuedAt === null) {
            $warnings[] = 'FROZEN_ISSUE_DATE_INVALID';
        }
        $invoiceType = $this->enum($payload['type'] ?? null, ['F1', 'F2', 'F3', 'R1', 'R2', 'R3', 'R4', 'R5']);
        if (($payload['type'] ?? null) !== null && $invoiceType === null) $warnings[] = 'FROZEN_INVOICE_TYPE_INVALID';

        $aeat = $this->aeat($payload, $payloadEvidence['status'], $warnings);
        $xml = $this->bytesEvidence($row, 'XML_PAYLOAD') + ['verified' => false];
        if ($xml['status'] === 'INVALID') $warnings[] = 'XML_STORED_VALUE_INVALID';
        if ($xml['status'] === 'RECORDED') $warnings[] = 'XML_BYTES_NOT_VALIDATED';
        return [
            'contract_version' => 'uc035.evidence.v1', 'record' => $record,
            'payload' => $payloadEvidence + [
                'fiscal_order' => $frozenOrder, 'record_type' => $frozenType,
                'invoice_type' => $invoiceType, 'issued_at' => $issuedAt,
                'line_count' => $lineCount, 'totals' => $totals,
            ],
            'response' => ['source' => $responseSource] + $responseEvidence,
            'aeat' => $aeat, 'xml' => $xml,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function aeat(?array $payload, string $payloadStatus, array &$warnings): array
    {
        $result = [
            'status' => 'NOT_AVAILABLE', 'type' => null, 'huella' => null,
            'previous_huella' => null, 'hash_type' => null, 'generated_at' => null,
            'invoice_type' => null, 'cuota_total' => null, 'importe_total' => null,
        ];
        if ($payload === null) {
            if ($payloadStatus === 'INVALID') $result['status'] = 'INVALID';
            return $result;
        }
        if (!array_key_exists('aeat', $payload)) return $result;
        $snapshot = $payload['aeat'];
        if (!is_array($snapshot) || !is_array($snapshot['record'] ?? null)) {
            $result['status'] = 'INVALID';
            $warnings[] = 'AEAT_SNAPSHOT_INVALID';
            return $result;
        }
        $record = $snapshot['record'];
        $result['type'] = $this->enum($snapshot['type'] ?? null, ['RegistroAlta', 'RegistroAnulacion']);
        $result['huella'] = $this->digest($record['Huella'] ?? null);
        $result['hash_type'] = $this->enum($record['TipoHuella'] ?? null, ['01']);
        $result['generated_at'] = $this->date($record['FechaHoraHusoGenRegistro'] ?? null);
        $previous = $record['Encadenamiento']['RegistroAnterior']['Huella'] ?? null;
        $result['previous_huella'] = $this->digest($previous);
        $result['invoice_type'] = $this->enum($record['TipoFactura'] ?? null,
            ['F1', 'F2', 'F3', 'R1', 'R2', 'R3', 'R4', 'R5']);
        $result['cuota_total'] = $this->money($record['CuotaTotal'] ?? null);
        $result['importe_total'] = $this->money($record['ImporteTotal'] ?? null);
        $valid = $result['type'] !== null && $result['huella'] !== null
            && $result['hash_type'] !== null && $result['generated_at'] !== null
            && ($previous === null || $result['previous_huella'] !== null);
        foreach (['TipoFactura' => 'invoice_type', 'CuotaTotal' => 'cuota_total', 'ImporteTotal' => 'importe_total'] as $source => $target) {
            if (($record[$source] ?? null) !== null && $result[$target] === null) $valid = false;
        }
        $result['status'] = $valid ? 'RECORDED' : 'INVALID';
        if (!$valid) $warnings[] = 'AEAT_SNAPSHOT_INVALID';
        return $result;
    }

    private function jsonEvidence(array $row, string $column): array
    {
        $evidence = $this->bytesEvidence($row, $column);
        $decoded = null;
        if ($evidence['status'] === 'RECORDED') {
            try {
                if (!str_starts_with(ltrim($row[$column]), '{')) throw new \JsonException('Object required');
                $decoded = json_decode($row[$column], true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
                json_encode($decoded, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
                if (!is_array($decoded)) throw new \JsonException('Object required');
            } catch (\JsonException) {
                $decoded = null;
                $evidence['status'] = 'INVALID';
            }
        }
        return [$evidence, $decoded];
    }

    private function bytesEvidence(array $row, string $column): array
    {
        if (!array_key_exists($column, $row)) return ['status' => 'NOT_READ', 'sha256' => null, 'byte_count' => null];
        if ($row[$column] === null || $row[$column] === '') return ['status' => 'ABSENT', 'sha256' => null, 'byte_count' => null];
        if (!is_string($row[$column])) return ['status' => 'INVALID', 'sha256' => null, 'byte_count' => null];
        return ['status' => 'RECORDED', 'sha256' => hash('sha256', $row[$column]),
            'byte_count' => (string) strlen($row[$column])];
    }

    private function decimal(mixed $value): ?string
    {
        if (is_int($value)) $value = (string) $value;
        return is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (strlen($value) < strlen(self::MAX_BIGINT)
                || (strlen($value) === strlen(self::MAX_BIGINT) && strcmp($value, self::MAX_BIGINT) <= 0))
            ? $value : null;
    }

    private function money(mixed $value): ?string
    {
        // Display original exact decimals. Never round/normalize a float or a
        // malformed amount just to make the evidence appear valid.
        return is_string($value) && preg_match('/^-?(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/D', $value) === 1
            ? $value : null;
    }

    private function digest(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/Di', $value) === 1 ? $value : null;
    }

    private function enum(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private function date(mixed $value): ?string
    {
        if (!is_string($value)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) return null;
        try {
            $date = new \DateTimeImmutable($value);
            $errors = \DateTimeImmutable::getLastErrors();
            return $errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0) ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
