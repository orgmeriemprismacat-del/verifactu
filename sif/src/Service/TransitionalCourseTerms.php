<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

/**
 * Internal DEV command, never accept proof or actor from HTTP.
 * The caller must enforce WRITE and construct a trusted #1986/#2178 gate.
 * One MySQL transaction commits WEB terms and the INTRA journal. SIF only holds coordination locks.
 */
final class TransitionalCourseTerms
{
    public function __construct(private LegacyCourseSnapshotRepository $courses,
        private EnrollmentPaymentFlowLockRepository $locks, private CourseTermsAuthority $authority,
        private CourseTermsTicket $tickets) {}

    public static function cents(string $value): int
    {
        if (!preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/D', $value, $m)) {
            throw new \InvalidArgumentException('Invalid amount');
        }
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    public static function plan(array $row, array $cmd, int $confirmed, int $tariff): array
    {
        $keys = ['old_price','old_paid','old_partial','price','partial','reason','above_accepted','send','reminder'];
        if (count($cmd)!==count($keys) || array_diff($keys,array_keys($cmd))
            || !is_string($cmd['price']) || !is_string($cmd['reason'])
            || !is_bool($cmd['partial']) || !is_bool($cmd['send']) || !is_bool($cmd['reminder'])
            || !is_bool($cmd['above_accepted']) || $confirmed<0 || $tariff<0) {
            throw new \InvalidArgumentException('Invalid course terms');
        }
        $old = self::cents((string)$row['A_PAGAR']);
        $paid = self::cents((string)$row['PAGAMENT']);
        $partial = (string)$row['FRACCIONAT'];
        if ($row['TIPUS_INSC']!=='I' || (string)$row['INSCRIT']!=='1' || !in_array($partial,['0','1'],true)
            || $old!==$cmd['old_price'] || $paid!==$cmd['old_paid'] || $confirmed!==$paid
            || ($partial==='1')!==$cmd['old_partial']) throw new \DomainException('REVIEW');
        $price = self::cents($cmd['price']);
        $reason = trim($cmd['reason']);
        $changed = $price!==$old || $cmd['partial']!==$cmd['old_partial'];
        if (($changed && $reason==='') || strlen($reason)>2000 || preg_match('/[[:cntrl:]]/', $reason)
            || (!$changed && !$cmd['send']) || ($cmd['reminder'] && !$cmd['send'])) {
            throw new \InvalidArgumentException('Invalid reason or action');
        }
        if ($price!==$old && $price>$tariff && !$cmd['above_accepted']) throw new \DomainException('ABOVE_TARIFF');
        if ($price<$paid || ($price===$paid && ($cmd['partial'] || $cmd['partial']!==$cmd['old_partial']))) {
            throw new \DomainException('REVIEW');
        }
        if ($cmd['send'] && (!$cmd['partial'] || $price<=$paid)) throw new \DomainException('No installment due');
        return ['price'=>$price,'partial'=>$cmd['partial'],'pending'=>$price-$paid,'changed'=>$changed];
    }

    private static function query(PDO $db, string $sql, array $args): \PDOStatement
    {
        CourseTermsStorage::assertStatement($sql);
        $stmt=$db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) throw new \RuntimeException('Terms query failed');
        return $stmt;
    }

    public function apply(PDO $sif, PDO $web, string $actor, int $id, string $dni, array $cmd, ?string $ticket): array
    {
        $preview=$ticket===null;
        if ($preview) {
            $key=bin2hex(random_bytes(16));
            $idpag=0;
        } else {
            [$key,$idpag]=CourseTermsTicket::parse($ticket);
        }
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_COURSE_TERMS_DEV')!=='1'
            || $sif===$web || $sif->inTransaction() || $web->inTransaction()
            || trim($actor)==='' || trim($dni)==='' || $id<1  || !preg_match('/^[a-f0-9]{32}$/D',$key)) {
            throw new \LogicException('Course terms disabled or invalid context');
        }
        if (!$preview) {
            return Cur010ProjectionScope::run($sif,$web,[$id],
                fn(callable $editionCheckpoint):array=>$this->applyOwned($sif,$web,$actor,$id,$dni,$cmd,$ticket,$key,$idpag,$preview,$editionCheckpoint),false);
        }
        return $this->applyOwned($sif,$web,$actor,$id,$dni,$cmd,$ticket,$key,$idpag,$preview,static function():void {});
    }

    private function applyOwned(PDO $sif,PDO $web,string $actor,int $id,string $dni,array $cmd,?string $ticket,string $key,int $idpag,bool $preview,callable $editionCheckpoint):array
    {
        ksort($cmd);

        $name='sif:uc014:course:'.$id;
        if ((int)self::query($sif,'SELECT GET_LOCK(?, 8)',[$name])->fetchColumn()!==1) throw new \RuntimeException('Busy');
        try {
            if (!$sif->beginTransaction()) throw new \RuntimeException('SIF unavailable');
            if (SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()) {
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif, [$id]);
            } else {
                $this->locks->lockInscription($sif, $id);
            }
            if (!$web->beginTransaction()) throw new \RuntimeException('WEB unavailable');
            CourseTermsStorage::check($web);
            if ($preview) {
                $idpag=(int)self::query($web,'SELECT IDPAG FROM inscripcions WHERE ID=? AND DNI=? FOR UPDATE',[$id,$dni])->fetchColumn();
                if ($idpag<1) throw new \DomainException('REVIEW');
            }
            $digest=hash('sha256',json_encode([$actor,$id,$idpag,$dni,$cmd,$ticket],JSON_THROW_ON_ERROR));
            $prior=self::query($web,'SELECT digest, result_json, mail_state FROM intra_dev.intra_course_terms WHERE request_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
            if ($prior) {
                if ($preview || !hash_equals($prior['digest'],$digest)) throw new \DomainException('Key conflict');
                $result=json_decode($prior['result_json'],true,8,JSON_THROW_ON_ERROR);
                unset($result['identity'],$result['message_hash']);
                $result['mail_state']=$prior['mail_state'];
                return $result;
            }
            $rows=self::query($web,'SELECT ID,IDPAG,DNI,TIPUS_INSC,`INSC CURS` AS INSCRIT,A_PAGAR,PAGAMENT,FRACCIONAT,
                CORREU,pag_observacions FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$idpag])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || (int)$rows[0]['ID']!==$id || $rows[0]['DNI']!==$dni) throw new \DomainException('REVIEW');
            $row=$rows[0];
            $ctx=$this->courses->loadCourseContextByIdpag($web,$idpag);
            if ((int)$ctx['inscription']['ID']!==$id) throw new \DomainException('REVIEW');
            $proof=$this->authority->verifyLocked($sif,$web,$actor,$ctx,$row,$cmd);
            if (($proof['approved']??false)!==true) throw new \DomainException('REVIEW');
            $plan=self::plan($row,$cmd,$proof['confirmed_cents'],$proof['tariff_cents']);
            $mail=null;
            $message=null;
            if ($cmd['send']) {
                if (!filter_var($row['CORREU'],FILTER_VALIDATE_EMAIL) || $row['CORREU']!==($proof['recipient']??null)
                    || trim((string)$row['pag_observacions'])==='' || ($proof['agreement']??null)!==$row['pag_observacions']) {
                    throw new \DomainException('Unverified recipient or agreement');
                }
                $mail=CourseTermsReminder::digest($id,$proof['recipient'],$proof['agreement'],$plan['pending'],$cmd['reminder']);
            }
            if ($mail!==null) {
                if (self::query($web,'SELECT request_key FROM intra_dev.intra_course_terms WHERE mail_digest=? FOR UPDATE',
                    [$mail])->fetchColumn()!==false) throw new \DomainException('Duplicate reminder');
                $message=CourseTermsReminder::message(['enrollment_id'=>$id,'mail_state'=>'PENDING',
                    'command_json'=>json_encode($cmd,JSON_THROW_ON_ERROR),'mail_digest'=>$mail],
                    $ctx['course']['NOM_CURS'],$proof['recipient'],$proof['agreement'],$plan['pending'],$plan['partial']);
            }
            $snapshot=[$actor,$id,$dni,$cmd,$row,$ctx,$proof['tariff_cents'],$plan,$message];
            if ($preview) {
                return ['ticket'=>$this->tickets->issue($key,$idpag,$snapshot,time()),
                    'price'=>$plan['price'],'pending'=>$plan['pending'],'partial'=>$plan['partial'],
                    'tariff'=>$proof['tariff_cents'],'recipient'=>$mail===null?null:$proof['recipient'],
                    'message'=>$message['text']??null];
            }
            $this->tickets->verify($ticket,$snapshot,time());
            $editionCheckpoint();
            if ($plan['changed']) {
                $amount=sprintf('%d.%02d',intdiv($plan['price'],100),$plan['price']%100);
                if (self::query($web,'UPDATE inscripcions SET A_PAGAR=?,FRACCIONAT=? WHERE ID=? AND IDPAG=? AND DNI=?',
                    [$amount,(int)$plan['partial'],$id,$idpag,$dni])->rowCount()!==1) throw new \DomainException('Conflict');
                $after=self::query($web,'SELECT A_PAGAR,FRACCIONAT FROM inscripcions WHERE ID=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
                if (!$after || self::cents((string)$after['A_PAGAR'])!==$plan['price']
                    || (string)$after['FRACCIONAT']!==(string)(int)$plan['partial']) throw new \DomainException('Projection mismatch');
            }
            $result=['request'=>$key,'price'=>$plan['price'],'partial'=>$plan['partial'],'queued'=>$mail!==null,
                'mail_state'=>$mail===null?'NONE':'PENDING'];
            self::query($web,'INSERT INTO intra_dev.intra_course_terms
                (request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state)
                VALUES (?,?,?,?,?,?,?,?,?)',[$key,$digest,$actor,$id,$idpag,json_encode($cmd,JSON_THROW_ON_ERROR),
                json_encode($result+['message_hash'=>$message===null?null:hash('sha256',$message['text']),'identity'=>hash('sha256',json_encode([$row['DNI'],$ctx['course']['NOM_CURS'],
                    (string)$ctx['inscription']['ANY'],(string)$ctx['inscription']['MES'],(string)$ctx['inscription']['CURS']],JSON_THROW_ON_ERROR))],JSON_THROW_ON_ERROR),$mail,$mail===null?'NONE':'PENDING']);
            $editionCheckpoint();
            if (!$sif->inTransaction() || !$web->commit()) throw new \RuntimeException('Outcome uncertain');
            $editionCheckpoint();
            return $result;
        } finally {
            try {
                if ($web->inTransaction()) $web->rollBack();
            } finally {
                try { if ($sif->inTransaction()) $sif->rollBack(); }
                finally { self::query($sif,'SELECT RELEASE_LOCK(?)',[$name]); }
            }
        }
    }
}

