<?php
declare(strict_types=1);

/**
 * Non-payment, session-bound confirmation of a successfully stored UC020b
 * document. A request token, file, student identity or payment link must
 * NEVER be placed in a URL, session cookie or browser storage.
 */
final class Uc020bPendingConfirmationSession
{
    public const PATH = '/inscripcions/confirmacio-pendent/';
    private const NAME = 'PRISMA_UC020B';
    private const LIFETIME = 1800;

    private static function open(): void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || ($_SERVER['HTTPS'] ?? '') === 'off') {
            throw new RuntimeException('UC020B_CONFIRMATION_ENV_INVALID', 503);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (session_name() !== self::NAME) {
                throw new RuntimeException('UC020B_CONFIRMATION_SESSION_CONFLICT', 503);
            }
            return;
        }
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new RuntimeException('UC020B_CONFIRMATION_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => self::PATH, 'domain' => '',
            'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new RuntimeException('UC020B_CONFIRMATION_SESSION_UNAVAILABLE', 503);
        }
    }

    public static function grant(int $idInsc, string $notificationStatus): void
    {
        if ($idInsc < 1) {
            throw new RuntimeException('UC020B_CONFIRMATION_ID_INVALID', 503);
        }
        self::open();
        $_SESSION['uc020b_document_ready'] = [
            'id_insc' => $idInsc,
            'status' => 'PENDING_REVIEW',
            'notice' => in_array($notificationStatus, ['ACCEPTED','DEV_REDIRECTED','MOCKED','PENDING'], true)
                ? $notificationStatus : 'PENDING',
            'expires' => time() + self::LIFETIME,
        ];
        if (!session_write_close()) {
            throw new RuntimeException('UC020B_CONFIRMATION_SESSION_UNAVAILABLE', 503);
        }
    }

    /** @return array{id_insc:int,status:string,notice:string}|null */
    public static function read(): ?array
    {
        self::open();
        $value = $_SESSION['uc020b_document_ready'] ?? null;
        $valid = is_array($value)
            && is_int($value['id_insc'] ?? null)
            && $value['id_insc'] > 0
            && ($value['status'] ?? null) === 'PENDING_REVIEW'
            && is_int($value['expires'] ?? null)
            && $value['expires'] >= time()
            && is_string($value['notice'] ?? null);
        // No grant may survive its TTL. Refreshing the page is a read only.
        if (!$valid) {
            unset($_SESSION['uc020b_document_ready']);
        }
        session_write_close();
        return $valid ? [
            'id_insc' => $value['id_insc'],
            'status' => 'PENDING_REVIEW',
            'notice' => $value['notice'],
        ] : null;
    }
}
