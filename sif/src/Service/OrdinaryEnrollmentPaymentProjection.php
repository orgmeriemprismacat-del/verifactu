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
        $engine = $web->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
        $engine->execute();
        $engines = $engine->fetchAll(PDO::FETCH_ASSOC);
        if (count($engines) !== 1 || strtoupper((string) ($engines[0]['ENGINE'] ?? '')) !== 'INNODB') throw SifException::conflict('Transactional WEB enrollment table required');
        $ids = $this->ids($sif, $invoice);
        foreach ($expectedIdpags as $id => $idpag) {
            if (!in_array($id, $ids, true) || !is_int($idpag) || $idpag <= 0) throw SifException::conflict('Course invoice identity mismatch');
        }
        // QA-only adoption: use the same DEV transitional restriction as the
        // central payment fence. Do not treat this as all-channel coverage.
        $transitionalFence = getenv('SIF_ENV') === 'development'
            && getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') === '1';
        $locks = [];
        try {
            foreach ($ids as $id) {
                $name = 'SIF.CURS.' . substr(hash('sha256', (string) $id), 0, 40);
                $lock = $sif->prepare('SELECT GET_LOCK(?, 10)');
                $lock->execute([$name]);
                if ((string) $lock->fetchColumn() !== '1') throw SifException::conflict('Enrollment projection lock unavailable');
                $locks[] = $name;
            }
            if ($transitionalFence) {
                // Same order as shared recover: advisory locks -> SIF FLOW
                // -> WEB rows. Do not wait on FLOW while holding WEB rows.
                if (!class_exists(TransitionalEnrollmentPaymentProjection::class)
                    || $sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
                    || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
                    throw SifException::unavailable('Shared transitional projection fence unavailable');
                }
                // assertNoPending may do a nonlocking documentary pre-read
                // before FLOW. Avoid freezing that earlier snapshot; all
                // adopted writers serialize on FLOW until WEB COMMIT.
                if ($sif->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') === false
                    || !$sif->beginTransaction() || !$sif->inTransaction()) {
                    throw SifException::conflict('SIF projection fence transaction unavailable');
                }
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif, $ids);
            }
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
                    || !in_array($row['TIPUS_INSC'] ?? null, [null, ''], true)
                    || !in_array($row['INSC CURS'] ?? null, ['0', '1', 'M'], true)) {
                    throw SifException::conflict('Dedicated enrollment lifecycle projection required');
                }
                self::id($row['IDPAG'] ?? null);
                if (isset($expectedIdpags[$id]) && self::id($row['IDPAG']) !== $expectedIdpags[$id]) throw SifException::conflict('Course enrollment payment identity changed');
                $rows[$id] = $row;
            }
            // Open the SIF read snapshot ONLY AFTER every WEB lock. A later
            // projector can never publish an older pre-lock snapshot over us.
            if (!$transitionalFence && !$sif->beginTransaction()) throw SifException::conflict('SIF projection snapshot unavailable');
            if (!$sif->inTransaction()) throw SifException::conflict('SIF projection transaction lost');
            if ($this->ids($sif, $invoice) !== $ids) throw SifException::conflict('Invoice enrollment topology changed');
            $targets = $this->readTargets($sif, $invoice, $rows);
            if (!$transitionalFence && !$sif->commit()) throw SifException::conflict('SIF projection snapshot could not close');

            $result = [];
            foreach ($rows as $id => $row) {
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
            if ($transitionalFence && !$sif->inTransaction()) throw SifException::conflict('SIF projection fence transaction lost');
            if (!$web->commit()) throw SifException::conflict('WEB projection commit acknowledgement unavailable');
            if ($transitionalFence && (!$sif->commit() || $sif->inTransaction())) {
                // WEB may already be committed. Recover only this invoice;
                // never repeat the payment or release a fabricated ACK.
                throw SifException::conflict('WEB projection committed; SIF fence completion uncertain');
            }
            return ['ok' => true, 'uuid_factura' => $invoice, 'enrollments' => $result];
        } catch (\Throwable $error) {
            if ($transitionalFence) {
                // Keep FLOW until WEB cleanup. A cleanup error is not an ACK.
                try {
                    if ($web->inTransaction()) $web->rollBack();
                } finally {
                    if ($sif->inTransaction()) $sif->rollBack();
                }
            } else {
                if ($sif->inTransaction()) $sif->rollBack();
                if ($web->inTransaction()) $web->rollBack();
            }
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
        if ($ids === [] || count($ids) > 200 || count(array_unique($ids)) !== count($ids)) throw SifException::conflict('Invalid bounded enrollment coverage');
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function readTargets(PDO $db, string $invoice, array $web): array
    {
        $stmt = $db->prepare('SELECT TOTAL, ESTAT_FACTURA, TIPUS_FACTURA, TIPUS_SERIE FROM factura WHERE UUID_FACTURA = ?');
        $stmt->execute([$invoice]);
        $fiscal = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($fiscal) || ($fiscal['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || ($fiscal['TIPUS_FACTURA'] ?? null) !== 'F1' || ($fiscal['TIPUS_SERIE'] ?? null) !== 'A') {
            throw SifException::conflict('Ordinary issued invoice required for WEB projection');
        }
        $stmt = $db->prepare('SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA = ?');
        $stmt->execute([$invoice]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $relation) {
            if (!in_array($relation['SOURCE_TYPE'] ?? null, ['INSCRIPCIO', 'CURS', 'COURSE'], true)) throw SifException::conflict('Dedicated source projection required');
        }
        $stmt = $db->prepare('SELECT ID, ORDRE, TOTAL, SOURCE_TYPE, SOURCE_ID FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID');
        $stmt->execute([$invoice]);
        $lines = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $line) {
            $id = self::id($line['SOURCE_ID'] ?? null);
            if (!isset($web[$id]) || ($line['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO') throw SifException::conflict('Unassigned fiscal coverage');
            $lines[$id][] = $line;
        }
        $targets = $anchors = [];
        $total = 0;
        foreach ($web as $id => $row) {
            $net = EnrollmentInvoiceNetCapacity::resolve($lines[$id] ?? [], $id);
            $due = self::cents($net['TOTAL']);
            if ($due !== self::cents($row['A_PAGAR'] ?? null)) throw SifException::conflict('WEB contract differs from immutable fiscal net');
            $anchors[self::id($net['ID'])] = $id;
            $targets[$id] = ['paid' => 0, 'due' => $due, 'date' => null];
            $total = self::add($total, $due);
            $stmt = $db->prepare("SELECT COUNT(*) FROM factura_linia fl JOIN factura f ON f.UUID_FACTURA = fl.UUID_FACTURA
                WHERE fl.SOURCE_TYPE = 'INSCRIPCIO' AND fl.SOURCE_ID = ? AND fl.UUID_FACTURA <> ? AND f.ESTAT_FACTURA = 'ISSUED'");
            $stmt->execute([$id, $invoice]);
            if ((string) $stmt->fetchColumn() !== '0') throw SifException::conflict('Enrollment has another issued invoice; lifecycle reconciliation required');
            $stmt = $db->prepare("SELECT COUNT(*) FROM payment_transaction pt WHERE pt.IDPAG = ? AND pt.ESTAT = 'CONFIRMED'
                AND NOT EXISTS (SELECT 1 FROM payment_allocation pa WHERE pa.UUID_PAYMENT = pt.UUID_PAYMENT AND pa.UUID_FACTURA = ?)");
            $stmt->execute([self::id($row['IDPAG']), $invoice]);
            if ((string) $stmt->fetchColumn() !== '0') throw SifException::conflict('Confirmed source payments lack invoice attribution');
        }
        if ($total !== self::cents($fiscal['TOTAL'] ?? null)) throw SifException::conflict('Fiscal total and enrollment capacities disagree');

        $stmt = $db->prepare("SELECT pa.UUID_PAYMENT, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
            pt.IMPORT AS PAYMENT_TOTAL, pt.ESTAT, pt.TIPUS_MOVIMENT, pt.DATA_MOVIMENT,
            (SELECT COUNT(*) FROM payment_allocation charge_scope
             WHERE charge_scope.UUID_PAYMENT = pt.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT
            FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED' ORDER BY pa.UUID_PAYMENT");
        $stmt->execute([$invoice]);
        $payments = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $payment) {
            $uuid = self::uuid($payment['UUID_PAYMENT'] ?? null);
            if (isset($payments[$uuid]) || !in_array($payment['TIPUS_MOVIMENT'] ?? null, ['CHARGE', 'COMPENSATION', 'REFUND'], true)
                || self::cents($payment['IMPORT_ASSIGNAT'] ?? null) <= 0
                || !is_string($payment['DATA_MOVIMENT'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $payment['DATA_MOVIMENT']) !== 1) throw SifException::conflict('Invalid confirmed invoice allocation');
            // Check EVERY committed CHARGE included in the invoice snapshot,
            // not just the receipt that triggered this postcommit callback.
            // A historical installment/shared/partial CHARGE cannot become
            // a verified ordinary WEB summary through another ordinary ACK.
            if (($payment['TIPUS_MOVIMENT'] ?? null) === 'CHARGE') {
                Uc002OrdinaryInvoiceChargeScope::assert(
                    $payment,
                    self::cents($payment['IMPORT_ASSIGNAT'] ?? null),
                    self::cents($payment['PAYMENT_TOTAL'] ?? null)
                );
            }
            $payments[$uuid] = $payment + ['funded' => 0];
        }
        if ($payments === []) throw SifException::conflict('No confirmed attributed receipt to project');
        $stmt = $db->prepare('SELECT ID, UUID_PAYMENT, ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, MOVEMENT_TYPE, IMPORT, CURRENCY
            FROM enrollment_fund_movement WHERE UUID_FACTURA = ? ORDER BY ID');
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
            if (($anchors[self::id($fund['ID_FACTURA_LINIA'] ?? null)] ?? null) !== $id) throw SifException::conflict('Fund is not on its original enrollment anchor');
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
