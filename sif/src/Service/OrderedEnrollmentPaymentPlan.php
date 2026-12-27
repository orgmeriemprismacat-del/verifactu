<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\PaymentRepository;

/** Derive ordinary existing-invoice attribution under the payment gateway transaction. */
final class OrderedEnrollmentPaymentPlan
{
    public function __construct(private EnrollmentFundMovementRepository $funds, private PaymentRepository $payments) {}

    public function derive(\PDO $db, array $payload): array
    {
        if (!$db->inTransaction()) throw new \RuntimeException('Ordered attribution requires an active transaction');
        if (($payload['source_channel'] ?? null) !== 'INTRANET' || ($payload['movement_type'] ?? null) !== 'CHARGE'
            || !in_array($payload['method'] ?? null, ['TRANSFERENCIA', 'MANUAL'], true)
            || !is_array($payload['allocations'] ?? null) || count($payload['allocations']) !== 1
            || ($payload['enrollment_allocations'] ?? []) !== []
            || !is_string($payload['idempotency_key'] ?? null)
        ) throw SifException::validation('Ordered ordinary attribution has an invalid contract');
        $allocation = $payload['allocations'][0];
        if (!is_array($allocation) || ($allocation['allocation_type'] ?? null) !== 'INVOICE_PAYMENT') throw SifException::validation('Ordered attribution is not an installment or special payment route');
        $uuid = $allocation['uuid_factura'] ?? null;
        if (!is_string($uuid) || $uuid === '') throw SifException::validation('Missing ordered invoice identity');
        $amount = self::cents($payload['amount'] ?? null);
        if ($amount <= 0 || self::cents($allocation['amount'] ?? null) !== $amount) throw SifException::validation('Ordered attribution amount mismatch');

        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null){
            $scope=$payload['manual_linked_scope']??null;
            if(!is_array($scope))throw SifException::conflict('UC004 multiline requires explicit member command');
            $id=self::id($scope['id_insc']??null);$idpag=self::id($payload['idpag']??null);
            $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$uuid);
            Uc004MultilineMemberAccount::assertMember($db,$a,$id,$idpag,self::cents($scope['net']??null),self::cents($scope['paid']??null));
            Uc004MultilineEconomicPlan::charge($a['targets'],$a['state']['balances'],$a['state']['paid'],$amount,['M:'.$id=>$amount]);
            $payload['enrollment_allocations']=[['uuid_factura'=>$uuid,'inscription_id'=>$id,'amount'=>self::money($amount),'order'=>1]];
            return $payload;
        }

        $stmt = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        $stmt->execute([$uuid]);
        $totalValue = $stmt->fetchColumn();
        if ($totalValue === false) throw SifException::notFound('Invoice not found');
        $total = self::cents($totalValue);
        $stmt = $db->prepare('SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA = ? ORDER BY ID FOR UPDATE');
        $stmt->execute([$uuid]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $relation) {
            if (!is_string($relation['SOURCE_TYPE'] ?? null)
                || !in_array(strtoupper(trim($relation['SOURCE_TYPE'])), ['INSCRIPCIO', 'CURS', 'COURSE'], true)) {
                throw SifException::conflict('Dedicated payment route or explicit attribution review required');
            }
        }

        // Freeze the ORIGINAL ledger split on replay, never repartition with today's pending amounts.
        $existing = $this->payments->findByIdempotencyKey($db, $payload['idempotency_key'], true);
        $external = $this->payments->findByExternalReceipt($db, $payload, true);
        if ($existing !== null && $external !== null && $existing['UUID_PAYMENT'] !== $external['UUID_PAYMENT']) throw SifException::conflict('Command and receipt refer to different payments');
        $existing ??= $external;
        if ($existing !== null) {
            $original = $this->funds->findExternalAllocationsForPayment($db, (string) $existing['UUID_PAYMENT'], true);
            if ($original === []) throw SifException::conflict('Existing receipt has no original enrollment attribution');
            $plan = [];
            foreach ($original as $row) {
                if (($row['UUID_FACTURA'] ?? null) !== $uuid) throw SifException::conflict('Existing receipt belongs to another invoice');
                $plan[] = ['uuid_factura' => $uuid, 'inscription_id' => self::id($row['ID_INSC_DESTI'] ?? null),
                    'amount' => self::money(self::cents($row['IMPORT'] ?? null)), 'order' => self::id($row['ORDRE'] ?? null)];
            }
            if(isset($payload['manual_linked_scope'])&&GroupedUc004Coverage::isShared($db,$uuid,true)){
                $id=self::id($payload['manual_linked_scope']['id_insc']??null);
                if(count($plan)!==1||$plan[0]['inscription_id']!==$id||self::cents($plan[0]['amount'])!==$amount)
                    throw SifException::conflict('Original grouped receipt does not match selected member');
            }
            $payload['enrollment_allocations'] = $plan;
            return $payload; // PaymentService still checks the receipt's full economic identity.
        }

        $stmt = $db->prepare("SELECT SOURCE_ID FROM factura_linia WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO' ORDER BY SOURCE_ID FOR UPDATE");
        $stmt->execute([$uuid]);
        $ids = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) $ids[self::id($row['SOURCE_ID'] ?? null)] = true;
        $grouped = $ids === [] ? GroupedUc004Coverage::readAll($db,$uuid,true) : [];
        if ($grouped !== []) $ids = array_fill_keys(array_keys($grouped),true);
        if ($ids === []) throw SifException::conflict('Invoice has no explicit enrollment coverage');
        ksort($ids, SORT_NUMERIC);
        $groupPaid=$grouped===[]?null:GroupedUc004Coverage::paidByMember($db,$uuid,$grouped,true);
        $pending = [];
        $capacitySum = $fundedSum = 0;
        foreach (array_keys($ids) as $id) {
            $line = isset($payload['manual_linked_scope'])
                ? ManualUc004NetCoverage::read($db,$uuid,$id,true) : null;
            $line ??= $grouped[$id] ?? $this->funds->findNetInvoiceLineForInscription($db, $uuid, $id);
            $capacity = self::cents($line['TOTAL'] ?? null);
            $funded = 0;
            if($groupPaid!==null){$funded=$groupPaid[$id];}
            else foreach ($this->funds->findFundAllocationsForInvoiceLine($db, self::id($line['ID'] ?? null), true) as $movement) {
                if (($line['SHARED_UC004'] ?? false) && !GroupedUc004Coverage::belongsToMember($movement,$id)) continue;
                $value = self::cents($movement['IMPORT'] ?? null);
                if ($value <= 0) throw SifException::conflict('Invalid historical enrollment fund movement');
                $funded += match ($movement['MOVEMENT_TYPE'] ?? '') {
                    'EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION' => $value,
                    'REFUND_EXIT' => -$value,
                    default => throw SifException::conflict('Unknown historical fund movement'),
                };
            }
            if ($funded < 0 || ($grouped===[]&&$funded > $capacity)) throw SifException::conflict('Enrollment funding and fiscal capacity disagree');
            $capacitySum += $grouped===[]?$capacity:self::cents($line['ORIGINAL_TOTAL']??$line['TOTAL']);
            $fundedSum += $funded;
            $pending[] = ['id' => $id, 'pending' => max(0,$capacity - $funded)];
        }
        if ($capacitySum !== $total) throw SifException::conflict('Invoice contains unassigned fiscal coverage');
        $stmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN pt.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION') THEN pa.IMPORT_ASSIGNAT WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT ELSE 0 END),0)
            FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'");
        $stmt->execute([$uuid]);
        if (self::cents($stmt->fetchColumn()) !== $fundedSum) throw SifException::conflict('Payment ledger and enrollment ledger require reconciliation');
        if($grouped!==[]&&isset($payload['manual_linked_scope'])){
            $id=self::id($payload['manual_linked_scope']['id_insc']??null);
            $member=$grouped[$id]??null;
            if(!$member||(string)$member['IDPAG']!==(string)($payload['idpag']??null)
                ||self::cents($payload['manual_linked_scope']['net']??null)!==self::cents($member['TOTAL'])
                ||self::cents($payload['manual_linked_scope']['paid']??null)!==$groupPaid[$id])
                throw SifException::conflict('Selected grouped collection member changed');
            $pending=array_values(array_filter($pending,static fn(array $p):bool=>$p['id']===$id));
        }
        if($grouped!==[]&&!isset($payload['manual_linked_scope'])&&isset($payload['idpag'])&&(int)$payload['idpag']>0){
            throw SifException::conflict('Grouped payment with individual IDPAG requires explicit member command');
        }
        $plan = self::distribute($uuid, $pending, $amount);
        $payload['enrollment_allocations'] = $plan;
        return $payload;
    }

    public static function distribute(string $uuid, array $pending, int $amount): array
    {
        if ($amount <= 0) throw SifException::validation('Positive ordered receipt required');
        $seen = [];
        foreach ($pending as $row) {
            if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] <= 0 || isset($seen[$row['id']]) || !is_int($row['pending'] ?? null) || $row['pending'] < 0) throw SifException::conflict('Invalid locked enrollment balance');
            $seen[$row['id']] = true;
        }
        usort($pending, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);
        $plan = [];
        foreach ($pending as $row) {
            $share = min($row['pending'], $amount);
            if ($share > 0) {
                $plan[] = ['uuid_factura' => $uuid, 'inscription_id' => $row['id'], 'amount' => self::money($share), 'order' => count($plan) + 1];
                $amount -= $share;
            }
        }
        if ($amount !== 0) throw SifException::conflict('Receipt exceeds pending enrollment coverage');
        return $plan;
    }

    private static function cents(mixed $value): int { return StrictMoneyCents::parse(ExactSqlDecimal::normalize($value)); }
    private static function money(int $value): string {
        if ($value <= 0) throw SifException::conflict('Positive original enrollment share required');
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }
    private static function id(mixed $value): int {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value) || (int) $value <= 0 || (string) (int) $value !== (string) $value) throw SifException::conflict('Invalid fiscal enrollment identity');
        return (int) $value;
    }
}
