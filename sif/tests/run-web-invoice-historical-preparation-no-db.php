<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation as Preparation;

$passed = 0;
function preparationDemand(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException($label);
    $passed++;
}
function preparationReject(callable $work, string $code): void
{
    try { $work(); } catch (Throwable $error) {
        preparationDemand($error->getMessage() === $code, $code);
        return;
    }
    throw new RuntimeException('Expected ' . $code);
}
$root = sys_get_temp_dir() . '/web-historical-preparation-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$socket = stream_socket_server('unix://' . $root . '/test.sock', $errorCode, $errorText);
if (!is_resource($socket)) throw new RuntimeException('Synthetic Unix socket required');
$targets = [
    'sif' => ['database' => 'migration_lab_c45_native_r1_sif', 'server_uuid' => '00000000-0000-4000-a000-000000000001'],
    'web' => ['database' => 'migration_lab_c45_native_r1_web', 'server_uuid' => '00000000-0000-4000-a000-000000000001'],
];
try {
    Preparation::assertTargets($targets);
    preparationDemand(true, 'bounded lab pair accepted without connecting');
    foreach (['sif_dev', 'sif_pre', 'factures', 'gestio', 'migration_lab_other'] as $protected) {
        $wrong = $targets; $wrong['sif']['database'] = $protected;
        preparationReject(fn() => Preparation::assertTargets($wrong), 'HISTORICAL_LAB_TARGETS_REQUIRED');
    }
    $wrong = $targets; $wrong['web']['database'] = 'web_dev';
    preparationReject(fn() => Preparation::assertTargets($wrong), 'HISTORICAL_LAB_TARGETS_REQUIRED');
    $wrong = $targets; $wrong['sif']['server_uuid'] = 'invalid';
    preparationReject(fn() => Preparation::assertTargets($wrong), 'HISTORICAL_LAB_TARGETS_REQUIRED');
    $profile = ['format' => 'PRISMA_WEB_HISTORICAL_LAB_TARGETS_V1', 'targets' => $targets];
    foreach (['sif', 'web'] as $channel) {
        $profile['targets'][$channel] += ['dsn' => 'mysql:unix_socket=' . $root . '/test.sock;dbname=' . $targets[$channel]['database'] . ';charset=utf8mb4', 'user' => 'synthetic', 'password' => ''];
    }
    $path = $root . '/profile.json';
    $write = static function(array $value) use ($path): string {
        $bytes = json_encode($value, JSON_THROW_ON_ERROR); file_put_contents($path, $bytes); chmod($path, 0600);
        return hash('sha256', $bytes);
    };
    $sha = $write($profile);
    preparationReject(fn() => Preparation::readTargetProfile($path, $sha), 'HISTORICAL_OWNED_LAB_INSTANCE_REQUIRED');
    preparationReject(fn() => Preparation::readTargetProfile($path, str_repeat('0', 64)), 'HISTORICAL_PROFILE_HASH_CHANGED');
    foreach (['mysql:host=localhost;dbname=migration_lab_c45_native_r1_sif;charset=utf8mb4',
        'mysql:unix_socket=' . $root . '/test.sock;dbname=sif_dev;charset=utf8mb4'] as $dsn) {
        $wrong = $profile; $wrong['targets']['sif']['dsn'] = $dsn; $badSha = $write($wrong);
        preparationReject(fn() => Preparation::readTargetProfile($path, $badSha), 'HISTORICAL_LOCAL_LAB_DSN_REQUIRED');
    }
    $sha = $write($profile); chmod($path, 0644); clearstatcache();
    preparationReject(fn() => Preparation::readTargetProfile($path, $sha), 'HISTORICAL_PRIVATE_INPUT_MODE_REQUIRED');
    chmod($path, 0600); symlink($path, $root . '/alias.json');
    preparationReject(fn() => Preparation::readTargetProfile($root . '/alias.json', $sha), 'UC011_PRIVATE_INPUT_REQUIRED');
    preparationReject(fn() => Preparation::readSources($path, str_repeat('0', 64), $root . '/absent.zip'), 'HISTORICAL_SOURCE_CASES_NOT_REVIEWED');
    preparationReject(fn() => Preparation::readSources($path, Preparation::SOURCE_CASES_SHA256, $root . '/absent.zip'), 'HISTORICAL_SOURCE_CASES_HASH_CHANGED');
    $previousEnvironment = getenv('SIF_ENV');
    $previousGate = getenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED');
    try {
        putenv('SIF_ENV'); putenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED');
        $dev = ['format' => 'PRISMA_WEB_HISTORICAL_TARGETS_V1', 'mode' => 'controlled-dev', 'targets' => $targets];
        foreach (['sif', 'web'] as $channel) {
            $dev['targets'][$channel]['database'] = $channel . '_dev';
            $dev['targets'][$channel] += ['dsn' => 'mysql:host=localhost;port=3306;dbname=' . $channel . '_dev;charset=utf8mb4', 'user' => 'synthetic', 'password' => 'synthetic-not-a-real-credential'];
        }
        $devSha = $write($dev);
        preparationReject(fn() => Preparation::readTargetProfile($path, $devSha), 'HISTORICAL_CONTROLLED_DEV_PREPARATION_NOT_ENABLED');
        putenv('SIF_ENV=development'); putenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED=1');
        preparationDemand(Preparation::readTargetProfile($path, $devSha) === $dev, 'future explicit DEV profile validates offline without connecting');
        $wrong = $dev; $wrong['targets']['sif']['password'] = ''; $devSha = $write($wrong);
        preparationReject(fn() => Preparation::readTargetProfile($path, $devSha), 'HISTORICAL_TARGET_CREDENTIALS_REQUIRED');
        $wrong = $dev; $wrong['targets']['sif']['dsn'] = 'mysql:host=localhost;port=3306;dbname=factures;charset=utf8mb4'; $devSha = $write($wrong);
        preparationReject(fn() => Preparation::readTargetProfile($path, $devSha), 'HISTORICAL_CONTROLLED_DEV_DSN_REQUIRED');
        $wrong = $dev; unset($wrong['mode']); $devSha = $write($wrong);
        preparationReject(fn() => Preparation::readTargetProfile($path, $devSha), 'HISTORICAL_PROFILE_MODE_REQUIRED');
    } finally {
        $previousEnvironment === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previousEnvironment);
        $previousGate === false ? putenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED') : putenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED=' . $previousGate);
    }
    $manifest = json_decode(file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'), true, 64, JSON_THROW_ON_ERROR)['sifFiles'];
    foreach (['src/Service/WebInvoiceHistoricalPlanJournal.php', 'src/Service/WebInvoiceHistoricalPlanPreparation.php', 'scripts/preview-web-sif-invoice-projection-uc011.php'] as $component) {
        preparationDemand(count(array_keys($manifest, $component, true)) === 1, 'runtime component included once');
    }
    $flat=$root.'/flat/htdocs';mkdir($flat.'/src',0700,true);mkdir($flat.'/public',0700);mkdir($flat.'/private',0700);mkdir($flat.'/config',0700);
    $readPrivate=new ReflectionMethod(Preparation::class,'privateBytes');
    $privatePlan=$flat.'/private/input.json';file_put_contents($privatePlan,'{}');chmod($privatePlan,0600);
    preparationDemand($readPrivate->invoke(null,$privatePlan,4096,$flat)==='{}','flat private input accepted without DB');
    $publicPlan=$flat.'/public/input.json';file_put_contents($publicPlan,'{}');chmod($publicPlan,0600);
    preparationReject(fn()=>$readPrivate->invoke(null,$publicPlan,4096,$flat),'UC011_PRIVATE_INPUT_REQUIRED');
    $codePlan=$flat.'/config/input.json';file_put_contents($codePlan,'{}');chmod($codePlan,0600);
    preparationReject(fn()=>$readPrivate->invoke(null,$codePlan,4096,$flat),'HISTORICAL_PRIVATE_INPUT_REQUIRED');
    mkdir(dirname($flat).'/.git',0700);
    preparationReject(fn()=>$readPrivate->invoke(null,$privatePlan,4096,$flat),'UC011_PRIVATE_INPUT_REQUIRED');
    echo 'Historical preparation privacy, target and deployment guards: ' . $passed . " PASS; no database connections\n";
} finally {
    fclose($socket);
    $remove=static function(string $path)use(&$remove):void{if(is_dir($path)&&!is_link($path)){foreach(scandir($path)as$entry)if($entry!=='.'&&$entry!=='..')$remove($path.'/'.$entry);rmdir($path);}elseif(file_exists($path)||is_link($path))unlink($path);};
    $remove($root);
}
