// Same-origin, same-tab bearer binding. Never put UC107 secrets in URL, logs or DOM.
export async function storageKey(token) {
    if (!/^uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(token) || !globalThis.crypto?.subtle) {
        throw new Error('UC116_CAPABILITY_UNAVAILABLE');
    }
    const digest=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(token));
    return 'uc116:receipt:' + Array.from(new Uint8Array(digest), x=>x.toString(16).padStart(2,'0')).join('');
}
export async function rememberDocumentReceipt(token,requestToken) {
    if (!/^[a-f0-9]{64}$/.test(requestToken)) throw new Error('UC116_CAPABILITY_UNAVAILABLE');
    sessionStorage.setItem(await storageKey(token),requestToken);
}
export async function readDocumentReceipt(token) {
    const secret=sessionStorage.getItem(await storageKey(token));
    return /^[a-f0-9]{64}$/.test(secret||'')?secret:null;
}
