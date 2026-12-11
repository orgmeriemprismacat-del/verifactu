<?php
declare(strict_types=1);

/** Operational DEV presence only; never an authentication or fiscal authority. */
final class IntranetDevPresence
{
    private const KEY = 'intra_dev_presence';
    public static function enabled(): bool
    {
        return getenv('INTRA_DEV_PRESENCE_ENABLED') === '1'
            && getenv('SIF_ENV') === 'development'
            && in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat','intranet-dev.prisma.cat:443'], true)
            && (in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
                || (string)($_SERVER['SERVER_PORT'] ?? '') === '443')
            && realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) === realpath(dirname(__DIR__) . '/public');
    }

    private static function db(): mysqli
    {
        if (!self::enabled()) throw new RuntimeException('PRESENCE_DISABLED');
        $dsn = getenv('INTRA_DEV_PRESENCE_DB_DSN') ?: '';
        $user = getenv('INTRA_DEV_PRESENCE_DB_USER') ?: '';
        $pass = getenv('INTRA_DEV_PRESENCE_DB_PASSWORD') ?: '';
        if (!preg_match('/^mysql:host=([^;]+);port=([0-9]+);dbname=intra_dev;charset=utf8mb4$/D', $dsn, $m)
            || (int)$m[2] < 1 || (int)$m[2] > 65535 || $user === '' || $pass === '') {
            throw new RuntimeException('PRESENCE_CONFIGURATION');
        }
        $path = dirname(__DIR__) . '/private/config/intra-dev-access.json';
        if (is_link($path) || !is_file($path) || filesize($path) > 32768) throw new RuntimeException('PRESENCE_SCOPE');
        $scope = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (($scope['format'] ?? '') !== 'PRISMA_INTRA_DEV_ACCESS_V2'
            || !is_string($scope['server_uuid'] ?? null)) throw new RuntimeException('PRESENCE_SCOPE');
        $db = mysqli_init();
        try {
            $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
            if (defined('MYSQLI_OPT_READ_TIMEOUT')) $db->options(MYSQLI_OPT_READ_TIMEOUT, 2);
            if (!$db->real_connect($m[1], $user, $pass, 'intra_dev', (int)$m[2])
                || !$db->set_charset('utf8mb4')) throw new RuntimeException('PRESENCE_CONNECTION');
            $result = $db->query('SELECT DATABASE(),@@server_uuid');
            $row = $result->fetch_row(); $result->free();
            if ($row !== ['intra_dev', $scope['server_uuid']]) throw new RuntimeException('PRESENCE_DATABASE');
            return $db;
        } catch (Throwable $e) { try { $db->close(); } catch (Throwable) {} throw $e; }
    }

    private static function safe(callable $fn): bool
    {
        if (!self::enabled() || session_status() !== PHP_SESSION_ACTIVE) return false;
        try { $fn(); return true; }
        catch (Throwable) { error_log('INTRA_DEV_PRESENCE_UNAVAILABLE'); return false; }
    }

    private static function route(): string
    {
        // Only the fixed public PHP filename; no query, IDs, URL fragments or input.
        $file = basename((string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
        return preg_match('/^[a-zA-Z0-9_-]{1,80}\.php$/D', $file) ? $file : 'unknown';
    }

    private static function write(string $sql, string $types, array $params): void
    {
        $db = self::db();
        try {
            $stmt = $db->prepare($sql);
            try {
                if (!$stmt->bind_param($types, ...$params) || !$stmt->execute()) throw new RuntimeException('PRESENCE_WRITE');
            } finally { $stmt->close(); }
        } finally { $db->close(); }
    }

    /** Called only following successful login or validated identity lookup. */
    private static function touch(int $id, bool $login, bool $navigation): void
    {
        if ($id < 1) throw new RuntimeException('PRESENCE_ID');
        $s = $_SESSION[self::KEY] ?? null;
        if ($login || !is_array($s) || ($s['user'] ?? null) !== $id) {
            $s = ['key'=>bin2hex(random_bytes(16)), 'user'=>$id, 'login'=>$login ? gmdate('Y-m-d H:i:s') : null, 'last'=>0];
        }
        $page = $navigation ? self::route() : null;
        // Limit non-navigation heartbeat writes; never use a real session id.
        if (!$login && !$navigation && time() - (int)$s['last'] < 45) return;
        $s['last'] = time();
        $_SESSION[self::KEY] = $s;
        self::write(
            'INSERT INTO intranet_access_log (SESSION_UUID,USER_ID,LOGIN_AT,FIRST_SEEN_AT,LAST_SEEN_AT,LAST_ACTIVITY_AT,LAST_PAGE)
             VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),IF(? IS NULL,NULL,UTC_TIMESTAMP()),?)
             ON DUPLICATE KEY UPDATE LAST_SEEN_AT=IF(LOGOUT_AT IS NULL,UTC_TIMESTAMP(),LAST_SEEN_AT),
             LAST_ACTIVITY_AT=IF(LOGOUT_AT IS NULL AND VALUES(LAST_PAGE) IS NOT NULL,UTC_TIMESTAMP(),LAST_ACTIVITY_AT),
             LAST_PAGE=IF(LOGOUT_AT IS NULL,COALESCE(VALUES(LAST_PAGE),LAST_PAGE),LAST_PAGE)',
            'sisss', [$s['key'],$id,$s['login'],$page,$page]
        );
    }

    public static function login(int $id): void
    {
        self::safe(static fn()=>self::touch($id,true,true));
    }

    public static function observe(ConnexioIntranet $reader, string $username): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || str_contains((string)($_SERVER['SCRIPT_FILENAME'] ?? ''), '/ajax/')) return;
        self::safe(static function() use ($reader,$username): void {
            $s = $_SESSION[self::KEY] ?? null;
            if (is_array($s) && is_int($s['user'] ?? null)) {
                if (time() - (int)$s['last'] < 45 && ($s['page'] ?? '') === self::route()) return;
                $id = $s['user'];
            } else {
                $stmt = $reader->prepare('SELECT ID FROM usuaris WHERE USUARI=?');
                $stmt->bind_param('s',$username); $stmt->execute(); $stmt->store_result();
                if ($stmt->num_rows !== 1) return;
                $stmt->bind_result($id); if (!$stmt->fetch()) return;
                $id = (int)$id;
            }
            self::touch($id,false,true);
            $_SESSION[self::KEY]['page'] = self::route();
        });
    }

    public static function heartbeat(): bool
    {
        $s = $_SESSION[self::KEY] ?? null;
        return is_array($s) && is_int($s['user'] ?? null)
            && self::safe(static fn()=>self::touch($s['user'],false,false));
    }

    public static function logout(): void
    {
        $s = $_SESSION[self::KEY] ?? null;
        if (is_array($s) && is_string($s['key'] ?? null)) {
            self::safe(static fn()=>self::write(
                'UPDATE intranet_access_log SET LOGOUT_AT=UTC_TIMESTAMP() WHERE SESSION_UUID=? AND LOGOUT_AT IS NULL',
                's',[$s['key']]
            ));
        }
        unset($_SESSION[self::KEY]);
    }

    public static function status(?string $logout, int $seconds): string
    {
        return $logout !== null ? 'Sessió tancada' : ($seconds <= 120 ? 'Visible recentment'
            : ($seconds <= 600 ? 'Sense senyal recent' : 'No detectada'));
    }

    /** Caller MUST have passed the existing access-manager owner, role and ACL checks. */
    public static function renderPanel(): string
    {
        if (!self::enabled()) return '';
        $esc = static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        try {
            $db = self::db();
            try {
                $result = $db->query('SELECT USER_ID,LOGIN_AT,FIRST_SEEN_AT,LAST_SEEN_AT,LAST_ACTIVITY_AT,LAST_PAGE,LOGOUT_AT,
                    TIMESTAMPDIFF(SECOND,LAST_SEEN_AT,UTC_TIMESTAMP()) AS AGE_SECONDS
                    FROM intranet_access_log
                    WHERE LAST_SEEN_AT >= UTC_TIMESTAMP() - INTERVAL 30 DAY
                    ORDER BY (LOGOUT_AT IS NULL AND LAST_SEEN_AT >= UTC_TIMESTAMP() - INTERVAL 10 MINUTE) DESC,LAST_SEEN_AT DESC LIMIT 100');
                $rows = $result->fetch_all(MYSQLI_ASSOC); $result->free();
            } finally { $db->close(); }
            $reader = new ConnexioIntranet();
            $names = [];
            try {
                $reader->connectarBD();
                $q = $reader->prepare('SELECT ID,USUARI FROM usuaris');
                $q->execute(); $q->bind_result($id,$name);
                while ($q->fetch()) $names[(int)$id] = $name;
            } finally { $reader->desconectarBD(); }
            $html = '<section class="card card-blau mb-3"><div class="card-header"><h2 class="h5 mb-0">Activitat INTRANET-DEV</h2></div><div class="card-body">'
                . '<p>Últimes 100 sessions detectades (30 dies). Hores UTC. Recarrega per actualitzar. El senyal no acredita activitat humana ni garanteix que sigui segur desplegar.</p>'
                . '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Usuari</th><th>Estat</th><th>Login / detecció</th><th>Últim senyal</th><th>Última navegació</th><th>Controlador</th><th>Sortida</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $id = (int)$r['USER_ID'];
                $html .= '<tr><td>'.$esc($names[$id] ?? '#'.$id).'</td><td>'.$esc(self::status($r['LOGOUT_AT'],(int)$r['AGE_SECONDS']))
                    .'</td><td>'.$esc($r['LOGIN_AT'] ?? ('Detectada: '.$r['FIRST_SEEN_AT'])).'</td><td>'.$esc($r['LAST_SEEN_AT'])
                    .'</td><td>'.$esc($r['LAST_ACTIVITY_AT'] ?? '—').'</td><td>'.$esc($r['LAST_PAGE'] ?? '—')
                    .'</td><td>'.$esc($r['LOGOUT_AT'] ?? '—').'</td></tr>';
            }
            if ($rows === []) $html .= '<tr><td colspan="7">Encara no hi ha sessions registrades.</td></tr>';
            return $html.'</tbody></table></div></div></section>';
        } catch (Throwable) {
            error_log('INTRA_DEV_PRESENCE_PANEL_UNAVAILABLE');
            return '<p class="alert alert-warning">Monitor DEV no disponible. No es pot determinar si hi ha sessions obertes.</p>';
        }
    }
}
