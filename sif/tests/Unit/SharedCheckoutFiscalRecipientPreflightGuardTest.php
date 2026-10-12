<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedCheckoutFiscalRecipientPreflightGuard;
use Prisma\Sif\Tests\Support\Assert;

final class SharedCheckoutFiscalRecipientPreflightGuardTest
{
    private function guard(): SharedCheckoutFiscalRecipientPreflightGuard
    {
        return new SharedCheckoutFiscalRecipientPreflightGuard();
    }

    public function testSameFiscalRecipientAllowsDifferentCheckoutPayer(): void
    {
        // The guard is not passed declared_payer: it is per-receipt
        // evidence and MUST NOT rewrite immutable commercial PAYER.
        $this->guard()->assertCompatible(
            ['NOM_RAO' => 'Escola Montseny', 'NIF_CIF' => 'B12345678'],
            ['name' => 'Escola Montseny', 'nif' => 'B12345678'],
            'NIF:B12345678'
        );
    }

    public function testNormalizedDocumentFormatDoesNotChangeRecipient(): void
    {
        $this->guard()->assertCompatible(
            ['NOM_RAO' => 'Compradora Original', 'NIF_CIF' => '12345678Z'],
            ['name' => 'Compradora Original', 'nif' => '12345678-Z'],
            'NIF:12345678Z'
        );
    }

    public function testCheckoutCannotChangeRecipientToDifferentPersonBeforeRedsys(): void
    {
        Assert::throws(SifException::class, fn () => $this->guard()->assertCompatible(
            ['NOM_RAO' => 'Compradora Original', 'NIF_CIF' => '12345678Z'],
            ['name' => 'Persona Diferent', 'nif' => '87654321X'],
            'NIF:12345678Z'
        ), 409);
    }

    public function testExistingIssuedInvoiceCannotBeRelabeled(): void
    {
        Assert::throws(SifException::class, fn () => $this->guard()->assertCompatible(
            ['NOM_RAO' => 'Compradora Original', 'NIF_CIF' => '12345678Z'],
            ['name' => 'Compradora Original', 'nif' => '12345678Z'],
            'NIF:B12345678'
        ), 409);
    }

    public function testFiscalPartyRequiresExactFrozenName(): void
    {
        Assert::throws(SifException::class, fn () => $this->guard()->assertCompatible(
            ['NOM_RAO' => 'Escola Montseny', 'NIF_CIF' => 'B12345678'],
            ['name' => 'Escola Nova', 'nif' => 'B12345678'],
            'NIF:B12345678'
        ), 409);
    }

    public function testIncompleteFiscalIdentityFailsClosed(): void
    {
        Assert::throws(SifException::class, fn () => $this->guard()->assertCompatible(
            ['NOM_RAO' => '', 'NIF_CIF' => 'B12345678'],
            ['name' => 'Escola Montseny', 'nif' => 'B12345678'],
            'NIF:B12345678'
        ), 409);
    }
}
