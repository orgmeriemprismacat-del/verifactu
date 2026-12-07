<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * One immutable SIF evidence attachment for one commercial approval.
 * UUID_PAYMENT on the approval is an anchor, not a one-payment limitation.
 * This records an observed N:M graph; it never allocates the discount, proves
 * a payer, changes a fiscal document or establishes spendable surplus.
 *
 * Only the validated result of LateDiscountPostpaymentApprovalEvidenceReader
 * may be supplied. The caller owns the transaction and rolls it back on error.
 * No HTTP input or second commercial decision is accepted here.
 */
final class LateDiscountPostpaymentCoverageJournal
{
    private const VERSION = 'UC090_SIF_COVERAGE_V1';
    private const MAX_NODES = 300;
    private const MAX_JSON_BYTES = 1048576;

    /** Freeze with a NEW approval, or return its already frozen attachment. */
    public function record(\PDO $db, array $approval, bool $approvalReused): array
    {
        $binding = $this->binding($db, $approval);
        $stored = $this->stored($db, $binding['approval_id']);
        if ($stored !== null) {
            $snapshot = $this->decode($stored, $binding);
            // Recovery of an acknowledgement never refreshes or replaces the
            // evidence with the current ledger. Revalidation is inspect().
            return $this->result($snapshot, true, null);
        }
        if ($approvalReused) {
            throw new \DomainException('UC090 existing approval has no frozen N:M coverage; explicit review is required.');
        }
        $evidence = $this->collect($db, $binding['id_insc'], $binding['anchor_uuid_payment']);
        $snapshot = [
            'contract_version' => self::VERSION,
            'approval' => $binding,
            'captured_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            'evidence' => $evidence,
            'evidence_hash' => self::digest($evidence),
        ];
        $json = self::json($snapshot);
        $hash = hash('sha256', $json);
        $stmt = $db->prepare('INSERT INTO uc090_postpayment_coverage '
            . '(APPROVAL_ID,APPROVAL_SNAPSHOT_HASH,CONTRACT_VERSION,SNAPSHOT_JSON,SNAPSHOT_HASH,CAPTURED_AT) '
            . 'VALUES (?,?,?,?,?,?)');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([
            $binding['approval_id'], $binding['approval_snapshot_hash'], self::VERSION,
            $json, $hash, $snapshot['captured_at'],
        ]) || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 N:M evidence attachment was not persisted.');
        }
        return $this->result($snapshot, false, null);
    }

    /** Compare live, locked SIF evidence with the immutable recorded graph. */
    public function inspect(\PDO $db, array $approval): array
    {
        $binding = $this->binding($db, $approval);
        $stored = $this->stored($db, $binding['approval_id']);
        if ($stored === null) {
            throw new \DomainException('UC090 approval has no frozen N:M coverage.');
        }
        $snapshot = $this->decode($stored, $binding);
        $current = $this->collect($db, $binding['id_insc'], $binding['anchor_uuid_payment']);
        $result = $this->result($snapshot, true,
            hash_equals($snapshot['evidence_hash'], self::digest($current)));
        $result['current_evidence_hash'] = self::digest($current);
        return $result;
    }

    /**
     * Internal-only source for arithmetic diagnostics. The locked SIF graph
     * must still match the immutable approval attachment. Never expose this
     * raw snapshot to HTTP or treat it as a settled/verified payout.
     */
    public function inspectFrozenEvidenceForPreview(\PDO $db, array $approval): array
    {
        $binding = $this->binding($db, $approval);
        $stored = $this->stored($db, $binding['approval_id']);
        if ($stored === null) {
            throw new \DomainException('UC090 frozen coverage is missing.');
        }
        $snapshot = $this->decode($stored, $binding);
        $current = $this->collect($db, $binding['id_insc'], $binding['anchor_uuid_payment']);
        if (!hash_equals($snapshot['evidence_hash'], self::digest($current))) {
            throw new \DomainException('UC090 coverage drift requires explicit review before preview.');
        }
        return [
            'status' => 'FROZEN_EVIDENCE_PREVIEW_ONLY',
            'approval_id' => $binding['approval_id'],
            'source_fingerprint' => self::digest($snapshot),
            'recorded_evidence_hash' => $snapshot['evidence_hash'],
            'evidence' => $snapshot['evidence'],
            'reconciliation_complete' => false,
            'financial_effect_authorized' => false,
            'fiscal_effect_authorized' => false,
        ];
    }

    private function collect(\PDO $db, int $idInsc, string $anchor): array
    {
        $ledger = (new LateDiscountSifLedgerEvidenceReader())->inspect($db, $idInsc);
        $funds = [];
        foreach ($ledger['fund_movements'] as $row) {
            $id = self::uuid($row['UUID_MOVEMENT'] ?? null);
            if (isset($funds[$id])) throw new \DomainException('UC090 duplicate fund movement.');
            $funds[$id] = $row;
        }
        // Walk existing provenance and reversals in both directions. A refund
        // or a reversal can have NULL/different ID_INSC and still consume one
        // of the captured lots. Bounded traversal avoids a silent partial graph.
        $provenance = [];
        $visited = [];
        $invoiceIds = array_fill_keys(array_keys($ledger['invoice_composition']), true);
        $paymentIds = [];
        $invoices = [];
        $rectifications = [];
        $payments = [];
        $chargeScopes = [];
        $paymentAllocations = [];
        $creditIds = [];
        $credits = [];
        // Reach a fixed point: a shared payment can expose another invoice,
        // another lot or a reversal outside the original enrollment. All those
        // references must also participate in the frozen graph and re-read.
        do {
            while (count($visited) < count($funds)) {
                self::bound(count($funds));
                $pending = array_diff(array_keys($funds), array_keys($visited));
                sort($pending, SORT_STRING);
                foreach ($pending as $movementId) {
                    $visited[$movementId] = true;
                    $neighbors = $this->rows($db,
                        'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, '
                        . 'ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY, REVERSES_UUID_MOVEMENT '
                        . 'FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT = ? '
                        . 'ORDER BY ID LIMIT 301 FOR UPDATE', [$movementId]);
                    $edges = $this->rows($db,
                        'SELECT ID, UUID_MOVEMENT, UUID_SOURCE_MOVEMENT, RELATION_TYPE, ORDRE, IMPORT '
                        . 'FROM enrollment_fund_movement_provenance '
                        . 'WHERE UUID_MOVEMENT = ? OR UUID_SOURCE_MOVEMENT = ? '
                        . 'ORDER BY ID LIMIT 301 FOR UPDATE', [$movementId, $movementId]);
                    foreach ($edges as $edge) {
                        $consumer = self::uuid($edge['UUID_MOVEMENT'] ?? null);
                        $source = self::uuid($edge['UUID_SOURCE_MOVEMENT'] ?? null);
                        if ($consumer === $source || ($consumer !== $movementId && $source !== $movementId)
                            || ($edge['RELATION_TYPE'] ?? null) !== 'CONSUMES') {
                            throw new \DomainException('UC090 inconsistent fund provenance.');
                        }
                        $provenance[(string)self::positive($edge['ID'] ?? null)] = $edge;
                        foreach ([$consumer, $source] as $neighborId) {
                            if (!isset($funds[$neighborId])) $neighbors[] = $this->fund($db, $neighborId);
                        }
                    }
                    $reverseOf = $funds[$movementId]['REVERSES_UUID_MOVEMENT'] ?? null;
                    if ($reverseOf !== null && !isset($funds[self::uuid($reverseOf)])) {
                        $neighbors[] = $this->fund($db, self::uuid($reverseOf));
                    }
                    foreach ($neighbors as $row) {
                        $id = self::uuid($row['UUID_MOVEMENT'] ?? null);
                        if (isset($funds[$id]) && self::canonical($funds[$id]) !== self::canonical($row)) {
                            throw new \DomainException('UC090 fund evidence changed during capture.');
                        }
                        $funds[$id] = $row;
                    }
                    self::bound(count($provenance));
                    self::bound(count($funds));
                }
            }
            ksort($funds, SORT_STRING);
            ksort($provenance, SORT_NUMERIC);

            foreach ($funds as $row) {
                if (($row['UUID_FACTURA'] ?? null) !== null) $invoiceIds[self::uuid($row['UUID_FACTURA'])] = true;
                if (($row['UUID_PAYMENT'] ?? null) !== null) $paymentIds[self::uuid($row['UUID_PAYMENT'])] = true;
                if (($row['UUID_CREDIT'] ?? null) !== null) $creditIds[self::uuid($row['UUID_CREDIT'])] = true;
            }
            // Rectifying invoices are included even if they have no independent
            // INSCRIPCIO relation; their sign/type is NOT classified by this reader.
            while (count($invoices) < count($invoiceIds)) {
                self::bound(count($invoiceIds));
                $pending = array_diff(array_keys($invoiceIds), array_keys($invoices));
                sort($pending, SORT_STRING);
                foreach ($pending as $invoiceId) {
                    $header = $this->one($db,
                        'SELECT UUID_FACTURA, ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT '
                        . 'FROM factura WHERE UUID_FACTURA = ? LIMIT 2 FOR UPDATE', [$invoiceId]);
                    if ($header === null || self::uuid($header['UUID_FACTURA'] ?? null) !== $invoiceId) {
                        throw new \DomainException('UC090 referenced invoice is missing.');
                    }
                    $lines = $this->rows($db,
                        'SELECT ID, UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, TOTAL '
                        . 'FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$invoiceId]);
                    $allocations = $this->rows($db,
                        'SELECT ID, UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO '
                        . 'FROM payment_allocation WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$invoiceId]);
                    foreach ($allocations as $row) {
                        if (self::uuid($row['UUID_FACTURA'] ?? null) !== $invoiceId) {
                            throw new \DomainException('UC090 payment allocation belongs to another invoice.');
                        }
                        $paymentIds[self::uuid($row['UUID_PAYMENT'] ?? null)] = true;
                    }
                    $invoices[$invoiceId] = ['header' => $header, 'lines' => $lines, 'allocations' => $allocations];
                    $edges = $this->rows($db,
                        'SELECT ID, UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO '
                        . 'FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA = ? '
                        . 'OR UUID_FACTURA_RECTIFICADA = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$invoiceId, $invoiceId]);
                    foreach ($edges as $edge) {
                        $corrector = self::uuid($edge['UUID_FACTURA_RECTIFICATIVA'] ?? null);
                        $corrected = self::uuid($edge['UUID_FACTURA_RECTIFICADA'] ?? null);
                        if ($corrector === $corrected || ($invoiceId !== $corrector && $invoiceId !== $corrected)) {
                            throw new \DomainException('UC090 invalid correction relation.');
                        }
                        $invoiceIds[$corrector] = $invoiceIds[$corrected] = true;
                        $rectifications[(string)self::positive($edge['ID'] ?? null)] = $edge;
                    }
                    self::bound(count($rectifications));
                }
            }
            ksort($invoices, SORT_STRING);
            ksort($rectifications, SORT_NUMERIC);
            ksort($paymentIds, SORT_STRING);
            self::bound(count($paymentIds));
            foreach ($paymentIds as $paymentId => $_) {
                if (isset($payments[$paymentId])) continue;
                $payment = $this->one($db,
                    'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, IDPAG, DATA_MOVIMENT, PROVIDER_REF '
                    . 'FROM payment_transaction WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE', [$paymentId]);
                if ($payment === null || self::uuid($payment['UUID_PAYMENT'] ?? null) !== $paymentId) {
                    throw new \DomainException('UC090 referenced transaction is missing.');
                }
                $payments[$paymentId] = $payment;
                if (($payment['TIPUS_MOVIMENT'] ?? null) === 'COMPENSATION') {
                    // Canonical COMP| receipts identify an application, not
                    // the credit UUID. Resolve its locked funding identity.
                    $creditId = (new LateDiscountCompensationCreditResolver())
                        ->creditForPayment($db, $paymentId);
                    $creditIds[$creditId] = true;
                }
                if (($payment['TIPUS_MOVIMENT'] ?? null) === 'CHARGE' && ($payment['ESTAT'] ?? null) === 'CONFIRMED') {
                    // The whole CHARGE is checked, including allocations belonging
                    // to other PACK/GRUP members. A per-enrollment sum is insufficient.
                    $chargeScopes[$paymentId] = (new LateDiscountPaymentScopeReader())->inspect($db, $paymentId);
                }
                $allocations = $this->rows($db,
                    'SELECT ID, UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO '
                    . 'FROM payment_allocation WHERE UUID_PAYMENT = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$paymentId]);
                foreach ($allocations as $row) {
                    if (self::uuid($row['UUID_PAYMENT'] ?? null) !== $paymentId) {
                        throw new \DomainException('UC090 global allocation belongs to another payment.');
                    }
                    $invoiceIds[self::uuid($row['UUID_FACTURA'] ?? null)] = true;
                }
                $paymentAllocations[$paymentId] = $allocations;
                $paymentFunds = $this->rows($db,
                    'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, '
                    . 'ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY, REVERSES_UUID_MOVEMENT '
                    . 'FROM enrollment_fund_movement WHERE UUID_PAYMENT = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$paymentId]);
                foreach ($paymentFunds as $row) {
                    $id = self::uuid($row['UUID_MOVEMENT'] ?? null);
                    if (self::uuid($row['UUID_PAYMENT'] ?? null) !== $paymentId
                        || (isset($funds[$id]) && self::canonical($funds[$id]) !== self::canonical($row))) {
                        throw new \DomainException('UC090 global fund evidence is inconsistent.');
                    }
                    $funds[$id] = $row;
                }
                self::bound(count($funds));
                self::bound(count($invoiceIds));
            }
            self::bound(count($creditIds));
            ksort($creditIds, SORT_STRING);
            foreach ($creditIds as $creditId => $_) {
                if (isset($credits[$creditId])) continue;
                $credit = $this->one($db,
                    'SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, IMPORT_ORIGINAL, IMPORT_DISPONIBLE, '
                    . 'SOURCE_TYPE, SOURCE_ID, UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, ESTAT '
                    . 'FROM credit_balance WHERE UUID_CREDIT = ? LIMIT 2 FOR UPDATE', [$creditId]);
                if ($credit === null || self::uuid($credit['UUID_CREDIT'] ?? null) !== $creditId) {
                    throw new \DomainException('UC090 referenced credit balance is missing.');
                }
                $credits[$creditId] = $credit;
                // Include uses on other invoices even without fund edges.
                // A changed graph requires review; frozen snapshots stay intact.
                foreach ((new LateDiscountCompensationCreditResolver())
                    ->paymentsForCredit($db, $creditId) as $applicationId) {
                    $paymentIds[$applicationId] = true;
                }
                self::bound(count($paymentIds));
                foreach (['UUID_FACTURA_ORIGEN', 'UUID_FACTURA_RECTIFICATIVA'] as $key) {
                    if (($credit[$key] ?? null) !== null) $invoiceIds[self::uuid($credit[$key])] = true;
                }
                // A compensation in another enrollment is connected through
                // UUID_CREDIT even when it has no fund-provenance edge.
                $creditFunds = $this->rows($db,
                    'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, '
                    . 'ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY, REVERSES_UUID_MOVEMENT '
                    . 'FROM enrollment_fund_movement WHERE UUID_CREDIT = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$creditId]);
                foreach ($creditFunds as $row) {
                    $id = self::uuid($row['UUID_MOVEMENT'] ?? null);
                    if (self::uuid($row['UUID_CREDIT'] ?? null) !== $creditId
                        || (isset($funds[$id]) && self::canonical($funds[$id]) !== self::canonical($row))) {
                        throw new \DomainException('UC090 credit fund evidence is inconsistent.');
                    }
                    $funds[$id] = $row;
                }
                self::bound(count($funds));
                self::bound(count($invoiceIds));
            }
        } while (count($visited) < count($funds) || count($invoices) < count($invoiceIds)
            || count($payments) < count($paymentIds) || count($credits) < count($creditIds));
        ksort($funds, SORT_STRING);
        ksort($provenance, SORT_NUMERIC);
        ksort($invoices, SORT_STRING);
        ksort($rectifications, SORT_NUMERIC);
        ksort($payments, SORT_STRING);
        ksort($chargeScopes, SORT_STRING);
        ksort($paymentAllocations, SORT_STRING);
        ksort($credits, SORT_STRING);
        if (!isset($chargeScopes[$anchor])) {
            throw new \DomainException('UC090 approval anchor is not a confirmed CHARGE in the enrollment evidence graph.');
        }
        return self::canonical([
            'enrollment_ledger' => [
                'invoice_lines' => $ledger['invoice_lines'],
                'relations' => $ledger['relations'],
                'fund_movements' => $ledger['fund_movements'],
            ],
            'invoices' => $invoices,
            'rectification_relations' => $rectifications,
            'payments' => $payments,
            'global_payment_allocations' => $paymentAllocations,
            'credit_balances' => $credits,
            'fund_movements' => $funds,
            'fund_provenance' => $provenance,
            'global_confirmed_charge_scopes' => $chargeScopes,
        ]);
    }

    private function binding(\PDO $db, array $approval): array
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 coverage requires a caller-owned SIF transaction.');
        if (($approval['status'] ?? null) !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($approval['financial_effect_authorized'] ?? null) !== false
            || ($approval['fiscal_effect_authorized'] ?? null) !== false
            || ($approval['reconciliation_complete'] ?? null) !== false) {
            throw new \DomainException('UC090 coverage requires validated commercial approval evidence.');
        }
        foreach (['approval_id' => 100, 'source_ref' => 120] as $key => $max) {
            if (!is_string($approval[$key] ?? null) || strlen($approval[$key]) < 8
                || strlen($approval[$key]) > $max || preg_match('/^[A-Za-z0-9._:-]+$/D', $approval[$key]) !== 1) {
                throw new \DomainException('UC090 invalid approval binding.');
            }
        }
        $hash = $approval['snapshot_fingerprint'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw new \DomainException('UC090 missing immutable approval hash.');
        }
        return [
            'approval_id' => $approval['approval_id'],
            'approval_snapshot_hash' => $hash,
            'source_ref' => $approval['source_ref'],
            'id_insc' => self::positive($approval['id_insc'] ?? null),
            'anchor_uuid_payment' => self::uuid($approval['uuid_payment'] ?? null),
        ];
    }

    private function stored(\PDO $db, string $id): ?array
    {
        return $this->one($db,
            'SELECT APPROVAL_ID, APPROVAL_SNAPSHOT_HASH, CONTRACT_VERSION, SNAPSHOT_JSON, SNAPSHOT_HASH, CAPTURED_AT '
            . 'FROM uc090_postpayment_coverage WHERE APPROVAL_ID = ? LIMIT 2 FOR UPDATE', [$id]);
    }

    private function decode(array $row, array $binding): array
    {
        $json = $row['SNAPSHOT_JSON'] ?? null;
        $hash = $row['SNAPSHOT_HASH'] ?? null;
        if (($row['APPROVAL_ID'] ?? null) !== $binding['approval_id']
            || ($row['APPROVAL_SNAPSHOT_HASH'] ?? null) !== $binding['approval_snapshot_hash']
            || ($row['CONTRACT_VERSION'] ?? null) !== self::VERSION
            || !is_string($json) || strlen($json) > self::MAX_JSON_BYTES
            || !is_string($hash) || !hash_equals(hash('sha256', $json), $hash)) {
            throw new \DomainException('UC090 coverage attachment binding or hash has changed.');
        }
        $snapshot = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($snapshot) || ($snapshot['contract_version'] ?? null) !== self::VERSION
            || ($snapshot['approval'] ?? null) !== $binding
            || !is_string($snapshot['captured_at'] ?? null)
            || $snapshot['captured_at'] !== ($row['CAPTURED_AT'] ?? null)
            || !is_array($snapshot['evidence'] ?? null)
            || !is_string($snapshot['evidence_hash'] ?? null)
            || !hash_equals(self::digest($snapshot['evidence']), $snapshot['evidence_hash'])) {
            throw new \DomainException('UC090 coverage attachment contents are inconsistent.');
        }
        foreach (['invoices', 'payments', 'global_payment_allocations', 'credit_balances', 'fund_movements', 'fund_provenance', 'rectification_relations',
            'global_confirmed_charge_scopes', 'enrollment_ledger'] as $key) {
            if (!is_array($snapshot['evidence'][$key] ?? null)) {
                throw new \DomainException('UC090 coverage attachment is incomplete.');
            }
        }
        if (!isset($snapshot['evidence']['global_confirmed_charge_scopes'][$binding['anchor_uuid_payment']])) {
            throw new \DomainException('UC090 coverage does not contain its original charge.');
        }
        return $snapshot;
    }

    private function result(array $snapshot, bool $reused, ?bool $unchanged): array
    {
        return [
            'status' => $unchanged === false ? 'SIF_COVERAGE_CHANGED_REVIEW' : 'SIF_COVERAGE_RECORDED_REVIEW',
            'approval_id' => $snapshot['approval']['approval_id'],
            'coverage_fingerprint' => self::digest($snapshot),
            'recorded_evidence_hash' => $snapshot['evidence_hash'],
            'captured_at' => $snapshot['captured_at'],
            'invoice_uuids' => array_keys($snapshot['evidence']['invoices']),
            'payment_uuids' => array_keys($snapshot['evidence']['payments']),
            'invoice_count' => count($snapshot['evidence']['invoices']),
            'payment_count' => count($snapshot['evidence']['payments']),
            'fund_movement_count' => count($snapshot['evidence']['fund_movements']),
            'credit_balance_count' => count($snapshot['evidence']['credit_balances']),
            'reused' => $reused,
            'current_matches_recorded' => $unchanged,
            'reconciliation_complete' => false,
            'payer_party_key' => null,
            'available_surplus_cents' => null,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private function fund(\PDO $db, string $id): array
    {
        $row = $this->one($db,
            'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, '
            . 'ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY, REVERSES_UUID_MOVEMENT '
            . 'FROM enrollment_fund_movement WHERE UUID_MOVEMENT = ? LIMIT 2 FOR UPDATE', [$id]);
        if ($row === null || self::uuid($row['UUID_MOVEMENT'] ?? null) !== $id) {
            throw new \DomainException('UC090 fund provenance has a missing endpoint.');
        }
        return $row;
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $rows = $this->rows($db, $sql, $params);
        if (count($rows) > 1) throw new \DomainException('UC090 evidence identity is ambiguous.');
        return $rows[0] ?? null;
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('UC090 coverage evidence query failed.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) throw new \RuntimeException('UC090 coverage evidence unavailable.');
        self::bound(count($rows));
        foreach ($rows as $row) {
            if (!is_array($row)) throw new \DomainException('UC090 invalid evidence row.');
        }
        return $rows;
    }

    private static function bound(int $count): void
    {
        if ($count > self::MAX_NODES) throw new \DomainException('UC090 evidence graph exceeds the review limit.');
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 invalid evidence UUID.');
        }
        return strtolower($value);
    }

    private static function positive(mixed $value): int
    {
        $value = is_int($value) ? (string)$value : $value;
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,15}$/D', $value) !== 1) {
            throw new \DomainException('UC090 invalid positive evidence identifier.');
        }
        return (int)$value;
    }

    /** Stable PDO row values; no float coercion or amount computation. */
    private static function canonical(mixed $value): mixed
    {
        if (is_array($value)) {
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            foreach ($value as $key => $item) $value[$key] = self::canonical($item);
            return $value;
        }
        if (is_int($value)) return (string)$value;
        if ($value === null || is_bool($value) || is_string($value)) return $value;
        throw new \DomainException('UC090 evidence contains an inexact or unsupported value.');
    }

    private static function json(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($json) > self::MAX_JSON_BYTES) throw new \DomainException('UC090 evidence snapshot exceeds its size limit.');
        return $json;
    }

    private static function digest(array $value): string { return hash('sha256', self::json($value)); }
}
