<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Private qualification reader; enrollment identity and a live case grant are mandatory. */
final class NoviceSecretaryReviewEvidence
{
    public const MAX_BYTES = 5242880;

    public function read(\PDO $sif,\PDO $web,int $id,string $actor,array $roles,
        array $rolesByAction,string $root,string $retentionCode,?string $documentRoot=null): array
    {
        if ($id<1 || $sif->inTransaction() || $web->inTransaction() || trim($retentionCode)==='') {
            throw SifException::conflict('Private qualification review context unavailable.');
        }
        $legacy=$this->rows($web,'SELECT i.CURS,i.DNI,r.VALIDAT FROM inscripcions i
            JOIN recent_titulat r ON r.ID_INSC=i.ID WHERE i.ID=? LIMIT 2',[$id]);
        if (count($legacy)!==1) throw SifException::conflict('Qualification enrollment is ambiguous.');
        NovicePromotionLegacyStatus::fromDatabase($legacy[0]['VALIDAT']??null);
        if (!$sif->beginTransaction()) throw SifException::unavailable('Private qualification read cannot start.');
        try {
            $cases=$this->rows($sif,"SELECT v.UUID_VALIDATION,v.UUID_OPERATION,v.SUBJECT_PARTY_KEY,
                    v.STATUS,p.NIF_CIF,p.PARTY_KEY,op.PRODUCT_CODE
                FROM discount_validation v JOIN commercial_operation op ON op.UUID_OPERATION=v.UUID_OPERATION
                JOIN commercial_operation_party p ON p.UUID_OPERATION=op.UUID_OPERATION AND p.PARTY_ROLE='PARTICIPANT'
                WHERE op.SOURCE_TYPE='CURS' AND op.SOURCE_ID=? AND op.PRODUCT_TYPE='CURS'
                    AND v.DISCOUNT_TYPE='NOVICE_TEACHER' LIMIT 2 FOR UPDATE",[(string)$id]);
            if (count($cases)!==1 || ($cases[0]['PRODUCT_CODE']??null)!==$legacy[0]['CURS']
                || ($cases[0]['PARTY_KEY']??null)!==($cases[0]['SUBJECT_PARTY_KEY']??null)
                || self::identity((string)($legacy[0]['DNI']??''))===''
                || self::identity((string)($legacy[0]['DNI']??''))!==self::identity((string)($cases[0]['NIF_CIF']??''))
                || !in_array($cases[0]['STATUS']??null,['PENDING','VALIDATED','REJECTED'],true)) {
                throw SifException::conflict('Qualification case does not match the enrolled participant.');
            }
            $case=$cases[0];
            $access=new DiscountEvidenceCaseAccess($sif,$rolesByAction);
            $access->assertAllowed($actor,$case['UUID_VALIDATION'],$case['UUID_OPERATION'],
                $case['SUBJECT_PARTY_KEY'],'READ_EVIDENCE',$roles);
            $this->lockCurrentGrant($sif,$actor,$case['UUID_VALIDATION']);
            $proofs=$this->rows($sif,'SELECT * FROM discount_evidence
                WHERE UUID_VALIDATION=? AND DELETED_AT IS NULL LIMIT 2 FOR UPDATE',[$case['UUID_VALIDATION']]);
            if (count($proofs)!==1) throw SifException::conflict('A single private qualification is required.');
            $proof=$proofs[0];
            $due=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($proof['DELETE_AFTER']??''),new \DateTimeZone('UTC'));
            if (($proof['STORAGE_STATUS']??null)!=='READY'
                || ($proof['ACCESS_CLASSIFICATION']??null)!=='RESTRICTED'
                || ($proof['EVIDENCE_TYPE']??null)!=='ACADEMIC_QUALIFICATION'
                || ($proof['PURPOSE_CODE']??null)!=='NOVICE_ACADEMIC_QUALIFICATION'
                || ($proof['RETENTION_POLICY_CODE']??null)!==$retentionCode
                || empty($proof['STORED_AT']) || !empty($proof['DELETED_AT'])
                || !$due || $due->format('Y-m-d H:i:s')!==$proof['DELETE_AFTER']
                || $due<=new \DateTimeImmutable('now',new \DateTimeZone('UTC'))) {
                throw SifException::conflict('Qualification is unavailable under its custody policy.');
            }
            $content=self::readVerified($root,$proof,$documentRoot);
            // Check revocation again immediately before releasing bytes.
            $access->assertAllowed($actor,$case['UUID_VALIDATION'],$case['UUID_OPERATION'],
                $case['SUBJECT_PARTY_KEY'],'READ_EVIDENCE',$roles);
            $this->lockCurrentGrant($sif,$actor,$case['UUID_VALIDATION']);
            if (!$sif->commit()) throw SifException::unavailable('Private qualification read cannot finish.');
            return ['id_insc'=>$id,'uuid_validation'=>$case['UUID_VALIDATION'],
                'uuid_evidence'=>$proof['UUID_EVIDENCE']] + $content;
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }

    public static function readVerified(string $root,array $proof,?string $documentRoot=null): array
    {
        $base=realpath($root);
        $public=$documentRoot===null?false:realpath($documentRoot);
        $ref=$proof['STORAGE_REF']??null;
        $hash=$proof['CONTENT_HASH']??null;
        $size=filter_var($proof['SIZE_BYTES']??null,FILTER_VALIDATE_INT);
        $mime=$proof['MIME_TYPE']??null;
        if ($base===false || !is_dir($base) || is_link($root)
            || ($public!==false && ($base===$public || str_starts_with($base,$public.DIRECTORY_SEPARATOR)))
            || !is_string($ref) || preg_match('/^novice-evidence\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.bin$/D',$ref)!==1
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D',$hash)!==1
            || !is_int($size) || $size<1 || $size>self::MAX_BYTES
            || !in_array($mime,['application/pdf','image/jpeg','image/png'],true)) {
            throw SifException::conflict('Qualification private reference is invalid.');
        }
        $directory=$base.'/novice-evidence';$path=$base.'/'.$ref;
        clearstatcache(true,$path);
        $dirMode=@fileperms($directory);$fileMode=@fileperms($path);
        if (is_link($directory) || is_link($path) || realpath($directory)!==$directory
            || !is_file($path) || $dirMode===false || ($dirMode&0077)!==0
            || $fileMode===false || ($fileMode&0077)!==0) {
            throw SifException::unavailable('Qualification private bytes unavailable.');
        }
        $handle=@fopen($path,'rb');
        if ($handle===false) throw SifException::unavailable('Qualification private bytes unreadable.');
        try { $bytes=stream_get_contents($handle,self::MAX_BYTES+1); }
        finally { fclose($handle); }
        if (!is_string($bytes) || strlen($bytes)!==$size || !hash_equals($hash,hash('sha256',$bytes))
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$mime) {
            throw SifException::conflict('Qualification content integrity changed.');
        }
        return ['content_base64'=>base64_encode($bytes),'content_hash'=>$hash,'size_bytes'=>$size,'mime_type'=>$mime];
    }
    private static function identity(string $s): string
    {return strtoupper((string)preg_replace('/[\s.\-]+/u','',trim($s)));}
    private function lockCurrentGrant(\PDO $db,string $actor,string $validation): void
    {
        // A locking read is current even under MySQL REPEATABLE READ. It
        // serializes revocation with this bounded delivery transaction.
        $rows=$this->rows($db,"SELECT UUID_VALIDATION FROM discount_evidence_access_grant
            WHERE ACTOR_ID=? AND UUID_VALIDATION=? AND ACTION_CODE='READ_EVIDENCE'
                AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP() FOR UPDATE",[$actor,$validation]);
        if (count($rows)!==1 || ($rows[0]['UUID_VALIDATION']??null)!==$validation) {
            throw SifException::forbidden('Qualification case grant was revoked or expired.');
        }
    }
    private function rows(\PDO $db,string $sql,array $args): array
    {
        $q=$db->prepare($sql);
        if ($q===false || !$q->execute($args)) throw SifException::unavailable('Qualification source unavailable.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
            throw SifException::unavailable('Qualification source result incomplete.');
        return $rows;
    }
}
