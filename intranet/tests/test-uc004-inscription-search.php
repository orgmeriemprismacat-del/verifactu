<?php

declare(strict_types=1);

require dirname(__DIR__) . '/SifUc004InscriptionSearchInput.php';
require dirname(__DIR__) . '/SifUc004InscriptionSearchHtml.php';

$valid = [
    '12345678Z' => '12345678Z',
    'x1234567l' => 'X1234567L',
    '  y0000000X  ' => 'Y0000000X',
    '12345678-Z' => '12345678-Z',
    '  123  ' => '123',
];
$invalid = [
    null, false, true, [], ['dni' => '12345678Z'], 12345678,
    '', ' ', '1', '12', str_repeat('A', 33),
    "12345678Z' OR 1=1 --", '<img src=x>', '1;DROP TABLE', "ABC\nDEF",
    "ABC\rDEF", 'A B C', 'ABC/DEF', 'A%B', 'A_B',
];

$passed = 0;
foreach ($valid as $value => $expected) {
    $actual = SifUc004InscriptionSearchInput::normalize($value);
    if ($actual !== $expected) {
        throw new RuntimeException('Valid search key not normalized: ' . $value);
    }
    $passed++;
}
foreach ($invalid as $value) {
    try {
        SifUc004InscriptionSearchInput::normalize($value);
        throw new LogicException('Invalid search key was accepted');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 422) {
            throw new RuntimeException('Incorrect status for invalid search key');
        }
    }
    $passed++;
}

// Static contract safeguards the integration with old Intranet implementation.
$endpoint = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php');
if (!is_string($endpoint)) {
    throw new RuntimeException('UC-004 inscription search endpoint not found');
}
foreach ([
    'SifInvoiceBeforePaymentAccess::resolve($user, $intranet)',
    'SifUc004InscriptionSearchInput::normalize',
    "require_once \$root . '/Intranet.php'",
    "require_once \$root . '/Date.php'",
    'SifUc004InscriptionSearchHtml::render($rows)',
    '$stmt->bind_param(\'s\', $dni)',
    'FROM inscripcions AS i',
    'INNER JOIN curs AS c',
    'FACTURA_RELACIONADA IS NULL',
    "['REQUEST_METHOD'] ?? ''",
    'Cache-Control: private, no-store',
] as $required) {
    if (!str_contains($endpoint, $required)) {
        throw new RuntimeException('Missing secured search contract: ' . $required);
    }
}
$passed++;

if (str_contains($endpoint, '->mostrarInformacioInscripcio_generaFactura_Alumnes(')
    || str_contains($endpoint, 'echo $_GET')
) {
    throw new RuntimeException('Legacy unescaped HTML builder is forbidden in UC-004');
}
$passed++;

$tainted = [
    'id' => 7,
    'any' => '2026', 'mes' => '10', 'curs' => 'A',
    'titol' => '<img src=x onerror=alert(1)>',
    'hores' => '30', 'inscrit' => true,
    'nom' => '<script>alert(1)</script>',
    'cognoms' => 'Smith" onclick="bad()',
    'dni' => '12345678Z', 'apagar' => '75.00',
    'idpag' => '42',
];
$html = SifUc004InscriptionSearchHtml::render([$tainted]);
foreach (['&lt;script&gt;', '&lt;img src=x onerror=alert(1)&gt;',
    '&quot; onclick=&quot;', 'id="add-insc-7"',
    'class="material-icons add-inscripcio"',
    'id="titol-7" class="hide"',
    'id="nom-7"', 'id="apagar-7"'] as $fragment) {
    if (!str_contains($html, $fragment)) {
        throw new RuntimeException('Expected escaped HTML or JS selector is missing: ' . $fragment);
    }
}
foreach (['<script>', '<img', 'onclick="bad()"', 'onerror=alert(1)>'] as $unsafe) {
    if (str_contains($html, $unsafe)) {
        throw new RuntimeException('Unsafe HTML was not escaped: ' . $unsafe);
    }
}
$passed++;

$empty = SifUc004InscriptionSearchHtml::render([]);
if (!str_contains($empty, 'No s’han trobat')) {
    throw new RuntimeException('Empty search should give a safe human-readable response');
}
$passed++;

foreach ([['id' => 0], ['id' => -3], 'unexpected string'] as $badRow) {
    try {
        SifUc004InscriptionSearchHtml::render([$badRow]);
        throw new LogicException('Invalid inscription row was rendered');
    } catch (InvalidArgumentException $error) {
        $passed++;
    }
}

$invalidData = $tainted;
$invalidData['nom'] = ['not a scalar'];
try {
    SifUc004InscriptionSearchHtml::render([$invalidData]);
    throw new LogicException('Non-scalar field was rendered');
} catch (InvalidArgumentException $error) {
    $passed++;
}

$root = dirname(__DIR__);
foreach ([
    '/ajax/alumnes/sifFacturaAbansPagar.php',
    '/ajax/alumnes/sifFacturaAbansPagarToken.php',
    '/ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    '/ajax/alumnes/sifFacturaAbansPagarDocument.php',
] as $proxy) {
    $source = file_get_contents($root . $proxy);
    if (!is_string($source)
        || !str_contains($source, "require_once \$root . '/Intranet.php'")
        || !str_contains($source, "require_once \$root . '/Date.php'")
    ) {
        throw new RuntimeException('Session Intranet class bootstrap missing: ' . $proxy);
    }
    $passed++;
}

echo "[PASS] {$passed} UC-004 inscription search checks (no DB/session/E2E)\n";
