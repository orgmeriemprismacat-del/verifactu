<?php
declare(strict_types=1);

/**
 * Isolated regression of the actual source-inventory block.
 * This runs on temporary files only; never touches fiscal databases.
 */
$source = (string) file_get_contents(__DIR__ . '/../scripts/validate-consolidated-main.php');
$start = strpos($source, '$legacyCheckoutFiles = [];');
$endMarker = '$phpFiles = array_merge($phpFiles, $legacyCheckoutFiles);';
$end = strpos($source, $endMarker, $start === false ? 0 : $start);
if ($start === false || $end === false) {
    throw new RuntimeException('Expected source-inventory block was not found');
}
$block = substr($source, $start, $end - $start + strlen($endMarker));
$root = sys_get_temp_dir() . '/sif-checkout-regression-' . bin2hex(random_bytes(8));
$expected = [];
foreach (['web-actual', 'pay-prisma-cat-canvis-verifactu'] as $surface) {
    foreach (['pagina_efectuar_pagament_grup_automatic.php', 'realitzaPagamentGrupAutomatic.php'] as $filename) {
        $expected[] = "$root/codi-drive/$surface/$filename";
    }
}
try {
    foreach ($expected as $path) {
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) {
            throw new RuntimeException('Could not prepare fixture');
        }
        file_put_contents($path, "<?php\n");
    }
    $assert = static function (bool $value, string $message): void {
        if (!$value) {
            throw new RuntimeException($message);
        }
    };
    $test = static function () use ($block, $root): array {
        $repoRoot = $root;
        $phpFiles = [];
        $report = ['checks' => []];
        eval($block);
        return [$report['checks']['legacy_checkout_sources_present'] ?? null, $phpFiles];
    };
    [$present, $paths] = $test();
    $assert($present === true, 'Four present source files must pass');
    $assert($paths === $expected, 'Every expected source must be included in lint inventory');
    foreach ($expected as $missing) {
        unlink($missing);
        [$present, $paths] = $test();
        $assert($present === false, 'Missing reference file must fail closed: ' . basename($missing));
        $assert($paths === $expected, 'Missing reference still belongs in lint inventory');
        file_put_contents($missing, "<?php\n");
    }
    echo "PASS: complete source inventory and four missing-file cases\n";
} finally {
    foreach ($expected as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    foreach (['web-actual', 'pay-prisma-cat-canvis-verifactu'] as $surface) {
        @rmdir("$root/codi-drive/$surface");
    }
    @rmdir("$root/codi-drive");
    @rmdir($root);
}
