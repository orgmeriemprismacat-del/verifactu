<?php
declare(strict_types=1);
require_once __DIR__.'/../../sif/src/autoload.php';

use Prisma\Sif\Service\TransitionalBusinessRuntime as Runtime;
use Prisma\Sif\Service\Fac044IndividualCancellationRectification as Fiscal;
use Prisma\Sif\Exception\SifException;

// Synthetic connection metadata and audit rows. No live PRE credentials or database.
final class CancellationPreStatement extends PDOStatement {
    public function __construct(private mixed $value,private ?Closure $executeQuery=null) {}
    public function execute(?array $params=null):bool {
        if ($this->executeQuery) $this->value=($this->executeQuery)($params);
        return true;
    }
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [[$this->value]];}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->value;}
}
final class CancellationPreDb extends PDO {
    public bool $locked=true;
    public string $server='fixture';
    public string $caseEnvironment='DEVELOPMENT';
    public function __construct(public string $schema,public int $session){}
    public function inTransaction():bool{return $this->locked;}
    public function getAttribute(int $attribute):mixed {
        return match($attribute) {
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,PDO::ATTR_DRIVER_NAME=>'mysql'
        };
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if ($query!=='SELECT DATABASE()') throw new LogicException($query);
        return new CancellationPreStatement($this->schema);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if (str_contains($query,'FROM sif_audit_event') && str_contains($query,'SOURCE_ENVIRONMENT = ?')) {
            return new CancellationPreStatement(false,function(array $params) {
                if ($params!==['operator',$this->caseEnvironment,Fiscal::operationKey('CANCEL-'.str_repeat('a',32))]) return false;
                return ['RESOURCE_ID'=>'case','ACTOR_ID'=>'operator','SOURCE_ENVIRONMENT'=>$this->caseEnvironment,
                    'CHANGESET_JSON'=>json_encode(['schema_version'=>1,'case'=>['case_uuid'=>'case',
                        'actor_id'=>'operator','environment'=>$this->caseEnvironment]])];
            });
        }
        return new CancellationPreStatement(match($query) {
            'SELECT CONNECTION_ID()'=>$this->session,'SELECT @@server_uuid'=>$this->server
        });
    }
}
function checkPaidPre(bool $ok):void {if (!$ok) throw new LogicException('Invalid cancellation PRE scope');}
$sif=new CancellationPreDb('sif_pre',1);
$web=new CancellationPreDb('web_pre',2);
$settings=['SIF_ENV'=>'preproduction','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_CANCELLATION_2008_PAID'=>'1','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED'=>'1'];
$old=[];
foreach ($settings as $key=>$value) {$old[$key]=getenv($key);putenv("$key=$value");}
try {
    Runtime::assertIndividualEvidence($sif,$web);
    $request='CANCEL-'.str_repeat('a',32);
    checkPaidPre(!Fiscal::intentLocked($sif,'operator',$request));
    $sif->caseEnvironment='PREPRODUCTION';
    checkPaidPre(Fiscal::intentLocked($sif,'operator',$request));
    checkPaidPre(!Fiscal::intentLocked($sif,'other',$request));
    foreach ($settings as $key=>$value) {
        putenv($key.'='.($key==='SIF_ENV'?'production':(int)!$value));
        checkPaidPre(!Runtime::paidIndividualPre());
        putenv("$key=$value");
    }
    foreach ([[$sif,'schema','sif_dev'],[$web,'schema','web_dev'],[$web,'server','other'],
        [$web,'session',1],[$web,'locked',false],[$sif,'locked',false]] as [$db,$property,$invalid]) {
        $valid=$db->$property;$db->$property=$invalid;
        try {Runtime::assertIndividualEvidence($sif,$web);throw new LogicException('Mixed scope accepted');}
        catch (SifException) {} finally {$db->$property=$valid;}
    }
    echo "PASS PRE paid cancellation environment, audit ownership and session isolation\n";
} finally {
    foreach ($old as $key=>$value) putenv($value===false?$key:"$key=$value");
}
