<?php
declare(strict_types=1);

// Isolated filesystem/CLI fixture; never touches the live manifest or payments.
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/Service/Uc002PayRuntimeInventory.php';

$originalRoot = dirname(__DIR__);
$root = sys_get_temp_dir() . '/uc002-pay-candidate-' . bin2hex(random_bytes(8));
mkdir($root . '/scripts', 0700, true);
mkdir($root . '/src/Service', 0700, true);
mkdir($root . '/config', 0700, true);
$sourceFiles = [
    'scripts/inspect-uc002-pay-manifest-candidate.php',
    'src/Service/Uc002PayRuntimeInventory.php',
    'src/Service/Uc002PayManifestCandidate.php',
];
foreach ($sourceFiles as $path) {
    if (!copy($originalRoot . '/' . $path, $root . '/' . $path)) {
        throw new RuntimeException('Cannot stage source file ' . $path);
    }
}
$inventory = \Prisma\Sif\Service\Uc002PayRuntimeInventory::PATHS;
foreach ($inventory as $path) {
    $file = $root . '/' . $path;
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0700, true);
    if (!is_file($file)) file_put_contents($file, "<?php // isolated fixture\n");
}
$manifestPath = $root . '/config/pay-domain-deployment.json';
$manifest = ['environment'=>'development','sifFiles'=>['src/autoload.php'],
    'webFiles'=>['index.php'],'kind'=>'test','webScope'=>['read_only'=>true]];
file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
$original = file_get_contents($manifestPath);
$run = static function (string $arg) use ($root): array {
    $pipes = [];
    $proc = proc_open([PHP_BINARY, $root . '/scripts/inspect-uc002-pay-manifest-candidate.php', $arg],
        [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Unable to start isolated CLI');
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($proc), json_decode($stdout, true), $stderr];
};
$passed=0;
$check = static function (string $label, bool $ok) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed; echo 'PASS ' . $label . PHP_EOL;
};
try {
    [$code,$summary,$err]=$run('--summary');
    $check('summary returns draft only', $code===0 && $summary['status']==='CANDIDATE_ONLY'
        && $summary['production_authorized']===false && $summary['deploy_allowed']===false);
    $check('summary includes all 21 missing paths', $summary['required_paths']===21
        && $summary['added_paths']===$inventory);
    $check('summary cannot masquerade as full manifest', !array_key_exists('candidate_manifest', $summary));
    [$code,$preview,$err]=$run('--candidate');
    $check('candidate is wrapped by explicit draft metadata', $code===0
        && $preview['status']==='CANDIDATE_ONLY' && $preview['verified_at_runtime']===false);
    $check('candidate appends exactly 21, preserving other keys',
        count($preview['candidate_manifest']['sifFiles'])===22
        && $preview['candidate_manifest']['webScope']===$manifest['webScope']
        && $preview['candidate_manifest']['sifFiles'][0]==='src/autoload.php');
    $check('original shared manifest not touched', file_get_contents($manifestPath)===$original);
    [$code,$reply,$stderr]=$run('--unknown');
    $check('unknown CLI argument blocked before manifest access', $code===2
        && $reply===null && str_contains($stderr, 'Usage:'));
    unlink($root . '/' . $inventory[0]);
    [$code,$failed,$stderr]=$run('--candidate');
    $check('missing source fails closed, no candidate', $code===3
        && $failed['status']==='MISSING_SOURCE'
        && $failed['missing_source']===[$inventory[0]]
        && $failed['candidate_manifest']===null);
    $check('failed candidate never authorizes deployment', $failed['deploy_allowed']===false
        && $failed['production_authorized']===false);
    $check('failed CLI still leaves original manifest untouched', file_get_contents($manifestPath)===$original);
    echo "UC002 PAY manifest CLI: {$passed}/10 PASS\n";
} finally {
    // Only delete this randomly named, newly created local fixture tree.
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        if ($entry->isDir() && !$entry->isLink()) rmdir((string) $entry);
        else unlink((string) $entry);
    }
    rmdir($root);
}
