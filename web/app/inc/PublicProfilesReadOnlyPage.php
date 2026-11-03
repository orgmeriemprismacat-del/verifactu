<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

/**
 * Defensive read-only candidate for /perfils-professionals.
 * Deliberately omits legacy AJAX, tracking, registration and payment.
 * Never enabled outside the exact WEB-DEV hostname and environment.
 */
final class PublicProfilesReadOnlyPage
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
        header('Content-Security-Policy: ' . PublicPrismaShell::csp() .
            '; frame-src https://www.youtube-nocookie.com');

        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== '/perfils-professionals' && $uri !== '/perfils-professionals/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_PROFILES_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_PROFILES_NOT_READY');
        }

        $stage = 'profiles';
        try {
            $rows = self::fetchReadOnly();
            $stage = 'cms';
            require_once PrismaWebLayout::path('inc/PublicProfilesOriginalLayout.php');
            [$cms, $faq, $history, $images] = PublicProfilesOriginalLayout::read($rows);
            $stage = 'html';
            $html = PublicProfilesOriginalLayout::compose($cms, $rows, $faq, $history, $images);
        } catch (Throwable $error) {
            // Never expose SQL, filesystem paths, or server details to visitors.
            $message = $error->getMessage();
            $reason = preg_match('/^WEB_[A-Z0-9_]{3,80}$/D', $message) === 1
                ? $message : 'UNCLASSIFIED';
            error_log('WEB_PROFILES_READ_FAILED stage=' . $stage .
                ' class=' . get_class($error) . ' code=' .
                (int) $error->getCode() . ' reason=' . $reason);
            // This page is DEV-only. A fixed phase code is safe to surface
            // and avoids endless generic-503 troubleshooting without server logs.
            $phase = ['profiles' => 'PROFILES', 'cms' => 'CMS', 'html' => 'HTML'];
            self::fail(503, 'WEB_PROFILES_UNAVAILABLE_' . ($phase[$stage] ?? 'UNKNOWN'));
        }
        if ($method === 'HEAD') return;
        try {
            echo PublicPrismaShell::decorate($html);
        } catch (Throwable $error) {
            error_log('WEB_PROFILES_SHELL_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PROFILES_SHELL_UNAVAILABLE');
        }
    }

    /**
     * Schema checked against web/database/bootstrap/web_dev_2026-10-10.sql.
     * Legacy source: ajax/mostrar_tots_perfils.php.
     * A public, active edition is additionally required to avoid showing
     * unpublished courses. Year-selection parity remains unverified.
     */
    private static function fetchReadOnly(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
        $start = (int) $now->format('Y');
        if ((int) $now->format('n') < 6) $start--;
        $current = $start . '/' . ($start + 1);
        $prior = ($start - 1) . '/' . $start;
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $stmt = null;
        try {
            // The page must work during the academic-year transition:
            // confirmed rows and explicit ID_PERFILS_PENDENT for the current
            // year are separate statuses. Prior-year approval is not copied.
            $sql = "
                SELECT DISTINCT p.curs_escolar AS school_year,
                       p.ID_PERFIL AS profile_id, pl.NOM AS profile_name,
                       pl.NHORES AS profile_hours, i.TITOL AS course_title,
                       a.URL AS course_url, 'ACREDITAT' AS profile_status
                  FROM perfils AS p
                  INNER JOIN perfils_list AS pl ON pl.ID = p.ID_PERFIL
                  INNER JOIN informacio AS i ON i.CODI_CURS = p.CODI
                  INNER JOIN amigable AS a ON a.ID = i.ID_AMIGABLE
                 WHERE p.CURS_ESCOLAR IN (?, ?)
                   AND i.ESTAT = 1 AND i.TIPUS_CURS = 'N'
                   AND EXISTS (
                      SELECT 1 FROM curs AS c
                       WHERE c.CURS = p.CODI
                         AND c.CURS_ESCOLAR = p.CURS_ESCOLAR
                         AND c.HORES = p.HORES
                         AND c.GTAF = p.CODI_GTAF
                         AND c.PUBLIC = 1 AND c.ESTAT = '1'
                   )
                UNION ALL
                SELECT DISTINCT c.CURS_ESCOLAR AS school_year,
                       pl.ID AS profile_id, pl.NOM AS profile_name,
                       pl.NHORES AS profile_hours, i.TITOL AS course_title,
                       a.URL AS course_url, 'PENDENT' AS profile_status
                  FROM informacio AS i
                  INNER JOIN curs AS c ON c.CURS = i.CODI_CURS
                  INNER JOIN amigable AS a ON a.ID = i.ID_AMIGABLE
                  INNER JOIN perfils_list AS pl
                     ON FIND_IN_SET(CAST(pl.ID AS CHAR),
                         REPLACE(COALESCE(i.ID_PERFILS_PENDENT, ''), '|', ',')) > 0
                 WHERE c.CURS_ESCOLAR = ?
                   AND c.PUBLIC = 1 AND c.ESTAT = '1'
                   AND i.ESTAT = 1 AND i.TIPUS_CURS = 'N'
                   AND NOT EXISTS (
                      SELECT 1 FROM perfils AS conf
                       WHERE conf.CODI = c.CURS
                         AND conf.HORES = c.HORES
                         AND conf.CURS_ESCOLAR = c.CURS_ESCOLAR
                         AND conf.CODI_GTAF = c.GTAF
                         AND conf.ID_PERFIL = pl.ID
                   )
                ORDER BY school_year DESC, profile_name, course_title, profile_status
                LIMIT 201
            ";
            $stmt = $db->prepare($sql);
            if (!$stmt) throw new RuntimeException('WEB_PROFILES_QUERY_NOT_PREPARED');
            $stmt->bind_param('sss', $current, $prior, $current);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 200) {
                throw new RuntimeException('WEB_PROFILES_ROWS_EXCESSIVE');
            }
            if ($stmt->num_rows === 0) {
                // Incomplete WEB-DEV migrations must not take down the CMS page.
                // No accreditation is invented from older school years.
                error_log('WEB_PROFILES_NO_MATCHING_PUBLIC_EDITIONS');
                return [];
            }
            $stmt->bind_result($schoolYear, $profileId, $profileName, $hours, $courseTitle, $url, $status);
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [
                    (string) $schoolYear, (int) $profileId,
                    (string) $profileName, (int) $hours,
                    (string) $courseTitle, (string) $url, (string) $status
                ];
            }
            return $rows;
        } catch (mysqli_sql_exception $error) {
            // Keep the original CMS readable while the WEB-DEV academic data
            // or joins are reconciled. Never present unverified accreditation.
            error_log('WEB_PROFILES_ACADEMIC_QUERY_FAILED code=' . (int) $error->getCode());
            return [];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    /** Pure renderer: no dynamic HTML or external URLs from database content. */
    public static function renderContent(array $rows): string
    {
        if (count($rows) < 1 || count($rows) > 200) {
            throw new RuntimeException('WEB_PROFILES_INVALID_ROWS');
        }
        $html = '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>Perfils professionals · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>Perfils professionals</h1>';
        $lastYear = null;
        $lastProfile = null;
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !in_array(count($row), [6, 7], true)
                || !is_string($row[0]) || !is_int($row[1])
                || !is_string($row[2]) || !is_int($row[3])
                || !is_string($row[4]) || !is_string($row[5])
                || (count($row) === 7 && !is_string($row[6]))) {
                throw new RuntimeException('WEB_PROFILES_INVALID_ROW');
            }
            [$year, $id, $name, $hours, $course, $url] = $row;
            $status = $row[6] ?? 'ACREDITAT';
            if (!preg_match('~^[0-9]{4}/[0-9]{4}$~D', $year)
                || $id < 1 || $hours < 0 || $hours > 5000
                || trim($name) === '' || strlen($name) > 180
                || trim($course) === '' || strlen($course) > 400
                || !preg_match('~^/cursos/[a-z0-9][a-z0-9/_-]{1,144}$~D', $url)
                || !in_array($status, ['ACREDITAT', 'PENDENT'], true)) {
                throw new RuntimeException('WEB_PROFILES_INVALID_ROW');
            }
            // A course can have accredited and pending editions in the same year.
            $key = $year . ':' . $id . ':' . $url . ':' . $status;
            if (isset($seen[$key])) {
                throw new RuntimeException('WEB_PROFILES_DUPLICATE_COURSE');
            }
            $seen[$key] = true;
            if ($lastYear !== $year) {
                if ($lastProfile !== null) $html .= '</ul></section>';
                if ($lastYear !== null) $html .= '</section>';
                $html .= '<section><h2>Curs escolar ' . self::esc($year) . '</h2>';
                $lastYear = $year;
                $lastProfile = null;
            }
            if ($lastProfile !== $id) {
                if ($lastProfile !== null) $html .= '</ul></section>';
                $html .= '<section><h3>' . self::esc($name) . '</h3>' .
                    '<p>Hores de formació permanent: ' . $hours . '</p><ul>';
                $lastProfile = $id;
            }
            $html .= '<li><a href="' . self::esc($url) . '">' .
                self::esc($course) . '</a>' .
                ($status === 'PENDENT' ? ' — <strong>Pendent d’acreditació</strong>' : '') .
                '</li>';
        }
        $html .= '</ul></section></section></main>' .
            '<footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
        return $html;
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
