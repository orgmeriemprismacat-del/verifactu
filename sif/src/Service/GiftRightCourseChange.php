<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\GiftRightTransferJournal as Journal;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Service\CourseReceiptOwnershipJournal as Identity;
use Prisma\Sif\Service\RefundRegistrationSql as Sql;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Digest;

/** Native academic producer for a consumed REGAL, never a financial transfer.
 * The reservation is durable before publishing an atomic WEB change; the
 * right's original PREPARE/CAS/ACK owner subsequently completes the request. */
final class GiftRightCourseChange
{
    const RESOURCE='GIFT_ACADEMIC_CHANGE';
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: gift academic change not accredited');}
    public static function command(array $cmd):array
    {
        $action=$cmd['action']??null;$confirm=$action==='confirm_gift_course_change';
        $s=PendingRefundRuntimeOwner::directSelection($cmd['selected']??null);
        $t=$cmd['edition']??null;
        self::need(in_array($action,['draft_gift_course_change','preview_gift_course_change','confirm_gift_course_change','recover_gift_course_change'],true)
            &&count($cmd)===($confirm?5:4)+(array_key_exists('academic_plan',$cmd)?1:0)
            &&(!array_key_exists('academic_plan',$cmd)||is_array($cmd['academic_plan'])&&array_is_list($cmd['academic_plan'])&&$action!=='recover_gift_course_change')&&Identity::uuid($cmd['request_id']??null)
            &&is_array($t)&&array_is_list($t)&&count($t)===3
            &&is_string($t[0])&&preg_match('/^20[0-9]{2}$/D',$t[0])
            &&is_string($t[1])&&preg_match('/^(0[1-9]|1[0-2])$/D',$t[1])
            &&is_string($t[2])&&preg_match('/^[A-Z0-9]{1,24}$/D',$t[2])
            &&(!$confirm||Identity::sha($cmd['review_token']??null)));
        $out=[$action,$cmd['request_id'],$s['id'],$s['dni'],$t,$cmd['review_token']??null];
        if(array_key_exists('academic_plan',$cmd))$out[]=$cmd['academic_plan'];
        return $out;
    }
    private static function one(PDO $db,string $sql,array $args):array
    {
        $r=Sql::rows($db,$sql,$args);self::need(count($r)===1);return $r[0];
    }
    public static function source(PDO $web,int $id,string $dni,bool $lock=false):array
    {
        $tail=$lock?' FOR UPDATE':'';
        $r=self::one($web,'SELECT ID,IDPAG,`ANY`,MES,CURS,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,
            A_PAGAR,PAGAMENT,FRACCIO,FRACCIONAT,FACTURA_RELACIONADA,pag_observacions,OBSERVACIONS,
            TIPUS_INSC,DATA_INSC,DATA_BAIXA,PERENNE,GENERAT,CERTIFICAT,ENTITAT,USOC_PAYMENT_MODEL,Grup,usuari,`INSC CURS` AS state
            FROM inscripcions WHERE ID=? LIMIT 2'.$tail,[$id]);
        self::need((int)$r['ID']===$id&&(int)$r['IDPAG']>0&&$r['DNI']===$dni
            &&in_array($r['TIPUS_INSC'],['I','R'],true)&&in_array($r['state'],['0','1','M','C'],true)
            &&DecimalAmount::cents($r['A_PAGAR'])===0&&DecimalAmount::cents($r['PAGAMENT'])===0
            &&DecimalAmount::cents($r['FRACCIO'])===0&&in_array((string)$r['FRACCIONAT'],['','0'],true)
            &&in_array((string)$r['GENERAT'],['','0'],true)&&in_array(trim((string)$r['CERTIFICAT']),['','0'],true)
            &&trim((string)$r['ENTITAT'])===''&&trim((string)$r['USOC_PAYMENT_MODEL'])==='');
        $ids=Sql::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2'.$tail,[$r['IDPAG']]);
        self::need(count($ids)===1&&(int)$ids[0]['ID']===$id);
        return $r;
    }
    /** The journal is immutable; only an exact right ACK releases the pending stage. */
    public static function stages(PDO $sif,int $gift,bool $lock=false):array
    {
        $rows=Sql::rows($sif,'SELECT REQUEST_ID,CORRELATION_ID,RESOURCE_ID,ACTION,RESULT,ACTOR_ID,SOURCE_ENVIRONMENT,SOURCE_CHANNEL,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? ORDER BY ID LIMIT 101'.($lock?' FOR UPDATE':''),
            [self::RESOURCE,(string)$gift]);
        self::need(count($rows)<=100);$out=[];
        foreach($rows as $r){
            $s=json_decode($r['CHANGESET_JSON'],true,12,JSON_THROW_ON_ERROR);
            self::need(is_array($s)&&((count($s)===13&&($s['schema']??null)==='GIFT_ACADEMIC_CHANGE_V1')
                ||(count($s)===14&&($s['schema']??null)==='GIFT_ACADEMIC_CHANGE_V2'&&GiftRightAcademicRecovery::validAcademic($s['academic']??null)))
                &&($s['gift']??null)===$gift&&Identity::uuid($s['request']??null)
                &&($s['request']??null)===$r['REQUEST_ID']&&$r['CORRELATION_ID']===$r['REQUEST_ID']
                &&$r['RESOURCE_ID']===(string)$gift&&$r['SOURCE_ENVIRONMENT']==='DEV'&&$r['SOURCE_CHANNEL']==='INTRANET'&&!isset($out[$s['request']])
                &&$r['ACTION']==='STAGE_GIFT_ACADEMIC_CHANGE'&&$r['RESULT']==='PREPARED'
                &&$r['ACTOR_ID']===($s['actor']??null)&&Identity::actor($s['actor'])
                &&Identity::sha($s['scope_hash']??null)&&Identity::sha($s['approval_hash']??null)
                &&Identity::sha($s['source_hash']??null)&&Identity::uuid($s['entitlement']??null)
                &&is_int($s['origin']??null)&&$s['origin']>0&&is_int($s['idpag']??null)&&$s['idpag']>0
                &&is_int($s['old_idpag']??null)&&$s['old_idpag']>0&&$s['idpag']!==$s['old_idpag']
                &&is_array($s['edition']??null)&&count($s['edition'])===3&&array_is_list($s['edition'])
                &&array_key_exists('previous_ack',$s)&&($s['previous_ack']===null||Identity::uuid($s['previous_ack']))
                &&$r['AFTER_HASH']===Digest::digest($s));
            $out[$s['request']]=$s;
        }
        return $out;
    }
    public static function byRequest(PDO $sif,string $request,bool $lock=false):?array
    {
        $r=Sql::rows($sif,'SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND REQUEST_ID=? LIMIT 2'.($lock?' FOR UPDATE':''),[self::RESOURCE,$request]);
        self::need(count($r)<=1);
        return $r===[]?null:(self::stages($sif,(int)$r[0]['RESOURCE_ID'],$lock)[$request]??throw new \DomainException('Gift stage missing'));
    }
    public static function pending(PDO $sif,int $gift,array $journal,bool $lock=false):?array
    {
        $pending=null;
        foreach(self::stages($sif,$gift,$lock) as $request=>$stage){
            $ack=$journal['requests'][$request]['ack']??null;
            if($ack===null){self::need($pending===null);$pending=$stage;}
            else{
                $pair=$journal['requests'][$request]['prepare']['scope'];
                self::need($pair['origin']===$stage['origin']&&$pair['gift']===$stage['gift']&&$pair['actor']===$stage['actor']
                    &&$pair['entitlement']===$stage['entitlement']&&$pair['approval_hash']===$stage['approval_hash']
                    &&$pair['previous_ack']===$stage['previous_ack']);
            }
        }
        return $pending;
    }
    public static function inspect(PDO $sif,PDO $web,array $source,array $edition,string $request,string $actor,?array $plan=null):array
    {
        $id=(int)$source['ID'];
        $proof=GiftRightTransfer::accreditedRight($sif,$web,[$id=>$source],$id);
        $journal=Journal::read($sif,$proof['giftId'],$proof['original'],$proof['e']['UUID_ENTITLEMENT'],true);
        self::need($proof['used']===$id&&$journal['current']===$id&&$journal['pending']===null);
        $stage=self::pending($sif,$proof['giftId'],$journal,true);
        self::need($stage===null||($stage['request']===$request&&$stage['actor']===$actor&&$stage['edition']===$edition&&$stage['origin']===$id));
        $v2=$stage!==null?($stage['schema']==='GIFT_ACADEMIC_CHANGE_V2'):$plan!==null;
        $actual=$source;
        if($v2){
            GiftRightAcademicRecovery::engines($web);
            if($stage!==null){
                $source=GiftRightAcademicRecovery::original($actual,$stage);
                if($actual['state']==='C')GiftRightAcademicRecovery::closeVerified($web,$stage,$actual);
                $plan=$stage['academic']['plan'];
            }
            $academic=GiftRightAcademicRecovery::academic($source,$plan??[]);
            GiftRightAcademicRecovery::assertMoodleJournalSchema($web,$academic);
        }else self::assertAtomicTables($web);
        $existing=Sql::rows($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? LIMIT 2 FOR UPDATE',[$id]);
        self::need(count($existing)<=1);
        if($existing!==[]){self::need($v2&&$stage!==null&&GiftRightAcademicRecovery::job($web,$stage)!==null);}
        self::need(Sql::rows($web,"SELECT source_id FROM intra_course_change_2007 WHERE target_id=? AND phase<>'COMPLETE' LIMIT 1 FOR UPDATE",[$id])===[]);
        $scope=['schema'=>$v2?'GIFT_ACADEMIC_CHANGE_V2':'GIFT_ACADEMIC_CHANGE_V1','request'=>$request,'actor'=>$actor,'gift'=>$proof['giftId'],
            'entitlement'=>$proof['e']['UUID_ENTITLEMENT'],'origin'=>$id,'old_idpag'=>(int)$source['IDPAG'],'edition'=>$edition,
            'source_hash'=>Digest::digest($v2?$source:array_diff_key($source,array_flip(['Grup','usuari']))),'previous_ack'=>$journal['last_ack']];
        self::need($source['DATA_BAIXA']===null&&($v2||($source['state']==='0'&&(string)$source['PERENNE']==='0'&&$existing===[])));
        if($v2){$scope['academic']=$academic;GiftRightAcademicRecovery::assertNoShared($web,$source,$academic);}
        self::need($edition!==[(string)$source['ANY'],(string)$source['MES'],(string)$source['CURS']]);
        $target=self::one($web,'SELECT ESTAT,HORES,DATAI,DATAF FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',$edition);
        self::need((string)$target['ESTAT']==='1'&&(int)$target['HORES']>0
            &&is_string($target['DATAI'])&&is_string($target['DATAF'])&&$target['DATAI']<=$target['DATAF']
            &&substr($target['DATAF'],0,10)>=substr(Identity::clock($sif),0,10));
        $proof['resolver']->assertTransferEdition($web,array_combine(['ANY','MES','CURS'],$edition),$proof['gift'],$proof['e']);
        $reserved=$v2&&$stage!==null?GiftRightAcademicRecovery::reserved($web,$stage,$actual):null;
        $duplicates=Sql::rows($web,'SELECT ID FROM inscripcions WHERE DNI=? AND `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',[$source['DNI'],...$edition]);
        self::need($reserved===null?$duplicates===[]:count($duplicates)===1&&(int)$duplicates[0]['ID']===$reserved);
        $active=Sql::rows($web,"SELECT ID FROM inscripcions WHERE HEX(pag_observacions)=HEX(?) AND `INSC CURS` IN ('0','1','M','R') LIMIT 2 FOR UPDATE",[$proof['code']]);
        $expected=$actual['state']==='C'?$reserved:$id;
        self::need($expected===null?$active===[]:count($active)===1&&(int)$active[0]['ID']===$expected);
        self::need(Sql::rows($sif,'SELECT UUID_EVENT FROM course_change_event WHERE SOURCE_ENROLLMENT_ID=? LIMIT 1 FOR UPDATE',[$id])===[]);
        $scope['scope_hash']=Digest::digest($scope+['target'=>$target,'movement'=>$proof['movement']['UUID_MOVEMENT'],
            'principal'=>$proof['p']['UUID_PAYMENT'],'identity'=>$proof['identityHash']]);
        if($stage!==null)self::need($stage['scope_hash']===$scope['scope_hash']);
        return ['scope'=>$scope,'stage'=>$stage];
    }
    public static function reserve(PDO $db):int
    {
        self::need(!$db->inTransaction());
        $lock='prisma_inscripcions_idpag_allocator';
        self::need((string)Sql::execute($db,'SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()==='1');
        try{
            self::need(Sql::execute($db,'UPDATE idpag_sequence SET LAST_IDPAG=LAST_INSERT_ID(LAST_IDPAG+1) WHERE ID=1',[])->rowCount()===1);
            $n=(int)Sql::execute($db,'SELECT LAST_INSERT_ID()',[])->fetchColumn();
            self::need($n>0&&$n<=2147483647);return $n;
        }finally{self::need((string)Sql::execute($db,'SELECT RELEASE_LOCK(?)',[$lock])->fetchColumn()==='1');}
    }
    public static function prepare(PDO $sif,array $scope,int $idpag,string $approvalHash):array
    {
        self::need($sif->inTransaction()&&$idpag!==$scope['old_idpag']);
        $s=$scope+['idpag'=>$idpag,'approval_hash'=>$approvalHash];
        (new SifAuditEventRepository())->append($sif,['request_id'=>$s['request'],'correlation_id'=>$s['request'],
            'action'=>'STAGE_GIFT_ACADEMIC_CHANGE','result'=>'PREPARED','resource_type'=>self::RESOURCE,'resource_id'=>(string)$s['gift'],
            'source_environment'=>'DEV','source_channel'=>'intranet','actor_type'=>'USER','actor_id'=>$s['actor'],'actor_role'=>'FAC044_WRITE',
            'reason_code'=>'GIFT_ACADEMIC_RIGHT_ONLY','after_hash'=>Digest::digest($s),'changeset'=>$s]);
        return $s;
    }
    /** Atomic WEB publication. MyISAM enrollment/journal is deliberately not
     * used for a multi-row atomic operation; the separate regal CAS supports it. */
    public static function assertAtomicTables(PDO $web):void
    {
        $tables=Sql::rows($web,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('inscripcions','intra_course_change_2007')",[]);
        self::need(count($tables)===2);
        foreach($tables as $t)self::need(strtoupper($t['ENGINE'])==='INNODB');
    }
    public static function publish(PDO $web,array $s):int
    {
        self::need($web->inTransaction());self::assertAtomicTables($web);
        self::need(Sql::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$s['idpag']])===[]);
        return self::publishRows($web,$s);
    }
    private static function publishRows(PDO $web,array $s):int
    {
        self::need($web->inTransaction());
        $n=Sql::execute($web,"INSERT INTO inscripcions
            (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ADRECA,Codi_Postal,Poblacio,PERFIL,
             Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
             `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,
             usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC,PERENNE,GENERAT)
            SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ADRECA,Codi_Postal,Poblacio,PERFIL,
             Titulacio,TELEFON,0,0,0,NULL,FACTURA_RELACIONADA,
             '0',TIPUS_INSC,CONCAT_WS(' ',OBSERVACIONS,'Canvi de curs REGAL'),COMENTARIS,pag_observacions,0,
             usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC,'0',0
            FROM inscripcions WHERE ID=? AND IDPAG=? AND `INSC CURS`='0' AND PERENNE='0' AND PAGAMENT=0 AND A_PAGAR=0",
            [...$s['edition'],$s['idpag'],$s['origin'],$s['old_idpag']]);
        self::need($n->rowCount()===1);$dest=(int)$web->lastInsertId();self::need($dest>0&&$dest!==$s['origin']);
        self::need(Sql::execute($web,"UPDATE inscripcions SET `INSC CURS`='C',PERENNE='X',DATA_BAIXA=NOW(),
            QUI_BAIXA=?,MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,'Canvi de curs REGAL')
            WHERE ID=? AND IDPAG=? AND `INSC CURS`='0' AND PERENNE='0' AND PAGAMENT=0 AND A_PAGAR=0",
            [$s['actor'],$s['origin'],$s['old_idpag']])->rowCount()===1);
        self::need(Sql::execute($web,"INSERT INTO intra_course_change_2007
            (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan,target_id)
            VALUES (?,?,?,?,?,?,'COMPLETE','[]',?)",[$s['origin'],Digest::digest($s),$s['source_hash'],$s['actor'],$s['old_idpag'],$s['idpag'],$dest])->rowCount()===1);
        return $dest;
    }
    public static function destination(PDO $web,array $s,string $dni):int
    {
        if($s['schema']==='GIFT_ACADEMIC_CHANGE_V2')return GiftRightAcademicRecovery::completed($web,$s,$dni);
        $j=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? LIMIT 2 FOR UPDATE',[$s['origin']]);
        $dest=(int)$j['target_id'];
        self::need($dest>0&&$j['phase']==='COMPLETE'&&$j['request_hash']===Digest::digest($s)
            &&$j['snapshot_hash']===$s['source_hash']&&$j['actor']===$s['actor']&&(int)$j['old_idpag']===$s['old_idpag']
            &&(int)$j['new_idpag']===$s['idpag']&&json_decode($j['moodle_plan'],true,8,JSON_THROW_ON_ERROR)===[]);
        $rows=GiftRightTransfer::enrollments($web,$s['origin'],$dest,$dni,true);
        $r=$rows[$dest];self::need((int)$r['IDPAG']===$s['idpag']&&[(string)$r['ANY'],(string)$r['MES'],(string)$r['CURS']]===$s['edition']);
        return $dest;
    }
}
