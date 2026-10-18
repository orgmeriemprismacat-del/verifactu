<?php
declare(strict_types=1);

/**
 * Offline UC-008 handoff regression. Source-contract + pure namespace tests.
 * No session start, connection, HTTP transport or live identity is used.
 */
if (PHP_SAPI !== 'cli') { exit(2); }
$root = dirname(__DIR__);
$files = [
    'bootstrap' => $root . '/inc/comprovarSessio.php',
    'read' => $root . '/ajax/sif/sifIncidents.php',
    'launch' => $root . '/ajax/sif/sifPanelLaunch.php',
    'page' => $root . '/sif-verifactu.php',
];
$text = [];
foreach ($files as $name => $path) {
    $value = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($value) || $value === '') {
        fwrite(STDERR, "Missing handoff source: {$name}\n");
        exit(2);
    }
    $text[$name] = $value;
}
$checks = [];
$check = static function (string $name, bool $ok) use (&$checks): void { $checks[$name] = $ok; };
$check('bootstrap restricts allowed session classes',
    str_contains($text['bootstrap'], "'allowed_classes' => [Usuari::class, Text::class]"));
$check('bootstrap revalidates the credential',
    str_contains($text['bootstrap'], 'hash_equals($storedCredential, $sessionCredential)'));
$check('bootstrap refreshes roles before authorizing',
    str_contains($text['bootstrap'], '$sessionUser->replaceRols(')
    && strpos($text['bootstrap'], '$configOk = true;') > strpos($text['bootstrap'], '$sessionUser->replaceRols('));
foreach (['read', 'launch'] as $endpoint) {
    $check($endpoint . ' reuses validated bootstrap user',
        str_contains($text[$endpoint], '$usuariObject = $sessionUser ?? null;')
        && str_contains($text[$endpoint], '$usuariObject instanceof Usuari'));
    $check($endpoint . ' has no second unrestricted deserialize',
        !str_contains($text[$endpoint], "unserialize("));
    $check($endpoint . ' still checks CSRF and the gate',
        str_contains($text[$endpoint], "hash_equals($stored, $csrf)")
        && str_contains($text[$endpoint], 'SifIncidentPanelRuntimeGate::allowRequest('));
}
$check('page binds cache scope to validated user',
    str_contains($text['page'], '$sessionUser instanceof Usuari')
    && str_contains($text['page'], "hash_hmac('sha256', $cacheUsername, $cacheScopeRaw)"));
$check('page prevents unidentified scope generation',
    str_contains($text['page'], "if ($cacheUsername === '')"));
$check('page does not store raw username as cache scope',
    !str_contains($text['page'], 'data-cache-scope="<?= $cacheUsername ?>"'));
$seed = str_repeat('a', 32);
$scope = static fn (string $username, string $seed): string =>
    substr(hash_hmac('sha256', $username, $seed), 0, 32);
$alice = $scope('test-user-a', $seed);
$bob = $scope('test-user-b', $seed);
$check('same user and same session seed stable', $alice === $scope('test-user-a', $seed));
$check('different user in same PHP session isolated', $alice !== $bob);
$check('same user with different seed isolated', $alice !== $scope('test-user-a', str_repeat('b', 32)));
$check('scope is non-identifying 32 hex chars',
    preg_match('/^[a-f0-9]{32}$/D', $alice) === 1 && !str_contains($alice, 'test-user-a'));

$failures = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
foreach ($checks as $name => $ok) echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
echo count($checks) - count($failures), ' passed, ', count($failures), " failed\n";
exit($failures === [] ? 0 : 1);
