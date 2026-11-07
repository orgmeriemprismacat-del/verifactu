/* INTRA-DEV: client-side role/ACL preview only. Server enforces auth, CSRF and write flag. */
(() => {
  'use strict';
  const root = document.getElementById('gestionar-accessos');
  if (!root) return;

  const user = root.querySelector('#target');
  const roleBoxes = Array.from(root.querySelectorAll('input[name="roles[]"]'));
  if (user) {
    const syncUserRoles = () => {
      const value = user.selectedOptions[0]?.dataset.roles || '';
      const selected = new Set(value.split('|'));
      for (const checkbox of roleBoxes) checkbox.checked = selected.has(checkbox.value);
    };
    user.addEventListener('change', syncUserRoles);
    syncUserRoles();
  }

  const role = root.querySelector('#role_id');
  const apartat = root.querySelector('#apartat_id');
  if (role && apartat) {
    const syncApartat = () => {
      const roleId = role.value;
      const option = apartat.selectedOptions[0];
      for (const [inputId, dataKey] of [
        ['allow_read', 'view'], ['allow_edit', 'edit'], ['allow_send', 'send']
      ]) {
        const input = root.querySelector('#' + inputId);
        if (!input) continue;
        const ids = new Set((option?.dataset[dataKey] || '').split('|'));
        input.checked = Boolean(roleId) && ids.has(roleId);
      }
    };
    role.addEventListener('change', syncApartat);
    apartat.addEventListener('change', syncApartat);
    syncApartat();
  }
})();
