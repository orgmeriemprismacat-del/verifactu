<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Repository\FiscalRecordRepository;

/** Attests ONLY the persisted documentary-review operation owned by UC-074. */
final class FiscalCorrectionCaseNoEffectVerifier implements FiscalNoEffectSourceVerifier
{
    public function verify(PDO $db, array $invoice, array $fiscalRecord, array $classification): array
    {
        $uuid = (string) ($classification['source_operation_id'] ?? '');
        if (($classification['source_operation_type'] ?? null) !== 'INVOICE_REVIEW'
            || ($classification['reason_code'] ?? null) !== 'DOCUMENT_REVIEW_UNCHANGED'
            || preg_match('/^[0-9a-f-]{36}$/D', $uuid) !== 1) {
            throw SifException::conflict('UC-074 source is not a documentary review');
        }
        $case = (new FiscalCorrectionCaseRepository($db))->load($uuid);
        if ($case === null || !in_array($case['state'], ['EXECUTION_STARTED', 'EXECUTION_UNCERTAIN', 'COMPLETED'], true)
            || ($case['request']['cause'] ?? null) !== 'NO_CHANGE_REVIEW'
            || ($case['request']['details'] ?? null) !== []
            || ($case['request']['source_type'] ?? null) !== 'INVOICE_REVIEW'
            || ($case['request']['source_id'] ?? null) !== $invoice['UUID_FACTURA']
            || $case['uuid_factura'] !== $invoice['UUID_FACTURA']
            || ($case['proposal']['decision'] ?? null) !== 'NO_FISCAL_EFFECT'
            || ($case['proposal']['plan']['no_effect_input']['source_operation_id'] ?? null) !== $uuid
            || ($case['proposal']['plan']['no_effect_input']['reason_code'] ?? null) !== $classification['reason_code']
            || $case['policy_version'] !== ($classification['policy_version'] ?? null)) {
            throw SifException::conflict('UC-074 documentary review evidence is unavailable');
        }
        $source = (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $fiscalRecord);
        $queue = (new FiscalRecordRepository(new HashCalculator()))->queueStateForRecord(
            $db, $invoice['UUID_FACTURA'], (int) $fiscalRecord['FISCAL_ORDER'], true
        );
        $business = FiscalCorrectionCaseSource::businessFingerprint(
            $case['request'], $uuid, $invoice, $fiscalRecord, $queue
        );
        if (!hash_equals($case['proposal']['source_fingerprint'], $source)
            || !hash_equals($case['proposal']['business_source_fingerprint'], $business)) {
            throw SifException::conflict('UC-074 documentary review source changed');
        }
        return ['no_fiscal_change' => true, 'invoice_uuid' => $invoice['UUID_FACTURA'],
            'source_operation_type' => 'INVOICE_REVIEW', 'source_operation_id' => $uuid,
            'source_fingerprint' => $source, 'business_source_fingerprint' => $business];
    }
}
