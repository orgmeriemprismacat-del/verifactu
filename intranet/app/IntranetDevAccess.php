<?php
declare(strict_types=1);
require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
require_once __DIR__ . '/IntranetDevAllowedAccount.php';

/** First reviewed DEV login, using the existing credential/session contract.
 * No business routes, role grants, production login or normalized RBAC cutover.
 */
final class IntranetDevAccess
{
    private const BASE_PATH = '/';
    // Only the navigational login/dispatcher uses HTML errors.
    // Avatar and other non-page consumers retain their existing JSON contract.
    private static bool $browserErrors = false;
    private static string $failureStage = 'BOOT';

    private static function safeFailureReason(Throwable $error): string
    {
        $message = $error->getMessage();
        if (preg_match('/^(?:INTRA_RUNTIME|DEV_ACCESS|DEV_ACCOUNT)_[A-Z0-9_]+$/D', $message) === 1
            || $message === 'INTRA_NOTIFICATIONS_SECTION_FORBIDDEN') {
            return $message;
        }
        if ($error instanceof mysqli_sql_exception) return 'DATABASE_QUERY_FAILED';
        if ($error instanceof TypeError) return 'PHP_TYPE_ERROR';
        if ($error instanceof Error) return 'PHP_RUNTIME_ERROR';
        if ((int) $error->getCode() === 403) return 'ACCESS_DENIED';
        return 'UNCLASSIFIED';
    }

    /** A stable, non-sensitive server trace: never log credentials, SQL, URL or raw messages. */
    private static function logFailure(Throwable $error): void
    {
        try {
            $source = basename($error->getFile());
            if (preg_match('/^[A-Za-z0-9_.-]{1,100}$/D', $source) !== 1) {
                $source = 'unknown';
            }
            $class = $error instanceof mysqli_sql_exception ? 'mysqli_sql_exception'
                : ($error instanceof Error ? 'Error' : 'Throwable');
            error_log('INTRA_DEV_ACCESS_FAILURE stage=' . self::$failureStage
                . ' reason=' . self::safeFailureReason($error)
                . ' class=' . $class . ' source=' . $source
                . ' line=' . max(0, (int) $error->getLine()));
        } catch (Throwable) {
            // Diagnostics must never alter the original HTTP response.
        }
    }

    private static function errorSection(): string
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        return in_array($path, ['/notificacions', '/notificacions/'], true)
            ? 'notifications' : '';
    }

    /** Exact approved DEV host and path; PRE uses another application prefix. */
    private static function assertDevLocation(string $route): void
    {
        if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)) {
            self::fail('DEV_ACCESS_HOST_ONLY', 404);
        }
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        $path = is_string($uri) ? parse_url($uri, PHP_URL_PATH) : false;
        $allowed = match ($route) {
            'login' => [self::BASE_PATH, self::BASE_PATH . 'index.php',
                self::BASE_PATH . 'home', self::BASE_PATH . 'home/',
                self::BASE_PATH . 'perfil/mostra-perfil', self::BASE_PATH . 'perfil/mostra-perfil/',
                self::BASE_PATH . 'notificacions', self::BASE_PATH . 'notificacions/'],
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
        if ($status >= 500 && getenv('INTRA_ERROR_NOTIFICATIONS_ENABLED') === '1'
            && getenv('SIF_ENV') === 'development') {
            try {
                if (!is_file(__DIR__ . '/IntranetErrorNotificationLogger.php')
                    || !is_file(__DIR__ . '/ApplicationErrorNotificationJournal.php')) {
                    throw new RuntimeException('Notification hook dependency unavailable');
                }
                require_once __DIR__ . '/IntranetErrorNotificationLogger.php';
                IntranetErrorNotificationLogger::record($code);
            } catch (Throwable $ignored) {
                error_log('INTRA_ERROR_NOTIFICATION_HOOK_UNAVAILABLE');
            }
        }
        if (self::$browserErrors) {
            // Reuse the agreed INTRA DEV error/login view, not PAY/WEB branding.
            $errorPage = __DIR__ . '/IntranetErrorPage.php';
            if (is_file($errorPage) && !is_link($errorPage)) {
                try {
                    require_once $errorPage;
                    IntranetErrorPage::render($status, self::errorSection());
                    exit;
                } catch (Throwable) {
                    error_log('INTRA_DEV_ACCESS_ERROR_TEMPLATE_UNAVAILABLE');
                }
            }
            // A partially deployed error component must not expose raw JSON or a stack trace.
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: private, no-store, max-age=0');
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; script-src 'none'; form-action 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
            echo '<!doctype html><html lang="ca"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<title>Error ' . $status . ' | Intranet DEV</title>'
                . '<link rel="stylesheet" href="/css/intra-dev-access.css">'
                . '<link rel="stylesheet" href="/css/intra-environments.css">'
                . '</head><body class="auth-page intra-theme--dev"><main class="card auth-card">'
                . '<h1>Error ' . $status . '</h1><p>No hem pogut carregar la pàgina.</p>'
                . '<a href="/">Tornar a la intranet</a></main></body></html>';
            exit;
        }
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
        // DEV has a dedicated virtual host: DocumentRoot must be exactly intranet/public.
        // Never accept a shared-host Alias, parent DocumentRoot or private PHP exposure.
        if ($public === false || $script === false || !str_starts_with($script, $public . '/')
            || $document !== $public) {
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
        // The private V2 file remains an identity/bootstrap configuration. Its
        // legacy "files" map is only an avatar allowlist in the login runtime.
        // Do not hash executable files or assets on every DEV HTTP request:
        // legitimate FTPS deployments would otherwise lock out the operator.
        // Keep the 48-file integrity audit CLI-only and advisory.
        if (!IntranetRuntimeEnvironment::load() || getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) throw new RuntimeException('DEV_ACCESS_ENVIRONMENT_NOT_PREPARED');
        if (!IntranetDevAllowedAccount::validSecondaryConfig($scope)) {
            throw new RuntimeException('DEV_ACCESS_SECONDARY_IDENTITY_INVALID');
        }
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

    /** A session principal is not inferred from an HTTP username field. */
    private static function sessionActorName(): ?string
    {
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        $serialized = $_SESSION['usuari'] ?? null;
        if (!is_string($serialized) || $serialized === '' || strlen($serialized) > 65536) return null;
        try {
            $user = @unserialize($serialized, [
                'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64
            ]);
            if (!$user instanceof Usuari || !($user->getUsuari() instanceof Text)) return null;
            $name = $user->getUsuari()->get();
            return is_string($name) ? $name : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::escape($_SESSION['dev_csrf']) . '">';
    }
    private static function escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function page(string $body, bool $portal = false, bool $accessManager = false, bool $paymentLinkAdmin = false, ?array $discountPage = null, bool $notificationPage = false): never
    {
        header('Content-Type: text/html; charset=utf-8');
        $cssVersion = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/intra-dev-access.css'), 0, 12);
        $environmentCssVersion = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/intra-environments.css'), 0, 12);
        $generalCssVersion = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/assets/css/general.min.css'), 0, 12);
        $homeCssVersion = $portal ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/assets/css/home-topics.css'), 0, 12) : '';
        $profileCssVersion = $portal ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/perfil-info.css'), 0, 12) : '';
        $notificationsEnabled = $portal
            && filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
        // The existing login CSP denies fetch by default. Only authenticated
        // portal pages with the notification flag may call the same-origin inbox.
        // Discount pages already declare their same-origin API and private blob
        // viewer policy. Keep it when adding the notification assets below.
        if ($notificationsEnabled && $discountPage === null) {
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        }
        $notificationsCssVersion = $notificationsEnabled
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/notificacions.css'), 0, 12) : '';
        $notificationsJsVersion = $notificationsEnabled
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/notificacions.js'), 0, 12) : '';
        $managerFormsVersion = ($accessManager || $paymentLinkAdmin)
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/forms.min.css'), 0, 12) : '';
        $managerCssVersion = $accessManager
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/gestionar-accessos.css'), 0, 12) : '';
        $managerJsVersion = $accessManager
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/gestionar-accessos.js'), 0, 12) : '';
        $paymentCssVersion = $paymentLinkAdmin
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/sif-payment-link-admin.css'), 0, 12) : '';
        $paymentJsVersion = $paymentLinkAdmin
            ? substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/sif-payment-link-admin.js'), 0, 12) : '';
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . ($notificationPage ? 'Notificacions | Intranet DEV' : ($paymentLinkAdmin ? 'Anul·lar enllaç de pagament | Intranet DEV' : ($discountPage !== null ? (!empty($discountPage['history']) ? 'Històric de validació de descomptes | Intranet DEV' : (($discountPage['layout'] ?? '') === 'alternative' ? 'Validar descomptes · alternativa | Intranet DEV' : 'Validar descomptes | Intranet DEV')) : ($accessManager ? 'Gestionar accessos | Intranet DEV' : ($portal ? 'Inici | Intranet DEV' : 'Accés | Intranet DEV')))) ). '</title>'
            . '<link rel="stylesheet" href="/assets/vendor/bootstrap.min.css"><link rel="stylesheet" href="/assets/css/general.min.css?v=' . $generalCssVersion . '">'
            . '<link rel="stylesheet" href="/assets/css/general_v5.min.css"><link rel="stylesheet" href="/assets/css/inici.min.css">'
            . ($portal ? '' : '<link rel="stylesheet" href="/assets/css/access.css">')
            . '<link rel="stylesheet" href="/css/intra-dev-access.css?v=' . $cssVersion . '">'
            . '<link rel="stylesheet" href="/css/intra-environments.css?v=' . $environmentCssVersion . '">'
            . ($portal ? '<link rel="stylesheet" href="/assets/css/home-topics.css?v=' . $homeCssVersion . '">' : '')
            . ($portal ? '<link rel="stylesheet" href="/css/perfil-info.css?v=' . $profileCssVersion . '">' : '')
            // forms.min.css is the historical __mostrarInput()/mostrarSelect() styling.
            // Load only for access management or payment-link administration; leave other screens unchanged.
            . (($accessManager || $paymentLinkAdmin) ? '<link rel="stylesheet" href="/css/forms.min.css?v=' . $managerFormsVersion . '">' : '')
            . ($accessManager ? '<link rel="stylesheet" href="/css/gestionar-accessos.css?v=' . $managerCssVersion . '">' : '')
            . ($notificationsEnabled ? '<link rel="stylesheet" href="/css/notificacions.css?v=' . $notificationsCssVersion . '">' : '')
            . '<script defer src="/js/intra-dev-shell.js"></script>'
            . ($notificationsEnabled ? '<script defer src="/js/notificacions.js?v=' . $notificationsJsVersion . '"></script>' : '')
            . ($accessManager ? '<script defer src="/js/gestionar-accessos.js?v=' . $managerJsVersion . '"></script>' : '')
            . ($paymentLinkAdmin ? '<link rel="stylesheet" href="/css/sif-payment-link-admin.css?v=' . $paymentCssVersion . '">' : '')
            . ($paymentLinkAdmin ? '<script defer src="/js/sif-payment-link-admin.js?v=' . $paymentJsVersion . '"></script>' : '')
            . ($discountPage !== null ? self::discountAssets($discountPage) : '')
            . '</head><body class="' . ($portal ? 'portal-page' : 'auth-page') . ' intra-theme--dev"'
            . ($discountPage !== null
                ? ' data-uc019-actor="' . self::escape($discountPage['actor_scope'])
                    . '" data-uc019-can-write="' . (!empty($discountPage['can_write']) ? '1' : '0') . '"'
                : '') . '>';
        if ($portal) echo $body;
        else echo '<div class="contingut auth-frame"><main class="card auth-card"><header class="card-header"><p class="title fw-bold mb-0">ACCÉS A LA INTRANET <i class="material-icons" aria-hidden="true">login</i></p></header><div class="card-body">' . $body . '</div></main></div>';
        echo '</body></html>';exit;
    }

    /**
     * Keep the protected Developer subpage in the same verified INTRA shell.
     * The caller must complete the SUPERADMIN session/role/ACL checks first.
     * No inline CSS/JS: the page uses the standard same-origin CSP.
     */
    public static function renderAccessManagerPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, true);
    }

    /**
     * Reuse the exact authenticated INTRA DEV chrome, menu and styles for the
     * payment-link page. The calling controller has already checked apartats.
     */
    public static function renderPaymentLinkAdminPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, false, true);
    }

    /** Calling controller has already authenticated and checked apartats. */
    public static function renderDiscountPortal(string $body, array $page): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data: blob:; script-src 'self'; connect-src 'self'; frame-src blob:; object-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, false, false, $page);
    }

    private static function discountAssets(array $page): string
    {
        $html = '';
        $styles = !empty($page['validation_tables'])
            ? ['table.css','table-responsive.css','alumnes-validar-descomptes.css','validar-descomptes-taules.css']
            : ['validar-descomptes.css'];
        if (!empty($page['validation_tables']) && ($page['layout'] ?? '') === 'alternative') {
            $styles[] = 'validar-descomptes-alternatiu.css';
        }
        foreach ($styles as $file) {
            $version = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/' . $file), 0, 12);
            $html .= '<link rel="stylesheet" href="/css/' . $file . '?v=' . $version . '">';
        }
        foreach ([
            'csrf-token-uc116-discount-summary' => 'csrf_summary',
            'csrf-token-validar-descomptes' => 'csrf_usoc',
            'csrf-token-validar-docent-novell' => 'csrf_novice',
            'csrf-token-validation-pending' => 'csrf_pending',
            'csrf-token-validation-lookup' => 'csrf_lookup',
            'csrf-token-validation-evidence' => 'csrf_evidence',
        ] as $name => $key) {
            $html .= '<meta name="' . $name . '" content="' . self::escape((string) ($page[$key] ?? '')) . '">';
        }
        foreach ([
            'summary' => 'uc116-descompte-consulta.js',
            'usoc' => 'uc019-secretaria.js',
            'novice' => 'uc111-secretaria.js',
            'validation_tables' => 'validar-descomptes-taules.js',
        ] as $key => $file) {
            if (!empty($page[$key])) {
                $version = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/' . $file), 0, 12);
                $html .= '<script defer src="/js/' . $file . '?v=' . $version . '"></script>';
            }
        }
        return $html;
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
                    . '</p><p>Els rols i permisos es conserven.</p><a class="button" href="/">Entrar a INTRA DEV</a>');
            }
        }
        self::page('<h1>Prepara el primer accés</h1><p>Compte existent: <strong>meriem_developer</strong>.</p>'
            . '<p>Aquesta operació només assigna una contrasenya al compte si encara és buida. Conserva els rols i permisos.</p>' . $message
            . '<form method="post" action="/preparar-acces-dev.php" autocomplete="off">' . self::csrfField()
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
            $expectedId = is_string($username)
                ? IntranetDevAllowedAccount::expectedId($scope, $username) : null;
            $now = time();$attempt = $_SESSION['dev_login_attempt'] ?? ['count' => 0, 'start' => $now];
            if ($now - $attempt['start'] > 900) $attempt = ['count' => 0, 'start' => $now];
            if ($attempt['count'] >= 5) self::fail('DEV_ACCESS_LOGIN_RETRY_LATER', 429);
            $attempt['count']++;$_SESSION['dev_login_attempt'] = $attempt;
            unset($_SESSION['usuari']);
            if ($expectedId !== null && is_string($password) && strlen($password) <= 64 && $password !== '') {
                $reader = self::intra($scope);
                try {
                    $q = $reader->prepare('SELECT ID,USUARI,PASSWORD FROM usuaris WHERE USUARI=?');$q->bind_param('s', $username);$q->execute();$q->store_result();
                    if ($q->num_rows === 1) {
                        $q->bind_result($id, $actualUsername, $credential);$q->fetch();
                        if ((int) $id === $expectedId
                            && ($actualUsername === $username
                                || ($expectedId !== 17 && strcasecmp($actualUsername, $username) === 0))
                            && is_string($credential) && $credential !== '') {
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
            $name = self::sessionActorName();
            $expectedId = is_string($name)
                ? IntranetDevAllowedAccount::expectedId($scope, $name) : null;
            $selected = false;
            if ($expectedId !== null) {
                $probe = self::intra($scope);
                try {
                    $q = $probe->prepare('SELECT ID,USUARI FROM usuaris WHERE USUARI=?');
                    $q->bind_param('s', $name);$q->execute();$q->store_result();
                    if ($q->num_rows === 1) {
                        $q->bind_result($id, $actualUsername);$q->fetch();
                        $selected = (int) $id === $expectedId && $actualUsername === $name;
                    }
                } finally { $probe->desconectarBD(); }
            }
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
                    if ($q->num_rows === 1) { $q->bind_result($role);$q->fetch();$roles[] = '<span class="rols rol-' . (int) $id . '">' . self::escape((string) $role) . '</span>'; }
                }
            } finally { $reader->desconectarBD(); }
            self::$failureStage = 'HOME_RENDER';
            require_once __DIR__ . '/IntranetDevHome.php';$reader = self::intra($scope);
            try { $body = IntranetDevHome::render($reader, $user, implode('', $roles), self::csrfField()); }
            finally { $reader->desconectarBD(); }
            self::$failureStage = 'PAGE_RENDER';
            self::page($body, true, notificationPage: ($_GET['vista'] ?? '') === 'notificacions');
        }
        unset($_SESSION['usuari']);
        self::page('<h1>INTRA DEV</h1>' . $error . '<form method="post" action="/">' . self::csrfField()
            . '<label>Usuari<input name="username" value="meriem_developer" autocomplete="username" required maxlength="102"></label>'
            . '<label>Contrasenya<input type="password" name="password" autocomplete="current-password" required maxlength="64"></label>'
            . '<button>Entrar</button></form>');
    }

    public static function serve(bool $setup): never
    {
        self::$browserErrors = true;
        self::$failureStage = 'BOOT';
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
                if ($origin !== null && !in_array($origin, ['https://intranet-dev.prisma.cat','https://intranet-dev.prisma.cat:443'], true)) self::fail('DEV_ACCESS_ORIGIN_REJECTED', 403);
            }
            self::$failureStage = 'CONFIGURATION';
            $scope = self::scope();
            self::$failureStage = 'SESSION';
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);self::session();
            if ($method === 'POST') {
                $csrf = $_POST['csrf'] ?? null;
                if (!is_string($csrf) || !hash_equals($_SESSION['dev_csrf'], $csrf)) self::fail('DEV_ACCESS_CSRF_REQUIRED', 403);
            }
            self::$failureStage = 'LOGIN';
            if ($setup) self::setup($scope);
            self::login($scope);
        } catch (Throwable $error) {
            self::logFailure($error);
            $code = $error->getMessage();
            if (preg_match('/^DEV_(?:ACCESS|ACCOUNT)_[A-Z0-9_]+$/D', $code) !== 1) $code = 'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED';
            self::fail($code, in_array($error->getCode(), [400,403,404], true) ? $error->getCode() : 503);
        }
    }

    public static function serveAvatar(): never
    {
        self::$browserErrors = false;
        self::$failureStage = 'AVATAR';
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
            require_once __DIR__ . '/IntranetProfileImages.php';
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            self::session();
            require_once __DIR__ . '/Text.php';
            require_once __DIR__ . '/Usuari.php';
            if (!isset($_SESSION['usuari']) || time() - (int) ($_SESSION['dev_seen_at'] ?? 0) > 1800) {
                self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            }
            $username = self::sessionActorName();
            $expectedId = is_string($username)
                ? IntranetDevAllowedAccount::expectedId($scope, $username) : null;
            $identityOk = false;
            $expectedAvatar = null;
            if ($expectedId !== null) {
                $reader = self::intra($scope);
                try {
                    $q = $reader->prepare('SELECT ID,USUARI,IMG_PERFIL FROM usuaris WHERE USUARI=?');
                    $q->bind_param('s', $username);$q->execute();$q->store_result();
                    if ($q->num_rows === 1) {
                        $q->bind_result($id, $actualUsername, $imageReference);$q->fetch();
                        $identityOk = (int) $id === $expectedId && $actualUsername === $username;
                        if ($identityOk) $expectedAvatar = IntranetProfileImages::approvedFilename($imageReference);
                    }
                } finally { $reader->desconectarBD(); }
            }
            if (!$identityOk) self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            $configOk = false;
            require __DIR__ . '/inc/comprovarSessio.php';
            if (!$configOk) self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            $filename = $_GET['file'] ?? null;
            if (!is_string($filename) || IntranetProfileImages::approvedFilename($filename) !== $filename) {
                self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            }
            if ($expectedAvatar === null || !hash_equals($expectedAvatar, $filename)) self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            $path = IntranetProfileImages::privatePath($filename);
            if ($path === null) self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            if (!IntranetProfileImages::available($filename)) {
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

