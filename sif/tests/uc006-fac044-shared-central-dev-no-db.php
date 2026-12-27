<?php
declare(strict_types=1);
require __DIR__.'/../config/SifDatabaseCredentialBoundary.php';
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\SharedTransitionalProjectionFence;
function check(bool $ok,string $label):void { if (!$ok) throw new RuntimeException($label); }
function rejected(Closure $run):bool { try {$run();return false;}catch(Throwable){return true;} }
foreach (['SIF_ENV=development','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1'] as $setting) putenv($setting);
$base=['env'=>'development'];
foreach (['db'=>'sif_dev','legacy_db'=>'web_dev','legacy_intranet_db'=>'intra_dev'] as $key=>$schema)
    $base[$key]=['dsn'=>'mysql:host=localhost;dbname='.$schema.';charset=utf8mb4','user'=>'shared-test','password'=>'fixture-password'];
check(rejected(fn()=>SifDatabaseCredentialBoundary::assertSafe($base)),'unscoped shared account rejected');
foreach (['UC006','FAC044'] as $scope) {
    $scoped=$base+['shared_dev_owner'=>$scope];
    SifDatabaseCredentialBoundary::assertSafe($scoped);
    $bad=$scoped;$bad['legacy_db']['dsn']='mysql:host=localhost;dbname=gestio';
    check(rejected(fn()=>SifDatabaseCredentialBoundary::assertSafe($bad)),'wrong schema denied');
    putenv('SIF_AEAT_ENABLED=1');
    check(rejected(fn()=>SifDatabaseCredentialBoundary::assertSafe($scoped)),'fiscal active denies shared scope');
    putenv('SIF_AEAT_ENABLED=0');
}
$pre=$base+['shared_dev_owner'=>'FAC044'];$pre['env']='preproduction';putenv('SIF_ENV=preproduction');
foreach (['db'=>'sif_pre','legacy_db'=>'web_pre','legacy_intranet_db'=>'intra_pre'] as $key=>$schema) $pre[$key]['dsn']='mysql:host=localhost;dbname='.$schema;
check(rejected(fn()=>SifDatabaseCredentialBoundary::assertSafe($pre)),'PRE remains independently credentialed');
putenv('SIF_ENV=development');
$scoped=$base+['shared_dev_owner'=>'FAC044'];
$coverage=static fn()=>false;
$owner=SharedTransitionalProjectionFence::fromPrivateConfiguration($scoped,['all_channel_coverage'=>$coverage]);
check($owner instanceof SharedTransitionalProjectionFence,'native owner uses base without web_writer');
check(rejected(fn()=>SharedTransitionalProjectionFence::fromPrivateConfiguration($scoped,[])),'coverage not optional');
check(rejected(fn()=>SharedTransitionalProjectionFence::fromPrivateConfiguration($base,['all_channel_coverage'=>$coverage])),'unscoped still needs writer');
echo "UC006/FAC044 shared DEV scope and native owner composition PASS (no database or real operations)\n";
