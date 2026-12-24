<?php

declare(strict_types=1);

/**
 * UC-111 Secretaria HTTP cutover boundary. It does not read a session,
 * connect to a database or authorize a particular secretary. Those checks
 * remain mandatory inside the handler after this conservative kill switch.
 *
 * Installing this file does not activate the route: both independent gates
 * default OFF. Production additionally requires a production-only gate.
 */
final class NoviceSecretaryRuntimeGate
{
    public static function enabled(
        string $environment,
        bool $decisionEnabled,
        bool $cutoverQualified,
        bool $productionEnabled
    ): bool {
        if (!$decisionEnabled || !$cutoverQualified) {
            return false;
        }
        if (in_array($environment, ['development', 'test', 'preproduction'], true)) {
            return true;
        }
        return $environment === 'production' && $productionEnabled;
    }

    public static function fromEnvironment(): bool
    {
        require_once __DIR__.'/TransitionalBusinessRuntime.php';
        if (in_array(getenv('SIF_ENV'),['preproduction','production'],true)
            && !TransitionalBusinessRuntime::enabled('NOVICE')) return false;
        return self::enabled(
            (string) (getenv('SIF_ENV') ?: ''),
            getenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED') === '1',
            getenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED') === '1',
            getenv('SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED') === '1'
        );
    }
}
