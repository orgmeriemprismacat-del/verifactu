(function () {
    'use strict';
    function amount(raw, paid) {
        const match = /^(\d{1,10})(?:[.,](\d{1,2}))?$/.exec(raw.trim());
        if (!match) return null;
        const cents = Number(match[1])*100 + Number((match[2] || '').padEnd(2, '0'));
        return cents > 0 && cents < paid ? cents : null;
    }
    const euro = n => (n/100).toLocaleString('ca-ES', {minimumFractionDigits:2,maximumFractionDigits:2})+' €';
    function fiscalCents(value) {
        if (typeof value !== 'string' && typeof value !== 'number') return null;
        const m=/^(-?)(0|[1-9][0-9]{0,9})(?:[.,]([0-9]{1,2}))?$/.exec(String(value));
        return m ? (m[1] ? -1 : 1)*(Number(m[2])*100+Number((m[3]||'').padEnd(2,'0'))) : null;
    }
    function validProposal(reply) {
        return reply?.ok===true && reply.phase==='REVIEW' && ['PROPOSED','PREVIEW_ONLY'].includes(reply.proposal_state)
            && typeof reply.number==='string' && !!reply.number.trim()
            && (reply.total==null || fiscalCents(reply.total)!==null);
    }
    // Mirror only the presentation of the existing individual native path.
    // PAY still decides scope, fiscal classification, receipt and reservation.
    function nativeFiscalReview(review, draft) {
        if (!decisionMessage(draft) || draft.paid<=0 || !Array.isArray(review?.documents)) return null;
        const roots=review.documents.filter(doc=>doc?.role==='ROOT');
        if (roots.length!==1 || ['member','unattributed'].includes(roots[0].scope)) return null;
        const rectifications=review.documents.filter(doc=>doc?.role==='RECTIFICATIVE');
        const check=review.native_fiscal_check;
        // Only the authorized server projection may suggest auto emission.
        // Old responses keep the prior, more conservative review flow.
        if (['AUTO','REQUIRED','SCOPE','AMOUNT','RETENTION','CLASSIFICATION','DOCUMENTED'].includes(check)) {
            const auto=check==='AUTO' && ['REFUND_TOTAL','REFUND_PARTIAL'].includes(draft.choice) && rectifications.length===0
                && !invoicedDebtPending(review);
            return {rectificationRequired:check==='REQUIRED'||(check==='AUTO'&&!auto), fiscalConflict:['SCOPE','AMOUNT','RETENTION'].includes(check)?check:null,
                autoRectification:auto,
                classificationRequired:check==='CLASSIFICATION'};
        }
        const rectificationRequired=draft.refund+draft.hold>0 && rectifications.length===0;
        // Mirror only determinate failures of the native owner's amount check.
        // An existing rectification must never be treated as proof of coverage.
        let fiscalConflict=null;
        if (rectifications.length) {
            const original=fiscalCents(roots[0].total);
            const delta=fiscalCents(rectifications[0].total);
            if (rectifications.length!==1 || ['member','unattributed'].includes(rectifications[0].scope)
                || original===null || original<=0 || delta===null || delta>=0 || -delta>original) {
                fiscalConflict='SCOPE';
            } else if (draft.keep<Math.min(draft.paid,original+delta)) {
                fiscalConflict='AMOUNT';
            }
        }
        return {rectificationRequired,fiscalConflict};
    }
    // A pending economic decision or an already invoiced unpaid amount must
    // be classified by Facturació, not presented as an instruction to issue.
    // This is a presentation distinction only; PAY owns the actual treatment.
    function invoicedDebtPending(review) {
        return Number.isSafeInteger(review?.invoiced_outstanding_cents) && review.invoiced_outstanding_cents>0;
    }
    function fiscalTreatmentPending(review,draft) {
        return draft?.choice==='REVIEW' || invoicedDebtPending(review);
    }
    function rectificationNavigationLabel(reply,number) {
        return (fiscalTreatmentPending(reply.review,reply.draft)
            ? 'Revisa la factura a Facturació · ' : 'Preparar rectificativa · ')+number;
    }
    function reviewAuthorityBlocked(review) {
        return Object.hasOwn(review||{},'fiscal_auto_preflight') && review.fiscal_auto_preflight?.ready!==true;
    }
    // The operator navigates to the independent fiscal owner, selecting the
    // original explicitly. This never approves or dispatches a rectification.
    function nativeRectificationNumber(reply) {
        if (reply?.ok!==true || reply.phase!=='REVIEW' || reply.approval_enabled!==true
            || typeof reply.ticket!=='string' || !/^[a-f0-9]{64}$/.test(reply.ticket)
            || typeof reply.withdrawal_reference!=='string' || !/^CANCEL-[a-f0-9]{32}$/.test(reply.withdrawal_reference)
            || reply.fiscal_intent_locked===true || !payLinkClear(reply.review)
            || (reply.review.native_fiscal_check!=null && reply.review.native_fiscal_check!=='REQUIRED')
            || !nativeFiscalReview(reply.review,reply.draft)?.rectificationRequired
            || !reply.review.issues.includes('CLASSIFY')
            || reply.review.issues.some(issue=>['INCOMPLETE','SHARED','MULTIPLE','EXCESS','PAID_WITHOUT_INVOICE'].includes(issue))) return null;
        const original=reply.review.documents.find(doc=>doc?.role==='ROOT');
        return typeof original?.number==='string' && /^[A-Za-z0-9][A-Za-z0-9./_-]{0,39}$/.test(original.number)
            ? original.number : null;
    }
    function signedApplication(reply) {
        if (reply?.ok!==true || reply.phase!=='REVIEW' || reply.approval_enabled!==true
            || typeof reply.ticket!=='string' || !/^[a-f0-9]{64}$/.test(reply.ticket)
            || typeof reply.withdrawal_reference!=='string' || !/^CANCEL-[a-f0-9]{32}$/.test(reply.withdrawal_reference)
            || !Array.isArray(reply.review?.issues) || !decisionMessage(reply.draft)) return null;
        const {issues,documents}=reply.review;
        const native=nativeFiscalReview(reply.review,reply.draft);
        if (reply.review.pay_clear!==true || !Array.isArray(documents) || !documents.some(doc=>doc?.role==='ROOT')
            || issues.some(issue=>['EXCESS','PAID_WITHOUT_INVOICE','PAY_LINK','PAY_BLOCKED','PAY_PERMISSION','PAY_UNAVAILABLE','PAY_IDENTITY'].includes(issue))
            || native?.rectificationRequired===true || native?.fiscalConflict
            || (native?.autoRectification===true && reviewAuthorityBlocked(reply.review))) return null;
        return {ticket:reply.ticket};
    }
    // The operator must recover the same request after ANY unconfirmed apply.
    // A verified 409 can explain a concrete precondition; it is not success.
    function applicationFailure(xhr) {
        const detail=[403,409,422,503].includes(xhr?.status) && xhr.responseJSON?.ok===false
            && typeof xhr.responseJSON.message==='string' && xhr.responseJSON.message.trim()
            ? xhr.responseJSON.message.trim()+' ' : '';
        return detail+'Aplicació no confirmada. Recupera la preparació per comprovar l’estat del SIF abans de repetir.'
            +(detail?'':' Si continua pendent, revisa el cobrament, les factures i els permisos.');
    }
    function reviewLinks(issues) {
        const links = [];
        if (issues.includes('EXCESS')) links.push(['money','Revisa l’excés a Gestió de diners']);
        if (issues.some(issue => ['PAID_WITHOUT_INVOICE','CLASSIFY','RECTIFIED','INCOMPLETE'].includes(issue))) {
            links.push(['invoice','Consulta les factures']);
        }
        return links;
    }
    function documentLabel(doc) {
        const cents=fiscalCents(doc?.total);
        if (!['ROOT','RECTIFICATIVE'].includes(doc?.role) || typeof doc.number!=='string' || !doc.number.trim()) return null;
        const scope=doc.scope==='member'?'Part de la matrícula · '
            :doc.scope==='linked'?'Vinculada a la factura original · '
            :doc.scope==='unattributed'?'Total del document sense atribució individual · ':'';
        return (doc.role==='ROOT'?'Factura ':'Rectificativa ')+doc.number+' · '+scope
            +(cents===null?'Import no acreditat':euro(cents));
    }
    function payLinkDiagnostic(review) {
        if (review?.pay_clear!==false || !Array.isArray(review.issues)
            || !review.issues.some(issue=>['PAY_LINK','PAY_PERMISSION','PAY_UNAVAILABLE','PAY_IDENTITY'].includes(issue))) return null;
        const d=review.pay_diagnostic;
        const labels={
            FENCE_UNQUALIFIED:'La protecció de concurrència dels canals de cobrament encara no està qualificada.',
            INTRA_ACL_UNAVAILABLE:'PAY no ha pogut consultar els permisos vigents de la intranet.',
            CONFIG_FAILED:'La configuració del servei PAY no està disponible.',
            SIF_DB_FAILED:'No s’ha pogut connectar a la base de dades SIF de PAY.',
            AUTH_FAILED:'No s’ha pogut validar la petició interna a PAY.',
            REQUEST_FAILED:'PAY no ha pogut verificar les dades del vincle original.',
            INTRA_DB_FAILED:'PAY no ha pogut connectar a la base de dades de la intranet.',
            WEB_DB_FAILED:'PAY no ha pogut connectar a la base de dades WEB.',
            ACL_FAILED:'PAY no ha pogut validar el permís de gestió del vincle.',
            PREVIEW_FAILED:'PAY no ha pogut consultar el vincle original a WEB i SIF.',
            PAY_RESPONSE_UNVERIFIED:'La resposta del servei PAY no s’ha pogut verificar.',
            LOCAL_PREFLIGHT_FAILED:'La intranet no ha pogut preparar la comprovació autoritzada a PAY.'
        };
        if (!d || typeof d.reason!=='string' || !Object.hasOwn(labels,d.reason)) return null;
        const reference=typeof d.reference==='string' && /^[a-f0-9]{16}$/.test(d.reference) ? ' · Referència: '+d.reference : '';
        return labels[d.reason]+' ('+d.reason+')'+reference;
    }
    function payLinkClear(review) {
        return review?.pay_clear===true && Array.isArray(review.issues)
            && !review.issues.some(issue=>['PAY_LINK','PAY_BLOCKED','PAY_PERMISSION','PAY_UNAVAILABLE','PAY_IDENTITY'].includes(issue));
    }
    function showReview(result, review, approvalEnabled, draft=null) {
        const native=nativeFiscalReview(review,draft);
        const labels = {
            OWNER:'Cal comprovar la procedència del cobrament. Un rebut directe confirmat no requereix un certificat personal.',
            BALANCE:'Els fons atribuïts pel SIF no coincideixen amb el pagament de WEB o no s’han pogut verificar.',
            LOTS:'Cal conciliar els cobraments amb els lots del SIF.',
            INSTALMENTS:Number.isSafeInteger(review.outstanding_cents)&&review.outstanding_cents>0
                ? 'Preu WEB pendent de pagar: '+euro(review.outstanding_cents)+'. '
                    +(review.invoiced_outstanding_cents===0
                        ? 'La factura només cobreix el pagament rebut. La rectificació no inclou cap import no facturat.'
                        : Number.isSafeInteger(review.invoiced_outstanding_cents)&&review.invoiced_outstanding_cents>0
                            ? 'Import ja facturat però no cobrat: '+euro(review.invoiced_outstanding_cents)+'. Cal resoldre el tractament del pendent amb Facturació abans de tramitar la decisió.'
                            : 'Cal revisar les fraccions i la cobertura fiscal existent.')
                : 'Cal revisar les fraccions i el deute pendent.',
            INCOMPLETE:'Cal contrastar les referències de WEB amb la documentació del SIF.',
            SHARED:'Cal atribuir a la inscripció la seva part de la factura compartida.',
            MULTIPLE:'Cal revisar cada factura original per separat.',
            CLASSIFY:native?.autoRectification
                ? (reviewAuthorityBlocked(review)
                    ? 'La rectificativa de '+euro(-draft.refund)+' no es pot tramitar encara. La resta de l’import es manté protegida per la factura original.'
                    : 'En confirmar la decisió econòmica, el SIF comprovarà si pot emetre la rectificativa de '+euro(-draft.refund)+'. La resta de l’import es manté protegida per la factura original.')
                : native?.classificationRequired
                    ? 'Conservar els diners sense rectificativa exigeix una classificació fiscal acreditada sense efecte fiscal.'
                    : native?.rectificationRequired
                ? (invoicedDebtPending(review)
                    ? 'La factura inclou '+euro(review.invoiced_outstanding_cents)+' ja facturats però no cobrats. Facturació ha de determinar i acreditar el tractament fiscal del pendent; la baixa no decideix si s’extingeix el deute ni l’import de la rectificativa. Després, recupera i comprova aquesta mateixa preparació.'
                    : draft?.choice==='REVIEW'
                    ? 'Cal revisar la factura abans de decidir si correspon una rectificativa. No s’ha acordat cap devolució: no emetis un document només per desbloquejar la preparació. Quan Facturació hagi acreditat el tractament fiscal, torna a «Desa i comprova la baixa».'
                    : review.fiscal_auto_document==='MANUAL_REVIEW'
                    ? 'La factura original no està dins l’abast de la rectificació automàtica de baixa. Revisa-la des de Facturació i, si escau, emet la rectificativa corresponent. Després, torna a «Desa i comprova la baixa» per actualitzar aquesta mateixa preparació.'
                    : 'Abans de reservar l’import pendent, Facturació ha de validar i emetre la rectificativa corresponent des del circuit fiscal. Després, torna a «Desa i comprova la baixa» per actualitzar aquesta mateixa preparació.')
                : review.fiscal_auto_document==='UNVERIFIED'
                    ? 'No s’ha pogut verificar la factura original per a la rectificació automàtica. Revisa els documents i recupera la preparació. No s’ha emès cap rectificativa.'
                    : 'Cal validar si correspon emetre una rectificativa.',
            RECTIFIED:native?.fiscalConflict==='AMOUNT'
                ? 'La rectificativa existent no allibera l’import a retornar o reservar de la proposta. Revisa la cobertura fiscal i recupera la mateixa preparació. No emetis una segona rectificativa sense revisar l’original.'
                : native?.fiscalConflict==='RETENTION'
                    ? 'La rectificativa existent no conserva la cobertura fiscal de l’import retingut. Revisa l’original abans de continuar.'
                    : native?.fiscalConflict==='SCOPE'
                    ? 'La rectificativa existent no es pot verificar com a diferència individual vàlida. Revisa els documents abans de continuar.'
                    : 'Ja hi ha rectificatives. Cal comprovar quins imports cobreixen abans de generar-ne cap altra.',
            EXCESS:'El pagament supera el preu del curs. Revisa l’excés a Gestió de diners i concilia els imports abans de continuar.',
            PAID_WITHOUT_INVOICE:'Hi ha un cobrament sense factura emesa al SIF. Revisa la facturació abans de tramitar la decisió. La baixa no emet cap document automàticament.',
            PAY_BLOCKED:'L’enllaç original de PAY ja està bloquejat. Revisa el motiu del bloqueig abans de continuar. La baixa no el desbloquejarà.',
            PAY_PERMISSION:'Consulta de PAY no autoritzada. Revisa la sessió i els permisos de visualització i edició de Bloquejar enllaç de pagament.',
            PAY_UNAVAILABLE:'No s’ha pogut consultar el servei de PAY o els permisos de la intranet. Recupera la preparació quan el servei estigui disponible.',
            PAY_IDENTITY:'El SIF no ha verificat la correspondència entre el pagament original i la matrícula. Revisa el cobrament.',
            PAY_LINK:'No s’ha pogut comprovar l’enllaç original de PAY. Recupera la preparació per tornar-ho a provar.',
            APPROVAL:approvalEnabled === false
                ? 'Aquesta preparació no té habilitada la tramitació econòmica. Es conserva l’esborrany sense reservar diners.'
                : native
                    ? (native.autoRectification
                        ? (reviewAuthorityBlocked(review)
                            ? 'La preparació es conserva sense reservar diners. Cal resoldre el bloqueig fiscal abans de confirmar.'
                            : 'La rectificativa i la reserva s’aplicaran només després de confirmar la decisió i verificar els permisos fiscals i els documents originals.')
                        : native.rectificationRequired
                        ? (fiscalTreatmentPending(review,draft)
                            ? 'La decisió econòmica directa encara no es pot aplicar: falta la resolució fiscal. Es manté la preparació, sense reservar diners ni confirmar la baixa.'
                            : 'La decisió econòmica directa encara no es pot aplicar: falta la resolució fiscal. No cal generar una autorització externa per a aquest recorregut ordinari.')
                        : native.fiscalConflict
                            ? (review.fiscal_auto_document==='UNVERIFIED'
                                ? 'La decisió econòmica directa encara no es pot aplicar: revisa la factura original.'
                                : 'La decisió econòmica directa encara no es pot aplicar: revisa la rectificativa existent.')
                            : 'Gestió o Secretaria pot aplicar la decisió des d’aquesta pantalla. PAY verificarà la factura, el cobrament, el saldo i els permisos vigents. No cal una autorització externa per al recorregut ordinari.')
                    : 'Una persona de Gestió o Secretaria amb permís de visualització i edició pot acreditar la decisió. Quan el SIF disposi de les proves signades, podràs aplicar l’aprovació. Si ja s’ha aplicat, recupera la preparació.'
        };
        const list = document.createElement('ul');
        const add = text => {
            const item = document.createElement('li');
            item.textContent = text;
            list.append(item);
        };
        if(native?.autoRectification===true && reviewAuthorityBlocked(review)){
            const message=review.fiscal_auto_preflight?.message;
            add(typeof message==='string' && message.trim() ? message : 'No s’ha verificat l’autoritat fiscal de PAY.');
            add('Recupera la preparació després de resoldre el bloqueig. No s’ha emès cap rectificativa amb aquesta comprovació.');
        }
        if (payLinkClear(review)) {
            add('No consta bloqueig CURS al SIF en aquesta consulta. Això no acredita que es pugui cobrar ni que s’hagin resolt les comprovacions econòmiques.');
        }
        const split = [['refund','a retornar'],['keep','a conservar'],['hold','pendents de decisió']]
            .filter(([key]) => Number.isSafeInteger(review[key]) && review[key]>0)
            .map(([key,label]) => euro(review[key])+' '+label);
        if (split.length) add('Proposta · '+split.join(' · '));
        for (const doc of Array.isArray(review.documents)?review.documents:[]) {
            const label=documentLabel(doc);
            if (label) add(label);
        }
        for (const issue of Array.isArray(review.issues)?review.issues:[]) {
            if (issue==='APPROVAL' && review.pay_clear===false) continue;
            if (Object.hasOwn(labels,issue)) add(labels[issue]);
            if (['PAY_LINK','PAY_PERMISSION','PAY_UNAVAILABLE','PAY_IDENTITY'].includes(issue)) {
                const diagnostic=payLinkDiagnostic(review);
                if (diagnostic) add(diagnostic);
            }
        }
        if (list.childElementCount) result.append(list);
    }
    function decisionMessage(draft) {
        if (!draft || !Number.isSafeInteger(draft.paid) || draft.paid < 0 || !Number.isSafeInteger(draft.refund) || !Number.isSafeInteger(draft.keep) || !Number.isSafeInteger(draft.hold)
            || draft.refund<0 || draft.keep<0 || draft.hold<0 || draft.refund+draft.keep+draft.hold!==draft.paid
            || draft.hold!==(draft.choice==='REVIEW'?draft.paid:0) || draft.keep!==(draft.choice==='REVIEW'?0:draft.paid-draft.refund)) return null;
        if (draft.paid===0) return draft.choice==='NO_PAYMENT' && draft.refund===0
            ? 'Sense cobrament ni devolució. La baixa no extingeix el deute acreditat.' : null;
        const {paid,refund,choice} = draft;
        if (choice === 'KEEP' && refund === 0) return 'Es conservaran '+euro(paid)+' a la inscripció original.';
        if (choice === 'REVIEW' && refund === 0) return 'Import pendent de decisió: '+euro(paid)+'.';
        if (choice === 'REFUND_TOTAL' && refund === paid) return 'Devolució de '+euro(refund)+' pendent de retorn efectiu.';
        if (choice === 'REFUND_PARTIAL' && Number.isSafeInteger(refund) && refund > 0 && refund < paid) return 'Devolució pendent de '+euro(refund)+'; romanent a origen: '+euro(paid-refund)+'.';
        return null;
    }
    // A lost response must never select another journal or accept a read-only preview.
    function samePreparation(draft, sent) {
        return draft?.paid===sent.expectedPaid && draft.choice===sent.choice
            && draft.reason===sent.reason.trim() && draft.notes===sent.notes.trim() && draft.skip===sent.skip
            && (sent.choice!=='REFUND_PARTIAL' || draft.refund===amount(sent.partial,sent.expectedPaid));
    }
    function validQuota(quota) {
        return ['ALUMNE','ENTITAT'].includes(quota?.payer_role)
            && ['total_cents','paid_cents','pending_cents'].every(key=>Number.isSafeInteger(quota[key])&&quota[key]>=0)
            && quota.total_cents>0 && quota.paid_cents+quota.pending_cents===quota.total_cents
            && typeof quota.invoice_issued==='boolean' && quota.refund_authorized===false
            && (quota.invoice_issued || (quota.payer_role==='ENTITAT' && quota.paid_cents===0));
    }
    function specialistPlan(reply) {
        const parts=reply?.partitions;
        if (!Array.isArray(parts) || !parts.length) return null;
        const usoc=reply.owner==='USOC';
        const roles=new Set();
        let paid=0, cases=0;
        const lines=[];
        for (const part of parts) {
            if (!part || !['receipt_cents','receipt_lots','documents'].every(k=>Number.isSafeInteger(part[k]) && part[k]>=0)
                || (part.receipt_cents===0)!==(part.receipt_lots===0)) return null;
            const role=part.payer_role;
            if (!(usoc ? ['ALUMNE','ENTITAT'] : ['TITULAR_ACREDITAT','SENSE_COBRAMENT']).includes(role)
                || (role!=='TITULAR_ACREDITAT' && roles.has(role))
                || (role==='SENSE_COBRAMENT' && part.receipt_cents!==0)) return null;
            roles.add(role);
            // WEB records the student's share only for USOC.
            if (role!=='ENTITAT') paid+=part.receipt_cents;
            if (part.receipt_cents || part.documents) cases++;
            lines.push(role.replaceAll('_',' ')+' · '+euro(part.receipt_cents)+' · Lots: '+part.receipt_lots+' · Documents fiscals: '+part.documents);
        }
        if ((usoc && !roles.has('ALUMNE')) || !Number.isSafeInteger(paid) || paid!==reply.draft?.paid) return null;
        return {cases,lines};
    }
    function noticeSummary(reply) {
        const states=reply.notice_states;
        if (!states || Array.isArray(states) || typeof states!=='object') return [];
        const labels={ALUMNE:'Correu a l’alumne/a',RESGUARD:'Resguard de l’alumne/a',INSCRIPCIONS:'Inscripcions',
            TUTOR:'Tutoria',RESGUARD_TUTOR:'Resguard de tutoria'};
        const descriptions={PENDING:'Pendent d’enviament',SENDING:'En curs o pendent de conciliació',
            SENT:'Acceptat pel servidor de correu',SENT_QA:'Enviament de prova acceptat',
            FAILED:'Error d’enviament',CANCELLED:'Enviament cancel·lat',REVIEW:'Cal revisar l’enviament'};
        const skipped=reply.recorded_decision?.skip===true || reply.student_notice_skipped===true;
        const lines=[];
        for (const [role,label] of Object.entries(labels)) {
            if (role.includes('TUTOR') && !states.TUTOR && !states.RESGUARD_TUTOR && !reply.tutor_notice_expected) continue;
            const state=states[role];
            const value=typeof state==='string' && Object.hasOwn(descriptions,state)
                ? descriptions[state] : 'Estat d’enviament no verificat';
            lines.push([label,role==='ALUMNE' && skipped ? 'Desactivat' : value]);
        }
        return lines;
    }
    function specialistReceipt(reply) {
        const cases=reply?.specialist_cases;
        if (reply?.ok!==true || reply.phase!=='COMPLETE' || !cases || typeof cases!=='object' || Array.isArray(cases)) return null;
        const lines=[], ids=new Set();
        for (const [role,item] of Object.entries(cases)) {
            const label=role==='STUDENT'?'Alumne':role==='ENTITY'?'Entitat USOC':role==='UNPAID'?'Sense cobrament':
                /^OWNER-[a-f0-9]{64}$/.test(role)?'Titular acreditat':null;
            if (!label || !Number.isSafeInteger(item?.cents) || item.cents<0 || (role==='UNPAID' && item.cents)) return null;
            if (item.case_id===null && item.cents===0) {
                lines.push([label,'Sense expedient econòmic']);
                continue;
            }
            if (typeof item.case_id!=='string' || !/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(item.case_id)
                || ids.has(item.case_id.toLowerCase())) return null;
            ids.add(item.case_id.toLowerCase());
            lines.push([label,item.cents ? euro(item.cents)+' reservats en registrar la baixa' : 'Expedient de revisió fiscal sense cobrament']);
        }
        return lines.length ? {lines,cases:ids.size} : null;
    }
    function specialistReady(reply, specialist) {
        const d=reply?.draft;
        return specialist && reply?.ok===true && reply.phase==='SPECIALIST_READY'
            && ['PACK','GRUP','USOC'].includes(reply.owner) && ['NO_PAYMENT','REVIEW'].includes(d?.choice)
            && decisionMessage(d)!==null && typeof d.reason==='string' && !!d.reason.trim()
            && typeof d.notes==='string' && typeof d.skip==='boolean'
            && typeof reply.ticket==='string' && /^[a-f0-9]{64}$/.test(reply.ticket) && specialistPlan(reply)!==null;
    }
    function recoveredPreparation(reply, sent, specialist) {
        return reply?.ok===true
            && (['PREPARING','REVIEW','READY'].includes(reply.phase) || specialistReady(reply,specialist))
            && samePreparation(reply.draft,sent);
    }
    function recordedSummary(reply) {
        const d=reply?.recorded_decision;
        if (reply?.ok!==true || reply.phase!=='COMPLETE' || typeof reply.withdrawal_reference!=='string'
            || !/^CANCEL-[a-f0-9]{32}$/.test(reply.withdrawal_reference) || !decisionMessage(d)
            || typeof d.reason!=='string' || !d.reason.trim() || typeof d.notes!=='string' || typeof d.skip!=='boolean'
            || reply.expects_case!==['REFUND_TOTAL','REFUND_PARTIAL','REVIEW'].includes(d.choice)) return null;
        const lines=[
            ['Motiu',d.reason],
            ['Tractament econòmic',({
                NO_PAYMENT:'Sense cobrament. La baixa no extingeix cap deute acreditat.',
                KEEP:'Conservar els diners a la inscripció original',
                REFUND_TOTAL:'Devolució total sol·licitada',
                REFUND_PARTIAL:'Devolució parcial sol·licitada',
                REVIEW:'Revisió econòmica sol·licitada'
            })[d.choice]]
        ];
        if (d.paid) lines.push(['Pagat en el moment de la baixa',euro(d.paid)]);
        if (d.refund) lines.push(['Import sol·licitat a retornar',euro(d.refund)]);
        if (d.keep) lines.push(['Import a conservar',euro(d.keep)]);
        if (d.hold) lines.push(['Import a revisar',euro(d.hold)]);
        if (d.notes.trim()) lines.push(['Observacions internes',d.notes]);
        if (!reply.notice_states) lines.push(['Correu a l’alumne/a',d.skip?'Desactivat':'Sol·licitat'],
            ['Avisos interns','Resguard i Inscripcions. Avís a tutoria quan correspongui.']);
        return lines;
    }

    function connect(root, send, update) {
        const get = selector => root.querySelector(selector);
        const result = get('[data-result]');
        if (!result || !send) return;
        const reason = get('#prisma-cancellation-reason');
        const notes = get('#prisma-cancellation-observations');
        const skip = get('#prisma-cancellation-notify');
        const partial = get('#prisma-cancellation-partial');
        const confirm = get('[data-confirm]');
        const prepare = get('[data-prepare]');
        const quotasOnly=prepare?.hasAttribute('data-usoc-quotas')===true;
        const resume = get('[data-resume]');
        const fields = get('fieldset');
        let ticket = null, busy = false, context = null;
        let pendingApplication = null;
        const registeredDraft=get('[data-registered-draft]');
        const retryLabels={
            SPECIALIST_READY:'Continua la mateixa baixa especialitzada',
            BLOCKING_PAY:'Continua la mateixa baixa · Bloqueig de PAY',
            APPLYING:'Comprova la decisió econòmica i continua',
            ACADEMIC:'Continua la baixa acadèmica',
            MOODLE_REVIEW:'Reintenta la retirada de Moodle',
            FINALIZING:'Completa el registre dels avisos'
        };
        const panel = document.createElement('section');
        panel.className = 'border rounded p-3 mt-2';
        panel.hidden = true;
        panel.setAttribute('aria-label','Confirmació de baixa');
        const heading = document.createElement('h3');
        heading.className = 'h6';
        const summary = document.createElement('p');
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-outline-secondary me-2';
        cancel.textContent = 'Cancel·la';
        cancel.dataset.cancelContext = '';
        const accept = document.createElement('button');
        accept.type = 'button';
        accept.className = 'btn btn-primary';
        accept.dataset.acceptContext = '';
        panel.append(heading,summary,cancel,accept);
        confirm.after(panel);
        // Keep the existing controls and callbacks in the common modal footer.
        const body=root.closest('.modal-body');
        const footer=body?.closest('#prisma-modal-academic-enrollment')?.querySelector('.modal-footer');
        let leave;
        if (footer) {
            const actions=document.createElement('div');
            actions.className='pr-withdraw-actions';
            leave=document.createElement('button');
            leave.type='button';
            leave.className='btn btn-outline-secondary';
            leave.dataset.bsDismiss='modal';
            leave.textContent='Cancel·lar';
            actions.append(resume,leave);
            if (prepare) actions.append(prepare);
            actions.append(confirm);
            footer.append(actions);
            const observer=new MutationObserver(()=>{
                if (!body.contains(root)) {
                    actions.remove();
                    observer.disconnect();
                }
            });
            observer.observe(body,{childList:true,subtree:true});
        }
        const documents=get('[data-documents]');
        const tax=get('[data-tax]');
        const webPlaceholder=get('[data-web-invoice-placeholder]');
        function fiscalReview(reply) {
            if (!documents || !tax) return;
            documents.replaceChildren();
            if (webPlaceholder) webPlaceholder.hidden=false;
            tax.hidden=true;
            const review=reply.review;
            if (reply.phase!=='REVIEW' || !Array.isArray(review?.documents) || !Array.isArray(review.issues)) return;
            // prior_invoice describes the whole SIF review, not each invoice.
            const singleRoot=review.documents.filter(doc=>doc?.role==='ROOT').length===1
                && !review.issues.some(issue=>['MULTIPLE','INCOMPLETE'].includes(issue));
            for (const doc of review.documents) {
                const label=documentLabel(doc);
                if (!label) continue;
                const line=document.createElement('p');
                line.className='pr-document';
                line.textContent=label+(singleRoot && reply.prior_invoice===true && doc.role==='ROOT'?' · Emesa abans del cobrament':'')
                    +(reply.review_stored?' · Última comprovació desada':'');
                documents.append(line);
            }
            if (!documents.childElementCount && !review.issues.includes('PAID_WITHOUT_INVOICE')) return;
            if (webPlaceholder && documents.childElementCount) webPlaceholder.hidden=true;
            tax.hidden=false;
            tax.classList.toggle('pr-pending',review.issues.some(issue=>
                ['SHARED','INCOMPLETE','MULTIPLE','RECTIFIED','PAID_WITHOUT_INVOICE','CLASSIFY'].includes(issue)));
            const native=nativeFiscalReview(review,reply.draft);
            tax.textContent=native?.autoRectification
                ? 'Rectificativa prevista · '+euro(-reply.draft.refund)+'. '+(reply.draft.keep>0?euro(reply.draft.keep)+' continuaran protegits per la factura original. ':'')+(reviewAuthorityBlocked(review)?'Emissió pendent de resoldre el bloqueig fiscal.':'S’emetrà només si PAY valida el circuit fiscal en confirmar.')
                : review.issues.includes('PAID_WITHOUT_INVOICE')
                ? 'Cobrament sense factura emesa al SIF. Revisa la facturació abans de continuar.'
                : review.issues.includes('RECTIFIED') ? 'Ja hi ha rectificatives. Revisa la cobertura abans de continuar.'
                : 'Cal revisar la factura abans de decidir si correspon una rectificativa.';
        }
        function closeContext(focus = false) {
            panel.hidden = true;
            if (focus && !confirm.hidden) confirm.focus();
        }
        cancel.addEventListener('click',()=>closeContext(true));
        panel.addEventListener('keydown',event=>{
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                closeContext(true);
            }
        });
        accept.addEventListener('click',()=>{
            if (!panel.hidden && ticket && context && !busy && root.isConnected) submit('confirm',{ticket});
        });
        function invalidate(event) {
            if (event?.target?.closest('[data-grouped-rectification]')) return;
            closeContext();
            context = null;
            ticket = null;
            confirm.hidden = true;
            resume.textContent = 'Recupera la preparació';
            // Keep the invoice visible as history only. Editing invalidates all actions.
            for (const line of documents?.children || []) {
                if (!line.textContent.endsWith(' · Última comprovació desada')) line.append(' · Última comprovació desada');
            }
            if (tax) tax.hidden=true;
            result.classList.remove('alert','alert-danger');
            result.textContent = 'Canvis sense desar. Torna a comprovar la baixa.';
        }
        root.addEventListener('input',invalidate);
        root.addEventListener('change',invalidate);
        function restore(draft) {
            reason.value = draft.reason;
            notes.value = draft.notes;
            skip.checked = draft.skip;
            root.querySelectorAll('input[name=prisma-baixa]').forEach(el => el.checked = el.value === draft.choice);
            if (partial) partial.value = draft.choice === 'REFUND_PARTIAL' ? (draft.refund/100).toFixed(2) : '';
            update();
        }
        function groupedProposal(review) {
            const scope=review.grouped_rectification;
            const currentAmount=fiscalCents(scope?.current_amount);
            if (currentAmount===null || currentAmount<=0) return;
            const form=document.createElement('section');
            form.dataset.groupedRectification='';
            form.className='border rounded p-3 mt-2';
            const title=document.createElement('h3');title.className='h6';
            title.textContent='Proposta de rectificativa agrupada';
            const hint=document.createElement('p');
            hint.textContent='Import fiscal vigent de la matrícula: '+euro(currentAmount)+'. No tramita la baixa ni la devolució.';
            const field=(label,control)=>{
                const wrap=document.createElement('label');wrap.className='d-block mb-2';
                control.className='form-control';wrap.append(label,control);form.append(wrap);return control;
            };
            const select=(options)=>{
                const el=document.createElement('select');
                for(const [value,label] of options){const option=document.createElement('option');option.value=value;option.textContent=label;el.append(option);}
                return el;
            };
            form.append(title,hint);
            const final=field('Import fiscal final d’aquesta matrícula (€)',document.createElement('input'));
            final.inputMode='decimal';final.required=true;
            const mode=field('Modalitat',select([['DIFERENCIES','Per diferències'],['SUBSTITUCIO','Per substitució']]));
            const type=field('Tipus fiscal',select([['','Selecciona el tipus'],['R1','R1'],['R3','R3'],['R4','R4']]));
            const facts=field('Justificació fiscal',document.createElement('textarea'));facts.maxLength=4000;
            const button=document.createElement('button');button.type='button';button.className='btn btn-primary';
            button.textContent='Genera proposta';const feedback=document.createElement('p');feedback.setAttribute('role','status');
            form.append(button,feedback);result.append(form);
            button.addEventListener('click',()=>{
                if(busy || !root.isConnected || !form.isConnected)return;
                const m=/^(\d{1,10})(?:[.,](\d{1,2}))?$/.exec(final.value.trim());
                const cents=m?Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')):null;
                if(cents===null||cents>=currentAmount||!type.value||facts.value.trim().length<12){
                    feedback.textContent='Indica un import final inferior al vigent, el tipus i una justificació fiscal.';return;
                }
                busy=true;
                const controls=[fields,prepare,resume,final,mode,type,facts,button].filter(Boolean);
                const previous=controls.map(control=>control.disabled);
                controls.forEach(control=>control.disabled=true);
                feedback.textContent='Preparant proposta…';
                const restoreControls=()=>{
                    busy=false;
                    controls.forEach((control,i)=>control.disabled=previous[i]);
                    update();
                };
                const request=send('propose_rectification',{final_amount:(cents/100).toFixed(2),mode:mode.value,type:type.value,facts:facts.value.trim()});
                if(!request){restoreControls();return;}
                let validated=false;
                request.done(reply=>{
                    validated=validProposal(reply);
                    if(!validated) {
                        feedback.textContent='Resposta fiscal no confirmada. Recupera la preparació i revisa la factura original abans de repetir.';
                        return;
                    }
                    feedback.textContent=reply.proposal_state==='PROPOSED'
                        ? 'Proposta desada. Recupera-la des de Facturació > Factura manual, seleccionant la factura '+reply.number+'.'
                        : 'Proposta previsualitzada; el mode transitori no permet desar-la. Factura '+reply.number+'.';
                    if(reply.total!=null)feedback.append(' Import document: '+euro(fiscalCents(reply.total))+'.');
                }).fail(xhr=>{feedback.textContent=(xhr.responseJSON?.message||'No s’ha pogut validar la proposta.')+' Recupera la preparació abans de repetir.';})
                    .always(()=>{restoreControls();if(!validated)button.disabled=true;});
            });
        }
        function submit(action,payload,recovering=null) {
            let recoverAfterFailure=false;
            if (busy) return;
            closeContext();
            context = null;
            busy = true;
            result.classList.remove('alert','alert-danger');
            const previousPrepareDisabled = prepare?.disabled;
            if (prepare) prepare.disabled = true;
            resume.disabled = true;
            const request = send(action,payload);
            if (!request) {
                busy = false;
                if (prepare) prepare.disabled = previousPrepareDisabled;
                resume.disabled = false;
                ticket = null;
                confirm.hidden = true;
                result.textContent = 'No s’ha enviat la petició. Recupera la preparació abans de continuar.';
                return;
            }
            fiscalReview({});
            let disabled = fields.disabled;
            if (action==='apply_signed' && !disabled && prepare && !prepare.hidden) {
                pendingApplication=payload.ticket;
                fields.dataset.locked='1';
                prepare.hidden=true;
            }
            fields.disabled = true;
            confirm.hidden = true;
            ticket = null;
            result.textContent = action==='apply_signed' ? 'Comprovant i tramitant la decisió al SIF…' : 'Comprovant la baixa…';
            request.done(reply => {
                if (quotasOnly && (reply?.ok!==true || reply.phase!=='SPECIALIST_REVIEW' || reply.owner!=='USOC'
                    || !Array.isArray(reply.quotas) || reply.quotas.length!==2 || !reply.quotas.every(validQuota)
                    || !reply.quotas.some(q=>q.payer_role==='ENTITAT')
                    || !reply.quotas.some(q=>q.payer_role==='ALUMNE' && q.paid_cents===payload.expectedPaid))) {
                    result.textContent='No s’han pogut verificar les quotes USOC. Torna a consultar la matrícula.';
                    return;
                }
                if (reply?.ok!==true || !['PREPARING','READY','REVIEW','SPECIALIST_REVIEW','SPECIALIST_READY','APPROVED','BLOCKING_PAY','APPLYING','ACADEMIC','MOODLE_REVIEW','FINALIZING','COMPLETE'].includes(reply.phase)) {
                    result.textContent='Resposta no confirmada. Recupera la preparació abans de repetir.';
                    recoverAfterFailure=action==='prepare' && reply?.ok!==false;
                    if (action==='confirm' || action==='apply_signed') { fields.dataset.locked='1'; if(prepare)prepare.hidden=true; }
                    return;
                }
                const finalizing = reply.phase === 'FINALIZING';
                const retry = ['BLOCKING_PAY','APPLYING','ACADEMIC','MOODLE_REVIEW','FINALIZING'].includes(reply.phase);
                const done = reply.phase === 'COMPLETE';
                const ready = reply.phase === 'READY' || reply.phase === 'APPROVED';
                if (retry || done || reply.phase==='APPROVED') {
                    pendingApplication=null;
                    fields.dataset.locked = '1';
                    if (prepare) prepare.hidden = true;
                }
                if (recovering && (retry || done || reply.phase==='APPROVED')) {
                    result.textContent=done ? 'La baixa ja consta com a completada. Recupera la preparació per consultar-ne el resultat.'
                        : 'La tramitació ja ha avançat. Recupera la preparació per revisar l’estat actual abans de continuar.';
                    return;
                }
                if (recovering && !recoveredPreparation(reply,recovering,root.dataset.specialist==='1')) {
                    result.classList.add('alert','alert-danger');
                    result.textContent='No s’ha pogut verificar el desament. Es mantenen els canvis del formulari. Recupera la preparació per consultar l’estat registrat.';
                    return;
                }
                if (reply.phase==='SPECIALIST_REVIEW') {
                    result.textContent='Comprovació especialitzada de '+reply.owner+'. No s’ha desat cap baixa ni reservat diners.';
                    if (Array.isArray(reply.partitions)) for (const part of reply.partitions) {
                        if (!['ALUMNE','ENTITAT','TITULAR_ACREDITAT','SENSE_COBRAMENT'].includes(part.payer_role)
                            || !Number.isSafeInteger(part.receipt_cents) || part.receipt_cents<0
                            || !Number.isSafeInteger(part.receipt_lots) || part.receipt_lots<0
                            || !Number.isSafeInteger(part.documents) || part.documents<0) continue;
                        const line=document.createElement('p');
                        line.textContent=part.payer_role+' · '+(part.receipt_cents/100).toFixed(2)+' € acreditats · '
                            +part.receipt_lots+' lots · '+part.documents+' documents fiscals a revisar';
                        result.append(line);
                    }
                    if (Array.isArray(reply.quotas)) for (const quota of reply.quotas) {
                        if (!validQuota(quota)) continue;
                        const line=document.createElement('p');
                        line.textContent=(quota.payer_role==='ALUMNE'?'Quota de l’alumne':'Quota de l’entitat USOC')
                            +' · '+(quota.total_cents/100).toFixed(2)+' € · Cobrat: '+(quota.paid_cents/100).toFixed(2)
                            +' € · Pendent: '+(quota.pending_cents/100).toFixed(2)+' €'
                            +(quota.invoice_issued?'':' · Factura no emesa')+' · Sense autorització de devolució';
                        result.append(line);
                    }
                    result.append(quotasOnly ? ' Consulta les decisions de cada pagador a l’expedient USOC.'
                        : ' Pendent d’autorització del propietari econòmic i de vinculació a Gestió de devolucions.');
                    return;
                }
                if (reply.draft && (root.dataset.paid==='' || reply.draft.paid !== Number(root.dataset.paid))) {
                    result.textContent = 'Import modificat. Torna a obrir la inscripció.';
                    return;
                }
                if (reply.phase==='SPECIALIST_READY' && !specialistReady(reply,root.dataset.specialist==='1')) {
                    result.textContent='No s’ha pogut validar la preparació especialitzada. Torna a consultar la matrícula.';
                    return;
                }
                if (reply.draft) {
                    const choice = reply.draft.choice;
                    const validChoice = reply.draft.paid === 0 ? decisionMessage(reply.draft)!==null
                        : Array.from(root.querySelectorAll('input[name=prisma-baixa]')).some(el => el.value === choice)
                            && decisionMessage(reply.draft) !== null;
                    if (!validChoice || typeof reply.draft.reason !== 'string' || !reply.draft.reason.trim() || typeof reply.draft.notes !== 'string'
                        || typeof reply.draft.skip !== 'boolean') {
                        result.textContent = 'Preparació incoherent. No es pot confirmar; cal conciliar-la.';
                        return;
                    }
                    // Only a fresh SIF status for the very same pending application
                    // can release a temporary lock after a lost response.
                    if (pendingApplication && action==='resume' && reply.phase==='REVIEW'
                        && reply.review_stored===true && reply.ticket===pendingApplication
                        && reply.approval_enabled===true && Array.isArray(reply.review?.issues)
                        && Array.isArray(reply.review.documents)) {
                        if(reply.fiscal_intent_locked!==true){
                            delete fields.dataset.locked;
                            prepare.hidden=false;
                            disabled=false;
                        }
                        pendingApplication=null;
                    }
                    restore(reply.draft);
                    if(reply.fiscal_intent_locked===true){
                        fields.dataset.locked='1';
                        if(prepare)prepare.hidden=true;
                    }
                    if (registeredDraft) registeredDraft.hidden=!['BLOCKING_PAY','ACADEMIC','MOODLE_REVIEW'].includes(reply.phase);
                }
                if (reply.phase==='SPECIALIST_READY') {
                    const plan=specialistPlan(reply);
                    ticket=reply.ticket; context={phase:reply.phase,draft:reply.draft,retry:action==='resume',plan};
                    confirm.hidden=false;confirm.textContent='Confirma la baixa';
                    fields.dataset.locked='1';if(prepare)prepare.hidden=true;
                    result.textContent='Preparació validada · '+reply.owner+'. '+(plan.cases
                        ? 'Expedients previstos a Gestió de devolucions: '+plan.cases+'.'
                        : 'Sense cobraments ni documents fiscals. No es preveu cap expedient econòmic.')
                        +' Cap devolució ni rectificativa automàtica.';
                    for(const text of plan.lines){
                        const line=document.createElement('p');line.textContent=text;result.append(line);
                    }
                    return;
                }
                if (registeredDraft && !reply.draft) registeredDraft.hidden=true;
                const economic = decisionMessage(reply.draft);
                const payPending=ready && action==='resume' && (reply.withdrawal_reference || reply.pay_check)
                    && (reply.pay_check?.pay_clear!==true || !Array.isArray(reply.pay_check.issues)
                        || reply.pay_check.issues.length!==0);
                if (!payPending && (ready || retry) && typeof reply.ticket==='string' && /^[a-f0-9]{64}$/.test(reply.ticket) && (economic || finalizing) && (reply.phase!=='READY' || reply.draft?.paid===0)) {
                    ticket = reply.ticket;
                    context = {phase:reply.phase,draft:reply.draft || null,retry};
                    confirm.hidden = false;
                    confirm.textContent = retry ? retryLabels[reply.phase] : 'Confirma la baixa';
                }
                fiscalReview(reply);
                if (leave) leave.textContent =
                    done || retry || reply.phase==='APPROVED' ? 'Tanca' : 'Cancel·lar';
                const messages = {
                    APPROVED:economic ? 'Decisió econòmica validada pel SIF. '+economic+' Confirmar tramitarà la baixa acadèmica i el bloqueig de PAY.' : 'Decisió econòmica incompleta o incoherent. Recupera la preparació abans de confirmar.',
                    READY:'Sense cobrament ni factura al SIF. Comprova que no hi hagi cap deute exigible ni operació en curs. Confirmar bloquejarà l’enllaç PAY i tramitarà la baixa.',
                    REVIEW:'Preparació desada. Cal revisar l’economia o la facturació. No s’ha tramitat la baixa ni reservat diners.',
                    COMPLETE:'Baixa acadèmica registrada. Això no confirma cap retorn ni traspàs. Consulta l’expedient econòmic i les factures relacionades, si escau, per comprovar-ne els estats independents.',
                    PREPARING:reply.sif_status==='unverified'
                        ? 'Esborrany recuperat de WEB. No s’ha pogut verificar l’expedient al SIF. Torna a recuperar la preparació abans de modificar-la.'
                        : reply.sif_status==='absent'
                            ? 'Esborrany recuperat de WEB. Encara no hi ha expedient al SIF. Prem «Desa i comprova la baixa» per completar la comprovació.'
                            : 'Esborrany recuperat. Torna a comprovar la baixa.',
                    FINALIZING:'Baixa acadèmica i accés confirmats. Continua només per completar el registre dels avisos; no es tornarà a gestionar cap import.',
                    BLOCKING_PAY:'Baixa registrada a WEB. Cal confirmar el bloqueig de l’enllaç de PAY abans de completar la retirada d’accés.',
                    APPLYING:'Cal comprovar la decisió econòmica al SIF abans de continuar amb la mateixa baixa.',
                    ACADEMIC:'Cal comprovar fins on ha arribat la baixa acadèmica i completar els passos pendents.',
                    MOODLE_REVIEW:ticket ? 'Baixa registrada a WEB. Queda pendent retirar l’accés a Moodle.' : 'Baixa registrada a WEB. Recupera la preparació per reintentar la retirada de Moodle.'
                };
                if (reply.phase==='PREPARING' && reply.sif_status==='unverified') {
                    result.classList.add('alert','alert-danger');
                }
                const issues = Array.isArray(reply.review?.issues) ? reply.review.issues : [];
                const linkState=reply.phase==='REVIEW' ? reply.review : reply.pay_check;
                const history=body?.querySelector('[data-baixa-pay-state]');
                if (history && typeof linkState?.pay_clear==='boolean') {
                    history.textContent=payLinkClear(linkState) && !payPending
                        ? 'No consta bloqueig CURS al SIF. Això no acredita que es pugui cobrar.'
                        : Array.isArray(linkState.issues) && linkState.issues.includes('PAY_BLOCKED') ? 'Bloqueig CURS registrat al SIF.'
                        : payLinkDiagnostic(linkState) || 'No s’ha pogut verificar el bloqueig de PAY.';
                }
                if (payPending) {
                    result.classList.add('alert','alert-danger');
                    messages[reply.phase]=(reply.phase==='APPROVED'
                        ? 'El SIF manté la decisió econòmica aprovada. ' : 'Preparació recuperada. ')
                        +'Cal verificar l’enllaç de PAY abans de confirmar la baixa acadèmica.';
                }
                resume.textContent = payPending || (reply.phase==='REVIEW' && reply.review?.pay_clear===false)
                    ? 'Recupera la preparació i torna a comprovar PAY'
                    : reply.phase==='REVIEW' && reply.approval_enabled === true && issues.includes('APPROVAL')
                        ? (nativeFiscalReview(reply.review,reply.draft)?'Recupera la preparació i comprova l’estat':'Recupera la preparació i comprova l’aprovació')
                        : registeredDraft ? 'Recupera l’estat de la baixa' : 'Recupera la preparació';
                result.textContent = (recovering ? 'No s’ha rebut la resposta al desament. S’ha recuperat la mateixa preparació de WEB. ' : '')
                    + (messages[reply.phase] || 'Operació iniciada. Continua la mateixa baixa.')
                    + (reply.prior_invoice ? ' Hi ha factura prèvia al cobrament.' : '')
                    + (Number.isInteger(reply.invoices) ? ' Factures relacionades al SIF · '+reply.invoices : '');
                if (done) {
                    const receipt=specialistReceipt(reply);
                    const lines=receipt?.lines || recordedSummary(reply);
                    const preflight=body?.querySelector("[data-baixa-preflight]");
                    if (preflight) preflight.hidden=true;
                    const draftCard=get('.pr-draft');
                    if (draftCard) draftCard.hidden=true;
                    if (lines) {
                        result.replaceChildren();
                        const title=document.createElement('h3');
                        title.textContent='Baixa acadèmica registrada';
                        const list=document.createElement('dl');
                        list.className='pr-recorded';
                        for (const [label,value] of lines.concat(noticeSummary(reply))) {
                            const term=document.createElement('dt');
                            const detail=document.createElement('dd');
                            term.textContent=label;
                            detail.textContent=value;
                            list.append(term,detail);
                        }
                        const status=document.createElement('p');
                        status.textContent=receipt && !receipt.cases
                            ? 'La baixa no ha obert cap expedient econòmic. Aquest resum no acredita el lliurament dels correus.'
                            : receipt?.cases || reply.expects_case
                            ? 'Consulta l’estat actual a Gestió de devolucions. Aquest resum no acredita un retorn efectiu ni el lliurament dels correus.'
                            : 'Aquest resum recull la decisió registrada. No acredita cap traspàs ni el lliurament dels correus.';
                        result.append(title,list,status);
                    }
                    if (lines && reply.notice_states) {
                        resume.hidden=false;
                        resume.textContent='Actualitza els avisos';
                    } else if (leave) resume.hidden=true;
                    if (leave) {
                        leave.className='btn btn-primary';
                        leave.textContent='Tanca';
                    }
                }
                if (typeof reply.withdrawal_reference === 'string' && /^CANCEL-[a-f0-9]{32}$/.test(reply.withdrawal_reference)) {
                    const reference = document.createElement('p');
                    reference.className = 'small mt-2 mb-1';
                    reference.textContent = 'Referència de baixa · '+reply.withdrawal_reference;
                    result.append(reference);
                }
                if (payPending && reply.pay_check?.pay_clear===false) showReview(result,reply.pay_check,false);
                if (reply.phase==='REVIEW' && reply.review) {
                    if(reply.fiscal_intent_locked===true)
                        result.append(' Hi ha una tramitació fiscal iniciada. Es manté la decisió original; recupera i aplica la mateixa baixa, sense canviar-ne els imports. Si no s’ha executat la proposta fiscal, es tornarà a validar; si ja hi ha document, es conciliarà sense duplicar-lo.');
                    if (reply.review_stored === true && reply.fiscal_intent_locked!==true) {
                        result.append(' Dades de l’última comprovació desada. Si has resolt la factura o el cobrament, prem «Desa i comprova la baixa» per actualitzar aquesta preparació, sense crear-ne una de nova.');
                    }
                    showReview(result,reply.review,reply.approval_enabled,reply.draft);
                    for (const [view,label] of reviewLinks(issues)) {
                        const action = document.createElement('button');
                        action.type = 'button';
                        action.className = 'btn btn-outline-secondary me-2';
                        action.dataset.baixaReview = view;
                        action.textContent = label;
                        result.append(action);
                    }
                    const originalNumber=nativeRectificationNumber(reply);
                    if (originalNumber && !pendingApplication) {
                        const action=document.createElement('a');
                        action.className=fiscalTreatmentPending(reply.review,reply.draft)?'btn btn-outline-secondary me-2':'btn btn-primary me-2';
                        action.href='/facturacio/factures/crear-factura-manual/#rectify='+encodeURIComponent(originalNumber);
                        action.target='_blank';action.rel='noopener noreferrer';
                        action.textContent=rectificationNavigationLabel(reply,originalNumber);
                        result.append(action);
                    }
                    const application=pendingApplication ? null : signedApplication(reply);
                    if (application) {
                        const details=document.createElement('details');
                        const title=document.createElement('summary');
                        title.textContent='Tramita la decisió de baixa';
                        const hint=document.createElement('p');
                        const auto=nativeFiscalReview(reply.review,reply.draft)?.autoRectification===true;
                        hint.textContent=decisionMessage(reply.draft)+(auto?' Es demana una rectificativa de '+euro(-reply.draft.refund)+' amb '+euro(reply.draft.keep)+' de cobertura fiscal restant. ':' ')+'El SIF comprovarà el cobrament i els documents fiscals i aplicarà la decisió econòmica, inclosa la reserva si correspon. No s’executarà cap retorn ni es tramitarà la baixa acadèmica fins a la fase corresponent.';
                        const apply=document.createElement('button');
                        apply.type='button';
                        apply.className='btn btn-primary';
                        apply.dataset.baixaApply='';
                        apply.textContent=reply.fiscal_intent_locked===true?'Recupera i aplica la decisió econòmica':auto?'Confirma la decisió i emet la rectificativa':'Verifica i aplica la decisió econòmica';
                        apply.addEventListener('click',()=>{
                            if (!busy && !apply.disabled && root.dataset.reservationBlocked !== '1'
                                && result.contains(apply) && root.isConnected) submit('apply_signed',application);
                        });
                        details.append(title,hint,apply);
                        result.append(details);
                    }
                    groupedProposal(reply.review);
                }
                else if (reply.phase==='REVIEW' && action==='resume') result.append(' Torna a comprovar la baixa per actualitzar les dades del SIF.');
            }).fail(xhr => {
                result.classList.add('alert','alert-danger');
                if (quotasOnly) {
                    result.textContent=xhr.responseJSON?.message || 'No s’han pogut consultar les quotes USOC. Torna-ho a provar.';
                    return;
                }
                // Recover once by reading WEB. Never replay a mutation or retry an explicit refusal.
                recoverAfterFailure=action==='prepare' && !xhr.responseJSON
                    && (xhr.status===0 || xhr.status===200 || xhr.status>=500);
                // A failed confirmation may already have committed. Require recovery, not a new edit.
                if (action === 'confirm' || action === 'apply_signed') {
                    fields.dataset.locked = '1';
                    if (prepare) prepare.hidden = true;
                }
                if (action==='apply_signed') {
                    result.textContent=applicationFailure(xhr);
                    return;
                }
                result.textContent = xhr.responseJSON?.message || 'Resposta no confirmada. Recupera la preparació abans de repetir.';
            }).always(() => {
                busy = false;
                if (prepare) prepare.disabled = previousPrepareDisabled;
                if (footer && root.isConnected) {
                    result.focus({preventScroll:true});
                    if (leave.classList.contains('btn-primary')) body.scrollTop=0;
                    else result.scrollIntoView({block:'nearest'});
                }
                resume.disabled = false;
                fields.disabled = disabled || fields.dataset.locked === '1';
                update();
                if (recoverAfterFailure && root.isConnected) submit('resume',{},payload);
            });
        }
        if (prepare) prepare.addEventListener('click',() => {
            if (root.dataset.reservationBlocked === '1') return;
            if (root.dataset.paid==='' || !Number.isSafeInteger(Number(root.dataset.paid)) || Number(root.dataset.paid)<0) {result.textContent='Pagament no acreditat. Torna a consultar la matrícula.';return;}
            if (quotasOnly) {
                submit('prepare',{expectedPaid:Number(root.dataset.paid),quotasOnly:true});
                return;
            }
            if (!reason.value.trim()) { reason.focus(); result.textContent='Indica el motiu de baixa.'; return; }
            if (partial && !partial.reportValidity()) return;
            if (notes.required && !notes.value.trim()) {
                notes.focus();
                result.textContent='Documenta l’acord i les condicions per conservar els diners.';
                return;
            }
            submit('prepare',{expectedPaid:Number(root.dataset.paid),reason:reason.value,notes:notes.value,skip:skip.checked,
                choice:get('input[name=prisma-baixa]:checked')?.value || 'NO_PAYMENT',
                partial:partial && !partial.disabled ? partial.value.trim() : ''});
        });
        resume.addEventListener('click',() => submit('resume',{}));
        confirm.addEventListener('click',() => {
            if (!ticket || !context || busy) return;
            const {phase,draft,retry} = context;
            heading.textContent = retry ? retryLabels[phase] : 'Confirma la baixa de curs';
            accept.textContent = heading.textContent;
            let message = retry
                ? 'Es reprendrà la mateixa operació, sense iniciar una baixa nova.'
                : 'Es tramitarà la baixa acadèmica i el bloqueig de l’enllaç PAY.';
            if (phase === 'SPECIALIST_READY') {
                message='Es tramitarà només aquesta matrícula. '+(context.plan.cases
                    ? 'Expedients previstos a Gestió de devolucions: '+context.plan.cases+'.'
                    : 'No s’obrirà cap expedient econòmic.')
                    +' No es retornarà ni rectificarà cap import automàticament.\n'+context.plan.lines.join('\n');
            }
            if (phase === 'FINALIZING') message = 'Només es completarà el registre dels avisos de la baixa ja confirmada. No es repetirà la baixa, la retirada de Moodle ni cap moviment econòmic.';
            if (phase === 'BLOCKING_PAY') message += ' Es tornarà a verificar el bloqueig de l’enllaç original de PAY abans de continuar amb Moodle.';
            if (phase === 'MOODLE_REVIEW') message += ' La baixa WEB ja està registrada; cal completar la retirada de Moodle.';
            if (phase === 'READY') message += ' Sense cobrament ni factura al SIF.';
            if (!retry && phase !== 'SPECIALIST_READY') {
                message += ' Es revisarà la retirada dels accessos a Moodle. Els avisos interns a Resguard i Inscripcions es mantenen.';
            }
            if (draft) {
                message += '\nMotiu: '+draft.reason+'.';
                if (draft.notes) message += '\nObservacions internes: '+draft.notes;
                const economic = decisionMessage(draft);
                if (economic && phase !== 'SPECIALIST_READY') message += '\n'+economic;
                message += draft.skip ? ' No s’avisarà l’alumne; els avisos interns i de tutoria segueixen les seves regles.' : ' Es manté la notificació a l’alumne segons el circuit aplicable.';
            }
            summary.textContent = message;
            panel.hidden = false;
            cancel.focus();
        });
    }
    function init(container, send) {
        const root = container.querySelector('.pr-baixa');
        if (!root || root.dataset.ready) return;
        root.dataset.ready = '1';
        const find = selector => root.querySelector(selector);
        const paid = root.dataset.paid === '' ? null : Number(root.dataset.paid);
        const input = find('#prisma-cancellation-partial');
        const student = find('[data-student]');
        const refunds = root.nextElementSibling?.matches('details.pr-baixa-cases') ? root.nextElementSibling : null;
        const showRefunds = find('[data-show-refunds]');
        // The command footer can move outside the modal body after init.
        const prepareButton = find('[data-prepare]');
        refunds?.addEventListener('baixa-reservations', update);
        if (refunds && showRefunds) showRefunds.addEventListener('click', () => {
            if (!refunds.isConnected || root.nextElementSibling !== refunds) return;
            refunds.open = true;
            const summary = refunds.querySelector('summary');
            summary?.focus();
            summary?.scrollIntoView?.({block:'center'});
        });
        function update() {
            const key = paid ? find('input[name=prisma-baixa]:checked')?.value : 'NO_PAYMENT';
            if (!key) return;
            const locked=find('fieldset')?.dataset.locked==='1';
            const reserved = paid > 0 && !locked && root.dataset.specialist !== '1'
                && !find('[data-registered-draft]') && refunds?.dataset.reserved === '1';
            root.dataset.reservationBlocked = reserved ? '1' : '0';
            if (prepareButton && !locked) prepareButton.hidden = reserved;
            // A reservation can arrive after the initial review. Invalidate the
            // previously offered economic action; only a new check may offer it again.
            if (reserved) {
                for (const apply of root.querySelectorAll('[data-baixa-apply]')) {
                    apply.disabled=true;
                    if (!apply.nextElementSibling?.matches('[data-baixa-reservation-warning]')) {
                        const warning=document.createElement('p');
                        warning.dataset.baixaReservationWarning='';
                        warning.className='pr-debt mt-2 mb-0';
                        warning.setAttribute('role','status');
                        warning.textContent='S’ha detectat una reserva. Revisa-la i recupera la preparació abans de tornar a tramitar la decisió.';
                        apply.after(warning);
                    }
                }
            }
            const options = find('.pr-options')?.closest('fieldset');
            if (options) options.hidden = reserved;
            if (student) student.hidden = reserved;
            const partial = key === 'REFUND_PARTIAL';
            const keepsFunds = !reserved && (key === 'KEEP' || partial);
            const notes = find('#prisma-cancellation-observations');
            const agreement = find('#prisma-cancellation-agreement');
            notes.required = keepsFunds;
            const required = find('[data-agreement-required]');
            if (required) required.hidden = !keepsFunds;
            if (agreement) agreement.hidden = !keepsFunds;
            if (input) {
                find('[data-partial]').hidden = reserved || !partial;
                input.disabled = reserved || !partial;
                input.required = partial;
                if (!partial) input.value = '';
            }
            const value = partial ? amount(input.value,paid) : paid;
            const invalid = partial && value === null;
            const warning = invalid ? 'Indica un import superior a zero i inferior a '+euro(paid)+'.' : '';
            if (input) input.setCustomValidity(warning);
            const limit = find('[data-refund-limit]');
            if (limit) {
                limit.hidden = !partial;
                limit.textContent = partial ? 'Import inferior a '+euro(paid) : '';
            }
            let info = '';
            let reserve='';
            if (key === 'KEEP') info = 'Es proposa conservar '+euro(paid)+' a la inscripció original. Cal documentar l’acord abans de tramitar la baixa.';
            if (key === 'REVIEW') {
                info='La preparació no bloqueja els diners ni retira l’accés al curs. Cal validar la reserva abans de confirmar la baixa acadèmica.';
                reserve='Import a reservar a Gestió de devolucions · '+euro(paid)+'. El retorn queda pendent de decisió.';
            }
            if (partial || key === 'REFUND_TOTAL') {
                info = warning || 'L’import pagat no es reduirà fins que el retorn sigui efectiu.';
                if (!invalid) reserve='Proposta de devolució de '+euro(value)+' a Gestió de devolucions, pendent d’aprovació i retorn.'
                    +(partial ? ' Es conservaran '+euro(paid-value)+' a la inscripció original.' : '');
            }
            if (root.dataset.specialist === '1' && paid) {
                info = 'Cal verificar els titulars i els cobraments de la família de pagament. La baixa individual només permet deixar la decisió pendent. No autoritza cap devolució.';
                reserve='';
            }
            if (reserved) {
                info = 'Hi ha diners reservats en un expedient d’aquesta matrícula. Revisa la reserva a Gestió de devolucions abans de preparar una nova baixa.';
                reserve = '';
            }
            const guidance=find('[data-guidance]');
            const split=find('[data-reserve]');
            if (guidance && split) {
                guidance.textContent=locked?'':info;
                split.textContent=locked?'':reserve;
                split.hidden=locked || !reserve;
            } else {
                find('[data-info]').textContent=locked?'':[info,reserve].filter(Boolean).join(' ');
            }
            if (showRefunds) showRefunds.hidden = !refunds || locked || (!reserved && !['REFUND_TOTAL','REFUND_PARTIAL','REVIEW'].includes(key));
            if (!student || reserved) return;
            const preview = student.querySelector('[data-preview-content]');
            const hint = student.querySelector('[data-preview-warning]');
            student.hidden = invalid && !(preview && hint);
            if (preview && hint) {
                preview.hidden = invalid;
                hint.hidden = !invalid;
                hint.textContent = invalid ? 'Introdueix un import superior a 0 € i inferior a '+euro(paid)+' per veure el correu.' : '';
            }
            const label = student.querySelector('summary');
            if (label) label.textContent = find('#prisma-cancellation-notify').checked
                ? 'Correu a l’alumne/a desactivat · Veure esborrany' : 'Previsualitza el correu a l’alumne/a';
            student.querySelectorAll('[data-mail]').forEach(node => node.hidden = invalid || node.dataset.mail !== key);
            student.querySelectorAll('[data-refund]').forEach(node => node.textContent = invalid ? '' : euro(value));
            student.querySelectorAll('[data-rest]').forEach(node => node.textContent = invalid ? '' : euro(paid-value));
        }
        root.addEventListener('input',update);
        root.addEventListener('change',update);
        update();
        connect(root,send,update);
    }
    window.PrismaBaixa = {init};
})();

