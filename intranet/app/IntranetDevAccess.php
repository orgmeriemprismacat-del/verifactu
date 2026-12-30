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
            'pending-refunds' => ['/gestio/devolucions/', '/gestio/devolucions',
                '/facturacio/gestio-devolucions/', '/facturacio/gestio-devolucions'],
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
        if (!IntranetRuntimeEnvironment::load()) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_MISSING', 503);
        }
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) throw new RuntimeException('DEV_ACCESS_ENVIRONMENT_NOT_PREPARED');
        if (!IntranetDevAllowedAccount::validSecondaryConfig($scope)) {
            throw new RuntimeException('DEV_ACCESS_SECONDARY_IDENTITY_INVALID');
        }
        return $scope;
    }

    // PHP's files handler resolves relative paths against the current directory.
    // The public login and private legacy gateways must use the same directory.
    private static function pinSessionStorage(): void
    {
        if (ini_get('session.save_handler') !== 'files') return;
        $configured = (string) ini_get('session.save_path');
        $separator = strrpos($configured, ';');
        $prefix = $separator === false ? '' : substr($configured, 0, $separator + 1);
        $path = $separator === false ? $configured : substr($configured, $separator + 1);
        if ($path === '' || str_starts_with($path, '/')) return;
        $absolute = realpath(dirname(__DIR__) . '/public/' . $path);
        if ($absolute === false || !is_dir($absolute)
            || ini_set('session.save_path', $prefix . $absolute) === false
            || ini_get('session.save_path') !== $prefix . $absolute) {
            throw new RuntimeException('DEV_ACCESS_SESSION_STORAGE_UNAVAILABLE');
        }
    }

    private static function session(): bool
    {
        if (session_status() !== PHP_SESSION_NONE) throw new RuntimeException('DEV_ACCESS_SESSION_ALREADY_STARTED');
        self::pinSessionStorage();
        ini_set('session.use_strict_mode', '1');ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_INTRA_DEV_SESSION');
        session_set_cookie_params(['lifetime' => 0, 'path' => self::BASE_PATH, 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
        if (!session_start()) throw new RuntimeException('DEV_ACCESS_SESSION_UNAVAILABLE');
        $hadToken = self::validCsrfToken($_SESSION['dev_csrf'] ?? null);
        if (!$hadToken) $_SESSION['dev_csrf'] = bin2hex(random_bytes(32));
        return $hadToken;
    }

    private static function validCsrfToken(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    /** Fixed diagnostic codes; a newly generated session token can never authorize
     * an already submitted form. No tokens, credentials or session IDs are logged. */
    private static function csrfFailure(mixed $submitted, mixed $expected, bool $hadToken): ?string
    {
        if (!self::validCsrfToken($submitted)) return 'FORM_TOKEN_MISSING_OR_INVALID';
        if (!$hadToken || !self::validCsrfToken($expected)) return 'SESSION_TOKEN_MISSING';
        return hash_equals($expected, $submitted) ? null : 'TOKEN_MISMATCH';
    }

    /** Only an ordinary sign-in form may receive an HTML recovery page.
     * API clients, setup and logout keep their existing JSON denial. */
    private static function interactiveLoginPost(bool $setup, mixed $uri, mixed $action, mixed $accept): bool
    {
        if ($setup || $action !== null || !is_string($uri) || !is_string($accept)
            || !in_array(parse_url($uri, PHP_URL_PATH), ['/', '/index.php'], true)) return false;
        foreach (explode(',', $accept) as $type) {
            $parts = array_map('trim', explode(';', strtolower($type)));
            if ($parts[0] !== 'text/html') continue;
            $quality = 1.0;
            foreach (array_slice($parts, 1) as $parameter) {
                if (preg_match('/^q\s*=\s*(0(?:\.\d+)?|1(?:\.0+)?)$/D', $parameter, $match) === 1)
                    $quality = (float) $match[1];
            }
            if ($quality > 0) return true;
        }
        return false;
    }

    /** Reject the original POST and offer only a fresh GET. Do not re-submit
     * credentials, change the principal, rotate away a valid token or call login. */
    private static function csrfDenied(string $reason, bool $setup): never
    {
        @error_log('INTRA_DEV_ACCESS_CSRF_DENIED reason=' . $reason . ' route=' . ($setup ? 'setup' : 'login'));
        if (self::interactiveLoginPost($setup, $_SERVER['REQUEST_URI'] ?? null,
                $_POST['action'] ?? null, $_SERVER['HTTP_ACCEPT'] ?? null)) {
            http_response_code(403);
            self::page('<h1>INTRA DEV</h1><p class="error" role="alert">'
                . 'La sessió del formulari ha caducat o ha canviat. No s’ha comprovat la contrasenya.</p>'
                . '<p><a class="btn btn-primary" href="/">Torna a iniciar sessió</a></p>'
                . '<p class="small text-muted">DEV_ACCESS_CSRF_REQUIRED</p>');
        }
        self::fail('DEV_ACCESS_CSRF_REQUIRED', 403);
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

    /**
     * The same current-identity authority for all DEV browser routes. The login's
     * session is never recreated from an HTTP identity or a role supplied by the
     * browser. An expired, absent, malformed or revoked principal fails closed.
     * The only credential verifier remains the reviewed common bootstrap.
     */
    private static function currentIdentity(array $scope, string &$stage, int &$status): ?array
    {
        $status = 401;
        $stage = 'SESSION_INACTIVE';
        if (session_status() !== PHP_SESSION_ACTIVE || session_name() !== 'PRISMA_INTRA_DEV_SESSION') return null;
        $stage = 'SESSION_PRINCIPAL_MISSING';
        if (!isset($_SESSION['usuari'])) return null;
        $stage = 'SESSION_TIMESTAMP';
        $seen = $_SESSION['dev_seen_at'] ?? null;
        if (!is_int($seen) || $seen <= 0 || $seen > time()) return null;
        $stage = 'SESSION_EXPIRED';
        if (time() - $seen > 1800) return null;
        $stage = 'SESSION_PRINCIPAL_INVALID';
        $name = self::sessionActorName();
        if ($name === null) return null;
        $stage = 'SESSION_ACCOUNT_NOT_ALLOWED';
        $expectedId = IntranetDevAllowedAccount::expectedId($scope, $name);
        if ($expectedId === null) return null;

        $stage = 'SESSION_ACCOUNT_LOOKUP';
        $status = 503;
        $probe = self::intra($scope);
        try {
            $q = $probe->prepare('SELECT ID,USUARI,NOM,COGNOMS FROM usuaris WHERE USUARI=?');
            $q->bind_param('s', $name);
            if (!$q->execute() || !$q->store_result()) return null;
            $stage = 'SESSION_ACCOUNT_MISMATCH';
            $status = 401;
            if ($q->num_rows !== 1) return null;
            $q->bind_result($id, $actualUsername, $firstName, $lastName);
            if (!$q->fetch() || (int) $id !== $expectedId || $actualUsername !== $name) return null;
            $operatorName = trim((string) $firstName . ' ' . (string) $lastName);
        } finally { $probe->desconectarBD(); }

        return ['username' => $name, 'operator_name' => $operatorName];
    }

    /** Called only by the common bootstrap, never by browser parameters. */
    public static function prepareBrowserSession(string &$stage, int &$status): ?array
    {
        $stage = 'SESSION_SCOPE';
        $status = 503;
        if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
            || (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
                && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443')) {
            $status = 401;
            return null;
        }
        $scope = self::scope();
        $stage = 'SESSION_START';
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        if (session_status() === PHP_SESSION_NONE) self::session();
        return self::currentIdentity($scope, $stage, $status);
    }

    /** Home and FAC044 consume exactly the same bootstrap as other pages. */
    private static function currentSession(array $scope, string &$stage, int &$status, ?Throwable &$bootstrapError): ?array
    {
        $stage = 'SESSION_BOOTSTRAP';
        $configOk = false;
        $level = ob_get_level();
        ob_start();
        try {
            require __DIR__ . '/inc/comprovarSessio.php';
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        if (!$configOk) {
            $stage = $intraSessionStage ?? 'SESSION_BOOTSTRAP';
            $status = ($intraSessionFailureStatus ?? 401) === 503 ? 503 : 401;
            $bootstrapError = $intraSessionError ?? null;
            return null;
        }
        $stage = 'SESSION_ACTOR';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        $status = 200;
        return ['user' => $user, 'operator_name' => $intraSessionDevIdentity['operator_name']];
    }

    /** FAC044 uses the identical private scope, cookie and current-session
     * validation as the DEV home. Business ACL/CSRF are checked by the caller. */
    public static function authenticatePendingRefundPage(string &$stage, ?Throwable &$bootstrapError): array
    {
        $stage = 'SESSION_SCOPE';
        self::assertDevLocation('pending-refunds');
        if (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
            && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443') {
            throw new RuntimeException('DEV_ACCESS_HTTPS_REQUIRED', 403);
        }
        $scope = self::scope();
        $stage = 'SESSION_START';
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::session();
        $status = 401;
        $authenticated = self::currentSession($scope, $stage, $status, $bootstrapError);
        if ($authenticated === null) throw new RuntimeException('Session required', $status);
        return $authenticated;
    }

    private static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::escape($_SESSION['dev_csrf']) . '">';
    }
    private static function escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function page(string $body, bool $portal = false, bool $accessManager = false, bool $paymentLinkAdmin = false, ?array $discountPage = null, bool $notificationPage = false, bool $studentCountPage = false, bool $duplicatesPage = false, bool $courseOutcomePage = false, bool $educationReports = false, bool $courseStatusPage = false, bool $courseDetailPage = false, bool $manualInvoicePage = false, bool $defaulters = false, bool $tpvAnalyzer = false, bool $uc004Page = false, bool $pendingRefundPage = false, bool $finalClaims = false, bool $noticePage = false, ?string $allNoticeCsrf = null): never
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
        // Discount, manual invoice and UC004 renderers already declare their
        // same-origin API and scoped document-frame policy. Do not replace it
        // with the generic notification CSP when loading the shared inbox.
        if ($notificationsEnabled && $discountPage === null && !$manualInvoicePage && !$uc004Page) {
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
        $title = match (true) {
            $finalClaims => 'Reclamació final de pagament',
            $pendingRefundPage => 'Gestió de devolucions',
            $uc004Page => 'Generar factura abans de pagar',
            $tpvAnalyzer => 'Analitzador TPV',
            $defaulters => 'Control de morosos',
            $manualInvoicePage => 'Crear factura manual',
            $courseDetailPage => 'Consulta del curs',
            $courseStatusPage => 'Estat dels cursos',
            $courseOutcomePage => 'Curs superat / no superat',
            $allNoticeCsrf !== null => 'Avís cursos pendents (tots)',
            $noticePage => 'Avís de cursos pendents',
            $duplicatesPage => 'Duplicats',
            $studentCountPage => 'Nombre d’alumnes',
            $notificationPage => 'Notificacions',
            $paymentLinkAdmin => 'Anul·lar enllaç de pagament',
            $discountPage !== null && !empty($discountPage['history']) => 'Històric de validació de descomptes',
            $discountPage !== null && ($discountPage['layout'] ?? '') === 'alternative' => 'Validar descomptes · alternativa',
            $discountPage !== null => 'Validar descomptes',
            $accessManager => 'Gestionar accessos',
            $portal && $educationReports => 'Informes Educació',
            $portal => 'Inici',
            default => 'Accés',
        };
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . self::escape($title) . ' | Intranet DEV</title>'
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
            . '<script defer src="/js/intra-dev-shell.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/intra-dev-shell.js'), 0, 12) . '"></script>'
            . ($notificationsEnabled ? '<script defer src="/js/notificacions.js?v=' . $notificationsJsVersion . '"></script>' : '')
            . ($accessManager ? '<script defer src="/js/gestionar-accessos.js?v=' . $managerJsVersion . '"></script>' : '')
            . ($paymentLinkAdmin ? '<link rel="stylesheet" href="/css/sif-payment-link-admin.css?v=' . $paymentCssVersion . '">' : '')
            . ($paymentLinkAdmin ? '<script defer src="/js/sif-payment-link-admin.js?v=' . $paymentJsVersion . '"></script>' : '')
            . ($allNoticeCsrf !== null ? '<meta name="avis-csrf" content="' . self::escape($allNoticeCsrf) . '">'
                . '<link rel="stylesheet" href="/css/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.css?v=20261230d">'
                . '<script defer src="/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js?v=20261230g"></script>' : '')
            . ($noticePage ? '<link rel="stylesheet" href="/css/intra-pending-notice.css?v=20261230h"><script defer src="/js/intra-pending-notice.js?v=20261229"></script><script defer src="/js/intra-pending-notice-list.js?v=20261230j"></script>' : '')
            . ($duplicatesPage ? '<link rel="stylesheet" href="/css/cursos-previ-inici-cursos-duplicats.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/cursos-previ-inici-cursos-duplicats.css'), 0, 12) . '">' : '')
            . ($educationReports ? '<link rel="stylesheet" href="/css/cursos-ultimes-tasques-fer-informes-educacio.css?v='
                . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/cursos-ultimes-tasques-fer-informes-educacio.css'), 0, 12) . '">'
                . '<script defer src="/js/cursos-ultimes-tasques-fer-informes-educacio.js?v='
                . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/cursos-ultimes-tasques-fer-informes-educacio.js'), 0, 12) . '"></script>' : '')
            . ($manualInvoicePage ? '<link rel="stylesheet" href="/css/facturacio-crear-factura-manual.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/facturacio-crear-factura-manual.css'), 0, 12) . '">' : '')
            . ($uc004Page ? '<link rel="stylesheet" href="/css/alumnes-genera-factura-abans-pagar.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/alumnes-genera-factura-abans-pagar.css'), 0, 12) . '">' : '')
            . (($manualInvoicePage || $uc004Page) ? '<script defer src="/js/prisma-fiscal-province.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/prisma-fiscal-province.js'), 0, 12) . '"></script>' : '')
            . ($manualInvoicePage ? '<script defer src="/js/facturacio-crear-factura-manual.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/facturacio-crear-factura-manual.js'), 0, 12) . '"></script>' : '')
            . ($uc004Page ? '<script defer src="/assets/vendor/jquery-3.6.1.min.js"></script>' : '')
            . ($uc004Page ? '<script defer src="/js/alumnes-genera-factura-abans-pagar.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/alumnes-genera-factura-abans-pagar.js'), 0, 12) . '"></script>' : '')
            . ($discountPage !== null ? self::discountAssets($discountPage) : '')
            . ($studentCountPage ? '<link rel="stylesheet" href="/css/dades-nombre-alumnes.css"><script defer src="/js/dades-nombre-alumnes.js"></script>' : '')
            . ($courseStatusPage ? '<link rel="stylesheet" href="/css/cursos-previ-inici-cursos-estat-cursos.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/cursos-previ-inici-cursos-estat-cursos.css'), 0, 12) . '"><script defer src="/js/cursos-previ-inici-cursos-estat-cursos.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/cursos-previ-inici-cursos-estat-cursos.js'), 0, 12) . '"></script>' : '')
            . ($courseDetailPage ? '<link rel="stylesheet" href="/css/curs-mostrar-curs.css"><script defer src="/js/curs-mostrar-curs.js"></script>' : '')
            . ($courseOutcomePage ? '<link rel="stylesheet" href="/css/cursos-fi-cursos-curs-superat-no-superat.css"><script defer src="/js/cursos-fi-cursos-curs-superat-no-superat.js"></script>' : '')
            . ($defaulters ? '<link rel="stylesheet" href="/css/facturacio-control-morosos.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/facturacio-control-morosos.css'), 0, 12) . '"><script defer src="/js/uc012-claim-batch-result.js"></script><script defer src="/js/uc012-defaulter-batch.js"></script><script defer src="/js/facturacio-control-morosos.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/facturacio-control-morosos.js'), 0, 12) . '"></script>' : '')
            . ($finalClaims ? '<link rel="stylesheet" href="/css/facturacio-reclamacio-final.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/facturacio-reclamacio-final.css'), 0, 12) . '"><script defer src="/js/facturacio-reclamacio-final.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/facturacio-reclamacio-final.js'), 0, 12) . '"></script>' : '')
            . ($tpvAnalyzer ? '<link rel="stylesheet" href="/css/facturacio-analitzador-tpv.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/facturacio-analitzador-tpv.css'), 0, 12) . '">' : '')
            . ($tpvAnalyzer ? '<script defer src="/js/facturacio-analitzador-tpv.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/facturacio-analitzador-tpv.js'), 0, 12) . '"></script>' : '')
            . ($pendingRefundPage ? '<link rel="stylesheet" href="/css/gestio-devolucions.css?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/css/gestio-devolucions.css'), 0, 12) . '">' : '')
            . ($pendingRefundPage ? '<script defer src="/js/gestio-devolucions.js?v=' . substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/gestio-devolucions.js'), 0, 12) . '"></script>' : '')
            . '</head><body class="' . ($portal ? 'portal-page' : 'auth-page') . ' intra-theme--dev' . ($pendingRefundPage ? ' refund-portal' : '') . '"'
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

    /** Only the exact authorized INTRA page can enter this shell, with no fiscal writer. */
    public static function renderManualInvoicePortal(string $body): never
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; frame-src blob:; object-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, manualInvoicePage: true);
    }

    /** Calling controller has already authenticated and checked apartats. */
    public static function renderDiscountPortal(string $body, array $page): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data: blob:; script-src 'self'; connect-src 'self'; frame-src blob:; object-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, false, false, $page);
    }

    public static function renderStudentCountPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, studentCountPage: true);
    }

    /** CUR-012/013: authenticated notice list and guarded actions. */
    public static function renderNoticePortal(string $body, ?string $allNoticeCsrf = null): never
    {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, noticePage: $allNoticeCsrf === null, allNoticeCsrf: $allNoticeCsrf);
    }

    /** CUR-011: caller has checked the exact route READ permission. */
    public static function renderDuplicatesPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, duplicatesPage: true);
    }

    /** CUR-010: caller has checked the exact apartats READ permission. */
    public static function renderCourseDetailPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, courseDetailPage: true);
    }

    public static function renderCourseStatusPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, courseStatusPage: true);
    }

    public static function renderCourseOutcomePortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, true, courseOutcomePage: true);
    }

    /** CUR-026: authenticated private controller supplies a verified exact apartats route. */
    public static function renderEducationReportsPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, educationReports: true);
    }

    public static function renderDefaulterPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal:true, defaulters:true);
    }

    public static function renderFinalClaimPortal(string $body): never
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal:true, finalClaims:true);
    }

    /** FAC-001: reuse the authenticated shell with an already authorized route. */
    public static function renderTpvAnalyzerPortal(string $body): never
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, tpvAnalyzer: true);
    }

    /** An expired or rejected browser session must not strand the operator on
     * an opaque 401. This is the unauthenticated login shell, not the portal. */
    public static function renderPendingRefundSessionRequired(string $diagnostic): never
    {
        http_response_code(401);
        self::page('<h1>Gestió de devolucions</h1>'
            . '<p>La sessió ha caducat o no s’ha pogut validar. Torna a iniciar sessió abans de continuar.</p>'
            . '<p>Si estaves tramitant un retorn, comprova l’expedient i l’historial abans de repetir cap acció.</p>'
            . '<a class="button" href="/">Tornar a l’accés d’INTRA DEV</a>'
            . '<p><small>Diagnòstic: ' . self::escape($diagnostic) . '</small></p>');
    }

    public static function renderPendingRefundPortal(string $body): never
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data: blob:; script-src 'self'; connect-src 'self'; frame-src blob:; object-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, pendingRefundPage: true);
    }

    public static function renderUc004Portal(string $body): never
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self' data:; script-src 'self'; connect-src 'self'; frame-src 'self' blob:; object-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        self::page($body, portal: true, uc004Page: true);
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

    /** DEV login diagnostics: only fixed identifiers; never log DSNs, values or exception text. */
    private static function connectLoginReader(InvoiceReadDatabaseConnection $reader, string $prefix): void
    {
        $missing = [];
        foreach (['DSN', 'USER', 'PASSWORD'] as $suffix) {
            $name = $prefix . '_' . $suffix;
            $value = getenv($name);
            if ($value === false || $value === '') $missing[] = $name;
        }
        if ($missing !== []) {
            @error_log('INTRA_DEV_DATABASE_REQUIRED_KEYS_MISSING names=' . implode(',', $missing));
            throw new RuntimeException('DEV_ACCESS_DATABASE_CONFIGURATION_INCOMPLETE', 503);
        }
        try {
            $reader->connectarBD();
        } catch (Throwable $error) {
            $reason = match ($error->getMessage()) {
                'Connexio de lectura no preparada per aquest entorn',
                'DSN de lectura invalid',
                'Opcio de connexio de lectura no admesa',
                'Connexio de lectura fora de la frontera autoritzada' => 'CONFIGURATION_INVALID',
                default => 'CONNECTION_FAILED',
            };
            @error_log('INTRA_DEV_DATABASE_' . $reason . ' prefix=' . $prefix);
            throw new RuntimeException('DEV_ACCESS_DATABASE_' . $reason, 503, $error);
        }
    }

    /** Map only loader-owned, fixed diagnostic codes; unknown exceptions remain redacted. */
    private static function accessErrorCode(Throwable $error, string $stage): string
    {
        $message = $error->getMessage();
        $runtimeCodes = [
            'INTRA_RUNTIME_PRIVATE_PATH_INVALID', 'INTRA_RUNTIME_PRIVATE_FILE_MISSING',
            'INTRA_RUNTIME_PRIVATE_FILE_UNREADABLE', 'INTRA_RUNTIME_WEBROOT_UNKNOWN',
            'INTRA_RUNTIME_FILE_MUST_BE_PRIVATE', 'INTRA_RUNTIME_PATH_CHANGED',
            'INTRA_RUNTIME_LOAD_UNAVAILABLE', 'INTRA_RUNTIME_KEYS_DUPLICATED',
            'INTRA_RUNTIME_INI_INVALID', 'INTRA_RUNTIME_VALUE_INVALID',
            'INTRA_RUNTIME_REQUIRED_KEY_MISSING', 'INTRA_RUNTIME_DEV_FILE_REQUIRED',
            'INTRA_RUNTIME_ENVIRONMENT_CONFLICT', 'INTRA_RUNTIME_EXPORT_FAILED',
        ];
        if (in_array($message, $runtimeCodes, true)) {
            @error_log('INTRA_DEV_ACCESS_FAILURE stage=' . $stage . ' code=' . $message);
            return 'DEV_ACCESS_' . substr($message, strlen('INTRA_'));
        }
        if (preg_match('/^DEV_(?:ACCESS|ACCOUNT)_[A-Z0-9_]+$/D', $message) === 1) {
            @error_log('INTRA_DEV_ACCESS_FAILURE stage=' . $stage . ' code=' . $message);
            return $message;
        }
        // Never expose or log a raw Throwable message (SQL, credentials, paths).
        @error_log('INTRA_DEV_ACCESS_FAILURE stage=' . $stage . ' code=UNCLASSIFIED');
        return 'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED';
    }

    private static function webKey(): string
    {
        require_once __DIR__ . '/ConnexioWeb.php';$reader = new ConnexioWeb();
        try {
            self::connectLoginReader($reader, 'SIF_LEGACY_DB');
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
            self::connectLoginReader($reader, 'SIF_LEGACY_INTRANET_DB');$q = $reader->prepare('SELECT DATABASE(),@@server_uuid');$q->execute();$q->bind_result($database, $uuid);$q->fetch();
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

    // Keep the existing five-denial / fifteen-minute policy. Only a completed
    // credential decision may consume an attempt; infrastructure failures must
    // neither consume nor clear the budget. The PHP session lock serializes it.
    private const LOGIN_ATTEMPT_LIMIT = 5;
    private const LOGIN_ATTEMPT_WINDOW = 900;

    private static function loginAttempt(mixed $value, int $now): array
    {
        if ($value === null) return ['count' => 0, 'start' => $now];
        if (!is_array($value) || !is_int($value['count'] ?? null)
            || $value['count'] < 0 || !is_int($value['start'] ?? null)
            || $value['start'] <= 0 || $value['start'] > $now) {
            throw new RuntimeException('DEV_ACCESS_LOGIN_ATTEMPT_STATE_INVALID', 503);
        }
        if ($now - $value['start'] >= self::LOGIN_ATTEMPT_WINDOW) {
            return ['count' => 0, 'start' => $now];
        }
        return $value;
    }

    private static function loginRetryAfter(array $attempt, int $now): int
    {
        return $attempt['count'] >= self::LOGIN_ATTEMPT_LIMIT
            ? max(0, self::LOGIN_ATTEMPT_WINDOW - ($now - $attempt['start'])) : 0;
    }

    private static function recordLoginDenial(array $attempt, string $reason): void
    {
        $attempt['count']++;
        $_SESSION['dev_login_attempt'] = $attempt;
        // Only fixed codes; never log username, password, encrypted container or key.
        @error_log('INTRA_DEV_LOGIN_DENIED reason=' . $reason . ' attempts=' . $attempt['count']);
    }

    private static function login(array $scope): never
    {
        require_once __DIR__ . '/Text.php';require_once __DIR__ . '/Usuari.php';
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (($_POST['action'] ?? '') === 'logout') {
                // Logout must not bypass or clear the credential retry budget.
                $attempt = $_SESSION['dev_login_attempt'] ?? null;
                $_SESSION = [];
                if ($attempt !== null) $_SESSION['dev_login_attempt'] = $attempt;
                if (!session_regenerate_id(true) || !session_write_close()) {
                    throw new RuntimeException('DEV_ACCESS_SESSION_UNAVAILABLE');
                }
                header('Location: ' . self::BASE_PATH, true, 303);exit;
            }
            $username = $_POST['username'] ?? null;$password = $_POST['password'] ?? null;
            $expectedId = is_string($username)
                ? IntranetDevAllowedAccount::expectedId($scope, $username) : null;
            $now = time();
            $attempt = self::loginAttempt($_SESSION['dev_login_attempt'] ?? null, $now);
            $retryAfter = self::loginRetryAfter($attempt, $now);
            if ($retryAfter > 0) {
                header('Retry-After: ' . $retryAfter);
                @error_log('INTRA_DEV_LOGIN_THROTTLED retry_after=' . $retryAfter);
                self::fail('DEV_ACCESS_LOGIN_RETRY_LATER', 429);
            }
            unset($_SESSION['usuari'], $_SESSION['dev_seen_at']);
            $denial = 'INPUT_OR_ACCOUNT_NOT_ALLOWED';
            $authenticatedCredential = null;
            $authenticatedUsername = null;
            if ($expectedId !== null && is_string($password) && strlen($password) <= 64 && $password !== '') {
                $reader = self::intra($scope);
                try {
                    $q = $reader->prepare('SELECT ID,USUARI,PASSWORD FROM usuaris WHERE USUARI=?');
                    $q->bind_param('s', $username);
                    if (!$q->execute() || !$q->store_result()) {
                        throw new RuntimeException('DEV_ACCESS_LOGIN_ACCOUNT_QUERY_FAILED', 503);
                    }
                    $denial = 'ACCOUNT_NOT_UNIQUE';
                    if ($q->num_rows === 1) {
                        $q->bind_result($id, $actualUsername, $credential);
                        if (!$q->fetch()) throw new RuntimeException('DEV_ACCESS_LOGIN_ACCOUNT_FETCH_FAILED', 503);
                        $denial = 'ACCOUNT_IDENTITY_MISMATCH';
                        if ((int) $id === $expectedId
                            && ($actualUsername === $username
                                || ($expectedId !== 17 && strcasecmp($actualUsername, $username) === 0))) {
                            $denial = 'CREDENTIAL_NOT_CONFIGURED';
                            if (is_string($credential) && $credential !== '') {
                                $plain = self::decrypt($credential, self::webKey());
                                $denial = $plain === null ? 'CREDENTIAL_FORMAT_OR_KEY_INVALID' : 'CREDENTIAL_MISMATCH';
                                if ($plain !== null && hash_equals($plain, $password)) {
                                    $authenticatedCredential = $credential;
                                    $authenticatedUsername = $actualUsername;
                                }
                            }
                        }
                    }
                } finally { $reader->desconectarBD(); }
            }
            // Only establish the session after the reader completed and closed.
            if ($authenticatedCredential !== null && $authenticatedUsername !== null) {
                if (!session_regenerate_id(true)) throw new RuntimeException('DEV_ACCESS_SESSION_UNAVAILABLE');
                $user = new Usuari();$user->setUsuari($authenticatedUsername);$user->setHashPass($authenticatedCredential);
                $_SESSION['usuari'] = serialize($user);$_SESSION['dev_seen_at'] = $now;
                $_SESSION['dev_csrf'] = bin2hex(random_bytes(32));
                unset($_SESSION['dev_login_attempt']);
                if (!session_write_close()) throw new RuntimeException('DEV_ACCESS_SESSION_UNAVAILABLE');
                header('Location: ' . self::BASE_PATH, true, 303);exit;
            }
            self::recordLoginDenial($attempt, $denial);
            http_response_code(401);$error = '<p class="error">No s’ha pogut iniciar la sessió amb aquestes credencials.</p>';
        }
        $stage = 'SESSION_PRINCIPAL';
        $status = 401;
        $bootstrapError = null;
        $authenticated = self::currentSession($scope, $stage, $status, $bootstrapError);
        if ($authenticated !== null) {
            $_SESSION['dev_seen_at'] = time();$user = $authenticated['user'];
            $roles = [];$reader = self::intra($scope);
            try {
                foreach ($user->getRols() as $id) {
                    if (!is_string($id) || preg_match('/^(?:0|[1-9][0-9]*)$/D', $id) !== 1) continue;
                    $q = $reader->prepare('SELECT ROL FROM rols WHERE ID=?');$q->bind_param('s', $id);$q->execute();$q->store_result();
                    if ($q->num_rows === 1) { $q->bind_result($role);$q->fetch();$roles[] = '<span class="rols rol-' . (int) $id . '">' . self::escape((string) $role) . '</span>'; }
                }
            } finally { $reader->desconectarBD(); }
            require_once __DIR__ . '/IntranetDevHome.php';$reader = self::intra($scope);
            try { $body = IntranetDevHome::render($reader, $user, implode('', $roles), self::csrfField()); }
            finally { $reader->desconectarBD(); }
            self::page($body, true, notificationPage: ($_GET['vista'] ?? '') === 'notificacions');
        }
        if ($status === 503) {
            // A temporary backend failure is not an expired or invalid session.
            // Keep the principal for revalidation on the next request, but deny
            // this request and never render an authenticated page.
            @error_log('INTRA_DEV_SESSION_REVALIDATION_UNAVAILABLE stage=' . $stage);
            if ($bootstrapError !== null) self::accessErrorCode($bootstrapError, $stage);
            self::fail('DEV_ACCESS_SESSION_REVALIDATION_UNAVAILABLE', 503);
        }
        unset($_SESSION['usuari'], $_SESSION['dev_seen_at']);
        $retryAfter = self::loginRetryAfter(
            self::loginAttempt($_SESSION['dev_login_attempt'] ?? null, time()), time()
        );
        if ($retryAfter > 0) {
            $error .= '<p class="error">Massa intents. Torna-ho a provar d’aquí a '
                . (int) ceil($retryAfter / 60) . ' minuts.</p>';
        }
        self::page('<h1>INTRA DEV</h1>' . $error . '<form method="post" action="/">' . self::csrfField()
            . '<label>Usuari<input name="username" value="meriem_developer" autocomplete="username" required maxlength="102"></label>'
            . '<label>Contrasenya<input type="password" name="password" autocomplete="current-password" required maxlength="64"></label>'
            . '<button>Entrar</button></form>');
    }

    public static function serve(bool $setup): never
    {
        header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        $stage = 'request';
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
            $stage = 'scope';
            $scope = self::scope();
            $stage = 'session';
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);$hadToken = self::session();
            if ($method === 'POST') {
                $csrfFailure = self::csrfFailure($_POST['csrf'] ?? null, $_SESSION['dev_csrf'], $hadToken);
                if ($csrfFailure !== null) self::csrfDenied($csrfFailure, $setup);
            }
            $stage = $setup ? 'setup' : 'login';
            if ($setup) self::setup($scope);
            self::login($scope);
        } catch (Throwable $error) {
            $code = self::accessErrorCode($error, $stage);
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

