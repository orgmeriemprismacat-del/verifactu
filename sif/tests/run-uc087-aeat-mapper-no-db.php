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
$baseline = $snapshot;
$standard = $mapper->map($snapshot);
$recipient = $standard['aeat_fields']['Destinatarios']['IDDestinatario'][0];
uc087MapPass('ES NIF unchanged', $recipient === ['NombreRazon' => 'Client Exemple', 'NIF' => '12345678Z']);
uc087MapPass('monetary precision preserved', $standard['aeat_fields']['ImporteTotal'] === '120.00');

// Rejected Spanish NIF is never edited in place. New UC076 correction must
// preserve the invoice identity and pass the bundled official AEAT XSD.
$original07 = (new RecordFactory())->freeze('RegistroAlta', $standard['aeat_header'],
    $standard['aeat_fields'], null, new DateTimeImmutable('2026-10-04T18:00:00+02:00'));
$original07Copy = $original07;
$corrected07Fields = $standard['aeat_fields'];
$corrected07Fields['Destinatarios']['IDDestinatario'][0] = [
    'NombreRazon' => 'Client Exemple',
    ...\\Prisma\\Sif\\Service\\FiscalRecipientIdentificationBoundary::toAeatNonCensado07Identifier('12345678Z'),
];
$corrected07Record = (new RecordFactory())->correct($original07, $corrected07Fields, $original07,
    'SIN_REGISTRO_PREVIO', new DateTimeImmutable('2026-10-05T10:00:00+02:00'));
$corrected07Xml = (new XmlCodec())->request($corrected07Record);
uc087MapPass('ES 07 correction is official XSD-valid without mutating original',
    $original07 === $original07Copy
    && ($corrected07Record['record']['IDFactura'] ?? null) === ($original07['record']['IDFactura'] ?? null)
    && str_contains($corrected07Xml, '<sf:CodigoPais>ES</sf:CodigoPais>')
    && str_contains($corrected07Xml, '<sf:IDType>07</sf:IDType>')
    && str_contains($corrected07Xml, '<sf:ID>12345678Z</sf:ID>')
    && str_contains($corrected07Xml, '<sf:Subsanacion>S</sf:Subsanacion>'));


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

// All supported IDOtro representations must survive the real XML/XSD codec.
// These synthetic examples prove representation only, never fiscal eligibility.
foreach (['02', '03', '04', '05', '06'] as $idType) {
    $candidate = $baseline;
    $candidate['invoice']['billing'] = ['name' => 'Synthetic foreign recipient',
        'nif' => 'éA&123/7', 'country' => 'DE', 'id_type' => $idType, 'id_country' => 'FR'];
    $mapped = $mapper->map($candidate);
    $id = $mapped['aeat_fields']['Destinatarios']['IDDestinatario'][0];
    uc087MapPass('type ' . $idType . ' has only IDOtro and preserves document',
        !isset($id['NIF']) && $id['IDOtro'] === [
            'CodigoPais' => 'FR', 'IDType' => $idType, 'ID' => 'éA&123/7']);
    $record = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'],
        $mapped['aeat_fields'], null, new DateTimeImmutable('2026-10-04T18:00:00+02:00'));
    $codec = new XmlCodec();
    $document = $codec->parse($codec->request($record));
    uc087MapPass('type ' . $idType . ' official XSD and UTF-8 roundtrip',
        $document->getElementsByTagNameNS(XmlCodec::BASE . 'SuministroInformacion.xsd', 'ID')
            ->item(0)?->textContent === 'éA&123/7');
}

$simplified = $baseline;
$simplified['invoice']['type'] = 'F2';
$simplified['invoice']['billing']['country'] = 'FR';
$mapped = $mapper->map($simplified);
uc087MapPass('F2 keeps prior recipient policy without new classification',
    !isset($mapped['aeat_fields']['Destinatarios']));
$record = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'],
    $mapped['aeat_fields'], null, new DateTimeImmutable('2026-10-04T18:00:00+02:00'));
uc087MapPass('F2 official XSD still validates',
    str_contains((new XmlCodec())->request($record), '<sf:TipoFactura>F2</sf:TipoFactura>'));
$simplified['invoice']['billing']['nif'] = 'INVALID';
uc087MapReject('F2 retains original NIF shape check', static fn() => $mapper->map($simplified));

foreach (["AA\u{FFFE}BB", "AA\u{FFFF}BB", "AA\xC3\x28BB"] as $index => $invalid) {
    $candidate = $baseline;
    $candidate['invoice']['billing'] = ['name' => 'Synthetic recipient', 'nif' => $invalid,
        'country' => 'FR', 'id_type' => '03', 'id_country' => 'FR'];
    uc087MapReject('XML-invalid document rejected before codec ' . $index,
        static fn() => $mapper->map($candidate));
}

foreach (['R1', 'R3', 'R4'] as $type) {
    foreach (['I', 'S'] as $mode) {
        $candidate = $baseline;
        $candidate['invoice']['type'] = $type;
        $candidate['invoice']['number'] = 'R2026/000001';
        $candidate['invoice']['billing'] = ['name' => 'Synthetic recipient', 'nif' => 'pA-1234/7',
            'country' => 'FR', 'id_type' => '03', 'id_country' => 'FR'];
        $candidate['invoice']['rectification'] = ['mode' => $mode,
            'invoices' => [['issuer_nif' => 'G00000000', 'number' => 'A2026/000001',
                'issue_date' => '2026-10-03']]];
        if ($mode === 'S') {
            $candidate['invoice']['rectification']['original_amounts'] = [
                'taxable_base' => '120.00', 'iva_import' => '0.00'];
        }
        $mapped = $mapper->map($candidate);
        $record = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'],
            $mapped['aeat_fields'], null, new DateTimeImmutable('2026-10-04T18:00:00+02:00'));
        $xml = (new XmlCodec())->request($record);
        uc087MapPass($type . '/' . $mode . ' classified snapshot produces XSD-valid XML',
            str_contains($xml, '<sf:TipoRectificativa>' . $mode . '</sf:TipoRectificativa>')
            && str_contains($xml, '<sf:ID>pA-1234/7</sf:ID>'));
    }
}

echo "UC087 AEAT mapper no-DB: {$passes} PASS\n";
