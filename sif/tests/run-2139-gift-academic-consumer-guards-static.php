<?php
declare(strict_types=1);

// #2139: every academic availability barrier must also recognise the explicit
// INSC CURS='R' marker, independent of TIPUS_INSC and free-text observations.
$root = dirname(__DIR__, 2);
$read = static function (string $path) use ($root): string {
    $text = file_get_contents($root . '/' . $path);
    if ($text === false) {
        throw new RuntimeException("Cannot read " . $path);
    }
    return $text;
};
$checks = [];
foreach ([
    'intranet/app/Intranet.php' => 47,
    'intranet/app/IntranetProva.php' => 45,
    'web/app/inc/ExistingCoursePaymentAccess.php' => 3,
    'web/app/inc/Uc106VerifiedCampusAccess.php' => 1,
] as $path => $minimum) {
    $source = $read($path);
    $guards = preg_match_all("/UPPER\\(COALESCE\\((i|inscripcions)\\.\\x60INSC CURS\\x60, ''\\)\\) <> 'R' AND UPPER\\(COALESCE\\(\\1\\.TIPUS_INSC, ''\\)\\) <> 'R' AND UPPER\\(COALESCE\\(\\1\\.OBSERVACIONS, ''\\)\\) NOT LIKE '%CURS REGAL%'/", $source);
    $checks[$path . ': explicit marker on every existing gift guard'] =
        $guards >= $minimum && $guards === substr_count($source, 'g.USAT =');
}
$pay = 'sif/private/checkout-release/';
$manifest = json_decode($read($pay . 'release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$hashes = array_column($manifest['files'], 'sha256', 'path');
foreach (['inc/ExistingCoursePaymentAccess.php', 'inc/Uc106VerifiedCampusAccess.php'] as $path) {
    $content = $read($pay . $path);
    $checks[$path . ': mirror and manifest'] = $read('web/app/' . $path) === $content
        && ($hashes[$path] ?? '') === hash('sha256', $content);
}
$source = $read('sif/src/Service/GiftRedemptionOrchestrator.php');
$guard = strpos($source, 'Gift consumption is not confirmed for this enrollment');
$write = strpos($source, '$this->legacyReconciler->reconcile(');
$checks['SIF confirmed before legacy USAT write'] = $guard !== false && $write !== false
    && $guard < $write && str_contains($source, "['fund_movement_uuid']")
    && str_contains($source, "['uuid_operation']") && str_contains($source, "['uuid_entitlement']")
    && str_contains($source, 'inTransaction()');
$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}
echo count($checks) - $failed . ' PASS / ' . $failed . ' FAIL' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
