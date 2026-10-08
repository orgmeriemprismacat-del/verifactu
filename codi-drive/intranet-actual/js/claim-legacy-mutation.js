(function (global) {
	'use strict';

	var requests = {};

	function csrfToken() {
		var meta = document.querySelector('meta[name="csrf-token-claim-payment"]');
		return meta ? (meta.getAttribute('content') || '') : '';
	}

	function randomUuidV4() {
		if (global.crypto && typeof global.crypto.randomUUID === 'function') {
			return global.crypto.randomUUID().toLowerCase();
		}

		var bytes = new Uint8Array(16);
		if (global.crypto && typeof global.crypto.getRandomValues === 'function') {
			global.crypto.getRandomValues(bytes);
		}
		else {
			for (var i = 0; i < bytes.length; i++) {
				bytes[i] = Math.floor(Math.random() * 256);
			}
		}

		bytes[6] = (bytes[6] & 15) | 64;
		bytes[8] = (bytes[8] & 63) | 128;

		var hex = [];
		for (var j = 0; j < bytes.length; j++) {
			hex.push(('0' + bytes[j].toString(16)).slice(-2));
		}

		return (
			hex.slice(0, 4).join('') + '-' +
			hex.slice(4, 6).join('') + '-' +
			hex.slice(6, 8).join('') + '-' +
			hex.slice(8, 10).join('') + '-' +
			hex.slice(10, 16).join('')
		);
	}

	function key(stage, idInsc) {
		return String(stage || '').toUpperCase() + ':' + String(idInsc || '');
	}

	global.claimCsrfToken = csrfToken;
	global.claimMutationRequestId = function (stage, idInsc) {
		var requestKey = key(stage, idInsc);
		if (!requests[requestKey]) {
			requests[requestKey] = randomUuidV4();
		}
		return requests[requestKey];
	};
	global.claimMutationReset = function (stage, idInsc) {
		delete requests[key(stage, idInsc)];
	};
})(window);
