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
    /**
     * @param int|null $status 200 if authenticated, 401 for a denied Moodle
     * principal, 503 for configuration/bootstrap failure. Never reveal cause
     * or paths to the browser. Optional for existing boolean-only callers.
     */
    public static function authenticated(?int &$status = null): bool
    {
        $status = 503;
        try {
            $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
            if (!is_string($configured) || !str_starts_with($configured, '/')) {
                throw new RuntimeException('UC106_SHELL_UNAVAILABLE', 503);
            }
            $codeRoot = realpath($configured);
            $portalRoot = realpath(dirname(__DIR__));
            // Moodle is often mounted below the host's DocumentRoot.
            // Code in a sibling public folder is not private either.
            $configuredPublicRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
            $publicRoot = is_string($configuredPublicRoot) && $configuredPublicRoot !== ''
                ? realpath($configuredPublicRoot) : false;
            if (($configuredPublicRoot !== null && $configuredPublicRoot !== ''
                    && $publicRoot === false)
                || $codeRoot === false || $portalRoot === false
                || $codeRoot === $portalRoot
                || str_starts_with($codeRoot, $portalRoot . '/')
                || ($publicRoot !== false
                    && ($codeRoot === $publicRoot
                        || str_starts_with($codeRoot, rtrim($publicRoot, '/') . '/')))) {
                throw new RuntimeException('UC106_SHELL_UNAVAILABLE', 503);
            }
            // Resolve the individual private PHP target, not just the root:
            // a symlink into the public Moodle DocumentRoot must never run.
            $payUrls = realpath($codeRoot . '/inc/PrismaPayUrls.php');
            if ($payUrls === false || !is_file($payUrls) || !is_readable($payUrls)
                || $payUrls === $portalRoot
                || str_starts_with($payUrls, $portalRoot . '/')
                || ($publicRoot !== false
                    && ($payUrls === $publicRoot
                        || str_starts_with($payUrls, rtrim($publicRoot, '/') . '/')))) {
                throw new RuntimeException('UC106_SHELL_UNAVAILABLE', 503);
            }
            require_once $payUrls;
            require_once __DIR__ . '/CampusPaymentSession.php';
            CampusPaymentSession::principal();
            $status = 200;
            return true;
        } catch (Throwable $error) {
            // Only a live principal denial is treated as login required;
            // infrastructure faults must not send users into login loops.
            $status = (int) $error->getCode() === 401 ? 401 : 503;
            return false;
        }
    }
}
