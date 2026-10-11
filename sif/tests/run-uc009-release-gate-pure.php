<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\AeatReleaseGate;
use Prisma\Sif\Aeat\SoapTransport;

/**
 * Self-contained, no MySQL/network/certificate fixture required:
 * php sif/tests/run-uc009-release-gate-pure.php
 */
$base = sys_get_temp_dir() . '/uc009-release-layout-' . bin2hex(random_bytes(8));
$flat = $base . '/flat';
$nested = $base . '/nested';
$endpoint = SoapTransport::PRODUCTION_ENDPOINT;
$releaseId = 'UC009-20261010-TEST';
$passed = 0;
$failed = 0;

function makeDir(string $dir): void
{
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new \RuntimeException('Could not create private fixture directory.');
    }
}

function makeGateFile(string $path, string $endpoint, string $releaseId, bool $approved = true): void
{
    file_put_contents($path, json_encode([
        'schema' => 'sif-aeat-production-release/v1',
        'approved' => $approved,
        'environment' => 'production',
        'endpoint' => $endpoint,
        'release_id' => $releaseId,
    ], JSON_THROW_ON_ERROR));
    if (PHP_OS_FAMILY !== 'Windows') {
        chmod($path, 0600);
    }
}

function fixtureTest(string $name, bool $expected, callable $actual): void
{
    global $passed, $failed;
    try {
        $result = $actual();
        if ($result !== $expected) {
            throw new \RuntimeException('Unexpected release-gate decision.');
        }
        echo '[PASS] ' . $name . "\n";
        $passed++;
    } catch (\Throwable $error) {
        echo '[FAIL] ' . $name . ': ' . $error->getMessage() . "\n";
        $failed++;
    }
}

function allowed(string $file, string $runtimeRoot, string $releaseId, string $endpoint): bool
{
    $gate = new AeatReleaseGate('production', true, $releaseId, $file, $runtimeRoot);
    try {
        $gate->assertProductionAllowed($endpoint);
        return true;
    } catch (\RuntimeException $error) {
        if ($error->getMessage() !== 'AEAT production release gate is closed.') {
            throw $error;
        }
        return false;
    }
}

function purgeFixture(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
    } elseif (is_dir($path)) {
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                purgeFixture($path . '/' . $entry);
            }
        }
        rmdir($path);
    }
}

try {
    foreach ([
        "$flat/private/config", "$flat/public", "$flat/src",
        "$nested/sif/public", "$nested/private/config", "$nested/sif/src",
    ] as $dir) {
        makeDir($dir);
    }
    $flatGate = "$flat/private/config/release.json";
    $flatPublicGate = "$flat/public/release.json";
    $flatSourceGate = "$flat/src/release.json";
    $nestedGate = "$nested/private/config/release.json";
    $nestedPublicGate = "$nested/sif/public/release.json";
    foreach ([$flatGate, $flatPublicGate, $flatSourceGate, $nestedGate, $nestedPublicGate] as $path) {
        makeGateFile($path, $endpoint, $releaseId);
    }

    fixtureTest('flat PAY private location is accepted', true,
        fn (): bool => allowed($flatGate, $flat, $releaseId, $endpoint));
    fixtureTest('nested PAY parent private location is accepted', true,
        fn (): bool => allowed($nestedGate, "$nested/sif", $releaseId, $endpoint));
    fixtureTest('flat PAY public location is denied', false,
        fn (): bool => allowed($flatPublicGate, $flat, $releaseId, $endpoint));
    fixtureTest('nested PAY public location is denied', false,
        fn (): bool => allowed($nestedPublicGate, "$nested/sif", $releaseId, $endpoint));
    fixtureTest('flat PAY source code location is denied', false,
        fn (): bool => allowed($flatSourceGate, $flat, $releaseId, $endpoint));
    fixtureTest('wrong release identifier is denied', false,
        fn (): bool => allowed($flatGate, $flat, $releaseId . '-WRONG', $endpoint));
    fixtureTest('wrong expected endpoint is denied', false,
        fn (): bool => allowed($flatGate, $flat, $releaseId, $endpoint . '/wrong'));
    fixtureTest('fromConfig constructor remains backwards compatible', true,
        fn (): bool => AeatReleaseGate::fromConfig([
            'production_enabled' => true,
            'release_id' => $releaseId,
            'release_gate_file' => $flatGate,
        ], 'production')->releaseId() === $releaseId);
    makeGateFile($flatGate, $endpoint, $releaseId, false);
    fixtureTest('revocation closes already configured gate', false,
        fn (): bool => allowed($flatGate, $flat, $releaseId, $endpoint));
    makeGateFile($flatGate, $endpoint, $releaseId);

    if (PHP_OS_FAMILY !== 'Windows') {
        chmod($flatGate, 0644);
        fixtureTest('world-readable release approval is denied', false,
            fn (): bool => allowed($flatGate, $flat, $releaseId, $endpoint));
        chmod($flatGate, 0600);
        $link = "$flat/private/config/release-link.json";
        if (!symlink($flatGate, $link)) {
            throw new \RuntimeException('Symlink test could not be prepared.');
        }
        fixtureTest('symlink to private release approval is denied', false,
            fn (): bool => allowed($link, $flat, $releaseId, $endpoint));
    }

    makeDir("$flat/.git");
    fixtureTest('private file in Git working tree is denied', false,
        fn (): bool => allowed($flatGate, $flat, $releaseId, $endpoint));
    purgeFixture("$flat/.git");
    fixtureTest('private file accepted again after Git marker removed', true,
        fn (): bool => allowed($flatGate, $flat, $releaseId, $endpoint));

    $invalidFile = "$flat/private/config/invalid.json";
    file_put_contents($invalidFile, '{malformed');
    if (PHP_OS_FAMILY !== 'Windows') {
        chmod($invalidFile, 0600);
    }
    fixtureTest('malformed release approval is denied', false,
        fn (): bool => allowed($invalidFile, $flat, $releaseId, $endpoint));
} finally {
    purgeFixture($base);
}

echo "UC-009 release gate isolated: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed >= 12 ? 0 : 1);
