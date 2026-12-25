<?php
declare(strict_types=1);

/** UC004 initial markup only; no connectors, serialized Intranet, queries or mutations.
 * Selectively derived from Intranet::mostrarFacturaAbansPagarDev and its static helpers.
 * The caller must enforce the existing DEV switch, session, origin and READ ACL.
 */
final class Uc004InvoiceBeforePaymentPageView
{
    public static function render(): string
    {
        return <<<'HTML'
<div class='p-3'><div class='breadcrump d-flex align-items-center pb-2 border-bottom'>
    <button type='button' class='btn-menu d-flex text-white border-0 background-prisma align-items-center justify-content-center mr-3 rounded-circle' aria-label='Obre/tanca el menú'><i class='material-icons' aria-hidden='true'>more_vert</i></button>
    <h1>Alumnes / Generar factura abans de pagar</h1>
</div></div>
<div id='content-page' class='px-3 py-2'>
<div id='genera-factura-pas-1' class='card card-blau'>
			<div class='d-flex flex-column justify-content-center align-items-center
			w-100 text-center border-0 card-header'>
				<p class='title font-weight-bold text-center py-3 mb-0 align-items-center justify-content-center d-flex'>
					CERCA LES INSCRIPCIONS <i class='material-icons ml-1'>search</i>
				</p>
			</div>
			<div class='card-body p-0'>
				<p>Busca les <strong>inscripcions relacionades</strong> amb la <strong>factura</strong>
				a partir del <strong>NIF/NIE</strong> i afegeix-la com una inscripció relacionada a
				la factura a partir del botó + que trobaràs a cada registe a l'última columna.</p>

				<div class='d-flex flex-column flex-md-row justify-content-center align-items-center mb-3'>
					<div class='d-flex flex-column flex-sm-row justify-content-center align-items-center w-100'>
						<div class='form-group field-wrap position-relative mb-0 p-1 w-100'><label for='dni'>NIF/NIE</label><input type='text' class='form-control' id='dni' name='dni' value=''/></div>
					</div>
					<button id='cercar-alumne' role='button' class='boto-blau px-4 d-flex ml-md-2'>
						Cerca
						<i class='material-icons ml-1'>search</i>
					</button>
				</div>
				<div id='resultats-cerca' class='d-flex flex-column flex-md-row justify-content-center align-items-center'>

				</div>
			</div>
			<div class='card-footer d-flex flex-column justify-content-center align-items-center'>
				<p class='titol-apartat'>INSCRIPCIONS RELACIONADES AMB LA FACTURA A GENERAR</p>
				<div id='insc-rel-fact-rel' class='d-flex flex-column flex-sm-row align-items-center justify-content-center w-100'>
					<p>No hi ha inscripcions relacionades amb la factura a generar.</p>
				</div>
				<div class='d-flex flex-column flex-md-row justify-content-center align-items-center'>
					<button id='continue-pas-2' role='button' class='boto-blau px-4 d-flex'>
						Continua
						<i class='material-icons ml-1'>double_arrow</i>
					</button>
				</div>
			</div>
		</div>
		<div id='genera-factura-pas-2' class='card card-blau' style='display: none'>
			<div class='d-flex flex-column justify-content-center align-items-center
			w-100 text-center border-0 card-header'>
				<p class='title font-weight-bold text-center py-3 mb-0 align-items-center justify-content-center d-flex'>
					OMPLE LES DADES DE LA FACTURA <i class='material-icons ml-1'>edit</i>
				</p>
			</div>
			<div class='card-body px-0'>
				<div class='apartat flex-column flex-md-row justify-content-center align-items-center mb-2'>
					<div class='una-fila d-flex flex-column flex-sm-row justify-content-center align-items-center w-100'>
						<div class='form-group field-wrap position-relative mb-0 p-1 w-100'><label>Entitat</label><div id='entitat-dispo' class='select d-flex flex-column justify-content-center position-relative m-0'><span class='element-selected font-weight-normal w-100'></span><ul class='select-list position-absolute ps' style='display: none;'></ul><i class='material-icons ml-1 triangle-inferior position-absolute fa-angle-down'>arrow_drop_down</i></div></div>
					</div>
				</div>
				<div class='apartat d-flex flex-column flex-md-row justify-content-center align-items-center mb-2'>
					<div class='una-fila d-flex flex-column flex-sm-row justify-content-center align-items-center w-100'>
						<div class='form-group field-wrap position-relative mb-0 p-1 w-100'><label for='concepte1' class='active'>Concepte1</label><textarea class='form-control edit' id='concepte1' readonly></textarea></div>
					</div>
				</div>
				<div class='apartat d-flex flex-column flex-md-row justify-content-center align-items-center mb-2'>
					<div class='una-fila d-flex flex-column flex-sm-row justify-content-center align-items-center w-100'>
						<div class='form-group field-wrap position-relative mb-0 p-1 w-100'><label class='active'>Preu</label><div class='form-control' id='preu' aria-readonly='true'></div></div>
					</div>
				</div>
				<div class='apartat d-flex flex-column flex-md-row justify-content-center align-items-center mb-2'>
					<div class='una-fila d-flex flex-column flex-sm-row justify-content-center align-items-center w-100'>
						<div class='form-group field-wrap position-relative mb-0 p-1 w-100'><label for='observacions'>Observacions</label><input type='text' class='form-control edit' id='observacions' name='observacions' value='Factura abans de realitzar pagament'/></div>
					</div>
				</div>
			</div>
			<div class='card-footer d-flex flex-column justify-content-center align-items-center'>
				<div class='d-flex flex-column flex-md-row justify-content-center align-items-center'>
					<button id='continue-pas-3' role='button' class='boto-blau px-4 d-flex'>
						Genera factura
						<i class='material-icons ml-1'>double_arrow</i>
					</button>
				</div>
			</div>
		</div>
		<div id='genera-factura-pas-3' class='card card-blau' style='display: none'>
			<div class='d-flex flex-column justify-content-center align-items-center
				w-100 text-center border-0 card-header'>
				<p class='title font-weight-bold text-center py-3 mb-0 align-items-center
				justify-content-center d-flex'>DADES FACTURA</p>
			</div>
			<div class='card-body px-0'>
			</div>
			<div class='card-footer d-flex flex-column justify-content-center align-items-center' style='display: none'>
				<p class='titol-apartat'>INSCRIPCIONS RELACIONADES AMB LA FACTURA A GENERAR</p>
			</div>
		</div>
		<div class='modal fade in' id='modalConsultaFactura' tabindex='-1' role='dialog'
		aria-labelledby='modalConsultaFacturaTitle' style='display: none;' aria-hidden='true'>
			<div class='modal-dialog modal-dialog-centered modal-notify modal-scroll modal-info' role='document'>
				<div class='modal-content w-100 p-4 mh-100 ps2'>
					<div class='modal-header border-0 d-flex justify-content-center align-items-center position-relative p-0'>
						<p class='modal-title font-weight-bold text-center'></p>
						<button type='button' class='close' data-dismiss='modal'>×</button>
					</div>
					<div class='modal-body p-0 text-center'></div>
					<div class='modal-footer border-0 d-flex align-items-center justify-content-center p-0'>
						<a role='button' class='btn btn-info download-factura' aria-label='Descarrega factura'>Descarrega</a>
					</div>
				</div>
			</div>
		</div>
<div class='modal modalLoading' id='modalLoading' tabindex='-1' role='dialog'
		aria-labelledby='modalLoading' style='display: none;' aria-hidden='true'>
			<div class='modal-dialog modal-dialog-centered' role='document'>
				<div class='modal-content w-100 border-0'>
					<div class='modal-body'>
						<div class='loading-wrapper'>
							<div class='loading-text'>Buscant...</div>
							<div class='loading-content'></div>
						</div>
					</div>
				</div>
			</div>
		</div>
<div class='modal fade in' id='modalErrors' tabindex='-1' role='dialog'
			aria-labelledby='modalErrorsTitle' style='display: none;' aria-hidden='true'>
			<div class='modal-dialog modal-dialog-centered modal-notify modal-scroll modal-danger' role='document'>
				<div class='modal-content w-100 p-4 mh-100 ps2'>
					<div class='modal-header border-0 d-flex flex-column
						justify-content-center align-items-center position-relative p-0'>
						<img src='/img/wrong.png' class='w-25 mb-4' />
						<p class='modal-title font-weight-bold text-center text-danger'>Ooops..</p>
						<button type='button' class='close' data-dismiss='modal'>×</button>
					</div>
					<div class='modal-body pt-2 text-center'></div>
					<div class='modal-footer border-0 d-flex align-items-center justify-content-center p-0'>
						<a role='button' class='btn btn-danger' aria-label='Close' data-dismiss='modal'>Tanca</a>
					</div>
				</div>
			</div>
		</div>
<div class='modal fade in' id='modalSuccess' tabindex='-1' role='dialog'
			aria-labelledby='modalSuccessTitle' style='display: none;' aria-hidden='true'>
			<div class='modal-dialog modal-dialog-centered modal-notify modal-scroll modal-success' role='document'>
				<div class='modal-content w-100 p-4 mh-100 ps2'>
					<div class='modal-header border-0 d-flex flex-column
						 justify-content-center align-items-center position-relative p-0'>
						<img src='/img/ok.png' class='w-25 mb-4' />
						<p class='modal-title font-weight-bold fw-bold text-center'></p>
						<button type='button' class='close' data-dismiss='modal'>×</button>
					</div>
					<div class='modal-body p-0 text-center'></div>
					<div class='modal-footer border-0 d-flex align-items-center justify-content-center p-0'>
						<a role='button' class='btn btn-success' aria-label='Close' data-dismiss='modal'>Tanca</a>
					</div>
				</div>
			</div>
		</div>
</div>
HTML;
    }
}
