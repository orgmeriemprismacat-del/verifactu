<?php
declare(strict_types=1);

/** Initial UC-002 markup; it never calls the legacy page dispatcher or writers. */
final class Uc002PaymentPageView
{
    public static function render(): string
    {
        return <<<'HTML'
<main id="pagaments" class="mainpanel">
    <h1>Pagaments</h1>
    <p>Consulta la factura al SIF abans de registrar un rebut. La cerca no emet factures.</p>
    <div id="sif-payment-status" role="status" aria-live="polite"></div>
    <section aria-labelledby="uc002-search-title">
        <h2 id="uc002-search-title">Cerca de factura</h2>
        <p>Indica un sol criteri.</p>
        <div class="form-row">
            <label>DNI/NIF <input id="dni" type="text" maxlength="32" autocomplete="off"></label>
            <label>Codi regal <input id="codi-regal" type="text" maxlength="80" autocomplete="off"></label>
            <label>Número de factura <input id="num-fact" type="text" maxlength="40" autocomplete="off"></label>
            <button id="cercar-pagament" type="button">Cerca</button>
        </div>
    </section>
    <section id="resultats-cerca" aria-label="Resultats SIF" hidden></section>
    <section><h2>Altres circuits de cobrament</h2>
        <p><a href="/alumnes-compensacio-saldo.php">Aplicar un saldo a una factura</a></p>
        <p>Els rebuts compartits PACK/GRUP tenen un repartiment i una comprovació de pagador propis.</p>
        <a href="/alumnes-pagaments-compartits.php">Obrir cobrament compartit PACK/GRUP</a>
        <p>La conciliació TPV, les reclamacions i les reassignacions es resolen pels seus circuits específics.</p>
    </section>
</main>
HTML;
    }
}
