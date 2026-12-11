<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\HistoricalPaymentAccess;
use RuntimeException;
use Throwable;

/**
 * An isolated, neutral recovery page. The old bearer is a candidate locator
 * only. Canonical OTP tokens stay on the server until a current grant exists.
 * No charges, invoices, academic writes, or legacy payment endpoints.
 */
final class HistoricalPaymentAccessController
{
    private const PATH = '/recuperarPagament/';
    private const TTL = 900;

    public static function cookieName(string $view): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $view)) throw new RuntimeException('HISTORICAL_VIEW_INVALID');
        return 'prisma_historical_pay_' . $view;
    }

    private static function cookieOptions(bool $expire = false): array
    {
        return ['expires' => time() + ($expire ? -3600 : self::TTL), 'path' => self::PATH,
            'secure' => true, 'httponly' => true, 'samesite' => 'Strict'];
    }

    private static function sameOrigin(): bool
    {
        $host = ['development' => 'pay-dev.prisma.cat', 'preproduction' => 'pay-pre.prisma.cat'][(string) getenv('SIF_ENV')] ?? '';
        return $host !== '' && ($_SERVER['HTTP_HOST'] ?? '') === $host
            && ($_SERVER['HTTP_ORIGIN'] ?? '') === 'https://' . $host;
    }

    /** Extract only the old numeric IDPAG link, not confirmation or modern tokens. */
    public static function candidate(array $route, string $method, ?string $postToken = null): ?array
    {
        $prefix = match ($route['file'] ?? '') {
            'pagina_pagament_automatic.php' => 'pagament',
            'pagina_pagament_grup_automatic.php' => 'pagaments',
            'pagina_pagament_regal_automatic.php' => 'regal/pagament',
            default => null,
        };
        if ($prefix === null || !in_array($method, ['GET','HEAD','POST'], true)) return null;
        $token = $method === 'POST' ? $postToken : ($route['key'] ?? null);
        if (!is_string($token) || !HistoricalPaymentAccess::legacyShape($token)) return null;
        return ['prefix' => $prefix, 'token' => $token];
    }

    public static function parseCookie(string $value): array
    {
        $parts = explode(':', $value, 2);
        if (count($parts) !== 2 || !in_array($parts[0], ['pagament', 'pagaments', 'regal/pagament'], true)
            || !HistoricalPaymentAccess::legacyShape($parts[1]))
            throw new RuntimeException('HISTORICAL_VIEW_INVALID');
        return ['prefix' => $parts[0], 'token' => $parts[1]];
    }

    public static function start(array $candidate, string $method, string $uri): void
    {
        // Never allow a misconfigured flag to silently restore the old route.
        if (!HistoricalPaymentAccess::enabled()) { http_response_code(503); return; }
        if ($method === 'HEAD') { http_response_code(200); return; }
        if (($method === 'POST' && !self::sameOrigin())
            || (string) (parse_url($uri, PHP_URL_QUERY) ?? '') !== '') {
            http_response_code(403); return;
        }
        $view = bin2hex(random_bytes(16));
        if (!setcookie(self::cookieName($view), $candidate['prefix'] . ':' . $candidate['token'], self::cookieOptions())) {
            http_response_code(503); return;
        }
        header('Location: ' . self::PATH . '?view=' . $view, true, 303);
    }

    public static function handle(string $method, string $uri, string $publicRoot): void
    {
        if (!HistoricalPaymentAccess::enabled()) { http_response_code(503); return; }
        if (!in_array($method, ['GET','HEAD','POST'], true)) {
            http_response_code(405); header('Allow: GET, HEAD, POST'); return;
        }
        $query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
        if (!preg_match('/^view=([a-f0-9]{32})$/D', $query, $m)) {
            http_response_code(400); return;
        }
        $view = $m[1];
        if ($method === 'HEAD') { http_response_code(200); return; }
        if ($method === 'GET') { self::render($view); return; }
        if (!self::sameOrigin()) { http_response_code(403); return; }

        $action = $_POST['action'] ?? null;
        if (!in_array($action, ['request', 'verify'], true)) { http_response_code(400); return; }
        try {
            $value = $_COOKIE[self::cookieName($view)] ?? null;
            if (!is_string($value)) throw new RuntimeException('HISTORICAL_VIEW_INVALID');
            $old = self::parseCookie($value);
            HistoricalPaymentAccess::loadPrivateCheckout($publicRoot);
            $config = require dirname(__DIR__, 2) . '/config/sif.php';
            $service = new HistoricalPaymentAccess(
                ConnectionFactory::makeLegacy($config), ConnectionFactory::make($config), $config);
            $scope = $service->resolve($old['prefix'], $old['token']);
            $otp = $service->otp($scope);
            if ($action === 'request') {
                $email = $_POST['email'] ?? null;
                if (!is_string($email)) throw new RuntimeException('HISTORICAL_INPUT_INVALID');
                $otp->assertRecoveryRecipient($scope['token'], $email);
                $result = $otp->request($scope['token']);
                if (($result['already_verified'] ?? false) !== true) {
                    self::render($view, 'request'); return;
                }
            } else {
                $code = $_POST['code'] ?? null;
                if (!is_string($code) || !preg_match('/^[0-9]{6}$/D', $code))
                    throw new RuntimeException('HISTORICAL_INPUT_INVALID');
                $result = $otp->verify($scope['token'], $code);
                if (($result['verified'] ?? false) !== true)
                    throw new RuntimeException('HISTORICAL_GRANT_REQUIRED');
            }

            // Refresh scope, product, revocation and recipient grant before issuing
            // the new link. Scope changes between request and verify fail closed.
            $fresh = $service->resolve($old['prefix'], $old['token']);
            if ($fresh['source'] !== $scope['source'] || $fresh['idpag'] !== $scope['idpag']
                || ($fresh['id_insc'] ?? null) !== ($scope['id_insc'] ?? null))
                throw new RuntimeException('HISTORICAL_SCOPE_CHANGED');
            $canonical = $service->canonical($fresh);
            $prefix = $canonical['prefix'];
            $endpoint = PayBrowserPrivacy::TOKEN_ROUTES[$prefix];
            $newView = bin2hex(random_bytes(8));
            // Use existing private browser transport; never expose a newly signed
            // token in a URL or HTML. The view selector alone authorizes nothing.
            if (!setcookie(PayBrowserPrivacy::cookieName($endpoint, $newView),
                $canonical['token'], PayBrowserPrivacy::cookieOptions($endpoint))) {
                throw new RuntimeException('HISTORICAL_COOKIE_UNAVAILABLE');
            }
            setcookie(self::cookieName($view), '', self::cookieOptions(true));
            header('Location: /' . $prefix . '/?view=' . $newView, true, 303);
        } catch (Throwable $error) {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            // No exception details, token, IDPAG, addresses, or scope in the log.
            // Always return the same request-stage message whether an address exists or not.
            self::render($view, $action === 'request' ? 'request' : 'verify');
        }
    }

    private static function render(string $view, string $stage = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        $url = self::PATH . '?view=' . $view; // validated hex only
        $status = match ($stage) {
            'request' => 'Si les dades coincideixen amb el pagament, rebràs un codi temporal al correu autoritzat.',
            'verify' => 'No hem pogut verificar l’accés. Revisa el codi o torna a sol·licitar-lo.',
            default => '',
        };
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Recuperar el pagament · PrisMa</title><style>body{font-family:system-ui,sans-serif;color:#222;margin:0;background:#f4f7fa}'
            . 'main{max-width:38rem;margin:3rem auto;padding:1.5rem;background:white;border-radius:.5rem}label,input,button{display:block}'
            . 'input{box-sizing:border-box;width:100%;padding:.7rem;margin:.5rem 0 1rem;border:1px solid #777;border-radius:.25rem}'
            . 'button{background:#215a83;color:white;padding:.7rem 1rem;border:0;border-radius:.25rem;cursor:pointer}form{margin:1.5rem 0}'
            . 'a{color:#215a83}aside{background:#e8f2f9;padding:1rem}</style></head><body><main>'
            . '<h1>Recuperar l’enllaç de pagament</h1><p>El teu enllaç correspon al sistema de pagament anterior. Verifica el correu del pagador autoritzat per continuar amb el sistema actual. No cal tornar-te a inscriure.</p>';
        if ($status !== '') echo '<aside role="status">' . $status . '</aside>';
        echo '<form method="post" action="' . $url . '"><input type="hidden" name="action" value="request">'
            . '<label for="email">Correu electrònic del pagador autoritzat</label>'
            . '<input id="email" name="email" type="email" maxlength="254" autocomplete="email" required>'
            . '<button type="submit">Sol·licita el codi d’accés</button></form>'
            . '<form method="post" action="' . $url . '"><input type="hidden" name="action" value="verify">'
            . '<label for="code">Codi temporal de 6 xifres</label>'
            . '<input id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>'
            . '<button type="submit">Verifica i continua al pagament</button></form>'
            . '<p>Si no pots recuperar l’accés o ja has pagat, contacta amb <a href="mailto:suport.informatic@prisma.cat">suport informàtic</a> abans d’iniciar un altre pagament.</p></main></body></html>';
    }
}
