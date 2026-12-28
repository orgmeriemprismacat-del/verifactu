<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EnrollmentPaymentMethodSearch;

/** AL-012. A single FULL-scope read of the four selectors for one enrollment. */
final class WithdrawalPaymentMethods
{
    public static function read(PDO $sif, PDO $web, int $id, callable $openHistory, string &$stage): array
    {
        if (!StudentEnrollmentBalanceRead::validIds([$id])) throw new \InvalidArgumentException('Invalid withdrawal');
        $historyDb=null;
        $history=static function()use(&$historyDb,$openHistory,&$stage):PDO {
            $stage='WITHDRAWAL_HISTORY';
            return $historyDb??=$openHistory();
        };
        $stage='WITHDRAWAL_DIRECT_RECEIPTS';
        $direct=StudentEnrollmentBalanceRead::withdrawalMethods($sif,$web,$id,$history);
        $reader=new EnrollmentPaymentMethodSearch();
        $methods=[];
        foreach (['TPV','Transferència','Manual','Compensació'] as $name) {
            if ($direct!==null) {
                $methods[$name]=(bool)array_intersect($direct,EnrollmentPaymentMethodSearch::selection($name)['methods']);
                continue;
            }
            $stage='WITHDRAWAL_METHOD_SEARCH';
            $page=$reader->read($sif,$web,$name,0,[$id],$history);
            if (!array_key_exists('next_after',$page) || $page['next_after']!==null
                || !in_array($page['matches']??null,[[],[$id]],true))
                throw new \RuntimeException('Incomplete withdrawal search');
            $methods[$name]=$page['matches']===[$id];
        }
        return ['ok'=>true,'coverage'=>'AL012_VERIFIED_METHODS','id_insc'=>$id,'methods'=>$methods];
    }
}
