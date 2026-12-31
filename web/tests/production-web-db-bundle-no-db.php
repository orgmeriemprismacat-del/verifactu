<?php
declare(strict_types=1);
// Synthetic config selectors only, no connection or production access.
require_once dirname(__DIR__).'/app/inc/WebRuntimeSecrets.php';
require_once dirname(__DIR__).'/app/inc/WebDatabaseConfig.php';
function check(bool $ok,string $label):void {if(!$ok)throw new LogicException($label);}
function reject(callable $fn):void {try{$fn();}catch(RuntimeException){return;}throw new LogicException('Unexpected acceptance');}
$select=new ReflectionMethod(WebRuntimeSecrets::class,'selectProductionDatabaseBundle');
$keys=['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT'];
$missing=array_fill_keys($keys,false);
$web=['WEB_DB_NAME'=>'web','WEB_DB_HOST'=>'fixture.invalid','WEB_DB_USER'=>'synthetic','WEB_DB_PASSWORD'=>'synthetic-password','WEB_DB_PORT'=>'3306'];
foreach(['web','gestio'] as $name){
    $fixture=array_replace($web,['WEB_DB_NAME'=>$name]);
    check($select->invoke(null,$fixture,$missing,$missing)===$fixture,'private source');
    check($select->invoke(null,[],$fixture,$fixture)===$fixture,'process source');
    check($select->invoke(null,$fixture,array_replace($missing,['WEB_DB_NAME'=>$name]),$missing)===$fixture,'matching partial corroboration');
    reject(fn()=>$select->invoke(null,$fixture,array_replace($missing,['WEB_DB_NAME'=>$name==='web'?'gestio':'web']),$missing));
    reject(fn()=>$select->invoke(null,$fixture,array_replace($fixture,['WEB_DB_PASSWORD'=>'other']),$missing));
}
$partial=$web;unset($partial['WEB_DB_PASSWORD']);
reject(fn()=>$select->invoke(null,$partial,array_replace($missing,['WEB_DB_PASSWORD'=>'synthetic-password']),$missing));
foreach(['web_dev','web_pre','factures'] as $bad)reject(fn()=>$select->invoke(null,array_replace($web,['WEB_DB_NAME'=>$bad]),$missing,$missing));
reject(fn()=>$select->invoke(null,array_replace($web,['WEB_DB_HOST'=>'p:fixture.invalid']),$missing,$missing));
reject(fn()=>$select->invoke(null,array_replace($web,['WEB_DB_PORT'=>'0']),$missing,$missing));
reject(fn()=>$select->invoke(null,$web,$missing,array_replace($web,['WEB_DB_PASSWORD'=>''])));
check($select->invoke(null,$web,array_replace($web,['WEB_DB_PASSWORD'=>'']),$web)===$web,'matching complete source survives SAPI mask');
check($select->invoke(null,[],$missing,$missing)===null,'no config must not invent account');
foreach ($keys as $key) putenv($key);
putenv('SIF_ENV=production');
foreach($web as $key=>$value)putenv($key.'='.$value);
check(WebDatabaseConfig::read()['name']==='web','production external config');
putenv('WEB_DB_PASSWORD=');reject(fn()=>WebDatabaseConfig::read());
echo "PROD WEB coherent runtime bundle PASS (no DB)\n";
