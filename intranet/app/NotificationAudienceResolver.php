<?php
declare(strict_types=1);

/**
 * Resol l'audiència amb els rols vigents de l'apartat de notificacions.
 * Els helpers de RBAC normalitzat es conserven per compatibilitat; el DEV
 * actual fa servir usuaris.ROLS. Cap payload pot escollir destinataris.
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
        $stmt = $db->prepare(
            'SELECT DISTINCT UPPER(r.ROL)
             FROM intra_user_role ur
             JOIN rols r ON r.ID = ur.ROL_ID
             WHERE ur.USUARI_ID = ?'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->bind_result($role);
        $currentRoles = [];
        while ($stmt->fetch()) {
            $currentRoles[(string) $role] = true;
        }
        $stmt->close();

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
     * Canonical DEV notification audience: the same numeric legacy roles used
     * by usuaris.ROLS, apartats.ROLS_VISUALITZAR and the INTRA menu.
     * No additional per-origin environment role grants and no normalized-RBAC
     * cutover on the live DEV host. The caller must check the exact route.
     *
     * @return list<int>
     */
    public static function usersAllowedByApartat(mysqli $db, string $route = '/notificacions/'): array
    {
        if ($route !== '/notificacions/') throw new DomainException('Unknown notification route');
        return self::readersForSection($db, $route);
    }

    /** FAC-044 additionally requires a live per-case grant from SIF. */
    public static function pendingRefundReaders(mysqli $db): array
    {
        require_once __DIR__ . '/PendingRefundRoute.php';
        $route = PendingRefundRoute::databaseUrl($db);
        return array_values(array_intersect(self::usersAllowedByApartat($db),
            self::readersForSection($db, $route)));
    }

    private static function readersForSection(mysqli $db, string $route): array
    {
        $acl = self::readSectionAcl($db, $route, 'ROLS_VISUALITZAR');
        if ($acl === '') {
            throw new DomainException('Notifications section has no configured reader roles');
        }
        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('Cannot configure notification audience charset');
        }
        // An exact numeric role intersection, not LIKE or substring matching.
        // These excluded historical IDs match the DEV sidebar visibility rule.
        $stmt = $db->prepare(
            "SELECT u.ID
             FROM usuaris u
             WHERE EXISTS (
               SELECT 1 FROM rols r
               WHERE r.ID > 0 AND r.ID NOT IN (10,11,12,72)
                 AND LOCATE(CONCAT('|', CAST(r.ID AS CHAR), '|'),
                            CONCAT('|', COALESCE(u.ROLS,''), '|')) > 0
                 AND LOCATE(CONCAT('|', CAST(r.ID AS CHAR), '|'),
                            CONCAT('|', ?, '|')) > 0
             )
             ORDER BY u.ID LIMIT 101"
        );
        $stmt->bind_param('s', $acl);
        $stmt->execute();
        $stmt->bind_result($recipientId);
        $recipients = [];
        while ($stmt->fetch()) {
            $recipients[] = (int) $recipientId;
        }
        $stmt->close();
        if ($recipients === [] || count($recipients) > 100) {
            throw new DomainException('Missing or excessive recipients for notifications section');
        }
        return $recipients;
    }

    /** Recheck current DB roles and historical menu exclusions for direct AJAX too. */
    public static function assertCanReadApartat(mysqli $db, int $userId): void
    {
        if ($userId < 1) throw new RuntimeException('Notification access forbidden', 403);
        $acl = self::readSectionAcl($db, '/notificacions/', 'ROLS_VISUALITZAR');
        $stmt = $db->prepare("SELECT 1 FROM usuaris u WHERE u.ID = ? AND EXISTS (
            SELECT 1 FROM rols r WHERE r.ID > 0 AND r.ID NOT IN (10,11,12,72)
            AND LOCATE(CONCAT('|', CAST(r.ID AS CHAR), '|'), CONCAT('|', COALESCE(u.ROLS,''), '|')) > 0
            AND LOCATE(CONCAT('|', CAST(r.ID AS CHAR), '|'), CONCAT('|', ?, '|')) > 0)");
        $stmt->bind_param('is', $userId, $acl);
        $stmt->execute();
        $stmt->bind_result($allowed);
        $found = $stmt->fetch() === true;
        $stmt->close();
        if (!$found) throw new RuntimeException('Notification access forbidden', 403);
    }

    /** Manage/synchronize is stricter than reading one's personal inbox. */
    public static function assertCanManageApartat(
        mysqli $db, object $user, string $route = '/notificacions/'
    ): void {
        if (!method_exists($user, 'tePermisVisualitzacio')) {
            throw new RuntimeException('Invalid notifications actor', 401);
        }
        $acl = self::readSectionAcl($db, $route, 'ROLS_EDITAR');
        if ($acl === '' || !$user->tePermisVisualitzacio($acl)) {
            throw new RuntimeException('Notifications synchronization access forbidden', 403);
        }
    }

    /** Exact catalog row; never infer privileges from a URL, env or caller role. */
    private static function readSectionAcl(mysqli $db, string $route, string $column): string
    {
        $refundReader = in_array($route, ['/gestio/devolucions/', '/facturacio/gestio-devolucions/'], true)
            && $column === 'ROLS_VISUALITZAR';
        if (!$refundReader && ($route !== '/notificacions/' || !in_array($column, ['ROLS_VISUALITZAR','ROLS_EDITAR'], true))) {
            throw new DomainException('Unknown notification section policy');
        }
        $stmt = $db->prepare('SELECT ' . $column . ' FROM apartats WHERE URL = ? LIMIT 2');
        $stmt->bind_param('s', $route);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows !== 1) {
            $stmt->close();
            throw new DomainException('Missing or ambiguous notifications section');
        }
        $stmt->bind_result($rawAcl);
        $stmt->fetch();
        $stmt->close();
        $acl = trim((string)$rawAcl);
        if ($acl !== '' && preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\|(?:0|[1-9][0-9]{0,9}))*$/D', $acl) !== 1) {
            throw new DomainException('Invalid notifications section roles');
        }
        return $acl;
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
