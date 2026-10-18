<?php

declare(strict_types=1);

// Non-destructive static contract of cross-PR Consulta alumne integration.
// Never include the page: doing so would open a user session and render HTML.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$page = dirname(__DIR__) . '/alumnes-mostrar-alumne.php';
$source = @file_get_contents($page);
if (!is_string($source)) {
    fwrite(STDERR, "[INFRA] Canonical Consulta alumne page is absent\n");
    exit(2);
}
$checks = [
    'UC002 reader is explicitly opted in' =>
        str_contains($source, "getenv('SIF_UC002_LEGACY_MODAL_READ_ENABLED') === '1'"),
    'UC002 class presence is required' =>
        str_contains($source, "is_file(__DIR__ . '/Uc002LegacyModalPageTag.php')"),
    'UC002 JS presence is required' =>
        str_contains($source, "is_file(__DIR__ . '/js/uc002-legacy-modal-consumer.js')"),
    'only owner bootstrap is included' =>
        str_contains($source, "require_once __DIR__ . '/Uc002LegacyModalPageTag.php'"),
    'CSRF/bootstrap delegation stays in owner' =>
        str_contains($source, 'Uc002LegacyModalPageTag::render()'),
    'legacy GET writer not linked by the page' =>
        !str_contains($source, 'guardarEnviarDadesPagament_ConsultaInformacio.php')
        && !str_contains($source, 'guardarDadesPagament_ConsultaInformacio.php'),
    'no payment POST linked by page bootstrap' =>
        !str_contains($source, 'efectuarPagament.php'),
];
$passed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] '), $name, "\n";
    if ($ok) ++$passed;
}
echo "UC002 Consulta alumne staged bootstrap: {$passed}/", count($checks), "\n";
exit($passed === count($checks) ? 0 : 1);
