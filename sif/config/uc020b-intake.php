<?php

declare(strict_types=1);

// UC-020b private SIF intake, disabled unless explicitly configured in DEV.
// Configuration is not an approval of the requested documentary entitlement.
if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_INTAKE_DEV_ENABLED')==='1')
    && !(\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT')
        && \Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT_INTAKE'))) {
    throw new \RuntimeException('UC020b pending-case intake is disabled.',503);
}
$decode = static function(string $key): array {
    $raw = getenv($key);
    if (!is_string($raw) || $raw === '' || strlen($raw)>16384) {
        throw new \RuntimeException('UC020b intake policy is not configured.',503);
    }
    try { $value=json_decode($raw,true,16,JSON_THROW_ON_ERROR); }
    catch(\JsonException $e){ throw new \RuntimeException('UC020b intake policy JSON invalid.',503); }
    if(!is_array($value)||$value===[]) {
        throw new \RuntimeException('UC020b intake policy is empty.',503);
    }
    return $value;
};
// Validate nested JSON shapes before passing them into typed PHP services.
// A string in product_codes or beneficiary_roles must fail as configuration,
// never as an unclassified TypeError during case registration.
$roleList = static function (array $values, string $reason, string $pattern): array {
    if (!array_is_list($values) || count($values) > 100) {
        throw new \RuntimeException($reason, 503);
    }
    foreach ($values as $value) {
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new \RuntimeException($reason, 503);
        }
    }
    return $values;
};

$requestRoles = isset($intranetDiscountAuthorization)
    && $intranetDiscountAuthorization instanceof \Prisma\Sif\Service\DiscountSectionIntranetAcl
    ? $intranetDiscountAuthorization->intakeRoles()
    : $roleList(
    $decode('SIF_UC020B_INTAKE_REQUEST_ROLES_JSON'),
    'UC020B_INTAKE_REQUEST_ROLES_INVALID',
    '/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D'
);
$pendingStates = $roleList(
    $decode('SIF_UC020B_INTAKE_PENDING_STATES_JSON'),
    'UC020B_INTAKE_PENDING_STATES_INVALID',
    '/^[A-Z][A-Z0-9_]{1,39}$/D'
);
$beneficiaryRoles = $roleList(
    $decode('SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON'),
    'UC020B_INTAKE_BENEFICIARY_ROLES_INVALID',
    '/^[A-Z][A-Z0-9_]{1,29}$/D'
);
$rules = $decode('SIF_UC020B_INTAKE_RULES_JSON');
if (array_is_list($rules)) {
    throw new \RuntimeException('UC020B_INTAKE_RULES_INVALID', 503);
}
foreach ($rules as $type => $rule) {
    if (!in_array((string)$type, ['5','6','7','8'], true)
        || !is_array($rule)
        || !is_string($rule['rule_code'] ?? null)
        || preg_match('/^[A-Z][A-Z0-9_.:-]{2,59}$/D', $rule['rule_code']) !== 1
        || !is_string($rule['rule_version'] ?? null)
        || preg_match('/^[A-Za-z0-9_.:-]{1,40}$/D', $rule['rule_version']) !== 1) {
        throw new \RuntimeException('UC020B_INTAKE_RULES_INVALID', 503);
    }
    $products = $rule['product_codes'] ?? null;
    if (!is_array($products) || !array_is_list($products)
        || $products === [] || count($products) > 100) {
        throw new \RuntimeException('UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID', 503);
    }
    foreach ($products as $product) {
        if (!is_string($product)
            || preg_match('/^[A-Z0-9_.:-]{1,40}$/D', $product) !== 1) {
            throw new \RuntimeException('UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID', 503);
        }
    }
}
return [
    'request_roles'=>$requestRoles,
    'pending_states'=>$pendingStates,
    'beneficiary_roles'=>$beneficiaryRoles,
    'rules'=>$rules,
];
