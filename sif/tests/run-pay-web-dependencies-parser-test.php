<?php

declare(strict_types=1);

// Pure fixture test of the production PAY dependency loader. Never loads
// application runtime, network, configuration secrets, database or PHP packages.
if (PHP_SAPI !== 'cli') exit(2);
$root = dirname(__DIR__);
$source = $root . '/config/pay-web-dependencies.php';
$production = require $source;
$required = [
    'inc/RedsysGroupIntentSourceIdGuard.php',
    'inc/PayGroupReturnContext.php',
    'inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php',
    'js1619773569/pay-group-return.js',
    'js1619773569/pay-course-return.js',
    'inc/PayPackReturnContext.php',
    'inc/PayPackStatusClient.php',
    'ajax/consultar_estat_pagament_pack.php',
    'respostaPagamentPack.php',
    'js1619773569/pay-pack-return.js',
];
foreach ($required as $item) {
    if (!in_array($item, $production, true)) {
        throw new RuntimeException('Missing production PAY return dependency');
    }
}
$dir = sys_get_temp_dir() . '/pay-web-deps-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Could not prepare isolated fixture');
$passes = 0;
$failures = [];
try {
    if (!copy($source, $dir . '/pay-web-dependencies.php')) {
        throw new RuntimeException('Could not copy dependency loader');
    }
    $load = static function (array $data) use ($dir): array {
        file_put_contents($dir . '/pay-web-dependencies.json', json_encode($data, JSON_THROW_ON_ERROR));
        return require $dir . '/pay-web-dependencies.php';
    };
    $allowed = [
        ['inc/PayGroupReturnContext.php', 'js1619773569/pay-group-return.js'],
        ['inc/PayCourseReturnContext.php', 'js1619773569/pay-course-return.js'],
        ['inc/PayPackReturnContext.php', 'js1619773569/pay-pack-return.js'],
        ['inc/RedsysGroupIntentSourceIdGuard.php', 'inc/PayGroupStatusClient.php'],
    ];
    foreach ($allowed as $values) {
        try {
            if ($load($values) !== $values) throw new RuntimeException('Allowed dependency changed');
            ++$passes;
        } catch (Throwable $e) { $failures[] = 'expected allowed input rejected'; }
    }
    foreach ([
        ['js1619773569/other.js'],
        ['js1619773569/other.min.js'],
        ['../private/secret.php'],
        ['/public/endpoint.php'],
        ['//absolute/endpoint.php'],
        ['inc//empty/path.php'],
        ['inc/nested/../unsafe.php'],
        ['inc\\\\windows.php'],
        ['inc/.hidden.php'],
        ['inc/../../private/foo.php'],
        ['inc/class.php', 42],
        ['inc/foo.php', 'ajax/invalid.json'],
    ] as $values) {
        try {
            $load($values);
            $failures[] = 'unsafe dependency accepted';
        } catch (RuntimeException $expected) { ++$passes; }
    }
} finally {
    @unlink($dir . '/pay-web-dependencies.json');
    @unlink($dir . '/pay-web-dependencies.php');
    @rmdir($dir);
}
echo json_encode([
    'scope' => 'PAY_WEB_DEPENDENCY_PARSER_NO_DB_NO_NETWORK',
    'passed' => $passes,
    'failed' => count($failures),
    'failures' => $failures,
    'production_entries_checked' => count($required),
    'environment_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failures === [] && $passes === 16 ? 0 : 1);
