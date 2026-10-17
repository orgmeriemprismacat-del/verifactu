<?php
declare(strict_types=1);

// Exact production WEB/SIF pure code; no DB, CAS, real claim, POST, invoice or flags.
require_once dirname(__DIR__) . '/inc/CourseTemporalPromotionProof.php';
require_once dirname(__DIR__) . '/inc/CourseTemporalClaimedCouponQuote.php';
require_once dirname(__DIR__) . '/inc/CourseTemporalStackedEvidence.php';
require_once dirname(__DIR__, 2) . '/sif/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/sif/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/sif/src/Repository/TemporalCourseStackedSnapshotPolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseStackedSnapshotPolicy;

$count=0;
$pass=static function(bool $ok,string $label)use(&$count):void {
    if (!$ok) throw new LogicException('FAIL '.$label);
    ++$count;
};
$deny=static function(callable $fn,string $label)use(&$count):void {
    try {$fn();} catch (RuntimeException $e) {++$count;return;}
    throw new LogicException('FAIL admitted '.$label);
};
$rule=['ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'PERCENTATGE'=>'20','PREU'=>'80.00','START_EPOCH'=>'100','END_EPOCH'=>'300'];
$original=CourseTemporalPromotionProof::fromSelectedRow(
    $rule,4,'ABC','30','OCT','100.00',200
);
$promo=[
    'kind'=>'UNIQUE','acum'=>1,'id'=>42,'code'=>'AUTUMN10',
    'row_fingerprint'=>str_repeat('a',64), 'base_price_proof'=>str_repeat('b',64),
    'base_price_id'=>4,'base_price_cents'=>10000,
    'mode'=>'PERCENT','pct'=>10,'net_cents'=>9000,
];
$temporal=[
    'IDPAG'=>'8123','ID_PREU'=>'4','TIPUS'=>'20','DESCOMPTE_ID'=>'33',
    'CURS_SCOPE'=>'ABC','MES_SCOPE'=>'OCT',
    'ENROLLMENT_COURSE_CODE'=>'ABC','ENROLLMENT_HOURS'=>'30',
    'ENROLLMENT_EDITION'=>'OCT', 'RULE_VALID_FROM_EPOCH'=>'100',
    'RULE_VALID_TO_EPOCH'=>'300','RULE_EVALUATED_AT_EPOCH'=>'200',
    'PERCENTATGE'=>'20','BASE_AMOUNT'=>'100.00',
    'DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
    'RULE_FINGERPRINT'=>$original['rule_fingerprint'],
];
foreach ([
    ['mode'=>'PERCENT','pct'=>10,'solo'=>9000,'cut'=>800,'final'=>'72.00','final_cents'=>7200],
    ['mode'=>'AMOUNT','pct'=>null,'solo'=>9500,'cut'=>500,'final'=>'75.00','final_cents'=>7500],
    ['mode'=>'FIXED','pct'=>null,'solo'=>7000,'cut'=>1000,'final'=>'70.00','final_cents'=>7000],
] as $case) {
    $validated=array_replace($promo,[
        'mode'=>$case['mode'],'pct'=>$case['pct'],'net_cents'=>$case['solo']
    ]);
    $adapter=CourseTemporalClaimedCouponQuote::fromValidatedUnique($validated,$original);
    $quote=$adapter['quote'];
    $pass($adapter['coupon_row_fingerprint']===$promo['row_fingerprint']
        && $adapter['base_tariff_proof']===$promo['base_price_proof'],
        'validated source fingerprints forwarded, not invented');
    $pass($quote['acum']===1 && $quote['existing_reduction_cents']===2000
        && $quote['promotion_reduction_cents']===$case['cut']
        && $quote['final_net_cents'] === $case['final_cents'],
        'approved sequential quote '.$case['mode']);
    $stack=CourseTemporalStackedEvidence::freeze(
        $original,$quote,$adapter['coupon_row_fingerprint'],91,8123
    );
    $fiscal=TemporalCourseStackedSnapshotPolicy::fromRows(
        $stack,$temporal,['ID'=>91,'CURS'=>'ABC','MES'=>'OCT',
            'TIPUS_DESC'=>20,'A_PAGAR'=>$case['final']],[],8123
    );
    $pass(count($fiscal['components'])===2
        && $fiscal['components'][0]['amount']==='20.00'
        && $fiscal['components'][1]['mode']===$case['mode']
        && $fiscal['stacked_composite_fingerprint']===$stack['COMPOSITE_FINGERPRINT'],
        'frozen dual WEB evidence matches SIF '.$case['mode']);
}
foreach ([
    ['name'=>'noncumulative','promo'=>['acum'=>0]],
    ['name'=>'ACUM string rather than validated integer','promo'=>['acum'=>'1']],
    ['name'=>'fixed coupon increases current temporal net','promo'=>['mode'=>'FIXED','pct'=>null,'net_cents'=>9000]],
    ['name'=>'unknown coupon ID','promo'=>['id'=>0]],
    ['name'=>'fractional percentage not an integer','promo'=>['pct'=>10.0]],
    ['name'=>'unverified holder source','promo'=>['kind'=>'MEETING']],
    ['name'=>'wrong coupon row fingerprint','promo'=>['row_fingerprint'=>'bad']],
    ['name'=>'missing tariff proof','promo'=>['base_price_proof'=>null]],
    ['name'=>'wrong course tariff ID','promo'=>['base_price_id'=>5]],
    ['name'=>'wrong course tariff cents','promo'=>['base_price_cents'=>10001]],
    ['name'=>'wrong percent price','promo'=>['net_cents'=>9100]],
    ['name'=>'invalid percent','promo'=>['pct'=>100]],
    ['name'=>'invalid coupon mode','promo'=>['mode'=>'UNKNOWN']],
    ['name'=>'unknown coupon code','promo'=>['code'=>'AUTUMN#10']],
    ['name'=>'not payable','promo'=>['net_cents'=>0]],
    ['name'=>'percent supplied for amount','promo'=>['mode'=>'AMOUNT','pct'=>10]],
    ['name'=>'price amount mismatch','temporal'=>['discount_amount'=>'19.00']],
    ['name'=>'wrong temporal source','temporal'=>['source_table'=>'promocions']],
] as $case) {
    $p=array_replace($promo,$case['promo']??[]);
    $t=array_replace($original,$case['temporal']??[]);
    $deny(static fn()=>CourseTemporalClaimedCouponQuote::fromValidatedUnique($p,$t),$case['name']);
}
echo "UC-020c validated UC020d coupon quote bridge: {$count} PASS (pure no claim/DB)\n";
