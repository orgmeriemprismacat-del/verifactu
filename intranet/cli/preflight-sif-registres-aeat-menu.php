<?php

declare(strict_types=1);

// A diagnostic is not a public endpoint. No bootstrap is loaded on HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'error_code' => 'UC009_MENU_CLI_ONLY']);
    return;
}

require_once dirname(__DIR__) . '/SifAeatMenuDiscovery.php';
try {
    require_once dirname(__DIR__) . '/ConnexioIntranet.php';
    // Existing DEV / isolated-local-TEST restrictions remain unchanged.
    $result = SifAeatMenuDiscovery::inspect(new ConnexioIntranet());
} catch (Throwable) {
    $result = SifAeatMenuDiscovery::failure();
}

echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
    | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit(SifAeatMenuDiscovery::exitCode($result));
