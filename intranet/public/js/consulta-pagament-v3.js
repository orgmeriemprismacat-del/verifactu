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
        if (oldPrice === null || oldPaid === null || String(mode).trim() !== 'Sí') return null;
        return {old_price:oldPrice,old_paid:oldPaid,old_partial:true,price:String(price).trim(),
            partial:true,reason:'',reminder:true,send:true,above_accepted:false};
    }
    function mount($, section, connect) {
        var data = section.find('.v3-preview-source');
        if (data.length !== 1 || !section.find('.prisma-edit-payment').length) return;
        function field(key) { return section.find('#prisma-payment-field-' + key).text().trim(); }
        var editor = section.find('#prisma-personal-editor-actions');
        var block = $('<div class="v3-proposal w-100 border rounded p-3 my-2 text-start"></div>').insertBefore(editor);
        $('<h3 class="h6">Condicions de pagament i recordatori</h3>').appendTo(block);
        if (data.attr('data-terms') !== '1' || !connect) {
            block.append($('<p class="small mb-0"></p>').text('La revisió amb PAY i l’enviament no estan habilitats. Només es poden desar les dades administratives.'));
            return;
        }
        var price = $('<details open><summary>Modificar preu</summary></details>').appendTo(block);
        var tariff = data.attr('data-tariff');
        $('<p class="my-2"></p>').text('Tarifa WEB de referència · ' + (tariff ? tariff + ' €' : 'No disponible')).appendTo(price);
        var amount = $('<input class="form-control" inputmode="decimal" maxlength="13">').val(field('a_pagar'));
        var reason = $('<textarea class="form-control" rows="2" maxlength="500"></textarea>');
        price.append($('<label class="d-block">Nou import a pagar (€)</label>').append(amount),
            $('<label class="d-block mt-2">Motiu del canvi</label>').append(reason));
        $('<p class="small"></p>').text('PAY revisarà l’import, el pendent i les condicions. No es calcula cap diferència al navegador.').appendTo(price);
        $('<button type="button" class="btn btn-outline-success">Obre Gestió de diners</button>').appendTo(price).on('click', function () {
            section.children('.v3-wallet').trigger('click');
        });
        var mail = $('<details open class="mt-3"><summary>Fraccionament i correu a l’alumne</summary></details>').appendTo(block);
        var partial = $('<input type="checkbox">').prop('checked', field('fraccionat') === 'Sí');
        var remind = $('<input type="checkbox">');
        mail.append($('<label class="d-block mt-2"></label>').append(partial, ' Pagament fraccionat'),
            $('<label class="d-flex align-items-center gap-2"></label>').append(remind, ' Recorda les dates de pagament'));
        $('<p class="small"></p>').text('El text i el destinatari es previsualitzen amb PAY abans de confirmar l’enviament.').appendTo(mail);
        connect({block:block, mode:field('fraccionat'), euro:euro, cents:cents,
            command:function () {
                return {old_price:cents(field('a_pagar')),old_paid:cents(field('pagament')),
                    old_partial:field('fraccionat') === 'Sí',price:amount.val().trim(),
                    partial:partial.prop('checked'),reason:reason.val().trim(),reminder:remind.prop('checked')};
            }});
    }
    root.PrismaPaymentPreview = {mount: mount, cents: cents, euro: euro, reminderCommand: reminderCommand};
}(window));
