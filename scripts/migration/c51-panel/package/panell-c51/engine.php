<?php
declare(strict_types=1);
/* CLI-only invocation adapter. Migration decisions remain in the canonical tools. */
function c51PanelRun(string $id): int
{
    if (PHP_SAPI !== 'cli') { http_response_code(403); return 2; }
    if (function_exists('set_time_limit')) @set_time_limit(0);
    umask(0077);
    $root = __DIR__;
    if (preg_match('~/(?:public|public_html|www|httpdocs)(?:/|$)~',$root)) { return 2; }
    $results = $root . '/resultats';
    if (!is_dir($results) && !mkdir($results, 0700)) { return 2; }
    $run = gmdate('Ymd-His') . '-' . getmypid();
    $reportPath = $results . '/RESULTAT-' . $id . '-' . $run . '.json';
    $report = ['adapter'=>'C51_PANEL_ADAPTER_V1', 'step'=>$id, 'run'=>$run,
        'status'=>'STARTED', 'started_at_utc'=>gmdate('c'),
        'migration_completed'=>false, 'ready_for_cutover'=>false];
    $save = static function () use (&$report, $reportPath): void {
        $tmp = $reportPath . '.partial';
        $bytes = json_encode($report, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes) || !rename($tmp,$reportPath)) {
            throw new RuntimeException('RESULT_FILE_WRITE_FAILED');
        }
    };
    $lock = null;
    $process = null;
    $save();
    register_shutdown_function(static function () use (&$report, $save): void {
        if ($report['status'] === 'STARTED' || $report['status'] === 'RUNNING') {
            $report['status']='INCOMPLETE_REVIEW_REQUIRED';
            $report['finished_at_utc']=gmdate('c');
            $save();
        }
    });
    try {
        $lock = fopen($results.'/execution.lock','c');
        if (!$lock || !flock($lock, LOCK_EX|LOCK_NB)) { throw new RuntimeException('ANOTHER_STEP_IS_RUNNING'); }
        $activePath=$results.'/active-run.json';
        if (file_exists($activePath)) { throw new RuntimeException('INCOMPLETE_RUN_REQUIRES_REVIEW'); }
        $manifestPath=$root.'/steps.json';
        if (!is_file($manifestPath) || hash_file('sha256',$manifestPath)!==C51_PANEL_STEPS_SHA256) {
            throw new RuntimeException('STEP_MANIFEST_CHANGED');
        }
        $manifest=json_decode(file_get_contents($manifestPath),true,512,JSON_THROW_ON_ERROR);
        $step=$manifest['steps'][$id]??null;
        if (!is_array($step)) { throw new RuntimeException('UNKNOWN_STEP'); }
        if (!is_file($root.'/config-private.php')) { throw new RuntimeException('COPY_AND_COMPLETE_CONFIG_PRIVATE_PHP'); }
        $config=require $root.'/config-private.php';
        if (!is_array($config)) { throw new RuntimeException('CONFIG_OBJECT_REQUIRED'); }
        if (($config['private_directory_confirmed']??false)!==true) {
            throw new RuntimeException('CONFIRM_DIRECTORY_OUTSIDE_DOCUMENT_ROOT');
        }
        foreach ($manifest['vendor_files'] as $name=>$digest) {
            $file=$root.'/vendor/'.$name;
            if (!is_file($file) || is_link($file) || hash_file('sha256',$file)!==$digest) {
                throw new RuntimeException('VENDORED_DEPENDENCY_CHANGED');
            }
        }
        foreach ($manifest['adapter_files'] as $name=>$digest) {
            $file=$root.'/'.$name;
            if (!is_file($file) || is_link($file) || hash_file('sha256',$file)!==$digest) {
                throw new RuntimeException('ADAPTER_IMPLEMENTATION_CHANGED');
            }
        }
        $material=realpath((string)($config['material_root']??''));
        if (!$material || !is_dir($material) || str_contains($material,'/public/') || str_ends_with($material,'/public')) {
            throw new RuntimeException('PRIVATE_MATERIAL_ROOT_REQUIRED');
        }
        if ($step['database'] && ($config['allow_database_steps']??false)!==true) {
            throw new RuntimeException('DATABASE_STEPS_NOT_ENABLED');
        }
        if ($step['writes'] && ($config['allow_write_steps']??false)!==true) {
            throw new RuntimeException('WRITE_STEPS_NOT_ENABLED_AFTER_PREFLIGHT');
        }
        $latestPath=$results.'/last-completed.json';
        $latest=is_file($latestPath)?json_decode(file_get_contents($latestPath),true,512,JSON_THROW_ON_ERROR):null;
        if (is_array($latest) && $latest['material_root']!==$material) { throw new RuntimeException('MATERIAL_ROOT_CHANGED'); }
        if (is_array($latest) && ($latest['work_root']??null)!==(($config['environment']['C51_WORK']??'')?:($material.'/work-panell-c51'))) { throw new RuntimeException('WORK_ROOT_CHANGED'); }
        if (is_array($latest) && $latest['step']===$id) {
            $report['status']='STEP_PREVIOUSLY_RECORDED_NO_TARGET_RECHECK'; $report['finished_at_utc']=gmdate('c'); $save(); return 0;
        }
        if (($latest['step']??null)!==$step['previous']) { throw new RuntimeException('PREVIOUS_STEP_NOT_COMPLETED'); }
        $stateIn='';
        if (is_array($latest)) {
            $stateIn=$results.'/'.$latest['state_name'];
            if (!is_file($stateIn) || is_link($stateIn) || hash_file('sha256',$stateIn)!==$latest['state_sha256']) {
                throw new RuntimeException('PREVIOUS_STEP_CONTEXT_CHANGED');
            }
        }
        $script=$root.'/'.$step['file'];
        if (!is_file($script) || is_link($script) || hash_file('sha256',$script)!==$step['sha256']) {
            throw new RuntimeException('STEP_CONTENT_CHANGED');
        }
        $env=getenv();
        foreach (['BASH_ENV','ENV','SHELLOPTS','PYTHONSTARTUP','PYTHONPATH'] as $key) { unset($env[$key]); }
        foreach (($config['environment']??[]) as $key=>$value) {
            if (!preg_match('/^(?:C51_(?!PANEL_)|SIF_|WEB_BRIDGE_|PRISMA_MIGRATION_)[A-Z0-9_]+$/D',(string)$key)
                || !is_string($value) || str_contains($value,"\0")) { throw new RuntimeException('INVALID_ENVIRONMENT_SETTING'); }
            if (in_array($key,['C51_CODE','C51_TOOLS','C51_KIT_ROOT','C51_PREPARED','C51_SOURCE_DIR','C51_PROFILE_SHA256',
                'C51_REPORT_SHA256','C51_APP_INPUT_INDEX','C51_APP_INPUT_INDEX_SHA256','C51_BATCHES',
                'C51_RBAC_SNAPSHOT','C51_RBAC_ROLLBACK_SHA256','C51_RBAC_COMMIT_SHA256'],true)) {
                throw new RuntimeException('DERIVED_SOURCE_BINDING_CANNOT_BE_OVERRIDDEN');
            }
            if ($value!=='') { $env[$key]=$value; }
        }
        $env['C51_DELIVERY']=$material;
        $env['PYTHONPATH']=$root.'/vendor';
        $env['PYTHONDONTWRITEBYTECODE']='1';
        $env['PYTHONPYCACHEPREFIX']=$results.'/unused-python-cache';
        $env['C51_PANEL_PHP_BINARY']=PHP_BINARY;
        $env['C51_PANEL_PYTHON_BINARY']=(string)($config['python_binary']??'python3');
        $env['C51_PANEL_STATE_IN']=$stateIn;
        $env['C51_PANEL_STATE_OUT']=$results.'/context-'.$id.'-'.$run.'.bash';
        $env['C51_PANEL_ADAPTER_ROOT']=$root;
        $env['C51_PANEL_BATCH_SECONDS']=(string)min(45,max(1,(int)($config['batch_seconds']??20)));
        $env['C51_WORK']=$env['C51_WORK']??($material.'/work-panell-c51');
        $env['C51_PANEL_PROCESS_RECORD']=$results.'/PROCESS-'.$id.'-'.$run.'.json';
        if (in_array($id,['04C','30','30A'],true)) $env['SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED']='1';
        if ($id==='30A') {
            $env['SIF_WEB_FACT_RELS_WORKER_ENABLED']='1';
            $env['SIF_WEB_FACT_RELS_OUTBOX_ENABLED']='1';
        }
        $bash=(string)($config['bash_binary']??'/bin/bash');
        if (!is_file($bash) || !is_executable($bash)) { throw new RuntimeException('SERVER_BASH_PROCESS_UNAVAILABLE'); }
        foreach (['proc_open','proc_get_status','proc_close'] as $f) {
            if (!function_exists($f)) { throw new RuntimeException('PROCESS_FUNCTIONS_UNAVAILABLE'); }
        }
        $stdout=$results.'/SORTIDA-'.$id.'-'.$run.'.log';
        $stderr=$results.'/ERRORS-'.$id.'-'.$run.'.log';
        $report['status']='RUNNING';
        $report['stdout_file']=basename($stdout); $report['stderr_file']=basename($stderr);
        $report['step_sha256']=$step['sha256'];
        $report['notice']='Step receipt only, not the MigrationRunner ledger or global migration acceptance.';
        $save();
        $active=fopen($activePath,'x');
        if (!$active) { throw new RuntimeException('ACTIVE_RUN_RECORD_REQUIRED'); }
        fwrite($active,json_encode(['step'=>$id,'run'=>$run,'report'=>basename($reportPath),
            'process_record'=>basename($env['C51_PANEL_PROCESS_RECORD'])],JSON_THROW_ON_ERROR));
        fclose($active);
        $pipes=[];
        $python=(string)($config['python_binary']??'python3');
        $process=proc_open([$python,'-B',$root.'/support/start-step.py','start',$bash,$script],[
            0=>['pipe','r'],1=>['file',$stdout,'x'],2=>['file',$stderr,'x']],$pipes,$material,$env);
        if (!is_resource($process)) { unlink($activePath); throw new RuntimeException('STEP_PROCESS_COULD_NOT_START'); }
        fclose($pipes[0]);
        $exit=proc_close($process); $process=null;
        if (!is_file($env['C51_PANEL_PROCESS_RECORD'])) {
            throw new RuntimeException('PROCESS_GROUP_RECORD_MISSING');
        }
        $check=proc_open([$python,'-B',$root.'/support/start-step.py','status',$env['C51_PANEL_PROCESS_RECORD']],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$checkPipes,$material,$env);
        if (!is_resource($check)) throw new RuntimeException('PROCESS_GROUP_CHECK_FAILED');
        foreach ($checkPipes as $pipe) fclose($pipe);
        if (proc_close($check)!==3) throw new RuntimeException('DESCENDANT_PROCESS_REVIEW_REQUIRED');
        unlink($activePath);
        $report['exit_code']=$exit; $report['finished_at_utc']=gmdate('c');
        $report['stdout_sha256']=hash_file('sha256',$stdout);
        $report['stderr_sha256']=hash_file('sha256',$stderr);
        if ($exit===75 && ($step['batch_resume']??false)===true) {
            $report['status']='PAUSED_REPEAT_SAME_PHP'; $save(); return 0;
        }
        if ($exit!==0 || !is_file($env['C51_PANEL_STATE_OUT'])) {
            $report['status']='STOPPED_REVIEW_REQUIRED'; $save(); return 2;
        }
        $stateOut=$env['C51_PANEL_STATE_OUT'];
        $report['context_file']=basename($stateOut);
        $report['context_sha256']=hash_file('sha256',$stateOut);
        $record=['step'=>$id,'material_root'=>$material,'work_root'=>$env['C51_WORK'],'run'=>$run,
            'state_name'=>basename($stateOut),'state_sha256'=>hash_file('sha256',$stateOut)];
        $bytes=json_encode($record,JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($latestPath.'.partial',$bytes,LOCK_EX)!==strlen($bytes)
            || !rename($latestPath.'.partial',$latestPath)) { throw new RuntimeException('STEP_CONTEXT_COMMIT_FAILED'); }
        $report['status']=$step['final_review']?'STEP_FINISHED_GLOBAL_REVIEW_REQUIRED':'STEP_FINISHED';
        $save(); return 0;
    } catch (Throwable $e) {
        $report['status']='BLOCKED';
        $report['reason']=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e);
        $report['finished_at_utc']=gmdate('c'); $save(); return 2;
    } finally {
        if (is_resource($process)) { proc_close($process); }
        if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
    }
}
