<?php

declare(strict_types=1);

/** Pure AEAT/PDF mail release logic: no PDO, SMTP, Redsys or AEAT network. */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatInvoiceDeliveryGate as Gate;

$ready = [
    'INVOICE_STATUS' => 'ISSUED', 'INVOICE_AEAT' => 'ACCEPTED',
    'RECORD_TYPE' => 'ALTA', 'RECORD_AEAT' => 'ACCEPTED',
    'RECORD_ORDER' => 12, 'QUEUE_ORDER' => '12', 'QUEUE_STATUS' => 'SENT',
    'RECORD_SENT_AT' => '2026-11-10 10:01:00', 'QUEUE_SENT_AT' => '2026-11-10 10:01:00',
    'RECORD_RESPONSE' => '{"estado_registro":"Correcto","requires_review":false,"duplicate":false,"response_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}',
];
$cases = [
    ['clean ALTA', [], true, 'AEAT_ACCEPTED'],
    ['pending invoice', ['INVOICE_AEAT'=>'PENDING'], false, 'AEAT_PENDING'],
    ['pending queue', ['QUEUE_STATUS'=>'PENDING'], false, 'AEAT_PENDING'],
    ['pending record', ['RECORD_AEAT'=>'PENDING'], false, 'AEAT_PENDING'],
    ['accepted with errors', ['INVOICE_AEAT'=>'ACCEPTED_WITH_ERRORS'], false, 'AEAT_REVIEW'],
    ['review queue', ['QUEUE_STATUS'=>'REVIEW'], false, 'AEAT_REVIEW'],
    ['rejected invoice', ['INVOICE_AEAT'=>'REJECTED'], false, 'AEAT_INCIDENT'],
    ['dead letter', ['QUEUE_STATUS'=>'DEAD_LETTER'], false, 'AEAT_INCIDENT'],
    ['wrong fiscal order', ['QUEUE_ORDER'=>'13'], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['wrong record type', ['RECORD_TYPE'=>'SUBSANACION'], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['missing sent date', ['RECORD_SENT_AT'=>null], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['missing response', ['RECORD_RESPONSE'=>null], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['malformed response', ['RECORD_RESPONSE'=>'{'], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['duplicate acceptance', ['RECORD_RESPONSE'=>'{"estado_registro":"Correcto","duplicate":true,"requires_review":false,"response_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}'], false, 'AEAT_REVIEW'],
    ['review required', ['RECORD_RESPONSE'=>'{"estado_registro":"Correcto","duplicate":false,"requires_review":true,"response_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}'], false, 'AEAT_REVIEW'],
    ['not issued', ['INVOICE_STATUS'=>'DRAFT'], false, 'INVOICE_NOT_ISSUED'],
    ['missing correct AEAT line', ['RECORD_RESPONSE'=>'{"requires_review":false,"duplicate":false,"response_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}'], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['incorrect AEAT line', ['RECORD_RESPONSE'=>'{"estado_registro":"Incorrecto","requires_review":false,"duplicate":false,"response_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}'], false, 'AEAT_EVIDENCE_MISMATCH'],
    ['missing response proof', ['RECORD_RESPONSE'=>'{"estado_registro":"Correcto","requires_review":false,"duplicate":false}'], false, 'AEAT_EVIDENCE_MISMATCH'],
];
$passed = 0;
foreach ($cases as [$label, $change, $expectedReady, $reason]) {
    $actual = Gate::classify(array_replace($ready, $change));
    if ($actual !== ['ready'=>$expectedReady, 'reason'=>$reason]) {
        fwrite(STDERR, "FAIL {$label}: " . json_encode($actual) . "\n");
        exit(1);
    }
    ++$passed;
    echo "PASS {$label}\n";
}
echo "UC-049 AEAT invoice delivery: {$passed} pure cases PASS, 0 FAIL (no network)\n";
