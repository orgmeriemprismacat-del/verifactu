<?php

require_once __DIR__ . "/PermanentPaymentInvitation.php";

final class GroupedPaymentAccessToken
{
    const PREFIX = 'gp2.';
    const ENROLLMENT_PREFLIGHT_BUILD = 'GROUPED-LINK-20261230-03';
    const CIPHER = 'AES-256-CBC';
    const MAC_BYTES = 32;
    const DOMAIN = "GROUPED_PAYMENT_ACCESS_V2\0";
    const MAX_LIFETIME_SECONDS = 30 * 86400;
    const CLOCK_SKEW_SECONDS = 120;

    const NATIVE_PREFIX = 'gp3.';
    const VERSIONED_PREFIX = 'gp4.';

    /** DEV transitional locator only; payment authorization remains in PAY. */
    public static function isTransitional(string $token): bool
    {
        return str_starts_with($token, 'gt1.') || str_starts_with($token, 'gt2.');
    }

    private static function transitionalKey(string $source, string $database, string $master): string
    {
        if (getenv('SIF_ENV') !== 'development' || $database !== 'web_dev'
            || !in_array($source, ['PACK','GRUP'], true) || trim($master) === '' || strlen($master) > 4096) {
            throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE', 0, new RuntimeException('GROUPED_LINK_SCOPE_OR_KEY_INVALID'));
        }
        foreach (['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED',
                  'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
                  'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED'] as $name) {
            if (!in_array(getenv($name), [false,'','0'], true)) {
                throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE', 0, new RuntimeException('GROUPED_LINK_GATE_' . $name));
            }
        }
        // CURS may already use its native OTP + revocation while PACK/GRUP
        // still run in transitional receipt mode. Partial/unknown global
        // access configuration remains a denial, never a downgrade.
        $otp = getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED');
        $revocation = getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED');
        if (!self::mixedCourseOtpMode()) {
            foreach (['SIF_PAYMENT_ACCESS_OTP_ENABLED'=>$otp,
                      'SIF_PAYMENT_LINK_REVOCATION_ENABLED'=>$revocation] as $name=>$value) {
                if (!in_array($value,[false,'','0'],true)) {
                    throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE',0,new RuntimeException('GROUPED_LINK_GATE_'.$name));
                }
            }
        }
        // The DEV projection fence protects economic writes. It is not the
        // grouped OTP/token cutover. The shared fence is already qualified
        // only by the CURS cutover + confirmed drain; do not make a read-only
        // grouped locator impossible in that combination. PAY still verifies
        // actual family, original payer/takeover, generation and source blocks.
        $fence = getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV');
        if (!in_array($fence, [false,'','0','1'], true)
            || ($fence === '1' && (getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') !== '1'
                || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') !== '1'))) {
            throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE', 0, new RuntimeException('GROUPED_LINK_COURSE_FENCE_UNQUALIFIED'));
        }
        return hash_hkdf('sha256', $master, 32, 'prisma:development:web_dev:grouped-invitation:'.$source);
    }

    /** The global pair belongs to the qualified CURS release; other products
     * have independent gates. Only a read-only grouped receipt is permitted
     * in this mixed mode, not a bypass of grouped OTP or native cutover. */
    public static function mixedCourseOtpMode(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')==='1'
            && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')==='1'
            && getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1'
            && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1'
            && in_array(getenv('SIF_AEAT_ENABLED'),[false,'','0'],true)
            && in_array(getenv('SIF_FISCAL_QR_ENABLED'),[false,'','0'],true)
            && in_array(getenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'),[false,'','0'],true)
            && in_array(getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED'),[false,'','0'],true)
            && in_array(getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED'),[false,'','0'],true);
    }

    /** Safe diagnostic only: never emit keys, tokens, SQL, flag values or raw exceptions. */
    public static function preflightFailureReason(Throwable $error): string
    {
        $allowed = [
            'GROUPED_LINK_SCOPE_OR_KEY_INVALID', 'GROUPED_LINK_COURSE_FENCE_UNQUALIFIED',
            'GROUPED_LINK_DATABASE_UNAVAILABLE', 'GROUPED_INVITATION_UNAVAILABLE',
            'GROUPED_NATIVE_INVITATION_UNAVAILABLE', 'PAY_URL_ENVIRONMENT_NOT_CONFIGURED',
            'GROUPED_LINK_GATE_SIF_AEAT_ENABLED', 'GROUPED_LINK_GATE_SIF_FISCAL_QR_ENABLED',
            'GROUPED_LINK_GATE_SIF_PAYMENT_ACCESS_OTP_ENABLED',
            'GROUPED_LINK_GATE_SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
            'GROUPED_LINK_GATE_SIF_PAYMENT_LINK_REVOCATION_ENABLED',
            'GROUPED_LINK_GATE_SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED',
            'GROUPED_LINK_GATE_SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
        ];
        $reason = 'GROUPED_LINK_UNCLASSIFIED';
        for ($e = $error, $i = 0; $e !== null && $i < 6; $e = $e->getPrevious(), $i++) {
            $message = $e->getMessage();
            if (in_array($message, $allowed, true)) $reason = $message;
            elseif (in_array($message, ['Grouped payment token lifetime not configured',
                'Grouped payment token lifetime out of allowed range'], true)) $reason = 'GROUPED_LINK_TTL_INVALID';
            elseif ($e instanceof mysqli_sql_exception) $reason = 'GROUPED_LINK_DATABASE_QUERY_FAILED';
        }
        return $reason;
    }

    private static function productionSecret(string $source): string
    {
        return match ($source) {
            'PACK' => (string)getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET'),
            'GRUP' => (string)getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'),
            default => '',
        };
    }

    public static function productionPermanentAvailable(string $source): bool
    {
        $secret = self::productionSecret($source);
        return getenv('SIF_ENV') === 'production' && strlen($secret) >= 32
            && trim($secret) !== '' && strpbrk($secret,'<>') === false;
    }

    public static function productionDirectAllowed(): bool
    {
        if (getenv('SIF_ENV') !== 'production') return false;
        foreach (['SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
                  'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'] as $name) {
            if (!in_array(getenv($name),[false,'','0'],true)) return false;
        }
        return true;
    }

    /** Initial PROD invitation, authenticated with the product secret, not CBC.
     * gt3 is a locator only; PAY must use the current grouped OTP policy. */
    public static function issueProductionPermanent(int $idpag,string $source): string
    {
        if ($idpag<1 || !self::productionPermanentAvailable($source))
            throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE',503);
        return 'gt3.'.$source.'.'.PermanentPaymentInvitation::seal((string)$idpag,
            self::productionSecret($source),'GROUPED_PROD_TRANSITIONAL|'.$source);
    }

    public static function decodeProductionPermanent(string $token): array
    {
        if (!preg_match('/^gt3[.](PACK|GRUP)[.]([A-Za-z0-9_-]{39,380})$/D',$token,$m)
            || !self::productionPermanentAvailable($m[1]))
            throw new RuntimeException('GROUPED_INVITATION_INVALID',403);
        return ['source'=>$m[1],'idpag'=>PermanentPaymentInvitation::positiveInt(
            PermanentPaymentInvitation::open($m[2],self::productionSecret($m[1]),
                'GROUPED_PROD_TRANSITIONAL|'.$m[1])),'version'=>0];
    }

    /** Resolve flags, secret, lifetime and crypto before reserving UC107/IDPAG. */
    public static function enrollmentSigner(string $source, string $database, string $master): Closure
    {
        if (getenv('SIF_ENV') === 'production') {
            if (!in_array($database,['gestio','web'],true))
                throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE',503);
            self::issueProductionPermanent(1,$source);
            return static fn(int $id): string => self::issueProductionPermanent($id,$source);
        }
        if (self::nativeEnabled($source)) {
            $expected = ['development'=>'web_dev','preproduction'=>'web_pre'][getenv('SIF_ENV')] ?? null;
            if ($database !== $expected) throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE');
            self::issuePermanent(1,$source);
            return static fn(int $id): string => self::issuePermanent($id,$source);
        }
        $key = self::transitionalKey($source,$database,$master);
        self::issuePermanentLegacy(1,$source,$key,'gt2');
        return static fn(int $id): string => self::issuePermanentLegacy($id,$source,$key,'gt2');
    }

    public static function decodeTransitional(string $token, string $database, string $master, ?DateTimeImmutable $now=null): array
    {
        if (str_starts_with($token,'gt2.')) {
            if (!preg_match('/^gt2[.](PACK|GRUP)[.]([A-Za-z0-9_-]+)$/D',$token,$m))
                throw new RuntimeException('GROUPED_INVITATION_INVALID',403);
            return self::decodePermanentLegacy($token,self::transitionalKey($m[1],$database,$master),'gt2');
        }
        if (strlen($token)>2048 || !preg_match('/^gt1[.](PACK|GRUP)[.]([A-Za-z0-9_-]+)$/D',$token,$m)) {
            throw new RuntimeException('GROUPED_INVITATION_INVALID',403);
        }
        return ['source'=>$m[1], 'idpag'=>self::decode(self::PREFIX.$m[2],
            self::transitionalKey($m[1],$database,$master),$now)];
    }

    public static function isNative(string $token): bool
    {
        return str_starts_with($token,self::NATIVE_PREFIX) || str_starts_with($token,self::VERSIONED_PREFIX)
            || str_starts_with($token,'gp5.');
    }

    /** New public invitations never carry a time limit. Canonical short gp3
     * remains separate; old gp2/gp3/gp4 continue to enforce their frozen expiry. */
    public static function issuePermanent(int $idpag,string $source,int $version=0): string
    {
        if ($idpag<1 || $version<0 || (!self::nativeEnabled($source) && !(getenv('SIF_ENV')==='production'
            && class_exists(\Prisma\Sif\Service\GroupedPaymentAccessOtpService::class)
            && \Prisma\Sif\Service\GroupedPaymentAccessOtpService::productionSource($source)
            && getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED')==='1')))
            throw new RuntimeException('GROUPED_NATIVE_INVITATION_UNAVAILABLE',503);
        $context='GROUPED_NATIVE|'.$source.'|'.$version;
        return 'gp5.'.$source.'.'.$version.'.'.PermanentPaymentInvitation::seal((string)$idpag,self::nativeKey($source,$version),$context);
    }

    /** The existing transitional/cutover key policy is supplied by its caller.
     * gl1 is the replacement for expiring gp2; gt2 replaces DEV gt1. */
    public static function issuePermanentLegacy(int $idpag,string $source,string $key,string $prefix='gl1'): string
    {
        if ($idpag<1 || !in_array($source,['PACK','GRUP'],true) || !in_array($prefix,['gl1','gt2'],true))
            throw new RuntimeException('GROUPED_INVITATION_INVALID');
        return $prefix.'.'.$source.'.'.PermanentPaymentInvitation::seal((string)$idpag,$key,$prefix.'|'.$source);
    }

    public static function decodePermanentLegacy(string $token,string $key,string $prefix='gl1'): array
    {
        if (!in_array($prefix,['gl1','gt2'],true) || !preg_match('/^'.$prefix.'[.](PACK|GRUP)[.]([A-Za-z0-9_-]{39,380})$/D',$token,$m))
            throw new RuntimeException('GROUPED_INVITATION_INVALID',403);
        return ['source'=>$m[1],'idpag'=>PermanentPaymentInvitation::positiveInt(PermanentPaymentInvitation::open($m[2],$key,$prefix.'|'.$m[1]))];
    }

    /** New invitations use the product's strong checkout secret, not the
     * historical keyEncriptar. Keep gp2 decoding intact for issued links. */
    public static function encodeNative(int $idpag, string $source, DateTimeImmutable $expiresAt, ?DateTimeImmutable $now = null, int $version = 0): string
    {
        if (getenv('SIF_ENV') === 'production') throw new RuntimeException('GROUPED_NATIVE_INVITATION_UNAVAILABLE');
        if ($version < 0) throw new RuntimeException('GROUPED_NATIVE_INVITATION_INVALID');
        $key = self::nativeKey($source,$version);
        $inner = self::encode($idpag, $key, $expiresAt, $now);
        return ($version === 0 ? self::NATIVE_PREFIX . $source : self::VERSIONED_PREFIX . $source . '.' . $version)
            . '.' . substr($inner, strlen(self::PREFIX));
    }

    /** Private browser transport: retain the legacy renderer's gp3 selector,
     * but authenticate the positive generation with the distinct gp4 key. */
    public static function encodeCanonical(int $idpag,string $source,DateTimeImmutable $expiresAt,
        DateTimeImmutable $now,int $version=0): string
    {
        if (getenv('SIF_ENV') === 'production' && $version >= 0) {
            // Private post-OTP cookie only. Do not enable public native issuance.
            $inner = self::encode($idpag, self::nativeKey($source, $version, true), $expiresAt, $now);
            return self::NATIVE_PREFIX.$source.'.'.($version > 0 ? $version.'.' : '').substr($inner, strlen(self::PREFIX));
        }
        $token=self::encodeNative($idpag,$source,$expiresAt,$now,$version);
        return $version===0 ? $token : self::NATIVE_PREFIX.substr($token,strlen(self::VERSIONED_PREFIX));
    }

    /** @return array{idpag:int,source:string} */
    public static function decodeNative(string $token, ?DateTimeImmutable $now = null): array
    {
        if (preg_match('/^gp5[.](PACK|GRUP)[.](0|[1-9][0-9]*)[.]([A-Za-z0-9_-]{39,380})$/D',$token,$m)
            && (string)(int)$m[2]===$m[2]) {
            $version=(int)$m[2];
            return ['idpag'=>PermanentPaymentInvitation::positiveInt(PermanentPaymentInvitation::open($m[3],self::nativeKey($m[1],$version),'GROUPED_NATIVE|'.$m[1].'|'.$version)),
                'source'=>$m[1],'version'=>$version];
        }
        if (strlen($token) <= 2048 && preg_match('/^(?:gp3|gp4)[.](PACK|GRUP)[.]([1-9][0-9]*)[.]([A-Za-z0-9_-]+)$/D',$token,$v)
            && (string)(int)$v[2] === $v[2]) {
            $version = (int)$v[2];
            return ['idpag'=>self::decode(self::PREFIX.$v[3],self::nativeKey($v[1],$version),$now),
                'source'=>$v[1],'version'=>$version];
        }
        if (strlen($token) > 2048 || !preg_match('/^gp3[.](PACK|GRUP)[.]([A-Za-z0-9_-]+)$/D', $token, $m)) {
            throw new RuntimeException('GROUPED_NATIVE_INVITATION_INVALID');
        }
        return ['idpag' => self::decode(self::PREFIX . $m[2], self::nativeKey($m[1], 0, true), $now), 'source' => $m[1]];
    }

    public static function nativeEnabled(string $source): bool
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
            || getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') !== '1') return false;
        return match ($source) {
            'PACK' => getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') === '1',
            'GRUP' => getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') === '1'
                && getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED') === '1',
            default => false,
        };
    }

    private static function nativeKey(string $source, int $version = 0, bool $canonical = false): string
    {
        $secret = match ($source) {
            'PACK' => (string) getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET'),
            'GRUP' => (string) getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'),
            default => '',
        };
        $privatePay = getenv('SIF_ENV') === 'production'
            && class_exists(\Prisma\Sif\Service\GroupedPaymentAccessOtpService::class)
            && \Prisma\Sif\Service\GroupedPaymentAccessOtpService::productionSource($source)
            && (getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') === '1'
                || ($canonical && $version === 0 && getenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED') === '1'));
        if ((!self::nativeEnabled($source) && !$privatePay) || strlen($secret) < 32 || str_contains($secret, '<') || str_contains($secret, '>')) {
            throw new RuntimeException('GROUPED_NATIVE_INVITATION_UNAVAILABLE');
        }
        return hash_hmac('sha256', ($version===0?'GROUPED_INVITATION_V3|':'GROUPED_INVITATION_V4|') . getenv('SIF_ENV') . '|' . $source . ($version===0?'':'|'.$version), $secret, true);
    }

    public static function encode($idPag, $keyEncr, DateTimeImmutable $expiresAt, ?DateTimeImmutable $now = null)
    {
        $idPag = filter_var(
            $idPag,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $keyEncr = (string) $keyEncr;

        if ($idPag === false || strlen($keyEncr) < 32) {
            throw new RuntimeException('No es pot generar el token d’accés al pagament');
        }

        // The caller chooses the expiry; this is a security ceiling, not a
        // business-defined validity period for a payment invitation.
        $issuedAt = ($now ?? new DateTimeImmutable('now'))->getTimestamp();
        $expiry = $expiresAt->getTimestamp();
        if ($issuedAt < 1 || $expiry <= $issuedAt
            || $expiry - $issuedAt > self::MAX_LIFETIME_SECONDS
        ) {
            throw new RuntimeException('Caducitat del token de pagament invàlida');
        }

        $plain = json_encode([
            'idpag' => (int) $idPag,
            'iat' => $issuedAt,
            'exp' => $expiry,
        ], JSON_THROW_ON_ERROR);

        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        if (!is_int($ivLength) || $ivLength <= 0) {
            throw new RuntimeException('Xifrat d’accés al pagament no disponible');
        }

        $iv = random_bytes($ivLength);
        $ciphertext = openssl_encrypt(
            $plain,
            self::CIPHER,
            self::encryptionKey($keyEncr),
            OPENSSL_RAW_DATA,
            $iv
        );
        if (!is_string($ciphertext) || $ciphertext === '') {
            throw new RuntimeException('No es pot xifrar l’accés al pagament');
        }

        $mac = hash_hmac(
            'sha256',
            self::DOMAIN . $iv . $ciphertext,
            self::macKey($keyEncr),
            true
        );

        return self::PREFIX . self::base64UrlEncode($iv . $mac . $ciphertext);
    }

    public static function decode($token, $keyEncr, ?DateTimeImmutable $now = null)
    {
        $token = trim((string) $token);
        $keyEncr = (string) $keyEncr;

        if (strlen($keyEncr) < 32
            || strpos($token, self::PREFIX) !== 0
            || strlen($token) > 2048
        ) {
            throw new RuntimeException('Token d’accés al pagament invàlid');
        }

        $raw = self::base64UrlDecode(substr($token, strlen(self::PREFIX)));
        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        if (!is_int($ivLength) || $ivLength <= 0) {
            throw new RuntimeException('Xifrat d’accés al pagament no disponible');
        }

        $minimumLength = $ivLength + self::MAC_BYTES + 1;
        if (strlen($raw) < $minimumLength) {
            throw new RuntimeException('Token d’accés al pagament incomplet');
        }

        $iv = substr($raw, 0, $ivLength);
        $mac = substr($raw, $ivLength, self::MAC_BYTES);
        $ciphertext = substr($raw, $ivLength + self::MAC_BYTES);

        $calculatedMac = hash_hmac(
            'sha256',
            self::DOMAIN . $iv . $ciphertext,
            self::macKey($keyEncr),
            true
        );

        if (!hash_equals($mac, $calculatedMac)) {
            throw new RuntimeException('Integritat del token d’accés al pagament no vàlida');
        }

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::encryptionKey($keyEncr),
            OPENSSL_RAW_DATA,
            $iv
        );
        // Bare legacy gp2 plaintext without expiry must be rejected.
        $claims = is_string($plain) ? json_decode($plain, true, 4) : null;
        if (!is_array($claims) || !isset($claims['idpag'], $claims['iat'], $claims['exp'])
            || !is_int($claims['idpag'])
            || !is_int($claims['iat'])
            || !is_int($claims['exp'])
        ) {
            throw new RuntimeException('Token sense identitat i caducitat vàlides');
        }
        $time = ($now ?? new DateTimeImmutable('now'))->getTimestamp();
        if ($claims['iat'] < 1 || $claims['exp'] <= $claims['iat']
            || $claims['exp'] - $claims['iat'] > self::MAX_LIFETIME_SECONDS
            || $claims['iat'] > $time + self::CLOCK_SKEW_SECONDS
            || $time >= $claims['exp']
        ) {
            throw new RuntimeException('Token de pagament caducat o no vigent');
        }

        $idPag = filter_var(
            $claims['idpag'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($idPag === false) {
            throw new RuntimeException('Identitat de pagament fora de rang');
        }

        return (int) $idPag;
    }

    private static function encryptionKey($masterKey)
    {
        return hash_hmac(
            'sha256',
            "GROUPED_PAYMENT_ACCESS_V2_ENCRYPTION\0",
            (string) $masterKey,
            true
        );
    }

    private static function macKey($masterKey)
    {
        return hash_hmac(
            'sha256',
            "GROUPED_PAYMENT_ACCESS_V2_MAC\0",
            (string) $masterKey,
            true
        );
    }

    private static function base64UrlEncode($raw)
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function base64UrlDecode($encoded)
    {
        $encoded = (string) $encoded;
        if ($encoded === ''
            || preg_match('/^[A-Za-z0-9_-]+$/D', $encoded) !== 1
        ) {
            throw new RuntimeException('Codificació del token d’accés al pagament invàlida');
        }

        $remainder = strlen($encoded) % 4;
        if ($remainder !== 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (!is_string($raw)) {
            throw new RuntimeException('No es pot descodificar el token d’accés al pagament');
        }

        return $raw;
    }
}

