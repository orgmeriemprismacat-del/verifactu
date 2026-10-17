<?php
declare(strict_types=1);

/**
 * UC-106: standalone course-payment navigation on non-production Moodle hosts.
 * The full historical Meus cursos session and AJAX are kept on PROD only.
 * This gate checks the live Moodle principal; it never makes or guesses a
 * WEB.USUARI-to-Moodle mapping, touches the DB, or creates a payment token.
 */
final class Uc106StudentShellAuth
{
    public static function authenticated(): bool
    {
        try {
            $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
            if (!is_string($configured) || !str_starts_with($configured, '/')) {
                throw new RuntimeException('UC106_SHELL_UNAVAILABLE', 503);
            }
            $codeRoot = realpath($configured);
            $portalRoot = realpath(dirname(__DIR__));
            if ($codeRoot === false || $portalRoot === false
                || $codeRoot === $portalRoot
                || str_starts_with($codeRoot, $portalRoot . '/')) {
                throw new RuntimeException('UC106_SHELL_UNAVAILABLE', 503);
            }
            $payUrls = $codeRoot . '/inc/PrismaPayUrls.php';
            if (!is_file($payUrls) || !is_readable($payUrls)) {
                throw new RuntimeException('UC106_SHELL_UNAVAILABLE', 503);
            }
            require_once $payUrls;
            require_once __DIR__ . '/CampusPaymentSession.php';
            CampusPaymentSession::principal();
            return true;
        } catch (Throwable $error) {
            // Never leak host paths, Moodle attributes or configuration errors.
            return false;
        }
    }
}
