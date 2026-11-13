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
        // still says PARTIALLY_PAID.
        try {
            $enrollment = $this->sole(
                $web,
                "SELECT ID, IDPAG, A_PAGAR, PAGAMENT, `INSC CURS`,
                        TIPUS_INSC, TIPUS_DESC, VALID_DESC
                 FROM inscripcions
                 WHERE ID = ? AND IDPAG = ?
                   AND NOT EXISTS (
                     SELECT 1 FROM inscripcions other
                     WHERE other.IDPAG = inscripcions.IDPAG
                       AND other.ID <> inscripcions.ID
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

            // Reuse the exact SIF course source-block/school takeover gate.
            // No independent mail flag can authorize revoked enrollment access.
            if ($this->gate !== null) {
                ($this->gate)($sif, $id, $idpag);
            } else {
                (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sif, $id, $idpag);
            }

            $key = $this->currentKey($web);
            if ($key === null) {
                return null;
            }
            return self::url($idpag, $key, $environment);
        } catch (\Throwable) {
            // The payment receipt still goes out with its true historic
            // pending balance. Never leak a token if link checks are unproven.
            return null;
        }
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
        return is_string($key) && strlen($key) >= 8 && strlen($key) <= 512
            && trim($key) !== '' ? $key : null;
    }

    /**
     * The existing WEB legacy decoder expects:
     * base64(16-byte IV + HMAC_SHA256(ciphertext) + AES-128-CBC(IDPAG)).
     * This only opens an enrollment checkout page, never authorizes a charge.
     */
    public static function url(int $idpag, string $key, string $environment): string
    {
        if ($idpag < 1 || strlen($key) < 8 || !isset(self::HOSTS[$environment])) {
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
