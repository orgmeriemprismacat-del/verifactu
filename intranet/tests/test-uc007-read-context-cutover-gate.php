<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc007ReadContextCutoverGate.php';

$passed = 0;
$failed = [];
function uc007GateCheck(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) ++$passed;
    else $failed[] = $name;
}

function uc007GateWrite(string $root, string $file, string $body = "<?php\n"): void
{
    $path = $root . '/' . $file;
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    file_put_contents($path, $body);
}

function uc007GateCleanup(string $root): void
{
    if (!is_dir($root)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        if ($entry->isDir()) rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($root);
}

$root = sys_get_temp_dir() . '/uc007-gate-' . bin2hex(random_bytes(7));
mkdir($root, 0700);
try {
    $result = Uc007ReadContextCutoverGate::inspect($root);
    uc007GateCheck('baseline not promoted', $result['state'] === 'NOT_PROMOTED');
    uc007GateCheck('baseline never enables deployment', $result['safe_to_enable'] === false);

    uc007GateWrite($root, 'LegacyInvoiceReadContext.php');
    $result = Uc007ReadContextCutoverGate::inspect($root);
    uc007GateCheck('context staged without endpoint', $result['state'] === 'STAGED_CONTEXT');

    uc007GateWrite($root, 'ajax/alumnes/sifFactures.php');
    $result = Uc007ReadContextCutoverGate::inspect($root);
    uc007GateCheck('query endpoint blocked without runtime', $result['state'] === 'BLOCKED_INCOMPLETE');
    uc007GateCheck('missing required session include', in_array('inc/comprovarSessio.php', $result['missing'], true));
    uc007GateCheck('missing required API client', in_array('SifInternalApiClient.php', $result['missing'], true));

    uc007GateWrite($root, 'ajax/alumnes/sifDocument.php');
    $result = Uc007ReadContextCutoverGate::inspect($root);
    uc007GateCheck('document client required', in_array('SifInternalDocumentClient.php', $result['missing'], true));

    foreach ($result['missing'] as $file) uc007GateWrite($root, $file);
    uc007GateWrite($root, 'Intranet.php', '');
    $result = Uc007ReadContextCutoverGate::inspect($root);
    uc007GateCheck('empty Intranet class is blocking', in_array('Intranet.php', $result['missing'], true));

    uc007GateWrite($root, 'Intranet.php');
    $result = Uc007ReadContextCutoverGate::inspect($root);
    uc007GateCheck('all files still require manual E2E', $result['state'] === 'MANUAL_E2E_REQUIRED');
    uc007GateCheck('presence cannot authorize production', $result['safe_to_enable'] === false);
    uc007GateCheck('both endpoints enumerated', count($result['endpoints']) === 2);
} finally {
    uc007GateCleanup($root);
}

foreach ($failed as $name) fwrite(STDERR, 'FAIL: ' . $name . "\n");
echo sprintf("UC-007 cutover inventory: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
