<?php
// CLI only. Run against the actual candidate checkout; no BD, SMTP or HTTP.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$checks = 0;
function checkAula($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
foreach (['Intranet.php', 'IntranetProva.php'] as $name) {
    $source = file_get_contents(__DIR__ . '/../app/' . $name);
    token_get_all($source, TOKEN_PARSE);
    $start = strpos($source, 'private function __mostrarDadesAulaEdicioCurs_resultatCerca(');
    if ($start === false) { throw new RuntimeException('Missing method'); }
    $end = strpos($source, 'private function __modalConsultaAlumnes_resultatCerca(', $start);
    if ($end === false) { throw new RuntimeException('Missing method boundary'); }
    $method = substr($source, $start, $end - $start);
    $begin = strpos($method, 'for ( $i = 0; $i < count($numAules); $i++ ) {');
    $stop = strpos($method, '$alertError = "";', $begin);
    if ($begin === false || $stop === false) { throw new RuntimeException('Missing block'); }
    // Execute the exact versioned, local selection/diagnostics fragment only.
    // No external input to eval; the rest of the method performs DB calls.
    $fragment = substr($method, $begin, $stop - $begin);
    $run = static function (array $numAules) use ($fragment): array {
        $rows = [];
        eval($fragment . '$rows[] = [$aula, $idAula, $msgErrors, $dataRevisio]; }');
        return $rows;
    };
    $old = ['C1','A',2026,12,'C','2026-12-01','','','D','','',0,'G','','',''];
    $new = $old;
    $new[11] = 123;
    $other = $new;
    $other[1] = 'B';
    $other[5] = '';
    $missingDate = $new;
    $missingDate[5] = '';
    checkAula($run([]) === [], "$name empty");
    checkAula($run([[[],[]]]) === [], "$name empty pair");
    $rows = $run([[$old,[]]]);
    checkAula($rows[0][0] === 'A' && $rows[0][1] === null, "$name legacy only ID");
    checkAula(str_contains($rows[0][2], 'a la taula aula.'), "$name missing new warning");
    $rows = $run([[[],$new]]);
    checkAula($rows[0][0] === 'A' && $rows[0][1] === 123, "$name new only ID");
    checkAula(str_contains($rows[0][2], 'a la taula cursos.'), "$name missing old warning");
    $rows = $run([[$old,$new]]);
    checkAula($rows[0][1] === 123 && $rows[0][2] === '', "$name matching");
    $rows = $run([[$old,$other]]);
    checkAula($rows[0][1] === null && str_contains($rows[0][2], 'no coincideixen'), "$name mismatch");
    if ($name === 'IntranetProva.php') {
        checkAula($rows[0][3] === '', "$name no fallback from different aula");
        $rows = $run([[[],$missingDate]]);
        checkAula($rows[0][3] === '', "$name missing old date");
        $rows = $run([[$old,$missingDate]]);
        checkAula($rows[0][3] === $old[5], "$name same aula date fallback");
    }
    $rows = $run([[$old,$new], [[], $other]]);
    checkAula(count($rows) === 2 && $rows[1][0] === 'B', "$name multiple");
    checkAula(str_contains($method, '$mostrar = \'\';') && str_contains($method, '$mostrar .= "<div id=\'dades-aula-'), "$name initialise and append HTML");
    checkAula(str_contains($method, '$editarAula = $idAula !== null'), "$name read-only without ID");
}
restore_error_handler();
echo "PASS $checks checks; selection fragment, not HTTP/BD/render integration.\n";
