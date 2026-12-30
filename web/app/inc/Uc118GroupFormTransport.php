<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * UC-118: GRUP browser previews with personal data are POST-only.
 * This helper never writes a registration, creates an IDPAG or opens a DB.
 * The same session CSRF is carried into the final reviewed enrollment POST.
 */
final class Uc118GroupFormTransport
{
    public static function issueToken(): string
    {
        self::startSession();
        $token = $_SESSION['group_enrollment_csrf'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['group_enrollment_csrf'] = $token;
        }
        return $token;
    }

    public static function authorizePreview(array $expectedFields): array
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/html; charset=utf-8');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            self::reject(405);
        }

        self::startSession();
        require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
        try {
            PublicWebMutationAuthorization::assertSameOriginAjax();
        } catch (Throwable) {
            self::reject(403);
        }

        if (!self::validPayload($_POST, $_GET, $_SESSION, $expectedFields)) {
            self::reject(403);
        }
        $payload = $_POST;
        if (array_key_exists('codi', $payload)) {
            // The legacy course card ID is lowercase for CSS, but academic
            // scope and the signed UC091 quote must use the canonical code.
            try {
                $payload['codi'] = self::canonicalCourseCode($payload['codi']);
            } catch (InvalidArgumentException) {
                self::reject(403);
            }
        }
        return $payload;
    }

    /** Canonicalize before session/GET quote/POST, never after HMAC sealing. */
    public static function canonicalCourseCode(string $raw): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $raw) !== 1) {
            throw new InvalidArgumentException('UC118_GROUP_COURSE_CODE_INVALID');
        }
        return strtoupper($raw);
    }

    /** Pure payload rule, used by the release tests; no session or network access. */
    public static function validPayload(
        array $post, array $get, array $session, array $expectedFields
    ): bool {
        if ($get !== [] || $expectedFields === [] ||
            count($expectedFields) !== count(array_unique($expectedFields))) {
            return false;
        }
        $expected = [...$expectedFields, 'csrf_token'];
        sort($expected, SORT_STRING);
        $actual = array_keys($post);
        sort($actual, SORT_STRING);
        if ($actual !== $expected) return false;
        $token = $session['group_enrollment_csrf'] ?? null;
        $given = $post['csrf_token'] ?? null;
        if (!is_string($token) || !is_string($given) ||
            preg_match('/^[a-f0-9]{64}$/D', $token) !== 1 ||
            !hash_equals($token, $given)) return false;

        $bytes = 0;
        foreach ($post as $name => $value) {
            if (!is_string($name) || !is_string($value) || strlen($value) > 2048) {
                return false;
            }
            $bytes += strlen($name) + strlen($value);
            if ($bytes > 10000) return false;
        }
        return true;
    }

    // Dedicated UC118 slot: historical catalogue/preview code can still assign
    // descompteGrup, but cannot overwrite an active UC118 draft. Read an old
    // session only until its first successful write on this release.
    private const DRAFT_SLOT = 'uc118_group_enrollment_draft_v2';

    public static function readDraft(array $session): ?string
    {
        $state = array_key_exists(self::DRAFT_SLOT, $session)
            ? $session[self::DRAFT_SLOT] : ($session['descompteGrup'] ?? null);
        return is_string($state) && $state !== '' ? $state : null;
    }

    public static function writeDraft(array &$session, ?string $state): void
    {
        $session[self::DRAFT_SLOT] = $state;
        unset($session['descompteGrup']);
    }

    public static function persistDraft(string $state): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC118_GROUP_SESSION_SAVE_FAILED');
        }
        self::writeDraft($_SESSION, $state);
        if (!session_write_close()) {
            throw new RuntimeException('UC118_GROUP_SESSION_SAVE_FAILED');
        }
    }

    private static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        if (session_status() !== PHP_SESSION_NONE) self::reject(503);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        if (!session_start()) self::reject(503);
    }

    private static function reject(int $status): never
    {
        http_response_code($status);
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/plain; charset=utf-8');
        exit('Sol·licitud de grup no disponible.');
    }
}
