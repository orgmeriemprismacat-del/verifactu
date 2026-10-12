<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;

/**
 * Regression: a fiscal ALTA may never freeze data that the immutable PDF
 * renderer will later reject merely because emission happened on DEV/TEST.
 */
final class FiscalPdfPreissueValidationTest
{
    public function testFullInvoiceRecipientAddressIsRequiredInAllEnvironments(): void
    {
        foreach (['development', 'test', 'preproduction', 'production'] as $environment) {
            $this->withIssuerEnvironment(['SIF_ENV' => $environment], function () use ($environment): void {
                foreach (['F1', 'R1', 'R3', 'R4'] as $type) {
                    foreach (['name', 'address', 'cp', 'city', 'country'] as $field) {
                        $payload = Fixtures::invoicePayload(['type' => $type]);
                        unset($payload['billing'][$field]);
                        $exception = Assert::throws(
                            SifException::class,
                            static fn () => (new FiscalSnapshotFactory())->freeze(
                                $payload,
                                'A2026/000001',
                                new \DateTimeImmutable('2026-10-12 10:00:00')
                            ),
                            422
                        );
                        Assert::stringContainsString('billing.' . $field, $exception->getMessage());
                    }
                }
            });
        }
    }

    public function testDevelopmentMissingIssuerPostalSettingsAreRejectedBeforeFreeze(): void
    {
        foreach ([
            'SIF_ISSUER_ADDRESS',
            'SIF_ISSUER_POSTAL_CODE',
            'SIF_ISSUER_CITY',
            'SIF_ISSUER_COUNTRY',
        ] as $setting) {
            $this->withIssuerEnvironment(['SIF_ENV' => 'development', $setting => null], function () use ($setting): void {
                $error = Assert::throws(
                    SifException::class,
                    static fn () => (new FiscalSnapshotFactory())->freeze(
                        Fixtures::invoicePayload(), 'A2026/000001', new \DateTimeImmutable('2026-10-12')
                    ),
                    422
                );
                Assert::stringContainsString($setting, $error->getMessage());
            });
        }
    }

    public function testDevelopmentRejectsIssuerValuesTheRendererCannotPrint(): void
    {
        foreach (['SIF_ISSUER_ADDRESS', 'SIF_ISSUER_PROVINCE'] as $setting) {
            $this->withIssuerEnvironment(
                ['SIF_ENV' => 'development', $setting => str_repeat('X', 251)],
                function () use ($setting): void {
                    $error = Assert::throws(
                        SifException::class,
                        static fn () => (new FiscalSnapshotFactory())->freeze(
                            Fixtures::invoicePayload(), 'A2026/000001', new \DateTimeImmutable('2026-10-12')
                        ),
                        422
                    );
                    Assert::stringContainsString($setting, $error->getMessage());
                }
            );
        }
    }

    public function testMissingPdfTaxMetadataIsRejectedBeforeFiscalSnapshot(): void
    {
        $this->withIssuerEnvironment(['SIF_ENV' => 'development'], function (): void {
            foreach (['iva_import', 'iva_regim'] as $field) {
                $payload = Fixtures::invoicePayload();
                unset($payload['totals'][$field]);
                $error = Assert::throws(
                    SifException::class,
                    static fn () => (new FiscalSnapshotFactory())->freeze(
                        $payload, 'A2026/000001', new \DateTimeImmutable('2026-10-12')
                    ),
                    422
                );
                Assert::stringContainsString('totals.' . $field, $error->getMessage());
            }
        });
    }

    public function testSimplifiedF2MayOmitRecipientPostalDataButNotIssuerPostalData(): void
    {
        $this->withIssuerEnvironment(['SIF_ENV' => 'development'], function (): void {
            $payload = Fixtures::invoicePayload(['type' => 'F2']);
            foreach (['address', 'cp', 'city', 'country'] as $field) {
                unset($payload['billing'][$field]);
            }
            $snapshot = (new FiscalSnapshotFactory())->freeze(
                $payload, 'A2026/000001', new \DateTimeImmutable('2026-10-12')
            );
            Assert::same('F2', $snapshot['invoice']['type']);
            Assert::same('Carrer Fiscal de Prova 12', $snapshot['issuer']['address']);
        });
    }

    private function withIssuerEnvironment(array $overrides, callable $callback): void
    {
        $values = array_replace([
            'SIF_ENV' => 'development',
            'SIF_ISSUER_NIF' => 'G17881988',
            'SIF_ISSUER_NAME' => 'Associacio PrisMa sintètica',
            'SIF_ISSUER_ADDRESS' => 'Carrer Fiscal de Prova 12',
            'SIF_ISSUER_POSTAL_CODE' => '08001',
            'SIF_ISSUER_CITY' => 'Barcelona',
            'SIF_ISSUER_PROVINCE' => 'Barcelona',
            'SIF_ISSUER_COUNTRY' => 'ES',
            'SIF_AEAT_SYSTEM_NAME' => 'SIF PrisMa',
            'SIF_AEAT_SYSTEM_ID' => 'PM',
            'SIF_AEAT_SYSTEM_VERSION' => 'unit-test',
            'SIF_AEAT_INSTALLATION_ID' => 'LOCAL',
        ], $overrides);
        $previous = [];
        foreach ($values as $name => $value) {
            $previous[$name] = getenv($name);
            $value === null ? putenv($name) : putenv($name . '=' . $value);
        }

        try {
            $callback();
        } finally {
            foreach ($previous as $name => $value) {
                $value === false ? putenv($name) : putenv($name . '=' . $value);
            }
        }
    }
}
