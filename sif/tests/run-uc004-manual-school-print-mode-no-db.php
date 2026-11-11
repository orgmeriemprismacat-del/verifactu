<?php

declare(strict_types=1);

/**
 * No DB/network/AEAT: immutable document print policy + rendering contract.
 * The intranet fiscal input path is NOT enabled by this test.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrismaFiscalInvoicePrintMode as Mode;

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $yes) use (&$pass, &$fail): void {
    echo ($yes ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if ($yes) ++$pass; else ++$fail;
};
$invoice = ['type' => 'F1'];
$payload = [
    'type' => 'F1',
    'source_channel' => 'INTRANET',
    'lines' => [[
        'concept' => "IMPARTICIÓ ACCIÓ FORMATIVA\n"
            . "Tutoria Eficaç: Tècniques i Recursos Pràctics\n"
            . "Núm. acció formativa: 029\nGrup: 001\n"
            . "Durada: 30 hores, teleformació\n"
            . "Assistents: Participant Exemple\n"
            . "Convocatòria agost 2021\n"
            . "Inici 02/08/2021 - Finalització 24/08/2021",
        'quantity' => '1.00', 'unit_price' => '360.00', 'total' => '360.00',
    ]],
];
$check('Old frozen invoices keep the standard four-column display',
    Mode::resolve($invoice, $payload) === Mode::STANDARD);
$manual = $payload;
$manual['document_presentation'] = ['mode' => Mode::SCHOOL_CONCEPT_AMOUNT];
$check('Explicit frozen INTRANET F1 enables school concept/amount layout',
    Mode::resolve($invoice, $manual) === Mode::SCHOOL_CONCEPT_AMOUNT);
$copy = $manual;
$copy['source_channel'] = 'REDSYS';
$blocked = static function (array $invoice, array $payload): bool {
    try { Mode::resolve($invoice, $payload); }
    catch (SifException) { return true; }
    return false;
};
$check('Redsys cannot request the intranet manual presentation', $blocked($invoice, $copy));
$check('F2 cannot select manual presentation', $blocked(['type' => 'F2'], $manual));
$check('Rectification cannot select manual presentation', $blocked(['type' => 'R1'], $manual));
$unknown = $manual;
$unknown['document_presentation'] = ['mode' => 'AUTO_GUESS'];
$check('Unknown print variant fails closed', $blocked($invoice, $unknown));
$malformed = $manual;
$malformed['document_presentation']['unknown'] = 'anything';
$check('Unexpected presentation metadata fails closed', $blocked($invoice, $malformed));
$invalid = $manual;
$invalid['lines'][0]['concept'] = '';
$check('Empty fiscal concept fails closed', $blocked($invoice, $invalid));
$explicitStandard = $payload;
$explicitStandard['document_presentation'] = ['mode' => Mode::STANDARD];
$check('Explicit STANDARD mode retains original four-column output',
    Mode::resolve($invoice, $explicitStandard) === Mode::STANDARD);

$root = dirname(__DIR__);
$renderer = (string) file_get_contents($root . '/src/Service/VerifactuFiscalPdfRenderer.php');
$layout = (string) file_get_contents($root . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
$check('Immutable print mode reaches PDF HTML through hash-verified ALTA input',
    str_contains($renderer, 'PrismaFiscalInvoicePrintMode::resolve($invoice, $payload)')
    && str_contains($renderer, 'data-invoice-print-mode=')
    && str_contains($renderer, '<th>Concepte</th><th>Import</th>'));
$check('Manual tFPDF table uses only Concepte/Import and preserves original amount',
    str_contains($layout, "Cell(141, 8, 'CONCEPTE'")
    && str_contains($layout, "Cell(41, 8, 'IMPORT'")
    && str_contains($layout, "['CONCEPTE']")
    === false
    && str_contains($layout, "\$row[1]"));
$check('Long concepts are wrapped across pages with table headers',
    str_contains($layout, 'wrapSchoolConcept($pdf, $concept')
    && str_contains($layout, '$this->ensureSpace($pdf, 6.5)')
    && str_contains($layout, '$this->tableHeaderSchool($pdf)'));
$manifest = json_decode((string) file_get_contents(
    $root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$check('Policy declared exactly once in PAY manifest',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'src/Service/PrismaFiscalInvoicePrintMode.php')) === 1);

echo "UC004 manual print policy: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
