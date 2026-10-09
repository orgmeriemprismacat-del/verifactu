<?php

declare(strict_types=1);

require __DIR__ . '/uc002-claim-handoff-audit.php';

$checks = 0;
$failures = [];
$assert = static function (string $label, bool $condition) use (&$checks, &$failures): void {
    ++$checks;
    if (!$condition) $failures[] = $label;
};
$claim = [
    'decision' => ['route' => 'UC-24', 'action' => 'REGISTER_PAYMENT'],
    'payload' => ['allocations' => [['allocation_type' => 'CLAIM_PAYMENT']]],
];
$observed = ['explicit_claim' => $claim, 'claim_invoice_context' => $claim];
$api = "\$payload['claim_case_id']; \$payload['source_inscription_id']; \$payload['external_receipt_type']; \$payload['external_receipt_id'];";
$controller = "registerClaimPayment(\$claim_case_id, \$source_inscription_id, \$external_receipt_type, \$external_receipt_id);";
$client = 'public function registerClaimPayment(array $payload): array {}';
$js = "claim_case_id: 1, source_inscription_id: 2";
$evaluate = static fn (array $o, string $c, string $apiClient, string $front, string $server): array =>
    uc002EvaluateClaimHandoff($o, $c, $apiClient, $front, $server);

$result = $evaluate($observed, $controller, $client, $js, $api);
$assert('complete contract stays static only', $result['status'] === 'STATIC_CANDIDATE_REQUIRES_RUNTIME');
$assert('never approves production', $result['production_verified'] === false);
$assert('requires runtime validation', $result['runtime_acceptance_required'] === true);

$result = $evaluate($observed, '$client->registerPayment($payload);', $client, $js, $api);
$assert('generic-only caller blocks', in_array('UC024_DEDICATED_HANDOFF_NOT_WIRED', $result['blockers'], true));
$result = $evaluate($observed, $controller, '', $js, $api);
$assert('no client handoff blocks', $result['status'] === 'NO_GO');
$result = $evaluate($observed, $controller, $client, 'is_claim:true', $api);
$assert('browser context omission blocks', in_array('UC024_FRONTEND_CONTEXT_NOT_PROVIDED', $result['blockers'], true));
$result = $evaluate($observed, $controller, $client, $js, '');
$assert('missing endpoint contract blocks', $result['status'] === 'NO_GO');
$result = $evaluate(['explicit_claim' => $claim, 'claim_invoice_context' => ['decision' => ['route' => 'UC-002']]], $controller, $client, $js, $api);
$assert('inferred claim case checked', in_array('CLAIM_DECISION_NOT_RECONCILED:claim_invoice_context', $result['blockers'], true));
$result = $evaluate(['explicit_claim' => ['decision' => ['route' => 'UC-002']], 'claim_invoice_context' => $claim], $controller, $client, $js, $api);
$assert('explicit claim case checked', in_array('CLAIM_DECISION_NOT_RECONCILED:explicit_claim', $result['blockers'], true));
$result = $evaluate($observed, 'registerClaimPayment(claim_case_id,source_inscription_id,external_receipt_type);', $client, $js, $api);
$assert('missing receipt identifier blocks', in_array('UC024_CONTROLLER_CONTEXT_MISSING:external_receipt_id', $result['blockers'], true));
$result = $evaluate($observed, $controller, $client, $js, $api);
$assert('two claim cases tracked', count($result['scenarios']) === 2);
if ($failures !== []) {
    fwrite(STDERR, 'FAIL ' . implode('; ', $failures) . "\n");
    exit(1);
}
echo 'PASS ' . $checks . '/' . $checks . ' UC-002 claim handoff fixtures' . PHP_EOL;
