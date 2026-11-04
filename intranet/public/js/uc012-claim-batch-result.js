/* UC-012: pure, inert batch-result tracker. No network, DOM, SMTP or mutation. */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    } else {
        root.Uc012ClaimBatchResult = api;
    }
})(typeof window !== 'undefined' ? window : this, function () {
    'use strict';

    function normalizeId(id) {
        if (typeof id !== 'string' && typeof id !== 'number') {
            throw new TypeError('Expected an inscription ID');
        }
        var value = String(id);
        if (!/^[1-9][0-9]*$/.test(value) ||
            !Number.isSafeInteger(Number(value))) {
            throw new TypeError('Invalid inscription ID');
        }
        return value;
    }

    function create(ids) {
        if (!Array.isArray(ids) || ids.length === 0) {
            throw new TypeError('Expected a non-empty inscription selection');
        }
        var selected = [];
        var states = Object.create(null);
        ids.forEach(function (id) {
            var key = normalizeId(id);
            if (Object.prototype.hasOwnProperty.call(states, key)) {
                throw new TypeError('Duplicate inscription ID');
            }
            selected.push(key);
            states[key] = 'pending';
        });

        function snapshot() {
            var result = {
                total: selected.length,
                settled: 0,
                pending: [],
                confirmed: [],
                rejected: [],
                ambiguous: [],
                allConfirmed: false
            };
            selected.forEach(function (id) {
                var status = states[id];
                result[status].push(id);
                if (status !== 'pending') {
                    result.settled += 1;
                }
            });
            result.allConfirmed = result.confirmed.length === result.total;
            return result;
        }

        function settle(id, status) {
            var key = normalizeId(id);
            if (!Object.prototype.hasOwnProperty.call(states, key)) {
                throw new RangeError('Unselected inscription ID');
            }
            if (states[key] !== 'pending') {
                throw new Error('Inscription result already settled');
            }
            // An HTTP 200 or an HTML string is not by itself a confirmed send.
            // The caller must classify a trusted server response explicitly.
            if (status !== 'confirmed' && status !== 'rejected' && status !== 'ambiguous') {
                throw new TypeError('Unsupported result; reconcile before retry');
            }
            states[key] = status;
            return snapshot();
        }

        return Object.freeze({ snapshot: snapshot, settle: settle });
    }

    return Object.freeze({ create: create });
});
