/* #2179 · Only authenticated server projections. Never build a PAY URL here. */
(function (root) {
    'use strict';
    // Load the dedicated, same-origin payer palette once. No shared modal
    // styles or inline CSS are changed; the stylesheet is scoped to payer UI.
    if (root.document && !root.document.getElementById('prisma-payer-v2-style')) {
        const css=root.document.createElement('link');
        css.id='prisma-payer-v2-style'; css.rel='stylesheet';
        css.href='/css/gestio-pagador-v2.css?v=20261230-3';
        root.document.head.appendChild(css);
    }
    function validContext(data) {
        return !!data && data.ok === true && typeof data.payer === 'string' && typeof data.email === 'string' &&
            typeof data.course === 'string' && Number.isSafeInteger(data.enrollment_id) && data.enrollment_id > 0 &&
            Number.isSafeInteger(data.idpag) && data.idpag > 0 &&
            Number.isSafeInteger(data.price) && data.price >= 0 &&
            Number.isSafeInteger(data.paid) && data.paid >= 0 &&
            Number.isSafeInteger(data.pending) && data.pending === Math.max(0,data.price-data.paid) &&
            ['UNASSIGNED','ASSIGNED','SETTLED','REVIEW'].includes(data.debt_status) &&
            (data.debt_status!=='ASSIGNED'||data.pending>0) && (data.debt_status!=='SETTLED'||data.pending===0) &&
            typeof data.version === 'string' &&
            /^[a-f0-9]{64}$/.test(data.version);
    }
    function validInvitation(reply, context) {
        if (!reply || !context || reply.ok !== true || context.link_available !== true ||
            reply.version !== context.version || !Number.isSafeInteger(context.idpag) || context.idpag <= 0 ||
            reply.idpag !== context.idpag || typeof reply.url !== 'string') return false;
        const match = /^https:\/\/pay-dev[.]prisma[.]cat\/pagament\/#cp2[.]([1-9][0-9]*)[.]([a-f0-9]{64})$/.exec(reply.url);
        return !!match && match[0] === reply.url && match[1] === String(context.idpag);
    }
    function validFiscalPage(page,offset) {
        return !!page && page.state==='VISIBLE_RELATIONS' && page.source==='UC007' &&
            Number.isSafeInteger(offset) && offset>=0 && offset<=1000000 && offset%20===0 &&
            page.offset===offset && Array.isArray(page.items) && page.items.length<=20 &&
            typeof page.has_more==='boolean' && (!page.has_more || page.items.length===20) &&
            page.next_offset===offset+page.items.length;
    }
    function validDirectorySearch(items) {
        return Array.isArray(items)&&items.length<=40&&items.every(item=>!!item&&
            typeof item.entity==='string'&&/^[1-9][0-9]{0,9}$/.test(item.entity)&&
            typeof item.company==='string'&&typeof item.nif==='string');
    }
    function directoryContactChoices(current,detail,entity) {
        if(!detail||!detail.profile||String(detail.profile.entity)!==entity||
            typeof detail.profile.revision!=='string'||!detail.profile.revision||
            !Array.isArray(detail.contacts)) return null;
        const key=c=>JSON.stringify([c.name.trim(),c.surname.trim(),c.email.trim().toLowerCase()]);
        const valid=c=>!!c&&['name','surname','email'].every(k=>typeof c[k]==='string'&&c[k].trim()!=='');
        const seen=new Set(), choices=[];
        if(valid(current))seen.add(key(current));
        const append=(c,primary)=> {
            if(!valid(c)||seen.has(key(c)))return;
            seen.add(key(c));
            choices.push({name:c.name,surname:c.surname,email:c.email,
                responsible:primary&&typeof c.responsible==='string'&&/^[1-9][0-9]{0,9}$/.test(c.responsible)?c.responsible:'',
                primary});
        };
        append(detail.profile,true);
        detail.contacts.forEach(c=>{if(c&&c.primary===false)append(c,false);});
        return choices;
    }
    // The preview and withdrawal must describe the same server projection
    // shown to the operator, not merely echo a version or ticket.
    function sameContext(reply,context) {
        return validContext(reply) && validContext(context) &&
            ['version','enrollment_id','idpag','price','paid','pending','debt_status','fiscal_coverage',
                'course','course_code','course_month','course_year','payer','email','contact_active','qa','link_current']
                .every(k=>reply[k]===context[k]) && sameDebtIdentity(reply,context) &&
            ['debt_pending_cents','link','link_authorization_uuid'].every(k=>(reply.events||{})[k]===(context.events||{})[k]);
    }
    function validWithdrawalPreview(reply,context,reason) {
        return sameContext(reply,context) && context.withdrawal_available===true && reply.withdrawal_available===true &&
            typeof reply.ticket==='string' && /^[a-f0-9]{32}$/.test(reply.ticket) &&
            typeof reason==='string' && reason!=='' && reply.reason===reason;
    }
    // Distinguish the responsibility of the debt from the OTP contact. Never
    // report the contact or the student as the debtor without evidence.
    function sameDebtIdentity(reply,context) {
        const a=reply.events && reply.events.debt || null;
        const b=context.events && context.events.debt || null;
        if(!a||!b) return a===b;
        return ['entity','company','nif'].every(k=>a[k]===b[k]);
    }
    function debtEntityLabel(entity) {
        if(!entity||typeof entity.company!=='string'||!entity.company.trim()) return '';
        const nif=typeof entity.nif==='string'?entity.nif.trim():'';
        return entity.company.trim()+(nif?' · NIF '+nif:'');
    }
    function debtImpact(profile,scope,format) {
        const company=debtEntityLabel(scope.events && scope.events.debt);
        const amount=format(scope.pending);
        if (scope.debt_status==='REVIEW') return 'Assumpció anterior'+(company?' · '+company:'')+' · '+amount+' · Cal revisar el pendent';
        if (profile.release) return 'Retirar l’assumpció'+(company?' de '+company:'')+' · '+amount+' pendents';
        if (profile.debt) return 'Proposta: '+(debtEntityLabel(profile)||'Per completar')+' · '+amount+' pendents';
        if (scope.debt_status==='ASSIGNED') return company?'Es manté '+company+' · '+amount+' pendents':'Responsable no acreditat · '+amount+' pendents';
        if (scope.debt_status==='SETTLED') return 'Sense pendent'+(company?' · Assumpció anterior: '+company:'');
        return 'Sense assumpció registrada · '+amount+' pendents';
    }
    function validPreview(reply,context,mode,requested) {
        if (!sameContext(reply,context) || !requested || !['MAIL','PAY','CONFIRM'].includes(mode) ||
            !reply.draft || typeof reply.reason!=='string' || typeof reply.blocked!=='boolean' ||
            !Array.isArray(reply.missing) || (mode!=='CONFIRM' && reply.ticket!==null) ||
            (reply.ticket!==null && (typeof reply.ticket!=='string'||!/^[a-f0-9]{32}$/.test(reply.ticket)||
                reply.blocked||reply.missing.length))) return false;
        const p=reply.draft;
        return p.entity===requested.entity&&p.responsible===requested.responsible&&reply.reason===(requested.reason??'')&&
            ['entity','responsible','company','nif','address','zip','city','province','country','name','surname','email']
            .every(k=>typeof p[k]==='string') &&
            ['debt','release','invoice','rotate','sync','send'].every(k=>typeof p[k]==='boolean' &&
                p[k]===(k==='release'?(requested[k]??false):requested[k])) &&
            !(p.debt&&p.release) && !(mode!=='CONFIRM'&&p.send) &&
            (!(p.send||mode==='MAIL') || !!reply.mail && typeof reply.mail.subject==='string' && typeof reply.mail.text==='string');
    }
    function confirmed(reply, expectedSend) {
        return !!reply && reply.ok === true && reply.saved === true &&
            typeof reply.queued === 'boolean' && reply.queued === expectedSend;
    }
    function uncertainResult(previous, status) {
        return previous || ![401,403,409,422].includes(status);
    }
    function withdrawalGuard(node, state, canOpen) {
        const locked=()=>{const {busy,ticket,uncertain}=state();return busy || !!ticket || uncertain;};
        const sync=()=>node.toggleClass('payer-v2',locked());
        node.on('payer:closing',e=>{if(locked()) e.preventDefault();});
        return {locked,sync,permits:()=>node.hasClass('payer-v2') || canOpen()};
    }
    function openFailure(xhr) {
        const status=xhr && xhr.status;
        if(status===401) return 'La sessió ha caducat. Torna a iniciar sessió.';
        if(status===403) return 'No tens permís per consultar el gestor del pagador.';
        if(status===404) return 'Gestor no disponible en aquesta ruta.';
        if(status===409) return 'Matrícula, ordre de pagament o atribució econòmica no acreditats per al gestor. Revisa la matrícula.';
        const message=xhr && xhr.responseJSON && xhr.responseJSON.message;
        const ref=typeof message==='string' && /(?:^|\s)Referència: ([a-f0-9]{16})[.]?$/.exec(message);
        // The authorized payer server reports only fixed diagnostic stages.
        // Never render an upstream message or an arbitrary response header.
        const stage=xhr && status>=500 && typeof xhr.getResponseHeader==='function' ?
            xhr.getResponseHeader('X-Intra-Payer-Stage') : null;
        const stages=new Map([
            ['WEB_SCOPE','No s’ha pogut verificar la matrícula a WEB.'],
            ['WEB_AMOUNTS','No s’han pogut verificar els imports a WEB.'],
            ['ECONOMIC_EVIDENCE','No s’ha pogut verificar l’atribució econòmica a SIF.'],
            ['CONTACT_TRANSPORT','No s’ha pogut connectar amb el servei del pagador de SIF.'],
            ['CONTACT_RESPONSE','El servei del pagador de SIF no ha pogut completar la consulta.'],
            ['CONTACT_CONTEXT','La resposta del gestor del pagador no és vàlida.']
        ]);
        return (stages.get(stage)||'No s’ha pogut consultar el pagador.')+' Torna-ho a provar.'+
            (ref?' Referència: '+ref[1]:'');
    }
    function mount($, body, payment, api) {
        const open = payment.find('.payer-v2-open');
        if (open.length !== 1) return;
        const summary = payment.find('.payer-v2-summary');
        const live = () => api.current() && body[0].isConnected && open[0].isConnected;
        const eur = n => (n / 100).toLocaleString('ca-ES', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' €';
        const button = (label, fn, primary) => $('<button type="button" class="btn"></button>')
            .addClass(primary ? 'btn-primary' : 'btn-outline-primary').text(label).on('click', fn);
        const line = (box, label, value) => $('<div class="mb-2"></div>').append(
            $('<small class="d-block text-muted"></small>').text(label), $('<strong></strong>').text(value)).appendTo(box);
        function showHistory(target, events) {
            if (!events || !Array.isArray(events.history) || !events.history.length) return;
            const history=$('<details class="my-2 w-100"><summary>Historial de responsabilitat i enllaços</summary></details>').appendTo(target);
            const labels={ASSIGN:'Assumpció',REPLACE:'Substitució',RELEASE:'Retirada',ROTATE:'Enllaç renovat',REVOKE:'Enllaç revocat'};
            events.history.forEach(e=>{
                if (!e || typeof e.created_at!=='string' || typeof e.actor!=='string' || typeof e.reason!=='string') return;
                const raw=e.pending_cents;
                const amount=(typeof raw==='number' || typeof raw==='string' && /^[0-9]+$/.test(raw))
                    && Number.isSafeInteger(Number(raw)) && Number(raw)>=0 ? eur(Number(raw)) : 'Import no disponible';
                const identity=debtEntityLabel(e.entity);
                const company=identity?' · '+identity:'';
                const receipt=typeof e.request_key==='string' && /^[a-f0-9]{32}$/.test(e.request_key) ? ' · Resguard '+e.request_key : '';
                line(history,e.created_at+' · '+e.actor,(labels[e.operation]||'Canvi')+company+' · '+amount+' · '+e.reason+receipt);
            });
        }
        function fiscalCard(target,data) {
            const fiscal=$('<section class="v12-payer-card payer-v2-fiscal"></section>').appendTo(target);
            fiscal.append($('<h3></h3>').text('Factures i rectificatives vinculades'));
            const coverage=data.fiscal_coverage;
            const label=coverage==='PRIOR'?'Hi ha una factura prèvia. Cal revisar-la abans de canviar el destinatari fiscal.':
                coverage==='NO_LINK_FOUND'?'No s’ha trobat una vinculació prèvia. La cobertura encara s’ha de validar a SIF.':
                'No s’ha pogut acreditar la cobertura fiscal. No es pot confirmar un canvi de destinatari.';
            fiscal.append($('<p class="small"></p>').text(label));
            const docs=data.fiscal_documents||{};
            const list=$('<div></div>').appendTo(fiscal);
            let pageBusy=false;
            function renderPage(page) {
                list.empty();
                if(page.state!=='VISIBLE_RELATIONS'||!Array.isArray(page.items)) {
                    list.append($('<p class="small text-muted"></p>').text('Consulta documental SIF no disponible o no autoritzada.'));
                    return;
                }
                if(!page.items.length) list.append($('<p class="small text-muted"></p>').text('Sense documents relacionats visibles en aquesta consulta.'));
                page.items.forEach(doc=>{
                    if(!doc||typeof doc.reference!=='string'||typeof doc.rectificative!=='boolean')return;
                    const kind=(doc.rectificative?'Rectificativa':doc.rectified_original?'Factura rectificada':
                        doc.before_payment?'Factura abans de pagar':doc.classification_known===true?'Factura':'Document fiscal')+
                        (doc.historical===true?' · Històrica':'');
                    line(list,kind,doc.reference+[doc.date,doc.state,doc.payment_state].filter(v=>typeof v==='string'&&v).map(v=>' · '+v).join(''));
                });
                if(page.source!=='UC007') return;
                if(!validFiscalPage(page,page.offset)) {
                    list.empty().append($('<p class="small text-muted"></p>').text('Pàgina documental no acreditada.'));
                    return;
                }
                const navigation=$('<div class="d-flex flex-wrap gap-2 my-2"></div>').appendTo(list);
                const status=$('<p class="small" role="status"></p>').appendTo(list);
                const controls=[];
                const current=()=>live() && context===data && fiscal[0].isConnected && list[0].isConnected;
                const changePage=offset=>{
                    if(pageBusy||!current()) return;
                    pageBusy=true;
                    controls.forEach(b=>b.prop('disabled',true));
                    status.text('Consultant documents…');
                    api.post({op:'fiscal_page',version:data.version,offset}).done(reply=>{
                        if(!current())return;
                        if(!reply||reply.ok!==true||reply.enrollment_id!==data.enrollment_id||reply.version!==data.version||
                            !validFiscalPage(reply.fiscal_documents,offset)) {
                            status.text('No s’ha pogut acreditar la pàgina. Torna a consultar el pagador.');
                            return;
                        }
                        renderPage(reply.fiscal_documents);
                    }).fail(()=>{if(current())status.text('Consulta documental no disponible. Torna-ho a provar.');})
                      .always(()=>{pageBusy=false;if(current())controls.forEach(b=>b.prop('disabled',false));});
                };
                if(page.offset>0) controls.push(button('Anteriors',()=>changePage(Math.max(0,page.offset-20))));
                if(page.has_more&&page.next_offset<=1000000) controls.push(button('Més factures',()=>changePage(page.next_offset)));
                controls.forEach(b=>navigation.append(b));
                if(page.has_more&&page.next_offset>1000000)status.text('Límit de consulta assolit. Revisa les factures al circuit fiscal.');
            }
            renderPage(docs);
            if(docs.invoice_entry===true && Number.isSafeInteger(data.enrollment_id) && data.enrollment_id>0) {
                fiscal.append($('<a class="btn btn-outline-primary" target="_blank" rel="noopener noreferrer"></a>')
                    .attr('href','/alumnes/factura/#/enrollment/'+data.enrollment_id).text('Consultar factures i revisar rectificatives'));
            }
            fiscal.append($('<p class="small mb-0"></p>').text('El canvi de pagador no modifica ni rectifica factures emeses. Qualsevol rectificació es tramita al circuit de facturació autoritzat.'));
            return fiscal;
        }
        let context, loading = false, withdrawalBusy=()=>false;
        // A later return to Pagament is a new visit even for the same matrícula.
        let visit=0;
        payment.on('info:leave-payment',()=>{
            visit++;
            summary.find('.payer-v2-link > .mt-2').empty();
        });
        function invitation(data) {
            if (data.link_available !== true) return;
            const box=$('<div class="payer-v2-link my-2" role="group" aria-label="Enllaç PAY"></div>');
            const result=$('<div class="mt-2" role="status"></div>');
            let busy=false;
            const lookup=button('Consulta l’enllaç PAY vigent',()=>{
                if (busy || !live() || context!==data || !api.canOpen()) return;
                busy=true;
                lookup.prop('disabled',true);
                result.text('Comprovant l’enllaç…');
                const requestedVisit=visit;
                const current=()=>requestedVisit===visit && live() && context===data && box[0].isConnected && api.canOpen();
                const failed=()=>{
                    if (current()) result.text('No s’ha pogut acreditar l’enllaç vigent. Revisa el pagador o torna-ho a provar.');
                };
                api.post({op:'link',version:data.version}).done(reply=>{
                    if (!current()) return;
                    if (!validInvitation(reply,data)) return failed();
                    const link=$('<a class="d-block text-break" target="_blank" rel="noopener noreferrer"></a>')
                        .attr('href',reply.url).text(reply.url);
                    const hide=button('Oculta l’enllaç',()=>{result.empty();lookup.trigger('focus');});
                    result.empty().append(link,hide);
                }).fail(failed).always(()=>{
                    busy=false;
                    if (live() && context===data && box[0].isConnected) {
                        lookup.prop('disabled',false);
                        if (!api.canOpen()) result.empty();
                    }
                });
            });
            box.append(lookup,result);
            summary.append(box);
        }

        function withdrawal(data) {
            if (data.withdrawal_available !== true) return;
            const box=$('<div class="payer-v2-withdrawal my-2" role="group" aria-label="Retirar accés OTP"></div>').appendTo(summary);
            const status=$('<div role="status" class="mt-2"></div>');
            const reason=$('<textarea class="form-control my-2" maxlength="255" aria-label="Motiu de la retirada"></textarea>');
            let ticket=null, busy=false, uncertain=false;
            // Participate in the existing Consulta navigation/mutation guard,
            // even though the withdrawal is displayed inside Pagament, not
            // the full payer editor. The sentinel is never a visible panel.
            const guard=$('<span class="d-none" aria-hidden="true"></span>').appendTo(box);
            const {locked,sync:updateGuard,permits}=withdrawalGuard(guard,()=>({busy,ticket,uncertain}),()=>api.canOpen());
            function syncGuard(){
                updateGuard();
                if (!locked()) box.find('.info-withdrawal-notice').remove();
            }
            // The host's canOpen() intentionally rejects .payer-v2. An
            // existing withdrawal owns this guard and must be able to recover.
            const current=()=>live() && context===data && box[0].isConnected && permits();
            const start=button('Retirar l’accés OTP del pagador',()=>{
                if (!current() || busy) return;
                start.hide();
                form.show();
                reason.trigger('focus');
            });
            const cancel=button('Cancel·lar',()=>{
                if (busy||uncertain) return;
                form.hide(); start.show(); reason.val(''); status.empty(); ticket=null;
                check.show(); submit.hide(); reason.prop('disabled',false); syncGuard();
            });
            const submit=button('Confirmar retirada de l’accés',()=>{
                if (!current() || busy || !ticket) return;
                busy=true; syncGuard(); submit.prop('disabled',true); cancel.prop('disabled',true);
                api.post({op:'confirm',ticket}).done(reply=>{
                    if (!current()) return;
                    if (!confirmed(reply,false)||reply.receipt!==ticket) return failed();
                    ticket=null; uncertain=false; api.refresh(false,false);
                }).fail(xhr=>{
                    if (!current()) return;
                    if (uncertainResult(uncertain,xhr && xhr.status)) failed();
                    else { ticket=null; submit.hide(); check.show(); reason.prop('disabled',false);
                        status.text('Retirada no confirmada. Torna a consultar el pagador.'); }
                }).always(()=>{
                    busy=false;
                    if (current()) { submit.prop('disabled',false); cancel.prop('disabled',uncertain); }
                    syncGuard();
                });
            },true).hide();
            const reconsult=button('Consulta novament sense reenviar',()=>{
                if (!current() || busy || !uncertain) return;
                if (root.confirm('Consultar l’estat actual no repeteix la retirada. Vols sortir de la recuperació del resguard?')) api.refresh(false,true);
            }).hide();
            function failed() {
                uncertain=true;
                reconsult.show();
                submit.text('Recuperar la mateixa retirada');
                status.text('Resultat incert. Recupera el mateix resguard sense repetir la retirada.');
            }
            const check=button('Revisar retirada',()=>{
                if (!current() || busy || !reason.val().trim()) return status.text('Indica el motiu de la retirada.');
                busy=true; syncGuard(); check.prop('disabled',true); cancel.prop('disabled',true); reason.prop('disabled',true);
                api.post({op:'withdraw_preview',version:data.version,reason:reason.val().trim()}).done(reply=>{
                    if (!current()) return;
                    if (!validWithdrawalPreview(reply,data,reason.val().trim()))
                        return status.text('La proposta ha canviat. Torna a consultar.');
                    ticket=reply.ticket;
                    status.text('Es retirarà l’accés OTP de '+data.payer+' ('+data.email+'). Es mantindran el deute, els cobraments i les factures. Si l’enllaç estava renovat, també quedarà revocat; no es generarà cap enllaç nou automàticament.');
                    check.hide(); submit.show();
                }).fail(()=>{if(current()) status.text('No s’ha pogut preparar la retirada.');})
                  .always(()=>{busy=false;if(current()){check.prop('disabled',false);cancel.prop('disabled',false);reason.prop('disabled',!!ticket);}syncGuard();});
            });
            // Keep the main editor from overwriting the same session ticket.
            const form=$('<div class="border rounded p-2 mt-2"></div>').append(reason,check,submit,cancel,reconsult,status).hide();
            box.append(start,form);
            return locked;
        }

        function load(show) {
            if (loading) return;
            loading = true;
            const requestedVisit=visit;
            context = null;
            withdrawalBusy=()=>false;
            summary.text('Consultant el pagador…');
            open.prop('disabled', true);
            function unavailable(xhr) {
                if (live()) summary.text(openFailure(xhr));
            }
            api.post({op:'open'}).done(data => {
                if (!live()) return;
                if (!validContext(data)) return unavailable();
                if (api.matchesPayment && !api.matchesPayment(data)) {
                    summary.text('La matrícula o l’ordre de pagament no coincideix amb la consulta actual. ');
                    if (api.reloadPayment) summary.append(button('Actualitza la matrícula',()=>{
                        if (live() && api.canOpen()) api.reloadPayment();
                    }));
                    return;
                }
                context = data;
                summary.empty();
                const payerLine=$('<div class="row g-2 mb-2 payer-v2-identity"></div>').appendTo(summary);
                line($('<div class="col-sm-6"></div>').appendTo(payerLine),
                    data.contact_active===false?'Accés de pagament · OTP':'Pagador autoritzat · OTP',
                    data.payer+(data.email?' · '+data.email:'')+
                    (data.contact_active===false?' · Sense contacte específic autoritzat':''));
                line($('<div class="col-sm-6"></div>').appendTo(payerLine),'Facturació',
                    data.profile && data.profile.invoice===true && data.profile.company?
                        data.profile.company+' · Proposta de l’entitat':'Sense proposta fiscal de l’entitat');
                // Keep the payer's WEB snapshot local. The shared money panel
                // owns its own attributed read and must never be overwritten here.
                line(summary,'Pendent de la matrícula segons WEB',eur(data.pending)+' · es concilia en confirmar');
                if (data.events && data.events.debt) {
                    const company=debtEntityLabel(data.events.debt)||'Responsable no acreditat';
                    const label=data.debt_status==='SETTLED'?'Sense pendent · assumpció anterior: '+company:
                        data.debt_status==='ASSIGNED'?'Responsable registrat del pendent: '+company:
                        'Assumpció anterior: '+company+' · cal revisar el pendent';
                    summary.append($('<span class="d-block"></span>').text(label));
                } else if (data.debt_status==='UNASSIGNED') {
                    summary.append($('<span class="d-block"></span>').text('Sense assumpció del pendent registrada'));
                }
                if (data.contact_active===false && data.events && data.events.link==='REVOKE') summary.append($('<span class="d-block"></span>').text('Sense accés autoritzat vigent; cal gestionar un nou enllaç si correspon.'));
                if (data.events && data.events.link) summary.append($('<span class="d-block"></span>').text(
                    data.events.link==='REVOKE'?'Enllaç revocat':data.link_current===true?'Enllaç amb control de versió':'Enllaç anterior no vigent'));
                const delivery=data.delivery||{};
                const states={PENDING:'en cua',REVIEW:'cal revisar',DONE:'actualitzat',SENT:'acceptat pel transport'};
                [['Directori',delivery.directory_state],[Number(delivery.qa)===1?'Correu de prova':'Correu',delivery.mail_state]].forEach(([label,state])=>{
                    if (Object.hasOwnProperty.call(states,state)) summary.append($('<span class="d-block"></span>').text(label+' · '+states[state]));
                });
                showHistory(summary,data.events);
                if (Array.isArray(data.contact_history) && data.contact_history.length) {
                    const history=$('<details class="my-2 w-100"><summary>Historial d’accés OTP</summary></details>').appendTo(summary);
                    data.contact_history.forEach(c=>{
                        if (!c || typeof c.PAYER_NAME!=='string') return;
                        line(history,c.CREATED_AT||'',c.PAYER_NAME+' · '+(c.PAYER_EMAIL||'')+' · '+(c.STATUS==='ACTIVE'?'Actiu':'Revocat')+' · '+(c.CHANGE_REASON||''));
                    });
                }
                if (Array.isArray(data.receipts) && data.receipts.length) {
                    const receipts=$('<details class="my-2 w-100"><summary>Resguards administratius del gestor</summary></details>').appendTo(summary);
                    data.receipts.forEach(r=>{
                        if (!r || typeof r.request_key!=='string' || !/^[a-f0-9]{32}$/.test(r.request_key)) return;
                        const amount=Number(r.pending_cents);
                        const snapshot=Number.isSafeInteger(amount)&&amount>0?' · Pendent en registrar: '+eur(amount):'';
                        const mail=Object.hasOwnProperty.call(states,r.mail_state)?' · Correu: '+states[r.mail_state]:'';
                        const dir=Object.hasOwnProperty.call(states,r.directory_state)?' · Directori: '+states[r.directory_state]:'';
                        line(receipts,r.created_at+' · '+r.actor,'Resguard '+r.request_key+snapshot+mail+dir);
                        if (r.directory_state==='REVIEW'||r.mail_state==='REVIEW') {
                            receipts.append($('<p class="small text-muted"></p>').text(
                                (r.directory_state==='REVIEW'?'Cal conciliar el resguard del directori amb el mateix identificador. ':'')+
                                (r.mail_state==='REVIEW'?'Enviament no acreditat: comprova el transport amb aquest identificador; no el reenviïs automàticament.':'')));
                        }
                    });
                }
                if (Array.isArray(data.withdrawals) && data.withdrawals.length) {
                    const history=$('<details class="my-2 w-100"><summary>Resguards de retirada d’accés</summary></details>').appendTo(summary);
                    data.withdrawals.forEach(r=>{
                        if (!r||typeof r.request_key!=='string'||!/^[a-f0-9]{32}$/.test(r.request_key)) return;
                        line(history,r.created_at+' · '+r.actor,'Resguard '+r.request_key+' · '+r.reason);
                    });
                }
                const fiscalDetails=$('<details class="w-100 my-2"><summary>Factures i rectificatives</summary></details>').appendTo(summary);
                fiscalCard(fiscalDetails,data);
                invitation(data);
                withdrawalBusy=withdrawal(data)||(()=>false);
                if (show && requestedVisit===visit && api.canOpen() && data.pending>0) editor();
                else if (show && data.pending===0) summary.append($('<span class="d-block"></span>').text('Sense import pendent. Historial disponible; només es pot retirar l’accés OTP.'));
            }).fail(unavailable)
              .always(() => { loading=false; if (live()) open.prop('disabled',false); });
        }
        open.on('click', () => {
            if (!live() || withdrawalBusy()) return;
            if (!api.canOpen()) {
                // Refusing a competing editor must not destroy the currently
                // authorized read-only history or document controls.
                let note=summary.find('.payer-v2-busy-note');
                if(!note.length) note=$('<span class="d-block small payer-v2-busy-note" role="status"></span>').appendTo(summary);
                note.text('Guarda o cancel·la l’edició abans de continuar.');
                return;
            }
            load(true);
        });
        load(false);

        function editor() {
            summary.find('.payer-v2-link [role=status]').empty();
            const original = body.children().not('.v3-off').addClass('v3-off');
            const scroll = body.scrollTop();
            const view = $('<section class="payer-v2 text-start w-100"></section>').appendTo(body);
            const modalTitle=body.closest('.modal-content').find('#prisma-academic-title');
            const oldTitle=modalTitle.text();
            modalTitle.text('Gestió del pagador');
            let dirty=false, busy=false, uncertain=false, sequence=0, contacts=[], revision='', entity='', responsible='', selectionPending=false;
            let back;
            const valid = () => live() && view[0].isConnected;
            function close() {
                if (busy || uncertain || (dirty && !root.confirm('Descartar la proposta de pagador?'))) return;
                view.remove(); modalTitle.text(oldTitle); original.removeClass('v3-off'); body.scrollTop(scroll); open.trigger('focus');
            }
            const nav=$('<nav class="v3-tabs" aria-label="Gestió del pagador"></nav>').appendTo(view);
            const status=$('<p role="status" class="small my-2"></p>').appendTo(view);
            const enrollment=$('<section class="v12-payer-context v12-payer-card"></section>');
            enrollment.append($('<h3></h3>').text('Resum de la matrícula'),$('<p></p>').text(context.course));
            const period=[context.course_code,context.course_month,context.course_year].filter(v=>typeof v==='string'&&v).join(' · ');
            if(period) enrollment.append($('<p class="small text-muted"></p>').text(period));
            const figures=$('<div class="v12-payer-figures"></div>').appendTo(enrollment);
            if(Number.isSafeInteger(context.price)&&context.price>=0) line(figures,'Preu del curs',eur(context.price));
            line(figures,'Ja cobrat',eur(context.paid)); line(figures,'Pendent',eur(context.pending));
            const form=$('<div class="row g-3 v12-payer-form"></div>').appendTo(view);
            const left=$('<div class="col-md-8"></div>').appendTo(form);
            const right=$('<aside class="col-md-4"></aside>').appendTo(form);
            right.append(enrollment);
            const currentPayer=$('<section class="v12-payer-card"></section>').appendTo(right);
            line(currentPayer,'Pagador actual',context.profile && context.profile.company ? context.profile.company:context.payer);
            if(context.profile && context.profile.company) line(currentPayer,'Responsable',context.payer);
            if(context.email) line(currentPayer,'Correu OTP',context.email);
            const impact=$('<section class="v12-payer-card border rounded p-3 payer-v2-impact"></section>').appendTo(right);
            fiscalCard(right,context);
            const preview=$('<div class="payer-v2-preview mx-auto w-100" style="max-width:660px"></div>').hide().appendTo(view);
            // Directory feedback stays near the selector. Validation and
            // recovery from the operation must be visible beside its buttons.
            const actionFeedback=$('<p role="status" class="small my-2 payer-v2-action-status"></p>').appendTo(view);
            const foot=$('<div class="d-flex flex-wrap align-items-center gap-2 justify-content-end mt-3 pt-3 border-top payer-v2-footer"></div>').appendTo(view);
            function reportAction(message) {
                actionFeedback.text(message);
                if (message && valid()) actionFeedback[0].scrollIntoView({block:'nearest'});
            }
            let card;
            const heading=(t,action)=>{
                card=$('<section class="v12-payer-card"></section>').appendTo(left);
                const label=$('<h3></h3>').text(t);
                if(action) card.append($('<div class="d-flex flex-wrap gap-2 align-items-baseline justify-content-between mb-2"></div>').append(label,action));
                else card.append(label);
            };
            const inputs={}, flags={};
            function fields(spec) {
                const grid=$('<div class="payer-v2-fields"></div>').appendTo(card);
                spec.forEach(([key,label,width])=>{
                    const wrap=$('<label class="col-12"></label>').addClass('col-sm-'+width).text(label).appendTo(grid);
                    inputs[key]=$('<input class="form-control">').attr({type:key==='email'?'email':'text',maxlength:key==='email'||key==='reason'?254:150}).appendTo(wrap);
                });
            }
            function option(key,text,on) {
                flags[key]=$('<input type="checkbox" class="form-check-input me-2">').prop('checked',on);
                const label=$('<span></span>').text(text);
                $('<label class="d-block my-2"></label>').append(flags[key],label).appendTo(card);
                return label;
            }
            const query=$('<input type="search" class="form-control" placeholder="Escriu per cercar…" aria-label="Nom o NIF">');
            const results=$('<select class="form-select mt-1" aria-label="Entitat"></select>');
            const people=$('<select class="form-select mb-2" aria-label="Responsable"></select>');
            function markUncertain() {
                uncertain=true;
                reportAction('Resultat incert. Recupera la mateixa operació o torna a consultar sense reenviar.');
                if (!foot.find('.payer-reconcile').length) {
                    foot.append(button('Consulta novament sense reenviar',()=>{
                        if (busy || !root.confirm('Revisa el pagador i l’estat del correu sense repetir l’operació?')) return;
                        view.remove(); modalTitle.text(oldTitle);
                        api.refresh(false,true);
                    }).addClass('payer-reconcile'));
                }
            }
            function request(data,done,expectedSend) {
                if (busy || !valid()) return;
                busy=true;
                const current=++sequence;
                const controls=view.find(':enabled').prop('disabled',true);
                status.empty(); actionFeedback.empty();
                const feedback=data.op==='entity_detail'?status:actionFeedback;
                const report=message=>feedback===actionFeedback?reportAction(message):feedback.text(message);
                feedback.text('Consultant…');
                api.post(data).done(res=>{
                    if (!valid() || current!==sequence) return;
                    feedback.empty();
                    if (data.op==='confirm' && (!confirmed(res,expectedSend) || res.receipt!==data.ticket)) return markUncertain();
                    if (res && res.ok===true) done(res);
                    else report('Resposta no confirmada.');
                }).fail(xhr=>{
                    if (!valid()) return;
                    if (data.op==='confirm' && uncertainResult(uncertain,xhr && xhr.status)) {
                        markUncertain();
                    } else {
                        const message = xhr && xhr.responseJSON && xhr.responseJSON.message;
                        const legacyMandate = ['Mandate required', 'Mandate scope mismatch'].includes(message);
                        report(legacyMandate ? 'No s’ha pogut validar l’autorització per a aquesta operació. Cal revisar-la abans de continuar.' : (message || 'Operació no disponible.'));
                        if (data.op==='confirm') foot.find('.payer-confirm').remove();
                    }
                }).always(()=>{
                    busy=false;
                    if (!valid()) return;
                    controls.prop('disabled',false);
                    if (uncertain) {
                        nav.find('button').prop('disabled',true);
                        back.prop('disabled',true);
                        foot.find('button').not('.payer-confirm,.payer-reconcile').prop('disabled',true);
                        foot.find('.payer-confirm').text('Recuperar la mateixa operació');
                    }
                });
            }
            // Directory reads must not freeze typing or replace a newer selection.
            let searchVersion=0, searchTimer;
            function resetSearch() {
                ++searchVersion;
                root.clearTimeout(searchTimer);
                query.val('');
                selectionPending=false;
                results.empty().append(new Option(entity?(selected.company||'Entitat actual'):'Nova entitat',entity));
                status.empty();actionFeedback.empty();
            }
            function search(delayed) {
                if(busy||uncertain||!valid()) return;
                const term=query.val().trim();
                if(!term) return resetSearch();
                root.clearTimeout(searchTimer);
                const version=++searchVersion;
                const active=()=>version===searchVersion&&valid()&&query.val().trim()===term;
                selectionPending=true;
                results.empty().append(new Option('Selecciona una entitat',''));
                if(term.length<2) return status.text('Escriu almenys dos caràcters.');
                status.text('Cercant entitats…');
                function lookup() {
                    if(!active()) return;
                    api.post({op:'search',query:term}).done(res=>{
                        if(!active()) return;
                        if(!res||res.ok!==true||!validDirectorySearch(res.entities)) {
                            status.text('No s’ha pogut acreditar el resultat de la cerca.');return;
                        }
                        const items=res.entities;
                        results.empty().append(new Option(items.length?'Selecciona una entitat':'Cap coincidència',''));
                        const ids=new Set();
                        items.forEach(item=>{
                            if(!ids.has(item.entity)) results.append(new Option(item.company+' · '+item.nif,item.entity));
                            ids.add(item.entity);
                        });
                        status.text(items.length===40?'Es mostren fins a 40 contactes. Concreta la cerca.':
                            ids.size?'Entitats trobades: '+ids.size:'Cap coincidència. Esborra la cerca per recuperar la selecció.');
                    }).fail(()=>{
                        if(active()) status.text('No s’ha pogut consultar el directori. Torna-ho a provar o esborra la cerca.');
                    });
                }
                if(delayed===true) searchTimer=root.setTimeout(lookup,300);
                else lookup();
            }
            query.on('input',()=>search(true));
            query.on('keydown',e=>{if(e.key==='Enter'){e.preventDefault();search();}});
            heading('Entitat pagadora',button('+ Nova entitat',()=>{
                selected={};populate(selected);resetSearch();changed();
            }));
            const entityFields=$('<div class="payer-v2-fields"></div>').appendTo(card);
            entityFields.append($('<label class="col-12 col-sm-6"></label>').text('Cerca per nom o NIF').append(
                $('<div class="input-group mt-1"></div>').append(query,button('Cercar',search))),
                $('<label class="col-12 col-sm-6"></label>').text('Entitat').append(results));
            heading('Responsable que rebrà l’enllaç');
            card.append($('<label class="d-block"></label>').text('Responsable de l’entitat').append(people));
            fields([['name','Nom',6],['surname','Cognoms',6],['email','Correu per a l’enllaç i el codi OTP',12]]);
            heading('Dades fiscals de l’entitat');
            fields([['company','Raó social',8],['nif','NIF',4],['address','Adreça',8],['zip','Codi postal',4],
                ['city','Població',4],['province','Província',4],['country','País · ISO',4]]);
            // The invoice recipient belongs to this draft, not to the
            // directory. An existing entity with no country must declare it
            // explicitly; only new forms keep their existing ES default.
            const provinceBinding=root.PrismaFiscalProvince?.bind(inputs.zip[0],inputs.country[0],inputs.province[0]);
            const syncLabel=option('sync','Actualitzar també la fitxa de l’entitat i el responsable principal',false);
            const syncHelp=$('<p class="small text-muted mb-1"></p>').appendTo(card);
            card.append('<p class="small text-muted mb-0">En una alta es desaran també les dades fiscals. Per modificar les dades fiscals d’una entitat existent, utilitza Generar i editar entitats.</p>');
            heading('Abast del canvi');
            card.append($('<label class="d-block my-2"></label>').append(
                $('<input type="checkbox" class="form-check-input me-2" checked disabled>'),document.createTextNode('Autoritzar el responsable a accedir a PAY')));
            card.append('<p class="small">El responsable rebrà el codi OTP. Es conserven els pagaments i les factures emeses.</p>');
            option('debt','Assignar a l’entitat els '+eur(context.pending)+' pendents',false);
            const events=context.events||{};
            if (events.debt) {
                line(card,'Responsable registrat del pendent',debtEntityLabel(events.debt)||'Responsable no acreditat');
                if (context.debt_status==='REVIEW') card.append('<p class="small">El pendent ha variat respecte de l’assumpció registrada. Cal revisar-lo.</p>');
                option('release','Retirar l’assumpció del pendent sense canviar els cobraments',false);
                flags.release.on('change',()=>{if(flags.release.prop('checked')) flags.debt.prop('checked',false);});
                flags.debt.on('change',()=>{if(flags.debt.prop('checked')) flags.release.prop('checked',false);});
            }
            card.append('<p class="small">Retirar l’assumpció no revoca per si sol l’accés OTP. Per retornar l’accés a l’alumne, utilitza «Retirar l’accés OTP del pagador» a Pagament.</p>');
            // Keep the side history visually separate from impact and fiscal coverage.
            const historyBox=$('<section class="v12-payer-card"></section>');
            showHistory(historyBox,events);
            if(historyBox.children().length) right.append(historyBox);
            option('invoice','Facturar a nom de l’entitat',false);
            option('rotate','Generar un enllaç nou i invalidar l’anterior',true);
            fields([['reason','Motiu del canvi · Ús intern',12]]);
            function populate(p,additional) {
                revision=p.revision||''; entity=p.entity||''; responsible=p.responsible||'';
                Object.keys(inputs).forEach(k=>inputs[k].val(p[k]||(k==='country'&&!entity?'ES':'')));
                provinceBinding?.reset();
                people.empty();
                contacts=Array.isArray(additional)?additional:[];
                if (responsible || p.name || p.email) people.append(new Option((p.name||'')+' '+(p.surname||'')+' · '+(p.email||''),'current'));
                contacts.forEach((c,i)=>{
                    if(c && c.primary===false && typeof c.name==='string'&&typeof c.surname==='string'&&typeof c.email==='string')
                        people.append(new Option(c.name+' '+c.surname+' · '+c.email,String(i)));
                });
                people.append(new Option('+ Nou responsable','new'));
                flags.sync.prop('checked',false).prop('disabled',false);
                flags.invoice.prop('checked',false);
                // Replacing the proposal must never carry an earlier debt decision.
                flags.debt.prop('checked',false);
                if(flags.release) flags.release.prop('checked',false);
            }
            let initial=context.profile||{}, selected=initial;
            results.on('change',()=>{
                const id=results.val();
                if(!id) {selectionPending=true;return;}
                selectionPending=true;
                request({op:'entity_detail',entity:id},res=>{
                    if(!res.profile||String(res.profile.entity)!==id||typeof res.profile.revision!=='string') {
                        status.text('No s’ha pogut acreditar la fitxa de l’entitat.');return;
                    }
                    selected=res.profile;
                    populate(selected,res.contacts);
                    resetSearch();
                    changed();
                    if(res.fiscal_fields_available!==true) status.text('Província i país no acreditats al directori. Completa o revisa aquestes dades per a la proposta; no són dades fiscals desades.');
                    else if(res.additional_contacts_available!==true) status.text('Responsables complementaris no disponibles.');
                });
            });
            people.on('change',()=>{
                const pick=people.val(), p=pick==='current'?selected:contacts[pick]||{};
                responsible=pick==='current'||p.primary===true?(p.responsible||''):'';
                ['name','surname','email'].forEach(k=>inputs[k].val(p[k]||''));
                flags.sync.prop('checked',false).prop('disabled',pick!=='current'&&pick!=='new');
                changed();
            });
            function values(send) {
                const data={entity,responsible,send};
                Object.keys(inputs).forEach(k=>data[k]=inputs[k].val().trim());
                Object.keys(flags).forEach(k=>data[k]=flags[k].prop('checked'));
                return data;
            }
            function renderImpact(target,p,scope) {
                target.empty();
                target.append($('<h3></h3>').text('Què canviarà?'));
                line(target,'Matrícula',scope.course);
                line(target,'Ja cobrat · es conserva la titularitat original',eur(scope.paid));
                line(target,'Pendent',eur(scope.pending));
                line(target,'Pagador actual',scope.payer);
                line(target,'Accés a PAY i codi OTP',[p.name,p.surname].filter(Boolean).join(' ')||'Per completar');
                if(p.email) line(target,'Correu',p.email);
                line(target,'Responsable del pendent',debtImpact(p,scope,eur));
                line(target,'Proposta de facturació',p.invoice?p.company||'Per completar':'Sense proposta fiscal de l’entitat');
                if(p.sync) line(target,'Entitat al directori',p.company||'Per completar');
                if(p.invoice||p.sync) {
                    line(target,'NIF',p.nif);
                    line(target,'Adreça fiscal',[p.address,p.zip,p.city,p.province,p.country].filter(Boolean).join(' · '));
                }
                target.append($('<p class="small payer-v2-impact-note"></p>').text(p.invoice?'PAY mostrarà la proposta fiscal de l’entitat, subjecta a validació.':'PAY no mostrarà les dades fiscals de l’alumne. Es conserven les factures emeses.'));
                if(p.invoice&&scope.fiscal_coverage!=='NO_LINK_FOUND') target.append($('<p class="alert alert-warning small"></p>').text('Cal revisar la cobertura fiscal abans de confirmar el canvi.'));
                target.append($('<p class="small mb-0"></p>').text(p.sync?'Canvi també al directori compartit.':'Només aquesta matrícula.'));
            }
            function update() {
                const p=values(false);
                syncLabel.text(p.entity?'Actualitzar també la fitxa de l’entitat i el responsable principal':'Afegir l’entitat i el responsable al directori');
                syncHelp.text(p.sync?'Es demanarà confirmació abans de modificar el directori.':'Els canvis només s’aplicaran a aquesta matrícula.');
                renderImpact(impact,p,context);
            }
            function changed(){dirty=true;status.empty();actionFeedback.empty();update();}
            form.on('input change','input:not([type=search])',changed);
            populate(initial);
            if(initial.entity) results.empty().append(new Option(initial.company||'Entitat actual',initial.entity));
            else results.empty().append(new Option('Nova entitat',''));
            // Debt is never carried into a new request implicitly. Preserve the
            // existing fiscal proposal for the same profile, not a new entity.
            if (context.profile && initial.invoice===true) flags.invoice.prop('checked',true);
            if (events.link) {
                flags.rotate.prop('checked',true).prop('disabled',true);
                card.append('<p class="small">El canvi de pagador invalidarà l’accés anterior i generarà una nova versió.</p>');
            }
            update();
            function show(n) {
                body.scrollTop(0);
                status.empty();actionFeedback.empty();
                form.toggleClass('v3-off',n!==0);preview.empty().toggle(n!==0);
                nav.toggle(n!==3).children().each(function(i){$(this).attr('aria-pressed',String(i===n));});
                modalTitle.text(['Gestió del pagador','Previsualització del correu','Vista del pagador','Confirmació del canvi'][n]);
                foot.empty();
                if(n===0) {
                    back=button('← Tornar a Pagament',close).addClass('me-auto');
                    foot.append(back,button('Guardar',()=>draft(3,false)),button('Guardar i enviar',()=>draft(3,true),true));
                } else {
                    back=button(n===3?'Torna a editar':'← Tornar al gestor',()=>show(0)).addClass('me-auto');
                    foot.append(back);
                    if(n===1) foot.append(button('Veure PAY',()=>draft(2,false),true));
                    if(n===2) foot.append($('<small class="text-muted"></small>').text('Previsualització · Sense cobrament'));
                }
            }
            function mailPreview(res,p,interactive) {
                const letter=$('<section class="v12-payer-card border rounded p-3 payer-v2-letter"></section>').appendTo(preview);
                line(letter,res.qa?'Destinatari previst':'Per a',p.name+' '+p.surname+' · '+p.email);
                if(res.qa) letter.append($('<p class="small alert alert-info"></p>').text('Enviament de prova · Només a la bústia de proves de DEV.'));
                letter.append($('<hr>'),$('<h3></h3>').text(res.mail.subject));
                const parts=res.mail.text.split('[ENLLAC_PAY]');
                const paragraph=value=>$('<p style="white-space:pre-wrap"></p>').text(value);
                if(interactive&&parts.length===2) {
                    letter.append(paragraph(parts[0]),button('Accedeix al pagament →',()=>draft(2,false),true)
                        .attr('aria-label','Veure la previsualització de PAY, sense iniciar cap pagament'),paragraph(parts[1]));
                } else letter.append(paragraph(parts.join('Enllaç de pagament · disponible en el correu enviat')));
                preview.append($('<p class="small text-muted text-center"></p>').text(
                    interactive?'Esborrany del correu · No s’envia cap correu.':'L’enllaç real es generarà al circuit autoritzat després de confirmar l’enviament.'));
            }
            function payPreview(res,p) {
                const pay=$('<section class="payer-v2-pay"></section>').appendTo(preview);
                const header=$('<div class="payer-v2-pay-header d-flex flex-wrap justify-content-between align-items-center gap-2"></div>').appendTo(pay);
                header.append($('<strong></strong>').text('PrisMa'),$('<span></span>').text('Pagament del curs'));
                const panel=$('<div class="v12-payer-card"></div>').appendTo(pay);
                if(res.blocked) {
                    panel.append($('<h3></h3>').text('Pagament en revisió'),
                        $('<p class="alert alert-warning small"></p>').text('Cal revisar les factures o la cobertura fiscal abans de confirmar el canvi.'));
                    return;
                }
                const at=p.email.lastIndexOf('@');
                const masked=at>0?p.email.slice(0,1)+'•••'+p.email.slice(at):'el correu autoritzat';
                const verification=$('<div class="payer-v2-verification"></div>').appendTo(panel);
                verification.append($('<h3></h3>').text('Verifica el teu correu'),
                    $('<p></p>').text('PAY enviarà el codi de verificació a '+masked+'.'));
                const surface=$('<div class="payer-v2-after-verification"></div>').appendTo(panel);
                surface.append($('<hr>'),$('<small></small>').text('Després de verificar el correu'),$('<h3></h3>').text(res.course));
                const period=[res.course_code,res.course_month,res.course_year].filter(v=>typeof v==='string'&&v).join(' · ');
                if(period) surface.append($('<p class="small text-muted"></p>').text(period));
                const figures=$('<div class="v12-payer-figures"></div>').appendTo(surface);
                line(figures,'Import pendent',eur(res.pending));
                const contact=$('<div class="v12-payer-context"></div>').appendTo(surface);
                line(contact,'Contacte de pagament',p.name+' '+p.surname+' · '+p.email);
                if(p.invoice) {
                    surface.append($('<h3></h3>').text('Dades de facturació'));
                    const rows=$('<dl class="row g-2 mb-2"></dl>').appendTo(surface);
                    [['Raó social',p.company],['NIF',p.nif],['Adreça',p.address],['Codi postal',p.zip],
                        ['Població',p.city],['Província',p.province],['País',p.country]].forEach(([label,value])=>{
                        rows.append($('<dt class="col-5 mb-0 text-muted"></dt>').text(label),$('<dd class="col-7 mb-0 fw-semibold"></dd>').text(value));
                    });
                    surface.append($('<p class="small text-muted"></p>').text('Si alguna dada és incorrecta, contacteu amb Secretaria abans de pagar.'));
                } else surface.append($('<p class="small text-muted"></p>').text('Les dades fiscals de l’alumne no es mostren.'));
                surface.append($('<p class="small alert alert-info mb-0"></p>').text('Vista prevista després de verificar el correu. No s’ha emès cap OTP ni s’ha iniciat cap cobrament.'));
            }
            function draft(n,send) {
                const data=values(send);
                if(selectionPending) return reportAction('Selecciona una entitat, esborra la cerca o tria Nova entitat.');
                if (data.sync && data.entity && !revision) return reportAction('Torna a cercar l’entitat abans de modificar el directori.');
                if (n===3&&!data.reason) return reportAction('Indica el motiu del canvi.');
                const mode=n===1?'MAIL':n===2?'PAY':'CONFIRM';
                request({op:'preview',data,revision,version:context.version,preview_mode:mode},res=>{
                    if (!validPreview(res,context,mode,data)) {
                        return reportAction('La matrícula ha canviat. Torna a obrir la fitxa.');
                    }
                    show(n);
                    const p=res.draft;
                    if(n===1) mailPreview(res,p,true);
                    if(n===2) payPreview(res,p);
                    if(n===3) {
                        // The server may normalize or reject directory/fiscal
                        // values. Review the actual draft bound to this ticket.
                        const review=$('<section class="v12-payer-card border rounded p-3 payer-v2-review payer-v2-impact"></section>').appendTo(preview);
                        renderImpact(review,p,res);
                        line(review,'Motiu intern',res.reason);
                        line(review,'Enllaç',p.rotate?'Invalidar l’anterior i generar-ne un de nou':(send?'Enviar una invitació sense invalidar els enllaços anteriors':'Mantenir l’enllaç'));
                        review.append($('<p class="small alert alert-info mb-0"></p>').text('Es conserven els '+eur(res.paid)+' ja cobrats i les factures emeses.'));
                        if(res.contact_active===true && res.email && res.email.trim().toLowerCase()!==p.email.trim().toLowerCase())
                            line(review,'Accés OTP','El correu anterior deixarà de tenir accés a aquesta matrícula.');
                        if(send) mailPreview(res,p,false);
                        else preview.append($('<p class="small text-muted"></p>').text('Sense enviar el correu.'));
                        if(!res.ticket || res.blocked || (Array.isArray(res.missing) && res.missing.length)) {
                            const names={debt_review:'revisió del pendent registrat',release:'retirada de l’assumpció',renew:'cal renovar l’enllaç protegit',send_rotated:'enviament de l’enllaç renovat',create:'alta d’entitat',sync:'directori compartit',send:'enviament de correu',debt:'assumpció del pendent',rotate:'renovació de l’enllaç'};
                            const missing=(Array.isArray(res.missing)?res.missing:[]).map(k=>names[k]).filter(Boolean);
                            reportAction(missing.length?'Connexions pendents de '+missing.join(', ')+'.':'Confirmació no habilitada en aquest entorn.');
                        }
                        else foot.append(button(send?'Confirmar i enviar':'Confirmar el canvi',()=>{
                            request({op:'confirm',ticket:res.ticket},reply=>{
                                dirty=false; view.remove(); modalTitle.text(oldTitle); api.refresh(reply.queued,false);
                            },send);
                        },true).addClass('payer-confirm'));
                    }
                    if(res.blocked) reportAction(res.fiscal_coverage==='PRIOR'?
                        'Factura prèvia. Cal revisar la cobertura fiscal abans de confirmar.':
                        'Cobertura fiscal no acreditada. Cal revisar-la abans de confirmar.');
                });
            }
            nav.append(button('Pagador i facturació',()=>show(0)),button('Correu al responsable',()=>draft(1,false)),
                button('Vista PAY',()=>draft(2,false)));
            view.on('payer:closing',e=>{if(busy || uncertain || (dirty&&!root.confirm('Descartar la proposta de pagador?'))) e.preventDefault();});
            show(0);
            // The saved enrollment profile is not the current directory card.
            // Read the same owner detail on reopening, but do not replace any
            // saved field, fiscal proposal, revision or scope automatically.
            // The usual explicit entity search is still required for sync.
            if(typeof initial.entity==='string'&&/^[1-9][0-9]{0,9}$/.test(initial.entity)) {
                const initialEntity=initial.entity;
                request({op:'entity_detail',entity:initialEntity},res=>{
                    if(selected!==initial||entity!==initialEntity)return;
                    const choices=directoryContactChoices(initial,res,initialEntity);
                    if(choices===null) {
                        status.text('No s’han pogut acreditar els responsables del directori. Es conserva el perfil de la matrícula.');
                        return;
                    }
                    const currentChoice=people[0].value; // Options are temporarily disabled by request().
                    people.find('option[value="new"]').remove();
                    contacts=choices;
                    contacts.forEach((c,i)=>people.append(new Option(
                        (c.primary?'Principal del directori · ':'')+c.name+' '+c.surname+' · '+c.email,String(i))));
                    people.append(new Option('+ Nou responsable','new')).val(currentChoice);
                    if(res.additional_contacts_available!==true)
                        status.text('Responsables complementaris no disponibles. Es conserva el perfil de la matrícula.');
                });
            }
        }
    }
    root.PrismaPayerV2={mount,validContext,validInvitation,validFiscalPage,validPreview,confirmed,uncertainResult,withdrawalGuard,openFailure,validDirectorySearch,directoryContactChoices,validWithdrawalPreview,debtImpact};
}(window));

