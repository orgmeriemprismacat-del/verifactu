<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Exception\SifException;

$passes = 0;
function uc087MapPass(string $name, bool $condition): void
{
    global $passes;
    if (!$condition) throw new RuntimeException('UC087 mapper: ' . $name);
    ++$passes;
    echo "PASS UC087 mapper: {$name}\n";
}
function uc087MapReject(string $name, callable $call): void
{
    try { $call(); }
    catch (SifException $e) {
        uc087MapPass($name, $e->getCode() === 422);
        return;
    }
    throw new RuntimeException('Accepted unclassified ID: ' . $name);
}
$snapshot = [
    'version' => 1,
    'invoice' => [
        'number' => 'A2026/000001', 'type' => 'F1',
        'issued_at' => '2026-10-04T18:00:00+02:00',
        'operation_date' => '2026-10-04',
        'description' => 'Formacio PrisMa',
        'billing' => ['name' => 'Client Exemple', 'nif' => '12345678Z', 'country' => 'ES'],
        'totals' => ['import_base' => '120.00', 'taxable_base' => '120.00',
            'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
            'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '120.00'],
        'lines' => [[ 'concept' => 'Curs', 'base' => '120.00',
            'taxable_base' => '120.00', 'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1', 'iva_pct' => '0.00',
            'iva_import' => '0.00', 'total' => '120.00' ]],
        'rectification' => null, 'source_channel' => 'INTRANET', 'source_type' => 'CURS',
    ],
    'issuer' => ['name' => 'Associacio PrisMa', 'nif' => 'G00000000'],
    'system' => ['producer_name' => 'Associacio PrisMa', 'producer_nif' => 'G00000000',
        'name' => 'SIF PrisMa TEST', 'id' => 'PM', 'version' => 'test',
        'installation_id' => 'LOCAL-TEST'],
];
$mapper = new FiscalMapper();
$standard = $mapper->map($snapshot);
$recipient = $standard['aeat_fields']['Destinatarios']['IDDestinatario'][0];
uc087MapPass('ES NIF unchanged', $recipient === ['NombreRazon' => 'Client Exemple', 'NIF' => '12345678Z']);
uc087MapPass('monetary precision preserved', $standard['aeat_fields']['ImporteTotal'] === '120.00');

$snapshot['invoice']['billing'] = ['name' => 'Client amb NIF espanyol', 'nif' => '12345678Z',
    'country' => 'FR', 'id_type' => 'NIF'];
$abroad = $mapper->map($snapshot);
uc087MapPass('FR resident with Spanish NIF',
    ($abroad['aeat_fields']['Destinatarios']['IDDestinatario'][0]['NIF'] ?? null) === '12345678Z');

$snapshot['invoice']['billing'] = ['name' => 'Marie Dupont', 'nif' => 'pA-1234/7',
    'country' => 'FR', 'id_type' => '03', 'id_country' => 'FR'];
$foreign = $mapper->map($snapshot);
$other = $foreign['aeat_fields']['Destinatarios']['IDDestinatario'][0];
uc087MapPass('passport maps IDOtro, never NIF',
    !isset($other['NIF']) && ($other['IDOtro'] ?? null) === [
        'CodigoPais' => 'FR', 'IDType' => '03', 'ID' => 'pA-1234/7']);

$snapshot['invoice']['billing']['id_type'] = '02';
$snapshot['invoice']['billing']['id_country'] = 'DE';
$vat = $mapper->map($snapshot);
uc087MapPass('VAT country independent of residence',
    ($vat['aeat_fields']['Destinatarios']['IDDestinatario'][0]['IDOtro']['CodigoPais'] ?? null) === 'DE');

unset($snapshot['invoice']['billing']['id_type']);
uc087MapReject('foreign ID without type rejected', static fn() => $mapper->map($snapshot));

// Bundled official schema must validate the generated recipient field order and choice.
$record = (new RecordFactory())->freeze('RegistroAlta', $foreign['aeat_header'],
    $foreign['aeat_fields'], null, new DateTimeImmutable('2026-10-04T18:00:00+02:00'));
$xml = (new XmlCodec())->request($record);
uc087MapPass('official XSD validates recipient IDOtro',
    str_contains($xml, '<sf:IDType>03</sf:IDType>')
    && str_contains($xml, '<sf:CodigoPais>FR</sf:CodigoPais>')
    && str_contains($xml, '<sf:ID>pA-1234/7</sf:ID>'));

echo "UC087 AEAT mapper no-DB: {$passes} PASS\n";
