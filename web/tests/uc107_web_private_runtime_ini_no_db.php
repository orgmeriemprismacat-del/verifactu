<?php
declare(strict_types=1);

/** UC107 WEB private INI allowlist; synthetic configuration and no DB/HTTP. */
require_once dirname(__DIR__) . '/app/inc/WebRuntimeSecrets.php';

$names = [
    'SIF_ENV', 'WEB_RUNTIME_SECRETS_LOADED', 'SIF_DB_PASSWORD',
    'UC107_CONFIRMATION_RECOVERY_ENABLED',
    'UC107_CONFIRMATION_RECOVERY_STAFF_ROLES',
    'UC107_RECOVERY_PORTAL_HMAC_SECRET',
    'UC107_RECOVERY_SECRETARY_HMAC_SECRET',
    'UC107_NOT_AN_APPROVED_SETTING',
];
$previous = [];
foreach ($names as $name) {
    $previous[$name] = getenv($name);
    putenv($name);
}
$priorHost = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
$root = sys_get_temp_dir() . '/uc107-web-ini-' . bin2hex(random_bytes(8));
mkdir($root . '/private/config', 0700, true);
mkdir($root . '/public', 0700, true);
$ini = $root . '/private/config/runtime-secrets.ini';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new LogicException('UC107 WEB INI: ' . $label);
    ++$checks;
};
try {
    file_put_contents($ini,
        "SIF_ENV=\"development\"\n"
        . "UC107_CONFIRMATION_RECOVERY_ENABLED=\"1\"\n"
        . "UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=\"1,2,8,78\"\n"
        . "UC107_RECOVERY_PORTAL_HMAC_SECRET=\"" . str_repeat('p', 48) . "\"\n"
        . "UC107_RECOVERY_SECRETARY_HMAC_SECRET=\"" . str_repeat('s', 48) . "\"\n"
        . "UC107_NOT_AN_APPROVED_SETTING=\"bypass\"\n"
        . "SIF_DB_PASSWORD=\"not-to-import\"\n"
    );
    $check(WebRuntimeSecrets::load($root) === true, 'WEB private file loaded');
    $check(getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1',
        'UC107 enabled gate imported');
    $check(getenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES') === '1,2,8,78',
        'four numeric staff role IDs imported');
    $check(getenv('UC107_RECOVERY_PORTAL_HMAC_SECRET') === str_repeat('p', 48),
        'portal key imported privately');
    $check(getenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET') === str_repeat('s', 48),
        'secretary key imported privately');
    $check(getenv('UC107_NOT_AN_APPROVED_SETTING') === false,
        'unknown UC107 key not imported');
    $check(getenv('SIF_DB_PASSWORD') === false,
        'SIF database secret never imported by WEB');
} finally {
    @unlink($ini);
    @rmdir($root . '/private/config');
    @rmdir($root . '/private');
    @rmdir($root . '/public');
    @rmdir($root);
    foreach ($previous as $name => $old) {
        putenv($name . ($old === false ? '' : '=' . $old));
    }
    if ($priorHost === null) unset($_SERVER['HTTP_HOST']);
    else $_SERVER['HTTP_HOST'] = $priorHost;
}
echo "UC107 WEB private runtime: {$checks} PASS, 0 FAIL (offline)\n";
