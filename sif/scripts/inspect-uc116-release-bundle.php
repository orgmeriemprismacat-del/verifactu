<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404);exit; }
require dirname(__DIR__) . '/src/Service/Uc116ReleaseManifestGuard.php';
use Prisma\Sif\Service\Uc116ReleaseManifestGuard;
if (count($argv) !== 1) {
    fwrite(STDERR,"Usage: php sif/scripts/inspect-uc116-release-bundle.php\n");exit(64);
}
try {
    $root=dirname(__DIR__);
    $raw=file_get_contents($root.'/config/pay-domain-deployment.json');
    $manifest=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($manifest))throw new RuntimeException('UC116_MANIFEST_UNAVAILABLE');
    $result=Uc116ReleaseManifestGuard::inspect($manifest,static fn(string $p):bool=>is_file($root.'/'.$p));
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit($result['ok']?0:1);
}catch(Throwable $e){fwrite(STDERR,"UC116 release inventory unavailable.\n");exit(2);}
