<?php
declare(strict_types=1);
/** Actual composition root, synthetic PDO transport only; no DB/hosting. */
require_once __DIR__.'/../uc130/HttpBootstrap.php';
$ownerRoot=getenv('UC130_TEST_OWNER_ROOT');
if(!is_string($ownerRoot)||!is_file($ownerRoot.'/sif/src/autoload.php')){fwrite(STDERR,"Explicit owner source checkout required\n");exit(2);}
require_once $ownerRoot.'/sif/src/autoload.php';
final class Uc130RuntimeResult extends PDOStatement {
    public function __construct(private mixed $value){}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
final class Uc130RuntimePdo extends PDO {
    public function __construct(private string $database,public string $server='aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa'){}
    public function getAttribute(int $attribute):mixed{return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':'8.4.13';}
    public function setAttribute(int $attribute,mixed $value):bool{return true;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        return new Uc130RuntimeResult(match($query){'SELECT DATABASE()'=>$this->database,'SELECT @@server_uuid'=>$this->server,default=>throw new RuntimeException('Unexpected runtime SQL')});
    }
}
$temporary=tempnam(sys_get_temp_dir(),'uc130-owner-runtime-');
file_put_contents($temporary,"<?php return \$GLOBALS['uc130_runtime_fixture'];");
putenv('SIF_ENV=test');putenv('PRISMA_UC130_ENABLED=1');putenv('PRISMA_UC130_RUNTIME_FILE='.$temporary);
$owner=new \Prisma\Sif\Service\RedsysCoursePaymentIntentService(new \Prisma\Sif\Repository\LegacyCourseSnapshotRepository(),
    new \Prisma\Sif\Service\RedsysPaymentIntentService(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new \Prisma\Sif\Domain\UuidGenerator()),new \Prisma\Sif\Service\RedsysDsOrderGenerator());
$reader=new Uc130RuntimePdo('uc130_sif_test');$writer=new Uc130RuntimePdo('uc130_sif_test');
$GLOBALS['uc130_runtime_fixture']=['intranet'=>new Uc130RuntimePdo('uc130_test'),'web'=>new Uc130RuntimePdo('uc130_web_test'),'sif'=>$reader,
    'owner_checkout'=>['sif'=>$writer,'autoload'=>$ownerRoot.'/sif/src/autoload.php','service'=>$owner,'grant_secret'=>str_repeat('synthetic-',5),'terminal'=>'1','pay_base_url'=>'https://pay-test.prisma.cat']];
$identity=['actor'=>'synthetic-staff','authorized'=>true,'role_ids'=>['73']];$checks=0;
$deny=static function(string $code)use(&$checks,$identity):void{try{Uc130HttpBootstrap::runtime($identity);}catch(RuntimeException $error){if($error->getMessage()!==$code)throw $error;++$checks;return;}throw new RuntimeException('Expected '.$code);};
try {
    if(!Uc130HttpBootstrap::runtime($identity)['checkout'] instanceof \Prisma\Intranet\Uc130\CommercialOwnerCheckout)throw new RuntimeException('Missing concrete owner bridge');++$checks;
    $writer->server='bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';$deny('UC130_SIF_AUTHORITY_MISMATCH');
    $writer->server='';$deny('UC130_SIF_AUTHORITY_MISMATCH');$writer->server=$reader->server;
    $GLOBALS['uc130_runtime_fixture']['owner_checkout']['sif']=$reader;$deny('UC130_OWNER_UNAVAILABLE');
    $GLOBALS['uc130_runtime_fixture']['owner_checkout']['sif']=$writer;
    $GLOBALS['uc130_runtime_fixture']['owner_checkout']['pay_base_url']='https://pay.prisma.cat';$deny('UC130_OWNER_UNAVAILABLE');
    echo "UC130 owner runtime: $checks PASS (actual composition, synthetic PDO transport; no hosting)\n";
} finally {unlink($temporary);}
