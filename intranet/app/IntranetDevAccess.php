<?php
declare(strict_types=1);
require_once __DIR__ . '/IntranetRuntimeEnvironment.php';

/** First reviewed DEV login, using the existing credential/session contract.
 * No business routes, role grants, production login or normalized RBAC cutover.
 */
final class IntranetDevAccess
{
    private const BASE_PATH = '/intranet-dev/';

    /** Exact approved DEV host and path; PRE uses another application prefix. */
    private static function assertDevLocation(string $route): void
    {
        if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-pre.prisma.cat', 'intranet-pre.prisma.cat:443'], true)) {
            self::fail('DEV_ACCESS_HOST_ONLY', 404);
        }
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        $path = is_string($uri) ? parse_url($uri, PHP_URL_PATH) : false;
        $allowed = match ($route) {
            'login' => [self::BASE_PATH, self::BASE_PATH . 'index.php',
                self::BASE_PATH . 'home', self::BASE_PATH . 'home/',
                self::BASE_PATH . 'perfil/mostra-perfil', self::BASE_PATH . 'perfil/mostra-perfil/'],
            'setup' => [self::BASE_PATH . 'preparar-acces-dev.php'],
            'avatar' => [self::BASE_PATH . 'foto-perfil.php'],
            default => [],
        };
        if (!is_string($path) || !in_array($path, $allowed, true)) {
            self::fail('DEV_ACCESS_PATH_ONLY', 404);
        }
    }
    private static function fail(string $code, int $status = 503): never
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => $code], JSON_THROW_ON_ERROR);exit;
    }

    private static function scope(): array
    {
        clearstatcache(true);
        $path = realpath(dirname(__DIR__) . '/private/config/intra-dev-access.json');
        $root = realpath(dirname(__DIR__));
        $document = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $public = $root === false ? false : realpath($root . '/public');
        $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
        if ($path === false || $root === false || $document === false || !is_file($path) || !is_readable($path)
            || filesize($path) > 32768) throw new RuntimeException('DEV_ACCESS_PRIVATE_CONFIGURATION_MISSING');
        // With Apache Alias, DOCUMENT_ROOT may be a *separate* webroot,
        // but it may never contain this application or its private siblings.
        // SCRIPT_FILENAME must resolve to a PHP file inside the canonical public tree.
        if ($public === false || $script === false || !str_starts_with($script, $public . '/')
            || ($document !== $public
                && ($document === $root || str_starts_with($root, rtrim($document, '/') . '/')
                    || str_starts_with($document, $root . '/')))) {
            throw new RuntimeException('DEV_ACCESS_PUBLIC_BOUNDARY_MISMATCH');
        }
        if ($path === $document || str_starts_with($path, $document . '/')) {
            throw new RuntimeException('DEV_ACCESS_CONFIGURATION_MUST_BE_PRIVATE');
        }
        $scope = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($scope) || ($scope['format'] ?? '') !== 'PRISMA_INTRA_DEV_ACCESS_V2'
            || ($scope['account_id'] ?? null) !== 17 || ($scope['username'] ?? '') !== 'meriem_developer'
            || !is_string($scope['server_uuid'] ?? null) || preg_match('/^[a-f0-9-]{36}$/D', $scope['server_uuid']) !== 1
            || !is_string($scope['operator_sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $scope['operator_sha256']) !== 1
            || !is_int($scope['setup_expires_at'] ?? null) || !is_array($scope['files'] ?? null)) {
            throw new RuntimeException('DEV_ACCESS_PRIVATE_CONFIGURATION_INVALID');
        }
        $expectedFiles = ['public/index.php', 'public/preparar-acces-dev.php', 'app/IntranetDevAccess.php', 'app/IntranetDevCredentialWriter.php', 'public/css/intra-dev-access.css', 'app/IntranetRuntimeEnvironment.php', 'app/InvoiceReadDatabaseConnection.php', 'app/ConnexioIntranet.php', 'app/ConnexioWeb.php', 'app/IntranetIdentityEnvironment.php', 'app/IntranetRbacAuthorization.php', 'app/Usuari.php', 'app/Text.php', 'app/inc/comprovarSessio.php', 'app/IntranetDevHome.php', 'app/LegacyMenuRoleVisibility.php', 'app/LegacyInvoiceReadAuthorization.php', 'public/js/intra-dev-shell.js', 'public/assets/css/access.css', 'public/assets/css/general.min.css', 'public/assets/css/general_v5.min.css', 'public/assets/css/inici.min.css', 'public/assets/css/variables.css', 'public/assets/fonts/MaterialIcons-Regular.woff2', 'public/assets/fonts/roboto-latin-400-normal.woff2', 'public/assets/img/bg-login.jpg', 'public/assets/img/sidebar.jpg', 'public/assets/licenses/BOOTSTRAP_LICENSE.txt', 'public/assets/licenses/MATERIAL_LICENSE.txt', 'public/assets/licenses/ROBOTO_LICENSE.txt', 'public/assets/vendor/bootstrap.min.css', 'private/media/assets/img/profiles/40342476.jpg', 'private/media/assets/img/profiles/40360802.jpg', 'private/media/assets/img/profiles/40526355.png', 'private/media/assets/img/profiles/41532648.png', 'private/media/assets/img/profiles/41534353.png', 'private/media/assets/img/profiles/41603025.jpg', 'private/media/assets/img/profiles/41743111.jpg', 'private/media/assets/img/profiles/45171998.jpg', 'private/media/assets/img/profiles/77922662.jpg', 'private/media/assets/img/profiles/admin.jpg', 'private/media/assets/img/profiles/albus-dumbledore.jpg', 'private/media/assets/img/profiles/coord_pablo.jpg', 'private/media/assets/img/profiles/meriem-rol-altres.jpg', 'private/media/assets/img/profiles/secre_cristina.jpg', 'private/media/assets/img/profiles/testing.jpg', 'public/foto-perfil.php', 'public/.htaccess'];
        if (count($scope['files']) !== count($expectedFiles) || array_diff($expectedFiles, array_keys($scope['files'])) !== []) {
            throw new RuntimeException('DEV_ACCESS_PACKAGE_INCOMPLETE');
        }
        foreach ($scope['files'] as $name => $sha) {
            $file = realpath($root . '/' . $name);
            // The one-time setup entrypoint can be removed after provisioning.
            // No other absent/changed dependency is accepted, including symlinks.
            if ($name === 'public/preparar-acces-dev.php' && $file === false
                && !file_exists($root . '/' . $name) && !is_link($root . '/' . $name)) continue;
            if (!is_string($sha) || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1 || $file === false
                || !str_starts_with($file, $root . '/') || !is_file($file)
                || is_link($root . '/' . $name) || !hash_equals($sha, (string) hash_file('sha256', $file))) {
                throw new RuntimeException('DEV_ACCESS_PACKAGE_HASH_MISMATCH');
            }
        }
        if (!IntranetRuntimeEnvironment::load() || getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) throw new RuntimeException('DEV_ACCESS_ENVIRONMENT_NOT_PREPARED');
        return $scope;
    }

    private static function session(): void
    {
        if (session_status() !== PHP_SESSION_NONE) throw new RuntimeException('DEV_ACCESS_SESSION_ALREADY_STARTED');
        ini_set('session.use_strict_mode', '1');ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_INTRA_DEV_SESSION');
        session_set_cookie_params(['lifetime' => 0, 'path' => self::BASE_PATH, 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
        if (!session_start()) throw new RuntimeException('DEV_ACCESS_SESSION_UNAVAILABLE');
        if (!is_string($_SESSION['dev_csrf'] ?? null)) $_SESSION['dev_csrf'] = bin2hex(random_bytes(32));
    }

    private static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::escape($_SESSION['dev_csrf']) . '">';
    }
    private static function escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function page(string $body, bool $portal = false): never
    {
        header('Content-Type: text/html; charset=utf-8');
        $cssVersion = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/intra-dev-access.css'), 0, 12);
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . ($portal ? 'Inici | Intranet DEV' : 'Accés | Intranet DEV') . '</title>'
            . '<link rel="stylesheet" href="/intranet-dev/assets/vendor/bootstrap.min.css"><link rel="stylesheet" href="/intranet-dev/assets/css/general.min.css">'
            . '<link rel="stylesheet" href="/intranet-dev/assets/css/general_v5.min.css"><link rel="stylesheet" href="/intranet-dev/assets/css/inici.min.css">'
            . ($portal ? '' : '<link rel="stylesheet" href="/intranet-dev/assets/css/access.css">')
            . '<link rel="stylesheet" href="/intranet-dev/css/intra-dev-access.css?v=' . $cssVersion . '"><script defer src="/intranet-dev/js/intra-dev-shell.js"></script></head>'
            . '<body class="' . ($portal ? 'portal-page' : 'auth-page') . '">';
        if ($portal) echo $body;
        else echo '<div class="contingut auth-frame"><main class="card auth-card"><header class="card-header"><p class="title fw-bold mb-0">ACCÉS A LA INTRANET <i class="material-icons" aria-hidden="true">login</i></p></header><div class="card-body">' . $body . '</div></main></div>';
        echo '</body></html>';exit;
    }

    private static function webKey(): string
    {
        require_once __DIR__ . '/ConnexioWeb.php';$reader = new ConnexioWeb();
        try {
            $reader->connectarBD();
            $q = $reader->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)');
            $type = 'keyEncriptar';$q->bind_param('s', $type);$q->execute();$q->store_result();
            if ($q->num_rows !== 1) throw new RuntimeException('DEV_ACCESS_SESSION_KEY_NOT_UNIQUE');
            $q->bind_result($key);$q->fetch();
            if (!is_string($key) || $key === '') throw new RuntimeException('DEV_ACCESS_SESSION_KEY_EMPTY');
            return $key;
        } finally { $reader->desconectarBD(); }
    }

    /** Existing IV + HMAC(ciphertext) + AES-128-CBC container; not a new format. */
    private static function decrypt(string $encoded, string $key): ?string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= 48) return null;
        $iv = substr($raw, 0, 16);$tag = substr($raw, 16, 32);$cipher = substr($raw, 48);
        if (!hash_equals(hash_hmac('sha256', $cipher, $key, true), $tag)) return null;
        $plain = openssl_decrypt($cipher, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return is_string($plain) && $plain !== '' ? $plain : null;
    }

    private static function intra(array $scope): ConnexioIntranet
    {
        require_once __DIR__ . '/ConnexioIntranet.php';$reader = new ConnexioIntranet();
        try {
            $reader->connectarBD();$q = $reader->prepare('SELECT DATABASE(),@@server_uuid');$q->execute();$q->bind_result($database, $uuid);$q->fetch();
            if ($database !== 'intra_dev' || $uuid !== $scope['server_uuid']) throw new RuntimeException('DEV_ACCESS_DATABASE_IDENTITY_MISMATCH');
            $reader->closeStmt();return $reader;
        } catch (Throwable $e) { $reader->desconectarBD();throw $e; }
    }

    private static function setup(array $scope): never
    {
        $message = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $operator = $_POST['operator_key'] ?? null;
            if ($scope['setup_expires_at'] < time()) throw new RuntimeException('DEV_ACCESS_SETUP_EXPIRED');
            if (!is_string($operator) || strlen($operator) !== 64 || !hash_equals($scope['operator_sha256'], hash('sha256', $operator))) {
                self::fail('DEV_ACCESS_SETUP_AUTH_REQUIRED', 403);
            }
            $password = $_POST['new_password'] ?? null;$confirm = $_POST['confirm_password'] ?? null;
            if (!is_string($password) || !is_string($confirm) || !hash_equals($password, $confirm)
                || strlen($password) < 12 || strlen($password) > 64 || str_contains($password, "\0")) {
                http_response_code(400);$message = '<p class="error">Les contrasenyes han de coincidir i tenir entre 12 i 64 bytes.</p>';
            } else {
                $key = self::webKey();$iv = random_bytes(16);
                $cipher = openssl_encrypt($password, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
                if (!is_string($cipher)) throw new RuntimeException('DEV_ACCESS_CREDENTIAL_ENCODING_FAILED');
                $encoded = base64_encode($iv . hash_hmac('sha256', $cipher, $key, true) . $cipher);
                require_once __DIR__ . '/IntranetDevCredentialWriter.php';
                $status = (new IntranetDevCredentialWriter())->initialize($scope, $encoded);
                self::page('<h1>Accés DEV</h1><p class="success">' . ($status === 'PREPARED_DEV_ACCOUNT'
                    ? 'Contrasenya configurada per a meriem_developer.' : 'Aquest compte ja té una contrasenya configurada. No s’ha substituït.')
                    . '</p><p>Els rols i permisos es conserven.</p><a class="button" href="/intranet-dev/">Entrar a INTRA DEV</a>');
            }
        }
        self::page('<h1>Prepara el primer accés</h1><p>Compte existent: <strong>meriem_developer</strong>.</p>'
            . '<p>Aquesta operació només assigna una contrasenya al compte si encara és buida. Conserva els rols i permisos.</p>' . $message
            . '<form method="post" action="/intranet-dev/preparar-acces-dev.php" autocomplete="off">' . self::csrfField()
            . '<label>Clau de preparació del LLEGEIX_PRIMER<input type="password" name="operator_key" required autocomplete="off" maxlength="64"></label>'
            . '<label>Nova contrasenya DEV<input type="password" name="new_password" required autocomplete="new-password" minlength="12" maxlength="64"></label>'
            . '<label>Repeteix la contrasenya<input type="password" name="confirm_password" required autocomplete="new-password" minlength="12" maxlength="64"></label>'
            . '<button>Preparar accés</button></form>');
    }

    private static function login(array $scope): never
    {
        require_once __DIR__ . '/Text.php';require_once __DIR__ . '/Usuari.php';
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (($_POST['action'] ?? '') === 'logout') {
                $_SESSION = [];session_regenerate_id(true);header('Location: ' . self::BASE_PATH, true, 303);exit;
            }
            $username = $_POST['username'] ?? null;$password = $_POST['password'] ?? null;
            $now = time();$attempt = $_SESSION['dev_login_attempt'] ?? ['count' => 0, 'start' => $now];
            if ($now - $attempt['start'] > 900) $attempt = ['count' => 0, 'start' => $now];
            if ($attempt['count'] >= 5) self::fail('DEV_ACCESS_LOGIN_RETRY_LATER', 429);
            $attempt['count']++;$_SESSION['dev_login_attempt'] = $attempt;
            unset($_SESSION['usuari']);
            if (is_string($username) && $username === $scope['username'] && is_string($password) && strlen($password) <= 64 && $password !== '') {
                $reader = self::intra($scope);
                try {
                    $q = $reader->prepare('SELECT ID,USUARI,PASSWORD FROM usuaris WHERE USUARI=?');$q->bind_param('s', $username);$q->execute();$q->store_result();
                    if ($q->num_rows === 1) {
                        $q->bind_result($id, $actualUsername, $credential);$q->fetch();
                        if ((int) $id === $scope['account_id'] && $actualUsername === $username && is_string($credential) && $credential !== '') {
                            $plain = self::decrypt($credential, self::webKey());
                            if ($plain !== null && hash_equals($plain, $password)) {
                                if (!session_regenerate_id(true)) throw new RuntimeException('DEV_ACCESS_SESSION_UNAVAILABLE');
                                $user = new Usuari();$user->setUsuari($actualUsername);$user->setHashPass($credential);
                                $_SESSION['usuari'] = serialize($user);$_SESSION['dev_seen_at'] = $now;
                                $_SESSION['dev_csrf'] = bin2hex(random_bytes(32));unset($_SESSION['dev_login_attempt']);
                                header('Location: ' . self::BASE_PATH, true, 303);exit;
                            }
                        }
                    }
                } finally { $reader->desconectarBD(); }
            }
            http_response_code(401);$error = '<p class="error">No s’ha pogut iniciar la sessió amb aquestes credencials.</p>';
        }
        $configOk = false;
        if (isset($_SESSION['usuari']) && time() - (int) ($_SESSION['dev_seen_at'] ?? 0) <= 1800) {
            $probe = self::intra($scope);$selected = false;
            try {
                $q = $probe->prepare('SELECT ID,USUARI FROM usuaris WHERE USUARI=?');$name = $scope['username'];
                $q->bind_param('s', $name);$q->execute();$q->store_result();
                if ($q->num_rows === 1) {
                    $q->bind_result($id, $actualUsername);$q->fetch();
                    $selected = (int) $id === $scope['account_id'] && $actualUsername === $scope['username'];
                }
            } finally { $probe->desconectarBD(); }
            // The existing bootstrap binds the exact current credential and
            // reloads roles/menu on every request. No second RBAC authority.
            if ($selected) require __DIR__ . '/inc/comprovarSessio.php';
        }
        if ($configOk) {
            $_SESSION['dev_seen_at'] = time();$user = unserialize($_SESSION['usuari'], ['allowed_classes' => [Usuari::class, Text::class]]);
            $roles = [];$reader = self::intra($scope);
            try {
                foreach ($user->getRols() as $id) {
                    if (!is_string($id) || preg_match('/^(?:0|[1-9][0-9]*)$/D', $id) !== 1) continue;
                    $q = $reader->prepare('SELECT ROL FROM rols WHERE ID=?');$q->bind_param('s', $id);$q->execute();$q->store_result();
                    if ($q->num_rows === 1) { $q->bind_result($role);$q->fetch();$roles[] = '<li>' . self::escape((string) $role) . '</li>'; }
                }
            } finally { $reader->desconectarBD(); }
            require_once __DIR__ . '/IntranetDevHome.php';$reader = self::intra($scope);
            try { $body = IntranetDevHome::render($reader, $user, implode('', $roles), self::csrfField()); }
            finally { $reader->desconectarBD(); }
            self::page($body, true);
        }
        unset($_SESSION['usuari']);
        self::page('<h1>INTRA DEV</h1>' . $error . '<form method="post" action="/intranet-dev/">' . self::csrfField()
            . '<label>Usuari<input name="username" value="meriem_developer" autocomplete="username" required maxlength="102"></label>'
            . '<label>Contrasenya<input type="password" name="password" autocomplete="current-password" required maxlength="64"></label>'
            . '<button>Entrar</button></form>');
    }

    public static function serve(bool $setup): never
    {
        header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        try {
            self::assertDevLocation($setup ? 'setup' : 'login');
            if (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on','1'], true) && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443') self::fail('DEV_ACCESS_HTTPS_REQUIRED', 426);
            $method = $_SERVER['REQUEST_METHOD'] ?? '';
            if (!in_array($method, ['GET','POST'], true)) { header('Allow: GET, POST');self::fail('DEV_ACCESS_METHOD_NOT_ALLOWED', 405); }
            if ($method === 'POST') {
                if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) self::fail('DEV_ACCESS_FORM_TOO_LARGE', 413);
                if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/x-www-form-urlencoded') self::fail('DEV_ACCESS_FORM_CONTENT_TYPE_REQUIRED', 415);
                $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
                if ($origin !== null && !in_array($origin, ['https://intranet-pre.prisma.cat','https://intranet-pre.prisma.cat:443'], true)) self::fail('DEV_ACCESS_ORIGIN_REJECTED', 403);
            }
            $scope = self::scope();mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);self::session();
            if ($method === 'POST') {
                $csrf = $_POST['csrf'] ?? null;
                if (!is_string($csrf) || !hash_equals($_SESSION['dev_csrf'], $csrf)) self::fail('DEV_ACCESS_CSRF_REQUIRED', 403);
            }
            if ($setup) self::setup($scope);
            self::login($scope);
        } catch (Throwable $error) {
            $code = $error->getMessage();
            if (preg_match('/^DEV_(?:ACCESS|ACCOUNT)_[A-Z0-9_]+$/D', $code) !== 1) $code = 'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED';
            self::fail($code, in_array($error->getCode(), [400,403,404], true) ? $error->getCode() : 503);
        }
    }

    public static function serveAvatar(): never
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        try {
            self::assertDevLocation('avatar');
            if (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
                && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443') self::fail('DEV_ACCESS_HTTPS_REQUIRED', 426);
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                header('Allow: GET');self::fail('DEV_ACCESS_METHOD_NOT_ALLOWED', 405);
            }
            $scope = self::scope();
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            self::session();
            require_once __DIR__ . '/Text.php';
            require_once __DIR__ . '/Usuari.php';
            if (!isset($_SESSION['usuari']) || time() - (int) ($_SESSION['dev_seen_at'] ?? 0) > 1800) {
                self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            }
            $reader = self::intra($scope);
            $identityOk = false;
            try {
                $q = $reader->prepare('SELECT ID,USUARI FROM usuaris WHERE USUARI=?');
                $username = $scope['username'];
                $q->bind_param('s', $username);$q->execute();$q->store_result();
                if ($q->num_rows === 1) {
                    $q->bind_result($id, $actualUsername);$q->fetch();
                    $identityOk = (int) $id === $scope['account_id'] && $actualUsername === $username;
                }
            } finally { $reader->desconectarBD(); }
            if (!$identityOk) self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            $configOk = false;
            require __DIR__ . '/inc/comprovarSessio.php';
            if (!$configOk) self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            $filename = $_GET['file'] ?? null;
            if (!is_string($filename) || !preg_match('/^[a-zA-Z0-9_-]+\.(?:jpg|png)$/D', $filename)) {
                self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            }
            $name = 'private/media/assets/img/profiles/' . $filename;
            if (!array_key_exists($name, $scope['files'])) self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            $path = dirname(__DIR__) . '/' . $name;
            if (is_link($path) || !is_file($path) || filesize($path) > 2097152) {
                self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
            if (!in_array($mime, ['image/jpeg', 'image/png'], true)) self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            $_SESSION['dev_seen_at'] = time();
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($path));
            readfile($path);exit;
        } catch (Throwable $error) {
            self::fail('DEV_ACCESS_IMAGE_UNAVAILABLE', 503);
        }
    }

}
