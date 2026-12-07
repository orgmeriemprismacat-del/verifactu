<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\FactRelationAuditPolicy;

$policy = new FactRelationAuditPolicy();
$uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$invoice = static fn (string $id, ?string $group = '45', ?string $line = '9', string $resolution = 'DIRECT'): array => [
    'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => $id,
    'FACTURA_RELACIONADA' => $group, 'ID_FACTURA_LINIA' => $line,
    'RELATION_RESOLUTION' => $resolution, 'VISIBLE_ALUMNE' => 0,
];
$web = static fn (string $id, ?string $group = '45'): array => [
    'ID' => $id, 'FACTURA_RELACIONADA' => $group,
];
$link = static fn (string $group = '45', string $state = 'VERIFIED'): array => [
    'FACTURA_RELACIONADA' => $group,
    'SIF_UUID_FACTURA' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
    'SYNC_STATE' => $state,
];
$assert = static function (bool $condition, string $case): void {
    if (!$condition) throw new RuntimeException($case);
};
$passed = 0;
$failed = 0;
$run = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try {
        $test();
        echo '[PASS] ' . $name . PHP_EOL;
        $passed++;
    } catch (Throwable $error) {
        echo '[FAIL] ' . $name . ': ' . $error->getMessage() . PHP_EOL;
        $failed++;
    }
};
$has = static fn (array $result, string $code): bool => in_array($code, $result['reason_codes'], true);
$run('grouped_invoice_is_not_a_student_permission_or_payment', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r = $policy->inspect($uuid, [$invoice('1'),$invoice('2')], [$web('1'),$web('2')], [$link()], true);
    $assert($r['status'] === 'REVIEW_REQUIRED' && !$r['individual_invoice_access_authorized'] && !$r['payment_authorized'] && !$r['ready_for_write'], 'authorization leak');
    $assert($has($r, 'NO_CONFLICT_IN_PROVIDED_SNAPSHOTS'), 'unexpected conflict');
    $assert($r['counts']['explicit_enrollment_sources'] === 2 && $r['counts']['web_document_link_rows'] === 1, 'false one-to-one');
});
$run('contradictory_legacy_group_is_detected', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1')],[$web('1','46')],[$link('46')],true);
    $assert($has($r,'SIF_WEB_GROUP_CONFLICT'),'conflict ignored');
});
$run('missing_web_row_is_not_reported_as_all_clear', static function () use ($policy,$uuid,$invoice,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1')],[],[$link()],true);
    $assert($has($r,'WEB_SOURCE_MISSING'),'missing row hidden');
});
$run('missing_projection_does_not_claim_invoice_corruption', static function () use ($policy,$uuid,$invoice,$web,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1')],[$web('1')],[],true);
    $assert($has($r,'WEB_PROJECTION_NOT_EVIDENCED') && !$r['ready_for_write'], 'missing projection cleared');
});
$run('null_line_is_uncertain_not_synthetic', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1','45',null)],[$web('1')],[$link()],true);
    $assert($has($r,'DIRECT_LINE_NOT_DETERMINED'),'inferred a line');
});
$run('resolved_rectification_origin_is_not_direct_line', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1','45',null,'RECTIFIED_ORIGIN'), ['SOURCE_TYPE'=>'RECTIFICATIVA','RELATION_TYPE'=>'RECTIFIES']],[$web('1')],[$link()],true);
    $assert(!$has($r,'DIRECT_LINE_NOT_DETERMINED') && !$has($r,'NO_EXPLICIT_ENROLLMENT_SOURCE'), 'rectification lineage lost');
});
$run('duplicated_document_group_link_is_review_required', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1')],[$web('1')],[$link(),$link()],true);
    $assert($has($r,'DUPLICATED_WEB_GROUP_DOCUMENT_LINK'),'duplicate hidden');
});
$run('incomplete_snapshot_never_reports_no_conflict', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1')],[$web('1')],[$link()],false);
    $assert($has($r,'INCOMPLETE_SNAPSHOT') && !$has($r,'NO_CONFLICT_IN_PROVIDED_SNAPSHOTS'),'false verified');
});
$run('bad_source_id_refused', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('0')],[$web('1')],[$link()],true);
    $assert($has($r,'INVALID_SIF_ENROLLMENT_ID') && !$r['ready_for_write'],'bad source accepted');
});
$run('unknown_web_link_uuid_refused', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $alien=$link();$alien['SIF_UUID_FACTURA']='ffffffff-ffff-ffff-ffff-ffffffffffff';
    $r=$policy->inspect($uuid,[$invoice('1')],[$web('1')],[$alien],true);
    $assert($has($r,'INVALID_WEB_DOCUMENT_LINK') && $has($r,'WEB_PROJECTION_NOT_EVIDENCED'),'alien link accepted');
});
$run('idempotent_review_output_deterministic', static function () use ($policy,$uuid,$invoice,$web,$link,$assert): void {
    $a=$policy->inspect($uuid,[$invoice('1')],[$web('1')],[$link()],true);
    $b=$policy->inspect($uuid,[$invoice('1')],[$web('1')],[$link()],true);
    $assert($a===$b,'non-deterministic output');
});
$run('second_ds_order_is_not_inferred_as_second_invoice', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $a=$invoice('1');$a['DS_ORDER']='ORDER-1';
    $b=$invoice('1');$b['DS_ORDER']='ORDER-2';
    $r=$policy->inspect($uuid,[$a,$b],[$web('1')],[$link()],true);
    $assert($r['counts']['explicit_enrollment_sources']===1 && !$has($r,'DUPLICATED_WEB_SOURCE'), 'payment order fabricated');
});
$run('mixed_null_and_known_sif_group_is_flagged', static function () use ($policy,$uuid,$invoice,$web,$link,$assert,$has): void {
    $r=$policy->inspect($uuid,[$invoice('1',null),$invoice('1','45')],[$web('1')],[$link()],true);
    $assert($has($r,'MIXED_SIF_GROUP_EVIDENCE'),'mixed group evidence silently collapsed');
    $r2=$policy->inspect($uuid,[$invoice('1','45'),$invoice('1',null)],[$web('1')],[$link()],true);
    $assert($has($r2,'MIXED_SIF_GROUP_EVIDENCE'),'order-sensitive detection');
});
echo json_encode(['suite'=>'UC044_RELATIONS_NO_DB', 'passed'=>$passed, 'failed'=>$failed, 'mysql_executed'=>false], JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===0 && $passed>0 ? 0 : 1);
