<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\RecordHash;
use Prisma\Sif\Domain\HashCalculator;

/** Pure, redacted projection. A local digest is never evidence of AEAT acceptance. */
final class FiscalAuditReadProjector
{
    private const MAX_ID = '9223372036854775807';
    private const TERMINAL = ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'];

    public function project(array $snapshot): array
    {
        foreach (['invoice', 'records', 'queues', 'attempts'] as $key) {
            if (!isset($snapshot[$key]) || !is_array($snapshot[$key])) {
                throw new \InvalidArgumentException('Incomplete fiscal audit snapshot.');
            }
        }
        foreach (['records', 'queues', 'attempts'] as $key) {
            if (!array_is_list($snapshot[$key])) {
                throw new \InvalidArgumentException('Invalid fiscal audit row collection.');
            }
        }

        $invoice = $this->invoice($snapshot['invoice']);
        $warnings = [];
        $chainIssues = [];
        if ($invoice['UUID_FACTURA'] === null || $invoice['NUM_VISIBLE'] === null) {
            $chainIssues[] = 'INVOICE_IDENTITY_INVALID';
        }
        $records = [];
        $payloads = [];
        $idCounts = [];
        $orderCounts = [];
        foreach ($snapshot['records'] as $raw) {
            if (!is_array($raw)) {
                $chainIssues[] = 'RECORD_ROW_INVALID';
                continue;
            }
            $id = $this->decimal($raw['ID'] ?? null);
            $order = $this->decimal($raw['FISCAL_ORDER'] ?? null);
            $idCounts[$id ?? 'invalid'] = ($idCounts[$id ?? 'invalid'] ?? 0) + 1;
            $orderCounts[$order ?? 'invalid'] = ($orderCounts[$order ?? 'invalid'] ?? 0) + 1;
            $payload = $this->decode($raw['PAYLOAD_JSON'] ?? null);
            $integrity = $this->integrity($raw, $payload, $invoice);
            if ($id === null) {
                $integrity['issues'][] = 'RECORD_ID_INVALID';
                $integrity['status'] = 'FAIL';
            }
            $response = $this->response($raw, $warnings);
            $index = count($records);
            $records[] = [
                'ID' => $id,
                'FISCAL_ORDER' => $order,
                'TIPUS_REGISTRE' => $this->enum($raw['TIPUS_REGISTRE'] ?? null, ['ALTA', 'ANULACIO', 'SUBSANACIO']),
                'HASH_FACT' => $this->digest($raw['HASH_FACT'] ?? null),
                'HASH_FACT_ANT' => $this->digest($raw['HASH_FACT_ANT'] ?? null),
                'ESTAT_AEAT' => $this->aeatState($raw['ESTAT_AEAT'] ?? null),
                'DATE_CREATED' => $this->date($raw['DATE_CREATED'] ?? null),
                'DATE_SENT' => $this->date($raw['DATE_SENT'] ?? null),
                'integrity' => $integrity,
                'response' => $response,
                'queues' => [],
                'attempts' => [],
            ];
            $payloads[$index] = $payload;
        }

        $byId = [];
        $byOrder = [];
        foreach ($records as $index => &$record) {
            if ($record['ID'] !== null && $idCounts[$record['ID']] === 1) {
                $byId[$record['ID']] = $index;
            } elseif ($record['ID'] !== null) {
                $record['integrity']['issues'][] = 'DUPLICATE_RECORD_ID';
                $record['integrity']['status'] = 'FAIL';
            }
            if ($record['FISCAL_ORDER'] !== null && $orderCounts[$record['FISCAL_ORDER']] === 1) {
                $byOrder[$record['FISCAL_ORDER']] = $index;
            } elseif ($record['FISCAL_ORDER'] !== null) {
                $record['integrity']['issues'][] = 'DUPLICATE_FISCAL_ORDER';
                $record['integrity']['status'] = 'FAIL';
            }
        }
        unset($record);

        $queueCounts = [];
        foreach ($snapshot['queues'] as $row) {
            $id = is_array($row) ? $this->decimal($row['ID'] ?? null) : null;
            if ($id !== null) {
                $queueCounts[$id] = ($queueCounts[$id] ?? 0) + 1;
            }
        }
        $queueToRecord = [];
        foreach ($snapshot['queues'] as $row) {
            if (!is_array($row)) {
                $warnings[] = 'QUEUE_ROW_INVALID';
                continue;
            }
            $id = $this->decimal($row['ID'] ?? null);
            $payload = $this->decode($row['PAYLOAD_JSON'] ?? null);
            $order = $this->decimal($payload['fiscal_order'] ?? null);
            $index = $order === null ? null : ($byOrder[$order] ?? null);
            if ($id === null || ($queueCounts[$id] ?? 0) !== 1 || $index === null
                || $invoice['UUID_FACTURA'] === null
                || ($row['UUID_FACTURA'] ?? null) !== $invoice['UUID_FACTURA']
                || ($payload['uuid_factura'] ?? null) !== $invoice['UUID_FACTURA']
                || $records[$index]['integrity']['payload_hash'] !== 'PASS'
                || in_array('FROZEN_RECORD_IDENTITY_INVALID', $records[$index]['integrity']['issues'], true)
                || $payload === null || $payloads[$index] === null
                || !hash_equals(
                    (new HashCalculator())->calculate($payloads[$index], $records[$index]['HASH_FACT_ANT']),
                    (new HashCalculator())->calculate($payload, $records[$index]['HASH_FACT_ANT'])
                )
            ) {
                $warnings[] = 'QUEUE_BINDING_INVALID';
                continue;
            }
            $queueToRecord[$id] = $index;
            $status = $this->enum($row['STATUS'] ?? null,
                ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'SENT', 'DEAD_LETTER']);
            $attempts = $this->decimal($row['ATTEMPTS'] ?? null, true);
            if ($status === null || $attempts === null) {
                $warnings[] = 'QUEUE_METADATA_INVALID';
            }
            if ($status === 'SENT' && (!in_array($records[$index]['ESTAT_AEAT'],
                ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)
                || $records[$index]['response']['status'] !== 'RECORDED')) {
                $warnings[] = 'QUEUE_SENT_WITHOUT_ACCEPTED_AEAT_RESPONSE';
            }
            $records[$index]['queues'][] = [
                'ID' => $id, 'STATUS' => $status, 'ATTEMPTS' => $attempts,
                'NEXT_RETRY_AT' => $this->date($row['NEXT_RETRY_AT'] ?? null),
                'SENT_AT' => $this->date($row['SENT_AT'] ?? null),
                'AEAT_ERROR_CODE' => $this->code($row['AEAT_ERROR_CODE'] ?? null, 80),
            ];
        }

        $attemptCounts = [];
        foreach ($snapshot['attempts'] as $row) {
            $uuid = is_array($row) ? $this->uuid($row['UUID_ATTEMPT'] ?? null) : null;
            if ($uuid !== null) {
                $attemptCounts[$uuid] = ($attemptCounts[$uuid] ?? 0) + 1;
            }
        }
        foreach ($snapshot['attempts'] as $row) {
            if (!is_array($row)) {
                $warnings[] = 'ATTEMPT_ROW_INVALID';
                continue;
            }
            $id = $this->decimal($row['FACTURA_REGISTRE_ID'] ?? null);
            $queueId = $this->decimal($row['FISCAL_QUEUE_ID'] ?? null);
            $uuid = $this->uuid($row['UUID_ATTEMPT'] ?? null);
            $number = $this->decimal($row['ATTEMPT_NO'] ?? null);
            $index = $id === null ? null : ($byId[$id] ?? null);
            if ($index === null || $queueId === null || !array_key_exists($queueId, $queueToRecord)
                || $queueToRecord[$queueId] !== $index || $uuid === null
                || ($attemptCounts[$uuid] ?? 0) !== 1 || $number === null) {
                $warnings[] = 'ATTEMPT_BINDING_INVALID';
                continue;
            }
            $status = $this->enum($row['STATUS'] ?? null,
                ['STARTED', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED', 'FAILED', 'UNCERTAIN']);
            $environment = $this->enum($row['ENVIRONMENT'] ?? null, ['preproduction', 'production']);
            if ($status === null || $environment === null) {
                $warnings[] = 'ATTEMPT_METADATA_INVALID';
            }
            $records[$index]['attempts'][] = [
                'UUID_ATTEMPT' => $uuid, 'ATTEMPT_NO' => $number,
                'ENVIRONMENT' => $environment,
                'ENDPOINT_CODE' => $this->code($row['ENDPOINT_CODE'] ?? null, 64),
                'STATUS' => $status,
                'RESPONSE_CODE' => $this->code($row['RESPONSE_CODE'] ?? null, 80),
                'RESPONSE_CSV' => $this->code($row['RESPONSE_CSV'] ?? null, 120),
                'ERROR_CODE' => $this->code($row['ERROR_CODE'] ?? null, 80),
                'STARTED_AT' => $this->date($row['STARTED_AT'] ?? null),
                'FINISHED_AT' => $this->date($row['FINISHED_AT'] ?? null),
            ];
        }

        foreach ($records as &$record) {
            if ($record['integrity']['status'] === 'FAIL') {
                $chainIssues[] = 'INVOICE_RECORD_INTEGRITY_FAILED';
            }
            if ($record['integrity']['aeat_hash'] === 'NOT_AVAILABLE') {
                $warnings[] = 'AEAT_HASH_NOT_AVAILABLE';
            }
            usort($record['queues'], fn (array $a, array $b): int => $this->compareDecimal($a['ID'], $b['ID']));
            usort($record['attempts'], fn (array $a, array $b): int => $this->compareDecimal($a['ATTEMPT_NO'], $b['ATTEMPT_NO']));
            $record['integrity']['issues'] = array_values(array_unique($record['integrity']['issues']));
        }
        unset($record);
        usort($records, fn (array $a, array $b): int => $this->compareDecimal($a['FISCAL_ORDER'], $b['FISCAL_ORDER']));
        $notApplicable = $records === [] &&
            (in_array($invoice['ESTAT_AEAT'], ['NO_VERIFACTU', 'HISTORICAL'], true)
             || $invoice['ESTAT_FACTURA'] === 'HISTORICAL');
        if ($records === [] && !$notApplicable) {
            $chainIssues[] = 'FISCAL_RECORDS_MISSING';
        }
        $head = $notApplicable && ($snapshot['chain_head'] ?? null) === null && ($snapshot['latest_record'] ?? null) === null
            ? null : $this->head($snapshot['chain_head'] ?? null, $snapshot['latest_record'] ?? null, $chainIssues);
        foreach ($records as $record) {
            if ($record['FISCAL_ORDER'] !== null && ($head['LAST_FISCAL_ORDER'] ?? null) !== null
                && ($this->compareDecimal($record['FISCAL_ORDER'], $head['LAST_FISCAL_ORDER']) > 0
                    || ($record['FISCAL_ORDER'] === $head['LAST_FISCAL_ORDER']
                        && $record['HASH_FACT'] !== $head['LAST_HASH']))) {
                $chainIssues[] = 'CHAIN_HEAD_INVOICE_RECORD_MISMATCH';
            }
        }
        $status = $chainIssues === [] ? ($notApplicable ? 'NOT_APPLICABLE' : 'PASS') : 'FAIL';
        return [
            'contract_version' => 'uc035.v1',
            'invoice' => $invoice, 'records' => $records,
            'chain' => [
                'status' => $status, 'scope' => 'INVOICE_AND_GLOBAL_NEIGHBOURS',
                'full_chain_verified' => false, 'head' => $head,
                'issues' => array_values(array_unique($chainIssues)),
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function integrity(array $row, ?array $payload, array $invoice): array
    {
        $issues = [];
        $order = $this->decimal($row['FISCAL_ORDER'] ?? null);
        $previousHash = $this->digest($row['HASH_FACT_ANT'] ?? null);
        $previous = $this->decode($row['PREVIOUS_PAYLOAD_JSON'] ?? null);
        $type = $this->enum($row['TIPUS_REGISTRE'] ?? null, ['ALTA', 'ANULACIO', 'SUBSANACIO']);
        if ($order === null || $invoice['UUID_FACTURA'] === null
            || ($row['UUID_FACTURA'] ?? null) !== $invoice['UUID_FACTURA']
            || ($payload['uuid_factura'] ?? null) !== $invoice['UUID_FACTURA']
            || $this->decimal($payload['fiscal_order'] ?? null) !== $order
            || ($payload['num_visible'] ?? null) !== $invoice['NUM_VISIBLE'] || $type === null
            || (isset($payload['record_type']) && $payload['record_type'] !== $type)) {
            $issues[] = 'FROZEN_RECORD_IDENTITY_INVALID';
        }
        $payloadHash = $this->validDigest($row, $payload) ? 'PASS' : 'FAIL';
        if ($payloadHash === 'FAIL') {
            $issues[] = 'PAYLOAD_HASH_INVALID';
        }
        $previousLink = 'FAIL';
        if ($order === '1') {
            if (($row['HASH_FACT_ANT'] ?? null) === null
                && ($row['PREVIOUS_FISCAL_ORDER'] ?? null) === null
                && ($row['PREVIOUS_RECORD_HASH'] ?? null) === null) {
                $previousLink = 'PASS';
            }
        } elseif ($order !== null && $previousHash !== null && $previous !== null) {
            $previousOrder = $this->decimal($row['PREVIOUS_FISCAL_ORDER'] ?? null);
            $previousRecordHash = $this->digest($row['PREVIOUS_RECORD_HASH'] ?? null);
            if ($previousOrder === $this->subtractOne($order)
                && $this->decimal($previous['fiscal_order'] ?? null) === $previousOrder
                && $this->uuid($previous['uuid_factura'] ?? null) !== null
                && ($previousOrder === '1'
                    ? ($row['PREVIOUS_RECORD_PREVIOUS_HASH'] ?? null) === null
                    : $this->digest($row['PREVIOUS_RECORD_PREVIOUS_HASH'] ?? null) !== null)
                && $previousRecordHash !== null && hash_equals($previousHash, $previousRecordHash)
                && $this->validDigest([
                    'HASH_FACT' => $previousRecordHash,
                    'HASH_FACT_ANT' => $row['PREVIOUS_RECORD_PREVIOUS_HASH'] ?? null,
                ], $previous)) {
                $previousLink = 'PASS';
            }
        }
        if ($previousLink === 'FAIL') {
            $issues[] = 'GLOBAL_PREVIOUS_LINK_INVALID';
        }
        [$aeatHash, $aeatPrevious] = $this->aeat($payload, $previous, $order, $type, $invoice, $issues);
        return [
            'status' => $issues === [] ? 'PASS' : 'FAIL',
            'payload_hash' => $payloadHash, 'previous_link' => $previousLink,
            'aeat_hash' => $aeatHash, 'aeat_previous_link' => $aeatPrevious,
            'issues' => $issues,
        ];
    }

    private function aeat(?array $payload, ?array $previous, ?string $order, ?string $type,
        array $invoice, array &$issues): array
    {
        if ($payload !== null && !array_key_exists('aeat', $payload)) {
            return ['NOT_AVAILABLE', 'NOT_AVAILABLE'];
        }
        $snapshot = $payload['aeat'] ?? null;
        if (!is_array($snapshot) || !is_array($snapshot['record'] ?? null)) {
            $issues[] = 'AEAT_SNAPSHOT_INVALID';
            return ['FAIL', 'FAIL'];
        }
        $hashStatus = 'FAIL';
        $linkStatus = 'FAIL';
        try {
            $factory = new RecordFactory();
            $identity = $factory->identity($snapshot);
            $record = $snapshot['record'];
            $expectedType = $type === 'ANULACIO' ? 'RegistroAnulacion' : 'RegistroAlta';
            $huella = $record['Huella'] ?? null;
            if (($snapshot['type'] ?? null) === $expectedType
                && $identity['NumSerieFactura'] === $invoice['NUM_VISIBLE']
                && ($snapshot['header']['ObligadoEmision']['NIF'] ?? null) === $identity['IDEmisorFactura']
                && $this->digest($huella) !== null
                && hash_equals((new RecordHash())->calculate($expectedType, $record), $huella)
                && ($record['TipoHuella'] ?? null) === '01'
                && ($type !== 'SUBSANACIO' || ($record['Subsanacion'] ?? null) === 'S')) {
                $hashStatus = 'PASS';
            }
            if ($order === '1') {
                if (($record['Encadenamiento'] ?? null) === ['PrimerRegistro' => 'S']) {
                    $linkStatus = 'PASS';
                }
            } elseif (is_array($previous['aeat'] ?? null)) {
                $previousSnapshot = $previous['aeat'];
                $previousIdentity = $factory->identity($previousSnapshot);
                $previousHuella = $previousSnapshot['record']['Huella'] ?? null;
                $linked = $record['Encadenamiento']['RegistroAnterior'] ?? null;
                if (is_array($linked) && !array_key_exists('PrimerRegistro', $record['Encadenamiento'])
                    && $this->digest($previousHuella) !== null
                    && hash_equals((new RecordHash())->calculate($previousSnapshot['type'],
                        $previousSnapshot['record']), $previousHuella)
                    && $previousIdentity['IDEmisorFactura'] === $identity['IDEmisorFactura']
                    && ($linked['Huella'] ?? null) === $previousHuella
                    && $this->sameIdentity($linked, $previousIdentity)) {
                    $linkStatus = 'PASS';
                }
            }
        } catch (\Throwable) {
            // Invalid frozen evidence is a visible failure, never a repair or exception dump.
        }
        if ($hashStatus === 'FAIL') {
            $issues[] = 'AEAT_HASH_OR_IDENTITY_INVALID';
        }
        if ($linkStatus === 'FAIL') {
            $issues[] = 'AEAT_PREVIOUS_LINK_INVALID';
        }
        return [$hashStatus, $linkStatus];
    }

    private function sameIdentity(array $actual, array $expected): bool
    {
        foreach ($expected as $key => $value) {
            if (($actual[$key] ?? null) !== $value) {
                return false;
            }
        }
        return true;
    }

    private function response(array $row, array &$warnings): array
    {
        $raw = $row['AEAT_RESPONSE_JSON'] ?? null;
        $result = ['status' => 'ABSENT', 'csv' => null, 'error_code' => null];
        if ($raw === null || $raw === '') {
            if (in_array($row['ESTAT_AEAT'] ?? null, self::TERMINAL, true)) {
                $warnings[] = 'TERMINAL_AEAT_WITHOUT_RESPONSE';
            }
            return $result;
        }
        $response = $this->decode($raw);
        $lineState = $response['estado_registro'] ?? null;
        $status = match ($lineState) {
            'Correcto' => 'ACCEPTED',
            'AceptadoConErrores' => 'ACCEPTED_WITH_ERRORS',
            'Incorrecto' => 'REJECTED',
            default => $this->enum($response['status'] ?? null, [...self::TERMINAL, 'ERROR']),
        };
        $result['csv'] = $this->code($response['csv'] ?? null, 120);
        $result['error_code'] = $this->code($response['error_code'] ?? null, 80);
        $valid = $response !== null && $status !== null;
        foreach (['csv', 'error_code'] as $key) {
            if (($response[$key] ?? null) !== null && ($response[$key] ?? null) !== '' && $result[$key] === null) {
                $valid = false;
            }
        }
        if (!$valid) {
            $result['status'] = 'INVALID';
            $warnings[] = 'AEAT_RESPONSE_INVALID';
        } else {
            $result['status'] = 'RECORDED';
            if ($status !== ($row['ESTAT_AEAT'] ?? null)) {
                $warnings[] = 'AEAT_RESPONSE_STATUS_MISMATCH';
            }
            if (isset($response['status']) && $response['status'] !== $status) {
                $result['status'] = 'INVALID';
                $warnings[] = 'AEAT_RESPONSE_STATUS_MISMATCH';
            }
        }
        return $result;
    }

    private function head(mixed $head, mixed $latest, array &$issues): ?array
    {
        if ($head === null && $latest === null) {
            $issues[] = 'CHAIN_HEAD_MISSING';
            return null;
        }
        if (!is_array($head)) {
            $issues[] = 'CHAIN_HEAD_INVALID';
            return null;
        }
        $order = $this->decimal($head['LAST_FISCAL_ORDER'] ?? null, true);
        $hash = $this->digest($head['LAST_HASH'] ?? null);
        $result = ['LAST_FISCAL_ORDER' => $order, 'LAST_HASH' => $hash];
        if ($order === '0' && ($head['LAST_HASH'] ?? null) === null && $latest === null) {
            return $result;
        }
        $payload = is_array($latest) ? $this->decode($latest['PAYLOAD_JSON'] ?? null) : null;
        if ($order === null || $order === '0' || $hash === null || !is_array($latest)
            || $this->decimal($latest['ID'] ?? null) === null
            || $this->decimal($latest['FISCAL_ORDER'] ?? null) !== $order
            || $this->decimal($payload['fiscal_order'] ?? null) !== $order
            || $this->uuid($latest['UUID_FACTURA'] ?? null) === null
            || ($payload['uuid_factura'] ?? null) !== ($latest['UUID_FACTURA'] ?? null)
            || ($order === '1'
                ? ($latest['HASH_FACT_ANT'] ?? null) !== null
                : $this->digest($latest['HASH_FACT_ANT'] ?? null) === null)
            || ($latest['HASH_FACT'] ?? null) !== $hash || !$this->validDigest($latest, $payload)) {
            $issues[] = 'CHAIN_HEAD_MISMATCH';
        }
        return $result;
    }

    private function validDigest(array $row, ?array $payload): bool
    {
        $hash = $this->digest($row['HASH_FACT'] ?? null);
        $previous = $row['HASH_FACT_ANT'] ?? null;
        return $payload !== null && $hash !== null
            && ($previous === null || $this->digest($previous) !== null)
            && hash_equals($hash, (new HashCalculator())->calculate($payload, $previous));
    }

    private function invoice(array $invoice): array
    {
        return [
            'UUID_FACTURA' => $this->uuid($invoice['UUID_FACTURA'] ?? null),
            'NUM_VISIBLE' => $this->shortText($invoice['NUM_VISIBLE'] ?? null, 120),
            'ESTAT_FACTURA' => $this->code($invoice['ESTAT_FACTURA'] ?? null, 40),
            'ESTAT_COBRAMENT' => $this->code($invoice['ESTAT_COBRAMENT'] ?? null, 40),
            'ESTAT_AEAT' => $this->aeatState($invoice['ESTAT_AEAT'] ?? null),
        ];
    }

    private function decode(mixed $json): ?array
    {
        if (!is_string($json) || $json === '' || !str_starts_with(ltrim($json), '{')) {
            return null;
        }
        try {
            $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            // JSON permits a numeric exponent larger than a PHP float. Reject
            // INF before the legacy calculator could hash a failed encoding.
            json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
            return is_array($value) ? $value : null;
        } catch (\JsonException) {
            return null;
        }
    }

    private function decimal(mixed $value, bool $zero = false): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || preg_match($zero ? '/^(0|[1-9][0-9]*)$/D' : '/^[1-9][0-9]*$/D', $value) !== 1
            || strlen($value) > strlen(self::MAX_ID)
            || (strlen($value) === strlen(self::MAX_ID) && strcmp($value, self::MAX_ID) > 0)) {
            return null;
        }
        return $value;
    }

    private function subtractOne(string $value): string
    {
        for ($i = strlen($value) - 1; $i >= 0; $i--) {
            if ($value[$i] !== '0') {
                $value[$i] = (string) ((int) $value[$i] - 1);
                break;
            }
            $value[$i] = '9';
        }
        return ltrim($value, '0') ?: '0';
    }

    private function compareDecimal(?string $a, ?string $b): int
    {
        if ($a === null || $b === null) {
            return $a === $b ? 0 : ($a === null ? 1 : -1);
        }
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    private function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/Di', $value) === 1 ? $value : null;
    }

    private function digest(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/Di', $value) === 1 ? $value : null;
    }

    private function enum(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private function aeatState(mixed $value): ?string
    {
        return $this->enum($value, ['PENDING', 'SENT', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS',
            'REJECTED', 'ERROR', 'NO_VERIFACTU', 'HISTORICAL', 'REVIEW', 'UNCERTAIN']);
    }

    private function code(mixed $value, int $limit): ?string
    {
        return is_string($value) && strlen($value) <= $limit
            && preg_match('/^[A-Za-z0-9_.:-]+$/D', $value) === 1 ? $value : null;
    }

    private function shortText(mixed $value, int $limit): ?string
    {
        return is_string($value) && $value !== '' && strlen($value) <= $limit
            && preg_match('/^[^\x00-\x1f\x7f]+$/uD', $value) === 1 ? $value : null;
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})?$/D', $value) === 1
            ? $value : null;
    }
}
