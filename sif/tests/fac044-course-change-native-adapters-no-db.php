<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeNativeAdapters as Native;
function invalidAdapter(callable $fn):void {
    try{$fn();}catch(RuntimeException){return;}
    throw new RuntimeException('Unsafe adapter path accepted');
}
$base=realpath(sys_get_temp_dir()).'/uc071-native-'.bin2hex(random_bytes(6));
$root=$base.'/app';
mkdir($root,0700,true);
$prep=$root.'/IntranetPaidCourseChangePreparation.php';
$academic=$root.'/IntranetCourseChangeMoodle.php';
// Path-only fixtures. Never execute these files or contact a database.
file_put_contents($prep,'<?php /* fixture not executed */');
file_put_contents($academic,'<?php /* fixture not executed */');
chmod($prep,0600);chmod($academic,0600);
$env=getenv('SIF_ENV');$previous=getenv('SIF_DEV_UC071_INTRA_APP_ROOT');
try{
    putenv('SIF_ENV=development');
    putenv('SIF_DEV_UC071_INTRA_APP_ROOT='.$root);
    if(Native::path('PREPARATION')!==$prep||Native::path('ACADEMIC')!==$academic)
        throw new RuntimeException('Native adapter path differs');
    invalidAdapter(fn()=>Native::path('../PREPARATION'));
    putenv('SIF_ENV=production');invalidAdapter(fn()=>Native::path('PREPARATION'));
    putenv('SIF_ENV=development');
    putenv('SIF_DEV_UC071_INTRA_APP_ROOT='.$root.'/../app');invalidAdapter(fn()=>Native::path('PREPARATION'));
    putenv('SIF_DEV_UC071_INTRA_APP_ROOT='.$root);
    chmod($prep,0666);invalidAdapter(fn()=>Native::path('PREPARATION'));chmod($prep,0600);
    unlink($prep);invalidAdapter(fn()=>Native::path('PREPARATION'));
    symlink($academic,$prep);invalidAdapter(fn()=>Native::path('PREPARATION'));
    putenv('SIF_DEV_UC071_INTRA_APP_ROOT=');invalidAdapter(fn()=>Native::path('ACADEMIC'));
    echo "UC071 private native adapters: explicit deployed root, only fixed entrypoints, reject missing, aliased, writable and non-DEV paths: OK\n";
}finally{
    putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
    putenv($previous===false?'SIF_DEV_UC071_INTRA_APP_ROOT':'SIF_DEV_UC071_INTRA_APP_ROOT='.$previous);
    if(file_exists($prep)||is_link($prep))unlink($prep);
    if(file_exists($academic))unlink($academic);
    rmdir($root);rmdir($base);
}
