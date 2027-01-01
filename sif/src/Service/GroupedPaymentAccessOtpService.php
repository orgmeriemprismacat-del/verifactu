<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-1764. SIF-owned grouped PACK/GRUP email challenge, strictly separate from invoicing.
 * Independent production admission for PACK and GRUP. Never trusts a browser-supplied recipient,
 * NIF, academic identity, amount or role. No OTP is persisted in plaintext.
 */
final class GroupedPaymentAccessOtpService
{
    private const SESSION_NAME = 'PRISMA_PAY_ACCESS';
    private const SESSION_KEY = 'uc1764_verified_grouped_payment';
    private const OTP_TTL = 600;
    private const GRANT_TTL = 1800;

    // Fixed, non-personal diagnostic stages. No OTP, email, token or SQL in logs.
    private string $diagnosticStage = 'INIT';

    public function diagnosticStage(): string
    {
        return $this->diagnosticStage;
    }

    public function __construct(
        private PDO $sif,
        private PDO $legacy,
        private array $config
    ) {
        if (getenv('SIF_ENV') === 'production') {
            if (!self::productionEnabled() || ($config['env'] ?? 'production') !== 'production') {
                throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
            }
            self::assertProductionDatabases($sif, $legacy);
        }
        if (getenv('SIF_ENV') === 'preproduction'
            && ($sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_pre'
                || $legacy->query('SELECT DATABASE()')->fetchColumn() !== 'web_pre')) {
            throw new \RuntimeException('PAYMENT_OTP_PRE_DATABASE_MISMATCH', 503);
        }
    }

    public static function assertProductionDatabases(PDO $sif, PDO $web): void
    {
        if (getenv('SIF_ENV') !== 'production' || $sif === $web
            || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \RuntimeException('PAYMENT_ACCESS_PROD_CONNECTION_INVALID', 503);
        }
        TransitionalBusinessRuntime::assertDatabase($sif, 'sif');
        TransitionalBusinessRuntime::assertDatabase($web, 'web');
    }

    public static function productionEnabled(): bool
    {
        if (getenv('SIF_ENV') !== 'production' || !TransitionalCronEnvironment::runtimeTransitional()) return false;
        foreach (['SIF_PAYMENT_ACCESS_OTP_ENABLED', 'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
                  'SIF_PAYMENT_LINK_REVOCATION_ENABLED', 'SIF_NOTIFICATION_ALLOW_PRODUCTION',
                  'SIF_NOTIFICATION_SMTP_ENABLED'] as $name) {
            if (getenv($name) !== '1') return false;
        }
        foreach (['SIF_PAYMENT_ACCESS_OTP_SECRET', 'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET',
                  'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $name) {
            $value = (string) getenv($name);
            if (strlen(trim($value)) < 32 || strpbrk($value, '<>') !== false) return false;
        }
        return true;
    }

    public static function productionSource(string $source): bool
    {
        return self::productionEnabled() && match ($source) {
            'PACK' => getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') === '1',
            'GRUP' => getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') === '1'
                && getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED') === '1',
            default => false,
        };
    }

    public static function enabled(): bool
    {
        if (getenv('SIF_ENV') === 'production') return self::productionSource('PACK') || self::productionSource('GRUP');
        return getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
            && getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'
            && in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true);
    }

    public static function assertEnabled(): void
    {
        if (!self::enabled()) {
            throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        }
        if (strlen((string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET')) < 32
            || strlen((string) getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET')) < 32
            || strlen((string) getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET')) < 32) {
            throw new \RuntimeException('PAYMENT_OTP_SECRET_MISSING', 503);
        }
    }

    public static function claims(string $token): array
    {
        self::assertEnabled();
        $claims = GroupedPaymentAccessIdentity::claims($token);
        if (getenv('SIF_ENV') === 'production' && !self::productionSource($claims['source'])) {
            throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        }
        return $claims;
    }

    private function contact(array $claims): array
    {
        if (getenv('SIF_ENV') === 'production' && !self::productionSource($claims['source'])) {
            throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        }
        return GroupedPaymentAccessIdentity::contact($this->sif, $this->legacy, $claims);
    }

    private static function openSession(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new \RuntimeException('PAYMENT_OTP_SESSION_CONFLICT', 503);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(self::SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) throw new \RuntimeException('PAYMENT_OTP_SESSION_UNAVAILABLE', 503);
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return implode('-', [substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4),
            substr($h, 16, 4), substr($h, 20, 12)]);
    }

    private static function timestamp(int $epoch): string
    {
        return gmdate('Y-m-d H:i:s', $epoch);
    }

    private static function record(PDO $db, string $event, array $claims, ?string $authorization,
                                   ?string $challenge, ?string $hash, string $actorType): void
    {
        $sql = 'INSERT INTO payment_access_audit
            (EVENT_CODE, SOURCE_TYPE, ID_INSC, IDPAG, UUID_AUTHORIZATION,
             UUID_CHALLENGE, ACTOR_TYPE, RECIPIENT_SHA256)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
        $db->prepare($sql)->execute([$event, $claims['source'], $claims['id_insc'],
            $claims['idpag'], $authorization, $challenge, $actorType, $hash]);
    }

    public function request(string $token): array
    {
        $this->diagnosticStage = 'TOKEN';
        $claims = self::claims($token);
        $this->diagnosticStage = 'CONTACT';
        $contact = $this->contact($claims);
        $claims['id_insc'] = $contact['id_insc'];
        $claims['scope_hash'] = $contact['scope_hash'];
        // Validate prerequisites BEFORE persisting a challenge. Missing
        // SMTP credentials, PHPMailer, QA inbox or a recently added column
        // must not consume the user's hourly OTP allowance.
        $this->diagnosticStage = 'SCHEMA';
        $this->sif->query('SELECT SMTP_DESTINATION_EMAIL, SCOPE_SHA256 FROM payment_access_challenge LIMIT 0');
        $this->diagnosticStage = 'SMTP_PROFILE';
        $environment = (string) getenv('SIF_ENV');
        $smtp = (new CoursePaymentLegacySmtpProfile())->resolve(
            $this->legacy, $environment, groupedOtpProduction: self::productionEnabled()
        );
        $smtp['env'] = $environment;
        $smtp['dev_test_recipient'] =
            strtolower(trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT')));
        $this->diagnosticStage = 'QA_RECIPIENT';
        $actualDestination = CoursePaymentLegacySmtpProfile::deliveryDestination(
            $environment, $contact['email'], groupedOtpProduction: self::productionEnabled()
        );
        $this->diagnosticStage = 'SMTP_TRANSPORT';
        $transport = new NotificationPhpMailerTransport($smtp);
        $this->diagnosticStage = 'RATE_AND_CHALLENGE';
        // Serialize one request per enrollment, including retries from multiple browsers.
        $lockName = 'prisma:payment-otp:' . $claims['source'] . ':' . $claims['idpag'];
        $lockStmt = $this->sif->prepare('SELECT GET_LOCK(?, 3)');
        $lockStmt->execute([$lockName]);
        if ((int) $lockStmt->fetchColumn() !== 1) {
            throw new \RuntimeException('PAYMENT_OTP_BUSY', 429);
        }
        try {
            $fresh = $this->contact($claims);
            if ($fresh['id_insc'] !== $contact['id_insc']
                || $fresh['uuid'] !== $contact['uuid']
                || !hash_equals($fresh['email_hash'], $contact['email_hash'])
                || !hash_equals($fresh['scope_hash'], $contact['scope_hash'])) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
            }
            $this->diagnosticStage = 'SESSION';
            self::openSession();
            $current = $_SESSION[self::SESSION_KEY] ?? [];
            if (!is_array($current) || !isset($current['binding'])
                || !is_string($current['binding'])) {
                $current = ['binding' => bin2hex(random_bytes(32))];
            }
            // An already verified session does not need to send another code.
            if ($this->grantMatches($current, $claims, $contact)) {
                session_write_close();
                return ['ok' => true, 'already_verified' => true];
            }
            $binding = $current['binding'];
            $bindingHash = hash('sha256', $binding);
            $uuid = self::uuid();
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash = hash_hmac('sha256', $uuid . '|' . $otp,
                (string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET'));
            $now = time();
            $this->sif->beginTransaction();
            try {
                $rate = $this->sif->prepare(
                    "SELECT CREATED_AT FROM payment_access_challenge
                     WHERE SOURCE_TYPE = ? AND ID_INSC = ?
                       AND CREATED_AT >= ? ORDER BY CREATED_AT DESC LIMIT 4"
                );
                $rate->execute([$claims['source'], $claims['id_insc'], self::timestamp($now - 3600)]);
                $recent = $rate->fetchAll(PDO::FETCH_COLUMN);
                if (count($recent) >= 4
                    || ($recent !== [] && strtotime((string) $recent[0] . ' UTC') > $now - 60)) {
                    // The denial must survive a rollback; no challenge is created.
                    // Store only the verified enrollment scope and a fixed event.
                    self::record($this->sif, 'OTP_REQUEST_RATE_LIMITED', $claims,
                        $contact['uuid'] ?: null, null, $contact['email_hash'], 'BROWSER');
                    $this->sif->commit();
                    throw new \RuntimeException('PAYMENT_OTP_RATE_LIMITED', 429);
                }
                $this->sif->prepare(
                    "UPDATE payment_access_challenge SET STATUS='INVALIDATED', INVALIDATED_AT=?
                     WHERE SOURCE_TYPE=? AND ID_INSC=? AND STATUS IN ('PREPARING','SENDING','SENT')"
                )->execute([self::timestamp($now), $claims['source'], $claims['id_insc']]);
                $insert = $this->sif->prepare(
                    "INSERT INTO payment_access_challenge
                     (UUID_CHALLENGE,SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,
                      RECIPIENT_NAME,RECIPIENT_EMAIL_SNAPSHOT,RECIPIENT_SHA256,
                      SESSION_BINDING_HASH,OTP_HASH,SCOPE_SHA256,STATUS,CREATED_AT,EXPIRES_AT)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PREPARING', ?, ?)"
                );
                $insert->execute([$uuid, $claims['source'], $claims['id_insc'], $claims['idpag'],
                    $contact['uuid'] ?: null, $contact['name'], $contact['email'],
                    $contact['email_hash'], $bindingHash, $otpHash, $claims['scope_hash'],
                    self::timestamp($now), self::timestamp($now + self::OTP_TTL)]);
                self::record($this->sif, 'OTP_REQUESTED', $claims, $contact['uuid'] ?: null,
                    $uuid, $contact['email_hash'], 'BROWSER');
                $this->sif->commit();
                $_SESSION[self::SESSION_KEY] = [
                    'binding' => $binding, 'challenge' => $uuid,
                    'idpag' => $claims['idpag'], 'id_insc' => $claims['id_insc'],
                    'source' => $claims['source'], 'scope_hash' => $claims['scope_hash'],
                ];
            } catch (\Throwable $error) {
                if ($this->sif->inTransaction()) $this->sif->rollBack();
                throw $error;
            }
        } finally {
            try {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            } finally {
                $this->sif->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
            }
        }
        // A contact can be revoked between queueing and SMTP. A revoked or
        // superseded challenge must not be sent even when PHP still holds its code.
        $this->diagnosticStage = 'CHALLENGE_CLAIM';
        $sending = $this->sif->prepare(
            "UPDATE payment_access_challenge SET STATUS='SENDING', SMTP_ATTEMPTED_AT=?
             WHERE UUID_CHALLENGE=? AND STATUS='PREPARING'
               AND RECIPIENT_SHA256 = ?"
        );
        $sending->execute([self::timestamp(time()), $uuid, $contact['email_hash']]);
        if ($sending->rowCount() !== 1) {
            throw new \RuntimeException('PAYMENT_OTP_CHALLENGE_REVOKED', 409);
        }
        // Cross-database authorization might change after the last SELECT:
        // verification always rechecks the current contact and fails closed.
        try {
            // SMTP prerequisites were resolved before writing the challenge.
            $this->diagnosticStage = 'SMTP_SNAPSHOT';
            // Store the real SMTP destination separately from the intended
            // authorized contact. DEV must never silently appear delivered to
            // the real student's/centre's mailbox.
            $snapshot = $this->sif->prepare(
                "UPDATE payment_access_challenge SET SMTP_DESTINATION_EMAIL=?
                 WHERE UUID_CHALLENGE=? AND STATUS='SENDING'"
            );
            $snapshot->execute([$actualDestination, $uuid]);
            $fresh = $this->contact($claims);
            if ($snapshot->rowCount() !== 1 || $fresh['uuid'] !== $contact['uuid']
                || !hash_equals($fresh['email_hash'], $contact['email_hash'])
                || !hash_equals($fresh['scope_hash'], $contact['scope_hash'])) {
                throw new \RuntimeException('PAYMENT_OTP_CHALLENGE_REVOKED', 409);
            }
            $this->diagnosticStage = 'SMTP_SEND';
            $ref = $transport->send([
                'to' => $contact['email'], 'to_name' => $contact['name'],
                'subject' => 'Codi temporal d\'accés al pagament · PrisMa',
                'text' => "El teu codi d'accés és: " . $otp
                    . "\nCaduca en 10 minuts. Si no l'has sol·licitat, ignora aquest missatge.",
                'html' => '<p>El teu codi temporal per accedir al pagament de PrisMa és:</p>'
                    . '<p><strong>' . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8')
                    . '</strong></p><p>Caduca en 10 minuts. Si no l\'has sol·licitat, ignora aquest missatge.</p>',
                'attachments' => [], 'archive_payment_copy' => false,
            ], 'PAYMENT-OTP|' . $uuid);
            $this->diagnosticStage = 'SMTP_EVIDENCE';
            $this->sif->beginTransaction();
            $accepted = $this->sif->prepare(
                "UPDATE payment_access_challenge
                 SET STATUS='SENT', SMTP_ACCEPTED_AT=?, PROVIDER_REF=?
                 WHERE UUID_CHALLENGE=? AND STATUS='SENDING'"
            );
            $accepted->execute([self::timestamp(time()), $ref, $uuid]);
            if ($accepted->rowCount() !== 1) throw new \RuntimeException('PAYMENT_OTP_CHALLENGE_REVOKED', 409);
            self::record($this->sif, 'OTP_SMTP_ACCEPTED', $claims,
                $contact['uuid'] ?: null, $uuid, $contact['email_hash'], 'SMTP');
            $this->sif->commit();
        } catch (\Throwable $error) {
            if ($this->sif->inTransaction()) $this->sif->rollBack();
            if ($this->diagnosticStage === 'SMTP_SNAPSHOT') {
                $this->sif->prepare(
                    "UPDATE payment_access_challenge SET STATUS='INVALIDATED', INVALIDATED_AT=?
                     WHERE UUID_CHALLENGE=? AND STATUS='SENDING'"
                )->execute([self::timestamp(time()), $uuid]);
                throw $error;
            }
            if ($error instanceof \RuntimeException && $error->getMessage() === 'PAYMENT_OTP_CHALLENGE_REVOKED') throw $error;
            // Unknown SMTP acceptance is NOT proof of delivery, nor a safe replay.
            $uncertain = $this->sif->prepare(
                "UPDATE payment_access_challenge SET STATUS='UNCERTAIN',
                 ERROR_CODE='SMTP_RESULT_UNCERTAIN' WHERE UUID_CHALLENGE=? AND STATUS='SENDING'"
            );
            $uncertain->execute([$uuid]);
            if ($uncertain->rowCount() === 1) {
                // SMTP may have accepted the message; do not claim delivery or retry.
                self::record($this->sif, 'OTP_SMTP_UNCERTAIN', $claims,
                    $contact['uuid'] ?: null, $uuid, $contact['email_hash'], 'SMTP');
            }
            throw new \RuntimeException('PAYMENT_OTP_DELIVERY_UNAVAILABLE', 503);
        }
        $this->diagnosticStage = 'DONE';
        return ['ok' => true, 'already_verified' => false,
            'masked_destination' => PaymentAccessEmailMask::forDisplay($actualDestination)];
    }

    public function verify(string $token, string $code): array
    {
        $claims = self::claims($token);
        $contact = $this->contact($claims);
        $claims['id_insc'] = $contact['id_insc'];
        $claims['scope_hash'] = $contact['scope_hash'];
        if (!preg_match('/^[0-9]{6}$/D', $code)) {
            throw new \RuntimeException('PAYMENT_OTP_CODE_INVALID', 422);
        }
        $lockName = 'prisma:payment-otp:' . $claims['source'] . ':' . $claims['idpag'];
        $lock = $this->sif->prepare('SELECT GET_LOCK(?, 3)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) throw new \RuntimeException('PAYMENT_OTP_BUSY', 429);
        try {
            self::openSession();
            $current = $_SESSION[self::SESSION_KEY] ?? null;
            if (!is_array($current) || !is_string($current['binding'] ?? null)
                || !is_string($current['challenge'] ?? null)
                || ($current['idpag'] ?? null) !== $claims['idpag']
                || ($current['id_insc'] ?? null) !== $claims['id_insc']
                || ($current['source'] ?? null) !== $claims['source']
                || ($current['scope_hash'] ?? null) !== $claims['scope_hash']) {
                session_write_close();
                throw new \RuntimeException('PAYMENT_OTP_SESSION_REQUIRED', 403);
            }
            $bindingHash = hash('sha256', $current['binding']);
            $this->sif->beginTransaction();
            try {
                $statement = $this->sif->prepare(
                    'SELECT * FROM payment_access_challenge WHERE UUID_CHALLENGE = ? FOR UPDATE'
                );
                $statement->execute([$current['challenge']]);
                $row = $statement->fetch(PDO::FETCH_ASSOC);
                $validScope = is_array($row) && $row['STATUS'] === 'SENT'
                    && (string) $row['SESSION_BINDING_HASH'] === $bindingHash
                    && (int) $row['IDPAG'] === $claims['idpag']
                    && (int) $row['ID_INSC'] === $claims['id_insc']
                    && (string) $row['SOURCE_TYPE'] === $claims['source']
                    && is_string($row['SCOPE_SHA256'] ?? null)
                    && hash_equals($row['SCOPE_SHA256'], $claims['scope_hash']);
                if (!$validScope || (int) $row['FAILED_ATTEMPTS'] >= 5) {
                    throw new \RuntimeException('PAYMENT_OTP_CODE_EXPIRED', 403);
                }
                if (strtotime((string) $row['EXPIRES_AT'] . ' UTC') <= time()) {
                    // One expiry event for this scoped challenge; deny all future uses.
                    $this->sif->prepare(
                        "UPDATE payment_access_challenge SET STATUS='INVALIDATED',
                         INVALIDATED_AT=? WHERE UUID_CHALLENGE=? AND STATUS='SENT'"
                    )->execute([self::timestamp(time()), $row['UUID_CHALLENGE']]);
                    self::record($this->sif, 'OTP_CODE_EXPIRED', $claims,
                        $row['UUID_AUTHORIZATION'], (string) $row['UUID_CHALLENGE'],
                        (string) $row['RECIPIENT_SHA256'], 'BROWSER');
                    $this->sif->commit();
                    session_write_close();
                    throw new \RuntimeException('PAYMENT_OTP_CODE_EXPIRED', 403);
                }
                $fresh = $this->contact($claims);
                if ($fresh['id_insc'] !== $claims['id_insc']
                    || !hash_equals($fresh['scope_hash'], $claims['scope_hash'])
                    || (string) ($row['UUID_AUTHORIZATION'] ?? '') !== $fresh['uuid']
                    || (string) $row['RECIPIENT_SHA256'] !== $fresh['email_hash']) {
                    throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
                }
                $expected = hash_hmac('sha256', $row['UUID_CHALLENGE'] . '|' . $code,
                    (string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET'));
                if (!hash_equals((string) $row['OTP_HASH'], $expected)) {
                    $failures = (int) $row['FAILED_ATTEMPTS'] + 1;
                    $this->sif->prepare(
                        "UPDATE payment_access_challenge SET FAILED_ATTEMPTS=?,
                         STATUS=CASE WHEN ? >= 5 THEN 'INVALIDATED' ELSE STATUS END,
                         INVALIDATED_AT=CASE WHEN ? >= 5 THEN ? ELSE NULL END
                         WHERE UUID_CHALLENGE=?"
                    )->execute([$failures, $failures, $failures,
                        self::timestamp(time()), $row['UUID_CHALLENGE']]);
                    // Audit in the same transaction as the failed-attempt counter.
                    self::record($this->sif, 'OTP_CODE_REJECTED', $claims,
                        $contact['uuid'] ?: null, (string) $row['UUID_CHALLENGE'],
                        $contact['email_hash'], 'BROWSER');
                    if ($failures >= 5) {
                        self::record($this->sif, 'OTP_ATTEMPTS_EXHAUSTED', $claims,
                            $contact['uuid'] ?: null, (string) $row['UUID_CHALLENGE'],
                            $contact['email_hash'], 'BROWSER');
                    }
                    $this->sif->commit();
                    session_write_close();
                    throw new \RuntimeException('PAYMENT_OTP_CODE_INVALID', 422);
                }
                $this->sif->prepare(
                    "UPDATE payment_access_challenge SET STATUS='VERIFIED', VERIFIED_AT=?
                     WHERE UUID_CHALLENGE=? AND STATUS='SENT'"
                )->execute([self::timestamp(time()), $row['UUID_CHALLENGE']]);
                self::record($this->sif, 'OTP_VERIFIED', $claims,
                    $contact['uuid'] ?: null, (string) $row['UUID_CHALLENGE'],
                    $contact['email_hash'], 'BROWSER');
                $this->sif->commit();
                if (!session_regenerate_id(true)) {
                    throw new \RuntimeException('PAYMENT_OTP_SESSION_UNAVAILABLE', 503);
                }
                $_SESSION[self::SESSION_KEY] = [
                    'binding' => $current['binding'],
                    'idpag' => $claims['idpag'],
                    'id_insc' => $claims['id_insc'],
                    'source' => $claims['source'], 'scope_hash' => $claims['scope_hash'],
                    'contact_uuid' => $fresh['uuid'],
                    'email_hash' => $fresh['email_hash'],
                    'verified_until' => min(time() + self::GRANT_TTL, $claims['expires_at']),
                ];
                session_write_close();
                return ['ok' => true, 'verified' => true];
            } catch (\Throwable $error) {
                if ($this->sif->inTransaction()) $this->sif->rollBack();
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                throw $error;
            }
        } finally {
            try {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            } finally {
                $this->sif->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
            }
        }
    }

    private function grantMatches(array $state, array $claims, array $contact): bool
    {
        return isset($state['verified_until']) && is_int($state['verified_until'])
            && $state['verified_until'] > time()
            && ($state['idpag'] ?? null) === $claims['idpag']
            && ($state['id_insc'] ?? null) === $claims['id_insc']
            && ($state['source'] ?? null) === $claims['source']
            && is_string($state['scope_hash'] ?? null)
            && hash_equals($state['scope_hash'], $contact['scope_hash'])
            && is_string($state['contact_uuid'] ?? null)
            && hash_equals($state['contact_uuid'], $contact['uuid'])
            && is_string($state['email_hash'] ?? null)
            && hash_equals($state['email_hash'], $contact['email_hash']);
    }

    /** Always re-evaluate current contact/version; a revoked contact loses access. */
    public function verifiedPayer(string $token): array
    {
        $claims = self::claims($token);
        $contact = $this->contact($claims);
        $claims['id_insc'] = $contact['id_insc'];
        $claims['scope_hash'] = $contact['scope_hash'];
        self::openSession();
        $state = $_SESSION[self::SESSION_KEY] ?? null;
        session_write_close();
        if (!is_array($state) || !$this->grantMatches($state, $claims, $contact)) {
            throw new \RuntimeException('PAYMENT_OTP_VERIFICATION_REQUIRED', 403);
        }
        return [
            'name' => $contact['name'], 'document' => $contact['document'],
            'email' => $contact['email'], 'kind' => $contact['kind'],
            'source_type' => $claims['source'], 'idpag' => $claims['idpag'],
            'source' => 'PAY_ACCESS_EMAIL_VERIFIED',
            'grouped_payment_access' => self::checkoutProof($claims['source'], $claims['idpag'], $contact,
                min($state['verified_until'], $claims['expires_at'])),
        ];
    }

    /** Proof is produced by PAY, never by browser POST. */
    public static function checkoutProof(string $source, int $idpag, array $contact, int $until): array
    {
        return ['source'=>$source,'idpag'=>$idpag,'version'=>$contact['version'],
            'scope_sha256'=>$contact['scope_hash'],'verified_until'=>$until];
    }

    /** Serialize with revocation and retain existing UC130 admission ordering. */
    public static function withCheckoutProof(PDO $sif, PDO $web, string $source, int $idpag,
        mixed $proof, callable $operation): mixed
    {
        if (getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED')!=='1') return $operation();
        if (!self::enabled()) throw SifException::unavailable('Grouped payment access is unavailable');
        if (!is_array($proof) || count($proof)!==5 || ($proof['source']??null)!==$source
            || ($proof['idpag']??null)!==$idpag || !is_int($proof['version']??null) || $proof['version']<0
            || !is_string($proof['scope_sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$proof['scope_sha256'])
            || !is_int($proof['verified_until']??null) || $proof['verified_until']<=time()
            || $proof['verified_until']>time()+1800) {
            throw SifException::conflict('Grouped payment access verification is stale');
        }
        // Assert environment/database before taking the payment lock.
        $service = new self($sif,$web,[]);
        if (getenv('SIF_ENV')==='development'
            && ($sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
              || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'))
            throw SifException::unavailable('Grouped payment access database mismatch');
        $admission = null;
        if (getenv('SIF_ENV')==='development' && getenv('PRISMA_UC130_ENABLED')==='1') {
            $name='uc130:admission:'.substr(hash('sha256','sif_dev'),0,32);
            $q=$sif->prepare('SELECT GET_LOCK(?,3)');
            if (!$q->execute([$name]) || (int)$q->fetchColumn()!==1)
                throw SifException::conflict('Grouped payment access scope is busy');
            $admission=$name; $q->closeCursor();
        }
        try {
            return GroupedPaymentInvitationPolicy::withLock($sif,$source,$idpag,
                static function () use ($service,$source,$idpag,$proof,$operation) {
                    $contact=$service->contact(['source'=>$source,'idpag'=>$idpag,'version'=>$proof['version']]);
                    if (!hash_equals($contact['scope_hash'],$proof['scope_sha256'])
                        || $proof['verified_until']<=time())
                        throw SifException::conflict('Grouped payment access verification is stale');
                    return $operation();
                });
        } finally {
            if ($admission!==null) {
                try { $sif->prepare('SELECT RELEASE_LOCK(?)')->execute([$admission]); }
                catch (\Throwable) { error_log('Grouped access admission cleanup unavailable'); }
            }
        }
    }

    public function status(string $token): array
    {
        try {
            $this->verifiedPayer($token);
            return ['ok' => true, 'verified' => true];
        } catch (\Throwable) {
            return ['ok' => true, 'verified' => false];
        }
    }
}
