<?php
declare(strict_types=1);
/** Compare the sealed graph metadata with the live target, without DDL.
 * Names of equivalent UNIQUE/FK constraints and physical column order do not
 * determine graph identity. Never drop a key, a reference or a column, change
 * a type, assume a default, or coerce source payloads to fit a target. */
final class DevHistoricalGraphSchemaCompatibility
{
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
        return $out;
    }
    static function compatible(array $comparison,string $t):bool {
        return in_array($comparison[$t]['status']??null,['IDENTICAL','EQUIVALENT'],true);
    }
}
