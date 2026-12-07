<?php
declare(strict_types=1);

require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/SensitiveDiscountCommitAcknowledgement.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountCommitAcknowledgement as Commit;

final class CommitDouble extends PDO
{
    public int $calls=0;
    public bool $durable=false;
    public function __construct(private string $mode){}
    public function commit():bool{
        ++$this->calls;
        if($this->mode==='before')throw new PDOException('PRIVATE_DRIVER_MESSAGE');
        if($this->mode==='false')return false;
        $this->durable=true;
        if($this->mode==='after')throw new PDOException('PRIVATE_DRIVER_MESSAGE');
        return true;
    }
}
$passed=0;
function check(bool $ok):void{global $passed;if(!$ok)throw new RuntimeException('Commit acknowledgement regression');++$passed;}
foreach(['success','false','before','after'] as $mode){
    $db=new CommitDouble($mode);$rejected=false;
    try{Commit::commit($db,'Reconcile stable request.');}
    catch(SifException $error){$rejected=true;check($error->getCode()===409&&$error->getMessage()==='Reconcile stable request.');}
    check($rejected===($mode!=='success'));
    check($db->calls===1); // This boundary never retries an ambiguous mutation.
    check($db->durable===in_array($mode,['success','after'],true));
}
final class RollbackDouble extends PDO
{
    public int $calls=0;
    public function __construct(private string $mode){}
    public function inTransaction():bool{return $this->mode!=='inactive';}
    public function rollBack():bool{
        ++$this->calls;
        if($this->mode==='throws')throw new PDOException('PRIVATE_ROLLBACK_MESSAGE');
        return $this->mode==='success';
    }
}
foreach(['success','false','throws','inactive'] as $mode){
    $db=new RollbackDouble($mode);
    check(Commit::rollbackBestEffort($db)===in_array($mode,['success','inactive'],true));
    check($db->calls===($mode==='inactive'?0:1));
}
echo "UC020b commit acknowledgement: {$passed} PASS / 0 FAIL (no database)\n";
