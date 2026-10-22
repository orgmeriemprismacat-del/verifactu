<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Service/Uc082CandidateInventoryGate.php';
use Prisma\Sif\Service\Uc082CandidateInventoryGate as Gate;

$pass = 0;
function uc082GateCheck(bool $condition, string $label): void
{
    global $pass;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $pass++;
    echo 'PASS ' . $label . "\n";
}
function uc082GateRemove(string $path): void
{
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $child) {
        uc082GateRemove($path . DIRECTORY_SEPARATOR . $child);
    }
    rmdir($path);
}
$root = sys_get_temp_dir() . '/uc082-gate-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700) && !is_dir($root)) throw new RuntimeException('Fixture root creation failed');
try {
    $required = Gate::requiredPaths();
    $all = array_merge(...array_values($required));
    $initial = Gate::inspect($root);
    uc082GateCheck($initial['missing_count'] === count($all), 'absent candidate dependencies are reported');
    uc082GateCheck(!$initial['go'] && !$initial['uc082_complete'], 'missing dependencies cannot yield GO');
    uc082GateCheck($initial['environment_verified'] === false && !$initial['economic_scope_verified'], 'no offline environment or economic assertions');
    foreach ($all as $path) {
        $filename = $root . '/' . $path;
        if (!is_dir(dirname($filename)) && !mkdir(dirname($filename), 0700, true)
            && !is_dir(dirname($filename))) throw new RuntimeException('Fixture directory failed');
        file_put_contents($filename, "<?php // synthetic fixture\n");
    }
    $full = Gate::inspect($root);
    uc082GateCheck($full['assessment'] === 'FILES_PRESENT_ONLY' && !$full['go'], 'all files still do not mean runtime GO');
    uc082GateCheck($full['missing_count'] === 0 && $full['unsafe_count'] === 0, 'complete fixture reports present paths only');
    uc082GateCheck(count(array_filter($full['files'], static fn($f) => $f['state'] === 'PRESENT'
        && preg_match('/^[a-f0-9]{64}$/D', (string)$f['sha256']))) === count($all), 'present files have bounded source digests');
    $path = $all[0];
    file_put_contents($root . '/' . $path, '');
    $empty = Gate::inspect($root);
    uc082GateCheck($empty['unsafe_count'] === 1 && !$empty['go'], 'zero-byte candidate is not present');
    unlink($root . '/' . $path);
    if (function_exists('symlink') && @symlink($root . '/' . $all[1], $root . '/' . $path)) {
        $linked = Gate::inspect($root);
        uc082GateCheck($linked['unsafe_count'] === 1 && !$linked['go'], 'symlink candidate cannot escape the fixture tree');
        unlink($root . '/' . $path);
    }
    uc082GateCheck($initial['remaining_contracts'] !== [], 'pending real integration obligations always explicit');
    try {
        Gate::inspect($root . '/missing-root');
        throw new RuntimeException('FAIL invalid root accepted');
    } catch (InvalidArgumentException $e) {
        uc082GateCheck($e->getMessage() === 'UC082_INVALID_REPOSITORY_ROOT', 'invalid checkout root rejected');
    }
    // A symlink in a parent directory is also unsafe, not just the final PHP file.
    $parent = $root . '/sif/tools/uc082';
    if (is_dir($parent) && function_exists('symlink')) {
        uc082GateRemove($parent);
        if (@symlink($root . '/sif/src', $parent)) {
            $nestedLink = Gate::inspect($root);
            uc082GateCheck($nestedLink['unsafe_count'] === 1 && !$nestedLink['go'], 'parent directory symlink rejected');
            unlink($parent);
        }
    }
    echo "UC082_INVENTORY_GATE: {$pass} PASS / 0 FAIL; no MySQL, HTTP, sessions, secrets, deployments or economic verification\n";
} finally {
    uc082GateRemove($root);
}
