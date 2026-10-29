<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Necessary no-effects checks; never proof of an all-channel payment fence. */
final class SensitiveDiscountEconomicEffectGuard
{
    /** DEC-UC001-FACTREL-COMPARTIDA: NULL/empty/zero are legitimate absence. */
    public static function assertNoLegacyInvoice(mixed $relation): void
    {
        if(in_array($relation,[null,'',0,'0'],true))return;
        if((!is_int($relation)&&!is_string($relation))
            ||!preg_match('/^[1-9][0-9]*$/D',(string)$relation)
            ||strlen((string)$relation)>strlen((string)PHP_INT_MAX)
            ||(strlen((string)$relation)===strlen((string)PHP_INT_MAX)&&strcmp((string)$relation,(string)PHP_INT_MAX)>0)){
            throw SifException::unavailable('Documentary enrollment legacy invoice relation is invalid.');
        }
        throw SifException::conflict('Documentary enrollment has a legacy invoice requiring reconciliation.');
    }

    public static function assertUnpaidWebRow(array $row): int
    {
        $idpag=$row['IDPAG']??null;
        // A reserved payer ID is not itself a payment. Existing pending
        // enrollments may have one; its ledger must then also be checked.
        if ((!is_int($idpag)&&!is_string($idpag))
            || preg_match('/^(0|[1-9][0-9]{0,9})$/D',(string)$idpag)!==1
            || (int)$idpag>2147483647) {
            throw SifException::conflict('UC020b enrollment payment identity is unavailable.');
        }
        try { $paid=DecimalAmount::cents($row['PAGAMENT'] ?? null); }
        catch (\InvalidArgumentException $error) {
            throw SifException::conflict('UC020b provisional payment amount is unavailable.');
        }
        if ($paid!==0) throw SifException::conflict('UC020b provisional enrollment has a payment.');
        return (int)$idpag;
    }

    public static function assertNoSifEffects(\PDO $db, array $operation, ?int $idpag=null): void
    {
        $id=$operation['SOURCE_ID'] ?? null;
        $uuid=$operation['UUID_OPERATION'] ?? null;
        if (($idpag!==null && ($idpag<0 || $idpag>2147483647))
            || ($operation['SOURCE_TYPE'] ?? null)!=='INSCRIPCIO'
            || (!is_string($id)&&!is_int($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)!==1
            || (int)$id>2147483647
            || !is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)!==1) {
            throw SifException::conflict('UC020b economic-effect scope is not a bound enrollment.');
        }
        // Check ledgers independently of the nullable bindings on the operation.
        // Do not filter out expired/rejected intents, reversals or old invoices:
        // those are existing effects requiring explicit reconciliation.
        $checks=[
            ["SELECT 1 FROM redsys_payment_intent WHERE SOURCE_TYPE IN ('CURS','INSCRIPCIO','UC116_DOC') AND SOURCE_ID=? LIMIT 1",[(string)$id]],
            ['SELECT 1 FROM enrollment_fund_movement WHERE UUID_OPERATION=? OR ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1',[$uuid,(int)$id,(int)$id]],
            ["SELECT 1 FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1",[(int)$id]],
        ];
        if($idpag!==null && $idpag>0) $checks[]=['SELECT 1 FROM payment_transaction WHERE IDPAG=? LIMIT 1',[$idpag]];
        foreach($checks as [$sql,$args]) {
            try {
                $stmt=$db->prepare($sql.($db->inTransaction()?' FOR UPDATE':''));
                if($stmt===false || $stmt->execute($args)!==true)throw SifException::unavailable('UC020b economic ledger unavailable.');
                $found=$stmt->fetchColumn();
                if(!in_array($stmt->errorCode(),['00000','02000'],true))throw SifException::unavailable('UC020b economic ledger unavailable.');
                if($found===1 || $found==='1')throw SifException::conflict('UC020b economic effects require reconciliation before repricing.');
                if($found!==false)throw SifException::unavailable('UC020b economic ledger result invalid.');
            }catch(\PDOException $error){throw SifException::unavailable('UC020b economic ledger unavailable.');}
        }
    }
}
