function claimCsrfToken() {
	var meta = document.querySelector('meta[name="csrf-token-claim-payment"]');
	return meta ? (meta.getAttribute('content') || '') : '';
}

let urlPagina = window.location.pathname.split('?')[0];
let path = "https://intranet.prisma.cat/ajax/";

/* Consulta el codi del main */
var requestMain = $.ajax({
	url: "https://intranet.prisma.cat/ajax/mostrarMain_v5.php",
	method: "GET",
	data: { url : urlPagina },
	dataType: "html"
});

requestMain.done(function( message ) {
	$('.mainpanel').html(message);

	/* Consulta les reclamacions amb una ordenacio */

	activaFuncionsTaula();

});

requestMain.fail(function( jqXHR, textStatus, errorThrown ) {
	errorFunction( jqXHR, textStatus, errorThrown, "Hi ha hagut un error en el request Main: " );
});

function activaOrderBy() {
	//Quan es clica per ordenar, si la columna clicada està ordenada ascendentment,
	//s'odrenarà descententment, sino s'ordenarà per la columna marcada asc.
	$('#reclamacions .table-order').on('click', '.sorting', function() {
		var id = $(this).attr('id').substr(3, $(this).attr('id').length);
		if ($(this).hasClass('asc'))
			vistaReclamacioOrdenada(id, 0);
		else
			vistaReclamacioOrdenada(id, 1);
	});
}

function activaButtonUpd() {
	$('#reclamacions').on('click', '#upd-claim', function() {
		var idInsc = $(this).attr('id').split('-')[1];
		confirmaReclamacio(idInsc);
	});
}

function activaMarcatge() {
	var textBoto = "SÍ <i class='material-icons mx-1' title='reclama'>sentiment_very_satisfied</i>";
	var textBotoNo = "NO <i class='material-icons mx-1' title='reclama'>sentiment_very_dissatisfied</i>";
	$('#reclamacions').on("click", ".marcat", function(e) {
		$(this).html(textBotoNo);
		$(this).addClass("no_marcat lightRed");
		$(this).removeClass("marcat lightGreen");
	});
	$('#reclamacions').on("click", ".no_marcat", function(e) {
		$(this).html(textBoto);
		$(this).addClass("marcat lightGreen");
		$(this).removeClass("no_marcat lightRed");
	});
}

function activaModalResponsable() {
	$('.tipus.lightOrange').addClass('pointer');
	$('.tipus.lightRose').addClass('pointer');
	$('#reclamacions').on('click', '.tipus', function() {
		if ( ($(this).hasClass('lightOrange') || $(this).hasClass('lightRose')) ) {
			var idInsc = $(this).attr('id').split('-')[2];
			var tipusInsc = $(this).attr('id').split('-')[3];
			mostrarModalLoading();
			mostrarModalResponsable(idInsc, tipusInsc);
		}
	});
}

function activaFuncionsTaula() {
	activaOrderBy();
	activaButtonUpd();
	activaMarcatge();
	activaModalResponsable();
}

function mostrarModalResponsable(id, tipus) {
	var upd = $.ajax({
		url: path + "facturacio/viewModalResp.php",
		method: "GET",
		data: {
			idInsc : id,
			tipusInsc : tipus
		},
		dataType: "html"
	});

	upd.done(function( res ) {
	   	 if ( res.toLowerCase().includes("error") ) {
				afegirHeaderModalError("Alerta!");
				afegirTextModalError(res);
				amagarLoadingModal();
				mostrarModalError();

				$('#modalErrors').on('click', '.btn-danger', function() {
					amagarModalError();
				});
				$('#modalErrors').on('click', '.close', function() {
					amagarModalError();
				});
			}
			else {
				amagarLoadingModal();
				$("#modalResponsable .modal-body").html(res);
				bootstrap.Modal.getOrCreateInstance(document.getElementById('modalResponsable')).show();

				$('#modalResponsable').on('click', '.btn-success', function() {
					bootstrap.Modal.getInstance(document.getElementById('modalResponsable')).hide();
				});
				$('#modalResponsable').on('click', '.close', function() {
					bootstrap.Modal.getInstance(document.getElementById('modalResponsable')).hide();
				});
			}
	});

	upd.fail(function( jqXHR, textStatus, errorThrown ) {
		rerrorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error a l'hora d'actualitzar reclamacions': " );
	});
}

function vistaReclamacioOrdenada(orderBy, asc) {
	$('#reclamacions').off();
	$('#reclamacions .table-order').off();

	mostrarModalLoading();

	/* Consulta les reclamacions amb una ordenacio */
	var req = $.ajax({
		url: path + "facturacio/showMePeopleLastClaimPay.php",
		method: "GET",
		data: {
			orderBy: orderBy,
			asc: asc
		},
		dataType: "html"
	});

	req.done(function( res ) {
		$('#reclamacions .table').html(res);
		// $('#reclamacions').show();
		amagarLoadingModal();
		activaOrderBy();
		activaButtonUpd();
	});

	req.fail(function( jqXHR, textStatus, errorThrown ) {
		rerrorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error a l'hora de cercar les reclamacions: " );
	});
}

function confirmaReclamacio() {
	mostrarModalLoading();
	//Si no existeix algun element marcat
	if ( $('#reclamacions .marcat').length == 0 ) {
		afegirHeaderModalError("Alerta");
		afegirTextModalError("No has marcat cap reclamació/baixa");
		mostrarModalError();
	}
	else {
		$('#reclamacions .marcat').each(function(i,v) {
			var idButton = $(this).attr('id');
			var idInsc = idButton.split("-")[1];
			var msgsError = '';

			var upd = $.ajax({
				url: path + "facturacio/updLastClaimPay.php",
				method: "POST",
				data: {
					idInsc : idInsc,
					csrfToken : claimCsrfToken(),
					requestId : claimMutationRequestId('FINAL', idInsc)
				},
				dataType: "html"
			});

			upd.done(function( res ) {
				if ( res.toLowerCase().includes("error") ) {
					claimMutationReset('FINAL', idInsc);
					msgsError += "<p>Hi ha hagut un error a l'hora d'actualitzar el registre <strong>"+idInsc+"</strong></p>";
				}

				if ($("#reclamacions .marcat").length-1 === i) {
					if ( msgsError != '' ) {
						afegirHeaderModalError("Alerta!");
						afegirTextModalError(msgsError);
						amagarLoadingModal();
						mostrarModalError();

						$('#modalErrors').on('click', '.btn-danger', function() {
							amagarModalError();
						});
						$('#modalErrors').on('click', '.close', function() {
							amagarModalError();
						});
					}
					else {
						afegirHeaderModalSuccess("Genial!");
						afegirTextModalSuccess("S'han enviat i actualitzat totes les reclamacions sense problemes!");
						amagarLoadingModal();
						mostrarModalSuccess();

						$('#modalSuccess').on('click', '.btn-success', function() {
							amagarModalSuccess();
							reloadUrl();
						});
						$('#modalSuccess').on('click', '.close', function() {
							amagarModalSuccess();
							reloadUrl();
						});
					}
				}
			});

			upd.fail(function( jqXHR, textStatus, errorThrown ) {
				claimMutationReset('FINAL', idInsc);
				rerrorFunction( jqXHR, textStatus, errorThrown,
					"Hi ha hagut algun error a l'hora d'actualitzar reclamacions': " );
			});

		});


	}
}
