(() => {
    "use strict";
    const csrf = document.currentScript?.dataset.presenceToken;
    if (!csrf || !/^[a-f0-9]{64}$/.test(csrf) || location.hostname !== 'intranet-dev.prisma.cat') return;
    let pending = false, stopped = false, last = 0;
    async function beat() {
        if (stopped || pending || document.visibilityState !== 'visible' || Date.now() - last < 45000) return;
        pending = true; last = Date.now();
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch('/dev-presence-heartbeat.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-CSRF-Token': csrf}, redirect: 'error', referrerPolicy: 'origin', signal: controller.signal
            });
            if ([401,403,404].includes(response.status)) stopped = true;
        } catch (_) { /* Network failure is not a session failure. */ }
        finally { clearTimeout(timeout); pending = false; }
    }
    document.addEventListener('visibilitychange', beat);
    setInterval(beat, 60000);
    beat();
})();
