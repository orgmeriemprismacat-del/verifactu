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

    /** Match the existing DEV timeout without changing the authentication policy. */
    public static function sessionFresh(mixed $seen, int $now): bool
    {
        return is_int($seen) && $seen > 0 && $seen <= $now && $now - $seen <= 1800;
    }

    /** Fetch metadata, if provided, separates document navigation from background requests. */
    public static function isNavigation(array $request, array $query): bool
    {
        if (($request['REQUEST_METHOD'] ?? '') !== 'GET') return false;
        $destination = $request['HTTP_SEC_FETCH_DEST'] ?? '';
        if (!in_array($destination, ['', 'document', 'iframe', 'frame'], true)) return false;
        $file = str_replace('\\','/',(string)($request['SCRIPT_FILENAME'] ?? ''));
        if (str_contains($file,'/ajax/')) return false;
        if (basename($file) === 'registre-accessos.php' && ($query['fragment'] ?? null) === '1') return false;
        return true;
    }

    /** Independent purpose token; never expose the actual login/logout CSRF. */
    public static function csrf(): ?string
    {
        $token = $_SESSION['dev_csrf'] ?? null;
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
            ? hash_hmac('sha256', 'intra-dev-presence-v1', $token) : null;
    }

    public static function pageTag(?string $nonce = null): string
    {
        $token = self::csrf();
        if (!self::enabled() || $token === null || !self::sessionFresh($_SESSION['dev_seen_at'] ?? null,time())) return '';
        if ($nonce !== null && preg_match('/^[A-Za-z0-9+\\/]{24}$/D', $nonce) !== 1) return '';
        $nonceAttr = $nonce === null ? '' : ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"';
        // Separate, non-authorizing browser coordination identifier; rotate with login CSRF.
        $group = hash_hmac('sha256', 'intra-dev-presence-coordination-v1', $_SESSION['dev_csrf']);
        return '<script defer src="/js/dev-presence.js?v=20261211-6" data-presence-token="' . $token
            . '" data-presence-group="' . $group . '"' . $nonceAttr . '></script>';
    }

    /** Opt-in only for authorized form-only pages with the exact restrictive CSP. */
    public static function formPageTag(bool $denyBaseUri): string
    {
        if (!self::enabled() || headers_sent()) return '';
        try {
            $nonce = base64_encode(random_bytes(18));
            $tag = self::pageTag($nonce);
            if ($tag === '') return '';
            $base = $denyBaseUri ? " base-uri 'none';" : '';
            // Keep the original baseline; permit only this nonce and same-origin fetch.
            header("Content-Security-Policy: default-src 'none'; form-action 'self';" . $base
                . " frame-ancestors 'none'; script-src 'nonce-$nonce'; connect-src 'self'");
            return $tag;
        } catch (Throwable) {
            error_log('INTRA_DEV_PRESENCE_TAG_UNAVAILABLE');
            return '';
        }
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
    private static function touch(int $id, string $actor, bool $login, bool $navigation): void
    {
        if ($id < 1 || $actor === '') throw new RuntimeException('PRESENCE_ID');
        $s = $_SESSION[self::KEY] ?? null;
        if ($login || !is_array($s) || ($s['user'] ?? null) !== $id || ($s['actor'] ?? null) !== $actor) {
            $s = ['key'=>bin2hex(random_bytes(16)), 'user'=>$id, 'actor'=>$actor, 'login'=>$login ? gmdate('Y-m-d H:i:s') : null, 'last'=>0];
        }
        $page = $navigation ? self::route() : null;
        // PHP session state is deliberately not saved by heartbeat. The SQL
        // upsert also throttles the recorded signal atomically across tabs.
        // Keep the random key even if the insert fails; do not mark a failed write fresh.
        $_SESSION[self::KEY] = $s;
        self::write(
            'INSERT INTO intranet_access_log (SESSION_UUID,USER_ID,LOGIN_AT,FIRST_SEEN_AT,LAST_SEEN_AT,LAST_ACTIVITY_AT,LAST_PAGE)
             VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),IF(? IS NULL,NULL,UTC_TIMESTAMP()),?)
             ON DUPLICATE KEY UPDATE LAST_SEEN_AT=IF(LOGOUT_AT IS NULL AND (VALUES(LAST_PAGE) IS NOT NULL OR LAST_SEEN_AT <= UTC_TIMESTAMP() - INTERVAL 45 SECOND),UTC_TIMESTAMP(),LAST_SEEN_AT),
             LAST_ACTIVITY_AT=IF(LOGOUT_AT IS NULL AND VALUES(LAST_PAGE) IS NOT NULL,UTC_TIMESTAMP(),LAST_ACTIVITY_AT),
             LAST_PAGE=IF(LOGOUT_AT IS NULL,COALESCE(VALUES(LAST_PAGE),LAST_PAGE),LAST_PAGE)',
            'sisss', [$s['key'],$id,$s['login'],$page,$page]
        );
        $_SESSION[self::KEY]['last'] = time();
    }

    public static function login(int $id, string $actor): void
    {
        self::safe(static fn()=>self::touch($id,$actor,true,true));
    }

    public static function observe(ConnexioIntranet $reader, string $username): void
    {
        if (!self::sessionFresh($_SESSION['dev_seen_at'] ?? null,time())
            || !self::isNavigation($_SERVER,$_GET)) return;
        self::safe(static function() use ($reader,$username): void {
            $s = $_SESSION[self::KEY] ?? null;
            if (is_array($s) && is_int($s['user'] ?? null) && ($s['actor'] ?? null) === $username) {
                if (time() - (int)$s['last'] < 45 && ($s['page'] ?? '') === self::route()) return;
                $id = $s['user'];
            } else {
                $stmt = $reader->prepare('SELECT ID FROM usuaris WHERE USUARI=?');
                try {
                    $stmt->bind_param('s',$username); $stmt->execute(); $stmt->store_result();
                    if ($stmt->num_rows !== 1) return;
                    $stmt->bind_result($id); if (!$stmt->fetch()) return;
                    $id = (int)$id;
                } finally { $reader->closeStmt(); }
            }
            self::touch($id,$username,false,true);
            $_SESSION[self::KEY]['page'] = self::route();
        });
    }

    public static function heartbeat(string $actor): bool
    {
        $s = $_SESSION[self::KEY] ?? null;
        return self::sessionFresh($_SESSION['dev_seen_at'] ?? null,time())
            && is_array($s) && is_int($s['user'] ?? null) && ($s['actor'] ?? null) === $actor
            && self::safe(static fn()=>self::touch($s['user'],$actor,false,false));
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

    /** Caller MUST have passed the independent monitor READ ACL. */
    public static function renderPanel(array $filters, ConnexioIntranet $reader): string
    {
        if (!self::enabled()) return '';
        $esc = static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        try {
            $db = self::db();
            try {
                $localZone = new DateTimeZone('Europe/Madrid');
                $utc = new DateTimeZone('UTC');
                $today = new DateTimeImmutable('today', $localZone);
                $from = $today->setTimezone($utc)->format('Y-m-d H:i:s');
                $until = $today->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
                $summary = $db->prepare('SELECT
                    COUNT(DISTINCT CASE WHEN LOGOUT_AT IS NULL AND LAST_SEEN_AT >= UTC_TIMESTAMP() - INTERVAL 2 MINUTE THEN USER_ID END),
                    COUNT(CASE WHEN LOGOUT_AT IS NULL AND LAST_SEEN_AT < UTC_TIMESTAMP() - INTERVAL 2 MINUTE AND LAST_SEEN_AT >= UTC_TIMESTAMP() - INTERVAL 10 MINUTE THEN 1 END),
                    COUNT(CASE WHEN LOGIN_AT >= ? AND LOGIN_AT < ? THEN 1 END)
                    FROM intranet_access_log WHERE LAST_SEEN_AT >= UTC_TIMESTAMP() - INTERVAL 2 DAY');
                try {
                    $summary->bind_param('ss',$from,$until); $summary->execute();
                    $summary->bind_result($active,$quiet,$logins);
                    if (!$summary->fetch()) throw new RuntimeException('PRESENCE_SUMMARY');
                } finally { $summary->close(); }
                $filterFrom = $filters['fromUtc'];
                $filterUntil = $filters['untilUtc'];
                $filterUser = $filters['user'];
                $stmt = $db->prepare('SELECT USER_ID,LOGIN_AT,FIRST_SEEN_AT,LAST_SEEN_AT,LAST_ACTIVITY_AT,LAST_PAGE,LOGOUT_AT,
                    TIMESTAMPDIFF(SECOND,LAST_SEEN_AT,UTC_TIMESTAMP()) AS AGE_SECONDS
                    FROM intranet_access_log
                    WHERE LAST_SEEN_AT >= ? AND LAST_SEEN_AT < ? AND (?=0 OR USER_ID=?)
                    ORDER BY (LOGOUT_AT IS NULL AND LAST_SEEN_AT >= UTC_TIMESTAMP() - INTERVAL 10 MINUTE) DESC,LAST_SEEN_AT DESC LIMIT 101');
                try {
                    $stmt->bind_param('ssii',$filterFrom,$filterUntil,$filterUser,$filterUser);
                    $stmt->execute(); $result = $stmt->get_result();
                    $rows = $result->fetch_all(MYSQLI_ASSOC); $result->free();
                } finally { $stmt->close(); }
                $truncated = count($rows) > 100;
                if ($truncated) array_pop($rows);
            } finally { $db->close(); }
            // Reuse the physical DEV reader already verified by the page.
            $names = [];
            $q = $reader->prepare('SELECT ID,USUARI FROM usuaris');
            try {
                $q->execute(); $q->bind_result($id,$name);
                while ($q->fetch()) $names[(int)$id] = $name;
            } finally { $reader->closeStmt(); }
            $local = static fn(?string $v): string => $v === null ? '—' : (new DateTimeImmutable($v,$utc))->setTimezone($localZone)->format('d/m/Y H:i:s');
            asort($names, SORT_NATURAL | SORT_FLAG_CASE);
            $options = '<option value="0">Tots els usuaris</option>';
            if ($filters['user'] > 0 && !isset($names[$filters['user']])) $names[$filters['user']] = '#'.$filters['user'];
            foreach ($names as $id=>$name) {
                $options .= '<option value="'.(int)$id.'"'.((int)$id === $filters['user'] ? ' selected' : '').'>'.$esc($name).'</option>';
            }
            $html = '<section id="presence-panel" class="card card-blau mb-3"><div class="card-header"><h2 class="h5 mb-0">Activitat INTRANET-DEV</h2></div><div class="card-body">'
                . '<form method="get" action="/developer/registre-accessos/" class="row g-2 mb-3" id="presence-filters">'
                . '<div class="col-md-4"><label for="presence-user">Usuari</label><select class="form-select" name="user" id="presence-user">'.$options.'</select></div>'
                . '<div class="col-md-3"><label for="presence-from">Des de</label><input class="form-control" type="date" name="from" id="presence-from" required value="'.$esc($filters['from']).'"></div>'
                . '<div class="col-md-3"><label for="presence-to">Fins a</label><input class="form-control" type="date" name="to" id="presence-to" required value="'.$esc($filters['to']).'"></div>'
                . '<div class="col-md-2"><button class="btn btn-primary" type="submit">Filtrar</button> <a href="/developer/registre-accessos/">Netejar</a></div></form>'
                . '<p id="presence-refresh-status" role="status">Actualització automàtica cada 60 segons mentre la pantalla sigui visible.</p>'
                . '<div id="presence-results"><div class="row mb-3"><div class="col"><strong>'.(int)$active.'</strong> usuaris amb senyal recent</div><div class="col"><strong>'.(int)$quiet.'</strong> sessions sense senyal de 2 a 10 min</div><div class="col"><strong>'.(int)$logins.'</strong> inicis de sessió avui</div></div>'
                 . '<p>Comptadors globals; l’històric es filtra per data de l’últim senyal. Hores de Barcelona. Filtres aplicats: '.$esc($filters['from']).' — '.$esc($filters['to']).'; usuari: '.$esc($filters['user'] === 0 ? 'Tots els usuaris' : ($names[$filters['user']] ?? '#'.$filters['user'])).'. Actualitzat: '.$esc($local(gmdate('Y-m-d H:i:s'))).'. El senyal no acredita activitat humana ni garanteix que sigui segur desplegar.</p>'
                . ($truncated ? '<p class="alert alert-info">Es mostren 100 sessions. Acota els filtres per veure altres registres.</p>' : '')
                . '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Usuari</th><th>Estat</th><th>Login / detecció</th><th>Últim senyal</th><th>Última navegació</th><th>Controlador</th><th>Sortida</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $id = (int)$r['USER_ID'];
                $html .= '<tr><td>'.$esc($names[$id] ?? '#'.$id).'</td><td>'.$esc(self::status($r['LOGOUT_AT'],(int)$r['AGE_SECONDS']))
                    .'</td><td>'.$esc($r['LOGIN_AT'] === null ? 'Detectada: '.$local($r['FIRST_SEEN_AT']) : $local($r['LOGIN_AT'])).'</td><td>'.$esc($local($r['LAST_SEEN_AT']))
                    .'</td><td>'.$esc($local($r['LAST_ACTIVITY_AT'])).'</td><td>'.$esc($r['LAST_PAGE'] ?? '—')
                    .'</td><td>'.$esc($local($r['LOGOUT_AT'])).'</td></tr>';
            }
            if ($rows === []) $html .= '<tr><td colspan="7">Encara no hi ha sessions registrades.</td></tr>';
            return $html.'</tbody></table></div></div></div></section>';
        } catch (Throwable) {
            error_log('INTRA_DEV_PRESENCE_PANEL_UNAVAILABLE');
            return '<section id="presence-panel" class="card card-blau mb-3"><div class="card-header"><h2 class="h5 mb-0">Activitat INTRANET-DEV</h2></div><div class="card-body"><p id="presence-refresh-status" role="status">Monitor no disponible; es tornarà a intentar.</p><div id="presence-results" data-presence-unavailable="1"><p class="alert alert-warning">Monitor DEV no disponible. No es pot determinar si hi ha sessions obertes.</p></div></div></section>';
        }
    }
}
