<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/database.php';
require_once dirname(__DIR__,2).'/app/IntranetErrorNotificationProducer.php';
require_once dirname(__DIR__,2).'/app/Text.php';
require_once dirname(__DIR__,2).'/app/Usuari.php';
require_once dirname(__DIR__,2).'/app/ApplicationErrorNotificationJournal.php';
$work=getenv('PRISMA_NOTIFICATION_TEST_WORK');
if(!is_string($work)||!str_starts_with($work,'/workspace/work/')||!is_dir($work))throw new RuntimeException('Private test workspace required');
$db=notificationTestDatabase();
$action=$argv[1]??'seed';
if(in_array($action,['revoke','restore'],true)){$role=$action==='revoke'?'2':'1';$db->query("UPDATE usuaris SET ROLS='$role' WHERE ID=1");exit;}
$db->query('UPDATE notificacions_usuaris SET LLEGIDA_AT=UTC_TIMESTAMP(6)');
$run=bin2hex(random_bytes(6));$ids=[];
for($i=0;$i<35;++$i)$ids[]=IntranetErrorNotificationProducer::publishForNotificationSection($db,'WEB','http-'.$run.'-'.$i,'QA_'.$i,'MEDIUM','2026-11-12 20:00:00');
$xss=NotificacionsService::upsert($db,['origin'=>'INTRANET','event_id'=>'xss-'.$run,'category'=>'ERROR_INTRANET','code'=>'QA_XSS',
    'severity'=>'MEDIUM','status'=>'REVIEW_REQUIRED','title'=>'<img src=x onerror="window.notificationXss=1">',
    'message'=>'<script>window.notificationXss=1</script>','occurred_at'=>'2026-11-12 20:00:01'],[1,3]);
$other=IntranetErrorNotificationProducer::publishKnownError($db,'WEB','other-'.$run,'QA_PRIVATE','MEDIUM','2026-11-12 20:00:00',[2]);
$directory=$work.'/sessions';if(!is_dir($directory))mkdir($directory,0700);ini_set('session.save_path',$directory);
$sessions=[];
foreach(['reader'=>1,'other'=>2,'expired'=>1]as$name=>$id){
    $row=$db->query("SELECT * FROM usuaris WHERE ID=$id")->fetch_assoc();
    $user=new Usuari();$user->setUsuari($row['USUARI']);$user->setHashPass($row['PASSWORD']);$user->replaceRols($row['ROLS']);$user->setMenuExt(0);
    $sid=bin2hex(random_bytes(16));session_name('PRISMA_INTRA_DEV_SESSION');session_id($sid);session_start();
    $_SESSION=['usuari'=>serialize($user),'dev_seen_at'=>time()-($name==='expired'?1801:0)];session_write_close();$sessions[$name]=$sid;
}
$web=$work.'/web-'.$run;foreach(['/app/inc','/public/ajax','/private']as$dir)if(!is_dir($web.$dir))mkdir($web.$dir,0700,true);
$repo=dirname(__DIR__,3);
foreach(['app/PrismaWebLayout.php','app/inc/ApplicationErrorNotificationFeedProtocol.php','app/inc/ApplicationErrorNotificationJournal.php','public/ajax/errorNotificationsFeed.php']as$file)copy($repo.'/web/'.$file,$web.'/'.$file);
ApplicationErrorNotificationJournal::append($web,'2620','HIGH');
file_put_contents($work.'/fixture.json',json_encode(['web_root'=>$web,'sessions'=>$sessions,'read_id'=>$ids[34],'other_id'=>$other,'xss_id'=>$xss,'initial_unread'=>36],JSON_THROW_ON_ERROR));
echo "Synthetic HTTP fixture ready\n";
