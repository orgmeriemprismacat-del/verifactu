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
    public static function renderWorkspace(bool $developer = false): string
    {
        $html = <<<'HTML'
<section id='uc004-workspace' class='uc004-workspace'>
    <div id='uc004-init-status' class='alert alert-info' role='status'>Preparant el circuit segur de factura…</div>
    <div id='modalLoading' class='uc004-loading' role='status' aria-live='polite' hidden>Processant la consulta…</div>
    <section id='genera-factura-pas-1' class='uc004-panel'>
        <header class='uc004-panel-heading'><h2>Cerca les inscripcions</h2></header>
        <div class='uc004-body'>
            <p class='uc004-search-help'>Busca les <strong>inscripcions relacionades amb la factura</strong> pel <strong>NIF/NIE</strong> i afegeix-les amb el botó + de l’última columna.</p>
            <div class='uc004-search'><div class='uc004-field'><label for='dni'>NIF/NIE</label><input type='text' class='form-control' id='dni' name='dni' autocomplete='off'/></div>
                <button id='cercar-alumne' type='button' class='uc004-button' disabled>Cerca</button>
            </div>
            <div id='resultats-cerca' class='uc004-table-wrap uc004-results' tabindex='0' aria-label='Resultats de la cerca' aria-busy='false'></div>
            <div id='uc004-search-status' class='uc004-search-status' role='status' aria-live='polite'></div>
            <details class='uc004-recover-result'>
                <summary>Consulta el resultat d’una factura que has emès</summary>
                <form id='uc004-result-lookup' class='uc004-search'>
                    <div class='uc004-field'><label for='uc004-result-number-input'>Número de factura</label><input id='uc004-result-number-input' class='form-control' type='text' placeholder='A2026/1234' maxlength='18' autocomplete='off' spellcheck='false' required disabled></div>
                    <button id='uc004-result-lookup-button' type='submit' class='uc004-button uc004-outline' disabled>Consulta el resultat</button>
                </form>
                <p id='uc004-result-lookup-status' class='uc004-note' role='status' aria-live='polite'></p>
            </details>
        </div>
        <div class='uc004-footer uc004-selection'>
            <h3>Inscripcions relacionades amb la factura</h3>
            <div id='insc-rel-fact-rel' class='uc004-table-wrap' tabindex='0' aria-label='Inscripcions seleccionades'><p class='uc004-empty'>Encara no has afegit cap inscripció.</p></div>
            <div class='uc004-footer-actions'><button id='continue-pas-2' type='button' class='uc004-button' disabled>Continua <span aria-hidden='true'>→</span></button></div>
        </div>
    </section>
    <section id='genera-factura-pas-2' class='uc004-panel' hidden>
        <header class='uc004-panel-heading'><h2>Dades fiscals</h2></header>
        <div class='uc004-body'>
            <div class='uc004-entity-choice uc004-field'><label for='entitat-dispo'>Entitat</label><select id='entitat-dispo' class='form-select'><option value=''>Selecciona una entitat</option></select></div>
            <div class='uc004-form-layout'>
                <section class='uc004-form-section uc004-fiscal-main' id='uc004-fiscal-fields'>
                    <h3>Dades fiscals de l’entitat</h3>
                    <dl id='uc004-entity-address' class='uc004-entity-summary' aria-live='polite'>
                        <div class='uc004-wide'><dt>Nom o raó social</dt><dd id='uc004-entity-name'>—</dd></div>
                        <div><dt>NIF / document fiscal</dt><dd id='uc004-entity-nif'>—</dd></div>
                        <div><dt>Codi postal</dt><dd id='uc004-entity-postal'>—</dd></div>
                        <div><dt>Adreça</dt><dd id='uc004-entity-street'>—</dd></div>
                        <div><dt>Població</dt><dd id='uc004-entity-city'>—</dd></div>
                    </dl>
                    <p id='uc004-fiscal-source' class='uc004-note' role='status'></p>
                    <div class='uc004-fiscal-grid'>
                        <div class='uc004-field'><label for='uc069-billing-province'>Província fiscal</label><input class='form-control' id='uc069-billing-province' type='text' minlength='2' maxlength='100' autocomplete='off'></div>
                        <div class='uc004-field'><label for='uc069-billing-country'>País fiscal (codi de dues lletres)</label><input class='form-control' id='uc069-billing-country' type='text' maxlength='2'></div>
                        <div class='uc004-field'><label for='uc069-billing-id-type'>Tipus d’identificació fiscal</label><select class='form-select' id='uc069-billing-id-type'><option value=''>Selecciona el tipus de document</option><option value='NIF'>NIF espanyol</option><option value='02'>NIF-IVA</option><option value='03'>Passaport</option><option value='04'>Document oficial d’identitat</option><option value='05'>Certificat de residència</option><option value='06'>Altre document probatori</option></select></div>
                        <div class='uc004-field'><label for='uc069-billing-id-country'>País del document estranger (no és el país del domicili)</label><input class='form-control' id='uc069-billing-id-country' type='text' maxlength='2'></div>
                        <div class='uc004-field uc004-wide'><label for='uc069-billing-document'>Número de document fiscal (opcional, només si cal corregir-lo en aquesta factura)</label><input class='form-control' id='uc069-billing-document' type='text' maxlength='20' autocomplete='off' spellcheck='false'></div>
                    </div>
                    <p class='uc004-note'>La correcció del document fiscal és exclusiva d’aquesta factura.</p>
                </section>
                <section class='uc004-form-section' id='uc004-contact-section'></section>
            </div>
        </div>
        <div class='uc004-footer uc004-footer-actions'><button id='back-pas-1' type='button' class='uc004-button uc004-outline'>Enrere</button><button id='continue-pas-3' type='button' class='uc004-button' disabled>Continua →</button></div>
    </section>
    <section id='genera-factura-pas-3' class='uc004-panel' hidden>
        <header class='uc004-panel-heading'><h2>Dades de la factura</h2></header>
        <div class='uc004-body'>
                <section class='uc004-form-section uc004-invoice-fields'>
                    <h3>Línies de la factura</h3>
                    <section class='uc004-concept-card uc004-wide' aria-labelledby='uc004-linked-line-title'>
                        <header class='uc004-concept-heading'><h4 id='uc004-linked-line-title'>Línia 1 · Curs</h4></header>
                        <div class='uc004-concept-body'>
                            <div class='uc004-field'><label for='concepte1'>Concepte</label><textarea class='form-control' id='concepte1' rows='2' maxlength='180'></textarea><textarea class='form-control' id='uc004-participant-detail' aria-label='Detalls del concepte' rows='2' maxlength='64000'></textarea></div>
                            <div class='uc004-concept-amounts'>
                                <div class='uc004-field uc004-amount'><label for='uc004-line-quantity'>Quantitat</label><input class='form-control' id='uc004-line-quantity' type='text' inputmode='numeric' maxlength='4' autocomplete='off'></div>
                                <div class='uc004-field uc004-amount'><label for='uc004-line-unit-price'>Import unitari (€)</label><input class='form-control' id='uc004-line-unit-price' type='text' inputmode='decimal' maxlength='14' autocomplete='off'></div>
                                <div class='uc004-field uc004-amount'><label for='uc004-line-total'>Import</label><output class='uc004-computed' id='uc004-line-total'></output></div>
                            </div>
                        </div>
                    </section>
                    <section class='uc004-concept-card uc004-wide' id='uc004-group-discount-row' hidden>
                        <header class='uc004-concept-heading'><h4>Línia 2</h4></header>
                        <div class='uc004-discount-line'><label for='uc004-group-discount'>Descompte de grup aplicat (€)</label><div class='uc004-discount-input'><span aria-hidden='true'>−</span><input class='form-control' id='uc004-group-discount' type='text' inputmode='decimal' autocomplete='off' disabled></div></div>
                    </section>
                    <div id='uc004-free-lines' class='uc004-wide'></div>
                    <div class='uc004-wide'><button id='uc004-add-line' type='button' class='uc004-button uc004-outline'>+ Afegeix una línia</button></div>
                    <div class='uc004-line-bottom uc004-wide'>
                        <p id='uc004-line-state' class='uc004-note' role='status' hidden></p>
                        <div class='uc004-totals-box'><div><label for='uc004-tax-base'>Base imposable</label><output id='uc004-tax-base'>—</output></div><div><label for='uc004-tax-total' id='uc004-tax-label'>IVA (exempt E1)</label><output id='uc004-tax-total'>—</output></div><div class='uc004-total-final'><label for='preu'>TOTAL FACTURA</label><output id='preu'>—</output></div></div>
                    </div>
                    <fieldset class='uc004-electronic-choice uc004-wide'><legend>Es tracta d'una factura electrònica?</legend><div class='uc004-segmented'><label><input id='uc004-e-fact' name='uc004-electronic' type='radio' value='1'><span>Sí</span></label><label><input id='uc004-e-fact-no' name='uc004-electronic' type='radio' value='0' checked><span>No</span></label></div></fieldset>
                    <div class='apartat uc004-field uc004-wide'><label for='observacions'>Observacions</label><input type='text' class='form-control' id='observacions' name='observacions' value='Factura abans de realitzar pagament'/></div>
                </section>
            <div id='uc004-preview-status' class='uc004-note uc004-preview-status' role='status' aria-live='polite'></div>
        </div>
        <div class='uc004-footer uc004-footer-actions'><button id='back-pas-2' type='button' class='uc004-button uc004-outline'>Enrere</button><button id='continue-pas-4' type='button' class='uc004-button' disabled>Previsualitza</button></div>
    </section>
    <section id='genera-factura-pas-4' class='uc004-panel' hidden>
        <header class='uc004-panel-heading'><h2>Previsualització</h2></header>
        <div class='uc004-body'><div id='uc004-review-status' class='uc004-note uc004-preview-status' role='status' aria-live='polite'></div></div>
        <div class='uc004-footer uc004-footer-actions'><button id='back-pas-3' type='button' class='uc004-button uc004-outline'>Enrere</button><button id='uc004-confirm-issue' type='button' class='uc004-button' disabled>Genera factura</button></div>
    </section>
    <section id='genera-factura-pas-5' class='uc004-panel' hidden>
        <header class='uc004-panel-heading'><h2>Resultat</h2></header>
        <div class='uc004-body'></div>
        <div class='uc004-footer'></div>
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
        return $developer ? str_replace("id='uc004-workspace'", "id='uc004-workspace' data-uc004-developer='1'", $html) : $html;
    }
}
