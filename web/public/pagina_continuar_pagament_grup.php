<?php
declare(strict_types=1);

require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php')
    ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');
require_once PrismaWebLayout::path('inc/GroupEnrollmentConfirmation.php');
require_once PrismaWebLayout::path('inc/Uc118GroupLegacyConfirmationEncoder.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentAccessToken.php');
require_once PrismaWebLayout::path('inc/GroupedPaymentTokenPolicy.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$connection = null;
$stmt = null;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Cal utilitzar el botó de pagament de la confirmació.');
    }
    $path = '/continuarPagamentGrup';
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)
        || $origin !== PrismaPayUrls::base()
        || !in_array((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''), ['', 'same-origin'], true)
        || parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) !== $path) {
        http_response_code(403);
        exit('No s’ha pogut continuar el pagament. Torna a obrir la confirmació.');
    }
    $view = $_GET['view'] ?? null;
    $rawQuery = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
    $freshProof = $_POST['fresh_authorization'] ?? null;
    $freshPostValid = $_POST === [] || (
        count($_POST) === 1 && is_string($freshProof)
        && preg_match('/^[a-f0-9]{64}$/D', $freshProof) === 1
    );
    if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1
        || $rawQuery !== 'view=' . $view || !$freshPostValid) {
        http_response_code(400);
        exit('L’accés al pagament no és vàlid. Torna a obrir la confirmació.');
    }
    // The academic bearer is in a short-lived, endpoint-only HttpOnly cookie.
    $academicToken = PayBrowserAccess::token($path);
    $connection = new ConnexioBBDDSTMT();
    $connection->connectarBD();
    $scope = GroupEnrollmentConfirmation::readScope($connection->connexio, $academicToken);
    $idPag = $scope['idpag'];
    if (!is_int($idPag) || $idPag <= 0) {
        throw new RuntimeException('GROUP_PAYMENT_CONTINUATION_SCOPE_INVALID');
    }

    $stmt = $connection->prepare(
        'SELECT VALOR FROM params WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP
         AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2'
    );
    $type = 'keyEncriptar';
    if (!$stmt || !$stmt->bind_param('s', $type) || !$stmt->execute()
        || !$stmt->store_result() || $stmt->num_rows !== 1
        || !$stmt->bind_result($keyEncr) || $stmt->fetch() !== true
        || $stmt->fetch() !== null || $stmt->errno !== 0
        || !is_string($keyEncr) || trim($keyEncr) === ''
        || strlen($keyEncr) > 4096) {
        throw new RuntimeException('GROUP_PAYMENT_CONTINUATION_KEY_UNAVAILABLE');
    }
    $stmt->close();
    $stmt = null;
    $connection->desconectarBD();
    $connection = null;

    // The original checkout will validate OTP (when enabled), fiscal recipient,
    // due amount and Redsys intent in its own guarded flow.
    if (GroupedPaymentTokenPolicy::cutoverEnabled()) {
        $paymentToken = GroupedPaymentAccessToken::encode(
            $idPag, $keyEncr, GroupedPaymentTokenPolicy::expiryFromEnvironment()
        );
    } else {
        $paymentToken = Uc118GroupLegacyConfirmationEncoder::issue(
            $idPag, $keyEncr, Uc118GroupLegacyConfirmationEncoder::prepareIv()
        );
    }
    // Fresh code-free checkout is only reachable from the actual signed
    // enrollment session. An academic bearer/old bookmark is not enough.
    $freshAuthorized = false;
    if (is_string($freshProof)
        && \Prisma\Sif\Service\FreshConfirmationSession::enabled()
        && getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'
        && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
        && filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
        require_once PrismaWebLayout::path('GroupCheckoutToken.php');
        // The private checkout is deployed at PAY/htdocs/private/checkout-release.
        $config = require dirname(__DIR__, 2) . '/config/sif.php';
        $freshService = new \Prisma\Sif\Service\FreshConfirmationSession(
            \Prisma\Sif\Database\ConnectionFactory::make($config),
            \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config)
        );
        $freshService->authorizeCheckout(GroupCheckoutToken::issue($idPag), $freshProof, 'GRUP');
        $freshAuthorized = true;
    }
    unset($academicToken, $keyEncr);
    $target = PrismaPayUrls::url('/pagaments/') . $paymentToken;
    PrismaPayUrls::assertPayUrl($target);
    // No Redsys intent, charge, invoice or accounting change happens here.
    $cookie = 'pay_access_' . substr(hash('sha256', $path), 0, 16) . '_' . $view;
    setcookie($cookie, '', [
        'expires' => time() - 3600, 'path' => $path,
        'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
    ]);
    if ($freshAuthorized) {
        // Render the SAME guarded group checkout form from the confirmation
        // path, without visiting an ordinary /pagaments/ email-link URL.
        require_once PrismaWebLayout::path('PagamentGrupAutomatic.php');
        $GLOBALS['prisma_fresh_confirmation_proof'] = $freshProof;
        $payment = new PagamentGrupAutomatic($idPag);
        $formHtml = $payment->mostrarPaginaConfirmacio();
        $webBase = htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow,noarchive">'
            . '<meta name="referrer" content="no-referrer">'
            . '<title>Continuar el pagament del grup · PrisMa</title>'
            . '<link rel="stylesheet" href="' . $webBase . '/css1619773569/estructura.min.css?ver=5.0">'
            . '<link rel="stylesheet" href="' . $webBase . '/css1619773569/pagamentGrup.min.css?ver=5.3">'
            . '<link rel="stylesheet" href="' . $webBase . '/css1619773569/header.min.css?ver=5.2">'
            . '<link rel="stylesheet" href="' . $webBase . '/css1619773569/footer.min.css?ver=6.2">'
            . '<script defer src="/js1619773569/fresh-group-confirmation.js"></script>'
            . '</head><body class="index"><main class="prisma-container container separacio-peu">'
            . $formHtml . '</main></body></html>';
        exit;
    }
    // Opening /pagaments/ later always uses the existing email-code gate.
    header('Location: ' . $target, true, 303);
    exit;
} catch (Throwable $error) {
    error_log('UC118_GROUP_PAYMENT_CONTINUATION_UNAVAILABLE class=' . get_class($error));
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No hem pogut obrir el pagament. Torna a la confirmació o consulta el correu de la persona responsable del grup. No cal repetir la inscripció.';
} finally {
    if ($stmt instanceof mysqli_stmt) {
        try { $stmt->close(); } catch (Throwable) {}
    }
    if ($connection !== null) {
        try { $connection->desconectarBD(); } catch (Throwable) {}
    }
}
