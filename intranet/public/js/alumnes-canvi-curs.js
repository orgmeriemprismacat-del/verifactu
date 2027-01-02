/* #2007. DEV review and durable confirmation. Economic authority remains server-side. */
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
    // The operator edits this change's fee only. Previously applied fees
    // are carried in the obligation, not charged again or editable here.
    function feePlan(prior,increment) {
        const max=9999999999;
        if(![prior,increment].every(n=>Number.isSafeInteger(n)&&n>=0&&n<=max)||prior+increment>max)return null;
        return {fee_prior:prior,fee_increment:increment,fee:prior+increment};
    }
    // Commercial projection only: previously collected money is applied
    // to the course first. Do not treat excess as available money or infer
    // the fiscal allocation of any actual receipt.
    function courseFirst(price,fee,paid) {
        const max=9999999999;
        if(![price,fee,paid].every(n=>Number.isSafeInteger(n)&&n>=0&&n<=max)||price+fee>max)return null;
        const course_paid=Math.min(price,paid);
        const fee_paid=Math.min(fee,paid-course_paid);
        return {course_paid,fee_paid,course_pending:price-course_paid,fee_pending:fee-fee_paid,
            excess:paid-course_paid-fee_paid};
    }
    // Estimate only; the review must agree with the independently recomputed server response.
    function partition(paid,total,choice,partial) {
        if (![paid,total].every(Number.isSafeInteger)||paid<0||total<0) return null;
        const due=total-paid, excess=Math.max(0,-due);
        const partialChoice=choice==='REFUND_PART'||choice==='REFUND_PART_HOLD';
        const refund=excess>0?(choice==='REFUND_ALL'?excess:partialChoice?partial:0):0;
        const reserved=excess>0&&['DECIDE_LATER','REFUND_PART_HOLD','LINK_HOLD'].includes(choice)?excess:refund;
        if(!Number.isSafeInteger(reserved)||reserved<0||reserved>excess||
            (partialChoice&&excess>0&&!(Number.isSafeInteger(refund)&&refund>0&&refund<excess))) return null;
        return {paid,due,excess,refund,destination_paid:paid-reserved,
            reserved_at_origin:reserved,kept_at_destination:excess-reserved,pending:Math.max(0,due)};
    }
    const date = v => {
        const iso=String(v??'').slice(0,10);
        if(!/^[1-9][0-9]{3}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/.test(iso))return '—';
        const d=new Date(iso+'T00:00:00Z');
        return !Number.isNaN(d.getTime())&&d.toISOString().slice(0,10)===iso?iso.split('-').reverse().join('/'):'—';
    };
    const dates = r => date(r.start)+' – '+date(r.end);
    const edition = r => [r.course, months[Number(r.month)-1]||r.month,r.year].join(' · ');
    const E = (tag, cls, text) => {
        const el=document.createElement(tag);
        if (cls) el.className=cls;
        if (text!==undefined) el.textContent=text;
        return el;
    };
    // Decorative, fixed SVGs from the approved V9 HTML, never server HTML.
    const icons = {
        "BookOpen": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M12 7v14\"/><path d=\"M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z\"/></svg>",
        "Calendar": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M8 2v4\"/><path d=\"M16 2v4\"/><rect width=\"18\" height=\"18\" x=\"3\" y=\"4\" rx=\"2\"/><path d=\"M3 10h18\"/></svg>",
        "ClipboardList": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><rect width=\"8\" height=\"4\" x=\"8\" y=\"2\" rx=\"1\" ry=\"1\"/><path d=\"M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2\"/><path d=\"M12 11h4\"/><path d=\"M12 16h4\"/><path d=\"M8 11h.01\"/><path d=\"M8 16h.01\"/></svg>",
        "ReceiptText": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M13 16H8\"/><path d=\"M14 8H8\"/><path d=\"M16 12H8\"/><path d=\"M4 3a1 1 0 0 1 1-1 1.3 1.3 0 0 1 .7.2l.933.6a1.3 1.3 0 0 0 1.4 0l.934-.6a1.3 1.3 0 0 1 1.4 0l.933.6a1.3 1.3 0 0 0 1.4 0l.933-.6a1.3 1.3 0 0 1 1.4 0l.934.6a1.3 1.3 0 0 0 1.4 0l.933-.6A1.3 1.3 0 0 1 19 2a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1 1.3 1.3 0 0 1-.7-.2l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.934.6a1.3 1.3 0 0 1-1.4 0l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-1.4 0l-.934-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-.7.2 1 1 0 0 1-1-1z\"/></svg>",
        "CreditCard": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><rect width=\"20\" height=\"14\" x=\"2\" y=\"5\" rx=\"2\"/><line x1=\"2\" x2=\"22\" y1=\"10\" y2=\"10\"/></svg>",
        "History": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8\"/><path d=\"M3 3v5h5\"/><path d=\"M12 7v5l4 2\"/></svg>",
        "ArrowLeftRight": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M8 3 4 7l4 4\"/><path d=\"M4 7h16\"/><path d=\"m16 21 4-4-4-4\"/><path d=\"M20 17H4\"/></svg>",
        "Pencil": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z\"/><path d=\"m15 5 4 4\"/></svg>",
        "GraduationCap": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z\"/><path d=\"M22 10v6\"/><path d=\"M6 12.5V16a6 3 0 0 0 12 0v-3.5\"/></svg>",
        "Users": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2\"/><path d=\"M16 3.128a4 4 0 0 1 0 7.744\"/><path d=\"M22 21v-2a4 4 0 0 0-3-3.87\"/><circle cx=\"9\" cy=\"7\" r=\"4\"/></svg>",
        "Link": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71\"/><path d=\"M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71\"/></svg>",
        "Mail": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7\"/><rect x=\"2\" y=\"4\" width=\"20\" height=\"16\" rx=\"2\"/></svg>"
    };
    function icon(name) {
        const el=E('span','cc-icon cc-icon-'+name);
        el.innerHTML=icons[name];
        return el;
    }
    function iconLabel(el,name,label) {
        el.textContent='';
        el.append(icon(name),E('span','',label));
        return el;
    }
    function heading(name,label) {
        return iconLabel(E('h3','cc-icon-label'),name,label);
    }
    function block(parent,cls,title) {
        const el=E('section',cls);
        if (title) el.append(E('h3','',title));
        parent.append(el);
        return el;
    }
    function fold(parent,label,open=false,glyph=null) {
        const el=E('details'); el.open=open;
        const summary=E('summary','',label);
        if(glyph) iconLabel(summary,glyph,label);
        el.append(summary); parent.append(el); return el;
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
        control.value=''; control.disabled=!items.length;
    }
    function grid(parent,items,cls='') {
        const box=block(parent,'cc-grid '+cls);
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
        // The historic WEB codes have stable names in the original discount
        // controls. Display them without recalculating the historical price.
        const labels={'1':'Alumne PrisMa','2':'Carnet Jove','4':'USOC','5':'Discapacitat',
            '6':'Família nombrosa','7':'Família monoparental','8':'Víctima de violència de gènere'};
        return (labels[w.discount_type]||'Descompte '+w.discount_type)+' · '+status;
    }
    function sourceEventReady(s) {
        const c=s.original_context||{},access=s.academic_review||{};
        return c.event===true&&c.event_lockable===true&&/^[a-f0-9]{64}$/.test(c.event_scope||'')
            &&s.state==='0'&&access.open_classroom===false&&access.course_access==='NO_COURSE_WITHDRAWAL'
            &&c.generated===0&&c.certificate_present===false&&s.kind==='I'&&s.idpag_present===true
            &&s.shared_idpag===false&&s.gift_relation===false;
    }
    function origin(parent,s) {
        const c=s.original_context, w=s.legacy_projection, price=cents(w.a_pagar), paid=cents(w.pagament);
        const box=block(parent,'cc-from');
        const header=block(box,'cc-card-heading');
        header.append(heading('BookOpen','Inscripció d’origen'),E('span','cc-state',({'0':'Pendent d’alta','1':'Alta',M:'Alta',C:'Canvi',X:'Baixa'})[s.state]||s.state));
        grid(box,[['Curs',c.title||s.course,'wide cc-course-title'],['Codi',s.course],['Mes i any',(months[Number(s.month)-1]||s.month)+' '+s.year],['Durada',c.hours?c.hours+' h':'—'],
            ['Inici i final',dates(c),'wide'],['Data d’inscripció',date(c.enrolled_at)],['Dies de curs',c.days_elapsed,'days'],
            ['Tutor/a',c.tutor||(c.tutor_status==='UNAVAILABLE'||s.context_unavailable?'No disponible':'Pendent d’assignar')]]);
        const access=s.academic_review||{};
        // WEB registration/group and classroom flags are not a live Moodle membership check.
        const group=s.group?' · Grup '+s.group+' (WEB)':'';
        const moodle=access.open_classroom===true?'Aula oberta segons WEB'+group+' · Accés a Moodle pendent de comprovar':
            s.state==='0'&&access.open_classroom===false?'Pendent d’alta segons WEB'+group:
            ['X','C'].includes(s.state)?'Inscripció tancada a WEB'+group+' · Accés a Moodle pendent de comprovar':
            'Accés a Moodle pendent de comprovar'+group;
        const membership=access.moodle_status;
        const webRoom=(access.open_classroom===true?'Aula oberta segons WEB'+group:group.replace(/^ · /,''));
        const withWeb=(text)=>webRoom?webRoom+' · '+text:text;
        const actual=membership==='VERIFIED'
            ? (access.open_classroom===true?'Matrícules del curs i aula oberta verificades a Moodle':'Matrícula del curs verificada a Moodle')+group
            : membership==='REVIEW'&&['1','M'].includes(s.state)?withWeb('Matrícula Moodle pendent de conciliació')
            : membership==='UNAVAILABLE'&&['1','M'].includes(s.state)?withWeb('Consulta Moodle no disponible'):moodle;
        const academic=block(box,'cc-subsection');
        grid(academic,[['Moodle',actual,'wide'],
            ['Certificat',c.certificate_present===true?'Registrat':c.certificate_present===false?'Sense certificat':'No verificat'],
            ['Generats',[0,1,2].includes(c.generated)?c.generated:'No verificat'],
            ['Pagament',w.split===null?'Per revisar':w.split?'Fraccionat · '+(w.fraction||'—'):'Únic']]);
        const payment=block(box,'cc-subsection cc-cash');
        grid(payment,[['Tarifa aplicada',originTariff(w),'wide'],['A pagar',money(price),'price'],['Pagat',money(paid),'paid'],['Pendent',money(price===null||paid===null?null:Math.max(0,price-paid)),'due']]);
        if(price!==null&&paid!==null&&paid>price) row(payment,'Excés segons WEB',money(paid-price));
        const methodNames=['TPV','Transferència','Manual','Compensació'];
        if(s.payment_methods&&typeof s.payment_methods==='object') {
            const values=methodNames.map(name=>s.payment_methods[name]);
            if(values.every(value=>['MATCH','NO_MATCH','REVIEW','UNAVAILABLE'].includes(value))) {
                const matched=methodNames.filter((name,i)=>values[i]==='MATCH');
                const pending=methodNames.filter((name,i)=>['REVIEW','UNAVAILABLE'].includes(values[i]));
                row(payment,'Formes de pagament acreditades',matched.length?matched.join(', '):
                    pending.length?'Pendent de contrastar':'Sense coincidència acreditada');
                if(pending.length) row(payment,'Pendents de contrastar',pending.join(', '));
            }
        }
        const notes=block(box,'cc-subsection cc-observations');
        grid(notes,[['Observacions',c.observations,'wide'],['Motiu de baixa',c.cancellation_reason||'No consta','wide']]);
        if(c.legacy_debtor_alert) box.append(E('p','alert alert-danger','Deute pendent. Cal regularitzar-lo abans del canvi.'));
        if([1,2].includes(c.generated))box.append(E('p','alert alert-warning','Certificat generat. La intranet original no permet iniciar un canvi amb aquest estat.'));
        else if(c.certificate_present) box.append(E('p','alert alert-warning','Revisa el certificat registrat.'));
        if(c.event)box.append(E('p','alert alert-info',sourceEventReady(s)
            ?'Jornada d’origen · Pendent d’alta. El canvi requereix verificar els cobraments, la tarifa i l’edició.'
            :'Jornada d’origen · Consulta i previsualització. Cal verificar l’edició i els accessos acadèmics abans de confirmar.'));
        if(s.shared_idpag||s.gift_relation||s.kind!=='I') box.append(E('p','alert alert-warning','Compra vinculada. Cal revisar el conjunt.'));
    }
    // Presentation only; these figures describe the requested treatment,
    // not a movement, a reservation already created or a fiscal authorization.
    function reviewAmounts(a) {
        const excess=Math.max(0,-a.due);
        const held=['decisio-pendent','reserva-vinculada','parcial-pendent'].includes(a.treatment)?excess:a.refund;
        return {destinationPaid:a.paid-held, pending:Math.max(0,a.due),
            originPending:held, destinationExcess:excess-held};
    }
    function renderMails(mails,d,a,opened={}) {
        mails.append(heading('Mail','Previsualització dels correus'));
        if(d.skip)mails.append(E('p','','Alumne · Enviament desactivat'));
        a.notice.forEach(n=>mails.append(E('p','alert alert-warning',n)));
        a.mail.forEach(m=>{
            const key=m.role==='alumne'?'mailStudent':'mailTutor';
            const label=m.role==='alumne'?'Correu a l’alumne':'Correu a tutoria d’origen';
            const panel=fold(mails,label,opened[key]===true); panel.className='cc-fold-'+key;
            iconLabel(panel.children[0],'Mail',label);
            if(typeof m.recipient==='string'&&m.recipient)panel.children[0].append(E('small','cc-fold-hint',m.recipient));
            if(m.role==='tutor-origen')panel.append(E('p','cc-variation','Còpia de resguard prevista per a Secretaria.'));
            else if(a.pending>0)panel.append(E('p','cc-variation','Enllaç PAY no emès: esborrany sense enviament.'));
            panel.append(E('h4','cc-mail-subject',m.subject));
            const frame=E('iframe'); frame.setAttribute('sandbox',''); frame.title=m.subject;
            frame.srcdoc='<meta charset=utf-8><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><style>body{font:15px/1.5 sans-serif;overflow-wrap:anywhere}.bank7 strong,.bank7 small{display:block}.bank7 div{padding:10px;background:#eef5fb}</style>'+m.html;
            panel.append(frame);
        });
        if(!a.mail.length&&!a.notice.length&&!d.skip) mails.append(E('p','','No hi ha correus previsualitzables per a aquestes dades.'));
    }
    function failureReference(xhr) {
        if(xhr?.status!==503) return '';
        const message=xhr.responseJSON?.message;
        const ref=typeof message==='string'?/Referència: ([0-9a-f]{16})$/i.exec(message):null;
        return ref?' Referència: '+ref[1]:'';
    }
    function history(parent,c) {
        const entries=c.history||[];
        const legacy=c.history_status==='LEGACY_MATCH_ONLY';
        const journal=Number.isInteger(c.journal_count)&&c.journal_count>=0;
        if(!entries.length&&journal&&c.journal_count===0) {
            const note=legacy?'Sense canvis ni baixes anteriors vinculats.':
                'Sense canvis registrats al diari. No hi ha cap factura vinculada a l’històric WEB anterior.';
            parent.append(iconLabel(E('p','cc-history-empty cc-icon-label'),'History',note));
            return;
        }
        const count=entries.length===1?'1 registre vinculat':entries.length+' registres vinculats';
        const card=fold(parent,'Històric de canvis i baixes · '+(entries.length?count:'Pendent de verificar'),entries.length>0);
        if(!journal) card.append(E('p','','No s’ha pogut verificar el diari de canvis de la matrícula.'));
        if(!legacy) card.append(E('p','',c.history_status==='NO_VERIFIED_RELATION'
            ? 'Sense factura vinculada a l’històric WEB anterior.'
            : 'No s’ha pogut verificar l’històric anterior.'));
        if(!entries.length)return;
        const wrap=block(card,'cc-history-scroll'),table=E('table','cc-history-table');
        const head=E('thead'),headers=E('tr'),body=E('tbody');
        ['Any','Mes','Data insc.','Dies','Pagat','Data pagament','Observacions','Motiu de canvi o baixa'].forEach(label=>{
            const th=E('th','',label);th.scope='col';headers.append(th);
        });
        head.append(headers);table.append(head,body);wrap.append(table);
        entries.forEach(e=>{
            const tr=E('tr');
            [e.course&&e.course!==c.course?e.year+' · '+e.course:e.year,months[Number(e.month)-1]||e.month,date(e.enrolled_at),e.days,money(cents(e.paid_projection)),
                date(e.payment_date),e.observations,e.reason].forEach(value=>tr.append(E('td','',value==null||value===''?'—':String(value))));
            body.append(tr);
        });
    }
    // Forecast only from exclusive SIF documents with reconciled payments.
    function adjustmentFlags(price,auto,fee,defaultFee,why) {
        const priceChanged=price!==auto, feeChanged=fee!==defaultFee;
        const required=priceChanged||feeChanged;
        return {priceChanged,feeChanged,required,valid:!required||why.trim()!==''};
    }
    function invoiceLinesMatchTotal(doc) {
        return Array.isArray(doc.lines)&&doc.lines.length>0&&cents(doc.total)!==null&&
            doc.lines.reduce((n,l)=>n+(cents(l.amount)??NaN),0)===cents(doc.total);
    }
    function fiscal(ev,old,total,paid,preflight) {
        const review={text:'Cal contrastar les factures i els cobraments amb el SIF.'};
        if(preflight==='PAY_OPEN' && !paid && ev?.status==='NO_DOCUMENTS' && ev.incomplete===false) return {text:'Sense factura prèvia segons PAY. Es facturarà quan es cobri.'};
        if(!ev||ev.status!=='DOCUMENTS_ONLY'||ev.incomplete||!ev.rows.length) return review;
        if(ev.rows.some(doc=>doc.exclusive!==true||!invoiceLinesMatchTotal(doc)))
            return {text:'Factura del SIF localitzada. Cal verificar l’atribució de totes les línies i els imports.'};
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
            if(total===old) return {text:summary+'Cal verificar que el concepte i l’edició facturats continuen sent aplicables.'};
            // Each document is individually covered. Do not construct one new
            // invoice across distinct receipts/holders: SIF owns that split.
            return {text:summary+'Possible rectificació de cada fracció, pendent de revisió fiscal.',
                rectifications:ev.rows.map(doc=>({number:doc.number,amount:cents(doc.total),lines:doc.lines})),
                covered:Math.min(paid,total)};
        }
        const f=ev.rows[0], amount=cents(f.total);
        if(f.direct!==true||!f.exclusive||!f.number||!/^F[12]$/.test(f.type)||f.corrects.length||!(amount>0)||
            f.lines.reduce((n,l)=>n+(cents(l.amount)??NaN),0)!==amount||
            f.allocations.some(v=>v.type!=='CHARGE'||!(cents(v.amount)>0))||
            f.allocations.reduce((n,v)=>n+cents(v.amount),0)!==paid) return review;
        if(f.historical===true||f.historical===1) return {text:'Factura històrica · Comprova si canvia el concepte o la convocatòria facturada.'};
        if(f.historical!==false&&f.historical!==0) return review;
        if(typeof f.before_payment!=='boolean') return review;
        if(f.before_payment?amount!==old:amount!==paid) return review;
        if(total===old) return {text:'Cal verificar si es manté la factura '+f.number+' en canviar el concepte o l’edició.'};
        const target=f.before_payment?total:Math.min(paid,total);
        return {text:'Simulació pendent de revisió fiscal: possible rectificació de '+money(amount)+' de la factura '+f.number+
            (target?' i nova factura de '+money(target):'')+'.',amount,target};
    }
    function unpaidFiscalWork(confirmation,origin) {
        const work=confirmation?.status==='PAID_DESTINATION_STAGED'&&confirmation.manual_fiscal_review===true
            ? confirmation.unpaid_fiscal_work : null;
        return work&&work.origin_id===origin&&Number.isSafeInteger(work.destination_id)&&work.destination_id>0
            &&work.destination_id!==origin&&work.destination_id===confirmation.target_id
            &&typeof work.rectification_required==='boolean'
            &&(!Object.hasOwn(work,'rectification_count')||(work.rectification_required&&Number.isSafeInteger(work.rectification_count)
                &&work.rectification_count>=2&&work.rectification_count<=16))
            &&Number.isSafeInteger(work.course_cents)&&work.course_cents>0
            &&Number.isSafeInteger(work.fee_cents)&&work.fee_cents>=0&&(work.fee_cents>0||work.rectification_required)
            &&work.total_cents===work.course_cents+work.fee_cents&&work.total_cents<=9999999999 ? work : null;
    }
    function paidFiscalWork(confirmation,origin) {
        const work=confirmation?.status==='PAID_DESTINATION_STAGED'&&confirmation.manual_fiscal_review===true
            ? confirmation.paid_fiscal_work : null;
        return work&&work.origin_id===origin&&Number.isSafeInteger(work.destination_id)&&work.destination_id>0
            &&work.destination_id!==origin&&work.destination_id===confirmation.target_id
            &&Number.isSafeInteger(work.course_cents)&&work.course_cents>0
            &&Number.isSafeInteger(work.fee_cents)&&work.fee_cents>=0
            &&work.total_cents===work.course_cents+work.fee_cents&&work.total_cents<=9999999999
            &&Number.isSafeInteger(work.paid_cents)&&work.paid_cents>0&&work.paid_cents<=9999999999
            &&work.transfer_cents===Math.min(work.paid_cents,work.total_cents)
            &&work.pending_cents===Math.max(0,work.total_cents-work.paid_cents)
            &&work.reserved_at_origin_cents===work.paid_cents-work.transfer_cents
            &&(!Object.hasOwn(work,'rectification_count')||(Number.isSafeInteger(work.rectification_count)
                &&work.rectification_count>=2&&work.rectification_count<=16&&work.fee_cents>0
                &&work.pending_cents>0&&work.reserved_at_origin_cents===0))
            &&(!Object.hasOwn(work,'unfunded_count')||(Number.isSafeInteger(work.unfunded_count)
                &&work.unfunded_count>=1&&work.unfunded_count<work.rectification_count)) ? work : null;
    }
    function fiscalPlan(ev,p,a,preflight) {
        // No document means no rectification, even when the new surcharge
        // offsets a reduction in course price. With an actual document, an
        // equal total is not evidence that the components are unchanged.
        if (ev?.rows?.length && a.price+a.fee===p.origin_price_cents &&
            a.fee!==(p.origin_accumulated_fee_cents??0))
            return {text:'Revisa els conceptes de la factura. El total coincideix però ha canviat el desglossament de les despeses.'};
        if(a.fee>0&&!a.paid&&preflight==='PAY_OPEN'&&ev?.status==='NO_DOCUMENTS'&&ev.incomplete===false)
            return {text:'Sense factura prèvia. Cal verificar la classificació fiscal de les despeses abans del cobrament.'};
        return fiscal(ev,p.origin_price_cents,a.price+a.fee,a.paid,preflight);
    }
    function documents(parent,s,t,p,d,a,preflight,pdf,open=false) {
        const ev=s.economic_evidence;
        const box=block(parent,'cc-paper cc-fiscal');
        box.append(heading('ReceiptText','Facturació i cobraments'));
        const plan=fiscalPlan(ev,p,a,preflight);
        row(box,'Cobrament',a.paid?money(a.paid)+' ja pagats · WEB':'Sense pagament registrat a WEB');
        row(box,'Factura',plan.text);
        if(!ev||!ev.rows||!ev.rows.length) return;
        const list=fold(box,'Consultar les factures',open); list.className='cc-fold-invoices';
        function sheet(cls,title,lines,total) {
            const card=block(list,'cc-doc '+cls,title);
            lines.forEach(l=>row(card,l.label,money(l.amount)));
            row(card,'Total factura',money(total),'sum');
            return card;
        }
        ev.rows.forEach(doc=>{
            const card=sheet('cc-from',(doc.direct?'Origen':'Relacionada')+' · '+(doc.number||'Sense número')+
                (doc.before_payment?' · Prèvia al cobrament':''),doc.lines.map(l=>({label:l.label,amount:cents(l.amount)})),cents(doc.total));
            if(doc.exclusive!==true||!invoiceLinesMatchTotal(doc)) {
                const linked=doc.lines.reduce((n,l)=>n+(cents(l.amount)??NaN),0);
                if(doc.lines.length&&Number.isSafeInteger(linked)) row(card,'Total de les línies vinculades',money(linked));
                card.append(E('small','','Es mostra el total del document SIF i només les línies vinculades a aquesta matrícula. Cal verificar l’atribució íntegra i els imports.'));
            }
            doc.allocations.forEach(m=>row(card,({CHARGE:'Cobrament',REFUND:'Devolució',COMPENSATION:'Compensació'})[m.type]+
                (doc.exclusive===true?'':' · document SIF (atribució pendent)'),money(cents(m.amount))));
            // Only exact, exclusive source documents advertised by the SIF
            // projection. The authenticated Consulta endpoint rechecks access.
            const ids=doc.exclusive===true&&Array.isArray(doc.pdf)?
                [...new Set(doc.pdf.filter(id=>Number.isSafeInteger(id)&&id>0&&id<=2147483647))]:[];
            if(typeof pdf==='function'&&ids.length) {
                const feedback=E('p','cc-status');feedback.setAttribute('role','status');
                ids.forEach(id=>{
                    const download=button(card,'Descarregar PDF',()=>{
                        if(!download.disabled)pdf(id,download,feedback);
                    });
                });
                card.append(feedback);
            } else card.append(E('small','','PDF no disponible en aquest canal.'));
        });
        if(plan.rectifications) {
            plan.rectifications.forEach(f=>sheet('cc-rect','Rectificativa orientativa · '+f.number,
                f.lines.map(l=>({label:l.label,amount:-cents(l.amount)})),-f.amount));
            const coverage=block(list,'cc-doc cc-to','Import de destí cobert (orientatiu)');
            row(coverage,'Total cobert',money(plan.covered),'sum');
            if(a.price+a.fee>plan.covered)row(coverage,'Pendent de cobrament',money(a.price+a.fee-plan.covered));
            if(a.paid>plan.covered)row(coverage,'Excés segons WEB',money(a.paid-plan.covered));
            coverage.append(E('small','','El SIF ha de verificar cada rebut, titular i fracció abans de determinar les noves factures. No es pressuposa una factura única.'));
            return;
        }
        if(!plan.amount) return;
        const f=ev.rows[0];
        sheet('cc-rect','Rectificativa orientativa · '+f.number,f.lines.map(l=>({label:l.label,amount:-cents(l.amount)})),-plan.amount);
        if(!plan.target) return;
        const split=plan.target<a.price+a.fee;
        const lines=[{label:t.title+(split?' · Part facturada':''),amount:plan.target}];
        if(split&&a.fee>0) {
            const coverage=courseFirst(a.price,a.fee,plan.target);
            if(!coverage)return;
            lines[0].amount=coverage.course_paid;
            if(coverage.fee_paid>0)lines.push({label:'Despeses de gestió · Part coberta (orientativa)',amount:coverage.fee_paid});
        }
        if(!split) {
            const base=Math.max(p.standard_cents??p.target_price_cents,a.price);
            const discount=Math.min(base-a.price,Math.max(0,base-p.target_price_cents));
            lines[0].amount=base;
            if(discount) lines.push({label:rules[p.rule]+(a.adjustment<0?' · '+d.why:''),amount:-discount});
            if(a.adjustment>0) lines.push({label:'Descompte · '+d.why,amount:-a.adjustment});
            if(a.fee_prior) lines.push({label:'Despeses de gestió anteriors',amount:a.fee_prior});
            if(a.fee_increment) lines.push({label:'Noves despeses de gestió',amount:a.fee_increment});
            if(a.fee&&!a.fee_prior&&!a.fee_increment) lines.push({label:'Despeses de gestió',amount:a.fee});
        }
        sheet('cc-to','Nova factura de destí (orientativa)',lines,plan.target);
        if(split) list.append(E('p','','Els '+money(a.due)+' pendents de cobrament · cal verificar la facturació.'+
            (a.fee?' Despeses de gestió totals: '+money(a.fee)+'; cal verificar-ne l’atribució a les fraccions.':'')));
    }
    function sameEdition(a,b) {
        return !!a&&!!b&&String(a.year)===String(b.year)&&a.month===b.month&&a.course===b.course;
    }
    function sameEventProof(a,b) {
        // A course and a jornada may share the same edition keys after a
        // catalogue correction. An immutable review must not switch owners.
        return (a?.event===true)===(b?.event===true)&&
            (a?.event!==true||a.event_scope===b?.event_scope);
    }
    function mount(body,data,current,read,legacy,command,reload,services={}) {
        const catalog=data.catalog.filter(x=>!sameEdition(x,data.source));
        let s=data.source, t=null, p=null, preflight=null, version=0, preparing=false;
        const editor=block(body,'cc9'), review=block(body,'cc9');
        const opened={invoices:false,moodle:false,tutor:true,pay:false,mailStudent:false,mailTutor:false};
        let mailPreview=null;
        const draftKey=d=>JSON.stringify(d);
        function rememberFolds(parent) {
            Object.keys(opened).forEach(key=>{
                const panel=parent.querySelector('.cc-fold-'+key);
                if(panel)opened[key]=panel.open===true;
            });
        }
        // Every draft-changing action, including Recover calculation, fences
        // an outstanding read. Cached mail is only for the exact unchanged draft.
        function draftChanged() {
            if(preparing){version++;preparing=false;}
            mailPreview=null;
        }
        const modalTitle=body.closest?.('#prisma-modal-academic-enrollment')?.querySelector('#prisma-academic-title');
        function showEditor() {
            review.hidden=true; editor.hidden=false; review.textContent='';
            if(modalTitle)modalTitle.textContent='Canvi de curs';
        }
        showEditor();
        const from=block(editor,'');
        const arrow=E('div','cc-arrow'); arrow.append(icon('ArrowLeftRight')); editor.append(arrow);
        const destination=block(editor,'cc-to');
        const destinationHeader=block(destination,'cc-card-heading');
        const relation=E('span','cc-state','');
        destinationHeader.append(heading('Calendar','Nova inscripció'),relation);
        if(data.events_unavailable)destination.append(E('small','','No s’han pogut consultar les jornades. Es mostren els cursos disponibles.'));
        const selectors=block(destination,'cc-select');
        const year=field(selectors,'Any','select'), month=field(selectors,'Mes','select'), course=field(selectors,'Curs de destí','select');
        const targetInfo=block(destination,''), historyBox=block(editor,'');
        const evidence=fold(editor,'Detall de la matrícula i evidències WEB / SIF');
        let snapshot=null, confirmation=data.confirmation||null, commanding=false;
        const requestStates={
            AWAITING_EVIDENCE:'Sol·licitud confirmada. Pendent de l’evidència independent; encara no s’ha executat el canvi.',
            UNPAID_NOTICE_PENDING:'Canvi acadèmic registrat. Falta confirmar les comunicacions; no repeteixis el canvi.',
            COMPLETE:'Canvi completat i verificat.',
            REVIEW:'Sol·licitud registrada. Cal conciliar els punts pendents abans de continuar.'
        };
        const resumeIssues={
            TERMINAL_RECEIPT_UNVERIFIED:'El diari indica que el canvi està tancat, però no hi ha un resguard final verificable. Cal conciliar els avisos i el resultat amb els propietaris originals; no repeteixis cap alta, cobrament o correu.',
            SOURCE_CHANGED:'La matrícula d’origen ha canviat abans de preparar la sol·licitud. Cal revisar-ne l’estat o el certificat abans de continuar.',
            CHECKPOINT_REVIEW_REQUIRED:'La fase registrada no permet reprendre el canvi automàticament. Cal reconciliar el diari original abans de continuar.',
            ADVANCE_REVIEW:'No s’ha pogut completar l’últim pas. S’ha rellegit el punt de control original; revisa els efectes pendents abans de reprendre la mateixa sol·licitud.',
            REQUEST_STATE_UNAVAILABLE:'No s’ha pogut rellegir el resultat de la sol·licitud. Reobre el modal abans de continuar; no n’iniciïs una de nova.'
        };
        function hasRequest() {
            return confirmation&&confirmation.enabled===true&&!['NONE','UNAVAILABLE'].includes(confirmation.status);
        }
        function submitCommand(action,payload,control,feedback) {
            if(!command||commanding||!current())return;
            commanding=true; control.disabled=true;
            feedback.textContent='Verificant la sol·licitud original…';
            command(action,payload).done(r=>{
                if(!current()||!body.contains(editor))return;
                commanding=false;
                if(!r||r.ok!==true||r.enabled!==true||typeof r.status!=='string') {
                    feedback.textContent='Resultat sense verificar. Reobre el canvi per recuperar la sol·licitud abans de continuar.';return;
                }
                confirmation=r;
                showEditor();
                refreshSource(s,false); calculate(); body.scrollTop=0;
            }).fail(()=>{
                commanding=false;
                if(!current()||!body.contains(editor))return;
                control.disabled=false;
                feedback.textContent='No s’ha pogut verificar la resposta. Torna a provar la mateixa sol·licitud o reobre el modal; no n’iniciïs una de nova.';
            });
        }
        function refundCases() {
            if(!Array.isArray(s.refunds)||!s.refunds.length)return;
            const cases=fold(from,'Gestió de devolucions · '+s.refunds.length,s.refund_review);
            const amount=v=>Number.isSafeInteger(v)&&v>=0?money(v):'Sense atribuir';
            s.refunds.forEach(r=>{
                row(cases,r.reference,r.label);
                if(r.reserved===null) cases.append(E('small','','Expedient compartit · Imports sense atribuir'));
                else grid(cases,[['Reservat',amount(r.reserved)],['Autoritzat',amount(r.authorized)],['Retornat',amount(r.confirmed)]]);
            });
        }
        function refreshSource(source,fresh=true) {
            s=source;
            from.textContent=''; historyBox.textContent='';
            // Once the server verifies the terminal receipt the original
            // estimate is no longer the current enrollment. Show only fresh,
            // explicitly labelled WEB projections and the persisted result.
            if(hasRequest()&&confirmation.status==='COMPLETE') {
                const state=confirmation.result;
                const line=E('p','alert alert-success',requestStates.COMPLETE);
                if(Number.isSafeInteger(confirmation.target_id))line.append(document.createTextNode(' Nova inscripció: '+confirmation.target_id+'.'));
                from.append(line);
                if(state&&state.destination_id===confirmation.target_id&&Number.isSafeInteger(state.destination_price_cents)
                    &&Number.isSafeInteger(state.destination_paid_cents)&&Number.isSafeInteger(state.destination_pending_cents)
                    &&Number.isSafeInteger(state.origin_paid_cents)&&Number.isSafeInteger(state.destination_excess_cents)) {
                    const outcome=block(from,'cc-paper','Resultat actual a la intranet (WEB)');
                    grid(outcome,[['Curs de destí',state.destination_course,'wide'],
                        ['Convocatòria',edition({course:state.destination_course,month:state.destination_month,year:state.destination_year}),'wide'],
                        ['Estat de l’origen','Canvi'],['Estat del destí',({'0':'Pendent d’alta','1':'Alta',M:'Alta',C:'Canvi',X:'Baixa'})[state.destination_state]||'Per revisar'],
                        ['Import vinculat a l’origen',money(state.origin_paid_cents)],
                        ['A pagar al destí',money(state.destination_price_cents),'price'],
                        ['Pagat al destí',money(state.destination_paid_cents),'paid'],
                        ['Pendent al destí',money(state.destination_pending_cents),'due']]);
                    if([state.course_price_cents,state.fee_prior_cents,state.fee_increment_cents].every(Number.isSafeInteger)
                       &&state.fee_prior_cents>=0&&state.fee_increment_cents>=0&&state.fee_prior_cents+state.fee_increment_cents>0
                       &&state.course_price_cents+state.fee_prior_cents+state.fee_increment_cents===state.destination_price_cents) {
                        row(outcome,'Preu del curs',money(state.course_price_cents));
                        row(outcome,'Despeses de gestió anteriors',money(state.fee_prior_cents));
                        row(outcome,'Noves despeses de gestió',money(state.fee_increment_cents));
                        row(outcome,'Despeses de gestió acumulades',money(state.fee_prior_cents+state.fee_increment_cents));
                    }
                    if(state.destination_excess_cents>0)row(outcome,'Excés vinculat al destí',money(state.destination_excess_cents));
                    const h=state.original_surplus;
                    if(h&&[h.excess,h.reserved,h.refund_requested,h.kept].every(v=>Number.isSafeInteger(v)&&v>=0)
                        &&h.excess>0&&h.reserved+h.kept===h.excess&&h.refund_requested<=h.reserved) {
                        const original=block(from,'cc-paper','Repartiment de l’excés en confirmar el canvi');
                        row(original,'Excés inicial',money(h.excess));
                        if(h.kept)row(original,'Conservat a la nova inscripció',money(h.kept));
                        if(h.reserved)row(original,h.choice==='LINK_HOLD'?'Reserva vinculada al destí · diners a l’origen':'Reserva inicial a l’origen',money(h.reserved));
                        if(h.refund_requested)row(original,'Devolució sol·licitada',money(h.refund_requested));
                        if(h.reserved>h.refund_requested&&h.choice!=='LINK_HOLD')
                            row(original,'Pendent de decisió en confirmar',money(h.reserved-h.refund_requested));
                    }
                    if(fresh&&Array.isArray(s.refunds)&&s.refunds.length)refundCases();
                    else if(state.origin_paid_cents>0||h?.reserved>0)
                        from.append(E('p','','Actualitza Consulta alumne i consulta Gestió de devolucions per verificar l’estat actual de la reserva.'));
                } else from.append(E('p','','No s’han pogut recuperar els imports WEB actuals. Actualitza Consulta alumne.'));
                if(reload)button(from,'Actualitza Consulta alumne',reload);
                destination.hidden=true;editor.querySelector('.cc-arrow').hidden=true;evidence.hidden=true;
                editor.querySelectorAll('.cc-decision,.cc-submit').forEach(el=>{el.hidden=true;});
                return;
            }
            origin(from,s);
            if (s.pending_refund_case) {
                const c=s.pending_refund_case;
                const linked=block(from,'cc-paper','Canvi pendent · Gestió de devolucions');
                grid(linked,[['Expedient',c.reference],['Import reservat (no disponible)',money(c.reserved_cents)],
                    ['Opció acordada',c.discount_percent===25?'Oferta exclusiva (25%)':'Canvi normal']]);
                if(c.decision) linked.append(E('p','',c.decision));
                if(c.discount_percent===25) linked.append(E('p','alert alert-info','Oferta del 25% sobre la tarifa ordinària, sense acumular altres descomptes. Import orientatiu.'));
                const back=E('a','btn btn-outline-primary btn-sm','Tornar a l’expedient');
                back.href='/gestio/devolucions/#cas/'+c.case_id;
                linked.append(back);
            }
            if(s.payment_attribution==='UNAVAILABLE') from.append(E('p','alert alert-warning','Consulta de formes de pagament no disponible. Els imports WEB encara no estan conciliats amb SIF.'));
            if(s.payment_attribution==='REVIEW') from.append(E('p','alert alert-warning','Cal revisar a quina inscripció correspon el cobrament.'));
            if(['DIRECT_CHARGE','ATTRIBUTED_PAYMENT'].includes(s.charge_check)) from.append(E('p','alert alert-warning','El SIF registra un cobrament i la inscripció indica 0,00 € pagats. Revisa els cobraments abans de continuar.'));
            if(s.charge_check==='UNAVAILABLE') from.append(E('p','alert alert-warning','No s’han pogut consultar els cobraments directes del SIF. Els imports són orientatius.'));
            const states={
                CANCELLATION:'Hi ha una baixa en tràmit. Consulta la gestió de baixes abans de fer el canvi.',
                CANCELLED:'La baixa ja consta com a completada. Consulta la gestió de baixes.',
                PAY_PENDING:'Canvi iniciat. Cal conciliar el bloqueig de l’enllaç PAY abans de reprendre’l.',
                PAID_PREPARED:'Canvi preparat. El destí encara no s’ha donat d’alta. Cal completar el bloqueig de cobrament.',
                PAID_PAY_BLOCKED:'Enllaç original bloquejat. El destí encara no s’ha donat d’alta i els diners no s’han traspassat. Cal reprendre el mateix canvi.',
                PAID_DESTINATION_STAGED:'Destí preparat i protegit. Cal completar i conciliar el canvi econòmic abans de finalitzar-lo.',
                PAID_MOODLE_PENDING:'Tancament acadèmic WEB registrat. Pendent confirmar Moodle. No repeteixis el canvi.',
                PAID_MOODLE_ACKNOWLEDGED:'Baixa de les aules originals confirmada. Pendent tancament UC071 i comunicacions.' ,
                UNPAID_MOODLE_ACKNOWLEDGED:'Canvi acadèmic verificat. Comunicacions pendents; no repeteixis el canvi.',
                MOODLE_PENDING:'El trasllat ja consta a la intranet. Falta confirmar la baixa a Moodle. No repeteixis el canvi.',
                COMPLETE:'Canvi completat. Consulta la nova inscripció.',
                REVIEW:'El registre del canvi és inconsistent. Cal revisar-lo abans de continuar.',
                UNAVAILABLE:'No es pot consultar l’estat dels canvis en curs. Només es permet la previsualització.'
            };
            const withdrawn=s.state==='X';
            const quote=withdrawn && ['RESERVED_REVIEW','TARIFF_ONLY'].includes(s.withdrawn_quote?.status);
            const contextUnavailable=s.gift_relation===null || s.context_unavailable===true || s.catalog_unavailable===true;
            if(contextUnavailable) from.append(E('p','alert alert-warning','No s’han pogut verificar totes les dades d’origen o el catàleg. Consulta disponible; no es pot preparar el canvi.'));
            if((contextUnavailable||data.events_unavailable||s.academic_review?.moodle_status==='UNAVAILABLE'||s.payment_attribution==='UNAVAILABLE'||s.charge_check==='UNAVAILABLE'||(withdrawn&&s.refunds===null))&&typeof services.retry==='function') {
                button(from,'Torna a consultar les dades',()=>{
                    if(current()&&!commanding&&!preparing)services.retry();
                });
            }
            const linkedQuote=quote&&s.change_progress==='CANCELLED';
            const locked=contextUnavailable || [1,2].includes(s.original_context.generated) || (!!s.change_progress && s.change_progress!=='UNAVAILABLE'&&!linkedQuote) || (withdrawn&&!quote) || hasRequest();
            if(withdrawn) {
                const q=s.withdrawn_quote;
                const explanation=q?.status==='RESERVED_REVIEW'
                    ? 'Inscripció donada de baixa. Pots comparar tarifes. El traspàs de la reserva es gestiona des del seu expedient de devolució.'
                    : q?.status==='TARIFF_ONLY'
                    ? ({UNAVAILABLE:'No s’ha pogut consultar Gestió de devolucions.',NO_CASE:'No consta cap expedient de devolució obert per a aquesta matrícula.',
                        REVIEW:'La devolució existent necessita revisió.'})[q.reason]+' Pots comparar tarifes, però no crear un canvi ni traspassar diners des d’una baixa.'
                    : 'Inscripció donada de baixa. Cal revisar l’estat del canvi o la compra vinculada abans de continuar.';
                from.append(E('p','alert alert-warning',explanation));
            }
            // The new request projection revalidates terminal receipts. Do not
            // display a conflicting legacy COMPLETE phase beside that result.
            if(s.change_progress&&!hasRequest()&&!linkedQuote) from.append(E('p','alert alert-warning',states[s.change_progress]||states.REVIEW));
            if(hasRequest()) {
                const state=confirmation.status;
                const manual=state==='PAID_DESTINATION_STAGED'&&confirmation.manual_fiscal_review===true;
                const line=E('p','alert alert-info',manual
                    ? 'Destí preparat i protegit. Cal completar el circuit fiscal controlat abans de finalitzar el canvi.'
                    : requestStates[state]||states[state]||states.REVIEW);
                from.append(line);
                if(Object.hasOwn(resumeIssues,confirmation.resume_issue)) {
                    const warning=E('p','alert alert-warning',resumeIssues[confirmation.resume_issue]);
                    warning.setAttribute('role','status');
                    from.append(warning);
                }
                const work=unpaidFiscalWork(confirmation,s.id);
                if(work) {
                    const fiscal=block(from,'cc-paper','Facturació pendent');
                    if(work.rectification_required) row(fiscal,'Origen · matrícula '+work.origin_id,work.rectification_count
                        ?'Rectificar les '+work.rectification_count+' factures anteriors pel circuit fiscal existent, una per una.'
                        :'Rectificar la factura anterior pel circuit fiscal existent.');
                    row(fiscal,'Destí · matrícula '+work.destination_id,work.fee_cents>0?'Nova factura abans del cobrament. El curs i les despeses han de constar en línies separades.':'Nova factura del curs abans del cobrament.');
                    grid(fiscal,[['Curs',money(work.course_cents)],...(work.fee_cents>0?[['Despeses de gestió acumulades',money(work.fee_cents)]]:[]),
                        ['Total pendent',money(work.total_cents)]]);
                    fiscal.append(E('small','','Quan els documents estiguin emesos, reprèn el canvi. El SIF els verifica; no tornis a emetre una factura que ja existeix.'));
                }
                const paidWork=paidFiscalWork(confirmation,s.id);
                if(paidWork&&!work) {
                    const fiscal=block(from,'cc-paper','Facturació pendent');
                    row(fiscal,'Origen · matrícula '+paidWork.origin_id,paidWork.rectification_count
                        ? 'Rectificar les '+paidWork.rectification_count+' factures anteriors pel circuit fiscal existent, una per una.'
                        : 'Comprova les factures d’origen. El circuit fiscal existent verifica les rectificacions que corresponguin.');
                    if(paidWork.unfunded_count) row(fiscal,'Factures sense cobrament',paidWork.unfunded_count+' de les factures anteriors no aporten diners al traspàs.');
                    row(fiscal,'Destí · matrícula '+paidWork.destination_id,paidWork.fee_cents>0
                        ? (paidWork.rectification_count?'Nova factura abans del cobrament amb el curs i les despeses en línies separades.':'Documents amb curs i despeses separats; cal verificar-ne la cobertura.')
                        : 'Documents amb la cobertura que correspongui als cobraments i al curs.');
                    const amounts=[['Curs',money(paidWork.course_cents)]];
                    if(paidWork.fee_cents>0) amounts.push(['Despeses de gestió acumulades',money(paidWork.fee_cents)]);
                    amounts.push(['Total del destí',money(paidWork.total_cents)],['Import ja cobrat',money(paidWork.paid_cents)],
                        ['Traspàs previst',money(paidWork.transfer_cents)],['Pendent de cobrament',money(paidWork.pending_cents)]);
                    if(paidWork.fee_cents>0&&paidWork.pending_cents>0) {
                        const pending=courseFirst(paidWork.course_cents,paidWork.fee_cents,paidWork.transfer_cents);
                        if(pending&&pending.course_pending+pending.fee_pending===paidWork.pending_cents)
                            amounts.push(['Pendent del curs',money(pending.course_pending)],
                                ['Pendent de despeses de gestió',money(pending.fee_pending)]);
                    }
                    if(paidWork.reserved_at_origin_cents>0) amounts.push(['Excés a tractar a l’origen',money(paidWork.reserved_at_origin_cents)]);
                    grid(fiscal,amounts);
                    fiscal.append(E('small','','Imports de la sol·licitud confirmada, no imports transferits. Reprèn la mateixa sol·licitud quan el circuit fiscal estigui acreditat. No emetis ni rectifiquis documents pel teu compte; no repeteixis els cobraments.'));
                }
                if(command&&confirmation.can_resume===true&&state!=='COMPLETE') {
                    const status=E('p','cc-status');status.setAttribute('role','status');
                    const resume=button(from,'Reprèn el canvi',()=>submitCommand('resume',{},resume,status),true);
                    from.append(status);
                }
            }
            destination.hidden=locked;
            editor.querySelector('.cc-arrow').hidden=locked;
            editor.querySelectorAll('.cc-decision,.cc-submit').forEach(el=>{el.hidden=locked;});
            history(historyBox,{...s.original_context,course:s.course});
            if(s.terms_history===null) historyBox.append(iconLabel(E('small','cc-icon-label'),'History','Historial de gestions de pagament no disponible.'));
            if(Array.isArray(s.terms_history)) {
                if(s.terms_history.length) {
                    const terms=fold(historyBox,'Últimes gestions de pagament · '+s.terms_history.length,false,'History');
                    s.terms_history.forEach(item=>terms.append(E('p','',item)));
                } else if(!s.terms_history_review&&!s.terms_history_limited) {
                    historyBox.append(iconLabel(E('small','cc-icon-label'),'History','Sense gestions de pagament registrades.'));
                }
                if(s.terms_history_limited) historyBox.append(E('small','','Consulta limitada als 50 registres més recents.'));
                if(s.terms_history_review) historyBox.append(E('small','','Hi ha registres de pagament amb identitat pendent de verificar.'));
            }
            refundCases();
            legacy(evidenceBody,s);
        }
        const evidenceBody=block(evidence,'');
        refreshSource(s);
        const decision=block(editor,'cc-paper cc-decision');
        const decisionHeading=block(decision,'cc-section-heading');
        decisionHeading.append(heading('ClipboardList','Dades del canvi'));
        const skip=field(decisionHeading,'No enviar correu a l’alumne/a','input','checkbox');
        skip.parentElement.className='cc-check';
        const fields=block(decision,'cc-two');
        const kind=field(fields,'Tipus de canvi *','select'),reason=field(fields,'Motiu del canvi de curs *');
        values(kind,kinds.map((k,i)=>[i,k]),'Tria el tipus');
        kind.required=reason.required=true; reason.value='Canvi de curs'; reason.maxLength=500;
        const notes=field(decision,'Observacions per a la nova inscripció','textarea');
        const hint=E('small','','Consulta l’històric abans de triar el tipus de canvi.');
        fields.children[0].append(hint);
        notes.placeholder='Nota interna per a Secretaria';
        notes.rows=2; notes.maxLength=1500;
        const amount=block(editor,'cc-paper cc-amount');
        const amountHeading=block(amount,'cc-section-heading');
        amountHeading.append(heading('CreditCard','Import de la nova inscripció'));
        let adjustmentOpen=false, adjustmentAvailable=false;
        const adjustToggle=button(amountHeading,'Ajustar imports',()=>setAdjustment(!adjustmentOpen));
        adjustToggle.className+=' cc-adjust-toggle';
        const tariff=E('b','cc-tariff'); amount.append(tariff);
        const adjust=block(amount,'cc-adjust'), inputs=block(adjust,'cc-adjustments');
        function setAdjustment(open) {
            adjustmentOpen=open;
            adjust.hidden=!adjustmentAvailable||!open;
            adjustToggle.hidden=!adjustmentAvailable;
            adjustToggle.setAttribute('aria-expanded',String(adjustmentAvailable&&open));
            iconLabel(adjustToggle,'Pencil',open?'Amagar ajust':'Ajustar imports');
        }
        setAdjustment(false);
        const price=field(inputs,'A pagar (€)'),fee=field(inputs,'Noves despeses (€)'),why=field(inputs,'Motiu de l’ajust de preu o despeses');
        why.maxLength=180;
        const adjustmentActions=block(adjust,'cc-adjust-actions');
        adjustmentActions.append(E('small','','El motiu de l’ajust quedarà registrat a la nova inscripció.'));
        button(adjustmentActions,'Recuperar càlcul',()=>{resetPrices();calculate();});
        const figures=block(amount,'cc-amounts'), excess=block(amount,'cc-extra');
        const choice=field(excess,'Tractament de l’excés','select');
        values(choice,[['KEEP','Conservar a la nova inscripció'],['LINK_HOLD','Vincular la reserva a la nova inscripció (diners a l’origen)'],['REFUND_ALL','Sol·licitar devolució total'],
            ['REFUND_PART','Sol·licitar devolució parcial'],['DECIDE_LATER','Decidir més endavant']],'Tria el tractament');
        const partial=field(excess,'Import a retornar (€)');
        [price,fee,partial].forEach(el=>{el.inputMode='decimal';el.maxLength=11;});
        const extraText=E('p'); excess.append(extraText);
        const bills=block(amount,''),effects=block(editor,'cc-paper cc-effects');
        const draftMails=block(editor,'cc-paper cc-draft-mails');
        const msg=E('p','cc-status'); msg.setAttribute('role','status'); editor.append(msg);
        const actions=block(editor,'cc-actions');
        const feeRetry=button(actions,'Torna a consultar la tarifa',()=>{
            if(current()&&!commanding&&!preparing&&!feeRetry.hidden)load();
        });
        feeRetry.hidden=true;
        const cancel=button(actions,'Cancel·lar',null);
        cancel.setAttribute('data-bs-dismiss','modal');
        const go=button(actions,'Continuar per previsualitzar',preview,true);
        const retry=button(destination,'Torna a consultar',load);
        function resetPrices() {
            draftChanged();
            price.value=why.value=fee.value=partial.value='';
            choice.value='KEEP'; setAdjustment(false);
        }
        function invalidate() {
            version++; preparing=false; t=p=preflight=snapshot=null;
            targetInfo.textContent=''; relation.textContent=''; retry.hidden=true; msg.textContent='';
            resetPrices(); calculate();
        }
        const years=()=>catalog.filter(x=>String(x.year)===year.value);
        values(year,Array.from(new Set(catalog.map(x=>String(x.year)))).sort().map(v=>[v,v]),'Tria un any');
        year.onchange=()=>{
            values(month,Array.from(new Set(years().map(x=>x.month))).sort((a,b)=>Number(a)-Number(b)).map(v=>[v,months[Number(v)-1]||v]),'Tria un mes');
            values(course,[],'Tria un curs');
            invalidate();
        };
        month.onchange=()=>{
            values(course,years().filter(x=>x.month===month.value).map(x=>[x.course,x.course+' · '+x.title]),'Tria un curs');
            invalidate();
        };
        course.onchange=load;
        go.classList.add("cc-submit");
        year.onchange();
        if(!catalog.length&&!destination.hidden) targetInfo.textContent=data.events_unavailable
            ?'No hi ha cursos disponibles a la consulta; les jornades estan pendents de verificar.'
            :'No hi ha altres edicions disponibles al catàleg WEB.';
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
                if(!r||!r.commercial_preview||typeof r.review_version!=='string'||!r.review_version||r.status!=='NOT_AUTHORIZED'||!r.source||r.source.id!==data.source.id||
                    !sameEdition(r.source,data.source)||!r.source.original_context||!sameEdition(r.target,target))return fail({status:409});
                if(draft&&(!r.review||r.review_version!==draft.version||!Array.isArray(r.review.mail)||!Array.isArray(r.review.notice)||
                    !sameEventProof(r.source.original_context,s.original_context)||!sameEventProof(r.target,t)))return fail({status:409});
                preparing=false; retry.hidden=true; done(r);
            }).fail(fail);
        }
        function load() {
            invalidate();
            if(!course.value)return;
            targetInfo.textContent='Consultant la convocatòria…';
            request(null,r=>{
                snapshot=r.review_version; confirmation=r.confirmation||null; refreshSource(r.source); t=r.target; p=r.commercial_preview; preflight=r.equal_price_review;
                targetInfo.textContent='';
                relation.textContent=r.edition_relation==='SAME_COURSE_CODE_OTHER_EDITION'?'Canvi de convocatòria':'Canvi de curs';
                if(s.pending_refund_case?.discount_percent===25) {
                    const offer=r.offer_quote;
                    if(offer&&Number.isSafeInteger(offer.net_cents)&&offer.base_cents===offer.net_cents+offer.discount_cents) {
                        grid(targetInfo,[['Tarifa ordinària',money(offer.base_cents)],['Descompte del 25%',money(offer.discount_cents)],
                            ['Preu amb l’oferta',money(offer.net_cents),'price'],['Variació respecte de l’origen',money(offer.net_cents-p.origin_price_cents)]]);
                    } else targetInfo.append(E('p','alert alert-warning','Oferta pendent de verificar. No consta una tarifa ordinària vàlida.'));
                }
                grid(targetInfo,[['Inici i final',dates(t),'wide'],['Codi',t.course],['Durada',t.hours?t.hours+' h':'—'],['Tutor/a',t.tutor||(t.tutor_status==='UNAVAILABLE'?'No disponible':'Pendent d’assignar')]]);
                calculate();
            });
        }
        function calculate(remember=true) {
            if(remember)rememberFolds(editor);
            amount.hidden=effects.hidden=!t;
            go.disabled=true;
            feeRetry.hidden=true;
            bills.textContent=''; effects.textContent=''; figures.textContent=''; draftMails.textContent=''; draftMails.hidden=true;
            msg.textContent=''; excess.hidden=true; adjustmentAvailable=false; setAdjustment(adjustmentOpen);
            if(destination.hidden) {amount.hidden=effects.hidden=decision.hidden=go.hidden=true;return;}
            if(!t) {
                msg.textContent=!catalog.length?'':!year.value?'Tria l’any de destí.':!month.value?'Tria el mes de destí.':!course.value?'Tria el curs de destí.':'';
                return;
            }
            if(s.state==='X') {
                decision.hidden=go.hidden=effects.hidden=true;
                const q=s.withdrawn_quote;
                if(!['RESERVED_REVIEW','TARIFF_ONLY'].includes(q?.status)||p?.status!=='WITHDRAWN_QUOTE_ONLY') {
                    tariff.textContent='Tarifa pendent de verificació. No es pot calcular la comparació.';
                    return;
                }
                tariff.textContent=(s.pending_refund_case?.discount_percent===25?'Comparació sense l’oferta · ':'')+(rules[p.rule]||'Tarifa de destí')+' · '+money(p.target_price_cents);
                const delta=p.price_difference_cents;
                grid(figures,[['Preu origen',money(p.origin_price_cents)],['Preu destí',money(p.target_price_cents)],
                    ['Comparació',delta===0?'Mateix preu':delta>0?'Més car':'Més barat'],['Variació',money(delta)]]);
                if(q.status==='RESERVED_REVIEW') grid(figures,[['Expedient',q.reference],['Import reservat (no disponible)',money(q.reserved_cents)],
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
                tariff.textContent=Array.isArray(s.refunds)
                    ? 'Revisa l’expedient de devolució abans de traspassar imports. El pagat WEB pot incloure diners reservats o retornats.'
                    : 'No s’ha pogut verificar Gestió de devolucions. Actualitza la consulta abans de confirmar el canvi.';
                return;
            }
            if(!p||p.status!=='ESTIMATE_ONLY') {
                tariff.textContent=p?.reason==='UNRESOLVED_FEE_HISTORY'
                    ? 'Cal verificar l’import de les despeses de gestió anteriors abans de continuar.'
                    : 'Tarifa pendent de revisió. No es pressuposa cap import.';
                return;
            }
            const auto=p.target_price_cents, paid=auto-p.projected_difference_without_fee_cents;
            const previousFee=p.origin_accumulated_fee_cents??0;
            const defaultIncrement=kind.value==='4'?p.origin_management_fee_cents:0;
            const defaults=feePlan(previousFee,defaultIncrement);
            tariff.textContent=(rules[p.rule]||'Tarifa de destí')+' · '+money(auto);
            if(!kind.value||!defaults||previousFee>p.origin_price_cents) {
                const feeIssues={
                    HOURS:'No s’ha pogut verificar la durada del curs d’origen.',
                    MISSING:'No hi ha cap tarifa de gestió vigent per a la durada del curs d’origen.',
                    AMBIGUOUS:'Hi ha més d’una tarifa de gestió vigent per a la mateixa durada.',
                    EMPTY:'La tarifa de gestió vigent del curs d’origen no té cap import configurat. Cal completar-la a Intranet.',
                    INVALID:'L’import de la tarifa de gestió no és vàlid. Cal revisar el valor del paràmetre vigent a Intranet.',
                    UNAVAILABLE:'No es pot consultar la tarifa de gestió d’Intranet. Torna a provar-ho; no s’aplicarà cap import sense verificar.'
                };
                msg.textContent=!kind.value?'Tria el tipus de canvi.':
                    (kind.value==='4'&&feeIssues[p.fee_issue])||'Despeses pendents de verificació.';
                feeRetry.hidden=!(kind.value==='4'&&p.origin_management_fee_cents==null&&
                    Object.hasOwn(feeIssues,p.fee_issue));
                return;
            }
            adjustmentAvailable=true; setAdjustment(adjustmentOpen);
            price.placeholder=money(auto); fee.placeholder=money(defaultIncrement);
            const value=price.value.trim()?cents(price.value):auto;
            const parts=feePlan(previousFee,fee.value.trim()?cents(fee.value):defaultIncrement);
            const cost=parts?parts.fee:null;
            const edits=adjustmentFlags(value,auto,cost,defaults.fee,why.value);
            why.required=edits.required; why.parentElement.hidden=!edits.required;
            if(value===null||cost===null||value<0||cost<0||value+cost>9999999999||(edits.priceChanged&&(p.standard_cents==null||value>p.standard_cents))) {
                msg.textContent='Revisa els imports i la tarifa ordinària.';return;
            }
            const total=value+cost, due=total-paid, delta=total-p.origin_price_cents;
            grid(figures,[['A pagar',money(value),'price'],['Despeses',money(cost)],['Total de destí',money(total),'cc-total'],
                ['Ja pagat',money(paid),'paid'],[due<0?'Excés':'Pendent',money(Math.abs(due)),due<0?'cc-surplus':'due']],'cc-figures');
            figures.append(E('p','cc-variation',delta===0?'El total de la nova inscripció coincideix amb l’origen.':
                'El total de la nova inscripció és '+money(Math.abs(delta))+(delta>0?' superior':' inferior')+' al de l’origen.'));
            grid(figures,[['Tarifa ordinària',money(p.standard_cents)],['Fraccionat',s.legacy_projection.split===true?'Sí':s.legacy_projection.split===false?'No':'Per revisar']],'cc-amount-meta');
            if(previousFee) {
                row(figures,'Despeses de canvis anteriors',money(parts.fee_prior));
                row(figures,'Noves despeses',money(parts.fee_increment));
            }
            if(edits.priceChanged)row(figures,'Ajust del preu · '+why.value.trim(),money(value-auto));
            if(edits.feeChanged)row(figures,'Ajust de noves despeses · '+why.value.trim(),money(cost-defaults.fee));
            if(due<0 && !Array.isArray(s.refunds)) figures.append(E('p','alert alert-warning','No s’han pogut contrastar les devolucions. Excés orientatiu, pendent de conciliació.'));
            const limited=cost>0&&due<0;
            const linkedOption=Array.from(choice.options).find(o=>o.value==='LINK_HOLD');
            if(linkedOption)linkedOption.disabled=linkedOption.hidden=!limited;
            if(!limited&&choice.value==='LINK_HOLD')choice.value='';
            const quoteOnly=limited&&choice.value==='KEEP';
            const part=choice.value==='REFUND_PART';
            excess.hidden=due>=0; partial.parentElement.hidden=!part;
            const n=part&&due<0?cents(partial.value):0;
            const validPartial=!part||due>=0||(n>0&&n< -due);
            const disposition=due>=0?'NONE':limited&&part?'REFUND_PART_HOLD':choice.value;
            const split=partition(paid,total,disposition,n);
            extraText.textContent=due>=0?'':!split?'Revisa l’import de la devolució parcial.':({
                LINK_HOLD:'Es vincularà la reserva de '+money(split.reserved_at_origin)+' a la nova inscripció. Els diners quedaran reservats al cobrament original, sense augmentar el pagament de la factura.',
                KEEP:'Es mantindrà l’excés de '+money(split.kept_at_destination)+' vinculat a la nova inscripció.',
                REFUND_ALL:'Es proposarà tramitar '+money(split.refund)+' a Gestió de devolucions.',
                REFUND_PART_HOLD:'Es reservaran '+money(split.reserved_at_origin)+' a l’origen. Es proposarà retornar '+money(split.refund)+' i quedaran '+money(split.reserved_at_origin-split.refund)+' pendents de decisió a Gestió de devolucions.',
                REFUND_PART:'Es proposarà retornar '+money(split.refund)+' i conservar '+money(split.kept_at_destination)+' a la nova inscripció.',
                DECIDE_LATER:'Quedaran '+money(split.reserved_at_origin)+' reservats a l’origen per decidir-ne el tractament.'
            })[disposition]||'Tria el tractament de l’excés.';
            if(quoteOnly)extraText.textContent+=' Només previsualització. Amb despeses, pots vincular la reserva a la nova inscripció, confirmar la devolució total, proposar una devolució parcial amb la resta pendent a l’origen o deixar la decisió pendent.';
            if(split&&cost>0&&due>0) {
                const coverage=courseFirst(value,cost,split.destination_paid);
                if(coverage) {
                    row(figures,'Pendent del curs',money(coverage.course_pending));
                    row(figures,'Pendent de despeses de gestió',money(coverage.fee_pending));
                }
            }
            if(split&&paid>0) {
                row(figures,'Traspàs previst al destí',money(split.destination_paid));
                if(split.reserved_at_origin>0) row(figures,'Import que quedaria a l’origen',money(split.reserved_at_origin));
            }
            const draft={version:snapshot,kind:Number(kind.value),reason:reason.value.trim(),notes:notes.value.trim(),skip:skip.checked,
                price:value,fee:cost,why:edits.required?why.value.trim():'',choice:disposition,partial:n,
                expected:[auto,defaults.fee,p.origin_price_cents],paid};
            documents(bills,s,t,p,draft,{price:value,...parts,paid,due,adjustment:auto-value},preflight,services.pdf,opened.invoices);
            effects.append(heading('ClipboardList','Efectes del canvi'));
            const access=s.academic_review||{};
            const moodle=fold(effects,'Moodle',opened.moodle), tutor=fold(effects,'Tutoria',opened.tutor),pay=fold(effects,'Accés a PAY',opened.pay);
            for(const [panel,key,name,label] of [[moodle,'moodle','GraduationCap','Moodle'],[tutor,'tutor','Users','Tutoria'],[pay,'pay','Link','Accés a PAY']]){
                panel.className='cc-fold-'+key;
                iconLabel(panel.children[0],name,label);
            }
            const courseWithdrawal=access.course_access==='CHECK_MOODLE'||
                access.open_classroom===true;
            moodle.children[0].append(E('small','cc-fold-hint',courseWithdrawal?'Baixa pendent de verificar · Alta pendent':
                access.course_access==='NO_COURSE_WITHDRAWAL'&&access.open_classroom===false?'Alta pendent al destí':'Accessos pendents de verificar'));
            pay.children[0].append(E('small','cc-fold-hint',due>0?'Pendent de pagament · '+money(due):'Sense import pendent'));
            row(moodle,'Origen',s.original_context.event?(sourceEventReady(s)?'Jornada pendent d’alta segons WEB':'Jornada · Accés no verificat'):
                access.moodle_status==='VERIFIED'?'Matrícula Moodle verificada · Baixa prevista, pendent d’execució':
                access.moodle_status==='REVIEW'?'Matrícula Moodle pendent de conciliació':
                ({CHECK_MOODLE:'Comprovar baixa del curs',NO_COURSE_WITHDRAWAL:'No es preveu retirar l’accés d’origen'})[access.course_access]||'Per revisar');
            if(access.open_classroom!==false) row(moodle,'Aula oberta',access.open_classroom===true?
                (access.moodle_status==='VERIFIED'?'Matrícula Moodle verificada · Baixa prevista, pendent d’execució':'Comprovar accés'):'No verificat');
            row(moodle,'Destí',t.event?'Jornada · Alta sense verificar':'Alta pendent · El canvi no dona accés automàtic a l’aula.');
            row(tutor,'Origen',s.original_context.tutor||(s.original_context.tutor_status==='UNAVAILABLE'?'No disponible':'Pendent d’assignar'));
            if(mailPreview?.key===draftKey(draft)&&mailPreview.result.mail.some(m=>m.role==='tutor-origen'))
                tutor.children[0].append(E('small','cc-fold-hint','Avís de baixa previst'));
            else if(['1','M'].includes(s.state)) tutor.children[0].append(E('small','cc-fold-hint','Avís segons estat i dates · Revisa el correu'));
            row(tutor,'Destí',t.tutor||(t.tutor_status==='UNAVAILABLE'?'No disponible':'Pendent d’assignar'));
            row(pay,'Origen',preflight==='PAY_OPEN'?'Enllaç actiu · Bloqueig previst':'Cal comprovar l’accés i bloquejar l’enllaç original quan correspongui.');
            row(pay,'Destí',due<=0?'Sense cobrament pendent':money(due)+(skip.checked?' · Sense correu':' · Avís, enllaç PAY i instruccions de transferència previstos, pendents de verificació'));
            if(edits.required && !edits.valid && !adjustmentOpen) setAdjustment(true);
            const error=s.original_context.legacy_debtor_alert?'Cal regularitzar el deute.':!draft.reason?'Indica el motiu del canvi.':
                !edits.valid?'Justifica l’ajust de preu o despeses.':!validPartial?'Revisa el retorn parcial.':
                due<0&&!choice.value?'Tria el tractament de l’excés.':'';
            msg.textContent=error;
            go.disabled=!!error||preparing;
            if(!error&&!preparing) {
                draftMails.hidden=false;
                if(mailPreview?.key===draftKey(draft)) {
                    renderMails(draftMails,draft,mailPreview.result,opened);
                    // Re-read is still available; this is never an outgoing mail.
                    button(draftMails,'Actualitza la previsualització dels correus',()=>loadMail(draft)).classList.add('cc-mail-read');
                } else {
                const mailHeading=block(draftMails,'cc-section-heading');
                mailHeading.append(heading('Mail','Previsualització dels correus'));
                const mailButton=button(mailHeading,'Previsualitza els correus',()=>{
                    if(!draftMails.contains(mailButton))return;
                    loadMail(draft);
                });
                mailButton.classList.add('cc-mail-read');
                }
            }
            return error?null:draft;
        }
        function loadMail(draft) {
            if(!current()||preparing||editor.hidden||go.disabled)return;
            const now=calculate();
            if(!now||draftKey(now)!==draftKey(draft))return;
            mailPreview=null; preparing=true;go.disabled=true;
            const pendingMail=draftMails.querySelector('.cc-mail-read');
            if(pendingMail)pendingMail.disabled=true;
            msg.textContent='Verificant els correus…';
            request(draft,r=>{
                if(!acceptReview(r,draft))return;
                calculate();
            });
        }
        function edit(event) {
            draftChanged();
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
        function reviewMatches(a,d,commercial) {
            const expected=a&&partition(d.paid,d.price+d.fee,d.choice,d.partial);
            const prior=commercial?.origin_accumulated_fee_cents??0;
            const feeParts=feePlan(prior,d.fee-prior);
            const treatment={NONE:'',KEEP:'reserva',REFUND_ALL:'devolucio-total',REFUND_PART:'devolucio-parcial',
                LINK_HOLD:'reserva-vinculada',REFUND_PART_HOLD:'parcial-pendent',DECIDE_LATER:'decisio-pendent'}[d.choice];
            return !!expected&&!!feeParts&&commercial?.target_price_cents===d.expected[0]&&
                a.adjustment===commercial.target_price_cents-d.price&&treatment!==undefined&&a.treatment===treatment&&
                a.paid===d.paid&&a.price===d.price&&a.fee===d.fee&&
                !(d.choice==='LINK_HOLD'&&(a.refund!==0||a.fee<=0||a.excess<=0))&&
                !(a.fee>0&&(a.fee_prior!==feeParts.fee_prior||a.fee_increment!==feeParts.fee_increment))&&
                Object.keys(expected).every(k=>a[k]===expected[k]);
        }
        function acceptReview(r,d) {
            if(!reviewMatches(r.review,d,r.commercial_preview)) {
                mailPreview=null;calculate();
                msg.textContent='La distribució prevista dels imports no coincideix. Torna a consultar el destí.';
                return false;
            }
            // Validate both the server receipt and the current form after
            // re-reading the canonical source/target. Do not review old edits.
            confirmation=r.confirmation||null;refreshSource(r.source);p=r.commercial_preview;t=r.target;preflight=r.equal_price_review;
            const currentDraft=calculate();
            if(!currentDraft||draftKey(currentDraft)!==draftKey(d)) {
                mailPreview=null;calculate();
                msg.textContent='Les dades han canviat. Revisa els imports abans de continuar.';
                return false;
            }
            mailPreview={key:draftKey(d),result:r.review};
            return true;
        }
        function preview() {
            const d=calculate();
            if(!d||preparing)return;
            preparing=true; go.disabled=true; msg.textContent='Verificant les dades…';
            request(d,r=>{
                const a=r.review;
                if(!acceptReview(r,d))return;
                review.textContent='';
                const reviewHeading=modalTitle||E('h3','');
                reviewHeading.textContent='Revisió del canvi';
                reviewHeading.tabIndex=-1;
                if(!modalTitle)review.append(reviewHeading);
                const c=s.original_context;
                const table=block(review,'cc-compare');
                function compare(k,l,v) {table.append(E('b','',k),E('span','',l),E('span','',v));}
                compare('Canvi de curs','Origen','Destí');
                compare('Curs',c.title||s.course,t.title);
                compare('Convocatòria',edition(s)+' · '+dates(c),edition(t)+' · '+dates(t));
                function amountCell(value,tariff,reasonText='') {
                    const cell=E('span','cc-compare-amount');
                    cell.append(E('b','',money(value)),E('small','',tariff));
                    if(reasonText)cell.append(E('small','cc-manual-reason',reasonText));
                    return cell;
                }
                table.append(E('b','','A pagar'),
                    amountCell(p.origin_course_price_cents??p.origin_price_cents,originTariff(s.legacy_projection)),
                    amountCell(a.price,a.adjustment?'Ajust manual':(rules[p.rule]||'Tarifa de destí'),a.adjustment?d.why:''));
                const edits=adjustmentFlags(a.price,p.target_price_cents,a.fee,d.expected[1],d.why);
                if(a.fee||edits.feeChanged) {
                    compare('Despeses de gestió',money(a.fee_prior??0),money(a.fee));
                    if(a.fee_prior||edits.feeChanged) compare('Noves despeses',money(0),money(a.fee_increment??0));
                    if(edits.feeChanged) compare('Ajust de noves despeses',money(d.expected[1]-(a.fee_prior??0)),
                        money(a.fee_increment??0)+' · '+d.why);
                    compare('Total',money(p.origin_price_cents),money(a.price+a.fee));
                }
                compare('Pagat (projecció WEB)',money(a.paid),money(a.destination_paid)+' · Traspàs previst');
                const originalDue=p.origin_price_cents-a.paid;
                compare('Pendent / excés',(originalDue<0?'Excés · ':'Pendent · ')+money(Math.abs(originalDue)),
                    a.pending>0?'Pendent · '+money(a.pending):a.kept_at_destination>0?'Excés vinculat · '+money(a.kept_at_destination):'Pendent · '+money(0));
                if(a.fee>0&&a.pending>0) {
                    const coverage=courseFirst(a.price,a.fee,a.destination_paid);
                    if(coverage) {
                        row(review,'Pendent del curs (previst)',money(coverage.course_pending));
                        row(review,'Pendent de despeses de gestió (previst)',money(coverage.fee_pending));
                    }
                }
                if(a.reserved_at_origin>0) compare('Import que quedaria a l’origen',money(a.reserved_at_origin),money(0));
                if(a.due<0 && !Array.isArray(s.refunds)) review.append(E('p','alert alert-warning','Devolucions sense verificar. Aquest esborrany no acredita cap reserva ni sol·licitud.'));
                const decisions=block(review,'cc-review-decision');
                decisions.append(heading('ClipboardList','Dades del canvi'));
                row(decisions,kinds[d.kind],d.reason);
                if(d.notes)row(decisions,'Observacions',d.notes);
                if(a.due<0) {
                    if(a.refund>0) row(decisions,'Devolució a tramitar (no efectuada)',money(a.refund));
                    if(a.kept_at_destination>0) row(decisions,'Excés vinculat al destí',money(a.kept_at_destination));
                    if(a.reserved_at_origin>a.refund) row(decisions,a.treatment==='reserva-vinculada'?'Reserva vinculada al destí · diners a l’origen':'Pendent de decisió a l’origen',money(a.reserved_at_origin-a.refund));
                }
                documents(review,s,t,p,d,a,preflight,services.pdf,opened.invoices);
                const reviewedEffects=effects.cloneNode(true);
                if(a.mail.some(m=>m.role==='tutor-origen')) {
                    const summary=reviewedEffects.querySelector('.cc-fold-tutor')?.children[0];
                    if(summary) {
                        iconLabel(summary,'Users','Tutoria');
                        summary.append(E('small','cc-fold-hint','Avís de baixa previst'));
                    }
                }
                review.append(reviewedEffects);
                renderMails(block(review,'cc-paper cc-draft-mails'),d,a,opened);
                review.append(E('p','alert alert-info','Revisió transitòria. No s’ha modificat cap inscripció, factura o cobrament ni s’ha enviat cap correu.'));
                const reviewActions=E('div','cc-actions');
                const backToEdit=button(reviewActions,'Tornar a editar',()=>{if(!current()||commanding||backToEdit.disabled)return;rememberFolds(review);showEditor();calculate(false);body.scrollTop=0;reason.focus();});
                if(s.original_context.event&&!(sourceEventReady(s)&&command&&confirmation?.enabled===true
                    &&confirmation.status==='NONE'&&confirmation.can_confirm===true&&a.fee===0&&a.adjustment===0)) {
                    review.append(E('p','alert alert-warning','Jornada d’origen · Només previsualització. Cal acreditar una matrícula individual pendent d’alta, sense aula oberta, amb edició i imports verificats i sense despeses ni ajustos.'));
                } else if(a.fee>0&&a.kept_at_destination>0) {
                    review.append(E('p','alert alert-warning','Només previsualització. El circuit fiscal no admet conservar part de l’excés al destí amb despeses. Torna a editar i tria «Vincular la reserva» per mantenir els diners al cobrament original.'));
                    if(!t.event&&d.choice==='KEEP') {
                        const link=button(reviewActions,'Previsualitza la reserva vinculada',()=>{
                            if(!current()||commanding||preparing||review.hidden||!review.contains(link))return;
                            link.disabled=true;
                            draftChanged();choice.value='LINK_HOLD'; partial.value='';
                            showEditor();
                            preview();
                        });
                    }
                } else if(t.event&&!(command&&confirmation?.enabled===true&&confirmation.status==='NONE'
                    &&confirmation.can_confirm===true&&Number.isInteger(a.paid)&&a.paid>=0&&a.fee===0&&a.adjustment===0
                    &&/^[a-f0-9]{64}$/.test(t.event_scope||''))) {
                    review.append(E('p','alert alert-warning','Jornada · Només previsualització. Cal una matrícula individual sense ajustos ni despeses, amb els pagaments verificats i la confirmació habilitada.'));
                } else if(command&&confirmation?.enabled===true&&confirmation.status==='NONE'&&confirmation.can_confirm===true) {
                    const feedback=E('p','cc-status');feedback.setAttribute('role','status');
                    const target={year:String(t.year),month:t.month,course:t.course};
                    review.append(E('p','','La confirmació desa la sol·licitud. Els efectes econòmics i acadèmics requereixen comprovacions del servidor.'));
                    const requiredFence=a.paid===0&&a.fee===0?'unpaid_fence':'paid_fence';
                    const missingFence=confirmation.execution_capabilities
                        ?confirmation.execution_capabilities[requiredFence]!==true
                        :confirmation.execution_provider_present===false;
                    const nativeDispatch=confirmation.execution_capabilities?.native_preparation_dispatch===true;
                    if(missingFence&&nativeDispatch) review.append(E('p','alert alert-info','La preparació es demana al SIF. Si falta una evidència, la sol·licitud queda pendent i es pot reprendre.'));
                    else if(confirmation.execution_runtime_present===false) review.append(E('p','alert alert-warning','El circuit privat d’execució no està disponible. La confirmació només desarà la sol·licitud.'));
                    else if(missingFence) review.append(E('p','alert alert-warning','Encara cal acreditar els bloquejos independents de PAY i SIF per executar el canvi.'));
                    if(a.fee>0) review.append(E('p','alert alert-warning','Les despeses estan desglossades en la sol·licitud. L’execució queda pendent de validar-ne la cobertura fiscal.'));
                    const confirm=button(reviewActions,'Confirma el canvi',()=>{
                        if(commanding||confirm.disabled||!current())return;
                        backToEdit.disabled=true;
                        const confirmed={...d,
                            ...(t.event?{event_scope:t.event_scope}:{}),
                            ...(s.original_context.event?{source_event_scope:s.original_context.event_scope}:{})};
                        submitCommand('confirm',{target,draft:confirmed},confirm,feedback);
                    },true);
                    review.append(feedback);
                } else {
                    const reasons={
                        PROGRESS_UNVERIFIED:'Cal verificar l’estat de la matrícula abans de confirmar.',
                        SOURCE_STATE:'L’estat de la matrícula no permet confirmar el canvi.',
                        GENERATED_CERTIFICATE:'El certificat generat impedeix iniciar un canvi.',
                        SOURCE_EVENT_QUOTE:'Jornada d’origen · Només previsualització.',
                        LINKED_PURCHASE:'Cal revisar la compra vinculada amb el gestor corresponent.',
                        REFUND_HANDOFF:'Cal autoritzar el traspàs des de Gestió de devolucions.',
                        INVALID_TOTAL:'Revisa l’import del curs i les despeses.',
                        FEE_EXCESS:'Cal reservar tot l’excés a l’origen quan hi ha despeses de gestió.',
                        ENVIRONMENT_NOT_SUPPORTED:'La confirmació transitòria només està disponible en l’entorn DEV.',
                        CONFIRMATION_DISABLED:'La confirmació transitòria no està habilitada en aquest entorn.',
                        WRITER_FENCE_UNAVAILABLE:'La protecció d’escriptura de WEB no està habilitada per al canvi de curs.',
                        WRITER_TRANSITION_UNVERIFIED:'No s’han pogut validar les condicions del mode transitori per al canvi de curs.',
                        WRITER_PROFILE_MISSING:'No s’ha pogut carregar la connexió WEB existent. Revisa la configuració privada d’INTRANET DEV.',
                        WRITER_PROFILE_USER_MISSING:'Falta l’usuari de la connexió WEB existent. Revisa la configuració privada d’INTRANET DEV.',
                        WRITER_PROFILE_PASSWORD_MISSING:'Falta la contrasenya de la connexió WEB existent. Revisa la configuració privada d’INTRANET DEV.',
                        WRITER_PROFILE_UNAVAILABLE:'No s’ha pogut validar la configuració de la connexió WEB existent per a Canvi de curs.',
                        WRITER_SESSION_UNAVAILABLE:'No s’ha pogut validar la connexió WEB existent o els permisos necessaris per a Canvi de curs.',
                        WRITER_CONNECT_UNAVAILABLE:'No s’ha pogut obrir la connexió WEB DEV amb el compte existent.',
                        WRITER_SESSION_IDENTITY:'La sessió WEB no correspon a la base de dades DEV o al compte WEB configurat.',
                        WRITER_SESSION_STATE:'La sessió WEB no és apta per a una transacció d’escriptura.',
                        WRITER_SESSION_PROBE:'No s’ha pogut comprovar la sessió SQL de WEB.',
                        WRITER_WEB_PERMISSION:'El compte WEB existent no té algun dels permisos necessaris sobre les matrícules o el diari de canvi de WEB.',
                        WRITER_NOTICE_PROFILE:'No s’ha pogut validar la connexió INTRANET DEV existent per al diari d’avisos.',
                        WRITER_NOTICE_CONNECT:'No s’ha pogut obrir la connexió INTRANET DEV existent.',
                        WRITER_NOTICE_SESSION:'No s’ha pogut qualificar la sessió INTRANET DEV del diari d’avisos.',
                        WRITER_NOTICE_PERMISSION:'El compte INTRANET existent no té algun dels permisos necessaris sobre el seu diari d’avisos.',
                        WRITER_WEB_SCHEMA:'Falta una taula o columna necessària del circuit de canvi a WEB DEV.',
                        WRITER_NOTICE_SCHEMA:'Falta la taula o alguna columna necessària del diari d’avisos a INTRANET DEV.',
                        WRITER_PROBE_UNSUPPORTED:'El servidor SQL no admet la comprovació de permisos necessària. Cal contrastar la compatibilitat de la versió.',
                        WRITER_WEB_PREFLIGHT:'No s’ha pogut comprovar una operació de matrícula o del diari de canvi a WEB DEV.',
                        WRITER_NOTICE_PREFLIGHT:'No s’ha pogut comprovar una operació del diari d’avisos d’INTRANET DEV.',
                        JOURNAL_READ_UNAVAILABLE:'No s’han pogut consultar les taules del diari de WEB.',
                        ENROLLMENT_STORAGE:'Cal verificar que la taula de matrícules estigui disponible i utilitzi InnoDB.',
                        CHANGE_JOURNAL:'Cal verificar la disponibilitat i el motor InnoDB del diari de canvis.',
                        REQUEST_JOURNAL:'Cal verificar la disponibilitat i el motor InnoDB del registre de sol·licituds.',
                        CANCELLATION_JOURNAL:'Cal verificar la disponibilitat i el motor InnoDB del diari de baixes.',
                        NOTICE_JOURNAL:confirmation?.notice_qualification_revision!=='9.32-uc071'
                            ? 'La connexió de Canvi de curs encara respon amb una versió PHP anterior a la de la pantalla. Cal carregar conjuntament el propietari d’avisos i el seu circuit de confirmació.'
                            : 'Cal verificar la disponibilitat i els permisos del diari d’avisos a la intranet.',
                        NOTICE_OWNER_RELEASE_MISMATCH:'La pantalla i els components PHP del diari d’avisos no corresponen a la mateixa versió. Cal completar l’actualització del circuit.',
                        NOTICE_WEB_CHECK:'No s’ha pogut verificar l’absència del diari antic d’avisos a WEB DEV amb el seu compte existent.',
                        NOTICE_WEB_SOURCE_ACTIVE:'Encara existeix la taula activa d’avisos a WEB DEV. Cal contrastar-la amb el diari d’INTRANET DEV i arxivar l’origen després de reconciliar-lo, per evitar correus duplicats.',
                        NOTICE_INTRA_CHECK:'No s’ha pogut qualificar l’esquema del diari d’avisos amb el compte INTRANET existent.',
                        NOTICE_INTRA_TABLE:'No s’ha localitzat la taula única del diari d’avisos a INTRANET DEV.',
                        NOTICE_INTRA_ENGINE:'El diari d’avisos d’INTRANET DEV ha de ser InnoDB per garantir el resguard del canvi.',
                        NOTICE_INTRA_READ:'El compte INTRANET existent no ha pogut llegir els camps del seu diari d’avisos.',
                        NOTICE_LOCK_CHECK:'El compte INTRANET existent no ha pogut verificar la lectura amb bloqueig del resguard d’avisos.',
                        WRITER_SQL_MODE:'No s’ha pogut verificar el mode SQL estricte de la connexió de WEB.',
                        WRITER_OR_JOURNAL_UNAVAILABLE:'No es pot verificar la connexió autoritzada o el diari del canvi. Consulta el suport abans de repetir-ho.',
                        REQUEST_STATE_UNAVAILABLE:'No es pot verificar l’estat de la sol·licitud original. Reobre el modal abans de continuar.'
                    };
                    const issues=Array.isArray(confirmation?.availability_issues)&&confirmation.availability_issues.length
                        ? confirmation.availability_issues.slice(0,2) : [confirmation];
                    const shown=new Set();
                    for(const issue of issues){
                        const why=reasons[issue?.availability_code]||
                            (confirmation?.enabled===true&&confirmation?.can_confirm===false?'Cal verificar les evidències econòmiques i de devolució abans de confirmar.':'La confirmació del canvi encara no està disponible.');
                        const probe=issue?.availability_probe;
                        const errno=issue?.availability_mysql_errno;
                        const ref=typeof probe==='string'&&/^(SESSION|UNPAID_[1-5]|PAID_[1-6]|REQUEST_INSERT|COMPLETE_1|NOTICE_(?:[12]|WEB_SOURCE|STORAGE|READ|LOCK|RELEASE))$/.test(probe)
                            ? ' Referència: UC071 · '+probe+(Number.isInteger(errno)&&errno>0&&errno<100000?' · '+errno:'')+'.':'';
                        if(!shown.has(why+ref)){review.append(E('p','alert alert-warning',why+ref));shown.add(why+ref);}
                    }
                    button(reviewActions,'Confirma el canvi · Pendent de validació',null,true).disabled=true;
                }
                review.append(reviewActions);
                editor.hidden=true;review.hidden=false;body.scrollTop=0;reviewHeading.focus();
            });
        }
    }
    root.PrismaCourseChange={mount};
}(window));

