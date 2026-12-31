<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/IntranetIdentityEnvironment.php';
require dirname(__DIR__).'/app/TransitionalDedicatedWebWriter.php';
function deny(callable $fn):void{try{$fn();}catch(RuntimeException){return;}throw new LogicException('Unexpected acceptance');}
putenv('SIF_ENV=production');
putenv('SIF_LEGACY_DB_USER=synthetic_reader');putenv('SIF_LEGACY_DB_PASSWORD=synthetic_reader_secret');
putenv('SIF_LEGACY_HISTORY_DB_DSN=mysql:host=fixture.invalid;dbname=gestio');
putenv('SIF_LEGACY_HISTORY_DB_USER=synthetic_history');putenv('SIF_LEGACY_HISTORY_DB_PASSWORD=synthetic_history_secret');
$settings=new ReflectionMethod(IntranetIdentityEnvironment::class,'settings');
foreach (['gestio','web'] as $name) {
    putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture.invalid;dbname='.$name);
    putenv('INTRA_LEGACY_WEB_DB_NAME='.$name);
    if(TransitionalDedicatedWebWriter::schema()!==$name || $settings->invoke(null,'SIF_LEGACY_DB')['database']!==$name
        || $settings->invoke(null,'SIF_LEGACY_HISTORY_DB')['database']!=='gestio')throw new LogicException('WEB/history role mismatch');
    putenv('INTRA_LEGACY_WEB_DB_NAME='.($name==='web'?'gestio':'web'));
    deny(fn()=>TransitionalDedicatedWebWriter::schema());
}
putenv('INTRA_LEGACY_WEB_DB_NAME');
foreach (['gestio_dev','web_pre','factures','web;dbname=gestio',''] as $bad){
    putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture.invalid;dbname='.$bad);
    deny(fn()=>TransitionalDedicatedWebWriter::schema());
}
putenv('SIF_LEGACY_DB_DSN');
putenv('INTRA_LEGACY_WEB_DB_NAME=web');
foreach (['HOST'=>'fixture.invalid','USER'=>'synthetic_legacy','PASSWORD'=>'synthetic_legacy_secret'] as $k=>$v)putenv('INTRA_LEGACY_WEB_DB_'.$k.'='.$v);
if(TransitionalDedicatedWebWriter::schema()!=='web')throw new LogicException('Legacy runtime target ignored');
echo "INTRA WEB/history runtime separation PASS (no DB)\n";
