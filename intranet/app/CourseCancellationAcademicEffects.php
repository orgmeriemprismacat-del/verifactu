<?php
declare(strict_types=1);

/**
 * CUR-010: final local academic effects of ANUL·LAT only.
 * The existing cancellation owner supplies the durable evidence and shared
 * fencing; no journal, enrollment cancellation, PAY, SIF write or mail here.
 * No runtime registration. Caller owns the WEB transaction and rollback.
 */
final class CourseCancellationAcademicEffects
{
    /**
     * Canonical coordinator entry for OWNER_FINALIZE_ACADEMIC_EDITION.
     * The owner retains transaction and continuous lease, and supplies a
     * fresh durable facts reader. No committing or ACK generation here.
     */
    public static function stageFromManifest(PDO $web,array $manifest,Closure $readFacts):array
    {
        require_once __DIR__.'/CourseCancellationBatchPlan.php';
        if (getenv('SIF_ENV')!=='development' || !$web->inTransaction()
            || ($manifest['edition_id']??null)!==($manifest['year']??'').':'.($manifest['month']??'').':'.($manifest['course_code']??'')
            || ($manifest['reason']??null)!=='CURS ANUL·LAT' || ($manifest['target_state']??null)!=='ANUL·LAT')
            throw new DomainException('CUR010_MANIFEST_FINALIZATION_REVIEW');
        $ready=static function()use($web,$manifest,$readFacts):bool {
            if (!$web->inTransaction()) return false;
            $facts=$readFacts($web,$manifest);
            return is_array($facts) && CourseCancellationBatchPlan::next($manifest,$facts)['action']==='OWNER_FINALIZE_ACADEMIC_EDITION';
        };
        if (!$ready()) throw new DomainException('CUR010_MANIFEST_FINALIZATION_REVIEW');
        $state=['ACTIU'=>'1','PENDENT'=>'P'][$manifest['previous_state']??'']??'';
        return self::stage($web,$manifest['event_uuid'],(int)$manifest['year'],$manifest['month'],
            $manifest['course_code'],$state,static fn(PDO $db,array $context):bool=>$db===$web && $ready());
    }

    private static function rows(PDO $web, string $sql, array $params = []): array
    {
        $s = $web->prepare($sql);
        if (!$s || !$s->execute($params)) throw new RuntimeException('CUR010_READ_FAILED');
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function write(PDO $web, string $sql, array $params): void
    {
        $s = $web->prepare($sql);
        if (!$s || !$s->execute($params)) throw new RuntimeException('CUR010_WRITE_FAILED');
    }

    /**
     * Finalization only, NOT an initial fence against new payments or enrollment.
     * $assertReady must verify the authoritative, persisted event and roster,
     * completed canonical academic/economic handoffs and current course fence,
     * under locks held by the owner. It must not write, commit or send anything.
     * Missing or ambiguous evidence -> no effects. No browser data.
     */
    public static function stage(PDO $web, string $event, int $year, string $month,
        string $course, string $expected, ?Closure $assertReady = null): array
    {
        if (!$web->inTransaction() || $web->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || $assertReady === null) {
            throw new LogicException('CUR010_FENCED_TRANSACTION_REQUIRED');
        }
        if ($year < 2000 || $year > 2099 || !preg_match('/^(0[1-9]|1[0-2])$/D', $month)
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $course)
            || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $event)
            || !in_array($expected, ['1','P'], true)) {
            throw new InvalidArgumentException('CUR010_EDITION_INVALID');
        }
        if (self::rows($web, 'SELECT DATABASE() AS db') !== [['db'=>'web_dev']]) {
            throw new LogicException('CUR010_DEV_REQUIRED');
        }
        $engines = array_column(self::rows($web, "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('curs','cursos','aula','inscripcions')"), 'ENGINE', 'TABLE_NAME');
        foreach (['curs','cursos','aula','inscripcions'] as $name) {
            if (($engines[$name] ?? null) !== 'InnoDB') throw new LogicException('CUR010_INNODB_REQUIRED');
        }
        $key = [$year,$month,$course];
        $ed = self::rows($web, 'SELECT `ANY`, MES, CURS, ESTAT, ID_AULA FROM curs
            WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE', $key);
        if (count($ed)!==1 || [(string)$ed[0]['ANY'],(string)$ed[0]['MES'],(string)$ed[0]['CURS']]!==[(string)$year,$month,$course]
            || (string)$ed[0]['ESTAT']!==$expected) {
            // Already target is not an ACK. Owner must recover the persisted event.
            throw new DomainException('CUR010_STALE_OR_ALREADY_TARGET');
        }
        $roomId = filter_var($ed[0]['ID_AULA'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($roomId === false) throw new DomainException('CUR010_CLASSROOM_REVIEW');
        $owners = self::rows($web, 'SELECT `ANY`, MES, CURS FROM curs WHERE ID_AULA=? FOR UPDATE', [$roomId]);
        if (count($owners)!==1 || [(string)$owners[0]['ANY'],(string)$owners[0]['MES'],(string)$owners[0]['CURS']]!==[(string)$year,$month,$course]) {
            throw new DomainException('CUR010_SHARED_CLASSROOM_REVIEW');
        }
        $roomSql = "SELECT AULA, ID_CUHO FROM aula WHERE ID_AULA=? AND AULA='A' FOR UPDATE";
        $legacySql = "SELECT AULA, DNI_TUTOR, ID_CUHO, codi_udg FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? AND AULA='A' FOR UPDATE";
        $pendingSql = "SELECT ID FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND `INSC CURS`='0' ORDER BY ID FOR UPDATE";
        $room = self::rows($web,$roomSql,[$roomId]);
        $legacy = self::rows($web,$legacySql,$key);
        if (count($room)!==1 || count($legacy)!==1 || $room[0]['AULA']!=='A' || $legacy[0]['AULA']!=='A') {
            throw new DomainException('CUR010_LEGACY_CLASSROOM_REVIEW');
        }
        if (self::rows($web,$pendingSql,$key)!==[]) throw new DomainException('CUR010_PENDING_ENROLLMENTS');
        $context = ['event_id'=>$event,'year'=>$year,'month'=>$month,'course'=>$course,
            'classroom_id'=>$roomId,'expected_state'=>$expected,'target_state'=>'0'];
        if ($assertReady($web,$context)!==true || !$web->inTransaction()) {
            throw new DomainException('CUR010_HANDOFF_UNVERIFIED');
        }
        // Exactly the original academic effects and AULA A scope. No writes
        // to enrollment, payment, invoice, or any unrelated room.
        self::write($web,"UPDATE aula SET ID_CUHO=13 WHERE ID_AULA=? AND AULA='A'",[$roomId]);
        self::write($web,"UPDATE cursos SET DNI_TUTOR='0', ID_CUHO=13, codi_udg='' WHERE `ANY`=? AND MES=? AND CURS=? AND AULA='A'",$key);
        self::write($web,"UPDATE curs SET ESTAT='0' WHERE `ANY`=? AND MES=? AND CURS=? AND ESTAT=?", [...$key,$expected]);
        $r = self::rows($web,$roomSql,[$roomId]);
        $l = self::rows($web,$legacySql,$key);
        $e = self::rows($web,'SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE',$key);
        if (count($r)!==1 || (string)$r[0]['ID_CUHO']!=='13' || count($l)!==1
            || (string)$l[0]['DNI_TUTOR']!=='0' || (string)$l[0]['ID_CUHO']!=='13' || $l[0]['codi_udg']!==''
            || count($e)!==1 || (string)$e[0]['ESTAT']!=='0' || !$web->inTransaction()) {
            throw new RuntimeException('CUR010_FINAL_STATE_UNVERIFIED');
        }
        return $context+['status'=>'ACADEMIC_STAGED','committed'=>false];
    }
}
