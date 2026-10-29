<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentHttpInputValidatorTest
{
    private function payload(): array
    {
        return ['contract_version' => 'UC004-V2', 'billing_country' => 'ES', 'action' => 'preview', 'inscription_ids' => [10], 'entity_id' => 42];
    }

    public function testValidPreviewPreservesSelectionAndOmitsEmptyObservations(): void
    {
        $result = InvoiceBeforePaymentHttpInputValidator::normalize($this->payload());
        Assert::same(42, $result['entity_id']);
        Assert::same([10], $result['inscription_ids']);
        Assert::same(['billing_country' => 'ES'], $result['context']);
        Assert::same(null, $result['expected_fingerprint']);
    }

    public function testValidConfirmNormalizesFingerprintAndObservations(): void
    {
        $payload = $this->payload();
        $payload['action'] = ' CONFIRM ';
        $payload['confirmed_fiscal_snapshot'] = true;
        $payload['entity_id'] = '42';
        $payload['observations'] = '  Enviar a empresa  ';
        $payload['expected_fingerprint'] = strtoupper(str_repeat('ab', 32));
        $result = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
        Assert::same('confirm', $result['action']);
        Assert::same(42, $result['entity_id']);
        Assert::same(['observations' => 'Enviar a empresa', 'billing_country' => 'ES', 'confirmed_fiscal_snapshot' => true], $result['context']);
        Assert::same(str_repeat('ab', 32), $result['expected_fingerprint']);
    }

    public function testRejectsMalformedEntityIdsWithoutNumericCoercion(): void
    {
        foreach ([null, 0, -1, true, false, 1.5, [], ['42'], '0', '01', '+1', ' 42 ', '42rest', '1e2', (string) PHP_INT_MAX . '0'] as $bad) {
            $payload = $this->payload();
            $payload['entity_id'] = $bad;
            Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        }
    }

    public function testRejectsMalformedObservationsAndLength(): void
    {
        foreach ([null, false, 15, [], ['content']] as $bad) {
            $payload = $this->payload();
            $payload['observations'] = $bad;
            Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        }
        $payload = $this->payload();
        $payload['observations'] = str_repeat('à', 501);
        Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        $payload['observations'] = str_repeat('à', 500);
        Assert::same(str_repeat('à', 500), InvoiceBeforePaymentHttpInputValidator::normalize($payload)['context']['observations']);
    }

    public function testRejectsMalformedVersionActionAndSelection(): void
    {
        foreach ([[], null, 1, 'UC004-V3'] as $bad) {
            $payload = $this->payload();
            $payload['contract_version'] = $bad;
            Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        }
        foreach ([[], null, false, 'register_payment'] as $bad) {
            $payload = $this->payload();
            $payload['action'] = $bad;
            Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        }
        foreach ([null, [], '10'] as $bad) {
            $payload = $this->payload();
            $payload['inscription_ids'] = $bad;
            Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        }
    }

    public function testNormalizesAndSortsSelectionWithoutChangingEntity(): void
    {
        $payload = $this->payload();
        $payload['inscription_ids'] = ['3', 1, '2'];
        $result = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
        Assert::same([1, 2, 3], $result['inscription_ids']);
        Assert::same(42, $result['entity_id']);
    }

    public function testRejectsMalformedDuplicatedOrExcessiveSelection(): void
    {
        $invalid = [
            [1, 1], [1, '1'], ['01'], ['0'], ['+1'], [' 1 '],
            [true], [false], [1.5], [[]], ['1junk'], ['1e2'],
            [(string) PHP_INT_MAX . '0'],
            ['a' => 1], range(1, 201),
        ];
        foreach ($invalid as $bad) {
            $payload = $this->payload();
            $payload['inscription_ids'] = $bad;
            Assert::throws(
                SifException::class,
                static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload),
                422
            );
        }
        $payload = $this->payload();
        $payload['inscription_ids'] = range(1, 200);
        Assert::same(200, count(InvoiceBeforePaymentHttpInputValidator::normalize($payload)['inscription_ids']));
    }

    public function testUc069SignedProvinceIsNormalizedForPreviewAndConfirm(): void
    {
        $payload = $this->payload();
        $payload['billing_province'] = '  Barcelona  ';
        Assert::same(
            ['billing_province' => 'Barcelona', 'billing_country' => 'ES'],
            InvoiceBeforePaymentHttpInputValidator::normalize($payload)['context']
        );

        $payload['action'] = 'confirm';
        $payload['confirmed_fiscal_snapshot'] = true;
        $payload['expected_fingerprint'] = str_repeat('a', 64);
        Assert::same(
            ['billing_province' => 'Barcelona', 'billing_country' => 'ES', 'confirmed_fiscal_snapshot' => true],
            InvoiceBeforePaymentHttpInputValidator::normalize($payload)['context']
        );
    }

    public function testV1PreviewRejectsExplicitRecipientIdentificationButKeepsConsultativeProvince(): void
    {
        $legacy = [
            'contract_version' => 'UC004-V1',
            'action' => 'preview',
            'inscription_ids' => [10],
            'entity_id' => 42,
        ];
        Assert::same([], InvoiceBeforePaymentHttpInputValidator::normalize($legacy)['context']);

        $province = $legacy;
        $province['billing_province'] = ' Girona ';
        Assert::same(
            ['billing_province' => 'Girona'],
            InvoiceBeforePaymentHttpInputValidator::normalize($province)['context']
        );

        foreach ([
            ['billing_country' => 'ES'],
            ['billing_id_type' => 'NIF'],
            ['billing_id_country' => 'FR'],
            ['billing_document' => 'A12345678'],
            ['billing_country' => 'FR', 'billing_province' => 'Girona'],
        ] as $declaration) {
            $input = array_replace($legacy, $declaration);
            Assert::throws(
                SifException::class,
                static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($input),
                422
            );
        }
    }

    public function testUc087DocumentCorrectionRequiresV2AndKeepsDocumentCase(): void
    {
        $old = $this->payload();
        $old['contract_version'] = 'UC004-V1';
        $old['billing_document'] = 'B12345674';
        Assert::throws(SifException::class,
            static fn() => InvoiceBeforePaymentHttpInputValidator::normalize($old), 422);

        $es = $this->payload();
        $es['billing_document'] = 'B12345674';
        $es['billing_id_type'] = 'NIF';
        $parsed = InvoiceBeforePaymentHttpInputValidator::normalize($es);
        Assert::same('B12345674', $parsed['context']['billing_document']);

        $foreign = $this->payload();
        $foreign['billing_country'] = 'FR';
        $foreign['billing_id_type'] = '03';
        $foreign['billing_id_country'] = 'DE';
        $foreign['billing_document'] = 'pA-1234/7';
        $parsed = InvoiceBeforePaymentHttpInputValidator::normalize($foreign);
        Assert::same('pA-1234/7', $parsed['context']['billing_document']);
        Assert::same('DE', $parsed['context']['billing_id_country']);

        foreach ([null, '', "\u{200B}", "p\u{202E}assport", "<ID>",
            str_repeat('X', 21)] as $bad) {
            $candidate = $foreign;
            $candidate['billing_document'] = $bad;
            Assert::throws(SifException::class,
                static fn() => InvoiceBeforePaymentHttpInputValidator::normalize($candidate), 422);
        }
    }

    public function testUc069SignedProvinceRejectsInvalidValues(): void
    {
        foreach ([null, '', ' ', 5, false, [], '<script>', str_repeat('x', 101)] as $bad) {
            $payload = $this->payload();
            $payload['billing_province'] = $bad;
            Assert::throws(
                SifException::class,
                static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload),
                422
            );
        }
    }

    public function testUc069RejectsConfirmWithoutExplicitBooleanAcceptance(): void
    {
        foreach ([null, false, 0, 1, 'true', ['confirmed' => true]] as $value) {
            $payload = $this->payload();
            $payload['action'] = 'confirm';
            $payload['expected_fingerprint'] = str_repeat('a', 64);
            if ($value !== null) {
                $payload['confirmed_fiscal_snapshot'] = $value;
            }
            Assert::throws(
                SifException::class,
                static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload),
                422
            );
        }
        $payload = $this->payload();
        $payload['action'] = 'confirm';
        $payload['expected_fingerprint'] = str_repeat('a', 64);
        $payload['confirmed_fiscal_snapshot'] = true;
        $accepted = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
        Assert::same('confirm', $accepted['action']);
        Assert::same(true, $accepted['context']['confirmed_fiscal_snapshot'] ?? null);
    }

    public function testRejectsInvalidConfirmFingerprint(): void
    {
        foreach ([null, false, [], 'bad', str_repeat('x', 64)] as $bad) {
            $payload = $this->payload();
            $payload['action'] = 'confirm';
            $payload['confirmed_fiscal_snapshot'] = true;
            $payload['expected_fingerprint'] = $bad;
            Assert::throws(SifException::class, static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload), 422);
        }
    }
}
