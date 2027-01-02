<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use DomainException;

/**
 * #2008 locked WEB intent and server evidence for one ordinary enrollment.
 * The approval provider must independently authorize the exact input digest,
 * grants, fiscal cause and selected lots. Never construct it from HTTP fields.
 */
final class EnrollmentCancellationWebApproval
{
    private ?array $source = null;
    private ?array $plan = null;

    public function __construct(
        private PDO $web,
        private int $enrollment,
        private \Closure $approval,
        private \Closure $obligation,
        private \Closure $ownership
    ) {}

    private function guard(PDO $sif): void
    {
        if (!TransitionalBusinessRuntime::individualCancellation() || $this->web === $sif
            || !$this->web->inTransaction() || !$sif->inTransaction()
            || $this->web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !is_callable([TransitionalEnrollmentCommercialEvidence::class,'lockedIndividual'])
            || !is_callable([TransitionalEnrollmentCommercialEvidence::class,'cancellationProtection'])) {
            throw new \LogicException('Locked WEB and SIF transactions and #2182 required');
        }
    }

    /** Verify the #2008 WEB journal's original key order, not MySQL's
     * normalized JSON representation. The approval hash must cover the
     * actual notes, mail preferences and chosen amounts being consumed. */
    public static function matchesIntentDigest(array $intent,string $digest): bool
    {
        $ordered=static function(array $input,array $keys): ?array {
            if (count($input)!==count($keys) || array_diff($keys,array_keys($input))) return null;
            $out=[];
            foreach ($keys as $key) $out[$key]=$input[$key];
            return $out;
        };
        $keys=['reason','notes','skip','choice','paid','refund','keep','hold','notices','mail'];
        if (isset($intent['final_ticket']) && isset($intent['course_cancellation'])) return false;
        if (array_key_exists('final_ticket',$intent)) {
            if (!is_string($intent['final_ticket']) || !preg_match('/^[a-f0-9]{64}$/D',$intent['final_ticket'])) return false;
            $keys[]='final_ticket';
        }
        if (array_key_exists('course_cancellation',$intent)) $keys[]='course_cancellation';
        $canonical=$ordered($intent,$keys);
        if (!$canonical || !is_array($canonical['notices']) || !is_array($canonical['mail'])) return false;
        $canonical['notices']=$ordered($canonical['notices'],['tutor_hash']);
        $canonical['mail']=$ordered($canonical['mail'],['student_hash','author','department','course','more']);
        if (!$canonical['notices'] || !$canonical['mail'] || !is_array($canonical['mail']['course'])) return false;
        $course=$canonical['mail']['course'];
        $canonical['mail']['course']=$ordered($course,array_key_exists('TUTOR_NOM',$course)
            ? ['TITOL','DATAI','TUTOR_NOM']:['TITOL','DATAI']);
        if (!$canonical['mail']['course']) return false;
        if (array_key_exists('course_cancellation',$canonical)) {
            if (!is_array($canonical['course_cancellation'])) return false;
            $canonical['course_cancellation']=$ordered($canonical['course_cancellation'],
                ['operation_id','event_uuid','manifest_digest','edition_id','child_key','baixa_request']);
            if (!$canonical['course_cancellation'] || $canonical['reason']!=='CURS ANUL·LAT'
                || $canonical['skip']!==true || $canonical['notices']['tutor_hash']!==null
                || $canonical['notes']!=='' || !in_array($canonical['choice'],['NO_PAYMENT','REVIEW'],true)) return false;
        }
        return hash_equals($digest,hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR)));
    }

    /** Independent SIF root lookup before treating a locked mass draft as
     * an approval context. The marker is part of the original WEB digest;
     * it never supplies economic authority, grants or selected receipts. */
    public static function assertCourseCancellation(PDO $sif,array $draft,string $request,int $id,string $actor):void
    {
        $intent=$draft['intent']??[];
        if (!array_key_exists('course_cancellation',$intent)) return;
        $binding=$intent['course_cancellation'];
        if (!$sif->inTransaction() || !is_array($binding) || count($binding)!==6
            || ($binding['baixa_request']??null)!==$request
            || !is_string($binding['event_uuid']??null) || !is_string($binding['edition_id']??null)
            || ($draft['source']['state']??null)!=='0')
            throw new DomainException('Invalid course cancellation draft binding');
        $child=(new \Prisma\Sif\Repository\EditionCancellationManifestRepository())
            ->child($sif,$binding['event_uuid'],$binding['edition_id'],$id,$actor);
        $m=$child['manifest'];
        $expected=['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'edition_id'=>$m['edition_id'],'child_key'=>$child['child_key'],'baixa_request'=>$child['baixa_request']];
        foreach ($expected as $key=>$value) if (($binding[$key]??null)!==$value)
            throw new DomainException('Batch draft differs from original SIF child');
        if ($intent['reason']!==$m['reason'] || $intent['skip']!==true || $intent['notes']!==''
            || $intent['notices']['tutor_hash']!==null || !in_array($intent['choice'],['NO_PAYMENT','REVIEW'],true))
            throw new DomainException('Invalid batch withdrawal intent');
    }

    /** Same ordered source projection as IntranetCancellationCommand::SOURCE.
     * Bind the signed approval to the live academic identity and original
     * financial metadata before creating a reservation, not just at WEB ACK. */
    public static function lockedSourceDigest(PDO $web,int $id): string
    {
        if (!$web->inTransaction()) throw new \LogicException('Locked WEB transaction required');
        $stmt=$web->prepare("SELECT ID,DNI,`ANY`,MES,CURS,Grup,usuari,CORREU,GENERAT,`INSC CURS` AS state,
            IDPAG,DATA_BAIXA,TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL,PAGAMENT,A_PAGAR,FRACCIONAT,FRACCIO,
            FACTURA_RELACIONADA,`DATA PAG` AS paid_at,PERENNE,MOTIU_BAIXA,
            (SELECT COUNT(*) FROM inscripcions m WHERE m.IDPAG=i.IDPAG) AS members,
            (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
            FROM inscripcions i WHERE ID=? FOR UPDATE");
        $stmt->execute([$id]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new DomainException('Cancellation source missing or ambiguous');
        return hash('sha256',json_encode($rows[0],JSON_THROW_ON_ERROR));
    }

    /**
     * An independently approved retained obligation is not a full release.
     * Use #2182 for the original quote and its existing full release contract.
     * The additional disposition is private to cancellation and must say
     * precisely how much remains protected; never derive it from WEB debt.
     */
    public static function approvedProtection(array $source,array $quote,array $release,array $context,string $action): ?int
    {
        if (($release['basis']??null)==='APPROVED_CANCELLATION_RELEASE') {
            return $action==='RECTIFICATION_COMPLETED'
                ? TransitionalEnrollmentCommercialEvidence::cancellationProtection($source,$quote,$release,$context)
                : null;
        }
        $price=TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$quote);
        $protected=$release['protected_cents']??null;
        $released=$release['released_cents']??null;
        $ref=$release['evidence_ref']??null;
        if ($price===null || !in_array($source['state']??null,['0','1','M'],true)
            || !is_int($source['payment_cents']??null) || $source['payment_cents']<=0 || $source['payment_cents']>$price
            || ($release['basis']??null)!=='APPROVED_CANCELLATION_RETENTION'
            || ($release['approved']??null)!==true || !is_string($ref) || trim($ref)==='' || strlen($ref)>160
            || $ref===$quote['evidence_ref'] || ($release['obligation_ref']??null)!==$quote['evidence_ref']
            || !is_int($protected) || $protected<=0 || $protected>$price
            || !is_int($released) || $released!==$price-$protected
            || !in_array($action,['RECTIFICATION_COMPLETED','NO_FISCAL_EFFECT'],true)
            || ($action==='NO_FISCAL_EFFECT' && ($released!==0 || !array_key_exists('uuid_rectifying_invoice',$context) || $context['uuid_rectifying_invoice']!==null))) return null;
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $key) {
            if (($release[$key]??null)!==$source[$key]) return null;
        }
        foreach (['request_id','actor_id','input_hash','source_hash','snapshot_hash',
            'uuid_original','uuid_rectifying_invoice','classification_event_uuid'] as $key) {
            $value=$context[$key]??null;
            if (!array_key_exists($key,$release) || $release[$key]!==$value) return null;
            if ($key==='uuid_rectifying_invoice' && $action==='NO_FISCAL_EFFECT') continue;
            if (!is_string($value) || trim($value)==='' || strlen($value)>160) return null;
        }
        foreach (['input_hash','source_hash','snapshot_hash'] as $key)
            if (preg_match('/^[a-f0-9]{64}$/D',$context[$key])!==1) return null;
        return $protected;
    }

    public static function assertFinishedCourse(PDO $web,int $id):void
    {
        $q=$web->prepare("SELECT c.DATAF FROM inscripcions i
            JOIN curs c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
            JOIN aula a ON a.ID_AULA=c.ID_AULA AND a.AULA=i.Grup
            WHERE i.ID=? AND i.`INSC CURS`='M' AND COALESCE(i.GENERAT,'') NOT IN ('1','2')
            AND c.DATAF>='1000-01-01' AND c.DATAF<=CURRENT_DATE LIMIT 2 FOR SHARE");
        $q->execute([$id]);
        if (count($q->fetchAll(PDO::FETCH_COLUMN))!==1) throw new DomainException('Finished course not verified');
    }

    /** Read the exact persisted intention; not an economic approval. Shared
     * by the independent evidence intake and the actual execution. */
    public static function lockedIntent(PDO $web,string $request,int $id,string $actor): array
    {
        if (!$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Locked WEB session required');
        $stmt=$web->prepare("SELECT j.actor,j.request_id,j.input_hash,j.source_hash,j.decision_json,i.`ANY` AS edition_year,i.MES AS edition_month,i.CURS AS edition_course
            FROM intra_course_cancellation_2008 j JOIN inscripcions i ON i.ID=j.enrollment_id
            WHERE j.enrollment_id=? AND j.request_id=? AND j.phase='REVIEW'
            AND i.TIPUS_INSC='I' AND i.`INSC CURS` IN ('0','1','M')
            AND COALESCE(i.GENERAT,'') NOT IN ('1','2')
            AND COALESCE(CAST(i.DATA_BAIXA AS CHAR),'') IN ('','0000-00-00','0000-00-00 00:00:00') AND i.TIPUS_DESC<>4
            AND COALESCE(i.USOC_PAYMENT_MODEL,'')='' AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID)
            LIMIT 2 FOR UPDATE");
        $stmt->execute([$id,$request]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['actor']!==$actor || $rows[0]['request_id']!==$request) {
            throw new DomainException('Missing or changed WEB cancellation');
        }
        $row=$rows[0];
        if (!hash_equals($row['source_hash'],self::lockedSourceDigest($web,$id))) {
            throw new DomainException('Cancellation source changed since preparation');
        }
        // FRACCIONAT/FRACCIO are covered by source_hash, not fiscal evidence.
        // A reconciled partial payment must not be excluded on those flags alone.
        $intent=json_decode($row['decision_json'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($intent) || !self::matchesIntentDigest($intent,$row['input_hash'])) {
            throw new DomainException('Cancellation intent does not match the persisted digest');
        }
        if (isset($intent['course_cancellation']) && $intent['course_cancellation']['edition_id']!==
            sprintf('%04d:%02d:%s',(int)$row['edition_year'],(int)$row['edition_month'],$row['edition_course']))
            throw new DomainException('Cancellation edition differs from original source');
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id,isset($intent['course_cancellation']));
        if (($source['state']??null)==='M') self::assertFinishedCourse($web,$id);
        // A saved proposal is not proof of consent. Require a recorded agreement
        // before any new authorization that retains funds, including old drafts.
        if (in_array($intent['choice']??null,['KEEP','REFUND_PARTIAL'],true)
            && (!is_string($intent['notes']??null) || trim($intent['notes'])==='' || mb_strlen($intent['notes'],'UTF-8')>1500)) {
            throw new DomainException('Missing recorded agreement to retain funds');
        }
        foreach (['paid','refund','keep','hold'] as $field) {
            if (!is_int($intent[$field]??null) || $intent[$field]<0)
                throw new DomainException('Invalid cancellation intent amount');
        }
        if ($intent['paid']!==$source['payment_cents'] || !is_bool($intent['skip']??null)
            || !is_string($intent['reason']??null) || trim($intent['reason'])===''
            || mb_strlen($intent['reason'],'UTF-8')>80)
            throw new DomainException('Cancellation intention differs from source');
        $review=PendingRefundCases::cancellationDecision($intent['choice'],$intent['paid'],$intent['refund']);
        if (($intent['paid']===0 && $intent['choice']!=='NO_PAYMENT')
            || $intent['keep']!==($review?0:$intent['paid']-$intent['refund'])
            || $intent['hold']!==($review?$intent['paid']:0))
            throw new DomainException('Cancellation intention split changed');
        return ['source'=>$source,'intent'=>$intent,'input_hash'=>$row['input_hash'],'source_hash'=>$row['source_hash']];
    }

    public function read(PDO $sif,string $request,int $id,string $actor): array
    {
        $this->guard($sif);
        if ($id!==$this->enrollment) throw new DomainException('Cancellation lock mismatch');
        $this->source = $this->plan = null;
        $draft=self::lockedIntent($this->web,$request,$id,$actor);
        self::assertCourseCancellation($sif,$draft,$request,$id,$actor);
        $source=$draft['source'];
        $intent=$draft['intent'];
        $row=$draft;
        $finalTicket=$intent['final_ticket']??null;
        if ($finalTicket!==null) {
            if (!FinalDebtClaimExecution::validFinalIntent($intent)
                || !hash_equals($finalTicket,FinalDebtClaimExecution::lockedIndividualFinalHash($this->web,$id)))
                throw new DomainException('FINAL UC006 origin or source changed');
        }
        $a=($this->approval)($sif,$request,$id,$actor);
        $this->guard($sif);
        $d=$a['decision']??[];
        if (($a['approved']??null)!==true || ($a['actor_id']??null)!==$actor
            || ($a['price_cents']??null)!==$source['price_cents'] || ($a['state']??null)!==$source['state']
            || ($a['idpag']??null)!==$source['idpag'] || ($d['request_id']??null)!==$request
            || ($d['enrollment_id']??null)!==$id || ($d['paid']??null)!==$source['payment_cents']
            || ($d['input_hash']??null)!==$row['input_hash'] || ($d['source_hash']??null)!==$row['source_hash']
            || !isset($intent['mail'],$intent['notices']) || !array_key_exists('tutor_hash',$intent['notices'])
            || ($d['tutor_hash']??null)!==$intent['notices']['tutor_hash']
            || ($source['payment_cents']>0 && !preg_match('/^[a-f0-9]{64}$/D',$a['owner_key']??'')
                && !(is_array($a['direct_receipt_scope']??null)&&Fac044OriginalTpvReturn::validScope($a['direct_receipt_scope'])
                    &&($a['direct_receipt_scope']['enrollment_id']??null)===$id&&($a['owner_key']??null)===null))) {
            throw new DomainException('Approval does not match WEB');
        }
        foreach (['choice','paid','refund','keep','hold','reason','skip'] as $field) {
            if (!isset($intent[$field]) || ($d[$field]??null)!==$intent[$field]) throw new DomainException('Changed intent');
        }
        $manage=$decide=false;
        $seen=[];
        if (!is_array($a['grants']??null) || !array_is_list($a['grants'])) throw new DomainException('Invalid grant list');
        foreach ($a['grants'] as $index=>$grant) {
            $key=$grant['actor_id']??null;
            if (!is_string($key) || trim($key)==='' || isset($seen[$key])
                || !is_bool($grant['manage']??null) || !is_bool($grant['decide']??null)) {
                throw new DomainException('Invalid refund access');
            }
            $a['grants'][$index]=['actor_id'=>$key,'manage'=>$grant['manage'],'decide'=>$grant['decide']];
            $seen[$key]=true;
            $manage=$manage || $grant['manage'];
            $decide=$decide || $grant['decide'];
        }
        if (($d['refund']>0 && !$manage) || ($d['hold']>0 && !$decide)) {
            throw new DomainException('Missing refund operator');
        }
        unset($a['final_ticket']);
        if ($finalTicket!==null) $a['final_ticket']=$finalTicket;
        $fiscal=$a['fiscal']??[];
        $release=$a['release']??null;
        $context=['request_id'=>$request,'actor_id'=>$actor,'input_hash'=>$row['input_hash'],
            'source_hash'=>$row['source_hash'],'snapshot_hash'=>$d['snapshot_hash']??null,
            'uuid_original'=>$fiscal['uuid_original']??null,
            'uuid_rectifying_invoice'=>$fiscal['uuid_rectifying_invoice']??null,
            'classification_event_uuid'=>$fiscal['classification_event_uuid']??null];
        if ($source['payment_cents']===0) {
            // No money to release: keep the original obligation and require a
            // separately authenticated absence-of-funds attestation.
            $ref=$a['no_funds_ref']??null;
            $prior=$this->web->prepare("SELECT `DATA PAG` FROM inscripcions WHERE ID=? FOR UPDATE");
            $prior->execute([$id]);
            if ($d['choice']!=='NO_PAYMENT' || $d['refund']!==0 || $d['keep']!==0 || $d['hold']!==0
                || ($a['parts']??null)!==[] || $a['grants']!==[] || ($a['owner_key']??null)!==null
                || $release!==null || !is_string($ref) || trim($ref)==='' || strlen($ref)>160
                || !in_array((string)$prior->fetchColumn(),['','0000-00-00','0000-00-00 00:00:00'],true)
                || ($fiscal['request_id']??null)!==$request
                || !in_array($fiscal['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)) {
                throw new DomainException('Invalid unpaid cancellation approval');
            }
            $quote=($this->obligation)($sif,$this->web,$source);
            $this->guard($sif);
            $protected=TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$quote);
            if ($protected===null) throw new DomainException('Unverified original obligation');
            $a['owner_key']=null;
            // Historical field name; this digest explicitly records NO_RELEASE.
            $a['release_hash']=hash('sha256',json_encode(['NO_RELEASE',$context,$source,
                $quote['evidence_ref'],$protected,$ref],JSON_THROW_ON_ERROR));
            $this->source=$source;
            $this->plan=$a;
            return $a;
        }
        if (!is_array($release) || !in_array($fiscal['fiscal_action']??null,['RECTIFICATION_COMPLETED','NO_FISCAL_EFFECT'],true)
            || ($fiscal['request_id']??null)!==$request) throw new DomainException('Missing fiscal disposition');
        $quote=($this->obligation)($sif,$this->web,$source);
        $this->guard($sif);
        $protected=self::approvedProtection($source,$quote,$release,$context,$fiscal['fiscal_action']);
        if ($protected===null || ($protected>0 && $d['keep']<min($protected,$d['paid']))
            || ($fiscal['fiscal_action']==='NO_FISCAL_EFFECT' && $d['choice']!=='KEEP'))
            throw new DomainException('Unverified cancellation disposition or protected funds');
        $coverage=EnrollmentCancellationExecutionService::paidFiscalCoverage($fiscal,$release);
        $amounts=EnrollmentCancellationExecutionService::approvedRectificationAmounts($fiscal,$release,$coverage);
        // Override any caller-supplied convenience field with the verified amount.
        $a['protected_cents']=$protected;
        $releaseTrace=[$context,$source,$release['obligation_ref'],
            $release['evidence_ref'],$release['released_cents'],$protected];
        if (count($coverage)>1) $releaseTrace[]=$release['fiscal_coverage_hash'];
        if ($protected>0) $releaseTrace[]=$release['basis'];
        if ($amounts!==[]) $releaseTrace[]=$release['rectification_amounts_hash'];
        $a['release_hash']=hash('sha256',json_encode($releaseTrace,JSON_THROW_ON_ERROR));
        $a['release_context']=$context;
        $this->source=$source;
        $this->plan=$a;
        return $a;
    }

    public function evidence(PDO $sif,int $id,array $roots,?int $destination=null): array
    {
        $this->guard($sif);
        $source=$this->source;
        if (!$source || $source['enrollment_id']!==$id || $destination!==null || !$roots) {
            throw new DomainException('Missing cancellation receipt scope');
        }
        $proof=($this->obligation)($sif,$this->web,$source);
        $protected=self::approvedProtection($source,$proof,$this->plan['release'],
            $this->plan['release_context'],$this->plan['fiscal']['fiscal_action']);
        if ($protected===null || $protected!==$this->plan['protected_cents'])
            throw new DomainException('Unknown or changed obligation');
        if(isset($this->plan['direct_receipt_scope'])){
            // The reservation owner validates this exact receipt and every lot
            // independently. Do not mark the economic owner as verified.
            $this->guard($sif);
            return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,'verified_lots'=>[]];
        }
        $verified=[];
        foreach ($roots as $lot=>$root) {
            $receipt=($this->ownership)($sif,$this->web,$lot,$root,$source,null);
            $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$receipt);
            if ($owner===null || !hash_equals($this->plan['owner_key'],$owner)) {
                throw new DomainException('Unverified receipt owner');
            }
            $verified[$lot]=true;
        }
        $this->guard($sif);
        return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,'verified_lots'=>$verified];
    }
}

