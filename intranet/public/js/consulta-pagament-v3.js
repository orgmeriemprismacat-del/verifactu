/* #2006. Draft inputs only. Amounts, eligibility, recipient and message come from PAY. */
(function (root) {
    'use strict';
    function cents(input) {
        var match = /^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/.exec(String(input).trim());
        return match ? Number(match[1]) * 100 + Number(((match[2] || '') + '00').slice(0, 2)) : null;
    }
    function euro(value) {
        return Number.isSafeInteger(value) ? (value / 100).toLocaleString('ca-ES', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' €' : 'No disponible';
    }
    // A standalone reminder uses the same server command, with the original
    // terms unchanged. PAY alone verifies eligibility, amount and recipient.
    function reminderCommand(price, paid, mode) {
        var oldPrice = cents(price), oldPaid = cents(paid);
        if (oldPrice === null || oldPrice === 0 || oldPaid === null || String(mode).trim() !== 'Sí') return null;
        return {old_price:oldPrice,old_paid:oldPaid,old_partial:true,price:String(price).trim(),
            partial:true,reason:'',reminder:true,send:true,above_accepted:false};
    }
    function settled(section) {
        var proof=section.closest('.modal-body').data('v12-payment-proof');
        return !!proof && proof.status==='SIF_VERIFIED' && proof.pending_cents===0;
    }
    function mount($, section, connect, focusPrice) {
        var data = section.find('.v3-preview-source');
        if (data.length !== 1 || !section.find('.prisma-edit-payment').length) return;
        function field(key) { return section.find('#prisma-payment-field-' + key).text().trim(); }
        var editor = section.find('#prisma-personal-editor-actions');
        var block = $('<div class="v3-proposal w-100 border rounded p-3 my-2 text-start"></div>').insertBefore(editor);
        if (data.attr('data-terms') !== '1' || !connect) {
            block.append($('<p class="small mb-0"></p>').text('La revisió amb PAY i l’enviament no estan habilitats. Només es poden desar les dades administratives.'));
            return;
        }
        var price = $('<details class="v3-price-edit"></details>').prop('open',focusPrice).appendTo(block);
        $('<summary>Modificar preu</summary>').appendTo(price);
        var tariff = cents(data.attr('data-tariff'));
        var original=field('a_pagar'), originalPartial=field('fraccionat')==='Sí';
        $('<div class="v3-price-reference"></div>').append(
            $('<div>Preu del curs</div>').append($('<strong></strong>').text(euro(tariff))),
            $('<div>A pagar actual</div>').append($('<strong></strong>').text(euro(cents(original))))).appendTo(price);
        var amount = $('<input class="form-control" inputmode="decimal" maxlength="13">').val(original);
        var reason = $('<textarea class="form-control" rows="2" maxlength="500"></textarea>');
        price.append($('<label class="d-block">Nou import a pagar (€)</label>').append(amount),
            $('<label class="d-block mt-2">Motiu del canvi · Obligatori si es modifica el preu</label>').append(reason));
        amount.on('input change',function(){reason.prop('required',cents(amount.val())!==cents(original));});
        $('<p class="small mb-0"></p>').text('Previsualitza la proposta per consultar el nou pendent acreditat abans de desar.').appendTo(price);
        var mail = $('<details class="mt-3 v3-mail-edit"><summary>Fraccionament i correu a l’alumne</summary></details>').prop('open',!focusPrice).appendTo(block);
        var partial = $('<input type="checkbox">').prop('checked', originalPartial);
        var remind = $('<input type="checkbox">');
        mail.append($('<label class="d-block mt-2"></label>').append(partial, ' Pagament fraccionat'),
            $('<label class="d-flex align-items-center gap-2"></label>').append(remind, ' Recorda les dates de pagament'));
        $('<p class="small"></p>').text('El text i el destinatari es previsualitzen amb PAY abans de confirmar l’enviament.').appendTo(mail);
        // A WEB amount alone never establishes debt. PAY validates any new
        // terms. A verified zero balance rules out reminders on unchanged terms.
        function mailAllowed() {
            var proposed=cents(amount.val());
            return partial.prop('checked') && proposed!==null && proposed>0 &&
                !(settled(section) && proposed===cents(original));
        }
        function syncMail() {
            var allowed=mailAllowed();
            remind.parent().toggleClass('d-flex',allowed).prop('hidden',!allowed);
            remind.prop('disabled',!allowed);
            if (!allowed) remind.prop('checked',false);
            return allowed;
        }
        connect({block:block, syncMail:syncMail, mailAllowed:mailAllowed, mode:field('fraccionat'), euro:euro, cents:cents, tariff:tariff,
            resetDraft:function(){amount.val(original);reason.val('').prop('required',false);partial.prop('checked',originalPartial);remind.prop('checked',false);},
            dirty:function(){return cents(amount.val())!==cents(original) || !!reason.val().trim() ||
                partial.prop('checked')!==originalPartial || remind.prop('checked');},
            command:function () {
                return {old_price:cents(field('a_pagar')),old_paid:cents(field('pagament')),
                    old_partial:field('fraccionat') === 'Sí',price:amount.val().trim(),
                    partial:partial.prop('checked'),reason:reason.val().trim(),reminder:remind.prop('checked')};
            }});
    }
    root.PrismaPaymentPreview = {mount: mount, settled: settled, cents: cents, euro: euro, reminderCommand: reminderCommand};
}(window));
