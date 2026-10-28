<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource as Source;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Tests\Support\Assert;

final class RefundRegistrationEvidenceTest
{
    public function testIndependentSignatureAndSourceBytesYieldVerifiedIdentity(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $result = (new Verifier($config))->verify($document, $proof);
        Assert::same('40.00', $result['amount']);
        Assert::same('SETTLED', $result['status']);
        Assert::same(Verifier::documentId($document), $result['evidence_id']);
        Assert::same(false, array_key_exists('signature', $result));
    }

    public function testRedsysNeedsItsOwnAuthorizedSigningSource(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['method'] = 'REDSYS'; $document['provider'] = 'REDSYS_AUTHORITY';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
        $config['refund_registration']['evidence_keys']['test-key']['methods'] = ['REDSYS'];
        $config['refund_registration']['evidence_keys']['test-key']['providers'] = ['REDSYS_AUTHORITY'];
        Assert::same('REDSYS', (new Verifier($config))->verify($document, $proof)['method']);
    }

    public function testMutatedAmountFailsCryptographicVerification(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $document['amount'] = '400.00';
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testDomainFromAnotherUcCannotAuthorizeARefund(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $payload = $document; unset($payload['signature']);
        $document['signature'] = base64_encode(sodium_crypto_sign_detached("UC090\0EXTERNAL_REFUND\0" . Verifier::canonicalJson($payload), $secret));
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testAnotherEnvironmentCannotReuseTheAttestation(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $config['env'] = 'production';
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testRevokedKeyAndSubstitutedPublicKeyFailClosed(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $config['refund_registration']['evidence_keys'] = [];
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
        [$otherConfig] = $this->fixture();
        Assert::throws(SifException::class, fn () => (new Verifier($otherConfig))->verify($document, $proof), 409);
    }

    public function testProviderBooleansAndExtraFieldsCannotEnterTheEvidenceContract(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['provider_verified'] = true;
        $document['refund_confirmed'] = true;
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
    }

    public function testAValidSignatureDoesNotTurnPendingIntoSettled(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['status'] = 'REQUESTED';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testCurrencyAndRoundedMoneyAreNotSilentlyNormalized(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $currency = $document; $currency['currency'] = 'USD';
        $currency = $this->sign($currency, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($currency, $proof), 409);
        foreach ([40.0, '40.001', '4e1', '040.00', '0.00'] as $amount) {
            $invalid = $document; $invalid['amount'] = $amount;
            $invalid = $this->sign($invalid, $secret);
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($invalid, $proof), 422);
        }
    }

    public function testMultipleAllocationsPreserveOneExternalReturn(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['allocations'][0]['amount'] = '20.00';
        $second = $document['allocations'][0]; $second['source_enrollment_id'] = 29;
        $document['allocations'][] = $second;
        $document = $this->sign($document, $secret);
        $result = (new Verifier($config))->verify($document, $proof);
        Assert::same(2, count($result['allocations']));
        Assert::same('RETURN-28', $result['external_refund_id']);
        Assert::same('40.00', $result['amount']);
    }

    public function testAllocationMismatchAndDuplicateSourcesAreRejected(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $mismatch = $document; $mismatch['allocations'][0]['amount'] = '39.00';
        $mismatch = $this->sign($mismatch, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($mismatch, $proof), 409);
        $document['allocations'][0]['amount'] = '20.00';
        $document['allocations'][] = $document['allocations'][0];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testFiscalRecipientDoesNotGrantBeneficiaryOwnership(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['beneficiary']['ref'] = 'OTHER-PARTICIPANT';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testThirdPartyPaymentRequiresSignedConsentEvidence(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['beneficiary']['ref'] = 'AUTHORIZED-ASSIGNEE';
        $document['allocations'][0]['ownership_basis'] = 'ASSIGNMENT';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
        $document['allocations'][0]['consent_evidence_ref'] = 'PRIVATE-CONSENT-1';
        $document = $this->sign($document, $secret);
        Assert::same('ASSIGNMENT', (new Verifier($config))->verify($document, $proof)['allocations'][0]['ownership_basis']);
    }

    public function testMonetaryCreditIsExplicitAndDoesNotEraseItsOrigins(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['allocations'][0]['uuid_credit'] = '55555555-5555-4555-8555-555555555555';
        $document = $this->sign($document, $secret);
        $result = (new Verifier($config))->verify($document, $proof);
        Assert::same('55555555-5555-4555-8555-555555555555', $result['allocations'][0]['uuid_credit']);
        Assert::same(['22222222-2222-4222-8222-222222222222'], $result['allocations'][0]['origin_payment_uuids']);
    }

    public function testMissingProofAndChangedSourceDocumentFail(): void
    {
        [$config, $document, $proof] = $this->fixture();
        foreach (['', $proof . 'CHANGED'] as $bytes) {
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $bytes), 409);
        }
    }

    public function testOriginIdsAreExactAndCannotBeRepeated(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $bad = $document; $bad['allocations'][0]['source_enrollment_id'] = '28';
        $bad = $this->sign($bad, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($bad, $proof), 422);
        $document['allocations'][0]['origin_payment_uuids'][] = $document['allocations'][0]['origin_payment_uuids'][0];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
    }

    public function testFutureOrMalformedTimestampsCannotBeSettledEvidence(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        foreach (['2099-01-01 00:00:00', '2026-02-30 00:00:00', '2026-10-01'] as $date) {
            $invalid = $document; $invalid['settled_at'] = $date;
            $invalid = $this->sign($invalid, $secret);
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($invalid, $proof), 422);
        }
    }

    public function testSignedAttestationCannotPrecedeTheSettledReturn(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['verified_at'] = '2026-09-30 09:00:00';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
        $document['verified_at'] = $document['settled_at'];
        $document = $this->sign($document, $secret);
        Assert::same($document['settled_at'], (new Verifier($config))->verify($document, $proof)['verified_at']);
    }

    public function testNotificationContactIsValidatedAndOptional(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['notification'] = ['email' => "person@example.invalid\r\nBcc:x@example.invalid", 'evidence_ref' => 'CONTACT-1'];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
        $document['notification'] = null; $document = $this->sign($document, $secret);
        Assert::same(null, (new Verifier($config))->verify($document, $proof)['notification']);
    }

    public function testEquivalentJsonFormattingHasTheSameImmutableDocumentId(): void
    {
        [, $document] = $this->fixture();
        $reordered = array_reverse($document, true);
        Assert::same(Verifier::documentId($document), Verifier::documentId($reordered));
    }

    public function testPrivateIntakeAndRepeatedReadAreImmutable(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $this->privateDirectory(function (string $dir) use ($config, $document, $proof): void {
            $config['refund_registration']['private_evidence_dir'] = $dir;
            $source = new Source($config);
            $first = $source->import($document, $proof);
            $again = $source->import($document, $proof);
            Assert::same($first, $again);
            Assert::same(2, count(glob($dir . '/*')));
            Assert::same('40.00', $source->load($first['evidence_id'])['amount']);
            Assert::same(0600, fileperms($dir . '/' . $first['evidence_id'] . '.source') & 0777);
        });
    }

    public function testCustodyDetectsSourceTamperingAndPublicPermissions(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $this->privateDirectory(function (string $dir) use ($config, $document, $proof): void {
            $config['refund_registration']['private_evidence_dir'] = $dir;
            $source = new Source($config); $id = $source->import($document, $proof)['evidence_id'];
            $path = $dir . '/' . $id . '.source';
            file_put_contents($path, 'tampered synthetic evidence');
            Assert::throws(SifException::class, fn () => $source->load($id), 409);
            file_put_contents($path, $proof); chmod($path, 0644); clearstatcache();
            Assert::throws(SifException::class, fn () => $source->load($id), 503);
        });
    }

    public function testEvidenceIntakeIsDisabledUnlessExplicitlyConfigured(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $config['refund_registration']['evidence_import_enabled'] = false;
        Assert::throws(SifException::class, fn () => (new Source($config))->import($document, $proof), 403);
    }

    public function testPathTraversalSymlinksAndPublicDirectoriesAreRejected(): void
    {
        [$config] = $this->fixture();
        Assert::throws(SifException::class, fn () => (new Source($config))->load('../private'), 422);
        $this->privateDirectory(function (string $dir): void {
            mkdir($dir . '/private', 0700); symlink($dir . '/private', $dir . '/link');
            Assert::throws(SifException::class, fn () => Source::assertPrivateDirectory($dir . '/link'), 503);
            mkdir($dir . '/public', 0700);
            Assert::throws(SifException::class, fn () => Source::assertPrivateDirectory($dir . '/public'), 503);
            unlink($dir . '/link'); rmdir($dir . '/private'); rmdir($dir . '/public');
        });
    }

    public function testHostingPrivateSiblingOfPublicIsAccepted(): void
    {
        $this->privateDirectory(function (string $dir): void {
            mkdir($dir . '/htdocs', 0700); mkdir($dir . '/htdocs/private', 0700);
            Assert::same($dir . '/htdocs/private', Source::assertPrivateDirectory($dir . '/htdocs/private'));
            rmdir($dir . '/htdocs/private'); rmdir($dir . '/htdocs');
        });
    }

    public function testConfigurationFailuresAreDeferredToTheAuditedBoundary(): void
    {
        $name = 'SIF_REFUND_EVIDENCE_PUBLIC_KEYS_FILE'; $previous = getenv($name);
        try {
            putenv($name . '=/missing-private-uc028/keys.json');
            $config = RefundRegistrationConfiguration::fromEnvironment(['env' => 'test']);
            Assert::same(true, $config['refund_registration']['evidence_configuration_error']);
            [, $document, $proof] = $this->fixture();
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 503);
        } finally { $previous === false ? putenv($name) : putenv($name . '=' . $previous); }
    }

    private function fixture(): array
    {
        $pair = sodium_crypto_sign_keypair(); $secret = sodium_crypto_sign_secretkey($pair);
        $proof = "Synthetic independent bank record RETURN-28; EUR40; not production data.\n";
        $config = ['env' => 'test', 'refund_registration' => ['evidence_import_enabled' => true,
            'evidence_keys' => ['test-key' => ['public_key_hex' => bin2hex(sodium_crypto_sign_publickey($pair)),
                'environment' => 'test', 'methods' => ['TRANSFERENCIA', 'MANUAL'], 'providers' => ['SYNTHETIC-BANK']]]]];
        $payload = ['version' => Verifier::VERSION, 'key_id' => 'test-key', 'environment' => 'test',
            'external_refund_id' => 'RETURN-28', 'provider' => 'SYNTHETIC-BANK', 'method' => 'TRANSFERENCIA',
            'reference' => 'RETURN-28', 'bank' => 'SYNTHETIC-ACCOUNT', 'status' => 'SETTLED',
            'amount' => '40.00', 'currency' => 'EUR', 'settled_at' => '2026-10-01 10:00:00',
            'source_evidence_sha256' => hash('sha256', $proof), 'verified_by' => 'independent-fixture',
            'verified_at' => '2026-10-01 11:00:00',
            'beneficiary' => ['type' => 'PERSON', 'ref' => 'SYNTHETIC-OWNER', 'name' => 'Synthetic owner',
                'destination_sha256' => hash('sha256', 'synthetic-destination')],
            'allocations' => [['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'source_enrollment_id' => 28,
                'amount' => '40.00', 'origin_payment_uuids' => ['22222222-2222-4222-8222-222222222222'],
                'owner_type' => 'PERSON', 'owner_ref' => 'SYNTHETIC-OWNER', 'ownership_basis' => 'DIRECT',
                'ownership_evidence_ref' => 'PRIVATE-OWNERSHIP-1', 'consent_evidence_ref' => null, 'uuid_credit' => null]],
            'notification' => ['email' => 'recipient@example.invalid', 'evidence_ref' => 'PRIVATE-CONTACT-1']];
        return [$config, $this->sign($payload, $secret), $proof, $secret];
    }

    private function sign(array $payload, string $secret): array
    {
        unset($payload['signature']);
        $payload['signature'] = base64_encode(sodium_crypto_sign_detached(Verifier::signingMessage($payload), $secret));
        return $payload;
    }

    private function privateDirectory(callable $callback): void
    {
        $dir = sys_get_temp_dir() . '/uc028-evidence-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try { $callback($dir); }
        finally {
            foreach (glob($dir . '/*') ?: [] as $file) if (is_file($file) || is_link($file)) unlink($file);
            if (is_dir($dir)) rmdir($dir);
        }
    }
}
