<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class LegacyPrismaStudentPaymentStateBoundaryTest
{
    public function testDeniedDocumentalDiscountBecomingPrismaStudentIsMarkedPayable(): void
    {
        $source = $this->read('codi-drive/intranet-actual/Intranet.php');
        $boundary = strpos($source, 'UC-020/P05: després de denegar el dret documental');
        Assert::same(true, $boundary !== false);

        $marker = strpos($source, '$tipus = 1;', $boundary === false ? 0 : $boundary);
        Assert::same(true, $marker !== false);

        $flow = substr($source, $marker, 1000);
        Assert::stringContainsString('$validDesc = 1;', $flow);
        Assert::stringContainsString('$preuDescompte = $preuDescAlumne;', $flow);
    }

    public function testWebTransferInstructionsRequirePayableDiscountState(): void
    {
        $source = $this->read('codi-drive/web-actual/PagamentCursAutomatic.php');

        $marker = strpos($source, '$vistaPag .= $this->__mostrarPagamentTargeta(1);');
        Assert::same(true, $marker !== false);
        $flow = substr($source, $marker, 500);

        Assert::stringContainsString(
            'if ( $this->validDesc == 1 && !($this->tipusDesc == 1 && $this->obtenirFraccionat()) )',
            $flow
        );
        Assert::stringContainsString(
            '$vistaPag .= $this->__mostrarPagamentTransferencia(1);',
            $flow
        );
    }

    public function testCandidatePayBridgeTransferInstructionsUseSamePayableGate(): void
    {
        $source = $this->read('codi-drive/pay-prisma-cat-canvis-verifactu/PagamentCursAutomatic.php');

        $marker = strpos($source, '$mostrar .= $this->__mostrarPagamentTargeta(1);');
        Assert::same(true, $marker !== false);

        $gate = strpos(
            $source,
            'if ( $this->validDesc == 1 && !($this->tipusDesc == 1 && $this->obtenirFraccionat()) )',
            $marker === false ? 0 : $marker
        );
        Assert::same(true, $gate !== false);

        $flow = substr($source, $gate === false ? 0 : $gate, 250);
        Assert::stringContainsString(
            'if ( $this->validDesc == 1 && !($this->tipusDesc == 1 && $this->obtenirFraccionat()) )',
            $flow
        );
        Assert::stringContainsString(
            '$mostrar .= $this->__mostrarPagamentTransferencia(1);',
            $flow
        );
    }

    public function testFractionalPrismaStudentHidesLegacyPaymentMethods(): void
    {
        foreach ([
            'codi-drive/web-actual/PagamentCursAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/PagamentCursAutomatic.php',
        ] as $relative) {
            $source = $this->read($relative);

            Assert::stringContainsString(
                '!($this->tipusDesc == 1 && $this->obtenirFraccionat())',
                $source
            );
        }
    }

    public function testSifPrismaStudentCardIntentAlsoRequiresPayableState(): void
    {
        $source = $this->read('sif/src/Service/RedsysCoursePaymentIntentService.php');

        Assert::stringContainsString(
            "if ((int) (\$inscription['VALID_DESC'] ?? 0) !== 1)",
            $source
        );
        Assert::stringContainsString(
            'Alumne PrisMa discount is not in a payable state.',
            $source
        );
    }

    private function read(string $relative): string
    {
        $root = dirname(__DIR__, 3);
        $content = file_get_contents($root . '/' . $relative);
        if ($content === false) {
            Assert::fail('Could not read ' . $relative);
        }

        return $content;
    }
}
