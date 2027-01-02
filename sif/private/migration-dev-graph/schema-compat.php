<?php
declare(strict_types=1);
/** Compare the sealed graph metadata with the live target, without DDL.
 * Names of equivalent UNIQUE/FK constraints and physical column order do not
 * determine graph identity. Never drop a key, a reference or a column, change
 * a type, assume a default, or coerce source payloads to fit a target.
 * A precisely enumerated absent physical FK can be enforced per graph. */
final class DevHistoricalGraphSchemaCompatibility
{
    // Exact 32 absent references in the observed PROD run 02. This is not a
    // wildcard for all absent foreign keys. Every field and parent is pinned.
    const ABSENT_FK_POLICY=[
        'course_change_event'=>[
            ['table'=>'course_change_event','map'=>['PARENT_UUID_EVENT'=>'UUID_EVENT']],
        ],
        'enrollment_cancellation_event'=>[
            ['table'=>'operational_event','map'=>['UUID_OPERATIONAL_EVENT'=>'UUID_OPERATIONAL_EVENT']],
            ['table'=>'payment_transaction','map'=>['UUID_REFUND_PAYMENT'=>'UUID_PAYMENT']],
            ['table'=>'factura','map'=>['UUID_RECTIFYING_INVOICE'=>'UUID_FACTURA']],
            ['table'=>'credit_balance','map'=>['UUID_CREDIT'=>'UUID_CREDIT']],
        ],
        'enrollment_fund_movement'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
            ['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']],
            ['table'=>'factura_linia','map'=>['ID_FACTURA_LINIA'=>'ID']],
        ],
        'enrollment_fund_movement_provenance'=>[
            ['table'=>'historical_fund_fiscal_slice','map'=>['SOURCE_FISCAL_LINE_ID'=>'ID_FACTURA_LINIA','UUID_SOURCE_MOVEMENT'=>'UUID_MOVEMENT']],
            ['table'=>'enrollment_fund_movement','map'=>['UUID_SOURCE_MOVEMENT'=>'UUID_MOVEMENT']],
            ['table'=>'enrollment_fund_movement','map'=>['UUID_MOVEMENT'=>'UUID_MOVEMENT']],
        ],
        'enrollment_import_item'=>[
            ['table'=>'enrollment_import_run','map'=>['UUID_IMPORT_RUN'=>'UUID_IMPORT_RUN']],
        ],
        'factura_linia'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
        ],
        'factura_rectificacio'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA_RECTIFICATIVA'=>'UUID_FACTURA']],
            ['table'=>'factura','map'=>['UUID_FACTURA_RECTIFICADA'=>'UUID_FACTURA']],
        ],
        'historical_fund_fiscal_link'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
            ['table'=>'factura_linia','map'=>['ID_FACTURA_LINIA'=>'ID']],
            ['table'=>'enrollment_fund_movement','map'=>['UUID_MOVEMENT'=>'UUID_MOVEMENT']],
        ],
        'historical_fund_fiscal_slice'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
            ['table'=>'factura_linia','map'=>['ID_FACTURA_LINIA'=>'ID']],
            ['table'=>'enrollment_fund_movement','map'=>['UUID_MOVEMENT'=>'UUID_MOVEMENT']],
        ],
        'historical_invoice_legacy_coverage'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
        ],
        'invoice_before_payment_coverage'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
        ],
        'operation_line_invoice_link'=>[
            ['table'=>'commercial_operation_line','map'=>['UUID_LINE'=>'UUID_LINE']],
            ['table'=>'factura_linia','map'=>['FACTURA_LINE_ID'=>'ID']],
        ],
        'operational_event'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
            ['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']],
        ],
        'payment_allocation'=>[
            ['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']],
            ['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']],
        ],
        'payment_external_receipt_claim'=>[
            ['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']],
        ],
        'shared_receipt_fund_ownership'=>[
            ['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']],
            ['table'=>'enrollment_fund_movement','map'=>['UUID_MOVEMENT'=>'UUID_MOVEMENT']],
        ],
    ];
    static function canonical(array $s):array {
        $columns=$s['cols']??[];ksort($columns);
        $unique=[];foreach($s['keys']??[] as $name=>$cols){
            if($name==='PRIMARY')continue;
            $unique[DevHistoricalGraph::hash($cols)]=$cols;
        }ksort($unique);
        $refs=[];foreach($s['refs']??[] as $ref){
            $map=$ref['map'];ksort($map);
            $r=['table'=>$ref['table'],'map'=>$map];$refs[DevHistoricalGraph::hash($r)]=$r;
        }ksort($refs);
        $generated=$s['generated']??[];sort($generated,SORT_STRING);
        // Unknown metadata is not silently discarded.
        $other=array_diff_key($s,array_flip(['cols','keys','refs','auto','generated']));ksort($other);
        return ['columns'=>$columns,'primary'=>$s['keys']['PRIMARY']??null,'unique'=>array_values($unique),
            'references'=>array_values($refs),'auto'=>$s['auto']??null,'generated'=>$generated,'other'=>$other];
    }
    static function compare(array $source,array $target):array {
        $out=[];$tables=array_unique([...array_keys($source),...array_keys($target)]);sort($tables,SORT_STRING);
        foreach($tables as $t){
            if(!isset($source[$t],$target[$t])){
                $out[$t]=['status'=>isset($source[$t])?'MISSING_TARGET':'TARGET_ONLY',
                    'source_present'=>isset($source[$t]),'target_present'=>isset($target[$t])];continue;
            }
            $a=self::canonical($source[$t]);$b=self::canonical($target[$t]);$diff=[];
            foreach($a['columns'] as $name=>$col)if(!array_key_exists($name,$b['columns'])||$b['columns'][$name]!==$col)
                $diff['columns'][$name]=['source'=>$col,'target'=>$b['columns'][$name]??null];
            foreach($b['columns'] as $name=>$col)if(!array_key_exists($name,$a['columns']))
                $diff['columns'][$name]=['source'=>null,'target'=>$col];
            foreach(['primary','unique','references','auto','generated','other'] as $k)
                if($a[$k]!==$b[$k])$diff[$k]=['source'=>$a[$k],'target'=>$b[$k]];
            $out[$t]=['status'=>$diff?'INCOMPATIBLE':($source[$t]===$target[$t]?'IDENTICAL':'EQUIVALENT'),'differences'=>$diff];
        }
        // A missing physical FK is not a loss of graph semantics if the
        // parent key remains unique, the schema otherwise matches, and the
        // graph writer checks the exact source edge and actual target mapping.
        foreach($out as $t=>&$info){
            if($info['status']!=='INCOMPATIBLE'||array_keys($info['differences'])!==['references'])continue;
            $diff=$info['differences']['references'];$missing=[];$extra=false;
            foreach($diff['target'] as $ref)if(!in_array($ref,$diff['source'],true)){$extra=true;break;}
            if($extra)continue;
            foreach($diff['source'] as $ref)if(!in_array($ref,$diff['target'],true))$missing[]=$ref;
            if(!$missing)continue;
            foreach($missing as $ref){
                $p=$ref['table'];$map=$ref['map'];
                if(!in_array($ref,self::ABSENT_FK_POLICY[$t]??[],true)||!isset($target[$p],$source[$p])||!self::uniqueParent($target[$p],$map))continue 2;
                $pa=self::canonical($source[$p]);$pb=self::canonical($target[$p]);
                unset($pa['references'],$pb['references']);
                if($pa!==$pb)continue 2;
                foreach($map as $c=>$pc)if(!isset($source[$t]['cols'][$c],$target[$t]['cols'][$c],$source[$p]['cols'][$pc],$target[$p]['cols'][$pc]))continue 3;
            }
            $info['status']='LOGICAL_FK_REQUIRED';$info['logical_foreign_keys']=$missing;
        }unset($info);
        return $out;
    }
    static function uniqueParent(array $s,array $map):bool {
        $columns=array_values($map);sort($columns,SORT_STRING);
        foreach($s['keys']??[] as $key){
            $k=array_values($key);sort($k,SORT_STRING);
            if($k===$columns)return true;
        }
        return false;
    }
    /** All compensated references must match a sealed typed graph edge and
     * an exact source parent. Null references stay null (MATCH SIMPLE).
     * This never discovers/adds a parent, nor strips/rebuilds any graph. */
    static function logicalEdges(array $comparison,array $schema,array $g):array {
        $checks=[];
        foreach($g['rows'] as $childKey=>$node){
            $t=$node['table'];$r=$node['row'];$refs=$comparison[$t]['logical_foreign_keys']??[];
            if(!$refs)continue;
            DevHistoricalGraph::need(DevHistoricalGraph::key($t,$r,$schema)===$childKey,'GRAPH_LOGICAL_FK_SOURCE_KEY');
            foreach($refs as $ref){
                $map=$ref['map'];$p=$ref['table'];$matches=[];
                foreach($map as $col=>$pc)DevHistoricalGraph::need(array_key_exists($col,$r),'GRAPH_LOGICAL_FK_SOURCE_COLUMN');
                $key=DevHistoricalGraph::refKey($r,$map);
                foreach($g['edges'][$childKey]??[] as $edge){
                    [$parentKey,$edgeMap]=$edge;ksort($edgeMap);
                    if($edgeMap!==$map)continue;
                    $parent=$g['rows'][$parentKey]??null;
                    DevHistoricalGraph::need(is_array($parent),'GRAPH_LOGICAL_FK_PARENT_MISSING');
                    if($parent['table']!==$p)continue;
                    DevHistoricalGraph::need($key!==null&&DevHistoricalGraph::key($p,$parent['row'],$schema)===$parentKey,'GRAPH_LOGICAL_FK_SOURCE_KEY');
                    foreach($key as $pc=>$wanted)DevHistoricalGraph::need(array_key_exists($pc,$parent['row'])&&$parent['row'][$pc]===$wanted,'GRAPH_LOGICAL_FK_SOURCE_VALUE');
                    $matches[$parentKey]=true;
                }
                DevHistoricalGraph::need(count($matches)===($key===null?0:1),'GRAPH_LOGICAL_FK_PARENT_MISSING');
                $checks[]=['child'=>$childKey,'parent'=>$key===null?null:array_key_first($matches),'map'=>$map];
            }
        }
        return $checks;
    }
    /** Called inside the target transaction, after all nodes have been
     * mapped through normal candidate/anchor/insert logic. Repeated on the
     * actual post-INSERT read before commit; a lost parent cannot pass. */
    static function verifyMapped(array $checks,array $mapped):void {
        foreach($checks as $check){
            $child=$mapped[$check['child']]??null;$parentKey=$check['parent'];$map=$check['map'];
            DevHistoricalGraph::need(is_array($child),'GRAPH_LOGICAL_FK_TARGET_CHILD');
            foreach($map as $c=>$pc)DevHistoricalGraph::need(array_key_exists($c,$child),'GRAPH_LOGICAL_FK_TARGET_CHILD');
            if($parentKey===null){
                DevHistoricalGraph::need(DevHistoricalGraph::refKey($child,$map)===null,'GRAPH_LOGICAL_FK_TARGET_VALUE');
                continue;
            }
            $parent=$mapped[$parentKey]??null;
            DevHistoricalGraph::need(is_array($parent),'GRAPH_LOGICAL_FK_TARGET_PARENT');
            foreach($map as $c=>$pc)DevHistoricalGraph::need(array_key_exists($pc,$parent)&&$parent[$pc]!==null&&$child[$c]===$parent[$pc],'GRAPH_LOGICAL_FK_TARGET_VALUE');
        }
    }
    static function compatible(array $comparison,string $t):bool {
        return in_array($comparison[$t]['status']??null,['IDENTICAL','EQUIVALENT','LOGICAL_FK_REQUIRED'],true);
    }
}
