<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__ . '/Domain.php';

/** Locks the REAL WEB inputs used by the quote for the duration of confirmation.
 * This is a WEB read transaction, not a substitute for the SIF receipt fence.
 * Lock order is SIF receipt fence -> WEB inputs -> INTRA commercial transaction.
 */
final class WebCommercialReadFence
{
    private ?\Closure $releaseFailure;
    public function __construct(private \PDO $web, private int $timeoutSeconds = 5, ?callable $releaseFailure = null)
    {
        if ($timeoutSeconds < 1 || $timeoutSeconds > 30) throw new Uc130Error('UC130_WEB_FENCE_CONFIG',503);
        $this->releaseFailure=$releaseFailure===null?null:\Closure::fromCallable($releaseFailure);
    }

    public function run(array $ids, callable $operation): mixed
    {
        if (!array_is_list($ids) || $ids===[] || count($ids)>5000 || $this->web->inTransaction()
            || $this->web->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql') throw new Uc130Error('UC130_WEB_FENCE_UNAVAILABLE',503);
        foreach ($ids as $id) if (!is_int($id)||$id<1||$id>2147483647) throw new Uc130Error('UC130_WEB_FENCE_SCOPE',422);
        $ids=array_values(array_unique($ids)); sort($ids,SORT_NUMERIC);
        $completed=false; $entered=false; $oldTimeouts=null;
        try {
            $version=(string)$this->web->query('SELECT VERSION()')->fetchColumn();
            if (!preg_match('/^8\./',$version)) throw new Uc130Error('UC130_WEB_FENCE_ENGINE',503);
            $oldTimeouts=$this->web->query('SELECT @@SESSION.innodb_lock_wait_timeout AS row_timeout, '
                .'@@SESSION.lock_wait_timeout AS metadata_timeout')->fetch(\PDO::FETCH_ASSOC);
            if(!is_array($oldTimeouts))throw new Uc130Error('UC130_WEB_FENCE_UNAVAILABLE',503);
            if($this->web->exec('SET SESSION innodb_lock_wait_timeout='.$this->timeoutSeconds)===false)
                throw new Uc130Error('UC130_WEB_FENCE_UNAVAILABLE',503);
            // The outer SIF fence already holds the global receipt mutex.
            // WEB metadata waits must be bounded as well as row-lock waits.
            if($this->web->exec('SET SESSION lock_wait_timeout='.$this->timeoutSeconds)===false)
                throw new Uc130Error('UC130_WEB_FENCE_UNAVAILABLE',503);
            // RR next-key locks protect insertion of a new applicable tier or
            // ambiguous course row, including schemas whose index is only PK.
            $this->web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->web->beginTransaction();
            foreach (['inscripcions','aula','curs','preu','descomptes_grup'] as $table) {
                // Acquire MDL until transaction end before checking engine.
                $this->web->query('SELECT 1 FROM `'.$table.'` LIMIT 0')->fetchAll();
                $q=$this->web->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                $q->execute([$table]);
                if ($q->fetchColumn()!=='InnoDB') throw new Uc130Error('UC130_WEB_FENCE_ENGINE',503);
            }
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $q=$this->web->prepare('SELECT ID,ANY,MES,CURS,Grup FROM inscripcions WHERE ID IN ('.$marks.') ORDER BY ID FOR UPDATE');
            $q->execute($ids); $members=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($members)!==count($ids)) throw new Uc130Error('UC130_WEB_FENCE_SCOPE',503);
            $priceIds=[];
            foreach ($members as $member) {
                $q=$this->web->prepare('SELECT ID_AULA FROM aula WHERE AULA=? ORDER BY ID_AULA FOR UPDATE');
                $q->execute([$member['Grup']]); $q->fetchAll();
                // Lock all course rows for the exact academic dimensions.
                // The quote still resolves/validates the one actual aula.
                $q=$this->web->prepare('SELECT ID_CURS,ID_PREU FROM curs WHERE ANY=? AND MES=? AND CURS=? ORDER BY ID_CURS FOR UPDATE');
                $q->execute([$member['ANY'],$member['MES'],$member['CURS']]);
                foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $course) $priceIds[]=$course['ID_PREU'];
            }
            $priceIds=array_values(array_unique($priceIds)); sort($priceIds,SORT_STRING);
            if ($priceIds===[]) throw new Uc130Error('UC130_WEB_FENCE_TARIFF',503);
            $marks=implode(',',array_fill(0,count($priceIds),'?'));
            foreach (['preu'=>'ID','descomptes_grup'=>'ID_PREU'] as $table=>$key) {
                $q=$this->web->prepare('SELECT ID FROM '.$table.' WHERE '.$key.' IN ('.$marks.') ORDER BY ID FOR UPDATE');
                $q->execute($priceIds); $q->fetchAll();
            }
            $entered=true; $result=$operation(); $completed=true;
            return $result;
        } catch (Uc130Error $error) { throw $error; }
        catch (\Throwable $error) {
            if ($entered) throw $error;
            throw new Uc130Error('UC130_WEB_FENCE_REVIEW',503);
        } finally {
            $cleanupFailed=false;
            try {
                if ($this->web->inTransaction()&&!$this->web->rollBack()) $cleanupFailed=true;
            } catch (\Throwable) { $cleanupFailed=true; }
            if(is_array($oldTimeouts))foreach([
                'innodb_lock_wait_timeout'=>'row_timeout','lock_wait_timeout'=>'metadata_timeout'
            ] as $variable=>$key){
                try { if($this->web->exec('SET SESSION '.$variable.'='.(int)$oldTimeouts[$key])===false)$cleanupFailed=true; }
                catch(\Throwable) { $cleanupFailed=true; }
            }
            if($cleanupFailed){
                // Never describe a known commercial COMMIT as rolled back
                // merely because releasing the independent read fence failed.
                if ($this->releaseFailure!==null) {
                    try { ($this->releaseFailure)(['state'=>'REVIEW','commercial_outcome_known'=>$completed]); }
                    catch (\Throwable) {}
                } else error_log('UC130_WEB_FENCE_RELEASE_REVIEW; commercial_outcome_known='.($completed?'1':'0'));
                if (!$completed) throw new Uc130Error('UC130_WEB_FENCE_RELEASE_REVIEW',503);
            }
        }
    }
}
