<?php
declare(strict_types=1);

/**
 * Contracte read-only: els endpoints UC020b de PAY han de carregar
 * runtime-secrets privats abans de llegir qualsevol flag DEV.
 * Cap HTTP, connexio BD, canvi d'entorn ni efecte economic.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$files = [
    'public/api/discount-sensitive/intake.php' => 'SIF_UC020B_INTAKE_DEV_ENABLED',
    'public/api/discount-sensitive/projection.php' => 'SIF_UC020B_PROJECTION_DEV_ENABLED',
    'public/api/discount-evidence/grants.php' => 'SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED',
];
$errors = [];
foreach ($files as $file => $flag) {
    $path = $root . '/' . $file;
    if (!is_file($path) || is_link($path)) {
        $errors[] = 'MISSING_OR_SYMLINK:' . $file;
        continue;
    }
    $source = file_get_contents($path);
    if (!is_string($source)) {
        $errors[] = 'UNREADABLE:' . $file;
        continue;
    }
    $loader = strpos($source, "require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';");
    $gate = strpos($source, "getenv('SIF_ENV')");
    $flagPos = strpos($source, "getenv('" . $flag . "')");
    $config = strpos($source, '/config/sif.php');
    if ($loader === false || $gate === false || $flagPos === false || $config === false
        || !($loader < $gate && $gate < $config)) {
        $errors[] = 'PRIVATE_RUNTIME_NOT_LOADED_BEFORE_GATE:' . $file;
    }
}
$loaderPath = $root . '/config/load-runtime-secrets.php';
$mainConfigPath = $root . '/config/sif.php';
$loaderSource = is_file($loaderPath) ? file_get_contents($loaderPath) : false;
$configSource = is_file($mainConfigPath) ? file_get_contents($mainConfigPath) : false;
if (!is_string($loaderSource) || !str_contains($loaderSource, 'SIF_RUNTIME_SECRETS_FILE')) {
    $errors[] = 'MISSING_PRIVATE_RUNTIME_LOADER';
}
if (!is_string($configSource)
    || !str_contains($configSource, "require_once __DIR__ . '/load-runtime-secrets.php'")) {
    $errors[] = 'CONFIG_NOT_USING_SAME_LOADER';
}
echo json_encode([
    'audit' => 'UC020B_PAY_PRIVATE_RUNTIME_BOOTSTRAP',
    'status' => $errors === [] ? 'OFFLINE_PASS_HOST_PENDING' : 'NO_GO',
    'endpoints_checked' => count($files),
    'errors' => $errors,
    'http_verified' => false,
    'flags_modified' => false,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
exit($errors === [] ? 0 : 2);
