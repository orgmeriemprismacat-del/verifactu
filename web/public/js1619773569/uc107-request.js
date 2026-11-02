// Browser capability for replay of the exact enrollment request. No PII is stored.
export async function prepare(channel, payload) {
    if (!globalThis.crypto?.subtle || !globalThis.crypto?.getRandomValues) {
        throw new Error('UC107_SECURE_BROWSER_REQUIRED');
    }
    const random = () => Array.from(crypto.getRandomValues(new Uint8Array(32)), b => b.toString(16).padStart(2, '0')).join('');
    let salt = sessionStorage.getItem('uc107:salt');
    if (!/^[a-f0-9]{64}$/.test(salt || '')) {
        salt = random();
        sessionStorage.setItem('uc107:salt', salt);
    }
    const canonical = Object.keys(payload).sort().map(k => [k, String(payload[k] ?? '').replace(/\r\n?/g, '\n')]);
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify([salt, channel, canonical])));
    const name = 'uc107:request:' + Array.from(new Uint8Array(digest), b => b.toString(16).padStart(2, '0')).join('');
    let token = sessionStorage.getItem(name);
    if (!/^[a-f0-9]{64}$/.test(token || '')) {
        token = random();
        sessionStorage.setItem(name, token);
    }
    return { ...payload, requestToken: token };
}
