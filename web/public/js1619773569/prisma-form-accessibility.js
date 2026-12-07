/* Shared renderer for dynamic fields; no document/postal/business rules. */
(function (root) {
    'use strict';
    function escape(value) {
        return String(value).replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[ch]);
    }
    function input(label, id, errorId, options = {}) {
        if (!/^[A-Za-z][A-Za-z0-9_-]*$/.test(id) || !/^[A-Za-z][A-Za-z0-9_-]*$/.test(errorId)) {
            throw new Error('INVALID_DYNAMIC_FIELD_ID');
        }
        const required = options.required !== false;
        const legacy = options.legacy === true;
        const simpleError = options.simpleError === true;
        const max = options.maxlength;
        if (max !== undefined && (!Number.isInteger(max) || max <= 0)) throw new Error('INVALID_DYNAMIC_FIELD_LENGTH');
        return "<div class='form-group field-wrap position-relative'>"
            + "<label" + (legacy ? " class='position-absolute mb-0'" : '') + " for='" + id + "'>"
            + (legacy ? '' : "<span class='fons'></span>")
            + "<span class='camp'>" + escape(label) + "</span>"
            + (required ? "<span class='req'>*</span>" : '') + "</label>"
            + "<input type='text' class='form-control' id='" + id + "' name='" + id + "'"
            + (max === undefined ? '' : " maxlength='" + max + "'")
            + (required ? " required aria-required='true'" : '') + " aria-describedby='" + errorId + "'>"
            + "<span id='" + errorId + "'" + (simpleError ? '' : " class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'") + "></span></div>";
    }
    root.PrismaDynamicFields = Object.freeze({input});
})(globalThis);

/* Shared keyboard and error accessibility for CURS, REGALA and BESCANVIA.
 * Existing click handlers remain the sole owners of selection and business logic. */
(function () {
    'use strict';
    const labels = {
        doc: ['Tipus de document', ''],
        perfil: ['Estic treballant a', 'perfil_erroni'],
        titulacio: ['Titulació', 'titulacio_erroni'],
        dates: ['Edició del curs', 'dates_erroni'],
        comConegut: ['Com has conegut aquest curs?', 'conegut_erroni']
    };
    const dropdowns = new WeakMap();
    const errors = new WeakSet();
    const selector = Object.keys(labels).map(id => '.form-group .select#' + id).join(',');
    const normalize = text => String(text || '').replace(/\s+/g, ' ').trim();

    function options(state) {
        return Array.from(state.list.children).filter(el => el.tagName === 'LI' && el.id
            && !el.hidden && el.style.display !== 'none'
            && el.getAttribute('aria-disabled') !== 'true' && !el.classList.contains('disabled'));
    }
    function expanded(state) {
        return !state.list.hidden && getComputedStyle(state.list).display !== 'none';
    }
    function selected(state) {
        const value = normalize(state.trigger.textContent);
        return options(state).find(el => normalize(el.textContent) === value) || null;
    }
    function setActive(state, option) {
        if (state.active) state.active.classList.remove('prisma-option-active');
        state.active = option || null;
        if (state.active) {
            state.active.classList.add('prisma-option-active');
            state.trigger.setAttribute('aria-activedescendant', state.active.id);
            state.active.scrollIntoView({block: 'nearest', inline: 'nearest'});
        } else {
            state.trigger.removeAttribute('aria-activedescendant');
        }
    }
    function sync(state) {
        const open = expanded(state);
        state.trigger.setAttribute('aria-expanded', String(open));
        const items = options(state);
        const current = selected(state);
        for (const item of state.list.children) {
            if (item.tagName !== 'LI' || !item.id) continue;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(item === current));
            for (const anchor of item.querySelectorAll('a, button')) anchor.tabIndex = -1;
        }
        if (!open || (state.active && !items.includes(state.active))) setActive(state, null);
    }
    function close(state) {
        if (expanded(state)) {
            state.list.style.display = 'none';
            const icon = state.root.querySelector('i.triangle-inferior');
            if (icon) {
                icon.classList.remove('fa-angle-up');
                icon.classList.add('fa-angle-down');
            }
        }
        sync(state);
    }
    function open(state) {
        if (!expanded(state) && options(state).length) state.root.click();
        sync(state);
        return expanded(state);
    }
    function bindDropdown(root) {
        const trigger = root.querySelector('.element-selected');
        const list = root.querySelector('ul.select-list');
        if (!trigger || !list) return;
        const old = dropdowns.get(root);
        if (old && old.trigger === trigger && old.list === list) { sync(old); return; }
        if (old) { old.observer.disconnect(); old.trigger.removeEventListener('keydown', old.keydown); }
        const state = {root, trigger, list, active: null};
        dropdowns.set(root, state);
        if (!list.id) list.id = 'prisma-options-' + root.id;
        trigger.classList.add('prisma-select-trigger');
        trigger.tabIndex = 0;
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-label', labels[root.id][0]);
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-controls', list.id);
        trigger.setAttribute('aria-required', 'true');
        if (labels[root.id][1]) trigger.setAttribute('aria-describedby', labels[root.id][1]);
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', labels[root.id][0]);
        const icon = root.querySelector('i.triangle-inferior');
        if (icon) icon.setAttribute('aria-hidden', 'true');

        state.keydown = function (event) {
            if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) return;
            const key = event.key;
            if (key === 'Tab') { close(state); return; }
            if (key === 'Escape') {
                if (expanded(state)) { event.preventDefault(); event.stopPropagation(); close(state); }
                return;
            }
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter', ' '].includes(key)) return;
            event.preventDefault();
            event.stopPropagation();
            const wasOpen = expanded(state);
            if (!wasOpen && !open(state)) return;
            const items = options(state);
            if (!items.length) return;
            const current = selected(state);
            if (key === 'Enter' || key === ' ') {
                if (!wasOpen) setActive(state, current || items[0]);
                else {
                    const chosen = state.active || current || items[0];
                    // Native click bubbles to the already installed jQuery li handler.
                    // It may intentionally move focus to a newly rendered conditional field.
                    chosen.click();
                    sync(state);
                }
                return;
            }
            let index = items.indexOf(state.active || current);
            if (key === 'Home') index = 0;
            else if (key === 'End') index = items.length - 1;
            else if (!wasOpen && !current) index = key === 'ArrowUp' ? items.length - 1 : 0;
            else index = Math.max(0, Math.min(items.length - 1, index + (key === 'ArrowUp' ? -1 : 1)));
            setActive(state, items[index]);
        };
        trigger.addEventListener('keydown', state.keydown);
        state.observer = new MutationObserver(() => sync(state));
        state.observer.observe(root, {subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['style', 'hidden']});
        sync(state);
    }

    function syncError(error) {
        const invalid = error.classList.contains('erroni') && normalize(error.textContent) !== '';
        for (const control of document.querySelectorAll('input[aria-describedby], textarea[aria-describedby], .prisma-select-trigger[aria-describedby]')) {
            if (control.getAttribute('aria-describedby').split(/\s+/).includes(error.id)) {
                if (invalid) control.setAttribute('aria-invalid', 'true');
                else control.removeAttribute('aria-invalid');
            }
        }
    }
    function scan() {
        document.querySelectorAll(selector).forEach(bindDropdown);
        for (const error of document.querySelectorAll('.form-group [id$="_erroni"], .form-group [id$="_error"]')) {
            if (!errors.has(error)) {
                errors.add(error);
                error.setAttribute('aria-live', 'polite');
                error.setAttribute('aria-atomic', 'true');
                new MutationObserver(() => syncError(error)).observe(error, {
                    childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['class']
                });
            }
            syncError(error);
        }
    }
    function closeOutside(event) {
        document.querySelectorAll(selector).forEach(root => {
            const state = dropdowns.get(root);
            if (state && !root.contains(event.target)) close(state);
        });
    }
    function init() {
        scan();
        new MutationObserver(scan).observe(document.body, {subtree: true, childList: true});
        document.addEventListener('focusin', closeOutside);
        document.addEventListener('pointerdown', closeOutside);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
}());
