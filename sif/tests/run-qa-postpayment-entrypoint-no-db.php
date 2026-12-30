<?php
declare(strict_types=1);
// Isolated copy of the real ConnectionFactory so the fixture can exercise its
// actual callsite guard without executing the deployed QA runner, loading
// private settings, using a PDO connection or contacting SMTP.
$root=dirname(__DIR__);
$fixture=sys_get_temp_dir().'/qa-postpayment-entrypoint-'.bin2hex(random_bytes(8));
if (!mkdir($fixture.'/src/Database',0700,true)||!mkdir($fixture.'/scripts',0700,true))
    throw new RuntimeException('Cannot create isolated QA fixture');
$factory=$fixture.'/src/Database/ConnectionFactory.php';
$entry=$fixture.'/scripts/qa-postpayment-no-persist-20261230.php';
try {
    if (!copy($root.'/src/Database/ConnectionFactory.php',$factory)) throw new RuntimeException('Cannot copy factory');
    require_once $root.'/src/Service/TransitionalCronEnvironment.php';
    require $factory;
    try {
        \Prisma\Sif\Database\ConnectionFactory::resolveQaPostpaymentSmtpProfile([]);
        throw new RuntimeException('Unexpected authorization');
    } catch (RuntimeException $error) {
        if($error->getMessage()!=='QA_SMTP_WEB_READER_CONTEXT')throw $error;
    }
    if (file_put_contents($entry, '<?php return \\Prisma\\Sif\\Database\\ConnectionFactory::resolveQaPostpaymentSmtpProfile([]);')===false)
        throw new RuntimeException('Cannot create QA callsite fixture');
    if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===realpath($entry))
        throw new RuntimeException('Outer launcher unexpectedly matches QA runner');
    // Correct callsite, wrong outer SCRIPT_FILENAME and deliberately invalid
    // environment. Passing the path check must hit the specific DEV gate,
    // before any credential checks, database connection or SMTP attempt. In an
    // embedded PHP runtime the CLI restriction must instead fail closed.
    try {
        require $entry;
        throw new RuntimeException('Unexpected authorization');
    } catch (RuntimeException $error) {
        if ($error->getMessage()!==(PHP_SAPI==='cli'?'QA_SMTP_WEB_READER_ENVIRONMENT':'QA_SMTP_WEB_READER_CLI_REQUIRED')) throw $error;
    }
    // With the expected entry file present, a foreign direct invocation is
    // still rejected; existence alone never authorizes a caller.
    try {
        \Prisma\Sif\Database\ConnectionFactory::resolveQaPostpaymentSmtpProfile([]);
        throw new RuntimeException('Unexpected authorization');
    } catch (RuntimeException $error) {
        if($error->getMessage()!=='QA_SMTP_WEB_READER_CONTEXT')throw $error;
    }
    echo "PASS canonical PHP callsite through outer launcher; foreign callers and non-CLI or non-DEV context rejected before DB\n";
} finally {
    if (is_file($entry)) unlink($entry);
    if (is_file($factory)) unlink($factory);
    rmdir($fixture.'/scripts');rmdir($fixture.'/src/Database');rmdir($fixture.'/src');rmdir($fixture);
}
