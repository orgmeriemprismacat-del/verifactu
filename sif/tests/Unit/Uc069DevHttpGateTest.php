<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\Uc069DevHttpGate;
use Prisma\Sif\Tests\Support\Assert;

final class Uc069DevHttpGateTest
{
    public function testDevOnlyGateCannotBeOpenedInPreOrProd(): void
    {
        $valid = [
            'HTTP_HOST' => 'pay-dev.prisma.cat',
            'HTTPS' => 'on',
            'REQUEST_METHOD' => 'POST',
            'CONTENT_TYPE' => 'application/json',
        ];
        $cases = [
            [$valid, 'development', 'sif_dev', '1', true],
            [$valid, 'development', 'sif_dev', '0', false],
            [$valid, 'preproduction', 'sif_dev', '1', false],
            [$valid, 'production', 'sif_dev', '1', false],
            [$valid, 'development', 'factures', '1', false],
            [$valid, 'development', 'sif_pre', '1', false],
            [array_replace($valid, ['HTTP_HOST' => 'pay-pre.prisma.cat']), 'development', 'sif_dev', '1', false],
            [array_replace($valid, ['HTTP_HOST' => 'pay-dev.prisma.cat.attacker.com']), 'development', 'sif_dev', '1', false],
            [array_replace($valid, ['HTTPS' => 'off']), 'development', 'sif_dev', '1', false],
            [array_replace($valid, ['REQUEST_METHOD' => 'GET']), 'development', 'sif_dev', '1', false],
            [array_replace($valid, ['CONTENT_TYPE' => 'text/plain']), 'development', 'sif_dev', '1', false],
            [array_replace($valid, ['CONTENT_TYPE' => 'application/json; charset=utf-8']), 'development', 'sif_dev', '1', true],
        ];
        foreach ($cases as [$server, $environment, $db, $flag, $expected]) {
            Assert::same($expected, Uc069DevHttpGate::permits($server, $environment, $db, $flag));
        }
    }
}
