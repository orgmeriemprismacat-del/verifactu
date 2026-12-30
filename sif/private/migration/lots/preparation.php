<?php
declare(strict_types=1);
// Only the observation cron; no apply engine, approvals, or generated SQL.
if (!defined('PRISMA_MIGRATION_ANALYSIS')) exit(1);
require_once __DIR__.'/analysis-db.php';

final class MigrationPreparation
{
    const VERSION='20261230-01';
    const SHARDS=16;
    const GROUP_LIMIT=100;
    const STRUCTURES=['course_enrollment_pricing_snapshot','usoc_affiliate_enrollment_price_snapshot','course_enrollment_temporal_snapshot','course_enrollment_stacked_coupon_snapshot','uc091_group_quote_snapshot','usoc_enrollment_contract_quote','idpag_sequence'];
    const FORMAT='OBSERVATIONAL_CANDIDATES_NOT_EXECUTABLE';
    public static function check(bool $ok,string $code='PREPARATION_INVALID'):void{MigrationLiveAnalysis::check($ok,$code);}
    public static function hash(mixed $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
    public static function ordered(array $map):array{
        // Same dependencies as original DEV planner and production WEB census.
        $first=['curs','preu','perfils','provincies','personal','cursos','packs','descomptes','promocions','info_pack','descomptes_grup','respGrups'];
        $keys=[...array_intersect($first,array_keys($map)),...array_diff(array_keys($map),$first,['inscripcions','factures']),'inscripcions','factures'];
        self::check(count($keys)===count($map)&&!array_diff($keys,array_keys($map)),'CATALOG');
        return $keys;
    }
    public static function cents(mixed $v):?int{
        if(!is_string($v)||!preg_match('/^(-?)([0-9]{1,10})\.([0-9]{2})$/D',$v,$m))return null;
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)$m[3]);
    }
    public static function positive(mixed $v):bool{return is_string($v)&&preg_match('/^[1-9][0-9]{0,9}$/D',$v)===1;}
    public static function date(mixed $v):bool{
        return is_string($v)&&preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$v,$m)===1&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
    // A priority signals operational risk, never a fiscal/payment conclusion.
    public static function priority(array $r,?array $course,string $asOf):array{
        $net=self::cents($r['A_PAGAR']??null);$paid=self::cents($r['PAGAMENT']??null);
        $type=(string)($r['TIPUS_INSC']??'');$state=(string)($r['INSC CURS']??'');
        $discount=(string)($r['TIPUS_DESC']??'');
        $reasons=[];
        if($net===null||$paid===null||$net<0||$paid<0||$paid>$net)$reasons[]='BALANCE_REVIEW';
        elseif($net>$paid)$reasons[]='PENDING_LEGACY_BALANCE';
        // Never infer that a closed course is fully settled from the date alone.
        if(!$course||$course['n']!=='1'||!self::date($course['end']??null))$reasons[]='EDITION_REVIEW';
        elseif($course['end']>=$asOf)$reasons[]='CURRENT_OR_FUTURE_EDITION';
        if(!in_array($type,['I','','R','P','G'],true))$reasons[]='PRODUCT_REVIEW';
        if(!in_array($state,['0','1','M'],true))$reasons[]='STATE_REVIEW';
        $cancel=$r['DATA_BAIXA']??null;
        if($cancel!==null&&$cancel!==''&&!str_starts_with((string)$cancel,'0000-00-00'))$reasons[]='CANCELLATION_REVIEW';
        if(!self::positive($r['IDPAG']??null))$reasons[]='PAYMENT_SCOPE_REVIEW';
        if($paid!==null&&$paid>0&&!self::positive($r['FACTURA_RELACIONADA']??null))$reasons[]='FISCAL_FAMILY_REVIEW';
        if(!in_array((string)($r['FRACCIONAT']??''),['0','1'],true))$reasons[]='FRACTION_REVIEW';
        if(!preg_match('/^[0-9]{1,2}$/D',$discount))$reasons[]='DISCOUNT_REVIEW';
        $special=match(true){
            $discount==='4'=>'USOC_CLASSIFICATION_AND_TERMS',
            (int)$discount>=11&&(int)$discount<=99=>'PROMOTION_OR_TEMPORAL_EVIDENCE',
            $type==='P'=>'PACK_COMPLETE_COMMERCIAL_EVIDENCE',
            $type==='G'=>'GROUP_FROZEN_QUOTE_AND_PAYER',
            default=>'ORIGINAL_PRICE_EVIDENCE_NOT_NECESSARILY_SNAPSHOT',
        };
        return ['priority'=>$reasons?'P0_REVIEW_OR_OPEN':'P2_CLOSED_SETTLED_CANDIDATE',
            'reasons'=>$reasons,'evidence'=>$special,
            // Actual currency, ownership and receipts are never inferred from this.
            'economic_review'=>$paid===null||$paid!==0||($net!==null&&$net<0)||$cancel!==null];
    }
    public static function candidateRows(array $page,array $other,array $m):array{
        $index=MigrationLiveAnalysis::index($other,$m['pk']);$seen=[];$refs=[];$candidates=[];
        foreach($page as $r){
            $key=MigrationLiveAnalysis::key($r,$m['pk']);self::check(!isset($seen[$key]),'DUPLICATE_KEY');$seen[$key]=true;
            $digest=$r['__digest']??null;self::check(is_string($digest)&&preg_match('/^[a-f0-9]{64}$/D',$digest)===1,'DIGEST');
            $old=$index[$key]['__digest']??null;
            self::check(!isset($index[$key])||(is_string($old)&&preg_match('/^[a-f0-9]{64}$/D',$old)===1),'DIGEST');
            $status=$old===null?'ABSENT_DEV_REVIEW':(hash_equals($digest,$old)?'SAME_MAPPED_FIELDS':'DIFFERENT_DEV_REVIEW');
            $ref=['key'=>json_decode($key,true,16,JSON_THROW_ON_ERROR),'source_digest'=>$digest];
            $refs[]=$ref;
            if($status!=='SAME_MAPPED_FIELDS')$candidates[]=$ref+['dev_status'=>$status,'dev_digest'=>$old];
        }
        // Only source keys may enter either queue. DEV-only keys are not iterated.
        return [$refs,$candidates];
    }
    public static function enrollments(array $db,array $m,array $page,array $other,string $asOf,array $structures):array{
        if(!$page)return [];
        $keys=array_map(fn($r)=>[(string)$r['ID']],$page);
        [$where,$args]=MigrationLiveAnalysis::filter(['ID'],$keys);
        $extra='IDPAG,FACTURA_RELACIONADA,A_PAGAR,PAGAMENT,FRACCIONAT,TIPUS_INSC,TIPUS_DESC,DATA_BAIXA,`INSC CURS`,`ANY`,MES,CURS';
        $r=MigrationAnalysisDb::query($db['gestio'],'SELECT '.MigrationLiveAnalysis::projection($m).','.$extra.' FROM inscripcions WHERE '.$where,$args);
        $actual=MigrationLiveAnalysis::index($r,['ID']);$matches=MigrationLiveAnalysis::index($other,['ID']);
        $editions=[];foreach($r as $v)$editions[MigrationLiveAnalysis::key($v,['ANY','MES','CURS'])]=[(string)$v['ANY'],(string)$v['MES'],(string)$v['CURS']];
        [$where,$args]=MigrationLiveAnalysis::filter(['ANY','MES','CURS'],array_values($editions));
        $courses=MigrationLiveAnalysis::index(MigrationAnalysisDb::query($db['gestio'],
            'SELECT `ANY`,MES,CURS,CAST(COUNT(*) AS CHAR) AS n,MAX(`DATA FIN`) AS `end` FROM cursos WHERE '.$where.' GROUP BY `ANY`,MES,CURS',$args),['ANY','MES','CURS']);
        [$where,$args]=MigrationLiveAnalysis::filter(['ID_INSC'],$keys);$snap=[];
        foreach(['course_enrollment_pricing_snapshot','usoc_affiliate_enrollment_price_snapshot'] as $t)
            if($structures[$t]??false)foreach(MigrationAnalysisDb::query($db['web_dev'],'SELECT ID_INSC,COUNT(*) n FROM '.MigrationLiveAnalysis::id($t).' WHERE '.$where.' GROUP BY ID_INSC',$args) as $v)
                $snap[(string)$v['ID_INSC']]=($snap[(string)$v['ID_INSC']]??0)+(int)$v['n'];
        $special=[];
        foreach(['course_enrollment_temporal_snapshot','course_enrollment_stacked_coupon_snapshot','usoc_enrollment_contract_quote'] as $t){
            if(!$structures[$t])continue;
            foreach(MigrationAnalysisDb::query($db['web_dev'],'SELECT ID_INSC,COUNT(*) n FROM '.MigrationLiveAnalysis::id($t).' WHERE '.$where.' GROUP BY ID_INSC',$args) as $v)
                $special[$t][(string)$v['ID_INSC']]=(int)$v['n'];
        }
        $payKeys=[];foreach($r as $v)if(self::positive($v['IDPAG']))$payKeys[(string)$v['IDPAG']]=[(string)$v['IDPAG']];
        if($structures['uc091_group_quote_snapshot']&&$payKeys){
            [$w,$a]=MigrationLiveAnalysis::filter(['IDPAG'],array_values($payKeys));
            foreach(MigrationAnalysisDb::query($db['web_dev'],'SELECT IDPAG,COUNT(*) n FROM uc091_group_quote_snapshot WHERE REVISION=1 AND '.$w.' GROUP BY IDPAG',$a) as $v)
                $special['uc091_group_quote_snapshot'][(string)$v['IDPAG']]=(int)$v['n'];
        }
        $out=[];
        foreach($page as $v){
            $key=MigrationLiveAnalysis::key($v,['ID']);$a=$actual[$key]??null;
            self::check($a!==null&&hash_equals($v['__digest'],$a['__digest']),'SOURCE_DRIFT');
            $d=$matches[$key]??null;$same=$d!==null&&hash_equals($v['__digest'],$d['__digest']);
            $n=$snap[(string)$v['ID']]??0;
            $state=!$same?'DEV_ROW_REVIEW':($n===0?'ABSENT':($n===1?'PRESENT_UNVALIDATED':'MULTIPLE_REVIEW'));
            $idpag=(string)$a['IDPAG'];$evidence=[];
            $required=[];
            if((int)$a['TIPUS_DESC']>=11&&(int)$a['TIPUS_DESC']<=99)$required[]='course_enrollment_temporal_snapshot';
            if((string)$a['TIPUS_DESC']==='4')$required[]='usoc_enrollment_contract_quote'; // alternative to affiliate, never auto-classify
            if((string)$a['TIPUS_INSC']==='G')$required[]='uc091_group_quote_snapshot';
            foreach($required as $t){
                $k=$t==='uc091_group_quote_snapshot'?$idpag:(string)$v['ID'];
                $n=$special[$t][$k]??0;
                $evidence[$t]=!$same?'DEV_ROW_REVIEW':(!$structures[$t]?'STRUCTURE_ABSENT':($n===0?'ABSENT':($n===1?'PRESENT_UNVALIDATED':'MULTIPLE_REVIEW')));
            }
            $out[]=['id'=>(string)$v['ID'],'source_digest'=>$v['__digest'],
                'group'=>self::positive($idpag)?'P:'.$idpag:'I:'.$v['ID'],
                'family'=>(string)$a['FACTURA_RELACIONADA'],'type'=>(string)$a['TIPUS_INSC'],
                'dev_snapshot'=>$state,'dev_specialized_evidence'=>$evidence]+self::priority($a,$courses[MigrationLiveAnalysis::key($a,['ANY','MES','CURS'])]??null,$asOf);
        }
        return $out;
    }
    public static function fiscal(array $db,array $page,bool $bridgeReadable=true):array{
        if(!$page)return [];
        $keys=array_map(fn($r)=>[(string)$r['id']],$page);
        [$where,$args]=MigrationLiveAnalysis::filter(['SOURCE_ID'],$keys);
        $claims=MigrationAnalysisDb::query($db['sif_dev'],"SELECT h.SOURCE_ID,h.UUID_FACTURA,f.ESTAT_FACTURA,f.ESTAT_AEAT,f.SOURCE_CHANNEL FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.".$where,$args);
        $by=[];$uuids=[];foreach($claims as $c){$by[(string)$c['SOURCE_ID']][]=$c;if($c['UUID_FACTURA']!==null)$uuids[$c['UUID_FACTURA']]=true;}
        $bridges=[];if($bridgeReadable)foreach(array_chunk(array_keys($uuids),500) as $chunk){
            [$w,$a]=MigrationLiveAnalysis::filter(['SIF_UUID_FACTURA'],array_map(fn($u)=>[$u],$chunk));
            foreach(MigrationAnalysisDb::query($db['web_dev'],'SELECT SIF_UUID_FACTURA,COUNT(*) n FROM fact_rels WHERE '.$w.' GROUP BY SIF_UUID_FACTURA',$a) as $row)$bridges[$row['SIF_UUID_FACTURA']]=(int)$row['n'];
        }
        $out=[];
        foreach($page as $r){$c=$by[(string)$r['id']]??[];$v=$c[0]??[];
            if(!$c)$status='INVOICE_AND_BRIDGE_REVIEW';
            elseif(count($c)!==1||$v['ESTAT_FACTURA']!=='HISTORICAL'||$v['ESTAT_AEAT']!=='NO_VERIFACTU'||$v['SOURCE_CHANNEL']!=='MIGRACIO')$status='COVERAGE_REVIEW';
            elseif(!$bridgeReadable)$status='BRIDGE_STRUCTURE_REVIEW';
            else{$n=$bridges[$v['UUID_FACTURA']]??0;$status=match($n){0=>'BRIDGE_REVIEW',1=>'COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED',default=>'MULTIPLE_BRIDGES_REVIEW'};}
            // Production is always unknown here; do not claim DEV coverage for PROD.
            $out[]=['id'=>(string)$r['id'],'source_digest'=>$r['__digest'],'dev'=>$status,'prod'=>'INSPECT_ORIGINAL_EVIDENCE'];
        }
        return $out;
    }
    public static function shard(string $group):int{return hexdec(substr(hash('sha256',$group),0,2))%self::SHARDS;}
    public static function groups(array $members):array{
        $g=[];$seen=[];
        foreach($members as $m){
            self::check(!isset($seen[$m['id']]),'DUPLICATE_KEY');$seen[$m['id']]=true;
            $g[$m['group']][]=$m;
        }
        ksort($g,SORT_STRING);$out=[];
        foreach($g as $group=>$rows){
            $priority=false;$devReview=false;$reasons=[];$types=[];$pending=0;
            foreach($rows as $m){
                $priority=$priority||$m['priority']==='P0_REVIEW_OR_OPEN';
                foreach($m['reasons'] as $reason)$reasons[$reason]=true;
                $types[match($m['type']){'I','','R'=>'CURS','P'=>'PACK','G'=>'GRUP',default=>'UNKNOWN'}]=true;
                // Presence of the two ordinary snapshots does not certify the
                // specialized consumer. USOC's contract quote is an alternative,
                // so a missing quote alone is not proof of missing affiliate data.
                $specialPending=false;
                foreach($m['dev_specialized_evidence']??[] as $t=>$status)
                    if($t!=='usoc_enrollment_contract_quote'&&$status!=='PRESENT_UNVALIDATED')$specialPending=true;
                if($m['dev_snapshot']!=='PRESENT_UNVALIDATED'||$specialPending)$pending++;
                if(in_array($m['dev_snapshot'],['DEV_ROW_REVIEW','MULTIPLE_REVIEW'],true))$devReview=true;
            }
            if(count($types)!==1||isset($types['UNKNOWN'])||(isset($types['CURS'])&&count($rows)!==1)||count($rows)>2000){$priority=true;$reasons['GROUP_SCOPE_REVIEW']=true;}
            if(isset($types['PACK'])&&count($rows)<2){$priority=true;$reasons['GROUP_SCOPE_REVIEW']=true;}
            $out[]=['group'=>$group,'priority'=>$priority?'P0_REVIEW_OR_OPEN':'P2_CLOSED_SETTLED_CANDIDATE',
                'reasons'=>array_keys($reasons),'dev_review'=>$devReview,'dev_pending_members'=>$pending,
                'prod_target'=>'NOT_INSPECTED','members'=>$rows];
        }
        return $out;
    }
    public static function privateDir(string $path):void{
        self::check(!is_link($path),'PATH');
        if(!is_dir($path))self::check(mkdir($path,0700),'PATH');
        $p=fileperms($path);
        self::check(realpath($path)===$path&&is_int($p)&&($p&0077)===0,'PATH');
    }
    public static function read(string $path,int $limit=16777216,?string $sha=null):array{
        self::check(is_file($path)&&!is_link($path)&&filesize($path)<=$limit,'PREPARATION_FILE');
        $bytes=file_get_contents($path);self::check(is_string($bytes)&&($sha===null||hash_equals($sha,hash('sha256',$bytes))),'PREPARATION_HASH');
        $data=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);self::check(is_array($data),'PREPARATION_FILE');return $data;
    }
    public static function write(string $dir,string $file,array $data):array{
        self::check(preg_match('/^(?:page-[0-9]{6}|groups-[0-9]{2}-[0-9]{4})\.json$/D',$file)===1,'PATH');
        MigrationLiveAnalysis::atomic($dir.'/'.$file,$data);
        return ['file'=>$file,'sha256'=>hash_file('sha256',$dir.'/'.$file)];
    }
    public static function structures(PDO $web):array{
        $rows=MigrationAnalysisDb::query($web,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");
        $out=[];$names=array_column($rows,'TABLE_NAME');foreach(self::STRUCTURES as $t)$out[$t]=in_array($t,$names,true);
        return $out;
    }
    public static function init(array $c,array $map,array $pins,array $structures):array{
        return ['format'=>self::FORMAT,'version'=>self::VERSION,'run'=>$c['run'],'source_mode'=>MigrationLiveAnalysis::sourceMode($c),
            'map_hash'=>self::hash($map),'pins'=>$pins,'batch_rows'=>$c['batch_rows'],'structures'=>$structures,
            'as_of'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d'),'started'=>gmdate('c'),
            'phase'=>'scan','table_index'=>0,'cursor'=>null,'pages'=>[],'group_files'=>[],'shard'=>0,'tables'=>[],'fiscal'=>[],
            'priority_reasons'=>[],'evidence_types'=>[],'specialized_observed'=>[],
            'price'=>['P0_REVIEW_OR_OPEN'=>['groups'=>0,'members'=>0,'dev_pending_members'=>0,'dev_review_groups'=>0],
                'P2_CLOSED_SETTLED_CANDIDATE'=>['groups'=>0,'members'=>0,'dev_pending_members'=>0,'dev_review_groups'=>0]]];
    }
    public static function advance(array &$s,array $db,array $map,string $dir):void{
        if($s['phase']==='groups'){
            // bounded shard; every source IDPAG is kept intact across all scan pages.
            $members=[];
            foreach($s['pages'] as $p)if($p['table']==='inscripcions'){
                $page=self::read($dir.'/'.$p['file'],16777216,$p['sha256']);
                foreach($page['price_members'] as $v)if(self::shard($v['group'])===$s['shard'])$members[]=$v;
            }
            $groups=self::groups($members);
            foreach(array_chunk($groups,self::GROUP_LIMIT) as $i=>$chunk){
                $f=sprintf('groups-%02d-%04d.json',$s['shard'],$i);
                $s['group_files'][]=self::write($dir,$f,['format'=>self::FORMAT,'run'=>$s['run'],'source'=>'gestio','groups'=>$chunk,'authorization'=>null]);
            }
            foreach($groups as $g){
                $n=&$s['price'][$g['priority']];$n['groups']++;$n['members']+=count($g['members']);$n['dev_pending_members']+=$g['dev_pending_members'];$n['dev_review_groups']+=(int)$g['dev_review'];unset($n);
                foreach($g['reasons'] as $reason)$s['priority_reasons'][$reason]=($s['priority_reasons'][$reason]??0)+1;
                foreach($g['members'] as $member){
                    $type=$member['evidence'];$s['evidence_types'][$g['priority']][$type]=($s['evidence_types'][$g['priority']][$type]??0)+1;
                    foreach($member['dev_specialized_evidence'] as $t=>$status)
                        $s['specialized_observed'][$t][$status]=($s['specialized_observed'][$t][$status]??0)+1;
                }
            }
            if(++$s['shard']===self::SHARDS)$s['phase']='seal';
            return;
        }
        if($s['phase']==='seal'){
            self::check(array_sum(array_column($s['price'],'members'))===$s['tables']['inscripcions']['source']
                &&array_sum($s['fiscal'])===$s['tables']['factures']['source'],'PREPARATION_INVALID');
            foreach([...$s['pages'],...$s['group_files']] as $p){
                $path=$dir.'/'.$p['file'];
                self::check(is_file($path)&&!is_link($path)&&hash_equals($p['sha256'],hash_file('sha256',$path)),'PREPARATION_HASH');
            }
            $s['phase']='finished';return;
        }
        self::check($s['phase']==='scan');
        $order=self::ordered($map);$t=$order[$s['table_index']];$m=$map[$t];$dest=$m['dest'];
        if($s['cursor']===null){
            MigrationAnalysisDb::schema($db['gestio'],$t,$m);MigrationAnalysisDb::schema($db[$dest],$t,$m);
            $s['tables'][$t]=['dest'=>$dest,'source'=>0,'missing_dev'=>0,'different_dev'=>0,'pages'=>0,'prod_web_rows'=>0,'complete'=>false];
        }
        $page=MigrationAnalysisDb::page($db['gestio'],$t,$m,$s['cursor'],$s['batch_rows'],false);
        if($page){
            $other=MigrationAnalysisDb::matching($db[$dest],$t,$m,$page,false);
            [$refs,$candidates]=self::candidateRows($page,$other,$m);
            $prices=$t==='inscripcions'?self::enrollments($db,$m,$page,$other,$s['as_of'],$s['structures']):[];
            $fiscal=$t==='factures'?self::fiscal($db,$page):[];
            foreach($fiscal as $v)$s['fiscal'][$v['dev']]=($s['fiscal'][$v['dev']]??0)+1;
            $last=end($refs)['key'];$file=sprintf('page-%06d.json',count($s['pages']));
            $prod=$dest==='web_dev';
            $s['pages'][]=self::write($dir,$file,[
                'format'=>self::FORMAT,'run'=>$s['run'],'source'=>'gestio','table'=>$t,
                'range'=>['after'=>$s['cursor']??[],'last'=>$last,'count'=>count($page),'source_digest'=>self::hash($refs)],
                'dev'=>['target'=>$dest,'candidates'=>$candidates,'baseline'=>'NOT_VERIFIED'],
                'prod_web'=>$prod?['target'=>'web','coverage'=>'NOT_INSPECTED','source_only'=>true,'request_candidate'=>['kind'=>'WEB','table'=>$t,'after'=>$s['cursor']??[],'limit'=>count($page)]]:null,
                'fiscal_review'=>$fiscal,'price_members'=>$prices,'authorization'=>null
            ])+['table'=>$t,'rows'=>count($page)];
            $n=&$s['tables'][$t];$n['source']+=count($page);$n['pages']++;$n['prod_web_rows']+=$prod?count($page):0;
            foreach($candidates as $v)$n[$v['dev_status']==='ABSENT_DEV_REVIEW'?'missing_dev':'different_dev']++;
            unset($n);$s['cursor']=$last;
        }
        if(count($page)<$s['batch_rows']){
            $s['tables'][$t]['complete']=true;$s['cursor']=null;
            if(++$s['table_index']===count($order))$s['phase']='groups';
        }
    }
    public static function report(array $s,array $c):array{
        $complete=$s['phase']==='finished';
        $devRows=0;$prodRows=0;$source=0;foreach($s['tables'] as $r){$devRows+=$r['missing_dev']+$r['different_dev'];$prodRows+=$r['prod_web_rows'];$source+=$r['source'];}
        $price=$s['price'];$f=$s['fiscal'];
        $priority=$price['P0_REVIEW_OR_OPEN']['dev_pending_members'];
        $prodPriority=$price['P0_REVIEW_OR_OPEN']['members'];
        $scenarios=[];
        if($complete)foreach(['rapid'=>[20,1,5,5],'mitja'=>[10,.5,2,2],'lent'=>[5,.25,1,1]] as $k=>$r){
            $rates=array_combine(MigrationLiveAnalysis::CLASSES,$r);
            $units=['rows'=>$devRows+$prodRows,'invoices'=>$f['INVOICE_AND_BRIDGE_REVIEW']??0,
                'bridges'=>($f['INVOICE_AND_BRIDGE_REVIEW']??0)+($f['BRIDGE_REVIEW']??0),'projections'=>$priority];
            $scenarios[$k]=['dev_plus_web_initial_priority_minutes'=>MigrationLiveAnalysis::deadline($units,$rates,$c),
                'dev_plus_web_initial_priority_if_all_prod_prices_absent_minutes'=>MigrationLiveAnalysis::deadline(array_replace($units,['projections'=>$priority+$prodPriority]),$rates,$c)];
        }
        return ['format'=>self::FORMAT,'version'=>self::VERSION,'run'=>$s['run'],'source'=>'gestio','as_of'=>$s['as_of'],'started'=>$s['started'],'updated'=>gmdate('c'),
            'phase'=>$s['phase'],'tables'=>$s['tables'],'done_tables'=>count(array_filter($s['tables'],fn($t)=>$t['complete'])),
            'source_rows'=>$source,'dev_candidate_rows'=>$devRows,'prod_web_source_rows'=>$prodRows,'fiscal_dev'=>$f,
            'price'=>$price,'priority_reasons'=>$s['priority_reasons'],'evidence_types'=>$s['evidence_types'],'specialized_observed'=>$s['specialized_observed'],'web_dev_structures'=>$s['structures'],'shards'=>$s['shard'],'page_lots'=>count($s['pages']),'group_lots'=>count($s['group_files']),
            'manifest_sha256'=>$complete?self::hash([$s['map_hash'],$s['pins'],$s['pages'],$s['group_files'],$s['as_of']]):null,
            'scenarios_partial'=>$scenarios,'margin_percent'=>$c['margin_percent'],'reserve_minutes'=>$c['reserve_minutes'],'fixed_minutes'=>$c['fixed_minutes'],
            'source_frozen'=>false,'baseline'=>'NOT_VERIFIED','production_targets'=>'NOT_INSPECTED',
            'approval'=>null,'go'=>'NO_GO'];
    }
}
