<?php
declare(strict_types=1);
function c51PanelBootstrap():int {
    if (PHP_SAPI!=='cli') { http_response_code(403);return 2; }
    umask(0077);$root=dirname(__DIR__);$dir=$root.'/resultats';
    if (!is_dir($dir) && !mkdir($dir,0700)) return 2;
    $report=['diagnostic'=>'C51_PANEL_BOOTSTRAP_V1','started_at_utc'=>gmdate('c'),
        'migration_executed'=>false,'ready_for_cutover'=>false];$exit=2;
    try {
        if (preg_match('~/(?:public|public_html|www|httpdocs)(?:/|$)~',$root)) throw new RuntimeException('PRIVATE_DIRECTORY_REQUIRED');
        if (hash_file('sha256',$root.'/steps.json')!==C51_PANEL_STEPS_SHA256) throw new RuntimeException('MANIFEST_CHANGED');
        $m=json_decode(file_get_contents($root.'/steps.json'),true,512,JSON_THROW_ON_ERROR);
        foreach (['adapter_files'=>'/','vendor_files'=>'/vendor/'] as $group=>$base) {
            foreach ($m[$group] as $name=>$sha) {
                $f=$root.$base.$name;
                if (!is_file($f)||is_link($f)||hash_file('sha256',$f)!==$sha) throw new RuntimeException('CODE_OR_VENDOR_CHANGED');
            }
        }
        $config=require $root.'/config-private.php';
        if (($config['private_directory_confirmed']??false)!==true) throw new RuntimeException('CONFIRM_PRIVATE_DIRECTORY');
        $env=getenv();
        foreach (['BASH_ENV','ENV','SHELLOPTS','PYTHONSTARTUP','PYTHONPATH'] as $key) unset($env[$key]);
        foreach (($config['environment']??[]) as $key=>$value) {
            if (!preg_match('/^(?:C51_(?!PANEL_)|SIF_|WEB_BRIDGE_|PRISMA_MIGRATION_)[A-Z0-9_]+$/D',(string)$key)||!is_string($value)||str_contains($value,"\0")) throw new RuntimeException('INVALID_ENVIRONMENT_SETTING');
            if ($value!=='') $env[$key]=$value;
        }
        $env['PYTHONPATH']=$root.'/vendor';$env['PYTHONDONTWRITEBYTECODE']='1';
        $run=static function(array $args) use($env,$root):array {
            $p=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,$env);
            if (!is_resource($p)) throw new RuntimeException('PROCESS_START_FAILED');
            fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);
            stream_get_contents($pipes[2]);fclose($pipes[2]);$status=proc_close($p);
            if ($status!==0) throw new RuntimeException('CAPABILITY_PROCESS_FAILED');
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };
        foreach (['PDO','pdo_mysql','mbstring','ctype','Phar'] as $e) {
            $report['extensions'][$e]=extension_loaded($e);
            if (!$report['extensions'][$e]) throw new RuntimeException('REQUIRED_PHP_EXTENSION_MISSING');
        }
        $report['php_version']=PHP_VERSION;
        $report['available_bytes']=disk_free_space($root);
        $report['available_bytes_is_not_a_capacity_guarantee']=true;
        foreach (['proc_open','proc_close'] as $f) if (!function_exists($f)) throw new RuntimeException('PROCESS_FUNCTION_MISSING');
        $bash=$config['bash_binary']??'/bin/bash';
        if (!is_file($bash)||!is_executable($bash)) throw new RuntimeException('INTERNAL_BASH_UNAVAILABLE');
        $report['bash']=$run([$bash,'--noprofile','--norc','-c',"test \"\$BASH_VERSINFO\" -ge 4 && command -v sha256sum stat mkdir >/dev/null && stat -c %a . >/dev/null && printf '{\"executable\":true,\"required_utilities\":true}\\n'"]);
        $python=$config['python_binary']??'python3';
        $report['python']=$run([$python,'-B','-c','import sys,json,importlib.metadata,pymysql;assert sys.version_info>=(3,11);print(json.dumps({"version":sys.version.split()[0],"pymysql":importlib.metadata.version("PyMySQL")}))']);
        if (($config['allow_database_inspection']??false)===true) {
            $report['php_readonly_identities']=$run([PHP_BINARY,$root.'/support/inspect-php-identities.php']);
            $report['python_readonly_routes']=$run([$python,'-B',$root.'/support/inspect-python-routes.py']);
            $report['status']='CAPABILITIES_CHECKED_REVIEW_READONLY_IDENTITIES';
        } else $report['status']='CAPABILITIES_CHECKED_NO_DATABASE_CONNECTION';
        foreach (['C51_INTRA_CURRENT_DUMP','C51_INTRA_POST_DUMP','C51_POSTFLIGHT_WEB_DUMP','C51_POSTFLIGHT_GESTIO_DUMP','C51_POSTFLIGHT_INTRA_DUMP','C51_POSTFLIGHT_SIF_DUMP'] as $key) {
            $path=$env[$key]??'';
            if ($path!=='' && is_file($path) && !is_link($path)) $report['local_file_sha256'][$key]=hash_file('sha256',$path);
        }
        $report['database_inspection_is_read_only']=true;$exit=0;
    } catch (Throwable $e) {
        $report['status']='BLOCKED';$report['reason']=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e);
    }
    $report['finished_at_utc']=gmdate('c');
    $path=$dir.'/RESULTAT-00-'.gmdate('Ymd-His').'-'.getmypid().'.json';
    file_put_contents($path,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",LOCK_EX);
    return $exit;
}
