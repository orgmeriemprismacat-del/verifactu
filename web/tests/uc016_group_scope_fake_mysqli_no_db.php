<?php

declare(strict_types=1);

/**
 * UC-016: exercise the real PAY group-scope reader with a fake mysqli cursor.
 * Run with php -n: no MySQL driver, no credentials, no network or writes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Run this test with php -n, not a real mysqli driver.\n");
    exit(2);
}

class mysqli
{
    public array $queries = [];
    public array $statements = [];
    public bool $breakExecute = false;
    public bool $breakResponsibleFetch = false;
    public bool $breakFetch = false;
    public bool $breakEnd = false;
    public bool $breakTypeFetch = false;
    public bool $breakTypeStore = false;
    public bool $breakTypePrepare = false;
    public bool $breakTypeBind = false;
    public bool $breakTypeExecuteReturnFalse = false;
    public bool $breakTypeEarlyEnd = false;
    public function __construct(public array $members, public array $responsibles, public array $paymentTypes = [['G']]) {}
    public function prepare(string $sql): FakeGroupStmt|false
    {
        $this->queries[] = $sql;
        if ($this->breakTypePrepare && str_contains($sql, 'GROUP BY TIPUS_INSC')) return false;
        $stmt = new FakeGroupStmt($this, str_contains($sql, 'FROM respGrups'), str_contains($sql, 'GROUP BY TIPUS_INSC'));
        $this->statements[] = $stmt;
        return $stmt;
    }
}
final class FakeGroupStmt
{
    public int $num_rows = 0;
    public bool $closed = false;
    private array $refs = [];
    private int $offset = 0;
    private array $rows;
    public function __construct(private mysqli $db, private bool $responsible, private bool $paymentType)
    {
        $this->rows = $paymentType ? array_slice($db->paymentTypes, 0, 2)
            : ($responsible ? $db->responsibles : $db->members);
    }
    public function bind_param(string $types, &...$values): bool
    {
        if ($this->paymentType && $this->db->breakTypeBind) return false;
        if ($types !== 'i' || count($values) !== 1 || $values[0] !== 950) {
            throw new RuntimeException('GROUP_IDPAG_BIND_NOT_INTEGER');
        }
        return true;
    }
    public function execute(): bool
    {
        if ($this->paymentType && $this->db->breakTypeExecuteReturnFalse) return false;
        if ($this->db->breakExecute) throw new RuntimeException('SYNTHETIC_QUERY_FAILURE');
        return true;
    }
    public function bind_result(&...$vars): bool
    {
        foreach ($vars as $key => &$var) $this->refs[$key] =& $var;
        return true;
    }
    public function store_result(): bool
    {
        if ($this->paymentType && $this->db->breakTypeStore) return false;
        $this->num_rows = count($this->rows);
        return true;
    }
    public function fetch(): ?bool
    {
        if ($this->responsible && $this->db->breakResponsibleFetch) return false;
        if ($this->paymentType && $this->db->breakTypeFetch) return false;
        if ($this->paymentType && $this->db->breakTypeEarlyEnd) return null;
        if (!$this->responsible && $this->db->breakFetch && $this->offset >= 1) return false;
        if (!$this->responsible && $this->db->breakEnd && $this->offset >= 1) return null;
        if (!isset($this->rows[$this->offset])) return null;
        $row = $this->rows[$this->offset++];
        foreach ($this->refs as $key => &$target) $target = $row[$key] ?? null;
        return true;
    }
    public function close(): bool { $this->closed = true; return true; }
}

require_once dirname(__DIR__) . '/app/inc/GroupBillingScopeReader.php';
$pass = 0; $fail = 0;
$test = static function (string $name, callable $fn) use (&$pass, &$fail): void {
    try { $fn(); ++$pass; }
    catch (Throwable $e) { ++$fail; fwrite(STDERR, 'FAIL ' . $name . ': ' . $e->getMessage() . PHP_EOL); }
};
$check = static function (bool $result, string $reason): void {
    if (!$result) throw new RuntimeException($reason);
};
$expectReject = static function (mysqli $db, string $amount, string $code) use ($check): void {
    try { GroupBillingScopeReader::read($db, 950, $amount); }
    catch (RuntimeException $e) {
        $check($e->getMessage() === $code, 'unexpected rejection: ' . $e->getMessage());
        $check($db->statements !== [], 'no cursor opened');
        foreach ($db->statements as $stmt) $check($stmt->closed, 'leaked cursor on rejection');
        return;
    }
    throw new RuntimeException('invalid group was offered checkout');
};
$members = [[701, 'G', '100.00', '80.00'], [702, 'G', '100.00', '0.00']];
$responsible = [['Responsable', 'Grup', '12345678Z', 'test@example.invalid', 'C/ de prova', '08001', 'Barcelona']];
$test('valid 2-member 200 EUR group, 80 already paid, 50 requested', static function () use ($members, $responsible, $check): void {
    $db = new mysqli($members, $responsible);
    $x = GroupBillingScopeReader::read($db, 950, '50.00');
    $check($x['pending'] === '120.00', 'incorrect pending cents');
    $check($x['group_scope']['inscription_ids'] === [701, 702], 'incorrect member scope');
    $check($x['billing']['email'] === 'test@example.invalid', 'wrong responsible');
    $check(count($db->queries) === 2 && count($db->statements) === 2, 'wrong query count');
    foreach ($db->statements as $stmt) $check($stmt->closed, 'cursor not closed on success');
});
$test('overpaid participant blocked before recipient query, despite group pending', static function () use ($responsible, $expectReject, $check): void {
    $db = new mysqli([[701,'G','10.00','20.00'],[702,'G','30.00','0.00']], $responsible);
    $expectReject($db, '20.00', 'GROUP_PAYMENT_PARTICIPANT_BALANCE_INVALID');
    $check(count($db->queries) === 1, 'responsible should not be queried');
});
foreach ([
    'duplicate member ID' => [[[701,'G','10.00','0.00'],[701,'G','30.00','0.00']], 'GROUP_PAYMENT_SCOPE_NOT_AVAILABLE'],
    'mixed PACK inside group' => [[[701,'G','10.00','0.00'],[702,'P','30.00','0.00']], 'GROUP_PAYMENT_SCOPE_NOT_AVAILABLE'],
    'no members' => [[], 'GROUP_PAYMENT_SCOPE_NOT_AVAILABLE'],
    'all fully paid' => [[[701,'G','10.00','10.00']], 'GROUP_PAYMENT_SCOPE_NOT_AVAILABLE'],
    'negative legacy paid' => [[[701,'G','10.00','-0.01']], 'GROUP_PAYMENT_MONEY_INVALID'],
    'third decimal' => [[[701,'G','10.00','1.001']], 'GROUP_PAYMENT_MONEY_INVALID'],
] as $name => [$rows, $reason]) {
    $test($name, static function () use ($rows, $responsible, $expectReject, $reason): void {
        $expectReject(new mysqli($rows, $responsible), '1.00', $reason);
    });
}
$test('request greater than net pending rejected before responsible lookup', static function () use ($members, $responsible, $expectReject, $check): void {
    $db = new mysqli($members, $responsible);
    $expectReject($db, '120.01', 'GROUP_PAYMENT_AMOUNT_NOT_AVAILABLE');
    $check(count($db->queries) === 1, 'read recipient on oversized request');
});
foreach ([
    'no responsible' => [],
    'ambiguous responsible' => [$responsible[0], $responsible[0]],
] as $name => $recipients) {
    $test($name, static function () use ($members, $recipients, $expectReject): void {
        $expectReject(new mysqli($members, $recipients), '1.00', 'GROUP_BILLING_RESPONSIBLE_NOT_AVAILABLE');
    });
}
$test('missing responsible fetch after store_result rejected', static function () use ($members, $responsible, $expectReject): void {
    $db = new mysqli($members, $responsible);
    $db->breakResponsibleFetch = true;
    $expectReject($db, '1.00', 'GROUP_BILLING_RESPONSIBLE_NOT_AVAILABLE');
});
$test('truncated fetch error cannot return partial group scope', static function () use ($members, $responsible, $expectReject, $check): void {
    $db = new mysqli($members, $responsible);
    $db->breakFetch = true;
    $expectReject($db, '10.00', 'GROUP_PAYMENT_FETCH_FAILED');
    $check(count($db->queries) === 1, 'fetch error contacted responsible before full scope');
});
$test('premature null fetch cannot silently shorten confirmed group', static function () use ($members, $responsible, $expectReject, $check): void {
    $db = new mysqli($members, $responsible);
    $db->breakEnd = true;
    $expectReject($db, '10.00', 'GROUP_PAYMENT_FETCH_FAILED');
    $check(count($db->queries) === 1, 'premature EOF contacted responsible');
});
$test('database exception still closes active cursor', static function () use ($members, $responsible, $expectReject): void {
    $db = new mysqli($members, $responsible);
    $db->breakExecute = true;
    $expectReject($db, '1.00', 'SYNTHETIC_QUERY_FAILURE');
});
$test('invalid IDPAG rejected before DB query', static function () use ($members, $responsible, $check): void {
    $db = new mysqli($members, $responsible);
    try { GroupBillingScopeReader::read($db, 0, '1.00'); } catch (RuntimeException $e) {
        $check($e->getMessage() === 'GROUP_PAYMENT_INVALID', 'unexpected failure');
        $check($db->queries === [], 'query was sent despite invalid IDPAG');
        return;
    }
    throw new RuntimeException('invalid IDPAG accepted');
});
$test('exactly 2000 participants accepted with bounded buffered result', static function () use ($responsible, $check): void {
    $rows = [];
    for ($i = 1; $i <= 2000; ++$i) $rows[] = [$i, 'G', '0.01', '0.00'];
    $db = new mysqli($rows, $responsible);
    $result = GroupBillingScopeReader::read($db, 950, '20.00');
    $check($result['pending'] === '20.00' && count($result['group_scope']['inscription_ids']) === 2000, 'bounded scope mismatch');
    foreach ($db->statements as $stmt) $check($stmt->closed, 'cursor leak with 2000 rows');
});
$test('more than 2000 participants fail closed', static function () use ($responsible, $expectReject): void {
    $rows = [];
    for ($i = 1; $i <= 2001; ++$i) $rows[] = [$i, 'G', '0.01', '0.00'];
    $expectReject(new mysqli($rows, $responsible), '1.00', 'GROUP_PAYMENT_SCOPE_NOT_AVAILABLE');
});
// The exact same class also owns the PAY preflight that chooses PACK vs GRUP.
foreach ([
    'one' => ['1', 1],
    'group' => ['950', 950],
    'maximum PHP integer' => [(string) PHP_INT_MAX, PHP_INT_MAX],
] as $name => [$raw, $wanted]) {
    $test('canonical IDPAG accepted: ' . $name, static function () use ($raw, $wanted, $check): void {
        $check(GroupBillingScopeReader::canonicalIdpag($raw) === $wanted, 'parsed wrong IDPAG');
    });
}
foreach ([
    null, '', '0', '0950', ' 950', '950 ', "950\n", '1e3', '0x10',
    '950.0', '-950', 950, 950.0, true, ['950'], ((string) PHP_INT_MAX) . '0',
] as $index => $raw) {
    $test('canonical IDPAG rejected #' . $index, static function () use ($raw, $check): void {
        try { GroupBillingScopeReader::canonicalIdpag($raw); }
        catch (RuntimeException $e) {
            $check($e->getMessage() === 'GROUPED_PAYMENT_IDPAG_INVALID', 'wrong error');
            return;
        }
        throw new RuntimeException('malformed IDPAG accepted');
    });
}
foreach (['G', 'P'] as $expected) {
    $test('single verified checkout type ' . $expected, static function () use ($members, $responsible, $expected, $check): void {
        $db = new mysqli($members, $responsible, [[$expected]]);
        $type = GroupBillingScopeReader::activePaymentType($db, 950);
        $check($type === $expected, 'unexpected type');
        $check(count($db->queries) === 1
            && str_contains($db->queries[0], 'GROUP BY TIPUS_INSC LIMIT 2'), 'unbounded/multiple queries');
        $check(count($db->statements) === 1 && $db->statements[0]->closed, 'classification statement leaked');
    });
}
foreach ([
    'zero active types' => [],
    'mixed PACK and GRUP' => [['G'], ['P']],
    'unsupported type' => [['CURS']],
    'three mixed types still fail at LIMIT 2' => [['G'], ['P'], ['X']],
    'lowercase type' => [['g']],
    'empty type' => [['']],
] as $name => $types) {
    $test('checkout classification rejects ' . $name, static function () use ($members, $responsible, $types, $check): void {
        $db = new mysqli($members, $responsible, $types);
        try { GroupBillingScopeReader::activePaymentType($db, 950); }
        catch (RuntimeException $e) {
            $check($e->getMessage() === 'PAYMENT_GROUP_TYPE_UNAVAILABLE', 'incorrect denial');
            $check(count($db->statements) === 1 && $db->statements[0]->closed, 'rejected classification cursor leaked');
            return;
        }
        throw new RuntimeException('invalid or mixed group type admitted');
    });
}
foreach ([
    'breakExecute', 'breakTypeStore', 'breakTypeFetch',
    'breakTypeBind', 'breakTypeExecuteReturnFalse', 'breakTypeEarlyEnd',
] as $property) {
    $test('classification cursor closed on ' . $property, static function () use ($members, $responsible, $property, $check): void {
        $db = new mysqli($members, $responsible, [['G']]);
        $db->{$property} = true;
        try { GroupBillingScopeReader::activePaymentType($db, 950); }
        catch (RuntimeException $e) {
            $check(count($db->statements) === 1 && $db->statements[0]->closed, 'SQL error leaked cursor');
            return;
        }
        throw new RuntimeException('failed SQL returned authorized type');
    });
}
$test('failed SQL prepare cannot authorize checkout', static function () use ($members, $responsible, $check): void {
    $db = new mysqli($members, $responsible, [['G']]);
    $db->breakTypePrepare = true;
    try { GroupBillingScopeReader::activePaymentType($db, 950); }
    catch (RuntimeException $e) {
        $check($e->getMessage() === 'PAYMENT_GROUP_TYPE_UNAVAILABLE', 'wrong prepare denial');
        $check($db->statements === [], 'prepare returned a statement unexpectedly');
        return;
    }
    throw new RuntimeException('failed prepare authorized a bank intent');
});
$test('invalid classification IDPAG never opens a query', static function () use ($members, $responsible, $check): void {
    $db = new mysqli($members, $responsible);
    try { GroupBillingScopeReader::activePaymentType($db, 0); }
    catch (RuntimeException $e) {
        $check($db->queries === [], 'invalid IDPAG reached SQL');
        return;
    }
    throw new RuntimeException('invalid IDPAG accepted');
});

// The last gate is intentionally presence/variant-only. The SIF-signed client
// already validated the frozen intent body; no fiscal assertions are invented.
foreach ([
    ['P', ['source_type' => 'PACK'], null],
    ['G', null, ['source_type' => 'GRUP']],
] as $index => [$type, $pack, $group]) {
    $test('exactly one prepared matching SIF intent #' . $index, static function () use ($type, $pack, $group): void {
        GroupBillingScopeReader::assertPreparedIntent($type, $pack, $group);
    });
}
foreach ([
    ['P', null, null],
    ['G', null, null],
    ['P', [], []],
    ['G', [], []],
    ['P', null, []],
    ['G', [], null],
    ['X', [], null],
    ['g', null, []],
    [null, null, []],
    [1, [], null],
    ['P', 'fake-verified', null],
    ['G', null, 'fake-verified'],
] as $index => [$type, $pack, $group]) {
    $test('reject missing/mixed/wrong-type bank intent #' . $index, static function () use ($type, $pack, $group, $check): void {
        try { GroupBillingScopeReader::assertPreparedIntent($type, $pack, $group); }
        catch (RuntimeException $e) {
            $check($e->getMessage() === 'GROUPED_PAYMENT_INTENT_UNVERIFIED', 'wrong intent denial');
            return;
        }
        throw new RuntimeException('unverified/multiple intent authorized bank form');
    });
}

// Browser group fields are preserved as strings without PHP coercion;
// the existing money/token/nonce validators remain authoritative afterwards.
foreach ([
    ['80.00', 'g1.950.deadline.mac', str_repeat('a', 64)],
    ['80,5', 'g1.950.deadline.mac', str_repeat('b', 64)],
    [' 80.00 ', 'g1.950.deadline.mac', str_repeat('c', 64)],
] as $i => [$amount, $token, $nonce]) {
    $test('GRUP form fields preserved exactly #' . $i, static function () use ($amount, $token, $nonce, $check): void {
        $form = GroupBillingScopeReader::groupFormFields($amount, $token, $nonce);
        $check($form === [
            'amount' => $amount, 'checkout_token' => $token, 'billing_nonce' => $nonce,
        ], 'transport unexpectedly normalized HTTP fields');
    });
}
foreach ([
    'amount array' => [['80.00'], 'token', 'nonce'],
    'amount int' => [80, 'token', 'nonce'],
    'amount float' => [80.0, 'token', 'nonce'],
    'amount empty' => ['', 'token', 'nonce'],
    'amount huge' => [str_repeat('8', 33), 'token', 'nonce'],
    'token array' => ['80.00', ['token'], 'nonce'],
    'token bool' => ['80.00', true, 'nonce'],
    'token empty' => ['80.00', '', 'nonce'],
    'token huge' => ['80.00', str_repeat('x', 257), 'nonce'],
    'nonce array' => ['80.00', 'token', ['nonce']],
    'nonce bool' => ['80.00', 'token', false],
    'nonce empty' => ['80.00', 'token', ''],
    'nonce huge' => ['80.00', 'token', str_repeat('a', 129)],
] as $label => [$amount, $token, $nonce]) {
    $test('GRUP form transport rejects ' . $label, static function () use ($amount, $token, $nonce, $check): void {
        try { GroupBillingScopeReader::groupFormFields($amount, $token, $nonce); }
        catch (RuntimeException $error) {
            $check($error->getMessage() === 'GROUP_PAYMENT_FORM_INVALID', 'wrong form rejection');
            return;
        }
        throw new RuntimeException('unsafe browser fields accepted');
    });
}

// A signed SIF response may still contain a malformed echo. Reject coercible
// fields before constructing Redsys MerchantParameters; no DB/bank involved.
$validEcho = [
    'ds_order' => '123456789012', 'uuid_intent' => '2d37bf6e-bb5d-4f4f-a4d0-d147dba67911',
    'idpag' => 950, 'source_type' => 'GRUP', 'expected_amount' => '50.00',
    'amount' => '50.00', 'currency' => 'EUR', 'terminal' => '1',
    'status' => 'PENDING',
    'billing' => ['name' => 'Responsable GRUP', 'nif' => '12345678Z',
        'email' => 'test@example.invalid'],
];
foreach ([
    'normal SIF int IDPAG' => $validEcho,
    'uppercase UUID intent' => array_replace($validEcho, [
        'uuid_intent' => strtoupper($validEcho['uuid_intent']),
    ]),
    'canonical string IDPAG' => array_replace($validEcho, ['idpag' => '950']),
    'short bank order' => array_replace($validEcho, ['ds_order' => '1234']),
    'billing without optional email' => array_replace($validEcho, [
        'billing' => ['name' => 'Responsable GRUP', 'nif' => '12345678Z'],
    ]),
    'billing with empty optional email' => array_replace($validEcho, [
        'billing' => ['name' => 'Responsable GRUP', 'nif' => '12345678Z', 'email' => ''],
    ]),
] as $name => $intent) {
    $test('SIF group response accepts ' . $name, static function () use ($intent, $check): void {
        $check(GroupBillingScopeReader::groupIntentEchoMatches($intent, 950, '50.00', '1'),
            'valid canonical SIF intent was rejected');
    });
}
$badEcho = [
    'json float IDPAG' => ['idpag' => 950.0],
    'json bool IDPAG' => ['idpag' => true],
    'json array IDPAG' => ['idpag' => [950]],
    'json null IDPAG' => ['idpag' => null],
    'empty IDPAG' => ['idpag' => ''],
    'prefixed zero IDPAG' => ['idpag' => '0950'],
    'padded IDPAG' => ['idpag' => ' 950 '],
    'exponent IDPAG' => ['idpag' => '9.5e2'],
    'negative IDPAG' => ['idpag' => -950],
    'wrong IDPAG' => ['idpag' => 951],
    'wrong type' => ['source_type' => 'PACK'],
    'empty type' => ['source_type' => ''],
    'type as array' => ['source_type' => ['GRUP']],
    'amount mismatch' => ['amount' => '50.01'],
    'expected amount mismatch' => ['expected_amount' => '50.01'],
    'numeric amount' => ['amount' => 50.00],
    'numeric expected amount' => ['expected_amount' => 50],
    'whitespace amount' => ['amount' => '50.00 '],
    'wrong currency' => ['currency' => 'USD'],
    'array currency' => ['currency' => ['EUR']],
    'numeric terminal' => ['terminal' => 1],
    'whitespace terminal' => ['terminal' => ' 1'],
    'wrong terminal' => ['terminal' => '2'],
    'completed instead of pending' => ['status' => 'PROCESSED'],
    'array status' => ['status' => ['PENDING']],
    'missing UUID' => ['uuid_intent' => null],
    'empty UUID' => ['uuid_intent' => '   '],
    'array UUID' => ['uuid_intent' => ['uuid']],
    'malformed UUID' => ['uuid_intent' => '12345'],
    'UUID wrong separators' => ['uuid_intent' => '2d37bf6ebb5d4f4fa4d0d147dba67911'],
    'UUID surrounded by whitespace' => ['uuid_intent' => ' 2d37bf6e-bb5d-4f4f-a4d0-d147dba67911 '],
    'bank order exponent' => ['ds_order' => '12e5'],
    'bank order spaces' => ['ds_order' => ' 1234 '],
    'bank order array' => ['ds_order' => ['123456789012']],
    'bank order too long' => ['ds_order' => '1234567890123'],
    'missing billing' => ['billing' => null],
    'scalar billing' => ['billing' => 'Responsable GRUP'],
    'numeric billing name' => ['billing' => ['name' => 123, 'nif' => '12345678Z', 'email' => '']],
    'empty billing name' => ['billing' => ['name' => ' ', 'nif' => '12345678Z', 'email' => '']],
    'billing NIF array' => ['billing' => ['name' => 'Responsable GRUP', 'nif' => ['12345678Z'], 'email' => '']],
    'empty billing NIF' => ['billing' => ['name' => 'Responsable GRUP', 'nif' => '', 'email' => '']],
    'billing email array' => ['billing' => ['name' => 'Responsable GRUP', 'nif' => '12345678Z', 'email' => ['bad@example.invalid']]],
    'billing email integer' => ['billing' => ['name' => 'Responsable GRUP', 'nif' => '12345678Z', 'email' => 123]],
    'billing email null' => ['billing' => ['name' => 'Responsable GRUP', 'nif' => '12345678Z', 'email' => null]],
];
foreach ($badEcho as $name => $replace) {
    $test('SIF group response rejects ' . $name, static function () use ($validEcho, $replace, $check): void {
        $intent = array_replace($validEcho, $replace);
        $before = $intent;
        $check(!GroupBillingScopeReader::groupIntentEchoMatches($intent, 950, '50.00', '1'),
            'unsafe/mismatched SIF echo admitted');
        $check($intent === $before, 'echo guard unexpectedly changed the response');
    });
}
foreach ([
    'wrong expected IDPAG' => [951, '50.00', '1'],
    'zero expected IDPAG' => [0, '50.00', '1'],
    'wrong requested amount' => [950, '50.01', '1'],
    'blank requested amount' => [950, '', '1'],
    'wrong terminal config' => [950, '50.00', '2'],
    'blank terminal config' => [950, '50.00', ''],
] as $name => [$idpag, $amount, $terminal]) {
    $test('SIF group response rejects ' . $name, static function () use ($validEcho, $idpag, $amount, $terminal, $check): void {
        $check(!GroupBillingScopeReader::groupIntentEchoMatches($validEcho, $idpag, $amount, $terminal),
            'contradictory requested state admitted');
    });
}

printf("UC-016 full scope fake mysqli: PASS %d / FAIL %d\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
