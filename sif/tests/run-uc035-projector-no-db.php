<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\RecordHash;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\FiscalAuditReadProjector;

/** Synthetic evidence only; no database, HTTP, AEAT transport or credentials. */
const UC035_A = '11111111-1111-4111-8111-111111111111';
const UC035_B = '22222222-2222-4222-8222-222222222222';

function uc035Same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function uc035Has(string $code, array $codes): void
{
    if (!in_array($code, $codes, true)) {
        throw new RuntimeException('Missing fixed evidence code ' . $code);
    }
}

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

function uc035Rehash(array &$row, array $payload): void
{
    $row['PAYLOAD_JSON'] = uc035Json($payload);
    $row['HASH_FACT'] = (new HashCalculator())->calculate($payload, $row['HASH_FACT_ANT']);
}

$projector = new FiscalAuditReadProjector();
$tests = [];
$tests['all records survive another invoice between their global fiscal orders'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $out = $projector->project($source);
    uc035Same('uc035.v1', $out['contract_version']);
    uc035Same('PASS', $out['chain']['status']);
    uc035Same(['1', '3', '4'], array_column($out['records'], 'FISCAL_ORDER'));
    uc035Same(['ALTA', 'ANULACIO', 'SUBSANACIO'], array_column($out['records'], 'TIPUS_REGISTRE'));
    foreach ($out['records'] as $record) {
        uc035Same(['PASS', 'PASS', 'PASS', 'PASS', 'PASS'], array_slice(array_values($record['integrity']), 0, 5));
    }
    uc035Same('INVOICE_AND_GLOBAL_NEIGHBOURS', $out['chain']['scope']);
    uc035Same(false, $out['chain']['full_chain_verified']);
    uc035Same($source, uc035Fixture());
};
$tests['legacy JSON digest does not claim an AEAT huella'] = static function () use ($projector): void {
    $out = $projector->project(uc035Fixture(false));
    uc035Same('PASS', $out['chain']['status']);
    uc035Same('NOT_AVAILABLE', $out['records'][0]['integrity']['aeat_hash']);
    uc035Has('AEAT_HASH_NOT_AVAILABLE', $out['warnings']);
};
$tests['frozen payload corruption remains visible'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][1]);
    $payload['secret'] = 'CHANGED_PRIVATE_TOKEN';
    $source['records'][1]['PAYLOAD_JSON'] = uc035Json($payload);
    $out = $projector->project($source);
    uc035Same('FAIL', $out['chain']['status']);
    uc035Same('FAIL', $out['records'][1]['integrity']['payload_hash']);
    uc035Same([], $out['records'][1]['queues']);
};
$tests['the previous record is global rather than the previous row of this invoice'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][1]['PREVIOUS_FISCAL_ORDER'] = '1';
    $source['records'][1]['PREVIOUS_RECORD_HASH'] = $source['records'][0]['HASH_FACT'];
    $source['records'][1]['PREVIOUS_PAYLOAD_JSON'] = $source['records'][0]['PAYLOAD_JSON'];
    $out = $projector->project($source);
    uc035Same('FAIL', $out['records'][1]['integrity']['previous_link']);
    uc035Same('FAIL', $out['records'][1]['integrity']['aeat_previous_link']);
};
$tests['previous global payload is itself hashed before trusting its link'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $previous = json_decode($source['records'][1]['PREVIOUS_PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $previous['billing']['name'] = 'CHANGED';
    $source['records'][1]['PREVIOUS_PAYLOAD_JSON'] = uc035Json($previous);
    uc035Same('FAIL', $projector->project($source)['records'][1]['integrity']['previous_link']);
};
$tests['AEAT huella corruption is detected even when the local JSON digest was recomputed'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][0]);
    $payload['aeat']['record']['Huella'] = str_repeat('A', 64);
    uc035Rehash($source['records'][0], $payload);
    $record = $projector->project($source)['records'][0];
    uc035Same('PASS', $record['integrity']['payload_hash']);
    uc035Same('FAIL', $record['integrity']['aeat_hash']);
};
$tests['AEAT previous identity must match even if its huella string matches'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][1]);
    $payload['aeat']['record']['Encadenamiento']['RegistroAnterior']['NumSerieFactura'] = 'FOREIGN_INVOICE';
    uc035Rehash($source['records'][1], $payload);
    uc035Same('FAIL', $projector->project($source)['records'][1]['integrity']['aeat_previous_link']);
};
$tests['ANULACIO cannot be presented using an alta snapshot'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][1]);
    $payload['aeat']['type'] = 'RegistroAlta';
    uc035Rehash($source['records'][1], $payload);
    uc035Same('FAIL', $projector->project($source)['records'][1]['integrity']['aeat_hash']);
};
$tests['SUBSANACIO requires its frozen subsanation flag'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][2]);
    unset($payload['aeat']['record']['Subsanacion']);
    uc035Rehash($source['records'][2], $payload);
    uc035Same('FAIL', $projector->project($source)['records'][2]['integrity']['aeat_hash']);
};
$tests['first global record cannot claim a previous JSON digest'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][0]['HASH_FACT_ANT'] = str_repeat('a', 64);
    uc035Same('FAIL', $projector->project($source)['records'][0]['integrity']['previous_link']);
};
$tests['head must match the actual latest row and its frozen digest'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['chain_head']['LAST_HASH'] = str_repeat('0', 64);
    $out = $projector->project($source);
    uc035Same('FAIL', $out['chain']['status']);
    uc035Has('CHAIN_HEAD_MISMATCH', $out['chain']['issues']);
};
$tests['head cannot remain behind a displayed record'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['chain_head'] = ['LAST_FISCAL_ORDER' => '1', 'LAST_HASH' => $source['records'][0]['HASH_FACT']];
    $source['latest_record'] = $source['records'][0];
    uc035Has('CHAIN_HEAD_INVOICE_RECORD_MISMATCH', $projector->project($source)['chain']['issues']);
};
$tests['latest payload corruption is checked independently of selected invoice'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $next = uc035Record('5', '5', UC035_B, 'A2026/000002', 'SUBSANACIO', $source['latest_record']);
    $source['latest_record'] = $next;
    $source['chain_head'] = ['LAST_FISCAL_ORDER' => '5', 'LAST_HASH' => $next['HASH_FACT']];
    uc035Same('PASS', $projector->project($source)['chain']['status']);
    $source['latest_record']['PAYLOAD_JSON'] = '{}';
    uc035Same('FAIL', $projector->project($source)['chain']['status']);
};
$tests['malformed JSON produces a visible INVALID result without echoing bytes'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][0]['PAYLOAD_JSON'] = '{PRIVATE_INVALID';
    $source['records'][0]['AEAT_RESPONSE_JSON'] = '{PRIVATE_RESPONSE';
    $out = $projector->project($source);
    uc035Same('FAIL', $out['records'][0]['integrity']['payload_hash']);
    uc035Same('INVALID', $out['records'][0]['response']['status']);
    uc035Same(false, str_contains(uc035Json($out), 'PRIVATE_'));
};
$tests['non finite JSON numbers cannot masquerade as the digest of an empty encoding'] = static function () use ($projector): void {
    $source = uc035Fixture(false);
    $source['records'][0]['PAYLOAD_JSON'] = '{"uuid_factura":"' . UC035_A
        . '","num_visible":"A2026/000001","fiscal_order":1,"total":1e999}';
    $source['records'][0]['HASH_FACT'] = hash('sha256', '');
    uc035Same('FAIL', $projector->project($source)['records'][0]['integrity']['payload_hash']);
};
$tests['non initial predecessor cannot restart the JSON chain with a null previous hash'] = static function () use ($projector): void {
    $source = uc035Fixture(false);
    $previous = json_decode($source['records'][1]['PREVIOUS_PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $previousHash = (new HashCalculator())->calculate($previous, null);
    $source['records'][1]['PREVIOUS_RECORD_PREVIOUS_HASH'] = null;
    $source['records'][1]['PREVIOUS_RECORD_HASH'] = $previousHash;
    $source['records'][1]['HASH_FACT_ANT'] = $previousHash;
    uc035Rehash($source['records'][1], uc035Payload($source['records'][1]));
    uc035Same('FAIL', $projector->project($source)['records'][1]['integrity']['previous_link']);
};
$tests['all response outcomes remain separate from queue status'] = static function () use ($projector): void {
    foreach (['ACCEPTED' => 'Correcto', 'ACCEPTED_WITH_ERRORS' => 'AceptadoConErrores', 'REJECTED' => 'Incorrecto'] as $state => $line) {
        $source = uc035Fixture();
        $source['records'][0]['ESTAT_AEAT'] = $state;
        $source['records'][0]['AEAT_RESPONSE_JSON'] = uc035Json([
            'estado_registro' => $line, 'csv' => 'CSV123', 'error_code' => $state === 'ACCEPTED' ? '' : '3000',
            'error_message' => 'PRIVATE_RESPONSE_DETAIL',
        ]);
        $source['queues'][0]['STATUS'] = $state === 'REJECTED' ? 'DEAD_LETTER' : 'SENT';
        $out = $projector->project($source);
        uc035Same($state, $out['records'][0]['ESTAT_AEAT']);
        uc035Same('RECORDED', $out['records'][0]['response']['status']);
        uc035Same($source['queues'][0]['STATUS'], $out['records'][0]['queues'][0]['STATUS']);
        uc035Same(false, in_array('QUEUE_SENT_WITHOUT_ACCEPTED_AEAT_RESPONSE', $out['warnings'], true));
    }
};
$tests['historical SENT plus REJECTED never becomes ACCEPTED'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][0]['ESTAT_AEAT'] = 'REJECTED';
    $source['records'][0]['AEAT_RESPONSE_JSON'] = uc035Json(['estado_registro' => 'Incorrecto', 'error_code' => '3000']);
    $source['queues'][0]['STATUS'] = 'SENT';
    $out = $projector->project($source);
    uc035Same('REJECTED', $out['records'][0]['ESTAT_AEAT']);
    uc035Has('QUEUE_SENT_WITHOUT_ACCEPTED_AEAT_RESPONSE', $out['warnings']);
};
$tests['SENT with no response is explicitly uncertain'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['queues'][0]['STATUS'] = 'SENT';
    $out = $projector->project($source);
    uc035Same('ABSENT', $out['records'][0]['response']['status']);
    uc035Same('PENDING', $out['records'][0]['ESTAT_AEAT']);
    uc035Has('QUEUE_SENT_WITHOUT_ACCEPTED_AEAT_RESPONSE', $out['warnings']);
};
$tests['terminal summary with missing response does not fabricate evidence'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][0]['ESTAT_AEAT'] = 'ACCEPTED';
    uc035Has('TERMINAL_AEAT_WITHOUT_RESPONSE', $projector->project($source)['warnings']);
};
$tests['contradictory response and record state are reported'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][0]['ESTAT_AEAT'] = 'ACCEPTED';
    $source['records'][0]['AEAT_RESPONSE_JSON'] = uc035Json(['estado_registro' => 'Incorrecto']);
    uc035Has('AEAT_RESPONSE_STATUS_MISMATCH', $projector->project($source)['warnings']);
    $source['records'][0]['AEAT_RESPONSE_JSON'] = uc035Json(['estado_registro' => 'Correcto', 'status' => 'REJECTED']);
    uc035Same('INVALID', $projector->project($source)['records'][0]['response']['status']);
};
$tests['queue payload from another invoice is not attributed by fiscal order alone'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][0]);
    $payload['uuid_factura'] = UC035_B;
    $source['queues'][0]['PAYLOAD_JSON'] = uc035Json($payload);
    $out = $projector->project($source);
    uc035Same([], $out['records'][0]['queues']);
    uc035Has('QUEUE_BINDING_INVALID', $out['warnings']);
};
$tests['queue with changed payload cannot attach even with matching UUID and order'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][0]);
    $payload['billing']['name'] = 'CHANGED';
    $source['queues'][0]['PAYLOAD_JSON'] = uc035Json($payload);
    uc035Same([], $projector->project($source)['records'][0]['queues']);
};
$tests['JSON object key order does not break equivalent immutable binding'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $payload = uc035Payload($source['records'][0]);
    $source['queues'][0]['PAYLOAD_JSON'] = uc035Json(array_reverse($payload, true));
    uc035Same('11', $projector->project($source)['records'][0]['queues'][0]['ID']);
};
$tests['attempt must agree with both its record and its validated queue'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['attempts'][0]['FACTURA_REGISTRE_ID'] = '1';
    $out = $projector->project($source);
    uc035Same([], $out['records'][0]['attempts']);
    uc035Same([], $out['records'][1]['attempts']);
    uc035Has('ATTEMPT_BINDING_INVALID', $out['warnings']);
};
$tests['unmapped record and queue are never silently discarded as clean evidence'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['queues'][0]['PAYLOAD_JSON'] = '{"uuid_factura":"' . UC035_A . '","fiscal_order":"999"}';
    $source['attempts'][0]['FISCAL_QUEUE_ID'] = '999';
    $out = $projector->project($source);
    uc035Has('QUEUE_BINDING_INVALID', $out['warnings']);
    uc035Has('ATTEMPT_BINDING_INVALID', $out['warnings']);
};
$tests['duplicate record and queue identifiers cannot cause ambiguous attribution'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][] = $source['records'][0];
    $source['queues'][] = $source['queues'][0];
    $out = $projector->project($source);
    uc035Same('FAIL', $out['chain']['status']);
    uc035Has('DUPLICATE_RECORD_ID', $out['records'][0]['integrity']['issues']);
    uc035Has('DUPLICATE_FISCAL_ORDER', $out['records'][0]['integrity']['issues']);
    uc035Same([], $out['records'][0]['queues']);
};
$tests['group participants, XML, tokens and private response errors never leave the projector'] = static function () use ($projector): void {
    $out = $projector->project(uc035Fixture());
    $json = uc035Json($out);
    foreach (['PRIVATE_', 'private@example.test', 'PAYLOAD_JSON', 'AEAT_RESPONSE_JSON', 'ERROR_DETAIL', 'EVIDENCE_ID', 'UUID_FACTURA":"' . UC035_B] as $secret) {
        uc035Same(false, str_contains($json, $secret));
    }
    uc035Same(['UUID_FACTURA', 'NUM_VISIBLE', 'ESTAT_FACTURA', 'ESTAT_COBRAMENT', 'ESTAT_AEAT'], array_keys($out['invoice']));
};
$tests['unsafe text in codes is redacted rather than copied'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'][0]['AEAT_RESPONSE_JSON'] = uc035Json(['status' => 'ERROR', 'csv' => 'password=PRIVATE_TOKEN']);
    $source['queues'][0]['AEAT_ERROR_CODE'] = "PRIVATE_ERROR\ncredential";
    $source['attempts'][0]['ERROR_CODE'] = '<PRIVATE_XML/>';
    $out = $projector->project($source);
    uc035Same(null, $out['records'][0]['response']['csv']);
    uc035Same('INVALID', $out['records'][0]['response']['status']);
    uc035Same(false, str_contains(uc035Json($out), 'PRIVATE_'));
};
$tests['non fiscal and historical invoices without registers are not missing fiscal data'] = static function () use ($projector): void {
    foreach (['NO_VERIFACTU', 'HISTORICAL'] as $state) {
        $source = uc035Fixture();
        $source['invoice']['ESTAT_AEAT'] = $state;
        $source['records'] = $source['queues'] = $source['attempts'] = [];
        $source['chain_head'] = $source['latest_record'] = null;
        uc035Same('NOT_APPLICABLE', $projector->project($source)['chain']['status']);
    }
};
$tests['ordinary invoice with no registers is a visible failure'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'] = $source['queues'] = $source['attempts'] = [];
    $out = $projector->project($source);
    uc035Same('FAIL', $out['chain']['status']);
    uc035Has('FISCAL_RECORDS_MISSING', $out['chain']['issues']);
};
$tests['BIGINT orders and IDs remain exact decimal strings beyond JavaScript precision'] = static function () use ($projector): void {
    $source = uc035Fixture(false);
    $previous = uc035Record('9007199254740992', '9007199254740992', UC035_B, 'A2026/000002', 'ALTA', null, false);
    $previous['HASH_FACT_ANT'] = str_repeat('a', 64);
    uc035Rehash($previous, uc035Payload($previous));
    $record = uc035Record('9007199254740993', '9007199254740993', UC035_A, 'A2026/000001', 'SUBSANACIO', $previous, false);
    $source['records'] = [$record];
    $source['queues'] = [uc035Queue($record, '9223372036854775807')];
    $source['attempts'] = [uc035Attempt($record, '9223372036854775807', '33333333-3333-4333-8333-333333333333')];
    $source['chain_head'] = ['LAST_FISCAL_ORDER' => $record['FISCAL_ORDER'], 'LAST_HASH' => $record['HASH_FACT']];
    $source['latest_record'] = $record;
    $out = $projector->project($source);
    uc035Same('PASS', $out['chain']['status']);
    uc035Same('9007199254740993', $out['records'][0]['FISCAL_ORDER']);
    uc035Same('9007199254740993', $out['records'][0]['ID']);
    uc035Same('9223372036854775807', $out['records'][0]['queues'][0]['ID']);
};
$tests['float exponent leading zero and overflow identifiers are never truncated'] = static function () use ($projector): void {
    foreach ([1.0, '1e0', '1.0', '01', true, '9223372036854775808'] as $invalid) {
        $source = uc035Fixture();
        $source['records'][0]['FISCAL_ORDER'] = $invalid;
        $source['queues'][0]['ID'] = $invalid;
        $out = $projector->project($source);
        uc035Same('FAIL', $out['chain']['status']);
        uc035Same(null, $out['records'][count($out['records']) - 1]['FISCAL_ORDER']);
        uc035Has('QUEUE_BINDING_INVALID', $out['warnings']);
    }
};
$tests['query result order is normalised without numeric rounding'] = static function () use ($projector): void {
    $source = uc035Fixture();
    $source['records'] = array_reverse($source['records']);
    uc035Same(['1', '3', '4'], array_column($projector->project($source)['records'], 'FISCAL_ORDER'));
};
$tests['malformed collection shapes are rejected before projection'] = static function () use ($projector): void {
    foreach ([[], ['invoice' => null], array_replace(uc035Fixture(), ['records' => ['named' => []]])] as $source) {
        try {
            $projector->project($source);
            throw new RuntimeException('Invalid shape accepted.');
        } catch (InvalidArgumentException) {
        }
    }
};

$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        fwrite(STDOUT, 'PASS ' . $name . PHP_EOL);
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL);
    }
}
fwrite(STDOUT, sprintf("UC035 projector: %d PASS / %d FAIL\n", count($tests) - $failed, $failed));
exit($failed === 0 ? 0 : 1);
