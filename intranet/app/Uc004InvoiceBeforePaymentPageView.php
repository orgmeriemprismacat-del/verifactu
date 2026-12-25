<?php
declare(strict_types=1);

/** Static UC004 markup; the caller owns the DEV gate, session and READ ACL. */
final class Uc004InvoiceBeforePaymentPageView
{
    /** Compatibility for the authenticated initial-view AJAX route. */
    public static function render(): string
    {
        return "<div id='content-page'><h1>Alumnes / Generar factura abans de pagar</h1>" . self::renderWorkspace() . '</div>';
    }

    /** The shared DEV shell owns the navigation, heading and content-page. */
    public static function renderWorkspace(): string
    {
        return <<<'HTML'
<section id='uc004-workspace' class='uc004-workspace'>
    <div id='uc004-init-status' class='alert alert-info' role='status'>Preparant el circuit segur de factura…</div>
    <div id='modalLoading' class='uc004-loading' role='status' aria-live='polite' hidden>Processant la consulta…</div>
    <p id='uc004-feedback' role='status' aria-live='polite' hidden></p>
    <section id='genera-factura-pas-1' class='card card-blau'>
        <header class='card-header'><h2 class='title'>Cerca les inscripcions</h2></header>
        <div class='card-body'>
            <p>Busca les inscripcions pel NIF/NIE i afegeix-les amb el botó de l’última columna.</p>
            <div class='uc004-search'><div><label for='dni'>NIF/NIE</label><input type='text' class='form-control' id='dni' name='dni' autocomplete='off'/></div>
                <button id='cercar-alumne' type='button' class='uc004-button' disabled>Cerca</button>
            </div>
            <div id='resultats-cerca' class='uc004-table-wrap'></div>
        </div>
        <div class='card-footer'>
            <h3>Inscripcions relacionades amb la factura</h3>
            <div id='insc-rel-fact-rel' class='uc004-table-wrap'><p>No hi ha inscripcions relacionades amb la factura a generar.</p></div>
            <button id='continue-pas-2' type='button' class='uc004-button' disabled>Continua</button>
        </div>
    </section>
    <section id='genera-factura-pas-2' class='card card-blau' hidden>
        <header class='card-header'><h2 class='title'>Dades i previsualització de la factura</h2></header>
        <div class='card-body'>
            <div class='apartat'><label for='entitat-dispo'>Entitat</label><select id='entitat-dispo' class='form-select'><option value=''>Selecciona una entitat</option></select></div>
            <div class='apartat'><label for='concepte1'>Concepte</label><textarea class='form-control' id='concepte1' readonly></textarea></div>
            <div class='apartat'><label for='preu'>Import</label><output class='form-control' id='preu' aria-readonly='true'></output></div>
            <div class='apartat'><label for='observacions'>Observacions</label><input type='text' class='form-control' id='observacions' name='observacions' value='Factura abans de realitzar pagament'/></div>
        </div>
        <div class='card-footer'><button id='continue-pas-3' type='button' class='uc004-button' disabled>Genera factura</button></div>
    </section>
    <section id='genera-factura-pas-3' class='card card-blau' hidden>
        <header class='card-header'><h2 class='title'>Factura emesa</h2></header>
        <div class='card-body'></div>
        <div class='card-footer'></div>
    </section>
    <dialog id='modalConsultaFactura' class='uc004-dialog' aria-label='Consulta factura'><div class='modal-body'></div><form method='dialog'><button class='uc004-button'>Tanca</button></form></dialog>
    <dialog id='modalErrors' class='uc004-dialog uc004-dialog-error' aria-labelledby='modalErrorsTitle'>
        <h2 id='modalErrorsTitle' class='modal-title'>Alerta</h2><p class='modal-body'></p>
        <form method='dialog'><button class='uc004-button'>Tanca</button></form>
    </dialog>
    <dialog id='modalSuccess' class='uc004-dialog uc004-dialog-success' aria-labelledby='modalSuccessTitle'>
        <h2 id='modalSuccessTitle' class='modal-title'>Operació completada</h2><p class='modal-body'></p>
        <form method='dialog'><button class='uc004-button'>Tanca</button></form>
    </dialog>
</section>
HTML;
    }
}
