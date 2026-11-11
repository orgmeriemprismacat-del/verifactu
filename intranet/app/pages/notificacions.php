<?php
declare(strict_types=1);

/**
 * DEV-only notifications inbox inside the existing INTRANET shell.
 * The route must exist in apartats and grant VIEW to the current session.
 * Neither this page nor marking an item as read modifies SIF incidents.
 */
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
} catch (Throwable $error) {
    http_response_code(503);
    exit('Notificacions de la intranet no disponibles.');
}
if (!filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    exit;
}

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

$level = ob_get_level();
$connection = null;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Method not allowed', 405);
    }
    if (!in_array((string) ($_SERVER['HTTP_HOST'] ?? ''), [
        'intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'
    ], true) || !@chdir($root)) {
        throw new RuntimeException('DEV notifications route unavailable', 404);
    }
    ob_start();
    try {
        require $root . '/app/inc/comprovarSessio.php';
    } finally {
        while (ob_get_level() > $level) ob_end_clean();
    }
    if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Unauthorized session', 401);
    }
    require_once $root . '/app/SifAuthenticatedActor.php';
    require_once $root . '/app/LegacyInvoiceReadAuthorization.php';
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';

    $lastSeen = $_SESSION['dev_seen_at'] ?? null;
    if (!is_int($lastSeen) || $lastSeen > time() || time() - $lastSeen > 1800) {
        throw new RuntimeException('Expired DEV session', 401);
    }
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    LegacyInvoiceReadAuthorization::assertCanView($user, '/notificacions.php');
    $_SESSION['dev_seen_at'] = time();

    $logoutToken = (string) ($_SESSION['dev_csrf'] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/D', $logoutToken) !== 1) {
        throw new RuntimeException('Incomplete session', 401);
    }
    $csrf = '<input type="hidden" name="csrf" value="'
        . htmlspecialchars($logoutToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';

    $content = <<<'HTML'
<section class="card card-blau intra-notifications-card" data-intra-notificacions aria-label="Safata de notificacions">
  <div class="card-header"><h2 class="h5 mb-0">Notificacions</h2></div>
  <div class="card-body">
    <div class="intra-notifications-toolbar">
      <p>Notificacions no llegides: <strong data-notificacions-count>—</strong></p>
      <button type="button" data-notificacions-refresh>Actualitzar</button>
    </div>
    <p data-notificacions-message role="status" aria-live="polite"></p>
    <section data-notificacions-list aria-label="Avisos assignats al teu usuari"></section>
  </div>
</section>
HTML;

    $connection = new ConnexioIntranet();
    $connection->connectarBD();
    if (!$connection->connexio instanceof mysqli) {
        throw new RuntimeException('Intranet DB unavailable', 503);
    }
    $shell = IntranetDevHome::render(
        $connection, $user, '', $csrf, null,
        ['route' => '/notificacions.php', 'content' => $content]
    );
    $connection->desconectarBD();
    $connection = null;
    IntranetDevAccess::renderNotificationsPortal($shell);
} catch (Throwable $error) {
    while (ob_get_level() > $level) ob_end_clean();
    $status = (int) $error->getCode();
    http_response_code(in_array($status, [401, 403, 404, 405], true) ? $status : 503);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('Content-Type: text/plain; charset=utf-8');
    exit(in_array($status, [401, 403], true)
        ? 'No tens permís per consultar notificacions.'
        : 'Notificacions de la intranet no disponibles.');
} finally {
    if ($connection instanceof ConnexioIntranet
        && $connection->connexio instanceof mysqli) {
        try { $connection->closeStmt(); } catch (Throwable) {}
        $connection->desconectarBD();
    }
}
