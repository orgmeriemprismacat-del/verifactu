<?php
declare(strict_types=1);

require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/NewsletterConfirmation.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$title = 'Subscripció al butlletí PrisMa';
$message = '';
$email = '';
$token = '';
$csrf = '';
$showForm = false;
$home = '/';
try {
    NewsletterSubmissionRequest::assertWebHost((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $home = PrismaPayUrls::webBase();
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        http_response_code(405);
        $message = 'Mètode no permès.';
    } elseif ($method === 'GET' && array_keys($_GET) === ['mail'] && is_string($_GET['mail'])) {
        // Historical public email links are not proof of mailbox ownership.
        // Preserve the route, but never reflect, query or activate that address.
        $message = 'Aquest enllaç de subscripció és antic. Demana un enllaç nou al formulari del butlletí de la web.';
    } else {
        $values = $method === 'GET' ? $_GET : $_POST;
        $allowed = $method === 'GET' ? ['token'] : ['token', 'csrf'];
        if (($method === 'POST' && $_GET !== []) || array_diff(array_keys($values), $allowed) !== []
            || !is_string($values['token'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $values['token']) !== 1) {
            throw new InvalidArgumentException('INVALID_NEWSLETTER_CAPABILITY');
        }
        $token = $values['token'];
        $capability = new NewsletterConfirmationCapability();
        // Read-only preview and expiry/generation validation before session/DB.
        $preview = $capability->inspect($token);
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('NEWSLETTER_SESSION_UNAVAILABLE');
        }
        session_name('PRISMA_NEWSLETTER_CONFIRMATION');
        if (!session_start(['use_strict_mode'=>1, 'use_only_cookies'=>1,
            'cookie_path'=>'/mailing/', 'cookie_secure'=>true, 'cookie_httponly'=>true,
            'cookie_samesite'=>'Lax'])) {
            throw new RuntimeException('NEWSLETTER_SESSION_UNAVAILABLE');
        }
        if ($method === 'POST') {
            $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
            $expectedOrigin = 'https://' . strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
            if (($origin !== '' && $origin !== $expectedOrigin)
                || !is_string($values['csrf'] ?? null)
                || !is_string($_SESSION['newsletter_csrf'] ?? null)
                || !hash_equals($_SESSION['newsletter_csrf'], $values['csrf'])) {
                session_write_close();
                http_response_code(403);
                $message = 'No hem pogut validar la confirmació. Torna a obrir l’enllaç del correu.';
            } else {
                // Release the session lock before the separately serialized DB operation.
                unset($_SESSION['newsletter_csrf']);
                session_write_close();
                $result = NewsletterConfirmation::confirm($capability, $token);
                $message = $result === 'INSERTED'
                    ? 'La teva subscripció al butlletí ha quedat enregistrada.'
                    : 'Aquesta adreça ja es troba subscrita al butlletí.';
            }
        } else {
            if (!is_string($_SESSION['newsletter_csrf'] ?? null)) {
                $_SESSION['newsletter_csrf'] = bin2hex(random_bytes(32));
            }
            $csrf = $_SESSION['newsletter_csrf'];
            session_write_close();
            $email = $preview['email'];
            $message = 'Confirma que vols rebre el butlletí electrònic de PrisMa en aquesta adreça:';
            $showForm = true;
        }
    }
} catch (InvalidArgumentException $error) {
    if ($error->getMessage() === 'INVALID_NEWSLETTER_ORIGIN') {
        http_response_code(403);
        $message = 'Sol·licitud no autoritzada.';
    } else {
        http_response_code(422);
        $message = 'Aquest enllaç ja no és vàlid. Demana un enllaç nou al formulari del butlletí de la web.';
    }
} catch (Throwable $error) {
    http_response_code(503);
    error_log('NEWSLETTER_CONFIRMATION_UNAVAILABLE');
    $message = 'No hem pogut completar la confirmació. Torna-ho a provar obrint l’enllaç del correu. Si el problema continua, demana un enllaç nou.';
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $escape($title) ?></title></head>
<body><main>
<h1><?= $escape($title) ?></h1>
<p><?= $escape($message) ?></p>
<?php if ($showForm): ?>
<p><strong><?= $escape($email) ?></strong></p>
<form action="/mailing/subscripcio.php" method="post">
<input type="hidden" name="token" value="<?= $escape($token) ?>">
<input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
<button type="submit">Confirma la subscripció</button>
</form>
<?php endif; ?>
<p>Per donar-te de baixa o consultar la subscripció, escriu a <a href="mailto:atencio.usuari@formacio.prisma.cat">atencio.usuari@formacio.prisma.cat</a>.</p>
<p><a href="<?= $escape($home) ?>">Torna a la web de PrisMa</a></p>
</main></body></html>
