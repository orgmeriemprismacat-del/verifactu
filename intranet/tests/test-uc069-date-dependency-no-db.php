<?php

declare(strict_types=1);

/**
 * UC-069 selective promotion: legacy Date utility is a class dependency,
 * never a fiscal writer. No DB, network or invoice is opened in this test.
 */
require dirname(__DIR__) . '/Date.php';

$passed = 0;
$check = static function (bool $valid, string $label) use (&$passed): void {
    if (!$valid) throw new RuntimeException('UC069 Date dependency: ' . $label);
    $passed++;
};

$check(class_exists('Date', false), 'Date class can be loaded from canonical INTRANET');
$d = new Date('2026-10-17 13:45:30');
$check($d->get() === '2026-10-17 13:45:30', 'original date retained');
$check($d->getDataFomatDDMMYYYY_HHMMSS() === '17/10/2026 13:45:30', 'known format survives');
$check($d->getNomMes() === 'octubre', 'Catalan month preserved');
$check($d->getNomMesArticle() === "d'octubre", 'Catalan article preserved');
$d->addDays(1);
$check($d->get() === '2026-10-18', 'date arithmetic preserved');

$root = dirname(__DIR__);
$endpoints = [
    'ajax/alumnes/sifFacturaAbansPagar.php',
    'ajax/alumnes/sifFacturaAbansPagarToken.php',
    'ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
];
foreach ($endpoints as $path) {
    $source = file_get_contents($root . '/' . $path);
    $check(is_string($source)
        && str_contains($source, "require_once \$root . '/Date.php';")
        && strpos($source, 'http_response_code(503);') !== false
        && strpos($source, 'http_response_code(503);') < strpos($source, "require_once \$root . '/Date.php';"),
        'UC004 route has Date dependency and remains unactivated: ' . $path);
}

// Pure date utility, not a resurrected legacy fiscal path.
$file = file_get_contents($root . '/Date.php');
$check(is_string($file)
    && preg_match('/\b(?:PDO|mysqli|mysql_query|curl_exec|exec|shell_exec|file_put_contents)\s*\(/i', $file) !== 1
    && preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE)\s+(?:INTO\s+)?(?:factura|factures|pagament)\b/i', $file) !== 1,
    'promoted utility has no DB/fiscal mutation');

echo "UC069 Date dependency: {$passed} PASS / 0 FAIL (no DB / no HTTP)\n";
