<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');
require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicContactSubmission.php');

/**
 * Public WEB contact page. Real PrisMa styling and server-rendered navigation,
 * while retaining the explicit environment gate and safe, local asset paths.
 * Sending requires its own independent flag; DEV remains mock/redirect only.
 */
final class PublicContactPage
{
    public static function render(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        // Same-origin POST forms need a usable Origin header for the CSRF origin guard.
        // no-referrer makes browsers send Origin: null; same-origin never discloses
        // the referring URL to other sites, including outbound WhatsApp links.
        header('Referrer-Policy: same-origin');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');
        // The local Font Awesome stylesheet references legacy v4/v5 font files on these two origins.
        // Keep the default/script policy closed; allow fonts only from the stylesheet's exact hosts.

        header('Content-Security-Policy: ' . PublicPrismaShell::csp(true));
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            header('Allow: GET, HEAD, POST');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== '/contacte' && $uri !== '/contacte/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        $audience = PublicReadOnlyRouteUri::configuredAudience('WEB_CONTACT_READ_ONLY_ENABLED');
        if ($audience === null) {
            self::fail(503, 'WEB_CONTACT_NOT_READY');
        }

        if ($method === 'POST') {
            self::submit();
            return;
        }

        try {
            $record = self::fetchReadOnly();
            $enabled = PublicContactSubmission::available();
            $csrf = '';
            $flash = '';
            // HEAD must not require a GET-only session/CSRF token.
            $renderFormEnabled = $enabled && $method === 'GET';
            if ($renderFormEnabled) {
                self::startContactSession();
                if (!isset($_SESSION['prisma_contact_csrf'])) {
                    $_SESSION['prisma_contact_csrf'] = bin2hex(random_bytes(32));
                }
                $csrf = (string) $_SESSION['prisma_contact_csrf'];
                $flash = (string) ($_SESSION['prisma_contact_flash'] ?? '');
                unset($_SESSION['prisma_contact_flash']);
            }
            $html = self::renderContent($record, $renderFormEnabled, $csrf, $flash);
        } catch (Throwable $error) {
            error_log('WEB_CONTACT_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CONTACT_UNAVAILABLE');
        }
        try {
            PublicPrismaShell::send($html, $audience, $uri, $method);
        } catch (Throwable $error) {
            error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
        }
    }

    /**
     * Submit contact details to this same-origin route via either XHR or a
     * traditional HTML form. Only the XHR path returns JSON; the HTML fallback
     * retains POST/Redirect/GET. Personal information is never placed in a URL.
     */
    private static function submit(): void
    {
        $ajax = self::expectsAjax();
        if (!PublicContactSubmission::available()) {
            header('Allow: GET, HEAD');
            self::postError($ajax, 405, 'METHOD_NOT_ALLOWED',
                'El formulari no està disponible en aquest moment.');
        }
        $length = (string) ($_SERVER['CONTENT_LENGTH'] ?? '0');
        $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($type !== 'application/x-www-form-urlencoded'
            || !ctype_digit($length) || (int) $length > 10000
            || $_GET !== []) {
            self::postError($ajax, 400, 'WEB_CONTACT_INVALID_REQUEST',
                'La consulta no és vàlida. Revisa els camps i torna-ho a provar.');
        }
        // The route gate already verified the host against the exact environment.
        $expectedOrigin = 'https://' . strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== $expectedOrigin) {
            self::postError($ajax, 403, 'WEB_CONTACT_ORIGIN_REJECTED',
                'No s’ha pogut validar l’origen de la consulta. Actualitza la pàgina.');
        }
        if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
            && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'], ['same-origin', 'none'], true)) {
            self::postError($ajax, 403, 'WEB_CONTACT_ORIGIN_REJECTED',
                'No s’ha pogut validar l’origen de la consulta. Actualitza la pàgina.');
        }

        try {
            self::startContactSession();
        } catch (Throwable $error) {
            error_log('WEB_CONTACT_SESSION_FAILED: ' . get_class($error));
            self::postError($ajax, 503, 'WEB_CONTACT_SEND_UNAVAILABLE',
                'No s’ha pogut tramitar la consulta. Torna-ho a provar més tard.');
        }
        try {
            $data = PublicContactSubmission::validate($_POST);
            $expected = $_SESSION['prisma_contact_csrf'] ?? null;
            if (!is_string($expected) || !hash_equals($expected, (string) $_POST['csrf_token'])) {
                self::postError($ajax, 403, 'WEB_CONTACT_CSRF_REJECTED',
                    'La sessió de la consulta ha caducat. Actualitza la pàgina.');
            }
            $previous = $_SESSION['prisma_contact_last_submit'] ?? 0;
            if (is_int($previous) && time() - $previous < 30) {
                self::postError($ajax, 429, 'WEB_CONTACT_RATE_LIMITED',
                    'Ja has tramitat una consulta fa poc. Espera uns segons.');
            }

            // Consume the CSRF token and record the attempt before dispatch.
            // Retries never re-send using an already consumed token.
            unset($_SESSION['prisma_contact_csrf']);
            $_SESSION['prisma_contact_last_submit'] = time();
            $outcome = PublicContactSubmission::dispatch($data);
            $message = match ($outcome) {
                'MOCK_NOT_SENT' => 'Validació de prova correcta. No s’ha enviat cap correu (mode mock).',
                'TRANSPORT_ACCEPTED' => 'Consulta enviada. Ens posarem en contacte amb tu.',
                default => 'Consulta acceptada pel transport de proves DEV. No s’ha enviat a destinataris reals.',
            };

            if ($ajax) {
                // The form stays on screen, so provide its next one-use CSRF
                // token instead of relying on a full GET to recreate one.
                $nextToken = bin2hex(random_bytes(32));
                $_SESSION['prisma_contact_csrf'] = $nextToken;
                session_write_close();
                self::respondJson(200, [
                    'ok' => true, 'code' => $outcome, 'message' => $message,
                    'csrf_token' => $nextToken
                ]);
            }

            $_SESSION['prisma_contact_flash'] = $message;
        } catch (InvalidArgumentException $error) {
            self::postError($ajax, 422, 'WEB_CONTACT_INVALID_REQUEST',
                'Revisa les dades del formulari abans d’enviar la consulta.');
        } catch (Throwable $error) {
            error_log('WEB_CONTACT_SEND_FAILED: ' . get_class($error));
            if ($ajax) {
                // A failed transport can happen after the token is consumed;
                // issue another for the form without weakening rate limiting.
                $nextToken = bin2hex(random_bytes(32));
                $_SESSION['prisma_contact_csrf'] = $nextToken;
                session_write_close();
                self::respondJson(503, [
                    'ok' => false, 'code' => 'WEB_CONTACT_SEND_UNAVAILABLE',
                    'message' => 'No s’ha pogut tramitar la consulta. Torna-ho a provar més tard.',
                    'csrf_token' => $nextToken
                ]);
            }
            self::fail(503, 'WEB_CONTACT_SEND_UNAVAILABLE');
        }

        // Progressive enhancement: this redirect only runs without AJAX.
        header('Location: /contacte', true, 303);
    }

    /** Explicit XHR opt-in. An ordinary form POST keeps the existing fallback. */
    private static function expectsAjax(): bool
    {
        $requestedWith = strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')));
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return $requestedWith === 'xmlhttprequest'
            && str_contains($accept, 'application/json');
    }

    private static function postError(bool $ajax, int $status,
        string $code, string $message): never
    {
        if ($ajax) {
            self::respondJson($status, [
                'ok' => false, 'code' => $code, 'message' => $message
            ]);
        }
        self::fail($status, $code);
    }

    private static function respondJson(int $status, array $payload): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR);
        exit;
    }

    private static function startContactSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        if (headers_sent()) throw new RuntimeException('WEB_CONTACT_SESSION_HEADERS_SENT');
        session_name('PRISMA_CONTACT_DEV');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict'
        ]);
        if (!session_start()) throw new RuntimeException('WEB_CONTACT_SESSION_UNAVAILABLE');
    }

    /** Exactly one active published contact row is required. */
    private static function fetchReadOnly(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        try {
            $stmt = $db->prepare('SELECT ADRECA, CP, POBLE, FIX, MBL, EMAIL, HORARI, HESTIU FROM contacte WHERE ESTAT = 1 LIMIT 2');
            if (!$stmt) throw new RuntimeException('WEB_CONTACT_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('WEB_CONTACT_MISSING_OR_AMBIGUOUS');
            }
            $stmt->bind_result($address, $postal, $town, $fixed, $mobile, $email, $hours, $summer);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_CONTACT_FETCH_FAILED');
            $record = [
                'ADRECA' => (string) $address, 'CP' => (string) $postal,
                'POBLE' => (string) $town, 'FIX' => (string) $fixed,
                'MBL' => (string) $mobile, 'EMAIL' => (string) $email,
                'HORARI' => (string) $hours, 'HESTIU' => (string) $summer,
                'ATENCIO' => ''
            ];
            $db->closeStmt();
            $stmt = null;

            // The legacy page also displays time-limited service notices.
            // This extra data is optional until festius_* has migrated to web_dev.
            try {
                $attentionStmt = $db->prepare(
                    'SELECT ft.ATENCIO FROM festius_text ft ' .
                    'INNER JOIN festius_dates fd ON fd.ID_FESTIU = ft.ID ' .
                    'WHERE fd.DATAI <= DATE_ADD(CURRENT_DATE(), INTERVAL 3 DAY) ' .
                    'AND (fd.DATAF >= CURRENT_DATE() OR fd.DATAF IS NULL ' .
                    "OR CAST(fd.DATAF AS CHAR) LIKE '0000-00-00%') " .
                    'ORDER BY fd.DATAI DESC LIMIT 1'
                );
                if ($attentionStmt && $attentionStmt->execute()) {
                    $attentionStmt->bind_result($notice);
                    if ($attentionStmt->fetch()) $record['ATENCIO'] = (string) $notice;
                }
            } catch (Throwable $ignored) {
                // No unrelated page failure if the legacy optional table is missing.
                error_log('WEB_CONTACT_OPTIONAL_ATTENTION_NOT_AVAILABLE');
            } finally {
                if (isset($attentionStmt) && $attentionStmt) $db->closeStmt();
            }
            return $record;
        } finally {
            if (isset($stmt)) $db->closeStmt();
            $db->desconectarBD();
        }
    }

    /**
     * Render the historical Contacte.php structure and exact visible copy.
     * The common header/footer are loaded from their existing same-origin WEB
     * fragments; never invent a separate contact-only site navigation.
     * The historical form GET handler is NOT reactivated.
     */
    public static function renderContent(array $row, bool $formEnabled = false,
        string $csrf = '', string $flash = ''): string
    {
        foreach (['ADRECA', 'CP', 'POBLE', 'FIX', 'MBL', 'EMAIL', 'HORARI', 'HESTIU'] as $field) {
            if (!array_key_exists($field, $row) || !is_string($row[$field])
                || strlen($row[$field]) > 4000) {
                throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
            }
        }
        $address = trim($row['ADRECA']);
        $town = trim($row['POBLE']);
        $postal = trim($row['CP']);
        $email = trim($row['EMAIL']);
        $hours = trim($row['HORARI']);
        if ($address === '' || $town === '' || $hours === ''
            || !preg_match('/^[0-9]{4,5}$/D', $postal)
            || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
        }
        $phones = [];
        foreach (['FIX', 'MBL'] as $field) {
            $phone = trim($row[$field]);
            if ($phone !== '' && !preg_match('/^\+?[0-9 () .-]{6,30}$/D', $phone)) {
                throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
            }
            $phones[$field] = $phone;
        }
        if ($phones['FIX'] === '' && $phones['MBL'] === '') {
            throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
        }
        if ($formEnabled && preg_match('/^[a-f0-9]{64}$/D', $csrf) !== 1) {
            throw new RuntimeException('WEB_CONTACT_CSRF_NOT_AVAILABLE');
        }

        $phoneFixed = self::esc($phones['FIX']);
        $phoneMobile = self::esc($phones['MBL']);
        $phoneLinkFixed = self::phoneHref($phones['FIX']);
        $phoneLinkMobile = self::phoneHref($phones['MBL']);
        $phoneIconHref = $phones['FIX'] !== '' ? $phoneLinkFixed : $phoneLinkMobile;
        $whatsappDigits = preg_replace('/[^0-9]/', '', $phones['MBL']);
        if (strlen($whatsappDigits) === 9) $whatsappDigits = '34' . $whatsappDigits;
        $whatsapp = strlen($whatsappDigits) >= 10 && strlen($whatsappDigits) <= 15
            ? '<a href="https://wa.me/' . $whatsappDigits
                . '" target="_blank" rel="noopener noreferrer">' . $phoneMobile . '</a>'
            : $phoneMobile;
        $mobilePhone = $phones['MBL'] !== ''
            ? '<p>Mòbil: <a href="' . $phoneLinkMobile . '">' . $phoneMobile . '</a></p>' : '';
        $fixedPhone = $phones['FIX'] !== ''
            ? '<p>Fix: <a href="' . $phoneLinkFixed . '">' . $phoneFixed . '</a></p>' : '';
        $summer = trim($row['HESTIU']);
        $month = (int) (new DateTimeImmutable('now',
            new DateTimeZone('Europe/Madrid')))->format('n');
        $summerHtml = $summer !== '' && $month >= 6 && $month <= 9
            ? '<p>' . self::safeText($summer) . '</p>' : '';
        $disabled = $formEnabled ? '' : ' disabled aria-disabled="true"';
        $result = $flash === '' ? '' : '<div id="contacte-result" hidden data-message="'
            . self::esc($flash) . '"></div>';

        $head = <<<'HTML'
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#496BAA">
<meta name="robots" content="noindex,nofollow,noarchive">
<title>Contacte · PrisMa</title>
<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.3">
<link rel="stylesheet" href="/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<link rel="stylesheet" href="/css1619773569/header.min.css?ver=5.2">
<link rel="stylesheet" href="/css1619773569/header_wind.min.css?ver=5.0" media="screen and (min-width:769px)">
<link rel="stylesheet" href="/css1619773569/header_mbl.min.css?ver=5.2" media="screen and (max-width:768px)">
<link rel="stylesheet" href="/css1619773569/footer.min.css?ver=6.1">
<link rel="stylesheet" href="/css1619773569/contacte.min.css?ver=3.0">
<link rel="stylesheet" href="/css1619773569/contacte-recovery.css?ver=20261102d">
<script defer src="/js1619773569/contacte-form.js?ver=20261102close1"></script>
</head>
<body class="index">
<header></header>
<div id="pagina" class="prisma-container container separacio-peu" role="main">
HTML;
        $content = '<h1>Contacte</h1>'
            . '<p class="text-justify">Si tens qualsevol pregunta sobre els cursos o serveis de PrisMa, '
            . 'no dubtis a visitar-nos o a contactar amb nosaltres per telèfon '
            . 'o mitjançant el nostre formulari.</p>'
            . '<div class="d-flex flex-column flex-md-row w-100">'
            . '<div class="col-12 col-md-4 text-center">'
            . '<div class="icones"><i class="fas fa-user-clock" aria-hidden="true"></i></div>'
            . '<h2 class="text-center">Horari</h2><p>' . self::safeText($hours) . '</p>'
            . $summerHtml . '</div>'
            . '<div class="col-12 col-md-4 text-center">'
            // A single phone icon must work on every viewport without CSS hiding a duplicate.
            . '<div class="icones"><a class="contact-phone-call-link" href="' . $phoneIconHref
            . '" aria-label="Truca a PrisMa">'
            . '<i class="fa fa-phone contact-phone-icon" aria-hidden="true"></i></a></div>'
            . '<h2 class="text-center">Telèfons</h2>'
            . '<p class="contact-phone-desktop">Fix: ' . $phoneFixed
            . '<br>Mòbil: ' . $phoneMobile . '</p>'
            . '<div class="contact-phone-mobile">' . $fixedPhone . $mobilePhone . '</div>'
            . '</div>'
            . '<div class="col-12 col-md-4 text-center">'
            . '<div class="icones"><i class="fab fa-whatsapp contact-whatsapp-icon" aria-hidden="true"></i></div>'
            . '<h2 class="text-center">WhatsApp</h2><p>' . $whatsapp . '</p>'
            . '</div></div>';
        $attention = trim((string) ($row['ATENCIO'] ?? ''));
        if ($attention !== '' && strlen($attention) <= 4000) {
            $content .= '<div class="col-12 horari-atencio text-center">' .
                self::renderAttention($attention) . '</div>';
        }

        $content .= '<form id="contacte-form" class="prisma-contact border-radius-2 p-4 mt-4" '
            . 'method="post" action="/contacte" accept-charset="UTF-8">'
            . '<h2 class="titol text-center">Deixa&#39;ns la teva consulta</h2>'
            . '<div class="d-flex flex-column flex-md-row">'
            . '<div class="col-12 col-md-4">'
            . self::input('name', 'Nom', 'text', 120, 'nom_erroni')
            . '</div><div class="col-12 col-md-4">'
            . self::input('email', 'Adreça electrònica', 'email', 190, 'correu_erroni')
            . '</div><div class="col-12 col-md-4">'
            . self::input('telf', 'Telèfon', 'tel', 30, 'telf_erroni')
            . '</div></div>'
            . '<div class="col-12"><div class="form-group field-wrap position-relative">'
            . '<label for="message"><span class="camp">Missatge</span><span class="req">*</span></label>'
            . '<textarea class="form-control" id="message" name="message" '
            . 'maxlength="4000" aria-required="true" required></textarea>'
            . '<span id="message_erroni"></span></div></div>'
            . '<label for="comprovaSpam" class="comprovaSpam d-none">Si veus això, no omplis el camp!</label>'
            . '<input type="text" id="comprovaSpam" name="comprovaSpam" '
            . 'class="comprovaSpam d-none" value="" tabindex="-1" autocomplete="off">'
            . '<input type="hidden" name="csrf_token" value="' . self::esc($csrf) . '">'
            . '<div class="col-12 text-center cnt_enviar_dades">'
            . '<button type="submit" id="form_enviar_dades" class="boto-blau enviar-consulta '
            . 'border-0 border-radius-2 text-center text-white"' . $disabled
            . '>Envia</button></div></form>';

        $modal = <<<'HTML'
<div class="modal fade" id="modalCorreuValid" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="modalCorreuValidTitle">
  <div class="modal-dialog modal-dialog-centered modal-notify modal-warning" role="document">
    <div class="modal-content border-0">
      <div class="modal-header bg-warning justify-content-center">
        <p class="modal-title font-weight-bold m-0" id="modalCorreuValidTitle">Avís</p>
        <button type="button" class="close" data-contact-modal-close aria-label="Tanca"><span class="text-white" aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body text-center" id="modalCorreuValidBody"></div>
      <div class="modal-footer justify-content-center text-center border-0 pt-0 mb-2">
        <button type="button" class="btn btn-warning" data-contact-modal-close>D'acord</button>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="modalErrors" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="modalErrorsTitle">
  <div class="modal-dialog modal-dialog-centered modal-notify modal-danger" role="document">
    <div class="modal-content w-100">
      <div class="modal-header border-0 text-white">
        <p class="modal-title modal-title-danger text-white" id="modalErrorsTitle">Errors</p>
        <button type="button" class="close" data-contact-modal-close aria-label="Tanca"><span class="text-white" aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body" id="modalErrorsBody"></div>
      <div class="modal-footer justify-content-center">
        <button type="button" class="btn btn-danger" data-contact-modal-close>Tanca</button>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="modalSuccess" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="modalSuccessTitle">
  <div class="modal-dialog modal-dialog-centered modal-notify modal-success" role="document">
    <div class="modal-content">
      <div class="modal-header border-0 background-prisma text-white">
        <p class="modal-title modal-title-success text-white" id="modalSuccessTitle">Consulta enviada</p>
        <button type="button" class="close" data-contact-modal-close aria-label="Tanca"><span class="text-white" aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body" id="modalSuccessBody"></div>
      <div class="modal-footer justify-content-center text-center">
        <button type="button" class="btn boto-blau text-white" data-contact-modal-close>Tanca</button>
      </div>
    </div>
  </div>
</div>
HTML;
        return $head . $content . $modal . $result
            . '</div><footer class="prisma-footer"></footer></body></html>';
    }

    private static function input(string $id, string $label, string $type,
        int $max, string $errorId): string
    {
        return '<div class="form-group field-wrap position-relative">'
            . '<label for="' . $id . '"><span class="camp">' . self::esc($label)
            . '</span><span class="req">*</span></label>'
            . '<input type="' . $type . '" class="form-control" id="' . $id
            . '" name="' . $id . '" maxlength="' . $max
            . '" aria-required="true" required>'
            . '<span id="' . $errorId . '"></span></div>';
    }

    /** Preserve editorial formatting, never attributes, active markup or URLs. */
    private static function renderAttention(string $value): string
    {
        $parts = preg_split('~(<\/?(?:p|strong|b|em|i|span)\s*>|<br\s*/?>|<span\s+class\s*=\s*(?:"font-weight-bold"|\x27font-weight-bold\x27)\s*>)~i',
            $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) return self::safeText($value);
        $html = '';
        $stack = [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $html .= nl2br(self::esc($part), false);
                continue;
            }
            if (preg_match('~^<br\s*/?>$~iD', $part)) {
                $html .= '<br>';
                continue;
            }
            if (preg_match('~^</([a-z]+)\s*>$~iD', $part, $match)) {
                $tag = strtolower($match[1]);
                if (end($stack) === $tag) {
                    array_pop($stack);
                    $html .= '</' . $tag . '>';
                }
                continue;
            }
            if (preg_match('~^<([a-z]+)~i', $part, $match)) {
                $tag = strtolower($match[1]);
                $stack[] = $tag;
                $html .= $tag === 'span' && stripos($part, 'class') !== false
                    ? '<span class="font-weight-bold">' : '<' . $tag . '>';
            }
        }
        while ($stack !== []) $html .= '</' . array_pop($stack) . '>';
        return $html;
    }

    /** Database text is escaped, preserving only harmless line break tags. */
    private static function safeText(string $value): string
    {
        $escaped = nl2br(self::esc($value), false);
        return preg_replace('~&lt;br\s*/?&gt;~i', '<br>', $escaped) ?? $escaped;
    }

    private static function phoneHref(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($digits) === 9) $digits = '34' . $digits;
        return 'tel:+' . $digits;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fail(int $code, string $reason): never
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $reason;
        exit;
    }
}
