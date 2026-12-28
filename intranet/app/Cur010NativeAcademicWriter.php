<?php
declare(strict_types=1);
require_once __DIR__.'/Cur010WebEditionAdmission.php';
/** Canonical INTRA-only specialist academic writer. PAY supplies the original
 * immutable economic approval, never performs WEB or Moodle effects. */
final class Cur010NativeAcademicWriter
{
    private static function need(bool $ok):void
    {if (!$ok) throw new DomainException('CUR010 native approval or academic evidence requires review',409);}
    private static function json(array $a):string {return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    public static function digest(array $a):string {return hash('sha256',self::json($a));}
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement
    { $q=$db->prepare($sql);if (!$q || !$q->execute($args)) throw new RuntimeException('CUR010 native journal unavailable');return $q; }
    private static function one(PDO $db,string $sql,array $args):?array
    { $r=self::q($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);self::need(count($r)<=1);return $r[0]??null; }
    private static function source(PDO $web,array $b):array
    {
        $r=self::one($web,'SELECT ID,IDPAG,DNI,NOM,COGNOMS,CURS,`ANY`,MES,Grup,usuari,CORREU,
            `INSC CURS` AS state,PERENNE,OBSERVACIONS,GENERAT,QUI_BAIXA,MOTIU_BAIXA
            FROM inscripcions WHERE ID=?'.($web->inTransaction()?' FOR UPDATE':''),[$b['enrollment_id']]);
        self::need($r!==null && in_array($r['state'],['0','X'],true) && !in_array((string)$r['GENERAT'],['1','2'],true)
            && sprintf('%s:%02d:%s',$r['ANY'],(int)$r['MES'],$r['CURS'])===$b['edition_id']);
        return $r;
    }
    private static function identity(array $r):array
    {return array_intersect_key($r,array_flip(['ID','IDPAG','DNI','NOM','COGNOMS','CURS','ANY','MES','Grup','usuari','CORREU','GENERAT']));}
    private static function webReceipt(PDO $web,array $b,array $a,array $r):?array
    {
        $j=self::one($web,'SELECT * FROM intra_cur010_specialist_academic WHERE enrollment_id=?'
            .($web->inTransaction()?' FOR UPDATE':''),[$b['enrollment_id']]);
        if ($j===null) {self::need($r['state']==='0' && self::identity($r)===$a['identity']
                && (string)$r['PERENNE']===$a['perennial'] && self::digest([(string)$r['OBSERVACIONS']])===$a['notes_hash']);return null;}
        self::need($j['child_key']===$b['child_key'] && $j['operation_id']===$b['operation_id']
            && $j['edition_id']===$b['edition_id'] && $j['actor']===$b['actor'] && $j['owner']===$b['owner']
            && (int)$j['idpag']===(int)$r['IDPAG'] && $j['approval_ref']===$a['approval_ref']
            && $j['decision_hash']===$a['decision_hash'] && self::identity($r)===$a['identity']
            && $r['state']==='X' && $r['PERENNE']==='X' && $r['QUI_BAIXA']===$b['actor']
            && $r['MOTIU_BAIXA']==='CURS ANUL·LAT'
            && str_ends_with((string)$r['OBSERVACIONS'],' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']')
            && self::digest([substr((string)$r['OBSERVACIONS'],0,-strlen(' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']'))])===$a['notes_hash']);
        return $j;
    }

    public static function apply(PDO $web,array $a,array $scope,Closure $guard):array
    {
        $b=$a['binding'];self::need($a['scope']===$scope&&$guard()===true&& !$web->inTransaction()
            &&$web->query('SELECT DATABASE()')->fetchColumn()==='web_dev'&&$web->beginTransaction());
        try {
            // Acquire parent rows before the enrollment: the same session
            // owns the commercial leases, and cannot write for another root.
            Cur010WebEditionAdmission::assertCommercialMarkers($web,$scope['editions'],$b['edition_id'],$b['operation_id'],'SHARE');
            self::need((string)self::q($web,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',['intra-cancel-2008:'.$b['enrollment_id']])->fetchColumn()==='1');
            $r=self::source($web,$b);
            self::need((int)$r['IDPAG']===$scope['idpag']&&$b['enrollment_id']===(int)$r['ID']
                &&$a['identity']===self::identity($r));
            $w=self::webReceipt($web,$b,$a,$r);
            if ($a['perennial']==='1') {
                self::need(trim((string)$r['usuari'])!=='');
                self::need(self::q($web,"SELECT ID FROM inscripcions WHERE usuari=? AND CURS=? AND PERENNE='1' AND ID<>? LIMIT 1 FOR SHARE",
                    [$r['usuari'],$r['CURS'],$r['ID']])->fetchColumn()===false);
            }
            if ($w===null) {
                self::q($web,'INSERT INTO intra_cur010_specialist_academic
                    (enrollment_id,child_key,operation_id,edition_id,idpag,owner,actor,approval_ref,decision_hash)
                    VALUES (?,?,?,?,?,?,?,?,?)',[$b['enrollment_id'],$b['child_key'],$b['operation_id'],$b['edition_id'],
                    $scope['idpag'],$b['owner'],$b['actor'],$a['approval_ref'],$a['decision_hash']]);
                $q=self::q($web,"UPDATE inscripcions SET `INSC CURS`='X',PERENNE='X',DATA_BAIXA=UTC_TIMESTAMP(),
                    QUI_BAIXA=?,MOTIU_BAIXA='CURS ANUL·LAT',OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),?)
                    WHERE ID=? AND IDPAG=? AND `INSC CURS`='0'",[$b['actor'],' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']',$b['enrollment_id'],$scope['idpag']]);
                self::need($q->rowCount()===1&&self::webReceipt($web,$b,$a,self::source($web,$b))!==null);
            }
            self::need($guard()===true&&$web->commit());
        } catch (Throwable $e) {if ($web->inTransaction()) $web->rollBack();throw $e;}
        $moodle='NOT_APPLICABLE';
        if ($a['perennial']==='1') {
            self::need($guard()===true&&self::q($web,"SELECT ID FROM inscripcions WHERE usuari=? AND CURS=? AND PERENNE='1' AND ID<>? LIMIT 1",
                [$r['usuari'],$r['CURS'],$r['ID']])->fetchColumn()===false);
            require_once __DIR__.'/EnrollmentCancellationRuntime.php';
            $withdraw=EnrollmentCancellationRuntime::withdrawal($web);
            $m=$withdraw((string)$r['CURS'],(string)$r['usuari']);
            self::need(array_keys($m)===['current','previous']&&array_diff($m,['WITHDRAWN','ABSENT'])===[]);
            $moodle=in_array('WITHDRAWN',$m,true)?'REVOKED':'NOT_ENROLLED';
        }
        self::need($guard()===true&&self::webReceipt($web,$b,$a,self::source($web,$b))!==null);
        return ['legacy_status'=>$w===null?'CANCELLED':'ALREADY_CANCELLED','moodle_status'=>$moodle,
            'recipient_hash'=>hash('sha256',strtolower(trim((string)$r['CORREU'])))];
    }
}
