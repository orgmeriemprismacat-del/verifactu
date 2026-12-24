<?php

declare(strict_types=1);

// Static boundary on gated INTRANET AJAX source. Never bypass its early 503
// or contact legacy MySQL in this test.
$path = dirname(__DIR__) . '/app/ajax/alumnes/sifFacturaAbansPagarEntitats.php';
$source = file_get_contents($path);
if (!is_string($source)) {
    throw new RuntimeException('UC087 entity source is missing');
}
$checks = [
    '503 remains before session/DB' =>
        strpos($source, 'http_response_code(503);') !== false
        && strpos($source, 'http_response_code(503);')
            < strpos($source, 'new ConnexioIntranet()'),
    'authorized entity selection remains ACL protected' =>
        str_contains($source, 'SifInvoiceBeforePaymentAccess::resolve($user, $intranet)'),
    'entity option requires real ID and legal name but not legacy CIF' =>
        str_contains($source, "if (\$entityId <= 0 || \$entityName === '')"),
    'missing CIF visibly requires operator confirmation' =>
        str_contains($source, "'CIF pendent de confirmar'"),
    'selector never writes back to the legacy entity' =>
        !preg_match('/\b(?:UPDATE|INSERT|DELETE|REPLACE)\s+entitats\b/i', $source),
    'document status still comes from the selected entity' =>
        str_contains($source, "'nif' => \$entityNif"),
];
foreach ($checks as $label => $pass) {
    if (!$pass) {
        throw new RuntimeException('FAIL UC087 entity selector: ' . $label);
    }
    echo "PASS UC087 entity selector (static): {$label}\n";
}
echo 'UC087 entity selector static: ' . count($checks) . "/6 PASS\n";
