<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalAuditCursor;
use Prisma\Sif\Service\FiscalAuditInput;

/** Public contracts only. Synthetic keys/identities; no DB, environment config or network. */
const UC035_INPUT_UUID = 'ABCDEF12-3456-4789-ABCD-1234567890AB';
const UC035_CURSOR_SECRET = 'synthetic-uc035-cursor-key-0123456789abcdef';
const UC035_CURSOR_NOW = 1793200000;

$passed = 0;
$failed = 0;

function icSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

function icCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function icStatus(int $expected, callable $call): void
{
    try {
        $call();
    } catch (SifException $error) {
        icSame($expected, $error->getCode());
        return;
    }
    throw new RuntimeException('Expected controlled HTTP status ' . $expected);
}

function icTest(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        ++$passed;
        echo "PASS $name\n";
    } catch (Throwable $error) {
        ++$failed;
        echo 'FAIL ' . $name . ': ' . $error->getMessage() . "\n";
    }
}

function icBinding(array $overrides = []): array
{
    return array_replace([
        'actor_id' => 'auditor.synthetic',
        'roles' => ['AUDITOR_FISCAL', 'READER'],
        'environment' => 'test',
        'scope' => ['action' => 'search', 'filters' => ['from' => '2026-01-01', 'to' => '2026-12-31']],
    ], $overrides);
}

function icCursor(?int $now = UC035_CURSOR_NOW, array $binding = []): FiscalAuditCursor
{
    return new FiscalAuditCursor(UC035_CURSOR_SECRET, icBinding($binding), $now);
}

function icB64(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function icPayload(string $token): array
{
    return json_decode(base64_decode(strtr(explode('.', $token)[0], '-_', '+/'), true), true, 32, JSON_THROW_ON_ERROR);
}

/** Malformed but correctly signed envelopes exercise validation after HMAC. */
function icSignPayload(array $payload, string $domain = "uc035.cursor.v1\n"): string
{
    $encoded = icB64(json_encode($payload, JSON_THROW_ON_ERROR));
    return $encoded . '.' . icB64(hash_hmac('sha256', $domain . $encoded, UC035_CURSOR_SECRET, true));
}

icTest('search defaults are canonical and idempotent', function (): void {
    $expected = ['action' => 'search', 'filters' => [], 'limit' => 25];
    icSame($expected, FiscalAuditInput::normalize(['action' => 'search']));
    icSame($expected, FiscalAuditInput::normalize($expected));
});
icTest('search normalizes UUID, dates, state, Unicode number and filter key order', function (): void {
    $a = FiscalAuditInput::normalize(['limit' => 100, 'action' => 'search', 'filters' => [
        'aeat_state' => ' accepted_with_errors ', 'to' => '2026-12-31', 'from' => '2024-02-29',
        'number' => "\u{2003}È/F-2026%_\u{2003}", 'record_id' => '9223372036854775807',
        'uuid_factura' => UC035_INPUT_UUID,
    ]]);
    icSame(['uuid_factura' => strtolower(UC035_INPUT_UUID), 'record_id' => '9223372036854775807',
        'number' => 'È/F-2026%_', 'from' => '2024-02-29', 'to' => '2026-12-31',
        'aeat_state' => 'ACCEPTED_WITH_ERRORS'], $a['filters']);
    icSame(100, $a['limit']);
    icSame($a, FiscalAuditInput::normalize($a));
});
icTest('history preserves safe cursor and uses explicit bounded limit', function (): void {
    icSame(['action' => 'history', 'uuid_factura' => strtolower(UC035_INPUT_UUID), 'limit' => 1, 'cursor' => 'Ab_12.Xy-43'],
        FiscalAuditInput::normalize(['action' => 'history', 'uuid_factura' => UC035_INPUT_UUID, 'limit' => 1, 'cursor' => 'Ab_12.Xy-43']));
});
icTest('record has independent queue and attempt continuation', function (): void {
    icSame(['action' => 'record', 'record_id' => '9007199254740993', 'limit' => 25,
        'queue_cursor' => 'queue.sig', 'attempt_cursor' => 'attempt.sig'],
        FiscalAuditInput::normalize(['action' => 'record', 'record_id' => '9007199254740993',
            'attempt_cursor' => 'attempt.sig', 'queue_cursor' => 'queue.sig']));
});
icTest('chain has no implicit user scope', function (): void {
    icSame(['action' => 'chain'], FiscalAuditInput::normalize(['action' => 'chain']));
});
icTest('export normalizes supported query and requires a meaningful reason', function (): void {
    icSame(['action' => 'export', 'query' => ['action' => 'record', 'record_id' => '1', 'limit' => 25], 'reason' => 'Revisió trimestral'],
        FiscalAuditInput::normalize(['action' => 'export', 'query' => ['action' => 'record', 'record_id' => '1'], 'reason' => ' Revisió trimestral ']));
});
icTest('inclusive one-day date range is valid', function (): void {
    $filters = ['from' => '2026-10-28', 'to' => '2026-10-28'];
    icSame($filters, FiscalAuditInput::normalize(['action' => 'search', 'filters' => $filters])['filters']);
});
icTest('Unicode lengths count codepoints, not bytes', function (): void {
    $number = str_repeat('È', 80);
    $reason = str_repeat('è', 240);
    icSame($number, FiscalAuditInput::normalize(['action' => 'search', 'filters' => ['number' => $number]])['filters']['number']);
    icSame($reason, FiscalAuditInput::normalize(['action' => 'export', 'query' => ['action' => 'search'], 'reason' => $reason])['reason']);
});
icTest('every canonical AEAT state is accepted', function (): void {
    foreach (['PENDING','SENT','ACCEPTED','ACCEPTED_WITH_ERRORS','REJECTED','ERROR','NO_VERIFACTU','HISTORICAL','REVIEW','UNCERTAIN'] as $state) {
        icSame($state, FiscalAuditInput::normalize(['action' => 'search', 'filters' => ['aeat_state' => $state]])['filters']['aeat_state']);
    }
});

$invalidInputs = [
    'missing action' => [],
    'action is case sensitive' => ['action' => 'SEARCH'],
    'action is not coercible' => ['action' => ['search']],
    'browser cannot set actor' => ['action' => 'search', 'actor_id' => 'admin'],
    'browser cannot set roles' => ['action' => 'search', 'roles' => ['ADMIN']],
    'browser cannot set grant' => ['action' => 'search', 'grant' => 'opaque'],
    'browser cannot set global scope' => ['action' => 'chain', 'scope' => ['all' => true]],
    'unknown filter' => ['action' => 'search', 'filters' => ['sql' => 'SELECT 1']],
    'filter list' => ['action' => 'search', 'filters' => ['unexpected']],
    'null filters' => ['action' => 'search', 'filters' => null],
    'numeric limit string' => ['action' => 'search', 'limit' => '25'],
    'float limit' => ['action' => 'search', 'limit' => 25.0],
    'boolean limit' => ['action' => 'search', 'limit' => true],
    'null limit' => ['action' => 'search', 'limit' => null],
    'zero limit' => ['action' => 'search', 'limit' => 0],
    'excessive limit' => ['action' => 'search', 'limit' => 101],
    'missing history UUID' => ['action' => 'history'],
    'invalid UUID version' => ['action' => 'history', 'uuid_factura' => 'abcdef12-3456-6789-abcd-1234567890ab'],
    'invalid UUID variant' => ['action' => 'history', 'uuid_factura' => 'abcdef12-3456-4789-7bcd-1234567890ab'],
    'noncanonical UUID padding' => ['action' => 'history', 'uuid_factura' => ' ' . UC035_INPUT_UUID],
    'missing record ID' => ['action' => 'record'],
    'integer record ID' => ['action' => 'record', 'record_id' => 1],
    'float record ID' => ['action' => 'record', 'record_id' => 1.0],
    'zero record ID' => ['action' => 'record', 'record_id' => '0'],
    'leading zero record ID' => ['action' => 'record', 'record_id' => '01'],
    'negative record ID' => ['action' => 'record', 'record_id' => '-1'],
    'exponent record ID' => ['action' => 'record', 'record_id' => '1e3'],
    'overflow record ID' => ['action' => 'record', 'record_id' => '9223372036854775808'],
    'invalid leap date' => ['action' => 'search', 'filters' => ['from' => '2026-02-29']],
    'date time is not a date' => ['action' => 'search', 'filters' => ['from' => '2026-10-28T00:00:00Z']],
    'noncanonical date' => ['action' => 'search', 'filters' => ['from' => '2026-1-1']],
    'year zero' => ['action' => 'search', 'filters' => ['from' => '0000-01-01']],
    'reversed date range' => ['action' => 'search', 'filters' => ['from' => '2026-10-29', 'to' => '2026-10-28']],
    'unknown AEAT state' => ['action' => 'search', 'filters' => ['aeat_state' => 'SUCCESS']],
    'empty number' => ['action' => 'search', 'filters' => ['number' => "\u{2003}"]],
    'oversized Unicode number' => ['action' => 'search', 'filters' => ['number' => str_repeat('È', 81)]],
    'number contains control' => ['action' => 'search', 'filters' => ['number' => "F\t2026"]],
    'number contains invalid UTF-8' => ['action' => 'search', 'filters' => ['number' => "F\xFF"]],
    'null cursor' => ['action' => 'search', 'cursor' => null],
    'empty cursor' => ['action' => 'search', 'cursor' => ''],
    'URL cursor' => ['action' => 'search', 'cursor' => 'https://example.test/next'],
    'padded cursor' => ['action' => 'search', 'cursor' => 'abc=.def='],
    'oversized cursor' => ['action' => 'search', 'cursor' => str_repeat('a', 2998) . '.bc'],
    'shared record cursor' => ['action' => 'record', 'record_id' => '1', 'cursor' => 'a.b'],
    'missing export reason' => ['action' => 'export', 'query' => ['action' => 'search']],
    'blank export reason' => ['action' => 'export', 'query' => ['action' => 'search'], 'reason' => '  '],
    'control in export reason' => ['action' => 'export', 'query' => ['action' => 'search'], 'reason' => "x\nforged log"],
    'C1 control in export reason' => ['action' => 'export', 'query' => ['action' => 'search'], 'reason' => "x\u{0085}y"],
    'oversized export reason' => ['action' => 'export', 'query' => ['action' => 'search'], 'reason' => str_repeat('è', 241)],
    'nested export' => ['action' => 'export', 'query' => ['action' => 'export'], 'reason' => 'Review'],
    'chain export' => ['action' => 'export', 'query' => ['action' => 'chain'], 'reason' => 'Review'],
    'identity inside export query' => ['action' => 'export', 'query' => ['action' => 'search', 'actor_id' => 'admin'], 'reason' => 'Review'],
];
foreach ($invalidInputs as $name => $input) {
    icTest('input rejects ' . $name, static fn() => icStatus(422, static fn() => FiscalAuditInput::normalize($input)));
}

icTest('cursor round-trip retains exact BIGINT strings and JSON-safe state', function (): void {
    $cursor = icCursor();
    $state = ['after_id' => '9007199254740993', 'high_id' => '9223372036854775807',
        'nested' => ['list' => ['02', true, null, 1.0]], 'page' => 1];
    $token = $cursor->issue($state);
    icSame($state, $cursor->read($token));
    icCheck(strlen($token) <= 3000 && preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $token) === 1,
        'Cursor must be bounded and URL-safe');
    icCheck(!str_contains(json_encode(icPayload($token)), 'auditor.synthetic'), 'Identity must remain a binding hash');
});
icTest('cursor canonicalization ignores map order and role order/duplicates', function (): void {
    $a = icCursor()->issue(['z' => '2', 'a' => ['z' => 1, 'a' => 2]]);
    $binding = icBinding();
    $binding['roles'] = [' reader ', 'auditor_fiscal', 'READER'];
    $binding['scope'] = ['filters' => ['to' => '2026-12-31', 'from' => '2026-01-01'], 'action' => 'search'];
    $binding['environment'] = ' TEST ';
    $b = new FiscalAuditCursor(UC035_CURSOR_SECRET, $binding, UC035_CURSOR_NOW);
    icSame(['a' => ['a' => 2, 'z' => 1], 'z' => '2'], $b->read($a));
    icSame($a, $b->issue(['a' => ['a' => 2, 'z' => 1], 'z' => '2']));
});
icTest('padded secret uses the canonical internal API secret', function (): void {
    $a = icCursor()->issue(['after_id' => '1']);
    $b = new FiscalAuditCursor(' ' . UC035_CURSOR_SECRET . "\t", icBinding(), UC035_CURSOR_NOW);
    icSame(['after_id' => '1'], $b->read($a));
});
icTest('UTF-8 120-character actor is accepted without byte truncation', function (): void {
    $cursor = icCursor(UC035_CURSOR_NOW, ['actor_id' => str_repeat('𐍈', 120)]);
    icSame(['id' => '1'], $cursor->read($cursor->issue(['id' => '1'])));
});
icTest('cursor is valid through second 899 and expires exactly at 900', function (): void {
    $a = icCursor()->issue(['after_id' => '1']);
    icSame(['after_id' => '1'], icCursor(UC035_CURSOR_NOW + 899)->read($a));
    icStatus(422, static fn() => icCursor(UC035_CURSOR_NOW + 900)->read($a));
    icStatus(422, static fn() => icCursor(UC035_CURSOR_NOW + 901)->read($a));
});
icTest('future-issued cursor is not usable', function (): void {
    $future = icCursor(UC035_CURSOR_NOW + 1)->issue([]);
    icStatus(422, static fn() => icCursor()->read($future));
});
icTest('wall-clock default can issue and read', function (): void {
    $c = icCursor(null);
    icSame([], $c->read($c->issue([])));
});

$token = icCursor()->issue(['after_id' => '42']);
foreach ([
    'actor' => ['actor_id' => 'other.synthetic'],
    'roles' => ['roles' => ['AUDITOR_FISCAL']],
    'environment' => ['environment' => 'production'],
    'action' => ['scope' => ['action' => 'history', 'filters' => ['from' => '2026-01-01', 'to' => '2026-12-31']]],
    'filter' => ['scope' => ['action' => 'search', 'filters' => ['from' => '2026-01-02', 'to' => '2026-12-31']]],
] as $name => $overrides) {
    icTest('cursor cannot cross ' . $name . ' binding', static fn() => icStatus(422,
        static fn() => icCursor(UC035_CURSOR_NOW, $overrides)->read($token)));
}
icTest('cursor cannot cross secret or HMAC purpose', function () use ($token): void {
    $other = new FiscalAuditCursor(str_repeat('x', 40), icBinding(), UC035_CURSOR_NOW);
    icStatus(422, static fn() => $other->read($token));
    icStatus(422, static fn() => icCursor()->read(icSignPayload(icPayload($token), 'another-domain')));
});
icTest('tampered state cannot retain the original signature', function () use ($token): void {
    [$encoded, $signature] = explode('.', $token);
    $payload = icPayload($token); $payload['state']['after_id'] = '999';
    $tampered = icB64(json_encode($payload, JSON_THROW_ON_ERROR)) . '.' . $signature;
    icStatus(422, static fn() => icCursor()->read($tampered));
});
icTest('tampered and truncated signatures are rejected', function () use ($token): void {
    [$encoded, $signature] = explode('.', $token);
    $changed = ($signature[0] === 'A' ? 'B' : 'A') . substr($signature, 1);
    icStatus(422, static fn() => icCursor()->read($encoded . '.' . $changed));
    icStatus(422, static fn() => icCursor()->read($encoded . '.' . substr($signature, 1)));
});
icTest('noncanonical base64 trailing bits are rejected', function () use ($token): void {
    [$encoded, $signature] = explode('.', $token);
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
    $position = strpos($alphabet, $signature[strlen($signature) - 1]);
    $changed = substr($signature, 0, -1) . $alphabet[$position + 1];
    icCheck(base64_decode(strtr($changed, '-_', '+/'), true) === base64_decode(strtr($signature, '-_', '+/'), true),
        'Fixture must be noncanonical encoding of the same signature bytes');
    icStatus(422, static fn() => icCursor()->read($encoded . '.' . $changed));
});
foreach (['', 'a.b.c', 'a+b.c', 'a=.b', "a.b\n", str_repeat('a', 3001)] as $index => $invalid) {
    icTest('cursor malformed envelope ' . $index, static fn() => icStatus(422, static fn() => icCursor()->read($invalid)));
}
foreach ([
    'unknown version' => ['v' => 2],
    'string version' => ['v' => '1'],
    'string issued timestamp' => ['iat' => (string) UC035_CURSOR_NOW],
    'wrong TTL' => ['exp' => UC035_CURSOR_NOW + 901],
    'scalar state' => ['state' => 'after_id=42'],
    'unrecognized envelope field' => ['grant' => 'forged'],
] as $name => $changes) {
    icTest('cursor signed malformed ' . $name, function () use ($token, $changes): void {
        icStatus(422, static fn() => icCursor()->read(icSignPayload(array_replace(icPayload($token), $changes))));
    });
}
icTest('cursor list order is meaningful', function (): void {
    $a = icCursor(UC035_CURSOR_NOW, ['scope' => ['ordered' => ['a', 'b']]]);
    $b = icCursor(UC035_CURSOR_NOW, ['scope' => ['ordered' => ['b', 'a']]]);
    icStatus(422, static fn() => $b->read($a->issue([])));
});
icTest('cursor state is bounded and cannot serialize arbitrary objects', function (): void {
    icStatus(422, static fn() => icCursor()->issue(['private' => new stdClass()]));
    icStatus(422, static fn() => icCursor()->issue(['large' => str_repeat('x', 3000)]));
    icStatus(422, static fn() => icCursor()->issue(['not_json' => NAN]));
    icStatus(422, static fn() => icCursor()->issue(['not_utf8' => "\xFF"]));
    $deep = []; for ($i = 0; $i < 20; ++$i) $deep = ['inner' => $deep];
    icStatus(422, static fn() => icCursor()->issue($deep));
});
icTest('cursor rejects missing or whitespace protection secret', function (): void {
    foreach (['', str_repeat('x', 31), str_repeat(' ', 32)] as $secret) {
        icStatus(503, static fn() => new FiscalAuditCursor($secret, icBinding(), UC035_CURSOR_NOW));
    }
});
icTest('cursor rejects malformed server binding and invalid test clock', function (): void {
    foreach ([['actor_id' => ''], ['actor_id' => str_repeat('a', 121)], ['roles' => []], ['roles' => [new stdClass()]],
        ['environment' => "test\n"], ['scope' => []], ['scope' => new stdClass()]] as $invalid) {
        icStatus(503, static fn() => new FiscalAuditCursor(UC035_CURSOR_SECRET, icBinding($invalid), UC035_CURSOR_NOW));
    }
    icStatus(503, static fn() => new FiscalAuditCursor(UC035_CURSOR_SECRET, icBinding() + ['browser_scope' => true], UC035_CURSOR_NOW));
    icStatus(503, static fn() => icCursor(-1));
    icStatus(503, static fn() => icCursor(PHP_INT_MAX));
});

echo 'RESULT ' . $passed . ' PASS / ' . $failed . " FAIL\n";
exit($failed === 0 ? 0 : 1);
