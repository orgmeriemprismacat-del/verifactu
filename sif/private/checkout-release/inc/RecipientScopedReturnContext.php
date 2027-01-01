<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');

/** Opaque read capability for one exact independent SIF intent. */
final class RecipientScopedReturnContext
{
    private const SESSION = 'PRISMA_PAY_RECIPIENT_RETURN';
    private const KEY = 'recipient_return_v1';
    private const TTL = 43200;

    public static function assertSameOriginPost(): void
    {
        self::assertHost();
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($origin !== PrismaPayUrls::base() && !($origin === 'null' && $site === 'same-origin'))
            || ($site !== '' && $site !== 'same-origin')) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_ORIGIN_INVALID', 403);
        }
    }

    public static function remember(array $intent, string $checkoutToken, ?array $scope = null): string
    {
        self::assertSameOriginPost();
        $identity = self::identity($intent);
        RecipientScopedCheckout::token($identity['source_type'], $checkoutToken, $identity['idpag']);
        $balance = self::snapshot($intent, $scope);
        self::open(false);
        try {
            $entries = $_SESSION[self::KEY] ?? [];
            if (!is_array($entries)) throw new RuntimeException('RECIPIENT_RETURN_SESSION_INVALID', 503);
            foreach ($entries as $view => $entry) {
                if (!is_array($entry) || !is_int($entry['expires_at'] ?? null) || $entry['expires_at'] <= time()) {
                    unset($entries[$view]); continue;
                }
                if (($entry['identity'] ?? null) === $identity && ($entry['origin'] ?? null) === PrismaPayUrls::base()
                    && is_string($view) && preg_match('/^[a-f0-9]{32}$/D', $view)) {
                    // Retain the read-capability lifetime while allowing an
                    // authenticated renewed checkout handoff for this family.
                    $entries[$view]['checkout_token'] = $checkoutToken;
                    $entries[$view]['balance'] ??= $balance;
                    $_SESSION[self::KEY] = $entries;
                    return $view;
                }
            }
            if (count($entries) >= 32) throw new RuntimeException('RECIPIENT_RETURN_SESSION_LIMIT', 409);
            do { $view = bin2hex(random_bytes(16)); } while (isset($entries[$view]));
            $entries[$view] = ['identity' => $identity, 'origin' => PrismaPayUrls::base(), 'balance' => $balance,
                'expires_at' => time() + self::TTL, 'checkout_token' => $checkoutToken,
                'request_key' => $intent['request_key'] ?? null];
            $_SESSION[self::KEY] = $entries;
            return $view;
        } finally { session_write_close(); }
    }

    /** Only amounts for the confirmed selection, from the SIF-validated billing session. */
    private static function snapshot(array $intent, ?array $scope): ?array
    {
        $ids = $intent['selected_inscription_ids'] ?? null;
        if (!$scope || !is_array($ids) || !$ids || !is_array($scope['lines'] ?? null)
            || $scope['source_type'] !== $intent['source_type'] || $scope['idpag'] !== $intent['idpag']) return null;
        $total = $pending = $found = 0;
        foreach ($scope['lines'] as $line) {
            if (!in_array($line['id_insc'], $ids, true)) continue;
            $total += RedsysExactMoney::cents($line['net_amount']);
            $pending += RedsysExactMoney::cents($line['pending_amount']);
            ++$found;
        }
        if ($found !== count($ids) || $pending > $total) return null;
        return ['paid'=>$total - $pending, 'pending'=>$pending, 'amount'=>$intent['expected_amount']];
    }

    /** A view can read its own historical summary. Never reopen checkout or fetch a new scope. */
    public static function summary(string $view, array $payment): ?array
    {
        $state = $payment['status'] ?? null;
        if (!in_array($state, ['CONFIRMED','REJECTED'], true)
            && !($state === 'CANCELLED' && ($payment['retry_verified'] ?? false) === true)) return null;
        $balance = self::entry($view)['balance'] ?? null;
        if (!$balance || !is_string($balance['amount'] ?? null)
            || $balance['amount'] !== ($payment['receipt_amount'] ?? null)) return null;
        $amount = RedsysExactMoney::cents($balance['amount']);
        if ($amount <= 0 || $amount > $balance['pending']) return null;
        $applied = $state === 'CONFIRMED' ? $amount : 0;
        $money = static fn(int $c): string => sprintf('%d.%02d', intdiv($c, 100), $c % 100);
        return ['paid'=>$money($balance['paid'] + $applied), 'pending'=>$money($balance['pending'] - $applied)];
    }

    public static function resolve(mixed $view): array
    {
        return self::entry($view)['identity'];
    }

    /** A new payment still requires the original, unexpired checkout authority. */
    public static function continuation(mixed $view): ?array
    {
        $entry = self::entry($view);
        try {
            RecipientScopedCheckout::token($entry['identity']['source_type'], $entry['checkout_token'], $entry['identity']['idpag']);
        } catch (Throwable) { return null; }
        return ['source_type' => $entry['identity']['source_type'], 'idpag' => $entry['identity']['idpag'],
            'checkout_token' => $entry['checkout_token'], 'request_key' => $entry['request_key'] ?? null];
    }

    private static function entry(mixed $view): array
    {
        self::assertHost();
        if (!is_string($view) || !preg_match('/^[a-f0-9]{32}$/D', $view)) {
            throw new RuntimeException('RECIPIENT_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        $cookie = $_COOKIE[self::SESSION] ?? null;
        if (!is_string($cookie) || !preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie)) {
            throw new RuntimeException('RECIPIENT_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        self::open(true);
        $entry = $_SESSION[self::KEY][$view] ?? null;
        if (!is_array($entry) || ($entry['origin'] ?? null) !== PrismaPayUrls::base()
            || !is_int($entry['expires_at'] ?? null) || $entry['expires_at'] <= time()
            || !is_array($entry['identity'] ?? null)) {
            throw new RuntimeException('RECIPIENT_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        self::identity($entry['identity']);
        return $entry;
    }

    private static function identity(array $input): array
    {
        if (!in_array($input['source_type'] ?? null, ['PACK', 'GRUP'], true)
            || !is_int($input['idpag'] ?? null) || $input['idpag'] < 1
            || !is_string($input['uuid_intent'] ?? null)
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $input['uuid_intent'])
            || !is_string($input['ds_order'] ?? null)
            || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $input['ds_order'])) {
            throw new RuntimeException('RECIPIENT_RETURN_IDENTITY_INVALID', 409);
        }
        return ['source_type' => $input['source_type'], 'idpag' => $input['idpag'],
            'uuid_intent' => $input['uuid_intent'], 'ds_order' => $input['ds_order']];
    }

    private static function assertHost(): void
    {
        if (!RecipientScopedCheckout::enabled()
            || ($_SERVER['HTTP_HOST'] ?? '') !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)) {
            throw new RuntimeException('RECIPIENT_RETURN_HOST_INVALID', 403);
        }
    }

    private static function open(bool $readOnly): void
    {
        if (session_status() !== PHP_SESSION_NONE) throw new RuntimeException('RECIPIENT_RETURN_SESSION_ACTIVE', 503);
        ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
        session_name(self::SESSION);
        $cookie = $_COOKIE[self::SESSION] ?? null;
        session_id(is_string($cookie) && preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) ? $cookie : '');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Lax']);
        if (!session_start($readOnly ? ['read_and_close' => true] : [])) {
            throw new RuntimeException('RECIPIENT_RETURN_SESSION_UNAVAILABLE', 503);
        }
    }
}
