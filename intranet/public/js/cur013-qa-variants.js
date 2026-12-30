(() => {
    'use strict';
    const root = document.querySelector('[data-qa-variant-suite]');
    const csrf = document.querySelector('meta[name="avis-csrf"]');
    if (!root || !csrf) return;
    const buttons = [...root.querySelectorAll('[data-qa-variant]')];
    const outputs = new Map([...root.querySelectorAll('[data-qa-result]')].map(output => [output.dataset.qaResult, output]));
    const messages = {
        sent:'2/2 acceptats per SMTP QA (avís i resguard).',
        duplicate:'Parella ja confirmada; no s’ha reenviat.',
        review:'Enviament incert. Cal revisar l’SMTP i la reserva abans de repetir.',
        blocked:'Enviament bloquejat per la configuració o permisos QA.',
        profile:'Perfil SMTP de Secretaria no disponible.',
        mailer:'No s’ha pogut preparar el servei de correu.',
        storage:'Reserva privada no disponible.',
        stale:'Classificació o dades de prova no vàlides.',
        deadline:'Termini de prova no vàlid.'
    };
    let busy = false;
    const finished = new Set();
    for (const button of buttons) {
        button.addEventListener('click', async () => {
            const variant = button.dataset.qaVariant;
            const output = outputs.get(variant);
            if (busy || !['entity','response'].includes(variant) || !output || finished.has(button)) return;
            busy = true;
            buttons.forEach(b => b.disabled = true);
            const label = button.textContent;
            output.textContent = label + ' · Enviant a QA…';
            try {
                const response = await fetch(location.pathname, {
                    method:'POST', credentials:'same-origin', redirect:'error',
                    headers:{'X-CSRF-Token':csrf.content},
                    body:new URLSearchParams({channel:'qa', qa_variant:variant})
                });
                if (!response.ok) throw new Error('HTTP');
                const {status} = await response.json();
                if (!Object.hasOwn(messages,status)) throw new Error('RESPONSE');
                output.textContent = messages[status];
                if (['sent','duplicate','review'].includes(status)) finished.add(button);
            } catch {
                output.textContent = 'Resultat incert. No repeteixis fins a comprovar la reserva.';
                finished.add(button);
            } finally {
                busy = false;
                buttons.forEach(b => b.disabled = finished.has(b));
            }
        });
    }
})();
