'use strict';
const endpoint = new URL('../ajax/cursos/obtenirSaldoNovell.php', document.currentScript.src);
const status = document.getElementById('uc111-balance-status');
const destination = document.getElementById('uc111-balance-result');
const money = value => typeof value === 'string' && /^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/.test(value);
const text = (node, value) => { node.textContent = String(value); };
function render(balance) {
    if (!balance || typeof balance !== 'object' || !money(balance.total_available_amount)
        || !money(balance.monetary_available_amount) || !money(balance.promotional_available_amount)
        || !Array.isArray(balance.promotional_rights) || balance.promotional_rights.length > 100
        || !Array.isArray(balance.monetary_credits) || balance.monetary_credits.length > 100) {
        throw new Error('UC111_INVALID_SUMMARY');
    }
    destination.replaceChildren();
    const title = document.createElement('h2');
    text(title, 'Saldo total disponible: ' + balance.total_available_amount + ' €');
    destination.appendChild(title);
    const paragraph = document.createElement('p');
    text(paragraph, 'Saldo monetari: ' + balance.monetary_available_amount + ' € · Saldo promocional: '
        + balance.promotional_available_amount + ' €');
    destination.appendChild(paragraph);
    for (const credit of balance.monetary_credits) {
        if (!credit || !money(credit.original_amount) || !money(credit.available_amount)
            || typeof credit.source_type !== 'string' || typeof credit.status !== 'string') {
            throw new Error('UC111_INVALID_CREDIT');
        }
        const item = document.createElement('p');
        text(item, 'Saldo monetari · ' + credit.source_type + ': original ' + credit.original_amount
            + ' €, disponible ' + credit.available_amount + ' € (' + credit.status + ')');
        destination.appendChild(item);
    }
    for (const right of balance.promotional_rights) {
        if (!right || !money(right.available_amount) || !money(right.original_amount)
            || !money(right.applied_amount) || !money(right.reserved_amount)
            || typeof right.display_status !== 'string' || typeof right.expires_at !== 'string'
            || !right.origin || typeof right.origin.product_code !== 'string') {
            throw new Error('UC111_INVALID_RIGHT');
        }
        const item = document.createElement('p');
        text(item, right.origin.product_code + ': concedit ' + right.original_amount + ' €, utilitzat '
            + right.applied_amount + ' €, reservat ' + right.reserved_amount + ' €, disponible '
            + right.available_amount + ' €; caducitat ' + right.expires_at + ' ('
            + right.display_status + ')');
        destination.appendChild(item);
    }
}
document.addEventListener('click', async event => {
    const button = event.target && event.target.closest && event.target.closest('[data-uc111-balance-id]');
    if (!button || button.disabled) return;
    event.preventDefault();
    const id = button.getAttribute('data-uc111-balance-id');
    const sesskey = document.body.dataset.uc111BalanceSesskey;
    if (!/^[1-9][0-9]*$/.test(id || '') || !sesskey) {
        if (status) text(status, 'No es pot consultar el saldo. Contacta amb secretaria.');
        return;
    }
    button.disabled = true;
    if (status) text(status, 'Consultant el saldo…');
    try {
        const response = await fetch(endpoint, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store',
            headers: {'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded'},
            body: new URLSearchParams({idInsc:id,sesskey}),
        });
        if (!response.ok) throw new Error('UC111_UNAVAILABLE');
        const data = await response.json();
        if (data.ok !== true) throw new Error('UC111_UNAVAILABLE');
        render(data.balance);
        if (status) text(status, 'Consulta actualitzada.');
    } catch (_) {
        destination.replaceChildren();
        if (status) text(status, 'No es pot consultar el saldo. Contacta amb secretaria.');
    } finally { button.disabled = false; }
}, true);
