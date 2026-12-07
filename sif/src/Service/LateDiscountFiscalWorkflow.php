<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

/**
 * Executable UC090 fiscal phase. Uses UC005, not a second invoice issuer.
 * Canonical audit + fiscal relation are the durable ACK, including after a
 * lost HTTP response. No refund, credit, SMTP or payer mandate is created.
 */
final class LateDiscountFiscalWorkflow
{
    public function __construct(
        private \PDO $db,
        private LateDiscountRecordedFiscalSource $source,
        private ?LateDiscountFiscalRectificationHandoff $handoff
    ) {}

    public function preview(array $actor, string $case, string $invoice): array
    {
        if ($this->handoff === null) throw new \LogicException('UC090 external payer cannot preview a new fiscal correction.');
        return $this->handoff->preview($actor, $case, $invoice);
    }

    public function confirm(array $actor, string $case, string $invoice,
        string $fingerprint, string $bindingFingerprint): array
    {
        self::sha($fingerprint);
        self::sha($bindingFingerprint);
        if ($this->handoff === null) throw new \LogicException('UC090 external payer cannot issue a fiscal correction.');
        if ($this->db->inTransaction()) throw new \LogicException('UC090 fiscal confirmation cannot borrow a transaction.');
        $lock = 'sif:uc090:fiscal:' . substr(hash('sha256', $case . '|' . $invoice), 0, 40);
        $stmt = $this->query('SELECT GET_LOCK(?, 5)', [$lock]);
        if ((string)$stmt->fetchColumn() !== '1') throw new \DomainException('UC090 fiscal case is already in progress.');
        try {
            $old = $this->status($case, $invoice);
            if ($old['status'] === 'FISCAL_CORRECTION_RECORDED') {
                if (!hash_equals($fingerprint, $old['fingerprint'])
                    || !hash_equals($bindingFingerprint, $old['uc090_binding_fingerprint'])) {
                    throw new \DomainException('UC090 fiscal retry differs from the confirmed correction.');
                }
                $old['reused'] = true;
                return $old; // Never call UC005 again after a canonical ACK.
            }
            $this->handoff->confirm($actor, $case, $invoice, $fingerprint, $bindingFingerprint);
            $result = $this->status($case, $invoice);
            if ($result['status'] !== 'FISCAL_CORRECTION_RECORDED'
                || !hash_equals($fingerprint, $result['fingerprint'])
                || !hash_equals($bindingFingerprint, $result['uc090_binding_fingerprint'])) {
                throw new \RuntimeException('UC090 fiscal commit cannot be reconciled; inspect status before retrying.');
            }
            return $result;
        } finally {
            // A failed release must not fabricate an unambiguous HTTP ACK.
            $released = $this->query('SELECT RELEASE_LOCK(?)', [$lock]);
            if ((string)$released->fetchColumn() !== '1') {
                throw new \RuntimeException('UC090 fiscal lock release unknown; inspect canonical status.');
            }
        }
    }

    public function status(string $case, string $invoice): array
    {
        // Historical reader validates live case permission but does not
        // demand pre-rectification coverage after the legitimate fiscal write.
        $binding = $this->source->historical($case, $invoice);
        if ($this->db->inTransaction()) throw new \LogicException('UC090 fiscal ACK reader owns its transaction.');
        try {
            if ($this->db->beginTransaction() !== true || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 fiscal ACK read could not start.');
            }
            $result = $this->readLockedStatus($case, $invoice, $binding);
            if ($this->db->commit() !== true || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 fiscal ACK read commit unknown.');
            }
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Internal source for settlement; does not release the caller's enrollment/ACL locks. */
    public function statusInTransaction(string $case, string $invoice): array
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('UC090 settlement fiscal read needs a caller-owned transaction.');
        }
        $binding = $this->source->historicalInTransaction($case, $invoice);
        $result = $this->readLockedStatus($case, $invoice, $binding);
        $result['locked_intake'] = $binding['locked_intake'];
        $result['locked_grant'] = $binding['locked_grant'];
        $result['locked_fiscal_context'] = [
            'decision_event_uuid'=>$binding['decision_event_uuid'],
            'correction'=>$binding['correction'],
            'source_environment'=>$binding['source_environment'],
        ];
        return $result;
    }

    private function readLockedStatus(string $case, string $invoice, array $binding): array
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('UC090 fiscal ACK evidence must remain locked.');
        }
        $events = $this->rows('SELECT UUID_EVENT,RESOURCE_ID,SOURCE_ENVIRONMENT,ACTOR_TYPE,CHANGESET_JSON '
            . 'FROM sif_audit_event WHERE CORRELATION_ID=? '
            . "AND ACTION='RECTIFICATION_CONFIRM' AND RESULT IN ('SUCCEEDED','REUSED') "
            . "AND RESOURCE_TYPE='FACTURA' ORDER BY ID LIMIT 2 FOR UPDATE",
            [LateDiscountFiscalRectificationHandoff::correlation($case, $invoice)]);
        if ($events === []) {
            $result = ['status'=>'FISCAL_NOT_RECORDED', 'case_id'=>$case,
                'invoice_uuid'=>$invoice, 'financial_effect_authorized'=>false];
        } else {
            if (count($events) !== 1) throw new \DomainException('UC090 fiscal ACK is ambiguous.');
            $event = $events[0];
            $change = self::decode($event['CHANGESET_JSON'] ?? null);
            $classification = $change['classification'] ?? [];
            $expected = $binding['classification'];
            $rectification = self::uuid($event['RESOURCE_ID'] ?? null);
            self::sha($change['fingerprint'] ?? null);
            if (($event['ACTOR_TYPE'] ?? null) !== 'INTERNAL_USER'
                || ($event['SOURCE_ENVIRONMENT'] ?? null) !== $binding['source_environment']
                || ($classification['decision_event_uuid'] ?? null) !== $binding['decision_event_uuid']
                || ($classification['decision'] ?? null) !== 'RECTIFICATION'
                || ($classification['source_uc'] ?? null) !== 'UC-74') {
                throw new \DomainException('UC090 fiscal ACK is not its approved UC074 command.');
            }
            foreach (['invoice_type','rectification_mode','reason_code','policy_version'] as $key) {
                if (!is_string($expected[$key] ?? null)
                    || ($classification[$key] ?? null) !== $expected[$key]) {
                    throw new \DomainException('UC090 confirmed classification binding changed.');
                }
            }
            $linked = $this->rows('SELECT UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MODE_RECTIFICACIO '
                . 'FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE', [$rectification]);
            if (count($linked) !== 1 || ($linked[0]['UUID_FACTURA_RECTIFICATIVA'] ?? null) !== $rectification
                || ($linked[0]['UUID_FACTURA_RECTIFICADA'] ?? null) !== $invoice
                || ($linked[0]['MODE_RECTIFICACIO'] ?? null) !== $classification['rectification_mode']) {
                throw new \DomainException('UC090 fiscal ACK lacks the canonical correction relation.');
            }
            $repo = new ManualPaymentInvoiceRepository();
            $original = $repo->findByUuid($this->db, $invoice, true);
            $originalRecord = $repo->findLatestFiscalRecordByUuid($this->db, $invoice, true);
            $corrector = $repo->findByUuid($this->db, $rectification, true);
            $correctorRecord = $repo->findLatestFiscalRecordByUuid($this->db, $rectification, true);
            if (!is_array($original) || !is_array($originalRecord)
                || !is_array($corrector) || !is_array($correctorRecord)
                || ($original['ESTAT_FACTURA'] ?? null) !== 'RECTIFIED'
                || ($corrector['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || ($corrector['TIPUS_FACTURA'] ?? null) !== $classification['invoice_type']) {
                throw new \DomainException('UC090 fiscal original/corrector is incomplete or changed.');
            }
            $guard = new FiscalCorrectionSourceGuard();
            $guard->assertUsable($original, $originalRecord);
            $guard->assertUsable($corrector, $correctorRecord);
            $sourceHash = (new FiscalCorrectionSourceFingerprint())->calculate($original, $originalRecord);
            if (($classification['source_fingerprints'][$invoice] ?? null) !== $sourceHash) {
                throw new \DomainException('UC090 fiscal confirmation original evidence changed.');
            }
            $before = self::cents($original['TOTAL'] ?? null);
            $total = self::cents($corrector['TOTAL'] ?? null);
            $effect = $classification['rectification_mode'] === 'DIFERENCIES' ? $total : $total - $before;
            if ($before !== $binding['before_net_cents'] || $effect !== -$binding['approved_reduction_cents']) {
                throw new \DomainException('UC090 recorded fiscal amount differs from its commercial grant.');
            }
            $result = [
                'status'=>'FISCAL_CORRECTION_RECORDED', 'case_id'=>$case,
                'invoice_uuid'=>$invoice, 'rectification_uuid'=>$rectification,
                'fiscal_event_uuid'=>self::uuid($event['UUID_EVENT'] ?? null),
                'fingerprint'=>$change['fingerprint'],
                'uc090_binding_fingerprint'=>LateDiscountFiscalRectificationHandoff::bindingFingerprint($binding, $change['fingerprint']),
                'fiscal_proof_hash'=>hash('sha256', json_encode([
                    $event['UUID_EVENT'], $change,
                    $sourceHash,
                    (new FiscalCorrectionSourceFingerprint())->calculate($corrector, $correctorRecord),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
                'fiscal_effect_cents'=>$effect, 'reused'=>false,
                'aeat_status'=>(string)($correctorRecord['ESTAT_AEAT'] ?? ''),
                'customer_choice_authorized'=>false, 'financial_effect_authorized'=>false,
            ];
        }
        return $result;
    }

    private function query(string $sql, array $args): \PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw new \RuntimeException('UC090 canonical fiscal query unavailable.');
        }
        return $stmt;
    }
    private function rows(string $sql, array $args): array
    {
        $rows = $this->query($sql, $args)->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) throw new \RuntimeException('UC090 fiscal query returned no result set.');
        return $rows;
    }
    private static function decode(mixed $json): array
    {
        if (!is_string($json) || strlen($json) > 65536) throw new \DomainException('UC090 fiscal ACK JSON unavailable.');
        $result = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($result) || array_is_list($result)) throw new \DomainException('UC090 fiscal ACK object invalid.');
        return $result;
    }
    private static function uuid(mixed $uuid): string
    {
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw new \DomainException('UC090 fiscal ACK UUID invalid.');
        }
        return $uuid;
    }
    private static function sha(mixed $hash): void
    {
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw new \DomainException('UC090 fiscal ACK fingerprint invalid.');
        }
    }
    private static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(-?)(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $parts) !== 1) {
            throw new \DomainException('UC090 fiscal total must be an exact decimal.');
        }
        $absolute = (int)$parts[2] * 100 + (int)$parts[3];
        return $parts[1] === '-' ? -$absolute : $absolute;
    }
}
