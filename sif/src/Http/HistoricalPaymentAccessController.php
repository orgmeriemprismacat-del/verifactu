<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\HistoricalPaymentAccess;
use Prisma\Sif\Service\HistoricalPaymentScopeException;
use Prisma\Sif\Service\PaymentLinkRevocationNotice;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Historical entry uses the normal PAY shell and the existing OTP endpoints.
 * A CBC link is a candidate locator, never a modern checkout credential.
 */
final class HistoricalPaymentAccessController
{
    private const TTL = 900;
    private const ROUTES = [
        'pagina_pagament_automatic.php' => 'pagament',
        'pagina_pagament_grup_automatic.php' => 'pagaments',
        'pagina_pagament_regal_automatic.php' => 'regal/pagament',
    ];

    public static function cookieName(string $view): string
    {
        if (!preg_match('/^[a-f0-9]{16}$/D', $view)) throw new RuntimeException('HISTORICAL_VIEW_INVALID');
        return 'prisma_historical_pay_' . $view;
    }

    private static function cookieOptions(bool $expire = false): array
    {
        return ['expires' => time() + ($expire ? -3600 : self::TTL), 'path' => '/',
            'secure' => true, 'httponly' => true, 'samesite' => 'Strict'];
    }

    private static function sameOrigin(): bool
    {
        $host = ['development' => 'pay-dev.prisma.cat', 'preproduction' => 'pay-pre.prisma.cat'][(string) getenv('SIF_ENV')] ?? '';
        return $host !== '' && ($_SERVER['HTTP_HOST'] ?? '') === $host
            && (($_SERVER['HTTP_ORIGIN'] ?? '') === 'https://' . $host
                || ($host === 'pay-dev.prisma.cat' && ($_SERVER['HTTP_ORIGIN'] ?? '') === 'null'
                    && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin'));
    }

    public static function candidate(array $route, string $method, ?string $postToken = null): ?array
    {
        $prefix = self::ROUTES[$route['file'] ?? ''] ?? null;
        if ($prefix === null || !in_array($method, ['GET','HEAD','POST'], true)) return null;
        $token = $method === 'POST' ? $postToken : ($route['key'] ?? null);
        if (!is_string($token) || !HistoricalPaymentAccess::candidateShape($prefix, $token)) return null;
        return ['prefix' => $prefix, 'token' => $token];
    }

    private static function mac(string $view, string $payload): string
    {
        $key = (string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET');
        if (strlen($key) < 32) throw new RuntimeException('HISTORICAL_SECRET_UNAVAILABLE');
        return hash_hmac('sha256', 'UC2172|historical-view|' . $view . '|' . $payload, $key);
    }

    public static function seal(string $view, array $candidate, int $now): string
    {
        self::cookieName($view);
        $payload = $candidate['prefix'] . ':' . ($now + self::TTL) . ':' . $candidate['token'];
        return $payload . ':' . self::mac($view, $payload);
    }

    public static function parseCookie(string $view, string $value, int $now): array
    {
        self::cookieName($view);
        if (strlen($value) > 2200) throw new RuntimeException('HISTORICAL_VIEW_INVALID');
        $parts = explode(':', $value);
        if (count($parts) !== 4
            || !in_array($parts[0], array_values(self::ROUTES), true)
            || !preg_match('/^[0-9]{1,12}$/D', $parts[1])
            || (int)$parts[1] <= $now || (int)$parts[1] > $now + self::TTL
            || !HistoricalPaymentAccess::candidateShape($parts[0], $parts[2])
            || !hash_equals(self::mac($view, implode(':', array_slice($parts, 0, 3))), $parts[3])) {
            throw new RuntimeException('HISTORICAL_VIEW_INVALID');
        }
        return ['prefix' => $parts[0], 'token' => $parts[2]];
    }

    private static function read(string $view): array
    {
        $cookie = $_COOKIE[self::cookieName($view)] ?? null;
        if (!is_string($cookie)) throw new RuntimeException('HISTORICAL_VIEW_INVALID');
        $candidate = self::parseCookie($view, $cookie, time());
        if (!HistoricalPaymentAccess::candidateEnabled($candidate['prefix'], $candidate['token']))
            throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
        return $candidate;
    }

    /** True means terminal response; GET with a valid locator continues in the original shell. */
    public static function start(array $candidate, string $method, string $uri): bool
    {
        try {
            if (!HistoricalPaymentAccess::candidateEnabled($candidate['prefix'], $candidate['token'])) { http_response_code(503); return true; }
            if ($method === 'HEAD') { http_response_code(200); return true; }
            if (($method === 'POST' && !self::sameOrigin())
                || (string)(parse_url($uri, PHP_URL_QUERY) ?? '') !== '') {
                http_response_code(403); return true;
            }
            $view = bin2hex(random_bytes(8));
            // No business read or mail on GET. Keep a direct invitation's URL
            // and pass the opaque selector to the existing shell server-side.
            if (!setcookie(self::cookieName($view), self::seal($view, $candidate, time()), self::cookieOptions())) {
                throw new RuntimeException('HISTORICAL_COOKIE_UNAVAILABLE');
            }
            if ($method === 'GET') {
                $_GET['view'] = $view;
                return false;
            }
            // Fragment POST still uses PRG; its bearer must not appear in the URL.
            header('Location: /' . $candidate['prefix'] . '/?view=' . $view, true, 303);
            return true;
        } catch (Throwable) {
            http_response_code(503);
            return true;
        }
    }

    /** Intercept only historical views on the existing AJAX page; no protected data. */
    public static function renderIfHistorical(array $route, string $method): bool
    {
        $file = $route['file'] ?? '';
        if (!is_string($file) || !str_starts_with($file, 'ajax/')) return false;
        $endpoint = substr($file, 5);
        $view = $_GET['view'] ?? null;
        if (!is_string($view) || !preg_match('/^[a-f0-9]{16}$/D', $view)
            || !array_key_exists(self::cookieName($view), $_COOKIE)) return false;
        try {
            if ($method !== 'GET' || !in_array($endpoint, array_intersect_key(PayBrowserPrivacy::TOKEN_ROUTES, array_flip(array_values(self::ROUTES))), true))
                throw new RuntimeException('HISTORICAL_VIEW_INVALID');
            $old = self::read($view);
            if (PayBrowserPrivacy::TOKEN_ROUTES[$old['prefix']] !== $endpoint)
                throw new RuntimeException('HISTORICAL_VIEW_INVALID');
            header('Content-Type: text/html; charset=utf-8');
            // A valid signed CURS invitation is already an authenticated locator.
            // Restore the existing course/amount form (not fiscal data or a grant).
            // CBC and other historical candidates still get the neutral OTP screen.
            if ($old['prefix'] === 'pagament' && HistoricalPaymentAccess::nativeShape($old['prefix'], $old['token'])) {
                try {
                    HistoricalPaymentAccess::loadPrivateCheckout(dirname(__DIR__, 2) . '/public', true);
                    $config = require dirname(__DIR__, 2) . '/config/sif.php';
                    $service = new HistoricalPaymentAccess(
                        ConnectionFactory::makePaymentAccessWebReader($config), ConnectionFactory::make($config), $config
                    );
                    $scope = $service->resolve($old['prefix'], $old['token']);
                    // No OTP grant is created here. The canonical renderer and
                    // ordinary OTP endpoints enforce the current enrollment and payer.
                    self::stageNativeCourseView($view, $scope);
                    return false; // Continue the existing gateway/private CURS renderer.
                } catch (Throwable $error) {
                    $reference = PaymentLinkRevocationNotice::reference($error);
                    if ($reference !== null) {
                        echo PaymentLinkRevocationNotice::html($reference);
                        return true;
                    }
                    // Ordinary errors are still handled by the existing OTP action.
                }
            }
            // Match the ordinary PAY templates and CSS (the OTP selectors require .form-dades).
            // The public route alone determines the heading; PACK/GRUP remain indistinguishable.
            $title = $old['prefix'] === 'regal/pagament' ? 'Pagament d’un regal' : 'Pagament d’inscripció';
            echo '<div class="d-flex flex-column"><h1 class="mb-4">' . $title . '</h1>'
                . '<div class="form-dades"><section class="prisma-pay-otp" data-prisma-historical-access="1" aria-labelledby="prisma-pay-access-heading">'
                . '<h3 id="prisma-pay-access-heading">Verificació de l’accés</h3>'
                . '<p class="prisma-pay-otp-description">Per continuar amb el pagament, sol·licita un codi temporal al correu autoritzat. No cal indicar el nom ni el DNI.</p>'
                . '<input type="hidden" id="checkout_token" value="h1.' . $view . '">'
                . '<div class="prisma-pay-otp-actions"><button type="button" id="prisma-pay-request-code" class="prisma-pay-otp-request">Sol·licita codi d’accés</button></div>'
                . '<div id="prisma-pay-code-step" class="prisma-pay-otp-code-step" hidden><label for="prisma-pay-code">Introdueix el codi temporal de 6 xifres</label>'
                . '<div class="prisma-pay-otp-code-fields"><input type="text" class="form-control" id="prisma-pay-code" maxlength="6" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}">'
                . '<button type="button" id="prisma-pay-verify-code" class="prisma-pay-otp-confirm">Verifica el codi</button></div></div>'
                . '<p id="prisma-pay-code-status" class="prisma-pay-otp-status" role="status" aria-live="polite"></p>'
                . '<input type="hidden" id="prisma-pay-otp-verified" value="0"></section></div></div>';
        } catch (Throwable) {
            http_response_code(403);
            echo 'No es pot recuperar aquest accés. Torna a obrir l’enllaç original o contacta amb suport informàtic.';
        }
        return true;
    }

    /**
     * Only called after resolve() verifies the signed native invitation, gates,
     * scope, outstanding debt and revocation. The ordinary checkout still
     * requires OTP for every fiscal/payment POST. Never send the bridge cookie
     * or canonical token in a URL; it exists only in this request.
     */
    private static function stageNativeCourseView(string $view, array $scope): void
    {
        $claims = \CourseCheckoutToken::verify($scope['token'] ?? '');
        if (($scope['source'] ?? null) !== 'CURS'
            || $claims['idpag'] !== ($scope['idpag'] ?? null)
            || $claims['enrollment_id'] !== ($scope['id_insc'] ?? null)) {
            throw new RuntimeException('HISTORICAL_SCOPE_CHANGED');
        }
        $historicalCookie = self::cookieName($view);
        if (!setcookie($historicalCookie, '', self::cookieOptions(true))) {
            throw new RuntimeException('HISTORICAL_COOKIE_UNAVAILABLE');
        }
        unset($_COOKIE[$historicalCookie]);
        $endpoint = PayBrowserPrivacy::TOKEN_ROUTES['pagament'];
        $_COOKIE[PayBrowserPrivacy::cookieName($endpoint, $view)] = $scope['token'];
    }

    /** Limit aggregate SMTP challenge creation for legacy candidates as well as per-source OTP limits.
     * Shared MySQL named lock; normal modern requests do not acquire this lock.
     * The count includes normal challenges conservatively; no new DB schema.
     */
    private static function requestBounded(PDO $sif, callable $request): array
    {
        $name = 'prisma:uc2172:historical-otp';
        $lock = $sif->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$name]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('HISTORICAL_RATE_LIMITED', 429);
        $lock->closeCursor();
        try {
            $count = $sif->prepare('SELECT COUNT(*) FROM payment_access_challenge WHERE CREATED_AT >= ?');
            $count->execute([gmdate('Y-m-d H:i:s', time() - 60)]);
            if ((int)$count->fetchColumn() >= 20) throw new RuntimeException('HISTORICAL_RATE_LIMITED', 429);
            $count->closeCursor();
            return $request();
        } finally {
            $sif->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]);
        }
    }

    /** Called inside the existing OTP JSON gateway after its host/origin/method checks. */
    public static function otp(string $action, string $handle, mixed $code, string $publicRoot): array
    {
        if (!preg_match('/^h1\.([a-f0-9]{16})$/D', $handle, $m)) throw new RuntimeException('HISTORICAL_VIEW_INVALID', 403);
        $view = $m[1];
        $nativeAuthenticated = false;
        $stage = 'VIEW';
        // Same opaque reference on every explicit DEV request, regardless of
        // whether the untrusted locator is valid. Details stay in private logs.
        $trace = $action === 'request' && getenv('SIF_ENV') === 'development'
            ? bin2hex(random_bytes(8)) : null;
        if ($trace !== null) header('X-Prisma-Payment-Access-Trace: ' . $trace);
        try {
            $old = self::read($view);
            $nativeCourse = $old['prefix'] === 'pagament'
                && HistoricalPaymentAccess::nativeShape($old['prefix'], $old['token']);
            $stage = 'PRIVATE_CODEC';
            HistoricalPaymentAccess::loadPrivateCheckout($publicRoot, $nativeCourse, $old['prefix'], $old['token']);
            if ($nativeCourse) {
                // Only authenticated native invitations may get honest OTP
                // service errors. Legacy or invalid locators remain constant.
                \CourseCheckoutToken::verifyInvitation($old['token']);
                $nativeAuthenticated = true;
            }
            $stage = 'CONFIG';
            $config = require dirname(__DIR__, 2) . '/config/sif.php';
            $stage = 'SIF_CONNECTION';
            $sif = ConnectionFactory::make($config);
            // The same guarded READ ONLY WEB session as the normal PAY OTP
            // gateway; do not use the generic legacy grant boundary here.
            $stage = 'WEB_CONNECTION';
            $web = ConnectionFactory::makePaymentAccessWebReader($config);
            $service = new HistoricalPaymentAccess($web, $sif, $config);
            $stage = 'SCOPE';
            $scope = $service->resolve($old['prefix'], $old['token']);
            $otp = $service->otp($scope);
            $stage = 'OTP';
            if ($action === 'request') {
                $result = self::requestBounded($sif, static fn() => $otp->request($scope['token']));
                if (($result['already_verified'] ?? false) !== true) {
                    // Never forward masked_destination or existence to a legacy candidate.
                    if ($trace !== null) error_log('PAY_HISTORICAL_OTP_REQUEST trace=' . $trace
                        . ' outcome=SMTP_ACCEPTED');
                    return ['ok' => true, 'already_verified' => false];
                }
            } elseif ($action === 'verify') {
                if (!is_string($code) || !preg_match('/^[0-9]{6}$/D', $code))
                    throw new RuntimeException('HISTORICAL_CODE_INVALID', 422);
                $result = $otp->verify($scope['token'], $code);
                if (($result['verified'] ?? false) !== true)
                    throw new RuntimeException('HISTORICAL_GRANT_REQUIRED');
            } elseif ($action === 'status') {
                if (($otp->status($scope['token'])['verified'] ?? false) !== true)
                    return ['ok' => true, 'verified' => false];
            } else {
                throw new RuntimeException('HISTORICAL_ACTION_INVALID');
            }
            $stage = 'CANONICAL';
            $fresh = $service->resolve($old['prefix'], $old['token']);
            if ($fresh['source'] !== $scope['source'] || $fresh['idpag'] !== $scope['idpag']
                || ($fresh['id_insc'] ?? null) !== ($scope['id_insc'] ?? null)
                || ($fresh['version']??0) !== ($scope['version']??0))
                throw new RuntimeException('HISTORICAL_SCOPE_CHANGED');
            $canonical = $service->canonical($fresh); // Revalidates current OTP grant.
            $prefix = $canonical['prefix'];
            if ($prefix !== $old['prefix']) throw new RuntimeException('HISTORICAL_SCOPE_CHANGED');
            $endpoint = PayBrowserPrivacy::TOKEN_ROUTES[$prefix];
            $newView = bin2hex(random_bytes(8));
            if (!setcookie(PayBrowserPrivacy::cookieName($endpoint, $newView),
                $canonical['token'], PayBrowserPrivacy::cookieOptions($endpoint))) {
                throw new RuntimeException('HISTORICAL_COOKIE_UNAVAILABLE');
            }
            setcookie(self::cookieName($view), '', self::cookieOptions(true));
            return ['ok' => true, 'already_verified' => true, 'verified' => true,
                'redirect' => '/' . $prefix . '/?view=' . $newView];
        } catch (Throwable $error) {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            // A correctly signed native CURS invitation is not a guessable
            // legacy locator. For explicit request/verify report a safe HTTP
            // failure rather than pretend that SMTP has sent an OTP. No raw
            // reason, recipient or token is returned by the parent gateway.
            if ($nativeAuthenticated && in_array($action, ['request', 'verify'], true)) {
                $knownDenial = in_array($error->getMessage(), [
                    'HISTORICAL_SCOPE_INVALID', 'HISTORICAL_NO_PENDING_AMOUNT',
                    'HISTORICAL_INVITATION_SUPERSEDED', 'HISTORICAL_SCOPE_CHANGED',
                    'HISTORICAL_GRANT_REQUIRED', 'HISTORICAL_RECOVERY_DISABLED'], true);
                $status = $error instanceof RuntimeException ? (int)$error->getCode() : 503;
                if ($knownDenial) $status = 403;
                if (!in_array($status, [403, 409, 422, 429, 503], true)) $status = 503;
                $reasonStage = $stage === 'OTP' && isset($otp) && $otp instanceof \Prisma\Sif\Service\PaymentAccessOtpService
                    ? $otp->diagnosticStage() : $stage;
                error_log('PAY_NATIVE_COURSE_OTP_FAILURE action=' . $action . ' stage=' . $reasonStage
                    . ' http=' . $status . ' class=' . get_class($error));
                if ($status === (int)$error->getCode() && $error instanceof RuntimeException) throw $error;
                throw new RuntimeException('HISTORICAL_NATIVE_OTP_UNAVAILABLE', $status);
            }
            // Legacy/invalid locator request failures retain constant public shape.
            if ($action === 'request') {
                if ($trace !== null) {
                    $reasonStage = $stage === 'OTP' && isset($otp)
                        ? $otp->diagnosticStage() : $stage;
                    if ($error->getMessage() === 'HISTORICAL_RATE_LIMITED')
                        $reasonStage = 'RATE_AND_CHALLENGE';
                    error_log('PAY_HISTORICAL_OTP_REQUEST trace=' . $trace
                        . ' outcome=NOT_CONFIRMED stage=' . $reasonStage
                        . ' reason=' . self::requestFailureReason($error));
                }
                return ['ok' => true, 'already_verified' => false];
            }
            if ($action === 'status') return ['ok' => true, 'verified' => false];
            throw new RuntimeException('HISTORICAL_ACCESS_UNAVAILABLE', 403);
        }
    }

    /** Fixed log reasons only: never copy exceptions, locators, or credentials. */
    private static function requestFailureReason(Throwable $error): string
    {
        if ($error instanceof \PDOException) return 'DATABASE_FAILURE';
        if ($error instanceof HistoricalPaymentScopeException) return $error->diagnosticReason();
        return match ($error->getMessage()) {
            'HISTORICAL_VIEW_INVALID' => 'VIEW_INVALID_OR_EXPIRED',
            'HISTORICAL_PRIVATE_ROOT_INVALID' => 'PRIVATE_CODEC_UNAVAILABLE',
            'HISTORICAL_KEY_UNAVAILABLE', 'HISTORICAL_KEY_ALLOWLIST_INVALID' => 'KEY_CONFIGURATION',
            'HISTORICAL_KEY_OR_TOKEN_INVALID' => 'KEY_OR_TOKEN_INVALID',
            'HISTORICAL_SCOPE_INVALID' => 'SCOPE_INVALID',
            'HISTORICAL_BALANCE_INVALID', 'HISTORICAL_NO_PENDING_AMOUNT' => 'NO_PAYABLE_BALANCE',
            'HISTORICAL_INVITATION_SUPERSEDED' => 'INVITATION_SUPERSEDED',
            'HISTORICAL_RECOVERY_DISABLED', 'PAYMENT_OTP_FEATURE_DISABLED' => 'GATES_DISABLED',
            'HISTORICAL_RATE_LIMITED', 'PAYMENT_OTP_RATE_LIMITED', 'PAYMENT_OTP_BUSY' => 'RATE_LIMITED',
            'PAY_ACCESS_WEB_READER_CONTEXT' => 'WEB_READER_CONTEXT',
            'PAY_ACCESS_WEB_READER_CONFIG' => 'WEB_READER_CONFIG',
            'PAY_ACCESS_WEB_READER_CONNECTION' => 'WEB_READER_CONNECTION',
            'PAY_ACCESS_WEB_READER_READ_ONLY' => 'WEB_READER_READ_ONLY',
            'Cross-channel fence not qualified; retry original operation' => 'WEB_FENCE_UNQUALIFIED',
            'Transitional database privilege boundary not verified' => 'WEB_PRIVILEGE_BOUNDARY',
            'PAYMENT_OTP_DEV_QA_ADDRESS_UNAVAILABLE' => 'QA_RECIPIENT_MISSING',
            'PAYMENT_OTP_SECRET_MISSING' => 'OTP_SECRET_MISSING',
            'Legacy course SMTP profile missing or overlapping' => 'SMTP_PROFILE_NOT_UNIQUE',
            'Legacy course SMTP profile malformed', 'Legacy course SMTP profile credentials invalid' => 'SMTP_PROFILE_INVALID',
            'PAYMENT_OTP_DELIVERY_UNAVAILABLE' => 'SMTP_OR_EVIDENCE',
            default => 'UNCLASSIFIED',
        };
    }
}
