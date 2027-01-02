<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/autoload.php';
use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;
$reason = new ReflectionMethod(Controller::class, 'historicalFailureReason');
$count = 0;
foreach ([
    [new RuntimeException('COURSE_INVITATION_SIGNATURE_INVALID'), 'COURSE_INVITATION_SIGNATURE_INVALID'],
    [new RuntimeException('COURSE_INVITATION_UNAVAILABLE'), 'COURSE_INVITATION_UNAVAILABLE'],
    [new RuntimeException('PERMANENT_INVITATION_INVALID'), 'PERMANENT_INVITATION_INVALID'],
    [new ParseError('sensitive path'), 'PRIVATE_CODEC_PARSE_ERROR'],
    [new RuntimeException('HISTORICAL_KEY_OR_TOKEN_INVALID'), 'HISTORICAL_KEY_OR_TOKEN_INVALID'],
    [new RuntimeException('PAYMENT_OTP_DELIVERY_UNAVAILABLE'), 'PAYMENT_OTP_DELIVERY_UNAVAILABLE'],
    [new RuntimeException('PAYMENT_OTP_SCOPE_NOT_PAYABLE'), 'PAYMENT_OTP_SCOPE_NOT_PAYABLE'],
    [new RuntimeException('arbitrary sensitive message'), 'UNCLASSIFIED'],
    [new PDOException('arbitrary SQL message'), 'DATABASE_FAILURE'],
] as [$e,$expected]) {
    if ($reason->invoke(null,$e) !== $expected) throw new RuntimeException('Diagnostic reason mismatch');
    ++$count;
}
echo "PASS Historical OTP diagnostics: $count assertions\n";
