<?php
declare(strict_types=1);
// Independent read-only complement; see DEC-MIG-COMPLEMENT-WEB-SIF-2027-01-01-01.
final class MigrationComplement
{
    const FORMAT='PRISMA_MIGRATION_COMPLEMENT_V1';
    const PAGE=250;
    const MAX_DETAILS=20000;
    const MANUAL=['amigable','canonica','contingut','cursos','descomptes','festius_text','festius_dates','recent_titulat','reptes','inscripcions_reptes'];
    const USER_MANUAL=['promocions','codis_errors_web','tramitsDep'];
    const EXCLUDED=['provincies','keywords'];
    const GIFT='regal';
    const CREDIT='credit_balance';

    static function check(bool $ok,string $code):void{MigrationCoverage::check($ok,$code);}
    static function hash(mixed $value):string{return MigrationInitialSource::hash($value);}
    static function id(string $name):string{return MigrationCoverage::id($name);}
    static function read(PDO $db,string $sql,array $args=[]):array{return MigrationCoverageSupport::read($db,$sql,$args);}
    static function tasks():array{
        $tasks=[];
        foreach(self::MANUAL as $table){$tasks[]=[$table,'SOURCE'];$tasks[]=[$table,'TARGET'];}
        return [...$tasks,['regal','EVIDENCE'],['inscripcions','OWNER'],['factures','RESIDUAL']];
    }
    static function spec(array $map,array $meta,string $table):array{
        self::check(isset($map[$table]),'COMPLEMENT_MAP');
        $spec=$map[$table];
        foreach(['GESTIO','WEB'] as $r){
            self::check(MigrationCoverage::have($meta,$r,$table,$spec['cols'])&&$meta[$r][$table]['pk']===$spec['pk'],'COMPLEMENT_SCHEMA');
        }
        foreach($spec['pk'] as $k){
            self::check($meta['GESTIO'][$table]['columns'][$k][0]===$meta['WEB'][$table]['columns'][$k][0],'COMPLEMENT_PK_TYPE');
        }
        return $spec;
    }
    static function key(array $row,array $pk):array{return MigrationInitialSource::key($row,$pk);}
    static function keyed(array $rows,array $pk):array{
        $out=[];
        foreach($rows as $row){
            $hash=self::hash(self::key($row,$pk));
            self::check(!isset($out[$hash]),'COMPLEMENT_DUPLICATE_KEY');$out[$hash]=$row;
        }
        return $out;
    }
    static function page(PDO $db,string $table,array $spec,?array $cursor,bool $digest):array{
        [$where,$args]=MigrationLiveAnalysis::after($spec['pk'],$cursor);
        $cols=$digest?MigrationLiveAnalysis::projection($spec):implode(',',array_map([self::class,'id'],$spec['cols']));
        return self::read($db,'SELECT '.$cols.' FROM '.self::id($table).$where.' ORDER BY '.
            implode(',',array_map([self::class,'id'],$spec['pk'])).' LIMIT '.self::PAGE,$args);
    }
    static function matching(PDO $db,string $table,array $spec,array $page,bool $digest):array{
        if(!$page)return [];
        [$where,$args]=MigrationLiveAnalysis::filter($spec['pk'],array_map(fn($r)=>self::key($r,$spec['pk']),$page));
        $cols=$digest?MigrationLiveAnalysis::projection($spec):implode(',',array_map([self::class,'id'],$spec['cols']));
        return self::read($db,'SELECT '.$cols.' FROM '.self::id($table).' WHERE '.$where,$args);
    }
    // A MySQL collation-equivalent but byte-different PK is not a missing record.
    // Block the whole page, rather than suggesting an unsafe insert.
    static function compare(array $a,array $b,array $pk):array{
        $source=self::keyed($a,$pk);$dest=self::keyed($b,$pk);
        self::check(!array_diff_key($dest,$source),'COMPLEMENT_COLLATION_REVIEW');
        $result=['seen'=>count($a),'same'=>0,'different'=>[],'missing'=>[]];
        foreach($source as $h=>$row){
            $key=self::key($row,$pk);
            if(!isset($dest[$h]))$result['missing'][]=$key;
            elseif($row['__digest']===$dest[$h]['__digest'])$result['same']++;
            else $result['different'][]=$key;
        }
        return $result;
    }
    static function literal(string $v,string $type):string{
        if(in_array($type,['tinyint','smallint','mediumint','int','bigint'],true)){
            self::check(preg_match('/^-?[0-9]{1,20}$/D',$v)===1,'COMPLEMENT_LITERAL');return $v;
        }
        self::check(in_array($type,['char','varchar'],true)&&strlen($v)<=128&&preg_match('//u',$v)===1,'COMPLEMENT_LITERAL');
        // Hex SQL literal, not a quoted string: independent of NO_BACKSLASH_ESCAPES.
        return $v===''?"''":"CONVERT(X'".bin2hex($v)."' USING utf8mb4)";
    }
    static function selectSql(string $table,array $pk,array $types,array $keys):string{
        self::check(in_array($table,self::MANUAL,true)||in_array($table,['factures','inscripcions'],true),'COMPLEMENT_TABLE');
        self::check($keys&&count($keys)<=self::PAGE&&count($pk)===count($types),'COMPLEMENT_SQL_KEYS');
        $where=[];
        foreach($keys as $key){
            self::check(count($key)===count($pk),'COMPLEMENT_SQL_KEYS');
            $ands=[];
            foreach($pk as $i=>$col)$ands[]=self::id($col).'='.self::literal($key[$i],$types[$i]);
            $where[]='('.implode(' AND ',$ands).')';
        }
        return 'SELECT * FROM '.self::id($table).' WHERE '.implode(' OR ',$where).
            ' ORDER BY '.implode(',',array_map([self::class,'id'],$pk)).";\n";
    }
    static function detail(array &$s,string $group,string $table,array $items):void{
        if(!$items)return;
        $s['details'][$group][$table]??=[];
        self::check(count($s['details'][$group][$table])+count($items)<=self::MAX_DETAILS,'COMPLEMENT_DETAIL_LIMIT');
        array_push($s['details'][$group][$table],...$items);
    }
    static function count(array &$s,string $table,string $field,int $n=1):void{
        $s['counts'][$table][$field]=($s['counts'][$table][$field]??0)+$n;
    }
    static function advance(array &$s,array $page,array $pk):void{
        if(count($page)<self::PAGE){$s['task']++;$s['cursor']=null;}
        else $s['cursor']=self::key($page[count($page)-1],$pk);
        $s['steps']++;
    }
    static function manual(array $db,array $map,array $meta,array &$s,string $table,string $dir):void{
        $spec=self::spec($map,$meta,$table);$pk=$spec['pk'];
        $s['keys'][$table]=['pk'=>$pk,'types'=>array_map(fn($k)=>$meta['GESTIO'][$table]['columns'][$k][1],$pk)];
        [$from,$to]=$dir==='SOURCE'?['GESTIO','WEB']:['WEB','GESTIO'];
        $page=self::page($db[$from],$table,$spec,$s['cursor'],true);
        $matches=self::matching($db[$to],$table,$spec,$page,true);
        $r=self::compare($page,$matches,$pk);
        self::count($s,$table,strtolower($dir).'_seen',$r['seen']);
        if($dir==='SOURCE'){
            self::count($s,$table,'same',$r['same']);self::count($s,$table,'missing',count($r['missing']));self::count($s,$table,'different',count($r['different']));
            self::detail($s,'missing',$table,$r['missing']);self::detail($s,'different',$table,$r['different']);
        }else{
            self::count($s,$table,'target_only',count($r['missing']));self::detail($s,'target_only',$table,$r['missing']);
        }
        self::advance($s,$page,$pk);
    }
    static function claimState(array $claims,array $row,array $target,array $cols):string{
        if(!$claims)return 'CLAIM_ABSENT';
        if(count($claims)!==1)return 'CLAIM_MULTIPLE';
        $claim=$claims[0];
        if(!MigrationInitialSource::hex($claim['row_hash']??null)||!MigrationInitialSource::hex($claim['batch_hash']??null))return 'CLAIM_HASH_FORMAT_REVIEW';
        $source=MigrationInitialSource::digest($row,$cols);$dest=MigrationInitialSource::digest($target,$cols);
        $a=hash_equals($source,$claim['row_hash']);$b=hash_equals($dest,$claim['row_hash']);
        return $a&&$b?'CLAIM_MATCH_BOTH':($a?'CLAIM_MATCH_SOURCE_ONLY':($b?'CLAIM_MATCH_TARGET_ONLY':'CLAIM_HASH_MISMATCH'));
    }
    static function changedColumns(array $row,array $target,array $cols):array{
        $different=[];
        foreach($cols as $c)if(MigrationInitialSource::digest($row,[$c])!==MigrationInitialSource::digest($target,[$c]))$different[]=$c;
        return $different;
    }
    static function owner(array $db,array $map,array $meta,array &$s,string $env):void{
        $spec=self::spec($map,$meta,'inscripcions');$pk=$spec['pk'];$cols=$spec['cols'];$table='inscripcions';
        $page=self::page($db['GESTIO'],$table,$spec,$s['cursor'],false);
        $target=self::keyed(self::matching($db['WEB'],$table,$spec,$page,false),$pk);
        $claims=[];
        $can=$env==='production'&&MigrationCoverage::have($meta,'WEB','prisma_web_origin',['table_name','key_hash','row_hash','batch_hash']);
        if($can&&$page){
            $keys=array_map(fn($r)=>[self::hash(self::key($r,$pk))],$page);
            [$f,$a]=MigrationLiveAnalysis::filter(['key_hash'],$keys);
            $claims=MigrationCoverage::groups(self::read($db['WEB'],'SELECT key_hash,row_hash,batch_hash FROM prisma_web_origin WHERE table_name=? AND '.$f,[$table,...$a]),'key_hash');
        }
        foreach($page as $row){
            $key=self::key($row,$pk);$h=self::hash($key);$other=$target[$h]??null;
            self::count($s,$table,'seen');
            if($other===null){self::count($s,$table,'missing');self::detail($s,'missing',$table,[$key]);continue;}
            $changed=self::changedColumns($row,$other,$cols);
            if($changed){self::count($s,$table,'different');self::detail($s,'field_review',$table,[['key'=>$key,'columns'=>$changed]]);}
            else self::count($s,$table,'same');
            self::count($s,$table,$can?self::claimState($claims[$h]??[],$row,$other,$cols):'CLAIM_NOT_CHECKED');
        }
        // Diagnostic only: a mismatch under UTC is not a corrupted claim.
        // On the first page compare the same keys with the server-default session clock
        // used by the earlier read-only phase2; restore UTC before advancing.
        if($s['cursor']===null&&$can&&$page){
            $sample=['size'=>count($page),'timezone'=>'SESSION_DEFAULT_DIAGNOSTIC_ONLY','counts'=>[]];
            try{
                foreach(['GESTIO','WEB'] as $role)self::check($db[$role]->exec('SET SESSION time_zone=DEFAULT')!==false,'COMPLEMENT_CLOCK');
                $sa=self::keyed(self::matching($db['GESTIO'],$table,$spec,$page,false),$pk);
                $sb=self::keyed(self::matching($db['WEB'],$table,$spec,$page,false),$pk);
                foreach($page as $r){
                    $h=self::hash(self::key($r,$pk));
                    $category=isset($sa[$h],$sb[$h])?self::claimState($claims[$h]??[],$sa[$h],$sb[$h],$cols):'SAMPLE_DRIFT';
                    $sample['counts'][$category]=($sample['counts'][$category]??0)+1;
                }
            }finally{
                foreach(['GESTIO','WEB'] as $role)self::check($db[$role]->exec("SET SESSION time_zone='+00:00'")!==false,'COMPLEMENT_CLOCK');
            }
            $s['owner_clock_sample']=$sample;
        }
        self::advance($s,$page,$pk);
    }
    static function positive(mixed $v):bool{return is_string($v)||is_int($v)?preg_match('/^[0-9]+$/D',(string)$v)===1&&(int)$v>0:false;}
    static function giftEvidence(array $row):string{
        return ($row['USAT']===null?'USE_NULL':((string)$row['USAT']==='0'?'USE_ZERO':'USE_OTHER')).'_'.(self::positive($row['FACT_REL'])?'LINK_PRESENT':'LINK_NOT_POSITIVE');
    }
    static function gift(array $db,array $meta,array &$s):void{
        $table='regal';$spec=['pk'=>['ID'],'cols'=>['ID','USAT','FACT_REL']];
        self::check(MigrationCoverage::have($meta,'GESTIO',$table,$spec['cols'])&&$meta['GESTIO'][$table]['pk']===$spec['pk'],'COMPLEMENT_GIFT_SCHEMA');
        $page=self::page($db['GESTIO'],$table,$spec,$s['cursor'],false);
        $ids=array_values(array_unique(array_filter(array_column($page,'FACT_REL'),[self::class,'positive'])));
        $orig=MigrationCoverage::groups(MigrationCoverage::byKeys($db['GESTIO'],'factures','id',['id'],$ids),'id');
        $claims=MigrationCoverage::fiscalReady($meta)?MigrationCoverageSupport::coverage($db['SIF'],$ids):[];
        foreach($page as $r){
            $key=(string)$r['ID'];$family=(string)($r['FACT_REL']??'');$e=self::giftEvidence($r);
            self::count($s,$table,'seen');self::count($s,$table,$e);
            $link=self::positive($r['FACT_REL'])?(isset($orig[$family])?(isset($claims[$family])?'SOURCE_AND_CLAIM_PRESENT':'SOURCE_PRESENT_CLAIM_UNPROVEN'):'SOURCE_NOT_FOUND'):'NO_POSITIVE_LINK';
            self::count($s,$table,$link);
            self::detail($s,'gift_review',$table,[['id'=>$key,'usage_and_link'=>$e,'link_observation'=>$link]]);
        }
        self::advance($s,$page,$spec['pk']);
    }
    static function fiscalEvidence(array $r):array{
        // Observations only: these fields are not proof of issuance or payment.
        $generated=$r['generada']!==null&&(string)$r['generada']!==''&&!str_starts_with((string)$r['generada'],'0000-00-00');
        $paidDate=$r['data_pagament']!==null&&(string)$r['data_pagament']!==''&&!str_starts_with((string)$r['data_pagament'],'0000-00-00');
        $type=(string)$r['tipus'];
        return ['generated_date'=>$generated,'e_fact'=>(string)$r['E_FACT']==='1','legacy_type'=>preg_match('/^[A-Za-z]$/D',$type)?$type:'OTHER',
            'family_reference'=>self::positive($r['factura_relacionada']),'payment_date_hint'=>$paidDate,'order_hint'=>self::positive($r['num_comanda'])];
    }
    static function fiscal(array $db,array $meta,array &$s):void{
        self::check(MigrationCoverage::fiscalReady($meta),'COMPLEMENT_FISCAL_SCHEMA');
        $table='factures';$spec=['pk'=>['id'],'cols'=>[...MigrationCoverage::originColumns(),'tipus','data_pagament','num_comanda']];
        self::check(MigrationCoverage::have($meta,'GESTIO',$table,$spec['cols']),'COMPLEMENT_FISCAL_SCHEMA');
        $observable=MigrationCoverage::have($meta,'SIF','historical_pending_issue',['source_id','original_reference','family_id','original_amount','status']);
        $page=self::page($db['GESTIO'],$table,$spec,$s['cursor'],false);$ids=array_column($page,'id');
        $claims=MigrationCoverageSupport::coverage($db['SIF'],$ids);
        $pending=$observable?MigrationCoverage::groups(MigrationCoverage::byKeys($db['SIF'],'historical_pending_issue','source_id',['source_id','original_reference','family_id','original_amount','status'],$ids),'source_id'):[];
        $s['pending_observable']=$observable;
        foreach($page as $r){
            $class=MigrationCoverage::fiscalClass($r,$claims[$r['id']]??[],$pending[$r['id']]??[],$observable);
            self::count($s,$table,'seen');self::count($s,$table,$class);
            if($class==='ORIGIN_CLAIM_MATCH')continue;
            $e=self::fiscalEvidence($r);$e=['id'=>(string)$r['id'],'classification'=>$class]+$e;
            self::detail($s,'fiscal_review',$table,[$e]);
            self::count($s,$table,$class.'_'.($e['generated_date']?'GEN_DATE':'NO_GEN_DATE').'_'.($e['e_fact']?'E_FACT_1':'E_FACT_OTHER'));
        }
        self::advance($s,$page,$spec['pk']);
    }
    static function schemaPin(array $meta):string{
        $scope=['GESTIO'=>[...self::MANUAL,'regal','inscripcions','factures'],
            'WEB'=>[...self::MANUAL,'inscripcions','prisma_web_origin'],
            'SIF'=>['factura','historical_invoice_legacy_coverage','historical_pending_issue','credit_balance']];
        $out=[];
        foreach($scope as $role=>$tables)foreach($tables as $table)$out[$role][$table]=$meta[$role][$table]??null;
        return self::hash($out);
    }
    static function fresh(string $binding,string $run,string $env):array{
        return ['binding'=>$binding,'run'=>$run,'environment'=>$env,'pins'=>null,'schema'=>null,'task'=>0,'cursor'=>null,'steps'=>0,'keys'=>[],'counts'=>[],'details'=>[]];
    }
    static function step(array $db,array $map,array $meta,array &$s):void{
        [$table,$dir]=self::tasks()[$s['task']];
        if(in_array($table,self::MANUAL,true))self::manual($db,$map,$meta,$s,$table,$dir);
        elseif($table===self::GIFT)self::gift($db,$meta,$s);
        elseif($table==='inscripcions')self::owner($db,$map,$meta,$s,$s['environment']);
        else self::fiscal($db,$meta,$s);
    }
    static function sql(array $s):string{
        $out="-- NOMÉS LECTURA. Entorn comparat: ".$s['environment'].". Executar a GESTIO.\n-- Les claus mancaven a WEB de l’entorn indicat quan es van observar.\n-- Revalidar el mateix WEB abans d'importar manualment; cap INSERT automàtic.\n";
        foreach(self::MANUAL as $table){
            $out.="\n-- ".$table."\n";$keys=$s['details']['missing'][$table]??[];
            if(!$keys){$out.="-- Cap clau absent observada.\n";continue;}
            $spec=$s['keys'][$table];
            foreach(array_chunk($keys,self::PAGE) as $chunk)$out.=self::selectSql($table,$spec['pk'],$spec['types'],$chunk);
        }
        return $out;
    }
    static function report(array $s,string $status,?string $code=null):array{
        return ['format'=>self::FORMAT,'run'=>$s['run'],'environment'=>$s['environment'],'status'=>$status,'code'=>$code,
            'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'assessment'=>'OBSERVATION_ONLY',
            'updated_at'=>gmdate('c'),'task'=>$s['task'],'tasks_total'=>count(self::tasks()),'steps'=>$s['steps'],
            'manual_sql_ready'=>$s['task']>=2*count(self::MANUAL),'counts'=>$s['counts'],
            'owner_clock_sample'=>$s['owner_clock_sample']??null,'pending_observable'=>$s['pending_observable']??null,
            'plan_membership_verified'=>false,'fiscal_payment_proof_verified'=>false,
            'user_manual'=>self::USER_MANUAL,'excluded'=>self::EXCLUDED,'gift_policy'=>'EVIDENCE_REVIEW_ONLY',
            'credit_balance_policy'=>'DEFERRED_NO_BACKFILL','snapshot_semantics'=>'READ_ONLY_PER_TICK_NOT_GLOBAL_SNAPSHOT',
            'next'=>'Contrast the seven plans and owner evidence; no new application authorization.'];
    }
}
