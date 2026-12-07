<?php
declare(strict_types=1);

/**
 * Narrow authenticated, CSRF-verified student-read boundary for the DEV tree.
 * No legacy intranet session object or implicit browser roles. Every caller
 * must additionally use the server-side business authorization.
 */
final class DevStudentAjaxReadContext
{
    public static function open(string $flag, string $endpoint): array
    {
        if (getenv($flag) !== '1') throw new RuntimeException('FEATURE_NOT_READY', 503);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
        }
        if (($_SERVER['HTTP_HOST'] ?? '') !== 'intranet-dev.prisma.cat'
            && ($_SERVER['HTTP_HOST'] ?? '') !== 'intranet-dev.prisma.cat:443') {
            throw new RuntimeException('HOST_NOT_ALLOWED', 403);
        }
        if (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) !== '/ajax/alumnes/' . $endpoint) {
            throw new RuntimeException('PATH_NOT_ALLOWED', 403);
        }
        if (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
            && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443') {
            throw new RuntimeException('HTTPS_REQUIRED', 403);
        }
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest'
            || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
            throw new RuntimeException('AJAX_REQUEST_REQUIRED', 403);
        }
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if (($origin === '' && $referer === '')
            || ($origin !== '' && $origin !== 'https://intranet-dev.prisma.cat')
            || ($referer !== '' && preg_match('~^https://intranet-dev\.prisma\.cat/[^#]*$~D', $referer) !== 1)) {
            throw new RuntimeException('SAME_ORIGIN_REQUIRED', 403);
        }

        $intranetRoot = dirname(__DIR__);
        $configOk = false;
        $level = ob_get_level();
        ob_start();
        try {
            require $intranetRoot . '/app/inc/comprovarSessio.php';
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        if ($configOk !== true || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('RECHECKED_SESSION_REQUIRED', 401);
        }
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrfToken'] ?? null);
        $expected = $_SESSION['csrf_alumnes_lifecycle'] ?? null;
        if (!is_string($csrf) || !is_string($expected)
            || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || !hash_equals($expected, $csrf)) {
            throw new RuntimeException('STUDENT_CSRF_REQUIRED', 403);
        }
        require_once $intranetRoot . '/app/LegacyInvoiceReadAuthorization.php';
        require_once $intranetRoot . '/app/SifAuthenticatedActor.php';
        $user = @unserialize($_SESSION['usuari'], ['allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64]);
        if (!$user instanceof Usuari) throw new RuntimeException('INVALID_PRINCIPAL', 401);
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/');
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        return [$user, $actor, $roles];
    }

    public static function id(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) !== 1
            || (float) $value > 2147483647) {
            throw new InvalidArgumentException('INVALID_ENROLLMENT_ID', 422);
        }
        return (int) $value;
    }

    public static function send(array $response, int $status = 200): void
    {
        $allowed = [200, 400, 401, 403, 404, 405, 409, 413, 415, 422, 429, 502, 503];
        http_response_code(in_array($status, $allowed, true) ? $status : 502);
        echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function upstream(array $response): void
    {
        $status = (int) ($response['_http_status'] ?? 0);
        unset($response['_http_status']);
        if ($status < 200 || $status >= 500) {
            self::send(['ok'=>false,'error'=>'SIF_READ_UNAVAILABLE'], 502);
            return;
        }
        self::send($response, $status);
    }

    public static function error(Throwable $error): void
    {
        $code = (int) $error->getCode();
        $status = in_array($code, [400,401,403,404,405,409,413,415,422,429,502,503], true) ? $code : 503;
        self::send(['ok'=>false,'error'=>$status >= 500 ? 'STUDENT_READ_UNAVAILABLE' : $error->getMessage()], $status);
    }

    public static function jsonBody(): array
    {
        if (!str_starts_with(strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])), 'application/json')) {
            throw new RuntimeException('JSON_REQUIRED', 415);
        }
        $raw = file_get_contents('php://input', false, null, 0, 16385);
        if (!is_string($raw) || strlen($raw) > 16384) throw new RuntimeException('BODY_TOO_LARGE', 413);
        try { $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('INVALID_JSON', 400); }
        if (!is_array($data) || array_is_list($data)) throw new RuntimeException('JSON_OBJECT_REQUIRED', 400);
        return $data;
    }
}
