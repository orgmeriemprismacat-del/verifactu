(() => {
    "use strict";
    const statusNode = () => document.getElementById('presence-refresh-status');
    if (!statusNode() || !document.getElementById('presence-results')) return;
    let pending = false, stopped = false, last = Date.now(), invalidFilters = false;
    function formValues(form) {
        return ['user','from','to'].map(name => form.elements.namedItem(name)?.value ?? '');
    }
    let applied = document.getElementById('presence-filters') ? formValues(document.getElementById('presence-filters')) : null;
    async function refresh() {
        if (stopped || pending || document.visibilityState !== 'visible' || Date.now()-last < 55000) return;
        pending = true; last = Date.now();
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const url = new URL(location.href);
            url.searchParams.set('fragment','1');
            const r = await fetch(url, {credentials:'same-origin', cache:'no-store', redirect:'error', referrerPolicy:'no-referrer', signal:controller.signal});
            if ([400,401,403,404].includes(r.status)) stopped = true;
            if (r.status === 400) invalidFilters = true;
            if (!r.ok) throw new Error('unavailable');
            const doc = new DOMParser().parseFromString(await r.text(),'text/html');
            const next = doc.getElementById('presence-results');
            if (!next || next.dataset.presenceUnavailable === '1') throw new Error('unavailable');
            const form = document.getElementById('presence-filters');
            const incoming = doc.getElementById('presence-filters');
            if (!incoming) throw new Error('invalid');
            const nextApplied = formValues(incoming);
            const pristine = form && applied && formValues(form).every((v,i) => v === applied[i]);
            const changed = !applied || nextApplied.some((v,i) => v !== applied[i]);
            if (!form || (pristine && changed && !form.contains(document.activeElement))) {
                // Recover a failed initial panel or roll untouched default dates forward.
                const panel = doc.getElementById('presence-panel');
                if (!panel) throw new Error('invalid');
                document.getElementById('presence-panel')?.replaceWith(panel);
                applied = nextApplied;
            } else {
                // Preserve edits/focus; the results explicitly identify their applied filters.
                document.getElementById('presence-results')?.replaceWith(next);
            }
            statusNode().textContent = 'Actualització automàtica cada 60 segons mentre la pantalla sigui visible.';
        } catch (_) {
            const current = document.getElementById('presence-results');
            if (current) current.textContent = 'No es pot confirmar l’activitat actual. Recarrega la pàgina si cal.';
            const status = statusNode();
            if (status) status.textContent = invalidFilters ? 'L’interval ja no és vàlid. Prem Netejar o selecciona unes dates vàlides i torna a filtrar.' : (stopped ? 'Sessió o permís no disponible.' : 'Error d’actualització; es tornarà a intentar.');
        } finally { clearTimeout(timeout); pending = false; }
    }
    setInterval(refresh,60000);
    document.addEventListener('visibilitychange',refresh);
})();
