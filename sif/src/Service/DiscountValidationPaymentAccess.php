<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Reissue the existing CURS handoff only after all current manual decisions are durable. */
final class DiscountValidationPaymentAccess
{
    public function create(\PDO $sif,\PDO $web,int $id):array
    {
        return $this->createForNotice($sif,$web,$id)['access'];
    }

    /** Private worker contract: the provenance is never returned by the HTTP payment-access action. */
    public function createForNotice(\PDO $sif,\PDO $web,int $id,bool $legacyDocumentaryNotice=false,bool $bookmarkableDocumentaryMail=false):array
    {
        if($sif->inTransaction()||$web->inTransaction())throw SifException::conflict('Discount payment access owns its read transaction.');
        if($id<1||$id>2147483647||!(in_array(getenv('SIF_ENV'), ['development','preproduction'],true)
            || (TransitionalBusinessRuntime::enabled('DISCOUNT_PAYMENT')
                && (TransitionalBusinessRuntime::enabled('DISCOUNT') || TransitionalBusinessRuntime::enabled('NOVICE')))))
            throw SifException::unavailable('Discount payment access is available only on configured DEV.');
        if(getenv('SIF_ENV')==='production'){
            TransitionalBusinessRuntime::assertDatabase($sif,'sif');
            TransitionalBusinessRuntime::assertDatabase($web,'web');
        }
        $rows=self::rows($web,'SELECT * FROM inscripcions WHERE ID=? LIMIT 2',[$id]);
        if(count($rows)!==1)throw SifException::conflict('Discount payment enrollment missing or ambiguous.');
        $row=$rows[0];$payer=filter_var($row['IDPAG']??null,FILTER_VALIDATE_INT);
        if(!is_int($payer)||$payer<1||(int)($row['ID']??0)!==$id
            ||!in_array((string)($row['INSC CURS']??''),['0','1','M'],true)
            ||!in_array($row['TIPUS_INSC']??null,[null,'','I','R'],true))
            throw SifException::conflict('Discount payment enrollment is not active.');
        $siblings=self::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? AND `INSC CURS` IN (\'0\', \'1\', \'M\') LIMIT 2',[$payer]);
        if(count($siblings)!==1||(int)$siblings[0]['ID']!==$id)throw SifException::conflict('Discount payment payer is shared or changed.');
        $type=(string)($row['TIPUS_DESC']??'');$state=(string)($row['VALID_DESC']??'');
        $novice=self::rows($web,'SELECT ID,ID_INSC,VALIDAT FROM recent_titulat WHERE ID_INSC=? LIMIT 2',[$id]);
        if(count($novice)>1)throw SifException::conflict('Discount payment novice source ambiguous.');
        if((in_array($type,['4','5','6','7','8'],true)&&$state==='0')
            ||($novice!==[]&&(string)($novice[0]['VALIDAT']??'')==='0')){
            // A finished historical documentary review may still be notified
            // while novice review is pending. Its legacy status mapping must
            // nevertheless be proved; this does not create payment access.
            $proof=$legacyDocumentaryNotice?(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$row):null;
            return ['access'=>['id_insc'=>$id,'notification_sent'=>false,'available'=>false,'reason'=>'VALIDATION_PENDING','url'=>null,'payment_created'=>false],'documentary'=>$proof];
        }
        if((in_array($type,['4','5','6','7','8'],true)&&$state!=='1')
            ||($novice!==[]&&!in_array((string)($novice[0]['VALIDAT']??''),['1','2'],true)))
            throw SifException::conflict('Discount payment decision is not final.');
        try{$amount=DecimalAmount::cents($row['A_PAGAR']??null);$paid=DecimalAmount::cents($row['PAGAMENT']??null);}
        catch(\InvalidArgumentException){throw SifException::conflict('Discount payment balance invalid.');}
        if($amount<0||$paid<0||$paid>$amount)throw SifException::conflict('Discount payment balance inconsistent.');
        if($paid===$amount)return ['access'=>['id_insc'=>$id,'notification_sent'=>false,'available'=>false,'reason'=>'NO_PENDING_AMOUNT','url'=>null,'payment_created'=>false],'documentary'=>null];
        // The novice journal is independent of documentary price projection.
        NoviceSecretaryPaymentReadiness::assertReady($sif,$web,$id);
        $sif->beginTransaction();
        try{
            SensitiveDiscountPaymentFence::assertOpen($sif,$id);
            $qualified=(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$row);
            $documentary=($qualified['provenance']??null)==='NOT_DOCUMENTARY'?null:$qualified;
            if(in_array($type,['5','6','7','8'],true)&&!in_array($documentary['provenance']??null,['UC020B_VERIFIED','UC116_VERIFIED'],true))
                throw SifException::conflict('Discount payment documentary lineage unavailable.');
        }finally{if($sif->inTransaction())$sif->rollBack();}
        if($type==='4'||(in_array($type,['0','1'],true)&&$state==='2'&&$documentary===null)){
            $usoc=(new UsocSecretaryPaymentAccessService())->create($sif,$web,$id);
            return ['access'=>['available'=>true]+$usoc,'documentary'=>null];
        }
        if(getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            ||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1')
            throw SifException::unavailable('Discount payment handoff requires the canonical SIF course checkout.');
        // An emailed documentary invitation must be reusable: the v1 UC-014
        // token is valid for only 30 minutes and belongs in the live checkout,
        // not in a message that can be opened days later. PAY reissues that v1
        // token when the original bookmarkable enrollment URL is opened.
        // Keep direct Intranet payment-access responses short-lived.
        if($bookmarkableDocumentaryMail){
            if(!in_array($documentary['provenance']??null,['UC020B_VERIFIED','UC116_VERIFIED'],true))
                throw SifException::conflict('Documentary mail requires verified review provenance.');
            $url=(new CoursePaymentContinuationLink())->bookmarkableInvitationUrl($web,$payer,(string)getenv('SIF_ENV'));
            if($url===null)throw SifException::unavailable('Bookmarkable documentary payment invitation unavailable.');
            $ttl=null;
        }else{
            // Only a direct Intranet handoff creates an ephemeral UC-014 token.
            // The bookmarkable documentary mail route above uses the existing
            // encrypted IDPAG invitation and MUST NOT require private token
            // helpers that are irrelevant to that mail flow.
            $configured=(string)getenv('SIF_PAY_WEB_ROOT');$runtime=$configured===''?false:realpath($configured);
            $public=realpath(dirname(__DIR__,2).'/public');
            if($runtime===false||$public===false||$runtime===$public||str_starts_with($runtime.DIRECTORY_SEPARATOR,$public.DIRECTORY_SEPARATOR))
                throw SifException::unavailable('Private CURS payment handoff runtime unavailable.');
            foreach(['CourseCheckoutToken.php','inc/PrismaPayUrls.php'] as $path){
                $file=realpath($runtime.'/'.$path);
                if($file===false||!str_starts_with($file,$runtime.DIRECTORY_SEPARATOR))throw SifException::unavailable('CURS payment handoff helper unavailable.');
                require_once $file;
            }
            $url=\PrismaPayUrls::url('/pagament/#'.\CourseCheckoutToken::issue($payer,$id));
            $ttl=1800;
        }
        if(getenv('SIF_ENV')==='production' && (!is_string($url)
            || !str_starts_with($url,'https://'.TransitionalBusinessRuntime::schema('pay').'/pagament/')))
            throw SifException::conflict('Payment handoff target mismatch');
        return ['access'=>['available'=>true,'url'=>$url,'id_insc'=>$id,'expires_in_seconds'=>$ttl,
            'purpose'=>'ENROLLMENT_ACCESS_ONLY','payment_created'=>false,'notification_sent'=>false],'documentary'=>$documentary];
    }

    private static function rows(\PDO $db,string $sql,array $parameters):array
    {
        try{$s=$db->prepare($sql);
            if($s===false||$s->execute($parameters)!==true)throw SifException::unavailable('Discount payment source unavailable.');
            $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($s->errorCode(),['00000','02000',null,''],true))throw SifException::unavailable('Discount payment source unavailable.');
            return $rows;
        }catch(\PDOException){throw SifException::unavailable('Discount payment source unavailable.');}
    }
}
