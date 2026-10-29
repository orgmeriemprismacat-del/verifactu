<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Service/DiscountEvidenceWebWriterConnection.php';

$pass=0;
function blocked(string $env,string $flag,string $case):void {
    global $pass;
    putenv('SIF_ENV='.$env);
    putenv('SIF_UC116_PROJECTION_ENABLED='.$flag);
    try {
        \Prisma\Sif\Service\DiscountEvidenceWebWriterConnection::make();
    } catch (\RuntimeException $e) {
        if (!in_array($e->getMessage(), ['UC116_WEB_WRITER_DISABLED','UC116_WEB_WRITER_NOT_CONFIGURED'],true)) {
            throw $e;
        }
        $pass++;
        return;
    }
    throw new \RuntimeException('UC116 writer incorrectly enabled: '.$case);
}
foreach (['','local','production','unknown'] as $env) blocked($env,'1','prohibited env');
foreach (['','0','false'] as $flag) blocked('development',$flag,'disabled flag');
putenv('SIF_UC116_WEB_WRITE_DSN');
putenv('SIF_UC116_WEB_WRITE_USER');
putenv('SIF_UC116_WEB_WRITE_PASSWORD');
blocked('development','1','missing credentials');
blocked('preproduction','1','missing credentials');
blocked('test','1','missing credentials');
echo "UC116 WEB writer fail-closed: {$pass} PASS / 0 FAIL\n";
