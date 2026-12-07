<?php
declare(strict_types=1);

/**
 * Shared card-payment template covers the course, pack and group flows.
 * No DB, Redsys or external services required.
 */
function renderCardPaymentCopy(int $vista, string $type, bool $fracc): string
{
    $potsFracc = true;
    $missatge = '';
    include dirname(__DIR__) . '/app/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php';
    return $missatge;
}

$cases = [
    ['curs', 'N', false],
    ['pack', 'R', false],
    ['grup', 'R', true],
];
$passed = 0;
foreach ($cases as [$flow, $type, $fracc]) {
    foreach ([1, 2] as $vista) {
        $html = renderCardPaymentCopy($vista, $type, $fracc);
        if (preg_match('/Per tal de poder realitzar|codi\\s+de\\s+compra\\s+segura|entitat bancària/iu', $html)) {
            throw new RuntimeException("Obsolete secure-purchase-code message in {$flow}, vista {$vista}");
        }
        if (!str_contains($html, "action='[URL_PAY]'")
            || !str_contains($html, '[INPUTS_HIDDEN]')
            || !str_contains($html, 'id=\'form_enviar_dades\'')) {
            throw new RuntimeException("Payment form changed in {$flow}, vista {$vista}");
        }
        $expected = $vista === 1 ? '<h3>Pagament amb targeta</h3>' : 'Vull pagar ara';
        if (!str_contains($html, $expected)) {
            throw new RuntimeException("Expected payment heading/action missing in {$flow}, vista {$vista}");
        }
        ++$passed;
        echo "PASS {$flow}, vista {$vista}\n";
    }
}
echo "OK {$passed} variants\n";
