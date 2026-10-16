<?php

declare(strict_types=1);

/**
 * UC-069: all six staged routes remain unavailable unless the explicit
 * server-side release bit is set. Do NOT run this test with the bit enabled:
 * enabled paths require an authorized environment and application services.
 */
$root = dirname(__DIR__);
$paths = [
    'alumnes-genera-factura-abans-pagar.php',
    'ajax/alumnes/sifFacturaAbansPagar.php',
    'ajax/alumnes/sifFacturaAbansPagarToken.php',
    'ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
];
$flag = 'SIF_UC004_INTRANET_HTTP_ENABLED';
$original = getenv($flag);
$passed = 0;
try {
    foreach (['UNSET', '0', 'true', 'yes', '01', '1 ', ' 1', '2'] as $setting) {
        $setting === 'UNSET' ? putenv($flag) : putenv($flag . '=' . $setting);
        foreach ($paths as $relative) {
            $path = $root . '/' . $relative;
            http_response_code(200);
            ob_start();
            include $path;
            $response = ob_get_clean();
            $payload = json_decode((string) $response, true);
            if (http_response_code() !== 503
                || !is_array($payload)
                || ($payload['ok'] ?? null) !== false
                || ($payload['status'] ?? null) !== 'UNAVAILABLE') {
                throw new RuntimeException('UC069 route opened without opt-in: ' . $relative . '/' . $setting);
            }
            $passed++;
        }
    }
    // Inspections only: avoid connecting to real PHP sessions or databases.
    foreach ($paths as $relative) {
        $source = file_get_contents($root . '/' . $relative);
        $position = is_string($source)
            ? strpos($source, "if (getenv('SIF_UC004_INTRANET_HTTP_ENABLED') !== '1') {")
            : false;
        $denial = is_string($source) ? strpos($source, 'http_response_code(503);') : false;
        if ($position === false || $denial === false || $position >= $denial) {
            throw new RuntimeException('UC069 stage gate is not first: ' . $relative);
        }
        $passed++;
    }
} finally {
    $original === false ? putenv($flag) : putenv($flag . '=' . $original);
}

echo "UC069 staged HTTP cutover: {$passed} PASS / 0 FAIL (release OFF, no DB/HTTP)\n";
