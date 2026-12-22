<?php

declare(strict_types=1);

/**
 * UC-096: static, read-only regression guard against an unsafe legacy cutover.
 * This is NOT a grant test and a PASS is NOT authorization to enable UC-096.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "UC096 audit must run in CLI\n");
    exit(2);
}

$repoRoot = getenv('UC096_REPO_ROOT') ?: dirname(__DIR__, 3);
$repoRoot = realpath($repoRoot);
if ($repoRoot === false) {
    fwrite(STDERR, "UC096 repo root unavailable\n");
    exit(2);
}

$failed = 0;
$passed = 0;
echo "UC096 inspected repository root: {$repoRoot}\n";
$read = static function (string $path) use ($repoRoot): string {
    $content = @file_get_contents($repoRoot . '/' . $path);
    if (!is_string($content)) {
        throw new RuntimeException('Required repository source unavailable: ' . $path);
    }
    return $content;
};
$assert = static function (bool $condition, string $label) use (&$failed, &$passed): void {
    if ($condition) {
        $passed++;
        echo "PASS " . $label . "\n";
    } else {
        $failed++;
        echo "FAIL " . $label . "\n";
    }
};

try {
    $endpoint = $read('sif/public/api/debt-claims/manage.php');
    $lifecycle = $read('sif/src/Service/DebtClaimLifecycleService.php');
    $policy = $read('sif/src/Service/DebtClaimPolicy.php');

    $prefix = substr($endpoint, 0, 650);
    $position503 = strpos($prefix, 'http_response_code(503);');
    $positionReturn = strpos($prefix, 'return;');
    $positionRequire = strpos($endpoint, "require dirname(__DIR__, 3) . '/src/autoload.php';");
    $assert(
        $position503 !== false && $positionReturn !== false
        && $positionRequire !== false
        && $position503 < $positionReturn
        && $positionReturn < $positionRequire,
        'UC-012 management HTTP 503 and return precede dependencies'
    );
    $assert(
        str_contains($endpoint, "['extension_guard_mode'] ?? 'BLOCK'")
        && str_contains($endpoint, "if (\$extensionGuardMode !== 'LEGACY_NONE')"),
        'Dormant UC-012 extension guard defaults to BLOCK'
    );
    $assert(
        str_contains($policy, 'if ($extensionActive)')
        && str_contains($policy, "'EXTENSION_ACTIVE'"),
        'UC-012 policy includes active-extension veto'
    );

    // This caller-supplied flag is a recorded unresolved dependency, not a
    // positive safety check and never proof of an authoritative UC-096 grant.
    $unverifiedFlag = str_contains($lifecycle, "\$input['extension_active'] ?? false");
    echo ($unverifiedFlag ? 'GAP' : 'REVIEW')
        . ' UC-012 extension source requires authoritative SIF confirmation' . "\n";

    foreach ([
        'intranet/ajax/facturacio/updDadesBaixesSegonaSetmana.php',
        'intranet/ajax/facturacio/buscarRegistresBaixesSegonaSetmana.php',
        'intranet/js/facturacio-baixes-segona-setmana.js',
    ] as $legacyPath) {
        $assert(
            !is_file($repoRoot . '/' . $legacyPath),
            'Unsafe legacy second-week component has not been promoted: ' . $legacyPath
        );
    }

    echo 'UC-096 readiness: NO-GO (deadline policy, authoritative registry, '
        . 'concurrent grant/cancellation and environment tests absent)'
        . "\n";
    echo "Static safety assertions: {$passed} PASS / {$failed} FAIL\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL UC096 audit could not inspect source: ' . $error->getMessage() . "\n");
    exit(2);
}

exit($failed === 0 ? 0 : 1);
