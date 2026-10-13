<?php

declare(strict_types=1);

/**
 * Pure/fixture regression for UC-004 -> UC-014 prior-invoice collections.
 * Run: php sif/tests/run-uc014-prior-invoice-no-db.php
 * Does not connect to MySQL or issue invoices/real charges.
 */

require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Repository/InvoiceBeforePaymentCoverageRepository.php';
require_once __DIR__ . '/../src/Service/CourseBeforePaymentCollectionGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBeforePaymentCollectionGuard;

final class Uc014PriorInvoiceFakeStatement extends PDOStatement
{
    public function __construct(private array $rows)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class Uc014PriorInvoiceFakePdo extends PDO
{
    public function __construct(private array $tables)
    {
    }

    public function inTransaction(): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $table = match (true) {
            str_contains($query, 'FROM invoice_before_payment_coverage') => 'claims',
            str_contains($query, 'FROM factura f WHERE') => 'invoice',
            str_contains($query, 'FROM fact_rels') => 'relations',
            str_contains($query, 'FROM factura_linia') => 'lines',
            str_contains($query, 'FROM payment_allocation pa') => 'allocations',
            default => throw new RuntimeException('Unexpected SQL in prior-invoice fixture'),
        };

        return new Uc014PriorInvoiceFakeStatement($this->tables[$table] ?? []);
    }
}

$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$billing = [
    'name' => 'Persona Exemplar', 'nif' => '12345678Z',
    'address' => 'Carrer de Prova 12', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'example@example.test',
];
$fixture = [
    'claims' => [[
        'SOURCE_ID' => 12,
        'UUID_FACTURA' => $uuid,
        'IDEMPOTENCY_KEY' => 'INTRANET|FACTURA_ABANS_COBRAR|TEST',
    ]],
    'invoice' => [[
        'UUID_FACTURA' => $uuid, 'TOTAL' => '100.00',
        'TIPUS_SERIE' => 'A', 'TIPUS_FACTURA' => 'F1',
        'ESTAT_FACTURA' => 'ISSUED', 'EMESA_ABANS_COBRAMENT' => 1,
        'HAS_RECTIFICATION' => 0, 'ISSUE_ORDER' => 19,
        'BILLING_NOM_RAO' => $billing['name'],
        'BILLING_NIF_CIF' => $billing['nif'],
        'BILLING_ADRECA' => $billing['address'],
        'BILLING_CP' => $billing['cp'],
        'BILLING_POBLACIO' => $billing['city'],
        'BILLING_PROVINCIA' => $billing['province'],
        'BILLING_PAIS' => $billing['country'],
        'BILLING_EMAIL' => $billing['email'],
    ]],
    'relations' => [[
        'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 12, 'RELATION_TYPE' => 'ORIGIN',
    ]],
    'lines' => [[
        'TOTAL' => '100.00', 'DESC_IMPORT' => '0.00',
        'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 12,
    ]],
    'allocations' => [],
];

$guard = new CourseBeforePaymentCollectionGuard();
$count = 0;
$success = static function (string $name, callable $check) use (&$count): void {
    $check();
    echo "PASS {$name}\n";
    ++$count;
};
$conflict = static function (string $name, callable $check) use ($success): void {
    $success($name, static function () use ($check): void {
        try {
            $check();
        } catch (SifException $error) {
            if ($error->getCode() === 409) {
                return;
            }
            throw new RuntimeException('Expected 409, got ' . $error->getCode(), 0, $error);
        }
        throw new RuntimeException('Expected fail-closed 409');
    });
};

$success('issued full course invoice: collect without second F1', static function () use ($guard, $fixture, $billing, $uuid): void {
    $value = $guard->resolve(new Uc014PriorInvoiceFakePdo($fixture), 12, 10000, 0, 10000, $billing);
    if ($value !== $uuid) {
        throw new RuntimeException('Prior invoice UUID was not preserved');
    }
});
$success('partial payment on the same invoice', static function () use ($guard, $fixture, $billing, $uuid): void {
    $data = $fixture;
    $data['allocations'] = [[
        'IMPORT_ASSIGNAT' => '30.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
    ]];
    if ($guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 3000, 7000, $billing) !== $uuid) {
        throw new RuntimeException('Installment route was not preserved');
    }
});
$success('ordinary receipt without prior claim stays eligible', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['claims'] = [];
    if ($guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing) !== null) {
        throw new RuntimeException('Absent claim must not become a prior invoice');
    }
});
$conflict('recipient changed after invoice issuance', static function () use ($guard, $fixture, $billing): void {
    $billing['nif'] = '98765432A';
    $guard->resolve(new Uc014PriorInvoiceFakePdo($fixture), 12, 10000, 0, 10000, $billing);
});
$conflict('shared fiscal origin cannot route as one CURS', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['relations'][] = [
        'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 13, 'RELATION_TYPE' => 'ORIGIN',
    ];
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing);
});
$conflict('rectified invoice requires reconciliation', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['invoice'][0]['HAS_RECTIFICATION'] = 1;
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing);
});
$conflict('historical invoice with no SIF fiscal order is rejected', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['invoice'][0]['ISSUE_ORDER'] = null;
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing);
});
$conflict('invoice amount differs from contract', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['invoice'][0]['TOTAL'] = '120.00';
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing);
});
$conflict('prior allocations differ from reconciled SIF balance', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['allocations'] = [[
        'IMPORT_ASSIGNAT' => '20.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
    ]];
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 7000, $billing);
});
$conflict('unknown/unconfirmed movement blocks collection', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['allocations'] = [[
        'IMPORT_ASSIGNAT' => '10.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'PENDING',
    ]];
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing);
});
$conflict('duplicate claims cannot choose a convenient invoice', static function () use ($guard, $fixture, $billing): void {
    $data = $fixture;
    $data['claims'][] = $data['claims'][0];
    $guard->resolve(new Uc014PriorInvoiceFakePdo($data), 12, 10000, 0, 10000, $billing);
});
$success('callback uses exactly the frozen invoice and no new F1', static function () use ($guard, $uuid): void {
    $guard->assertFrozenRoute($uuid, $uuid, [
        'new_invoice_amount' => null,
        'invoice_allocations' => [['uuid_factura' => $uuid, 'amount' => '100.00']],
    ], 10000);
});
$conflict('callback cannot reissue a claimed invoice', static function () use ($guard, $uuid): void {
    $guard->assertFrozenRoute($uuid, $uuid, [
        'new_invoice_amount' => '100.00',
        'invoice_allocations' => [],
    ], 10000);
});
$conflict('callback route cannot substitute a different F1', static function () use ($guard, $uuid): void {
    $guard->assertFrozenRoute($uuid, $uuid, [
        'new_invoice_amount' => null,
        'invoice_allocations' => [[
            'uuid_factura' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', 'amount' => '100.00',
        ]],
    ], 10000);
});
$conflict('callback cannot adopt claim after original checkout', static function () use ($guard, $uuid): void {
    $guard->assertFrozenRoute($uuid, null, [
        'new_invoice_amount' => null,
        'invoice_allocations' => [['uuid_factura' => $uuid, 'amount' => '100.00']],
    ], 10000);
});
$conflict('claim removed after checkout also blocks callback', static function () use ($guard, $uuid): void {
    $guard->assertFrozenRoute(null, $uuid, [
        'new_invoice_amount' => null,
        'invoice_allocations' => [['uuid_factura' => $uuid, 'amount' => '100.00']],
    ], 10000);
});

echo "PASS {$count} UC-014 prior-invoice fixture checks (no database)\n";
