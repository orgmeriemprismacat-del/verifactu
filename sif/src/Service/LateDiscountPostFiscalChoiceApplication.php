<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Canonical fiscal result -> verified direct-payer surplus -> durable invitation.
 * This command cannot record a customer's choice, execute money, or send mail.
 * The outbox and choice case commit together. A lost commit ACK is an error,
 * not success; replay uses the same case and immutable source fingerprint.
 */
final class LateDiscountPostFiscalChoiceApplication
{
    public function __construct(private \PDO $db, private LateDiscountPostFiscalReconciliation $source) {}

    public function preview(string $case, string $invoice): array
    {
        return $this->run($case, $invoice, null);
    }

    public function open(string $case, string $invoice, string $expectedFingerprint): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw new \InvalidArgumentException('UC090 opening requires the displayed reconciliation fingerprint.');
        }
        return $this->run($case, $invoice, $expectedFingerprint);
    }

    private function run(string $case, string $invoice, ?string $expectedFingerprint): array
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 choice application owns its complete SIF transaction.');
        }
        try {
            if ($this->db->beginTransaction() !== true || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 choice application transaction was not started.');
            }
            $verified = $this->source->inspect($case, $invoice);
            if (($verified['status'] ?? null) !== 'POST_FISCAL_RECONCILED'
                || ($verified['case_id'] ?? null) !== $case
                || ($verified['reconciliation_complete'] ?? null) !== true
                || ($verified['financial_effect_authorized'] ?? null) !== false
                || !is_string($verified['source_fingerprint'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $verified['source_fingerprint']) !== 1
                || !is_int($verified['available_surplus_cents'] ?? null)
                || $verified['available_surplus_cents'] < 0) {
                throw new \DomainException('UC090 incomplete reconciliation cannot open a customer choice.');
            }
            if ($expectedFingerprint !== null
                && !hash_equals($expectedFingerprint, $verified['source_fingerprint'])) {
                throw new \DomainException('UC090 displayed reconciliation changed; obtain a new preview.');
            }
            $stored = $this->existingChoice($verified);
            $result = [
                'case_id'=>$case, 'invoice_uuid'=>$invoice,
                'status'=>$verified['available_surplus_cents'] > 0 ? 'SURPLUS_VERIFIED_CHOICE_PREVIEW' : 'FISCAL_CORRECTION_RECORDED_NO_SURPLUS',
                'reconciliation_fingerprint'=>$verified['source_fingerprint'],
                'available_surplus_cents'=>$verified['available_surplus_cents'],
                'remaining_debt_cents'=>$verified['remaining_debt_cents'],
                'paid_cents'=>$verified['paid_cents'], 'after_net_cents'=>$verified['after_net_cents'],
                'choice_case_opened'=>false, 'notification_queued'=>false,
                'choice_case_exists'=>$stored !== null, 'choice_status'=>$stored['STATUS'] ?? null,
                'notification_dispatched_by_this_call'=>false,
                'customer_consent_verified'=>false, 'financial_effect_authorized'=>false,
            ];
            if ($expectedFingerprint === null) {
                if ($this->db->rollBack() !== true || $this->db->inTransaction()) {
                    throw new \RuntimeException('UC090 preview rollback was not confirmed.');
                }
                return $result;
            }
            if ($verified['available_surplus_cents'] > 0) {
                if (($verified['payer_ownership_verified'] ?? null) !== true
                    || !is_string($verified['payer_party_key'] ?? null)) {
                    throw new \DomainException('UC090 positive surplus lacks verified fund ownership.');
                }
                $reader = $this->source;
                $choices = new LateDiscountChoiceJournal(
                    static function(\PDO $db, string $id, string $source, string $payer) use ($reader,$invoice,$case): array {
                        if ($id !== $case) throw new \DomainException('UC090 opening scope changed.');
                        $live = $reader->inspect($case, $invoice);
                        if (($live['source_ref'] ?? null) !== $source || ($live['payer_party_key'] ?? null) !== $payer) {
                            throw new \DomainException('UC090 live payer/source differs from opening.');
                        }
                        return $live;
                    },
                    // Opening an invitation is NOT a channel for staff to choose
                    // on behalf of the customer. No fake consent provider exists.
                    static function(): never {
                        throw new \LogicException('UC090 opening cannot register customer consent.');
                    },
                    new LateDiscountCustomerChoicePolicy(), new LateDiscountPayerConsentProofPolicy()
                );
                $opened = $choices->openCase($this->db, $case, $verified['source_ref'], $verified['payer_party_key']);
                (new LateDiscountPayerContext())->record($this->db, $verified);
                $notice = (new LateDiscountNotificationOutbox())->enqueue($this->db, $case, 'CHOICE_REQUESTED');
                if (($opened['case_id'] ?? null) !== $case
                    || !in_array($opened['status'] ?? null, ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'], true)
                    || !is_bool($opened['reused'] ?? null)
                    || ($notice['event_type'] ?? null) !== 'CHOICE_REQUESTED'
                    || !is_string($notice['event_key'] ?? null)) {
                    throw new \DomainException('UC090 choice/outbox acknowledgement was incomplete.');
                }
                $result['status'] = $opened['status'];
                $result['choice_case_opened'] = true;
                $result['choice_case_exists'] = true;
                $result['choice_status'] = $opened['status'];
                $result['notification_queued'] = true;
                $result['notification_status'] = $notice['status'];
                $result['reused'] = $opened['reused'];
            }
            if ($this->db->commit() !== true || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 choice commit ACK unknown; retry the same case after reconciliation.');
            }
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()
                && ($this->db->rollBack() !== true || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 rollback ACK unknown; reconcile before continuing.', 0, $error);
            }
            throw $error;
        }
    }
    /** Observe an existing case without creating one just to build a preview. */
    private function existingChoice(array $verified): ?array
    {
        $q = $this->db->prepare('SELECT CASE_ID,SOURCE_REF,PAYER_PARTY_KEY,SOURCE_FINGERPRINT,'
            . 'AVAILABLE_SURPLUS_CENTS,STATUS FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE');
        if (!$q instanceof \PDOStatement || !$q->execute([$verified['case_id']])) {
            throw new \RuntimeException('UC090 existing choice status unavailable.');
        }
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new \DomainException('UC090 existing choice is ambiguous.');
        }
        if ($rows === []) return null;
        $row = $rows[0];
        if (($row['CASE_ID'] ?? null) !== $verified['case_id']
            || ($row['SOURCE_REF'] ?? null) !== $verified['source_ref']
            || ($row['PAYER_PARTY_KEY'] ?? null) !== $verified['payer_party_key']
            || ($row['SOURCE_FINGERPRINT'] ?? null) !== $verified['source_fingerprint']
            || (string)($row['AVAILABLE_SURPLUS_CENTS'] ?? '') !== (string)$verified['available_surplus_cents']
            || $verified['available_surplus_cents'] === 0
            || !in_array($row['STATUS'] ?? null, ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'], true)) {
            throw new \DomainException('UC090 existing choice differs from the live reconciliation.');
        }
        return $row;
    }

}
