<?php
declare(strict_types=1);
// No endpoint execution/DB. Exercise the exact pure diagnostic function in both deployed copies.
foreach (['web/public/ajax/enviarInscripcioPack.php','sif/private/checkout-release/ajax/enviarInscripcioPack.php'] as $file) {
    $root = dirname(__DIR__,2);
    $source = file_get_contents($root.'/'.$file);
    $start = strpos($source,'function uc015PackDiagnostic(');
    $end = strpos($source,"header('Cache-Control: no-store, max-age=0');",$start);
    if ($start===false || $end===false) throw new RuntimeException('Missing diagnostic');
    $func = substr($source,$start,$end-$start);
    $functionName = 'uc015PackDiagnostic'.(str_starts_with($file,'sif/')?'Mirror':'Web');
    eval(str_replace('function uc015PackDiagnostic(', 'function '.$functionName.'(', $func));
    $result = $functionName(new RuntimeException('Dedicated WEB writer unavailable or privileges not verified',503),'WEB_WRITER_CONFIG',false,false);
    if ($result['reason']!=='DEDICATED_WEB_WRITER_REFUSED' || $result['stage']!=='WEB_WRITER_CONFIG'
        || !preg_match('/^[a-f0-9]{16}$/D',$result['ref']) || $result['committed']!=='0')
        throw new RuntimeException('Invalid writer classification');
    $payload = $functionName(new RuntimeException('private data user@example.com SECRET123'),'<private>',true,true);
    if ($payload['reason']!=='UNCLASSIFIED' || $payload['stage']!=='UNKNOWN'
        || $payload['committed']!=='1' || str_contains(json_encode($payload),'SECRET123'))
        throw new RuntimeException('Leak or lost commit distinction');
    if (!str_contains($source,"header('X-Prisma-Enrollment-Incident: '")
        || str_contains($source,"echo missatgeError($".'e->getCode());')
        || !str_contains($source,'http_response_code($uc107FailureCode === 404 ? 404 : 503)'))
        throw new RuntimeException('Missing safe fallback');
}
foreach (['web/public/ajax/enviarInscripcio.php','sif/private/checkout-release/ajax/enviarInscripcio.php'] as $file) {
    $source = file_get_contents($root.'/'.$file);
    if (!str_contains($source,'UC107-CURS-PREFLIGHT-20261230-02')
        || !str_contains($source,'X-Prisma-Course-Diagnostic-Build')
        || strpos($source,"http_response_code(405)") > strpos($source,'PublicWebMutationAuthorization::assertSameOriginAjax()'))
        throw new RuntimeException('Build check must remain non-mutating');
}
echo "PASS PACK diagnostics both copies, redaction, refusal and CURS non-mutating build marker\n";
