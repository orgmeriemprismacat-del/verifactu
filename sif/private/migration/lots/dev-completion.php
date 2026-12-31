<?php
declare(strict_types=1);
// Reader + reviewed plan compiler. No application engine, database writes,
// automatic approvals, PROD connections or fiscal service calls.
require_once __DIR__.'/preparation.php';
require_once __DIR__.'/initial-evidence.php';
require_once __DIR__.'/initial-reconciliation.php';
require_once dirname(__DIR__).'/incremental-dev/panell/base.php';
require_once dirname(__DIR__).'/produccio/jobs.php'; // pure prodInvoice payload validator only
final class MigrationDevCompletion
{
    const FORMAT='DEV_COMPLETION_V1';
    const CLOCK='+00:00';
    const SIZE=200;
    static function check(bool $ok,string $code='DEV_COMPLETION_INVALID'):void{MigrationLiveAnalysis::check($ok,$code);}
    static function hash(mixed $v):string{return MigrationInitialSource::hash($v);}
    static function digest(array $r,array $m):string{return MigrationInitialSource::digest($r,$m['cols']);}
    static function id(string $s):string{return MigrationLiveAnalysis::id($s);}
    static function cols(array $m):string{return implode(',',array_map([self::class,'id'],$m['cols']));}
    static function utc(array $db):void{
        self::check(array_keys($db)===['web_dev','gestio_dev','sif_dev','gestio'],'DEV_ONLY');
        foreach($db as $d){
            // Isolated reader connection only; UTC preserves actual TIMESTAMP instants.
            self::check($d->exec("SET SESSION time_zone='+00:00'")!==false,'DEV_CLOCK');
            self::check($d->query('SELECT @@session.time_zone')->fetchColumn()===self::CLOCK,'DEV_CLOCK');
            if(!$d->inTransaction())self::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'READ_ONLY_FAILED');
        }
    }
    static function read(PDO $d,string $sql,array $args=[]):array{
        self::check($d->inTransaction(),'READ_ONLY_FAILED');
        return MigrationAnalysisDb::query($d,$sql,$args);
    }
    static function columns(PDO $d,string $t):array{
        $r=self::read($d,'SELECT COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
        return array_column($r,'DATA_TYPE','COLUMN_NAME');
    }
    static function schema(array $db,string $t,array $m):void{
        foreach(['gestio',$m['dest']] as $n)MigrationAnalysisDb::schema($db[$n],$t,$m);
        $a=self::columns($db['gestio'],$t);$b=self::columns($db[$m['dest']],$t);
        foreach($m['cols'] as $c)self::check(isset($a[$c],$b[$c])&&($a[$c]==='timestamp')===($b[$c]==='timestamp'),'DEV_TIMESTAMP_TYPE_REVIEW');
    }
    static function page(PDO $d,string $t,array $m,?array $cursor,bool $reverse=false):array{
        [$w,$a]=MigrationLiveAnalysis::after($m['pk'],$cursor);
        $p=$reverse?implode(',',array_map([self::class,'id'],$m['pk'])):self::cols($m).','.MigrationLiveAnalysis::projection($m);
        // projection already contains PK fields; aliases are consistent.
        return self::read($d,'SELECT '.$p.' FROM '.self::id($t).$w.' ORDER BY '.implode(',',array_map([self::class,'id'],$m['pk'])).' LIMIT '.self::SIZE,$a);
    }
    static function lookup(PDO $d,string $t,array $m,array $keys):array{
        if(!$keys)return [];
        [$w,$a]=MigrationLiveAnalysis::filter($m['pk'],$keys);
        return MigrationLiveAnalysis::index(self::read($d,'SELECT '.self::cols($m).','.MigrationLiveAnalysis::projection($m).' FROM '.self::id($t).' WHERE '.$w,$a),$m['pk']);
    }
    static function mapped(array $r,array $m):array{return array_intersect_key($r,array_fill_keys($m['cols'],true));}
    static function compare(array $src,?array $dst,array $m):array{
        $sh=self::digest($src,$m);$dh=$dst===null?null:self::digest($dst,$m);
        $fields=[];
        if($dst!==null)foreach($m['cols'] as $f)if(self::digest($src,['cols'=>[$f]])!==self::digest($dst,['cols'=>[$f]]))$fields[]=$f;
        return ['key'=>MigrationInitialSource::key($src,$m['pk']),'source_hash'=>$sh,'dev_hash'=>$dh,
            'status'=>$dh===null?'ABSENT':($sh===$dh?'MATCH':'DIFFERENT'),'fields'=>$fields];
    }
    static function priority(array $p):string{
        if($p['dev_snapshot']==='MULTIPLE_REVIEW'||$p['dev_snapshot']==='DEV_ROW_REVIEW')return 'RECONCILE_ENROLLMENT_FIRST';
        if($p['priority']==='P2_CLOSED_SETTLED_CANDIDATE')return 'HISTORICAL_DEFER_CANDIDATE';
        if($p['dev_snapshot']==='PRESENT_UNVALIDATED'&&!array_filter($p['dev_specialized_evidence'],fn($v)=>$v!=='PRESENT_UNVALIDATED'))return 'EXISTING_REVIEW';
        return match($p['evidence']){
            'USOC_CLASSIFICATION_AND_TERMS','PROMOTION_OR_TEMPORAL_EVIDENCE','PACK_COMPLETE_COMMERCIAL_EVIDENCE','GROUP_FROZEN_QUOTE_AND_PAYER'=>'SPECIAL_TERMS_REQUIRED',
            default=>'ACTIVE_LEGACY_TERMS_REVIEW'
        };
    }
    static function cohortCandidate(array $cmp,string $t):bool{
        // Only a source-mapped row, not modern fields, test receipts, events or UUIDs.
        return $t==='inscripcions'&&$cmp['status']==='MATCH';
    }
    static function fiscalCandidate(string $fields,string $bridge):bool{
        return $fields==='DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED'&&$bridge==='COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED';
    }
    static function projectionInventoryStart(PDO $web):array{
        $names=array_column(self::read($web,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'"),'TABLE_NAME');
        $out=[];
        foreach(MigrationInitialReconciliation::PROJECTION_POLICY as $t=>$policy){
            $present=in_array($t,$names,true);
            $out[$t]=['rows'=>null,'policy'=>$policy,'status'=>$present?'COUNT_PENDING':'STRUCTURE_REVIEW','approved'=>false];
        }
        return $out;
    }
    static function projectionInventoryStep(array &$inventory,PDO $web):bool{
        foreach($inventory as $t=>&$entry){
            if($entry['status']!=='COUNT_PENDING')continue;
            try{
                $n=(int)self::read($web,'SELECT COUNT(*) n FROM '.self::id($t))[0]['n'];
                $entry['rows']=$n;$entry['status']=$n?'EXISTING_REVIEW':'NO_SYNTHETIC_BACKFILL';
            }catch(PDOException $e){
                // Counts are observational: record the failed table, never
                // identify an unreadable or timed-out table as empty.
                $entry['status']='COUNT_REVIEW';$entry['code']=MigrationAnalysisDb::error($e);
            }
            unset($entry);return false;
        }
        unset($entry);return true;
    }
    static function progress(?array $state):array{
        $i=$state['index']??0;
        return ['table'=>$state['order'][$i]??null,'direction'=>($state['reverse']??false)?'dev':'source',
            'tables_completed'=>count(array_filter($state['tables']??[],fn($t)=>($t['finished']??false)===true)),
            'pages'=>count($state['pages']??[]),'phase'=>$state['phase']??'startup'];
    }
    static function errorDetails(Throwable $e):array{
        $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():
            ($e instanceof PDOException?MigrationAnalysisDb::error($e):($e instanceof TypeError?'TYPE_ERROR':'DEV_COMPLETION_ERROR'));
        $out=['code'=>$code,'file'=>basename($e->getFile()),'line'=>$e->getLine()];
        if($e instanceof PDOException){
            $n=(int)($e->errorInfo[1]??0);
            if($n>0&&$n<=65535)$out['mysql_errno']=$n;
            if(in_array($n,[2002,2003,2006,2013],true))$out['code']='CONNECTION';
            $sqlstate=(string)($e->errorInfo[0]??'');
            if(preg_match('/^[A-Z0-9]{5}$/D',$sqlstate))$out['sqlstate']=$sqlstate;
        }
        return $out;
    }
    static function fiscalClosure(array $db,array $matches):array{
        $uuids=[];foreach($matches as $rows)if(count($rows)===1&&is_string($rows[0]['UUID_FACTURA']??null))$uuids[$rows[0]['UUID_FACTURA']]=[$rows[0]['UUID_FACTURA']];
        if(!$uuids)return [];
        [$w,$a]=MigrationLiveAnalysis::filter(['UUID_FACTURA'],array_values($uuids));
        $line=array_column(self::read($db['sif_dev'],'SELECT UUID_FACTURA,COUNT(*) n,SUM(TOTAL) total FROM factura_linia WHERE '.$w.' GROUP BY UUID_FACTURA',$a),null,'UUID_FACTURA');
        $links=[];foreach(self::read($db['sif_dev'],'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,FACTURA_RELACIONADA FROM fact_rels WHERE '.$w,$a) as $r)$links[$r['UUID_FACTURA']][]=$r;
        [$w,$a]=MigrationLiveAnalysis::filter(['SIF_UUID_FACTURA'],array_values($uuids));
        $web=[];foreach(self::read($db['web_dev'],'SELECT SIF_UUID_FACTURA,FACTURA_RELACIONADA FROM fact_rels WHERE '.$w,$a) as $r)$web[$r['SIF_UUID_FACTURA']][]=$r;
        $out=[];foreach(array_keys($uuids) as $u)$out[$u]=['line'=>$line[$u]??null,'relations'=>$links[$u]??[],'web'=>$web[$u]??[]];
        return $out;
    }
    static function closureMatches(array $src,array $c):bool{
        $line=$c['line']??null;$family=(int)$src['factura_relacionada'];
        if(!$line||(int)$line['n']<1||$family<1)return false;
        try{if(cents($line['total'])!==cents($src['import']))return false;}catch(DomainException){return false;}
        $historical=array_values(array_filter($c['relations'],fn($r)=>$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&$r['RELATION_TYPE']==='HISTORIC_LINK'));
        return count($historical)===1&&(int)$historical[0]['SOURCE_ID']===(int)$src['id']&&(int)$historical[0]['FACTURA_RELACIONADA']===$family
            &&count($c['web'])===1&&(int)$c['web'][0]['FACTURA_RELACIONADA']===$family;
    }
    static function count(array &$s,string $k,int $n=1):void{$s[$k]=($s[$k]??0)+$n;}
    static function init(array $map,array $pins,array $structures,string $run):array{
        // Meriem's focused final scope. Previously sealed runs retain their
        // original state/manifest; new scans do not revisit imported tables.
        $order=['inscripcions','factures'];
        return ['format'=>self::FORMAT,'run'=>$run,'binding'=>self::hash([$map,$pins,$structures,self::CLOCK]),'started'=>gmdate('c'),
            'order'=>$order,'index'=>0,'cursor'=>null,'reverse'=>false,'pages'=>[],'tables'=>[],'projection'=>[],'fiscal'=>[],'phase'=>'scan','structures'=>$structures];
    }
    static function advance(array &$s,array $db,array $map,string $dir,?callable $heartbeat=null):void{
        $beat=$heartbeat??static function(string $stage):void{};
        if($s['phase']==='finished')return;
        if($s['phase']==='projection_inventory'){
            if(!isset($s['projection_tables'])){
                $beat('PROJECTION_INVENTORY_STRUCTURE');
                $s['projection_tables']=self::projectionInventoryStart($db['web_dev']);return;
            }
            $beat('PROJECTION_INVENTORY_COUNT');
            if(self::projectionInventoryStep($s['projection_tables'],$db['web_dev']))$s['phase']='seal';
            return;
        }
        self::check($s['phase']==='scan','DEV_PHASE');
        if($s['index']===count($s['order'])){$s['phase']='projection_inventory';return;}
        $t=$s['order'][$s['index']];$m=$map[$t];$dest=$m['dest'];
        if(!isset($s['tables'][$t])){
            $beat('SCAN_SCHEMA');
            try{self::schema($db,$t,$m);}
            catch(DomainException $e){
                if(!in_array($e->getMessage(),['COLUMNS','PRIMARY_KEY','DEV_TIMESTAMP_TYPE_REVIEW'],true))throw $e;
                $s['tables'][$t]=['finished'=>false,'status'=>'STRUCTURE_REVIEW','reason'=>$e->getMessage()];
                $s['index']++;$s['cursor']=null;$s['reverse']=false;return;
            }
            $s['tables'][$t]=['source'=>0,'match'=>0,'absent'=>0,'different'=>0,'dev_only'=>0,'destination'=>0,'finished'=>false,'origin_candidate'=>0];
        }
        $n=&$s['tables'][$t];$reverse=$s['reverse'];
        $beat('SCAN_PAGE');
        $page=self::page($db[$reverse?$dest:'gestio'],$t,$m,$s['cursor'],$reverse);
        $keys=array_map(fn($v)=>MigrationInitialSource::key($v,$m['pk']),$page);
        $beat('SCAN_MATCH');
        $other=$reverse?MigrationLiveAnalysis::index(MigrationAnalysisDb::matching($db['gestio'],$t,$m,$page,true),$m['pk'])
            :self::lookup($db[$dest],$t,$m,$keys);
        $entries=[];
        if($reverse){
            foreach($page as $r){$n['destination']++;$k=MigrationLiveAnalysis::key($r,$m['pk']);if(!isset($other[$k])){$n['dev_only']++;$entries[]=['key'=>MigrationInitialSource::key($r,$m['pk']),'status'=>'DEV_ONLY_EXCLUDED'];}}
        }else{
            if($t==='inscripcions'&&$page)$beat('SCAN_ENROLLMENT_PROJECTIONS');
            $prices=$t==='inscripcions'&&$page?array_column(MigrationPreparation::enrollments($db,$m,$page,array_values($other),(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d'),$s['structures']),null,'id'):[];
            if($t==='factures'&&$page)$beat('SCAN_FISCAL_COVERAGE');
            $coverage=$t==='factures'&&$page?array_column(MigrationPreparation::fiscal($db,$page),null,'id'):[];
            if($t==='factures'&&$page)$beat('SCAN_FISCAL_SOURCE_FIELDS');
            $fiscal=$t==='factures'&&$page?MigrationInitialEvidence::devRows($db['sif_dev'],$keys):[];
            if($fiscal)$beat('SCAN_FISCAL_CLOSURE');
            $closure=$fiscal?self::fiscalClosure($db,$fiscal):[];
            foreach($page as $r){
                $k=MigrationLiveAnalysis::key($r,$m['pk']);$cmp=self::compare($r,$other[$k]??null,$m);$n['source']++;$n[strtolower($cmp['status'])]++;
                if(self::cohortCandidate($cmp,$t)){$n['origin_candidate']++;$cmp['prod_selection']='MAPPED_ORIGIN_ONLY_REVIEW_MODERN_FIELDS';}
                if($t==='inscripcions'){
                    $p=$prices[(string)$r['ID']];$lane=self::priority($p);self::count($s['projection'],$lane);
                    $cmp['projection']=['lane'=>$lane,'group'=>$p['group'],'family'=>$p['family'],'terms'=>$p['evidence'],'state'=>$p['dev_snapshot'],'specialized'=>$p['dev_specialized_evidence']];
                }
                if($t==='factures'){
                    $a=MigrationInitialEvidence::devObservation($r,$fiscal[(string)$r['id']]??[]);
                    $b=$coverage[(string)$r['id']]['dev'];self::count($s['fiscal'],$a);self::count($s['fiscal'],$b);
                    $uuid=$fiscal[(string)$r['id']][0]['UUID_FACTURA']??null;
                    $closed=is_string($uuid)&&self::fiscalCandidate($a,$b)&&isset($closure[$uuid])&&self::closureMatches($r,$closure[$uuid]);
                    $generated=MigrationPreparation::date($r['generada']);
                    $eligible=$closed&&$cmp['status']==='MATCH'&&$generated;
                    $cmp['fiscal']=['fields'=>$a,'bridge'=>$b,'generation_observed'=>$generated,'closure_observed'=>$closed,
                        'prod_selection'=>$eligible?'HISTORICAL_ORIGIN_CANDIDATE_FISCAL_REVIEW':($closed&&!$generated?'UNDATED_REFERENCE_REVIEW':'EXCLUDED_PENDING')];
                    if($eligible)$cmp['fiscal']['candidate_uuid']=$uuid; // private technical key; not an approved export
                    self::count($s['fiscal'],$cmp['fiscal']['prod_selection']);
                }
                // Matched ordinary catalog rows need no per-row evidence for DEV.
                if($t==='inscripcions'||$t==='factures'||$cmp['status']!=='MATCH')$entries[]=$cmp;
            }
        }
        if($entries){
            $beat('SCAN_SAVE_PAGE');
            $file=sprintf('page-%07d.json',count($s['pages']));$body=['format'=>self::FORMAT,'table'=>$t,'target'=>$dest,'direction'=>$reverse?'dev':'source','entries'=>$entries,'approved'=>false];
            MigrationLiveAnalysis::atomic($dir.'/'.$file,$body);
            $s['pages'][]=['file'=>$file,'sha256'=>hash_file('sha256',$dir.'/'.$file),'table'=>$t,'n'=>count($entries)];
        }
        if($keys)$s['cursor']=end($keys);
        if(count($page)<self::SIZE){
            $s['cursor']=null;
            if($reverse){
                $n['finished']=true;$n['count_consistent']=$n['source']===$n['match']+$n['absent']+$n['different']&&$n['destination']===$n['match']+$n['different']+$n['dev_only'];
                $s['index']++;$s['reverse']=false;
            }else $s['reverse']=true;
        }
    }
    static function report(array $s):array{
        return ['format'=>self::FORMAT,'run'=>$s['run'],'status'=>$s['phase']==='finished'?'FINISHED':'IN_PROGRESS',
            'started'=>$s['started'],'updated'=>gmdate('c'),'tables'=>$s['tables'],'projections'=>$s['projection'],'projection_tables'=>$s['projection_tables']??[],'fiscal'=>$s['fiscal'],
            'manifest'=>$s['phase']==='finished'?self::hash([$s['binding'],$s['started'],$s['pages']]):null,'pages'=>count($s['pages']),
            'source_frozen'=>false,'timestamp_session'=>'UTC','approved_jobs'=>0,'prod_export_authorized'=>false,'go'=>'NO_GO'];
    }
    static function liveRow(array $db,array $map,string $t,array $key):array{
        self::check(isset($map[$t]),'DEV_ROUTE');$m=$map[$t];
        self::check(count($key)===count($m['pk'])&&array_is_list($key),'DEV_KEY');
        $a=self::lookup($db['gestio'],$t,$m,[$key]);$b=self::lookup($db[$m['dest']],$t,$m,[$key]);
        self::check(count($a)===1&&count($b)<=1,'DEV_SOURCE_MISSING');
        return [self::mapped(reset($a),$m),$b?self::mapped(reset($b),$m):null];
    }
    static function checkedRow(array $db,array $map,string $t,array $ref):array{
        [$a,$b]=self::liveRow($db,$map,$t,$ref['key']);$cmp=self::compare($a,$b,$map[$t]);
        self::check(($ref['source_hash']??null)===$cmp['source_hash']&&array_key_exists('dev_hash',$ref)&&$ref['dev_hash']===$cmp['dev_hash'],'DEV_REVIEW_STALE');
        return [$a,$b,$cmp];
    }
    static function confirmed(array $db,array $map,int $id,string $hash):array{
        [$a,$b]=self::liveRow($db,$map,'inscripcions',[(string)$id]);
        self::check($b!==null&&self::digest($a,$map['inscripcions'])===$hash&&self::digest($b,$map['inscripcions'])===$hash,'DEV_MEMBER_REVIEW');
        return $a;
    }
    static function ids(PDO $d,string $field,int $value):array{
        self::check(in_array($field,['IDPAG','FACTURA_RELACIONADA'],true)&&$value>0,'DEV_GROUP');
        $r=self::read($d,'SELECT ID FROM inscripcions WHERE '.self::id($field).'=? ORDER BY ID LIMIT 501',[$value]);
        self::check(count($r)<=500,'DEV_GROUP_LIMIT');return array_map('intval',array_column($r,'ID'));
    }
    static function rowJob(array $db,array $map,array $a):array{
        $t=$a['table'];self::check(isset($map[$t])&&is_array($a['rows'])&&count($a['rows'])>0&&count($a['rows'])<=500,'DEV_ROWS');
        self::schema($db,$t,$map[$t]);$items=[];$members=[];$related=[];
        foreach($a['rows'] as $ref){
            [$src,$dst,$cmp]=self::checkedRow($db,$map,$t,$ref);
            self::check($cmp['status']!=='MATCH','DEV_NO_CHANGE');
            $m=$map[$t];$fields=$ref['fields']??null;
            if($t==='factures')self::check(!($src['any']==='2015'&&strtoupper($src['entitat'])==='SL'),'DEV_SL_2015_REVIEW');
            if($t==='respGrups')self::check((int)$src['IDPAG']>0,'DEV_GROUP');
            if($dst===null){
                self::check($fields===null,'DEV_INSERT_FIELDS');$values=$src;
                if($t==='inscripcions'){
                    $type=migrationDocumentType($src['DNI']??null);
                    if($type!==null)$values+=['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>'ES'];
                }
            }
            else{
                self::check($t!=='factures'&&is_array($fields)&&$fields&&!array_diff($fields,$cmp['fields'])&&!array_intersect($fields,$m['pk']),'DEV_PATCH_FIELDS');
                if($t==='inscripcions')self::check(!array_intersect($fields,['IDPAG','FACTURA_RELACIONADA','DNI','CURS','ANY','MES']),'DEV_IDENTITY_REVIEW');
                $values=array_intersect_key($src,array_fill_keys($fields,true));
            }
            $key=MigrationLiveAnalysis::key($src,$m['pk']);self::check(!isset($items[$key]),'DEV_DUPLICATE');
            $items[$key]=['table'=>$t,'key'=>$key,'before'=>$dst,'values'=>$values,'proof'=>$a['proof']];
            if($t==='inscripcions'){
                $members[(int)$src['ID']]=true;
                foreach(['IDPAG','FACTURA_RELACIONADA'] as $f)if((int)$src[$f]>0)$related[$f][(int)$src[$f]]=true;
            }
        }
        // An existing real sibling may be a no-op companion. Require complete
        // live source membership; any DEV-only or divergent sibling blocks.
        if($t==='inscripcions')foreach($related as $f=>$refs)foreach(array_keys($refs) as $v){
            $orig=self::ids($db['gestio'],$f,$v);$actual=self::ids($db['web_dev'],$f,$v);
            self::check(!array_diff($actual,$orig),'DEV_GROUP_EXCLUSIVE_REVIEW');
            foreach($orig as $id){
                if(isset($members[$id]))continue;
                [$src,$dst]=self::liveRow($db,$map,$t,[(string)$id]);
                self::check($dst!==null&&self::digest($src,$map[$t])===self::digest($dst,$map[$t]),'DEV_GROUP_MEMBER_REVIEW');
                $key=MigrationLiveAnalysis::key($src,['ID']);$items[$key]=['table'=>$t,'key'=>$key,'before'=>$dst,'values'=>['IDPAG'=>$dst['IDPAG']],'proof'=>$a['proof']];
                $members[$id]=true;
            }
        }
        self::check(count($items)<=500,'DEV_GROUP_LIMIT');
        $job=['kind'=>'ROWS','dest'=>$map[$t]['dest'],'items'=>array_values($items)];
        if($t==='inscripcions'){
            $floor=0;foreach(['inscripcions','respGrups'] as $table)
                $floor=max($floor,(int)self::read($db['gestio'],'SELECT COALESCE(MAX(IDPAG),0) n FROM '.self::id($table))[0]['n']);
            $job['sequence_floor']=$floor;
        }
        return $job;
    }
    static function documentJob(array $db,array $map,array $a):array{
        $k=$a['kind'];$d=$a['decision'];$ids=$d['students']??[];
        if($k==='PRICE')$ids=array_column($d['members'],'student');
        self::check(is_array($ids)&&count($ids)===count(array_unique($ids))&&count($ids)<=500,'DEV_MEMBERS');
        $students=[];
        foreach($ids as $id){self::check(is_int($id)&&$id>0&&MigrationInitialSource::hex($a['member_hashes'][$id]??null),'DEV_MEMBER_HASH');$students[]=self::confirmed($db,$map,$id,$a['member_hashes'][$id]);}
        $job=['kind'=>$k,'proof'=>$a['proof'],'students'=>$students];
        if($k==='PRICE'){
            $p=$d['idpag']??null;self::check(is_int($p)&&$p>0,'DEV_GROUP');
            $orig=self::ids($db['gestio'],'IDPAG',$p);$dev=self::ids($db['web_dev'],'IDPAG',$p);
            sort($ids);self::check($ids===$orig&&$orig===$dev&&$ids,'DEV_GROUP_MEMBER_REVIEW');
            $total=0;$m=array_column($d['members'],null,'student');
            foreach($students as $r){$v=$m[(int)$r['ID']];$net=cents($r['A_PAGAR']);$base=cents($v['base']);$discount=cents($v['discount']);
                self::check($base>=0&&$discount>=0&&$base-$discount===$net&&$net>=0,'DEV_PRICE_TERMS');$total+=$net;}
            self::check($total===cents($d['total']),'DEV_PRICE_TOTAL');$job['pricing']=array_replace($d,['proof'=>$a['proof']]);
            return $job;
        }
        [$src,$dest,$cmp]=self::checkedRow($db,$map,'factures',$a['invoice']);
        self::check($cmp['status']==='MATCH','DEV_ADMIN_INVOICE_FIRST');
        $family=(int)$src['factura_relacionada'];$orig=$family>0?self::ids($db['gestio'],'FACTURA_RELACIONADA',$family):[];
        $dev=$family>0?self::ids($db['web_dev'],'FACTURA_RELACIONADA',$family):[];
        $declared=$d['family_members']??null;self::check(is_array($declared),'DEV_FAMILY');sort($declared);
        self::check($orig===$dev&&$orig===$declared&&!array_diff($ids,$orig),'DEV_FAMILY_REVIEW');
        $job['source']=$src;
        $matches=MigrationInitialEvidence::devRows($db['sif_dev'],[[(string)$src['id']]]);
        $existing=$matches[(string)$src['id']]??[];
        if($k==='INVOICE'){
            self::check(!$existing&&MigrationPreparation::date($src['generada']),'DEV_INVOICE_EXISTING_OR_UNDATED');
            $job['payload']=prodInvoice($src,$d,$students);$job['rectifies']=$d['rectifies']??[];
        }else{
            self::check($family>0&&MigrationInitialEvidence::devObservation($src,$existing)==='DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED','DEV_INVOICE_REVIEW');
            $job['uuid']=$existing[0]['UUID_FACTURA'];$job['document']=$d['document'];$job['method']=$d['method'];
        }
        return $job;
    }
    static function changeJob(array $db,array $map,array $a):array{
        $d=$a['decision'];$origin=$d['origin']??null;$target=$d['target']??null;
        self::check(is_int($origin)&&is_int($target)&&$origin>0&&$target>0&&$origin!==$target
            &&is_string($d['ref']??null)&&preg_match('~^[a-zA-Z0-9._/-]{1,64}$~D',$d['ref']),'DEV_CHANGE_REVIEW');
        $x=self::confirmed($db,$map,$origin,$a['member_hashes'][$origin]??'');
        $y=self::confirmed($db,$map,$target,$a['member_hashes'][$target]??'');
        $dni=fn($r)=>preg_replace('/\s+/','',strtoupper((string)$r['DNI']));
        $course=fn($r)=>[(string)$r['ANY'],(string)$r['MES'],(string)$r['CURS'],(string)$r['Grup']];
        self::check($dni($x)!==''&&$dni($x)===$dni($y)&&$course($x)!==$course($y)&&MigrationInitialEvidence::validTime($x['DATA_BAIXA']),'DEV_CHANGE_REVIEW');
        self::check(!self::read($db['web_dev'],'SELECT ID FROM historical_course_change_evidence WHERE SOURCE_ENROLLMENT_ID IN (?,?) OR TARGET_ENROLLMENT_ID IN (?,?)',[$origin,$target,$origin,$target])
            &&!self::read($db['sif_dev'],'SELECT UUID_EVENT FROM course_change_event WHERE SOURCE_ENROLLMENT_ID IN (?,?) OR TARGET_ENROLLMENT_ID IN (?,?)',[$origin,$target,$origin,$target]),'DEV_CHANGE_EXISTS');
        $event=['kind'=>'CHANGE','origin'=>$origin,'target'=>$target,'ref'=>$d['ref'],'proof'=>$a['proof'],'approved'=>true,'fee_hint'=>false];
        return ['kind'=>'EVENT','event'=>$event,'students'=>[$x,$y],'sources'=>[]];
    }
    static function compile(array $db,array $map,array $review,string $evidence):array{
        self::check(($review['format']??null)===self::FORMAT&&($review['environment']??null)==='development'&&($review['approved']??null)===true
            &&is_array($review['decisions']??null)&&count($review['decisions'])>0&&count($review['decisions'])<=50,'DEV_REVIEW_REQUIRED');
        $jobs=[];$seen=[];$resources=[];
        foreach($review['decisions'] as $a){
            self::check(($a['approved']??null)===true&&MigrationInitialSource::hex($a['proof']??null),'DEV_PROOF_REQUIRED');
            $file=$evidence.'/'.$a['proof'];MigrationLiveAnalysis::sourceConfigPrivate($file);
            self::check(filesize($file)>0&&hash_equals($a['proof'],hash_file('sha256',$file)),'DEV_PROOF_REQUIRED');
            $k=$a['kind']??null;self::check(in_array($k,['ROWS','PRICE','INVOICE','BRIDGE','CHANGE'],true),'DEV_KIND');
            if($k==='ROWS')self::check(in_array($a['table']??null,['inscripcions','factures'],true),'DEV_FOCUSED_SCOPE');
            $j=match($k){'ROWS'=>self::rowJob($db,$map,$a),'CHANGE'=>self::changeJob($db,$map,$a),default=>self::documentJob($db,$map,$a)};
            $targets=match($k){
                'ROWS'=>array_map(fn($i)=>$i['table'].'|'.$i['key'],$j['items']),
                'PRICE'=>['PRICE|'.$j['pricing']['idpag']],
                'CHANGE'=>['CHANGE|'.$j['event']['origin'],'CHANGE|'.$j['event']['target']],
                default=>[$k.'|'.$j['source']['id']]
            };
            foreach($targets as $target){self::check(!isset($resources[$target]),'DEV_DUPLICATE_RESOURCE');$resources[$target]=true;}
            $j['clock']='UTC';$j['id']=self::hash($j);self::check(!isset($seen[$j['id']]),'DEV_DUPLICATE');$seen[$j['id']]=true;$jobs[]=$j;
        }
        // A second pass must follow any dependent writes. Compiler sees only real
        // DEV rows, never pretends that a proposed predecessor is committed.
        return $jobs;
    }
}
