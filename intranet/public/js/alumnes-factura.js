let urlPagina = window.location.pathname.split('?')[0];
let veureUnaFactura = "";
let path = window.location.origin + "/ajax/";
let uc007SearchGeneration = 0;
let uc007SifSearchRequest = null;
let uc007LegacySearchRequest = null;
let uc007LegacyResultGeneration = 0;
let uc007LegacyResultRequest = null;
let uc007DetailGeneration = 0;
let uc007DetailRequest = null;
let uc007SearchTitle = '';
let uc005RectificationConfig = window.sifUc005RectificationConfig || { enabled: false, csrf: '' };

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
let uc007DeepLinkError = false;

if (window.location.hash) {
	var deepLink = /^#\/(uuid|enrollment|dni|factRel|factNum)\/([^/]+)$/.exec(window.location.hash);
	if (!deepLink) {
		uc007DeepLinkError = true;
	}
	else {
		tipusCerca = deepLink[1];
		try {
			hashUrl = decodeURIComponent(deepLink[2]);
		}
		catch (error) {
			uc007DeepLinkError = true;
		}
	}
}

/* Compatibilitat amb enllaços previs ?uuid_factura=...; el format canònic és #/uuid/... */
if (!window.location.hash && typeof URLSearchParams !== 'undefined') {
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
			uc007BeginSearch();
			uc007MostrarError("Omple un camp per poder fer la cerca");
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

	if (uc007DeepLinkError) {
		uc007MostrarError('L’enllaç de consulta de factura no és vàlid.');
		return;
	}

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
		if (tipusCerca === 'uuid' || tipusCerca === 'enrollment') {
			mostrarModalLoading();
			var deepLinkParams = {
				dni: '',
				email: '',
				factRel: '',
				factNum: '',
				cercaPer: tipusCerca === 'enrollment' ? 'FACTURES DE LA MATRÍCULA' : 'FACTURA SIF'
			};
			deepLinkParams[tipusCerca] = hashUrl;
			window.uc007SifSearch(deepLinkParams);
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


/* UC-007 · Read requests are tied to the current search and selection. Aborting
   transport alone cannot invalidate a completion already queued by the browser. */
function uc007AbortRead(request) {
	if (request && request.readyState !== 4 && typeof request.abort === 'function')
		request.abort();
}

function uc007InvalidateDetail() {
	++uc007DetailGeneration;
	uc007AbortRead(uc007DetailRequest);
	uc007DetailRequest = null;
	$('#modalConsultaInformacio').modal('hide');
	$('#modalPrevisualizaFactura').modal('hide');
	$('#modalConsultaInformacio .modal-body').empty();
	$('#modalPrevisualizaFactura .modal-body').empty();
	$('#modalConsultaInformacio').off('click.uc007Document').off('click.uc007RelatedInvoice');
}

function uc007BeginSearch() {
	var generation = ++uc007SearchGeneration;
	++uc007LegacyResultGeneration;
	uc007AbortRead(uc007SifSearchRequest);
	uc007AbortRead(uc007LegacySearchRequest);
	uc007AbortRead(uc007LegacyResultRequest);
	uc007SifSearchRequest = uc007LegacySearchRequest = uc007LegacyResultRequest = null;
	uc007InvalidateDetail();
	$('#resultats-cerca').empty().hide();
	return generation;
}

function uc007BeginLegacyResult(generation) {
	if (generation !== uc007SearchGeneration)
		return null;
	var context = { search: generation, result: ++uc007LegacyResultGeneration };
	uc007AbortRead(uc007LegacyResultRequest);
	uc007InvalidateDetail();
	return context;
}

function uc007CurrentLegacyResult(context) {
	return context && context.search === uc007SearchGeneration && context.result === uc007LegacyResultGeneration;
}

function uc007BeginDetail() {
	uc007InvalidateDetail();
	mostrarModalLoading();
	return { search: uc007SearchGeneration, detail: uc007DetailGeneration };
}

function uc007CurrentDetail(context) {
	return context && context.search === uc007SearchGeneration && context.detail === uc007DetailGeneration;
}

function uc007Object(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function uc007InvoiceUuid(value) {
	if (typeof value !== 'string')
		return null;
	var uuid = value.trim().toLowerCase();
	return /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(uuid) ? uuid : null;
}

function uc007EnrollmentId(value) {
	if (typeof value !== 'string' || !/^[0-9]+$/.test(value))
		return null;
	var decimal = value.replace(/^0+/, '');
	// Never use Number/parseInt for identifiers. SIF applies its own exact
	// PHP_INT_MAX bound as well; this is the signed 64-bit transport ceiling.
	var maximum = '9223372036854775807';
	if (decimal === '' || decimal.length > maximum.length ||
		(decimal.length === maximum.length && decimal > maximum))
		return null;
	return decimal;
}

function uc007InvoiceSummaryValid(invoice) {
	if (!uc007Object(invoice) || !uc007InvoiceUuid(invoice.uuid_factura))
		return false;
	var strings = ['num_visible', 'tipus_factura', 'data_emissio', 'estat_factura',
		'estat_cobrament', 'estat_aeat', 'pdf_status'];
	if (!strings.every(function(key) { return typeof invoice[key] === 'string'; }) ||
		!Number.isInteger(invoice.emesa_abans_cobrament))
		return false;
	return ['is_before_payment', 'is_historical', 'is_rectificative', 'is_rectified_original'].every(function(key) {
		return typeof invoice[key] === 'undefined' || typeof invoice[key] === 'boolean';
	});
}

function uc007SearchResponseValid(res, enrollment) {
	if (!uc007Object(res) || res.ok !== true || !Array.isArray(res.results) ||
		!Number.isInteger(res.count) || res.count !== res.results.length ||
		(enrollment ? (typeof res.has_more !== 'undefined' && res.has_more !== false) : typeof res.has_more !== 'boolean') ||
		(res.has_more === true && res.results.length === 0))
		return false;
	var seen = {};
	return res.results.every(function(invoice) {
		if (!uc007InvoiceSummaryValid(invoice))
			return false;
		var uuid = uc007InvoiceUuid(invoice.uuid_factura);
		if (seen[uuid])
			return false;
		seen[uuid] = true;
		return true;
	});
}

function uc007ViewResponseValid(res, expectedUuid) {
	if (!uc007Object(res) || res.ok !== true || !uc007InvoiceSummaryValid(res.invoice) ||
		(expectedUuid && uc007InvoiceUuid(res.invoice.uuid_factura) !== expectedUuid))
		return false;
	var lists = ['lines', 'relations', 'resolved_relations', 'rectifications',
		'payments', 'documents', 'document_jobs'];
	if (!lists.every(function(key) {
		return Array.isArray(res[key]) && res[key].every(uc007Object);
	}))
		return false;
	return res.fiscal_record === null || uc007Object(res.fiscal_record);
}

/* UC-007 · Consulta SIF; només una absència vàlida permet consultar metadades històriques. */
window.uc007SifSearch = function(params) {
	params = params || {};
	var generation = uc007BeginSearch();
	uc007SearchTitle = typeof params.cercaPer === 'string' ? params.cercaPer : 'CONSULTA DE FACTURES';

	if (Object.prototype.hasOwnProperty.call(params, 'enrollment')) {
		var enrollment = uc007EnrollmentId(params.enrollment);
		if (!enrollment) {
			uc007MostrarError('L’identificador de matrícula no és vàlid.');
			return;
		}
		uc007ResolveEnrollment(enrollment, generation);
		return;
	}

	if (!['uuid', 'dni', 'email', 'factRel', 'factNum'].every(function(key) {
		return typeof params[key] === 'undefined' || typeof params[key] === 'string';
	})) {
		uc007MostrarError('Els criteris de cerca no són vàlids.');
		return;
	}

	var criteria = {};

	if (params.uuid) {
		var uuid = uc007InvoiceUuid(params.uuid);
		if (!uuid) {
			uc007MostrarError('L’identificador de factura no és vàlid.');
			return;
		}
		criteria.uuid_factura = uuid;
	}
	if (typeof params.factNum === 'string' && params.factNum !== '')
		criteria.num_visible = params.factNum;
	if (typeof params.email === 'string' && params.email !== '')
		criteria.participant_email = params.email;
	if (typeof params.factRel === 'string' && params.factRel !== '')
		criteria.factura_relacionada = params.factRel;
	if (typeof params.dni === 'string' && params.dni !== '')
		criteria.participant_document = params.dni;

	if ($.isEmptyObject(criteria)) {
		uc007MostrarError('Omple un camp per poder fer la cerca.');
		return;
	}

	var request = $.ajax({
		url: path + "alumnes/sifFactures.php",
		method: "POST",
		contentType: "application/json; charset=utf-8",
		headers: { "X-Requested-With": "XMLHttpRequest" },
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
			uc007MostrarError("La consulta SIF està desactivada en aquest entorn");
			return;
		}

		if (!uc007SearchResponseValid(res, false)) {
			uc007MostrarError('Resposta de cerca SIF no vàlida.');
			return;
		}

		if (res.results.length === 0) {
			if (params.uuid) {
				amagarLoadingModal();
				uc007MostrarError("No s'ha trobat la factura SIF sol·licitada");
				return;
			}
			cercarFacturesLlegat(params.dni, params.email, params.factRel, params.factNum, generation);
			return;
		}

		uc007RenderResultatsSif(res.results, uc007SearchTitle, res.has_more === true, generation);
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

function uc007ResolveEnrollment(id, generation) {
	var request = $.ajax({
		url: path + 'alumnes/sifFactures.php',
		method: 'POST',
		contentType: 'application/json; charset=utf-8',
		headers: { 'X-Requested-With': 'XMLHttpRequest' },
		data: JSON.stringify({ action: 'view_by_enrollment', id_insc: id }),
		dataType: 'json'
	});
	uc007SifSearchRequest = request;
	request.done(function(res) {
		if (generation !== uc007SearchGeneration)
			return;
		if (!uc007Object(res) || res.ok !== true) {
			uc007MostrarError((res && res.error) || 'No es pot consultar la matrícula.');
			return;
		}
		if (res.resolution === 'VIEW' && uc007ViewResponseValid(res, null)) {
			uc007RenderResultatsSif([res.invoice], uc007SearchTitle, false, generation);
			uc007DisplaySifView(res, uc007BeginDetail());
			return;
		}
		if (res.resolution === 'MULTIPLE' && uc007SearchResponseValid(res, true) && res.results.length > 1) {
			uc007RenderResultatsSif(res.results, 'Factures de la inscripció ' + id, false, generation, true);
			return;
		}
		if (res.resolution === 'NO_SIF' && Array.isArray(res.results) && res.results.length === 0 &&
			(typeof res.count === 'undefined' || res.count === 0) &&
			(typeof res.has_more === 'undefined' || res.has_more === false)) {
			$('#resultats-cerca').html('<div class="card-body"><p>No hi ha cap factura SIF relacionada amb aquesta matrícula.</p>' +
				'<a href="/factures-historiques.php">Consultar documents històrics</a></div>').show();
			amagarLoadingModal();
			return;
		}
		uc007MostrarError(res.resolution === 'FEATURE_DISABLED' ?
			'La consulta SIF està desactivada en aquest entorn.' : 'Resposta de matrícula SIF no vàlida.');
	});
	request.fail(function(jqXHR, textStatus) {
		if (generation !== uc007SearchGeneration || textStatus === 'abort')
			return;
		uc007MostrarError((jqXHR.responseJSON && jqXHR.responseJSON.error) || 'No s’ha pogut consultar la matrícula.');
	});
}

function cercarFacturesLlegat(dni, email, factRel, factNum, generation) {
	if (typeof generation !== 'number') {
		generation = uc007BeginSearch();
		uc007SearchTitle = typeof cercaPer === 'string' ? cercaPer : 'CONSULTA HISTÒRICA';
	}
	if (generation !== uc007SearchGeneration)
		return;

	uc007AbortRead(uc007LegacySearchRequest);

	var request = $.ajax({
		url: path + "alumnes/consultaUsuarisFacturaRelacionada.php",
		method: "POST",
		headers: { "X-Requested-With": "XMLHttpRequest" },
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

		let vectDnies = typeof dnies === 'string' ? dnies.split('#') : [];
		if (typeof dnies !== 'string' || dnies.startsWith("Error:")) {
			uc007MostrarError("Hi ha hagut un error a l'hora de fer la consulta d'usuaris");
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
				cercarUSuari(vectDnies2[0], generation);
			else
				mostraLlistatUsuaris(vectDnies2.join('|'), 'cog', 1, generation);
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

function uc007DataOperacio(date) {
	return typeof date === 'string' && /^\d{4}-\d{2}-\d{2}(?:\s.*)?$/.test(date)
		? date.slice(0, 10) : 'No consta';
}

function uc007RenderResultatsSif(resultats, titol, hasMore, generation, sameEnrollment) {
	if (typeof generation !== 'number')
		generation = uc007SearchGeneration;
	if (generation !== uc007SearchGeneration)
		return;
	var html = '<div class="apartat uc007-sif-results">';
	html += '<div class="apartat-header"><strong>' + uc007EscapeHtml(titol) + '</strong>';
	html += ' <span class="label label-info">SIF · només lectura</span></div>';
	if (sameEnrollment === true && resultats.length > 1) {
		html += '<p class="mt-2 mb-2">Factures vinculades a la mateixa matrícula. Cada fracció facturada té un número propi; això no significa que sigui una factura rectificativa.</p>';
	}
	if (hasMore === true) {
		html += '<div class="alert alert-warning mt-2" role="alert">';
		html += 'La cerca té més resultats dels que es poden mostrar. Afegeix algun filtre per veure un conjunt complet.';
		html += '</div>';
	}
	html += '<div class="table-responsive"><table class="table table-hover">';
	html += '<thead><tr><th>Factura</th><th>Tipus</th><th>Data emissió</th><th>Data operació</th><th>Receptor</th><th>Total</th><th>Factura</th><th>Cobrament</th><th>AEAT</th><th></th></tr></thead><tbody>';

	resultats.forEach(function(invoice) {
		var billing = invoice.billing || {};
		var totals = invoice.totals || {};
		html += '<tr>';
		html += '<td>' + uc007EscapeHtml(invoice.num_visible || '') + '</td>';
		html += '<td>' + uc007InvoiceKindHtml(invoice) + '</td>';
		html += '<td>' + uc007EscapeHtml(invoice.data_emissio || '') + '</td>';
		html += '<td>' + uc007EscapeHtml(uc007DataOperacio(invoice.data_operacio)) + '</td>';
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
		if (generation !== uc007SearchGeneration)
			return;
		var uuid = $(this).attr('data-uuid');
		uc007MostrarFacturaSif(uuid);
	});
}

function uc007MostrarFacturaSif(uuid) {
	var context = uc007BeginDetail();
	uuid = uc007InvoiceUuid(uuid);
	if (!uuid) {
		uc007MostrarError('L’identificador de factura no és vàlid.');
		return;
	}

	var request = $.ajax({
		url: path + "alumnes/sifFactures.php",
		method: "POST",
		contentType: "application/json; charset=utf-8",
		headers: { "X-Requested-With": "XMLHttpRequest" },
		data: JSON.stringify({
			action: "view",
			uuid_factura: uuid
		}),
		dataType: "json"
	});
	uc007DetailRequest = request;

	request.done(function(res) {
		if (!uc007CurrentDetail(context))
			return;
		if (!uc007ViewResponseValid(res, uuid)) {
			uc007MostrarError((res && res.error) ? res.error : "Resposta SIF no vàlida");
			return;
		}
		uc007DisplaySifView(res, context);
	});

	request.fail(function(jqXHR, textStatus) {
		if (!uc007CurrentDetail(context) || textStatus === 'abort')
			return;
		var message = "No s'ha pogut consultar la factura SIF";
		if (jqXHR.responseJSON && jqXHR.responseJSON.error)
			message = jqXHR.responseJSON.error;
		uc007MostrarError(message);
	});
}

function uc007DisplaySifView(res, context) {
	if (!uc007CurrentDetail(context))
		return;
	amagarLoadingModal();
	$("#modalConsultaInformacio .modal-body").html(uc007RenderFacturaSif(res));
	uc005BindRectificationPanel(res);
	uc004BindInvoiceLinkPanel(res, context);
	$("#modalConsultaInformacio")
		.off('click.uc007Document')
		.on('click.uc007Document', '.uc007-sif-document-download', function() {
			if (uc007CurrentDetail(context))
				uc007DescarregarDocumentSif(parseInt($(this).attr('data-document-id'), 10));
		})
		.off('click.uc007RelatedInvoice')
		.on('click.uc007RelatedInvoice', '.uc007-related-invoice', function() {
			if (!uc007CurrentDetail(context))
				return;
			var relatedUuid = String($(this).attr('data-uuid') || '');
			if (relatedUuid !== '')
				uc007MostrarFacturaSif(relatedUuid);
		});
	$("#modalConsultaInformacio").modal('show');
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
	html += uc007Dl('Data operació', uc007DataOperacio(invoice.data_operacio));
	var beforePayment = uc007InvoiceKinds(invoice).beforePayment;
	html += uc007Dl('Emesa abans de cobrament', beforePayment === null ? 'No disponible' : (beforePayment ? 'Sí' : 'No'));
	html += uc007Dl('Estat factura', invoice.estat_factura);
	html += uc007Dl('Estat cobrament', invoice.estat_cobrament);
	html += uc007Dl('Estat AEAT factura', invoice.estat_aeat_factura || invoice.estat_aeat);
	if (invoice.estat_aeat_registre)
		html += uc007Dl('Estat AEAT últim registre', invoice.estat_aeat_registre);
	if (invoice.estat_aeat_divergent === true)
		html += '<dt>AEAT</dt><dd><span class="label label-warning">Divergència a revisar</span></dd>';
	html += uc007Dl('E_FACT', invoice.e_fact);
	html += uc007Dl('Receptor', billing.name);
	html += uc007Dl('NIF', billing.nif);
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

	html += uc005RenderRectificationPanel(res);

	if (Array.isArray(res.documents) && res.documents.length > 0) {
		html += '<h5>Documents</h5><ul>';
		res.documents.forEach(function(doc) {
			// Align the browser with InvoiceDocumentAccessService: CREATED is
			// metadata only. Never offer bytes before READY/ARCHIVED.
			var documentId = String(doc.ID == null ? '' : doc.ID);
			var validId = /^[1-9][0-9]{0,9}$/.test(documentId) &&
				(documentId.length < 10 || documentId <= '2147483647');
			var documentState = String(doc.ESTAT || '').toUpperCase();
			// Recipient policy (DEC-UC078): READY XML/QR/BIN is not a
			// downloadable fiscal document. The SIF independently enforces ACL.
			var fiscalPdf = typeof doc.TIPUS === 'string' &&
				doc.TIPUS.toUpperCase() === 'PDF';
			var downloadable = fiscalPdf &&
				['READY', 'ARCHIVED'].indexOf(documentState) !== -1;
			html += '<li>' + uc007EscapeHtml(doc.TIPUS || '') + ' · ' +
				uc007EscapeHtml(documentState);
			if (downloadable && validId) {
				html += ' <button type="button" class="btn btn-default btn-xs uc007-sif-document-download" ' +
					'data-document-id="' + documentId + '">Descarregar</button>';
			}
			else {
				html += ' <span class="label label-default">No disponible</span>';
			}
			html += '</li>';
		});
		html += '</ul>';
	}

	html += '</div>';
	return html;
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

function uc007InvoiceKinds(invoice) {
	invoice = uc007Object(invoice) ? invoice : {};
	var status = typeof invoice.estat_factura === 'string' ? invoice.estat_factura.toUpperCase() : null;
	var type = typeof invoice.tipus_factura === 'string' ? invoice.tipus_factura.toUpperCase() : null;
	var series = typeof invoice.tipus_serie === 'string' ? invoice.tipus_serie.toUpperCase() : null;
	var source = typeof invoice.source_channel === 'string' ? invoice.source_channel.toUpperCase() : null;
	var aeat = typeof invoice.estat_aeat === 'string' ? invoice.estat_aeat.toUpperCase() : null;
	function known(flag, inferred) {
		return typeof invoice[flag] === 'boolean' ? invoice[flag] : inferred;
	}
	// MINIMAL already exposes type/status and the integer before-payment field.
	// Hidden series/source are not reconstructed: no invented negative or Normal
	// label when those fields are needed to decide the complete classification.
	return {
		historical: known('is_historical', status === 'HISTORICAL' || aeat === 'NO_VERIFACTU' || source === 'MIGRACIO' ? true :
			(status !== null && aeat !== null && source !== null ? false : null)),
		rectificative: known('is_rectificative', series === 'R' || (type !== null && type.startsWith('R')) ? true :
			(series !== null && type !== null ? false : null)),
		rectifiedOriginal: known('is_rectified_original', status !== null ? status === 'RECTIFIED' : null),
		beforePayment: known('is_before_payment', Number.isInteger(invoice.emesa_abans_cobrament) ?
			invoice.emesa_abans_cobrament === 1 : null)
	};
}

function uc007InvoiceKindHtml(invoice) {
	var kinds = uc007InvoiceKinds(invoice);
	var labels = [];
	if (kinds.historical === true)
		labels.push('<span class="label label-default">Històrica · no VERI*FACTU</span>');
	if (kinds.rectificative === true)
		labels.push('<span class="label label-warning">Rectificativa</span>');
	else if (kinds.rectifiedOriginal === true)
		labels.push('<span class="label label-warning">Original rectificada</span>');
	else if (kinds.beforePayment === true)
		labels.push('<span class="label label-primary">Abans de cobrament</span>');
	else if (kinds.historical === false && kinds.rectificative === false &&
		kinds.rectifiedOriginal === false && kinds.beforePayment === false)
		labels.push('<span class="label label-success">Normal</span>');
	if (labels.length === 0)
		labels.push('<span class="label label-default">Classificació no disponible</span>');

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

/* Legacy results use the canonical read-only adapters. A new sort or selection
   invalidates the previous request even within the same top-level search. */
function mostraLlistatUsuaris(dnies, orderby, asc, generation) {
	if (typeof generation !== 'number')
		generation = uc007SearchGeneration;
	var context = uc007BeginLegacyResult(generation);
	if (!context)
		return;

	var request = $.ajax({
		url: path + "alumnes/mostrarTaulaUsuaris2.php",
		method: "POST",
		headers: { "X-Requested-With": "XMLHttpRequest" },
		data: { dnies: dnies, orderBy: orderby, asc: asc },
		dataType: "html"
	});
	uc007LegacyResultRequest = request;

	request.done(function(res) {
		if (!uc007CurrentLegacyResult(context))
			return;
		if (typeof res !== 'string' || res.startsWith('Error:')) {
			uc007MostrarError('No es pot mostrar la llista de factures històriques.');
			return;
		}
		$('#resultats-cerca').html(res).show();
		amagarLoadingModal();

		$('#resultats-cerca').off('click.uc007LegacyCandidate')
			.on('click.uc007LegacyCandidate', '.seleccionar', function() {
				if (generation !== uc007SearchGeneration)
					return;
				mostrarModalLoading();
				cercarUSuari($(this).attr('id'), generation);
			});
		$('.table-order').off('click.uc007LegacySort')
			.on('click.uc007LegacySort', '.sorting', function() {
				if (generation !== uc007SearchGeneration)
					return;
				mostrarModalLoading();
				var id = String($(this).attr('id') || '').slice(3);
				mostraLlistatUsuaris(dnies, id, $(this).hasClass('asc') ? 0 : 1, generation);
			});
	});
	request.fail(function(jqXHR, textStatus) {
		if (!uc007CurrentLegacyResult(context) || textStatus === 'abort')
			return;
		uc007MostrarError('No s’ha pogut consultar la llista de factures històriques.');
	});
}

function cercarUSuari(dniUser, generation) {
	if (typeof generation !== 'number')
		generation = uc007SearchGeneration;
	var context = uc007BeginLegacyResult(generation);
	if (!context)
		return;

	var request = $.ajax({
		url: path + "alumnes/mostrarTotesFacturesUsuari_Factures.php",
		method: "POST",
		headers: { "X-Requested-With": "XMLHttpRequest" },
		data: { dni: dniUser, cercaPer: uc007SearchTitle },
		dataType: "html"
	});
	uc007LegacyResultRequest = request;

	request.done(function(res) {
		if (!uc007CurrentLegacyResult(context))
			return;
		if (typeof res !== 'string' || !res.includes('id="totes-factures" class="regCursos"')) {
			uc007MostrarError('No es pot mostrar la consulta de factures històriques.');
			return;
		}
		$('#resultats-cerca').html(res).show();
		$('#resultats-cerca .anula-factura').remove();
		amagarLoadingModal();

		$('.regCursos').off('click.uc007LegacyInvoice')
			.on('click.uc007LegacyInvoice', '.cns-informacio', function() {
				if (generation === uc007SearchGeneration)
					mostrarModalConsultaInformacio(String($(this).attr('id') || '').split('-')[1]);
			})
			.on('click.uc007LegacyInvoice', '.prev-factura', function() {
				if (generation === uc007SearchGeneration)
					mostrarModalPrevisualitzaFactura(String($(this).attr('id') || '').split('-')[1]);
			});
	});
	request.fail(function(jqXHR, textStatus) {
		if (!uc007CurrentLegacyResult(context) || textStatus === 'abort')
			return;
		uc007MostrarError('No s’ha pogut consultar l’històric de factures.');
	});
}

/* The canonical GESTIO readers expose metadata only, over GET. There is no
   fiscal preview pagination or legacy PDF download handler in this controller. */
function uc007MostrarHistoric(mode, id) {
	var context = uc007BeginDetail();
	if (typeof id === 'number' && Number.isInteger(id))
		id = String(id);
	if (typeof id !== 'string' || !/^[1-9][0-9]{0,9}$/.test(id) ||
		(id.length === 10 && id > '2147483647')) {
		uc007MostrarError('L’identificador de factura històrica no és vàlid.');
		return;
	}
	var modal = mode === 'summary' ? '#modalPrevisualizaFactura' : '#modalConsultaInformacio';
	var endpoint = mode === 'summary' ? 'mostraModalPrevFactura_Factures.php' : 'mostraModalConsultaInformacio_Factures.php';
	var request = $.ajax({
		url: path + 'alumnes/' + endpoint,
		method: 'GET',
		headers: { 'X-Requested-With': 'XMLHttpRequest' },
		data: { id: id },
		dataType: 'html'
	});
	uc007DetailRequest = request;

	request.done(function(res) {
		if (!uc007CurrentDetail(context))
			return;
		if (typeof res !== 'string' || !res.includes('class="uc001-historical-readonly"')) {
			uc007MostrarError('No es pot mostrar la factura històrica.');
			return;
		}
		$(modal + ' .modal-body').html(res);
		$(modal + ' .editar-apartat, ' + modal + ' .save-result, ' + modal + ' .cancelar-apartat').remove();
		amagarLoadingModal();
		$(modal).modal('show');
	});
	request.fail(function(jqXHR, textStatus) {
		if (!uc007CurrentDetail(context) || textStatus === 'abort')
			return;
		uc007MostrarError('No s’ha pogut consultar la factura històrica.');
	});
}

function mostrarModalConsultaInformacio(id) {
	uc007MostrarHistoric('detail', id);
}

function mostrarModalPrevisualitzaFactura(id) {
	uc007MostrarHistoric('summary', id);
}

function uc004BindInvoiceLinkPanel(res, context) {
    var cfg = window.sifInvoicePaymentLinkConfig || {};
    var invoice = res.invoice || {};
    var entity = Array.isArray(res.resolved_relations) && res.resolved_relations.some(function(rel){return rel.RELATION_TYPE === 'USOC_ENTITY';});
    var gift = Array.isArray(res.resolved_relations) && res.resolved_relations.some(function(rel){return rel.SOURCE_TYPE === 'REGAL';});
    var replacement = Array.isArray(res.rectifications) && res.rectifications.some(function(rect){
        return rect.UUID_FACTURA_RECTIFICATIVA === invoice.uuid_factura && rect.MODE_RECTIFICACIO === 'SUBSTITUCIO';
    });
    if (!cfg.enabled || (!replacement && (invoice.tipus_factura !== 'F1' || (!entity && !gift && uc007InvoiceKinds(invoice).beforePayment !== true))) ||
        !/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(invoice.uuid_factura || '')) return;
    var panel = $('<section class="panel panel-default" style="margin-top:20px">');
    panel.append($('<div class="panel-heading" style="color:#fff;background:#496baa">').text('Enllaç de pagament de la factura'));
    var body = $('<div class="panel-body">').appendTo(panel);
    var info = $('<p role="status" aria-live="polite">').appendTo(body);
    var actions = $('<div style="display:flex;flex-wrap:wrap;gap:8px">').appendTo(body);
    $('#modalConsultaInformacio .modal-body').append(panel);
    var version = 0, busy = false;
    function live() { return uc007CurrentDetail(context) && $.contains(document, panel[0]); }
    function button(label, fn, primary) {
        $('<button type="button">').addClass(primary ? 'btn btn-primary' : 'btn btn-default')
            .text(label).on('click', fn).appendTo(actions);
    }
    function render(r) {
        version = r.version;
        var states = {NOT_CREATED:'Sense enllaç', ACTIVE:'Enllaç actiu', REVOKED:'Enllaç anul·lat',
            PENDING:'Cobrament pendent de conciliació', SETTLED:'Cobrament confirmat'};
        info.text((states[r.state] || 'Estat desconegut') +
            (r.expires_at && r.state === 'ACTIVE' ? ' · Caducitat UTC: ' + r.expires_at : '') +
            (r.ds_order ? ' · Referència: ' + r.ds_order : '') +
            (gift && r.eligible && Number.isInteger(r.gift_pending_cents) ? ' · Saldo pendent: '+(r.gift_pending_cents/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}) : '') +
            (!gift && r.eligible && Number.isSafeInteger(r.remaining_pending_cents) && r.remaining_pending_cents > 0 ? ' · Saldo pendent de la mateixa factura: '+(r.remaining_pending_cents/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}) : '') +
            (r.shared_invoice_count > 1 ? ' · Cobrament conjunt de '+r.shared_invoice_count+' factures de la mateixa operació comercial.' : '') +
            (r.review_required ? ' · Cal revisar la cobertura econòmica o regenerar l’enllaç si ha canviat el document fiscal.' : '') +
            (r.expired_without_response ? ' · Comanda caducada sense resposta: cal verificació bancària al panell privat de recuperació de pagaments.' : '') +
            (r.partial_coverage && r.eligible || r.partial_coverage && r.state==='SETTLED' ? ' · Romanent fora de factura: '+(r.uncovered_cents/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'})+'. L’enllaç original el podrà cobrar després de confirmar i conciliar aquesta factura.' : '') +
            (r.mail ? ' · Sol·licitud de correu registrada; pendent de confirmació.' : ''));
        actions.empty();
        button('Actualitzar estat', function(){request('READ');});
        if(r.state==='PENDING'&&r.denial_candidate)button('Recuperar comanda denegada',function(){if(confirm('Verificar la denegació bancària i retirar la comanda original?'))request('RECOVER');},true);
        if(r.recovered)info.text('Comanda denegada retirada amb evidència bancària. Actualitza l’estat per regenerar l’enllaç.');
        if (r.state === 'NOT_CREATED' && r.eligible) button('Generar enllaç', function(){
            if(confirm(gift?'Es generarà un enllaç per al saldo pendent del regal, sense emetre una nova factura. Continuar?':entity?'Es crearà un enllaç exclusiu per a la quota de l’entitat, sense modificar el de l’alumne. Continuar?':r.partial_coverage?'Primer es cobrarà aquesta factura i, una vegada conciliada, l’enllaç original podrà cobrar només el romanent. Continuar?':r.shared_invoice_count>1?'Es generarà un únic enllaç per al saldo de totes les factures de l’operació. Se substituirà l’enllaç original compartit. Continuar?':'Es substituiran els enllaços originals íntegrament coberts per la factura. Continuar?')) request('PUBLISH');
        }, true);
        if (r.state === 'SETTLED' && r.eligible && (gift || (Number.isSafeInteger(r.remaining_pending_cents) && r.remaining_pending_cents > 0))) button('Generar enllaç del saldo pendent',function(){
            if(confirm(gift?'Generar un nou enllaç per al saldo pendent del mateix regal? El cobrament anterior es conserva.':'Generar un nou enllaç per al saldo pendent de la mateixa factura? El cobrament anterior es conserva; no s’emetrà cap factura nova.'))request('ROTATE');
        },true);
        if (r.state === 'ACTIVE' || r.state === 'REVOKED') {
            if (r.eligible) button('Regenerar enllaç', function(){
                if(confirm('L’enllaç anterior deixarà de funcionar. Els enllaços originals no es reactivaran. Continuar?')) request('ROTATE');
            });
            if (r.state === 'ACTIVE') button('Anul·lar enllaç', function(){
                if(confirm('Anul·lar aquest enllaç? Els enllaços originals no es reactivaran.')) request('REVOKE');
            });
        }
        if (r.state === 'ACTIVE' && typeof r.url === 'string' &&
            /^https:\/\/pay-dev\.prisma\.cat\/(?:factura\/|api\/invoice-payment\/checkout\.php)#ip1\.[a-f0-9]{32}\.[1-9][0-9]{0,9}\.[a-f0-9]{64}$/.test(r.url)) {
            button('Copiar enllaç', function(){
                if(navigator.clipboard) navigator.clipboard.writeText(r.url).then(function(){if(live())info.text('Enllaç copiat.');},function(){if(live())info.text('No s’ha pogut copiar l’enllaç.');});
                else info.text('El navegador no permet copiar l’enllaç.');
            }, true);
            button('Reenviar per correu', function(){
                if(confirm('Enviar l’enllaç al destinatari fiscal confirmat?')) request('RESEND');
            });
        }
        if(r.state==='NOT_CREATED'&&!r.eligible) info.text(r.partial_coverage ? 'Cobertura parcial: queden '+(r.uncovered_cents/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'})+' fora de la factura. Cal revisar el circuit d’emissió del romanent abans de substituir l’enllaç.' : 'Aquesta factura no disposa d’una cobertura econòmica apta per generar un enllaç.');
    }
    function request(action) {
        if(busy||!live())return;
        var payload={uuid_factura:invoice.uuid_factura,action:action,version:version};
        if(action==='RESEND'){
            if(!window.crypto||!crypto.randomUUID){info.text('El navegador no permet confirmar aquesta operació.');return;}
            payload.command=crypto.randomUUID();
        }
        busy=true; actions.find('button').prop('disabled',true); info.text('Consultant el SIF…');
        $.ajax({url:'/ajax/alumnes/sifInvoicePaymentLink.php',method:'POST',contentType:'application/json',dataType:'json',
            headers:{'X-CSRF-Token':cfg.csrf,'X-Requested-With':'XMLHttpRequest'},data:JSON.stringify(payload)})
            .done(function(data){if(live()&&data.ok&&data.result) render(data.result);})
            .fail(function(){if(live()){info.text('No es pot completar l’operació. Revisa l’estat o els permisos abans de tornar-ho a provar.');actions.empty();button('Actualitzar estat',function(){request('READ');});}})
            .always(function(){busy=false;if(live())actions.find('button').prop('disabled',false);});
    }
    request('READ');
}
