<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
/** Read-only classification of exactly the GRAPH_ORIGINAL_CHANGED cohort.
 * Classification is evidence for later reconstruction, never a new READY. */
final class DevGraphOriginalReview {
    const FORMAT='PRISMA_GRAPH_ORIGINAL_REVIEW_V1';
    const RUN='prod-historical-bulk-20270102-03';
    const PREVIEW='2dfa7bc79bd14aafdcc3d805f473c3c0dbc508f06fcc63799eeba6aa8b42806a';
    const MANIFEST='d13bdaf0a3c6ac6ed7421975310c6d259fa0d55e41f4a46ec39b44757c8fb75f';
    const TOTAL=56422;
    const FIELDS=['id','num','import','E_FACT','data','factura_relacionada','num_comanda','data_pagament'];
    const PAYMENT_FIELDS=['num_comanda','data_pagament'];
    const ORDER=['ORIGINAL_EXACT_NOW'=>0,'AMOUNT_REPRESENTATION_ONLY'=>1,'PAYMENT_METADATA_ONLY'=>2,'FISCAL_OR_IDENTITY_DIFFERENCE'=>3,'ORIGINAL_INVALID_OR_MISSING'=>4];
    static function need(bool $b,string $code):void{if(!$b)throw new DomainException($code);}
    static function cohort(array $m,array $p):array{
        self::need(($p['format']??null)===DevHistoricalGraph::FORMAT&&($p['environment']??null)==='production'&&($p['mode']??null)==='PREVIEW'&&($p['status']??null)==='FINISHED'&&($p['run']??null)===self::RUN&&($p['manifest_sha256']??null)===self::MANIFEST&&($p['hold_counts']['GRAPH_ORIGINAL_CHANGED']??null)===self::TOTAL&&($p['flags_changed']??null)===0&&($p['inserted_this_run']??null)===0,'ORIGINAL_REVIEW_PREVIEW');
        $ids=array_filter($p['holds']??[],static fn($v)=>$v==='GRAPH_ORIGINAL_CHANGED');self::need(count($ids)===self::TOTAL,'ORIGINAL_REVIEW_COHORT');
        $ready=[];foreach($p['ready_pages']??[] as $page)foreach($page['components']??[] as $sha)$ready[$sha]=true;
        self::need(count($ready)===($p['ready_count']??null),'ORIGINAL_REVIEW_READY_INDEX');
        $eligible=[];foreach($m['components']??[] as $item){$h=$item['sha']??null;if(!isset($ids[$h]))continue;self::need(!isset($ready[$h])&&!isset($eligible[$h])&&$item['hold']===null,'ORIGINAL_REVIEW_COHORT');$eligible[$h]=$item;}
        self::need(count($eligible)===self::TOTAL,'ORIGINAL_REVIEW_COHORT');return array_values($eligible);
    }
    /** Exact signed cents only. No rounding, currency reinterpretation,
     * tolerance or NULL/zero equivalence. */
    static function cents(mixed $v):?int{
        if(!is_string($v)||!preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',$v,$m))return null;
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
    }
    static function originals(array $artifact):array{
        self::need(($artifact['format']??null)===DevHistoricalGraph::FORMAT&&is_array($artifact['graph']['evidence']['originals']??null)&&$artifact['graph']['evidence']['originals']!==[],'ORIGINAL_REVIEW_EVIDENCE');
        $out=[];foreach($artifact['graph']['evidence']['originals'] as $id=>$row){
            self::need(is_array($row)&&ctype_digit((string)$id)&&isset($row['id'])&&(string)$row['id']===(string)$id,'ORIGINAL_REVIEW_ID');
            foreach(self::FIELDS as $f)self::need(array_key_exists($f,$row),'ORIGINAL_REVIEW_COLUMN');
            self::need(count($row)===count(self::FIELDS),'ORIGINAL_REVIEW_COLUMN');$out[$id]=DevHistoricalGraph::row($row);
        }return $out;
    }
    static function case(array $from,array $rows):array{
        if(count($rows)!==1)return ['route'=>'ORIGINAL_INVALID_OR_MISSING','reason'=>count($rows)===0?'MISSING':'AMBIGUOUS','diff'=>[]];
        $now=DevHistoricalGraph::row($rows[0]);$diff=[];
        if(count($now)!==count(self::FIELDS))return ['route'=>'ORIGINAL_INVALID_OR_MISSING','reason'=>'COLUMN_SET','diff'=>[]];
        foreach(self::FIELDS as $f){if(!array_key_exists($f,$now))return ['route'=>'ORIGINAL_INVALID_OR_MISSING','reason'=>'COLUMN_SET','diff'=>[]];if($from[$f]!==$now[$f])$diff[$f]=['dev'=>$from[$f],'gestio'=>$now[$f]];}
        if(($from['id']??null)!==($now['id']??null)||!is_string($now['data'])||!preg_match('/^\d{4}-\d{2}-\d{2}/D',$now['data'])||str_starts_with($now['data'],'0000-')||substr($now['data'],0,10)>=DevHistoricalGraph::CUT)return ['route'=>'ORIGINAL_INVALID_OR_MISSING','reason'=>'IDENTITY_OR_DATE','diff'=>$diff];
        if(!$diff)return ['route'=>'ORIGINAL_EXACT_NOW','reason'=>'EXACT','diff'=>[]];
        if(array_keys($diff)===['import']&&self::cents($from['import'])!==null&&self::cents($from['import'])===self::cents($now['import']))return ['route'=>'AMOUNT_REPRESENTATION_ONLY','reason'=>'EXACT_CENTS','diff'=>$diff];
        if(!array_diff(array_keys($diff),self::PAYMENT_FIELDS))return ['route'=>'PAYMENT_METADATA_ONLY','reason'=>'PROVENANCE_REVIEW','diff'=>$diff];
        return ['route'=>'FISCAL_OR_IDENTITY_DIFFERENCE','reason'=>'ORIGINAL_REVIEW','diff'=>$diff];
    }
    static function component(array $orig,array $fetched):array{
        $route='ORIGINAL_EXACT_NOW';$fields=[];$cases=[];
        foreach($orig as $id=>$r){$case=self::case($r,$fetched[$id]??[]);if(self::ORDER[$case['route']]>self::ORDER[$route])$route=$case['route'];foreach(array_keys($case['diff']) as $field)$fields[$field]=true;$cases[]=['original_id'=>(string)$id]+$case;}
        $keys=array_keys($fields);sort($keys,SORT_STRING);
        return ['route'=>$route,'fields'=>$keys,'signature'=>$keys?implode('+',$keys):($route==='ORIGINAL_EXACT_NOW'?'EXACT':'MISSING_OR_INVALID'),'originals'=>$cases,'apply_authorized'=>false];
    }
}
