<?php
declare(strict_types=1);
require_once __DIR__.'/transport.php';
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
    // The map's column/source roles are fixed. Fail before any component
    // work if a deployment has the wrong source schema; never try PROD.
    static function sourceColumns(PDO $d,string $table,array $required,string $code):void{
        $rows=DevHistoricalGraph::read($d,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
        $cols=array_map('strtoupper',array_column($rows,'COLUMN_NAME'));
        DevHistoricalGraph::need(!array_diff(array_map('strtoupper',$required),$cols),$code);
    }
    static function sourceSchema(PDO $history,PDO $web):void{
        DevHistoricalGraph::need(function_exists('gzencode')&&function_exists('gzdecode'),'GRAPH_BUNDLE_ZLIB');
        self::sourceColumns($history,'factures',['id','num','import','E_FACT','data','factura_relacionada','num_comanda','data_pagament'],'GRAPH_DEV_HISTORY_FACTURES_SCHEMA');
        self::sourceColumns($web,'inscripcions',['ID','IDPAG','FACTURA_RELACIONADA','DATA_INSC','DATA_BAIXA','A_PAGAR','PAGAMENT','ANY'],'GRAPH_DEV_WEB_INSCRIPCIONS_SCHEMA');
    }
    static function initial(string $binding,string $run,array $counts):array{
        return ['binding'=>$binding,'run'=>$run,'counts'=>$counts,'pass'=>1,'table'=>0,'cursor'=>null,'seen'=>[],'processed'=>0,'digest'=>str_repeat('0',64),'first'=>null,'components'=>[],'occupied'=>[],'orphans'=>[],'holds'=>[],'unresolved_scope'=>false,'finished'=>false];
    }
    // Only the exact untouched run 02 checkpoint from the known previous
    // release may be rebound. Any processed root, pin/count/schema/config
    // change, or other run remains fail-closed. No checkpoint is deleted.
    const PREVIOUS_CODE='ad54bf5e379a0689f6096bf26abcc360e25441c76e27680ca43e4a26bccaab1d';
    const ROUTED_CODE='0bf722f34e5161810fead5c2b1a5174bf0e4428b17d9e7ccd8cc16d38f8e26c5';
    static function checkpoint(?array $state,array $pins,array $counts,array $schema,string $code,array $cfg):array{
        $binding=DevHistoricalGraph::hash([$pins,$counts,$schema,$code,$cfg]);
        $fresh=self::initial($binding,$cfg['run'],$counts);
        if($state===null)return $fresh;
        if(($state['binding']??null)===$binding)return $state;
        $pristine=false;foreach([self::PREVIOUS_CODE,self::ROUTED_CODE] as $priorCode){
            $old=DevHistoricalGraph::hash([$pins,$counts,$schema,$priorCode,$cfg]);
            if($state===self::initial($old,$cfg['run'],$counts))$pristine=true;
        }
        DevHistoricalGraph::need($cfg['run']==='dev-historical-graph-20270101-02'&&$pristine,'GRAPH_SOURCE_CHANGED_NEW_RUN');
        return $fresh;
    }
    static function priority(PDO $web,array $e):bool{
        foreach($e['originals'] as $r){
            if(empty($r['factura_relacionada']))continue;
            $a=DevHistoricalGraph::read($web,"SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? AND (DATA_BAIXA IS NULL OR CAST(DATA_BAIXA AS CHAR) IN ('','0000-00-00','0000-00-00 00:00:00')) AND (A_PAGAR>PAGAMENT OR `ANY`>=2026) LIMIT 1",[$r['factura_relacionada']]);
            if($a)return true;
        }
        foreach($e['members'] as $r)if(DevHistoricalGraph::read($web,"SELECT ID FROM inscripcions WHERE ID=? AND (DATA_BAIXA IS NULL OR CAST(DATA_BAIXA AS CHAR) IN ('','0000-00-00','0000-00-00 00:00:00')) AND (A_PAGAR>PAGAMENT OR `ANY`>=2026) LIMIT 1",[$r['ID']]))return true;
        return false;
    }
    static function memberIdpag(PDO $web,string $id):?string{
        $rows=DevHistoricalGraph::read($web,'SELECT IDPAG FROM inscripcions WHERE ID=?',[$id]);
        return !empty($rows[0]['IDPAG'])?$rows[0]['IDPAG']:null;
    }
    static function progress(array $s):array{
        $packing=isset($s['pack_cursor']);
        return ['phase'=>$packing?'PACK':'PASS_'.$s['pass'],'processed'=>$packing?$s['pack_cursor']:($s['pass']-1)*array_sum($s['counts'])+$s['processed'],
            'total'=>$packing?count($s['components']):2*array_sum($s['counts']),
            'root_processed'=>($s['pass']-1)*array_sum($s['counts'])+$s['processed'],'root_total'=>2*array_sum($s['counts']),
            'lookup_queries'=>$s['lookup_queries']??0,'batched_lookups'=>$s['batched_lookups']??0,
            'bundle_count'=>$s['bundle_count']??0,'direct_components'=>$s['direct_components']??0,'transport'=>DevHistoricalGraphTransport::FORMAT];
    }
    static function tick(array $db,array $m,string $dir,array &$s,int $seconds):void{
        $d=$db['sif_dev'];$g=$db['gestio_dev'];$w=$db['web_dev'];$seeds=self::seeds($m);$start=microtime(true);$page=[];$window=0;$prefetched=[];$reads=new DevHistoricalGraphReads($d);
        while(!$s['finished']&&microtime(true)-$start<$seconds){
            if($s['table']===count($seeds)){
                DevHistoricalGraph::need($s['processed']===array_sum($s['counts']),'GRAPH_SOURCE_COUNT_CHANGED');
                if($s['pass']===1){$s['first']=$s['digest'];$s['pass']=2;$s['table']=0;$s['cursor']=null;$s['processed']=0;$s['seen']=[];$s['digest']=str_repeat('0',64);continue;}
                DevHistoricalGraph::need($s['first']===$s['digest'],'GRAPH_SOURCE_CHANGED_NEW_RUN');
                // Keep the original component hashes. Package whole graphs
                // only after the stable second pass and in priority order.
                if(!isset($s['pack_cursor'])){
                    usort($s['components'],static fn($a,$b)=>[$b['priority'],$a['sha']]<=>[$a['priority'],$b['sha']]);
                    $s['pack_cursor']=0;
                    // The two-pass digest and occupancy remain pinned; the
                    // read cache and packaging cursor are not evidence.
                    $s['seen']=[];
                }
                DevHistoricalGraphTransport::pack($dir,$s,$start+$seconds);
                if($s['pack_cursor']===count($s['components'])){
                    $s['manifest']=EconomicFinalFiles::save($dir,['format'=>DevHistoricalGraph::FORMAT,'transport'=>DevHistoricalGraphTransport::FORMAT,'environment'=>'development','run'=>$s['run'],'cutoff'=>DevHistoricalGraph::CUT,'stable_two_passes'=>true,'schema'=>$m,'components'=>$s['components'],'occupied'=>$s['occupied'],'orphan_idpags'=>array_keys($s['orphans']),'unresolved_scope'=>$s['unresolved_scope'],'holds'=>$s['holds'],'counts'=>$s['counts'],'digest'=>$s['digest'],'database_writes'=>0,'flags_changed'=>0]);
                    $s['finished']=true;
                }
                break;
            }
            $t=$seeds[$s['table']];
            if(!$page){$page=self::query($d,$m,$t,$s['cursor']);$window=0;}
            if(!$window&&$page){
                $window=min(16,count($page));$req=[];$ids=[];
                foreach(array_slice($page,0,$window) as $seed){
                    if(isset($s['seen'][DevHistoricalGraph::key($t,$seed,$m)]))continue;
                    array_push($req,...DevHistoricalGraph::edgeRequests($m,$t,$seed));
                    if($t==='historical_invoice_legacy_coverage')$ids[]=$seed['SOURCE_ID'];
                }
                $reads->prefetch($req);
                $prefetched=['ids'=>$ids,'originals'=>DevHistoricalGraph::sourceRows($g,$ids,true),'coverage'=>MigrationCoverageSupport::coverage($d,array_map('intval',$ids))];
            }
            $rr=$page?[array_shift($page)]:[];if($window>0)$window--;
            if(!$rr){$s['table']++;$s['cursor']=null;continue;}
            $r=$rr[0];$s['cursor']=$r[$m[$t]['keys']['PRIMARY'][0]];$s['processed']++;
            $key=DevHistoricalGraph::key($t,$r,$m);
            if(isset($s['seen'][$key]))continue;
            $graph=null;$hold=null;$priority=false;$e=null;$diag=null;
            try{
                $graph=DevHistoricalGraph::closure($d,$m,$t,$r,$diag,$reads);
                $e=DevHistoricalGraph::evidence($d,$g,$w,$graph,$m,$prefetched);$graph['evidence']=$e;
                // Document-only components with no extra nodes are existing
                // documentary work: do not schedule them for economic APPLY.
                $useful=false;foreach($graph['rows'] as $n)if(!in_array($n['table'],DevHistoricalGraph::DOC,true))$useful=true;
                $priority=self::priority($w,$e);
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
                        $idpag=self::memberIdpag($w,$n['row'][$col]);
                        if($idpag!==null)$s['orphans'][$idpag]=true;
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
        $s['lookup_queries']=($s['lookup_queries']??0)+$reads->queries;
        $s['batched_lookups']=($s['batched_lookups']??0)+$reads->batched;
    }
}
