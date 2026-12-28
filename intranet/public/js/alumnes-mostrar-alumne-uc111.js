/* INTRANET-DEV DRAFT: read-only SIF UI. Release requires Comvive byte parity,
 * server authorization/CSRF and authenticated HTTP acceptance; flags remain OFF. */
(function ($) {
	'use strict';

	var pending = null;
	var generation = 0;
	function invalidate() {
		generation += 1;
		if (pending && pending.readyState !== 4) pending.abort();
		pending = null;
		$('#promocio-docent-novell').remove();
	}

	function escapeHtml(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function formatEuro(value) {
		if (typeof value !== 'number' && (typeof value !== 'string' || !/^\d+(?:\.\d{1,2})?$/.test(value))) return '—';
		var number = Number(value);
		if (!Number.isFinite(number) || number < 0) return '—';
		return number.toLocaleString('ca-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
	}

	function formatDate(value) {
		if (!value) return '—';
		var normalized = String(value).replace(' ', 'T');
		var date = new Date(normalized);
		if (isNaN(date.getTime())) return escapeHtml(String(value));
		return date.toLocaleString('ca-ES');
	}

	function entitlementLabel(status) {
		var labels = {
			GRANTED: 'Concedit',
			ACTIVE: 'Actiu',
			CODE_PREPARED: 'Codi preparat',
			DELIVERED: 'Enviat',
			PARTIALLY_RESERVED: 'Reserva en curs',
			PARTIALLY_USED: 'Parcialment utilitzat',
			EXHAUSTED: 'Esgotat',
			EXPIRED: 'Caducat',
			CANCELLED: 'Cancel·lat'
		};
		return labels[status] || status || 'Desconegut';
	}

	function applicationLabel(status) {
		var labels = {
			RESERVED: 'Reservat',
			APPLIED: 'Aplicat',
			RELEASED: 'Alliberat',
			REVERSED: 'Revertit'
		};
		return labels[status] || status || '—';
	}

	function amountCell(label, value) {
		return "<div class='col-6 col-md-3 mb-2'><div class='small text-muted'>" +
			escapeHtml(label) + "</div><div class='font-weight-bold'>" + escapeHtml(formatEuro(value)) + "</div></div>";
	}

	function renderRight(right, index) {
		var origin = right.origin || {};
		var html = "<div class='border rounded p-3" + (index > 0 ? " mt-3" : "") + "'>";
		html += "<div class='d-flex justify-content-between align-items-start flex-wrap'>";
		html += "<div><h5 class='mb-1'>Dret promocional docent novell</h5>";
		html += "<div class='text-muted small'>Origen: " +
			escapeHtml((origin.product_code || '—') + ' ' + (origin.product_edition || '')) +
			" · Inscripció #" + escapeHtml(origin.enrollment_id || '—') + "</div></div>";
		html += "<span class='badge badge-secondary'>" + escapeHtml(entitlementLabel(right.display_status)) + "</span></div>";

		html += "<div class='row mt-3'>" +
			amountCell('Concedit', right.original_amount) +
			amountCell('Utilitzat', right.applied_amount) +
			amountCell('Reservat', right.reserved_amount) +
			amountCell('Disponible', right.available_amount) +
			"</div>";

		html += "<div class='small mt-2'><strong>Concessió:</strong> " + formatDate(right.issued_at) +
			" · <strong>Caducitat:</strong> " + formatDate(right.expires_at) +
			" · <strong>Lliurament:</strong> " + escapeHtml(right.delivery_status || 'No consta') + "</div>";

		html += "<div class='mt-3'><strong>Historial d’ús</strong>";
		if (right.applications.length === 0) {
			html += "<div class='text-muted mt-1'>Encara no s'ha utilitzat aquest dret.</div>";
		} else {
			html += "<div class='table-responsive mt-2'><table class='table table-sm'><thead><tr>" +
				"<th>Estat</th><th>Curs destí</th><th>Import</th><th>Factura</th><th>Data</th>" +
				"</tr></thead><tbody>";
			right.applications.forEach(function (app) {
				html += "<tr><td>" + escapeHtml(applicationLabel(app.status)) + "</td>" +
					"<td>" + escapeHtml((app.destination_product_code || '') + ' ' + (app.destination_product_edition || '')) +
					" <span class='text-muted'>#" + escapeHtml(app.destination_enrollment_id || '') + "</span></td>" +
					"<td>" + escapeHtml(formatEuro(app.amount)) + "</td>" +
					"<td>" + escapeHtml(app.invoice_number || '—') + "</td>" +
					"<td>" + formatDate(app.applied_at || app.reserved_at) + "</td></tr>";
			});
			html += "</tbody></table></div>";
		}
		html += "</div></div>";
		return html;
	}

	function csrfToken() {
		return String($('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || '');
	}

	function record(value) {
        return value !== null && typeof value === 'object' && !Array.isArray(value);
    }

    function validResponse(res, id) {
        return record(res) && res.ok === true && res.read_only === true &&
            res.anchor_enrollment_id === id && Array.isArray(res.rights) &&
            res.rights.every(function (right) {
                return record(right) && record(right.origin) &&
                    Array.isArray(right.applications) && right.applications.every(record);
            });
    }

    function firstEnrollmentId() {
        var id = 0;
        $('#resultats-cerca .cns-academic-enrollment').each(function () {
            var match = /^info-academic-([1-9][0-9]{0,9})$/.exec(String(this.id || ''));
            if (match && Number(match[1]) <= 2147483647) {
                id = Number(match[1]);
                return false;
            }
        });
        return id;
    }

    function mountPanel() {
        var panel = $("<section id='promocio-docent-novell' class='card v12-reader-panel'>" +
            "<div class='card-header'><strong>Promoció docent novell</strong></div>" +
            "<div class='card-body' aria-live='polite'></div></section>");
        var economy = $('#uc042-sif-economic-panel');
        if (economy.length) panel.insertBefore(economy);
        else $('#resultats-cerca').append(panel);
    }

    function loadPromotion(dniUser) {
        if (!dniUser || !$('#resultats-cerca').is(':visible')) return;
        invalidate();
        var version = generation;
        var id = firstEnrollmentId();
        mountPanel();
        var body = $('#promocio-docent-novell .card-body');
        function unavailable(message, retry) {
            if (version !== generation) return;
            body.html("<div class='v12-reader-status v12-reader-warning' role='status'>" + escapeHtml(message) + "</div>");
            if (retry) {
                body.append($("<button type='button' class='btn btn-sm btn-outline-primary v12-reader-retry'>Torna a consultar</button>")
                    .on('click', function () {
                        if (version === generation && firstEnrollmentId() === id) loadPromotion(dniUser);
                    }));
            }
        }

        if (!id) {
            unavailable('No s’ha pogut verificar una inscripció d’ancoratge per consultar la promoció.', false);
            return;
        }
        body.html("<div class='v12-reader-status' role='status'>Carregant informació del SIF…</div>");

        pending = $.ajax({
            url: '/ajax/alumnes/mostrarPromocioDocentNovell.php',
            method: 'POST',
            data: { dni: dniUser, id_insc: id, csrfToken: csrfToken() },
            dataType: 'json',
            global: false,
            timeout: 15000
        }).done(function (res) {
            if (version !== generation) return;
            if (!validResponse(res, id)) {
                unavailable('No s’ha pogut acreditar la informació promocional del SIF.', true);
                return;
            }
            if (res.rights.length === 0) {
                // A verified empty result has no right or action to display.
                // Failed/incomplete reads remain visible with the retry.
                body.closest('#promocio-docent-novell').remove();
                return;
            }
            var html = '';
            res.rights.forEach(function (right, index) { html += renderRight(right, index); });
            body.html(html);
        }).fail(function (xhr, status) {
            if (status === 'abort' || version !== generation) return;
            var failure = xhr.responseJSON || {};
            var reference = typeof failure.reference === 'string' && /^[a-f0-9]{16}$/.test(failure.reference)
                ? ' Referència: ' + failure.reference : '';
            if (xhr.status === 401) {
                unavailable('La sessió o l’autorització de la consulta ja no és vàlida. Recarrega la pàgina i comprova la sessió.' + reference, false);
            } else if (xhr.status === 403) {
                unavailable((failure.error === 'SIF_ROLE_DENIED'
                    ? 'No tens permís de lectura de Consulta alumne a la intranet.'
                    : 'No tens autorització per consultar la promoció docent novell al SIF.') + reference, false);
            } else if (xhr.status === 409) {
                unavailable('No s’ha pogut verificar la correspondència entre la inscripció WEB i la identitat promocional.' + reference, false);
            } else if (xhr.status === 503 && failure.error === 'FEATURE_NOT_READY') {
                unavailable('La consulta de promoció docent novell no està habilitada en aquest entorn.' + reference, false);
            } else if ([400,404,405,413,415,422].indexOf(xhr.status) !== -1) {
                unavailable('No s’ha pogut validar la sol·licitud de promoció docent novell. Comprova la fitxa.' + reference, false);
            } else {
                unavailable('El SIF no està disponible per a aquesta consulta.' + reference, true);
            }
        });
    }

	$(document).off('.uc111')
		.on('prisma:alumne:invalidated.uc111', invalidate)
		.on('prisma:alumne:loaded.uc111', function (_event, dni) {
			loadPromotion(String(dni || '').trim());
		});
})(jQuery);
