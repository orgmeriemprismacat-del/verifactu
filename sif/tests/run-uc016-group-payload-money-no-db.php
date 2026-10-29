<?php

declare(strict_types=1);

// Pure UC-016 regression: no bootstrap, configuration, PDO, network or writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__) . '/src/Service/FiscalYearResolver.php';
require_once dirname(__DIR__) . '/src/Service/LegacyGroupInvoicePayloadBuilder.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;

$builder = new LegacyGroupInvoicePayloadBuilder(
    new FiscalYearResolver(new DateTimeImmutable('2026-10-14T12:00:00+02:00'))
);
$passed = 0;
$failed = 0;
$failures = [];
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$test = static function (string $name, callable $run) use (&$passed, &$failed, &$failures): void {
    try {
        $run();
        ++$passed;
    } catch (Throwable $error) {
        ++$failed;
        $failures[] = ['test' => $name, 'error' => $error->getMessage()];
    }
};
$fixture = static function (array $amountRows): array {
    $items = [];
    foreach ($amountRows as $index => $amounts) {
        $items[] = [
            'inscription' => array_merge([
                'ID' => $index + 101, 'IDPAG' => 77, 'ANY' => 2025, 'MES' => '09',
                'NOM' => 'Participant', 'COGNOMS' => 'Sintetic ' . ($index + 1),
                'A_PAGAR' => '0.01', 'FACTURA_RELACIONADA' => 800 + $index,
            ], $amounts),
            'course' => ['NOM_CURS' => 'Curs de prova'],
        ];
    }
    return [
        'responsible' => [
            'NOM' => 'Responsable', 'COGNOMS' => 'Sintetic', 'DNI' => 'TEST-ONLY',
            'ADRECA' => 'Adreca de prova', 'Codi_Postal' => '00000',
            'Poblacio' => 'Prova', 'CORREU' => 'fixture@example.invalid',
        ],
        'items' => $items,
        'payment' => ['idpag' => 77, 'amount' => '0.01'],
    ];
};
$rejects422 = static function (array $snapshot) use ($builder): void {
    try {
        $builder->build($snapshot);
    } catch (SifException $error) {
        if ($error->getCode() !== 422) {
            throw new RuntimeException('Expected 422, got ' . $error->getCode());
        }
        return;
    }
    throw new RuntimeException('Invalid source money was accepted/normalized before fiscal validation');
};

$rejects409 = static function (array $snapshot) use ($builder): void {
    try {
        $builder->build($snapshot);
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw new RuntimeException('Expected conflict/409, got ' . $error->getCode());
        }
        return;
    }
    throw new RuntimeException('Contradictory group fiscal snapshot was accepted');
};

$invalid = [
    'third-decimal' => '10.005', 'zero-third-decimal' => '10.000',
    'scientific' => '1e2', 'comma' => '10,00', 'float' => 10.0,
    'infinite' => INF, 'not-a-number' => NAN, 'boolean' => true,
    'array' => [], 'over-limit' => '10000000000.00',
    'stringable' => new class implements Stringable {
        public function __toString(): string { return '10.00'; }
    },
];
foreach (['A_PAGAR', 'IMPORT_BASE', 'DESC_IMPORT'] as $field) {
    foreach ($invalid as $name => $value) {
        $test("reject {$field}/{$name}", static function () use ($field, $value, $fixture, $rejects422): void {
            $amounts = ['A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00', 'DESC_IMPORT' => '2.00'];
            $amounts[$field] = $value;
            $rejects422($fixture([$amounts]));
        });
    }
}
foreach (['TOTAL', 'total', 'a_pagar', 'BASE', 'PREU_BASE', 'discount_amount', 'DESCOMPTE'] as $alias) {
    $test('reject alias/' . $alias, static function () use ($alias, $fixture, $rejects422): void {
        $row = ['A_PAGAR' => '10.00'];
        if (in_array($alias, ['discount_amount', 'DESCOMPTE'], true)) {
            $row['IMPORT_BASE'] = '12.00';
        }
        if ($alias === 'a_pagar') {
            unset($row['A_PAGAR']);
        }
        $row[$alias] = '10.005';
        $snapshot = $fixture([$row]);
        if ($alias === 'a_pagar') {
            unset($snapshot['items'][0]['inscription']['A_PAGAR']);
        }
        $rejects422($snapshot);
    });
}
foreach (['0.01', '0.29', '0.58', '19.99', '9999999999.99', '120', '120.0', 120] as $value) {
    $test('exact scalar/' . get_debug_type($value) . '/' . $value, static function () use ($value, $fixture, $builder, $check): void {
        $result = $builder->build($fixture([['A_PAGAR' => $value]]));
        $expected = DecimalAmount::normalize($value);
        $check($result['totals']['total'] === $expected, 'Exact header mismatch');
        $check($result['lines'][0]['total'] === $expected, 'Exact line mismatch');
    });
}
$test('derived discount preserves one cent and provenance', static function () use ($fixture, $builder, $check): void {
    $result = $builder->build($fixture([[
        'A_PAGAR' => '0.29', 'IMPORT_BASE' => '0.30',
        'DESC_ORIGEN' => 'GRUP', 'DESC_TEXT' => 'Origen conservat',
    ]]));
    $check($result['totals']['discount'] === '0.01', 'Header discount mismatch');
    $check($result['lines'][0]['discount_amount'] === '0.01', 'Derived discount mismatch');
    $check($result['lines'][0]['discount_text'] === 'Origen conservat', 'Discount provenance changed');
});
$test('negative derived discount remains rejected', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '0.30', 'IMPORT_BASE' => '0.29']]));
});
$test('explicit gross discount and net cents must reconcile', static function () use ($fixture, $builder, $check): void {
    $result = $builder->build($fixture([[
        'A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00', 'DESC_IMPORT' => '2.00',
    ]]));
    $check($result['lines'][0]['import_base'] === '12.00', 'Explicit gross lost');
    $check($result['lines'][0]['discount_amount'] === '2.00', 'Explicit discount lost');
    $check($result['lines'][0]['total'] === '10.00', 'Exact net lost');
});
$test('contradictory explicit discount rejected rather than silently invoiced', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([[
        'A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00', 'DESC_IMPORT' => '1.00',
    ]]));
});
$test('explicit discount without frozen gross cannot be ignored', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '10.00', 'DESC_IMPORT' => '2.00']]));
});
$test('explicit zero discount without gross keeps net as gross', static function () use ($fixture, $builder, $check): void {
    $result = $builder->build($fixture([['A_PAGAR' => '10.00', 'DESC_IMPORT' => '0.00']]));
    $check($result['lines'][0]['import_base'] === '10.00', 'Net-only source gross changed');
    $check($result['lines'][0]['discount_amount'] === '0.00', 'Zero discount changed');
});
$test('invalid discount without base still fails strict money parsing', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '10.00', 'DESC_IMPORT' => '1.005']]));
});
$test('negative declared gross is not a valid group invoice', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '10.00', 'IMPORT_BASE' => '-1.00', 'DESC_IMPORT' => '0.00']]));
});
$test('negative net cannot be balanced by a negative fiscal gross', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '-1.00', 'IMPORT_BASE' => '-1.00', 'DESC_IMPORT' => '0.00']]));
});
// Once an identity has entered a fiscal snapshot, it must never be changed
// by a PHP numeric cast (floats, exponent strings, leading zeroes, overflow).
foreach (['077', ' 77 ', '77.0', '7.7e1', '-77', '9223372036854775808'] as $badIdpag) {
    $test('reject nonliteral IDPAG/' . $badIdpag, static function () use ($fixture, $rejects422, $badIdpag): void {
        $snapshot = $fixture([['A_PAGAR' => '10.00']]);
        $snapshot['payment']['idpag'] = $badIdpag;
        $rejects422($snapshot);
    });
}
foreach ([true, 77.0, [], null] as $badIdpag) {
    $test('reject typed IDPAG/' . get_debug_type($badIdpag), static function () use ($fixture, $rejects422, $badIdpag): void {
        $snapshot = $fixture([['A_PAGAR' => '10.00']]);
        $snapshot['payment']['idpag'] = $badIdpag;
        $rejects422($snapshot);
    });
}
foreach (['0101', '101.0', '1.01e2', '-101', '9223372036854775808', true, 101.0] as $badInscription) {
    $test('reject nonliteral inscription ID/' . get_debug_type($badInscription) . '/' . json_encode($badInscription), static function () use ($fixture, $rejects422, $badInscription): void {
        $snapshot = $fixture([['A_PAGAR' => '10.00']]);
        $snapshot['items'][0]['inscription']['ID'] = $badInscription;
        $rejects422($snapshot);
    });
}
foreach (['02025', '2025.0', '2.025e3', '-2025', '9223372036854775808', true, 2025.0] as $badYear) {
    $test('reject nonliteral year/' . get_debug_type($badYear) . '/' . json_encode($badYear), static function () use ($fixture, $rejects422, $badYear): void {
        $snapshot = $fixture([['A_PAGAR' => '10.00']]);
        $snapshot['items'][0]['inscription']['ANY'] = $badYear;
        $rejects422($snapshot);
    });
}
$test('canonical string year IDPAG and inscription stay unchanged', static function () use ($fixture, $builder, $check): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['payment']['idpag'] = '77';
    $snapshot['items'][0]['inscription']['ID'] = '101';
    $snapshot['items'][0]['inscription']['ANY'] = '2025';
    $payload = $builder->build($snapshot);
    $check($payload['relations'][1]['source_id'] === 101, 'Canonical numeric inscription id lost');
    $check($payload['idempotency_key'] === 'LEGACY|GRUP|IDPAG:77', 'Canonical payment id lost');
});
$test('two participants may not share one source inscription ID', static function () use ($fixture, $rejects409): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00'], ['A_PAGAR' => '20.00']]);
    $snapshot['items'][1]['inscription']['ID'] = 101;
    $rejects409($snapshot);
});
$test('different group IDPAG in one member never enters invoice links', static function () use ($fixture, $rejects409): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00'], ['A_PAGAR' => '20.00']]);
    $snapshot['items'][1]['inscription']['IDPAG'] = 78;
    $rejects409($snapshot);
});
$test('explicit invalid member IDPAG is rejected without casts', static function () use ($fixture, $rejects422): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['items'][0]['inscription']['IDPAG'] = '077';
    $rejects422($snapshot);
});
$test('payment IDPAG absent may still inherit the canonical member source', static function () use ($fixture, $builder, $check): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    unset($snapshot['payment']['idpag']);
    $payload = $builder->build($snapshot);
    $check($payload['idempotency_key'] === 'LEGACY|GRUP|IDPAG:77', 'Missing legacy IDPAG fallback failed');
});
$test('explicit null payment IDPAG may not inherit participant identity', static function () use ($fixture, $rejects422): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['payment']['idpag'] = null;
    $rejects422($snapshot);
});
foreach (['0800', '800.0', '8e2', '-800', '9223372036854775808', true, 800.0] as $invalidInvoice) {
    $test('reject malformed FACTURA_RELACIONADA/' . get_debug_type($invalidInvoice), static function () use ($fixture, $rejects422, $invalidInvoice): void {
        $snapshot = $fixture([['A_PAGAR' => '10.00']]);
        $snapshot['items'][0]['inscription']['FACTURA_RELACIONADA'] = $invalidInvoice;
        $rejects422($snapshot);
    });
}
$test('literal prior invoice relation remains intact', static function () use ($fixture, $builder, $check): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['items'][0]['inscription']['FACTURA_RELACIONADA'] = '800';
    $result = $builder->build($snapshot);
    $check($result['relations'][1]['factura_relacionada'] === 800, 'prior invoice identity changed');
});
$test('net TOTAL and A_PAGAR aliases cannot disagree', static function () use ($fixture, $rejects409): void {
    $rejects409($fixture([['A_PAGAR' => '10.00', 'TOTAL' => '11.00']]));
});
$test('invalid shadow net alias must not be ignored', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '10.00', 'total' => '1.005']]));
});
$test('contradictory frozen gross aliases are rejected', static function () use ($fixture, $rejects409): void {
    $rejects409($fixture([[
        'A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00',
        'base' => '13.00', 'DESC_IMPORT' => '2.00',
    ]]));
});
$test('contradictory frozen discount aliases are rejected', static function () use ($fixture, $rejects409): void {
    $rejects409($fixture([[
        'A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00',
        'DESC_IMPORT' => '2.00', 'discount_amount' => '1.00',
    ]]));
});
$test('all matching money aliases retain original gross discount net', static function () use ($fixture, $builder, $check): void {
    $result = $builder->build($fixture([[
        'A_PAGAR' => '10.00', 'TOTAL' => '10', 'total' => '10.0',
        'IMPORT_BASE' => '12.00', 'base' => '12',
        'DESC_IMPORT' => '2.00', 'DESCOMPTE' => '2',
    ]]));
    $check($result['totals']['total'] === '10.00', 'Net was not conserved');
    $check($result['totals']['import_base'] === '12.00', 'Gross was not conserved');
    $check($result['totals']['discount'] === '2.00', 'Discount was not conserved');
});
$test('missing primary net alias cannot consume a secondary value', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '10.00', 'TOTAL' => null]]));
});
$test('missing primary discount alias cannot hide second declared discount', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([[
        'A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00',
        'DESC_IMPORT' => null, 'discount_amount' => '2.00',
    ]]));
});
$test('malformed unused gross alias cannot bypass decimal guard', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([[
        'A_PAGAR' => '10.00', 'IMPORT_BASE' => '12.00',
        'PREU_BASE' => '12.001', 'DESC_IMPORT' => '2.00',
    ]]));
});
$test('contradictory IDPAG aliases in payment fail closed', static function () use ($fixture, $rejects409): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['payment']['IDPAG'] = 78;
    $rejects409($snapshot);
});
$test('contradictory IDPAG aliases in member fail closed', static function () use ($fixture, $rejects409): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['items'][0]['inscription']['idpag'] = 78;
    $rejects409($snapshot);
});
$test('invalid unused IDPAG alias in member cannot be ignored', static function () use ($fixture, $rejects422): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['items'][0]['inscription']['idpag'] = '077';
    $rejects422($snapshot);
});
$test('matching integer and decimal-string IDPAG aliases remain valid', static function () use ($fixture, $builder, $check): void {
    $snapshot = $fixture([['A_PAGAR' => '10.00']]);
    $snapshot['payment']['IDPAG'] = '77';
    $snapshot['items'][0]['inscription']['idpag'] = '77';
    $result = $builder->build($snapshot);
    $check($result['relations'][0]['source_id'] === 77, 'Group source identity mutated');
    $check($result['relations'][1]['source_id'] === 101, 'Participant relation mutated');
});
$test('exact header at parser limit', static function () use ($fixture, $builder, $check): void {
    $result = $builder->build($fixture([['A_PAGAR' => '9999999999.98'], ['A_PAGAR' => '0.01']]));
    $check($result['totals']['total'] === '9999999999.99', 'Cent lost at limit');
});
$test('aggregate exceeding parser limit fails 422', static function () use ($fixture, $rejects422): void {
    $rejects422($fixture([['A_PAGAR' => '9999999999.99'], ['A_PAGAR' => '0.01']]));
});
$test('billing year relations input and replay unchanged', static function () use ($fixture, $builder, $check): void {
    $snapshot = $fixture([['A_PAGAR' => '20.00'], ['A_PAGAR' => '30.00']]);
    $snapshot['confirmed_billing'] = [
        'name' => 'Receptor confirmat', 'nif' => 'TEST-FISCAL', 'address' => 'Prova',
        'cp' => '00000', 'city' => 'Prova', 'country' => 'ES', 'email' => 'fiscal@example.invalid',
    ];
    $before = $snapshot;
    $result = $builder->build($snapshot);
    $check($snapshot === $before, 'Source snapshot mutated');
    $check($builder->build($snapshot) === $result, 'Payload replay changed');
    $check($result['billing'] === $snapshot['confirmed_billing'], 'Confirmed recipient changed');
    $check($result['year'] === 2026 && $result['lines'][0]['detail'] === 'Convocatoria 09 2025', 'Fiscal/academic year mixed');
    $check($result['idempotency_key'] === 'LEGACY|GRUP|IDPAG:77', 'Legacy idempotency contract changed');
    $check($result['relations'] === [
        ['source_type' => 'GRUP', 'source_id' => 77, 'idpag' => 77, 'visible_alumne' => 0],
        ['source_type' => 'INSCRIPCIO', 'source_id' => 101, 'idpag' => 77, 'visible_alumne' => 0, 'factura_relacionada' => 800],
        ['source_type' => 'INSCRIPCIO', 'source_id' => 102, 'idpag' => 77, 'visible_alumne' => 0, 'factura_relacionada' => 801],
    ], 'Source relations changed');
    $check($result['totals']['iva_regim'] === 'EXEMPT' && $result['totals']['exemption_reason'] === 'E1', 'Existing tax metadata changed');
});
// Deterministic valid amounts, independent integer oracle; no random seed/global state.
for ($case = 1; $case <= 128; ++$case) {
    $test('integer oracle/' . $case, static function () use ($case, $fixture, $builder, $check): void {
        $rows = [];
        $gross = 0;
        $discount = 0;
        for ($line = 1; $line <= 7; ++$line) {
            $g = 1 + (($case * 7919 + $line * 104729) % 100000);
            $d = ($case + $line * 7) % ($g + 1);
            $rows[] = ['A_PAGAR' => DecimalAmount::format($g - $d), 'IMPORT_BASE' => DecimalAmount::format($g)];
            $gross += $g;
            $discount += $d;
        }
        $result = $builder->build($fixture($rows));
        $check($result['totals']['import_base'] === DecimalAmount::format($gross), 'Gross mismatch');
        $check($result['totals']['discount'] === DecimalAmount::format($discount), 'Discount mismatch');
        $check($result['totals']['total'] === DecimalAmount::format($gross - $discount), 'Net mismatch');
        $check(count($result['lines']) === 7 && count($result['relations']) === 8, 'Participant count changed');
    });
}

echo json_encode([
    'scope' => 'UC016_GROUP_PAYLOAD_PURE_ONLY', 'php' => PHP_VERSION,
    'passed' => $passed, 'failed' => $failed, 'failures' => $failures,
    'database' => 'NOT_RUN', 'http_redsys_smtp_aeat' => 'NOT_RUN',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);
