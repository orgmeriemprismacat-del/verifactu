<?php
declare(strict_types=1);
/** Local synthetic INTRA/WEB only. Tests retain the academic row on failures. */
require_once __DIR__.'/../uc130/Uc107CommercialAssociation.php';
use Prisma\Intranet\Uc130\{CommercialService,CommercialRepository,CommercialSources,CommercialValue,Uc130Error,Uc107CommercialAssociation};
if (getenv('UC130_ASSOCIATION_TEST')!=='1' || getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql') {
    fwrite(STDERR,"Explicit local association fixture opt-in required\n");exit(2);
}
function db(string $name=''):PDO {
    return new PDO('mysql:host=uc130-test-mysql;'.($name!==''?'dbname='.$name.';':'').'charset=utf8mb4','root',getenv('UC130_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
final class AssociationSources implements CommercialSources
{
    public bool $failNewTariff=false;public string $coverageState='EDITABLE';
    public function assertCompanyAccess(string $actor,string $company):void {if($actor!=='staff'||$company!=='FIXTURE')throw new Uc130Error('FORBIDDEN',403);}
    public function companies(string $actor,string $query):array {return [['company_reference'=>'FIXTURE','label'=>'Fixture']];}
    public function enrollments(string $actor,string $company,string $query):array {
        $this->assertCompanyAccess($actor,$company);$id=(int)$query;return in_array($id,[1,2,3,4],true)?[['id_insc'=>$id]]:[];
    }
    public function quote(string $actor,string $company,array $ids,array $agreements):array {
        $this->assertCompanyAccess($actor,$company);
        if($this->failNewTariff&&in_array(2,$ids,true))throw new Uc130Error('UC130_TARIFF_UNAVAILABLE',503);
        $lines=[];foreach($ids as $id)$lines[]=['id_insc'=>$id,'display_name'=>'Academic '.$id,'course_edition'=>'Fixture','source_reference'=>'fixture','tariff_version'=>'1','current_cents'=>8000,'candidate_cents'=>8000,'price_basis'=>'tariff','fiscal_coverage'=>'none'];
        return ['lines'=>$lines,'source_hash'=>CommercialValue::hash($ids)];
    }
    public function coverage(string $actor,string $company,array $ids,bool $locked):array {$state=$locked?'LOCKED':$this->coverageState;return ['state'=>$state,'can_edit'=>$state==='EDITABLE','reason'=>$state];}
    public function withConfirmationFence(string $actor,string $company,array $ids,callable $work):mixed {return $work();}
}
function components():array {$i=db('uc130_association_test');$w=db('uc130_association_web_test');$s=new AssociationSources();$c=new CommercialService(new CommercialRepository($i),$s);return [$i,$w,$s,$c,new Uc107CommercialAssociation($i,$w,$c,$s)];}
if(($argv[1]??'')==='worker') {
    [$i,$w,$s,$c,$a]=components();$input=json_decode(base64_decode($argv[2]),true,32,JSON_THROW_ON_ERROR);
    try {echo json_encode($a->journal('staff',$input['group_id'],$input['request_id'],'association_register'),JSON_THROW_ON_ERROR);}
    catch(Throwable $e){fwrite(STDERR,$e->getMessage());exit(1);}exit;
}
$root=db();foreach(['uc130_association_test','uc130_association_web_test'] as $name){$root->exec('DROP DATABASE IF EXISTS '.$name);$root->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4');}
try {
    [$i,$w,$sources,$commercial,$association]=components();
    foreach(['uc130_commercial_groups_mysql8.sql','uc130_uc107_association_mysql8.sql'] as $file){
        $sql=preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/../database/schema-candidates/'.$file));
        foreach(explode(';',$sql) as $statement)if(preg_match('/\bCREATE TABLE\b/',$statement))$i->exec($statement);
    }
    $w->exec(file_get_contents(__DIR__.'/../../web/database/migrations/2026_10_16_uc107_enrollment_receipt.sql'));
    $ddl=file_get_contents(__DIR__.'/../../web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql');
    if(!preg_match('/CREATE TABLE `inscripcions`\s*\([\s\S]*?\) ENGINE=[^;]+;/',$ddl,$match))throw new RuntimeException('Exact academic schema missing');$w->exec($match[0]);
    $seed=static function(string $table,array $values)use($w):void {
        foreach($w->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $col){
            if(array_key_exists($col['Field'],$values)||$col['Null']==='YES'||$col['Default']!==null||str_contains($col['Extra'],'auto_increment'))continue;
            $values[$col['Field']]=preg_match('/int|decimal|float|double/',$col['Type'])?0:(preg_match('/timestamp|datetime/',$col['Type'])?'2026-01-01 00:00:00':(preg_match('/date/',$col['Type'])?'2026-01-01':'x'));
        }
        $w->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',array_keys($values)).'`) VALUES ('.implode(',',array_fill(0,count($values),'?')).')')->execute(array_values($values));
    };
    foreach([1,2,3,4] as $id)$seed('inscripcions',['ID'=>$id,'IDPAG'=>10+$id,'NOM'=>'Academic '.$id,'COGNOMS'=>'Fixture','INSC CURS'=>'1']);
    foreach([2,3,4] as $id)$seed('uc107_enrollment_receipt',['REQUEST_HASH'=>hash('sha256','uc107-'.$id),'ACADEMIC_KEY'=>'fixture-'.$id,'PAYLOAD_HASH'=>hash('sha256','payload-'.$id),'CHANNEL'=>'CURS','STATUS'=>$id===3?'ID_RESERVED':'COMMITTED','ID_INSC'=>$id,'IDPAG'=>10+$id,'RETURN_TOKEN'=>'SYNTHETIC-SECRET-TOKEN']);
    $checks=0;$check=static function(bool $ok,string $name)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('FAIL '.$name);};
    $reject=static function(callable $call,int $status,string $name)use($check):void{try{$call();$check(false,$name);}catch(Throwable $e){$check($e->getCode()===$status,$name.' status='.$e->getCode());}};
    $d=$commercial->create('staff',['company_reference'=>'FIXTURE','label'=>'Association fixture','enrollment_ids'=>[1],'request_id'=>'create']);
    $d=$commercial->confirm('staff',['group_id'=>$d['group']['group_id'],'group_version'=>0,'draft_version'=>1,'payload_hash'=>$d['draft']['payload_hash'],'request_id'=>'confirm']);$group=$d['group']['group_id'];
    $registered=$association->register('staff',['group_id'=>$group,'enrollment_id'=>2,'request_id'=>'register-2']);$row=$registered['association'];
    $check($row['state']==='READY'&&!$row['effective'],'committed academic receipt captured before association');
    $check($commercial->detail('staff',$group)['group']['members'][0]['id_insc']===1,'register does not add effective member');
    $audits=(int)$i->query('SELECT COUNT(*) FROM uc130_audit_event')->fetchColumn();
    $check($association->register('staff',['group_id'=>$group,'enrollment_id'=>2,'request_id'=>'register-2'])==$registered,'registration replay exact');
    $check((int)$i->query('SELECT COUNT(*) FROM uc130_audit_event')->fetchColumn()===$audits,'registration replay no duplicated audit');
    $reject(fn()=>$association->register('staff',['group_id'=>$group,'enrollment_id'=>4,'request_id'=>'register-2']),409,'registration key payload conflict');
    $reject(fn()=>$association->register('staff',['group_id'=>$group,'enrollment_id'=>1,'request_id'=>'legacy']),503,'UC107 return requires receipt but ordinary enrollment already worked');
    $reject(fn()=>$association->register('staff',['group_id'=>$group,'enrollment_id'=>3,'request_id'=>'incomplete']),503,'reserved not committed receipt rejected');
    $sources->failNewTariff=true;
    $resume=['group_id'=>$group,'association_id'=>$row['association_id'],'group_version'=>1,'draft_version'=>0,'request_id'=>'resume-failed'];
    $reject(fn()=>$association->resume('staff',$resume),503,'academic creation survives commercial tariff failure');
    $pending=$association->pending('staff',$group)['associations'];$check($pending[0]['state']==='REVIEW','failed association durable REVIEW');
    $check((int)$w->query('SELECT IDPAG FROM inscripcions WHERE ID=2')->fetchColumn()===12,'academic IDPAG retained without rollback');
    $check($association->journal('staff',$group,'resume-failed','association_resume')['state']==='REVIEW','failed commercial journal not reported committed');
    $check($association->journal('staff',$group,'register-2','association_register')['state']==='COMMITTED','older registration request remains recoverable');
    $sources->failNewTariff=false;$resume['request_id']='resume-success';$result=$association->resume('staff',$resume);
    $check($result['association']['state']==='STAGED'&&!$result['association']['effective'],'resume stages existing ID only');
    $check($result['detail']['draft']['enrollment_ids']===[1,2]&&count($result['detail']['group']['members'])===1,'joint proposal retains effective membership');
    $audits=(int)$i->query('SELECT COUNT(*) FROM uc130_audit_event')->fetchColumn();$association->resume('staff',$resume);
    $check((int)$i->query('SELECT COUNT(*) FROM uc130_audit_event')->fetchColumn()===$audits,'successful resume replay no duplicate audit');
    $reject(fn()=>$association->resume('staff',array_merge($resume,['group_version'=>9])),409,'resume key payload conflict');
    $check($association->journal('staff',$group,'resume-success','association_resume')['state']==='COMMITTED','resume journal committed');
    $check(!str_contains(json_encode($result),'SYNTHETIC-SECRET-TOKEN')&&!str_contains(json_encode($result),'uc107_request_hash'),'no confirmation bearer or internal receipt hashes returned');
    $current=$result['detail'];
    $commercial->discard('staff',['group_id'=>$group,'group_version'=>1,'draft_version'=>$current['draft']['draft_version'],'request_id'=>'discard-association']);
    $check(!$association->pending('staff',$group)['associations'][0]['effective'],'discarded proposal does not cancel academic enrollment or make it effective');
    $result=$association->resume('staff',array_merge($resume,['request_id'=>'resume-after-discard','draft_version'=>0]));
    $check($result['detail']['draft']['enrollment_ids']===[1,2],'discarded association can resume same academic ID');
    $check($association->journal('staff',$group,'resume-success','association_resume')['state']==='COMMITTED','older successful request remains recoverable after a later resume');
    // Simulate the precise crash window: academic COMMITTED, durable association
    // claim, commercial stage committed, then process exits before marking STAGED.
    $w->exec("UPDATE uc107_enrollment_receipt SET STATUS='COMMITTED' WHERE ID_INSC=3");
    $three=$association->register('staff',['group_id'=>$group,'enrollment_id'=>3,'request_id'=>'register-3'])['association'];
    $client='resume-unknown';$stageKey='uc107-assoc-'.hash('sha256',$three['association_id'].':'.$client);
    $current=$commercial->detail('staff',$group);
    $stage=['group_id'=>$group,'draft_id'=>$current['draft']['draft_id'],'group_version'=>1,'draft_version'=>$current['draft']['draft_version'],'enrollment_ids'=>[1,2,3],'request_id'=>$stageKey];
    $clientHash=CommercialValue::hash(['group_id'=>$group,'association_id'=>$three['association_id'],'group_version'=>1,'draft_version'=>$current['draft']['draft_version'],'draft_id'=>$current['draft']['draft_id']]);
    $i->prepare("UPDATE uc130_uc107_association SET state='STAGING',last_client_request_id=?,last_stage_request_id=?,last_stage_payload_hash=? WHERE association_id=?")->execute([$client,$stageKey,CommercialValue::hash($stage),$three['association_id']]);
    $i->prepare("INSERT INTO uc130_audit_event (group_id,actor,event_type,commercial_version,details,request_id) VALUES (?,'staff','UC107_ASSOCIATION_STAGE_REQUESTED',1,?,?)")->execute([$group,CommercialValue::json(['association_id'=>$three['association_id'],'action'=>'association_resume','payload_hash'=>$clientHash,'stage_request_id'=>$stageKey]),$client]);
    $commercial->stage('staff',$stage);
    $recovered=$association->journal('staff',$group,$client,'association_resume');
    $check($recovered['state']==='COMMITTED'&&$recovered['result']['association']['state']==='STAGED','recover unknown stage commit through original durable commercial request');
    $check($recovered['result']['detail']['draft']['enrollment_ids']===[1,2,3],'recovery does not create duplicate enrollment or proposal member');
    $check((int)$w->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn()===4,'academic row count unchanged by recovery');
    $result['detail']=$recovered['result']['detail'];
    $d=$result['detail'];$d=$commercial->confirm('staff',['group_id'=>$group,'group_version'=>1,'draft_version'=>$d['draft']['draft_version'],'payload_hash'=>$d['draft']['payload_hash'],'request_id'=>'confirm-association']);
    $check($association->pending('staff',$group)['associations'][0]['effective'],'commercial confirmation makes association effective');
    $four=$association->register('staff',['group_id'=>$group,'enrollment_id'=>4,'request_id'=>'register-4'])['association'];$sources->coverageState='LOCKED';
    $reject(fn()=>$association->resume('staff',['group_id'=>$group,'association_id'=>$four['association_id'],'group_version'=>2,'draft_version'=>0,'request_id'=>'paid-group']),409,'paid group rejects resumed association');
    $check((int)$w->query('SELECT COUNT(*) FROM inscripcions WHERE ID=4')->fetchColumn()===1,'paid commercial rejection never cancels academic enrollment');
    $reject(fn()=>$association->pending('intruder',$group),403,'association list remains company authorized');
    $check($association->journal('staff',$group,'not-started','association_resume')['state']==='NOT_FOUND','unknown association request no false success');
    // Group-level workflow lock prevents journal NOT_FOUND while original code
    // has claimed or is about to commit its association/audit transaction.
    $guard=db('uc130_association_test');$key='uc130-assoc:'.substr(hash('sha256',$group),0,48);$q=$guard->prepare('SELECT GET_LOCK(?,0)');$q->execute([$key]);$check((int)$q->fetchColumn()===1,'test owns local workflow lock');
    $proc=proc_open([PHP_BINARY,__FILE__,'worker',base64_encode(json_encode(['group_id'=>$group,'request_id'=>'register-2']))],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);usleep(150000);
    $check(proc_get_status($proc)['running'],'journal waits behind in-flight association workflow');$q=$guard->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$key]);
    $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);$check($exit===0&&json_decode($output,true)['state']==='COMMITTED','waiting journal observes durable outcome '.$error);
    echo json_encode(['passed'=>$checks,'failed'=>0,'scope'=>'real UC130 repository/service and receipt/journal MySQL8; synthetic sources/fence; no academic or fiscal writes by association class'],JSON_PRETTY_PRINT)."\n";
} finally {
    foreach(['uc130_association_test','uc130_association_web_test'] as $name)$root->exec('DROP DATABASE IF EXISTS '.$name);
}
