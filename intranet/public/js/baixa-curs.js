(function () {
    'use strict';
    function amount(raw, paid) {
        const match = /^(\d{1,10})(?:[.,](\d{1,2}))?$/.exec(raw.trim());
        if (!match) return null;
        const cents = Number(match[1])*100 + Number((match[2] || '').padEnd(2, '0'));
        return cents > 0 && cents < paid ? cents : null;
    }
    const euro = n => (n/100).toLocaleString('ca-ES', {minimumFractionDigits:2,maximumFractionDigits:2})+' €';
    function init(container) {
        const root = container.querySelector('.pr-baixa');
        if (!root || root.dataset.ready) return;
        root.dataset.ready = '1';
        const find = selector => root.querySelector(selector);
        const paid = root.dataset.paid === '' ? null : Number(root.dataset.paid);
        const input = find('#prisma-cancellation-partial');
        const student = find('[data-student]');
        function update() {
            const key = paid ? find('input:checked[type=radio]').value : 'NO_PAYMENT';
            const partial = key === 'REFUND_PARTIAL';
            if (input) {
                find('[data-partial]').hidden = !partial;
                input.disabled = !partial;
                if (!partial) input.value = '';
            }
            const value = partial ? amount(input.value,paid) : paid;
            const invalid = partial && value === null;
            const warning = invalid ? 'Indica un import superior a zero i inferior a '+euro(paid)+'.' : '';
            if (input) input.setCustomValidity(warning);
            let info = '';
            if (key === 'KEEP') info = 'Es conserva PAGAMENT a la inscripció original, segons les condicions acordades.';
            if (key === 'REVIEW') info = 'Es tramitarà la baixa acadèmica i es bloquejaran els diners fins a la decisió econòmica.';
            if (partial || key === 'REFUND_TOTAL') {
                info = warning || 'En confirmar, la devolució de '+euro(value)+' quedarà preparada a Gestió de devolucions, pendent de retorn. '
                    +(partial ? 'Es conservaran '+euro(paid-value)+' a la inscripció original. ' : '')
                    +'PAGAMENT no es reduirà fins que el retorn sigui efectiu.';
            }
            find('[data-info]').textContent = info;
            if (!student) return;
            student.hidden = invalid || find('#prisma-cancellation-notify').checked;
            student.querySelectorAll('[data-mail]').forEach(node => node.hidden = invalid || node.dataset.mail !== key);
            student.querySelectorAll('[data-refund]').forEach(node => node.textContent = invalid ? '' : euro(value));
            student.querySelectorAll('[data-rest]').forEach(node => node.textContent = invalid ? '' : euro(paid-value));
        }
        root.addEventListener('input',update);
        root.addEventListener('change',update);
        update();
    }
    window.PrismaBaixa = {init};
})();
