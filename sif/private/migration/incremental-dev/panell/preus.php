<?php
declare(strict_types=1);
function pricing(PDO $d,array $job,bool $write,bool $productionInitial=false):void{
    $students=array_column($job['students'],null,'ID');$p=$job['pricing'];$id=(int)$p['idpag'];
    $all=rows($d,'SELECT * FROM inscripcions WHERE IDPAG=? ORDER BY ID FOR UPDATE',[$id]);
    guard($id>0&&count($all)===count($students)&&count($students)===count($p['members']),'GROUP_SIZE');
    $courses=[];$total=0;$members=array_column($p['members'],null,'student');
    foreach($all as $s){
        $n=(int)$s['ID'];guard(isset($members[$n],$students[$n])&&matches($s,$students[$n]),'MEMBER_DRIFT');
        $m=$members[$n];
        // Initial production documents are pinned to GESTIO's original WEB catalog;
        // the incremental DEV plan retains its existing catalog contract.
        $sql=$productionInitial
            ?'SELECT ID_CURS AS id_Curs,HORES,ID_PREU FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE'
            :'SELECT id_Curs,HORES,ID_PREU FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE';
        $course=single($d,$sql,[$s['ANY'],$s['MES'],$s['CURS']]);
        $courses[]=$course['id_Curs'];
        $base=cents($m['base']);$discount=cents($m['discount']);$net=cents($s['A_PAGAR']);$total+=$net;
        guard($base>=0&&$discount>=0&&$net>=0&&$base-$discount===$net,'PRICE_TOTAL');
        $t='course_enrollment_pricing_snapshot';
        $data=['ID_INSC'=>$n,'IDPAG'=>$id,'BASE_AMOUNT'=>$m['base'],'DISCOUNT_AMOUNT'=>$m['discount'],'NET_AMOUNT'=>$s['A_PAGAR']];
        if(isset($m['affiliate'])){
            $t='usoc_affiliate_enrollment_price_snapshot';
            guard((int)$s['TIPUS_DESC']===4&&($s['USOC_PAYMENT_MODEL']??'')!=='ENTITY_FINANCING','USOC_MODEL');
            single($d,'SELECT ID FROM descomptes WHERE ID=? AND TIPUS=4 AND ID_PREU=?',[$m['affiliate'],$course['ID_PREU']]);
            $data+=['ID_PREU'=>$course['ID_PREU'],'COURSE_YEAR'=>$s['ANY'],'COURSE_MONTH'=>$s['MES'],'COURSE_CODE'=>$s['CURS'],'COURSE_HOURS'=>$course['HORES'],'DISCOUNT_REF_ID'=>$m['affiliate']];
        }else{
            if(isset($m['promotion']))single($d,'SELECT ID FROM promocions WHERE ID=? AND CODI_DESCOMPTE=?',[$m['promotion'],$m['code']]);
            $data+=['DISCOUNT_KIND'=>$m['kind'],'DISCOUNT_CODE'=>$m['code'],'DISCOUNT_MODE'=>$m['mode'],'DISCOUNT_PCT'=>$m['pct']??null,'PROMOTION_REF_ID'=>$m['promotion']??null];
        }
        schema($d,$t);
        $sql='SELECT * FROM '.ident($t).' WHERE ID_INSC=? FOR UPDATE';
        $old=rows($d,$sql,[$n]);
        if(!$old&&$write){insertRow($d,$t,$data);$old=rows($d,$sql,[$n]);}
        if($old||$write)guard(count($old)===1&&matches($old[0],$data),'SNAPSHOT_CONFLICT');
    }
    guard($total===cents($p['total']),'GROUP_NET');
    if($p['type']==='PACK'){
        $pack=array_column(rows($d,'SELECT ID_CURS FROM packs WHERE ID_PACK=? ORDER BY ID_CURS FOR UPDATE',[$p['pack']]),'ID_CURS');
        sort($pack);sort($courses);guard($pack===$courses,'PACK_CONTENT');
    }elseif($p['type']==='GRUP'){
        $payer=single($d,'SELECT ID,DNI FROM respGrups WHERE IDPAG=? FOR UPDATE',[$id]);
        guard((int)$payer['ID']===(int)$p['payer']&&trim($payer['DNI'])!=='','GROUP_PAYER');
    }else guard($p['type']==='CURS'&&count($all)===1,'COURSE_COUNT');
}
