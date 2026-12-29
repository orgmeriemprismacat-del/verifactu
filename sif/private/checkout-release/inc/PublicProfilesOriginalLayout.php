<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';

/**
 * WEB-DEV-only, read-only restoration of the CMS slots on /perfils-professionals.
 * The source HTML remains in pagina/contingut; no duplicate copy of editorial text.
 */
final class PublicProfilesOriginalLayout
{
    public static function read(array $rows): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        try {
            // The CMS is authoritative: without it we cannot reproduce the
            // original page. Supplemental sections are independent and must
            // never turn a readable CMS into HTTP 503 if migration is partial.
            try {
                $cms = self::readCms($db);
            } catch (Throwable $error) {
                self::logReadFailure('cms', $error);
                throw $error;
            }
            $cms['year_deadline'] = self::readOptional(
                'deadline', static fn(): string => self::readPreviousYearDeadline($db), ''
            );
            $faq = self::readOptional(
                'faq', static fn(): array => self::readFaq($db), []
            );
            $past = self::readOptional(
                'history', static fn(): array => self::readPreviousCourses($db), []
            );
            $cards = self::readOptional(
                'cards', static fn(): array => self::readCourseCards($db, $rows),
                ['__profile_short_names' => []]
            );
            return [$cms, $faq, $past, $cards];
        } finally {
            $db->desconectarBD();
        }
    }

    /** Log only section, exception class, and error number (no SQL or PII). */
    private static function logReadFailure(string $section, Throwable $error): void
    {
        error_log('WEB_PROFILES_READ_STAGE_FAILED section=' . $section .
            ' class=' . get_class($error) . ' code=' . (int) $error->getCode());
    }

    private static function readOptional(string $section, callable $reader, mixed $fallback): mixed
    {
        try {
            return $reader();
        } catch (Throwable $error) {
            self::logReadFailure($section, $error);
            return $fallback;
        }
    }

    private static function readCms(ConnexioBBDDSTMT $db): array
    {
        $url = '/perfils-professionals';
        $stmt = $db->prepare('SELECT c.CONTINGUT, p.MODIFICAT, a.TITLE, a.NAME ' .
            'FROM amigable a JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1 ' .
            'JOIN contingut c ON c.ID = p.ID_CONTINGUT ' .
            'WHERE a.URL = ? ORDER BY p.MODIFICAT DESC, p.ID DESC LIMIT 2');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_CMS_PREPARE_FAILED');
        try {
            $stmt->bind_param('s', $url);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 0) {
                // The migrated CMS record is missing: show only a clearly
                // incomplete WEB-DEV shell and real available academic sections.
                error_log('WEB_PROFILES_CMS_MISSING');
                return self::missingCms();
            }
            if ($stmt->num_rows > 1) {
                error_log('WEB_PROFILES_CMS_DUPLICATE_ACTIVE');
            }
            $stmt->bind_result($content, $modified, $title, $name);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_PROFILES_CMS_READ_FAILED');
            if (trim((string) $content) === '') {
                error_log('WEB_PROFILES_CMS_EMPTY');
                return self::missingCms();
            }
            return ['content' => (string) $content, 'modified' => (string) $modified,
                'title' => (string) $title, 'name' => (string) $name];
        } finally {
            $db->closeStmt();
        }
    }

    /** Never present this fallback as recovered editorial content. */
    private static function missingCms(): array
    {
        return [
            'content' => '<div class="container py-3 mb-4">' .
                '<h1>Perfils professionals</h1>' .
                '<p role="status">El contingut informatiu original encara no està disponible en aquest entorn de proves.</p>' .
                '<div id="perfils"></div><div id="accord"></div>' .
                '<div id="cursos-perfil-anteriors"></div><p id="modificacio"></p></div>',
            'modified' => '', 'title' => 'Perfils professionals',
            'name' => 'Perfils professionals',
        ];
    }

    /**
     * Original transition policy: after August show the previous academic year
     * only until the active DATAF_MAX_PERFILS_ANY_ANTERIOR deadline.
     */
    private static function readPreviousYearDeadline(ConnexioBBDDSTMT $db): string
    {
        $stmt = $db->prepare(
            'SELECT VALOR FROM params WHERE TIPUS=? ' .
            'AND DATAI<=NOW() AND (DATAF IS NULL OR DATAF>=NOW()) ' .
            'ORDER BY DATAI DESC LIMIT 1'
        );
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_DEADLINE_PREPARE_FAILED');
        try {
            $name = 'DATAF_MAX_PERFILS_ANY_ANTERIOR';
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $stmt->bind_result($value);
            return $stmt->fetch() ? (string) $value : '';
        } finally {
            $db->closeStmt();
        }
    }

    /**
     * Preserve the visible school-year transition of mostrar_tots_perfils.php.
     * Explicit current-year pending rows count as current; old approvals do not
     * become current-year accreditation.
     */
    public static function visibleYears(
        array $rows, string $deadline,
        ?DateTimeImmutable $today = null
    ): array {
        $today ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
        $year = (int) $today->format('Y');
        $month = (int) $today->format('n');
        $current = ($month < 6 ? $year - 1 : $year) . '/' .
            ($month < 6 ? $year : $year + 1);
        $previous = ($month < 6 ? $year - 2 : $year - 1) . '/' .
            ($month < 6 ? $year - 1 : $year);

        $hasCurrent = false;
        foreach ($rows as $row) {
            if (is_array($row) && isset($row[0]) && $row[0] === $current) {
                $hasCurrent = true;
                break;
            }
        }
        $showPrevious = !$hasCurrent;
        if ($month >= 6 && $month <= 8) $showPrevious = true;
        if ($month > 8 && $deadline !== '') {
            try {
                $expiry = new DateTimeImmutable($deadline, new DateTimeZone('Europe/Madrid'));
                if ($expiry >= $today) $showPrevious = true;
            } catch (Throwable $error) {
                // Invalid legacy parameter never extends old-year accreditation.
            }
        }
        $years = $hasCurrent ? [$current] : [];
        if ($showPrevious) $years[] = $previous;
        return array_values(array_filter($rows, static function ($row) use ($years): bool {
            return is_array($row) && isset($row[0]) && in_array($row[0], $years, true);
        }));
    }

    private static function readFaq(ConnexioBBDDSTMT $db): array
    {
        $stmt = $db->prepare("SELECT ID, PREGUNTA, RESPOSTA FROM faq WHERE TIPUS = 3 " .
            "AND (APARTAT IS NULL OR APARTAT = 0) AND CURS = 'TOTS' " .
            'ORDER BY ORDRE, ID LIMIT 101');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_FAQ_PREPARE_FAILED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 100) throw new RuntimeException('WEB_PROFILES_FAQ_EXCESSIVE');
            $stmt->bind_result($id, $question, $answer);
            $rows = [];
            while ($stmt->fetch()) $rows[] = [(int) $id, (string) $question, (string) $answer];
            return $rows;
        } finally {
            $db->closeStmt();
        }
    }

    private static function readPreviousCourses(ConnexioBBDDSTMT $db): array
    {
        // Do not infer current approvals from history or ID_PERFILS_PENDENT.
        $stmt = $db->prepare('SELECT p.ID_PERFIL, pl.NOM, pl.NHORES, c.NOM_CURS, a.URL, ' .
            'p.HORES, COUNT(DISTINCT c.ID_CURS) ' .
            'FROM perfils p JOIN perfils_list pl ON pl.ID = p.ID_PERFIL ' .
            'JOIN curs c ON c.CURS = p.CODI AND c.CURS_ESCOLAR = p.CURS_ESCOLAR ' .
            'AND c.HORES = p.HORES AND c.GTAF = p.CODI_GTAF ' .
            'JOIN informacio i ON i.CODI_CURS = p.CODI AND i.ESTAT = 1 ' .
            'JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
            "WHERE c.PUBLIC = 1 AND c.ESTAT NOT IN ('0','P') " .
            'GROUP BY p.ID_PERFIL, pl.NOM, pl.NHORES, i.CODI_CURS, c.NOM_CURS, a.URL, p.HORES ' .
            'ORDER BY p.ID_PERFIL DESC, c.NOM_CURS LIMIT 501');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_HISTORY_PREPARE_FAILED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 500) throw new RuntimeException('WEB_PROFILES_HISTORY_EXCESSIVE');
            $stmt->bind_result($id, $name, $requiredHours, $title, $url, $hours, $editions);
            $rows = [];
            while ($stmt->fetch()) $rows[] = [(int) $id, (string) $name, (int) $requiredHours,
                (string) $title, (string) $url, (int) $hours, (int) $editions];
        } finally {
            $db->closeStmt();
        }
        // Profile 7 has a second historical source in the original page.
        // Missing optional migration of gtafs_subv must not hide the base history.
        $rows = array_merge($rows, self::readSubsidizedHistory($db));
        usort($rows, static function (array $a, array $b): int {
            return ($b[0] <=> $a[0]) ?: strcmp($a[3], $b[3]);
        });
        return $rows;
    }

    private static function readSubsidizedHistory(ConnexioBBDDSTMT $db): array
    {
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT pl.NOM, pl.NHORES, c.NOM_CURS, a.URL, c.HORES, ' .
                'COUNT(DISTINCT c.ID_CURS) FROM gtafs_subv g ' .
                'JOIN curs c ON c.ANY=g.ANY AND c.MES=g.MES AND c.CURS=g.CURS ' .
                'JOIN informacio i ON i.CODI_CURS=c.CURS AND i.ESTAT=1 ' .
                'JOIN amigable a ON a.ID=i.ID_AMIGABLE ' .
                'JOIN perfils_list pl ON pl.ID=7 ' .
                "WHERE c.PUBLIC=1 AND c.ESTAT NOT IN ('0','P') " .
                'GROUP BY pl.NOM, pl.NHORES, c.CURS, c.NOM_CURS, a.URL, c.HORES ' .
                'ORDER BY c.NOM_CURS LIMIT 101'
            );
            if (!$stmt) return [];
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 100) throw new RuntimeException('WEB_PROFILES_SUBV_HISTORY_EXCESSIVE');
            $stmt->bind_result($name, $required, $title, $url, $hours, $editions);
            $rows = [];
            while ($stmt->fetch()) {
                if (!self::courseUrl((string) $url)) continue;
                $rows[] = [7, (string) $name, (int) $required, (string) $title,
                    (string) $url, (int) $hours, (int) $editions];
            }
            return $rows;
        } catch (Throwable $error) {
            error_log('WEB_PROFILES_SUBV_HISTORY_UNAVAILABLE: ' . get_class($error));
            return [];
        } finally {
            if ($stmt !== null) $db->closeStmt();
        }
    }

    /**
     * Read the real edition metadata required by the original CursActual card.
     * The page's accredited/pending rows remain the authority for eligibility:
     * this lookup must never promote an older profile into a new year.
     */
    private static function readCourseCards(ConnexioBBDDSTMT $db, array $rows): array
    {
        $urls = [];
        $years = [];
        foreach ($rows as $row) {
            if (!isset($row[0], $row[5]) || !is_string($row[0]) ||
                !is_string($row[5]) || !self::courseUrl($row[5]) ||
                !preg_match('~^20[0-9]{2}/20[0-9]{2}$~D', $row[0])) {
                throw new RuntimeException('WEB_PROFILES_CARD_SOURCE_INVALID');
            }
            $urls[$row[5]] = true;
            $years[$row[0]] = true;
        }
        if (!$urls || count($urls) > 200 || !$years || count($years) > 2) {
            throw new RuntimeException('WEB_PROFILES_CARD_SOURCE_EXCESSIVE');
        }
        $values = array_merge(array_keys($years), array_keys($urls));
        $yearHolders = implode(',', array_fill(0, count($years), '?'));
        $urlHolders = implode(',', array_fill(0, count($urls), '?'));
        $stmt = $db->prepare(
            'SELECT a.URL, c.CURS_ESCOLAR, i.CODI_CURS, c.HORES, c.CDD, ' .
            "COALESCE(m.URL,''), COALESCE(m.ALT,''), " .
            "COALESCE((SELECT f.ID_NIVELL FROM filtres f " .
            "WHERE f.ID_INFO=i.ID AND f.TIPUS=1 ORDER BY f.ID DESC LIMIT 1), '') " .
            'FROM informacio i ' .
            'JOIN amigable a ON a.ID=i.ID_AMIGABLE ' .
            'JOIN curs c ON c.CURS=i.CODI_CURS ' .
            'LEFT JOIN imatges m ON m.ID=i.ID_IMG_PERFIL ' .
            "WHERE i.ESTAT=1 AND i.TIPUS_CURS='N' " .
            "AND c.PUBLIC=1 AND c.ESTAT='1' " .
            'AND c.CURS_ESCOLAR IN (' . $yearHolders . ') ' .
            'AND a.URL IN (' . $urlHolders . ') ' .
            'ORDER BY a.URL, c.CURS_ESCOLAR, c.ANY, c.MES, c.ID_CURS LIMIT 3001'
        );
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_CARDS_PREPARE_FAILED');
        try {
            $stmt->bind_param(str_repeat('s', count($values)), ...$values);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 3000) throw new RuntimeException('WEB_PROFILES_CARDS_EXCESSIVE');
            $stmt->bind_result($url, $schoolYear, $code, $hours, $cdd, $image, $alt, $levelIds);
            $cards = [];
            while ($stmt->fetch()) {
                $key = (string) $schoolYear . '|' . (string) $url;
                if (isset($cards[$key])) continue; // earliest published active edition
                $cards[$key] = [
                    'code' => (string) $code,
                    'hours' => is_numeric($hours) ? (int) $hours : null,
                    'cdd' => (int) $cdd > 0,
                    'image' => self::imagePath((string) $image),
                    'alt' => (string) $alt,
                    'level_ids' => (string) $levelIds,
                    'levels' => [],
                ];
            }
        } finally {
            $db->closeStmt();
        }

        $levels = self::readLevelDictionary($db);
        foreach ($cards as &$card) {
            $pairs = [];
            foreach (explode('|', $card['level_ids']) as $id) {
                $id = trim($id);
                if (ctype_digit($id) && isset($levels[(int) $id])) {
                    [$order, $label] = $levels[(int) $id];
                    $pairs[$order . ':' . (int) $id] = $label;
                }
            }
            uksort($pairs, static function (string $a, string $b): int {
                return (int) explode(':', $a)[0] <=> (int) explode(':', $b)[0];
            });
            $card['levels'] = array_values($pairs);
            unset($card['level_ids']);
        }
        unset($card);
        $cards['__profile_short_names'] = self::readShortProfileNames($db);
        return $cards;
    }

    private static function readLevelDictionary(ConnexioBBDDSTMT $db): array
    {
        $stmt = $db->prepare('SELECT ID, NOM, ORDRE FROM nivells ORDER BY ORDRE, ID LIMIT 101');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_LEVELS_PREPARE_FAILED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 100) throw new RuntimeException('WEB_PROFILES_LEVELS_EXCESSIVE');
            $stmt->bind_result($id, $name, $order);
            $levels = [];
            while ($stmt->fetch()) $levels[(int) $id] = [(int) $order, (string) $name];
            return $levels;
        } finally {
            $db->closeStmt();
        }
    }

    private static function readShortProfileNames(ConnexioBBDDSTMT $db): array
    {
        $stmt = $db->prepare('SELECT ID, NCURT FROM perfils_list ORDER BY ID LIMIT 101');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_SHORT_NAMES_PREPARE_FAILED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 100) throw new RuntimeException('WEB_PROFILES_SHORT_NAMES_EXCESSIVE');
            $stmt->bind_result($id, $short);
            $names = [];
            while ($stmt->fetch()) $names[(int) $id] = (string) $short;
            return $names;
        } finally {
            $db->closeStmt();
        }
    }

    /**
     * Reuse the reviewed CMS sanitizer that preserves original editorial
     * links, safe spacing, images and CSS classes. A legacy branch checkout
     * can still render through the narrower generic sanitizer.
     */
    /** Preserve original editorial layout using the shared reviewed WEB sanitizer. */
    private static function sanitizeCms(string $content): string
    {
        require_once PrismaWebLayout::path('inc/PublicCddCmsLayout.php');
        return PublicCddCmsLayout::sanitize($content);
    }

    public static function compose(
        array $cms, array $rows, array $faq, array $past,
        array $images, bool $pendingUnavailable = false
    ): string
    {
        if (!isset($cms['content']) || !is_string($cms['content'])) {
            throw new RuntimeException('WEB_PROFILES_CMS_INVALID');
        }
        $html = self::sanitizeCms($cms['content']);
        $rows = self::visibleYears($rows, (string) ($cms['year_deadline'] ?? ''));
        try {
            $profiles = self::renderProfiles($rows, $images);
        } catch (Throwable $error) {
            self::logReadFailure('render_profiles', $error);
            $profiles = '<div class="container py-3 mb-4">' .
                '<p role="status">No es pot verificar el llistat de cursos en aquest entorn de proves.</p></div>';
        }
        try {
            $faqs = self::renderFaq($faq);
        } catch (Throwable $error) {
            self::logReadFailure('render_faq', $error);
            $faqs = '';
        }
        try {
            $history = self::renderHistory($past, $images['__profile_short_names'] ?? []);
        } catch (Throwable $error) {
            self::logReadFailure('render_history', $error);
            $history = '';
        }
        $date = self::modifiedDate((string) ($cms['modified'] ?? ''));
        $slots = ['perfils' => $profiles, 'accord' => $faqs,
            'cursos-perfil-anteriors' => $history, 'modificacio' => $date];
        $dom = new DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        try {
            if (!$dom->loadHTML('<?xml encoding="UTF-8"?><div id="profiles-cms-root">' . $html . '</div>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('WEB_PROFILES_CMS_INVALID_HTML');
            }
            $xpath = new DOMXPath($dom);
            $root = $xpath->query('//*[@id="profiles-cms-root"]')->item(0);
            if (!$root instanceof DOMElement) throw new RuntimeException('WEB_PROFILES_CMS_ROOT_MISSING');
            foreach ($slots as $id => $fragment) {
                $target = $xpath->query('//*[@id="' . $id . '"]')->item(0);
                if (!$target instanceof DOMElement) {
                    if ($id !== 'perfils') continue;
                    // An incomplete migrated CMS may omit the original target.
                    // Append the authentic card renderer, not fabricated courses.
                    error_log('WEB_PROFILES_CMS_COURSE_SLOT_MISSING');
                    $target = $dom->createElement('section');
                    $target->setAttribute('id', 'perfils');
                    $root->appendChild($target);
                }
                while ($target->firstChild) $target->removeChild($target->firstChild);
                if ($fragment === '') continue;
                $doc = new DOMDocument('1.0', 'UTF-8');
                $doc->loadHTML('<?xml encoding="UTF-8"?><div id="profiles-fragment">' . $fragment . '</div>',
                    LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $source = (new DOMXPath($doc))->query('//*[@id="profiles-fragment"]')->item(0);
                if (!$source instanceof DOMElement) throw new RuntimeException('WEB_PROFILES_FRAGMENT_INVALID');
                foreach (iterator_to_array($source->childNodes) as $node) {
                    $target->appendChild($dom->importNode($node, true));
                }
            }
            $content = '';
            foreach ($root->childNodes as $child) $content .= $dom->saveHTML($child);
            if ($pendingUnavailable) {
                $content = '<p role="status" class="container py-2">' .
                    'Les acreditacions pendents no s’han pogut verificar. ' .
                    'Només es mostren els perfils confirmats disponibles.</p>' . $content;
            }
            return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
                '<meta name="viewport" content="width=device-width, initial-scale=1">' .
                '<meta name="robots" content="noindex,nofollow,noarchive">' .
                '<title>' . self::esc(trim((string) (($cms['title'] ?? '') ?: ($cms['name'] ?? 'Perfils professionals')))) . ' · PrisMa</title>' .
                '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/perfils.min.css?ver=7.1">' .
                '<link rel="stylesheet" href="/css1619773569/prisma-resum.css?ver=1">' .
                '<script defer src="/js1619773569/prisma-resum.js?ver=4"></script>' .
                '<script defer src="/js1619773569/prisma-perfils.js?ver=2"></script>' .
                '</head><body class="index"><header><nav>PrisMa</nav></header>' .
                '<main id="contingut_perfils" class="prisma-container">' . $content . '</main>' .
                '<footer class="prisma-footer"><a href="/avis-legal">Avís legal</a></footer></body></html>';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
    }

    /** Match original/web/CursActual.php::mostrarCursPerfil() card DOM. */
    public static function renderProfiles(array $rows, array $cards = []): string
    {
        $grouped = [];
        $courseProfiles = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !in_array(count($row), [6, 7], true)) {
                throw new RuntimeException('WEB_PROFILES_ROW_INVALID');
            }
            [$year, $id, $name, $requiredHours, $title, $url] = $row;
            $status = $row[6] ?? 'ACREDITAT';
            if (!is_string($year) || !preg_match('~^20[0-9]{2}/20[0-9]{2}$~D', $year)
                || !is_int($id) || $id < 1 || !is_string($name) || trim($name) === ''
                || !is_int($requiredHours) || $requiredHours < 0 || $requiredHours > 5000
                || !is_string($title) || trim($title) === '' || !self::courseUrl($url)
                || !in_array($status, ['ACREDITAT','PENDENT'], true)) {
                throw new RuntimeException('WEB_PROFILES_ROW_INVALID');
            }
            // The same course may have approved and pending editions in a year.
            // Show one card, not two misleading duplicates.
            $key = $year . '|' . $id . '|' . $url;
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'year' => $year, 'id' => $id, 'name' => $name,
                    'required' => $requiredHours, 'title' => $title, 'url' => $url,
                    'approved' => false, 'pending' => false,
                ];
            }
            $grouped[$key][$status === 'PENDENT' ? 'pending' : 'approved'] = true;
            $courseProfiles[$year . '|' . $url][$id][$status] = true;
        }
        $grouped = array_values($grouped);
        usort($grouped, static function (array $a, array $b): int {
            return strcmp($b['year'], $a['year'])
                ?: ($b['id'] <=> $a['id'])
                ?: strcmp($a['title'], $b['title']);
        });
        $shortNames = $cards['__profile_short_names'] ?? [];
        $html = '<div class="container py-3 mb-4">';
        $lastYear = null;
        $lastProfile = null;
        foreach ($grouped as $row) {
            $year = $row['year'];
            $id = $row['id'];
            $url = $row['url'];
            $title = $row['title'];
            if ($year !== $lastYear) {
                if ($lastYear !== null) $html .= '</section>';
                $html .= '<section class="perfil-curs-escolar"><h2>Cursos de l&#39;any escolar ' .
                    self::esc($year) . ' que compten per acreditar perfil</h2>';
                $lastYear = $year;
                $lastProfile = null;
            }
            if ($id !== $lastProfile) {
                $short = (string) ($shortNames[$id] ?? $row['name']);
                $cssName = self::profileClass($short);
                $html .= '<h3 class="titol-perfil font-weight-normal mt-2">' .
                    '<div class="cnt-icona-titol"><i class="fas fa-square titol float-left" aria-hidden="true"></i></div>' .
                    '<strong' . ($cssName !== '' ? ' class="' . self::esc($cssName) . '"' : '') .
                    '>' . self::esc($row['name']) . '</strong> (cal acreditar ' .
                    $row['required'] . ' hores de formació permanent' .
                    ($id === 7 ? ' i experiència' : '') . ')</h3>';
                $lastProfile = $id;
            }

            $card = $cards[$year . '|' . $url] ?? [];
            // Historical fixture support: optional image map from the first candidate.
            if (isset($cards[$url]) && is_array($cards[$url]) &&
                isset($cards[$url][0], $cards[$url][1]) && !isset($card['image'])) {
                $card['image'] = $cards[$url][0];
                $card['alt'] = $cards[$url][1];
            }
            $code = (string) ($card['code'] ?? '');
            $validCode = preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $code) === 1;
            $img = self::imagePath((string) ($card['image'] ?? ''));
            $alt = (string) ($card['alt'] ?? '');
            $hours = $card['hours'] ?? null;
            $hours = is_numeric($hours) && (int) $hours > 0 && (int) $hours < 1000
                ? (int) $hours : null;
            $levels = $card['levels'] ?? [];
            if (!is_array($levels)) $levels = [];
            $approval = $row['approved'] && $row['pending']
                ? 'Acreditat i pendent segons l’edició'
                : ($row['pending'] ? 'Pendent d’acreditació' : '');
            $detailUrl = '/perfils-professionals/' . basename($url);
            $allNames = [];
            foreach ($courseProfiles[$year . '|' . $url] ?? [] as $profileId => $statuses) {
                $short = (string) ($shortNames[$profileId] ?? '');
                if ($short === '') {
                    foreach ($grouped as $candidate) {
                        if ($candidate['year'] === $year && $candidate['url'] === $url
                            && $candidate['id'] === $profileId) {
                            $short = $candidate['name'];
                            break;
                        }
                    }
                }
                if ($short !== '') {
                    $allNames[] = '<span class="espai">' . self::esc($short) .
                        (isset($statuses['PENDENT']) && !isset($statuses['ACREDITAT'])
                        ? ' (pendent)' : '') . '</span>';
                }
            }
            $html .= '<div class="curs-perfil-container d-flex flex-column flex-md-row border-radius-2 mb-4">' .
                '<div class="col-12 col-md-8 curs-perfil pt-2 pr-2 pb-1 pl-3">' .
                '<div class="mb-2 mt-1">' .
                (!empty($card['cdd']) ? '<div class="nou cdd text-white float-left">CDD</div>' : '') .
                '<a role="link" target="_self" class="color-text" href="' . self::esc($url) .
                '" title="Informació del curs de PrisMa «' . self::esc($title) . '»">' .
                '<h4 class="font-weight-bold my-0">' . self::esc($title) . '</h4></a></div>' .
                '<div class="event-schedule d-flex flex-wrap mb-2">';
            if ($hours !== null) {
                $html .= '<div class="element mr-3"><i class="far fa-clock mr-2" aria-hidden="true"></i>' .
                    '<span>' . $hours . ' h</span></div>';
            }
            if ($levels) {
                $safeLevels = [];
                foreach ($levels as $level) {
                    if (is_string($level) && trim($level) !== '') {
                        $safeLevels[] = '<span class="espai">' . self::esc($level) . '</span>';
                    }
                }
                if ($safeLevels) {
                    $html .= '<div class="element mr-3"><i class="fas fa-signal font-size-small mr-2" ' .
                        'aria-hidden="true"></i>' . implode(' | ', $safeLevels) . '</div>';
                }
            }
            if ($allNames) {
                $html .= '<div class="element mr-3"><i class="fas fa-tag mr-2" aria-hidden="true"></i>' .
                    implode(' | ', $allNames) . '</div>';
            }
            if ($approval !== '') {
                $html .= '<span class="element mr-3 perfil-pendent-status">' .
                    self::esc($approval) . '</span>';
            }
            $html .= '<a class="consulta-edicions font-weight-normal" href="' .
                self::esc($detailUrl) . '" title="Totes les edicions del curs «' .
                self::esc($title) . '»">Consulta les edicions</a>' .
                '</div></div><div class="col-12 col-md-4 prisma-perfil-overlay position-relative p-0">';
            if ($img !== null) {
                $html .= '<a class="prisma-perfil-cover-link d-block w-100 h-100" href="' . self::esc($url) . '"' .
                    ($validCode ? ' data-codi="' . self::esc($code) . '"' : '') .
                    ' aria-label="Informació del curs «' . self::esc($title) . '»">' .
                    '<img role="img" src="' . self::esc($img) . '" alt="' . self::esc($alt) .
                    '" class="h-100 w-100" loading="lazy" decoding="async"></a>';
            }
            if ($validCode) {
                $html .= '<div class="prisma-perfil-middle position-absolute">' .
                    '<button type="button" class="prisma-perfil-tastet-trigger negreta500 border-radius-2"' .
                    ' data-codi="' . self::esc($code) . '" title="Tastet del curs ' .
                    self::esc($title) . '" aria-label="Mostra tastet ' . self::esc($title) .
                    '">Mostra&#39;n un tastet</button></div>';
            }
            $html .= '</div></div>';
        }
        if ($lastYear !== null) $html .= '</section>';
        else $html .= '<p role="status">No consten cursos amb perfils registrats per als anys escolars consultats a WEB-DEV.</p>';
        return $html . '</div>';
    }

    private static function profileClass(string $short): string
    {
        $ascii = function_exists('iconv')
            ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $short) : $short;
        if (!is_string($ascii)) return '';
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($ascii)), '_');
    }

    public static function renderFaq(array $rows): string
    {
        $html = '<div class="panel-group" id="accordion" role="tablist" aria-multiselectable="true">';
        $seen = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row) || count($row) !== 3 || !is_int($row[0]) || $row[0] < 1
                || !is_string($row[1]) || !is_string($row[2]) || trim($row[1]) === ''
                || isset($seen[$row[0]])) {
                throw new RuntimeException('WEB_PROFILES_FAQ_INVALID');
            }
            $seen[$row[0]] = true;
            $answer = self::sanitizeCms($row[2]);
            $heading = 'heading' . $row[0];
            $collapse = 'collapse' . $row[0];
            $expanded = false; // All panels were collapsed in the original rendered markup.
            $html .= '<div class="panel panel-default"><div class="panel-heading' .
                ($expanded ? '' : ' collapsed') . '" id="' . $heading . '" role="button" ' .
                'tabindex="0" data-toggle="collapse" data-target="#' . $collapse . '" ' .
                'aria-controls="' . $collapse . '" aria-expanded="' . ($expanded ? 'true' : 'false') . '">' .
                '<h3 class="panel-title">' . self::esc($row[1]) . '</h3></div>' .
                '<div id="' . $collapse . '" role="tabpanel" aria-labelledby="' . $heading .
                '" class="panel-collapse collapse' . ($expanded ? ' show' : '') . '">' .
                '<div class="panel-body">' . $answer . '</div></div></div>';
        }
        return $html . '</div>';
    }

    public static function renderHistory(array $rows, array $shortNames = []): string
    {
        $html = '';
        $previousId = null;
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 7 || !is_int($row[0])
                || !is_string($row[1]) || !is_int($row[2]) || !is_string($row[3])
                || !self::courseUrl($row[4]) || !is_int($row[5]) || !is_int($row[6])) {
                throw new RuntimeException('WEB_PROFILES_HISTORY_INVALID');
            }
            [$id, $name, $needed, $title, $url, $hours, $editions] = $row;
            if ($previousId !== $id) {
                if ($previousId !== null) $html .= '</ul>';
                $class = self::profileClass((string) ($shortNames[$id] ?? $name));
                $html .= '<h4 class="requisits"><strong' .
                    ($class !== '' ? ' class="' . self::esc($class) . '"' : '') .
                    '>' . self::esc($name) .
                    '</strong> (cal acreditar ' . $needed . ' hores de formació permanent' .
                    ($id === 7 ? ' i experiència' : '') . ')</h4><ul class="llistes nivell1 fi">';
                $previousId = $id;
            }
            $html .= '<li><a class="font-weight-bold" href="/perfils-professionals/' .
                self::esc(basename($url)) . '">' . self::esc($title) . ' | ' . $hours .
                'h</a> (' . $editions . ' edicions)</li>';
        }
        if ($previousId !== null) $html .= '</ul>';
        return $html;
    }

    /** Match Text::convertirDataLlarga() from the original CMS. */
    private static function modifiedDate(string $date): string
    {
        if (!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $date)) {
            return '';
        }
        try {
            $d = new DateTimeImmutable($date, new DateTimeZone('Europe/Madrid'));
            $months = [1 => 'gener', 'febrer', 'març', 'abril', 'maig', 'juny',
                'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre'];
            $month = (int) $d->format('n');
            $preposition = in_array($month, [4, 8, 10], true) ? "d'" : 'de ';
            return 'Darrera actualització: ' . (int) $d->format('j') . ' ' .
                $preposition . $months[$month] . ' del ' . $d->format('Y');
        } catch (Throwable $error) {
            return '';
        }
    }

    private static function courseUrl(mixed $url): bool
    {
        return is_string($url) && preg_match('~^/cursos/[a-z0-9][a-z0-9/_-]{1,144}$~D', $url) === 1;
    }

    private static function imagePath(string $url): ?string
    {
        $url = preg_replace('~^https?://(?:www\.|web-dev\.|web-pre\.)?prisma\.cat~i', '', trim($url));
        if (str_starts_with($url, 'img/') || str_starts_with($url, 'img_cursos/')) $url = '/' . $url;
        if (preg_match('~^/(?:img|img_cursos)/[a-zA-Z0-9_./-]+\.(?:jpg|jpeg|png|webp)$~D', $url) !== 1
            || str_contains($url, '..')) return null;
        return $url;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
