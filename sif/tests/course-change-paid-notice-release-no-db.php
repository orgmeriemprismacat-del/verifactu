<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/TransitionalCourseChangePaidNoticeRuntime.php';
use Prisma\Sif\Service\TransitionalCourseChangePaidNoticeRuntime as Runtime;
$manifest=json_decode(file_get_contents(__DIR__.'/../config/course-change-notice-release.json'),true,8,JSON_THROW_ON_ERROR);
$dir=sys_get_temp_dir().'/uc071-release-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    foreach ($manifest['files'] as $path=>$hash) {
        $target=$dir.'/'.$path;
        if (!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
        copy(dirname(__DIR__,2).'/intranet/'.$path,$target);
        chmod($target,0600);
    }
    Runtime::verifyRelease($dir,$manifest);
    $reject=static function(Closure $f):void {
        try {$f();} catch (DomainException) {return;} throw new RuntimeException('Unsafe release accepted');
    };
    $bad=$manifest;unset($bad['files']['app/Template.php']);
    $reject(fn()=>Runtime::verifyRelease($dir,$bad));
    $bad=$manifest;unset($bad['files']['app/IntranetCourseChangeFeeHistory.php']);
    $reject(fn()=>Runtime::verifyRelease($dir,$bad));
    // The dependency of Preview must actually exist in the private tree.
    unlink($dir.'/app/IntranetCourseChangeFeeHistory.php');
    $reject(fn()=>Runtime::verifyRelease($dir,$manifest));
    copy(dirname(__DIR__,2).'/intranet/app/IntranetCourseChangeFeeHistory.php',$dir.'/app/IntranetCourseChangeFeeHistory.php');
    chmod($dir.'/app/IntranetCourseChangeFeeHistory.php',0600);
    Runtime::verifyRelease($dir,$manifest);
    file_put_contents($dir.'/app/Template.php','modified');
    $reject(fn()=>Runtime::verifyRelease($dir,$manifest));
    echo "PASS UC071 paid notice exact private release\n";
} finally {
    $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) { if ($item->isDir()) rmdir($item->getPathname());else unlink($item->getPathname()); }
    rmdir($dir);
}
