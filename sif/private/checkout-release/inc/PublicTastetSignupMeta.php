<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';

/**
 * Metadades de la inscripció d'un tastet a WEB-DEV.
 *
 * El lector legacy inc/buscarMetaTags.php concatena IDs de head/og/twitter
 * sense verificar que existeixin. Una fila head amb ID_OG NULL genera
 * "SELECT TITLE, SITE_NAME ... WHERE ID = " i trenca la pàgina.
 * Aquesta via està limitada al formulari públic de tastets de DEV i
 * no consulta ni modifica head, og, twitter, dades personals o matrícula.
 */
final class PublicTastetSignupMeta
{
    public static function render(string $requestUri): string
    {
        $path = explode('?', $requestUri, 2)[0];
        if (preg_match('~^/inscripcions/tastets/([a-z0-9][a-z0-9-]{1,99})/?$~D', $path, $match) !== 1) {
            return self::tags(null);
        }
        $slug = $match[1];
        $title = null;
        try {
            require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
            $db = new ConnexioBBDDSTMT('READ_ONLY');
            $db->connectarBD();
            $stmt = null;
            try {
                $stmt = $db->prepare(
                    'SELECT r.TITOL FROM reptes r ' .
                    'INNER JOIN amigable a ON a.ID = r.ID_URL ' .
                    'WHERE r.ESTAT = 1 AND a.URL = ? LIMIT 2'
                );
                if (!$stmt) throw new RuntimeException('WEB_TASTET_META_PREPARE_FAILED');
                $tastetPath = '/tastets/' . $slug;
                $stmt->bind_param('s', $tastetPath);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows === 1) {
                    $stmt->bind_result($tastetTitle);
                    if ($stmt->fetch()) $title = (string) $tastetTitle;
                }
            } finally {
                if ($stmt !== null) $stmt->close();
                $db->desconectarBD();
            }
        } catch (Throwable $error) {
            // La manca d'un registre SEO no pot trencar el formulari.
            // No mostrar SQL ni rutes físiques a la resposta pública.
            error_log('WEB_TASTET_META_READ_FAILED: ' . get_class($error));
        }
        return self::tags($title);
    }

    /** Pure formatter for regression tests; never inject markup from the DB. */
    public static function tags(?string $title): string
    {
        $title = trim((string) $title);
        if ($title === '' || strlen($title) > 1600 ||
            (function_exists('mb_strlen') && mb_strlen($title, 'UTF-8') > 400)) {
            $heading = 'Inscripció gratuïta a un tastet';
        } else {
            $heading = 'Inscripció gratuïta al tastet ' . $title;
        }
        return '<title>' . self::escape($heading) . ' · PrisMa</title>' .
            '<meta name="robots" content="noindex,nofollow,noarchive">';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
