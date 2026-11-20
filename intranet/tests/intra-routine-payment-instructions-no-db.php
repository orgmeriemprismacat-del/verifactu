<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/IntranetRoutinePaymentInstructions.php';
putenv('SIF_ENV=development');

$pending = [
    'source'=>'WEB_INSCRIPCIONS','status'=>'PENDING',
    'payment_instructions_allowed'=>true,'amount_due'=>'60.00',
];
$covered = [
    'source'=>'WEB_INSCRIPCIONS','status'=>'COVERED',
    'payment_instructions_allowed'=>false,'amount_due'=>'0.00',
];
$review = [
    'source'=>'WEB_INSCRIPCIONS','status'=>'REVIEW',
    'payment_instructions_allowed'=>false,'amount_due'=>null,
];
$link='https://pay-dev.prisma.cat/confirmacio/t.token?a=1&b=2';
$templateBody='<p>Bon dia, recorda el curs.</p>';

$checks=0;
$assert = static function(bool $condition, string $name) use (&$checks): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $name . PHP_EOL);
        exit(1);
    }
    $checks++;
    echo 'PASS: ' . $name . PHP_EOL;
};
$expectFailure = static function(callable $call, string $name) use ($assert): void {
    try { $call(); } catch (RuntimeException $error) {
        $assert(in_array((int)$error->getCode(), [409,422,503], true), $name);
        return;
    }
    $assert(false, $name);
};
$assert(IntranetRoutinePaymentInstructions::append($templateBody, $covered, null, '', '', '') === $templateBody,
    'covered payment keeps the original message unchanged');
$final = IntranetRoutinePaymentInstructions::append($templateBody, $pending, $link,
    '<Curs & Pràctica>', 'ABC', '11');
$assert(str_contains($final, $templateBody), 'original message preserved');
$assert(str_contains($final, '60.00'), 'commercial balance included');
$assert(str_contains($final, 'TARGETA'), 'card option from existing template');
$assert(str_contains($final, 'TRANSFERÈNCIA'), 'bank transfer option from existing template');
$assert(str_contains($final, 'pay-dev.prisma.cat/confirmacio/t.token?a=1&amp;b=2'),
    'checkout URL correctly HTML-escaped');
$assert(str_contains($final, '&lt;Curs &amp; Pràctica&gt;'), 'course title escaped');
$assert(!str_contains($final, '[URL_PAGAMENT]') && !str_contains($final, '[TITOL]'),
    'template placeholders resolved');
$assert(str_contains($final, "rel='noopener noreferrer'"), 'link has safe rel');
$assert(substr_count($final, '<!-- PRISMA_ROUTINE_PAYMENT_BLOCK -->') === 1,
    'exactly one payment section marker');

$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$review,$link,'Títol','ABC','11'),
    'review cannot render payment instructions');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$pending,null,'Títol','ABC','11'),
    'no link cannot render a clickable payment block');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$pending,'https://pay.prisma.cat/t',
    'Títol','ABC','11'), 'production checkout rejected in DEV');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$pending,'http://pay-dev.prisma.cat/t',
    'Títol','ABC','11'), 'insecure scheme denied');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$pending,'https://x@pay-dev.prisma.cat/t',
    'Títol','ABC','11'), 'userinfo denied');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$pending,'https://pay-dev.prisma.cat/t#fragment',
    'Títol','ABC','11'), 'URL fragment denied');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$pending,'https://pay-dev.prisma.cat/t',
    'Títol','ABC<script>','11'), 'unsafe course code denied');
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($final,$pending,$link,
    'Títol','ABC','11'), 'duplicate section denied');

$badSource=$pending; $badSource['source']='SIF_LEDGER';
$expectFailure(static fn()=>IntranetRoutinePaymentInstructions::append($templateBody,$badSource,$link,
    'Títol','ABC','11'), 'SIF payload not used as WEB reminder decision');
$assert($checks===19, 'nineteen concrete rendering and denial checks');
