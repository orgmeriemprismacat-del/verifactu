<?php
declare(strict_types=1);

/**
 * Pure regression for the visible /?vista=perfil URL.
 * The Apache internal rewrite of /perfil/mostra-perfil/ uses the same
 * query parameter but must not redirect recursively.
 * Run: php intranet/tests/test-intra-dev-profile-legacy-query-redirect.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
require_once $root . '/app/IntranetDevAccess.php';

$method = new ReflectionMethod(IntranetDevAccess::class, 'isLegacyProfileQuery');
$cases = [
    ['/','perfil','GET',true],
    ['/?vista=perfil','perfil','GET',true],
    ['/index.php?vista=perfil','perfil','GET',true],
    ['/perfil/mostra-perfil/','perfil','GET',false],
    ['/perfil/mostra-perfil','perfil','GET',false],
    ['/home/','perfil','GET',false],
    ['/','home','GET',false],
    ['/?vista=perfil','perfil','POST',false],
    ['/?vista=perfil','perfil','HEAD',false],
    ['/',['perfil'],'GET',false],
    ['/','perfil','POST',false],
];
$errors = [];
foreach ($cases as $index => [$uri,$view,$verb,$expected]) {
    if ($method->invoke(null, $uri, $view, $verb) !== $expected) {
        $errors[] = 'case_' . $index;
    }
}

$access = file_get_contents($root . '/app/IntranetDevAccess.php');
$home = file_get_contents($root . '/app/IntranetDevHome.php');
$rewrite = file_get_contents($root . '/public/.htaccess');
if (!is_string($access) || !is_string($home) || !is_string($rewrite)) {
    $errors[] = 'source_unavailable';
} else {
    if (!str_contains($access, "header('Location: /perfil/mostra-perfil/', true, 302)")) {
        $errors[] = 'canonical_redirect_missing';
    }
    if (!str_contains($access, 'self::isLegacyProfileQuery(')) {
        $errors[] = 'request_guard_not_used';
    }
    $scopePosition = strpos($access, '$scope = self::scope();');
    $redirectPosition = strpos($access, 'if (!$setup && self::isLegacyProfileQuery(');
    if ($scopePosition === false || $redirectPosition === false || $redirectPosition <= $scopePosition) {
        $errors[] = 'profile_redirect_must_follow_private_scope';
    }
    if (!str_contains($rewrite, 'RewriteRule ^perfil/mostra-perfil/?$ index.php?vista=perfil [END,QSA]')) {
        $errors[] = 'canonical_apache_rewrite_changed';
    }
    if (!str_contains($home, 'href="/perfil/mostra-perfil/"')) {
        $errors[] = 'canonical_profile_anchor_missing';
    }
    if (str_contains($home, 'href="/?vista=perfil"')) {
        $errors[] = 'legacy_visible_href_regressed';
    }
}
echo json_encode([
    'test' => 'INTRA_DEV_CANONICAL_PROFILE_URL',
    'status' => $errors === [] ? 'PASS_OFFLINE_HTTP_PENDING' : 'FAIL',
    'case_count' => count($cases),
    'errors' => $errors,
    'http_verified' => false,
    'mysql_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($errors === [] ? 0 : 2);
