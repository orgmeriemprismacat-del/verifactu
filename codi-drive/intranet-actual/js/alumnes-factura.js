let urlPagina = window.location.pathname.split('?')[0];
let veureUnaFactura = "";
let path = window.location.origin + "/ajax/";
let uc007SearchGeneration = 0;
let uc007SifSearchRequest = null;
let uc007LegacySearchRequest = null;
let uc005RectificationConfig = window.sifUc005RectificationConfig || { enabled: false, csrf: '' };
let uc074ClassificationConfig = window.sifUc074ClassificationConfig || { enabled: false, csrf: '' };

window.uc074ApproveFiscalRectification = function(request) {
	if (uc074ClassificationConfig.enabled !== true ||
		!/^[a-f0-9]{64}$/i.test(String(uc074ClassificationConfig.csrf || ''))) {
		return $.Deferred().reject({
			status: 403,
			responseJSON: { error: 'El flux UC-074 no està habilitat en aquesta pantalla.' }
		}).promise();
	}

	return $.ajax({
		url: path + "alumnes/sifClassificarCorreccioFiscal.php",
		method: "POST",
		contentType: "application/json; charset=utf-8",
		dataType: "json",
		headers: {
			"X-CSRF-Token": uc074ClassificationConfig.csrf,
			"X-Requested-With": "XMLHttpRequest"
		},
		data: JSON.stringify({
			action: "approve_rectification",
			uuid_factura: String((request || {}).uuid_factura || ''),
			correction: (request || {}).correction || {},
			approval: (request || {}).approval || {}
		})
	});
};

window.uc005SifRectificationPreview = function(request) {
	return uc005RectificationRequest('preview', request || {});
};

window.uc005SifRectificationConfirm = function(request) {
	return uc005RectificationRequest('confirm', request || {});
};

function uc005RectificationRequest(action, request) {
	if (uc005RectificationConfig.enabled !== true ||
		!/^[a-f0-9]{64}$/i.test(String(uc005RectificationConfig.csrf || ''))) {
		return $.Deferred().reject({
			status: 403,
			responseJSON: { error: 'El flux UC-005 no està habilitat en aquesta pantalla.' }
		}).promise();
	}

	var payload = {
		action: action,
		uuid_factura: String(request.uuid_factura || ''),
		correction: request.correction || {},
		classification_event_uuid: String(request.classification_event_uuid || '')
	};

	if (action === 'confirm')
		payload.expected_fingerprint = String(request.expected_fingerprint || '');

	return $.ajax({
		url: path + "alumnes/sifRectificarFactura.php",
		method: "POST",
		contentType: "application/json; charset=utf-8",
		dataType: "json",
		headers: {
			"X-CSRF-Token": uc005RectificationConfig.csrf,
			"X-Requested-With": "XMLHttpRequest"
		},
		data: JSON.stringify(payload)
	});
}

let hashUrl = null;
let tipusCerca = null;

if ( window.location.hash.split('#')[1]) {
	tipusCerca = window.location.hash.split('#')[1].split('/')[1];
	hashUrl = window.location.hash.split('#')[1].split('/')[2];
}

/* Compatibilitat amb enllaços previs ?uuid_factura=...; el format canònic és #/uuid/... */
if ((hashUrl == null || hashUrl === '') && typeof URLSearchParams !== 'undefined') {
	var queryUuid = new URLSearchParams(window.location.search).get('uuid_factura');
	if (queryUuid) {
		tipusCerca = 'uuid';
		hashUrl = queryUuid;
	}
}

/* Cada vegada que es faci una crida d'un ajax, s'executarà la funció mostrarModalLoading().
Cada vegada que finalitza la crida d'un ajax, s'executarà la funció amagarLoadingModal(). */
// $(document).bind("ajaxSend", function(){
// 	mostrarModalLoading();
// }).bind("ajaxComplete", function(){
// 	amagarLoadingModal();
// });

/* Consulta el codi del main */
var requestMain = $.ajax({
	url: path + "mostrarMain.php",
	method: "GET",
	data: { url : urlPagina },
	dataType: "html"
});

requestMain.done(function( message ) {

	$('.mainpanel').html(message);

	//quan es clica a qualsevol lloc fora del select, amago el desplegable
	$(window).click(function() {
		//amago el desplegable
		$('.select .select-list').hide();
		//retorno el triangle com esta per defecte
		var triangle = $('.select').find("i");
		triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
	});

	//quan estas focus en el camp, elimino el marcatge de l'input
	$('#content-page').on('focus', '.form-control', function() {
		$(this).parent().removeClass('element-cercat-marcat');
	});

	//marco el input de la cerca quan s'ha escrit alguna cosa en el camp
	$('#content-page').on('blur', '.form-control', function() {
		if ($(this).val().trim() == '')
			$(this).removeClass('element-cercat-marcat');
		else
			$(this).addClass('element-cercat-marcat');
	});

	$("#content-page .select").click(function(e) {
		e.stopPropagation();
		var lista = $(this).find("ul"),
			triangle = $(this).find("i");
		e.preventDefault();
		$(this).find("ul").toggle();
		if (lista.is(":hidden")) {
			triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
		} else {
			triangle.removeClass("fa-angle-down").addClass("fa-angle-up");
		}
	});
	$("#content-page .select").on("click", "li", function(e) {
		var texto = $(this).text(),
			element = $(this).parent().prev(),
			lista = $(this).closest("ul"),
			triangle = $(this).parent().next(),
			id = $(this).attr('id');
		e.preventDefault();
		e.stopPropagation();
		element.text(texto);
		lista.hide();
		triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
		$(this).parent().parent().prev().addClass('active');

		//marco el select de la cerca quan s'ha escrit alguna cosa en el camp
		if ( $(this).parent().parent().attr('id') == 'entitat-dispo')
			entitatMarcada = texto;
	});

	let dni = "",
		email = "",
		factRel = "",
		factNum = "",
		elementsCercats = "";

	/* Si premo la tecla ENTER, es reprodueix l'event de clicar del cercar-factura*/
	$("#mostrar-factura").keyup(function(evObject) {
		if (evObject.keyCode == 13) $('#cercar-factura').click();
	});

	/* Busco l'alumne o els diferents registres que poden coincidir amb la cerca */
	$('#cercar-factura').on('click', function() {
		mostrarModalLoading()
		dni = $('#dni').val().trim();
		email = $('#email').val().trim();
		factRel = $('#fact-rel').val().trim();
		factNum = $('#fact-num').val().trim();
		cercaPer = "RESULTATS DE LA CERCA PER ";
		elementsCercats = "";

		if ( dni == '' && email == '' && factRel == '' && factNum == '' ) {
			afegirHeaderModalError("Oops...!");
			afegirTextModalError("Omple un camp per poder fer la cerca");
			mostrarModalError();
		}
		else {
			if (dni != '')
				elementsCercats += "DNI «" + dni + "»";
			if (email != '') {
				if (elementsCercats != '')
					elementsCercats += " i ";
				elementsCercats += "E-MAIL «" + email + "»";
			}
			if (factRel != '') {
				if (elementsCercats != '')
					elementsCercats += " i ";
				elementsCercats += "FACTURA RELACIONADA «" + factRel + "»";
			}
			if (factNum != '') {
				if (elementsCercats != '')
					elementsCercats += " i ";
				elementsCercats += "NÚM. FACTURA «" + factNum + "»";
			}

			cercaPer += elementsCercats;

			/* UC-007: primer consulta SIF read-only; si no hi ha coincidències,
			es conserva el circuit llegat com a fallback temporal de migració. */
			if (typeof window.uc007SifSearch === 'function') {
				window.uc007SifSearch({
					dni: dni,
					email: email,
					factRel: factRel,
					factNum: factNum,
					cercaPer: cercaPer
				});
				return;
			}

			/* Cerca els usuaris amb les factures que el dni = dni o el email = email
			correspongui amb la inscripció relacionada amb la factura o la factura
			relacionada = factRel o el número de la factura = factNum */
			cercarFacturesLlegat(dni, email, factRel, factNum);

		}
	});

	if ( hashUrl != '' && hashUrl != null ) {
		var inputCerca = 'dni';

		if ( tipusCerca == 'dni' ) {
			inputCerca = 'dni';
		}
		if ( tipusCerca == 'factRel' ) {
			inputCerca = 'fact-rel';
		}
		if ( tipusCerca == 'factNum' ) {
			inputCerca = 'fact-num';
		}
		if ( tipusCerca == 'uuid' ) {
			mostrarModalLoading();
			window.uc007SifSearch({
				uuid: decodeURIComponent(hashUrl),
				dni: '',
				email: '',
				factRel: '',
				factNum: '',
				cercaPer: 'FACTURA SIF'
			});
		}
		else {
			$('#mostrar-factura #'+inputCerca).val(hashUrl);
			$('#mostrar-factura #'+inputCerca).prev().addClass('active');
			$('#cercar-factura').click();
		}
	}


});

requestMain.fail(function( jqXHR, textStatus, errorThrown ) {
	errorFunction( jqXHR, textStatus, errorThrown, "Hi ha hagut un error en el request Main: " );
});


/* UC-007 · Consulta SIF read-only amb fallback llegat */
window.uc007SifSearch = function(params) {
	var generation = ++uc007SearchGeneration;

	if (uc007SifSearchRequest && uc007SifSearchRequest.readyState !== 4)
		uc007SifSearchRequest.abort();
	if (uc007LegacySearchRequest && uc007LegacySearchRequest.readyState !== 4)
		uc007LegacySearchRequest.abort();

	var criteria = {};

	if (params.uuid)
		criteria.uuid_factura = params.uuid;
	if (params.factNum != '')
		criteria.num_visible = params.factNum;
	if (params.email != '')
		criteria.participant_email = params.email;
	if (params.factRel != '')
		criteria.factura_relacionada = params.factRel;
	if (params.dni != '')
		criteria.participant_document = params.dni;

	/* Si la combinació no es pot representar fidelment al SIF, mantenim el llegat. */
	if ($.isEmptyObject(criteria)) {
		cercarFacturesLlegat(params.dni, params.email, params.factRel, params.factNum, generation);
		return;
	}

	var request = $.ajax({
		url: path + "alumnes/sifFactures.php",
		method: "POST",
		contentType: "application/json; charset=utf-8",
		data: JSON.stringify({
			action: "search",
			criteria: criteria,
			limit: 50
		}),
		dataType: "json"
	});
	uc007SifSearchRequest = request;

	request.done(function(res) {
		if (generation !== uc007SearchGeneration)
			return;

		if (!res || res.ok !== true) {
			uc007MostrarError((res && res.error) ? res.error : "Resposta SIF no vàlida");
			return;
		}

		if (res.resolution === "FEATURE_DISABLED") {
			if (params.uuid) {
				uc007MostrarError("La consulta SIF està desactivada en aquest entorn");
				return;
			}
			cercarFacturesLlegat(params.dni, params.email, params.factRel, params.factNum, generation);
			return;
		}

		if (!Array.isArray(res.results) || res.results.length === 0) {
			if (params.uuid) {
				amagarLoadingModal();
				uc007MostrarError("No s'ha trobat la factura SIF sol·licitada");
				return;
			}
			cercarFacturesLlegat(params.dni, params.email, params.factRel, params.factNum, generation);
			return;
		}

		uc007RenderResultatsSif(res.results, params.cercaPer, res.has_more === true);
	});

	request.fail(function(jqXHR, textStatus) {
		if (generation !== uc007SearchGeneration || textStatus === "abort")
			return;

		amagarLoadingModal();
		var message = "No s'ha pogut consultar el SIF";
		if (jqXHR.responseJSON && jqXHR.responseJSON.error)
			message = jqXHR.responseJSON.error;
		uc007MostrarError(message);
	});
};

function cercarFacturesLlegat(dni, email, factRel, factNum, generation) {
	if (!generation)
		generation = ++uc007SearchGeneration;

	if (uc007LegacySearchRequest && uc007LegacySearchRequest.readyState !== 4)
		uc007LegacySearchRequest.abort();

	var request = $.ajax({
		url: path + "alumnes/consultaUsuarisFacturaRelacionada.php",
		method: "POST",
		data: {
			dni : dni,
			email : email,
			factRel : factRel,
			factNum : factNum
		},
		dataType: "html"
	});
	uc007LegacySearchRequest = request;

	request.done(function(dnies) {
		if (generation !== uc007SearchGeneration)
			return;

		let vectDnies = dnies.split('#');
		if (dnies.toLowerCase().includes("error")) {
			afegirHeaderModalError("Alerta");
			afegirTextModalError("Hi ha hagut un error a l'hora de fer la consulta d'usuaris");
			mostrarModalError();
			reloadUrl();
		}
		else if (dnies.includes("No") && dnies.includes("resultats")) {
			amagarLoadingModal();
			afegirHeaderModalError("Alerta");
			afegirTextModalError("No s'han trobat resultats");
			mostrarModalError();
		}
		else if (dnies.split('|').length > 2000) {
			amagarLoadingModal();
			afegirHeaderModalError("Alerta");
			afegirTextModalError("El volum de dades cercat és molt gran. Si us plau, afegeix algun filtre més per acotar el volum de dades");
			mostrarModalError();
		}
		else if (vectDnies.length < 2 || vectDnies[1].trim() === '') {
			amagarLoadingModal();
			afegirHeaderModalError("Alerta");
			afegirTextModalError("No s'han trobat resultats");
			mostrarModalError();
		}
		else {
			let vectDnies2 = vectDnies[1].split('|').filter(function(value) {
				return value.trim() !== '';
			});
			if (vectDnies2.length === 1)
				cercarUSuari(vectDnies2[0]);
			else
				mostraLlistatUsuaris(vectDnies2.join('|'), 'cog', 'asc');
		}
	});

	request.fail(function(jqXHR, textStatus, errorThrown) {
		if (generation !== uc007SearchGeneration || textStatus === "abort")
			return;

		amagarLoadingModal();
		if (typeof errorFunction === 'function')
			errorFunction(jqXHR, textStatus, errorThrown, "Hi ha hagut algun error a l'hora de fer la consulta d'usuaris: ");
	});
}

function uc007RenderResultatsSif(resultats, titol, hasMore) {
	var html = '<div class="apartat uc007-sif-results">';
	html += '<div class="apartat-header"><strong>' + uc007EscapeHtml(titol) + '</strong>';
	html += ' <span class="label label-info">SIF · només lectura</span></div>';
	if (hasMore === true) {
		html += '<div class="alert alert-warning mt-2" role="alert">';
		html += 'La cerca té més resultats dels que es poden mostrar. Afegeix algun filtre per veure un conjunt complet.';
		html += '</div>';
	}
	html += '<div class="table-responsive"><table class="table table-hover">';
	html += '<thead><tr><th>Factura</th><th>Tipus</th><th>Data</th><th>Receptor</th><th>Total</th><th>Factura</th><th>Cobrament</th><th>AEAT</th><th></th></tr></thead><tbody>';

	resultats.forEach(function(invoice) {
		var billing = invoice.billing || {};
		var totals = invoice.totals || {};
		html += '<tr>';
		html += '<td>' + uc007EscapeHtml(invoice.num_visible || '') + '</td>';
		html += '<td>' + uc007InvoiceKindHtml(invoice) + '</td>';
		html += '<td>' + uc007EscapeHtml(invoice.data_emissio || '') + '</td>';
		html += '<td>' + uc007EscapeHtml(billing.name || '') + '</td>';
		html += '<td>' + uc007EscapeHtml(totals.total || '') + '</td>';
		html += '<td>' + uc007EscapeHtml(invoice.estat_factura || '') + '</td>';
		html += '<td>' + uc007EscapeHtml(invoice.estat_cobrament || '') + '</td>';
		html += '<td>' + uc007EscapeHtml(invoice.estat_aeat || '');
		if (invoice.estat_aeat_divergent === true) {
			html += ' <span class="label label-warning" title="L’estat de factura i l’últim registre fiscal no coincideixen">revisar</span>';
		}
		html += '</td>';
		html += '<td><button type="button" class="btn btn-default btn-xs uc007-sif-info" data-uuid="' +
			uc007EscapeHtml(invoice.uuid_factura || '') + '">Informació</button></td>';
		html += '</tr>';
	});

	html += '</tbody></table></div></div>';
	$('#resultats-cerca').html(html).show();
	amagarLoadingModal();

	$('#resultats-cerca').off('click.uc007Sif').on('click.uc007Sif', '.uc007-sif-info', function() {
		var uuid = $(this).attr('data-uuid');
		uc007MostrarFacturaSif(uuid);
	});
}

function uc007MostrarFacturaSif(uuid) {
	mostrarModalLoading();

	var request = $.ajax({
		url: path + "alumnes/sifFactures.php",
		method: "POST",
		contentType: "application/json; charset=utf-8",
		data: JSON.stringify({
			action: "view",
			uuid_factura: uuid
		}),
		dataType: "json"
	});

	request.done(function(res) {
		amagarLoadingModal();
		if (!res || res.ok !== true) {
			uc007MostrarError((res && res.error) ? res.error : "Resposta SIF no vàlida");
			return;
		}

		$("#modalConsultaInformacio .modal-body").html(uc007RenderFacturaSif(res));
		uc074BindClassificationPanel(res);
		uc005BindRectificationPanel(res);
		$("#modalConsultaInformacio")
			.off('click.uc007Document')
			.on('click.uc007Document', '.uc007-sif-document-download', function() {
				uc007DescarregarDocumentSif(parseInt($(this).attr('data-document-id'), 10));
			})
			.off('click.uc007RelatedInvoice')
			.on('click.uc007RelatedInvoice', '.uc007-related-invoice', function() {
				var relatedUuid = String($(this).attr('data-uuid') || '');
				if (relatedUuid !== '') {
					uc007MostrarFacturaSif(relatedUuid);
				}
			});
		$("#modalConsultaInformacio").modal('show');
	});

	request.fail(function(jqXHR) {
		amagarLoadingModal();
		var message = "No s'ha pogut consultar la factura SIF";
		if (jqXHR.responseJSON && jqXHR.responseJSON.error)
			message = jqXHR.responseJSON.error;
		uc007MostrarError(message);
	});
}

function uc007RenderFacturaSif(res) {
	var invoice = res.invoice || {};
	var billing = invoice.billing || {};
	var totals = invoice.totals || {};
	var html = '<div class="uc007-sif-readonly">';
	html += '<p><span class="label label-info">SIF · només lectura</span> ' + uc007InvoiceKindHtml(invoice) + '</p>';
	html += '<h4>' + uc007EscapeHtml(invoice.num_visible || '') + '</h4>';
	html += '<dl class="dl-horizontal">';
	html += uc007Dl('UUID', invoice.uuid_factura);
	html += uc007Dl('Tipus', invoice.tipus_factura);
	html += uc007Dl('Data emissió', invoice.data_emissio);
	html += uc007Dl('Emesa abans de cobrament', invoice.is_before_payment === true ? 'Sí' : 'No');
	html += uc007Dl('Estat factura', invoice.estat_factura);
	html += uc007Dl('Estat cobrament', invoice.estat_cobrament);
	html += uc007Dl('Estat AEAT factura', invoice.estat_aeat_factura || invoice.estat_aeat);
	if (invoice.estat_aeat_registre)
		html += uc007Dl('Estat AEAT últim registre', invoice.estat_aeat_registre);
	if (invoice.estat_aeat_divergent === true)
		html += '<dt>AEAT</dt><dd><span class="label label-warning">Divergència a revisar</span></dd>';
	html += uc007Dl('E_FACT', invoice.e_fact);
	html += uc007Dl('Receptor', billing.name);
	html += uc007Dl('NIF/CIF', billing.nif);
	html += uc007Dl('Email', billing.email);
	html += uc007Dl('Total', totals.total);
	html += '</dl>';

	if (res.fiscal_record) {
		html += '<h5>Registre fiscal</h5><dl class="dl-horizontal">';
		html += uc007Dl('Ordre fiscal', res.fiscal_record.FISCAL_ORDER);
		html += uc007Dl('Tipus registre', res.fiscal_record.TIPUS_REGISTRE);
		html += uc007Dl('Estat AEAT registre', res.fiscal_record.ESTAT_AEAT);
		html += uc007Dl('Creat', res.fiscal_record.DATE_CREATED);
		html += uc007Dl('Enviat', res.fiscal_record.DATE_SENT);
		html += '</dl>';
	}

	if (Array.isArray(res.lines) && res.lines.length > 0) {
		html += '<h5>Línies</h5><div class="table-responsive"><table class="table table-condensed">';
		html += '<thead><tr><th>#</th><th>Concepte</th><th>Detall</th><th>Quantitat</th><th>Total</th></tr></thead><tbody>';
		res.lines.forEach(function(line) {
			html += '<tr>';
			html += '<td>' + uc007EscapeHtml(line.ORDRE || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(line.CONCEPTE || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(line.DETALL || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(line.QUANTITAT || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(line.TOTAL || '') + '</td>';
			html += '</tr>';
		});
		html += '</tbody></table></div>';
	}

	if (Array.isArray(res.resolved_relations) && res.resolved_relations.length > 0) {
		html += '<h5>Relacions SIF</h5><div class="table-responsive"><table class="table table-condensed">';
		html += '<thead><tr><th>Origen</th><th>ID</th><th>Relació</th><th>Factura relacionada</th><th>IDPAG</th><th>DS_ORDER</th><th>Visible alumne</th><th>Resolució</th></tr></thead><tbody>';
		res.resolved_relations.forEach(function(rel) {
			html += '<tr>';
			html += '<td>' + uc007EscapeHtml(rel.SOURCE_TYPE || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(rel.SOURCE_ID || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(rel.RELATION_TYPE || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(rel.FACTURA_RELACIONADA || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(rel.IDPAG || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(rel.DS_ORDER || '') + '</td>';
			html += '<td>' + ((parseInt(rel.VISIBLE_ALUMNE, 10) === 1) ? 'Sí' : 'No') + '</td>';
			html += '<td>' + uc007EscapeHtml(rel.RELATION_RESOLUTION || 'DIRECT') + '</td>';
			html += '</tr>';
		});
		html += '</tbody></table></div>';
	}

	if (Array.isArray(res.payments) && res.payments.length > 0) {
		html += '<h5>Moviments econòmics</h5><div class="table-responsive"><table class="table table-condensed">';
		html += '<thead><tr><th>Data</th><th>Tipus</th><th>Mètode</th><th>Import</th><th>Assignat</th><th>Estat</th></tr></thead><tbody>';
		res.payments.forEach(function(payment) {
			html += '<tr>';
			html += '<td>' + uc007EscapeHtml(payment.DATA_MOVIMENT || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(payment.TIPUS_MOVIMENT || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(payment.METODE || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(payment.IMPORT || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(payment.IMPORT_ASSIGNAT || '') + '</td>';
			html += '<td>' + uc007EscapeHtml(payment.ESTAT || '') + '</td>';
			html += '</tr>';
		});
		html += '</tbody></table></div>';
	}

	if (Array.isArray(res.rectifications) && res.rectifications.length > 0) {
		html += '<h5>Original ↔ rectificatives</h5><ul>';
		res.rectifications.forEach(function(rect) {
			var originalUuid = String(rect.UUID_FACTURA_RECTIFICADA || '');
			var rectificationUuid = String(rect.UUID_FACTURA_RECTIFICATIVA || '');
			var currentUuid = String(invoice.uuid_factura || '');
			var relatedUuid = currentUuid === rectificationUuid ? originalUuid : rectificationUuid;
			var relatedLabel = currentUuid === rectificationUuid ? 'Obrir original' : 'Obrir rectificativa';

			html += '<li>' + uc007EscapeHtml(rect.RECTIFICADA_NUM_VISIBLE || originalUuid) +
				' → ' + uc007EscapeHtml(rect.RECTIFICATIVA_NUM_VISIBLE || rectificationUuid);
			if (relatedUuid !== '') {
				html += ' <button type="button" class="btn btn-default btn-xs uc007-related-invoice" data-uuid="' +
					uc007EscapeHtml(relatedUuid) + '">' + relatedLabel + '</button>';
			}
			html += '</li>';
		});
		html += '</ul>';
	}

	html += uc074RenderClassificationPanel(res);
	html += uc005RenderRectificationPanel(res);

	if (Array.isArray(res.documents) && res.documents.length > 0) {
		html += '<h5>Documents</h5><ul>';
		res.documents.forEach(function(doc) {
			var documentId = parseInt(doc.ID, 10);
			var documentState = String(doc.ESTAT || '').toUpperCase();
			var downloadable = ['CREATED', 'READY', 'ARCHIVED'].indexOf(documentState) !== -1;
			html += '<li>' + uc007EscapeHtml(doc.TIPUS || '') + ' · ' +
				uc007EscapeHtml(documentState);
			if (downloadable && !isNaN(documentId) && documentId > 0) {
				html += ' <button type="button" class="btn btn-default btn-xs uc007-sif-document-download" ' +
					'data-document-id="' + documentId + '">Descarregar</button>';
			}
			else if (!downloadable) {
				html += ' <span class="label label-default">No disponible</span>';
			}
			html += '</li>';
		});
		html += '</ul>';
	}

	html += '</div>';
	return html;
}

function uc074RenderClassificationPanel(view) {
	if (uc074ClassificationConfig.enabled !== true)
		return '';

	var decision = view.fiscal_correction_decision || null;
	var invoice = view.invoice || {};
	var invoiceTotals = invoice.totals || {};
	var aeatStatus = String(invoice.estat_aeat || '').toUpperCase();
	var simpleExemptProfile =
		String(invoiceTotals.iva_regim || '').toUpperCase() === 'EXEMPT' &&
		Math.abs(Number(invoiceTotals.iva_pct || 0)) < 0.005 &&
		Math.abs(Number(invoiceTotals.iva_import || 0)) < 0.005;

	if (decision && decision.executed === true)
		return '';
	if (decision && decision.eligible_for_uc005 !== true)
		return '';
	if (decision && decision.ready_for_uc005_ui === true)
		return '';

	var html = '<div class="uc074-classification-panel">';
	html += '<h5>Classificació fiscal · UC-074</h5>';
	html += '<div class="alert alert-info">Aquesta és una aprovació fiscal separada d’UC-005. Només l’ha d’utilitzar una persona autoritzada després de revisar el cas.</div>';

	if (invoice.is_historical === true
		|| aeatStatus === 'NO_VERIFACTU') {
		html += '<div class="alert alert-warning">Aquesta és una factura històrica/NO_VERIFACTU. No es pot classificar amb el camí UC-005 VERI*FACTU; cal aplicar el tractament històric corresponent.</div>';
		return html + '</div>';
	}
	if (aeatStatus === 'REJECTED') {
		html += '<div class="alert alert-warning">El registre AEAT original està rebutjat. Aquest cas s’ha de derivar a subsanació i no es pot aprovar com a rectificativa UC-005.</div>';
		return html + '</div>';
	}
	if (invoice.estat_aeat_divergent === true) {
		html += '<div class="alert alert-warning">L’estat AEAT de la factura i del registre fiscal no coincideixen. Cal reconciliar-los abans de classificar la correcció.</div>';
		return html + '</div>';
	}

	if (invoice.is_rectificative === true) {
		html += '<div class="alert alert-warning">Aquesta factura ja és rectificativa. UC-005 queda bloquejat fins que hi hagi una política fiscal específica per rectificar una rectificativa.</div>';
		return html + '</div>';
	}

	var sourceInvoiceType = String(invoice.tipus_factura || '').toUpperCase();
	if (sourceInvoiceType === 'F2') {
		html += '<div class="alert alert-warning">Les factures F2 estan admeses tècnicament pel SIF però el seu flux funcional no està acreditat per UC-005 en la versió 1.0.0. No es pot aprovar R5 des d’aquest panell.</div>';
		return html + '</div>';
	}
	if (sourceInvoiceType !== 'F1') {
		html += '<div class="alert alert-warning">El tipus de factura original no forma part del flux UC-005 acreditat en aquesta versió.</div>';
		return html + '</div>';
	}

	if (!simpleExemptProfile) {
		html += '<div class="alert alert-warning">Aquesta factura no pertany al perfil simple exempt suportat per aquest formulari. La classificació queda bloquejada aquí i requereix un canal fiscal amb desglossament explícit.</div>';
		return html + '</div>';
	}
	if (decision) {
		html += '<div class="alert alert-warning">La decisió fiscal actual no és executable per UC-005. Una nova aprovació crearà un event UC-074 nou o reutilitzarà l’equivalent.</div>';
	}
	html += '<div class="form-row">';
	html += '<div class="form-group col-md-4"><label>Tipus rectificativa</label><select class="form-control form-control-sm uc074-invoice-type">';
	html += '<option value="">— Selecciona segons el motiu —</option>';
	var fiscalTypeOptions = [
		['R1', 'R1 · error fundat en dret / art. 80.1, 80.2 i 80.6 LIVA'],
		['R2', 'R2 · concurs de creditors (art. 80.3 LIVA)'],
		['R3', 'R3 · crèdit incobrable (art. 80.4 LIVA)'],
		['R4', 'R4 · resta de causes / dada no monetària']
	];
	fiscalTypeOptions.forEach(function(option) {
		html += '<option value="' + option[0] + '">' + uc007EscapeHtml(option[1]) + '</option>';
	});
	html += '</select><small class="form-text text-muted">El codi l’ha de validar la responsable fiscal; el sistema no el dedueix automàticament.</small></div>';
	html += '<div class="form-group col-md-4"><label>Mode</label><select class="form-control form-control-sm uc074-mode">';
	html += '<option value="">— Selecciona el mode —</option>';
	html += '<option value="DIFERENCIES">Diferències</option>';
	html += '<option value="SUBSTITUCIO">Substitució</option>';
	html += '</select></div>';
	html += '<div class="form-group col-md-4"><label>Import rectificació</label><input type="number" step="0.01" class="form-control form-control-sm uc074-amount" autocomplete="off"></div>';
	html += '</div>';
	html += '<div class="form-row">';
	html += '<div class="form-group col-md-6"><label>Codi de motiu fiscal</label><input type="text" maxlength="80" class="form-control form-control-sm uc074-reason-code" placeholder="Ex.: AMOUNT_DECREASE" autocomplete="off"></div>';
	html += '<div class="form-group col-md-6"><label>Motiu de la correcció</label><input type="text" maxlength="80" class="form-control form-control-sm uc074-reason" placeholder="Ex.: DEVOLUCIO_PARCIAL" autocomplete="off"></div>';
	html += '</div>';
	html += '<div class="form-group"><label>Concepte visible de la rectificativa</label><input type="text" maxlength="180" class="form-control form-control-sm uc074-concept" autocomplete="off"></div>';

	var billing = invoice.billing || {};
	html += '<div class="uc074-billing-fields border rounded p-2 mb-3" style="display:none">';
	html += '<div class="alert alert-secondary py-2">En mode SUBSTITUCIO pots congelar el receptor fiscal corregit. Nom i NIF/CIF són obligatoris.</div>';
	html += '<div class="form-row">';
	html += '<div class="form-group col-md-7"><label>Nom / raó social</label><input type="text" maxlength="120" class="form-control form-control-sm uc074-billing-name" value="' + uc007EscapeHtml(billing.name || '') + '" autocomplete="off"></div>';
	html += '<div class="form-group col-md-5"><label>NIF / CIF</label><input type="text" maxlength="9" class="form-control form-control-sm uc074-billing-nif" value="' + uc007EscapeHtml(billing.nif || '') + '" autocomplete="off"></div>';
	html += '</div>';
	html += '<div class="form-row">';
	html += '<div class="form-group col-md-8"><label>Adreça</label><input type="text" maxlength="180" class="form-control form-control-sm uc074-billing-address" value="' + uc007EscapeHtml(billing.address || '') + '" autocomplete="off"></div>';
	html += '<div class="form-group col-md-4"><label>CP</label><input type="text" maxlength="10" class="form-control form-control-sm uc074-billing-cp" value="' + uc007EscapeHtml(billing.cp || '') + '" autocomplete="off"></div>';
	html += '</div>';
	html += '<div class="form-row">';
	html += '<div class="form-group col-md-4"><label>Població</label><input type="text" maxlength="120" class="form-control form-control-sm uc074-billing-city" value="' + uc007EscapeHtml(billing.city || '') + '" autocomplete="off"></div>';
	html += '<div class="form-group col-md-4"><label>Província</label><input type="text" maxlength="120" class="form-control form-control-sm uc074-billing-province" value="' + uc007EscapeHtml(billing.province || '') + '" autocomplete="off"></div>';
	html += '<div class="form-group col-md-4"><label>País (ISO-2)</label><input type="text" maxlength="2" class="form-control form-control-sm uc074-billing-country" value="' + uc007EscapeHtml(billing.country || '') + '" autocomplete="off"></div>';
	html += '</div>';
	html += '<div class="form-group"><label>Correu fiscal</label><input type="email" maxlength="180" class="form-control form-control-sm uc074-billing-email" value="' + uc007EscapeHtml(billing.email || '') + '" autocomplete="off"></div>';
	html += '</div>';

	html += '<button type="button" class="btn btn-outline-warning btn-sm uc074-approve-rectification">Aprovar classificació RECTIFICATION</button>';
	html += '<div class="uc074-classification-result mt-2"></div>';
	html += '</div>';

	return html;
}

function uc074BindClassificationPanel(view) {
	if (uc074ClassificationConfig.enabled !== true)
		return;

	var invoice = view.invoice || {};
	var decision = view.fiscal_correction_decision || null;
	var invoiceTotals = invoice.totals || {};
	if (invoice.is_historical === true
		|| String(invoice.estat_aeat || '').toUpperCase() === 'NO_VERIFACTU'
		|| String(invoice.estat_aeat || '').toUpperCase() === 'REJECTED'
		|| invoice.estat_aeat_divergent === true)
		return;
	var simpleExemptProfile =
		String(invoiceTotals.iva_regim || '').toUpperCase() === 'EXEMPT' &&
		Math.abs(Number(invoiceTotals.iva_pct || 0)) < 0.005 &&
		Math.abs(Number(invoiceTotals.iva_import || 0)) < 0.005;
	if (!simpleExemptProfile)
		return;
	if (decision && (
		decision.executed === true ||
		decision.eligible_for_uc005 !== true ||
		decision.ready_for_uc005_ui === true
	))
		return;

	var modal = $("#modalConsultaInformacio");
	modal.off('change.uc074Mode', '.uc074-mode');
	modal.on('change.uc074Mode', '.uc074-mode', function() {
		var panel = $(this).closest('.uc074-classification-panel');
		panel.find('.uc074-billing-fields').toggle(
			String($(this).val() || '').toUpperCase() === 'SUBSTITUCIO'
		);
	});
	modal.find('.uc074-mode').trigger('change.uc074Mode');

	modal.off('click.uc074Approve', '.uc074-approve-rectification');
	modal.on('click.uc074Approve', '.uc074-approve-rectification', function() {
		var button = $(this);
		var panel = button.closest('.uc074-classification-panel');
		var resultBox = panel.find('.uc074-classification-result');
		var invoiceType = String(panel.find('.uc074-invoice-type').val() || '').toUpperCase();
		var mode = String(panel.find('.uc074-mode').val() || '').toUpperCase();
		var amount = String(panel.find('.uc074-amount').val() || '').trim();
		var reasonCode = String(panel.find('.uc074-reason-code').val() || '').trim().toUpperCase();
		var reason = String(panel.find('.uc074-reason').val() || '').trim().toUpperCase();
		var concept = String(panel.find('.uc074-concept').val() || '').trim();

		var normalizedAmount = uc074NormalizeExactDecimal(amount);
		if (!/^R[1-5]$/.test(invoiceType) ||
			['DIFERENCIES', 'SUBSTITUCIO'].indexOf(mode) === -1 ||
			normalizedAmount === null || normalizedAmount === '0.00' ||
			!/^[A-Z0-9_.:-]{1,80}$/.test(reasonCode) ||
			reason === '') {
			resultBox.html('<div class="alert alert-danger">Completa tipus, mode, import diferent de zero, codi fiscal i motiu abans d’aprovar.</div>');
			return;
		}

		if (reasonCode === 'RECIPIENT_CORRECTION') {
			var originalTotal = uc074NormalizeExactDecimal(invoiceTotals.total);
			if (invoiceType !== 'R4' || mode !== 'SUBSTITUCIO') {
				resultBox.html('<div class="alert alert-danger">RECIPIENT_CORRECTION exigeix R4 i mode SUBSTITUCIO.</div>');
				return;
			}
			if (originalTotal === null || normalizedAmount !== originalTotal) {
				resultBox.html('<div class="alert alert-danger">Una correcció només de receptor ha de conservar exactament els imports fiscals de la factura original. Si també canvia l’import, utilitza un motiu fiscal que descrigui la correcció combinada.</div>');
				return;
			}
		}

		if (!window.confirm('Confirmes que has revisat el cas i aproves aquesta classificació fiscal RECTIFICATION?')) {
			return;
		}

		var correction = {
			amount: normalizedAmount,
			reason: reason,
			mode: mode
		};
		if (concept !== '')
			correction.concept = concept;

		if (mode === 'SUBSTITUCIO') {
			var billingCorrection = {
				name: String(panel.find('.uc074-billing-name').val() || '').trim(),
				nif: String(panel.find('.uc074-billing-nif').val() || '').trim(),
				address: String(panel.find('.uc074-billing-address').val() || '').trim(),
				cp: String(panel.find('.uc074-billing-cp').val() || '').trim(),
				city: String(panel.find('.uc074-billing-city').val() || '').trim(),
				province: String(panel.find('.uc074-billing-province').val() || '').trim(),
				country: String(panel.find('.uc074-billing-country').val() || '').trim().toUpperCase(),
				email: String(panel.find('.uc074-billing-email').val() || '').trim()
			};

			if (billingCorrection.name === '' || billingCorrection.nif === '') {
				resultBox.html('<div class="alert alert-danger">En SUBSTITUCIO cal informar el nom/raó social i el NIF/CIF del receptor fiscal que quedarà congelat a la rectificativa.</div>');
				return;
			}
			billingCorrection.nif = billingCorrection.nif.toUpperCase();
			if (!/^[A-Z0-9]{9}$/.test(billingCorrection.nif)) {
				resultBox.html('<div class="alert alert-danger">El NIF/CIF corregit ha de tenir 9 caràcters alfanumèrics.</div>');
				return;
			}
			if (billingCorrection.country !== '' &&
				!/^[A-Z]{2}$/.test(billingCorrection.country)) {
				resultBox.html('<div class="alert alert-danger">El país del receptor ha de ser un codi ISO de 2 lletres.</div>');
				return;
			}

			Object.keys(billingCorrection).forEach(function(key) {
				if (billingCorrection[key] === '')
					delete billingCorrection[key];
			});
			correction.billing = billingCorrection;
		}

		button.prop('disabled', true);
		window.uc074ApproveFiscalRectification({
			uuid_factura: invoice.uuid_factura,
			correction: correction,
			approval: {
				reason_code: reasonCode,
				invoice_type: invoiceType,
				rectification_mode: mode
			}
		}).done(function(response) {
			if (!response || response.ok !== true) {
				resultBox.html('<div class="alert alert-danger">' +
					uc007EscapeHtml((response && response.error) || 'No s’ha pogut registrar la classificació fiscal.') +
					'</div>');
				return;
			}

			resultBox.html('<div class="alert alert-success">Classificació UC-074 registrada. Event: ' +
				uc007EscapeHtml(response.decision_event_uuid || '') +
				'. Recarregant la factura…</div>');
			uc007MostrarFacturaSif(String(invoice.uuid_factura || ''));
		}).fail(function(jqXHR) {
			resultBox.html('<div class="alert alert-danger">' +
				uc007EscapeHtml(uc005RectificationError(jqXHR, 'No s’ha pogut registrar la classificació fiscal.')) +
				'</div>');
		}).always(function() {
			button.prop('disabled', false);
		});
	});
}

function uc074NormalizeExactDecimal(value) {
	var text = String(value === null || typeof value === 'undefined' ? '' : value)
		.trim()
		.replace(',', '.');
	var match = /^([+-]?)(\d{1,10})(?:\.(\d{1,2}))?$/.exec(text);
	if (!match)
		return null;

	var whole = String(match[2] || '').replace(/^0+(?=\d)/, '');
	if (whole === '')
		whole = '0';
	var decimals = String(match[3] || '');
	while (decimals.length < 2)
		decimals += '0';

	var normalized = whole + '.' + decimals.substring(0, 2);
	if (normalized === '0.00')
		return '0.00';

	return match[1] === '-' ? '-' + normalized : normalized;
}

function uc005RenderRectificationPanel(view) {
	if (uc005RectificationConfig.enabled !== true)
		return '';

	var decision = view.fiscal_correction_decision || null;
	var html = '<div class="uc005-rectification-panel">';
	html += '<h5>Rectificació fiscal · UC-005</h5>';

	if (!decision) {
		html += '<div class="alert alert-warning">Pendent de classificació fiscal UC-74. No es pot previsualitzar ni emetre cap rectificativa.</div>';
		return html + '</div>';
	}

	if (decision.executed === true) {
		html += '<div class="alert alert-success">Aquesta decisió UC-74 ja s’ha executat.';
		if (decision.execution && decision.execution.uuid_factura_rectificativa) {
			html += ' Rectificativa: ' + uc007EscapeHtml(decision.execution.uuid_factura_rectificativa) + '.';
		}
		html += '</div>';
		return html + '</div>';
	}

	if (decision.eligible_for_uc005 !== true) {
		html += '<div class="alert alert-secondary">La decisió fiscal vigent no deriva a UC-005.</div>';
		return html + '</div>';
	}

	if (decision.ready_for_uc005_ui !== true || !decision.correction) {
		html += '<div class="alert alert-warning">La decisió UC-74 no conté el snapshot executable de la correcció. Cal reclassificar abans de continuar.</div>';
		return html + '</div>';
	}

	var classification = decision.classification || {};
	var correction = decision.correction || {};
	html += '<dl class="dl-horizontal">';
	html += uc007Dl('Via fiscal', classification.decision);
	html += uc007Dl('Tipus fiscal', classification.invoice_type);
	html += uc007Dl('Mode', classification.rectification_mode || correction.mode);
	html += uc007Dl('Motiu', classification.reason_code || decision.reason_code || correction.reason);
	html += uc007Dl('Import', correction.amount);
	html += uc007Dl('Event UC-74', decision.event_uuid);
	html += '</dl>';
	html += '<button type="button" class="btn btn-warning btn-sm uc005-preview-rectification">Previsualitzar rectificativa</button>';
	html += '<div class="uc005-rectification-result mt-2"></div>';
	html += '</div>';

	return html;
}

function uc005BindRectificationPanel(view) {
	if (uc005RectificationConfig.enabled !== true)
		return;

	var invoice = view.invoice || {};
	var decision = view.fiscal_correction_decision || null;
	if (!decision || decision.executed === true ||
		decision.eligible_for_uc005 !== true ||
		decision.ready_for_uc005_ui !== true ||
		!decision.correction) {
		return;
	}

	var modal = $("#modalConsultaInformacio");
	modal.off('click.uc005Preview', '.uc005-preview-rectification');
	modal.on('click.uc005Preview', '.uc005-preview-rectification', function() {
		var button = $(this);
		var resultBox = modal.find('.uc005-rectification-result');
		button.prop('disabled', true);

		window.uc005SifRectificationPreview({
			uuid_factura: invoice.uuid_factura,
			correction: decision.correction,
			classification_event_uuid: decision.event_uuid
		}).done(function(response) {
			if (!response || response.ok !== true) {
				resultBox.html('<div class="alert alert-danger">' +
					uc007EscapeHtml((response && response.error) || 'No s’ha pogut previsualitzar la rectificativa.') +
					'</div>');
				return;
			}

			var previewHtml = '<div class="alert alert-info"><strong>Preview validat pel SIF</strong>';
			previewHtml += '<br>Factura original: ' + uc007EscapeHtml(response.num_visible_rectificada || invoice.num_visible || '');
			previewHtml += '<br>Tipus: ' + uc007EscapeHtml((response.classification || {}).invoice_type || '');
			previewHtml += '<br>Mode: ' + uc007EscapeHtml((response.classification || {}).rectification_mode || '');
			previewHtml += '<br>Total rectificativa: ' + uc007EscapeHtml((response.totals || {}).total || '');
			previewHtml += '<br>Fingerprint: ' + uc007EscapeHtml(response.fingerprint || '');
			previewHtml += '</div>';
			previewHtml += '<button type="button" class="btn btn-danger btn-sm uc005-confirm-rectification" data-fingerprint="' +
				uc007EscapeHtml(response.fingerprint || '') + '">Confirmar i emetre rectificativa</button>';
			resultBox.html(previewHtml);
		}).fail(function(jqXHR) {
			resultBox.html('<div class="alert alert-danger">' +
				uc007EscapeHtml(uc005RectificationError(jqXHR, 'No s’ha pogut previsualitzar la rectificativa.')) +
				'</div>');
		}).always(function() {
			button.prop('disabled', false);
		});
	});

	modal.off('click.uc005Confirm', '.uc005-confirm-rectification');
	modal.on('click.uc005Confirm', '.uc005-confirm-rectification', function() {
		var button = $(this);
		var resultBox = modal.find('.uc005-rectification-result');
		var fingerprint = String(button.attr('data-fingerprint') || '');
		if (fingerprint === '' ||
			!window.confirm('Confirmes l’emissió de la factura rectificativa? La factura original no es modificarà.')) {
			return;
		}

		button.prop('disabled', true);
		window.uc005SifRectificationConfirm({
			uuid_factura: invoice.uuid_factura,
			correction: decision.correction,
			classification_event_uuid: decision.event_uuid,
			expected_fingerprint: fingerprint
		}).done(function(response) {
			if (!response || response.ok !== true) {
				resultBox.html('<div class="alert alert-danger">' +
					uc007EscapeHtml((response && response.error) || 'No s’ha pogut emetre la rectificativa.') +
					'</div>');
				button.prop('disabled', false);
				return;
			}

			resultBox.html('<div class="alert alert-success">Rectificativa emesa: ' +
				uc007EscapeHtml(response.num_visible || response.uuid_factura || '') +
				'. Actualitzant la consulta…</div>');
			uc007MostrarFacturaSif(String(invoice.uuid_factura || ''));
		}).fail(function(jqXHR) {
			button.prop('disabled', false);
			resultBox.html('<div class="alert alert-danger">' +
				uc007EscapeHtml(uc005RectificationError(jqXHR, 'No s’ha pogut emetre la rectificativa.')) +
				'</div>');
		});
	});
}

function uc005RectificationError(jqXHR, fallback) {
	if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.error)
		return String(jqXHR.responseJSON.error);
	if (jqXHR && jqXHR.status === 403)
		return 'No tens autorització per executar aquesta rectificació.';
	if (jqXHR && jqXHR.status === 409)
		return 'La factura o la decisió fiscal han canviat. Cal tornar a classificar i previsualitzar.';
	return fallback;
}

function uc007DescarregarDocumentSif(documentId) {
	if (!documentId || documentId <= 0) {
		uc007MostrarError("Identificador de document no vàlid");
		return;
	}

	if (typeof fetch !== 'function') {
		uc007MostrarError("El navegador no permet la descàrrega segura del document");
		return;
	}

	mostrarModalLoading();

	fetch(path + "alumnes/sifDocument.php", {
		method: "POST",
		credentials: "same-origin",
		headers: {
			"Content-Type": "application/json; charset=utf-8",
			"X-Requested-With": "XMLHttpRequest"
		},
		body: JSON.stringify({ document_id: documentId })
	})
	.then(function(response) {
		if (!response.ok) {
			return response.json().catch(function() {
				return { error: "No s'ha pogut descarregar el document" };
			}).then(function(payload) {
				throw new Error(payload.error || "No s'ha pogut descarregar el document");
			});
		}

		var disposition = response.headers.get("Content-Disposition") || "";
		var match = disposition.match(/filename="?([^";]+)"?/i);
		var filename = match ? match[1] : ("factura-document-" + documentId);
		return response.blob().then(function(blob) {
			return { blob: blob, filename: filename };
		});
	})
	.then(function(result) {
		var objectUrl = URL.createObjectURL(result.blob);
		var link = document.createElement("a");
		link.href = objectUrl;
		link.download = result.filename;
		document.body.appendChild(link);
		link.click();
		link.remove();
		setTimeout(function() {
			URL.revokeObjectURL(objectUrl);
		}, 1000);
		amagarLoadingModal();
	})
	.catch(function(error) {
		amagarLoadingModal();
		uc007MostrarError(error.message || "No s'ha pogut descarregar el document");
	});
}

function uc007InvoiceKindHtml(invoice) {
	var labels = [];
	if (invoice && invoice.is_historical === true)
		labels.push('<span class="label label-default">Històrica · no VERI*FACTU</span>');
	if (invoice && invoice.is_rectificative === true)
		labels.push('<span class="label label-warning">Rectificativa</span>');
	else if (invoice && invoice.is_rectified_original === true)
		labels.push('<span class="label label-warning">Original rectificada</span>');
	else if (invoice && invoice.is_before_payment === true)
		labels.push('<span class="label label-primary">Abans de cobrament</span>');
	else if (!invoice || invoice.is_historical !== true)
		labels.push('<span class="label label-success">Normal</span>');

	return labels.join(' ');
}

function uc007Dl(label, value) {
	if (value === null || typeof value === 'undefined' || value === '')
		return '';
	return '<dt>' + uc007EscapeHtml(label) + '</dt><dd>' + uc007EscapeHtml(value) + '</dd>';
}

function uc007EscapeHtml(value) {
	return $('<div/>').text(String(value === null || typeof value === 'undefined' ? '' : value)).html();
}

function uc007MostrarError(message) {
	amagarLoadingModal();
	afegirHeaderModalError("Alerta SIF");
	afegirTextModalError(uc007EscapeHtml(message));
	mostrarModalError();
}

/* Mostra la taula amb els usuaris trobats a partir de la cerca realitzada
ordenada per cognoms si orderby es cog, per nom si ordery es nom i per dni si
orderby es dni i en ascendentment si asc és 1 i en descendentment si és 0. */
function mostraLlistatUsuaris(dnies, orderby, asc) {

	$('#resultats-cerca').off();
	$('.table-order').off();

	var request = $.ajax({
		url: path + "alumnes/mostrarTaulaUsuaris2.php",
		method: "POST",
		data: {
			dnies : dnies,
			orderBy : orderby,
			asc : asc
		},
		dataType: "html"
	});

	//Mostra la taula amb els usuaris trobats a partir de la cerca realitzada
	request.done(function( res ) {
		$('#resultats-cerca').html(res);
		$('#resultats-cerca').show();
		amagarLoadingModal();

		//Quan sel·lecciono un registre de la taula, mostro la informació de l'usuari
		$('#resultats-cerca').on('click', '.seleccionar', function() {
			mostrarModalLoading();
			cercarUSuari($(this).attr('id'));
		});
		/* Quan es clica per ordenar, si la columna clicada està ordenada ascendentment,
		s'odrenarà descententment, sino s'ordenarà per la columna marcada asc.*/
		$('.table-order').on('click', '.sorting', function() {
			mostrarModalLoading();
			var id = $(this).attr('id').substr(3, $(this).attr('id').length);
			if ($(this).hasClass('asc'))
				mostraLlistatUsuaris(dnies, id, 0);
			else
				mostraLlistatUsuaris(dnies, id, 1);
		});
	});

	request.fail(function( jqXHR, textStatus, errorThrown ) {
		errorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error al mostrar la taula amb els usuaris: " );
	});
}

/* Mostrar informació de l' usuari a partir del dni de l'usuari cercat */
function cercarUSuari(dniUser) {
	var request = $.ajax({
		url: path + "alumnes/mostrarTotesFacturesUsuari_Factures.php",
		method: "POST",
		data: {
			dni : dniUser,
			cercaPer : cercaPer
		},
		dataType: "html"
	});

	request.done(function( res ) {
		if ( !res.toLowerCase().includes("error") ) {
			$('#resultats-cerca').html(res);
			$('#resultats-cerca .anula-factura').remove();
			$('#resultats-cerca').show();
			amagarLoadingModal();
		}
		else {
			amagarLoadingModal();
			afegirHeaderModalError("Alerta");
			afegirTextModalError("Aquest alumne no té DNI!");
			mostrarModalError();
			reloadUrl();
		}

		//es desactiva qualsevol event que depengui de l'apartat
		$('.regCursos').off();

		/*Si es clica el botó d'.cns-informacio' als apartats '.regCursos',
		es mostra el modal amb la informació de la factura amb una id
		de factura igual a l'id del botó */
		$('.regCursos').on('click', '.cns-informacio', function() {
			var id = $(this).attr('id').split('-')[1];
			mostrarModalConsultaInformacio(id);
		});
		/*Si es clica el botó d'.prev-factura' als apartats '.regCursos',
		es mostra el modal amb la informació de la factura amb una id
		de factura igual a l'id del botó */
		$('.regCursos').on('click', '.prev-factura', function() {
			var id = $(this).attr('id').split('-')[1];
			mostrarModalPrevisualitzaFactura(id);
		});
	});

	request.fail(function( jqXHR, textStatus, errorThrown ) {
		errorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error al mostrar la informació de la factura d'un usuari: " );
	});
}

function mostrarModalConsultaInformacio( id ) {
	$('.modal-info').off();
	var request = $.ajax({
		url: path + "alumnes/mostraModalConsultaInformacio_Factures.php",
		method: "GET",
		data: { id : id },
		dataType: "html"
	});

	request.done(function( res ) {
		if ( !res.toLowerCase().includes("error") ) {
			$("#modalConsultaInformacio .modal-body").html(res);
			// UC-007 final: el fallback històric és consulta. Cap edició ni anul·lació
			// s'exposa des d'aquesta pantalla; les correccions deriven als UC fiscals.
			$("#modalConsultaInformacio .editar-apartat, #modalConsultaInformacio .save-result, #modalConsultaInformacio .cancelar-apartat").remove();
			$("#modalConsultaInformacio").modal('show');
		}
		else {
			afegirHeaderModalError("Alerta");
			afegirTextModalError("Hi ha hagut un error a l'hora de mostrar la informació de la factura");
			mostrarModalError();
			reloadUrl();
		}
	});

	request.fail(function( jqXHR, textStatus, errorThrown ) {
		errorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error al mostrar el modal de consulta la informació de la factura: " );
	});
}

/*Si es clica el botó d'.editar-apartat' a l'apartat idApartat,
s'habilita l'edició en els inputs de l'apartat,
s'amaga el botó d'edita i s'afageix el botó de guardar resultat i cancel·lar */
function editarApartat(idApartat) {
	$(idApartat + " .apartat .form-group .form-control.editables").each(function() {
		var id = $(this).attr('id');
		var text = $(this).html();
		var parent = $(this).parent();
		$(this).remove();
		parent.append("<input type='text' class='form-control edit editables' id='" + id + "' name='" + id + "' value=\"" + text + "\">");
	});
	$(idApartat + ' .editar-apartat').html("save");
	$(idApartat + ' .editar-apartat').addClass("save-result");
	$(idApartat + ' .editar-apartat').removeClass("editar-apartat");
	$(idApartat + ' .titol-apartat').append("<i class='material-icons ml-2 cancelar-apartat'>cancel</i>");
}

/*Si es clica el botó d'.cancelar-apartat' a l'apartat idApartat,
es deshabilita l'edició en els inputs de l'apartat,
s'amaga el botó de guardar resultat i cancelar i s'afageix el botó d'edició */
function cancelEditarApartat(idApartat) {
	$(idApartat + " .apartat .form-group .form-control.editables").each(function() {
		var id = $(this).attr('id');
		var text = $(this).val();
		var parent = $(this).parent();
		$(this).remove();
		parent.append("<div class='form-control no-edit editables' id='" + id + "'>" + text + "</div>");
	});
	$(idApartat + ' .save-result').html("edit");
	$(idApartat + ' .save-result').addClass("editar-apartat");
	$(idApartat + ' .save-result').removeClass("save-result");
	$(idApartat + ' .cancelar-apartat').remove();
}

/* Comprova si valor està buit. Si està buit, retorna true, altrament retorna false */
function campBuit(valor) {
	var buit = false;
	if (valor == '') buit = true;
	return buit;
}

function mostrarModalAnulaFactura( id ) {
	$('.modal-info').off();
	var request = $.ajax({
		url: path + "alumnes/mostrarModalAnulaFactura_Factures.php",
		method: "GET",
		data: { id : id },
		dataType: "html"
	});

	request.done(function( res ) {
		if ( !res.toLowerCase().includes("error") ) {
			$("#modalAnulaFactura .modal-body").html(res);
			$("#modalAnulaFactura").modal('show');

			$('#modalAnulaFactura').on('click', '.confirma-baixa', function() {
				let idAnul = $('#id-anula-fact').html().trim();
				let tornarAnul = $('#import-anula-fact').val().trim();
				let dataAnul = $('#data-pag-anula-fact').val().trim();
				let obsAnul = $('#obs-anula-fact').val().trim();

				if ( !campBuit(tornarAnul) && !campBuit(dataAnul) && validNumero(tornarAnul)
				&& validData(dataAnul) ) {
					$("#modalAnulaFactura").modal('hide');
					var requestAnulFact = $.ajax({
						url: path + "alumnes/anularFactura_Factures.php",
						method: "POST",
						data: {
							id : idAnul,
							tornar : tornarAnul,
							dataAnulacio : dataAnul,
							obs : obsAnul
						},
						dataType: "html"
					});

					requestAnulFact.done(function( msg ) {
						if ( !msg.toLowerCase().includes("error") ) {
							$('#cercar-factura').click();
							afegirHeaderModalSuccess("Factura anul·lada!");
							afegirTextModalSuccess(msg);
							mostrarModalSuccess();
						}
						else {
							afegirHeaderModalError("Alerta");
							afegirTextModalError("Hi ha hagut un error a l'hora d'anul·lar la factura");
							mostrarModalError();
							reloadUrl();
						}
					});

					requestAnulFact.fail(function( jqXHRAnulFact, textStatusAnulFact, errorThrownAnulFact ) {
						errorFunction( jqXHRAnulFact, textStatusAnulFact, errorThrownAnulFact,
							"Hi ha hagut algun error a l'hora d'anul·lar la factura: " );
					});
				}
				else {
					var missatgeError="";
					if (tornarAnul == '') {
						missatgeError += "<span>" + missatgeNoPotEstarBuit("A TORNAR") + "</span>";
						$('#modalAnulaFactura #dades-factura #import-anula-fact').addClass('error');
					}
					else if ( !validNumero(tornarAnul) ) {
						missatgeError += "<span>" + missatgeNoEsNumero("A TORNAR") + "</span>";
						$('#modalAnulaFactura #dades-factura #import-anula-fact').addClass('error');
					}

					if (dataAnul == '') {
						missatgeError += "<span>" + missatgeNoPotEstarBuit("DATA DEVOLUCIÓ") + "</span>";
						$('#modalAnulaFactura #dades-factura #data-pag-anula-fact').addClass('error');
					}
					else if ( !validData(dataAnul) ) {
						missatgeError += "<span>" + missatgeNoTeFormatData("DATA DEVOLUCIÓ") + "</span>";
						$('#modalAnulaFactura #dades-factura #data-pag-anula-fact').addClass('error');
					}
					if (missatgeError != '') {
						var htmlMsgError = "<div class='alert alert-danger alert-with-icon w-100 mb-2'>";
						htmlMsgError += "<i class='material-icons' data-notify='icon'>notifications</i>";
						htmlMsgError += "<button type='button' data-dismiss='alert' aria-label='Close' class='close'>";
						htmlMsgError += "<i class='material-icons'>close</i></button>";
						htmlMsgError += missatgeError + "</div>";

						$('#modalConsultaInformacio #dades-factura').append(htmlMsgError);
					}
				}

			});
		}
		else {
			afegirHeaderModalError("Alerta");
			afegirTextModalError("Hi ha hagut un error a l'hora de mostrar el modal d'anul·lació de la factura");
			mostrarModalError();
			reloadUrl();
		}
	});

	request.fail(function( jqXHR, textStatus, errorThrown ) {
		errorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error al mostrar el modal d'anul·lació d'una factura: " );
	});
}
function mostrarModalPrevisualitzaFactura( id ) {
	$('.modal-info').off();
	let paginaFactura, numPaginesFactura;
	var request = $.ajax({
		url: path + "alumnes/mostraModalPrevFactura_Factures.php",
		method: "GET",
		data: { id : id },
		dataType: "html"
	});

	request.done(function( res ) {
		if ( !res.toLowerCase().includes("error") ) {
			paginaFactura = 1;
			numPaginesFactura = 1;
			$("#modalPrevisualizaFactura .modal-body").html(res);
			$("#modalPrevisualizaFactura").modal('show');

			$('.download-factura').off();
			$('.fletxa-left').off();
			$('.fletxa-right').off();

			var nclick = 0;

			$('.download-factura').on('click', function() {
				/* UC-007: la descàrrega és una operació de lectura.
				   El backend revalida sessió, ROLS_VISUALITZAR, origen i guard SIF. */
				$("#modalPrevisualizaFactura").modal('hide');
				var idFact = $('#modalPrevisualizaFactura #factura-relacionada-fact').html().trim();
				uc007DescarregarFacturaLlegada(
					idFact,
					function() {
						afegirHeaderModalSuccess("Descarregada");
						afegirTextModalSuccess("S'ha iniciat la descàrrega de la factura");
						mostrarModalSuccess();
						nclick++;
					},
					function(message) {
						afegirHeaderModalError("Hi ha hagut un error al generar la descarrega");
						afegirTextModalError(message || '');
						mostrarModalError();
					}
				);
			});

			if ($('#factura-num-pagines')) {
				numPaginesFactura = $('#factura-num-pagines').html();
			}

			$('.fletxa-left').on('click', function() {
				if (paginaFactura > 1) {
					$('#pagina-factura' + paginaFactura).fadeOut('fast', function() {
						paginaFactura--;
						$('#pagina-factura' + paginaFactura).fadeIn('fast', function() {
							$('#factura-pagina-actual').html(paginaFactura);
						});
					});
				}

			});
			$('.fletxa-right').on('click', function() {
				if (paginaFactura < numPaginesFactura) {
					$('#pagina-factura' + paginaFactura).fadeOut('fast', function() {
						paginaFactura++;
						$('#pagina-factura' + paginaFactura).fadeIn('fast', function() {
							$('#factura-pagina-actual').html(paginaFactura);
						});
					});
				}

			});
		}
		else {
			afegirHeaderModalError("Alerta");
			afegirTextModalError("Hi ha hagut un error a l'hora de mostrar la previsualització de la factura");
			mostrarModalError();
			reloadUrl();
		}
	});

	request.fail(function( jqXHR, textStatus, errorThrown ) {
		errorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error al mostrar el modal de previsualitzar la factura: " );
	});
}


function uc007DescarregarFacturaLlegada(idFactura, onSuccess, onError) {
	if (typeof fetch !== 'function') {
		if (typeof onError === 'function')
			onError("El navegador no permet la descàrrega segura de la factura");
		return;
	}

	fetch(path + "alumnes/descarregaFactura.php", {
		method: "POST",
		credentials: "same-origin",
		headers: {
			"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
			"X-Requested-With": "XMLHttpRequest"
		},
		body: "id=" + encodeURIComponent(idFactura)
	})
	.then(function(response) {
		if (!response.ok) {
			return response.text().then(function(message) {
				throw new Error((message || "No s'ha pogut descarregar la factura").replace(/^Error:\s*/i, ""));
			});
		}

		var disposition = response.headers.get("Content-Disposition") || "";
		var match = disposition.match(/filename="?([^";]+)"?/i);
		var filename = match ? match[1] : "factura.pdf";

		return response.blob().then(function(blob) {
			return { blob: blob, filename: filename };
		});
	})
	.then(function(result) {
		var objectUrl = URL.createObjectURL(result.blob);
		var link = document.createElement("a");
		link.href = objectUrl;
		link.download = result.filename;
		document.body.appendChild(link);
		link.click();
		link.remove();
		setTimeout(function() {
			URL.revokeObjectURL(objectUrl);
		}, 1000);

		if (typeof onSuccess === 'function')
			onSuccess(result.filename);
	})
	.catch(function(error) {
		if (typeof onError === 'function')
			onError(error.message || "No s'ha pogut descarregar la factura");
	});
}
