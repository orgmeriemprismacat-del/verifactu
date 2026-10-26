<?php

declare(strict_types=1);

/** Inert until explicitly configured. No roles or fiscal reasons are invented. */
final class Uc075CancellationConfig
{
    public static function load(): array
    {
        return [
            'enabled' => getenv('SIF_UC075_INTRANET_ENABLED') === '1',
            'approval_roles' => self::list('SIF_UC075_APPROVAL_ROLES'),
            'execution_roles' => self::list('SIF_UC075_EXECUTION_ROLES'),
            'reason_codes' => self::list('SIF_UC075_ANULACIO_REASON_CODES'),
        ];
    }

    public static function assertReady(array $config): void
    {
        if (($config['enabled'] ?? false) !== true
            || ($config['reason_codes'] ?? []) === []
            || ($config['approval_roles'] ?? []) === []
            || ($config['execution_roles'] ?? []) === []) {
            throw new RuntimeException('El circuit d’anul·lació fiscal no està habilitat o configurat', 503);
        }
    }

    private static function list(string $name): array
    {
        $values = array_values(array_unique(array_filter(array_map(
            static fn (string $v): string => strtoupper(trim($v)),
            explode(',', (string) (getenv($name) ?: ''))
        ))));
        foreach ($values as $value) {
            if (preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $value) !== 1) {
                return [];
            }
        }
        return $values;
    }
}
