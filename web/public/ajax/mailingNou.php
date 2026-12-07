<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/NewsletterSubmissionRequest.php');
require_once PrismaWebLayout::path('inc/NewsletterConfirmationCapability.php');
require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
require_once PrismaWebLayout::path('inc/NewsletterPayFooterSubmission.php');

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

// Native PAY forms submit to WEB in a new tab. Ordinary WEB AJAX remains
// same-origin, and both routes share the existing single REQUEST writer.
$payForm = NewsletterPayFooterSubmission::isAuthorized($_SERVER);
$respond = static function (string $message, int $status = 200) use ($payForm): never {
    NewsletterPayFooterSubmission::respond($message, $status, $payForm);
};

// Reject before opening the DB or loading a mail class when the request or
// authoritative local confirmation dependency is unavailable.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    $respond('Mètode no permès.', 405);
}
try {
    if (!$payForm) PublicWebMutationAuthorization::assertSameOriginAjax();
    NewsletterSubmissionRequest::assertWebHost((string) ($_SERVER['HTTP_HOST'] ?? ''));
} catch (InvalidArgumentException $error) {
    http_response_code(403);
    $respond('Sol·licitud no autoritzada.', 403);
} catch (Throwable $error) {
    http_response_code($error->getCode() === 403 ? 403 : 503);
    $respond('Sol·licitud no disponible.', $error->getCode() === 403 ? 403 : 503);
}
try {
    $correu = NewsletterSubmissionRequest::email($_POST, $_GET);
} catch (InvalidArgumentException $error) {
    http_response_code(422);
    $respond('Sol·licitud no vàlida.', 422);
}
$newsletterDependency = NewsletterSubmissionRequest::dependencyStatus();
if (!$newsletterDependency['available']) {
    http_response_code(503);
    $respond('El servei de subscripció no està disponible temporalment.', 503);
}
try {
    $capability = new NewsletterConfirmationCapability();
    $capability->prepare();
} catch (Throwable $error) {
    http_response_code(503);
    $respond('El servei de subscripció no està disponible temporalment.', 503);
}

// Keep the existing REQUEST writer and sender identities. This never activates
// mailing or creates a second consent master; the original consumer confirms it.
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('Mail.php');
$connexio = null;
$statementOpen = false;
$connectionOpen = false;
$resultMessage = 'El servei de subscripció no està disponible temporalment.';
try {
    $token = $capability->issue($correu, static function () use (
        $correu, &$connexio, &$connectionOpen, &$statementOpen
    ): void {
        $connexio = new ConnexioBBDDSTMT();
        $connexio->connectarBD();
        $connectionOpen = true;
        $stmt = $connexio->prepare('INSERT INTO subscriptors (CORREU, DATA) VALUES (?, CURRENT_DATE)');
        $statementOpen = is_object($stmt);
        if (!$statementOpen || !$stmt->bind_param('s', $correu) || !$stmt->execute()) {
            throw new RuntimeException('NEWSLETTER_REQUEST_WRITE_FAILED');
        }
        $connexio->closeStmt();
        $statementOpen = false;
        $connexio->desconectarBD();
        $connectionOpen = false;
    });
    $confirmationUrl = NewsletterSubmissionRequest::confirmationUrl($token);

    $safeEmail = htmlspecialchars($correu, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUrl = htmlspecialchars($confirmationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $prisma = new Mail();
    $prisma->addSubject('[Sol·licitud de subscripció] núm.' . (new DateTime())->getTimestamp());
    $prisma->addHeaders("Atenció a l'usuari", 'atencio.usuari@prisma.cat', $correu);
    $prisma->addTo('PrisMa Atenció Usuari<atencio.usuari@prisma.cat>');
    $prisma->addMissatge('<p>' . $safeEmail . '</p>');
    $prisma->sendMessage();

    $alumne = new Mail();
    $alumne->addSubject('Confirmació subscripció butlletí PrisMa');
    $alumne->addHeaders("Atenció a l'usuari", 'atencio.usuari@prisma.cat', 'atencio.usuari@prisma.cat');
    $alumne->addTo($correu);
    $alumne->addMissatge('<p>Hola,</p><p>Hem rebut una sol·licitud de subscripció al nostre butlletí electrònic per a l’adreça de correu electrònic <strong>' .
        $safeEmail . '</strong>.</p><p>Pots confirmar-la <a href="' . $safeUrl .
        '" target="_blank" rel="noopener">fent clic aquí</a> o bé visitant l’enllaç ' . $safeUrl .
        '.</p><p>L’enllaç és vàlid durant 24 hores. Si has demanat més d’un enllaç, utilitza el més recent.</p><p>Si la subscripció no va adreçada a tu, simplement ignora aquest missatge.</p><p>Equip PrisMa</p>');
    $alumne->sendMessage();

    // Existing frontend wire response means REQUESTED, never confirmed/ACTIVE.
    $resultMessage = 'ok';
} catch (Throwable $error) {
    http_response_code(503);
    error_log('NEWSLETTER_REQUEST_UNAVAILABLE');
    $resultMessage = 'El servei de subscripció no està disponible temporalment.';
} finally {
    if ($statementOpen) {
        try { $connexio->closeStmt(); } catch (Throwable $ignored) {}
    }
    if ($connectionOpen) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
}

$respond($resultMessage, http_response_code() ?: 200);
