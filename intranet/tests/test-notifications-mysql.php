<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/notifications/database.php';
require_once dirname(__DIR__).'/app/IntranetErrorNotificationProducer.php';
require_once dirname(__DIR__).'/app/SifIncidentSyncRunner.php';
$checks=0;
function ok(bool $result,string $why):void{global$checks;if(!$result)throw new RuntimeException($why);++$checks;}
function reject(callable $action,string $why):void{$failed=false;try{$action();}catch(Throwable){$failed=true;}ok($failed,$why);}
$db=notificationTestDatabase(true);
$run=bin2hex(random_bytes(8));
ok(str_starts_with($db->server_info,'8.'),'real MySQL8');
ok(NotificationAudienceResolver::usersAllowedByApartat($db)===[1,3],'legacy role audience, normalized RBAC not needed');
NotificationAudienceResolver::assertCanReadApartat($db,1);ok(true,'reader authorized');
reject(fn()=>NotificationAudienceResolver::assertCanReadApartat($db,2),'other role denied');
$db->query("UPDATE apartats SET ROLS_VISUALITZAR='10' WHERE ID=1");
reject(fn()=>NotificationAudienceResolver::assertCanReadApartat($db,4),'historical excluded role denied at API');
$db->query("UPDATE apartats SET ROLS_VISUALITZAR='1' WHERE ID=1");
$id=IntranetErrorNotificationProducer::publishForNotificationSection($db,'WEB','test-'.$run,'RUNTIME_ERROR','HIGH','2026-11-12 12:00:00.000000');
$again=IntranetErrorNotificationProducer::publishForNotificationSection($db,'WEB','test-'.$run,'RUNTIME_ERROR','HIGH','2026-11-12 12:00:00.000000');
ok($id===$again,'stable event upsert');
$stmt=$db->query("SELECT COUNT(*) FROM notificacions_usuaris WHERE NOTIFICACIO_ID=$id");ok((int)$stmt->fetch_row()[0]===2,'exact assigned audience');
ok(!NotificacionsService::markForUser($db,$id,2,'read',['WEB']),'other user cannot read');
ok(!NotificacionsService::markForUser($db,$id,1,'read',['SIF']),'other origin cannot read');
ok(NotificacionsService::markForUser($db,$id,1,'read',['WEB']),'own item can be read');
ok(NotificacionsService::markForUser($db,$id,1,'read',['WEB']),'read replay idempotent');
$rows=NotificacionsService::listForUser($db,1,50,['WEB']);
$mine=array_values(array_filter($rows,fn($r)=>$r['id']===$id));ok(count($mine)===1&&$mine[0]['read_at']!==null,'read persisted');
NotificacionsService::markForUser($db,$id,3,'dismiss',['WEB']);
ok(!in_array($id,array_column(NotificacionsService::listForUser($db,3,50,['WEB']),'id'),true),'dismissed item hidden only for actor');
ok(in_array($id,array_column(NotificacionsService::listForUser($db,1,50,['WEB']),'id'),true),'other reader retains item');
$db->query("UPDATE usuaris SET ROLS='2' WHERE ID=1");
reject(fn()=>NotificationAudienceResolver::assertCanReadApartat($db,1),'role revocation immediate despite assignment');
ok(NotificationAudienceResolver::usersAllowedByApartat($db)===[3],'revoked user omitted from future audience');
$db->query("UPDATE usuaris SET ROLS='1' WHERE ID=1");
$bad='rollback-'.$run;
reject(fn()=>IntranetErrorNotificationProducer::publishKnownError($db,'INTRANET',$bad,'2620','MEDIUM','2026-11-12 12:00:00',[987654]),'FK failure rolls back event and recipients');
$stmt=$db->prepare('SELECT COUNT(*) FROM notificacions WHERE ID_EVENT_ORIGEN=?');$stmt->bind_param('s',$bad);$stmt->execute();$stmt->bind_result($count);$stmt->fetch();$stmt->close();ok($count===0,'no orphan notification after failed transaction');

$uuid=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex(random_bytes(16)),4));
$incident=['UUID_INCIDENT'=>$uuid,'TIPUS_INCIDENCIA'=>'TEST_INCIDENT','SEVERITY'=>'HIGH','ESTAT'=>'OPEN',
    'CREATED_AT'=>'2026-11-12 12:00:00.000000','UPDATED_AT'=>'2026-11-12 12:00:00.000001'];
$sifId=NotificacionsService::upsert($db,NotificacionsService::fromSifIncident($incident),[1,3]);
$incident['ESTAT']='RESOLVED';$incident['UPDATED_AT']='2026-11-12 12:00:01.000000';
NotificacionsService::upsert($db,NotificacionsService::fromSifIncident($incident),[1,3]);
NotificacionsService::markForUser($db,$sifId,1,'dismiss',['SIF']);
$incident['ESTAT']='OPEN';$incident['UPDATED_AT']='2026-11-12 12:00:02.000000';
NotificacionsService::upsert($db,NotificacionsService::fromSifIncident($incident),[1,3]);
$sifRows=NotificacionsService::listForUser($db,1,50,['SIF']);
ok(in_array($sifId,array_column($sifRows,'id'),true),'reopened SIF incident notifies again');
$incident['ESTAT']='RESOLVED';$incident['UPDATED_AT']='2026-11-12 12:00:01.000000';
NotificacionsService::upsert($db,NotificacionsService::fromSifIncident($incident),[1,3]);
ok($db->query("SELECT ESTAT_ORIGEN FROM notificacions WHERE ID=$sifId")->fetch_row()[0]==='OPEN','old projection cannot regress incident');
$incident['UPDATED_AT']='2026-11-12 12:00:02.000000';
reject(fn()=>NotificacionsService::upsert($db,NotificacionsService::fromSifIncident($incident),[1]),'same source version conflicting state refused');

// Close before fork; each worker gets its own MySQL connection and transaction.
$db->close();$children=[];
for($i=0;$i<4;++$i){$pid=pcntl_fork();if($pid===0){$child=notificationTestDatabase();IntranetErrorNotificationProducer::publishForNotificationSection($child,'INTRANET','parallel-'.$run,'2620','MEDIUM','2026-11-12 12:00:00');$child->close();exit(0);} $children[]=$pid;}
foreach($children as $pid){pcntl_waitpid($pid,$status);ok(pcntl_wexitstatus($status)===0,'concurrent upsert succeeds');}
$db=notificationTestDatabase();
$stmt=$db->prepare('SELECT COUNT(*) FROM notificacions WHERE ID_EVENT_ORIGEN=?');$event='parallel-'.$run;$stmt->bind_param('s',$event);$stmt->execute();$stmt->bind_result($count);$stmt->fetch();$stmt->close();ok($count===1,'concurrent retries produce exactly one event');
echo "PASS: $checks MySQL8 integration checks; ".$db->server_info."\n";
$db->close();
