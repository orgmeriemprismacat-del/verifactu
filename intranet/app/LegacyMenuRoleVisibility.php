<?php
declare(strict_types=1);
/** Menu visibility only; never grants READ or authorization for an action. */
final class LegacyMenuRoleVisibility
{
    /** @return array{0:string,1:list<string>} */
    public static function predicate(array $roles): array
    {
        return self::forColumn($roles, "funcionalitats.ROLS");
    }

    /** Sidebar metadata visibility; an action still needs its runtime authorizer. */
    public static function apartatPredicate(array $roles): array
    {
        [$where, $params] = self::forColumn($roles, "apartats.ROLS_VISUALITZAR");
        // Validar descomptes uses exactly its apartats ACL, including any
        // numeric role formerly hidden by the historical menu exclusions.
        [$discounts, $discountParams] = self::forColumn($roles, "apartats.ROLS_VISUALITZAR", true);
        return ['(' . $where . " OR (apartats.URL IN ('/alumnes/validar-descomptes/', '/dades/historic/validacio-descomptes/', '/developer/registre-accessos/') AND "
            . $discounts . '))', array_merge($params, $discountParams)];
    }

    private static function forColumn(array $roles, string $column, bool $includeExcluded = false): array
    {
        $canonical = [];
        foreach ($roles as $role) {
            if (!is_string($role) || preg_match('/^(0|[1-9][0-9]{0,9})$/D', $role) !== 1
                || (float) $role > 2147483647
                || (!$includeExcluded && in_array($role, ['10','11','12','72'], true))) continue;
            $canonical[$role] = $role;
        }
        $roles = array_values($canonical);
        if ($roles === []) return ['0=1', []];
        $marks = implode(',', array_fill(0, count($roles), '?'));
        return ["EXISTS (SELECT 1 FROM rols menu_role WHERE "
            . "CAST(menu_role.ID AS CHAR) IN ($marks) AND "
            . "LOCATE(CONCAT('|',CAST(menu_role.ID AS CHAR),'|'),"
            . "CONCAT('|',COALESCE($column,''),'|')) > 0)", $roles];
    }
}

