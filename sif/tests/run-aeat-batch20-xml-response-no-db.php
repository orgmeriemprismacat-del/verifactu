<?php

declare(strict_types=1);

/**
 * Official bundled XSD + real XmlCodec/RecordFactory, no network or database.
 * Requires PHP DOM, libxml and XSD extension in the native test environment.
 */
if (!extension_loaded('dom') || !extension_loaded('libxml')) {
    throw new RuntimeException('AEAT batch XSD tests require PHP DOM/libxml.');
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\{BatchXmlCodec,BatchResponseParser,RecordFactory,FiscalMapper,XmlCodec};

$passed = 0;
$ok = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$refuse = static function (callable $task, string $label) use ($ok): void {
    try { $task(); } catch (RuntimeException) { $ok(true, $label); return; }
    throw new RuntimeException('Unsafe AEAT batch response accepted: ' . $label);
};
$baseline = [
    'version' => 1,
    'invoice' => [
        'number' => 'A2026/001', 'type' => 'F1',
        'issued_at' => '2026-11-17T12:00:00+01:00',
        'operation_date' => '2026-11-17',
        'description' => 'Synthetic training course',
        'billing' => ['name' => 'Example Student', 'nif' => '12345678Z', 'country' => 'ES'],
        'totals' => ['import_base' => '100.00', 'taxable_base' => '100.00',
            'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
            'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '100.00'],
        'lines' => [['concept' => 'Synthetic course', 'base' => '100.00',
            'taxable_base' => '100.00', 'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1', 'iva_pct' => '0.00',
            'iva_import' => '0.00', 'total' => '100.00']],
        'rectification' => null, 'source_channel' => 'INTRANET', 'source_type' => 'CURS',
    ],
    'issuer' => ['name' => 'Prisma Test', 'nif' => 'G00000000'],
    'system' => ['producer_name' => 'Prisma Test', 'producer_nif' => 'G00000000',
        'name' => 'SIF PrisMa TEST', 'id' => 'PM', 'version' => 'test',
        'installation_id' => 'LOCAL-TEST'],
];
$items = [];
$previous = null;
for ($i = 1; $i <= 20; ++$i) {
    $candidate = $baseline;
    $candidate['invoice']['number'] = 'A2026/' . str_pad((string) $i, 6, '0', STR_PAD_LEFT);
    $mapped = (new FiscalMapper())->map($candidate);
    $frozen = (new RecordFactory())->freeze(
        'RegistroAlta',
        $mapped['aeat_header'],
        $mapped['aeat_fields'],
        $previous,
        new DateTimeImmutable('2026-11-17T12:00:00+01:00')
    );
    $items[] = ['fiscal_order' => $i, 'aeat' => $frozen];
    $previous = $frozen;
}
$xml = (new BatchXmlCodec())->request($items);
$doc = (new XmlCodec())->parse($xml);
$xp = new DOMXPath($doc);
$xp->registerNamespace('soap', XmlCodec::SOAP);
$xp->registerNamespace('sum', XmlCodec::BASE . 'SuministroLR.xsd');
$entries = $xp->query('/soap:Envelope/soap:Body/sum:RegFactuSistemaFacturacion/sum:RegistroFactura');
$ok($entries !== false && $entries->length === 20, 'one SOAP envelope contains 20 records');
$ok(substr_count($xml, '<sum:RegistroFactura>') === 20, 'twenty individually frozen hash records');
$ok(substr_count($xml, '<soap:Envelope') === 1, 'not twenty SOAP requests');

$escaped = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$response = static function (array $sequence) use ($items, $escaped): string {
    $out = '<soap:Envelope xmlns:soap="' . XmlCodec::SOAP . '"'
        . '><soap:Body><r:RespuestaRegFactuSistemaFacturacion'
        . ' xmlns:r="' . XmlCodec::BASE . 'RespuestaSuministro.xsd"'
        . ' xmlns:sf="' . XmlCodec::BASE . 'SuministroInformacion.xsd">'
        . '<r:CSV>TESTCSV</r:CSV>'
        . '<r:Cabecera><sf:ObligadoEmision><sf:NombreRazon>Prisma Test</sf:NombreRazon>'
        . '<sf:NIF>G00000000</sf:NIF></sf:ObligadoEmision></r:Cabecera>'
        . '<r:TiempoEsperaEnvio>90</r:TiempoEsperaEnvio>'
        . '<r:EstadoEnvio>ParcialmenteCorrecto</r:EstadoEnvio>';
    foreach ($sequence as $index) {
        $invoice = $items[$index]['aeat']['record']['IDFactura'];
        $state = $index === 8 ? 'Incorrecto' : 'Correcto';
        $out .= '<r:RespuestaLinea><r:IDFactura>'
            . '<sf:IDEmisorFactura>' . $escaped($invoice['IDEmisorFactura']) . '</sf:IDEmisorFactura>'
            . '<sf:NumSerieFactura>' . $escaped($invoice['NumSerieFactura']) . '</sf:NumSerieFactura>'
            . '<sf:FechaExpedicionFactura>' . $escaped($invoice['FechaExpedicionFactura']) . '</sf:FechaExpedicionFactura>'
            . '</r:IDFactura><r:Operacion><sf:TipoOperacion>Alta</sf:TipoOperacion>'
            . '</r:Operacion><r:EstadoRegistro>' . $state . '</r:EstadoRegistro>';
        if ($index === 8) {
            $out .= '<r:CodigoErrorRegistro>1239</r:CodigoErrorRegistro>'
                . '<r:DescripcionErrorRegistro>Synthetic rejection</r:DescripcionErrorRegistro>';
        }
        $out .= '</r:RespuestaLinea>';
    }
    return $out . '</r:RespuestaRegFactuSistemaFacturacion></soap:Body></soap:Envelope>';
};
$raw = $response(array_reverse(range(0, 19)));
$result = (new BatchResponseParser())->parse($raw, $items);
$ok(count($result['lines']) === 20, 'twenty separate XSD-validated responses');
$ok($result['flow_wait_seconds'] === 90, 'flow clock remains global to SOAP message');
$ok($result['lines'][0]['fiscal_order'] === 1
    && $result['lines'][19]['fiscal_order'] === 20,
    'response order cannot alter frozen fiscal order');
$ok($result['lines'][8]['status'] === 'REJECTED'
    && $result['lines'][8]['response']['error_code'] === '1239',
    'one rejection belongs exclusively to its own record');
$ok($result['lines'][7]['status'] === 'ACCEPTED'
    && $result['lines'][9]['status'] === 'ACCEPTED',
    'adjacent records remain accepted after another rejection');
$ok($result['lines'][8]['response']['requires_review'] === true,
    'rejecting line requires review');
$ok($result['lines'][0]['response']['requires_review'] === false,
    'accepted line does not inherit rejection state');
$refuse(static fn () => (new BatchResponseParser())->parse(
    $response([0, 0, ...range(2, 19)]), $items
), 'duplicate response line');
$refuse(static fn () => (new BatchResponseParser())->parse(
    $response(range(0, 18)), $items
), 'missing line response');
$refuse(static fn () => (new BatchResponseParser())->parse(
    $response([0, ...range(0, 19)]), $items
), 'additional response line');
$refuse(static fn () => (new BatchResponseParser())->parse(
    str_replace('G00000000</sf:NIF>', 'B99999999</sf:NIF>', $raw), $items
), 'response issuer mismatch');
echo "AEAT batch20 XSD and per-line response: {$passed} PASS / 0 FAIL (offline)\n";
