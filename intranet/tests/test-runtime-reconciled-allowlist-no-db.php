<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/IntranetRuntimeEnvironment.php';
$check = static function (bool $ok, string $reason): void {
    if (!$ok) throw new LogicException($reason);
};
$allowed = (new ReflectionMethod(IntranetRuntimeEnvironment::class, 'allowedKeys'))->invoke(null);
$check(count($allowed) === count(array_unique($allowed)), 'duplicate authorized key');
$template = file(dirname(__DIR__) . '/config/runtime-reconciled.private.example.ini', FILE_IGNORE_NEW_LINES);
$check(is_array($template), 'template missing');
$declared = [];
foreach ($template as $line) {
    $check(trim($line) === '' || str_starts_with(ltrim($line), ';'), 'active setting in inert fragment');
    if (preg_match('/^; ([A-Z][A-Z0-9_]*)=/', $line, $match) === 1) {
        $check(!isset($declared[$match[1]]), 'duplicate template key');
        $declared[$match[1]] = true;
        $check(in_array($match[1], $allowed, true), 'missing allowlisted template key ' . $match[1]);
    }
}
$check(count($declared) === 284, 'inventory count');
foreach (['SIF_DB_DSN','SIF_DB_PASSWORD','WEB_DB_PASSWORD','UC107_RECOVERY_PORTAL_HMAC_SECRET',
    'SIF_INTERNAL_API_ALLOW_HTTP','INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED',
    'SIF_APP_ROOT','INTRA_RUNTIME_SECRETS_FILE','PRISMA_UC130_RUNTIME_FILE','PATH','INTRA_UNKNOWN_TEST_FLAG'] as $name) {
    $check(!in_array($name, $allowed, true), 'foreign/bootstrap/test key unexpectedly allowed');
}
foreach (['INTRA_COURSE_STATUS_SIF_ROOT','INTRA_COURSE_STATUS_SIF_DSN','INTRA_COURSE_STATUS_SIF_USER',
    'INTRA_COURSE_STATUS_SIF_PASSWORD','INTRA_COURSE_STATUS_WEB_USER','INTRA_COURSE_STATUS_WEB_PASSWORD'] as $name)
    $check(in_array($name,$allowed,true),'CUR010 central owner setting missing');
$keys = ['SIF_ENV','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','INTRA_MANUAL_LINKED_UC023_DEV_ENABLED',
    'SIF_CREDIT_CREATION_UI_ENABLED','SIF_INTERNAL_CREDIT_CREATION_SIGNED_PATH',
    'SIF_UC076_APPROVAL_ROLES','SIF_TRANSITIONAL_CERTIFICATE_PRE_USER',
    'INTRA_UNKNOWN_TEST_FLAG','UC107_RECOVERY_PORTAL_HMAC_SECRET'];
$old = [];
foreach ($keys as $key) { $old[$key] = getenv($key); putenv($key); }
$doc = $_SERVER['DOCUMENT_ROOT'] ?? null;
unset($_SERVER['DOCUMENT_ROOT']);
$file = tempnam(sys_get_temp_dir(), 'intra-allowlist-');
if ($file === false) throw new RuntimeException('fixture unavailable');
try {
    putenv('SIF_AEAT_ENABLED=0');
    file_put_contents($file, "SIF_ENV=development\nSIF_AEAT_ENABLED=1\nSIF_FISCAL_QR_ENABLED=0\n"
        . "INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=0\nSIF_CREDIT_CREATION_UI_ENABLED=0\n"
        . "SIF_INTERNAL_CREDIT_CREATION_SIGNED_PATH=/api/credits/create.php\n"
        . "SIF_UC076_APPROVAL_ROLES=synthetic-role\nSIF_TRANSITIONAL_CERTIFICATE_PRE_USER=synthetic-user\n"
        . "INTRA_UNKNOWN_TEST_FLAG=1\nUC107_RECOVERY_PORTAL_HMAC_SECRET=synthetic-foreign\n");
    $check(IntranetRuntimeEnvironment::load($file), 'load failed');
    foreach (['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','INTRA_MANUAL_LINKED_UC023_DEV_ENABLED','SIF_CREDIT_CREATION_UI_ENABLED'] as $key) {
        $check(getenv($key) === '0', 'flag not OFF ' . $key);
    }
    $check(getenv('SIF_INTERNAL_CREDIT_CREATION_SIGNED_PATH') === '/api/credits/create.php', 'signed path not imported');
    $check(getenv('SIF_UC076_APPROVAL_ROLES') === 'synthetic-role', 'dynamic role key not imported');
    $check(getenv('SIF_TRANSITIONAL_CERTIFICATE_PRE_USER') === 'synthetic-user', 'dedicated profile not imported');
    $check(getenv('INTRA_UNKNOWN_TEST_FLAG') === false && getenv('UC107_RECOVERY_PORTAL_HMAC_SECRET') === false, 'unknown/foreign key imported');
} finally {
    foreach ($old as $key => $value) putenv($key . ($value === false ? '' : '=' . $value));
    if ($doc !== null) $_SERVER['DOCUMENT_ROOT'] = $doc;
    @unlink($file);
}
echo "INTRA reconciled private allowlist: 284 keys, fixture checks PASS (offline)\n";
