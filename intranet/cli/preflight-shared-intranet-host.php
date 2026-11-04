<?php
declare(strict_types=1);
/**
 * Read-only, CLI-only audit of the already-approved shared-host topology.
 * Exit 2 means a release is blocked. Never read credentials or contact servers.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$paths = [
    'login' => $root . '/app/IntranetDevAccess.php',
    'environment_check' => $root . '/app/IntranetDevEnvironmentCheck.php',
    'home' => $root . '/app/IntranetDevHome.php',
    'shell_css' => $root . '/public/css/intra-dev-access.css',
];
$source = [];
$findings = [];
foreach ($paths as $label => $path) {
    if (!is_file($path) || is_link($path) || !is_readable($path)) {
        $findings[] = 'SOURCE_MISSING_OR_UNSAFE_' . strtoupper($label);
        continue;
    }
    $body = file_get_contents($path);
    if (!is_string($body)) {
        $findings[] = 'SOURCE_UNREADABLE_' . strtoupper($label);
        continue;
    }
    $source[$label] = $body;
}
foreach (['login', 'environment_check'] as $label) {
    if (!isset($source[$label])) continue;
    $body = $source[$label];
    if (str_contains($body, 'intranet-dev.prisma.cat')
        || !str_contains($body, 'intranet-pre.prisma.cat')) {
        $findings[] = 'HOST_NOT_APPROVED_' . strtoupper($label);
    }
    if (!str_contains($body, '/intranet-dev/')) {
        $findings[] = 'APP_PREFIX_NOT_CONFIGURED_' . strtoupper($label);
    }
}
if (isset($source['login'])) {
    $body = $source['login'];
    if (str_contains($body, 'if ($document !== realpath($root . \'/public\'))')
        && !str_contains($body, 'SCRIPT_FILENAME')) {
        $findings[] = 'DOCUMENTROOT_ALIAS_MODEL_UNRECONCILED';
    }
    foreach (['href="/assets/', 'href="/css/', 'src="/js/', 'action="/"', 'Location: /'] as $absolute) {
        if (str_contains($body, $absolute)) {
            $findings[] = 'SHELL_ROOT_RELATIVE_URLS';
            break;
        }
    }
}
if (isset($source['home'])
    && (str_contains($source['home'], 'href="/"')
        || str_contains($source['home'], 'src="/foto-perfil.php')
        || str_contains($source['home'], "'/?vista="))) {
    $findings[] = 'HOME_ROOT_RELATIVE_URLS';
}
if (isset($source['shell_css']) && str_contains($source['shell_css'], "url('/assets/")) {
    $findings[] = 'SHELL_CSS_ROOT_RELATIVE_URL';
}
$findings = array_values(array_unique($findings));
sort($findings, SORT_STRING);
$ok = $findings === [];
echo json_encode([
    'audit' => 'INTRA_SHARED_HOST_PREFIX_CONTRACT_V1',
    'approved_dev_base' => 'https://intranet-pre.prisma.cat/intranet-dev/',
    'status' => $ok ? 'STATIC_HOST_REFERENCES_ALIGNED_HTTP_PENDING' : 'NO_GO_SHARED_HOST_CONFLICT',
    'safe_to_deploy' => false,
    'findings' => $findings,
    'not_verified' => ['Apache Alias and DocumentRoot', 'private path isolation', 'cookies and sessions',
        'PHP login', 'HTTP routes', 'live assets', 'private manifest'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($ok ? 0 : 2);
