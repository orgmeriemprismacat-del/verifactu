<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;

/** Private read-only recipient resolver. A payer notice is administrative,
 * never a refund decision; ambiguous/missing contacts stay in review. */
final class Cur010NoticeAudience
{
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('CUR010 notice contact read unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private static function email(mixed $v):?string
    {
        if (!is_string($v)) return null;
        $v=strtolower(trim($v));
        return filter_var($v,FILTER_VALIDATE_EMAIL)?$v:null;
    }
    /** Exact scope, only explicitly identified payer or group responsible.
     * No inference of payer from invoice address, cardholder or participant. */
    public static function select(array $authorizations,array $parties,array $responsibles,bool $expected):array
    {
        if ($authorizations!==[]) {
            $active=array_values(array_filter($authorizations,fn($r)=>($r['STATUS']??null)==='ACTIVE'));
            if (count($active)!==1 || ($email=self::email($active[0]['EMAIL']??null))===null
                || ($active[0]['EMAIL_SHA256']??null)!==hash('sha256',$email))
                return ['emails'=>[],'review'=>true];
            return ['emails'=>[$email],'review'=>false];
        }
        if ($parties!==[]) {
            $emails=[];
            foreach ($parties as $p) {
                if (($email=self::email($p['EMAIL']??null))===null) return ['emails'=>[],'review'=>true];
                $emails[$email]=true;
            }
            if (count($emails)!==1) return ['emails'=>[],'review'=>true];
            return ['emails'=>array_keys($emails),'review'=>false];
        }
        if ($responsibles!==[]) {
            if (count($responsibles)!==1 || ($email=self::email($responsibles[0]['EMAIL']??null))===null)
                return ['emails'=>[],'review'=>true];
            return ['emails'=>[$email],'review'=>false];
        }
        return ['emails'=>[],'review'=>$expected];
    }

    /** Only the existing HMAC committed-edition owner calls this. Return
     * contacts to the private INTRA renderer; only hashes are persisted. */
    public static function read(PDO $sif,PDO $web,array $m):array
    {
        EditionCancellationManifestRepository::childRequests($m);
        $omitted=[];$tutorReviews=0;
        foreach ($m['notice_tutors'] as $t) {
            $r=self::rows($web,"SELECT MAIL_PERSONAL AS email FROM personal WHERE SHA2(CAST(DNI AS CHAR),256)=? AND ESTAT=1",[$t['id_hash']]);
            if (count($r)!==1 || hash('sha256',strtolower(trim((string)$r[0]['email'])))!==$t['personal_hash'])
                throw new \DomainException('CUR010 tutor contact changed');
            $v=trim((string)$r[0]['email']);
            if ($v!=='' && self::email($v)===null) {$omitted[]=$t['id_hash'];$tutorReviews++;}
        }
        $contacts=[];$seen=[];$reviews=[];$allStudents=[];
        foreach ($m['children'] as $c) {
            $r=self::rows($web,'SELECT ID,IDPAG,CORREU,ENTITAT,USOC_PAYMENT_MODEL,`INSC CURS` AS state FROM inscripcions WHERE ID=? AND `ANY`=? AND MES=? AND CURS=?',[$c['enrollment_id'],(int)$m['year'],$m['month'],$m['course_code']]);
            if (count($r)!==1 || $r[0]['state']!=='X') throw new \DomainException('CUR010 notice enrollment scope changed');
            $allStudents[$c['child_key']]=$r[0];
        }
        foreach ($m['children'] as $c) {
            $r=$allStudents[$c['child_key']];$id=(int)$r['ID'];$pay=(int)$r['IDPAG'];$owner=$c['commercial_owner']??'ORDINARY';
            $source=match($owner){'PACK','GRUP'=>$owner,'USOC'=>'USOC_ALUMNE',default=>'CURS'};
            $group=in_array($owner,['PACK','GRUP'],true);
            $entity=$owner==='USOC'&&$r['USOC_PAYMENT_MODEL']==='ENTITY_FINANCING';
            $expected=$owner==='GRUP'||$owner==='REGAL'||$entity||!in_array(trim((string)$r['ENTITAT']),['','0'],true);
            $family=$group?$owner.':'.$pay:$owner.':'.$id;
            try {
                $auth=$pay>0&&$owner!=='REGAL'&&!$entity?self::rows($sif,"SELECT STATUS,ID_INSC,PAYER_EMAIL AS EMAIL,EMAIL_SHA256 FROM payment_access_contact WHERE SOURCE_TYPE=? AND IDPAG=? LIMIT 2001",[$source,$pay]):[];
                $members=$group?self::rows($web,'SELECT ID,TIPUS_INSC,DNI,CORREU FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001',[$pay]):[['ID'=>$id]];
                if (count($auth)>2000||count($members)>2000||($group&&$pay<=0)) throw new \DomainException('CUR010 payer family unavailable');
                if ($owner==='GRUP') (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($sif,$pay);
                $ids=array_map(fn($x)=>(int)$x['ID'],$members);
                if ($group) {
                    if (count($members)<($owner==='PACK'?2:1)||!in_array($id,$ids,true))
                        throw new \DomainException('CUR010 payer family incomplete');
                    foreach ($members as $member) if ($member['TIPUS_INSC']!==($owner==='PACK'?'P':'G'))
                        throw new \DomainException('CUR010 payer family ambiguous');
                    if ($owner==='PACK') {
                        $identity=[];
                        foreach ($members as $member) $identity[strtoupper(trim((string)$member['DNI'])).'|'.self::email($member['CORREU'])]=true;
                        if (count($identity)!==1) $expected=true;
                    }
                }
                foreach ($auth as $a) if (($a['STATUS']??null)==='ACTIVE' && !in_array((int)$a['ID_INSC'],$ids,true))
                    throw new \DomainException('CUR010 payer contact outside family');
                $pairs=$group?[[$owner,(string)$pay]]:[['INSCRIPCIO',(string)$id],[$source,(string)$id]];
                if ($owner==='REGAL') {
                    $g=self::rows($web,'SELECT g.ID,g.MAILC AS EMAIL,CASE WHEN BINARY TRIM(g.CODI)=BINARY TRIM(i.pag_observacions) THEN 1 ELSE 0 END AS CODE_MATCH FROM regal g JOIN inscripcions i ON i.ID=g.USAT WHERE g.USAT=? LIMIT 2',[$id]);
                    if (count($g)!==1||(int)$g[0]['CODE_MATCH']!==1) throw new \DomainException('CUR010 gift contact ambiguous');
                    $pairs=[['REGAL',(string)$g[0]['ID']]];
                }
                if ($entity) $pairs=[['USOC_ENTITAT',(string)$id]];
                $parties=[];
                foreach (array_unique($pairs,SORT_REGULAR) as [$type,$key]) {
                    $p=self::rows($sif,"SELECT p.EMAIL FROM commercial_operation o JOIN commercial_operation_party p ON p.UUID_OPERATION=o.UUID_OPERATION WHERE o.SOURCE_TYPE=? AND o.SOURCE_ID=? AND o.STATUS IN ('PAID','INVOICED','COMPLETED') AND p.PARTY_ROLE='PAYER' LIMIT 3",[$type,$key]);
                    $parties=array_merge($parties,$p);
                }
                $resp=$owner==='REGAL'&&$parties===[]?$g:[];
                if ($owner==='GRUP' && $pay>0 && $auth===[] && $parties===[]) {
                    $resp=self::rows($web,'SELECT CORREU AS EMAIL FROM respGrups WHERE IDPAG=? LIMIT 2',[$pay]);
                }
                $selected=self::select($auth,$parties,$resp,$expected);
                if ($selected['review']) $reviews[$family]=true;
                foreach ($selected['emails'] as $email) {
                    if (in_array($email,['resguard.secretaria@prisma.cat','suport@prisma.cat','suport.informatic@prisma.cat'],true)) {$reviews[$family]=true;continue;}
                    if ($email===self::email($r['CORREU'])) {if ($entity) $reviews[$family]=true;continue;}
                    if (isset($seen[$email])) continue;
                    $seen[$email]=true;
                    $contacts[]=['child_key'=>$c['child_key'],'email'=>$email];
                }
            } catch (\Exception $e) {$reviews[$family]=true;}
        }
        $payers=array_map(fn($r)=>['child_key'=>$r['child_key'],'recipient_hash'=>hash('sha256',$r['email'])],$contacts);
        return ['audience'=>['payers'=>$payers,'omitted_personal'=>$omitted,'payer_review'=>count($reviews),'tutor_review'=>$tutorReviews],
            'contacts'=>$contacts];
    }
}
