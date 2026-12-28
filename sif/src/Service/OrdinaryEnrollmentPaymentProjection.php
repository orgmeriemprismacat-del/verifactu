<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\EnrollmentInvoiceNetCapacity;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/** Postcommit monetary projection only. Never creates a payment, invoice or fund. */
final class OrdinaryEnrollmentPaymentProjection
{
    public function sync(PDO $sif, PDO $web, string $invoice, array $expectedIdpags = []): array
    {
        self::uuid($invoice);
        if ($sif === $web || $sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('Projection requires separate fresh connections');
        }
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sif,$invoice)!==null)
            return (new Uc004MultilineWebProjection())->sync($sif,$web,$invoice,$expectedIdpags);
        $engine = $web->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
        $engine->execute();
        $engines = $engine->fetchAll(PDO::FETCH_ASSOC);
        if (count($engines) !== 1 || strtoupper((string) ($engines[0]['ENGINE'] ?? '')) !== 'INNODB') throw SifException::conflict('Transactional WEB enrollment table required');
        $ids = $this->ids($sif, $invoice);
        $keyQuery=$sif->prepare('SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?');
        $keyQuery->execute([$invoice]);
        $workspace=ManualUc004NetCoverage::isWorkspace($keyQuery->fetchColumn());
        $groupedFamily=GroupedUc004Coverage::isShared($sif,$invoice,false);
        if($workspace&&count($ids)!==1)throw SifException::conflict('Workspace UC004 projection requires one enrollment');
        foreach ($expectedIdpags as $id => $idpag) {
            if (!in_array($id, $ids, true) || !is_int($idpag) || $idpag <= 0) throw SifException::conflict('Course invoice identity mismatch');
        }
        ManualLinkedRuntime::assertCoherentFence();
        $project=function(callable $checkpoint)use($sif,$web,$ids,$invoice,$workspace,$expectedIdpags,$groupedFamily):array{
            if (!$web->beginTransaction()) throw SifException::conflict('WEB projection transaction unavailable');
            $rows = [];
            foreach ($ids as $id) {
                $stmt = $web->prepare('SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT, `INSC CURS`, `DATA PAG`
                    FROM inscripcions WHERE ID = ? FOR UPDATE');
                $stmt->execute([$id]);
                $found = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (count($found) !== 1) throw SifException::conflict('Enrollment is missing or ambiguous');
                $row = $found[0];
                // Legacy ordinary registrations use NULL/empty TIPUS_INSC.
                // Unknown types need their own reviewed lifecycle projector.
                if (self::id($row['ID'] ?? null) !== $id
                    || !in_array($row['TIPUS_INSC'] ?? null, $workspace?['I']:[null, ''], true)
                    || (!$groupedFamily && !in_array($row['INSC CURS'] ?? null, ['0', '1', 'M'], true))) {
                    throw SifException::conflict('Dedicated enrollment lifecycle projection required');
                }
                self::id($row['IDPAG'] ?? null);
                if (isset($expectedIdpags[$id]) && self::id($row['IDPAG']) !== $expectedIdpags[$id]) throw SifException::conflict('Course enrollment payment identity changed');
                $rows[$id] = $row;
            }
            // Open the SIF read snapshot ONLY AFTER every WEB lock. A later
            // projector can never publish an older pre-lock snapshot over us.
            if (!$sif->beginTransaction()) throw SifException::conflict('SIF projection snapshot unavailable');
            if ($this->ids($sif, $invoice) !== $ids) throw SifException::conflict('Invoice enrollment topology changed');
            $targets = $this->readTargets($sif, $invoice, $rows,$workspace);
            if (!$sif->commit()) throw SifException::conflict('SIF projection snapshot could not close');

            $result = [];
            foreach ($rows as $id => $row) {
                if (($targets[$id]['skip'] ?? false) === true) {
                    if (isset($expectedIdpags[$id])) throw SifException::conflict('Selected member requires cancellation reconciliation');
                    $result[]=['inscription_id'=>$id,'status'=>'REVIEW_REQUIRED'];
                    continue;
                }
                $target = $targets[$id]['paid'];
                $current = self::cents($row['PAGAMENT'] ?? null);
                $due = self::cents($row['A_PAGAR'] ?? null);
                if ($current < 0 || $current > $due) throw SifException::conflict('Invalid WEB payment summary');
                $paid = $target === $due;
                $stmt = $web->prepare("UPDATE inscripcions SET PAGAMENT = ?,
                    `DATA PAG` = CASE WHEN ? = 1 AND (`DATA PAG` IS NULL OR `DATA PAG` = '') THEN ? ELSE `DATA PAG` END,
                    `INSC CURS` = CASE WHEN ? = 1 AND `INSC CURS` = 'M' THEN '1' ELSE `INSC CURS` END
                    WHERE ID = ? AND IDPAG = ?");
                if (!$stmt->execute([self::money($target), $paid ? 1 : 0, $targets[$id]['date'], $paid ? 1 : 0, $id, self::id($row['IDPAG'])])
                    || $stmt->rowCount() > 1) throw SifException::conflict('WEB summary update failed');
                $verify = $web->prepare('SELECT ID, IDPAG, PAGAMENT, `INSC CURS`, `DATA PAG` FROM inscripcions WHERE ID = ?');
                $verify->execute([$id]);
                $actual = $verify->fetchAll(PDO::FETCH_ASSOC);
                $expectedState = $paid && $row['INSC CURS'] === 'M' ? '1' : $row['INSC CURS'];
                if (count($actual) !== 1 || self::id($actual[0]['IDPAG'] ?? null) !== self::id($row['IDPAG'])
                    || self::cents($actual[0]['PAGAMENT'] ?? null) !== $target
                    || ($actual[0]['INSC CURS'] ?? null) !== $expectedState) throw SifException::conflict('WEB projection postcondition failed');
                // The same WEB UPDATE also sets DATA PAG. A trigger, incompatible
                // column, or silently ignored write must not let us report
                // a verified fully paid enrollment with a missing date.
                Uc002WebPaymentDatePostcondition::assert(
                    $row['DATA PAG'] ?? null,
                    $actual[0]['DATA PAG'] ?? null,
                    $paid,
                    $targets[$id]['date']
                );
                $result[] = ['inscription_id' => $id, 'projected_payment' => self::money($target),
                    'status' => $paid ? 'PAID' : ($target === 0 ? 'UNPAID' : 'PARTIALLY_PAID')];
            }
            $checkpoint();
            if (!$web->commit()) throw SifException::conflict('WEB projection commit acknowledgement unavailable');
            $checkpoint();
            return ['ok' => true, 'uuid_factura' => $invoice, 'enrollments' => $result];
        };
        if(ManualLinkedRuntime::fenceEnabled())return TransitionalProjectionIngress::runOrdinaryScope($sif,$web,$ids,$project);
        $locks = [];
        try {
            foreach ($ids as $id) {
                $name = 'SIF.CURS.' . substr(hash('sha256', (string) $id), 0, 40);
                $lock = $sif->prepare('SELECT GET_LOCK(?, 10)');
                $lock->execute([$name]);
                if ((string) $lock->fetchColumn() !== '1') throw SifException::conflict('Enrollment projection lock unavailable');
                $locks[] = $name;
            }
            $lease=TransitionalProjectionIngress::admitOrdinary($sif,$ids);
            return $project(static fn()=>TransitionalProjectionIngress::assertStillOwned($sif,$ids,$lease));

        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            if ($web->inTransaction()) $web->rollBack();
            // Ambiguous WEB COMMIT is recovered by re-reading this SAME
            // invoice. Do not retry payment registration or add old amounts.
            throw $error;
        } finally {
            $releaseFailed = false;
            foreach (array_reverse($locks) as $name) {
                try {
                    $unlock = $sif->prepare('SELECT RELEASE_LOCK(?)');
                    $unlock->execute([$name]);
                    $releaseFailed = (string) $unlock->fetchColumn() !== '1' || $releaseFailed;
                } catch (\Throwable) { $releaseFailed = true; }
            }
            if ($releaseFailed) throw SifException::conflict('Projection lock release failed; reread original invoice');
        }
    }

    private function ids(PDO $db, string $invoice): array
    {
        $stmt = $db->prepare("SELECT DISTINCT SOURCE_ID FROM factura_linia
            WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO' ORDER BY SOURCE_ID LIMIT 201");
        $stmt->execute([$invoice]);
        $ids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $ids[] = self::id($row['SOURCE_ID'] ?? null);
        if ($ids === []) $ids = array_keys(GroupedUc004Coverage::readAll($db,$invoice,false,true));
        if ($ids === [] || count($ids) > 200 || count(array_unique($ids)) !== count($ids)) throw SifException::conflict('Invalid bounded enrollment coverage');
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function readTargets(PDO $db, string $invoice, array $web,bool $workspace): array
    {
        $stmt = $db->prepare('SELECT UUID_FACTURA, TOTAL, ESTAT_FACTURA, TIPUS_FACTURA, TIPUS_SERIE, IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA = ?');
        $stmt->execute([$invoice]);
        $fiscal = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($fiscal) && GroupedUc004Coverage::isShared($db,$invoice,false)) {
            $members=GroupedUc004Coverage::readAll($db,$invoice,false);
            if(isset(reset($members)['ORIGINAL_TOTAL'])) return $this->readCorrectedTargets($db,$invoice,$web,$members);
        }
        if (!is_array($fiscal) || ($fiscal['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || ($fiscal['TIPUS_FACTURA'] ?? null) !== 'F1' || ($fiscal['TIPUS_SERIE'] ?? null) !== 'A') {
            throw SifException::conflict('Ordinary issued invoice required for WEB projection');
        }
        if($workspace!==ManualUc004NetCoverage::isWorkspace($fiscal['IDEMPOTENCY_KEY']??null))
            throw SifException::conflict('UC004 fiscal identity changed before projection');
        $stmt = $db->prepare('SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA = ?');
        $stmt->execute([$invoice]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $relation) {
            if (!in_array($relation['SOURCE_TYPE'] ?? null, ['INSCRIPCIO', 'CURS', 'COURSE'], true)) throw SifException::conflict('Dedicated source projection required');
        }
        $stmt = $db->prepare('SELECT ID, ORDRE, TOTAL, SOURCE_TYPE, SOURCE_ID FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID');
        $stmt->execute([$invoice]);
        $lines = [];$grouped=[];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $line) {
            if (($line['SOURCE_TYPE']??null)==='CURS' && ($line['SOURCE_ID']??null)===null) {
                $grouped=GroupedUc004Coverage::readAll($db,$invoice,false);
                if(array_keys($grouped)!==array_keys($web))throw SifException::conflict('Grouped WEB scope changed');
                continue;
            }
            // The UC004 proof below explicitly checks ALL unassigned rows
            // against its immutable acceptance; generic projection still
            // rejects every untyped fiscal line.
            if($workspace&&trim((string)($line['SOURCE_TYPE']??''))==='')continue;
            $id = self::id($line['SOURCE_ID'] ?? null);
            if (!isset($web[$id]) || ($line['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO') throw SifException::conflict('Unassigned fiscal coverage');
            $lines[$id][] = $line;
        }
        $targets = $anchors = [];
        $provedPartial=false;
        $total = 0;
        foreach ($web as $id => $row) {
            $net = $workspace?ManualUc004NetCoverage::read($db,$invoice,$id,false)
                :($grouped[$id]??EnrollmentInvoiceNetCapacity::resolve($lines[$id] ?? [], $id));
            if($net===null)throw SifException::conflict('Missing UC004 projection proof');
            if($workspace){
                // Match the exact agreed IDPAG before changing WEB.
                $expectedKey='INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:'.$id.':'.self::id($row['IDPAG']);
                if($expectedKey!==$fiscal['IDEMPOTENCY_KEY'])throw SifException::conflict('UC004 payment identity changed');
            }
            $due = self::cents($net['TOTAL']);
            if ($due !== self::cents($row['A_PAGAR'] ?? null)){
                $partial=PartialInvoiceLinkRemainder::settled($db,$invoice,$id,self::id($row['IDPAG']),false);
                if(!$partial||$partial['covered']!==$due||$partial['contract']!==self::cents($row['A_PAGAR']??null))
                    throw SifException::conflict('WEB contract differs from immutable fiscal net');
                $provedPartial=true;
            }
            if ($grouped!==[] && (string)($net['IDPAG']??'')!==(string)$row['IDPAG']) throw SifException::conflict('Grouped UC004 IDPAG changed');
            $anchors[self::id($net['ID'])][$id] = true;
            $targets[$id] = ['paid' => 0, 'due' => $due, 'date' => null];
            $total = self::add($total, $due);
            $stmt = $db->prepare("SELECT COUNT(*) FROM factura_linia fl JOIN factura f ON f.UUID_FACTURA = fl.UUID_FACTURA
                WHERE fl.SOURCE_TYPE = 'INSCRIPCIO' AND fl.SOURCE_ID = ? AND fl.UUID_FACTURA <> ? AND f.ESTAT_FACTURA = 'ISSUED'");
            $stmt->execute([$id, $invoice]);
            if ((string) $stmt->fetchColumn() !== '0') throw SifException::conflict('Enrollment has another issued invoice; lifecycle reconciliation required');
            if ($grouped!==[]) {
                $other=$db->prepare("SELECT COUNT(*) FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
                    WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? AND r.UUID_FACTURA<>? AND f.ESTAT_FACTURA='ISSUED'");
                $other->execute([$id,$invoice]);
                if((string)$other->fetchColumn()!=='0')throw SifException::conflict('Grouped enrollment has other fiscal coverage');
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM payment_transaction pt WHERE pt.IDPAG = ? AND pt.ESTAT = 'CONFIRMED'
                AND NOT EXISTS (SELECT 1 FROM payment_allocation pa WHERE pa.UUID_PAYMENT = pt.UUID_PAYMENT AND pa.UUID_FACTURA = ?)");
            $stmt->execute([self::id($row['IDPAG']), $invoice]);
            if ((string) $stmt->fetchColumn() !== '0') throw SifException::conflict('Confirmed source payments lack invoice attribution');
        }
        if ($total !== self::cents($fiscal['TOTAL'] ?? null)) throw SifException::conflict('Fiscal total and enrollment capacities disagree');

        if(Uc004NonNativeCompensationLedger::hasNativeCompensation($db,$invoice)){
            $ledger=Uc004NonNativeCompensationLedger::read($db,$fiscal);
            if(array_keys($ledger['targets'])!==array_keys($targets))
                throw SifException::conflict('UC004 compensation projection topology changed');
            foreach($targets as $id=>$t)if($t['due']!==$ledger['targets'][$id]['due'])
                throw SifException::conflict('UC004 compensation projection fiscal capacity changed');
            return $ledger['targets'];
        }

        $stmt = $db->prepare("SELECT pa.ID AS ALLOCATION_ID, pa.UUID_PAYMENT, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
            pt.IMPORT AS PAYMENT_TOTAL, pt.ESTAT, pt.TIPUS_MOVIMENT, pt.DATA_MOVIMENT,
            (SELECT COUNT(*) FROM payment_allocation charge_scope
             WHERE charge_scope.UUID_PAYMENT = pt.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT
            FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED' ORDER BY pa.UUID_PAYMENT");
        $stmt->execute([$invoice]);
        $source=InvoicePaymentLinkScope::projectionFundSource($db,$invoice);
        $payments = [];
        foreach (RedsysOrdinaryInvoiceReceiptAssignment::canonicalAllocations($db,$invoice,$stmt->fetchAll(PDO::FETCH_ASSOC),false) as $payment) {
            $uuid = self::uuid($payment['UUID_PAYMENT'] ?? null);
            if (isset($payments[$uuid]) || !in_array($payment['TIPUS_MOVIMENT'] ?? null, ['CHARGE', 'COMPENSATION', 'REFUND'], true)
                || self::cents($payment['IMPORT_ASSIGNAT'] ?? null) <= 0
                || !is_string($payment['DATA_MOVIMENT'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $payment['DATA_MOVIMENT']) !== 1) throw SifException::conflict('Invalid confirmed invoice allocation');
            // Check EVERY committed CHARGE included in the invoice snapshot,
            // not just the receipt that triggered this postcommit callback.
            // A historical installment/shared/partial CHARGE cannot become
            // a verified ordinary WEB summary through another ordinary ACK.
            if (($payment['TIPUS_MOVIMENT'] ?? null) === 'CHARGE') {
                InvoicePaymentLinkScope::assertPriorCharge($payment,$provedPartial||$source!=='enrollment_fund_movement');
            }
            $payments[$uuid] = $payment + ['funded' => 0];
        }
        if ($payments === []) throw SifException::conflict('No confirmed attributed receipt to project');
        $stmt = $db->prepare('SELECT ID, UUID_PAYMENT, ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, MOVEMENT_TYPE, IMPORT, CURRENCY
            FROM '.$source.' WHERE UUID_FACTURA = ? ORDER BY ID');
        $stmt->execute([$invoice]);
        $seen = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fund) {
            $key = self::id($fund['ID'] ?? null);
            $uuid = self::uuid($fund['UUID_PAYMENT'] ?? null);
            $payment = $payments[$uuid] ?? null;
            $type = $fund['MOVEMENT_TYPE'] ?? null;
            $expected = ['CHARGE' => 'EXTERNAL_ALLOCATION', 'COMPENSATION' => 'COMPENSATION_ALLOCATION', 'REFUND' => 'REFUND_EXIT'];
            if (isset($seen[$key]) || $payment === null || $type !== $expected[$payment['TIPUS_MOVIMENT']] || ($fund['CURRENCY'] ?? null) !== 'EUR') throw SifException::conflict('Unconfirmed or lifecycle fund needs reconciliation');
            $seen[$key] = true;
            $id = self::id($fund[$type === 'REFUND_EXIT' ? 'ID_INSC_ORIGEN' : 'ID_INSC_DESTI'] ?? null);
            $anchor=$fund['ID_FACTURA_LINIA']??null;
            if($grouped!==[]&&$type==='REFUND_EXIT'&&$anchor===null&&isset($grouped[$id]))
                $anchor=$grouped[$id]['ID']; // Refund exit preserves origin, not a second fiscal line.
            if (!isset($anchors[self::id($anchor)][$id])) throw SifException::conflict('Fund is not on its original enrollment anchor');
            $amount = self::cents($fund['IMPORT'] ?? null);
            if ($amount <= 0) throw SifException::conflict('Invalid fund amount');
            $targets[$id]['paid'] = self::add($targets[$id]['paid'], $type === 'REFUND_EXIT' ? -$amount : $amount);
            $payments[$uuid]['funded'] = self::add($payments[$uuid]['funded'], $amount);
            $targets[$id]['date'] = max($targets[$id]['date'] ?? '', $payment['DATA_MOVIMENT']);
        }
        foreach ($payments as $payment) {
            if ($payment['funded'] !== self::cents($payment['IMPORT_ASSIGNAT'])) throw SifException::conflict('Confirmed payment and enrollment provenance disagree');
        }
        foreach ($targets as $target) {
            if ($target['paid'] < 0 || $target['paid'] > $target['due']) throw SifException::conflict('Enrollment net funds outside contract');
        }
        return $targets;
    }

    /** Project only still-active, reconciled members, not the canceled/overpaid
     * member's academic state. Every payment remains on the original anchor. */
    private function readCorrectedTargets(PDO $db,string $invoice,array $web,array $members):array
    {
        if(array_keys($members)!==array_keys($web))throw SifException::conflict('Grouped WEB scope changed');
        $paid=GroupedUc004Coverage::paidByMember($db,$invoice,$members,false);
        $targets=[];
        foreach($members as $id=>$member){
            $row=$web[$id];$due=self::cents($member['TOTAL']);
            if(self::id($row['IDPAG'])!==self::id($member['IDPAG']))throw SifException::conflict('Grouped WEB identity changed');
            if($due===0||$paid[$id]>$due||!in_array($row['INSC CURS']??null,['0','1','M'],true)
                ||($member['TOTAL']!==$member['ORIGINAL_TOTAL']&&self::cents($row['A_PAGAR'])!==$due)){
                $targets[$id]=['skip'=>true];continue;
            }
            if(self::cents($row['A_PAGAR'])!==$due){
                $residual=PartialInvoiceLinkRemainder::settled($db,$invoice,$id,self::id($row['IDPAG']),false);
                if(!$residual||$residual['covered']!==$due||$residual['contract']!==self::cents($row['A_PAGAR']))
                    throw SifException::conflict('Grouped WEB contract changed');
                $due=$residual['contract'];
            }
            $other=$db->prepare("SELECT COUNT(*) FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
              WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? AND r.UUID_FACTURA NOT IN (?,?) AND f.ESTAT_FACTURA='ISSUED'
              AND f.TIPUS_SERIE<>'R'");
            $other->execute([$id,$invoice,$member['FISCAL_DOCUMENT']]);
            if((string)$other->fetchColumn()!=='0')throw SifException::conflict('Other issued coverage requires reconciliation');
            $foreign=$db->prepare("SELECT COUNT(*) FROM payment_transaction p WHERE p.IDPAG=? AND p.ESTAT='CONFIRMED'
              AND NOT EXISTS(SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=?)");
            $foreign->execute([self::id($row['IDPAG']),$invoice]);
            if((string)$foreign->fetchColumn()!=='0')throw SifException::conflict('Other source money requires reconciliation');
            $source=InvoicePaymentLinkScope::projectionFundSource($db,$invoice);
            $date=$db->prepare("SELECT MAX(p.DATA_MOVIMENT) FROM ".$source." m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
              WHERE m.UUID_FACTURA=? AND m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION') AND p.ESTAT='CONFIRMED'");
            $date->execute([$invoice,$id]);$last=$date->fetchColumn();
            if($paid[$id]>0&&(!is_string($last)||preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D',$last)!==1))
                throw SifException::conflict('Missing confirmed member payment date');
            $targets[$id]=['paid'=>$paid[$id],'due'=>$due,'date'=>$last?:null];
        }
        return $targets;
    }

    private static function cents(mixed $value): int { return StrictMoneyCents::parse(ExactSqlDecimal::normalize($value)); }
    private static function add(int $left, int $right): int {
        if (($right > 0 && $left > PHP_INT_MAX - $right) || ($right < 0 && $left < PHP_INT_MIN - $right)) throw SifException::conflict('Projection amount overflow');
        return $left + $right;
    }
    private static function money(int $value): string { return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT); }
    private static function id(mixed $value): int {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value) || (int) $value <= 0 || (string) (int) $value !== (string) $value) throw SifException::conflict('Invalid source identity');
        return (int) $value;
    }
    private static function uuid(mixed $value): string {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) throw SifException::validation('Invalid fiscal UUID');
        return $value;
    }
}
