<?php

declare(strict_types=1);

/** Static fail-closed contract; no credentials, BD, network or PHP DOM needed. */
$root = dirname(__DIR__);
$get = static function (string $path) use ($root): string {
    $data = file_get_contents($root . '/' . $path);
    if (!is_string($data)) {
        throw new RuntimeException('Missing candidate batch source.');
    }
    return $data;
};
$checks = 0;
$check = static function (bool $okay, string $label) use (&$checks): void {
    if (!$okay) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$policy = $get('src/Aeat/BatchTwentyPolicy.php');
$xml = $get('src/Aeat/BatchXmlCodec.php');
$parser = $get('src/Aeat/BatchResponseParser.php');
$transport = $get('src/Aeat/BatchSoapTransport.php');
$worker = $get('src/Aeat/BatchSerialWorker.php');
$launcher = $get('scripts/run-aeat-batch20.php');
$wrapper = $get('scripts/comvive-aeat-batch20.php');
$legacy = $get('scripts/run-aeat-worker.php');
$queue = $get('src/Repository/FiscalQueueRepository.php');
$head = $get('src/Repository/FiscalQueueSchedulingHead.php');
$attempt = $get('src/Repository/AeatSubmissionAttemptRepository.php');
$recorder = $get('src/Service/PostPaymentCronResultRecorder.php');
$manifest = json_decode($get('config/pay-domain-deployment.json'), true);

$check(str_contains($policy, 'public const TARGET = 20')
    && str_contains($policy, 'strictly increasing')
    && str_contains($policy, 'duplicate invoice operation'), 'batch capacity/FIFO');
$check(str_contains($xml, "validate(\$payload, 'SuministroLR.xsd')")
    && str_contains($xml, '$codec->request(')
    && str_contains($xml, 'appendChild($payload->importNode'), 'immutable validated XML');
$check(str_contains($parser, 'responseLines->length !== $contract')
    && str_contains($parser, 'isset($matched[$key])')
    && str_contains($parser, "validate(\$body, 'RespuestaSuministro.xsd')")
    && str_contains($parser, 'requires_review'), 'every result matched, XSD');
$check(substr_count($transport, 'curl_exec(') === 1
    && str_contains($transport, 'expectedEnvelopeXml')
    && str_contains($transport, 'evidence->beginWithId')
    && str_contains($transport, 'evidence->response')
    && str_contains($transport, 'AeatDeliveryUncertainException'), 'one POST and per-record evidence');
$check(str_contains($worker, "'prisma-aeat-'") || str_contains($worker, "'prisma-aeat-' ."),
    'same advisory lock name');
$check(str_contains($worker, "SIF_AEAT_BATCH20_DEV_ENABLED")
    && str_contains($worker, "SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED")
    && str_contains($worker, "SIF_ENV") && str_contains($worker, "development"),
    'DEV + two independent activation flags');
$check(str_contains($worker, 'BatchTwentyPolicy::TARGET')
    && str_contains($worker, "NEXT_SEND_AT = '9999-12-31 23:59:59'")
    && str_contains($worker, 'max(60, $wait)'), 'bounded FIFO and durable flow hold');
$check(str_contains($worker, 'assertImmutablePayload')
    && str_contains($worker, 'assertClaimOwnership')
    && str_contains($worker, 'rectification->assertSendable')
    && str_contains($worker, 'attemptRepo->complete')
    && str_contains($worker, 'queue->complete'), 'fiscal journal and dependency guards');
$check(str_contains($worker, '$individualXml[] = $singleCodec->request(')
    && str_contains($worker, '$individualXml[$i]')
    && !str_contains($worker, "\$batch['xml']);")
    && str_contains($worker, 'per-attempt PRIVATE EvidenceStore'),
    'per-invoice XML in factura_registres; 20-record envelope only in protected evidence');
$check(str_contains($worker, 'holdForReview')
    && str_contains($worker, 'markStartedUncertain')
    && str_contains($worker, 'FiscalQueueIncidentRepository')
    && str_contains($worker, 'openDetailedWithJournal')
    && str_contains($worker, 'BATCH20_RECONCILIATION_REQUIRED'),
    'no automatic replay; every REVIEW has a durable incident');
$check(str_contains($launcher, 'AeatOperationalReadinessInspector')
    && str_contains($launcher, 'full_chain_verified')
    && str_contains($launcher, 'AeatPreflight')
    && str_contains($launcher, 'InvoiceTypeCoverageAuditService')
    && str_contains($launcher, 'SoapTransport::TEST_ENDPOINT'), 'AEAT TEST operational audit');
$check(str_contains($wrapper, "'AEAT_BATCH20_DEV'")
    && str_contains($wrapper, "'development'")
    && str_contains($wrapper, 'SIF_AEAT_BATCH20_DEV_ENABLED'), 'Comvive gate/heartbeat');
$check(str_contains($recorder, "'AEAT_BATCH20_DEV' => 'aeat-batch20-dev-last.json'"),
    'separate redacted report file');
$check(str_contains($queue, '?int $afterId = null')
    && str_contains($head, '?int $startAfter = null')
    && str_contains($attempt, '?string $envelopeXml = null'),
    'all old DB call signatures remain backward-compatible');
$check(str_contains($legacy, '->runOnce(')
    && !str_contains($legacy, 'BatchSerialWorker')
    && !str_contains($legacy, 'BatchSoapTransport'), 'old AEAT worker untouched');
$required = [
    'src/Aeat/BatchTwentyPolicy.php', 'src/Aeat/BatchXmlCodec.php',
    'src/Aeat/BatchResponseParser.php', 'src/Aeat/BatchSoapTransport.php',
    'src/Aeat/BatchSerialWorker.php', 'scripts/run-aeat-batch20.php',
    'scripts/comvive-aeat-batch20.php',
    'scripts/cron/aeat/factures-enviar-registres-aeat-lot20.php',
];
$files = $manifest['sifFiles'] ?? [];
$check(is_array($files)
    && count($files) === count(array_unique($files))
    && count(array_intersect($files, $required)) === count($required),
    'complete PAY release manifest without duplicates');
echo "AEAT batch20 static contract: {$checks} PASS / 0 FAIL (no I/O)\n";
