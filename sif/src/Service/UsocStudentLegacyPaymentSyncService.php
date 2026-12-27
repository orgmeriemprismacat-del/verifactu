<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Postcommit student-only projection. Entity receipts sharing IDPAG are excluded. */
final class UsocStudentLegacyPaymentSyncService
{
    public function sync(\PDO $sif,\PDO $web,string $order,array $snapshot,array $result): array
    {
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        if ($sif->inTransaction() || $web->inTransaction()) throw SifException::conflict('USOC projection requires owned WEB and fresh SIF transactions');
        $id=(int)$snapshot['inscription']['ID']; $idpag=(int)$snapshot['payment']['idpag'];
        $uuid=$result['uuid_factura'] ?? ''; $payment=$result['uuid_payment'] ?? '';
        foreach ([$uuid,$payment] as $value) if (!is_string($value) || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$value)) throw SifException::conflict('USOC projection requires persisted invoice/payment identities');
        if(isset($snapshot['payment']['uc004_student_collection'])){
            if($snapshot['payment']['before_payment_invoice_uuid']!==$uuid)
                throw SifException::conflict('UC004 USOC projection invoice changed');
            $account=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($sif,$uuid);
            Uc004MultilineMemberAccount::receiptLot($sif,$account,$payment,$id,DecimalAmount::cents($snapshot['payment']['amount']));
            (new Uc004MultilineWebProjection())->sync($sif,$web,$uuid,[$id=>$idpag]);
            $paid=DecimalAmount::cents($snapshot['payment']['paid_before'])+DecimalAmount::cents($snapshot['payment']['amount']);
            return ['idpag'=>$idpag,'id_insc'=>$id,'confirmed_amount'=>$snapshot['payment']['amount'],
                'projected_payment'=>DecimalAmount::format($paid),'status'=>$paid===1000?'PAID':'PARTIALLY_PAID'];
        }
        if(array_key_exists('student_installment',$snapshot)){
            $ledger=ManualUsocStudentInstallment::project($sif,$web,$id,$idpag,$snapshot['usoc']['student_amount'],$uuid,$payment,$order);
            // The notice describes this original receipt, not a later replay's
            // aggregate. WEB projection above remains monotonic.
            $paid=$snapshot['student_installment']['before_cents']+DecimalAmount::cents($snapshot['payment']['amount']);
            if(DecimalAmount::cents($ledger['paid'])<$paid)throw SifException::conflict('USOC installment projection below original receipt');
            return ['idpag'=>$idpag,'id_insc'=>$id,'confirmed_amount'=>$snapshot['payment']['amount'],
                'projected_payment'=>DecimalAmount::format($paid),'status'=>$paid===1000?'PAID':'PARTIALLY_PAID'];
        }
        return TransitionalProjectionIngress::runOrdinary($sif,$web,$id,
            fn(\Closure $checkpoint):array=>$this->syncAdmitted($sif,$web,$order,$snapshot,$result,$id,$idpag,$uuid,$payment,$checkpoint));
    }

    private function syncAdmitted(\PDO $sif,\PDO $web,string $order,array $snapshot,array $result,int $id,int $idpag,
        string $uuid,string $payment,\Closure $checkpoint):array
    {
        $stmt=$web->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
        $stmt->execute();
        if ($stmt->fetchColumn()!=='InnoDB') throw SifException::conflict('USOC payment projection requires InnoDB');
        $lock='uc013-academic-source:'.$id;
        $stmt=$web->prepare('SELECT GET_LOCK(?,5)'); $stmt->execute([$lock]);
        if ((int)$stmt->fetchColumn()!==1) throw SifException::conflict('USOC academic operation is in progress; retry callback');
        try {
            $web->beginTransaction();
            $stmt=$web->prepare('SELECT IDPAG,A_PAGAR,PAGAMENT,DNI,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,`INSC CURS` FROM inscripcions WHERE ID=? FOR UPDATE');
            $stmt->execute([$id]); $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows)!==1) throw SifException::conflict('USOC payment enrollment is absent or ambiguous');
            $source=$rows[0];
            if ((int)$source['IDPAG']!==$idpag || $source['USOC_PAYMENT_MODEL']!=='ENTITY_FINANCING'
                || (int)$source['TIPUS_DESC']!==4 || (int)$source['VALID_DESC']!==1
                || !in_array($source['INSC CURS'],['0','1','M'],true)
                || strtoupper(trim($source['DNI']))!==strtoupper(trim($snapshot['inscription']['DNI']))
                || $this->cents($source['A_PAGAR'])!==1000) throw SifException::conflict('USOC student projection source has changed');
            // Read committed SIF state only AFTER the WEB source lock. Do not
            // aggregate payment_transaction by IDPAG: USOC has two payers.
            $stmt=$sif->prepare('SELECT f.TOTAL,f.ESTAT_FACTURA,f.NUM_VISIBLE,c.STATUS,c.STUDENT_AMOUNT
                FROM usoc_financing_case c JOIN factura f ON f.UUID_FACTURA=c.UUID_STUDENT_INVOICE
                WHERE c.ID_INSC=? AND c.IDPAG=? AND f.UUID_FACTURA=?');
            $stmt->execute([$id,$idpag,$uuid]); $cases=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($cases)!==1 || $cases[0]['ESTAT_FACTURA']!=='ISSUED'
                || in_array($cases[0]['STATUS'],['REVIEW_REQUIRED','CANCELLED'],true)
                || $this->cents($cases[0]['TOTAL'])!==1000 || $this->cents($cases[0]['STUDENT_AMOUNT'])!==1000) throw SifException::conflict('USOC projection invoice does not belong to active student obligation');
            $stmt=$sif->prepare("SELECT COUNT(*) FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND IDPAG=? AND VISIBLE_ALUMNE=1");
            $stmt->execute([$uuid,$id,$idpag]);
            if ((int)$stmt->fetchColumn()!==1) throw SifException::conflict('USOC student invoice attribution is ambiguous');
            $stmt=$sif->prepare("SELECT pt.UUID_PAYMENT,pt.DS_ORDER,pt.IDPAG,pt.TIPUS_MOVIMENT,pt.DATA_MOVIMENT,pt.IMPORT,pa.IMPORT_ASSIGNAT,pa.TIPUS_ASSIGNACIO
                FROM payment_transaction pt JOIN payment_allocation pa ON pa.UUID_PAYMENT=pt.UUID_PAYMENT
                WHERE pa.UUID_FACTURA=? AND pt.ESTAT='CONFIRMED'");
            $stmt->execute([$uuid]); $paid=0; $receipt=false; $date=null;
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $allocation) {
                if ($allocation['TIPUS_MOVIMENT']!=='CHARGE' || !in_array($allocation['TIPUS_ASSIGNACIO'],['PAYMENT','INVOICE_PAYMENT'],true)) throw SifException::conflict('USOC callback projection requires review of adjusted student receipts');
                $amount=$this->cents($allocation['IMPORT_ASSIGNAT']);
                if ($amount<=0) throw SifException::conflict('USOC student allocation must be positive');
                $paid+=$amount;
                if ($allocation['UUID_PAYMENT']===$payment && $allocation['DS_ORDER']===$order && (int)$allocation['IDPAG']===$idpag && $amount===1000 && $this->cents($allocation['IMPORT'])===1000) {
                    $receipt=true; $date=$allocation['DATA_MOVIMENT'];
                }
            }
            if (!$receipt || $paid!==1000 || $this->cents($source['PAGAMENT'] ?? '0.00')>$paid) throw SifException::conflict('USOC bank receipt does not cover the exact student obligation');
            // Invoice summaries stay behind the independent UC-047 writer
            // gate in RedsysLegacySyncingProcessor::maybeProjectSummary().
            $stmt=$web->prepare('UPDATE inscripcions SET PAGAMENT=?,`DATA PAG`=? WHERE ID=? AND IDPAG=?');
            $stmt->execute([DecimalAmount::format($paid),$date,$id,$idpag]);
            $checkpoint();
            if (!$web->commit()) throw new \RuntimeException('USOC WEB commit uncertain');
            $checkpoint();
            return ['idpag'=>$idpag,'id_insc'=>$id,'confirmed_amount'=>'10.00','projected_payment'=>'10.00','status'=>'PAID'];
        } catch (\Throwable $error) { if ($web->inTransaction()) $web->rollBack(); throw $error; }
        finally { $stmt=$web->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$lock]); }
    }

    private function cents(mixed $value): int
    {
        try { return DecimalAmount::cents($value); }
        catch (\InvalidArgumentException|\TypeError $error) { throw SifException::conflict('USOC projection requires exact monetary values'); }
    }
}

