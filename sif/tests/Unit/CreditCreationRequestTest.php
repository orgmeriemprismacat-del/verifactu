<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CreditCreationRequest;
use Prisma\Sif\Tests\Support\Assert;

final class CreditCreationRequestTest
{
    public function testConfirmationCannotSupplyActorAmountHolderUrlOrKey(): void
    {
        foreach (['actor_id', 'roles', 'amount', 'holder_name', 'url', 'idempotency_key', 'ownership_evidence_ref'] as $field) {
            Assert::throws(SifException::class, fn () => CreditCreationRequest::normalize([
                'action'=>'confirm_credit', 'case_id'=>str_repeat('a',64), 'preview_hash'=>str_repeat('b',64), $field=>'forged',
            ]), 422);
        }
    }
    public function testReviewRejectsInvalidDatesAndPublicEvidenceLocations(): void
    {
        foreach (['2026-02-31', '2020-01-01', 'tomorrow'] as $date) {
            Assert::throws(SifException::class, fn () => CreditCreationRequest::normalize([
                'action'=>'review_credit', 'uuid_credit'=>'12345678-1234-4234-8234-123456789abc',
                'review_after'=>$date, 'review_evidence_ref'=>'REVISIO-001',
            ]), 422);
        }
        foreach (['https://example.test/file', '/private/file', '../secret', "file\ncontents"] as $ref) {
            Assert::throws(SifException::class, fn () => CreditCreationRequest::normalize([
                'action'=>'review_credit', 'uuid_credit'=>'12345678-1234-4234-8234-123456789abc',
                'review_after'=>'2035-01-01', 'review_evidence_ref'=>$ref,
            ]), 422);
        }
    }
}
