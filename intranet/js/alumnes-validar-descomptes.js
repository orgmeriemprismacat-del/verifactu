let urlPagina = window.location.pathname.split('?')[0];
let path = "/ajax/";

function obtenirCsrfValidarDescomptes() {
	const meta = document.querySelector('meta[name="csrf-token-validar-descomptes"]');
	return meta ? meta.getAttribute('content') : '';
}

function nouRequestIdValidarDescompte() {
	if (window.crypto && typeof window.crypto.randomUUID === 'function') {
		return window.crypto.randomUUID();
	}
	return 'valid-desc-' + Date.now() + '-' + Math.random().toString(16).slice(2);
}

// UC-019: la mateixa decisió conserva requestId després d'un timeout/KO ambigu.
// El cache és de pàgina, no és un journal durable ni resol recàrregues del navegador.
const uc019RequestsPendents = Object.create(null);
function requestIdReintentUsoc(idInsc, verificat) {
	const key = String(idInsc);
	const anterior = uc019RequestsPendents[key];
	if (anterior) {
		return anterior.verificat === verificat ? anterior.requestId : null;
	}
	const requestId = nouRequestIdValidarDescompte();
	uc019RequestsPendents[key] = { verificat, requestId };
	return requestId;
}
function alliberarRequestIdUsoc(idInsc, requestId) {
	const key = String(idInsc);
	if (uc019RequestsPendents[key] && uc019RequestsPendents[key].requestId === requestId) {
		delete uc019RequestsPendents[key];
	}
}

/* Cada vegada que es faci una crida d'un ajax, s'executarà la funció mostrarModalLoading().
Cada vegada que finalitza la crida d'un ajax, s'executarà la funció amagarLoadingModal(). */
$(document).bind("ajaxSend", function(){
	mostrarModalLoading();
}).bind("ajaxComplete", function(){
	amagarLoadingModal();
});

/* Consulta el codi del main */
var requestMain = $.ajax({
	url: path + "mostrarMain.php",
	method: "GET",
	data: { url : urlPagina },
	dataType: "html"
});

requestMain.done(function( message ) {
	$('.mainpanel').html(message);


	/* TODO FUNCTION CLICK CANVIAR D'ESTAT AVÍS
		Mentre es cliqui sobre el botó d'Avís es canvii entre estat SÍ i NO
	*/
	$("#inscripcions").on("click", ".descompte-valid", function(e) {
		if ( $(this).hasClass("lightGreen") ) {
			$(this).addClass('lightRed');
			$(this).removeClass('lightGreen');
			$(this).html("NO <i class='material-icons mx-1' title='Descompte aplicable'>sentiment_very_dissatisfied</i>");
		}
		else if ( $(this).hasClass("lightRed") ) {
			$(this).addClass('lightGreen');
			$(this).removeClass('lightRed');
			$(this).html("SÍ <i class='material-icons mx-1' title='Descompte aplicable'>sentiment_satisfied_alt</i>");
		}
	});
	/* TODO FUNCTION CLICK CANVIAR D'ESTAT AVÍS
		Mentre es cliqui sobre el botó d'Avís es canvii entre estat SÍ i NO
	*/
	$("#inscripcions_recent_titulat").on("click", ".resguard-valid", function(e) {
		if ( $(this).hasClass("lightGreen") ) {
			$(this).addClass('lightRed');
			$(this).removeClass('lightGreen');
			$(this).html("NO <i class='material-icons mx-1' title='Professor novell'>sentiment_very_dissatisfied</i>");
		}
		else if ( $(this).hasClass("lightRed") ) {
			$(this).addClass('lightGreen');
			$(this).removeClass('lightRed');
			$(this).html("SÍ <i class='material-icons mx-1' title='Professor no novell'>sentiment_satisfied_alt</i>");
		}
	});

	/* TODO FUNCTION CLICK SEND
		Quan es clica sobre el botó de enviar correus, s'enviarà un correu d'avís als alumnes marcats com avís SÍ
	*/
	$("#inscripcions").on("click", ".validat", function(e) {
		var idValidat = $(this).attr('id').split("-");
		var idInsc = idValidat[1];

		var valid = 1;
		if ( $('#validar-descompte-' + idInsc).hasClass('lightRed') ) valid = 0;

		var $actionButton = $(this);
		if ($actionButton.data('uc020-pending') === true) return;
		$actionButton.data('uc020-pending', true).prop('disabled', true);
		var requestId = requestIdReintentUsoc(idInsc, valid);
		if (requestId === null) {
			$actionButton.data('uc020-pending', false).prop('disabled', false);
			afegirHeaderModalError("Decisió pendent de conciliació");
			afegirTextModalError("Reintenta la mateixa decisió abans de canviar-ne el sentit, o consulta l'estat al SIF.");
			mostrarModalError();
			return;
		}

		var request = $.ajax({
			url: path + "alumnes/sendMsgValidatCurosDescomptes.php",
			global: false,
			method: "POST",
			data: {
				idInsc: idInsc,
				verificat: valid,
				csrfToken: obtenirCsrfValidarDescomptes(),
				requestId: requestId,
				responseFormat: "json"
			},
			dataType: "json"
		});
		request.done(function( response ) {
			if (response && response.ok === true) {
				alliberarRequestIdUsoc(idInsc, requestId);
				afegirHeaderModalSuccess(response.status === 'ALREADY_APPLIED' ? "Decisió ja aplicada" : "Canvi aplicat!");
				afegirTextModalSuccess(response.message || "La decisió s'ha aplicat correctament.");
				mostrarModalSuccess();
				return;
			}

			$actionButton.data('uc020-pending', false).prop('disabled', false);
			if (response && [401, 403, 405, 422].includes(Number(response.httpStatus))) {
				alliberarRequestIdUsoc(idInsc, requestId);
			}
			afegirHeaderModalError("Alerta!");
			afegirTextModalError((response && response.message) || "No s'ha pogut aplicar la decisió de descompte.");
			mostrarModalError();
		});
		request.fail(function( jqXHR, textStatus, errorThrown ) {
			$actionButton.data('uc020-pending', false).prop('disabled', false);
			// 401/403/405/422 són rebutjos previs a la mutació; 409/5xx/timeout no.
			if ([401, 403, 405, 422].includes(Number(jqXHR.status))) {
				alliberarRequestIdUsoc(idInsc, requestId);
			}
			var response = jqXHR.responseJSON || null;
			if (response && response.message) {
				afegirHeaderModalError("Alerta!");
				afegirTextModalError(response.message);
				mostrarModalError();
				return;
			}
			errorFunction( jqXHR, textStatus, errorThrown,
					"Hi ha hagut un error a l'hora d'aplicar la decisió de descompte: ");
		});
	});
	/* TODO FUNCTION CLICK SEND
		Quan es clica sobre el botó de enviar correus, s'enviarà un correu d'avís als alumnes marcats com avís SÍ
	*/
	$("#inscripcions_recent_titulat").on("click", ".validatResguard", function(e) {
		var idValidat = $(this).attr('id').split("-");
		var idInsc = idValidat[1];

		var valid = 1;
		if ( $('#validar-resguard-' + idInsc).hasClass('lightRed') ) valid = 0;

		var request = $.ajax({
			url: path + "alumnes/sendMsgValidatProfessorNovell.php",
			global: false,
			method: "POST",
			data: {
				idInsc: idInsc,
				verificat: valid,
				csrfToken: obtenirCsrfValidarDescomptes(),
				requestId: nouRequestIdValidarDescompte()
			},
			dataType: "html"
		});
		request.done(function( msg ) {
			if ( !msg.toLowerCase().includes("error") ) {
				afegirHeaderModalSuccess("Canvi aplicat!");
				afegirTextModalSuccess(msg);
				mostrarModalSuccess();
			}
			else {
				afegirHeaderModalError("Alerta!");
				afegirTextModalError("<p>Hi ha hagut un error a l'hora d'enviar el missatge de validació</p>" + msg);
				mostrarModalError();
			}
		});
		request.fail(function( jqXHR, textStatus, errorThrown ) {
			errorFunction( jqXHR, textStatus, errorThrown,
					"Hi ha hagut un error a l'hora d'enviar el missatge d'avís': ");
		});
	});
});

requestMain.fail(function( jqXHR, textStatus, errorThrown ) {
	errorFunction( jqXHR, textStatus, errorThrown, "Hi ha hagut un error en el request Main: " );
});
