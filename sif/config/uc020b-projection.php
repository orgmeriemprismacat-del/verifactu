<?php

declare(strict_types=1);

// Internal UC-020b project price API. Disabled in every environment by default.
// This does not configure or approve any documentary entitlement, price,
// new retention rule or all-channel payment fence. Manual review does not
// require student reacceptance (decision -03).
if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_PROJECTION_DEV_ENABLED')==='1')
    && !(\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT')
        && \Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION'))) {
    throw new RuntimeException('UC020b projection endpoint disabled.', 503);
}
$readJson = static function (string $key, bool $list = false): array {
    $raw = getenv($key);
    if (!is_string($raw) || $raw === '' || strlen($raw) > 12000) {
        throw new RuntimeException('UC020b projection policy not configured.',503);
    }
    try {
        $parsed = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new RuntimeException('UC020b projection policy malformed.',503);
    }
    if (!is_array($parsed) || $parsed === [] || array_is_list($parsed) !== $list) {
        throw new RuntimeException('UC020b projection policy shape invalid.',503);
    }
    return $parsed;
};

$webDsn = getenv('SIF_UC020B_PROJECTION_WEB_WRITE_DSN');
$webUser = getenv('SIF_UC020B_PROJECTION_WEB_WRITE_USER');
$webPassword = getenv('SIF_UC020B_PROJECTION_WEB_WRITE_PASSWORD');
if (!is_string($webDsn) || !str_starts_with($webDsn, 'mysql:')
    || !preg_match('/(?:^|;)dbname='.preg_quote(\Prisma\Sif\Service\TransitionalBusinessRuntime::schema('web'),'/').'(?:;|$)/D', substr($webDsn,6))
    || (getenv('SIF_ENV')!=='development' && (substr_count(strtolower($webDsn),'dbname=')!==1
        || $webUser===getenv('SIF_LEGACY_DB_USER') || $webPassword===getenv('SIF_LEGACY_DB_PASSWORD') || $webPassword===''))
    || !is_string($webUser) || $webUser === ''
    || !is_string($webPassword)) {
    throw new RuntimeException('UC020b WEB-DEV writer connection missing.',503);
}

$grantCodes = $readJson('SIF_UC020B_PROJECTION_GRANT_CODES_JSON');
$roles = isset($intranetDiscountAuthorization)
    && $intranetDiscountAuthorization instanceof \Prisma\Sif\Service\DiscountSectionIntranetAcl
    ? $intranetDiscountAuthorization->projectionRolesByAction($grantCodes)
    : $readJson('SIF_UC020B_PROJECTION_ROLES_JSON');

return [
    'roles_by_action' => $roles,
    // bind-approved-amount and reconcile-notification need distinct, explicitly
    // approved roles/case grants. No role or code is supplied by this template.
    'grant_codes_by_action' => $grantCodes,
    'pending_operation_statuses' => $readJson('SIF_UC020B_PROJECTION_PENDING_STATUSES_JSON',true),
    'web_writer' => ['dsn'=>$webDsn,'user'=>$webUser,'password'=>$webPassword],
    // An explicitly deployed private provider supplies six independent
    // closures. No PHP source, dynamic class or callback comes from JSON/POST.
    'hooks_path' => dirname(__DIR__).'/config/private/uc020b-projection-hooks.php',
];
