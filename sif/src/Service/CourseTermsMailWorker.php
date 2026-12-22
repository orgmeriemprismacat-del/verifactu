<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\{EnrollmentPaymentFlowLockRepository,LegacyCourseSnapshotRepository};

/** Reserve durably as REVIEW before handing off. Only an exact transport receipt closes the job. */
final class CourseTermsMailWorker
{
    public function __construct(private CourseTermsAuthority $authority, private \Closure $deliver) {}

    private static function run(PDO $db,string $sql,array $args): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) throw new \RuntimeException('Mail queue unavailable');
        return $stmt;
    }

    public function next(PDO $sif,PDO $web): string
    {
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_COURSE_TERMS_DEV')!=='1'
            || getenv('SIF_COURSE_TERMS_MAIL_DEV')!=='1' || $web===$sif || $web->inTransaction()
            || $sif->inTransaction() || !$web->getAttribute(PDO::ATTR_AUTOCOMMIT)) throw new \LogicException();
        $pick=self::run($web,"SELECT request_key,enrollment_id FROM intra_course_terms
            WHERE mail_state='PENDING' ORDER BY created_at,request_key LIMIT 1",[])->fetch(PDO::FETCH_ASSOC);
        if (!$pick) return 'EMPTY';
        $id=(int)$pick['enrollment_id'];
        $key=$pick['request_key'];
        $name='sif:uc014:course:'.$id;
        if ((int)self::run($sif,'SELECT GET_LOCK(?, 0)',[$name])->fetchColumn()!==1) return 'BUSY';
        try {
            if (!$sif->beginTransaction()) throw new \RuntimeException();
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$id);
            if (!$web->beginTransaction()) throw new \RuntimeException();
            CourseTermsStorage::check($web);
            $job=self::run($web,"SELECT * FROM intra_course_terms WHERE request_key=?
                AND enrollment_id=? AND mail_state='PENDING' FOR UPDATE",[$key,$id])->fetch(PDO::FETCH_ASSOC);
            if (!$job) return 'BUSY';
            $message=null;
            try {
                $rows=self::run($web,'SELECT ID,IDPAG,DNI,TIPUS_INSC,`INSC CURS` AS INSCRIT,A_PAGAR,PAGAMENT,
                    FRACCIONAT,CORREU,pag_observacions FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',
                    [$job['idpag']])->fetchAll(PDO::FETCH_ASSOC);
                if (count($rows)!==1 || (int)$rows[0]['ID']!==$id) throw new \DomainException();
                $row=$rows[0];
                $ctx=(new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web,(int)$job['idpag']);
                $cmd=json_decode($job['command_json'],true,8,JSON_THROW_ON_ERROR);
                $result=json_decode($job['result_json'],true,8,JSON_THROW_ON_ERROR);
                if (!is_array($cmd) || !is_array($result) || ($cmd['send']??false)!==true
                    || !is_bool($cmd['reminder']??null) || ($result['request']??null)!==$key
                    || ($result['queued']??null)!==true || !is_string($job['mail_digest']??null)
                    || !is_int($cmd['old_paid']??null) || !is_int($result['price']??null)
                    || !is_string($result['identity']??null)) throw new \DomainException();
                $proof=$this->authority->verifyLocked($sif,$web,$job['actor'],$ctx,$row,$cmd);
                $price=TransitionalCourseTerms::cents((string)$row['A_PAGAR']);
                $paid=TransitionalCourseTerms::cents((string)$row['PAGAMENT']);
                if (($proof['approved']??false)!==true || $proof['confirmed_cents']!==$paid
                    || $price!==$result['price'] || $paid!==$cmd['old_paid'] || $result['partial']!==true
                    || $result['identity']!==hash('sha256',json_encode([$row['DNI'],$ctx['course']['NOM_CURS'],
                        (string)$ctx['inscription']['ANY'],(string)$ctx['inscription']['MES'],(string)$ctx['inscription']['CURS']],JSON_THROW_ON_ERROR))
                    || $proof['recipient']!==$row['CORREU'] || $proof['agreement']!==$row['pag_observacions']) {
                    throw new \DomainException();
                }
                $message=CourseTermsReminder::message($job,$ctx['course']['NOM_CURS'],$proof['recipient'],
                    $proof['agreement'],$price-$paid,(string)$row['FRACCIONAT']==='1');
                if (($result['message_hash']??null)!==hash('sha256',$message['text'])) {
                    // Preserve already approved, immutable text from pre-audit jobs.
                    $message=CourseTermsReminder::message($job,$ctx['course']['NOM_CURS'],$proof['recipient'],
                        $proof['agreement'],$price-$paid,(string)$row['FRACCIONAT']==='1',true);
                    if (($result['message_hash']??null)!==hash('sha256',$message['text'])) throw new \DomainException();
                }
            } catch (\Prisma\Sif\Exception\SifException $e) {
                // A stale or inaccessible record must not block unrelated jobs.
                if (!in_array($e->getCode(),[403,404,409,422],true)) throw $e;
                $message=null;
            } catch (\DomainException|\InvalidArgumentException|\JsonException $e) {
                $message=null;
            }
            if (self::run($web,"UPDATE intra_course_terms SET mail_state='REVIEW'
                WHERE request_key=? AND mail_state='PENDING'",[$key])->rowCount()!==1
                || !$sif->inTransaction() || !$web->commit()) throw new \RuntimeException();
            if (!$message) return 'REVIEW';
            // No requeue on timeout, crash or ambiguous acceptance. Reconcile by mail_digest.
            try { $receipt=($this->deliver)($message); }
            catch (\Throwable) { return 'REVIEW'; }
            if (!is_string($receipt) || !hash_equals($message['key'],$receipt)) return 'REVIEW';
            return self::run($web,"UPDATE intra_course_terms SET mail_state='SENT'
                WHERE request_key=? AND mail_digest=? AND mail_state='REVIEW'",[$key,$receipt])->rowCount()===1
                ? 'SENT' : 'REVIEW';
        } finally {
            try { if ($web->inTransaction()) $web->rollBack(); }
            finally {
                try { if ($sif->inTransaction()) $sif->rollBack(); }
                finally { self::run($sif,'SELECT RELEASE_LOCK(?)',[$name]); }
            }
        }
    }
}

