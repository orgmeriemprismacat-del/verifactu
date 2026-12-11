(() => {
    "use strict";
    const status = document.getElementById('presence-refresh-status');
    if (!status || !document.getElementById('presence-results')) return;
    let pending = false, stopped = false, last = Date.now();
    async function refresh() {
        if (stopped || pending || document.visibilityState !== 'visible' || Date.now()-last < 55000) return;
        pending = true; last = Date.now();
        try {
            const url = new URL(location.href);
            url.searchParams.set('fragment','1');
            const r = await fetch(url, {credentials:'same-origin', cache:'no-store', redirect:'error', referrerPolicy:'no-referrer'});
            if ([401,403,404].includes(r.status)) stopped = true;
            if (!r.ok) throw new Error('unavailable');
            const doc = new DOMParser().parseFromString(await r.text(),'text/html');
            const next = doc.getElementById('presence-results');
            if (!next) throw new Error('invalid');
            document.getElementById('presence-results')?.replaceWith(next);
            status.textContent = 'Actualització automàtica cada 60 segons mentre la pantalla sigui visible.';
        } catch (_) {
            // Never leave stale session counts presented as current.
            const current = document.getElementById('presence-results');
            if (current) current.textContent = 'No es pot confirmar l’activitat actual. Recarrega la pàgina.';
            status.textContent = stopped ? 'Sessió o permís no disponible.' : 'Error d’actualització; es tornarà a intentar.';
        } finally { pending = false; }
    }
    setInterval(refresh,60000);
    document.addEventListener('visibilitychange',refresh);
})();
