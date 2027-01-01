<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/autoload.php';
use Prisma\Sif\Database\TransitionalWebGrantBoundary as Boundary;
class NoVariablePdo extends PDO {
    public int $calls=0;
    public function __construct(){}
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {
        ++$this->calls;
        throw new RuntimeException('unexpected variable query');
    }
}
$count=0;
function check(bool $ok):void{global $count;if(!$ok)throw new RuntimeException('Assertion '.($count+1));++$count;}
$mode=new ReflectionMethod(Boundary::class,'literalSchemaMode');
$db=new NoVariablePdo();
foreach(['web','gestio'] as $schema){
    check($mode->invoke(null,$db,$schema)===false);
    Boundary::assertGrants(["GRANT USAGE ON *.* TO `qa`@`localhost`","GRANT SELECT ON `$schema`.* TO `qa`@`localhost`"],$schema,'reader',false);check(true);
    foreach(["GRANT ALL PRIVILEGES ON `$schema`.* TO `qa`@`localhost`","GRANT SELECT, UPDATE ON `$schema`.* TO `qa`@`localhost`","GRANT SELECT ON `$schema%`.* TO `qa`@`localhost`","GRANT SELECT ON *.* TO `qa`@`localhost`"] as $bad){
        try{Boundary::assertGrants([$bad],$schema,'reader',false);throw new LogicException('unsafe accepted');}catch(DomainException){check(true);}
    }
}
check($db->calls===0);
try{$mode->invoke(null,$db,'web_dev');throw new LogicException('wildcard check skipped');}catch(RuntimeException){check($db->calls===1);}
$reason=new ReflectionMethod(Boundary::class,'safeFailureReason');
check($reason->invoke(null,new DomainException('Unexpected privilege'))==='UNEXPECTED_PRIVILEGE');
check($reason->invoke(null,new RuntimeException('arbitrary sensitive SQL'))==='UNCLASSIFIED');
echo "PASS Production literal schema grant: $count assertions\n";
