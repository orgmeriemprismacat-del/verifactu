<?php
declare(strict_types=1);
require_once __DIR__.'/model.php';
require_once __DIR__.'/adapters.php';
function lotSave(string $file,array $s):void{
    $tmp=tempnam(dirname($file),'lot-');
    $bytes=json_encode($s,JSON_THROW_ON_ERROR);
    lotAssert(file_put_contents($tmp,$bytes)===strlen($bytes)&&rename($tmp,$file),'STATE');
}
function lotStep(array $c,array &$s,string $action,string $confirm,callable $save,callable $execute):void{
    if($action==='recover'){
        // A crash after COMMIT but before saving the cursor is uncertain.
        // Re-run the exact same scoped unit read-only, not an automatic retry.
        // Unowned/mismatched rows still fail; committed document jobs verify
        // their canonical ledgers. Re-arming requires a separate operator action.
        lotAssert($c['environment']==='production'&&in_array($c['scope'],['INITIAL_WEB','INITIAL_DOCUMENTS'],true)
            &&$s['busy']==='write'&&!$s['auto']&&!$s['armed']
            &&hash_equals('REVISAR '.substr($s['plan'],0,12),$confirm),'RECOVERY_CONFIRM');
        $g=lotCurrent($c,$s);
        $r=$execute($c,$s,$g,false);
        lotAssert($r['n']===$g['limit'],'COUNT_CHANGED');
        $s['receipt']=$r['receipt'];$s['until']=$r['time']+1800;$s['phase']='apply';
        $s['busy']=false;$s['auto']=$s['armed']=false;unset($s['approval']);
        return;
    }
    lotAssert(!$s['busy']&&$s['phase']!=='finished','STOPPED');
    if($action==='pause'){
        $s['auto']=$s['armed']=false;return;
    }
    if($action==='cron'&&!$s['auto'])return;
    if($c['scope']==='CHECK'){
        lotAssert(in_array($action,['preview','survey','cron'],true),'CHECK_ONLY');
        if($action==='survey'){$s['auto']='check';return;}
        $action='preview';
    }
    if($action==='survey'){
        lotAssert(!in_array($c['scope'],['INITIAL_WEB','INITIAL_DOCUMENTS'],true),'INITIAL_ORDERED_PREVIEW');
        lotAssert(!$s['armed']&&!$s['auto']&&$s['phase']==='apply'&&($s['survey']['done']??0)<$s['total'],'SURVEY');
        $s['auto']='survey';return;
    }
    if($action==='cron'&&$s['auto']==='survey')$action='sample';
    if(in_array($action,['arm','armCron'],true)){
        lotAssert(!$s['auto']&&!$s['armed']&&$s['phase']==='apply'&&$s['until']>time()&&lotPermit($c,$s)
            &&hash_equals('APLICAR '.$c['environment'].' '.substr($s['plan'],0,12),$confirm),'APPROVAL');
        $s['armed']=true;$s['approval']=lotId($c['permit']);$s['auto']=$action==='armCron';return;
    }
    if($action==='sample'){
        lotAssert(!in_array($c['scope'],['INITIAL_WEB','INITIAL_DOCUMENTS'],true)&&!$s['armed']&&$s['phase']==='apply','SAMPLE');
        // Recórrer només previsualitzacions. No canvia el cursor d'aplicació.
        $s['survey']=$s['survey']??array_intersect_key($s,array_flip(['index','offset','after','completed','done','phase','receipt','until']));
        $s['survey']['phase']='preview';
        lotAssert($s['survey']['done']<$s['total'],'END_SURVEY');
        $cursor=$s['survey']+$s;
    }else{
        lotAssert(in_array($action,['preview','next','cron'],true),'ACTION');
        if($action==='preview')lotAssert(!$s['armed']&&(!$s['auto']||$c['scope']==='CHECK'),'ARMED');
        else lotAssert($s['armed']&&lotPermit($c,$s)&&$s['approval']===lotId($c['permit']),'PERMIT');
        $cursor=$s;
    }
    $g=lotCurrent($c,$cursor);
    $write=in_array($action,['next','cron'],true)&&$s['phase']==='apply'&&$s['until']>time();
    $s['busy']=$write?'write':'read';$save($s);
    $start=hrtime(true);
    $r=$execute($c,$cursor,$g,$write);
    lotAssert($r['n']===$g['limit'],'COUNT_CHANGED');
    lotStats($s,$g['class'],$write?'apply':'preview',max(0.000001,(hrtime(true)-$start)/1e9));
    if($write||$c['scope']==='CHECK')lotNext($s,$g,$r);
    elseif($action==='sample'){
        $survey=$s['survey']+$s;lotNext($survey,$g,$r);
        $s['survey']=array_intersect_key($survey,$s['survey']);
        if($survey['phase']==='finished')$s['auto']=false;
    }else{
        $s['receipt']=$r['receipt'];$s['until']=$r['time']+1800;$s['phase']='apply';
        unset($s['survey']);
    }
    $s['busy']=false;
}
/** A future authorized PROD cron can do several transitions, never several
 * unjournalled writes. Soft wall budget: a single unit must finish atomically. */
function lotCronCycle(array $c,array &$s,callable $save,callable $execute):void{
    $start=hrtime(true);
    for($i=0;$i<lotCronCap($c);$i++){
        if(!$s['auto']||$s['phase']==='finished'||($i>0&&(hrtime(true)-$start)/1e9>=12))break;
        $s['rev']++;
        lotStep($c,$s,'cron','',$save,$execute);
        unset($s['error']);$save($s);
    }
}
function lotControl(array $c,string $action,string $ticket='',string $confirm=''):array{
    lotValidate($c);
    $dir=realpath($c['state']);
    lotAssert($dir&&$dir===$c['state']&&!(fileperms($dir)&0077),'PRIVATE');
    $lock=fopen($dir.'/migration.lock','c');
    lotAssert($lock&&flock($lock,LOCK_EX|LOCK_NB),'LOCKED');
    try{
        $file=$dir.'/'.lotId([$c['environment'],$c['run']]).'.json';
        $s=is_file($file)?json_decode(file_get_contents($file),true,128,JSON_THROW_ON_ERROR):[];
        if($action==='status'||($action==='cron'&&empty($s['auto'])))return $s;
        if($action!=='cron')lotAssert(hash_equals(lotId([$s['plan']??null,$s['rev']??null]),$ticket),'STALE');
        $v=lotVersion($c);
        if($action==='inventory'){
            lotAssert(!$s,'ALREADY_EXISTS');
            $s=lotInit($c,lotInventory($c),$v);
        }else{
            lotAssert($s&&$s['version']===$v,'VERSION');
            if($s['busy']==='read'){
                $s['auto']=$s['armed']=$s['busy']=false;
                if($action==='cron'){
                    $s['error']='REVIEW';lotSave($file,$s);return $s;
                }
            }
            if($s['busy']==='write'&&($s['auto']||$s['armed'])){
                $s['auto']=$s['armed']=false;unset($s['approval']);lotSave($file,$s);
                if($action==='cron')return $s;
            }
            try{
                if($action==='cron')lotCronCycle($c,$s,fn($x)=>lotSave($file,$x),'lotExecute');
                else{$s['rev']++;lotStep($c,$s,$action,$confirm,fn($x)=>lotSave($file,$x),'lotExecute');}
            }catch(Throwable $e){
                $s['auto']=$s['armed']=false;
                if($s['busy']==='read')$s['busy']=false;
                $s['error']=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BLOCKED';
                lotSave($file,$s);throw $e;
            }
        }
        unset($s['error']);lotSave($file,$s);
        return $s;
    }finally{fclose($lock);}
}

