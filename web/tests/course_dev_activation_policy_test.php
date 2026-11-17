<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationDevActivation.php';

$cases = [
    ['development', 'web_dev', false, true],
    ['development', 'web_dev', '', true],
    ['development', 'web_dev', '1', true],
    ['development', 'web_dev', '0', false],
    ['development', 'web_dev', 'true', false],
    ['development', 'gestio', false, false],
    ['development', 'web_pre', '1', false],
    ['preproduction', 'web_pre', false, false],
    ['preproduction', 'web_pre', '1', true],
    ['production', 'gestio', false, false],
    ['production', 'gestio', '0', false],
    ['production', 'gestio', '1', true], // preexisting explicit opt-in only
    ['test', 'sif_legacy_test', false, false],
];
$count = 0;
foreach ($cases as [$env, $db, $flag, $expected]) {
    $actual = CourseRegistrationDevActivation::authoritativePricing($env, $db, $flag);
    if ($actual !== $expected) {
        throw new RuntimeException('Price activation mismatch: ' . $env . ', ' . $db);
    }
    $count++;
}
foreach ([
    ['development', 'web_dev', 'web-dev.prisma.cat', false, true],
    ['development', 'web_dev', 'web-dev.prisma.cat', '', true],
    ['development', 'web_dev', 'web-dev.prisma.cat', '1', true],
    ['development', 'web_dev', 'web-dev.prisma.cat', '0', false],
    ['development', 'web_dev', 'web-dev.prisma.cat', 'true', false],
    ['development', 'gestio', 'web-dev.prisma.cat', '1', false],
    ['development', 'web_pre', 'web-dev.prisma.cat', '1', false],
    ['development', 'web_dev', 'web-pre.prisma.cat', '1', false],
    ['development', 'web_dev', 'www.prisma.cat', '1', false],
    ['development', 'web_dev', 'web-dev.prisma.cat.evil.invalid', '1', false],
    ['development', 'web_dev', '', '1', false],
    ['preproduction', 'web_pre', 'web-dev.prisma.cat', '1', false],
    ['production', 'gestio', 'web-dev.prisma.cat', '1', false],
    ['test', 'web_dev', 'web-dev.prisma.cat', false, false],
] as [$env, $db, $host, $flag, $expected]) {
    if (CourseRegistrationDevActivation::simulatedCreditPreview(
        $env, $flag, $db, $host
    ) !== $expected) {
        throw new RuntimeException('Fake credit preview context mismatch: ' . $env . ', ' . $db . ', ' . $host);
    }
    $count++;
}
// The mode is a public-presentation policy, never an entitlement lookup.
foreach ([
    ['development', 'web_dev', 'web-dev.prisma.cat', false, false, 'simulation'],
    ['development', 'web_dev', 'web-dev.prisma.cat', false, '0', 'off'],
    ['development', 'web_dev', 'web-dev.prisma.cat', 'off', '1', 'off'],
    ['development', 'web_dev', 'web-dev.prisma.cat', 'simulation', '0', 'simulation'],
    ['development', 'web_dev', 'web-dev.prisma.cat', 'real', '1', 'real'],
    ['development', 'web_dev', 'web-dev.prisma.cat', '', '1', 'off'],
    ['development', 'web_dev', 'web-dev.prisma.cat', 'garbage', '1', 'off'],
    ['development', 'gestio', 'web-dev.prisma.cat', 'simulation', '1', 'off'],
    ['development', 'web_pre', 'web-dev.prisma.cat', 'simulation', '1', 'off'],
    ['development', 'web_dev', 'web-pre.prisma.cat', 'simulation', '1', 'off'],
    ['development', 'web_dev', 'www.prisma.cat', 'simulation', '1', 'off'],
    ['development', 'web_dev', '', 'simulation', '1', 'off'],
    ['development', 'web_dev', 'web-dev.prisma.cat.evil.invalid', false, '1', 'off'],
    ['development', 'web_dev', 'web-pre.prisma.cat', false, '1', 'off'],
    ['preproduction', 'web_pre', 'web-pre.prisma.cat', false, '1', 'off'],
    ['preproduction', 'web_pre', 'web-pre.prisma.cat', 'simulation', '1', 'off'],
    ['preproduction', 'web_pre', 'web-pre.prisma.cat', 'real', '1', 'off'],
    // PRE must hide every balance variant, including a future real reader.
    ['preproduction', 'web_pre', 'web-pre.prisma.cat', 'off', '1', 'off'],
    ['preproduction', 'web_pre', 'web-pre.prisma.cat', 'simulation', '1', 'off'],
    ['preproduction', 'web_pre', 'web-pre.prisma.cat', false, false, 'off'],
    ['preproduction', 'gestio', 'www.prisma.cat', 'real', '1', 'off'],
    ['development', 'web_pre', 'web-dev.prisma.cat', 'real', '1', 'off'],
    ['development', 'web_dev', 'web-pre.prisma.cat', 'real', '1', 'off'],
    ['development', 'web_dev', 'web-pre.prisma.cat:443', 'real', '1', 'off'],
    ['production', 'gestio', 'web-pre.prisma.cat', 'real', '1', 'off'],
    ['production', 'web_pre', 'www.prisma.cat', 'real', '1', 'off'],
    ['production', 'gestio', 'www.prisma.cat', false, '1', 'off'],
    ['production', 'gestio', 'www.prisma.cat', 'simulation', '1', 'off'],
    ['production', 'gestio', 'www.prisma.cat', 'real', '1', 'real'],
    ['test', 'web_dev', 'web-dev.prisma.cat', 'real', '1', 'off'],
] as [$environment, $db, $host, $mode, $legacyFlag, $expected]) {
    $actual = CourseRegistrationDevActivation::creditBalanceMode(
        $environment, $mode, $legacyFlag, $db, $host
    );
    if ($actual !== $expected) {
        throw new RuntimeException(
            'WEB credit mode mismatch: ' . $environment . ', ' . $db . ', ' . $host
        );
    }
    $count++;
}

$priorEnv = getenv('SIF_ENV');
$priorDb = getenv('WEB_DB_NAME');
$priorPricing = getenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED');
$priorPreview = getenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED');
$priorBalanceMode = getenv('WEB_CREDIT_BALANCE_MODE');
$priorHost = $_SERVER['HTTP_HOST'] ?? null;
try {
    putenv('SIF_ENV=development');
    putenv('WEB_DB_NAME=web_dev');
    putenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED');
    putenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED');
    putenv('WEB_CREDIT_BALANCE_MODE');
    $_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
    if (!CourseRegistrationDevActivation::pricingFromEnvironment()
        || !CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('WEB-DEV defaults must be ON');
    }
    $count++;
    putenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0');
    putenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=0');
    if (CourseRegistrationDevActivation::pricingFromEnvironment()
        || CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('WEB-DEV emergency rollback must be OFF');
    }
    $count++;
    // New mode takes precedence over the legacy DEV preview flag.
    putenv('WEB_CREDIT_BALANCE_MODE=simulation');
    if (!CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('Explicit simulation should override the legacy 0 flag');
    }
    $count++;
    putenv('WEB_CREDIT_BALANCE_MODE=off');
    if (CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('Explicit OFF must hide the preview');
    }
    $count++;
    putenv('WEB_CREDIT_BALANCE_MODE=real');
    if (CourseRegistrationDevActivation::previewFromEnvironment()
        || CourseRegistrationDevActivation::creditBalanceModeFromEnvironment() !== 'real') {
        throw new RuntimeException('REAL must not render a fictitious credit');
    }
    $count++;
    putenv('WEB_CREDIT_BALANCE_MODE=garbage');
    if (CourseRegistrationDevActivation::creditBalanceModeFromEnvironment() !== 'off') {
        throw new RuntimeException('Unknown values must fail closed');
    }
    $count++;
    // Both explicit and inherited DEV preview fail closed if the host or DB
    // points to a different deployment, even when SIF_ENV=development.
    putenv('WEB_CREDIT_BALANCE_MODE=simulation');
    $_SERVER['HTTP_HOST'] = 'web-pre.prisma.cat';
    if (CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('Preview must refuse the PRE host');
    }
    $count++;
    $_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
    putenv('WEB_DB_NAME=web_pre');
    if (CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('Preview must refuse the PRE database');
    }
    $count++;
    putenv('WEB_DB_NAME=web_dev');
    putenv('WEB_CREDIT_BALANCE_MODE');
    $_SERVER['HTTP_HOST'] = 'www.prisma.cat';
    if (CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('Legacy preview must refuse production host');
    }
    $count++;
    // Verify the real environment-reader path: PRE cannot display the
    // balance even if its private flag has accidentally been enabled.
    putenv('SIF_ENV=preproduction');
    putenv('WEB_DB_NAME=web_pre');
    putenv('WEB_CREDIT_BALANCE_MODE=real');
    $_SERVER['HTTP_HOST'] = 'web-pre.prisma.cat';
    if (CourseRegistrationDevActivation::creditBalanceModeFromEnvironment() !== 'off'
        || CourseRegistrationDevActivation::previewFromEnvironment()) {
        throw new RuntimeException('WEB-PRE must always hide the credit UI');
    }
    $count++;
} finally {
    if ($priorHost === null) {
        unset($_SERVER['HTTP_HOST']);
    } else {
        $_SERVER['HTTP_HOST'] = $priorHost;
    }
    foreach ([
        'SIF_ENV' => $priorEnv,
        'WEB_DB_NAME' => $priorDb,
        'WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED' => $priorPricing,
        'WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED' => $priorPreview,
        'WEB_CREDIT_BALANCE_MODE' => $priorBalanceMode,
    ] as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}
echo "UC014 DEV activation policy: {$count} PASS (no DB, no SMTP, no payment)\n";
