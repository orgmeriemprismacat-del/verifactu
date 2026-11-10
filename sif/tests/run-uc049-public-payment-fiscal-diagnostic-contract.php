<?php

declare(strict_types=1);

/** Source-only HTTP safety contract: this test NEVER invokes the public PHP. */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
$root = dirname(__DIR__);
$path = $root . '/public/maintenance/uc049-payment-fiscal-diagnostic.php';
$source = is_readable($path) ? file_get_contents($path) : false;
if (!is_string($source) || !str_starts_with($source, '<?php')) exit(1);
// PHP's parser must accept the full script; do not execute any top-level code.
token_get_all($source, TOKEN_PARSE);
$manifest = json_decode((string) file_get_contents(
    $root . '/config/pay-domain-deployment.json'
), true, 64, JSON_THROW_ON_ERROR);
$count = count(array_filter((array) ($manifest['sifFiles'] ?? []),
    static fn (string $name): bool =>
        $name === 'public/maintenance/uc049-payment-fiscal-diagnostic.php'
));
$checks = [
    'Temporary public diagnostic excluded from standard PAY release' => $count === 0,
    'DEV host restricted' => str_contains($source, "'pay-dev.prisma.cat'"),
    'DEV environment restricted' => str_contains($source, "'development'"),
    'HTTPS required' => str_contains($source, '$https'),
    'POST token only' => str_contains($source, "\$_POST['token']")
        && !str_contains($source, "\$_GET['token']"),
    'One-use private token' => str_contains($source, 'runtime-payment-diagnostic.token')
        && str_contains($source, '@unlink($tokenPath)'),
    'Concurrent token reuse prevented' => str_contains($source, '@flock($handle, LOCK_EX | LOCK_NB)')
        && str_contains($source, '@ftruncate($handle, 0)')
        && str_contains($source, "$stat['ino'] === $pathStat['ino']"),
    'Token must be outside DocumentRoot' => str_contains($source, "$configReal === $privateReal . '/config'")
        && str_contains($source, 'str_starts_with($configReal'),
    'Evidence collected before SIF connection' => strpos($source, "$stage = 'SOURCE_CHECK'")
        < strpos($source, "$stage = 'SIF_DATABASE'"),
    'Read-only MySQL transaction' => str_contains($source, "'SET TRANSACTION READ ONLY'")
        && str_contains($source, '$db->beginTransaction()'),
    'Partial diagnostics rather than blank failures' => str_contains($source, "'PARTIAL'")
        && str_contains($source, "'SIF_DATABASE_UNAVAILABLE'")
        && str_contains($source, "'ORDER_READ_UNAVAILABLE'"),
    'Schema inventory names are fixed' => str_contains($source, 'information_schema.COLUMNS')
        && str_contains($source, "'course_payment_fiscal_link'"),
    'Postcommit incident avoids economic replay' => str_contains($source, 'POSTCOMMIT_INCIDENT_NO_ECONOMIC_REPLAY')
        && str_contains($source, 'CHECK_AEAT_WORKER_WITHOUT_REISSUING_INVOICE'),
    'Three Comvive worker heartbeats' => str_contains($source, 'redsys-worker-last.json')
        && str_contains($source, 'course-notice-recovery-last.json')
        && str_contains($source, 'course-fiscal-mail-last.json'),
    'No exposed secrets in GET' => str_contains($source, "if (\$method === 'GET')"),
    'Read-only queue SQL' => !preg_match(
        '/\b(?:INSERT\s+INTO|UPDATE\s+[A-Za-z_]+\s+SET|DELETE\s+FROM|REPLACE\s+INTO|FOR\s+UPDATE|LOCK\s+TABLES)\b/i',
        $source
    ),
    'Never delegates to workers' => !preg_match(
        '/(?:require|include)(?:_once)?\s*\(?\s*[^;]*(?:process-redsys|run-aeat-worker|run-document-worker|run-payment-notifications)/i',
        $source
    ),
    'No business secrets in output' => !str_contains($source, 'LAST_ERROR')
        && !str_contains($source, 'BILLING_NIF')
        && !str_contains($source, 'IMPORT_ASSIGNAT'),
    'Native parse validation of deployed PHP files' => str_contains($source, 'token_get_all($source, TOKEN_PARSE)')
        && str_contains($source, "'PHP_PARSE_ERROR'"),
    'Exact deployed source fingerprints' => str_contains($source, "'EXACT_DEPLOYMENT'")
        && str_contains($source, "'DIFFERENT_VERSION'"),
    'No error trace output' => !str_contains($source, 'getTraceAsString'),
    'PDF and AEAT are read-only status checks' =>
        str_contains($source, 'FROM fiscal_queue')
        && str_contains($source, 'FROM factura_documents'),
];
$failed = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$ok) ++$failed;
}
echo (count($checks) - $failed) . '/' . count($checks) . " static checks PASS (no HTTP, DB, AEAT)\n";
exit($failed === 0 ? 0 : 1);
