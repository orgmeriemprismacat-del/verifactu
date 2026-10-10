<?php

declare(strict_types=1);

require dirname(__DIR__) . '/SifUc004InscriptionSearchInput.php';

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
$endpoint = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php');
if (!is_string($endpoint)) {
    throw new RuntimeException('UC-004 inscription search endpoint not found');
}
foreach ([
    'SifInvoiceBeforePaymentAccess::resolve($user, $intranet)',
    'SifUc004InscriptionSearchInput::normalize',
    "require_once \$root . '/Intranet.php'",
    "require_once \$root . '/Date.php'",
    'mostrarInformacioInscripcio_generaFactura_Alumnes($dni)',
    "['REQUEST_METHOD'] ?? ''",
    'Cache-Control: private, no-store',
] as $required) {
    if (!str_contains($endpoint, $required)) {
        throw new RuntimeException('Missing secured search contract: ' . $required);
    }
}
$passed++;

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
