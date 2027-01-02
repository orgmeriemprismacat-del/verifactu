<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only creation of the ORIGINAL CURS installment URL for a confirmed,
 * still-payable individual enrollment. Does not create an invoice, a payment
 * link row or a Redsys intention. The checkout itself always re-checks the
 * current enrollment, authorized fraction, revocation and SIF balance.
 *
 * The fragment route is mandatory: the browser's pay-browser-privacy.js
 * exchanges #<token> for a scoped HttpOnly cookie; putting the token in the
 * pathname would expose it in server logs and bypass that browser exchange.
 */
final class CoursePaymentContinuationLink
{
    private const HOSTS = [
        'development' => 'pay-dev.prisma.cat',
        'test' => 'pay-test.prisma.cat',
        'preproduction' => 'pay-pre.prisma.cat',
        'production' => 'pay.prisma.cat',
    ];

    /** @param (\Closure(\PDO,int,int):void)|null $gate test-injection only */
    public function __construct(private ?\Closure $gate = null)
    {
    }

    public function issue(\PDO $sif, \PDO $web, array $payload, string $environment): ?string
    {
        if (($payload['source_type'] ?? null) !== 'CURS'
            || ($payload['payment_status'] ?? null) !== 'PARTIALLY_PAID'
            || !isset(self::HOSTS[$environment])
            // PRE/PROD must not advertise a legacy bearer route before its
            // canonical SIF source-revocation check is explicitly active.
            || (in_array($environment, ['preproduction', 'production'], true)
                && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1')
        ) {
            return null;
        }
        $id = $payload['inscription_id'] ?? null;
        $idpag = $payload['idpag'] ?? null;
        if (!is_int($id) || $id < 1 || !is_int($idpag) || $idpag < 1) {
            return null;
        }

        // Do not send an access token for a fully settled, cancelled,
        // transferred or ambiguously shared IDPAG, even when an old outbox
        // still says PARTIALLY_PAID. Only C/X historical siblings are not
        // competing enrollments; unknown (including NULL) states still block.
        try {
            $enrollment = $this->sole(
                $web,
                "SELECT ID, IDPAG, A_PAGAR, PAGAMENT, `INSC CURS`,
                        TIPUS_INSC, TIPUS_DESC, VALID_DESC, FRACCIONAT
                 FROM inscripcions
                 WHERE ID = ? AND IDPAG = ?
                   AND NOT EXISTS (
                     SELECT 1 FROM inscripcions other
                     WHERE other.IDPAG = inscripcions.IDPAG
                       AND other.ID <> inscripcions.ID
                       AND (other.`INSC CURS` IS NULL
                            OR other.`INSC CURS` NOT IN ('C', 'X'))
                   )
                 LIMIT 2",
                [$id, $idpag]
            );
            if ($enrollment === null
                || (string) ($enrollment['ID'] ?? '') !== (string) $id
                || (string) ($enrollment['IDPAG'] ?? '') !== (string) $idpag
                || !in_array((string) ($enrollment['INSC CURS'] ?? ''), ['0', '1', 'M'], true)
                || !in_array($enrollment['TIPUS_INSC'] ?? null, [null, '', 'I', 'R'], true)
                || ((string) ($enrollment['TIPUS_DESC'] ?? '') === '4'
                    && (string) ($enrollment['VALID_DESC'] ?? '') !== '1')
            ) {
                return null;
            }

            $total = self::cents($enrollment['A_PAGAR'] ?? null);
            $paid = self::cents($enrollment['PAGAMENT'] ?? null);
            $frozenTotal = self::cents($payload['contract_total'] ?? null);
            $frozenPaid = self::cents($payload['projected_payment'] ?? null);
            $frozenRemaining = self::cents($payload['remaining_after'] ?? null);
            if ($total === null || $paid === null || $frozenTotal === null
                || $frozenPaid === null || $frozenRemaining === null
                || $total < 1 || $total !== $frozenTotal
                || $paid < $frozenPaid || $paid >= $total
                || $frozenRemaining <= 0
                || $frozenPaid + $frozenRemaining !== $frozenTotal
            ) {
                return null;
            }

            // WEB.PAGAMENT is a projection and may lag a later confirmed
            // SIF receipt. Refuse to advertise a new payment URL when SIF
            // already proves the enrollment fully paid or a reversal/transfer
            // makes its balance ambiguous. The checkout will revalidate
            // this again under its own transaction lock.
            $confirmed = $this->confirmedSifFunds($sif, $id);
            if ($confirmed === 0
                && $environment === getenv('SIF_ENV')
                && TransitionalCronEnvironment::runtimeTransitional()
                && in_array($enrollment['FRACCIONAT'] ?? null, [1, '1'], true)
                && $frozenPaid > 0) {
                // In transitional mode an old (or not yet projected) WEB
                // enrollment can be legitimately fractional before its SIF
                // enrollment ledger is reconstructed. The verified receipt
                // and unique, current WEB enrollment remain mandatory.
                // Read the already existing confirmed IDPAG receipts to
                // detect a later settlement without requiring a migration
                // of enrollment_fund_movement. Never use this fallback on a
                // failed read or contradictory/reversed enrollment ledger.
                $confirmed = $this->confirmedSifReceipts($sif, $idpag);
            }
            if ($confirmed === null || $confirmed < 1
                || $confirmed >= $total || $confirmed > $paid) {
                return null;
            }

            // Reuse the exact SIF course source-block/school takeover gate.
            // No independent mail flag can authorize revoked enrollment access.
            if ($this->gate !== null) {
                ($this->gate)($sif, $id, $idpag);
            } else {
                (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sif, $id, $idpag);
            }

            // Partial-payment payloads do not attest the recipient of a rotated link.
            if (($environment === 'development' || ($environment === 'production' && PaymentAccessOtpService::courseProductionEnabled()))
                && CoursePayerEvents::latest($sif, $idpag, 'LINK') !== null) {
                return null;
            }
            return $this->bookmarkableInvitationUrl($web, $idpag, $environment);
        } catch (\Throwable) {
            // The payment receipt still goes out with its true historic
            // pending balance. Never leak a token if link checks are unproven.
            return null;
        }
    }

    private function confirmedSifFunds(\PDO $sif, int $inscriptionId): ?int
    {
        $stmt = $sif->prepare(
            "SELECT m.MOVEMENT_TYPE, m.IMPORT,
                    p.TIPUS_MOVIMENT, p.ESTAT
             FROM enrollment_fund_movement m
             LEFT JOIN payment_transaction p ON p.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.ID_INSC_DESTI = ? OR m.ID_INSC_ORIGEN = ?
             LIMIT 501"
        );
        if (!$stmt instanceof \PDOStatement
            || $stmt->execute([$inscriptionId, $inscriptionId]) !== true) {
            return null;
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 500
            || !in_array($stmt->errorCode(), [null, '00000', '02000'], true)) {
            return null;
        }
        $paid = 0;
        foreach ($rows as $row) {
            if (!in_array((string) ($row['MOVEMENT_TYPE'] ?? ''),
                    ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'], true)
                || (string) ($row['ESTAT'] ?? '') !== 'CONFIRMED'
                || !in_array((string) ($row['TIPUS_MOVIMENT'] ?? ''),
                    ['CHARGE', 'COMPENSATION'], true)) {
                return null;
            }
            $part = self::cents($row['IMPORT'] ?? null);
            if ($part === null || $part <= 0 || $paid > PHP_INT_MAX - $part) {
                return null;
            }
            $paid += $part;
        }
        return $paid;
    }

    /** Read the original unique IDPAG's confirmed receipts without requiring
     * historical enrollment-fund reconstruction. Unknown/reversed histories
     * still require review; a missing/failed ledger is never proof of funds. */
    private function confirmedSifReceipts(\PDO $sif, int $idpag): ?int
    {
        $stmt = $sif->prepare("SELECT TIPUS_MOVIMENT, IMPORT FROM payment_transaction
             WHERE IDPAG = ? AND ESTAT = 'CONFIRMED' LIMIT 501");
        if (!$stmt instanceof \PDOStatement || $stmt->execute([$idpag]) !== true) {
            return null;
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 500
            || !in_array($stmt->errorCode(), [null, '00000', '02000'], true)) {
            return null;
        }
        $paid = 0;
        foreach ($rows as $row) {
            if (!in_array($row['TIPUS_MOVIMENT'] ?? null, ['CHARGE', 'COMPENSATION'], true)) {
                return null;
            }
            $part = self::cents($row['IMPORT'] ?? null);
            if ($part === null || $part <= 0 || $paid > PHP_INT_MAX - $part) {
                return null;
            }
            $paid += $part;
        }
        return $paid;
    }

    /**
     * Bookmarkable enrollment invitation, NOT a payment authorization.
     *
     * The PAY reader decrypts the existing IDPAG capability and creates a fresh
     * 30-minute UC-014 checkout token for the actual form. The caller must
     * have already verified current payment and documentary authorization.
     */
    public function bookmarkableInvitationUrl(\PDO $web, int $idpag, string $environment): ?string
    {
        if ($environment === 'production' && getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1') {
            if ($environment !== getenv('SIF_ENV') || !PaymentAccessOtpService::courseProductionEnabled()
                || $web->query('SELECT DATABASE()')->fetchColumn() !== TransitionalBusinessRuntime::schema('web'))
                throw new \RuntimeException('COURSE_INVITATION_UNAVAILABLE');
            return self::nativeUrl($idpag, $environment);
        }
        if ($environment === 'production' && $environment === getenv('SIF_ENV')) {
            self::loadPrivateCodec('CourseCheckoutToken.php');
            if (\CourseCheckoutToken::productionPermanentAvailable()) {
                if (!\CourseCheckoutToken::productionDirectAllowed()
                    || $web->query('SELECT DATABASE()')->fetchColumn() !== TransitionalBusinessRuntime::schema('web'))
                    throw new \RuntimeException('COURSE_INVITATION_UNAVAILABLE');
                return 'https://' . self::HOSTS[$environment] . '/pagament/#'
                    . \CourseCheckoutToken::issueProductionPermanent($idpag);
            }
        }
        if (in_array($environment, ['development', 'preproduction'], true)) {
            self::loadPrivateCodec('CourseCheckoutToken.php');
            if ($environment !== getenv('SIF_ENV')) {
                throw new \RuntimeException('COURSE_INVITATION_UNAVAILABLE');
            }
            if (\CourseCheckoutToken::invitationEnabled()) {
                return self::nativeUrl($idpag, $environment);
            }
            $db = $web->query('SELECT DATABASE()');
            if (!$db instanceof \PDOStatement || $db->fetchColumn() !== 'web_dev'
                || $environment !== 'development') {
                throw new \RuntimeException('COURSE_INVITATION_UNAVAILABLE');
            }
            $db->closeCursor();
            $key = $this->currentKey($web);
            if ($key === null) return null;
            $sign = \CourseCheckoutToken::enrollmentSigner('web_dev', $key);
            $token = $sign($idpag);
            // ct2 is opaque: prove its exact scope here, while the verified
            // WEB key is available, before passing the URL to the mail renderer.
            if (\CourseCheckoutToken::verifyTransitional($token, 'web_dev', $key) !== $idpag) {
                throw new \RuntimeException('COURSE_INVITATION_INVALID');
            }
            return 'https://' . self::HOSTS[$environment] . '/pagament/#' . $token;
        }
        $key = $this->currentKey($web);
        return $key === null ? null : self::url($idpag, $key, $environment);
    }

    /** New invitations do not depend on keyEncriptar or enrollment year. */
    public static function nativeUrl(int $idpag, string $environment): string
    {
        self::loadPrivateCodec('CourseCheckoutToken.php');
        if ($environment !== getenv('SIF_ENV') || !\CourseCheckoutToken::invitationEnabled()) {
            throw new \RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        }
        return 'https://' . self::HOSTS[$environment] . '/pagament/#'
            . \CourseCheckoutToken::issueInvitation($idpag);
    }

    /** The deployment's reviewed private checkout root, never the public WEB tree. */
    public static function loadPrivateCodec(string $logical): void
    {
        if (!in_array($logical, ['CourseCheckoutToken.php', 'inc/GroupedPaymentAccessToken.php',
                'inc/GroupedPaymentTokenPolicy.php','inc/PayBrowserAccess.php','inc/PermanentPaymentInvitation.php',
                'PackCheckoutToken.php','GroupCheckoutToken.php'], true)) {
            throw new \RuntimeException('PAY_INVITATION_CODEC_INVALID');
        }
        $configured = trim((string) getenv('SIF_PAY_WEB_ROOT'));
        $root = realpath($configured !== '' ? $configured : dirname(__DIR__, 2) . '/private/checkout-release');
        $public = realpath(dirname(__DIR__, 2) . '/public');
        if ($root === false || $public === false || $root === $public
            || str_starts_with($root . DIRECTORY_SEPARATOR, $public . DIRECTORY_SEPARATOR)
            || str_starts_with($public . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('PAY_INVITATION_CODEC_UNAVAILABLE');
        }
        $file = realpath($root . DIRECTORY_SEPARATOR . $logical);
        if ($file === false || $file !== $root . DIRECTORY_SEPARATOR . $logical || !is_file($file)) {
            throw new \RuntimeException('PAY_INVITATION_CODEC_UNAVAILABLE');
        }
        require_once $file;
    }

    private function currentKey(\PDO $web): ?string
    {
        $row = $this->sole(
            $web,
            'SELECT VALOR FROM params
             WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2',
            ['keyEncriptar']
        );
        $key = $row['VALOR'] ?? null;
        // Keep parity with WEB's already deployed LegacyPaymentToken reader.
        // The shared keyEncriptar value is legacy; requiring >=8 bytes only
        // in this producer made existing 6-byte WEB keys unusable for mail
        // invitations even though the canonical payment reader accepts them.
        // Never trim, rotate, substitute or derive a different key here.
        return is_string($key) && $key !== '' && strlen($key) <= 512
            && trim($key) !== '' ? $key : null;
    }

    /**
     * The existing WEB legacy decoder expects:
     * base64(16-byte IV + HMAC_SHA256(ciphertext) + AES-128-CBC(IDPAG)).
     * This only opens an enrollment checkout page, never authorizes a charge.
     */
    public static function url(int $idpag, string $key, string $environment): string
    {
        if (in_array($environment, ['development', 'preproduction'], true)
            || ($environment === 'production' && getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1')) {
            return self::nativeUrl($idpag, $environment);
        }
        if ($idpag < 1 || $key === '' || trim($key) === ''
            || strlen($key) > 512 || !isset(self::HOSTS[$environment])) {
            throw new \InvalidArgumentException('Course payment continuation scope invalid');
        }
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt(
            (string) $idpag, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv
        );
        if (!is_string($ciphertext) || $ciphertext === '') {
            throw new \RuntimeException('Course payment link encryption unavailable');
        }
        $mac = hash_hmac('sha256', $ciphertext, $key, true);
        $encoded = base64_encode($iv . $mac . $ciphertext);

        return 'https://' . self::HOSTS[$environment]
            . '/pagament/#' . rawurlencode($encoded);
    }

    private function sole(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        if (!$statement instanceof \PDOStatement || $statement->execute($params) !== true) {
            return null;
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || !in_array($statement->errorCode(), [null, '00000', '02000'], true)) {
            return null;
        }
        return is_array($rows[0]) ? $rows[0] : null;
    }

    private static function cents(mixed $value): ?int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m) !== 1) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
