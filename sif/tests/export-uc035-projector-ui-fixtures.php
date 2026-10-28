<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\RecordHash;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\FiscalAuditReadProjector;

/**
 * Export six synthetic DTOs through the real FiscalAuditReadProjector.
 * Fixture builders adapted from run-uc035-projector-no-db.php; no production
 * snapshot, database, HTTP, AEAT transport or credentials are loaded.
 *
 * php sif/tests/export-uc035-projector-ui-fixtures.php > /tmp/uc035-ui.json
 * node intranet/tests/run-uc035-browser-contract-no-db.cjs /tmp/uc035-ui.json
 */
const UC035_A = '11111111-1111-4111-8111-111111111111';
const UC035_B = '22222222-2222-4222-8222-222222222222';

function uc035Json(array $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
}

function uc035Payload(array $row): array
{
    return json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
}

function uc035Record(string $id, string $order, string $uuid, string $number, string $kind,
    ?array $previous, bool $aeat = true): array
{
    $payload = [
        'uuid_factura' => $uuid, 'num_visible' => $number, 'fiscal_order' => $order,
        'billing' => ['name' => 'PRIVATE_PERSON', 'nif' => 'PRIVATE_NIF', 'email' => 'private@example.test'],
        'lines' => [['description' => 'PRIVATE_GROUP_PARTICIPANT']],
        'secret' => 'PRIVATE_TOKEN',
    ];
    if ($kind !== 'ALTA') {
        $payload['record_type'] = $kind;
    }
    $previousPayload = $previous === null ? null : uc035Payload($previous);
    if ($aeat) {
        $type = $kind === 'ANULACIO' ? 'RegistroAnulacion' : 'RegistroAlta';
        $suffix = $kind === 'ANULACIO' ? 'Anulada' : '';
        $fiscal = [
            'IDFactura' => [
                'IDEmisorFactura' . $suffix => 'A12345678',
                'NumSerieFactura' . $suffix => $number,
                'FechaExpedicionFactura' . $suffix => '28-10-2026',
            ],
            'TipoFactura' => 'F1', 'CuotaTotal' => '0.00', 'ImporteTotal' => '50.00',
            'DescripcionOperacion' => 'PRIVATE_FISCAL_DESCRIPTION',
            'Encadenamiento' => $previous === null ? ['PrimerRegistro' => 'S'] : [
                'RegistroAnterior' => (new RecordFactory())->identity($previousPayload['aeat'])
                    + ['Huella' => $previousPayload['aeat']['record']['Huella']],
            ],
            'FechaHoraHusoGenRegistro' => '2026-10-28T10:00:00+01:00',
            'TipoHuella' => '01',
        ];
        if ($kind === 'SUBSANACIO') {
            $fiscal['Subsanacion'] = 'S';
        }
        $fiscal['Huella'] = (new RecordHash())->calculate($type, $fiscal);
        $payload['aeat'] = ['type' => $type, 'header' => ['ObligadoEmision' => ['NIF' => 'A12345678']], 'record' => $fiscal];
    }
    $previousHash = $previous['HASH_FACT'] ?? null;
    return [
        'ID' => $id, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => $order,
        'TIPUS_REGISTRE' => $kind, 'HASH_FACT' => (new HashCalculator())->calculate($payload, $previousHash),
        'HASH_FACT_ANT' => $previousHash, 'PAYLOAD_JSON' => uc035Json($payload),
        'AEAT_RESPONSE_JSON' => null, 'ESTAT_AEAT' => 'PENDING',
        'DATE_CREATED' => '2026-10-28 10:00:00.000001', 'DATE_SENT' => null,
        'PREVIOUS_FISCAL_ORDER' => $previous['FISCAL_ORDER'] ?? null,
        'PREVIOUS_RECORD_HASH' => $previousHash,
        'PREVIOUS_RECORD_PREVIOUS_HASH' => $previous['HASH_FACT_ANT'] ?? null,
        'PREVIOUS_PAYLOAD_JSON' => $previous['PAYLOAD_JSON'] ?? null,
    ];
}

function uc035Queue(array $record, string $id, string $status = 'PENDING'): array
{
    return [
        'ID' => $id, 'UUID_FACTURA' => $record['UUID_FACTURA'],
        'PAYLOAD_JSON' => $record['PAYLOAD_JSON'], 'STATUS' => $status, 'ATTEMPTS' => '0',
        'NEXT_RETRY_AT' => null, 'SENT_AT' => null, 'AEAT_ERROR_CODE' => null,
        'LAST_ERROR' => 'PRIVATE_RAW_ERROR', 'XML' => '<PRIVATE_XML/>',
    ];
}

function uc035Attempt(array $record, string $queueId, string $uuid, string $number = '1'): array
{
    return [
        'UUID_ATTEMPT' => $uuid, 'FACTURA_REGISTRE_ID' => $record['ID'], 'FISCAL_QUEUE_ID' => $queueId,
        'ATTEMPT_NO' => $number, 'ENVIRONMENT' => 'preproduction', 'ENDPOINT_CODE' => 'AEAT_WORKER',
        'STATUS' => 'UNCERTAIN', 'RESPONSE_CODE' => null, 'RESPONSE_CSV' => null,
        'ERROR_CODE' => null, 'STARTED_AT' => '2026-10-28 10:00:01', 'FINISHED_AT' => null,
        'ERROR_DETAIL' => 'PRIVATE_ERROR_DETAIL', 'EVIDENCE_ID' => 'PRIVATE_EVIDENCE_PATH',
    ];
}

function uc035Fixture(bool $aeat = true): array
{
    $a1 = uc035Record('1', '1', UC035_A, 'A2026/000001', 'ALTA', null, $aeat);
    $b2 = uc035Record('2', '2', UC035_B, 'A2026/000002', 'ALTA', $a1, $aeat);
    $a3 = uc035Record('3', '3', UC035_A, 'A2026/000001', 'ANULACIO', $b2, $aeat);
    $a4 = uc035Record('4', '4', UC035_A, 'A2026/000001', 'SUBSANACIO', $a3, $aeat);
    return [
        'invoice' => [
            'UUID_FACTURA' => UC035_A, 'NUM_VISIBLE' => 'A2026/000001', 'ESTAT_FACTURA' => 'CANCELLED',
            'ESTAT_COBRAMENT' => 'PENDING', 'ESTAT_AEAT' => 'PENDING', 'BILLING_NAME' => 'PRIVATE_INVOICE_PERSON',
        ],
        'records' => [$a1, $a3, $a4],
        'queues' => [uc035Queue($a1, '11'), uc035Queue($a3, '13'), uc035Queue($a4, '14')],
        'attempts' => [uc035Attempt($a3, '13', '33333333-3333-4333-8333-333333333333')],
        'chain_head' => ['LAST_FISCAL_ORDER' => '4', 'LAST_HASH' => $a4['HASH_FACT']],
        'latest_record' => $a4,
    ];
}

$projector = new FiscalAuditReadProjector();
$sources = [uc035Fixture(), uc035Fixture(false)];
$bad = uc035Fixture(); $bad['records'][0]['ID'] = 'broken'; $sources[] = $bad;
$bad = uc035Fixture(); $bad['records'][1]['ID'] = $bad['records'][0]['ID']; $sources[] = $bad;
$bad = uc035Fixture(); $bad['records'][0]['FISCAL_ORDER'] = '1e0'; $sources[] = $bad;
$historical = uc035Fixture(); $historical['invoice']['ESTAT_FACTURA'] = 'HISTORICAL';
$historical['invoice']['ESTAT_AEAT'] = 'NO_VERIFACTU';
foreach (['records','queues','attempts'] as $key) $historical[$key] = [];
$historical['chain_head'] = null; $historical['latest_record'] = null; $sources[] = $historical;
$output = [];
foreach ($sources as $source) {
 $data = $projector->project($source);
 $data['queried_at'] = '2026-10-28T12:00:00+01:00';
 $data['audit_event_uuid'] = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
 $output[] = $data;
}
echo json_encode($output, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
