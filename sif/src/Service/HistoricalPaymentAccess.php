<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/** Legacy links locate candidates only; never authorize payment or disclosure. */
final class HistoricalPaymentAccess
{
    public const FLAG = 'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED';

    public static function enabled(): bool
    {
        return getenv(self::FLAG) === '1'
            && in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true);
    }

    public static function legacyShape(string $token): bool
    {
        if (strlen($token) > 2048 || !preg_match('#^[A-Za-z0-9+/]+={0,2}$#D', $token)) return false;
        $raw = base64_decode($token, true);
        return is_string($raw) && strlen($raw) >= 64 && (strlen($raw) - 48) % 16 === 0
            && base64_encode($raw) === $token;
    }

    private static function positiveInt(mixed $value): int
    {
        $raw = (string) $value;
        $id = (int) $raw;
        if ($id < 1 || (string) $id !== $raw) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        return $id;
    }

    /** All IDPAG members, not just active ones, must have an unambiguous product. */
    public static function scope(array $rows, string $route): array
    {
        if ($rows === [] || count($rows) > 2000) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        $types = [];
        $seen = [];
        $active = 0;
        foreach ($rows as $row) {
            $id = self::positiveInt($row['ID'] ?? '');
            if (isset($seen[$id])) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
            $seen[$id] = true;
            $type = match ((string) ($row['TIPUS_INSC'] ?? '')) {
                '', 'I', 'R' => 'CURS', 'P' => 'PACK', 'G' => 'GRUP',
                default => throw new RuntimeException('HISTORICAL_SCOPE_INVALID'),
            };
            $types[$type] = true;
            if (in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)) ++$active;
        }
        if (count($types) !== 1) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        $source = array_key_first($types);
        if ($source === 'CURS') {
            if ($route !== 'pagament' || count($rows) !== 1 || $active !== 1)
                throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
            return ['source' => $source, 'id_insc' => self::positiveInt($rows[0]['ID'])];
        }
        if ($route !== 'pagaments' || $active < ($source === 'PACK' ? 2 : 1))
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        return ['source' => $source];
    }

    public static function assertCanonicalGates(string $source): void
    {
        if (!self::enabled() || !PaymentAccessOtpService::enabled()
            || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1') {
            throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
        }
        if ($source === 'CURS') {
            if (getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') !== '1'
                || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') !== '1')
                throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
        } elseif (in_array($source, ['PACK', 'GRUP'], true)) {
            if (!GroupedPaymentAccessOtpService::enabled()
                || getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') !== '1')
                throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
            if ($source === 'PACK' && getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') !== '1')
                throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
            if ($source === 'GRUP' && (getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') !== '1'
                || getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED') !== '1'))
                throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
        } elseif ($source === 'REGAL') {
            if (!PaymentAccessOtpService::giftEnabled())
                throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
        } else {
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        }
    }

    /** Resolve canonical files only from the private PAY mirror, not public paths. */
    public static function loadPrivateCheckout(string $publicRoot): void
    {
        $configured = (string) getenv('SIF_PAY_WEB_ROOT');
        $root = $configured === '' ? false : realpath($configured);
        $public = realpath($publicRoot);
        if ($root === false || $public === false || $root === $public
            || str_starts_with($root . DIRECTORY_SEPARATOR, $public . DIRECTORY_SEPARATOR))
            throw new RuntimeException('HISTORICAL_PRIVATE_ROOT_INVALID');
        foreach (['inc/LegacyPaymentToken.php', 'CourseCheckoutToken.php',
                  'GroupCheckoutToken.php', 'PackCheckoutToken.php',
                  'inc/GroupedPaymentAccessToken.php', 'GiftLegacyLinkToken.php',
                  'GiftCheckoutToken.php'] as $logical) {
            $file = realpath($root . DIRECTORY_SEPARATOR . $logical);
            if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file))
                throw new RuntimeException('HISTORICAL_PRIVATE_ROOT_INVALID');
            require_once $file;
        }
    }

    public function __construct(private PDO $web, private PDO $sif, private array $config) {}

    /** Active unique key only. Rotated/absent keys require separately approved recovery. */
    public function resolve(string $route, string $legacyToken): array
    {
        if (!self::enabled() || !self::legacyShape($legacyToken))
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        $q = $this->web->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
            AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
        $q->execute(['keyEncriptar']);
        $keys = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($keys) !== 1 || !is_string($keys[0]) || $keys[0] === '')
            throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE');
        $key = $keys[0];
        if ($route === 'regal/pagament') {
            self::assertCanonicalGates('REGAL');
            $code = \GiftLegacyLinkToken::verify($legacyToken, $key, 'payment');
            $q = $this->web->prepare('SELECT ID,CODI FROM regal WHERE CODI=? LIMIT 2');
            $q->execute([$code]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || (string) $rows[0]['CODI'] !== $code)
                throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
            $giftId = self::positiveInt($rows[0]['ID']);
            // idpag is the existing gift OTP service's internal scope convention;
            // it is the regal.ID, never an academic IDPAG.
            return ['source' => 'REGAL', 'idpag' => $giftId, 'gift_code' => $code,
                'key' => $key, 'token' => \GiftCheckoutToken::issue($giftId)];
        }
        $idpag = \LegacyPaymentToken::decode($legacyToken, $key);
        $q = $this->web->prepare('SELECT ID,TIPUS_INSC, `INSC CURS` FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001');
        $q->execute([$idpag]);
        $scope = self::scope($q->fetchAll(PDO::FETCH_ASSOC), $route);
        self::assertCanonicalGates($scope['source']);
        $scope['idpag'] = $idpag;
        $scope['key'] = $key;
        // These short-lived internal tokens are never returned to the unverified browser.
        $scope['token'] = match ($scope['source']) {
            'CURS' => \CourseCheckoutToken::issue($idpag, $scope['id_insc']),
            'PACK' => \PackCheckoutToken::issue($idpag),
            'GRUP' => \GroupCheckoutToken::issue($idpag),
        };
        return $scope;
    }

    public function otp(array $scope): PaymentAccessOtpService|GroupedPaymentAccessOtpService
    {
        return in_array($scope['source'], ['CURS', 'REGAL'], true)
            ? new PaymentAccessOtpService($this->sif, $this->web, $this->config)
            : new GroupedPaymentAccessOtpService($this->sif, $this->web, $this->config);
    }

    /** Only after the OTP service revalidates the current grant. */
    public function canonical(array $scope): array
    {
        $this->otp($scope)->verifiedPayer($scope['token']);
        if ($scope['source'] === 'CURS') {
            return ['prefix' => 'pagament', 'token' => $scope['token']];
        }
        if ($scope['source'] === 'REGAL') {
            return ['prefix' => 'regal/pagament', 'token' => \GiftLegacyLinkToken::issue(
                $scope['gift_code'], $scope['key'], 'payment')];
        }
        $now = new \DateTimeImmutable('now');
        return ['prefix' => 'pagaments', 'token' => \GroupedPaymentAccessToken::encode(
            $scope['idpag'], $scope['key'], $now->modify('+30 minutes'), $now)];
    }
}
