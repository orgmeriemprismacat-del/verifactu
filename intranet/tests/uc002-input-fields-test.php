<?php

declare(strict_types=1);

/** Pure UC-002 receipt JSON typing regression; no DB, HTTP, mail or CHARGE. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require_once dirname(__DIR__) . '/Uc002PaymentInputFields.php';
$passed = $failed = 0;
$check = static function (string $label, callable $verify) use (&$passed, &$failed): void {
    try {
        $verify();
        ++$passed;
        echo "PASS {$label}\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "FAIL {$label}: {$e->getMessage()}\n";
    }
};
$keys = ['reference', 'bank', 'notes', 'correlation_id'];
$check('missing optional fields stay absent', static function () use ($keys): void {
    if (Uc002PaymentInputFields::extract([], $keys) !== []) throw new RuntimeException('Absent field leaked');
});
$check('valid receipt strings trimmed without identity change', static function () use ($keys): void {
    $result = Uc002PaymentInputFields::extract([
        'reference' => ' BANK-REF-001 ', 'bank' => ' Banc ',
        'notes' => ' nota ', 'correlation_id' => ' abc-123 ',
    ], $keys);
    if ($result !== ['reference'=>'BANK-REF-001','bank'=>'Banc','notes'=>'nota','correlation_id'=>'abc-123']) {
        throw new RuntimeException('Unexpected normalized fields');
    }
});
$check('blank optional strings stay absent', static function () use ($keys): void {
    if (Uc002PaymentInputFields::extract(['reference'=>' ', 'notes'=>''], $keys) !== []) {
        throw new RuntimeException('Blank string not omitted');
    }
});
foreach ($keys as $key) {
    foreach ([null, false, true, 0, 1, 1.5, [], ['x']] as $bad) {
        $check("reject {$key} " . get_debug_type($bad), static function () use ($key, $bad, $keys): void {
            try {
                Uc002PaymentInputFields::extract([$key => $bad], $keys);
            } catch (InvalidArgumentException $e) {
                if ($e->getCode() === 422) return;
                throw new RuntimeException('Incorrect error code');
            }
            throw new RuntimeException('Nontext field accepted');
        });
    }
}
foreach (['reference'=>120, 'bank'=>120, 'notes'=>500, 'correlation_id'=>120] as $field => $limit) {
    $check("valid boundary length {$field}", static function () use ($field, $limit): void {
        $value = str_repeat('é', $limit);
        $out = Uc002PaymentInputFields::extract([$field => $value], [$field]);
        if (($out[$field] ?? null) !== $value) throw new RuntimeException('Unicode limit changed');
    });
    $check("reject overlong {$field} before dispatch", static function () use ($field, $limit): void {
        try {
            Uc002PaymentInputFields::extract([$field => str_repeat('é', $limit + 1)], [$field]);
        } catch (InvalidArgumentException $e) { if ($e->getCode() === 422) return; }
        throw new RuntimeException('Oversized metadata accepted');
    });
    $check("reject invalid UTF-8 {$field}", static function () use ($field): void {
        try {
            Uc002PaymentInputFields::extract([$field => "\\xC3\\x28"], [$field]);
        } catch (InvalidArgumentException $e) { if ($e->getCode() === 422) return; }
        throw new RuntimeException('Invalid UTF-8 metadata accepted');
    });
}
foreach (['reference', 'bank', 'correlation_id'] as $field) {
    $check("reject embedded control characters {$field}", static function () use ($field): void {
        foreach (["A\\nB", "A\\rB", "A\\x00B", "A\\tB"] as $value) {
            try {
                Uc002PaymentInputFields::extract([$field => $value], [$field]);
            } catch (InvalidArgumentException $e) { if ($e->getCode() === 422) continue; }
            throw new RuntimeException('Control characters accepted');
        }
    });
}
$check('notes preserve meaningful embedded newlines', static function (): void {
    $out = Uc002PaymentInputFields::extract(['notes' => "primera\\nsegona"], ['notes']);
    if ($out !== ['notes' => "primera\\nsegona"]) throw new RuntimeException('Notes changed');
});
$check('canonical workspace wires strict extraction in both builders', static function (): void {
    $workspace = file_get_contents(dirname(__DIR__) . '/SifPaymentWorkspace.php');
    if (!is_string($workspace)
        || !str_contains($workspace, "require_once __DIR__ . '/Uc002PaymentInputFields.php';")
        || substr_count($workspace, 'Uc002PaymentInputFields::extract(') < 3
        || str_contains($workspace, "trim((string) (\$input[\$source] ?? ''))")) {
        throw new RuntimeException('Canonical workspace still coerces receipt metadata');
    }
});
printf("UC002 strict receipt fields: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
