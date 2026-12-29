<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/** WEB-DEV only. Read-only supplemental CMS sections; never performs a payment or mutation. */
final class PublicGenericContentSections
{
    public static function read(string $path): string
    {
        if ($path !== '/preguntes-frequents' && $path !== '/activitats-formacio-interes-serveis-socials') {
            throw new InvalidArgumentException('WEB_SECTION_NOT_ALLOWED');
        }
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        try {
            return $path === '/preguntes-frequents' ? self::faq($db) : self::fiss($db);
        } finally {
            $db->desconectarBD();
        }
    }

    private static function faq(ConnexioBBDDSTMT $db): string
    {
        // faq.APARTAT is an INT: the legacy comparison to '' is invalid.
        $stmt = $db->prepare("SELECT ID, PREGUNTA, RESPOSTA FROM faq WHERE TIPUS = 1 " .
            "AND (APARTAT = 0 OR APARTAT IS NULL) AND CURS = 'TOTS' " .
            'ORDER BY ORDRE, ID LIMIT 101');
        if (!$stmt) throw new RuntimeException('WEB_FAQ_QUERY_NOT_PREPARED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 0 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_FAQ_DATA_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($id, $question, $answer);
            $rows = [];
            while ($stmt->fetch()) $rows[] = [(int) $id, (string) $question, (string) $answer];
        } finally {
            $db->closeStmt();
        }
        return self::renderFaqRows($rows);
    }

    private static function fiss(ConnexioBBDDSTMT $db): string
    {
        // Public active courses with explicit FISS evidence and a public URL.
        $stmt = $db->prepare("SELECT i.TITOL, a.URL, MAX(c.DATAI), MAX(c.HORES) " .
            "FROM informacio i INNER JOIN curs c ON c.CURS = i.CODI_CURS " .
            "INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE " .
            "WHERE i.ESTAT = 1 AND c.PUBLIC = 1 AND c.ESTAT = '1' " .
            "AND c.FISS IS NOT NULL AND c.FISS <> '' " .
            "AND c.ANY >= YEAR(CURRENT_DATE()) " .
            'GROUP BY i.CODI_CURS, i.TITOL, a.URL ORDER BY i.TITOL LIMIT 101');
        if (!$stmt) throw new RuntimeException('WEB_FISS_QUERY_NOT_PREPARED');
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 0 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_FISS_DATA_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $url, $date, $hours);
            $rows = [];
            while ($stmt->fetch()) $rows[] = [(string) $title, (string) $url, (string) $date, $hours];
        } finally {
            $db->closeStmt();
        }
        return self::renderFissRows($rows);
    }

    /**
     * The original PrisMa FAQ is a Bootstrap 4 panel accordion rendered inside
     * #accord-llistat-preguntes. Preserve the database IDs for the panel links.
     * This markup is read-only and uses the existing local Bootstrap bundle.
     *
     * @param array<int, array{int, string, string}> $rows
     */
    public static function renderFaqRows(array $rows): string
    {
        if (!$rows || count($rows) > 100) throw new RuntimeException('WEB_FAQ_ROWS_INVALID');
        $out = '<div class="panel-group" id="accordion" role="tablist" aria-multiselectable="true">';
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 3 || !is_int($row[0])
                || $row[0] < 1 || !is_string($row[1]) || !is_string($row[2])
                || trim($row[1]) === '' || trim($row[2]) === ''
                || isset($seen[$row[0]])) {
                throw new RuntimeException('WEB_FAQ_ROW_INVALID');
            }
            $seen[$row[0]] = true;
            $heading = 'heading' . $row[0];
            $collapse = 'collapse' . $row[0];
            $answer = PublicGenericContentPage::sanitize($row[2], true);
            if (trim(strip_tags($answer)) === '') throw new RuntimeException('WEB_FAQ_ANSWER_EMPTY');
            $out .= '<div class="panel panel-default">' .
                '<div id="' . $heading . '" class="panel-heading collapsed" role="button" tabindex="0" ' .
                'data-toggle="collapse" data-target="#' . $collapse . '" aria-expanded="false" ' .
                'aria-controls="' . $collapse . '">' .
                '<h2 class="panel-title">' . self::escape($row[1]) . '</h2></div>' .
                '<div id="' . $collapse . '" class="panel-collapse collapse" role="region" ' .
                'aria-labelledby="' . $heading . '"><div class="panel-body">' .
                $answer . '</div></div></div>';
        }
        return $out . '</div>';
    }

    public static function renderFissRows(array $rows): string
    {
        if (!$rows || count($rows) > 100) throw new RuntimeException('WEB_FISS_ROWS_INVALID');
        $out = '<section aria-label="Cursos FISS"><h2>Formació d’interès en serveis socials</h2><ul>';
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 4 || !is_string($row[0]) || !is_string($row[1]) ||
                trim($row[0]) === '' || !preg_match('~^/cursos/[a-z0-9/-]{1,180}$~D', $row[1])) {
                throw new RuntimeException('WEB_FISS_ROW_INVALID');
            }
            $details = '';
            if (is_string($row[2]) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row[2])) {
                $details .= ' · ' . self::escape($row[2]);
            }
            if ($row[3] !== null && ctype_digit((string) $row[3]) && (int) $row[3] > 0 && (int) $row[3] <= 1000) {
                $details .= ' · ' . (int) $row[3] . ' hores';
            }
            $out .= '<li><a href="' . self::escape($row[1]) . '">' .
                self::escape($row[0]) . '</a>' . $details . '</li>';
        }
        return $out . '</ul></section>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
