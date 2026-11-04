<?php
declare(strict_types=1);

/**
 * CLI-only read-only audit of the Intranet public/private cutover.
 *
 * Usage: php intranet/tools/audit-physical-layout.php
 * No network, DB, secrets or writes. Exit 2 when public mirrors are missing.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$public = $root . '/public';
$sourceGroups = ['css', 'js', 'img', 'ajax', 'templates', 'inc'];
$result = [
    'audit' => 'INTRANET_PHYSICAL_LAYOUT_V1',
    'root' => 'intranet/',
    'document_root' => 'intranet/public/',
    'source_groups' => [],
    'root_php' => ['total' => 0, 'public_mirrors' => 0, 'without_gateway' => []],
    'unmirrored_public_assets' => [],
    'private_code_mirrored_in_public' => [],
    'status' => 'STAGING_NO_GO',
];

$files = static function (string $dir): array {
    if (!is_dir($dir)) {
        return [];
    }
    $found = [];
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iter as $item) {
        if ($item->isFile()) {
            $found[] = substr($item->getPathname(), strlen($dir) + 1);
        }
    }
    sort($found, SORT_STRING);
    return $found;
};

foreach ($sourceGroups as $group) {
    $items = $files($root . '/' . $group);
    $mirrored = [];
    $missing = [];
    $changed = [];
    foreach ($items as $relative) {
        $source = $root . '/' . $group . '/' . $relative;
        $target = $public . '/' . $group . '/' . $relative;
        if (!is_file($target)) {
            $missing[] = $relative;
        } elseif (hash_file('sha256', $source) !== hash_file('sha256', $target)) {
            $changed[] = $relative;
        } else {
            $mirrored[] = $relative;
        }
    }
    $result['source_groups'][$group] = [
        'source_count' => count($items),
        'identical_mirrors' => count($mirrored),
        'different_mirrors' => $changed,
        'missing_public_mirrors' => $missing,
    ];
    if (in_array($group, ['css', 'js', 'img'], true)) {
        foreach ($missing as $item) {
            $result['unmirrored_public_assets'][] = $group . '/' . $item;
        }
    }
}

foreach (glob($root . '/*.php') ?: [] as $file) {
    ++$result['root_php']['total'];
    $base = basename($file);
    if (is_file($public . '/' . $base)) {
        ++$result['root_php']['public_mirrors'];
    } elseif (preg_match('/^[a-z][A-Za-z0-9-]*\\.php$/D', $base)) {
        $result['root_php']['without_gateway'][] = $base;
    }
}
sort($result['root_php']['without_gateway'], SORT_STRING);

foreach (['inc', 'templates', 'config', 'database', 'tests', 'tools', 'app'] as $private) {
    if (is_dir($public . '/' . $private)) {
        $result['private_code_mirrored_in_public'][] = $private . '/';
    }
}
foreach (['Intranet.php', 'ConnexioIntranet.php', 'ConnexioWeb.php', 'Usuari.php', 'Text.php'] as $private) {
    if (is_file($public . '/' . $private)) {
        $result['private_code_mirrored_in_public'][] = $private;
    }
}

$failures = count($result['unmirrored_public_assets'])
    + count($result['private_code_mirrored_in_public']);
$result['blocking_findings'] = $failures;
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;
exit($failures === 0 ? 0 : 2);
