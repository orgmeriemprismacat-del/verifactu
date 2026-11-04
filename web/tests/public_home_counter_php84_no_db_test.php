<?php
declare(strict_types=1);

// Executa el bloc PHP real de data i fidelitat sense accedir a MySQL ni enviar correus.
$source = file_get_contents(__DIR__ . '/../public/ajax/mostrar_comptador_usuaris.php');
if (!is_string($source)) {
    throw new RuntimeException('El comptador no es pot llegir');
}
$start = strpos($source, '$confianca = $inscTot > 0');
$end = $start === false ? false : strpos($source, "\n\t" . '$cns = "SELECT DATAI', $start);
if ($start === false || $end === false || $start >= $end) {
    throw new RuntimeException('Bloc real de comptador no trobat');
}
$block = substr($source, $start, $end - $start);
if (!str_contains($block, "date('m')")
    || !str_contains($block, "date('Y')")
    || preg_match('/\bdate\s*\(\s*[mY]\s*\)/', $block) === 1
    || str_contains($block, 'include ') || str_contains($block, 'require ')) {
    throw new RuntimeException('Dates PHP 8 o dependències imprevistes');
}
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
foreach ([
    ['total' => 0, 'groups' => [], 'expected' => 0],
    ['total' => 10, 'groups' => [1 => 2], 'expected' => 80],
    ['total' => 25, 'groups' => [1 => 5], 'expected' => 80],
    ['total' => 10, 'groups' => [], 'expected' => 100],
] as $case) {
    $inscTot = $case['total'];
    $numUserCurs = $case['groups'];
    unset($confianca, $mes_actual, $any_actual);
    eval($block);
    if ((int) $confianca !== $case['expected']
        || $mes_actual !== date('m')
        || $any_actual !== date('Y')) {
        throw new RuntimeException('Fallada del càlcul/data del comptador PHP 8');
    }
}
echo "WEB home counter PHP 8 date formats and zero denominator: PASS\n";
