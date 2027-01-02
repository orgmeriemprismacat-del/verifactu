<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Private #2007 consumer of the canonical PAY invitation issuer.
 * Only the locked COMMUNICATION_CONTEXT replay may call issueLocked.
 * No contact mutation, link rotation, new checkout or payment initiation.
 */
final class TransitionalCourseChangeDestinationLink
{
    /** The request is built by the private communication worker from its approved recipient. */
    public static function assertScope(array $context,array $request):void
    {
        foreach (['price_cents','fee_cents','destination_paid_cents'] as $k) {
            if (!is_int($context[$k]??null)||$context[$k]<0||$context[$k]>999999999999)
                throw new \DomainException('REVIEW: invalid destination notice amount');
        }
        if (!is_string($context['event']??null)||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$context['event'])!==1)
            throw new \DomainException('REVIEW: invalid destination notice event');
        $due=$context['price_cents']+$context['fee_cents']-$context['destination_paid_cents'];
        $schema=$context['schema']??null;
        $unpaid=$schema==='UC071_UNPAID_NOTICE_CONTEXT_V1';
        $unpaidFiscal=$schema==='UC071_UNPAID_FISCAL_NOTICE_CONTEXT_V1';
        if ($unpaid||$unpaidFiscal) {
            if ($unpaid?$context['fee_cents']!==0:($context['fee_cents']===0
                ?(array_key_exists('fee_prior_cents',$context)||array_key_exists('fee_increment_cents',$context))
                :(!is_int($context['fee_prior_cents']??null)||$context['fee_prior_cents']<0
                ||!is_int($context['fee_increment_cents']??null)||$context['fee_increment_cents']<0
                ||$context['fee_prior_cents']+$context['fee_increment_cents']!==$context['fee_cents'])))
                throw new \DomainException('REVIEW: invalid unpaid fiscal fee');
            foreach (['original_paid_cents','destination_paid_cents','reserved_at_origin_cents','refund_cents'] as $k)
                if (($context[$k]??null)!==0) throw new \DomainException('REVIEW: invalid unpaid notice');
            if (($context['treatment']??null)!==''||!array_key_exists('surplus_case_id',$context)||$context['surplus_case_id']!==null)
                throw new \DomainException('REVIEW: invalid unpaid treatment');
        }
        if ((!$unpaid&&!$unpaidFiscal&&$schema!=='UC071_TRANSITIONAL_NOTICE_CONTEXT_V1')
            ||!is_int($context['destination']??null)||$context['destination']<1
            ||!is_int($context['destination_idpag']??null)||$context['destination_idpag']<1
            ||$context['destination']===($context['origin']??null)
            ||$context['destination_idpag']===($context['origin_idpag']??null)
            ||$due<=0||count($request)!==5
            ||($request['event']??null)!==($context['event']??null)
            ||($request['destination']??null)!==$context['destination']
            ||($request['idpag']??null)!==$context['destination_idpag']
            ||($request['due_cents']??null)!==$due
            ||!is_string($request['recipient_sha256']??null)
            ||preg_match('/^[a-f0-9]{64}$/D',$request['recipient_sha256'])!==1)
            throw new \DomainException('REVIEW: destination payment notice scope differs');
    }

    private static function cents(mixed $value):int
    {
        if ((!is_string($value)&&!is_int($value))
            ||preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)!==1)
            throw new \DomainException('REVIEW: destination payment projection unavailable');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function issueLocked(PDO $sif,PDO $web,array $context,array $request,array $config):string
    {
        if (!in_array($context['schema']??null,['UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','UC071_UNPAID_FISCAL_NOTICE_CONTEXT_V1'],true))
            throw new \DomainException('REVIEW: paid notice owner required');
        return self::issueVerified($sif,$web,$context,$request,$config);
    }

    /** Only the unpaid owner may call, after verifying the signed original,
     * committed academic/Moodle journal and the locked zero-fund evidence. */
    public static function issueUnpaidLocked(PDO $sif,PDO $web,array $context,array $request,array $config):string
    {
        if (($context['schema']??null)!=='UC071_UNPAID_NOTICE_CONTEXT_V1')
            throw new \DomainException('REVIEW: unpaid notice owner required');
        return self::issueVerified($sif,$web,$context,$request,$config);
    }

    private static function issueVerified(PDO $sif,PDO $web,array $context,array $request,array $config):string
    {
        self::assertScope($context,$request);
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            ||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new \LogicException('Owning DEV transactions required');
        // #2198 canonical gates and #2179 recipient + rotation controls.
        // Old branches must not fall back to an unversioned invitation.
        if (!is_callable([HistoricalPaymentAccess::class,'assertCanonicalGates'])
            ||!method_exists(PaymentAccessOtpService::class,'noticeInvitation')
            ||!method_exists(CoursePaymentContinuationLink::class,'bookmarkableInvitationUrl'))
            throw new \RuntimeException('Destination invitation dependencies unavailable',503);
        // Current PAY can issue native ci2 links without enabling the
        // historical CBC recovery gate. The canonical resolver still checks
        // the appropriate gates for each actual token (including legacy).
        if (method_exists(HistoricalPaymentAccess::class,'nativeShape')) {
            HistoricalPaymentAccess::assertCanonicalGates('CURS',true);
        } else {
            HistoricalPaymentAccess::assertCanonicalGates('CURS');
        }

        $id=$context['destination'];$idpag=$context['destination_idpag'];
        $q=$web->prepare('SELECT ID,IDPAG,CORREU,A_PAGAR,PAGAMENT,TIPUS_INSC,TIPUS_DESC,VALID_DESC,
            `INSC CURS` AS state,DATA_BAIXA FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE');
        if (!$q->execute([$idpag])) throw new \RuntimeException('Destination read unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $row=$rows[0]??[];
        if (count($rows)!==1||(string)($row['ID']??'')!==(string)$id
            ||(string)($row['IDPAG']??'')!==(string)$idpag
            ||!in_array((string)($row['state']??''),['0','1'],true)
            ||($row['DATA_BAIXA']??null)!==null||($row['TIPUS_INSC']??null)!=='I'
            ||!in_array((string)($row['TIPUS_DESC']??''),['0','1','2','5','6','7','8'],true)
            ||(in_array((string)$row['TIPUS_DESC'],['5','6','7','8'],true)&&(string)$row['VALID_DESC']!=='1')
            ||(in_array((string)$row['TIPUS_DESC'],['0','1'],true)&&(string)$row['VALID_DESC']==='2')
            ||self::cents($row['A_PAGAR']??null)!==$context['price_cents']+$context['fee_cents']
            ||self::cents($row['PAGAMENT']??null)!==$context['destination_paid_cents']
            ||!filter_var($row['CORREU']??'',FILTER_VALIDATE_EMAIL)
            ||!hash_equals($request['recipient_sha256'],hash('sha256',strtolower(trim($row['CORREU'])))))
            throw new \DomainException('REVIEW: destination payment or recipient changed');
        // The authorized OTP contact must match the academic addressee; a third
        // party's invitation must follow its separate payer communication flow.
        $current=(new PaymentAccessOtpService($sif,$web,$config))->noticeInvitation($id,$idpag,$request['recipient_sha256']);
        $issue=static function()use($current,$web,$idpag):string {
            $url=$current??(new CoursePaymentContinuationLink())->bookmarkableInvitationUrl($web,$idpag,'development');
            if (!is_string($url)) throw new \RuntimeException('Destination invitation unavailable',503);
            return $url;
        };
        $verify=static fn(string $url):bool=>self::verifyInvitation($url,$current,$id,$idpag,
            static function(string $token,bool $native)use($web,$sif,$config):array {
                if ($native && method_exists(CoursePaymentContinuationLink::class,'loadPrivateCodec')) {
                    CoursePaymentContinuationLink::loadPrivateCodec('CourseCheckoutToken.php');
                } else {
                    HistoricalPaymentAccess::loadPrivateCheckout(dirname(__DIR__,2).'/public');
                }
                // Owner validates authenticity, current payment status,
                // unique enrollment, revocation and superseding cp2 history.
                return (new HistoricalPaymentAccess($web,$sif,$config))->resolve('pagament',$token);
            });
        return TransitionalCourseChangeStableInvitation::resolve($context,$request,$issue,$verify);
    }

    /** Verification seam for the stable per-event capability. No local
     * cryptographic verifier or fallback to an obsolete invitation. */
    public static function verifyInvitation(string $url,?string $current,int $id,int $idpag,\Closure $resolve):bool
    {
        $prefix='https://pay-dev.prisma.cat/pagament/#';
        if (!str_starts_with($url,$prefix)||strlen($url)<=strlen($prefix)
            ||strlen($url)>4096||preg_match('/[\x00-\x20\\\\]/',$url)) return false;
        // A current cp2 invitation is already verified for the authorized
        // recipient by noticeInvitation; cached ci2/CBC must not supersede it.
        if ($current!==null) {
            if (hash_equals($current,$url)) return true;
            if (str_starts_with($current,$prefix.'cp3.') || str_starts_with($url,$prefix.'cp3.')) {
                try { return CoursePayerEvents::sameInvitationUrl($current,$url); } catch (\Throwable) { return false; }
            }
            return false;
        }
        $token=rawurldecode(substr($url,strlen($prefix)));
        $native=method_exists(HistoricalPaymentAccess::class,'nativeShape')
            && HistoricalPaymentAccess::nativeShape('pagament',$token);
        if (!$native&&!HistoricalPaymentAccess::legacyShape($token)) return false;
        // Errors propagate to REVIEW; never replace the cached link on failure.
        $scope=$resolve($token,$native);
        return is_array($scope)&&($scope['source']??null)==='CURS'
            &&($scope['id_insc']??null)===$id&&($scope['idpag']??null)===$idpag;
    }
}
