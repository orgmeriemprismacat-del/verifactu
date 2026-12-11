<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/IntranetEnrollmentAcademicReader.php';

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
$fixture = ['INSCRIT' => '1', 'OBSERVACIONS' => '<script>alert(1)</script>', 'NOM' => 'Alumne fictici'];
$html = IntranetEnrollmentAcademicReader::renderCancellationContext(123, $fixture, '<p>Pagament de prova</p>', 'No verificat');
foreach (['KEEP', 'NO_PAYMENT', 'REFUND_TOTAL', 'REFUND_PARTIAL', 'REVIEW'] as $option) {
    check(str_contains($html, 'value="' . $option . '"'), 'Missing draft option ' . $option);
}
check(strpos($html, 'value="KEEP"') < strpos($html, 'value="NO_PAYMENT"'), 'Keep is the first/default proposal');
check(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Existing observations escaped');
check(!str_contains($html, '<script>'), 'No executable observations');
check(str_contains($html, 'id="prisma-cancellation-observations"'), 'Draft observations');
check(str_contains($html, 'id="prisma-cancellation-partial"'), 'Partial refund input');
check(str_contains($html, 'id="prisma-cancellation-notify"'), 'Original notification preference');
check(!str_contains($html, '<form') && !str_contains($html, 'type="submit"'), 'No form submission');
check(str_contains($html, 'disabled aria-disabled="true">Confirma la baixa'), 'Confirmation remains blocked');
check(str_contains($html, '<fieldset>'), 'Active enrollment can edit local draft');
foreach (['X', 'C', '', 'UNKNOWN'] as $state) {
    $fixture['INSCRIT'] = $state;
    $closed = IntranetEnrollmentAcademicReader::renderCancellationContext(123, $fixture, '', '');
    check(str_contains($closed, '<fieldset disabled>'), 'Inactive or unknown enrollment has disabled draft');
}
echo "OK: transitional cancellation draft renderer\n";
