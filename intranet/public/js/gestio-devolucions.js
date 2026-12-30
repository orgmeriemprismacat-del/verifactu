/* ISC License

Copyright (c) 2026 Lucide Icons and Contributors

Permission to use, copy, modify, and/or distribute this software for any
purpose with or without fee is hereby granted, provided that the above
copyright notice and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES
WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF
MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR
ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES
WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN
ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF
OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.

—-

The following Lucide icons are derived from the Feather project:

airplay, alert-circle, alert-octagon, alert-triangle, aperture, arrow-down-circle, arrow-down-left, arrow-down-right, arrow-down, arrow-left-circle, arrow-left, arrow-right-circle, arrow-right, arrow-up-circle, arrow-up-left, arrow-up-right, arrow-up, at-sign, calendar, cast, check, chevron-down, chevron-left, chevron-right, chevron-up, chevrons-down, chevrons-left, chevrons-right, chevrons-up, circle, clipboard, clock, code, columns, command, compass, corner-down-left, corner-down-right, corner-left-down, corner-left-up, corner-right-down, corner-right-up, corner-up-left, corner-up-right, crosshair, database, divide-circle, divide-square, dollar-sign, download, external-link, feather, frown, hash, headphones, help-circle, info, italic, key, layout, life-buoy, link-2, link, loader, lock, log-in, log-out, maximize, meh, minimize, minimize-2, minus-circle, minus-square, minus, monitor, moon, more-horizontal, more-vertical, move, music, navigation-2, navigation, octagon, pause-circle, percent, plus-circle, plus-square, plus, power, radio, rss, search, server, share, shopping-bag, sidebar, smartphone, smile, square, table-2, tablet, target, terminal, trash-2, trash, triangle, tv, type, upload, x-circle, x-octagon, x-square, x, zoom-in, zoom-out

The MIT ISC License (MIT) (for the icons listed above)

Copyright (c) 2013-present Cole Bemis

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
*/
'use strict';
(() => {
const glyph = {
  "Wallet": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1\"/><path d=\"M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4\"/></svg>",
  "Clock": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><path d=\"M12 6v6l4 2\"/></svg>",
  "Info": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><path d=\"M12 16v-4\"/><path d=\"M12 8h.01\"/></svg>",
  "CircleAlert": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><line x1=\"12\" x2=\"12\" y1=\"8\" y2=\"12\"/><line x1=\"12\" x2=\"12.01\" y1=\"16\" y2=\"16\"/></svg>",
  "Check": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M20 6 9 17l-5-5\"/></svg>",
  "History": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8\"/><path d=\"M3 3v5h5\"/><path d=\"M12 7v5l4 2\"/></svg>",
  "ClipboardList": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><rect width=\"8\" height=\"4\" x=\"8\" y=\"2\" rx=\"1\" ry=\"1\"/><path d=\"M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2\"/><path d=\"M12 11h4\"/><path d=\"M12 16h4\"/><path d=\"M8 11h.01\"/><path d=\"M8 16h.01\"/></svg>",
  "ReceiptText": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M13 16H8\"/><path d=\"M14 8H8\"/><path d=\"M16 12H8\"/><path d=\"M4 3a1 1 0 0 1 1-1 1.3 1.3 0 0 1 .7.2l.933.6a1.3 1.3 0 0 0 1.4 0l.934-.6a1.3 1.3 0 0 1 1.4 0l.933.6a1.3 1.3 0 0 0 1.4 0l.933-.6a1.3 1.3 0 0 1 1.4 0l.934.6a1.3 1.3 0 0 0 1.4 0l.933-.6A1.3 1.3 0 0 1 19 2a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1 1.3 1.3 0 0 1-.7-.2l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.934.6a1.3 1.3 0 0 1-1.4 0l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-1.4 0l-.934-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-.7.2 1 1 0 0 1-1-1z\"/></svg>",
  "CreditCard": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><rect width=\"20\" height=\"14\" x=\"2\" y=\"5\" rx=\"2\"/><line x1=\"2\" x2=\"22\" y1=\"10\" y2=\"10\"/></svg>",
  "ArrowLeftRight": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M8 3 4 7l4 4\"/><path d=\"M4 7h16\"/><path d=\"m16 21 4-4-4-4\"/><path d=\"M20 17H4\"/></svg>",
  "FileText": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z\"/><path d=\"M14 2v5a1 1 0 0 0 1 1h5\"/><path d=\"M10 9H8\"/><path d=\"M16 13H8\"/><path d=\"M16 17H8\"/></svg>"
};
const $ = id => document.getElementById(id);
const esc = v => String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
const currency = new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'});
const eur = n => currency.format(n/100);
const norm = v => v.normalize('NFD').toLowerCase().replace(/[^a-z0-9]/g,'');
const madridDay = () => new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Madrid',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
const projectionLabels=Object.assign(Object.create(null),{PENDING:'Projecció WEB pendent de confirmació',REVIEW:'Projecció WEB pendent de revisió',ACKNOWLEDGED:'Projecció WEB confirmada'});
const labels = ['Pendents de retornar','En tramitació','Pendents de decidir','Incidències',
    'Completades','Decisions resoltes','Expedients oberts','Total pendent de retornar'];
const groups = new Map([['AUTHORIZED',0],['IN_PROGRESS',1],['PARTIAL',1],['DECISION_REQUIRED',2],
    ['REQUESTED',2],['FISCAL_REVIEW',2],['ENTITLEMENT_REVIEW',2],['REVIEW',3],['COMPLETED',4],['CANCELLED',5]]);
const names = {AUTHORIZED:'Pendent de retornar',IN_PROGRESS:'En tramitació',PARTIAL:'Retorn parcial',
    DECISION_REQUIRED:'Pendent de decidir',FISCAL_REVIEW:'Revisió fiscal pendent',ENTITLEMENT_REVIEW:'REGAL · Pendent de decidir',REQUESTED:'Pendent d’autorització',REVIEW:'Incidència',
    COMPLETED:'✓ Completada',CANCELLED:'Resolució sense nou retorn'};
const pictures = ['Wallet','Clock','Info','CircleAlert','Check','History','ClipboardList','Wallet'];
const seen = new Set();
function check(ok) { if (!ok) throw new Error('Invalid inbox projection'); }
// The stored course identity is historical: ANY + CURS + MES (CUR-002).
// For mass cancellations the case also carries the explicit ANY:MES:CURS key.
// Never derive an edition from the refund date or the current enrolment.
function courseEdition(c) {
    if (typeof c.cancelled_edition==='string' && c.cancelled_edition!=='') {
        const m=/^(20[0-9]{2}):(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/.exec(c.cancelled_edition);
        return m && m[0]===c.cancelled_edition ? m[2]+'/'+m[1] : '';
    }
    const m=/^([1-9][0-9]{3})[A-Za-z0-9_-]{1,50}(0[1-9]|1[0-2])$/.exec(c.course_code);
    return m && m[0]===c.course_code ? m[2]+'/'+m[1] : '';
}
function courseDisplayName(c) {
    const name=typeof c.course_display_name==='string'?c.course_display_name.trim():'';
    const stored=typeof c.course==='string'?c.course.trim():'';
    const code=typeof c.course_code==='string'?c.course_code.trim():'';
    return name&&name.toUpperCase()!==code.toUpperCase()?name:
        stored&&(stored.toUpperCase()!==code.toUpperCase()||!/^\d{4}[A-Za-z0-9_-]+(?:0[1-9]|1[0-2])$/.test(code))?stored:'Nom del curs no disponible';
}
function project(c) {
    check(groups.has(c.state) && typeof c.case_id==='string' && c.case_id && !seen.has(c.case_id));
    seen.add(c.case_id);
    for (const k of ['reference','student','dni','course','course_code','origin']) check(typeof c[k]==='string');
    check(Array.isArray(c.invoices) && Array.isArray(c.history) && Array.isArray(c.charges));
    for (const f of c.invoices) check(typeof f.number==='string' && typeof f.type==='string' && Number.isSafeInteger(f.cents));
    for (const h of c.history) check([h.date,h.actor,h.event].every(v=>typeof v==='string'));
    for (const p of c.charges) check([p.reference,p.method,p.owner].every(v=>typeof v==='string') && Number.isSafeInteger(p.cents) && p.cents>0);
    const {requested_cents:r,authorized_cents:a,confirmed_cents:f,reserved_cents:b}=c;
    if((c.usoc_entity_account===true||c.uc004_entity_account===true)) check(['REVIEW','FISCAL_REVIEW','AUTHORIZED','PARTIAL','COMPLETED','CANCELLED'].includes(c.state)&&c.manage===false&&c.decide===false);
    if(c.unallocated_receipt===true) check(((c.state==='REVIEW' && r>0) || (c.state==='FISCAL_REVIEW' && r===0 && c.allocation_status==='QUARANTINE_REVIEW') || (c.state==='CANCELLED' && r===0 && ['HANDED_OFF','CUSTODY_RESOLVED','CUSTODY_RETURNED','CUSTODY_BALANCE_SETTLED'].includes(c.allocation_status))) && a===0 && f===0 && b===0 && c.manage===false && c.decide===false);
    if(['CUSTODY_OPEN','CUSTODY_BALANCE_SETTLED'].includes(c.allocation_status)) check(c.unallocated_receipt===true && Number.isSafeInteger(c.custody_balance_cents) && Number.isSafeInteger(c.custody_returned_cents) && c.custody_balance_cents>=0 && c.custody_returned_cents>=0 && c.custody_balance_cents+c.custody_returned_cents>0 && c.custody_balance_cents+c.custody_returned_cents<=999999999999 && r===c.custody_balance_cents && (c.state==='REVIEW'?r>0&&c.allocation_status==='CUSTODY_OPEN':c.state==='CANCELLED'&&r===0&&c.allocation_status==='CUSTODY_BALANCE_SETTLED'));
    if(c.allocation_status==='CUSTODY_RETURNED') check(c.unallocated_receipt===true && c.state==='CANCELLED' && Number.isSafeInteger(c.custody_returned_cents) && c.custody_returned_cents>0 && c.custody_returned_cents<=999999999999);
    check([r,a,f,b,c.age_days].every(v=>Number.isSafeInteger(v)&&v>=0&&v<=999999999999));
    // Missing or invalid acknowledgement is a review, not a closed case.
    const projection_status=f>0?(Object.hasOwn(projectionLabels,c.projection_status)?c.projection_status:'REVIEW'):undefined;
    const transfer=Object.hasOwn(c,'transferred_cents')||['TRANSFER_PROJECTION_PENDING','TRANSFERRED'].includes(c.resolution);
    const retained=c.retained_decision_cents??0;
    const transferAmountValid=transfer && Number.isSafeInteger(retained) && retained>=0 && Number.isSafeInteger(c.transferred_cents) && c.transferred_cents>0 &&
        c.transferred_cents+f+b+retained===r &&
        (c.resolution==='TRANSFERRED'?a===f&&!b:c.resolution==='TRANSFER_PROJECTION_PENDING'?a===f&&c.state==='REVIEW':a-f<=b);
    const transfer_projection_status=transfer?(transferAmountValid && Object.hasOwn(projectionLabels,c.transfer_projection_status)?
        c.transfer_projection_status:'REVIEW'):undefined;
    const g=c.unallocated_receipt===true && c.allocation_status==='QUARANTINE_REVIEW'?3:transfer && (c.resolution==='TRANSFER_PROJECTION_PENDING'||transfer_projection_status!=='ACKNOWLEDGED')
        ? (transfer_projection_status==='REVIEW'?3:1)
        : c.state==='COMPLETED' && projection_status!=='ACKNOWLEDGED'
            ? (projection_status==='PENDING'?1:3) : groups.get(c.state), due=a-f;
    check(r>=a && due>=0);
    check(({AUTHORIZED:due>0&&!f&&b>=due&&b<=r,IN_PROGRESS:due>0&&!f&&b>=due&&b<=r,
        PARTIAL:f>0&&due>0&&b>=due&&b<=r-f,REQUESTED:r>0&&!a&&!b,DECISION_REQUIRED:!due&&b>0&&(!f||b<=r-f),
        FISCAL_REVIEW:!r&&!a&&!f&&!b,ENTITLEMENT_REVIEW:!r&&!a&&!f&&!b,REVIEW:b>=due&&(r>0||b>0),COMPLETED:a>0&&!due&&!b,CANCELLED:!a&&!f&&!b})[c.state]);
    // A partial authorization or a review may hold more than the authorized obligation.
    // Never count the same cents in both indicators.
    const undecided = c.state==='REQUESTED' ? r : b-due;
    const value = g===2 ? undecided : g===4 ? f : g===5 ? r : due;
    const edition=courseEdition(c);
    const search = [c.student,c.course,c.course_code,courseDisplayName(c),c.dni,c.reference,c.cancelled_edition||'',edition,
        ...c.invoices.map(i=>i.number),...c.charges.map(p=>p.reference)].map(norm);
    return {...c,edition,projection_status,transfer_projection_status,transferAmountValid,g,due,value,undecided,search};
}
const source = JSON.parse($('cases').textContent);
if (!Array.isArray(source)) return;
let cases;
try { cases=source.map(project); } catch {
    // Do not show incomplete counters or make economic actions available on
    // an inconsistent projection. Distinguish it from a transport failure.
    $('status').textContent='La cua conté una projecció inconsistent. No es mostren imports parcials ni es poden tramitar expedients fins a revisar la càrrega.';
    return;
}
let page=6, offset=0, lastFilter=null;
const group = i => cases.filter(c=>i===6 ? c.g<4 : i===7 ? [0,1,3].includes(c.g)&&c.due>0 :
    i===2 ? c.g===2 || (c.g<4 && c.undecided>0) : c.g===i);
// FISCAL_REVIEW stores zero deliberately: it confers no monetary right.
// Distinguish an amount not yet determined from a decision to return zero.
const unresolvedFiscalAmount = c => c.state==='FISCAL_REVIEW' && c.unallocated_receipt!==true &&
    c.usoc_entity_account!==true && c.uc004_entity_account!==true;
const amountFor = (c,i) => i===2 ? c.undecided : i===7 ? c.due : i===6 ? c.due+c.undecided : c.value;
const caseAmountLabel = (c,n) => unresolvedFiscalAmount(c)?'Pendent de revisió':eur(n);
const sum = (list,i) => list.reduce((n,c)=>n+amountFor(c,i),0);
// A new economic decision after a settled tranche requires the shared WEB ACK.
const canDecide = c => c.decide===true && c.state==='DECISION_REQUIRED' && c.resolution!=='CHANGE_PENDING' &&
    (!Object.hasOwn(c,'transferred_cents')||c.transfer_projection_status==='ACKNOWLEDGED') &&
    (c.confirmed_cents===0 || c.projection_status==='ACKNOWLEDGED');
function choice(i,card) {
    const list=group(i);
    const value=eur(sum(list,i));
    const title=card ? (i===7?'Pendent de retornar':'Pendent de decidir') : labels[i];
    const unresolved=list.filter(unresolvedFiscalAmount).length;
    return '<button data-page="'+i+'" aria-pressed="'+(page===i)+'" class="state'+i+(card?' refund-summary-card':'')+
        (page===i?' active':'')+'"><span class="icon">'+glyph[pictures[i]]+'</span><div>'+title+
        (card?'<b>'+value+'</b><small>'+list.length+(list.length===1?' expedient · ':' expedients · ')+(i===7?'Inclou tramitació i incidències':'Inclou reserves per decidir')+(unresolved?' · '+unresolved+' en revisió fiscal'+' sense import acreditat':'')+'</small>':'<small>'+value+'</small>')+
        '</div>'+(card?'':'<b>'+list.length+'</b>')+'</button>';
}
const changeOptionLabel = c => c.change_discount_percent===25?'Oferta exclusiva (25%)':
    c.change_discount_percent===0?'Canvi normal':'Opció encara no registrada';
const canSettle=c=>c.state!=='COMPLETED' && c.g<2 && c.due>0 &&
    (c.confirmed_cents===0 || c.projection_status==='ACKNOWLEDGED');
const returnStage=c=>['AUTHORIZED','IN_PROGRESS','PARTIAL'].includes(c.state)&&c.due>0
    &&c.unallocated_receipt!==true&&c.usoc_entity_account!==true&&c.uc004_entity_account!==true;
const specialistCase=c=>c.usoc_entity_account===true||c.uc004_entity_account===true;
const badge = c => '<span class="tag state'+c.g+'">'+((c.usoc_entity_account===true||c.uc004_entity_account===true)?(c.uc004_entity_account===true?'Línia lliure · ':'Quota entitat USOC · ')+(c.resolution==='ENTITY_NO_RETURN'?'Sense retorn':names[c.state]):c.unallocated_receipt===true?(c.allocation_status==='QUARANTINE_REVIEW'?(Number.isSafeInteger(c.reported_excess_cents)&&c.reported_excess_cents>0?'Excés · quarantena':'Rebut en quarantena'):c.allocation_status==='CUSTODY_OPEN'?'Saldo en custòdia':c.allocation_status==='CUSTODY_BALANCE_SETTLED'?'Custòdia retornada':c.allocation_status==='CUSTODY_RETURNED'?'Retorn bancari conciliat':c.allocation_status==='CUSTODY_RESOLVED'?'Conciliació acreditada':c.allocation_status==='HANDED_OFF'?'Derivat al circuit econòmic':c.allocation_status==='ASSIGNED_REVIEW'?'Assignat · revisió':'Sense assignar'):c.resolution==='RETAINED'?'Conservat a origen':c.resolution==='CHANGE_PENDING'?'Canvi de curs pendent':c.resolution==='TRANSFER_PROJECTION_PENDING'?'Traspàs pendent de tancar':c.resolution==='TRANSFERRED'?(c.transfer_projection_status==='ACKNOWLEDGED'?'Traspàs conciliat':'Traspàs pendent de revisar'):c.state==='COMPLETED'&&c.g!==4?'Retorn registrat':names[c.state])+'</span>';
function draw() {
    $('cards').innerHTML=choice(7,true)+choice(2,true);
    $('menu').innerHTML=[6,0,1,2,3,4,5].map(i=>(i===4?'<hr>':'')+choice(i,false)).join('');
    $('heading').textContent=labels[page];
    const q=norm($('q').value), terms=$('q').value.trim().split(/\s+/).map(norm).filter(Boolean),
        origin=$('originFilter').value, all=group(page);
    const list=all.filter(c=>(!origin||origin===c.origin)&&(c.search.some(v=>v.includes(q))
        || (terms.length>0&&terms.every(term=>c.search.some(v=>v.includes(term))))));
    list.sort((a,b)=>[b.age_days-a.age_days,a.age_days-b.age_days,amountFor(b,page)-amountFor(a,page)][ $('sort').selectedIndex ]);
    const consultationOnly=c=>c.g<4&&(!editable||(!specialistCase(c)?c.manage!==true&&c.decide!==true:(c.entity_terminal_available!==true||(['AUTHORIZED','PARTIAL'].includes(c.state)&&$('inbox').dataset.register!=='1'))));
    const readOnly=list.filter(consultationOnly).length;
    $('count').textContent=list.length+' de '+all.length+' expedients'+(readOnly?' · '+readOnly+' només consulta':'');
    $('amount').textContent=page===4?'Retornat':page===5?'Import del cas':'Pendent';
    const filter=JSON.stringify([page,q,terms,origin,$('sort').selectedIndex]);
    if(filter!==lastFilter||offset>=list.length){offset=0;lastFilter=filter;}
    const size=25;
    $('rows').innerHTML=list.slice(offset,offset+size).map(c=>`<tr data-row="${cases.indexOf(c)}"><td><button class="link">${esc(c.student)}</button>
        <small>${esc(courseDisplayName(c)==='Nom del curs no disponible'?c.course_code:courseDisplayName(c)+(c.course_code?' · '+c.course_code:''))}</small><small>Edició: ${esc(c.edition||'No disponible')}</small><small>${esc(c.reference)} · ${esc(c.origin)}</small></td>
        <td>${badge(c)}${c.confirmed_cents>0&&c.g!==4?'<small>'+eur(c.confirmed_cents)+' retornats</small>':''}
        ${c.g<4&&c.g!==2&&c.undecided>0?'<small>'+eur(c.undecided)+' reservats per decidir</small>':''}
        ${c.unallocated_receipt===true?(c.allocation_status==='CUSTODY_OPEN'?'<small>Saldo custodiat: '+eur(c.custody_balance_cents)+' · no disponible</small>':c.allocation_status==='QUARANTINE_REVIEW'?(Number.isSafeInteger(c.reported_excess_cents)&&c.reported_excess_cents>0?'<small>Sobreimport bancari: '+eur(c.reported_excess_cents)+' · pendent de validar</small>':'<small>Custòdia · import no disponible</small>'):['HANDED_OFF','CUSTODY_RESOLVED','CUSTODY_RETURNED','CUSTODY_BALANCE_SETTLED'].includes(c.allocation_status)?'':'<small>Cobrat: '+eur(c.requested_cents)+' · no reservat</small>'):''}
        ${c.fiscal_status==='PENDING_REVIEW'&&c.state!=='FISCAL_REVIEW'?'<small>Revisió fiscal pendent</small>':''}
        ${consultationOnly(c)?'<small>Només consulta</small>':''}
        ${projectionLabels[c.projection_status]&&c.projection_status!=='ACKNOWLEDGED'?'<small>'+projectionLabels[c.projection_status]+'</small>':''}</td>
        <td>${c.age_days} ${c.age_days===1?'dia':'dies'}</td><td><b>${caseAmountLabel(c,amountFor(c,page))}</b>　›</td></tr>`).join('');
    const unresolved=list.filter(unresolvedFiscalAmount).length;
    $('foot').textContent=!list.length?'Cap coincidència.':(page===6?'Les decisions pendents encara no autoritzen cap retorn.':'Total de la selecció · '+eur(sum(list,page)))+
        (unresolved?' Els expedients en revisió fiscal no s’inclouen en l’import fins que s’acrediti.':'');
    if(list.length>size){
        const nav=document.createElement('div');
        nav.className='row right';
        for(const [caption,dir] of [['Anterior',-1],['Següent',1]]){
            const button=document.createElement('button');
            button.textContent=caption;
            const next=offset+dir*size;
            button.disabled=next<0||next>=list.length;
            button.onclick=()=>{offset=next;draw();$('heading').scrollIntoView({block:'nearest'});};
            nav.append(button);
            if(dir<0) nav.append((offset+1)+'–'+Math.min(offset+size,list.length)+' de '+list.length);
        }
        $('foot').append(nav);
    }
}
// Guard the entire modal, not only the active panel: a delayed response must
// never update a different case opened via Escape, close or a notification.
let activeRequest=null;
const staleCases=new Set();
function beginCaseRequest(c) {
    if(activeRequest!==null||staleCases.has(c.case_id)) return null;
    const controls=Array.from($('modal').querySelectorAll('input, button, select, textarea'))
        .filter(el=>!el.disabled);
    controls.forEach(el=>el.disabled=true);
    activeRequest={controls,caseId:c.case_id};
    return activeRequest;
}
function finishCaseConsultation(control) {
    if(!control.isConnected) return;
    if(activeRequest===null) control.disabled=false;
    // This read started while the control was authorized. If a case request
    // started before the response, let its finalizer restore this control.
    else if(!activeRequest.controls.includes(control)) activeRequest.controls.push(control);
}
function endCaseRequest(request,retry) {
    if(activeRequest!==request) return;
    activeRequest=null;
    if(retry) request.controls.forEach(el=>el.disabled=false);
    else {
        // The outcome may be uncertain. Keep mutation controls locked until
        // reload, even after reopening; allow consultation of the history.
        staleCases.add(request.caseId);
        // An uncertain write must not shut off authorized document consultation.
        // Restore only the read controls that were enabled before the request.
        // Never restore another economic action or an unavailable document.
        request.controls.filter(el=>el.isConnected&&el.matches('[data-invoice-row], [data-proof], #caseInvoicePdf'))
            .forEach(el=>el.disabled=false);
        $('close').disabled=false;
        if($('barBack')) $('barBack').disabled=false;
        if($('barClose')) $('barClose').disabled=false;
        $('tabs').querySelectorAll('button').forEach(button=>button.disabled=false);
    }
}
const canLink=c=>editable && !staleCases.has(c.case_id) && Number.isSafeInteger(c.version)
    && c.version>0 && c.version<=4294967295 && $('inbox').dataset.reconcile==='1' && c.manage===true && returnStage(c) && canSettle(c) && c.charges.length>0;
// SIF stores REDSYS, while some older display snapshots used Redsys.
const isRedsysCharge = p => typeof p.method==='string' && p.method.trim().toUpperCase()==='REDSYS';
function receiptBlockReason(c) {
    if(!editable) return 'La sessió només té accés de consulta.';
    if(c.manage!==true) return 'Aquest expedient és només de consulta. No permet registrar un retorn.';
    if(staleCases.has(c.case_id)||!Number.isSafeInteger(c.version)||c.version<1||c.version>4294967295)
        return 'Actualitza l’expedient abans de tornar a tramitar el retorn.';
    if(c.confirmed_cents>0&&c.projection_status!=='ACKNOWLEDGED') return 'Cal confirmar la projecció WEB del retorn anterior des de l’historial.';
    if($('inbox').dataset.reconcile!=='1') return 'La verificació privada de justificants no està habilitada.';
    return 'Cal un cobrament original i un retorn pendent acreditables.';
}
function workflowAccessNotice(c) {
    if(c.unallocated_receipt===true || c.usoc_entity_account===true || c.uc004_entity_account===true) return '';
    if((!editable||(c.manage!==true&&c.decide!==true)||(c.state==='DECISION_REQUIRED'&&c.decide!==true))&&!returnStage(c)&&c.g<4)
        return '<p class="case-access" role="status">'+(!editable?'La sessió només té accés de consulta.':'No es poden registrar decisions en aquest expedient amb els permisos actuals.')+'</p>';
    return '';
}
function payment(c) {
    const charges=c.charges.map(p=>'<div class="line">'+esc(p.method)+' · '+esc(p.reference)+(p.date?' · '+esc(p.date):'')+' · '+esc(p.owner)+' · '+eur(p.cents)+'</div>').join('');
    const context='<h3>Cobrament original</h3>'+(charges||'Atribució pendent de revisió')+
        '<div class="hint">'+(unresolvedFiscalAmount(c)?'Sense reserva acreditada · pendent de revisió':'Import reservat · '+eur(c.reserved_cents))+'</div>'+
        (c.undecided>0&&c.state!=='REQUESTED'?'<div class="hint">Pendent de decidir · '+eur(c.undecided)+' (es manté reservat)</div>':'');
    if((c.usoc_entity_account===true||c.uc004_entity_account===true)) return charges+'<p class="hint">Compte fiscal de l’entitat, independent de la matrícula. Autoritzat: '+eur(c.authorized_cents)+' · Retorn acreditat: '+eur(c.confirmed_cents)+' · Pendent: '+eur(c.due)+'. No és saldo ni reserva de l’alumne.</p><div id="entityWorkflow"></div>';
    if(c.unallocated_receipt===true) return context+(c.allocation_status==='QUARANTINE_REVIEW'?'<p class="hint">El rebut està en quarantena. No acredita cap import disponible ni permet una devolució.</p>':c.allocation_status==='CUSTODY_OPEN'?'<p class="hint">Saldo bancari en custòdia: '+eur(c.custody_balance_cents)+' · Retorn ja acreditat: '+eur(c.custody_returned_cents)+'. No és saldo disponible per a matrícula o retorn des de la intranet.</p>':c.allocation_status==='CUSTODY_BALANCE_SETTLED'?'<p class="hint">Custòdia retornada i conciliada: '+eur(c.custody_returned_cents)+'.</p>':c.allocation_status==='CUSTODY_RETURNED'?'<p class="hint">Retorn bancari íntegre ja executat i acreditat: '+eur(c.custody_returned_cents)+'. No hi ha saldo disponible.</p>':c.allocation_status==='CUSTODY_RESOLVED'?'<p class="hint">Conciliació acreditada per les fonts independents. No s’ha executat cap retorn des d’aquest expedient.</p>':c.allocation_status==='HANDED_OFF'?'<p class="hint">Revisió de custòdia derivada al propietari econòmic. No s’ha executat cap retorn des d’aquest expedient.</p>':c.allocation_status==='ASSIGNED_REVIEW'?'<p class="hint">Assignació confirmada a SIF. Queda pendent verificar la disposició econòmica; aquest expedient no autoritza cap retorn.</p>':'<p class="hint">El banc ha acreditat el cobrament, però SIF encara no l’ha assignat. No hi ha cap import autoritzat o disponible per retornar. Cal conciliar-ne la titularitat i l’aplicació fiscal.</p>');
    if (!returnStage(c)) return '<div class="case-context">'+context+'</div>';
    const receiptEnabled=canLink(c);
    return `${receiptEnabled?'':'<p class="case-access" role="status">'+esc(receiptBlockReason(c))+'</p>'}
        <div id="returnForm" class="cols"><div><div class="panel"><h3>${glyph.Wallet}Import retornat</h3>
        <div class="choose"><button id="total" ${receiptEnabled?'':'disabled aria-pressed="true"'}>Total pendent</button><button id="partial" ${receiptEnabled?'':'disabled'}>Parcial</button></div>
        <div class="pair"><label>Import d’aquest expedient (€)<input id="value" inputmode="decimal" ${receiptEnabled?'':'disabled value="'+(c.due/100).toFixed(2)+'"'}></label>
        <label>Data del retorn<input id="returnDay" type="date" max="${madridDay()}" ${receiptEnabled?'':'disabled'}></label></div><p id="balance" class="hint" role="status"></p></div>
        <div class="panel"><h3>${glyph.CreditCard}Com s’ha fet el retorn?</h3>
        <div class="choose"><button id="redsys" ${receiptEnabled?'':'disabled'}>TPV (Redsys)</button><button id="bank" ${receiptEnabled?'':'disabled'}>Transferència</button></div>
        <div id="method">${receiptEnabled?'':'<label>Referència del retorn<input id="returnRef" disabled></label>'}</div></div></div><div><div class="panel"><h3>${glyph.FileText}Justificant del retorn</h3>
        ${canLink(c)&&$('inbox').dataset.register==='1'?`<label>Operació<select id="receiptMode">
            <option value="link">Vincular un retorn ja registrat al SIF</option>
            <option value="register">Registrar un retorn ja efectuat</option></select></label>
            <p id="registrationFields" class="hint" hidden>Només es registrarà un retorn ja efectuat i identificat a partir del justificant.</p>`:''}
        <div class="drop" id="drop">${receiptEnabled?`<div class="drop-title">Arrossega el justificant aquí</div><small>PDF, JPG o PNG · màxim 4 MiB</small>
        <input id="proof" type="file" accept="image/png,image/jpeg,application/pdf" aria-label="Justificant">
        <label for="proof" class="file-select">Seleccionar fitxer</label>
        <b id="attached"></b><button id="removeProof" hidden>Treure</button>`:'<div class="drop-title">Justificant del retorn</div><small>PDF, JPG o PNG · màxim 4 MiB</small><button type="button" disabled>Seleccionar fitxer</button>'}</div>
        <p id="proofStatus" class="hint" role="status"></p></div>
        ${receiptEnabled?'<div class="panel"><label>Observacions (opcional)<textarea id="returnObservation" maxlength="300" rows="2"></textarea></label></div>':''}
        <div class="panel">${context}</div></div></div><section id="returnReview" class="return-review" aria-label="Revisió del retorn" hidden></section>`;
}
function bindReceipt(c) {
    if (!$('proof')) return;
    const field=$('proof'), msg=$('proofStatus'), submit=$('reviewReturn'), region=$('returnForm');
    let file=null, approval='', issued=0, busy=false, proposal=null, previewOnly=false;
    const registering=()=>$('receiptMode')?.value==='register';
    if($('receiptMode')) $('receiptMode').onchange=()=>{
        $('registrationFields').hidden=!registering();
        reset();
    };
    function readReturn(){
        const parts=/^([0-9]{1,10})(?:[,.]([0-9]{1,2}))?$/.exec($('value').value.trim());
        const cents=parts? Number(parts[1])*100+Number((parts[2]||'').padEnd(2,'0')):0;
        const reference=$('returnRef').value.trim(), date=$('returnDay').value;
        const method=$('bank').getAttribute('aria-pressed')==='true'?'TRANSFERENCIA':'REDSYS';
        if(!date||!$('returnDay').validity.valid||date>madridDay()||!reference||reference.length>120
            || !Number.isSafeInteger(cents)||cents<1||($('value').readOnly?cents!==c.due:cents>=c.due)
            ||(method==='REDSYS'&&c.direct_receipt_return===true&&c.original_tpv_available!==true)
            ||(method==='REDSYS'&&($('redsys').disabled||!c.charges.some(isRedsysCharge)))) return null;
        const observation=($('returnObservation')?.value??'').replace(/[\r\n\t]+/g,' ').trim();
        if(observation.length>300||/[\x00-\x1f\x7f]/.test(observation))return null;
        return {cents,reference,date,method,observation};
    }
    const reviewPanel=$('returnReview'), modify=$('modifyReturn');
    function reviewMode(review, data, detail=''){
        if(!reviewPanel||!modify) return;
        region.hidden=true; reviewPanel.hidden=false; modify.hidden=false;
        $('barActions').hidden=true;
        const rows=[['Expedient',c.reference],['Import retornat',eur(data.cents)],
            ['Mètode',data.method==='REDSYS'?'TPV (Redsys)':'Transferència'],
            ['Beneficiari verificat',review.beneficiary],['Data',data.date],['Referència',data.reference],
            ['Justificant',file.name],['Romanent pendent',eur(review.remaining)],...(data.observation?[['Observacions',data.observation]]:[])];
        reviewPanel.innerHTML='<h3>Revisa el retorn abans de confirmar</h3><div class="review-grid">'+rows.map(([k,v])=>'<div><small>'+esc(k)+'</small><b>'+esc(v)+'</b></div>').join('')+'</div>'+
            (detail?'<p class="hint">'+esc(detail)+'</p>':'')+'<p class="hint">'+(previewOnly?'Només consulta: es conserva la reserva existent.':'El retorn ja s’ha efectuat. La confirmació no executa cap operació bancària.')+'</p><p id="returnReviewStatus" role="status"></p>';
        reviewPanel.scrollIntoView?.({block:'nearest'});
    }
    const syncSubmit=()=>{submit.disabled=busy||previewOnly||!file||!readReturn();};
    const reset=()=>{
        approval='';proposal=null;previewOnly=false;
        msg.textContent='';
        if(reviewPanel){reviewPanel.hidden=true;reviewPanel.textContent='';region.hidden=false;}
        if(modify)modify.hidden=true;
        if($('barActions'))$('barActions').hidden=false;
        submit.textContent='Revisar el retorn';
        syncSubmit();
    };
    if(modify)modify.onclick=()=>{if(!busy&&!staleCases.has(c.case_id))reset();};
    function choose(f){
        file=null;
        if(f && f.size>0 && f.size<=4194304 && ['image/jpeg','image/png','application/pdf'].includes(f.type)) file=f;
        $('attached').textContent=file?file.name:'';
        $('removeProof').hidden=!file;
        reset();
        if(f&&!file) msg.textContent='Selecciona un PDF, JPG o PNG de fins a 4 MiB.';
    }
    field.onchange=()=>{if(!busy&&field.files.length) choose(field.files[0]);field.value='';};
    $('removeProof').onclick=()=>choose(null);
    const drop=$('drop');
    drop.ondragover=e=>e.preventDefault();
    drop.ondrop=e=>{e.preventDefault();if(!busy)choose(e.dataTransfer.files[0]);};
    region.addEventListener('input',e=>{if(e.target!==field)reset();});
    region.addEventListener('change',e=>{if(e.target!==field&&e.target.id!=='receiptMode')reset();});
    // A repeat click on an already selected option changes nothing. A genuine
    // change of amount mode or payment method invalidates the reviewed proof.
    const choiceState=()=>[!!$('value').readOnly,$('bank').getAttribute('aria-pressed')].join(':');
    let previousChoice=choiceState();
    region.addEventListener('click',e=>{
        if(!e.target.closest('.choose button')) return;
        const next=choiceState();
        if(next!==previousChoice){previousChoice=next;reset();}
    });
    submit.onclick=async()=>{
        if(!file||busy||previewOnly) return;
        const data=readReturn();
        if(!data){msg.textContent='Revisa la data, la referència del retorn i l’import.';return;}
        const {cents,reference,date,method}=data;
        const applying=Boolean(approval), initial=registering();
        const body=new FormData();
        const fields={case_id:c.case_id,version:c.version,method,cents,reference,date,approval,issued,
            action:applying?'link_receipt':'review_receipt'};
        if(data.observation)fields.observation=data.observation;
        if(initial){
            fields.action=applying?'confirm_registration':'preview_registration';
            if(applying) Object.assign(fields,proposal);
        }
        for(const [key,v] of Object.entries(fields)) body.append(key,String(v));
        body.append('proof',file,'justificant');
        const request=beginCaseRequest(c);
        if(!request) return;
        busy=true;
        let retry=true;
        try{
            const res=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{'X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},body});
            if(!res.ok) throw refundResponseError(res);
            const review=await res.json();
            if(initial && review.link_required===true){
                $('receiptMode').value='link';
                $('receiptMode').onchange();
                msg.textContent=$('recoverGap')?'Aquest expedient té un retorn registrat al SIF pendent de vincular. Recupera’l des de l’historial sense repetir el retorn.':'Aquest expedient té un retorn registrat al SIF pendent de vincular. Comprova el justificant d’aquell retorn abans de continuar.';
                return;
            }
            if(!applying && review.preview_only===true){
                if(review.remaining!==c.due-cents || typeof review.beneficiary!=='string') throw Error();
                previewOnly=true;
                msg.textContent='Justificant verificat · '+review.beneficiary+' · '+eur(cents)+
                    (initial?'. El registre està pendent de la comprovació conjunta amb WEB. La reserva es manté i no s’ha registrat cap retorn.':'. La vinculació està pendent de la comprovació conjunta amb WEB. La reserva es manté; no s’ha registrat cap retorn nou.');
                reviewMode(review,data,msg.textContent);
                submit.textContent='Només consulta';
                return;
            }
            if(applying){
                if(initial ? review.registered!==true :
                    (!Number.isSafeInteger(review.remaining)||review.remaining<0||review.remaining>c.due-cents
                    ||typeof review.beneficiary!=='string')) throw new Error();
                retry=false;location.reload();return;
            }
            if(!/^[a-f0-9]{64}$/.test(review.approval)||review.remaining!==c.due-cents
                ||!Number.isSafeInteger(review.issued)||review.issued<=0||typeof review.beneficiary!=='string'||!review.beneficiary.trim()) throw new Error();
            if(initial){
                if(![review.registration,review.preview_hash].every(v=>/^[a-f0-9]{64}$/.test(v)))throw Error();
                proposal={registration:review.registration,preview_hash:review.preview_hash};
            }
            const otherMembers=review.other_member_refund_cents??0;
            const otherCents=(review.entity_refund_cents??0)+otherMembers;
            const joint=review.receipt_total_cents===undefined?'':(
                Number.isSafeInteger(review.entity_refund_cents)&&review.entity_refund_cents>=0
                &&Number.isSafeInteger(otherMembers)&&otherMembers>=0&&otherCents>0
                &&review.receipt_total_cents===cents+otherCents
                ?' · Rebut conjunt: '+eur(review.receipt_total_cents)+' (altres expedients: '+eur(otherCents)+')'
                :null);
            if(joint===null)throw Error();
            let specialistCases='';
            if(review.receipt_cases!==undefined){
                if(!Array.isArray(review.receipt_cases)||review.receipt_cases.some(x=>!Number.isSafeInteger(x.cents)||!Number.isSafeInteger(x.remaining)||typeof x.reference!=='string')||review.receipt_cases.reduce((sum,x)=>sum+x.cents,0)!==otherCents)throw Error();
                specialistCases=' · Altres expedients: '+review.receipt_cases.map(x=>x.reference+' ('+x.target+', '+eur(x.cents)+', pendent '+eur(x.remaining)+')').join('; ');
            }
            approval=review.approval;issued=review.issued;
            msg.textContent='Retorn verificat · '+(method==='REDSYS'?'Redsys':'Transferència')+' · '+review.beneficiary+
                ' · '+eur(cents)+joint+specialistCases+' · '+date+' · '+reference+' · Justificant: '+file.name+
                '. Quedaran pendents '+eur(review.remaining)+'. No es farà cap operació bancària.';
            reviewMode(review,data,joint+specialistCases);
            submit.textContent=initial?'Confirmar el registre i vincular el retorn':'Confirmar la vinculació amb l’expedient';
        } catch (error) {
            approval='';
            retry=!applying;
            msg.textContent=initial?(applying?'Comprova el registre al SIF i l’historial. Si ja està registrat, vincula el retorn sense repetir-lo.':'Revisa les dades i el justificant: no s’ha pogut identificar un retorn únic ja efectuat. Si ja consta al SIF, selecciona «Vincular».'):applying?'Resultat incert. Actualitza la pàgina i comprova l’historial abans de continuar.':
                'No s’ha pogut verificar un retorn únic ja registrat. Revisa les dades i el justificant amb Gestió.';
            msg.textContent+=error?.refundHint??'';
            if($('returnReviewStatus'))$('returnReviewStatus').textContent=msg.textContent;
        } finally {
            busy=false;
            endCaseRequest(request,retry);
            if(retry) syncSubmit();
        }
    };
    syncSubmit();
}
function bindPayment(c) {
    if (!$('value')||!canLink(c)) return;
    const value=$('value');
    function balance() {
        const parts=/^([0-9]{1,10})(?:[,.]([0-9]{1,2}))?$/.exec(value.value.trim());
        const n=parts? Number(parts[1])*100+Number((parts[2]||'').padEnd(2,'0')):0;
        $('balance').textContent=n>0&&(value.readOnly?n===c.due:n<c.due)?'Quedaran pendents '+eur(c.due-n):'Cal un import positiu inferior a '+eur(c.due);
    }
    function select(ids,i) { ids.forEach((id,j)=>$(id).setAttribute('aria-pressed',String(j===i))); }
    function amount(i) {
        if($(i===0?'total':'partial').getAttribute('aria-pressed')==='true') return;
        select(['total','partial'],i);
        value.readOnly=i===0;
        value.value=i?'':(c.due/100).toFixed(2);
        balance();
    }
    function method(i) {
        if(i===0&&c.direct_receipt_return===true&&c.original_tpv_available!==true) return;
        if($(i===0?'redsys':'bank').getAttribute('aria-pressed')==='true') return;
        select(['redsys','bank'],i);
        $('method').innerHTML=(i?'<small>Transferència ja efectuada: adjunta el justificant i indica la referència. No cal un certificat addicional de titularitat en un cobrament directe. No introdueixis l’IBAN complet.</small>':
            '<small>TPV: retorn ja efectuat a la comanda original de Redsys. No equival a identificar el titular dels diners.</small><div class="original-reference">'+c.charges.filter(isRedsysCharge).map(p=>esc(p.reference)).join(', ')+'</div>')+
            '<label>'+(i?'Referència de la transferència':'Referència del retorn de Redsys')+
            '<input maxlength="120" id="returnRef" '+(canLink(c)?'':'disabled')+'></label>';
    }
    $('total').onclick=()=>amount(0);
    $('partial').onclick=()=>amount(1);
    $('bank').onclick=()=>method(1);
    $('redsys').onclick=()=>method(0);
    value.oninput=balance;
    $('redsys').disabled=!c.charges.some(isRedsysCharge)||(c.direct_receipt_return===true&&c.original_tpv_available!==true);
    $('bank').disabled=false;
    amount(0);
    method($('redsys').disabled?1:0);
}
const token=$('inbox').dataset.csrf || '';
const editable=/^[a-f0-9]{64}$/.test(token);
function splitDecision(panel,c,submit,protectedSplit=false) {
    const lots=c.decision_lots;
    const inputs=lots.map((lot,i)=>{
        const label=document.createElement('label');
        label.textContent=lots.length===1?'Import a retornar (€)':
            'Matrícula '+lot.enrollment+' · Lot '+lot.short+' · Màxim '+eur(lot.cents);
        const input=document.createElement('input');
        input.inputMode='decimal';
        input.value='0,00';
        input.id='allocation'+i;
        input.onfocus=()=>input.select();
        label.append(input);
        panel.querySelector('#allocation').append(label);
        return input;
    });
    function update(){
        const selected=inputs.map(input=>{
            const m=/^(\d{1,10})(?:[,.](\d{1,2}))?$/.exec(input.value.trim());
            return m?Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')):-1;
        });
        const total=selected.reduce((a,b)=>a+b,0);
        const valid=selected.every((v,i)=>v>=0&&v<=lots[i].cents)&&total>0&&total<c.reserved_cents;
        if(submit) submit.disabled=!valid;
        $('splitInfo').textContent=valid?'A autoritzar per retornar · '+eur(total)+(protectedSplit?' · A conservar a origen · ':' · Pendent de decidir · ')+
            eur(c.reserved_cents-total)+(protectedSplit?' (requereix protecció acreditada).':' (continua reservat en aquest expedient).'):'Introdueix un import parcial dins dels límits de cada cobrament.';
        return valid?selected:null;
    }
    inputs.forEach(input=>input.oninput=update);
    update();
    return update;
}
function facts(c){
    const who=action=>c.history.find(h=>h.action===action)?.actor;
    const parts=[
        ['Edició anul·lada',c.cancelled_edition],['Data de baixa',c.cancellation_date],
        ['Resolució econòmica',c.resolution==='TRANSFER_PROJECTION_PENDING'?(c.transferAmountValid?'Traspàs de '+eur(c.transferred_cents):'Import del traspàs pendent de revisió')+' · '+projectionLabels[c.transfer_projection_status]:c.resolution==='TRANSFERRED'?(c.transferAmountValid?'Traspàs de '+eur(c.transferred_cents):'Import del traspàs pendent de revisió')+' · '+projectionLabels[c.transfer_projection_status]:c.state==='COMPLETED'?(c.g===4?'Retorn autoritzat completat i conciliat':'Retorn autoritzat acreditat; confirmació WEB pendent'):c.state==='PARTIAL'?'Retorn parcial acreditat; resta pendent':c.state==='DECISION_REQUIRED'&&c.confirmed_cents>0?'Retorn autoritzat acreditat; resta pendent de decidir':c.state==='ENTITLEMENT_REVIEW'?'Dret consumit pendent de decidir (sense retorn ni reactivació automàtics)':c.state==='FISCAL_REVIEW'?(unresolvedFiscalAmount(c)?'Cap retorn autoritzat · import pendent de revisió fiscal i econòmica':'Cap import autoritzat en aquest estat'):({CHANGE_PENDING:'Canvi pendent de confirmar i conciliar',RETAINED:'Diners conservats',PARTIAL_REFUND_AUTHORIZED:'Devolució parcial autoritzada',REFUND_AUTHORIZED:'Devolució autoritzada'})[c.resolution]||(c.state==='DECISION_REQUIRED'?'Pendent de decidir':null)],
        ['Tipus de canvi pendent',c.resolution==='CHANGE_PENDING'?changeOptionLabel(c):null],
        ['Destinació del retorn',c.direct_receipt_return===true?(c.original_tpv_available===true?'TPV original o transferència · sense certificat addicional de titularitat':'Transferència · sense certificat addicional de titularitat'):null],['Titularitat',c.specialist_role],['Estat fiscal',({PENDING_REVIEW:'Pendent de revisió fiscal',RECTIFIED:'Rectificativa emesa',NOT_REQUIRED:'Sense revisió necessària segons la font acreditada',ENTITLEMENT_PENDING:'Dret REGAL pendent de decidir'})[c.fiscal_status]],
        ['Convocatòria',c.session_label],['Sol·licitat per',c.requester||who('decision')],
        ['Decisió registrada per',c.history.find(h=>['usoc_entity_decision','authorize','authorize_partial','authorized','split'].includes(h.action))?.actor],
        ['Registrat per',who('usoc_entity_return')||who('COMPLETED')||who('PARTIAL')],
        [(c.usoc_entity_account===true||c.uc004_entity_account===true)?'Conciliació del compte SIF':'Projecció WEB',(c.usoc_entity_account===true||c.uc004_entity_account===true)?(c.projection_status==='ACKNOWLEDGED'?'Retorn acreditat i conciliat':c.confirmed_cents>0?'Pendent de verificació':null):projectionLabels[c.projection_status]],
        ['Pagador',c.payer],['Beneficiari',c.beneficiary],
        ['Motiu original',c.reason],['Observacions',c.notes],
        ['Conservat per acord',Number.isSafeInteger(c.retained_decision_cents)&&c.retained_decision_cents>0?
            eur(c.retained_decision_cents):null],
        ['Conservat a origen',Number.isSafeInteger(c.kept_at_origin_cents)&&c.kept_at_origin_cents>0?
            eur(c.kept_at_origin_cents):c.authorized_cents>0&&c.requested_cents>c.authorized_cents&&who('split')?
            eur(c.requested_cents-c.authorized_cents):null]
    ];
    return '<div class="pair">'+parts.filter(([,v])=>v).map(([k,v])=>'<div class="line"><small>'+k+'</small>'+esc(v)+'</div>').join('')+'</div>';
}
function pendingCourseChangeLink(c) {
    if(c.decide!==true || c.state!=='DECISION_REQUIRED' || c.resolution!=='CHANGE_PENDING'
        || c.origin!=='Anul·lació de curs' || ![0,25].includes(c.change_discount_percent)
        || !Array.isArray(c.enrollment_ids) || c.enrollment_ids.length!==1
        || !Number.isSafeInteger(c.enrollment_ids[0]) || c.enrollment_ids[0]<1 || c.enrollment_ids[0]>2147483647
        || !/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(c.case_id)
        || typeof c.dni!=='string' || !/^[a-z0-9./ -]{1,32}$/i.test(c.dni)
        || !Number.isSafeInteger(c.reserved_cents) || c.reserved_cents<=0
        || c.authorized_cents!==c.confirmed_cents || c.requested_cents-c.confirmed_cents!==c.reserved_cents
        || (c.confirmed_cents>0 && c.projection_status!=='ACKNOWLEDGED')) return null;
    return '/alumnes/mostrar-alumne/#/canvi-devolucio/'+c.case_id+'/'+c.enrollment_ids[0]+'/'+encodeURIComponent(c.dni);
}
function bindEntityWorkflow(c) {
    const target=$('entityWorkflow');
    if(!target)return;
    if(!editable||staleCases.has(c.case_id)||c.entity_terminal_available!==true){if(c.g<4)target.textContent='Circuit específic: només consulta amb els permisos i la configuració actuals.';return;}
    if(['COMPLETED','CANCELLED'].includes(c.state)) return;
    const message='<p role="status" id="entityMessage"></p>';
    const send=async (action,body,mutating)=>{
        const request=beginCaseRequest(c);if(!request)return null;
        const multipart=body instanceof FormData;
        const headers={'X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'};
        if(!multipart){headers['Content-Type']='application/json';body=JSON.stringify({...body,action,case_id:c.case_id,version:c.version});}
        else {body.set('action',action);body.set('case_id',c.case_id);body.set('version',String(c.version));}
        try{
            $('entityMessage').textContent='Processant…';
            const response=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',headers,body});
            if(!response.ok)throw new Error();
            const result=await response.json();
            if(result.ok!==true)throw new Error();
            if(mutating){endCaseRequest(request,false);location.reload();return null;}
            endCaseRequest(request,true);return result;
        }catch{
            endCaseRequest(request,!mutating);
            $('entityMessage').textContent=mutating?'No s’ha pogut confirmar l’operació. Actualitza i consulta l’historial abans de tornar-hi.':'No s’ha pogut acreditar el justificant o el compte. Revisa les dades i els permisos.';
            return null;
        }
    };
    if(c.uc004_entity_account===true&&c.state==='REVIEW'){
        target.innerHTML='<h3>Autoritza el retorn de la línia lliure</h3><p>Import pendent de retornar: '+eur(c.requested_cents)+'</p><label>Motiu<textarea id="entityReason"></textarea></label><button id="entityAuthorize">Autoritza el retorn</button>'+message;
        $('entityAuthorize').onclick=()=>{const reason=$('entityReason').value.trim();if(reason.length<12){$('entityMessage').textContent='Indica el motiu del retorn.';return;}send('multiline_entity_authorize',{reason},true);};
        return;
    }
    if(c.entity_stage==='FISCAL_PREVIEWED'){
        const p=c.entity_fiscal_preview;
        if(!p||!/^[a-f0-9]{64}$/.test(p.fingerprint)||!p.totals||!Array.isArray(p.lines))return;
        target.innerHTML='<h3>Previsualització de la rectificativa de l’entitat</h3>'+
            '<p>Factura original: '+esc(p.num_visible_rectificada)+' · '+esc(p.classification?.invoice_type||'')+' · '+esc(p.classification?.rectification_mode||'')+' · Total document: '+esc(String(p.totals.total))+' €</p>'+
            p.lines.map(l=>'<div class="line">'+esc(String(l.concept||''))+' · '+esc(String(l.detail||''))+'</div>').join('')+
            '<p class="hint">Aquesta confirmació emet la rectificativa al SIF. No executa cap devolució bancària.</p>'+
            '<button id="entityConfirm">Confirma i emet la rectificativa</button>'+message;
        $('entityConfirm').onclick=()=>send('entity_confirm_fiscal',{fingerprint:p.fingerprint},true);
        return;
    }
    if(['REVIEW','FISCAL_REVIEW'].includes(c.state)){
        const deferred=c.fiscal_status==='PENDING_REVIEW';
        target.innerHTML='<h3>Autorització del retorn de la quota d’entitat</h3>'+
            '<label>Import a retornar (€; 0 per no retornar)<input id="entityAmount" inputmode="decimal" value="'+(c.requested_cents/100).toFixed(2)+'"></label>'+
            '<label>Motiu de la decisió (inclou el tractament de l’import no retornat)<textarea id="entityReason" maxlength="850"></textarea></label>'+
            (deferred?'<label>Resolució fiscal<select id="entityFiscal"><option value="">Selecciona la resolució</option><option value="NO_FISCAL_EFFECT">Sense efecte fiscal</option><option value="RECTIFY">Emetre rectificativa</option></select></label>'+
                '<label>Justificació fiscal<textarea id="entityFiscalReason" maxlength="850"></textarea></label>'+
                '<div id="entityRect" hidden><label>Tipus de rectificativa<select id="entityType"><option value="">Selecciona el tipus</option><option>R1</option><option>R3</option><option>R4</option></select></label>'+
                '<label>Modalitat<select id="entityMode"><option value="">Selecciona la modalitat</option><option value="DIFERENCIES">Per diferències</option><option value="SUBSTITUCIO">Per substitució</option></select></label>'+
                '<label>Import fiscal (amb signe per diferències; import final per substitució)<input id="entityFiscalAmount" inputmode="decimal"></label>'+
                '<label>Fonament legal<textarea id="entityLegal" maxlength="850"></textarea></label></div>':'<p class="hint">Es conserva la resolució fiscal prèvia d’UC013.</p>')+
            '<button id="entityDecide">Confirma la decisió</button>'+message;
        if(deferred)$('entityFiscal').onchange=()=>{
            $('entityRect').hidden=$('entityFiscal').value!=='RECTIFY';
            $('entityDecide').textContent=$('entityRect').hidden?'Confirma la decisió':'Aprova la classificació i previsualitza la rectificativa';
        };
        $('entityDecide').onclick=()=>{
            const m=/^(\d{1,10})(?:[,.](\d{1,2}))?$/.exec($('entityAmount').value.trim());
            const amount=m?Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')):-1;
            const reason=$('entityReason').value.trim(), fiscal_action=deferred?$('entityFiscal').value:'ALREADY_RESOLVED';
            const body={amount_cents:amount,reason,fiscal_action};
            if(amount<0||amount>c.requested_cents||reason.length<12||!fiscal_action){$('entityMessage').textContent='Revisa l’import, el motiu i la resolució fiscal.';return;}
            if(deferred){body.fiscal_reason=$('entityFiscalReason').value.trim();if(body.fiscal_reason.length<12){$('entityMessage').textContent='Cal una justificació fiscal documentada.';return;}}
            if(fiscal_action==='RECTIFY'){
                const match=/^(-?)(\d{1,10})(?:[,.](\d{1,2}))?$/.exec($('entityFiscalAmount').value.trim());
                body.type=$('entityType').value;body.mode=$('entityMode').value;body.legal_basis=$('entityLegal').value.trim();
                if(!match||!body.type||!body.mode||body.legal_basis.length<12){$('entityMessage').textContent='Completa la classificació, l’import fiscal i el fonament legal.';return;}
                body.fiscal_amount=match[1]+String(Number(match[2]))+'.'+(match[3]||'').padEnd(2,'0');
            }
            send('entity_decide',body,true);
        };
        return;
    }
    if(!['AUTHORIZED','PARTIAL'].includes(c.state)||$('inbox').dataset.register!=='1'||(c.confirmed_cents>0&&c.projection_status!=='ACKNOWLEDGED'))return;
    target.innerHTML='<h3>Registra un retorn (banc o TPV)</h3><p class="hint">Adjunta el justificant del retorn ja efectuat i importat; no s’ordena cap transferència ni devolució al TPV. Si el rebut també inclou una devolució de matrícula, inicia el registre des del seu expedient.</p>'+
        '<div id="entityReceiptForm"><label>Justificant<input type="file" id="entityProof" accept="application/pdf,image/png,image/jpeg"></label><label>Observacions (opcional)<textarea id="entityObservation" maxlength="300" rows="2"></textarea></label>'+
        '<button id="entityReview">Revisar el retorn</button></div><section id="entityReviewPanel" class="return-review" hidden></section>'+
        '<div id="entityReviewActions" class="row right" hidden><button id="entityModify">Modificar</button><button id="entityRegister" class="primary" disabled>Confirma el registre</button></div>'+message;
    let review=null;
    const edit=()=>{review=null;$('entityRegister').disabled=true;$('entityMessage').textContent='';
        $('entityReceiptForm').hidden=false;$('entityReviewPanel').hidden=true;$('entityReviewActions').hidden=true;};
    $('entityProof').onchange=edit;$('entityObservation').oninput=edit;$('entityModify').onclick=edit;
    const submit=async confirm=>{
        const file=$('entityProof').files[0];
        if(!file||file.size<1||file.size>4194304){$('entityMessage').textContent='Selecciona un justificant PDF o imatge de fins a 4 MB.';return;}
        const observation=$('entityObservation').value.replace(/[\r\n\t]+/g,' ').trim();
        if(observation.length>300||/[\x00-\x1f\x7f]/.test(observation))return;
        const body=new FormData();body.set('proof',file);if(observation)body.set('observation',observation);
        if(confirm){if(!review)return;body.set('preview_hash',review.preview_hash);}
        const result=await send(c.uc004_entity_account===true?(confirm?'multiline_entity_confirm_receipt':'multiline_entity_preview_receipt'):(confirm?'entity_confirm_receipt':'entity_preview_receipt'),body,confirm);
        if(!confirm&&result&&/^[a-f0-9]{64}$/.test(result.preview_hash)&&Number.isSafeInteger(result.cents)&&Number.isSafeInteger(result.remaining)){
            let scope='';
            if(c.uc004_entity_account===true||result.cases!==undefined){
                if(!Array.isArray(result.cases)||!result.cases.some(x=>x.case_id===c.case_id)||
                    result.cases.some(x=>!Number.isSafeInteger(x.cents)||!Number.isSafeInteger(x.remaining)||typeof x.reference!=='string')||result.cases.reduce((sum,x)=>sum+x.cents,0)!==result.cents)return;
                scope=' · Expedients: '+result.cases.map(x=>x.reference+' ('+x.target+', '+eur(x.cents)+', pendent '+eur(x.remaining)+')').join('; ');
            }
            if(typeof result.beneficiary!=='string'||typeof result.date!=='string'||typeof result.reference!=='string')return;
            review=result;$('entityRegister').disabled=false;
            $('entityReceiptForm').hidden=true;$('entityReviewActions').hidden=false;
            const panel=$('entityReviewPanel');panel.hidden=false;
            panel.innerHTML='<h3>Revisa el retorn abans de confirmar</h3><div class="review-grid">'+
                [['Beneficiari verificat',result.beneficiary],['Import retornat',eur(result.cents)],['Data',result.date],['Referència',result.reference],['Justificant',file.name],['Romanent pendent',eur(result.remaining)],...(observation?[['Observacions',observation]]:[])].map(([k,v])=>'<div><small>'+esc(k)+'</small><b>'+esc(v)+'</b></div>').join('')+
                '</div><p class="hint">'+esc(scope)+'</p><p class="hint">No es farà cap operació bancària.</p>';
            $('entityMessage').textContent='';
        }
    };
    $('entityReview').onclick=()=>{edit();submit(false);};
    $('entityRegister').onclick=()=>submit(true);
}

function bindWorkflow(c) {
    if((c.usoc_entity_account===true||c.uc004_entity_account===true)){bindEntityWorkflow(c);return;}
    const target=$('workflow');
    if (c.state==='COMPLETED'||c.state==='CANCELLED'||c.unallocated_receipt===true) return;
    const operational=editable&&!staleCases.has(c.case_id)&&Number.isSafeInteger(c.version)&&c.version>0;
    const commands=[];
    const changeLink=pendingCourseChangeLink(c);
    if(changeLink) commands.push(['open_course_change','Tramitar canvi de curs']);
    const protectedRetention=(c.original_tpv_only!==true||c.native_disposition_candidate===true) && canDecide(c) && c.retention_preview_only===false && ['Baixa','Anul·lació de curs'].includes(c.origin)
        && Array.isArray(c.enrollment_ids) && c.enrollment_ids.length===1 && Number.isSafeInteger(c.enrollment_ids[0])
        && c.enrollment_ids[0]>0 && Number.isSafeInteger(c.reserved_cents) && c.reserved_cents>0
        && c.authorized_cents===c.confirmed_cents && c.requested_cents-c.confirmed_cents-(c.transferred_cents||0)===c.reserved_cents;
    if (c.manage===true) {
        if (c.g<2) commands.push(['incident','Indicar un problema']);
        if (c.state==='AUTHORIZED') commands.push(['start','Marcar en tramitació']);
        if (c.decide===true && ['AUTHORIZED','IN_PROGRESS','PARTIAL'].includes(c.state)
            && c.authorized_cents>c.confirmed_cents && c.reserved_cents===c.requested_cents-c.confirmed_cents-(c.transferred_cents||0)
            && (c.confirmed_cents===0||c.projection_status==='ACKNOWLEDGED'))
            commands.push(['cancel_return','Cancelar retorn']);
        if (c.state==='REVIEW' && c.can_resolve===true) commands.push(['resolve','Resoldre la incidència']);
    }
    if (canDecide(c)) {
        // A conservation command is available only with the native protection
        // owner; absent evidence leaves the real reserve unchanged.
        if(protectedRetention) commands.push(['retain','Conservar els diners']);
        commands.push(['authorize','Sol·licitar una devolució']);
        if((c.original_tpv_only!==true||c.native_disposition_candidate===true) && c.origin==='Anul·lació de curs') commands.push(['change_pending','Marcar canvi de curs']);
    }
    if(c.decide===true && c.state==='DECISION_REQUIRED' && c.origin==='Anul·lació de curs' &&
        c.resolution==='CHANGE_PENDING' && (c.confirmed_cents===0||c.projection_status==='ACKNOWLEDGED'))
        commands.push(['change_pending','Modificar l’opció del canvi pendent']);
    if(canDecide(c) && c.reserved_cents>1 && c.decision_lots?.length>0 && c.decision_lots.length<=100)
        commands.push(['authorize_partial','Sol·licitar una devolució parcial']);
    if(protectedRetention && c.protected_split_available===true && c.confirmed_cents===0 && c.reserved_cents>1
        && c.decision_lots?.length>0 && c.decision_lots.length<=100)
        commands.push(['split_protected','Retornar una part i conservar-ne la resta']);
    if(c.manage && c.g<3 && c.state!=='REQUESTED') commands.push(['note','Afegir observació']);
    if (['TRANSFER_PROJECTION_PENDING','TRANSFERRED'].includes(c.resolution)) {
        // The transfer owner already wrote the movement. This action only
        // closes the original case after the server verifies the canonical ACK.
        commands.length=0;
        if(c.manage===true && c.resolution==='TRANSFER_PROJECTION_PENDING' &&
            c.transfer_projection_status==='ACKNOWLEDGED')
            commands.push(['confirm_transfer',c.reserved_cents>0?'Confirmar traspàs i mantenir romanent reservat':'Tancar traspàs conciliat']);
    }
    // Keep unavailable actions visible, never bind a command handler to them.
    if(!operational) commands.length=0;
    const addUnavailable=(action,label,why)=>{
        if(!commands.some(x=>x[0]===action)) commands.push([action,label,why]);
    };
    if(returnStage(c)){
        addUnavailable('incident','Indicar un problema','Cal permís de gestió de l’expedient.');
        addUnavailable('cancel_return','Cancelar retorn','Cal permís de decisió i una reserva pendent compatible.');
        commands.sort((a,b)=>({incident:0,cancel_return:1}[a[0]]??2)-({incident:0,cancel_return:1}[b[0]]??2));
    } else if(c.state==='DECISION_REQUIRED'&&c.resolution!=='CHANGE_PENDING'){
        addUnavailable('authorize','Sol·licitar una devolució','Cal permís de decisió i una reserva conciliada.');
        addUnavailable('retain','Conservar els diners',['Baixa','Anul·lació de curs'].includes(c.origin)?
            'Cal un acord i una reserva compatible amb la protecció econòmica.':'Disponible per a baixes i anul·lacions de curs.');
        if(c.origin==='Anul·lació de curs')
            addUnavailable('change_pending','Marcar canvi de curs','Cal permís de decisió i una reserva compatible.');
        commands.sort((a,b)=>({authorize:0,retain:1,change_pending:2}[a[0]]??3)-({authorize:0,retain:1,change_pending:2}[b[0]]??3));
    } else if(c.state==='REVIEW'&&!['TRANSFER_PROJECTION_PENDING','TRANSFERRED'].includes(c.resolution)){
        addUnavailable('resolve','Resoldre la incidència','Cal una incidència operativa i permís de gestió.');
    }
    if (!commands.length) return;
    const options=document.createElement('div');
    options.className=c.state==='DECISION_REQUIRED'?'row decision-actions':'row';
    const panel=document.createElement('div');
    panel.className='case-command-panel';
    const footer=(returnStage(c)||c.state==='REVIEW')&&$('barActions');
    if(footer) {
        footer.append(options);
        target.append(panel);
    } else target.append(options,panel);
    // The three original decision buttons are kept inside explanatory cards.
    // These are presentation only: commands, eligibility and handlers below
    // are still the same, including visible disabled choices for read-only cases.
    const decisionCards={
        authorize:['ReceiptText','Deixar l’import pendent de retornar per tramitar-ne la devolució.'],
        retain:['Wallet','Conservar els diners segons l’acord amb l’alumne i la situació fiscal.'],
        change_pending:['ArrowLeftRight','Reservar els diners per tramitar un canvi de curs.']
    };
    const showCards=c.state==='DECISION_REQUIRED'&&c.resolution!=='CHANGE_PENDING'&&
        commands.some(([action])=>Object.hasOwn(decisionCards,action));
    const cardGrid=showCards?document.createElement('div'):null;
    if(cardGrid){
        cardGrid.className='decision-card-grid';
        options.append(cardGrid);
    }
    // Transfer remains owned by Consulta alumne, which verifies the exact
    // enrollment, reserve, destination and ACK. This link is navigation only.
    if(operational&&canDecide(c)&&['Baixa','Anul·lació de curs'].includes(c.origin)
        && Array.isArray(c.enrollment_ids)&&c.enrollment_ids.length===1
        && Number.isSafeInteger(c.enrollment_ids[0])&&c.enrollment_ids[0]>0
        && typeof c.dni==='string'&&/^[a-z0-9./ -]{1,32}$/i.test(c.dni)){
        const link=document.createElement('a');
        link.className='wallet-link';
        link.href='/alumnes/mostrar-alumne/#/'+encodeURIComponent(c.dni);
        link.textContent='Utilitzar diners en una altra inscripció';
        link.title='Obrir Consulta alumne · Gestió de diners de la matrícula '+c.enrollment_ids[0];
        options.append(link);
    }
    function editMode(editing){
        options.hidden=editing;
        if(!footer) return;
        target.dataset.editing=String(editing);
        if($('paymentPanel')) $('paymentPanel').hidden=editing;
        if($('reviewReturn')) $('reviewReturn').hidden=editing;
        if(editing) panel.scrollIntoView({block:'nearest'});
    }
    if(operational&&canDecide(c) && c.reserved_cents>0 && !protectedRetention){
        const notice=document.createElement('p');
        notice.className='hint';
        notice.textContent='Conservació no disponible: els '+eur(c.reserved_cents)+
            ' continuen reservats fins que es verifiqui la protecció econòmica independent.';
        target.append(notice);
    }
    for(const [action,label,unavailable] of commands){
        const button=document.createElement('button');
        button.type='button';
        button.textContent=label;
        button.dataset.command=action;
        if(['incident','cancel_return'].includes(action)) button.className='red';
        if(action==='authorize')button.className='primary';
        if(cardGrid&&Object.hasOwn(decisionCards,action)){
            const [icon,description]=decisionCards[action];
            const card=document.createElement('div');
            card.className='decision-card decision-card--'+action;
            const symbol=document.createElement('span');
            symbol.className='decision-card-icon';
            symbol.innerHTML=glyph[icon];
            const detail=document.createElement('p');
            detail.className='decision-card-description';
            detail.textContent=description;
            card.append(symbol,detail,button);
            if(unavailable){
                const explanation=document.createElement('small');
                explanation.className='decision-card-unavailable';
                explanation.textContent=unavailable;
                card.append(explanation);
            }
            cardGrid.append(card);
        } else options.append(button);
        if(unavailable){
            button.disabled=true;
            button.title=unavailable;
            button.setAttribute?.('aria-label',label+' · '+unavailable);
            continue;
        }
        button.onclick=()=>{
            if(action==='open_course_change') {
                if(!staleCases.has(c.case_id)) window.location.assign(changeLink);
                return;
            }
            const messages={
                incident:'Es manté la reserva. Es deixaran pendents els avisos a secretaria@prisma.cat, gestio@prisma.cat i suport.informatic@prisma.cat.',
                cancel_return:'Confirma que el retorn pendent encara no s’ha efectuat. Tornarà a Pendent de decidir amb la reserva intacta. Es conservaran la factura rectificativa ja emesa i els retorns acreditats. No es farà cap moviment de diners.',
                resolve:'La reserva continua vigent. Comprova que el retorn no s’hagi fet abans de tornar-lo a tramitar.',
                retain:'Es desarà l’acord i es verificarà la reserva i la cobertura fiscal. Si no queda obligació fiscal vigent i els lots compleixen el circuit natiu, els diners quedaran disponibles com a saldo lliure; altrament es mantindrà la protecció corresponent. No es farà cap moviment bancari.',
                authorize:'Es deixarà pendent de retornar l’import de '+eur(c.reserved_cents)+'. No es farà cap moviment bancari.',
                split_protected:'S’autoritzarà només la part seleccionada i es conservarà la resta a la matrícula original si l’acord i la protecció es verifiquen. No es farà cap moviment bancari.',
                authorize_partial:'Només s’autoritzarà l’import indicat. La resta seguirà reservada i pendent de decidir en aquest expedient. No es farà cap moviment bancari. Quan s’acrediti el retorn autoritzat, es podrà decidir sobre la resta.',
                change_pending:'Es mantindrà l’expedient obert i la reserva intacta. El canvi s’ha de confirmar i conciliar al nou circuit de Consulta alumne. No es reactiva la matrícula ni es traspassa cap import ara.',
                note:'L’observació es desarà a l’historial intern.',
                start:'El retorn quedarà en tramitació i l’import continuarà reservat.',
                confirm_transfer:'Es comprovarà que el traspàs original i la projecció WEB estiguin conciliats. Si queda un romanent, l’expedient continuarà pendent de decidir. No es farà cap altre moviment de diners.'
            };
            const needsAgreement=['Anul·lació de curs','Baixa'].includes(c.origin)&&['retain','split_protected'].includes(action);
            panel.innerHTML='<div class="hint">'+messages[action]+'</div>'+
                (needsAgreement?'<label>Referència o acord amb l’alumne<input id="agreement" maxlength="160" required></label>':'')+
                (action==='change_pending'?'<label>Tipus de canvi acordat<select id="changeDiscount" required>'+
                    '<option value="">Selecciona l’opció</option><option value="0">Canvi de curs normal</option>'+
                    '<option value="25">Canvi de curs amb oferta exclusiva (25%)</option></select></label>'+
                    '<p class="hint" id="changeInfo"></p>':'')+
                (['authorize_partial','split_protected'].includes(action)?'<div id="allocation"></div><p id="splitInfo" class="hint" role="status"></p>':'')+
                (action==='incident'?'<label>Motiu<select id="issueKind"><option value="">Selecciona el motiu</option><option>Redsys</option><option>Transferència</option><option>Titularitat</option><option>Altres</option></select></label>':'')+
                (action==='start'?'':'<label>'+(action==='change_pending'?'Observacions (opcionals)':'Explica el motiu')+
                    '<textarea maxlength="900" id="reason"></textarea></label>')+
                '<div class="row"><button id="submitCase" class="primary">Confirmar</button><button id="backCase">Cancel·lar</button></div><p role="alert" id="feedback"></p>';
            editMode(true);
            panel.querySelector?.('input,select,textarea,button')?.focus();
            $('backCase').onclick=()=>{panel.textContent='';editMode(false);button.focus?.();};
            const submit=$('submitCase'), feedback=$('feedback');
            const split=['authorize_partial','split_protected'].includes(action)?splitDecision(panel,c,submit,action==='split_protected'):null;
            if(split) $('reason').maxLength=850;
            if(action==='change_pending'){
                const option=$('changeDiscount');
                if([0,25].includes(c.change_discount_percent)) option.value=String(c.change_discount_percent);
                const update=()=>{
                    $('changeInfo').textContent=option.value==='25'?
                        'Oferta acumulable, només per a cursos individuals de destí (no PACK ni GRUP). El nou circuit validarà el destí i calcularà el preu; no s’aplica sobre els diners reservats.':
                        option.value==='0'?'El nou circuit calcularà el preu segons les condicions ordinàries.':'';
                    submit.disabled=!['0','25'].includes(option.value);
                };
                option.onchange=update;update();
            }
            submit.onclick=async()=>{
                const selected=split?split():[];
                if(!selected)return;
                let reason=action==='start'?'':$('reason').value.trim();
                if(needsAgreement){
                    const agreement=$('agreement').value.trim();
                    if(!agreement||!reason){feedback.textContent='Cal indicar l’acord i justificar la decisió.';return;}
                    reason='Acord acreditat: '+agreement+' · Justificació: '+reason;
                    if(reason.length>850){feedback.textContent='Redueix el text de l’acord i la justificació.';return;}
                }
                const kind=action==='incident'?$('issueKind').value:'';
                if ((!['start','change_pending'].includes(action)&&!reason)||(action==='incident'&&!kind)){
                    feedback.textContent='Completa el motiu abans de confirmar.';return;
                }
                const command={case_id:c.case_id,version:c.version,action:action==='retain'?'retain_protected':action,
                    selected,reason:kind?kind+' · '+reason:reason};
                if(action==='change_pending'){
                    const option=$('changeDiscount').value;
                    if(!['0','25'].includes(option)){feedback.textContent='Selecciona l’opció acordada.';return;}
                    command.change_discount_percent=Number(option);
                }
                const request=beginCaseRequest(c);
                if(!request) return;
                try {
                    const response=await fetch('/gestio/devolucions/',{
                        method:'POST',credentials:'same-origin',redirect:'error',
                        headers:{'Content-Type':'application/json','X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},
                        body:JSON.stringify(command)
                    });
                    if(response.status===204){
                        if(action==='change_pending') history.replaceState(null,'','#cas/'+c.case_id);
                        location.reload();return;
                    }
                    if(response.status===409){
                        feedback.textContent='L’expedient ha canviat o l’acció no està permesa. Actualitza la pàgina.'+refundFailureHint(response);return;
                    }
                    throw refundResponseError(response);
                } catch (error) {
                    feedback.textContent='No s’ha pogut verificar el resultat. Actualitza la pàgina i consulta l’historial abans de repetir l’acció.'+(error?.refundHint??'');
                } finally {
                    endCaseRequest(request,false);
                }
            };
        };
    }
}
// Only the bounded, non-sensitive diagnostic already emitted by FAC044.
function refundFailureHint(response) {
    if(!response) return '';
    const diagnostic=response.headers?.get?.('X-Prisma-FAC044-Diagnostic')??'';
    const match=/^(FAC044_[A-Z0-9_]{1,80}); ref=([a-f0-9]{16})$/.exec(diagnostic);
    const pendingWithdrawal=response.status===409&&match?.[1]==='FAC044_WITHDRAWAL_ACADEMIC_PENDING'
        ?' Confirma primer la baixa acadèmica i Moodle des de Consulta alumne; no s’ha modificat la reserva.':'';
    return (response.status===401?' La sessió ha caducat o no es pot validar. Torna a iniciar sessió.':'')+pendingWithdrawal+
        (match?' Diagnòstic: '+match[1]+' · '+match[2]+'.':'');
}
function refundResponseError(response, code='') {
    const error=new Error(code);
    error.refundHint=refundFailureHint(response);
    return error;
}
function invoiceScope(c) {
    const ids=c.enrollment_ids;
    if(!Array.isArray(ids)||ids.length===0||ids.some(id=>!Number.isSafeInteger(id)||id<1||id>2147483647)) return [];
    const unique=[...new Set(ids)];
    return unique.length<=200?unique:[];
}
const invoiceUuid = v => typeof v==='string' && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(v);
function invoiceCanQuery(c) {
    const data=$('inbox').dataset, ids=invoiceScope(c);
    if(specialistCase(c))return data.invoiceQuery==='1'&&!!data.invoiceCsrf&&invoiceUuid(c.case_id)&&Number.isSafeInteger(c.version);
    return (data.invoiceQuery==='1' && ids.length>0) ||
        (data.invoiceContext==='1' && !!data.invoiceCsrf && ids.length===1 && invoiceUuid(c.case_id) && Number.isSafeInteger(c.version));
}
function invoiceReadinessMessage(reason) {
    const reasons={DISABLED:'canal no habilitat',FILES_MISSING:'fitxers pendents de desplegar',
        READ_GATE:'preflight de lectura pendent',READ_GATE_ENVIRONMENT:'entorn de lectura no disponible',
        READ_GATE_BOOTSTRAP_PIN:'pin de sessió absent o invàlid',READ_GATE_BOOTSTRAP_FILE:'fitxer de sessió absent o inaccessible',
        READ_GATE_BOOTSTRAP_MISMATCH:'el pin de sessió no coincideix amb el fitxer desplegat. Revisa app/inc/comprovarSessio.php (FTP binari) i el valor efectiu de SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
        READ_GATE_CONTEXT_PIN:'pin del context de factures absent o invàlid',READ_GATE_CONTEXT_FILE:'fitxer de context absent o inaccessible',
        READ_GATE_CONTEXT_MISMATCH:'el pin del context de factures no coincideix amb el fitxer desplegat. Revisa app/SifInvoiceReadContext.php (FTP binari) i el valor efectiu de SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
        TARGET_CONFIG:'connexió PAY pendent'};
    return reasons[reason]||'àmbit no disponible';
}
function invoiceAccessMessage(c) {
    const data=$('inbox').dataset;
    if(specialistCase(c))return 'El compte independent requereix la consulta general SIF: '+invoiceReadinessMessage(data.invoiceQueryReason)+'.';
    if(data.invoiceContext==='1'&&invoiceScope(c).length!==1) return 'La consulta contextual requereix una matrícula única; cal el visor general per a aquest àmbit.';
    return 'Consulta general: '+invoiceReadinessMessage(data.invoiceQueryReason)+
        '. Consulta contextual: '+invoiceReadinessMessage(data.invoiceContextReason)+'.';

}
async function invoiceQuery(payload) {
    const response=await fetch('/ajax/alumnes/sifFactures.php',{method:'POST',credentials:'same-origin',redirect:'error',
        headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(payload)});
    if(!response.ok) throw refundResponseError(response);
    const result=await response.json();
    if(result?.ok!==true) throw Error();
    return result;
}
async function findCaseInvoice(c, f) {
    const ids=invoiceScope(c);
    if(!invoiceCanQuery(c)||(!ids.length&&!specialistCase(c))||typeof f.number!=='string'||!f.number.trim()||f.number.length>40) throw Error();
    // Require one exact visible number in the native invoice family of the
    // case's enrollments. Do not select by invoice number alone or trust the
    // historical display_json as a document/UUID authorization.
    const expected=f.number.trim().toUpperCase();
    if(specialistCase(c)||$('inbox').dataset.invoiceQuery!=='1'){
        const index=c.invoices.indexOf(f);
        const response=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
            headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':$('inbox').dataset.invoiceCsrf},
            body:JSON.stringify({action:'case_invoice_read',case_id:c.case_id,version:c.version,invoice_index:index})});
        if(!response.ok) throw refundResponseError(response,response.status===403?'CASE_INVOICE_ACCESS':response.status===409?'CASE_INVOICE_SCOPE':'CASE_INVOICE_UNAVAILABLE');
        const view=await response.json(), inv=view.invoice;
        if(view.ok!==true||view.contextual!==true||!invoiceUuid(inv?.uuid_factura)||
            typeof inv.num_visible!=='string'||inv.num_visible.trim().toUpperCase()!==expected||
            inv.tipus_factura!==f.type||!Array.isArray(view.lines)||!Array.isArray(view.documents)) throw Error();
        return view;
    }
    const criteria={num_visible:expected,source_type:'INSCRIPCIO',source_ids:ids};
    if(ids.length===1) criteria.enrollment_offset=0;
    const result=await invoiceQuery({action:'search',criteria,limit:2});
    if(result.has_more!==false||result.count!==1||!Array.isArray(result.results)||result.results.length!==1) throw Error();
    const match=result.results[0];
    if(!invoiceUuid(match?.uuid_factura)||typeof match.num_visible!=='string'||match.num_visible.toUpperCase()!==expected) throw Error();
    const view=await invoiceQuery({action:'view',uuid_factura:match.uuid_factura});
    const inv=view.invoice;
    if(inv?.uuid_factura!==match.uuid_factura||typeof inv.num_visible!=='string'||inv.num_visible.toUpperCase()!==expected
        ||typeof inv.tipus_factura!=='string'||inv.tipus_factura!==match.tipus_factura||inv.tipus_factura!==f.type||!Array.isArray(view.lines)||!Array.isArray(view.documents)) throw Error();
    return view;
}
let receiptPreviewUrl=null;
function releaseReceiptPreview(){if(receiptPreviewUrl!==null){URL.revokeObjectURL(receiptPreviewUrl);receiptPreviewUrl=null;}}
let caseInvoicePdfUrl=null;
function releaseCaseInvoicePdf() {
    if(caseInvoicePdfUrl!==null) {
        URL.revokeObjectURL(caseInvoicePdfUrl);
        caseInvoicePdfUrl=null;
    }
}
// Entry into the established independent manual workspace, not a document
// channel fallback: its own authenticated page and API recheck access.
function caseInvoiceAccountingUrl(inv, development) {
    return development==='1' && invoiceUuid(inv?.uuid_factura)
        ? '/facturacio/factures/crear-factura-manual/#invoice='+encodeURIComponent(inv.uuid_factura)
        : null;
}
// Keep the narrow FAC044 case/version/row binding for a contextual PDF.
// The ordinary, independently authorized UC007 viewer keeps its own route.
function caseInvoicePdfRequest(c,index,view,documentId) {
    if(!view||!Number.isSafeInteger(documentId)||documentId<1||documentId>2147483647) throw Error();
    const headers={'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest'};
    const body={document_id:documentId};
    if(view.contextual===true) {
        const csrf=$('inbox').dataset.invoiceCsrf;
        if(!csrf||!invoiceUuid(c.case_id)||!Number.isSafeInteger(c.version)||c.version<1||c.version>4294967295||
            !Number.isSafeInteger(index)||index<0||index>=c.invoices.length||!invoiceUuid(view.invoice?.uuid_factura)) throw Error();
        headers['X-CSRF-Token']=csrf;
        body.case_context={case_id:c.case_id,version:c.version,invoice_index:index,invoice_uuid:view.invoice.uuid_factura};
    }
    return {method:'POST',credentials:'same-origin',redirect:'error',headers,body:JSON.stringify(body)};
}
function bindInvoiceDocuments(c) {
    const target=$('invoiceResult');
    if(!target) return;
    let generation=0;
    const current=n=>$('modal').open&&$('invoiceResult')===target&&generation===n;
    $('inside').querySelectorAll('[data-invoice-row]').forEach(button=>button.onclick=async()=>{
        if(activeRequest!==null||button.disabled) return;
        const index=Number(button.dataset.invoiceRow), f=c.invoices[index];
        if(!Number.isSafeInteger(index)||!f) return;
        const n=++generation;
        button.disabled=true;
        target.hidden=false;
        releaseCaseInvoicePdf();
        target.textContent='Consultant la factura al SIF…';
        try {
            const view=await findCaseInvoice(c,f);
            if(!current(n)) return;
            const inv=view.invoice;
            const accountingUrl=caseInvoiceAccountingUrl(inv,$('inbox').dataset.manualInvoiceView);
            const docs=view.documents.filter(d=>d?.UUID_FACTURA===inv.uuid_factura && d.TIPUS==='PDF' && ['READY','ARCHIVED'].includes(d.ESTAT)
                && /^[1-9][0-9]{0,9}$/.test(String(d.ID)) && Number(d.ID)<=2147483647);
            const pdfs=[...new Set(docs.map(d=>Number(d.ID)))];
            const rows=view.lines.map(line=>'<tr><td>'+esc(line?.CONCEPTE??'')+'</td><td>'+esc(line?.DETALL??'')+'</td><td>'+esc(line?.TOTAL??'')+'</td></tr>').join('');
            target.innerHTML='<h3>Factura '+esc(inv.num_visible)+'</h3><div class="line">'+esc(inv.tipus_factura)+' · '+esc(inv.data_emissio??'')+
                ' · Total factura: '+esc(inv.totals?.total??'No disponible')+' €</div>'+
                (view.specialist?'<p class="hint">Document fiscal del compte independent. No es mostren línies d’altres titulars.</p>':view.contextual?'<p class="hint">Es mostren només les línies directes d’aquesta matrícula; el total fiscal correspon a la factura completa.</p>':'')+
                (rows?'<table><thead><tr><th>Concepte</th><th>Detall</th><th>Total</th></tr></thead><tbody>'+rows+'</tbody></table>':'')+
                ($('inbox').dataset.invoices==='1'?'<a target="_blank" rel="noopener noreferrer" href="/alumnes/factura/#/uuid/'+inv.uuid_factura+'">Obrir el visor complet</a>':'')+
                (accountingUrl?'<a target="_blank" rel="noopener noreferrer" href="'+esc(accountingUrl)+'">Obrir a Facturació</a>':'')+
                ($('inbox').dataset.invoiceDocument==='1'&&pdfs.length===1?'<button type="button" id="caseInvoicePdf">Veure PDF</button><div id="caseInvoicePreview" hidden></div>':
                    '<p class="hint">'+($('inbox').dataset.invoiceDocument==='1'?'PDF autoritzat no disponible o pendent de verificar.':'Canal de PDF no disponible ('+esc(invoiceReadinessMessage($('inbox').dataset.invoiceDocumentReason))+').')+'</p>')+
                '<p id="caseInvoiceStatus" role="status"></p>';
            if($('caseInvoicePdf')) $('caseInvoicePdf').onclick=async()=>{
                if(!current(n)||activeRequest!==null) return;
                const pdfButton=$('caseInvoicePdf'), status=$('caseInvoiceStatus');
                pdfButton.disabled=true;
                try {
                    const response=await fetch('/ajax/alumnes/sifDocument.php',caseInvoicePdfRequest(c,index,view,pdfs[0]));
                    if(!response.ok||!/^application\/pdf(?:;|$)/i.test(response.headers.get('Content-Type')||'')) throw refundResponseError(response);
                    const blob=await response.blob();
                    if(!current(n)||!blob.size||blob.size>20971520) throw Error();
                    releaseCaseInvoicePdf();
                    const url=URL.createObjectURL(blob);
                    caseInvoicePdfUrl=url;
                    const preview=$('caseInvoicePreview');
                    const frame=document.createElement('iframe');
                    frame.src=url;
                    frame.title='PDF de la factura '+inv.num_visible;
                    frame.className='case-invoice-pdf-frame';
                    const link=document.createElement('a');
                    link.href=url;link.download='factura-'+pdfs[0]+'.pdf';link.textContent='Descarregar PDF';
                    const open=document.createElement('a');
                    open.href=url;open.target='_blank';open.rel='noopener noreferrer';open.textContent='Obrir PDF en una pestanya nova';
                    preview.replaceChildren(link,open,frame);
                    preview.hidden=false;
                    status.textContent='PDF autoritzat disponible.';
                } catch (error) { if(current(n)) status.textContent='No s’ha pogut obrir el PDF autoritzat.'+(error?.refundHint??''); }
                finally { if(current(n)) finishCaseConsultation(pdfButton); }
            };
        } catch (error) { if(current(n)) target.textContent=(({
            CASE_INVOICE_ACCESS:'No tens accés de consulta a l’expedient, a l’alumne o a la factura.',
            CASE_INVOICE_SCOPE:'La factura no coincideix amb una relació única de la matrícula o l’expedient ha canviat. Actualitza la pàgina.',
            CASE_INVOICE_UNAVAILABLE:'La consulta documental de PAY no està disponible. Revisa els diagnòstics del canal contextual.'
        })[error?.message]||'No s’ha pogut identificar una factura SIF única i autoritzada vinculada a aquest expedient. Revisa la relació o l’accés al canal documental.')+(error?.refundHint??''); }
        finally { finishCaseConsultation(button); }
    });
}
function openCase(c) {
    if(activeRequest!==null) return;
    releaseCaseInvoicePdf();releaseReceiptPreview();
    $('title').textContent=courseDisplayName(c);
    $('caseSubtitle').textContent=c.student+' · Expedient '+c.reference;
    const entries=$('inbox').dataset.invoices==='1' && Array.isArray(c.enrollment_ids)
        ? c.enrollment_ids.filter(id=>Number.isSafeInteger(id)&&id>0&&id<=2147483647)
            .map(id=>'<a target="_blank" rel="noopener noreferrer" href="/alumnes/factura/#/enrollment/'+id+'">Obrir el visor de factures · Matrícula '+id+'</a>').join('<br>')
        : '';
    const invoices=c.invoices.map((f,i)=>'<tr><td>'+esc(f.number)+'</td><td>'+esc(f.type)+'</td><td>'+esc(f.related||'—')+'</td><td>'+eur(f.cents)+'</td><td class="invoice-actions">'+
        (invoiceCanQuery(c)?'<button type="button" data-invoice-row="'+i+'">Veure factura</button>':
        '<button type="button" disabled title="Canal de consulta SIF o àmbit documental no disponible">Veure factura</button>')+'</td></tr>').join('');
    const proof=h=>editable && $('inbox').dataset.reconcile==='1' &&
        (specialistCase(c)?['usoc_entity_return','uc004_entity_return','uc004_independent_return'].includes(h.action)&&c.projection_status==='ACKNOWLEDGED':c.manage===true&&['PARTIAL','COMPLETED'].includes(h.action)) && Number.isSafeInteger(h.version)
        ? '<button data-proof="'+h.version+'">Veure justificant</button>':'';
    const transferRecovery=h=>editable && $('inbox').dataset.transferRecovery==='1' && c.manage===true &&
        !staleCases.has(c.case_id) && c.resolution==='TRANSFER_PROJECTION_PENDING' &&
        c.transfer_projection_status==='PENDING' && h.action==='transfer_pending' &&
        h.transfer_projection_status==='PENDING' && Number.isSafeInteger(h.version) &&
        h.version===c.version && h.version>1 && h.version<=4294967295
        ? '<button data-recover="'+h.version+'" data-transfer="1">Recuperar projecció del traspàs</button>':'';
    const recovery=h=>editable && $('inbox').dataset.recovery==='1' && c.manage===true &&
        !staleCases.has(c.case_id) && ['PARTIAL','COMPLETED'].includes(h.action) &&
        ['PENDING','REVIEW'].includes(h.projection_status) && Number.isSafeInteger(h.version) &&
        h.version>0 && h.version<=4294967295
        ? '<button data-recover="'+h.version+'">Recuperar projecció WEB</button>':'';
    const recoverGap=editable && $('inbox').dataset.recovery==='1' && c.manage===true &&
        !staleCases.has(c.case_id) && ['AUTHORIZED','IN_PROGRESS','PARTIAL'].includes(c.state) &&
        Number.isSafeInteger(c.version) && c.version>0 && c.version<=4294967295
        ? '<div class="line"><button id="recoverGap">Recuperar retorn pendent de vincular</button>'+
          '<p class="hint" id="gapStatus" role="status">Comprova si el SIF ja va registrar el retorn. No es farà cap devolució nova.</p></div>':'';
    const log=c.history.map(h=>'<div class="line"><small>'+esc(h.date)+' · '+esc(h.actor)+'</small>'+esc(h.event)+
        (projectionLabels[h.projection_status||h.transfer_projection_status]?'<small>'+projectionLabels[h.projection_status||h.transfer_projection_status]+'</small>':'')+proof(h)+recovery(h)+transferRecovery(h)+'</div>').join('');
    $('detail').innerHTML=`<nav id="tabs" role="tablist" aria-label="Detall de l’expedient"><button>${glyph.Wallet}${canSettle(c)?'Vincular devolució':'Expedient'}</button>
        <button>${glyph.ReceiptText}Factures relacionades</button><button>${glyph.History}Historial</button></nav>
        <div id="inside"><div class="case-meta">${badge(c)}
        <span>${esc(c.course_code)}${c.edition?' · Edició: '+esc(c.edition):''} · ${esc(c.dni)} · ${esc(c.origin)}</span></div>
        <div class="box stats"><div><small>${c.allocation_status==='QUARANTINE_REVIEW'?'Import disponible':['HANDED_OFF','CUSTODY_RESOLVED','CUSTODY_RETURNED','CUSTODY_BALANCE_SETTLED'].includes(c.allocation_status)?'Import pendent de custòdia':c.unallocated_receipt===true?'Cobrament rebut':'Import del cas'}</small><b>${caseAmountLabel(c,c.requested_cents)}</b></div>
        <div><small>Retornat</small><b>${eur(c.confirmed_cents)}</b></div>
        <div><small>${c.resolution==='CHANGE_PENDING'?'Reservat per al canvi':['TRANSFER_PROJECTION_PENDING','TRANSFERRED'].includes(c.resolution)?'Traspassat':c.g===2?'Per decidir':c.g===5?'Import resolt':'Per retornar'}</small><b>${['TRANSFER_PROJECTION_PENDING','TRANSFERRED'].includes(c.resolution)?(c.transferAmountValid?eur(c.transferred_cents):'Revisió'):caseAmountLabel(c,c.g===2||c.g===5?c.value:c.due)}</b></div></div>
        ${c.g<4&&c.g!==2&&c.undecided>0?'<p class="hint">'+eur(c.undecided)+' addicionals reservats per decidir. No són un retorn autoritzat.</p>':''}
        <div data-panel>${workflowAccessNotice(c)}<div id="workflow">${c.state==='DECISION_REQUIRED'&&c.resolution!=='CHANGE_PENDING'?'<h3 class="decision-heading">Què fem amb els diners?</h3>':''}</div>${c.state==='COMPLETED'&&c.g!==4?'<p class="hint">'+((c.usoc_entity_account===true||c.uc004_entity_account===true)?'Cal verificar la conciliació del compte de l’entitat al SIF. No registris un altre retorn.':'No hi ha cap import pendent de retornar. L’expedient es tancarà quan totes les projeccions WEB estiguin confirmades. No registris un altre retorn.')+'</p>':''}${c.state==='DECISION_REQUIRED'&&c.confirmed_cents>0&&c.projection_status!=='ACKNOWLEDGED'?'<p class="hint">El tram autoritzat ja està acreditat. Cal confirmar la projecció WEB abans de decidir sobre la resta reservada.</p>':''}${staleCases.has(c.case_id)?'<p class="hint" role="status">Resultat pendent de verificar. Actualitza la pàgina i consulta l’historial abans de tornar a tramitar el retorn.</p>':''}${c.resolution==='CHANGE_PENDING'?'<p class="hint">Canvi pendent: reserva protegida. Continua pel nou circuit de canvi de curs de Consulta alumne; no es pot tancar des d’aquesta pantalla.</p>':''}${c.resolution==='TRANSFER_PROJECTION_PENDING'?'<p class="hint">Traspàs registrat sense nou retorn. '+(c.transfer_projection_status==='ACKNOWLEDGED'?(c.reserved_cents>0?'La projecció WEB està confirmada; confirma el moviment i mantén el romanent reservat.':'La projecció WEB està confirmada; es pot tancar l’expedient.'):(c.transfer_projection_status==='PENDING'&&editable&&$('inbox').dataset.transferRecovery==='1'&&c.manage?'Pots recuperar la projecció del traspàs des de l’historial, sense repetir el moviment.':'Cal verificar la projecció WEB abans de tancar l’expedient.'))+'</p>':''}${c.transferAmountValid&&c.reserved_cents>0?'<p class="hint">Traspassat: '+eur(c.transferred_cents)+' · Romanent reservat: '+eur(c.reserved_cents)+'</p>':''}<div class="case-facts">${facts(c)}</div><div id="paymentPanel">${payment(c)}</div></div>
        <div data-panel hidden>${entries}<div class="hint">Cobertura fiscal neta · ${Number.isSafeInteger(c.net_coverage_cents)?eur(c.net_coverage_cents):'Pendent de verificació'}</div>${c.fiscal_status==='PENDING_REVIEW'?'<p class="hint">'+((c.usoc_entity_account===true||c.uc004_entity_account===true)?'Cal resoldre el circuit fiscal de l’entitat a Dades de l’expedient.':'Cal revisar els documents al circuit fiscal autoritzat. Aquesta pantalla no emet rectificatives.')+'</p>':''}<div class="invoice-table"><table><thead><tr><th>Document</th><th>Tipus</th><th>Relacionada</th><th>Import</th><th>Acció</th></tr></thead><tbody>${invoices}</tbody></table></div>${invoices?'':'Sense documents visibles'}${invoices&&!invoiceCanQuery(c)?'<p class="hint">'+esc(invoiceAccessMessage(c))+' Els números de l’expedient no acrediten un PDF.</p>':''}<div id="invoiceResult" class="invoice-result" role="status" hidden></div></div>
        <div data-panel hidden>${recoverGap}${log||'Sense anotacions visibles'}<section id="receiptPreview" class="return-review" hidden></section></div></div>
        <footer id="bar"><div id="barActions"></div><button id="barClose" type="button">Tancar</button><button id="modifyReturn" type="button" hidden>Modificar</button><button id="barBack" hidden>Tornar a l’expedient</button>${returnStage(c)&&!specialistCase(c)?'<button id="reviewReturn" class="primary right" disabled>Revisar el retorn</button>':''}<small id="barNotice">${canLink(c)?'Registra o vincula un retorn ja efectuat. Aquesta pantalla no ordena devolucions al banc.':returnStage(c)&&!specialistCase(c)?'El registre del retorn no està disponible per a aquest expedient.':c.state==='DECISION_REQUIRED'?'La decisió no executa cap devolució bancària.':''}</small></footer>`;
    let receiptGeneration=0;
    $('inside').querySelectorAll('[data-proof]').forEach(button=>button.onclick=async()=>{
        if(activeRequest!==null||button.disabled) return;
        button.disabled=true;
        const version=Number(button.dataset.proof), target=$('receiptPreview'), generation=++receiptGeneration;
        try {
            const response=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{'Content-Type':'application/json','X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},
                body:JSON.stringify({action:specialistCase(c)?'download_specialist_receipt':'download_receipt',case_id:c.case_id,version})});
            if(!response.ok) throw Error();
            const file=await response.blob();
            const ext=new Map([['application/pdf','pdf'],['image/png','png'],['image/jpeg','jpg']]).get(file.type);
            if(!ext||!file.size||file.size>4194304) throw Error();
            if(!button.isConnected||!$('modal').open||$('receiptPreview')!==target||generation!==receiptGeneration)return;
            releaseReceiptPreview();
            receiptPreviewUrl=URL.createObjectURL(file);
            const link=document.createElement('a');link.href=receiptPreviewUrl;
            link.download='justificant-'+c.case_id+'-'+version+'.'+ext;link.textContent='Descarregar justificant';
            const media=document.createElement(ext==='pdf'?'iframe':'img');media.src=receiptPreviewUrl;
            if(ext==='pdf'){media.title='Justificant del retorn';media.className='case-invoice-pdf-frame';}
            else{media.alt='Justificant del retorn';media.className='receipt-preview-image';}
            target.replaceChildren(link,media);target.hidden=false;target.scrollIntoView?.({block:'nearest'});
            button.textContent='Veure justificant';
        } catch {
            button.textContent='Justificant no disponible · Torna-ho a provar';
        } finally { finishCaseConsultation(button); }
    });
    if($('recoverGap')) $('recoverGap').onclick=async()=>{
        const request=beginCaseRequest(c);
        if(!request) return;
        const status=$('gapStatus');
        try {
            const response=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{'Content-Type':'application/json','X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},
                body:JSON.stringify({action:'recover_unlinked_registration',case_id:c.case_id,version:c.version})});
            if(response.status===204){location.reload();return;}
            if(response.status===200 && (await response.json()).status==='NO_UNLINKED_REGISTRATION'){
                status.textContent='No consta cap registre UC028 pendent de vincular. Consulta l’historial i actualitza abans de continuar.';
            }else throw Error();
        } catch {
            status.textContent='Recuperació no confirmada. Actualitza i consulta l’historial. No repeteixis el retorn.';
        } finally {
            // An uncertain ACK or even a negative check is not authorization
            // to register a fresh refund. Reload the case before another action.
            endCaseRequest(request,false);
        }
    };
    $('inside').querySelectorAll('[data-recover]').forEach(button=>button.onclick=async()=>{
        const request=beginCaseRequest(c);
        if(!request) return;
        try {
            const response=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{'Content-Type':'application/json','X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},
                body:JSON.stringify({action:button.dataset.transfer==='1'?'recover_transfer_projection':'recover_projection',case_id:c.case_id,version:Number(button.dataset.recover)})});
            if(response.status!==204) throw Error();
            location.reload();
        } catch {
            button.textContent='Projecció no confirmada · Actualitza i revisa '+(button.dataset.transfer==='1'?'aquest traspàs':'aquest retorn');
        } finally {
            // Whether ACK succeeded or the response was lost, reload before
            // another action. Never offer a second monetary return.
            endCaseRequest(request,false);
        }
    });
    const tabs=$('tabs').querySelectorAll('button');
    const panels=$('inside').querySelectorAll('[data-panel]');
    function selectTab(i){
        tabs.forEach((b,j)=>{
            b.classList.toggle('on',i===j);
            b.setAttribute('aria-selected',String(i===j));
            b.tabIndex=i===j?0:-1;
        });
        panels.forEach((el,j)=>el.hidden=i!==j);
        const reviewing=$('returnReview')&&!$('returnReview').hidden;
        $('barActions').hidden=i!==0||reviewing;
        $('modifyReturn').hidden=i!==0||!reviewing;
        $('barClose').hidden=i!==0;
        $('barBack').hidden=i===0;
        $('barNotice').hidden=i!==0;
        if($('reviewReturn')) $('reviewReturn').hidden=i!==0||$('workflow').dataset.editing==='true';
        $('inside').scrollTop=0;
    }
    tabs.forEach((button,i)=>{
        button.id='refundTab'+i;
        button.setAttribute('role','tab');
        button.setAttribute('aria-controls','refundPanel'+i);
        panels[i].id='refundPanel'+i;
        panels[i].setAttribute('role','tabpanel');
        panels[i].setAttribute('aria-labelledby',button.id);
        button.onclick=()=>selectTab(i);
        button.onkeydown=e=>{
            const next={ArrowRight:(i+1)%tabs.length,ArrowLeft:(i+tabs.length-1)%tabs.length,Home:0,End:tabs.length-1}[e.key];
            if(next===undefined||activeRequest!==null)return;
            e.preventDefault();selectTab(next);tabs[next].focus();
        };
    });
    $('barClose').onclick=()=>{if(activeRequest===null)$('modal').close();};
    $('barBack').onclick=()=>{selectTab(0);tabs[0].focus();};
    selectTab(0);
    bindPayment(c);
    bindWorkflow(c);
    bindReceipt(c);
    bindInvoiceDocuments(c);
    $('modal').showModal();
}
$('close').onclick=()=>{if(activeRequest===null)$('modal').close();};
$('modal').oncancel=e=>{if(activeRequest!==null)e.preventDefault();};
$('modal').onclose=()=>{ if(!$('modal').open){releaseCaseInvoicePdf();releaseReceiptPreview();$('detail').textContent='';} };
$('rows').onclick=e=>{ const tr=e.target.closest('[data-row]'); if(tr) openCase(cases[Number(tr.dataset.row)]); };
for (const id of ['menu','cards']) $(id).onclick=e=>{
    const button=e.target.closest('[data-page]');
    if (!button) return;
    page=Number(button.dataset.page);
    $('q').value=$('originFilter').value='';
    draw();
};
for(const origin of new Set(cases.map(c=>c.origin))){
    if(!Array.from($('originFilter').options).some(option=>option.value===origin)){
        const option=document.createElement('option');
        option.value=origin;option.textContent=origin;
        $('originFilter').append(option);
    }
}
$('q').oninput=draw;
$('sort').onchange=$('originFilter').onchange=draw;
draw();
$('status').textContent='';
$('status').hidden=true;
if(editable && $('inbox').dataset.intake==='1'){
    const box=document.createElement('details');
    box.className='refund-tool';
    box.innerHTML='<summary>Importar una prova signada</summary>'+
        '<p>Selecciona el JSON de la prova ja preparada al servidor privat. Només se n’enviarà l’identificador. Aquesta acció no registra cap devolució.</p>'+
        '<input type="file" accept=".json" aria-label="Prova signada preparada">'+
        '<button type="button" disabled>Verificar i importar</button><p class="hint" role="status"></p>';
    $('refund-advanced-tools').append(box);
    $('refund-advanced').hidden=false;
    const input=box.querySelector('input'), submit=box.querySelector('button'), status=box.querySelector('p[role]');
    const selected=()=>/^([a-f0-9]{64})\.json$/.exec(input.files[0]?.name||'')?.[1];
    input.onchange=()=>{
        submit.disabled=!selected();
        status.textContent=submit.disabled?'Selecciona el fitxer JSON amb el nom original.':'';
    };
    submit.onclick=async()=>{
        const id=selected();
        if(!id||submit.disabled)return;
        submit.disabled=input.disabled=true;
        status.textContent='Verificant la prova…';
        try{
            const res=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{'Content-Type':'application/json','X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},
                body:JSON.stringify({action:'import_staged',evidence_id:id})});
            if(res.status!==204)throw Error();
            status.textContent='Prova verificada i importada. Ja pots comprovar el justificant a l’expedient.';
            input.value='';
        }catch{
            status.textContent='Importació sense confirmar. Conserva els fitxers i torna-ho a provar amb la mateixa prova.';
            submit.disabled=false;
        }finally{input.disabled=false;}
    };
}
if(editable && $('refund-operator')){
    const box=$('refund-operator'), preview=$('operatorPreview'), create=$('operatorCreate'), status=$('operatorStatus');
    let review=null, busy=false;
    const select=$('operatorKind');
    const inputs=Array.from(box.querySelectorAll('input,select,textarea'));
    const clear=()=>{review=null;create.hidden=true;status.textContent='';
        $('operatorDuplicateLabel').hidden=select.value!=='DUPLICATE';};
    inputs.forEach(input=>input.addEventListener('input',clear));
    const query=new URLSearchParams(location.search);
    if(query.has('payment')){$('operatorPayment').value=query.get('payment');box.open=true;}
    if(query.has('enrollment')&&/^\d+$/.test(query.get('enrollment'))){$('operatorEnrollment').value=query.get('enrollment');box.open=true;}
    function command(){
        const amount=$('operatorAmount').value.trim().replace(',','.');
        if(!/^\d{1,8}(?:\.\d{1,2})?$/.test(amount))throw Error();
        const [euros,dec='']=amount.split('.');
        const cents=Number(euros)*100+Number(dec.padEnd(2,'0'));
        const id=Number($('operatorEnrollment').value),payment=$('operatorPayment').value.trim(),reason=$('operatorReason').value.trim();
        const duplicate=select.value==='DUPLICATE'?$('operatorDuplicate').value.trim():null;
        if(!Number.isInteger(id)||id<1||id>2147483647||cents<1||cents>2147483647||!payment||!reason||duplicate==='')throw Error();
        return {enrollment_id:id,payment,kind:select.value,duplicate_of:duplicate,cents,reason};
    }
    async function send(confirm){
        if(busy)return;
        let cmd;
        try{cmd=command();}catch{status.textContent='Completa la matrícula, la referència, l’import i el motiu.';return;}
        if(confirm&&(!review||review.command!==JSON.stringify(cmd))){clear();return;}
        busy=true;inputs.forEach(input=>input.disabled=true);preview.disabled=create.disabled=true;
        status.textContent=confirm?'Obrint l’expedient…':'Comprovant cobrament i saldo…';
        try{
            const body={action:confirm?'create_operator_request':'preview_operator_request',...cmd};
            if(confirm)body.review_token=review.token;
            const response=await fetch('/gestio/devolucions/',{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{'Content-Type':'application/json','X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(body)});
            if(!response.ok){
                const r=response.status===409?await response.json().catch(()=>null):null;
                const messages={
                    FAC044_OPERATOR_RECEIPT_NOT_FOUND:'No s’ha trobat un únic cobrament confirmat amb aquesta referència.',
                    FAC044_OPERATOR_RECEIPT_SCOPE:'El cobrament no té una atribució directa i completa a aquesta matrícula i factura.',
                    FAC044_OPERATOR_BALANCE_REVIEW:'El saldo de WEB i PAY o les reserves requereixen conciliació.',
                    FAC044_OPERATOR_AMOUNT_UNAVAILABLE:'L’import supera el saldo lliure del cobrament. Si és el pagament ordinari del curs, tramita una baixa o anul·lació.',
                    FAC044_OPERATOR_PREVIEW_CHANGED:'Les dades han canviat. Torna a comprovar el cobrament.',
                    FAC044_OPERATOR_FENCE_UNAVAILABLE:'La protecció transversal de WEB i PAY no està disponible.',
                    FAC044_OPERATOR_REVIEW:'Aquest cobrament o motiu requereix revisió abans d’obrir l’expedient.'
                };
                if(response.status===409&&r&&Object.hasOwn(messages,r.error_code)){review=null;create.hidden=true;status.textContent=messages[r.error_code]+refundFailureHint(response);return;}
                throw refundResponseError(response);
            }
            const r=await response.json();
            if(['INCORPORATED','REVIEW_EXISTING'].includes(r.status)&&/^[a-f0-9-]{36}$/.test(r.case_id)){
                window.location.hash='cas/'+r.case_id;location.reload();return;
            }
            if(r.status!=='READY_FOR_REVIEW'||confirm||!r.display||!r.review_token)throw Error();
            const d=r.display;
            const invoices=(d.invoices||[]).map(i=>i.number).join(', ');
            status.textContent=[d.student,d.course,d.session_label,invoices,(r.cents/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}),'Pendent de decidir'].filter(Boolean).join(' · ');
            review={command:JSON.stringify(cmd),token:r.review_token};create.hidden=false;
        }catch(error){
            review=null;create.hidden=true;
            status.textContent=(confirm?'Incorporació no confirmada. Comprova de nou el mateix cobrament abans de continuar.':'No es pot reservar aquest import. Revisa la matrícula, el cobrament, el saldo disponible o l’expedient existent.')+(error?.refundHint??'');
        }finally{busy=false;inputs.forEach(input=>input.disabled=false);preview.disabled=create.disabled=false;}
    }
    preview.onclick=()=>send(false);create.onclick=()=>send(true);
}
$('inbox').hidden=false;
// Only resolve cases returned by the authenticated inbox.
function openLinkedCase(){
    const match=/^#cas\/([a-f0-9-]{36})$/.exec(location.hash);
    if(!match) return;
    const c=cases.find(row=>row.case_id===match[1]);
    if(c) openCase(c);
    else {
        $('status').textContent='Expedient no disponible amb els permisos actuals.';
        $('status').hidden=false;
    }
}
openLinkedCase();
window.addEventListener('hashchange',openLinkedCase);
})();
