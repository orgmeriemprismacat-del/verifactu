<?php
declare(strict_types=1);

/**
 * UC-016/UC-015: render the real shared GRUP/PACK PHP templates with no
 * database, credentials, HTTP, Redsys, SMTP or flags.
 */
$webRoot = dirname(__DIR__);
require_once $webRoot . '/Template.php';
$previousCwd = getcwd();
$pass = 0;
$assert = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('UC016_VIEW_SUMMARY_FAIL: ' . $name);
    ++$pass;
};
try {
    if (!chdir($webRoot)) throw new RuntimeException('Cannot enter WEB source directory');
    $template = new Template();
    $packMethod = new ReflectionMethod(Template::class, 'getTemplate_Pagament_VistaPack');
    $assert($packMethod->getNumberOfParameters() === 3, 'PACK view accepts prior paid amount');
    $assert($packMethod->getNumberOfRequiredParameters() === 2, 'PACK view preserves 2-argument compatibility');

    $cases = [
        ['G', 1, false, 0, 'Preu:', false],
        ['G', 1, true, 20, 'Has triat', true],
        ['G', 2, false, 20, 'Preu total:', true],
        ['P', 1, false, 0, 'Preu:', false],
        ['P', 1, true, 20, 'Has triat', true],
        ['P', 2, false, 20, "S'ha pagat:", true],
    ];
    foreach ($cases as [$kind, $count, $fraction, $paid, $needle, $hasPaid]) {
        $warnings = [];
        set_error_handler(static function (int $n, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            $html = $kind === 'G'
                ? $template->getTemplate_Pagament_VistaGrup($count, $fraction, $paid)
                : $template->getTemplate_Pagament_VistaPack($count, $fraction, $paid);
        } finally {
            restore_error_handler();
        }
        $label = $kind . '/' . $count . '/' . ($fraction ? 'FRAC' : 'FULL') . '/' . $paid;
        $assert($warnings === [], $label . ' no notices: ' . implode('; ', $warnings));
        $assert(substr_count($html, '<div') === substr_count($html, '</div>'), $label . ' balanced DIV tags');
        $assert(str_contains($html, '[VISTA_PAY]'), $label . ' retains payment-slot placeholder');
        $assert(str_contains($html, $needle), $label . ' includes expected price section');
        $assert(str_contains($html, "S'ha pagat:") === $hasPaid, $label . ' paid amount visibility');
        $assert(str_contains($html, 'Falta pagar:') === $hasPaid, $label . ' pending amount visibility');
        $assert(str_contains($html, 'Has triat') === $fraction, $label . ' fractional information visibility');
        $assert(!str_contains($html, 'un primer pagament abans de') && !str_contains($html, 'una setmana després'), $label . ' no superseded deadlines');
        $assert(str_contains($html, 'es poden fer abans o després') === $fraction, $label . ' agreed installment timing');
    }

    $source = file_get_contents($webRoot . '/PagamentGrupAutomatic.php');
    $assert(is_string($source), 'canonical WEB view available');
    $assert(
        str_contains($source, 'getTemplate_Pagament_VistaPack( $numeroCursosDiff, $fracc, $preuPagat );'),
        'WEB renderer passes actual prior payment to PACK template'
    );
    echo "PASS UC016 GRUP/PACK summary template: " . $pass . " assertions, no DB/HTTP\n";
} finally {
    if ($previousCwd !== false) chdir($previousCwd);
}
