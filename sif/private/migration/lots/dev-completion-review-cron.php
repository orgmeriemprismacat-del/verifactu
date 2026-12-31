<?php
declare(strict_types=1);
// Only enrollments and invoices from the sealed census, with read-only
// calculations for the missing modern data. Never generates an apply plan.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true); // existing private include marker
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/preparation.php';
require_once __DIR__.'/dev-completion.php';
final class MigrationDevReviewSummary
{
    const FORMAT='DEV_COMPLETION_REVIEW_SUMMARY_V2';
    const SCOPE=['inscripcions','factures'];
    const NEW_FIELDS=['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI','USOC_PAYMENT_MODEL'];
    const STATUSES=['MATCH','ABSENT','DIFFERENT','DEV_ONLY_EXCLUDED'];
    static function check(bool $ok,string $code='SUMMARY_INVALID'):void{MigrationLiveAnalysis::check($ok,$code);}
    static function count(array &$a,string $k):void{$a[$k]=($a[$k]??0)+1;}
    static function code(mixed $v):string{
        self::check(is_string($v)&&preg_match('/^[A-Z][A-Z0-9_]{0,100}$/D',$v)===1,'SUMMARY_CODE');return $v;
    }
    static function verify(array $r,array $s,array $m):void{
        self::check(($r['format']??null)==='DEV_COMPLETION_V1'&&($r['status']??null)==='FINISHED'&&($r['go']??null)==='NO_GO'
            &&($s['format']??null)==='DEV_COMPLETION_V1'&&($s['phase']??null)==='finished'
            &&($m['format']??null)==='DEV_COMPLETION_V1'&&($m['approved']??null)===false
            &&($r['run']??null)===($s['run']??null)&&$m['run']===$r['run'],'SUMMARY_UNSEALED');
        $digest=hash('sha256',json_encode([$s['binding'],$s['started'],$s['pages']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        self::check($digest===$r['manifest']&&$digest===$m['manifest']&&$s['pages']===$m['pages']
            &&count($m['pages'])===$r['pages']&&$r['tables']===$s['tables'],'SUMMARY_MANIFEST');
    }
    static function refs(array $m):array{return array_filter($m['pages'],fn($p)=>in_array($p['table'],self::SCOPE,true));}
    static function init(array $r,int $n):array{
        return ['format'=>self::FORMAT,'run'=>$r['run'],'manifest'=>$r['manifest'],'status'=>'IN_PROGRESS',
            'scope'=>self::SCOPE,'pages_processed'=>0,'pages_total'=>$n,'tables'=>[],'projection_lanes'=>[],'projection_terms_by_lane'=>[],
            'projection_snapshot_by_lane'=>[],'fiscal_counts'=>[],'fiscal_by_row_status'=>[],
            'calculation'=>['rows'=>[],'new_fields'=>[],'document_format_hints'=>[],'usoc_evidence'=>[],'economics'=>[],'invoice'=>[]],
            'candidate_pages'=>[],'approved_jobs'=>0,'go'=>'NO_GO'];
    }
    static function page(array &$out,array $page,array $ref,array $map):void{
        $t=$ref['table'];$dir=$page['direction']??null;
        self::check(in_array($t,self::SCOPE,true)&&isset($map[$t])&&($page['table']??null)===$t&&($page['target']??null)===$map[$t]['dest']
            &&($page['format']??null)==='DEV_COMPLETION_V1'&&($page['approved']??null)===false
            &&in_array($dir,['source','dev'],true)&&is_array($page['entries']??null)
            &&array_is_list($page['entries'])&&count($page['entries'])===$ref['n'],'SUMMARY_PAGE');
        $a=&$out['tables'][$t];
        $a??=['observed'=>[],'changed_columns'=>[],'changed_column_sets'=>[]];
        foreach($page['entries'] as $entry){
            $status=$entry['status']??null;
            self::check(in_array($status,self::STATUSES,true)&&($dir==='dev')===($status==='DEV_ONLY_EXCLUDED'),'SUMMARY_STATUS');
            self::count($a['observed'],$status);
            if($status==='DIFFERENT'){
                $fields=$entry['fields']??null;
                self::check(is_array($fields)&&array_is_list($fields)&&$fields!==[]
                    &&!array_diff($fields,$map[$t]['cols'])&&count(array_unique($fields))===count($fields),'SUMMARY_FIELDS');
                sort($fields,SORT_STRING);
                foreach($fields as $f)self::count($a['changed_columns'],$f);
                self::count($a['changed_column_sets'],json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            }
            if($dir==='dev')continue;
            if($t==='inscripcions'){
                $p=$entry['projection']??[];$lane=self::code($p['lane']??null);
                self::count($out['projection_lanes'],$lane);
                $out['projection_terms_by_lane'][$lane]??=[];$out['projection_snapshot_by_lane'][$lane]??=[];
                self::count($out['projection_terms_by_lane'][$lane],self::code($p['terms']??null));
                self::count($out['projection_snapshot_by_lane'][$lane],self::code($p['state']??null));
            }
            if($t==='factures'){
                $f=$entry['fiscal']??[];$selection=self::code($f['prod_selection']??null);
                foreach(['fields','bridge','prod_selection'] as $k)self::count($out['fiscal_counts'],self::code($f[$k]??null));
                self::check(is_bool($f['generation_observed']??null)&&is_bool($f['closure_observed']??null),'SUMMARY_FISCAL');
                $group=$selection.'|'.($f['generation_observed']?'DATED':'NO_VALID_DATE').'|'.($f['closure_observed']?'CLOSURE_OBSERVED':'CLOSURE_PENDING');
                $out['fiscal_by_row_status'][$status]??=[];self::count($out['fiscal_by_row_status'][$status],$group);
            }
        }
        $out['pages_processed']++;
    }
    // Format hints are not declarations of identity or nationality.
    static function documentHint(mixed $v):string{
        $v=strtoupper(trim((string)$v));$letters='TRWAGMYFPDXBNJZSQVHLCKE';
        if(preg_match('/^([0-9]{8})([A-Z])$/D',$v,$m))return $letters[(int)$m[1]%23]===$m[2]?'DNI_CHECKSUM_HINT':'DOCUMENT_REVIEW';
        if(preg_match('/^([XYZ])([0-9]{7})([A-Z])$/D',$v,$m)){
            $digits=['X'=>'0','Y'=>'1','Z'=>'2'][$m[1]].$m[2];
            return $letters[(int)$digits%23]===$m[3]?'NIE_CHECKSUM_HINT':'DOCUMENT_REVIEW';
        }
        return $v===''?'DOCUMENT_MISSING':'DOCUMENT_REVIEW';
    }
    static function money(mixed $v):?int{
        if(!preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))return null;
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
    }
    static function enrollment(array $src,?array $new,array $entry,array &$agg,array $available,array $usoc):array{
        $hint=self::documentHint($src['DNI']??null);self::count($agg['document_format_hints'],$hint);
        $net=self::money($src['A_PAGAR']??null);$paid=self::money($src['PAGAMENT']??null);
        $delta=$net!==null&&$paid!==null?$net-$paid:null;
        $balance=match(true){$delta===null||$net<0||$paid<0=>'AMOUNTS_REVIEW',$delta>0=>'LEGACY_POSITIVE_DIFFERENCE',$delta<0=>'LEGACY_NEGATIVE_DIFFERENCE',default=>'LEGACY_EQUAL_AMOUNTS'};
        self::count($agg['economics'],$balance);
        $isUsoc=(string)($src['TIPUS_DESC']??'')==='4';
        $model=$isUsoc?match(true){
            ($usoc['affiliate']??0)>0&&($usoc['contract']??0)>0=>'USOC_BOTH_EVIDENCES_REVIEW',
            ($usoc['affiliate']??0)>0=>'USOC_AFFILIATE_EVIDENCE_UNVERIFIED',
            ($usoc['contract']??0)>0=>'USOC_CONTRACT_EVIDENCE_UNVERIFIED',
            default=>'USOC_MODEL_UNKNOWN'
        }:'NO_USOC_DISCOUNT_MARKER';
        self::count($agg['usoc_evidence'],$model);
        $fields=[];
        foreach(self::NEW_FIELDS as $f){
            if(!in_array($f,$available,true))$state='STRUCTURE_REVIEW';
            elseif($new===null)$state='NEW_SOURCE_ROW';
            elseif(!array_key_exists($f,$new))$state='STRUCTURE_REVIEW';
            elseif($new[$f]===null||$new[$f]==='')$state='EMPTY_HISTORICAL';
            else $state='EXISTING_DEV_VALUE_REVIEW';
            $policy=match($f){
                'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'=>'DECLARATION_REQUIRED_NO_INFERENCE',
                'PAIS_DOMICILI'=>'HISTORICAL_NULL_NO_INFERRED_BACKFILL',
                default=>$isUsoc?'ORIGINAL_AFFILIATION_OR_CONTRACT_PROOF_REQUIRED':'NO_MODEL_INFERRED'
            };
            $agg['new_fields'][$f]??=[];self::count($agg['new_fields'][$f],$state);
            // Null here means no proposed value, not an instruction to UPDATE NULL.
            $fields[$f]=['state'=>$state,'policy'=>$policy,'proposed_value'=>null];
        }
        return ['new_fields'=>$fields,'format_hint'=>$hint,'usoc_evidence'=>$model,
            'observed_net_cents'=>$net,'observed_paid_cents'=>$paid,'observed_difference_cents'=>$delta,
            'balance_observation'=>$balance,'payment_or_debt_certified'=>false,
            'legacy_idpag'=>MigrationPreparation::positive($src['IDPAG']??null)?(int)$src['IDPAG']:null,
            'legacy_invoice_family'=>MigrationPreparation::positive($src['FACTURA_RELACIONADA']??null)?(int)$src['FACTURA_RELACIONADA']:null,
            'projection_lane'=>$entry['projection']['lane']??null];
    }
    static function invoice(array $src,array $entry,array &$agg):array{
        $amount=self::money($src['import']??null);$year=(string)($src['any']??'');
        $seq=(string)($src['ordre']??'');$series=(string)($src['tipus']??'');
        $visible=(string)($src['num']??'');
        $number=preg_match('/^[A-Z]$/D',$series)&&preg_match('/^[0-9]{4}$/D',$year)
            &&preg_match('/^[1-9][0-9]{0,9}$/D',$seq)&&$visible===$series.$year.'/'.$seq;
        $date=MigrationPreparation::date($src['generada']??null);
        $family=MigrationPreparation::positive($src['factura_relacionada']??null);
        $efact=in_array((string)($src['E_FACT']??''),['0','1'],true);
        foreach([$number?'ORIGINAL_NUMBER_CONSISTENT':'ORIGINAL_NUMBER_REVIEW',$date?'GENERATION_DATE_OBSERVED':'GENERATION_DATE_NOT_VALID',
            $family?'LEGACY_FAMILY_PRESENT':'LEGACY_FAMILY_REVIEW',$amount!==null?'ORIGINAL_TOTAL_OBSERVED':'ORIGINAL_TOTAL_REVIEW',
            $efact?'ORIGINAL_E_FACT_OBSERVED':'ORIGINAL_E_FACT_REVIEW'] as $code)self::count($agg['invoice'],$code);
        // Keep facts from the original; no UUID, issuance, IVA or payment inferred.
        $mapped=['TIPUS_SERIE'=>$number?$series:null,'ANY_FACT'=>$number?(int)$year:null,
            'NUM_SEQ'=>$number?(int)$seq:null,'NUM_VISIBLE'=>$number?$visible:null,
            'TOTAL_CENTS'=>$amount,'E_FACT'=>$efact?(int)$src['E_FACT']:null];
        return ['original_field_candidates'=>$mapped,'observed_total_cents'=>$amount,'number_consistent'=>$number,'generation_date_observed'=>$date,
            'family_observed'=>$family,'e_fact_observed'=>$efact,'historical_selection'=>$entry['fiscal']['prod_selection']??'EXCLUDED_PENDING',
            'invoice_issued_certified'=>false,'sif_uuid_proposed'=>null,'payment_proposed'=>null];
    }
    static function extraRows(PDO $d,array $keys,array $cols):array{
        if(!$cols)return [];
        [$w,$a]=MigrationLiveAnalysis::filter(['ID'],$keys);
        return MigrationLiveAnalysis::index(MigrationDevCompletion::read($d,'SELECT ID,'.implode(',',array_map([MigrationLiveAnalysis::class,'id'],$cols)).' FROM inscripcions WHERE '.$w,$a),['ID']);
    }
    static function evidenceCounts(PDO $d,array $keys,array $structures):array{
        $out=[];[$w,$a]=MigrationLiveAnalysis::filter(['ID_INSC'],$keys);
        foreach(['usoc_affiliate_enrollment_price_snapshot'=>'affiliate','usoc_enrollment_contract_quote'=>'contract'] as $t=>$kind){
            if(!($structures[$t]??false))continue;
            foreach(MigrationDevCompletion::read($d,'SELECT ID_INSC,COUNT(*) n FROM '.MigrationLiveAnalysis::id($t).' WHERE '.$w.' GROUP BY ID_INSC',$a) as $v)$out[(string)$v['ID_INSC']][$kind]=(int)$v['n'];
        }
        return $out;
    }
    static function calculate(array &$out,array $page,array $ref,array $map,array $db,array $available,array $structures):array{
        $t=$ref['table'];self::check(in_array($t,self::SCOPE,true),'SUMMARY_SCOPE');
        if($page['direction']==='dev')return []; // never query or export DEV-only rows
        $m=$map[$t];$keys=array_column($page['entries'],'key');
        self::check(count($keys)===count($page['entries'])&&count($keys)>0,'SUMMARY_KEYS');
        $src=MigrationDevCompletion::lookup($db['gestio'],$t,$m,$keys);
        $dst=MigrationDevCompletion::lookup($db[$m['dest']],$t,$m,$keys);
        $extra=$t==='inscripcions'?self::extraRows($db['web_dev'],$keys,$available):[];
        $usoc=$t==='inscripcions'?self::evidenceCounts($db['web_dev'],$keys,$structures):[];
        $agg=&$out['calculation'];$result=[];
        foreach($page['entries'] as $entry){
            $k=json_encode($entry['key'],JSON_THROW_ON_ERROR);
            $a=$src[$k]??null;$b=$dst[$k]??null;
            $sh=$a===null?null:MigrationDevCompletion::digest($a,$m);
            $dh=$b===null?null:MigrationDevCompletion::digest($b,$m);
            $fresh=$sh!==null&&$sh===$entry['source_hash']&&$dh===$entry['dev_hash'];
            $agg['rows'][$t]??=[];self::count($agg['rows'][$t],$fresh?'SEALED_FIELDS_MATCH_LIVE':'LIVE_DRIFT_REVIEW');
            $item=['key'=>$entry['key'],'source_hash'=>$entry['source_hash'],'dev_hash'=>$entry['dev_hash'],'fresh'=>$fresh,
                'status'=>$entry['status'],'approved'=>false];
            if($fresh)$item['calculation']=$t==='inscripcions'?self::enrollment($a,$b===null?null:($extra[$k]??[]),$entry,$agg,$available,$usoc[(string)$a['ID']]??[]):self::invoice($a,$entry,$agg);
            $result[]=$item;
        }
        return $result;
    }
    static function finish(array &$out,array $r,array $map):void{
        self::check($out['pages_processed']===$out['pages_total'],'SUMMARY_COUNT');
        foreach(self::SCOPE as $t){
            $v=$r['tables'][$t]??[];
            self::check(isset($map[$t])&&($v['finished']??null)===true&&($v['count_consistent']??null)===true,'SUMMARY_TABLE');
            $a=&$out['tables'][$t];$a??=['observed'=>[],'changed_columns'=>[],'changed_column_sets'=>[]];
            foreach(['ABSENT'=>'absent','DIFFERENT'=>'different','DEV_ONLY_EXCLUDED'=>'dev_only','MATCH'=>'match'] as $status=>$k){
                $expected=$v[$k];
                self::check(($a['observed'][$status]??0)===$expected,'SUMMARY_COUNT');
            }
            $a['target']=$map[$t]['dest'];$a['source_rows']=$v['source'];$a['matching_rows']=$v['match'];
            arsort($a['changed_columns']);arsort($a['changed_column_sets']);
            unset($a);
        }
        self::check($out['projection_lanes']==$r['projections']&&$out['fiscal_counts']==$r['fiscal'],'SUMMARY_COUNT');
        $out['status']='FINISHED';$out['count_consistent']=true;
    }
}
// A direct CLI invocation runs the cron; requiring the class for a CLI unit test is inert.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
$base=dirname(__DIR__,2).'/migration-data/dev-completion';$lock=null;$active=false;$out=null;$path=$base.'/review-summary.json';
try{
    MigrationPreparation::privateDir($base);
    MigrationDevReviewSummary::check(!is_link($base.'/lock'),'PATH');
    $lock=fopen($base.'/lock','c');MigrationDevReviewSummary::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_REVIEW_BUSY\n";exit;}
    $active=true;
    $report=MigrationPreparation::read($base.'/report.json',4194304);
    MigrationDevReviewSummary::check(MigrationLiveAnalysis::validRun($report['run']??null),'SUMMARY_RUN');
    $dir=$base.'/'.$report['run'];MigrationPreparation::privateDir($dir);
    $state=MigrationPreparation::read($dir.'/state.json');
    $manifest=MigrationPreparation::read($dir.'/manifest.json');
    MigrationDevReviewSummary::verify($report,$state,$manifest);
    $map=MigrationLiveAnalysis::map();
    $refs=MigrationDevReviewSummary::refs($manifest);$indices=array_keys($refs);
    $out=MigrationDevReviewSummary::init($report,count($refs));
    if(is_file($path)){
        $previous=MigrationPreparation::read($path);
        if(($previous['format']??null)===$out['format']&&($previous['manifest']??null)===$out['manifest']
            &&($previous['run']??null)===$out['run']&&($previous['pages_total']??null)===$out['pages_total']
            &&in_array($previous['status']??null,['IN_PROGRESS','FINISHED','ERROR'],true))$out=$previous;
    }
    if($out['status']==='FINISHED'){echo "DEV_REVIEW_FINISHED\n";exit;}
    $out['status']='IN_PROGRESS';unset($out['code']);
    $started=microtime(true);$out['stage']='CONNECT_READ_ONLY';$out['updated']=gmdate('c');
    MigrationLiveAnalysis::atomic($path,$out);
    // Same existing PAY-DEV runtime; no production DB connections.
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);
    $c=require $cfg;MigrationLiveAnalysis::validate($c);
    MigrationDevReviewSummary::check(($c['dev_completion_run']??$c['run'])===$report['run']&&MigrationLiveAnalysis::sourceMode($c)!=='import','SUMMARY_RUN');
    [$db,$pins]=MigrationAnalysisDb::open($c);MigrationDevCompletion::utc($db);
    // Validate the existing full binding without scanning excluded tables.
    $initial=MigrationDevCompletion::init($map,$pins,$state['structures'],$report['run']);
    MigrationDevReviewSummary::check($initial['binding']===$state['binding'],'SUMMARY_PIN_CHANGED');
    $actual=MigrationDevCompletion::columns($db['web_dev'],'inscripcions');
    $available=array_values(array_intersect(MigrationDevReviewSummary::NEW_FIELDS,array_keys($actual)));
    if(isset($out['new_fields_present']))MigrationDevReviewSummary::check($out['new_fields_present']===$available,'SUMMARY_SCHEMA_CHANGED');
    $out['new_fields_present']=$available;
    $out['new_fields_missing']=array_values(array_diff(MigrationDevReviewSummary::NEW_FIELDS,$available));
    // Only the two relevant evidence tables, never the other legacy catalogs.
    $structures=[];foreach(['usoc_affiliate_enrollment_price_snapshot','usoc_enrollment_contract_quote'] as $t)
        $structures[$t]=isset(MigrationDevCompletion::columns($db['web_dev'],$t)['ID_INSC']);
    if(isset($out['evidence_structures']))MigrationDevReviewSummary::check($out['evidence_structures']===$structures,'SUMMARY_SCHEMA_CHANGED');
    $out['evidence_structures']=$structures;
    $candidateDir=$dir.'/focused-candidates-v2';MigrationPreparation::privateDir($candidateDir);
    $out['stage']='FOCUSED_CALCULATION';
    do{
        if($out['pages_processed']>=$out['pages_total'])break;
        $i=$indices[$out['pages_processed']];$ref=$refs[$i];
        MigrationDevReviewSummary::check($ref['file']===sprintf('page-%07d.json',$i)&&preg_match('/^[a-f0-9]{64}$/D',$ref['sha256'])===1,'SUMMARY_PATH');
        $page=MigrationPreparation::read($dir.'/'.$ref['file'],16777216,$ref['sha256']);
        MigrationDevReviewSummary::page($out,$page,$ref,$map);
        $items=MigrationDevReviewSummary::calculate($out,$page,$ref,$map,$db,$available,$structures);
        if($items){
            $name=sprintf('calculation-%07d.json',$i);$file=$candidateDir.'/'.$name;
            MigrationLiveAnalysis::atomic($file,['format'=>MigrationDevReviewSummary::FORMAT,'manifest'=>$out['manifest'],'table'=>$ref['table'],
                'entries'=>$items,'approved'=>false,'go'=>'NO_GO']);
            $out['candidate_pages'][]=['file'=>$name,'sha256'=>hash_file('sha256',$file),'table'=>$ref['table'],'rows'=>count($items)];
        }
        // Checkpoint each completed page; interruption before checkpoint repeats it.
        $out['updated']=gmdate('c');MigrationLiveAnalysis::atomic($path,$out);
    }while(microtime(true)-$started<min(15,$c['budget_seconds']));
    if($out['pages_processed']===$out['pages_total']){
        MigrationDevReviewSummary::finish($out,$report,$map);
        foreach(MigrationDevReviewSummary::SCOPE as $t)MigrationDevReviewSummary::check(array_sum($out['calculation']['rows'][$t]??[])===$report['tables'][$t]['source'],'SUMMARY_CALCULATION_COUNT');
        $out['stage']='COMPLETE';
    }
    $out['updated']=gmdate('c');MigrationLiveAnalysis::atomic($path,$out);
    echo 'DEV_REVIEW_'.$out['status']."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'SUMMARY_ERROR';
    if($active)try{
        $previous=is_file($path)?MigrationPreparation::read($path):[];
        // Retain only the last committed checkpoint, never partial in-memory counters.
        if(($previous['format']??null)!==MigrationDevReviewSummary::FORMAT)$previous=[];
        $previous['format']=MigrationDevReviewSummary::FORMAT;$previous['status']='ERROR';$previous['code']=$code;
        $previous['updated']=gmdate('c');$previous['approved_jobs']=0;$previous['go']='NO_GO';
        MigrationLiveAnalysis::atomic($path,$previous);
    }catch(Throwable){}
    error_log('MIGRATION_DEV_REVIEW '.$code);echo 'DEV_REVIEW_ERROR '.$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
