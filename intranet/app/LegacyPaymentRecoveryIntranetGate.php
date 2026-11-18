<?php

declare(strict_types=1);

/**
 * Disabled-by-default administrative view guard for V1 economic history.
 * The corresponding SIF API independently enforces its own feature gate,
 * HMAC anti-replay signature and separate financial-review role.
 */
final class LegacyPaymentRecoveryIntranetGate
{
    public static function assertEnabled(array $server): void
    {
        $expected = strtolower(trim((string) getenv('INTRANET_LEGACY_RECOVERY_EXPECTED_HOST')));
        $host = strtolower(trim((string) ($server['HTTP_HOST'] ?? '')));
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED') !== '1'
            || $expected === ''
            || !preg_match('/^[a-z0-9.-]+$/D', $expected)
            || $expected === 'intranet.prisma.cat'
            || !hash_equals($expected, $host)) {
            throw new RuntimeException('Inspecció V1 no disponible', 503);
        }
    }

    /** @return array{identity_type:string,id:int} */
    public static function normalize(array $input): array
    {
        $keys = array_keys($input);
        sort($keys);
        if ($keys !== ['id', 'identity_type']) {
            throw new InvalidArgumentException('Camps de consulta no admesos', 422);
        }
        $type = $input['identity_type'];
        $raw = $input['id'];
        if (!is_string($type)
            || !in_array($type, ['ENROLLMENT_ID', 'LEGACY_IDPAG'], true)
            || !is_string($raw)
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $raw)
            || strlen($raw) > 10
            || (strlen($raw) === 10 && strcmp($raw, '2147483647') > 0)) {
            throw new InvalidArgumentException('Identificador intern no vàlid', 422);
        }

        $id = (int) $raw;
        if ($id <= 0 || (string) $id !== $raw) {
            throw new InvalidArgumentException('Identificador intern no vàlid', 422);
        }
        return ['identity_type' => $type, 'id' => $id];
    }
}
