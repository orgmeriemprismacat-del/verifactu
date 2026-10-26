<?php

declare(strict_types=1);

/** Initial UC-001 markup only. No legacy dispatch, serialized Intranet or writes. */
final class Uc001InvoicePageView
{
    public const ROUTE = '/alumnes/factura/';

    public static function render(): string
    {
        // Selectively derived from Intranet::__mostrarPage_Alumnes_ConsultaFactura.
        // Keep the IDs and containers consumed by the already staged invoice JS.
        return <<<'HTML'
<div class="p-3">
    <div class="breadcrump d-flex align-items-center pb-2 border-bottom">
        <button type="button" class="btn-menu d-flex text-white border-0 background-prisma align-items-center justify-content-center mr-3 rounded-circle" aria-label="Obre/tanca el menú">
            <i class="material-icons" aria-hidden="true">more_vert</i>
        </button>
        <h1 class="d-flex align-items-center">Consulta de factures</h1>
        <a href="/factures-historiques.php" class="ml-3">Documents històrics</a>
        <a href="/factura-tractament.php" class="ml-3">Revisar tractament d’una factura</a>
    </div>
</div>
<div id="content-page" class="px-3 py-2">
    <div id="mostrar-factura" class="card card-blau mt-0">
        <div class="d-flex flex-column justify-content-center align-items-center w-100 text-center border-bottom card-header hide">
            <p class="title font-weight-bold text-center py-3 mb-0 align-items-center justify-content-center d-flex">CERCA <i class="material-icons ml-1" aria-hidden="true">search</i></p>
        </div>
        <div class="card-body px-0">
            <div class="d-flex flex-column flex-md-row justify-content-center align-items-center">
                <div class="d-flex flex-column flex-sm-row justify-content-center align-items-center w-100">
                    <div class="form-group field-wrap position-relative mb-0 p-1 w-100"><label for="dni">NIF/NIE</label><input type="text" class="form-control" id="dni" name="dni" value=""></div>
                    <div class="form-group field-wrap position-relative mb-0 p-1 w-100"><label for="email">Email</label><input type="text" class="form-control" id="email" name="email" value=""></div>
                </div>
                <div class="d-flex flex-column flex-sm-row justify-content-center align-items-center w-100">
                    <div class="form-group field-wrap position-relative mb-0 p-1 w-100"><label for="fact-rel">Factura relacionada</label><input type="text" class="form-control" id="fact-rel" name="fact-rel" value=""></div>
                    <div class="form-group field-wrap position-relative mb-0 p-1 w-100"><label for="fact-num">Núm. factura</label><input type="text" class="form-control" id="fact-num" name="fact-num" value=""></div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-center align-items-center">
            <button type="button" id="cercar-factura" class="boto-blau px-4 d-flex">Cerca <i class="material-icons ml-1" aria-hidden="true">search</i></button>
        </div>
    </div>
    <div id="resultats-cerca" class="card card-blau mt-5" style="display: none"></div>
</div>
HTML;
    }
}
