<?php
declare(strict_types=1);

require_once __DIR__.'/LegacyConnexioWeb.php';
require_once __DIR__.'/IntranetStudentConsultationAccess.php';
require_once __DIR__.'/IntranetCourseChangeProgress.php';
require_once __DIR__.'/IntranetCourseChangeMoodle.php';
require_once __DIR__.'/SifPaymentLinkAdminService.php';

/** Private #2007 WEB preparation. No route and no active destination.
 * The independent server authorization must be reread, not generated from
 * a commercial estimate or browser fields. Use the existing WEB journal
 * and IDPAG allocator. A reserved IDPAG is not a payment capability.
 */
final class IntranetPaidCourseChangePreparation
{
    /** Exact, non-PII scope for a durable preparation. The independent
     * authorization reader is responsible for current commercial/fiscal
     * evidence; none of these fields are inferred from the target price.
     */
    public static function scope(array $a,string $actor,int $id,array $edition):array
    {
        $ordinary=($a['fiscal_resolved']??null)===true&&($a['requires_invoice_scope']??null)===false
            &&($a['fiscal_action']??null)==='NONE';
        // Preparation only reserves the existing academic/IDPAG checkpoint.
        // For an approved fiscal intent, final invoice UUIDs do not exist yet.
        $fiscalIntent=($a['fiscal_resolved']??null)===false&&($a['requires_invoice_scope']??null)===true
            &&($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE';
        if ($id<1||$id>2147483647||trim($actor)===''||strlen($actor)>100
            ||($a['origin']??null)!==$id||($a['actor']??null)!==$actor
            ||($a['origin_kind']??null)!=='COURSE_CHANGE'
            ||($a['approved']??null)!==true||(!$ordinary&&!$fiscalIntent)
            ||($a['target_edition']??null)!==$edition)
            throw new DomainException('REVIEW: independent preparation approval required');
        foreach (['operation_key','approval_ref','fiscal_evidence_ref'] as $k) {
            if (!is_string($a[$k]??null)||trim($a[$k])!==$a[$k]||$a[$k]===''||strlen($a[$k])>160
                ||preg_match('/[\x00-\x1f\x7f]/',$a[$k]))
                throw new DomainException('REVIEW: invalid preparation reference');
        }
        foreach (['source_idpag','paid_cents','source_price_cents','destination_price_cents'] as $k) {
            if (!is_int($a[$k]??null)||$a[$k]<=0||$a[$k]>999999999999)
                throw new DomainException('REVIEW: invalid preparation amount or identity');
        }
        if ($a['source_idpag']>2147483647||!self::edition($edition)
            ||!self::edition($a['source_edition']??null)||$a['source_edition']===$edition)
            throw new DomainException('REVIEW: invalid preparation edition');
        return ['schema'=>$fiscalIntent?'PAID_COURSE_CHANGE_PREPARATION_V2':'PAID_COURSE_CHANGE_PREPARATION_V1','origin'=>$id,'actor'=>$actor,
            'operation_key'=>$a['operation_key'],'approval_ref'=>$a['approval_ref'],
            'fiscal_evidence_ref'=>$a['fiscal_evidence_ref'],'source_edition'=>$a['source_edition'],
            'target_edition'=>$edition,'source_idpag'=>$a['source_idpag'],'paid_cents'=>$a['paid_cents'],
            'source_price_cents'=>$a['source_price_cents'],'destination_price_cents'=>$a['destination_price_cents']]
            +($fiscalIntent?['fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true]:[]);
    }

    private static function edition(mixed $v):bool
    {
        if (!is_array($v)||!array_is_list($v)||count($v)!==3||!is_int($v[0])
            ||$v[0]<1900||$v[0]>9999) return false;
        foreach ([1=>32,2=>64] as $i=>$max) {
            if (!is_string($v[$i])||trim($v[$i])!==$v[$i]||$v[$i]===''||strlen($v[$i])>$max
                ||preg_match('/[\x00-\x1f\x7f]/',$v[$i])) return false;
        }
        return true;
    }

    public static function digest(array $scope):string
    {
        ksort($scope,SORT_STRING);
        return hash('sha256',json_encode($scope,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    /** Bind the independent sequence reservation to the source snapshot. */
    public static function checkpointDigest(string $snapshot,int $reserved):string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||$reserved<1||$reserved>2147483647)
            throw new DomainException('REVIEW: invalid preparation checkpoint');
        return hash('sha256',json_encode([$snapshot,$reserved],JSON_THROW_ON_ERROR));
    }

    public static function assertPrepared(array $job,array $scope,string $snapshot):void
    {
        if (!in_array($job['phase']??null,['PAID_PREPARED','PAID_PAY_BLOCKED'],true)
            ||(string)($job['source_id']??'')!==(string)$scope['origin']
            ||($job['actor']??null)!==$scope['actor']
            ||(string)($job['old_idpag']??'')!==(string)$scope['source_idpag']
            ||!array_key_exists('target_id',$job)||$job['target_id']!==null
            ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)($job['new_idpag']??''))
            ||(int)$job['new_idpag']>2147483647||(int)$job['new_idpag']===$scope['source_idpag']
            ||($job['request_hash']??null)!==self::digest($scope)
            ||($job['snapshot_hash']??null)!==self::checkpointDigest($snapshot,(int)$job['new_idpag']))
            throw new DomainException('REVIEW: original WEB preparation differs');
        $stored=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        // JSON object keys are not stored in PHP insertion order by MySQL.
        if (!is_array($stored)||count($stored)!==2||($stored['reserved_idpag']??null)!==(int)$job['new_idpag']
            ||!is_array($stored['scope']??null)||self::digest($stored['scope'])!==self::digest($scope))
            throw new DomainException('REVIEW: original preparation scope changed');
    }

    /** No new active enrollment, financial effect, academic change or link.
     * An independently reserved sequence value may be lost on rollback; it
     * must never be recycled. Existing prepared jobs keep their original IDPAG.
     */
    public function prepare(int $id,string $dni,array $edition,Closure $readApproval):array
    {
        return $this->run($id,$dni,$edition,$readApproval,null);
    }

    /** Explicit next phase, not an automatic consequence of viewing V9.
     * $sourceFence must independently hold the existing all-channel exclusion
     * throughout the supplied operation, including the remote SIF commit.
     * It must not be a browser boolean. No destination is inserted here.
     */
    public function blockPrepared(int $id,string $dni,array $edition,Closure $readApproval,Closure $sourceFence):array
    {
        return $this->run($id,$dni,$edition,$readApproval,$sourceFence);
    }

    private function run(int $id,string $dni,array $edition,Closure $readApproval,?Closure $sourceFence):array
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::edition($edition)
            ||$id<=0||$id>2147483647||trim($dni)!==$dni||$dni===''||strlen($dni)>32)
            throw new DomainException('REVIEW: invalid preparation request');
        [$user,$actor]=IntranetStudentConsultationAccess::open(true);
        mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
        $web=new LegacyConnexioWeb();
        if ($web->nomBD!=='web_dev') throw new LogicException('WEB DEV required');
        $web->connectarBD();$db=$web->connexio;
        $lock='intra-cancel-2008:'.$id;$held=false;
        try {
            $db->set_charset('utf8mb4');
            $schema=self::one($db,"SELECT COUNT(*) AS n FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
                AND table_name IN ('inscripcions','curs','intra_course_change_2007','regal')",[]);
            if ((int)($schema['n']??0)!==4) throw new LogicException('Transactional WEB preparation schema required');
            $strict=self::one($db,"SELECT (FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)
                OR FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode)) AS ok",[]);
            if ((int)($strict['ok']??0)!==1) throw new LogicException('Strict WEB SQL mode required');
            $acquired=self::one($db,'SELECT GET_LOCK(?,0) AS ok',[$lock]);
            if ((int)($acquired['ok']??0)!==1) throw new DomainException('REVIEW: enrollment busy');
            $held=true;
            $read=function() use ($db,$web,$id,$dni,$edition,$actor,$readApproval):array {
                $db->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
                $db->begin_transaction();
                $a=$readApproval($db,$id,$actor,$edition);
                if (!is_array($a)) throw new DomainException('REVIEW: missing independent approval');
                $scope=self::scope($a,$actor,$id,$edition);
                [$snapshot,$moodlePlan]=self::lockedSnapshot($db,$id,$dni,$scope);
                $job=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                if ($job!==null) {
                    self::assertPrepared($job,$scope,$snapshot);
                    if (json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR)!=$moodlePlan)
                        throw new DomainException('REVIEW: original Moodle plan changed');
                    if (self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$job['new_idpag']]))
                        throw new DomainException('REVIEW: reserved IDPAG already published');
                }
                return [$scope,$snapshot,$job,$moodlePlan];
            };
            [$scope,$snapshot,$job,$moodlePlan]=$read();
            if ($job===null) {
                if ($sourceFence!==null) throw new DomainException('REVIEW: prepare original request before blocking PAY');
                $new=$web->reserveIdPag();
                if ($new<1||$new>2147483647||$new===$scope['source_idpag']
                    ||self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$new]))
                    throw new DomainException('REVIEW: invalid reserved IDPAG');
                self::write($db,"INSERT INTO intra_course_change_2007
                    (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan,paid_preparation)
                    VALUES (?,?,?,?,?,?,'PAID_PREPARED',?,?)",
                    [$id,self::digest($scope),self::checkpointDigest($snapshot,$new),$actor,$scope['source_idpag'],$new,
                        json_encode($moodlePlan,JSON_THROW_ON_ERROR),json_encode(['scope'=>$scope,'reserved_idpag'=>$new],JSON_THROW_ON_ERROR)]);
                $job=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                self::assertPrepared($job??[],$scope,$snapshot);
                if (json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR)!=$moodlePlan)
                    throw new DomainException('REVIEW: Moodle plan persistence differs');
                $reused=false;
            } else $reused=true;
            if (!$db->commit()) throw new RuntimeException('WEB preparation commit uncertain');
            if ($sourceFence===null) return ['status'=>$job['phase'],'reused'=>$reused,'destination_published'=>false];

            // No WEB row transaction during the remote block. The independent
            // source fence must cover the entire callback, not just its start.
            $original=$job;$invoked=false;
            $result=$sourceFence($scope,function() use ($read,$db,$scope,$snapshot,$original,$user,$id,$lock,&$invoked):array {
                if ($invoked) throw new DomainException('REVIEW: duplicate fence invocation');
                $invoked=true;
                $ownership=self::one($db,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$lock]);
                if ((int)($ownership['ok']??0)!==1) throw new DomainException('REVIEW: WEB exclusion lost');
                [$current,$hash,$job]=$read();
                if ($current!==$scope||$hash!==$snapshot||$job===null
                    ||(string)$job['new_idpag']!==(string)$original['new_idpag'])
                    throw new DomainException('REVIEW: preparation changed before PAY block');
                if (!$db->commit()) throw new RuntimeException('WEB pre-block check uncertain');
                // The existing signed service owns revocation and its replay.
                // A lost response leaves PAID_PREPARED; never reopen the link.
                (new SifPaymentLinkAdminService())->blockOriginalCourseLink($user,$id,$scope['source_idpag'],'COURSE_CHANGE');
                [$current,$hash,$job]=$read();
                if ($current!==$scope||$hash!==$snapshot||$job===null
                    ||(string)$job['new_idpag']!==(string)$original['new_idpag'])
                    throw new DomainException('REVIEW: preparation changed after PAY block');
                if ($job['phase']==='PAID_PREPARED') {
                    self::write($db,"UPDATE intra_course_change_2007 SET phase='PAID_PAY_BLOCKED'
                        WHERE source_id=? AND phase='PAID_PREPARED' AND target_id IS NULL AND request_hash=?",
                        [$id,self::digest($scope)]);
                }
                $saved=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                self::assertPrepared($saved??[],$scope,$snapshot);
                if ($saved['phase']!=='PAID_PAY_BLOCKED'||!$db->commit())
                    throw new RuntimeException('PAY block checkpoint uncertain');
                return ['status'=>'PAID_PAY_BLOCKED','destination_published'=>false];
            });
            if (!$invoked||$result!==['status'=>'PAID_PAY_BLOCKED','destination_published'=>false])
                throw new DomainException('REVIEW: source fence did not confirm operation');
            $saved=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=?',[$id]);
            self::assertPrepared($saved??[],$scope,$snapshot);
            if ($saved['phase']!=='PAID_PAY_BLOCKED') throw new DomainException('REVIEW: missing checkpoint');
            return $result;
        } catch (Throwable $e) {
            try { $db->rollback(); } catch (Throwable) {}
            throw $e;
        } finally {
            try {
                if ($held) $db->execute_query('SELECT RELEASE_LOCK(?)',[$lock])->free();
            } finally { $web->desconectarBD(); }
        }
    }

    private static function lockedSnapshot(mysqli $db,int $id,string $dni,array $scope):array
    {
        if (IntranetCourseChangeProgress::cancellation($db,$id)!==null)
            throw new DomainException('REVIEW: cancellation exists');
        if (self::one($db,"SELECT source_id FROM intra_course_change_2007
            WHERE target_id=? AND phase<>'COMPLETE' LIMIT 1 FOR UPDATE",[$id]))
            throw new DomainException('REVIEW: earlier change incomplete');
        $row=self::one($db,"SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,A_PAGAR,PAGAMENT,\x60INSC CURS\x60 AS state,
            TIPUS_INSC,TIPUS_DESC,VALID_DESC,FRACCIONAT,FRACCIO,FACTURA_RELACIONADA,
            ENTITAT,GENERAT,USOC_PAYMENT_MODEL,DATA_BAIXA,\x60DATA PAG\x60 AS paid_at,CERTIFICAT
            FROM inscripcions WHERE ID=? FOR UPDATE",[$id]);
        if ($row===null||$row['DNI']!==$dni||(int)$row['IDPAG']!==$scope['source_idpag']
            ||[(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]!==$scope['source_edition']
            ||self::cents($row['PAGAMENT'])!==$scope['paid_cents']
            ||self::cents($row['A_PAGAR'])!==$scope['source_price_cents']
            ||!in_array((string)$row['state'],['0','1'],true)||$row['TIPUS_INSC']!=='I'
            ||!in_array((string)$row['TIPUS_DESC'],['0','1','2','5','6','7','8'],true)
            ||trim((string)$row['ENTITAT'])!==''||trim((string)$row['USOC_PAYMENT_MODEL'])!==''
            ||in_array((string)$row['GENERAT'],['1','2'],true)||$row['DATA_BAIXA']!==null
            ||!in_array((string)$row['CERTIFICAT'],['','0'],true)
            ||!in_array((string)$row['PERENNE'],['0','1'],true))
            throw new DomainException('REVIEW: source scope changed or unsupported');
        if (self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? AND ID<>? LIMIT 1 FOR UPDATE',[$scope['source_idpag'],$id])
            ||self::one($db,'SELECT ID FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE',[$id])
            ||self::one($db,'SELECT ID FROM inscripcions WHERE BINARY DNI=BINARY ? AND ANY=? AND MES=? AND CURS=? LIMIT 1 FOR UPDATE',
                [$dni,...$scope['target_edition']]))
            throw new DomainException('REVIEW: shared, gift or duplicate destination');
        $target=self::one($db,'SELECT ANY,MES,CURS,ID_PREU,ESTAT,DATAI,DATAF FROM curs
            WHERE ANY=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',$scope['target_edition']);
        if ($target===null||$target['ESTAT']===null||(string)$target['ESTAT']==='0')
            throw new DomainException('REVIEW: target edition unavailable');
        // Same manual-enrollment plan as the unpaid executor. No Moodle
        // writes here. Bind the exact original plan and academic row into
        // the durable preparation; a subsequent change requires REVIEW.
        $plan=(new IntranetCourseChangeMoodle())->plan($row);
        return [hash('sha256',json_encode([$row,$target,$plan],JSON_THROW_ON_ERROR)),$plan];
    }

    private static function cents(mixed $raw):int
    {
        if ((!is_string($raw)&&!is_int($raw))||!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$raw,$m))
            throw new DomainException('REVIEW: invalid WEB amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function one(mysqli $db,string $sql,array $args):?array
    {
        $rows=$db->execute_query($sql,$args)->fetch_all(MYSQLI_ASSOC);
        if (count($rows)>1) throw new DomainException('REVIEW: ambiguous WEB row');
        return $rows[0]??null;
    }

    private static function write(mysqli $db,string $sql,array $args):void
    {
        if ($db->execute_query($sql,$args)!==true||$db->affected_rows!==1||$db->warning_count)
            throw new RuntimeException('WEB checkpoint not confirmed');
    }
}

