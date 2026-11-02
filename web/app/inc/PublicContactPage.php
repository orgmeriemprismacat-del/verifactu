<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');
require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicContactSubmission.php');

/**
 * WEB-DEV contact page. Real PrisMa styling and server-rendered navigation,
 * while retaining the explicit environment gate and safe, local asset paths.
 * Sending requires its own independent DEV-only flag and mock/sink/redirect.
 */
final class PublicContactPage
{
    public static function render(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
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
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_CONTACT_READ_ONLY_ENABLED') !== '1') {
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
            if ($method === 'GET' && $enabled) {
                self::startContactSession();
                if (!isset($_SESSION['prisma_contact_csrf'])) {
                    $_SESSION['prisma_contact_csrf'] = bin2hex(random_bytes(32));
                }
                $csrf = (string) $_SESSION['prisma_contact_csrf'];
                $flash = (string) ($_SESSION['prisma_contact_flash'] ?? '');
                unset($_SESSION['prisma_contact_flash']);
            }
            $html = self::renderContent($record, $enabled, $csrf, $flash);
        } catch (Throwable $error) {
            error_log('WEB_CONTACT_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CONTACT_UNAVAILABLE');
        }
        if ($method !== 'HEAD') {
            try {
                echo PublicPrismaShell::decorate($html);
            } catch (Throwable $error) {
                error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
                self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
            }
        }
    }

    /** POST stays on /contacte; no legacy GET carrying name, email or message. */
    private static function submit(): void
    {
        if (!PublicContactSubmission::available()) {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $length = (string) ($_SERVER['CONTENT_LENGTH'] ?? '0');
        $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($type !== 'application/x-www-form-urlencoded'
            || !ctype_digit($length) || (int) $length > 10000
            || $_GET !== []) {
            self::fail(400, 'WEB_CONTACT_INVALID_REQUEST');
        }
        if (isset($_SERVER['HTTP_ORIGIN'])
            && $_SERVER['HTTP_ORIGIN'] !== 'https://web-dev.prisma.cat') {
            self::fail(403, 'WEB_CONTACT_ORIGIN_REJECTED');
        }
        if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
            && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'], ['same-origin', 'none'], true)) {
            self::fail(403, 'WEB_CONTACT_ORIGIN_REJECTED');
        }
        self::startContactSession();
        try {
            $data = PublicContactSubmission::validate($_POST);
            $expected = $_SESSION['prisma_contact_csrf'] ?? null;
            if (!is_string($expected) || !hash_equals($expected, (string) $_POST['csrf_token'])) {
                self::fail(403, 'WEB_CONTACT_CSRF_REJECTED');
            }
            $previous = $_SESSION['prisma_contact_last_submit'] ?? 0;
            if (is_int($previous) && time() - $previous < 30) {
                self::fail(429, 'WEB_CONTACT_RATE_LIMITED');
            }
            // Rotate and rate-limit BEFORE any transport request to prevent replay.
            unset($_SESSION['prisma_contact_csrf']);
            $_SESSION['prisma_contact_last_submit'] = time();
            $outcome = PublicContactSubmission::dispatch($data);
            $_SESSION['prisma_contact_flash'] = $outcome === 'MOCK_NOT_SENT'
                ? 'Validació de prova correcta. No s’ha enviat cap correu (mode mock).'
                : 'Consulta acceptada pel transport de proves DEV. No s’ha enviat a destinataris reals.';
        } catch (InvalidArgumentException $error) {
            self::fail(422, 'WEB_CONTACT_INVALID_REQUEST');
        } catch (Throwable $error) {
            error_log('WEB_CONTACT_SEND_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CONTACT_SEND_UNAVAILABLE');
        }
        header('Location: /contacte', true, 303);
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
        $db = new ConnexioBBDDSTMT();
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
            return [
                'ADRECA' => (string) $address, 'CP' => (string) $postal,
                'POBLE' => (string) $town, 'FIX' => (string) $fixed,
                'MBL' => (string) $mobile, 'EMAIL' => (string) $email,
                'HORARI' => (string) $hours, 'HESTIU' => (string) $summer
            ];
        } finally {
            if (isset($stmt)) $db->closeStmt();
            $db->desconectarBD();
        }
    }

    /** Pure HTML renderer, independent of MySQL, sessions and SMTP. */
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
        $postal = str_pad($postal, 5, '0', STR_PAD_LEFT);
        $phones = [];
        foreach (['FIX' => 'Fix', 'MBL' => 'Mòbil'] as $key => $label) {
            $phone = trim($row[$key]);
            if ($phone === '') continue;
            if (!preg_match('/^\+?[0-9 () .-]{6,30}$/D', $phone)) {
                throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
            }
            $href = preg_replace('/[ () .-]/', '', $phone);
            $phones[] = '<p>' . self::esc($label) . ': <a href="tel:'
                . self::esc($href) . '">' . self::esc($phone) . '</a></p>';
        }
        if ($phones === []) throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
        $phoneHtml = implode('', $phones);
        $mobile = trim($row['MBL']);
        $wa = preg_replace('/[^0-9]/', '', $mobile);
        if (strlen($wa) === 9) $wa = '34' . $wa;
        $whatsapp = strlen($wa) >= 10 && strlen($wa) <= 15
            ? '<a href="https://wa.me/' . self::esc($wa)
                . '" rel="noopener noreferrer" target="_blank">WhatsApp</a>'
            : '<a href="mailto:' . self::esc($email) . '">Correu electrònic</a>';
        $summer = trim($row['HESTIU']);
        $summerHtml = $summer === '' ? '' : '<p>Horari d’estiu: '
            . nl2br(self::esc($summer), false) . '</p>';
        $status = $flash === '' ? '' : '<div role="status" class="contact-status">'
            . self::esc($flash) . '</div>';
        if ($formEnabled && preg_match('/^[a-f0-9]{64}$/D', $csrf) !== 1) {
            throw new RuntimeException('WEB_CONTACT_CSRF_NOT_AVAILABLE');
        }
        $disabled = $formEnabled ? '' : ' disabled aria-disabled="true"';
        $formNotice = $formEnabled ? '' :
            '<p class="contact-unavailable" role="status">L’enviament del formulari '
            . 'està pendent d’activació en aquest entorn de proves.</p>';
        $header = <<<'HTML'
<header class="prisma-site-header">
  <div id="top-menu" class="top-menu py-1">
    <div class="container contact-top-inner">
      <p>Formació permanent del professorat i de professionals del desenvolupament infantil</p>
      <p><a href="/preguntes-frequents">FAQ</a> · 972 21 75 65</p>
    </div>
  </div>
  <div class="prisma-header">
    <nav id="nav-header" class="navbar prisma-nav w-100 background-prisma" aria-label="Navegació principal">
      <div class="container contact-brand-inner">
        <a href="/" class="navbar-brand prisma-brand contact-brand" aria-label="PrisMa · Inici">
          <img src="/img/logo-prisma-light.png" width="139" height="46" alt="PrisMa">
        </a>
        <ul class="contact-nav-links">
          <li><a href="/">Inici</a></li>
          <li><a href="/cursos">Cursos</a></li>
          <li><a href="/packs">Packs</a></li>
          <li><a href="/perfils-professionals">Perfils professionals</a></li>
          <li><a href="/qui-som">Qui som</a></li>
          <li><a href="/contacte" aria-current="page">Contacte</a></li>
        </ul>
      </div>
    </nav>
  </div>
</header>
HTML;
        $head = <<<'HTML'
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="theme-color" content="#496BAA">
<title>Contacte · PrisMa</title>
<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.3">
<link rel="stylesheet" href="/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<link rel="stylesheet" href="/css1619773569/header.min.css?ver=5.2">
<link rel="stylesheet" href="/css1619773569/header_wind.min.css?ver=5.0" media="screen and (min-width:769px)">
<link rel="stylesheet" href="/css1619773569/header_mbl.min.css?ver=5.2" media="screen and (max-width:768px)">
<link rel="stylesheet" href="/css1619773569/footer.min.css?ver=6.1">
<link rel="stylesheet" href="/css1619773569/contacte.min.css?ver=3.0">
<link rel="stylesheet" href="/css1619773569/contacte-recovery.css?ver=20261102">
</head>
<body class="index">
HTML;
        $privacy = <<<'HTML'
<p class="contact-privacy">Les dades facilitades s’utilitzaran per atendre la consulta.
Consulta la <a href="/politica-privacitat">política de privacitat</a>.</p>
HTML;
        $footer = <<<'HTML'
<footer class="prisma-footer contact-site-footer">
  <div class="container">
    <p>Associació per al Desenvolupament Infantil i Familiar PrisMa</p>
    <p><a href="/avis-legal">Avís legal</a> · <a href="/politica-privacitat">Privacitat</a> · <a href="/cookies">Cookies</a></p>
  </div>
</footer>
</body>
</html>
HTML;
        return $head . $header
            . '<main id="contacte-page" class="prisma-container container separacio-peu" role="main">'
            . '<h1>Contacte</h1>'
            . '<p class="contact-intro">Si tens qualsevol pregunta sobre els cursos o serveis de '
            . 'PrisMa, pots contactar amb nosaltres per telèfon o deixar-nos la teva consulta.</p>'
            . '<div class="contact-info-cards">'
            . '<section class="contact-info-card"><div class="icones"><i class="fas fa-user-clock" aria-hidden="true"></i></div>'
            . '<h2>Horari</h2><p>' . nl2br(self::esc($hours), false) . '</p>'
            . $summerHtml . '</section>'
            . '<section class="contact-info-card"><div class="icones"><i class="fas fa-phone" aria-hidden="true"></i></div>'
            . '<h2>Telèfons</h2>' . $phoneHtml . '</section>'
            . '<section class="contact-info-card"><div class="icones"><i class="fab fa-whatsapp" aria-hidden="true"></i></div>'
            . '<h2>WhatsApp</h2><p>' . $whatsapp . '</p></section></div>'
            . '<address class="contact-address"><p>' . self::esc($address) . ', '
            . self::esc($postal) . ' ' . self::esc($town) . '</p>'
            . '<p>Correu: <a href="mailto:' . self::esc($email) . '">'
            . self::esc($email) . '</a></p></address>'
            . $status
            . '<form id="contacte-form" class="prisma-contact border-radius-2" '
            . 'action="/contacte" method="post" accept-charset="UTF-8">'
            . '<h2 class="titol text-center">Deixa’ns la teva consulta</h2>'
            . $formNotice . '<div class="contact-fields">'
            . self::input('name', 'Nom', 'text', 120)
            . self::input('email', 'Adreça electrònica', 'email', 190)
            . self::input('telf', 'Telèfon', 'tel', 30)
            . '</div><div class="contact-field"><label for="message">Missatge <span class="req">*</span></label>'
            . '<textarea id="message" name="message" class="form-control" maxlength="4000" required></textarea></div>'
            . '<div class="contact-trap" aria-hidden="true"><label for="comprovaSpam">Deixa aquest camp buit</label>'
            . '<input id="comprovaSpam" type="text" name="comprovaSpam" value="" tabindex="-1" autocomplete="off"></div>'
            . '<input type="hidden" name="csrf_token" value="' . self::esc($csrf) . '">'
            . $privacy
            . '<div class="text-center"><button type="submit" class="contact-submit"' . $disabled
            . '>Envia</button></div></form></main>' . $footer;
    }

    private static function input(string $id, string $label, string $type, int $max): string
    {
        return '<div class="contact-field"><label for="' . $id . '">'
            . self::esc($label) . ' <span class="req">*</span></label>'
            . '<input id="' . $id . '" name="' . $id . '" type="' . $type
            . '" class="form-control" maxlength="' . $max
            . '" autocomplete="on" required></div>';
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
