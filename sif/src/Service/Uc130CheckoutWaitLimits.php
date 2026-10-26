<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Throwable;
use Prisma\Sif\Exception\SifException;

/** Session wait bounds while UC130 retains cross-schema economic admission.
 * Owns no transaction or business result; cleanup must not mask either.
 */
final class Uc130CheckoutWaitLimits
{
    /** @var array<int,array{db:PDO,row_timeout:int,metadata_timeout:int}> */
    private array $saved=[];

    private function __construct(private int $seconds)
    {
        if($seconds<1||$seconds>30)throw SifException::unavailable('UC130 checkout wait limit is invalid');
    }

    public static function apply(array $connections,int $seconds=8): self
    {
        $scope=new self($seconds);
        try{
            foreach($connections as $db){
                if(!$db instanceof PDO)throw SifException::unavailable('UC130 checkout connection is unavailable');
                $scope->add($db);
            }
            return $scope;
        }catch(Throwable $error){$scope->restore();throw $error;}
    }

    /** Legacy ownership loads its private commercial PDO after admission. */
    public function add(PDO $db): void
    {
        $id=spl_object_id($db);
        if(isset($this->saved[$id]))return;
        try{
            if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \RuntimeException('MySQL required');
            $old=$db->query('SELECT @@SESSION.innodb_lock_wait_timeout AS row_timeout, '
                .'@@SESSION.lock_wait_timeout AS metadata_timeout')->fetch(PDO::FETCH_ASSOC);
            if(!is_array($old))throw new \RuntimeException('Session limits unavailable');
            // Save BEFORE the first SET so partial setup can restore both values.
            $this->saved[$id]=['db'=>$db,'row_timeout'=>(int)$old['row_timeout'],'metadata_timeout'=>(int)$old['metadata_timeout']];
            foreach(['innodb_lock_wait_timeout','lock_wait_timeout'] as $variable){
                if($db->exec('SET SESSION '.$variable.'='.$this->seconds)===false)
                    throw new \RuntimeException('Session wait limit was not applied');
            }
        }catch(Throwable){throw SifException::unavailable('UC130 checkout wait limits are unavailable');}
    }

    public function restore(bool $resultKnown=false): void
    {
        $saved=$this->saved;$this->saved=[];$failed=false;
        foreach($saved as $entry)foreach([
            'innodb_lock_wait_timeout'=>'row_timeout','lock_wait_timeout'=>'metadata_timeout'
        ] as $variable=>$key){
            try{if($entry['db']->exec('SET SESSION '.$variable.'='.$entry[$key])===false)$failed=true;}
            catch(Throwable){$failed=true;}
        }
        if($failed)error_log('UC130_CHECKOUT_WAIT_RESTORE_REVIEW; reconcile original request; result_known='.($resultKnown?'1':'0'));
    }
}
