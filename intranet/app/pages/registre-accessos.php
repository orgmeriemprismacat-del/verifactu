<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/IntranetRuntimeEnvironment.php';
require_once dirname(__DIR__).'/IntranetDevPresenceAccess.php';
require_once dirname(__DIR__).'/IntranetDevHome.php';
require_once dirname(__DIR__).'/IntranetDevAccess.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('Content-Type: text/html; charset=utf-8');
$fragment = ($_GET['fragment'] ?? null) === '1';
$reader = null;
try {
    IntranetRuntimeEnvironment::load();
    if (!IntranetDevPresence::enabled()) throw new RuntimeException('Monitor no habilitat',404);
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    $seen = $_SESSION['dev_seen_at'] ?? null;
    if (!$configOk || session_status() !== PHP_SESSION_ACTIVE
        || !IntranetDevPresence::sessionFresh($seen,time())) throw new RuntimeException('Sessió caducada',401);
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    $reader = new ConnexioIntranet(); $reader->connectarBD();
    // The ACL uses the same pinned physical DEV database as the monitor.
    $scopeFile = dirname(__DIR__,2).'/private/config/intra-dev-access.json';
    if (!is_file($scopeFile) || is_link($scopeFile) || filesize($scopeFile)>32768) throw new RuntimeException('Entorn no verificat',503);
    $scope = json_decode((string)file_get_contents($scopeFile),true,32,JSON_THROW_ON_ERROR);
    $q = $reader->prepare('SELECT DATABASE(),@@server_uuid');
    $q->execute(); $q->bind_result($schema,$uuid);
    if (!$q->fetch() || $schema !== 'intra_dev' || !is_string($uuid)
        || ($scope['format'] ?? '') !== 'PRISMA_INTRA_DEV_ACCESS_V2'
        || $uuid !== ($scope['server_uuid'] ?? null)) throw new RuntimeException('Entorn no verificat',503);
    $reader->closeStmt();
    IntranetDevPresenceAccess::assertRead($reader,$user);
    $filters = IntranetDevPresenceAccess::filters($_GET);
    if ($fragment) {
        // Release the PHP session lock before the historical query; do not renew it.
        session_abort();
        $panel = IntranetDevPresence::renderPanel($filters,$reader);
        $reader->desconectarBD(); $reader = null;
        header("Content-Security-Policy: default-src 'none'; base-uri 'none'; frame-ancestors 'none'");
        echo $panel; exit;
    }
    $token = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D',$token)!==1) throw new RuntimeException('Sessió caducada',401);
    $logoutField = '<input type="hidden" name="csrf" value="'.htmlspecialchars($token,ENT_QUOTES,'UTF-8').'">';
    $panel = IntranetDevPresence::renderPanel($filters,$reader);
    $panel .= '<script defer src="/js/registre-accessos.js?v=20261211-2"></script>';
    $shell = IntranetDevHome::render($reader,$user,'',$logoutField,null,
        ['route'=>IntranetDevPresenceAccess::ROUTE,'content'=>$panel]);
    $reader->desconectarBD(); $reader = null;
    IntranetDevAccess::renderPresencePortal($shell);
} catch (Throwable $e) {
    if ($reader !== null) { try { $reader->desconectarBD(); } catch (Throwable) {} }
    if ($fragment && session_status()===PHP_SESSION_ACTIVE) session_abort();
    $status = in_array($e->getCode(),[400,401,403,404],true) ? (int)$e->getCode() : 503;
    http_response_code($status);
    header("Content-Security-Policy: default-src 'none'; base-uri 'none'; frame-ancestors 'none'");
    echo $status===400 ? 'Filtres incorrectes: selecciona un usuari i un interval dels últims 30 dies.'
        : 'Registre d’accessos no disponible o no autoritzat.';
}
