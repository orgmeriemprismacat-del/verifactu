<?php
declare(strict_types=1);
// Static adapter boundary regression; no network, HTTP requests or secrets.
$root = dirname(__DIR__);
$http = file_get_contents($root . '/public/api/dev-course-preflight.php');
$script = file_get_contents($root . '/scripts/preflight-fiscal-chain-dev.php');
$manifest = json_decode(file_get_contents($root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
function check(bool $value, string $name): void {
    if (!$value) throw new RuntimeException($name);
    echo "PASS $name\n";
}
function before(string $source, string $first, string $second): bool {
    $a = strpos($source, $first);
    $b = strpos($source, $second);
    return $a !== false && $b !== false && $a < $b;
}
check(before($http, "getenv('SIF_ENV') !== 'development'", 'hash_equals($expected, $provided)'), 'DEV host/environment guard before token');
check(before($http, 'hash_equals($expected, $provided)', "'fiscal_chain' => 'preflight-fiscal-chain-dev.php'"), 'token verification before fixed dispatch');
check(str_contains($http, "getenv('SIF_DEV_PREFLIGHT_TOKEN')") && str_contains($http, "unset(\$expected, \$provided, \$_POST['token'])"), 'existing private token only');
check(str_contains($http, "'uc014' => 'preflight-uc014-dev.php'") && str_contains($http, "'fac044' => 'preflight-fac044-dev.php'"), 'previous selectors retained');
check(str_contains($http, 'UNKNOWN_CHECK') && !str_contains($http, 'SIF_UC035_READ_ENABLED'), 'invalid check rejected, no UC035 activation');
check(str_contains($script, "PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED !== true") && str_contains($script, "getenv('SIF_ENV') !== 'development'") && str_contains($script, "'sif_dev'"), 'private script requires authorized HTTP or CLI and physical DEV');
check(str_contains($script, 'REPEATABLE READ, READ ONLY') && str_contains($script, 'rollBack()') && !str_contains($script, '->commit('), 'consistent read-only snapshot rolled back');
foreach (['public/api/dev-course-preflight.php', 'scripts/preflight-fiscal-chain-dev.php', 'src/Service/DevFiscalChainPreflight.php', 'src/Service/FiscalQueueSnapshotVerifier.php', 'scripts/verify-dev-fiscal-chain-recovery.php'] as $path) {
    check(in_array($path, $manifest['sifFiles'], true), "release manifest $path");
}
