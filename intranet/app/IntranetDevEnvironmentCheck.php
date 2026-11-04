<?php
declare(strict_types=1);

/** Temporary DEV operator check. No session, business mutation or activation. */
final class IntranetDevEnvironmentCheck
{
    private const USER = 'intra-dev-check';
    private const FILES = [
        'public/comprovar-entorn-dev.php', 'app/IntranetDevEnvironmentCheck.php',
        'app/IntranetRuntimeEnvironment.php', 'app/InvoiceReadDatabaseConnection.php',
        'app/ConnexioIntranet.php', 'app/ConnexioWeb.php',
        'app/IntranetIdentityEnvironment.php', 'app/IntranetRbacAuthorization.php',
    ];

    private static function respond(int $status, array $body): never
    {
        http_response_code($status);
        echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    private static function privateAccess(): array
    {
        // FTP can replace paths between requests served by the same PHP worker.
        clearstatcache(true);
        $candidate = dirname(__DIR__) . '/private/config/intra-dev-check-access.json';
        $path = realpath($candidate);
        $public = realpath(dirname(__DIR__) . '/public');
        $rawDocument = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $document = is_string($rawDocument) && $rawDocument !== '' ? realpath($rawDocument) : false;
        $root = realpath(dirname(__DIR__));
        $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
        if ($root === false || $public === false || $document === false
            || $script !== $public . '/comprovar-entorn-dev.php'
            || ($document !== $public
                && ($document === $root || str_starts_with($root, rtrim($document, '/') . '/')
                    || str_starts_with($document, $root . '/')))) {
            throw new RuntimeException('CHECK_PUBLIC_BOUNDARY_MISMATCH');
        }
        if ($path === false || !is_file($path) || !is_readable($path)
            || !is_int($size = @filesize($path)) || $size > 16384) {
            throw new RuntimeException('CHECK_PRIVATE_ACCESS_FILE_MISSING');
        }
        if ($public === false || $document === false) throw new RuntimeException('CHECK_WEBROOT_UNKNOWN');
        foreach ([$public, $document] as $root) {
            if ($path === $root || str_starts_with($path, rtrim($root, '/') . '/')) {
                throw new RuntimeException('CHECK_ACCESS_FILE_MUST_BE_PRIVATE');
            }
        }
        $raw = @file_get_contents($path, false, null, 0, 16385);
        if (!is_string($raw) || strlen($raw) > 16384) throw new RuntimeException('CHECK_ACCESS_INVALID');
        try { $access = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable $ignored) { throw new RuntimeException('CHECK_ACCESS_INVALID'); }
        if (!is_array($access) || ($access['format'] ?? null) !== 'PRISMA_INTRA_DEV_CHECK_ACCESS_V2'
            || !is_string($access['key_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $access['key_sha256']) !== 1
            || !is_int($access['expires_at'] ?? null) || !is_array($access['files'] ?? null)
            || count($access['files']) !== count(self::FILES)
            || array_diff(self::FILES, array_keys($access['files'])) !== []) {
            throw new RuntimeException('CHECK_ACCESS_INVALID');
        }
        return $access;
    }

    private static function authenticate(array $access): void
    {
        $form = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        $user = $form ? ($_POST['check_user'] ?? null) : ($_SERVER['PHP_AUTH_USER'] ?? null);
        $password = $form ? ($_POST['check_key'] ?? null) : ($_SERVER['PHP_AUTH_PW'] ?? null);
        if (!$form && (!is_string($user) || !is_string($password))) {
            $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            $decoded = is_string($header) && strlen($header) <= 4096 && str_starts_with($header, 'Basic ')
                ? base64_decode(substr($header, 6), true) : false;
            [$user, $password] = is_string($decoded) && str_contains($decoded, ':')
                ? explode(':', $decoded, 2) : ['', ''];
        }
        if ($user !== self::USER || !is_string($password) || strlen($password) > 1024
            || !hash_equals($access['key_sha256'], hash('sha256', $password))) {
            // Some Apache/FastCGI hosts drop Authorization before PHP receives it.
            // A POST form works there too; never trigger the browser's Basic loop.
            self::accessForm($form);
        }
        if ($access['expires_at'] < time()) throw new RuntimeException('CHECK_ACCESS_EXPIRED');
        foreach (self::FILES as $file) {
            $path = realpath(dirname(__DIR__) . '/' . $file);
            $expected = $access['files'][$file];
            if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
                || $path === false || !str_starts_with($path, realpath(dirname(__DIR__)) . '/') || is_link(dirname(__DIR__) . '/' . $file)
                || !is_file($path) || !hash_equals($expected, (string) @hash_file('sha256', $path))) {
                throw new RuntimeException('CHECK_PACKAGE_HASH_MISMATCH');
            }
        }
    }

    private static function accessForm(bool $incorrect): never
    {
        http_response_code($incorrect ? 403 : 200);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ca"><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Comprovar INTRA DEV</title><body><main><h1>Comprovar INTRA DEV</h1>'
            . '<p>Aquest accés temporal comprova la configuració. El login de la intranet es prepara per separat.</p>';
        if ($incorrect) echo '<p role="alert">Accés incorrecte. Utilitza l’usuari i la clau temporal del LLEGEIX_PRIMER.txt d’aquest paquet.</p>';
        echo '<form method="post" action="/intranet-dev/comprovar-entorn-dev.php" autocomplete="off">'
            . '<p><label>Usuari temporal <input name="check_user" value="intra-dev-check" required maxlength="64" autocomplete="username"></label></p>'
            . '<p><label>Clau temporal <input type="password" name="check_key" required maxlength="1024" autocomplete="off"></label></p>'
            . '<button type="submit">Comprovar configuració</button></form>'
            . '<p>La clau és al fitxer LLEGEIX_PRIMER.txt del ZIP. No utilitzis la contrasenya de MySQL o FTP.</p>'
            . '<p>Després d’enviar el formulari veuràs el resultat JSON. Pots copiar aquest resultat al xat.</p>'
            . '</main></body></html>';
        exit;
    }

    private static function configured(string $prefix): bool
    {
        foreach (['DSN', 'USER', 'PASSWORD'] as $suffix) {
            $value = getenv($prefix . '_' . $suffix);
            if (!is_string($value) || $value === '' || str_contains($value, 'REPLACE_WITH_')) return false;
        }
        return true;
    }

    private static function intra(): array
    {
        require_once __DIR__ . '/ConnexioIntranet.php';
        $reader = new ConnexioIntranet();
        try {
            $reader->connectarBD();
            $reader->connexio->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
            $query = $reader->prepare('SELECT DATABASE(), VERSION(), '
                . '(SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\'), '
                . '(SELECT COUNT(*) FROM rols), (SELECT COUNT(*) FROM usuaris), '
                . '(SELECT COUNT(*) FROM usuaris WHERE PASSWORD IS NOT NULL AND PASSWORD<>\'\')');
            $query->execute();
            $query->bind_result($database, $version, $tables, $roles, $users, $withPassword);
            if ($query->fetch() !== true || $database !== 'intra_dev') throw new RuntimeException('CHECK_INTRA_READ_FAILED');
            $result = ['connected_to_intra_dev' => true, 'mysql_8' => str_starts_with((string) $version, '8.'),
                'table_count' => (int) $tables, 'preserved_roles' => (int) $roles,
                'preserved_users' => (int) $users, 'nonempty_password_rows' => (int) $withPassword];
            if ($query->fetch() !== null || $query->errno !== 0) throw new RuntimeException('CHECK_INTRA_READ_FAILED');
            return $result;
        } finally {
            if ($reader->connexio !== null) $reader->connexio->rollback();
            $reader->desconectarBD();
        }
    }

    private static function web(): array
    {
        require_once __DIR__ . '/ConnexioWeb.php';
        $reader = new ConnexioWeb();
        try {
            $reader->connectarBD();
            $reader->connexio->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
            // Same active-key predicate as inc/comprovarSessio.php; no key value is read.
            $query = $reader->prepare('SELECT DATABASE(), COUNT(*) FROM params WHERE TIPUS=? '
                . 'AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) '
                . 'AND VALOR IS NOT NULL AND VALOR<>\'\'');
            $type = 'keyEncriptar';
            $query->bind_param('s', $type);$query->execute();$query->bind_result($database, $keys);
            if ($query->fetch() !== true || $database !== 'web_dev') throw new RuntimeException('CHECK_WEB_READ_FAILED');
            $result = ['connected_to_web_dev' => true, 'one_active_dev_session_key' => (int) $keys === 1];
            if ($query->fetch() !== null || $query->errno !== 0) throw new RuntimeException('CHECK_WEB_READ_FAILED');
            return $result;
        } finally {
            if ($reader->connexio !== null) $reader->connexio->rollback();
            $reader->desconectarBD();
        }
    }

    public static function serve(): never
    {
        try {
            if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-pre.prisma.cat', 'intranet-pre.prisma.cat:443'], true)) {
                self::respond(404, ['status' => 'CHECK_DEV_HOST_ONLY']);
            }
            $uri = $_SERVER['REQUEST_URI'] ?? null;
            $path = is_string($uri) ? parse_url($uri, PHP_URL_PATH) : false;
            if ($path !== '/intranet-dev/comprovar-entorn-dev.php') {
                self::respond(404, ['status' => 'CHECK_DEV_PATH_ONLY']);
            }
            if (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
                && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443') {
                self::respond(426, ['status' => 'CHECK_HTTPS_REQUIRED']);
            }
            $method = $_SERVER['REQUEST_METHOD'] ?? '';
            if (!in_array($method, ['GET', 'POST'], true)) {
                header('Allow: GET, POST');self::respond(405, ['status' => 'CHECK_GET_OR_POST_ONLY']);
            }
            if ($method === 'POST') {
                if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) self::respond(413, ['status' => 'CHECK_FORM_TOO_LARGE']);
                if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/x-www-form-urlencoded') {
                    self::respond(415, ['status' => 'CHECK_FORM_CONTENT_TYPE_REQUIRED']);
                }
                $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
                if ($origin !== null && !in_array($origin, ['https://intranet-pre.prisma.cat', 'https://intranet-pre.prisma.cat:443'], true)) {
                    self::respond(403, ['status' => 'CHECK_FORM_ORIGIN_REJECTED']);
                }
            }
            $access = self::privateAccess();self::authenticate($access);
            $extensions = [];
            foreach (['mysqli', 'openssl', 'mbstring', 'session', 'ctype', 'json', 'hash'] as $name) {
                $extensions[$name] = extension_loaded($name);
            }
            if (in_array(false, $extensions, true)) self::respond(503, ['status' => 'CHECK_PHP_EXTENSIONS_MISSING', 'extensions' => $extensions]);
            require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
            if (!IntranetRuntimeEnvironment::load()) throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_MISSING');
            if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('CHECK_DEVELOPMENT_REQUIRED');
            if (!self::configured('SIF_LEGACY_INTRANET_DB')) throw new RuntimeException('CHECK_INTRA_CONFIG_INCOMPLETE');
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $intra = self::intra();
            $result = ['status' => 'INTRA_CONFIG_OK_WEB_PENDING', 'php_8_4' => true,
                'private_runtime_loaded' => true, 'intra' => $intra,
                'web' => ['configured' => false], 'login_verified' => false,
                'business_mutations_performed' => false, 'feature_activation_performed' => false,
                'next_step' => 'CONFIGURE_SEPARATE_WEB_DEV_READER'];
            if (self::configured('SIF_LEGACY_DB')) {
                if (hash_equals((string) getenv('SIF_LEGACY_INTRANET_DB_PASSWORD'), (string) getenv('SIF_LEGACY_DB_PASSWORD'))) {
                    throw new RuntimeException('CHECK_WEB_INTRA_PASSWORDS_MUST_DIFFER');
                }
                try {
                    $result['web'] = ['configured' => true, ...self::web()];
                    $result['status'] = $result['web']['one_active_dev_session_key']
                        ? 'CONNECTIONS_OK_LOGIN_PENDING' : 'INTRA_CONFIG_OK_WEB_DEV_KEY_PENDING';
                    $result['next_step'] = $result['web']['one_active_dev_session_key']
                        ? 'PREPARE_REVIEWED_DEV_LOGIN' : 'PREPARE_WEB_DEV_SESSION_KEY';
                } catch (Throwable $ignored) {
                    $result['web'] = ['configured' => true, 'connected_to_web_dev' => false];
                    $result['status'] = 'INTRA_CONFIG_OK_WEB_CONNECTION_FAILED';
                    $result['next_step'] = 'CHECK_PRIVATE_WEB_DEV_CONNECTION';
                }
            }
            self::respond(200, $result);
        } catch (Throwable $error) {
            $code = $error->getMessage();
            if (preg_match('/^(?:CHECK|INTRA_RUNTIME)_[A-Z0-9_]+$/D', $code) !== 1) $code = 'CHECK_CONNECTION_OR_CONFIGURATION_FAILED';
            self::respond(503, ['status' => $code, 'login_verified' => false,
                'business_mutations_performed' => false, 'feature_activation_performed' => false]);
        }
    }
}
