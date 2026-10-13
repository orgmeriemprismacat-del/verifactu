<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupSchoolAdministrativeDecision;
use Prisma\Sif\Tests\Support\Assert;

final class GroupSchoolAdministrativeDecisionTest
{
    public function testActorAndEvidenceAreDerivedAtTheAuthenticatedBoundary(): void
    {
        $r = (new GroupSchoolAdministrativeDecision())->fromRequest($this->record(), 'finance-A');
        Assert::same('finance-A', $r['authorized_actor']);
        Assert::same('ALL_UNPAID', $r['scope']);
        Assert::same('PRESERVE_ORIGINAL', $r['tax_recipient_resolution']);
        Assert::same($this->record(), $r['administrative_record']);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $r['evidence_sha256']);
    }

    public function testActorSchoolStatementAndVersionInvalidateOldEvidence(): void
    {
        $policy = new GroupSchoolAdministrativeDecision();
        $old = $policy->fromRequest($this->record(), 'finance-A')['evidence_sha256'];
        foreach (['school_party_ref' => 'SCHOOL-B', 'statement' => 'New administrative decision',
            'decision_version' => 2, 'authorization_ref' => 'DECISION-B'] as $key => $value) {
            $record = $this->record(); $record[$key] = $value;
            Assert::notSame($old, $policy->fromRequest($record, 'finance-A')['evidence_sha256']);
        }
        Assert::notSame($old, $policy->fromRequest($this->record(), 'finance-B')['evidence_sha256']);
    }

    public function testCanonicalOrderingPreservesReplay(): void
    {
        $policy = new GroupSchoolAdministrativeDecision();
        Assert::same($policy->fromRequest($this->record(), 'finance-A'),
            $policy->fromRequest(array_reverse($this->record(), true), 'finance-A'));
    }

    public function testBrowserCannotSupplyActorAmountHashOrReconciliation(): void
    {
        foreach (['authorized_actor' => 'forged', 'amount' => '160.00',
            'evidence_sha256' => str_repeat('a', 64), 'full_family_reconciled' => true] as $key => $value) {
            $record = $this->record(); $record[$key] = $value;
            Assert::throws(SifException::class, fn () =>
                (new GroupSchoolAdministrativeDecision())->fromRequest($record, 'finance-A'), 422);
        }
    }

    public function testAdministrativeApprovalDoesNotChangeFiscalRecipient(): void
    {
        $record = $this->record(); $record['tax_recipient_resolution'] = 'SCHOOL_NEW';
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolAdministrativeDecision())->fromRequest($record, 'finance-A'), 422);
    }

    public function testMissingMalformedAndOversizedDecisionsAreRejected(): void
    {
        foreach ([['statement' => ''], ['statement' => str_repeat('a', 2001)],
            ['decision_version' => '1'], ['decision_version' => 0],
            ['school_party_ref' => "bad\x00school"]] as $variation) {
            Assert::throws(SifException::class, fn () => (new GroupSchoolAdministrativeDecision())
                ->fromRequest(array_replace($this->record(), $variation), 'finance-A'), 422);
        }
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolAdministrativeDecision())->fromRequest($this->record(), ''), 422);
    }

    public function testGroupCheckoutGuardAndInvoiceReadAreExecutableTokens(): void
    {
        // A string search or php -l alone misses a guard hidden in a comment.
        $code = file_get_contents(dirname(__DIR__, 2) . '/src/Service/RedsysGroupPaymentIntentService.php');
        $active = '';
        foreach (token_get_all($code, TOKEN_PARSE) as $token) {
            if (is_array($token)) {
                if (!in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) $active .= $token[1];
            } else $active .= $token;
        }
        Assert::same(true, str_contains($active,
            '(newGroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($sifDb,$idpag);'));
        Assert::same(true, str_contains($active, '$linkedInvoice=trim('));
    }

    private function record(): array
    {
        return ['school_party_ref' => 'SCHOOL-A', 'authorization_ref' => 'DECISION-A',
            'decision_version' => 1, 'statement' => 'The school assumes the remaining group debt.',
            'tax_recipient_resolution' => 'PRESERVE_ORIGINAL'];
    }
}
