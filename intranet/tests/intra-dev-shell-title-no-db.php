<?php
declare(strict_types=1);
// CLI only: render one actual shell per invocation (page() exits).
// No DB, session bootstrap, external connections or private runtime secrets.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once dirname(__DIR__) . '/app/IntranetDevAccess.php';

$discount = ['actor_scope' => 'offline-test', 'can_write' => false];
$cases = [
    'access' => [[], 'Accés'],
    'home' => [['portal' => true], 'Inici'],
    'education' => [['portal' => true, 'educationReports' => true], 'Informes Educació'],
    'access-manager' => [['portal' => true, 'accessManager' => true], 'Gestionar accessos'],
    'payment-link' => [['portal' => true, 'paymentLinkAdmin' => true], 'Anul·lar enllaç de pagament'],
    'discount' => [['portal' => true, 'discountPage' => $discount], 'Validar descomptes'],
    'discount-alternative' => [['portal' => true, 'discountPage' => $discount + ['layout' => 'alternative']], 'Validar descomptes · alternativa'],
    'discount-history' => [['portal' => true, 'discountPage' => $discount + ['history' => true, 'layout' => 'alternative']], 'Històric de validació de descomptes'],
    'notifications' => [['portal' => true, 'notificationPage' => true], 'Notificacions'],
    'student-count' => [['portal' => true, 'studentCountPage' => true], 'Nombre d’alumnes'],
    'duplicates' => [['portal' => true, 'duplicatesPage' => true], 'Duplicats'],
    'course-outcome' => [['portal' => true, 'courseOutcomePage' => true], 'Curs superat / no superat'],
    'course-status' => [['portal' => true, 'courseStatusPage' => true], 'Estat dels cursos'],
    'course-detail' => [['portal' => true, 'courseDetailPage' => true], 'Consulta del curs'],
    'manual-invoice' => [['portal' => true, 'manualInvoicePage' => true], 'Crear factura manual'],
    'defaulters' => [['portal' => true, 'defaulters' => true], 'Control de morosos'],
    'tpv' => [['portal' => true, 'tpvAnalyzer' => true], 'Analitzador TPV'],
    'before-payment' => [['portal' => true, 'uc004Page' => true], 'Generar factura abans de pagar'],
    'pending-refunds' => [['portal' => true, 'pendingRefundPage' => true], 'Gestió de devolucions'],
    'final-claims' => [['portal' => true, 'finalClaims' => true], 'Reclamació final de pagament'],
];
if (($argv[1] ?? '') === '--list') { echo implode(PHP_EOL, array_keys($cases)) . PHP_EOL; exit; }
$name = $argv[1] ?? '';
if (!isset($cases[$name])) { fwrite(STDERR, "Select a case using --list\n"); exit(2); }
[$args, $expected] = $cases[$name];
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
ob_start();
register_shutdown_function(static function () use ($name, $expected): void {
    $html = ob_get_clean();
    $title = '<title>' . $expected . ' | Intranet DEV</title>';
    if (error_get_last() !== null || !is_string($html) || substr_count($html, '<title>') !== 1
        || !str_contains($html, $title) || !str_contains($html, 'SHELL-TEST-BODY')
        || !str_ends_with($html, '</body></html>')) {
        fwrite(STDERR, "FAIL $name: invalid shell output\n");
        exit(1);
    }
    echo "PASS $name\n";
});
$render = new ReflectionMethod(IntranetDevAccess::class, 'page');
$render->invokeArgs(null, ['body' => 'SHELL-TEST-BODY'] + $args);
