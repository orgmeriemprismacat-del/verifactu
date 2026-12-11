(() => {
    "use strict";
    const csrf = document.querySelector('form:has(input[name="action"][value="logout"]) input[name="csrf"]');
    if (!csrf || location.hostname !== 'intranet-dev.prisma.cat') return;
    let pending = false, stopped = false, last = 0;
    async function beat() {
        if (stopped || pending || document.visibilityState !== 'visible' || Date.now() - last < 45000) return;
        pending = true; last = Date.now();
        try {
            const response = await fetch('/dev-presence-heartbeat.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-CSRF-Token': csrf.value}, redirect: 'error'
            });
            if ([401,403,404].includes(response.status)) stopped = true;
        } catch (_) { /* Network failure is not a session failure. */ }
        finally { pending = false; }
    }
    document.addEventListener('visibilitychange', beat);
    setInterval(beat, 60000);
    beat();
})();
