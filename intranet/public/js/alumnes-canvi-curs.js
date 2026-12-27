/* #2007. Read-only DEV review. No enrollment, payment or SMTP command. */
(function (root) {
    'use strict';
    const kinds = ['No compta','Primer canvi','Darrer canvi','Canvi extraordinari','Despeses de gestió'];
    const rules = {STANDARD:'Tarifa ordinària', FORMER_STUDENT:'Tarifa d’alumne', YOUTH_CARD:'Carnet Jove',
        VALIDATED_DISCOUNT:'Descompte validat', HISTORICAL_PROMOTION_MATCH:'Promoció d’origen'};
    const months = 'Gener Febrer Març Abril Maig Juny Juliol Agost Setembre Octubre Novembre Desembre'.split(' ');
    const money = n => Number.isSafeInteger(n) ? (n/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}) : 'Per revisar';
    const cents = value => {
        const match = /^(-?)([0-9]{1,8})(?:[.,]([0-9]{1,2})0*)?$/.exec(String(value).trim());
        return match ? (match[1] ? -1 : 1)*(Number(match[2])*100+Number((match[3]||'').padEnd(2,'0'))) : null;
    };
    const date = v => v ? String(v).slice(0,10).split('-').reverse().join('/') : '—';
    const dates = r => date(r.start)+' – '+date(r.end);
    const edition = r => [r.course, months[Number(r.month)-1]||r.month,r.year].join(' · ');
    const E = (tag, cls, text) => {
        const el=document.createElement(tag);
        if (cls) el.className=cls;
        if (text!==undefined) el.textContent=text;
        return el;
    };
    function block(parent,cls,title) {
        const el=E('section',cls);
        if (title) el.append(E('h3','',title));
        parent.append(el);
        return el;
    }
    function fold(parent,label,open=false) {
        const el=E('details'); el.open=open;
        el.append(E('summary','',label)); parent.append(el); return el;
    }
    function field(parent,label,tag='input',type='text') {
        const control=E(tag,tag==='select'?'form-select':'form-control');
        if (tag==='input') control.type=type;
        if (type==='checkbox') control.className='form-check-input me-2';
        const wrapper=E('label','',label);
        if (type==='checkbox') wrapper.prepend(control); else wrapper.append(control);
        parent.append(wrapper);
        return control;
    }
    function button(parent,title,action,primary=false) {
        const b=E('button',primary?'btn btn-primary':'btn btn-outline-primary btn-sm',title);
        b.type='button'; b.onclick=action; parent.append(b); return b;
    }
    function values(control,items,placeholder) {
        control.options.length=0; control.add(new Option(placeholder,''));
        items.forEach(pair=>control.add(new Option(pair[1],pair[0])));
        control.disabled=!items.length;
    }
    function grid(parent,items) {
        const box=block(parent,'cc-grid');
        items.forEach(([label,value,cls])=>{
            const item=E('div',cls);
            item.append(E('small','',label),E('b','',value==null||value===''?'—':String(value)));
            box.append(item);
        });
    }
    function row(parent,label,value,cls='') {
        const r=E('div','cc-line '+cls);
        r.append(E('span','',label),E('b','',value)); parent.append(r);
    }
    function originTariff(w) {
        // WEB stores the code and validation, not a fully described historical
        // tariff. Do not infer the original discount from today’s catalogue.
        if(w.discount_type==null||w.discount_type==='') return 'No verificada';
        if(w.discount_type==='0') return 'Sense descompte registrat';
        const status=w.discount_status==='1'?'validat':w.discount_status==='0'?'pendent de validar':'estat no verificat';
        return 'Descompte '+w.discount_type+' · '+status;
    }
    function origin(parent,s) {
        const c=s.original_context, w=s.legacy_projection, price=cents(w.a_pagar), paid=cents(w.pagament);
        const box=block(parent,'cc-from');
        const header=block(box,'cc-card-heading');
        header.append(E('h3','','Inscripció d’origen'),E('span','cc-state',({'0':'Pendent d’alta','1':'Alta',M:'Alta',C:'Canvi',X:'Baixa'})[s.state]||s.state));
        grid(box,[['Curs',c.title||s.course,'wide'],['Codi',s.course],['Mes i any',(months[Number(s.month)-1]||s.month)+' '+s.year],['Durada',c.hours?c.hours+' h':'—'],
            ['Inici i final',dates(c),'wide'],['Data d’inscripció',date(c.enrolled_at)],['Dies de curs',c.days_elapsed,'days'],
            ['Tutor/a',c.tutor||(c.tutor_status==='UNAVAILABLE'||s.context_unavailable?'No disponible':'Pendent d’assignar')]]);
        const access=s.academic_review||{};
        let moodle=access.course_access==='CHECK_MOODLE'?'Cal verificar l’accés al curs':access.course_access==='NO_COURSE_WITHDRAWAL'?'Sense baixa de curs prevista':'No verificat';
        if(access.open_classroom===true) moodle+=' · Aula oberta registrada';
        const academic=block(box,'cc-subsection');
        grid(academic,[['Moodle',moodle,'wide'],['Grup',s.group],['Certificat',c.certificate_present===true?'Registrat':c.certificate_present===false?'Sense certificat':'No verificat'],
            ['Pagament',w.split===null?'Per revisar':w.split?'Fraccionat · '+(w.fraction||'—'):'Únic']]);
        const payment=block(box,'cc-subsection cc-cash');
        grid(payment,[['Tarifa aplicada',originTariff(w),'wide'],['A pagar',money(price),'price'],['Pagat',money(paid),'paid'],['Pendent',money(price===null||paid===null?null:Math.max(0,price-paid)),'due']]);
        if(price!==null&&paid!==null&&paid>price) row(payment,'Excés segons WEB',money(paid-price));
        const notes=block(box,'cc-subsection');
        grid(notes,[['Observacions',c.observations,'wide'],['Motiu de baixa',c.cancellation_reason||'No consta','wide']]);
        if(c.legacy_debtor_alert) box.append(E('p','alert alert-danger','Deute pendent. Cal regularitzar-lo abans del canvi.'));
        if(c.certificate_present) box.append(E('p','alert alert-warning','Revisa el certificat registrat.'));
        if(s.shared_idpag||s.gift_relation||s.kind!=='I') box.append(E('p','alert alert-warning','Compra vinculada. Cal revisar el conjunt.'));
    }
    // Presentation only; these figures describe the requested treatment,
    // not a movement, a reservation already created or a fiscal authorization.
    function reviewAmounts(a) {
        const excess=Math.max(0,-a.due);
        const held=a.treatment==='decisio-pendent'?excess:a.refund;
        return {destinationPaid:a.paid-held, pending:Math.max(0,a.due),
            originPending:held, destinationExcess:excess-held};
    }
    function failureReference(xhr) {
        if(xhr?.status!==503) return '';
        const message=xhr.responseJSON?.message;
        const ref=typeof message==='string'?/Referència: ([0-9a-f]{16})$/i.exec(message):null;
        return ref?' Referència: '+ref[1]:'';
    }
    function history(parent,c) {
        const entries=c.history||[];
        const card=fold(parent,'Històric de canvis i baixes'+(c.history_status==='UNAVAILABLE'?' · No disponible':' · '+entries.length),entries.length>0);
        if(c.history_status!=='LEGACY_MATCH_ONLY') card.append(E('p','','Històric incomplet o sense vinculació verificada.'));
        entries.forEach(e=>grid(card,[['Any i mes',e.year+' · '+e.month],['Inscripció',date(e.enrolled_at)],
            ['Dies',e.days],['Pagat',money(cents(e.paid_projection))],['Data pagament',date(e.payment_date)],
            ['Observacions',e.observations],['Motiu',e.reason,'wide']]));
    }
    // Forecast only when one invoice covers this enrollment alone and its payments reconcile.
    function fiscal(ev,old,total,paid,preflight) {
        const review={text:'Cal contrastar les factures i els cobraments amb el SIF.'};
        if(preflight==='PAY_OPEN' && !paid && total===old && (!ev||ev.status==='REVIEW')) return {text:'Sense factura prèvia segons PAY. Es facturarà quan es cobri.'};
        if(!ev||ev.status!=='DOCUMENTS_ONLY'||ev.incomplete||!ev.rows.length) return review;
        if(ev.rows.length>1) {
            let billed=0;
            const numbers=new Set();
            for(const doc of ev.rows) {
                const value=cents(doc.total);
                if(!doc.direct||!doc.exclusive||!doc.number||numbers.has(doc.number)||doc.before_payment!==false||
                    ![false,0].includes(doc.historical)||!/^F[12]$/.test(doc.type)||doc.corrects.length||!(value>0)||
                    doc.lines.reduce((n,l)=>n+(cents(l.amount)??NaN),0)!==value||
                    doc.allocations.some(v=>v.type!=='CHARGE'||!(cents(v.amount)>0))||
                    doc.allocations.reduce((n,v)=>n+cents(v.amount),0)!==value) return review;
                numbers.add(doc.number);
                billed+=value;
            }
            if(billed!==paid||paid>old) return review;
            const summary=numbers.size+' factures cobrades per un total de '+money(billed)+'. ';
            return {text:summary+(total===old?'Es mantenen les factures. No se n’emetrà cap de nova.':
                'Cal revisar les línies de cada fracció amb el SIF abans de rectificar.')};
        }
        const f=ev.rows[0], amount=cents(f.total);
        if(!f.exclusive||!f.number||!/^F[12]$/.test(f.type)||f.corrects.length||!(amount>0)||
            f.lines.reduce((n,l)=>n+(cents(l.amount)??NaN),0)!==amount||
            f.allocations.some(v=>v.type!=='CHARGE'||!(cents(v.amount)>0))||
            f.allocations.reduce((n,v)=>n+cents(v.amount),0)!==paid) return review;
        if(f.historical===true||f.historical===1) return {text:'Factura històrica · Comprova si canvia el concepte o la convocatòria facturada.'};
        if(f.historical!==false&&f.historical!==0) return review;
        if(typeof f.before_payment!=='boolean') return review;
        if(f.before_payment?amount!==old:amount!==paid) return review;
        if(total===old) return {text:'Es mantindrà la factura '+f.number+'.'};
        const target=f.before_payment?total:Math.min(paid,total);
        return {text:'En confirmar el canvi, es rectificaran '+money(amount)+' de la factura '+f.number+
            (target?' i s’emetrà una factura de '+money(target):'')+'.',amount,target};
    }
    function documents(parent,s,t,p,d,a,preflight) {
        const ev=s.economic_evidence;
        const box=block(parent,'cc-paper','Facturació i cobraments');
        const plan=(a.price+a.fee===p.origin_price_cents && a.fee>0)
            ? {text:'Revisa els conceptes de la factura. El total coincideix però inclou despeses.'}
            : fiscal(ev,p.origin_price_cents,a.price+a.fee,a.paid,preflight);
        row(box,'Cobrament',a.paid?money(a.paid)+' ja pagats · WEB':'Sense pagament registrat a WEB');
        row(box,'Factura',plan.text);
        if(!ev||!ev.rows||!ev.rows.length) return;
        const list=fold(box,'Consultar les factures');
        function sheet(cls,title,lines,total) {
            const card=block(list,'cc-doc '+cls,title);
            lines.forEach(l=>row(card,l.label,money(l.amount)));
            row(card,'Total factura',money(total),'sum');
            return card;
        }
        ev.rows.forEach(doc=>{
            const card=sheet('cc-from',(doc.direct?'Origen':'Relacionada')+' · '+(doc.number||'Sense número')+
                (doc.before_payment?' · Prèvia al cobrament':''),doc.lines.map(l=>({label:l.label,amount:cents(l.amount)})),cents(doc.total));
            if(!doc.exclusive) card.append(E('small','','Document complet. Les línies visibles es limiten a aquesta matrícula.'));
            doc.allocations.forEach(m=>row(card,({CHARGE:'Cobrament',REFUND:'Devolució',COMPENSATION:'Compensació'})[m.type],money(cents(m.amount))));
            if(root.PrismaCourseChange.pdf) doc.pdf.forEach(id=>button(card,'Descarregar PDF',()=>root.PrismaCourseChange.pdf(id)));
        });
        if(!plan.amount) return;
        const f=ev.rows[0];
        sheet('cc-rect','Rectificativa · '+f.number,f.lines.map(l=>({label:l.label,amount:-cents(l.amount)})),-plan.amount);
        if(!plan.target) return;
        const split=plan.target<a.price+a.fee;
        const lines=[{label:t.title+(split?' · Part facturada':''),amount:plan.target}];
        if(!split) {
            const base=Math.max(p.standard_cents??p.target_price_cents,a.price);
            const discount=Math.min(base-a.price,Math.max(0,base-p.target_price_cents));
            lines[0].amount=base;
            if(discount) lines.push({label:rules[p.rule]+(a.adjustment<0?' · '+d.why:''),amount:-discount});
            if(a.adjustment>0) lines.push({label:'Descompte · '+d.why,amount:-a.adjustment});
            if(a.fee) lines.push({label:'Despeses de gestió',amount:a.fee});
        }
        sheet('cc-to','Nova factura de destí',lines,plan.target);
        if(split) list.append(E('p','','Els '+money(a.due)+' pendents es facturaran quan es cobrin.'));
    }
    function mount(body,data,current,read,legacy) {
        const catalog=data.catalog.filter(x=>!(String(x.year)===String(data.source.year)
            && x.month===data.source.month && x.course===data.source.course));
        let s=data.source, t=null, p=null, preflight=null, version=0, preparing=false;
        const editor=block(body,'cc9'), review=block(body,'cc9');
        review.hidden=true;
        const from=block(editor,'');
        editor.append(E('div','cc-arrow','⇅'));
        const destination=block(editor,'cc-to');
        const destinationHeader=block(destination,'cc-card-heading');
        const relation=E('span','cc-state','');
        destinationHeader.append(E('h3','','Nova inscripció'),relation);
        const selectors=block(destination,'cc-select');
        const year=field(selectors,'Any','select'), month=field(selectors,'Mes','select'), course=field(selectors,'Curs de destí','select');
        const targetInfo=block(destination,''), historyBox=block(editor,'');
        const evidence=fold(editor,'Detall de la matrícula i evidències WEB / SIF');
        let snapshot=null;
        function refreshSource(source) {
            s=source;
            from.textContent=''; historyBox.textContent='';
            origin(from,s);
            if (s.pending_refund_case) {
                const c=s.pending_refund_case;
                const linked=block(from,'cc-paper','Canvi pendent · Gestió de devolucions');
                grid(linked,[['Expedient',c.reference],['Import reservat (no disponible)',money(c.reserved_cents)],
                    ['Opció acordada',c.discount_percent===25?'Oferta exclusiva (25%)':'Canvi normal']]);
                if(c.decision) linked.append(E('p','',c.decision));
                if(c.discount_percent===25) linked.append(E('p','alert alert-info','Oferta acordada: la comparació orientativa no aplica encara aquest descompte.'));
                const back=E('a','btn btn-outline-primary btn-sm','Tornar a l’expedient');
                back.href='/gestio/devolucions/#cas/'+c.case_id;
                linked.append(back);
            }
            if(s.payment_attribution==='UNAVAILABLE') from.append(E('p','alert alert-warning','No s’han pogut contrastar les formes de pagament. Imports orientatius.'));
            if(s.payment_attribution==='REVIEW') from.append(E('p','alert alert-warning','Cal revisar a quina inscripció correspon el cobrament.'));
            if(['DIRECT_CHARGE','ATTRIBUTED_PAYMENT'].includes(s.charge_check)) from.append(E('p','alert alert-warning','El SIF registra un cobrament i la inscripció indica 0,00 € pagats. Revisa els cobraments abans de continuar.'));
            if(s.charge_check==='UNAVAILABLE') from.append(E('p','alert alert-warning','No s’han pogut consultar els cobraments directes del SIF. Els imports són orientatius.'));
            const states={
                CANCELLATION:'Hi ha una baixa en tràmit. Consulta la gestió de baixes abans de fer el canvi.',
                CANCELLED:'La baixa ja consta com a completada. Consulta la gestió de baixes.',
                PAY_PENDING:'Canvi iniciat. Cal conciliar el bloqueig de l’enllaç PAY abans de reprendre’l.',
                PAID_PREPARED:'Canvi pagat preparat. El destí encara no s’ha donat d’alta. Cal completar el bloqueig de cobrament.',
                PAID_PAY_BLOCKED:'Enllaç original bloquejat. El destí encara no s’ha donat d’alta i els diners no s’han traspassat. Cal reprendre el mateix canvi.',
                PAID_DESTINATION_STAGED:'Destí preparat i protegit. Cal completar i conciliar el canvi econòmic abans de finalitzar-lo.',
                PAID_MOODLE_PENDING:'Tancament acadèmic WEB registrat. Pendent confirmar Moodle. No repeteixis el canvi.',
                PAID_MOODLE_ACKNOWLEDGED:'Baixa de les aules originals confirmada. Pendent tancament UC071 i comunicacions.' ,
                MOODLE_PENDING:'El trasllat ja consta a la intranet. Falta confirmar la baixa a Moodle. No repeteixis el canvi.',
                COMPLETE:'Canvi completat. Consulta la nova inscripció.',
                REVIEW:'El registre del canvi és inconsistent. Cal revisar-lo abans de continuar.',
                UNAVAILABLE:'No es pot consultar l’estat dels canvis en curs. Només es permet la previsualització.'
            };
            const withdrawn=s.state==='X';
            const quote=withdrawn && s.withdrawn_quote?.status==='RESERVED_REVIEW';
            const contextUnavailable=s.gift_relation===null || s.context_unavailable===true || s.catalog_unavailable===true;
            if(contextUnavailable) from.append(E('p','alert alert-warning','No s’han pogut verificar totes les dades d’origen o el catàleg. Consulta disponible; no es pot preparar el canvi.'));
            const locked=contextUnavailable || (!!s.change_progress && s.change_progress!=='UNAVAILABLE') || (withdrawn&&!quote);
            if(withdrawn) from.append(E('p','alert alert-warning',quote?
                'Inscripció donada de baixa. Comparació de tarifes sense reactivar-la ni repetir la baixa. Cal verificar l’origen i autoritzar el traspàs a Gestió de devolucions.':
                'Inscripció donada de baixa sense expedient individual verificable per preparar el canvi.'));
            if(s.change_progress) from.append(E('p','alert alert-warning',states[s.change_progress]||states.REVIEW));
            destination.hidden=locked;
            editor.querySelector('.cc-arrow').hidden=locked;
            editor.querySelectorAll('.cc-decision,.cc-submit').forEach(el=>{el.hidden=locked;});
            history(historyBox,s.original_context);
            if(s.terms_history===null) historyBox.append(E('small','','Historial de gestions de pagament no disponible.'));
            if(s.terms_history?.length) {
                const terms=fold(historyBox,'Últimes gestions de pagament · '+s.terms_history.length);
                s.terms_history.forEach(item=>terms.append(E('p','',item)));
            }
            if (s.refunds && s.refunds.length) {
                const cases=fold(from,'Gestió de devolucions · '+s.refunds.length,s.refund_review);
                s.refunds.forEach(r=>{
                    row(cases,r.reference,r.label);
                    if(r.reserved===null) cases.append(E('small','','Expedient compartit · Imports sense atribuir'));
                    else grid(cases,[['Reservat',money(r.reserved)],['Autoritzat',money(r.authorized)],['Retornat',money(r.confirmed)]]);
                });
            }
            legacy(evidenceBody,s);
        }
        const evidenceBody=block(evidence,'');
        refreshSource(s);
        editor.append(E('small','','Mode transitori · Revisió sense desar ni enviar. Imports de la matrícula segons WEB.'));
        const decision=block(editor,'cc-paper cc-decision','Dades del canvi');
        const fields=block(decision,'cc-two');
        const kind=field(fields,'Tipus de canvi *','select'),reason=field(fields,'Motiu del canvi *');
        values(kind,kinds.map((k,i)=>[i,k]),'Tria el tipus');
        kind.required=reason.required=true; reason.value='Canvi de curs'; reason.maxLength=500;
        const notes=field(decision,'Observacions per a la nova inscripció','textarea');
        const hint=E('small','','Consulta l’històric abans de triar el tipus de canvi.');
        fields.children[0].append(hint);
        notes.placeholder='Nota interna per a Secretaria';
        notes.rows=2; notes.maxLength=1500;
        const skip=field(decision,'No enviar correu a l’alumne/a','input','checkbox');
        const amount=block(editor,'cc-paper','Import de la nova inscripció');
        const tariff=E('b'); amount.append(tariff);
        const adjust=fold(amount,'Ajustar imports'), inputs=block(adjust,'cc-two');
        const price=field(inputs,'A pagar (€)'),fee=field(inputs,'Despeses (€)'),why=field(adjust,'Motiu de l’ajust d’A pagar');
        why.maxLength=180;
        button(adjust,'Recuperar càlcul',()=>{resetPrices();calculate();});
        const figures=block(amount,''), excess=block(amount,'cc-extra');
        const choice=field(excess,'Tractament de l’excés','select');
        values(choice,[['KEEP','Conservar a la nova inscripció'],['REFUND_ALL','Sol·licitar devolució total'],
            ['REFUND_PART','Sol·licitar devolució parcial'],['DECIDE_LATER','Decidir més endavant']],'Tria el tractament');
        const partial=field(excess,'Import a retornar (€)');
        [price,fee,partial].forEach(el=>{el.inputMode='decimal';el.maxLength=11;});
        const extraText=E('p'); excess.append(extraText);
        const bills=block(amount,''),effects=block(editor,'cc-paper');
        const msg=E('p','cc-status'); msg.setAttribute('role','status'); editor.append(msg);
        const actions=block(editor,'cc-actions');
        const cancel=button(actions,'Cancel·lar',null);
        cancel.setAttribute('data-bs-dismiss','modal');
        const go=button(actions,'Continuar per previsualitzar',preview,true);
        const retry=button(destination,'Torna a consultar',load);
        function resetPrices() {
            price.value=why.value=fee.value=partial.value='';
            choice.value='KEEP'; adjust.open=false;
        }
        function invalidate() {
            version++; preparing=false; t=p=preflight=snapshot=null;
            targetInfo.textContent=''; relation.textContent=''; retry.hidden=true; msg.textContent='';
            resetPrices(); calculate();
        }
        const years=()=>catalog.filter(x=>String(x.year)===year.value);
        values(year,Array.from(new Set(catalog.map(x=>String(x.year)))).map(v=>[v,v]),'Tria un any');
        year.onchange=()=>{
            invalidate();
            values(month,Array.from(new Set(years().map(x=>x.month))).sort((a,b)=>Number(a)-Number(b)).map(v=>[v,months[Number(v)-1]||v]),'Tria un mes');
            values(course,[],'Tria un curs');
        };
        month.onchange=()=>{
            invalidate();
            values(course,years().filter(x=>x.month===month.value).map(x=>[x.course,x.course+' · '+x.title]),'Tria un curs');
        };
        course.onchange=load;
        go.classList.add("cc-submit");
        year.onchange();
        if(!catalog.length&&!destination.hidden) targetInfo.textContent='No hi ha altres edicions disponibles al catàleg WEB.';
        function request(draft,done) {
            const ticket=++version, target={year:year.value,month:month.value,course:course.value};
            const live=()=>ticket===version&&current()&&body.contains(editor);
            function fail(xhr) {
                if(!live())return;
                preparing=false;
                calculate();
                retry.hidden=false;
                msg.textContent='No s’ha pogut verificar el canvi. Revisa els camps o torna a consultar el destí.'+failureReference(xhr);
                if(xhr?.status===409) {
                    invalidate();
                    retry.hidden=false;
                    msg.textContent=draft?'Les dades han canviat. Torna a consultar el destí abans de revisar el canvi.':
                        'No es pot validar aquesta edició. Tria una altra convocatòria o torna a consultar-la.';
                }
                if(!draft)targetInfo.textContent='Destí pendent de verificació.';
            }
            read(target,draft).done(r=>{
                if(!live())return;
                if(!r||!r.commercial_preview||typeof r.review_version!=='string'||!r.review_version||r.status!=='NOT_AUTHORIZED'||!r.source||r.source.id!==s.id||!r.target||
                    String(r.target.year)!==target.year||r.target.month!==target.month||r.target.course!==target.course||
                    (draft&&(!r.review||r.review_version!==draft.version||!Array.isArray(r.review.mail)||!Array.isArray(r.review.notice))))return fail();
                preparing=false; retry.hidden=true; done(r);
            }).fail(fail);
        }
        function load() {
            invalidate();
            if(!course.value)return;
            targetInfo.textContent='Consultant la convocatòria…';
            request(null,r=>{
                snapshot=r.review_version; refreshSource(r.source); t=r.target; p=r.commercial_preview; preflight=r.equal_price_review;
                targetInfo.textContent='';
                relation.textContent=r.edition_relation==='SAME_COURSE_CODE_OTHER_EDITION'?'Canvi de convocatòria':'Canvi de curs';
                grid(targetInfo,[['Curs',t.title,'wide'],['Inici i final',dates(t),'wide'],['Codi',t.course],['Durada',t.hours?t.hours+' h':'—'],['Tutor/a',t.tutor||(t.tutor_status==='UNAVAILABLE'?'No disponible':'Pendent d’assignar')]]);
                calculate();
            });
        }
        function calculate() {
            amount.hidden=effects.hidden=!t;
            go.disabled=true;
            bills.textContent=''; effects.textContent=''; figures.textContent='';
            msg.textContent=''; excess.hidden=adjust.hidden=true;
            if(destination.hidden) {amount.hidden=effects.hidden=decision.hidden=go.hidden=true;return;}
            if(!t) {
                msg.textContent=!catalog.length?'':!year.value?'Tria l’any de destí.':!month.value?'Tria el mes de destí.':!course.value?'Tria el curs de destí.':'';
                return;
            }
            if(s.state==='X') {
                decision.hidden=go.hidden=effects.hidden=true;
                const q=s.withdrawn_quote;
                if(q?.status!=='RESERVED_REVIEW'||p?.status!=='WITHDRAWN_QUOTE_ONLY') {
                    tariff.textContent='Tarifa o expedient pendent de verificació.';
                    return;
                }
                tariff.textContent=(rules[p.rule]||'Tarifa de destí')+' · '+money(p.target_price_cents);
                const delta=p.price_difference_cents;
                grid(figures,[['Preu origen',money(p.origin_price_cents)],['Preu destí',money(p.target_price_cents)],
                    ['Comparació',delta===0?'Mateix preu':delta>0?'Més car':'Més barat'],['Variació',money(delta)],
                    ['Expedient',q.reference],['Import reservat (no disponible)',money(q.reserved_cents)],
                    ['Import traspassable','Pendent de verificació'],['Estat fiscal','Pendent de revisió']]);
                msg.textContent='Comparació orientativa. No s’ha compromès ni traspassat cap import; no es calcula cap deute ni excés fins que es conciliïn els fons.';
                return;
            }
            if(['DIRECT_CHARGE','ATTRIBUTED_PAYMENT'].includes(s.charge_check)||s.payment_attribution==='REVIEW') {
                tariff.textContent='Pendent de conciliació del cobrament.';
                return;
            }
            if(s.pending_refund_case) {
                tariff.textContent='Cal verificar i autoritzar el traspàs de la reserva a Gestió de devolucions.';
                return;
            }
            if(s.refund_review) {
                tariff.textContent='Revisa l’expedient de devolució abans de traspassar imports. El pagat WEB pot incloure diners reservats o retornats.';
                return;
            }
            if(!p||p.status!=='ESTIMATE_ONLY') {tariff.textContent='Tarifa pendent de revisió. No es pressuposa cap import.';return;}
            const auto=p.target_price_cents, paid=auto-p.projected_difference_without_fee_cents;
            const defaultFee=kind.value==='4'?p.origin_management_fee_cents:0;
            tariff.textContent=(rules[p.rule]||'Tarifa de destí')+' · '+money(auto);
            if(!kind.value||!Number.isSafeInteger(defaultFee)) {
                msg.textContent=kind.value?'Despeses pendents de verificació.':'Tria el tipus de canvi.'; return;
            }
            adjust.hidden=false;
            price.placeholder=money(auto); fee.placeholder=money(defaultFee);
            const value=price.value.trim()?cents(price.value):auto, cost=fee.value.trim()?cents(fee.value):defaultFee;
            const changed=value!==auto;
            why.required=changed; why.parentElement.hidden=!changed;
            if(value===null||cost===null||value<0||cost<0||(changed&&(p.standard_cents==null||value>p.standard_cents))) {
                msg.textContent='Revisa els imports i la tarifa ordinària.';return;
            }
            const total=value+cost, due=total-paid, delta=total-p.origin_price_cents;
            grid(figures,[['A pagar',money(value),'price'],['Despeses',money(cost)],['Total',money(total)],
                ['Pagat',money(paid),'paid'],[due<0?'Excés':'Pendent',money(Math.abs(due)),'due'],
                ['Variació',money(delta)],['Tarifa ordinària',money(p.standard_cents)],['Fraccionat',s.legacy_projection.split===true?'Sí':s.legacy_projection.split===false?'No':'Per revisar']]);
            if(changed)row(figures,'Ajust · '+why.value.trim(),money(value-auto));
            if(due<0 && !Array.isArray(s.refunds)) figures.append(E('p','alert alert-warning','No s’han pogut contrastar les devolucions. Excés orientatiu, pendent de conciliació.'));
            const part=choice.value==='REFUND_PART';
            excess.hidden=due>=0; partial.parentElement.hidden=!part;
            const n=part&&due<0?cents(partial.value):0;
            const validPartial=!part||due>=0||(n>0&&n< -due);
            extraText.textContent=part&&validPartial&&due<0?'Es conservaran '+money(-due-n)+'.':'';
            const draft={version:snapshot,kind:Number(kind.value),reason:reason.value.trim(),notes:notes.value.trim(),skip:skip.checked,
                price:value,fee:cost,why:changed?why.value.trim():'',choice:choice.value,partial:n,
                expected:[auto,defaultFee,p.origin_price_cents],paid};
            documents(bills,s,t,p,draft,{price:value,fee:cost,paid,due,adjustment:auto-value},preflight);
            effects.append(E('h3','','Efectes del canvi'));
            const moodle=fold(effects,'Moodle'), tutor=fold(effects,'Tutoria',true),pay=fold(effects,'Accés a PAY');
            const access=s.academic_review||{};
            row(moodle,'Origen',({CHECK_MOODLE:'Comprovar baixa del curs',NO_COURSE_WITHDRAWAL:'Sense baixa prevista'})[access.course_access]||'Per revisar');
            if(access.open_classroom!==false) row(moodle,'Aula oberta',access.open_classroom===true?'Comprovar accés':'No verificat');
            row(moodle,'Destí','Alta pendent');
            row(tutor,'Origen',s.original_context.tutor||(t.tutor_status==='UNAVAILABLE'?'No disponible':'Pendent d’assignar'));
            row(tutor,'Destí',t.tutor||(t.tutor_status==='UNAVAILABLE'?'No disponible':'Pendent d’assignar'));
            row(pay,'Origen',preflight==='PAY_OPEN'?'Enllaç actiu · Bloqueig previst':'Accés pendent de verificació');
            row(pay,'Destí',due<=0?'Sense cobrament pendent':money(due)+(skip.checked?' · Sense correu':' · Targeta i transferència al correu'));
            if(changed && !why.value.trim() && !adjust.open) adjust.open=true;
            const error=s.original_context.legacy_debtor_alert?'Cal regularitzar el deute.':!draft.reason?'Indica el motiu del canvi.':
                changed&&!draft.why?'Justifica l’ajust d’A pagar.':!validPartial?'Revisa el retorn parcial.':
                due<0&&!choice.value?'Tria el tractament de l’excés.':'';
            msg.textContent=error;
            go.disabled=!!error||preparing;
            return error?null:draft;
        }
        function edit(event) {
            if(preparing){version++;preparing=false;}
            if(event.target===kind) {
                fee.value='';
                hint.textContent=kind.value==='4'?'Despeses segons les hores del curs d’origen.':
                    kind.value==='0'?'Aquest canvi no compta per al límit de canvis.':'Consulta l’històric abans de triar el tipus de canvi.';
            }
            if([price,fee,kind,choice].includes(event.target))partial.value='';
            calculate();
        }
        [reason,notes,price,fee,why,partial].forEach(e=>e.oninput=edit);
        [kind,choice,skip].forEach(e=>e.onchange=edit);
        function preview() {
            const d=calculate();
            if(!d||preparing)return;
            preparing=true; go.disabled=true; msg.textContent='Verificant les dades…';
            request(d,r=>{
                const a=r.review;
                refreshSource(r.source); p=r.commercial_preview; t=r.target; preflight=r.equal_price_review;
                if(!calculate())return;
                review.textContent='';
                const heading=E('h3','','Revisió del canvi');
                heading.tabIndex=-1;
                review.append(heading);
                const c=s.original_context;
                const table=block(review,'cc-compare');
                function compare(k,l,v) {table.append(E('b','',k),E('span','',l),E('span','',v));}
                compare('Canvi de curs','Origen','Destí');
                compare('Curs',c.title||s.course,t.title);
                compare('Convocatòria',edition(s)+' · '+dates(c),edition(t)+' · '+dates(t));
                compare('A pagar',money(p.origin_price_cents),money(a.price)+' · '+(a.adjustment?'Ajust manual · '+d.why:rules[p.rule]));
                if(a.fee) {compare('Despeses',money(0),money(a.fee));compare('Total',money(p.origin_price_cents),money(a.price+a.fee));}
                const provisional=reviewAmounts(a);
                compare('Pagat',money(a.paid),money(provisional.destinationPaid)+' · previsió');
                compare('Pendent de pagament',money(Math.max(0,p.origin_price_cents-a.paid)),money(provisional.pending));
                if(provisional.originPending) compare('Import pendent de tractament a l’origen',money(provisional.originPending),'No inclòs en el traspàs previst');
                if(provisional.destinationExcess) compare('Excés vinculat al destí (previsió)','—',money(provisional.destinationExcess));
                if(a.due<0 && !Array.isArray(s.refunds)) review.append(E('p','alert alert-warning','Devolucions sense verificar. Aquest esborrany no acredita cap reserva ni sol·licitud.'));
                row(review,kinds[d.kind],d.reason);
                if(d.notes)row(review,'Observacions',d.notes);
                if(a.due<0)row(review,choice.selectedOptions[0].textContent,a.refund?'Retorn · '+money(a.refund)+' · Resta · '+money(-a.due-a.refund):money(-a.due));
                documents(review,s,t,p,d,a,preflight);
                review.append(effects.cloneNode(true));
                const mails=block(review,'cc-paper','Previsualització dels correus');
                if(d.skip)mails.append(E('p','','Alumne · Enviament desactivat'));
                a.notice.forEach(n=>mails.append(E('p','alert alert-warning',n)));
                a.mail.forEach(m=>{
                    const panel=fold(mails,(m.role==='alumne'?'Alumne':'Tutoria d’origen')+' · '+m.subject);
                    const frame=E('iframe'); frame.setAttribute('sandbox',''); frame.title=m.subject;
                    frame.srcdoc='<meta charset=utf-8><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><style>body{font:15px/1.5 sans-serif;overflow-wrap:anywhere}.bank7 strong,.bank7 small{display:block}.bank7 div{padding:10px;background:#eef5fb}</style>'+m.html;
                    panel.append(frame);
                });
                review.append(E('p','alert alert-info','Revisió transitòria. No s’ha modificat cap inscripció, factura o cobrament ni s’ha enviat cap correu.'));
                button(review,'Tornar a editar',()=>{review.textContent='';review.hidden=true;editor.hidden=false;body.scrollTop=0;reason.focus();});
                button(review,'Confirma el canvi · Pendent de validació',null,true).disabled=true;
                editor.hidden=true;review.hidden=false;body.scrollTop=0;heading.focus();
            });
        }
    }
    root.PrismaCourseChange={mount};
}(window));
