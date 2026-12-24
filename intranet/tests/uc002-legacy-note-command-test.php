<?php

declare(strict_types=1);

/** Pure UC-002 note-only parser; never opens sessions, DBs or SMTP. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require __DIR__ . '/../Uc002LegacyPaymentNoteCommand.php';

$base = [
    'action' => 'SAVE',
    'id_insc' => '42',
    'command_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'pagobs' => 'Pendent de consulta',
];

$cases = [
    'note-only SAVE is a plan, not a persisted change' => static function () use ($base): bool {
        $result = Uc002LegacyPaymentNoteCommand::prepare($base);
        return $result['action'] === 'SAVE'
            && $result['id_insc'] === 42
            && $result['notes'] === ['pagobs' => 'Pendent de consulta']
            && $result['persisted'] === false
            && $result['notification_queued'] === false
            && $result['requires_note_repository'] === true
            && $result['request_notification_after_commit'] === false;
    },
    'SAVE_SEND records only an intent after future commit' => static function () use ($base): bool {
        $result = Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['action' => 'SAVE_SEND', 'comfraccio' => 'Fracció acordada'])
        );
        return $result['request_notification_after_commit'] === true
            && $result['notification_queued'] === false
            && $result['persisted'] === false
            && count($result['notes']) === 2;
    },
    'stable command idempotency key' => static function () use ($base): bool {
        $one = Uc002LegacyPaymentNoteCommand::prepare($base);
        $two = Uc002LegacyPaymentNoteCommand::prepare($base);
        return $one === $two
            && $one['idempotency_key'] === 'INTRANET|UC002|NOTES|COMMAND:'
                . $base['command_id'];
    },
    'omitted note fields are not overwritten' => static function () use ($base): bool {
        $result = Uc002LegacyPaymentNoteCommand::prepare($base);
        return !array_key_exists('comfraccio', $result['notes']);
    },
];
foreach ([
    'apagar', 'pagament', 'datapag', 'idpag', 'fraccio',
    'factura', 'datarec', 'rec', 'recPag', 'uuid_factura',
    'amount', 'reference', 'ds_order', 'idInsc', 'email',
] as $forbidden) {
    $cases['reject protected field ' . $forbidden] = static function () use ($base, $forbidden): bool {
        return uc002Reject(static fn() =>
            Uc002LegacyPaymentNoteCommand::prepare($base + [$forbidden => '0.00'])
        );
    };
}
$cases += [
    'shared enrollment ID accepts canonical integer and decimal string' => static fn(): bool =>
        Uc002LegacyPaymentNoteCommand::enrollmentId(42) === 42
        && Uc002LegacyPaymentNoteCommand::enrollmentId('42') === 42,
    'shared enrollment ID allows maximal 32-bit positive ID' => static fn(): bool =>
        Uc002LegacyPaymentNoteCommand::enrollmentId('2147483647') === 2147483647,
    'PREVIEW rejects JSON boolean before any WEB lookup' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId(true)),
    'PREVIEW rejects JSON float before any WEB lookup' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId(1.0)),
    'PREVIEW rejects null/array selectors' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId(null))
        && uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId([])),
    'PREVIEW rejects zero and negative selectors' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId(0))
        && uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId(-42)),
    'PREVIEW rejects leading zeros and whitespace' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId('042'))
        && uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId(' 42')),
    'PREVIEW rejects scientific, fractional, out-of-range selectors' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId('4e1'))
        && uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId('4.0'))
        && uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::enrollmentId('2147483648')),
    'SAVE rejects float and boolean enrollment ID through shared parser' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['id_insc' => 42.0])
        )) && uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['id_insc' => true])
        )),
    'staged PREVIEW and HOLD routes use shared exact ID validator' => static function (): bool {
        $source = file_get_contents(__DIR__ . '/../app/ajax/alumnes/uc002ObservacionsPagament.php');
        return is_string($source)
            && substr_count($source, 'Uc002LegacyPaymentNoteCommand::enrollmentId(') === 2
            && str_contains($source, "sort(\$fields, SORT_STRING);")
            && !str_contains($source, "filter_var(\$request['id_insc']");
    },
    'reject fractional enrollment ID' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['id_insc' => '42foo'])
        )),
    'reject negative enrollment ID' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['id_insc' => -2])
        )),
    'reject wrong UUID version' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['command_id' => 'aaaaaaaa-aaaa-1aaa-8aaa-aaaaaaaaaaaa'])
        )),
    'reject malformed UTF8' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['pagobs' => "\xC3\x28"])
        )),
    'reject control character' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['pagobs' => "test\x00bad"])
        )),
    'reject oversized note' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['pagobs' => str_repeat('x', 4001)])
        )),
    'reject empty SAVE_SEND' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_replace($base, ['action' => 'SAVE_SEND', 'pagobs' => '  '])
        )),
    'reject no observations' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            array_diff_key($base, ['pagobs' => true])
        )),
    'reject browser-chosen email' => static fn(): bool =>
        uc002Reject(static fn() => Uc002LegacyPaymentNoteCommand::prepare(
            $base + ['to' => 'another@example.com']
        )),
];

function uc002Reject(callable $callback): bool
{
    try {
        $callback();
        return false;
    } catch (InvalidArgumentException $exception) {
        return $exception->getCode() === 422;
    }
}

$pass = 0;
foreach ($cases as $name => $fn) {
    try {
        if ($fn() !== true) throw new RuntimeException('Assertion failed');
        echo "[PASS] $name\n";
        ++$pass;
    } catch (Throwable $error) {
        echo "[FAIL] $name: " . $error->getMessage() . "\n";
    }
}
echo "UC002 note command: $pass/", count($cases), "\n";
exit($pass === count($cases) ? 0 : 1);
