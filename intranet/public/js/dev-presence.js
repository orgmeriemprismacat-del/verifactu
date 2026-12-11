(() => {
    "use strict";
    const script = document.currentScript;
    const csrf = script?.dataset.presenceToken;
    const group = script?.dataset.presenceGroup;
    if (!csrf || !/^[a-f0-9]{64}$/.test(csrf) || location.hostname !== 'intranet-dev.prisma.cat') return;
    let pending = false, stopped = false, last = 0, peerSuccess = 0, channel = null;
    // Coordination is optional. The group is purpose-separated from the CSRF;
    // neither the token nor the group is persisted in browser storage.
    if (/^[a-f0-9]{64}$/.test(group ?? '') && typeof navigator.locks?.request === 'function') {
        try {
            channel = new BroadcastChannel('prisma-dev-presence-v1-' + group);
            channel.onmessage = event => {
                if (event.data === 'success') peerSuccess = Date.now();
            };
        } catch (_) { channel = null; }
    }
    function eligible() {
        const now = Date.now();
        return !stopped && document.visibilityState === 'visible'
            && now - last >= 45000 && (!peerSuccess || now - peerSuccess >= 55000);
    }
    async function send() {
        if (!eligible()) return;
        last = Date.now();
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch('/dev-presence-heartbeat.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-CSRF-Token': csrf}, redirect: 'error', referrerPolicy: 'origin', signal: controller.signal
            });
            if (response.status === 204 && channel) {
                try { channel.postMessage('success'); } catch (_) { /* Optional coordination only. */ }
            }
            if ([401,403,404].includes(response.status)) stopped = true;
        } catch (_) { /* Network failure is not a session failure. */ }
        finally { clearTimeout(timeout); }
    }
    async function beat() {
        if (pending || !eligible()) return;
        pending = true;
        try {
            if (channel) {
                try {
                    await navigator.locks.request('prisma-dev-presence-v1-' + group, {ifAvailable:true}, async lock => {
                        if (lock) await send();
                    });
                } catch (_) {
                    // Unsupported/blocked lock service: preserve independent heartbeat.
                    channel.close(); channel = null; peerSuccess = 0;
                    await send();
                }
            } else await send();
        } finally { pending = false; }
    }
    document.addEventListener('visibilitychange', beat);
    // A short eligibility check allows another visible tab to take over promptly.
    // The local and peer intervals still bound actual network requests.
    setInterval(beat, 15000);
    beat();
})();
