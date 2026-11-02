<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

$values = [
    'SIF_ENV' => 'development',
    'SIF_UC020B_WEB_STAGE_DEV_ENABLED' => '1',
    'SIF_UC020B_WEB_STAGE_ROLES_JSON' => '["WEB_PENDING_OPERATOR"]',
    'SIF_UC020B_WEB_STAGE_OPERATION_TYPE' => 'CURS_DOCUMENT_PENDENT',
    'SIF_UC020B_WEB_STAGE_CLASSIFICATION' => 'AWAITING_REVIEW',
    'SIF_UC020B_WEB_STAGE_CLASSIFICATION_REASON' => 'DOCUMENT_NOT_REVIEWED',
    'SIF_UC020B_WEB_STAGE_PENDING_STATUS' => 'PENDING_VALIDATION',
    'SIF_UC020B_WEB_STAGE_BENEFICIARY_ROLE' => 'BENEFICIARY',
    'SIF_UC020B_WEB_STAGE_TYPE_PRODUCTS_JSON' => '',
];
$saved = [];
foreach ($values as $name => $value) {
    $saved[$name] = getenv($name);
    putenv($name . '=' . $value);
}
$passed = 0;
$check = static function (bool $ok, string $description) use (&$passed): void {
    if (!$ok) throw new RuntimeException('UC020b staging policy: ' . $description);
    ++$passed;
};
try {
    $policy = require dirname(__DIR__) . '/config/uc020b-stage.php';
    $check($policy['roles'] === ['WEB_PENDING_OPERATOR'], 'explicit role retained');
    $check(array_keys($policy['type_products']) === [5,6,7,8], 'four categories by default');
    foreach ([5,6,7,8] as $type) {
        $check($policy['type_products'][$type] === ['TOTS'], 'business product scope');
    }
    $check($policy['pending_status'] === 'PENDING_VALIDATION', 'status is still explicit');
    putenv('SIF_UC020B_WEB_STAGE_TYPE_PRODUCTS_JSON={"5":["CURS_A"]}');
    $explicit = require dirname(__DIR__) . '/config/uc020b-stage.php';
    $check(array_keys($explicit['type_products']) === [5]
        && $explicit['type_products'][5] === ['CURS_A'], 'narrow SIF override');
    putenv('SIF_UC020B_WEB_STAGE_DEV_ENABLED=0');
    try {
        require dirname(__DIR__) . '/config/uc020b-stage.php';
        throw new RuntimeException('Default scope activated disabled SIF');
    } catch (RuntimeException $error) {
        $check($error->getCode() === 503, 'disabled SIF stays denied');
    }
} finally {
    foreach ($saved as $name => $value) {
        $value === false ? putenv($name) : putenv($name . '=' . $value);
    }
}
echo "UC020b SIF staging catalogue: {$passed} PASS / 0 FAIL (pure, no DB)\n";
