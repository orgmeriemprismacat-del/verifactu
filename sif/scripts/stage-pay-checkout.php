<?php
declare(strict_types=1);

/**
 * Muntatge explícit del runtime privat WWW → PAY.
 *
 * Exemples:
 *   php sif/scripts/stage-pay-checkout.php --check
 *   php sif/scripts/stage-pay-checkout.php --output=/absolute/private/pay-candidate
 *
 * Només copia fitxers de web/ i sif/checkout-legacy/.
 * No copia codi-drive/, credencials, .env, DB ni dependències no auditades.
 * El resultat és un OVERLAY PARCIAL, MAI una autorització de desplegament.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$repo = realpath(dirname(__DIR__, 2));
if (!is_string($repo)) {
    fwrite(STDERR, "NO_REPOSITORY_ROOT\n");
    exit(2);
}
$routes = require $repo . '/sif/config/pay-web-routes.php';
$sourceRoot = $repo . '/sif/checkout-legacy';
$files = [];
$add = static function (string $target, string $source) use (&$files): void {
    if (preg_match('#^(?!/)(?!.*(?:^|/)\\.\\.(?:/|$))[A-Za-z0-9._/-]+$#D', $target) !== 1) {
        throw new RuntimeException('INVALID_PAY_TARGET');
    }
    // Diverses URL poden reutilitzar exactament el mateix handler:
    // una col·lisió de DESTÍ amb fonts diferents continua sent un error.
    if (isset($files[$target])) {
        if ($files[$target] !== $source) {
            throw new RuntimeException('CONFLICTING_PAY_TARGET: ' . $target);
        }
        return;
    }
    $files[$target] = $source;
};
foreach (['pages', 'post'] as $group) {
    foreach ($routes[$group] as $handler) {
        $add($handler, $sourceRoot . '/' . $handler);
    }
}
foreach (['callbacks', 'returns'] as $group) {
    foreach ($routes[$group] as $handler) {
        $add($handler, $sourceRoot . '/' . $handler);
    }
}
foreach ($routes['ajax'] as $handler) {
    $add('ajax/' . $handler, $sourceRoot . '/ajax/' . $handler);
}
foreach ($routes['scripts'] as $handler) {
    $source = in_array($handler, ['prisma-pay.js', 'lazysizes.min.js', 'obrirTancar.min.js'], true)
        ? $repo . '/web/js1619773569/prisma-pay.js'
        : $sourceRoot . '/js1619773569/' . $handler;
    $add('js1619773569/' . $handler, $source);
}
$add('inc/PrismaPayUrls.php', $repo . '/web/inc/PrismaPayUrls.php');
$add('inc/PublicWebMutationAuthorization.php', $repo . '/web/inc/PublicWebMutationAuthorization.php');
$add('inc/payMeta.php', $sourceRoot . '/inc/payMeta.php');
 
// Dependències PHP i plantilles revisades: font única WEB, paquet privat PAY.
// Cap altre fitxer del WEB públic ni de codi-drive es copia automàticament.
$supportRoot = $repo . '/web/checkout-support';
if (!is_dir($supportRoot)) {
    throw new RuntimeException('MISSING_CANONICAL_CHECKOUT_SUPPORT');
}
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($supportRoot, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->isLink()) {
        throw new RuntimeException('UNSAFE_CANONICAL_CHECKOUT_SUPPORT_ENTRY');
    }
    $relative = substr($file->getPathname(), strlen($supportRoot) + 1);
    $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
    if (preg_match('#^(?:[A-Za-z0-9._-]+/)*[A-Za-z0-9._-]+\\.php$#D', $relative) !== 1) {
        throw new RuntimeException('UNEXPECTED_CANONICAL_SUPPORT_FILE');
    }
    $add($relative, $file->getPathname());
}


$errors = [];
$hashes = [];
foreach ($files as $target => $source) {
    $real = realpath($source);
    if (!is_string($real) || !is_file($real) || is_link($source)
        || !str_starts_with($real, $repo . '/web/')
            && !str_starts_with($real, $repo . '/sif/checkout-legacy/')) {
        $errors[] = 'MISSING_OR_UNSAFE_SOURCE: ' . $target;
        continue;
    }
    $digest = hash_file('sha256', $real);
    if (!is_string($digest)) {
        $errors[] = 'UNREADABLE_SOURCE: ' . $target;
        continue;
    }
    $hashes[$target] = ['source' => substr($real, strlen($repo) + 1), 'sha256' => $digest];
}
ksort($hashes);
if ($errors !== []) {
    fwrite(STDERR, json_encode(['ok' => false, 'errors' => $errors], JSON_PRETTY_PRINT) . PHP_EOL);
    exit(1);
}
$opts = getopt('', ['check', 'output:']);
if (isset($opts['check']) || !isset($opts['output'])) {
    echo json_encode([
        'ok' => true, 'operation' => 'inspect_only', 'copied' => false,
        'source_files' => count($files), 'codi_drive_dependencies' => 0,
        'deploy_ready' => false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

$output = $opts['output'];
$absoluteUnix = is_string($output) && str_starts_with($output, '/');
$absoluteWindows = DIRECTORY_SEPARATOR === '\\' && is_string($output)
    && preg_match('~^[A-Za-z]:[\\\\/]~', $output) === 1;
$parts = is_string($output)
    ? explode('/', str_replace('\\', '/', $output))
    : [];
if (!is_string($output) || $output === '' || (!$absoluteUnix && !$absoluteWindows)
    || str_contains($output, "\0")
    || in_array('..', $parts, true) || in_array('.', $parts, true)) {
    fwrite(STDERR, "OUTPUT_MUST_BE_SAFE_ABSOLUTE_PATH\n");
    exit(2);
}
$output = rtrim($output, '/\\');
$parent = realpath(dirname($output));
$repositoryNorm = rtrim(str_replace('\\', '/', $repo), '/');
$parentNorm = $parent === false ? '' : rtrim(str_replace('\\', '/', $parent), '/');
$base = basename($output);
if ($parent === false || is_dir($output) || is_link($output)
    || $parentNorm === $repositoryNorm
    || str_starts_with($parentNorm . '/', $repositoryNorm . '/')
    || dirname($parent) === $parent
    || $output === '' || $base === '' || str_starts_with($base, '.')) {
    fwrite(STDERR, "OUTPUT_MUST_NOT_EXIST_AND_MUST_BE_OUTSIDE_REPOSITORY\n");
    exit(2);
}
umask(0077);
$temporary = $output . '.stage-' . bin2hex(random_bytes(6));
if (!mkdir($temporary, 0700)) {
    throw new RuntimeException('CANNOT_CREATE_PRIVATE_STAGE');
}
$cleanup = static function (string $root) use (&$cleanup): void {
    if (!is_dir($root)) return;
    foreach (scandir($root) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = $root . '/' . $entry;
        if (is_dir($path) && !is_link($path)) $cleanup($path);
        else unlink($path);
    }
    rmdir($root);
};
try {
    foreach ($hashes as $target => $meta) {
        $destination = $temporary . '/' . $target;
        $directory = dirname($destination);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('CANNOT_CREATE_PAY_SUBDIRECTORY: ' . $target);
        }
        $source = $repo . '/' . $meta['source'];
        if (!copy($source, $destination) || !chmod($destination, 0600)
            || !hash_equals($meta['sha256'], (string) hash_file('sha256', $destination))) {
            throw new RuntimeException('PAY_STAGE_COPY_MISMATCH: ' . $target);
        }
    }
    $manifest = [
        'schema' => 'prisma-pay-checkout-stage-v1',
        'kind' => 'partial_source_overlay',
        'deploy_ready' => false,
        'files' => $hashes,
        'missing_external_dependencies_must_be_checked' => true,
        'no_credentials_or_database_export' => true,
    ];
    $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || file_put_contents($temporary . '/.pay-stage-manifest.json', $json . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('PAY_STAGE_MANIFEST_FAILED');
    }
    if (!rename($temporary, $output)) {
        throw new RuntimeException('PAY_STAGE_ATOMIC_RENAME_FAILED');
    }
} catch (Throwable $e) {
    $cleanup($temporary);
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
echo json_encode([
    'ok' => true, 'operation' => 'stage_created', 'path' => $output,
    'copied_files' => count($hashes), 'deploy_ready' => false,
    'next' => 'Complete private legacy dependencies; then run preflight and E2E in DEV/PRE',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
