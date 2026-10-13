(function () {
	'use strict';

	let previewState = null;
	let groupPreviewState = null;
	let preparingEnrollment = null;

	function csrf() {
		const meta = document.querySelector('meta[name="csrf-token-alumnes-lifecycle"]');
		return meta ? meta.getAttribute('content') || '' : '';
	}

	function enrollmentId() {
		const node = document.querySelector('#dades-baixa-inscripcio #id-baixa');
		const raw = node ? node.textContent.trim() : '';
		return /^\d+$/.test(raw) ? Number(raw) : 0;
	}

	function apiUrl(file) {
		return path + 'alumnes/' + file;
	}

	async function postJson(file, payload) {
		const response = await fetch(apiUrl(file), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json; charset=utf-8',
				'Accept': 'application/json',
				'X-CSRF-Token': csrf()
			},
			body: JSON.stringify(payload)
		});

		let data = null;
		try {
			data = await response.json();
		} catch (error) {
			throw new Error('Resposta no vàlida del servei de baixa.');
		}

		if (!response.ok || !data || data.ok === false) {
			const message = data && data.error
				? data.error
				: 'No s’ha pogut completar la baixa SIF.';
			const exception = new Error(message);
			exception.status = response.status;
			throw exception;
		}

		return data;
	}

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function money(value) {
		const number = Number(value || 0);
		return Number.isFinite(number) ? number.toFixed(2) + ' €' : '—';
	}

	function option(value, label, selected) {
		return '<option value="' + esc(value) + '"' +
			(selected ? ' selected' : '') + '>' + esc(label) + '</option>';
	}

	function setConfirmEnabled(enabled) {
		const button = document.querySelector('#modalDonarBaixa .confirma-baixa');
		if (!button) return;
		button.classList.toggle('disabled', !enabled);
		button.setAttribute('aria-disabled', enabled ? 'false' : 'true');
	}

	function hideLegacyEconomicFields() {
		['apagar-baixa', 'pagat-baixa', 'pendent-baixa'].forEach(function (id) {
			const node = document.getElementById(id);
			if (node) {
				const wrapper = node.closest('.d-flex.flex-column');
				if (wrapper) wrapper.style.display = 'none';
			}
		});
	}

	function invoicesHtml(snapshot) {
		const invoices = Array.isArray(snapshot.invoices) ? snapshot.invoices : [];
		if (!invoices.length) {
			return '<div class="small text-muted">No hi ha cap factura SIF emesa per aquesta inscripció.</div>';
		}

		return invoices.map(function (invoice) {
			const paid = money(invoice.net_paid);
			const total = money(invoice.total);
			const rectifications = Array.isArray(invoice.rectifications)
				? invoice.rectifications.length
				: 0;
			return '<div class="border rounded p-2 mb-2 text-start">' +
				'<strong>' + esc(invoice.num_visible || invoice.uuid_factura) + '</strong>' +
				'<div class="small">Total: ' + total + ' · Cobrat net: ' + paid + '</div>' +
				'<div class="small">Cobrament: ' + esc(invoice.estat_cobrament || '—') +
				' · AEAT: ' + esc(invoice.estat_aeat || '—') + '</div>' +
				(rectifications > 0
					? '<div class="small">Rectificatives vinculades: ' + rectifications + '</div>'
					: '') +
				'</div>';
		}).join('');
	}

	function groupRoot(snapshot) {
		const roots = Array.isArray(snapshot && snapshot.fiscal_roots)
			? snapshot.fiscal_roots
			: [];
		const groups = roots.filter(function (invoice) {
			return invoice && invoice.is_group_invoice === true &&
				Number(invoice.group_idpag || 0) > 0;
		});
		return groups.length === 1 ? groups[0] : null;
	}

	function renderGroupRemovalContext(groupResponse) {
		const preview = groupResponse && groupResponse.preview
			? groupResponse.preview
			: {};
		const participant = preview.participant || {};
		const group = preview.group || {};
		const decision = preview.decision || {};
		const panel = document.getElementById('sif-baixa-panel');
		if (!panel) return;

		const existing = document.getElementById('sif-baixa-group-context');
		if (existing) existing.remove();

		const block = document.createElement('div');
		block.id = 'sif-baixa-group-context';
		block.className = 'alert alert-warning text-start py-2';
		block.innerHTML =
			'<strong>UC-016B · participant d’una factura de grup.</strong>' +
			'<div class="small mt-1">IDPAG: ' + esc(preview.idpag || '—') +
			' · Línia facturada: ' + esc(money(participant.billed)) +
			' · Fons atribuïts: ' + esc(money(participant.funds_attributed)) +
			' · Participants després de la baixa: ' +
			esc(group.participants_after == null ? '—' : group.participants_after) +
			'</div>' +
			(decision.fund_scope_ambiguous
				? '<div class="mt-1 text-danger"><strong>Ledger a reconciliar:</strong> ' +
					esc(decision.fund_scope_reason || 'procedència de fons ambigua') +
				  '</div>'
				: '') +
			'<label class="form-label fw-bold mt-2" for="sif-baixa-group-repricing">' +
			'Política de preu dels membres restants</label>' +
			'<select id="sif-baixa-group-repricing" class="form-select">' +
				option(
					'KEEP_EXISTING_MEMBER_PRICES',
					'Mantenir els preus/descomptes ja facturats',
					true
				) +
				option(
					'REPRICE_REMAINING_SEPARATELY',
					'Recalcular el grup restant (requereix classificació separada)',
					false
				) +
			'</select>';

		panel.insertBefore(block, panel.firstChild);

		const economic = document.getElementById('sif-baixa-economic-action');
		if (economic) {
			const compensation = economic.querySelector('option[value="COMPENSATE"]');
			if (compensation) compensation.remove();
			if (economic.value === 'COMPENSATE') economic.value = 'PENDING';
		}
	}

	async function prepareGroupRemoval(id, canonicalResponse) {
		const root = groupRoot(canonicalResponse && canonicalResponse.snapshot);
		if (!root) {
			groupPreviewState = null;
			setConfirmEnabled(true);
			return;
		}

		setConfirmEnabled(false);
		const response = await postJson('sifCanviParticipantGrup.php', {
			action: 'preview_remove',
			uuid_factura: root.uuid_factura,
			id_insc: id
		});

		groupPreviewState = {
			root: root,
			response: response
		};
		renderGroupRemovalContext(response);

		if (response.preview &&
			response.preview.decision &&
			response.preview.decision.fund_scope_ambiguous === true
		) {
			setPanelStatus(
				'La procedència dels fons del participant requereix reconciliació abans de continuar.',
				'warning'
			);
			setConfirmEnabled(false);
			return;
		}

		setConfirmEnabled(true);
	}

	function renderPreview(response) {
		const snapshot = response.snapshot || {};
		const caps = response.capabilities || {};
		const available = Number(snapshot.available_funds || 0);
		const invoiceCount = Number(snapshot.invoice_count || 0);

		let economicOptions = '';
		(caps.economic_actions || []).forEach(function (action) {
			const labels = {
				RETURN: 'Retorn',
				CREDIT: 'Crear saldo',
				COMPENSATE: 'Compensar a una altra inscripció',
				PARTIAL: 'Resolució parcial',
				NO_RETURN: 'No retorn',
				PENDING: 'Pendent de decisió'
			};
			const onlyPending = (caps.economic_actions || []).length === 1
				&& (caps.economic_actions || [])[0] === 'PENDING';
			const selected = onlyPending
				? action === 'PENDING'
				: (available <= 0
					? action === 'NO_RETURN'
					: action === 'PENDING');
			economicOptions += option(action, labels[action] || action, selected);
		});

		let fiscalOptions = '';
		(caps.fiscal_actions || []).forEach(function (action) {
			const labels = {
				RECTIFICATION_COMPLETED: 'Rectificativa ja executada (UC-05)',
				NO_FISCAL_EFFECT: 'Sense efecte fiscal, classificat per UC-74',
				PENDING: 'Pendent de classificació / rectificació'
			};
			const selected = invoiceCount === 0
				? action === 'NO_FISCAL_EFFECT'
				: action === 'PENDING';
			fiscalOptions += option(action, labels[action] || action, selected);
		});

		const beforePaymentWarning = response.invoice_before_payment_detected
			? '<div class="alert alert-warning text-start py-2">' +
				'<strong>Factura emesa abans del cobrament detectada.</strong> ' +
				'Encara que el cobrament sigui 0, la factura forma part de la decisió fiscal.' +
			  '</div>'
			: '';
		const attributionWarning = snapshot.fund_attribution_review_required
			? '<div class="alert alert-danger text-start py-2">' +
				'<strong>Factura compartida / atribució econòmica no resolta.</strong> ' +
				'No es pot atribuir tot el cobrament de la factura a aquesta inscripció. ' +
				'Cal reconciliar el ledger per participant abans de decidir retorn, saldo o compensació.' +
			  '</div>'
			: '';

		const panel = document.createElement('div');
		panel.id = 'sif-baixa-panel';
		panel.className = 'mt-3';
		panel.innerHTML =
			'<div class="alert alert-info text-start py-2">' +
				'<strong>Baixa canònica SIF.</strong> Els imports legacy A PAGAR/PAGAT/PENDENT ' +
				'no decideixen la baixa. La font econòmica és el ledger/assignacions SIF.' +
			'</div>' +
			beforePaymentWarning +
			attributionWarning +
			'<div class="border rounded p-3 mb-3 text-start">' +
				'<div><strong>Situació econòmica canònica</strong></div>' +
				'<div>Fons disponibles: <strong>' + esc(money(snapshot.available_funds)) + '</strong></div>' +
				'<div>Cobrat net assignat: ' + esc(money(snapshot.net_paid_allocated)) + '</div>' +
				'<div class="small text-muted">Font: ' + esc(snapshot.fund_source || '—') + '</div>' +
			'</div>' +
			'<div class="mb-3">' +
				'<div class="text-start mb-2"><strong>Factures SIF relacionades (' +
					esc(invoiceCount) + ')</strong></div>' +
				invoicesHtml(snapshot) +
			'</div>' +
			'<div class="border rounded p-3 mb-3 text-start">' +
				'<label class="form-label fw-bold" for="sif-baixa-economic-action">Decisió econòmica</label>' +
				'<select id="sif-baixa-economic-action" class="form-select mb-2">' +
					economicOptions +
				'</select>' +
				'<div id="sif-baixa-economic-extra"></div>' +
				'<label class="form-label mt-2" for="sif-baixa-economic-reason">Motiu econòmic</label>' +
				'<input id="sif-baixa-economic-reason" class="form-control" maxlength="255" ' +
					'value="' + esc(available <= 0 ? 'Sense fons cobrats disponibles segons SIF' : '') + '">' +
			'</div>' +
			'<div class="border rounded p-3 mb-3 text-start">' +
				'<label class="form-label fw-bold" for="sif-baixa-fiscal-action">Decisió fiscal</label>' +
				'<select id="sif-baixa-fiscal-action" class="form-select mb-2">' +
					fiscalOptions +
				'</select>' +
				'<div id="sif-baixa-fiscal-extra"></div>' +
			'</div>' +
			'<div id="sif-baixa-status" class="small text-start"></div>';

		const reasonSection = document.getElementById('dades-baixa-motiu');
		if (reasonSection && reasonSection.parentNode) {
			reasonSection.parentNode.insertBefore(panel, reasonSection);
		} else {
			const body = document.querySelector('#modalDonarBaixa .modal-body');
			if (body) body.appendChild(panel);
		}

		hideLegacyEconomicFields();
		bindDecisionControls(snapshot);
		if (!groupRoot(snapshot)) {
			setConfirmEnabled(true);
		}
	}

	function refundEvidenceHtml() {
		return '<div class="border rounded p-2 mt-2">' +
			'<div class="form-check mb-2">' +
			'<input id="sif-baixa-refund-confirmed" class="form-check-input" type="checkbox">' +
			'<label class="form-check-label" for="sif-baixa-refund-confirmed">' +
			'El retorn extern ja s’ha executat i està confirmat</label></div>' +
			'<label class="form-label" for="sif-baixa-refund-method">Canal del retorn confirmat</label>' +
			'<select id="sif-baixa-refund-method" class="form-select mb-2">' +
			'<option value="TRANSFERENCIA">Transferència</option>' +
			'<option value="REDSYS">Redsys</option>' +
			'<option value="MANUAL">Manual / altre confirmat</option>' +
			'</select>' +
			'<label class="form-label" for="sif-baixa-refund-reference">Referència externa</label>' +
			'<input id="sif-baixa-refund-reference" class="form-control mb-2" maxlength="120">' +
			'<label class="form-label" for="sif-baixa-refund-date">Data i hora del retorn</label>' +
			'<input id="sif-baixa-refund-date" type="datetime-local" step="60" class="form-control">' +
			'<div class="form-text">Si el retorn encara no s’ha executat, tria “Pendent” i no es crearà cap REFUND.</div>' +
			'</div>';
	}

	function bindDecisionControls(snapshot) {
		const economic = document.getElementById('sif-baixa-economic-action');
		const fiscal = document.getElementById('sif-baixa-fiscal-action');

		function renderEconomicExtra() {
			const target = document.getElementById('sif-baixa-economic-extra');
			if (!target || !economic) return;
			const value = economic.value;
			if (value === 'COMPENSATE') {
				target.innerHTML =
					'<label class="form-label" for="sif-baixa-target-enrollment">Inscripció destí</label>' +
					'<input id="sif-baixa-target-enrollment" type="number" min="1" class="form-control">';
				return;
			}
			if (value === 'RETURN') {
				target.innerHTML = refundEvidenceHtml();
				return;
			}
			if (value === 'PARTIAL') {
				target.innerHTML =
					'<div class="row g-2">' +
					'<div class="col-6"><label class="form-label" for="sif-baixa-return-amount">Retorn</label>' +
					'<input id="sif-baixa-return-amount" type="number" min="0" step="0.01" class="form-control" value="0.00"></div>' +
					'<div class="col-6"><label class="form-label" for="sif-baixa-credit-amount">Saldo</label>' +
					'<input id="sif-baixa-credit-amount" type="number" min="0" step="0.01" class="form-control" value="0.00"></div>' +
					(groupPreviewState ? '' :
						'<div class="col-6"><label class="form-label" for="sif-baixa-compensation-amount">Compensació</label>' +
						'<input id="sif-baixa-compensation-amount" type="number" min="0" step="0.01" class="form-control" value="0.00"></div>') +
					'<div class="col-6"><label class="form-label" for="sif-baixa-nonreturn-amount">No retorn</label>' +
					'<input id="sif-baixa-nonreturn-amount" type="number" min="0" step="0.01" class="form-control" value="0.00"></div>' +
					'<div class="col-12"><label class="form-label" for="sif-baixa-target-enrollment">Inscripció destí (si hi ha compensació)</label>' +
					'<input id="sif-baixa-target-enrollment" type="number" min="1" class="form-control"></div>' +
					'</div>' +
					refundEvidenceHtml();
				return;
			}
			target.innerHTML = '';
		}

		function renderFiscalExtra() {
			const target = document.getElementById('sif-baixa-fiscal-extra');
			if (!target || !fiscal) return;
			const value = fiscal.value;
			if (value === 'NO_FISCAL_EFFECT' && Number(snapshot.invoice_count || 0) > 0) {
				target.innerHTML =
					'<label class="form-label" for="sif-baixa-classification-event">UUID de classificació UC-74</label>' +
					'<input id="sif-baixa-classification-event" class="form-control" maxlength="36">';
				return;
			}
			if (value === 'RECTIFICATION_COMPLETED') {
				target.innerHTML =
					'<label class="form-label" for="sif-baixa-rectifying-invoice">UUID factura rectificativa UC-05</label>' +
					'<input id="sif-baixa-rectifying-invoice" class="form-control" maxlength="36">';
				return;
			}
			if (value === 'PENDING') {
				target.innerHTML =
					'<label class="form-label" for="sif-baixa-fiscal-reason">Motiu / pas pendent</label>' +
					'<input id="sif-baixa-fiscal-reason" class="form-control" maxlength="255" ' +
					'value="Pendent de classificació UC-74 i, si correspon, execució UC-05">';
				return;
			}
			target.innerHTML = '';
		}

		if (economic) economic.addEventListener('change', renderEconomicExtra);
		if (fiscal) fiscal.addEventListener('change', renderFiscalExtra);
		renderEconomicExtra();
		renderFiscalExtra();
	}

	function value(id) {
		const node = document.getElementById(id);
		return node ? String(node.value || '').trim() : '';
	}

	function decimalValue(id) {
		const raw = value(id);
		return raw === '' ? '0.00' : raw.replace(',', '.');
	}

	function refundMovementDate() {
		const raw = value('sif-baixa-refund-date');
		if (!raw) return '';
		const normalized = raw.replace('T', ' ');
		return normalized.length === 16 ? normalized + ':00' : normalized;
	}

	function buildDecision() {
		const economicAction = value('sif-baixa-economic-action');
		const fiscalAction = value('sif-baixa-fiscal-action');

		const reasonNode = document.querySelector('#dades-baixa-motiu #motiu-baixa');
		const administrativeReason = reasonNode
			? String(reasonNode.value || '').trim()
			: '';

		const decision = {
			administrative_reason: administrativeReason,
			economic_action: economicAction,
			economic_reason: value('sif-baixa-economic-reason'),
			fiscal_action: fiscalAction
		};

		if (economicAction === 'PARTIAL') {
			decision.return_amount = decimalValue('sif-baixa-return-amount');
			decision.credit_amount = decimalValue('sif-baixa-credit-amount');
			decision.compensation_amount = decimalValue('sif-baixa-compensation-amount');
			decision.non_return_amount = decimalValue('sif-baixa-nonreturn-amount');
		}
		if (economicAction === 'COMPENSATE' || Number(decision.compensation_amount || 0) > 0) {
			decision.target_enrollment_id = Number(value('sif-baixa-target-enrollment') || 0);
		}

		const returnAmount = economicAction === 'RETURN'
			? Number((previewState && previewState.snapshot
				? previewState.snapshot.available_funds
				: 0) || 0)
			: Number(decision.return_amount || 0);
		if (returnAmount > 0) {
			const confirmation = document.getElementById('sif-baixa-refund-confirmed');
			decision.refund_confirmed = !!(confirmation && confirmation.checked);
			decision.refund_method = value('sif-baixa-refund-method');
			decision.refund_reference = value('sif-baixa-refund-reference');
			decision.refund_movement_date = refundMovementDate();
		}

		if (fiscalAction === 'NO_FISCAL_EFFECT') {
			const uuid = value('sif-baixa-classification-event');
			if (uuid) decision.classification_event_uuid = uuid;
		}
		if (fiscalAction === 'RECTIFICATION_COMPLETED') {
			decision.uuid_rectifying_invoice = value('sif-baixa-rectifying-invoice');
		}
		if (fiscalAction === 'PENDING') {
			decision.fiscal_reason = value('sif-baixa-fiscal-reason');
		}

		return decision;
	}

	function buildGroupDecision() {
		if (!groupPreviewState || !groupPreviewState.response) return null;

		const preview = groupPreviewState.response.preview || {};
		const participant = preview.participant || {};
		const receiver = preview.receiver || {};
		const canonical = buildDecision();
		const available = Number(participant.funds_attributed || 0);
		const economicAction = canonical.economic_action || 'PENDING';
		const fiscalAction = canonical.fiscal_action || 'PENDING';

		let refund = 0;
		let credit = 0;
		let nonReturn = 0;

		if (economicAction === 'RETURN') {
			refund = available;
		} else if (economicAction === 'CREDIT') {
			credit = available;
		} else if (economicAction === 'NO_RETURN') {
			nonReturn = available;
		} else if (economicAction === 'PARTIAL') {
			refund = Number(canonical.return_amount || 0);
			credit = Number(canonical.credit_amount || 0);
			nonReturn = Number(canonical.non_return_amount || 0);
			if (Number(canonical.compensation_amount || 0) > 0) {
				throw new Error(
					'La compensació entre inscripcions de grup requereix un flux específic; no es pot executar des d’aquest modal.'
				);
			}
		} else if (economicAction === 'COMPENSATE') {
			throw new Error(
				'La compensació entre inscripcions de grup no està habilitada en UC-016B.'
			);
		}

		let groupFiscal = 'REVIEW_REQUIRED';
		const evidence = {};
		let rectificationAmount = '0.00';
		if (fiscalAction === 'RECTIFICATION_COMPLETED') {
			groupFiscal = 'RECTIFY_PARTICIPANT_ONLY';
			rectificationAmount = (-Number(participant.billed || 0)).toFixed(2);
			if (canonical.uuid_rectifying_invoice) {
				evidence.uuid_rectifying_invoice =
					canonical.uuid_rectifying_invoice;
			}
		} else if (fiscalAction === 'NO_FISCAL_EFFECT') {
			groupFiscal = 'NO_RECTIFICATION_APPROVED';
			if (canonical.classification_event_uuid) {
				evidence.classification_event_uuid =
					canonical.classification_event_uuid;
			}
		}

		const decision = {
			repricing_policy:
				value('sif-baixa-group-repricing') ||
				'KEEP_EXISTING_MEMBER_PRICES',
			fiscal_action: groupFiscal,
			rectification_amount: rectificationAmount,
			rectification_reason: 'BAIXA_PARTICIPANT_GRUP',
			refund_amount: refund.toFixed(2),
			credit_amount: credit.toFixed(2),
			non_refundable_amount: nonReturn.toFixed(2),
			non_refundable_reason:
				nonReturn > 0
					? (canonical.economic_reason || 'Import no retornable aprovat')
					: '',
			administrative_reason: canonical.administrative_reason || '',
			economic_reason: canonical.economic_reason || '',
			operation_reference:
				'UC016B-' + Number(participant.id_insc || 0)
		};

		if (refund > 0) {
			decision.refund_confirmed = canonical.refund_confirmed === true;
			decision.refund_method = canonical.refund_method || '';
			decision.refund_reference = canonical.refund_reference || '';
			decision.refund_movement_date =
				canonical.refund_movement_date || '';
		}
		if (credit > 0) {
			decision.credit_holder_type = 'RESPONSABLE';
			decision.credit_holder_name = receiver.name || '';
			decision.credit_holder_nif_cif = receiver.nif || '';
		}

		return {
			decision: decision,
			evidence: evidence
		};
	}

	function setPanelStatus(message, level) {
		const node = document.getElementById('sif-baixa-status');
		if (!node) return;
		node.className = 'alert py-2 text-start alert-' + (level || 'info');
		node.textContent = message;
	}

	async function preparePreview(id) {
		if (!id || preparingEnrollment === id || document.getElementById('sif-baixa-panel')) {
			return;
		}
		preparingEnrollment = id;
		previewState = null;
		groupPreviewState = null;
		setConfirmEnabled(false);

		try {
			const response = await postJson('sifBaixa.php', {
				action: 'preview',
				id_insc: id
			});
			previewState = response;
			renderPreview(response);
			await prepareGroupRemoval(id, response);
		} catch (error) {
			setConfirmEnabled(false);
			const body = document.querySelector('#modalDonarBaixa .modal-body');
			if (body) {
				const alert = document.createElement('div');
				alert.id = 'sif-baixa-panel';
				alert.className = 'alert alert-danger text-start mt-3';
				alert.textContent = error.message;
				body.appendChild(alert);
			}
		} finally {
			preparingEnrollment = null;
		}
	}

	async function confirmCanonicalCancellation() {
		const id = enrollmentId();
		const reasonNode = document.querySelector('#dades-baixa-motiu #motiu-baixa');
		const reason = reasonNode ? String(reasonNode.value || '').trim() : '';
		const suppress = !!(
			document.querySelector('#no-enviar-correu-alumne-baixa') &&
			document.querySelector('#no-enviar-correu-alumne-baixa').checked
		);

		if (!id || !reason) {
			setPanelStatus('Cal indicar el motiu de baixa abans de continuar.', 'danger');
			return;
		}
		if (!previewState) {
			setPanelStatus('La situació SIF encara no s’ha pogut carregar. No s’executarà el flux legacy.', 'danger');
			return;
		}

		setConfirmEnabled(false);
		setPanelStatus('Registrant la decisió econòmica i fiscal...', 'info');

		try {
			let execution;
			if (groupPreviewState) {
				const groupCommand = buildGroupDecision();
				if (!groupCommand) {
					throw new Error('No s’ha pogut construir la decisió UC-016B.');
				}
				execution = await postJson('sifCanviParticipantGrup.php', {
					action: 'execute_remove',
					uuid_factura: groupPreviewState.root.uuid_factura,
					id_insc: id,
					decision: groupCommand.decision,
					evidence: groupCommand.evidence
				});
				if (execution.can_finalize_academic !== true) {
					setPanelStatus(
						execution.canonical_block_reason ||
						'El pla de grup encara requereix resolució fiscal, econòmica o de repricing.',
						'warning'
					);
					setConfirmEnabled(true);
					return;
				}
				execution = execution.canonical_execution || {};
			} else {
				execution = await postJson('sifBaixa.php', {
					action: 'execute',
					id_insc: id,
					decision: buildDecision()
				});
			}

			if (execution.can_apply_academic !== true) {
				setPanelStatus(
					'Baixa administrativa registrada al SIF. La baixa acadèmica queda bloquejada. Resol UC-74/UC-05 o l’atribució econòmica pendent, tanca el modal i torna’l a obrir per obtenir un snapshot nou.',
					'warning'
				);
				return;
			}

			setPanelStatus('Decisió SIF resolta. Aplicant baixa acadèmica i Moodle...', 'info');
			const final = await postJson('confirmacioBaixaSif_DonarBaixa.php', {
				id_insc: id,
				motiu: reason,
				suppress_student_notification: suppress
			});

			if (final.state === 'ACADEMIC_REVIEW_REQUIRED') {
				setPanelStatus(
					final.message ||
					'La baixa administrativa està aplicada, però Moodle/accessos requereixen reconciliació. No es repetirà cap efecte econòmic o fiscal.',
					'warning'
				);
				setConfirmEnabled(true);
				return;
			}
			if (final.state !== 'COMPLETED') {
				throw new Error('La baixa no ha arribat a l’estat COMPLETED.');
			}

			setPanelStatus('Baixa completada i comunicació generada des de l’estat final.', 'success');
			window.setTimeout(function () {
				const modalElement = document.getElementById('modalDonarBaixa');
				if (modalElement && window.bootstrap) {
					const instance = bootstrap.Modal.getInstance(modalElement);
					if (instance) instance.hide();
				}
				if (typeof reloadUrl === 'function') {
					reloadUrl();
				} else {
					window.location.reload();
				}
			}, 500);
		} catch (error) {
			setPanelStatus(error.message || 'No s’ha pogut completar la baixa SIF.', 'danger');
			setConfirmEnabled(true);
		}
	}

	function maybePrepareFromDom() {
		const id = enrollmentId();
		if (id > 0 && !document.getElementById('sif-baixa-panel')) {
			preparePreview(id);
		}
	}

	const observer = new MutationObserver(function () {
		maybePrepareFromDom();
	});
	observer.observe(document.documentElement, {
		childList: true,
		subtree: true
	});

	document.addEventListener('click', function (event) {
		const confirm = event.target.closest
			? event.target.closest('#modalDonarBaixa .confirma-baixa')
			: null;
		if (!confirm) return;

		// Captura abans del handler jQuery legacy. Amb la feature SIF activa
		// mai no fem fallback automàtic al POST antic.
		event.preventDefault();
		event.stopPropagation();
		event.stopImmediatePropagation();

		if (confirm.classList.contains('disabled')) return;
		confirmCanonicalCancellation();
	}, true);

	document.addEventListener('shown.bs.modal', function (event) {
		if (event.target && event.target.id === 'modalDonarBaixa') {
			maybePrepareFromDom();
		}
	});
})();
