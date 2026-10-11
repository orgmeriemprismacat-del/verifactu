<?php
declare(strict_types=1);

/**
 * Resol una audiència administradora estrictament per RBAC normalitzat.
 * NO interpreta els rols serialitzats legacy (usuaris.ROLS) ni permet triar
 * destinataris des de dades d'un esdeveniment SIF o d'un payload del navegador.
 */
final class NotificationAudienceResolver
{
    /** @return list<string> */
    public static function parseRoleNames(string $configured): array
    {
        $names = [];
        foreach (explode(',', $configured) as $raw) {
            $value = strtoupper(trim($raw));
            if ($value === '') continue;
            if (strlen($value) > 20 || preg_match('/^[A-Z0-9_:-]+$/D', $value) !== 1) {
                throw new DomainException('Invalid notification audience role name');
            }
            $names[$value] = true;
        }
        if (count($names) > 10) {
            throw new DomainException('Too many notification audience roles');
        }
        return array_keys($names);
    }

    /**
     * @param list<string> $roles Provenen exclusivament de configuracio servidor.
     * @return list<int> IDs unics dels usuaris del rol, max 100.
     */
    public static function usersWithRoles(mysqli $db, array $roles): array
    {
        if ($roles === [] || count($roles) > 10) {
            throw new DomainException('Notification audience roles are required');
        }
        foreach ($roles as $role) {
            if (!is_string($role) || !in_array($role, self::parseRoleNames($role), true)) {
                throw new DomainException('Invalid notification role');
            }
        }
        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('Cannot use UTF-8 for notification audience');
        }
        $marks = implode(', ', array_fill(0, count($roles), '?'));
        $stmt = $db->prepare(
            'SELECT DISTINCT u.ID
             FROM usuaris u
             JOIN intra_user_role ur ON ur.USUARI_ID = u.ID
             JOIN rols r ON r.ID = ur.ROL_ID
             WHERE UPPER(r.ROL) IN (' . $marks . ')
             ORDER BY u.ID ASC LIMIT 101'
        );
        $params = array_values($roles);
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->bind_result($userId);
        $users = [];
        while ($stmt->fetch()) {
            $users[] = (int) $userId;
        }
        $stmt->close();
        if ($users === []) {
            throw new DomainException('No authorized recipients found for configured roles');
        }
        if (count($users) > 100) {
            throw new DomainException('Too many notification recipients for one event');
        }
        return $users;
    }
}
