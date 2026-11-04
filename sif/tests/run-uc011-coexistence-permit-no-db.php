<?php

declare(strict_types=1);

// Synthetic capabilities only. Format acceptance is not proof of a real hold,
// operational quiescence, an approved source cohort, or import readiness.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermit as Permit;
use Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight;

final class Uc011PermitPreflightScopeStatement extends \PDOStatement
{
    public function __construct(private Uc011PermitPreflightScopePdo $db) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->db->matches; }
    public function fetchColumn(int $column = 0): mixed { return 2000; }
    public function errorCode(): ?string { return '00000'; }
}

final class Uc011PermitPreflightScopePdo extends \PDO
{
    public array $queries = [];
    public function __construct(public array $matches = []) {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT')
            || (!str_contains($query, 'FROM factura') && !str_contains($query, 'FROM fiscal_sequence'))) {
            throw new \LogicException('Only the owner preflight reads are expected before scope rejection');
        }
        $this->queries[] = $query;
        return new Uc011PermitPreflightScopeStatement($this);
    }
}

final class Uc011PermitRejectOnlyPdo extends \PDO
{
    public int $databaseReads = 0;

    public function __construct(private bool $transaction) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $this->databaseReads++;
        throw new \LogicException('Synthetic rejection must precede hold/database inspection');
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->databaseReads++;
        throw new \LogicException('Synthetic rejection must precede hold/database inspection');
    }
    public function exec(string $statement): int|false
    {
        $this->databaseReads++;
        throw new \LogicException('No SQL execution is permitted in this suite');
    }
}

$passed = 0;
$failed = 0;
$case = static function (string $name, callable $run) use (&$passed, &$failed): void {
    try { $run(); $passed++; echo "[PASS] {$name}\n"; }
    catch (\Throwable $error) { $failed++; echo '[FAIL] ' . $name . ': ' . get_class($error) . "\n"; }
};
$assert = static function (bool $ok): void {
    if (!$ok) throw new \RuntimeException('Synthetic permit assertion failed');
};
$reject = static function (callable $run, int $status): void {
    try { $run(); }
    catch (SifException $error) {
        if ($error->getCode() === $status) return;
        throw $error;
    }
    throw new \RuntimeException('Expected bounded permit rejection');
};
$json = static fn (array $document): string => json_encode($document,
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
$load = static function (array $document) use ($json): Permit {
    $bytes = $json($document);
    return Permit::fromJson($bytes, hash('sha256', $bytes));
};

// These IDs, descriptions, numbers, server UUID and digests are fabricated
// test fixtures. No real invoice, source dump, user or target is loaded.
$payloads = [];
$bindings = [];
for ($i = 0; $i < 65; $i++) {
    $series = $i < 64 ? 'A' : 'R';
    $sequence = $series === 'A' ? 1001 + $i : 71;
    $id = 2000000000 + $i;
    $amount = $series === 'A' ? '12.00' : '-12.00';
    $payload = [
        'legacy_id' => $id, 'series' => $series, 'year' => 2026,
        'num_seq' => $sequence, 'num_visible' => $series . '2026/' . $sequence,
        'idempotency_key' => 'SYNTHETIC-UC011-PERMIT-' . $i,
        'type' => $series === 'A' ? 'F1' : 'R1',
        'invoice_status' => 'HISTORICAL', 'aeat_status' => 'NO_VERIFACTU',
        'payment_status' => 'UNKNOWN', 'source_channel' => 'MIGRACIO',
        'source_type' => 'HISTORIC_WEB_FACTURES', 'actor_type' => 'PROCESS',
        'issuer' => ['nif' => 'G17881988', 'name' => 'Synthetic issuer fixture'],
        'billing' => ['name' => 'Synthetic recipient fixture'],
        'totals' => ['total' => $amount],
        'lines' => [['concept' => 'Synthetic archive fixture', 'total' => $amount]],
    ];
    $payloads[] = $payload;
    $bindings[] = array_intersect_key($payload, array_flip([
        'legacy_id', 'series', 'year', 'num_seq', 'num_visible', 'idempotency_key',
    ])) + ['payload_sha256' => Permit::payloadDigest($payload)];
}
$document = [
    'format' => Permit::FORMAT, 'decision_id' => Permit::DECISION_ID,
    'policy_sha256' => Permit::POLICY_SHA256, 'source_sha256' => str_repeat('1', 64),
    'target' => ['server_uuid' => '11111111-2222-3333-4444-555555555555',
        'target_schema' => 'migration_lab_synthetic_permit'],
    'expires_at' => (new \DateTimeImmutable('+1 day', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
    'fiscal_sequence_sha256' => str_repeat('2', 64),
    'fiscal_chain_sha256' => str_repeat('3', 64),
    'checkpoints' => [['series' => 'A', 'year' => 2026, 'last_num' => 1000],
        ['series' => 'R', 'year' => 2026, 'last_num' => 70]],
    'invoices' => $bindings,
];

$case('valid-format65-does-not-assert-real-hold-or-import-readiness', static function () use ($load, $document, $assert): void {
    $assert($load($document) instanceof Permit);
});
$case('valid-explicit-null-checkpoint-is-format-only', static function () use ($load, $document, $assert): void {
    $d = $document; $d['checkpoints'][0]['last_num'] = null;
    $assert($load($d) instanceof Permit);
});
$case('valid-zero-and-maximum-integer-checkpoints-are-format-only', static function () use ($load, $document, $assert): void {
    $d = $document; $d['checkpoints'][0]['last_num'] = 0; $d['checkpoints'][1]['last_num'] = 2147483647;
    $assert($load($d) instanceof Permit);
});
$case('raw-bytes-change-rejected-before-json-equivalence', static function () use ($json, $document, $reject): void {
    $bytes = $json($document);
    $reject(static fn () => Permit::fromJson($bytes . "\n", hash('sha256', $bytes)), 422);
});
foreach (['', str_repeat('A', 64), str_repeat('1', 63), str_repeat('1', 65)] as $i => $hash) {
    $case('invalid-external-digest-' . $i, static function () use ($json, $document, $hash, $reject): void {
        $reject(static fn () => Permit::fromJson($json($document), $hash), 422);
    });
}
foreach (['{', 'null', 'true', '[]', '"synthetic"'] as $i => $bytes) {
    $case('invalid-json-or-nonobject-' . $i, static function () use ($bytes, $reject): void {
        $reject(static fn () => Permit::fromJson($bytes, hash('sha256', $bytes)), 422);
    });
}
$case('oversize-permit-rejected', static function () use ($reject): void {
    $bytes = str_repeat(' ', 1024 * 1024 + 1);
    $reject(static fn () => Permit::fromJson($bytes, hash('sha256', $bytes)), 422);
});
foreach (array_keys($document) as $field) {
    $case('required-document-field-' . $field, static function () use ($load, $document, $field, $reject): void {
        $d = $document; unset($d[$field]); $reject(static fn () => $load($d), 422);
    });
}
foreach (['ready_for_import', 'issuance_off', 'approved', 'additional_source_ids'] as $field) {
    $case('unsupported-authority-field-' . $field, static function () use ($load, $document, $field, $reject): void {
        $d = $document; $d[$field] = true; $reject(static fn () => $load($d), 422);
    });
}
foreach (['format', 'decision_id', 'policy_sha256'] as $field) {
    $case('wrong-approved-scope-' . $field, static function () use ($load, $document, $field, $reject): void {
        $d = $document; $d[$field] = 'SYNTHETIC-UNAPPROVED-SCOPE'; $reject(static fn () => $load($d), 422);
    });
}
foreach (['source_sha256', 'fiscal_sequence_sha256', 'fiscal_chain_sha256'] as $field) {
    $case('invalid-source-or-snapshot-digest-' . $field, static function () use ($load, $document, $field, $reject): void {
        $d = $document; $d[$field] = str_repeat('F', 64); $reject(static fn () => $load($d), 422);
    });
}
foreach (['sif_dev', 'migration_lab_fixture', 'sif_test_fixture'] as $target) {
    $case('allowed-nonproduction-name-is-not-physical-target-proof-' . $target,
        static function () use ($load, $document, $target, $assert): void {
            $d = $document; $d['target']['target_schema'] = $target; $assert($load($d) instanceof Permit);
        });
}
foreach (['factures', 'sif_pre', 'sif_prod', 'web_dev', 'migration_lab_', 'sif_test_', 'migration_lab_x;SELECT'] as $i => $target) {
    $case('unapproved-or-production-target-name-' . $i, static function () use ($load, $document, $target, $reject): void {
        $d = $document; $d['target']['target_schema'] = $target; $reject(static fn () => $load($d), 422);
    });
}
foreach (['', 'NOT-A-UUID', 'AAAAAAAA-2222-3333-4444-555555555555'] as $i => $uuid) {
    $case('invalid-physical-server-uuid-' . $i, static function () use ($load, $document, $uuid, $reject): void {
        $d = $document; $d['target']['server_uuid'] = $uuid; $reject(static fn () => $load($d), 422);
    });
}
$case('target-extra-field-rejected', static function () use ($load, $document, $reject): void {
    $d = $document; $d['target']['host_label'] = 'synthetic'; $reject(static fn () => $load($d), 422);
});
foreach (['2000-01-01T00:00:00Z', '2099-02-30T00:00:00Z', '2099-01-01T00:00:00+00:00', '2099-01-01 00:00:00', 9999999999] as $i => $expiry) {
    $case('expired-or-noncanonical-UTC-expiry-' . $i, static function () use ($load, $document, $expiry, $reject): void {
        $d = $document; $d['expires_at'] = $expiry; $reject(static fn () => $load($d), 409);
    });
}
foreach ([[], [$document['checkpoints'][0]], ['A' => $document['checkpoints'][0], 'R' => $document['checkpoints'][1]]] as $i => $checkpoints) {
    $case('checkpoint-list-shape-or-count-' . $i, static function () use ($load, $document, $checkpoints, $reject): void {
        $d = $document; $d['checkpoints'] = $checkpoints; $reject(static fn () => $load($d), 422);
    });
}
foreach (['1000', -1, 2147483648, 1000.0, true] as $i => $last) {
    $case('checkpoint-must-be-null-or-bounded-integer-' . $i, static function () use ($load, $document, $last, $reject): void {
        $d = $document; $d['checkpoints'][0]['last_num'] = $last; $reject(static fn () => $load($d), 422);
    });
}
$case('checkpoint-duplicate-series-rejected', static function () use ($load, $document, $reject): void {
    $d = $document; $d['checkpoints'][1] = $d['checkpoints'][0]; $reject(static fn () => $load($d), 422);
});
$case('checkpoint-other-year-rejected', static function () use ($load, $document, $reject): void {
    $d = $document; $d['checkpoints'][0]['year'] = 2025; $reject(static fn () => $load($d), 422);
});
foreach ([64, 66] as $count) {
    $case('exact-cohort-count-not-' . $count, static function () use ($load, $document, $count, $reject): void {
        $d = $document;
        if ($count === 64) array_pop($d['invoices']); else $d['invoices'][] = $d['invoices'][0];
        $reject(static fn () => $load($d), 422);
    });
}
foreach (array_keys($bindings[0]) as $field) {
    $case('invoice-required-binding-' . $field, static function () use ($load, $document, $field, $reject): void {
        $d = $document; unset($d['invoices'][0][$field]); $reject(static fn () => $load($d), 422);
    });
}
foreach (['legacy_id', 'num_visible', 'idempotency_key'] as $field) {
    $case('duplicate-invoice-identity-' . $field, static function () use ($load, $document, $field, $reject): void {
        $d = $document; $d['invoices'][1][$field] = $d['invoices'][0][$field]; $reject(static fn () => $load($d), 422);
    });
}
$case('duplicate-canonical-components-with-leading-zero-visible-number-rejected', static function () use ($load, $document, $reject): void {
    $d = $document; $d['invoices'][1]['num_seq'] = $d['invoices'][0]['num_seq'];
    $d['invoices'][1]['num_visible'] = 'A2026/00' . $d['invoices'][0]['num_seq'];
    $reject(static fn () => $load($d), 422);
});
foreach ([0, -1, 2147483648, '2000000000', true, 2000000000.0] as $i => $id) {
    $case('invalid-legacy-source-ID-shape-' . $i, static function () use ($load, $document, $id, $reject): void {
        $d = $document; $d['invoices'][0]['legacy_id'] = $id; $reject(static fn () => $load($d), 422);
    });
}
foreach ([0, -1, 2147483648, '1001', true] as $i => $sequence) {
    $case('invalid-sequence-shape-' . $i, static function () use ($load, $document, $sequence, $reject): void {
        $d = $document; $d['invoices'][0]['num_seq'] = $sequence; $reject(static fn () => $load($d), 422);
    });
}
foreach (['A2025/1001', 'R2026/1001', 'A2026/1002', 'A2026/0', 'A2026/1001 ', 'a2026/1001'] as $i => $number) {
    $case('inconsistent-visible-number-components-' . $i, static function () use ($load, $document, $number, $reject): void {
        $d = $document; $d['invoices'][0]['num_visible'] = $number; $reject(static fn () => $load($d), 422);
    });
}
foreach (['', '   ', str_repeat('S', 101)] as $i => $key) {
    $case('invalid-idempotency-key-' . $i, static function () use ($load, $document, $key, $reject): void {
        $d = $document; $d['invoices'][0]['idempotency_key'] = $key; $reject(static fn () => $load($d), 422);
    });
}
$case('64A-1R-distribution-cannot-expand-to63A-2R', static function () use ($load, $document, $reject): void {
    $d = $document; $d['invoices'][63]['series'] = 'R'; $d['invoices'][63]['num_visible'] = 'R2026/' . $d['invoices'][63]['num_seq'];
    $reject(static fn () => $load($d), 422);
});
$case('65A-zeroR-cohort-rejected', static function () use ($load, $document, $reject): void {
    $d = $document; $d['invoices'][64]['series'] = 'A'; $d['invoices'][64]['num_visible'] = 'A2026/' . $d['invoices'][64]['num_seq'];
    $reject(static fn () => $load($d), 422);
});
$case('material-payload-change-alters-digest', static function () use ($payloads, $assert): void {
    $p = $payloads[0]; $p['lines'][0]['total'] = '13.00';
    $assert(Permit::payloadDigest($p) !== Permit::payloadDigest($payloads[0]));
});
$case('trace-only-digest-rule-does-not-authorize-HUMAN', static function () use ($payloads, $assert): void {
    $p = $payloads[0]; $p['actor_type'] = 'HUMAN'; $p['request_id'] = 'synthetic-new-request';
    $assert(Permit::payloadDigest($p) === Permit::payloadDigest($payloads[0]));
});

$admissionReject = static function (array $doc, array $payload, ?int $checkpoint, int $status = 409, bool $transaction = true)
    use ($load, $reject, $assert): void {
    $db = new Uc011PermitRejectOnlyPdo($transaction);
    $permit = $load($doc);
    $reject(static fn () => $permit->assertAllows($db, $payload, $checkpoint), $status);
    $assert($db->databaseReads === 0);
};
$case('admission-without-canonical-transaction-rejected-before-DB', static function () use ($document, $payloads, $admissionReject): void {
    $admissionReject($document, $payloads[0], 1000, 503, false);
});
$case('unlisted-source-ID-rejected-before-hold', static function () use ($document, $payloads, $admissionReject): void {
    $p = $payloads[0]; $p['legacy_id'] = 1999999999; $admissionReject($document, $p, 1000);
});
$case('same-source-ID-divergent-material-rejected-before-hold', static function () use ($document, $payloads, $admissionReject): void {
    $p = $payloads[0]; $p['billing']['name'] = 'Different synthetic recipient'; $admissionReject($document, $p, 1000);
});
foreach (['invoice_status' => 'ISSUED', 'aeat_status' => 'PENDING', 'payment_status' => 'PAID',
    'source_channel' => 'INTRANET', 'source_type' => 'MANUAL', 'actor_type' => 'HUMAN', 'type' => 'F2'] as $field => $value) {
    $case('admission-invalid-semantic-' . $field . '-despite-bound-hash', static function () use ($document, $payloads, $admissionReject, $field, $value): void {
        $p = $payloads[0]; $p[$field] = $value; $d = $document;
        $d['invoices'][0]['payload_sha256'] = Permit::payloadDigest($p); $admissionReject($d, $p, 1000);
    });
}
$case('wrong-issuer-despite-bound-material-hash-rejected-before-hold', static function () use ($document, $payloads, $admissionReject): void {
    $p = $payloads[0]; $p['issuer']['nif'] = 'SYNTHETIC-OTHER-ISSUER'; $d = $document;
    $d['invoices'][0]['payload_sha256'] = Permit::payloadDigest($p); $admissionReject($d, $p, 1000);
});
foreach (['series' => 'R', 'year' => 2025, 'num_seq' => 1002,
    'num_visible' => 'A2026/9999', 'idempotency_key' => 'SYNTHETIC-DIFFERENT-KEY'] as $field => $value) {
    $case('source-binding-mismatch-' . $field . '-despite-bound-material-hash', static function () use ($document, $payloads, $admissionReject, $field, $value): void {
        $p = $payloads[0]; $p[$field] = $value; $d = $document;
        $d['invoices'][0]['payload_sha256'] = Permit::payloadDigest($p); $admissionReject($d, $p, 1000);
    });
}
$case('changed-actual-checkpoint-rejected-before-hold', static function () use ($document, $payloads, $admissionReject): void {
    $admissionReject($document, $payloads[0], 999);
});
$case('unexpected-actual-absent-checkpoint-rejected-before-hold', static function () use ($document, $payloads, $admissionReject): void {
    $admissionReject($document, $payloads[0], null);
});
$case('reviewed-null-is-not-actual-zero-checkpoint', static function () use ($document, $payloads, $admissionReject): void {
    $d = $document; $d['checkpoints'][0]['last_num'] = null; $admissionReject($d, $payloads[0], 0);
});
$case('R1-specific-checkpoint-change-rejected-before-hold', static function () use ($document, $payloads, $admissionReject): void {
    $admissionReject($document, $payloads[64], 69);
});

$snapshot = [['ID' => 1, 'LAST_NUM' => 1000, 'UPDATED_AT' => '2026-01-01 00:00:00'],
    ['ID' => 2, 'LAST_NUM' => 70, 'UPDATED_AT' => null]];
$case('snapshot-native-integers-and-PDO-decimal-strings-equivalent', static function () use ($snapshot, $assert): void {
    $strings = $snapshot;
    foreach ($strings as &$row) foreach ($row as &$value) if (is_int($value)) $value = (string) $value;
    unset($row, $value);
    $assert(Permit::snapshotDigest($snapshot) === Permit::snapshotDigest($strings));
});
foreach (['LAST_NUM' => 1001, 'UPDATED_AT' => '2026-01-01 00:00:01'] as $field => $value) {
    $case('snapshot-change-is-not-ignored-' . $field, static function () use ($snapshot, $field, $value, $assert): void {
        $s = $snapshot; $s[0][$field] = $value; $assert(Permit::snapshotDigest($snapshot) !== Permit::snapshotDigest($s));
    });
}
$case('snapshot-null-versus-empty-string-is-material', static function () use ($snapshot, $assert): void {
    $s = $snapshot; $s[1]['UPDATED_AT'] = ''; $assert(Permit::snapshotDigest($snapshot) !== Permit::snapshotDigest($s));
});
$case('snapshot-row-order-remains-material', static function () use ($snapshot, $assert): void {
    $assert(Permit::snapshotDigest($snapshot) !== Permit::snapshotDigest(array_reverse($snapshot)));
});
foreach ([['row' => $snapshot[0]], [[]], ['not-an-object'], [[1, 2]], [['LAST_NUM' => true]],
    [['LAST_NUM' => 1.0]], [['LAST_NUM' => ['nested']]], [['LAST_NUM' => new \stdClass()]]] as $i => $invalid) {
    $case('invalid-snapshot-list-row-or-scalar-' . $i, static function () use ($invalid, $reject): void {
        $reject(static fn () => Permit::snapshotDigest($invalid), 422);
    });
}

$profile = ['format' => 'PRISMA_UC011_COEXISTENCE_TARGET_PROFILE_V1',
    'server_uuid' => $document['target']['server_uuid'],
    'target_schema' => $document['target']['target_schema'],
    'checkpoints' => $document['checkpoints'],
    'fiscal_sequence_sha256' => $document['fiscal_sequence_sha256'],
    'fiscal_chain_sha256' => $document['fiscal_chain_sha256']];
$case('matching-target-profile-is-binding-only-not-real-hold-proof', static function () use ($load, $document, $profile): void {
    $load($document)->assertTargetProfile($profile);
});
$case('hold-control-binding-keeps-external-permit-source-and-policy-digests', static function () use ($load, $document, $json, $assert): void {
    $binding = $load($document)->holdBinding();
    $assert($binding === ['server_uuid' => $document['target']['server_uuid'],
        'target_schema' => $document['target']['target_schema'],
        'permit_sha256' => hash('sha256', $json($document)),
        'decision_id' => Permit::DECISION_ID, 'policy_sha256' => Permit::POLICY_SHA256,
        'source_sha256' => $document['source_sha256']]);
});
foreach (['format' => 'OTHER_PROFILE', 'server_uuid' => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
    'target_schema' => 'factures', 'fiscal_sequence_sha256' => str_repeat('e', 64),
    'fiscal_chain_sha256' => str_repeat('e', 64)] as $field => $value) {
    $case('target-control-profile-drift-' . $field, static function () use ($load, $document, $profile, $field, $value, $reject): void {
        $changed = $profile; $changed[$field] = $value;
        $reject(static fn () => $load($document)->assertTargetProfile($changed), 409);
    });
}
$case('target-control-checkpoint-drift-before-hold-plan', static function () use ($load, $document, $profile, $reject): void {
    $changed = $profile; $changed['checkpoints'][0]['last_num']++;
    $reject(static fn () => $load($document)->assertTargetProfile($changed), 409);
});
$case('target-control-does-not-coerce-checkpoint-types', static function () use ($load, $document, $profile, $reject): void {
    $changed = $profile; $changed['checkpoints'][0]['last_num'] = (string) $changed['checkpoints'][0]['last_num'];
    $reject(static fn () => $load($document)->assertTargetProfile($changed), 409);
});
$case('target-control-rejects-added-declarative-issuance-off-flag', static function () use ($load, $document, $profile, $reject): void {
    $changed = $profile; $changed['issuance_off'] = true;
    $reject(static fn () => $load($document)->assertTargetProfile($changed), 422);
});
$case('target-control-requires-complete-profile', static function () use ($load, $document, $profile, $reject): void {
    $changed = $profile; unset($changed['fiscal_chain_sha256']);
    $reject(static fn () => $load($document)->assertTargetProfile($changed), 422);
});

$outside = $payloads[0]; $outside['legacy_id'] = 1900000000;
$existing = ['UUID_FACTURA' => '11111111-2222-3333-4444-555555555555',
    'NUM_VISIBLE' => $outside['num_visible'], 'IDEMPOTENCY_KEY' => $outside['idempotency_key'],
    'EMISSOR_NIF' => 'G17881988'];
$case('no-permit-owner-behind-checkpoint-admission-preserved', static function () use ($outside, $assert): void {
    $db = new Uc011PermitPreflightScopePdo();
    (new HistoricalInvoiceMigrationPreflight())->assertSafe($db, $outside);
    $assert(count($db->queries) === 2);
});
$case('explicit-permit-cannot-admit-unrelated-behind-checkpoint-document', static function () use ($load, $document, $outside, $assert, $reject): void {
    $db = new Uc011PermitPreflightScopePdo();
    $reject(static fn () => (new HistoricalInvoiceMigrationPreflight($load($document)))->assertSafe($db, $outside), 409);
    $assert(count($db->queries) === 2);
});
$case('no-permit-owner-exact-retry-preserved-without-checkpoint-read', static function () use ($outside, $existing, $assert): void {
    $db = new Uc011PermitPreflightScopePdo([$existing]);
    (new HistoricalInvoiceMigrationPreflight())->assertSafe($db, $outside);
    $assert(count($db->queries) === 1);
});
$case('explicit-permit-cannot-reuse-unrelated-existing-document-for-audit-writes', static function () use ($load, $document, $outside, $existing, $assert, $reject): void {
    $db = new Uc011PermitPreflightScopePdo([$existing]);
    $reject(static fn () => (new HistoricalInvoiceMigrationPreflight($load($document)))->assertSafe($db, $outside), 409);
    $assert(count($db->queries) === 2);
});

echo json_encode(['suite' => 'UC011 bounded coexistence permit pure validation and early refusal',
    'passed' => $passed, 'failed' => $failed, 'database_connections' => 0,
    'positive_real_hold_tested' => false, 'positive_import_admission_tested' => false,
    'source_cohort_or_hosting_approval_proved' => false, 'fiscal_or_counter_writes' => 0], JSON_THROW_ON_ERROR), "\n";
exit($failed === 0 ? 0 : 1);
