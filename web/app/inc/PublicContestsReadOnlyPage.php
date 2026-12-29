<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * WEB-DEV read-only CMS staging for historical /sortejos.
 * Restores CMS page and archived FAQ, never asserts an active competition.
 * No participation form, redirects, tracking or social embeds.
 */
final class PublicContestsReadOnlyPage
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

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== '/sortejos' && $uri !== '/sortejos/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_CONTESTS_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_CONTESTS_NOT_READY');
        }

        try {
            [$title, $body, $faq] = self::fetchReadOnly();
            $html = self::renderContent($title, $body, $faq);
        } catch (Throwable $error) {
            error_log('WEB_CONTESTS_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CONTESTS_UNAVAILABLE');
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

    private static function fetchReadOnly(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        $faqStmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT p.TITOL, c.CONTINGUT FROM amigable a ' .
                'INNER JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1 ' .
                "INNER JOIN contingut c ON c.ID = p.ID_CONTINGUT WHERE a.URL = '/sortejos' LIMIT 2"
            );
            if (!$stmt) throw new RuntimeException('WEB_CONTESTS_CMS_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_CONTESTS_CMS_MISSING_OR_AMBIGUOUS');
            $stmt->bind_result($title, $body);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_CONTESTS_CMS_FETCH_FAILED');
            $title = (string) $title;
            $body = (string) $body;
            $stmt->close();
            $stmt = null;

            $faqStmt = $db->prepare(
                "SELECT PREGUNTA, RESPOSTA FROM faq WHERE TIPUS = 6 " .
                "AND APARTAT IS NULL AND CURS = 'TOTS' ORDER BY ORDRE DESC, ID DESC LIMIT 51"
            );
            if (!$faqStmt) throw new RuntimeException('WEB_CONTESTS_FAQ_NOT_PREPARED');
            $faqStmt->execute();
            $faqStmt->store_result();
            if ($faqStmt->num_rows > 50) throw new RuntimeException('WEB_CONTESTS_FAQ_EXCESSIVE');
            $faqStmt->bind_result($question, $answer);
            $faq = [];
            while ($faqStmt->fetch()) {
                $faq[] = [(string) $question, (string) $answer];
            }
            return [$title, $body, $faq];
        } finally {
            if ($stmt !== null) $stmt->close();
            if ($faqStmt !== null) $faqStmt->close();
            $db->desconectarBD();
        }
    }

    public static function renderContent(string $title, string $body, array $faq): string
    {
        if (trim($title) === '' || strlen($title) > 200 || trim($body) === ''
            || count($faq) > 50) {
            throw new RuntimeException('WEB_CONTESTS_INVALID_CONTENT');
        }
        require_once PrismaWebLayout::path('inc/PublicGenericContentPage.php');
        $safeBody = PublicGenericContentPage::sanitize($body);
        if (trim(strip_tags($safeBody)) === '') {
            throw new RuntimeException('WEB_CONTESTS_EMPTY_SANITIZED_CONTENT');
        }
        $archive = '';
        foreach ($faq as $row) {
            if (!is_array($row) || count($row) !== 2
                || !is_string($row[0]) || !is_string($row[1])
                || trim($row[0]) === '' || trim($row[1]) === '') {
                throw new RuntimeException('WEB_CONTESTS_INVALID_FAQ_ROW');
            }
            $answer = PublicGenericContentPage::sanitize($row[1]);
            if (trim(strip_tags($answer)) === '') {
                throw new RuntimeException('WEB_CONTESTS_INVALID_FAQ_ROW');
            }
            $archive .= '<details><summary>' . self::esc($row[0]) .
                '</summary>' . $answer . '</details>';
        }
        $archiveHtml = $archive === '' ? '' :
            '<section><h2>Sortejos anteriors</h2>' . $archive . '</section>';
        $safeTitle = self::esc($title);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $safeTitle . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $safeTitle . '</h1>' .
            '<div>' . $safeBody . '</div>' . $archiveHtml . '</main>' .
            '<footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fail(int $status, string $reason): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $reason;
        exit;
    }
}
