<?php
declare(strict_types=1);
// PAY-DEV only. Materialize sealed, private row proposals; never execute them.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
require_once __DIR__.'/dev-completion-review-cron.php';
final class MigrationDevFinalBatches
{
    const FORMAT='DEV_FINAL_BATCH_PROPOSALS_V1';
    const FIELDS=['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI','USOC_PAYMENT_MODEL'];
    static function check(bool $ok,string $code):void{MigrationLiveAnalysis::check($ok,$code);}
    static function count(array &$counts,string $key,int $n=1):void{$counts[$key]=($counts[$key]??0)+$n;}
    static function document(array $src,?array $dev,?array $extra):array{
        $hint=MigrationDevReviewSummary::documentHint($src['DNI']??null);
        // The reader uses the very same checksum hint that was sealed in V2.
        // Do not call a function added to the gated executor: FTP deployments
        // may upgrade the reader before the executor.
        $type=match($hint){'DNI_CHECKSUM_HINT'=>'DNI','NIE_CHECKSUM_HINT'=>'NIE',default=>null};
        // Meriem 31/12: ONLY a checksum-derived academic type and issuer.
        // This is not nationality, residence, identity verification or tax identity.
        $values=['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>$type===null?null:'ES','PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
        $change=[];$state=$type===null?'UNCLASSIFIED':'SOURCE_INFERENCE_APPROVED';
        $before=[];
        if($dev!==null){
            self::check($extra!==null&&!array_diff(self::FIELDS,array_keys($extra)),'FINAL_MODERN_SCHEMA');
            $before=array_intersect_key($extra,array_fill_keys(self::FIELDS,true));
            if($type!==null){
                if((string)$src['DNI']!==(string)$dev['DNI'])$state='DEV_IDENTITY_RECONCILE_FIRST';
                else{
                    $conflict=false;
                    foreach(['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'] as $f)
                        if($before[$f]!==null&&$before[$f]!==''&&$before[$f]!==$values[$f])$conflict=true;
                    if($conflict)$state='DEV_EXISTING_DOCUMENT_CONFLICT';
                    else{
                        foreach(['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'] as $f)
                            if($before[$f]===null||$before[$f]==='')$change[$f]=$values[$f];
                        $state=$change?'DEV_FILL_EMPTY':'DEV_ALREADY_CONSISTENT';
                    }
                }
            }
        }
        return ['format_hint'=>$hint,'prod_values'=>$values,'dev_before'=>$before,'dev_fill'=>$change,'state'=>$state,
            'fiscal_identity_certified'=>false,'domicile_inferred'=>false,'usoc_model_inferred'=>false];
    }
    static function delta(string $t,array $src,?array $dst,array $cmp,array $m):?array{
        if($cmp['status']==='MATCH')return null;
        if($dst===null)return ['route'=>'ROWS_INSERT_REVIEW','values'=>MigrationDevCompletion::mapped($src,$m),'before'=>null,'fields'=>null];
        $before=[];$values=[];
        foreach($cmp['fields'] as $f){$before[$f]=$dst[$f];$values[$f]=$src[$f];}
        // No independently applying a subset of a financial/identity change.
        $identity=['DNI','NOM','COGNOMS','CORREU','ADRECA','Codi_Postal','Poblacio','TELEFON','PERFIL','Titulacio','ANY','MES','CURS','Grup','DATA_INSC'];
        $relationships=['IDPAG','FACTURA_RELACIONADA','TIPUS_INSC','ENTITAT'];
        $economic=['A_PAGAR','PAGAMENT','FRACCIO','FRACCIONAT','DATA PAG','TIPUS_DESC','VALID_DESC','pag_observacions','forma_pagament','DATA_BAIXA','MOTIU_BAIXA','QUI_BAIXA','INSC CURS','OBSERVACIONS','COMENTARIS'];
        $route=match(true){
            $t==='factures'=>'LEGACY_INVOICE_DIFFERENCE_REVIEW',
            (bool)array_intersect($cmp['fields'],$relationships)=>'RELATIONSHIP_FAMILY_REVIEW',
            (bool)array_intersect($cmp['fields'],$identity)=>'IDENTITY_EDITION_REVIEW',
            (bool)array_intersect($cmp['fields'],$economic)=>'ECONOMIC_STATE_REVIEW',
            default=>'ROWS_ADMINISTRATIVE_REVIEW'
        };
        return ['route'=>$route,'values'=>$values,'before'=>$before,'fields'=>$cmp['fields']];
    }
    // A cited catalog price is an observation, never synthesized purchase terms.
    static function price(array $r,array $matches,int $members):array{
        $price=count($matches)===1?$matches[0]:null;
        $amount=$price===null?null:MigrationDevReviewSummary::money($price['IMPORT']);
        $net=MigrationDevReviewSummary::money($r['A_PAGAR']??null);
        $date=$r['DATA_INSC']??null;
        $eligible=$price!==null&&$r['TIPUS_INSC']==='I'&&$members===1&&$amount!==null&&$amount>0&&$amount===$net
            &&MigrationInitialEvidence::validTime($date)&&MigrationInitialEvidence::validTime($price['DATAI'])
            &&MigrationInitialEvidence::validTime($price['DATAF'])&&$date>=$price['DATAI']&&$date<=$price['DATAF'];
        return ['route'=>$eligible?'DATED_SINGLE_CATALOG_PRICE_MATCH_REVIEW':'ORIGINAL_TERMS_REQUIRED',
            'catalog_evidence'=>$eligible?['edition'=>$price['ID_CURS'],'price_id'=>$price['ID_PREU'],'amount_cents'=>$amount,
                'valid_from'=>$price['DATAI'],'valid_to'=>$price['DATAF']]:null,
            // Even equal net/base cannot establish absence of promotions or owner.
            'base_cents_candidate'=>$eligible?$amount:null,'net_cents_observed'=>$net,'discount_cents_certified'=>null,
            'idpag_members_observed'=>$members>0?$members:null,'snapshot_authorized'=>false];
    }
    static function catalogs(PDO $src,array $rows):array{
        $keys=[];$groups=[];
        foreach($rows as $r){
            $key=MigrationLiveAnalysis::key($r,['ANY','MES','CURS']);$keys[$key]=[(string)$r['ANY'],(string)$r['MES'],(string)$r['CURS']];
        }
        $prices=[];$members=[];
        if($keys){
            [$w,$a]=MigrationLiveAnalysis::filter(['ANY','MES','CURS'],array_values($keys));
            // Qualified names in JOIN would be ambiguous; constrain editions first.
            $sql='SELECT c.ID_CURS,c.`ANY`,c.MES,c.CURS,c.ID_PREU,p.IMPORT,p.DATAI,p.DATAF FROM (SELECT ID_CURS,`ANY`,MES,CURS,ID_PREU FROM curs WHERE '.$w.') c LEFT JOIN preu p ON p.ID=c.ID_PREU';
            foreach(MigrationDevCompletion::read($src,$sql,$a) as $p)$prices[MigrationLiveAnalysis::key($p,['ANY','MES','CURS'])][]=$p;
        }
        // GESTIO may have no IDPAG index. Read membership only for actual
        // dated price matches, not every historical page.
        foreach($rows as $r)if(MigrationPreparation::positive($r['IDPAG'])&&self::price($r,
            $prices[MigrationLiveAnalysis::key($r,['ANY','MES','CURS'])]??[],1)['base_cents_candidate']!==null)
            $groups[(string)$r['IDPAG']]=[(string)$r['IDPAG']];
        if($groups){
            [$w,$a]=MigrationLiveAnalysis::filter(['IDPAG'],array_values($groups));
            foreach(MigrationDevCompletion::read($src,'SELECT IDPAG,COUNT(*) n FROM inscripcions WHERE '.$w.' GROUP BY IDPAG',$a) as $v)$members[(string)$v['IDPAG']]=(int)$v['n'];
        }
        return [$prices,$members];
    }
    static function fiscal(array $r,array $entry,array $calculation):array{
        $obs=$entry['fiscal'];
        $selection=$obs['prod_selection'];
        $route=match($selection){
            'HISTORICAL_ORIGIN_CANDIDATE_FISCAL_REVIEW'=>'CANONICAL_SIF_DEV_TRANSFER_REVIEW',
            'UNDATED_REFERENCE_REVIEW'=>'LEGACY_REFERENCE_ONLY_REVIEW',
            default=>'ORIGINAL_FISCAL_EVIDENCE_REQUIRED'
        };
        return ['route'=>$route,'legacy_invoice_id'=>$r['id'],'legacy_family'=>$r['factura_relacionada'],
            'original_fields'=>$calculation['original_field_candidates'],'generation_date'=>$obs['generation_observed']?$r['generada']:null,
            'closure_observed_at_census'=>$obs['closure_observed'],'canonical_origin'=>'HISTORIC_WEB_FACTURES',
            'required'=>['RECHECK_ORIGINAL_SOURCE','CANONICAL_SIF_GRAPH_AND_DOCUMENT_PROOF','RESOLVE_REAL_PROD_UUID_BEFORE_BRIDGE'],
            'create_fiscal_document'=>false,'issue_or_enqueue_aeat'=>false,'payment_proposed'=>null,'prod_uuid'=>null];
    }
    static function item(string $t,array $m,array $entry,array $calc,array $src,?array $dst,?array $extra,array $prices=[],int $members=0):array{
        $cmp=MigrationDevCompletion::compare($src,$dst,$m);
        foreach(['key','source_hash','dev_hash','status','fields'] as $k)self::check(($cmp[$k]??null)===($entry[$k]??null),'FINAL_LIVE_DRIFT');
        foreach(['key','source_hash','dev_hash','status'] as $k)self::check(($calc[$k]??null)===$entry[$k],'FINAL_CALCULATION_BINDING');
        self::check(($calc['fresh']??false)===true&&($calc['approved']??null)===false&&is_array($calc['calculation']??null),'FINAL_CALCULATION');
        $item=['key'=>$entry['key'],'source_hash'=>$entry['source_hash'],'dev_hash'=>$entry['dev_hash'],'status'=>$entry['status'],
            'source_values'=>MigrationDevCompletion::mapped($src,$m),'dev_delta'=>self::delta($t,$src,$dst,$cmp,$m),'approved'=>false];
        if($t==='inscripcions'){
            $doc=self::document($src,$dst,$extra);
            self::check($doc['format_hint']===$calc['calculation']['format_hint'],'FINAL_CALCULATION_DRIFT');
            // PROD payload never reads modern DEV values; no DEV-only record.
            $item['prod_web_fields']=$doc['prod_values'];
            if($dst===null)$item['dev_delta']['new_fields']=$doc['prod_values'];
            // A fill of blank fields is a separate proposal, never a side
            // effect of an unresolved legacy identity/financial reconciliation.
            if($dst!==null&&$cmp['status']!=='MATCH'&&$doc['dev_fill']){
                $doc['dev_fill_after_reconciliation']=$doc['dev_fill'];$doc['dev_fill']=[];
                $doc['state']='DEV_ROW_RECONCILE_FIRST';
            }
            unset($doc['prod_values']);$item['document']=$doc;
            $item['projection']=['lane'=>$entry['projection']['lane'],'terms'=>$entry['projection']['terms'],
                'legacy_idpag'=>$src['IDPAG'],'legacy_family'=>$src['FACTURA_RELACIONADA'],
                'amounts'=>array_intersect_key($calc['calculation'],array_fill_keys(['observed_net_cents','observed_paid_cents','observed_difference_cents'],true)),
                'price'=>self::price($src,$prices,$members),'usoc_model'=>null,'no_synthetic_events'=>true];
        } else $item['fiscal']=self::fiscal($src,$entry,$calc['calculation']);
        return $item;
    }
    static function page(array $db,array $map,array $page,array $ref,array $calculation):array{
        $t=$ref['table'];self::check(in_array($t,MigrationDevReviewSummary::SCOPE,true),'FINAL_SCOPE');
        if($page['direction']==='dev')return []; // only counts; no reads or export of DEV-only keys
        $m=$map[$t];$keys=array_column($page['entries'],'key');
        self::check($keys&&count($keys)===$ref['n']&&count($calculation)===$ref['n'],'FINAL_COUNT');
        $src=MigrationDevCompletion::lookup($db['gestio'],$t,$m,$keys);
        $dst=MigrationDevCompletion::lookup($db[$m['dest']],$t,$m,$keys);
        $extra=$t==='inscripcions'?MigrationDevReviewSummary::extraRows($db['web_dev'],$keys,self::FIELDS):[];
        self::check(count($src)===count($keys),'FINAL_LIVE_DRIFT');
        [$prices,$members]=$t==='inscripcions'?self::catalogs($db['gestio'],$src):[[],[]];
        $items=[];$seen=[];
        foreach($page['entries'] as $i=>$entry){
            $k=json_encode($entry['key'],JSON_THROW_ON_ERROR);
            self::check(isset($src[$k])&&!isset($seen[$k]),'FINAL_KEYS');$seen[$k]=true;
            $r=$src[$k];$p=$t==='inscripcions'?($prices[MigrationLiveAnalysis::key($r,['ANY','MES','CURS'])]??[]):[];
            $items[]=self::item($t,$m,$entry,$calculation[$i],$r,$dst[$k]??null,$extra[$k]??null,$p,$members[(string)($r['IDPAG']??'')]??0);
        }
        return $items;
    }
    static function documentJob(array $items,array $batch,string $evidence,string $dir,int $i):?array{
        $docs=[];
        foreach($items as $r){
            if($r['status']!=='MATCH'||!$r['document']['dev_fill'])continue;
            $before=array_intersect_key($r['document']['dev_before'],array_fill_keys(['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],true));
            // Recalculate from the original DNI and the precise prior fields.
            // No executor code is required until the future preview/apply.
            self::check(array_keys($before)===['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],'FINAL_DOCUMENT_BEFORE');
            $again=self::document($r['source_values'],$r['source_values'],$r['document']['dev_before']);
            self::check($again['state']==='DEV_FILL_EMPTY'&&$again['dev_fill']===$r['document']['dev_fill'],'FINAL_DOCUMENT_RECALCULATION');
            $after=array_intersect_key($again['prod_values'],$before);
            $docs[]=['key'=>$r['key'],'source_hash'=>$r['source_hash'],'before'=>$before,'after'=>$after];
        }
        if(!$docs)return null;
        // Exact evidence of the approved checksum rule, not evidence that
        // operational application has been authorized. No live plan changes.
        $proof=['format'=>'DEV_CHECKSUM_DOCUMENT_FIELDS_V1','rule'=>'DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14',
            'batch'=>$batch,'documents'=>$docs,'apply_authorized'=>false];
        $bytes=json_encode($proof,JSON_THROW_ON_ERROR);$hash=hash('sha256',$bytes);
        $file=$evidence.'/'.$hash;
        if(!is_file($file))MigrationLiveAnalysis::atomic($file,$proof);
        self::check(!is_link($file)&&hash_equals($hash,hash_file('sha256',$file)),'FINAL_DOCUMENT_PROOF');
        $job=['kind'=>'DOC_FIELDS','clock'=>'UTC','documents'=>$docs,'proof'=>$hash];$job['id']=MigrationDevCompletion::hash($job);
        $name=sprintf('document-job-%07d.json',$i);MigrationLiveAnalysis::atomic($dir.'/'.$name,$job);
        return ['file'=>$name,'sha256'=>hash_file('sha256',$dir.'/'.$name),'rows'=>count($docs)];
    }
    static function sealDocumentPlan(array $pages,string $dir):?array{
        $tmp=$dir.'/document-plan.'.bin2hex(random_bytes(6)).'.tmp';$f=fopen($tmp,'xb');self::check(is_resource($f),'FINAL_PLAN_WRITE');
        $hash=hash_init('sha256');$n=0;$rows=0;
        try{
            foreach($pages as $page){
                $j=$page['document_job']??null;if(!$j)continue;
                self::check(preg_match('/^document-job-[0-9]{7}\.json$/D',$j['file'])===1,'FINAL_PATH');
                $job=MigrationPreparation::read($dir.'/'.$j['file'],16777216,$j['sha256']);
                self::check($job['kind']==='DOC_FIELDS'&&count($job['documents'])===$j['rows'],'FINAL_DOCUMENT_JOB');
                $line=json_encode($job,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
                self::check(fwrite($f,$line)===strlen($line),'FINAL_PLAN_WRITE');hash_update($hash,$line);$n++;$rows+=$j['rows'];
            }
            fclose($f);$f=null;
            if(!$n)return null;
            $sha=hash_final($hash);$name='document-plan-'.$sha.'.jsonl';$path=$dir.'/'.$name;
            self::check(!is_link($path)&&chmod($tmp,0600)&&rename($tmp,$path),'FINAL_PLAN_WRITE');
            return ['file'=>$name,'sha256'=>$sha,'jobs'=>$n,'rows'=>$rows,'status'=>'PREVIEW_AND_PERMIT_REQUIRED','approved_apply'=>false];
        }finally{if(is_resource($f))fclose($f);if(is_file($tmp))unlink($tmp);}
    }
    static function tally(array &$out,string $t,array $items):void{
        foreach($items as $r){
            $out['rows'][$t]??=[];self::count($out['rows'][$t],$r['status']);
            if($r['dev_delta']!==null)self::count($out['dev_routes'],$r['dev_delta']['route']);
            if($t==='inscripcions'){
                self::count($out['document'],$r['document']['format_hint']);self::count($out['document'],$r['document']['state']);
                self::count($out['price'],$r['projection']['price']['route']);
            }else self::count($out['fiscal'],$r['fiscal']['route']);
        }
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
$base=dirname(__DIR__,2).'/migration-data/dev-completion';$path=$base.'/final-report.json';$lock=null;$active=false;$stage='START';
try{
    MigrationPreparation::privateDir($base);MigrationDevFinalBatches::check(!is_link($base.'/lock'),'FINAL_PATH');
    $lock=fopen($base.'/lock','c');MigrationDevFinalBatches::check(is_resource($lock),'FINAL_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_FINAL_BUSY\n";exit;}
    $active=true;$stage='PREVIOUS_MANIFEST';
    $report=MigrationPreparation::read($base.'/report.json',4194304);
    MigrationDevFinalBatches::check(MigrationLiveAnalysis::validRun($report['run']??null),'FINAL_RUN');
    $run=$report['run'];$dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    $state=MigrationPreparation::read($dir.'/state.json');$manifest=MigrationPreparation::read($dir.'/manifest.json');
    MigrationDevReviewSummary::verify($report,$state,$manifest);
    $summary=MigrationPreparation::read($base.'/review-summary.json');
    $C=MigrationDevFinalBatches::class;
    $C::check(($summary['format']??null)===MigrationDevReviewSummary::FORMAT&&($summary['status']??null)==='FINISHED'
        &&($summary['count_consistent']??null)===true&&$summary['run']===$run&&$summary['manifest']===$report['manifest']
        &&$summary['scope']===MigrationDevReviewSummary::SCOPE&&$summary['approved_jobs']===0&&$summary['go']==='NO_GO','FINAL_SUMMARY');
    $refs=MigrationDevReviewSummary::refs($manifest);$indices=array_keys($refs);$calcRefs=array_column($summary['candidate_pages'],null,'file');
    $C::check(count($calcRefs)===count($summary['candidate_pages'])&&count($refs)===$summary['pages_total'],'FINAL_SUMMARY_COUNT');
    $binding=MigrationDevCompletion::hash([$report['manifest'],hash_file('sha256',$base.'/review-summary.json'),$C::FORMAT]);
    $out=['format'=>$C::FORMAT,'run'=>$run,'binding'=>$binding,'source_manifest'=>$report['manifest'],'status'=>'IN_PROGRESS',
        'scope'=>MigrationDevReviewSummary::SCOPE,'pages_processed'=>0,'pages_total'=>count($refs),'pages'=>[],'rows'=>[],
        'dev_routes'=>[],'document'=>[],'price'=>[],'fiscal'=>[],'dev_only_excluded'=>0,'elapsed_seconds'=>0.0,
        'projection_policy'=>MigrationInitialReconciliation::PROJECTION_POLICY,'source_frozen'=>false,'approved_jobs'=>0,'go'=>'NO_GO'];
    if(is_file($path)){
        $previous=MigrationPreparation::read($path);
        if(($previous['format']??null)===$C::FORMAT&&($previous['binding']??null)===$binding){
            $C::check(($previous['run']??null)===$run&&($previous['pages_total']??null)===count($refs)
                &&is_int($previous['pages_processed'])&&$previous['pages_processed']>=0&&$previous['pages_processed']<=count($refs),'FINAL_CHECKPOINT');
            $out=$previous;
        }
    }
    $batchDir=$dir.'/final-batches-v1';MigrationPreparation::privateDir($batchDir);
    $evidence=dirname($base).'/evidencies';MigrationPreparation::privateDir($evidence);
    if($out['status']==='FINISHED'){echo "DEV_FINAL_FINISHED\n";exit;}
    $started=microtime(true);$out['status']='IN_PROGRESS';unset($out['error'],$out['code']);
    // This is information about the loaded base.php only, not a live preview
    // or permission for the future document plan.
    $out['document_executor_helpers']=function_exists('migrationDocumentType')&&function_exists('migrationDocumentFieldValues')
        &&function_exists('migrationDocumentFields')?'PRESENT_NOT_VALIDATED':'UPDATE_EXECUTOR_BEFORE_PREVIEW';
    $stage='CONNECT_READ_ONLY';$out['stage']=$stage;$out['updated']=gmdate('c');MigrationLiveAnalysis::atomic($path,$out);
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $C::check(($c['dev_completion_run']??$c['run'])===$run&&MigrationLiveAnalysis::sourceMode($c)!=='import','FINAL_RUN');
    [$db,$pins]=MigrationAnalysisDb::open($c);MigrationDevCompletion::utc($db);$map=MigrationLiveAnalysis::map();
    $C::check(MigrationDevCompletion::init($map,$pins,$state['structures'],$run)['binding']===$state['binding'],'FINAL_PIN_CHANGED');
    $C::check(!array_diff($C::FIELDS,array_keys(MigrationDevCompletion::columns($db['web_dev'],'inscripcions'))),'FINAL_MODERN_SCHEMA');
    foreach(MigrationDevReviewSummary::SCOPE as $t)MigrationDevCompletion::schema($db,$t,$map[$t]);
    $stage='MATERIALIZE';
    do{
        if($out['pages_processed']>=$out['pages_total'])break;
        $tick=microtime(true);$i=$indices[$out['pages_processed']];$ref=$refs[$i];
        $C::check($ref['file']===sprintf('page-%07d.json',$i),'FINAL_PATH');
        $page=MigrationPreparation::read($dir.'/'.$ref['file'],16777216,$ref['sha256']);
        $tmp=MigrationDevReviewSummary::init($report,1);MigrationDevReviewSummary::page($tmp,$page,$ref,$map);
        if($page['direction']==='dev')$out['dev_only_excluded']+=$ref['n'];
        else{
            $name=sprintf('calculation-%07d.json',$i);$cr=$calcRefs[$name]??null;
            $C::check(is_array($cr)&&$cr['table']===$ref['table']&&$cr['rows']===$ref['n'],'FINAL_CALCULATION_REF');
            $body=MigrationPreparation::read($dir.'/focused-candidates-v2/'.$name,16777216,$cr['sha256']);
            $C::check($body['format']===MigrationDevReviewSummary::FORMAT&&$body['manifest']===$report['manifest']
                &&$body['table']===$ref['table']&&$body['approved']===false&&$body['go']==='NO_GO','FINAL_CALCULATION_REF');
            $items=$C::page($db,$map,$page,$ref,$body['entries']);$C::check(count($items)===$ref['n'],'FINAL_COUNT');
            $file=sprintf('batch-%07d.json',$i);$full=$batchDir.'/'.$file;
            MigrationLiveAnalysis::atomic($full,['format'=>$C::FORMAT,'binding'=>$binding,'source_manifest'=>$report['manifest'],
                'table'=>$ref['table'],'dev_target'=>$map[$ref['table']]['dest'],'source_page'=>$ref,'calculation_page'=>$cr,
                'rows'=>$items,'approved'=>false,'go'=>'NO_GO']);
            $batch=['file'=>$file,'sha256'=>hash_file('sha256',$full),'table'=>$ref['table'],'rows'=>count($items)];
            if($ref['table']==='inscripcions')$batch['document_job']=$C::documentJob($items,$batch,$evidence,$batchDir,$i);
            $out['pages'][]=$batch;
            $C::tally($out,$ref['table'],$items);
        }
        $out['pages_processed']++;$out['stage']=$stage;$out['elapsed_seconds']+=microtime(true)-$tick;$out['updated']=gmdate('c');
        MigrationLiveAnalysis::atomic($path,$out);
    }while(microtime(true)-$started<min(15,$c['budget_seconds']));
    if($out['pages_processed']===$out['pages_total']){
        $stage='SEAL';$excluded=0;
        foreach(MigrationDevReviewSummary::SCOPE as $t){
            $v=$report['tables'][$t];$excluded+=$v['dev_only'];
            foreach(['MATCH'=>'match','ABSENT'=>'absent','DIFFERENT'=>'different'] as $s=>$k)
                $C::check(($out['rows'][$t][$s]??0)===$v[$k],'FINAL_COUNT');
            $n=MigrationDevCompletion::read($db['gestio'],'SELECT COUNT(*) n FROM '.MigrationLiveAnalysis::id($t))[0]['n'];
            $C::check((int)$n===$v['source'],'FINAL_SOURCE_COUNT_DRIFT');
        }
        $C::check($out['dev_only_excluded']===$excluded&&count($out['pages'])===count($calcRefs),'FINAL_COUNT');
        // Validate every exact file before sealing; no stale or missing output.
        foreach($out['pages'] as $p){$f=$batchDir.'/'.$p['file'];$C::check(!is_link($f)&&is_file($f)&&hash_equals($p['sha256'],hash_file('sha256',$f)),'FINAL_BATCH_HASH');}
        $out['document_plan']=$C::sealDocumentPlan($out['pages'],$batchDir);
        $C::check(($out['document_plan']['rows']??0)===($out['document']['DEV_FILL_EMPTY']??0),'FINAL_DOCUMENT_COUNT');
        $out['batch_manifest']=MigrationDevCompletion::hash([$binding,$out['pages']]);$out['status']='FINISHED';$out['stage']='COMPLETE';
        MigrationLiveAnalysis::atomic($batchDir.'/manifest.json',['format'=>$C::FORMAT,'binding'=>$binding,'manifest'=>$out['batch_manifest'],
            'pages'=>$out['pages'],'approved'=>false,'source_frozen'=>false,'go'=>'NO_GO']);
    }
    $out['updated']=gmdate('c');MigrationLiveAnalysis::atomic($path,$out);
    echo 'DEV_FINAL_'.$out['status']."\n";
}catch(Throwable $e){
    $error=MigrationDevCompletion::errorDetails($e);
    // Useful, sanitized category; never emit the raw exception or any values.
    if($e instanceof Error&&str_starts_with($e->getMessage(),'Call to undefined function '))$error['code']='FINAL_UNDEFINED_FUNCTION';
    if($active)try{
        $last=is_file($path)?MigrationPreparation::read($path):[];
        if(($last['format']??null)!==MigrationDevFinalBatches::FORMAT)$last=[];
        $last['format']=MigrationDevFinalBatches::FORMAT;$last['status']='ERROR';$last['stage']=$stage;$last['error']=$error;
        $last['updated']=gmdate('c');$last['approved_jobs']=0;$last['go']='NO_GO';MigrationLiveAnalysis::atomic($path,$last);
    }catch(Throwable){}
    error_log('MIGRATION_DEV_FINAL '.$stage.' '.$error['code']);echo 'DEV_FINAL_ERROR '.$error['code']."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
