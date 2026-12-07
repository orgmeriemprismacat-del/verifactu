<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(2);
require_once dirname(__DIR__) . '/app/ApplicationErrorNotificationJournal.php';
require_once dirname(__DIR__) . '/app/ApplicationErrorNotificationImporter.php';
require_once dirname(__DIR__) . '/app/ApplicationErrorNotificationFeedProtocol.php';
$checks = 0;
function check(bool $ok, string $why): void { global $checks; if (!$ok) throw new RuntimeException($why); ++$checks; }
function rejects(callable $action, string $why): void {
    $thrown = false; try { $action(); } catch (Throwable $e) { $thrown = true; }
    check($thrown, $why);
}
$base = sys_get_temp_dir() . '/notifications-' . bin2hex(random_bytes(8));
mkdir($base . '/private', 0700, true); mkdir($base . '/public');
try {
    check(ApplicationErrorNotificationJournal::page($base,null,0)['events'] === [], 'empty journal');
    $one = ApplicationErrorNotificationJournal::append($base,'123456','MEDIUM');
    $two = ApplicationErrorNotificationJournal::append($base,'RUNTIME_ERROR','HIGH');
    $first = ApplicationErrorNotificationJournal::page($base,null,0,1);
    check(count($first['events']) === 1 && $first['events'][0]['event_id'] === $one && $first['has_more'], 'first page');
    $second = ApplicationErrorNotificationJournal::page($base,$first['stream'],$first['offset'],1);
    check($second['events'][0]['event_id'] === $two && !$second['has_more'], 'second page');
    check(ApplicationErrorNotificationJournal::page($base,$second['stream'],$second['offset'])['events'] === [], 'end cursor');
    check((fileperms($base . '/private/notifications/errors.jsonl') & 0077) === 0, 'private file mode');
    rejects(fn()=>ApplicationErrorNotificationJournal::append($base,"RAW\nSQL",'HIGH'), 'raw diagnostics refused');
    rejects(fn()=>ApplicationErrorNotificationJournal::page($base,$first['stream'],$first['offset']-1), 'mid-line offset refused');
    rejects(fn()=>ApplicationErrorNotificationJournal::page($base,str_repeat('a',32),0), 'stream substitution refused');
    rejects(fn()=>ApplicationErrorNotificationJournal::validateEvent($first['events'][0]+['message'=>'secret']), 'unexpected fields refused');
    rejects(fn()=>ApplicationErrorNotificationJournal::validateEvent(array_replace($first['events'][0],['occurred_at'=>'2026-02-31 12:00:00.000000'])), 'invalid timestamp refused');

    $dir = ApplicationErrorNotificationJournal::directory($base);
    $fetch = fn(array $cursor):array => ApplicationErrorNotificationJournal::page($base,$cursor['stream'],$cursor['offset'],1);
    $saved = []; $attempts = 0;
    rejects(function() use($dir,$fetch,&$saved,&$attempts) {
        ApplicationErrorNotificationImporter::run($dir,'INTRANET',$fetch,function($event) use(&$saved,&$attempts) {
            ++$attempts; if ($attempts===2) throw new RuntimeException('simulated database outage');
            $saved[$event['event_id']]=$event;
        });
    }, 'failed publication leaves page unacknowledged');
    $cursorAfterFailure = json_decode(file_get_contents($dir.'/intranet.cursor'),true);
    check($cursorAfterFailure['offset'] === $first['offset'], 'only completed page checkpointed');
    $result = ApplicationErrorNotificationImporter::run($dir,'INTRANET',$fetch,function($event) use(&$saved){$saved[$event['event_id']]=$event;});
    check(count($saved)===2 && $result['projected']===1, 'restart resumes uncommitted event');
    $calls=0;
    $result=ApplicationErrorNotificationImporter::run($dir,'INTRANET',$fetch,function()use(&$calls){++$calls;});
    check($calls===0 && $result['projected']===0,'completed import produces no duplicates');
    // Crash after first upsert in one page: next run replays both original IDs.
    $batchFetch=fn(array $cursor):array=>ApplicationErrorNotificationJournal::page($base,$cursor['stream'],$cursor['offset']);
    rejects(function()use($dir,$batchFetch){$n=0;ApplicationErrorNotificationImporter::run($dir,'WEB',$batchFetch,function()use(&$n){if(++$n===2)throw new RuntimeException('crash');});},'mid-batch crash');
    check(!file_exists($dir.'/web.cursor'),'uncommitted batch cursor absent');
    $replayed=[];
    ApplicationErrorNotificationImporter::run($dir,'WEB',$batchFetch,function($event)use(&$replayed){$replayed[]=$event['event_id'];});
    check($replayed===[$one,$two],'mid-batch replay retains original IDs');
    $bytes=file_get_contents($dir.'/web.cursor');
    rejects(fn()=>ApplicationErrorNotificationImporter::run($dir,'WEB',fn()=>array_replace($second,['offset'=>0]),fn()=>null),'backward cursor refused');
    check(file_get_contents($dir.'/web.cursor')===$bytes,'invalid feed preserves cursor');
    $held=fopen($dir.'/web.cursor.lock','c+b');flock($held,LOCK_EX);
    rejects(fn()=>ApplicationErrorNotificationImporter::run($dir,'WEB',$batchFetch,fn()=>null),'parallel import refused');fclose($held);

    if (function_exists('pcntl_fork')) {
        $children=[];
        for($i=0;$i<4;++$i){$pid=pcntl_fork();if($pid===0){for($j=0;$j<10;++$j)ApplicationErrorNotificationJournal::append($base,'2620','HIGH');exit(0);} $children[]=$pid;}
        foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wexitstatus($status)===0,'concurrent writer exit');}
        $all=ApplicationErrorNotificationJournal::page($base,null,0,100);
        check(count($all['events'])===42 && count(array_unique(array_column($all['events'],'event_id')))===42,'flock prevents lost/partial concurrent writes');
    }
    rename($dir.'/errors.jsonl',$dir.'/previous.jsonl');
    ApplicationErrorNotificationJournal::append($base,'2620','HIGH');
    rejects(fn()=>ApplicationErrorNotificationImporter::run($dir,'WEB',$batchFetch,fn()=>null),'rotated journal stops import');
    check(file_get_contents($dir.'/web.cursor')===$bytes,'rotation never resets cursor silently');
    unlink($dir.'/errors.jsonl');symlink($dir.'/previous.jsonl',$dir.'/errors.jsonl');
    rejects(fn()=>ApplicationErrorNotificationJournal::append($base,'2620','HIGH'),'symlink journal refused');
    rejects(fn()=>ApplicationErrorNotificationJournal::page($base,null,0),'symlink read refused');unlink($dir.'/errors.jsonl');
    $_SERVER['DOCUMENT_ROOT']=$base;
    rejects(fn()=>ApplicationErrorNotificationJournal::directory($base),'public parent document root refused');unset($_SERVER['DOCUMENT_ROOT']);

    $secret=str_repeat('a',64);$now=1794480000;
    $body=json_encode(['stream'=>null,'offset'=>0,'limit'=>50],JSON_THROW_ON_ERROR);
    $headers=ApplicationErrorNotificationFeedProtocol::headers($body,$secret,$now);
    $server=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>ApplicationErrorNotificationFeedProtocol::PATH,'CONTENT_TYPE'=>'application/json'];
    foreach($headers as $h){[$k,$v]=explode(': ',$h,2);if(str_starts_with($k,'X-'))$server['HTTP_'.strtoupper(str_replace('-','_',$k))]=$v;}
    check(ApplicationErrorNotificationFeedProtocol::verify($server,$body,$secret,$now)['offset']===0,'signed cursor verified');
    foreach([['REQUEST_METHOD'=>'GET'],['REQUEST_URI'=>'/other'],['HTTP_X_ERROR_FEED_SIGNATURE'=>str_repeat('0',64)]]as$change)
        rejects(fn()=>ApplicationErrorNotificationFeedProtocol::verify(array_replace($server,$change),$body,$secret,$now),'changed request refused');
    rejects(fn()=>ApplicationErrorNotificationFeedProtocol::verify($server,$body.' ',$secret,$now),'body tampering refused');
    rejects(fn()=>ApplicationErrorNotificationFeedProtocol::verify($server,$body,$secret,$now+91),'expired signature refused');
    rejects(fn()=>ApplicationErrorNotificationFeedProtocol::headers($body,' '),'missing key refused');
    rejects(fn()=>ApplicationErrorNotificationFeedProtocol::verify($server,str_repeat('x',513),$secret,$now),'oversized request refused');
    foreach(['ApplicationErrorNotificationJournal.php','ApplicationErrorNotificationFeedProtocol.php']as$file)
        check(hash_file('sha256',dirname(__DIR__).'/app/'.$file)===hash_file('sha256',dirname(__DIR__,2).'/web/app/inc/'.$file),'portable copy parity '.$file);
    echo "PASS: $checks journal/import/HMAC checks\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($base);
}
