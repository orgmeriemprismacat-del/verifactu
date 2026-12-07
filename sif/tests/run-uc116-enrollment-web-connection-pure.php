<?php

declare(strict_types=1);

require __DIR__ . '/../src/Service/DiscountEvidenceEnrollmentWebConnection.php';

use Prisma\Sif\Service\DiscountEvidenceEnrollmentWebConnection;

$count = 0;
function shouldDeny(string $env, string $flag, string $description): void
{
    global $count;
    putenv('SIF_ENV=' . $env);
    putenv('SIF_UC116_ENROLLMENT_ENABLED=' . $flag);
    try {
        DiscountEvidenceEnrollmentWebConnection::make();
    } catch (\RuntimeException $error) {
        if (!in_array($error->getMessage(), [
            'UC116_ENROLLMENT_WRITER_DISABLED',
            'UC116_ENROLLMENT_WRITER_NOT_CONFIGURED',
        ], true)) {
            throw $error;
        }
        ++$count;
        return;
    }
    throw new \RuntimeException('FAIL: ' . $description);
}
foreach (['', 'local', 'production', 'unknown'] as $env) {
    shouldDeny($env, '1', 'prohibited environment');
}
foreach (['', '0', 'false'] as $flag) {
    shouldDeny('development', $flag, 'disabled flag');
}
foreach (['development', 'test', 'preproduction'] as $env) {
    putenv('SIF_UC116_WEB_ENROLLMENT_DSN');
    putenv('SIF_UC116_WEB_ENROLLMENT_USER');
    putenv('SIF_UC116_WEB_ENROLLMENT_PASSWORD');
    shouldDeny($env, '1', 'missing DB credentials');
}
putenv('SIF_UC116_WEB_ENROLLMENT_DSN=sqlite::memory:');
putenv('SIF_UC116_WEB_ENROLLMENT_USER=example');
putenv('SIF_UC116_WEB_ENROLLMENT_PASSWORD=placeholder');
shouldDeny('development', '1', 'wrong driver');
putenv('SIF_UC116_WEB_ENROLLMENT_DSN=mysql:host=example;dbname=web_dev');
shouldDeny('development', '1', 'no utf8mb4');
echo "UC116 dedicated enrollment WEB connection: {$count} PASS / 0 FAIL\n";