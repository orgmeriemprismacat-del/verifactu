<?php
declare(strict_types=1);

/** Shared normalized reader. No token translation, writes or legacy fallback. */
final class IntranetRbacAuthorization
{
    public const MODE = 'INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED';

    public static function assertLabMode(): void
    {
        if (getenv(self::MODE) !== '1' || getenv('SIF_ENV') !== 'test') {
            throw new RuntimeException('RBAC_RUNTIME_CUTOVER_NOT_ENABLED', 503);
        }
    }

    public function __construct(private mysqli $db)
    {
        $this->assertDatabase();
    }

    private function assertDatabase(): void
    {
        self::assertLabMode();
        try {
            $result = $this->db->query('SELECT DATABASE(),@@autocommit');
            if ($result === false) throw new RuntimeException();
            try { $row = $result->fetch_row(); } finally { $result->free(); }
            $schema = $row[0] ?? null;
            if (!in_array($row[1] ?? null, [1,'1'], true) || !is_string($schema) || ($schema !== 'sif_test_uc001_identity_intra'
                && preg_match('/^migration_lab_intra_rbac_[a-f0-9]{12}$/D', $schema) !== 1)) {
                throw new RuntimeException();
            }
            // SET TRANSACTION fails if an explicit transaction is active. It
            // cannot commit that transaction or authorize from its old snapshot.
            // The reader owns SELECT-only connections; the next read is readonly.
            if ($this->db->query('SET TRANSACTION READ ONLY') !== true) throw new RuntimeException();
            if (!$this->db->set_charset('utf8mb4')) throw new RuntimeException();
        } catch (Throwable) {
            throw new RuntimeException('RBAC_RUNTIME_DATABASE_UNAVAILABLE', 503);
        }
    }

    /** @return list<list<mixed>> */
    private function rows(string $sql, array $params, int $columns): array
    {
        $this->assertDatabase();
        $stmt = null;
        try {
            $stmt = $this->db->prepare($sql);
            if ($stmt === false) throw new RuntimeException();
            if ($params !== [] && $stmt->bind_param(str_repeat('s', count($params)), ...$params) !== true) {
                throw new RuntimeException();
            }
            if ($stmt->execute() !== true) throw new RuntimeException();
            $values = array_fill(0, $columns, null);
            if ($stmt->bind_result(...$values) !== true) throw new RuntimeException();
            $rows = [];
            while (true) {
                $fetched = $stmt->fetch();
                if ($fetched === false || ($fetched === null && $stmt->errno !== 0)) throw new RuntimeException();
                if ($fetched === null) break;
                $rows[] = array_map(static fn ($value) => $value, $values);
                if (count($rows) > 4096) throw new RuntimeException();
            }
            return $rows;
        } catch (Throwable) {
            throw new RuntimeException('RBAC_RUNTIME_READ_UNAVAILABLE', 503);
        } finally {
            if ($stmt !== null && $stmt !== false) {
                try { $stmt->close(); } catch (Throwable) {
                    throw new RuntimeException('RBAC_RUNTIME_READ_UNAVAILABLE', 503);
                }
            }
        }
    }

    private static function id(mixed $value): string
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^(0|[1-9][0-9]{0,9})$/D', (string) $value) !== 1
            || (float) $value > 2147483647) {
            throw new RuntimeException('RBAC_RUNTIME_ID_INVALID', 503);
        }
        return (string) $value;
    }

    public static function username(object $user): string
    {
        if (!method_exists($user, 'getUsuari')) throw new RuntimeException('RBAC_PRINCIPAL_REQUIRED', 401);
        $value = $user->getUsuari();
        $name = is_object($value) && method_exists($value, 'get') ? $value->get() : $value;
        if (!is_string($name) || $name === '' || strlen($name) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            throw new RuntimeException('RBAC_PRINCIPAL_REQUIRED', 401);
        }
        return $name;
    }

    private function userId(string $username): string
    {
        if ($username === '' || strlen($username) > 120 || preg_match('/[\x00-\x1F\x7F]/', $username) === 1) {
            throw new RuntimeException('RBAC_PRINCIPAL_REQUIRED', 401);
        }
        $rows = $this->rows('SELECT ID FROM usuaris WHERE CAST(USUARI AS BINARY)=CAST(? AS BINARY) LIMIT 2', [$username], 1);
        if (count($rows) !== 1) throw new RuntimeException('RBAC_PRINCIPAL_ABSENT_OR_AMBIGUOUS', 403);
        return self::id($rows[0][0]);
    }

    private function routeId(string $route): string
    {
        if ($route === '' || strlen($route) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $route) === 1) {
            throw new RuntimeException('RBAC_ROUTE_REQUIRED', 403);
        }
        $rows = $this->rows('SELECT ID FROM apartats WHERE CAST(URL AS BINARY)=CAST(? AS BINARY) LIMIT 2', [$route], 1);
        if (count($rows) !== 1) throw new RuntimeException('RBAC_ROUTE_ABSENT_OR_AMBIGUOUS', 403);
        return self::id($rows[0][0]);
    }

    private static function permission(string $permission): void
    {
        if (!in_array($permission, ['READ', 'WRITE'], true)) {
            throw new RuntimeException('RBAC_PERMISSION_OUTSIDE_PREPARED_SCOPE', 403);
        }
    }

    /** @return list<string> */
    public function rolesForUsername(string $username): array
    {
        $userId = $this->userId($username);
        $rows = $this->rows('SELECT ur.ROL_ID,r.ID FROM intra_user_role ur
            JOIN usuaris u ON u.ID=ur.USUARI_ID LEFT JOIN rols r ON r.ID=ur.ROL_ID
            WHERE u.ID=? AND CAST(u.USUARI AS BINARY)=CAST(? AS BINARY) ORDER BY ur.ROL_ID', [$userId, $username], 2);
        $roles = [];
        foreach ($rows as [$role, $catalog]) {
            $role = self::id($role);
            if ($role !== self::id($catalog) || in_array($role, $roles, true)) {
                throw new RuntimeException('RBAC_ROLE_CATALOG_INVALID', 503);
            }
            $roles[] = $role;
        }
        return $roles;
    }

    /** @return list<string> Legacy-shaped display bridge; never authorization. */
    public function rolesForRoute(string $route, string $permission): array
    {
        self::permission($permission);
        $rows = $this->rows('SELECT p.ROL_ID,r.ID FROM intra_apartat_permission p
            LEFT JOIN rols r ON r.ID=p.ROL_ID WHERE p.APARTAT_ID=?
            AND CAST(p.PERMISSION AS BINARY)=CAST(? AS BINARY) ORDER BY p.ROL_ID', [$this->routeId($route), $permission], 2);
        $roles = [];
        foreach ($rows as [$role, $catalog]) {
            $role = self::id($role);
            if ($role !== self::id($catalog) || in_array($role, $roles, true)) {
                throw new RuntimeException('RBAC_ROLE_CATALOG_INVALID', 503);
            }
            $roles[] = $role;
        }
        return $roles;
    }

    /** FAC044 aliases resolve against the very same normalized connection. */
    public function pendingRefundRoute(): string
    {
        require_once __DIR__ . '/PendingRefundRoute.php';
        return PendingRefundRoute::databaseUrl($this->db);
    }

    public function assertUsernameRoute(string $username, string $route, string $permission): void
    {
        self::permission($permission);
        $userId = $this->userId($username); $routeId = $this->routeId($route);
        $rows = $this->rows('SELECT EXISTS(SELECT 1 FROM usuaris u
            JOIN intra_user_role ur ON ur.USUARI_ID=u.ID JOIN rols r ON r.ID=ur.ROL_ID
            JOIN intra_apartat_permission p ON p.ROL_ID=ur.ROL_ID
            JOIN apartats a ON a.ID=p.APARTAT_ID WHERE u.ID=?
            AND CAST(u.USUARI AS BINARY)=CAST(? AS BINARY) AND a.ID=?
            AND CAST(a.URL AS BINARY)=CAST(? AS BINARY)
            AND CAST(p.PERMISSION AS BINARY)=CAST(? AS BINARY))', [$userId, $username, $routeId, $route, $permission], 1);
        if (count($rows) !== 1 || !in_array($rows[0][0], [0, 1, '0', '1'], true)) {
            throw new RuntimeException('RBAC_RUNTIME_RESULT_INVALID', 503);
        }
        if ((string) $rows[0][0] !== '1') throw new RuntimeException('RBAC_PERMISSION_DENIED', 403);
    }

    /** Reuses the existing connection selector and owns only this connection. */
    public static function withConnection(callable $operation): mixed
    {
        self::assertLabMode();
        if (!class_exists('ConnexioIntranet', false)) require_once __DIR__ . '/ConnexioIntranet.php';
        $connection = new ConnexioIntranet();
        try {
            $connection->connectarBD();
            if (!$connection->connexio instanceof mysqli) throw new RuntimeException('RBAC_RUNTIME_READ_UNAVAILABLE', 503);
            return $operation(new self($connection->connexio));
        } finally {
            $connection->desconectarBD();
        }
    }
}
