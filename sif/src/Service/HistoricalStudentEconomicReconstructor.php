<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011: immutable, read-only student history reconstruction from snapshots.
 * NOT a payment writer, debt ledger, credit balance, invoice emitter or fiscal importer.
 * Money uses exact signed integer cents; an old enrollment field is NEVER a receipt.
 */
final class HistoricalStudentEconomicReconstructor
{
    public const CONTRACT = 'UC011-STUDENT-HISTORY-V1';

    /**
     * @param array<string,mixed> $bundle
     *  student_key, enrollments, relations, invoices, allocations, payments,
     *  optional lifecycle (independent reviewed evidence, not payment entries).
     */
    public function reconstruct(array $bundle): array
    {
        $key = $bundle['student_key'] ?? null;
        if (!is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1) {
            throw new \InvalidArgumentException('INVALID_STUDENT_HMAC_KEY');
        }
        foreach (['enrollments','relations','invoices','allocations','payments'] as $f) {
            if (!is_array($bundle[$f] ?? null) || !array_is_list($bundle[$f])) {
                throw new \InvalidArgumentException('INVALID_STUDENT_HISTORY_COLLECTION');
            }
        }
        $lifecycle = $bundle['lifecycle'] ?? [];
        if (!is_array($lifecycle) || !array_is_list($lifecycle)) {
            throw new \InvalidArgumentException('INVALID_LIFECYCLE_COLLECTION');
        }
        $enrollments = [];
        $issues = [];
        $events = [];
        $enrollmentSummaries = [];
        $totals = ['contracted_cents' => 0, 'legacy_paid_snapshot_cents' => 0,
            'sif_charge_cents' => 0, 'sif_refund_cents' => 0,
            'sif_compensation_cents' => 0];
        foreach ($bundle['enrollments'] as $row) {
            $this->row($row);
            $id = $this->positiveId($row['ID'] ?? null);
            if (isset($enrollments[$id])) {
                throw new \InvalidArgumentException('DUPLICATE_ENROLLMENT_ID');
            }
            $enrollments[$id] = $row;
            $contract = $this->money($row['A_PAGAR'] ?? null);
            $legacyPaid = $this->money($row['PAGAMENT'] ?? null);
            if ($contract < 0 || $legacyPaid < 0) {
                throw new \InvalidArgumentException('INVALID_ENROLLMENT_MONEY_SIGN');
            }
            $date = $this->date($row['DATA_INSC'] ?? null, true);
            if ($date === null) {
                $issues[] = $this->issue($id,'LEGACY_REGISTRATION_DATE_UNKNOWN');
            }
            $paidDate = $this->date($row['DATA_PAG'] ?? null, true);
            $cancel = $this->date($row['DATA_BAIXA'] ?? null, true);
            $fracc = $row['FRACCIONAT'] ?? null;
            if (!in_array($fracc, [0,1,'0','1',null,''], true)) {
                $issues[] = $this->issue($id,'INVALID_LEGACY_INSTALLMENT_FLAG');
            }
            $idpag = $this->nullableId($row['IDPAG'] ?? null);
            try { $group = $this->nullableId($row['FACTURA_RELACIONADA'] ?? null); }
            catch (\InvalidArgumentException) {
                $group = null;
                $issues[] = $this->issue($id,'INVALID_LEGACY_GROUP_REFERENCE');
            }
            $enrollmentSummaries[$id] = [
                'enrollment_id' => $id,
                'course_code' => $this->shortCode($row['CURS'] ?? null),
                'course_year' => $this->shortCode($row['ANY'] ?? null),
                'course_month' => $this->shortCode($row['MES'] ?? null),
                'inscription_type' => $this->shortCode($row['TIPUS_INSC'] ?? null),
                'enrolled_at' => $date,
                'idpag' => $idpag,
                'billing_group_id' => $group,
                'contracted_cents' => $contract,
                'legacy_paid_snapshot_cents' => $legacyPaid,
                'legacy_paid_at_indicator' => $paidDate,
                'installment_indicator' => $fracc === null || $fracc === '' ? null : (int)$fracc,
                // FRACCIO is text, not a financial movement. Do not echo arbitrary notes.
                'fraction_note_present' => trim((string)($row['FRACCIO'] ?? '')) !== '',
                'sif_charge_cents' => 0,
                'sif_refund_cents' => 0,
                'sif_compensation_cents' => 0,
                'sif_invoice_uuids' => [],
                'pending_balance_authoritative_cents' => null,
                'reconciliation_status' => 'REVIEW_REQUIRED',
            ];
            $totals['contracted_cents'] += $contract;
            $totals['legacy_paid_snapshot_cents'] += $legacyPaid;
            $events[] = $this->event('ENROLLMENT_SNAPSHOT',$id,$date,$contract,'LEGACY_SNAPSHOT_NOT_RECEIPT',null);
            if ($legacyPaid > 0 || $paidDate !== null) {
                $events[] = $this->event('LEGACY_PAYMENT_INDICATOR',$id,$paidDate,$legacyPaid,'NOT_CONFIRMED',null);
            }
            if ($cancel !== null) {
                $events[] = $this->event('CANCELLATION_INDICATOR',$id,$cancel,null,'NO_REFUND_INFERRED',null);
                $issues[] = $this->issue($id,'CANCELLATION_ECONOMIC_EFFECT_NOT_EVIDENCED');
            }
        }
        if (!$enrollments) {
            throw new \InvalidArgumentException('EMPTY_STUDENT_ENROLLMENTS');
        }
        $invoiceByUuid = [];
        foreach ($bundle['invoices'] as $row) {
            $this->row($row);
            $uuid = $this->uuid($row['UUID_FACTURA'] ?? null);
            if (isset($invoiceByUuid[$uuid])) throw new \InvalidArgumentException('DUPLICATE_INVOICE_UUID');
            $invoiceByUuid[$uuid] = $row;
        }
        $origins = [];
        foreach ($bundle['relations'] as $row) {
            $this->row($row);
            $uuid = $this->uuid($row['UUID_FACTURA'] ?? null);
            if (($row['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || ($row['RELATION_TYPE'] ?? null) !== 'ORIGIN') {
                continue; // A historical invoice ID or billing group is not a student link.
            }
            $id = $this->positiveId($row['SOURCE_ID'] ?? null);
            $origins[$uuid][$id] = true;
        }
        $paymentsByUuid = [];
        foreach ($bundle['payments'] as $row) {
            $this->row($row);
            $uuid = $this->uuid($row['UUID_PAYMENT'] ?? null);
            if (isset($paymentsByUuid[$uuid])) throw new \InvalidArgumentException('DUPLICATE_PAYMENT_UUID');
            $paymentsByUuid[$uuid] = $row;
        }
        $allocations = [];
        $seenAllocationId = [];
        $localAllocatedByPayment = [];
        $globalAllocatedByPayment = $bundle['payment_allocation_totals_cents'] ?? [];
        if (!is_array($globalAllocatedByPayment)) {
            throw new \InvalidArgumentException('INVALID_PAYMENT_CONSERVATION_EVIDENCE');
        }
        foreach ($globalAllocatedByPayment as $paymentUuid => $allocatedCents) {
            $this->uuid($paymentUuid);
            if (!is_int($allocatedCents) || $allocatedCents < 0) {
                throw new \InvalidArgumentException('INVALID_PAYMENT_CONSERVATION_EVIDENCE');
            }
        }
        // Tracks independently verified SIF allocations per linked invoice,
        // not a payment inferred from legacy PAGAMENT/DATA_PAG.
        $verifiedInvoiceLinks = [];
        foreach ($bundle['allocations'] as $row) {
            $this->row($row);
            $id = $this->positiveId($row['ID'] ?? null);
            if (isset($seenAllocationId[$id])) throw new \InvalidArgumentException('DUPLICATE_ALLOCATION_ID');
            $seenAllocationId[$id] = true;
            $uuid = $this->uuid($row['UUID_FACTURA'] ?? null);
            $paymentUuid = $this->uuid($row['UUID_PAYMENT'] ?? null);
            $allocatedCents = $this->money($row['IMPORT_ASSIGNAT'] ?? null);
            if ($allocatedCents <= 0) {
                throw new \InvalidArgumentException('INVALID_PAYMENT_ALLOCATION_AMOUNT');
            }
            $localAllocatedByPayment[$paymentUuid] =
                ($localAllocatedByPayment[$paymentUuid] ?? 0) + $allocatedCents;
            $allocations[$uuid][] = $row;
        }
        // The standalone read-model must fail closed on over-allocation. In a
        // per-student scope only part of a payment may be visible; the batch
        // runner supplies the globally verified allocation sum from all SIF
        // invoice allocations. Absence of that proof permits an exact local
        // sum, but never treats a partial local sum as conserved.
        foreach ($paymentsByUuid as $paymentUuid => $payment) {
            $localCents = $localAllocatedByPayment[$paymentUuid] ?? 0;
            $globalCents = $globalAllocatedByPayment[$paymentUuid] ?? $localCents;
            $totalCents = $this->money($payment['IMPORT'] ?? null);
            if ($totalCents <= 0 || $localCents > $globalCents
                || $globalCents > $totalCents) {
                throw new \InvalidArgumentException('SIF_PAYMENT_CONSERVATION_FAILED');
            }
        }
        // Scoped origins are supplied with global per-invoice cardinality. Never
        // infer a 1:1 link from the local student's filtered subset.
        $linked = [];
        foreach ($origins as $uuid => $identities) {
            foreach ($identities as $id => $_) {
                if (!isset($enrollments[$id])) continue;
                $linked[$id][$uuid] = true;
                if (count($identities) !== 1) {
                    $issues[] = $this->issue($id,'SHARED_INVOICE_UNALLOCATABLE');
                    continue;
                }
                $invoice = $invoiceByUuid[$uuid] ?? null;
                if ($invoice === null) {
                    $issues[] = $this->issue($id,'MISSING_SIF_INVOICE');
                    continue;
                }
                if (($invoice['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                    || ($invoice['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                    || ($invoice['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                    $issues[] = $this->issue($id,'INVOICE_FISCAL_CLASSIFICATION_REVIEW');
                    continue;
                }
                foreach ($allocations[$uuid] ?? [] as $allocation) {
                    $paymentUuid = $allocation['UUID_PAYMENT'];
                    $payment = $paymentsByUuid[$paymentUuid] ?? null;
                    if ($payment === null || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
                        || !in_array($payment['TIPUS_MOVIMENT'] ?? null,
                            ['CHARGE','REFUND','COMPENSATION'], true)) {
                        $issues[] = $this->issue($id,'PAYMENT_ALLOCATION_UNVERIFIED');
                        continue;
                    }
                    $amount = $this->money($allocation['IMPORT_ASSIGNAT'] ?? null);
                    if ($amount <= 0) {
                        $issues[] = $this->issue($id,'INVALID_PAYMENT_ALLOCATION_AMOUNT');
                        continue;
                    }
                    $paymentTotal = $this->money($payment['IMPORT'] ?? null);
                    if ($paymentTotal <= 0) {
                        $issues[] = $this->issue($id,'INVALID_SIF_PAYMENT_AMOUNT');
                        continue;
                    }
                    // The amount attributed to this invoice remains valid
                    // SIF evidence, but an incomplete whole-payment allocation
                    // must never turn a numeric coincidence into a match.
                    $allocatedTotal = $globalAllocatedByPayment[$paymentUuid]
                        ?? $localAllocatedByPayment[$paymentUuid] ?? 0;
                    if ($allocatedTotal !== $paymentTotal) {
                        $issues[] = $this->issue($id, 'SIF_PAYMENT_ALLOCATION_INCOMPLETE');
                    }
                    // One payment can cover multiple invoices: use the
                    // globally checked sum, not just this student's subset.
                    $kind = $payment['TIPUS_MOVIMENT'];
                    $field = match($kind) {
                        'CHARGE' => 'sif_charge_cents',
                        'REFUND' => 'sif_refund_cents',
                        'COMPENSATION' => 'sif_compensation_cents',
                    };
                    $enrollmentSummaries[$id][$field] += $amount;
                    $totals[$field] += $amount;
                    $verifiedInvoiceLinks[$id][$uuid] = true;
                    $events[] = $this->event('SIF_' . $kind,$id,
                        $this->date($payment['DATA_MOVIMENT'] ?? null,false),$amount,
                        ($payment['SOURCE_CHANNEL'] ?? null) === 'MIGRACIO'
                            ? 'SIF_CONFIRMED_MIGRATION_PROVENANCE'
                            : 'SIF_CONFIRMED_OTHER_SOURCE',
                        ['uuid_payment' => $paymentUuid, 'uuid_factura' => $uuid,
                         'allocation_id' => $this->positiveId($allocation['ID'])]);
                }
            }
        }
        foreach ($lifecycle as $row) {
            $this->row($row);
            $id = $this->positiveId($row['source_enrollment_id'] ?? null);
            if (!isset($enrollments[$id])) throw new \InvalidArgumentException('LIFECYCLE_FOREIGN_ENROLLMENT');
            $type = strtoupper(trim((string)($row['kind'] ?? '')));
            if (!in_array($type,['COURSE_CHANGE','CANCELLATION','TRANSFER','MANAGEMENT_FEE',
                'CREDIT','REFUND_CLAIM','COMPENSATION'],true)) {
                throw new \InvalidArgumentException('INVALID_LIFECYCLE_KIND');
            }
            $evidence = $row['evidence_sha256'] ?? null;
            if (!is_string($evidence) || preg_match('/^[a-f0-9]{64}$/D',$evidence)!==1
                || trim((string)($row['evidence_ref'] ?? '')) === '') {
                throw new \InvalidArgumentException('MISSING_LIFECYCLE_EVIDENCE');
            }
            $amount = array_key_exists('amount',$row) && $row['amount'] !== null
                ? $this->money($row['amount']) : null;
            $target = $this->nullableId($row['target_enrollment_id'] ?? null);
            if ($target !== null && !isset($enrollments[$target])) {
                $issues[] = $this->issue($id,'LIFECYCLE_TARGET_OUTSIDE_STUDENT_SCOPE');
            }
            $events[] = $this->event('REFERENCED_'.$type,$id,$this->date($row['date'] ?? null,false),
                $amount,'EVIDENCE_REFERENCE_REVIEW_REQUIRED_NOT_SIF_PAYMENT',
                ['target_enrollment_id'=>$target,'evidence_sha256'=>$evidence]);
            $issues[] = $this->issue($id,'LIFECYCLE_NO_AUTOMATIC_FUND_POSTING');
        }
        // Include lifecycle and all pre-existing integrity issues BEFORE
        // determining any positive technical-match label.
        $reviewIssuesByEnrollment = [];
        foreach ($issues as $issue) {
            $reviewIssuesByEnrollment[$issue['enrollment_id']] = true;
        }
        foreach ($enrollmentSummaries as $id => &$s) {
            $s['sif_invoice_uuids'] = array_keys($linked[$id] ?? []);
            sort($s['sif_invoice_uuids'], SORT_STRING);
            $net = $s['sif_charge_cents'] + $s['sif_compensation_cents'] - $s['sif_refund_cents'];
            $s['sif_net_attributed_cents'] = $net;
            $s['legacy_vs_sif_net_difference_cents'] = $s['legacy_paid_snapshot_cents'] - $net;
            // This is NOT an authoritative debt: old cancellation/discounts,
            // transfers, fees, past credit and other origins are not yet verified.
            $s['indicative_uncovered_cents'] = max(0, $s['contracted_cents'] - $net);
            // A numerical equality is not a technical match when a linked
            // invoice has no verified allocation, is shared/unassignable,
            // fails its fiscal classification, or has another review issue.
            // This remains a read-only technical indicator, never bank/fiscal
            // evidence or an authoritative debt balance.
            $linkedInvoices = $linked[$id] ?? [];
            $verifiedInvoices = $verifiedInvoiceLinks[$id] ?? [];
            $allLinkedInvoicesEvidenced = $linkedInvoices !== []
                && count($linkedInvoices) === count($verifiedInvoices);
            $s['reconciliation_status'] = $s['legacy_vs_sif_net_difference_cents'] === 0
                && $allLinkedInvoicesEvidenced
                && !isset($reviewIssuesByEnrollment[$id])
                    ? 'TECHNICAL_MATCH_REVIEW_REQUIRED' : 'REVIEW_REQUIRED';
            if ($s['legacy_vs_sif_net_difference_cents'] !== 0) {
                $issues[] = $this->issue($id,'LEGACY_PAID_SNAPSHOT_DIFFERS_FROM_SIF');
            }
            if ($s['sif_invoice_uuids'] === [] && $s['legacy_paid_snapshot_cents'] > 0) {
                $issues[] = $this->issue($id,'LEGACY_PAID_WITHOUT_EXACT_SIF_INVOICE');
            }
        }
        unset($s);
        usort($events,static fn(array $a,array $b):int => [($a['date'] ?? ''),$a['enrollment_id'],$a['type'],($a['reference']['allocation_id'] ?? 0)]
            <=> [($b['date'] ?? ''),$b['enrollment_id'],$b['type'],($b['reference']['allocation_id'] ?? 0)]);
        usort($issues,static fn(array $a,array $b):int => [$a['enrollment_id'],$a['code']] <=> [$b['enrollment_id'],$b['code']]);
        $dedupe = []; $clean = [];
        foreach ($issues as $issue) {
            $sig = $issue['enrollment_id'].'|'.$issue['code'];
            if (isset($dedupe[$sig])) continue;
            $dedupe[$sig]=true;$clean[]=$issue;
        }
        ksort($enrollmentSummaries, SORT_NUMERIC);
        $result = [
            'contract'=>self::CONTRACT,
            'student_key'=>$key,
            'read_only'=>true,
            'economic_ledger_mutations'=>false,
            'fiscal_ledger_mutations'=>false,
            'fully_reconciled'=>false,
            'authoritative_pending_balance_cents'=>null,
            'enrollment_count'=>count($enrollmentSummaries),
            'enrollments'=>array_values($enrollmentSummaries),
            'totals'=>$totals,
            'events'=>$events,
            'issues'=>$clean,
            'requires_review'=>true,
        ];
        $result['projection_sha256'] = hash('sha256',json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        return $result;
    }

    private function event(string $type,int $id,?string $date,?int $cents,string $confidence,?array $ref):array
    {
        return ['type'=>$type,'enrollment_id'=>$id,'date'=>$date,'amount_cents'=>$cents,
            'evidence_class'=>$confidence,'reference'=>$ref];
    }
    private function issue(int $id,string $code):array
    { return ['enrollment_id'=>$id,'code'=>$code]; }
    private function row(mixed $row):void
    { if (!is_array($row)||array_is_list($row)) throw new \InvalidArgumentException('INVALID_ROW_SHAPE'); }
    private function uuid(mixed $v):string
    { if(!is_string($v)||!preg_match('/^[a-zA-Z0-9_-]{3,80}$/D',$v)) throw new \InvalidArgumentException('INVALID_UUID_TOKEN'); return $v; }
    private function positiveId(mixed $v):int
    {
        if (!is_int($v) && !(is_string($v)&&ctype_digit($v))) throw new \InvalidArgumentException('INVALID_TECHNICAL_ID');
        $s=ltrim((string)$v,'0');
        if($s===''||strlen($s)>18||(strlen($s)===18&&strcmp($s,'999999999999999999')>0)) throw new \InvalidArgumentException('INVALID_TECHNICAL_ID');
        $i=(int)$s;
        if($i<1)throw new \InvalidArgumentException('INVALID_TECHNICAL_ID');
        return $i;
    }
    private function nullableId(mixed $v):?int
    { return $v===null||$v===''||$v==='0'||$v===0 ? null : $this->positiveId($v); }
    public function money(mixed $v):int
    {
        if (!is_string($v)&&!is_int($v)) throw new \InvalidArgumentException('INVALID_EXACT_MONEY');
        $s=(string)$v;
        if(!preg_match('/^-?(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',$s,$m))
            throw new \InvalidArgumentException('INVALID_EXACT_MONEY');
        $negative=str_starts_with($s,'-');
        $unit=ltrim($s,'-');
        $decimal=explode('.',$unit,2);
        $cents=(int)$decimal[0]*100+(int)str_pad($decimal[1]??'',2,'0',STR_PAD_RIGHT);
        return $negative ? -$cents : $cents;
    }
    private function date(mixed $v,bool $optional):?string
    {
        if ($optional && ($v===null||$v===''||$v==='0000-00-00'||$v==='0000-00-00 00:00:00')) return null;
        if(!is_string($v)||!preg_match('/^\d{4}-\d\d-\d\d(?: \d\d:\d\d:\d\d)?$/D',$v))
            throw new \InvalidArgumentException('INVALID_HISTORY_DATE');
        $format=strlen($v)===10?'Y-m-d':'Y-m-d H:i:s';
        $dt=\DateTimeImmutable::createFromFormat('!'.$format,$v, new \DateTimeZone('Europe/Madrid'));
        if($dt===false||$dt->format($format)!==$v)throw new \InvalidArgumentException('INVALID_HISTORY_DATE');
        return $v;
    }
    private function shortCode(mixed $s):?string
    {
        if($s===null||$s==='')return null;
        if(!is_string($s)&&!is_int($s))throw new \InvalidArgumentException('INVALID_SOURCE_CODE');
        $s=trim((string)$s);
        if(strlen($s)>24||!preg_match('/^[a-zA-Z0-9_-]+$/D',$s))throw new \InvalidArgumentException('INVALID_SOURCE_CODE');
        return $s;
    }
}
