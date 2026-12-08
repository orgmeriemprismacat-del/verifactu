<?php
declare(strict_types=1);
// Static regression: use the same SQL as the existing USOC completed-course
// reader, check both callers and release hashes. Does not execute MySQL or HTTP.
$root = dirname(__DIR__, 2);
$web = $root . '/web/public/';
$pay = $root . '/sif/private/checkout-release/';
$endpoint = 'ajax/buscarSiHaRealitzatElCurs.php';
$js = 'js1619773569/mostrarInscripcions.min.js';
$read = static function (string $path): string {
    $content = file_get_contents($path);
    if ($content === false) {
        throw new RuntimeException('Missing file: ' . $path);
    }
    return $content;
};
$source = $read($web . $endpoint);
$affiliate = $read($web . 'ajax/enviarInscripcioAfiliat.php');
$script = $read($web . $js);
$extract = static function (string $text): string {
    if (!preg_match('/\$cnsInsc = "(SELECT i\.ANY, i\.MES FROM inscripcions i WHERE.*?)";/s', $text, $match)) {
        throw new RuntimeException('Missing completed-course SQL');
    }
    return $match[1];
};
$sql = $extract($source);
$manifest = json_decode($read($pay . 'release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$hashes = array_column($manifest['files'], 'sha256', 'path');
$checks = [
    'web_pay_endpoint' => $source === $read($pay . $endpoint),
    'web_pay_js' => $script === $read($pay . $js),
    'manifest_endpoint' => ($hashes[$endpoint] ?? '') === hash_file('sha256', $pay . $endpoint),
    'manifest_js' => ($hashes[$js] ?? '') === hash_file('sha256', $pay . $js),
    'same_usoc_predicate' => $sql === $extract($affiliate),
    'completed_course_only' => str_contains($sql, 'i.GENERAT=1'),
    'six_binds' => substr_count($sql, '?') === 6 && str_contains($source, 'bind_param("ssssss", $curs, $historyNumber, $historyType, $historyIssuer, $historyType, $historyIssuer)'),
    'literal_identity' => str_contains($sql, 'BINARY UPPER(TRIM(i.DNI)) = BINARY ?'),
    'legacy_conflict_guard' => str_contains($sql, 'NOT EXISTS') && str_contains($sql, 'uc087_other.PAIS_EMISSOR_DOCUMENT'),
    'gift_guard' => str_contains($sql, "COALESCE(i.\x60INSC CURS\x60, '')") && str_contains($sql, 'g.USAT = i.ID') && str_contains($sql, 'g.FACT_REL <=> i.FACTURA_RELACIONADA'),
    'server_validation' => str_contains($source, 'Uc087StudentDocument::fromRequest') && str_contains($source, 'http_response_code(400)'),
    'db_error_not_miss' => str_contains($source, 'http_response_code(503)'),
    'both_callers_typed' => substr_count($script, '...historyIdentity,') === 2 && str_contains($script, 'const historyIdentity = {') && str_contains($script, 'tipus_document: tipusDocumentAlumne()'),
];
$course = $read($web . 'ajax/enviarInscripcio.php');
$gift = $read($web . 'ajax/enviarInscripcioBescanvia.php');
$helper = $read($root . '/web/app/inc/buscarAlumnePrisMa.php');
$checks['course_history_parity'] = $extract($course) === $sql;
$checks['gift_history_parity'] = $extract($gift) === $sql;
$checks['course_ap_parity'] = preg_match('/\\$cnsApHistoric = "([^"]+)";/s', $course, $courseAp) === 1
    && preg_match('/\\$consAlumnePrisMa = "([^"]+)";/s', $helper, $previewAp) === 1
    && $courseAp[1] === $previewAp[1] . ' LIMIT 1';
foreach (['ajax/enviarInscripcio.php', 'ajax/enviarInscripcioBescanvia.php'] as $path) {
    $checks['mirror_' . $path] = $read($web . $path) === $read($pay . $path);
    $checks['manifest_' . $path] = ($hashes[$path] ?? '') === hash_file('sha256', $pay . $path);
}
// PACK/TALLER already had unrelated differences between WEB and PAY at
// main. Check the history block and actual PAY manifest, not whole-file parity.
foreach (['ajax/enviarInscripcioPack.php', 'ajax/enviarInscripcioTaller.php'] as $path) {
    foreach ([$web, $pay] as $prefix) {
        $content = $read($prefix . $path);
        $start = strpos($content, '$cnsInsc = "SELECT i.ID FROM inscripcions i WHERE');
        $reserve = $start === false ? false : strpos($content, '$connexio->reserveIdPag()', $start);
        $block = $start === false || $reserve === false ? '' : substr($content, $start, $reserve - $start);
        $bind = 'if (!$stmt->bind_param("sssss", $documentacio, $historyType, $historyIssuer, $historyType, $historyIssuer)';
        $checks[$prefix . $path . ': bind checked before IDPAG'] = str_contains($block, $bind)
            && str_contains($block, '|| !$stmt->execute() || !$stmt->store_result())')
            && str_contains($block, 'ACADEMIC_HISTORY_QUERY_FAILED');
    }
    $checks[$path . ': PAY hash'] = ($hashes[$path] ?? '') === hash_file('sha256', $pay . $path);
}
$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}
exit($failed === 0 ? 0 : 1);
