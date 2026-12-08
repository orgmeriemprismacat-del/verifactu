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
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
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
        if (!$db instanceof \PDOStatement || $db->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
            throw SifException::forbidden('Denied retry link requires verified web_dev');
        }
        $this->assertPayable($sif, $web, $type, (int) $idpag, $sourceId, $snapshot);
        $key = $this->paymentKey($web);
        // A rotated WEB payment key must invalidate this worker-local
        // capability before the postclaim body equality check can pass.
        // The original emails to Resguard and buyer were copies of one
        // immutable bank-refusal message. Share one retry capability per
        // payment order, never per recipient. Postclaim render stays stable.
        $cacheKey = $type . '|' . $idpag
            . '|' . (string) ($bank['DS_ORDER'] ?? '')
            . '|' . hash('sha256', $key);
        if (isset(self::$withinWorker[$cacheKey])) return self::$withinWorker[$cacheKey];

        if ($type === 'CURS') {
            // Existing browser accepts the original AES/HMAC IDPAG format.
            $url = CoursePaymentContinuationLink::url((int) $idpag, $key,(string)getenv('SIF_ENV'));
        } else {
            if (strlen($key) < 32) {
                throw SifException::conflict('Grouped PAY encryption key too short');
            }
            // Use the actual mirrored WEB checkout codec and expiration rule.
            $private = dirname(__DIR__, 2) . '/private/checkout-release/inc/';
            foreach (['GroupedPaymentAccessToken.php', 'GroupedPaymentTokenPolicy.php'] as $file) {
                if (!is_file($private . $file)) {
                    throw SifException::unavailable('PAY gp2 access codec missing');
                }
                require_once $private . $file;
            }
            // Denied-payment retry links get an explicit code-owned one-week
            // lifetime when the checkout has no configured TTL. Respect the
            // stricter existing operator setting when it is provided.
            $configuredTtl = getenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS');
            $expires = is_string($configuredTtl) && trim($configuredTtl) !== ''
                ? \GroupedPaymentTokenPolicy::expiryFromEnvironment()
                : \GroupedPaymentTokenPolicy::expiryForSeconds('604800');
            $token = \GroupedPaymentAccessToken::encode((int) $idpag, $key, $expires);
            if (!is_string($token) || preg_match('/^gp2\.[A-Za-z0-9_-]{20,2000}$/D', $token) !== 1) {
                throw SifException::unavailable('PAY grouped token invalid');
            }
            $url = (getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat/pagaments/#' : 'https://pay-dev.prisma.cat/pagaments/#') . $token;
        }
        self::$withinWorker[$cacheKey] = $url;
        return $url;
    }

    /** Both REGAL roles must revalidate the unpaid reservation, without issuing a token. */
    public function assertGiftUnpaid(\PDO $sif, \PDO $web, array $bank, array $snapshot): array
    {
        if (!RedsysDeniedPaymentNoticePolicy::giftEnabled()
            || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::forbidden('Denied gift mail context unavailable');
        }
        $sifDb = $sif->query('SELECT DATABASE()');
        if (!$sifDb instanceof \PDOStatement || $sifDb->fetchColumn() !== RedsysDeniedPaymentNoticePolicy::sifDatabase()) {
            throw SifException::forbidden('Denied gift mail SIF environment mismatch');
        }
        $db = $web->query('SELECT DATABASE()');
        if (!$db instanceof \PDOStatement || !in_array($db->fetchColumn(), RedsysDeniedPaymentNoticePolicy::webDatabases(), true)) {
            throw SifException::forbidden('Denied gift mail WEB environment mismatch');
        }
        $source=(string)($bank['SOURCE_ID']??'');
        $recipient=RedsysDeniedPaymentNoticePolicy::recipient(
            RedsysDeniedPaymentNoticePolicy::GIFT_BUYER,$snapshot,0,$source
        );
        $giftId=(int)$source;
        RedsysGiftPaymentIntentService::assertNoCoveredPurchase($sif,$giftId);
        $q=$web->prepare('SELECT ID, MAILC, CODI, IMPORT, FACT_REL, USAT FROM regal WHERE ID=? LIMIT 2');
        if (!$q || !$q->execute([$giftId])) throw SifException::unavailable('Denied gift source unavailable');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        $g=$rows[0]??[];
        $frozen=$snapshot['gift'];
        if(count($rows)!==1 || (string)$g['ID']!==$source
            || !in_array(trim((string)$g['FACT_REL']),['','0'],true)
            || !in_array(trim((string)$g['USAT']),['','0'],true)
            || !hash_equals($recipient['email'],strtolower(trim((string)$g['MAILC'])))
            || !is_string($g['CODI']) || trim($g['CODI'])==='' || !is_string($frozen['CODI']??null)
            || !hash_equals(trim($frozen['CODI']),trim($g['CODI']))
            || CourseLegacyNoticePolicy::cents($g['IMPORT'])!==CourseLegacyNoticePolicy::cents($frozen['IMPORT'])) {
            throw SifException::conflict('Denied gift no longer matches unpaid original reservation');
        }
        return $g;
    }

    /** REGAL has no IDPAG. Never retire or create a bank attempt from mail. */
    public function gift(\PDO $sif, \PDO $web, array $bank, array $snapshot): ?string
    {
        $g=$this->assertGiftUnpaid($sif,$web,$bank,$snapshot);
        $source=(string)$bank['SOURCE_ID'];
        $giftId=(int)$source;
        // Read-only preflight of the authenticated checkout's retirement.
        // Do not unlink the order or create a new bank attempt from mail.
        $current=(new \Prisma\Sif\Repository\LegacyGiftSnapshotRepository())->loadById($web,$giftId);
        if (!(new SignedDeniedGiftIntentRetirement())->canRetry($sif,$giftId,$current['gift'],$bank,$snapshot)) return null;
        // The current checkout requires the original private WEB card proof.
        // An unavailable document must produce the existing contact-only notice.
        if (!self::giftCardReadyForRetry($giftId, $current['gift'], $snapshot,
            static fn(int $id, array $fields, ?array $proof): array =>
                (new WebGiftCardHttpsClient())->metadata($id, $fields, $proof))) return null;
        $key=$this->paymentKey($web);
        $root=realpath((string)getenv('SIF_PAY_WEB_ROOT'));
        $public=realpath(dirname(__DIR__,2).'/public');
        if($root===false || $public===false || !is_dir($root) || $root===$public
            || str_starts_with($root,$public.DIRECTORY_SEPARATOR)
            || str_starts_with($public,$root.DIRECTORY_SEPARATOR)) throw SifException::unavailable('Private gift checkout unavailable');
        $codec=$root.'/GiftLegacyLinkToken.php';
        if(!is_file($codec)||is_link($codec)||realpath($codec)!==$codec) throw SifException::unavailable('Private gift link codec unavailable');
        require_once $codec;
        $cache='REGAL|'.getenv('SIF_ENV').'|'.$source.'|'.$bank['DS_ORDER'].'|'.hash('sha256',$key).'|'.hash('sha256',trim($g['CODI']));
        if(!isset(self::$withinWorker[$cache])){
            $token=\GiftLegacyLinkToken::issue(trim($g['CODI']),$key,'payment');
            if(!preg_match('/^v2\.[A-Za-z0-9_-]{20,1000}$/D',$token)) throw SifException::unavailable('Gift retry capability invalid');
            $host=RedsysDeniedPaymentNoticePolicy::giftPayHost();
            if ($host === null) throw SifException::forbidden('Gift retry environment unavailable');
            $base='https://'.$host;
            self::$withinWorker[$cache]=$base.'/regal/pagament/'.$token;
        }
        return self::$withinWorker[$cache];
    }

    /** Read-only metadata preflight, never PDF download or regeneration. */
    private static function giftCardReadyForRetry(int $giftId, array $gift, array $snapshot, callable $metadata): bool
    {
        $pinned = array_key_exists('web_gift_card', $snapshot);
        if (!$pinned && !WebGiftCardReservationCustody::enabled()
            && !WebGiftCardHttpsProtocol::enabled()
            && trim((string) getenv('SIF_GIFT_WEB_CARD_ROOT')) === '') {
            return true; // historical unmarked order, same rule as checkout
        }
        try {
            $fields = WebGiftCardReservationCustody::fields($gift);
            $hash = WebGiftCardReservationCustody::cardHash($fields);
            $env = (string) getenv('SIF_ENV');
            $proof = $pinned
                ? WebGiftCardHttpsProtocol::proof($snapshot['web_gift_card'], $giftId, $env, $hash)
                : null;
            $result = $metadata($giftId, $fields, $proof);
            $received = WebGiftCardHttpsProtocol::proof($result['proof'] ?? null, $giftId, $env, $hash);
            return $proof === null || WebGiftCardHttpsProtocol::same($proof, $received);
        } catch (\Throwable) {
            // No bearer link if metadata is absent, invalid or temporarily unavailable.
            // No sensitive error details in mail or logs. Actual checkout revalidates.
            return false;
        }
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
            || strlen($rows[0]['VALOR']) < 8 || strlen($rows[0]['VALOR']) > 512) {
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
