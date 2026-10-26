<?php

declare(strict_types=1);

// UC-020b private SIF intake, disabled unless explicitly configured in DEV.
// Configuration is not an approval of the requested documentary entitlement.
if (getenv('SIF_ENV') !== 'development'
    || getenv('SIF_UC020B_INTAKE_DEV_ENABLED') !== '1') {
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
return [
    'request_roles'=>$decode('SIF_UC020B_INTAKE_REQUEST_ROLES_JSON'),
    'pending_states'=>$decode('SIF_UC020B_INTAKE_PENDING_STATES_JSON'),
    'beneficiary_roles'=>$decode('SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON'),
    'rules'=>$decode('SIF_UC020B_INTAKE_RULES_JSON'),
];
