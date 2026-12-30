(() => {
    'use strict';
    const root = document.querySelector('.cur013');
    if (!root || !root.querySelector('details')) return;
    const search = root.querySelector('[type=search]');
    const date = root.querySelector('[type=date]');
    const hour = root.querySelector('select');
    const dialog = root.querySelector('dialog');
    const send = dialog.querySelector('[data-send]');
    const close = dialog.querySelector('form button');
    const progress = dialog.querySelector('[data-progress]');
    const channel = root.dataset.channel;
    let busy = false;
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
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
        const selected = () => boxes.filter(box => !box.disabled && box.checked);
        function update() {
            const total = selected().length;
            edition.querySelector('output').textContent = 'Destinataris seleccionats · ' + total;
            for (const button of edition.querySelectorAll('[data-only]')) {
                button.disabled = !boxes.some(box => !box.disabled && box.dataset.kind === button.dataset.only);
            }
            review.disabled = !total;
            edition.querySelector('[data-none]').disabled = !total;
            edition.querySelector('[data-all]').disabled = total === boxes.filter(box => !box.disabled).length;
        }
        edition.addEventListener('change', update);
        for (const button of edition.querySelectorAll('[data-all],[data-none],[data-only]')) {
            button.addEventListener('click', () => {
                for (const box of boxes) if (!box.disabled) box.checked = button.hasAttribute('data-all') || (button.hasAttribute('data-only') && box.dataset.kind === button.dataset.only);
                update();
            });
        }
        review.addEventListener('click', () => {
            if (!date.reportValidity() || !hour.reportValidity()) return;
            const title = normalizeSpace(edition.querySelector('summary').textContent);
            const deadline = date.value.split('-').reverse().join('/') + ' a les ' + hour.value;
            dialog.querySelector('p').textContent = title + ' · Decisió abans del ' + deadline + '. ' +
                (channel === 'qa' ? 'S’enviaran l’avís i el resguard de cadascú, només a la bústia de proves.' : channel ? 'S’enviarà un correu individual a cada persona i el resguard a Secretaria.' : 'Només consulta.');
            dialog.querySelector('ul').replaceChildren(...selected().map(box => {
                const item = document.createElement('li');
                const cells = box.closest('tr').cells;
                const variant = {three:'Tres alternatives',two:'Dues alternatives',interest:'Confirmació d’interès',tutor:'Avís al tutor/a'}[box.dataset.mailVariant];
                item.textContent = [cells[0].textContent,cells[1].textContent,cells[2].textContent,variant].filter(Boolean).join(' · ');
                return item;
            }));
            progress.textContent = '';
            if (send) {
                send.hidden = false;
                const recipients = selected();
                const items = [...dialog.querySelectorAll('li')];
                const {year, month, code} = edition.dataset;
                const fields = {year, month, code, channel, date:date.value, hour:hour.value};
                send.onclick = async () => {
                    if (busy || send.hidden) return;
                    busy = true;
                    send.hidden = true;
                    close.disabled = true;
                    let done = 0;
                    let note = '';
                    let pending = null;
                    let pendingItem = null;
                    try {
                        for (const [index,box] of recipients.entries()) {
                            progress.textContent = 'Enviant ' + (index + 1) + ' de ' + recipients.length + '…';
                            pending = box;
                            pendingItem = items[index];
                            const response = await fetch(location.pathname, {
                                method:'POST', credentials:'same-origin', redirect:'error',
                                headers:{'X-CSRF-Token':document.querySelector('meta[name="avis-csrf"]').content},
                                body:new URLSearchParams({...fields,token:box.value})
                            });
                            if (!response.ok) throw new Error('HTTP');
                            const {status} = await response.json();
                            const messages = {
                                sent: channel === 'qa' ? 'Enviat a proves' : 'Enviat',
                                duplicate: channel === 'qa' ? 'Ja enviat a proves' : 'Ja enviat', stale:'Dades modificades. Actualitza la pàgina.',
                                review:'Cal revisar l’enviament. No el repeteixis.',
                                profile:'Revisa el perfil SMTP de Secretaria a WEB.',
                                mailer:'El servei de correu no està disponible.',
                                storage:'No es pot reservar l’enviament al directori privat cur013.',
                                blocked:'Enviament bloquejat. Revisa la configuració i els permisos.',
                                deadline:'Tria una data i hora futures.'
                            };
                            if (!Object.hasOwn(messages,status)) throw new Error('RESPONSE');
                            pending = null;
                            items[index].append(' — ' + messages[status]);
                            if (status === 'sent') done++;
                            if (['sent','duplicate','review','stale'].includes(status)) {
                                box.disabled = true;
                                box.checked = false;
                                box.parentElement.replaceChildren(messages[status]);
                            }
                            if (['profile','mailer','storage','blocked','deadline','review','stale'].includes(status)) {
                                note = messages[status] + ' S’ha aturat el lot.';
                                break;
                            }
                        }
                    } catch {
                        if (pending) {
                            pendingItem.append(' — Pendent de comprovació');
                            pending.disabled = true;
                            pending.checked = false;
                            pending.parentElement.replaceChildren('Pendent de comprovació');
                        }
                        note = 'Lot interromput. Actualitza la pàgina i comprova l’últim enviament abans de continuar.';
                    } finally {
                        progress.textContent = 'Enviaments confirmats en aquest lot · ' + done + ' de ' + recipients.length + '. ' + note;
                        busy = false;
                        close.disabled = false;
                        update();
                    }
                };
            }
            dialog.showModal();
        });
        update();
    }
    function normalizeSpace(value) { return value.replace(/\s+/g,' ').trim(); }
})();
