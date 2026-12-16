<?php
// CLI only: exact versioned comparator blocks and structural guards; no SMTP/BD.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$checks = 0;
function tutorCheck($ok, $message) {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    ++$checks;
}
function tutorMethod($source, $name) {
    $start = strpos($source, 'function '.$name.'(');
    $end = $start === false ? false : strpos($source, "\n\t}\n", $start);
    if ($start === false || $end === false) { throw new RuntimeException('Missing method '.$name); }
    return substr($source, $start, $end + 4 - $start);
}
foreach (['Intranet.php','IntranetProva.php'] as $file) {
    $source = file_get_contents(__DIR__.'/../app/'.$file);
    token_get_all($source, TOKEN_PARSE);
    foreach (['mostrarCursos_PreviIniciCursos_AssignarTutors','mostrarCursos_PreviIniciCursos_PropostaTutoritzacio','mostrarCursos_Tutors_ConfirmacioTutoritzacio'] as $method) {
        $body = tutorMethod($source, $method);
        tutorCheck(str_contains($body, '$resultats = [];'), "$file $method initial array");
        tutorCheck(str_contains($body, 'count($resultats) != $stmt->num_rows()'), "$file $method partial result guard");
        preg_match_all('/(\$cmp(?:Codi|Titol|Tutor) = static function \(\$a, \$b\) \{[\s\S]*?\n\t\t\t\};)/', $body, $matches);
        tutorCheck(count($matches[1]) === ($method === 'mostrarCursos_Tutors_ConfirmacioTutoritzacio' ? 3 : 2), "$file $method comparator count");
        foreach ($matches[1] as $fragment) {
            // Trusted local repository source only, not user/request input.
            preg_match('/^\$(cmp\w+) =/', $fragment, $name);
            $callback = $name[1];
            for ($i = 0; $i < 2; ++$i) {
                eval($fragment);
                $cmp = $$callback;
                $a = ['Alpha','A','A',1,1,1,0,'Anna','A'];
                $b = ['Beta','B','B',2,2,2,0,'Berta','B'];
                tutorCheck($cmp($a,$b) === -1 && $cmp($b,$a) === 1 && $cmp($a,$a) === 0, "$file $method $callback comparison");
                $rows = [$b,$a];
                usort($rows,$cmp);
                tutorCheck($rows === [$a,$b], "$file $method $callback repeat sort");
            }
        }
    }
    $body = tutorMethod($source, 'enviarCorreus_PreviIniciCursos_PropostaTutoritzacio');
    $posTO = strpos($body, '$mailCoord->addAddress($userCoord, $nameUserCoord);');
    $posBCC = strpos($body, '$mailCoord->addBCC($mailPersonalTutor,');
    tutorCheck($posTO !== false && $posBCC !== false && $posTO < $posBCC, "$file TO before BCC");
    tutorCheck(str_contains($body, 'if (is_string($mailPersonalTutor) && trim($mailPersonalTutor) !== \'\')'), "$file optional personal address");
    tutorCheck(substr_count($body, '$stmt->fetch() !== true') === 3, "$file three required reads");
    tutorCheck(str_contains($body, '!is_string($mailPrismaTutor)') && str_contains($body, '!is_string($dniTutor)'), "$file required identity");
    tutorCheck(!preg_match('/^\s*"\.\$msgProvisional\."$/m', $body), "$file no undefined removed text");
}
restore_error_handler();
echo "PASS $checks checks (comparators and structural guards only; no DB/SMTP).\n";
