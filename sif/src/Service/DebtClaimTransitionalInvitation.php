<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Domain\StrictMoneyCents;

/**
 * FAC028 DEV-only historical reminder. No payer creation, fiscal write, OTP
 * bypass or promotion of a revoked generation. Only the original checkout
 * when its own transitional gates are OFF and the source has no SIF money.
 */
final class DebtClaimTransitionalInvitation
{
    private const PREFIX='dc1.';
    public const URL='https://pay-dev.prisma.cat/api/debt-claims/payment-link.php#';

    public static function legacyMode(string $source): bool
    {
        if (getenv('SIF_ENV')!=='development' || !TransitionalCronEnvironment::runtimeTransitional()
            || !in_array($source,['CURS','PACK','GRUP'],true)) return false;
        $flags=['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
            'SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED',
            'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'];
        $flags=array_merge($flags,match($source){
            'CURS'=>['SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'],
            'PACK'=>['SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED',
                'SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED','SIF_SHARED_RECEIPT_ATOMIC_ENABLED'],
            'GRUP'=>['SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED','SIF_REDSYS_GROUP_CUTOVER_ENABLED',
                'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED','SIF_SHARED_RECEIPT_ATOMIC_ENABLED'],
        });
        foreach ($flags as $flag) {
            $value=getenv($flag);
            if (!in_array($value,[false,'','0'],true)) return false;
        }
        return true;
    }

    private static function query(PDO $pdo,string $sql,array $args=[]): \PDOStatement
    {
        $q=$pdo->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('FAC028 historical evidence unavailable');
        return $q;
    }

    private static function absent(PDO $pdo,string $sql,array $args): void
    {
        if ((int)self::query($pdo,$sql,$args)->fetchColumn()!==0)
            throw new \DomainException('FAC028 canonical history requires review');
    }

    /** The original INTRA CIF -> active responsible-person association is
     * independent of SIF payment authorization. Use it for communication only. */
    public static function entityContact(array $mandate,string $entity): array
    {
        $entity=strtoupper(trim($entity));
        $mail=strtolower(trim((string)($mandate['CORREU']??'')));
        $name=trim((string)($mandate['NOM']??'').' '.(string)($mandate['COGNOMS']??''));
        if (trim($name,' -')==='') $name=trim((string)($mandate['RAO']??''));
        if ($entity==='' || strtoupper(trim((string)($mandate['CIF']??'')))!==$entity
            || trim((string)($mandate['ID_RESP']??''))==='' || !is_string($mandate['DATAI']??null)
            || !filter_var($mail,FILTER_VALIDATE_EMAIL) || strlen($mail)>254 || $name==='' || strlen($name)>500
            || preg_match('/[[:cntrl:]]/',$name))
            throw new \DomainException('FAC028 historical company mandate unavailable');
        return ['name'=>$name,'email'=>$mail,'authority'=>hash('sha256',json_encode([
            $entity,(string)$mandate['ID_RESP'],$mandate['DATAI'],$mandate['DATAF']??null,$name,$mail
        ],JSON_THROW_ON_ERROR))];
    }

    private static function secret(): string
    {
        $secret=(string)getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
        if (getenv('SIF_ENV')!=='development' || strlen($secret)<32 || strpbrk($secret,"<>\r\n")!==false)
            throw new \DomainException('FAC028 checkout signing unavailable');
        return $secret;
    }

    /** Caller owns existing order/OTP/CURS locks and WEB transaction.
     * Check all members, not merely the one selected on the morosos page. */
    public static function evidence(PDO $db,PDO $web,array $row,?PDO $intra): array
    {
        $id=(int)$row['ID'];$order=(int)$row['IDPAG'];
        $source=DebtClaimDefaulterSharedScope::source((string)$row['TIPUS_INSC'])??'CURS';
        if (!self::legacyMode($source) || $id<1 || $order<1 || $db===$web || !$web->inTransaction()
            || $db->inTransaction() || self::query($db,'SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || self::query($web,'SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new \DomainException('FAC028 transitional scope unavailable');
        self::secret();
        $members=self::query($web,'SELECT ID,IDPAG,TIPUS_INSC,ENTITAT,`INSC CURS`,A_PAGAR,PAGAMENT,
            TIPUS_DESC,VALID_DESC,NOM,COGNOMS,DNI,CORREU FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001 FOR UPDATE',
            [$order])->fetchAll(PDO::FETCH_ASSOC);
        $scope=HistoricalPaymentAccess::scope($members,$source==='CURS'?'pagament':'pagaments');
        if ($scope['source']!==$source) throw new \DomainException('FAC028 payment family changed');
        $entity=strtoupper(trim((string)$row['ENTITAT']));$found=false;$frozen=[];
        // Any historical SIF authorization, rotation, receipt, allocation or
        // new intent prevents fallback, even if its flag is currently off.
        self::absent($db,'SELECT COUNT(*) FROM payment_access_contact WHERE IDPAG=?',[$order]);
        self::absent($db,'SELECT COUNT(*) FROM course_payer_event WHERE idpag=?',[$order]);
        self::absent($db,'SELECT COUNT(*) FROM payment_transaction WHERE IDPAG=?',[$order]);
        self::absent($db,'SELECT COUNT(*) FROM redsys_payment_intent WHERE IDPAG=?',[$order]);
        self::absent($db,'SELECT COUNT(*) FROM payment_link_source_block WHERE IDPAG=?',[$order]);
        if ($source==='CURS') {
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db,$id,$order);
            CoursePaymentContinuationLink::loadPrivateCodec('CourseCheckoutToken.php');
        } else {
            if (GroupedPaymentInvitationPolicy::current($db,$source,$order)!==null)
                throw new \DomainException('FAC028 grouped generation exists');
            // The grouped reader receives only a server-verified dc1 scope,
            // then uses its existing g1/p1 checkout. No legacy CBC key needed.
            CoursePaymentContinuationLink::loadPrivateCodec($source==='PACK'?'PackCheckoutToken.php':'GroupCheckoutToken.php');
            if ($source==='PACK') \PackCheckoutToken::issue($order,0);
            else \GroupCheckoutToken::issue($order,0);
        }
        foreach ($members as $m) {
            $member=(int)$m['ID'];$found=$found||$member===$id;
            $state=(string)$m['INSC CURS'];
            $due=StrictMoneyCents::parse((string)$m['A_PAGAR']);
            $paid=StrictMoneyCents::parse((string)$m['PAGAMENT']);
            if ($member<1 || !in_array($state,['0','1','M'],true) || $due<=0 || $paid<0 || $paid>$due
                || strtoupper(trim((string)$m['ENTITAT']))!==$entity
                || in_array((string)$m['TIPUS_DESC'],['4','5','6','7','8'],true)
                || (in_array((string)$m['TIPUS_DESC'],['0','1'],true) && (string)$m['VALID_DESC']==='2'))
                throw new \DomainException('FAC028 historical member requires review');
            if ($member===$id && ($state!=='M' || $due<=$paid)) throw new \DomainException('FAC028 debt changed');
            self::absent($db,'SELECT COUNT(*) FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?',[$member,$member]);
            // A new commercial decision or monetary owner must use its own
            // canonical handoff, not this legacy-only invitation.
            self::absent($db,"SELECT COUNT(*) FROM fact_rels WHERE (SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?) OR IDPAG=?",[(string)$member,$order]);
            self::absent($db,"SELECT COUNT(*) FROM commercial_operation WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?",[(string)$member]);
            self::absent($web,'SELECT COUNT(*) FROM recent_titulat WHERE ID_INSC=?',[$member]);
            $frozen[]=[$member,$state,$due,$paid,(string)$m['TIPUS_DESC'],(string)$m['VALID_DESC'],
                hash('sha256',json_encode([$m['NOM'],$m['COGNOMS'],$m['DNI'],$m['CORREU']],JSON_THROW_ON_ERROR))];
        }
        if (!$found) throw new \DomainException('FAC028 historical member missing');
        // Validate the legacy shared checkout's complete product/anchor and
        // responsible payer before addressing an entity from its own directory.
        $base=null;
        if ($source!=='CURS') $base=GroupedPaymentAccessIdentity::contact($db,$web,['source'=>$source,'idpag'=>$order,'version'=>0]);
        if ($entity!=='') {
            if (!$intra || $intra===$db || $intra===$web || !$intra->inTransaction()
                || self::query($intra,'SELECT DATABASE()')->fetchColumn()!=='intra_dev')
                throw new \DomainException('FAC028 company directory unavailable');
            $rows=self::query($intra,'SELECT e.CIF,e.RAO,e.ID_RESP,r.NOM,r.COGNOMS,r.CORREU,r.DATAI,r.DATAF
                FROM entitats e JOIN entitats_resp r ON r.ID_RESP=e.ID_RESP
                WHERE e.CIF=? AND r.DATAI<=CURRENT_TIMESTAMP AND (r.DATAF IS NULL OR r.DATAF>=CURRENT_TIMESTAMP)
                LIMIT 2 FOR SHARE',[$entity])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1) throw new \DomainException('FAC028 company mandate ambiguous');
            $contact=self::entityContact($rows[0],$entity);
        } elseif ($base!==null) {
            $contact=['name'=>$base['name'],'email'=>$base['email'],'authority'=>$base['scope_hash']];
        } else {
            $r=$members[0];$name=trim((string)$r['NOM'].' '.(string)$r['COGNOMS']);
            $mail=strtolower(trim((string)$r['CORREU']));
            if ($name==='' || !filter_var($mail,FILTER_VALIDATE_EMAIL))
                throw new \DomainException('FAC028 historical student contact unavailable');
            $contact=['name'=>$name,'email'=>$mail,'authority'=>hash('sha256',$mail)];
        }
        $contact['scope_hash']=hash('sha256',json_encode(['FAC028_TRANSITIONAL_V1',$source,$id,$order,$entity,
            $frozen,$base['scope_hash']??null,$contact['authority']],JSON_THROW_ON_ERROR));
        $contact['source']=$source;
        return $contact;
    }

    public static function url(string $event): string
    {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$event))
            throw new \DomainException('FAC028 notice identity unavailable');
        return self::URL.self::PREFIX.$event.'.'.hash_hmac('sha256','FAC028|DEV|NOTICE|'.$event,self::secret());
    }

    public static function event(string $token): string
    {
        if (!preg_match('/^dc1[.]([a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})[.]([a-f0-9]{64})$/D',$token,$m)
            || !hash_equals(hash_hmac('sha256','FAC028|DEV|NOTICE|'.$m[1],self::secret()),$m[2]))
            throw new \DomainException('FAC028 invitation invalid');
        return $m[1];
    }

    /** Called only after a real accepted event + fresh evidence under locks.
     * Use the deployed codecs, not the original unauthenticated-IV CBC token. */
    public static function checkoutUrl(PDO $web,string $source,int $id,int $order,string $event): string
    {
        if (!self::legacyMode($source) || !$web->inTransaction() || $id<1 || $order<1
            || self::query($web,'SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new \DomainException('FAC028 checkout unavailable');
        if ($source==='CURS') {
            CoursePaymentContinuationLink::loadPrivateCodec('CourseCheckoutToken.php');
            return 'https://pay-dev.prisma.cat/pagament/#'.\CourseCheckoutToken::issue($order,$id);
        }
        // Grouped PAY revalidates the signed event on the private AJAX
        // render itself. It cannot inherit a generic legacy bearer.
        return 'https://pay-dev.prisma.cat/pagaments/#'.substr(self::url($event),strlen(self::URL));
    }

    /** Signed, already accepted QA notice, resolved again under its WEB
     * source locks. Shared by the landing and the exact grouped AJAX view. */
    public static function resolveAccepted(string $token): array
    {
        if (getenv('SIF_ENV')!=='development' || !TransitionalCronEnvironment::runtimeTransitional()
            || !TransitionalBusinessRuntime::payRequest($_SERVER)
            || !filter_var(getenv('SIF_DEV_SMTP_TEST_RECIPIENT'),FILTER_VALIDATE_EMAIL))
            throw new \DomainException('FAC028 invitation unavailable');
            $eventId=self::event($token);
            $sifSharedDevOwner='FAC028';
            $config=require dirname(__DIR__,2).'/config/sif.php';
        $db=ConnectionFactory::make($config);
        $web=ConnectionFactory::makeLegacy($config);
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        $cases=new DebtClaimCaseRepository(new UuidGenerator(),new PayloadIdempotencyValidator());
        $policy=new DebtClaimPolicy((string)($config['debt_claims']['policy_version']??'UC012-2026-10-V1'),
            (int)($config['debt_claims']['defaulter_repeat_days']??30));
        $source=new DebtClaimReminderSource($db,$web,$policy,[],static fn()=>ConnectionFactory::makeLegacyIntranet($config));
        $event=$cases->findEventByUuid($db,$eventId);
        $case=$event?$cases->findByUuid($db,(string)$event['UUID_CASE']):null;
        if (!$case || $case['SOURCE_TYPE']!=='LEGACY_INSCRIPTION') throw new \DomainException('Notice unavailable');
        return $source->withScope((string)$case['SOURCE_ID'],static function()use($db,$web,$cases,$source,$eventId,$case):array {
            $event=$cases->findEventByUuid($db,$eventId);
            $current=$cases->findByUuid($db,(string)$case['UUID_CASE']);
            if (!$event||!$current||$event['UUID_CASE']!==$current['UUID_CASE']||$current['STATE']!=='OPEN'
                || $event['STAGE']!=='DEFAULTER'||$event['RESULT']!=='APPLIED'||$event['EVENT_TYPE']!=='NOTICE')
                throw new \DomainException('Notice unavailable');
            $proof=json_decode((string)$event['RESULT_JSON'],true,16,JSON_THROW_ON_ERROR);
            if (($proof['delivery_mode']??null)!=='QA_ONLY'||($proof['delivery_status']??null)!=='SENT')
                throw new \DomainException('Notice not accepted');
            $q=$db->prepare("SELECT n.UUID_NOTIFICATION,a.UUID_DELIVERY_ATTEMPT,a.PROVIDER_REF
                FROM notification_outbox n JOIN notification_delivery_attempt a ON a.UUID_NOTIFICATION=n.UUID_NOTIFICATION
                WHERE n.IDEMPOTENCY_KEY=? AND n.TEMPLATE_CODE='UC012_DEBT_CLAIM_DEFAULTER' AND n.STATUS='SENT'
                  AND a.CHANNEL='SMTP' AND a.STATUS='SENT' LIMIT 2");
            $q->execute(['NOTIFY|UC012|'.$eventId]);
            $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || !str_starts_with((string)$rows[0]['PROVIDER_REF'],'QA:')
                || ($proof['uuid_notification']??null)!==$rows[0]['UUID_NOTIFICATION']
                || ($proof['uuid_delivery_attempt']??null)!==$rows[0]['UUID_DELIVERY_ATTEMPT'])
                throw new \DomainException('Notice acceptance unavailable');
            // Re-run the same source proof (including current responsible person,
            // amount, history and original checkout gates) on every opening.
            [$facts,$url]=$source->read($current,$event,true);
            if (($facts['transitional_invitation']??null)!==true || $url!==self::url($eventId))
                throw new \DomainException('Notice scope changed');
            $snapshot=json_decode((string)$event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
            $kind=$facts['shared_source']??'CURS';
            return ['source'=>$kind,'idpag'=>(int)$snapshot['source_idpag'],'event'=>$eventId,
                'location'=>self::checkoutUrl($web,$kind,(int)$current['SOURCE_ID'],(int)$snapshot['source_idpag'],$eventId)];
        });
    }
}
