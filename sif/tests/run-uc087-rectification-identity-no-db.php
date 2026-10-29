<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;

$passes = 0;
function uc087RectCheck(bool $condition, string $label): void {
    global $passes;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passes;
}
function uc087RectReject(callable $call, int $code = 422): void {
    try { $call(); } catch (SifException $error) {
        uc087RectCheck($error->getCode() === $code, 'invalid original identification rejected'); return;
    }
    throw new RuntimeException('Ambiguous original recipient accepted');
}
$previousFlag = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
try {
$invoice = ['ID' => 1, 'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
    'NUM_VISIBLE' => 'A2026/000001', 'DATA_EMISSIO' => '2026-10-04',
    'IMPORT_BASE' => '120.00', 'BASE_IMPOSABLE' => '120.00', 'IVA_IMPORT' => '0.00',
    'IVA_PCT' => '0.00', 'IVA_REGIM' => 'EXEMPT', 'TOTAL' => '120.00',
    'BILLING_NOM_RAO' => 'Synthetic recipient', 'BILLING_NIF_CIF' => '12345678Z',
    'BILLING_PAIS' => 'FR', 'BILLING_ADRECA' => 'Synthetic address', 'BILLING_CP' => '75001',
    'BILLING_POBLACIO' => 'Paris', 'BILLING_PROVINCIA' => 'Paris'];
$original = ['type' => 'RegistroAlta', 'record' => [
    'IDFactura' => ['IDEmisorFactura' => 'G00000000', 'NumSerieFactura' => 'A2026/000001',
        'FechaExpedicionFactura' => '04-10-2026'],
    'TipoFactura' => 'F1', 'ImporteTotal' => '120.00', 'CuotaTotal' => '0.00',
    'Desglose' => ['DetalleDesglose' => [['Impuesto' => '01', 'ClaveRegimen' => '01',
        'OperacionExenta' => 'E1', 'BaseImponibleOimporteNoSujeto' => '120.00']]],
    'Destinatarios' => ['IDDestinatario' => [['NombreRazon' => 'Synthetic recipient', 'NIF' => '12345678Z']]],
]];
$input = ['mode' => 'DIFERENCIES', 'reason' => 'ERROR', 'amount' => '-20.00',
    'type' => 'R1', 'reference' => 'UC087-SYNTHETIC', 'fiscal' => [
        'import_base' => '-20.00', 'discount' => '0.00', 'taxable_base' => '-20.00',
        'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1', 'iva_pct' => '0.00',
        'iva_import' => '0.00', 'total' => '-20.00']];
$builder = new ManualRectificationPayloadBuilder();
$payload = $builder->forOriginalInvoice($invoice, $input, $original);
uc087RectCheck(($payload['billing']['id_type'] ?? null) === 'NIF'
    && $payload['billing']['country'] === 'FR', 'public builder preserves NIF classified abroad');
$legacy = $builder->forOriginalInvoice($invoice, $input);
uc087RectCheck(!isset($legacy['billing']['id_type']), 'legacy absence does not invent classification');

$foreignInvoice = $invoice; $foreignInvoice['BILLING_NIF_CIF'] = 'pA-1234/7';
$foreign = $original;
$foreign['record']['Destinatarios']['IDDestinatario'][0] = ['NombreRazon' => 'Synthetic recipient',
    'IDOtro' => ['CodigoPais' => 'DE', 'IDType' => '03', 'ID' => 'pA-1234/7']];
uc087RectReject(static fn() => $builder->forOriginalInvoice($foreignInvoice, $input, $foreign), 409);
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1'); // Synthetic builder test only, no persistence.
$payload = $builder->forOriginalInvoice($foreignInvoice, $input, $foreign);
uc087RectCheck($payload['billing']['nif'] === 'pA-1234/7'
    && $payload['billing']['id_type'] === '03' && $payload['billing']['id_country'] === 'DE'
    && $payload['billing']['country'] === 'FR', 'public builder preserves original document country independently');

$correction = $input; $correction['mode'] = 'SUBSTITUCIO';
$correction['billing'] = ['nif' => '12345678Z', 'id_type' => 'NIF'];
$payload = $builder->forOriginalInvoice($foreignInvoice, $correction, $foreign);
uc087RectCheck($payload['billing']['id_type'] === 'NIF' && !isset($payload['billing']['id_country']),
    'explicit substitution does not retain foreign document country on NIF');
$correction['billing'] = ['nif' => 'aB-9876', 'id_type' => '04', 'id_country' => 'PT'];
$payload = $builder->forOriginalInvoice($foreignInvoice, $correction, $foreign);
uc087RectCheck($payload['billing']['nif'] === 'aB-9876' && $payload['billing']['id_country'] === 'PT',
    'explicit substitution preserves new declared document');
// Identifiers consisting solely of Unicode separators cannot be reused
// from an original AEAT record nor inserted via an explicit substitution.
foreach ([
    'NBSP' => "\u{00A0}",
    'EM SPACE' => "\u{2003}",
    'NARROW NBSP' => "\u{202F}",
    'mixed whites' => " \u{00A0}\u{2003} ",
] as $label => $blank) {
    $invisibleInput = $correction;
    $invisibleInput['billing'] = ['nif' => $blank,
        'id_type' => '03', 'id_country' => 'DE'];
    uc087RectReject(static fn() => $builder->forOriginalInvoice(
        $foreignInvoice, $invisibleInput, $foreign), 422);
    $invisibleOriginal = $foreign;
    $invisibleOriginal['record']['Destinatarios']['IDDestinatario'][0]['IDOtro']['ID'] = $blank;
    $invisibleInvoice = $foreignInvoice;
    $invisibleInvoice['BILLING_NIF_CIF'] = $blank;
    uc087RectReject(static fn() => $builder->forOriginalInvoice(
        $invisibleInvoice, $input, $invisibleOriginal), 422);
}
// Identifiers containing invisible format controls must not flow from the
// immutable original or from a corrected substitution, even with gate ON.
foreach ([
    'ZWSP' => "\u{200B}",
    'BOM' => "\u{FEFF}",
    'RLO' => "\u{202E}",
    'WORD JOINER' => "\u{2060}",
    'embedded bidi' => "a\u{202E}b-123",
] as $label => $spoofedDocument) {
    $spoofedCorrection = $correction;
    $spoofedCorrection['billing'] = ['nif' => $spoofedDocument,
        'id_type' => '03', 'id_country' => 'DE'];
    uc087RectReject(static fn() => $builder->forOriginalInvoice(
        $foreignInvoice, $spoofedCorrection, $foreign), 422);
    $spoofedOriginal = $foreign;
    $spoofedOriginal['record']['Destinatarios']['IDDestinatario'][0]['IDOtro']['ID'] = $spoofedDocument;
    $spoofedInvoice = $foreignInvoice;
    $spoofedInvoice['BILLING_NIF_CIF'] = $spoofedDocument;
    uc087RectReject(static fn() => $builder->forOriginalInvoice(
        $spoofedInvoice, $input, $spoofedOriginal), 422);
}
$bad = $original; $bad['record']['Destinatarios']['IDDestinatario'][] = $bad['record']['Destinatarios']['IDDestinatario'][0];
uc087RectReject(static fn() => $builder->forOriginalInvoice($invoice, $input, $bad));
$bad = $foreign; $bad['record']['Destinatarios']['IDDestinatario'][0]['NIF'] = '12345678Z';
uc087RectReject(static fn() => $builder->forOriginalInvoice($foreignInvoice, $input, $bad));
$bad = $foreign; $bad['record']['Destinatarios']['IDDestinatario'][0]['IDOtro']['ID'] = 'DIFFERENT';
uc087RectReject(static fn() => $builder->forOriginalInvoice($foreignInvoice, $input, $bad));
$bad = $original; $bad['record']['IDFactura']['NumSerieFactura'] = 'A2026/OTHER';
uc087RectReject(static fn() => $builder->forOriginalInvoice($invoice, $input, $bad));
$badInput = $input; $badInput['billing'] = ['id_type' => '03'];
uc087RectReject(static fn() => $builder->forOriginalInvoice($invoice, $badInput, $original));
uc087RectCheck($invoice['BILLING_NIF_CIF'] === '12345678Z'
    && $original['record']['Destinatarios']['IDDestinatario'][0]['NIF'] === '12345678Z',
    'original arrays remain unchanged');
echo "UC087 rectification identity: {$passes} PASS\n";
} finally {
    putenv($previousFlag === false ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previousFlag);
}
