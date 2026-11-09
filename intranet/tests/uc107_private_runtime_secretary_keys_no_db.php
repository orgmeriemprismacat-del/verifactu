<?php
declare(strict_types=1);

/** Intranet UC107 private runtime whitelist; offline synthetic values only. */
require_once dirname(__DIR__) . '/app/IntranetRuntimeEnvironment.php';

$keys = [
    'SIF_ENV', 'UC107_CONFIRMATION_RECOVERY_ENABLED',
    'UC107_CONFIRMATION_RECOVERY_STAFF_ROLES',
    'UC107_RECOVERY_SECRETARY_HMAC_SECRET',
    'UC107_RECOVERY_PORTAL_HMAC_SECRET',
    'PRISMA_COURSE_ACCESS_CODE_ROOT',
];
$old = [];
foreach ($keys as $name) {
    $old[$name] = getenv($name);
    putenv($name);
}
$oldDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
unset($_SERVER['DOCUMENT_ROOT']);
$file = tempnam(sys_get_temp_dir(), 'uc107-intra-ini-');
if (!is_string($file)) throw new RuntimeException('Cannot prepare isolated fixture');
$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new LogicException('UC107 INTRA INI: ' . $label);
    ++$checks;
};

try {
    // Intranet must NEVER be able to import the separate Moodle PORTAL key.
    file_put_contents($file, "SIF_ENV=\"development\"\n"
        . "UC107_RECOVERY_PORTAL_HMAC_SECRET=\"" . str_repeat('p', 48) . "\"\n");
    try {
        IntranetRuntimeEnvironment::load($file);
        throw new LogicException('UC107 INTRA INI: unauthorized portal key was accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED',
            'Moodle portal secret must not be allowlisted in Intranet');
    }

    file_put_contents($file, "SIF_ENV=\"development\"\n"
        . "UC107_CONFIRMATION_RECOVERY_ENABLED=\"1\"\n"
        . "UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=\"1,2,8,78\"\n"
        . "UC107_RECOVERY_SECRETARY_HMAC_SECRET=\"" . str_repeat('s', 48) . "\"\n"
        . "PRISMA_COURSE_ACCESS_CODE_ROOT=\"/private/code/uc107\"\n");
    $check(IntranetRuntimeEnvironment::load($file) === true,
        'strict Intranet private configuration loads');
    $check(getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1',
        'enrollment recovery gate imported');
    $check(getenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES') === '1,2,8,78',
        'four numeric role IDs imported');
    $check(getenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET') === str_repeat('s', 48),
        'secretary-only HMAC imported');
    $check(getenv('UC107_RECOVERY_PORTAL_HMAC_SECRET') === false,
        'Moodle PORTAL secret not exposed to Intranet');
    $check(getenv('PRISMA_COURSE_ACCESS_CODE_ROOT') === '/private/code/uc107',
        'explicit private code root imported');
} finally {
    @unlink($file);
    foreach ($old as $name => $value) {
        putenv($name . ($value === false ? '' : '=' . $value));
    }
    if ($oldDocumentRoot === null) unset($_SERVER['DOCUMENT_ROOT']);
    else $_SERVER['DOCUMENT_ROOT'] = $oldDocumentRoot;
}
echo "UC107 Intranet private runtime: {$checks} PASS, 0 FAIL (offline)\n";
