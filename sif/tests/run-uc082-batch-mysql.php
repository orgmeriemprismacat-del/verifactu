<?php
declare(strict_types=1);

/** Opt-in, synthetic data only, PREMIGRATED sif_test_uc082. Creates no schema.
 * Never run against sif_dev/sif_test/sif_pre/factures/WEB. No environment is
 * provisioned or enabled by this file. Leaves its synthetic ledger/audit evidence.
 */
require dirname(__DIR__) . '/src/autoload.php';
$identity = dirname(__DIR__) . '/tools/uc082/RunIdentity.php';
if (!is_file($identity) || !class_exists(\Prisma\Sif\Service\LegacyDivergenceSnapshotInspector::class)) {
    fwrite(STDERR, "NO EXECUTAT: UC082 dependencies missing\n"); exit(2);
}
require $identity;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyReconciliationRunRepository;
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\LegacyReconciliationBatchPlan;
use Prisma\Sif\Service\LegacyReconciliationBatchService;
use Prisma\Sif\Tools\Uc082\RunIdentity;

function mysql082(): PDO {
    if (getenv('UC082_MYSQL_TEST_OPT_IN') !== '1' || !in_array('mysql',PDO::getAvailableDrivers(),true)) {
        throw new RuntimeException('Not opted in or missing driver');
    }
    $db = new PDO((string)getenv('UC082_MYSQL_TEST_DSN'),(string)getenv('UC082_MYSQL_TEST_USER'),
        (string)getenv('UC082_MYSQL_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_test_uc082') throw new RuntimeException('Wrong isolated database');
    $engines = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('reconciliation_run','reconciliation_item','sif_audit_event','errors_verifactu','sif_incident_action')")->fetchAll(PDO::FETCH_COLUMN);
    if (count($engines)!==5 || array_filter($engines,fn($e)=>$e!=='InnoDB')) throw new RuntimeException('Premigrated InnoDB schema required');
    return $db;
}
function build082(PDO $db): array {
    $plan=new LegacyReconciliationBatchPlan(new RunIdentity(),new LegacyDivergenceSnapshotInspector());
    $store=new LegacyReconciliationRunRepository($db,new UuidGenerator());
    return [new LegacyReconciliationBatchService($plan,$store),$plan,$store];
}
function actor082(): array {return ['actor_id'=>'uc082-mysql-synthetic','role'=>'TECHNICAL_RECONCILER',
    'environment'=>'development','request_id'=>'synthetic-'.bin2hex(random_bytes(8)),
    'correlation_id'=>'UC082-MYSQL-SYNTHETIC'];}
function assertMysql082(bool $value,string $name): void {
    if (!$value) throw new RuntimeException($name);
    echo 'PASS '.$name.PHP_EOL;
}

try {
    $db=mysql082();
    if (($argv[1]??'')==='--worker') {
        $b=json_decode(file_get_contents($argv[2]),true,64,JSON_THROW_ON_ERROR);
        [$service]=build082($db);
        echo json_encode($service->run($b['manifest'],$b['sif'],$b['web'],actor082()),JSON_THROW_ON_ERROR);
        exit(0);
    }
    if ($argc!==1) throw new RuntimeException('Invalid arguments');
    [$service,$planner,$store]=build082($db);
    $ids=['101','102'];$stamp='2026-10-16T10:00:00.000001Z';$uuid='aaaaaaaa-1111-4111-8111-000000000001';
    $common=['scope_ids'=>$ids,'environment'=>'development','captured_at'=>$stamp];
    $sif=$common+['system'=>'SIF','sif_invoices'=>[['uuid_factura'=>$uuid]],'sif_relations'=>[]];
    foreach($ids as $id)$sif['sif_relations'][]=['uuid_factura'=>$uuid,'source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN'];
    $web=$common+['system'=>'WEB','legacy_inscriptions'=>[['id'=>'101']]];
    $b=['manifest'=>['scope_key'=>'development:INSCRIPCIO:'.hash('sha256',json_encode($ids)),
        'rule_version'=>'UC082-IDENTITY-V1','idempotency_key'=>'mysql-'.bin2hex(random_bytes(16)),
        'actor_id'=>'synthetic','correlation_id'=>'UC082-MYSQL-SYNTHETIC','sources'=>[]],
        'sif'=>json_encode($sif,JSON_THROW_ON_ERROR),'web'=>json_encode($web,JSON_THROW_ON_ERROR)];
    foreach(['SIF'=>'sif','WEB'=>'web'] as $name=>$field)$b['manifest']['sources'][$name]=[
        'captured_at'=>$stamp,'cursor'=>hash('sha256',$b[$field]),'scope_complete'=>true];
    $file=tempnam(sys_get_temp_dir(),'uc082-mysql-');
    if($file===false)throw new RuntimeException('No temporary file');
    chmod($file,0600);file_put_contents($file,json_encode($b,JSON_THROW_ON_ERROR));
    $workers=[];
    try {
        for($i=0;$i<2;$i++) {
            $process=proc_open([PHP_BINARY,__FILE__,'--worker',$file],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($process))throw new RuntimeException('No worker');
            fclose($pipes[0]);$workers[]=[$process,$pipes];
        }
        $results=[];
        foreach($workers as [$process,$pipes]) {
            $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
            fclose($pipes[1]);fclose($pipes[2]);
            if(proc_close($process)!==0||$stderr!=='')throw new RuntimeException('Worker failed');
            $results[]=json_decode($stdout,true,64,JSON_THROW_ON_ERROR);
        }
    } finally {
        foreach($workers as [$process,$pipes]) {
            foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
            if(is_resource($process)){proc_terminate($process);proc_close($process);}
        }
        unlink($file);
    }
    $run=$results[0]['uuid_run'];
    assertMysql082($run===$results[1]['uuid_run'],'two connections reuse one UUID_RUN');
    $count=$db->prepare('SELECT COUNT(*) FROM reconciliation_item WHERE UUID_RUN=?');$count->execute([$run]);
    assertMysql082((int)$count->fetchColumn()===3,'concurrent inserts produce exactly three semantic items');
    $incidentCount=$db->prepare("SELECT COUNT(*) FROM errors_verifactu WHERE RESOURCE_TYPE='RECONCILIATION_RUN' AND RESOURCE_ID=?");
    $incidentCount->execute([$run]);
    assertMysql082((int)$incidentCount->fetchColumn()===1,'one incident survives the concurrent open transaction');
    $db->prepare("UPDATE reconciliation_item SET RESOLUTION_STATUS='RESOLVED',RESOLVED_BY='UC053-SYNTHETIC'
        WHERE UUID_RUN=? ORDER BY ID LIMIT 1")->execute([$run]);
    $replay=$service->run($b['manifest'],$b['sif'],$b['web'],actor082());
    $resolved=$db->prepare("SELECT COUNT(*) FROM reconciliation_item WHERE UUID_RUN=? AND RESOLUTION_STATUS='RESOLVED'
        AND RESOLVED_BY='UC053-SYNTHETIC'");$resolved->execute([$run]);
    assertMysql082($replay['uuid_run']===$run&&(int)$resolved->fetchColumn()===1,'replay preserves resolved UC053 fixture');
    $partial=$b['manifest'];$partial['idempotency_key'].='-partial';
    $plan=$planner->prepare($partial,$b['sif'],$b['web']);$actor=actor082();
    $opened=$store->open($plan,$actor);$store->append($opened['uuid_run'],$plan,$plan['items'][0],$actor);
    // Simulate interruption after one independently committed item.
    $resume=$service->run($partial,$b['sif'],$b['web'],actor082());
    assertMysql082($resume['uuid_run']===$opened['uuid_run']&&count($resume['items'])===3,'partial committed run recovers without duplicates');
    $changed=$b;$capture=json_decode($changed['sif'],true);$capture['captured_at']='2026-10-16T10:00:01.000001Z';
    $changed['sif']=json_encode($capture,JSON_THROW_ON_ERROR);
    $changed['manifest']['sources']['SIF']['captured_at']=$capture['captured_at'];
    $changed['manifest']['sources']['SIF']['cursor']=hash('sha256',$changed['sif']);
    $conflict=false;
    try{$service->run($changed['manifest'],$changed['sif'],$changed['web'],actor082());}
    catch(DomainException){$conflict=true;}
    assertMysql082($conflict,'same key with new snapshot conflicts against real ledger');
    $fresh=$b;$fresh['manifest']['idempotency_key'].='-recheck';
    foreach(['SIF'=>'sif','WEB'=>'web'] as $name=>$field){
        $capture=json_decode($fresh[$field],true);$capture['captured_at']='2026-10-16T10:10:00.000001Z';
        $fresh[$field]=json_encode($capture,JSON_THROW_ON_ERROR);
        $fresh['manifest']['sources'][$name]['captured_at']=$capture['captured_at'];
        $fresh['manifest']['sources'][$name]['cursor']=hash('sha256',$fresh[$field]);
    }
    $recheck=$service->revalidate($run,$fresh['manifest'],$fresh['sif'],$fresh['web'],actor082());
    assertMysql082($recheck['current']['uuid_run']!==$run,'fresh two-source capture records a new linked run');
    $replayCheck=$service->revalidate($run,$fresh['manifest'],$fresh['sif'],$fresh['web'],actor082());
    assertMysql082($replayCheck['revalidation']['uuid_event']===$recheck['revalidation']['uuid_event'],
        'recheck event replay reuses its audit identity');
    echo "MYSQL_FIXTURES_FINISHED; NOT A LIVE_SOURCE_OR_CROSS_HOST_VERIFICATION\n";
} catch(Throwable $e) {
    fwrite(STDERR,"UC082_MYSQL_TEST_UNAVAILABLE_OR_FAILED (no credentials or SQL logged)\n");exit(2);
}
