<?php

declare(strict_types=1);

/**
 * UC-069 staged integration release invariant. No database, secrets or network.
 * Check the literal denial BEFORE including any legacy PHP route, then verify
 * that an environment flag alone cannot open the route.
 */
$root = dirname(__DIR__);
$routes = [
    'alumnes-genera-factura-abans-pagar.php',
    'ajax/alumnes/sifFacturaAbansPagar.php',
    'ajax/alumnes/sifFacturaAbansPagarToken.php',
    'ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
];

foreach ($routes as $relative) {
    $source = file_get_contents($root . '/' . $relative);
    if (!is_string($source) || !str_starts_with($source, '<?php')) {
        throw new RuntimeException('UC069 route source missing: ' . $relative);
    }

    $denial = strpos($source, 'http_response_code(503);');
    $return = strpos($source, "return;", $denial === false ? 0 : $denial);
    $entry = str_starts_with($relative, 'ajax/')
        ? strpos($source, '$root = dirname(__DIR__, 2);')
        : strpos($source, 'include("inc/comprovarSessio.php");');

    if ($denial === false || $return === false || $entry === false
        || $denial >= $return || $return >= $entry
        || str_contains($source, 'SIF_UC004_INTRANET_HTTP_ENABLED')) {
        throw new RuntimeException('UC069 unsafe staged entry: ' . $relative);
    }
}

$prior = getenv('SIF_UC004_INTRANET_HTTP_ENABLED');
$passed = 0;
try {
    foreach (['UNSET', '1', 'true', '0'] as $state) {
        $state === 'UNSET'
            ? putenv('SIF_UC004_INTRANET_HTTP_ENABLED')
            : putenv('SIF_UC004_INTRANET_HTTP_ENABLED=' . $state);
        foreach ($routes as $relative) {
            $before = get_included_files();
            $session = session_status();
            http_response_code(200);
            ob_start();
            include $root . '/' . $relative;
            $output = ob_get_clean();
            $payload = json_decode((string) $output, true);
            $extra = array_values(array_diff(get_included_files(), $before));
            $unexpected = array_values(array_filter($extra, static fn (string $loaded): bool =>
                $loaded !== realpath($root . '/' . $relative)
            ));
            if (http_response_code() !== 503
                || !is_array($payload)
                || ($payload['ok'] ?? null) !== false
                || ($payload['status'] ?? null) !== 'UNAVAILABLE'
                || $unexpected !== []
                || session_status() !== $session
            ) {
                throw new RuntimeException('UC069 gate bypass: ' . $relative . ' / ' . $state);
            }
            ++$passed;
        }
    }
} finally {
    $prior === false
        ? putenv('SIF_UC004_INTRANET_HTTP_ENABLED')
        : putenv('SIF_UC004_INTRANET_HTTP_ENABLED=' . $prior);
}

echo 'UC069 hard-503 release contract: ' . $passed . '/24 PASS' . PHP_EOL;
