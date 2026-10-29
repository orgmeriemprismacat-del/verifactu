<?php
declare(strict_types=1);

// Pure projection regression: synthetic immutable event shapes only. The
// approval producers, constructor-injected repositories and DB are not run.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\RectificationDecisionFingerprint;

$reader = (new ReflectionClass(InvoiceQueryService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(InvoiceQueryService::class, 'correctionDecisionProjection');
$project = static fn (?array $event): ?array => $method->invoke($reader, $event);
$passed = 0;
$failed = 0;
$check = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); echo "[PASS] $name\n"; ++$passed; }
    catch (Throwable $error) { echo "[FAIL] $name: {$error->getMessage()}\n"; ++$failed; }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected projection result');
};
$event = static fn (array|string|null $changeset): array => [
    'UUID_EVENT' => '11111111-1111-4111-8111-111111111111',
    'REASON_CODE' => 'DOCUMENT_REVIEW_UNCHANGED',
    'CHANGESET_JSON' => is_array($changeset) ? json_encode($changeset, JSON_THROW_ON_ERROR) : $changeset,
    'OCCURRED_AT' => '2026-10-26 00:00:00', 'RECORDED_AT' => '2026-10-26 00:00:01',
];
$classification = ['decision' => 'RECTIFICATION', 'source_uc' => 'UC-74',
    'reason_code' => 'PRICE_CORRECTION', 'policy_version' => 'synthetic-v1',
    'invoice_type' => 'R1', 'rectification_mode' => 'DIFERENCIES'];
$correction = ['amount' => '-12.34', 'reason' => 'PRICE_CORRECTION', 'mode' => 'DIFERENCIES'];
$r = ['classification' => $classification,
    'correction' => $correction,
    'correction_fingerprint' => (new RectificationDecisionFingerprint())->calculate($correction),
    'source_fingerprint' => str_repeat('a', 64)];
$n = ['classification' => ['decision' => 'NO_FISCAL_EFFECT', 'source_uc' => 'UC-74',
    'reason_code' => 'DOCUMENT_REVIEW_UNCHANGED', 'policy_version' => 'synthetic-v1',
    'source_operation_type' => 'INVOICE_REVIEW',
    'source_operation_id' => '22222222-2222-4222-8222-222222222222'],
    'source_fingerprint' => str_repeat('a', 64),
    'business_source_fingerprint' => str_repeat('b', 64),
    'approval_evidence' => ['legal_basis' => 'PRIVATE LEGAL BASIS', 'business_facts' => 'PRIVATE BUSINESS FACTS'],
    'XML' => 'PRIVATE XML', 'PROVIDER_REF' => 'PRIVATE PROVIDER'];

$check('rectification snapshot retains exact fingerprint and read readiness', static function () use ($project,$event,$r,$same,$correction): void {
    $view = $project($event($r));
    $same(true, $view['eligible_for_uc005']);
    $same(true, $view['correction_fingerprint_valid']);
    $same(true, $view['ready_for_uc005_ui']);
    $same($correction, $view['correction']);
});
$check('correction drift cannot become executable through projection', static function () use ($project,$event,$r,$same): void {
    $r['correction']['amount'] = '-12.35';
    $view = $project($event($r));
    $same(false, $view['correction_fingerprint_valid']);
    $same(false, $view['ready_for_uc005_ui']);
});
$check('approved operation description remains in the exact rectification snapshot', static function () use ($project,$event,$r,$same): void {
    $r['correction']['operation_description'] = 'Synthetic existing classifier field';
    $r['correction_fingerprint'] = (new RectificationDecisionFingerprint())->calculate($r['correction']);
    $view = $project($event($r));
    $same(true,$view['ready_for_uc005_ui']);
    $same($r['correction']['operation_description'],$view['correction']['operation_description']);
});
$check('rectification missing snapshot remains unready', static function () use ($project,$event,$r,$same): void {
    unset($r['correction']);
    $view = $project($event($r));
    $same(null, $view['correction']);
    $same(false, $view['ready_for_uc005_ui']);
});
foreach ([null, '', str_repeat('x',64), []] as $fingerprint) {
    $check('rectification requires valid correction fingerprint '.get_debug_type($fingerprint).strlen(is_string($fingerprint)?$fingerprint:''), static function () use ($project,$event,$r,$same,$fingerprint): void {
        $r['correction_fingerprint'] = $fingerprint;
        // Wrong structured data must not be used as approval or emit warnings.
        $same(null, $project($event($r)));
    });
}
$check('no-effect projection preserves its own approved operation without a correction', static function () use ($project,$event,$n,$same): void {
    $view = $project($event($n));
    $same('NO_FISCAL_EFFECT', $view['classification']['decision']);
    $same('INVOICE_REVIEW', $view['classification']['source_operation_type']);
    $same($n['classification']['source_operation_id'], $view['classification']['source_operation_id']);
    $same(false, $view['eligible_for_uc005']);
    $same(false, $view['correction_fingerprint_valid']);
    $same(false, $view['ready_for_uc005_ui']);
    $same(null, $view['correction_fingerprint']);
    $same(null, $view['correction']);
    $same(null, $view['classification']['invoice_type']);
    $same(null, $view['classification']['rectification_mode']);
});
$check('no-effect projection does not infer execution or expose private evidence', static function () use ($project,$event,$n,$same): void {
    $view = $project($event($n));
    $same(false, array_key_exists('executed', $view));
    $same(false, array_key_exists('execution', $view));
    $same(false, str_contains(json_encode($view,JSON_THROW_ON_ERROR), 'PRIVATE'));
    $same('2026-10-26 00:00:00', $view['occurred_at']);
});
$check('forged rectification fields do not enable no-effect approval for UC005', static function () use ($project,$event,$n,$r,$same): void {
    $n['correction'] = $r['correction'];
    $n['correction_fingerprint'] = $r['correction_fingerprint'];
    $n['classification']['invoice_type'] = 'R1';
    $n['classification']['rectification_mode'] = 'DIFERENCIES';
    $view = $project($event($n));
    $same(false,$view['ready_for_uc005_ui']);
    $same(null,$view['correction']);
    $same(null,$view['classification']['invoice_type']);
});
foreach (['source_operation_type','source_operation_id','reason_code','policy_version'] as $field) {
    $check('no-effect missing '.$field.' is not fabricated', static function () use ($project,$event,$n,$same,$field): void {
        unset($n['classification'][$field]);
        $same(null,$project($event($n)));
    });
}
foreach (['source_fingerprint','business_source_fingerprint'] as $field) {
    $check('no-effect requires producer '.$field, static function () use ($project,$event,$n,$same,$field): void {
        unset($n[$field]);
        $same(null,$project($event($n)));
    });
}
$check('unrelated source UC cannot masquerade as a no-effect approval', static function () use ($project,$event,$n,$same): void {
    $n['classification']['source_uc']='CLIENT';
    $same(null,$project($event($n)));
});
foreach (['REVIEW_REQUIRED','NEW_INVOICE','ANULACIO','SUBSANACIO','',null,[]] as $decision) {
    $check('unsupported decision '.get_debug_type($decision).(is_string($decision)?$decision:'').' stays unprojected', static function () use ($project,$event,$n,$same,$decision): void {
        $n['classification']['decision']=$decision;
        $same(null,$project($event($n)));
    });
}
$check('empty and malformed immutable event data remains unavailable', static function () use ($project,$event,$same): void {
    $same(null,$project(null));
    $same(null,$project($event(null)));
    $same(null,$project($event('not json')));
});

echo "\nUC-074 typed approval reader: $passed passed, $failed failed; pure projection, no DB/producer execution\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
