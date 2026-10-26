<?php
declare(strict_types=1);

/**
 * Opt-in disposable MySQL8 review: real UC130 fence/triggers and cross-schema
 * adapters; synthetic ID/note tables, not fiscal schemas or hosting capacity.
 * Never target an operational server. The exact local Docker host is required.
 */
require_once __DIR__.'/../src/Service/Uc130ReceiptFence.php';
require_once dirname(__DIR__,2).'/intranet/uc130/WebCommercialReadFence.php';
require_once dirname(__DIR__,2).'/intranet/uc130/CommercialRepository.php';
use Prisma\Sif\Service\Uc130ReceiptFence;
use Prisma\Intranet\Uc130\{WebCommercialReadFence,CommercialRepository};

if (getenv('UC130_FENCE_CONTENTION_TEST')!=='1'
    || getenv('UC130_FENCE_CONTENTION_HOST')!=='uc130-fence-review-mysql') {
    fwrite(STDERR,"NO EXECUTAT: explicit local uc130-fence-review-mysql fixture required.\n"); exit(2);
}
const REVIEW_SCHEMAS=['uc130_fence_review_sif','uc130_fence_review_web','uc130_fence_review_intra'];
function reviewDb(?string $schema=null): PDO {
    if ($schema!==null&&!in_array($schema,REVIEW_SCHEMAS,true)) throw new RuntimeException('Unexpected fixture schema');
    return new PDO('mysql:host=uc130-fence-review-mysql;'.($schema===null?'':'dbname='.$schema.';').'charset=utf8mb4',
        'root',getenv('UC130_FENCE_CONTENTION_PASSWORD')?:'',[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function reviewWait(string $path,float $seconds=12): void {
    $end=microtime(true)+$seconds;
    while(!is_file($path)){if(microtime(true)>$end)throw new RuntimeException('Worker barrier deadline');usleep(10000);}
}
function reviewStart(array $args): array {
    $p=proc_open(array_merge([PHP_BINARY,__FILE__,'--worker'],$args),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('Cannot start independent worker');fclose($pipes[0]);return[$p,$pipes];
}
function reviewFinish(array $worker): array {
    [$p,$pipes]=$worker;$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($p);
    if($status!==0)throw new RuntimeException('Worker failed: '.$out.$err);
    return json_decode($out,true,64,JSON_THROW_ON_ERROR);
}
function reviewCandidate(PDO $db):void {
    $delimiter=';';$buffer='';
    foreach(file(__DIR__.'/../database/schema-candidates/uc130_receipt_fence_mysql8.sql') as $line){
        if(preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i',$line,$m)){$buffer='';$delimiter=$m[1];continue;}
        $buffer.=$line;
        if(str_ends_with(rtrim($buffer),$delimiter)){
            $sql=substr(rtrim($buffer),0,-strlen($delimiter));
            if(trim(preg_replace('/^\s*--.*$/m','',$sql))!=='')$db->exec($sql);
            $buffer='';
        }
    }
    if(trim(preg_replace('/^\s*--.*$/m','',$buffer))!=='')throw new RuntimeException('Unterminated fixture SQL');
}
function reviewSetup(bool $candidate):void {
    $root=reviewDb();
    foreach(REVIEW_SCHEMAS as $schema){$root->exec('DROP DATABASE IF EXISTS '.$schema);$root->exec('CREATE DATABASE '.$schema);}
    $sif=reviewDb(REVIEW_SCHEMAS[0]);
    foreach(Uc130ReceiptFence::guardedTables() as $table)$sif->exec('CREATE TABLE `'.$table.'` (ID INT PRIMARY KEY,NOTE INT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    for($id=1;$id<=20;$id++)$sif->exec('INSERT INTO payment_transaction(ID) VALUES('.$id.')');
    if($candidate)reviewCandidate($sif);
    $web=reviewDb(REVIEW_SCHEMAS[1]);
    foreach([
        'inscripcions'=>'ID INT PRIMARY KEY, ANY INT, MES VARCHAR(8), CURS VARCHAR(8), Grup VARCHAR(8)',
        'aula'=>'ID_AULA INT PRIMARY KEY,AULA VARCHAR(8)',
        'curs'=>'ID_CURS VARCHAR(20) PRIMARY KEY,ID_PREU INT,ANY INT,MES VARCHAR(8),CURS VARCHAR(8)',
        'preu'=>'ID INT PRIMARY KEY', 'descomptes_grup'=>'ID INT PRIMARY KEY,ID_PREU INT'
    ] as $table=>$columns)$web->exec('CREATE TABLE `'.$table.'` ('.$columns.') ENGINE=InnoDB');
    $web->exec("INSERT INTO inscripcions VALUES(1,2026,'10','A','A')");$web->exec("INSERT INTO aula VALUES(1,'A')");
    $web->exec("INSERT INTO curs VALUES('A',1,2026,'10','A')");$web->exec('INSERT INTO preu VALUES(1)');
    $web->exec('INSERT INTO descomptes_grup VALUES(1,1)');
    $intra=reviewDb(REVIEW_SCHEMAS[2]);
    foreach(['group','membership','line','draft','confirmation_journal','audit_event'] as $suffix){
        $table=match($suffix){'membership'=>'uc130_membership','confirmation_journal'=>'uc130_confirmation_journal','audit_event'=>'uc130_audit_event',default=>'uc130_commercial_'.$suffix};
        $intra->exec('CREATE TABLE '.$table.'(ID INT PRIMARY KEY,NOTE INT DEFAULT 0) ENGINE=InnoDB');
    }
}
function reviewStats(array $values):array {
    sort($values,SORT_NUMERIC);$n=count($values);
    return ['count'=>$n,'p50_ms'=>round($values[(int)floor(($n-1)*.5)],3),'p95_ms'=>round($values[(int)floor(($n-1)*.95)],3),
        'max_ms'=>round(max($values),3),'mean_ms'=>round(array_sum($values)/$n,3)];
}
final class ReviewSilentSetPdo extends PDO {
    public bool $failSetup=false; public bool $failRestore=false;
    public function exec(string $statement):int|false {
        if($this->failSetup&&$statement==='SET SESSION lock_wait_timeout=1'){$this->failSetup=false;return false;}
        if($this->failRestore&&$statement==='SET SESSION lock_wait_timeout=3'){$this->failRestore=false;return false;}
        return parent::exec($statement);
    }
}
if(($argv[1]??'')==='--worker'){
    $mode=$argv[2];$prefix=$argv[3];$db=reviewDb($mode==='metadata'?$argv[4]:REVIEW_SCHEMAS[0]);
    $db->exec('SET SESSION innodb_lock_wait_timeout=8');$db->exec('SET SESSION lock_wait_timeout=8');
    if($mode==='metadata'){
        $table=$argv[5];if(!in_array($table,['inscripcions','uc130_commercial_group'],true))throw new RuntimeException('Bad fixture table');
        $db->exec('LOCK TABLES '.$table.' WRITE');file_put_contents($prefix.'.ready','1');reviewWait($prefix.'.release');
        $db->exec('UNLOCK TABLES');echo json_encode(['metadata_released'=>true]);exit;
    }
    if($mode==='probe'){
        file_put_contents($prefix.'.ready','1');$start=microtime(true);$db->exec('UPDATE payment_transaction SET NOTE=NOTE+1 WHERE ID=20');
        echo json_encode(['write_ms'=>(microtime(true)-$start)*1000,'written'=>true]);exit;
    }
    $id=(int)$argv[4];$operations=(int)$argv[5];$hold=(int)$argv[6];
    file_put_contents($prefix.'.ready','1');reviewWait($prefix.'.go');$latencies=[];
    for($i=0;$i<$operations;$i++){
        $start=microtime(true);
        if($mode==='fence'){
            (new Uc130ReceiptFence($db,5))('review','synthetic',[1],static function()use($db,$hold):void{
                $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn();usleep($hold);
            });
        }elseif($mode==='writer'){
            $db->beginTransaction();$db->exec('UPDATE payment_transaction SET NOTE=NOTE+1 WHERE ID='.$id);usleep($hold);$db->commit();
        }else throw new RuntimeException('Unknown fixture worker');
        $latencies[]=(microtime(true)-$start)*1000;
    }
    echo json_encode(['kind'=>$mode,'worker'=>$id,'completed'=>$operations,'latencies_ms'=>$latencies]);exit;
}
$checks=0;$check=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL '.$name);$checks++;};
$temp=sys_get_temp_dir().'/uc130-fence-review-'.bin2hex(random_bytes(6));mkdir($temp,0700);
$root=reviewDb();$scenarios=[];$metadata=[];
try{
    $observe=in_array('--observe-before',$argv,true);
    reviewSetup(true);
    foreach(['web','intra'] as $kind){
        $schema=REVIEW_SCHEMAS[$kind==='web'?1:2];$table=$kind==='web'?'inscripcions':'uc130_commercial_group';
        $prefix=$temp.'/'.$kind;$blocker=reviewStart(['metadata',$prefix,$schema,$table]);reviewWait($prefix.'.ready');
        $source=reviewDb($schema);$source->exec('SET SESSION innodb_lock_wait_timeout=7');$source->exec('SET SESSION lock_wait_timeout=3');
        $sif=reviewDb(REVIEW_SCHEMAS[0]);$called=false;$error=null;$probe=null;$started=microtime(true);
        try{
            (new Uc130ReceiptFence($sif,1))('review','synthetic',[1],function()use($kind,$source,&$called,&$probe,$prefix):void{
                $probe=reviewStart(['probe',$prefix.'-probe']);reviewWait($prefix.'-probe.ready');
                if($kind==='web')(new WebCommercialReadFence($source,1))->run([1],function()use(&$called){$called=true;});
                else(new CommercialRepository($source,'WEB',[],1))->transaction(function()use(&$called){$called=true;});
            });
        }catch(Throwable $e){$error=['class'=>get_class($e),'code'=>$e->getCode(),'message'=>$e->getMessage()];}
        $elapsed=(microtime(true)-$started)*1000;
        file_put_contents($prefix.'.release','1');reviewFinish($blocker);$write=$probe===null?null:reviewFinish($probe);
        $timeouts=$source->query('SELECT @@SESSION.innodb_lock_wait_timeout AS row_timeout,@@SESSION.lock_wait_timeout AS metadata_timeout')->fetch(PDO::FETCH_ASSOC);
        $admission='uc130:admission:'.substr(hash('sha256',REVIEW_SCHEMAS[0]),0,32);$q=$sif->prepare('SELECT IS_FREE_LOCK(?)');$q->execute([$admission]);$free=(int)$q->fetchColumn()===1;
        $row=['kind'=>$kind,'configured_timeout_seconds'=>1,'inherited_metadata_timeout_seconds'=>3,'elapsed_ms'=>round($elapsed,3),
            'callback_entered'=>$called,'error'=>$error,'restored_timeouts'=>$timeouts,'source_transaction_released'=>!$source->inTransaction(),
            'sif_transaction_released'=>!$sif->inTransaction(),'admission_released'=>$free,'concurrent_sif_writer'=>$write];
        $metadata[]=$row;
        if(!$observe){
            $check($error!==null&&$error['code']===503,$kind.' MDL timeout maps to REVIEW503');
            $check(!$called,$kind.' blocked metadata never reaches business callback');
            $check($elapsed<2400,$kind.' metadata wait uses configured1s rather than inherited3s');
            $check((int)$timeouts['row_timeout']===7&&(int)$timeouts['metadata_timeout']===3,$kind.' both inherited timeouts restored');
            $check(!$source->inTransaction()&&!$sif->inTransaction()&&$free,$kind.' all transactions and admission released');
            $check(($write['written']??false)===true,$kind.' unrelated SIF writer resumes');
            // A fresh attempt after the blocker is removed must still succeed.
            $result=(new Uc130ReceiptFence($sif,1))('review','synthetic',[1],fn()=> $kind==='web'
                ?(new WebCommercialReadFence($source,1))->run([1],fn()=> 'known-result')
                :(new CommercialRepository($source,'WEB',[],1))->transaction(fn()=> 'known-result'));
            $check($result==='known-result',$kind.' fresh confirmation succeeds after timeout');
            $after=$source->query('SELECT @@SESSION.innodb_lock_wait_timeout AS r,@@SESSION.lock_wait_timeout AS m')->fetch(PDO::FETCH_ASSOC);
            $check((int)$after['r']===7&&(int)$after['m']===3,$kind.' success also restores both inherited limits');
            $businessError=new RuntimeException('Synthetic business rejection',409);$caught=null;
            try{
                (new Uc130ReceiptFence($sif,1))('review','synthetic',[1],fn()=> $kind==='web'
                    ?(new WebCommercialReadFence($source,1))->run([1],fn()=>throw $businessError)
                    :(new CommercialRepository($source,'WEB',[],1))->transaction(fn()=>throw $businessError));
            }catch(Throwable $e){$caught=$e;}
            $check($caught===$businessError,$kind.' callback rejection is preserved exactly');
            $after=$source->query('SELECT @@SESSION.innodb_lock_wait_timeout AS r,@@SESSION.lock_wait_timeout AS m')->fetch(PDO::FETCH_ASSOC);
            $check((int)$after['r']===7&&(int)$after['m']===3,$kind.' callback rejection restores both inherited limits');
            $q=$sif->prepare('SELECT IS_FREE_LOCK(?)');$q->execute([$admission]);
            $check(!$source->inTransaction()&&!$sif->inTransaction()&&(int)$q->fetchColumn()===1,$kind.' rejection releases source/SIF transaction and admission');
            foreach([0,31] as $bad){
                $invalid=null;
                try{if($kind==='web')new WebCommercialReadFence($source,$bad);else new CommercialRepository($source,'WEB',[],$bad);}
                catch(Throwable $e){$invalid=$e;}
                $check($invalid!==null&&$invalid->getCode()===503,$kind.' invalid timeout '.$bad.' refused');
            }
        }
    }
    if(!$observe){
        $silent=new ReviewSilentSetPdo('mysql:host=uc130-fence-review-mysql;dbname='.REVIEW_SCHEMAS[1].';charset=utf8mb4',
            'root',getenv('UC130_FENCE_CONTENTION_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_SILENT]);
        $silent->exec('SET SESSION innodb_lock_wait_timeout=7');$silent->exec('SET SESSION lock_wait_timeout=3');
        $silent->failSetup=true;$called=false;$error=null;
        try{(new WebCommercialReadFence($silent,1))->run([1],function()use(&$called){$called=true;});}
        catch(Throwable $e){$error=$e;}
        $check($error!==null&&$error->getCode()===503,'silent-mode WEB SET false fails closed');
        $check(!$called&&!$silent->inTransaction(),'silent-mode WEB SET false never reaches callback or leaves transaction');
        $saved=$silent->query('SELECT @@SESSION.innodb_lock_wait_timeout AS r,@@SESSION.lock_wait_timeout AS m')->fetch(PDO::FETCH_ASSOC);
        $check((int)$saved['r']===7&&(int)$saved['m']===3,'silent-mode WEB partial setup restores both limits');
        $events=[];
        $result=(new WebCommercialReadFence($silent,1,static function(array $event)use(&$events){$events[]=$event;}))->run([1],function()use($silent){
            $silent->failRestore=true;return 'KNOWN_COMMERCIAL_RESULT';
        });
        $check($result==='KNOWN_COMMERCIAL_RESULT','silent-mode restore false preserves known commercial result');
        $check($events!==[]&&$events[0]['commercial_outcome_known']===true,'silent-mode restore false reports REVIEW with known result');
        $silent->exec('SET SESSION lock_wait_timeout=3');$silent=null;
        foreach([false,true] as $candidate){
            foreach([1,4,12] as $concurrency){
                reviewSetup($candidate);$workers=[];$prefix=$temp.'/w'.(int)$candidate.'-'.$concurrency;
                for($i=1;$i<=$concurrency;$i++)$workers[]=reviewStart(['writer',$prefix.'-'.$i,(string)$i,'12','10000']);
                for($i=1;$i<=$concurrency;$i++)reviewWait($prefix.'-'.$i.'.ready');
                $start=microtime(true);for($i=1;$i<=$concurrency;$i++)file_put_contents($prefix.'-'.$i.'.go','1');
                $all=[];$counts=[];foreach($workers as $worker){$r=reviewFinish($worker);$counts[]=$r['completed'];array_push($all,...$r['latencies_ms']);}
                $seconds=microtime(true)-$start;$db=reviewDb(REVIEW_SCHEMAS[0]);$sum=(int)$db->query('SELECT SUM(NOTE) FROM payment_transaction')->fetchColumn();
                $check($sum===$concurrency*12&&array_unique($counts)===[12],'all writers finish without lost updates, starvation or retry');
                $scenarios[]=['candidate_installed'=>$candidate,'writers'=>$concurrency,'transactions_per_writer'=>12,'intentional_hold_ms'=>10,
                    'completed'=>$sum,'elapsed_ms'=>round($seconds*1000,3),'throughput_per_second'=>round($sum/$seconds,2),'latency'=>reviewStats($all),
                    'per_worker_completed'=>$counts];
            }
        }
        reviewSetup(true);$workers=[];$prefix=$temp.'/mixed';
        for($i=1;$i<=8;$i++)$workers[]=reviewStart(['writer',$prefix.'-'.$i,(string)$i,'12','10000']);
        for($i=9;$i<=10;$i++)$workers[]=reviewStart(['fence',$prefix.'-'.$i,(string)$i,'8','20000']);
        for($i=1;$i<=10;$i++)reviewWait($prefix.'-'.$i.'.ready');
        $start=microtime(true);for($i=1;$i<=10;$i++)file_put_contents($prefix.'-'.$i.'.go','1');$results=[];
        foreach($workers as $worker)$results[]=reviewFinish($worker);$seconds=microtime(true)-$start;
        $writers=[];$fences=[];foreach($results as $r){if($r['kind']==='writer')array_push($writers,...$r['latencies_ms']);else array_push($fences,...$r['latencies_ms']);}
        $check(count($writers)===96&&count($fences)===16,'mixed writers and confirmations all complete without error/retry');
        $check((int)reviewDb(REVIEW_SCHEMAS[0])->query('SELECT SUM(NOTE) FROM payment_transaction')->fetchColumn()===96,'mixed writes committed exactly once');
        $scenarios[]=['candidate_installed'=>true,'writers'=>8,'fences'=>2,'writer_transactions'=>96,'confirmation_callbacks'=>16,
            'writer_hold_ms'=>10,'confirmation_callback_hold_ms'=>20,'elapsed_ms'=>round($seconds*1000,3),'writer_latency'=>reviewStats($writers),
            'confirmation_latency'=>reviewStats($fences),'completed_per_worker'=>array_column($results,'completed')];
    }
    echo json_encode(['suite'=>'UC130 cross-schema wait bounds and contention review','result'=>$observe?'BASELINE_OBSERVATION':'PASS',
        'checks'=>$checks,'php'=>PHP_VERSION,'mysql'=>$root->getAttribute(PDO::ATTR_SERVER_VERSION),'metadata'=>$metadata,'contention'=>$scenarios,
        'scope'=>'actual UC130 fence/triggers and WEB/INTRA adapters; synthetic minimal schemas, independent PHP processes on one disposable MySQL; no fiscal/bank/hosting/load-SLA acceptance',
        'limits'=>['Not a real-host capacity forecast','The global mutex serializes unrelated protected writers by design','Successful bounded workers do not prove fairness under sustained arrivals','Configured waits bound individual lock acquisitions, not the whole distributed request']
    ],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
}finally{
    foreach(REVIEW_SCHEMAS as $schema)$root->exec('DROP DATABASE IF EXISTS '.$schema);
    foreach(glob($temp.'/*')?:[] as $file)unlink($file);rmdir($temp);
}
