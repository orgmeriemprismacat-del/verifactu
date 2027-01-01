<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Http\HistoricalPaymentAccessController;

$render = new ReflectionMethod(HistoricalPaymentAccessController::class, 'neutralAccessHtml');
$view = '0123456789abcdef';
$course = $render->invoke(null, 'pagament', $view);
$group = $render->invoke(null, 'pagaments', $view);
$count = 0;
function check(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Historical course UI assertion failed #' . ($count + 1));
    ++$count;
}
check(str_contains($course, '<h1>Pagament d’inscripció</h1>'));
check(str_contains($course, 'class="form-dades prisma-course-installment-checkout"'));
check(str_ends_with($course, '</section></div>'));
check(str_contains($course, 'Per consultar la informació del pagament'));
foreach ([$course, $group] as $html) {
    foreach (['checkout_token', 'prisma-pay-request-code', 'prisma-pay-code-step',
        'prisma-pay-code', 'prisma-pay-verify-code', 'prisma-pay-code-status',
        'prisma-pay-otp-verified'] as $id) check(substr_count($html, 'id="' . $id . '"') === 1);
    check(str_contains($html, 'data-prisma-historical-access="1"'));
    check(str_contains($html, 'value="h1.' . $view . '"'));
    check(!str_contains($html, 'form_enviar_dades'));
    check(!str_contains($html, 'importPagare'));
    check(!str_contains($html, 'prisma-installment-summary'));
    check(!str_contains($html, '<form'));
}
check(!str_contains($group, 'prisma-course-installment-checkout'));
check(str_starts_with($group, '<h1>Pagament</h1><section'));
check(str_ends_with($group, '</section>'));
echo "PASS Historical course UI: $count assertions\n";
