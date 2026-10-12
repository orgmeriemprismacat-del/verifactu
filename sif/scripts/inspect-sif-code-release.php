<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
// Parsing only: no configuration loading, migrations, database or network.
$root = realpath($argv[1] ?? dirname(__DIR__));
$manifest = json_decode(file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$missing = []; $syntax = []; $checked = 0;
foreach ($manifest['sifFiles'] as $relative) {
    $file = $root === false ? false : realpath($root . '/' . $relative);
    if ($file === false || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
        $missing[] = $relative; continue;
    }
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'php') continue;
    ++$checked;
    try { token_get_all(file_get_contents($file), TOKEN_PARSE); }
    catch (ParseError $error) { $syntax[] = ['source' => $relative, 'line' => $error->getLine()]; }
}
$ok = $missing === [] && $syntax === [];
echo json_encode(['code_dependencies_complete' => $ok, 'scope' => 'declared_core_files_and_php_syntax_only',
    'checked_php_files' => $checked, 'missing' => $missing, 'syntax_errors' => $syntax,
    'production_authorized' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($ok ? 0 : 1);
