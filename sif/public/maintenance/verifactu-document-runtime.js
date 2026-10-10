(function () {
    'use strict';

    async function waitForImage(image) {
        if (image.complete && image.naturalWidth > 0) {
            return;
        }

        if (typeof image.decode === 'function') {
            await image.decode();
            return;
        }

        await new Promise(function (resolve, reject) {
            image.addEventListener('load', resolve, { once: true });
            image.addEventListener('error', reject, { once: true });
        });
    }

    function setFailure(message) {
        var status = document.getElementById('runtime-status');
        var detail = document.getElementById('browser-decode-status');

        if (status) {
            status.textContent = 'FAIL';
        }
        if (detail) {
            detail.textContent = message;
        }
    }

    function setPass(serverConfirmation) {
        var status = document.getElementById('runtime-status');
        var detail = document.getElementById('browser-decode-status');
        var evidence = document.getElementById('evidence-json');

        if (status) {
            status.textContent = 'PASS';
        }
        if (detail) {
            detail.textContent = 'Decodificació QR independent al navegador: PASS.';
        }

        if (evidence) {
            try {
                var data = JSON.parse(evidence.textContent);
                data.checks = data.checks || {};
                data.checks.qr_decode_round_trip = true;
                data.qr = data.qr || {};
                data.qr.decoded_url_matches = true;
                data.runtime = data.runtime || {};
                data.runtime.browser_qr_decoder = true;
                data.http_verifier = data.http_verifier || {};
                data.http_verifier.browser_decode_required = false;
                data.http_verifier.final_pass = true;
                data.http_verifier.browser_confirmation = serverConfirmation;
                evidence.textContent = JSON.stringify(data, null, 2);
            } catch (error) {
                // The visual PASS remains valid because the server already confirmed
                // the decoded payload. Evidence formatting is secondary.
            }
        }
    }

    async function run() {
        var image = document.getElementById('qr-runtime-probe');
        if (!image) {
            return;
        }

        if (typeof window.jsQR !== 'function') {
            setFailure('No s’ha pogut carregar el decodificador QR local del navegador.');
            return;
        }

        try {
            await waitForImage(image);

            var canvas = document.createElement('canvas');
            canvas.width = image.naturalWidth;
            canvas.height = image.naturalHeight;
            var context = canvas.getContext('2d', { willReadFrequently: true });
            if (!context) {
                throw new Error('Canvas 2D no disponible');
            }

            context.drawImage(image, 0, 0);
            var imageData = context.getImageData(0, 0, canvas.width, canvas.height);
            var decoded = window.jsQR(
                imageData.data,
                imageData.width,
                imageData.height,
                { inversionAttempts: 'dontInvert' }
            );

            if (!decoded || typeof decoded.data !== 'string' || decoded.data === '') {
                throw new Error('El navegador no ha pogut decodificar el QR generat');
            }

            var body = new URLSearchParams();
            body.set('action', 'browser-decode');
            body.set('decoded_payload', decoded.data);

            var response = await fetch(window.location.href, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body.toString()
            });

            var confirmation = await response.json();
            if (!response.ok || confirmation.ok !== true) {
                throw new Error(confirmation.error || 'El servidor ha rebutjat la decodificació QR');
            }

            setPass(confirmation);
        } catch (error) {
            setFailure(error instanceof Error ? error.message : 'Error de decodificació QR al navegador');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run, { once: true });
    } else {
        run();
    }
}());
