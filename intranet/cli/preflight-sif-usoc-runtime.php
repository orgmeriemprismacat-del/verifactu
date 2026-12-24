<?php
declare(strict_types=1);

// Configuration inspection only: never opens a session, DB or HTTP connection.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$url = trim((string) getenv('SIF_INTERNAL_USOC_URL'));
$expectedHost = strtolower(trim((string) getenv('SIF_INTERNAL_USOC_EXPECTED_HOST')));
$signedPath = trim((string) (getenv('SIF_INTERNAL_USOC_SIGNED_PATH') ?: '/api/usoc/manage.php'));
$keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
$secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
$menuRoles = array_values(array_unique(array_filter(array_map(
    static fn (string $role): string => strtoupper(trim($role)),
    explode(',', (string) getenv('SIF_USOC_MENU_ROLES'))
))));
sort($menuRoles);
$uiEnabled = (string) (getenv('SIF_USOC_UI_ENABLED') ?: '') === '1';
$parts = parse_url($url);
$parts = is_array($parts) ? $parts : [];
$urlPath = $parts['path'] ?? null;
$checks = [
    'internal_usoc_url_https' => strtolower((string) ($parts['scheme'] ?? '')) === 'https',
    'internal_usoc_url_matches_expected_host' => $expectedHost !== ''
        && strtolower((string) ($parts['host'] ?? '')) === $expectedHost,
    'internal_usoc_url_matches_signed_path' => $urlPath !== null && $urlPath === $signedPath
        && $signedPath === '/api/usoc/manage.php',
    'internal_usoc_url_has_no_credentials_query_or_fragment' => !isset($parts['user'])
        && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']),
    'internal_api_key_id' => $keyId !== '',
    'internal_api_secret' => $secret !== '',
    'usoc_menu_roles' => $menuRoles !== [],
    'usoc_ui_enabled' => $uiEnabled,
];
foreach ([
    'SifInternalUsocClient.php', 'UsocInput.php', 'LegacyUsocContext.php',
    'UsocCourseChangeAcademicRuntime.php', 'UsocCourseChangeAcademicService.php',
    'UsocMoodleCourseWithdrawal.php', 'UsocCancellationAcademicService.php', 'preflight-usoc-academic.php',
    'LegacyInvoiceMutationAuthorization.php', 'SifAuthenticatedActor.php',
    'app/ajax/alumnes/usocFinancament.php', 'app/ajax/alumnes/sifUsoc.php',
    'alumnes-usoc-financament.php', 'js/alumnes-mostrar-alumne-usoc.js',
    'js/alumnes-usoc-financament.js', 'js/alumnes-usoc-canvi-curs.js', 'js/alumnes-usoc-canvi-curs-fiscal.js', 'js/alumnes-usoc-cancellation.js',
] as $file) {
    $checks['file:' . $file] = is_file(dirname(__DIR__) . '/' . (str_starts_with($file, 'js/') ? 'public/' . $file : $file));
}
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode([
    'ok' => $failed === [],
    'scope' => 'intranet_runtime',
    'readiness_scope' => 'Configuration and canonical files only. Declared menu roles do not prove session permissions, signed API connectivity, academic enrollment changes or Moodle execution.',
    'checks' => $checks,
    'failed' => $failed,
    'safe_config' => [
        'key_id' => $keyId, 'signed_path' => $signedPath,
        'menu_roles' => $menuRoles, 'ui_enabled' => $uiEnabled,
        'secret_present' => $secret !== '',
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
