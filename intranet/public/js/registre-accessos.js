(() => {
    "use strict";
    const statusNode = () => document.getElementById('presence-refresh-status');
    if (!statusNode() || !document.getElementById('presence-results')) return;
    let pending = false, stopped = false, last = Date.now();
    async function refresh() {
        if (stopped || pending || document.visibilityState !== 'visible' || Date.now()-last < 55000) return;
        pending = true; last = Date.now();
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const url = new URL(location.href);
            url.searchParams.set('fragment','1');
            const r = await fetch(url, {credentials:'same-origin', cache:'no-store', redirect:'error', referrerPolicy:'no-referrer', signal:controller.signal});
            if ([401,403,404].includes(r.status)) stopped = true;
            if (!r.ok) throw new Error('unavailable');
            const doc = new DOMParser().parseFromString(await r.text(),'text/html');
            const next = doc.getElementById('presence-results');
            if (!next || next.dataset.presenceUnavailable === '1') throw new Error('unavailable');
            if (!document.getElementById('presence-filters')) {
                // Initial DB failure omitted the filter form; recover the full panel.
                const panel = doc.getElementById('presence-panel');
                if (!panel) throw new Error('invalid');
                document.getElementById('presence-panel')?.replaceWith(panel);
            } else {
                // Preserve filters currently being edited.
                document.getElementById('presence-results')?.replaceWith(next);
            }
            statusNode().textContent = 'Actualització automàtica cada 60 segons mentre la pantalla sigui visible.';
        } catch (_) {
            const current = document.getElementById('presence-results');
            if (current) current.textContent = 'No es pot confirmar l’activitat actual. Recarrega la pàgina si cal.';
            const status = statusNode();
            if (status) status.textContent = stopped ? 'Sessió o permís no disponible.' : 'Error d’actualització; es tornarà a intentar.';
        } finally { clearTimeout(timeout); pending = false; }
    }
    setInterval(refresh,60000);
    document.addEventListener('visibilitychange',refresh);
})();
