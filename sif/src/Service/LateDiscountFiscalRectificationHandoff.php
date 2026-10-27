<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** UC090 consumes an approved UC074 decision; UC005 remains the only issuer. */
final class LateDiscountFiscalRectificationHandoff
{
    /** @param \Closure(string,string):array $readVerifiedFiscalDecision Server-owned source only. */
    public function __construct(
        private RectificationCommandService $commands,
        private InternalRectificationScopeResolver $scopes,
        private \Closure $readVerifiedFiscalDecision
    ) {}

    public function preview(array $actor, string $caseId, string $invoiceUuid): array
    {
        $context = $this->verified($actor, $caseId, $invoiceUuid);
        $result = $this->commands->preview($context['actor'], $invoiceUuid,
            $context['correction'], $context['classification'], ['correlation_id'=>$context['correlation']]);
        $this->assertEffect($result, $context, $invoiceUuid);
        return $this->safeResult($result, $caseId, 'FISCAL_PREVIEW_PENDING_REVIEW') + [
            'uc090_binding_fingerprint'=>self::bindingFingerprint($context['source'], $result['fingerprint']),
            'approved_reduction_cents'=>$context['source']['approved_reduction_cents'],
        ];
    }

    public function confirm(array $actor, string $caseId, string $invoiceUuid,
        string $expectedPreviewFingerprint, ?string $expectedBindingFingerprint = null): array
    {
        if (!self::hash($expectedPreviewFingerprint)) {
            throw new \InvalidArgumentException('UC090 fiscal preview fingerprint missing.');
        }
        $context = $this->verified($actor, $caseId, $invoiceUuid);
        $preview = $this->commands->preview($context['actor'], $invoiceUuid,
            $context['correction'], $context['classification'], ['correlation_id'=>$context['correlation']]);
        $this->assertEffect($preview, $context, $invoiceUuid);
        if (!hash_equals($expectedPreviewFingerprint, $preview['fingerprint'])
            || ($expectedBindingFingerprint !== null
                && (!self::hash($expectedBindingFingerprint) || !hash_equals($expectedBindingFingerprint,
                    self::bindingFingerprint($context['source'], $preview['fingerprint']))))) {
            throw new \DomainException('UC090 fiscal preview or commercial grant changed before confirmation.');
        }
        $result = $this->commands->confirm($context['actor'], $invoiceUuid,
            $context['correction'], $context['classification'], $expectedPreviewFingerprint,
            ['correlation_id'=>$context['correlation'], 'reject_previously_rectified_original'=>true]);
        if (($result['fingerprint_verified'] ?? null) !== true
            || ($result['fingerprint'] ?? null) !== $expectedPreviewFingerprint
            || !self::uuid($result['uuid_factura'] ?? null)
            || ($result['uuid_factura_rectificada'] ?? null) !== $invoiceUuid) {
            throw new \DomainException('UC090 fiscal confirmation ACK unknown; inspect canonical outcome.');
        }
        return $this->safeResult($result, $caseId, 'FISCAL_CONFIRMATION_NEEDS_SEPARATE_SETTLEMENT');
    }

    public static function correlation(string $case, string $invoice): string
    {
        return 'UC090|' . substr(hash('sha256', $case . '|' . strtolower($invoice)), 0, 32) . '|FISCAL';
    }

    /** Bind the displayed fiscal preview to both the actual grant and actual UC074 approval. */
    public static function bindingFingerprint(array $source, string $preview): string
    {
        foreach (['grant_fingerprint','fiscal_approval_fingerprint'] as $field) {
            if (!self::hash($source[$field] ?? null)) throw new \DomainException('UC090 fiscal binding missing.');
        }
        if (!self::hash($preview) || !is_int($source['approved_reduction_cents'] ?? null)
            || $source['approved_reduction_cents'] < 1) throw new \DomainException('UC090 fiscal binding invalid.');
        return hash('sha256', json_encode([
            'UC090_FISCAL_BINDING_V1', $source['case_id'], $source['invoice_uuid'],
            $source['grant_fingerprint'], $source['fiscal_approval_fingerprint'],
            $source['approved_reduction_cents'], $preview,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function verified(array $actor, string $case, string $invoice): array
    {
        if (!is_string($actor['actor_id'] ?? null) || !is_array($actor['roles'] ?? null)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor['actor_id']) !== 1
            || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $case) !== 1 || !self::uuid($invoice)) {
            throw new \DomainException('UC090 fiscal actor/case/invoice source malformed.');
        }
        $sealed = ($this->readVerifiedFiscalDecision)($case, strtolower($invoice));
        if (!is_array($sealed) || ($sealed['status'] ?? null) !== 'HUMAN_FISCAL_CLASSIFICATION_APPROVED'
            || ($sealed['case_id'] ?? null) !== $case || ($sealed['invoice_uuid'] ?? null) !== strtolower($invoice)
            || ($sealed['commercial_grant_status'] ?? null) !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || !is_int($sealed['approved_reduction_cents'] ?? null) || $sealed['approved_reduction_cents'] <= 0
            || !self::hash($sealed['grant_fingerprint'] ?? null) || !self::hash($sealed['fiscal_approval_fingerprint'] ?? null)
            || ($sealed['human_fiscal_approval_verified'] ?? null) !== true
            || ($sealed['fiscal_effect_authorized'] ?? null) !== true
            || ($sealed['financial_effect_authorized'] ?? null) !== false
            || !is_array($sealed['correction'] ?? null) || !is_array($sealed['classification'] ?? null)) {
            throw new \DomainException('UC090 cannot infer fiscal classification from commercial reduction.');
        }
        $classification = $sealed['classification'];
        $input = $sealed['correction'];
        if (($classification['source_uc'] ?? null) !== 'UC-74' || ($classification['decision'] ?? null) !== 'RECTIFICATION'
            || !in_array($classification['invoice_type'] ?? null, ['R1','R3','R4'], true)
            || !in_array($classification['rectification_mode'] ?? null, ['DIFERENCIES','SUBSTITUCIO'], true)
            || ($input['mode'] ?? null) !== $classification['rectification_mode']
            || !is_string($classification['reason_code'] ?? null) || $classification['reason_code'] === ''
            || !is_string($classification['policy_version'] ?? null) || $classification['policy_version'] === ''
            || !self::uuid($classification['decision_event_uuid'] ?? null)) {
            throw new \DomainException('UC090 missing genuine UC074 human fiscal decision.');
        }
        // Do not lose the authenticated transport request identity. Old internal
        // callers without it retain the deterministic historical identifier.
        $request = $actor['request_id'] ?? ('UC090|' . substr(hash('sha256', $case), 0, 32) . '|UC005');
        $scoped = $this->scopes->resolve(['actor_id'=>$actor['actor_id'],'roles'=>$actor['roles'],
            'request_id'=>$request,'source_channel'=>'INTERNAL_API']);
        return ['actor'=>$scoped,'classification'=>$classification,'correction'=>$input,
            'correlation'=>self::correlation($case, $invoice),'source'=>$sealed];
    }

    private function assertEffect(array $result, array $context, string $invoice): void
    {
        if (($result['ok'] ?? null) !== true || ($result['uuid_factura_rectificada'] ?? null) !== $invoice
            || !self::hash($result['fingerprint'] ?? null)
            || ($result['fiscal_effect']['refund_amount'] ?? null) !== null
            || !in_array($result['fiscal_effect']['source'] ?? null,
                ['RECTIFICATION_DELTA','IMMUTABLE_AEAT_ORIGINAL'], true)) {
            throw new \DomainException('UC090 canonical fiscal preview not acknowledged.');
        }
        $amount = $result['fiscal_effect']['amount'] ?? null;
        if (!is_string($amount) || preg_match('/^-(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $amount, $m) !== 1
            || (int)$m[1] * 100 + (int)$m[2] !== $context['source']['approved_reduction_cents']) {
            throw new \DomainException('UC090 fiscal effect differs from the approved commercial reduction.');
        }
        foreach (['decision_event_uuid','invoice_type','rectification_mode'] as $key) {
            if (($result['classification'][$key] ?? null) !== $context['classification'][$key]) {
                throw new \DomainException('UC090 preview classification differs from its approved event.');
            }
        }
    }

    private function safeResult(array $result, string $case, string $state): array
    {
        if (array_key_exists('ok', $result) && $result['ok'] !== true) {
            throw new \DomainException('UC090 canonical rectification did not acknowledge the command.');
        }
        $result['uc090_case_id'] = $case;
        $result['uc090_followup_status'] = $state;
        $result['bank_refund_authorized'] = false;
        $result['credit_balance_authorized'] = false;
        $result['financial_effect_authorized'] = false;
        return $result;
    }
    private static function hash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) === 1;
    }
}
