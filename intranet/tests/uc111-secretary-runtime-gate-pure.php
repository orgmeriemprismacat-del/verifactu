<?php

declare(strict_types=1);
require dirname(__DIR__) . '/NoviceSecretaryRuntimeGate.php';

$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$passed;
};
foreach (['development', 'test', 'preproduction', 'production', '', 'local', 'prod', 'DEVELOPMENT'] as $env) {
    foreach ([false, true] as $enabled) {
        foreach ([false, true] as $qualified) {
            foreach ([false, true] as $productionEnabled) {
                $expected = $enabled && $qualified
                    && (in_array($env, ['development', 'test', 'preproduction'], true)
                        || ($env === 'production' && $productionEnabled));
                $check(NoviceSecretaryRuntimeGate::enabled($env, $enabled, $qualified, $productionEnabled)
                    === $expected, 'explicit gate matrix');
            }
        }
    }
}
$vars = [
    'SIF_ENV' => 'development',
    'SIF_NOVICE_SECRETARY_DECISION_ENABLED' => '1',
    'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED' => '1',
    'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED' => '0',
];
$previous = [];
foreach ($vars as $key => $value) {
    $previous[$key] = getenv($key);
    putenv($key . '=' . $value);
}
try {
    $check(NoviceSecretaryRuntimeGate::fromEnvironment(), 'two explicit gates allow prequalified DEV only');
    putenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=0');
    $check(!NoviceSecretaryRuntimeGate::fromEnvironment(), 'cutover qualification must remain OFF by default');
    putenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=1');
    putenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED=TRUE');
    $check(!NoviceSecretaryRuntimeGate::fromEnvironment(), 'non-exact truthy values refused');
    putenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED=1');
    putenv('SIF_ENV=production');
    $check(!NoviceSecretaryRuntimeGate::fromEnvironment(), 'production third gate required');
    putenv('SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED=1');
    $check(NoviceSecretaryRuntimeGate::fromEnvironment(), 'production explicitly gated');
} finally {
    foreach ($previous as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
echo "UC111 Secretaria runtime gate: {$passed} PASS / 0 FAIL; no DB, HTTP or SMTP.\n";
