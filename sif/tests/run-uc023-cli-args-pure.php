<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualInstallmentCliArguments;

$base = ['--uuid-factura=123e4567-e89b-42d3-a456-426614174000', '40.01', '2026-10-22', '--id-insc=12', '--user=admin', '--operation-id=R-1'];
$tests = [
    'basic target and exact cents' => static function () use ($base): bool {
        [$target, $input] = ManualInstallmentCliArguments::parse($base);
        return $target === ['type' => 'uuid', 'value' => '123e4567-e89b-42d3-a456-426614174000']
            && $input['amount'] === '40.01' && $input['id_insc'] === '12'
            && $input['operation_id'] === 'R-1';
    },
    'valid explicit installment allocation' => static function () use ($base): bool {
        [, $input] = ManualInstallmentCliArguments::parse([...$base, '--allocation-type=INSTALLMENT_PAYMENT']);
        return $input['allocation_type'] === 'INSTALLMENT_PAYMENT';
    },
    'padded positive inscription preserved for builder' => static function () use ($base): bool {
        [, $input] = ManualInstallmentCliArguments::parse(array_replace($base, [3 => '--id-insc=00012']));
        return $input['id_insc'] === '00012';
    },
    'alternative selector and option aliases' => static function (): bool {
        [$target, $input] = ManualInstallmentCliArguments::parse([
            '--num-fact= F1-2026-13 ', '12.5', '2026-10-22', '--inscription-id=23', '--created-by=staff',
            '--referencia-bancaria=TR-01', '--banc=BBVA', '--obs=review',
        ]);
        return $target === ['type' => 'num_visible', 'value' => 'F1-2026-13']
            && $input['amount'] === '12.50' && $input['reference'] === 'TR-01'
            && $input['bank'] === 'BBVA' && $input['notes'] === 'review';
    },
];
$rejectCases = [
    'dual selector' => [...$base, '--num-visible=F1-1'],
    'duplicate selector alias' => [...$base, '--uuid=somethingelse'],
    'duplicate user alias' => [...$base, '--created-by=another'],
    'duplicate operation identity' => [...$base, '--receipt-id=SECOND'],
    'unknown option' => [...$base, '--force=true'],
    'incomplete option' => [...$base, '--reference'],
    'empty option' => [...$base, '--reference='],
    'missing selector' => array_slice($base, 1),
    'three positionals' => [...$base, 'EXTRA'],
    'missing date' => array_values(array_filter($base, static fn ($v) => $v !== '2026-10-22')),
    'negative cents' => array_replace($base, [1 => '-1.00']),
    'subcent' => array_replace($base, [1 => '0.001']),
    'scientific notation' => array_replace($base, [1 => '1e3']),
    'missing actor' => array_values(array_filter($base, static fn ($v) => $v !== '--user=admin')),
    'missing inscription' => array_values(array_filter($base, static fn ($v) => $v !== '--id-insc=12')),
    'invalid inscription' => array_replace($base, [3 => '--id-insc=abc']),
    'empty selector' => array_replace($base, [0 => '--uuid-factura=']),
    'integer overflow' => array_replace($base, [3 => '--id-insc=9223372036854775808']),
    'leading zero integer overflow' => array_replace($base, [3 => '--id-insc=0009223372036854775808']),
    'negative allocation semantics' => [...$base, '--allocation-type=REFUND'],
    'other invoice allocation type' => [...$base, '--allocation-type=INVOICE_PAYMENT'],
    'case-mutated installment allocation' => [...$base, '--allocation-type=installment_payment'],
];
foreach ($rejectCases as $name => $case) {
    $tests[$name] = static function () use ($case): bool {
        try {
            ManualInstallmentCliArguments::parse($case);
        } catch (SifException $e) {
            return $e->getCode() === 422;
        }
        return false;
    };
}
$pass = 0;
$fail = 0;
foreach ($tests as $name => $check) {
    try {
        if (!$check()) {
            throw new RuntimeException('Incorrect parser verdict');
        }
        echo "PASS $name\n";
        $pass++;
    } catch (Throwable $e) {
        echo "FAIL $name: {$e->getMessage()}\n";
        $fail++;
    }
}
echo "UC-023 CLI parser: {$pass} PASS / {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
