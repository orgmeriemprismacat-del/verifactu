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
        $filter=$operational?" AND `INSC CURS` IN ('0','1')":'';
        $rows=self::read($d,'SELECT DISTINCT IDPAG FROM inscripcions WHERE IDPAG>? AND '.self::PACK_FILTER.$filter.' ORDER BY IDPAG LIMIT '.($operational?50:PackFinalPlan::PAGE),[$cursor]);
        return array_map(static fn(array $r):int=>PackFinalPlan::id($r['IDPAG']),$rows);
    }
    static function noKey(PDO $d,bool $operational=false):int{
        $filter=$operational?" AND `INSC CURS` IN ('0','1')":'';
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
    static function catalog(PDO $d,array $members):array{
        $bases=[];$courses=[];$courseKeys=[];$markers=[];
        foreach($members as $id=>$row){
            $c=self::read($d,'SELECT ID_CURS,ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? ORDER BY ID_CURS LIMIT 2',[$row['ANY'],$row['MES'],$row['CURS']]);
            PackFinalPlan::check(count($c)===1&&is_string($c[0]['ID_CURS'])&&$c[0]['ID_CURS']!==''&&is_numeric($c[0]['HORES'])&&(int)$c[0]['HORES']>0,'COURSE_NOT_UNIQUE');
            $course=$c[0];$cid=$course['ID_CURS'];
            PackFinalPlan::check(!in_array($cid,$courseKeys,true),'DUPLICATED_COURSE');
            $courseKeys[]=$cid;
            $p=self::price($d,$course['ID_PREU'],$row['DATA_INSC']);
            $bases[$id]=$p['cents'];$courses[$id]=['course'=>$course,'original_tariff'=>$p];
            $m=PackFinalPlan::marker($row);if($m!==null)$markers[$m]=true;
        }
        PackFinalPlan::check(count($markers)<=1,'PACK_MARKER_AMBIGUOUS');
        sort($courseKeys,SORT_STRING);
        // Current catalogue is only evidence if it matches all historical
        // enrollment editions exactly, including no extra/duplicated component.
        if($markers)$ids=array_keys($markers);
        else {
            $c=self::read($d,'SELECT DISTINCT ID_PACK FROM packs WHERE ID_CURS=? ORDER BY ID_PACK LIMIT 31',[$courseKeys[0]]);
            PackFinalPlan::check(count($c)<=30,'PACK_CATALOG_SCOPE_TOO_LARGE');
            $ids=array_map(static fn(array $r):int=>PackFinalPlan::id($r['ID_PACK']),$c);
        }
        $hits=[];
        foreach($ids as $id){
            $comp=self::read($d,'SELECT ID_CURS FROM packs WHERE ID_PACK=? ORDER BY ID_CURS LIMIT 201',[$id]);
            $keys=array_column($comp,'ID_CURS');sort($keys,SORT_STRING);
            if($keys!==$courseKeys)continue;
            $hits[]=$id;
            if(count($hits)>1)break;
        }
        PackFinalPlan::check(count($hits)===1,'PACK_COMPOSITION_NOT_UNIQUE');
        $pack=$hits[0];$info=self::read($d,'SELECT ID_PACK,ID_PREU FROM info_pack WHERE ID_PACK=? ORDER BY ID LIMIT 2',[$pack]);
        PackFinalPlan::check(count($info)===1,'PACK_TARIFF_NOT_UNIQUE');
        $packTariff=null;
        foreach($members as $r){
            $price=self::price($d,$info[0]['ID_PREU'],$r['DATA_INSC']);
            if($packTariff===null)$packTariff=$price;
            PackFinalPlan::check($packTariff===$price,'PACK_TARIFF_CHANGED_WITHIN_COHORT');
        }
        return ['pack_id'=>$pack,'pack_tariff'=>$packTariff,'courses'=>$courses,'bases'=>$bases];
    }
    static function evidence(PDO $sif,array $ids,int $idpag):array{
        $ph=implode(',',array_fill(0,count($ids),'?'));
        $queries=[
            'sif_relations'=>["SELECT COUNT(*) n FROM fact_rels WHERE UPPER(SOURCE_TYPE) IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID IN ($ph)",$ids],
            'sif_funds'=>["SELECT COUNT(*) n FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN IN ($ph) OR ID_INSC_DESTI IN ($ph)",array_merge($ids,$ids)],
            'sif_redsys_intents'=>['SELECT COUNT(*) n FROM redsys_payment_intent WHERE IDPAG=?',[$idpag]],
        ];
        $r=[];foreach($queries as $key=>[$q,$args])$r[$key]=(int)self::read($sif,$q,$args)[0]['n'];
        return $r;
    }
    static function inspect(array $db,int $idpag,array $feeConfig):array{
        $g=self::cohort($db['gestio'],$idpag);$w=self::cohort($db['web'],$idpag);
        // D is explicitly ignored in the economic comparison and digest.
        $keep=static fn(array $rows):array=>array_values(array_filter($rows,static fn(array $r):bool=>PackFinalPlan::state($r)!=='D'));
        $digest=PackFinalPlan::hash([$keep($g),$keep($w)]);
        $result=['idpag'=>$idpag,'observed_sha256'=>$digest,'source_rows'=>count($g),'target_rows'=>count($w),'apply_authorized'=>false];
        try{
            $scope=PackFinalPlan::scope($g,$w);$result['ignored_d_source']=$scope['source_d'];$result['ignored_d_target']=$scope['target_d'];
            if($scope['status']!=='ACTIVE')return $result+['status'=>$scope['status']];
            $rows=$scope['rows'];$legacy=self::catalog($db['gestio'],$rows);$current=self::catalog($db['web'],$rows);
            PackFinalPlan::check($legacy===$current,'HISTORICAL_CATALOG_DRIFT');
            $fees=[];
            foreach($rows as $id=>$r){
                if(isset($feeConfig[$id])){
                    $f=$feeConfig[$id];
                    PackFinalPlan::check(is_array($f)&&($f['idpag']??null)===$idpag&&($f['before_a_pagar']??null)===$r['A_PAGAR'],'FEE_EVIDENCE_PRECONDITION');
                    $fees[$id]=PackFinalPlan::cents($f['fee']??null);
                }
            }
            $ev=self::evidence($db['factures'],array_keys($rows),$idpag);
            $result['pack_id']=$legacy['pack_id'];$result['historical_catalog_sha256']=PackFinalPlan::hash($legacy);
            $result['tariff_evidence']=['pack'=>$legacy['pack_tariff'],'courses'=>$legacy['courses']];
            return $result+PackFinalPlan::propose($rows,$legacy['bases'],$legacy['pack_tariff']['cents'],$fees,$ev);
        }catch(DomainException $e){
            // Do not swallow SQL/runtime failures as business exclusions.
            return $result+['status'=>'REVIEW','code'=>$e->getMessage()];
        }
    }
}
