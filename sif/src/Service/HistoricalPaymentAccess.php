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
        if ($scope['source']==='CURS') {
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($this->sif,$scope['id_insc'],$idpag);
            // Legacy locator must never promote a superseded payer version.
            CoursePayerEvents::admitVersion($this->sif,$idpag,$legacyToken);
        } elseif ($scope['source']==='GRUP') {
            (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($this->sif,$idpag);
        }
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

    /**
     * Durable invitation for an already authorized, current academic notice.
     * Caller MUST own the committed event and a fresh authoritative economic
     * snapshot for this exact enrollment. This private service is not an API
     * authorization check. WEB amounts below are a projection consistency
     * check, not an independent financial or fiscal determination.
     *
     * Uses the existing historical locator and existing OTP reader. Does not
     * create a checkout token, challenge, payment, invoice or email. The payer
     * is resolved again by OTP when the invitation is opened. A different
     * academic recipient does not inherit the payer's access.
     */
    public function issueEnrollmentInvitation(array $notice, string $environment): string
    {
        $targets = ['development'=>['sif_dev','web_dev'], 'preproduction'=>['sif_pre','web_pre']];
        if (!isset($targets[$environment]) || getenv('SIF_ENV') !== $environment || !self::enabled()
            || $this->sif->inTransaction() || $this->web->inTransaction()
            || $this->sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $this->web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $this->sif->query('SELECT DATABASE()')->fetchColumn() !== $targets[$environment][0]
            || $this->web->query('SELECT DATABASE()')->fetchColumn() !== $targets[$environment][1]) {
            throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED', 503);
        }
        $id = self::positiveInt($notice['enrollment_id'] ?? '');
        $idpag = self::positiveInt($notice['idpag'] ?? '');
        $type = $notice['enrollment_type'] ?? null;
        $source = match ($type) {
            '', 'I', 'R' => 'CURS', 'P' => 'PACK', 'G' => 'GRUP',
            default => throw new RuntimeException('HISTORICAL_SCOPE_INVALID', 409),
        };
        self::assertCanonicalGates($source);
        $email = $notice['student_email'] ?? null;
        $due = $notice['outstanding_cents'] ?? null;
        $edition = $notice['edition_id'] ?? null;
        $expectedTotal = $notice['total_cents'] ?? null;
        $expectedPaid = $notice['paid_cents'] ?? null;
        if (!is_int($expectedTotal) || !is_int($expectedPaid) || $expectedPaid < 0 || $expectedTotal < $expectedPaid
            || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !is_int($due) || $due <= 0 || !is_string($edition) || $edition === ''
            || !is_string($notice['operation_id'] ?? null)
            || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $notice['operation_id'])) {
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID', 409);
        }
        $q = $this->web->prepare('SELECT ID,IDPAG,TIPUS_INSC,`INSC CURS`,`ANY`,MES,CURS,CORREU,A_PAGAR,PAGAMENT,
            TIPUS_DESC,VALID_DESC,correu_pendent_inici,correu_pendent_inici_gen
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001');
        $q->execute([$idpag]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $route = $source === 'CURS' ? 'pagament' : 'pagaments';
        $scope = self::scope($rows, $route);
        $matched = array_values(array_filter($rows, static fn(array $r): bool => (string)$r['ID'] === (string)$id));
        if ($scope['source'] !== $source || count($matched) !== 1) {
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID', 409);
        }
        $row = $matched[0];
        $total = self::noticeCents($row['A_PAGAR'] ?? null);
        $paid = self::noticeCents(in_array($row['PAGAMENT'] ?? null, [null,''], true) ? '0' : $row['PAGAMENT']);
        if ((string)$row['IDPAG'] !== (string)$idpag || (string)$row['TIPUS_INSC'] !== $type
            || (string)$row['INSC CURS'] !== '0'
            || ((string)($row['correu_pendent_inici'] ?? '') !== '1'
                && (string)($row['correu_pendent_inici_gen'] ?? '') !== '1')
            // Preserve the established continuation-link rule for USOC.
            || ($source === 'CURS' && (string)($row['TIPUS_DESC'] ?? '') === '4'
                && (string)($row['VALID_DESC'] ?? '') !== '1')
            || ((string)$row['ANY'] . (string)$row['CURS'] . (string)$row['MES']) !== $edition
            || strcasecmp(trim((string)$row['CORREU']), trim($email)) !== 0
            || $total === null || $paid === null || $total !== $expectedTotal || $paid !== $expectedPaid
            || $total - $paid !== $due) {
            throw new RuntimeException('HISTORICAL_NOTICE_SCOPE_CHANGED', 409);
        }
        // The notice is only valid for a currently active course edition.
        $q = $this->web->prepare('SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2');
        $q->execute([$row['ANY'], $row['MES'], $row['CURS']]);
        $states = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($states) !== 1 || (string)$states[0] !== '1') {
            throw new RuntimeException('HISTORICAL_NOTICE_SCOPE_CHANGED', 409);
        }
        if ($source === 'CURS') {
            $versioned=(new PaymentAccessOtpService($this->sif,$this->web,$this->config))
                ->noticeInvitation($id,$idpag,hash('sha256',strtolower(trim($email))));
            if ($versioned!==null) return $versioned;
        } else {
            GroupedPaymentAccessOtpService::assertEnabled();
            if ($source === 'GRUP') {
                (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($this->sif, $idpag);
            }
            $contact=GroupedPaymentAccessIdentity::contact($this->sif,$this->web,['source'=>$source,'idpag'=>$idpag]);
            if (!hash_equals($contact['email_hash'],hash('sha256',strtolower(trim($email))))) {
                throw new RuntimeException('PAYMENT_NOTICE_RECIPIENT_CHANGED',409);
            }
        }
        $url = (new CoursePaymentContinuationLink())->bookmarkableInvitationUrl($this->web, $idpag, $environment, $source);
        if ($url === null) throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE', 503);
        return $url;
    }

    private static function noticeCents(mixed $value): ?int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', (string)$value, $m) !== 1) {
            return null;
        }
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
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
