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
            [$valid, 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', true],
            [$valid, 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '0', false],
            [$valid, 'preproduction', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [$valid, 'production', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [$valid, 'development', 'mysql:host=127.0.0.1;dbname=factures;charset=utf8mb4', '1', false],
            [$valid, 'development', 'mysql:host=127.0.0.1;dbname=sif_pre;charset=utf8mb4', '1', false],
            [$valid, 'development', 'mysql:host=localhost;dbname=sif_dev;dbname=factures', '1', false],
            [$valid, 'development', 'mysql:host=localhost;dbname=sif_dev;DBNAME=other', '1', false],
            [array_replace($valid, ['HTTP_HOST' => 'pay-pre.prisma.cat']), 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [array_replace($valid, ['HTTP_HOST' => 'pay-dev.prisma.cat.attacker.com']), 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [array_replace($valid, ['HTTPS' => 'off']), 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [array_replace($valid, ['REQUEST_METHOD' => 'GET']), 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [array_replace($valid, ['CONTENT_TYPE' => 'text/plain']), 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', false],
            [array_replace($valid, ['CONTENT_TYPE' => 'application/json; charset=utf-8']), 'development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', '1', true],
        ];
        foreach ($cases as [$server, $environment, $db, $flag, $expected]) {
            Assert::same($expected, Uc069DevHttpGate::permits($server, $environment, $db, $flag));
        }
    }
}
