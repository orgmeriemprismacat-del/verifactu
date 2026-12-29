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
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_PROFILES_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_PROFILES_NOT_READY');
        }

        $stage = 'profiles';
        try {
            $academic = self::fetchReadOnly();
            $rows = $academic['rows'];
            $stage = 'cms';
            require_once PrismaWebLayout::path('inc/PublicProfilesOriginalLayout.php');
            [$cms, $faq, $history, $images] = PublicProfilesOriginalLayout::read($rows);
            $stage = 'html';
            $html = PublicProfilesOriginalLayout::compose(
                $cms, $rows, $faq, $history, $images
            );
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
    /**
     * Confirmed profile accreditations are sourced from the authoritative
     * perfils records, exactly as in the original public list. Pending
     * accreditation is queried separately, so an optional migration error
     * cannot make confirmed rows disappear.
     *
     * @return array{rows: array, pending_available: bool}
     */
    private static function fetchReadOnly(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
        $start = (int) $now->format('Y');
        if ((int) $now->format('n') < 6) $start--;
        $current = $start . '/' . ($start + 1);
        $prior = ($start - 1) . '/' . $start;

        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        try {
            // Mandatory: failures in the confirmed source must remain errors.
            $approved = self::readApprovedProfiles($db, $current, $prior);
            $pending = [];
            $pendingAvailable = true;
            try {
                $pending = self::readPendingProfiles($db, $current);
            } catch (Throwable $error) {
                // Keep confirmed results visible when an optional migration
                // of pending-profile data is not yet operational.
                $pendingAvailable = false;
                error_log('WEB_PROFILES_PENDING_QUERY_FAILED class=' .
                    get_class($error) . ' code=' . (int) $error->getCode());
            }
        } finally {
            $db->desconectarBD();
        }
        $rows = array_merge($approved, $pending);
        if (count($rows) > 200) {
            throw new RuntimeException('WEB_PROFILES_ROWS_EXCESSIVE');
        }
        usort($rows, static function (array $a, array $b): int {
            return strcmp($b[0], $a[0]) ?: ($b[1] <=> $a[1])
                ?: strcmp($a[4], $b[4]) ?: strcmp($a[6], $b[6]);
        });
        if (!$rows) {
            error_log('WEB_PROFILES_ACADEMIC_EMPTY approved=' . count($approved) .
                ' pending=' . count($pending) .
                ' pending_available=' . ($pendingAvailable ? '1' : '0'));
        }
        return ['rows' => $rows, 'pending_available' => $pendingAvailable];
    }

    /**
     * Matches original/ajax/mostrar_tots_perfils.php. The academic-year
     * accreditation belongs to perfils; a currently open curs edition is
     * not an additional condition for this approved listing.
     */
    private static function readApprovedProfiles(
        ConnexioBBDDSTMT $db, string $current, string $prior
    ): array {
        $sql = "SELECT DISTINCT p.CURS_ESCOLAR, p.ID_PERFIL, pl.NOM, pl.NHORES, " .
            "i.TITOL, a.URL, 'ACREDITAT' AS profile_status " .
            "FROM perfils p " .
            "INNER JOIN perfils_list pl ON pl.ID=p.ID_PERFIL " .
            "INNER JOIN informacio i ON i.CODI_CURS=p.CODI " .
            "INNER JOIN amigable a ON a.ID=i.ID_AMIGABLE " .
            "WHERE p.CURS_ESCOLAR IN (?, ?) AND i.ESTAT=1 " .
            "AND i.TIPUS_CURS='N' " .
            "ORDER BY p.CURS_ESCOLAR DESC, p.ID_PERFIL DESC, i.TITOL LIMIT 201";
        $stmt = $db->prepare($sql);
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_APPROVED_PREPARE_FAILED');
        try {
            $stmt->bind_param('ss', $current, $prior);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 200) {
                throw new RuntimeException('WEB_PROFILES_APPROVED_ROWS_EXCESSIVE');
            }
            $stmt->bind_result($year, $id, $name, $hours, $title, $url, $status);
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [(string) $year, (int) $id, (string) $name,
                    (int) $hours, (string) $title, (string) $url, (string) $status];
            }
            return $rows;
        } finally {
            $stmt->close();
        }
    }

    /** Pending status requires a real same-year, published course edition. */
    private static function readPendingProfiles(ConnexioBBDDSTMT $db, string $current): array
    {
        // Read the source field as data rather than joining a pipe-separated
        // list with FIND_IN_SET/Cast and a correlated NOT EXISTS. The simple,
        // bounded queries are compatible with the WEB-DEV legacy schema.
        $sql = "SELECT DISTINCT c.CURS_ESCOLAR, c.CURS, c.HORES, c.GTAF, " .
            "i.TITOL, a.URL, i.ID_PERFILS_PENDENT " .
            "FROM informacio i " .
            "JOIN curs c ON c.CURS=i.CODI_CURS " .
            "JOIN amigable a ON a.ID=i.ID_AMIGABLE " .
            "WHERE c.CURS_ESCOLAR=? AND c.PUBLIC=1 " .
            "AND c.ESTAT NOT IN ('0','P') " .
            "AND i.ESTAT=1 AND i.TIPUS_CURS='N' " .
            "AND i.ID_PERFILS_PENDENT IS NOT NULL " .
            "AND i.ID_PERFILS_PENDENT<>'' LIMIT 3001";
        $stage = 'candidates';
        try {
            $stmt = $db->prepare($sql);
            if (!$stmt) throw new RuntimeException('WEB_PROFILES_PENDING_PREPARE_FAILED');
            try {
                $stmt->bind_param('s', $current);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows > 3000) {
                    throw new RuntimeException('WEB_PROFILES_PENDING_CANDIDATES_EXCESSIVE');
                }
                $stmt->bind_result($year, $code, $hours, $gtaf, $title, $url, $rawIds);
                $candidates = [];
                while ($stmt->fetch()) {
                    $candidates[] = [(string) $year, (string) $code,
                        (int) $hours, $gtaf === null ? null : (string) $gtaf,
                        (string) $title, (string) $url, (string) $rawIds];
                }
            } finally {
                $stmt->close();
            }

            if ($candidates === []) return [];

            // Dictionary and confirmations are read independently. An approval
            // is valid only for the SAME course, hours, school year and GTAF.
            $stage = 'dictionary';
            $stmt = $db->prepare(
                'SELECT ID, NOM, NHORES FROM perfils_list ORDER BY ID LIMIT 101'
            );
            if (!$stmt) throw new RuntimeException('WEB_PROFILES_PENDING_DICTIONARY_PREPARE_FAILED');
            try {
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows > 100) {
                    throw new RuntimeException('WEB_PROFILES_PENDING_DICTIONARY_EXCESSIVE');
                }
                $stmt->bind_result($id, $name, $requiredHours);
                $profiles = [];
                while ($stmt->fetch()) {
                    $profiles[] = [(int) $id, (string) $name, (int) $requiredHours];
                }
            } finally {
                $stmt->close();
            }

            $stage = 'confirmations';
            $stmt = $db->prepare(
                'SELECT CODI, HORES, CURS_ESCOLAR, CODI_GTAF, ID_PERFIL ' .
                'FROM perfils WHERE CURS_ESCOLAR=? LIMIT 5001'
            );
            if (!$stmt) throw new RuntimeException('WEB_PROFILES_PENDING_APPROVAL_PREPARE_FAILED');
            try {
                $stmt->bind_param('s', $current);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows > 5000) {
                    throw new RuntimeException('WEB_PROFILES_PENDING_APPROVALS_EXCESSIVE');
                }
                $stmt->bind_result($code, $hours, $year, $gtaf, $id);
                $confirmed = [];
                while ($stmt->fetch()) {
                    $confirmed[] = [(string) $code, (int) $hours, (string) $year,
                        $gtaf === null ? null : (string) $gtaf, (int) $id];
                }
            } finally {
                $stmt->close();
            }

            $stage = 'reconcile';
            return self::reconcilePendingProfiles($candidates, $profiles, $confirmed);
        } catch (Throwable $error) {
            $sqlState = $error instanceof mysqli_sql_exception
                ? ' sqlstate=' . $error->getSqlState() : '';
            // Do not log SQL statements, private data, or credentials.
            error_log('WEB_PROFILES_PENDING_READ_FAILED stage=' . $stage .
                ' class=' . get_class($error) . ' code=' . (int) $error->getCode() .
                $sqlState);
            throw $error;
        }
    }

    /**
     * Pure reconciliation for the same-edition accreditation rule.
     * $candidates: [schoolYear, courseCode, hours, gtaf|null, title, url, pendingIds]
     * $profiles: [id, name, requiredHours]
     * $confirmed: [courseCode, hours, schoolYear, gtaf|null, profileId]
     * @return array<int, array{string, int, string, int, string, string, string}>
     */
    public static function reconcilePendingProfiles(
        array $candidates, array $profiles, array $confirmed
    ): array {
        $dictionary = [];
        foreach ($profiles as [$id, $name, $requiredHours]) {
            $dictionary[(int) $id] = [(string) $name, (int) $requiredHours];
        }
        $approvedKeys = [];
        foreach ($confirmed as [$code, $hours, $year, $gtaf, $id]) {
            $approvedKeys[self::pendingEditionKey($code, $hours, $year, $gtaf, $id)] = true;
        }
        $rows = [];
        foreach ($candidates as [$year, $code, $hours, $gtaf, $title, $url, $rawIds]) {
            foreach (preg_split('/[|,]/', (string) $rawIds) as $rawId) {
                $rawId = trim($rawId);
                if ($rawId === '') continue;
                if (!preg_match('/^[1-9][0-9]{0,9}$/D', $rawId)) {
                    error_log('WEB_PROFILES_PENDING_INVALID_ID');
                    continue;
                }
                $id = (int) $rawId;
                if (!isset($dictionary[$id])) {
                    error_log('WEB_PROFILES_PENDING_UNKNOWN_ID id=' . $id);
                    continue;
                }
                if (isset($approvedKeys[self::pendingEditionKey($code, $hours, $year, $gtaf, $id)])) {
                    continue;
                }
                $key = (string) $year . "\x1f" . $id . "\x1f" . (string) $url;
                [$name, $requiredHours] = $dictionary[$id];
                $rows[$key] = [(string) $year, $id, $name, $requiredHours,
                    (string) $title, (string) $url, 'PENDENT'];
                if (count($rows) > 200) {
                    throw new RuntimeException('WEB_PROFILES_PENDING_ROWS_EXCESSIVE');
                }
            }
        }
        return array_values($rows);
    }

    private static function pendingEditionKey(
        string $code, int $hours, string $year, ?string $gtaf, int $id
    ): string {
        // NULL GTAF must not be treated as an empty/confirmed GTAF.
        return serialize([strtoupper(trim($code)), $hours, trim($year),
            $gtaf === null ? null : strtoupper(trim($gtaf)), $id]);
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
