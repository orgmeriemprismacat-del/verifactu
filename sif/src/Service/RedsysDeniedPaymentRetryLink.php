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
        if ((!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                && !RedsysDeniedPaymentNoticePolicy::productionCommercialReady(true))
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
        if (!$db instanceof \PDOStatement || $db->fetchColumn() !== TransitionalCronEnvironment::expectedSchema('web')) {
            throw SifException::forbidden('Denied retry link requires verified web_dev');
        }
        if (getenv('SIF_ENV')==='production') {
            TransitionalCronEnvironment::assertConnectedDatabases($sif,$web);
            if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1') throw SifException::forbidden('Production retry link revocation unavailable');
        }
        $this->assertPayable($sif, $web, $type, (int) $idpag, $sourceId, $snapshot);
        if ($type === 'CURS') {
            if (CoursePayerEvents::latest($sif, (int) $idpag, 'LINK') !== null)
                throw SifException::conflict('Original payer invitation superseded');
            if (getenv('SIF_ENV')==='production' && getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED')!=='1') {
                CoursePaymentContinuationLink::loadPrivateCodec('CourseCheckoutToken.php');
                if (!\CourseCheckoutToken::productionPermanentAvailable() || !\CourseCheckoutToken::productionDirectAllowed())
                    throw SifException::unavailable('Course retry invitation unavailable');
            } elseif (getenv('SIF_ENV') !== 'development') {
                return CoursePaymentContinuationLink::nativeUrl((int)$idpag,(string)getenv('SIF_ENV'));
            }
            $url = (new CoursePaymentContinuationLink())->bookmarkableInvitationUrl(
                $web, (int) $idpag, (string)getenv('SIF_ENV')
            );
            if ($url === null) throw SifException::unavailable('Course retry invitation unavailable');
            return $url;
        }
        // A bank refusal is not authorization to reissue a superseded
        // group invitation to its historical mail recipient. Secretary READ/
        // ROTATE is the only issuer of a new positive generation.
        $contact = GroupedPaymentAccessIdentity::contact($sif,$web,[
            'source'=>$type,'idpag'=>(int)$idpag,'version'=>0]);
        foreach (['inc/GroupedPaymentAccessToken.php', 'inc/GroupedPaymentTokenPolicy.php'] as $file) {
            CoursePaymentContinuationLink::loadPrivateCodec($file);
        }
        if (getenv('SIF_ENV')==='development' && !\GroupedPaymentAccessToken::nativeEnabled($type)) {
            $stmt=$web->prepare("SELECT VALOR FROM params WHERE TIPUS='keyEncriptar'
                AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
            if (!$stmt || !$stmt->execute()) throw SifException::unavailable('Grouped retry unavailable');
            $rows=$stmt->fetchAll(\PDO::FETCH_COLUMN);
            if (count($rows)!==1 || !is_string($rows[0]) || trim($rows[0])==='') {
                throw SifException::unavailable('Grouped retry unavailable');
            }
            $sign=\GroupedPaymentAccessToken::enrollmentSigner($type,'web_dev',$rows[0]);
            $key='gt2|'.$type.'|'.$idpag.'|'.$notificationUuid.'|'.hash('sha256',$rows[0]);
            if (isset(self::$withinWorker[$key])) {
                $cached=self::$withinWorker[$key];
                try {
                    $claims=\GroupedPaymentAccessToken::decodeTransitional(
                        substr($cached,strpos($cached,'#')+1),'web_dev',$rows[0]);
                    if ($claims['source']===$type && $claims['idpag']===(int)$idpag) return $cached;
                } catch (\RuntimeException) {}
            }
            return self::$withinWorker[$key]='https://pay-dev.prisma.cat/pagaments/#'.$sign((int)$idpag);
        }
        if (getenv('SIF_ENV')==='production'
            && getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED')!=='1') {
            if (!\GroupedPaymentAccessToken::productionPermanentAvailable($type)
                || (!\GroupedPaymentAccessToken::productionDirectAllowed()
                    && !(GroupedPaymentAccessOtpService::productionSource($type)
                        && getenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED')==='1')))
                throw SifException::unavailable('Grouped retry unavailable');
            return 'https://pay.prisma.cat/pagaments/#'
                . \GroupedPaymentAccessToken::issueProductionPermanent((int)$idpag,$type);
        }
        $secret = (string) getenv($type === 'PACK'
            ? 'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET' : 'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
        // Keep the worker-local mail identical while its current key and
        // eligibility remain valid. No plaintext token is stored in the DB.
        $cacheKey = $type . '|' . $idpag . '|' . getenv('SIF_ENV')
            . '|' . (string) ($bank['DS_ORDER'] ?? '') . '|' . hash('sha256', $secret);
        if (!\GroupedPaymentAccessToken::nativeEnabled($type)
            && !(getenv('SIF_ENV')==='production' && GroupedPaymentAccessOtpService::productionSource($type)
                && getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED')==='1')) throw SifException::unavailable('Grouped retry unavailable');
        if (isset(self::$withinWorker[$cacheKey])) return self::$withinWorker[$cacheKey];
        $token = \GroupedPaymentAccessToken::issuePermanent((int)$idpag,$type);
        $url = (match(getenv('SIF_ENV')) {'development'=>'https://pay-dev.prisma.cat/pagaments/','preproduction'=>'https://pay-pre.prisma.cat/pagaments/','production'=>'https://pay.prisma.cat/pagaments/',default=>throw SifException::forbidden('PAY environment invalid')}) . '#' . $token;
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
        // A valid signed bank refusal is not enough if the recovered buyer OTP
        // is not available in PROD. Never advertise a link with a known disabled gate.
        if (getenv('SIF_ENV') === 'production') {
            if (!PaymentAccessOtpService::giftEnabled()) return null;
            $history=$sif->prepare("SELECT 1 FROM payment_access_contact WHERE SOURCE_TYPE='REGAL' AND IDPAG=? LIMIT 1");
            if (!$history || !$history->execute([$giftId])) return null;
            if ($history->fetchColumn() !== false) return null;
            try {
                (new CoursePaymentLegacySmtpProfile())->resolve($web, 'production', false, false, true);
            } catch (\Throwable) {
                return null;
            }
        }
        $schema=$web->query('SELECT DATABASE()')->fetchColumn();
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
            $token=\GiftLegacyLinkToken::issue(trim($g['CODI']),$key,'payment',is_string($schema)?$schema:null);
            if(!preg_match('/^v2\.[A-Za-z0-9_-]{20,1000}$/D',$token)) throw SifException::unavailable('Gift retry capability invalid');
            $host=RedsysDeniedPaymentNoticePolicy::giftPayHost();
            if ($host === null) throw SifException::forbidden('Gift retry environment unavailable');
            $base='https://'.$host;
            self::$withinWorker[$cache]=$base.'/regal/pagament/'.$token;
        }
        return self::$withinWorker[$cache];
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
            || trim($rows[0]['VALOR']) === ''
            || (getenv('SIF_ENV') !== 'production' && strlen($rows[0]['VALOR']) < 6)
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
