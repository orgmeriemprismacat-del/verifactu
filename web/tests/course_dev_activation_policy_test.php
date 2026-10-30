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
    ['development', false, true],
    ['development', '', true],
    ['development', '1', true],
    ['development', '0', false],
    ['development', 'true', false],
    ['preproduction', '1', false],
    ['production', '1', false],
    ['test', false, false],
] as [$env, $flag, $expected]) {
    if (CourseRegistrationDevActivation::simulatedCreditPreview($env, $flag) !== $expected) {
        throw new RuntimeException('Fake credit preview activation mismatch: ' . $env);
    }
    $count++;
}
$priorEnv = getenv('SIF_ENV');
$priorDb = getenv('WEB_DB_NAME');
$priorPricing = getenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED');
$priorPreview = getenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED');
try {
    putenv('SIF_ENV=development');
    putenv('WEB_DB_NAME=web_dev');
    putenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED');
    putenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED');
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
} finally {
    foreach ([
        'SIF_ENV' => $priorEnv,
        'WEB_DB_NAME' => $priorDb,
        'WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED' => $priorPricing,
        'WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED' => $priorPreview,
    ] as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}
echo "UC014 DEV activation policy: {$count} PASS (no DB, no SMTP, no payment)\n";
