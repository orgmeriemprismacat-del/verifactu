<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$renderBufferLevel = ob_get_level();

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('INTRA_HISTORY_METHOD_NOT_ALLOWED', 405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    require_once dirname(__DIR__) . '/IntranetDiscountHistoryAccess.php';
    require_once dirname(__DIR__) . '/UC116DiscountSummaryAccess.php';
    [$historyActor] = IntranetDiscountHistoryAccess::actor((bool) ($configOk ?? false));
    $csrfSummary = UC116DiscountSummaryAccess::csrfToken();
    $_SESSION['dev_seen_at'] = time();

    ob_start();
    ?>
<div class="discount-workspace">
<section aria-labelledby="historic-descomptes-titol">
<h2 id="historic-descomptes-titol">Descomptes documentals registrats</h2>
<p class="discount-intro">Consulta el tipus de descompte i l’estat registrat de cada matrícula, incloses les inscripcions antigues.</p>
<button id="uc116-historic-refresh" type="button">Actualitzar històric</button>
<ul id="uc116-historic-list" aria-label="Històric de validació de descomptes"></ul>
<button id="uc116-historic-next" type="button" hidden>Veure anteriors</button>
<output id="uc116-historic-status" role="status" aria-live="polite"></output>
</section>
</div>
    <?php
    $content = (string) ob_get_clean();
    require_once dirname(__DIR__) . '/IntranetDevHome.php';
    require_once dirname(__DIR__) . '/IntranetDevAccess.php';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('INTRA_HISTORY_SESSION_REQUIRED', 401);
    }
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render($reader, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route' => IntranetDiscountHistoryAccess::ROUTE, 'content' => $content]);
    } finally {
        try { $reader->desconectarBD(); } catch (Throwable $ignored) {}
    }
    IntranetDevAccess::renderDiscountPortal($shell, [
        'history' => true, 'actor_scope' => hash('sha256', $historyActor), 'can_write' => false,
        'csrf_summary' => $csrfSummary, 'summary' => true,
        'usoc' => false, 'novice' => false,
    ]);
} catch (Throwable $error) {
    while (ob_get_level() > $renderBufferLevel) ob_end_clean();
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 503], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    error_log('INTRA_DISCOUNT_HISTORY_FAILED code=' . $code . ' reason=' . get_class($error));
    echo match ($code) {
        401 => 'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.',
        403 => 'No tens permís per consultar l’històric de validació de descomptes. Revisa els rols de visualització d’aquest apartat a Gestionar accessos.',
        405 => 'Mètode no permès.',
        default => 'No es pot carregar l’històric de validació de descomptes. Revisa el registre INTRA_DISCOUNT_HISTORY_FAILED del servidor.',
    };
}
