(() => {
    'use strict';
    const root = document.querySelector('.cur013');
    if (!root || !root.querySelector('details')) return;
    const search = root.querySelector('[type=search]');
    const date = root.querySelector('[type=date]');
    const hour = root.querySelector('select');
    const dialog = root.querySelector('dialog');
    const editions = [...root.querySelectorAll('details')];
    const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/\s+/g,' ').trim();
    search.addEventListener('input', () => {
        let count = 0;
        const query = normalize(search.value);
        for (const edition of editions) {
            edition.hidden = !normalize(edition.querySelector('summary').textContent).includes(query);
            if (!edition.hidden) count++;
        }
        root.querySelector('[data-count]').textContent = count === 1 ? '1 edició' : count + ' edicions';
    });

    for (const edition of editions) {
        const review = edition.querySelector('[data-review]');
        if (!review) continue;
        const boxes = [...edition.querySelectorAll('[type=checkbox]')];
        const selected = () => boxes.filter(box => box.checked);
        function update() {
            const total = selected().length;
            edition.querySelector('output').textContent = 'Destinataris seleccionats · ' + total;
            review.disabled = !total;
            edition.querySelector('[data-none]').disabled = !total;
            edition.querySelector('[data-all]').disabled = total === boxes.length;
        }
        edition.addEventListener('change', update);
        for (const button of edition.querySelectorAll('[data-all],[data-none]')) {
            button.addEventListener('click', () => {
                for (const box of boxes) box.checked = button.hasAttribute('data-all');
                update();
            });
        }
        review.addEventListener('click', () => {
            if (!date.reportValidity() || !hour.reportValidity()) return;
            const title = normalizeSpace(edition.querySelector('summary').textContent);
            const deadline = date.value.split('-').reverse().join('/') + ' a les ' + hour.value;
            dialog.querySelector('p').textContent = title + ' · Decisió abans del ' + deadline + '. No s’enviarà cap correu.';
            dialog.querySelector('ul').replaceChildren(...selected().map(box => {
                const item = document.createElement('li');
                const cells = box.closest('tr').cells;
                item.textContent = [cells[0], cells[1], cells[2]].map(cell => cell.textContent).join(' · ');
                return item;
            }));
            dialog.showModal();
        });
        update();
    }
    function normalizeSpace(value) { return value.replace(/\s+/g,' ').trim(); }
})();
