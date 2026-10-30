<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * WEB-DEV only: historical /contacte read-only replacement candidate.
 * No legacy tracking, forms, maps, cross-origin requests, email dispatch or writes.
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
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== '/contacte' && $uri !== '/contacte/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        // Separate gate from generic CMS pages: never turn contact on incidentally.
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_CONTACT_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_CONTACT_NOT_READY');
        }
        try {
            $record = self::fetchReadOnly();
            $html = self::renderContent($record);
        } catch (Throwable $error) {
            error_log('WEB_CONTACT_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CONTACT_UNAVAILABLE');
        }
        if ($method !== 'HEAD') echo $html;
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
                'ADRECA'=>(string)$address, 'CP'=>(string)$postal,
                'POBLE'=>(string)$town, 'FIX'=>(string)$fixed,
                'MBL'=>(string)$mobile, 'EMAIL'=>(string)$email,
                'HORARI'=>(string)$hours, 'HESTIU'=>(string)$summer
            ];
        } finally {
            if (isset($stmt)) $db->closeStmt();
            $db->desconectarBD();
        }
    }

    /** Pure renderer, tested without external data or DB. */
    public static function renderContent(array $row): string
    {
        foreach (['ADRECA','CP','POBLE','FIX','MBL','EMAIL','HORARI','HESTIU'] as $field) {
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
        $phones = '';
        foreach (['FIX'=>'Telèfon', 'MBL'=>'Mòbil'] as $key=>$label) {
            $phone = trim($row[$key]);
            if ($phone === '') continue;
            if (!preg_match('/^\\+?[0-9 () .-]{6,30}$/D', $phone)) {
                throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
            }
            $phones .= '<p>' . self::escape($label) . ': ' . self::escape($phone) . '</p>';
        }
        if ($phones === '') throw new RuntimeException('WEB_CONTACT_INVALID_ROW');
        $summer = trim($row['HESTIU']);
        $summerHtml = $summer === '' ? '' : '<p>Horari d’estiu: ' . nl2br(self::escape($summer), false) . '</p>';
        return '<!doctype html><html lang="ca"><head><meta charset="UTF-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>Contacte · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body class="index"><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container" id="contacte"><h1>Contacte</h1><address>' .
            '<p>' . self::escape($address) . ', ' . self::escape($postal) .
            ' ' . self::escape($town) . '</p>' . $phones .
            '<p>Correu: <a href="mailto:' . self::escape($email) . '">' .
            self::escape($email) . '</a></p></address>' .
            '<section><h2>Horari</h2><p>' . nl2br(self::escape($hours), false) .
            '</p>' . $summerHtml . '</section></main>' .
            '<footer><a href="/politica-privacitat">Privacitat</a></footer></body></html>';
    }

    private static function escape(string $value): string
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
