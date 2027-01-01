<?php
declare(strict_types=1);
final class DevHistoricalGraphExport
{
    static function seeds(array $m):array{return ['historical_invoice_legacy_coverage',...array_values(array_intersect(DevHistoricalGraph::ROOTS,array_keys($m)))];}
    static function query(PDO $d,array $m,string $t,?string $cursor):array{
        $pk=$m[$t]['keys']['PRIMARY'];DevHistoricalGraph::need(count($pk)===1,'GRAPH_SEED_PK');
        $col=DevHistoricalGraph::q($pk[0]);$w=[];$a=[];
        if($t==='historical_invoice_legacy_coverage')$w[]="SOURCE_TYPE='HISTORIC_WEB_FACTURES'";
        if($cursor!==null){$w[]=$col.' > ?';$a[]=$cursor;}
        return DevHistoricalGraph::read($d,'SELECT * FROM '.DevHistoricalGraph::q($t).($w?' WHERE '.implode(' AND ',$w):'').' ORDER BY '.$col.' LIMIT 250',$a);
    }
    static function counts(PDO $d,array $m):array{
        $out=[];foreach(self::seeds($m) as $t)$out[$t]=(int)$d->query('SELECT COUNT(*) FROM '.DevHistoricalGraph::q($t).($t==='historical_invoice_legacy_coverage'?" WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'":''))->fetchColumn();return $out;
    }
    static function priority(PDO $g,array $e):bool{
        foreach($e['originals'] as $r){
            if(empty($r['factura_relacionada']))continue;
            $a=DevHistoricalGraph::read($g,"SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? AND (DATA_BAIXA IS NULL OR CAST(DATA_BAIXA AS CHAR) IN ('','0000-00-00','0000-00-00 00:00:00')) AND (A_PAGAR>PAGAMENT OR `ANY`>=2026) LIMIT 1",[$r['factura_relacionada']]);
            if($a)return true;
        }
        foreach($e['members'] as $r)if(DevHistoricalGraph::read($g,"SELECT ID FROM inscripcions WHERE ID=? AND (DATA_BAIXA IS NULL OR CAST(DATA_BAIXA AS CHAR) IN ('','0000-00-00','0000-00-00 00:00:00')) AND (A_PAGAR>PAGAMENT OR `ANY`>=2026) LIMIT 1",[$r['ID']]))return true;
        return false;
    }
    static function tick(array $db,array $m,string $dir,array &$s,int $seconds):void{
        $d=$db['sif_dev'];$g=$db['gestio_dev'];$w=$db['web_dev'];$seeds=self::seeds($m);$start=microtime(true);$page=[];
        while(!$s['finished']&&microtime(true)-$start<$seconds){
            if($s['table']===count($seeds)){
                DevHistoricalGraph::need($s['processed']===array_sum($s['counts']),'GRAPH_SOURCE_COUNT_CHANGED');
                if($s['pass']===1){$s['first']=$s['digest'];$s['pass']=2;$s['table']=0;$s['cursor']=null;$s['processed']=0;$s['seen']=[];$s['digest']=str_repeat('0',64);continue;}
                DevHistoricalGraph::need($s['first']===$s['digest'],'GRAPH_SOURCE_CHANGED_NEW_RUN');
                // The component artifacts (not the checkpoint) are transferred.
                usort($s['components'],static fn($a,$b)=>[$b['priority'],$a['sha']]<=>[$a['priority'],$b['sha']]);
                $s['manifest']=EconomicFinalFiles::save($dir,['format'=>DevHistoricalGraph::FORMAT,'environment'=>'development','run'=>$s['run'],'cutoff'=>DevHistoricalGraph::CUT,'stable_two_passes'=>true,'schema'=>$m,'components'=>$s['components'],'occupied'=>$s['occupied'],'orphan_idpags'=>array_keys($s['orphans']),'unresolved_scope'=>$s['unresolved_scope'],'holds'=>$s['holds'],'counts'=>$s['counts'],'digest'=>$s['digest'],'database_writes'=>0,'flags_changed'=>0]);
                $s['finished']=true;break;
            }
            $t=$seeds[$s['table']];if(!$page)$page=self::query($d,$m,$t,$s['cursor']);$rr=$page?[array_shift($page)]:[];
            if(!$rr){$s['table']++;$s['cursor']=null;continue;}
            $r=$rr[0];$s['cursor']=$r[$m[$t]['keys']['PRIMARY'][0]];$s['processed']++;
            $key=DevHistoricalGraph::key($t,$r,$m);
            if(isset($s['seen'][$key]))continue;
            $graph=null;$hold=null;$priority=false;$e=null;$diag=null;
            try{
                $graph=DevHistoricalGraph::closure($d,$m,$t,$r,$diag);
                $e=DevHistoricalGraph::evidence($d,$g,$w,$graph,$m);$graph['evidence']=$e;
                // Document-only components with no extra nodes are existing
                // documentary work: do not schedule them for economic APPLY.
                $useful=false;foreach($graph['rows'] as $n)if(!in_array($n['table'],DevHistoricalGraph::DOC,true))$useful=true;
                $priority=self::priority($g,$e);
            }catch(DomainException $ex){$hold=$ex->getMessage();$useful=false;}
            $keys=$graph?array_keys($graph['rows']):[$key];
            foreach($keys as $k){$kt=explode(':',$k,2)[0];if(in_array($kt,$seeds,true))$s['seen'][$k]=true;}
            $s['digest']=DevHistoricalGraph::hash([$s['digest'],$key,$graph===null?$r:DevHistoricalGraph::hash($graph),$hold,$priority]);
            if($s['pass']!==1)continue;
            $s['max_component_rows']=max($s['max_component_rows']??0,$diag['rows']??0);
            if($hold===null&&$useful)$s['transferable_components']=($s['transferable_components']??0)+1;
            if($hold!==null&&in_array($hold,['GRAPH_COMPONENT_LIMIT','GRAPH_COMPONENT_BUDGET','GRAPH_FANOUT'],true)){
                $edge=$diag['edge']??'UNKNOWN';$s['hold_edges'][$edge]=($s['hold_edges'][$edge]??0)+1;
            }
            if($hold!==null){
                $s['holds'][$hold]=($s['holds'][$hold]??0)+1;
                // Even a held graph occupies its historical originals. Only
                // exclude a positively nonhistorical standalone where it has
                // no link to originals; conservative for ambiguous scope.
                if($graph===null)$s['unresolved_scope']=true;
                $ns=$graph['rows']??[['table'=>$t,'row'=>$r]];
                $hasFamily=false;$oldUnallocated=false;
                foreach($ns as $n){
                    if($n['table']==='historical_invoice_legacy_coverage'||!empty($n['row']['IDPAG']))$hasFamily=true;
                    if($n['table']==='payment_transaction'&&substr((string)$n['row']['DATA_MOVIMENT'],0,10)<DevHistoricalGraph::CUT)$oldUnallocated=true;
                }
                if($oldUnallocated&&!$hasFamily)$s['unresolved_scope']=true;
                foreach($graph['rows']??[['table'=>$t,'row'=>$r]] as $n){
                    if($n['table']==='historical_invoice_legacy_coverage')$s['occupied'][$n['row']['SOURCE_ID']]=true;
                    if(!empty($n['row']['IDPAG']))$s['orphans'][$n['row']['IDPAG']]=true;
                    foreach(['ID_INSC_ORIGEN','ID_INSC_DESTI','SOURCE_ENROLLMENT_ID','RESULT_ENROLLMENT_ID','ENROLLMENT_ID','TARGET_ENROLLMENT_ID'] as $col)if(!empty($n['row'][$col])){
                        $er=DevHistoricalGraph::read($g,'SELECT IDPAG FROM inscripcions WHERE ID=?',[$n['row'][$col]]);
                        if(!empty($er[0]['IDPAG']))$s['orphans'][$er[0]['IDPAG']]=true;
                    }
                }
                $h=EconomicFinalFiles::save($dir,['format'=>DevHistoricalGraph::FORMAT,'root'=>$key,'hold'=>$hold]);$s['components'][]=['sha'=>$h,'priority'=>false,'hold'=>$hold];
                // Persist the checkpoint, then stop a systemic fan-out failure.
                // No partial manifest or residual permission is produced.
                $limits=($s['holds']['GRAPH_COMPONENT_LIMIT']??0)+($s['holds']['GRAPH_COMPONENT_BUDGET']??0)+($s['holds']['GRAPH_FANOUT']??0);
                if($limits>=16&&$limits*2>=count($s['components'])){$s['blocked']='GRAPH_SYSTEMIC_FANOUT';break;}
                continue;
            }
            if($e['occupied'])foreach($e['originals'] as $id=>$v)$s['occupied'][$id]=true;
            if(!$e['originals'])foreach($e['idpags'] as $id)$s['orphans'][$id]=true;
            if(!$useful)continue;
            $h=EconomicFinalFiles::save($dir,['format'=>DevHistoricalGraph::FORMAT,'root'=>$key,'graph'=>$graph]);$s['components'][]=['sha'=>$h,'priority'=>$priority,'hold'=>null];
        }
    }
}
