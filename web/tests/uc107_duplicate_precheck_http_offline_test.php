<?php
declare(strict_types=1);
// PENDENT FINAL. Supersedes the old public-membership HTTP contract.
$checks = 0;
foreach (['GET', 'POST', 'PUT'] as $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $_POST = ['dni' => 'SYNTHETIC', 'any' => '2026', 'edicio' => '10', 'codiCurs' => 'TEA'];
    ob_start();
    include __DIR__ . '/../public/ajax/inscripcioDuplicada.php';
    $body = ob_get_clean();
    if (http_response_code() !== 410 || !str_starts_with($body, 'Error:')
        || str_contains($body, 'SYNTHETIC') || str_contains($body, 'DUPLICATE')) {
        throw new RuntimeException('UC107 retired oracle must not reveal membership');
    }
    ++$checks;
}
echo "UC107 retired precheck: {$checks} checks PASS (no database)\n";
