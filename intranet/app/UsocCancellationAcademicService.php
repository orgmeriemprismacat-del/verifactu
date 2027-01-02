<?php
declare(strict_types=1);

/** Academic cancellation only, after the owned SIF decision has committed. */
final class UsocCancellationAcademicService
{
    public function __construct(private PDO $web,private UsocMoodleCourseWithdrawal $moodle,private object $sif) {}
    public function inspectSchema(): array
    {
        $this->inspectWebSchema();
        $this->moodle->inspectSchema();
        return ['web_schema'=>true,'web_transactions'=>true,'both_moodle_schemas'=>true];
    }
    private function inspectWebSchema(): void
    {
        $this->web->query('SELECT ID,IDPAG,DNI,`ANY`,MES,CURS,Grup,usuari,PERENNE,`INSC CURS`,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,OBSERVACIONS,DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA FROM inscripcions WHERE 1=0');
        $stmt=$this->web->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
        if ($stmt->fetchColumn()!=='InnoDB') throw new RuntimeException('Cancellation requires transactional WEB enrollment storage',503);
    }
    private static function target(string $actor,string $requestId,array $execution): array
    {
        if ($actor==='' || ($execution['STATE']??null)!=='COMPLETED' || ($execution['OPERATION']??null)!=='CANCELLATION'
            || ($execution['REQUEST_ID']??null)!==$requestId || ($execution['ACTOR_ID']??null)!==$actor)
            throw new RuntimeException('SIF cancellation must be completed first',409);
        $id=UsocInput::positiveInt($execution['ID_INSC'] ?? null,'Missing cancellation enrollment');
        $idpag=UsocInput::positiveInt($execution['IDPAG'] ?? null,'Missing cancellation IDPAG');
        $marker='[SIF_USOC_CANCELLATION_COMPLETE:'.hash('sha256',$requestId.'|'.$id.'|'.$idpag).']';
        return [$id,$idpag,$marker];
    }

    /** Only the matching WEB receipt proves academic completion. No Moodle calls on recovery reads. */
    public function status(string $actor,string $requestId,array $execution,?string $savedReason=null): array
    {
        [$id,$idpag,$marker]=self::target($actor,UsocInput::requestId($requestId),$execution);
        $this->inspectWebSchema();
        $row=$this->source($id,$idpag);
        $notes=(string)$row['OBSERVACIONS'];
        if ($row['INSC CURS']==='X') {
            return ['state'=>str_contains($notes,$marker) && $row['QUI_BAIXA']===$actor
                && trim((string)$row['MOTIU_BAIXA'])!=='' ? 'COMPLETE' : 'REVIEW'];
        }
        if (!self::eligible($row) || str_contains($notes,'[SIF_USOC_CANCELLATION_COMPLETE:')) return ['state'=>'REVIEW'];
        if (!str_contains($notes,'[SIF_USOC_CANCELLATION_PENDING:')) return ['state'=>'READY'];
        if (substr_count($notes,'[SIF_USOC_CANCELLATION_PENDING:')!==1 || preg_match_all('/\[SIF_USOC_CANCELLATION_PENDING:([a-f0-9]{64})\|([a-f0-9]{64})\|([a-f0-9]{64})\]/',$notes,$claims)!==1
            || $claims[1][0]!==hash('sha256',$requestId) || $claims[3][0]!==$this->academicFingerprint($row))
            return ['state'=>'REVIEW'];
        $status=['state'=>'PENDING'];
        if ($savedReason!==null && hash_equals($claims[2][0],hash('sha256',$actor.'|'.$savedReason))) $status['reason']=$savedReason;
        return $status;
    }

    private static function eligible(array $row): bool
    {
        return in_array($row['INSC CURS'],['0','1','M'],true) && (int)$row['TIPUS_DESC']===4
            && (int)$row['VALID_DESC']===1 && $row['USOC_PAYMENT_MODEL']==='ENTITY_FINANCING';
    }

    public function preflight(int $id,int $pay):void
    {
        $this->inspectSchema();
        $source=$this->source($id,$pay);
        if (!self::eligible($source) || str_contains((string)$source['OBSERVACIONS'],'[SIF_USOC_CANCELLATION_'))
            throw new RuntimeException('Cal recuperar o revisar la baixa anterior.',409);
        $this->assertExclusiveAccess($source);
    }

    public function complete(string $actor,array $roles,string $requestId,string $reason,?Closure $onClaim=null,?Closure $prepareNotices=null): array
    {
        $requestId=UsocInput::requestId($requestId);
        if ($actor==='' || trim($reason)==='' || strlen($reason)>1000 || preg_match('/SIF[-_]USOC/i',$reason)) throw new RuntimeException('Invalid cancellation reason',422);
        $reply=$this->sif->cancellationExecutionStatus($actor,$roles,$requestId);
        if (($reply['ok']??false)!==true || !is_array($reply['execution']??null)) throw new RuntimeException('SIF cancellation must be completed first',409);
        [$id,$idpag,$marker]=self::target($actor,$requestId,$reply['execution']);
        $this->inspectWebSchema();
        $lock='uc013-academic-source:'.$id;
        $stmt=$this->web->prepare('SELECT GET_LOCK(?,5)');$stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn()!==1) throw new RuntimeException('Another academic operation is running',409);
        try {
            $source=$this->source($id,$idpag);
            if ($source['INSC CURS']==='X') {
                if (!str_contains((string)$source['OBSERVACIONS'],$marker) || $source['QUI_BAIXA']!==$actor || $source['MOTIU_BAIXA']!==$reason) throw new RuntimeException('Cancellation requires review of previous closure',409);
                return ['ok'=>true,'academic_completed'=>true,'request_id'=>$requestId,'idempotency_reused'=>true];
            }
            if (!self::eligible($source) || str_contains((string)$source['OBSERVACIONS'],'[SIF_USOC_CANCELLATION_COMPLETE:'))
                throw new RuntimeException('Cancellation source changed',409);
            $pending='[SIF_USOC_CANCELLATION_PENDING:'.hash('sha256',$requestId).'|'.hash('sha256',$actor.'|'.$reason).'|'.$this->academicFingerprint($source).']';
            $notes=(string)$source['OBSERVACIONS'];
            if (str_contains($notes,'[SIF_USOC_CANCELLATION_PENDING:') &&
                (substr_count($notes,'[SIF_USOC_CANCELLATION_PENDING:')!==1 || !str_contains($notes,$pending)))
                throw new RuntimeException('Cancellation academic identity or reason differs from frozen request',409);
            // Legacy WEB can use latin1. Reject a lossy reason before freezing
            // the request or withdrawing either campus access.
            $this->assertStorableReason($reason);
            $this->assertExclusiveAccess($source);
            if ($prepareNotices!==null) $prepareNotices($this->web,$source);
            if (!str_contains((string)$source['OBSERVACIONS'],$pending)) {
                $this->web->beginTransaction();
                if ($this->source($id,$idpag,true)!==$source) throw new RuntimeException('Cancellation source changed before claim',409);
                $stmt=$this->web->prepare("UPDATE inscripcions SET OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),' ',?) WHERE ID=? AND IDPAG=?");$stmt->execute([$pending,$id,$idpag]);$this->web->commit();
                $claimed=$this->source($id,$idpag);
                if ($this->academicFingerprint($claimed)!==$this->academicFingerprint($source)
                    || !str_contains((string)$claimed['OBSERVACIONS'],$pending))
                    throw new RuntimeException('Cancellation claim changed before Moodle withdrawal',409);
                $source=$claimed;
                $this->assertExclusiveAccess($source);
            }
            if ($onClaim!==null) $onClaim($id,$idpag);
            if (in_array($source['INSC CURS'],['1','M'],true)) $this->moodle->withdraw((string)$source['ANY'].$source['CURS'].$source['MES'].$source['Grup'],trim((string)$source['usuari']));
            if ((string)$source['PERENNE']==='1') $this->moodle->withdraw((string)$source['CURS'],trim((string)$source['usuari']));
            $this->web->beginTransaction();
            if ($this->source($id,$idpag,true)!==$source) throw new RuntimeException('Source changed during Moodle cancellation',409);
            $stmt=$this->web->prepare("UPDATE inscripcions SET `INSC CURS`='X',PERENNE='X',DATA_BAIXA=UTC_TIMESTAMP(),QUI_BAIXA=?,MOTIU_BAIXA=?,OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),' ',?) WHERE ID=? AND IDPAG=?");
            $stmt->execute([$actor,$reason,$marker,$id,$idpag]);
            $closed=$this->source($id,$idpag,true);
            if ($closed['INSC CURS']!=='X' || $closed['PERENNE']!=='X' || $closed['QUI_BAIXA']!==$actor
                || $closed['MOTIU_BAIXA']!==$reason || !str_contains((string)$closed['OBSERVACIONS'],$marker))
                throw new RuntimeException('Cancellation closure could not be verified',409);
            $this->web->commit();
            return ['ok'=>true,'academic_completed'=>true,'request_id'=>$requestId,'idempotency_reused'=>false];
        } catch (Throwable $error) {if($this->web->inTransaction())$this->web->rollBack();throw $error;}
        finally {$stmt=$this->web->prepare('SELECT RELEASE_LOCK(?)');$stmt->execute([$lock]);}
    }
    private function assertStorableReason(string $reason): void
    {
        $column=$this->web->query("SELECT CHARACTER_SET_NAME, CHARACTER_MAXIMUM_LENGTH
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
            AND COLUMN_NAME='MOTIU_BAIXA'")->fetch(PDO::FETCH_ASSOC);
        $charset=$column['CHARACTER_SET_NAME']??null;
        if (!in_array($charset,['latin1','utf8','utf8mb3','utf8mb4'],true))
            throw new RuntimeException('Cannot verify academic reason storage',503);
        $check=$this->web->prepare("SELECT CONVERT(CONVERT(? USING ".$charset.") USING utf8mb4), CHAR_LENGTH(?)");
        $check->execute([$reason,$reason]);
        [$stored,$length]=$check->fetch(PDO::FETCH_NUM);
        if ($stored!==$reason || $length>(int)$column['CHARACTER_MAXIMUM_LENGTH'])
            throw new RuntimeException('El motiu no es pot desar íntegrament a WEB. Revisa la llargada i els caràcters.',422);
    }

    private function assertExclusiveAccess(array $source): void
    {
        $course=in_array($source['INSC CURS'],['1','M'],true);
        $open=(string)$source['PERENNE']==='1';
        if (!$course && !$open) return;
        $username=trim((string)$source['usuari']);
        if ($username==='' || trim((string)$source['CURS'])==='')
            throw new RuntimeException('Missing Moodle cancellation identity',409);
        // Check both rights before removing either one. The open classroom
        // is shared across editions, the ordinary course is edition-specific.
        $stmt=$this->web->prepare("SELECT ID FROM inscripcions WHERE ID<>? AND usuari=? AND CURS=?
            AND ((?=1 AND PERENNE='1') OR (?=1 AND `INSC CURS` IN ('1','M')
                AND `ANY`=? AND MES=? AND Grup=?)) LIMIT 1");
        $stmt->execute([$source['ID'],$username,$source['CURS'],(int)$open,(int)$course,$source['ANY'],$source['MES'],$source['Grup']]);
        if ($stmt->fetchColumn()!==false) throw new RuntimeException('Shared Moodle access requires review',409);
    }

    private function academicFingerprint(array $source): string
    {
        // Freeze only the academic target and its eligibility. Observations
        // receive our durable marker; closure fields deliberately change later.
        $identity=[];
        foreach (['ID','IDPAG','DNI','ANY','MES','CURS','Grup','usuari','PERENNE','INSC CURS','TIPUS_DESC','VALID_DESC','USOC_PAYMENT_MODEL'] as $field) {
            $identity[$field]=(string)($source[$field] ?? '');
        }
        return hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR));
    }

    private function source(int $id,int $idpag,bool $lock=false): array
    {
        $stmt=$this->web->prepare('SELECT ID,IDPAG,DNI,`ANY`,MES,CURS,Grup,usuari,PERENNE,`INSC CURS`,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,OBSERVACIONS,QUI_BAIXA,MOTIU_BAIXA FROM inscripcions WHERE ID=? AND IDPAG=?'.($lock?' FOR UPDATE':''));
        $stmt->execute([$id,$idpag]);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)throw new RuntimeException('Cancellation source absent or ambiguous',409);
        return $rows[0];
    }
}
