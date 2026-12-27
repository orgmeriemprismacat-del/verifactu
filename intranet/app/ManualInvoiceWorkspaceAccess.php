<?php
declare(strict_types=1);

require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/ConnexioIntranet.php';
require_once __DIR__ . '/ManualLinkedRuntime.php';

/**
 * Separate read/edit ACL for the manual invoice workspace.
 * A menu link, role name or browser field cannot authorize a fiscal write.
 */
final class ManualInvoiceWorkspaceAccess
{
    public const ROUTE = '/facturacio/factures/crear-factura-manual/';
    public const CSRF_SCOPE = 'manual_invoice_workspace';

    public static function open(bool $edit = false, ?string &$stage = null): array
    {
        $stage = 'RUNTIME';
        IntranetRuntimeEnvironment::load();
        $stage = 'HOST';
        $host=ManualLinkedRuntime::intraHost();
        $dev=getenv('SIF_ENV')==='development';
        if ((!$dev&&!ManualLinkedRuntime::readEnabled()) || !in_array($_SERVER['HTTP_HOST']??'',[$host,$host.':443'],true)
            || (!$dev&&!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)&&(string)($_SERVER['SERVER_PORT']??'')!=='443'))
            throw new RuntimeException('Terminal vinculat no disponible',404);

        $stage = 'SESSION_BOOTSTRAP';
        $root = dirname(__DIR__);
        if (!@chdir($root)) throw new RuntimeException('Arrel Intranet indisponible', 503);
        $level = ob_get_level();
        $configOk = false;
        $intraSessionStage = 'SESSION_BOOTSTRAP';
        $intraSessionFailureStatus = 503;
        $intraSessionError = null;
        $sessionFile = $root . '/app/inc/comprovarSessio.php';
        if (!is_file($sessionFile) || !is_readable($sessionFile) || is_link($sessionFile)) {
            throw new RuntimeException('Bootstrap de sessió no disponible', 503);
        }
        ob_start();
        try {
            require $sessionFile;
        } catch (Throwable $error) {
            throw new RuntimeException('No es pot validar la sessió', 503, $error);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        if ($configOk !== true || session_status() !== PHP_SESSION_ACTIVE) {
            $stage = $intraSessionStage;
            $status = $intraSessionFailureStatus === 401 || $configOk === true ? 401 : 503;
            throw new RuntimeException($status === 401 ? 'Sessió no autoritzada' : 'No es pot validar la sessió',
                $status, $intraSessionError instanceof Throwable ? $intraSessionError : null);
        }

        $stage = 'SESSION_TIMESTAMP';
        $seen = $dev?($_SESSION['dev_seen_at']??null):($_SESSION['manual_workspace_seen_at']??time());
        if (!is_int($seen) || $seen > time() || time() - $seen > 1800) {
            throw new RuntimeException('La sessió ha caducat', 401);
        }

        $stage = 'SESSION_ACTOR';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);
        if (!is_array($roles) || $roles === []) {
            throw new RuntimeException('Sense rols vigents', 403);
        }

        $stage = 'ACL_CONNECTION';
        $reader = new ConnexioIntranet();
        try {
            $reader->connectarBD();
            $stage = 'ACL_QUERY';
            $stmt = $reader->prepare(
                'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats '
                . 'WHERE BINARY URL = BINARY ? LIMIT 2'
            );
            $route = self::ROUTE;
            if (!$stmt || !$stmt->bind_param('s', $route)
                || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Permisos d’apartat no disponibles', 503);
            }
            $stage = 'ACL_CARDINALITY';
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('Apartat absent o duplicat', 403);
            }
            $stage = 'ACL_RESULT';
            if (!$stmt->bind_result($view, $write) || !$stmt->fetch()) {
                throw new RuntimeException('No es poden consultar els permisos', 503);
            }
            $stage = 'ACL_ROLES';
            $canView = self::hasRole($roles, (string) $view);
            $canEdit = $canView && self::hasRole($roles, (string) $write);
            if (!$canView || ($edit && !$canEdit)) {
                throw new RuntimeException('No tens permisos per a aquesta pantalla', 403);
            }
        } finally {
            try { $reader->closeStmt(); } catch (Throwable) {}
            $reader->desconectarBD();
        }
        $_SESSION[$dev?'dev_seen_at':'manual_workspace_seen_at'] = time();
        return [
            'user' => $user, 'actor_id' => $actorId,
            'roles' => $roles, 'can_edit' => $canEdit,
        ];
    }

    public static function hasRole(array $userRoles, string $acl): bool
    {
        $user = [];
        foreach ($userRoles as $role) {
            if (is_string($role) || is_int($role)) {
                $role = (string) $role;
                if (preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $role) === 1) $user[$role] = true;
            }
        }
        foreach (explode('|', $acl) as $role) {
            $role = trim($role);
            if (preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $role) === 1 && isset($user[$role])) {
                return true;
            }
        }
        return false;
    }

    public static function assertSameOrigin(array $server): void
    {
        $host=ManualLinkedRuntime::intraHost();
        if (!in_array((string) ($server['HTTP_HOST'] ?? ''), [$host,$host.':443'], true)
            || strtolower(trim((string) ($server['HTTP_X_REQUESTED_WITH'] ?? ''))) !== 'xmlhttprequest') {
            throw new RuntimeException('Petició d’Intranet no autoritzada', 403);
        }
        $origin = trim((string) ($server['HTTP_ORIGIN'] ?? ''));
        $referer = trim((string) ($server['HTTP_REFERER'] ?? ''));
        if ($origin === '' && $referer === '') {
            throw new RuntimeException('Origen desconegut', 403);
        }
        if ($origin !== '' && $origin !== 'https://'.$host) {
            throw new RuntimeException('Origen no autoritzat', 403);
        }
        if ($referer !== '') {
            $p = parse_url($referer);
            if (!is_array($p) || ($p['scheme'] ?? null) !== 'https'
                || ($p['host'] ?? null) !== $host
                || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])
                || (isset($p['port']) && $p['port'] !== 443)) {
                throw new RuntimeException('Referència no autoritzada', 403);
            }
        }
    }
}

