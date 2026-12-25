<?php
declare(strict_types=1);

/**
 * Copy this template into a reviewed private directory OUTSIDE DocumentRoot.
 * PRISMA_UC130_RUNTIME_FILE selects that private file after separate activation.
 * No flag is activated and no DDL is applied by this file.
 * Existing SIF_LEGACY_* values are selectors; never put credentials in Git.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    return;
}
$connect = static function (string $prefix): PDO {
    $dsn = getenv($prefix . '_DSN');
    $user = getenv($prefix . '_USER');
    $password = getenv($prefix . '_PASSWORD');
    if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:') || !is_string($user) || $user === '' || !is_string($password) || $password === '') {
        throw new RuntimeException('UC130_DATABASE_UNAVAILABLE', 503);
    }
    return new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
};
$settings=[
    'intranet'=>$connect('SIF_LEGACY_INTRANET_DB'),
    'web'=>$connect('SIF_LEGACY_DB'),
    // Owner-reviewed SIF identity: SELECT over the coverage tables, mutex-only
    // UPDATE, REPLICATION CLIENT and TRIGGER visibility for exact attestation.
    // TRIGGER permits DDL and must be reviewed; no fiscal DML is required or
    // granted here. A strict SELECT-only identity fails closed with503.
    'sif'=>getenv('SIF_DB_DSN') ? $connect('SIF_DB') : null,
    // Optional reviewed private SIF code path. The actual class attests the
    // candidate trigger protocol before any confirmation; missing installation
    // fails closed. Never configure a permissive/no-op callback instead.
];
$fence=getenv('PRISMA_UC130_RECEIPT_FENCE_CODE');
if(is_string($fence)&&$fence!=='')$settings['receipt_fence_code']=$fence;

// This is configuration preparation, not the PRISMA_UC130_ENABLED activation
// gate. Leave absent until the separate owner companion, ACL and grants have
// been reviewed. Every missing selector fails closed; no default key/terminal.
if(getenv('PRISMA_UC130_OWNER_CONFIGURED')==='1'){
    $environment=getenv('SIF_ENV');
    $payBase=getenv('SIF_UC130_PAY_BASE_URL');
    $expectedPay=['development'=>'https://pay-dev.prisma.cat','test'=>'https://pay-test.prisma.cat',
        'preproduction'=>'https://pay-pre.prisma.cat'];
    $public=realpath((string)(getenv('PRISMA_UC130_DOCUMENT_ROOT')?:($_SERVER['DOCUMENT_ROOT']??'')));
    $autoload=realpath((string)getenv('PRISMA_UC130_OWNER_AUTOLOAD'));
    $secret=getenv('SIF_UC130_GRANT_SECRET');$terminal=getenv('SIF_UC130_TERMINAL');
    if(!isset($expectedPay[$environment])||$payBase!==$expectedPay[$environment]
        ||!$public||!is_dir($public)||!$autoload||!is_file($autoload)||!is_readable($autoload)
        ||str_starts_with($autoload,rtrim($public,'/').'/')||str_starts_with((string)realpath(__FILE__),rtrim($public,'/').'/')
        ||!is_string($secret)||strlen($secret)<32||!is_string($terminal)||!preg_match('/^[0-9]{1,3}$/D',$terminal)
        ||!($settings['sif'] instanceof PDO)
        ||getenv('SIF_UC130_OWNER_DB_USER')===getenv('SIF_DB_USER')){
        throw new RuntimeException('UC130_OWNER_CONFIGURATION_UNAVAILABLE',503);
    }
    require_once $autoload;
    // Match the native course owner constructor, including its existing
    // Prisma-student/USOC collaborators. UC130 does not replace these owners.
    $intents=new \Prisma\Sif\Service\RedsysPaymentIntentService(
        new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new \Prisma\Sif\Domain\UuidGenerator());
    $owner=new \Prisma\Sif\Service\RedsysCoursePaymentIntentService(
        new \Prisma\Sif\Repository\LegacyCourseSnapshotRepository(),$intents,
        new \Prisma\Sif\Service\RedsysDsOrderGenerator(),
        new \Prisma\Sif\Service\PrismaStudentCourseCheckoutService(
            new \Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository(),
            new \Prisma\Sif\Domain\PrismaStudentDiscountPolicy(),$intents,new \Prisma\Sif\Domain\UuidGenerator()),
        new \Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver(),
        usocPrices:new \Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver(),
        usocPayloads:new \Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder(),
        usocCommercialStager:new \Prisma\Sif\Service\UsocCommercialStager(new \Prisma\Sif\Domain\UuidGenerator()));
    $settings['owner_checkout']=[
        'sif'=>$connect('SIF_UC130_OWNER_DB'), // Distinct owner writer identity.
        'autoload'=>$autoload,'service'=>$owner,'grant_secret'=>$secret,
        'terminal'=>$terminal,'pay_base_url'=>$payBase,
    ];
}
return $settings;
