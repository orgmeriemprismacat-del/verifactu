<?php
declare(strict_types=1);

require_once __DIR__ . '/PublicGenericContentPage.php';

/**
 * WEB-DEV-only, read-only restoration of the CMS slots on /perfils-professionals.
 * The source HTML remains in pagina/contingut; no duplicate copy of editorial text.
 */
final class PublicProfilesOriginalLayout
{
    public static function read(array $rows): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        try {
            $cms = self::readCms($db);
            $faq = self::readFaq($db);
            $past = self::readPreviousCourses($db);
            $cards = self::readCourseCards($db, $rows);
            return [$cms, $faq, $past, $cards];
        } finally {
            $db->desconectarBD();
        }
    }

    private static function readCms(ConnexioBBDDSTMT $db): array
    {
        $url = '/perfils-professionals';
        $stmt = $db->prepare('SELECT c.CONTINGUT, p.MODIFICAT, a.TITLE, a.NAME ' .
            'FROM amigable a JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1 ' .
            'JOIN contingut c ON c.ID = p.ID_CONTINGUT WHERE a.URL = ? LIMIT 2');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_CMS_PREPARE_FAILED');
        try {
            $stmt->bind_param('s', $url);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_PROFILES_CMS_MISSING_OR_AMBIGUOUS');
            $stmt->bind_result($content, $modified, $title, $name);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_PROFILES_CMS_READ_FAILED');
            return ['content' => (string) $content, 'modified' => (string) $modified,
                'title' => (string) $title, 'name' => (string) $name];
        } finally {
            $db->closeStmt();
        }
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
        $stmt = $db->prepare('SELECT p.ID_PERFIL, pl.NOM, pl.NHORES, i.TITOL, a.URL, ' .
            'p.HORES, COUNT(DISTINCT c.ID_CURS) ' .
            'FROM perfils p JOIN perfils_list pl ON pl.ID = p.ID_PERFIL ' .
            'JOIN curs c ON c.CURS = p.CODI AND c.CURS_ESCOLAR = p.CURS_ESCOLAR ' .
            'AND c.HORES = p.HORES AND c.GTAF = p.CODI_GTAF ' .
            'JOIN informacio i ON i.CODI_CURS = p.CODI AND i.ESTAT = 1 ' .
            'JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
            "WHERE c.PUBLIC = 1 AND c.ESTAT NOT IN ('0','P') " .
            'GROUP BY p.ID_PERFIL, pl.NOM, pl.NHORES, i.CODI_CURS, i.TITOL, a.URL, p.HORES ' .
            'ORDER BY p.ID_PERFIL DESC, i.TITOL LIMIT 501');
        if (!$stmt) throw new RuntimeException('WEB_PROFILES_HISTORY_PREPARE_FAILED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 500) throw new RuntimeException('WEB_PROFILES_HISTORY_EXCESSIVE');
            $stmt->bind_result($id, $name, $requiredHours, $title, $url, $hours, $editions);
            $rows = [];
            while ($stmt->fetch()) $rows[] = [(int) $id, (string) $name, (int) $requiredHours,
                (string) $title, (string) $url, (int) $hours, (int) $editions];
            return $rows;
        } finally {
            $db->closeStmt();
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
            'ORDER BY a.URL, c.CURS_ESCOLAR, c.DATAI, c.ID_CURS LIMIT 3001'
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

    public static function compose(array $cms, array $rows, array $faq, array $past, array $images): string
    {
        if (!isset($cms['content']) || !is_string($cms['content'])) {
            throw new RuntimeException('WEB_PROFILES_CMS_INVALID');
        }
        $html = PublicGenericContentPage::sanitize($cms['content']);
        $profiles = self::renderProfiles($rows, $images);
        $faqs = self::renderFaq($faq);
        $history = self::renderHistory($past);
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
                    // CMS migrations may omit an old placeholder. Keep the data visible.
                    $target = $dom->createElement('section');
                    $target->setAttribute('id', $id);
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
            return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
                '<meta name="viewport" content="width=device-width, initial-scale=1">' .
                '<meta name="robots" content="noindex,nofollow,noarchive">' .
                '<title>' . self::esc(trim((string) (($cms['title'] ?? '') ?: ($cms['name'] ?? 'Perfils professionals')))) . ' · PrisMa</title>' .
                '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/perfils.min.css">' .
                '</head><body class="index"><header><nav>PrisMa</nav></header>' .
                '<main id="contingut_perfils" class="prisma-container">' . $content . '</main>' .
                '<footer class="prisma-footer"><a href="/avis-legal">Avís legal</a></footer></body></html>';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
    }

    public static function renderProfiles(array $rows, array $images = []): string
    {
        $html = '<div class="container py-3 mb-4 cursos-perfil">';
        $previousYear = null;
        $previousId = null;
        $seen = [];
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
            $key = $year . ':' . $id . ':' . $url . ':' . $status;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if ($year !== $previousYear) {
                if ($previousId !== null) $html .= '</section>';
                if ($previousYear !== null) $html .= '</section>';
                $html .= '<section><h2>Cursos de l’any escolar ' . self::esc($year) .
                    ' que compten per acreditar perfil</h2>';
                $previousYear = $year;
                $previousId = null;
            }
            if ($previousId !== $id) {
                if ($previousId !== null) $html .= '</section>';
                $html .= '<section><h3 class="titol-perfil font-weight-normal mt-2">' .
                    '<i class="fas fa-square titol" aria-hidden="true"></i> <strong>' .
                    self::esc($name) . '</strong> (cal acreditar ' . $requiredHours .
                    ' hores de formació permanent' . ($id === 7 ? ' i experiència' : '') . ')</h3>';
                $previousId = $id;
            }
            $image = $images[$url] ?? null;
            $html .= '<article class="curs-perfil-container d-flex flex-column flex-md-row border-radius-2 mb-4">' .
                '<div class="col-12 col-md-8 curs-perfil pt-2 pr-2 pb-1 pl-3">' .
                '<a class="color-text" href="' . self::esc($url) . '"><h4 class="font-weight-bold my-0">' .
                self::esc($title) . '</h4></a><div class="event-schedule d-flex flex-wrap mb-2">' .
                '<span class="element mr-3"><i class="far fa-clock" aria-hidden="true"></i> ' .
                'Requisit del perfil: ' . $requiredHours . ' h</span><span class="element mr-3">' .
                ($status === 'PENDENT' ? '<strong>Pendent d’acreditació</strong>' :
                    'Acreditat per al curs escolar ' . self::esc($year)) . '</span></div>' .
                '<p><a href="' . self::esc($url) . '">Més informació del curs</a></p></div>';
            if (is_array($image) && isset($image[0], $image[1])) {
                $html .= '<div class="col-12 col-md-4 prisma-perfil-overlay position-relative p-0">' .
                    '<a href="' . self::esc($url) . '"><img class="h-100 w-100" loading="lazy" ' .
                    'src="' . self::esc($image[0]) . '" alt="' . self::esc($image[1]) . '"></a></div>';
            }
            $html .= '</article>';
        }
        if ($previousId !== null) $html .= '</section>';
        if ($previousYear !== null) $html .= '</section>';
        if ($previousYear === null) $html .= '<p>Encara no hi ha cursos amb perfil acreditat publicats per a aquest any.</p>';
        return $html . '</div>';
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
            $answer = PublicGenericContentPage::sanitize($row[2]);
            $heading = 'heading' . $row[0];
            $collapse = 'collapse' . $row[0];
            $expanded = $index === 0;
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

    public static function renderHistory(array $rows): string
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
                $html .= '<h4 class="requisits"><strong>' . self::esc($name) .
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

    private static function modifiedDate(string $date): string
    {
        try {
            $d = new DateTimeImmutable($date, new DateTimeZone('Europe/Madrid'));
            return 'Darrera actualització: ' . self::esc($d->format('d/m/Y'));
        } catch (Throwable $e) {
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
