<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Reissue a payable PAY access URL after a SIGNED bank refusal.
 * No invoice, bank intent, payment or commercial link is created here.
 * The random bearer is cached within one CLI run so pre/post SMTP claim
 * checks render identical bytes, with no token stored in the outbox.
 */
final class RedsysDeniedPaymentRetryLink
{
    /** @var array<string,string> */
    private static array $withinWorker = [];

    public function issue(
        \PDO $sif, \PDO $web, array $bank, array $snapshot,
        string $notificationUuid
    ): string {
        if (getenv('SIF_ENV') !== 'development'
            || $sif->inTransaction() || $web->inTransaction()
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[a-f0-9]{12}$/Di', $notificationUuid) !== 1) {
            throw SifException::forbidden('Denied retry link requires committed DEV notification');
        }
        $type = (string) ($bank['SOURCE_TYPE'] ?? '');
        $sourceId = (string) ($bank['SOURCE_ID'] ?? '');
        $idpag = (string) ($bank['IDPAG'] ?? '');
        if (!in_array($type, ['CURS','PACK','GRUP'], true)
            || !preg_match('/^[1-9][0-9]{0,17}$/D', $idpag)
            || (string) (int) $idpag !== $idpag
            || (string) ($snapshot['payment']['idpag'] ?? '') !== $idpag) {
            throw SifException::conflict('Denied retry link original payer identity inconsistent');
        }
        $db = $web->query('SELECT DATABASE()');
        if (!$db instanceof \PDOStatement || $db->fetchColumn() !== 'web_dev') {
            throw SifException::forbidden('Denied retry link requires verified web_dev');
        }
        $this->assertPayable($sif, $web, $type, (int) $idpag, $sourceId, $snapshot);
        $key = $this->paymentKey($web);
        $private = dirname(__DIR__, 2) . '/private/checkout-release/inc/';
        $groupCutover = false;
        if ($type !== 'CURS') {
            // Reuse the SAME activation switch as WEB's PACK/GRUP producer
            // and browser reader. V1 is still valid while GP2 cutover is OFF.
            $policy = $private . 'GroupedPaymentTokenPolicy.php';
            if (!is_file($policy) || is_link($policy)) {
                throw SifException::unavailable('PAY grouped token policy missing');
            }
            require_once $policy;
            $groupCutover = \GroupedPaymentTokenPolicy::cutoverEnabled();
        }
        // A rotated WEB payment key must invalidate this worker-local
        // capability before the postclaim body equality check can pass.
        // The original emails to Resguard and buyer were copies of one
        // immutable bank-refusal message. Share one retry capability per
        // payment order, never per recipient. Postclaim render stays stable.
        $cacheKey = $type . '|' . $idpag
            . '|' . (string) ($bank['DS_ORDER'] ?? '')
            . '|' . ($groupCutover ? 'GP2' : 'V1')
            . '|' . hash('sha256', $key);
        if (isset(self::$withinWorker[$cacheKey])) return self::$withinWorker[$cacheKey];

        if ($type === 'CURS') {
            // Existing browser accepts the original AES/HMAC IDPAG format.
            $url = CoursePaymentContinuationLink::url((int) $idpag, $key, 'development');
        } elseif ($groupCutover) {
            // GP2 is a new independent wire format. Do NOT weaken its 32-byte
            // secret requirement or advertise a V1 link after cutover.
            if (strlen($key) < 32) {
                throw SifException::conflict('Grouped PAY encryption key too short');
            }
            $codec = $private . 'GroupedPaymentAccessToken.php';
            if (!is_file($codec) || is_link($codec)) {
                throw SifException::unavailable('PAY gp2 access codec missing');
            }
            require_once $codec;
            // Denied-payment gp2 links get an explicit one-week lifetime when
            // checkout has no configured TTL. Honor a configured stricter TTL.
            $configuredTtl = getenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS');
            $expires = is_string($configuredTtl) && trim($configuredTtl) !== ''
                ? \GroupedPaymentTokenPolicy::expiryFromEnvironment()
                : \GroupedPaymentTokenPolicy::expiryForSeconds('604800');
            $token = \GroupedPaymentAccessToken::encode((int) $idpag, $key, $expires);
            if (!is_string($token) || preg_match('/^gp2\.[A-Za-z0-9_-]{20,2000}$/D', $token) !== 1) {
                throw SifException::unavailable('PAY grouped token invalid');
            }
            $url = 'https://pay-dev.prisma.cat/pagaments/#' . $token;
        } else {
            // Before the GP2 cutover, WEB itself issues legacy IV/HMAC/AES
            // tokens for PACK and GRUP. The active WEB keyEncriptar can be
            // the original six-byte key; don't reject a working WEB format.
            $encoder = $private . 'Uc118GroupLegacyConfirmationEncoder.php';
            if (!is_file($encoder) || is_link($encoder)) {
                throw SifException::unavailable('PAY legacy grouped token encoder missing');
            }
            require_once $encoder;
            $token = \Uc118GroupLegacyConfirmationEncoder::issue(
                (int) $idpag, $key, \Uc118GroupLegacyConfirmationEncoder::prepareIv()
            );
            if (!is_string($token) || strlen($token) < 32 || strlen($token) > 2048
                || preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $token) !== 1) {
                throw SifException::unavailable('PAY legacy grouped token invalid');
            }
            $url = 'https://pay-dev.prisma.cat/pagaments/#' . rawurlencode($token);
        }
        self::$withinWorker[$cacheKey] = $url;
        return $url;
    }

    private function paymentKey(\PDO $web): string
    {
        $stmt = $web->prepare(
            'SELECT VALOR FROM params WHERE TIPUS = ?
             AND DATAI <= CURRENT_TIMESTAMP
             AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute(['keyEncriptar'])) {
            throw SifException::unavailable('WEB payment key unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || !in_array($stmt->errorCode(), [null, '00000', '02000'], true)
            || !is_string($rows[0]['VALOR'] ?? null)
            // The original WEB V1 consumer accepts a short legacy key for
            // CURS and for PACK/GRUP before GP2 cutover. GP2 keeps >=32.
            // Do not silently rotate or transform the original key.
            || $rows[0]['VALOR'] === ''
            || trim($rows[0]['VALOR']) === ''
            || strlen($rows[0]['VALOR']) > 512) {
            throw SifException::conflict('WEB payment key missing or ambiguous');
        }
        return $rows[0]['VALOR'];
    }

    private function assertPayable(
        \PDO $sif, \PDO $web, string $type, int $idpag,
        string $sourceId, array $snapshot
    ): void {
        $stmt = $web->prepare(
            "SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC
             FROM inscripcions WHERE IDPAG = ?
             AND \x60INSC CURS\x60 IN ('0','1','M')
             ORDER BY ID LIMIT 2001"
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$idpag])) {
            throw SifException::unavailable('WEB payer enrollment unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === [] || count($rows) > 2000
            || !in_array($stmt->errorCode(), [null, '00000', '02000'], true)) {
            throw SifException::conflict('Original IDPAG no longer uniquely payable');
        }
        $ids = [];
        $pending = 0;
        foreach ($rows as $row) {
            if (!is_array($row)
                || (string) ($row['IDPAG'] ?? '') !== (string) $idpag
                || !preg_match('/^[1-9][0-9]*$/D', (string) ($row['ID'] ?? ''))) {
                throw SifException::conflict('WEB payment member mismatch');
            }
            $kind = (string) ($row['TIPUS_INSC'] ?? '');
            if (($type === 'CURS' && !in_array($kind, ['', 'I', 'R'], true))
                || ($type === 'PACK' && $kind !== 'P')
                || ($type === 'GRUP' && $kind !== 'G')
                || ((string) ($row['TIPUS_DESC'] ?? '') === '4'
                    && (string) ($row['VALID_DESC'] ?? '') !== '1')) {
                throw SifException::conflict('Checkout source/discount has changed');
            }
            $due = CourseLegacyNoticePolicy::cents($row['A_PAGAR'] ?? null);
            $paid = CourseLegacyNoticePolicy::cents($row['PAGAMENT'] ?? null);
            if ($paid > $due) throw SifException::conflict('Invalid current checkout balance');
            $pending += $due - $paid;
            $ids[] = (int) $row['ID'];
        }
        sort($ids, SORT_NUMERIC);
        if ($pending <= 0) throw SifException::conflict('Refused order no longer payable');
        if ($type === 'CURS') {
            if (count($ids) !== 1 || (string) $ids[0] !== $sourceId
                || (string) ($snapshot['inscription']['ID'] ?? '') !== $sourceId) {
                throw SifException::conflict('Course retry enrollment changed');
            }
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sif, $ids[0], $idpag);
            return;
        }
        $frozen = [];
        foreach ((array) ($snapshot['items'] ?? []) as $item) {
            $insc = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($insc) || !ctype_digit((string) ($insc['ID'] ?? ''))) {
                throw SifException::conflict('Frozen group/pack member incomplete');
            }
            $frozen[] = (int) $insc['ID'];
        }
        sort($frozen, SORT_NUMERIC);
        if ($frozen === [] || $frozen !== $ids) {
            throw SifException::conflict('Group/pack payer scope has changed');
        }
        if ($type === 'GRUP') {
            (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($sif, $idpag);
        }
    }
}
