<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

/** Private DEV ingress adapter. Uses the original root lock and ledger, not
 * another cancellation state. It certifies only participating ingress paths. */
final class CourseCancellationIngressFence
{
    private static function query(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('CUR010 ingress lookup unavailable');
        return $q;
    }

    private static function authority(PDO $db,string $schema):void
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $db->query('SELECT DATABASE()')->fetchColumn()!==$schema)
            throw SifException::unavailable('CUR010 ingress authority unavailable');
    }

    /** The WEB marker is committed BEFORE SIF allocates its root. A crashed
     * request can therefore have no ledger root yet. Check its exact edition
     * on the same MySQL server as the acquired named lock, using the authenticated WEB connection when available. A denied/partial schema is not an absent marker.
     * This is a PHP ingress guarantee for participating owners, not a proof
     * that uncoordinated WEB SQL is excluded. */
    private static function assertWebMarkerClear(PDO $sif,string $edition,?PDO $web=null):void
    {
        if (getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()) return;
        $key=explode(':',$edition,3);
        if ((string)self::query($sif,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[Roots::editionLock($edition)])->fetchColumn()!=='1')
            throw SifException::unavailable('CUR010 ingress edition lock lost');
        // A projection already owns an independent WEB session. Query the
        // marker with its own authority, never with cross-schema SIF grants.
        $reader=$web??$sif;
        if ($web!==null) {
            self::authority($web,'web_dev');
            $session=(string)self::query($sif,'SELECT CONNECTION_ID()')->fetchColumn();
            $server=self::query($sif,'SELECT @@server_uuid')->fetchColumn();
            if ($web===$sif || !is_string($server) || $server==='' ||
                self::query($web,'SELECT @@server_uuid')->fetchColumn()!==$server ||
                (string)self::query($web,'SELECT IS_USED_LOCK(?)',[Roots::editionLock($edition)])->fetchColumn()!==$session)
                throw SifException::unavailable('CUR010 WEB admission authority not on edition lock server');
        }
        if ((string)self::query($reader,"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")->fetchColumn()!=='0')
            throw SifException::unavailable('CUR010 mixed admission schema requires reconciliation');
        try {
            $rows=self::query($reader,'SELECT REQUEST_ID FROM web_dev.intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=?',$key)->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException $e) {
            // Keep the existing pre-migration native path only for an
            // independently confirmed missing table. Privilege errors or
            // an incomplete installed table are not compatibility cases.
            if ((int)($e->errorInfo[1]??0)!==1146
                || (string)self::query($reader,"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='intra_cur010_edition_admission'")->fetchColumn()!=='0') throw $e;
            self::query($reader,'SELECT 1 FROM web_dev.curs WHERE 1=0')->closeCursor();
            return;
        }
        if ($rows!==[]) throw SifException::conflict('CUR010 WEB admission pending; reconcile original request');
    }

    /** For a native admission with no enrollment yet, use server-derived
     * edition keys, retain the lock through its entire durable write.
     * Multiple editions are always acquired in sorted order, without waiting.
     * PRE/PROD participate only after the common fence is qualified. */
    public static function withEditions(PDO $sif,array $editions,callable $run,?PDO $web=null):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::fenceEnabled()) return $run();
        self::authority($sif,ManualLinkedRuntime::schema('sif'));
        if ($sif->inTransaction() || $editions===[] || !array_is_list($editions))
            throw SifException::unavailable('CUR010 ingress requires independent SIF session');
        $names=[];
        foreach ($editions as $edition) {
            if (!is_string($edition)) throw SifException::conflict('CUR010 edition scope invalid');
            try {$names[$edition]=Roots::editionLock($edition);}
            catch (\DomainException) {throw SifException::conflict('CUR010 edition scope invalid');}
        }
        ksort($names,SORT_STRING);$locks=[];
        try {
            try {
            foreach ($names as $edition=>$name) {
                if ((string)self::query($sif,'SELECT GET_LOCK(?, 0)',[$name])->fetchColumn()!=='1')
                    throw SifException::unavailable('CUR010 edition busy; reconcile original request');
                $locks[]=$name;
                self::assertWebMarkerClear($sif,$edition,$web);
                try {(new Roots())->assertIngressAvailable($sif,$edition);}
                catch (\DomainException $e) {
                    if ($e->getMessage()==='CUR010 edition cancellation pending')
                        throw SifException::conflict('CUR010 edition cancellation pending; reconcile original request');
                    throw SifException::unavailable('CUR010 edition ledger cannot be verified');
                }
            }
            } catch (\PDOException|\JsonException $e) {
                throw SifException::unavailable('CUR010 ingress database state unavailable; reconcile original request');
            }
            // Native executor owns its own errors and settlement classification.
            return $run();
        } finally {
            // Do not mask a confirmed native commit with a blind-retry error.
            foreach (array_reverse($locks) as $name) {
                try {if ((string)self::query($sif,'SELECT RELEASE_LOCK(?)',[$name])->fetchColumn()!=='1')
                    error_log('CUR010 ingress lock release uncertain');}
                catch (\Throwable) {error_log('CUR010 ingress lock release uncertain');}
            }
        }
    }

    /**
     * Qualified postcommit projection variant. Borrow a lock only from the
     * exact SIF session, track uncertain acquires, and never release an outer
     * owner. The caller must close both of its transactions before cleanup.
     */
    public static function withProjectionEditions(PDO $sif,array $editions,callable $run,callable $canRelease,?PDO $web=null):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development' || !ManualLinkedRuntime::fenceEnabled()
            || $sif->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || $sif->inTransaction() || $editions===[] || !array_is_list($editions))
            throw SifException::unavailable('CUR010 qualified projection required');
        self::authority($sif,'sif_dev');
        $session=(string)self::query($sif,'SELECT CONNECTION_ID()')->fetchColumn();
        if (!preg_match('/^[1-9][0-9]*$/D',$session))
            throw SifException::unavailable('CUR010 projection session unavailable');
        $names=[];
        foreach ($editions as $edition) $names[$edition]=Roots::editionLock($edition);
        ksort($names,SORT_STRING);$owned=[];
        try {
            foreach ($names as $edition=>$name) {
                $owner=self::query($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn();
                if ($owner===null) {
                    $owned[$name]=false; // LOST reply may still have acquired it.
                    $got=self::query($sif,'SELECT GET_LOCK(?,0)',[$name])->fetchColumn();
                    if (in_array($got,[0,'0'],true)) {
                        unset($owned[$name]);
                        throw SifException::conflict('CUR010 projection edition busy');
                    }
                    if ((string)$got!=='1' || (string)self::query($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()!==$session)
                        throw SifException::unavailable('CUR010 projection lease uncertain');
                    $owned[$name]=true;
                } elseif ((string)$owner!==$session) {
                    throw SifException::conflict('CUR010 projection edition busy');
                }
                self::assertWebMarkerClear($sif,$edition,$web);
                try {(new Roots())->assertIngressAvailable($sif,$edition);}
                catch (\DomainException $e) {
                    if ($e->getMessage()==='CUR010 edition cancellation pending')
                        throw SifException::conflict('CUR010 edition cancellation pending; recover original receipt');
                    throw SifException::unavailable('CUR010 edition ledger cannot be verified');
                }
            }
            return $run();
        } finally {
            if ($owned!==[]) {
                if ($canRelease()!==true || $sif->inTransaction()
                    || (string)self::query($sif,'SELECT CONNECTION_ID()')->fetchColumn()!==$session)
                    throw SifException::unavailable('CUR010 projection cleanup uncertain; discard sessions and recover original receipt');
                $failure=null;
                foreach (array_reverse($owned,true) as $name=>$confirmed) {
                    try {
                        $held=self::query($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn();
                        if ((string)$held===$session) {
                            if ((string)self::query($sif,'SELECT RELEASE_LOCK(?)',[$name])->fetchColumn()!=='1'
                                || (string)self::query($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()===$session)
                                throw SifException::unavailable('CUR010 projection lease release uncertain');
                        } elseif ($confirmed || $held===false) {
                            throw SifException::unavailable('CUR010 projection lease lost');
                        }
                    } catch (\Throwable $e) {$failure??=$e;}
                }
                if ($failure!==null) throw new \RuntimeException('CUR010 projection cleanup uncertain; recover original receipt',0,$failure);
            }
        }
    }

    /** Do not disguise an already committed native receipt as a failed payment. */
    private static function releaseWeb(?CrossChannelEnrollmentLease $lease):void
    {
        try {$lease?->release();}
        catch (\Throwable) {error_log('CUR010 WEB lease cleanup uncertain; discard session');}
    }

    /** Exact native WEB source. For an existing read transaction use a
     * current locking read, not a stale consistent snapshot. */
    private static function membership(PDO $web,int $id,int $idpag,bool $allowWithdrawn=false):string
    {
        $rows=self::query($web,'SELECT ID, IDPAG, `ANY`, MES, CURS, `INSC CURS` AS state FROM inscripcions WHERE ID=?'
            .($web->inTransaction()?' FOR SHARE':''),[$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (string)$rows[0]['ID']!==(string)$id || (string)$rows[0]['IDPAG']!==(string)$idpag || (!$allowWithdrawn && ($rows[0]['state']??null)==='X'))
            throw SifException::conflict('CUR010 original enrollment identity changed');
        return (string)$rows[0]['ANY'].':'.(string)$rows[0]['MES'].':'.(string)$rows[0]['CURS'];
    }

    /** Group checkout has one authoritative WEB IDPAG and can span
     * multiple editions. Guard the full original membership, not only the
     * recipient selected in a browser. */
    public static function withIdpag(PDO $sif,PDO $web,int $idpag,callable $run,?array $expectedItems=null,?int $ordinaryAnchor=null):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::fenceEnabled()) return $run();
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if ($sif===$web || $idpag<1) throw SifException::conflict('CUR010 original group scope invalid');
        if($ordinaryAnchor!==null&&($ordinaryAnchor<1||$expectedItems!==null))throw SifException::conflict('Invalid ordinary manual roster');
        $load=static function()use($web,$idpag,$ordinaryAnchor):array {
            // Manual CURS only: C/X with no remaining WEB payment or invoice
            // is not a competing enrollment. Never narrow a shared roster.
            $ordinary=$ordinaryAnchor===null?'':" AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN ('C','X') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),'') NOT IN ('','0'))";
            $r=self::query($web,'SELECT ID, IDPAG, `ANY`, MES, CURS'.(ManualLinkedRuntime::fenceEnabled()?', `INSC CURS` AS state, DATA_BAIXA':'').' FROM inscripcions WHERE IDPAG=?'.$ordinary.' ORDER BY ID LIMIT 2001'
                .($web->inTransaction()?' FOR SHARE':''),[$idpag])->fetchAll(PDO::FETCH_ASSOC);
            if ($r===[] || count($r)>2000) throw SifException::conflict('CUR010 original group roster missing or exceeds limit');
            if($ordinaryAnchor!==null&&(count($r)!==1||(int)$r[0]['ID']!==$ordinaryAnchor))throw SifException::conflict('Manual ordinary IDPAG changed or ambiguous');
            return $r;
        };
        $rows=$load();$editions=[];$scopeById=[];
        foreach ($rows as $row) {
            if ((int)$row['ID']<1 || (int)$row['IDPAG']!==$idpag || (ManualLinkedRuntime::fenceEnabled()&&(($row['state']??null)==='X'||!in_array((string)($row['DATA_BAIXA']??''),['','0000-00-00','0000-00-00 00:00:00'],true)))) throw SifException::conflict('CUR010 original group identity changed');
            $editions[]=$scopeById[(string)$row['ID']]=(string)$row['ANY'].':'.(string)$row['MES'].':'.(string)$row['CURS'];
        }
        if ($expectedItems!==null) {
            if ($expectedItems===[] || count($expectedItems)>2000) throw SifException::conflict('CUR010 frozen shared roster unavailable');
            $seen=[];
            foreach ($expectedItems as $item) {
                $i=$item['inscription']??null;
                $id=is_array($i)?(string)($i['ID']??''):'';
                if ($id==='' || isset($seen[$id]) || !isset($scopeById[$id])
                    || (string)($i['IDPAG']??'')!==(string)$idpag
                    || $scopeById[$id]!==((string)($i['ANY']??'').':'.(string)($i['MES']??'').':'.(string)($i['CURS']??'')))
                    throw SifException::conflict('CUR010 frozen shared roster changed');
                $seen[$id]=true;
            }
        }
        return self::withEditions($sif,$editions,static function()use($load,$rows,$editions,$web,$run){
            $lease=ManualLinkedRuntime::fenceEnabled()?CrossChannelEnrollmentLease::acquire($web,array_map('intval',array_column($rows,'ID'))):null;
            try {
                if ($load()!==$rows) throw SifException::conflict('CUR010 original group roster changed');
                foreach (array_unique($editions) as $edition) self::assertEditionNotCancelled($web,$edition);
                $lease?->checkpoint();return $run();
            } finally {self::releaseWeb($lease);}
        },$web);
    }

    /** Cross-family receipt owns the union of complete WEB rosters and their
     * edition locks. No per-family lease acquisition after the global fence. */
    public static function assertMixedSharedRoster(PDO $sif,PDO $web,array $rosters,array $items):void
    {
        self::authority($web,ManualLinkedRuntime::schema('web'));
        foreach($rosters as $pag=>$ids){
            $rows=self::query($web,'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 257',[$pag])->fetchAll(PDO::FETCH_COLUMN);
            if(array_map('intval',$rows)!==$ids)throw SifException::conflict('Cross-family original roster changed');
            foreach($ids as $id){$i=$items[$id]['inscription'];$edition=$i['ANY'].':'.$i['MES'].':'.$i['CURS'];
                if(self::membership($web,$id,$pag)!==$edition)throw SifException::conflict('Cross-family edition changed');
                self::assertWebMarkerClear($sif,$edition,$web);self::assertEditionNotCancelled($web,$edition);
            }
        }
    }

    /** A mixed bank receipt has independent ordinary IDPAGs. Acquire
     * edition locks first, then the existing CURS/WEB lease for all members.
     * The owner re-observes the complete receipt after ordered FLOW locks. */
    public static function withMixedOrdinaryMembers(PDO $sif,PDO $web,array $scope,callable $run):array
    {
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if(!ManualLinkedRuntime::fenceEnabled()||$scope['kind']!=='MIXED_ORDINARY'||count($scope['member_ids'])<2
            ||count($scope['member_ids'])!==count($scope['idpags'])||count($scope['member_ids'])!==count($scope['editions']))
            throw SifException::conflict('Mixed ordinary purchase fence unavailable');
        $verify=static function()use($web,$scope):void{
            foreach($scope['member_ids'] as $i=>$id){
                if(self::membership($web,$id,$scope['idpags'][$i])!==$scope['editions'][$i])
                    throw SifException::conflict('Mixed ordinary purchase changed');
                self::assertEditionNotCancelled($web,$scope['editions'][$i]);
            }
        };
        return self::withEditions($sif,$scope['editions'],static function()use($sif,$web,$scope,$verify,$run):array{
            return TransitionalProjectionIngress::runOrdinaryScope($sif,$web,$scope['member_ids'],static function(callable $checkpoint)use($verify,$run):array{
                $verify();
                return $run(static function()use($checkpoint,$verify):void{$checkpoint();$verify();$checkpoint();});
            });
        },$web);
    }

    /** Browser supplies only an anchor. Resolve its exact current payer family
     * on the physical WEB reader, then recheck it under the edition and WEB
     * locks. The canonical command must still verify the frozen fingerprints. */
    public static function withAnchor(PDO $sif,PDO $web,int $anchor,callable $run,bool $ordinaryCourse=false):mixed
    {
        if(!ManualLinkedRuntime::fenceEnabled())return $run();
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if($anchor<1||$anchor>2147483647||$web->inTransaction())throw SifException::conflict('Invalid manual anchor');
        $read=static function()use($web,$anchor):array{
            $rows=self::query($web,'SELECT ID, IDPAG, `ANY`, MES, CURS FROM inscripcions WHERE ID=? LIMIT 2',[$anchor])->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1||(string)$rows[0]['ID']!==(string)$anchor
                ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$rows[0]['IDPAG'])||(int)$rows[0]['IDPAG']>2147483647)
                throw SifException::conflict('Manual anchor identity unavailable');
            return $rows[0];
        };
        $before=$read();
        return self::withIdpag($sif,$web,(int)$before['IDPAG'],static function()use($before,$read,$run){
            if($read()!==$before)throw SifException::conflict('Manual anchor changed under lease');
            return $run();
        },null,$ordinaryCourse?$anchor:null);
    }

    /** Exact UC071 jornada catalogue identity. No fallback for an existing or cancelled curs. */
    public static function courseChangeEvent(PDO $web,array $edition,string $marker):array
    {
        $suffix=$web->inTransaction()?' FOR SHARE':'';
        if (self::query($web,'SELECT 1 FROM curs WHERE ANY=? AND MES=? AND CURS=? LIMIT 1'.$suffix,
            $edition)->fetchColumn()!==false) throw SifException::conflict('UC071 conflicting course edition');
        $rows=self::query($web,'SELECT ANY,MES,CODI_CURS,TITOL,DATAI,DATAF,HORES,ID_PREU
            FROM jornades WHERE ANY=? AND MES=? AND CODI_CURS=? LIMIT 2'.$suffix,$edition)->fetchAll(PDO::FETCH_NUM);
        if (count($rows)!==1||in_array(null,$rows[0],true))
            throw SifException::unavailable('UC071 jornada unavailable');
        $fields=array_map('strval',$rows[0]);
        if (array_slice($fields,0,3)!==array_map('strval',$edition)
            ||!hash_equals($marker,hash('sha256',json_encode(['UC071_JORNADA_V1',$fields],JSON_THROW_ON_ERROR))))
            throw SifException::conflict('UC071 jornada changed');
        return $fields;
    }

    /** Source-only extension under UC071; the general CUR010 admission
     * fence and the destination fallback keep their original predicates. */
    public static function courseChangeSourceEvent(PDO $web,array $edition,string $marker):array
    {
        if (preg_match('/^[a-f0-9]{64}$/D',$marker)!==1
            ||(int)self::query($web,"SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND table_name IN ('curs','jornades') AND ENGINE='InnoDB'")->fetchColumn()!==2)
            throw SifException::conflict('UC071 source jornada cannot be locked');
        return self::courseChangeEvent($web,$edition,$marker);
    }

    private static function assertSourceEvent(PDO $web,array $edition,int $origin):void
    {
        if (getenv('SIF_ENV')!=='development') throw SifException::conflict('UC071 source jornada environment closed');
        $suffix=$web->inTransaction()?' FOR SHARE':'';
        $requests=self::query($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?'.$suffix,
            [$origin])->fetchAll(PDO::FETCH_ASSOC);
        if (count($requests)!==1) throw SifException::unavailable('UC071 source request missing');
        $r=$requests[0];
        $intent=TransitionalCourseChangeEvidenceContext::intent($r,$origin,(string)$r['operation_key'],
            (string)$r['actor'],$r['sif_attempted_at']!==null);
        $d=$intent['input']['draft'];$a=$intent['amounts'];
        $marker=$d['source_event_scope']??null;
        $rows=self::query($web,'SELECT ID,IDPAG,ANY,MES,CURS,PERENNE,GENERAT,CERTIFICAT,`INSC CURS` AS state
            FROM inscripcions WHERE ID=?'.$suffix,[$origin])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||!is_string($marker)||$a['paid']<=0||$a['fee']!==0
            ||($a['adjustment']??null)!==0||$d['price']!==$d['expected'][0])
            throw SifException::conflict('UC071 source jornada not approved');
        $row=$rows[0];
        if ((int)$row['ID']!==$origin||(int)$row['IDPAG']!==(int)$r['source_idpag']
            ||array_map('strval',$edition)!==[(string)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]
            ||(string)$row['GENERAT']!=='0'||!in_array((string)$row['CERTIFICAT'],['','0'],true))
            throw SifException::conflict('UC071 source jornada identity changed');
        if ($row['state']==='C') {
            // Recovery may use the closed row only with the original empty
            // Moodle plan and an actual staged, subsequently closed job.
            $jobs=self::query($web,'SELECT phase,old_idpag,target_id,moodle_plan FROM intra_course_change_2007
                WHERE source_id=?'.$suffix,[$origin])->fetchAll(PDO::FETCH_ASSOC);
            if (count($jobs)!==1||(string)$row['PERENNE']!=='X'
                ||(int)$jobs[0]['old_idpag']!==(int)$r['source_idpag']||(int)$jobs[0]['target_id']<1
                ||!in_array($jobs[0]['phase'],['PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)
                ||json_decode((string)$jobs[0]['moodle_plan'],true,16,JSON_THROW_ON_ERROR)!==[])
                throw SifException::conflict('UC071 source jornada closure not verified');
        } elseif ($row['state']!=='0'||(string)$row['PERENNE']!=='0')
            throw SifException::conflict('UC071 source jornada academic access not verified');
        self::courseChangeSourceEvent($web,$edition,$marker);
    }

    private static function assertEditionNotCancelled(PDO $web,string $scope,?int $changeOrigin=null,bool $sourceSide=false):void
    {
        [$year,$month,$course]=explode(':',$scope,3);
        $rows=self::query($web,'SELECT `ANY`, MES, CURS, ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?'
            .($web->inTransaction()?' FOR SHARE':''),[$year,$month,$course])->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]&&$changeOrigin!==null) {
            if ($sourceSide) {self::assertSourceEvent($web,[(int)$year,$month,$course],$changeOrigin);return;}
            $requests=self::query($web,'SELECT reviewed_input FROM intra_course_change_request_2007 WHERE source_id=?',
                [$changeOrigin])->fetchAll(PDO::FETCH_COLUMN);
            if (count($requests)!==1) throw SifException::unavailable('UC071 request missing');
            $input=json_decode($requests[0],true,16,JSON_THROW_ON_ERROR);
            $t=$input['target']??[];$marker=$input['draft']['event_scope']??null;
            if (!is_string($marker)||[$t['year']??null,$t['month']??null,$t['course']??null]!==[(int)$year,$month,$course]
                ||($input['draft']['paid']??0)<=0) throw SifException::conflict('UC071 jornada not approved');
            self::courseChangeEvent($web,[$year,$month,$course],$marker);
            return;
        }
        if (count($rows)!==1 || !isset($rows[0]['ESTAT'])
            || [(string)$rows[0]['ANY'],(string)$rows[0]['MES'],(string)$rows[0]['CURS']]!==[$year,$month,$course])
            throw SifException::unavailable('CUR010 original edition state unavailable');
        // Preserve every other native payment eligibility decision.
        if ((string)$rows[0]['ESTAT']==='0')
            throw SifException::conflict('CUR010 cancelled edition; reconcile original request');
    }

    /** Two already-staged academic enrollments. Source C on native recovery
     * is permitted; X and cancelled editions remain reserved for CUR010.
     * The owner must bind these identities to its independent approval.
     * This is not the mass-cancellation alternative-course owner. */
    public static function withStagedCourseChange(PDO $sif,PDO $web,int $origin,int $destination,callable $run,bool $allowUsocM=false):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::fenceEnabled()) return $run([]);
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if ($sif===$web || $web->inTransaction() || $origin<1 || $destination<1 || $origin===$destination)
            throw SifException::conflict('CUR010 invalid staged course change scope');
        $load=static function()use($web,$origin,$destination,$allowUsocM):array {
            $result=[];
            foreach ([$origin,$destination] as $id) {
                $rows=self::query($web,'SELECT ID, IDPAG, `ANY`, MES, CURS, `INSC CURS` AS state FROM inscripcions WHERE ID=?',[$id])
                    ->fetchAll(PDO::FETCH_ASSOC);
                if (count($rows)!==1 || (string)$rows[0]['ID']!==(string)$id
                    || (int)$rows[0]['IDPAG']<1 || !in_array($rows[0]['state']??null,$allowUsocM&&$id===$origin?['0','1','C','M']:['0','1','C'],true))
                    throw SifException::conflict('CUR010 staged course change identity unavailable');
                $r=$rows[0];
                $result[$id]=['idpag'=>(int)$r['IDPAG'],'edition'=>[(int)$r['ANY'],(string)$r['MES'],(string)$r['CURS']],
                    'scope'=>(string)$r['ANY'].':'.(string)$r['MES'].':'.(string)$r['CURS']];
            }
            return $result;
        };
        $scope=$load();
        $editions=array_column($scope,'scope');
        return self::withEditions($sif,$editions,static function()use($web,$load,$scope,$editions,$run) {
            $lease=ManualLinkedRuntime::fenceEnabled()?CrossChannelEnrollmentLease::acquire($web,array_keys($scope),array_keys($scope)):null;
            try {
                if ($load()!==$scope) throw SifException::conflict('CUR010 staged course change scope changed');
                self::assertEditionNotCancelled($web,$editions[0],array_key_first($scope),true);
                self::assertEditionNotCancelled($web,$editions[1],array_key_first($scope));
                $lease?->checkpoint();return $run($scope);
            } finally {self::releaseWeb($lease);}
        },$web);
    }

    /** Native private paid UC071 preparation has no destination ID yet.
     * Hold both edition fences and the exact source's SIF channel locks
     * through the native WEB reservation/block/publication callback. The
     * WEB producer separately holds its original (and new target) named lock. */
    public static function withCourseChangePreparation(PDO $sif,PDO $web,array $a,callable $run):mixed
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||$sif===$web||$web->inTransaction())
            throw SifException::conflict('Qualified DEV course change preparation required');
        self::authority($web,ManualLinkedRuntime::schema('web'));
        $id=$a['origin'];$idpag=$a['source_idpag'];
        $editions=[];foreach(['source_edition','target_edition'] as $key){
            $e=$a[$key]??null;
            if(!is_array($e)||!array_is_list($e)||count($e)!==3)throw SifException::conflict('Invalid course change edition');
            $editions[]=implode(':',$e);
        }
        if($editions[0]===$editions[1]||!is_int($id)||$id<1||$id>2147483647)
            throw SifException::conflict('Invalid course change preparation');
        return self::withEditions($sif,$editions,static function()use($sif,$web,$id,$idpag,$editions,$a,$run){
            $names=['SIF.CURS.'.substr(hash('sha256',(string)$id),0,40),'sif:uc014:course:'.$id];$held=[];
            $check=static function()use($sif,$web,$id,$idpag,$editions,$names,$a):void{
                foreach([...$names,...array_map(static fn($e)=>Roots::editionLock($e),$editions)] as $name)
                    if((string)self::query($sif,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$name])->fetchColumn()!=='1')
                        throw SifException::conflict('Course change preparation exclusion lost');
                self::assertEditionNotCancelled($web,$editions[0],$id,true);
                self::assertEditionNotCancelled($web,$editions[1],$id);
                $r=self::query($web,"SELECT ID,IDPAG,ANY,MES,CURS,Grup,usuari FROM inscripcions WHERE ID=?",[$id])->fetch(PDO::FETCH_ASSOC);
                if(!$r||(int)$r['IDPAG']!==$idpag||TransitionalCourseChangeAcademicClosure::sourceIdentity($r)!==$a['source_identity_sha256'])
                    throw SifException::conflict('Course change original enrollment changed');
            };
            try{
                foreach($names as $name){
                    if((string)self::query($sif,'SELECT GET_LOCK(?,0)',[$name])->fetchColumn()!=='1')
                        throw SifException::conflict('Course change source busy');
                    $held[]=$name;
                }
                $check();$result=$run($check);$check();return $result;
            }finally{
                foreach(array_reverse($held) as $name)
                    if((string)self::query($sif,'SELECT RELEASE_LOCK(?)',[$name])->fetchColumn()!=='1')
                        throw new \RuntimeException('Course change preparation exclusion uncertain; reconcile original key');
            }
        },$web);
    }

    /** The native owner reads its durable approval again under its existing
     * transactions. The initial lock selector cannot authorize new editions. */
    public static function assertStagedCourseChangeApproval(PDO $sif,array $scope,array $approval,int $origin,int $destination):void
    {
        foreach ([$origin=>'source_edition',$destination=>'target_edition'] as $id=>$field) {
            $row=$scope[$id]??null;
            if (!is_array($row) || ($approval[$field]??null)!==$row['edition']
                || ($approval['baseline'][$id]['idpag']??null)!==$row['idpag'])
                throw SifException::conflict('CUR010 staged course change approval changed');
            if ((string)self::query($sif,'SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',[Roots::editionLock($row['scope'])])->fetchColumn()!=='1')
                throw SifException::unavailable('CUR010 staged course change edition lock lost');
        }
    }

    /** Select only fiscal identities, never a browser enrollment/edition.
     * The full existing invoice coverage (including zero-value lines) is
     * needed for a shared ordinary receipt and its invoice-wide projection. */
    private static function invoiceDebtCoverage(PDO $sif,array $invoices):array
    {
        $scope=[];$ids=[];
        foreach ($invoices as $invoice) {
            $suffix=$sif->inTransaction()?' FOR UPDATE':'';
            $rows=self::query($sif,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=?'.$suffix,[$invoice])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || strtolower((string)$rows[0]['UUID_FACTURA'])!==strtolower($invoice))
                throw SifException::conflict('CUR010 invoice scope unavailable');
            $course=false;$direct=false;
            foreach (['factura_linia','fact_rels'] as $table) {
                $rows=self::query($sif,'SELECT SOURCE_TYPE,SOURCE_ID FROM '.$table.' WHERE UUID_FACTURA=? ORDER BY ID LIMIT 201'.$suffix,[$invoice])->fetchAll(PDO::FETCH_ASSOC);
                if (count($rows)>200) throw SifException::conflict('CUR010 invoice scope exceeds limit');
                $scope[$invoice][$table]=$rows;
                foreach ($rows as $row) {
                    $type=strtoupper(trim((string)($row['SOURCE_TYPE']??'')));
                    if (in_array($type,['INSCRIPCIO','CURS','COURSE'],true)) $course=true;
                    if ($type!=='INSCRIPCIO') continue;
                    $raw=(string)($row['SOURCE_ID']??'');$id=(int)$raw;
                    if ($id<1 || (string)$id!==$raw) throw SifException::conflict('CUR010 invoice enrollment identity invalid');
                    $direct=true;$ids[$id]=$id;
                }
            }
            if ($course&&!$direct) throw SifException::conflict('CUR010 course invoice has no direct enrollment binding');
        }
        if (count($ids)>200) throw SifException::conflict('CUR010 invoice enrollment coverage exceeds limit');
        ksort($ids,SORT_NUMERIC);
        return ['fiscal'=>$scope,'ids'=>array_values($ids)];
    }

    /** Existing receipt with explicit SIF enrollment coverage. Noncourse
     * invoices retain native authority without a WEB dependency. The writer
     * must call the supplied verification in its own transaction before
     * COMMIT. It locks the original fiscal rows and rechecks the WEB scope.
     * No inference of payer, price, allocation or eligibility from the lock. */
    public static function withInvoiceDebt(PDO $sif,array $invoices,callable $connectWeb,callable $run):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::fenceEnabled()) return $run(static fn()=>null);
        self::authority($sif,ManualLinkedRuntime::schema('sif'));
        if ($sif->inTransaction() || $invoices===[] || count($invoices)>200)
            throw SifException::conflict('CUR010 invoice scope invalid');
        $keys=[];
        foreach($invoices as $invoice) {
            if (!is_string($invoice)||trim($invoice)===''||strlen($invoice)>128)
                throw SifException::validation('CUR010 invoice selector invalid');
            $keys[]=strtolower(trim($invoice));
        }
        $keys=array_values(array_unique($keys));sort($keys,SORT_STRING);
        $fiscal=self::invoiceDebtCoverage($sif,$keys);
        $web=null;$members=[];
        $readMembers=static function()use(&$web,$fiscal):array {
            $out=[];
            foreach($fiscal['ids'] as $id) {
                $rows=self::query($web,'SELECT ID, IDPAG, `ANY`, MES, CURS FROM inscripcions WHERE ID=?',[$id])->fetchAll(PDO::FETCH_ASSOC);
                if(count($rows)!==1 || (string)$rows[0]['ID']!==(string)$id || (int)$rows[0]['IDPAG']<1)
                    throw SifException::conflict('CUR010 invoice enrollment identity unavailable');
                $r=$rows[0];$out[$id]=['idpag'=>(string)$r['IDPAG'],
                    'edition'=>(string)$r['ANY'].':'.(string)$r['MES'].':'.(string)$r['CURS']];
            }
            return $out;
        };
        if ($fiscal['ids']!==[]) {
            $web=$connectWeb();
            if (!$web instanceof PDO || $web===$sif || $web->inTransaction())
                throw SifException::unavailable('CUR010 invoice WEB authority unavailable');
            self::authority($web,ManualLinkedRuntime::schema('web'));
            $members=$readMembers();
        }
        $verify=static function(PDO $tx)use($sif,$keys,$fiscal,$members,$readMembers):void {
            if ($tx!==$sif||!$tx->inTransaction()) throw SifException::conflict('CUR010 invoice verification requires original transaction');
            if (self::invoiceDebtCoverage($tx,$keys)!==$fiscal || $readMembers()!==$members)
                throw SifException::conflict('CUR010 original invoice coverage changed');
            foreach(array_unique(array_column($members,'edition')) as $edition) {
                if ((string)self::query($tx,'SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',[Roots::editionLock($edition)])->fetchColumn()!=='1')
                    throw SifException::unavailable('CUR010 invoice edition lock lost');
            }
        };
        if($members===[]) return $run($verify);
        return self::withEditions($sif,array_column($members,'edition'),
            static function()use($web,$fiscal,$readMembers,$members,$run,$verify) {
                $lease=ManualLinkedRuntime::fenceEnabled()?CrossChannelEnrollmentLease::acquire($web,$fiscal['ids']):null;
                try {
                    if($readMembers()!==$members) throw SifException::conflict('CUR010 original invoice enrollment changed');
                    return $run(static function(PDO $tx)use($verify,$lease):void {
                        $lease?->checkpoint();$verify($tx);$lease?->checkpoint();
                    });
                } finally {self::releaseWeb($lease);}
            },$web);
    }

    /** SIF already resolved an invoice-to-enrollment binding. Unlike a
     * checkout, a legitimate existing debt may survive academic withdrawal.
     * Exclude an ongoing CUR010 root, but do not decide fiscal eligibility or
     * treat historical ESTAT=0 as authority to reject already-issued debt. */
    public static function withExistingDebt(PDO $sif,PDO $web,int $id,int $idpag,callable $run):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::fenceEnabled()) return $run();
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if ($sif===$web || $id<1 || $idpag<1 || $web->inTransaction())
            throw SifException::conflict('CUR010 existing debt scope invalid');
        $scope=self::membership($web,$id,$idpag,true);
        return self::withEditions($sif,[$scope],static function()use($web,$id,$idpag,$scope,$run) {
            $lease=ManualLinkedRuntime::fenceEnabled()?CrossChannelEnrollmentLease::acquire($web,[$id]):null;
            try {
                if (self::membership($web,$id,$idpag,true)!==$scope)
                    throw SifException::conflict('CUR010 existing debt enrollment edition changed');
                $lease?->checkpoint();return $run();
            } finally {self::releaseWeb($lease);}
        },$web);
    }

    /** Existing native lifecycle writer: derive the edition and IDPAG from
     * the physical WEB row, never from browser course fields. Complete
     * owner call runs inside the existing SIF edition and enrollment lock.
     * With the DEV fence OFF keep the prior native behavior. */
    public static function withCurrentEnrollment(PDO $sif,PDO $web,int $id,?int $expectedIdpag,callable $run):mixed
    {
        if (getenv('SIF_ENV')!=='development' || !ManualLinkedRuntime::fenceRequested()) return $run();
        ManualLinkedRuntime::assertCoherentFence();
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if ($sif===$web || $id<1 || $web->inTransaction()) throw SifException::conflict('CUR010 invalid native enrollment');
        $rows=self::query($web,'SELECT ID,IDPAG,`ANY`,MES,CURS FROM inscripcions WHERE ID=? LIMIT 2',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $row=$rows[0]??null;
        $idpag=(int)($row['IDPAG']??0);
        if (count($rows)!==1 || (string)($row['ID']??'')!==(string)$id || $idpag<1
            || (string)$idpag!==(string)$row['IDPAG'] || ($expectedIdpag!==null && $expectedIdpag!==$idpag))
            throw SifException::conflict('CUR010 original native enrollment identity changed');
        return self::withEnrollment($sif,$web,$id,$idpag,$row,$run);
    }

    /** Secretary validation can precede the assignment of IDPAG. Guard the
     * exact enrollment and edition without inventing a receipt identifier.
     * Enforce the identical edition and WEB lifecycle locks as paid writers. */
    public static function withPendingEnrollment(PDO $sif,PDO $web,int $id,callable $run):mixed
    {
        if (getenv('SIF_ENV')!=='development' || !ManualLinkedRuntime::fenceRequested()) return $run();
        ManualLinkedRuntime::assertCoherentFence();
        self::authority($web,ManualLinkedRuntime::schema('web'));
        if ($sif===$web || $id<1 || $web->inTransaction()) throw SifException::conflict('CUR010 invalid pending enrollment');
        $read=static function()use($web,$id):array {
            $rows=self::query($web,'SELECT ID,IDPAG,`ANY`,MES,CURS,`INSC CURS` AS state FROM inscripcions WHERE ID=? LIMIT 2',[$id])
                ->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1 || (string)$rows[0]['ID']!==(string)$id || ($rows[0]['state']??null)==='X')
                throw SifException::conflict('CUR010 pending enrollment identity changed');
            return $rows[0];
        };
        $before=$read();
        $scope=(string)$before['ANY'].':'.(string)$before['MES'].':'.(string)$before['CURS'];
        return self::withEditions($sif,[$scope],static function()use($web,$id,$scope,$read,$before,$run){
            $lease=ManualLinkedRuntime::fenceEnabled()?CrossChannelEnrollmentLease::acquire($web,[$id]):null;
            try {
                if($read()!==$before) throw SifException::conflict('CUR010 pending enrollment changed under lease');
                self::assertEditionNotCancelled($web,$scope);
                $lease?->checkpoint();
                return $run();
            } finally {self::releaseWeb($lease);}
        },$web);
    }

    /** Hold the edition lock through the existing owner's intent/settlement.
     * expected is from the trusted owner context (never request data). */
    public static function withEnrollment(PDO $sif,PDO $web,int $id,int $idpag,array $expected,callable $run,bool $allowWithdrawn=false):mixed
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::fenceEnabled()) return $run();
        if ($sif===$web || $id<1 || $idpag<1) throw SifException::conflict('CUR010 original enrollment scope invalid');
        self::authority($web,ManualLinkedRuntime::schema('web'));
        try {$scope=self::membership($web,$id,$idpag,$allowWithdrawn);}
        catch (\PDOException) {throw SifException::unavailable('CUR010 original enrollment lookup unavailable');}
        if ($scope!==(string)($expected['ANY']??'').':'.(string)($expected['MES']??'').':'.(string)($expected['CURS']??''))
            throw SifException::conflict('CUR010 original enrollment edition changed');
        return self::withEditions($sif,[$scope],static function()use($web,$id,$idpag,$scope,$run,$allowWithdrawn) {
            $lease=ManualLinkedRuntime::fenceEnabled()?CrossChannelEnrollmentLease::acquire($web,[$id]):null;
            try {
                if (self::membership($web,$id,$idpag,$allowWithdrawn)!==$scope)
                    throw SifException::conflict('CUR010 original enrollment edition changed');
                self::assertEditionNotCancelled($web,$scope);
                $lease?->checkpoint();return $run();
            } finally {self::releaseWeb($lease);}
        },$web);
    }
}
