<?php
// Optional external entitlement check. DEV does not contact the live provider by default.
$carnetJove = false;
if (filter_var(getenv('WEB_CARNET_JOVE_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    $endpoint = trim((string) getenv('WEB_CARNET_JOVE_WSDL'));
    $login = trim((string) getenv('WEB_CARNET_JOVE_USER'));
    $password = getenv('WEB_CARNET_JOVE_PASSWORD');
    if (!class_exists('SoapClient') || !str_starts_with($endpoint, 'https://')
        || $login === '' || !is_string($password) || $password === '') {
        throw new RuntimeException('CARNET_JOVE_CONFIGURATION_INVALID');
    }
    $client = new SoapClient($endpoint, ['exceptions' => true, 'connection_timeout' => 10,
        'cache_wsdl' => WSDL_CACHE_NONE]);
    $result = $client->__soapCall('usuariExistent', [[
        'login' => $login, 'password' => $password, 'numeroDocument' => $doc,
    ]]);
    $value = is_object($result) ? ($result->return ?? null) : (is_array($result) ? ($result['return'] ?? null) : null);
    // Only an explicit provider denial allows Alumne PrisMa fallback.
    // Null, unknown shapes and empty answers are verification failures.
    if (!in_array($value, [true, false, 'true', 'false'], true)) {
        throw new RuntimeException('CARNET_JOVE_RESPONSE_INVALID', 503);
    }
    $carnetJove = $value === true || $value === 'true';
}
