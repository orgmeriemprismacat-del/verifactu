<?php
declare(strict_types=1);
/** Static, read-only gate. Do not confuse this with HTTP or logged-in verification. */
$root = dirname(__DIR__);
$public = $root . '/public/ajax';
$private = $root . '/app/ajax';
if (!is_dir($public) || !is_dir($private)) {fwrite(STDERR, "MISSING_AJAX_TREES\n"); exit(2);}
$ok = 0;
$problems = [];
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($public, FilesystemIterator::SKIP_DOTS));
foreach ($iter as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($public) + 1));
    $name = 'app/ajax/' . $rel;
    $source = preg_replace('/\s+/', ' ', file_get_contents($file->getPathname()));
    $source = preg_replace('/\s*=\s*/', ' = ', $source);
    $source = preg_replace('/\s*\.\s*(?=\x27\/)/', ' . ', $source);
    $source = str_replace('__DIR__ , ', '__DIR__, ', $source);
    $fixed = false;
    foreach (['$intranetRoot', '$root'] as $rootVar) {
        foreach (['$privateFile', '$target', '$private', '$file'] as $targetVar) {
            $assignment = $targetVar . ' = ' . $rootVar . " . '/" . $name . "';";
            if (str_contains($source, $assignment)
                && (str_contains($source, 'require ' . $targetVar . ';')
                    || str_contains($source, 'require ' . $rootVar . " . '/" . $name . "';"))
                && str_contains($source, 'is_link(' . $targetVar . ')')
                && str_contains($source, 'require_once ' . $rootVar . " . '/app/IntranetPublicBoundary.php';")) $fixed = true;
        }
    }
    $blocked = in_array($rel, ['cursos/insertComunicate_AulesObertes.php', 'cursos/insertComunicate_Tancament.php', 'cursos/insertComunicate_ServeiAtencio.php', 'cursos/insertComunicate_PuntComencar.php', 'cursos/insertComunicate_Certificat.php', 'cursos/insertComunicate_OberturaAules.php', 'cursos/insertComunicate_IA.php', 'alumnes/sendMsgAvisCertificat.php'], true) && str_contains($source, 'http_response_code(503)') && !preg_match('/\brequire\s+(?!_once)/', $source);
    if (!is_file($root . '/' . $name) || !($fixed || $blocked)
        || !str_contains($source, 'IntranetPublicBoundary::enforce(__FILE__);')) {
        $problems[] = $rel;
    } else { ++$ok; }
}
if ($problems || $ok === 0) {
    fwrite(STDERR, 'GATEWAY_AUDIT_FAILED ' . json_encode(['passed' => $ok, 'bad' => $problems]) . "\n");
    exit(2);
}
echo "PASS $ok direct public AJAX gateways -> app/ajax\n";
