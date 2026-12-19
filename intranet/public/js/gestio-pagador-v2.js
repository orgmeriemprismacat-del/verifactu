/* #2179 · Only authenticated server projections. Never build a PAY URL here. */
(function (root) {
    'use strict';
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
        let context;
        function load(show) {
            open.prop('disabled', true);
            api.post({op:'open'}).done(data => {
                if (!live() || !data.ok) return;
                context = data;
                summary.text('Pagador autoritzat · ' + data.payer + (data.email ? ' · ' + data.email : '') +
                    (data.profile && data.profile.invoice ? ' · Facturació · ' + data.profile.company : ''));
                if (Number.isSafeInteger(data.pending) && data.pending >= 0)
                    summary.append($('<span class="d-block"></span>').text('Import pendent segons el context del pagador · '+eur(data.pending)));
                if (data.events && data.events.debt) summary.append($('<span class="d-block"></span>').text('Pendent a càrrec de '+data.events.debt.company));
                if (data.events && data.events.link) summary.append($('<span class="d-block"></span>').text(data.events.link==='REVOKE'?'Enllaç revocat':'Enllaç amb control de versió'));
                const delivery=data.delivery||{};
                const states={PENDING:'en cua',REVIEW:'cal revisar',DONE:'actualitzat',SENT:'acceptat pel transport'};
                [['Directori',delivery.directory_state],[Number(delivery.qa)===1?'Correu de prova':'Correu',delivery.mail_state]].forEach(([label,state])=>{
                    if (Object.hasOwnProperty.call(states,state)) summary.append($('<span class="d-block"></span>').text(label+' · '+states[state]));
                });
                if (show && api.canOpen()) editor();
            }).fail(() => { if (live()) summary.text('No s’ha pogut consultar el pagador.'); })
              .always(() => { if (live()) open.prop('disabled',false); });
        }
        open.on('click', () => {
            if (!api.canOpen()) return summary.text('Guarda o cancel·la l’edició abans de continuar.');
            load(true);
        });
        load(false);

        function editor() {
            const original = body.children().not('.v3-off').addClass('v3-off');
            const scroll = body.scrollTop();
            const view = $('<section class="payer-v2 text-start w-100"></section>').appendTo(body);
            const title = $('<div class="d-flex flex-wrap justify-content-between align-items-center mb-3"></div>').appendTo(view);
            let dirty=false, busy=false, uncertain=false, sequence=0, items=[], revision='', entity='', responsible='';
            const valid = () => live() && view[0].isConnected;
            function close() {
                if (busy || (dirty && !root.confirm('Descartar la proposta de pagador?'))) return;
                view.remove(); original.removeClass('v3-off'); body.scrollTop(scroll); open.trigger('focus');
            }
            title.append($('<h2 class="h5"></h2>').text('Gestionar pagador'),button('← Tornar a Pagament',close));
            const nav=$('<nav class="v3-tabs"></nav>').appendTo(view);
            const status=$('<p role="status" class="small my-2"></p>').appendTo(view);
            const form=$('<div class="row g-3"></div>').appendTo(view);
            const left=$('<div class="col-md-8"></div>').appendTo(form);
            const right=$('<aside class="col-md-4"></aside>').appendTo(form);
            const impact=$('<div class="border rounded p-3 bg-light"></div>').appendTo(right);
            const preview=$('<div class="border rounded p-3"></div>').hide().appendTo(view);
            const foot=$('<div class="d-flex flex-wrap gap-2 justify-content-end mt-3"></div>').appendTo(view);
            const heading=t=>$('<h3 class="h6 mt-3 mb-2"></h3>').text(t).appendTo(left);
            const inputs={}, flags={};
            function fields(spec) {
                const grid=$('<div class="row g-2"></div>').appendTo(left);
                spec.forEach(([key,label,width])=>{
                    const wrap=$('<label class="col-12"></label>').addClass('col-sm-'+width).text(label).appendTo(grid);
                    inputs[key]=$('<input class="form-control" maxlength="150">').attr('type',key==='email'?'email':'text').appendTo(wrap);
                });
            }
            function option(key,text,on) {
                flags[key]=$('<input type="checkbox" class="form-check-input me-2">').prop('checked',on);
                $('<label class="d-block my-2"></label>').append(flags[key],document.createTextNode(text)).appendTo(left);
            }
            heading('Entitat pagadora');
            const query=$('<input type="search" class="form-control" placeholder="Nom o NIF" aria-label="Nom o NIF">');
            const results=$('<select class="form-select mt-2" aria-label="Entitat"></select>');
            const people=$('<select class="form-select mb-2" aria-label="Responsable"></select>');
            function request(data,done) {
                if (busy) return;
                busy=true;
                const current=++sequence;
                const controls=view.find(':enabled').prop('disabled',true);
                status.text('Consultant…');
                api.post(data).done(res=>{
                    if (!valid() || current!==sequence) return;
                    status.empty();
                    if (res.ok) done(res);
                    else status.text('Resposta no confirmada.');
                }).fail(xhr=>{
                    if (!valid()) return;
                    if (data.op==='confirm' && (uncertain || ![403,409,422].includes(xhr.status))) {
                        uncertain=true;
                        status.text('Resultat incert. Recupera la mateixa operació abans de fer un altre canvi.');
                    } else {
                        const message = xhr.responseJSON && xhr.responseJSON.message;
                        const legacyMandate = ['Mandate required', 'Mandate scope mismatch'].includes(message);
                        status.text(legacyMandate ? 'No s’ha pogut validar l’autorització per a aquesta operació. Cal revisar-la abans de continuar.' : (message || 'Operació no disponible.'));
                        if (data.op==='confirm') foot.find('.payer-confirm').remove();
                    }
                }).always(()=>{
                    busy=false;
                    if (!valid()) return;
                    controls.prop('disabled',false);
                    if (uncertain) {
                        nav.find('button').prop('disabled',true);
                        foot.find('button').not('.payer-confirm').prop('disabled',true);
                        foot.find('.payer-confirm').text('Recuperar la mateixa operació');
                    }
                });
            }
            function search() {
                const term=query.val().trim();
                if (term.length<2) return status.text('Escriu almenys dos caràcters.');
                request({op:'search',query:term},res=>{
                    items=res.entities;
                    results.empty().append(new Option(items.length?'Selecciona una entitat':'Cap coincidència',''));
                    const ids=new Set();
                    items.forEach(item=>{
                        if (!ids.has(item.entity)) results.append(new Option(item.company+' · '+item.nif,item.entity));
                        ids.add(item.entity);
                    });
                    if (items.length===40) status.text('Es mostren fins a 40 contactes. Concreta la cerca.');
                });
            }
            query.on('keydown',e=>{if(e.key==='Enter'){e.preventDefault();search();}});
            left.append($('<div class="input-group"></div>').append(query,button('Cercar',search),
                button('Nova entitat',()=>{results.val('');populate({});changed();})),results);
            heading('Responsable que rebrà l’enllaç');
            left.append(people);
            fields([['name','Nom',5],['surname','Cognoms',7],['email','Correu per a l’enllaç i el codi OTP',12]]);
            heading('Dades fiscals de l’entitat');
            fields([['company','Raó social',8],['nif','NIF',4],['address','Adreça',8],['zip','Codi postal',4],
                ['city','Població',4],['province','Província',4],['country','País · ISO',4]]);
            option('sync','Actualitzar també el directori compartit',false);
            heading('Abast del canvi');
            left.append('<p class="small">El responsable rebrà el codi OTP. Es conserven els pagaments i les factures emeses.</p>');
            option('debt','Assignar a l’entitat els '+eur(context.pending)+' pendents',true);
            const events=context.events||{};
            if (events.debt) {
                line(left,'Responsable actual del pendent',events.debt.company);
                option('release','Retirar l’assumpció del pendent sense canviar els cobraments',false);
                flags.release.on('change',()=>{if(flags.release.prop('checked')) flags.debt.prop('checked',false);});
                flags.debt.on('change',()=>{if(flags.debt.prop('checked')) flags.release.prop('checked',false);});
            }
            if (events.history && events.history.length) {
                const history=$('<details class="my-2"><summary>Historial de responsabilitat i enllaços</summary></details>').appendTo(left);
                const labels={ASSIGN:'Assumpció',REPLACE:'Substitució',RELEASE:'Retirada',ROTATE:'Enllaç renovat',REVOKE:'Enllaç revocat'};
                events.history.forEach(e=>line(history,e.created_at+' · '+e.actor,(labels[e.operation]||'Canvi')+' · '+eur(Number(e.pending_cents))+' · '+e.reason));
            }
            option('invoice','Facturar a nom de l’entitat',true);
            option('rotate','Generar un enllaç nou i invalidar l’anterior',true);
            fields([['reason','Motiu del canvi · Ús intern',12]]);
            function populate(p) {
                revision=p.revision||''; entity=p.entity||''; responsible=p.responsible||'';
                Object.keys(inputs).forEach(k=>inputs[k].val(p[k]||(k==='country'?'ES':'')));
                people.empty();
                if (responsible) people.append(new Option(p.name+' '+p.surname+' · '+p.email,'current'));
                people.append(new Option('Nou responsable','new'));
                flags.sync.prop('checked',false);
            }
            results.on('change',()=>{
                const group=items.filter(x=>x.entity===results.val());
                populate(group[0]||{});
                people.empty();
                group.forEach(x=>people.append(new Option(x.name+' '+x.surname+' · '+x.email,String(items.indexOf(x)))));
                people.append(new Option('Nou responsable','new'));
                changed();
            });
            let initial=context.profile||{};
            people.on('change',()=>{
                const p=people.val()==='current'?initial:items[people.val()]||{};
                responsible=p.responsible||'';
                ['name','surname','email'].forEach(k=>inputs[k].val(p[k]||''));
                flags.sync.prop('checked',false); changed();
            });
            function values(send) {
                const data={entity,responsible,send};
                Object.keys(inputs).forEach(k=>data[k]=inputs[k].val().trim());
                Object.keys(flags).forEach(k=>data[k]=flags[k].prop('checked'));
                return data;
            }
            function update() {
                const p=values(false);
                impact.empty();
                line(impact,'Matrícula',context.course);
                line(impact,'Ja cobrat',eur(context.paid));
                line(impact,'Pendent',eur(context.pending));
                line(impact,'Pagador actual',context.payer);
                line(impact,'Nou accés OTP',p.email||'Per completar');
                line(impact,'Responsable del pendent',p.release?'Retirar l’assumpció':p.debt?p.company||'Per completar':'Sense canvi');
                line(impact,'Facturació',p.invoice?p.company||'Per completar':'Sense canvi');
                impact.append($('<p class="small mb-0"></p>').text(p.sync?'Canvi també al directori compartit.':'Només aquesta matrícula.'));
            }
            function changed(){dirty=true;status.empty();update();}
            form.on('input change','input:not([type=search])',changed);
            populate(initial);
            if (context.profile) ['invoice','debt'].forEach(k=>flags[k].prop('checked',!!initial[k]));
            if (events.debt) flags.debt.prop('checked',false);
            if (events.link) {
                flags.rotate.prop('checked',true).prop('disabled',true);
                left.append('<p class="small">El canvi de pagador invalidarà l’accés anterior i generarà una nova versió.</p>');
            }
            update();
            function show(n) {
                body.scrollTop(0);
                form.toggleClass('v3-off',n!==0);preview.empty().toggle(n!==0);
                nav.children().each(function(i){$(this).attr('aria-pressed',String(i===n));});
                foot.empty();
                if (n===0) foot.append(button('Guardar',()=>draft(3,false)),button('Guardar i enviar',()=>draft(3,true),true));
                else foot.append(button('Tornar al formulari',()=>show(0)));
            }
            function draft(n,send) {
                const data=values(send);
                if (data.sync && data.entity && !revision) return status.text('Torna a cercar l’entitat abans de modificar el directori.');
                if (n===3&&!data.reason) return status.text('Indica el motiu del canvi.');
                request({op:'preview',data,revision,version:context.version},res=>{
                    if (res.version!==context.version || res.pending!==context.pending || res.paid!==context.paid) {
                        return status.text('La matrícula ha canviat. Torna a obrir la fitxa.');
                    }
                    show(n);
                    const p=res.draft;
                    if (n===1 || (n===3&&send)) {
                        if (res.qa) line(preview,'Enviament de prova','Només a la bústia de proves de DEV.');
                        line(preview,res.qa?'Destinatari previst':'Per a',p.email); line(preview,'Assumpte',res.mail.subject);
                        preview.append($('<p style="white-space:pre-wrap"></p>').text(res.mail.text));
                    }
                    if(n===2) {
                        line(preview,'Vista PAY després de verificar el codi OTP',res.course);
                        line(preview,'Import pendent',eur(res.pending));
                        line(preview,'Contacte',p.name+' '+p.surname+' · '+p.email);
                        if(p.invoice) {
                            line(preview,'Raó social',p.company);line(preview,'NIF',p.nif);
                            line(preview,'Adreça',[p.address,p.zip,p.city,p.province,p.country].join(' · '));
                        } else preview.append('<p>Les dades fiscals de l’alumne no es mostren.</p>');
                    }
                    if(n===3) {
                        preview.append(impact.clone());
                        line(preview,'Motiu intern',res.reason);
                        line(preview,'Enllaç',p.rotate?'Invalidar l’anterior i generar-ne un de nou':(send?'Enviar una invitació sense invalidar els enllaços anteriors':'Mantenir l’enllaç'));
                        if(!res.ticket) {
                            const names={release:'retirada de l’assumpció',renew:'cal renovar l’enllaç protegit',send_rotated:'enviament de l’enllaç renovat',create:'alta d’entitat',sync:'directori compartit',send:'enviament de correu',debt:'assumpció del pendent',rotate:'renovació de l’enllaç'};
                            const missing=(res.missing||[]).map(k=>names[k]).filter(Boolean);
                            status.text(missing.length?'Simulació. Connexions pendents de '+missing.join(', ')+'.':'Simulació. Confirmació no habilitada en aquest entorn.');
                        }
                        else foot.append(button(send?'Confirmar i enviar':'Confirmar el canvi',()=>{
                            request({op:'confirm',ticket:res.ticket},reply=>{
                                if(reply.saved===true) { dirty=false; view.remove(); api.refresh(reply.queued); }
                            });
                        },true).addClass('payer-confirm'));
                    }
                    if(res.blocked) status.text('Factura prèvia. Cal revisar la cobertura fiscal abans de confirmar.');
                });
            }
            nav.append(button('Pagador i facturació',()=>show(0)),button('Correu al responsable',()=>draft(1,false)),
                button('Vista PAY',()=>draft(2,false)));
            view.on('payer:closing',e=>{if(busy || (dirty&&!root.confirm('Descartar la proposta de pagador?'))) e.preventDefault();});
            show(0);
        }
    }
    root.PrismaPayerV2={mount};
}(window));

