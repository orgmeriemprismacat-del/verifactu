<?php
declare(strict_types=1);
// Only synthetic runtime values and fake PDO. No DB, calls to services, or mutations.
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__).'/config/SifDatabaseCredentialBoundary.php';
require dirname(__DIR__).'/config/TransitionalDedicatedWebWriter.php';

use Prisma\Sif\Service\TransitionalBusinessRuntime as Business;
use Prisma\Sif\Service\TransitionalCronEnvironment as Cron;
use Prisma\Sif\Database\TransitionalWebGrantBoundary as Grants;
use Prisma\Sif\Http\PayCheckoutWebDatabaseEnvironment as Bridge;

$count=0;
function check(bool $ok,string $label):void {global $count;if(!$ok)throw new RuntimeException($label);++$count;}
function deny(callable $fn,string $label):void {try{$fn();}catch(Throwable){check(true,$label);return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
class RuntimeSchemaStatement extends PDOStatement {
    public function __construct(private string $schema){}
    public function fetchColumn(int $column=0):mixed{return $this->schema;}
}
class RuntimeSchemaPdo extends PDO {
    public function __construct(private string $schema){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if($query!=='SELECT DATABASE()')throw new LogicException('Unexpected query');
        return new RuntimeSchemaStatement($this->schema);
    }
}
putenv('SIF_ENV=production');
foreach (['gestio','web'] as $schema) {
    $other=$schema==='web'?'gestio':'web';
    $dsn='mysql:host=fixture.invalid;dbname='.$schema.';charset=utf8mb4';
    putenv('SIF_LEGACY_DB_DSN='.$dsn);
    $cfg=['env'=>'production','legacy_db'=>['dsn'=>$dsn]];
    check(SifDatabaseCredentialBoundary::configuredDatabase($cfg,'legacy_db')===$schema,'configured target');
    check(Business::schema('web')===$schema && Cron::expectedSchema('web')===$schema
        && TransitionalDedicatedWebWriter::schema()===$schema,'common runtime target');
    Business::assertDatabase(new RuntimeSchemaPdo($schema),'web');
    deny(fn()=>Business::assertDatabase(new RuntimeSchemaPdo($other),'web'),'reject other PROD target');
    Cron::assertConnectedDatabases(new RuntimeSchemaPdo('factures'),new RuntimeSchemaPdo($schema));
    deny(fn()=>Cron::assertConnectedDatabases(new RuntimeSchemaPdo('factures'),new RuntimeSchemaPdo($other)),'cron reject other target');
    $grants=['GRANT USAGE ON *.* TO `x`@`localhost`','GRANT SELECT ON `'.$schema.'`.* TO `x`@`localhost`'];
    Grants::assertGrants($grants,$schema,'reader');
    deny(fn()=>Grants::assertGrants($grants,$other,'reader'),'reject grants for wrong commercial schema');
    foreach (['HOST'=>'fixture.invalid','NAME'=>$other,'USER'=>'synthetic','PASSWORD'=>'synthetic'] as $key=>$v) {
        putenv('WEB_DB_'.$key);putenv('SIF_PAY_WEB_DB_'.$key.'='.$v);
    }
    deny(fn()=>Bridge::apply(),'PAY aliases cannot disagree with SIF reader');
    putenv('SIF_PAY_WEB_DB_NAME='.$schema);Bridge::apply();
    check(getenv('WEB_DB_NAME')===$schema,'matching PAY alias');
    foreach (['HOST','NAME','USER','PASSWORD'] as $key) putenv('SIF_PAY_WEB_DB_'.$key);
    putenv('WEB_DB_NAME='.$other);
    deny(fn()=>Bridge::apply(),'external PAY runtime cannot disagree');
    putenv('WEB_DB_NAME='.$schema);Bridge::apply();
}
foreach (['','mysql:host=x;dbname=gestio_dev','mysql:host=x;dbname=web_pre','mysql:host=x;dbname=web;dbname=gestio',
    'mysql:host=x;dbname=;dbname=web','sqlite::memory:'] as $bad) {
    putenv('SIF_LEGACY_DB_DSN='.$bad);
    deny(fn()=>Business::schema('web'),'invalid production runtime');
}
putenv('SIF_LEGACY_DB_DSN');
deny(fn()=>Cron::expectedSchema('web'),'missing runtime never defaults to gestio');
foreach (['development'=>'web_dev','preproduction'=>'web_pre'] as $env=>$schema) {
    putenv('SIF_ENV='.$env);check(Business::schema('web')===$schema,'environment isolation');
    deny(fn()=>SifDatabaseCredentialBoundary::configuredDatabase(['env'=>$env,'legacy_db'=>['dsn'=>'mysql:host=x;dbname=web']],'legacy_db'),'PROD target denied outside PROD');
}
echo "Runtime commercial schema: $count checks PASS (no DB)\n";
