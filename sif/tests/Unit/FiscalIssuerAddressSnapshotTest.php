<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalIssuerAddressSnapshotTest
{
    public function testIssuerPostalAddressIsFrozenAndDoesNotFollowLaterEnvironmentChanges(): void
    {
        $variables = [
            'SIF_ENV' => 'test',
            'SIF_ISSUER_NIF' => 'G00000000',
            'SIF_ISSUER_NAME' => 'Associacio PrisMa',
            'SIF_ISSUER_ADDRESS' => 'Carrer Antic 11',
            'SIF_ISSUER_POSTAL_CODE' => '08001',
            'SIF_ISSUER_CITY' => 'Barcelona',
            'SIF_ISSUER_PROVINCE' => 'Barcelona',
            'SIF_ISSUER_COUNTRY' => 'ES',
        ];
        $previous = [];
        foreach ($variables as $name => $value) {
            $previous[$name] = getenv($name);
            putenv($name . '=' . $value);
        }

        try {
            $payload = [
                'type' => 'F1',
                'source_channel' => 'INTRANET',
                'billing' => [
                    'name' => 'Destinatari prova', 'nif' => '12345678Z',
                    'address' => 'Carrer Destinatari 1', 'cp' => '08001',
                    'city' => 'Barcelona', 'province' => 'Barcelona', 'country' => 'ES',
                ],
                'totals' => [
                    'total' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'EXEMPT',
                ],
                'lines' => [[
                    'concept' => 'Curs sintètic',
                    'quantity' => '1.00',
                    'base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'total' => '120.00',
                ]],
            ];
            $date = new \DateTimeImmutable('2026-10-10 10:00:00', new \DateTimeZone('Europe/Madrid'));
            $old = (new FiscalSnapshotFactory())->freeze($payload, 'A2026/000001', $date);
            Assert::same('Carrer Antic 11', $old['issuer']['address']);
            Assert::same('08001', $old['issuer']['postal_code']);
            Assert::same('Barcelona', $old['issuer']['city']);
            Assert::same('ES', $old['issuer']['country']);

            putenv('SIF_ISSUER_ADDRESS=Carrer Nou 23');
            $new = (new FiscalSnapshotFactory())->freeze($payload, 'A2026/000002', $date);
            Assert::same('Carrer Nou 23', $new['issuer']['address']);
            Assert::same('Carrer Antic 11', $old['issuer']['address']);
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
    }
    public function testPreproductionBlocksInvoiceIssueWithoutIssuerFiscalAddress(): void
    {
        $keys = ['SIF_ENV', 'SIF_ISSUER_NIF', 'SIF_ISSUER_NAME', 'SIF_ISSUER_ADDRESS'];
        $old = [];
        foreach ($keys as $key) {
            $old[$key] = getenv($key);
        }

        try {
            putenv('SIF_ENV=preproduction');
            putenv('SIF_ISSUER_NIF=G17881988');
            putenv('SIF_ISSUER_NAME=Associacio PrisMa');
            putenv('SIF_ISSUER_ADDRESS');

            $payload = [
                'type' => 'F1', 'source_channel' => 'INTRANET',
                'billing' => ['name' => 'Client', 'nif' => '12345678Z'],
                'totals' => ['total' => '120.00', 'taxable_base' => '120.00'],
                'lines' => [['concept' => 'Curs', 'total' => '120.00']],
            ];
            Assert::throws(SifException::class, static function () use ($payload): void {
                (new FiscalSnapshotFactory())->freeze(
                    $payload,
                    'A2026/000001',
                    new \DateTimeImmutable('2026-10-10 10:00:00')
                );
            }, 422);
        } finally {
            foreach ($old as $name => $value) {
                if ($value === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
    }


    public function testPreproductionRequiresFullRecipientAddressButAllowsSimplifiedF2(): void
    {
        $values = [
            'SIF_ENV' => 'preproduction',
            'SIF_ISSUER_NIF' => 'G17881988',
            'SIF_ISSUER_NAME' => 'Associacio PrisMa',
            'SIF_ISSUER_ADDRESS' => 'Carrer Fiscal Sintetic 1',
            'SIF_ISSUER_POSTAL_CODE' => '08001',
            'SIF_ISSUER_CITY' => 'Barcelona',
            'SIF_ISSUER_COUNTRY' => 'ES',
            'SIF_AEAT_SYSTEM_NAME' => 'SIF PrisMa',
            'SIF_AEAT_SYSTEM_ID' => 'PM',
            'SIF_AEAT_SYSTEM_VERSION' => '2026.10',
            'SIF_AEAT_INSTALLATION_ID' => 'TEST',
        ];
        $old = [];
        foreach ($values as $name => $value) {
            $old[$name] = getenv($name);
            putenv($name . '=' . $value);
        }
        try {
            $payload = [
                'type' => 'F1',
                'source_channel' => 'INTRANET',
                'billing' => ['name' => 'Client sintetic', 'nif' => '12345678Z'],
                'totals' => ['total' => '100.00', 'taxable_base' => '100.00', 'iva_import' => '0.00', 'iva_regim' => 'EXEMPT'],
                'lines' => [['concept' => 'Prova', 'total' => '100.00']],
            ];
            try {
                (new FiscalSnapshotFactory())->freeze(
                    $payload, 'A2026/000001', new \DateTimeImmutable('2026-10-10')
                );
                Assert::fail('Full invoice with no recipient postal address was accepted');
            } catch (SifException $error) {
                Assert::stringContainsString('billing.address', $error->getMessage());
            }
            $payload['type'] = 'F2';
            $frozen = (new FiscalSnapshotFactory())->freeze(
                $payload, 'A2026/000002', new \DateTimeImmutable('2026-10-10')
            );
            Assert::same('F2', $frozen['invoice']['type']);
        } finally {
            foreach ($old as $name => $value) {
                $value === false ? putenv($name) : putenv($name . '=' . $value);
            }
        }
    }


}
