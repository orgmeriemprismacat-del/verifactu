<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli')exit(2);
$base=sys_get_temp_dir().'/notification-hooks-'.bin2hex(random_bytes(6));
$repo=dirname(__DIR__,2);$checks=0;
try{
    foreach(['web','intranet']as$channel){
        $app=$base.'/'.$channel;mkdir($app.'/app/inc',0700,true);mkdir($app.'/private');mkdir($app.'/public');
        $files=$channel==='web'?['app/PrismaWebLayout.php','app/inc/LegacyWebErrorLogger.php','app/inc/WebErrorNotificationLogger.php','app/inc/ApplicationErrorNotificationJournal.php']
            :['app/inc/missatgesError.php','app/IntranetErrorNotificationLogger.php','app/ApplicationErrorNotificationJournal.php'];
        foreach($files as$file)copy($repo.'/'.$channel.'/'.$file,$app.'/'.$file);
        $code=$channel==='web'? <<<'CODE'
require __DIR__.'/app/inc/LegacyWebErrorLogger.php';
putenv('WEB_ERROR_NOTIFICATIONS_ENABLED=0');putenv('SIF_ENV=development');
LegacyWebErrorLogger::record('Error','701','https://example.invalid/?secret=1',__DIR__.'/private/original.log');
if(file_exists(__DIR__.'/private/notifications/errors.jsonl'))throw new RuntimeException('disabled hook wrote');
putenv('WEB_ERROR_NOTIFICATIONS_ENABLED=1');putenv('SIF_ENV=production');
LegacyWebErrorLogger::record('Error','702','https://example.invalid',__DIR__.'/private/original.log');
if(file_exists(__DIR__.'/private/notifications/errors.jsonl'))throw new RuntimeException('production hook wrote');
putenv('SIF_ENV=development');
LegacyWebErrorLogger::record('Error','123456','https://example.invalid/?secret=1',__DIR__.'/private/original.log');
LegacyWebErrorLogger::recordThrowable('SQL_QUERY',new RuntimeException('NIF123 secret SQL'),'https://example.invalid',__DIR__.'/private/original.log');
$events=ApplicationErrorNotificationJournal::page(__DIR__,null,0)['events'];
if(count($events)!==2 || $events[0]['code']!=='123456' || $events[1]['code']!=='RUNTIME_ERROR'
    || str_contains(json_encode($events),'secret') || str_contains(json_encode($events),'NIF'))throw new RuntimeException('unsafe hook');
if(substr_count(file_get_contents(__DIR__.'/private/original.log'),"\n")!==4)throw new RuntimeException('original logging changed');
rename(__DIR__.'/private',__DIR__.'/saved-private');
LegacyWebErrorLogger::record('Error','703','https://example.invalid',__DIR__.'/saved-private/original.log');
if(!str_contains(file_get_contents(__DIR__.'/saved-private/original.log'),'703'))throw new RuntimeException('journal failure replaced diagnostic');
echo 'PASS WEB';
CODE
            : <<<'CODE'
require __DIR__.'/app/inc/missatgesError.php';
putenv('INTRA_ERROR_NOTIFICATIONS_ENABLED=0');putenv('SIF_ENV=development');ob_start();missatgeError('701');ob_end_clean();
if(file_exists(__DIR__.'/private/notifications/errors.jsonl'))throw new RuntimeException('disabled hook wrote');
putenv('INTRA_ERROR_NOTIFICATIONS_ENABLED=1');ob_start();missatgeError('123456');$html=ob_get_clean();
$events=ApplicationErrorNotificationJournal::page(__DIR__,null,0)['events'];
if(count($events)!==1||$events[0]['code']!=='123456'||!str_contains($html,'Error 123456'))throw new RuntimeException('error response changed');
ob_start();missatgeError('<script>secret</script>');$html=ob_get_clean();
if(str_contains($html,'script')||count(ApplicationErrorNotificationJournal::page(__DIR__,null,0)['events'])!==1)throw new RuntimeException('invalid code published');
rename(__DIR__.'/private',__DIR__.'/saved-private');ob_start();missatgeError('702');$html=ob_get_clean();
if(!str_contains($html,'702'))throw new RuntimeException('journal failure replaced response');
echo 'PASS INTRANET';
CODE;
        file_put_contents($app.'/run.php',"<?php\n".$code);
        $pipes=[];$proc=proc_open([PHP_BINARY,'-n',$app.'/run.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);
        if($exit!==0)throw new RuntimeException($channel.': '.$out.$err);
        // A partial deployment must not expose PHP include warnings or replace the original error.
        unlink($app . ($channel === 'web' ? '/app/inc/WebErrorNotificationLogger.php' : '/app/IntranetErrorNotificationLogger.php'));
        $missing = $channel === 'web'
            ? "require __DIR__.'/app/inc/LegacyWebErrorLogger.php'; putenv('SIF_ENV=development'); putenv('WEB_ERROR_NOTIFICATIONS_ENABLED=1'); LegacyWebErrorLogger::record('Error','704','https://example.invalid',__DIR__.'/saved-private/original.log'); echo 'ORIGINAL_OK';"
            : "require __DIR__.'/app/inc/missatgesError.php'; putenv('SIF_ENV=development'); putenv('INTRA_ERROR_NOTIFICATIONS_ENABLED=1'); missatgeError('704'); echo 'ORIGINAL_OK';";
        file_put_contents($app.'/missing.php', "<?php\n".$missing);
        $proc=proc_open([PHP_BINARY,'-n',$app.'/missing.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $missingOut=stream_get_contents($pipes[1]);$missingErr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($proc)!==0 || !str_contains($missingOut,'ORIGINAL_OK') || str_contains($missingOut,'Warning')
            || !str_contains($missingErr,'HOOK_UNAVAILABLE')) throw new RuntimeException('Missing dependency must preserve error response');
        ++$checks;echo $out," (byte-identical hook fixture)\n";
    }
}finally{if(is_dir($base)){$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as$f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($base);}}
