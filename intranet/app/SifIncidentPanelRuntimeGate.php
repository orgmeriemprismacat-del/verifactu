<?php
declare(strict_types=1);

/**
 * Preparatory UC-008 overlay. Configuration is not deployment approval.
 * Disabled unless explicitly enabled in DEV with its session bootstrap present.
 */
final class SifIncidentPanelRuntimeGate
{
    public static function isEnabled(string $root): bool
    {
        return getenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED') === '1'
            && in_array(getenv('SIF_ENV'), ['dev', 'development'], true)
            && is_file($root . '/app/inc/comprovarSessio.php')
            && is_readable($root . '/app/inc/comprovarSessio.php');
    }

    public static function allowRequest(string $root): bool
    {
        if (self::isEnabled($root)) {
            return true;
        }
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode([
            'ok' => false,
            'error_code' => 'UC008_PANEL_NOT_ENABLED',
            'error' => 'SIF incident panel unavailable',
        ]);
        return false;
    }
}
