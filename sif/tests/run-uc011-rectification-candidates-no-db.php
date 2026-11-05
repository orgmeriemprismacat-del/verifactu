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
    $child['NUM_VISIBLE'] = 'R2024/5'; $child['TIPUS_SERIE'] = 'R';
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
    $child['NUM_VISIBLE'] = 'R2024/5'; $child['TIPUS_SERIE'] = 'R';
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
    $child['NUM_VISIBLE'] = 'R2024/5'; $child['TIPUS_SERIE'] = 'R';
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
    $child['NUM_VISIBLE'] = 'R2024/5'; $child['TIPUS_SERIE'] = 'R';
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

// Regression: an existing-lineage scalar must never replace candidate array|null.
$linkedFixture = static function () use ($ordinary, $rectification, $sif): array {
    $child = $sif; $child['SOURCE_ID'] = 11;
    $child['UUID_FACTURA'] = '22222222-3333-4444-5555-666666666666';
    $child['NUM_VISIBLE'] = 'R2024/5'; $child['TIPUS_SERIE'] = 'R';
    $other = $sif; $other['SOURCE_ID'] = 20;
    $other['UUID_FACTURA'] = '33333333-4444-5555-6666-777777777777';
    $other['NUM_VISIBLE'] = 'A2024/20';
    $links = [
        ['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
         'UUID_FACTURA_RECTIFICADA'=>$sif['UUID_FACTURA'],
         'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'PRIVATE_REASON_NOT_FOR_OUTPUT'],
        ['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
         'UUID_FACTURA_RECTIFICADA'=>$other['UUID_FACTURA'],
         'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'PRIVATE_REASON_NOT_FOR_OUTPUT'],
    ];
    return [[$ordinary,$rectification],[$sif,$other,$child],$links];
};
$assertCandidateShape = static function (array $report, ?string $expectedStatus = null): void {
    foreach ($report['items'] as $item) {
        if (array_keys($item) !== [
                'legacy_rectification_id','candidate','status','mode','reason','import_authorized'
            ] || (!is_array($item['candidate']) && $item['candidate'] !== null)
            || $item['mode'] !== null || $item['reason'] !== null
            || $item['import_authorized'] !== false || $report['ready_for_import'] !== false
            || ($expectedStatus !== null && $item['status'] !== $expectedStatus)) {
            throw new RuntimeException('Candidate shape or review-only contract changed');
        }
    }
    if (str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'PRIVATE_REASON_NOT_FOR_OUTPUT')) {
        throw new RuntimeException('Private lineage reason leaked');
    }
};
$run('linked-single-parent-does-not-become-a-scalar-candidate', static function () use (
    $index, $linkedFixture, $assertCandidateShape
): void {
    [$invoices,$origins,$links] = $linkedFixture();
    $report = $index->inspect($invoices,$origins,0,100,[$links[0]]);
    $assertCandidateShape($report,'ALREADY_LINKED_BY_SOURCE_ID');
    if ($report['items'][0]['candidate'] !== null || $report['existing_lineage_rows'] !== 1) {
        throw new RuntimeException('Existing link was presented as a candidate');
    }
});
$run('multiple-parent-order-does-not-select-an-arbitrary-last-parent', static function () use (
    $index, $linkedFixture, $assertCandidateShape
): void {
    [$invoices,$origins,$links] = $linkedFixture();
    $before = [$invoices,$origins,$links];
    $forward = $index->inspect($invoices,$origins,0,100,$links);
    $backward = $index->inspect($invoices,$origins,0,100,array_reverse($links));
    $assertCandidateShape($forward,'LINKED_R_MULTIPLE_ORIGINALS_REVIEW');
    $assertCandidateShape($backward,'LINKED_R_MULTIPLE_ORIGINALS_REVIEW');
    if ($forward !== $backward || $forward['items'][0]['candidate'] !== null
        || $forward['existing_lineage_rows'] !== 2 || [$invoices,$origins,$links] !== $before) {
        throw new RuntimeException('Multiple parents were collapsed, changed or order-dependent');
    }
});
$run('duplicate-or-orphan-parent-never-exposes-a-scalar-candidate', static function () use (
    $index, $linkedFixture, $assertCandidateShape
): void {
    [$invoices,$origins,$links] = $linkedFixture();
    $duplicate = $index->inspect($invoices,$origins,0,100,[$links[0],$links[0]]);
    $assertCandidateShape($duplicate,'LINKED_R_DUPLICATE_PARENT_REVIEW');
    $orphan = $links[0]; $orphan['UUID_FACTURA_RECTIFICADA'] = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    $missing = $index->inspect($invoices,$origins,0,100,[$orphan]);
    $assertCandidateShape($missing,'LINKED_R_ORPHAN_OR_SELF_PARENT_REVIEW');
    if ($duplicate['existing_lineage_rows'] !== 2 || $missing['existing_lineage_rows'] !== 1
        || $duplicate['items'][0]['candidate'] !== null || $missing['items'][0]['candidate'] !== null) {
        throw new RuntimeException('Invalid existing lineage lost its review-only representation');
    }
});
$run('unlinked-source-retains-the-original-array-candidate-contract', static function () use (
    $index, $ordinary, $rectification, $sif, $assertCandidateShape
): void {
    $without = $index->inspect([$ordinary,$rectification],[$sif]);
    $withEmpty = $index->inspect([$ordinary,$rectification],[$sif],0,100,[]);
    $assertCandidateShape($without,'SINGLE_ORIGINAL_CANDIDATE_REVIEW');
    $assertCandidateShape($withEmpty,'SINGLE_ORIGINAL_CANDIDATE_REVIEW');
    if ($without['items'] !== $withEmpty['items']
        || $without['items'][0]['candidate'] !== [
            'legacy_source_id'=>10,
            'sif_uuid_factura'=>$sif['UUID_FACTURA'],
            'sif_num_visible'=>$sif['NUM_VISIBLE'],
        ]) {
        throw new RuntimeException('Original unlinked candidate information changed');
    }
});
$run('complete-145-link-synthetic-cohort-retains-143-children-and-two-multiplicities', static function () use (
    $index, $ordinary, $rectification, $sif, $assertCandidateShape
): void {
    $invoices=[]; $origins=[]; $links=[];
    $uuid = static fn (int $id): string => sprintf('%08x-0000-4000-8000-%012x',$id,$id);
    for ($i=1; $i<=143; $i++) {
        $a=$ordinary; $a['id']=$i; $a['factura_relacionada']=$i; $a['num']='A2024/'.$i;
        $r=$rectification; $r['id']=1000+$i; $r['factura_relacionada']=$i; $r['num']='R2024/'.$i;
        $parent=$sif; $parent['SOURCE_ID']=$i; $parent['UUID_FACTURA']=$uuid($i); $parent['NUM_VISIBLE']=$a['num'];
        $child=$sif; $child['SOURCE_ID']=1000+$i; $child['UUID_FACTURA']=$uuid(1000+$i);
        $child['NUM_VISIBLE']=$r['num']; $child['TIPUS_SERIE']='R';
        array_push($invoices,$a,$r); array_push($origins,$parent,$child);
        $link=['UUID_FACTURA_RECTIFICATIVA'=>$child['UUID_FACTURA'],
            'UUID_FACTURA_RECTIFICADA'=>$parent['UUID_FACTURA'],
            'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'PRIVATE_REASON_NOT_FOR_OUTPUT'];
        $links[]=$link;
        if ($i<=2) {
            $extra=$sif; $extra['SOURCE_ID']=2000+$i; $extra['UUID_FACTURA']=$uuid(2000+$i);
            $extra['NUM_VISIBLE']='A2024/'.(2000+$i); $origins[]=$extra;
            $link['UUID_FACTURA_RECTIFICADA']=$extra['UUID_FACTURA']; $links[]=$link;
        }
    }
    $before=[$invoices,$origins,$links];
    $report=$index->inspect($invoices,$origins,0,500,$links);
    $reverse=$index->inspect($invoices,$origins,0,500,array_reverse($links));
    $assertCandidateShape($report); $assertCandidateShape($reverse);
    if ($report !== $reverse || $report['returned'] !== 143 || $report['existing_lineage_rows'] !== 145
        || $report['invalid_lineage_rows'] !== 0 || $report['lineage_without_historical_origin_rows'] !== 0
        || $report['status_counts'] !== [
            'ALREADY_LINKED_BY_SOURCE_ID'=>141,'LINKED_R_MULTIPLE_ORIGINALS_REVIEW'=>2
        ] || array_filter($report['items'],static fn (array $item): bool => $item['candidate'] !== null) !== []
        || [$invoices,$origins,$links] !== $before) {
        throw new RuntimeException('Full existing lineage cohort changed, collapsed or approved');
    }
});
$run('old-four-argument-linked-review-diagnostic-shape-is-preserved', static function () use (
    $index, $linkedFixture, $assertCandidateShape
): void {
    [$invoices,$origins,$links]=$linkedFixture();
    $old=$index->inspect($invoices,$origins,0,100);
    $new=$index->inspect($invoices,$origins,0,100,[$links[0]]);
    $assertCandidateShape($old,'ALREADY_LINKED_BY_SOURCE_ID');
    $assertCandidateShape($new,'ALREADY_LINKED_BY_SOURCE_ID');
    if (array_keys($old)!==array_keys($new) || $old['items']!==$new['items']) {
        throw new RuntimeException('Additive existing lineage replaced the original public diagnostic shape');
    }
});
echo json_encode(['suite'=>'uc011-rectification-candidates','passed'=>$passed,'failed'=>$failed,
    'real_db'=>'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($failed===0 ? 0 : 1);
