<?php
declare(strict_types=1);

/**
 * Execute the real WEB email-template include with synthetic data.
 * No SMTP, browser, MySQL, payment URL, secrets or side effects.
 */
$n = 0;
$assert = static function (bool $ok, string $name) use (&$n): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    ++$n;
};
$render = static function (
    mixed $personal = null, mixed $meeting = null,
    string $courseType = 'N', int $discountType = 0
): string {
    $tipusCurs = $courseType;
    $codiCurs = 'CURS';
    $mailing = 'No';
    $tipusDescompte = $discountType;
    $pagFrac = 'No';
    if ($personal !== null) $promocioAplicada = $personal;
    if ($meeting !== null) $promocioATrobadaplicada = $meeting;
    set_error_handler(static function (int $level, string $text): never {
        throw new ErrorException($text, 0, $level);
    });
    try {
        include dirname(__DIR__) . '/app/templates/inscripcions/enviamentInscripcioCurt.php';
        return $missatge;
    } finally {
        restore_error_handler();
    }
};
$ordinary = $render();
$assert(str_contains($ordinary, '<strong>IDPAG:</strong>'), 'ordinary payment section exists');
$assert(!str_contains($ordinary, 'Codi promocional'), 'ordinary no unique coupon');
$assert(!str_contains($ordinary, 'Codi descompte del'), 'ordinary no meeting coupon');
$assert(str_contains($render(null, null, 'N', 2), '<p>Carnet Jove</p>'),
    'existing regular-discount paragraph preserved');
$subsidized = $render(null, null, 'S');
$assert(str_contains($subsidized, 'Subvencionat'), 'subsidized price fragment initialized');
$assert(!str_contains($subsidized, 'URL pagament:'), 'subsidized mail has no payment URL');
$percent = $render('CODE_2026|10|0');
$assert(str_contains($percent, "Codi promocional d'un 10%:"), 'valid UNIQUE percent');
$amount = $render('CODE_2026|20.00|1');
$assert(str_contains($amount, 'Codi promocional de 20.00€:'), 'valid UNIQUE discount euros');
$fixed = $render('CODE_2026|30.00|2');
$assert(str_contains($fixed, 'Codi promocional amb preu final de 30.00€:'),
    'fixed final price, not discount amount');
$assert(!str_contains($fixed, 'Codi promocional de 2€:'),
    'mode number cannot be rendered as euro discount');
$assert(str_contains($render('CODE_2026|0.00|2'), 'preu final de 0.00€:'),
    'zero final price is distinguished from a free coupon');
$assert(str_contains($render(null, 'MEET|20|10'), 'descompte del 20% per una trobada:'),
    'meeting discount retains percentage');
$both = $render('CODE_2026|10|0', 'MEET|20|10');
$assert(str_contains($both, "Codi promocional d'un 10%:")
    && str_contains($both, 'descompte del 20% per una trobada:'),
    'formatter cannot confuse the two distinct code types');
foreach ([
    'unsafe personal code' => ['<script>|10|0', null, 'COURSE_PROMOTION_EMAIL_INVALID'],
    'unknown calculation mode' => ['CODE_2026|20.00|3', null, 'COURSE_PROMOTION_EMAIL_INVALID'],
    'invalid meeting percent' => [null, 'MEET|101|10', 'COURSE_MEETING_PROMOTION_EMAIL_INVALID'],
    'malformed personal POST type' => [[], null, 'COURSE_PROMOTION_EMAIL_INVALID'],
    'malformed meeting POST type' => [null, [], 'COURSE_MEETING_PROMOTION_EMAIL_INVALID'],
] as $name => [$personal, $meeting, $code]) {
    try {
        $render($personal, $meeting);
        throw new LogicException('Invalid email template coupon accepted: ' . $name);
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        $assert($error->getMessage() === $code, $name);
    }
}
echo "UC020dPromotionEmailTemplate: {$n} PASS\n";
