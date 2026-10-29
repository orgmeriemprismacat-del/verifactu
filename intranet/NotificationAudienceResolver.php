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
     * La revocacio del rol ha d'anul.lar IMMEDIATAMENT la consulta d'avisos,
     * independentment de les files ja assignades a notificacions_usuaris.
     *
     * @param array<string,list<string>> $requiredRolesByOrigin
     * @return list<string>
     */
    public static function allowedOriginsForUser(
        mysqli $db,
        int $userId,
        array $requiredRolesByOrigin
    ): array {
        if ($userId < 1) {
            throw new DomainException('Invalid notification user');
        }
        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('Cannot select UTF-8 for notification access');
        }
        // The source role-name column uses an accent-insensitive collation.
        // Preserve each role name as a distinct byte sequence before PHP's
        // exact policy comparison; DISTINCT must not coalesce accented aliases.
        $stmt = $db->prepare(
            'SELECT DISTINCT CAST(UPPER(r.ROL) AS BINARY)
             FROM intra_user_role ur
             JOIN rols r ON r.ID = ur.ROL_ID
             WHERE ur.USUARI_ID = ?
               AND OCTET_LENGTH(r.ROL) = CHAR_LENGTH(r.ROL)'
        );
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Notification role query preparation failed');
        }
        $currentRoles = [];
        try {
            if ($stmt->bind_param('i', $userId) !== true
                || $stmt->execute() !== true
                || $stmt->bind_result($role) !== true) {
                throw new RuntimeException('Notification role query failed');
            }
            while (true) {
                $fetched = $stmt->fetch();
                if ($fetched === null) {
                    // mysqli::fetch() also reports truncation as NULL.
                    // A nonzero statement errno cannot be a successful EOF.
                    if ($stmt->errno !== 0) {
                        throw new RuntimeException('Notification audience role read incomplete');
                    }
                    break;
                }
                if ($fetched !== true) {
                    throw new RuntimeException('Notification audience role read failed');
                }
                $currentRoles[(string) $role] = true;
            }
        } finally {
            $stmt->close();
        }

        $allowed = [];
        foreach ($requiredRolesByOrigin as $origin => $required) {
            if (!in_array($origin, ['SIF','WEB','INTRANET'], true)
                || !is_array($required)) {
                throw new DomainException('Invalid origin access policy');
            }
            if ($required === []) {
                continue; // no configured grants = DENY
            }
            foreach ($required as $roleName) {
                if (!is_string($roleName)
                    || !in_array($roleName, self::parseRoleNames($roleName), true)) {
                    throw new DomainException('Invalid notification access role');
                }
                if (isset($currentRoles[$roleName])) {
                    $allowed[] = $origin;
                    break;
                }
            }
        }
        return $allowed;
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
             WHERE CAST(UPPER(r.ROL) AS BINARY) IN (' . $marks . ')
               AND OCTET_LENGTH(r.ROL) = CHAR_LENGTH(r.ROL)
             ORDER BY u.ID ASC LIMIT 101'
        );
        $params = array_values($roles);
        $types = str_repeat('s', count($params));
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Notification recipient query preparation failed');
        }
        $users = [];
        try {
            if ($stmt->bind_param($types, ...$params) !== true
                || $stmt->execute() !== true
                || $stmt->bind_result($userId) !== true) {
                throw new RuntimeException('Notification recipient query failed');
            }
            while (true) {
                $fetched = $stmt->fetch();
                if ($fetched === null) {
                    if ($stmt->errno !== 0) {
                        throw new RuntimeException('Notification recipient read incomplete');
                    }
                    break;
                }
                if ($fetched !== true) {
                    throw new RuntimeException('Notification recipient read failed');
                }
                $users[] = (int) $userId;
            }
        } finally {
            $stmt->close();
        }
        if ($users === []) {
            throw new DomainException('No authorized recipients found for configured roles');
        }
        if (count($users) > 100) {
            throw new DomainException('Too many notification recipients for one event');
        }
        return $users;
    }
}
