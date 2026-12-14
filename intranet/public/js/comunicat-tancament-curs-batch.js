/* COM-007 candidate: orchestration only. No endpoint, credentials, Moodle or automatic retry.
 * Transport must return verified JSON: {idCurs, aula, status}.
 * FAILED_NO_EFFECT is permitted only with authoritative evidence of no publication.
 * Unknown/timeout/malformed/identity mismatch must never be treated as success.
 */
'use strict';

function createClosingCommunicationBatch(send) {
    if (typeof send !== 'function') throw new TypeError('Cal un transport explícit');
    let running = false;
    let used = false;

    async function run(selection) {
        if (running || used) throw new Error('LOT_ALREADY_STARTED');
        if (!Array.isArray(selection) || selection.length === 0) throw new Error('EMPTY_SELECTION');
        const keys = new Set();
        const items = selection.map(item => {
            if (!item || typeof item.idCurs !== 'string' || typeof item.aula !== 'string' ||
                !item.idCurs.trim() || !item.aula.trim()) throw new Error('INVALID_SELECTION');
            const entry = Object.freeze({idCurs: item.idCurs, aula: item.aula});
            const key = JSON.stringify([entry.idCurs, entry.aula]);
            if (keys.has(key)) throw new Error('DUPLICATE_SELECTION');
            keys.add(key);
            return entry;
        });
        running = true;
        used = true;
        const results = [];
        let blocked = false;
        try {
            for (const item of items) {
                let status = 'NOT_ATTEMPTED';
                if (!blocked) {
                    status = 'UNKNOWN';
                    try {
                        const reply = await send(item);
                        if (reply && reply.idCurs === item.idCurs && reply.aula === item.aula &&
                            ['PUBLISHED', 'ALREADY_PUBLISHED', 'FAILED_NO_EFFECT'].includes(reply.status)) {
                            status = reply.status;
                        }
                    } catch (_) {
                        // Network, HTTP or parse failure cannot prove absence of a Moodle write.
                    }
                    // Do not race a possibly still-running legacy writer after an ambiguous response.
                    if (status === 'UNKNOWN') blocked = true;
                }
                results.push(Object.freeze({...item, status}));
            }
            const count = status => results.filter(item => item.status === status).length;
            const published = count('PUBLISHED');
            const alreadyPublished = count('ALREADY_PUBLISHED');
            const failed = count('FAILED_NO_EFFECT');
            const unknown = count('UNKNOWN');
            const notAttempted = count('NOT_ATTEMPTED');
            return Object.freeze({
                selected: items.length, published, alreadyPublished, failed, unknown, notAttempted,
                allConfirmed: published + alreadyPublished === items.length,
                results: Object.freeze(results)
            });
        } finally {
            running = false;
        }
    }

    // One run per verified selection/page. A new run requires a fresh authoritative read.
    return Object.freeze({run, get running() { return running; }, get used() { return used; }});
}

if (typeof module === 'object' && module.exports) {
    module.exports = createClosingCommunicationBatch;
} else if (typeof window !== 'undefined') {
    window.createClosingCommunicationBatch = createClosingCommunicationBatch;
}
