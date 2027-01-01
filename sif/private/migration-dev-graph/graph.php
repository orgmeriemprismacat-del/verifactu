<?php
declare(strict_types=1);
/** Historical graph transfer. No fiscal writer; fiscal nodes are existing anchors.
 * The allowlist is intentionally independent of the runtime's table inventory. */
final class DevHistoricalGraph
{
    const FORMAT='PRISMA_DEV_HISTORICAL_GRAPH_V1';
    const CUT='2026-10-30';
    const LIMIT=20000;
    const DOC=['factura','factura_linia','factura_rectificacio','fact_rels','historical_invoice_legacy_coverage'];
    const TABLES=[
        'factura','factura_linia','historical_invoice_legacy_coverage','factura_rectificacio','fact_rels',
        'payment_transaction','payment_allocation','payment_external_receipt_claim',
        'commercial_operation','commercial_operation_line','commercial_operation_party','operation_line_invoice_link',
        'enrollment_import_run','enrollment_import_item','credit_balance','enrollment_fund_movement',
        'enrollment_fund_movement_provenance','historical_fund_fiscal_link','historical_fund_fiscal_slice','shared_receipt_fund_ownership',
        'invoice_before_payment_coverage','commercial_course_invoice_coverage','operational_event','fact_rels_context',
        'billing_profile_history','course_change_event','enrollment_cancellation_event',
    ];
    // Explicit legacy links complement the actual MySQL FK metadata. A missing
    // optional column is not invented. Composite FKs are read from the schema.
    const SOFT=[
        'credit_balance'=>['UUID_FACTURA_ORIGEN'=>'factura.UUID_FACTURA','UUID_FACTURA_RECTIFICATIVA'=>'factura.UUID_FACTURA'],
        'enrollment_fund_movement'=>['SOURCE_UUID_FACTURA'=>'factura.UUID_FACTURA','DESTINATION_UUID_FACTURA'=>'factura.UUID_FACTURA','UUID_OPERATION'=>'commercial_operation.UUID_OPERATION','UUID_CREDIT'=>'credit_balance.UUID_CREDIT','REVERSES_UUID_MOVEMENT'=>'enrollment_fund_movement.UUID_MOVEMENT'],
        'commercial_operation'=>['UUID_FACTURA'=>'factura.UUID_FACTURA','UUID_PAYMENT'=>'payment_transaction.UUID_PAYMENT'],
        'commercial_operation_line'=>['PARENT_UUID_LINE'=>'commercial_operation_line.UUID_LINE'],
        'fact_rels'=>['ID_FACTURA_LINIA'=>'factura_linia.ID','UUID_FACTURA'=>'factura.UUID_FACTURA'],
        'fact_rels_context'=>['FACT_RELS_ID'=>'fact_rels.ID','UUID_OPERATIONAL_EVENT'=>'operational_event.UUID_OPERATIONAL_EVENT'],
        'enrollment_import_item'=>['UUID_OPERATION'=>'commercial_operation.UUID_OPERATION'],
        'enrollment_fund_movement_provenance'=>['SOURCE_FISCAL_LINE_ID'=>'factura_linia.ID'],
    ];
    // Natural identities supplement UUID and declared UNIQUE keys; ID alone
    // is never a business identity. Allocation duplicate multiplicity is held.
    const NATURAL=[
        'payment_allocation'=>[['UUID_PAYMENT','UUID_FACTURA','TIPUS_ASSIGNACIO','IMPORT_ASSIGNAT']],
        'fact_rels'=>[['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','RELATION_TYPE','ID_FACTURA_LINIA','IDPAG','FACTURA_RELACIONADA']],
        'factura_rectificacio'=>[['UUID_FACTURA_RECTIFICATIVA','UUID_FACTURA_RECTIFICADA']],
        'enrollment_import_item'=>[['UUID_IMPORT_RUN','ROW_HASH']],
        'fact_rels_context'=>[['FACT_RELS_ID']],
        'operational_event'=>[['UUID_FACTURA','UUID_PAYMENT','OPERATION_TYPE','SOURCE_TYPE','SOURCE_ID','REASON_CODE','OCCURRED_AT']],
    ];
    const ROOTS=['factura','payment_transaction','commercial_operation','enrollment_fund_movement','credit_balance','enrollment_import_item','operational_event','billing_profile_history'];
    static function need(bool $b,string $code):void{if(!$b)throw new DomainException($code);}
    static function hash(mixed $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
    static function row(array $r):array{foreach($r as &$v)if($v!==null)$v=(string)$v;unset($v);ksort($r);return $r;}
    static function q(string $v):string{self::need(preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$v)===1,'GRAPH_IDENTIFIER');return '`'.$v.'`';}
    static function read(PDO $d,string $q,array $a=[]):array{$s=$d->prepare($q);$s->execute($a);return array_map([self::class,'row'],$s->fetchAll(PDO::FETCH_ASSOC));}
    static function pick(array $r,array $cols):array{$o=[];foreach($cols as $c){self::need(array_key_exists($c,$r),'GRAPH_COLUMN');$o[$c]=$r[$c];}return $o;}
    static function find(PDO $d,string $t,array $k,bool $lock=false,int $limit=self::LIMIT+1):array{
        self::need(in_array($t,self::TABLES,true)&&$k!==[],'GRAPH_QUERY');
        $w=[];$a=[];foreach($k as $c=>$v){$w[]=self::q($c).' <=> ?';$a[]=$v;}
        $r=self::read($d,'SELECT * FROM '.self::q($t).' WHERE '.implode(' AND ',$w).' LIMIT '.$limit.($lock?' FOR UPDATE':''),$a);
        self::need(count($r)<=$limit-1,'GRAPH_FANOUT');return $r;
    }
    static function one(array $a,string $c):array{self::need(count($a)===1,$c);return $a[0];}
    static function schema(PDO $d,bool $source=true):array{
        $m=[];
        foreach(self::read($d,"SELECT TABLE_NAME,COLUMN_NAME,EXTRA,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION") as $c){
            $t=$c['TABLE_NAME'];if(!in_array($t,self::TABLES,true))continue;
            $m[$t]['cols'][$c['COLUMN_NAME']]=[$c['COLUMN_TYPE'],$c['IS_NULLABLE'],$c['EXTRA']];
            if(str_contains($c['EXTRA'],'auto_increment'))$m[$t]['auto']=$c['COLUMN_NAME'];
            if(str_contains($c['EXTRA'],'GENERATED'))$m[$t]['generated'][]=$c['COLUMN_NAME'];
        }
        foreach(self::read($d,"SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX") as $c){
            if(isset($m[$c['TABLE_NAME']])&&$c['NON_UNIQUE']==='0'&&$c['COLUMN_NAME']!==null)$m[$c['TABLE_NAME']]['keys'][$c['INDEX_NAME']][]=$c['COLUMN_NAME'];
        }
        foreach(self::read($d,"SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,REFERENCED_TABLE_SCHEMA FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION") as $c){
            $t=$c['TABLE_NAME'];if(!isset($m[$t]))continue;
            $m[$t]['refs'][$c['CONSTRAINT_NAME']]['table']=$c['REFERENCED_TABLE_NAME'];
            $m[$t]['refs'][$c['CONSTRAINT_NAME']]['map'][$c['COLUMN_NAME']]=$c['REFERENCED_COLUMN_NAME'];
        }
        foreach(self::TABLES as $t){
            if(!isset($m[$t])){
                self::need(!$source||!in_array($t,['factura','factura_linia','historical_invoice_legacy_coverage','factura_rectificacio','fact_rels','payment_transaction','payment_allocation','payment_external_receipt_claim','commercial_operation','commercial_operation_line','commercial_operation_party','operation_line_invoice_link','enrollment_import_item','enrollment_import_run','enrollment_fund_movement','invoice_before_payment_coverage','operational_event','fact_rels_context','billing_profile_history'],true),'GRAPH_SCHEMA_'.$t);continue;
            }
            self::need(isset($m[$t]['keys']['PRIMARY']),'GRAPH_SCHEMA_'.$t);
            foreach(self::SOFT[$t]??[] as $col=>$to){
                [$p,$key]=explode('.',$to);if(!isset($m[$t]['cols'][$col]))continue;
                $found=false;foreach($m[$t]['refs']??[] as $r)if($r['table']===$p&&($r['map'][$col]??null)===$key)$found=true;
                if(!$found)$m[$t]['refs']['soft_'.$col]=['table'=>$p,'map'=>[$col=>$key]];
            }
        }
        // All graph targets must be InnoDB. Do not copy if runtime DDL differs.
        $eng=array_column(self::read($d,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"),'ENGINE','TABLE_NAME');
        foreach($m as $t=>$v)self::need(strcasecmp((string)($eng[$t]??''),'InnoDB')===0,'GRAPH_NOT_INNODB');
        ksort($m);return $m;
    }
    static function key(string $t,array $r,array $m):string{return $t.':'.self::hash(self::pick($r,$m[$t]['keys']['PRIMARY']));}
    static function refKey(array $r,array $map):?array{
        $k=[];foreach($map as $c=>$p){if(($r[$c]??null)===null)return null;$k[$p]=$r[$c];}return $k;
    }
    static function originalRow(array $r):array{
        self::need(preg_match('/^\d{4}-\d{2}-\d{2}/D',$r['data']??'')===1&&!str_starts_with($r['data'],'0000-')&&substr($r['data'],0,10)<self::CUT,'GRAPH_NOT_HISTORICAL');
        return $r;
    }
    static function enrollmentRow(array $r):array{
        self::need(preg_match('/^\d{4}-\d{2}-\d{2}/D',$r['DATA_INSC']??'')===1&&!str_starts_with($r['DATA_INSC'],'0000-')&&substr($r['DATA_INSC'],0,10)<self::CUT,'GRAPH_ENROLLMENT_NOT_HISTORIC');return $r;
    }
    static function original(PDO $g,string $id):array{
        return self::originalRow(self::one(self::read($g,'SELECT id,num,import,E_FACT,data,factura_relacionada,num_comanda,data_pagament FROM factures WHERE id=?',[$id]),'GRAPH_ORIGINAL_MISSING'));
    }
    static function enrollment(PDO $g,string $id):array{
        return self::enrollmentRow(self::one(self::read($g,'SELECT ID,IDPAG,FACTURA_RELACIONADA,DATA_INSC FROM inscripcions WHERE ID=?',[$id]),'GRAPH_ENROLLMENT_MISSING'));
    }
    /** Bulk original/member reads are exact by the original primary key.
     * Keep absent and duplicate identities distinguishable until evidence. */
    static function sourceRows(PDO $d,array $ids,bool $invoices):array{
        $ids=array_values(array_unique(array_map('strval',$ids)));$out=[];
        $sql=$invoices?'SELECT id,num,import,E_FACT,data,factura_relacionada,num_comanda,data_pagament FROM factures WHERE id':'SELECT ID,IDPAG,FACTURA_RELACIONADA,DATA_INSC FROM inscripcions WHERE ID';
        $field=$invoices?'id':'ID';
        foreach(array_chunk($ids,128) as $chunk){
            $q=count($chunk)===1?$sql.'=?':$sql.' IN ('.implode(',',array_fill(0,count($chunk),'?')).')';
            foreach(self::read($d,$q,$chunk) as $r)$out[$r[$field]][]=$r;
        }
        return $out;
    }
    static function memberIds(string $t,array $r):array{
        $ids=[];foreach(['ID_INSC_ORIGEN','ID_INSC_DESTI','SOURCE_ENROLLMENT_ID','RESULT_ENROLLMENT_ID','ENROLLMENT_ID','TARGET_ENROLLMENT_ID'] as $c)if(!empty($r[$c]))$ids[]=$r[$c];
        if($t==='fact_rels'&&preg_match('/^INSCRIPC(?:IO|IONS)$/i',(string)($r['SOURCE_TYPE']??''))&&!empty($r['SOURCE_ID']))$ids[]=$r['SOURCE_ID'];
        if($t==='billing_profile_history'&&preg_match('/^(ENROLLMENT|INSCRIPCIO|INSCRIPCIONS)$/i',(string)$r['SUBJECT_TYPE'])&&ctype_digit($r['SUBJECT_ID']))$ids[]=$r['SUBJECT_ID'];
        return array_values(array_unique($ids));
    }
    // A run header is a shared historical container, not the identity of
    // every item in it. Keep the child's FK, but do not traverse siblings.
    const SHARED_PARENT=['enrollment_import_run'];
    static function reverseEdge(string $parent,string $child):bool{
        return !($parent==='enrollment_import_run'&&$child==='enrollment_import_item');
    }
    /** Exact typed requests, in the same order as the scalar traversal. */
    static function edgeRequests(array $m,string $t,array $r):array{
        $out=[];
        $refs=$m[$t]['refs']??[];
        if($t==='billing_profile_history'&&($r['SUBJECT_TYPE']??null)==='HISTORICAL_INVOICE')
            $refs['historical_invoice_subject']=['table'=>'factura','map'=>['SUBJECT_ID'=>'UUID_FACTURA']];
        foreach($refs as $ref){
            $k=self::refKey($r,$ref['map']);$p=$ref['table'];
            if($k===null||!isset($m[$p]))continue;
            $out[]=['table'=>$p,'key'=>$k,'limit'=>3,'parent'=>true,'map'=>$ref['map']];
        }
        foreach($m as $child=>$spec)foreach($spec['refs']??[] as $ref){
            if($ref['table']!==$t||!self::reverseEdge($t,$child))continue;
            $k=[];foreach($ref['map'] as $c=>$p){if(($r[$p]??null)===null)continue 2;$k[$c]=$r[$p];}
            $out[]=['table'=>$child,'key'=>$k,'limit'=>self::LIMIT+1,'parent'=>false];
        }
        if($t==='factura'&&isset($m['billing_profile_history'])&&!empty($r['UUID_FACTURA']))
            $out[]=['table'=>'billing_profile_history','key'=>['SUBJECT_TYPE'=>'HISTORICAL_INVOICE','SUBJECT_ID'=>$r['UUID_FACTURA']],'limit'=>self::LIMIT+1,'parent'=>false];
        return $out;
    }
    static function closure(PDO $d,array $m,string $table,array $seed,?array &$diagnostic=null,?DevHistoricalGraphReads $reads=null):array{
        $reads??=new DevHistoricalGraphReads($d);
        $all=[];$queue=[];$scheduled=[];$edges=[];$deadline=microtime(true)+45;
        $diagnostic=['rows'=>0,'edge'=>'ROOT','tables'=>[]];
        $enqueue=static function(string $t,array $r)use(&$queue,&$scheduled,$m,&$diagnostic):void{
            $key=self::key($t,$r,$m);if(isset($scheduled[$key]))return;
            self::need(count($scheduled)<self::LIMIT,'GRAPH_COMPONENT_LIMIT');
            $scheduled[$key]=true;$queue[]=[$t,$r];$diagnostic['rows']=count($scheduled);
            $diagnostic['tables'][$t]=($diagnostic['tables'][$t]??0)+1;
        };
        $enqueue($table,$seed);
        for($i=0;$i<count($queue);){
            self::need(microtime(true)<$deadline,'GRAPH_COMPONENT_BUDGET');
            // Prefetch a bounded frontier. A broad edge is never truncated:
            // the reader falls back to the original full bounded lookup.
            $end=min(count($queue),$i+16);$requests=[];
            for($j=$i;$j<$end;$j++){
                [$t,$r]=$queue[$j];$requests[$j]=self::edgeRequests($m,$t,$r);
            }
            $reads->prefetch(array_merge(...array_values($requests)));
            for(;$i<$end;$i++){
                self::need(microtime(true)<$deadline,'GRAPH_COMPONENT_BUDGET');
                [$t,$r]=$queue[$i];$key=self::key($t,$r,$m);
                $all[$key]=['table'=>$t,'row'=>$r];
                foreach($requests[$i] as $request){
                    $other=$request['table'];$parent=$request['parent'];
                    $diagnostic['edge']=$t.($parent?'>':'<').$other;
                    $rows=$reads->get($request);
                    if($parent){
                        $p=self::one($rows,'GRAPH_PARENT_MISSING');
                        $edges[$key][]=[self::key($other,$p,$m),$request['map']];
                    }
                    foreach($rows as $v)$enqueue($other,$v);
                }
            }
        }
        ksort($all);ksort($edges);$diagnostic['edge']='COMPLETE';return ['rows'=>$all,'edges'=>$edges];
    }
    static function receiptValues(string $col,string $value,array $schema=[]):array{
        if(trim($value)===''||preg_match('/^0+$/D',$value))return [];
        if($col!=='DS_ORDER')return [$value];
        $base=ltrim($value,'0');$type=$schema['cols'][$col][0]??'varchar(12)';
        $width=preg_match('/(?:var)?char\((\d+)\)/i',$type,$m)?min(64,(int)$m[1]):max(12,strlen($value));
        $values=[$value,$base];for($i=strlen($base)+1;$i<=$width;$i++)$values[]=str_pad($base,$i,'0',STR_PAD_LEFT);
        return array_values(array_unique($values));
    }
    static function receiptMatches(PDO $d,array $r,string $col,array $schema=[],bool $lock=false):array{
        $values=self::receiptValues($col,(string)($r[$col]??''),$schema);if(!$values)return [];
        // Indexed equality lookups, including leading-zero order aliases.
        $q='SELECT UUID_PAYMENT FROM payment_transaction WHERE TIPUS_MOVIMENT=? AND '.self::q($col).' IN ('.implode(',',array_fill(0,count($values),'?')).') LIMIT 2'.($lock?' FOR UPDATE':'');
        return self::read($d,$q,[$r['TIPUS_MOVIMENT'],...$values]);
    }
    static function sourceReceipts(PDO $d,array $r,array $schema=[]):void{
        foreach(['DS_ORDER','PROVIDER_REF','REFERENCIA_BANCARIA'] as $col)
            foreach(self::receiptMatches($d,$r,$col,$schema) as $v)
                self::need($v['UUID_PAYMENT']===$r['UUID_PAYMENT'],'GRAPH_DUPLICATE_SOURCE_RECEIPT');
    }
    // DEV imported source is split by the canonical mapa.json: invoices in
    // gestio_dev, enrollments in web_dev. PROD independently compares both.
    static function sourceCoverage(array $rows,int $id):bool{
        if(MigrationCoverageSupport::goodCoverage($rows,$id))return true;
        $r=$rows[0]??[];$key='HISTORIC|LEGACY:ASSO:'.$id;
        return count($rows)===1&&($r['UUID_FACTURA']??null)!==null&&($r['CLAIM_UUID']??null)===$r['UUID_FACTURA']
            &&($r['CLAIM_KEY']??null)===$key&&($r['IDEMPOTENCY_KEY']??null)===$key
            &&($r['ESTAT_FACTURA']??null)==='HISTORICAL'&&($r['ESTAT_AEAT']??null)==='NO_VERIFACTU'&&($r['SOURCE_CHANNEL']??null)==='MIGRACIO';
    }
    static function closedRun(array $r):bool{
        if(empty($r['COMPLETED_AT']))return false;
        $status=strtoupper((string)($r['STATUS']??''));
        if($status==='SNAPSHOT_COMPLETED')return isset($r['TOTAL_ROWS'],$r['ACCEPTED_ROWS'],$r['REUSED_ROWS'],$r['REJECTED_ROWS'])
            &&ctype_digit((string)$r['TOTAL_ROWS'])&&ctype_digit((string)$r['ACCEPTED_ROWS'])&&ctype_digit((string)$r['REUSED_ROWS'])&&ctype_digit((string)$r['REJECTED_ROWS'])
            &&(int)$r['TOTAL_ROWS']===(int)$r['ACCEPTED_ROWS']+(int)$r['REUSED_ROWS']+(int)$r['REJECTED_ROWS'];
        return in_array($status,['COMPLETED','FINISHED','DONE','APPLIED','SUCCESS','SUCCEEDED','COMPLETED_WITH_ERRORS','COMPLETED_WITH_WARNINGS','COMPLETED_WITH_HOLDS'],true);
    }
    static function evidence(PDO $d,PDO $history,PDO $web,array $graph,array $schema=[],array $prefetched=[]):array{
        $docs=[];$members=[];$occupied=false;$idpags=[];$originalIds=[];$memberIds=[];
        foreach($graph['rows'] as $n){
            if($n['table']==='historical_invoice_legacy_coverage'&&$n['row']['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES')$originalIds[]=$n['row']['SOURCE_ID'];
            array_push($memberIds,...self::memberIds($n['table'],$n['row']));
        }
        // Only reuse evidence read during the current read-only tick.
        $originalRows=$prefetched['originals']??[];$covered=$prefetched['coverage']??[];
        $origMissing=array_values(array_diff($originalIds,$prefetched['ids']??[]));
        $originalRows+=self::sourceRows($history,$origMissing,true);
        $covered+=MigrationCoverageSupport::coverage($d,array_map('intval',$origMissing));
        $memberRows=self::sourceRows($web,$memberIds,false);
        foreach($graph['rows'] as $n){
            $t=$n['table'];$r=$n['row'];
            if($t==='historical_invoice_legacy_coverage'){
                self::need($r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES','GRAPH_FOREIGN_CLAIM');$id=$r['SOURCE_ID'];
                $orig=self::originalRow(self::one($originalRows[$id]??[],'GRAPH_ORIGINAL_MISSING'));$f=$covered[$id]??[];
                self::need(self::sourceCoverage($f,(int)$id)&&MigrationCoverageSupport::fieldMatch($f[0],['NUM_VISIBLE'=>$orig['num'],'TOTAL'=>$orig['import'],'E_FACT'=>$orig['E_FACT']],['TOTAL']),'GRAPH_DEV_ORIGINAL_DRIFT');
                $docs[$id]=$orig;
            }
            if(in_array($t,['payment_transaction','payment_allocation','enrollment_fund_movement','credit_balance'],true))$occupied=true;
            if($t==='payment_transaction'){
                self::need($r['ESTAT']==='CONFIRMED'&&in_array($r['TIPUS_MOVIMENT'],['CHARGE','REFUND'],true)&&!str_starts_with($r['DATA_MOVIMENT'],'0000-')&&substr($r['DATA_MOVIMENT'],0,10)<self::CUT,'GRAPH_NONHISTORIC_PAYMENT');
                self::sourceReceipts($d,$r,$schema['payment_transaction']??[]);
            }
            if($t==='enrollment_import_run')self::need(self::closedRun($r),'GRAPH_IMPORT_RUN_NOT_CLOSED');
            if($t==='commercial_operation')self::need(empty($r['UUID_INTENT'])&&($r['STATUS']??null)==='HISTORICAL','GRAPH_NATIVE_OPERATION');
            if($t==='operational_event')self::need(str_starts_with((string)($r['OPERATION_TYPE']??''),'HISTORICAL_')&&($r['SOURCE_CHANNEL']??null)==='MIGRACIO','GRAPH_NATIVE_EVENT');
            foreach(self::memberIds($t,$r) as $id)
                if(!isset($members[$id]))$members[$id]=self::enrollmentRow(self::one($memberRows[$id]??[],'GRAPH_ENROLLMENT_MISSING'));
            if(!empty($r['IDPAG']))$idpags[$r['IDPAG']]=true;
            foreach(['IDEMPOTENCY_KEY','SOURCE_CHANNEL','SOURCE_TYPE'] as $c)
                self::need(!preg_match('/(^|[|:_-])(QA|TEST|DEMO|SIMULATION)([|:_-]|$)/i',(string)($r[$c]??'')),'GRAPH_QA');
        }
        // Every invoice must be anchored to a real original; no native invoices.
        $uuids=[];foreach($graph['rows'] as $n)if($n['table']==='historical_invoice_legacy_coverage')$uuids[$n['row']['UUID_FACTURA']]=true;
        foreach($graph['rows'] as $n)if($n['table']==='factura')self::need(isset($uuids[$n['row']['UUID_FACTURA']]),'GRAPH_UNCLAIMED_INVOICE');
        // Standalone operation/import must carry exact historical enrollment
        // evidence and explicit migration provenance (not just an old IDPAG).
        if(!$docs){
            self::need($members!==[],'GRAPH_UNANCHORED');
            $proven=false;foreach($graph['rows'] as $n)if(preg_match('/MIGRACI|HISTORIC|LEGACY_IMPORT/i',(string)($n['row']['SOURCE_CHANNEL']??'').'|'.($n['row']['SOURCE_TYPE']??'').'|'.($n['row']['IDEMPOTENCY_KEY']??'').'|'.($n['row']['CHANGE_REASON']??'')))$proven=true;
            self::need($proven,'GRAPH_UNANCHORED');
        }
        foreach($members as $e)if(!empty($e['IDPAG']))$idpags[$e['IDPAG']]=true;
        self::validateEconomic($graph['rows']);
        ksort($docs);ksort($members);ksort($idpags);
        return ['originals'=>$docs,'members'=>$members,'occupied'=>$occupied,'idpags'=>array_keys($idpags)];
    }
    static function validateEconomic(array $nodes):void{
        $payments=[];$alloc=[];$refs=[];
        foreach($nodes as $n){$r=$n['row'];
            if($n['table']==='payment_transaction'){
                $u=$r['UUID_PAYMENT'];$payments[$u]=MigrationEconomic::dbCents($r['IMPORT']);
                self::need($payments[$u]>0,'GRAPH_PAYMENT_AMOUNT');
                foreach(['DS_ORDER','PROVIDER_REF','REFERENCIA_BANCARIA'] as $c)if(self::receiptValues($c,(string)($r[$c]??''))!==[]){
                    $v=$c==='DS_ORDER'?ltrim($r[$c],'0'):$r[$c];$h=self::hash([$c,$r['TIPUS_MOVIMENT'],$v]);
                    self::need(!isset($refs[$h])||$refs[$h]===$u,'GRAPH_DUPLICATE_SOURCE_RECEIPT');$refs[$h]=$u;
                }
            }elseif($n['table']==='payment_allocation'){
                $u=$r['UUID_PAYMENT'];$v=MigrationEconomic::dbCents($r['IMPORT_ASSIGNAT']);
                self::need($v>0,'GRAPH_ALLOCATION_AMOUNT');$alloc[$u]=($alloc[$u]??0)+$v;
            }
        }
        foreach($alloc as $u=>$n)self::need(isset($payments[$u])&&$n<=$payments[$u],'GRAPH_ALLOCATION_TOTAL');
    }
    static function identities(string $t,array $r,array $s):array{
        $ks=[];foreach([...array_values($s['keys']),...(self::NATURAL[$t]??[])] as $cols){
            if(in_array($s['auto']??'', $cols,true)||array_diff($cols,array_keys($r)))continue;
            $k=self::pick($r,$cols);if(in_array(null,$k,true)&&!in_array($cols,self::NATURAL[$t]??[],true))continue;
            $ks[self::hash($k)]=$k;
        }
        return array_values($ks);
    }
    static function equal(string $t,array $wanted,array $actual,array $s):bool{
        // Actual logical UUID can differ when a unique business identity maps it;
        // never ignore value-bearing fields or historical occurrence timestamps.
        $ignore=[...($s['generated']??[]),$s['auto']??'','CREATED_AT','UPDATED_AT','RECORDED_AT'];
        foreach($s['keys']['PRIMARY'] as $c)if(str_starts_with($c,'UUID_')&&count($s['keys']['PRIMARY'])===1)$ignore[]=$c;
        foreach($wanted as $k=>$v)if(!in_array($k,$ignore,true)&&(!array_key_exists($k,$actual)||$actual[$k]!==$v))return false;
        return true;
    }
    static function candidate(PDO $d,string $t,array $r,array $s,bool $lock,?DevHistoricalGraphReads $reads=null):?array{
        $matches=[];$ids=self::identities($t,$r,$s);self::need($ids!==[],'GRAPH_NO_IDENTITY');
        $requests=array_map(static fn($key)=>['table'=>$t,'key'=>$key,'limit'=>3],$ids);
        if(!$lock){$reads??=new DevHistoricalGraphReads($d);$reads->prefetch($requests);}
        foreach($requests as $request){
            $rows=$lock?self::find($d,$t,$request['key'],true,3):$reads->get($request);
            self::need(count($rows)<=1,'GRAPH_AMBIGUOUS_IDENTITY');
            if($rows)$matches[self::hash(self::pick($rows[0],$s['keys']['PRIMARY']))]=$rows[0];
        }
        self::need(count($matches)<=1,'GRAPH_IDENTITY_COLLISION');return $matches?reset($matches):null;
    }
    /** Batch INSERT only for rows whose identity is already known. AUTO IDs
     * need lastInsertId per row; do not assume sequence/contiguity. */
    static function insertMany(PDO $d,string $t,array $rows,array $s):array{
        self::need($d->inTransaction()&&in_array($t,array_diff(self::TABLES,self::DOC),true)&&$rows!==[],'GRAPH_INSERT_BATCH');
        if(isset($s['auto'])||in_array($t,['payment_transaction','billing_profile_history'],true)||count($rows)===1){
            $out=[];foreach($rows as $k=>$r)$out[$k]=self::insert($d,$t,$r,$s);return $out;
        }
        $clean=[];foreach($rows as $k=>$r){
            foreach($s['generated']??[] as $c)unset($r[$c]);
            $clean[$k]=self::row($r);
        }
        $cols=array_keys(reset($clean));self::need($cols!==[],'GRAPH_INSERT_BATCH');
        $out=[];$size=max(1,min(32,intdiv(2000,count($cols))));
        foreach(array_chunk($clean,$size,true) as $chunk){
            $args=[];$values=[];$tuple='('.implode(',',array_fill(0,count($cols),'?')).')';
            foreach($chunk as $k=>$r){
                self::need(array_keys($r)===$cols,'GRAPH_INSERT_BATCH_SCHEMA');
                array_push($args,...array_values($r));$values[]=$tuple;$out[$k]=$r;
            }
            $q='INSERT INTO '.self::q($t).' ('.implode(',',array_map([self::class,'q'],$cols)).') VALUES '.implode(',',$values);
            $st=$d->prepare($q);$st->execute($args);self::need($st->rowCount()===count($chunk),'GRAPH_INSERT_BATCH_COUNT');
        }
        return $out;
    }
    static function insert(PDO $d,string $t,array $row,array $s):array{
        foreach([...($s['generated']??[]),$s['auto']??''] as $c)unset($row[$c]);
        $cols=array_keys($row);$st=$d->prepare('INSERT INTO '.self::q($t).' ('.implode(',',array_map([self::class,'q'],$cols)).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')');
        $st->execute(array_values($row));self::need($st->rowCount()===1,'GRAPH_INSERT');
        if(isset($s['auto']))$row[$s['auto']]=$d->lastInsertId();
        return self::row($row);
    }
}

/** Tick-local bounded lookup cache. The SQL server labels each indexed probe,
 * so collation, NULL-safe equality and composite key semantics are unchanged.
 * Only read-only lookups use this reader; APPLY locking reads remain scalar. */
final class DevHistoricalGraphReads
{
    const PROBE=65;
    const BATCH=24;
    private array $cache=[];
    private int $rows=0;
    public int $queries=0;
    public int $batched=0;
    public function __construct(private PDO $db){}
    static function id(array $r):string{
        $key=$r['key'];ksort($key);return DevHistoricalGraph::hash([$r['table'],$key,$r['limit']]);
    }
    private function put(string $h,array $rows):void{
        if(count($rows)>4096)return;
        if(isset($this->cache[$h]))return;
        while($this->cache&&(count($this->cache)>=2048||$this->rows+count($rows)>8192)){
            $k=array_key_first($this->cache);$this->rows-=count($this->cache[$k]);unset($this->cache[$k]);
        }
        $this->cache[$h]=$rows;$this->rows+=count($rows);
    }
    /** Build one UNION ALL of exact LIMITed indexed probes for a single
     * table. Each wide branch is probed to 65, not to 20k simultaneously. */
    static function sql(array $requests):array{
        DevHistoricalGraph::need(count($requests)>0&&count($requests)<=self::BATCH,'GRAPH_BATCH_SIZE');
        $sql=[];$args=[];$table=$requests[0]['table'];
        foreach(array_values($requests) as $i=>$req){
            DevHistoricalGraph::need($req['table']===$table&&in_array($table,DevHistoricalGraph::TABLES,true)&&$req['key']!==[]&&in_array($req['limit'],[3,DevHistoricalGraph::LIMIT+1],true),'GRAPH_QUERY');
            $w=[];foreach($req['key'] as $c=>$v){$w[]=DevHistoricalGraph::q($c).' <=> ?';$args[]=$v;}
            $sql[]='(SELECT '.$i.' AS __prisma_graph_probe, t.* FROM '.DevHistoricalGraph::q($table).' t WHERE '.implode(' AND ',$w).' LIMIT '.min(self::PROBE,$req['limit']).')';
        }
        return [implode(' UNION ALL ',$sql),$args];
    }
    function prefetch(array $requests):void{
        $by=[];
        foreach($requests as $r){
            $h=self::id($r);if(!isset($this->cache[$h]))$by[$r['table']][$h]=$r;
        }
        foreach($by as $group)foreach(array_chunk($group,self::BATCH,true) as $chunk){
            // Singleton requests are left to get(); avoid extra work on
            // preloaded seeds later discovered in another connected graph.
            if(count($chunk)<2)continue;
            [$sql,$args]=self::sql(array_values($chunk));
            $result=DevHistoricalGraph::read($this->db,$sql,$args);$this->queries++;$this->batched+=count($chunk);
            $buckets=array_fill(0,count($chunk),[]);
            foreach($result as $row){
                $tag=$row['__prisma_graph_probe']??null;
                DevHistoricalGraph::need(is_string($tag)&&ctype_digit($tag)&&isset($buckets[(int)$tag]),'GRAPH_BATCH_TAG');
                unset($row['__prisma_graph_probe']);$buckets[(int)$tag][]=$row;
            }
            $i=0;foreach($chunk as $h=>$r){
                $rows=$buckets[$i++];$max=min(self::PROBE,$r['limit']);
                DevHistoricalGraph::need(count($rows)<=$max,'GRAPH_BATCH_LIMIT');
                // A full probe of a wide edge is inconclusive; get() performs
                // the original scalar lookup (and original fan-out guard).
                if($r['limit']>$max&&count($rows)===$max)continue;
                $this->put($h,$rows);
            }
        }
    }
    function get(array $r):array{
        $h=self::id($r);
        if(isset($this->cache[$h])){
            $rows=$this->cache[$h];DevHistoricalGraph::need(count($rows)<$r['limit'],'GRAPH_FANOUT');return $rows;
        }
        $this->queries++;
        $rows=DevHistoricalGraph::find($this->db,$r['table'],$r['key'],false,$r['limit']);
        $this->put($h,$rows);return $rows;
    }
}
