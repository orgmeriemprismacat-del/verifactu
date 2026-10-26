<?php

require dirname(__DIR__) . '/scripts/lib/Uc008EvidenceContract.php';

$now = new DateTimeImmutable('2026-10-18T12:00:00+02:00');
$sha = str_repeat('a', 40);
$time = '2026-10-18T11:59:00+02:00';
$bridgeNames = [
    'environment_not_production', 'internal_url_configured', 'internal_signed_path_exact',
    'internal_key_id_configured', 'internal_credential_strength', 'panel_url_configured',
    'panel_path_exact', 'panel_key_id_configured', 'panel_credential_strength',
    'internal_client_contract', 'panel_launch_contract', 'same_origin_surface_contract',
];
$pre = [
    'executed_at' => $time, 'runtime_git_revision' => $sha, 'expected_git_revision' => $sha,
    'checks' => [
        'runtime_git_revision_valid' => true,
        'expected_git_revision_valid' => true,
        'runtime_git_revision_matches_expected' => true,
    ],
];
$menu = [
    'checked_at' => $time, 'existing_target_count' => 1,
    'bridge' => [
        'scope' => 'uc-008-intranet-bridge-contract', 'ok' => true,
        'checked_at' => $time,
        'environment' => 'preproduction', 'internal_host' => 'pay-pre.prisma.cat',
        'panel_host' => 'pay-pre.prisma.cat', 'read_only' => true,
        'production_authorized' => false,
        'checks' => array_fill_keys($bridgeNames, true),
    ],
];
$manager = ['verified_at' => $time];
$cases = [];
$cases['positive contract only (not real PRE evidence)'] = [$pre, $menu, $manager, $sha, '86400', null];
$mutate = static function (string $name, callable $cb, ?string $failedKey = null) use (&$cases, $pre, $menu, $manager, $sha): void {
    $p = $pre; $m = $menu; $e = $manager; $expected = $sha;
    $cb($p, $m, $e, $expected);
    $cases[$name] = [$p, $m, $e, $expected, '86400', $failedKey];
};
$mutate('no bridge', static function (&$p, &$m) { unset($m['bridge']); }, 'menu_bridge_ok');
$mutate('wrong host', static function (&$p, &$m) { $m['bridge']['internal_host'] = 'pay.prisma.cat'; }, 'menu_bridge_hosts_preproduction');
$mutate('wrong panel host', static function (&$p, &$m) { $m['bridge']['panel_host'] = 'pay.prisma.cat'; }, 'menu_bridge_hosts_preproduction');
$mutate('unverified signed path', static function (&$p, &$m) { $m['bridge']['checks']['internal_signed_path_exact'] = false; }, 'menu_bridge_internal_signed_path_exact');
$mutate('bridge not PRE', static function (&$p, &$m) { $m['bridge']['environment'] = 'test'; }, 'menu_bridge_preproduction');
$mutate('bridge may write', static function (&$p, &$m) { $m['bridge']['read_only'] = false; }, 'menu_bridge_read_only');
$mutate('unexpected production authorization', static function (&$p, &$m) { $m['bridge']['production_authorized'] = true; }, 'menu_bridge_no_production_authorization');
$mutate('stale PRE evidence', static function (&$p) { $p['executed_at'] = '2026-10-16T00:00:00+02:00'; }, 'preproduction_evidence_fresh');
$mutate('stale menu', static function (&$p, &$m) { $m['checked_at'] = '2026-10-16T00:00:00+02:00'; }, 'menu_evidence_fresh');
$mutate('stale bridge with fresh menu', static function (&$p, &$m) { $m['bridge']['checked_at'] = '2026-10-16T00:00:00+02:00'; }, 'menu_bridge_evidence_fresh');
$mutate('bridge without timestamp', static function (&$p, &$m) { unset($m['bridge']['checked_at']); }, 'menu_bridge_evidence_fresh');
$mutate('stale manager', static function (&$p, &$m, &$e) { $e['verified_at'] = '2026-10-16T00:00:00+02:00'; }, 'manager_evidence_fresh');
$mutate('future timestamp', static function (&$p) { $p['executed_at'] = '2026-10-18T12:06:00+02:00'; }, 'preproduction_evidence_fresh');
$mutate('normalized invalid second rejected', static function (&$p) { $p['executed_at'] = '2026-10-18T11:58:60+02:00'; }, 'preproduction_evidence_fresh');
$mutate('normalized impossible day rejected', static function (&$p) { $p['executed_at'] = '2026-10-32T11:59:00+02:00'; }, 'preproduction_evidence_fresh');
$mutate('natural language date rejected', static function (&$p) { $p['executed_at'] = 'tomorrow'; }, 'preproduction_evidence_fresh');
$mutate('bad revision', static function (&$p) { $p['runtime_git_revision'] = str_repeat('b', 40); }, 'preproduction_revisions_match');
$mutate('external expected revision mismatch', static function (&$p, &$m, &$e, &$expected) { $expected = str_repeat('b', 40); }, 'preproduction_revisions_match');
$mutate('external expected revision missing', static function (&$p, &$m, &$e, &$expected) { $expected = ''; }, 'expected_revision_configured');
$mutate('revision check missing', static function (&$p) { unset($p['checks']['expected_git_revision_valid']); }, 'preproduction_runtime_revision_checks');
$mutate('invalid duplicate count string', static function (&$p, &$m) { $m['existing_target_count'] = '1'; }, 'menu_unique_target_strict');
$mutate('invalid duplicate count integer', static function (&$p, &$m) { $m['existing_target_count'] = 2; }, 'menu_unique_target_strict');
$mutate('wrong scope', static function (&$p, &$m) { $m['bridge']['scope'] = 'invalid'; }, 'menu_bridge_scope_valid');

$passed = 0;
$failed = 0;
foreach ($cases as $name => [$p, $m, $e, $expected, $age, $expectedFail]) {
    $result = Uc008EvidenceContract::checks($p, $m, $e, $expected, $age, $now);
    $ok = $expectedFail === null
        ? !in_array(false, $result, true)
        : (($result[$expectedFail] ?? null) === false && in_array(false, $result, true));
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? $passed++ : $failed++;
}
echo "{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
