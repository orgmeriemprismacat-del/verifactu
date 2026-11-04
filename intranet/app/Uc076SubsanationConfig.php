<?php
declare(strict_types=1);

/** Channel configuration only; the signed SIF endpoint rechecks its own policy. */
final class Uc076SubsanationConfig
{
    public static function load(): array
    {
        $config = ['enabled' => getenv('SIF_UC076_INTRANET_ENABLED') === '1'];
        foreach (['approval_roles' => 'APPROVAL_ROLES', 'execution_roles' => 'EXECUTION_ROLES',
            'reason_codes' => 'SUBSANACIO_REASON_CODES'] as $key => $suffix) {
            $config[$key] = array_values(array_unique(array_filter(array_map(
                static fn (string $v): string => strtoupper(trim($v)),
                explode(',', (string) (getenv('SIF_UC076_' . $suffix) ?: ''))
            ))));
        }
        return $config;
    }

    public static function assertReady(array $config): void
    {
        if (($config['enabled'] ?? false) !== true) throw new RuntimeException('Circuit UC-076 deshabilitat', 503);
        foreach (['approval_roles', 'execution_roles', 'reason_codes'] as $key) {
            $values = $config[$key] ?? null;
            if (!is_array($values) || !array_is_list($values) || $values === []) {
                throw new RuntimeException('Configuració UC-076 incompleta', 503);
            }
            foreach ($values as $value) {
                if (!is_string($value) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $value) !== 1) {
                    throw new RuntimeException('Configuració UC-076 invàlida', 503);
                }
            }
        }
        if (in_array(getenv('SIF_ENV'), ['preproduction', 'production'], true)) {
            // Native entrypoints share the common identity and target boundary;
            // a UC076 flag alone must never enable an unreviewed PRE/PROD channel.
            require_once dirname(__DIR__) . '/Uc001ReadChannelGate.php';
            Uc001ReadChannelGate::assertReady('SIF_UC076_INTRANET_ENABLED');
            Uc001ReadChannelGate::assertSifTarget((string) getenv('SIF_INTERNAL_API_URL'),
                (string) (getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'));
        }
    }
}
