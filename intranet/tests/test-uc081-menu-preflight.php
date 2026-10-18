<?php
declare(strict_types=1);

/** No DB, network, menu mutation or live environment is used by this test. */
require_once dirname(__DIR__) . '/SifIncidentMenuPreflight.php';

$passed = 0;
$failed = [];
function uc081Check(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        ++$passed;
        echo 'PASS: ' . $name . PHP_EOL;
    } else {
        $failed[] = $name;
        fwrite(STDERR, 'FAIL: ' . $name . PHP_EOL);
    }
}
function uc081Throws(callable $fn): bool
{
    try {
        $fn();
    } catch (InvalidArgumentException $ignored) {
        return true;
    }
    return false;
}

foreach (['production', 'preproduction', 'test', 'dev', '', 'unknown'] as $environment) {
    uc081Check('Reject environment ' . $environment, !SifIncidentMenuPreflight::permitsEnvironment($environment));
}
uc081Check('DEV exact environment accepted for diagnostic', SifIncidentMenuPreflight::permitsEnvironment('development'));

$exact = ['id' => 10, 'url' => '/sif-verifactu.php', 'roles' => 'A'];
$other = ['id' => 22, 'url' => '/sif-registres-aeat.php', 'roles' => 'B'];
$absent = SifIncidentMenuPreflight::report(0, [], [$other], false);
uc081Check('Target absent not ready', $absent['status'] === 'TARGET_ABSENT' && $absent['menu_ready'] === false);
uc081Check('Empty menu is an inventory, not a GO', $absent['ok'] === true && !$absent['production_authorized']);

$present = SifIncidentMenuPreflight::report(1, [$exact], [$other], false);
uc081Check('Existing target still requires RBAC/menu validation', $present['status'] === 'TARGET_PRESENT_PENDING_MENU_AND_SESSION_VALIDATION');
uc081Check('Existing target does not enable flags or runtime', !$present['activation_authorized'] && !$present['runtime_verified']);
uc081Check('Exact URL comes from canonical page', $present['target_url'] === '/sif-verifactu.php');

$duplicate = SifIncidentMenuPreflight::report(2, [$exact, $exact], [], false);
uc081Check('Duplicate URL is explicitly classified', $duplicate['status'] === 'DUPLICATE_TARGET_URL' && $duplicate['exact_target_count'] === 2);
$threeOrMore = SifIncidentMenuPreflight::report(14, [$exact, $exact, $exact], [], false);
uc081Check('Exact count not silently capped at 3', $threeOrMore['exact_target_count'] === 14);

$many = array_fill(0, 100, $other);
$limited = SifIncidentMenuPreflight::report(1, [$exact], $many, true);
uc081Check('Truncation is explicit', $limited['status'] === 'CANDIDATES_TRUNCATED' && $limited['candidates_truncated']);
$dupLimited = SifIncidentMenuPreflight::report(2, [$exact, $exact], $many, true);
uc081Check('Duplicates take precedence over scan limits', $dupLimited['status'] === 'DUPLICATE_TARGET_URL');
uc081Check('Invalid negative counts fail closed', uc081Throws(static fn () => SifIncidentMenuPreflight::report(-1, [], [], false)));
uc081Check('Inconsistent match details fail closed', uc081Throws(static fn () => SifIncidentMenuPreflight::report(1, [], [], false)));
uc081Check('Missing truncation sentinel fails closed', uc081Throws(static fn () => SifIncidentMenuPreflight::report(0, [], [], true)));
uc081Check('Oversize candidate scan fails closed', uc081Throws(static fn () => SifIncidentMenuPreflight::report(0, [], array_fill(0, 101, $other), false)));

$script = (string) file_get_contents(dirname(__DIR__) . '/scripts/uc081-menu-preflight.php');
uc081Check('CLI refuses web invocation', str_contains($script, "PHP_SAPI !== 'cli'"));
uc081Check('CLI uses canonical restricted reader', str_contains($script, "require_once dirname(__DIR__) . '/ConnexioIntranet.php'")
    && str_contains($script, '$connection->prepare(')
    && !str_contains($script, '$connection->connexio->prepare('));
uc081Check('CLI does not contain menu writes', !preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP)\s+(?:INTO|TABLE|apartats)\b/i', $script));
uc081Check('Failure does not print raw error details', !str_contains($script, '$exception->getMessage()'));

printf("UC081 menu diagnostic unit/structural: %d PASS, %d FAIL\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
