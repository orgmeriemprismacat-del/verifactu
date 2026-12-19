/* #2006. Local previews; operational commands are delegated to the authenticated terms controller. */
(function (root) {
    'use strict';
    function cents(input) {
        var match = /^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/.exec(String(input).trim());
        return match ? Number(match[1]) * 100 + Number(((match[2] || '') + '00').slice(0, 2)) : null;
    }
    function euro(value) {
        return Math.floor(value / 100) + ',' + ('0' + value % 100).slice(-2) + ' €';
    }
    function scenario(price, paid, tariff) {
        var amount = cents(price), payment = cents(paid), base = cents(tariff);
        if (amount === null || payment === null) return null;
        return {difference: amount - payment, above: base === null ? null : Math.max(0, amount - base)};
    }
    function letter(course, agreement, reminder, pending) {
        if (!course.trim() || !agreement.trim() || !Number.isSafeInteger(pending) || pending <= 0) return '';
        var paragraphs = ['Benvolgut/da,', 'Et confirmem que hem anotat a la teva inscripció al curs ' +
            course + ' la forma de fraccionar el pagament que ens has comentat.', '«' + agreement.trim() + '»',
            'Quan rebem cada pagament t’enviarem un missatge de confirmació al teu correu electrònic.'];
        if (reminder) paragraphs.push('Et recordem que cal efectuar un primer pagament abans de l’inici del curs i que després de la finalització encara disposaràs d’uns dies per acabar de pagar els ' + euro(pending) + '.');
        return paragraphs.concat(['Atentament,', 'Secretaria de PrisMa']).join('\n\n');
    }
    function mount($, section, connect) {
        var data = section.find('.v3-preview-source');
        if (data.length !== 1 || !section.find('.prisma-edit-payment').length) return;
        function field(key) { return section.find('#prisma-payment-field-' + key).text().trim(); }
        var tariff = data.attr('data-tariff'), course = data.attr('data-course') || '';
        var current = scenario(field('a_pagar'), field('pagament'), tariff);
        if (!current) return;
        var editor = section.find('#prisma-personal-editor-actions');
        var block = $('<div class="v3-proposal w-100 border rounded p-3 my-2 text-start"></div>').insertBefore(editor);
        $('<h3 class="h6">Previsualització de pagament</h3>').appendTo(block);
        $('<p class="small"></p>').text(data.attr('data-terms') === '1' ?
            'Desa les observacions per separat. Revisa amb PAY el preu i la modalitat abans de confirmar-los.' :
            'Només es desen les observacions i la reclamació. Les simulacions no modifiquen PAY ni envien correus.').appendTo(block);
        var price = $('<details><summary>Simular un canvi de preu</summary></details>').appendTo(block);
        $('<p class="my-2"></p>').text(current.above === null ? 'Tarifa del curs no verificada.' :
            'Tarifa vigent del curs · ' + euro(cents(tariff))).appendTo(price);
        var amount = $('<input class="form-control" inputmode="decimal" maxlength="13">').val(field('a_pagar'));
        var reason = $('<textarea class="form-control" rows="2" maxlength="500"></textarea>');
        price.append($('<label class="d-block">Nou import a pagar (€)</label>').append(amount),
            $('<label class="d-block mt-2">Motiu del canvi (obligatori)</label>').append(reason));
        var warning = $('<p class="alert alert-warning my-2"></p>').appendTo(price);
        var output = $('<p role="status" class="my-2"></p>').appendTo(price);
        var review = $('<button type="button" class="btn btn-outline-success">Obre Gestió de diners</button>')
            .appendTo(price).on('click', function () {
                section.children('.v3-wallet').trigger('click');
            });
        function update() {
            var next = scenario(amount.val(), field('pagament'), tariff);
            review.toggle(!!next && next.difference < 0 && !!reason.val().trim() && section.children('.v3-wallet').length === 1);
            warning.toggle(!!next && next.above > 0).text(next && next.above > 0 ?
                'El nou import supera la tarifa del curs en ' + euro(next.above) + '.' : '');
            if (!next) return output.text('Escriu un import positiu o zero, amb un màxim de dos decimals.');
            if (!reason.val().trim()) return output.text('Indica el motiu per veure el resultat.');
            output.text(next.difference < 0 ? 'Excés previst de ' + euro(-next.difference) +
                '. Es conserva el pagament. Cal comprovar les reserves abans d’utilitzar-lo.' :
                'Diferència prevista respecte del pagament WEB · ' + euro(next.difference));
        }
        amount.add(reason).on('input', update);
        update();
        var obs = section.find('#prisma-personal-pag_observacions');
        if (!course || data.attr('data-active') !== '1') return;
        if ((!obs.length || current.difference <= 0) && data.attr('data-terms') !== '1') return;
        var mail = $('<details class="mt-3"><summary>Fraccionament i correu a l’alumne</summary></details>').appendTo(block);
        var partial = $('<input type="checkbox">').prop('checked', field('fraccionat') === 'Sí');
        var remind = $('<input type="checkbox">');
        mail.append($('<label class="d-block mt-2"></label>').append(partial, ' Simular el pagament fraccionat'),
            $('<label class="d-flex align-items-center font-weight-bold px-3 py-2 mb-0 border rounded"></label>').append(remind,
                $('<span class="material-icons mx-1" aria-hidden="true">block</span>'), ' Recorda les dates de pagament'));
        var sendReminder = $('<button type="button" class="btn btn-outline-primary mt-2" disabled><span class="material-icons" aria-hidden="true">send</span> Revisa i envia el recordatori</button>').appendTo(mail);
        var mailHelp = $('<p class="small text-muted">Només previsualització: el circuit de confirmació PAY no està disponible.</p>').appendTo(mail);
        var operational = false;
        var notice = $('<p class="small mt-2"></p>').appendTo(mail);
        var text = $('<div class="border rounded p-3" style="white-space:pre-wrap;overflow-wrap:anywhere"></div>').appendTo(mail);
        function render() {
            var enabled = partial.prop('checked');
            remind.prop('disabled', !enabled);
            sendReminder.prop('disabled', !operational || !enabled);
            var next = scenario(amount.val(), field('pagament'), tariff);
            var message = enabled && next ? letter(course, obs.val() || '', remind.prop('checked'), next.difference) : '';
            notice.text(!enabled ? 'Pagament únic. Es manté l’històric de fraccions.' : !message ?
                'Escriu l’acord a Observacions de pagament.' :
                'Esborrany amb l’import proposat i els pagaments WEB. El servidor verificarà les dades abans de comunicar-lo.');
            text.text(message).toggle(!!message);
        }
        partial.add(remind).on('change', render);
        obs.add(amount).on('input', render);
        render();
        if (connect) connect({block:block, tariff:cents(tariff), mode:field('fraccionat'), euro:euro, cents:cents,
            enableReminder:function (reviewReminder) {
                operational = true;
                mailHelp.text('Revisa el destinatari i el missatge validats per PAY. L’enviament només es posa en cua després de confirmar.');
                sendReminder.on('click', function () {
                    if (!operational || !partial.prop('checked')) return;
                    remind.prop('checked', true).trigger('change');
                    reviewReminder();
                });
                render();
            },
            command:function () {
                return {old_price:cents(field('a_pagar')),old_paid:cents(field('pagament')),
                    old_partial:field('fraccionat') === 'Sí',price:amount.val().trim(),
                    partial:partial.prop('checked'),reason:reason.val().trim(),reminder:remind.prop('checked')};
            }});

    }
    root.PrismaPaymentPreview = {mount: mount, cents: cents, scenario: scenario, letter: letter};
}(window));
