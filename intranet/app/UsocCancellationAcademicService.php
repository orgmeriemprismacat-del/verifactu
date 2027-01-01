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
    public function complete(string $actor,array $roles,string $requestId,string $reason): array
    {
        $requestId=UsocInput::requestId($requestId);
        if ($actor==='' || trim($reason)==='' || strlen($reason)>1000 || preg_match('/SIF[-_]USOC/i',$reason)) throw new RuntimeException('Invalid cancellation reason',422);
        $reply=$this->sif->cancellationExecutionStatus($actor,$roles,$requestId);
        $execution=$reply['execution'] ?? null;
        if (($reply['ok'] ?? false)!==true || !is_array($execution)
            || strtoupper((string)($execution['STATE'] ?? ''))!=='COMPLETED'
            || strtolower((string)($execution['OPERATION'] ?? ''))!=='cancellation'
            || ($execution['REQUEST_ID'] ?? null)!==$requestId || ($execution['ACTOR_ID'] ?? null)!==$actor) throw new RuntimeException('SIF cancellation must be completed first',409);
        $id=UsocInput::positiveInt($execution['ID_INSC'] ?? null,'Missing cancellation enrollment');
        $idpag=UsocInput::positiveInt($execution['IDPAG'] ?? null,'Missing cancellation IDPAG');
        $this->inspectWebSchema();
        $marker='[SIF_USOC_CANCELLATION_COMPLETE:'.hash('sha256',$requestId.'|'.$id.'|'.$idpag).']';
        $lock='uc013-academic-source:'.$id;
        $stmt=$this->web->prepare('SELECT GET_LOCK(?,5)');$stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn()!==1) throw new RuntimeException('Another academic operation is running',409);
        try {
            $source=$this->source($id,$idpag);
            if ($source['INSC CURS']==='X') {
                if (!str_contains((string)$source['OBSERVACIONS'],$marker) || $source['QUI_BAIXA']!==$actor || $source['MOTIU_BAIXA']!==$reason) throw new RuntimeException('Cancellation requires review of previous closure',409);
                return ['ok'=>true,'academic_completed'=>true,'request_id'=>$requestId,'idempotency_reused'=>true];
            }
            if (!in_array($source['INSC CURS'],['0','1','M'],true) || (int)$source['TIPUS_DESC']!==4 || (int)$source['VALID_DESC']!==1
                || $source['USOC_PAYMENT_MODEL']!=='ENTITY_FINANCING') throw new RuntimeException('Cancellation source changed',409);
            $pending='[SIF_USOC_CANCELLATION_PENDING:'.hash('sha256',$requestId).'|'.hash('sha256',$actor.'|'.$reason).'|'.$this->academicFingerprint($source).']';
            if (preg_match('/\[SIF_USOC_CANCELLATION_PENDING:[^\]]+\]/',(string)$source['OBSERVACIONS'],$stored) && $stored[0]!==$pending) throw new RuntimeException('Cancellation academic identity or reason differs from frozen request',409);
            $this->assertExclusiveAccess($source);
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
            if (in_array($source['INSC CURS'],['1','M'],true)) $this->moodle->withdraw((string)$source['ANY'].$source['CURS'].$source['MES'].$source['Grup'],trim((string)$source['usuari']));
            if ((string)$source['PERENNE']==='1') $this->moodle->withdraw((string)$source['CURS'],trim((string)$source['usuari']));
            $this->web->beginTransaction();
            if ($this->source($id,$idpag,true)!==$source) throw new RuntimeException('Source changed during Moodle cancellation',409);
            $stmt=$this->web->prepare("UPDATE inscripcions SET `INSC CURS`='X',PERENNE='X',DATA_BAIXA=UTC_TIMESTAMP(),QUI_BAIXA=?,MOTIU_BAIXA=?,OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),' ',?) WHERE ID=? AND IDPAG=?");
            $stmt->execute([$actor,$reason,$marker,$id,$idpag]);$this->web->commit();
            return ['ok'=>true,'academic_completed'=>true,'request_id'=>$requestId,'idempotency_reused'=>false];
        } catch (Throwable $error) {if($this->web->inTransaction())$this->web->rollBack();throw $error;}
        finally {$stmt=$this->web->prepare('SELECT RELEASE_LOCK(?)');$stmt->execute([$lock]);}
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
