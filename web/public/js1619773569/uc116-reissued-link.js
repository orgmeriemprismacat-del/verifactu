// Parse a V2 course-confirmation link from the approved UC-107 recovery flow.
// The bearer never enters a query string, log, storage or external navigation.
export function parseReissuedUc107Url(raw, webHost) {
    const hosts = {
        'web-dev.prisma.cat': 'pay-dev.prisma.cat',
        'web-pre.prisma.cat': 'pay-pre.prisma.cat',
        'www.prisma.cat': 'pay.prisma.cat',
    };
    if (typeof webHost !== 'string' || !Object.hasOwn(hosts, webHost)
        || typeof raw !== 'string' || raw.length < 70 || raw.length > 700
        || raw.trim() !== raw || /[\x00-\x20\\]/.test(raw)) {
        throw new Error('UC116_INVALID_RECOVERY_LINK');
    }
    let url;
    try { url = new URL(raw); }
    catch (_error) { throw new Error('UC116_INVALID_RECOVERY_LINK'); }
    if (url.protocol !== 'https:' || url.hostname !== hosts[webHost]
        || url.port !== '' || url.username !== '' || url.password !== ''
        || url.pathname !== '/confirmacio/' || url.search !== ''
        || !/^#uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(url.hash)) {
        throw new Error('UC116_INVALID_RECOVERY_LINK');
    }
    return url.hash.slice(1);
}
