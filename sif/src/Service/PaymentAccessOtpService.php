<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-1764. SIF-owned CURS email challenge, strictly separate from invoicing.
 * Feature-gated in development. Never trusts a browser-supplied recipient,
 * NIF, academic identity, amount or role. No OTP is persisted in plaintext.
 */
final class PaymentAccessOtpService
{
    private const SESSION_NAME = 'PRISMA_PAY_ACCESS';
    private const SESSION_KEY = 'uc1764_verified_payment';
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
        private array $config,
        private bool $unversionedInvitation = false
    ) {
        if (getenv('SIF_ENV') === 'preproduction'
            && ($sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_pre'
                || $legacy->query('SELECT DATABASE()')->fetchColumn() !== 'web_pre')) {
            throw new \RuntimeException('PAYMENT_OTP_PRE_DATABASE_MISMATCH', 503);
        }
        if (getenv('SIF_ENV') === 'production') {
            require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
            if ((!self::giftEnabled() && !self::courseProductionEnabled())
                || $sif->inTransaction() || $legacy->inTransaction()
                || $sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
                || $legacy->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
                || $sif->query('SELECT DATABASE()')->fetchColumn() !== 'factures'
                || $legacy->query('SELECT DATABASE()')->fetchColumn() !== \SifDatabaseCredentialBoundary::configuredDatabase($config,'legacy_db')) {
                throw new \RuntimeException('PAYMENT_OTP_GIFT_PROD_DATABASE_MISMATCH', 503);
            }
        }
    }

    public static function enabled(): bool
    {
        return getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
            && in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true);
    }

    /** Ordinary CURS only; keep the prior DEV/PRE administration gate unchanged. */
    public static function courseEnabled(): bool
    {
        return self::enabled() || self::courseProductionEnabled();
    }

    public static function courseProductionEnabled(): bool
    {
        if (getenv('SIF_ENV') !== 'production'
            || getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') !== '1') return false;
        $otp = (string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET');
        if (strlen($otp) < 32 || trim($otp) === '' || strpbrk($otp, '<>') !== false) return false;
        try {
            CoursePaymentContinuationLink::loadPrivateCodec('CourseCheckoutToken.php');
            return \CourseCheckoutToken::productionInvitationEnabled();
        } catch (\Throwable) { return false; }
    }

    /** Recovered REGAL access: PRE may opt in after its own schema/QA gate. */
    public static function giftEnabled(): bool
    {
        return ((getenv('SIF_ENV') !== 'production' && self::enabled()) || self::giftProductionEnabled())
            && getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1'
            && filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
            && filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN);
    }

    /** Separate opt-in: never enable CURS/TALLER or grouped OTP in PROD. */
    private static function giftProductionEnabled(): bool
    {
        $otp = (string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET');
        $gift = trim((string) getenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'));
        if ($gift === '') $gift = (string) getenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
        return getenv('SIF_ENV') === 'production'
            && getenv('SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED') === '1'
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1'
            && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1'
            && strlen($otp) >= 32 && !str_contains($otp, '<') && !str_contains($otp, '>')
            && strlen($gift) >= 32 && !str_contains($gift, '<') && !str_contains($gift, '>');
    }

    public static function assertEnabled(): void
    {
        if (!self::enabled()) {
            throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        }
        if (strlen((string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET')) < 32
            || strlen((string) getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET')) < 32) {
            throw new \RuntimeException('PAYMENT_OTP_SECRET_MISSING', 503);
        }
    }

    /** Verify exact UC-014 v1 token signature and expiry; no legacy-token promotion. */
    public static function claims(string $token): array
    {
        // REGAL has its own production opt-in; non-gift tokens still use assertEnabled().
        // REGAL uses the signed existing GiftCheckoutToken format.
        if (preg_match('/^([1-9][0-9]*)\\.([1-9][0-9]*)\\.([A-Za-z0-9_-]{43})$/D', $token, $gift) === 1) {
            if (getenv('SIF_ENV') !== 'production') self::assertEnabled();
            if (!self::giftEnabled()
                || (string)(int)$gift[1] !== $gift[1]
                || (string)(int)$gift[2] !== $gift[2]) {
                throw new \RuntimeException('PAYMENT_OTP_GIFT_NOT_AVAILABLE', 403);
            }
            $secret = trim((string)getenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'));
            if ($secret === '') $secret = (string)getenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
            if (strlen($secret) < 32 || str_contains($secret, '<') || str_contains($secret, '>')) {
                throw new \RuntimeException('PAYMENT_OTP_SECRET_MISSING', 503);
            }
            $payload = $gift[1] . '.' . $gift[2];
            $expected = rtrim(strtr(base64_encode(
                hash_hmac('sha256', $payload, $secret, true)
            ), '+/', '-_'), '=');
            if (!hash_equals($expected, $gift[3])
                || (int)$gift[2] <= time() || (int)$gift[2] > time() + 1860) {
                throw new \RuntimeException('PAYMENT_OTP_CHECKOUT_TOKEN_INVALID', 403);
            }
            return ['idpag'=>(int)$gift[1], 'id_insc'=>(int)$gift[1],
                'expires_at'=>(int)$gift[2], 'source'=>'REGAL'];
        }
        if (!self::courseEnabled()) throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        if (!self::courseProductionEnabled()) self::assertEnabled();
        if (strlen($token) > 256
            || !preg_match('/^v1\.([1-9][0-9]*)\.([1-9][0-9]*)\.([1-9][0-9]*)\.([A-Za-z0-9_-]{43})$/D', $token, $m)) {
            throw new \RuntimeException('PAYMENT_OTP_CHECKOUT_TOKEN_INVALID', 403);
        }
        foreach ([1, 2, 3] as $n) {
            if ((string) (int) $m[$n] !== $m[$n]) {
                throw new \RuntimeException('PAYMENT_OTP_TOKEN_INVALID', 403);
            }
        }
        $context = 'UC014|COURSE_CHECKOUT|';
        $payload = 'v1.' . $m[1] . '.' . $m[2] . '.' . $m[3];
        $mac = hash_hmac('sha256', $context . $payload,
            (string) getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET'), true);
        $signature = rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
        if (!hash_equals($signature, $m[4])
            || (int) $m[3] <= time()
            || (int) $m[3] > time() + 1860) {
            throw new \RuntimeException('PAYMENT_OTP_CHECKOUT_TOKEN_INVALID', 403);
        }
        return ['idpag' => (int) $m[1], 'id_insc' => (int) $m[2], 'expires_at' => (int) $m[3]];
    }

    /** Internal notice issuer only. Null permits the legacy URL after recipient verification. */
    public function noticeInvitation(int $id, int $idpag, string $verifiedRecipientHash): ?string
    {
        self::assertEnabled();
        (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($this->sif, $id, $idpag);
        $contact = $this->contact(['source'=>'CURS', 'id_insc'=>$id, 'idpag'=>$idpag], false);
        if ($contact['source'] !== 'CURS' || !hash_equals($contact['email_hash'], $verifiedRecipientHash)) {
            throw new \RuntimeException('PAYMENT_NOTICE_RECIPIENT_CHANGED', 409);
        }
        $event = CoursePayerEvents::latest($this->sif, $idpag, 'LINK');
        if (!$event) return null;
        if ((int)$event['enrollment_id'] !== $id || $event['operation'] !== 'ROTATE') {
            throw new \RuntimeException('PAYMENT_NOTICE_LINK_INACTIVE', 409);
        }
        return CoursePayerEvents::url($this->sif, $idpag, $contact['uuid']);
    }

    /** @return array{uuid:string,kind:string,name:string,email:string,email_hash:string,document:string} */
    private function contact(array $claims, bool $requireBrowser = true): array
    {
        if (($claims['source'] ?? null) === 'REGAL') {
            // The REGAL schema accepts Secretary contact assignments, but
            // this checkout has no independent delegated buyer/fiscal identity.
            // Never fall back to the original buyer after ANY assignment or
            // revocation. A dedicated verified gift-payer flow is required.
            $history = $this->sif->prepare(
                "SELECT 1 FROM payment_access_contact
                 WHERE SOURCE_TYPE='REGAL' AND IDPAG=? LIMIT 1"
            );
            $history->execute([$claims['idpag']]);
            if ($history->fetchColumn() !== false) {
                throw new \RuntimeException('PAYMENT_OTP_GIFT_PAYER_CHANGED', 403);
            }
            $q = $this->legacy->prepare(
                'SELECT ID,NOMC,NIFC,MAILC,IMPORT,FACT_REL FROM regal WHERE ID=? LIMIT 2'
            );
            $q->execute([$claims['idpag']]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || (int)$rows[0]['ID'] !== $claims['id_insc']
                || !in_array(trim((string)($rows[0]['FACT_REL'] ?? '')), ['', '0'], true)
                || !is_numeric($rows[0]['IMPORT'] ?? null)
                || (float)$rows[0]['IMPORT'] <= 0) {
                throw new \RuntimeException('PAYMENT_OTP_SCOPE_NOT_PAYABLE', 403);
            }
            // A stale WEB projection cannot authorize access to a paid gift.
            RedsysGiftPaymentIntentService::assertNoCoveredPurchase($this->sif, $claims['idpag']);
            $row = $rows[0];
            $email = strtolower(trim((string)$row['MAILC']));
            $name = trim((string)$row['NOMC']);
            $document = trim((string)$row['NIFC']);
            if ($name === '' || $document === '' ||
                !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('PAYMENT_OTP_RECIPIENT_UNAVAILABLE', 409);
            }
            return ['source'=>'REGAL','uuid'=>'','kind'=>'REGAL_COMPRADOR',
                'name'=>$name,'document'=>$document,'email'=>$email,
                'email_hash'=>hash('sha256',$email)];
        }

        // #2023: opt-in DEV schema; REGAL is handled independently above.
        $revisionEnabled = getenv('SIF_ENV') === 'development'
            && getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED') === '1';
        $revisionColumn = $revisionEnabled ? ', ACADEMIC_IDENTITY_REVISION' : '';
        $read = $this->legacy->prepare(
            "SELECT ID, IDPAG, NOM, COGNOMS, DNI, CORREU, `INSC CURS`, TIPUS_INSC, A_PAGAR, PAGAMENT"
            . $revisionColumn . " FROM inscripcions WHERE ID = ? AND IDPAG = ? LIMIT 2"
        );
        $read->execute([$claims['id_insc'], $claims['idpag']]);
        $rows = $read->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1
            || !in_array((string) $rows[0]['INSC CURS'], ['0', '1', 'M'], true)
            || !in_array((string)($rows[0]['TIPUS_INSC'] ?? ''), ['','I','R','T'], true)) {
            throw new \RuntimeException('PAYMENT_OTP_SCOPE_NOT_PAYABLE', 403);
        }
        // IDPAG may not ambiguously identify two CURS/PACK/GRUP enrollments.
        $uniqueness = $this->legacy->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG = ? AND `INSC CURS` IN (\'0\', \'1\', \'M\')');
        $uniqueness->execute([$claims['idpag']]);
        if ((int) $uniqueness->fetchColumn() !== 1) {
            throw new \RuntimeException('PAYMENT_OTP_SCOPE_AMBIGUOUS', 409);
        }
        $insc = $rows[0];
        $source = ($insc['TIPUS_INSC'] ?? null) === 'T' ? 'TALLER' : 'CURS';
        if ($source === 'CURS') HistoricalPaymentAccess::assertPending([$insc]);
        $academicRevision = null;
        $linked = null;
        if ($source === 'CURS' && $revisionEnabled) {
            $academicRevision = (string) ($insc['ACADEMIC_IDENTITY_REVISION'] ?? '');
            if (preg_match('/^[1-9][0-9]{0,19}$/D', $academicRevision) !== 1) {
                throw new \RuntimeException('PAYMENT_OTP_IDENTITY_REVISION_UNAVAILABLE', 503);
            }
            $linked=LinkedAcademicIdentity::resolve($this->sif,$this->legacy,(int)$insc['ID'],(int)$insc['IDPAG'],$academicRevision);
            $academicRevision=$linked['revision'];
        }
        if ($source === 'TALLER' && (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED') !== '1')) {
            throw new \RuntimeException('PAYMENT_OTP_TALLER_NOT_AVAILABLE', 403);
        }
        if ($source === 'CURS') {
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($this->sif, $claims['id_insc'], $claims['idpag']);
        } elseif (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1') {
            $blocked = $this->sif->prepare(
                'SELECT ID FROM payment_link_source_block
                 WHERE SOURCE_TYPE=? AND SOURCE_ID=? AND IDPAG=? LIMIT 1'
            );
            $blocked->execute([$source,(string)$claims['id_insc'],$claims['idpag']]);
            if ($blocked->fetchColumn() !== false) {
                throw new \RuntimeException('PAYMENT_OTP_LINK_REVOKED', 403);
            }
        }
        $name = trim((string) $insc['NOM'] . ' ' . (string) ($insc['COGNOMS'] ?? ''));
        $email = LinkedAcademicIdentity::recipientEmail($linked,$insc['CORREU']??null);
        $document = trim((string) ($insc['DNI'] ?? ''));
        $contact = $this->sif->prepare(
            "SELECT UUID_AUTHORIZATION, PAYER_NAME, PAYER_EMAIL, EMAIL_SHA256
             FROM payment_access_contact
             WHERE SOURCE_TYPE = ? AND ID_INSC = ? AND IDPAG = ? AND STATUS = 'ACTIVE' LIMIT 2"
        );
        $contact->execute([$source, $claims['id_insc'], $claims['idpag']]);
        $overrides = $contact->fetchAll(PDO::FETCH_ASSOC);
        if (count($overrides) > 1) {
            throw new \RuntimeException('PAYMENT_OTP_CONTACT_AMBIGUOUS', 409);
        }
        if ($overrides === []) {
            // A revoked/moved Secretary authorization must not silently
            // restore the academic email. Check ALL previous contacts for
            // this source/IDPAG, even if their ID_INSC is inconsistent.
            $history = $this->sif->prepare(
                'SELECT 1 FROM payment_access_contact
                 WHERE SOURCE_TYPE=? AND IDPAG=? LIMIT 1'
            );
            $history->execute([$source, $claims['idpag']]);
            if ($history->fetchColumn() !== false) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
            }
        }
        $kind = 'ALUMNE';
        $uuid = '';
        if (count($overrides) === 1) {
            $override = $overrides[0];
            $name = trim((string) $override['PAYER_NAME']);
            $email = strtolower(trim((string) $override['PAYER_EMAIL']));
            $uuid = (string) $override['UUID_AUTHORIZATION'];
            if (!hash_equals((string) $override['EMAIL_SHA256'], hash('sha256', $email))) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_CHANGED', 409);
            }
            // Secretariat does not claim an academic or fiscal NIF for the centre.
            $document = '';
            $kind = 'PAGADOR_AUTORITZAT';
        }
        $version=$requireBrowser && $source==='CURS' ? $this->assertInvitation($claims,$uuid) : null;
        if ($name === '' || strlen($name) > 150
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254) {
            throw new \RuntimeException('PAYMENT_OTP_RECIPIENT_UNAVAILABLE', 409);
        }
        return [
            'source' => $source, 'uuid' => $uuid, 'kind' => $kind, 'name' => $name,
            'email' => $email, 'email_hash' => hash('sha256', $email),
            'document' => $document, 'invitation_seq' => $version,
            'academic_revision' => $academicRevision,
        ];
    }

    /** Revision is obtained from WEB, never accepted from PAY browser input. */
    private static function academicRevisionMatches(array $state, array $contact): bool
    {
        return ($state['academic_revision'] ?? null) === ($contact['academic_revision'] ?? null);
    }

    private static function otpMac(string $uuid, string $otp, array $contact): string
    {
        $revision = $contact['academic_revision'] ?? null;
        $payload = $revision === null ? $uuid . '|' . $otp
            : 'UC1764|ACADEMIC_REVISION|' . $uuid . '|' . $revision . '|' . $otp;
        return hash_hmac('sha256', $payload, (string) getenv('SIF_PAYMENT_ACCESS_OTP_SECRET'));
    }

    public static function admitInvitation(PDO $db,int $order,string $token):void
    {
        $event=CoursePayerEvents::admitVersion($db,$order,$token);
        if ($event===null) return;
        $uuid=$event['authorization_uuid'];
        self::openSession();
        try {
            $previous=$_SESSION['payer_version'][$order]??[];
            $version=(int)$event['seq'];
            if (($previous[2]??null)!==$version || ($previous[0]??null)!==$uuid || ($previous[1]??0)<=time()) {
                $state=$_SESSION[self::SESSION_KEY]??[];
                if (($state['idpag']??null)===$order && ($state['source']??'CURS')==='CURS') unset($_SESSION[self::SESSION_KEY]);
            }
            $_SESSION['payer_version'][$order]=[$uuid,time()+1800,$version];
        } finally {session_write_close();}
    }

    private function assertInvitation(array $claims,string $uuid):?int
    {
        if (self::courseProductionEnabled()) {
            // PROD does not enable DEV-only rotated cp2 admission.
            if (CoursePayerEvents::latest($this->sif, $claims['idpag'], 'LINK') !== null)
                throw new \RuntimeException('PAYMENT_OTP_LINK_REVOKED', 403);
            return null;
        }
        if (getenv('SIF_ENV')!=='development') return null;
        $r=CoursePayerEvents::current($this->sif,$claims['idpag']);
        if (!$r) return null;
        if ($this->unversionedInvitation) {
            throw new \RuntimeException('PAYMENT_OTP_LINK_REVOKED', 403);
        }
        $owned=session_status()!==PHP_SESSION_ACTIVE;
        if ($owned) self::openSession();
        try {
            $grant=$_SESSION['payer_version'][$claims['idpag']]??[];
            if ((int)$r['enrollment_id']!==$claims['id_insc'] || $uuid!==$r['authorization_uuid']
                || ($grant[0]??null)!==$uuid || ($grant[1]??0)<=time() || ($grant[2]??null)!==(int)$r['seq']) {
                throw new \RuntimeException('PAYMENT_OTP_LINK_REVOKED',403);
            }
        return (int)$r['seq'];
        } finally {if ($owned) session_write_close();}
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
        $db->prepare($sql)->execute([$event, $claims['source'], $claims['id_insc'], $claims['idpag'],
            $authorization, $challenge, $actorType, $hash]);
    }

    /** CURS shares the existing contact-admin / payer-mail lock; other sources stay isolated. */
    private static function enrollmentLockName(array $claims): string
    {
        return 'prisma:payment-otp:'
            . ($claims['source'] === 'CURS' ? '' : $claims['source'] . ':')
            . $claims['id_insc'];
    }

    public function request(string $token): array
    {
        $this->diagnosticStage = 'TOKEN';
        $claims = self::claims($token);
        $this->diagnosticStage = 'CONTACT';
        $contact = $this->contact($claims);
        $claims['source'] = $contact['source'];
        // Validate prerequisites BEFORE persisting a challenge. Missing
        // SMTP credentials, PHPMailer, QA inbox or a recently added column
        // must not consume the user's hourly OTP allowance.
        $this->diagnosticStage = 'SCHEMA';
        $this->sif->query('SELECT SMTP_DESTINATION_EMAIL FROM payment_access_challenge LIMIT 0');
        $this->diagnosticStage = 'SMTP_PROFILE';
        $environment = (string) getenv('SIF_ENV');
        $giftProd = $environment === 'production' && $claims['source'] === 'REGAL' && self::giftEnabled();
        $courseProd = $environment === 'production' && $claims['source'] === 'CURS' && self::courseProductionEnabled();
        $smtp = (new CoursePaymentLegacySmtpProfile())->resolve($this->legacy, $environment, false, false, $giftProd, null, $courseProd);
        $smtp['env'] = $environment;
        $smtp['dev_test_recipient'] =
            strtolower(trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT')));
        $this->diagnosticStage = 'QA_RECIPIENT';
        $actualDestination = CoursePaymentLegacySmtpProfile::deliveryDestination(
            $environment, $contact['email'], $giftProd, $courseProd
        );
        $this->diagnosticStage = 'SMTP_TRANSPORT';
        $transport = new NotificationPhpMailerTransport($smtp);
        $this->diagnosticStage = 'RATE_AND_CHALLENGE';
        // Serialize one request per enrollment, including retries from multiple browsers.
        $lockName = self::enrollmentLockName($claims);
        $lockStmt = $this->sif->prepare('SELECT GET_LOCK(?, 3)');
        $lockStmt->execute([$lockName]);
        if ((int) $lockStmt->fetchColumn() !== 1) {
            throw new \RuntimeException('PAYMENT_OTP_BUSY', 429);
        }
        try {
            // Re-read authorization after acquiring the same enrollment lock
            // used by payer administration, before persisting any challenge.
            $fresh = $this->contact($claims);
            if ($fresh['source'] !== $contact['source']
                || $fresh['uuid'] !== $contact['uuid']
                || $fresh['email_hash'] !== $contact['email_hash']
                || ($fresh['invitation_seq']??null) !== ($contact['invitation_seq']??null)
                || !self::academicRevisionMatches($fresh, $contact)) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED',403);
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
            $otpHash = self::otpMac($uuid, $otp, $contact);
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
                      SESSION_BINDING_HASH,OTP_HASH,STATUS,CREATED_AT,EXPIRES_AT)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PREPARING', ?, ?)"
                );
                $insert->execute([$uuid, $claims['source'], $claims['id_insc'], $claims['idpag'],
                    $contact['uuid'] ?: null, $contact['name'], $contact['email'],
                    $contact['email_hash'], $bindingHash, $otpHash,
                    self::timestamp($now), self::timestamp($now + self::OTP_TTL)]);
                self::record($this->sif, 'OTP_REQUESTED', $claims, $contact['uuid'] ?: null,
                    $uuid, $contact['email_hash'], 'BROWSER');
                $this->sif->commit();
                $_SESSION[self::SESSION_KEY] = [
                    'binding' => $binding, 'challenge' => $uuid,
                    'idpag' => $claims['idpag'], 'id_insc' => $claims['id_insc'],
                    'source' => $claims['source'],
                    'invitation_seq' => $contact['invitation_seq']??null,
                    'academic_revision' => $contact['academic_revision']??null,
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
        try {
            $fresh = $this->contact($claims);
            if ($fresh['source'] !== $contact['source']
                || $fresh['uuid'] !== $contact['uuid']
                || $fresh['email_hash'] !== $contact['email_hash']
                || ($fresh['invitation_seq']??null) !== ($contact['invitation_seq']??null)
                || !self::academicRevisionMatches($fresh, $contact)) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED',403);
            }
        } catch (\Throwable $error) {
            $this->sif->prepare(
                "UPDATE payment_access_challenge SET STATUS='INVALIDATED', INVALIDATED_AT=?
                 WHERE UUID_CHALLENGE=? AND STATUS='PREPARING'"
            )->execute([self::timestamp(time()), $uuid]);
            throw $error;
        }
        $sending = $this->sif->prepare(
            "UPDATE payment_access_challenge SET STATUS='SENDING', SMTP_ATTEMPTED_AT=?
             WHERE UUID_CHALLENGE=? AND STATUS='PREPARING'
               AND RECIPIENT_SHA256 = ?"
        );
        $sending->execute([self::timestamp(time()), $uuid, $contact['email_hash']]);
        if ($sending->rowCount() !== 1) {
            throw new \RuntimeException('PAYMENT_OTP_CHALLENGE_REVOKED', 409);
        }
        // Recheck immediately before transport. SMTP cannot recall an accepted message;
        // the final state transition and verification must therefore fail closed.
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
            if ($snapshot->rowCount() !== 1) {
                throw new \RuntimeException('PAYMENT_OTP_CHALLENGE_REVOKED', 409);
            }
            $fresh = $this->contact($claims);
            if ($fresh['source'] !== $contact['source']
                || $fresh['uuid'] !== $contact['uuid']
                || $fresh['email_hash'] !== $contact['email_hash']
                || ($fresh['invitation_seq']??null) !== ($contact['invitation_seq']??null)
                || !self::academicRevisionMatches($fresh, $contact)) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
            }
            $this->diagnosticStage = 'SMTP_SEND';
            if ($environment === 'production' && $claims['source'] === 'CURS' && !self::courseProductionEnabled()) {
                throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
            }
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
            if ($accepted->rowCount() !== 1) {
                throw new \RuntimeException('PAYMENT_OTP_CHALLENGE_REVOKED', 409);
            }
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
            if ($error instanceof \RuntimeException
                && $error->getMessage() === 'PAYMENT_OTP_CHALLENGE_REVOKED') {
                throw $error;
            }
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
        $claims['source'] = $contact['source'];
        if (!preg_match('/^[0-9]{6}$/D', $code)) {
            throw new \RuntimeException('PAYMENT_OTP_CODE_INVALID', 422);
        }
        $lockName = self::enrollmentLockName($claims);
        $locked = false;
        try {
            $lock = $this->sif->prepare('SELECT GET_LOCK(?, 3)');
            $lock->execute([$lockName]);
            if ((int)$lock->fetchColumn() !== 1) {
                throw new \RuntimeException('PAYMENT_OTP_BUSY',429);
            }
            $locked = true;
            // Match request(): acquire the enrollment lock before taking the PHP
            // session lock. Never wait for GET_LOCK while holding that session.
            self::openSession();
            $current = $_SESSION[self::SESSION_KEY] ?? null;
            if (!is_array($current) || !is_string($current['binding'] ?? null)
                || !is_string($current['challenge'] ?? null)
                || ($current['idpag'] ?? null) !== $claims['idpag']
                || ($current['id_insc'] ?? null) !== $claims['id_insc']
                || ($current['source'] ?? 'CURS') !== $claims['source']
                || ($current['invitation_seq']??null)!==($contact['invitation_seq']??null)) {
                session_write_close();
                throw new \RuntimeException('PAYMENT_OTP_SESSION_REQUIRED', 403);
            }
            $bindingHash = hash('sha256', $current['binding']);
            $this->sif->beginTransaction();
            $statement = $this->sif->prepare(
                'SELECT * FROM payment_access_challenge WHERE UUID_CHALLENGE = ? FOR UPDATE'
            );
            $statement->execute([$current['challenge']]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            $validScope = is_array($row) && $row['STATUS'] === 'SENT'
                && (string) $row['SESSION_BINDING_HASH'] === $bindingHash
                && (int) $row['IDPAG'] === $claims['idpag']
                && (int) $row['ID_INSC'] === $claims['id_insc']
                && (string) $row['SOURCE_TYPE'] === $claims['source'];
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
            $contact = $this->contact($claims);
            if ($contact['source'] !== $claims['source'] || ($current['invitation_seq']??null)!==($contact['invitation_seq']??null)) {
                throw new \RuntimeException('PAYMENT_OTP_SCOPE_CHANGED', 403);
            }
            if (!self::academicRevisionMatches($current, $contact)) {
                $this->sif->prepare(
                    "UPDATE payment_access_challenge SET STATUS='INVALIDATED', INVALIDATED_AT=?
                     WHERE UUID_CHALLENGE=? AND STATUS='SENT'"
                )->execute([self::timestamp(time()), $row['UUID_CHALLENGE']]);
                self::record($this->sif, 'OTP_ACADEMIC_IDENTITY_CHANGED', $claims,
                    $row['UUID_AUTHORIZATION'], (string) $row['UUID_CHALLENGE'],
                    (string) $row['RECIPIENT_SHA256'], 'BROWSER');
                $this->sif->commit();
                session_write_close();
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
            }
            if ((string) ($row['UUID_AUTHORIZATION'] ?? '') !== $contact['uuid']
                || (string) $row['RECIPIENT_SHA256'] !== $contact['email_hash']) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
            }
            $expected = self::otpMac((string)$row['UUID_CHALLENGE'], $code, $contact);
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
                'source' => $claims['source'],
                'contact_uuid' => $contact['uuid'],
                'invitation_seq' => $contact['invitation_seq']??null,
                'academic_revision' => $contact['academic_revision']??null,
                'email_hash' => $contact['email_hash'],
                'verified_until' => min(time() + self::GRANT_TTL, $claims['expires_at']),
            ];
            session_write_close();
            return ['ok' => true, 'verified' => true];
        } catch (\Throwable $error) {
            if ($this->sif->inTransaction()) $this->sif->rollBack();
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            throw $error;
        } finally {
            if ($locked) $this->sif->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    private function grantMatches(array $state, array $claims, array $contact): bool
    {
        return isset($state['verified_until']) && is_int($state['verified_until'])
            && $state['verified_until'] > time()
            && ($state['idpag'] ?? null) === $claims['idpag']
            && ($state['id_insc'] ?? null) === $claims['id_insc']
            && ($state['source'] ?? 'CURS') === $claims['source']
            && ($state['invitation_seq']??null)===($contact['invitation_seq']??null)
            && self::academicRevisionMatches($state, $contact)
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
        $claims['source'] = $contact['source'];
        self::openSession();
        $state = $_SESSION[self::SESSION_KEY] ?? null;
        session_write_close();
        if (!is_array($state) || !$this->grantMatches($state, $claims, $contact)) {
            throw new \RuntimeException('PAYMENT_OTP_VERIFICATION_REQUIRED', 403);
        }
        $extra=[];
        if ($contact['kind']==='PAGADOR_AUTORITZAT' && $contact['source']==='CURS'
            && getenv('SIF_PAYER_V2_DEV')==='1' && CoursePayerV2::enabled()) {
            $profile=CoursePayerV2::profile($this->sif,$claims['id_insc'],$claims['idpag'],$contact['uuid']);
            if ($profile!==null) {
                $extra['entity_billing']=CoursePayerV2::billing($profile,$contact['email']);
                $extra['payer_enrollment']=$claims['id_insc'];
                $extra['payer_order']=$claims['idpag'];
            }
        }
        if ($claims['source'] === 'CURS') {
            $extra['payment_access'] = self::checkoutProof(
                $claims['id_insc'], $claims['idpag'], $contact['uuid'],
                $contact['invitation_seq'], $contact['email_hash'],
                min($state['verified_until'], $claims['expires_at'])
            );
        }
        if ($claims['source']==='CURS' && AcademicIdentityCheckoutFence::enabled()) {
            $extra['academic_identity']=AcademicIdentityCheckoutFence::proof(
                $claims['id_insc'],$claims['idpag'],$contact['academic_revision']??null);
        }
        return $extra+[
            'name' => $contact['name'], 'document' => $contact['document'],
            'email' => $contact['email'], 'kind' => $contact['kind'],
            'source_type' => $claims['source'], 'idpag'=>$claims['idpag'],
            'source' => 'PAY_ACCESS_EMAIL_VERIFIED',
        ];
    }

    /** Server-only evidence carried in the authenticated PAY→SIF request. */
    public static function checkoutProof(int $id, int $idpag, string $uuid, ?int $seq, string $hash, int $until): array
    {
        return ['enrollment_id'=>$id, 'idpag'=>$idpag, 'authorization_uuid'=>$uuid,
            'invitation_seq'=>$seq, 'recipient_sha256'=>$hash, 'verified_until'=>$until];
    }

    /**
     * Revalidate the exact verified contact under the same lock as contact
     * administration, before the PAY-only Redsys owner can stage an intent.
     * Ordering follows academic/UC130 admission -> OTP -> CURS owner.
     * No shared payment, amount, invoice or payer mutation is done here.
     */
    public function withCheckoutProof(int $idpag, mixed $proof, callable $operation): mixed
    {
        if (!self::courseEnabled()) return $operation();
        if (!is_array($proof) || count($proof) !== 6
            || !is_int($proof['enrollment_id'] ?? null) || $proof['enrollment_id'] < 1
            || ($proof['idpag'] ?? null) !== $idpag
            || !is_string($proof['authorization_uuid'] ?? null)
            || !array_key_exists('invitation_seq', $proof)
            || ($proof['invitation_seq'] !== null && !is_int($proof['invitation_seq']))
            || !is_string($proof['recipient_sha256'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $proof['recipient_sha256'])
            || !is_int($proof['verified_until'] ?? null) || $proof['verified_until'] <= time()
            || $proof['verified_until'] > time() + 1800) {
            throw SifException::conflict('Payment access verification is stale');
        }
        $id = $proof['enrollment_id'];
        $locks = [];
        $names = [];
        if (getenv('SIF_ENV') === 'development'
            && (getenv('PRISMA_UC130_ENABLED') === '1' || AcademicIdentityCheckoutFence::enabled())) {
            $names[] = 'uc130:admission:' . substr(hash('sha256','sif_dev'),0,32);
        }
        $names[] = 'prisma:payment-otp:' . $id;
        try {
            foreach ($names as $name) {
                $q = $this->sif->prepare('SELECT GET_LOCK(?,3)');
                if (!$q->execute([$name]) || (int)$q->fetchColumn() !== 1)
                    throw SifException::conflict('Payment access scope is busy');
                $locks[] = $name;
                $q->closeCursor();
            }
            $contact = $this->contact(['id_insc'=>$id, 'idpag'=>$idpag, 'source'=>'CURS'], false);
            $event = getenv('SIF_ENV') === 'development' ? CoursePayerEvents::current($this->sif,$idpag) : null;
            if (self::courseProductionEnabled() && CoursePayerEvents::latest($this->sif,$idpag,'LINK') !== null)
                throw SifException::conflict('Payment access verification is stale');
            if ($contact['source'] !== 'CURS'
                || !hash_equals($contact['uuid'], $proof['authorization_uuid'])
                || !hash_equals($contact['email_hash'], $proof['recipient_sha256'])
                || ($event ? (int)$event['seq'] : null) !== $proof['invitation_seq']
                || ($event && ((int)$event['enrollment_id'] !== $id || $event['authorization_uuid'] !== $contact['uuid']))
                || $proof['verified_until'] <= time()) {
                throw SifException::conflict('Payment access verification is stale');
            }
            return $operation();
        } finally {
            foreach (array_reverse($locks) as $name) {
                try { $this->sif->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]); }
                catch (\Throwable) { error_log('PAY access lock cleanup unavailable'); }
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
