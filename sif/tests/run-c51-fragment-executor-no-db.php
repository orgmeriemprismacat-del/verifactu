<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\MigrationRunner;

final class RecordingFragmentPDO extends PDO {
    public array $executed=[];
    public int $failAt=0;
    public function __construct(){}
    public function exec(string $statement): int|false {
        $this->executed[]=$statement;
        if($this->failAt>0 && count($this->executed)===$this->failAt)
            throw new PDOException('SYNTHETIC_CREATE_TRIGGER_FAILURE');
        return 0;
    }
}
function expect(bool $pass,string $name):void {if(!$pass)throw new RuntimeException('C51_FRAGMENT_TEST_FAILED_'.$name);}
$runner=new MigrationRunner(dirname(__DIR__).'/database');
$method=new ReflectionMethod(MigrationRunner::class,'executeQualifiedStructureFragment');
$pair="DROP TRIGGER IF EXISTS trg_sif_version_validate_insert;\nCREATE TRIGGER trg_sif_version_validate_insert BEFORE INSERT ON sif_version FOR EACH ROW SET @v=1;";
$db=new RecordingFragmentPDO();
$method->invoke($runner,$db,$pair);
expect($db->executed === [
    'DROP TRIGGER IF EXISTS trg_sif_version_validate_insert;',
    'CREATE TRIGGER trg_sif_version_validate_insert BEFORE INSERT ON sif_version FOR EACH ROW SET @v=1;'
], 'EXACT_PAIR_SPLIT');
$db=new RecordingFragmentPDO();
$method->invoke($runner,$db,'CREATE TRIGGER trg_foo BEFORE INSERT ON foo FOR EACH ROW SET @v=1;');
expect(count($db->executed)===1,'SINGLE_CREATE');
$db=new RecordingFragmentPDO();
$method->invoke($runner,$db,"ALTER TABLE uc090_postpayment_reviewer_grant DROP CHECK chk_uc090_review_action, ADD CONSTRAINT chk_uc090_review_action CHECK(ACTION_CODE='test');");
expect(count($db->executed)===1,'ATOMIC_CHECK_ALTER');
foreach (["DROP TRIGGER IF EXISTS a;\nCREATE TRIGGER b BEFORE INSERT ON x FOR EACH ROW SET @v=1;",'DROP TRIGGER IF EXISTS a;'] as $invalid){
    $db=new RecordingFragmentPDO();
    try {$method->invoke($runner,$db,$invalid);throw new RuntimeException('Malformed trigger pair accepted');}
    catch (RuntimeException $e){expect($e->getMessage()==='STRUCTURE_PREFIX_TRIGGER_PAIR_FORMAT_NOT_QUALIFIED','REJECT_MALFORMED');}
    expect($db->executed===[],'REJECT_BEFORE_SQL');
}
$db=new RecordingFragmentPDO();$db->failAt=2;
try{$method->invoke($runner,$db,$pair);throw new RuntimeException('second CREATE should throw');}
catch(PDOException $e){expect($e->getMessage()==='SYNTHETIC_CREATE_TRIGGER_FAILURE','FAIL_ON_CREATE_PROPAGATES');}
expect(count($db->executed)===2,'PARTIAL_FAILURE_REPORTED_NO_RETRY');
echo "PASS: pair split, atomic CHECK, negative pair syntax, partial CREATE error propagates; no MySQL connection\n";
