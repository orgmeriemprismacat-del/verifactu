'use strict';

// A dedicated secretary action: no email, no payment writer and no V1 decoder.
const uc107Form = document.getElementById('uc107-secretary-form');
if (uc107Form) {
    const message = document.getElementById('uc107-secretary-message');
    const container = document.getElementById('uc107-secretary-result');
    const linkField = document.getElementById('uc107-secretary-link');
    const copy = document.getElementById('uc107-secretary-copy');
    let issuedUrl = null;

    uc107Form.addEventListener('submit', async event => {
        event.preventDefault();
        issuedUrl = null;
        container.hidden = true;
        linkField.value = '';
        const submit = uc107Form.querySelector('button[type="submit"]');
        submit.disabled = true;
        message.textContent = 'Verificant la sol·licitud…';
        try {
            const form = new FormData(uc107Form);
            const response = await fetch(new URL('/intranet-dev/confirmacio-matricula.php', location.origin), {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'X-CSRF-Token': uc107Form.dataset.csrf,
                    'Accept': 'application/json',
                },
                body: form,
            });
            if (!response.ok) throw new Error('UC107_RECOVERY_REFUSED');
            const result = await response.json();
            if (result.ok !== true || typeof result.url !== 'string') {
                throw new Error('UC107_RECOVERY_REFUSED');
            }
            const url = new URL(result.url);
            if (url.protocol !== 'https:' ||
                !/^pay(?:-dev|-pre|-test)?\.prisma\.cat$/.test(url.hostname) ||
                !['/confirmacio/', '/tallers/confirmacio/'].includes(url.pathname) ||
                url.search || url.username || url.password ||
                !/^#uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(url.hash)) {
                throw new Error('UC107_RECOVERY_REFUSED');
            }
            issuedUrl = url.href;
            linkField.value = issuedUrl;
            container.hidden = false;
            message.textContent = 'Comprovant V2 generat i registrat. Facilita’l al titular verificat.';
        } catch (error) {
            message.textContent = 'No es pot generar la confirmació. Revisa el cas amb secretaria.';
        } finally {
            submit.disabled = false;
        }
    });

    copy.addEventListener('click', async () => {
        if (!issuedUrl) return;
        try {
            await navigator.clipboard.writeText(issuedUrl);
            message.textContent = 'Enllaç copiat. Comparteix-lo únicament amb el titular verificat.';
        } catch (error) {
            message.textContent = 'No s’ha pogut copiar; selecciona l’enllaç per copiar-lo.';
        }
    });
}
