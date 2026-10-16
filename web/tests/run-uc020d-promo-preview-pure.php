<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/CoursePromotionPreviewPolicy.php';

$now = new DateTimeImmutable('2026-10-16 10:00:00', new DateTimeZone('Europe/Madrid'));
$row = [
    'CODI_DESCOMPTE' => 'PRISMA10',
    'DNI' => '00000000T', // synthetic-only test identity
    'MES' => '10', 'CURS' => '30', 'PERCENTATGE' => 10, 'USED' => 0,
    'DATAI' => '2026-10-01 00:00:00', 'DATAF' => '2026-10-30 23:59:59',
    'TIPUS_CALC' => 0, 'PREU' => '0.00', 'PREU_FIX' => '0.00', 'ACUM' => 0,
];
$testCount = 0;
$preview = static function (array $promotion, string $document = '00000000T', string $code = 'PRISMA10',
                           string $course = 'ABC', string $hours = '30', string $edition = '10') use ($now): string {
    return CoursePromotionPreviewPolicy::response($promotion, $code, $course, $hours, $edition, $document, $now);
};
$assert = static function (bool $condition, string $name) use (&$testCount): void {
    if (!$condition) {
        throw new RuntimeException("FAIL {$name}");
    }
    ++$testCount;
};
$valid = $preview($row);
$assert($valid === '1|1|0||10|30|10|0|0.00|0.00|0', 'valid_private_coupon');
$assert(!str_contains($valid, '00000000T'), 'no_holder_document_in_response');
$assert($preview($row, '') === '0', 'missing_holder_rejected');
$assert($preview($row, '11111111H') === '0', 'different_holder_rejected');
$assert($preview($row, '00000000t') === $valid, 'case_insensitive_holder');
$public = $row;
$public['DNI'] = '';
$assert($preview($public, '') === $valid, 'public_code_without_holder');
$used = $row;
$used['USED'] = 1;
$assert($preview($used) === '0', 'already_used_rejected');
$accum = $row;
$accum['ACUM'] = 1;
$assert($preview($accum) === '0', 'unsupported_accumulation_rejected');
$assert($preview($row, '00000000T', 'OTHER') === '0', 'different_code_rejected');
$assert($preview($row, '00000000T', 'prisma10') === $valid, 'case_insensitive_code');
$assert($preview($row, '00000000T', 'PRISMA10', 'ABC', '40') === '0', 'wrong_course_scope');
$assert($preview($row, '00000000T', 'PRISMA10', 'ABC', '30', '11') === '0', 'wrong_edition_scope');
$expired = $row;
$expired['DATAF'] = '2026-10-15 23:59:59';
$assert($preview($expired) === '0', 'expired_rejected');
$future = $row;
$future['DATAI'] = '2026-10-17 00:00:00';
$assert($preview($future) === '0', 'not_started_rejected');
$badDate = $row;
$badDate['DATAI'] = '2026-02-30 00:00:00';
$assert($preview($badDate) === '0', 'invalid_date_rejected');
$badPct = $row;
$badPct['PERCENTATGE'] = 102;
$assert($preview($badPct) === '0', 'invalid_percent_rejected');
$badAmount = $row;
$badAmount['TIPUS_CALC'] = 1;
$badAmount['PREU'] = '99.999';
$assert($preview($badAmount) === '0', 'invalid_money_rejected');
$assert($preview($row, '00000000T', 'MACABODETITULAR#secret') === '0', 'unsupported_code_shape_fail_closed');

fwrite(STDOUT, "UC020dCouponPreviewPure: {$testCount} PASS\n");
