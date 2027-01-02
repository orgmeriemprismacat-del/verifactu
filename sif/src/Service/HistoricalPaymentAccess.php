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

    public static function nativeShape(string $route, string $token): bool
    {
        if ($route === 'pagaments') return strlen($token)<=2048
            && preg_match('/^(?:gp3[.](?:PACK|GRUP)|(?:gp3|gp4)[.](?:PACK|GRUP)[.][1-9][0-9]*|gp5[.](?:PACK|GRUP)[.](?:0|[1-9][0-9]*))[.][A-Za-z0-9_-]+$/D',$token)===1;
        return $route === 'pagament' && strlen($token) <= 256
            && preg_match('/^(?:ci2[.][1-9][0-9]*[.][a-f0-9]{64}|ci3[.][A-Za-z0-9_-]{39,252})$/D', $token) === 1;
    }

    public static function productionPermanentShape(string $route,string $token): bool
    {
        return ($route==='pagament' && preg_match('/^ct3[.][A-Za-z0-9_-]{39,252}$/D',$token)===1)
            || ($route==='pagaments' && preg_match('/^gt3[.](PACK|GRUP)[.][A-Za-z0-9_-]{39,380}$/D',$token)===1);
    }

    public static function candidateShape(string $route, string $token): bool
    {
        return self::nativeShape($route, $token) || self::productionPermanentShape($route,$token) || self::legacyShape($token)
            || ($route==='pagaments' && strlen($token)<=2048 && preg_match('/^(?:gp2[.]|gl1[.](?:PACK|GRUP)[.])[A-Za-z0-9_-]+$/D',$token)===1)
            || ($route==='regal/pagament' && strlen($token)<=2048 && preg_match('/^v2[.][A-Za-z0-9_-]+$/D',$token)===1);
    }

    public static function candidateEnabled(string $route, string $token): bool
    {
        if (getenv('SIF_ENV') === 'production') {
            if ($route === 'pagaments') {
                return GroupedPaymentAccessOtpService::enabled() && self::candidateShape($route, $token)
                    && (self::nativeShape($route, $token)
                        ? getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') === '1'
                        : (getenv(self::FLAG) === '1' || ((str_starts_with($token,'gl1.') || self::productionPermanentShape($route,$token)) && getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') === '1')));
            }
            if ($route === 'regal/pagament') {
                return PaymentAccessOtpService::giftEnabled() && getenv(self::FLAG) === '1' && self::candidateShape($route,$token);
            }
            return $route === 'pagament' && PaymentAccessOtpService::courseProductionEnabled()
                && (self::nativeShape($route, $token) || self::productionPermanentShape($route,$token) || self::legacyShape($token));
        }
        if (self::productionPermanentShape($route,$token)) return false;
        return self::nativeShape($route, $token)
            ? in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            : self::enabled();
    }

    /** A locator for an active enrollment is not necessarily a payable debt. */
    public static function assertPending(array $rows): void
    {
        $pending = false;
        foreach ($rows as $row) {
            if (!in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)) continue;
            $total = \Prisma\Sif\Domain\DecimalAmount::cents($row['A_PAGAR'] ?? null);
            $paid = \Prisma\Sif\Domain\DecimalAmount::cents($row['PAGAMENT'] ?? null);
            if ($total < 0 || $paid < 0 || $paid > $total) throw new RuntimeException('HISTORICAL_BALANCE_INVALID');
            $pending = $pending || $total > $paid;
        }
        if (!$pending) throw new RuntimeException('HISTORICAL_NO_PENDING_AMOUNT');
    }

    private static function positiveInt(mixed $value): int
    {
        $raw = (string) $value;
        $id = (int) $raw;
        if ($id < 1 || (string) $id !== $raw) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        return $id;
    }

    /** Only active IDPAG members can own a new payment; historical rows remain untouched. */
    public static function scope(array $rows, string $route): array
    {
        if ($rows === [] || count($rows) > 2000) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        $types = [];
        $seen = [];
        $active = [];
        foreach ($rows as $row) {
            $id = self::positiveInt($row['ID'] ?? '');
            if (isset($seen[$id])) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
            $seen[$id] = true;
            if (!in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)) continue;
            $active[] = $id;
            $type = match ((string) ($row['TIPUS_INSC'] ?? '')) {
                '', 'I', 'R' => 'CURS', 'P' => 'PACK', 'G' => 'GRUP',
                default => throw new RuntimeException('HISTORICAL_SCOPE_INVALID'),
            };
            $types[$type] = true;
        }
        if (count($types) !== 1) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        $source = array_key_first($types);
        if ($source === 'CURS') {
            if ($route !== 'pagament' || count($active) !== 1)
                throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
            return ['source' => $source, 'id_insc' => $active[0]];
        }
        if ($route !== 'pagaments' || count($active) < ($source === 'PACK' ? 2 : 1))
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        return ['source' => $source];
    }

    public static function assertCanonicalGates(string $source, bool $native = false): void
    {
        if (getenv('SIF_ENV') === 'production') {
            if (in_array($source, ['PACK', 'GRUP'], true) && GroupedPaymentAccessOtpService::productionSource($source)
                && ($native ? getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') === '1'
                            : getenv(self::FLAG) === '1')) return;
            if ($source === 'REGAL' && !$native && PaymentAccessOtpService::giftEnabled()
                && getenv(self::FLAG) === '1') return;
            if ($source !== 'CURS' || !PaymentAccessOtpService::courseProductionEnabled())
                throw new RuntimeException('HISTORICAL_RECOVERY_DISABLED');
            return;
        }
        if ((!$native && !self::enabled()) || !PaymentAccessOtpService::enabled()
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

    /**
     * Select only the codecs needed for this route. The token shape selects
     * dependencies, never proves its identity; resolve() still authenticates
     * it and asserts all canonical gates, scope, OTP and revocation.
     */
    public static function privateCheckoutCodecPaths(string $route, string $token): array
    {
        if (!self::candidateShape($route, $token)) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        if ($route === 'pagament') {
            return (self::nativeShape($route, $token) || self::productionPermanentShape($route,$token)) ? ['CourseCheckoutToken.php']
                : ['inc/LegacyPaymentToken.php', 'CourseCheckoutToken.php'];
        }
        if ($route === 'pagaments') {
            $paths = ['inc/GroupedPaymentAccessToken.php', 'GroupCheckoutToken.php', 'PackCheckoutToken.php'];
            // Native and gp2 do not use the legacy CBC codec.
            if (!self::nativeShape($route, $token) && !str_starts_with($token, 'gp2.') && !str_starts_with($token,'gl1.') && !self::productionPermanentShape($route,$token))
                array_unshift($paths, 'inc/LegacyPaymentToken.php');
            return $paths;
        }
        if ($route === 'regal/pagament') return ['GiftLegacyLinkToken.php', 'GiftCheckoutToken.php'];
        throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
    }

    /** Resolve canonical files only from the private PAY mirror, not public paths. */
    public static function loadPrivateCheckout(string $publicRoot, bool $nativeCourse = false,
        ?string $route = null, ?string $token = null): void
    {
        $configured = trim((string) getenv('SIF_PAY_WEB_ROOT'));
        $root = $configured === '' ? false : realpath($configured);
        $public = realpath($publicRoot);
        if ($root === false || $public === false || $root === $public
            || str_starts_with($root . DIRECTORY_SEPARATOR, $public . DIRECTORY_SEPARATOR)
            || str_starts_with($public . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR))
            throw new RuntimeException('HISTORICAL_PRIVATE_ROOT_INVALID');
        // Signed CURS invitations use only the course codec. An unrelated
        // PACK/GRUP/REGAL deployment must not prevent this OTP exchange.
        if (($route === null) !== ($token === null)) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        $codecs = $route !== null ? self::privateCheckoutCodecPaths($route, $token)
            : ($nativeCourse ? ['CourseCheckoutToken.php'] : [
                'inc/LegacyPaymentToken.php', 'CourseCheckoutToken.php',
                'GroupCheckoutToken.php', 'PackCheckoutToken.php',
                'inc/GroupedPaymentAccessToken.php', 'GiftLegacyLinkToken.php',
                'GiftCheckoutToken.php']);
        foreach ($codecs as $logical) {
            $file = realpath($root . DIRECTORY_SEPARATOR . $logical);
            if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file))
                throw new RuntimeException('HISTORICAL_PRIVATE_ROOT_INVALID');
            require_once $file;
        }
    }

    public function __construct(private PDO $web, private PDO $sif, private array $config) {}

    /**
     * Old keys are recovery-only. An empty allowlist does not enable retired
     * secrets; a configured fingerprint must map to a retained WEB params row.
     * Never copy a key into config, a token, audit or a response.
     */
    public static function retiredKeyFingerprints(string $raw): array
    {
        if (trim($raw)==='') return [];
        $entries=array_map('trim',explode(',',$raw));
        if (count($entries)>64) throw new RuntimeException('HISTORICAL_KEY_ALLOWLIST_INVALID');
        foreach ($entries as $entry) {
            if (!preg_match('/^[a-f0-9]{64}$/D',$entry))
                throw new RuntimeException('HISTORICAL_KEY_ALLOWLIST_INVALID');
        }
        return array_values(array_unique($entries));
    }

    private function recoveryKeys(array $active): array
    {
        if (count($active)>1 || ($active!==[] && (!is_string($active[0]) || $active[0]==='')))
            throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE');
        $keys=[];
        foreach ($active as $key) $keys[hash('sha256',$key)]=$key;
        $allowed=self::retiredKeyFingerprints((string)getenv('SIF_HISTORICAL_RETIRED_KEY_SHA256_ALLOWLIST'));
        if ($allowed!==[]) {
            $marks=implode(',',array_fill(0,count($allowed),'?'));
            $q=$this->web->prepare("SELECT DISTINCT BINARY VALOR AS VALOR FROM params
                WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND DATAF<CURRENT_TIMESTAMP
                  AND SHA2(VALOR,256) IN ($marks) LIMIT 65");
            $q->execute(array_merge(['keyEncriptar'],$allowed));
            $rows=$q->fetchAll(PDO::FETCH_COLUMN);
            if (count($rows)>64) throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE');
            foreach ($rows as $key) {
                if (!is_string($key)||$key===''||!in_array(hash('sha256',$key),$allowed,true))
                    throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE');
                $keys[hash('sha256',$key)]=$key;
            }
        }
        if ($keys===[]) throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE');
        return array_values($keys);
    }

    /** Require exactly one cryptographic match; the resulting ID is still only a locator. */
    public static function recoverLocator(array $keys, callable $decode): mixed
    {
        $matches=[];
        foreach ($keys as $key) {
            try { $matches[]=$decode($key); }
            catch (RuntimeException|\InvalidArgumentException) { /* generic denial below */ }
        }
        if (count($matches)!==1) throw new RuntimeException('HISTORICAL_KEY_OR_TOKEN_INVALID');
        return $matches[0];
    }

    /** Existing TALLER uses the same legacy /pagament route. Only the exact
     * active, unique TALLER locator with the current key keeps its old renderer.
     * No CURS, PACK or GRUP can use this compatibility branch. */
    public function isProductionLegacyTaller(string $token): bool
    {
        if (getenv('SIF_ENV') !== 'production' || !self::candidateEnabled('pagament', $token)
            || !self::legacyShape($token)) return false;
        $q = $this->web->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
            AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
        $q->execute(['keyEncriptar']);
        $keys = $q->fetchAll(PDO::FETCH_COLUMN);
        $q->closeCursor();
        if (count($keys) !== 1 || !is_string($keys[0]) || $keys[0] === '') return false;
        $idpag = \LegacyPaymentToken::decode($token, $keys[0]);
        $q = $this->web->prepare('SELECT TIPUS_INSC, `INSC CURS` FROM inscripcions WHERE IDPAG=? AND `INSC CURS` IN (\'0\', \'1\', \'M\') LIMIT 2');
        $q->execute([$idpag]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $q->closeCursor();
        return count($rows) === 1 && ($rows[0]['TIPUS_INSC'] ?? null) === 'T'
            && in_array((string)($rows[0]['INSC CURS'] ?? ''), ['0','1'], true);
    }

    public function resolve(string $route, string $legacyToken): array
    {
        $native = self::nativeShape($route, $legacyToken);
        if (!self::candidateEnabled($route, $legacyToken) || !self::candidateShape($route, $legacyToken))
            throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        // A modern invitation must not depend on the rotating legacy CBC key.
        if ($native) {
            if ($route === 'pagaments') {
                $group = \GroupedPaymentAccessToken::decodeNative($legacyToken);
                return $this->resolveEnrollment($route,$group['idpag'],'',$group['source'],$group['version']??0)
                    + ['authenticated_locator' => true];
            }
            $source = 'CURS';
            self::assertCanonicalGates($source, true);
            return $this->resolveEnrollment($route, \CourseCheckoutToken::verifyInvitation($legacyToken, $source), '', $source)
                + ['authenticated_locator' => true];
        }
        if (self::productionPermanentShape($route,$legacyToken)) {
            if ($route === 'pagaments') {
                $group = \GroupedPaymentAccessToken::decodeProductionPermanent($legacyToken);
                return $this->resolveEnrollment($route,$group['idpag'],'',$group['source'],0,true)
                    + ['authenticated_locator'=>true];
            }
            return $this->resolveEnrollment($route,\CourseCheckoutToken::verifyProductionPermanent($legacyToken),'','CURS')
                + ['authenticated_locator'=>true];
        }
        $q = $this->web->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
            AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
        $q->execute(['keyEncriptar']);
        $keys = $q->fetchAll(PDO::FETCH_COLUMN);
        $recoveryKeys = $this->recoveryKeys($keys);
        $key = $keys[0] ?? '';
        if ($route === 'regal/pagament') {
            self::assertCanonicalGates('REGAL');
            // Gift canonical URL still relies on the ACTIVE gift key.
            if ($key==='') throw new RuntimeException('HISTORICAL_KEY_UNAVAILABLE');
            $code = self::recoverLocator($recoveryKeys,static fn($candidate) => \GiftLegacyLinkToken::verify($legacyToken,$candidate,'payment'));
            $q = $this->web->prepare('SELECT ID,CODI FROM regal WHERE CODI=? LIMIT 2');
            $q->execute([$code]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || (string) $rows[0]['CODI'] !== $code)
                throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
            $giftId = self::positiveInt($rows[0]['ID']);
            // idpag is the existing gift OTP service's internal scope convention;
            // it is the regal.ID, never an academic IDPAG.
            return ['source' => 'REGAL', 'idpag' => $giftId, 'gift_code' => $code,
                'key' => $key, 'token' => \GiftCheckoutToken::issue($giftId),
                // Only v2 authenticates the IV together with the ciphertext.
                'authenticated_locator' => str_starts_with($legacyToken, 'v2.')];
        }
        if ($route==='pagaments' && str_starts_with($legacyToken,'gl1.')) {
            $group=self::recoverLocator($recoveryKeys,static fn($candidate)=>\GroupedPaymentAccessToken::decodePermanentLegacy($legacyToken,$candidate));
            return $this->resolveEnrollment($route,$group['idpag'],$key,$group['source'],0,true)
                + ['authenticated_locator' => true];
        }
        // gp2 authenticates IV + ciphertext; bare CBC authenticates only
        // ciphertext. Never turn a recovered CBC IDPAG into disclosure authority.
        $authenticated = $route === 'pagaments' && str_starts_with($legacyToken, 'gp2.');
        $idpag = self::recoverLocator($recoveryKeys,static fn($candidate) =>
            $authenticated ? \GroupedPaymentAccessToken::decode($legacyToken,$candidate)
            : \LegacyPaymentToken::decode($legacyToken,$candidate));
        return $this->resolveEnrollment($route,$idpag,$key,null)
            + ['authenticated_locator' => $authenticated];
    }

    private function resolveEnrollment(string $route, int $idpag, string $key, ?string $nativeSource, int $version = 0,
        bool $authenticatedLegacy = false): array
    {
        $q = $this->web->prepare('SELECT ID,TIPUS_INSC, `INSC CURS`, A_PAGAR, PAGAMENT FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001');
        $q->execute([$idpag]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $scope = self::scope($rows, $route);
        if ($nativeSource !== null && $scope['source'] !== $nativeSource) throw new RuntimeException('HISTORICAL_SCOPE_INVALID');
        // gl1 authenticates the exact legacy locator but does not enable native
        // cutover: if production legacy recovery is already admitted use that gate.
        $legacyRecovery = $authenticatedLegacy && getenv('SIF_ENV') === 'production'
            && getenv(self::FLAG) === '1';
        self::assertCanonicalGates($scope['source'], $nativeSource !== null && !$legacyRecovery);
        if ($nativeSource === 'CURS') {
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($this->sif, $scope['id_insc'], $idpag);
        }
        self::assertPending($rows);
        if ($scope['source'] === 'CURS') {
            // A historical/native unversioned invitation cannot inherit a cp2
            // admission from a different tab, even for the current contact.
            if ($nativeSource !== 'CURS') {
                (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($this->sif, $scope['id_insc'], $idpag);
            }
            if (CoursePayerEvents::latest($this->sif, $idpag, 'LINK') !== null)
                throw new RuntimeException('HISTORICAL_INVITATION_SUPERSEDED');
        }
        if (in_array($scope['source'],['PACK','GRUP'],true)) {
            GroupedPaymentAccessIdentity::contact($this->sif,$this->web,[
                'source'=>$scope['source'],'idpag'=>$idpag,'version'=>$version]);
            $scope['version'] = $version;
        }
        $scope['idpag'] = $idpag;
        $scope['key'] = $key;
        // These short-lived internal tokens are never returned to the unverified browser.
        $scope['token'] = match ($scope['source']) {
            'CURS' => \CourseCheckoutToken::issue($idpag, $scope['id_insc']),
            'PACK' => \PackCheckoutToken::issue($idpag,$version),
            'GRUP' => \GroupCheckoutToken::issue($idpag,$version),
        };
        return $scope;
    }

    public function otp(array $scope): PaymentAccessOtpService|GroupedPaymentAccessOtpService
    {
        return in_array($scope['source'], ['CURS', 'REGAL'], true)
            ? new PaymentAccessOtpService($this->sif, $this->web, $this->config, $scope['source'] === 'CURS')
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
        return ['prefix' => 'pagaments', 'token' => \GroupedPaymentAccessToken::encodeCanonical(
            $scope['idpag'], $scope['source'], $now->modify('+30 minutes'), $now, $scope['version']??0)];
    }
}
