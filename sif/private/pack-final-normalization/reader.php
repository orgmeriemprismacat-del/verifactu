<?php
declare(strict_types=1);
require_once __DIR__.'/plan.php';

/** Fixed SELECTs using existing final-audit pinned READ ONLY connections. */
final class PackFinalReader
{
    const COLUMNS = 'ID,IDPAG,`ANY`,MES,CURS,DATA_INSC,DNI,TIPUS_INSC,`INSC CURS` AS STATE,A_PAGAR,PAGAMENT,FACTURA_RELACIONADA,`DATA PAG` AS DATA_PAG,FRACCIONAT,OBSERVACIONS,CASE WHEN forma_pagament IS NOT NULL AND TRIM(forma_pagament)<>\'\' THEN 1 ELSE 0 END AS FORMA_PAGAMENT_PRESENT';
    const PACK_FILTER = "(UPPER(TIPUS_INSC)='P' OR OBSERVACIONS LIKE '%PACK|%')";
    static function read(PDO $d,string $sql,array $args=[]):array {
        PackFinalPlan::check($d->inTransaction(),'PACK_READ_TRANSACTION');
        MigrationLiveAnalysis::readSql($sql);
        $q=$d->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $rows;
    }
    static function census(PDO $d,int $cursor,bool $operational=false):array{
        $filter=$operational?" AND `INSC CURS` IN ('0','1','M')":'';
        $rows=self::read($d,'SELECT DISTINCT IDPAG FROM inscripcions WHERE IDPAG>? AND '.self::PACK_FILTER.$filter.' ORDER BY IDPAG LIMIT '.($operational?50:PackFinalPlan::PAGE),[$cursor]);
        return array_map(static fn(array $r):int=>PackFinalPlan::id($r['IDPAG']),$rows);
    }
    /** Exact union of the initial operational universe, bounded and private.
     * It is a progress baseline only, not a seal or an APPLY authorization. */
    static function volume(array $db):?int{
        $ids=[];
        foreach(['gestio','web'] as $name){
            $rows=self::read($db[$name],"SELECT DISTINCT IDPAG FROM inscripcions WHERE IDPAG>0 AND ".self::PACK_FILTER." AND `INSC CURS` IN ('0','1','M') ORDER BY IDPAG LIMIT 20001");
            if(count($rows)>20000)return null;
            foreach($rows as $r)$ids[PackFinalPlan::id($r['IDPAG'])]=true;
        }
        return count($ids);
    }
    static function noKey(PDO $d,bool $operational=false):int{
        $filter=$operational?" AND `INSC CURS` IN ('0','1','M')":'';
        return (int)self::read($d,'SELECT COUNT(*) AS n FROM inscripcions WHERE (IDPAG IS NULL OR IDPAG<=0) AND (`INSC CURS` IS NULL OR UPPER(`INSC CURS`)<>\'D\') AND '.self::PACK_FILTER.$filter)[0]['n'];
    }
    static function cohort(PDO $d,int $idpag):array{
        return self::read($d,'SELECT '.self::COLUMNS.' FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT '.(PackFinalPlan::MAX_MEMBERS+1),[$idpag]);
    }
    static function price(PDO $d,mixed $id,mixed $date):array{
        PackFinalPlan::id($id);
        PackFinalPlan::check(is_string($date)&&preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$date)===1,'ENROLLMENT_DATE_INVALID');
        $rows=self::read($d,'SELECT ID,IMPORT,DATAI,DATAF FROM preu WHERE ID=? AND DATAI<=? AND (DATAF IS NULL OR DATAF>=?) ORDER BY DATAI LIMIT 2',[$id,$date,$date]);
        PackFinalPlan::check(count($rows)===1,'HISTORICAL_TARIFF_NOT_UNIQUE');
        $r=$rows[0];$r['cents']=PackFinalPlan::cents($r['IMPORT']);
        PackFinalPlan::check($r['cents']>0,'HISTORICAL_TARIFF_INVALID');
        return $r;
    }
    /** The WEB enrollment SQL uses the published edition set, not every
     * historical row of packs. Exact raw sets can establish original
     * identity; for a new operational repartition the enrolled cohort must
     * additionally equal the published checkout set. A subset never suffices. */
    static function composition(array $wanted,array $all,array $published,bool $requireCurrent=false):?string{
        sort($wanted,SORT_STRING);sort($all,SORT_STRING);sort($published,SORT_STRING);
        PackFinalPlan::check(count($wanted)>=2&&count($wanted)===count(array_unique($wanted)),'DUPLICATED_COURSE');
        if(!$requireCurrent&&$all===$wanted)return 'EXACT_CATALOG';
        if($published!==$wanted)return null;
        $counts=array_count_values($all);
        foreach($wanted as $id)if(($counts[$id]??0)!==1)return null;
        return 'EXACT_PUBLISHED_CHECKOUT';
    }
    /** Compare financial facts, not irrelevant display metadata or tariff
     * row IDs. Both catalogues must independently prove the same exact pack,
     * edition IDs and original individual/pack amounts at enrollment dates.
     * Retain both complete fingerprints so drift before APPLY is detected. */
    static function equivalent(array $legacy,array $current,bool $operational=true):bool{
        if(!$operational)return $legacy===$current;
        if($legacy['pack_id']!==$current['pack_id']||$legacy['bases']!==$current['bases']
            ||$legacy['pack_tariff']['cents']!==$current['pack_tariff']['cents'])return false;
        $ids=static fn(array $p):array=>array_map(fn($v)=>(string)$v['course']['ID_CURS'],$p['courses']);
        return $ids($legacy)===$ids($current);
    }
    static function catalog(PDO $d,array $members,bool $operational=false):array{
        $bases=[];$courses=[];$courseKeys=[];$markers=[];
        foreach($members as $id=>$row){
            $c=self::read($d,'SELECT ID_CURS,ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? ORDER BY ID_CURS LIMIT 2',[$row['ANY'],$row['MES'],$row['CURS']]);
            PackFinalPlan::check(count($c)===1&&(is_string($c[0]['ID_CURS'])||is_int($c[0]['ID_CURS']))&&(string)$c[0]['ID_CURS']!==''&&is_numeric($c[0]['HORES'])&&(int)$c[0]['HORES']>0,'COURSE_NOT_UNIQUE');
            $course=$c[0];$cid=(string)$course['ID_CURS'];
            PackFinalPlan::check(!in_array($cid,$courseKeys,true),'DUPLICATED_COURSE');
            $courseKeys[]=$cid;
            $p=self::price($d,$course['ID_PREU'],$row['DATA_INSC']);
            $bases[$id]=$p['cents'];$courses[$id]=['course'=>$course,'original_tariff'=>$p,'enrolled_at'=>$row['DATA_INSC']];
            $m=PackFinalPlan::marker($row);if($m!==null)$markers[$m]=true;
        }
        PackFinalPlan::check(count($markers)<=1,'PACK_MARKER_AMBIGUOUS');
        sort($courseKeys,SORT_STRING);
        if($markers)$ids=array_keys($markers);
        else {
            // Find the intersection of all enrolled edition IDs, not every
            // pack ever associated with the first edition. Bound ambiguity.
            $ph=implode(',',array_fill(0,count($courseKeys),'?'));
            $c=self::read($d,'SELECT ID_PACK FROM packs WHERE ID_CURS IN ('.$ph.') GROUP BY ID_PACK HAVING COUNT(DISTINCT ID_CURS)=? ORDER BY ID_PACK LIMIT 101',[...$courseKeys,(string)count($courseKeys)]);
            PackFinalPlan::check(count($c)<=100,'PACK_CATALOG_SCOPE_TOO_LARGE');
            $ids=array_map(static fn(array $r):int=>PackFinalPlan::id($r['ID_PACK']),$c);
        }
        $hits=[];
        foreach($ids as $id){
            $comp=self::read($d,'SELECT ID_CURS FROM packs WHERE ID_PACK=? ORDER BY ID_CURS LIMIT 2001',[$id]);
            PackFinalPlan::check(count($comp)<=2000,'PACK_CATALOG_SCOPE_TOO_LARGE');
            $all=array_map('strval',array_column($comp,'ID_CURS'));sort($all,SORT_STRING);
            // Exact checkout visibility predicate from enviarInscripcioPack.php.
            // In A the pack must still be offered with the exact enrolled
            // composition, even if the raw historical catalogue is exact.
            // PUBLIC is a conservative eligibility gate, never price evidence.
            $published=[];
            if($operational){
                $rows=self::read($d,"SELECT p.ID_CURS FROM packs p JOIN curs c ON p.ID_CURS=c.ID_CURS JOIN informacio i ON c.CURS=i.CODI_CURS WHERE p.ID_PACK=? AND p.PUBLIC=1 AND c.PUBLIC=1 AND c.CURS<>'PROVA' AND c.CURS NOT LIKE '%0%' AND c.ESTAT<>'0' AND i.ESTAT=1 AND c.CURS NOT LIKE '%JOR%' ORDER BY p.ID_CURS LIMIT 201",[$id]);
                PackFinalPlan::check(count($rows)<=200,'PACK_CATALOG_SCOPE_TOO_LARGE');
                $published=array_map('strval',array_column($rows,'ID_CURS'));
            }
            // First resolve original identity. Do not select a currently
            // offered pack over a different, archived exact match.
            $mode=self::composition($courseKeys,$all,$published);
            if($mode===null)continue;
            $hits[]=['id'=>$id,'mode'=>$mode,'all'=>$all,'published'=>$published];
            if(count($hits)>1)break;
        }
        PackFinalPlan::check(count($hits)>0,'PACK_COMPOSITION_NO_EXACT_MATCH');
        PackFinalPlan::check(count($hits)===1,'PACK_COMPOSITION_AMBIGUOUS');
        $hit=$hits[0];
        if($operational){
            $mode=self::composition($courseKeys,$hit['all'],$hit['published'],true);
            PackFinalPlan::check($mode==='EXACT_PUBLISHED_CHECKOUT','PACK_NOT_CURRENTLY_OFFERED');
            $hit['mode']=$mode;
        }
        $pack=$hit['id'];$info=self::read($d,'SELECT ID_PACK,ID_PREU FROM info_pack WHERE ID_PACK=? ORDER BY ID LIMIT 2',[$pack]);
        PackFinalPlan::check(count($info)===1,'PACK_TARIFF_NOT_UNIQUE');
        $packTariff=null;$packPrices=[];
        foreach($members as $id=>$r){
            $price=self::price($d,$info[0]['ID_PREU'],$r['DATA_INSC']);
            if($packTariff===null)$packTariff=$price;
            // Each original date independently has exactly one historical
            // tariff; different amount across members is never normalized.
            PackFinalPlan::check($operational?$packTariff['cents']===$price['cents']:$packTariff===$price,'PACK_TARIFF_CHANGED_WITHIN_COHORT');
            $packPrices[$id]=$price;
        }
        return ['pack_id'=>$pack,'pack_tariff'=>$packTariff,'pack_tariffs'=>$packPrices,'courses'=>$courses,'bases'=>$bases,'composition'=>$hit];
    }
    static function evidence(PDO $sif,array $ids,int $idpag,bool $operational=false):array{
        $ph=implode(',',array_fill(0,count($ids),'?'));
        $queries=[
            'sif_relations'=>["SELECT COUNT(*) n FROM fact_rels WHERE UPPER(SOURCE_TYPE) IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID IN ($ph)",$ids],
            'sif_funds'=>["SELECT COUNT(*) n FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN IN ($ph) OR ID_INSC_DESTI IN ($ph)",array_merge($ids,$ids)],
            'sif_redsys_intents'=>['SELECT COUNT(*) n FROM redsys_payment_intent WHERE IDPAG=?',[$idpag]],
        ];
        if($operational)foreach(['fact_rels','payment_transaction','redsys_notifications'] as $table)
            $queries['direct_'.$table]=['SELECT COUNT(*) n FROM '.$table.' WHERE IDPAG=?',[$idpag]];
        $r=[];foreach($queries as $key=>[$q,$args])$r[$key]=(int)self::read($sif,$q,$args)[0]['n'];
        return $r;
    }
    static function inspect(array $db,int $idpag,array $feeConfig,bool $operational=false):array{
        $g=self::cohort($db['gestio'],$idpag);$w=self::cohort($db['web'],$idpag);
        // D is explicitly ignored in the economic comparison and digest.
        $keep=static fn(array $rows):array=>array_values(array_filter($rows,static fn(array $r):bool=>PackFinalPlan::state($r)!=='D'));
        $digest=PackFinalPlan::hash([$keep($g),$keep($w)]);
        $result=['idpag'=>$idpag,'observed_sha256'=>$digest,'source_rows'=>count($g),'target_rows'=>count($w),'apply_authorized'=>false];
        try{
            $scope=PackFinalPlan::scope($g,$w,$operational);$result['ignored_d_source']=$scope['source_d'];$result['ignored_d_target']=$scope['target_d'];
            if($scope['status']!=='ACTIVE')return $result+['status'=>$scope['status']];
            $rows=$scope['rows'];$history=$scope['history_ids'];
            $result['operational']=$operational;$result['history_ids']=$history;$result['active_members']=count($rows);
            if($operational){
                $snapshot=PackFinalPlan::snapshotStatus($rows);
                if($snapshot!==null)return $result+$snapshot;
                foreach($keep($g) as $r)PackFinalPlan::check(PackFinalPlan::noLegacyPayment($r)&&!PackFinalPlan::feeMarker($r),'OPERATIONAL_PACK_LEGACY_EVIDENCE');
            }
            $legacy=self::catalog($db['gestio'],$rows,$operational);$current=self::catalog($db['web'],$rows,$operational);
            PackFinalPlan::check(self::equivalent($legacy,$current,$operational),'HISTORICAL_CATALOG_DRIFT');
            $fees=[];
            foreach($rows as $id=>$r){
                if(isset($feeConfig[$id])){
                    $f=$feeConfig[$id];
                    PackFinalPlan::check(is_array($f)&&($f['idpag']??null)===$idpag&&($f['before_a_pagar']??null)===$r['A_PAGAR'],'FEE_EVIDENCE_PRECONDITION');
                    $fees[$id]=PackFinalPlan::cents($f['fee']??null);
                }
            }
            $ev=self::evidence($db['factures'],array_merge(array_keys($rows),$history),$idpag,$operational);
            $result['pack_id']=$legacy['pack_id'];$result['historical_catalog_sha256']=PackFinalPlan::hash([$legacy,$current]);
            $result['composition_evidence']=['gestio'=>$legacy['composition']['mode'],'web'=>$current['composition']['mode']];
            $result['tariff_evidence']=['pack'=>$legacy['pack_tariff'],'courses'=>$legacy['courses']];
            return $result+PackFinalPlan::propose($rows,$legacy['bases'],$legacy['pack_tariff']['cents'],$fees,$ev);
        }catch(DomainException $e){
            // Do not swallow SQL/runtime failures as business exclusions.
            return $result+['status'=>$operational&&$e->getMessage()==='PACK_NOT_CURRENTLY_OFFERED'?'DEFERRED_INACTIVE_PACK':'REVIEW','code'=>$e->getMessage()];
        }
    }
}

