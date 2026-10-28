<?php

declare(strict_types=1);
// Actual session/helper in a local CLI process. This does not certify HTTP,
// browser cookies, Intranet SSO or the hosting configuration.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\LegacyDivergencePanel;

session_save_path(sys_get_temp_dir());
$session = new IncidentPanelSession('UC053TEST');
$session->start();
$pass = $fail = 0;
$check = static function (bool $ok, string $label) use (&$pass, &$fail): void { $ok ? $pass++ : $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL; };
$reject = static function (callable $call, int $status, string $label) use ($check): void {
    try { $call(); $check(false, $label); } catch (SifException $e) { $check($e->getCode() === $status, $label); }
};
$config = ['env' => 'test'];
$actor = ['actor_id' => 'operator', 'roles' => ['READ'], 'authenticated_at' => time()];
$reject(fn() => LegacyDivergencePanel::authorize($config, $session), 401, 'no session cannot enter investigation');
$_SESSION['sif_incident_panel_actor'] = $actor;
$check(LegacyDivergencePanel::authorize($config, $session) === $actor, 'fresh authenticated server session is accepted');
foreach (['test', 'development', 'preproduction'] as $env) $check(LegacyDivergencePanel::authorize(['env' => $env], $session) === $actor, $env . ' is an allowed environment');
foreach (['production', 'prod', '', 'staging'] as $env) $reject(fn() => LegacyDivergencePanel::authorize(['env' => $env], $session), 403, $env . ' cannot enable this panel');
$_SESSION['sif_incident_panel_actor']['authenticated_at'] = time() - 1801;
$reject(fn() => LegacyDivergencePanel::authorize($config, $session), 401, 'expired 1800-second session denied');
$_SESSION['sif_incident_panel_actor']['authenticated_at'] = time() + 60;
$reject(fn() => LegacyDivergencePanel::authorize($config, $session), 401, 'future session timestamp denied');
$_SESSION['sif_incident_panel_actor'] = $actor;
$reject(fn() => LegacyDivergencePanel::authorize($config, $session, true), 403, 'POST requires CSRF');
$_SESSION['sif_incident_panel_csrf'] = str_repeat('a', 64);
$_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('b', 64);
$reject(fn() => LegacyDivergencePanel::authorize($config, $session, true), 403, 'mismatched CSRF denied');
$_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('a', 64);
$check(LegacyDivergencePanel::authorize($config, $session, true) === $actor, 'same-session CSRF accepted');
$actions = file_get_contents(dirname(__DIR__) . '/public/sif/divergencies/actions.php');
$check(str_contains($actions, "!== 'POST'") && str_contains($actions, 'authorize($config, $session, true)'), 'static adapter: POST-only and shared CSRF boundary');
$check(str_contains($actions, '65537') && str_contains($actions, '65536') && str_contains($actions, 'array_is_list($payload)'), 'static adapter: bounded JSON object payload');
$cli = file_get_contents(dirname(__DIR__) . '/scripts/review-legacy-divergence.php');
$check(str_contains($cli, "PHP_SAPI !== 'cli'") && str_contains($cli, "['refer', 'resolve']") && str_contains($cli, 'Mutation requires --apply'), 'static private CLI: transport guard and explicit mutation option');
$_SESSION = []; session_destroy();
echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
    'scope' => 'native CLI session/helper checks plus explicitly static adapters; no HTTP/browser']) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
