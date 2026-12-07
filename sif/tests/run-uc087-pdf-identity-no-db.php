<?php

declare(strict_types=1);

// UC-087 / UC-078: exact renderer method under reflection with real
// SifException; no PDO, QR engine, PDF output, filesystem or HTTP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;

$renderer = (new ReflectionClass(VerifactuFiscalPdfRenderer::class))->newInstanceWithoutConstructor();
$identity = new ReflectionMethod(VerifactuFiscalPdfRenderer::class, 'immutableRecipientIdentifier');
$passes = 0;
function uc087PdfAssert(string $label, bool $condition): void
{
    global $passes;
    if (!$condition) {
        throw new RuntimeException('FAIL UC087 PDF: ' . $label);
    }
    ++$passes;
    echo "PASS UC087 PDF: {$label}\n";
}
function uc087PdfReject(string $label, callable $call): void
{
    try {
        $call();
    } catch (SifException $exception) {
        uc087PdfAssert($label, $exception->getCode() === 409);
        return;
    }
    throw new RuntimeException('FAIL UC087 PDF accepted: ' . $label);
}

$billing = ['name' => 'Société Côte', 'nif' => '12345678Z',
    'id_type' => 'NIF', 'country' => 'FR'];
$payload = [
    'fiscal_snapshot' => ['invoice' => ['billing' => $billing]],
    'aeat' => ['record' => ['Destinatarios' => [
        'IDDestinatario' => [['NombreRazon' => 'Société Côte', 'NIF' => '12345678Z']]
    ]]],
];
$previous = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
try {
    uc087PdfAssert('NIF abroad rendered as NIF', $identity->invoke(
        $renderer, 'F1', $billing, $payload
    ) === 'NIF: 12345678Z');

    $legacy = $billing;
    unset($legacy['id_type']);
    $legacyPayload = $payload;
    $legacyPayload['fiscal_snapshot']['invoice']['billing'] = $legacy;
    uc087PdfAssert('previously issued NIF without id_type remains readable', $identity->invoke(
        $renderer, 'F1', $legacy, $legacyPayload
    ) === 'NIF: 12345678Z');

    $foreign = $billing;
    $foreign['nif'] = 'pA-1234/7';
    $foreign['id_type'] = '03';
    $foreign['id_country'] = 'DE';
    $foreignPayload = [
        'fiscal_snapshot' => ['invoice' => ['billing' => $foreign]],
        'aeat' => ['record' => ['Destinatarios' => ['IDDestinatario' => [[
            'NombreRazon' => 'Société Côte',
            'IDOtro' => ['ID' => 'pA-1234/7', 'IDType' => '03', 'CodigoPais' => 'DE'],
        ]]]]],
    ];
    uc087PdfAssert('historical IDOtro readable with gate OFF',
        $identity->invoke($renderer, 'R1', $foreign, $foreignPayload)
            === 'IDOtro (03, DE): pA-1234/7');

    $bad = $foreign;
    $bad['id_country'] = 'FR';
    $badPayload = $foreignPayload;
    $badPayload['fiscal_snapshot']['invoice']['billing'] = $bad;
    uc087PdfReject('document country disagrees with AEAT', static fn() =>
        $identity->invoke($renderer, 'F1', $bad, $badPayload));

    $bad = $foreign;
    $bad['nif'] = 'another-number';
    $badPayload = $foreignPayload;
    $badPayload['fiscal_snapshot']['invoice']['billing'] = $bad;
    uc087PdfReject('document number disagrees with AEAT', static fn() =>
        $identity->invoke($renderer, 'F1', $bad, $badPayload));

    $badPayload = $foreignPayload;
    $badPayload['aeat']['record']['Destinatarios']['IDDestinatario'][0]['NombreRazon'] = 'Other';
    uc087PdfReject('fiscal name disagrees with AEAT', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $badPayload));

    $badPayload = $foreignPayload;
    $badPayload['fiscal_snapshot']['invoice']['billing']['id_country'] = 'ZZ';
    uc087PdfReject('frozen billing disagrees with display', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $badPayload));

    $missingFreeze = $foreignPayload;
    unset($missingFreeze['fiscal_snapshot']['invoice']['billing']);
    uc087PdfReject('missing fiscal snapshot cannot render recipient', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $missingFreeze));

    $invalidFreeze = $foreignPayload;
    $invalidFreeze['fiscal_snapshot']['invoice']['billing'] = 'not-an-array';
    uc087PdfReject('invalid fiscal billing snapshot cannot render recipient', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $invalidFreeze));

    $badPayload = $foreignPayload;
    unset($badPayload['aeat']['record']['Destinatarios']);
    uc087PdfReject('missing AEAT recipient choice', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $badPayload));

    $badPayload = $foreignPayload;
    $badPayload['aeat']['record']['Destinatarios']['IDDestinatario'][0]['NIF'] = '12345678Z';
    uc087PdfReject('NIF and IDOtro mutually exclusive', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $badPayload));

    $badPayload = $foreignPayload;
    $badPayload['aeat']['record']['Destinatarios']['IDDestinatario'][] =
        $badPayload['aeat']['record']['Destinatarios']['IDDestinatario'][0];
    uc087PdfReject('multiple recipients are not a single invoice', static fn() =>
        $identity->invoke($renderer, 'F1', $foreign, $badPayload));

    $badPayload = $payload;
    $badPayload['aeat']['record']['Destinatarios']['IDDestinatario'][0]['NIF'] = 'B12345678';
    uc087PdfReject('Spanish NIF mismatch is not silently replaced', static fn() =>
        $identity->invoke($renderer, 'F1', $billing, $badPayload));

    $bad = $billing;
    $bad['id_type'] = '03';
    $badPayload = $payload;
    $badPayload['fiscal_snapshot']['invoice']['billing'] = $bad;
    uc087PdfReject('cannot relabel a NIF as foreign ID', static fn() =>
        $identity->invoke($renderer, 'F1', $bad, $badPayload));

    uc087PdfAssert('F2 keeps no-recipient exception', $identity->invoke(
        $renderer, 'F2', ['nif' => ''], []
    ) === '');

    echo "UC087 PDF recipient no-DB: {$passes} PASS\n";
} finally {
    putenv($previous === false ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previous);
}
