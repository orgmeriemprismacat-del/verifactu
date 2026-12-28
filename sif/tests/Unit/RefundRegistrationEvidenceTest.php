<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource as Source;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Service\RefundRegistrationEvidenceIntake;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundWorkflowPdo;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\RefundRegistrationReceiptClaim;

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

    public function testSignedIntermediateCreditRightsPreserveExistingAttestations(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $originalId = Verifier::documentId($document);
        $legacy = (new Verifier($config))->verify($document, $proof);
        Assert::same(false, array_key_exists('credit_ownership_bindings', $legacy['allocations'][0]));
        Assert::same($originalId, $legacy['evidence_id']);
        $binding = $this->creditBinding();
        $document['allocations'][0]['credit_ownership_bindings'] = [$binding];
        $document = $this->sign($document, $secret);
        $result = (new Verifier($config))->verify($document, $proof);
        Assert::same([$binding], $result['allocations'][0]['credit_ownership_bindings']);
        Assert::same(null, $result['allocations'][0]['uuid_credit']);
        Assert::same(false, $originalId === $result['evidence_id']);
        Assert::same(Verifier::documentId($document), $result['evidence_id']);
    }

    public function testSignatureCoversIntermediateCreditUuidAndRights(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['allocations'][0]['credit_ownership_bindings'] = [$this->creditBinding()];
        $document = $this->sign($document, $secret);
        foreach (['uuid_credit' => '66666666-6666-4666-8666-666666666666',
            'ownership_evidence_ref' => 'SUBSTITUTED-RIGHT', 'consent_evidence_ref' => 'SUBSTITUTED-CONSENT'] as $key => $value) {
            $changed = $document;
            $changed['allocations'][0]['credit_ownership_bindings'][0][$key] = $value;
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($changed, $proof), 409);
        }
    }

    public function testIntermediateCreditBindingRequiresExactIdentityAndProof(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        foreach (['uuid_credit' => ['not-a-uuid', 422], 'owner_type' => ['BILLING_PARTY', 422],
            'owner_ref' => ['ANOTHER-OWNER', 409], 'ownership_evidence_ref' => ['', 422],
            'ownership_basis' => ['INFERRED_FROM_INVOICE', 409]] as $key => [$value, $status]) {
            $invalid = $document; $binding = $this->creditBinding(); $binding[$key] = $value;
            $invalid['allocations'][0]['credit_ownership_bindings'] = [$binding];
            $invalid = $this->sign($invalid, $secret);
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($invalid, $proof), $status);
        }
        $binding = $this->creditBinding(); unset($binding['ownership_evidence_ref']);
        $document['allocations'][0]['credit_ownership_bindings'] = [$binding];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
    }

    public function testIntermediateCreditRightRequiresItsOwnConsent(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $document['beneficiary']['ref'] = 'AUTHORIZED-ASSIGNEE';
        $document['allocations'][0]['ownership_basis'] = 'ASSIGNMENT';
        $document['allocations'][0]['consent_evidence_ref'] = 'PRIVATE-CURRENT-FUNDS-CONSENT';
        $document['allocations'][0]['credit_ownership_bindings'] = [$this->creditBinding()];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
        $document['allocations'][0]['credit_ownership_bindings'][0]['ownership_basis'] = 'ASSIGNMENT';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
        $document['allocations'][0]['credit_ownership_bindings'][0]['consent_evidence_ref'] = 'PRIVATE-EXACT-CREDIT-CONSENT';
        $document = $this->sign($document, $secret);
        Assert::same('PRIVATE-EXACT-CREDIT-CONSENT', (new Verifier($config))->verify($document, $proof)
            ['allocations'][0]['credit_ownership_bindings'][0]['consent_evidence_ref']);
    }

    public function testIntermediateCreditBindingsAreBoundedLists(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $tooMany = [];
        for ($i = 1; $i <= 51; $i++) {
            $binding = $this->creditBinding();
            $binding['uuid_credit'] = sprintf('%08x-5555-4555-8555-555555555555', $i);
            $tooMany[] = $binding;
        }
        foreach ([null, true, [], 'verified', ['uuid' => $this->creditBinding()], $tooMany] as $bindings) {
            $invalid = $document; $invalid['allocations'][0]['credit_ownership_bindings'] = $bindings;
            $invalid = $this->sign($invalid, $secret);
            Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($invalid, $proof), 422);
        }
    }

    public function testIntermediateCreditBindingsHaveADocumentWideBound(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $bindings = [];
        for ($i = 1; $i <= 50; $i++) {
            $binding = $this->creditBinding();
            $binding['uuid_credit'] = sprintf('%08x-5555-4555-8555-555555555555', $i);
            $bindings[] = $binding;
        }
        $part = $document['allocations'][0]; $part['credit_ownership_bindings'] = $bindings;
        $document['allocations'] = [$part, $part]; $document['allocations'][1]['source_enrollment_id'] = 29;
        $document['amount'] = '80.00'; $document = $this->sign($document, $secret);
        Assert::same(2, count((new Verifier($config))->verify($document, $proof)['allocations']));
        $part['source_enrollment_id'] = 30; $part['credit_ownership_bindings'] = [$bindings[0]];
        $document['allocations'][] = $part; $document['amount'] = '120.00';
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
    }

    public function testCreditOwnershipIdentityCannotBeDuplicated(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $binding = $this->creditBinding();
        $duplicate = $document; $duplicate['allocations'][0]['credit_ownership_bindings'] = [$binding, $binding];
        $duplicate = $this->sign($duplicate, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($duplicate, $proof), 409);
        $document['allocations'][0]['uuid_credit'] = $binding['uuid_credit'];
        $document['allocations'][0]['credit_ownership_bindings'] = [$binding];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 409);
    }

    public function testIntermediateCreditOwnershipNeverAcceptsProofBooleans(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $binding = $this->creditBinding(); $binding['owner_verified'] = true;
        $document['allocations'][0]['credit_ownership_bindings'] = [$binding];
        $document = $this->sign($document, $secret);
        Assert::throws(SifException::class, fn () => (new Verifier($config))->verify($document, $proof), 422);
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

    public function testStagedIntakeRequiresDevModeExactActorAndWriteRole(): void
    {
        [$config] = $this->fixture();
        $p = &$config['refund_registration'];
        $p['transitional_only'] = true;
        $p['evidence_http_import_enabled'] = true;
        $p['evidence_http_import_actor'] = 'gestio-test';
        $p['write_roles'] = ['ACCOUNTING'];
        $actor = ['actor_id' => 'gestio-test', 'roles' => ['ACCOUNTING']];
        Assert::same('ACCOUNTING', (new RefundRegistrationEvidenceIntake($config))->authorizeHttp($actor));
        foreach ([['actor_id' => 'other'], ['roles' => ['AUDITOR']]] as $change) {
            Assert::throws(SifException::class, fn () => (new RefundRegistrationEvidenceIntake($config))->authorizeHttp(array_replace($actor, $change)), 403);
        }
        foreach (['evidence_http_import_enabled', 'evidence_import_enabled', 'transitional_only'] as $gate) {
            $off = $config; $off['refund_registration'][$gate] = false;
            Assert::throws(SifException::class, fn () => (new RefundRegistrationEvidenceIntake($off))->authorizeHttp($actor), 403);
        }
        $config['env'] = 'production';
        Assert::throws(SifException::class, fn () => (new RefundRegistrationEvidenceIntake($config))->authorizeHttp($actor), 403);
    }

    public function testStagedIntakeVerifiesPrivateEnvelopeBeforeCustodyAndRejectsTampering(): void
    {
        [$config, $document, $proof] = $this->fixture();
        $this->privateDirectory(function (string $stage) use ($config, $document, $proof): void {
            $this->privateDirectory(function (string $custody) use ($config, $document, $proof, $stage): void {
                $config['refund_registration']['evidence_staging_dir'] = $stage;
                $config['refund_registration']['private_evidence_dir'] = $custody;
                $intake = new RefundRegistrationEvidenceIntake($config);
                $id = Verifier::documentId($document);
                $input = ['evidence_id' => $id];
                file_put_contents($stage . '/' . $id . '.json', Verifier::canonicalJson($document));
                file_put_contents($stage . '/' . $id . '.source', $proof);
                chmod($stage . '/' . $id . '.json', 0600);
                chmod($stage . '/' . $id . '.source', 0600);
                clearstatcache();
                [$read, $bytes] = $intake->readStaged($input);
                Assert::same($id, Verifier::documentId($read));
                Assert::same($proof, $bytes);
                Assert::same([], glob($custody . '/*'));
                Assert::throws(SifException::class, fn () => $intake->readStaged(['evidence_id' => '../private']), 422);
                Assert::throws(SifException::class, fn () => $intake->readStaged($input + ['amount' => '1.00']), 422);
                file_put_contents($stage . '/' . $id . '.source', $proof . 'changed');
                clearstatcache();
                Assert::throws(SifException::class, fn () => $intake->readStaged($input), 409);
                Assert::same([], glob($custody . '/*'));
                $config['refund_registration']['evidence_staging_dir'] = $custody;
                Assert::throws(SifException::class, fn () => (new RefundRegistrationEvidenceIntake($config))->readStaged($input), 503);
            });
        });
    }

    public function testTransitionalIntakeSerializesReplayAndRejectsAnotherSignedEnvelopeForSameBytes(): void
    {
        [$config, $document, $proof, $secret] = $this->fixture();
        $config['refund_registration']['transitional_only'] = true;
        $this->privateDirectory(function (string $dir) use ($config, $document, $proof, $secret): void {
            $config['refund_registration']['private_evidence_dir'] = $dir;
            $db = new RefundWorkflowPdo();
            $gateway = new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator()));
            $intake = new RefundRegistrationEvidenceIntake($config);
            $run = static function (array $doc) use ($config, $db, $gateway, $intake, $proof): array {
                $audit = (new PaymentAuditContextFactory())->forCli($config, 'test-intake', 'RECONCILE', 'UC028_EVIDENCE_INTAKE');
                return $intake->run($db, $gateway, $audit, static fn () => [$doc, $proof]);
            };
            $before = $db->summary();
            $name = RefundRegistrationReceiptClaim::lockName('TEST', hash('sha256', $proof));
            Assert::same(true, strlen($name) <= 64);
            Assert::same(false, $name === RefundRegistrationReceiptClaim::lockName('DEVELOPMENT', hash('sha256', $proof)));
            $db->refuseLock = $name;
            Assert::throws(SifException::class, fn () => $run($document), 409);
            Assert::same([], glob($dir . '/*'));
            $db->refuseLock = null;
            $db->loseCommitAck = true;
            Assert::throws(\RuntimeException::class, fn () => $run($document));
            Assert::same(1, count($db->state['sif_audit']));
            $first = $run($document);
            Assert::same($first, $run($document));
            Assert::same(1, count($db->state['sif_audit']));
            $changed = $document;
            $changed['reference'] = 'SECOND-SIGNED-REFERENCE';
            $changed = $this->sign($changed, $secret);
            Assert::throws(SifException::class, fn () => $run($changed), 409);
            Assert::same(1, count($db->state['sif_audit']));
            Assert::same(2, count(glob($dir . '/*')));
            Assert::same($before, $db->summary());
            Assert::same(['release', $name], $db->lockCalls[array_key_last($db->lockCalls)]);
        });
    }

    public function testNativeJointFreeLineReceiptRequiresExactDistinctSignedSlices(): void
    {
        [$config,$doc,$proof,$secret]=$this->fixture();
        $config['env']=$doc['environment']=$config['refund_registration']['evidence_keys']['test-key']['environment']='development';
        $doc['beneficiary']['type']='ENTITY';$doc['beneficiary']['ref']='NIF:12345678Z';
        $a=$doc['allocations'][0];$a['source_enrollment_id']=null;$a['uc004_entity_line']=2;
        $a['owner_type']='ENTITY';$a['owner_ref']='NIF:12345678Z';$a['amount']='15.00';
        $b=$a;$b['uc004_entity_line']=3;$b['amount']='25.00';
        $doc['allocations']=[$a,$b];$verifier=new Verifier($config);
        Assert::same(2,count($verifier->verify($this->sign($doc,$secret),$proof)['allocations']));
        $bad=$doc;$bad['allocations'][1]['uc004_entity_line']=2;
        Assert::throws(SifException::class,fn()=>$verifier->verify($this->sign($bad,$secret),$proof),409);
        $mixed=$doc;unset($mixed['allocations'][1]['uc004_entity_line']);$mixed['allocations'][1]['source_enrollment_id']=28;
        $actual=$verifier->verify($this->sign($mixed,$secret),$proof);
        $plan=(new \Prisma\Sif\Service\RefundRegistrationSourceResolver())->receiptPlan($actual);
        Assert::same('40.00',$plan['amount']);
        Assert::same(2500,\Prisma\Sif\Service\RefundRegistrationSourceResolver::memberCents($actual));
        $bad=$mixed;$bad['allocations'][0]['owner_ref']='NIF:OTHER';
        Assert::throws(SifException::class,fn()=>$verifier->verify($this->sign($bad,$secret),$proof),409);
    }

    public function testIndependentNonNativeLineRequiresSignedCreditAndExactOriginalReceipts(): void
    {
        [$config,$doc,$proof,$secret]=$this->fixture();
        $config['env']=$doc['environment']=$config['refund_registration']['evidence_keys']['test-key']['environment']='development';
        $line=$doc['allocations'][0];
        $line['source_enrollment_id']=null;$line['uc004_entity_line']=1;$line['amount']='40.00';
        $binding=$this->creditBinding();$binding['owner_type']=$line['owner_type'];$binding['owner_ref']=$line['owner_ref'];
        $binding['ownership_basis']='DIRECT';$binding['consent_evidence_ref']=null;
        $line['credit_ownership_bindings']=[$binding];
        $doc['allocations']=[$line];$verifier=new Verifier($config);
        $verified=$verifier->verify($this->sign($doc,$secret),$proof);
        $plan=(new \Prisma\Sif\Service\RefundRegistrationSourceResolver())->receiptPlan($verified);
        Assert::same('40.00',$plan['amount']);
        Assert::same(0,\Prisma\Sif\Service\RefundRegistrationSourceResolver::memberCents($verified));
        $bad=$doc;unset($bad['allocations'][0]['credit_ownership_bindings']);
        Assert::throws(SifException::class,fn()=>$verifier->verify($this->sign($bad,$secret),$proof),422);
        $bad=$doc;$bad['allocations'][0]['credit_ownership_bindings'][0]['owner_ref']='FOREIGN';
        Assert::throws(SifException::class,fn()=>$verifier->verify($this->sign($bad,$secret),$proof),409);
        $bad=$doc;$bad['allocations'][0]['credit_ownership_bindings'][]=$binding;
        Assert::throws(SifException::class,fn()=>$verifier->verify($this->sign($bad,$secret),$proof),422);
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

    private function creditBinding(): array
    {
        return ['uuid_credit' => '55555555-5555-4555-8555-555555555555',
            'owner_type' => 'PERSON', 'owner_ref' => 'SYNTHETIC-OWNER', 'ownership_basis' => 'DIRECT',
            'ownership_evidence_ref' => 'PRIVATE-RIGHT-OVER-EXACT-CREDIT', 'consent_evidence_ref' => null];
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
