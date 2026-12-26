<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/** Consume only explicit, committed linked identity revisions, never the latest
 * local-only academic projection. Issued fiscal data and payer grants remain
 * independent of this authorization fence. */
final class LinkedAcademicIdentity
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new RuntimeException('PAYMENT_OTP_LINKED_IDENTITY_UNAVAILABLE',503);
    }

    public static function validRevision(mixed $value):bool
    {
        return is_string($value)&&preg_match('/^(?:[1-9][0-9]{0,19}|l1:[a-f0-9]{64})$/D',$value)===1;
    }

    /** A committed null recipient is not permission to resurrect the
     * historical WEB address. Explicit authorized payers override separately. */
    public static function recipientEmail(?array $linked,mixed $historical):string
    {
        $value=($linked['linked']??false)===true?($linked['email']??null):$historical;
        return strtolower(trim((string)$value));
    }

    public static function decode(array $event,int $id,int $idpag,string $source):array
    {
        $json=json_decode($event['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        $canonical=$json['canonical_json']??null;
        self::check((string)($event['RESOURCE_ID']??'')===(string)$id
            && is_string($canonical)&&hash('sha256',$canonical)===($event['AFTER_HASH']??null)
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',(string)($event['UUID_EVENT']??''))===1);
        $m=json_decode($canonical,true,16,JSON_THROW_ON_ERROR);
        // Historical PENDING was written only after the local projection and PAY
        // revocations committed. The removed campus condition has no PAY effect.
        self::check((($event['RESULT']??null)==='SUCCESS'&&($event['ACTION']??'LINKED_IDENTITY_COMMITTED')==='LINKED_IDENTITY_COMMITTED')
            ||(($event['RESULT']??null)==='PENDING'&&($event['ACTION']??null)==='LINKED_IDENTITY_PENDING'
                &&is_array($m['moodle']??null)&&!array_key_exists('pay_revision_basis',$m)));
        self::check(($m['schema']??null)==='LINKED_ACADEMIC_IDENTITY_V1'
            && ($m['enrollment_id']??null)===$id&&($m['idpag']??null)===$idpag&&($m['source']??null)===$source
            && is_int($m['projection_revision']??null)&&$m['projection_revision']>0
            && preg_match('/^[a-f0-9]{64}$/D',(string)($m['anchor_sha256']??''))===1
            && preg_match('/^[a-f0-9]{64}$/D',(string)($m['identity_sha256']??''))===1);
        self::revisionForManifest('1',$event,$m); // validate basis before use
        return $m;
    }

    public static function token(string $base,array $event):string
    {
        self::check(preg_match('/^[1-9][0-9]{0,19}$/D',$base)===1);
        return 'l1:'.hash('sha256',json_encode([$base,$event['UUID_EVENT'],$event['AFTER_HASH']],JSON_THROW_ON_ERROR));
    }

    /** Preserve prior authorization proof when an audit-only revision changes no PAY recipient. */
    public static function revisionForManifest(string $base,array $event,array $manifest):string
    {
        self::check(preg_match('/^[1-9][0-9]{0,19}$/D',$base)===1);
        $basis=array_key_exists('pay_revision_basis',$manifest)?$manifest['pay_revision_basis']:'SELF';
        if (array_key_exists('pay_revision_basis',$manifest)) {
            self::check(is_bool($manifest['pay_recipient_changes']??null)&&($basis==='SELF')===$manifest['pay_recipient_changes']);
        }
        if ($basis===null) return $base;
        if ($basis==='SELF') return self::token($base,$event);
        self::check(is_array($basis)&&count($basis)===2
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',(string)($basis['uuid']??''))===1
            &&preg_match('/^[a-f0-9]{64}$/D',(string)($basis['sha256']??''))===1);
        return self::token($base,['UUID_EVENT'=>$basis['uuid'],'AFTER_HASH'=>$basis['sha256']]);
    }

    private static function project(PDO $web,array $event,int $id,int $idpag,string $base,string $source):array
    {
        $m=self::decode($event,$id,$idpag,$source);
        $columns=$web->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')")->fetchAll(PDO::FETCH_COLUMN);
        $type=in_array('TIPUS_DOCUMENT',$columns,true)?'i.TIPUS_DOCUMENT':'NULL';
        $country=in_array('PAIS_EMISSOR_DOCUMENT',$columns,true)?'i.PAIS_EMISSOR_DOCUMENT':'NULL';
        $q=$web->prepare("SELECT i.IDPAG,i.DNI,i.CORREU,i.ACADEMIC_IDENTITY_REVISION,
            p.HISTORICAL_DNI,p.HISTORICAL_EMAIL,p.HISTORICAL_IDPAG,p.ANCHOR_SHA256,p.ACADEMIC_DNI,p.ACADEMIC_EMAIL,p.DOCUMENT_TYPE,p.ISSUER_COUNTRY,
            SHA2(CAST(JSON_ARRAY(CAST(i.ID AS CHAR),HEX(i.DNI),HEX(i.CORREU),HEX($type),HEX($country),
            CAST(i.DATA_INSC AS CHAR),CAST(i.IDPAG AS CHAR)) AS CHAR),256) AS ANCHOR_NOW
            FROM academic_identity_projection_history p JOIN inscripcions i ON i.ID=p.ENROLLMENT_ID
            WHERE p.ENROLLMENT_ID=? AND p.REVISION=? LIMIT 2");
        $q->execute([$id,$m['projection_revision']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::check(count($rows)===1);$r=$rows[0];
        self::check((string)$r['ACADEMIC_IDENTITY_REVISION']===$base&&(string)$r['IDPAG']===(string)$idpag
            && (string)$r['HISTORICAL_IDPAG']===(string)$idpag&&$r['DNI']===$r['HISTORICAL_DNI']&&$r['CORREU']===$r['HISTORICAL_EMAIL']
            && $r['ANCHOR_NOW']===$r['ANCHOR_SHA256']&&$r['ANCHOR_SHA256']===$m['anchor_sha256']
            && hash('sha256',json_encode([$r['ACADEMIC_DNI'],$r['ACADEMIC_EMAIL'],$r['DOCUMENT_TYPE'],$r['ISSUER_COUNTRY']],JSON_THROW_ON_ERROR))===$m['identity_sha256']);
        return ['revision'=>self::revisionForManifest($base,$event,$m),'email'=>$r['ACADEMIC_EMAIL'],'linked'=>true];
    }

    /** Fetch all latest seals in one query, with bounded membership. */
    public static function resolveMany(PDO $sif,PDO $web,int $idpag,array $members,string $source):array
    {
        self::check($idpag>0&&in_array($source,['CURS','PACK','GRUP'],true)&&count($members)>0&&count($members)<=2000);
        $out=[];
        foreach ($members as $id=>$base) {
            self::check(is_int($id)&&$id>0&&is_string($base)&&preg_match('/^[1-9][0-9]{0,19}$/D',$base)===1);
            $out[$id]=['revision'=>$base,'email'=>null,'linked'=>false];
        }
        // No campus-wide or IDPAG-wide pending fence. Historical pending seals
        // are evaluated only for current members and verified against WEB below.
        $ids=array_map('strval',array_keys($members));
        $in=implode(',',array_fill(0,count($ids),'?'));
        $q=$sif->prepare("SELECT e.UUID_EVENT,e.ACTION,e.RESULT,e.RESOURCE_ID,e.AFTER_HASH,e.CHANGESET_JSON
            FROM sif_audit_event e JOIN (SELECT RESOURCE_ID,MAX(ID) AS latest_id FROM sif_audit_event
                WHERE RESOURCE_TYPE='ACADEMIC_IDENTITY_LINKED' AND ACTION IN ('LINKED_IDENTITY_PENDING','LINKED_IDENTITY_COMMITTED')
                AND RESOURCE_ID IN ($in) GROUP BY RESOURCE_ID) latest ON e.ID=latest.latest_id");
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $event) {
            $id=(int)$event['RESOURCE_ID'];
            self::check(isset($members[$id])&&!$out[$id]['linked']);
            $out[$id]=self::project($web,$event,$id,$idpag,$members[$id],$source);
        }
        return $out;
    }

    public static function resolve(PDO $sif,PDO $web,int $id,int $idpag,string $base,string $source='CURS'):array
    {
        return self::resolveMany($sif,$web,$idpag,[$id=>$base],$source)[$id];
    }
}
