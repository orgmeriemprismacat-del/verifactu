<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class LegacyDivergenceContract
{
    public const VERSION = 'UC053-LIVE-1';

    public static function scope(array $scope): array
    {
        if (array_diff(array_keys($scope), ['invoice_uuids', 'enrollment_ids']) !== []) {
            throw SifException::validation('Unknown UC-053 scope field');
        }
        $result = [];
        foreach (['invoice_uuids', 'enrollment_ids'] as $key) {
            $values = $scope[$key] ?? [];
            if (!is_array($values) || !array_is_list($values) || count($values) > 200) {
                throw SifException::validation('UC-053 scope must contain at most 200 explicit identities per kind');
            }
            $set = [];
            foreach ($values as $value) {
                if ($key === 'invoice_uuids') $value = self::uuid($value);
                elseif ((!is_int($value) && !is_string($value))
                    || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
                    || (int) $value > 2147483647) {
                    throw SifException::validation('Invalid enrollment scope ID');
                }
                $set[(string) $value] = (string) $value;
            }
            $result[$key] = array_values($set);
            sort($result[$key], SORT_STRING);
        }
        if ($result['invoice_uuids'] === [] && $result['enrollment_ids'] === []) {
            throw SifException::validation('UC-053 requires an explicit bounded scope');
        }
        return $result;
    }

    public static function uuid(mixed $uuid): string
    {
        if (!is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $uuid)) {
            throw SifException::validation('Invalid UC-053 UUID');
        }
        return strtolower($uuid);
    }

    public static function token(mixed $value, int $max = 120): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9_.:@|\/-]{1,' . $max . '}$/D', $value)) {
            throw SifException::validation('Invalid UC-053 trace identifier');
        }
        return $value;
    }

    public static function hash(array $value): string
    {
        return hash('sha256', self::json($value));
    }

    public static function json(array $value): string
    {
        $sort = static function (mixed $v) use (&$sort): mixed {
            if (!is_array($v)) return $v;
            if (!array_is_list($v)) ksort($v, SORT_STRING);
            foreach ($v as $k => $child) $v[$k] = $sort($child);
            return $v;
        };
        return json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function stableUuid(string $identity): string
    {
        $hex = hash('sha256', 'UC053|' . $identity);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-5' . substr($hex, 13, 3)
            . '-8' . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
    }

    public static function authorize(array $actor, array $allowedRoles): array
    {
        if ($allowedRoles === [] || !is_array($actor['roles'] ?? null)) {
            throw SifException::forbidden('UC-053 role is not authorized');
        }
        foreach ($actor['roles'] as $role) self::token($role, 40);
        foreach ($allowedRoles as $role) self::token($role, 40);
        if (array_intersect($actor['roles'], $allowedRoles) === []) throw SifException::forbidden('UC-053 role is not authorized');
        if (strlen(implode(',', $actor['roles'])) > 80) throw SifException::validation('UC-053 actor roles exceed audit capacity');
        foreach (['actor_id', 'request_id', 'correlation_id'] as $key) self::token($actor[$key] ?? null);
        return $actor;
    }
}
