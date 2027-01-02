<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\HistoricalPaymentAccess;
use Prisma\Sif\Service\HistoricalPaymentLinkEvidence;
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
        $environment = (string) getenv('SIF_ENV');
        return in_array($environment, ['development', 'preproduction', 'production'], true)
            && PayBrowserPrivacy::acceptsFragmentPost($environment, $_SERVER);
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
            // No business read or mail on this initial shell GET. Keep a direct invitation's URL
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
            // The identical historical path was also issued for TALLER in PROD.
            // Retain that renderer for a unique current-key TALLER; it must
            // recheck the product itself before displaying anything.
            if (getenv('SIF_ENV') === 'production' && $old['prefix'] === 'pagament'
                && HistoricalPaymentAccess::legacyShape($old['token'])) {
                try {
                    HistoricalPaymentAccess::loadPrivateCheckout(dirname(__DIR__, 2) . '/public', false, 'pagament', $old['token']);
                    $config = require dirname(__DIR__, 2) . '/config/sif.php';
                    $service = new HistoricalPaymentAccess(ConnectionFactory::makePaymentAccessWebReader($config, 'CURS'),
                        ConnectionFactory::make($config), $config);
                    if ($service->isProductionLegacyTaller($old['token'])) {
                        self::stageCourseTransport($view, $old['token']);
                        return false;
                    }
                } catch (Throwable) { /* Generic OTP response for unresolved locators. */ }
            }
            // The token format, never the enrollment date, selects this bridge.
            // Check eligibility before displaying OTP for authenticated locators
            // and independently attested exact CBC originals. Unattested CBC
            // cannot safely expose even a payable/not-payable oracle.
            $original = HistoricalPaymentLinkEvidence::originalScope($old['prefix'], $old['token']);
            if (self::canPreflight($old, $original)) {
                try {
                    $nativeCourse = $old['prefix'] === 'pagament'
                        && (HistoricalPaymentAccess::nativeShape($old['prefix'], $old['token'])
                            || HistoricalPaymentAccess::productionPermanentShape($old['prefix'],$old['token']));
                    HistoricalPaymentAccess::loadPrivateCheckout(dirname(__DIR__, 2) . '/public',
                        $nativeCourse, $old['prefix'], $old['token']);
                    $config = require dirname(__DIR__, 2) . '/config/sif.php';
                    $service = new HistoricalPaymentAccess(
                        ConnectionFactory::makePaymentAccessWebReader($config, match ($old['prefix']) {
                            'pagament' => 'CURS', 'pagaments' => 'GROUPED', 'regal/pagament' => 'REGAL',
                        }), ConnectionFactory::make($config), $config
                    );
                    $scope = $service->resolve($old['prefix'], $old['token']);
                    if ($original !== null && ($original['source'] !== $scope['source']
                        || $original['idpag'] !== $scope['idpag'])) {
                        throw new RuntimeException('HISTORICAL_SCOPE_CHANGED');
                    }
                    if ($nativeCourse) {
                        // CURS already has an authenticated locator and a locked
                        // canonical pre-OTP renderer. Do not issue an OTP grant.
                        self::stageNativeCourseView($view, $scope);
                        return false;
                    }
                    echo self::neutralAccessHtml($old['prefix'], $view, $scope['source']);
                    return true;
                } catch (Throwable $error) {
                    // Same non-disclosing notice for a D/C/X, absent, invalid,
                    // paid, revoked, ambiguous or temporarily unreadable scope.
                    // Do not show the OTP or any financial/personal detail.
                    $reference = $nativeCourse ? PaymentLinkRevocationNotice::reference($error) : null;
                    if ($reference !== null) {
                        echo PaymentLinkRevocationNotice::html($reference);
                    } else {
                        error_log('PAY_OTP_VIEW_UNAVAILABLE reason=' . self::historicalFailureReason($error));
                        echo self::unavailableHtml();
                    }
                    return true;
                }
            }
            echo self::neutralAccessHtml($old['prefix'], $view);
        } catch (Throwable) {
            http_response_code(403);
            echo 'No es pot recuperar aquest accés. Torna a obrir l’enllaç original o contacta amb suport informàtic.';
        }
        return true;
    }

    private static function canPreflight(array $candidate, ?array $original): bool
    {
        // Only a shape with full-token authentication can safely yield different
        // responses after verification; unknown/malformed CBC retains neutrality.
        return $candidate['prefix'] !== 'regal/pagament'
            && (!HistoricalPaymentAccess::legacyShape($candidate['token']) || $original !== null);
    }

    private static function unavailableHtml(): string
    {
        return '<h1 class="mb-4">Pagament no disponible</h1>'
            . '<div class="form-dades" data-prisma-pay-unavailable="1" role="status">'
            . '<p>Aquest enllaç de pagament no està disponible. Si tens algun dubte, posa’t en contacte amb la Secretaria de PrisMa.</p></div>';
    }

    /** Reuse the canonical CSS/container; no enrollment or balance disclosure before OTP. */
    private static function neutralAccessHtml(string $prefix, string $view, ?string $source = null): string
    {
        $course = $prefix === 'pagament';
        $title = match ($source) {
            'PACK' => 'Pagament del pack',
            'GRUP' => 'Pagament de grup',
            'REGAL' => 'Pagament d’un regal',
            default => 'Pagament d’inscripció',
        };
        if ($prefix === 'regal/pagament') $title = 'Pagament d’un regal';
        $heading = '<h1 class="mb-4">' . $title . '</h1>';
        // The grouped stylesheet also scopes the OTP selectors to .form-dades.
        $wrapper = '<div class="form-dades' . ($course ? ' prisma-course-installment-checkout' : '') . '">';
        $description = $course
            ? 'Per consultar la informació del pagament i continuar, sol·licita un codi temporal al correu autoritzat.'
            : 'Per continuar amb el pagament, sol·licita un codi temporal al correu autoritzat.';
        return $heading . $wrapper . '<section class="prisma-pay-otp" data-prisma-historical-access="1" aria-labelledby="prisma-pay-access-heading">'
            . '<h3 id="prisma-pay-access-heading">Verificació de l’accés</h3>'
            . '<p class="prisma-pay-otp-description">' . $description . '</p>'
            . '<input type="hidden" id="checkout_token" value="h1.' . htmlspecialchars($view, ENT_QUOTES, 'UTF-8') . '">'
            . '<div class="prisma-pay-otp-actions"><button type="button" id="prisma-pay-request-code" class="prisma-pay-otp-request">Sol·licita codi d’accés</button></div>'
            . '<div id="prisma-pay-code-step" class="prisma-pay-otp-code-step" hidden><label for="prisma-pay-code">Introdueix el codi temporal de 6 xifres</label>'
            . '<div class="prisma-pay-otp-code-fields"><input type="text" class="form-control" id="prisma-pay-code" maxlength="6" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}">'
            . '<button type="button" id="prisma-pay-verify-code" class="prisma-pay-otp-confirm">Verifica el codi</button></div></div>'
            . '<p id="prisma-pay-code-status" class="prisma-pay-otp-status" role="status" aria-live="polite"></p>'
            . '<input type="hidden" id="prisma-pay-otp-verified" value="0"></section>' . '</div>';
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
        self::stageCourseTransport($view, $scope['token']);
    }

    private static function stageCourseTransport(string $view, string $token): void
    {
        $historicalCookie = self::cookieName($view);
        if (!setcookie($historicalCookie, '', self::cookieOptions(true))) {
            throw new RuntimeException('HISTORICAL_COOKIE_UNAVAILABLE');
        }
        unset($_COOKIE[$historicalCookie]);
        $endpoint = PayBrowserPrivacy::TOKEN_ROUTES['pagament'];
        $_COOKIE[PayBrowserPrivacy::cookieName($endpoint, $view)] = $token;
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

    /** Fixed private diagnostics only; never log tokens, recipients, SQL or raw exception text. */
    private static function historicalFailureReason(Throwable $error): string
    {
        if ($error instanceof \PDOException) return 'DATABASE_FAILURE';
        if ($error instanceof \ParseError) return 'PRIVATE_CODEC_PARSE_ERROR';
        if ($error instanceof \Error) return 'PRIVATE_CODEC_RUNTIME_ERROR';
        $fixed = ['Transitional database privilege boundary not verified' => 'WEB_PRIVILEGE_BOUNDARY',
            'Cross-channel fence not qualified; retry original operation' => 'WEB_FENCE_UNQUALIFIED',
            'Invalid AEAT queue retry setting.' => 'CONFIG_AEAT_RETRY_INVALID',
            'Invalid AEAT queue retry backoff configuration.' => 'CONFIG_AEAT_BACKOFF_INVALID',
            'Legacy DB DSN not configured' => 'WEB_DSN_MISSING', 'SIF DB DSN not configured' => 'SIF_DSN_MISSING'];
        if (isset($fixed[$error->getMessage()])) return $fixed[$error->getMessage()];
        $known = [
            'SIF_DATABASE_RUNTIME_ENVIRONMENT_MISMATCH',
            'SIF_DATABASE_RUNTIME_SCHEMA_MISMATCH',
            'SIF_DATABASE_SESSION_IDENTITY_MISMATCH',
            'SIF_DB_WRONG_ENVIRONMENT_DB',
            'SIF_DB_WRONG_ENVIRONMENT_LEGACY_DB',
            'SIF_DB_WRONG_ENVIRONMENT_LEGACY_INTRANET_DB',
            'SIF_DB_CREDENTIAL_CONFIGURATION_INVALID_DB',
            'SIF_DB_CREDENTIAL_CONFIGURATION_INVALID_LEGACY_DB',
            'SIF_DB_CREDENTIAL_CONFIGURATION_INVALID_LEGACY_INTRANET_DB',
            'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_DB',
            'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_LEGACY_DB',
            'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_LEGACY_INTRANET_DB',
            'SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES',
            'SIF_DB_USER_REUSED_ACROSS_DATABASES',
            'SIF_DB_ENVIRONMENT_UNKNOWN',
            'SIF_DB_ROLE_UNKNOWN',
            'HISTORICAL_BALANCE_INVALID',
            'HISTORICAL_NO_PENDING_AMOUNT',
            'HISTORICAL_SCOPE_INVALID',
            'HISTORICAL_RECOVERY_DISABLED',
            'HISTORICAL_PRIVATE_ROOT_INVALID',
            'COURSE_INVITATION_INVALID',
            'COURSE_INVITATION_SIGNATURE_INVALID',
            'COURSE_INVITATION_UNAVAILABLE',
            'COURSE_INVITATION_SIGNING_SECRET_INVALID',
            'UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED',
            'PERMANENT_INVITATION_INVALID',
            'PERMANENT_INVITATION_KEY_UNAVAILABLE',
            'PERMANENT_INVITATION_CIPHER_UNAVAILABLE',
            'GROUPED_NATIVE_INVITATION_INVALID',
            'GROUPED_NATIVE_INVITATION_UNAVAILABLE',
            'UC017_GIFT_LINK_SECRET_INVALID',
            'HISTORICAL_KEY_ALLOWLIST_INVALID',
            'HISTORICAL_KEY_UNAVAILABLE',
            'HISTORICAL_KEY_OR_TOKEN_INVALID',
            'HISTORICAL_INVITATION_SUPERSEDED',
            'HISTORICAL_VIEW_INVALID',
            'HISTORICAL_COOKIE_UNAVAILABLE',
            'HISTORICAL_SCOPE_CHANGED',
            'HISTORICAL_GRANT_REQUIRED',
            'HISTORICAL_RATE_LIMITED',
            'HISTORICAL_CODE_INVALID',
            'PAYMENT_OTP_PRE_DATABASE_MISMATCH',
            'PAYMENT_OTP_GIFT_PROD_DATABASE_MISMATCH',
            'PAYMENT_OTP_FEATURE_DISABLED',
            'PAYMENT_OTP_SECRET_MISSING',
            'PAYMENT_OTP_CHECKOUT_TOKEN_INVALID',
            'PAYMENT_OTP_TOKEN_INVALID',
            'PAYMENT_OTP_SCOPE_NOT_PAYABLE',
            'PAYMENT_OTP_RECIPIENT_UNAVAILABLE',
            'PAYMENT_OTP_SCOPE_AMBIGUOUS',
            'PAYMENT_OTP_IDENTITY_REVISION_UNAVAILABLE',
            'PAYMENT_OTP_LINK_REVOKED',
            'PAYMENT_OTP_CONTACT_AMBIGUOUS',
            'PAYMENT_OTP_CONTACT_REVOKED',
            'PAYMENT_OTP_CONTACT_CHANGED',
            'PAYMENT_OTP_SESSION_CONFLICT',
            'PAYMENT_OTP_SESSION_UNAVAILABLE',
            'PAYMENT_OTP_BUSY',
            'PAYMENT_OTP_RATE_LIMITED',
            'PAYMENT_OTP_CHALLENGE_REVOKED',
            'PAYMENT_OTP_DELIVERY_UNAVAILABLE',
            'PAYMENT_OTP_CODE_INVALID',
            'PAYMENT_OTP_SESSION_REQUIRED',
            'PAYMENT_OTP_CODE_EXPIRED',
            'PAYMENT_OTP_SCOPE_CHANGED',
            'PAYMENT_OTP_VERIFICATION_REQUIRED',
            'PAY_ACCESS_WEB_READER_CONTEXT',
            'PAY_ACCESS_WEB_READER_CONFIG',
            'PAY_ACCESS_WEB_READER_CONNECTION',
            'PAY_ACCESS_WEB_READER_READ_ONLY',
        ];
        return in_array($error->getMessage(), $known, true) ? $error->getMessage() : 'UNCLASSIFIED';
    }

    private static function logHistoricalOutcome(string $action, string $stage, string $outcome, ?Throwable $error = null): void
    {
        if (!in_array($action, ['request', 'verify'], true)) return;
        $safeStages = ['VIEW','PRIVATE_CODEC','CONNECTION','CONFIG','SIF_CONNECTION','WEB_CONNECTION','SCOPE','OTP','CANONICAL','INIT','TOKEN','CONTACT',
            'SCHEMA','SMTP_PROFILE','QA_RECIPIENT','SMTP_TRANSPORT','RATE_AND_CHALLENGE','SESSION',
            'CHALLENGE_CLAIM','SMTP_SNAPSHOT','SMTP_SEND','SMTP_EVIDENCE','DONE'];
        if (!in_array($stage, $safeStages, true)) $stage = 'UNCLASSIFIED';
        if (!in_array($outcome, ['NOT_CONFIRMED','REQUEST_ACCEPTED','VERIFIED'], true)) $outcome = 'NOT_CONFIRMED';
        error_log('PAY_HISTORICAL_OTP_' . strtoupper($action) . ' outcome=' . $outcome
            . ' stage=' . $stage . ' reason=' . ($error === null ? 'NONE' : self::historicalFailureReason($error)));
    }

    /**
     * Only a successfully resolved, authenticated or independently attested
     * original locator and the OTP service's SMTP-accepted response may
     * disclose the masked destination. Unattested CBC and failures stay neutral.
     */
    private static function requestResponse(array $scope, array $result): array
    {
        $response = ['ok' => true, 'already_verified' => false];
        $masked = $result['masked_destination'] ?? null;
        if ((($scope['authenticated_locator'] ?? false) === true
                || ($scope['attested_legacy_locator'] ?? false) === true)
            && ($result['ok'] ?? false) === true
            && ($result['already_verified'] ?? null) === false
            && \Prisma\Sif\Service\PaymentAccessEmailMask::isDisplayMask($masked)) {
            $response['masked_destination'] = $masked;
        }
        return $response;
    }

    /** Called inside the existing OTP JSON gateway after its host/origin/method checks. */
    public static function otp(string $action, string $handle, mixed $code, string $publicRoot): array
    {
        if (!preg_match('/^h1\.([a-f0-9]{16})$/D', $handle, $m)) throw new RuntimeException('HISTORICAL_VIEW_INVALID', 403);
        $view = $m[1];
        $nativeAuthenticated = false;
        $stage = 'VIEW';
        try {
            $old = self::read($view);
            $nativeCourse = $old['prefix'] === 'pagament'
                && (HistoricalPaymentAccess::nativeShape($old['prefix'], $old['token'])
                            || HistoricalPaymentAccess::productionPermanentShape($old['prefix'],$old['token']));
            $stage = 'PRIVATE_CODEC';
            HistoricalPaymentAccess::loadPrivateCheckout($publicRoot, $nativeCourse, $old['prefix'], $old['token']);
            if ($nativeCourse) {
                // Only authenticated native invitations may get honest OTP
                // service errors. Legacy or invalid locators remain constant.
                if (HistoricalPaymentAccess::productionPermanentShape($old['prefix'],$old['token']))
                    \CourseCheckoutToken::verifyProductionPermanent($old['token']);
                else \CourseCheckoutToken::verifyInvitation($old['token']);
                $nativeAuthenticated = true;
            }
            $stage = 'CONFIG';
            $config = require dirname(__DIR__, 2) . '/config/sif.php';
            $stage = 'SIF_CONNECTION';
            $sif = ConnectionFactory::make($config);
            $stage = 'WEB_CONNECTION';
            $web = ConnectionFactory::makePaymentAccessWebReader($config, match ($old['prefix']) {
                'pagament' => 'CURS', 'pagaments' => 'GROUPED', 'regal/pagament' => 'REGAL', default => null,
            });
            $service = new HistoricalPaymentAccess($web, $sif, $config);
            $stage = 'SCOPE';
            $scope = $service->resolve($old['prefix'], $old['token']);
            $otp = $service->otp($scope);
            $stage = 'OTP';
            if ($action === 'request') {
                $result = self::requestBounded($sif, static fn() => $otp->request($scope['token']));
                if (($result['already_verified'] ?? false) !== true) {
                    // Attest the complete original CBC URL independently of
                    // decryption. Keep the actual OTP recipient as the only
                    // source of the mask, and never expose an unproven locator.
                    if (($scope['authenticated_locator'] ?? false) !== true
                        && ($result['ok'] ?? false) === true) {
                        $scope['attested_legacy_locator'] =
                            \Prisma\Sif\Service\HistoricalPaymentLinkEvidence::attests(
                                $old['prefix'], $old['token'], $scope);
                    }
                    self::logHistoricalOutcome($action, 'OTP', 'REQUEST_ACCEPTED');
                    return self::requestResponse($scope, $result);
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
            self::logHistoricalOutcome($action, 'CANONICAL', 'VERIFIED');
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
            $reasonStage = $stage === 'OTP' && isset($otp) && $otp instanceof \Prisma\Sif\Service\PaymentAccessOtpService
                ? $otp->diagnosticStage() : $stage;
            self::logHistoricalOutcome($action, $reasonStage, 'NOT_CONFIRMED', $error);
            // Legacy/invalid locator request failures retain constant public shape.
            if ($action === 'request') return ['ok' => true, 'already_verified' => false];
            if ($action === 'status') return ['ok' => true, 'verified' => false];
            throw new RuntimeException('HISTORICAL_ACCESS_UNAVAILABLE', 403);
        }
    }
}
