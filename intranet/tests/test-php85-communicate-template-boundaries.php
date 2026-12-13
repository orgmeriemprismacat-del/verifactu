<?php
// CLI only. No configuration, database, HTTP, SMTP or publication.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($s, $m, $f, $l) {
    throw new ErrorException($m, 0, $s, $f, $l);
});
require_once __DIR__.'/../app/IntranetCommunicateReadGuard.php';
$checks = 0;
function checkRenderBoundary(bool $ok, string $label): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($label); }
    ++$checks;
}
foreach ([
    ['2026-12-13',true],['2024-02-29',true],['2026-12-13 17:30',true],
    ['2026-12-13 17:30:59',true],['2026-02-29',false],['0000-00-00',false],
    ['2026-13-01',false],['2026-12-13 24:00',false],['2026-12-13 17:60',false],
    ["2026-12-13\n",false],['',false],[null,false],[[],false],[20261213,false],['2026-4-1',false]
] as [$value,$expected]) {
    checkRenderBoundary(IntranetCommunicateReadGuard::validDate($value) === $expected, 'Date');
}
foreach ([
    [1,true],['42',true],[PHP_INT_MAX,true],[0,false],['0',false],[-1,false],
    [null,false],[false,false],[1.0,false],['1.5',false],[[],false],['abc',false]
] as [$value,$expected]) {
    checkRenderBoundary(IntranetCommunicateReadGuard::positiveId($value) === $expected, 'ID');
}
if (in_array('--guard-only', $argv, true)) {
    echo "PASS $checks guard checks (no template/class execution).\n";
    exit(0);
}
require_once __DIR__.'/../app/Template.php';
$template = new Template();
$rendered = [
    'OberturaAules' => [],
    'PuntComencar' => [],
    'AulesObertes' => [],
    'Certificat' => [$template->getTemplate_Comunicat_Certificat()],
    'Tancament' => [],
];
foreach ([0,1] as $cas1) {
    foreach ([0,1,2] as $cas2) {
        $rendered['OberturaAules'][] = $template->getTemplate_Comunicat_OberturaAules($cas1,$cas2);
    }
    $rendered['PuntComencar'][] = $template->getTemplate_Comunicat_aPuntComencar($cas1);
    $rendered['AulesObertes'][] = $template->getTemplate_Comunicat_AulesObertes($cas1);
    $rendered['Tancament'][] = $template->getTemplate_Comunicat_Tancament($cas1);
}
foreach ([$template->getTemplate_Comunicat_IA(),$template->getTemplate_Comunicat_ServeiAtencio()] as $html) {
    checkRenderBoundary(is_string($html) && trim($html) !== '', 'Standalone template');
}
foreach (['Intranet.php','IntranetProva.php'] as $file) {
    $source = file_get_contents(__DIR__.'/../app/'.$file);
    token_get_all($source, TOKEN_PARSE);
    foreach ($rendered as $name => $variants) {
        $start = strpos($source, 'function getTemplate_Comunicat_'.$name.'(');
        $end = $start === false ? false : strpos($source, 'return $missatge;', $start);
        checkRenderBoundary($start !== false && $end !== false && $end-$start < 6000, "Method $name");
        $body = substr($source, $start, $end-$start);
        checkRenderBoundary(str_contains($body,'$stmt->fetch() !== true'), "Required fetch $name");
        checkRenderBoundary(str_contains($body,'IntranetCommunicateReadGuard::validDate'), "Date guard $name");
        checkRenderBoundary(str_contains($body,'} finally {') && str_contains($body,'$conWeb->desconectarBD();'), "Disconnect $name");
        $found = preg_match('/\$names_template\s*=\s*array\((.*?)\);/s', $body, $match);
        checkRenderBoundary($found === 1, "Substitutions $name");
        preg_match_all('/\[[A-Z0-9_]+\]/', $match[1], $keys);
        foreach ($variants as $html) {
            checkRenderBoundary(is_string($html) && trim($html) !== '', "Nonempty $name");
            preg_match_all('/\[[A-Z0-9_]+\]/', $html, $tokens);
            checkRenderBoundary(array_diff($tokens[0], $keys[0]) === [], "All placeholders mapped $name");
            $example = str_replace($keys[0], array_fill(0,count($keys[0]),'42'), $html);
            checkRenderBoundary(preg_match('/\[[A-Z0-9_]+\]/', $example) === 0, "No unresolved token $name");
        }
        if (in_array($name,['AulesObertes','Certificat','Tancament'],true)) {
            checkRenderBoundary(str_contains($body,'IntranetCommunicateReadGuard::positiveId'), "Moodle ID guard $name");
            $expectedToken = $name === 'Tancament' ? '[ID_MDL_AULA_OBERTA]' : '[ID_MDL_AULA_BERTA]';
            $otherToken = $name === 'Tancament' ? '[ID_MDL_AULA_BERTA]' : '[ID_MDL_AULA_OBERTA]';
            checkRenderBoundary(str_contains($body,$expectedToken) && !str_contains($body,$otherToken), "Exact legacy token $name");
        }
    }
}
restore_error_handler();
echo "PASS $checks checks (guards, real raw templates, structural substitution checks; no BD).\n";
