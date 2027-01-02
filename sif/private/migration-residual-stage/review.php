<?php
declare(strict_types=1);
/** Sidecar only. No imports, permits, writes to source checkpoint or fiscal data. */
final class MigrationResidualReview
{
    const FORMAT='PRISMA_GRAPH_HOLD_REVIEW_V1';
    const STAGE='PRISMA_RESIDUAL_STAGE_V1';
    static function need(bool $ok,string $why):void{DevHistoricalGraph::need($ok,$why);}
    static function readCheckpoint(string $path):array{
        // The exporter replaces state.json atomically. Read a single opened
        // inode, not stat(path) then read(path); never take the export lock.
        self::need(realpath($path)===$path&&!is_link($path)&&is_file($path),'REVIEW_CHECKPOINT');
        $f=fopen($path,'rb');self::need(is_resource($f),'REVIEW_CHECKPOINT');
        try{
            $st=fstat($f);self::need(is_array($st)&&($st['mode']&0170000)===0100000&&($st['mode']&0077)===0&&$st['size']>0&&$st['size']<=67108864,'REVIEW_CHECKPOINT');
            $bytes=stream_get_contents($f,67108865);
            self::need(is_string($bytes)&&strlen($bytes)===$st['size'],'REVIEW_CHECKPOINT');
            return [json_decode($bytes,true,128,JSON_THROW_ON_ERROR),hash('sha256',$bytes)];
        }finally{fclose($f);}
    }
    static function snapshot(array $s,string $exportRun,string $sha):array{
        self::need(($s['run']??null)===$exportRun&&MigrationEconomic::hex($sha)&&MigrationEconomic::hex($s['binding']??null)
            &&is_array($s['components']??null)&&is_array($s['counts']??null)&&is_array($s['holds']??null)&&is_int($s['processed']??null)
            &&in_array($s['pass']??null,[1,2],true)&&is_bool($s['unresolved_scope']??null)&&is_bool($s['finished']??null),'REVIEW_SOURCE');
        $items=[];$counts=[];
        foreach($s['components'] as $item){
            self::need(array_key_exists('hold',$item)&&MigrationEconomic::hex($item['sha']??null),'REVIEW_COMPONENT');
            if($item['hold']===null)continue;
            $code=$item['hold']; self::need(is_string($code)&&preg_match('/^GRAPH_[A-Z0-9_]{2,100}$/D',$code)===1&&!isset($items[$item['sha']]),'REVIEW_COMPONENT');
            $items[$item['sha']]=$code;$counts[$code]=($counts[$code]??0)+1;
        }
        ksort($counts);$expected=$s['holds'];ksort($expected);
        self::need($counts===$expected,'REVIEW_HOLD_COUNTS');
        // Review exceptional holds first; routine cutoff cases do not delay them.
        uksort($items,static fn($a,$b)=>[self::rank($items[$a]),$a]<=>[self::rank($items[$b]),$b]);
        return ['checkpoint_sha256'=>$sha,'source_binding'=>$s['binding'],'source_pass'=>$s['pass'],'source_processed'=>$s['processed'],'source_counts'=>$s['counts'],
            'export_finished'=>$s['finished'],'unresolved_scope'=>$s['unresolved_scope'],'items'=>$items,'holds'=>$counts];
    }
    static function rank(string $code):int{return $code==='GRAPH_ENROLLMENT_NOT_HISTORIC'?2:($code==='GRAPH_NONHISTORIC_PAYMENT'||$code==='GRAPH_NATIVE_EVENT'?1:0);}
    static function heldRoot(array $art,string $code):array{
        self::need(($art['format']??null)===DevHistoricalGraph::FORMAT&&($art['hold']??null)===$code&&is_string($art['root']??null)
            &&preg_match('/^([a-z_]+):([a-f0-9]{64})$/D',$art['root'],$m)===1
            &&in_array($m[1],['historical_invoice_legacy_coverage',...DevHistoricalGraph::ROOTS],true),'REVIEW_ROOT');
        return [$m[1],$art['root']];
    }
    static function route(string $code):string{
        return match($code){
            'GRAPH_PARENT_MISSING'=>'RECOVER_EXACT_PARENT',
            'GRAPH_UNANCHORED','GRAPH_ENROLLMENT_MISSING','GRAPH_ORIGINAL_MISSING','GRAPH_UNCLAIMED_INVOICE'=>'RECOVER_ORIGINAL_OR_MEMBER',
            'GRAPH_ENROLLMENT_NOT_HISTORIC','GRAPH_NONHISTORIC_PAYMENT','GRAPH_NATIVE_EVENT','GRAPH_NATIVE_OPERATION','GRAPH_QA'=>'CONTRAST_SCOPE_AND_PROVENANCE',
            'RECHECK_ELIGIBLE'=>'SUPPLEMENTAL_GRAPH_REVIEW',
            'ROOT_NOT_FOUND'=>'RECOVER_SOURCE_ROOT',
            default=>'OWNER_REVIEW',
        };
    }
    /** Narrow second traversal only for a missing-parent exception, using
     * the first closure's read cache. Return the exact typed child/parent
     * keys when found; a time/volume bound is inconclusive, never repair. */
    static function missingParent(array $m,string $table,array $seed,DevHistoricalGraphReads $reads,float $deadline):?array{
        $todo=[[$table,$seed]];$seen=[DevHistoricalGraph::key($table,$seed,$m)=>true];
        for($i=0;$i<count($todo)&&$i<2500&&microtime(true)<$deadline;$i++){
            [$t,$r]=$todo[$i];$requests=DevHistoricalGraph::edgeRequests($m,$t,$r);
            $reads->prefetch($requests);
            foreach($requests as $req){
                if(microtime(true)>=$deadline)return null;
                $rows=$reads->get($req);
                if($req['parent']&&count($rows)!==1)return ['child_table'=>$t,'child_key'=>DevHistoricalGraph::pick($r,$m[$t]['keys']['PRIMARY']),
                    'parent_table'=>$req['table'],'parent_key'=>$req['key'],'matches'=>count($rows)];
                foreach($rows as $node){
                    $key=DevHistoricalGraph::key($req['table'],$node,$m);
                    if(!isset($seen[$key])){
                        if(count($todo)>=2500)return null;
                        $seen[$key]=true;$todo[]=[$req['table'],$node];
                    }
                }
            }
        }
        return null;
    }
    /** Case detail is private. Retain keys and evidence only, not person data. */
    static function facts(array $graph,PDO $web):array{
        $ids=[];$originals=[];$payments=[];$events=[];$families=[];
        foreach($graph['rows'] as $n){
            $r=$n['row'];$t=$n['table'];
            array_push($ids,...DevHistoricalGraph::memberIds($t,$r));
            if(!empty($r['IDPAG']))$families[(string)$r['IDPAG']]=true;
            if($t==='historical_invoice_legacy_coverage')$originals[(string)$r['SOURCE_ID']]=true;
            if($t==='payment_transaction')$payments[]=['ID'=>$r['ID']??null,'date'=>$r['DATA_MOVIMENT']??null,'state'=>$r['ESTAT']??null,'kind'=>$r['TIPUS_MOVIMENT']??null];
            if($t==='operational_event')$events[]=['ID'=>$r['ID']??null,'type'=>$r['OPERATION_TYPE']??null,'channel'=>$r['SOURCE_CHANNEL']??null];
        }
        $members=[];$rows=DevHistoricalGraph::sourceRows($web,$ids,false);
        foreach(array_unique($ids) as $id){
            $found=$rows[$id]??[];$r=count($found)===1?$found[0]:null;
            $members[]=['id'=>$id,'matches'=>count($found),'date'=>$r['DATA_INSC']??null,'idpag'=>$r['IDPAG']??null,'family'=>$r['FACTURA_RELACIONADA']??null];
            if(!empty($r['IDPAG']))$families[(string)$r['IDPAG']]=true;
        }
        return ['originals'=>array_keys($originals),'idpags'=>array_keys($families),'members'=>$members,'payments'=>$payments,'events'=>$events];
    }
    static function classifyOriginal(array $src,array $coverage,bool $allocated,bool $funded):string{
        $date=substr((string)($src['data']??''),0,10);
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))return 'SOURCE_REVIEW';
        if($date>=DevHistoricalGraph::CUT)return 'OUTSIDE_CUTOFF';
        try{$n=MigrationEconomic::dbCents($src['import']);}catch(DomainException){return 'SOURCE_REVIEW';}
        if($n===0)return 'ZERO';
        $id=MigrationEconomic::dbId($src['id']);
        if(!MigrationCoverageSupport::goodCoverage($coverage,$id))return $coverage?'DOCUMENT_REVIEW':'DOCUMENT_PENDING';
        if(!MigrationCoverageSupport::fieldMatch($coverage[0],['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL']))return 'DOCUMENT_REVIEW';
        if($allocated||$funded)return 'ECONOMIC_RECORD_PRESENT';
        if((string)($coverage[0]['EMESA_ABANS_COBRAMENT']??'')==='1')return 'BEFORE_PAYMENT_REVIEW';
        // Never a payment proof: DEV may already contain the complete graph.
        return $n>0?'PROVISIONAL_CHARGE':'PROVISIONAL_REFUND';
    }
}
