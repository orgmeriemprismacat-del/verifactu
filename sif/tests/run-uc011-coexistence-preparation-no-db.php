<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermit;
use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermitPreparation;

if (PHP_SAPI !== 'cli') exit(2);

$root = sys_get_temp_dir() . '/uc011_coexistence_prepare_' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) exit(2);
$passed = 0; $failed = []; $case = 0;

function prepareJson(array $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
}

function prepareWrite(string $path, string $bytes): void
{
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    file_put_contents($path, $bytes); chmod($path, 0600);
}

function prepareFixture(string $root): array
{
    mkdir($root, 0700); mkdir($root . '/ordinary', 0700); mkdir($root . '/ordinary/payload-inputs', 0700); mkdir($root . '/rectification', 0700);
    $items = []; $payloads = []; $wrappers = []; $files = [];
    for ($i = 1; $i <= 65; $i++) {
        $isR = $i === 65; $id = 10000 + $i; $series = $isR ? 'R' : 'A'; $seq = $isR ? 1 : $i;
        $amount = $isR ? '-10.00' : '10.00'; $num = $series . '2026/' . $seq;
        $row = ['id'=>$id,'factura_relacionada'=>$id,'tipus'=>$series,'any'=>2026,'ordre'=>$seq,'num'=>$num,
            'data'=>'2026-10-12 10:00:00','data_pagament'=>'2026-10-11 10:00:00','num_comanda'=>null,'generada'=>null,
            'rao'=>'Synthetic recipient','cif'=>'B00000000','adreca'=>'Synthetic street','cp'=>'00000','poblacio'=>'Synthetic city',
            'concepte1'=>'Synthetic concept','concepte2'=>'Synthetic complete detail','import'=>$amount,'entitat'=>'Asso',
            'forma_pagament'=>null,'curs'=>null,'hores'=>0,'observacions'=>null,'E_FACT'=>0];
        $source = ['legacy_id'=>$id,'invoice'=>$row,'links'=>[]];
        $input = ['legacy_id'=>$id,'num_visible'=>$num,'series'=>$series,'year'=>2026,'num_seq'=>$seq,
            'idempotency_key'=>'HISTORIC|LEGACY:ASSO:'.$id,'type'=>$isR?'R1':'F1','actor_type'=>'PROCESS',
            'issue_date'=>$row['data'],'payment_date'=>$row['data_pagament'],'E_FACT'=>0,'emesa_abans_cobrament'=>0,'payment_status'=>'UNKNOWN',
            'issuer'=>['nif'=>'G17881988','name'=>'Synthetic association issuer'],
            'billing'=>['name'=>$row['rao'],'nif'=>$row['cif'],'address'=>$row['adreca'],'cp'=>$row['cp'],'city'=>$row['poblacio']],
            'totals'=>['import_base'=>$amount,'taxable_base'=>$amount,'total'=>$amount,'iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00'],
            'lines'=>[['concept'=>$row['concepte1'],'detail'=>$row['concepte2'],'quantity'=>'1.00','unit_price'=>$amount,
                'import_base'=>$amount,'taxable_base'=>$amount,'total'=>$amount,'iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00',
                'source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>$id]],
            'relations'=>[['source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>$id,'relation_type'=>'HISTORIC_LINK','factura_relacionada'=>$id,'visible_alumne'=>0]]];
        if ($isR) {
            $input['rectification'] = ['original_archive_decision'=>null,'original_legacy_id'=>9999,
                'original_uuid_factura'=>'11111111-1111-1111-1111-111111111111','original_num_visible'=>'A2026/999',
                'mode'=>'DIFERENCIES','reason'=>'FULL_CANCELLATION_WITH_REFUND','review_reference_sha256'=>str_repeat('d',64)];
        }
        $items[$i] = $source; $payloads[$i] = $input;
        if (!$isR) $wrappers[] = ['source'=>$source,'source_authority_profile'=>'ORIGINAL_GESTIO_INVOICE_ARCHIVE_V1',
            'candidate_input'=>$input,'candidate_input_file'=>sprintf('payload-inputs/case-%05d.json',$i)];
    }
    $fixture = ['root'=>$root,'items'=>$items,'payloads'=>$payloads,'wrappers'=>$wrappers,'extraR'=>[]];
    prepareRefreshOrdinary($fixture);
    $r = $items[65]['invoice'];
    $fact = ['source_inputs_sha256'=>['legacy_gestio'=>str_repeat('a',64)],'policy_sha256'=>'07f0bf527ab3e0f6b72596d92f959545471caf4f9fae1cc26485320395ff3d15',
        'source_invoice'=>$r,'checks'=>['synthetic_source_fact'=>true],
        'original_invoice'=>['id'=>9999,'num'=>'A2026/999'],
        'original_SIF_identity'=>['sif_uuid_factura'=>'11111111-1111-1111-1111-111111111111']];
    prepareWrite($root.'/rectification/actual-case-review_PRIVATE.json',prepareJson($fact));
    prepareWrite($root.'/rectification/payload-input.json',prepareJson($payloads[65]));
    prepareWrite($root.'/rectification/qualification-receipt.json',prepareJson([
        'status'=>'PASS_EXISTING_OWNER_PURE_R_EVIDENCE_NORMALIZER_AND_BUILDER','cases'=>1,'source_checks_true'=>1,'native_preservation_checks_true'=>1,
        'type'=>'R1','mode'=>'DIFERENCIES','actor'=>'PROCESS','database_connections'=>0,'invoices_imported'=>0,'ready_for_import'=>false]));
    prepareRefreshR($fixture);
    return $fixture;
}

function prepareRefreshOrdinary(array &$fixture): void
{
    $root=$fixture['root']; $files=[]; $wrappers=$fixture['wrappers'];
    foreach ($wrappers as $wrapper) {
        $name=$wrapper['candidate_input_file'];$raw=prepareJson($wrapper['candidate_input']);prepareWrite($root.'/ordinary/'.$name,$raw);
        $files[]=['file'=>$name,'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw),'kind'=>'SOURCE_DERIVED_CANONICAL_BUILDER_INPUT_FILE','records'=>1];
    }
    foreach ([['source-archive-candidates.jsonl',$wrappers,'SOURCE_DERIVED_CANONICAL_BUILDER_INPUT'],
              ['source-archive-review.jsonl',[['source'=>$fixture['items'][65]]],'ORIGINAL_REVIEW_ONLY_NO_DEFAULT_RECTIFICATION']] as [$name,$rows,$kind]) {
        $raw=implode('',array_map(static fn($r)=>json_encode($r,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",$rows));
        prepareWrite($root.'/ordinary/'.$name,$raw);$files[]=['file'=>$name,'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw),'kind'=>$kind,'records'=>count($rows)];
    }
    $report=['format'=>'PRISMA_UC011_SOURCE_ARCHIVE_CANDIDATES_V1','ordinary_candidate_rows'=>64,'application_allowed'=>false,'ready_for_import'=>false,
        'source_authority_profile'=>'ORIGINAL_GESTIO_INVOICE_ARCHIVE_V1',
        'source_authority_decision'=>'00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md',
        'source_sha256'=>str_repeat('a',64),'material_manifest_sha256'=>str_repeat('b',64),
        'missing_case_index_sha256'=>str_repeat('c',64),'administrative_report_sha256'=>str_repeat('d',64),'files'=>$files];
    prepareWrite($root.'/ordinary/report.json',prepareJson($report));
}

function prepareRefreshR(array &$fixture): void
{
    $root=$fixture['root'];$files=[];
    foreach (['actual-case-review_PRIVATE.json','payload-input.json','qualification-receipt.json',...$fixture['extraR']] as $name) {
        $raw=file_get_contents($root.'/rectification/'.$name);$files[]=['file'=>$name,'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
    }
    $manifest=['format'=>'PRISMA_C41_PRIVATE_KNOWN_R_REVIEW_AND_PURE_QUALIFICATION_V1','revision'=>'r2',
        'status'=>'PREPARED_AND_PURE_QUALIFIED_NOT_IMPORTED','reviewed_known_cases'=>1,'application_allowed'=>false,
        'ready_for_import'=>false,'database_connections'=>0,'invoices_imported'=>0,'source_checks_passed'=>1,
        'native_preservation_checks_passed'=>1,'policy_sha256'=>'07f0bf527ab3e0f6b72596d92f959545471caf4f9fae1cc26485320395ff3d15','files'=>$files];
    prepareWrite($root.'/rectification/manifest.json',prepareJson($manifest));
}

function prepareArguments(array $f, string $output='out'): array
{
    return ['--prepare-coexistence-plan','--ordinary-report-file='.$f['root'].'/ordinary/report.json',
        '--ordinary-report-sha256='.hash_file('sha256',$f['root'].'/ordinary/report.json'),
        '--rectification-manifest-file='.$f['root'].'/rectification/manifest.json',
        '--rectification-manifest-sha256='.hash_file('sha256',$f['root'].'/rectification/manifest.json'),
        '--output-dir='.$f['root'].'/'.$output];
}

function prepareBoundArguments(array $f, string $expires='2099-01-01T00:00:00Z'): array
{
    $profile=['format'=>'PRISMA_UC011_COEXISTENCE_TARGET_PROFILE_V1','server_uuid'=>'22222222-2222-2222-2222-222222222222',
        'target_schema'=>'migration_lab_synthetic_coexistence','checkpoints'=>[['series'=>'A','year'=>2026,'last_num'=>0],['series'=>'R','year'=>2026,'last_num'=>null]],
        'fiscal_sequence_sha256'=>str_repeat('1',64),'fiscal_chain_sha256'=>str_repeat('2',64)];
    prepareWrite($f['root'].'/target.json',prepareJson($profile));
    return [...prepareArguments($f),'--target-profile-file='.$f['root'].'/target.json',
        '--target-profile-sha256='.hash_file('sha256',$f['root'].'/target.json'),'--expires-at='.$expires];
}

function prepareReject(callable $run): void
{
    try { $run(); } catch (Throwable $error) { return; }
    throw new RuntimeException('UNEXPECTEDLY_ACCEPTED');
}

function preparePrune(string $path): void
{
    if (is_link($path) || is_file($path)) {unlink($path);return;}
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $name) if ($name!=='.' && $name!=='..') preparePrune($path.'/'.$name);
    rmdir($path);
}

$test = static function(string $name, callable $run) use (&$passed,&$failed,&$case,$root): void {
    try { $f=prepareFixture($root.'/case-'.++$case);$run($f);$passed++;echo "PASS {$name}\n"; }
    catch (Throwable $e) { $failed[]=$name;echo "FAIL {$name} ".get_class($e).': '.$e->getMessage()."\n"; }
};

try {
    $test('unbound65_exact_raw_inputs_private_and_not_admitted',static function(array $f):void {
        $r=(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f));
        if($r['invoices']!==65||$r['ordinary']!==64||$r['rectifying']!==1||$r['bound']||$r['ready_for_import']||$r['hold_activated']||$r['database_connections']!==0)throw new RuntimeException('BAD_SCOPE');
        $out=$f['root'].'/out';$p=json_decode(file_get_contents($out.'/source-package.json'),true,64,JSON_THROW_ON_ERROR);
        if(count($p['source_inputs'])!==65||hash_file('sha256',$out.'/source-package.json')!==$r['source_package_sha256'])throw new RuntimeException('BAD_PACKAGE');
        for($i=1;$i<=64;$i++)if(file_get_contents($out.'/source-inputs/'.sprintf('case-%05d.json',$i))!==file_get_contents($f['root'].'/ordinary/payload-inputs/'.sprintf('case-%05d.json',$i)))throw new RuntimeException('RAW_CHANGED');
        if(file_get_contents($out.'/source-inputs/rectification.json')!==file_get_contents($f['root'].'/rectification/payload-input.json'))throw new RuntimeException('R_RAW_CHANGED');
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($out,FilesystemIterator::SKIP_DOTS));
        foreach($it as $file)if(($file->getPerms()&0777)!==0600||$file->isLink())throw new RuntimeException('PRIVATE_MODE');
        $bytes=file_get_contents($out.'/permit-template.json');prepareReject(static fn()=>HistoricalInvoiceCoexistencePermit::fromJson($bytes,hash('sha256',$bytes)));
        if(str_contains(json_encode($r,JSON_THROW_ON_ERROR),'Synthetic recipient')||str_contains(json_encode($r,JSON_THROW_ON_ERROR),$f['root']))throw new RuntimeException('STDOUT_PII');
    });
    $test('bound_profile_is_format_only_not_hold_or_import',static function(array $f):void {
        $r=(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareBoundArguments($f));
        if(!$r['bound']||$r['status']!=='PREPARED_BOUND_NOT_ADMITTED'||$r['application_allowed']||$r['hold_activated'])throw new RuntimeException('FALSE_ADMISSION');
        $bytes=file_get_contents($f['root'].'/out/permit.json');HistoricalInvoiceCoexistencePermit::fromJson($bytes,$r['permit_sha256']);
    });
    $test('input_bytes_are_not_mutated',static function(array $f):void {
        $before=hash_file('sha256',$f['root'].'/ordinary/report.json');(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f));
        if($before!==hash_file('sha256',$f['root'].'/ordinary/report.json'))throw new RuntimeException('SOURCE_MUTATED');
    });
    $test('existing_output_never_overwritten',static function(array $f):void {
        mkdir($f['root'].'/out',0700);prepareWrite($f['root'].'/out/sentinel','keep');
        prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));
        if(file_get_contents($f['root'].'/out/sentinel')!=='keep')throw new RuntimeException('OVERWRITTEN');
    });
    $test('wrong_external_report_digest_rejected',static function(array $f):void {$a=prepareArguments($f);$a[2]='--ordinary-report-sha256='.str_repeat('0',64);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli($a));});
    $test('edited_flat_file_rejected_before_output',static function(array $f):void {file_put_contents($f['root'].'/ordinary/payload-inputs/case-00001.json',' ' ,FILE_APPEND);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));if(is_dir($f['root'].'/out'))throw new RuntimeException('OUTPUT_CREATED');});
    $test('duplicate_mode_rejected',static function(array $f):void {prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli([...prepareArguments($f),'--prepare-coexistence-plan']));});
    $test('unknown_apply_option_rejected',static function(array $f):void {prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli([...prepareArguments($f),'--apply']));});
    $test('partial_target_binding_rejected',static function(array $f):void {prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli([...prepareArguments($f),'--expires-at=2099-01-01T00:00:00Z']));});
    $test('expired_target_binding_rejected',static function(array $f):void {prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareBoundArguments($f,'2000-01-01T00:00:00Z')));});
    $test('source_symlink_rejected',static function(array $f):void {$p=$f['root'].'/ordinary/payload-inputs/case-00001.json';rename($p,$p.'.original');symlink($p.'.original',$p);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('source_hardlink_rejected',static function(array $f):void {link($f['root'].'/ordinary/payload-inputs/case-00001.json',$f['root'].'/linked');prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('group_readable_source_rejected',static function(array $f):void {chmod($f['root'].'/ordinary/payload-inputs/case-00001.json',0644);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('output_symlink_parent_rejected',static function(array $f):void {mkdir($f['root'].'/safe',0700);symlink($f['root'].'/safe',$f['root'].'/alias');$a=prepareArguments($f);$a[5]='--output-dir='.$f['root'].'/alias/new';prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli($a));});
    $test('checkout_source_rejected',static function(array $f):void {$a=prepareArguments($f);$a[1]='--ordinary-report-file='.__FILE__;$a[2]='--ordinary-report-sha256='.hash_file('sha256',__FILE__);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli($a));});
    $test('traversal_descriptor_rejected',static function(array $f):void {$p=$f['root'].'/ordinary/report.json';$r=json_decode(file_get_contents($p),true);$r['files'][0]['file']='../outside.json';prepareWrite($p,prepareJson($r));prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('duplicate_identity_even_rebound_report_rejected',static function(array $f):void {$f['wrappers'][1]['source']=$f['wrappers'][0]['source'];$f['wrappers'][1]['candidate_input']=$f['wrappers'][0]['candidate_input'];prepareRefreshOrdinary($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('edited_source_alias_even_rebound_rejected',static function(array $f):void {$f['wrappers'][0]['candidate_input']['relations'][0]['source_id']=99999;prepareRefreshOrdinary($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('issuer_fact_not_in_source65_rejected',static function(array $f):void {$f['wrappers'][0]['source']['invoice']['entitat']='';prepareRefreshOrdinary($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('no_blanket_R_addition',static function(array $f):void {$p=$f['root'].'/rectification/manifest.json';$r=json_decode(file_get_contents($p),true);$r['reviewed_known_cases']=8;prepareWrite($p,prepareJson($r));prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('R_without_prepared_evidence_rejected',static function(array $f):void {$p=$f['root'].'/rectification/payload-input.json';$r=json_decode(file_get_contents($p),true);unset($r['rectification']);prepareWrite($p,prepareJson($r));prepareRefreshR($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('R_source_snapshot_mismatch_rejected',static function(array $f):void {$p=$f['root'].'/rectification/actual-case-review_PRIVATE.json';$r=json_decode(file_get_contents($p),true);$r['source_inputs_sha256']['legacy_gestio']=str_repeat('f',64);prepareWrite($p,prepareJson($r));prepareRefreshR($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('R_parent_change_rejected',static function(array $f):void {$p=$f['root'].'/rectification/payload-input.json';$r=json_decode(file_get_contents($p),true);$r['rectification']['original_legacy_id']=9998;prepareWrite($p,prepareJson($r));prepareRefreshR($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('wrong_knownR_revision_type_rejected',static function(array $f):void {$p=$f['root'].'/rectification/manifest.json';$r=json_decode(file_get_contents($p),true);$r['revision']=2;prepareWrite($p,prepareJson($r));prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('incoherent_R_qualification_counts_rejected',static function(array $f):void {$p=$f['root'].'/rectification/qualification-receipt.json';$r=json_decode(file_get_contents($p),true);$r['native_preservation_checks_true']=2;prepareWrite($p,prepareJson($r));prepareRefreshR($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('source_enrollment_links_not_invented_for_permit',static function(array $f):void {$f['wrappers'][0]['source']['links']=[['source_type'=>'INSCRIPCIO','source_id'=>123]];prepareRefreshOrdinary($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('unrecognized_positional_argument_rejected',static function(array $f):void {prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(['unexpected',...prepareArguments($f)]));});
    $test('conflicting_optional_legacy_alias_rejected',static function(array $f):void {$f['wrappers'][0]['candidate_input']['source_id']=99999;prepareRefreshOrdinary($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('R_nonidentity_source_field_mismatch_rejected',static function(array $f):void {$p=$f['root'].'/rectification/actual-case-review_PRIVATE.json';$r=json_decode(file_get_contents($p),true);$r['source_invoice']['observacions']='Different synthetic note';prepareWrite($p,prepareJson($r));prepareRefreshR($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('arbitrary_equal_R_policy_hashes_rejected',static function(array $f):void {$p=$f['root'].'/rectification/actual-case-review_PRIVATE.json';$r=json_decode(file_get_contents($p),true);$r['policy_sha256']=str_repeat('f',64);prepareWrite($p,prepareJson($r));prepareRefreshR($f);$p=$f['root'].'/rectification/manifest.json';$r=json_decode(file_get_contents($p),true);$r['policy_sha256']=str_repeat('f',64);prepareWrite($p,prepareJson($r));prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('billing_cannot_diverge_from_raw_source',static function(array $f):void {$f['wrappers'][0]['candidate_input']['billing']['name']='Different synthetic name';prepareRefreshOrdinary($f);prepareReject(static fn()=>(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f)));});
    $test('fresh_preparation_replay_is_byte_identical',static function(array $f):void {
        $a=(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f,'out-first'));
        $b=(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f,'out-second'));
        if($a!==$b)throw new RuntimeException('NONDETERMINISTIC_SUMMARY');
        foreach(['source-package.json','permit-template.json','manifest.json'] as $name)if(file_get_contents($f['root'].'/out-first/'.$name)!==file_get_contents($f['root'].'/out-second/'.$name))throw new RuntimeException('NONDETERMINISTIC_BYTES');
    });
    $test('late_source_mutation_during_publication_rejected',static function(array $f):void {
        prepareWrite($f['root'].'/rectification/padding.txt',str_repeat('x',7*1024*1024));$f['extraR'][]='padding.txt';prepareRefreshR($f);
        if(function_exists('pcntl_fork')){
        $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('FORK_FAILED');
        if($pid===0){$limit=microtime(true)+10;while(!is_dir($f['root'].'/out')&&microtime(true)<$limit)usleep(1000);if(!is_dir($f['root'].'/out'))exit(3);file_put_contents($f['root'].'/rectification/actual-case-review_PRIVATE.json'," ",FILE_APPEND);exit(0);}
        $rejected=false;try{(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f));}catch(Throwable){$rejected=true;}finally{pcntl_waitpid($pid,$status);}
        if(!$rejected||!pcntl_wifexited($status)||pcntl_wexitstatus($status)!==0||is_file($f['root'].'/out/manifest.json'))throw new RuntimeException('LATE_MUTATION_WAS_ADMITTED');
        }else{
            // A separate native PHP process performs the same real mutation at
            // the same publication-directory barrier when PCNTL is unavailable.
            $child=<<<'PHP'
$caseRoot=$argv[1]??'';
$pattern='~^'.preg_quote(sys_get_temp_dir(), '~').'/uc011_coexistence_prepare_[a-f0-9]{16}/case-[1-9][0-9]*$~D';
if($argc!==2||preg_match($pattern,$caseRoot)!==1||realpath($caseRoot)!==$caseRoot)exit(2);
$source=$caseRoot.'/rectification/actual-case-review_PRIVATE.json';
if(!is_file($source)||is_link($source)||is_dir($caseRoot.'/out'))exit(2);
fwrite(STDOUT,"READY\n");fflush(STDOUT);
$limit=microtime(true)+10;
while(!is_dir($caseRoot.'/out')&&microtime(true)<$limit)usleep(1000);
if(!is_dir($caseRoot.'/out'))exit(3);
if(file_put_contents($source," ",FILE_APPEND)!==1)exit(4);
fwrite(STDOUT,"MUTATED\n");exit(0);
PHP;
            $source=$f['root'].'/rectification/actual-case-review_PRIVATE.json';$before=hash_file('sha256',$source);
            $pipes=[];$process=proc_open([PHP_BINARY,'-r',$child,'--',$f['root']],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($process))throw new RuntimeException('LATE_MUTATOR_PROCESS_FAILED');
            $rejected=false;$reply='';$errors='';
            try{
                fclose($pipes[0]);
                $state=proc_get_status($process);
                if(($state['pid']??0)<1||$state['pid']===getmypid()||fgets($pipes[1])!=="READY\n")throw new RuntimeException('LATE_MUTATOR_NOT_READY');
                try{(new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli(prepareArguments($f));}catch(Throwable){$rejected=true;}
                $reply=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
            }finally{
                foreach($pipes as$pipe)if(is_resource($pipe))fclose($pipe);
                $exit=proc_close($process);
            }
            if(!$rejected||$exit!==0||$reply!=="MUTATED\n"||$errors!==''||hash_file('sha256',$source)===$before
                ||is_file($f['root'].'/out/manifest.json'))throw new RuntimeException('LATE_MUTATION_WAS_ADMITTED');
        }
    });
} finally { preparePrune($root); }

echo json_encode(['suite'=>'UC011_COEXISTENCE_PREPARATION_NO_DB','passed'=>$passed,'failed'=>count($failed),'failure_cases'=>$failed,
    'database_connections'=>0,'hold_activations'=>0,'invoices_imported'=>0,'production_data'=>false],JSON_THROW_ON_ERROR),"\n";
exit($passed===33&&$failed===[]?0:1);
