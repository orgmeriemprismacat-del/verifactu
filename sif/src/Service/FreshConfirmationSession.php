<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/**
 * Optional, receipt-bound, single-use WEB -> PAY grant.
 * A bookmarked confirmation link does not create a grant; /pagament/ never
 * consumes this grant. Existing email-code authorization stays unchanged.
 */
final class FreshConfirmationSession
{
    private const NAME = 'PRISMA_PAY_ACCESS';
    private const KEY = 'fresh_confirmation_checkout_v1';
    private const HANDOFF_TTL = 120;
    private const SESSION_TTL = 1800;
    // Temporary DEV GRUP testing window. Other sources retain 30 minutes.
    private const GROUP_SESSION_TTL = 7200;

    public function __construct(private PDO $sif, private PDO $legacy)
    {
        if (getenv('SIF_ENV') === 'production') {
            GroupedPaymentAccessOtpService::assertProductionDatabases($sif, $legacy);
        }
    }

    public static function trustedPair(string $host, string $origin): bool
    {
        return match (getenv('SIF_ENV')) {
            'development' => $host === 'pay-dev.prisma.cat' && $origin === 'https://web-dev.prisma.cat',
            'production' => $host === 'pay.prisma.cat'
                && in_array($origin, ['https://www.prisma.cat', 'https://prisma.cat'], true),
            default => false,
        };
    }

    private static function accepts(string $source): bool
    {
        if (!self::enabled()) return false;
        if (getenv('SIF_ENV') !== 'production') return true;
        $sources = array_map('trim', explode(',', (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES')));
        if (!in_array($source, $sources, true)) return false;
        return match ($source) {
            'CURS' => PaymentAccessOtpService::courseProductionEnabled(),
            'PACK', 'GRUP' => GroupedPaymentAccessOtpService::productionSource($source),
            default => false,
        };
    }

    public static function enabled(): bool
    {
        if (getenv('SIF_ENV') === 'production') {
            $secret = (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET');
            return getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1'
                && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
                && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1'
                && getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0'
                && strlen(trim($secret)) >= 32 && strpbrk($secret, '<>') === false;
        }
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1';
    }

    public static function groupFreshEnabled(): bool
    {
        return self::accepts('GRUP') && getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'
            && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
            && filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
    }

    private static function secret(): string
    {
        $secret = (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET');
        if (!self::enabled() || strlen($secret) < 32) {
            throw new RuntimeException('FRESH_CONFIRMATION_DISABLED', 503);
        }
        return $secret;
    }

    private static function session(): void
    {
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new RuntimeException('FRESH_CONFIRMATION_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        // Avoid the shorter PHP default collection window for fresh grants.
        ini_set('session.gc_maxlifetime', (string) max(self::GROUP_SESSION_TTL, (int) ini_get('session.gc_maxlifetime')));
        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'domain' => '',
            'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new RuntimeException('FRESH_CONFIRMATION_SESSION_UNAVAILABLE', 503);
        }
    }

    private static function claims(string $ticket, string $receipt): array
    {
        $key = self::secret();
        if (strlen($ticket) > 512 || !preg_match(
            '/^fc1\.(CURS|PACK|GRUP|TALLER|REGAL)\.([1-9][0-9]*)\.([1-9][0-9]*)\.([1-9][0-9]*)\.([a-f0-9]{32})\.([a-f0-9]{64})\.([A-Za-z0-9_-]{43})$/D',
            $ticket, $m
        )) {
            throw new RuntimeException('FRESH_CONFIRMATION_TICKET_INVALID', 403);
        }
        if (!self::accepts($m[1])) throw new RuntimeException('FRESH_CONFIRMATION_SOURCE_UNSUPPORTED', 403);
        foreach ([2,3,4] as $i) {
            if ((string)(int)$m[$i] !== $m[$i]) {
                throw new RuntimeException('FRESH_CONFIRMATION_TICKET_INVALID', 403);
            }
        }
        $prefix = ['CURS'=>'uc107v2.','PACK'=>'v2.','GRUP'=>'gc2.','TALLER'=>'uc107v2.','REGAL'=>'v2.'][$m[1]];
        $issued = (int)$m[4];
        if (!str_starts_with($receipt, $prefix) || strlen($receipt) > 2048
            || !hash_equals($m[6], hash('sha256', $receipt))
            || $issued > time() + 15 || $issued + self::HANDOFF_TTL <= time()) {
            throw new RuntimeException('FRESH_CONFIRMATION_TICKET_EXPIRED', 403);
        }
        $payload = implode('.', ['fc1', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6]]);
        $expected = rtrim(strtr(base64_encode(
            hash_hmac('sha256', (getenv('SIF_ENV') === 'production' ? 'PRISMA|FRESH_CONFIRMATION|production|' : 'PRISMA|FRESH_CONFIRMATION|').$payload, $key, true)
        ), '+/', '-_'), '=');
        if (!hash_equals($expected, $m[7])) {
            throw new RuntimeException('FRESH_CONFIRMATION_SIGNATURE_INVALID', 403);
        }
        return [
            'source'=>$m[1], 'idpag'=>(int)$m[2], 'id_insc'=>(int)$m[3],
            'issued'=>$issued, 'receipt_hash'=>$m[6], 'ticket_hash'=>hash('sha256',$ticket),
        ];
    }

    /**
     * The ordinary confirmation reader is already the WEB fallback when no
     * fresh ticket is issued. This method authenticates the exact receipt
     * binding before returning that same reader URL; it never creates a grant.
     */
    public static function ordinaryConfirmationLocation(string $ticket, string $receipt): string
    {
        $claims = self::claims($ticket, $receipt);
        return self::confirmationLocation($claims['source'], $receipt);
    }

    private static function confirmationLocation(string $source, string $receipt): string
    {
        return match ($source) {
            'CURS' => '/confirmacio/' . rawurlencode($receipt),
            'PACK' => '/packs/confirmacio/' . rawurlencode($receipt),
            'GRUP' => '/descompte-curs-grup/confirmacio/' . rawurlencode($receipt),
            'TALLER' => '/tallers/confirmacio/#' . rawurlencode($receipt),
            'REGAL' => '/regal/confirmacio/' . rawurlencode($receipt),
        };
    }

    /** Fixed diagnostic codes; never return SQL, credential values or raw exceptions. */
    public static function handoffFailureReason(\Throwable $error): string
    {
        $known = [
            'PAY_ACCESS_WEB_READER_CONTEXT', 'PAY_ACCESS_WEB_READER_CONFIG',
            'PAY_ACCESS_WEB_READER_CONNECTION', 'PAY_ACCESS_WEB_READER_READ_ONLY',
            'FRESH_CONFIRMATION_INPUT_INVALID', 'FRESH_CONFIRMATION_DISABLED',
            'FRESH_CONFIRMATION_TICKET_INVALID', 'FRESH_CONFIRMATION_TICKET_EXPIRED',
            'FRESH_CONFIRMATION_SIGNATURE_INVALID', 'FRESH_CONFIRMATION_SESSION_UNAVAILABLE',
            'FRESH_CONFIRMATION_ENROLLMENT_NOT_PAYABLE', 'FRESH_GROUP_JOURNAL_MISMATCH',
            'FRESH_CONFIRMATION_PAYER_CHANGED', 'FRESH_CONFIRMATION_PAYER_NOT_FOUND',
            'FRESH_CONFIRMATION_CONTEXT_CHANGED', 'FRESH_CONFIRMATION_SCOPE_AMBIGUOUS',
            'FRESH_CONFIRMATION_LINK_REVOKED', 'FRESH_GIFT_SCOPE_INVALID',
            'FRESH_GIFT_NOT_PAYABLE', 'FRESH_GIFT_PAYER_NOT_FOUND',
        ];
        if (in_array($error->getMessage(), $known, true)) return $error->getMessage();
        if ($error instanceof \PDOException) {
            $state = $error->errorInfo[0] ?? $error->getCode();
            $errno = $error->errorInfo[1] ?? 0;
            return 'DATABASE_FAILURE'
                . (is_string($state) && preg_match('/^[A-Z0-9]{5}$/D', $state) ? '_'.$state : '')
                . (is_int($errno) && $errno > 0 && $errno <= 99999 ? '_'.$errno : '');
        }
        return 'UNCLASSIFIED';
    }

    /** Only operational errors after successful ticket authentication may fall back. */
    public static function allowsOrdinaryFallback(?string $ordinaryLocation, string $stage, \Throwable $error): bool
    {
        if ($ordinaryLocation === null
            || ($error instanceof RuntimeException && (int)$error->getCode() === 403)) {
            return false;
        }
        return $error instanceof \PDOException
            || in_array($stage, ['CONFIG', 'SIF_CONNECTION', 'WEB_CONNECTION'], true)
            || self::handoffFailureReason($error) === 'FRESH_CONFIRMATION_SESSION_UNAVAILABLE';
    }

    /** Fresh enrollment only. Once the ticket is redeemed, its digest is unique in SIF. */
    public function redeem(string $ticket, string $receipt): string
    {
        $claims = self::claims($ticket, $receipt);
        $this->assertCurrentEnrollment($claims);
        if ($claims['source'] === 'GRUP') {
            // A group academic URL is not a payment capability. Verify the
            // exact immutable journal receipt before honoring fresh signup.
            $journal = $this->legacy->prepare(
                'SELECT IDPAG FROM group_enrollment_attempts
                 WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2'
            );
            $journal->execute([$receipt]);
            $ids = $journal->fetchAll(PDO::FETCH_COLUMN);
            if (count($ids) !== 1 || (int)$ids[0] !== $claims['idpag']) {
                throw new RuntimeException('FRESH_GROUP_JOURNAL_MISMATCH', 403);
            }
        }
        $payer = $this->payer($claims['source'], $claims['idpag'], $claims['id_insc']);
        $this->sif->prepare(
            'INSERT INTO payment_confirmation_session_redeem
             (TOKEN_SHA256, SOURCE_TYPE, IDPAG, ID_INSC, ISSUED_AT, EXPIRES_AT)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $claims['ticket_hash'], $claims['source'], $claims['idpag'], $claims['id_insc'],
            gmdate('Y-m-d H:i:s', $claims['issued']),
            gmdate('Y-m-d H:i:s', $claims['issued'] + self::HANDOFF_TTL),
        ]);
        self::session();
        try {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('FRESH_CONFIRMATION_SESSION_UNAVAILABLE', 503);
            }
            $_SESSION[self::KEY] = [
                'source'=>$claims['source'], 'idpag'=>$claims['idpag'],
                'id_insc'=>$claims['id_insc'], 'receipt_hash'=>$claims['receipt_hash'],
                'scope_hash'=>$payer['scope_hash'], 'proof'=>bin2hex(random_bytes(32)),
                'valid_until'=>time() + self::sessionTtl($claims['source']),
            ];
            if (!session_write_close()) {
                throw new RuntimeException('FRESH_CONFIRMATION_SESSION_UNAVAILABLE', 503);
            }
        } catch (\Throwable $e) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                unset($_SESSION[self::KEY]);
                session_write_close();
            }
            throw $e;
        }
        return self::confirmationLocation($claims['source'], $receipt);
    }

    private static function sessionTtl(string $source): int
    {
        return getenv('SIF_ENV') === 'development' && $source === 'GRUP' ? self::GROUP_SESSION_TTL : self::SESSION_TTL;
    }

    /** Only the actual confirmation reader may call this after decoding its receipt. */
    public static function confirmationProof(
        string $source, int $idpag, int $idInsc, string $receipt
    ): ?string {
        return self::confirmationState($source, $idpag, $idInsc, $receipt)['proof'] ?? null;
    }

    /** Distinguish an unavailable session store from a missing/expired grant. */
    public static function confirmationState(
        string $source, int $idpag, int $idInsc, string $receipt
    ): array {
        if (!self::accepts($source)) return ['status' => 'disabled'];
        try {
            self::session();
            $state = $_SESSION[self::KEY] ?? null;
            session_write_close();
        } catch (\Throwable) {
            // Optional fast access is fail-closed, but should not break
            // the ordinary email-code confirmation when a cookie is lost.
            return ['status' => 'unavailable'];
        }
        if (!is_array($state) || ($state['source'] ?? null) !== $source
            || ($state['idpag'] ?? null) !== $idpag
            || ($state['id_insc'] ?? null) !== $idInsc
            || !is_int($state['valid_until'] ?? null) || $state['valid_until'] <= time()
            || !is_string($state['receipt_hash'] ?? null)
            || !hash_equals($state['receipt_hash'], hash('sha256', $receipt))
            || !is_string($state['proof'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $state['proof'])) {
            return ['status' => 'session_required'];
        }
        if ($source==='CURS' && AcademicIdentityCheckoutFence::enabled()) {
            try {
                $config=require dirname(__DIR__,2).'/config/sif.php';
                $web=\Prisma\Sif\Database\ConnectionFactory::makePaymentAccessWebReader($config);
                $q=$web->prepare('SELECT ACADEMIC_IDENTITY_REVISION FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2');
                $q->execute([$idInsc,$idpag]);
                $revisions=$q->fetchAll(PDO::FETCH_COLUMN);
                if (count($revisions)!==1 || (string)$revisions[0]!=='1') return ['status'=>'session_required'];
                $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
                if (LinkedAcademicIdentity::resolve($sif,$web,$idInsc,$idpag,'1')['revision']!=='1') return ['status'=>'session_required'];
            } catch (\Throwable) { return ['status'=>'unavailable']; }
        }
        return ['status' => 'ready', 'proof' => $state['proof'], 'valid_until' => $state['valid_until']];
    }

    /** Server-side fiscal/Redsys boundary; never rely on a browser-only UI flag. */
    public function authorizeCheckout(string $token, string $proof, string $source): array
    {
        self::secret();
        if (!self::accepts($source) || !in_array($source, ['CURS', 'PACK', 'GRUP', 'TALLER', 'REGAL'], true)) {
            throw new RuntimeException('FRESH_CONFIRMATION_SOURCE_UNSUPPORTED', 403);
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $proof)) {
            throw new RuntimeException('FRESH_CONFIRMATION_PROOF_INVALID', 403);
        }
        if ($source === 'CURS' || $source === 'TALLER') {
            $claims = PaymentAccessOtpService::claims($token);
            $idpag = $claims['idpag']; $idInsc = $claims['id_insc'];
        } elseif ($source === 'REGAL') {
            // Existing 30-minute gift checkout token is independently signed.
            // The payment subject is the gift ID, not an academic IDPAG.
            $parts = explode('.', $token);
            if (count($parts) !== 3
                || !preg_match('/^[1-9][0-9]*$/D', $parts[0])
                || !preg_match('/^[1-9][0-9]*$/D', $parts[1])
                || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $parts[2])) {
                throw new RuntimeException('FRESH_GIFT_CHECKOUT_INVALID', 403);
            }
            $secret = trim((string)getenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'));
            if ($secret === '') $secret = (string)getenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
            if (strlen($secret) < 32 || str_contains($secret, '<')
                || str_contains($secret, '>')) {
                throw new RuntimeException('FRESH_GIFT_CHECKOUT_SECRET_MISSING', 503);
            }
            $payload = $parts[0] . '.' . $parts[1];
            $expected = rtrim(strtr(base64_encode(
                hash_hmac('sha256', $payload, $secret, true)
            ), '+/', '-_'), '=');
            if (!hash_equals($expected, $parts[2])
                || (int)$parts[1] <= time() || (int)$parts[1] > time()+1860) {
                throw new RuntimeException('FRESH_GIFT_CHECKOUT_INVALID', 403);
            }
            $idpag = (int)$parts[0];
            $idInsc = $idpag;
        } else {
            $claims = GroupedPaymentAccessIdentity::claims($token);
            if ($claims['source'] !== $source) {
                throw new RuntimeException('FRESH_CONFIRMATION_SCOPE_MISMATCH', 403);
            }
            $idpag = $claims['idpag'];
            $idInsc = null;
        }
        self::session();
        $state = $_SESSION[self::KEY] ?? null;
        session_write_close();
        if (!is_array($state) || ($state['source'] ?? null) !== $source
            || ($state['idpag'] ?? null) !== $idpag
            || ($idInsc !== null && ($state['id_insc'] ?? null) !== $idInsc)
            || !is_int($state['valid_until'] ?? null) || $state['valid_until'] <= time()
            || !is_string($state['proof'] ?? null)
            || !hash_equals($state['proof'], $proof)) {
            throw new RuntimeException('FRESH_CONFIRMATION_SESSION_REQUIRED', 403);
        }
        $this->assertCurrentEnrollment([
            'source'=>$source,'idpag'=>$idpag,'id_insc'=>$state['id_insc'],
        ]);
        $payer = $this->payer($source, $idpag, $state['id_insc']);
        if (!hash_equals($state['scope_hash'], $payer['scope_hash'])) {
            throw new RuntimeException('FRESH_CONFIRMATION_CONTEXT_CHANGED', 403);
        }
        $academic = $source==='CURS' && AcademicIdentityCheckoutFence::enabled()
            ? ['academic_identity'=>AcademicIdentityCheckoutFence::proof(
                $state['id_insc'],$idpag,$payer['academic_revision']??null)] : [];
        $access = $source === 'CURS' ? ['payment_access'=>PaymentAccessOtpService::checkoutProof(
            $state['id_insc'], $idpag, '', null, hash('sha256', $payer['email']),
            min($state['valid_until'], $claims['expires_at'])
        )] : [];
        if (in_array($source,['PACK','GRUP'],true)) {
            if (($claims['version']??0)!==0) throw new RuntimeException('FRESH_GROUP_PAYMENT_NOT_ALLOWED',403);
            $access['grouped_payment_access']=GroupedPaymentAccessOtpService::checkoutProof($source,$idpag,$payer,
                min($state['valid_until'],$claims['expires_at']));
        }
        return $academic+$access+[
            'name'=>$payer['name'], 'document'=>$payer['document'],
            'email'=>$payer['email'], 'kind'=>$payer['kind'],
            'source_type'=>$source, 'idpag'=>$idpag,
            'source'=>'PAY_ACCESS_FRESH_ENROLLMENT',
        ];
    }

    private function assertCurrentEnrollment(array $claims): void
    {
        if ($claims['source'] === 'REGAL') {
            if ($claims['idpag'] !== $claims['id_insc']) {
                throw new RuntimeException('FRESH_GIFT_SCOPE_INVALID', 403);
            }
            $stmt = $this->legacy->prepare(
                'SELECT ID, FACT_REL, IMPORT FROM regal WHERE ID=? LIMIT 2'
            );
            $stmt->execute([$claims['idpag']]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || (int)$rows[0]['ID'] !== $claims['idpag']
                || (int)($rows[0]['FACT_REL'] ?? 0) > 0
                || !is_numeric($rows[0]['IMPORT'] ?? null)
                || (float)$rows[0]['IMPORT'] <= 0) {
                throw new RuntimeException('FRESH_GIFT_NOT_PAYABLE', 403);
            }
            return;
        }
        $stmt = $this->legacy->prepare(
            "SELECT IDPAG,TIPUS_INSC,`INSC CURS`
             FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2"
        );
        $stmt->execute([$claims['id_insc'], $claims['idpag']]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $type = ['PACK'=>'P','GRUP'=>'G','TALLER'=>'T'][$claims['source']] ?? null;
        if (count($rows) !== 1
            || ($type !== null && (string)$rows[0]['TIPUS_INSC'] !== $type)
            || ($type === null && !in_array((string)$rows[0]['TIPUS_INSC'], ['','I','R'], true))
            || !in_array((string)$rows[0]['INSC CURS'], ['0','1','M'], true)) {
            throw new RuntimeException('FRESH_CONFIRMATION_ENROLLMENT_NOT_PAYABLE', 403);
        }
    }

    private function payer(string $source, int $idpag, int $idInsc): array
    {
        // Any Secretary payer change (including a revoked one) ends this
        // just-enrolled student's implicit authorization. Use the email code.
        $history = $this->sif->prepare(
            'SELECT COUNT(*) FROM payment_access_contact WHERE SOURCE_TYPE=? AND IDPAG=?'
        );
        $history->execute([$source, $idpag]);
        if ((int)$history->fetchColumn() !== 0) {
            throw new RuntimeException('FRESH_CONFIRMATION_PAYER_CHANGED', 403);
        }
        if ($source === 'REGAL') {
            $stmt = $this->legacy->prepare(
                'SELECT ID,NOMC,NIFC,MAILC,IMPORT,FACT_REL
                 FROM regal WHERE ID=? LIMIT 2'
            );
            $stmt->execute([$idpag]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || (int)$rows[0]['ID'] !== $idInsc
                || (int)($rows[0]['FACT_REL'] ?? 0) > 0) {
                throw new RuntimeException('FRESH_GIFT_PAYER_NOT_FOUND', 403);
            }
            $r = $rows[0];
            $name = trim((string)$r['NOMC']);
            $document = trim((string)$r['NIFC']);
            $email = strtolower(trim((string)$r['MAILC']));
            if ($name === '' || $document === ''
                || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('FRESH_GIFT_PAYER_NOT_FOUND', 403);
            }
            return [
                'name'=>$name,'document'=>$document,'email'=>$email,
                'kind'=>'GIFT_BUYER',
                'scope_hash'=>hash('sha256', implode('|',[
                    'REGAL',$idpag,$name,$document,$email,(string)$r['IMPORT']
                ])),
            ];
        }
        if (in_array($source, ['PACK','GRUP'], true)) {
            $contact = GroupedPaymentAccessIdentity::contact(
                $this->sif, $this->legacy, ['source'=>$source,'idpag'=>$idpag]
            );
            $expectedKind = $source === 'PACK' ? 'PACK_ALUMNE' : 'GRUP_RESPONSABLE';
            if ($contact['kind'] !== $expectedKind) {
                throw new RuntimeException('FRESH_CONFIRMATION_PAYER_CHANGED', 403);
            }
            return $contact;
        }
        $revisionEnabled=$source==='CURS' && AcademicIdentityCheckoutFence::enabled();
        $sql = "SELECT ID,NOM,COGNOMS,DNI,CORREU,IDPAG"
                .($revisionEnabled?',ACADEMIC_IDENTITY_REVISION':'')
                ." FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2";
        $stmt = $this->legacy->prepare($sql);
        $stmt->execute([$idInsc, $idpag]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) throw new RuntimeException('FRESH_CONFIRMATION_PAYER_NOT_FOUND',403);
        $r=$rows[0];
        // Fresh signup is not a re-verification of a corrected academic
        // identity. Never redeem or reuse an old fresh capability after
        // a PAY recipient correction (including A->B->A); use the current email OTP.
        if ($revisionEnabled && ((string)($r['ACADEMIC_IDENTITY_REVISION']??'')!=='1'
            || LinkedAcademicIdentity::resolve($this->sif,$this->legacy,$idInsc,$idpag,'1')['revision']!=='1')) {
            throw new RuntimeException('FRESH_CONFIRMATION_CONTEXT_CHANGED',403);
        }
        $email=strtolower(trim((string)$r['CORREU']));
        $name=trim((string)$r['NOM'].' '.(string)$r['COGNOMS']);
        $document=trim((string)$r['DNI']);
        if ($name==='' || $document==='' || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('FRESH_CONFIRMATION_PAYER_NOT_FOUND',403);
        }
        $count=$this->legacy->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?');
        $count->execute([$idpag]);
        if ((int)$count->fetchColumn() !== 1) {
            throw new RuntimeException('FRESH_CONFIRMATION_SCOPE_AMBIGUOUS',403);
        }
        if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1') {
            $revoked=$this->sif->prepare(
                "SELECT ID FROM payment_link_source_block
                 WHERE SOURCE_TYPE=? AND SOURCE_ID=? AND IDPAG=? LIMIT 1"
            );
            $revoked->execute([$source,(string)$idInsc,$idpag]);
            if ($revoked->fetchColumn() !== false) {
                throw new RuntimeException('FRESH_CONFIRMATION_LINK_REVOKED',403);
            }
        }
        return [
            'name'=>$name,'document'=>$document,'email'=>$email,'kind'=>'ALUMNE',
            'scope_hash'=>hash('sha256', implode('|',[$idInsc,$idpag,$name,$document,$email])),
            'academic_revision'=>$revisionEnabled?(string)$r['ACADEMIC_IDENTITY_REVISION']:null,
        ];
    }
}
