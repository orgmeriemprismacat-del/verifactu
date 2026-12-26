<?php
declare(strict_types=1);

/** Both public paths refer to ONE existing FAC044 catalog row, never two grants. */
final class PendingRefundRoute
{
    public const LEGACY = '/gestio/devolucions/';
    public const FACTURACIO = '/facturacio/gestio-devolucions/';

    public static function matches(string $route): bool
    {
        return in_array($route, [self::LEGACY, self::FACTURACIO], true);
    }

    /** @param list<string> $routes actual catalog rows, not request parameters */
    public static function unique(array $routes): string
    {
        if (count($routes) !== 1 || !is_string($routes[0] ?? null) || !self::matches($routes[0])) {
            throw new RuntimeException('FAC044_ROUTE_MISSING_OR_AMBIGUOUS', 403);
        }
        return $routes[0];
    }

    public static function databaseUrl(mysqli $db): string
    {
        return self::lookup($db, false, false)['url'];
    }

    /** Fetch the canonical row and both ACLs in the same exact, bounded SELECT. */
    public static function databasePolicy(mysqli $db, bool $includeEdit = false): array
    {
        return self::lookup($db, true, $includeEdit);
    }

    private static function lookup(mysqli $db, bool $includeView, bool $includeEdit): array
    {
        // Keep the READ path compatible with column-level read grants.
        $columns = $includeEdit ? 'URL, ROLS_VISUALITZAR, ROLS_EDITAR'
            : ($includeView ? 'URL, ROLS_VISUALITZAR' : 'URL');
        $stmt = $db->prepare('SELECT '.$columns.' FROM apartats WHERE BINARY URL IN (BINARY ?, BINARY ?) LIMIT 2');
        if (!$stmt) throw new RuntimeException('FAC044_ROUTE_LOOKUP_UNAVAILABLE', 503);
        $legacy = self::LEGACY; $facturacio = self::FACTURACIO;
        try {
            $stmt->bind_param('ss', $legacy, $facturacio);
            if (!$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('FAC044_ROUTE_LOOKUP_UNAVAILABLE', 503);
            }
            $view = $edit = '';
            if ($includeEdit) $stmt->bind_result($url, $view, $edit);
            elseif ($includeView) $stmt->bind_result($url, $view);
            else $stmt->bind_result($url);
            $rows = [];
            while ($stmt->fetch() === true) {
                $rows[] = ['url' => $url, 'view' => (string) $view, 'edit' => (string) $edit];
            }
            $routes = array_column($rows, 'url');
            if (count($routes) !== $stmt->num_rows) {
                throw new RuntimeException('FAC044_ROUTE_LOOKUP_UNAVAILABLE', 503);
            }
            self::unique($routes);
            return $rows[0];
        } finally {
            $stmt->close();
        }
    }
}
