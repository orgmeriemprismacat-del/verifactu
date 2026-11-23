<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/**
 * Optional DEV-only, receipt-bound, single-use WEB -> PAY grant.
 * A bookmarked confirmation link does not create a grant; /pagament/ never
 * consumes this grant. Existing email-code authorization stays unchanged.
 */
final class FreshConfirmationSession
{
    private const NAME = 'PRISMA_PAY_ACCESS';
    private const KEY = 'fresh_confirmation_checkout_v1';
    private const HANDOFF_TTL = 120;
    private const SESSION_TTL = 1800;

    public function __construct(private PDO $sif, private PDO $legacy) {}

    public static function enabled(): bool
    {
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1';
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
            hash_hmac('sha256', "PRISMA|FRESH_CONFIRMATION|".$payload, $key, true)
        ), '+/', '-_'), '=');
        if (!hash_equals($expected, $m[7])) {
            throw new RuntimeException('FRESH_CONFIRMATION_SIGNATURE_INVALID', 403);
        }
        return [
            'source'=>$m[1], 'idpag'=>(int)$m[2], 'id_insc'=>(int)$m[3],
            'issued'=>$issued, 'receipt_hash'=>$m[6], 'ticket_hash'=>hash('sha256',$ticket),
        ];
    }

    /** Fresh enrollment only. Once the ticket is redeemed, its digest is unique in SIF. */
    public function redeem(string $ticket, string $receipt): string
    {
        $claims = self::claims($ticket, $receipt);
        $this->assertCurrentEnrollment($claims);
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
                'valid_until'=>time() + self::SESSION_TTL,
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
        return match ($claims['source']) {
            'CURS' => '/confirmacio/' . rawurlencode($receipt),
            'PACK' => '/packs/confirmacio/' . rawurlencode($receipt),
            'GRUP' => '/descompte-curs-grup/confirmacio/' . rawurlencode($receipt),
            'TALLER' => '/tallers/confirmacio/#' . rawurlencode($receipt),
            'REGAL' => '/regal/confirmacio/' . rawurlencode($receipt),
        };
    }

    /** Only the actual confirmation reader may call this after decoding its receipt. */
    public static function confirmationProof(
        string $source, int $idpag, int $idInsc, string $receipt
    ): ?string {
        if (!self::enabled()) return null;
        try {
            self::session();
            $state = $_SESSION[self::KEY] ?? null;
            session_write_close();
        } catch (\Throwable) {
            // Optional fast access is fail-closed, but should not break
            // the ordinary email-code confirmation when a cookie is lost.
            return null;
        }
        if (!is_array($state) || ($state['source'] ?? null) !== $source
            || ($state['idpag'] ?? null) !== $idpag
            || ($state['id_insc'] ?? null) !== $idInsc
            || !is_int($state['valid_until'] ?? null) || $state['valid_until'] <= time()
            || !is_string($state['receipt_hash'] ?? null)
            || !hash_equals($state['receipt_hash'], hash('sha256', $receipt))
            || !is_string($state['proof'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $state['proof'])) {
            return null;
        }
        return $state['proof'];
    }

    /** Server-side fiscal/Redsys boundary; never rely on a browser-only UI flag. */
    public function authorizeCheckout(string $token, string $proof, string $source): array
    {
        self::secret();
        if (!in_array($source, ['CURS', 'PACK', 'GRUP', 'TALLER', 'REGAL'], true)) {
            throw new RuntimeException('FRESH_CONFIRMATION_SOURCE_UNSUPPORTED', 403);
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $proof)) {
            throw new RuntimeException('FRESH_CONFIRMATION_PROOF_INVALID', 403);
        }
        if ($source === 'CURS') {
            $claims = PaymentAccessOtpService::claims($token);
            $idpag = $claims['idpag']; $idInsc = $claims['id_insc'];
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
        return [
            'name'=>$payer['name'], 'document'=>$payer['document'],
            'email'=>$payer['email'], 'kind'=>$payer['kind'],
            'source_type'=>$source, 'idpag'=>$idpag,
            'source'=>'PAY_ACCESS_FRESH_ENROLLMENT',
        ];
    }

    private function assertCurrentEnrollment(array $claims): void
    {
        $stmt = $this->legacy->prepare(
            "SELECT IDPAG,TIPUS_INSC,`INSC CURS`
             FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2"
        );
        $stmt->execute([$claims['id_insc'], $claims['idpag']]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $type = ['PACK'=>'P','GRUP'=>'G'][$claims['source']] ?? null;
        if (count($rows) !== 1
            || ($type !== null && (string)$rows[0]['TIPUS_INSC'] !== $type)
            || ($type === null && in_array((string)$rows[0]['TIPUS_INSC'], ['P','G','T'], true))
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
        if ($source !== 'CURS') {
            $contact = GroupedPaymentAccessIdentity::contact(
                $this->sif, $this->legacy, ['source'=>$source,'idpag'=>$idpag]
            );
            $expectedKind = $source === 'PACK' ? 'PACK_ALUMNE' : 'GRUP_RESPONSABLE';
            if ($contact['kind'] !== $expectedKind) {
                throw new RuntimeException('FRESH_CONFIRMATION_PAYER_CHANGED', 403);
            }
            return $contact;
        }
        $sql = "SELECT ID,NOM,COGNOMS,DNI,CORREU,IDPAG
                FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2";
        $stmt = $this->legacy->prepare($sql);
        $stmt->execute([$idInsc, $idpag]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) throw new RuntimeException('FRESH_CONFIRMATION_PAYER_NOT_FOUND',403);
        $r=$rows[0];$email=strtolower(trim((string)$r['CORREU']));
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
                 WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? AND IDPAG=? LIMIT 1"
            );
            $revoked->execute([(string)$idInsc,$idpag]);
            if ($revoked->fetchColumn() !== false) {
                throw new RuntimeException('FRESH_CONFIRMATION_LINK_REVOKED',403);
            }
        }
        return [
            'name'=>$name,'document'=>$document,'email'=>$email,'kind'=>'ALUMNE',
            'scope_hash'=>hash('sha256', implode('|',[$idInsc,$idpag,$name,$document,$email])),
        ];
    }
}
