<?php

declare(strict_types=1);

// Synthetic UC-011 R candidate classifier; never imports or accepts fiscal linkage.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalRectificationCandidateIndex;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
$index = new HistoricalRectificationCandidateIndex();
$ordinary = [
    'id'=>10,'tipus'=>'A','entitat'=>'Asso',
    'factura_relacionada'=>800,'num'=>'A2024/10',
];
$rectification = [
    'id'=>11,'tipus'=>'R','entitat'=>'Asso',
    'factura_relacionada'=>800,'num'=>'R2024/5','cif'=>'DO-NOT-LEAK',
];
$sif = [
    'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','RELATION_TYPE'=>'HISTORIC_LINK',
    'SOURCE_ID'=>10,'UUID_FACTURA'=>'11111111-2222-3333-4444-555555555555',
    'NUM_VISIBLE'=>'A2024/10', 'TIPUS_SERIE'=>'A',
    'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
];
$passed = 0;
$failed = 0;
$run = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); $passed++; echo "[PASS] {$name}\n"; }
    catch (Throwable $e) { $failed++; echo "[FAIL] {$name}: " . get_class($e) . "\n"; }
};
$assert = static function (array $parents, array $invoices, string $expected) use ($index): void {
    $result = $index->inspect($invoices, $parents);
    $item = $result['items'][0] ?? [];
    if (($item['status'] ?? '') !== $expected
        || $result['ready_for_import'] !== false
        || ($item['import_authorized'] ?? null) !== false
        || ($item['mode'] ?? null) !== null
        || ($item['reason'] ?? null) !== null) {
        throw new RuntimeException('Rectification candidate must remain review-only');
    }
};
$run('single-original-review', static fn () => $assert([$sif], [$ordinary, $rectification], 'SINGLE_ORIGINAL_CANDIDATE_REVIEW'));
$run('original-not-in-sif', static fn () => $assert([], [$ordinary, $rectification], 'ORIGINAL_NOT_LINKED_IN_SIF'));
$run('multiple-possible-originals', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $second = $ordinary; $second['id'] = 20;
    $assert([$sif], [$ordinary, $second, $rectification], 'MULTIPLE_ORIGINAL_CANDIDATES');
});
$run('no-original', static fn () => $assert([$sif], [$rectification], 'NO_ORIGINAL_CANDIDATE'));
$run('out-of-scope-issuer', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $external = $rectification; $external['entitat'] = 'SL';
    $assert([$sif], [$ordinary, $external], 'ISSUER_OUT_OF_SCOPE_REVIEW');
});
$run('missing-issuer-cannot-be-assumed-association', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $unknown = $rectification; $unknown['entitat'] = '';
    $assert([$sif], [$ordinary, $unknown], 'ISSUER_IDENTITY_MISSING_REVIEW');
});
$run('already-migrated-by-id', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $existing = $sif; $existing['SOURCE_ID'] = 11;
    $existing['TIPUS_SERIE'] = 'R'; $existing['NUM_VISIBLE'] = 'R2024/5';
    $existing['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $assert([$sif, $existing], [$ordinary, $rectification], 'ALREADY_LINKED_BY_SOURCE_ID');
});
$run('parent-d-alias-review-required', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $d=$sif; $d['TIPUS_SERIE']='D'; $d['NUM_VISIBLE']='D2024/1';
    $assert([$d], [$ordinary, $rectification], 'SINGLE_D_ARCHIVE_CANDIDATE_REVIEW');
});
$run('parent-not-historical-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $invalid=$sif; $invalid['ESTAT_AEAT']='PENDING';
    $assert([$invalid], [$ordinary, $rectification], 'ORIGINAL_SIF_CLASSIFICATION_REVIEW');
});
$run('parent-missing-sif-header-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $invalid=$sif; $invalid['ESTAT_FACTURA']=null;
    $assert([$invalid], [$ordinary, $rectification], 'ORIGINAL_SIF_CLASSIFICATION_REVIEW');
});
$run('parent-unapproved-sif-series-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $invalid=$sif; $invalid['TIPUS_SERIE']='R';
    $assert([$invalid], [$ordinary, $rectification], 'ORIGINAL_SIF_SERIES_REVIEW');
});
$run('parent-duplicated-origin-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $assert([$sif, $sif], [$ordinary, $rectification], 'AMBIGUOUS_ORIGINAL_IDENTITY');
});
$run('noncanonical-parent-origin-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $invalid=$sif; $invalid['SOURCE_TYPE']='historic_web_factures';
    $assert([$invalid], [$ordinary, $rectification], 'ORIGINAL_NONCANONICAL_SOURCE_REVIEW');
});
$run('noncanonical-parent-relation-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $invalid=$sif; $invalid['RELATION_TYPE']='historic_link';
    $assert([$invalid], [$ordinary, $rectification], 'ORIGINAL_NONCANONICAL_SOURCE_REVIEW');
});
$run('noncanonical-rectification-origin-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $invalid=$sif; $invalid['SOURCE_ID']=11; $invalid['RELATION_TYPE']='historic_link';
    $assert([$sif, $invalid], [$ordinary, $rectification], 'RECTIFICATION_NONCANONICAL_SOURCE_REVIEW');
});
$run('duplicate-rectification-origin-blocked', static function () use ($ordinary, $rectification, $sif, $assert): void {
    $present=$sif; $present['SOURCE_ID']=11;
    $assert([$sif, $present, $present], [$ordinary, $rectification],
        'RECTIFICATION_DUPLICATE_SIF_ORIGIN_REVIEW');
});
$run('duplicate-R-IDs-block-exclusive-pagination', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $copy = $rectification;
    $third = $rectification; $third['id'] = 12;
    $report = $index->inspect([$ordinary,$rectification,$copy,$third],[$sif],0,1);
    if ($report['pagination_safe'] !== false
        || $report['next_after_id'] !== null
        || $report['pagination_issue'] !== 'INVALID_OR_DUPLICATE_R_SOURCE_ID'
        || $report['ready_for_import'] !== false) {
        throw new RuntimeException('Duplicate source ID silently paginated');
    }
});
$run('invalid-R-source-ID-blocks-cursor', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $bad = $rectification; $bad['id'] = null;
    $report = $index->inspect([$ordinary,$bad,$rectification],[$sif],0,1);
    if ($report['pagination_safe'] !== false
        || $report['next_after_id'] !== null
        || $report['ready_for_import'] !== false) {
        throw new RuntimeException('Invalid source ID silently paginated');
    }
});
$run('already-linked-R-with-two-originals-kept-in-review', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child = $sif; $child['SOURCE_ID'] = 11;
    $child['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $child['NUM_VISIBLE'] = 'R2024/5'; $child['TIPUS_SERIE'] = 'R';
    $other = $sif; $other['SOURCE_ID'] = 20;
    $other['UUID_FACTURA'] = '33333333-4444-5555-6666-777777777777';
    $other['NUM_VISIBLE'] = 'A2024/20';
    $links = [
        ['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
         'UUID_FACTURA_RECTIFICADA'=>$sif['UUID_FACTURA'],
         'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'],
        ['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
         'UUID_FACTURA_RECTIFICADA'=>$other['UUID_FACTURA'],
         'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'],
    ];
    $r = $index->inspect([$ordinary,$rectification],[$sif,$other,$child],0,100,$links);
    if ($r['items'][0]['status'] !== 'LINKED_R_MULTIPLE_ORIGINALS_REVIEW'
        || $r['existing_lineage_rows'] !== 2 || $r['existing_lineage_checked'] !== true
        || $r['ready_for_import'] !== false || $r['items'][0]['import_authorized'] !== false) {
        throw new RuntimeException('Multi-parent fiscal lineage was collapsed');
    }
});
$run('existing-R-without-lineage-must-review', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child = $sif; $child['SOURCE_ID'] = 11;
    $child['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $r = $index->inspect([$ordinary,$rectification],[$sif,$child],0,100,[]);
    if ($r['items'][0]['status'] !== 'LINKED_R_WITHOUT_RECTIFICATION_LINEAGE_REVIEW'
        || $r['ready_for_import'] !== false) {
        throw new RuntimeException('Missing linkage accepted');
    }
});
$run('existing-R-with-duplicate-parent-must-review', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child = $sif; $child['SOURCE_ID'] = 11;
    $child['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $link=['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
           'UUID_FACTURA_RECTIFICADA'=>$sif['UUID_FACTURA'],
           'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'];
    $r = $index->inspect([$ordinary,$rectification],[$sif,$child],0,100,[$link,$link]);
    if ($r['items'][0]['status'] !== 'LINKED_R_DUPLICATE_PARENT_REVIEW') {
        throw new RuntimeException('Duplicated parent relation accepted');
    }
});
$run('existing-R-with-orphan-parent-must-review', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child = $sif; $child['SOURCE_ID'] = 11;
    $child['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $link=['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
           'UUID_FACTURA_RECTIFICADA'=>'33333333-4444-5555-6666-777777777777',
           'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'];
    $r = $index->inspect([$ordinary,$rectification],[$sif,$child],0,100,[$link]);
    if ($r['items'][0]['status'] !== 'LINKED_R_ORPHAN_OR_SELF_PARENT_REVIEW') {
        throw new RuntimeException('Orphan R original accepted');
    }
});
$run('existing-R-with-conflicting-modes-must-review', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child = $sif; $child['SOURCE_ID'] = 11;
    $child['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $parent2 = $sif; $parent2['SOURCE_ID'] = 20;
    $parent2['UUID_FACTURA'] = '33333333-4444-5555-6666-777777777777';
    $a=['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
        'UUID_FACTURA_RECTIFICADA'=>$sif['UUID_FACTURA'],
        'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'];
    $b=$a; $b['UUID_FACTURA_RECTIFICADA']=$parent2['UUID_FACTURA'];
    $b['MODE_RECTIFICACIO']='SUBSTITUCIO';
    $r = $index->inspect([$ordinary,$rectification],[$sif,$parent2,$child],0,100,[$a,$b]);
    if ($r['items'][0]['status'] !== 'LINKED_R_MODE_INCONSISTENT_REVIEW') {
        throw new RuntimeException('Conflicting R modes accepted');
    }
});
$run('linked-R-with-incorrect-SIF-series-quarantined', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child = $sif; $child['SOURCE_ID']=11;
    $child['UUID_FACTURA']='22222222-3333-4444-5555-666666666666';
    $r=$index->inspect([$ordinary,$rectification],[$sif,$child]);
    if ($r['items'][0]['status']!=='LINKED_R_INVOICE_CLASSIFICATION_REVIEW'
        || $r['ready_for_import']!==false) {
        throw new RuntimeException('Ordinary SIF invoice incorrectly treated as historical R');
    }
});
$run('linked-R-with-incorrect-SIF-parent-tax-state-quarantined', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child=$sif; $child['SOURCE_ID']=11;
    $child['UUID_FACTURA']='22222222-3333-4444-5555-666666666666';
    $child['TIPUS_SERIE']='R'; $child['NUM_VISIBLE']='R2024/5';
    $parent=$sif; $parent['ESTAT_AEAT']='PENDING';
    $link=['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
        'UUID_FACTURA_RECTIFICADA'=>$parent['UUID_FACTURA'],
        'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'];
    $r=$index->inspect([$ordinary,$rectification],[$parent,$child],0,100,[$link]);
    if ($r['items'][0]['status']!=='LINKED_R_PARENT_CLASSIFICATION_REVIEW'
        || $r['ready_for_import']!==false) {
        throw new RuntimeException('Nonhistorical R parent passed review');
    }
});
$run('linked-R-with-D-archive-parent-requires-approval', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $child=$sif; $child['SOURCE_ID']=11;
    $child['UUID_FACTURA']='22222222-3333-4444-5555-666666666666';
    $child['TIPUS_SERIE']='R'; $child['NUM_VISIBLE']='R2024/5';
    $parent=$sif; $parent['TIPUS_SERIE']='D'; $parent['NUM_VISIBLE']='D2024/1';
    $link=['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
        'UUID_FACTURA_RECTIFICADA'=>$parent['UUID_FACTURA'],
        'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'];
    $r=$index->inspect([$ordinary,$rectification],[$parent,$child],0,100,[$link]);
    if ($r['items'][0]['status']!=='LINKED_R_D_ARCHIVE_PARENT_REVIEW'
        || $r['ready_for_import']!==false) {
        throw new RuntimeException('D-archive parent assumed approved');
    }
});
$run('unmatched-SIF-R-lineage-rows-are-counted', static function () use (
    $index, $ordinary, $rectification, $sif
): void {
    $unknownLink=['UUID_FACTURA_RECTIFICATIVA'=>'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'UUID_FACTURA_RECTIFICADA'=>$sif['UUID_FACTURA'],
        'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW'];
    $report=$index->inspect([$ordinary,$rectification],[$sif],0,100,[$unknownLink]);
    if ($report['lineage_without_historical_origin_rows']!==1
        || $report['ready_for_import']!==false
        || $report['existing_lineage_checked']!==true) {
        throw new RuntimeException('Orphan SIF rectification row silently ignored');
    }
});
$run('no-personal-fields-in-output', static function () use ($index, $ordinary, $rectification, $sif): void {
    $output = json_encode($index->inspect([$ordinary, $rectification], [$sif]), JSON_THROW_ON_ERROR);
    if (str_contains($output, 'DO-NOT-LEAK')) throw new RuntimeException('Personal fields leaked');
});
$run('pagination-still-review-only', static function () use ($index, $ordinary, $rectification, $sif): void {
    $second = $rectification; $second['id'] = 12;
    $first = $index->inspect([$ordinary,$rectification,$second],[$sif],0,1);
    if ($first['returned']!==1 || $first['next_after_id']!==11 || $first['has_more']!==true
        || $first['pagination_safe']!==true) {
        throw new RuntimeException('Bad page one');
    }
    $next = $index->inspect([$ordinary,$rectification,$second],[$sif],11,1);
    if ($next['returned']!==1 || $next['next_after_id']!==12
        || ($next['items'][0]['import_authorized']??null)!==false) {
        throw new RuntimeException('Bad page two');
    }
});
echo json_encode(['suite'=>'uc011-rectification-candidates','passed'=>$passed,'failed'=>$failed,
    'real_db'=>'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($failed===0 ? 0 : 1);
