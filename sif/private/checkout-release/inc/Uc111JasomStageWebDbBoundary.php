<?php

declare(strict_types=1);

/**
 * UC-111: the selected WEB database must be pinned independently from the
 * credentials and the claimed environment, before any staging or PAY effect.
 *
 * TEST has no independent WEB schema confirmed: reuse only the isolated
 * localhost sif_legacy_test fixture already allowed by WebDatabaseConfig.
 * This class does not open connections, modify configuration or enable tests.
 */
final class Uc111JasomStageWebDbBoundary
{
    public static function expectedSchema(string $environment, array $config): string
    {
        $host = $config['host'] ?? null;
        $name = $config['name'] ?? null;
        $port = $config['port'] ?? null;
        if (!is_string($host) || $host === '' || $host !== trim($host)
            || str_starts_with($host, 'p:')
            || !is_string($name) || $name === '' || $name !== trim($name)
            || !is_string($config['user'] ?? null) || trim($config['user']) === ''
            || !is_string($config['password'] ?? null)
            || !is_int($port) || $port < 1 || $port > 65535
            || ($config['charset'] ?? null) !== 'utf8mb4') {
            throw new RuntimeException('UC111_STAGE_WEB_CONFIGURATION_UNAVAILABLE', 503);
        }

        if ($environment === 'development' && $name === 'web_dev') {
            return 'web_dev';
        }
        if ($environment === 'preproduction' && $name === 'web_pre') {
            return 'web_pre';
        }
        if ($environment === 'test'
            && in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $name) === 1) {
            return $name;
        }
        throw new RuntimeException('UC111_STAGE_WEB_CONFIGURATION_UNAVAILABLE', 503);
    }

    /** @param array<string, mixed> $session */
    public static function assertSelectedSession(array $session, string $expectedSchema): void
    {
        if (!is_string($session['selected_schema'] ?? null)
            || $session['selected_schema'] !== $expectedSchema
            || !in_array($session['autocommit_enabled'] ?? null, [1, '1'], true)) {
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNAVAILABLE', 503);
        }
    }
}
