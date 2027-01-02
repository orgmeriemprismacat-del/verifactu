<?php
declare(strict_types=1);
final class DevHistoricalGraphTarget
{
    const UUIDS=['payment_transaction'=>'UUID_PAYMENT','enrollment_fund_movement'=>'UUID_MOVEMENT','credit_balance'=>'UUID_CREDIT','operational_event'=>'UUID_OPERATIONAL_EVENT','payment_action_event'=>'UUID_EVENT','billing_profile_history'=>'UUID_PROFILE_VERSION','course_change_event'=>'UUID_CHANGE','enrollment_cancellation_event'=>'UUID_CANCELLATION'];
    static function normalized(string $t,array $r,array $m):array{
        foreach([...($m['generated']??[]),$m['auto']??'','CREATED_AT','UPDATED_AT','RECORDED_AT'] as $c)unset($r[$c]);
        if(isset(self::UUIDS[$t]))unset($r[self::UUIDS[$t]]);
        // The entity UUID of a string primary key may be mapped via a stable
        // unique key; composite keys must retain every translated reference.
        $pk=$m['keys']['PRIMARY'];if(count($pk)===1&&str_starts_with($pk[0],'UUID_')&&in_array($t,['commercial_operation','commercial_operation_line','enrollment_import_run'],true))unset($r[$pk[0]]);
        return DevHistoricalGraph::row($r);
    }
    static function joined(PDO $d,array $n,array $m,array $graph,array $mapped,bool $lock):array{
        $t=$n['table'];$r=$n['row'];$key=DevHistoricalGraph::key($t,$r,$m);
        foreach($graph['edges'][$key]??[] as [$parent,$cols]){
            if(!isset($mapped[$parent]))return [false,[]];
            foreach($cols as $c=>$p){if(!array_key_exists($p,$mapped[$parent]))return [false,[]];$r[$c]=$mapped[$parent][$p];}
        }
        foreach($m[$t]['refs']??[] as $ref){
            if(in_array($ref['table'],DevHistoricalGraph::TABLES,true)||DevHistoricalGraph::refKey($r,$ref['map'])===null)continue;
            // Do not copy/match native intent, audit or external identities by
            // accident. Fiscal anchors can carry unrelated runtime references.
            DevHistoricalGraph::need(in_array($t,DevHistoricalGraph::DOC,true),'GRAPH_EXTERNAL_PARENT');
        }
        if($t==='commercial_operation'&&($r['STATUS']??null)==='HISTORICAL')$r=self::remapTaxSnapshot($n['row'],$r);
        return [true,$r];
    }
    static function remapTaxSnapshot(array $source,array $target):array{
        // Only the historical TAX snapshot's explicitly typed invoice pointer.
        // The sealed input retains the original JSON. Amounts, tax decisions,
        // hashes and other metadata are unchanged; never rewrite arbitrary IDs.
        $from=$source['UUID_FACTURA']??null;$to=$target['UUID_FACTURA']??null;
        if($from===null||$from===$to||!is_string($source['TAX_SNAPSHOT_JSON']??null))return $target;
        DevHistoricalGraph::need(is_string($to)&&$to!=='','GRAPH_TAX_SNAPSHOT_MAP');
        $json=$source['TAX_SNAPSHOT_JSON'];
        json_decode($json,false,128,JSON_THROW_ON_ERROR);
        // Retain every other byte (especially numerical precision and tax
        // evidence); replace only the explicitly named string member.
        $quoted=preg_quote(json_encode($from,JSON_THROW_ON_ERROR),'~');
        $encoded=json_encode($to,JSON_THROW_ON_ERROR);
        $result=preg_replace_callback('~("uuid_factura"\s*:\s*)'.$quoted.'(?=\s*[,}])~i',
            static fn($m)=>$m[1].$encoded,$json);
        DevHistoricalGraph::need(is_string($result),'GRAPH_TAX_SNAPSHOT_MAP');
        json_decode($result,false,128,JSON_THROW_ON_ERROR);
        $target['TAX_SNAPSHOT_JSON']=$result;
        return $target;
    }
    static function document(PDO $d,string $t,array $r,array $g,array $s,bool $lock,?DevHistoricalGraphReads $reads=null):array{
        if($t==='factura'){
            $id=null;foreach($g['rows'] as $n)if($n['table']==='historical_invoice_legacy_coverage'&&$n['row']['UUID_FACTURA']===$r['UUID_FACTURA'])$id=$n['row']['SOURCE_ID'];
            DevHistoricalGraph::need($id!==null&&isset($g['evidence']['originals'][$id]),'GRAPH_DEV_CLAIM');
            $rows=MigrationCoverageSupport::coverage($d,[(int)$id])[(int)$id]??[];
            DevHistoricalGraph::need(MigrationCoverageSupport::goodCoverage($rows,(int)$id),'GRAPH_PENDING_DOCUMENT_PLAN');
            $dst=DevHistoricalGraph::one(DevHistoricalGraph::find($d,'factura',['UUID_FACTURA'=>$rows[0]['UUID_FACTURA']],$lock),'GRAPH_PENDING_DOCUMENT_PLAN');
            $orig=$g['evidence']['originals'][$id];
            DevHistoricalGraph::need(MigrationCoverageSupport::fieldMatch($dst,['NUM_VISIBLE'=>$orig['num'],'TOTAL'=>$orig['import'],'E_FACT'=>$orig['E_FACT']],['TOTAL']),'GRAPH_DOCUMENT_DRIFT');
            // No fiscal state, hash, chain or identity is copied. Original
            // amount, original number and issued fiscal type must match.
            foreach(['TIPUS_FACTURA','EMESA_ABANS_COBRAMENT'] as $c)DevHistoricalGraph::need(($dst[$c]??null)===($r[$c]??null),'GRAPH_DOCUMENT_DRIFT');
            return $dst;
        }
        if($t==='historical_invoice_legacy_coverage'){
            $id=(int)$r['SOURCE_ID'];DevHistoricalGraph::need($r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&isset($g['evidence']['originals'][$id]),'GRAPH_DEV_CLAIM');
            $rows=MigrationCoverageSupport::coverage($d,[$id])[$id]??[];
            DevHistoricalGraph::need(MigrationCoverageSupport::goodCoverage($rows,$id)&&$rows[0]['UUID_FACTURA']===$r['UUID_FACTURA'],'GRAPH_PENDING_DOCUMENT_PLAN');
            return DevHistoricalGraph::one(DevHistoricalGraph::find($d,$t,['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>(string)$id],$lock,3),'GRAPH_PENDING_DOCUMENT_PLAN');
        }
        $dst=DevHistoricalGraph::candidate($d,$t,$r,$s,$lock,$reads);
        DevHistoricalGraph::need($dst!==null,'GRAPH_PENDING_DOCUMENT_RELATION');
        if($t==='factura_linia'){
            foreach(['ORDRE','SOURCE_TYPE','SOURCE_ID','TOTAL','IVA_IMPORT','BASE_IMPOSABLE'] as $c)
                DevHistoricalGraph::need(($dst[$c]??null)===($r[$c]??null),'GRAPH_DOCUMENT_LINE_DRIFT');
        }else DevHistoricalGraph::need(self::normalized($t,$r,$s)===self::normalized($t,$dst,$s),'GRAPH_DOCUMENT_RELATION_DRIFT');
        return $dst;
    }
    static function checkReceipt(PDO $d,array $r,?array $existing,bool $lock,array $schema=[]):void{
        foreach(['DS_ORDER','PROVIDER_REF','REFERENCIA_BANCARIA'] as $c)
            foreach(DevHistoricalGraph::receiptMatches($d,$r,$c,$schema,$lock) as $v)
                DevHistoricalGraph::need($existing!==null&&$v['UUID_PAYMENT']===$existing['UUID_PAYMENT'],'GRAPH_RECEIPT_COLLISION');
    }
    static function checkProfile(PDO $d,array $r,?array $existing,bool $lock):void{
        foreach(DevHistoricalGraph::find($d,'billing_profile_history',DevHistoricalGraph::pick($r,['SUBJECT_TYPE','SUBJECT_ID']),$lock) as $v){
            if($existing!==null&&$v['UUID_PROFILE_VERSION']===$existing['UUID_PROFILE_VERSION'])continue;
            DevHistoricalGraph::need(($r['VALID_TO']!==null&&$r['VALID_TO']<=$v['VALID_FROM'])||($v['VALID_TO']!==null&&$v['VALID_TO']<=$r['VALID_FROM']),'GRAPH_PROFILE_OVERLAP');
        }
    }
    static function jsonReferences(array $r,array $remaps,?string $table=null):void{
        // Source snapshots and their hashes are evidence, not something to
        // recalculate. Refuse an embedded source identity if translation would
        // make a preserved snapshot ambiguous.
        foreach(['SUBJECT_ID','RESOURCE_ID','CORRELATION_ID','CAUSATION_ID','HOLDER_ID','SOURCE_ID','FUND_OWNER_REF','PAYER_REF'] as $c)if(isset($r[$c]))foreach($remaps as [$from,$to])if(strlen($from)>=16&&$r[$c]===$from&&$from!==$to)throw new DomainException('GRAPH_POLYMORPHIC_REFERENCE');
        foreach($r as $c=>$v)if(is_string($v)&&str_ends_with($c,'JSON')){
            if($table==='operational_event'&&str_starts_with((string)($r['OPERATION_TYPE']??''),'HISTORICAL_')&&($r['SOURCE_CHANNEL']??null)==='MIGRACIO'&&in_array($c,['BEFORE_SNAPSHOT_JSON','AFTER_SNAPSHOT_JSON'],true))continue;
            foreach($remaps as [$from,$to])if($from!==$to&&strlen($from)>=16&&str_contains($v,$from))throw new DomainException('GRAPH_EMBEDDED_REFERENCE');
            $walk=static function(mixed $v)use(&$walk,$remaps):void{
                if(!is_array($v))return;
                foreach($v as $k=>$x){
                    if(is_array($x)){$walk($x);continue;}
                    if(preg_match('/(?:^|_)(?:ID_FACTURA_LINIA|FACTURA_LINE_ID|UUID_FACTURA|UUID_PAYMENT|UUID_OPERATION|UUID_MOVEMENT|UUID_CREDIT)$/i',(string)$k))
                        foreach($remaps as [$from,$to])if((string)$x===$from&&$from!==$to)throw new DomainException('GRAPH_EMBEDDED_REFERENCE');
                }
            };$walk(json_decode($v,true,128,JSON_THROW_ON_ERROR));
        }
    }
    static function plan(PDO $d,PDO $gestio,PDO $web,array $schema,array $g,bool $lock,bool $write=false,array $logicalChecks=[]):array{
        DevHistoricalGraph::need($d->inTransaction()&&(!$write||$lock),'GRAPH_TRANSACTION');
        foreach($g['evidence']['originals'] as $id=>$row)DevHistoricalGraph::need(DevHistoricalGraph::original($gestio,(string)$id)===$row,'GRAPH_ORIGINAL_CHANGED');
        foreach($g['evidence']['members'] as $id=>$row)DevHistoricalGraph::need(DevHistoricalGraph::enrollment($gestio,(string)$id)===$row&&DevHistoricalGraph::enrollment($web,(string)$id)===$row,'GRAPH_MEMBER_CHANGED');
        $mapped=[];$all=$g['rows'];$out=[];$pending=$all;$remaps=[];$byTable=[];$seen=[];
        $reads=$lock?null:new DevHistoricalGraphReads($d);
        while($pending){
            // Ready nodes are independent of every node in this wave. No
            // child sees a prospective numeric ID: map only confirmed writes.
            $wave=[];$requests=[];$serial=[];
            foreach($pending as $k=>$n){
                $t=$n['table'];$src=$n['row'];$s=$schema[$t]??null;
                DevHistoricalGraph::need(is_array($s)&&array_keys(DevHistoricalGraph::row($src))===array_keys(DevHistoricalGraph::row(array_fill_keys(array_keys($s['cols']),null))),'GRAPH_SCHEMA_DRIFT');
                [$ready,$r]=self::joined($d,$n,$schema,$g,$mapped,$lock);
                if(!$ready)continue;
                // Receipt/profile checks must see earlier writes within the
                // same transaction; leave at most one of each in a wave.
                if($write&&in_array($t,['payment_transaction','billing_profile_history'],true)){
                    if(isset($serial[$t]))continue;$serial[$t]=true;
                }
                $wave[$k]=[$t,$src,$s,$r];
                if(!$lock&&$t!=='factura'&&!($t==='operational_event'&&($r['OPERATION_TYPE']??null)==='HISTORICAL_ALIAS_IMPORT'))
                    foreach(DevHistoricalGraph::identities($t,$r,$s) as $id)$requests[]=['table'=>$t,'key'=>$id,'limit'=>3];
                if(count($wave)>=32)break;
            }
            DevHistoricalGraph::need($wave!==[],'GRAPH_CYCLE_OR_NEW_NUMERIC_PARENT');
            if($reads!==null)$reads->prefetch($requests);
            $prepared=[];$inserts=[];
            foreach($wave as $k=>[$t,$src,$s,$r]){
                if(in_array($t,DevHistoricalGraph::DOC,true)){
                    $dst=self::document($d,$t,$r,$g,$s,$lock,$reads);$action='ANCHOR';
                }else{
                    if($t==='operational_event'&&($r['OPERATION_TYPE']??null)==='HISTORICAL_ALIAS_IMPORT'){
                        $dst=DevHistoricalGraph::one(DevHistoricalGraph::find($d,$t,DevHistoricalGraph::pick($r,['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','OPERATION_TYPE','REASON_CODE']),$lock),'GRAPH_PENDING_DOCUMENT_EVENT');
                        foreach(['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','OPERATION_TYPE','REASON_CODE','FISCAL_IMPACT','ECONOMIC_IMPACT','STATUS'] as $c)DevHistoricalGraph::need($r[$c]===$dst[$c],'GRAPH_DOCUMENT_EVENT_DRIFT');
                        $r=$dst;
                    }else $dst=DevHistoricalGraph::candidate($d,$t,$r,$s,$lock,$reads);
                    if($t==='payment_transaction')self::checkReceipt($d,$r,$dst,$lock,$s);
                    if($t==='billing_profile_history')self::checkProfile($d,$r,$dst,$lock);
                    if($dst!==null){
                        DevHistoricalGraph::need(self::normalized($t,$r,$s)===self::normalized($t,$dst,$s),'GRAPH_EXISTING_DIVERGENT_'.$t);
                        $action='EXISTS';
                    }else{
                        $action='INSERT';$dst=$r;
                        if(isset($s['auto']))unset($dst[$s['auto']]);
                        if($write){self::jsonReferences($r,$remaps,$t);$inserts[$t][$k]=$r;}
                    }
                    foreach(DevHistoricalGraph::identities($t,$r,$s) as $id){
                        $h=$t.':'.DevHistoricalGraph::hash($id);DevHistoricalGraph::need(!isset($seen[$h]),'GRAPH_DUPLICATE_SOURCE_IDENTITY');$seen[$h]=true;
                    }
                }
                $prepared[$k]=[$t,$src,$s,$r,$dst,$action];
            }
            // One target transaction per full graph; never mix different
            // components, never bypass triggers/FKs or generate fiscal docs.
            $written=[];
            foreach($inserts as $table=>$rows)$written+=DevHistoricalGraph::insertMany($d,$table,$rows,$schema[$table]);
            foreach($prepared as $k=>[$t,$src,$s,$r,$dst,$action]){
                if(isset($written[$k]))$dst=$written[$k];
                $mapped[$k]=$dst;
                foreach($src as $c=>$v)if(is_string($v)&&isset($dst[$c])&&$v!==$dst[$c]&&(str_starts_with($c,'UUID_')||($t==='factura_linia'&&$c==='ID')))$remaps[]=[$v,$dst[$c]];
                $out[$k]=['table'=>$t,'action'=>$action,'body'=>DevHistoricalGraph::hash(self::normalized($t,$r,$s))];
                $byTable[$t][]=[$r,$dst,$action];unset($pending[$k]);
            }
        }
        // PROD can contain legitimate new activity. It is never overwritten:
        // if a payment/fund already has extra children or a historical invoice
        // has other allocations, this component requires a separate resolution.
        foreach(['payment_allocation'=>[['payment_transaction','UUID_PAYMENT'],['factura','UUID_FACTURA']],
            'enrollment_fund_movement'=>[['payment_transaction','UUID_PAYMENT'],['factura','UUID_FACTURA']],
            'enrollment_fund_movement_provenance'=>[['enrollment_fund_movement','UUID_MOVEMENT']],
            'historical_fund_fiscal_slice'=>[['enrollment_fund_movement','UUID_MOVEMENT']],
            'operation_line_invoice_link'=>[['commercial_operation_line','UUID_LINE']],
        ] as $child=>$parents){
            if(!isset($schema[$child]))continue;
            foreach($parents as [$parent,$col])foreach($byTable[$parent]??[] as [$want,$dst,$a]){
                if($a==='INSERT'&&!$write)continue;
                if(!isset($dst[$col]))continue;
                $expected=[];foreach($byTable[$child]??[] as [$cw,$cd,$ca])if(($cw[$col]??null)===$dst[$col])
                    $expected[DevHistoricalGraph::hash(self::normalized($child,$cw,$schema[$child]))]=true;
                foreach(DevHistoricalGraph::find($d,$child,[$col=>$dst[$col]],$lock) as $actual)
                    DevHistoricalGraph::need(isset($expected[DevHistoricalGraph::hash(self::normalized($child,$actual,$schema[$child]))]),'GRAPH_EXTRA_PROD_RELATION_'.$child);
            }
        }
        foreach($byTable as $table=>$rows)if(!in_array($table,DevHistoricalGraph::DOC,true))foreach($rows as [$want])self::jsonReferences($want,$remaps,$table);
        if($logicalChecks)DevHistoricalGraphSchemaCompatibility::verifyMapped($logicalChecks,$mapped);
        ksort($out);return $out;
    }
    static function nonSharedPlan(array $p):array{return array_filter($p,static fn($r)=>!in_array($r['table'],DevHistoricalGraph::SHARED_PARENT,true));}
    static function sharedActions(array $p):array{
        return array_map(static fn($r)=>$r['action'],array_filter($p,static fn($r)=>in_array($r['table'],DevHistoricalGraph::SHARED_PARENT,true)));
    }
    static function sharedTransition(array $expected,array $p):bool{
        $actual=self::sharedActions($p);
        if(array_keys($actual)!==array_keys($expected))return false;
        foreach($expected as $k=>$action)if($actual[$k]!==$action&&!($action==='INSERT'&&$actual[$k]==='EXISTS'))return false;
        return true;
    }
    static function bodies(array $p):array{return array_map(static fn($r)=>[$r['table'],$r['body']],$p);}
    static function inserts(array $p):int{return count(array_filter($p,static fn($r)=>$r['action']==='INSERT'));}
}
