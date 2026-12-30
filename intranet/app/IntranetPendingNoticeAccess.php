<?php
declare(strict_types=1);

require_once __DIR__ . '/SifAuthenticatedActor.php';

/** Canonical INTRA session and apartats READ policy for the staged notices page. */
final class IntranetPendingNoticeAccess
{
    public const ROUTE = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/';
    private const HOSTS = ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'];
    private const CSRF_KEY = 'intra_pending_notice_preview_csrf';

    public static function open(): Usuari
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('INTRA_PENDING_NOTICE_PREVIEW_ENABLED') !== '1') {
            throw new RuntimeException('INTRA_PENDING_NOTICE_PREVIEW_DISABLED', 503);
        }
        return self::openList();
    }

    /** Existing CUR-012 READ only. Drafts, payment detail and writes require open(). */
    public static function openList(): Usuari
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development') {
            throw new RuntimeException('INTRA_PENDING_NOTICE_NOT_ENABLED', 503);
        }
        if (!in_array((string) ($_SERVER['HTTP_HOST'] ?? ''), self::HOSTS, true)) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_HOST_DENIED', 404);
        }

        $root = dirname(__DIR__);
        if (!@chdir($root)) throw new RuntimeException('INTRA_PENDING_NOTICE_ROOT_MISSING', 503);
        $configOk = false;
        $level = ob_get_level();
        ob_start();
        try {
            require $root . '/app/inc/comprovarSessio.php';
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        if ($configOk !== true || session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_AUTH_REQUIRED', ($intraSessionFailureStatus ?? 401) === 503 ? 503 : 401);
        }
        $seen = $_SESSION['dev_seen_at'] ?? null;
        if (!is_int($seen) || $seen > time() || time() - $seen > 1800) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_SESSION_EXPIRED', 401);
        }
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        LegacyInvoiceReadAuthorization::assertCanView($user, self::ROUTE);
        $_SESSION['dev_seen_at'] = time();
        return $user;
    }

    /**
     * Preparing a durable send intent is more privileged than reading drafts.
     * Preserve the existing, per-apartat ROLS_ENVIAR_MSG source of authority.
     */
    public static function assertMayPrepareSend(Usuari $user): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') !== '1') {
            throw new RuntimeException('NOTICE_PREPARE_NOT_ENABLED', 503);
        }
        self::assertSendRole($user);
    }

    public static function assertSendRole(Usuari $user): void
    {
        $roles = $user->getRols();
        if (!is_array($roles) || $roles === []) {
            throw new RuntimeException('NOTICE_PREPARE_ROLES_MISSING', 403);
        }
        $current = [];
        foreach ($roles as $value) {
            $role = trim((string)$value);
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $role) === 1
                && (float)$role <= 2147483647) {
                $current[$role] = true;
            }
        }
        if ($current === []) throw new RuntimeException('NOTICE_PREPARE_ROLES_INVALID', 403);

        require_once __DIR__ . '/ConnexioIntranet.php';
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $stmt = $db->prepare(
                'SELECT ROLS_ENVIAR_MSG FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2'
            );
            $route = self::ROUTE;
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('NOTICE_PREPARE_ACL_MISSING', 403);
            }
            $stmt->bind_result($sendAcl);
            if (!$stmt->fetch() || !is_string($sendAcl) || trim($sendAcl) === '') {
                throw new RuntimeException('NOTICE_PREPARE_ACL_DENIED', 403);
            }
            foreach (explode('|', $sendAcl) as $role) {
                $role = trim($role);
                if ($role !== '' && preg_match('/^[1-9][0-9]{0,9}$/D', $role) === 1
                    && (float)$role <= 2147483647 && isset($current[$role])) {
                    return; // open() already rechecked the exact READ permission.
                }
            }
            throw new RuntimeException('NOTICE_PREPARE_SEND_PERMISSION_DENIED', 403);
        } finally {
            $db->desconectarBD();
        }
    }

    /** Observation WRITE is distinct from SEND, with the same canonical apartat as READ. */
    public static function assertMayEditObservations(Usuari $user): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED') !== '1') {
            throw new RuntimeException('NOTICE_OBSERVATIONS_NOT_ENABLED', 503);
        }
        // Do not fall back to legacy ACL if the normalized cutover is selected.
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__ . '/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(static function (IntranetRbacAuthorization $acl) use ($user): void {
                $acl->assertUsernameRoute(IntranetRbacAuthorization::username($user), self::ROUTE, 'WRITE');
            });
            return;
        }
        require_once __DIR__ . '/ConnexioIntranet.php';
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $stmt = $db->prepare('SELECT ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            $route = self::ROUTE;
            if (!$stmt->bind_param('s', $route) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('NOTICE_OBSERVATIONS_ACL_UNAVAILABLE', 503);
            }
            if ($stmt->num_rows !== 1) throw new RuntimeException('NOTICE_OBSERVATIONS_ACL_DENIED', 403);
            $stmt->bind_result($acl);
            if (!$stmt->fetch() || !is_string($acl)) throw new RuntimeException('NOTICE_OBSERVATIONS_ACL_DENIED', 403);
            require_once __DIR__ . '/IntranetPendingNoticeObservationPolicy.php';
            if (!IntranetPendingNoticeObservationPolicy::mayWrite($user->getRols(), $acl)) {
                throw new RuntimeException('NOTICE_OBSERVATIONS_WRITE_DENIED', 403);
            }
        } finally {
            $db->desconectarBD();
        }
    }

    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_AUTH_REQUIRED', 401);
        }
        $token = $_SESSION[self::CSRF_KEY] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::CSRF_KEY] = $token;
        }
        return $token;
    }

    public static function assertPost(string $endpoint = 'avisos-cursos-pendents.php'): void
    {
        if (!in_array($endpoint, ['avisos-cursos-pendents.php', 'avisos-cursos-pendents-llistat.php', 'avisos-cursos-pendents-esborrany.php', 'avisos-cursos-pendents-preparar.php', 'avisos-cursos-pendents-observacions.php', 'avisos-cursos-pendents-resposta.php', 'alumnes/sendMsgAvisCursosPendents.php'], true)) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_ROUTE_INVALID', 404);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            throw new RuntimeException('INTRA_PENDING_NOTICE_POST_REQUIRED', 405);
        }
        if (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)
            !== '/ajax/' . $endpoint) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_ROUTE_INVALID', 404);
        }
        if (strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''))) !== 'xmlhttprequest') {
            throw new RuntimeException('INTRA_PENDING_NOTICE_XHR_REQUIRED', 403);
        }
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($origin === '' && $referer === '') {
            throw new RuntimeException('INTRA_PENDING_NOTICE_ORIGIN_REQUIRED', 403);
        }
        if ($origin !== '' && $origin !== 'https://intranet-dev.prisma.cat') {
            throw new RuntimeException('INTRA_PENDING_NOTICE_ORIGIN_DENIED', 403);
        }
        if ($referer !== '') {
            $parts = parse_url($referer);
            if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
                || ($parts['host'] ?? null) !== 'intranet-dev.prisma.cat'
                || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['fragment'])
                || (isset($parts['port']) && $parts['port'] !== 443)) {
                throw new RuntimeException('INTRA_PENDING_NOTICE_REFERER_DENIED', 403);
            }
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $expected = $_SESSION[self::CSRF_KEY] ?? null;
        if (!is_string($token) || !is_string($expected)
            || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || !hash_equals($expected, $token)) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_CSRF_REQUIRED', 403);
        }
    }

    public static function input(): int
    {
        $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($type !== 'application/json') throw new RuntimeException('INTRA_PENDING_NOTICE_JSON_REQUIRED', 415);
        $raw = file_get_contents('php://input', false, null, 0, 1025);
        if (!is_string($raw) || strlen($raw) > 1024) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_BODY_TOO_LARGE', 413);
        }
        try { $data = json_decode($raw, true, 4, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('INTRA_PENDING_NOTICE_INVALID_JSON', 400); }
        if (!is_array($data) || array_keys($data) !== ['id_insc']) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_INPUT_INVALID', 422);
        }
        $id = $data['id_insc'];
        if ((!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
            || (float) $id > 2147483647) {
            throw new RuntimeException('INTRA_PENDING_NOTICE_ID_INVALID', 422);
        }
        return (int) $id;
    }
}
